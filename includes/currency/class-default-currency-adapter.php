<?php
/**
 * Default currency adapter.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uses WooCommerce base currency only.
 */
class Minimal_POS_Default_Currency_Adapter implements Minimal_POS_Currency_Adapter {

	/**
	 * Whether adapter is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Get currencies.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_currencies(): array {
		$currency = get_woocommerce_currency();

		return [
			$currency => [
				'code' => $currency,
				'rate' => 1.0,
			],
		];
	}

	/**
	 * Get current currency.
	 *
	 * @return string
	 */
	public function get_current_currency(): string {
		return get_woocommerce_currency();
	}

	/**
	 * Set current currency.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool {
		unset( $currency );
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
		unset( $currency );
		return $price;
	}

	/**
	 * Get product price.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float
	 */
	public function get_product_price( WC_Product $product, string $currency ): float {
		unset( $currency );

		if ( $product->is_type( 'variable' ) ) {
			return (float) $product->get_variation_price( 'min', false );
		}

		return (float) $product->get_price( 'edit' );
	}

	/**
	 * Whether product has a base WooCommerce price.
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
		return 'default';
	}
}
