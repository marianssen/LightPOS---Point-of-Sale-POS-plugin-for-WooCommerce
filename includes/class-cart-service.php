<?php
/**
 * POS cart management.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles WooCommerce cart state for the POS.
 */
class Minimal_POS_Cart_Service {

	/**
	 * Session key for fees.
	 *
	 * @var string
	 */
	private const FEES_KEY = 'minimal_pos_fees';

	/**
	 * Session key for shipping.
	 *
	 * @var string
	 */
	private const SHIPPING_KEY = 'minimal_pos_shipping_lines';

	/**
	 * Session key for selected customer.
	 *
	 * @var string
	 */
	private const CUSTOMER_KEY = 'minimal_pos_customer_id';

	/**
	 * Runtime product meta key for POS-resolved cart prices.
	 *
	 * @var string
	 */
	private const LOCKED_PRICE_KEY = '_minimal_pos_locked_currency_price';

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
	 * Whether the current POS add-to-cart request explicitly allows overstock.
	 *
	 * @var bool
	 */
	private bool $allow_overstock_add = false;

	/**
	 * Whether the current POS add-to-cart request is in progress.
	 *
	 * @var bool
	 */
	private bool $pos_add_to_cart_in_progress = false;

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
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'apply_pos_currency_prices' ], PHP_INT_MAX );
		add_action( 'woocommerce_cart_calculate_fees', [ $this, 'apply_session_adjustments' ], 20 );
		add_filter( 'woocommerce_product_get_price', [ $this, 'filter_locked_pos_cart_price' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_variation_get_price', [ $this, 'filter_locked_pos_cart_price' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'allow_confirmed_overstock_add_to_cart' ], PHP_INT_MAX, 6 );
		add_filter( 'woocommerce_product_is_in_stock', [ $this, 'force_confirmed_overstock_in_stock' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_get_stock_status', [ $this, 'force_confirmed_overstock_stock_status' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_status', [ $this, 'force_confirmed_overstock_stock_status' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', [ $this, 'force_confirmed_overstock_backorders' ], PHP_INT_MAX, 3 );
		add_filter( 'woocommerce_is_purchasable', [ $this, 'force_confirmed_overstock_purchasable' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', [ $this, 'force_confirmed_overstock_purchasable' ], PHP_INT_MAX, 2 );
	}

	/**
	 * Apply product-level POS currency prices before WooCommerce totals run.
	 *
	 * @param WC_Cart $cart Cart object.
	 * @return void
	 */
	public function apply_pos_currency_prices( WC_Cart $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['_minimal_pos_item'] ) || empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				continue;
			}

			$product = $cart_item['data'];
			$product->delete_meta_data( self::LOCKED_PRICE_KEY );

			$price = $this->currency_manager->get_product_price( $product );

			$product->set_price( $price );
			$product->update_meta_data( self::LOCKED_PRICE_KEY, $price );
		}
	}

	/**
	 * Return the POS-resolved cart price after currency switcher filters run.
	 *
	 * @param mixed      $price Current price.
	 * @param WC_Product $product Product object.
	 * @return mixed
	 */
	public function filter_locked_pos_cart_price( $price, WC_Product $product ) {
		$locked_price = $product->get_meta( self::LOCKED_PRICE_KEY, true );

		if ( '' === $locked_price || null === $locked_price || false === $locked_price ) {
			return $price;
		}

		$locked_price = (float) wc_format_decimal( $locked_price );

		return $locked_price;
	}

	/**
	 * Allow WooCommerce add-to-cart validation to proceed after POS overstock confirmation.
	 *
	 * @param bool $passed Whether validation has passed.
	 * @return bool
	 */
	public function allow_confirmed_overstock_add_to_cart( bool $passed ): bool {
		if ( ! $this->allow_overstock_add ) {
			return $passed;
		}

		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}

		return true;
	}

	/**
	 * Treat the product as in stock while a confirmed POS overstock add is in progress.
	 *
	 * @param bool $is_in_stock Current in-stock state.
	 * @return bool
	 */
	public function force_confirmed_overstock_in_stock( bool $is_in_stock ): bool {
		return $this->allow_overstock_add ? true : $is_in_stock;
	}

	/**
	 * Treat the product stock status as in stock while a confirmed POS overstock add is in progress.
	 *
	 * @param string $stock_status Current stock status.
	 * @return string
	 */
	public function force_confirmed_overstock_stock_status( string $stock_status ): string {
		return $this->allow_overstock_add ? 'instock' : $stock_status;
	}

	/**
	 * Allow backorders while a confirmed POS overstock add is in progress.
	 *
	 * @param bool $backorders_allowed Current backorder flag.
	 * @return bool
	 */
	public function force_confirmed_overstock_backorders( bool $backorders_allowed ): bool {
		return $this->allow_overstock_add ? true : $backorders_allowed;
	}

	/**
	 * Keep products purchasable while a confirmed POS overstock add is in progress.
	 *
	 * @param bool       $purchasable Current purchasable flag.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function force_confirmed_overstock_purchasable( bool $purchasable, WC_Product $product ): bool {
		if ( ! $this->allow_overstock_add && ! $this->pos_add_to_cart_in_progress ) {
			return $purchasable;
		}

		return $product->exists() && 'publish' === $product->get_status();
	}

	/**
	 * Ensure WooCommerce cart/session objects exist.
	 *
	 * @return void
	 */
	public function ensure_context(): void {
		if ( null === WC()->session ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
			$session_class = apply_filters( 'woocommerce_session_handler', 'WC_Session_Handler' );
			WC()->session  = new $session_class();
			WC()->session->init();
		}

		if ( null === WC()->customer ) {
			WC()->customer = new WC_Customer( get_current_user_id(), true );
		}

		if ( null === WC()->cart ) {
			wc_load_cart();
		}
	}

	/**
	 * Add adjustments during cart total calculation.
	 *
	 * @param WC_Cart $cart Cart object.
	 * @return void
	 */
	public function apply_session_adjustments( WC_Cart $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		foreach ( $this->get_fee_lines() as $line ) {
			$amount = $this->get_fee_line_total( $line, $cart );
			if ( 'discount' === $line['type'] ) {
				$amount *= -1;
			}

			$cart->add_fee(
				(string) $line['name'],
				$amount,
				$this->is_fee_line_taxable( $line ),
				(string) $line['tax_class']
			);
		}

		foreach ( $this->get_shipping_lines() as $line ) {
			$cart->add_fee(
				(string) $line['method_title'],
				(float) $line['amount'],
				! empty( $line['taxable'] ),
				(string) $line['tax_class']
			);
		}
	}

	/**
	 * Get serialized cart.
	 *
	 * @return array<string,mixed>
	 */
	public function get_cart_data(): array {
		$this->ensure_context();
		WC()->cart->calculate_totals();

		$items = [];
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'] ?? null;

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$image_id                    = $product->get_image_id();
			$quantity                    = max( 1, (int) $cart_item['quantity'] );
			$line_subtotal_including_tax = (float) $cart_item['line_subtotal'] + (float) $cart_item['line_subtotal_tax'];
			$line_total_including_tax    = (float) $cart_item['line_total'] + (float) $cart_item['line_tax'];
			$unit                        = $line_subtotal_including_tax / $quantity;
			$variation_attributes        = [];
			$variation_summary           = '';

			if ( $product instanceof WC_Product_Variation ) {
				$variation_attributes = $this->get_formatted_variation_attributes( $product );
				$variation_summary    = $this->build_variation_summary( $variation_attributes );
			}

			$item_data = [
				'key'             => $cart_item_key,
				'product_id'      => (int) $product->get_id(),
				'variation_id'    => ! empty( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0,
				'title'           => wp_strip_all_tags( $product->get_name() ),
				'quantity'        => $quantity,
				'unit_price'      => $unit,
				'unit_price_html' => wc_price( $unit, [ 'currency' => $this->currency_manager->get_current_currency() ] ),
				'line_total'      => $line_total_including_tax,
				'line_total_html' => wc_price( $line_total_including_tax, [ 'currency' => $this->currency_manager->get_current_currency() ] ),
				'line_total_ex_tax' => (float) $cart_item['line_total'],
				'line_tax'        => (float) $cart_item['line_tax'],
				'image'           => $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : wc_placeholder_img_src(),
				'variation'       => $variation_attributes,
				'variation_summary' => $variation_summary,
			];

			$items[] = (array) apply_filters( 'minimal_pos_cart_item_response', $item_data, $cart_item, $product );
		}

		$totals            = WC()->cart->get_totals();
		$currency          = $this->currency_manager->get_current_currency();
		$subtotal_ex_tax   = (float) ( $totals['subtotal'] ?? 0 );
		$subtotal_tax      = (float) ( $totals['subtotal_tax'] ?? 0 );
		$total_tax         = (float) ( $totals['total_tax'] ?? 0 );
		$subtotal_incl_tax = $subtotal_ex_tax + $subtotal_tax;
		$fees              = array_map(
			fn( array $line ): array => $this->normalize_fee_line_for_response( $line, WC()->cart ),
			$this->get_fee_lines()
		);
		$shipping_lines = array_map(
			function ( array $line ): array {
				$line['amount_html'] = wc_price( (float) ( $line['amount'] ?? 0 ), [ 'currency' => $this->currency_manager->get_current_currency() ] );
				return $line;
			},
			$this->get_shipping_lines()
		);

		return [
			'items'                 => $items,
			'coupons'               => array_values( WC()->cart->get_applied_coupons() ),
			'fees'                  => $fees,
			'shipping_lines'        => $shipping_lines,
			'selected_customer_id'  => $this->get_selected_customer_id(),
			'currency'              => $currency,
			'totals'                => [
				'subtotal'             => $subtotal_incl_tax,
				'subtotal_ex_tax'      => $subtotal_ex_tax,
				'subtotal_tax'         => $subtotal_tax,
				'discount_total'       => (float) ( $totals['discount_total'] ?? 0 ),
				'discount_tax'         => (float) ( $totals['discount_tax'] ?? 0 ),
				'fee_total'            => (float) ( $totals['fee_total'] ?? 0 ),
				'shipping_total'       => (float) ( $totals['shipping_total'] ?? 0 ),
				'tax_total'            => $total_tax,
				'total'                => (float) ( $totals['total'] ?? 0 ),
				'subtotal_html'        => wc_price( $subtotal_incl_tax, [ 'currency' => $currency ] ),
				'subtotal_ex_tax_html' => wc_price( $subtotal_ex_tax, [ 'currency' => $currency ] ),
				'subtotal_tax_html'    => wc_price( $subtotal_tax, [ 'currency' => $currency ] ),
				'tax_total_html'       => wc_price( $total_tax, [ 'currency' => $currency ] ),
				'tax_lines'            => $this->get_tax_lines_for_response( $currency ),
				'total_html'           => wc_price( (float) ( $totals['total'] ?? 0 ), [ 'currency' => $currency ] ),
			],
		];
	}

	/**
	 * Add product to cart.
	 *
	 * @param int   $product_id Product ID.
	 * @param int   $quantity Quantity.
	 * @param int   $variation_id Variation ID.
	 * @param array $variation Variation attributes.
	 * @param array $cart_item_data Additional cart item data.
	 * @return array<string,mixed>
	 */
	public function add_item( int $product_id, int $quantity = 1, int $variation_id = 0, array $variation = [], array $cart_item_data = [], bool $allow_overstock = false ) {
		$this->ensure_context();

		$quantity = max( 1, $quantity );
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product instanceof WC_Product ) {
			throw new InvalidArgumentException( esc_html__( 'Product cannot be added to the cart.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		if ( $variation_id > 0 ) {
			$variation = $this->normalize_variation_request_data( $variation_id, $variation );
		}

		$cart_item_data = (array) apply_filters(
			'minimal_pos_add_cart_item_data',
			array_merge(
				$cart_item_data,
				[
					'_minimal_pos_item' => true,
				]
			),
			$product,
			$quantity,
			$product_id,
			$variation_id,
			$variation
		);

		$stock_validation = $this->validate_product_stock( $product, $quantity, $product_id, $variation_id, $variation, $cart_item_data, $allow_overstock );

		if ( is_wp_error( $stock_validation ) ) {
			return $stock_validation;
		}

		$this->allow_overstock_add      = $allow_overstock;
		$this->pos_add_to_cart_in_progress = true;

		try {
			$cart_key = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation, $cart_item_data );
		} finally {
			$this->allow_overstock_add      = false;
			$this->pos_add_to_cart_in_progress = false;
		}

		if ( ! $cart_key ) {
			$message = esc_html__( 'Failed to add product to cart.', 'lightpos-point-of-sale-pos-for-woocommerce' );

			if ( function_exists( 'wc_get_notices' ) ) {
				$notices = wc_get_notices( 'error' );
				if ( ! empty( $notices[0]['notice'] ) ) {
					$message = wp_strip_all_tags( (string) $notices[0]['notice'] );
				}
				wc_clear_notices();
			}

			throw new RuntimeException( esc_html( wp_strip_all_tags( $message ) ) );
		}

		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Update a cart item quantity.
	 *
	 * @param string $cart_item_key Item key.
	 * @param int    $quantity Quantity.
	 * @return array<string,mixed>
	 */
	public function update_item( string $cart_item_key, int $quantity, bool $allow_overstock = false ) {
		$this->ensure_context();
		$cart_item = WC()->cart->get_cart_item( wc_clean( $cart_item_key ) );

		if ( $cart_item && $quantity > 0 ) {
			$validation = $this->validate_native_cart_item_quantity( (string) $cart_item_key, $quantity, $cart_item );
			$validation['allow_overstock'] = $allow_overstock;

			$validation = apply_filters(
				'minimal_pos_validate_cart_item_quantity',
				$validation,
				(string) $cart_item_key,
				max( 0, $quantity ),
				$cart_item
			);

			if ( empty( $validation['is_valid'] ) ) {
				if ( $allow_overstock && ! empty( $validation['requires_confirmation'] ) ) {
					$validation['is_valid'] = true;
				} else {
					return new WP_Error(
						'minimal_pos_stock_confirmation',
						! empty( $validation['message'] )
							? (string) $validation['message']
							: __( 'Requested quantity is not available.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						[
							'status'                => 409,
							'requires_confirmation' => ! empty( $validation['requires_confirmation'] ),
							'available_quantity'    => isset( $validation['available_quantity'] ) ? (float) $validation['available_quantity'] : null,
							'requested_quantity'    => $quantity,
						]
					);
				}
			}
		}

		WC()->cart->set_quantity( wc_clean( $cart_item_key ), max( 0, $quantity ), true );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Validate native WooCommerce stock before a cart quantity update.
	 *
	 * @param string              $cart_item_key Cart item key.
	 * @param int                 $quantity Requested quantity.
	 * @param array<string,mixed> $cart_item Cart item data.
	 * @return array<string,mixed>
	 */
	private function validate_native_cart_item_quantity( string $cart_item_key, int $quantity, array $cart_item ): array {
		$product = $cart_item['data'] ?? null;

		$validation = [
			'is_valid'              => true,
			'message'               => '',
			'requires_confirmation' => false,
			'available_quantity'    => null,
		];

		if ( ! $product instanceof WC_Product ) {
			return $validation;
		}

		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return $validation;
		}

		$available_quantity = $product->get_stock_quantity();

		if ( null === $available_quantity ) {
			return $validation;
		}

		$requested_total = $quantity + $this->get_existing_native_cart_quantity(
			(int) ( $cart_item['product_id'] ?? 0 ),
			(int) ( $cart_item['variation_id'] ?? 0 ),
			$cart_item_key
		);

		if ( (float) $available_quantity >= (float) $requested_total ) {
			return $validation;
		}

		$validation['is_valid']              = false;
		$validation['requires_confirmation'] = true;
		$validation['available_quantity']    = max( 0.0, (float) $available_quantity );
		$validation['message']               = sprintf(
			/* translators: %s: available quantity */
			__( 'Only %s unit(s) are available.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			$this->format_quantity( (float) $available_quantity )
		);

		return $validation;
	}

	/**
	 * Count matching native WooCommerce cart quantity excluding the current line item.
	 *
	 * @param int    $product_id Product ID.
	 * @param int    $variation_id Variation ID.
	 * @param string $exclude_cart_item_key Cart item key to exclude.
	 * @return int
	 */
	private function get_existing_native_cart_quantity( int $product_id, int $variation_id, string $exclude_cart_item_key = '' ): int {
		if ( ! WC()->cart ) {
			return 0;
		}

		$total = 0;

		foreach ( WC()->cart->get_cart() as $cart_key => $cart_item ) {
			if ( $exclude_cart_item_key && (string) $cart_key === $exclude_cart_item_key ) {
				continue;
			}

			if ( (int) ( $cart_item['product_id'] ?? 0 ) !== $product_id ) {
				continue;
			}

			if ( (int) ( $cart_item['variation_id'] ?? 0 ) !== $variation_id ) {
				continue;
			}

			$total += isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
		}

		return $total;
	}

	/**
	 * Format a stock quantity for human-readable messaging.
	 *
	 * @param float $quantity Quantity.
	 * @return string
	 */
	private function format_quantity( float $quantity ): string {
		return (string) ( abs( $quantity - floor( $quantity ) ) < 0.00001 ? (int) $quantity : $quantity );
	}

	/**
	 * Validate stock before adding an item to the POS cart.
	 *
	 * @param WC_Product $product Product object.
	 * @param int        $quantity Requested quantity.
	 * @param int        $product_id Product ID.
	 * @param int        $variation_id Variation ID.
	 * @param array      $variation Variation data.
	 * @param array      $cart_item_data Additional cart item data.
	 * @return void
	 */
	private function validate_product_stock( WC_Product $product, int $quantity, int $product_id, int $variation_id, array $variation, array $cart_item_data = [], bool $allow_overstock = false ) {
		$validation = $this->validate_native_product_stock( $product, $quantity, $product_id, $variation_id, $variation, $cart_item_data );
		$validation['allow_overstock'] = $allow_overstock;

		$validation = apply_filters(
			'minimal_pos_validate_product_stock',
			$validation,
			$product,
			$quantity,
			$product_id,
			$variation_id,
			$variation,
			$cart_item_data
		);

		if ( empty( $validation['is_valid'] ) ) {
			if ( $allow_overstock && ! empty( $validation['requires_confirmation'] ) ) {
				return true;
			}

			return new WP_Error(
				'minimal_pos_stock_confirmation',
				! empty( $validation['message'] )
					? (string) $validation['message']
					: __( 'Product is out of stock.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				[
					'status'                => 409,
					'requires_confirmation' => ! empty( $validation['requires_confirmation'] ),
					'available_quantity'    => isset( $validation['available_quantity'] ) ? (float) $validation['available_quantity'] : null,
					'requested_quantity'    => $quantity,
				]
			);
		}

		return true;
	}

	/**
	 * Validate native WooCommerce stock before adding an item to the POS cart.
	 *
	 * @param WC_Product          $product Product object.
	 * @param int                 $quantity Requested quantity.
	 * @param int                 $product_id Product ID.
	 * @param int                 $variation_id Variation ID.
	 * @param array<string,mixed> $variation Variation data.
	 * @param array<string,mixed> $cart_item_data Additional cart item data.
	 * @return array<string,mixed>
	 */
	private function validate_native_product_stock( WC_Product $product, int $quantity, int $product_id, int $variation_id, array $variation, array $cart_item_data = [] ): array {
		$validation = [
			'is_valid'              => true,
			'message'               => '',
			'requires_confirmation' => false,
			'available_quantity'    => null,
		];

		if ( $product->backorders_allowed() ) {
			return $validation;
		}

		if ( ! $product->managing_stock() ) {
			if ( $product->is_in_stock() ) {
				return $validation;
			}

			$validation['is_valid']              = false;
			$validation['message']               = __( 'Product is out of stock.', 'lightpos-point-of-sale-pos-for-woocommerce' );
			$validation['requires_confirmation'] = true;
			$validation['available_quantity']    = 0;

			return $validation;
		}

		$available_quantity = $product->get_stock_quantity();

		if ( null === $available_quantity ) {
			return $validation;
		}

		$requested_total = $quantity + $this->get_existing_native_cart_quantity( $product_id, $variation_id );

		if ( (float) $available_quantity >= (float) $requested_total ) {
			return $validation;
		}

		$validation['is_valid']              = false;
		$validation['requires_confirmation'] = true;
		$validation['available_quantity']    = max( 0.0, (float) $available_quantity );
		$validation['message']               = (float) $available_quantity > 0
			? sprintf(
				/* translators: %s: available quantity */
				__( 'Only %s unit(s) are available.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				$this->format_quantity( (float) $available_quantity )
			)
			: __( 'Product is out of stock.', 'lightpos-point-of-sale-pos-for-woocommerce' );

		return $validation;
	}

	/**
	 * Normalize variation request data to the structure WooCommerce expects.
	 *
	 * @param int   $variation_id Variation ID.
	 * @param array $variation Raw variation data.
	 * @return array<string,string>
	 */
	private function normalize_variation_request_data( int $variation_id, array $variation ): array {
		$product = wc_get_product( $variation_id );

		if ( ! $product instanceof WC_Product_Variation ) {
			return $variation;
		}

		$normalized = [];

		foreach ( $variation as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}

			$normalized_key               = 0 === strpos( $key, 'attribute_' ) ? $key : 'attribute_' . sanitize_title( $key );
			$normalized[ $normalized_key ] = wc_clean( (string) $value );
		}

		foreach ( $product->get_attributes() as $attribute_name => $attribute_value ) {
			$normalized_key = 0 === strpos( (string) $attribute_name, 'attribute_' )
				? (string) $attribute_name
				: 'attribute_' . sanitize_title( (string) $attribute_name );

			if ( isset( $normalized[ $normalized_key ] ) && '' !== $normalized[ $normalized_key ] ) {
				continue;
			}

			$normalized[ $normalized_key ] = (string) $attribute_value;
		}

		return $normalized;
	}

	/**
	 * Remove cart item.
	 *
	 * @param string $cart_item_key Cart item key.
	 * @return array<string,mixed>
	 */
	public function remove_item( string $cart_item_key ): array {
		$this->ensure_context();

		WC()->cart->remove_cart_item( wc_clean( $cart_item_key ) );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Apply a coupon.
	 *
	 * @param string $code Coupon code.
	 * @return array<string,mixed>
	 */
	public function apply_coupon( string $code ): array {
		$this->ensure_context();
		WC()->cart->apply_coupon( wc_format_coupon_code( $code ) );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Remove a coupon.
	 *
	 * @param string $code Coupon code.
	 * @return array<string,mixed>
	 */
	public function remove_coupon( string $code ): array {
		$this->ensure_context();
		WC()->cart->remove_coupon( wc_format_coupon_code( $code ) );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Add a fee or manual discount.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @return array<string,mixed>
	 */
	public function add_fee_line( array $line ): array {
		$this->ensure_context();

		$type        = 'discount' === ( $line['type'] ?? '' ) ? 'discount' : 'fee';
		$amount_type = $this->sanitize_fee_line_amount_type( (string) ( $line['amount_type'] ?? '' ), $type );
		$amount      = (float) wc_format_decimal( $line['amount'] ?? 0 );

		if ( 'discount' === $type && 'percentage' === $amount_type ) {
			$amount = max( 0, min( 100, $amount ) );
		} else {
			$amount = max( 0, $amount );
		}

		$fees   = $this->get_fee_lines();
		$fees[] = [
			'id'       => wp_generate_uuid4(),
			'name'     => sanitize_text_field( (string) ( $line['name'] ?? __( 'Adjustment', 'lightpos-point-of-sale-pos-for-woocommerce' ) ) ),
			'amount'   => $amount,
			'taxable'  => 'fee' === $type ? true : ! empty( $line['taxable'] ),
			'tax_class' => sanitize_text_field( (string) ( $line['tax_class'] ?? '' ) ),
			'type'     => $type,
			'amount_type' => $amount_type,
		];

		WC()->session->set( self::FEES_KEY, $fees );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Remove a fee line.
	 *
	 * @param string $fee_id Fee ID.
	 * @return array<string,mixed>
	 */
	public function remove_fee_line( string $fee_id ): array {
		$this->ensure_context();

		$fees = array_values(
			array_filter(
				$this->get_fee_lines(),
				static fn( array $line ): bool => $line['id'] !== $fee_id
			)
		);

		WC()->session->set( self::FEES_KEY, $fees );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Add manual shipping line.
	 *
	 * @param array<string,mixed> $line Shipping line.
	 * @return array<string,mixed>
	 */
	public function add_shipping_line( array $line ): array {
		$this->ensure_context();

		$shipping   = $this->get_shipping_lines();
		$shipping[] = [
			'id'           => wp_generate_uuid4(),
			'method_title' => sanitize_text_field( (string) ( $line['method_title'] ?? __( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ) ) ),
			'amount'       => (float) wc_format_decimal( $line['amount'] ?? 0 ),
			'taxable'      => ! empty( $line['taxable'] ),
			'tax_class'    => sanitize_text_field( (string) ( $line['tax_class'] ?? '' ) ),
		];

		WC()->session->set( self::SHIPPING_KEY, $shipping );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Remove shipping line.
	 *
	 * @param string $shipping_id Shipping ID.
	 * @return array<string,mixed>
	 */
	public function remove_shipping_line( string $shipping_id ): array {
		$this->ensure_context();

		$shipping = array_values(
			array_filter(
				$this->get_shipping_lines(),
				static fn( array $line ): bool => $line['id'] !== $shipping_id
			)
		);

		WC()->session->set( self::SHIPPING_KEY, $shipping );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Set selected customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array<string,mixed>
	 */
	public function set_selected_customer_id( int $customer_id ): array {
		$this->ensure_context();
		WC()->session->set( self::CUSTOMER_KEY, max( 0, $customer_id ) );
		return $this->get_cart_data();
	}

	/**
	 * Get selected customer ID.
	 *
	 * @return int
	 */
	public function get_selected_customer_id(): int {
		$this->ensure_context();
		return absint( WC()->session->get( self::CUSTOMER_KEY, 0 ) );
	}

	/**
	 * Set currency and recalculate totals.
	 *
	 * @param string $currency Currency code.
	 * @return array<string,mixed>
	 */
	public function set_currency( string $currency ): array {
		$this->ensure_context();
		$this->currency_manager->set_currency( strtoupper( sanitize_text_field( $currency ) ) );
		WC()->cart->calculate_totals();
		return $this->get_cart_data();
	}

	/**
	 * Empty the cart and clear POS-only state.
	 *
	 * @return void
	 */
	public function clear_pos_state(): void {
		$this->ensure_context();
		WC()->cart->empty_cart();
		WC()->session->set( self::FEES_KEY, [] );
		WC()->session->set( self::SHIPPING_KEY, [] );
		WC()->session->set( self::CUSTOMER_KEY, 0 );
	}

	/**
	 * Get fee lines from session.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_fee_lines(): array {
		$this->ensure_context();
		$fees = WC()->session->get( self::FEES_KEY, [] );
		return is_array( $fees ) ? $fees : [];
	}

	/**
	 * Get the effective amount for one fee/discount line.
	 *
	 * For discount lines this returns a positive number before sign inversion.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @param WC_Cart|null        $cart Optional cart instance.
	 * @return float
	 */
	public function get_fee_line_total( array $line, ?WC_Cart $cart = null ): float {
		$amount = max( 0, (float) ( $line['amount'] ?? 0 ) );
		$type   = (string) ( $line['type'] ?? 'fee' );

		$cart = $cart instanceof WC_Cart ? $cart : WC()->cart;

		if ( ! $cart instanceof WC_Cart ) {
			return $amount;
		}

		$amount_type  = $this->sanitize_fee_line_amount_type( (string) ( $line['amount_type'] ?? '' ), $type );
		$subtotal_ex  = max( 0, (float) $cart->get_subtotal() );
		$subtotal_tax = max( 0, (float) $cart->get_subtotal_tax() );
		$subtotal_inc = $subtotal_ex + $subtotal_tax;

		if ( 'fee' === $type ) {
			if ( 'fixed_incl_tax' !== $amount_type || $subtotal_ex <= 0 ) {
				return $amount;
			}

			$tax_multiplier = $subtotal_inc > 0 ? $subtotal_inc / $subtotal_ex : 1;
			return round( $amount / max( 1, $tax_multiplier ), wc_get_price_decimals() );
		}

		if ( 'percentage' === $amount_type ) {
			return round( $subtotal_ex * min( 100, $amount ) / 100, wc_get_price_decimals() );
		}

		if ( 'fixed_incl_tax' === $amount_type ) {
			if ( $subtotal_ex <= 0 ) {
				return min( $amount, $subtotal_inc );
			}

			$tax_multiplier = $subtotal_inc > 0 ? $subtotal_inc / $subtotal_ex : 1;
			return round( min( $subtotal_ex, $amount / max( 1, $tax_multiplier ) ), wc_get_price_decimals() );
		}

		return round( min( $subtotal_ex, $amount ), wc_get_price_decimals() );
	}

	/**
	 * Get shipping lines from session.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_shipping_lines(): array {
		$this->ensure_context();
		$shipping = WC()->session->get( self::SHIPPING_KEY, [] );
		return is_array( $shipping ) ? $shipping : [];
	}

	/**
	 * Get formatted cart tax lines for the POS totals panel.
	 *
	 * @param string $currency Currency code.
	 * @return array<int,array<string,mixed>>
	 */
	private function get_tax_lines_for_response( string $currency ): array {
		$tax_lines = [];

		foreach ( WC()->cart->get_tax_totals() as $tax_code => $tax_total ) {
			$amount = isset( $tax_total->amount ) ? (float) $tax_total->amount : 0.0;

			if ( $amount <= 0 ) {
				continue;
			}

			$tax_lines[] = [
				'code'        => (string) $tax_code,
				'label'       => isset( $tax_total->label ) ? wp_strip_all_tags( (string) $tax_total->label ) : (string) $tax_code,
				'amount'      => $amount,
				'amount_html' => wc_price( $amount, [ 'currency' => $currency ] ),
			];
		}

		return $tax_lines;
	}

	/**
	 * Normalize one fee/discount line for the API response.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @param WC_Cart             $cart Cart instance.
	 * @return array<string,mixed>
	 */
	private function normalize_fee_line_for_response( array $line, WC_Cart $cart ): array {
		$effective_amount = $this->get_fee_line_total( $line, $cart );
		$type             = (string) ( $line['type'] ?? 'fee' );
		$amount_type      = $this->sanitize_fee_line_amount_type( (string) ( $line['amount_type'] ?? '' ), $type );
		$display_amount   = $this->get_fee_line_display_amount( $line, $effective_amount );
		$signed_amount    = 'discount' === $type ? ( 0 - $display_amount ) : $display_amount;

		$line['effective_amount'] = $effective_amount;
		$line['display_amount']   = $display_amount;
		$line['amount_html']      = wc_price( $signed_amount, [ 'currency' => $this->currency_manager->get_current_currency() ] );
		$line['amount_type']      = $amount_type;
		$line['mode_label']       = $this->get_fee_line_mode_label( $line );

		return $line;
	}

	/**
	 * Get the customer-facing adjustment amount.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @param float               $effective_amount Net amount used for calculations.
	 * @return float
	 */
	private function get_fee_line_display_amount( array $line, float $effective_amount ): float {
		$type        = (string) ( $line['type'] ?? 'fee' );
		$amount_type = $this->sanitize_fee_line_amount_type( (string) ( $line['amount_type'] ?? '' ), $type );

		if ( 'fixed_incl_tax' === $amount_type ) {
			return max( 0, (float) ( $line['amount'] ?? 0 ) );
		}

		return $effective_amount;
	}

	/**
	 * Determine whether one fee/discount line should be taxable.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @return bool
	 */
	private function is_fee_line_taxable( array $line ): bool {
		if ( in_array( (string) ( $line['type'] ?? '' ), [ 'discount', 'fee' ], true ) ) {
			return true;
		}

		return ! empty( $line['taxable'] );
	}

	/**
	 * Sanitize fee/discount amount mode.
	 *
	 * @param string $amount_type Raw amount type.
	 * @param string $type Line type.
	 * @return string
	 */
	private function sanitize_fee_line_amount_type( string $amount_type, string $type ): string {
		if ( 'discount' !== $type ) {
			return in_array( $amount_type, [ 'fixed_excl_tax', 'fixed_incl_tax' ], true ) ? $amount_type : 'fixed_excl_tax';
		}

		return in_array( $amount_type, [ 'fixed_excl_tax', 'fixed_incl_tax', 'percentage' ], true ) ? $amount_type : 'fixed_excl_tax';
	}

	/**
	 * Build a human-readable label for a fee/discount mode.
	 *
	 * @param array<string,mixed> $line Line data.
	 * @return string
	 */
	private function get_fee_line_mode_label( array $line ): string {
		$type        = (string) ( $line['type'] ?? 'fee' );
		$amount      = (float) ( $line['amount'] ?? 0 );
		$amount_type = $this->sanitize_fee_line_amount_type( (string) ( $line['amount_type'] ?? '' ), $type );

		if ( 'discount' !== $type ) {
			if ( 'fixed_incl_tax' === $amount_type ) {
				return __( 'Fee (incl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' );
			}

			return __( 'Fee (excl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		if ( 'percentage' === $amount_type ) {
			return sprintf(
				/* translators: %s is percentage value. */
				__( '%s%% discount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				wc_format_localized_decimal( $amount )
			);
		}

		if ( 'fixed_incl_tax' === $amount_type ) {
			return __( 'Fixed discount (incl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		return __( 'Fixed discount (excl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' );
	}

	/**
	 * Get variation attributes with display labels and values.
	 *
	 * @param WC_Product_Variation $variation Variation product.
	 * @return array<int,array<string,string>>
	 */
	private function get_formatted_variation_attributes( WC_Product_Variation $variation ): array {
		$formatted      = [];
		$parent_product = wc_get_product( $variation->get_parent_id() );

		foreach ( $variation->get_attributes() as $attribute_name => $attribute_value ) {
			$clean_name = str_replace( 'attribute_', '', (string) $attribute_name );
			$label      = $parent_product instanceof WC_Product ? wc_attribute_label( $clean_name, $parent_product ) : wc_attribute_label( $clean_name );
			$value      = $this->get_attribute_display_value( $clean_name, (string) $attribute_value, $parent_product );

			$formatted[] = [
				'key'   => $clean_name,
				'label' => $label,
				'value' => $value,
				'slug'  => (string) $attribute_value,
			];
		}

		return $formatted;
	}

	/**
	 * Resolve a variation attribute value for display.
	 *
	 * @param string               $attribute_name Attribute key.
	 * @param string               $attribute_value Stored value.
	 * @param WC_Product|false     $parent_product Parent product.
	 * @return string
	 */
	private function get_attribute_display_value( string $attribute_name, string $attribute_value, $parent_product ): string {
		if ( taxonomy_exists( $attribute_name ) ) {
			$term = get_term_by( 'slug', $attribute_value, $attribute_name );
			if ( $term instanceof WP_Term && ! empty( $term->name ) ) {
				return (string) $term->name;
			}
		}

		if ( $parent_product instanceof WC_Product ) {
			foreach ( $parent_product->get_attributes() as $attribute ) {
				if ( $attribute->get_name() !== $attribute_name ) {
					continue;
				}

				foreach ( $attribute->get_options() as $option ) {
					if ( sanitize_title( (string) $option ) === $attribute_value ) {
						return (string) $option;
					}
				}
			}
		}

		return trim( str_replace( '-', ' ', (string) $attribute_value ) );
	}

	/**
	 * Build a human-readable variation summary.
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
