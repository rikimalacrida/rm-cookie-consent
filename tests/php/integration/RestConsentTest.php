<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\ConsentLog;

class RestConsentTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		$_SERVER['REMOTE_ADDR']     = '203.0.113.57';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';
		wp_set_current_user( 0 );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function body( array $over = array() ): array {
		return array_merge(
			array(
				'consent_id' => wp_generate_uuid4(),
				'categories' => array(
					'preferences' => false,
					'statistics'  => true,
					'marketing'   => false,
				),
				'revision'   => 1,
				'snapshot'   => 1,
				'method'     => 'preferences',
				'url'        => home_url( '/chi-siamo/' ),
			),
			$over
		);
	}

	private function post( $body ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/rm-cc/v1/consent' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( is_string( $body ) ? $body : wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_valid_post_is_logged_with_anonymized_ip(): void {
		$body = $this->body();
		$res  = $this->post( $body );
		$this->assertSame( 201, $res->get_status() );
		$this->assertSame( array( 'ok' => true ), $res->get_data() );
		$row = ConsentLog::query( array( 'consent_id' => $body['consent_id'] ) )['items'][0];
		$this->assertSame( '203.0.113.0', $row['ip'] );
		$this->assertSame( 'necessary,statistics', $row['accepted'] );
		$this->assertSame( 'preferences', $row['method'] );
		$this->assertSame( 'Firefox 133 / Linux', $row['browser'] );
		$this->assertSame( home_url( '/chi-siamo/' ), $row['url'] );
	}

	public function test_invalid_uuid_400(): void {
		$this->assertSame( 400, $this->post( $this->body( array( 'consent_id' => 'abc' ) ) )->get_status() );
	}

	public function test_unknown_category_400(): void {
		$body                         = $this->body();
		$body['categories']['ads']    = true;
		$this->assertSame( 400, $this->post( $body )->get_status() );
	}

	public function test_invalid_method_400(): void {
		$this->assertSame( 400, $this->post( $this->body( array( 'method' => 'hack' ) ) )->get_status() );
	}

	public function test_foreign_url_400(): void {
		$this->assertSame( 400, $this->post( $this->body( array( 'url' => 'https://evil.example/x' ) ) )->get_status() );
	}

	public function test_body_over_4kb_400(): void {
		$body        = $this->body();
		$body['url'] = home_url( '/?q=' . str_repeat( 'a', 4200 ) );
		$this->assertSame( 400, $this->post( $body )->get_status() );
	}

	public function test_many_visitors_behind_one_network_are_all_logged(): void {
		// Mobile carriers and offices put many visitors behind one /24: each must be logged.
		for ( $i = 0; $i < 60; $i++ ) {
			$this->assertSame( 201, $this->post( $this->body() )->get_status(), "visitor $i" );
		}
	}

	public function test_rate_limit_per_consent_id(): void {
		$body = $this->body();
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertSame( 201, $this->post( $body )->get_status(), "request $i" );
		}
		$this->assertSame( 429, $this->post( $body )->get_status() );
		$this->assertSame( 201, $this->post( $this->body() )->get_status(), 'another visitor is not limited' );
	}

	public function test_rate_limit_per_network(): void {
		add_filter( 'rm_cc_network_rate_limit', static function () {
			return 30;
		} );
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertSame( 201, $this->post( $this->body() )->get_status(), "request $i" );
		}
		$this->assertSame( 429, $this->post( $this->body() )->get_status() );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$this->assertSame( 201, $this->post( $this->body() )->get_status(), 'other network not limited' );
	}

	public function test_no_auth_required_and_no_nonce(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 201, $this->post( $this->body() )->get_status() );
	}

	public function test_forwarded_header_ignored_by_default(): void {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.99';
		$body                            = $this->body();
		$this->post( $body );
		$this->assertSame( '203.0.113.0', ConsentLog::query( array( 'consent_id' => $body['consent_id'] ) )['items'][0]['ip'] );
		add_filter( 'rm_cc_trust_proxy_headers', '__return_true' );
		$body = $this->body();
		$this->post( $body );
		remove_filter( 'rm_cc_trust_proxy_headers', '__return_true' );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		$this->assertSame( '192.0.2.0', ConsentLog::query( array( 'consent_id' => $body['consent_id'] ) )['items'][0]['ip'] );
	}

	public function test_rate_limit_is_a_fixed_window_per_minute(): void {
		add_filter( 'rm_cc_network_rate_limit', static function () {
			return 3;
		} );
		$minute = 1000;
		add_filter( 'rm_cc_rate_window', static function () use ( &$minute ) {
			return $minute;
		} );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( 201, $this->post( $this->body() )->get_status() );
		}
		$this->assertSame( 429, $this->post( $this->body() )->get_status() );
		$minute = 1001;
		$this->assertSame( 201, $this->post( $this->body() )->get_status(), 'a new minute starts a new window, however busy the last one was' );
	}

	public function test_logged_url_has_no_query_string(): void {
		$body = $this->body( array( 'url' => home_url( '/checkout/order-received/12/?key=wc_order_abc&email=a%40b.it#top' ) ) );
		$this->assertSame( 201, $this->post( $body )->get_status() );
		$row = ConsentLog::query( array( 'consent_id' => $body['consent_id'] ) )['items'][0];
		$this->assertSame( home_url( '/checkout/order-received/12/' ), $row['url'] );
	}
}
