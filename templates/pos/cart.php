<?php
/**
 * Cart panel.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_cart = (array) ( $minimal_pos_args['cart'] ?? [] );
$minimal_pos_cart_items = (array) ( $minimal_pos_cart['items'] ?? [] );
?>
<section class="minimal-pos-cart">
	<div class="minimal-pos-section-heading">
		<h2><?php esc_html_e( 'Cart', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<p id="minimal-pos-cart-count"><?php echo esc_html( count( $minimal_pos_cart_items ) ); ?></p>
	</div>
	<div class="minimal-pos-selected-customer" id="minimal-pos-selected-customer"></div>
	<div id="minimal-pos-cart-items"></div>
	<div class="minimal-pos-inline-tools">
		<div class="minimal-pos-inline-tool-group">
			<p class="minimal-pos-inline-tool-label"><?php esc_html_e( 'Coupon', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<form id="minimal-pos-coupon-form" class="minimal-pos-inline-form">
				<input type="text" name="code" placeholder="<?php esc_attr_e( 'Discount code', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Apply', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<p class="minimal-pos-inline-tool-label"><?php esc_html_e( 'Fee', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<form id="minimal-pos-fee-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked">
				<div class="minimal-pos-inline-form-row">
					<input type="text" name="name" placeholder="<?php esc_attr_e( 'Fee name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
					<input type="number" step="0.01" name="amount" placeholder="<?php esc_attr_e( 'Amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<select name="amount_type" aria-label="<?php esc_attr_e( 'Fee type', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
						<option value="fixed_excl_tax"><?php esc_html_e( 'Excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="fixed_incl_tax"><?php esc_html_e( 'Incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
					</select>
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add fee', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<p class="minimal-pos-inline-tool-label"><?php esc_html_e( 'Discount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<form id="minimal-pos-discount-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked">
				<div class="minimal-pos-inline-form-row">
					<input type="text" name="name" placeholder="<?php esc_attr_e( 'Discount name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
					<input type="number" step="0.01" name="amount" placeholder="<?php esc_attr_e( 'Amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<select name="amount_type" aria-label="<?php esc_attr_e( 'Discount type', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
						<option value="fixed_excl_tax"><?php esc_html_e( 'Fixed excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="fixed_incl_tax"><?php esc_html_e( 'Fixed incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="percentage"><?php esc_html_e( 'Percentage %', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
					</select>
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add discount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<p class="minimal-pos-inline-tool-label"><?php esc_html_e( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<form id="minimal-pos-shipping-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked">
				<div class="minimal-pos-inline-form-row">
					<input type="text" name="method_title" placeholder="<?php esc_attr_e( 'Shipping label', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
					<input type="number" step="0.01" name="amount" placeholder="<?php esc_attr_e( 'Amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
	</div>
	<div class="minimal-pos-totals" id="minimal-pos-cart-totals"></div>
	<div class="minimal-pos-cart-footer">
		<button type="button" class="minimal-pos-button" id="minimal-pos-open-checkout" <?php disabled( empty( $minimal_pos_cart_items ) ); ?>><?php esc_html_e( 'Checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</div>
</section>
