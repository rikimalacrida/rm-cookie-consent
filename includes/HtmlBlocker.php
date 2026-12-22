<?php
/**
 * Rewrites page HTML so that known trackers cannot run before consent.
 *
 * Pure class: works on strings, no WordPress calls. It never re-serialises the
 * document (no DOMDocument): only the matched tags are rebuilt, the rest of the
 * theme's HTML is returned byte for byte.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Script / iframe / noscript blocker.
 */
final class HtmlBlocker {

	/**
	 * One pass, left to right: a script's content is consumed whole, so tags
	 * written inside JavaScript strings are never treated as real tags.
	 */
	const TOKEN = '~<noscript\b[^>]*>.*?</noscript\s*>|<script\b[^>]*>.*?</script\s*>|<iframe\b[^>]*>~is';

	const JS_TYPES       = array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript' );
	const PLAIN_JS_TYPES = array( '', 'text/javascript', 'application/javascript' );

	/** Attributes lazy loaders (Elementor, WP Rocket, lazysizes) copy into src later. */
	const LAZY_SRC = array( 'data-lazy-load', 'data-lazy-src', 'data-src' );

	/**
	 * Catalog.
	 *
	 * @var Catalog
	 */
	private $catalog;

	/**
	 * Returns the effective category for a service key.
	 *
	 * @var callable
	 */
	private $category_for;

	/**
	 * Keys found during the current pass.
	 *
	 * @var string[]
	 */
	private $found = array();

	/**
	 * Constructor.
	 *
	 * @param Catalog  $catalog      Catalog (with custom rules if any).
	 * @param callable $category_for function( string $key ): string.
	 */
	public function __construct( Catalog $catalog, callable $category_for ) {
		$this->catalog      = $catalog;
		$this->category_for = $category_for;
	}

	/**
	 * Block every known non-necessary service in a page.
	 *
	 * @param string $html Page HTML.
	 */
	public function rewrite( string $html ): BlockResult {
		$this->found = array();
		$out         = preg_replace_callback( self::TOKEN, array( $this, 'on_token' ), $html );
		return new BlockResult( null === $out ? $html : $out, array_values( array_unique( $this->found ) ) );
	}

	/**
	 * Block every script and iframe of a fragment (custom services) and drop every noscript.
	 *
	 * @param string $html        Fragment.
	 * @param string $category    Category.
	 * @param string $service_key Service key written to data-rm-service.
	 */
	public function block_all( string $html, string $category, string $service_key ): string {
		$out = preg_replace_callback(
			self::TOKEN,
			function ( array $m ) use ( $category, $service_key ): string {
				$token = $m[0];
				if ( 0 === stripos( $token, '<noscript' ) ) {
					return '';
				}
				if ( 0 === stripos( $token, '<script' ) ) {
					return $this->block_script( $token, $category, $service_key, true );
				}
				return $this->block_iframe( $token, $category, $service_key );
			},
			$html
		);
		return null === $out ? $html : $out;
	}

	/**
	 * Callback for rewrite().
	 *
	 * @param array $m Match.
	 */
	private function on_token( array $m ): string {
		$token = $m[0];
		if ( 0 === stripos( $token, '<noscript' ) ) {
			return $this->on_noscript( $token );
		}
		if ( 0 === stripos( $token, '<script' ) ) {
			return $this->on_script( $token );
		}
		return $this->on_iframe( $token );
	}

	/**
	 * A noscript block is removed when it holds a known tracker.
	 *
	 * @param string $token Whole noscript element.
	 */
	private function on_noscript( string $token ): string {
		if ( ! preg_match_all( '~<(img|iframe|script)\b[^>]*>~i', $token, $tags, PREG_SET_ORDER ) ) {
			return $token;
		}
		foreach ( $tags as $tag ) {
			$attrs = self::parse_attrs( $tag[0] );
			$src   = self::attr( $attrs, 'src' );
			if ( null === $src ) {
				continue;
			}
			$name = strtolower( $tag[1] );
			if ( 'img' === $name ) {
				$key = $this->catalog->match_img( $src );
			} elseif ( 'iframe' === $name ) {
				$key = $this->catalog->match_iframe( $src );
			} else {
				$key = $this->catalog->match_script( $src, '' );
			}
			if ( null !== $key ) {
				$this->found[] = $key;
				if ( 'necessary' !== ( $this->category_for )( $key ) ) {
					return '';
				}
			}
		}
		return $token;
	}

	/**
	 * Script element.
	 *
	 * @param string $token Whole script element.
	 */
	private function on_script( string $token ): string {
		$open  = self::opening_tag( $token );
		$attrs = self::parse_attrs( $open );
		if ( $this->skip( $attrs ) || ! self::is_js( $attrs ) ) {
			return $token;
		}
		$content = preg_replace( '~</script\s*>$~i', '', (string) substr( $token, strlen( $open ) ) );
		$key     = $this->catalog->match_script( self::attr( $attrs, 'src' ), (string) $content );
		if ( null === $key ) {
			return $token;
		}
		$this->found[] = $key;
		$category      = ( $this->category_for )( $key );
		if ( 'necessary' === $category ) {
			return $token;
		}
		return $this->block_script( $token, $category, $key, false );
	}

	/**
	 * Iframe opening tag.
	 *
	 * @param string $token Opening tag.
	 */
	private function on_iframe( string $token ): string {
		$attrs = self::parse_attrs( $token );
		$src   = self::iframe_src( $attrs );
		if ( $this->skip( $attrs ) || null === $src ) {
			return $token;
		}
		$key = $this->catalog->match_iframe( $src );
		if ( null === $key ) {
			return $token;
		}
		$this->found[] = $key;
		$category      = ( $this->category_for )( $key );
		if ( 'necessary' === $category ) {
			return $token;
		}
		return $this->block_iframe( $token, $category, $key );
	}

	/**
	 * Rebuild a script element as inert text/plain.
	 *
	 * @param string $token    Whole element.
	 * @param string $category Category.
	 * @param string $key      Service key.
	 * @param bool   $check    Re-check skip/JS type (block_all path).
	 */
	private function block_script( string $token, string $category, string $key, bool $check ): string {
		$open  = self::opening_tag( $token );
		$attrs = self::parse_attrs( $open );
		if ( $check && ( $this->skip( $attrs ) || ! self::is_js( $attrs ) ) ) {
			return $token;
		}
		$type  = strtolower( trim( (string) self::attr( $attrs, 'type' ) ) );
		$src   = self::attr( $attrs, 'src' );
		$attrs = self::without( $attrs, array( 'type', 'src' ) );
		$new   = array( array( 'type', 'text/plain' ) );
		foreach ( $attrs as $pair ) {
			$new[] = $pair;
		}
		if ( null !== $src ) {
			$new[] = array( 'data-rm-src', $src );
		}
		if ( ! in_array( $type, self::PLAIN_JS_TYPES, true ) ) {
			$new[] = array( 'data-rm-type', $type );
		}
		$new[] = array( 'data-rm-category', $category );
		$new[] = array( 'data-rm-service', $key );
		return self::build_tag( 'script', $new ) . substr( $token, strlen( $open ) );
	}

	/**
	 * Rebuild an iframe opening tag without src.
	 *
	 * @param string $token    Opening tag.
	 * @param string $category Category.
	 * @param string $key      Service key.
	 */
	private function block_iframe( string $token, string $category, string $key ): string {
		$attrs = self::parse_attrs( $token );
		if ( $this->skip( $attrs ) ) {
			return $token;
		}
		$src = self::iframe_src( $attrs );
		if ( null === $src ) {
			return $token;
		}
		$name = null !== self::attr( $attrs, 'src' ) ? 'src' : self::lazy_attr( $attrs );
		$new  = array();
		foreach ( $attrs as $pair ) {
			$lower = strtolower( $pair[0] );
			if ( $lower === $name ) {
				$new[] = array( 'data-rm-src', $src );
			} elseif ( ! in_array( $lower, self::LAZY_SRC, true ) ) {
				$new[] = $pair;
			}
		}
		if ( null === self::attr( $attrs, 'loading' ) ) {
			$new[] = array( 'loading', 'lazy' );
		}
		$new[] = array( 'data-rm-category', $category );
		$new[] = array( 'data-rm-service', $key );
		return self::build_tag( 'iframe', $new );
	}

	/**
	 * Iframe address: src, else a lazy-loading attribute.
	 *
	 * @param array $attrs Attributes.
	 */
	private static function iframe_src( array $attrs ): ?string {
		$src = self::attr( $attrs, 'src' );
		if ( null !== $src && '' !== $src && 'about:blank' !== $src ) {
			return $src;
		}
		$lazy = self::lazy_attr( $attrs );
		return null === $lazy ? null : self::attr( $attrs, $lazy );
	}

	/**
	 * First lazy-loading attribute present.
	 *
	 * @param array $attrs Attributes.
	 */
	private static function lazy_attr( array $attrs ): ?string {
		foreach ( self::LAZY_SRC as $name ) {
			if ( null !== self::attr( $attrs, $name ) && '' !== self::attr( $attrs, $name ) ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Tags this plugin must leave alone.
	 *
	 * @param array $attrs Attributes.
	 */
	private function skip( array $attrs ): bool {
		if ( null !== self::attr( $attrs, 'data-rm-ignore' ) || null !== self::attr( $attrs, 'data-rm-category' ) ) {
			return true;
		}
		return 0 === strpos( (string) self::attr( $attrs, 'id' ), 'rm-cc-' );
	}

	/**
	 * Whether a script's type is executable JavaScript.
	 *
	 * @param array $attrs Attributes.
	 */
	private static function is_js( array $attrs ): bool {
		$type = strtolower( trim( (string) self::attr( $attrs, 'type' ) ) );
		return in_array( $type, self::JS_TYPES, true );
	}

	/**
	 * The opening tag of an element string.
	 *
	 * @param string $token Element.
	 */
	private static function opening_tag( string $token ): string {
		return preg_match( '~^<[a-z]+\b[^>]*>~i', $token, $m ) ? $m[0] : $token;
	}

	/**
	 * Parse the attributes of an opening tag, keeping order and raw values.
	 *
	 * @param string $tag Opening tag.
	 * @return array<int, array{0:string,1:?string}>
	 */
	private static function parse_attrs( string $tag ): array {
		$inner = preg_replace( '~^<[a-z0-9]+|/?>$~i', '', $tag );
		preg_match_all( '~([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?~', (string) $inner, $m, PREG_SET_ORDER );
		$attrs = array();
		foreach ( $m as $a ) {
			$value = null;
			if ( isset( $a[4] ) && '' !== $a[4] ) {
				$value = $a[4];
			} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
				$value = $a[3];
			} elseif ( isset( $a[2] ) ) {
				$value = $a[2];
			}
			if ( null === $value && strpos( $a[0], '=' ) !== false ) {
				$value = '';
			}
			$attrs[] = array( $a[1], $value );
		}
		return $attrs;
	}

	/**
	 * Attribute value (null when absent, '' for a bare attribute).
	 *
	 * @param array  $attrs Attributes.
	 * @param string $name  Name.
	 */
	private static function attr( array $attrs, string $name ): ?string {
		foreach ( $attrs as $pair ) {
			if ( strtolower( $pair[0] ) === $name ) {
				return null === $pair[1] ? '' : $pair[1];
			}
		}
		return null;
	}

	/**
	 * Attributes without some names.
	 *
	 * @param array $attrs Attributes.
	 * @param array $names Lower-case names to drop.
	 */
	private static function without( array $attrs, array $names ): array {
		return array_values(
			array_filter(
				$attrs,
				static function ( $pair ) use ( $names ) {
					return ! in_array( strtolower( $pair[0] ), $names, true );
				}
			)
		);
	}

	/**
	 * Build an opening tag; values in double quotes, existing entities kept.
	 *
	 * @param string $name  Tag name.
	 * @param array  $attrs Attributes.
	 */
	private static function build_tag( string $name, array $attrs ): string {
		$out = '<' . $name;
		foreach ( $attrs as $pair ) {
			$out .= ' ' . $pair[0];
			if ( null !== $pair[1] ) {
				$out .= '="' . htmlspecialchars( $pair[1], ENT_QUOTES, 'UTF-8', false ) . '"';
			}
		}
		return $out . '>';
	}
}
