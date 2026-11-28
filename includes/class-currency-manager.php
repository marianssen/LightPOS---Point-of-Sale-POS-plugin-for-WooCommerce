<?php
/**
 * Currency manager.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves and uses active currency integration.
 */
class Minimal_POS_Currency_Manager {

	/**
	 * Settings.
	 *
	 * @var Minimal_POS_Settings
	 */
	private Minimal_POS_Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Settings $settings Settings.
	 */
	public function __construct( Minimal_POS_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Get active adapter.
	 *
	 * @return Minimal_POS_Currency_Adapter
	 */
	public function get_adapter(): Minimal_POS_Currency_Adapter {
		$preference = (string) $this->settings->get( 'currency_adapter' );
		$adapters   = [
			'default' => new Minimal_POS_Default_Currency_Adapter(),
			'curcy'   => new Minimal_POS_CURCY_Currency_Adapter(),
			'fox'     => new Minimal_POS_FOX_Currency_Adapter(),
		];

		if ( 'auto' !== $preference && isset( $adapters[ $preference ] ) && $adapters[ $preference ]->is_available() ) {
			return $adapters[ $preference ];
		}

		foreach ( [ 'fox', 'curcy', 'default' ] as $key ) {
			if ( $adapters[ $key ]->is_available() ) {
				return $adapters[ $key ];
			}
		}

		return $adapters['default'];
	}

	/**
	 * Get currencies.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_available_currencies(): array {
		return $this->get_adapter()->get_currencies();
	}

	/**
	 * Get current currency.
	 *
	 * @return string
	 */
	public function get_current_currency(): string {
		return $this->get_adapter()->get_current_currency();
	}

	/**
	 * Set current currency.
	 *
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public function set_currency( string $currency ): bool {
		return $this->get_adapter()->set_currency( $currency );
	}

	/**
	 * Apply POS default currency when possible.
	 *
	 * @return void
	 */
	public function maybe_apply_default_currency(): void {
		$default_currency = strtoupper( (string) $this->settings->get( 'default_currency' ) );
		$currencies       = $this->get_available_currencies();

		if ( $default_currency && isset( $currencies[ $default_currency ] ) ) {
			$this->set_currency( $default_currency );
		}
	}

	/**
	 * Convert a price.
	 *
	 * @param float       $price Price in store base currency.
	 * @param string|null $currency Optional currency code.
	 * @return float
	 */
	public function convert_price( float $price, ?string $currency = null ): float {
		$currency = $currency ? $currency : $this->get_current_currency();

		return $this->get_adapter()->convert_price( $price, $currency );
	}

	/**
	 * Get product price in the active POS currency.
	 *
	 * @param WC_Product  $product Product object.
	 * @param string|null $currency Optional currency code.
	 * @return float
	 */
	public function get_product_price( WC_Product $product, ?string $currency = null ): float {
		$currency = $currency ? $currency : $this->get_current_currency();

		return $this->get_adapter()->get_product_price( $product, $currency );
	}

	/**
	 * Whether a product can be sold in the active POS currency.
	 *
	 * @param WC_Product  $product Product object.
	 * @param string|null $currency Optional currency code.
	 * @return bool
	 */
	public function has_product_price( WC_Product $product, ?string $currency = null ): bool {
		$currency = $currency ? $currency : $this->get_current_currency();

		return $this->get_adapter()->has_product_price( $product, $currency );
	}

	/**
	 * Format a price.
	 *
	 * @param float       $price Price in store base currency.
	 * @param string|null $currency Currency code.
	 * @return string
	 */
	public function format_price( float $price, ?string $currency = null ): string {
		$currency  = $currency ? $currency : $this->get_current_currency();
		$converted = $this->convert_price( $price, $currency );

		return wc_price(
			$converted,
			[
				'currency' => $currency,
			]
		);
	}

	/**
	 * Format product price in the active POS currency.
	 *
	 * @param WC_Product  $product Product object.
	 * @param string|null $currency Optional currency code.
	 * @return string
	 */
	public function format_product_price( WC_Product $product, ?string $currency = null ): string {
		$currency = $currency ? $currency : $this->get_current_currency();

		return wc_price(
			$this->get_product_price( $product, $currency ),
			[
				'currency' => $currency,
			]
		);
	}

	/**
	 * Get source key.
	 *
	 * @return string
	 */
	public function get_source_key(): string {
		return $this->get_adapter()->get_source_key();
	}
}
