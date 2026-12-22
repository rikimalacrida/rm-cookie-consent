<?php
/**
 * Where are we? Decides whether the visitor-facing layer runs.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Request context checks.
 */
final class Context {

	/**
	 * A public page shown to a visitor (not admin, editor, API, feed, sitemap or a POST).
	 */
	public static function is_public_page(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( is_feed() || get_query_var( 'sitemap' ) || is_customize_preview() || is_robots() || is_trackback() ) {
			return false;
		}
		$public = ! self::is_elementor_editing();
		/**
		 * Filters whether the consent layer runs on this request.
		 *
		 * @param bool $public Default decision.
		 */
		return (bool) apply_filters( 'rm_cc_is_public_page', $public );
	}

	/**
	 * Site analysis mode of this request: 'deny' (as a visitor who has not chosen yet),
	 * 'accept' (as one who accepted everything) or null. Only for administrators with
	 * their own scan token, so a link cannot change what a visitor gets.
	 */
	public static function scan_mode(): ?string {
		if ( null !== self::$scan ) {
			return self::$scan;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the scan token is checked instead.
		if ( ! isset( $_GET['rm_cc_scan'], $_GET['rm_cc_scan_mode'] ) ) {
			return null;
		}
		$mode  = sanitize_key( wp_unslash( $_GET['rm_cc_scan_mode'] ) );
		$token = sanitize_key( wp_unslash( $_GET['rm_cc_scan'] ) );
		// phpcs:enable
		if ( ! in_array( $mode, array( 'deny', 'accept' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		return Scanner::valid_token( $token ) ? $mode : null;
	}

	/**
	 * Mode found by boot_scan() for this request (the administrator is dropped afterwards).
	 *
	 * @var string|null
	 */
	private static $scan = null;

	/**
	 * Start a site analysis request (init, very early): remember the mode, then render the page
	 * as a visitor sees it (plugins that hide tracking from administrators print it), and keep
	 * the response out of every page cache.
	 *
	 * @param bool $reset Forget the mode (tests).
	 */
	public static function boot_scan( bool $reset = false ): void {
		if ( $reset ) {
			self::$scan = null;
			return;
		}
		$mode = self::scan_mode();
		if ( null === $mode ) {
			return;
		}
		self::$scan = $mode;
		wp_set_current_user( 0 );
		if ( ! headers_sent() ) {
			nocache_headers();
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'rm-cookie-consent site analysis' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}

	/**
	 * Elementor editor, its preview iframe, or its preview mode.
	 */
	public static function is_elementor_editing(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only context detection.
		// Only for people who can edit: anyone can add these parameters to a public URL.
		if ( ( isset( $_GET['elementor-preview'] ) || ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) ) && current_user_can( 'edit_posts' ) ) {
			return true;
		}
		// phpcs:enable
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ) {
			$elementor = \Elementor\Plugin::$instance;
			if ( isset( $elementor->preview ) && method_exists( $elementor->preview, 'is_preview_mode' ) && $elementor->preview->is_preview_mode() ) {
				return true;
			}
			if ( isset( $elementor->editor ) && method_exists( $elementor->editor, 'is_edit_mode' ) && $elementor->editor->is_edit_mode() ) {
				return true;
			}
		}
		return false;
	}
}
