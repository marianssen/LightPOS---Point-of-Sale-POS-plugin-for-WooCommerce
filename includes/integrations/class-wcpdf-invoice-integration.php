<?php
/**
 * WooCommerce PDF Invoices & Packing Slips integration.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes already-issued PDF invoices to POS users.
 */
class Minimal_POS_WCPDF_Invoice_Integration {

	/**
	 * Whether the PDF invoice integration is available.
	 *
	 * @return bool
	 */
	public static function is_plugin_active(): bool {
		return function_exists( 'wcpdf_get_document' ) && function_exists( 'WPO_WCPDF' );
	}

	/**
	 * Whether LightPOS may expose its invoice email controls.
	 *
	 * Older saved settings did not contain this key, so they retain the
	 * established enabled behavior.
	 *
	 * @return bool
	 */
	public static function is_invoice_sending_enabled(): bool {
		$settings = get_option( 'minimal_pos_settings', [] );

		return ! is_array( $settings ) || ! array_key_exists( 'invoice_sending', $settings ) || 'yes' === $settings['invoice_sending'];
	}

	/**
	 * Register the secure POS PDF-invoice endpoint.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'admin_post_minimal_pos_invoice', [ __CLASS__, 'render_invoice' ] );
	}

	/**
	 * Get the POS action payload for an already-issued invoice.
	 *
	 * The PDF Invoices plugin can generate PDFs on demand, so a file on disk is
	 * not a dependable availability signal. Its document `exists()` state is.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array{can_print_invoice:bool,can_send_invoice:bool,invoice_url:string,invoice_status:string}
	 */
	public static function get_invoice_action( WC_Order $order ): array {
		$action = [
			'can_print_invoice' => false,
			'can_send_invoice'  => false,
			'invoice_url'       => '',
			'invoice_status'    => 'plugin_inactive',
		];

		if ( ! self::is_plugin_active() ) {
			return $action;
		}

		$invoice = wcpdf_get_document( 'invoice', $order );
		if ( ! $invoice || ! $invoice->is_enabled() || ! $invoice->exists() ) {
			$action['invoice_status'] = 'not_generated';
			return $action;
		}

		$action['can_print_invoice'] = true;
		$action['can_send_invoice']  = self::is_invoice_sending_enabled();
		$action['invoice_url']       = self::get_invoice_url( $order->get_id() );
		$action['invoice_status']    = 'available';
		if ( ! $action['can_send_invoice'] ) {
			$action['invoice_status'] = 'sending_disabled';
		}

		return $action;
	}

	/**
	 * Issue the invoice when a POS order is created, then return its print action.
	 *
	 * Initializing the document stores its invoice date and number. PDF output and
	 * email delivery remain separate actions handled by the source plugin.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array{can_print_invoice:bool,can_send_invoice:bool,invoice_url:string,invoice_status:string}
	 */
	public static function create_invoice_action( WC_Order $order ): array {
		if ( ! self::is_plugin_active() ) {
			return self::get_invoice_action( $order );
		}

		try {
			// The third argument creates and persists the document only when it
			// does not exist yet; it never sends an email or outputs a PDF.
			wcpdf_get_document( 'invoice', $order, true );
		} catch ( Throwable $exception ) {
			// Do not prevent a POS sale if the optional invoice plugin is misconfigured.
			return self::get_invoice_action( $order );
		}

		return self::get_invoice_action( $order );
	}

	/**
	 * Build a secure POS invoice URL.
	 *
	 * This proxy avoids relying on the source plugin's My Account link mode,
	 * which has no access key for POS cashiers.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return string
	 */
	private static function get_invoice_url( int $order_id ): string {
		return add_query_arg(
			[
				'action'   => 'minimal_pos_invoice',
				'order_id' => $order_id,
				'_wpnonce' => wp_create_nonce( 'minimal_pos_invoice_' . $order_id ),
			],
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Output an existing PDF invoice for an authorized POS user.
	 *
	 * @return void
	 */
	public static function render_invoice(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );

		if ( $order_id <= 0 || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'minimal_pos_invoice_' . $order_id ) ) {
			wp_die( esc_html__( 'Invalid invoice request.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 403 ] );
		}

		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		if ( ! current_user_can( 'minimal_pos_manage_orders' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the POS.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 403 ] );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || 'yes' !== (string) $order->get_meta( '_minimal_pos_order', true ) ) {
			wp_die( esc_html__( 'POS order not found.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 404 ] );
		}

		if ( ! function_exists( 'wcpdf_get_document' ) || ! function_exists( 'WPO_WCPDF' ) ) {
			wp_die( esc_html__( 'PDF invoice plugin is not available.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 404 ] );
		}

		$invoice = wcpdf_get_document( 'invoice', $order );
		if ( ! $invoice || ! $invoice->is_enabled() || ! $invoice->exists() ) {
			wp_die( esc_html__( 'Invoice is not available.', 'lightpos-point-of-sale-pos-for-woocommerce' ), '', [ 'response' => 404 ] );
		}

		status_header( 200 );
		nocache_headers();
		$invoice->output_pdf( WPO_WCPDF()->settings->get_output_mode() );
	}
}
