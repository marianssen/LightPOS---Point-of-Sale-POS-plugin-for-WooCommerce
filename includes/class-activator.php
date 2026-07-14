<?php
/**
 * Activation and deactivation callbacks.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin activation helpers.
 */
class Minimal_POS_Activator {

	/**
	 * Activate plugin.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Minimal_POS_Capabilities::add_roles();
		Minimal_POS_Router::register_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Deactivate plugin.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}

