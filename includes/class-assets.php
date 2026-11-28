<?php
/**
 * Asset registration.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueue frontend and admin assets.
 */
class Minimal_POS_Assets {

	/**
	 * Router.
	 *
	 * @var Minimal_POS_Router
	 */
	private Minimal_POS_Router $router;

	/**
	 * Constructor.
	 *
	 * @param Minimal_POS_Router $router Router.
	 */
	public function __construct( Minimal_POS_Router $router ) {
		$this->router = $router;
	}

	/**
	 * Build a cache-busting asset version tied to both plugin release and file contents.
	 *
	 * A content hash remains reliable when a deployment preserves file timestamps,
	 * which is common with release archives and can otherwise leave browsers using
	 * a previous POS script or stylesheet.
	 *
	 * @param string $relative_path Path relative to the plugin root.
	 * @return string
	 */
	private function get_asset_version( string $relative_path ): string {
		$path = MINIMAL_POS_PATH . ltrim( $relative_path, '/' );

		if ( is_readable( $path ) ) {
			$hash = md5_file( $path );

			if ( false !== $hash ) {
				return MINIMAL_POS_VERSION . '.' . substr( $hash, 0, 12 );
			}
		}

		return MINIMAL_POS_VERSION;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'dequeue_pos_conflicting_styles' ], 100 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_pos_assets' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
	}

	/**
	 * Remove conflicting theme styles on the POS route.
	 *
	 * @return void
	 */
	public function dequeue_pos_conflicting_styles(): void {
		if ( ! $this->router->is_pos_request() ) {
			return;
		}

		wp_dequeue_style( 'kceditions' );
		wp_deregister_style( 'kceditions' );
	}

	/**
	 * Enqueue POS assets.
	 *
	 * @return void
	 */
	public function enqueue_pos_assets(): void {
		if ( ! $this->router->is_pos_request() ) {
			return;
		}

		wp_enqueue_style(
			'minimal-pos',
			MINIMAL_POS_URL . 'assets/css/pos.css',
			[],
			$this->get_asset_version( 'assets/css/pos.css' )
		);

		wp_enqueue_script(
			'minimal-pos-qrcode',
			MINIMAL_POS_URL . 'assets/js/vendor/qrcode-generator.js',
			[],
			$this->get_asset_version( 'assets/js/vendor/qrcode-generator.js' ),
			true
		);

		wp_enqueue_script(
			'minimal-pos-app',
			MINIMAL_POS_URL . 'assets/js/pos.js',
			[ 'minimal-pos-qrcode' ],
			$this->get_asset_version( 'assets/js/pos.js' ),
			true
		);

		// The frontend modules read one shared config object so template overrides
		// can keep markup simple and stay independent from script internals.
		$settings = get_option( 'minimal_pos_settings', [] );
		$slug     = 'pos';

		if ( is_array( $settings ) && ! empty( $settings['slug'] ) ) {
			$slug = sanitize_title( (string) $settings['slug'] );
		}
		$qr_recipient = trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( get_bloginfo( 'name' ) ) ) );

		wp_add_inline_script(
			'minimal-pos-app',
			'window.MinimalPOSConfig = ' . wp_json_encode(
					( function () use ( $slug, $settings, $qr_recipient ) {
					$config = [
					'restUrl'   => esc_url_raw( rest_url( 'minimal-pos/v1/' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'posUrl'    => home_url( '/' . trim( $slug, '/' ) . '/' ),
							'qrPayments' => [ 'enabled' => 'yes' === ( $settings['qr_payments_enabled'] ?? 'no' ), 'czkAccount' => (string) ( $settings['qr_czk_account'] ?? '' ), 'iban' => (string) ( $settings['qr_iban'] ?? '' ), 'swift' => (string) ( $settings['qr_swift'] ?? '' ), 'recipient' => $qr_recipient ],
					'i18n'      => [
						'loading'                => __( 'Loading…', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noProductsFound'        => __( 'No products found. Try changing your search or filters.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is the number of products currently shown. */
						'productCountOne'        => _n( '%s product', '%s products', 1, 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is the number of products currently shown. */
						'productCountFew'        => _n( '%s product', '%s products', 2, 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is the number of products currently shown. */
						'productCountMany'       => _n( '%s product', '%s products', 5, 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cartUpdated'            => __( 'Cart updated.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cancelSaleConfirm'      => __( 'Cancel the current sale and clear the cart?', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'saleCancelled'          => __( 'Sale cancelled.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a coupon code. */
						'couponApplied'          => __( 'Coupon %s applied.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerSelected'       => __( 'Customer selected.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerSaved'          => __( 'Customer saved.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerSavedAndSelected' => __( 'Zákazník uložen a vybrán.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'saveCustomer'           => __( 'Save customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'saveAndSelectCustomer'  => __( 'Uložit a vybrat zákazníka', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoiceSent'            => __( 'Invoice sent.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'changeDue'              => __( 'K vrácení', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'amountStillDue'         => __( 'Zbývá doplatit', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'requestFailed'          => __( 'Request failed.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'somethingWentWrong'     => __( 'Something went wrong.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardTitle'          => __( 'Prodej nebyl dokončen – nepodařilo se spočítat DPH', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardItems'          => __( 'Týká se položek:', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardNothingSaved'   => __( 'Nic nebylo zaznamenáno – žádná objednávka, EET, faktura ani pohyb skladu. Košík zůstal beze změny.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardStepRetry'      => __( 'Klikněte na „Přepočítat DPH a zaznamenat platbu“.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardStepReload'     => __( 'Pokud se prodej znovu nedokončí, obnovte stránku pokladny (košík zůstane uložený), znovu otevřete platbu a zaznamenejte ji.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardStepSettings'   => __( 'Pokud ani to nepomůže, zkontrolujte nastavení DPH (nebo o to požádejte správce): pro zemi obchodu (WooCommerce → Nastavení → Obecné) musí ve WooCommerce → Nastavení → Daň existovat sazba DPH pro každou daňovou třídu prodávaných položek. Sazbu doplňte, nebo – pokud obchod DPH neuplatňuje – daně ve WooCommerce → Nastavení → Obecné vypněte.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardStepAdmin'      => __( 'Dokud prodej nelze dokončit, nezaznamenávejte ho jiným způsobem. Správce už dostal e-mail s podrobnostmi; prodej dokončíte, jakmile bude nastavení opravené.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'taxGuardRetry'          => __( 'Přepočítat DPH a zaznamenat platbu', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'chooseOptions'          => __( 'Choose options', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'variantOptions'         => __( 'Variants', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a product name. */
						'chooseOptionsFor'       => __( 'Choose options for %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'add'                    => __( 'Add', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a product name. */
						'addProductToCart'       => __( 'Add %s to cart', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cartEmpty'              => __( 'Cart is empty.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is the number of items in the cart. */
						'cartItemsCount'         => __( 'Items in cart: %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeItem'             => __( 'Remove item', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a product name. */
						'removeProduct'          => __( 'Remove %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a product name. */
						'decreaseQuantityFor'    => __( 'Decrease quantity for %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: The first %s is a product name and the second %s is its current cart quantity. */
						'currentQuantityFor'     => __( 'Current quantity for %s: %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a product name. */
						'increaseQuantityFor'    => __( 'Increase quantity for %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeFee'              => __( 'Remove fee', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeDiscount'         => __( 'Remove discount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeShipping'         => __( 'Remove shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeCoupon'           => __( 'Remove coupon', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotal'               => __( 'Subtotal', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotalInclVat'        => __( 'Subtotal incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotalExVat'          => __( 'Subtotal excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'vat'                    => __( 'VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'fee'                    => __( 'Fee', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'shipping'               => __( 'Shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'total'                  => __( 'Total', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noCustomerSelected'     => __( 'No customer selected.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'chooseCustomer'         => __( 'Choose customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'newCustomer'            => __( 'New customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'changeCustomer'         => __( 'Change customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'edit'                   => __( 'Edit', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customer'               => __( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerDetails'        => __( 'Customer details', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'select'                 => __( 'Select', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noCustomersFound'       => __( 'No customers found.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is a customer name. */
						'selectCustomerNamed'    => __( 'Select %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'quantity'               => __( 'Quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'addToCart'              => __( 'Add to cart', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'priceNotSet'            => __( 'Price is not set for this product.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'availableStock'         => __( 'Available stock', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'stockAtLocations'       => __( 'Stock by location', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'stockLocation'          => __( 'Stock location', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'chooseLocation'         => __( 'Choose location', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'selectVariationFirst'   => __( 'Select a variation first', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'locationRequired'       => __( 'Choose a stock location.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'outOfStock'             => __( 'Out of stock', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'confirmOverstockIncrease' => __( 'Increase quantity anyway?', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'confirmOverstockAdd'    => __( 'Add to cart anyway?', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'stockWarning'           => __( 'Stock warning', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'addToCartAction'        => __( 'Add to cart', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'updateQuantityAction'   => __( 'Update quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderLabel'             => __( 'Order #', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoiceEmail'           => __( 'Invoice email', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoice'                => __( 'Invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'sendInvoice'            => __( 'Send invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'resendInvoice'          => __( 'Resend invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'invoiceResendHelp'      => __( 'Send invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'invoiceNotGenerated'    => __( 'The invoice has not been generated yet.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'qrPayment'              => __( 'QR platba', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'customerLabel'          => __( 'Zákazník', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'bankReference'          => __( 'Variabilní symbol', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orders'                 => __( 'Orders', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'selectOrderPrompt'      => __( 'Select a POS order to view and manage it.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'openOrder'              => __( 'Open', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is an order number. */
						'openOrderNumber'        => __( 'Open order %s', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cancelOrder'            => __( 'Cancel order', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundOrder'            => __( 'Refund part of order', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundAmount'           => __( 'Refund amount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundAmountIncludingTax' => __( 'Refund amount (incl. VAT)', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundReason'           => __( 'Refund reason', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundQuantity'         => __( 'Refund quantity', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundQuantitiesHelp'   => __( 'Enter the quantities and refund amounts including VAT. Amounts are calculated from the selected quantity and can be adjusted.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundEditorHelp'       => __( 'Choose products and quantities to refund.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'openRefundEditor'       => __( 'Create refund', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'availableToRefund'      => __( '%s pcs.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderActions'           => __( 'Order actions', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'restockRefundedItems'   => __( 'Restock returned items', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'items'                  => __( 'Items', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'vat'                    => __( 'VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'status'                 => __( 'Status', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'date'                   => __( 'Date', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'paymentMethod'          => __( 'Payment method', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refunded'               => __( 'Refunded', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'remainingRefund'        => __( 'Remaining refundable amount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'editCustomerDetails'    => __( 'Edit customer details', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderUpdated'           => __( 'Order updated.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderCancelled'         => __( 'Order cancelled.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderRefunded'          => __( 'Order refunded.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'printReceipt'           => __( 'Print receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'printInvoice'           => __( 'Print invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'receipt'                => __( 'Receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noOrdersFound'          => __( 'No POS orders found.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'loadMoreOrders'         => __( 'Load more orders', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'searchOrdersPlaceholder'=> __( 'Order no., customer, email', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'allStatuses'            => __( 'All statuses', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'guestCustomer'          => __( 'Guest customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cancelOrderConfirm'     => __( 'Cancel this POS order?', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerFormTitle'      => __( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderCustomerFormTitle' => __( 'Order customer details', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					],
				];

				/**
				 * Filters the JS translation catalog exposed as
				 * `window.MinimalPOSConfig.i18n`, consumed by the frontend's
				 * `t(key, fallback)` helper. Add-ons that add their own
				 * frontend strings (e.g. via patched-in markup in pos.js)
				 * can merge their own keys/translations in here.
				 *
				 * @param array<string,mixed> $config The full config object (restUrl, nonce, posUrl, i18n, ...).
				 */
				$config = apply_filters( 'minimal_pos_config', $config );

				return $config;
					} )(),
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Current admin screen.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		$is_plugin_admin = false !== strpos( $hook_suffix, 'lightpos-point-of-sale-pos-for-woocommerce' );
		$is_order_screen = in_array( $hook_suffix, [ 'edit.php', 'woocommerce_page_wc-orders' ], true );

		if ( ! $is_plugin_admin && ! $is_order_screen ) {
			return;
		}

		if ( $is_plugin_admin ) {
			wp_enqueue_style(
				'minimal-pos-admin',
				MINIMAL_POS_URL . 'assets/css/admin.css',
				[],
				$this->get_asset_version( 'assets/css/admin.css' )
			);

			wp_enqueue_media();
			wp_enqueue_script(
				'minimal-pos-admin-settings',
				MINIMAL_POS_URL . 'assets/js/admin-settings.js',
				[ 'jquery' ],
				$this->get_asset_version( 'assets/js/admin-settings.js' ),
				true
			);
			wp_add_inline_script(
				'minimal-pos-admin-settings',
				'window.MinimalPOSAdminConfig = ' . wp_json_encode(
					[
						'i18n' => [
							'chooseReceiptLogo' => __( 'Choose receipt logo', 'lightpos-point-of-sale-pos-for-woocommerce' ),
							'useThisLogo'       => __( 'Use this logo', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						],
					]
				) . ';',
				'before'
			);
		}

		if ( $is_order_screen ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$is_shop_order_screen = $screen && (
				( ! empty( $screen->id ) && 'edit-shop_order' === $screen->id ) ||
				( ! empty( $screen->id ) && 'woocommerce_page_wc-orders' === $screen->id ) ||
				( ! empty( $screen->post_type ) && 'shop_order' === $screen->post_type )
			);

			if ( $is_shop_order_screen ) {
				wp_enqueue_script(
					'minimal-pos-admin-order-status',
					MINIMAL_POS_URL . 'assets/js/admin-order-status.js',
					[],
					$this->get_asset_version( 'assets/js/admin-order-status.js' ),
					true
				);
			}
		}
	}
}
