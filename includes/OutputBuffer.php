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
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 0 );
	}

	/**
	 * Whether this request should be buffered.
	 */
	public static function should_start(): bool {
		return Context::is_public_page() && (bool) Settings::get( 'blocking.auto_block', true );
	}

	/**
	 * Start buffering (template_redirect, priority 0).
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
			return self::filter( (string) $html, null );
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
		if ( $found ) {
			Services::record_detected( array_values( $found ), self::current_url() );
		}
		return $result->html();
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
