<?php
/**
 * How POS payment methods appear outside the POS.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows POS sales as "POS – {method}" in the WooCommerce order admin and
 * translates the method name into the language an e-mail or document is
 * rendered in (e.g. an English order on a Czech site).
 *
 * The stored order data is not changed: the method ID (cash, card_terminal,
 * bank_transfer, other) stays as recorded at checkout and the label is derived
 * from it when displayed.
 */
class Minimal_POS_Payment_Labels {

	/** POS methods registered as display-only gateways on the order edit screen. */
	private const GATEWAY_METHODS = [ 'cash', 'card_terminal', 'bank_transfer' ];

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_filter( 'woocommerce_order_get_payment_method_title', [ __CLASS__, 'filter_payment_method_title' ], 10, 2 );
		add_filter( 'woocommerce_payment_gateways', [ __CLASS__, 'register_admin_gateways' ] );
		add_action( 'woocommerce_admin_order_data_after_payment_info', [ __CLASS__, 'render_other_method_line' ] );
	}

	/**
	 * Translated name of a POS payment method in the current language.
	 *
	 * @param string $method POS payment method ID.
	 * @return string Empty for unknown methods.
	 */
	public static function get_method_label( string $method ): string {
		switch ( $method ) {
			case 'cash':
				return __( 'Cash', 'lightpos-point-of-sale-pos-for-woocommerce' );
			case 'card_terminal':
				return __( 'Card', 'lightpos-point-of-sale-pos-for-woocommerce' );
			case 'bank_transfer':
				return __( 'Bank transfer', 'lightpos-point-of-sale-pos-for-woocommerce' );
			case 'other':
				return __( 'Other', 'lightpos-point-of-sale-pos-for-woocommerce' );
		}

		return '';
	}

	/**
	 * Label used in the WooCommerce order admin (plain method name, e.g. "Cash",
	 * without a "POS – " prefix).
	 *
	 * @param string $method POS payment method ID.
	 * @return string
	 */
	public static function get_admin_label( string $method ): string {
		return self::get_method_label( $method );
	}

	/**
	 * Display label for a POS order's payment method.
	 *
	 * @param string   $title Stored payment method title.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function filter_payment_method_title( $title, $order ) {
		if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_minimal_pos_order', true ) ) {
			return $title;
		}

		$method = (string) $order->get_payment_method( 'edit' );
		$label  = self::get_method_label( $method );

		if ( '' === $label ) {
			return $title;
		}

		if ( self::is_admin_order_screen() ) {
			return self::get_admin_label( $method );
		}

		// E-mails and documents rendered in the order's own language (Polylang
		// switches the locale for them) get the method name in that language.
		if ( is_locale_switched() ) {
			return $label;
		}

		// Everywhere else (POS screens, receipt) keep the title recorded at checkout.
		return $title;
	}

	/**
	 * Register POS methods as gateways on the order edit screen only, so its
	 * header reads "Payment via POS – Cash" (WooCommerce shows the raw ID
	 * "cash" for an unknown gateway) and the payment method dropdown offers them.
	 * They are never registered on the storefront or in the Payments settings,
	 * and are never available at checkout.
	 *
	 * "other" is left out: it is WooCommerce's own "Other" choice; see
	 * render_other_method_line().
	 *
	 * @param array<int|string,mixed> $gateways Gateway classes/instances.
	 * @return array<int|string,mixed>
	 */
	public static function register_admin_gateways( $gateways ) {
		if ( ! self::is_order_edit_request() || ! class_exists( 'WC_Payment_Gateway' ) ) {
			return $gateways;
		}

		require_once MINIMAL_POS_PATH . 'includes/class-admin-payment-gateway.php';

		foreach ( self::GATEWAY_METHODS as $method ) {
			$gateways[] = new Minimal_POS_Admin_Payment_Gateway( $method, self::get_admin_label( $method ) );
		}

		return $gateways;
	}

	/**
	 * WooCommerce prints no "Payment via" line for the "other" method, so add it
	 * for POS orders.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function render_other_method_line( $order ): void {
		if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_minimal_pos_order', true ) || 'other' !== $order->get_payment_method( 'edit' ) ) {
			return;
		}

		printf(
			'<p class="woocommerce-order-data__meta">%s</p>',
			/* translators: %s: payment method. */
			esc_html( sprintf( __( 'Payment via %s', 'woocommerce' ), self::get_admin_label( 'other' ) ) )
		);
	}

	/**
	 * Whether the current request renders the WooCommerce order admin (order
	 * edit screen, orders list, or the order preview), not an e-mail or PDF.
	 *
	 * @return bool
	 */
	private static function is_admin_order_screen(): bool {
		global $pagenow;

		if ( ! is_admin() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || 'admin-post.php' === $pagenow ) {
			return false;
		}

		// An e-mail sent from an admin action (e.g. "Resend") uses the customer wording.
		if ( did_action( 'woocommerce_email_header' ) > did_action( 'woocommerce_email_footer' ) ) {
			return false;
		}

		if ( wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
			return 'woocommerce_get_order_details' === sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) );
		}

		return true;
	}

	/**
	 * Whether this request shows or saves a single order in wp-admin.
	 *
	 * @return bool
	 */
	private static function is_order_edit_request(): bool {
		global $pagenow;

		if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- read-only routing checks.
		if ( 'admin.php' === $pagenow ) {
			return 'wc-orders' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) )
				&& in_array( sanitize_key( wp_unslash( $_GET['action'] ?? '' ) ), [ 'edit', 'new' ], true );
		}

		if ( 'post-new.php' === $pagenow ) {
			return 'shop_order' === sanitize_key( wp_unslash( $_GET['post_type'] ?? '' ) );
		}

		if ( 'post.php' === $pagenow ) {
			$post_id = absint( $_GET['post'] ?? $_POST['post_ID'] ?? 0 );
			return $post_id > 0 && 'shop_order' === get_post_type( $post_id );
		}
		// phpcs:enable

		return false;
	}
}
