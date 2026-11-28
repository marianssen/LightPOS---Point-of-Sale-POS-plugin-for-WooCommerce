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
	</div>
	<div class="minimal-pos-toolbar">
		<button type="button" class="minimal-pos-button minimal-pos-toolbar-action" id="minimal-pos-open-orders">
			<svg class="minimal-pos-toolbar-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="M6 3h12v18H6V3Zm3 4v2h6V7H9Zm0 4v2h6v-2H9Zm0 4v2h4v-2H9Z"/></svg>
			<span><?php esc_html_e( 'Orders', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		</button>
		<button type="button" class="minimal-pos-button minimal-pos-toolbar-action" id="minimal-pos-open-customers">
			<svg class="minimal-pos-toolbar-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8c0-3.87 3.13-7 7-7s7 3.13 7 7H5Z"/></svg>
			<span><?php esc_html_e( 'Customers', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		</button>
		<button type="button" class="minimal-pos-button minimal-pos-toolbar-action minimal-pos-settings-trigger" id="minimal-pos-open-settings">
			<svg class="minimal-pos-settings-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path d="m19.43 12.98 1.34-1.04-1.5-2.6-1.6.65a6.9 6.9 0 0 0-1.12-.65L16.3 7.7h-3l-.25 1.64a6.9 6.9 0 0 0-1.12.65l-1.6-.65-1.5 2.6 1.34 1.04a6.46 6.46 0 0 0 0 1.3l-1.34 1.04 1.5 2.6 1.6-.65c.35.27.72.49 1.12.65l.25 1.64h3l.25-1.64c.4-.16.77-.38 1.12-.65l1.6.65 1.5-2.6-1.34-1.04c.06-.43.06-.87 0-1.3ZM14.8 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8Z"/></svg>
			<span><?php esc_html_e( 'Settings', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		</button>
		<a class="minimal-pos-button minimal-pos-button-secondary minimal-pos-toolbar-action minimal-pos-admin-return" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-orders' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WooCommerce', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></a>
		<div class="minimal-pos-user">
			<span class="minimal-pos-user-label"><?php esc_html_e( 'POS Cashier', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>:</span>
			<strong class="minimal-pos-user-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></strong>
		</div>
	</div>
</header>
