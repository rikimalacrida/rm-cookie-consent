<?php
/**
 * Public REST endpoint that records a visitor's choice.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * POST /rm-cc/v1/consent.
 */
final class Rest {

	const NAMESPACE_V1       = 'rm-cc/v1';
	const METHODS            = array( 'banner', 'preferences', 'placeholder', 'close', 'info' );
	const MAX_BODY           = 4096;
	const ID_RATE_LIMIT      = 10;
	const NETWORK_RATE_LIMIT = 240;

	/**
	 * Register routes (rest_api_init).
	 */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE_V1,
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_scan' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Save the results of a site analysis run in the administrator's browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_scan( \WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > 2 * MB_IN_BYTES ) {
			return self::error( 'Body too large.', 400 );
		}
		$body = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return self::error( 'Invalid JSON.', 400 );
		}
		return new \WP_REST_Response( Scanner::analyse( $body ), 200 );
	}

	/**
	 * Error response.
	 *
	 * @param string $message Message.
	 * @param int    $status  Status.
	 */
	private static function error( string $message, int $status ): \WP_Error {
		return new \WP_Error( 'rm_cc_invalid', $message, array( 'status' => $status ) );
	}

	/**
	 * Handle a consent record.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return self::error( 'Body too large.', 400 );
		}
		$body = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return self::error( 'Invalid JSON.', 400 );
		}

		$consent_id = isset( $body['consent_id'] ) ? strtolower( (string) $body['consent_id'] ) : '';
		if ( ! wp_is_uuid( $consent_id, 4 ) ) {
			return self::error( 'Invalid consent_id.', 400 );
		}
		$categories = $body['categories'] ?? null;
		if ( ! is_array( $categories ) ) {
			return self::error( 'Invalid categories.', 400 );
		}
		$accepted = array( 'necessary' );
		foreach ( $categories as $cat => $value ) {
			if ( ! in_array( $cat, Settings::CATEGORIES, true ) || 'necessary' === $cat || ! is_bool( $value ) ) {
				return self::error( 'Invalid category.', 400 );
			}
			if ( $value ) {
				$accepted[] = $cat;
			}
		}
		$method = (string) ( $body['method'] ?? '' );
		if ( ! in_array( $method, self::METHODS, true ) ) {
			return self::error( 'Invalid method.', 400 );
		}
		$url = esc_url_raw( (string) ( $body['url'] ?? '' ) );
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return self::error( 'Invalid url.', 400 );
		}

		$ip = Ip::anonymize( Ip::client() );
		// Per browser (consent id) and, much higher, per anonymized network: many real visitors
		// share a /24 behind mobile carriers and offices, and each of their choices must be logged.
		// Fixed one-minute windows: the key changes every minute, so a busy minute never
		// stretches into the next one (set_transient() renews the expiry on every write).
		/**
		 * Rate-limit window id (default: the current minute).
		 *
		 * @param int $window Window id.
		 */
		$window = (int) apply_filters( 'rm_cc_rate_window', (int) floor( time() / MINUTE_IN_SECONDS ) );
		$limits = array(
			'rm_cc_rl_id_' . md5( $consent_id ) . '_' . $window => self::ID_RATE_LIMIT,
			'rm_cc_rl_' . md5( $ip ) . '_' . $window => (int) apply_filters( 'rm_cc_network_rate_limit', self::NETWORK_RATE_LIMIT ),
		);
		foreach ( $limits as $key => $max ) {
			if ( (int) get_transient( $key ) >= $max ) {
				return self::error( 'Too many requests.', 429 );
			}
		}
		foreach ( array_keys( $limits ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, 2 * MINUTE_IN_SECONDS );
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		ConsentLog::insert(
			array(
				'consent_id'  => $consent_id,
				'revision'    => max( 1, (int) ( $body['revision'] ?? 1 ) ),
				'snapshot_id' => max( 0, (int) ( $body['snapshot'] ?? 0 ) ),
				'method'      => $method,
				'accepted'    => implode( ',', array_intersect( Settings::CATEGORIES, $accepted ) ),
				'url'         => substr( self::page_only( $url ), 0, 2048 ),
				'ip'          => $ip,
				'browser'     => UserAgent::summarize( $ua ),
			)
		);

		return new \WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Scheme, host and path of a URL: query strings can carry e-mail addresses, order keys
	 * and click ids, which a consent record does not need.
	 *
	 * @param string $url URL.
	 */
	private static function page_only( string $url ): string {
		$parts = wp_parse_url( $url );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . $port . ( $parts['path'] ?? '/' );
	}
}
