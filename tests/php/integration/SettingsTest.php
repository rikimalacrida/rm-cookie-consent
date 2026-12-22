<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Settings;

class SettingsTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_defaults_returned_when_option_missing(): void {
		$this->assertSame( 'box', Settings::get( 'layout' ) );
		$this->assertSame( 180, Settings::get( 'consent.days' ) );
		$this->assertSame( '#1F4E79', Settings::get( 'design.primary' ) );
	}

	public function test_days_clamped_to_1_365(): void {
		$out = Settings::sanitize( array( 'consent' => array( 'days' => 999 ) ), Settings::defaults() );
		$this->assertSame( 365, $out['consent']['days'] );
		$out = Settings::sanitize( array( 'consent' => array( 'days' => 0 ) ), Settings::defaults() );
		$this->assertSame( 1, $out['consent']['days'] );
	}

	public function test_invalid_enum_falls_back(): void {
		$out = Settings::sanitize( array( 'layout' => 'popup' ), Settings::defaults() );
		$this->assertSame( 'box', $out['layout'] );
	}

	public function test_colors_sanitized(): void {
		$current = Settings::defaults();
		$out     = Settings::sanitize( array( 'design' => array( 'primary' => 'red;}' ) ), $current );
		$this->assertSame( '#1F4E79', $out['design']['primary'] );
		$out = Settings::sanitize( array( 'design' => array( 'primary' => '#00aa00' ) ), $current );
		$this->assertSame( '#00aa00', $out['design']['primary'] );
	}

	public function test_partial_tab_merges(): void {
		$current                     = Settings::defaults();
		$current['design']['radius'] = 16;
		$out                         = Settings::sanitize( array( 'texts' => array( 'accept' => 'Ok' ) ), $current );
		$this->assertSame( 'Ok', $out['texts']['accept'] );
		$this->assertSame( 16, $out['design']['radius'] );
	}

	public function test_long_texts_allow_only_basic_html(): void {
		$out = Settings::sanitize( array( 'texts' => array( 'banner_text' => 'Hi <a href="https://x.it">x</a><script>alert(1)</script><strong>b</strong>' ) ), Settings::defaults() );
		$this->assertStringContainsString( '<a href="https://x.it">x</a>', $out['texts']['banner_text'] );
		$this->assertStringContainsString( '<strong>b</strong>', $out['texts']['banner_text'] );
		$this->assertStringNotContainsString( '<script>', $out['texts']['banner_text'] );
	}

	public function test_custom_service_code_requires_unfiltered_html(): void {
		$current                                  = Settings::defaults();
		$current['blocking']['custom_services'][] = array(
			'id'       => 'a1',
			'name'     => 'X',
			'category' => 'statistics',
			'head'     => '<script>old()</script>',
			'body'     => '',
			'cookies'  => array(),
		);
		$input = array(
			'blocking' => array(
				'custom_services' => array(
					array(
						'id'       => 'a1',
						'name'     => 'X',
						'category' => 'statistics',
						'head'     => '<script>evil()</script>',
						'body'     => '',
					),
				),
			),
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$user = wp_get_current_user();
		$user->remove_cap( 'unfiltered_html' );
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered' ), 10, 2 );
		$out = Settings::sanitize( $input, $current );
		remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered' ), 10 );
		$this->assertSame( '<script>old()</script>', $out['blocking']['custom_services'][0]['head'] );
	}

	public function deny_unfiltered( $caps, $cap ) {
		return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
	}

	public function test_custom_service_code_kept_raw_with_unfiltered_html(): void {
		$input = array(
			'blocking' => array(
				'custom_services' => array(
					array(
						'name'     => 'GA',
						'category' => 'statistics',
						'head'     => '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>',
					),
				),
			),
		);
		$out   = Settings::sanitize( $input, Settings::defaults() );
		$svc   = $out['blocking']['custom_services'][0];
		$this->assertSame( $input['blocking']['custom_services'][0]['head'], $svc['head'] );
		$this->assertNotEmpty( $svc['id'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_locked_keys_ignored_when_constant_defined(): void {
		define( 'RM_CC_LOCK_ADVANCED', true );
		$current = Settings::defaults();
		$out     = Settings::sanitize(
			array(
				'blocking' => array( 'auto_block' => false ),
				'consent'  => array( 'days' => 10 ),
				'texts'    => array( 'accept' => 'Si' ),
			),
			$current
		);
		$this->assertTrue( $out['blocking']['auto_block'] );
		$this->assertSame( 180, $out['consent']['days'] );
		$this->assertSame( 'Si', $out['texts']['accept'] );
		$this->assertTrue( Settings::is_locked( 'blocking' ) );
	}

	public function test_unknown_category_rejected(): void {
		$out = Settings::sanitize(
			array(
				'blocking' => array(
					'service_categories' => array(
						'ga4'     => 'statistics',
						'youtube' => 'evil',
					),
				),
			),
			Settings::defaults()
		);
		$this->assertSame( array( 'ga4' => 'statistics' ), $out['blocking']['service_categories'] );
	}

	public function test_checkbox_missing_in_submitted_group_means_false(): void {
		$out = Settings::sanitize( array( 'consent' => array( 'days' => 30 ) ), Settings::defaults() );
		$this->assertTrue( $out['consent']['consent_mode'], 'groups not submitted as a form keep values' );
		$out = Settings::sanitize(
			array(
				'consent' => array( 'days' => 30 ),
				'_bools'  => array( 'consent.consent_mode', 'show_close' ),
			),
			Settings::defaults()
		);
		$this->assertFalse( $out['consent']['consent_mode'], 'a checkbox rendered in the form but not submitted turns off' );
		$this->assertFalse( $out['show_close'] );
		$this->assertArrayNotHasKey( '_bools', $out );
	}

	public function test_custom_service_cookies_text_parsed(): void {
		$out = Settings::sanitize(
			array(
				'blocking' => array(
					'custom_services' => array(
						'_' => '',
						array(
							'name'         => 'Pixel',
							'category'     => 'marketing',
							'cookies_text' => "_px | 1 year | Tracks visits\n\n  _py|30 days|Other  \n",
						),
					),
				),
			),
			Settings::defaults()
		);
		$cookies = $out['blocking']['custom_services'][0]['cookies'];
		$this->assertSame( array( 'name' => '_px', 'provider' => '', 'purpose' => 'Tracks visits', 'duration' => '1 year' ), $cookies[0] );
		$this->assertSame( '_py', $cookies[1]['name'] );
		$this->assertCount( 2, $cookies );
	}

	public function test_empty_list_sentinels_clear_lists(): void {
		$current                                = Settings::defaults();
		$current['blocking']['custom_rules'][]  = array( 'label' => 'a', 'pattern' => 'x.com', 'category' => 'marketing' );
		$current['blocking']['enabled_services'] = array( 'ga4' );
		$out = Settings::sanitize( array( 'blocking' => array( 'custom_rules' => array( '_' => '' ), 'enabled_services' => array( '' ) ) ), $current );
		$this->assertSame( array(), $out['blocking']['custom_rules'] );
		$this->assertSame( array(), $out['blocking']['enabled_services'] );
	}
}
