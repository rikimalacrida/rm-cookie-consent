<?php
/**
 * Shortcodes: [rm_cookie_table] and [rm_cookie_preferences].
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode registration.
 */
final class Shortcodes {

	/**
	 * Register.
	 */
	public static function boot(): void {
		add_shortcode( 'rm_cookie_table', array( self::class, 'table' ) );
		add_shortcode( 'rm_cookie_preferences', array( self::class, 'preferences' ) );
	}

	/**
	 * Cookie table.
	 */
	public static function table(): string {
		return CookieTable::render();
	}

	/**
	 * Link that reopens the preferences.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function preferences( $atts ): string {
		$atts = shortcode_atts(
			array(
				'text'  => __( 'Cookie preferences', 'rm-cookie-consent' ),
				'class' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rm_cookie_preferences'
		);
		return self::link( (string) $atts['text'], (string) $atts['class'] );
	}

	/**
	 * The link markup (shared with the Elementor widget).
	 *
	 * @param string $text  Text.
	 * @param string $extra Extra classes.
	 */
	public static function link( string $text, string $extra = '' ): string {
		$classes = array_filter( array_merge( array( 'rm-open-cookie-preferences' ), array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( $extra ) ) ) ) );
		return '<a href="#preferenze-cookie" class="' . esc_attr( implode( ' ', $classes ) ) . '">' . esc_html( $text ) . '</a>';
	}
}
