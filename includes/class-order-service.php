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

			$custom_meta[ $meta_key ] = (string) $order->get_meta( $meta_key, true );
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

		return [
			'order_id'                 => $order->get_id(),
			'order_number'             => $order->get_order_number(),
			'status'                   => 'wc-' . $order->get_status(),
			'status_label'             => wc_get_order_status_name( $order->get_status() ),
			'date_created'             => $order->get_date_created() ? $order->get_date_created()->date_i18n( wc_date_format() . ' ' . wc_time_format() ) : '',
			'total'                    => (float) $order->get_total(),
			'total_html'               => $order->get_formatted_order_total(),
			'currency'                 => $order->get_currency(),
			'payment_method'           => $order->get_payment_method_title(),
			'billing_email'            => $order->get_billing_email(),
			'invoice_email'            => $order->get_billing_email(),
			'customer_id'              => $order->get_customer_id(),
			'customer'                 => $customer,
			'line_items'               => $this->get_line_items_payload( $order ),
			'refunded_total_html'      => wc_price( (float) $order->get_total_refunded(), [ 'currency' => $order->get_currency() ] ),
			'remaining_refund_amount'  => (float) $order->get_remaining_refund_amount(),
			'remaining_refund_html'    => wc_price( (float) $order->get_remaining_refund_amount(), [ 'currency' => $order->get_currency() ] ),
			'can_cancel'               => ! $order->has_status( [ 'cancelled', 'refunded' ] ),
			'can_refund'               => (float) $order->get_remaining_refund_amount() > 0,
			'can_resend_invoice'       => true,
			'can_print_receipt'        => 'yes' === $this->settings->get( 'receipt_printing' ),
			'receipt_url'              => 'yes' === $this->settings->get( 'receipt_printing' ) ? Minimal_POS_Router::get_receipt_url( $order->get_id() ) : '',
		];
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
				$order->{$method}( $this->sanitize_order_customer_field_value( $field, $billing[ $field ] ) );
			}
		}

		foreach ( $this->get_allowed_shipping_fields() as $field ) {
			if ( ! array_key_exists( $field, $shipping ) ) {
				continue;
			}

			$method = 'set_shipping_' . $field;
			if ( method_exists( $order, $method ) ) {
				$order->{$method}( sanitize_text_field( (string) $shipping[ $field ] ) );
			}
		}

		foreach ( $this->settings->get_customer_meta_fields( false ) as $field ) {
			$meta_key = sanitize_key( (string) ( $field['meta_key'] ?? '' ) );

			if ( '' === $meta_key || ! array_key_exists( $meta_key, $custom_meta ) ) {
				continue;
			}

			$order->update_meta_data( $meta_key, sanitize_text_field( (string) $custom_meta[ $meta_key ] ) );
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

		$order->update_status(
			'cancelled',
			esc_html__( 'Cancelled from LightPOS.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			true
		);

		$updated = $this->get_order( $order_id );

		if ( ! $updated ) {
			throw new RuntimeException( esc_html__( 'Unable to reload the POS order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		return $updated;
	}

	/**
	 * Refund POS order.
	 *
	 * @param int                $order_id Order ID.
	 * @param array<string,mixed> $data Refund request data.
	 * @return array<string,mixed>
	 */
	public function refund_order( int $order_id, array $data ): array {
		$order = $this->get_pos_order( $order_id );

		if ( ! $order ) {
			throw new InvalidArgumentException( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$remaining = (float) $order->get_remaining_refund_amount();

		if ( $remaining <= 0 ) {
			throw new InvalidArgumentException( esc_html__( 'There is no refundable amount left for this order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$raw_amount = isset( $data['amount'] ) ? (string) $data['amount'] : '';
		$amount     = '' !== $raw_amount ? (float) wc_format_decimal( $raw_amount ) : $remaining;
		$reason     = sanitize_text_field( (string) ( $data['reason'] ?? '' ) );

		if ( $amount <= 0 || $amount > $remaining ) {
			throw new InvalidArgumentException( esc_html__( 'Please provide a valid refund amount.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$refund = wc_create_refund(
			[
				'order_id'       => $order_id,
				'amount'         => $amount,
				'reason'         => $reason,
				'refund_payment' => false,
				'restock_items'  => true,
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
	 * Get order statuses that exist on POS orders.
	 *
	 * @return string[]
	 */
	private function get_available_pos_statuses(): array {
		$available = [];

		foreach ( wc_get_order_statuses() as $status_key => $label ) {
			$result = $this->get_paginated_pos_orders(
				[ $this->normalize_status_key( $status_key ) ],
				'',
				1,
				1
			);

			if ( $result['total'] > 0 ) {
				$available[] = (string) $status_key;
			}
		}

		return $available;
	}

	/**
	 * Get paginated POS-only orders with a hard server-side filter.
	 *
	 * @param string[] $statuses Status filters without wc- prefix.
	 * @param string   $search Search term.
	 * @param int      $page Page number.
	 * @param int      $per_page Items per page.
	 * @return array{orders: array<int,WC_Order>, total: int}
	 */
	private function get_paginated_pos_orders( array $statuses, string $search, int $page, int $per_page ): array {
		$offset        = ( $page - 1 ) * $per_page;
		$matched_total = 0;
		$collected     = [];
		$query_page    = 1;
		$query_limit   = max( 50, $per_page * 5 );
		$processed_all = false;

		while ( ! $processed_all && count( $collected ) < $per_page ) {
			$result = wc_get_orders(
				[
					'limit'    => $query_limit,
					'page'     => $query_page,
					'paginate' => true,
					'type'     => 'shop_order',
					'orderby'  => 'date',
					'order'    => 'DESC',
					'status'   => $statuses,
				]
			);

			$orders = isset( $result->orders ) ? $result->orders : (array) $result;
			$total  = isset( $result->total ) ? (int) $result->total : count( $orders );

			if ( empty( $orders ) ) {
				break;
			}

			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order || ! $this->is_pos_order( $order ) ) {
					continue;
				}

				if ( '' !== $search && ! $this->order_matches_search( $order, $search ) ) {
					continue;
				}

				if ( $matched_total >= $offset && count( $collected ) < $per_page ) {
					$collected[] = $order;
				}

				++$matched_total;
			}

			$processed_all = $query_page * $query_limit >= $total;
			++$query_page;
		}

		if ( ! $processed_all ) {
			while ( ! $processed_all ) {
				$result = wc_get_orders(
					[
						'limit'    => $query_limit,
						'page'     => $query_page,
						'paginate' => true,
						'type'     => 'shop_order',
						'orderby'  => 'date',
						'order'    => 'DESC',
						'status'   => $statuses,
					]
				);

				$orders = isset( $result->orders ) ? $result->orders : (array) $result;
				$total  = isset( $result->total ) ? (int) $result->total : count( $orders );

				if ( empty( $orders ) ) {
					break;
				}

				foreach ( $orders as $order ) {
					if ( ! $order instanceof WC_Order || ! $this->is_pos_order( $order ) ) {
						continue;
					}

					if ( '' !== $search && ! $this->order_matches_search( $order, $search ) ) {
						continue;
					}

					++$matched_total;
				}

				$processed_all = $query_page * $query_limit >= $total;
				++$query_page;
			}
		}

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

		foreach ( $order->get_items() as $item ) {
			$items[] = [
				'name'          => $item->get_name(),
				'quantity'      => (string) $item->get_quantity(),
				'total_html'    => wc_price( (float) $item->get_total(), [ 'currency' => $order->get_currency() ] ),
				'meta_summary'  => wc_display_item_meta( $item, [ 'echo' => false ] ),
			];
		}

		return $items;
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
