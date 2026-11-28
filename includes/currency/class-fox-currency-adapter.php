<?php
/**
 * FOX currency adapter.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight FOX / WOOCS integration placeholder.
 */
class Minimal_POS_FOX_Currency_Adapter implements Minimal_POS_Currency_Adapter {

	/**
	 * Whether adapter is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return class_exists( 'WOOCS' ) || isset( $GLOBALS['WOOCS'] );
	}

	/**
	 * Get currencies.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_currencies(): array {
		$woocs = $GLOBALS['WOOCS'] ?? null;

		if ( ! $this->is_available() || ! is_object( $woocs ) || ! method_exists( $woocs, 'get_currencies' ) ) {
			return [];
		}

		$currencies = $woocs->get_currencies();
		return is_array( $currencies ) ? $currencies : [];
	}

	/**
	 * Get current currency.
	 *
	 * @return string
	 */
	public function get_current_currency(): string {
		$woocs = $GLOBALS['WOOCS'] ?? null;

		if ( ! $this->is_available() || ! is_object( $woocs ) || ! isset( $woocs->current_currency ) ) {
			return get_woocommerce_currency();
		}

		return (string) $woocs->current_currency;
	}

	/**
	 * Set currency.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool {
		$woocs = $GLOBALS['WOOCS'] ?? null;

		if ( ! $this->is_available() || ! is_object( $woocs ) || ! method_exists( $woocs, 'set_currency' ) ) {
			return false;
		}

		$woocs->set_currency( $currency );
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
		$woocs = $GLOBALS['WOOCS'] ?? null;

		if ( ! $this->is_available() || ! is_object( $woocs ) || ! method_exists( $woocs, 'woocs_exchange_value' ) ) {
			return $this->convert_price_by_rate( $price, $currency );
		}

		$current = $this->get_current_currency();

		if ( $current !== $currency && method_exists( $woocs, 'set_currency' ) ) {
			$woocs->set_currency( $currency );
			$converted = (float) $woocs->woocs_exchange_value( $price );
			$woocs->set_currency( $current );
			return $price > 0 && $converted <= 0 ? $this->convert_price_by_rate( $price, $currency ) : $converted;
		}

		$converted = (float) $woocs->woocs_exchange_value( $price );

		return $price > 0 && $converted <= 0 ? $this->convert_price_by_rate( $price, $currency ) : $converted;
	}

	/**
	 * Get product price.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float
	 */
	public function get_product_price( WC_Product $product, string $currency ): float {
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
	 * FOX can resolve either a fixed or converted product price.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return bool
	 */
	public function has_product_price( WC_Product $product, string $currency ): bool {
		unset( $currency );

		return '' !== $product->get_price( 'edit' );
	}

	/**
	 * Get source key.
	 *
	 * @return string
	 */
	public function get_source_key(): string {
		return 'fox';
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
	 * Get fixed FOX/WOOCS product price from common meta formats.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float|null
	 */
	private function get_fixed_product_price( WC_Product $product, string $currency ): ?float {
		$sale_price = $this->get_fixed_meta_price(
			$product,
			$currency,
			[
				'_woocs_sale_price_%s',
				'_sale_price_%s',
				'_sale_price_wocs_%s',
			],
			[
				'_woocs_sale_price',
				'_sale_price_woocs',
			]
		);

		if ( $product->is_on_sale( 'edit' ) && null !== $sale_price ) {
			return $sale_price;
		}

		return $this->get_fixed_meta_price(
			$product,
			$currency,
			[
				'_woocs_regular_price_%s',
				'_regular_price_%s',
				'_regular_price_wocs_%s',
			],
			[
				'_woocs_regular_price',
				'_regular_price_woocs',
			]
		);
	}

	/**
	 * Read a fixed price from scalar or array-like meta.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @param string[]   $scalar_keys Scalar key patterns.
	 * @param string[]   $array_keys Array/JSON keys.
	 * @return float|null
	 */
	private function get_fixed_meta_price( WC_Product $product, string $currency, array $scalar_keys, array $array_keys ): ?float {
		foreach ( $scalar_keys as $pattern ) {
			foreach ( [ $currency, strtolower( $currency ) ] as $currency_key ) {
				$price = $this->normalize_price( $product->get_meta( sprintf( $pattern, $currency_key ), true ) );

				if ( null !== $price ) {
					return $price;
				}
			}
		}

		foreach ( $array_keys as $meta_key ) {
			$prices = $this->decode_price_map( $product->get_meta( $meta_key, true ) );

			if ( isset( $prices[ $currency ] ) && $prices[ $currency ] > 0 ) {
				return $prices[ $currency ];
			}
		}

		return null;
	}

	/**
	 * Decode a currency => price map.
	 *
	 * @param mixed $raw Raw meta value.
	 * @return array<string,float>
	 */
	private function decode_price_map( $raw ): array {
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : maybe_unserialize( $raw );
		}

		if ( ! is_array( $raw ) ) {
			return [];
		}

		$prices = [];

		foreach ( $raw as $currency => $price ) {
			$currency = strtoupper( sanitize_key( (string) $currency ) );
			$price    = $this->normalize_price( $price );

			if ( $currency && null !== $price ) {
				$prices[ $currency ] = $price;
			}
		}

		return $prices;
	}

	/**
	 * Convert directly from FOX/WOOCS currency rate data.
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
	 * Normalize a stored price value.
	 *
	 * @param mixed $price Raw price.
	 * @return float|null
	 */
	private function normalize_price( $price ): ?float {
		if ( '' === $price || null === $price || false === $price ) {
			return null;
		}

		if ( ! is_scalar( $price ) ) {
			return null;
		}

		$price = (float) wc_format_decimal( $price );

		return $price >= 0 ? $price : null;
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
