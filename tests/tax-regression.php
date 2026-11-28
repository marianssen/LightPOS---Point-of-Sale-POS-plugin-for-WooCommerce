<?php
/**
 * Run with: php tests/tax-regression.php /absolute/path/to/wp-load.php
 * Uses the installed WooCommerce tax engine, in-memory carts and unsaved orders.
 * No sales, stock changes, invoices or email are created.
 */
if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) {
	exit( 1 );
}
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1];
add_filter( 'pre_http_request', fn() => new WP_Error( 'lightpos_test', 'External HTTP disabled in regression tests.' ) );

class LightPOS_Test_Session extends WC_Session {
	public function save_data( $old_session_key = 0 ) {}
}
class LightPOS_Test_Order extends WC_Order {
	public function save() { return 0; }
	public function clear_unsaved_tax_lines() { $this->items['tax_lines'] = []; }
}
class LightPOS_Test_Product extends WC_Product_Simple {
	protected function get_valid_tax_classes() { return [ '', 'reduced-rate', 'zero-rate' ]; }
}

function lightpos_assert_close( $expected, $actual, $message ) {
	if ( abs( (float) $expected - (float) $actual ) > 0.011 ) {
		throw new RuntimeException( "$message: expected $expected, got $actual" );
	}
}

// Keep fixtures independent of the store's price/tax settings and other cart plugins.
remove_all_actions( 'woocommerce_before_calculate_totals' );
remove_all_actions( 'woocommerce_cart_calculate_fees' );
remove_all_actions( 'woocommerce_after_calculate_totals' );
remove_all_actions( 'woocommerce_order_before_calculate_totals' );
remove_all_actions( 'woocommerce_order_after_calculate_totals' );
add_filter( 'pre_option_woocommerce_calc_taxes', fn() => 'yes' );
add_filter( 'pre_option_woocommerce_tax_based_on', fn() => 'base' );
add_filter( 'pre_option_woocommerce_shipping_tax_class', fn() => '' );
add_filter( 'woocommerce_currency', fn() => 'CZK', PHP_INT_MAX );
add_filter( 'wc_tax_enabled', '__return_true' );
add_filter( 'woocommerce_product_get_price', fn( $price, $product ) => $product->get_price( 'edit' ), PHP_INT_MAX, 2 );
$fixture_rate_ids = [];
foreach ( [ 0, 12, 21 ] as $percent ) {
	$fixture_rate_ids[ $percent ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT tax_rate_id FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate = %f LIMIT 1", $percent ) );
}
add_filter( 'woocommerce_find_rates', function ( $rates, $args ) use ( $fixture_rate_ids ) {
	$percent = 'reduced-rate' === $args['tax_class'] ? 12 : ( 'zero-rate' === $args['tax_class'] ? 0 : 21 );
	return [ $fixture_rate_ids[ $percent ] ?: 9000 + $percent => [ 'rate' => $percent, 'label' => "VAT $percent%", 'shipping' => 'yes', 'compound' => 'no' ] ];
}, PHP_INT_MAX, 2 );
add_filter( 'woocommerce_coupon_get_discount_type', fn() => 'percent' );
add_filter( 'woocommerce_coupon_get_amount', fn() => 10 );
add_filter( 'woocommerce_get_shop_coupon_data', fn() => [ 'id' => 999999, 'discount_type' => 'percent', 'amount' => 10 ] );

$settings = new Minimal_POS_Settings();
$currency = new Minimal_POS_Currency_Manager( $settings );
$service  = new Minimal_POS_Cart_Service( $settings, $currency );
add_filter( 'woocommerce_cart_needs_shipping', [ $service, 'disable_automatic_pos_shipping' ], PHP_INT_MAX );
add_action( 'woocommerce_cart_calculate_fees', [ $service, 'apply_session_adjustments' ], 20 );
add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', [ $service, 'calculate_manual_shipping_taxes' ], 20, 2 );
$checkout = new Minimal_POS_Checkout_Service( $settings, $currency, $service, new Minimal_POS_Customer_Service( $settings ), new Minimal_POS_Email_Service() );
$copy = new ReflectionMethod( $checkout, 'copy_cart_adjustments_to_order' );
$copy->setAccessible( true );

$cases = [
	'products' => [],
	'net fee' => [ [ 'fee', 'fixed_excl_tax', 100 ] ],
	'gross fee on mixed rates' => [ [ 'fee', 'fixed_incl_tax', 121 ] ],
	'fixed net discount' => [ [ 'discount', 'fixed_excl_tax', 50 ] ],
	'fixed gross discount' => [ [ 'discount', 'fixed_incl_tax', 50 ] ],
	'percentage discount' => [ [ 'discount', 'percentage', 25 ] ],
	'fee plus gross discount' => [ [ 'fee', 'fixed_incl_tax', 121 ], [ 'discount', 'fixed_incl_tax', 50 ] ],
	'duplicate names' => [ [ 'fee', 'fixed_incl_tax', 121 ], [ 'fee', 'fixed_incl_tax', 121 ] ],
	'capped discounts' => [ [ 'discount', 'fixed_incl_tax', 10000 ], [ 'discount', 'fixed_excl_tax', 10000 ] ],
];

$count = 0;
foreach ( [ 'yes', 'no' ] as $inclusive ) {
	$price_filter = fn() => $inclusive;
	add_filter( 'pre_option_woocommerce_prices_include_tax', $price_filter );
	foreach ( [ 'yes', 'no' ] as $rounding ) {
		$round_filter = fn() => $rounding;
		add_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $round_filter );
		foreach ( [ false, true ] as $exempt ) {
			foreach ( [ false, true ] as $coupon ) {
				foreach ( $cases as $name => $adjustments ) {
					WC()->session = new LightPOS_Test_Session();
					WC()->customer = new WC_Customer();
					WC()->customer->set_billing_country( 'CZ' );
					WC()->customer->set_shipping_country( 'CZ' );
					WC()->customer->set_is_vat_exempt( $exempt );
					WC()->cart = new WC_Cart();
					remove_all_actions( 'woocommerce_after_calculate_totals' );
					$cart = WC()->cart;
					foreach ( [ '', 'reduced-rate', 'zero-rate' ] as $key => $tax_class ) {
						$product = new LightPOS_Test_Product();
						$product->set_name( "Tax fixture $key" );
						$product->set_price( 123.47 + $key );
						$product->set_tax_class( $tax_class );
						$product->set_virtual( false );
						$cart->cart_contents[ "fixture$key" ] = [ 'data' => $product, 'quantity' => 3, 'product_id' => 0, 'variation_id' => 0, 'variation' => [], '_minimal_pos_item' => true ];
					}
					if ( $coupon ) {
						$cart->set_applied_coupons( [ 'lightpos-test' ] );
					}
					$fees = [];
					foreach ( $adjustments as $key => [ $type, $mode, $amount ] ) {
						$fees[] = [ 'id' => "fee$key", 'name' => 'Same adjustment name', 'type' => $type, 'amount_type' => $mode, 'amount' => $amount, 'taxable' => true, 'tax_class' => '' ];
					}
					WC()->session->set( 'minimal_pos_fees', $fees );
					WC()->session->set( 'chosen_shipping_methods', [ 'flat_rate:999' ] );
					$cart->set_shipping_total( 999 );
					WC()->session->set( 'minimal_pos_shipping_lines', [ [ 'id' => 'delivery', 'method_title' => 'Delivery', 'amount' => 20, 'taxable' => true, 'tax_class' => '' ] ] );
					$cart->calculate_totals();
					if ( $cart->needs_shipping() || $cart->get_shipping_methods() ) {
						throw new RuntimeException( 'Physical POS products must not select storefront shipping.' );
					}
					lightpos_assert_close( 0, $cart->get_shipping_total(), 'No automatic shipping charge' );
					if ( ! $exempt && 'capped discounts' !== $name && $cart->get_total_tax() <= 0 ) {
						throw new RuntimeException( 'Fixture must have VAT.' );
					}
					if ( ! $exempt && ( count( $cart->get_cart_contents_taxes() ) < 2 || 0.0 !== (float) $cart->get_cart()['fixture2']['line_tax'] ) ) {
						throw new RuntimeException( 'Fixture must contain mixed VAT rates and a zero-rated product.' );
					}
					if ( $coupon && $cart->get_discount_total() <= 0 ) {
						throw new RuntimeException( 'Fixture must have a coupon discount.' );
					}
					$order = new LightPOS_Test_Order();
					$order->set_currency( 'CZK' );
					foreach ( $cart->get_cart() as $line ) {
						$item = new WC_Order_Item_Product();
						$item->set_name( $line['data']->get_name() );
						$item->set_quantity( $line['quantity'] );
						$item->set_subtotal( $line['line_subtotal'] );
						$item->set_total( $line['line_total'] );
						$item->set_taxes( $line['line_tax_data'] );
						$order->add_item( $item );
					}
					$copy->invoke( $checkout, $order );
					lightpos_assert_close( 1, count( $order->get_shipping_methods() ), 'Explicit delivery retained' );
					$delivery = current( $order->get_shipping_methods() );
						lightpos_assert_close( 20, $delivery->get_total() + $delivery->get_total_tax(), 'Manual delivery amount remains VAT-inclusive' );
						if ( ! $exempt ) {
							lightpos_assert_close( round( 20 / 1.21, wc_get_price_decimals() ), $delivery->get_total(), 'Manual delivery uses the standard VAT rate at store precision' );
						}
					WC()->checkout()->create_order_coupon_lines( $order, $cart );
					$order->update_taxes();
					$order->calculate_totals( false );
					if ( ! $exempt && $coupon && 'fee plus gross discount' === $name ) {
						$sample_order = $order;
					}
					$label = "$name inclusive=$inclusive rounding=$rounding exempt=$exempt coupon=$coupon";
					lightpos_assert_close( $cart->get_total( 'edit' ), $order->get_total(), "$label total" );
					lightpos_assert_close( $cart->get_total_tax(), $order->get_total_tax(), "$label VAT" );
					lightpos_assert_close( $cart->get_discount_total(), $order->get_discount_total(), "$label coupon net" );
					lightpos_assert_close( $cart->get_discount_tax(), $order->get_discount_tax(), "$label coupon VAT" );
					lightpos_assert_close( count( $fees ), count( $order->get_fees() ), "$label fee count" );
					foreach ( $fees as $fee ) {
						if ( 'fixed_incl_tax' === $fee['amount_type'] && $fee['amount'] < 1000 ) {
							$calculated = $cart->get_fees()[ $fee['id'] ];
							lightpos_assert_close( $fee['amount'], abs( $calculated->total + $calculated->tax ), "$label gross adjustment" );
						}
					}
					$count++;
				}
			}
		}
		remove_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $round_filter );
	}
	remove_filter( 'pre_option_woocommerce_prices_include_tax', $price_filter );
}
echo "PASS: $count cart/order VAT scenarios; no orders saved.\n";

// Order #5129: VAT-inclusive fee and discount nets must not leak a haléř into
// the total. WooCommerce sums fee nets unrounded, so 18,000 + 7,000 fee
// - 3,000 discount used to total 22,000.01 instead of 22,000.
$exact_inclusive = fn() => 'yes';
$exact_decimals  = fn() => 2;
$exact_rounding  = fn() => 'no';
add_filter( 'pre_option_woocommerce_prices_include_tax', $exact_inclusive );
add_filter( 'pre_option_woocommerce_price_num_decimals', $exact_decimals );
add_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $exact_rounding );
WC()->session = new LightPOS_Test_Session();
WC()->customer = new WC_Customer();
WC()->customer->set_billing_country( 'CZ' );
WC()->customer->set_shipping_country( 'CZ' );
WC()->cart = new WC_Cart();
$cart = WC()->cart;
$product = new LightPOS_Test_Product();
$product->set_name( 'Order 5129 fixture' );
$product->set_price( 18000 );
$product->set_tax_class( '' );
$cart->cart_contents['order-5129'] = [ 'data' => $product, 'quantity' => 1, 'product_id' => 0, 'variation_id' => 0, 'variation' => [], '_minimal_pos_item' => true ];
WC()->session->set( 'minimal_pos_fees', [
	[ 'id' => 'fee', 'name' => 'Poplatek', 'type' => 'fee', 'amount_type' => 'fixed_incl_tax', 'amount' => 7000, 'taxable' => true, 'tax_class' => '' ],
	[ 'id' => 'discount', 'name' => 'Sleva', 'type' => 'discount', 'amount_type' => 'fixed_incl_tax', 'amount' => 3000, 'taxable' => true, 'tax_class' => '' ],
] );
WC()->session->set( 'minimal_pos_shipping_lines', [] );
$cart->calculate_totals();
$exact_order = new LightPOS_Test_Order();
$exact_order->set_currency( 'CZK' );
foreach ( $cart->get_cart() as $line ) {
	$item = new WC_Order_Item_Product();
	$item->set_name( $line['data']->get_name() );
	$item->set_quantity( $line['quantity'] );
	$item->set_subtotal( $line['line_subtotal'] );
	$item->set_total( $line['line_total'] );
	$item->set_taxes( $line['line_tax_data'] );
	$exact_order->add_item( $item );
}
$copy->invoke( $checkout, $exact_order );
$exact_order->update_taxes();
$exact_order->calculate_totals( false );
foreach ( [ 'cart' => (float) $cart->get_total( 'edit' ), 'order' => (float) $exact_order->get_total() ] as $where => $total ) {
	if ( abs( 22000 - $total ) > 0.001 ) {
		throw new RuntimeException( "Order 5129 $where total: expected 22000.00, got $total" );
	}
}
foreach ( [ 'fee' => 7000, 'discount' => -3000 ] as $fee_id => $gross ) {
	$fee = $cart->get_fees()[ $fee_id ];
	if ( abs( $gross - ( $fee->total + $fee->tax ) ) > 0.001 || abs( $fee->total - round( $fee->total, 2 ) ) > 0.000001 ) {
		throw new RuntimeException( "Order 5129 $fee_id must split exactly at store precision, got {$fee->total} + {$fee->tax}" );
	}
}
remove_filter( 'pre_option_woocommerce_prices_include_tax', $exact_inclusive );
remove_filter( 'pre_option_woocommerce_price_num_decimals', $exact_decimals );
remove_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $exact_rounding );
echo "PASS: VAT-inclusive fee and discount keep the cart and order total exact (22,000.00).\n";

// Customer fields are stored on orders under WooCommerce's order meta keys.
foreach ( [ 'billing_ic' => '_billing_ic', 'billing_dic_dph' => '_billing_dic_dph', 'shipping_note' => '_shipping_note', '_billing_x' => '_billing_x', 'custom_field' => 'custom_field' ] as $user_key => $order_key ) {
	if ( Minimal_POS_Customer_Service::get_order_meta_key( $user_key ) !== $order_key ) {
		throw new RuntimeException( "Order meta key for $user_key must be $order_key" );
	}
}
$meta_order = new LightPOS_Test_Order();
$meta_order->update_meta_data( 'billing_ic', '12345678' );
if ( '12345678' !== Minimal_POS_Customer_Service::get_order_customer_meta( $meta_order, 'billing_ic' ) ) {
	throw new RuntimeException( 'Legacy unprefixed order IČ must still be read.' );
}
Minimal_POS_Customer_Service::set_order_customer_meta( $meta_order, 'billing_ic', '87654321' );
if ( '87654321' !== $meta_order->get_meta( '_billing_ic', true ) || $meta_order->meta_exists( 'billing_ic' ) ) {
	throw new RuntimeException( 'IČ must be written to _billing_ic and the legacy key removed.' );
}
echo "PASS: customer fields map to WooCommerce order meta keys (billing_ic -> _billing_ic).\n";

// Whole-koruna VAT and a gross discount must remain arithmetically exact when
// a coupon and manual delivery are present. This exercises WooCommerce's
// post-coupon negative-fee VAT allocation.
$whole_koruna_inclusive = fn() => 'yes';
$whole_koruna_decimals  = fn() => 0;
$whole_koruna_rounding  = fn() => 'no';
add_filter( 'pre_option_woocommerce_prices_include_tax', $whole_koruna_inclusive );
add_filter( 'pre_option_woocommerce_price_num_decimals', $whole_koruna_decimals );
add_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $whole_koruna_rounding );
WC()->session = new LightPOS_Test_Session();
WC()->customer = new WC_Customer();
WC()->customer->set_billing_country( 'CZ' );
WC()->customer->set_shipping_country( 'CZ' );
WC()->cart = new WC_Cart();
$cart = WC()->cart;
$product = new LightPOS_Test_Product();
$product->set_name( 'Whole-koruna VAT fixture' );
$product->set_price( 34000 );
$product->set_tax_class( '' );
$cart->cart_contents['whole-koruna'] = [ 'data' => $product, 'quantity' => 1, 'product_id' => 0, 'variation_id' => 0, 'variation' => [], '_minimal_pos_item' => true ];
$cart->set_applied_coupons( [ 'lightpos-test' ] );
WC()->session->set( 'minimal_pos_fees', [ [ 'id' => 'gross-discount', 'name' => 'Discount', 'type' => 'discount', 'amount_type' => 'fixed_incl_tax', 'amount' => 1000, 'taxable' => true, 'tax_class' => '' ] ] );
WC()->session->set( 'minimal_pos_shipping_lines', [ [ 'id' => 'manual-delivery', 'method_title' => 'Delivery', 'amount' => 2000, 'taxable' => true, 'tax_class' => '' ] ] );
$cart->calculate_totals();
lightpos_assert_close( 31600, $cart->get_total( 'edit' ), 'Coupon, gross discount and VAT-inclusive delivery total' );
lightpos_assert_close( 2000, $cart->get_fees()['manual-delivery']->total + $cart->get_fees()['manual-delivery']->tax, 'Manual delivery gross amount' );
remove_filter( 'pre_option_woocommerce_prices_include_tax', $whole_koruna_inclusive );
remove_filter( 'pre_option_woocommerce_price_num_decimals', $whole_koruna_decimals );
remove_filter( 'pre_option_woocommerce_tax_round_at_subtotal', $whole_koruna_rounding );
echo "PASS: coupon, gross discount and VAT-inclusive delivery stay arithmetically exact.\n";

WC()->session->set( 'minimal_pos_shipping_lines', [] );
$cart->calculate_totals();
$no_delivery_order = new LightPOS_Test_Order();
$copy->invoke( $checkout, $no_delivery_order );
lightpos_assert_close( 0, count( $no_delivery_order->get_shipping_methods() ), 'No delivery unless explicitly added' );
foreach ( $cart->cart_contents as &$line ) {
	unset( $line['_minimal_pos_item'] );
}
unset( $line );
if ( ! $service->disable_automatic_pos_shipping( true ) ) {
	throw new RuntimeException( 'Normal storefront shipping must remain available.' );
}
foreach ( $cart->cart_contents as &$line ) {
	$line['_minimal_pos_item'] = true;
}
unset( $line );
echo "PASS: stale shipping excluded; explicit delivery retained; storefront shipping unaffected.\n";

// Render the real templates against the same mixed-rate sale without issuing it.
$sample_order->set_date_created( time() );
$sample_order->set_billing_country( 'CZ' );
$sample_order->set_shipping_country( 'CZ' );
$sample_order->set_payment_method_title( 'Test payment' );
$sample_order->update_meta_data( '_wcpdf_invoice_number', 'TEST' );
$sample_order->update_meta_data( '_minimal_pos_order', 'yes' );
$minimal_pos_args = [ 'order' => $sample_order ];
show_admin_bar( false );
remove_action( 'wp_footer', 'wp_admin_bar_render', 1000 );
remove_action( 'wp_body_open', 'wp_admin_bar_render', 0 );
ob_start();
include dirname( __DIR__ ) . '/templates/receipt.php';
$receipt_html = ob_get_clean();
if ( str_contains( $receipt_html, 'Warning:' ) || str_contains( $receipt_html, 'current browser print dialog' ) || ! str_contains( $receipt_html, 'lightpos-test' ) ) {
	throw new RuntimeException( 'Receipt rendering failed.' );
}
echo "PASS: receipt HTML renders with fee, delivery and coupon VAT.\n";

if ( class_exists( '\WPO\IPS\Documents\Invoice' ) && $fixture_rate_ids[21] ) {
	// The site's invoice reads rates from its database. If it has no 12% rate,
	// convert that synthetic rate to its real 21% rate for the rendering check.
	if ( ! $fixture_rate_ids[12] ) {
		foreach ( $sample_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$taxes = $item->get_taxes();
			foreach ( $taxes as &$amounts ) {
				if ( isset( $amounts[9012] ) ) {
					$amounts[ $fixture_rate_ids[21] ] = (float) ( $amounts[ $fixture_rate_ids[21] ] ?? 0 ) + (float) $amounts[9012] * 21 / 12;
					unset( $amounts[9012] );
				}
			}
			unset( $amounts );
			$item->set_taxes( $taxes );
		}
		$sample_order->clear_unsaved_tax_lines();
		$sample_order->update_taxes();
		$sample_order->calculate_totals( false );
	}
	$document = new \WPO\IPS\Documents\Invoice( $sample_order );
	$invoice_html = $document->render_template( get_stylesheet_directory() . '/woocommerce/pdf/kceditions/invoice.php', [ 'order' => $sample_order ] );
	if ( str_contains( $invoice_html, 'Warning:' ) || 2 !== substr_count( $invoice_html, 'class="fee-row' ) || !str_contains($invoice_html, 'discount-row fee-discount-row') ) {
		throw new RuntimeException( 'Invoice fee rendering failed.' );
	}
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $invoice_html );
	$xpath = new DOMXPath( $dom );
	$summary = $xpath->query( '//table[contains(@class,"vat-summary")]/tfoot/tr/th' );
	if ( 4 !== $summary->length ) {
		throw new RuntimeException( 'Invoice VAT summary is missing.' );
	}
	$number = fn( $text ) => (float) str_replace( ',', '.', preg_replace( '/[^0-9,.-]/u', '', $text ) );
	if ( abs( (float) $sample_order->get_total() - $number( $summary->item(3)->textContent ) ) > 0.011 ) {
		echo wp_json_encode( array_map( fn( $item ) => [ $item->get_total(), $item->get_total_tax(), $item->get_taxes() ], $sample_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) ) ) . "\n";
		echo $xpath->query( '//table[contains(@class,"vat-summary")]' )->item(0)->textContent . "\n";
	}
	lightpos_assert_close( $sample_order->get_total_tax(), $number( $summary->item(2)->textContent ), 'Invoice summary VAT' );
	lightpos_assert_close( $sample_order->get_total(), $number( $summary->item(3)->textContent ), 'Invoice summary gross' );
	echo "PASS: custom invoice fee rows and VAT summary match the order.\n";

	$vat_order = new LightPOS_Test_Order();
	$vat_order->set_currency( 'CZK' );
	$vat_order->set_date_created( time() );
	$vat_order->update_meta_data( '_minimal_pos_order', 'yes' );
	$item = new WC_Order_Item_Product();
	$item->set_name( 'Taxed product' );
	$item->set_subtotal( 99173.55 );
	$item->set_total( 99173.55 );
	$item->set_taxes( [ 'total' => [ $fixture_rate_ids[21] => 20826.45 ], 'subtotal' => [ $fixture_rate_ids[21] => 20826.45 ] ] );
	$vat_order->add_item( $item );
	$free_shipping = new WC_Order_Item_Shipping();
	$free_shipping->set_method_title( 'Free delivery' );
	$free_shipping->set_total( 0 );
	$vat_order->add_item( $free_shipping );
	foreach ( [ false, true ] as $has_zero_rated_base ) {
		if ( $has_zero_rated_base ) {
			$zero_item = new WC_Order_Item_Product();
			$zero_item->set_name( 'Zero-rated product' );
			$zero_item->set_subtotal( 100 );
			$zero_item->set_total( 100 );
			$vat_order->add_item( $zero_item );
		}
		$vat_order->clear_unsaved_tax_lines();
		$vat_order->update_taxes();
		$vat_order->calculate_totals( false );
		$vat_document = new \WPO\IPS\Documents\Invoice( $vat_order );
		$html = $vat_document->render_template( get_stylesheet_directory() . '/woocommerce/pdf/kceditions/invoice.php', [ 'order' => $vat_order ] );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html );
		$xpath = new DOMXPath( $dom );
		$rows = $xpath->query( '//table[contains(@class,"vat-summary")]/tbody/tr' );
		lightpos_assert_close( $has_zero_rated_base ? 2 : 1, $rows->length, 'Hide only empty VAT summary rows' );
	}
	echo "PASS: 120,000 CZK invoice omits empty 0% row; genuine zero-rated amounts remain visible.\n";
} else {
	echo 'Invoice fixture prerequisites: ' . wp_json_encode( [ 'invoice_class' => class_exists( '\WPO\IPS\Documents\Invoice' ), 'rates' => $fixture_rate_ids ] ) . "\n";
}
