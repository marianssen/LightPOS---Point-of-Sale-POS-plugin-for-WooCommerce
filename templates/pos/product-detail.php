<?php
/**
 * Product detail dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-product-dialog" aria-labelledby="minimal-pos-product-dialog-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-product-dialog-title"><?php esc_html_e( 'Product detail', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-product-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<div id="minimal-pos-product-detail"></div>
</dialog>
