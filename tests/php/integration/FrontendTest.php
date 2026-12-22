<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Frontend;
use RM\CookieConsent\Settings;

class FrontendTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		$this->go_to( home_url( '/' ) );
		remove_action( 'wp_footer', 'the_block_template_skip_link' );
	}

	public function tear_down(): void {
		unset( $_GET['elementor-preview'], $_GET['rm_cc_scan'], $_GET['rm_cc_scan_mode'] );
		parent::tear_down();
	}

	private function save( array $changes ): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), $changes ) );
	}

	private function head(): string {
		return get_echo( 'wp_head' );
	}

	private function footer(): string {
		return get_echo( 'wp_footer' );
	}

	public function test_head_prints_config_before_any_other_script(): void {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_enqueue_script( 'other-tracker', 'https://cdn.example.com/other.js', array(), '1', false );
			}
		);
		add_action(
			'wp_head',
			static function () {
				echo '<script>var earlyPluginCode = 1;</script>';
			},
			0
		);
		$html   = $this->head();
		$config = strpos( $html, 'id="rm-cc-config"' );
		$this->assertNotFalse( $config );
		$this->assertLessThan( strpos( $html, 'earlyPluginCode' ), $config );
		$this->assertLessThan( strpos( $html, 'other.js' ), $config );
		$this->assertLessThan( strpos( $html, 'id="rm-cc-head"' ), $config );
	}

	public function test_config_contents(): void {
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'ga4' ) ) ) );
		$config = Frontend::config();
		$this->assertSame( 'rm_consent', $config['cookie'] );
		$this->assertSame( array( 'necessary', 'preferences', 'statistics', 'marketing' ), $config['categories'] );
		$this->assertSame( array( array( 'key' => 'ga4', 'name' => 'Google Analytics 4', 'category' => 'statistics' ) ), $config['services'] );
		$this->assertContains( '_ga', $config['cookiesByCategory']['statistics'] );
		$this->assertSame( rest_url( 'rm-cc/v1/consent' ), $config['logUrl'] );
		$this->assertFalse( $config['infoOnly'] );
		$this->assertIsInt( $config['snapshot'] );
	}

	public function test_consent_mode_default_denied_printed(): void {
		$html = $this->head();
		$this->assertStringContainsString( '"consentMode":true', $html );
		$this->assertStringContainsString( "'default'", $html );
		$this->assertStringContainsString( 'analytics_storage', $html );
	}

	public function test_consent_mode_absent_when_disabled(): void {
		$this->save( array( 'consent' => array( 'consent_mode' => false ) ) );
		$this->assertStringContainsString( '"consentMode":false', $this->head() );
	}

	public function test_info_only_true_when_no_optional_services(): void {
		$this->assertTrue( Frontend::config()['infoOnly'] );
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'recaptcha' ) ) ) );
		$this->assertTrue( Frontend::config()['infoOnly'] );
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'youtube' ) ) ) );
		$this->assertFalse( Frontend::config()['infoOnly'] );
	}

	public function test_footer_markup_has_equal_accept_reject_classes(): void {
		$html = $this->footer();
		$this->assertMatchesRegularExpression( '~<div id="rm-cc" class="rm-cc rm-cc--box rm-cc--bottom-left"[^>]*data-rm-ignore[^>]*hidden~', $html );
		preg_match( '~<button[^>]*class="([^"]+)"[^>]*data-rm-action="accept"~', $html, $accept );
		preg_match( '~<button[^>]*class="([^"]+)"[^>]*data-rm-action="reject"~', $html, $reject );
		$this->assertNotEmpty( $accept );
		$this->assertSame( $accept[1], $reject[1] );
		foreach ( array( 'customize', 'accept-all', 'reject-all', 'save', 'close', 'ok' ) as $action ) {
			$this->assertStringContainsString( 'data-rm-action="' . $action . '"', $html, $action );
		}
		$this->assertStringContainsString( 'role="dialog"', $html );
		$this->assertStringContainsString( 'aria-modal="true"', $html );
		$this->assertSame( 3, substr_count( $html, 'role="switch"' ) );
		$this->assertStringContainsString( 'class="rm-cc-id"', $html );
		$this->assertStringNotContainsString( 'rm-cc-launcher', $html );
	}

	private function page( string $title, string $status = 'publish' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => $title,
				'post_status' => $status,
			)
		);
	}

	public function test_banner_links_cookie_policy_and_wordpress_privacy_page(): void {
		$cookie  = $this->page( 'Cookie policy' );
		$privacy = $this->page( 'Privacy policy' );
		update_option( 'wp_page_for_privacy_policy', $privacy );
		$this->save( array( 'policy_page_id' => $cookie ) );
		$html = $this->footer();
		$this->assertStringContainsString( '<a href="' . get_permalink( $cookie ) . '">Cookie policy</a>', $html );
		$this->assertStringContainsString( '<a href="' . get_permalink( $privacy ) . '">Privacy policy</a>', $html );
	}

	public function test_privacy_link_not_repeated_when_it_is_the_cookie_policy_page(): void {
		$page = $this->page( 'Privacy and cookies' );
		update_option( 'wp_page_for_privacy_policy', $page );
		$this->save( array( 'policy_page_id' => $page ) );
		$html = $this->footer();
		$this->assertStringNotContainsString( '>Privacy policy</a>', $html );
		$this->assertStringContainsString( '>Cookie policy</a>', $html );
	}

	public function test_privacy_link_alone_when_no_cookie_policy_page(): void {
		$privacy = $this->page( 'Privacy policy' );
		update_option( 'wp_page_for_privacy_policy', $privacy );
		$html = $this->footer();
		$this->assertStringContainsString( '>Privacy policy</a>', $html );
		$this->assertStringNotContainsString( '>Cookie policy</a>', $html );
	}

	public function test_unpublished_cookie_policy_page_is_not_linked(): void {
		$this->save( array( 'policy_page_id' => $this->page( 'Cookie policy', 'draft' ) ) );
		$this->assertStringNotContainsString( '>Cookie policy</a>', $this->footer() );
	}

	public function test_config_carries_the_scan_mode(): void {
		$this->assertFalse( Frontend::config()['scan'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['rm_cc_scan']      = \RM\CookieConsent\Scanner::token();
		$_GET['rm_cc_scan_mode'] = 'deny';
		$this->assertSame( 'deny', Frontend::config()['scan'] );
	}

	public function test_no_admin_bar_in_scan_mode(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( apply_filters( 'show_admin_bar', true ) );
		$_GET['rm_cc_scan']      = \RM\CookieConsent\Scanner::token();
		$_GET['rm_cc_scan_mode'] = 'accept';
		$this->assertFalse( apply_filters( 'show_admin_bar', true ), 'the analysis sees the page as a visitor does' );
	}

	public function test_floating_icon(): void {
		$this->save( array( 'floating_icon' => true ) );
		$this->assertStringContainsString( 'class="rm-cc-launcher"', $this->footer() );
	}

	public function test_services_listed_under_their_category(): void {
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'ga4', 'meta_pixel' ) ) ) );
		$html = $this->footer();
		$this->assertMatchesRegularExpression( '~data-rm-cat="statistics".*?Google Analytics 4~s', $html );
		$this->assertMatchesRegularExpression( '~data-rm-cat="marketing".*?Meta Pixel~s', $html );
	}

	public function test_custom_service_head_code_is_blocked_with_category(): void {
		$this->save(
			array(
				'blocking' => array(
					'custom_services' => array(
						array(
							'id'       => 'abc',
							'name'     => 'Tracker',
							'category' => 'statistics',
							'head'     => '<script async src="https://cdn.example.com/t.js"></script><script>t("init")</script>',
							'body'     => '<noscript><img src="https://cdn.example.com/p.gif"></noscript>',
							'cookies'  => array(),
						),
					),
				),
			)
		);
		$head = $this->head();
		$this->assertStringContainsString( 'data-rm-src="https://cdn.example.com/t.js"', $head );
		$this->assertSame( 2, substr_count( $head, 'data-rm-service="custom-abc"' ) );
		$this->assertStringContainsString( 'data-rm-category="statistics"', $head );
		$this->assertStringNotContainsString( ' src="https://cdn.example.com/t.js"', $head );
	}

	public function test_custom_noscript_removed(): void {
		$this->save( array( 'blocking' => array( 'custom_services' => array( array( 'id' => 'abc', 'name' => 'T', 'category' => 'marketing', 'head' => '', 'body' => '<noscript><img src="https://cdn.example.com/p.gif"></noscript><span>ok</span>', 'cookies' => array() ) ) ) ) );
		$footer = $this->footer();
		$this->assertStringNotContainsString( 'p.gif', $footer );
		$this->assertStringContainsString( '<span>ok</span>', $footer );
	}

	public function test_nothing_printed_in_elementor_preview(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['elementor-preview'] = '5';
		$this->assertStringNotContainsString( 'rm-cc', $this->head() );
		$this->assertStringNotContainsString( 'rm-cc', $this->footer() );
	}

	public function test_assets_enqueued_on_public_pages(): void {
		do_action( 'wp_enqueue_scripts' );
		$this->assertTrue( wp_script_is( 'rm-cc-consent', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'rm-cc-consent', 'enqueued' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( 'rm-cc-consent', 'strategy' ) );
	}

	public function test_tokens_printed(): void {
		$html = $this->head();
		$this->assertStringContainsString( '<style id="rm-cc-tokens">', $html );
		$this->assertStringContainsString( '--rm-cc-primary:#1F4E79', $html );
		$this->assertStringContainsString( '--rm-cc-radius:8px', $html );
	}

	public function test_tokens_use_elementor_globals_when_enabled(): void {
		$this->save( array( 'design' => array( 'use_elementor_globals' => true ) ) );
		$this->assertStringContainsString( '--rm-cc-primary:var(--e-global-color-primary, #1F4E79)', $this->head() );
	}

	public function test_no_php_branch_reads_consent_cookie(): void {
		$_COOKIE['rm_consent'] = rawurlencode( '{"v":1}' );
		$with                  = $this->head() . $this->footer();
		unset( $_COOKIE['rm_consent'] );
		$this->assertSame( $with, $this->head() . $this->footer() );
	}
}
