<?php
namespace RM\CookieConsent\Tests\Integration;

class ActivationTest extends \WP_UnitTestCase {
	public function test_plugin_is_active_and_booted(): void {
		$this->assertTrue( is_plugin_active( 'rm-cookie-consent/rm-cookie-consent.php' ) );
		$this->assertSame( 1, did_action( 'rm_cc_booted' ) );
	}
}
