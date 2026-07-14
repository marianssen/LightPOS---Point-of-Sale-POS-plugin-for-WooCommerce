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
		return class_exists( 'WOOMULTI_CURRENCY_F_Data' ) && function_exists( 'wmc_get_price' );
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

		return WOOMULTI_CURRENCY_F_Data::get_ins()->get_list_currencies();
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

		return WOOMULTI_CURRENCY_F_Data::get_ins()->get_current_currency();
	}

	/**
	 * Set currency.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		$currencies = $this->get_currencies();

		if ( ! isset( $currencies[ $currency ] ) ) {
			return false;
		}

		WOOMULTI_CURRENCY_F_Data::get_ins()->set_current_currency( $currency );
		return true;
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
		if ( method_exists( WOOMULTI_CURRENCY_F_Data::get_ins(), 'check_fixed_price' ) && ! WOOMULTI_CURRENCY_F_Data::get_ins()->check_fixed_price() ) {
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
}
