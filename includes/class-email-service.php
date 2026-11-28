<?php
/**
 * Email service registration.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and triggers POS receipt emails.
 */
class Minimal_POS_Email_Service {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'woocommerce_email_classes', [ $this, 'register_email_class' ] );
	}

	/**
	 * Register custom email class.
	 *
	 * @param array<string,WC_Email> $emails Existing email classes.
	 * @return array<string,WC_Email>
	 */
	public function register_email_class( array $emails ): array {
		$emails['Minimal_POS_WC_Email_Receipt'] = new Minimal_POS_WC_Email_Receipt();
		return $emails;
	}

	/**
	 * Trigger POS receipt email.
	 *
	 * @param int         $order_id Order ID.
	 * @param string|null $recipient Optional manual recipient.
	 * @return bool
	 */
	public function send_receipt( int $order_id, ?string $recipient = null ): bool {
		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();

		foreach ( $emails as $email ) {
			if ( $email instanceof Minimal_POS_WC_Email_Receipt ) {
				$email->trigger( $order_id, $recipient );
				return true;
			}
		}

		return false;
	}

	/**
	 * Send WooCommerce's standard administrator cancellation notice.
	 *
	 * WooCommerce only connects this email to its processing and on-hold
	 * cancellation transitions. LightPOS also has its own completed status, so
	 * it needs an explicit trigger when an order is cancelled from that status.
	 * The email itself still honours WooCommerce's enabled setting and recipient.
	 *
	 * @param WC_Order $order Cancelled order.
	 * @return void
	 */
	public function send_cancelled_order_notice( WC_Order $order ): void {
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof WC_Email_Cancelled_Order ) {
				$email->trigger( $order->get_id(), $order );
				return;
			}
		}
	}
}
