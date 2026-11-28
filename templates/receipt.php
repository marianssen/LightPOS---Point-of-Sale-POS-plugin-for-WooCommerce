<?php
/**
 * Printable POS receipt template.
 *
 * Override in a child theme by copying this file to:
 * wp-content/themes/your-child-theme/lightpos/receipt.php
 * The legacy minimal-pos override path is also supported.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_order = $minimal_pos_args['order'] ?? null;

if ( ! $minimal_pos_order instanceof WC_Order ) {
	return;
}

$order                = $minimal_pos_order;
$minimal_pos_settings = isset( $minimal_pos_args['settings'] ) && is_array( $minimal_pos_args['settings'] ) ? $minimal_pos_args['settings'] : [];
$minimal_pos_store    = isset( $minimal_pos_args['store'] ) && is_array( $minimal_pos_args['store'] ) ? $minimal_pos_args['store'] : [];

$minimal_pos_logo_url        = esc_url( (string) ( $minimal_pos_settings['receipt_logo_url'] ?? '' ) );
$minimal_pos_contact_details = (string) ( $minimal_pos_settings['receipt_contact_details'] ?? '' );

$minimal_pos_store_lines = array_filter(
	[
		(string) ( $minimal_pos_store['name'] ?? '' ),
		trim( implode( ' ', array_filter( [ (string) ( $minimal_pos_store['address_1'] ?? '' ), (string) ( $minimal_pos_store['address_2'] ?? '' ) ] ) ) ),
		trim( implode( ' ', array_filter( [ (string) ( $minimal_pos_store['postcode'] ?? '' ), (string) ( $minimal_pos_store['city'] ?? '' ) ] ) ) ),
		(string) ( $minimal_pos_store['country'] ?? '' ),
	]
);

$minimal_pos_customer_lines = array_filter(
	[
		trim( implode( ' ', array_filter( [ $order->get_billing_first_name(), $order->get_billing_last_name() ] ) ) ),
		$order->get_billing_company(),
		trim( implode( ' ', array_filter( [ $order->get_billing_address_1(), $order->get_billing_address_2() ] ) ) ),
		trim( implode( ' ', array_filter( [ $order->get_billing_postcode(), $order->get_billing_city() ] ) ) ),
		$order->get_billing_state(),
		$order->get_billing_country() ? ( WC()->countries->countries[ $order->get_billing_country() ] ?? $order->get_billing_country() ) : '',
		$order->get_billing_email(),
		$order->get_billing_phone(),
	]
);

$minimal_pos_tax_totals = $order->get_tax_totals();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php
	/* translators: %s is the order number shown in the browser title for the printable receipt. */
	echo esc_html( sprintf( __( 'Receipt %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), $order->get_order_number() ) );
	?></title>
	<?php wp_head(); ?>
</head>
<body>
	<main class="receipt">
		<div class="receipt-header">
			<div>
				<?php if ( $minimal_pos_logo_url ) : ?>
					<p><img src="<?php echo esc_url( $minimal_pos_logo_url ); ?>" alt="<?php esc_attr_e( 'Receipt logo', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>"></p>
				<?php endif; ?>
				<h1><?php esc_html_e( 'Receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h1>
				<p><?php esc_html_e( 'POS sales receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			</div>
			<div class="receipt-meta">
				<div class="receipt-meta-item">
					<span class="receipt-label"><?php esc_html_e( 'Receipt no.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<span><?php echo esc_html( $order->get_order_number() ); ?></span>
				</div>
				<div class="receipt-meta-item">
					<span class="receipt-label"><?php esc_html_e( 'Issue date', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<span><?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( wc_date_format() . ' ' . wc_time_format() ) : '' ); ?></span>
				</div>
				<div class="receipt-meta-item">
					<span class="receipt-label"><?php esc_html_e( 'Taxable supply date', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<span><?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( wc_date_format() ) : '' ); ?></span>
				</div>
				<div class="receipt-meta-item">
					<span class="receipt-label"><?php esc_html_e( 'Payment method', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
					<span><?php echo esc_html( $order->get_payment_method_title() ); ?></span>
				</div>
			</div>
		</div>

		<?php
		/**
		 * Fires after the receipt header/meta block.
		 *
		 * Used by add-ons (e.g. a fiscalization module) to print a confirmation
		 * code / warning block onto the printable receipt.
		 *
		 * @param WC_Order            $order Order object.
		 * @param array<string,mixed> $minimal_pos_settings LightPOS settings.
		 */
		do_action( 'minimal_pos_receipt_after_meta', $order, $minimal_pos_settings );
		?>

		<div class="receipt-section receipt-grid">
			<div class="receipt-box">
				<h2><?php esc_html_e( 'Seller', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
				<p class="receipt-lines"><?php echo esc_html( implode( "\n", $minimal_pos_store_lines ) ); ?></p>
				<?php if ( $minimal_pos_contact_details ) : ?>
					<p class="receipt-lines" style="margin-top:12px;"><?php echo esc_html( $minimal_pos_contact_details ); ?></p>
				<?php endif; ?>
			</div>
			<div class="receipt-box">
				<h2><?php esc_html_e( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
				<?php if ( ! empty( $minimal_pos_customer_lines ) ) : ?>
					<p class="receipt-lines"><?php echo esc_html( implode( "\n", $minimal_pos_customer_lines ) ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Guest customer', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="receipt-section">
			<h2><?php esc_html_e( 'Items', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
			<table>
				<caption class="receipt-screen-reader-text"><?php esc_html_e( 'Receipt items', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Product / Service', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Qty', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Unit price', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?> <?php echo esc_html( WC()->countries->inc_tax_or_vat() ); ?></th>
						<th scope="col"><?php esc_html_e( 'VAT', 'woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Total incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $order->get_items() as $minimal_pos_item_id => $minimal_pos_item ) : ?>
						<?php if ( ! $minimal_pos_item instanceof WC_Order_Item_Product ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<?php
						$minimal_pos_quantity   = (float) $minimal_pos_item->get_quantity();
						$minimal_pos_line_total = (float) $minimal_pos_item->get_subtotal() + (float) $minimal_pos_item->get_subtotal_tax();
						$minimal_pos_unit_total = $minimal_pos_quantity > 0 ? $minimal_pos_line_total / $minimal_pos_quantity : $minimal_pos_line_total;
						?>
						<tr>
							<td>
								<?php echo esc_html( $minimal_pos_item->get_name() ); ?>
								<?php
								$minimal_pos_item_meta = wc_display_item_meta(
									$minimal_pos_item,
									[
										'before'    => '<div style="margin-top:4px;font-size:12px;color:#5a5a5a;">',
										'after'     => '</div>',
										'separator' => '<br>',
										'echo'      => false,
									]
								);
								?>
								<?php if ( $minimal_pos_item_meta ) : ?>
									<?php echo wp_kses_post( $minimal_pos_item_meta ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( wc_format_localized_decimal( $minimal_pos_quantity ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $minimal_pos_unit_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $minimal_pos_item->get_subtotal_tax(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $minimal_pos_line_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $order->get_items( [ 'fee', 'shipping' ] ) as $minimal_pos_item ) : ?>
						<?php $minimal_pos_fee_total = (float) $minimal_pos_item->get_total() + (float) $minimal_pos_item->get_total_tax(); ?>
						<tr>
							<td><?php echo esc_html( $minimal_pos_item->get_name() ); ?></td>
							<td>-</td>
							<td><?php echo wp_kses_post( wc_price( $minimal_pos_fee_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $minimal_pos_item->get_total_tax(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $minimal_pos_fee_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $order->get_items( 'coupon' ) as $minimal_pos_coupon ) : ?>
						<?php $minimal_pos_coupon_total = (float) $minimal_pos_coupon->get_discount() + (float) $minimal_pos_coupon->get_discount_tax(); ?>
						<tr>
							<td><?php echo esc_html( __( 'Discount', 'lightpos-point-of-sale-pos-for-woocommerce' ) . ': ' . $minimal_pos_coupon->get_code() ); ?></td>
							<td>-</td>
							<td><?php echo wp_kses_post( wc_price( -$minimal_pos_coupon_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( -(float) $minimal_pos_coupon->get_discount_tax(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( -$minimal_pos_coupon_total, [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="receipt-totals">
			<table class="receipt-totals-table">
				<caption class="receipt-screen-reader-text"><?php esc_html_e( 'Receipt totals', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></caption>
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Subtotal', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?> <?php echo esc_html( WC()->countries->ex_tax_or_vat() ); ?></th>
						<td><?php echo wp_kses_post( wc_price( (float) $order->get_subtotal(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
					</tr>
					<?php foreach ( $order->get_fees() as $minimal_pos_fee ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $minimal_pos_fee->get_name() . ' ' . WC()->countries->ex_tax_or_vat() ); ?></th>
							<td><?php echo wp_kses_post( wc_price( (float) $minimal_pos_fee->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php foreach ( $minimal_pos_tax_totals as $minimal_pos_tax_total ) : ?>
						<tr>
							<th scope="row"><?php
							/* translators: %s is the tax label, for example a VAT rate name. */
							echo esc_html( sprintf( __( 'VAT %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), $minimal_pos_tax_total->label ) );
							?></th>
							<td><?php echo wp_kses_post( $minimal_pos_tax_total->formatted_amount ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( (float) $order->get_total_shipping() > 0 ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?> <?php echo esc_html( WC()->countries->ex_tax_or_vat() ); ?></th>
							<td><?php echo wp_kses_post( wc_price( (float) $order->get_total_shipping(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endif; ?>
					<?php if ( (float) $order->get_discount_total() > 0 ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Discount', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?> <?php echo esc_html( WC()->countries->ex_tax_or_vat() ); ?></th>
							<td>-<?php echo wp_kses_post( wc_price( (float) $order->get_discount_total(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Total incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></th>
						<td><?php echo wp_kses_post( wc_price( (float) $order->get_total(), [ 'currency' => $order->get_currency() ] ) ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>

		<?php if ( $order->get_customer_note() ) : ?>
			<div class="receipt-section">
				<h2><?php esc_html_e( 'Note', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
				<p class="receipt-lines"><?php echo esc_html( $order->get_customer_note() ); ?></p>
			</div>
		<?php endif; ?>

		<?php
		/**
		 * Fires before the receipt print button.
		 *
		 * @param WC_Order            $order Order object.
		 * @param array<string,mixed> $minimal_pos_settings LightPOS settings.
		 */
		do_action( 'minimal_pos_receipt_before_actions', $order, $minimal_pos_settings );
		?>

		<div class="receipt-actions">
			<button type="button" class="receipt-print-button" id="minimal-pos-print-receipt"><?php esc_html_e( 'Print receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
		</div>
	</main>
	<?php wp_footer(); ?>
</body>
</html>
