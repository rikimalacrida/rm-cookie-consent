<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase {
	public function test_version_constant_matches_header(): void {
		$header = file_get_contents( dirname( __DIR__, 3 ) . '/rm-cookie-consent.php' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*0\.1\.0\s*$/m', $header );
		$this->assertSame( '0.1.0', RM_CC_VERSION );
	}
}
