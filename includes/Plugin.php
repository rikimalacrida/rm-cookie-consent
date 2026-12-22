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

	const DB_VERSION          = '1';
	const DB_VERSION_OPTION   = 'rm_cc_db_version';
	const VERSION_OPTION      = 'rm_cc_version';
	const SYNC_PENDING_OPTION = 'rm_cc_sync_pending';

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
		add_action( 'init', array( Context::class, 'boot_scan' ), -1000, 0 );
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		self::maybe_upgrade();
		add_action( 'add_option_' . Settings::OPTION, array( Services::class, 'sync' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Services::class, 'sync' ) );
		// Automatic entries (Elementor) follow the plugins that are active.
		add_action( 'activated_plugin', array( Services::class, 'sync' ), 20, 0 );
		// A deactivated plugin's constants are still defined in this request: sync on the next one.
		add_action( 'deactivated_plugin', array( self::class, 'request_sync' ), 20, 0 );
		add_action( 'init', array( self::class, 'deferred_sync' ), 20, 0 );
		// The consent snapshot records the policy links the banner shows.
		add_action( 'update_option_wp_page_for_privacy_policy', array( Services::class, 'sync' ), 10, 0 );
		add_action( 'add_option_wp_page_for_privacy_policy', array( Services::class, 'sync' ), 10, 0 );
		add_action( 'transition_post_status', array( self::class, 'policy_page_changed' ), 10, 3 );
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );
		add_action( ConsentLog::PURGE_HOOK, array( ConsentLog::class, 'run_purge' ) );
		Frontend::boot();
		OutputBuffer::boot();
		WpConsentApi::boot();
		Shortcodes::boot();
		Multilingual::boot();
		Updater::boot();
		Elementor\Integration::boot();
		if ( is_admin() ) {
			Admin\Admin::boot();
			Admin\LogPage::boot();
		}
		do_action( 'rm_cc_booted' );
	}

	/**
	 * Ask for a sync on the next request.
	 */
	public static function request_sync(): void {
		update_option( self::SYNC_PENDING_OPTION, '1', false );
	}

	/**
	 * Sync once after a plugin update or when a sync was requested (init, after translations).
	 */
	public static function deferred_sync(): void {
		$updated = get_option( self::VERSION_OPTION ) !== RM_CC_VERSION;
		$pending = false !== get_option( self::SYNC_PENDING_OPTION );
		if ( ! $updated && ! $pending ) {
			return;
		}
		update_option( self::VERSION_OPTION, RM_CC_VERSION, false );
		delete_option( self::SYNC_PENDING_OPTION );
		Services::sync();
	}

	/**
	 * Sync when the cookie policy or privacy policy page is published or unpublished.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function policy_page_changed( $new_status, $old_status, $post ): void {
		if ( $new_status === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}
		$pages = array( (int) Settings::get( 'policy_page_id' ), (int) get_option( 'wp_page_for_privacy_policy' ) );
		if ( in_array( (int) $post->ID, $pages, true ) ) {
			Services::sync();
		}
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
		self::install_tables();
		ConsentLog::schedule();
	}

	/**
	 * Create or upgrade every table and store the schema version.
	 */
	public static function install_tables(): void {
		Snapshots::install_table();
		ConsentLog::install_table();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Upgrade tables after a plugin update (plugins_loaded), and restore the purge schedule.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install_tables();
			ConsentLog::schedule();
		}
	}

	/**
	 * Deactivation: clear schedules.
	 */
	public static function deactivate(): void {
		ConsentLog::unschedule();
	}
}
