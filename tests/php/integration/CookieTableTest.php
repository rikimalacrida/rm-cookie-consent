<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\CookieTable;
use RM\CookieConsent\Settings;

class CookieTableTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
	}

	private function save( array $changes ): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), $changes ) );
	}

	public function test_groups_by_category_in_order(): void {
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'meta_pixel', 'ga4', 'google_maps' ) ) ) );
		$html = CookieTable::render();
		$pos  = array(
			'necessary'   => strpos( $html, 'data-rm-cat="necessary"' ),
			'preferences' => strpos( $html, 'data-rm-cat="preferences"' ),
			'statistics'  => strpos( $html, 'data-rm-cat="statistics"' ),
			'marketing'   => strpos( $html, 'data-rm-cat="marketing"' ),
		);
		foreach ( $pos as $cat => $p ) {
			$this->assertNotFalse( $p, $cat );
		}
		$this->assertTrue( $pos['necessary'] < $pos['preferences'] && $pos['preferences'] < $pos['statistics'] && $pos['statistics'] < $pos['marketing'] );
		$this->assertMatchesRegularExpression( '~data-rm-cat="statistics".*?<td>_ga</td>.*?Google Ireland Ltd~s', $html );
		$this->assertMatchesRegularExpression( '~data-rm-cat="marketing".*?<td>_fbp</td>~s', $html );
		$this->assertStringContainsString( '<td>rm_consent</td>', $html, 'own consent cookie listed as necessary' );
		$this->assertSame( 4, substr_count( $html, '<th scope="col">' ) * 1 / substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<h3', $html );
		$this->assertStringNotContainsString( 'only uses technical cookies', $html );
	}

	public function test_includes_extra_cookies(): void {
		$this->save( array( 'blocking' => array( 'extra_cookies' => array( array( 'name' => 'my_pref', 'provider' => 'Questo sito', 'purpose' => 'Lingua', 'duration' => '1 anno', 'category' => 'preferences' ) ) ) ) );
		$html = CookieTable::render();
		$this->assertMatchesRegularExpression( '~data-rm-cat="preferences".*?<td>my_pref</td><td>Questo sito</td><td>Lingua</td><td>1 anno</td>~s', $html );
	}

	public function test_custom_service_cookies_listed(): void {
		$this->save( array( 'blocking' => array( 'custom_services' => array( array( 'id' => 'x1', 'name' => 'Pixel X', 'category' => 'marketing', 'head' => '', 'body' => '', 'cookies' => array( array( 'name' => '_px', 'provider' => '', 'purpose' => 'Ads', 'duration' => '1 year' ) ) ) ) ) ) );
		$this->assertMatchesRegularExpression( '~data-rm-cat="marketing".*?<td>_px</td><td>Pixel X</td>~s', CookieTable::render() );
	}

	public function test_service_without_cookies_explains_what_it_sends(): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'blocking' => array( 'enabled_services' => array( 'google_fonts' ) ) ) ) );
		$rows = CookieTable::rows();
		$this->assertSame( 'Google Fonts', $rows['preferences'][0]['name'] );
		$this->assertStringContainsString( 'IP address', $rows['preferences'][0]['purpose'] );
		$this->assertStringNotContainsString( 'only uses technical cookies', CookieTable::render() );
	}

	public function test_elementor_browser_storage_listed_as_necessary(): void {
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		$rows = CookieTable::rows();
		$html = CookieTable::render();
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
		$this->assertContains( 'elementor', array_column( $rows['necessary'], 'name' ) );
		$this->assertStringContainsString( 'only uses technical cookies', $html );
	}

	public function test_only_technical_message(): void {
		$html = CookieTable::render();
		$this->assertStringContainsString( 'This site only uses technical cookies.', $html );
		$this->assertStringContainsString( '<td>rm_consent</td>', $html );
		$this->assertStringNotContainsString( 'data-rm-cat="statistics"', $html );
	}

	public function test_escapes_cookie_fields(): void {
		$this->save( array( 'blocking' => array( 'extra_cookies' => array( array( 'name' => '<script>x</script>', 'provider' => '"><img src=x onerror=alert(1)>', 'purpose' => 'a&b', 'duration' => '1', 'category' => 'statistics' ) ) ) ) );
		$html = CookieTable::render();
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringContainsString( 'a&amp;b', $html );
	}
}
