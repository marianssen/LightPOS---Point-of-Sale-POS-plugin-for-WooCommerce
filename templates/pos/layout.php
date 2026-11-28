<?php
/**
 * POS layout.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

$minimal_pos_loader = new Minimal_POS_Template_Loader();
$minimal_pos_filters              = (array) ( $minimal_pos_args['filters'] ?? [] );
$minimal_pos_initial_products     = (array) ( $minimal_pos_args['initial_products'] ?? [] );
$minimal_pos_cart                 = (array) ( $minimal_pos_args['cart'] ?? [] );
$minimal_pos_payment_methods      = (array) ( $minimal_pos_args['payment_methods'] ?? [] );
$minimal_pos_customer_meta_fields = (array) ( $minimal_pos_args['customer_meta_fields'] ?? [] );
$minimal_pos_currencies           = (array) ( $minimal_pos_args['currencies'] ?? [] );
$minimal_pos_current_currency     = (string) ( $minimal_pos_args['current_currency'] ?? '' );
$minimal_pos_interface_locales    = (array) ( $minimal_pos_args['interface_locales'] ?? [] );
$minimal_pos_current_interface_locale = (string) ( $minimal_pos_args['current_interface_locale'] ?? '' );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php esc_html_e( 'LightPOS', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'minimal-pos-page' ); ?>>
<?php wp_body_open(); ?>
<div class="minimal-pos-app">
	<a class="minimal-pos-skip-link" href="#minimal-pos-products-panel"><?php esc_html_e( 'Skip to products', 'lightpos-point-of-sale-pos-for-woocommerce' ); ?></a>
	<?php
	$minimal_pos_loader->render(
		'pos/header.php',
		[
			'currencies'       => $minimal_pos_currencies,
			'current_currency' => $minimal_pos_current_currency,
			'admin_url'        => admin_url(),
		]
	);
	?>
	<div class="minimal-pos-shell">
		<main class="minimal-pos-main">
			<?php
			$minimal_pos_loader->render(
				'pos/product-grid.php',
				[
					'initial_products'   => $minimal_pos_initial_products,
					'filters'            => $minimal_pos_filters,
					'search_placeholder' => (string) ( $minimal_pos_args['search_placeholder'] ?? '' ),
				]
			);
			?>
		</main>
		<aside class="minimal-pos-cart-panel" aria-labelledby="minimal-pos-cart-heading">
			<?php $minimal_pos_loader->render( 'pos/cart.php', [ 'cart' => $minimal_pos_cart ] ); ?>
		</aside>
	</div>
	<?php $minimal_pos_loader->render( 'pos/product-detail.php' ); ?>
	<?php
	$minimal_pos_loader->render(
		'pos/checkout.php',
		[
			'payment_methods' => $minimal_pos_payment_methods,
			'cart'            => $minimal_pos_cart,
		]
	);
	?>
	<?php $minimal_pos_loader->render( 'pos/customer-search.php' ); ?>
	<?php $minimal_pos_loader->render( 'pos/customer-form.php', [ 'customer_meta_fields' => $minimal_pos_customer_meta_fields ] ); ?>
	<?php $minimal_pos_loader->render( 'pos/orders.php' ); ?>
	<?php $minimal_pos_loader->render( 'pos/order-complete.php' ); ?>
	<?php $minimal_pos_loader->render( 'pos/stock-confirm.php' ); ?>
	<?php
	$minimal_pos_loader->render(
		'pos/settings.php',
		[
			'currencies'               => $minimal_pos_currencies,
			'current_currency'         => $minimal_pos_current_currency,
			'interface_locales'        => $minimal_pos_interface_locales,
			'current_interface_locale' => $minimal_pos_current_interface_locale,
			'admin_url'                => admin_url(),
		]
	);
	?>
</div>
<script id="minimal-pos-initial-state" type="application/json"><?php echo wp_json_encode( [ 'cart' => $minimal_pos_cart, 'products' => $minimal_pos_initial_products ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
<div class="minimal-pos-notice" role="status" aria-live="polite" aria-atomic="true" id="minimal-pos-live-region" hidden></div>
<?php wp_footer(); ?>
</body>
</html>
