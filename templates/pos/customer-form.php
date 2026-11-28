<?php
/**
 * Customer form dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_customer_meta_fields = (array) ( $minimal_pos_args['customer_meta_fields'] ?? [] );

// Same country lists WooCommerce uses for its own billing/shipping fields, so
// the stored value is always an ISO code (CZ, SK, …) that taxes, shipping
// zones, address formats and invoices understand.
$minimal_pos_wc_countries        = function_exists( 'WC' ) && WC()->countries ? WC()->countries : null;
$minimal_pos_billing_countries   = $minimal_pos_wc_countries ? (array) $minimal_pos_wc_countries->get_allowed_countries() : [];
$minimal_pos_shipping_countries  = $minimal_pos_wc_countries ? (array) $minimal_pos_wc_countries->get_shipping_countries() : [];
$minimal_pos_base_country        = $minimal_pos_wc_countries ? (string) $minimal_pos_wc_countries->get_base_country() : '';

// Regions per country, exactly as WooCommerce's checkout uses them: a list
// becomes a dropdown, an empty list (e.g. CZ, SK) or a locale marked "hidden"
// hides the field, and a country WooCommerce has no data for gets a text input.
$minimal_pos_state_config = [ 'states' => [], 'hidden' => [] ];
if ( $minimal_pos_wc_countries ) {
	foreach ( array_merge( (array) $minimal_pos_wc_countries->get_allowed_country_states(), (array) $minimal_pos_wc_countries->get_shipping_country_states() ) as $minimal_pos_code => $minimal_pos_states ) {
		$minimal_pos_state_config['states'][ $minimal_pos_code ] = is_array( $minimal_pos_states )
			? array_map( static function ( $name ) { return html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ); }, $minimal_pos_states )
			: [];
	}
	foreach ( (array) $minimal_pos_wc_countries->get_country_locale() as $minimal_pos_code => $minimal_pos_locale ) {
		if ( ! empty( $minimal_pos_locale['state']['hidden'] ) && ( isset( $minimal_pos_billing_countries[ $minimal_pos_code ] ) || isset( $minimal_pos_shipping_countries[ $minimal_pos_code ] ) ) ) {
			$minimal_pos_state_config['hidden'][] = (string) $minimal_pos_code;
		}
	}
}

/**
 * Render the region field: a text input and a dropdown sharing one name; the
 * script enables whichever fits the selected country (disabled ones are not submitted).
 *
 * @param string $prefix billing|shipping.
 * @param string $label Field label.
 */
$minimal_pos_state_field = static function ( string $prefix, string $label ): void {
	?>
	<label data-state-field="<?php echo esc_attr( $prefix ); ?>">
		<span><?php echo esc_html( $label ); ?></span>
		<input type="text" name="<?php echo esc_attr( $prefix ); ?>[state]" autocomplete="<?php echo esc_attr( $prefix ); ?> address-level1" data-state-input>
		<select name="<?php echo esc_attr( $prefix ); ?>[state]" autocomplete="<?php echo esc_attr( $prefix ); ?> address-level1" data-state-select data-placeholder="<?php esc_attr_e( 'Select an option&hellip;', 'woocommerce' ); ?>" hidden disabled></select>
	</label>
	<?php
};

/**
 * Render a country <select>; the store's base country is preselected for new customers.
 *
 * @param string               $name Field name.
 * @param string               $autocomplete Autocomplete token.
 * @param array<string,string> $countries Code => name.
 * @param string               $default Preselected code.
 */
$minimal_pos_country_select = static function ( string $name, string $autocomplete, array $countries, string $default ): void {
	?>
	<select name="<?php echo esc_attr( $name ); ?>" autocomplete="<?php echo esc_attr( $autocomplete ); ?>" data-country-select>
		<option value=""><?php esc_html_e( 'Select a country / region&hellip;', 'woocommerce' ); ?></option>
		<?php foreach ( $countries as $minimal_pos_code => $minimal_pos_country_name ) : ?>
			<option value="<?php echo esc_attr( (string) $minimal_pos_code ); ?>" <?php selected( $default, (string) $minimal_pos_code ); ?>><?php echo esc_html( html_entity_decode( (string) $minimal_pos_country_name, ENT_QUOTES, 'UTF-8' ) ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
};
?>
<dialog class="minimal-pos-dialog" id="minimal-pos-customer-form-dialog" aria-labelledby="minimal-pos-customer-form-title">
	<div class="minimal-pos-dialog-header">
		<h2 id="minimal-pos-customer-form-title"><?php esc_html_e( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-customer-form-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<form id="minimal-pos-customer-form" class="minimal-pos-customer-form" data-wc-states="<?php echo esc_attr( (string) wp_json_encode( $minimal_pos_state_config ) ); ?>">
		<input type="hidden" name="context" value="customer">
		<input type="hidden" name="order_id" value="">
		<input type="hidden" name="customer_id" value="">
		<div class="minimal-pos-form-section">
			<div class="minimal-pos-form-section-heading">
				<h3><?php esc_html_e( 'Billing details', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h3>
			</div>
			<div class="minimal-pos-form-grid">
				<label><span><?php esc_html_e( 'Account email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="email" name="email" autocomplete="email"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'First name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[first_name]" autocomplete="billing given-name"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Last name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[last_name]" autocomplete="billing family-name"></label>
				<label><span><?php esc_html_e( 'Company', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[company]" autocomplete="billing organization"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Phone', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="tel" name="billing[phone]" autocomplete="billing tel"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Email', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="email" name="billing[email]" autocomplete="billing email"></label>
				<label><span><?php esc_html_e( 'Address 1', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[address_1]" autocomplete="billing address-line1"></label>
				<label><span><?php esc_html_e( 'Address 2', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[address_2]" autocomplete="billing address-line2"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'City', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[city]" autocomplete="billing address-level2"></label>
				<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Postcode', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="billing[postcode]" autocomplete="billing postal-code"></label>
				<label><span><?php esc_html_e( 'Country', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><?php $minimal_pos_country_select( 'billing[country]', 'billing country', $minimal_pos_billing_countries, isset( $minimal_pos_billing_countries[ $minimal_pos_base_country ] ) ? $minimal_pos_base_country : '' ); ?></label>
				<?php $minimal_pos_state_field( 'billing', __( 'State / County', 'lightpos-point-of-sale-pos-for-woocommerce' ) ); ?>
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
			<label class="minimal-pos-field-half"><span><?php esc_html_e( 'First name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[first_name]" autocomplete="shipping given-name"></label>
			<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Last name', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[last_name]" autocomplete="shipping family-name"></label>
			<label><span><?php esc_html_e( 'Company', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[company]" autocomplete="shipping organization"></label>
			<label><span><?php esc_html_e( 'Address 1', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[address_1]" autocomplete="shipping address-line1"></label>
			<label><span><?php esc_html_e( 'Address 2', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[address_2]" autocomplete="shipping address-line2"></label>
			<label class="minimal-pos-field-half"><span><?php esc_html_e( 'City', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[city]" autocomplete="shipping address-level2"></label>
			<label class="minimal-pos-field-half"><span><?php esc_html_e( 'Postcode', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><input type="text" name="shipping[postcode]" autocomplete="shipping postal-code"></label>
			<label><span><?php esc_html_e( 'Country', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span><?php $minimal_pos_country_select( 'shipping[country]', 'shipping country', $minimal_pos_shipping_countries, isset( $minimal_pos_shipping_countries[ $minimal_pos_base_country ] ) ? $minimal_pos_base_country : '' ); ?></label>
			<?php $minimal_pos_state_field( 'shipping', __( 'State / County', 'lightpos-point-of-sale-pos-for-woocommerce' ) ); ?>
			</div>
		</div>
		<div class="minimal-pos-form-actions">
			<button type="submit" class="minimal-pos-button"><?php esc_html_e( 'Save customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		</div>
	</form>
</dialog>
