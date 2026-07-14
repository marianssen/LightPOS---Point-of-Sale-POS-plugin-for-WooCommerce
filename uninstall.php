<?php
/**
 * Uninstall handler.
 *
 * @package Minimal_POS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'minimal_pos_settings' );

