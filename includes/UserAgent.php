<?php
/**
 * User agent summary (browser + system only, never the full string).
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * User agent reducer.
 */
final class UserAgent {

	const BROWSERS = array(
		'Edge'             => 'Edg(?:e|A|iOS)?/(\d+)',
		'Samsung Internet' => 'SamsungBrowser/(\d+)',
		'Opera'            => '(?:OPR|Opera)/(\d+)',
		'Firefox'          => '(?:Firefox|FxiOS)/(\d+)',
		'Chrome'           => '(?:Chrome|CriOS)/(\d+)',
		'Safari'           => 'Version/(\d+)[.\d]* (?:Mobile/\S+ )?Safari/',
	);

	const SYSTEMS = array(
		'iOS'     => 'iPhone|iPad|iPod',
		'Android' => 'Android',
		'Windows' => 'Windows',
		'macOS'   => 'Macintosh|Mac OS X',
		'Linux'   => 'Linux|X11',
	);

	/**
	 * E.g. "Chrome 131 / Windows"; "Altro" for bots and unknown agents.
	 *
	 * @param string $ua User agent.
	 */
	public static function summarize( string $ua ): string {
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|headless/i', $ua ) ) {
			return 'Altro';
		}
		$browser = '';
		foreach ( self::BROWSERS as $name => $pattern ) {
			if ( preg_match( '~' . $pattern . '~', $ua, $m ) ) {
				$browser = $name . ' ' . $m[1];
				break;
			}
		}
		if ( '' === $browser ) {
			return 'Altro';
		}
		foreach ( self::SYSTEMS as $name => $pattern ) {
			if ( preg_match( '~' . $pattern . '~', $ua ) ) {
				return substr( $browser . ' / ' . $name, 0, 40 );
			}
		}
		return substr( $browser, 0, 40 );
	}
}
