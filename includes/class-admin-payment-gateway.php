<?php
/**
 * Display-only gateway for a POS payment method in the order admin.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registered only on the WooCommerce order edit screen (see
 * Minimal_POS_Payment_Labels::register_admin_gateways()); never offered at checkout.
 */
class Minimal_POS_Admin_Payment_Gateway extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 *
	 * @param string $id    POS payment method ID (cash, card_terminal, bank_transfer).
	 * @param string $title Label, e.g. "POS – Cash".
	 */
	public function __construct( string $id, string $title ) {
		$this->id                 = $id;
		$this->title              = $title;
		$this->method_title       = $title;
		$this->method_description = '';
		$this->has_fields         = false;
		$this->supports           = [];
		$this->enabled            = 'yes';
	}

	/**
	 * Never available on the storefront.
	 *
	 * @return bool
	 */
	public function is_available() {
		return false;
	}

	/**
	 * Not a real payment gateway.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string,string>
	 */
	public function process_payment( $order_id ) {
		return [ 'result' => 'failure' ];
	}
}
