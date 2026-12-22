<?php
/**
 * Catalog of known services and the rules that recognise them.
 *
 * Pure class: no WordPress calls beyond the translation function used by the data file.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable catalog with compiled matching rules.
 */
final class Catalog {

	const KINDS = array( 'script_src', 'inline', 'iframe_src', 'img_src', 'link_href', 'style' );

	/**
	 * Entries keyed by service key.
	 *
	 * @var array<string, array>
	 */
	private $entries;

	/**
	 * Ordered rules: list of array{0:string key, 1:string kind, 2:string regex}.
	 *
	 * @var array<int, array>
	 */
	private $rules = array();

	/**
	 * Custom rules as given (index = N in "custom:N").
	 *
	 * @var array<int, array>
	 */
	private $custom = array();

	/**
	 * Constructor.
	 *
	 * @param array|null $raw Raw entries; defaults to data/services.php.
	 */
	public function __construct( ?array $raw = null ) {
		if ( null === $raw ) {
			$raw = require dirname( __DIR__ ) . '/data/services.php';
		}
		$this->entries = array();
		foreach ( $raw as $key => $entry ) {
			$entry['key']          = $key;
			$entry['cookies']      = array_map(
				static function ( $cookie ) {
					return isset( $cookie['name'] ) ? $cookie : array(
						'name'     => $cookie[0],
						'duration' => $cookie[1],
						'purpose'  => $cookie[2],
					);
				},
				$entry['cookies'] ?? array()
			);
			$this->entries[ $key ] = $entry;
			foreach ( self::KINDS as $kind ) {
				foreach ( $entry['match'][ $kind ] ?? array() as $pattern ) {
					$this->rules[] = array( $key, $kind, '~' . $pattern . '~i' );
				}
			}
		}
	}

	/**
	 * All entries keyed by service key.
	 */
	public function all(): array {
		return $this->entries;
	}

	/**
	 * One entry or null.
	 *
	 * @param string $key Service key.
	 */
	public function find( string $key ): ?array {
		return $this->entries[ $key ] ?? null;
	}

	/**
	 * Custom rules attached with with_custom_rules().
	 */
	public function custom_rules(): array {
		return $this->custom;
	}

	/**
	 * Copy with custom rules appended (they never override catalog matches).
	 * Literal patterns are quoted; a "re:" prefix means a regular expression.
	 * Invalid expressions are skipped.
	 *
	 * @param array $rules List of array{label, pattern, category}.
	 */
	public function with_custom_rules( array $rules ): Catalog {
		$copy         = clone $this;
		$copy->custom = array_values( $rules );
		foreach ( $copy->custom as $index => $rule ) {
			$pattern = (string) ( $rule['pattern'] ?? '' );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = 0 === strpos( $pattern, 're:' )
				? '~' . str_replace( '~', '\~', substr( $pattern, 3 ) ) . '~i'
				: '~' . preg_quote( $pattern, '~' ) . '~i';
			if ( false === @preg_match( $regex, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid user regex is expected input.
				continue;
			}
			// Never on inline styles: a plain word (e.g. "facebook") would switch off whole stylesheets.
			foreach ( array_diff( self::KINDS, array( 'style' ) ) as $kind ) {
				$copy->rules[] = array( 'custom:' . $index, $kind, $regex );
			}
		}
		return $copy;
	}

	/**
	 * Match a script by src and/or inline content.
	 *
	 * @param string|null $src    The src attribute, if any.
	 * @param string      $inline Inline content.
	 */
	public function match_script( ?string $src, string $inline ): ?string {
		if ( null !== $src && '' !== $src ) {
			$key = $this->first( 'script_src', $src );
			if ( null !== $key ) {
				return $key;
			}
		}
		return '' === trim( $inline ) ? null : $this->first( 'inline', $inline );
	}

	/**
	 * Match an iframe src.
	 *
	 * @param string $src Src.
	 */
	public function match_iframe( string $src ): ?string {
		return $this->first( 'iframe_src', $src );
	}

	/**
	 * Match an image src (tracking pixels).
	 *
	 * @param string $src Src.
	 */
	public function match_img( string $src ): ?string {
		return $this->first( 'img_src', $src );
	}

	/**
	 * Match the href of a link element (stylesheets, preconnect, preload).
	 *
	 * @param string $href Href.
	 */
	public function match_link( string $href ): ?string {
		return $this->first( 'link_href', $href );
	}

	/**
	 * Match the content of a style element (@import, @font-face).
	 *
	 * @param string $css CSS.
	 */
	public function match_style( string $css ): ?string {
		return '' === trim( $css ) ? null : $this->first( 'style', $css );
	}

	/**
	 * Match the address of any file a page loaded (script, frame, image, stylesheet, font).
	 *
	 * @param string $url Address.
	 */
	public function match_url( string $url ): ?string {
		foreach ( array( 'script_src', 'iframe_src', 'img_src', 'link_href' ) as $kind ) {
			$key = $this->first( $kind, $url );
			if ( null !== $key ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * First rule of a kind that matches.
	 *
	 * @param string $kind    Rule kind.
	 * @param string $subject Text.
	 */
	private function first( string $kind, string $subject ): ?string {
		foreach ( $this->rules as $rule ) {
			if ( $rule[1] === $kind && preg_match( $rule[2], $subject ) ) {
				return $rule[0];
			}
		}
		return null;
	}
}
