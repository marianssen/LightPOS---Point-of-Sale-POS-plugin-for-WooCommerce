<?php
/**
 * Stock confirmation dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog minimal-pos-dialog-compact" id="minimal-pos-stock-confirm-dialog" aria-labelledby="minimal-pos-stock-confirm-title" aria-describedby="minimal-pos-stock-confirm-message">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-stock-confirm-title"><?php esc_html_e( 'Stock warning', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-stock-confirm" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<form id="minimal-pos-stock-confirm-form" class="minimal-pos-stacked-form">
		<div class="minimal-pos-summary-card minimal-pos-stock-confirm-card">
			<p id="minimal-pos-stock-confirm-message" class="minimal-pos-stock-confirm-message"></p>
			<div class="minimal-pos-stock-confirm-grid">
				<div>
					<span class="minimal-pos-result-meta"><?php esc_html_e( 'Available stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<strong id="minimal-pos-stock-confirm-available">0</strong>
				</div>
				<div>
					<span class="minimal-pos-result-meta"><?php esc_html_e( 'Requested quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<strong id="minimal-pos-stock-confirm-requested">0</strong>
				</div>
			</div>
		</div>
		<label>
			<span><?php esc_html_e( 'Confirm quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<input type="number" min="1" step="1" id="minimal-pos-stock-confirm-quantity" name="quantity" required>
		</label>
		<div class="minimal-pos-row minimal-pos-stock-confirm-actions">
			<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="close-stock-confirm"><?php esc_html_e( 'Cancel', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			<button type="submit" class="minimal-pos-button" id="minimal-pos-stock-confirm-submit"><?php esc_html_e( 'Update quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		</div>
	</form>
</dialog>
