<?php
/**
 * Product grid.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_loader = new Minimal_POS_Template_Loader();
$minimal_pos_initial_products = (array) ( $minimal_pos_args['initial_products'] ?? [] );
$minimal_pos_items            = (array) ( $minimal_pos_initial_products['items'] ?? [] );
?>
<section class="minimal-pos-products-panel">
	<div class="minimal-pos-section-heading">
		<h2><?php esc_html_e( 'Products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></h2>
		<p id="minimal-pos-product-count"><?php echo esc_html( count( $minimal_pos_items ) ); ?></p>
	</div>
	<div class="minimal-pos-products" id="minimal-pos-products">
		<?php foreach ( $minimal_pos_items as $minimal_pos_product ) : ?>
			<?php $minimal_pos_loader->render( 'pos/product-card.php', [ 'product' => $minimal_pos_product ] ); ?>
		<?php endforeach; ?>
	</div>
	<div class="minimal-pos-products-status" id="minimal-pos-products-status" aria-live="polite"></div>
</section>
