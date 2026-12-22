<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Admin\Admin;
use RM\CookieConsent\Admin\ScanPage;
use RM\CookieConsent\Scanner;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

class ScanPageTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		delete_option( Scanner::REPORT_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		add_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
		unset( $_REQUEST['key'], $_REQUEST['_wpnonce'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function throw_redirect( $location ) {
		throw new \RuntimeException( 'redirect:' . $location );
	}

	public function test_page_lists_pages_to_analyse_and_a_start_button(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Contatti' ) );
		$html = get_echo( array( ScanPage::class, 'render' ) );
		$this->assertStringContainsString( 'id="rm-cc-scan-start"', $html );
		$this->assertStringContainsString( 'value="' . esc_attr( home_url( '/' ) ) . '"', $html );
		$this->assertStringContainsString( 'value="' . esc_attr( get_permalink( $page ) ) . '"', $html );
		$this->assertStringContainsString( 'rm-cc-scan-extra', $html );
		$this->assertStringNotContainsString( 'rm-cc-scan-report', $html, 'no report yet' );
	}

	public function test_report_with_only_technical_cookies_says_so(): void {
		Scanner::analyse(
			array(
				'pages'   => array(
					array(
						'url'      => home_url( '/' ),
						'services' => array(),
						'before'   => array(),
						'after'    => array(),
					),
				),
				'cookies' => array( 'rm_consent', 'wp-settings-1' ),
			)
		);
		$html = get_echo( array( ScanPage::class, 'render' ) );
		$this->assertStringContainsString( 'rm-cc-scan-report', $html );
		$this->assertStringContainsString( 'rm-cc-verdict-ok', $html );
	}

	public function test_report_shows_problems_services_unknown_cookies_and_stale_services(): void {
		Services::record_detected( array( 'hotjar' ), home_url( '/' ) );
		Scanner::analyse(
			array(
				'pages'   => array(
					array(
						'url'      => home_url( '/?page_id=5' ),
						'services' => array( 'ga4' ),
						'before'   => array( 'https://fonts.gstatic.com/s/a.woff2' ),
						'after'    => array( 'https://cdn.example.net/x.js' ),
					),
				),
				'cookies' => array( 'foo_track', '_ga' ),
			)
		);
		Scanner::analyse( array_merge( Scanner::report() ? array() : array(), array( 'pages' => array( array( 'url' => home_url( '/' ), 'services' => array( 'ga4' ), 'before' => array( 'https://fonts.gstatic.com/s/a.woff2' ), 'after' => array( 'https://cdn.example.net/x.js' ) ), array( 'url' => home_url( '/?page_id=5' ), 'services' => array( 'ga4' ), 'before' => array(), 'after' => array() ) ), 'cookies' => array( 'foo_track', '_ga' ) ) ) );
		$html = get_echo( array( ScanPage::class, 'render' ) );
		$this->assertStringContainsString( 'rm-cc-verdict-warn', $html );
		$this->assertStringContainsString( 'Google Analytics 4', $html );
		$this->assertStringContainsString( 'fonts.gstatic.com', $html );
		$this->assertStringContainsString( 'foo_track', $html );
		$this->assertStringContainsString( 'cdn.example.net', $html );
		$this->assertStringContainsString( '<td>/, /?page_id=5</td>', $html );
		$this->assertStringContainsString( 'action=rm_cc_remove_detected&amp;key=hotjar', str_replace( '&#038;', '&amp;', $html ) );
	}

	public function test_remove_detected_action(): void {
		Services::record_detected( array( 'hotjar' ), home_url( '/' ) );
		$_REQUEST['key']      = 'hotjar';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rm_cc_remove_detected' );
		try {
			Admin::handle_remove_detected();
			$this->fail( 'expected redirect' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'page=rm-cc-scan', $e->getMessage() );
		}
		$this->assertArrayNotHasKey( 'hotjar', Services::detected() );
	}

	public function test_no_verdict_when_no_page_was_analysed(): void {
		Scanner::analyse( array( 'pages' => array(), 'skipped' => array( home_url( '/' ) ) ) );
		$html = get_echo( array( ScanPage::class, 'render' ) );
		$this->assertStringNotContainsString( 'rm-cc-verdict-ok', $html );
		$this->assertStringContainsString( 'rm-cc-verdict-none', $html );
	}

	public function test_unknown_hosts_prevent_the_green_verdict(): void {
		Scanner::analyse( array( 'pages' => array( array( 'url' => home_url( '/' ), 'after' => array( 'https://cdn.unknown-tracker.example/t.js' ) ) ) ) );
		$html = get_echo( array( ScanPage::class, 'render' ) );
		$this->assertStringNotContainsString( 'rm-cc-verdict-ok', $html );
		$this->assertStringContainsString( 'rm-cc-verdict-warn', $html );
	}
}
