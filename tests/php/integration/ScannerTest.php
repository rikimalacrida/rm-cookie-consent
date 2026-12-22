<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Scanner;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

class ScannerTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		delete_option( Scanner::REPORT_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function page( array $over = array() ): array {
		return array_merge(
			array(
				'url'      => home_url( '/' ),
				'services' => array(),
				'before'   => array(),
				'after'    => array(),
			),
			$over
		);
	}

	private function by( array $list, string $field ): array {
		return array_column( $list, null, $field );
	}

	public function test_cookies_classified_as_known_wordpress_plugin_or_unknown(): void {
		$cookies = $this->by( Scanner::classify_cookies( array( '_ga', '_ga_ABC123', 'wordpress_logged_in_abc', 'wp-settings-1', 'rm_consent', 'foo_track', '_hjSession_12' ) ), 'name' );
		$this->assertSame( 'ga4', $cookies['_ga']['service'] );
		$this->assertSame( 'statistics', $cookies['_ga_ABC123']['category'] );
		$this->assertSame( 'hotjar', $cookies['_hjSession_12']['service'] );
		$this->assertSame( 'core', $cookies['wordpress_logged_in_abc']['source'] );
		$this->assertSame( 'core', $cookies['wp-settings-1']['source'] );
		$this->assertSame( 'plugin', $cookies['rm_consent']['source'] );
		$this->assertSame( 'unknown', $cookies['foo_track']['source'] );
		$this->assertSame( '', $cookies['foo_track']['category'] );
	}

	public function test_services_from_the_pages_and_from_loaded_files_are_recorded(): void {
		$report = Scanner::analyse(
			array(
				'pages'   => array(
					$this->page(
						array(
							'url'      => home_url( '/contatti/' ),
							'services' => array( 'ga4', 'bogus' ),
							'after'    => array( 'https://fonts.gstatic.com/s/roboto/v30/a.woff2', 'https://cdn.example.net/x.js' ),
						)
					),
				),
				'cookies' => array(),
			)
		);
		$services = $this->by( $report['services'], 'key' );
		$this->assertArrayHasKey( 'ga4', $services );
		$this->assertArrayHasKey( 'google_fonts', $services );
		$this->assertArrayNotHasKey( 'bogus', $services );
		$this->assertSame( array( home_url( '/contatti/' ) ), $services['google_fonts']['pages'] );
		$this->assertArrayHasKey( 'ga4', Services::detected() );
		$this->assertArrayHasKey( 'google_fonts', Services::detected() );
		$this->assertSame( array( 'cdn.example.net' ), $report['unknown_hosts'] );
		$this->assertSame( $report, Scanner::report() );
	}

	public function test_files_loaded_before_consent_are_reported_unless_necessary(): void {
		$report = Scanner::analyse(
			array(
				'pages'   => array(
					$this->page(
						array(
							'before' => array(
								'https://fonts.gstatic.com/s/lato/a.woff2',
								'https://www.google.com/recaptcha/api.js',
								'https://cdn.example.net/lib.js',
								'https://cdn.example.net/lib2.js',
							),
						)
					),
				),
				'cookies' => array(),
			)
		);
		$leaks = $this->by( $report['before'], 'host' );
		$this->assertSame( 'google_fonts', $leaks['fonts.gstatic.com']['service'] );
		$this->assertTrue( $leaks['fonts.gstatic.com']['problem'] );
		$this->assertSame( 'necessary', $leaks['www.google.com']['category'] );
		$this->assertFalse( $leaks['www.google.com']['problem'] );
		$this->assertSame( '', $leaks['cdn.example.net']['service'] );
		$this->assertTrue( $leaks['cdn.example.net']['problem'] );
		$this->assertCount( 3, $report['before'], 'one row per host' );
	}

	public function test_foreign_pages_and_bad_urls_are_ignored(): void {
		$report = Scanner::analyse(
			array(
				'pages'   => array(
					$this->page(
						array(
							'url'      => 'https://evil.example/',
							'services' => array( 'ga4' ),
						)
					),
					$this->page( array( 'after' => array( 'javascript:alert(1)', 'data:text/css,x', 'not a url' ) ) ),
				),
				'cookies' => array( '<b>x</b>' ),
			)
		);
		$this->assertSame( array( home_url( '/' ) ), $report['pages'] );
		$this->assertSame( array(), $report['services'] );
		$this->assertSame( array(), $report['unknown_hosts'] );
		$this->assertSame( array(), $report['cookies'] );
	}

	public function test_skipped_pages_of_this_site_are_kept_in_the_report(): void {
		$report = Scanner::analyse(
			array(
				'pages'   => array(),
				'cookies' => array(),
				'skipped' => array( home_url( '/chiuso/' ), 'https://evil.example/' ),
			)
		);
		$this->assertSame( array( home_url( '/chiuso/' ) ), $report['skipped'] );
	}

	public function test_detected_services_not_found_any_more_are_listed_as_stale(): void {
		Services::record_detected( array( 'hotjar', 'ga4' ), home_url( '/' ) );
		$report = Scanner::analyse(
			array(
				'pages'   => array( $this->page( array( 'services' => array( 'ga4' ) ) ) ),
				'cookies' => array(),
			)
		);
		$this->assertSame( array( 'hotjar' ), $report['stale'] );
	}

	public function test_rest_route_for_administrators_only(): void {
		$request = new \WP_REST_Request( 'POST', '/rm-cc/v1/scan' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'pages' => array( $this->page( array( 'services' => array( 'ga4' ) ) ) ), 'cookies' => array( '_ga' ) ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'ga4', $response->get_data()['services'][0]['key'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_removing_a_stale_service(): void {
		Services::record_detected( array( 'hotjar' ), home_url( '/' ) );
		Services::remove_detected( 'hotjar' );
		$this->assertArrayNotHasKey( 'hotjar', Services::detected() );
		$this->assertArrayNotHasKey( 'hotjar', array_column( Services::active(), 'key', 'key' ) );
	}

	public function test_nothing_analysed_offers_nothing_to_remove(): void {
		update_option( 'rm_cc_detected', array( 'ga4' => array( 'first_seen' => 1, 'url' => home_url( '/' ) ) ) );
		$report = Scanner::analyse( array( 'pages' => array(), 'skipped' => array( home_url( '/' ) ) ) );
		$this->assertSame( array(), $report['pages'] );
		$this->assertSame( array(), $report['stale'] );
	}

	public function test_only_services_first_seen_on_analysed_pages_can_be_stale(): void {
		update_option(
			'rm_cc_detected',
			array(
				'ga4'       => array( 'first_seen' => 1, 'url' => home_url( '/' ) ),
				'mailchimp' => array( 'first_seen' => 1, 'url' => home_url( '/newsletter/' ) ),
			)
		);
		$report = Scanner::analyse( array( 'pages' => array( $this->page() ) ) );
		$this->assertSame( array( 'ga4' ), $report['stale'] );
		$report = Scanner::analyse( array( 'pages' => array( $this->page() ), 'skipped' => array( home_url( '/x/' ) ) ) );
		$this->assertSame( array(), $report['stale'], 'not when some page was skipped' );
	}

	public function test_a_host_is_a_problem_when_any_of_its_files_is_not_necessary(): void {
		$report = Scanner::analyse(
			array(
				'pages' => array(
					$this->page(
						array(
							'before' => array(
								'https://www.google.com/recaptcha/api.js',
								'https://www.google.com/pagead/1p-user-list/123/?random=1',
							),
						)
					),
				),
			)
		);
		$hosts = $this->by( $report['before'], 'host' );
		$this->assertTrue( $hosts['www.google.com']['problem'] );
	}
}
