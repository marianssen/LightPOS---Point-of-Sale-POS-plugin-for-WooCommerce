<?php
/**
 * POS checkout service.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates orders from POS cart state.
 */
class Minimal_POS_Checkout_Service {

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Currency manager.
	 *
	 * @var Minimal_POS_Currency_Manager
	 */
	private Minimal_POS_Currency_Manager $currency_manager;

	/**
	 * Cart service.
	 *
	 * @var Minimal_POS_Cart_Service
	 */
	private Minimal_POS_Cart_Service $cart_service;

	/**
	 * Customer service.
	 *
	 * @var Minimal_POS_Customer_Service
	 */
	private Minimal_POS_Customer_Service $customer_service;

	/**
	 * Email service.
	 *
	 * @var Minimal_POS_Email_Service
	 */
	private Minimal_POS_Email_Service $email_service;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings          $settings Settings.
	 * @param Minimal_POS_Currency_Manager  $currency_manager Currency manager.
	 * @param Minimal_POS_Cart_Service      $cart_service Cart service.
	 * @param Minimal_POS_Customer_Service  $customer_service Customer service.
	 * @param Minimal_POS_Email_Service     $email_service Email service.
	 */
	public function __construct(
		Minimal_POS_Settings $settings,
		Minimal_POS_Currency_Manager $currency_manager,
		Minimal_POS_Cart_Service $cart_service,
		Minimal_POS_Customer_Service $customer_service,
		Minimal_POS_Email_Service $email_service
	) {
		$this->settings         = $settings;
		$this->currency_manager = $currency_manager;
		$this->cart_service     = $cart_service;
		$this->customer_service = $customer_service;
		$this->email_service    = $email_service;
	}

	/**
	 * Get supported POS payment methods.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_payment_methods(): array {
		$enabled = (array) $this->settings->get( 'payment_methods' );
		$map     = [
			'cash'          => __( 'Cash', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'card_terminal' => __( 'Card', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'bank_transfer' => __( 'Bank transfer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'other'         => __( 'Other', 'lightpos-point-of-sale-pos-for-woocommerce' ),
		];
		$currency = strtoupper( $this->currency_manager->get_current_currency() );
		$qr_enabled = 'yes' === (string) $this->settings->get( 'qr_payments_enabled' );
		$has_qr_details = ( 'CZK' === $currency && '' !== (string) $this->settings->get( 'qr_czk_account' ) ) || ( 'EUR' === $currency && '' !== (string) $this->settings->get( 'qr_iban' ) && '' !== (string) $this->settings->get( 'qr_swift' ) );
		if ( $qr_enabled && $has_qr_details ) {
			$map['bank_transfer'] = __( 'Bankovní převod / QR platba', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		if ( empty( $enabled ) ) {
			$enabled = array_keys( $map );
		}

		$methods = [];

		foreach ( $map as $key => $label ) {
			if ( in_array( $key, $enabled, true ) ) {
				$methods[] = [
					'id'    => $key,
					'title' => $label,
					'status' => $this->get_payment_status( $key ),
				];
			}
		}

		return (array) apply_filters( 'minimal_pos_payment_methods', $methods );
	}

	/**
	 * Create an order from the current POS cart.
	 *
	 * @param array<string,mixed> $data Checkout payload.
	 * @return array<string,mixed>
	 */
	public function checkout( array $data ): array {
		$this->cart_service->ensure_context();
		$this->cart_service->calculate_cart_totals();

		if ( 0 === WC()->cart->get_cart_contents_count() && empty( $this->cart_service->get_custom_items() ) ) {
			throw new RuntimeException( esc_html__( 'The cart is empty.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$payment_method = sanitize_key( (string) ( $data['payment_method'] ?? '' ) );
		$methods        = wp_list_pluck( $this->get_payment_methods(), 'title', 'id' );

		if ( ! isset( $methods[ $payment_method ] ) ) {
			throw new InvalidArgumentException( esc_html__( 'Please choose a valid payment method.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		if (class_exists('WCMS_Cart')) {
			WCMS_Cart::instance()->validate_quantities(WC()->cart->get_cart(), true, 0);
		}

		// Refuse the sale before anything (order, EET, invoice, stock, emails) is
		// created if a taxable line would be recorded without VAT.
		Minimal_POS_Tax_Guard::verify_cart( $this->cart_service );

		$order = wc_create_order(
			[
				'created_via' => 'minimal-pos',
			]
		);

		if ( ! $order instanceof WC_Order ) {
			throw new RuntimeException( esc_html__( 'Unable to create the order.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$item_id = $order->add_product(
				$product,
				(int) $cart_item['quantity'],
				[
					'variation' => $cart_item['variation'] ?? [],
					'totals'    => [
						'subtotal'     => (float) $cart_item['line_subtotal'],
						'subtotal_tax' => (float) $cart_item['line_subtotal_tax'],
						'total'        => (float) $cart_item['line_total'],
						'tax'          => (float) $cart_item['line_tax'],
						'tax_data'     => $cart_item['line_tax_data'],
					],
				]
			);

			$this->persist_cart_item_meta_to_order_item( $order, $item_id, $cart_item );
		}

		foreach ( $this->cart_service->get_custom_items() as $custom_item ) {
			$quantity = max( 1, (int) $custom_item['quantity'] );
			$gross    = (float) $custom_item['price'] * $quantity;
			$rates    = wc_tax_enabled() && ! WC()->customer->get_is_vat_exempt() ? WC_Tax::get_rates( (string) $custom_item['tax_class'], WC()->cart->get_customer() ) : [];
			$taxes    = WC_Tax::calc_tax( $gross, $rates, true );
			$item     = new WC_Order_Item_Product();
			$item->set_name( (string) $custom_item['title'] );
			$item->set_quantity( $quantity );
			$item->set_tax_class( (string) $custom_item['tax_class'] );
			$item->set_subtotal( $gross - array_sum( $taxes ) );
			$item->set_total( $gross - array_sum( $taxes ) );
			$item->set_taxes( [ 'subtotal' => $taxes, 'total' => $taxes ] );
			if ( '' !== (string) $custom_item['sku'] ) { $item->add_meta_data( 'SKU', (string) $custom_item['sku'], true ); }
			// Custom products have no stock. WooCommerce stores this marker on lines whose
			// stock was already handled, which makes stock plugins (WC Multi Stock
			// included) skip the line instead of looking for a product to allocate.
			$item->add_meta_data( '_reduced_stock', $quantity, true );
			$item->add_meta_data( '_minimal_pos_custom_item', 'yes', true );
			$order->add_item( $item );
		}

		$this->copy_cart_adjustments_to_order( $order );
		WC()->checkout()->create_order_coupon_lines( $order, WC()->cart );

		$selected_customer_id = ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : $this->cart_service->get_selected_customer_id();

		if ( $selected_customer_id > 0 ) {
			$customer = $this->customer_service->get_customer( $selected_customer_id );
			if ( $customer ) {
				$order->set_customer_id( $selected_customer_id );
				$this->apply_customer_data_to_order( $order, $customer );
			}
		}

		$order->set_currency( $this->currency_manager->get_current_currency() );
		$order->set_prices_include_tax( wc_prices_include_tax() );
		$order->update_meta_data( 'is_vat_exempt', WC()->customer->get_is_vat_exempt() ? 'yes' : 'no' );
		$order->set_payment_method( $payment_method );
		$order->set_payment_method_title( $methods[ $payment_method ] );
		$order->update_meta_data( '_minimal_pos_order', 'yes' );
		$order->update_meta_data( '_minimal_pos_cashier_id', get_current_user_id() );
		$order->update_meta_data( '_minimal_pos_cashier_name', wp_get_current_user()->display_name );
		$order->update_meta_data( '_minimal_pos_currency_source', $this->currency_manager->get_source_key() );
		$bank_reference = 'bank_transfer' === $payment_method ? $this->cart_service->get_bank_reference() : '';
		if ( '' !== $bank_reference ) {
			$order->update_meta_data( '_minimal_pos_bank_reference', $bank_reference );
		}

		$applied_coupons = WC()->cart->get_applied_coupons();
		if ( ! empty( $applied_coupons ) ) {
			$order->update_meta_data( '_minimal_pos_applied_coupons', array_values( $applied_coupons ) );
		}

		if ( ! empty( $data['order_note'] ) ) {
			$order->add_order_note( sanitize_textarea_field( (string) $data['order_note'] ) );
		}

		// Build rate records from the saved cart taxes; do not reprice the sale
		// using an order address that may differ from the POS tax context.
		$order->update_taxes();
		$order->calculate_totals( false );
		$order->save();
		$this->assign_default_order_language( $order );
		try {
			// Allocate under WCMS's lock before status hooks, receipts or invoices can run.
			// This repeats the cart check atomically to cover intervening online/POS sales.
			if (class_exists('WCMS_Order')) {
				WCMS_Order::instance()->reduce_stock_for_checkout($order->get_id());
			}
		} catch (Throwable $e) {
			$order = wc_get_order($order->get_id());
			$order->update_status('failed', 'POS stock allocation failed: ' . $e->getMessage());
			throw new RuntimeException($e->getMessage(), 0, $e);
		}
		// Reload flags and item locations saved during allocation before saving the status.
		$order = wc_get_order($order->get_id());
		$order->update_status( str_replace( 'wc-', '', $this->get_payment_status( $payment_method ) ) );

		wc_maybe_reduce_stock_levels( $order->get_id() );

		$order_data = [
			'order_id'           => $order->get_id(),
			'order_number'       => $order->get_order_number(),
			'status'             => $order->get_status(),
			'status_label'       => wc_get_order_status_name( $order->get_status() ),
			'total'              => (float) $order->get_total(),
			'total_html'         => wc_price( (float) $order->get_total(), [ 'currency' => $order->get_currency() ] ),
			'currency'           => $order->get_currency(),
			'payment_method'     => $order->get_payment_method_title(),
			'bank_reference'     => $bank_reference,
			'billing_email'      => $order->get_billing_email(),
			'invoice_email'      => Minimal_POS_Order_Service::get_invoice_email( $order ),
			'invoice_sent'       => false,
			'can_print_receipt'  => 'yes' === $this->settings->get( 'receipt_printing' ),
			'receipt_url'        => 'yes' === $this->settings->get( 'receipt_printing' ) ? Minimal_POS_Router::get_receipt_url( $order->get_id() ) : '',
			...Minimal_POS_WCPDF_Invoice_Integration::create_invoice_action( $order ),
		];

		$this->cart_service->clear_pos_state();

		do_action( 'minimal_pos_after_checkout', $order->get_id(), $order_data );

		/**
		 * Filters the checkout response payload before it is sent to the POS browser.
		 *
		 * Fires after `minimal_pos_after_checkout`, so add-ons that act synchronously
		 * on that action (e.g. a fiscalization module) can add their own result data
		 * here on the same request.
		 *
		 * @param array<string,mixed> $order_data Checkout response payload.
		 * @param WC_Order            $order Order object.
		 * @param array<string,mixed> $data Raw checkout request payload.
		 */
		return apply_filters( 'minimal_pos_checkout_response', $order_data, $order, $data );
	}

	/**
	 * Copy calculated fees (including capped discounts) and manual delivery.
	 *
	 * @param WC_Order $order Destination order.
	 */
	private function copy_cart_adjustments_to_order( WC_Order $order ): void {
		$shipping_ids = array_column( $this->cart_service->get_shipping_lines(), 'id' );
		foreach ( WC()->cart->get_fees() as $fee_key => $cart_fee ) {
			if ( 0 === strpos( (string) $fee_key, 'minimal-pos-custom-' ) ) {
				continue;
			}
			if ( in_array( $fee_key, $shipping_ids, true ) ) {
				$item = new WC_Order_Item_Shipping();
				$item->set_method_title( $cart_fee->name );
				$item->set_method_id( 'minimal_pos_manual' );
			} else {
				$item = new WC_Order_Item_Fee();
				$item->set_name( $cart_fee->name );
				$item->set_amount( $cart_fee->amount );
				$item->set_tax_status( $cart_fee->taxable ? 'taxable' : 'none' );
				$item->set_tax_class( $cart_fee->taxable ? $cart_fee->tax_class : '0' );
			}
			$item->set_total( $cart_fee->total );
			$item->set_taxes( [ 'total' => $cart_fee->tax_data ] );
			$order->add_item( $item );
		}
	}

	/**
	 * Persist custom cart item meta onto a POS-created order line item.
	 *
	 * LightPOS creates line items directly with `add_product()`, so checkout
	 * plugins that rely on WooCommerce's standard checkout hook do not get a
	 * chance to copy cart item meta automatically.
	 *
	 * @param WC_Order           $order Order object.
	 * @param int|bool           $item_id Added order item ID.
	 * @param array<string,mixed> $cart_item Cart item data.
	 * @return void
	 */
	private function persist_cart_item_meta_to_order_item( WC_Order $order, $item_id, array $cart_item ): void {
		$item_id = absint( $item_id );
		if ( $item_id <= 0 ) {
			return;
		}

		$item = $order->get_item( $item_id );
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}

		if ( class_exists( 'WCMS_Cart' ) ) {
			$location_id = isset( $cart_item[ WCMS_Cart::META_KEY ] ) ? absint( $cart_item[ WCMS_Cart::META_KEY ] ) : 0;

			if ( $location_id > 0 ) {
				$location_name   = '';
				$location_source = isset( $cart_item[ WCMS_Cart::SOURCE_META_KEY ] ) ? sanitize_key( (string) $cart_item[ WCMS_Cart::SOURCE_META_KEY ] ) : 'minimal_pos';

				if ( class_exists( 'WCMS_Location' ) ) {
					$location      = WCMS_Location::instance()->get( $location_id );
					$location_name = $location && ! empty( $location->name ) ? (string) $location->name : '';
				}

				$item->add_meta_data( WCMS_Cart::META_KEY, $location_id, true );
				$item->add_meta_data( WCMS_Cart::SOURCE_META_KEY, $location_source ? $location_source : 'minimal_pos', true );
				$item->add_meta_data( '_wcms_location_name', $location_name, true );
				$item->save();
			}
		}

		/**
		 * Fires after LightPOS persists cart item meta onto an order item.
		 *
		 * @param WC_Order_Item_Product $item Order item.
		 * @param array<string,mixed>   $cart_item Cart item data.
		 * @param WC_Order              $order Order object.
		 */
		do_action( 'minimal_pos_checkout_order_item_created', $item, $cart_item, $order );
	}

	/**
	 * Send or resend a receipt.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $email Recipient email.
	 * @return bool
	 */
	public function send_receipt( int $order_id, string $email ): bool {
		if ( ! is_email( $email ) ) {
			throw new InvalidArgumentException( esc_html__( 'Please provide a valid email address.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$sent = $this->email_service->send_receipt( $order_id, $email );
		$order = wc_get_order( $order_id );

		if ( $sent && $order instanceof WC_Order ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s is recipient email address. */
					__( 'LightPOS invoice sent manually to %s.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					$email
				)
			);
		}

		return $sent;
	}

	/**
	 * Apply customer data to order fields.
	 *
	 * @param WC_Order           $order Order.
	 * @param array<string,mixed> $customer Customer data.
	 * @return void
	 */
	private function apply_customer_data_to_order( WC_Order $order, array $customer ): void {
		foreach ( (array) $customer['billing'] as $field => $value ) {
			$method = 'set_billing_' . $field;
			if ( method_exists( $order, $method ) ) {
				$order->{$method}( (string) $value );
			}
		}

		foreach ( (array) $customer['shipping'] as $field => $value ) {
			$method = 'set_shipping_' . $field;
			if ( method_exists( $order, $method ) ) {
				$order->{$method}( (string) $value );
			}
		}

		// Every customer field configured in LightPOS settings, stored under its
		// WooCommerce order meta key (user meta billing_ic -> order _billing_ic).
		$custom_meta = (array) ( $customer['custom_meta'] ?? [] );

		foreach ( $custom_meta as $meta_key => $value ) {
			Minimal_POS_Customer_Service::set_order_customer_meta( $order, (string) $meta_key, (string) $value );
		}

		// IČ/DIČ/IČ DPH are also exposed as billing[ic|dic|icdph]; keep them on the
		// order even when they are not configured as POS customer fields.
		$legacy = [
			'billing_ic'      => 'ic',
			'billing_dic'     => 'dic',
			'billing_dic_dph' => 'icdph',
		];

		foreach ( $legacy as $meta_key => $billing_key ) {
			if ( array_key_exists( $meta_key, $custom_meta ) ) {
				continue;
			}

			Minimal_POS_Customer_Service::set_order_customer_meta( $order, $meta_key, (string) ( $customer['billing'][ $billing_key ] ?? '' ) );
		}
	}

	/**
	 * Store the site's default Polylang language on a new POS order.
	 *
	 * Polylang for WooCommerce only sets the order language during storefront
	 * checkout. Without one, invoices and emails follow whatever language is
	 * active in the current request (e.g. the cashier's frontend language).
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private function assign_default_order_language( WC_Order $order ): void {
		if ( ! class_exists( 'PLLWC_Data_Store' ) || ! function_exists( 'pll_default_language' ) || ! $order->get_id() ) {
			return;
		}

		$data_store = PLLWC_Data_Store::load( 'order_language' );
		$default    = (string) pll_default_language( 'slug' );

		if ( '' !== $default && empty( $data_store->get_language( $order->get_id() ) ) ) {
			$data_store->set_language( $order->get_id(), $default );
		}
	}

	/**
	 * Get order status for a payment method.
	 *
	 * @param string $payment_method Payment method key.
	 * @return string
	 */
	private function get_payment_status( string $payment_method ): string {
		$statuses = (array) $this->settings->get( 'payment_statuses' );
		$status   = ! empty( $statuses[ $payment_method ] ) ? (string) $statuses[ $payment_method ] : 'wc-processing';

		if (
			in_array( $payment_method, [ 'cash', 'card_terminal', 'bank_transfer', 'other' ], true ) &&
			in_array( $status, [ 'wc-completed', 'wc-processing', 'wc-on-hold', Minimal_POS_Order_Service::STATUS_COMPLETED ], true )
		) {
			return Minimal_POS_Order_Service::STATUS_COMPLETED;
		}

		return $status;
	}
}
