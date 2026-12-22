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
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		Snapshots::maybe_upgrade();
		add_action( 'add_option_' . Settings::OPTION, array( Services::class, 'sync' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Services::class, 'sync' ) );
		do_action( 'rm_cc_booted' );
	}

	/**
	 * Translations (on init, never earlier).
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'rm-cookie-consent', false, dirname( plugin_basename( RM_CC_FILE ) ) . '/languages' );
	}

	/**
	 * Activation: create tables and schedules.
	 */
	public static function activate(): void {
		Snapshots::install_table();
	}

	/**
	 * Deactivation: clear schedules.
	 */
	public static function deactivate(): void {
	}
}
