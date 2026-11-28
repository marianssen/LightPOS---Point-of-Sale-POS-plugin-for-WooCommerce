<?php
/**
 * Standalone "shadow comparison" test for the WCMS availability memo and bulk hook.
 *
 * Checks, with stubbed WCMS classes, that (1) the bulk path returns exactly the same
 * stock payload as the per-pair path, (2) the bulk path issues no per-location
 * availability reads, (3) the memo makes repeated reads free inside a read scope,
 * and (4) nothing is memoized outside a scope (so cart/checkout always read live).
 *
 * Usage: php tests/wcms-bulk-equivalence.php
 */

define( 'ABSPATH', __DIR__ );
$GLOBALS['lp_filters'] = [];
function add_filter( $t, $cb, $p = 10, $a = 1 ) { $GLOBALS['lp_filters'][ $t ][] = $cb; return true; }
function add_action( $t, $cb, $p = 10, $a = 1 ) { return add_filter( $t, $cb ); }
function has_filter( $t ) { return ! empty( $GLOBALS['lp_filters'][ $t ] ); }
function apply_filters( $t, $v, ...$r ) { foreach ( $GLOBALS['lp_filters'][ $t ] ?? [] as $cb ) { $v = $cb( $v, ...$r ); } return $v; }
function do_action( $t, ...$a ) {
	// Mirror WordPress: a one-element array holding an object is unwrapped to the object.
	if ( isset( $a[0] ) && is_array( $a[0] ) && 1 === count( $a[0] ) && isset( $a[0][0] ) && is_object( $a[0][0] ) ) { $a[0] = $a[0][0]; }
	foreach ( $GLOBALS['lp_filters'][ $t ] ?? [] as $cb ) { $cb( ...$a ); } }
function did_action( $t ) { return 0; }

class WCMS_Cart { const META_KEY = 'wcms_location'; const SOURCE_META_KEY = 'wcms_src'; }
class WCMS_Product_Index { const TAXONOMY = 'wcms_loc'; }
class WCMS_Stock {
	const PRODUCT_MODE_LOCATIONS = 'locations';
	public static $mode_reads = 0;
	public static function instance() { return new self(); }
	public static function canonical_id( $id ) { return $id; }
	public function get_product_mode( $id ) { ++self::$mode_reads; return 'locations'; }
	public function get_product_stock( $pid, $vid ) {
		return [
			(object) [ 'location_id' => 1, 'location_name' => 'Prague', 'location_slug' => 'prague' ],
			(object) [ 'location_id' => 2, 'location_name' => 'Brno', 'location_slug' => 'brno' ],
			(object) [ 'location_id' => 3, 'location_name' => 'Empty', 'location_slug' => 'empty' ],
		];
	}
}
class WCMS_Inventory {
	public static $reads = 0;
	public static function available( $loc, $pid, $vid ) { ++self::$reads; return [ 1 => 5.0, 2 => 7.0, 3 => 0.0 ][ $loc ] - ( 1 === $loc && 20 === $pid ? 5 : 0 ); }
}
class WC_Product {
	public function __construct( protected int $id ) {}
	public function get_id() { return $this->id; }
	public function is_type( $t ) { return 'simple' === $t; }
}
class WC_Product_Variation extends WC_Product {}

require __DIR__ . '/../includes/integrations/class-wcms-stock-integration.php';
$integration = Minimal_POS_WCMS_Stock_Integration::instance();
$integration->register_hooks(); // Wires minimal_pos_prefetch_stock, as the plugin does at boot.

$failures = 0; $checks = 0;
$assert = static function ( bool $ok, string $label ) use ( &$failures, &$checks ) { ++$checks; if ( ! $ok ) { ++$failures; echo "FAIL: $label\n"; } };
$stock  = static fn( $p ) => $integration->filter_product_stock_data( [], $p, null );

$products = [ new WC_Product( 10 ), new WC_Product( 20 ), new WC_Product( 30 ) ]; // 20 has a reservation at Prague.

// (4) Outside a scope nothing is memoized: every read is live.
WCMS_Inventory::$reads = 0;
$live = array_map( $stock, $products );
$stock( $products[0] );
$assert( WCMS_Inventory::$reads === 3 * 3 + 3, 'no memoization outside a read scope' );

// Reference: per-pair path inside a scope.
$integration->begin_read_scope();
WCMS_Inventory::$reads = 0;
$per_pair = array_map( $stock, $products );
$assert( $per_pair == $live, 'per-pair path inside scope equals live path' );
$reads_first = WCMS_Inventory::$reads;
array_map( $stock, $products ); // (3) repeated reads are free.
$assert( WCMS_Inventory::$reads === $reads_first, 'memo makes repeated reads free in scope' );
$assert( 7.0 === $per_pair[1]['stock_quantity'] && 1 === count( $per_pair[1]['stock_locations'] ), 'reservation reduces live availability (Prague drops out, Brno remains)' );
$integration->end_read_scope();

// (1)+(2) Bulk path: provider mirrors WCMS_Inventory rules; must return identical payloads.
$bulk_calls = 0;
add_filter( 'minimal_pos_wcms_bulk_availability', function ( $result, $pairs ) use ( &$bulk_calls ) {
	++$bulk_calls;
	$out = [];
	foreach ( $pairs as [ $pid, $vid ] ) {
		$locs = []; $total = 0.0;
		foreach ( [ 1 => 'Prague', 2 => 'Brno', 3 => 'Empty' ] as $lid => $name ) {
			$q = max( 0.0, [ 1 => 5.0, 2 => 7.0, 3 => 0.0 ][ $lid ] - ( 1 === $lid && 20 === $pid ? 5 : 0 ) );
			$locs[] = [ 'id' => $lid, 'name' => $name, 'slug' => strtolower( $name ), 'quantity' => $q ];
			$total += $q;
		}
		$out[ $pid . ':' . $vid ] = [ 'quantity' => $total, 'locations' => $locs ];
	}
	return $out;
}, 10, 2 );

$integration->begin_read_scope();
WCMS_Inventory::$reads = 0;
do_action( 'minimal_pos_prefetch_stock', $products, null );
$bulk = array_map( $stock, $products );
$assert( $bulk == $live, 'bulk payloads identical to per-pair payloads' );
$assert( 0 === WCMS_Inventory::$reads, 'bulk path performs no per-location availability reads' );
$assert( 1 === $bulk_calls, 'one bulk call for the whole batch' );
$integration->end_read_scope();

// Regression: a single product reaches prefetch as a bare object (WP do_action unwrap).
$integration->begin_read_scope();
$bulk_calls = 0;
do_action( 'minimal_pos_prefetch_stock', [ $products[0] ], $products[0] );
$assert( 1 === $bulk_calls, 'single-product prefetch survives do_action unwrapping' );
$integration->end_read_scope();

// Provider declining (null) falls back to the per-pair path with identical results.
$GLOBALS['lp_filters']['minimal_pos_wcms_bulk_availability'] = [ fn( $r, $p ) => null ];
$integration->begin_read_scope();
do_action( 'minimal_pos_prefetch_stock', $products, null );
$assert( array_map( $stock, $products ) == $live, 'declining provider falls back to identical results' );
$integration->end_read_scope();

echo $failures ? "\n$failures of $checks checks FAILED\n" : "All $checks checks passed\n";
exit( $failures ? 1 : 0 );
