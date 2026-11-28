<?php
/**
 * Product querying and serialization.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads POS product data.
 */
class Minimal_POS_Product_Repository {

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Currency manager.
	 *
	 * @var Minimal_POS_Currency_Manager
	 */
	private Minimal_POS_Currency_Manager $currency_manager;

	/**
	 * Cached search field definitions.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $search_field_definitions = [];

	/**
	 * Cached ACF field definitions by meta key.
	 *
	 * @var array<string,array<string,mixed>|null>
	 */
	private array $acf_fields_by_meta_key = [];

	/**
	 * Depth of active read-only scopes. Memoization below is only used inside one
	 * so that nothing is reused across requests' mutations (cart, checkout).
	 *
	 * @var int
	 */
	private int $read_scope_depth = 0;

	/**
	 * Request-local stock payloads by "product_id:parent_id".
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $stock_payload_memo = [];

	/**
	 * Request-local configured-price results by product ID.
	 *
	 * @var array<int,bool>
	 */
	private array $has_price_memo = [];

	/**
	 * Request-local variation objects by variable product ID.
	 *
	 * @var array<int,array<int,WC_Product_Variation>>
	 */
	private array $variations_memo = [];

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings         $settings Settings.
	 * @param Minimal_POS_Currency_Manager $currency_manager Currency manager.
	 */
	public function __construct( Minimal_POS_Settings $settings, Minimal_POS_Currency_Manager $currency_manager ) {
		$this->settings         = $settings;
		$this->currency_manager = $currency_manager;
	}

	/**
	 * Get product filter options.
	 *
	 * @return array<string,mixed>
	 */
	public function get_filter_options(): array {
		$options = [
			'categories' => $this->get_terms_for_taxonomy( 'product_cat' ),
			'tags'       => $this->get_terms_for_taxonomy( 'product_tag' ),
			'brands'     => [],
			'languages'  => [],
			'selected_language' => '',
			'selected_stock_status' => (string) $this->settings->get( 'default_stock_status' ),
			'visible_product_filters' => (array) $this->settings->get( 'visible_product_filters' ),
		];

		$brand_taxonomy = $this->get_brand_taxonomy();
		if ( $brand_taxonomy ) {
			$options['brands'] = $this->get_terms_for_taxonomy( $brand_taxonomy );
		}

		if ( function_exists( 'pll_languages_list' ) ) {
			$disabled = (array) $this->settings->get( 'disabled_languages' );
			$slugs    = pll_languages_list();
			$selected = $this->get_default_pos_language( $slugs, $disabled );

			foreach ( $slugs as $slug ) {
				if ( in_array( $slug, $disabled, true ) ) {
					continue;
				}

				$language               = function_exists( 'PLL' ) ? PLL()->model->get_language( $slug ) : null;
				$options['languages'][] = [
					'slug' => sanitize_key( $slug ),
					'name' => $language && ! empty( $language->name ) ? (string) $language->name : (string) $slug,
				];
			}

			$options['selected_language'] = $selected ?? '';
		}

		/**
		 * Filters the available POS filter options.
		 *
		 * @param array<string,mixed> $options Filter definitions.
		 */
		$options = (array) apply_filters( 'minimal_pos_filter_options', $options );

		foreach ( [ 'categories', 'tags', 'brands', 'languages', 'locations' ] as $filter_key ) {
			if ( empty( $options[ $filter_key ] ) || ! is_array( $options[ $filter_key ] ) ) {
				continue;
			}

			usort(
				$options[ $filter_key ],
				static fn( array $first, array $second ): int => strnatcasecmp( (string) ( $first['name'] ?? '' ), (string) ( $second['name'] ?? '' ) )
			);
		}

		return $options;
	}

	/**
	 * Get product list for POS.
	 *
	 * Accepts either an opaque `cursor` (keyset paging; preferred) or a numeric
	 * `page`. The response keeps `items`, `page`, `per_page` and `has_more` and adds
	 * `next_cursor` when more products follow.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<string,mixed>
	 */
	public function get_products( array $args ): array {
		$this->begin_read_scope();

		try {
			return $this->query_products( $args );
		} finally {
			$this->end_read_scope();
		}
	}

	/**
	 * Start a read-only scope (memoization allowed inside).
	 *
	 * @return void
	 */
	private function begin_read_scope(): void {
		++$this->read_scope_depth;
		do_action( 'minimal_pos_read_scope_begin' );
	}

	/**
	 * End a read-only scope; the outermost one drops all memoized values.
	 *
	 * @return void
	 */
	private function end_read_scope(): void {
		$this->read_scope_depth = max( 0, $this->read_scope_depth - 1 );

		if ( 0 === $this->read_scope_depth ) {
			$this->stock_payload_memo = [];
			$this->has_price_memo     = [];
			$this->variations_memo    = [];
		}

		do_action( 'minimal_pos_read_scope_end' );
	}

	/**
	 * Whether request-local memoization is currently safe.
	 *
	 * @return bool
	 */
	private function is_memoizing(): bool {
		return $this->read_scope_depth > 0;
	}

	/**
	 * Run the product listing query.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return array<string,mixed>
	 */
	private function query_products( array $args ): array {
		$page         = max( 1, absint( $args['page'] ?? 1 ) );
		$per_page     = max( 1, min( 100, absint( $args['per_page'] ?? $this->settings->get( 'products_per_page' ) ) ) );
		$stock_status = $this->sanitize_stock_status( $args['stock_status'] ?? $this->settings->get( 'default_stock_status' ) );
		$language     = $this->sanitize_language( $args['language'] ?? '' );
		$search       = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$sort         = $this->sanitize_sort_option( (string) ( $args['sort'] ?? 'title_asc' ) );
		$batch_size   = max( $per_page * 4, 100 );
		$chunk_size   = max( 25, $per_page );
		$signature    = $this->build_query_signature( $args, $search, $stock_status, $language, $sort );
		$empty        = [
			'items'       => [],
			'page'        => $page,
			'per_page'    => $per_page,
			'has_more'    => false,
			'next_cursor' => '',
		];

		$query_args = [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => $batch_size,
			// LightPOS never uses the total; skip SQL_CALC_FOUND_ROWS / COUNT.
			'no_found_rows'  => true,
		];

		$sort_args       = $this->get_sort_query_args( $sort );
		$expected_order  = $sort_args['orderby'];
		$query_args      = array_merge( $query_args, $sort_args );

		$tax_query = $this->build_tax_query( $args );
		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query;
		}

		if ( $language ) {
			$query_args['lang'] = $language;
		}

		if ( '' !== $search ) {
			$product_ids = $this->find_search_product_ids( $search, $language );
			if ( empty( $product_ids ) ) {
				return $empty;
			}

			$query_args['post__in'] = $product_ids;
		}

		$query_args = (array) apply_filters( 'minimal_pos_product_query_args', $query_args, $args );

		// Keyset paging is only safe while the ordering is the one it was built for.
		// A third-party filter that changes the ordering falls back to offset paging.
		$keyset_enabled = ( $query_args['orderby'] ?? null ) === $expected_order
			&& ( ! $this->is_price_sort( $sort ) || isset( $query_args['minimal_pos_price_sort'] ) );

		if ( ! $keyset_enabled ) {
			// Offset paging fallback keeps the original meta-based price ordering.
			if ( $this->is_price_sort( $sort ) && 'none' === ( $query_args['orderby'] ?? null ) ) {
				$query_args['meta_key'] = '_price';
				$query_args['orderby']  = 'meta_value_num';
				$query_args['order']    = $this->is_descending_sort( $sort ) ? 'DESC' : 'ASC';
			}

			unset( $query_args['minimal_pos_price_sort'] );
		}

		$after = null;
		$skip  = 0;

		if ( $keyset_enabled ) {
			$after = $this->decode_cursor( (string) ( $args['cursor'] ?? '' ), $signature );
		}

		if ( null === $after ) {
			$skip = ( $page - 1 ) * $per_page;
		}

		$validated     = [];
		$has_more      = false;
		$last_returned = 0;
		$offset        = 0;
		$scan_after    = $after;

		while ( true ) {
			$candidate_ids = $this->query_candidate_ids(
				$query_args,
				$batch_size,
				$keyset_enabled ? $scan_after : null,
				$keyset_enabled ? 0 : $offset,
				$sort
			);

			if ( empty( $candidate_ids ) ) {
				break;
			}

			// One query for all candidate meta instead of one per product.
			update_meta_cache( 'post', $candidate_ids );

			foreach ( array_chunk( $candidate_ids, $chunk_size ) as $chunk_ids ) {
				$products = [];

				foreach ( $chunk_ids as $product_id ) {
					$product = wc_get_product( $product_id );

					if ( $product instanceof WC_Product ) {
						$products[] = $product;
					}
				}

				// Lets stock integrations read live availability for the whole chunk at once.
				do_action( 'minimal_pos_prefetch_stock', $products, null );

				foreach ( $products as $product ) {
					if ( ! $this->matches_stock_filter( $product, $stock_status ) ) {
						continue;
					}

					if ( $skip > 0 ) {
						--$skip;
						continue;
					}

					if ( count( $validated ) < $per_page ) {
						$validated[]   = $this->build_product_summary( $product );
						$last_returned = (int) $product->get_id();
						continue;
					}

					$has_more = true;
					break 3;
				}
			}

			if ( count( $candidate_ids ) < $batch_size ) {
				break;
			}

			if ( $keyset_enabled ) {
				$last_candidate = (int) end( $candidate_ids );
				$scan_after     = [
					'k' => $this->get_sort_key( $last_candidate, $sort ),
					'i' => $last_candidate,
				];
			} else {
				$offset += $batch_size;
			}
		}

		$next_cursor = '';

		if ( $has_more && $keyset_enabled && $last_returned > 0 ) {
			$next_cursor = $this->encode_cursor( $signature, $this->get_sort_key( $last_returned, $sort ), $last_returned );
		}

		return [
			'items'       => $validated,
			'page'        => $page,
			'per_page'    => $per_page,
			'has_more'    => $has_more,
			'next_cursor' => $next_cursor,
		];
	}

	/**
	 * Fetch one batch of candidate product IDs, resuming after a keyset position.
	 *
	 * @param array<string,mixed>            $query_args Base WP_Query args.
	 * @param int                            $limit Batch size.
	 * @param array{k:string,i:int}|null     $after Last seen sort key + ID, or null.
	 * @param int                            $offset Offset (offset paging fallback only).
	 * @param string                         $sort Sort option.
	 * @return int[]
	 */
	private function query_candidate_ids( array $query_args, int $limit, ?array $after, int $offset, string $sort ): array {
		$query_args['posts_per_page'] = $limit;

		if ( $offset > 0 ) {
			$query_args['offset'] = $offset;
		}

		if ( null !== $after ) {
			$query_args['minimal_pos_keyset'] = [
				'k'    => (string) $after['k'],
				'i'    => (int) $after['i'],
				'desc' => $this->is_descending_sort( $sort ),
				'sort' => $sort,
			];
		}

		add_filter( 'posts_join', [ $this, 'filter_posts_join' ], 10, 2 );
		add_filter( 'posts_where', [ $this, 'filter_posts_where' ], 10, 2 );
		add_filter( 'posts_orderby', [ $this, 'filter_posts_orderby' ], 10, 2 );

		try {
			$query = new WP_Query( $query_args );
		} finally {
			remove_filter( 'posts_join', [ $this, 'filter_posts_join' ], 10 );
			remove_filter( 'posts_where', [ $this, 'filter_posts_where' ], 10 );
			remove_filter( 'posts_orderby', [ $this, 'filter_posts_orderby' ], 10 );
		}

		return array_map( 'absint', (array) $query->posts );
	}

	/**
	 * Join the price meta row for price sorting (same rows as the former meta_key sort).
	 *
	 * @param string   $join Join SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function filter_posts_join( $join, $query ) {
		if ( ! $query instanceof WP_Query || ! $query->get( 'minimal_pos_price_sort' ) ) {
			return $join;
		}

		global $wpdb;

		return $join . " INNER JOIN {$wpdb->postmeta} AS minimal_pos_price ON ( {$wpdb->posts}.ID = minimal_pos_price.post_id AND minimal_pos_price.meta_key = '_price' )";
	}

	/**
	 * Add the keyset condition so a page starts after the previous page's last row.
	 *
	 * @param string   $where Where SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function filter_posts_where( $where, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $where;
		}

		$keyset = $query->get( 'minimal_pos_keyset' );

		if ( ! is_array( $keyset ) ) {
			return $where;
		}

		global $wpdb;

		$operator = ! empty( $keyset['desc'] ) ? '<' : '>';
		$id       = (int) $keyset['i'];
		$key      = (string) $keyset['k'];

		if ( $query->get( 'minimal_pos_price_sort' ) ) {
			// Both sides are coerced identically (+0) to match the ORDER BY expression.
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Operator is a fixed literal; values are placeholders.
				" AND ( ( minimal_pos_price.meta_value + 0 ) {$operator} ( %s + 0 ) OR ( ( minimal_pos_price.meta_value + 0 ) = ( %s + 0 ) AND {$wpdb->posts}.ID {$operator} %d ) )",
				$key,
				$key,
				$id
			);
		} else {
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Operator is a fixed literal; values are placeholders.
				" AND ( {$wpdb->posts}.post_title {$operator} %s OR ( {$wpdb->posts}.post_title = %s AND {$wpdb->posts}.ID {$operator} %d ) )",
				$key,
				$key,
				$id
			);
		}

		return $where . $sql;
	}

	/**
	 * Deterministic price ordering (price, then ID) for keyset paging.
	 *
	 * @param string   $orderby Order SQL.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function filter_posts_orderby( $orderby, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $orderby;
		}

		$direction = strtoupper( (string) $query->get( 'minimal_pos_price_sort' ) );

		if ( ! in_array( $direction, [ 'ASC', 'DESC' ], true ) ) {
			return $orderby;
		}

		global $wpdb;

		return "( minimal_pos_price.meta_value + 0 ) {$direction}, {$wpdb->posts}.ID {$direction}";
	}

	/**
	 * Whether a sort option orders by price.
	 *
	 * @param string $sort Sort option.
	 * @return bool
	 */
	private function is_price_sort( string $sort ): bool {
		return in_array( $sort, [ 'price_asc', 'price_desc' ], true );
	}

	/**
	 * Whether a sort option is descending.
	 *
	 * @param string $sort Sort option.
	 * @return bool
	 */
	private function is_descending_sort( string $sort ): bool {
		return in_array( $sort, [ 'title_desc', 'price_desc' ], true );
	}

	/**
	 * Raw sort key for a product, exactly as the SQL ORDER BY sees it.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $sort Sort option.
	 * @return string
	 */
	private function get_sort_key( int $product_id, string $sort ): string {
		if ( $this->is_price_sort( $sort ) ) {
			return (string) get_post_meta( $product_id, '_price', true );
		}

		return (string) get_post_field( 'post_title', $product_id, 'raw' );
	}

	/**
	 * Hash of everything that changes which products a cursor refers to.
	 *
	 * @param array<string,mixed> $args Raw request args.
	 * @param string              $search Search term.
	 * @param string              $stock_status Stock filter.
	 * @param string|null         $language Language.
	 * @param string              $sort Sort option.
	 * @return string
	 */
	private function build_query_signature( array $args, string $search, string $stock_status, ?string $language, string $sort ): string {
		return md5(
			(string) wp_json_encode(
				[
					$search,
					$stock_status,
					(string) $language,
					$sort,
					(string) ( $args['category'] ?? '' ),
					(string) ( $args['tag'] ?? '' ),
					(string) ( $args['brand'] ?? '' ),
					(string) ( $args['location'] ?? '' ),
				]
			)
		);
	}

	/**
	 * Encode an opaque paging cursor.
	 *
	 * @param string $signature Query signature.
	 * @param string $key Sort key of the last returned product.
	 * @param int    $id Last returned product ID.
	 * @return string
	 */
	private function encode_cursor( string $signature, string $key, int $id ): string {
		$json = (string) wp_json_encode(
			[
				'v' => 1,
				's' => $signature,
				'k' => $key,
				'i' => $id,
			]
		);

		return rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Opaque paging token, not obfuscation.
	}

	/**
	 * Decode a cursor; null when absent, malformed, or built for a different query.
	 *
	 * @param string $cursor Raw cursor.
	 * @param string $signature Expected query signature.
	 * @return array{k:string,i:int}|null
	 */
	private function decode_cursor( string $cursor, string $signature ): ?array {
		if ( '' === $cursor || strlen( $cursor ) > 2048 || ! preg_match( '/^[A-Za-z0-9_-]+$/', $cursor ) ) {
			return null;
		}

		$json = base64_decode( strtr( $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Opaque paging token.
		$data = is_string( $json ) ? json_decode( $json, true ) : null;

		if (
			! is_array( $data )
			|| 1 !== ( $data['v'] ?? null )
			|| ! isset( $data['s'], $data['k'], $data['i'] )
			|| ! is_string( $data['s'] )
			|| ! hash_equals( $signature, $data['s'] )
			|| ! is_scalar( $data['k'] )
			|| (int) $data['i'] <= 0
		) {
			return null;
		}

		return [
			'k' => (string) $data['k'],
			'i' => (int) $data['i'],
		];
	}

	/**
	 * Sanitize POS sort option.
	 *
	 * @param string $sort Raw sort value.
	 * @return string
	 */
	private function sanitize_sort_option( string $sort ): string {
		$allowed = [ 'title_asc', 'title_desc', 'price_asc', 'price_desc' ];

		return in_array( $sort, $allowed, true ) ? $sort : 'title_asc';
	}

	/**
	 * Build WP_Query args for the selected sort mode.
	 *
	 * Every mode has a unique-ID tiebreaker so equal titles/prices page without
	 * duplicates or omissions.
	 *
	 * @param string $sort Sanitized sort value.
	 * @return array<string,mixed>
	 */
	private function get_sort_query_args( string $sort ): array {
		switch ( $sort ) {
			case 'title_desc':
				return [
					'orderby' => [
						'title' => 'DESC',
						'ID'    => 'DESC',
					],
				];

			case 'price_asc':
				return [
					'orderby'                => 'none',
					'minimal_pos_price_sort' => 'ASC',
				];

			case 'price_desc':
				return [
					'orderby'                => 'none',
					'minimal_pos_price_sort' => 'DESC',
				];

			case 'title_asc':
			default:
				return [
					'orderby' => [
						'title' => 'ASC',
						'ID'    => 'ASC',
					],
				];
		}
	}

	/**
	 * Get product detail.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string,mixed>|null
	 */
	public function get_product_detail( int $product_id, string $stock_status = 'all' ): ?array {
		$this->begin_read_scope();

		try {
			return $this->query_product_detail( $product_id, $stock_status );
		} finally {
			$this->end_read_scope();
		}
	}

	/**
	 * Build product detail inside a read scope.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $stock_status Variation stock filter.
	 * @return array<string,mixed>|null
	 */
	private function query_product_detail( int $product_id, string $stock_status ): ?array {
		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		// Read availability for the parent and every variation in one bulk call.
		$variation_objects = $product->is_type( 'variable' ) ? $this->get_variation_objects( $product ) : [];
		do_action( 'minimal_pos_prefetch_stock', array_merge( [ $product ], array_values( $variation_objects ) ), $product );

		$data = $this->build_product_summary( $product );

		$data['description'] = wp_strip_all_tags( (string) $product->get_short_description() );
		$data['variations']  = [];
		$data['attributes']  = [];

		$stock_status = $this->sanitize_stock_status( $stock_status );

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $variation_objects as $variation ) {
				$formatted_attributes = $this->get_formatted_variation_attributes( $variation, $product );
				$stock_data           = $this->get_product_stock_data( $variation, $product );

				if ( ! $this->matches_stock_payload( $stock_data, $stock_status ) ) {
					continue;
				}

				$has_variation_price = $this->has_configured_price( $variation );

				$data['variations'][] = [
					'id'            => $variation->get_id(),
					'attributes'    => $formatted_attributes,
					'summary'       => $this->build_variation_summary( $formatted_attributes ),
					'name'          => wp_strip_all_tags( $variation->get_name() ),
					'price_raw'     => $has_variation_price ? $this->currency_manager->get_product_price( $variation ) : null,
					'price_html'    => $has_variation_price ? $this->currency_manager->format_product_price( $variation ) : '&ndash;',
					'has_price'     => $has_variation_price,
					'stock_status'  => $stock_data['stock_status'],
					'is_in_stock'   => $stock_data['is_in_stock'],
					'purchasable'   => $stock_data['purchasable'],
					'stock_quantity' => $stock_data['stock_quantity'],
					'stock_source'  => $stock_data['stock_source'],
					'stock_locations' => $stock_data['stock_locations'],
				];
			}
		}

		foreach ( $product->get_attributes() as $attribute ) {
			$data['attributes'][] = [
				'name'    => wc_attribute_label( $attribute->get_name() ),
				'options' => $attribute->get_options(),
			];
		}

		return $data;
	}

	/**
	 * Build a summary payload.
	 *
	 * @param WC_Product $product Product object.
	 * @return array<string,mixed>
	 */
	private function build_product_summary( WC_Product $product ): array {
		$image_id   = $product->get_image_id();
		$stock_data = $this->get_product_stock_data( $product );

		$has_price = $this->has_configured_price( $product );

		$data = [
			'id'             => $product->get_id(),
			'type'           => $product->get_type(),
			'title'          => wp_strip_all_tags( $product->get_name() ),
			'sku'            => (string) $product->get_sku(),
			'image'          => [
				'id'  => $image_id,
				// WooCommerce's product image size keeps the original proportions (never
				// cropped). Falls back to another uncropped copy if it was not generated.
				'url' => $image_id ? self::get_image_url( (int) $image_id, 300, 'woocommerce_single' ) : wc_placeholder_img_src(),
				'alt' => $image_id ? get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '',
			],
			'price_raw'      => $has_price ? $this->currency_manager->get_product_price( $product ) : null,
			'price_html'     => $has_price ? $this->currency_manager->format_product_price( $product ) : '&ndash;',
			'has_price'      => $has_price,
			'stock_status'   => $stock_data['stock_status'],
			'is_in_stock'    => $stock_data['is_in_stock'],
			'purchasable'    => $stock_data['purchasable'],
			'stock_quantity' => $stock_data['stock_quantity'],
			'stock_source'   => $stock_data['stock_source'],
			'stock_locations' => $stock_data['stock_locations'],
			'is_variable'    => $product->is_type( 'variable' ),
		];

		if ( $product->is_type( 'variable' ) ) {
			$data['variation_count'] = count( $product->get_children() );
		}

		return (array) apply_filters( 'minimal_pos_product_response', $data, $product );
	}

	/**
	 * Build taxonomy filters.
	 *
	 * @param array<string,mixed> $args Incoming args.
	 * @return array<int,array<string,mixed>>
	 */
	private function build_tax_query( array $args ): array {
		$tax_query = [];

		$map = [
			'category' => 'product_cat',
			'tag'      => 'product_tag',
		];

		foreach ( $map as $arg_key => $taxonomy ) {
			if ( empty( $args[ $arg_key ] ) ) {
				continue;
			}

			$field       = is_numeric( $args[ $arg_key ] ) ? 'term_id' : 'slug';
			$tax_query[] = [
				'taxonomy' => $taxonomy,
				'field'    => $field,
				'terms'    => is_numeric( $args[ $arg_key ] ) ? absint( $args[ $arg_key ] ) : sanitize_title( (string) $args[ $arg_key ] ),
			];
		}

		$brand_taxonomy = $this->get_brand_taxonomy();
		if ( $brand_taxonomy && ! empty( $args['brand'] ) ) {
			$tax_query[] = [
				'taxonomy' => $brand_taxonomy,
				'field'    => is_numeric( $args['brand'] ) ? 'term_id' : 'slug',
				'terms'    => is_numeric( $args['brand'] ) ? absint( $args['brand'] ) : sanitize_title( (string) $args['brand'] ),
			];
		}

		return $tax_query;
	}

	/**
	 * Search products by title/content and whitelisted meta.
	 *
	 * @param string      $search Search term.
	 * @param string|null $language Language slug.
	 * @return int[]
	 */
	private function find_search_product_ids( string $search, ?string $language ): array {
		$post_ids = [];
		$query    = new WP_Query(
			[
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 300,
				'no_found_rows'  => true,
				's'              => $search,
				'lang'           => $language,
			]
		);

		if ( ! empty( $query->posts ) ) {
			$post_ids = array_map( 'absint', $query->posts );
		}

		global $wpdb;

		$search_fields = $this->get_search_field_definitions();

		if ( ! empty( $search_fields['plain_meta_keys'] ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $search_fields['plain_meta_keys'] ), '%s' ) );
			$like         = '%' . $wpdb->esc_like( $search ) . '%';
			$sql          = "
				SELECT DISTINCT p.ID
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				WHERE p.post_type = 'product'
					AND p.post_status = 'publish'
					AND pm.meta_key IN ({$placeholders})
					AND pm.meta_value LIKE %s
			";
			$params       = array_merge( $search_fields['plain_meta_keys'], [ $like ] );
			$cache_key    = 'product_meta_search:' . md5( wp_json_encode( $params ) );
			$meta_ids     = wp_cache_get( $cache_key, 'minimal_pos' );

			if ( false === $meta_ids ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Dynamic placeholder count is prepared here and cached immediately.
				$meta_ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
				wp_cache_set( $cache_key, $meta_ids, 'minimal_pos', MINUTE_IN_SECONDS );
			}

			if ( is_array( $meta_ids ) ) {
				$post_ids = array_merge( $post_ids, array_map( 'absint', $meta_ids ) );
			}
		}

		if ( ! empty( $search_fields['related_fields'] ) ) {
			foreach ( $search_fields['related_fields'] as $definition ) {
				$related_ids = $this->find_related_object_ids_for_search( $definition, $search, $language );

				if ( empty( $related_ids ) ) {
					continue;
				}

				$meta_ids = $this->find_product_ids_by_related_meta_values( (string) $definition['key'], $related_ids );

				if ( ! empty( $meta_ids ) ) {
					$post_ids = array_merge( $post_ids, $meta_ids );
				}
			}
		}

		return array_values( array_unique( array_filter( $post_ids ) ) );
	}

	/**
	 * Product search placeholder listing the configured searchable meta keys.
	 *
	 * Starts from "Search title, content, SKU…" and appends a readable label for
	 * every extra key in "Searchable meta keys" (ACF field label when available,
	 * otherwise a humanized key), e.g. "Search title, content, SKU, Autor, EAN…".
	 *
	 * @return string
	 */
	public function get_search_placeholder(): string {
		$base   = __( 'Search title, content, SKU…', 'lightpos-point-of-sale-pos-for-woocommerce' );
		$labels = [];

		foreach ( (array) $this->settings->get( 'search_meta_keys' ) as $meta_key ) {
			$meta_key = sanitize_key( (string) $meta_key );

			// Empty keys are skipped; SKU is already part of the base text.
			if ( '' === $meta_key || '_sku' === $meta_key ) {
				continue;
			}

			$label = $this->get_search_meta_key_label( $meta_key );

			// Lowercase to match the base text ("…obsah, SKU, autor"); keep acronyms
			// written in all caps (EAN, ISBN) as they are.
			if ( $label !== mb_strtoupper( $label ) ) {
				$label = mb_strtolower( $label );
			}

			if ( '' !== $label && ! in_array( mb_strtolower( $label ), array_map( 'mb_strtolower', $labels ), true ) ) {
				$labels[] = $label;
			}
		}

		$placeholder = $labels
			? preg_replace( '/[\s.…]+$/u', '', $base ) . ', ' . implode( ', ', $labels ) . '…'
			: $base;

		/**
		 * Filters the POS product search placeholder.
		 *
		 * @param string   $placeholder Placeholder text.
		 * @param string[] $labels Labels derived from the searchable meta keys.
		 */
		return (string) apply_filters( 'minimal_pos_search_placeholder', $placeholder, $labels );
	}

	/**
	 * Human-readable label for a searchable product meta key.
	 *
	 * @param string $meta_key Product meta key.
	 * @return string
	 */
	private function get_search_meta_key_label( string $meta_key ): string {
		$known = [
			'_global_unique_id' => 'EAN',
		];

		if ( isset( $known[ $meta_key ] ) ) {
			return $known[ $meta_key ];
		}

		$acf_field = $this->get_acf_field_by_meta_key( $meta_key );

		if ( ! empty( $acf_field['label'] ) ) {
			return wp_strip_all_tags( (string) $acf_field['label'] );
		}

		$label = trim( str_replace( [ '_', '-' ], ' ', $meta_key ) );

		return $label;
	}

	/**
	 * URL of an image copy that keeps the original's proportions (so artwork is
	 * never cropped): $preferred_size when it was generated, otherwise the
	 * smallest generated uncropped copy at least $min_width wide.
	 *
	 * Does not rely on a particular size name: themes can switch sizes off (this
	 * site sets "thumbnail" and "medium" to 0x0), in which case asking for them
	 * makes WordPress return the full original. When no copy is wide enough, the
	 * original is the closest match and is used.
	 *
	 * @param int    $image_id       Attachment ID.
	 * @param int    $min_width      Minimum width in pixels for the fallback choice.
	 * @param string $preferred_size Image size to use when it exists and is uncropped.
	 * @return string
	 */
	public static function get_image_url( int $image_id, int $min_width, string $preferred_size = '' ): string {
		$original = (string) wp_get_attachment_url( $image_id );
		$meta     = wp_get_attachment_metadata( $image_id );

		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
			return $original;
		}

		$ratio = (float) $meta['width'] / (float) $meta['height'];

		if ( '' !== $preferred_size && ! empty( $meta['sizes'][ $preferred_size ]['width'] ) && ! empty( $meta['sizes'][ $preferred_size ]['height'] ) ) {
			$preferred = $meta['sizes'][ $preferred_size ];
			if ( abs( ( (int) $preferred['width'] / (int) $preferred['height'] ) - $ratio ) <= $ratio * 0.02 ) {
				$url = wp_get_attachment_image_url( $image_id, $preferred_size );
				if ( $url ) {
					return (string) $url;
				}
			}
		}

		$best   = null;
		$best_w = PHP_INT_MAX;

		// Never fall back to a cropped copy; the original is better than a trimmed image.

		foreach ( $meta['sizes'] as $name => $size ) {
			$width  = (int) ( $size['width'] ?? 0 );
			$height = (int) ( $size['height'] ?? 0 );

			if ( $width <= 0 || $height <= 0 || abs( ( $width / $height ) - $ratio ) > $ratio * 0.02 ) {
				continue; // Missing data or a cropped copy.
			}

			if ( $width >= $min_width && $width < $best_w ) {
				$best   = (string) $name;
				$best_w = $width;
			}
		}

		$url = null !== $best ? wp_get_attachment_image_url( $image_id, $best ) : false;

		return $url ? (string) $url : $original;
	}

	/**
	 * Build search definitions for whitelisted product meta keys.
	 *
	 * @return array{plain_meta_keys:string[],related_fields:array<int,array<string,mixed>>}
	 */
	private function get_search_field_definitions(): array {
		$meta_keys = (array) $this->settings->get( 'search_meta_keys' );
		$result    = [
			'plain_meta_keys' => [],
			'related_fields'  => [],
		];

		foreach ( $meta_keys as $meta_key ) {
			$meta_key = sanitize_key( (string) $meta_key );

			if ( '' === $meta_key ) {
				continue;
			}

			if ( isset( $this->search_field_definitions[ $meta_key ] ) ) {
				$definition = $this->search_field_definitions[ $meta_key ];
			} else {
				$definition                                  = $this->build_search_field_definition( $meta_key );
				$this->search_field_definitions[ $meta_key ] = $definition;
			}

			if ( 'plain' === $definition['mode'] ) {
				$result['plain_meta_keys'][] = $meta_key;
				continue;
			}

			$result['related_fields'][] = $definition;
		}

		return $result;
	}

	/**
	 * Build search behavior for a product meta key.
	 *
	 * @param string $meta_key Product meta key.
	 * @return array<string,mixed>
	 */
	private function build_search_field_definition( string $meta_key ): array {
		$definition = [
			'key'  => $meta_key,
			'mode' => 'plain',
		];

		$acf_field = $this->get_acf_field_by_meta_key( $meta_key );

		if ( empty( $acf_field['type'] ) ) {
			return $definition;
		}

		switch ( $acf_field['type'] ) {
			case 'relationship':
			case 'post_object':
			case 'page_link':
				$definition['mode']       = 'related_posts';
				$definition['post_types'] = $this->normalize_acf_list_setting( $acf_field['post_type'] ?? [] );
				break;

			case 'taxonomy':
				$definition['mode']       = 'related_terms';
				$definition['taxonomies'] = $this->normalize_acf_list_setting( $acf_field['taxonomy'] ?? [] );
				break;

			case 'user':
				$definition['mode'] = 'related_users';
				break;
		}

		/**
		 * Filters the search definition for a whitelisted POS product meta key.
		 *
		 * @param array<string,mixed> $definition Search definition.
		 * @param string              $meta_key Product meta key.
		 * @param array<string,mixed>|null $acf_field Resolved ACF field config.
		 */
		return (array) apply_filters( 'minimal_pos_search_field_definition', $definition, $meta_key, $acf_field );
	}

	/**
	 * Resolve an ACF field definition for a product meta key.
	 *
	 * @param string $meta_key Product meta key.
	 * @return array<string,mixed>|null
	 */
	private function get_acf_field_by_meta_key( string $meta_key ): ?array {
		if ( isset( $this->acf_fields_by_meta_key[ $meta_key ] ) ) {
			return $this->acf_fields_by_meta_key[ $meta_key ];
		}

		if ( ! function_exists( 'acf_get_field' ) ) {
			$this->acf_fields_by_meta_key[ $meta_key ] = null;

			return null;
		}

		$field = null;

		$field_key = $this->find_acf_field_key_from_reference_meta( $meta_key );
		if ( $field_key ) {
			$resolved = acf_get_field( $field_key );

			if ( is_array( $resolved ) && ! empty( $resolved['type'] ) ) {
				$field = $resolved;
			}
		}

		if ( ! is_array( $field ) && function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			$field = $this->find_acf_field_from_groups( $meta_key );
		}

		$this->acf_fields_by_meta_key[ $meta_key ] = is_array( $field ) ? $field : null;

		return $this->acf_fields_by_meta_key[ $meta_key ];
	}

	/**
	 * Find the stored ACF field key for a product meta key.
	 *
	 * @param string $meta_key Product meta key.
	 * @return string|null
	 */
	private function find_acf_field_key_from_reference_meta( string $meta_key ): ?string {
		global $wpdb;

		$reference_key = '_' . $meta_key;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is memoized in the repository instance via $acf_fields_by_meta_key.
		$field_key     = $wpdb->get_var(
			$wpdb->prepare(
				"
				SELECT pm.meta_value
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_type = 'product'
					AND pm.meta_key = %s
					AND pm.meta_value <> ''
				LIMIT 1
				",
				$reference_key
			)
		);

		if ( ! is_string( $field_key ) || '' === $field_key ) {
			return null;
		}

		return sanitize_key( $field_key );
	}

	/**
	 * Search ACF field groups for a matching field definition.
	 *
	 * @param string $meta_key Product meta key.
	 * @return array<string,mixed>|null
	 */
	private function find_acf_field_from_groups( string $meta_key ): ?array {
		$field_groups = acf_get_field_groups(
			[
				'post_type' => 'product',
			]
		);

		foreach ( $field_groups as $field_group ) {
			$fields = acf_get_fields( $field_group );

			if ( ! is_array( $fields ) ) {
				continue;
			}

			$field = $this->find_acf_field_in_tree( $fields, $meta_key );

			if ( is_array( $field ) ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * Find an ACF field by name or key within nested field definitions.
	 *
	 * @param array<int,array<string,mixed>> $fields Field tree.
	 * @param string                         $meta_key Product meta key.
	 * @return array<string,mixed>|null
	 */
	private function find_acf_field_in_tree( array $fields, string $meta_key ): ?array {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			if ( $meta_key === ( $field['name'] ?? '' ) || $meta_key === ( $field['key'] ?? '' ) ) {
				return $field;
			}

			if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
				$sub_field = $this->find_acf_field_in_tree( $field['sub_fields'], $meta_key );

				if ( is_array( $sub_field ) ) {
					return $sub_field;
				}
			}

			if ( ! empty( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
				foreach ( $field['layouts'] as $layout ) {
					if ( empty( $layout['sub_fields'] ) || ! is_array( $layout['sub_fields'] ) ) {
						continue;
					}

					$sub_field = $this->find_acf_field_in_tree( $layout['sub_fields'], $meta_key );

					if ( is_array( $sub_field ) ) {
						return $sub_field;
					}
				}
			}
		}

		return null;
	}

	/**
	 * Normalize ACF list settings to a clean string array.
	 *
	 * @param mixed $values Raw field setting.
	 * @return string[]
	 */
	private function normalize_acf_list_setting( $values ): array {
		if ( ! is_array( $values ) ) {
			$values = '' === (string) $values ? [] : [ (string) $values ];
		}

		return array_values(
			array_filter(
				array_map(
					static function ( $value ): string {
						return sanitize_key( (string) $value );
					},
					$values
				)
			)
		);
	}

	/**
	 * Find related object IDs for an ACF relationship-like field.
	 *
	 * @param array<string,mixed> $definition Search definition.
	 * @param string              $search Search term.
	 * @param string|null         $language Selected product language.
	 * @return int[]
	 */
	private function find_related_object_ids_for_search( array $definition, string $search, ?string $language ): array {
		switch ( $definition['mode'] ) {
			case 'related_posts':
				return $this->find_related_post_ids( $search, $language, $definition['post_types'] ?? [] );

			case 'related_terms':
				return $this->find_related_term_ids( $search, $definition['taxonomies'] ?? [] );

			case 'related_users':
				return $this->find_related_user_ids( $search );
		}

		return [];
	}

	/**
	 * Find related post IDs matching a search term.
	 *
	 * @param string      $search Search term.
	 * @param string|null $language Selected language.
	 * @param string[]    $post_types Allowed post types.
	 * @return int[]
	 */
	private function find_related_post_ids( string $search, ?string $language, array $post_types ): array {
		$query_args = [
			'post_type'              => ! empty( $post_types ) ? $post_types : 'any',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => 60,
			'no_found_rows'          => true,
			's'                      => $search,
			'orderby'                => 'relevance',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		];

		if ( $language ) {
			$query_args['lang'] = $language;
		}

		/**
		 * Filters the related-post search args used for ACF relationship field search.
		 *
		 * @param array<string,mixed> $query_args WP_Query args.
		 * @param string              $search Search term.
		 * @param string[]            $post_types Allowed post types.
		 */
		$query_args = (array) apply_filters( 'minimal_pos_related_post_search_args', $query_args, $search, $post_types );
		$query      = new WP_Query( $query_args );

		return array_values( array_filter( array_map( 'absint', (array) $query->posts ) ) );
	}

	/**
	 * Find related term IDs matching a search term.
	 *
	 * @param string   $search Search term.
	 * @param string[] $taxonomies Allowed taxonomies.
	 * @return int[]
	 */
	private function find_related_term_ids( string $search, array $taxonomies ): array {
		$term_query = new WP_Term_Query(
			[
				'taxonomy'   => ! empty( $taxonomies ) ? $taxonomies : get_taxonomies( [ 'public' => true ], 'names' ),
				'hide_empty' => false,
				'number'     => 60,
				'search'     => $search,
				'fields'     => 'ids',
			]
		);

		$term_ids = $term_query->get_terms();

		if ( ! is_array( $term_ids ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'absint', $term_ids ) ) );
	}

	/**
	 * Find related user IDs matching a search term.
	 *
	 * @param string $search Search term.
	 * @return int[]
	 */
	private function find_related_user_ids( string $search ): array {
		$query = new WP_User_Query(
			[
				'number'         => 60,
				'fields'         => 'ids',
				'search'         => '*' . esc_attr( $search ) . '*',
				'search_columns' => [ 'display_name', 'user_email', 'user_login' ],
			]
		);

		$user_ids = $query->get_results();

		if ( ! is_array( $user_ids ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'absint', $user_ids ) ) );
	}

	/**
	 * Find products whose meta references one of the provided object IDs.
	 *
	 * Supports both scalar IDs and serialized ACF arrays.
	 *
	 * @param string $meta_key Product meta key.
	 * @param int[]  $related_ids Related object IDs.
	 * @return int[]
	 */
	private function find_product_ids_by_related_meta_values( string $meta_key, array $related_ids ): array {
		global $wpdb;

		$related_ids = array_values( array_unique( array_filter( array_map( 'absint', $related_ids ) ) ) );

		if ( '' === $meta_key || empty( $related_ids ) ) {
			return [];
		}

		$where_parts = [];
		$params      = [ $meta_key ];

		foreach ( $related_ids as $related_id ) {
			$related_id_string = (string) $related_id;
			$where_parts[]     = '( pm.meta_value = %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s )';
			$params[]          = $related_id_string;
			$params[]          = '%"' . $wpdb->esc_like( $related_id_string ) . '"%';
			$params[]          = '%i:' . $wpdb->esc_like( $related_id_string ) . ';%';
		}

		$sql = "
			SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			WHERE p.post_type = 'product'
				AND p.post_status = 'publish'
				AND pm.meta_key = %s
				AND (
					" . implode( ' OR ', $where_parts ) . "
				)
		";

		$cache_key   = 'related_meta_products:' . md5( wp_json_encode( $params ) );
		$product_ids = wp_cache_get( $cache_key, 'minimal_pos' );

		if ( false === $product_ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared -- Dynamic related-ID conditions are prepared here and cached immediately.
			$product_ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
			wp_cache_set( $cache_key, $product_ids, 'minimal_pos', MINUTE_IN_SECONDS );
		}

		if ( ! is_array( $product_ids ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'absint', $product_ids ) ) );
	}

	/**
	 * Match stock filter.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $stock_status Filter value.
	 * @return bool
	 */
	private function matches_stock_filter( WC_Product $product, string $stock_status ): bool {
		if ( 'all' === $stock_status ) {
			return true;
		}

		if ( $product->is_type( 'variable' ) ) {
			$has_matching_variation = false;

			foreach ( $this->get_variation_objects( $product ) as $variation ) {
				$variation_stock = $this->get_product_stock_data( $variation, $product );

				if ( $this->matches_stock_payload( $variation_stock, $stock_status ) ) {
					$has_matching_variation = true;
					break;
				}
			}

			return $has_matching_variation;
		}

		$stock_data = $this->get_product_stock_data( $product );

		return $this->matches_stock_payload( $stock_data, $stock_status );
	}

	/**
	 * Match a serialized stock payload against the requested stock filter.
	 *
	 * @param array<string,mixed> $stock_data Stock payload.
	 * @param string              $stock_status Filter value.
	 * @return bool
	 */
	private function matches_stock_payload( array $stock_data, string $stock_status ): bool {
		if ( 'all' === $stock_status ) {
			return true;
		}

		return 'instock' === $stock_status ? ! empty( $stock_data['is_in_stock'] ) : empty( $stock_data['is_in_stock'] );
	}

	/**
	 * Build stock payload for POS responses.
	 *
	 * @param WC_Product      $product Product object.
	 * @param WC_Product|null $parent_product Parent product when available.
	 * @return array{stock_status:string,is_in_stock:bool,purchasable:bool,stock_quantity:?float,stock_source:string,stock_locations:array<int,array<string,mixed>>}
	 */
	private function get_product_stock_data( WC_Product $product, ?WC_Product $parent_product = null ): array {
		$memo_key = $product->get_id() . ':' . ( $parent_product ? $parent_product->get_id() : 0 );

		if ( $this->is_memoizing() && isset( $this->stock_payload_memo[ $memo_key ] ) ) {
			return $this->stock_payload_memo[ $memo_key ];
		}

		$stock_data = [
			'stock_status'   => (string) $product->get_stock_status(),
			'is_in_stock'    => (bool) $product->is_in_stock(),
			'purchasable'    => $product->exists() && 'publish' === $product->get_status(),
			'stock_quantity' => $this->get_default_stock_quantity( $product ),
			'stock_source'   => 'woocommerce',
			'stock_locations' => [],
		];

		/**
		 * Filters the stock payload exposed to the LightPOS frontend.
		 *
		 * @param array<string,mixed>  $stock_data Stock payload.
		 * @param WC_Product           $product Product being serialized.
		 * @param WC_Product|null      $parent_product Parent product for variations.
		 */
		$stock_data = (array) apply_filters( 'minimal_pos_product_stock_data', $stock_data, $product, $parent_product );

		$stock_data['stock_status'] = in_array( $stock_data['stock_status'] ?? '', [ 'instock', 'outofstock', 'onbackorder' ], true )
			? (string) $stock_data['stock_status']
			: 'outofstock';
		$stock_data['is_in_stock'] = ! empty( $stock_data['is_in_stock'] );
		$stock_data['purchasable'] = ! empty( $stock_data['purchasable'] );
		$stock_data['stock_quantity'] = null !== ( $stock_data['stock_quantity'] ?? null )
			? (float) $stock_data['stock_quantity']
			: null;

		// A concrete zero quantity must not be treated as available just because
		// a stock provider (or WooCommerce backorder setting) reports an in-stock
		// status. This keeps the POS filter and the displayed quantity aligned,
		// including for WC Multi Stock's location totals.
		if ( null !== $stock_data['stock_quantity'] && $stock_data['stock_quantity'] <= 0 ) {
			$stock_data['stock_status'] = 'outofstock';
			$stock_data['is_in_stock']  = false;
		}

		$stock_data['stock_source'] = sanitize_key( (string) ( $stock_data['stock_source'] ?? 'woocommerce' ) );
		$stock_data['stock_locations'] = isset( $stock_data['stock_locations'] ) && is_array( $stock_data['stock_locations'] )
			? array_values( $stock_data['stock_locations'] )
			: [];

		if ( $this->is_memoizing() ) {
			$this->stock_payload_memo[ $memo_key ] = $stock_data;
		}

		return $stock_data;
	}

	/**
	 * Get the default WooCommerce stock quantity when it can be derived safely.
	 *
	 * @param WC_Product $product Product object.
	 * @return float|null
	 */
	private function get_default_stock_quantity( WC_Product $product ): ?float {
		if ( $product->is_type( 'variable' ) ) {
			$total     = 0.0;
			$has_known = false;

			foreach ( $this->get_variation_objects( $product ) as $variation ) {
				if ( ! $variation->managing_stock() ) {
					continue;
				}

				$quantity = $variation->get_stock_quantity();
				if ( null === $quantity ) {
					continue;
				}

				$total     += max( 0.0, (float) $quantity );
				$has_known = true;
			}

			return $has_known ? $total : null;
		}

		if ( ! $product->managing_stock() ) {
			return null;
		}

		$quantity = $product->get_stock_quantity();

		return null === $quantity ? null : max( 0.0, (float) $quantity );
	}

	/**
	 * Determine whether a product has a configured sellable price.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	private function has_configured_price( WC_Product $product ): bool {
		$product_id = (int) $product->get_id();

		if ( $this->is_memoizing() && isset( $this->has_price_memo[ $product_id ] ) ) {
			return $this->has_price_memo[ $product_id ];
		}

		if ( $product->is_type( 'variable' ) ) {
			$result = false;

			foreach ( $this->get_variation_objects( $product ) as $variation ) {
				if ( $this->has_configured_price( $variation ) ) {
					$result = true;
					break;
				}
			}
		} else {
			$price  = $product->get_price( 'edit' );
			$result = '' !== $price && null !== $price && $this->currency_manager->has_product_price( $product );
		}

		if ( $this->is_memoizing() ) {
			$this->has_price_memo[ $product_id ] = $result;
		}

		return $result;
	}

	/**
	 * Load a variable product's variations once per read scope.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array<int,WC_Product_Variation>
	 */
	private function get_variation_objects( WC_Product $product ): array {
		$product_id = (int) $product->get_id();

		if ( $this->is_memoizing() && isset( $this->variations_memo[ $product_id ] ) ) {
			return $this->variations_memo[ $product_id ];
		}

		$variations = [];

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( $variation instanceof WC_Product_Variation ) {
				$variations[ (int) $variation_id ] = $variation;
			}
		}

		if ( $this->is_memoizing() ) {
			$this->variations_memo[ $product_id ] = $variations;
		}

		return $variations;
	}

	/**
	 * Sanitize stock status.
	 *
	 * @param string $stock_status Raw status.
	 * @return string
	 */
	private function sanitize_stock_status( string $stock_status ): string {
		return in_array( $stock_status, [ 'instock', 'outofstock', 'all' ], true ) ? $stock_status : 'instock';
	}

	/**
	 * Sanitize language.
	 *
	 * @param string $language Raw language.
	 * @return string|null
	 */
	private function sanitize_language( string $language ): ?string {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return null;
		}

		$language = sanitize_key( $language );
		$disabled = (array) $this->settings->get( 'disabled_languages' );

		if ( 'all' === $language ) {
			return null;
		}

		if ( in_array( $language, $disabled, true ) ) {
			return null;
		}

		if ( '' === $language ) {
			return $this->get_default_pos_language( pll_languages_list(), $disabled );
		}

		return in_array( $language, pll_languages_list(), true ) ? $language : null;
	}

	/**
	 * Resolve the default POS language from the cashier's admin language.
	 *
	 * @param string[] $slugs Available Polylang language slugs.
	 * @param string[] $disabled Disabled POS languages.
	 * @return string|null
	 */
	private function get_default_pos_language( array $slugs, array $disabled ): ?string {
		$slugs = array_values(
			array_filter(
				array_map( 'sanitize_key', $slugs ),
				static fn( string $slug ): bool => '' !== $slug && ! in_array( $slug, $disabled, true )
			)
		);

		if ( empty( $slugs ) ) {
			return null;
		}

		$user_locale = function_exists( 'get_user_locale' ) ? get_user_locale( get_current_user_id() ) : get_locale();

		foreach ( $slugs as $slug ) {
			$language = function_exists( 'PLL' ) ? PLL()->model->get_language( $slug ) : null;
			$locale   = $language && ! empty( $language->locale ) ? (string) $language->locale : '';

			if ( $locale && 0 === strcasecmp( $locale, (string) $user_locale ) ) {
				return $slug;
			}
		}

		$user_prefix = substr( (string) $user_locale, 0, 2 );

		foreach ( $slugs as $slug ) {
			$language = function_exists( 'PLL' ) ? PLL()->model->get_language( $slug ) : null;
			$locale   = $language && ! empty( $language->locale ) ? (string) $language->locale : '';

			if ( $locale && 0 === strcasecmp( substr( $locale, 0, 2 ), $user_prefix ) ) {
				return $slug;
			}
		}

		if ( function_exists( 'pll_default_language' ) ) {
			$default = sanitize_key( (string) pll_default_language() );
			if ( $default && in_array( $default, $slugs, true ) ) {
				return $default;
			}
		}

		return $slugs[0] ?? null;
	}

	/**
	 * Get supported brand taxonomy.
	 *
	 * @return string|null
	 */
	private function get_brand_taxonomy(): ?string {
		$taxonomy = sanitize_key( (string) $this->settings->get( 'brand_taxonomy' ) );

		if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
			return $taxonomy;
		}

		return taxonomy_exists( 'product_brand' ) ? 'product_brand' : null;
	}

	/**
	 * Load terms for a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy key.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_terms_for_taxonomy( string $taxonomy ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return [];
		}

		$terms  = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			]
		);
		$mapped = [];

		if ( is_wp_error( $terms ) ) {
			return [];
		}

		foreach ( $terms as $term ) {
			$mapped[] = [
				'id'   => (int) $term->term_id,
				'slug' => (string) $term->slug,
				'name' => (string) $term->name,
			];
		}

		return $mapped;
	}

	/**
	 * Get variation attributes with human-friendly labels and values.
	 *
	 * @param WC_Product_Variation $variation Variation object.
	 * @param WC_Product           $parent_product Parent product.
	 * @return array<int,array<string,string>>
	 */
	private function get_formatted_variation_attributes( WC_Product_Variation $variation, WC_Product $parent_product ): array {
		$formatted = [];

		foreach ( $variation->get_attributes() as $attribute_name => $attribute_value ) {
			$clean_name  = str_replace( 'attribute_', '', (string) $attribute_name );
			$label       = wc_attribute_label( $clean_name, $parent_product );
			$display     = $this->get_attribute_display_value( $clean_name, (string) $attribute_value, $parent_product );

			$formatted[] = [
				'key'   => $clean_name,
				'label' => $label,
				'value' => $display,
				'slug'  => (string) $attribute_value,
			];
		}

		return $formatted;
	}

	/**
	 * Resolve a single variation attribute value for display.
	 *
	 * @param string     $attribute_name Attribute key.
	 * @param string     $attribute_value Stored value.
	 * @param WC_Product $parent_product Parent product.
	 * @return string
	 */
	private function get_attribute_display_value( string $attribute_name, string $attribute_value, WC_Product $parent_product ): string {
		if ( taxonomy_exists( $attribute_name ) ) {
			$term = get_term_by( 'slug', $attribute_value, $attribute_name );
			if ( $term instanceof WP_Term && ! empty( $term->name ) ) {
				return (string) $term->name;
			}
		}

		foreach ( $parent_product->get_attributes() as $attribute ) {
			if ( $attribute->get_name() !== $attribute_name ) {
				continue;
			}

			$options = $attribute->get_options();
			foreach ( $options as $option ) {
				if ( sanitize_title( (string) $option ) === $attribute_value ) {
					return (string) $option;
				}
			}
		}

		return trim( str_replace( '-', ' ', (string) $attribute_value ) );
	}

	/**
	 * Build a readable variation summary.
	 *
	 * @param array<int,array<string,string>> $attributes Formatted attributes.
	 * @return string
	 */
	private function build_variation_summary( array $attributes ): string {
		$parts = [];

		foreach ( $attributes as $attribute ) {
			$parts[] = sprintf(
				'%1$s: %2$s',
				(string) $attribute['label'],
				(string) $attribute['value']
			);
		}

		return implode( ', ', $parts );
	}
}
