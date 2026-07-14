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
			'card_terminal' => __( 'Card terminal', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'bank_transfer' => __( 'Bank transfer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			'other'         => __( 'Other', 'lightpos-point-of-sale-pos-for-woocommerce' ),
		];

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
		WC()->cart->calculate_totals();

		if ( 0 === WC()->cart->get_cart_contents_count() ) {
			throw new RuntimeException( esc_html__( 'The cart is empty.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$payment_method = sanitize_key( (string) ( $data['payment_method'] ?? '' ) );
		$methods        = wp_list_pluck( $this->get_payment_methods(), 'title', 'id' );

		if ( ! isset( $methods[ $payment_method ] ) ) {
			throw new InvalidArgumentException( esc_html__( 'Please choose a valid payment method.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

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
					],
				]
			);

			$this->persist_cart_item_meta_to_order_item( $order, $item_id, $cart_item );
		}

		foreach ( $this->cart_service->get_fee_lines() as $fee_line ) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name( (string) $fee_line['name'] );
			$amount = $this->cart_service->get_fee_line_total( $fee_line );
			if ( 'discount' === $fee_line['type'] ) {
				$amount *= -1;
			}
			$fee->set_total( $amount );
			$fee->set_tax_status( 'taxable' );
			$fee->set_tax_class( (string) ( $fee_line['tax_class'] ?? '' ) );
			$order->add_item( $fee );
		}

		foreach ( $this->cart_service->get_shipping_lines() as $shipping_line ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_method_title( (string) $shipping_line['method_title'] );
			$item->set_total( (float) $shipping_line['amount'] );
			$order->add_item( $item );
		}

		$selected_customer_id = ! empty( $data['customer_id'] ) ? absint( $data['customer_id'] ) : $this->cart_service->get_selected_customer_id();
		$manual_email         = sanitize_email( (string) ( $data['manual_receipt_email'] ?? '' ) );

		if ( $selected_customer_id > 0 ) {
			$customer = $this->customer_service->get_customer( $selected_customer_id );
			if ( $customer ) {
				$order->set_customer_id( $selected_customer_id );
				$this->apply_customer_data_to_order( $order, $customer );
			}
		} elseif ( $manual_email ) {
			$order->set_billing_email( $manual_email );
		}

		$order->set_currency( $this->currency_manager->get_current_currency() );
		$order->set_payment_method( $payment_method );
		$order->set_payment_method_title( $methods[ $payment_method ] );
		$order->update_meta_data( '_minimal_pos_order', 'yes' );
		$order->update_meta_data( '_minimal_pos_cashier_id', get_current_user_id() );
		$order->update_meta_data( '_minimal_pos_cashier_name', wp_get_current_user()->display_name );
		$order->update_meta_data( '_minimal_pos_currency_source', $this->currency_manager->get_source_key() );

		$applied_coupons = WC()->cart->get_applied_coupons();
		if ( ! empty( $applied_coupons ) ) {
			$order->update_meta_data( '_minimal_pos_applied_coupons', array_values( $applied_coupons ) );
		}

		if ( ! empty( $data['order_note'] ) ) {
			$order->add_order_note( sanitize_textarea_field( (string) $data['order_note'] ) );
		}

		$order->calculate_totals( false );
		$order->save();
		$order->update_status( str_replace( 'wc-', '', $this->get_payment_status( $payment_method ) ) );

		if ( class_exists( 'WCMS_Order' ) ) {
			WCMS_Order::instance()->reduce_stock_for_order( $order->get_id() );
		}

		wc_maybe_reduce_stock_levels( $order->get_id() );

		$send_receipt = ! empty( $data['send_receipt'] );
		$recipient    = $manual_email ? $manual_email : $order->get_billing_email();
		$invoice_sent = false;
		if ( $send_receipt && $recipient && is_email( $recipient ) ) {
			$this->email_service->send_receipt( $order->get_id(), $recipient );
			$invoice_sent = true;
			$order->add_order_note(
				sprintf(
					/* translators: %s is recipient email address. */
					__( 'LightPOS invoice sent to %s.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					$recipient
				)
			);
		}

		$order_data = [
			'order_id'           => $order->get_id(),
			'order_number'       => $order->get_order_number(),
			'status'             => $order->get_status(),
			'status_label'       => wc_get_order_status_name( $order->get_status() ),
			'total'              => (float) $order->get_total(),
			'total_html'         => wc_price( (float) $order->get_total(), [ 'currency' => $order->get_currency() ] ),
			'currency'           => $order->get_currency(),
			'payment_method'     => $order->get_payment_method_title(),
			'billing_email'      => $order->get_billing_email(),
			'invoice_email'      => $recipient,
			'invoice_sent'       => $invoice_sent,
			'can_print_receipt'  => 'yes' === $this->settings->get( 'receipt_printing' ),
			'receipt_url'        => 'yes' === $this->settings->get( 'receipt_printing' ) ? Minimal_POS_Router::get_receipt_url( $order->get_id() ) : '',
		];

		$this->cart_service->clear_pos_state();

		do_action( 'minimal_pos_after_checkout', $order->get_id(), $order_data );

		return $order_data;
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

		foreach ( (array) ( $customer['custom_meta'] ?? [] ) as $meta_key => $value ) {
			$meta_key = sanitize_key( (string) $meta_key );

			if ( '' === $meta_key ) {
				continue;
			}

			$order->update_meta_data( $meta_key, (string) $value );
		}

		$order->update_meta_data( 'billing_ic', (string) ( $customer['billing']['ic'] ?? '' ) );
		$order->update_meta_data( 'billing_dic', (string) ( $customer['billing']['dic'] ?? '' ) );
		$order->update_meta_data( 'billing_dic_dph', (string) ( $customer['billing']['icdph'] ?? '' ) );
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
			in_array( $payment_method, [ 'cash', 'card_terminal', 'other' ], true ) &&
			in_array( $status, [ 'wc-completed', 'wc-processing', Minimal_POS_Order_Service::STATUS_COMPLETED ], true )
		) {
			return Minimal_POS_Order_Service::STATUS_COMPLETED;
		}

		return $status;
	}
}
