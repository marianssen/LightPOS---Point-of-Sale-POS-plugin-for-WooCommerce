<?php
/**
 * POS header.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<header class="minimal-pos-header">
	<div class="minimal-pos-branding">
		<div class="minimal-pos-branding-text">
			<p class="minimal-pos-kicker"><?php esc_html_e( 'WooCommerce', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<h1><?php esc_html_e( 'LightPOS', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h1>
		</div>
		<a class="minimal-pos-button minimal-pos-button-secondary minimal-pos-admin-return" href="<?php echo esc_url( (string) ( $minimal_pos_args['admin_url'] ?? admin_url() ) ); ?>"><?php esc_html_e( 'Wordpress admin', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></a>
	</div>
	<div class="minimal-pos-toolbar">
		<button type="button" class="minimal-pos-button minimal-pos-button-secondary" id="minimal-pos-open-orders"><?php esc_html_e( 'Orders', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		<label class="minimal-pos-search">
			<span class="screen-reader-text"><?php esc_html_e( 'Search products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<input type="search" id="minimal-pos-search" placeholder="<?php esc_attr_e( 'Search title, content, SKU…', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off">
		</label>
		<button type="button" class="minimal-pos-icon-button minimal-pos-settings-trigger" id="minimal-pos-open-settings" aria-label="<?php esc_attr_e( 'Settings', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">⚙</button>
		<div class="minimal-pos-user"><?php echo esc_html( wp_get_current_user()->display_name ); ?></div>
	</div>
</header>
