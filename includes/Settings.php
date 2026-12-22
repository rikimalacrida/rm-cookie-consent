<?php
/**
 * Settings schema, defaults, reading and sanitization.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * All plugin settings live in one option, `rm_cc_settings`.
 */
final class Settings {

	const OPTION     = 'rm_cc_settings';
	const CATEGORIES = array( 'necessary', 'preferences', 'statistics', 'marketing' );
	const LOCKABLE   = array( 'blocking', 'consent' );

	const LAYOUTS   = array( 'box', 'bar', 'modal' );
	const POSITIONS = array( 'bottom-left', 'bottom-right' );
	const GTM_MODES = array( 'after_consent', 'consent_mode' );

	/** Text keys that accept a little HTML (links, emphasis). */
	const RICH_TEXTS = array( 'banner_text', 'prefs_text', 'info_text', 'cat_necessary_desc', 'cat_preferences_desc', 'cat_statistics_desc', 'cat_marketing_desc' );

	const MAX_CODE_LENGTH = 20000;

	/**
	 * Default values.
	 */
	public static function defaults(): array {
		return array(
			'layout'                   => 'box',
			'position'                 => 'bottom-left',
			'show_close'               => true,
			'floating_icon'            => false,
			'policy_page_id'           => 0,
			'texts'                    => self::default_texts(),
			'design'                   => array(
				'primary'               => '#1F4E79',
				'on_primary'            => '#FFFFFF',
				'background'            => '#FFFFFF',
				'text'                  => '#1B2430',
				'border'                => '#D5DAE1',
				'radius'                => 8,
				'font_family'           => 'inherit',
				'font_size'             => 14,
				'banner_width'          => 440,
				'z_index'               => 99990,
				'use_elementor_globals' => false,
			),
			'consent'                  => array(
				'days'               => 180,
				'consent_mode'       => true,
				'ads_data_redaction' => false,
				'url_passthrough'    => false,
				'gtm_mode'           => 'after_consent',
				'gpc'                => true,
			),
			'blocking'                 => array(
				'auto_block'         => true,
				'enabled_services'   => array(),
				'service_categories' => array(),
				'custom_rules'       => array(),
				'custom_services'    => array(),
				'extra_cookies'      => array(),
			),
			'log'                      => array(
				'retention_months' => 12,
			),
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Default visitor-facing texts (translatable; it_IT ships with the plugin).
	 */
	public static function default_texts(): array {
		return array(
			'banner_title'          => __( 'We respect your privacy', 'rm-cookie-consent' ),
			'banner_text'           => __( 'We use technical cookies and, with your consent, statistics and marketing cookies. You can accept them, reject them or choose which ones to enable.', 'rm-cookie-consent' ),
			'accept'                => __( 'Accept', 'rm-cookie-consent' ),
			'reject'                => __( 'Reject', 'rm-cookie-consent' ),
			'customize'             => __( 'Customize', 'rm-cookie-consent' ),
			'close_label'           => __( 'Close and reject non-necessary cookies', 'rm-cookie-consent' ),
			'policy_link'           => __( 'Cookie policy', 'rm-cookie-consent' ),
			'privacy_link'          => __( 'Privacy policy', 'rm-cookie-consent' ),
			'info_text'             => __( 'This site only uses technical cookies, which it needs to work. We do not use statistics or marketing cookies, so your consent is not needed.', 'rm-cookie-consent' ),
			'info_ok'               => __( 'Got it', 'rm-cookie-consent' ),
			'prefs_title'           => __( 'Cookie preferences', 'rm-cookie-consent' ),
			'prefs_text'            => __( 'Choose which categories to enable. Necessary cookies are always active because the site needs them to work.', 'rm-cookie-consent' ),
			'accept_all'            => __( 'Accept all', 'rm-cookie-consent' ),
			'reject_all'            => __( 'Reject all', 'rm-cookie-consent' ),
			'save'                  => __( 'Save choices', 'rm-cookie-consent' ),
			'always_on'             => __( 'Always active', 'rm-cookie-consent' ),
			'services_label'        => __( 'Services:', 'rm-cookie-consent' ),
			'consent_id_label'      => __( 'Your consent ID:', 'rm-cookie-consent' ),
			/* translators: %s: name of the service, e.g. YouTube. */
			'placeholder_text'      => __( 'This content is provided by %s, which may use cookies. To view it, your consent is needed.', 'rm-cookie-consent' ),
			'placeholder_button'    => __( 'Accept and load', 'rm-cookie-consent' ),
			'cat_necessary_title'   => __( 'Necessary', 'rm-cookie-consent' ),
			'cat_necessary_desc'    => __( 'They make the site work, keep it secure and remember your cookie choice.', 'rm-cookie-consent' ),
			'cat_preferences_title' => __( 'Preferences', 'rm-cookie-consent' ),
			'cat_preferences_desc'  => __( 'They remember settings such as language or embedded content.', 'rm-cookie-consent' ),
			'cat_statistics_title'  => __( 'Statistics', 'rm-cookie-consent' ),
			'cat_statistics_desc'   => __( 'They help us understand how the site is used, in aggregate form.', 'rm-cookie-consent' ),
			'cat_marketing_title'   => __( 'Marketing', 'rm-cookie-consent' ),
			'cat_marketing_desc'    => __( 'They are used to show you relevant advertising on other sites.', 'rm-cookie-consent' ),
		);
	}

	/**
	 * Saved settings merged over defaults.
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Read one value by dotted key, e.g. "design.primary".
	 *
	 * @param string $dotted_key Key path.
	 * @param mixed  $fallback   Returned when the key does not exist.
	 * @return mixed
	 */
	public static function get( string $dotted_key, $fallback = null ) {
		$value = self::all();
		foreach ( explode( '.', $dotted_key ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return $fallback;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Whether a top-level group is locked by the agency constant.
	 *
	 * @param string $top_key Top-level key.
	 */
	public static function is_locked( string $top_key ): bool {
		return defined( 'RM_CC_LOCK_ADVANCED' ) && RM_CC_LOCK_ADVANCED && in_array( $top_key, self::LOCKABLE, true );
	}

	/**
	 * Sanitize a (possibly partial) submission and merge it into the current settings.
	 *
	 * @param array $input   Raw input (one tab or a full import).
	 * @param array $current Current settings.
	 */
	public static function sanitize( array $input, array $current ): array {
		$out   = self::merge( self::defaults(), $current );
		$bools = isset( $input['_bools'] ) && is_array( $input['_bools'] ) ? array_map( 'strval', $input['_bools'] ) : array();
		unset( $input['_bools'] );

		foreach ( $bools as $path ) {
			$parts = explode( '.', $path );
			if ( self::is_locked( $parts[0] ) ) {
				continue;
			}
			if ( 1 === count( $parts ) && ! isset( $input[ $parts[0] ] ) ) {
				$input[ $parts[0] ] = false;
			} elseif ( 2 === count( $parts ) && ! isset( $input[ $parts[0] ][ $parts[1] ] ) ) {
				$input[ $parts[0] ]              = isset( $input[ $parts[0] ] ) && is_array( $input[ $parts[0] ] ) ? $input[ $parts[0] ] : array();
				$input[ $parts[0] ][ $parts[1] ] = false;
			}
		}

		if ( isset( $input['layout'] ) ) {
			$out['layout'] = self::enum( $input['layout'], self::LAYOUTS, 'box' );
		}
		if ( isset( $input['position'] ) ) {
			$out['position'] = self::enum( $input['position'], self::POSITIONS, 'bottom-left' );
		}
		foreach ( array( 'show_close', 'floating_icon', 'delete_data_on_uninstall' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$out[ $flag ] = self::bool( $input[ $flag ] );
			}
		}
		if ( isset( $input['policy_page_id'] ) ) {
			$out['policy_page_id'] = absint( $input['policy_page_id'] );
		}

		$groups = array( 'texts', 'design', 'consent', 'blocking', 'log' );
		foreach ( $groups as $group ) {
			if ( ! isset( $input[ $group ] ) || ! is_array( $input[ $group ] ) || self::is_locked( $group ) ) {
				continue;
			}
			$out[ $group ] = self::{'sanitize_' . $group}( $input[ $group ], $out[ $group ] );
		}

		// Texts equal to the default are not stored, so they follow the site language.
		$out['texts'] = array_diff_assoc( $out['texts'], self::default_texts() );
		if ( array() === $out['texts'] ) {
			unset( $out['texts'] );
		}

		return $out;
	}

	/**
	 * Visitor texts for output: saved over defaults, then translated by multilingual plugins.
	 */
	public static function texts(): array {
		return (array) apply_filters( 'rm_cc_texts', (array) self::get( 'texts' ) );
	}

	/**
	 * Texts group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_texts( array $in, array $cur ): array {
		foreach ( array_keys( self::default_texts() ) as $key ) {
			if ( ! isset( $in[ $key ] ) || ! is_scalar( $in[ $key ] ) ) {
				continue;
			}
			$value = (string) $in[ $key ];
			if ( in_array( $key, self::RICH_TEXTS, true ) ) {
				$cur[ $key ] = wp_kses(
					$value,
					array(
						'a'      => array(
							'href'   => true,
							'target' => true,
							'rel'    => true,
						),
						'strong' => array(),
						'em'     => array(),
						'br'     => array(),
					)
				);
			} else {
				$cur[ $key ] = sanitize_text_field( $value );
			}
		}
		if ( false === strpos( $cur['placeholder_text'], '%s' ) ) {
			$cur['placeholder_text'] = self::default_texts()['placeholder_text'];
		}
		return $cur;
	}

	/**
	 * Design group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_design( array $in, array $cur ): array {
		foreach ( array( 'primary', 'on_primary', 'background', 'text', 'border' ) as $color ) {
			if ( isset( $in[ $color ] ) ) {
				$clean         = sanitize_hex_color( (string) $in[ $color ] );
				$cur[ $color ] = $clean ? $clean : $cur[ $color ];
			}
		}
		$ranges = array(
			'radius'       => array( 0, 32 ),
			'font_size'    => array( 12, 20 ),
			'banner_width' => array( 280, 720 ),
			'z_index'      => array( 1, 2147483647 ),
		);
		foreach ( $ranges as $key => $range ) {
			if ( isset( $in[ $key ] ) ) {
				$cur[ $key ] = self::clamp( $in[ $key ], $range[0], $range[1] );
			}
		}
		if ( isset( $in['font_family'] ) ) {
			$font               = trim( preg_replace( '/[^A-Za-z0-9 ,"\'\-]/', '', sanitize_text_field( (string) $in['font_family'] ) ) );
			$cur['font_family'] = '' === $font ? 'inherit' : $font;
		}
		if ( array_key_exists( 'use_elementor_globals', $in ) ) {
			$cur['use_elementor_globals'] = self::bool( $in['use_elementor_globals'] );
		}
		return $cur;
	}

	/**
	 * Consent group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_consent( array $in, array $cur ): array {
		if ( isset( $in['days'] ) ) {
			$cur['days'] = self::clamp( $in['days'], 1, 365 );
		}
		foreach ( array( 'consent_mode', 'ads_data_redaction', 'url_passthrough', 'gpc' ) as $flag ) {
			if ( array_key_exists( $flag, $in ) ) {
				$cur[ $flag ] = self::bool( $in[ $flag ] );
			}
		}
		if ( isset( $in['gtm_mode'] ) ) {
			$cur['gtm_mode'] = self::enum( $in['gtm_mode'], self::GTM_MODES, 'after_consent' );
		}
		return $cur;
	}

	/**
	 * Blocking group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_blocking( array $in, array $cur ): array {
		if ( array_key_exists( 'auto_block', $in ) ) {
			$cur['auto_block'] = self::bool( $in['auto_block'] );
		}
		if ( isset( $in['enabled_services'] ) && is_array( $in['enabled_services'] ) ) {
			$cur['enabled_services'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', $in['enabled_services'] ) ) ) );
		}
		if ( isset( $in['service_categories'] ) && is_array( $in['service_categories'] ) ) {
			$cats = array();
			foreach ( $in['service_categories'] as $key => $cat ) {
				if ( in_array( $cat, self::CATEGORIES, true ) ) {
					$cats[ sanitize_key( $key ) ] = $cat;
				}
			}
			$cur['service_categories'] = $cats;
		}
		if ( isset( $in['custom_rules'] ) && is_array( $in['custom_rules'] ) ) {
			$rules = array();
			foreach ( $in['custom_rules'] as $rule ) {
				$pattern = isset( $rule['pattern'] ) ? trim( wp_strip_all_tags( (string) $rule['pattern'] ) ) : '';
				if ( '' === $pattern ) {
					continue;
				}
				$rules[] = array(
					'label'    => sanitize_text_field( (string) ( $rule['label'] ?? '' ) ),
					'pattern'  => substr( $pattern, 0, 500 ),
					'category' => self::category( $rule['category'] ?? '' ),
				);
			}
			$cur['custom_rules'] = $rules;
		}
		if ( isset( $in['custom_services'] ) && is_array( $in['custom_services'] ) ) {
			$cur['custom_services'] = self::sanitize_custom_services( $in['custom_services'], $cur['custom_services'] );
		}
		if ( isset( $in['extra_cookies'] ) && is_array( $in['extra_cookies'] ) ) {
			$cookies = array();
			foreach ( self::sanitize_cookies( $in['extra_cookies'] ) as $i => $cookie ) {
				$cookie['category'] = self::category( $in['extra_cookies'][ $i ]['category'] ?? '' );
				$cookies[]          = $cookie;
			}
			$cur['extra_cookies'] = $cookies;
		}
		return $cur;
	}

	/**
	 * Custom services: the code fields are only writable with unfiltered_html.
	 *
	 * @param array $in      Input list.
	 * @param array $current Current list.
	 */
	private static function sanitize_custom_services( array $in, array $current ): array {
		$by_id = array();
		foreach ( $current as $svc ) {
			if ( ! empty( $svc['id'] ) ) {
				$by_id[ $svc['id'] ] = $svc;
			}
		}
		$can_code = current_user_can( 'unfiltered_html' );
		$out      = array();
		foreach ( $in as $svc ) {
			if ( ! is_array( $svc ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $svc['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$id    = sanitize_key( (string) ( $svc['id'] ?? '' ) );
			$id    = '' === $id ? 'cs' . strtolower( wp_generate_password( 8, false ) ) : $id;
			$old   = $by_id[ $id ] ?? array(
				'head' => '',
				'body' => '',
			);
			$entry = array(
				'id'       => $id,
				'name'     => $name,
				'category' => self::category( $svc['category'] ?? '' ),
				'head'     => $old['head'],
				'body'     => $old['body'],
				'cookies'  => self::sanitize_cookies( isset( $svc['cookies_text'] ) && is_string( $svc['cookies_text'] ) ? self::parse_cookie_lines( $svc['cookies_text'] ) : ( isset( $svc['cookies'] ) && is_array( $svc['cookies'] ) ? $svc['cookies'] : array() ) ),
			);
			if ( $can_code ) {
				foreach ( array( 'head', 'body' ) as $field ) {
					if ( isset( $svc[ $field ] ) && is_string( $svc[ $field ] ) ) {
						$entry[ $field ] = substr( $svc[ $field ], 0, self::MAX_CODE_LENGTH );
					}
				}
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Parse "name | duration | purpose" lines from the admin textarea.
	 *
	 * @param string $text Lines.
	 */
	private static function parse_cookie_lines( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$out[] = array(
				'name'     => $parts[0],
				'duration' => $parts[1] ?? '',
				'purpose'  => $parts[2] ?? '',
			);
		}
		return $out;
	}

	/**
	 * Cookie descriptions list.
	 *
	 * @param array $items Input list.
	 */
	private static function sanitize_cookies( array $items ): array {
		$out = array();
		foreach ( $items as $cookie ) {
			if ( ! is_array( $cookie ) || empty( $cookie['name'] ) ) {
				continue;
			}
			$out[] = array(
				'name'     => sanitize_text_field( (string) $cookie['name'] ),
				'provider' => sanitize_text_field( (string) ( $cookie['provider'] ?? '' ) ),
				'purpose'  => sanitize_text_field( (string) ( $cookie['purpose'] ?? '' ) ),
				'duration' => sanitize_text_field( (string) ( $cookie['duration'] ?? '' ) ),
			);
		}
		return $out;
	}

	/**
	 * Log group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_log( array $in, array $cur ): array {
		if ( isset( $in['retention_months'] ) ) {
			$cur['retention_months'] = self::clamp( $in['retention_months'], 1, 60 );
		}
		return $cur;
	}

	/**
	 * Deep merge: associative arrays recurse, lists are replaced.
	 *
	 * @param array $base  Base.
	 * @param array $over  Overrides.
	 */
	public static function merge( array $base, array $over ): array {
		foreach ( $over as $key => $value ) {
			if ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && is_array( $value ) && self::is_assoc( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether an array is associative (a non-empty list is not).
	 *
	 * @param array $value Array.
	 */
	private static function is_assoc( array $value ): bool {
		return array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Enum helper.
	 *
	 * @param mixed  $value    Value.
	 * @param array  $allowed  Allowed values.
	 * @param string $fallback Fallback.
	 */
	private static function enum( $value, array $allowed, string $fallback ): string {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Category helper (falls back to statistics).
	 *
	 * @param mixed $value Value.
	 */
	private static function category( $value ): string {
		return in_array( $value, self::CATEGORIES, true ) ? $value : 'statistics';
	}

	/**
	 * Integer clamp.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Min.
	 * @param int   $max   Max.
	 */
	private static function clamp( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Boolean helper.
	 *
	 * @param mixed $value Value.
	 */
	private static function bool( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'on', 'yes', 'true' ), true );
	}
}
