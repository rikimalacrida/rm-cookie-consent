<?php
/**
 * Output buffering of public pages: final HTML goes through HtmlBlocker.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Page output rewriter.
 */
final class OutputBuffer {

	/**
	 * Services found on this page, written after the response (see flush_detected()).
	 *
	 * @var array{keys: string[], url: string}|null
	 */
	private static $pending = null;

	/**
	 * Register hooks.
	 *
	 * The buffer opens last, so it is the innermost one and sees the page before the
	 * buffers of optimizers such as WP Rocket (priority 2), which delay every script.
	 */
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), PHP_INT_MAX );
	}

	/**
	 * Whether this request should be buffered.
	 */
	public static function should_start(): bool {
		return Context::is_public_page() && (bool) Settings::get( 'blocking.auto_block', true );
	}

	/**
	 * Start buffering (template_redirect, last).
	 */
	public static function start(): void {
		if ( self::should_start() ) {
			ob_start( array( self::class, 'callback' ) );
		}
	}

	/**
	 * Output buffer callback; never breaks the page.
	 *
	 * @param string $html Buffer.
	 */
	public static function callback( $html ): string {
		try {
			$out = self::filter( (string) $html, null );
			if ( null !== self::$pending ) {
				// Never write options (and fire their hooks) from inside an output handler.
				register_shutdown_function( array( self::class, 'flush_detected' ) );
			}
			return $out;
		} catch ( \Throwable $e ) {
			return (string) $html;
		}
	}

	/**
	 * Rewrite an HTML response and record detected services.
	 *
	 * @param string     $html    Response body.
	 * @param array|null $headers Response headers (null: headers_list()).
	 */
	public static function filter( string $html, ?array $headers ): string {
		if ( '' === trim( $html ) || ! self::is_html( $html, null === $headers ? headers_list() : $headers ) ) {
			return $html;
		}
		$blocker = new HtmlBlocker( Services::catalog(), array( Services::class, 'category_for' ) );
		$result  = $blocker->rewrite( $html );
		$found   = array_filter(
			$result->found(),
			static function ( $key ) {
				return 0 !== strpos( $key, 'custom' );
			}
		);
		if ( $found && self::may_record() ) {
			self::$pending = array(
				'keys' => array_values( $found ),
				'url'  => self::current_url(),
			);
		}
		return $result->html();
	}

	/**
	 * Record the services found on this page (after the response has been built).
	 */
	public static function flush_detected(): void {
		if ( null === self::$pending ) {
			return;
		}
		$pending       = self::$pending;
		self::$pending = null;
		Services::record_detected( $pending['keys'], $pending['url'] );
	}

	/**
	 * Detection is a suggestion to the admin, so it only comes from pages a visitor cannot
	 * shape: no query string (search terms, tracking parameters), no search, no 404.
	 * Blocking itself applies to every page.
	 */
	private static function may_record(): bool {
		$query = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' !== $query || false !== strpos( $uri, '?' ) ) {
			return false;
		}
		return ! is_search() && ! is_404();
	}

	/**
	 * HTML response?
	 *
	 * @param string $body    Body.
	 * @param array  $headers Headers.
	 */
	private static function is_html( string $body, array $headers ): bool {
		foreach ( $headers as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) ) {
				return false !== stripos( $header, 'html' );
			}
		}
		$start = ltrim( $body )[0] ?? '';
		return '{' !== $start && '[' !== $start;
	}

	/**
	 * Current page URL on the site's own scheme and host.
	 */
	private static function current_url(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$home = wp_parse_url( home_url() );
		$base = ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return $base . '/' . ltrim( (string) $uri, '/' );
	}
}
