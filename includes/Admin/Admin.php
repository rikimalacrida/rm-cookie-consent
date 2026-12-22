<?php
/**
 * Admin wiring: menu, settings registration, notices, admin-post actions, import/export.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;
use RM\CookieConsent\Snapshots;

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
final class Admin {

	const CAP           = 'manage_options';
	const DISMISSED_KEY = 'rm_cc_dismissed_detected';

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_rm_cc_confirm_detected', array( self::class, 'handle_confirm_detected' ) );
		add_action( 'admin_post_rm_cc_dismiss_detected', array( self::class, 'handle_dismiss_detected' ) );
		add_action( 'admin_post_rm_cc_remove_detected', array( self::class, 'handle_remove_detected' ) );
		add_action( 'admin_post_rm_cc_force_reconsent', array( self::class, 'handle_force_reconsent' ) );
		add_action( 'admin_post_rm_cc_export_settings', array( self::class, 'handle_export' ) );
		add_action( 'admin_post_rm_cc_import_settings', array( self::class, 'handle_import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RM_CC_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Menu and submenu.
	 */
	public static function menu(): void {
		add_menu_page( __( 'Cookie Consent', 'rm-cookie-consent' ), __( 'Cookie Consent', 'rm-cookie-consent' ), self::CAP, 'rm-cc', array( SettingsPage::class, 'render' ), 'dashicons-shield', 81 );
		add_submenu_page( 'rm-cc', __( 'Cookie Consent settings', 'rm-cookie-consent' ), __( 'Settings', 'rm-cookie-consent' ), self::CAP, 'rm-cc', array( SettingsPage::class, 'render' ) );
		add_submenu_page( 'rm-cc', __( 'Site analysis', 'rm-cookie-consent' ), __( 'Site analysis', 'rm-cookie-consent' ), self::CAP, ScanPage::SLUG, array( ScanPage::class, 'render' ) );
		do_action( 'rm_cc_admin_menu' );
	}

	/**
	 * One option, one sanitizer.
	 */
	public static function register_settings(): void {
		register_setting(
			'rm_cc',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize_option' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitizer for the option (partial tab submissions merge into the current settings).
	 * The input is already unslashed: options.php unslashes $_POST, and import and
	 * confirm pass plain values.
	 *
	 * @param mixed $input Input.
	 */
	public static function sanitize_option( $input ): array {
		return Settings::sanitize( is_array( $input ) ? $input : array(), Settings::all() );
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'banner' ) ) . '">' . esc_html__( 'Settings', 'rm-cookie-consent' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL for a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 */
	public static function url( string $tab, array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'rm-cc',
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Assets on our pages only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( string $hook ): void {
		if ( false === strpos( $hook, 'rm-cc' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'rm-cc-admin', RM_CC_URL . 'assets/admin/admin.css', array(), RM_CC_VERSION );
		wp_enqueue_script( 'rm-cc-admin', RM_CC_URL . 'assets/admin/admin.js', array( 'wp-color-picker' ), RM_CC_VERSION, true );
		if ( false !== strpos( $hook, ScanPage::SLUG ) ) {
			wp_enqueue_script( 'rm-cc-scan', RM_CC_URL . 'assets/admin/scan.js', array(), RM_CC_VERSION, true );
			wp_add_inline_script( 'rm-cc-scan', 'window.rmCcScan=' . wp_json_encode( ScanPage::script_data() ) . ';', 'before' );
		}
	}

	/**
	 * Detected-service notices for administrators (one per service, dismissible per user).
	 */
	public static function notices(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		self::policy_notice();
		$dismissed = (array) get_user_meta( get_current_user_id(), self::DISMISSED_KEY, true );
		$catalog   = Services::catalog();
		foreach ( Services::detected() as $key => $info ) {
			if ( in_array( $key, $dismissed, true ) ) {
				continue;
			}
			$entry = $catalog->find( (string) $key );
			if ( ! $entry ) {
				continue;
			}
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_dismiss_detected&key=' . rawurlencode( (string) $key ) ), 'rm_cc_dismiss_detected' );
			printf(
				'<div class="notice notice-warning rm-cc-notice"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a> · <a href="%5$s">%6$s</a></p></div>',
				esc_html__( 'Cookie Consent:', 'rm-cookie-consent' ),
				/* translators: %s: service name, e.g. YouTube. */
				esc_html( sprintf( __( 'detected %s. Check its category.', 'rm-cookie-consent' ), $entry['name'] ) ),
				esc_url( self::url( 'services' ) ),
				esc_html__( 'Review services', 'rm-cookie-consent' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'rm-cookie-consent' )
			);
		}
	}

	/**
	 * Warning while no published cookie policy page is chosen: the banner then has no link
	 * to the full notice the rules require. Dashboard and this plugin's screens only.
	 */
	private static function policy_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'dashboard' !== $screen->id && false === strpos( (string) $screen->id, 'rm-cc' ) ) ) {
			return;
		}
		if ( '' !== Snapshots::policy_url() ) {
			return;
		}
		printf(
			'<div class="notice notice-warning rm-cc-notice-policy"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Cookie Consent:', 'rm-cookie-consent' ),
			esc_html__( 'no published cookie policy page is chosen, so the banner does not link to it. The cookie banner must link to the full cookie policy.', 'rm-cookie-consent' ),
			esc_url( self::url( 'banner' ) ),
			esc_html__( 'Choose the page', 'rm-cookie-consent' )
		);
	}

	/**
	 * Hide the notice of a detected service for the current user.
	 *
	 * @param string $key Service key.
	 */
	public static function dismiss_detected( string $key ): void {
		$user      = get_current_user_id();
		$dismissed = (array) get_user_meta( $user, self::DISMISSED_KEY, true );
		$dismissed = array_values( array_unique( array_filter( array_merge( $dismissed, array( sanitize_key( $key ) ) ) ) ) );
		update_user_meta( $user, self::DISMISSED_KEY, $dismissed );
	}

	/**
	 * Capability + nonce gate for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rm-cookie-consent' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Requested service key.
	 */
	private static function key_param(): string {
		return isset( $_REQUEST['key'] ) ? sanitize_key( wp_unslash( $_REQUEST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $url URL.
	 */
	private static function done( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Forget a detected service the analysis no longer finds.
	 */
	public static function handle_remove_detected(): void {
		self::guard( 'rm_cc_remove_detected' );
		Services::remove_detected( self::key_param() );
		self::done( admin_url( 'admin.php?page=' . ScanPage::SLUG ) );
	}

	/**
	 * Confirm a detected service.
	 */
	public static function handle_confirm_detected(): void {
		self::guard( 'rm_cc_confirm_detected' );
		$key = self::key_param();
		if ( '' !== $key ) {
			Services::confirm_detected( $key );
		}
		self::done( self::url( 'services', array( 'rm-cc-msg' => 'confirmed' ) ) );
	}

	/**
	 * Dismiss a detected-service notice.
	 */
	public static function handle_dismiss_detected(): void {
		self::guard( 'rm_cc_dismiss_detected' );
		self::dismiss_detected( self::key_param() );
		self::done( wp_get_referer() ? wp_get_referer() : admin_url() );
	}

	/**
	 * Ask everyone again.
	 */
	public static function handle_force_reconsent(): void {
		self::guard( 'rm_cc_force_reconsent' );
		Services::force_reconsent();
		self::done( self::url( 'advanced', array( 'rm-cc-msg' => 'reconsent' ) ) );
	}

	/**
	 * Export payload (settings only: no consent records, no snapshots).
	 */
	public static function export_payload(): array {
		return array(
			'plugin'      => 'rm-cookie-consent',
			'version'     => RM_CC_VERSION,
			'exported_at' => gmdate( 'c' ),
			'settings'    => Settings::all(),
		);
	}

	/**
	 * Download the export.
	 */
	public static function handle_export(): void {
		self::guard( 'rm_cc_export_settings' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rm-cookie-consent-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( self::export_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import settings from an export.
	 *
	 * @param string $json File contents.
	 * @return true|\WP_Error
	 */
	public static function import_json( string $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ( $data['plugin'] ?? '' ) !== 'rm-cookie-consent' || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'rm_cc_import', __( 'This file is not a Cookie Consent settings export.', 'rm-cookie-consent' ) );
		}
		$clean = Settings::sanitize( $data['settings'], Settings::all() );
		update_option( Settings::OPTION, $clean );
		Services::sync();
		return true;
	}

	/**
	 * Handle the import form.
	 */
	public static function handle_import(): void {
		self::guard( 'rm_cc_import_settings' );
		$file = $_FILES['rm_cc_import'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- nonce checked in guard(); file validated below and read as text only.
		$msg  = 'import-error';
		if ( is_array( $file ) && UPLOAD_ERR_OK === (int) $file['error'] && is_uploaded_file( $file['tmp_name'] ) && (int) $file['size'] <= 1048576 ) {
			$result = self::import_json( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.
			$msg    = true === $result ? 'imported' : 'import-error';
		}
		self::done( self::url( 'tools', array( 'rm-cc-msg' => $msg ) ) );
	}
}
