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
	 * Elements the scanner hands over, left to right: a script's or noscript's content is
	 * consumed whole, so tags written inside JavaScript strings are never treated as real tags.
	 */
	const ELEMENTS = array( 'script', 'noscript', 'iframe', 'link', 'style' );

	/**
	 * Elements matched by their opening tag alone (no content, or none we read).
	 */
	const OPEN_ONLY = array( 'iframe', 'link' );

	const JS_TYPES       = array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript', 'application/x-javascript', 'text/x-javascript' );
	const PLAIN_JS_TYPES = array( '', 'text/javascript', 'application/javascript', 'application/x-javascript', 'text/x-javascript' );

	/** Types optimizers (WP Rocket, LiteSpeed Cache) give scripts they run later themselves. */
	const DELAYED_TYPES = array( 'rocketlazyloadscript', 'text/rocketlazyloadscript', 'litespeed/javascript' );

	/** Where those optimizers move the src and the original type. */
	const DELAYED_SRC  = array( 'data-rocket-src', 'data-src' );
	const DELAYED_TYPE = array( 'data-rocket-type', 'data-litespeed-type' );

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
		$out         = self::scan( $html, array( $this, 'on_token' ) );
		return new BlockResult( $out, array_values( array_unique( $this->found ) ) );
	}

	/**
	 * Block every script and iframe of a fragment (custom services) and drop every noscript.
	 *
	 * @param string $html        Fragment.
	 * @param string $category    Category.
	 * @param string $service_key Service key written to data-rm-service.
	 */
	public function block_all( string $html, string $category, string $service_key ): string {
		return self::scan(
			$html,
			function ( string $token ) use ( $category, $service_key ): string {
				if ( 0 === stripos( $token, '<noscript' ) ) {
					return '';
				}
				if ( 0 === stripos( $token, '<script' ) ) {
					return $this->block_script( $token, $category, $service_key, true );
				}
				if ( 0 === stripos( $token, '<link' ) ) {
					return $this->block_link( $token, $category, $service_key );
				}
				if ( 0 === stripos( $token, '<style' ) ) {
					return $token;
				}
				return $this->block_iframe( $token, $category, $service_key );
			}
		);
	}

	/**
	 * Walk the HTML with plain string searches (no regex over whole elements, so a huge
	 * inline script cannot exhaust the PCRE backtracking limit) and replace each
	 * script, noscript and iframe-opening token with what the callback returns.
	 *
	 * @param string   $html     HTML.
	 * @param callable $callback Receives the token, returns its replacement.
	 */
	private static function scan( string $html, callable $callback ): string {
		$out = '';
		$pos = 0;
		$len = strlen( $html );
		// Search a lower-case copy made once: before PHP 8.2 every stripos() call lower-cases the
		// whole rest of the page, which on a large page costs a copy per element found.
		$lower  = strtolower( $html );
		$next   = array();
		$cursor = 0;
		while ( $pos < $len ) {
			$start = null;
			$name  = '';
			foreach ( self::ELEMENTS as $el ) {
				if ( ! isset( $next[ $el ] ) || ( false !== $next[ $el ] && $next[ $el ] < $cursor ) ) {
					$next[ $el ] = self::find_open( $lower, $el, $cursor );
				}
				if ( false !== $next[ $el ] && ( null === $start || $next[ $el ] < $start ) ) {
					$start = $next[ $el ];
					$name  = $el;
				}
			}
			if ( null === $start ) {
				break;
			}
			$open_end = self::tag_end( $html, $start );
			if ( false === $open_end ) {
				break;
			}
			$end = $open_end + 1;
			if ( ! in_array( $name, self::OPEN_ONLY, true ) ) {
				$close = strpos( $lower, '</' . $name, $end );
				$gt    = false === $close ? false : strpos( $html, '>', $close );
				if ( false === $gt ) {
					// Unclosed: not an element, keep scanning after its opening tag.
					$cursor = $end;
					continue;
				}
				$end = $gt + 1;
			}
			$out   .= substr( $html, $pos, $start - $pos ) . $callback( substr( $html, $start, $end - $start ) );
			$pos    = $end;
			$cursor = $end;
		}
		return $out . substr( $html, $pos );
	}

	/**
	 * Offset of the next opening tag of an element, or false.
	 *
	 * @param string $html   HTML.
	 * @param string $name   Element name.
	 * @param int    $offset Start.
	 * @return int|false
	 */
	private static function find_open( string $html, string $name, int $offset ) {
		$needle = '<' . $name;
		$len    = strlen( $needle );
		for ( $at = strpos( $html, $needle, $offset ); false !== $at; $at = strpos( $html, $needle, $offset ) ) {
			$after = $html[ $at + $len ] ?? '';
			if ( '>' === $after || '/' === $after || ctype_space( $after ) ) {
				return $at;
			}
			$offset = $at + $len;
		}
		return false;
	}

	/**
	 * Offset of the ">" closing the tag that starts at $start, skipping quoted values.
	 *
	 * @param string $html  HTML.
	 * @param int    $start Offset of "<".
	 * @return int|false
	 */
	private static function tag_end( string $html, int $start ) {
		$len   = strlen( $html );
		$quote = '';
		$last  = '';
		for ( $i = $start + 1; $i < $len; $i++ ) {
			$ch = $html[ $i ];
			if ( '' !== $quote ) {
				if ( $ch === $quote ) {
					$quote = '';
					$last  = $ch;
				}
				continue;
			}
			if ( ( '"' === $ch || "'" === $ch ) && '=' === $last ) {
				$quote = $ch;
				continue;
			}
			if ( '>' === $ch ) {
				return $i;
			}
			if ( ! ctype_space( $ch ) ) {
				$last = $ch;
			}
		}
		return false;
	}

	/**
	 * Callback for rewrite().
	 *
	 * @param string $token Element or opening tag.
	 */
	private function on_token( string $token ): string {
		if ( 0 === stripos( $token, '<noscript' ) ) {
			return $this->on_noscript( $token );
		}
		if ( 0 === stripos( $token, '<script' ) ) {
			return $this->on_script( $token );
		}
		if ( 0 === stripos( $token, '<link' ) ) {
			return $this->on_link( $token );
		}
		if ( 0 === stripos( $token, '<style' ) ) {
			return $this->on_style( $token );
		}
		return $this->on_iframe( $token );
	}

	/**
	 * Link element (stylesheet, preconnect, preload...).
	 *
	 * @param string $token Tag.
	 */
	private function on_link( string $token ): string {
		$attrs = self::parse_attrs( $token );
		$href  = self::attr( $attrs, 'href' );
		if ( $this->skip( $attrs ) || null === $href || '' === $href ) {
			return $token;
		}
		$key = $this->catalog->match_link( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( null === $key ) {
			return $token;
		}
		$this->found[] = $key;
		$category      = ( $this->category_for )( $key );
		if ( 'necessary' === $category ) {
			return $token;
		}
		return $this->block_link( $token, $category, $key );
	}

	/**
	 * Style element whose CSS loads a known service (e.g. @import of Google Fonts).
	 *
	 * @param string $token Whole element.
	 */
	private function on_style( string $token ): string {
		$open  = self::opening_tag( $token );
		$attrs = self::parse_attrs( $open );
		if ( $this->skip( $attrs ) ) {
			return $token;
		}
		$type = self::normalize_type( (string) self::attr( $attrs, 'type' ) );
		if ( '' !== $type && 'text/css' !== $type ) {
			return $token;
		}
		$css = preg_replace( '~</style\s*>$~i', '', (string) substr( $token, strlen( $open ) ) );
		$key = $this->catalog->match_style( (string) $css );
		if ( null === $key ) {
			return $token;
		}
		$this->found[] = $key;
		$category      = ( $this->category_for )( $key );
		if ( 'necessary' === $category ) {
			return $token;
		}
		// Hold back only the font rules (@import, @font-face) of this service, when the element has other CSS.
		$held = array();
		$rest = preg_replace_callback(
			'~@import\s[^;{}]*;|@font-face\s*\{[^{}]*\}~i',
			function ( $m ) use ( $key, &$held ) {
				if ( $this->catalog->match_style( $m[0] ) === $key ) {
					$held[] = $m[0];
					return '';
				}
				return $m[0];
			},
			(string) $css
		);
		if ( $held && '' !== trim( (string) $rest ) ) {
			$new = array( array( 'type', 'text/plain' ) );
			foreach ( $attrs as $pair ) {
				if ( in_array( strtolower( $pair[0] ), array( 'media', 'nonce' ), true ) ) {
					$new[] = $pair;
				}
			}
			$new[] = array( 'data-rm-category', $category );
			$new[] = array( 'data-rm-service', $key );
			return self::build_tag( 'style', $new ) . implode( "\n", $held ) . '</style>' . $open . $rest . '</style>';
		}
		$new = array( array( 'type', 'text/plain' ) );
		foreach ( self::without( $attrs, array( 'type' ) ) as $pair ) {
			$new[] = $pair;
		}
		$new[] = array( 'data-rm-category', $category );
		$new[] = array( 'data-rm-service', $key );
		return self::build_tag( 'style', $new ) . substr( $token, strlen( $open ) );
	}

	/**
	 * Rebuild a link tag without href (data-rm-href keeps it for after consent).
	 *
	 * @param string $token    Tag.
	 * @param string $category Category.
	 * @param string $key      Service key.
	 */
	private function block_link( string $token, string $category, string $key ): string {
		$attrs = self::parse_attrs( $token );
		if ( $this->skip( $attrs ) || null === self::attr( $attrs, 'href' ) ) {
			return $token;
		}
		$new = array();
		foreach ( $attrs as $pair ) {
			$new[] = 'href' === strtolower( $pair[0] ) ? array( 'data-rm-href', $pair[1] ) : $pair;
		}
		$new[] = array( 'data-rm-category', $category );
		$new[] = array( 'data-rm-service', $key );
		return self::build_tag( 'link', $new );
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
		$src     = self::script_src( $attrs );
		$key     = $this->catalog->match_script( null === $src ? null : html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), (string) $content );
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
		$key = $this->catalog->match_iframe( html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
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
		$type = self::type( $attrs );
		$src  = self::script_src( $attrs );
		$drop = array( 'type', 'src' );
		if ( in_array( $type, self::DELAYED_TYPES, true ) ) {
			// Hand the script back as the plain JavaScript it was before the optimizer delayed it.
			$type = '';
			foreach ( self::DELAYED_TYPE as $name ) {
				if ( null !== self::attr( $attrs, $name ) ) {
					$type = self::normalize_type( (string) self::attr( $attrs, $name ) );
				}
			}
			$drop = array_merge( $drop, self::DELAYED_SRC, self::DELAYED_TYPE );
		}
		$attrs = self::without( $attrs, $drop );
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
		$type = self::type( $attrs );
		return in_array( $type, self::JS_TYPES, true ) || in_array( $type, self::DELAYED_TYPES, true );
	}

	/**
	 * A script's type, lower case, without parameters ("; charset=utf-8").
	 *
	 * @param array $attrs Attributes.
	 */
	private static function type( array $attrs ): string {
		return self::normalize_type( (string) self::attr( $attrs, 'type' ) );
	}

	/**
	 * Normalize a MIME type.
	 *
	 * @param string $type Type.
	 */
	private static function normalize_type( string $type ): string {
		return strtolower( trim( explode( ';', $type )[0] ) );
	}

	/**
	 * A script's address: src, or where an optimizer moved it.
	 *
	 * @param array $attrs Attributes.
	 */
	private static function script_src( array $attrs ): ?string {
		$src = self::attr( $attrs, 'src' );
		if ( null !== $src || ! in_array( self::type( $attrs ), self::DELAYED_TYPES, true ) ) {
			return $src;
		}
		foreach ( self::DELAYED_SRC as $name ) {
			if ( null !== self::attr( $attrs, $name ) ) {
				return self::attr( $attrs, $name );
			}
		}
		return null;
	}

	/**
	 * The opening tag of an element string.
	 *
	 * @param string $token Element.
	 */
	private static function opening_tag( string $token ): string {
		$end = self::tag_end( $token, 0 );
		return false === $end ? $token : substr( $token, 0, $end + 1 );
	}

	/**
	 * Parse the attributes of an opening tag, keeping order and raw values.
	 *
	 * @param string $tag Opening tag.
	 * @return array<int, array{0:string,1:?string}>
	 */
	private static function parse_attrs( string $tag ): array {
		$inner = preg_replace( '~^<[a-z0-9]+|/?>$~i', '', $tag );
		preg_match_all( '~([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'<>`]+)))?~', (string) $inner, $m, PREG_SET_ORDER );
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
