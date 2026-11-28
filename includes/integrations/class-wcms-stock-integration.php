<?php
/**
 * WC Multi-Stock integration for LightPOS.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adapts WC Multi-Stock location data for the LightPOS stock UI.
 */
class Minimal_POS_WCMS_Stock_Integration {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered flag.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Depth of active read-only scopes (product list / detail).
	 *
	 * Request-local memoization is only used inside a read scope so that a
	 * cart mutation or checkout in the same request can never see stale
	 * availability.
	 *
	 * @var int
	 */
	private int $read_scope_depth = 0;

	/**
	 * Memoized "is WCMS locations mode" by canonical root product ID.
	 *
	 * @var array<int,bool>
	 */
	private array $mode_cache = [];

	/**
	 * Memoized live availability by "product_id:variation_id".
	 *
	 * @var array<string,array{quantity:float,locations:array<int,array<string,mixed>>}>
	 */
	private array $availability_cache = [];

	/**
	 * Memoized variable-parent aggregates by raw parent product ID.
	 *
	 * @var array<int,array{quantity:float,locations:array<int,array<string,mixed>>}>
	 */
	private array $parent_cache = [];

	/**
	 * Get instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register integration hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( $this->registered ) {
			return;
		}

		add_action( 'minimal_pos_read_scope_begin', [ $this, 'begin_read_scope' ] );
		add_action( 'minimal_pos_read_scope_end', [ $this, 'end_read_scope' ] );
		add_action( 'minimal_pos_prefetch_stock', [ $this, 'prefetch_stock' ], 10, 2 );
		add_filter( 'minimal_pos_filter_options', [ $this, 'filter_options' ] );
		add_filter( 'minimal_pos_product_query_args', [ $this, 'filter_product_query_args' ], 10, 2 );
		add_filter( 'minimal_pos_product_stock_data', [ $this, 'filter_product_stock_data' ], 10, 3 );
		add_filter( 'minimal_pos_add_cart_item_data', [ $this, 'filter_cart_item_data' ], 10, 6 );
		add_filter( 'minimal_pos_cart_item_response', [ $this, 'filter_cart_item_response' ], 10, 3 );
		add_filter( 'minimal_pos_validate_product_stock', [ $this, 'validate_product_stock' ], 10, 7 );
		add_filter( 'minimal_pos_validate_cart_item_quantity', [ $this, 'validate_cart_item_quantity' ], 10, 4 );
		add_filter( 'woocommerce_product_get_manage_stock', [ $this, 'filter_native_manage_stock_for_pos' ], 10, 2 );
		add_filter( 'woocommerce_product_variation_get_manage_stock', [ $this, 'filter_native_manage_stock_for_pos' ], 10, 2 );
		add_filter( 'woocommerce_product_get_stock_status', [ $this, 'filter_native_stock_status_for_pos' ], 10, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_status', [ $this, 'filter_native_stock_status_for_pos' ], 10, 2 );
		add_filter( 'woocommerce_product_is_in_stock', [ $this, 'filter_native_is_in_stock_for_pos' ], 10, 2 );

		$this->registered = true;
	}


	/**
	 * Start a read-only scope in which availability may be memoized.
	 *
	 * @return void
	 */
	public function begin_read_scope(): void {
		++$this->read_scope_depth;
	}

	/**
	 * End a read-only scope and drop every memoized value with the outermost one.
	 *
	 * @return void
	 */
	public function end_read_scope(): void {
		$this->read_scope_depth = max( 0, $this->read_scope_depth - 1 );

		if ( 0 === $this->read_scope_depth ) {
			$this->mode_cache         = [];
			$this->availability_cache = [];
			$this->parent_cache       = [];
		}
	}

	/**
	 * Whether memoization is currently safe.
	 *
	 * @return bool
	 */
	private function is_memoizing(): bool {
		return $this->read_scope_depth > 0;
	}

	/**
	 * Warm the availability memo for a set of products with one bulk read.
	 *
	 * Live, reservation-aware availability is requested from a bulk provider
	 * (see the `minimal_pos_wcms_bulk_availability` filter). When no provider
	 * answers, nothing is prefetched and the per-pair path (still memoized)
	 * is used, so results are identical either way.
	 *
	 * @param WC_Product[]|WC_Product $products Products (simple, variable or variation).
	 *                                          WordPress's do_action() unwraps a one-element array of
	 *                                          objects into the bare object, so a single product is accepted.
	 * @param WC_Product|null         $parent_product Parent when $products are variations.
	 * @return void
	 */
	public function prefetch_stock( $products, ?WC_Product $parent_product = null ): void {
		$products = is_array( $products ) ? $products : [ $products ];

		if ( ! $this->is_memoizing() || ! has_filter( 'minimal_pos_wcms_bulk_availability' ) ) {
			return;
		}

		$pairs = [];

		foreach ( $products as $product ) {
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$context = $this->resolve_product_context( $product, $parent_product );

			if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
				continue;
			}

			if ( $product->is_type( 'variable' ) && ! $product->is_type( 'variation' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$pairs[] = [ $context['root_product_id'], WCMS_Stock::canonical_id( (int) $child_id ) ];
				}
				continue;
			}

			$pairs[] = [ $context['root_product_id'], $context['variation_id'] ];
		}

		$this->bulk_load_availability( $pairs );
	}

	/**
	 * Fill the availability memo for missing canonical product/variation pairs.
	 *
	 * Provider contract (keys are "product_id:variation_id"):
	 * [ 'quantity' => float, 'locations' => [ [ 'id', 'name', 'slug', 'quantity' ], ... ] ]
	 * where each quantity is max( 0, physical - active held/reserved ).
	 *
	 * @param array<int,array{0:int,1:int}> $pairs Canonical pairs.
	 * @return void
	 */
	private function bulk_load_availability( array $pairs ): void {
		$missing = [];

		foreach ( $pairs as $pair ) {
			$key = $pair[0] . ':' . $pair[1];

			if ( ! isset( $this->availability_cache[ $key ] ) ) {
				$missing[ $key ] = [ (int) $pair[0], (int) $pair[1] ];
			}
		}

		if ( empty( $missing ) ) {
			return;
		}

		/**
		 * Bulk, live WCMS availability for canonical product/variation pairs.
		 *
		 * Must apply the same rules as WCMS_Inventory::available() for every
		 * location. Return null to decline; LightPOS then reads each pair itself.
		 *
		 * @param array|null                    $result Null, or availability keyed by "product_id:variation_id".
		 * @param array<int,array{0:int,1:int}> $pairs  Requested [ product_id, variation_id ] pairs.
		 */
		$result = apply_filters( 'minimal_pos_wcms_bulk_availability', null, array_values( $missing ) );

		if ( ! is_array( $result ) ) {
			return;
		}

		foreach ( $missing as $key => $pair ) {
			if ( ! isset( $result[ $key ] ) || ! is_array( $result[ $key ] ) ) {
				// A pair the provider did not answer is read individually later.
				continue;
			}

			$this->availability_cache[ $key ] = $this->normalize_availability( $result[ $key ] );
		}
	}

	/**
	 * Normalize provider rows to the exact shape of the per-pair path.
	 *
	 * @param array<string,mixed> $data Provider data.
	 * @return array{quantity:float,locations:array<int,array<string,mixed>>}
	 */
	private function normalize_availability( array $data ): array {
		$locations = [];
		$total     = 0.0;

		foreach ( (array) ( $data['locations'] ?? [] ) as $location ) {
			$quantity = (float) ( $location['quantity'] ?? 0 );

			if ( $quantity <= 0 ) {
				continue;
			}

			$total      += $quantity;
			$locations[] = [
				'id'       => (int) ( $location['id'] ?? 0 ),
				'name'     => (string) ( $location['name'] ?? '' ),
				'slug'     => (string) ( $location['slug'] ?? '' ),
				'quantity' => $quantity,
			];
		}

		return [
			'quantity'  => $total,
			'locations' => $locations,
		];
	}

	/**
	 * Add stock location filter options for POS.
	 *
	 * @param array<string,mixed> $options Existing options.
	 * @return array<string,mixed>
	 */
	public function filter_options( array $options ): array {
		$options['locations'] = [];

		if ( ! taxonomy_exists( WCMS_Product_Index::TAXONOMY ) ) {
			return $options;
		}

		$terms = get_terms(
			[
				'taxonomy'   => WCMS_Product_Index::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			]
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return $options;
		}

		foreach ( $terms as $term ) {
			$options['locations'][] = [
				'id'   => (int) $term->term_id,
				'slug' => (string) $term->slug,
				'name' => (string) $term->name,
			];
		}

		return $options;
	}

	/**
	 * Apply stock location filter to the POS product query.
	 *
	 * @param array<string,mixed> $query_args Query args.
	 * @param array<string,mixed> $args Request args.
	 * @return array<string,mixed>
	 */
	public function filter_product_query_args( array $query_args, array $args ): array {
		$location_id = absint( $args['location'] ?? 0 );

		if ( $location_id <= 0 || ! taxonomy_exists( WCMS_Product_Index::TAXONOMY ) ) {
			return $query_args;
		}

		if ( empty( $query_args['tax_query'] ) || ! is_array( $query_args['tax_query'] ) ) {
			$query_args['tax_query'] = [];
		}

		$query_args['tax_query'][] = [
			'taxonomy' => WCMS_Product_Index::TAXONOMY,
			'field'    => 'term_id',
			'terms'    => $location_id,
		];

		return $query_args;
	}

	/**
	 * Replace stock payload with WCMS location-aware data when enabled for a product.
	 *
	 * @param array<string,mixed> $stock_data Existing stock data.
	 * @param WC_Product          $product Product object.
	 * @param WC_Product|null     $parent_product Parent product for variations.
	 * @return array<string,mixed>
	 */
	public function filter_product_stock_data( array $stock_data, WC_Product $product, ?WC_Product $parent_product = null ): array {
		$context = $this->resolve_product_context( $product, $parent_product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $stock_data;
		}

		$resolved = $product->is_type( 'variable' ) && ! $product->is_type( 'variation' )
			? $this->get_variable_parent_stock_data( $product )
			: $this->get_single_product_stock_data( $context['root_product_id'], $context['variation_id'] );

		$stock_data['stock_status']    = $resolved['quantity'] > 0 ? 'instock' : 'outofstock';
		$stock_data['is_in_stock']     = $resolved['quantity'] > 0;
		$stock_data['purchasable']     = true;
		$stock_data['stock_quantity']  = $resolved['quantity'];
		$stock_data['stock_source']    = 'wcms_locations';
		$stock_data['stock_locations'] = $resolved['locations'];

		return $stock_data;
	}

	/**
	 * Validate add-to-cart quantity against total available WCMS stock.
	 *
	 * @param array<string,mixed> $validation Validation payload.
	 * @param WC_Product          $product Product object.
	 * @param int                 $quantity Requested quantity.
	 * @param int                 $product_id Product ID.
	 * @param int                 $variation_id Variation ID.
	 * @param array<string,mixed> $variation Variation data.
	 * @param array<string,mixed> $cart_item_data Extra cart item data.
	 * @return array<string,mixed>
	 */
	public function validate_product_stock( array $validation, WC_Product $product, int $quantity, int $product_id, int $variation_id, array $variation, array $cart_item_data = [] ): array {
		$context = $this->resolve_product_context($product);
		if (!$context || !$this->is_locations_mode($context['root_product_id'])) {
			return $validation;
		}
		$items = WC()->cart ? WC()->cart->get_cart() : [];
		$items['minimal_pos_new_item'] = [
			'product_id' => $context['root_product_id'], 'variation_id' => $context['variation_id'],
			'quantity' => $quantity, WCMS_Cart::META_KEY => $this->get_selected_location_id($cart_item_data),
		];
		return $this->validate_location_cart($validation, $items);
	}

	/**
	 * Validate direct cart quantity updates against WCMS stock.
	 *
	 * @param array<string,mixed> $validation Validation payload.
	 * @param string              $cart_item_key Cart item key.
	 * @param int                 $quantity Requested quantity.
	 * @param array<string,mixed> $cart_item Cart item array.
	 * @return array<string,mixed>
	 */
	public function validate_cart_item_quantity( array $validation, string $cart_item_key, int $quantity, array $cart_item ): array {
		$product = $cart_item['data'] ?? null;
		$context = $product instanceof WC_Product ? $this->resolve_product_context($product) : null;
		if (!$context || !$this->is_locations_mode($context['root_product_id'])) {
			return $validation;
		}
		$items = WC()->cart ? WC()->cart->get_cart() : [];
		$items[$cart_item_key] = $cart_item;
		$items[$cart_item_key]['quantity'] = $quantity;
		return $this->validate_location_cart($validation, $items);
	}

	private function validate_location_cart(array $validation, array $items): array {
		// A cashier override must not bypass physical location inventory.
		$validation['allow_overstock'] = false;
		$validation['requires_confirmation'] = false;
		try {
			WCMS_Cart::instance()->validate_quantities($items, true, 0);
			$validation['is_valid'] = true;
		} catch (\Exception $e) {
			$validation['is_valid'] = false;
			$validation['message'] = $e->getMessage();
		}
		return $validation;
	}

	/**
	 * Persist chosen location on the cart item.
	 *
	 * @param array<string,mixed> $cart_item_data Existing cart item data.
	 * @param WC_Product          $product Product.
	 * @param int                 $quantity Quantity.
	 * @param int                 $product_id Product ID.
	 * @param int                 $variation_id Variation ID.
	 * @param array<string,mixed> $variation Variation data.
	 * @return array<string,mixed>
	 */
	public function filter_cart_item_data( array $cart_item_data, WC_Product $product, int $quantity, int $product_id, int $variation_id, array $variation ): array {
		$location_id = $this->get_selected_location_id( $cart_item_data );

		if ( $location_id <= 0 ) {
			return $cart_item_data;
		}

		$cart_item_data[ WCMS_Cart::META_KEY ]        = $location_id;
		$cart_item_data[ WCMS_Cart::SOURCE_META_KEY ] = 'minimal_pos';

		unset( $cart_item_data['wcms_location_id'] );

		return $cart_item_data;
	}

	/**
	 * Expose selected location on cart item responses.
	 *
	 * @param array<string,mixed> $item_data Response item.
	 * @param array<string,mixed> $cart_item Raw cart item.
	 * @param WC_Product          $product Product object.
	 * @return array<string,mixed>
	 */
	public function filter_cart_item_response( array $item_data, array $cart_item, WC_Product $product ): array {
		$location_id = isset( $cart_item[ WCMS_Cart::META_KEY ] ) ? absint( $cart_item[ WCMS_Cart::META_KEY ] ) : 0;

		if ( $location_id <= 0 ) {
			return $item_data;
		}

		$location = WCMS_Location::instance()->get( $location_id );

		$item_data['location_id']   = $location_id;
		$item_data['location_name'] = $location && ! empty( $location->name ) ? (string) $location->name : '';

		return $item_data;
	}

	/**
	 * Disable native Woo stock quantity management in POS context for WCMS-managed items.
	 *
	 * @param mixed      $manage_stock Current manage-stock value.
	 * @param WC_Product $product Product object.
	 * @return bool|mixed
	 */
	public function filter_native_manage_stock_for_pos( $manage_stock, WC_Product $product ) {
		if ( ! $this->is_minimal_pos_request_context() ) {
			return $manage_stock;
		}

		$context = $this->resolve_product_context( $product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $manage_stock;
		}

		// Variations normally inherit parent stock management when their own
		// manage_stock value resolves to boolean false. Returning an empty string
		// prevents that inheritance so Woo native stock checks stay disabled.
		if ( $product->is_type( 'variation' ) ) {
			return '';
		}

		return false;
	}

	/**
	 * Replace native Woo stock status in POS context for WCMS-managed items.
	 *
	 * @param mixed      $stock_status Current stock status.
	 * @param WC_Product $product Product object.
	 * @return string|mixed
	 */
	public function filter_native_stock_status_for_pos( $stock_status, WC_Product $product ) {
		if ( ! $this->is_minimal_pos_request_context() ) {
			return $stock_status;
		}

		$context = $this->resolve_product_context( $product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $stock_status;
		}

		if ( $product->is_type( 'variable' ) && ! $product->is_type( 'variation' ) ) {
			$resolved = $this->get_variable_parent_stock_data( $product );
			return $resolved['quantity'] > 0 ? 'instock' : 'outofstock';
		}

		$resolved = $this->get_single_product_stock_data( $context['root_product_id'], $context['variation_id'] );

		return $resolved['quantity'] > 0 ? 'instock' : 'outofstock';
	}

	/**
	 * Replace native Woo "is in stock" evaluation in POS context for WCMS-managed items.
	 *
	 * @param bool       $is_in_stock Current stock flag.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function filter_native_is_in_stock_for_pos( bool $is_in_stock, WC_Product $product ): bool {
		if ( ! $this->is_minimal_pos_request_context() ) {
			return $is_in_stock;
		}

		$context = $this->resolve_product_context( $product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $is_in_stock;
		}

		if ( $product->is_type( 'variable' ) && ! $product->is_type( 'variation' ) ) {
			$resolved = $this->get_variable_parent_stock_data( $product );
			return $resolved['quantity'] > 0;
		}

		$resolved = $this->get_single_product_stock_data( $context['root_product_id'], $context['variation_id'] );

		return $resolved['quantity'] > 0;
	}

	/**
	 * Resolve canonical product context for stock lookups.
	 *
	 * @param WC_Product      $product Product object.
	 * @param WC_Product|null $parent_product Parent product if already known.
	 * @return array{root_product_id:int,variation_id:int}|null
	 */
	private function resolve_product_context( WC_Product $product, ?WC_Product $parent_product = null ): ?array {
		if ( $product->is_type( 'variation' ) && $product instanceof WC_Product_Variation ) {
			$raw_parent_id     = $parent_product instanceof WC_Product ? (int) $parent_product->get_id() : (int) $product->get_parent_id();
			$raw_variation_id  = (int) $product->get_id();
			$canonical_parent  = WCMS_Stock::canonical_id( $raw_parent_id );
			$canonical_variant = WCMS_Stock::canonical_id( $raw_variation_id );

			if ( $canonical_parent !== $raw_parent_id && $canonical_variant === $raw_variation_id ) {
				$canonical_variant = $this->resolve_canonical_variation_id(
					$raw_variation_id,
					$raw_parent_id,
					$canonical_parent
				);
			}

			return [
				'root_product_id' => $canonical_parent,
				'variation_id'    => $canonical_variant,
			];
		}

		return [
			'root_product_id' => WCMS_Stock::canonical_id( (int) $product->get_id() ),
			'variation_id'    => 0,
		];
	}

	/**
	 * Check whether a product uses WCMS location stock.
	 *
	 * @param int $product_id Canonical product ID.
	 * @return bool
	 */
	private function is_locations_mode( int $product_id ): bool {
		if ( $this->is_memoizing() && isset( $this->mode_cache[ $product_id ] ) ) {
			return $this->mode_cache[ $product_id ];
		}

		$is_locations = WCMS_Stock::PRODUCT_MODE_LOCATIONS === WCMS_Stock::instance()->get_product_mode( $product_id );

		if ( $this->is_memoizing() ) {
			$this->mode_cache[ $product_id ] = $is_locations;
		}

		return $is_locations;
	}

	/**
	 * Load stock rows for one product or variation.
	 *
	 * @param int $product_id Canonical product ID.
	 * @param int $variation_id Canonical variation ID.
	 * @return array{quantity:float,locations:array<int,array<string,mixed>>}
	 */
	private function get_single_product_stock_data( int $product_id, int $variation_id ): array {
		$memo_key = $product_id . ':' . $variation_id;

		if ( $this->is_memoizing() && isset( $this->availability_cache[ $memo_key ] ) ) {
			return $this->availability_cache[ $memo_key ];
		}

		$rows      = WCMS_Stock::instance()->get_product_stock( $product_id, $variation_id );
		$locations = [];
		$total     = 0.0;

		foreach ( $rows as $row ) {
			$quantity = WCMS_Inventory::available((int) $row->location_id, $product_id, $variation_id);
			if ( $quantity <= 0 ) {
				continue;
			}

			$total       += $quantity;
			$locations[] = [
				'id'       => isset( $row->location_id ) ? (int) $row->location_id : 0,
				'name'     => isset( $row->location_name ) ? (string) $row->location_name : '',
				'slug'     => isset( $row->location_slug ) ? (string) $row->location_slug : '',
				'quantity' => $quantity,
			];
		}

		$resolved = [
			'quantity'  => $total,
			'locations' => $locations,
		];

		if ( $this->is_memoizing() ) {
			$this->availability_cache[ $memo_key ] = $resolved;
		}

		return $resolved;
	}

	/**
	 * Aggregate child variation stock for a variable parent.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array{quantity:float,locations:array<int,array<string,mixed>>}
	 */
	private function get_variable_parent_stock_data( WC_Product $product ): array {
		$parent_id = (int) $product->get_id();

		if ( $this->is_memoizing() && isset( $this->parent_cache[ $parent_id ] ) ) {
			return $this->parent_cache[ $parent_id ];
		}

		$total           = 0.0;
		$locations_by_id = [];
		$root_product_id = WCMS_Stock::canonical_id( $parent_id );
		$children        = array_map( 'intval', $product->get_children() );

		if ( $this->is_memoizing() && count( $children ) > 1 ) {
			$pairs = [];

			foreach ( $children as $variation_id ) {
				$pairs[] = [ $root_product_id, WCMS_Stock::canonical_id( $variation_id ) ];
			}

			$this->bulk_load_availability( $pairs );
		}

		// get_children() returns only existing product_variation posts, so the
		// per-variation wc_get_product() instantiation is unnecessary here.
		foreach ( $children as $variation_id ) {
			$variation_stock = $this->get_single_product_stock_data( $root_product_id, WCMS_Stock::canonical_id( $variation_id ) );
			$total          += $variation_stock['quantity'];

			foreach ( $variation_stock['locations'] as $location ) {
				$location_id = (int) $location['id'];

				if ( ! isset( $locations_by_id[ $location_id ] ) ) {
					$locations_by_id[ $location_id ] = $location;
					continue;
				}

				$locations_by_id[ $location_id ]['quantity'] += (float) $location['quantity'];
			}
		}

		$resolved = [
			'quantity'  => $total,
			'locations' => array_values( $locations_by_id ),
		];

		if ( $this->is_memoizing() ) {
			$this->parent_cache[ $parent_id ] = $resolved;
		}

		return $resolved;
	}

	/**
	 * Count an item's current quantity in the cart before adding more.
	 *
	 * @param int $product_id Product ID.
	 * @param int $variation_id Variation ID.
	 * @param int $location_id Selected location ID.
	 * @return int
	 */
	private function get_existing_cart_quantity( int $product_id, int $variation_id, int $location_id = 0 ): int {
		if ( ! WC()->cart ) {
			return 0;
		}

		$total = 0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$cart_product_id   = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
			$cart_variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;

			$cart_location_id = isset( $cart_item[ WCMS_Cart::META_KEY ] ) ? absint( $cart_item[ WCMS_Cart::META_KEY ] ) : 0;

			if ( $cart_product_id !== $product_id || $cart_variation_id !== $variation_id ) {
				continue;
			}

			if ( $location_id > 0 && $cart_location_id !== $location_id ) {
				continue;
			}

			if ( $location_id <= 0 || $cart_location_id === $location_id ) {
				$total += isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
			}
		}

		return $total;
	}

	/**
	 * Resolve selected location from raw cart item data.
	 *
	 * @param array<string,mixed> $cart_item_data Cart item data.
	 * @return int
	 */
	private function get_selected_location_id( array $cart_item_data ): int {
		if ( isset( $cart_item_data[ WCMS_Cart::META_KEY ] ) ) {
			return absint( $cart_item_data[ WCMS_Cart::META_KEY ] );
		}

		return isset( $cart_item_data['wcms_location_id'] ) ? absint( $cart_item_data['wcms_location_id'] ) : 0;
	}

	/**
	 * Get quantity for one specific location from a stock list.
	 *
	 * @param array<int,array<string,mixed>> $locations Location rows.
	 * @param int                            $location_id Location ID.
	 * @return float
	 */
	private function get_location_quantity( array $locations, int $location_id ): float {
		foreach ( $locations as $location ) {
			if ( (int) ( $location['id'] ?? 0 ) === $location_id ) {
				return max( 0.0, (float) ( $location['quantity'] ?? 0 ) );
			}
		}

		return 0.0;
	}

	/**
	 * Detect LightPOS request context for WooCommerce runtime filters.
	 *
	 * @return bool
	 */
	private function is_minimal_pos_request_context(): bool {
		// REST requests may arrive via pretty permalinks or index.php?rest_route=...
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request-context detection for REST bootstrap.
		$rest_route = filter_input( INPUT_GET, 'rest_route', FILTER_UNSAFE_RAW );
		if ( is_string( $rest_route ) && '' !== $rest_route ) {
			$rest_route = sanitize_text_field( rawurldecode( wp_unslash( $rest_route ) ) );

			if ( false !== strpos( $rest_route, '/minimal-pos/v1/' ) ) {
				return true;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request-context detection for REST bootstrap.
		$request_uri = filter_input( INPUT_SERVER, 'REQUEST_URI', FILTER_UNSAFE_RAW );
		if ( is_string( $request_uri ) && '' !== $request_uri ) {
			$request_uri = sanitize_text_field( rawurldecode( wp_unslash( $request_uri ) ) );

			if ( false !== strpos( $request_uri, rest_url( 'minimal-pos/v1/' ) ) ) {
				return true;
			}

			if ( false !== strpos( $request_uri, '/minimal-pos/v1/' ) ) {
				return true;
			}
		}

		return did_action( 'minimal_pos_before_render' ) > 0;
	}

	/**
	 * Format a stock quantity for human-readable error messages.
	 *
	 * @param float $quantity Quantity.
	 * @return string
	 */
	private function format_quantity( float $quantity ): string {
		return (string) ( abs( $quantity - floor( $quantity ) ) < 0.00001 ? (int) $quantity : $quantity );
	}

	/**
	 * Resolve a translated variation to the canonical sibling-position match.
	 *
	 * Mirrors WCMS POS API fallback so cart-time lookups hit the same stock row.
	 *
	 * @param int $variation_id Raw variation ID.
	 * @param int $translation_parent_id Raw parent product ID.
	 * @param int $canonical_parent_id Canonical parent product ID.
	 * @return int
	 */
	private function resolve_canonical_variation_id( int $variation_id, int $translation_parent_id, int $canonical_parent_id ): int {
		static $cache = [];

		foreach ( [ $translation_parent_id, $canonical_parent_id ] as $parent_id ) {
			if ( isset( $cache[ $parent_id ] ) ) {
				continue;
			}

			$cache[ $parent_id ] = get_posts(
				[
					'post_type'      => 'product_variation',
					'post_parent'    => $parent_id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'menu_order',
					'order'          => 'ASC',
				]
			);
		}

		$position = array_search( $variation_id, $cache[ $translation_parent_id ], true );

		if ( false === $position ) {
			return $variation_id;
		}

		return isset( $cache[ $canonical_parent_id ][ $position ] )
			? (int) $cache[ $canonical_parent_id ][ $position ]
			: $variation_id;
	}
}
