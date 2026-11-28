<?php
/**
 * CURCY adapter.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Integrates with CURCY / Woo Multi Currency.
 */
class Minimal_POS_CURCY_Currency_Adapter implements Minimal_POS_Currency_Adapter {

	/**
	 * Whether adapter is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return null !== $this->get_data_instance() && function_exists( 'wmc_get_price' );
	}

	/**
	 * Get currencies.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_currencies(): array {
		if ( ! $this->is_available() ) {
			return [];
		}

		$data = $this->get_data_instance();

		return $data ? $data->get_list_currencies() : [];
	}

	/**
	 * Get current currency.
	 *
	 * @return string
	 */
	public function get_current_currency(): string {
		if ( ! $this->is_available() ) {
			return get_woocommerce_currency();
		}

		$data = $this->get_data_instance();

		return $data ? $data->get_current_currency() : get_woocommerce_currency();
	}

	/**
	 * Set currency.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool {
		$currency = strtoupper( sanitize_text_field( $currency ) );

		if ( ! $this->is_available() ) {
			return false;
		}

		$currencies = $this->get_currencies();

		if ( ! isset( $currencies[ $currency ] ) ) {
			return false;
		}

		$data = $this->get_data_instance();

		if ( ! $data || ! method_exists( $data, 'set_current_currency' ) ) {
			return false;
		}

		$data->set_current_currency( $currency );

		// CURCY stores the selected currency in its configured storage backend
		// (usually a cookie). Confirm the request-level value changed before
		// LightPOS recalculates prices, rather than silently continuing with the
		// previous currency when CURCY rejects or cannot persist the update.
		return strtoupper( (string) $data->get_current_currency() ) === $currency;
	}

	/**
	 * Convert price.
	 *
	 * @param float  $price Price.
	 * @param string $currency Currency code.
	 * @return float
	 */
	public function convert_price( float $price, string $currency ): float {
		if ( ! $this->is_available() ) {
			return $price;
		}

		$converted = (float) wmc_get_price( $price, $currency, false, true );

		if ( $price > 0 && $converted <= 0 ) {
			$converted = $this->convert_price_by_rate( $price, $currency );
		}

		return $converted;
	}

	/**
	 * Get product price.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float
	 */
	public function get_product_price( WC_Product $product, string $currency ): float {
		if ( ! $this->is_available() ) {
			return $this->get_base_product_price( $product );
		}

		if ( $product->is_type( 'variable' ) ) {
			return $this->get_variable_product_price( $product, $currency );
		}

		$fixed_price = $this->get_fixed_product_price( $product, $currency );

		if ( null !== $fixed_price ) {
			return $fixed_price;
		}

		return $this->convert_price( $this->get_base_product_price( $product ), $currency );
	}

	/**
	 * CURCY fixed prices are authoritative for non-base POS currencies.
	 *
	 * Do not silently exchange a base price when the cashier selected another
	 * currency: that would label a base-currency amount with the wrong tender.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return bool
	 */
	public function has_product_price( WC_Product $product, string $currency ): bool {
		$currency      = strtoupper( $currency );
		$base_currency = strtoupper( (string) get_option( 'woocommerce_currency' ) );

		if ( $currency === $base_currency ) {
			return '' !== $product->get_price( 'edit' );
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );

				if ( $variation instanceof WC_Product && $this->has_product_price( $variation, $currency ) ) {
					return true;
				}
			}

			return false;
		}

		return null !== $this->get_fixed_product_price( $product, $currency );
	}

	/**
	 * Get source key.
	 *
	 * @return string
	 */
	public function get_source_key(): string {
		return 'curcy';
	}

	/**
	 * Get variable product minimum price for the requested currency.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float
	 */
	private function get_variable_product_price( WC_Product $product, string $currency ): float {
		$prices = [];

		foreach ( $product->get_visible_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}

			$price = $this->get_product_price( $variation, $currency );

			if ( $price >= 0 ) {
				$prices[] = $price;
			}
		}

		if ( empty( $prices ) ) {
			return $this->convert_price( $this->get_base_product_price( $product ), $currency );
		}

		return min( $prices );
	}

	/**
	 * Get fixed CURCY price from product meta.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float|null
	 */
	private function get_fixed_product_price( WC_Product $product, string $currency ): ?float {
		$data = $this->get_data_instance();

		if ( $data && method_exists( $data, 'check_fixed_price' ) && ! $data->check_fixed_price() ) {
			return null;
		}

		$regular_prices = $this->decode_fixed_price_meta( $product->get_meta( '_regular_price_wmcp', true ) );
		$sale_prices    = $this->decode_fixed_price_meta( $product->get_meta( '_sale_price_wmcp', true ) );

		if ( $product->is_on_sale( 'edit' ) && isset( $sale_prices[ $currency ] ) && (float) $sale_prices[ $currency ] > 0 ) {
			return (float) $sale_prices[ $currency ];
		}

		if ( isset( $regular_prices[ $currency ] ) && (float) $regular_prices[ $currency ] > 0 ) {
			return (float) $regular_prices[ $currency ];
		}

		return null;
	}

	/**
	 * Decode CURCY fixed price JSON meta.
	 *
	 * @param mixed $raw Raw meta value.
	 * @return array<string,float>
	 */
	private function decode_fixed_price_meta( $raw ): array {
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : [];
		}

		if ( function_exists( 'wmc_adjust_fixed_price' ) ) {
			$raw = wmc_adjust_fixed_price( $raw );
		}

		if ( ! is_array( $raw ) ) {
			return [];
		}

		$prices = [];

		foreach ( $raw as $currency => $price ) {
			$currency = strtoupper( sanitize_key( (string) $currency ) );
			$price    = is_scalar( $price ) ? (float) wc_format_decimal( $price ) : 0.0;

			if ( $currency && $price >= 0 ) {
				$prices[ $currency ] = $price;
			}
		}

		return $prices;
	}

	/**
	 * Convert directly from the configured CURCY exchange rate.
	 *
	 * @param float  $price Base price.
	 * @param string $currency Currency code.
	 * @return float
	 */
	private function convert_price_by_rate( float $price, string $currency ): float {
		$currencies = $this->get_currencies();
		$rate       = isset( $currencies[ $currency ]['rate'] ) ? (float) $currencies[ $currency ]['rate'] : 0.0;

		return $rate > 0 ? $price * $rate : $price;
	}

	/**
	 * Get product base price.
	 *
	 * @param WC_Product $product Product object.
	 * @return float
	 */
	private function get_base_product_price( WC_Product $product ): float {
		if ( $product->is_type( 'variable' ) ) {
			return (float) $product->get_variation_price( 'min', false );
		}

		return (float) $product->get_price( 'edit' );
	}

	/**
	 * Get the CURCY data singleton across supported plugin generations.
	 *
	 * Older CURCY releases expose WOOMULTI_CURRENCY_F_Data, while current
	 * releases use WOOMULTI_CURRENCY_Data.
	 *
	 * @return object|null
	 */
	private function get_data_instance(): ?object {
		foreach ( [ 'WOOMULTI_CURRENCY_Data', 'WOOMULTI_CURRENCY_F_Data' ] as $class ) {
			if ( class_exists( $class ) && method_exists( $class, 'get_ins' ) ) {
				return $class::get_ins();
			}
		}

		return null;
	}
}
