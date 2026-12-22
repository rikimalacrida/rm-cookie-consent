<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase {
	public function test_version_constant_matches_header(): void {
		$header = file_get_contents( dirname( __DIR__, 3 ) . '/rm-cookie-consent.php' );
		preg_match( '/^\s*\*\s*Version:\s*(\d+\.\d+\.\d+)\s*$/m', $header, $version );
		$this->assertNotEmpty( $version );
		$this->assertSame( $version[1], RM_CC_VERSION, 'header and constant agree' );
		preg_match( '/^Stable tag:\s*(\S+)/m', (string) file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' ), $stable );
		$this->assertSame( $version[1], $stable[1] ?? '', 'readme Stable tag agrees' );
	}
}
