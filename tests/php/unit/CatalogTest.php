<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RM\CookieConsent\Catalog;

class CatalogTest extends TestCase {

	private function catalog(): Catalog {
		return new Catalog();
	}

	/** @dataProvider script_cases */
	public function test_script_matches( ?string $src, string $inline, string $expected ): void {
		$this->assertSame( $expected, $this->catalog()->match_script( $src, $inline ) );
	}

	public function script_cases(): array {
		return array(
			'ga4 gtag'          => array( 'https://www.googletagmanager.com/gtag/js?id=G-ABC123', '', 'ga4' ),
			'google ads gtag'   => array( 'https://www.googletagmanager.com/gtag/js?id=AW-123', '', 'google_ads' ),
			'gtm'               => array( 'https://www.googletagmanager.com/gtm.js?id=GTM-XXXX', '', 'gtm' ),
			'gtm inline loader' => array( null, "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.src='https://www.googletagmanager.com/gtm.js?id='+i;})(window,document,'script','dataLayer','GTM-XXXX');", 'gtm' ),
			'ga4 inline config' => array( null, "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', 'G-ABC123');", 'ga4' ),
			'meta inline'       => array( null, "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){};}(window, document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','123');", 'meta_pixel' ),
			'meta src'          => array( 'https://connect.facebook.net/en_US/fbevents.js', '', 'meta_pixel' ),
			'clarity'           => array( 'https://www.clarity.ms/tag/abc', '', 'clarity' ),
			'hotjar inline'     => array( null, "(function(h,o,t,j,a,r){h.hj=h.hj||function(){};h._hjSettings={hjid:1,hjsv:6};r.src='https://static.hotjar.com/c/hotjar-'+h._hjSettings.hjid+'.js?sv=';})(window,document);", 'hotjar' ),
			'linkedin'          => array( 'https://snap.licdn.com/li.lms-analytics/insight.min.js', '', 'linkedin' ),
			'tiktok inline'     => array( null, "!function (w, d, t) { w.TiktokAnalyticsObject=t; var ttq=w[t]=w[t]||[]; ttq.load=function(e){var i='https://analytics.tiktok.com/i18n/pixel/events.js';}; ttq.load('C1'); }(window, document, 'ttq');", 'tiktok' ),
			'recaptcha'         => array( 'https://www.google.com/recaptcha/api.js', '', 'recaptcha' ),
			'mailchimp'         => array( 'https://chimpstatic.com/mcjs-connected/js/users/x.js', '', 'mailchimp' ),
		);
	}

	/** @dataProvider iframe_cases */
	public function test_iframe_matches( string $src, string $expected ): void {
		$this->assertSame( $expected, $this->catalog()->match_iframe( $src ) );
	}

	public function iframe_cases(): array {
		return array(
			array( 'https://www.youtube.com/embed/x', 'youtube' ),
			array( 'https://www.youtube-nocookie.com/embed/x', 'youtube' ),
			array( 'https://youtu.be/x', 'youtube' ),
			array( 'https://player.vimeo.com/video/1', 'vimeo' ),
			array( 'https://www.google.com/maps/embed?pb=!1m18', 'google_maps' ),
			array( 'https://maps.google.com/maps?q=Milano&output=embed', 'google_maps' ),
		);
	}

	public function test_img_pixel_matches(): void {
		$this->assertSame( 'meta_pixel', $this->catalog()->match_img( 'https://www.facebook.com/tr?id=1&ev=PageView&noscript=1' ) );
	}

	/** @dataProvider false_positive_cases */
	public function test_no_false_positives( string $kind, string $value ): void {
		$c = $this->catalog();
		switch ( $kind ) {
			case 'inline':
				$this->assertNull( $c->match_script( null, $value ) );
				break;
			case 'src':
				$this->assertNull( $c->match_script( $value, '' ) );
				break;
			case 'iframe':
				$this->assertNull( $c->match_iframe( $value ) );
				break;
			case 'img':
				$this->assertNull( $c->match_img( $value ) );
				break;
		}
	}

	public function false_positive_cases(): array {
		return array(
			'comment mentions google analytics' => array( 'inline', '/* This theme supports google analytics via a plugin. */ var x = 1;' ),
			'youtube logo svg'                  => array( 'img', 'https://example.com/youtube-logo.svg' ),
			'google search iframe'              => array( 'iframe', 'https://www.google.com/search?q=maps' ),
			'gtag helper filename'              => array( 'src', '/wp-content/plugins/foo/js/gtag-helper.js' ),
			'json mentions youtube'             => array( 'inline', '{"@context":"https://schema.org","sameAs":["https://youtube.com/@me","https://facebook.com/me"]}' ),
			'facebook share link script'        => array( 'inline', 'var share = "https://www.facebook.com/sharer/sharer.php?u=" + url;' ),
			'local maps page iframe'            => array( 'iframe', 'https://example.com/maps/embed' ),
		);
	}

	public function test_every_entry_is_complete(): void {
		$may_have_no_cookies = array( 'recaptcha', 'google_maps', 'vimeo', 'google_fonts' );
		$all                 = $this->catalog()->all();
		$expected            = array( 'ga4', 'gtm', 'google_ads', 'meta_pixel', 'clarity', 'hotjar', 'linkedin', 'tiktok', 'youtube', 'vimeo', 'google_maps', 'recaptcha', 'mailchimp', 'google_fonts' );
		foreach ( $expected as $key ) {
			$this->assertArrayHasKey( $key, $all, $key );
		}
		foreach ( $all as $key => $entry ) {
			foreach ( array( 'key', 'name', 'provider', 'category', 'privacy_url', 'match', 'cookies' ) as $field ) {
				$this->assertArrayHasKey( $field, $entry, "$key.$field" );
			}
			$this->assertSame( $key, $entry['key'] );
			$this->assertContains( $entry['category'], array( 'necessary', 'preferences', 'statistics', 'marketing' ) );
			if ( ! in_array( $key, $may_have_no_cookies, true ) ) {
				$this->assertNotEmpty( $entry['cookies'], "$key has cookies" );
			}
			if ( array() === $entry['cookies'] && 'google_fonts' === $key ) {
				$this->assertNotEmpty( $entry['table_note'] ?? '', "$key explains in the cookie table what it does without cookies" );
			}
			foreach ( $entry['match'] as $kind => $patterns ) {
				foreach ( $patterns as $pattern ) {
					$this->assertNotFalse( @preg_match( '~' . $pattern . '~i', '' ), "$key.$kind regex compiles: $pattern" );
				}
			}
		}
		$this->assertSame( 'necessary', $all['recaptcha']['category'] );
		$this->assertNotEmpty( $all['recaptcha']['note'] );
	}

	public function test_custom_rule_matches_with_custom_key(): void {
		$c = $this->catalog()->with_custom_rules(
			array(
				array(
					'label'    => 'Tracker',
					'pattern'  => 'tracker.example.org',
					'category' => 'marketing',
				),
			)
		);
		$this->assertSame( 'custom:0', $c->match_script( 'https://tracker.example.org/t.js', '' ) );
		$this->assertSame( 'custom:0', $c->match_iframe( 'https://tracker.example.org/frame' ) );
		$this->assertNull( $c->match_script( 'https://trackerXexample.org/t.js', '' ), 'literal patterns are quoted' );
		$this->assertNull( $this->catalog()->match_script( 'https://tracker.example.org/t.js', '' ), 'original catalog unchanged' );
	}

	public function test_custom_regex_rule(): void {
		$c = $this->catalog()->with_custom_rules( array( array( 'label' => 'R', 'pattern' => 're:cdn\d+\.track\.io', 'category' => 'statistics' ) ) );
		$this->assertSame( 'custom:0', $c->match_script( 'https://cdn42.track.io/a.js', '' ) );
	}

	public function test_invalid_custom_regex_is_ignored(): void {
		$c = $this->catalog()->with_custom_rules( array( array( 'label' => 'Bad', 'pattern' => 're:([', 'category' => 'statistics' ) ) );
		$this->assertNull( $c->match_script( 'https://x.io/a.js', '' ) );
	}

	public function test_find(): void {
		$this->assertSame( 'YouTube', $this->catalog()->find( 'youtube' )['name'] );
		$this->assertNull( $this->catalog()->find( 'nope' ) );
	}

	public function test_custom_rules_never_apply_to_inline_styles(): void {
		$c = $this->catalog()->with_custom_rules( array( array( 'pattern' => 'facebook', 'category' => 'marketing' ) ) );
		$this->assertNull( $c->match_style( '.elementor-social-icon-facebook{color:#3b5998}' ) );
		$this->assertSame( 'custom:0', $c->match_link( 'https://connect.facebook.net/x.css' ) );
	}
}
