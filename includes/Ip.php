<?php
/**
 * IP address helpers.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Client IP detection and anonymization.
 */
final class Ip {

	/**
	 * Anonymize: IPv4 keeps 3 bytes, IPv6 keeps 48 bits. '' for invalid input.
	 *
	 * @param string $ip Address.
	 */
	public static function anonymize( string $ip ): string {
		$ip = trim( $ip );
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return (string) preg_replace( '/\.\d+$/', '.0', $ip );
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return '';
		}
		if ( preg_match( '/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m ) ) {
			return '::ffff:' . self::anonymize( $m[1] );
		}
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return '';
		}
		$packed = substr( $packed, 0, 6 ) . str_repeat( "\0", 10 );
		return (string) inet_ntop( $packed );
	}

	/**
	 * Client address. Proxy headers are trusted only via the rm_cc_trust_proxy_headers filter.
	 */
	public static function client(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( apply_filters( 'rm_cc_trust_proxy_headers', false ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$list  = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$first = trim( $list[0] );
			if ( false !== filter_var( $first, FILTER_VALIDATE_IP ) ) {
				$ip = $first;
			}
		}
		return $ip;
	}
}
