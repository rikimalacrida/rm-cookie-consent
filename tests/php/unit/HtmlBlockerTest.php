<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RM\CookieConsent\Catalog;
use RM\CookieConsent\HtmlBlocker;

class HtmlBlockerTest extends TestCase {

	private function blocker(): HtmlBlocker {
		$catalog = new Catalog();
		return new HtmlBlocker(
			$catalog,
			static function ( string $key ) use ( $catalog ): string {
				$entry = $catalog->find( $key );
				return $entry ? $entry['category'] : 'marketing';
			}
		);
	}

	public function test_external_script_blocked(): void {
		$r = $this->blocker()->rewrite( '<head><script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script></head>' );
		$this->assertStringContainsString( 'type="text/plain"', $r->html() );
		$this->assertStringContainsString( 'data-rm-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $r->html() );
		$this->assertStringContainsString( 'data-rm-category="statistics"', $r->html() );
		$this->assertStringContainsString( 'data-rm-service="ga4"', $r->html() );
		$this->assertStringContainsString( ' async', $r->html() );
		$this->assertStringNotContainsString( ' src=', $r->html() );
		$this->assertSame( array( 'ga4' ), $r->found() );
	}

	public function test_google_fonts_stylesheet_blocked_until_preferences_consent(): void {
		$r = $this->blocker()->rewrite( "<link rel='stylesheet' id='elementor-gf-roboto-css' href='https://fonts.googleapis.com/css?family=Roboto:400&#038;display=swap' media='all' />" );
		$this->assertStringNotContainsString( ' href=', $r->html() );
		$this->assertStringContainsString( 'data-rm-href="https://fonts.googleapis.com/css?family=Roboto:400&#038;display=swap"', $r->html() );
		$this->assertStringContainsString( 'data-rm-category="preferences"', $r->html() );
		$this->assertStringContainsString( 'data-rm-service="google_fonts"', $r->html() );
		$this->assertStringContainsString( "id=\"elementor-gf-roboto-css\"", $r->html() );
		$this->assertSame( array( 'google_fonts' ), $r->found() );
	}

	public function test_google_fonts_preconnect_blocked(): void {
		$r = $this->blocker()->rewrite( '<link rel="preconnect" href="https://fonts.gstatic.com/" crossorigin>' );
		$this->assertStringNotContainsString( ' href=', $r->html() );
		$this->assertStringContainsString( 'data-rm-service="google_fonts"', $r->html() );
	}

	public function test_google_fonts_preconnect_without_slash_blocked(): void {
		foreach ( array( '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>', "<link rel='dns-prefetch' href='//fonts.googleapis.com' />", '<link rel="preconnect" href="https://fonts.googleapis.com:443">' ) as $tag ) {
			$r = $this->blocker()->rewrite( $tag );
			$this->assertStringNotContainsString( ' href=', $r->html(), $tag );
			$this->assertStringContainsString( 'data-rm-service="google_fonts"', $r->html(), $tag );
		}
		$this->assertStringContainsString( ' href=', $this->blocker()->rewrite( '<link rel="preconnect" href="https://fonts.googleapis.com.evil.example/">' )->html() );
	}

	public function test_other_links_untouched(): void {
		$html = '<link rel="stylesheet" href="https://example.com/wp-content/themes/x/style.css"><link rel="icon" href="/favicon.ico"><link rel="stylesheet">';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( $html, $r->html() );
		$this->assertSame( array(), $r->found() );
	}

	public function test_style_with_only_a_google_fonts_import_made_inert(): void {
		$css = "@import url('https://fonts.googleapis.com/css2?family=Lato');";
		$r   = $this->blocker()->rewrite( '<style id="theme-fonts">' . $css . '</style>' );
		$this->assertStringContainsString( '>' . $css . '</style>', $r->html() );
		$this->assertMatchesRegularExpression( '~<style type="text/plain" id="theme-fonts" data-rm-category="preferences" data-rm-service="google_fonts">~', $r->html() );
	}

	public function test_only_the_font_rules_of_a_style_are_held_back(): void {
		$css = "@import url('https://fonts.googleapis.com/css2?family=Lato');\n.site-header{position:sticky}\n@font-face{font-family:X;src:url(https://fonts.gstatic.com/s/x.woff2)}\nbody{font-family:Lato}";
		$r   = $this->blocker()->rewrite( '<style id="wp-custom-css">' . $css . '</style>' );
		$html = $r->html();
		$this->assertMatchesRegularExpression( '~<style type="text/plain" data-rm-category="preferences" data-rm-service="google_fonts">@import url\(\'https://fonts\.googleapis\.com/css2\?family=Lato\'\);\s*@font-face\{font-family:X;src:url\(https://fonts\.gstatic\.com/s/x\.woff2\)\}</style><style id="wp-custom-css">~', $html );
		$this->assertStringContainsString( '.site-header{position:sticky}', $html );
		$this->assertStringContainsString( 'body{font-family:Lato}</style>', $html );
		$this->assertSame( 1, substr_count( $html, 'fonts.googleapis' ) );
		$this->assertSame( array( 'google_fonts' ), $r->found() );
	}

	public function test_plain_style_and_svg_gradients_untouched(): void {
		$html = '<style>body{color:red}</style><svg><linearGradient id="g"></linearGradient><stop/></svg>';
		$this->assertSame( $html, $this->blocker()->rewrite( $html )->html() );
	}

	public function test_webfont_loader_script_blocked(): void {
		$r = $this->blocker()->rewrite( '<script src="https://ajax.googleapis.com/ajax/libs/webfont/1.6.26/webfont.js"></script>' );
		$this->assertStringContainsString( 'data-rm-service="google_fonts"', $r->html() );
	}

	public function test_google_fonts_left_alone_when_its_category_is_necessary(): void {
		$blocker = new HtmlBlocker( new Catalog(), static function (): string { return 'necessary'; } );
		$html    = '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto">';
		$r       = $blocker->rewrite( $html );
		$this->assertSame( $html, $r->html() );
		$this->assertSame( array( 'google_fonts' ), $r->found() );
	}

	public function test_inline_script_blocked_and_content_untouched(): void {
		$body = "\n!function(f,b,e,v,n,t,s){if(f.fbq)return;}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');\nfbq('init','1'); var a = \"<b>&amp;</b>\";\n";
		$r    = $this->blocker()->rewrite( '<script>' . $body . '</script>' );
		$this->assertStringContainsString( '>' . $body . '</script>', $r->html() );
		$this->assertStringContainsString( 'data-rm-category="marketing"', $r->html() );
		$this->assertStringContainsString( 'type="text/plain"', $r->html() );
	}

	public function test_module_type_preserved(): void {
		$r = $this->blocker()->rewrite( '<script type="module" src="https://www.clarity.ms/tag/abc"></script>' );
		$this->assertStringContainsString( 'data-rm-type="module"', $r->html() );
		$this->assertStringContainsString( 'type="text/plain"', $r->html() );
	}

	public function test_text_javascript_type_not_saved(): void {
		$r = $this->blocker()->rewrite( '<script type="text/javascript" src="https://www.clarity.ms/tag/abc"></script>' );
		$this->assertStringNotContainsString( 'data-rm-type', $r->html() );
	}

	public function test_iframe_blocked(): void {
		$r = $this->blocker()->rewrite( '<p>x</p><iframe width="560" src="https://www.youtube.com/embed/abc" title="Video" allowfullscreen></iframe>' );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/abc"', $r->html() );
		$this->assertStringContainsString( 'data-rm-service="youtube"', $r->html() );
		$this->assertStringContainsString( 'loading="lazy"', $r->html() );
		$this->assertStringContainsString( 'allowfullscreen', $r->html() );
		$this->assertStringNotContainsString( ' src=', $r->html() );
		$this->assertSame( array( 'youtube' ), $r->found() );
	}

	public function test_lazy_iframe_attributes_blocked(): void {
		foreach ( array( 'data-lazy-load', 'data-src', 'data-lazy-src' ) as $attr ) {
			$r = $this->blocker()->rewrite( '<iframe class="elementor-video-iframe" ' . $attr . '="https://player.vimeo.com/video/1" allowfullscreen></iframe>' );
			$this->assertStringContainsString( 'data-rm-src="https://player.vimeo.com/video/1"', $r->html(), $attr );
			$this->assertStringNotContainsString( $attr . '=', $r->html(), $attr . ' removed so lazy loaders cannot set src' );
			$this->assertSame( array( 'vimeo' ), $r->found(), $attr );
		}
	}

	public function test_noscript_pixel_removed(): void {
		$html = '<p>a</p><noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=1&ev=PageView&noscript=1"/></noscript><p>b</p>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( '<p>a</p><p>b</p>', $r->html() );
		$this->assertSame( array( 'meta_pixel' ), $r->found() );
	}

	public function test_gtm_noscript_iframe_removed(): void {
		$r = $this->blocker()->rewrite( '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-1" height="0" width="0"></iframe></noscript>' );
		$this->assertSame( '', $r->html() );
	}

	public function test_unrelated_noscript_kept(): void {
		$html = '<noscript><img src="/wp-content/uploads/logo.png" alt="Logo"></noscript>';
		$this->assertSame( $html, $this->blocker()->rewrite( $html )->html() );
	}

	public function test_ignored_and_own_scripts_untouched(): void {
		$html = '<script data-rm-ignore src="https://www.clarity.ms/tag/a"></script>'
			. '<script id="rm-cc-head">gtag("config","G-1")</script>'
			. '<script type="application/ld+json">{"sameAs":["https://www.youtube.com/embed/x"],"x":"gtag(\'config\',\'G-1\')"}</script>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( $html, $r->html() );
		$this->assertSame( array(), $r->found() );
	}

	public function test_necessary_service_found_not_blocked(): void {
		$html = '<script src="https://www.google.com/recaptcha/api.js"></script>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( $html, $r->html() );
		$this->assertSame( array( 'recaptcha' ), $r->found() );
	}

	public function test_idempotent(): void {
		$html = '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script><iframe src="https://player.vimeo.com/video/1"></iframe><script>fbq(\'init\',\'1\')</script>';
		$once = $this->blocker()->rewrite( $html )->html();
		$this->assertSame( $once, $this->blocker()->rewrite( $once )->html() );
	}

	public function test_attribute_quoting_variants(): void {
		$html = "<SCRIPT SRC='https://www.clarity.ms/tag/a' defer></SCRIPT>"
			. '<script src=https://static.hotjar.com/c/h.js async></script>'
			. "<script\n  async\n  src=\"https://snap.licdn.com/li.lms-analytics/insight.min.js\"\n></script>";
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( array( 'clarity', 'hotjar', 'linkedin' ), $r->found() );
		$this->assertSame( 3, substr_count( $r->html(), 'type="text/plain"' ) );
		$this->assertStringContainsString( ' defer', $r->html() );
	}

	public function test_script_containing_closing_iframe_string(): void {
		$html = '<script>var s = "<iframe src=\'https://www.youtube.com/embed/z\'></iframe>"; gtag(\'config\', \'G-9\');</script><p>after</p>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( array( 'ga4' ), $r->found() );
		$this->assertStringContainsString( "var s = \"<iframe src='https://www.youtube.com/embed/z'></iframe>\"", $r->html() );
		$this->assertStringEndsWith( '<p>after</p>', $r->html() );
	}

	public function test_attribute_values_escaped_when_rebuilt(): void {
		$r = $this->blocker()->rewrite( '<iframe title=\'He said "hi"\' src="https://www.youtube.com/embed/a?x=1&amp;y=2"></iframe>' );
		$this->assertStringContainsString( 'title="He said &quot;hi&quot;"', $r->html() );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/a?x=1&amp;y=2"', $r->html() );
	}

	public function test_block_all_marks_every_script_and_strips_noscript(): void {
		$code = '<script>console.log(1)</script><script src="https://cdn.example.com/a.js"></script><noscript><img src="https://x.example/p.gif"></noscript><iframe src="https://example.com/w"></iframe>';
		$out  = $this->blocker()->block_all( $code, 'statistics', 'custom-abc' );
		$this->assertSame( 2, substr_count( $out, 'type="text/plain"' ) );
		$this->assertSame( 3, substr_count( $out, 'data-rm-service="custom-abc"' ) );
		$this->assertStringContainsString( 'data-rm-src="https://cdn.example.com/a.js"', $out );
		$this->assertStringContainsString( 'data-rm-src="https://example.com/w"', $out );
		$this->assertStringNotContainsString( 'noscript', $out );
	}

	/**
	 * @group perf
	 */
	public function test_large_page_performance(): void {
		$chunk = str_repeat( '<p>' . str_repeat( 'lorem ipsum ', 40 ) . '</p>', 11 );
		$html  = '';
		for ( $i = 0; $i < 200; $i++ ) {
			$html .= $chunk . '<script src="/wp-includes/js/x' . $i . '.js"></script>';
		}
		$this->assertGreaterThan( 1000000, strlen( $html ) );
		$start   = hrtime( true );
		$this->blocker()->rewrite( $html );
		$elapsed = ( hrtime( true ) - $start ) / 1e6;
		$this->assertLessThan( 150, $elapsed, "took {$elapsed}ms" );
	}

	public function test_optimizer_delayed_scripts_blocked_and_restored_to_plain_js(): void {
		$html = '<script type="rocketlazyloadscript" data-rocket-src="https://www.googletagmanager.com/gtag/js?id=G-1" async></script>'
			. '<script type="text/rocketlazyloadscript">fbq("init","123");</script>'
			. '<script type="litespeed/javascript" data-src="https://connect.facebook.net/en_US/fbevents.js"></script>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertSame( 3, substr_count( $r->html(), 'type="text/plain"' ), $r->html() );
		$this->assertStringContainsString( 'data-rm-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $r->html() );
		$this->assertStringContainsString( 'data-rm-src="https://connect.facebook.net/en_US/fbevents.js"', $r->html() );
		$this->assertStringNotContainsString( 'data-rocket-src', $r->html() );
		$this->assertStringNotContainsString( 'data-rm-type', $r->html(), 'activates as plain JavaScript' );
		$this->assertStringNotContainsString( 'rocketlazyloadscript', $r->html() );
		$this->assertStringNotContainsString( 'litespeed/javascript', $r->html() );
	}

	public function test_js_types_with_parameters_blocked(): void {
		foreach ( array( 'text/javascript; charset=utf-8', 'application/x-javascript', 'TEXT/JAVASCRIPT' ) as $type ) {
			$r = $this->blocker()->rewrite( '<script type="' . $type . '" src="https://connect.facebook.net/en_US/fbevents.js"></script>' );
			$this->assertStringContainsString( 'type="text/plain"', $r->html(), $type );
		}
	}

	public function test_gtag_with_any_tag_id_blocked(): void {
		$cases = array(
			'<script async src="https://www.googletagmanager.com/gtag/js?id=GT-ABC123"></script>',
			'<script async src="https://www.googletagmanager.com/gtag/js?id=DC-123"></script>',
			'<script async src="https://www.googletagmanager.com/gtag/js?l=dataLayer&amp;id=G-1"></script>',
			'<script async src=https://www.googletagmanager.com/gtag/js?id=G-1></script>',
			'<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","GT-ABC123");</script>',
		);
		foreach ( $cases as $html ) {
			$r = $this->blocker()->rewrite( $html );
			$this->assertStringContainsString( 'type="text/plain"', $r->html(), $html );
			$this->assertNotSame( array(), $r->found(), $html );
		}
	}

	public function test_huge_inline_script_does_not_disable_blocking(): void {
		$big  = '<script>var data = "' . str_repeat( 'x', 1200000 ) . '";</script>';
		$html = '<html><head>' . $big . '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script></head><body><iframe src="https://www.youtube.com/embed/x"></iframe></body></html>';
		$r    = $this->blocker()->rewrite( $html );
		$this->assertStringContainsString( 'data-rm-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $r->html() );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/x"', $r->html() );
		$this->assertStringContainsString( $big, $r->html(), 'the big script is kept byte for byte' );
	}

	public function test_greater_than_inside_attribute_value(): void {
		$r = $this->blocker()->rewrite( '<script data-x="a>b" src="https://connect.facebook.net/en_US/fbevents.js"></script><p>after</p>' );
		$this->assertStringContainsString( 'data-rm-src="https://connect.facebook.net/en_US/fbevents.js"', $r->html() );
		$this->assertStringContainsString( 'data-x="a&gt;b"', $r->html() );
		$this->assertStringEndsWith( '></script><p>after</p>', $r->html() );
	}

	public function test_unclosed_script_does_not_swallow_following_iframes(): void {
		$r = $this->blocker()->rewrite( '<!-- <script> --><iframe src="https://www.youtube.com/embed/x"></iframe>' );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/x"', $r->html() );
	}
}
