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
	 * Build a cache-busting asset version tied to both plugin release and file mtime.
	 *
	 * @param string $relative_path Path relative to the plugin root.
	 * @return string
	 */
	private function get_asset_version( string $relative_path ): string {
		$path = MINIMAL_POS_PATH . ltrim( $relative_path, '/' );

		if ( file_exists( $path ) ) {
			$mtime = filemtime( $path );

			if ( false !== $mtime ) {
				return MINIMAL_POS_VERSION . '.' . (string) $mtime;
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
			'minimal-pos-app',
			MINIMAL_POS_URL . 'assets/js/pos.js',
			[],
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

		wp_add_inline_script(
			'minimal-pos-app',
			'window.MinimalPOSConfig = ' . wp_json_encode(
				[
					'restUrl'   => esc_url_raw( rest_url( 'minimal-pos/v1/' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'posUrl'    => home_url( '/' . trim( $slug, '/' ) . '/' ),
					'i18n'      => [
						'loading'                => __( 'Loading…', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cartUpdated'            => __( 'Cart updated.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerSelected'       => __( 'Customer selected.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoiceSent'            => __( 'Invoice sent.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'requestFailed'          => __( 'Request failed.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'somethingWentWrong'     => __( 'Something went wrong.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'chooseOptions'          => __( 'Choose options', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'add'                    => __( 'Add', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cartEmpty'              => __( 'Cart is empty.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeItem'             => __( 'Remove item', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeFee'              => __( 'Remove fee', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeDiscount'         => __( 'Remove discount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeShipping'         => __( 'Remove shipping', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'removeCoupon'           => __( 'Remove coupon', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotal'               => __( 'Subtotal', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotalInclVat'        => __( 'Subtotal incl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'subtotalExVat'          => __( 'Subtotal excl. VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'vat'                    => __( 'VAT', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'total'                  => __( 'Total', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noCustomerSelected'     => __( 'No customer selected.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'chooseCustomer'         => __( 'Choose customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'newCustomer'            => __( 'New customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'changeCustomer'         => __( 'Change customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'edit'                   => __( 'Edit', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customer'               => __( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerDetails'        => __( 'Customer details', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'select'                 => __( 'Select', 'lightpos-point-of-sale-pos-for-woocommerce' ),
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
						'sendInvoice'            => __( 'Send invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'resendInvoice'          => __( 'Resend invoice', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						/* translators: %s is the customer email address that already received the invoice. */
						'invoiceAlreadySent'     => __( 'Invoice was sent automatically to %s. Use the field below to send it again.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoiceNotSent'         => __( 'Invoice was not sent automatically. Use the field below to send it now or resend it later.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'invoiceResendHelp'      => __( 'Use the field below to send or resend the invoice for this POS order.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orders'                 => __( 'Orders', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'selectOrderPrompt'      => __( 'Select a POS order to view and manage it.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'openOrder'              => __( 'Open', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cancelOrder'            => __( 'Cancel order', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundOrder'            => __( 'Refund order', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundAmount'           => __( 'Refund amount', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'refundReason'           => __( 'Refund reason', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'items'                  => __( 'Items', 'lightpos-point-of-sale-pos-for-woocommerce' ),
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
						'receipt'                => __( 'Receipt', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'noOrdersFound'          => __( 'No POS orders found.', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'searchOrdersPlaceholder'=> __( 'Order no., customer, email', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'allStatuses'            => __( 'All statuses', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'guestCustomer'          => __( 'Guest customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'cancelOrderConfirm'     => __( 'Cancel this POS order?', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'customerFormTitle'      => __( 'Customer', 'lightpos-point-of-sale-pos-for-woocommerce' ),
						'orderCustomerFormTitle' => __( 'Order customer details', 'lightpos-point-of-sale-pos-for-woocommerce' ),
					],
				]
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
