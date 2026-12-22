<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Admin\Admin;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

class RedirectException extends \Exception {}

class AdminTest extends \WP_UnitTestCase {

	private $admin_id;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
		set_current_screen( 'dashboard' );
		add_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
		unset( $_REQUEST['_wpnonce'], $_GET['_wpnonce'], $_REQUEST['key'], $_GET['key'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function throw_redirect( $location ) {
		throw new RedirectException( $location );
	}

	public function test_menu_requires_manage_options(): void {
		remove_all_actions( 'toplevel_page_rm-cc' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Admin::menu();
		$this->assertFalse( has_action( 'toplevel_page_rm-cc' ), 'no page callback for editors' );
		wp_set_current_user( $this->admin_id );
		Admin::menu();
		$this->assertNotFalse( has_action( 'toplevel_page_rm-cc' ) );
		$this->assertStringContainsString( 'page=rm-cc', menu_page_url( 'rm-cc', false ) );
	}

	public function test_settings_registered_with_sanitizer(): void {
		Admin::register_settings();
		$registered = get_registered_settings();
		$this->assertArrayHasKey( Settings::OPTION, $registered );
		$this->assertSame( 'rm_cc', $registered[ Settings::OPTION ]['group'] );
		$clean = sanitize_option( Settings::OPTION, array( 'layout' => 'bar', 'consent' => array( 'days' => 9999 ) ) );
		$this->assertSame( 'bar', $clean['layout'] );
		$this->assertSame( 365, $clean['consent']['days'] );
	}

	public function test_confirm_detected_requires_nonce(): void {
		Services::record_detected( array( 'vimeo' ), home_url( '/' ) );
		$_GET['key']     = 'vimeo';
		$_REQUEST['key'] = 'vimeo';
		try {
			Admin::handle_confirm_detected();
			$this->fail( 'expected wp_die' );
		} catch ( \WPDieException $e ) {
			$this->assertArrayHasKey( 'vimeo', Services::detected() );
		}
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rm_cc_confirm_detected' );
		try {
			Admin::handle_confirm_detected();
		} catch ( RedirectException $e ) {
			$this->assertStringContainsString( 'tab=services', $e->getMessage() );
		}
		$this->assertArrayNotHasKey( 'vimeo', Services::detected() );
		$this->assertContains( 'vimeo', Settings::get( 'blocking.enabled_services' ) );
	}

	public function test_handlers_require_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rm_cc_force_reconsent' );
		$rev                  = Services::revision();
		try {
			Admin::handle_force_reconsent();
			$this->fail( 'expected wp_die' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( $rev, Services::revision() );
		}
	}

	public function test_force_reconsent_bumps_revision(): void {
		$rev                  = Services::revision();
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rm_cc_force_reconsent' );
		try {
			Admin::handle_force_reconsent();
		} catch ( RedirectException $e ) {
			$this->assertStringContainsString( 'tab=advanced', $e->getMessage() );
		}
		$this->assertSame( $rev + 1, Services::revision() );
	}

	public function test_import_rejects_invalid_json_and_keeps_settings(): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'layout' => 'modal' ) ) );
		$this->assertWPError( Admin::import_json( '{not json' ) );
		$this->assertWPError( Admin::import_json( '{"plugin":"other","settings":{"layout":"bar"}}' ) );
		$this->assertWPError( Admin::import_json( '{"plugin":"rm-cookie-consent","settings":"x"}' ) );
		$this->assertSame( 'modal', Settings::get( 'layout' ) );
		$this->assertTrue( Admin::import_json( '{"plugin":"rm-cookie-consent","version":"0.1.0","settings":{"layout":"bar","consent":{"days":5000}}}' ) );
		$this->assertSame( 'bar', Settings::get( 'layout' ) );
		$this->assertSame( 365, Settings::get( 'consent.days' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_import_respects_lock(): void {
		define( 'RM_CC_LOCK_ADVANCED', true );
		$this->assertTrue( Admin::import_json( '{"plugin":"rm-cookie-consent","settings":{"layout":"bar","consent":{"days":10},"blocking":{"auto_block":false}}}' ) );
		$this->assertSame( 'bar', Settings::get( 'layout' ) );
		$this->assertSame( 180, Settings::get( 'consent.days' ) );
		$this->assertTrue( Settings::get( 'blocking.auto_block' ) );
	}

	public function test_export_excludes_log(): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'layout' => 'bar' ) ) );
		$payload = Admin::export_payload();
		$this->assertSame( array( 'plugin', 'version', 'exported_at', 'settings' ), array_keys( $payload ) );
		$this->assertSame( 'rm-cookie-consent', $payload['plugin'] );
		$this->assertSame( 'bar', $payload['settings']['layout'] );
		$json = wp_json_encode( $payload );
		$this->assertStringNotContainsString( '"consent_id":', $json );
		$this->assertStringNotContainsString( '"snapshot_id":', $json );
		$this->assertStringNotContainsString( '"ip":', $json );
		$this->assertTrue( Admin::import_json( $json ), 'an export can be imported back' );
	}

	public function test_detected_notice_shown_once_per_service_until_dismissed(): void {
		Services::record_detected( array( 'youtube', 'hotjar' ), home_url( '/video/' ) );
		$html = get_echo( array( Admin::class, 'notices' ) );
		$this->assertSame( 1, substr_count( $html, 'YouTube' ) );
		$this->assertSame( 1, substr_count( $html, 'Hotjar' ) );
		$this->assertStringContainsString( 'tab=services', $html );
		Admin::dismiss_detected( 'youtube' );
		$html = get_echo( array( Admin::class, 'notices' ) );
		$this->assertStringNotContainsString( 'YouTube', $html );
		$this->assertStringContainsString( 'Hotjar', $html );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', get_echo( array( Admin::class, 'notices' ) ) );
	}

	public function test_notice_when_the_cookie_policy_page_is_missing(): void {
		$html = get_echo( array( Admin::class, 'notices' ) );
		$this->assertStringContainsString( 'rm-cc-notice-policy', $html );
		$this->assertStringContainsString( 'tab=banner', $html );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'policy_page_id' => $page ) ) );
		$this->assertStringNotContainsString( 'rm-cc-notice-policy', get_echo( array( Admin::class, 'notices' ) ) );
	}

	public function test_policy_notice_only_on_the_dashboard_and_plugin_screens(): void {
		set_current_screen( 'edit-post' );
		$this->assertStringNotContainsString( 'rm-cc-notice-policy', get_echo( array( Admin::class, 'notices' ) ) );
		set_current_screen( 'toplevel_page_rm-cc' );
		$this->assertStringContainsString( 'rm-cc-notice-policy', get_echo( array( Admin::class, 'notices' ) ) );
	}

	private function services_tab(): string {
		$_GET['tab'] = 'services';
		$html        = get_echo( array( \RM\CookieConsent\Admin\SettingsPage::class, 'render' ) );
		unset( $_GET['tab'] );
		return $html;
	}

	public function test_google_fonts_hint_points_to_elementor_local_fonts(): void {
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		update_option( 'elementor_local_google_fonts', '0' );
		update_option( 'rm_cc_detected', array( 'google_fonts' => array( 'first_seen' => time(), 'url' => home_url( '/' ) ) ) );
		$html = $this->services_tab();
		$this->assertStringContainsString( 'rm-cc-fonts-hint', $html );
		$this->assertStringContainsString( 'page=elementor-settings#tab-performance', $html );
		update_option( 'elementor_local_google_fonts', '1' );
		$this->assertStringNotContainsString( 'page=elementor-settings#tab-performance', $this->services_tab() );
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
		delete_option( 'elementor_local_google_fonts' );
	}

	public function test_services_tab_does_not_offer_elementor_as_a_blockable_service(): void {
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		$this->assertStringNotContainsString( 'rm-cc-svc-elementor', $this->services_tab() );
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
	}

	public function test_no_fonts_hint_when_google_fonts_is_not_in_use(): void {
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		$this->assertStringNotContainsString( 'rm-cc-fonts-hint', $this->services_tab() );
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
	}

	public function test_saving_enabled_service_clears_detected_entry(): void {
		Services::record_detected( array( 'clarity' ), home_url( '/' ) );
		$rev = Services::revision();
		update_option( Settings::OPTION, Settings::sanitize( array( 'blocking' => array( 'enabled_services' => array( 'clarity' ) ) ), Settings::all() ) );
		$this->assertArrayNotHasKey( 'clarity', Services::detected() );
		$this->assertSame( $rev, Services::revision() );
	}

	public function test_settings_page_renders_each_tab(): void {
		foreach ( array( 'banner', 'design', 'services', 'scripts', 'advanced', 'tools' ) as $tab ) {
			$_GET['tab'] = $tab;
			$html        = get_echo( array( \RM\CookieConsent\Admin\SettingsPage::class, 'render' ) );
			$this->assertStringContainsString( 'nav-tab-active', $html, $tab );
			if ( 'tools' !== $tab ) {
				$this->assertMatchesRegularExpression( '~name=["\']option_page["\'] value=["\']rm_cc["\']~', $html, $tab );
			}
		}
		unset( $_GET['tab'] );
		$_GET['tab'] = 'services';
		$html        = get_echo( array( \RM\CookieConsent\Admin\SettingsPage::class, 'render' ) );
		$this->assertStringContainsString( 'name="rm_cc_settings[blocking][enabled_services][]" value="youtube"', $html );
		$this->assertStringContainsString( 'name="rm_cc_settings[blocking][service_categories][youtube]"', $html );
		unset( $_GET['tab'] );
	}

	public function test_backslashes_in_custom_code_survive_options_php(): void {
		Admin::register_settings();
		$code  = '<script>var re = /\d+/; var s = \'It\\\'s\';</script>';
		$input = array(
			'blocking' => array(
				'custom_services' => array( array( 'name' => 'Test', 'category' => 'statistics', 'head' => $code ) ),
				'custom_rules'    => array(),
			),
		);
		// wp-admin/options.php: update_option( $option, wp_unslash( $_POST[ $option ] ) ) on slashed input.
		update_option( Settings::OPTION, wp_unslash( wp_slash( $input ) ) );
		$this->assertSame( $code, Settings::get( 'blocking.custom_services' )[0]['head'] );
		update_option( Settings::OPTION, wp_unslash( wp_slash( Settings::all() ) ) );
		$this->assertSame( $code, Settings::get( 'blocking.custom_services' )[0]['head'], 'a second save keeps it' );
		$this->assertTrue( Admin::import_json( wp_json_encode( Admin::export_payload() ) ) );
		$this->assertSame( $code, Settings::get( 'blocking.custom_services' )[0]['head'], 'export and import keep it' );
	}
}
