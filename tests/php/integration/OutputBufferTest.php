<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\OutputBuffer;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

class OutputBufferTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		OutputBuffer::flush_detected(); // Detections a previous test left for the end of its request.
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
		$_SERVER['QUERY_STRING'] = '';
		$out                    = OutputBuffer::filter( $this->page(), array( 'Content-Type: text/html; charset=UTF-8' ) );
		OutputBuffer::flush_detected();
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

	public function test_runs_before_an_optimizer_buffer_opened_later(): void {
		$this->assertSame( PHP_INT_MAX, has_action( 'template_redirect', array( OutputBuffer::class, 'start' ) ), 'innermost buffer' );
		// WP Rocket opens its buffer at template_redirect priority 2 and delays every JavaScript script.
		$optimizer = static function ( $html ) {
			return preg_replace( '~<script(?![^>]*type="text/plain")([^>]*) src=~', '<script type="rocketlazyloadscript"$1 data-rocket-src=', $html );
		};
		$level = ob_get_level();
		ob_start();
		ob_start( $optimizer );
		OutputBuffer::start();
		echo '<!DOCTYPE html><html><head><script async src="https://connect.facebook.net/en_US/fbevents.js"></script></head><body></body></html>';
		while ( ob_get_level() > $level + 1 ) {
			ob_end_flush();
		}
		$out = ob_get_clean();
		$this->assertStringContainsString( 'type="text/plain"', $out );
		$this->assertStringContainsString( 'data-rm-src="https://connect.facebook.net/en_US/fbevents.js"', $out );
		$this->assertStringNotContainsString( 'rocketlazyloadscript', $out );
	}

	public function test_own_scripts_excluded_from_optimizers(): void {
		$head = get_echo( 'wp_head' );
		$this->assertMatchesRegularExpression( '~<script(?=[^>]*id="rm-cc-config")(?=[^>]*data-no-optimize="1")~', $head );
		$this->assertMatchesRegularExpression( '~<script(?=[^>]*id="rm-cc-head")(?=[^>]*data-cfasync="false")~', $head );
		$this->assertContains( 'rm-cookie-consent', apply_filters( 'rocket_delay_js_exclusions', array() ) );
		$this->assertContains( 'rmConsentConfig', apply_filters( 'rocket_delay_js_exclusions', array() ) );
		$this->assertContains( 'rm-cookie-consent', apply_filters( 'rocket_exclude_defer_js', array() ) );
		$this->assertContains( 'rm-cookie-consent', apply_filters( 'litespeed_optm_js_defer_exc', array() ) );
		$tag = apply_filters( 'script_loader_tag', '<script src="x/consent.js" id="rm-cc-consent-js"></script>', 'rm-cc-consent', 'x/consent.js' );
		$this->assertStringContainsString( 'data-no-optimize="1"', $tag );
	}

	private function inline_detection_page(): string {
		return '<!DOCTYPE html><html><head><script>var elementorFrontendConfig={"title":"Risultati per _hjSettings"};</script></head><body></body></html>';
	}

	public function test_detection_not_recorded_from_search_query_or_404(): void {
		$this->set_permalink_structure( '/%postname%/' );
		foreach ( array( '/?s=_hjSettings', '/?utm=_hjSettings', '/missing-page-xyz/' ) as $path ) {
			$this->go_to( home_url( $path ) );
			$_SERVER['REQUEST_URI']  = $path;
			$_SERVER['QUERY_STRING'] = (string) wp_parse_url( $path, PHP_URL_QUERY );
			$out                     = OutputBuffer::filter( $this->inline_detection_page(), array() );
			OutputBuffer::flush_detected();
			$this->assertStringContainsString( 'type="text/plain"', $out, 'still blocked on ' . $path );
			$this->assertSame( array(), Services::detected(), 'not recorded on ' . $path );
		}
		$_SERVER['QUERY_STRING'] = '';
		$this->go_to( home_url( '/' ) );
		$_SERVER['REQUEST_URI'] = '/';
		OutputBuffer::filter( $this->inline_detection_page(), array() );
		OutputBuffer::flush_detected();
		$this->assertArrayHasKey( 'hotjar', Services::detected(), 'recorded on a normal page' );
	}

	public function test_detection_written_after_the_response_not_inside_the_buffer(): void {
		$_SERVER['REQUEST_URI']  = '/video/';
		$_SERVER['QUERY_STRING'] = '';
		OutputBuffer::filter( $this->page(), array() );
		$this->assertSame( array(), Services::detected(), 'nothing written while the page is being sent' );
		OutputBuffer::flush_detected();
		$this->assertArrayHasKey( 'youtube', Services::detected() );
	}
}
