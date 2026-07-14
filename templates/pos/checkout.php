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
$minimal_pos_settings             = get_option( 'minimal_pos_settings', [] );
$minimal_pos_send_receipt_default = is_array( $minimal_pos_settings ) && ! empty( $minimal_pos_settings['send_receipt_default'] ) ? $minimal_pos_settings['send_receipt_default'] : 'yes';
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-checkout-dialog">
	<div class="minimal-pos-dialog-header">
		<h2><?php esc_html_e( 'Checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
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
		<label>
			<span><?php esc_html_e( 'Payment method', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<select name="payment_method" required>
				<?php foreach ( $minimal_pos_payment_methods as $minimal_pos_method ) : ?>
					<option value="<?php echo esc_attr( $minimal_pos_method['id'] ); ?>"><?php echo esc_html( $minimal_pos_method['title'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label>
			<span><?php esc_html_e( 'Order note', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<textarea name="order_note" rows="4"></textarea>
		</label>
		<label>
			<span><?php esc_html_e( 'Invoice email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<input type="email" name="manual_receipt_email" placeholder="<?php esc_attr_e( 'Optional for guest checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		</label>
		<label class="minimal-pos-inline-check">
				<input type="checkbox" name="send_receipt" value="1" <?php checked( 'yes', $minimal_pos_send_receipt_default ); ?>>
			<span><?php esc_html_e( 'Send invoice automatically', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		</label>
		<button type="submit" class="minimal-pos-button" id="minimal-pos-create-order" <?php disabled( empty( $minimal_pos_cart_items ) ); ?>><?php esc_html_e( 'Create order', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</form>
</dialog>
