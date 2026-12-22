<?php
/**
 * Form field helpers for the settings pages. Names follow rm_cc_settings[group][key].
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Field renderers (echo).
 */
final class Fields {

	/**
	 * Whether fields render disabled (agency lock).
	 *
	 * @var bool
	 */
	public static $disabled = false;

	/**
	 * Input name for a dotted path, e.g. "design.primary".
	 *
	 * @param string $path Dotted path.
	 */
	public static function name( string $path ): string {
		$parts = explode( '.', $path );
		return Settings::OPTION . '[' . implode( '][', $parts ) . ']';
	}

	/**
	 * Input id for a dotted path.
	 *
	 * @param string $path Dotted path.
	 */
	public static function id( string $path ): string {
		return 'rm-cc-' . str_replace( array( '.', '_' ), '-', $path );
	}

	/**
	 * Current value for a dotted path.
	 *
	 * @param string $path Dotted path.
	 * @return mixed
	 */
	private static function value( string $path ) {
		return Settings::get( $path );
	}

	/**
	 * Disabled attribute.
	 */
	private static function dis(): string {
		return self::$disabled ? ' disabled' : '';
	}

	/**
	 * Description line.
	 *
	 * @param string $help Help text.
	 */
	private static function help( string $help ): void {
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
	}

	/**
	 * Text input.
	 *
	 * @param string $path Dotted path.
	 * @param string $help Help text.
	 */
	public static function text( string $path, string $help = '' ): void {
		printf( '<input type="text" class="regular-text" id="%s" name="%s" value="%s"%s>', esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), esc_attr( (string) self::value( $path ) ), self::dis() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		self::help( $help );
	}

	/**
	 * Textarea.
	 *
	 * @param string $path Dotted path.
	 * @param string $help Help text.
	 * @param int    $rows Rows.
	 */
	public static function textarea( string $path, string $help = '', int $rows = 3 ): void {
		printf( '<textarea class="large-text" rows="%d" id="%s" name="%s"%s>%s</textarea>', (int) $rows, esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), self::dis(), esc_textarea( (string) self::value( $path ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		self::help( $help );
	}

	/**
	 * Color input (wp-color-picker).
	 *
	 * @param string $path Dotted path.
	 */
	public static function color( string $path ): void {
		printf( '<input type="text" class="rm-cc-color" id="%s" name="%s" value="%s" data-default-color="%s"%s>', esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), esc_attr( (string) self::value( $path ) ), esc_attr( (string) self::default( $path ) ), self::dis() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
	}

	/**
	 * Default value for a dotted path.
	 *
	 * @param string $path Dotted path.
	 * @return mixed
	 */
	private static function default( string $path ) {
		$value = Settings::defaults();
		foreach ( explode( '.', $path ) as $part ) {
			$value = is_array( $value ) && isset( $value[ $part ] ) ? $value[ $part ] : null;
		}
		return $value;
	}

	/**
	 * Select.
	 *
	 * @param string $path    Dotted path.
	 * @param array  $options value => label.
	 * @param string $help    Help text.
	 */
	public static function select( string $path, array $options, string $help = '' ): void {
		$current = (string) self::value( $path );
		printf( '<select id="%s" name="%s"%s>', esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), self::dis() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::help( $help );
	}

	/**
	 * Checkbox; registers its path in _bools so an unchecked box saves false.
	 *
	 * @param string $path  Dotted path.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	public static function checkbox( string $path, string $label, string $help = '' ): void {
		printf( '<input type="hidden" name="%s[_bools][]" value="%s">', esc_attr( Settings::OPTION ), esc_attr( $path ) );
		printf( '<label for="%s"><input type="checkbox" id="%s" name="%s" value="1"%s%s> %s</label>', esc_attr( self::id( $path ) ), esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), checked( (bool) self::value( $path ), true, false ), self::dis(), esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		self::help( $help );
	}

	/**
	 * Number input.
	 *
	 * @param string $path Dotted path.
	 * @param int    $min  Min.
	 * @param int    $max  Max.
	 * @param string $help Help text.
	 */
	public static function number( string $path, int $min, int $max, string $help = '' ): void {
		printf( '<input type="number" class="small-text" id="%s" name="%s" value="%d" min="%d" max="%d"%s>', esc_attr( self::id( $path ) ), esc_attr( self::name( $path ) ), (int) self::value( $path ), (int) $min, (int) $max, self::dis() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		self::help( $help );
	}

	/**
	 * Page select.
	 *
	 * @param string $path Dotted path.
	 * @param string $help Help text.
	 */
	public static function page_select( string $path, string $help = '' ): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- 'echo' => 0: returns markup.
		$html = wp_dropdown_pages(
			array(
				'name'              => self::name( $path ),
				'id'                => self::id( $path ),
				'selected'          => (int) self::value( $path ),
				'show_option_none'  => __( '— None —', 'rm-cookie-consent' ),
				'option_none_value' => '0',
				'echo'              => 0,
			)
		);
		// phpcs:enable
		if ( '' === (string) $html ) {
			echo '<p class="description">' . esc_html__( 'There are no pages yet: create the cookie policy page first.', 'rm-cookie-consent' ) . '</p>';
			return;
		}
		if ( self::$disabled ) {
			$html = str_replace( '<select ', '<select disabled ', (string) $html );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated markup.
		self::help( $help );
	}
}
