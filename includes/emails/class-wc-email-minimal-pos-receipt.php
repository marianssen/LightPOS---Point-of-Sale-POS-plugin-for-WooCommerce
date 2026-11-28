<?php
/**
 * POS receipt email.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom POS receipt email.
 */
class Minimal_POS_WC_Email_Receipt extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'minimal_pos_receipt';
		$this->customer_email = true;
		$this->title          = __( 'LightPOS Receipt', 'lightpos-point-of-sale-pos-for-woocommerce' );
		$this->description    = __( 'Receipt email sent for orders created in LightPOS.', 'lightpos-point-of-sale-pos-for-woocommerce' );
		$this->template_html  = 'emails/minimal-pos-receipt.php';
		$this->template_plain = 'emails/plain/minimal-pos-receipt.php';
		$this->template_base  = trailingslashit( MINIMAL_POS_PATH ) . 'templates/';
		$this->placeholders   = [
			'{order_date}'   => '',
			'{order_number}' => '',
		];

		add_action( 'minimal_pos_email_notification', [ $this, 'trigger' ], 10, 2 );

		parent::__construct();

		$this->recipient = '';
	}

	/**
	 * Get default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your receipt for order #{order_number}', 'lightpos-point-of-sale-pos-for-woocommerce' );
	}

	/**
	 * Get default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Thank you for your purchase', 'lightpos-point-of-sale-pos-for-woocommerce' );
	}

	/**
	 * Trigger email.
	 *
	 * @param int         $order_id Order ID.
	 * @param string|null $recipient Optional manual recipient.
	 * @return void
	 */
	public function trigger( $order_id, $recipient = null ): void {
		if ( $order_id ) {
			$this->object                         = wc_get_order( $order_id );
			$this->placeholders['{order_date}']   = wc_format_datetime( $this->object->get_date_created() );
			$this->placeholders['{order_number}'] = $this->object->get_order_number();
		}

		if ( ! $this->object instanceof WC_Order ) {
			return;
		}

		$recipient = is_string( $recipient ) ? sanitize_email( $recipient ) : '';
		$this->recipient = $recipient ? $recipient : $this->object->get_billing_email();

		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return;
		}

		$this->send(
			$this->get_recipient(),
			$this->get_subject(),
			$this->get_content(),
			$this->get_headers(),
			$this->get_attachments()
		);
	}

	/**
	 * Get HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			[
				'order'         => $this->object,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'    => false,
				'email'         => $this,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Get plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			[
				'order'         => $this->object,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => false,
				'plain_text'    => true,
				'email'         => $this,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Get attachments for the receipt email.
	 *
	 * When enabled in LightPOS settings, attach the rendered receipt as an HTML
	 * file. PDF invoice attachments remain the responsibility of a dedicated
	 * invoice plugin through WooCommerce's standard attachment filter.
	 *
	 * @return string[]
	 */
	public function get_attachments() {
		$attachments = parent::get_attachments();
		$settings    = get_option( 'minimal_pos_settings', [] );

		if (
			! is_array( $settings ) ||
			'yes' !== ( $settings['receipt_email_attachment'] ?? 'no' ) ||
			! $this->object instanceof WC_Order
		) {
			return $attachments;
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$filename = sanitize_file_name( sprintf( 'lightpos-receipt-%s.html', $this->object->get_order_number() ) );
		$temp_path = wp_tempnam( $filename );
		$path      = $temp_path ? preg_replace( '/\\.tmp$/', '.html', $temp_path ) : false;

		if ( ! $path || ! rename( $temp_path, $path ) || false === file_put_contents( $path, $this->get_content_html() ) ) {
			if ( $temp_path && file_exists( $temp_path ) ) {
				wp_delete_file( $temp_path );
			}

			return $attachments;
		}

		register_shutdown_function(
			static function () use ( $path ): void {
				if ( file_exists( $path ) ) {
					wp_delete_file( $path );
				}
			}
		);

		$attachments[] = $path;

		return $attachments;
	}
}
