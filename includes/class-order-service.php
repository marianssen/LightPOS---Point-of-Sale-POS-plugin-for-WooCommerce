<?php
/**
 * POS order management service.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages POS order statuses and order actions.
 */
class Minimal_POS_Order_Service {

	/**
	 * POS completed status key.
	 */
	public const STATUS_COMPLETED = 'wc-pos-completed';

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Email service.
	 *
	 * @var Minimal_POS_Email_Service
	 */
	private Minimal_POS_Email_Service $email_service;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings      $settings Settings.
	 * @param Minimal_POS_Email_Service $email_service Email service.
	 */
	public function __construct( Minimal_POS_Settings $settings, Minimal_POS_Email_Service $email_service ) {
		$this->settings      = $settings;
		$this->email_service = $email_service;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'init', [ $this, 'register_order_status' ] );
		add_filter( 'wc_order_statuses', [ $this, 'register_order_status_label' ] );
		add_action( 'woocommerce_admin_order_data_after_order_details', [ $this, 'render_bank_reference_in_admin' ] );
	}

	/**
	 * Show the POS bank-payment reference in the WooCommerce order editor.
	 *
	 * @param WC_Order $order Order being edited.
	 * @return void
	 */
	public function render_bank_reference_in_admin( WC_Order $order ): void {
		$reference = (string) $order->get_meta( '_minimal_pos_bank_reference', true );

		if ( ! preg_match( '/^[1-9][0-9]{9}$/', $reference ) ) {
			return;
		}
		?>
		<p class="form-field form-field-wide minimal-pos-bank-reference">
			<strong><?php esc_html_e( 'Variabilní symbol', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>:</strong>
			<?php echo esc_html( $reference ); ?>
		</p>
		<?php
	}

	/**
	 * Register custom order status.
	 *
	 * @return void
	 */
	public function register_order_status(): void {
		register_post_status(
			self::STATUS_COMPLETED,
			[
				'label'                     => _x( 'LightPOS - Completed order', 'Order status', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s is the order count. */
				'label_count'               => _n_noop(
					'LightPOS - Completed order <span class="count">(%s)</span>',
					'LightPOS - Completed order <span class="count">(%s)</span>',
					'lightpos-point-of-sale-pos-for-woocommerce'
				),
			]
		);
	}

	/**
	 * Add custom status to WooCommerce status list.
	 *
	 * @param array<string,string> $statuses Existing statuses.
	 * @return array<string,string>
	 */
	public function register_order_status_label( array $statuses ): array {
		$updated = [];

		foreach ( $statuses as $key => $label ) {
			$updated[ $key ] = $label;

			if ( 'wc-completed' === $key ) {
				$updated[ self::STATUS_COMPLETED ] = _x( 'LightPOS - Completed order', 'Order status', 'lightpos-point-of-sale-pos-for-woocommerce' );
			}
		}

		if ( ! isset( $updated[ self::STATUS_COMPLETED ] ) ) {
			$updated[ self::STATUS_COMPLETED ] = _x( 'LightPOS - Completed order', 'Order status', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		return $updated;
	}

	/**
	 * Get POS order statuses for filters.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_status_options(): array {
		$options = [];
		$available_statuses = $this->get_available_pos_statuses();

		foreach ( wc_get_order_statuses() as $key => $label ) {
			if ( ! in_array( $key, $available_statuses, true ) ) {
				continue;
			}

			$options[] = [
				'id'    => (string) $key,
				'title' => wp_strip_all_tags( (string) $label ),
			];
		}

		return $options;
	}

	/**
	 * Get POS orders.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<string,mixed>
	 */
	public function get_orders( array $args = [] ): array {
		$per_page = max( 1, min( 50, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$status   = sanitize_text_field( (string) ( $args['status'] ?? '' ) );
		$search   = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$status_filters = $status ? [ $this->normalize_status_key( $status ) ] : $this->get_all_statuses_for_query();
		$result         = $this->get_paginated_pos_orders( $status_filters, $search, $page, $per_page );
		$orders         = $result['orders'];
		$total          = $result['total'];

		return [
			'items'       => array_map( [ $this, 'prepare_order_summary' ], $orders ),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'status'      => $status,
			'search'      => $search,
			'status_list' => $this->get_status_options(),
		];
	}

	/**
	 * Get detailed POS order payload.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,mixed>|null
	 */
	public function get_order( int $order_id ): ?array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			return null;
		}

		$custom_meta = [];

		foreach ( $this->settings->get_customer_meta_fields( false ) as $field ) {
			$meta_key = sanitize_key( (string) ( $field['meta_key'] ?? '' ) );

			if ( '' === $meta_key ) {
				continue;
			}

			$custom_meta[ $meta_key ] = Minimal_POS_Customer_Service::get_order_customer_meta( $order, $meta_key );
		}

		$customer = [
			'id'           => $order->get_customer_id(),
			'display_name' => $this->get_order_customer_display_name( $order ),
			'email'        => $order->get_billing_email(),
			'billing'      => [
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'phone'      => $order->get_billing_phone(),
				'email'      => $order->get_billing_email(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
				'state'      => $order->get_billing_state(),
			],
			'shipping'     => [
				'first_name' => $order->get_shipping_first_name(),
				'last_name'  => $order->get_shipping_last_name(),
				'company'    => $order->get_shipping_company(),
				'address_1'  => $order->get_shipping_address_1(),
				'address_2'  => $order->get_shipping_address_2(),
				'city'       => $order->get_shipping_city(),
				'postcode'   => $order->get_shipping_postcode(),
				'country'    => $order->get_shipping_country(),
				'state'      => $order->get_shipping_state(),
			],
			'custom_meta'  => $custom_meta,
		];

		$data = [
			'order_id'                 => $order->get_id(),
			'order_number'             => $order->get_order_number(),
			'status'                   => 'wc-' . $order->get_status(),
			'status_label'             => wc_get_order_status_name( $order->get_status() ),
			'date_created'             => $order->get_date_created() ? $order->get_date_created()->date_i18n( wc_date_format() . ' ' . wc_time_format() ) : '',
			'total'                    => (float) $order->get_total(),
			'total_html'               => $order->get_formatted_order_total(),
			'currency'                 => $order->get_currency(),
			'payment_method'           => $order->get_payment_method_title(),
			'bank_reference'           => (string) $order->get_meta( '_minimal_pos_bank_reference', true ),
			'billing_email'            => $order->get_billing_email(),
			'invoice_email'            => self::get_invoice_email( $order ),
			'customer_id'              => $order->get_customer_id(),
			'customer'                 => $customer,
			'line_items'               => $this->get_line_items_payload( $order ),
			'coupon_lines'             => $this->get_coupon_lines_payload( $order ),
			'refunded_total_html'      => wc_price( (float) $order->get_total_refunded(), [ 'currency' => $order->get_currency() ] ),
			'remaining_refund_amount'  => (float) $order->get_remaining_refund_amount(),
			'remaining_refund_html'    => wc_price( (float) $order->get_remaining_refund_amount(), [ 'currency' => $order->get_currency() ] ),
			'can_cancel'               => ! $order->has_status( [ 'cancelled', 'refunded' ] ),
			'can_refund'               => (float) $order->get_remaining_refund_amount() > 0,
			'can_print_receipt'        => 'yes' === $this->settings->get( 'receipt_printing' ),
			'receipt_url'              => 'yes' === $this->settings->get( 'receipt_printing' ) ? Minimal_POS_Router::get_receipt_url( $order->get_id() ) : '',
			...Minimal_POS_WCPDF_Invoice_Integration::get_invoice_action( $order ),
		];

		/**
		 * Filters the POS order-detail response payload.
		 *
		 * Used by the same add-ons that filter `minimal_pos_checkout_response`, so
		 * the order-detail dialog and the checkout-complete dialog always agree.
		 *
		 * @param array<string,mixed> $data POS order-detail payload.
		 * @param WC_Order            $order Order object.
		 */
		return apply_filters( 'minimal_pos_order_response', $data, $order );
	}

	/**
	 * Email to prefill for sending the invoice: the order's billing email, falling
	 * back to the linked customer's account email.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_invoice_email( WC_Order $order ): string {
		$email = (string) $order->get_billing_email();

		if ( '' === $email && $order->get_customer_id() ) {
			$user  = get_userdata( $order->get_customer_id() );
			$email = $user ? (string) $user->user_email : '';
		}

		return sanitize_email( $email );
	}

	/**
	 * Update order customer details.
	 *
	 * @param int                $order_id Order ID.
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,mixed>
	 */
	public function update_order_customer( int $order_id, array $data ): array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			throw new InvalidArgumentException( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$billing = isset( $data['billing'] ) && is_array( $data['billing'] ) ? $data['billing'] : [];
		$shipping = isset( $data['shipping'] ) && is_array( $data['shipping'] ) ? $data['shipping'] : [];
		$custom_meta = isset( $data['custom_meta'] ) && is_array( $data['custom_meta'] ) ? $data['custom_meta'] : [];
		$email = sanitize_email( (string) ( $data['email'] ?? '' ) );

		if ( ! $email && ! empty( $billing['email'] ) ) {
			$email = sanitize_email( (string) $billing['email'] );
		}

		if ( $email ) {
			$order->set_billing_email( $email );
		}

		foreach ( $this->get_allowed_billing_fields() as $field ) {
			if ( ! array_key_exists( $field, $billing ) ) {
				continue;
			}

			$method = 'set_billing_' . $field;
			if ( method_exists( $order, $method ) ) {
				$order->{$method}( 'state' === $field ? Minimal_POS_Customer_Service::normalize_state( (string) $order->get_billing_country(), $billing[ $field ] ) : $this->sanitize_order_customer_field_value( $field, $billing[ $field ] ) );
			}
		}

		foreach ( $this->get_allowed_shipping_fields() as $field ) {
			if ( ! array_key_exists( $field, $shipping ) ) {
				continue;
			}

			$method = 'set_shipping_' . $field;
			if ( method_exists( $order, $method ) ) {
				if ( 'country' === $field ) {
					$order->{$method}( Minimal_POS_Customer_Service::normalize_country( $shipping[ $field ] ) );
				} elseif ( 'state' === $field ) {
					$order->{$method}( Minimal_POS_Customer_Service::normalize_state( (string) $order->get_shipping_country(), $shipping[ $field ] ) );
				} else {
					$order->{$method}( sanitize_text_field( (string) $shipping[ $field ] ) );
				}
			}
		}

		foreach ( $this->settings->get_customer_meta_fields( false ) as $field ) {
			$meta_key = sanitize_key( (string) ( $field['meta_key'] ?? '' ) );

			if ( '' === $meta_key || ! array_key_exists( $meta_key, $custom_meta ) ) {
				continue;
			}

			Minimal_POS_Customer_Service::set_order_customer_meta( $order, $meta_key, sanitize_text_field( (string) $custom_meta[ $meta_key ] ) );
		}

		$order->save();

		$updated = $this->get_order( $order_id );

		if ( ! $updated ) {
			throw new RuntimeException( esc_html__( 'Unable to reload the POS order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		return $updated;
	}

	/**
	 * Cancel POS order.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,mixed>
	 */
	public function cancel_order( int $order_id ): array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			throw new InvalidArgumentException( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		if ( $order->has_status( [ 'cancelled', 'refunded' ] ) ) {
			throw new InvalidArgumentException( esc_html__( 'This order can no longer be cancelled.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		// A cancellation after an invoice was issued must be represented by a
		// WooCommerce refund. Besides preserving the original invoice, this gives
		// PDF Invoices & Packing Slips the WC_Order_Refund it requires to create a
		// credit note. Uninvoiced orders remain ordinary status-only cancellations.
		$invoice_action = Minimal_POS_WCPDF_Invoice_Integration::get_invoice_action( $order );
		if ( ! empty( $invoice_action['can_print_invoice'] ) && (float) $order->get_remaining_refund_amount() > 0 ) {
			return $this->refund_order(
				$order_id,
				[
					'reason'        => esc_html__( 'Cancelled from LightPOS.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					'restock_items' => true,
					'line_items'    => $this->get_full_refund_line_items( $order ),
				]
			);
		}

		$previous_status = $order->get_status();

		$order->update_status(
			'cancelled',
			esc_html__( 'Cancelled from LightPOS.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			true
		);

		// WooCommerce already emails administrators for processing/on-hold orders
		// cancelled through update_status(). Its built-in email has no trigger for
		// LightPOS's pos-completed status (or completed/pending), so dispatch it
		// once here for those transitions.
		if ( ! in_array( $previous_status, [ 'processing', 'on-hold' ], true ) ) {
			$this->email_service->send_cancelled_order_notice( $order );
		}

		$updated = $this->get_order( $order_id );

		if ( ! $updated ) {
			throw new RuntimeException( esc_html__( 'Unable to reload the POS order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		return $updated;
	}

	/**
	 * Build an itemised manual refund for every remaining amount on an order.
	 *
	 * @param WC_Order $order Order being cancelled after invoicing.
	 * @return array<int,array<string,float>>
	 */
	private function get_full_refund_line_items( WC_Order $order ): array {
		$line_items = [];

		foreach ( $order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$remaining_total = (float) $item->get_total() + (float) $order->get_total_refunded_for_item( $item->get_id() );
			$remaining_tax   = 0.0;

			foreach ( (array) ( $item->get_taxes()['total'] ?? [] ) as $tax_id => $tax_total ) {
				$remaining_tax += (float) $tax_total + (float) $order->get_tax_refunded_for_item( $item->get_id(), $tax_id );
			}

			$line = [
				'refund_amount' => (float) wc_format_decimal( max( 0, $remaining_total + $remaining_tax ) ),
			];

			if ( $item instanceof WC_Order_Item_Product ) {
				$line['qty'] = max( 0, (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item( $item->get_id() ) );
			}

			$line_items[ $item->get_id() ] = $line;
		}

		return $line_items;
	}

	/**
	 * Refund POS order.
	 *
	 * @param int                $order_id Order ID.
	 * @param array<string,mixed> $data Refund request data.
	 * @return array<string,mixed>
	 */
	public function refund_order( int $order_id, array $data ): array {
		$refund = fn() => $this->refund_order_locked($order_id, $data);
		return class_exists('WCMS_Inventory') ? WCMS_Inventory::atomic($refund) : $refund();
	}

	private function refund_order_locked(int $order_id, array $data): array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			throw new InvalidArgumentException( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$remaining = (float) $order->get_remaining_refund_amount();

		if ( $remaining <= 0 ) {
			throw new InvalidArgumentException( esc_html__( 'There is no refundable amount left for this order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$reason     = sanitize_text_field( (string) ( $data['reason'] ?? '' ) );

		$restock = filter_var($data['restock_items'] ?? false, FILTER_VALIDATE_BOOLEAN);
		$line_items = [];
		$amount = 0.0;
		$has_restockable_items = false;
		if (isset($data['line_items']) && !is_array($data['line_items'])) {
			throw new InvalidArgumentException(__('Invalid refund quantities.', 'lightpos-point-of-sale-pos-for-woocommerce'));
		}
		foreach (($data['line_items'] ?? []) as $item_id => $line) {
			$item = $order->get_item(absint($item_id));
			if (!is_array($line) || !($item instanceof WC_Order_Item_Product || $item instanceof WC_Order_Item_Fee || $item instanceof WC_Order_Item_Shipping)) {
				throw new InvalidArgumentException(__('Invalid refund quantities.', 'lightpos-point-of-sale-pos-for-woocommerce'));
			}

			$qty = 0.0;
			$remaining_qty = 0.0;
			if ($item instanceof WC_Order_Item_Product) {
				$raw_qty = $line['qty'] ?? null;
				if (!is_numeric($raw_qty) || !is_finite((float) $raw_qty) || (float) $raw_qty < 0) {
					throw new InvalidArgumentException(__('Invalid refund quantities.', 'lightpos-point-of-sale-pos-for-woocommerce'));
				}
				$qty = (float) $raw_qty;
				$remaining_qty = max(0, (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item($item->get_id()));
				if ($qty > $remaining_qty) {
					throw new InvalidArgumentException(__('Refund quantity exceeds the remaining item quantity.', 'lightpos-point-of-sale-pos-for-woocommerce'));
				}
			}

			$raw_refund_amount = $line['refund_amount'] ?? null;
			if (null !== $raw_refund_amount && (!is_numeric($raw_refund_amount) || !is_finite((float) $raw_refund_amount) || (float) $raw_refund_amount < 0)) {
				throw new InvalidArgumentException(__('Refund amount exceeds the selected item quantity.', 'lightpos-point-of-sale-pos-for-woocommerce'));
			}

			if ($qty > 0 || (null !== $raw_refund_amount && (float) $raw_refund_amount > 0)) {
				if ($item instanceof WC_Order_Item_Product && $qty > 0) {
					$has_restockable_items = true;
				}
				// WooCommerce stores prior refunds as negative values. Adding them gives
				// the still-refundable, post-discount net amount for this order item.
				$remaining_total = (float) $item->get_total() + (float) $order->get_total_refunded_for_item($item->get_id());
				$remaining_tax_total = 0.0;
				foreach ((array) ($item->get_taxes()['total'] ?? []) as $tax_id => $tax_total) {
					$remaining_tax_total += (float) $tax_total + (float) $order->get_tax_refunded_for_item($item->get_id(), $tax_id);
				}
				$remaining_amount = $remaining_total + $remaining_tax_total;
				$max_refund_amount = (float) wc_format_decimal($remaining_amount);

				if (null !== $raw_refund_amount) {
					$refund_amount = (float) wc_format_decimal((float) $raw_refund_amount);
					if ($refund_amount - $max_refund_amount > 0.0001) {
						throw new InvalidArgumentException(__('Refund amount exceeds the selected item quantity.', 'lightpos-point-of-sale-pos-for-woocommerce'));
					}
					$amount_ratio = $remaining_amount > 0 ? $refund_amount / $remaining_amount : 0;
					$refund_total = (float) wc_format_decimal($remaining_total * $amount_ratio);
				} else {
					// Keep accepting the former net-amount field for integrations using the
					// initial itemised refund API.
					$max_refund_total = (float) wc_format_decimal($remaining_total * ($qty / $remaining_qty));
					$raw_refund_total = is_array($line) ? ($line['refund_total'] ?? null) : null;
					$refund_total = null === $raw_refund_total
						? $max_refund_total
						: (is_numeric($raw_refund_total) && is_finite((float) $raw_refund_total) ? (float) wc_format_decimal((float) $raw_refund_total) : -1.0);

					if ($refund_total <= 0 || $refund_total - $max_refund_total > 0.0001) {
						throw new InvalidArgumentException(__('Refund amount exceeds the selected item quantity.', 'lightpos-point-of-sale-pos-for-woocommerce'));
					}
					$amount_ratio = $remaining_total > 0 ? $refund_total / $remaining_total : 0;
				}

				// Keep tax in proportion to the edited per-item refund amount. This
				// produces WooCommerce refund lines, never a global order discount.
				$refund_tax = [];
				foreach ((array) ($item->get_taxes()['total'] ?? []) as $tax_id => $tax_total) {
					$remaining_tax = (float) $tax_total + (float) $order->get_tax_refunded_for_item($item->get_id(), $tax_id);
					$refund_tax[$tax_id] = (float) wc_format_decimal($remaining_tax * $amount_ratio);
				}
				$line_items[$item->get_id()] = [
					'qty' => $qty,
					'refund_total' => $refund_total,
					'refund_tax' => array_filter($refund_tax),
				];
				$amount += $refund_total + array_sum($refund_tax);
			}
		}
		if (!$line_items) {
			throw new InvalidArgumentException(__('Select at least one item to refund.', 'lightpos-point-of-sale-pos-for-woocommerce'));
		}
		$amount = (float) wc_format_decimal($amount);
		if ($amount - $remaining > 0.0001) {
			throw new InvalidArgumentException(__('Calculated refund amount is invalid.', 'lightpos-point-of-sale-pos-for-woocommerce'));
		}

		$refund = wc_create_refund(
			[
				'order_id'       => $order_id,
				'amount'         => $amount,
				'reason'         => $reason,
				'refund_payment' => false,
				'restock_items'  => $restock && $has_restockable_items,
				'line_items'     => $line_items,
			]
		);

		if ( is_wp_error( $refund ) ) {
			throw new RuntimeException( esc_html( wp_strip_all_tags( $refund->get_error_message() ) ) );
		}

		if ( ! $refund instanceof WC_Order_Refund ) {
			throw new RuntimeException( esc_html__( 'Unable to create the refund.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$updated = $this->get_order( $order_id );

		if ( ! $updated ) {
			throw new RuntimeException( esc_html__( 'Unable to reload the POS order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		return $updated;
	}

	/**
	 * Send or resend invoice.
	 *
	 * @param int         $order_id Order ID.
	 * @param string|null $email Optional email override.
	 * @return array<string,mixed>
	 */
	public function send_invoice( int $order_id, ?string $email = null ): array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			throw new InvalidArgumentException( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$invoice_action = Minimal_POS_WCPDF_Invoice_Integration::get_invoice_action( $order );
		if ( empty( $invoice_action['can_send_invoice'] ) ) {
			if ( 'sending_disabled' === ( $invoice_action['invoice_status'] ?? '' ) ) {
				throw new InvalidArgumentException( esc_html__( 'PDF invoice sending is disabled in LightPOS settings.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
			}

			throw new InvalidArgumentException( esc_html__( 'The invoice is not available.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$email = $email ? sanitize_email( $email ) : $order->get_billing_email();

		if ( ! is_email( $email ) ) {
			throw new InvalidArgumentException( esc_html__( 'Please provide a valid email address.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$sent = $this->email_service->send_receipt( $order_id, $email );

		if ( $sent ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s is recipient email address. */
					__( 'LightPOS invoice sent to %s.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					$email
				)
			);
		}

		return [
			'sent'  => (bool) $sent,
			'email' => $email,
		];
	}

	/**
	 * Get POS order object.
	 *
	 * @param int $order_id Order ID.
	 * @return WC_Order|null
	 */
	private function get_pos_order( int $order_id ): ?WC_Order {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		if ( 'yes' !== (string) $order->get_meta( '_minimal_pos_order', true ) ) {
			return null;
		}

		return $order;
	}

	/**
	 * Get all statuses for order queries.
	 *
	 * @return string[]
	 */
	private function get_all_statuses_for_query(): array {
		return array_map(
			[ $this, 'normalize_status_key' ],
			array_keys( wc_get_order_statuses() )
		);
	}

	/**
	 * Base wc_get_orders() arguments restricting results to POS orders.
	 *
	 * The marker is applied inside the data-store-aware query so ordinary storefront
	 * orders are never hydrated. wc_get_orders() maps `meta_query` to both legacy
	 * post storage and HPOS tables.
	 *
	 * @param string[] $statuses Status filters without wc- prefix.
	 * @return array<string,mixed>
	 */
	private function get_pos_order_query_args( array $statuses ): array {
		$args = [
			'type'    => 'shop_order',
			'status'  => $statuses,
			'orderby' => 'date',
			'order'   => 'DESC',
		];

		// HPOS documents `meta_query`; legacy post storage (WooCommerce 9.2+) rejects it
		// with a doing-it-wrong notice but natively supports `meta_key`/`meta_value`.
		if ( $this->is_hpos_enabled() ) {
			$args['meta_query'] = [
				[
					'key'   => '_minimal_pos_order',
					'value' => 'yes',
				],
			];
		} else {
			$args['meta_key']   = '_minimal_pos_order';
			$args['meta_value'] = 'yes';
		}

		return $args;
	}

	/**
	 * Whether WooCommerce High-Performance Order Storage is the active order store.
	 *
	 * @return bool
	 */
	private function is_hpos_enabled(): bool {
		return class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Get order statuses that exist on POS orders.
	 *
	 * One POS-marker-constrained, single-row, ID-only query per status. No order
	 * is hydrated and nothing is scanned in PHP.
	 *
	 * @return string[]
	 */
	private function get_available_pos_statuses(): array {
		$available = [];

		foreach ( wc_get_order_statuses() as $status_key => $label ) {
			$ids = wc_get_orders(
				array_merge(
					$this->get_pos_order_query_args( [ $this->normalize_status_key( $status_key ) ] ),
					[
						'limit'  => 1,
						'return' => 'ids',
					]
				)
			);

			if ( ! empty( $ids ) ) {
				$available[] = (string) $status_key;
			}
		}

		return $available;
	}

	/**
	 * Get paginated POS-only orders with a hard server-side filter.
	 *
	 * Without a search term, the database pages and counts POS orders directly. With
	 * a search term the same POS-only query is scanned in batches (the existing
	 * match semantics are PHP-side), but only POS orders are ever hydrated.
	 *
	 * @param string[] $statuses Status filters without wc- prefix.
	 * @param string   $search Search term.
	 * @param int      $page Page number.
	 * @param int      $per_page Items per page.
	 * @return array{orders: array<int,WC_Order>, total: int}
	 */
	private function get_paginated_pos_orders( array $statuses, string $search, int $page, int $per_page ): array {
		$base_args = $this->get_pos_order_query_args( $statuses );

		if ( '' === $search ) {
			$result = wc_get_orders(
				array_merge(
					$base_args,
					[
						'limit'    => $per_page,
						'page'     => $page,
						'paginate' => true,
					]
				)
			);

			$orders = isset( $result->orders ) ? (array) $result->orders : (array) $result;

			return [
				// Defence in depth: the marker is already in the query.
				'orders' => array_values(
					array_filter(
						$orders,
						fn( $order ): bool => $order instanceof WC_Order && $this->is_pos_order( $order )
					)
				),
				'total'  => isset( $result->total ) ? (int) $result->total : count( $orders ),
			];
		}

		$offset        = ( $page - 1 ) * $per_page;
		$matched_total = 0;
		$collected     = [];
		$query_page    = 1;
		$query_limit   = max( 50, $per_page * 5 );

		do {
			$result = wc_get_orders(
				array_merge(
					$base_args,
					[
						'limit'    => $query_limit,
						'page'     => $query_page,
						'paginate' => true,
					]
				)
			);

			$orders = isset( $result->orders ) ? (array) $result->orders : (array) $result;
			$total  = isset( $result->total ) ? (int) $result->total : count( $orders );

			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order || ! $this->is_pos_order( $order ) || ! $this->order_matches_search( $order, $search ) ) {
					continue;
				}

				if ( $matched_total >= $offset && count( $collected ) < $per_page ) {
					$collected[] = $order;
				}

				++$matched_total;
			}

			$processed_all = empty( $orders ) || $query_page * $query_limit >= $total;
			++$query_page;
		} while ( ! $processed_all );

		return [
			'orders' => $collected,
			'total'  => $matched_total,
		];
	}

	/**
	 * Sanitize editable order customer fields.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw field value.
	 * @return string
	 */
	private function sanitize_order_customer_field_value( string $field, $value ): string {
		if ( 'email' === $field ) {
			return sanitize_email( (string) $value );
		}

		if ( 'country' === $field ) {
			return Minimal_POS_Customer_Service::normalize_country( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Check whether an order is a POS order.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	private function is_pos_order( WC_Order $order ): bool {
		return 'yes' === (string) $order->get_meta( '_minimal_pos_order', true );
	}

	/**
	 * Normalize status key for order query.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	private function normalize_status_key( string $status ): string {
		return str_replace( 'wc-', '', $status );
	}

	/**
	 * Check whether an order matches the current search.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $search Search term.
	 * @return bool
	 */
	private function order_matches_search( WC_Order $order, string $search ): bool {
		$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
		$haystacks = [
			(string) $order->get_id(),
			(string) $order->get_order_number(),
			(string) $order->get_billing_email(),
			(string) $order->get_formatted_billing_full_name(),
			(string) $order->get_billing_company(),
		];

		foreach ( $haystacks as $value ) {
			$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );

			if ( false !== strpos( $value, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Prepare order summary row.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,mixed>
	 */
	private function prepare_order_summary( WC_Order $order ): array {
		return [
			'order_id'      => $order->get_id(),
			'order_number'  => $order->get_order_number(),
			'status'        => 'wc-' . $order->get_status(),
			'status_label'  => wc_get_order_status_name( $order->get_status() ),
			'date_created'  => $order->get_date_created() ? $order->get_date_created()->date_i18n( wc_date_format() . ' ' . wc_time_format() ) : '',
			'total_html'    => $order->get_formatted_order_total(),
			'payment_method'=> $order->get_payment_method_title(),
			'customer_name' => $this->get_order_customer_display_name( $order ),
			'billing_email' => $order->get_billing_email(),
		];
	}

	/**
	 * Build line item payload.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int,array<string,string>>
	 */
	private function get_line_items_payload( WC_Order $order ): array {
		$items = [];

		foreach ( $order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$refundable_tax = 0.0;
			foreach ( (array) ( $item->get_taxes()['total'] ?? [] ) as $tax_id => $tax_total ) {
				$refundable_tax += (float) $tax_total + (float) $order->get_tax_refunded_for_item( $item->get_id(), $tax_id );
			}

			$item_total = (float) $item->get_total();
			$item_tax = (float) $item->get_total_tax();
			$items[] = [
				'item_id'       => $item->get_id(),
				'type'          => $item instanceof WC_Order_Item_Product ? 'product' : ($item instanceof WC_Order_Item_Fee ? 'fee' : 'shipping'),
				'refundable_quantity' => $item instanceof WC_Order_Item_Product ? max(0, (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item($item->get_id())) : null,
				'refundable_amount' => max(0, (float) $item->get_total() + (float) $order->get_total_refunded_for_item($item->get_id())),
				'refundable_tax' => max(0, $refundable_tax),
				'name'          => $item->get_name(),
				'quantity'      => (string) $item->get_quantity(),
				'total_html'    => wc_price( $item_total, [ 'currency' => $order->get_currency() ] ),
				'tax_html'      => wc_price( $item_tax, [ 'currency' => $order->get_currency() ] ),
				'total_including_tax_html' => wc_price( $item_total + $item_tax, [ 'currency' => $order->get_currency() ] ),
				// Order detail shows products before discount codes so the listed lines add up
				// to the order total together with the separate discount code lines.
				'display_tax_html'         => wc_price( $item instanceof WC_Order_Item_Product ? (float) $item->get_subtotal_tax() : $item_tax, [ 'currency' => $order->get_currency() ] ),
				'display_total_html'       => wc_price( $item instanceof WC_Order_Item_Product ? (float) $item->get_subtotal() + (float) $item->get_subtotal_tax() : $item_total + $item_tax, [ 'currency' => $order->get_currency() ] ),
				'meta_summary'  => wc_display_item_meta( $item, [ 'echo' => false ] ),
			];
		}

		return $items;
	}

	/**
	 * Discount codes applied to the order, for display only (not refundable lines).
	 *
	 * @param WC_Order $order Order.
	 * @return array<int,array<string,string>>
	 */
	private function get_coupon_lines_payload( WC_Order $order ): array {
		$lines = [];

		foreach ( $order->get_items( 'coupon' ) as $coupon ) {
			$discount     = (float) $coupon->get_discount();
			$discount_tax = (float) $coupon->get_discount_tax();
			// Codes that discounted nothing natively (for example custom-product-only
			// sales) are already shown as their own discount line.
			if ( $discount + $discount_tax <= 0 ) {
				continue;
			}

			$lines[] = [
				'name'                     => __( 'Discount code', 'lightpos-point-of-sale-pos-for-woocommerce' ) . ': ' . $coupon->get_code(),
				'tax_html'                 => wc_price( -$discount_tax, [ 'currency' => $order->get_currency() ] ),
				'total_including_tax_html' => wc_price( -( $discount + $discount_tax ), [ 'currency' => $order->get_currency() ] ),
			];
		}

		return $lines;
	}

	/**
	 * Resolve display name for order customer card.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function get_order_customer_display_name( WC_Order $order ): string {
		$name = trim( $order->get_formatted_billing_full_name() );

		if ( '' !== $name ) {
			return $name;
		}

		if ( '' !== $order->get_billing_company() ) {
			return $order->get_billing_company();
		}

		if ( '' !== $order->get_billing_email() ) {
			return $order->get_billing_email();
		}

		return __( 'Guest customer', 'lightpos-point-of-sale-pos-for-woocommerce' );
	}

	/**
	 * Allowed billing fields.
	 *
	 * @return string[]
	 */
	private function get_allowed_billing_fields(): array {
		return [
			'first_name',
			'last_name',
			'company',
			'phone',
			'email',
			'address_1',
			'address_2',
			'city',
			'postcode',
			'country',
			'state',
		];
	}

	/**
	 * Allowed shipping fields.
	 *
	 * @return string[]
	 */
	private function get_allowed_shipping_fields(): array {
		return [
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'postcode',
			'country',
			'state',
		];
	}
}
