<?php
/**
 * POS receipt email plain text.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

echo wp_kses_post( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo esc_html__( 'Thank you for your purchase. Here is your POS receipt.', 'lightpos-point-of-sale-pos-for-woocommerce' ) . "\n\n";
echo wp_kses_post( $order->get_formatted_order_total() ) . "\n";

