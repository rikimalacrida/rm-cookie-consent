<?php
/**
 * Site analysis: tokens for the scan mode, classification of what the scan found.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * The analysis runs in the administrator's browser (pages in iframes, in scan mode);
 * this class issues the token that enables scan mode and judges the results.
 */
final class Scanner {

	const TOKEN_PREFIX = 'rm_cc_scan_';
	const TOKEN_TTL    = HOUR_IN_SECONDS;

	/**
	 * A token that lets the current user open pages in scan mode for an hour.
	 */
	public static function token(): string {
		$token = strtolower( wp_generate_password( 24, false, false ) );
		set_transient( self::TOKEN_PREFIX . $token, get_current_user_id(), self::TOKEN_TTL );
		return $token;
	}

	/**
	 * Whether a token belongs to the current user.
	 *
	 * @param string $token Token.
	 */
	public static function valid_token( string $token ): bool {
		if ( '' === $token || ! get_current_user_id() ) {
			return false;
		}
		return (int) get_transient( self::TOKEN_PREFIX . $token ) === get_current_user_id();
	}
}
