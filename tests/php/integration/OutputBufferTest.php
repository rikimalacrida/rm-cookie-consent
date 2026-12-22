<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\OutputBuffer;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

class OutputBufferTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'rm_cc_detected' );
		$this->go_to( home_url( '/' ) );
		remove_action( 'wp_footer', 'the_block_template_skip_link' );
	}

	private function page(): string {
		return "<!DOCTYPE html>\n<html><head>" . get_echo( 'wp_head' ) . '</head><body><main><iframe src="https://www.youtube.com/embed/xyz" title="Video"></iframe></main>' . get_echo( 'wp_footer' ) . '</body></html>';
	}

	public function test_page_with_youtube_iframe_is_rewritten_and_detected(): void {
		$_SERVER['REQUEST_URI'] = '/video/';
		$out                    = OutputBuffer::filter( $this->page(), array( 'Content-Type: text/html; charset=UTF-8' ) );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/xyz"', $out );
		$this->assertStringContainsString( 'data-rm-service="youtube"', $out );
		$this->assertArrayHasKey( 'youtube', Services::detected() );
		$this->assertSame( home_url( '/video/' ), Services::detected()['youtube']['url'] );
	}

	public function test_json_response_untouched(): void {
		$json = '{"html":"<iframe src=\"https://www.youtube.com/embed/xyz\"></iframe>"}';
		$this->assertSame( $json, OutputBuffer::filter( $json, array( 'Content-Type: application/json' ) ) );
		$this->assertSame( array(), Services::detected() );
	}

	public function test_auto_block_disabled_means_no_buffer(): void {
		$this->save_auto_block( false );
		$this->assertFalse( OutputBuffer::should_start() );
		$this->save_auto_block( true );
		$this->assertTrue( OutputBuffer::should_start() );
	}

	private function save_auto_block( bool $on ): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'blocking' => array( 'auto_block' => $on ) ) ) );
	}

	public function test_html_identical_with_and_without_consent_cookie(): void {
		Services::record_detected( array( 'youtube' ), home_url( '/' ) );
		$_COOKIE['rm_consent'] = rawurlencode( wp_json_encode( array( 'v' => 1, 'id' => wp_generate_uuid4(), 'rev' => Services::revision(), 'snap' => 1, 'cats' => array( 'preferences' => 1, 'statistics' => 1, 'marketing' => 1 ), 'ts' => time() ) ) );
		$with = OutputBuffer::filter( $this->page(), array() );
		unset( $_COOKIE['rm_consent'] );
		$without = OutputBuffer::filter( $this->page(), array() );
		$this->assertSame( $without, $with );
		$this->assertStringContainsString( 'data-rm-src="https://www.youtube.com/embed/xyz"', $with );
	}
}
