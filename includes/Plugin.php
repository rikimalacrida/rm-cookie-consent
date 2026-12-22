<?php
/**
 * Plugin bootstrap: wires every component's hooks.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything. Runs on plugins_loaded.
	 */
	public function boot(): void {
		load_plugin_textdomain( 'rm-cookie-consent', false, dirname( plugin_basename( RM_CC_FILE ) ) . '/languages' );
		do_action( 'rm_cc_booted' );
	}

	/**
	 * Activation: create tables and schedules.
	 */
	public static function activate(): void {
	}

	/**
	 * Deactivation: clear schedules.
	 */
	public static function deactivate(): void {
	}
}
