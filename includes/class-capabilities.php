<?php
/**
 * Capability and role management.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles POS capabilities.
 */
class Minimal_POS_Capabilities {

	/**
	 * Get all capabilities.
	 *
	 * @return string[]
	 */
	public static function get_capabilities(): array {
		$capabilities = [
			'minimal_pos_access',
			'minimal_pos_view_products',
			'minimal_pos_manage_cart',
			'minimal_pos_checkout',
			'minimal_pos_manage_customers',
			'minimal_pos_manage_orders',
			'minimal_pos_apply_discounts',
			'minimal_pos_add_fees',
			'minimal_pos_add_shipping',
			'minimal_pos_send_receipts',
		];

		return (array) apply_filters( 'minimal_pos_capabilities', $capabilities );
	}

	/**
	 * Add role and capabilities.
	 *
	 * @return void
	 */
	public static function add_roles(): void {
		add_role(
			'minimal_pos_cashier',
			__( 'POS Cashier', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			[
				'read' => true,
			]
		);

		$roles = [ 'administrator', 'shop_manager', 'minimal_pos_cashier' ];
		$caps  = self::get_capabilities();

		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );

			if ( ! $role instanceof WP_Role ) {
				continue;
			}

			foreach ( $caps as $capability ) {
				$role->add_cap( $capability );
			}
		}
	}
}
