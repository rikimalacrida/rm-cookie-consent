<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RM\CookieConsent\UserAgent;

class UserAgentTest extends TestCase {

	/** @dataProvider cases */
	public function test_summarize( string $ua, string $expected ): void {
		$this->assertSame( $expected, UserAgent::summarize( $ua ) );
	}

	public function cases(): array {
		return array(
			'chrome windows' => array( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome 131 / Windows' ),
			'safari ios'     => array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari 18 / iOS' ),
			'firefox linux'  => array( 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox 133 / Linux' ),
			'edge'           => array( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.2903.70', 'Edge 131 / Windows' ),
			'samsung'        => array( 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36', 'Samsung Internet 26 / Android' ),
			'bot'            => array( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Altro' ),
			'mac chrome'     => array( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome 131 / macOS' ),
			'empty'          => array( '', 'Altro' ),
		);
	}

	public function test_max_40_chars(): void {
		$this->assertLessThanOrEqual( 40, strlen( UserAgent::summarize( str_repeat( 'x', 500 ) . ' Chrome/131.0 Windows' ) ) );
	}
}
