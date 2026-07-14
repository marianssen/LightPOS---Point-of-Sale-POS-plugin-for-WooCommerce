<?php
/**
 * POS settings dialog.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_currencies       = (array) ( $minimal_pos_args['currencies'] ?? [] );
$minimal_pos_current_currency = (string) ( $minimal_pos_args['current_currency'] ?? '' );
$minimal_pos_interface_locales = (array) ( $minimal_pos_args['interface_locales'] ?? [] );
$minimal_pos_current_interface_locale = (string) ( $minimal_pos_args['current_interface_locale'] ?? '' );
$minimal_pos_admin_url        = (string) ( $minimal_pos_args['admin_url'] ?? admin_url() );
?>
<dialog class="minimal-pos-dialog minimal-pos-dialog-compact" id="minimal-pos-settings-dialog">
	<div class="minimal-pos-dialog-header">
		<h2><?php esc_html_e( 'Settings', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<button type="button" class="minimal-pos-icon-button" data-action="close-dialog" data-target="minimal-pos-settings-dialog" aria-label="<?php esc_attr_e( 'Close', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">×</button>
	</div>
	<div class="minimal-pos-stacked-form">
		<label>
			<span><?php esc_html_e( 'Currency', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<select id="minimal-pos-settings-currency">
				<?php foreach ( $minimal_pos_currencies as $minimal_pos_code => $minimal_pos_currency ) : ?>
					<option value="<?php echo esc_attr( $minimal_pos_code ); ?>" <?php selected( $minimal_pos_current_currency, $minimal_pos_code ); ?>><?php echo esc_html( $minimal_pos_code ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<?php if ( ! empty( $minimal_pos_interface_locales ) ) : ?>
			<label>
				<span><?php esc_html_e( 'Language', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
				<select id="minimal-pos-settings-language">
					<?php foreach ( $minimal_pos_interface_locales as $minimal_pos_language ) : ?>
						<option value="<?php echo esc_attr( (string) $minimal_pos_language['locale'] ); ?>" <?php selected( $minimal_pos_current_interface_locale, (string) $minimal_pos_language['locale'] ); ?>><?php echo esc_html( (string) $minimal_pos_language['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endif; ?>
		<a class="minimal-pos-button minimal-pos-button-secondary minimal-pos-settings-admin-link" href="<?php echo esc_url( $minimal_pos_admin_url ); ?>"><?php esc_html_e( 'Wordpress admin', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></a>
	</div>
</dialog>
