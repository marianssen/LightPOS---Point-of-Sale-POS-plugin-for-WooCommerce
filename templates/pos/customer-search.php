<?php
/**
 * Customer search dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-customer-search-dialog" aria-labelledby="minimal-pos-customer-search-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-customer-search-title"><?php esc_html_e( 'Customers', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<div class="minimal-pos-row">
			<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-form" data-customer-management="true"><?php esc_html_e( 'New customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-customer-search-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
		</div>
	</div>
	<form id="minimal-pos-customer-search-form" class="minimal-pos-inline-form">
		<label class="screen-reader-text" for="minimal-pos-customer-search"><?php esc_html_e( 'Search customers', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
		<input type="search" id="minimal-pos-customer-search" name="search" placeholder="<?php esc_attr_e( 'Search name, email, phone, company…', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off" enterkeyhint="search" aria-controls="minimal-pos-customer-results">
		<button type="submit" class="minimal-pos-button"><?php esc_html_e( 'Search', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</form>
	<div id="minimal-pos-customer-results" aria-live="polite"></div>
</dialog>
