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

	const TOKEN_PREFIX  = 'rm_cc_scan_';
	const TOKEN_TTL     = HOUR_IN_SECONDS;
	const REPORT_OPTION = 'rm_cc_scan_report';
	const MAX_PAGES     = 30;
	const MAX_URLS      = 400;
	const MAX_COOKIES   = 200;

	/**
	 * Cookies of WordPress itself and of common shop basics (always technical).
	 */
	const WORDPRESS_COOKIES = '~^(?:wordpress_|wp-settings-|wp_lang$|comment_author_|wp-postpass_|wp_consent_|woocommerce_(?:cart_hash|items_in_cart)$|wp_woocommerce_session_)~';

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

	/**
	 * Last saved report, or null.
	 */
	public static function report(): ?array {
		$report = get_option( self::REPORT_OPTION, null );
		return is_array( $report ) ? $report : null;
	}

	/**
	 * Judge what the browser found, record the services, save and return the report.
	 *
	 * Input: pages[] {url, services[] (data-rm-service keys on the page before consent),
	 * before[] and after[] (addresses of external files loaded without and with consent)},
	 * cookies[] (names readable by the page after accepting everything).
	 *
	 * @param array $input Decoded JSON.
	 */
	public static function analyse( array $input ): array {
		$catalog  = Services::catalog();
		$known    = self::known_services();
		$home     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$pages    = array();
		$services = array();
		$before   = array();
		$unknown  = array();
		foreach ( array_slice( (array) ( $input['pages'] ?? array() ), 0, self::MAX_PAGES ) as $page ) {
			$url = is_array( $page ) ? self::clean_url( $page['url'] ?? '' ) : '';
			if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( $home ) ) {
				continue;
			}
			$pages[] = $url;
			$found   = array();
			foreach ( array_slice( (array) ( $page['services'] ?? array() ), 0, self::MAX_URLS ) as $key ) {
				$found[] = is_string( $key ) ? $key : '';
			}
			foreach ( self::external( $page['after'] ?? array(), $home ) as $file ) {
				$key = $catalog->match_url( $file );
				if ( null === $key ) {
					$unknown[ (string) wp_parse_url( $file, PHP_URL_HOST ) ] = true;
				} else {
					$found[] = $key;
				}
			}
			foreach ( array_unique( $found ) as $key ) {
				if ( isset( $known[ $key ] ) ) {
					$services[ $key ][] = $url;
				}
			}
			foreach ( self::external( $page['before'] ?? array(), $home ) as $file ) {
				$host                       = (string) wp_parse_url( $file, PHP_URL_HOST );
				$key                        = $catalog->match_url( $file );
				$before[ $host ]['keys'][]  = null === $key ? '' : $key;
				$before[ $host ]['pages'][] = $url;
			}
		}
		foreach ( $services as $key => $where ) {
			Services::record_detected( array( $key ), $where[0] );
		}
		$found_keys = array_keys( $services );
		$report     = array(
			'time'          => time(),
			'pages'         => $pages,
			'services'      => array(),
			'before'        => array(),
			'unknown_hosts' => array(),
			'cookies'       => self::classify_cookies( (array) ( $input['cookies'] ?? array() ) ),
			'stale'         => array(),
			'skipped'       => array(),
		);
		foreach ( array_slice( (array) ( $input['skipped'] ?? array() ), 0, self::MAX_PAGES ) as $url ) {
			$url = self::clean_url( $url );
			if ( '' !== $url && strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( $home ) ) {
				$report['skipped'][] = $url;
			}
		}
		// "Not found now" only means something when every page was analysed, and only for services
		// first seen on one of those pages: elsewhere the analysis simply did not look.
		if ( $pages && ! $report['skipped'] ) {
			foreach ( Services::detected() as $key => $info ) {
				$seen = self::clean_url( is_array( $info ) ? ( $info['url'] ?? '' ) : '' );
				if ( ! in_array( $key, $found_keys, true ) && in_array( $seen, $pages, true ) ) {
					$report['stale'][] = (string) $key;
				}
			}
		}
		foreach ( $services as $key => $where ) {
			$report['services'][] = array(
				'key'      => $key,
				'name'     => $known[ $key ],
				'category' => Services::category_for( $key ),
				'pages'    => array_values( array_unique( $where ) ),
			);
		}
		foreach ( $before as $host => $info ) {
			// Every file counts: one file that is not of a necessary service makes the host a problem.
			$problem = false;
			foreach ( $info['keys'] as $file_key ) {
				if ( '' === $file_key || 'necessary' !== Services::category_for( $file_key ) ) {
					$problem = true;
				}
			}
			$keys  = array_values( array_unique( array_filter( $info['keys'] ) ) );
			$key   = (string) ( $keys[0] ?? '' );
			$names = array();
			foreach ( $keys as $k ) {
				$names[] = $known[ $k ] ?? $k;
			}
			$report['before'][] = array(
				'host'     => $host,
				'service'  => $key,
				'name'     => implode( ', ', $names ),
				'category' => '' === $key ? '' : Services::category_for( $key ),
				'problem'  => $problem,
				'pages'    => array_values( array_unique( $info['pages'] ) ),
			);
		}
		$report['unknown_hosts'] = array_values( array_diff( array_keys( $unknown ), array_keys( $before ) ) );
		update_option( self::REPORT_OPTION, $report, false );
		return $report;
	}

	/**
	 * Classify cookie names: a known service, WordPress core (source "core"), this plugin or unknown.
	 *
	 * @param array $names Cookie names.
	 * @return array<int, array{name:string, service:string, service_name:string, category:string, source:string}>
	 */
	public static function classify_cookies( array $names ): array {
		$patterns = array();
		foreach ( Services::catalog()->all() as $key => $entry ) {
			foreach ( $entry['cookies'] as $cookie ) {
				$patterns[] = array( (string) $cookie['name'], $key, $entry['name'] );
			}
		}
		foreach ( (array) Settings::get( 'blocking.custom_services', array() ) as $svc ) {
			foreach ( (array) $svc['cookies'] as $cookie ) {
				$patterns[] = array( (string) $cookie['name'], 'custom-' . $svc['id'], (string) $svc['name'] );
			}
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( $names, 0, self::MAX_COOKIES ) as $name ) {
			if ( ! is_string( $name ) || ! preg_match( '~^[!#$%&\'*+\-.^_`|\~0-9A-Za-z]{1,200}$~', $name ) || isset( $seen[ $name ] ) ) {
				continue;
			}
			$seen[ $name ] = true;
			$row           = array(
				'name'         => $name,
				'service'      => '',
				'service_name' => '',
				'category'     => '',
				'source'       => 'unknown',
			);
			if ( 'rm_consent' === $name ) {
				$row['source']   = 'plugin';
				$row['category'] = 'necessary';
			} elseif ( preg_match( self::WORDPRESS_COOKIES, $name ) ) {
				$row['source']   = 'core';
				$row['category'] = 'necessary';
			} else {
				foreach ( $patterns as $pattern ) {
					if ( self::name_matches( $pattern[0], $name ) ) {
						$row['source']       = 'catalog';
						$row['service']      = $pattern[1];
						$row['service_name'] = $pattern[2];
						$row['category']     = Services::category_for( $pattern[1] );
						break;
					}
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Cookie name against a pattern where * stands for any text.
	 *
	 * @param string $pattern Pattern, e.g. _ga_*.
	 * @param string $name    Name.
	 */
	private static function name_matches( string $pattern, string $name ): bool {
		if ( false === strpos( $pattern, '*' ) ) {
			return $pattern === $name;
		}
		$regex = '~^' . str_replace( '\\*', '.*', preg_quote( $pattern, '~' ) ) . '$~';
		return (bool) preg_match( $regex, $name );
	}

	/**
	 * Keys a report may name, with their display names: catalog services (not automatic
	 * ones) and the site's custom rules and services.
	 *
	 * @return array<string, string>
	 */
	private static function known_services(): array {
		$known = array();
		foreach ( Services::catalog()->all() as $key => $entry ) {
			if ( empty( $entry['auto'] ) ) {
				$known[ $key ] = $entry['name'];
			}
		}
		foreach ( Services::active() as $svc ) {
			if ( 'custom' === $svc['source'] ) {
				$known[ $svc['key'] ] = $svc['name'];
			}
		}
		return $known;
	}

	/**
	 * Valid http(s) addresses on another host.
	 *
	 * @param mixed  $urls Addresses.
	 * @param string $home Site host.
	 * @return string[]
	 */
	private static function external( $urls, string $home ): array {
		$out = array();
		foreach ( array_slice( (array) $urls, 0, self::MAX_URLS ) as $url ) {
			$url  = self::clean_url( $url );
			$host = '' === $url ? '' : strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' !== $host && strtolower( $home ) !== $host ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * An http(s) address with a host, or ''.
	 *
	 * @param mixed $url Input.
	 */
	private static function clean_url( $url ): string {
		if ( ! is_string( $url ) || strlen( $url ) > 2000 || ! preg_match( '~^https?://~i', $url ) ) {
			return '';
		}
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		return '' !== $clean && wp_parse_url( $clean, PHP_URL_HOST ) ? $clean : '';
	}
}
