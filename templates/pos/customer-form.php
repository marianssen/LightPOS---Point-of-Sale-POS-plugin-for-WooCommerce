<?php
/**
 * Customer form dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_customer_meta_fields = (array) ( $minimal_pos_args['customer_meta_fields'] ?? [] );
?>
<dialog class="minimal-pos-dialog minimal-pos-dialog-wide" id="minimal-pos-customer-form-dialog">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-customer-form-title"><?php esc_html_e( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-customer-form-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<form id="minimal-pos-customer-form" class="minimal-pos-customer-form">
		<input type="hidden" name="context" value="customer">
		<input type="hidden" name="order_id" value="">
		<input type="hidden" name="customer_id" value="">
		<div class="minimal-pos-form-section">
			<div class="minimal-pos-form-section-heading">
				<h3><?php esc_html_e( 'Billing details', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h3>
			</div>
			<div class="minimal-pos-form-grid">
				<label><span><?php esc_html_e( 'Email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="email" name="email"></label>
				<label><span><?php esc_html_e( 'Billing first name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[first_name]"></label>
				<label><span><?php esc_html_e( 'Billing last name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[last_name]"></label>
				<label><span><?php esc_html_e( 'Billing company', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[company]"></label>
				<label><span><?php esc_html_e( 'Billing phone', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[phone]"></label>
				<label><span><?php esc_html_e( 'Billing email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="email" name="billing[email]"></label>
				<label><span><?php esc_html_e( 'Billing address 1', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[address_1]"></label>
				<label><span><?php esc_html_e( 'Billing address 2', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[address_2]"></label>
				<label><span><?php esc_html_e( 'Billing city', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[city]"></label>
				<label><span><?php esc_html_e( 'Billing postcode', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[postcode]"></label>
				<label><span><?php esc_html_e( 'Billing country', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[country]"></label>
				<label><span><?php esc_html_e( 'Billing state', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[state]"></label>
					<?php foreach ( $minimal_pos_customer_meta_fields as $minimal_pos_field ) : ?>
						<?php if ( ! empty( $minimal_pos_field['meta_key'] ) ) : ?>
							<label><span><?php echo esc_html( (string) $minimal_pos_field['title'] ); ?></span><input type="text" name="custom_meta[<?php echo esc_attr( (string) $minimal_pos_field['meta_key'] ); ?>]"></label>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="minimal-pos-form-section">
			<div class="minimal-pos-form-section-heading">
				<h3><?php esc_html_e( 'Shipping details', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h3>
			</div>
			<div class="minimal-pos-form-grid">
			<label><span><?php esc_html_e( 'Shipping first name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[first_name]"></label>
			<label><span><?php esc_html_e( 'Shipping last name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[last_name]"></label>
			<label><span><?php esc_html_e( 'Shipping company', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[company]"></label>
			<label><span><?php esc_html_e( 'Shipping address 1', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[address_1]"></label>
			<label><span><?php esc_html_e( 'Shipping address 2', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[address_2]"></label>
			<label><span><?php esc_html_e( 'Shipping city', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[city]"></label>
			<label><span><?php esc_html_e( 'Shipping postcode', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[postcode]"></label>
			<label><span><?php esc_html_e( 'Shipping country', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[country]"></label>
			<label><span><?php esc_html_e( 'Shipping state', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[state]"></label>
			</div>
		</div>
		<button type="submit" class="minimal-pos-button"><?php esc_html_e( 'Save customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</form>
</dialog>
