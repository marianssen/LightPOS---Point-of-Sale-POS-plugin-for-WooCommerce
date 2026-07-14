<?php
/**
 * Customer search dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-customer-search-dialog">
	<div class="minimal-pos-dialog-header">
		<h2><?php esc_html_e( 'Customers', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-customer-search-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<form id="minimal-pos-customer-search-form" class="minimal-pos-inline-form">
		<input type="search" name="search" placeholder="<?php esc_attr_e( 'Search name, email, phone, company…', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off">
		<button type="submit" class="minimal-pos-button"><?php esc_html_e( 'Search', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</form>
	<div id="minimal-pos-customer-results"></div>
</dialog>

