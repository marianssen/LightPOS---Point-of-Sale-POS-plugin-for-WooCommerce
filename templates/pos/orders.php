<?php
/**
 * POS orders dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog minimal-pos-dialog-wide" id="minimal-pos-orders-dialog" aria-labelledby="minimal-pos-orders-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-orders-title"><?php esc_html_e( 'POS orders', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-orders-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<div class="minimal-pos-orders-shell">
		<div class="minimal-pos-orders-list-panel">
			<form id="minimal-pos-orders-filter-form" class="minimal-pos-stacked-form">
				<label>
					<span><?php esc_html_e( 'Search POS orders', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<input type="search" name="search" placeholder="<?php esc_attr_e( 'Order no., customer, email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off">
				</label>
				<label>
					<span><?php esc_html_e( 'Status', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<select name="status" id="minimal-pos-orders-status-filter">
						<option value=""><?php esc_html_e( 'All statuses', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
					</select>
				</label>
			</form>
			<div id="minimal-pos-orders-list" class="minimal-pos-orders-list" aria-live="polite"></div>
		</div>
		<div id="minimal-pos-order-detail" class="minimal-pos-order-detail" tabindex="-1">
			<p class="minimal-pos-muted"><?php esc_html_e( 'Select a POS order to view and manage it.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
		</div>
	</div>
</dialog>
