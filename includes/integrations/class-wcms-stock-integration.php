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
		if ( ! empty( $validation['allow_overstock'] ) ) {
			$validation['is_valid'] = true;
			return $validation;
		}

		$context = $this->resolve_product_context( $product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $validation;
		}

		$selected_location_id = $this->get_selected_location_id( $cart_item_data );
		$resolved             = $this->get_single_product_stock_data( $context['root_product_id'], $context['variation_id'] );
		$requested_quantity   = $quantity + $this->get_existing_cart_quantity( $product_id, $variation_id, $selected_location_id );

		if ( $selected_location_id > 0 ) {
			$selected_quantity = $this->get_location_quantity( $resolved['locations'], $selected_location_id );

			if ( $selected_quantity >= $requested_quantity ) {
				$validation['is_valid'] = true;
				return $validation;
			}

			$validation['is_valid'] = false;
			$validation['requires_confirmation'] = true;
			$validation['available_quantity'] = $selected_quantity;
			$validation['message']  = sprintf(
				/* translators: %s: available quantity */
				__( 'Only %s unit(s) are available at the selected stock location.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				$this->format_quantity( $selected_quantity )
			);

			return $validation;
		}

		if ( $resolved['quantity'] >= $requested_quantity ) {
			$validation['is_valid'] = true;
			return $validation;
		}

		$validation['is_valid'] = false;
		$validation['requires_confirmation'] = true;
		$validation['available_quantity'] = $resolved['quantity'];
		$validation['message']  = sprintf(
			/* translators: %s: available quantity */
			__( 'Only %s unit(s) are available across stock locations.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			$this->format_quantity( $resolved['quantity'] )
		);

		return $validation;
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
		if ( ! empty( $validation['allow_overstock'] ) ) {
			$validation['is_valid'] = true;
			return $validation;
		}

		$product = $cart_item['data'] ?? null;

		if ( ! $product instanceof WC_Product ) {
			return $validation;
		}

		$context  = $this->resolve_product_context( $product );

		if ( ! $context || ! $this->is_locations_mode( $context['root_product_id'] ) ) {
			return $validation;
		}

		$resolved             = $this->get_single_product_stock_data( $context['root_product_id'], $context['variation_id'] );
		$selected_location_id = isset( $cart_item[ WCMS_Cart::META_KEY ] ) ? absint( $cart_item[ WCMS_Cart::META_KEY ] ) : 0;

		if ( $selected_location_id > 0 ) {
			$selected_quantity = $this->get_location_quantity( $resolved['locations'], $selected_location_id );

			if ( $selected_quantity >= $quantity ) {
				$validation['is_valid'] = true;
				return $validation;
			}

			$validation['is_valid'] = false;
			$validation['requires_confirmation'] = true;
			$validation['available_quantity'] = $selected_quantity;
			$validation['message']  = sprintf(
				/* translators: %s: available quantity */
				__( 'Only %s unit(s) are available at the selected stock location.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				$this->format_quantity( $selected_quantity )
			);

			return $validation;
		}

		if ( $resolved['quantity'] >= $quantity ) {
			$validation['is_valid'] = true;
			return $validation;
		}

		$validation['is_valid'] = false;
		$validation['requires_confirmation'] = true;
		$validation['available_quantity'] = $resolved['quantity'];
		$validation['message']  = sprintf(
			/* translators: %s: available quantity */
			__( 'Only %s unit(s) are available across stock locations.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			$this->format_quantity( $resolved['quantity'] )
		);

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
		return WCMS_Stock::PRODUCT_MODE_LOCATIONS === WCMS_Stock::instance()->get_product_mode( $product_id );
	}

	/**
	 * Load stock rows for one product or variation.
	 *
	 * @param int $product_id Canonical product ID.
	 * @param int $variation_id Canonical variation ID.
	 * @return array{quantity:float,locations:array<int,array<string,mixed>>}
	 */
	private function get_single_product_stock_data( int $product_id, int $variation_id ): array {
		$rows      = WCMS_Stock::instance()->get_product_stock( $product_id, $variation_id );
		$locations = [];
		$total     = 0.0;

		foreach ( $rows as $row ) {
			$quantity = isset( $row->quantity ) ? max( 0.0, (float) $row->quantity ) : 0.0;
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

		return [
			'quantity'  => $total,
			'locations' => $locations,
		];
	}

	/**
	 * Aggregate child variation stock for a variable parent.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array{quantity:float,locations:array<int,array<string,mixed>>}
	 */
	private function get_variable_parent_stock_data( WC_Product $product ): array {
		$total              = 0.0;
		$locations_by_id    = [];
		$root_product_id    = WCMS_Stock::canonical_id( (int) $product->get_id() );

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}

			$variation_stock = $this->get_single_product_stock_data( $root_product_id, WCMS_Stock::canonical_id( (int) $variation->get_id() ) );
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

		return [
			'quantity'  => $total,
			'locations' => array_values( $locations_by_id ),
		];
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
