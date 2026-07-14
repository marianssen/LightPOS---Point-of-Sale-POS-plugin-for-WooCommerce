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
}
