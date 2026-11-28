<?php
/**
 * Plugin Name: LightPOS - Pokladní systém (POS) pro WooCommerce
 * Plugin URI: https://github.com/marianssen/LightPOS---Point-of-Sale-POS-plugin-for-WooCommerce
 * Description: Přizpůsobitelný pokladní systém WooCommerce s EET 2.0, účtenkami, fakturami a rychlým pokladním rozhraním.
 * Version: 0.1.57
 * Author: Marián Rehák
 * Author URI: https://marianrehak.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lightpos-point-of-sale-pos-for-woocommerce
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * WC requires at least: 8.2
 * WC tested up to: 10.6
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

define( 'MINIMAL_POS_FILE', __FILE__ );
define( 'MINIMAL_POS_PATH', plugin_dir_path( __FILE__ ) );
define( 'MINIMAL_POS_URL', plugin_dir_url( __FILE__ ) );
define( 'MINIMAL_POS_VERSION', '0.1.57' );

/**
 * Autoload LightPOS classes.
 *
 * @param string $class Class name.
 * @return void
 */
function minimal_pos_autoload( string $class ): void {
	$map = [
		'Minimal_POS_Plugin'                    => MINIMAL_POS_PATH . 'includes/class-plugin.php',
		'Minimal_POS_Activator'                 => MINIMAL_POS_PATH . 'includes/class-activator.php',
		'Minimal_POS_Capabilities'              => MINIMAL_POS_PATH . 'includes/class-capabilities.php',
		'Minimal_POS_Router'                    => MINIMAL_POS_PATH . 'includes/class-router.php',
		'Minimal_POS_Assets'                    => MINIMAL_POS_PATH . 'includes/class-assets.php',
		'Minimal_POS_Settings'                  => MINIMAL_POS_PATH . 'includes/class-settings.php',
		'Minimal_POS_Template_Loader'           => MINIMAL_POS_PATH . 'includes/class-template-loader.php',
		'Minimal_POS_Product_Repository'        => MINIMAL_POS_PATH . 'includes/class-product-repository.php',
		'Minimal_POS_Cart_Service'              => MINIMAL_POS_PATH . 'includes/class-cart-service.php',
		'Minimal_POS_Customer_Service'          => MINIMAL_POS_PATH . 'includes/class-customer-service.php',
		'Minimal_POS_Checkout_Service'          => MINIMAL_POS_PATH . 'includes/class-checkout-service.php',
		'Minimal_POS_Order_Service'             => MINIMAL_POS_PATH . 'includes/class-order-service.php',
		'Minimal_POS_Email_Service'             => MINIMAL_POS_PATH . 'includes/class-email-service.php',
		'Minimal_POS_REST_Controller'           => MINIMAL_POS_PATH . 'includes/class-rest-controller.php',
		'Minimal_POS_Currency_Manager'          => MINIMAL_POS_PATH . 'includes/class-currency-manager.php',
		'Minimal_POS_Profiler'                  => MINIMAL_POS_PATH . 'includes/class-profiler.php',
		'Minimal_POS_Tax_Location'              => MINIMAL_POS_PATH . 'includes/class-tax-location.php',
		'Minimal_POS_Payment_Labels'            => MINIMAL_POS_PATH . 'includes/class-payment-labels.php',
		'Minimal_POS_Tax_Guard'                 => MINIMAL_POS_PATH . 'includes/class-tax-guard.php',
		'Minimal_POS_Tax_Guard_Exception'       => MINIMAL_POS_PATH . 'includes/class-tax-guard.php',
		'Minimal_POS_WCMS_Stock_Integration'    => MINIMAL_POS_PATH . 'includes/integrations/class-wcms-stock-integration.php',
		'Minimal_POS_WCPDF_Invoice_Integration' => MINIMAL_POS_PATH . 'includes/integrations/class-wcpdf-invoice-integration.php',
		'Minimal_POS_Currency_Adapter'          => MINIMAL_POS_PATH . 'includes/interfaces/interface-currency-adapter.php',
		'Minimal_POS_Default_Currency_Adapter'  => MINIMAL_POS_PATH . 'includes/currency/class-default-currency-adapter.php',
		'Minimal_POS_CURCY_Currency_Adapter'    => MINIMAL_POS_PATH . 'includes/currency/class-curcy-currency-adapter.php',
		'Minimal_POS_FOX_Currency_Adapter'      => MINIMAL_POS_PATH . 'includes/currency/class-fox-currency-adapter.php',
		'Minimal_POS_WC_Email_Receipt'          => MINIMAL_POS_PATH . 'includes/emails/class-wc-email-minimal-pos-receipt.php',
	];

	if ( isset( $map[ $class ] ) && is_readable( $map[ $class ] ) ) {
		require_once $map[ $class ];
	}
}

spl_autoload_register( 'minimal_pos_autoload' );

register_activation_hook( MINIMAL_POS_FILE, [ 'Minimal_POS_Activator', 'activate' ] );
register_deactivation_hook( MINIMAL_POS_FILE, [ 'Minimal_POS_Activator', 'deactivate' ] );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				MINIMAL_POS_FILE,
				true
			);
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		Minimal_POS_Plugin::instance()->boot();
	},
	20
);
