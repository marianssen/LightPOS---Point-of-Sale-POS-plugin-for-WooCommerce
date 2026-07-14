<?php
/**
 * POS filters.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_filters = (array) ( $minimal_pos_args['filters'] ?? [] );
?>
<form class="minimal-pos-filters" id="minimal-pos-filters">
	<div class="minimal-pos-section-heading">
		<h2><?php esc_html_e( 'Filters', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
	</div>
	<label>
		<span><?php esc_html_e( 'Stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="stock_status">
			<option value="instock"><?php esc_html_e( 'In stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="outofstock"><?php esc_html_e( 'Out of stock', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="all"><?php esc_html_e( 'All', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
		</select>
	</label>
	<label>
		<span><?php esc_html_e( 'Category', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="category">
			<option value=""><?php esc_html_e( 'All categories', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['categories'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label>
		<span><?php esc_html_e( 'Brand', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="brand">
			<option value=""><?php esc_html_e( 'All brands', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['brands'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label>
		<span><?php esc_html_e( 'Tag', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="tag">
			<option value=""><?php esc_html_e( 'All tags', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<?php foreach ( (array) ( $minimal_pos_filters['tags'] ?? [] ) as $minimal_pos_term ) : ?>
				<option value="<?php echo esc_attr( $minimal_pos_term['id'] ); ?>"><?php echo esc_html( $minimal_pos_term['name'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php if ( ! empty( $minimal_pos_filters['locations'] ) ) : ?>
		<label>
			<span><?php esc_html_e( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<select name="location">
				<option value=""><?php esc_html_e( 'All stock locations', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
				<?php foreach ( (array) $minimal_pos_filters['locations'] as $minimal_pos_location ) : ?>
					<option value="<?php echo esc_attr( $minimal_pos_location['id'] ); ?>"><?php echo esc_html( $minimal_pos_location['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>
	<?php if ( ! empty( $minimal_pos_filters['languages'] ) ) : ?>
		<label>
			<span><?php esc_html_e( 'Product language', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
			<select name="language">
				<?php foreach ( (array) $minimal_pos_filters['languages'] as $minimal_pos_language ) : ?>
					<option value="<?php echo esc_attr( $minimal_pos_language['slug'] ); ?>" <?php selected( (string) ( $minimal_pos_filters['selected_language'] ?? '' ), (string) $minimal_pos_language['slug'] ); ?>><?php echo esc_html( $minimal_pos_language['name'] ); ?></option>
				<?php endforeach; ?>
				<option value="all"><?php esc_html_e( 'All languages', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			</select>
		</label>
	<?php endif; ?>
	<div class="minimal-pos-filter-subheading">
		<h3><?php esc_html_e( 'Sorting', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h3>
	</div>
	<label>
		<span><?php esc_html_e( 'Sort products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></span>
		<select name="sort">
			<option value="title_asc"><?php esc_html_e( 'Alphabetically A-Z', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="title_desc"><?php esc_html_e( 'Alphabetically Z-A', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="price_asc"><?php esc_html_e( 'Price low to high', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
			<option value="price_desc"><?php esc_html_e( 'Price high to low', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></option>
		</select>
	</label>
</form>
