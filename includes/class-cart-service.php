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
	private const CUSTOM_ITEMS_KEY = 'minimal_pos_custom_items';
	private const BANK_REFERENCE_KEY = 'minimal_pos_bank_reference';
	private const CURRENCY_KEY = 'minimal_pos_currency';

	/**
	 * Currency already applied to the current PHP request.
	 *
	 * CURCY persists a currency change by sending Set-Cookie headers. Cart
	 * serialization calls several helpers which each ensure the WooCommerce
	 * context, so applying the same currency there repeatedly can overflow a
	 * production FastCGI response-header buffer and make nginx return 502.
	 *
	 * @var string|null
	 */
	private ?string $request_currency = null;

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
		add_filter( 'woocommerce_cart_needs_shipping', [ $this, 'disable_automatic_pos_shipping' ], PHP_INT_MAX );
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'apply_pos_currency_prices' ], PHP_INT_MAX );
		add_action( 'woocommerce_cart_calculate_fees', [ $this, 'apply_session_adjustments' ], 20 );
		add_filter('woocommerce_cart_totals_get_fees_from_cart_taxes', [$this, 'calculate_manual_shipping_taxes'], 20, 2);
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
	 * Keep storefront shipping rates out of POS carts. Explicit POS delivery
	 * is calculated separately as a manual adjustment.
	 *
	 * @param bool $needs_shipping Whether WooCommerce would calculate shipping.
	 * @return bool
	 */
	public function disable_automatic_pos_shipping( bool $needs_shipping ): bool {
		if ( WC()->cart instanceof WC_Cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				if ( ! empty( $cart_item['_minimal_pos_item'] ) ) {
					return false;
				}
			}
		}
		return $needs_shipping;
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

			// Currency adapters can return a value with more fractional precision
			// than the active WooCommerce currency displays. Lock the POS sale to
			// that display precision before VAT is calculated, otherwise a product
			// shown as 34,000 Kč can still carry fractional haléř and make the
			// final whole-koruna total appear one Kč lower.
			$price = round( $this->currency_manager->get_product_price( $product ), wc_get_price_decimals() );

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

			// WooCommerce deliberately does not load a cart for REST requests. Its
			// WC_Cart_Session normally restores the cart on wp_loaded, but REST route
			// callbacks run after that hook. Load the stored session explicitly so a
			// later POS request starts with the items from the preceding request.
			if ( WC()->cart instanceof WC_Cart && ! did_action( 'woocommerce_load_cart_from_session' ) ) {
				WC()->cart->get_cart_from_session();
			}
		}

		// REST product requests do not normally bootstrap a WooCommerce cart.
		// Restore the register's selected currency from its WooCommerce session so
		// CURCY cannot fall back to a stale browser currency cookie between POS
		// requests. Do this at most once per request: CURCY's setter sends cookie
		// headers, and this method is intentionally called by several cart helpers.
		$currency = strtoupper( (string) WC()->session->get( self::CURRENCY_KEY, '' ) );
		if ( $currency && $this->request_currency !== $currency ) {
			if ( strtoupper( $this->currency_manager->get_current_currency() ) !== $currency ) {
				$this->currency_manager->set_currency( $currency );
			}

			$this->request_currency = $currency;
		}
	}

	/**
	 * Persist cart and POS session state before a REST response is returned.
	 *
	 * WooCommerce ordinarily saves this data during shutdown. POS sends another
	 * REST request immediately after most mutations, so relying on shutdown can
	 * make the next request observe stale state.
	 *
	 * @return void
	 */
	private function persist_session(): void {
		WC()->cart->set_session();
		WC()->session->save_data();
	}

	/**
	 * Get a cart-scoped, numeric bank-payment reference.
	 *
	 * @return string
	 */
	public function get_bank_reference(): string {
		$this->ensure_context();
		$reference = (string) WC()->session->get( self::BANK_REFERENCE_KEY, '' );

		if ( preg_match( '/^[1-9][0-9]{9}$/', $reference ) ) {
			return $reference;
		}

		// Use an atomic database sequence rather than a random value. This keeps
		// the reference numeric for Czech X-VS and unique across active carts,
		// abandoned carts and completed orders.
		global $wpdb;
		$sequence_option = 'minimal_pos_bank_reference_sequence';
		if ( false === get_option( $sequence_option, false ) ) {
			add_option( $sequence_option, (string) random_int( 1000000000, 1999999999 ), '', false );
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( CAST( option_value AS UNSIGNED ) + 1 ) WHERE option_name = %s",
				$sequence_option
			)
		);
		$reference = (string) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );

		if ( 1 !== $updated || ! preg_match( '/^[1-9][0-9]{9}$/', $reference ) ) {
			throw new RuntimeException( esc_html__( 'Unable to generate a bank payment reference.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		WC()->session->set( self::BANK_REFERENCE_KEY, $reference );
		WC()->session->save_data();
		return $reference;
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

			$cart->fees_api()->add_fee( [
				'id'        => $line['id'],
				'name'      => (string) $line['name'],
				'amount'    => $amount,
				'taxable'   => $this->is_fee_line_taxable( $line ),
				'tax_class' => (string) $line['tax_class'],
			] );
		}

		foreach ( $this->get_custom_items() as $item ) {
			$cart->fees_api()->add_fee( [
				'id'        => 'minimal-pos-custom-' . $item['id'],
				'name'      => $item['title'],
				'amount'    => $this->get_custom_item_net_total( $item, $cart ),
				'taxable'   => ! empty( $item['tax_class'] ) || '' === $item['tax_class'],
				'tax_class' => $item['tax_class'],
			] );
		}

		foreach ( $this->get_empty_cart_coupon_discounts( $cart ) as $fee_id => $discount ) {
			$cart->fees_api()->add_fee( [
				'id'        => $fee_id,
				'name'      => $discount['name'],
				'amount'    => 0 - $discount['amount'],
				'taxable'   => true,
				'tax_class' => '',
			] );
		}

		foreach ( $this->get_shipping_lines() as $line ) {
			$cart->fees_api()->add_fee( [
				'id'        => $line['id'],
				'name'      => (string) $line['method_title'],
				// Cashiers enter delivery prices including standard VAT. WooCommerce
				// fees expect the net amount and calculate tax separately.
				'amount'    => $this->get_manual_shipping_net_amount( $line, $cart ),
				'taxable'   => wc_tax_enabled(),
				'tax_class' => '',
			] );
		}
	}

	/** Get the net amount for a VAT-inclusive manual delivery price. */
	private function get_manual_shipping_net_amount( array $line, WC_Cart $cart ): float {
		$amount = (float) ( $line['amount'] ?? 0 );
		$customer = $cart->get_customer();

		if ( ! wc_tax_enabled() || $customer->get_is_vat_exempt() ) {
			return $amount;
		}

		$rates = WC_Tax::get_rates( '', $customer );
		$net   = $amount - array_sum( WC_Tax::calc_tax( $amount, $rates, true ) );

		// In a zero-decimal CZK store this keeps a displayed 2,000 Kč delivery
		// exactly 2,000 Kč after line VAT is rounded.
		return $this->snap_net_to_gross( $net, $amount, fn( float $rounded_net ): float => array_sum( WC_Tax::calc_tax( $rounded_net, $rates, false ) ) );
	}

	/**
	 * Round a net amount derived from a VAT-inclusive price to store precision
	 * when that still reconstructs the entered gross price exactly.
	 *
	 * WooCommerce fees are always net, and both WC_Cart_Totals and
	 * WC_Abstract_Order::calculate_totals() add fee nets to the total without
	 * rounding them, while each line's VAT is rounded. A high-precision net
	 * (7,000 / 1.21 = 5,785.1239...) therefore leaks a rounding remainder into
	 * the grand total (e.g. 22,000.01 instead of 22,000). Product lines do not
	 * have this problem because WooCommerce rounds their totals per line.
	 * Keep the high-precision value when no exact split exists.
	 *
	 * @param float    $net        High-precision net amount (may be negative).
	 * @param float    $gross      VAT-inclusive amount the line must add up to.
	 * @param callable $tax_for_net Returns the unrounded VAT for a given net amount.
	 * @return float
	 */
	private function snap_net_to_gross( float $net, float $gross, callable $tax_for_net ): float {
		$rounded_net = round( $net, wc_get_price_decimals() );
		$rounded_tax = wc_round_tax_total( (float) $tax_for_net( $rounded_net ) );

		return abs( $gross - ( $rounded_net + $rounded_tax ) ) < 0.00001 ? $rounded_net : $net;
	}

	/** Manual delivery is carried as a cart fee but must use the standard VAT rate. */
	public function calculate_manual_shipping_taxes(array $taxes, $fee): array {
		if ( WC()->cart && WC()->session && $fee->total < 0 && $this->get_custom_items() && ( in_array( $fee->object->id, array_column( $this->get_fee_lines(), 'id' ), true ) || 0 === strpos( (string) $fee->object->id, 'minimal-pos-coupon-' ) ) ) {
			// WooCommerce splits a negative fee's tax across native cart items only;
			// include custom products so their VAT is reduced as well.
			$customer = WC()->cart->get_customer();
			if ( ! wc_tax_enabled() || $customer->get_is_vat_exempt() ) {
				return [];
			}
			$by_class = [];
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product = $cart_item['data'] ?? null;
				if ( $product instanceof WC_Product && $product->is_taxable() ) {
					$class              = (string) $product->get_tax_class();
					$by_class[ $class ] = ( $by_class[ $class ] ?? 0.0 ) + (float) ( $cart_item['line_total'] ?? 0 );
				}
			}
			foreach ( $this->get_custom_items() as $item ) {
				$class = (string) $item['tax_class'];
				$by_class[ $class ] = ( $by_class[ $class ] ?? 0.0 ) + $this->get_custom_item_net_total( $item, WC()->cart );
			}
			$total_cost = array_sum( $by_class );
			$result     = [];
			if ( $total_cost > 0 ) {
				foreach ( $by_class as $class => $cost ) {
					$result = wc_array_merge_recursive_numeric( $result, WC_Tax::calc_tax( $fee->total * ( $cost / $total_cost ), WC_Tax::get_rates( $class, $customer ) ) );
				}
			}
			return $result;
		}
		if (!WC()->cart || !WC()->session || !in_array($fee->object->id, array_column($this->get_shipping_lines(), 'id'), true)) {
			return $taxes;
		}
		$customer = WC()->cart->get_customer();
		if (!wc_tax_enabled() || $customer->get_is_vat_exempt()) {
			return [];
		}
		// $fee->total is the net amount in WooCommerce's internal precision here.
		return WC_Tax::calc_tax($fee->total, WC_Tax::get_rates('', $customer), false);
	}

	/**
	 * Calculate cart totals, including POS-only adjustments.
	 *
	 * WooCommerce returns early from WC_Cart::calculate_totals() when the native
	 * cart is empty, so fees, discounts, delivery and POS custom products (which
	 * are modelled as fees and live in the POS session) would never be totalled
	 * for a sale made only of custom products. Run the totals pipeline directly
	 * in that case.
	 *
	 * @return void
	 */
	public function calculate_cart_totals(): void {
		$cart = WC()->cart;

		if ( $cart instanceof WC_Cart && $cart->is_empty() && ( $this->get_custom_items() || $this->get_fee_lines() || $this->get_shipping_lines() ) ) {
			// WC_Cart::reset_totals() is private. WC_Cart_Totals overwrites every
			// total itself; only the fees list must be cleared so fees are not
			// rejected as duplicates or kept stale between calculations.
			$cart->fees_api()->remove_all_fees();
			do_action( 'woocommerce_before_calculate_totals', $cart );
			new WC_Cart_Totals( $cart );
			do_action( 'woocommerce_after_calculate_totals', $cart );
			return;
		}

		$cart->calculate_totals();
	}

	/**
	 * Discount code amounts for POS custom products.
	 *
	 * WooCommerce applies coupons to native cart items only, so custom products
	 * would never be discounted. Percentage and fixed cart codes are therefore
	 * also applied to the custom products' net value here.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array<string,array{name:string,amount:float}> Keyed by fee ID.
	 */
	private function get_empty_cart_coupon_discounts( WC_Cart $cart ): array {
		$remaining = $this->get_custom_items_net_and_tax( $cart )['net'];
		$discounts = [];

		foreach ( $cart->get_applied_coupons() as $code ) {
			$coupon = new WC_Coupon( $code );
			if ( ! $coupon->get_id() || $remaining <= 0 ) {
				continue;
			}

			$type   = $coupon->get_discount_type();
			$amount = (float) $coupon->get_amount();
			if ( 'percent' === $type ) {
				$discount = $remaining * min( 100, $amount ) / 100;
			} elseif ( 'fixed_cart' === $type ) {
				// WooCommerce spends a fixed cart amount on native items first.
				$discount = max( 0, $amount - ( $cart->is_empty() ? 0 : (float) $cart->get_coupon_discount_amount( $code, true ) ) );
			} else {
				continue;
			}

			$discount = round( min( $remaining, max( 0, $discount ) ), wc_get_price_decimals() );
			if ( $discount <= 0 ) {
				continue;
			}

			$remaining -= $discount;
			$discounts[ 'minimal-pos-coupon-' . $code ] = [
				// Reuses the already translated "Discount code" label.
				'name'   => __( 'Discount code', 'lightpos-point-of-sale-pos-for-woocommerce' ) . ': ' . $code,
				'amount' => $discount,
			];
		}

		return $discounts;
	}

	/**
	 * Net and tax of all POS custom products, used when the native cart is empty.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array{net:float,tax:float}
	 */
	private function get_custom_items_net_and_tax( WC_Cart $cart ): array {
		$net = 0.0;
		$tax = 0.0;
		foreach ( $this->get_custom_items() as $item ) {
			$gross = (float) $item['price'] * (int) $item['quantity'];
			$item_net = $this->get_custom_item_net_total( $item, $cart );
			$net += $item_net;
			$tax += $gross - $item_net;
		}
		return [ 'net' => $net, 'tax' => $tax ];
	}

	/**
	 * Get serialized cart.
	 *
	 * @return array<string,mixed>
	 */
	public function get_cart_data( bool $recalculate = true ): array {
		$this->ensure_context();

		// Mutations calculate totals themselves; a second pass would only repeat that work.
		if ( $recalculate ) {
			$this->calculate_cart_totals();
		}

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
				'image'           => $image_id ? Minimal_POS_Product_Repository::get_image_url( (int) $image_id, 100 ) : wc_placeholder_img_src(),
				'variation'       => $variation_attributes,
				'variation_summary' => $variation_summary,
			];

			$items[] = (array) apply_filters( 'minimal_pos_cart_item_response', $item_data, $cart_item, $product );
		}

		$custom_items = $this->get_custom_items();
		foreach ( $custom_items as $custom_item ) {
			$items[] = [
				'key' => 'custom_' . $custom_item['id'], 'product_id' => 0, 'variation_id' => 0,
				'title' => $custom_item['title'], 'quantity' => $custom_item['quantity'],
				'unit_price' => $custom_item['price'],
				'unit_price_html' => wc_price( $custom_item['price'], [ 'currency' => $this->currency_manager->get_current_currency() ] ),
				'line_total' => $custom_item['price'] * $custom_item['quantity'],
				'line_total_html' => wc_price( $custom_item['price'] * $custom_item['quantity'], [ 'currency' => $this->currency_manager->get_current_currency() ] ),
				'line_total_ex_tax' => $this->get_custom_item_net_total( $custom_item, WC()->cart ), 'line_tax' => $custom_item['price'] * $custom_item['quantity'] - $this->get_custom_item_net_total( $custom_item, WC()->cart ),
				'image' => wc_placeholder_img_src(), 'variation' => [], 'variation_summary' => '', 'sku' => $custom_item['sku'],
			];
		}

		$totals            = WC()->cart->get_totals();
		$currency          = $this->currency_manager->get_current_currency();
		$subtotal_ex_tax   = (float) ( $totals['subtotal'] ?? 0 );
		$subtotal_tax      = (float) ( $totals['subtotal_tax'] ?? 0 );
		$total_tax         = (float) ( $totals['total_tax'] ?? 0 );
		$total              = (float) ( $totals['total'] ?? 0 );

		// Custom products are totalled as fees (so total, tax, discounts and
		// delivery already include them); only the subtotal rows add them here.
		$custom_totals    = $this->get_custom_items_net_and_tax( WC()->cart );
		$subtotal_ex_tax += $custom_totals['net'];
		$subtotal_tax    += $custom_totals['tax'];
		$subtotal_incl_tax = $subtotal_ex_tax + $subtotal_tax;
		$fees              = array_map(
			fn( array $line ): array => $this->normalize_fee_line_for_response( $line, WC()->cart ),
			$this->get_fee_lines()
		);
		$shipping_lines = array_map(
			function ( array $line ): array {
				$calculated_fee = WC()->cart->get_fees()[ $line['id'] ] ?? null;
				$amount         = $calculated_fee
					? (float) $calculated_fee->total + (float) $calculated_fee->tax
					: (float) ( $line['amount'] ?? 0 );

				// Match the displayed delivery amount to the calculated values used
				// for the checkout total, including its standard VAT.
				$line['amount_html'] = wc_price( $amount, [ 'currency' => $this->currency_manager->get_current_currency() ] );
				return $line;
			},
			$this->get_shipping_lines()
		);

		return [
			'items'                 => $items,
			'bank_reference'        => ( ! WC()->cart->is_empty() || ! empty( $custom_items ) ) ? $this->get_bank_reference() : '',
			'coupons'               => array_values( WC()->cart->get_applied_coupons() ),
			'fees'                  => $fees,
			'shipping_lines'        => $shipping_lines,
			'selected_customer_id'  => $this->get_selected_customer_id(),
			'currency'              => $currency,
			'currency_format'       => [
				// WooCommerce currency symbols may be stored as HTML entities (for
				// example CZK is &#75;&#269;). This JSON value is rendered as text in
				// the POS cash-change message, so it must contain the actual character.
				'symbol'             => html_entity_decode( get_woocommerce_currency_symbol( $currency ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
				'position'           => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimal_separator'  => wc_get_price_decimal_separator(),
				'thousand_separator' => wc_get_price_thousand_separator(),
				'decimals'            => wc_get_price_decimals(),
			],
			'totals'                => [
				'subtotal'             => $subtotal_incl_tax,
				'subtotal_ex_tax'      => $subtotal_ex_tax,
				'subtotal_tax'         => $subtotal_tax,
				'discount_total'       => (float) ( $totals['discount_total'] ?? 0 ) + array_sum( array_column( $this->get_empty_cart_coupon_discounts( WC()->cart ), 'amount' ) ),
				'discount_tax'         => (float) ( $totals['discount_tax'] ?? 0 ),
				'fee_total'            => (float) ( $totals['fee_total'] ?? 0 ),
				'shipping_total'       => (float) ( $totals['shipping_total'] ?? 0 ),
				'tax_total'            => $total_tax,
				'total'                => $total,
				'subtotal_html'        => wc_price( $subtotal_incl_tax, [ 'currency' => $currency ] ),
				'subtotal_ex_tax_html' => wc_price( $subtotal_ex_tax, [ 'currency' => $currency ] ),
				'subtotal_tax_html'    => wc_price( $subtotal_tax, [ 'currency' => $currency ] ),
				'tax_total_html'       => wc_price( $total_tax, [ 'currency' => $currency ] ),
				'tax_lines'            => $this->get_tax_lines_for_response( $currency ),
				'total_html'           => wc_price( $total, [ 'currency' => $currency ] ),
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

		if ( ! $this->currency_manager->has_product_price( $product ) ) {
			throw new InvalidArgumentException( esc_html__( 'This product does not have a price in the selected currency.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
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
					$message = html_entity_decode(
						wp_strip_all_tags( (string) $notices[0]['notice'] ),
						ENT_QUOTES,
						get_bloginfo( 'charset' )
					);
				}
				wc_clear_notices();
			}

			throw new RuntimeException( esc_html( wp_strip_all_tags( $message ) ) );
		}

		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		if ( 0 === strpos( $cart_item_key, 'custom_' ) ) {
			$id = substr( $cart_item_key, 7 );
			$items = $this->get_custom_items();
			foreach ( $items as &$item ) { if ( $item['id'] === $id ) { $item['quantity'] = max( 0, $quantity ); } }
			unset( $item );
			WC()->session->set( self::CUSTOM_ITEMS_KEY, array_values( array_filter( $items, static fn( array $item ): bool => $item['quantity'] > 0 ) ) );
			$this->calculate_cart_totals();
			$this->persist_session();
			return $this->get_cart_data( false );
		}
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
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		if ( 0 === strpos( $cart_item_key, 'custom_' ) ) {
			$id = substr( $cart_item_key, 7 );
			WC()->session->set( self::CUSTOM_ITEMS_KEY, array_values( array_filter( $this->get_custom_items(), static fn( array $item ): bool => $item['id'] !== $id ) ) );
			$this->calculate_cart_totals();
			$this->persist_session();
			return $this->get_cart_data( false );
		}

		WC()->cart->remove_cart_item( wc_clean( $cart_item_key ) );
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
	}

	/**
	 * Apply a coupon.
	 *
	 * @param string $code Coupon code.
	 * @return array<string,mixed>
	 */
	public function apply_coupon( string $code ): array {
		$this->ensure_context();
		$code    = wc_format_coupon_code( $code );
		$applied = '' !== $code && WC()->cart->apply_coupon( $code );

		if ( ! $applied ) {
			$message = __( 'The discount code could not be applied.', 'lightpos-point-of-sale-pos-for-woocommerce' );

			if ( function_exists( 'wc_get_notices' ) ) {
				$notices = wc_get_notices( 'error' );
				if ( ! empty( $notices[0]['notice'] ) ) {
					$message = html_entity_decode(
						wp_strip_all_tags( (string) $notices[0]['notice'] ),
						ENT_QUOTES,
						get_bloginfo( 'charset' )
					);
				}
				wc_clear_notices();
			}

			throw new RuntimeException( $message );
		}

		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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

		$name = sanitize_text_field( (string) ( $line['name'] ?? '' ) );
		if ( '' === $name ) {
			$name = 'discount' === $type
				? __( 'Discount', 'lightpos-point-of-sale-pos-for-woocommerce' )
				: __( 'Fee', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		$fees   = $this->get_fee_lines();
		$fees[] = [
			'id'       => wp_generate_uuid4(),
			'name'     => $name,
			'amount'   => $amount,
			'taxable'  => 'fee' === $type ? true : ! empty( $line['taxable'] ),
			'tax_class' => sanitize_text_field( (string) ( $line['tax_class'] ?? '' ) ),
			'type'     => $type,
			'amount_type' => $amount_type,
		];

		WC()->session->set( self::FEES_KEY, $fees );
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
	}

	/**
	 * Add manual shipping line.
	 *
	 * @param array<string,mixed> $line Shipping line.
	 * @return array<string,mixed>
	 */
	public function add_shipping_line( array $line ): array {
		$this->ensure_context();

		$amount = (float) wc_format_decimal( $line['amount'] ?? 0 );
		if ( ! is_finite( $amount ) || $amount < 0 ) {
			throw new InvalidArgumentException( __( 'Shipping amount must be a non-negative number.', 'lightpos-point-of-sale-pos-for-woocommerce' ) );
		}

		$shipping   = $this->get_shipping_lines();
		$shipping[] = [
			'id'           => wp_generate_uuid4(),
			'method_title' => sanitize_text_field( (string) ( $line['method_title'] ?? __( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ) ) ),
			'amount'       => $amount,
			'taxable'      => wc_tax_enabled(),
			'tax_class'    => sanitize_text_field( (string) ( $line['tax_class'] ?? '' ) ),
		];

		WC()->session->set( self::SHIPPING_KEY, $shipping );
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		$this->persist_session();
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
		$currency = strtoupper( sanitize_text_field( $currency ) );

		if ( ! $currency ) {
			throw new InvalidArgumentException(
				__( 'The selected currency could not be activated. Check the CURCY currency configuration and storage method.', 'lightpos-point-of-sale-pos-for-woocommerce' )
			);
		}

		if (
			$this->request_currency !== $currency
			&& strtoupper( $this->currency_manager->get_current_currency() ) !== $currency
			&& ! $this->currency_manager->set_currency( $currency )
		) {
			throw new InvalidArgumentException(
				__( 'The selected currency could not be activated. Check the CURCY currency configuration and storage method.', 'lightpos-point-of-sale-pos-for-woocommerce' )
			);
		}

		$this->request_currency = $currency;
		WC()->session->set( self::CURRENCY_KEY, $currency );
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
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
		WC()->session->set( self::CUSTOM_ITEMS_KEY, [] );
		WC()->session->set( self::BANK_REFERENCE_KEY, '' );
		WC()->session->set( self::CURRENCY_KEY, '' );
		$this->persist_session();
	}

	public function get_custom_items(): array { $this->ensure_context(); $items = WC()->session->get( self::CUSTOM_ITEMS_KEY, [] ); return is_array( $items ) ? $items : []; }

	public function add_custom_item( string $title, string $sku, float $price, string $tax_class ): array {
		$this->ensure_context();
		$title = sanitize_text_field( $title );
		if ( '' === $title || $price < 0 ) { throw new InvalidArgumentException( __( 'Enter a product title and valid price.', 'lightpos-point-of-sale-pos-for-woocommerce' ) ); }
		$items = $this->get_custom_items();
		$items[] = [ 'id' => wp_generate_password( 16, false, false ), 'title' => $title, 'sku' => sanitize_text_field( $sku ), 'price' => (float) wc_format_decimal( $price ), 'quantity' => 1, 'tax_class' => sanitize_key( $tax_class ) ];
		WC()->session->set( self::CUSTOM_ITEMS_KEY, $items );
		$this->calculate_cart_totals();
		$this->persist_session();
		return $this->get_cart_data( false );
	}

	private function get_custom_item_net_total( array $item, WC_Cart $cart ): float { $gross = (float) $item['price'] * (int) $item['quantity']; if ( ! wc_tax_enabled() || $cart->get_customer()->get_is_vat_exempt() ) { return $gross; } $rates = WC_Tax::get_rates( (string) $item['tax_class'], $cart->get_customer() ); return $this->snap_net_to_gross( $gross - array_sum( WC_Tax::calc_tax( $gross, $rates, true ) ), $gross, fn( float $rounded_net ): float => array_sum( WC_Tax::calc_tax( $rounded_net, $rates, false ) ) ); }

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
		$custom_base  = $this->get_custom_items_net_and_tax( $cart );
		$subtotal_ex += $custom_base['net'];

		if ( 'fee' === $type ) {
			if ( 'fixed_incl_tax' !== $amount_type || ! wc_tax_enabled() || $cart->get_customer()->get_is_vat_exempt() ) {
				return $amount;
			}

			$rates = WC_Tax::get_rates( (string) ( $line['tax_class'] ?? '' ), $cart->get_customer() );
			$net   = $amount - array_sum( WC_Tax::calc_tax( $amount, $rates, true ) );

			return $this->snap_net_to_gross( $net, $amount, fn( float $rounded_net ): float => array_sum( WC_Tax::calc_tax( $rounded_net, $rates, false ) ) );
		}

		if ( 'percentage' === $amount_type ) {
			return round( $subtotal_ex * min( 100, $amount ) / 100, wc_get_price_decimals() );
		}

		if ( 'fixed_incl_tax' === $amount_type ) {
			// WooCommerce apportions a negative fee's VAT across the post-coupon
			// product totals and only the positive fees already processed before
			// that discount. POS delivery is added after POS fees, so it is not in
			// WooCommerce's allocation at this point.
			$net = $custom_base['net'];
			$tax = $custom_base['tax'];
			foreach ( $cart->get_cart() as $cart_item ) {
				$base = (float) ( $cart_item['line_total'] ?? 0 );
				$net += $base;
				$product = $cart_item['data'] ?? null;
				if ( $product instanceof WC_Product && $product->is_taxable() ) {
					$tax += array_sum( WC_Tax::calc_tax( $base, WC_Tax::get_rates( $product->get_tax_class(), $cart->get_customer() ), false ) );
				}
			}
			$net += (float) $cart->get_shipping_total();
			if ( wc_tax_enabled() && ! $cart->get_customer()->get_is_vat_exempt() ) {
				$tax += array_sum( WC_Tax::calc_tax( (float) $cart->get_shipping_total(), WC_Tax::get_shipping_tax_rates( null, $cart->get_customer() ), false ) );
			}
			foreach ( $this->get_fee_lines() as $adjustment ) {
				if ( (string) ( $adjustment['id'] ?? '' ) === (string) ( $line['id'] ?? '' ) ) {
					break;
				}
				if ( 'discount' === ( $adjustment['type'] ?? '' ) ) {
					continue;
				}
				$base = $this->get_fee_line_total( $adjustment, $cart );
				$net   += $base;
				if ( wc_tax_enabled() && ! $cart->get_customer()->get_is_vat_exempt() ) {
					$tax += array_sum( WC_Tax::calc_tax( $base, WC_Tax::get_rates( (string) $adjustment['tax_class'], $cart->get_customer() ), false ) );
				}
			}
			$tax_multiplier = max( 1, $net > 0 ? ( $net + $tax ) / $net : 1 );
			$discount_net   = $this->snap_net_to_gross( $amount / $tax_multiplier, $amount, fn( float $rounded_net ): float => $rounded_net * ( $tax_multiplier - 1 ) );

			return min( $subtotal_ex, $discount_net );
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
		$calculated_fees  = $cart->get_fees();
		$calculated_fee   = $calculated_fees[ $line['id'] ] ?? null;
		if ( $calculated_fee ) {
			$effective_amount = abs( (float) $calculated_fee->total );
			$display_amount   = 'fixed_incl_tax' === $amount_type
				? abs( (float) $calculated_fee->total + (float) $calculated_fee->tax )
				: $effective_amount;
		}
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
