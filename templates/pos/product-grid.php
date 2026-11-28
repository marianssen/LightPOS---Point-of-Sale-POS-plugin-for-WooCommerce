<?php
/**
 * Product grid.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_loader           = new Minimal_POS_Template_Loader();
$minimal_pos_initial_products = (array) ( $minimal_pos_args['initial_products'] ?? [] );
$minimal_pos_filters          = (array) ( $minimal_pos_args['filters'] ?? [] );
$minimal_pos_items            = (array) ( $minimal_pos_initial_products['items'] ?? [] );
$minimal_pos_product_count    = count( $minimal_pos_items );
$minimal_pos_search_placeholder = (string) ( $minimal_pos_args['search_placeholder'] ?? '' );
$minimal_pos_search_placeholder = '' !== $minimal_pos_search_placeholder ? $minimal_pos_search_placeholder : __( 'Search title, content, SKU…', 'lightpos-point-of-sale-pos-for-woocommerce' );
/* translators: %s is the number of products currently shown. */
$minimal_pos_product_count_label = sprintf(
	_n( '%s product', '%s products', $minimal_pos_product_count, 'lightpos-point-of-sale-pos-for-woocommerce' ),
	(string) $minimal_pos_product_count
);
?>
<div class="minimal-pos-search-filters">
	<label class="minimal-pos-product-search" for="minimal-pos-search">
		<span class="screen-reader-text"><?php esc_html_e( 'Search products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<input type="search" id="minimal-pos-search" placeholder="<?php echo esc_attr( $minimal_pos_search_placeholder ); ?>" autocomplete="off" enterkeyhint="search" aria-controls="minimal-pos-products" aria-describedby="minimal-pos-products-status">
	</label>
	<?php $minimal_pos_loader->render( 'pos/filters.php', [ 'filters' => $minimal_pos_filters ] ); ?>
</div>
<section class="minimal-pos-products-panel" id="minimal-pos-products-panel" aria-labelledby="minimal-pos-products-heading" tabindex="-1">
	<div class="minimal-pos-section-heading">
		<h2 id="minimal-pos-products-heading"><?php esc_html_e( 'Products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<div class="minimal-pos-products-heading-actions">
			<p id="minimal-pos-product-count" aria-live="polite" aria-label="<?php echo esc_attr( $minimal_pos_product_count_label ); ?>"><?php echo esc_html( $minimal_pos_product_count_label ); ?></p>
			<div class="minimal-pos-product-view-switch" role="group" aria-label="<?php esc_attr_e( 'Product view', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				<button type="button" class="minimal-pos-icon-button" data-action="set-product-view" data-product-view="list" aria-pressed="false" aria-label="<?php esc_attr_e( 'List view', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" title="<?php esc_attr_e( 'List view', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">☷</button>
				<button type="button" class="minimal-pos-icon-button" data-action="set-product-view" data-product-view="grid" aria-pressed="true" aria-label="<?php esc_attr_e( 'Grid view', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" title="<?php esc_attr_e( 'Grid view', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">▦</button>
			</div>
			<label class="minimal-pos-product-columns-control" id="minimal-pos-product-columns-control" title="<?php esc_attr_e( 'Tiles per row', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'Tiles per row', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
				<select id="minimal-pos-product-columns" aria-label="<?php esc_attr_e( 'Tiles per row', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
					<?php for ( $minimal_pos_column_count = 2; $minimal_pos_column_count <= 6; $minimal_pos_column_count++ ) : ?>
						<option value="<?php echo esc_attr( (string) $minimal_pos_column_count ); ?>" <?php selected( 5, $minimal_pos_column_count ); ?>><?php echo esc_html( (string) $minimal_pos_column_count ); ?></option>
					<?php endfor; ?>
				</select>
			</label>
		</div>
	</div>
	<div class="minimal-pos-products" id="minimal-pos-products">
		<?php foreach ( $minimal_pos_items as $minimal_pos_product ) : ?>
			<?php $minimal_pos_loader->render( 'pos/product-card.php', [ 'product' => $minimal_pos_product ] ); ?>
		<?php endforeach; ?>
	</div>
	<div class="minimal-pos-products-status" id="minimal-pos-products-status" role="status" aria-live="polite" aria-atomic="true"></div>
</section>
