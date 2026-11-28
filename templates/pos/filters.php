<?php
/**
 * POS filters.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_filters = (array) ( $minimal_pos_args['filters'] ?? [] );
$minimal_pos_visible_filters = (array) ( $minimal_pos_filters['visible_product_filters'] ?? [] );
?>
<form class="minimal-pos-filters" id="minimal-pos-filters">
	<?php if ( in_array( 'stock_status', $minimal_pos_visible_filters, true ) ) : ?>
	<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="stock_status" aria-label="<?php esc_attr_e( 'Stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value="all" <?php selected( (string) ( $minimal_pos_filters['selected_stock_status'] ?? 'instock' ), 'all' ); ?>><?php esc_html_e( 'All', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="instock" <?php selected( (string) ( $minimal_pos_filters['selected_stock_status'] ?? 'instock' ), 'instock' ); ?>><?php esc_html_e( 'In stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="outofstock" <?php selected( (string) ( $minimal_pos_filters['selected_stock_status'] ?? 'instock' ), 'outofstock' ); ?>><?php esc_html_e( 'Out of stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
		</select>
	</label>
	<?php endif; ?>
	<?php if ( in_array( 'language', $minimal_pos_visible_filters, true ) && ! empty( $minimal_pos_filters['languages'] ) ) : ?>
		<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Product language', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Product language', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="language" aria-label="<?php esc_attr_e( 'Product language', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value="all"><?php esc_html_e( 'All languages', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) $minimal_pos_filters['languages'] as $minimal_pos_language ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_language['slug'] ); ?>" <?php selected( (string) ( $minimal_pos_filters['selected_language'] ?? '' ), (string) $minimal_pos_language['slug'] ); ?>><?php echo esc_html( $minimal_pos_language['name'] ); ?></option>
			<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>
	<?php if ( in_array( 'category', $minimal_pos_visible_filters, true ) ) : ?>
	<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Category', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Category', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="category" aria-label="<?php esc_attr_e( 'Category', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value=""><?php esc_html_e( 'All categories', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['categories'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php endif; ?>
	<?php if ( in_array( 'brand', $minimal_pos_visible_filters, true ) ) : ?>
	<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Brand', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Brand', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="brand" aria-label="<?php esc_attr_e( 'Brand', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value=""><?php esc_html_e( 'All brands', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['brands'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php endif; ?>
	<?php if ( in_array( 'tag', $minimal_pos_visible_filters, true ) ) : ?>
	<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Tag', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Tag', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="tag" aria-label="<?php esc_attr_e( 'Tag', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value=""><?php esc_html_e( 'All tags', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['tags'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php endif; ?>
	<?php if ( in_array( 'location', $minimal_pos_visible_filters, true ) && ! empty( $minimal_pos_filters['locations'] ) ) : ?>
		<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<span class="screen-reader-text"><?php esc_html_e( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<select name="location" aria-label="<?php esc_attr_e( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
				<option value=""><?php esc_html_e( 'All stock locations', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
				<?php foreach ( (array) $minimal_pos_filters['locations'] as $minimal_pos_location ) : ?>
					<option value="<?php echo esc_attr( $minimal_pos_location['id'] ); ?>"><?php echo esc_html( $minimal_pos_location['name'] ); ?></option>
				<?php endforeach; ?>
		</select>
	</label>
	<?php endif; ?>
	<?php if ( in_array( 'sort', $minimal_pos_visible_filters, true ) ) : ?>
	<label class="minimal-pos-filter-control" title="<?php esc_attr_e( 'Sort products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
		<span class="screen-reader-text"><?php esc_html_e( 'Sort products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="sort" aria-label="<?php esc_attr_e( 'Sort products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>">
			<option value="title_asc"><?php esc_html_e( 'Alphabetically A-Z', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="title_desc"><?php esc_html_e( 'Alphabetically Z-A', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="price_desc"><?php esc_html_e( 'Price high to low', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="price_asc"><?php esc_html_e( 'Price low to high', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
		</select>
	</label>
	<?php endif; ?>
	<button type="button" class="minimal-pos-filter-reset" id="minimal-pos-reset-filters" hidden aria-label="<?php esc_attr_e( 'Reset filters', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>" title="<?php esc_attr_e( 'Reset filters', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?>"><span aria-hidden="true">×</span></button>
</form>
