<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;
use RM\CookieConsent\Snapshots;

class SnapshotsTest extends \WP_UnitTestCase {

	public function test_table_exists(): void {
		global $wpdb;
		$this->assertSame( Snapshots::table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Snapshots::table() ) ) );
	}

	public function test_snapshot_contains_services_texts_policy_url(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Cookie policy' ) );
		update_option(
			Settings::OPTION,
			Settings::merge(
				Settings::all(),
				array(
					'policy_page_id' => $page,
					'texts'          => array( 'banner_title' => 'Titolo X' ),
					'blocking'       => array( 'enabled_services' => array( 'ga4' ) ),
				)
			)
		);
		$snap = Snapshots::get( Snapshots::current_id() );
		$this->assertSame( Services::revision(), (int) $snap['revision'] );
		$this->assertSame( 'Titolo X', $snap['data']['texts']['banner_title'] );
		$this->assertSame( get_permalink( $page ), $snap['data']['policy_url'] );
		$this->assertSame( 'ga4', $snap['data']['services'][0]['key'] );
		$this->assertSame( 'statistics', $snap['data']['services'][0]['category'] );
		$this->assertSame( Settings::CATEGORIES, array_column( $snap['data']['categories'], 'key' ) );
		$this->assertNotEmpty( $snap['created_at'] );
	}

	public function test_snapshot_records_the_privacy_policy_url(): void {
		$privacy = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Privacy' ) );
		update_option( 'wp_page_for_privacy_policy', $privacy );
		$snap = Snapshots::get( Snapshots::create( 1, false ) );
		$this->assertSame( get_permalink( $privacy ), $snap['data']['privacy_url'] );
	}

	public function test_draft_cookie_policy_is_not_recorded(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) );
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'policy_page_id' => $page ) ) );
		$this->assertSame( '', Snapshots::policy_url() );
	}

	public function test_get_unknown_returns_null(): void {
		$this->assertNull( Snapshots::get( 999999 ) );
	}
}
