<?php

/**
 * Capability and role management.
 *
 * @package Minimal_POS
 */

defined('ABSPATH') || exit;

/**
 * Handles POS capabilities.
 */
class Minimal_POS_Capabilities
{

	/**
	 * Get all capabilities.
	 *
	 * @return string[]
	 */
	public static function get_capabilities(): array
	{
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

		return (array) apply_filters('minimal_pos_capabilities', $capabilities);
	}

	/**
	 * WooCommerce's own order-management capabilities, granted to the
	 * Cashier role specifically (administrator/shop_manager already have
	 * these via WooCommerce's own default role setup, so there's no need
	 * to touch those roles here). This deliberately excludes every
	 * `delete_*` order capability - a Cashier can view, edit, and create
	 * orders in wp-admin, but never delete one. WooCommerce reuses these
	 * same capability names for both its legacy (custom-post-type) and
	 * HPOS (custom-order-tables) order storage, so this list applies
	 * either way.
	 *
	 * @return string[]
	 */
	public static function get_cashier_order_capabilities(): array
	{
		$capabilities = [
			'edit_shop_orders',
			'edit_others_shop_orders',
			'edit_private_shop_orders',
			'edit_published_shop_orders',
			'publish_shop_orders',
			'read_private_shop_orders',
		];

		return (array) apply_filters('minimal_pos_cashier_order_capabilities', $capabilities);
	}

	/**
	 * WooCommerce product-management capabilities, granted to the Cashier role
	 * so cashiers can create and edit products (including variations, which map
	 * to the product capabilities) in wp-admin. Like the order capabilities,
	 * this deliberately excludes every `delete_*` capability, so a Cashier can
	 * never trash or permanently delete a product.
	 *
	 * Also includes `upload_files` (product images/gallery) and the term
	 * capabilities needed to assign existing categories/tags and create new
	 * ones from the product editor. Managing or deleting terms from the
	 * Categories/Tags screens (`manage_product_terms`, `delete_product_terms`)
	 * is not granted.
	 *
	 * @return string[]
	 */
	public static function get_cashier_product_capabilities(): array
	{
		$capabilities = [
			'edit_products',
			'edit_others_products',
			'edit_private_products',
			'edit_published_products',
			'publish_products',
			'read_private_products',
			'upload_files',
			'assign_product_terms',
			'edit_product_terms',
		];

		return (array) apply_filters('minimal_pos_cashier_product_capabilities', $capabilities);
	}

	/**
	 * Capabilities for third-party stock tooling, granted to the Cashier role.
	 *
	 * `wcms_manage_stock` unlocks the "Správa zásob" screen of the
	 * WC Multi-Stock Locations plugin without granting the broad
	 * `manage_woocommerce` capability (which would also expose WooCommerce
	 * settings, status and reports).
	 *
	 * @return string[]
	 */
	public static function get_cashier_stock_capabilities(): array
	{
		$capabilities = [
			'wcms_manage_stock',
		];

		return (array) apply_filters('minimal_pos_cashier_stock_capabilities', $capabilities);
	}

	/**
	 * Add role and capabilities.
	 *
	 * @return void
	 */
	public static function add_roles(): void
	{
		add_filter('woocommerce_prevent_admin_access', [self::class, 'allow_cashier_admin_access']);
		add_action('admin_menu', [self::class, 'allow_cashier_new_order_page'], PHP_INT_MAX);
		add_action('wp_dashboard_setup', [self::class, 'remove_cashier_dashboard_widgets'], PHP_INT_MAX);

		add_role(
			'minimal_pos_cashier',
			__('POS Cashier', 'lightpos-point-of-sale-pos-for-woocommerce'),
			[
				'read' => true,
			]
		);

		$roles = ['administrator', 'shop_manager', 'minimal_pos_cashier'];
		$caps  = self::get_capabilities();

		foreach ($roles as $role_name) {
			$role = get_role($role_name);

			if (! $role instanceof WP_Role) {
				continue;
			}

			foreach ($caps as $capability) {
				$role->add_cap($capability);
			}
		}

		$cashier_role = get_role('minimal_pos_cashier');

		if ($cashier_role instanceof WP_Role) {
			$cashier_caps = array_merge(
				self::get_cashier_order_capabilities(),
				self::get_cashier_product_capabilities(),
				self::get_cashier_stock_capabilities()
			);

			foreach (array_unique($cashier_caps) as $capability) {
				$cashier_role->add_cap($capability);
			}
		}
	}

	/**
	 * Let POS cashiers reach wp-admin pages for which WordPress grants them a
	 * capability. WooCommerce otherwise redirects users without the broad
	 * `edit_posts`, `manage_woocommerce`, or `view_admin_dashboard` capability
	 * before WordPress can evaluate the order-specific capabilities assigned
	 * above.
	 *
	 * This does not grant access to other admin screens: their normal
	 * per-screen capability checks remain in force.
	 *
	 * @param bool $prevent_access Whether WooCommerce should block wp-admin.
	 * @return bool
	 */
	public static function allow_cashier_admin_access(bool $prevent_access): bool
	{
		if ($prevent_access && current_user_can('minimal_pos_manage_orders')) {
			return false;
		}

		return $prevent_access;
	}

	/**
	 * Keep WordPress's generic Posts menu from blocking the new-order route.
	 *
	 * Core records `post-new.php` as unavailable when a user cannot edit normal
	 * posts. That marker is also consulted for `post-new.php?post_type=shop_order`
	 * before the order post type's own `edit_shop_orders` check runs. The marker
	 * is keyed by file, so removing it also covers `post-new.php?post_type=product`.
	 *
	 * @return void
	 */
	public static function allow_cashier_new_order_page(): void
	{
		if (! current_user_can('minimal_pos_manage_orders')) {
			return;
		}

		global $_wp_submenu_nopriv;
		unset($_wp_submenu_nopriv['edit.php']['post-new.php']);
	}

	/**
	 * Hide WooCommerce widgets that require store-management and reports access.
	 *
	 * @return void
	 */
	public static function remove_cashier_dashboard_widgets(): void
	{
		if (! current_user_can('minimal_pos_manage_orders')) {
			return;
		}

		remove_meta_box('woocommerce_dashboard_status', 'dashboard', 'normal');
		remove_meta_box('woocommerce_dashboard_recent_reviews', 'dashboard', 'normal');
	}
}
