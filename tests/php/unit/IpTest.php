<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RM\CookieConsent\Ip;

class IpTest extends TestCase {

	/** @dataProvider cases */
	public function test_anonymize( string $in, string $out ): void {
		$this->assertSame( $out, Ip::anonymize( $in ) );
	}

	public function cases(): array {
		return array(
			array( '203.0.113.57', '203.0.113.0' ),
			array( '2001:db8:85a3:1234:5678:8a2e:370:7334', '2001:db8:85a3::' ),
			array( '::ffff:203.0.113.57', '::ffff:203.0.113.0' ),
			array( 'garbage', '' ),
			array( '', '' ),
		);
	}
}
