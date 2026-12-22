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
}
