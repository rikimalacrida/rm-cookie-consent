<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\ConsentLog;
use RM\CookieConsent\Settings;
use RM\CookieConsent\Snapshots;

class UninstallTest extends \WP_UnitTestCase {

	public function tear_down(): void {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		ConsentLog::install_table();
		Snapshots::install_table();
		parent::tear_down();
	}

	private function table_exists( string $name ): bool {
		global $wpdb;
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
	}

	private function seed(): void {
		ConsentLog::install_table();
		Snapshots::install_table();
		delete_option( 'rm_cc_fingerprint' ); // As on a fresh install: the first sync only records the state.
		update_option( 'rm_cc_revision', 3 );
		update_option( 'rm_cc_detected', array( 'ga4' => array() ) );
		set_transient( 'rm_cc_rl_abc', 1, 60 );
		ConsentLog::schedule();
	}

	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'rm-cookie-consent/rm-cookie-consent.php' );
		}
		include RM_CC_DIR . 'uninstall.php';
	}

	public function test_keeps_data_by_default(): void {
		global $wpdb;
		$this->seed();
		update_option( Settings::OPTION, array( 'banner' => array( 'layout' => 'bar' ) ) );
		$this->uninstall();
		$this->assertSame( 3, (int) get_option( 'rm_cc_revision' ) );
		$this->assertNotFalse( get_option( Settings::OPTION ) );
		$this->assertTrue( $this->table_exists( $wpdb->prefix . 'rm_cc_log' ) );
	}

	public function test_removes_all_when_enabled(): void {
		global $wpdb;
		// The test framework turns CREATE/DROP TABLE into temporary-table queries: use real ones here.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->seed();
		update_option( Settings::OPTION, array( 'delete_data_on_uninstall' => true ) );
		update_user_meta( 1, 'rm_cc_dismissed_detected', array( 'ga4' ) );
		$this->uninstall();
		$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'rm\\_cc\\_%' OR option_name LIKE '\\_transient\\_rm\\_cc\\_%' OR option_name LIKE '\\_transient\\_timeout\\_rm\\_cc\\_%'" );
		$this->assertSame( array(), $left );
		$this->assertFalse( $this->table_exists( $wpdb->prefix . 'rm_cc_log' ) );
		$this->assertFalse( $this->table_exists( $wpdb->prefix . 'rm_cc_snapshots' ) );
		$this->assertFalse( wp_next_scheduled( 'rm_cc_purge_log' ) );
		$this->assertSame( '', get_user_meta( 1, 'rm_cc_dismissed_detected', true ) );
	}
}
