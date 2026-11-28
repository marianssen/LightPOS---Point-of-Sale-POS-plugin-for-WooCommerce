<?php
/**
 * Product card.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_product       = (array) ( $minimal_pos_args['product'] ?? [] );
$minimal_pos_product_title = (string) ( $minimal_pos_product['title'] ?? '' );
$minimal_pos_needs_choice = ! empty( $minimal_pos_product['is_variable'] ) || ( 'wcms_locations' === ( $minimal_pos_product['stock_source'] ?? '' ) && count( (array) ( $minimal_pos_product['stock_locations'] ?? [] ) ) > 1 );
/* translators: %s is a product name. */
$minimal_pos_action_label = sprintf( $minimal_pos_needs_choice ? __( 'Choose options for %s', 'lightpos-point-of-sale-pos-for-woocommerce' ) : __( 'Add %s to cart', 'lightpos-point-of-sale-pos-for-woocommerce' ), $minimal_pos_product_title );

// Same text as renderStockMeta() in pos.js, so the first server-rendered page of
// tiles shows availability exactly like tiles rendered after a filter change.
$minimal_pos_format_qty = static function ( $quantity ): string {
	$value = (float) $quantity;

	return (string) ( floor( $value ) === $value ? (int) $value : $value );
};
$minimal_pos_stock_locations = array_values( (array) ( $minimal_pos_product['stock_locations'] ?? [] ) );
$minimal_pos_stock_text      = '';

if ( empty( $minimal_pos_product['is_in_stock'] ) && empty( $minimal_pos_stock_locations ) ) {
	$minimal_pos_stock_text = __( 'Out of stock', 'lightpos-point-of-sale-pos-for-woocommerce' );
} else {
	$minimal_pos_stock_parts = [];
	$minimal_pos_stock_qty   = $minimal_pos_product['stock_quantity'] ?? null;

	if ( null !== $minimal_pos_stock_qty && '' !== $minimal_pos_stock_qty ) {
		$minimal_pos_stock_parts[] = __( 'Available stock', 'lightpos-point-of-sale-pos-for-woocommerce' ) . ': ' . $minimal_pos_format_qty( $minimal_pos_stock_qty );
	}

	if ( ! empty( $minimal_pos_stock_locations ) ) {
		$minimal_pos_location_parts = [];

		foreach ( $minimal_pos_stock_locations as $minimal_pos_stock_location ) {
			$minimal_pos_location_parts[] = (string) ( $minimal_pos_stock_location['name'] ?? '' ) . ' (' . $minimal_pos_format_qty( $minimal_pos_stock_location['quantity'] ?? 0 ) . ')';
		}

		// Locations only, on their own line (no "Stock by location" label).
		$minimal_pos_stock_parts[] = implode( ', ', $minimal_pos_location_parts );
	}

	$minimal_pos_stock_text = implode( "\n", $minimal_pos_stock_parts );
}
?>
<article class="minimal-pos-product-card" data-product-id="<?php echo esc_attr( (string) ( $minimal_pos_product['id'] ?? '' ) ); ?>" data-product-type="<?php echo esc_attr( (string) ( $minimal_pos_product['type'] ?? '' ) ); ?>">
	<div class="minimal-pos-product-image-wrap">
		<img src="<?php echo esc_url( (string) ( $minimal_pos_product['image']['url'] ?? '' ) ); ?>" alt="<?php echo esc_attr( (string) ( $minimal_pos_product['image']['alt'] ?? '' ) ); ?>" class="minimal-pos-product-image" loading="lazy" decoding="async">
		<?php if ( ! empty( $minimal_pos_product['is_variable'] ) ) : ?>
			<p class="minimal-pos-product-type"><?php esc_html_e( 'Variants', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
		<?php endif; ?>
	</div>
	<div class="minimal-pos-product-meta">
		<h3><?php echo esc_html( $minimal_pos_product_title ); ?></h3>
		<div class="minimal-pos-product-details">
			<?php if ( '' !== $minimal_pos_stock_text ) : ?>
				<p class="minimal-pos-result-meta"><?php echo nl2br( esc_html( $minimal_pos_stock_text ), false ); ?></p>
			<?php endif; ?>
			<?php if ( empty( $minimal_pos_product['has_price'] ) ) : ?>
				<p class="minimal-pos-error"><?php esc_html_e( 'Price is not set for this product.', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
		<p class="minimal-pos-price"><?php echo wp_kses_post( (string) ( $minimal_pos_product['price_html'] ?? '' ) ); ?></p>
	</div>
	<button type="button" class="minimal-pos-product-card-action" data-action="<?php echo esc_attr( $minimal_pos_needs_choice ? 'open-product' : 'add-product' ); ?>" aria-label="<?php echo esc_attr( $minimal_pos_action_label ); ?>" <?php disabled( empty( $minimal_pos_product['has_price'] ) ); ?>></button>
</article>
