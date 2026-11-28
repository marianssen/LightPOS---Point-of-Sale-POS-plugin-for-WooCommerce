<?php
/**
 * POS tax location.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Taxes every LightPOS sale at the shop's address.
 *
 * A POS sale is handed over at the counter, so VAT is due where the shop is,
 * whoever the customer is. WooCommerce would otherwise tax the cart from the
 * cashier's WooCommerce customer session ("Calculate tax based on" = shipping or
 * billing address). That session is shared with the storefront for the same
 * logged-in user and can carry any country, which makes POS VAT depend on state
 * the cashier cannot see. Within LightPOS requests the taxable address is
 * therefore always the store base address from WooCommerce > Settings > General.
 *
 * Developers can override the location per request with the
 * `lightpos_tax_location` filter (for example a POS sale shipped abroad).
 */
class Minimal_POS_Tax_Location {

	/**
	 * Whether the current request is a LightPOS REST request.
	 *
	 * @var bool
	 */
	private static bool $is_pos_rest_request = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		// Runs before any route callback, so cart totals calculated inside a POS
		// endpoint already see the POS context.
		add_filter( 'rest_pre_dispatch', [ __CLASS__, 'detect_pos_rest_request' ], 0, 3 );
		add_filter( 'woocommerce_customer_taxable_address', [ __CLASS__, 'filter_taxable_address' ], PHP_INT_MAX, 2 );
	}

	/**
	 * Flag LightPOS REST requests.
	 *
	 * @param mixed           $result  Response to replace the requested version with.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request.
	 * @return mixed Unchanged result.
	 */
	public static function detect_pos_rest_request( $result, $server, $request ) {
		if ( $request instanceof WP_REST_Request && 0 === strpos( $request->get_route(), '/minimal-pos/v1/' ) ) {
			self::$is_pos_rest_request = true;
		}

		return $result;
	}

	/**
	 * Whether WooCommerce tax is being calculated for LightPOS.
	 *
	 * Covers the POS REST endpoints (cart, checkout, customer selection) and the
	 * server-rendered POS screen.
	 *
	 * @return bool
	 */
	public static function is_pos_context(): bool {
		if ( self::$is_pos_rest_request ) {
			return true;
		}

		return did_action( 'parse_query' ) > 0 && (bool) get_query_var( Minimal_POS_Router::QUERY_VAR );
	}

	/**
	 * The shop's base address as a WooCommerce taxable address.
	 *
	 * @return array{0:string,1:string,2:string,3:string} Country, state, postcode, city.
	 */
	public static function get_base_location(): array {
		$countries = WC()->countries;

		return [
			(string) $countries->get_base_country(),
			(string) $countries->get_base_state(),
			(string) $countries->get_base_postcode(),
			(string) $countries->get_base_city(),
		];
	}

	/**
	 * Replace the customer's taxable address with the POS tax location.
	 *
	 * @param mixed       $address  Taxable address: [country, state, postcode, city].
	 * @param WC_Customer $customer Customer the address belongs to.
	 * @return mixed
	 */
	public static function filter_taxable_address( $address, $customer = null ) {
		if ( ! self::is_pos_context() || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $address;
		}

		$base = self::get_base_location();

		/**
		 * Filters the address LightPOS sales are taxed at.
		 *
		 * Defaults to the store base address. Return a different location only for
		 * sales whose VAT is legitimately due elsewhere, such as goods shipped to
		 * another country from the POS.
		 *
		 * @since 0.1.51
		 *
		 * @param array{0:string,1:string,2:string,3:string} $location Country, state, postcode, city (store base address).
		 * @param array                                      $address  The address WooCommerce would have used (customer session).
		 * @param WC_Customer|null                           $customer Customer being taxed.
		 */
		$location = apply_filters( 'lightpos_tax_location', $base, is_array( $address ) ? $address : [], $customer );

		if ( ! is_array( $location ) || empty( $location[0] ) || ! is_string( $location[0] ) ) {
			// A broken override must not silently untax the sale.
			return $base;
		}

		return [
			strtoupper( (string) $location[0] ),
			strtoupper( (string) ( $location[1] ?? '' ) ),
			(string) ( $location[2] ?? '' ),
			(string) ( $location[3] ?? '' ),
		];
	}
}
