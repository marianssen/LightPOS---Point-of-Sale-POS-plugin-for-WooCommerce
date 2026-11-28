<?php
/**
 * Currency adapter interface.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Currency adapter contract.
 */
interface Minimal_POS_Currency_Adapter {

	/**
	 * Whether adapter is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Get supported currencies.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_currencies(): array;

	/**
	 * Get current currency code.
	 *
	 * @return string
	 */
	public function get_current_currency(): string;

	/**
	 * Set currency code.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool;

	/**
	 * Convert price into a currency.
	 *
	 * @param float  $price Price.
	 * @param string $currency Currency code.
	 * @return float
	 */
	public function convert_price( float $price, string $currency ): float;

	/**
	 * Resolve a product price in a currency.
	 *
	 * Implementations should prefer product/variation fixed currency prices when
	 * available, then fall back to exchange-rate conversion.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return float
	 */
	public function get_product_price( WC_Product $product, string $currency ): float;

	/**
	 * Whether the product has a sellable price in a currency.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $currency Currency code.
	 * @return bool
	 */
	public function has_product_price( WC_Product $product, string $currency ): bool;

	/**
	 * Get adapter source key.
	 *
	 * @return string
	 */
	public function get_source_key(): string;
}
