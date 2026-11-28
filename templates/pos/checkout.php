<?php
/**
 * Checkout dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_payment_methods      = (array) ( $minimal_pos_args['payment_methods'] ?? [] );
$minimal_pos_cart                 = (array) ( $minimal_pos_args['cart'] ?? [] );
$minimal_pos_cart_items           = (array) ( $minimal_pos_cart['items'] ?? [] );
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-checkout-dialog" aria-labelledby="minimal-pos-checkout-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-checkout-title"><?php esc_html_e( 'Checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-checkout-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<form id="minimal-pos-checkout-form" class="minimal-pos-stacked-form">
		<div class="minimal-pos-customer-actions">
			<div id="minimal-pos-checkout-customer"></div>
			<div class="minimal-pos-row">
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" id="minimal-pos-choose-customer"><?php esc_html_e( 'Choose customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" id="minimal-pos-new-customer"><?php esc_html_e( 'New customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			</div>
		</div>
		<div class="minimal-pos-checkout-total">
			<span><?php esc_html_e( 'Total', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<strong id="minimal-pos-checkout-total"><?php echo wp_kses_post( (string) ( $minimal_pos_cart['totals']['total_html'] ?? '' ) ); ?></strong>
		</div>
		<fieldset class="minimal-pos-payment-methods">
			<legend><?php esc_html_e( 'Payment method', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></legend>
			<?php foreach ( $minimal_pos_payment_methods as $minimal_pos_index => $minimal_pos_method ) : ?>
				<label class="minimal-pos-payment-method-option">
					<input type="radio" name="payment_method" value="<?php echo esc_attr( $minimal_pos_method['id'] ); ?>" <?php checked( 0, $minimal_pos_index ); ?> required>
					<span><?php echo esc_html( $minimal_pos_method['title'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<div id="minimal-pos-qr-payment" class="minimal-pos-qr-payment" hidden></div>
		<div class="minimal-pos-cash-payment" id="minimal-pos-cash-payment" hidden>
			<label>
				<span><?php esc_html_e( 'Přijatá hotovost', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
				<input type="number" name="cash_received" min="0" step="0.01" inputmode="decimal" autocomplete="off">
			</label>
			<p class="minimal-pos-cash-change" id="minimal-pos-cash-change" aria-live="polite" hidden></p>
		</div>
		<label>
			<span><?php esc_html_e( 'Order note', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<textarea name="order_note" rows="4"></textarea>
		</label>
		<div class="minimal-pos-checkout-actions">
			<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="close-dialog" data-target="minimal-pos-checkout-dialog"><?php esc_html_e( 'Zrušit', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			<button type="submit" class="minimal-pos-button" id="minimal-pos-create-order" <?php disabled( empty( $minimal_pos_cart_items ) ); ?>><?php esc_html_e( 'Zaznamenat platbu', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		</div>
	</form>
</dialog>
