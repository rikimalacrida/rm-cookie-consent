<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Context;

class ContextTest extends \WP_UnitTestCase {

	public function tear_down(): void {
		unset( $_GET['elementor-preview'], $_GET['action'], $_GET['rm_cc_scan'], $_GET['rm_cc_scan_mode'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_scan_mode_needs_an_administrator_and_their_token(): void {
		$this->assertNull( Context::scan_mode() );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$token                     = \RM\CookieConsent\Scanner::token();
		$_GET['rm_cc_scan']        = $token;
		$_GET['rm_cc_scan_mode']   = 'accept';
		$this->assertSame( 'accept', Context::scan_mode() );
		$_GET['rm_cc_scan_mode'] = 'deny';
		$this->assertSame( 'deny', Context::scan_mode() );
		$_GET['rm_cc_scan_mode'] = 'other';
		$this->assertNull( Context::scan_mode(), 'unknown mode' );
		$_GET['rm_cc_scan_mode'] = 'accept';
		$_GET['rm_cc_scan']      = 'wrong';
		$this->assertNull( Context::scan_mode(), 'wrong token' );
		$_GET['rm_cc_scan'] = $token;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( Context::scan_mode(), 'not an administrator' );
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $other );
		$this->assertNull( Context::scan_mode(), "another administrator's token" );
	}

	public function test_true_on_front_page(): void {
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( Context::is_public_page() );
	}

	public function test_false_in_admin_rest_ajax_feed(): void {
		set_current_screen( 'dashboard' );
		$this->assertFalse( Context::is_public_page(), 'admin' );
		set_current_screen( 'front' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertFalse( Context::is_public_page(), 'ajax' );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertFalse( Context::is_public_page(), 'cron' );
		remove_filter( 'wp_doing_cron', '__return_true' );

		$this->go_to( get_feed_link() );
		$this->assertFalse( Context::is_public_page(), 'feed' );

		$this->go_to( home_url( '/' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertFalse( Context::is_public_page(), 'post request' );
	}

	public function test_false_on_sitemap(): void {
		$this->go_to( home_url( '/' ) );
		set_query_var( 'sitemap', 'index' );
		$this->assertFalse( Context::is_public_page() );
	}

	public function test_false_with_elementor_preview_query_var(): void {
		$this->go_to( home_url( '/' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET['elementor-preview'] = '12';
		$this->assertTrue( Context::is_elementor_editing() );
		$this->assertFalse( Context::is_public_page() );
		unset( $_GET['elementor-preview'] );
		$_GET['action'] = 'elementor';
		$this->assertTrue( Context::is_elementor_editing() );
	}

	public function test_elementor_preview_parameter_ignored_for_visitors(): void {
		$this->go_to( home_url( '/' ) );
		wp_set_current_user( 0 );
		$_GET['elementor-preview'] = '12';
		$this->assertFalse( Context::is_elementor_editing(), 'anyone could switch blocking off with ?elementor-preview' );
		$this->assertTrue( Context::is_public_page() );
		unset( $_GET['elementor-preview'] );
		$_GET['action'] = 'elementor';
		$this->assertFalse( Context::is_elementor_editing() );
		unset( $_GET['action'] );
	}

	public function test_scan_request_renders_as_a_visitor_and_is_not_cached(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$_GET['rm_cc_scan']      = \RM\CookieConsent\Scanner::token();
		$_GET['rm_cc_scan_mode'] = 'accept';
		$before                  = did_action( 'litespeed_control_set_nocache' );
		Context::boot_scan();
		try {
			$this->assertSame( 0, get_current_user_id(), 'plugins render the page for a visitor' );
			$this->assertSame( 'accept', Context::scan_mode(), 'mode kept after the user is dropped' );
			$this->assertSame( $before + 1, did_action( 'litespeed_control_set_nocache' ) );
			$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		} finally {
			Context::boot_scan( true );
		}
		$this->assertNull( Context::scan_mode(), 'reset' );
	}

	public function test_boot_does_nothing_without_a_valid_token(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$_GET['rm_cc_scan']      = 'wrong';
		$_GET['rm_cc_scan_mode'] = 'accept';
		Context::boot_scan();
		$this->assertSame( $admin, get_current_user_id() );
		Context::boot_scan( true );
	}
}
