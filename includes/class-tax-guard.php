<?php
/**
 * POS VAT guard.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a POS sale cannot be given correct VAT.
 */
class Minimal_POS_Tax_Guard_Exception extends RuntimeException {

	/**
	 * Names of the affected lines.
	 *
	 * @var string[]
	 */
	private array $item_names;

	/**
	 * Constructor.
	 *
	 * @param string   $message    Cashier-facing message.
	 * @param string[] $item_names Affected line names.
	 */
	public function __construct( string $message, array $item_names ) {
		parent::__construct( $message );
		$this->item_names = $item_names;
	}

	/**
	 * Names of the affected lines.
	 *
	 * @return string[]
	 */
	public function get_item_names(): array {
		return $this->item_names;
	}
}

/**
 * Refuses to complete a POS sale whose taxable lines have no VAT.
 *
 * Runs after the cart totals are calculated and before the order, EET
 * submission, invoice, stock movement or emails exist. Checked lines:
 *
 * - products and custom items: a taxable line with a positive price must have
 *   a VAT rate for the POS tax location (a configured 0% rate counts);
 * - manual delivery and fees: a taxable line with a positive price must carry
 *   VAT whenever a non-zero rate exists for its tax class;
 * - discounts (negative fees, POS coupons): when the sale carries VAT, a
 *   taxable discount must reduce VAT too.
 *
 * Products with tax status "none" and fees/discounts the cashier marked as not
 * taxable are not checked. Nothing is checked when taxes are disabled in
 * WooCommerce.
 *
 * When a problem is found the guard first tries to recover in the same
 * request (clears WooCommerce's tax-rate cache, clears a VAT exemption a
 * storefront plugin may have left on the cashier's session, recalculates). Only
 * if VAT is still missing is the sale refused; every refusal is logged to
 * WooCommerce > Status > Logs (source "lightpos-tax-guard") and emailed.
 */
class Minimal_POS_Tax_Guard {

	public const LOG_SOURCE = 'lightpos-tax-guard';

	private const CUSTOM_ITEM_FEE_PREFIX = 'minimal-pos-custom-';

	/**
	 * Ensure every taxable line of the current cart has VAT.
	 *
	 * @param Minimal_POS_Cart_Service $cart_service Cart service.
	 * @throws Minimal_POS_Tax_Guard_Exception When VAT cannot be calculated.
	 * @return void
	 */
	public static function verify_cart( Minimal_POS_Cart_Service $cart_service ): void {
		if ( ! wc_tax_enabled() ) {
			return;
		}

		/**
		 * Whether LightPOS refuses sales whose taxable lines have no VAT.
		 *
		 * @since 0.1.50
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'lightpos_tax_guard_enabled', true ) ) {
			return;
		}

		$problems = self::find_problems( $cart_service );
		if ( ! $problems ) {
			return;
		}

		$first_attempt = self::collect_diagnostics( $cart_service, $problems );
		$recovery      = self::recover( $cart_service );
		$problems      = self::find_problems( $cart_service );

		if ( ! $problems ) {
			// Recovered: the sale continues with correct VAT. Keep a record so a
			// recurring cause is still visible.
			wc_get_logger()->warning(
				__( 'U prodeje v pokladně chybělo DPH; automatický přepočet ho opravil a prodej pokračoval.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				[
					'source'        => self::LOG_SOURCE,
					'recovery'      => $recovery,
					'first_attempt' => $first_attempt,
				]
			);
			return;
		}

		$context = [
			'source'         => self::LOG_SOURCE,
			'first_attempt'  => $first_attempt,
			'recovery'       => $recovery,
			'after_recovery' => self::collect_diagnostics( $cart_service, $problems ),
		];

		wc_get_logger()->critical(
			__( 'Prodej v pokladně byl zablokován: nepodařilo se spočítat DPH.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			$context
		);
		self::send_alert( $context );

		throw new Minimal_POS_Tax_Guard_Exception(
			__( 'Prodej nebyl dokončen: nepodařilo se spočítat DPH.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			array_values( array_unique( wp_list_pluck( $problems, 'name' ) ) )
		);
	}

	/**
	 * Find cart lines that should carry VAT but have none.
	 *
	 * @param Minimal_POS_Cart_Service $cart_service Cart service.
	 * @return array<int,array<string,mixed>>
	 */
	private static function find_problems( Minimal_POS_Cart_Service $cart_service ): array {
		$cart     = WC()->cart;
		$customer = $cart->get_customer();
		$problems = [];
		$sale_vat = 0.0;

		if ( $customer && $customer->get_is_vat_exempt() ) {
			$problems[] = [
				'type'   => 'vat_exempt',
				'name'   => __( 'Celý prodej (zákazník je označen jako osvobozený od DPH)', 'lightpos-point-of-sale-pos-for-woocommerce' ),
				'reason' => 'customer_vat_exempt',
			];
		}

		// Products (WooCommerce coupons are already part of these line totals).
		foreach ( $cart->get_cart() as $key => $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof WC_Product || ! $product->is_taxable() ) {
				continue;
			}

			$sale_vat += (float) ( $cart_item['line_tax'] ?? 0 );

			$gross = (float) ( $cart_item['line_total'] ?? 0 ) + (float) ( $cart_item['line_tax'] ?? 0 );
			if ( $gross <= 0 ) {
				continue;
			}

			$tax_class = (string) $product->get_tax_class();
			$rates     = WC_Tax::get_rates( $tax_class, $customer );
			$tax_data  = isset( $cart_item['line_tax_data']['total'] ) && is_array( $cart_item['line_tax_data']['total'] ) ? $cart_item['line_tax_data']['total'] : [];

			$reason = '';
			if ( ! $rates ) {
				$reason = 'no_rate_for_location';
			} elseif ( ! $tax_data && self::rates_total_percent( $rates ) > 0 ) {
				$reason = 'rate_found_but_not_applied';
			}

			if ( $reason ) {
				$problems[] = [
					'type'         => 'product',
					'key'          => (string) $key,
					'name'         => $product->get_name(),
					'product_id'   => (int) $product->get_id(),
					'variation_id' => (int) ( $cart_item['variation_id'] ?? 0 ),
					'tax_class'    => $tax_class,
					'reason'       => $reason,
				];
			}
		}

		// Custom items (carried as cart fees; written to the order as product lines).
		foreach ( $cart_service->get_custom_items() as $custom_item ) {
			$price = (float) ( $custom_item['price'] ?? 0 ) * max( 1, (int) ( $custom_item['quantity'] ?? 1 ) );
			if ( $price <= 0 ) {
				continue;
			}

			$tax_class = (string) ( $custom_item['tax_class'] ?? '' );
			if ( ! WC_Tax::get_rates( $tax_class, $customer ) ) {
				$problems[] = [
					'type'      => 'custom_item',
					'name'      => (string) ( $custom_item['title'] ?? '' ),
					'tax_class' => $tax_class,
					'reason'    => 'no_rate_for_location',
				];
			}
		}

		// Delivery, fees and discounts (cart fees).
		$shipping_ids = array_column( $cart_service->get_shipping_lines(), 'id' );
		$discounts    = [];

		foreach ( $cart->get_fees() as $fee_key => $fee ) {
			$fee_vat = self::fee_tax( $fee );

			if ( 0 === strpos( (string) $fee_key, self::CUSTOM_ITEM_FEE_PREFIX ) ) {
				$sale_vat += $fee_vat;
				continue;
			}

			if ( empty( $fee->taxable ) ) {
				continue;
			}

			$total = (float) ( $fee->total ?? 0 );
			if ( $total > 0 ) {
				$sale_vat += $fee_vat;

				$tax_class = (string) ( $fee->tax_class ?? '' );
				$rates     = WC_Tax::get_rates( $tax_class, $customer );

				$reason = '';
				if ( ! $rates ) {
					$reason = 'no_rate_for_location';
				} elseif ( $fee_vat <= 0 && self::rates_total_percent( $rates ) > 0 ) {
					$reason = 'fee_without_vat';
				}

				if ( $reason ) {
					$problems[] = [
						'type'      => in_array( $fee_key, $shipping_ids, true ) ? 'delivery' : 'fee',
						'key'       => (string) $fee_key,
						'name'      => (string) ( $fee->name ?? '' ),
						'tax_class' => $tax_class,
						'reason'    => $reason,
					];
				}
			} elseif ( $total < 0 ) {
				$discounts[ (string) $fee_key ] = [ $fee, $fee_vat ];
			}
		}

		// A discount lowers the taxable amount, so when the sale carries VAT the
		// discount must reduce VAT as well.
		if ( $sale_vat > 0 ) {
			foreach ( $discounts as $fee_key => [ $fee, $fee_vat ] ) {
				if ( $fee_vat >= 0 ) {
					$problems[] = [
						'type'   => 'discount',
						'key'    => $fee_key,
						'name'   => (string) ( $fee->name ?? '' ),
						'reason' => 'discount_without_vat',
					];
				}
			}
		}

		return $problems;
	}

	/**
	 * VAT carried by a cart fee.
	 *
	 * @param object $fee Cart fee.
	 * @return float
	 */
	private static function fee_tax( $fee ): float {
		if ( isset( $fee->tax_data ) && is_array( $fee->tax_data ) && $fee->tax_data ) {
			return (float) array_sum( $fee->tax_data );
		}

		return (float) ( $fee->tax ?? 0 );
	}

	/**
	 * Try to obtain correct VAT within the same request.
	 *
	 * @param Minimal_POS_Cart_Service $cart_service Cart service.
	 * @return array<int,string> What was done.
	 */
	private static function recover( Minimal_POS_Cart_Service $cart_service ): array {
		$done = [];

		// Rate lookups are cached per request (and in a persistent object cache,
		// if the host has one). A lookup that failed must not be reused.
		WC_Cache_Helper::invalidate_cache_group( 'taxes' );
		$done[] = 'tax_cache_invalidated';

		// A counter sale is always taxed at the shop. A VAT exemption left on the
		// cashier's WooCommerce session by the storefront does not apply here.
		$customer = WC()->cart->get_customer();
		if ( $customer && $customer->get_is_vat_exempt() ) {
			$customer->set_is_vat_exempt( false );
			$done[] = 'vat_exemption_cleared';
		}

		$cart_service->calculate_cart_totals();
		$done[] = 'cart_recalculated';

		return $done;
	}

	/**
	 * Everything needed to tell why VAT was missing.
	 *
	 * @param Minimal_POS_Cart_Service        $cart_service Cart service.
	 * @param array<int,array<string,mixed>> $problems     Problem lines.
	 * @return array<string,mixed>
	 */
	private static function collect_diagnostics( Minimal_POS_Cart_Service $cart_service, array $problems ): array {
		global $wpdb;

		$customer = WC()->cart->get_customer();
		$session  = [];
		if ( $customer ) {
			// The address WooCommerce would use without the POS tax location.
			remove_filter( 'woocommerce_customer_taxable_address', [ 'Minimal_POS_Tax_Location', 'filter_taxable_address' ], PHP_INT_MAX );
			$session = $customer->get_taxable_address();
			add_filter( 'woocommerce_customer_taxable_address', [ 'Minimal_POS_Tax_Location', 'filter_taxable_address' ], PHP_INT_MAX, 2 );
		}

		$lines = [];
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$lines[] = [
				'key'           => (string) $key,
				'name'          => $product->get_name(),
				'product_id'    => (int) $product->get_id(),
				'variation_id'  => (int) ( $cart_item['variation_id'] ?? 0 ),
				'tax_status'    => $product->get_tax_status(),
				'tax_class'     => $product->get_tax_class(),
				'is_taxable'    => $product->is_taxable(),
				'price'         => $product->get_price(),
				'quantity'      => $cart_item['quantity'] ?? null,
				'line_total'    => $cart_item['line_total'] ?? null,
				'line_tax'      => $cart_item['line_tax'] ?? null,
				'line_tax_data' => $cart_item['line_tax_data'] ?? null,
				'rates_found'   => $customer ? WC_Tax::get_rates( (string) $product->get_tax_class(), $customer ) : null,
			];
		}

		$fees = [];
		foreach ( WC()->cart->get_fees() as $fee_key => $fee ) {
			$fees[] = [
				'key'         => (string) $fee_key,
				'name'        => $fee->name ?? null,
				'taxable'     => $fee->taxable ?? null,
				'tax_class'   => $fee->tax_class ?? null,
				'amount'      => $fee->amount ?? null,
				'total'       => $fee->total ?? null,
				'tax'         => $fee->tax ?? null,
				'tax_data'    => $fee->tax_data ?? null,
				'rates_found' => $customer ? WC_Tax::get_rates( (string) ( $fee->tax_class ?? '' ), $customer ) : null,
			];
		}

		$base = Minimal_POS_Tax_Location::get_base_location();

		return [
			'time'                => gmdate( 'c' ),
			'problems'            => $problems,
			'lines'               => $lines,
			'fees'                => $fees,
			'custom_items'        => $cart_service->get_custom_items(),
			'shipping_lines'      => $cart_service->get_shipping_lines(),
			'pos_tax_location'    => $customer ? $customer->get_taxable_address() : null,
			'session_tax_address' => $session,
			'store_base_location' => $base,
			'customer_id'         => $customer ? $customer->get_id() : null,
			'customer_vat_exempt' => $customer ? $customer->get_is_vat_exempt() : null,
			'settings'            => [
				'calc_taxes'                      => get_option( 'woocommerce_calc_taxes' ),
				'prices_include_tax'              => get_option( 'woocommerce_prices_include_tax' ),
				'tax_based_on'                    => get_option( 'woocommerce_tax_based_on' ),
				'tax_round_at_subtotal'           => get_option( 'woocommerce_tax_round_at_subtotal' ),
				'adjust_non_base_location_prices' => apply_filters( 'woocommerce_adjust_non_base_location_prices', true ),
			],
			'rates_in_database_for_base_country' => $wpdb->get_results(
				$wpdb->prepare(
					"SELECT tax_rate_id, tax_rate, tax_rate_class, tax_rate_name FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_country = %s",
					$base[0]
				),
				ARRAY_A
			),
			'last_db_error'       => $wpdb->last_error,
			'cashier'             => [
				'id'   => get_current_user_id(),
				'name' => wp_get_current_user()->display_name,
			],
			'versions'            => [
				'lightpos'    => defined( 'MINIMAL_POS_VERSION' ) ? MINIMAL_POS_VERSION : null,
				'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'php'         => PHP_VERSION,
			],
			'site'                => home_url( '/' ),
		];
	}

	/**
	 * Email the refusal to the configured recipients.
	 *
	 * At most one email per cause every 10 minutes, so repeated retries of the
	 * same sale do not flood the inbox (each retry is still logged).
	 *
	 * @param array<string,mixed> $context Log context.
	 * @return void
	 */
	private static function send_alert( array $context ): void {
		/**
		 * Filters who is emailed when a POS sale is refused for missing VAT.
		 *
		 * @since 0.1.50
		 *
		 * @param string[] $recipients Email addresses. Defaults to the site admin email.
		 */
		$recipients = array_filter( (array) apply_filters( 'lightpos_tax_guard_alert_recipients', [ get_option( 'admin_email' ) ] ), 'is_email' );
		if ( ! $recipients ) {
			return;
		}

		$problems = $context['after_recovery']['problems'] ?? [];
		$throttle = 'lightpos_tax_guard_mail_' . md5( (string) wp_json_encode( [ wp_list_pluck( $problems, 'reason' ), wp_list_pluck( $problems, 'name' ) ] ) );
		if ( get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, 10 * MINUTE_IN_SECONDS );

		$names = implode( ', ', array_unique( wp_list_pluck( $problems, 'name' ) ) );

		$subject = sprintf(
			/* translators: %s: site name. */
			__( '[%s] Pokladna: prodej zablokován – nepodařilo se spočítat DPH', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES )
		);

		$paragraphs = [
			__( 'Pokladna LightPOS odmítla dokončit prodej, protože u zdanitelné položky chybí DPH.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			__( 'Nic nebylo zaznamenáno (objednávka, EET, faktura, pohyb skladu, e-maily). Košík zůstal pokladní uložený.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			/* translators: %s: comma-separated item names. */
			sprintf( __( 'Položky: %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), $names ),
			/* translators: %s: cashier name. */
			sprintf( __( 'Pokladní: %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), (string) ( $context['after_recovery']['cashier']['name'] ?? '' ) ),
			/* translators: %s: time in UTC. */
			sprintf( __( 'Čas (UTC): %s', 'lightpos-point-of-sale-pos-for-woocommerce' ), (string) ( $context['after_recovery']['time'] ?? '' ) ),
			__( 'Automatický přepočet DPH nepomohl.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			__( 'Zkontrolujte nastavení DPH: pro zemi obchodu (WooCommerce → Nastavení → Obecné) musí ve WooCommerce → Nastavení → Daň existovat sazba DPH pro každou daňovou třídu prodávaných položek. Sazbu doplňte, nebo – pokud obchod DPH neuplatňuje – daně ve WooCommerce → Nastavení → Obecné vypněte.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
			/* translators: %s: log source name. */
			sprintf( __( 'Záznam je také ve WooCommerce → Stav → Protokoly, zdroj „%s“.', 'lightpos-point-of-sale-pos-for-woocommerce' ), self::LOG_SOURCE ),
			__( 'Diagnostika:', 'lightpos-point-of-sale-pos-for-woocommerce' ) . "\n" . wp_json_encode( $context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		];

		wp_mail( $recipients, $subject, implode( "\n\n", $paragraphs ) );
	}

	/**
	 * Sum of the rate percentages.
	 *
	 * @param array<int|string,array<string,mixed>> $rates Rates.
	 * @return float
	 */
	private static function rates_total_percent( array $rates ): float {
		return (float) array_sum( array_map( static fn( $rate ) => (float) ( $rate['rate'] ?? 0 ), $rates ) );
	}
}
