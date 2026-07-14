<?php
/**
 * Product card.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_product = (array) ( $minimal_pos_args['product'] ?? [] );
?>
<article class="minimal-pos-product-card" data-product-id="<?php echo esc_attr( (string) ( $minimal_pos_product['id'] ?? '' ) ); ?>" data-product-type="<?php echo esc_attr( (string) ( $minimal_pos_product['type'] ?? '' ) ); ?>">
	<div class="minimal-pos-product-image-wrap">
		<img src="<?php echo esc_url( (string) ( $minimal_pos_product['image']['url'] ?? '' ) ); ?>" alt="<?php echo esc_attr( (string) ( $minimal_pos_product['image']['alt'] ?? '' ) ); ?>" class="minimal-pos-product-image">
	</div>
	<div class="minimal-pos-product-meta">
		<h3><?php echo esc_html( (string) ( $minimal_pos_product['title'] ?? '' ) ); ?></h3>
		<p class="minimal-pos-price"><?php echo wp_kses_post( (string) ( $minimal_pos_product['price_html'] ?? '' ) ); ?></p>
		<div class="minimal-pos-product-actions">
			<?php if ( ! empty( $minimal_pos_product['is_variable'] ) ) : ?>
				<button type="button" class="minimal-pos-button minimal-pos-button-secondary" data-action="open-product" <?php disabled( empty( $minimal_pos_product['has_price'] ) ); ?>><?php esc_html_e( 'Choose options', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			<?php else : ?>
				<button type="button" class="minimal-pos-button" data-action="add-product" <?php disabled( empty( $minimal_pos_product['has_price'] ) ); ?>><?php esc_html_e( 'Add', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></button>
			<?php endif; ?>
		</div>
	</div>
</article>
