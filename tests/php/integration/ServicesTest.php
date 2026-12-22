<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;
use RM\CookieConsent\Snapshots;

class ServicesTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		delete_option( 'rm_cc_revision' );
		delete_option( 'rm_cc_fingerprint' );
		delete_option( 'rm_cc_text_hash' );
		Services::sync();
	}

	private function save( array $changes ): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), $changes ) );
	}

	private function keys(): array {
		return array_column( Services::active(), 'category', 'key' );
	}

	public function test_detected_service_becomes_active_with_default_category(): void {
		$this->assertTrue( Services::record_detected( array( 'youtube' ), 'https://example.org/video/' ) );
		$this->assertSame( array( 'youtube' => 'marketing' ), $this->keys() );
		$active = Services::active();
		$this->assertSame( 'detected', $active[0]['source'] );
		$this->assertSame( 'https://example.org/video/', Services::detected()['youtube']['url'] );
	}

	public function test_record_detected_ignores_enabled_and_known(): void {
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'ga4' ) ) ) );
		$this->assertFalse( Services::record_detected( array( 'ga4', 'custom:0', 'nope' ), '/' ) );
		$this->assertTrue( Services::record_detected( array( 'vimeo' ), '/' ) );
		$this->assertFalse( Services::record_detected( array( 'vimeo' ), '/' ) );
	}

	public function test_detection_bumps_revision_and_creates_snapshot(): void {
		$rev  = Services::revision();
		$snap = Snapshots::current_id();
		Services::record_detected( array( 'hotjar' ), '/' );
		$this->assertSame( $rev + 1, Services::revision() );
		$this->assertGreaterThan( $snap, Snapshots::current_id() );
		$this->assertSame( 1, (int) Snapshots::get( Snapshots::current_id() )['reconsent'] );
	}

	public function test_category_override_applies(): void {
		$this->save(
			array(
				'blocking' => array(
					'enabled_services'   => array( 'youtube' ),
					'service_categories' => array( 'youtube' => 'preferences' ),
				),
			)
		);
		$this->assertSame( 'preferences', Services::category_for( 'youtube' ) );
		$this->assertSame( array( 'youtube' => 'preferences' ), $this->keys() );
	}

	public function test_gtm_consent_mode_makes_gtm_necessary(): void {
		$this->assertSame( 'statistics', Services::category_for( 'gtm' ) );
		$this->save( array( 'consent' => array( 'gtm_mode' => 'consent_mode' ) ) );
		$this->assertSame( 'necessary', Services::category_for( 'gtm' ) );
		$this->save( array( 'consent' => array( 'consent_mode' => false ) ) );
		$this->assertSame( 'statistics', Services::category_for( 'gtm' ), 'without Consent Mode GTM cannot be trusted to wait' );
	}

	public function test_custom_rules_and_services_are_active(): void {
		$this->save(
			array(
				'blocking' => array(
					'custom_rules'    => array( array( 'label' => 'Tracker', 'pattern' => 'tracker.example.org', 'category' => 'marketing' ) ),
					'custom_services' => array( array( 'id' => 'abc', 'name' => 'Pixel X', 'category' => 'statistics', 'head' => '', 'body' => '', 'cookies' => array() ) ),
				),
			)
		);
		$this->assertSame( 'marketing', Services::category_for( 'custom:0' ) );
		$this->assertSame( 'statistics', Services::category_for( 'custom-abc' ) );
		$this->assertSame( array( 'custom:0' => 'marketing', 'custom-abc' => 'statistics' ), $this->keys() );
		$this->assertTrue( Services::has_optional() );
	}

	public function test_has_optional_false_with_only_recaptcha(): void {
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'recaptcha' ) ) ) );
		$this->assertFalse( Services::has_optional() );
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'recaptcha', 'ga4' ) ) ) );
		$this->assertTrue( Services::has_optional() );
	}

	public function test_elementor_listed_as_necessary_when_active(): void {
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		$keys = $this->keys();
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
		$this->assertSame( 'necessary', $keys['elementor'] ?? null );
		$this->assertArrayNotHasKey( 'elementor', $this->keys() );
	}

	public function test_elementor_does_not_ask_visitors_again(): void {
		$rev  = Services::revision();
		$snap = Snapshots::current_id();
		add_filter( 'rm_cc_elementor_active', '__return_true' );
		do_action( 'activated_plugin', 'elementor/elementor.php', false );
		$this->assertFalse( Services::has_optional() );
		remove_filter( 'rm_cc_elementor_active', '__return_true' );
		$this->assertSame( $rev, Services::revision() );
		$this->assertGreaterThan( $snap, Snapshots::current_id(), 'the snapshot records the new necessary service' );
	}

	public function test_text_change_creates_snapshot_without_revision_bump(): void {
		$rev  = Services::revision();
		$snap = Snapshots::current_id();
		$this->save( array( 'texts' => array( 'banner_title' => 'Ciao' ) ) );
		$this->assertSame( $rev, Services::revision() );
		$this->assertGreaterThan( $snap, Snapshots::current_id() );
		$this->assertSame( 0, (int) Snapshots::get( Snapshots::current_id() )['reconsent'] );
	}

	public function test_service_change_bumps_revision(): void {
		$rev = Services::revision();
		$this->save( array( 'blocking' => array( 'enabled_services' => array( 'ga4' ) ) ) );
		$this->assertSame( $rev + 1, Services::revision() );
	}

	public function test_unrelated_change_does_nothing(): void {
		$rev  = Services::revision();
		$snap = Snapshots::current_id();
		$this->save( array( 'design' => array( 'radius' => 4 ) ) );
		$this->assertSame( $rev, Services::revision() );
		$this->assertSame( $snap, Snapshots::current_id() );
	}

	public function test_force_reconsent_bumps_revision(): void {
		$rev = Services::revision();
		Services::force_reconsent();
		$this->assertSame( $rev + 1, Services::revision() );
		$this->assertSame( $rev + 1, (int) Snapshots::get( Snapshots::current_id() )['revision'] );
	}

	public function test_confirm_detected_moves_to_enabled_without_revision_bump(): void {
		Services::record_detected( array( 'clarity' ), '/' );
		$rev = Services::revision();
		Services::confirm_detected( 'clarity' );
		$this->assertContains( 'clarity', Settings::get( 'blocking.enabled_services' ) );
		$this->assertArrayNotHasKey( 'clarity', Services::detected() );
		$this->assertSame( $rev, Services::revision() );
		$this->assertSame( 'catalog', Services::active()[0]['source'] );
	}

	public function test_revision_change_does_not_wipe_elementor_css_but_purges_page_caches(): void {
		$this->assertFalse( has_action( 'update_option_rm_cc_revision', array( \RM\CookieConsent\Elementor\Integration::class, 'clear_cache' ) ), 'Elementor CSS files are not deleted on a visitor request' );
		$before = did_action( 'litespeed_purge_all' );
		Services::record_detected( array( 'youtube' ), home_url( '/' ) );
		$this->assertSame( $before + 1, did_action( 'litespeed_purge_all' ), 'cached pages carrying the old revision are purged' );
	}

	public function test_elementor_lightbox_video_marked_for_consent(): void {
		$widget  = new class() {
			public function get_name() {
				return 'video';
			}
			public function get_id() {
				return 'abc';
			}
			public function get_settings_for_display() {
				return array( 'video_type' => 'youtube', 'lightbox' => 'yes', 'youtube_url' => 'https://www.youtube.com/watch?v=x' );
			}
		};
		$json    = wp_json_encode( array( 'type' => 'video', 'videoType' => 'youtube', 'url' => 'https://www.youtube.com/embed/x?feature=oembed' ) );
		$content = '<div class="elementor-wrapper elementor-open-lightbox"><div class="elementor-custom-embed-image-overlay" data-elementor-open-lightbox="yes" data-elementor-lightbox="' . esc_attr( $json ) . '"><img src="t.jpg" alt=""></div></div>';
		$this->go_to( home_url( '/' ) );
		$out = \RM\CookieConsent\Elementor\Integration::video_content( $content, $widget );
		$this->assertStringContainsString( 'data-rm-lightbox="marketing"', $out );
		$this->assertStringContainsString( 'data-rm-service="youtube"', $out );
	}

	public function test_snapshot_refreshed_once_after_a_plugin_update(): void {
		Services::sync();
		update_option( Services::TEXT_HASH_OPTION, 'old' );
		update_option( \RM\CookieConsent\Plugin::VERSION_OPTION, '0.1.1' );
		\RM\CookieConsent\Plugin::deferred_sync();
		$this->assertNotSame( 'old', get_option( Services::TEXT_HASH_OPTION ) );
		$this->assertSame( RM_CC_VERSION, get_option( \RM\CookieConsent\Plugin::VERSION_OPTION ) );
		update_option( Services::TEXT_HASH_OPTION, 'old' );
		\RM\CookieConsent\Plugin::deferred_sync();
		$this->assertSame( 'old', get_option( Services::TEXT_HASH_OPTION ), 'only once' );
	}

	public function test_snapshot_follows_the_privacy_and_cookie_policy_pages(): void {
		Services::sync();
		update_option( Services::TEXT_HASH_OPTION, 'old' );
		update_option( 'wp_page_for_privacy_policy', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertNotSame( 'old', get_option( Services::TEXT_HASH_OPTION ), 'privacy page chosen' );

		$policy = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) );
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'policy_page_id' => $policy ) ) );
		update_option( Services::TEXT_HASH_OPTION, 'old' );
		wp_publish_post( $policy );
		$this->assertNotSame( 'old', get_option( Services::TEXT_HASH_OPTION ), 'cookie policy published' );
	}

	public function test_deactivating_a_plugin_syncs_on_the_next_request(): void {
		Services::sync();
		do_action( 'deactivated_plugin', 'elementor/elementor.php', false );
		$this->assertSame( '1', (string) get_option( \RM\CookieConsent\Plugin::SYNC_PENDING_OPTION ) );
		update_option( Services::TEXT_HASH_OPTION, 'old' );
		\RM\CookieConsent\Plugin::deferred_sync();
		$this->assertNotSame( 'old', get_option( Services::TEXT_HASH_OPTION ) );
		$this->assertFalse( get_option( \RM\CookieConsent\Plugin::SYNC_PENDING_OPTION ) );
	}
}
