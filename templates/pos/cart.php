<?php
/**
 * Cart panel.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_cart       = (array) ( $minimal_pos_args['cart'] ?? [] );
$minimal_pos_cart_items = (array) ( $minimal_pos_cart['items'] ?? [] );
$minimal_pos_cart_count = count( $minimal_pos_cart_items );
/* translators: %s is the number of items currently in the cart. */
$minimal_pos_cart_count_label = sprintf( __( 'Items in cart: %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), (string) $minimal_pos_cart_count );
?>
<section class="minimal-pos-cart">
	<div class="minimal-pos-section-heading">
		<h2 id="minimal-pos-cart-heading"><?php esc_html_e( 'Cart', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<p id="minimal-pos-cart-count" aria-live="polite" aria-label="<?php echo esc_attr( $minimal_pos_cart_count_label ); ?>"><?php echo esc_html( $minimal_pos_cart_count ); ?></p>
	</div>
	<div class="minimal-pos-selected-customer" id="minimal-pos-selected-customer">
		<div class="minimal-pos-selected-card">
			<span class="minimal-pos-result-meta"><?php esc_html_e( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<strong><?php esc_html_e( 'Guest customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></strong>
			<div class="minimal-pos-row minimal-pos-selected-actions">
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-search"><?php esc_html_e( 'Choose customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-customer-form"><?php esc_html_e( 'New customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			</div>
		</div>
	</div>
	<div id="minimal-pos-cart-items"></div>
	<div class="minimal-pos-inline-tools">
		<div class="minimal-pos-inline-tool-group">
			<button type="button" class="minimal-pos-inline-tool-toggle" id="minimal-pos-open-custom-product"><span><?php esc_html_e( 'Custom product', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><span aria-hidden="true">+</span></button>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<button type="button" class="minimal-pos-inline-tool-toggle" data-action="toggle-cart-tool" aria-expanded="false" aria-controls="minimal-pos-coupon-form"><span><?php esc_html_e( 'Coupon', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><span aria-hidden="true">+</span></button>
			<form id="minimal-pos-coupon-form" class="minimal-pos-inline-form" data-cart-tool hidden>
				<label class="screen-reader-text" for="minimal-pos-coupon-code"><?php esc_html_e( 'Discount code', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
				<input type="text" id="minimal-pos-coupon-code" name="code" placeholder="<?php esc_attr_e( 'Discount code', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off" required>
				<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Apply', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<button type="button" class="minimal-pos-inline-tool-toggle" data-action="toggle-cart-tool" aria-expanded="false" aria-controls="minimal-pos-fee-form"><span><?php esc_html_e( 'Fee', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><span aria-hidden="true">+</span></button>
			<form id="minimal-pos-fee-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked" data-cart-tool hidden>
				<div class="minimal-pos-inline-form-row">
					<label class="screen-reader-text" for="minimal-pos-fee-name"><?php esc_html_e( 'Fee name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
					<input type="text" id="minimal-pos-fee-name" name="name" placeholder="<?php esc_attr_e( 'Fee name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off" required>
					<label class="screen-reader-text" for="minimal-pos-fee-amount"><?php esc_html_e( 'Fee amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
					<input type="number" id="minimal-pos-fee-amount" step="0.01" min="0" name="amount" placeholder="<?php esc_attr_e( 'Amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" inputmode="decimal" required>
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<select name="amount_type" aria-label="<?php esc_attr_e( 'Fee type', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
						<option value="fixed_excl_tax"><?php esc_html_e( 'Excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="fixed_incl_tax" selected><?php esc_html_e( 'Incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
					</select>
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add fee', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<button type="button" class="minimal-pos-inline-tool-toggle" data-action="toggle-cart-tool" aria-expanded="false" aria-controls="minimal-pos-discount-form"><span><?php esc_html_e( 'Discount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><span aria-hidden="true">+</span></button>
			<form id="minimal-pos-discount-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked" data-cart-tool hidden>
				<div class="minimal-pos-inline-form-row">
					<label class="screen-reader-text" for="minimal-pos-discount-amount"><?php esc_html_e( 'Discount amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
					<input type="number" id="minimal-pos-discount-amount" step="0.01" min="0" name="amount" placeholder="<?php esc_attr_e( 'Amount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" inputmode="decimal" required>
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<select name="amount_type" aria-label="<?php esc_attr_e( 'Discount type', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
						<option value="fixed_excl_tax"><?php esc_html_e( 'Fixed excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="fixed_incl_tax" selected><?php esc_html_e( 'Fixed incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
						<option value="percentage"><?php esc_html_e( 'Percentage %', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
					</select>
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add discount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
		<div class="minimal-pos-inline-tool-group">
			<button type="button" class="minimal-pos-inline-tool-toggle" data-action="toggle-cart-tool" aria-expanded="false" aria-controls="minimal-pos-shipping-form"><span><?php esc_html_e( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><span aria-hidden="true">+</span></button>
			<form id="minimal-pos-shipping-form" class="minimal-pos-inline-form minimal-pos-inline-form-stacked" data-cart-tool hidden>
				<div class="minimal-pos-inline-form-row">
					<label class="screen-reader-text" for="minimal-pos-shipping-label"><?php esc_html_e( 'Shipping label', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
					<input type="text" id="minimal-pos-shipping-label" name="method_title" placeholder="<?php esc_attr_e( 'Shipping label', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" autocomplete="off" required>
					<label class="screen-reader-text" for="minimal-pos-shipping-amount"><?php esc_html_e( 'Shipping amount (incl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></label>
					<input type="number" id="minimal-pos-shipping-amount" step="0.01" min="0" name="amount" placeholder="<?php esc_attr_e( 'Shipping amount (incl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" inputmode="decimal" required>
				</div>
				<div class="minimal-pos-inline-form-row minimal-pos-inline-form-row-actions">
					<button type="submit" class="minimal-pos-button minimal-pos-button-secondary"><?php esc_html_e( 'Add shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
				</div>
			</form>
		</div>
	</div>
	<dialog class="minimal-pos-dialog" id="minimal-pos-custom-product-dialog" aria-labelledby="minimal-pos-custom-product-title">
		<div class="minimal-pos-dialog-header"><h2 id="minimal-pos-custom-product-title"><?php esc_html_e( 'Custom product', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2><button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-custom-product-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button></div>
		<form id="minimal-pos-custom-product-form" class="minimal-pos-stacked-form">
			<label><span><?php esc_html_e( 'Product title', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input name="title" type="text" required></label>
			<label><span><?php esc_html_e( 'SKU', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input name="sku" type="text"></label>
			<label><span><?php esc_html_e( 'Price incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input name="price" type="number" min="0" step="0.01" inputmode="decimal" required></label>
			<label><span><?php esc_html_e( 'VAT rate', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><select name="tax_class" id="minimal-pos-custom-product-tax-rate"></select></label>
			<button type="submit" class="minimal-pos-button"><?php esc_html_e( 'Add product', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		</form>
	</dialog>
	<div class="minimal-pos-totals" id="minimal-pos-cart-totals"></div>
	<div class="minimal-pos-cart-footer">
		<button type="button" class="minimal-pos-button minimal-pos-button-storno" id="minimal-pos-cancel-sale" <?php disabled( empty( $minimal_pos_cart_items ) ); ?>><?php esc_html_e( 'Storno', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		<button type="button" class="minimal-pos-button" id="minimal-pos-open-checkout" <?php disabled( empty( $minimal_pos_cart_items ) ); ?>><?php esc_html_e( 'Checkout', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
	</div>
</section>
