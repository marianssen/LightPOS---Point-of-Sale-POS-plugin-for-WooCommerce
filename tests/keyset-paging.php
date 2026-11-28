<?php
/**
 * Standalone regression test for LightPOS keyset product paging.
 *
 * Runs the REAL Minimal_POS_Product_Repository (its generated SQL fragments, cursor
 * encoding and paging loop) against an in-memory SQLite catalogue, with minimal
 * WordPress/WooCommerce stubs. It proves: no duplicates, no omissions, identical
 * order to a full sort, and identical results to numeric-page paging, for all four
 * sort modes and all three stock filters, with deliberately tied titles and prices.
 *
 * Usage:  php tests/keyset-paging.php
 * Needs:  php-cli with pdo_sqlite. It does not need WordPress.
 */

define( 'ABSPATH', __DIR__ );
error_reporting( E_ALL );

// ---------------------------------------------------------------- WP stubs ----
$GLOBALS['lp_filters'] = [];
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['lp_filters'][ $tag ][] = $cb; return true; }
function remove_filter( $tag, $cb, $prio = 10 ) {
	foreach ( $GLOBALS['lp_filters'][ $tag ] ?? [] as $i => $existing ) {
		if ( $existing === $cb ) { unset( $GLOBALS['lp_filters'][ $tag ][ $i ] ); }
	}
	return true;
}
function has_filter( $tag ) { return ! empty( $GLOBALS['lp_filters'][ $tag ] ); }
function apply_filters( $tag, $value, ...$rest ) {
	foreach ( $GLOBALS['lp_filters'][ $tag ] ?? [] as $cb ) { $value = $cb( $value, ...$rest ); }
	return $value;
}
function do_action( $tag, ...$args ) {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_title( $v ) { return strtolower( preg_replace( '/[^a-z0-9\-]+/i', '-', (string) $v ) ); }
function taxonomy_exists( $t ) { return false; }
function wp_strip_all_tags( $v ) { return strip_tags( (string) $v ); }
function wc_placeholder_img_src() { return 'placeholder.png'; }
function update_meta_cache( $type, $ids ) { return []; }
function get_post_meta( $id, $key, $single = false ) {
	$st = $GLOBALS['lp_pdo']->prepare( 'SELECT meta_value FROM wp_postmeta WHERE post_id = ? AND meta_key = ? LIMIT 1' );
	$st->execute( [ $id, $key ] );
	$v = $st->fetchColumn();
	return false === $v ? '' : $v;
}
function get_post_field( $field, $id, $ctx = 'display' ) {
	$st = $GLOBALS['lp_pdo']->prepare( 'SELECT post_title FROM wp_posts WHERE ID = ?' );
	$st->execute( [ $id ] );
	return (string) $st->fetchColumn();
}
function wc_get_product( $id ) {
	$st = $GLOBALS['lp_pdo']->prepare( 'SELECT ID FROM wp_posts WHERE ID = ?' );
	$st->execute( [ $id ] );
	return $st->fetchColumn() ? new WC_Product( (int) $id ) : false;
}

class WPDB_Stub {
	public $posts = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public function prepare( $sql, ...$args ) {
		$i = 0;
		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				return '%d' === $m[0] ? (string) (int) $v : "'" . str_replace( "'", "''", (string) $v ) . "'";
			},
			$sql
		);
	}
}
$GLOBALS['wpdb'] = new WPDB_Stub();

/** Executes the generated SQL, applying the repository's real posts_* filters. */
class WP_Query {
	public $posts = [];
	private $vars;
	public function __construct( $args ) {
		$this->vars = $args;
		$join    = apply_filters( 'posts_join', '', $this );
		$where   = apply_filters( 'posts_where', '', $this );
		$orderby = '';
		$ob      = $args['orderby'] ?? '';
		if ( is_array( $ob ) ) {
			$parts = [];
			foreach ( $ob as $field => $dir ) { $parts[] = ( 'title' === $field ? 'wp_posts.post_title' : 'wp_posts.ID' ) . ' ' . $dir; }
			$orderby = implode( ', ', $parts );
		} elseif ( 'meta_value_num' === $ob ) {
			$orderby = '( SELECT meta_value FROM wp_postmeta m WHERE m.post_id = wp_posts.ID AND m.meta_key = \'_price\' ) + 0 ' . ( $args['order'] ?? 'ASC' );
		}
		$orderby = apply_filters( 'posts_orderby', $orderby, $this );
		$sql     = "SELECT wp_posts.ID FROM wp_posts $join WHERE wp_posts.post_status = 'publish' $where"
			. ( $orderby ? " ORDER BY $orderby" : '' )
			. ' LIMIT ' . (int) $args['posts_per_page'] . ' OFFSET ' . (int) ( $args['offset'] ?? 0 );
		$this->posts = $GLOBALS['lp_pdo']->query( $sql )->fetchAll( PDO::FETCH_COLUMN );
	}
	public function get( $key ) { return $this->vars[ $key ] ?? ''; }
}

class WC_Product {
	private $id;
	public function __construct( $id ) { $this->id = $id; }
	public function get_id() { return $this->id; }
	public function is_type( $t ) { return 'simple' === $t; }
	public function get_type() { return 'simple'; }
	public function get_name() { return get_post_field( 'post_title', $this->id ); }
	public function get_sku() { return 'SKU' . $this->id; }
	public function get_image_id() { return 0; }
	public function get_price( $ctx = 'view' ) { return get_post_meta( $this->id, '_price' ); }
	public function get_stock_status() { return 0 === $this->id % 3 ? 'outofstock' : 'instock'; }
	public function is_in_stock() { return 0 !== $this->id % 3; }
	public function exists() { return true; }
	public function get_status() { return 'publish'; }
	public function managing_stock() { return true; }
	public function get_stock_quantity() { return 0 === $this->id % 3 ? 0 : 5; }
	public function get_children() { return []; }
}
class WC_Product_Variation extends WC_Product {}

class Minimal_POS_Settings { public function get( $k ) { return [ 'products_per_page' => 50, 'default_stock_status' => 'instock' ][ $k ] ?? ''; } }
class Minimal_POS_Currency_Manager {
	public function has_product_price( $p ) { return true; }
	public function get_product_price( $p ) { return 1.0; }
	public function format_product_price( $p ) { return '1'; }
}

require __DIR__ . '/../includes/class-product-repository.php';

// ----------------------------------------------------------------- fixture ----
$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$pdo->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_title TEXT, post_status TEXT)' );
$pdo->exec( 'CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INT, meta_key TEXT, meta_value TEXT)' );
$GLOBALS['lp_pdo'] = $pdo;

$titles = [ 'Apple', "Baker's Pack", 'Apple', 'Cherry', "Baker's Pack", 'Date 100%', 'Apple' ];
$prices = [ '9.99', '9.5', '10', '9.5', '0.25', '9.99', '100.10' ];
for ( $id = 1; $id <= 120; $id++ ) {
	$pdo->prepare( 'INSERT INTO wp_posts VALUES (?,?,?)' )->execute( [ $id, $titles[ $id % count( $titles ) ], 'publish' ] );
	if ( 0 !== $id % 11 ) { // every 11th product has no _price (excluded from price sorts, as before).
		$pdo->prepare( "INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (?, '_price', ?)" )->execute( [ $id, $prices[ $id % count( $prices ) ] ] );
	}
}

$repo = new Minimal_POS_Product_Repository( new Minimal_POS_Settings(), new Minimal_POS_Currency_Manager() );

$expected_order = static function ( string $sort, string $stock ) use ( $pdo ): array {
	$rows = $pdo->query( 'SELECT ID, post_title FROM wp_posts' )->fetchAll( PDO::FETCH_ASSOC );
	$out  = [];
	foreach ( $rows as $row ) {
		$id    = (int) $row['ID'];
		$price = get_post_meta( $id, '_price' );
		if ( in_array( $sort, [ 'price_asc', 'price_desc' ], true ) && '' === $price ) { continue; }
		$in = 0 !== $id % 3;
		if ( ( 'instock' === $stock && ! $in ) || ( 'outofstock' === $stock && $in ) ) { continue; }
		$out[] = [ 'id' => $id, 'title' => $row['post_title'], 'price' => (float) $price ];
	}
	$dir = in_array( $sort, [ 'title_desc', 'price_desc' ], true ) ? -1 : 1;
	usort(
		$out,
		static function ( $a, $b ) use ( $sort, $dir ) {
			$primary = str_starts_with( $sort, 'title' ) ? strcmp( $a['title'], $b['title'] ) : ( $a['price'] <=> $b['price'] );
			return $dir * ( 0 !== $primary ? $primary : ( $a['id'] <=> $b['id'] ) );
		}
	);
	return array_column( $out, 'id' );
};

$failures = 0;
$checks   = 0;
$assert   = static function ( bool $ok, string $label ) use ( &$failures, &$checks ): void {
	++$checks;
	if ( ! $ok ) { ++$failures; echo "FAIL: $label\n"; }
};

foreach ( [ 'title_asc', 'title_desc', 'price_asc', 'price_desc' ] as $sort ) {
	foreach ( [ 'all', 'instock', 'outofstock' ] as $stock ) {
		foreach ( [ 1, 7, 50 ] as $per_page ) {
			$expected = $expected_order( $sort, $stock );

			// Cursor paging.
			$ids = []; $cursor = ''; $guard = 0;
			do {
				$res = $repo->get_products( [ 'sort' => $sort, 'stock_status' => $stock, 'per_page' => $per_page, 'cursor' => $cursor ] );
				foreach ( $res['items'] as $item ) { $ids[] = $item['id']; }
				$cursor = $res['next_cursor'];
				$assert( $res['has_more'] === ( '' !== $cursor ), "$sort/$stock/$per_page has_more matches next_cursor" );
			} while ( $res['has_more'] && ++$guard < 500 );
			$assert( $ids === $expected, "$sort/$stock/$per_page cursor order == full sort (" . count( $ids ) . ' vs ' . count( $expected ) . ')' );
			$assert( count( $ids ) === count( array_unique( $ids ) ), "$sort/$stock/$per_page no duplicates" );

			// Numeric page paging must return the same sequence.
			$paged = []; $page = 1; $guard = 0;
			do {
				$res = $repo->get_products( [ 'sort' => $sort, 'stock_status' => $stock, 'per_page' => $per_page, 'page' => $page++ ] );
				foreach ( $res['items'] as $item ) { $paged[] = $item['id']; }
			} while ( $res['has_more'] && ++$guard < 500 );
			$assert( $paged === $expected, "$sort/$stock/$per_page page-number paging == full sort" );
		}
	}
}

// A cursor from a different query must be ignored, never applied.
$first  = $repo->get_products( [ 'sort' => 'title_asc', 'stock_status' => 'all', 'per_page' => 5 ] );
$wrong  = $repo->get_products( [ 'sort' => 'title_desc', 'stock_status' => 'all', 'per_page' => 5, 'cursor' => $first['next_cursor'] ] );
$fresh  = $repo->get_products( [ 'sort' => 'title_desc', 'stock_status' => 'all', 'per_page' => 5 ] );
$assert( array_column( $wrong['items'], 'id' ) === array_column( $fresh['items'], 'id' ), 'foreign cursor ignored' );
$junk = $repo->get_products( [ 'sort' => 'title_asc', 'stock_status' => 'all', 'per_page' => 5, 'cursor' => '!!not-a-cursor!!' ] );
$assert( array_column( $junk['items'], 'id' ) === array_column( $first['items'], 'id' ), 'malformed cursor ignored' );

echo $failures ? "\n$failures of $checks checks FAILED\n" : "All $checks checks passed\n";
exit( $failures ? 1 : 0 );
