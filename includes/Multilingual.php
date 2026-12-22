<?php
/**
 * Polylang support (WPML reads wpml-config.xml).
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the visitor texts with Polylang and translates them on output.
 */
final class Multilingual {

	const GROUP = 'Cookie Consent';

	/**
	 * Hooks.
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_strings' ), 20 );
		add_filter( 'rm_cc_texts', array( self::class, 'translate' ) );
	}

	/**
	 * Register each text with Polylang's string translations.
	 */
	public static function register_strings(): void {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		foreach ( Settings::get( 'texts' ) as $key => $value ) {
			pll_register_string( $key, (string) $value, self::GROUP, in_array( $key, Settings::RICH_TEXTS, true ) || false !== strpos( $key, '_desc' ) );
		}
	}

	/**
	 * Translate the texts with Polylang when it is active.
	 *
	 * @param array $texts Texts.
	 */
	public static function translate( array $texts ): array {
		if ( ! function_exists( 'pll__' ) ) {
			return $texts;
		}
		foreach ( $texts as $key => $value ) {
			$texts[ $key ] = pll__( (string) $value );
		}
		return $texts;
	}
}
