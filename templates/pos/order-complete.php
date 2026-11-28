<?php
/**
 * Order complete dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-order-complete-dialog" aria-labelledby="minimal-pos-order-complete-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-order-complete-title"><?php esc_html_e( 'Order complete', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-order-complete-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<div id="minimal-pos-order-complete-content"></div>
</dialog>
