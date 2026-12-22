<?php
namespace RM\CookieConsent\Tests\Integration;

class ShortcodesTest extends \WP_UnitTestCase {

	public function test_preferences_shortcode_markup(): void {
		$this->assertSame( '<a href="#preferenze-cookie" class="rm-open-cookie-preferences">Cookie preferences</a>', do_shortcode( '[rm_cookie_preferences]' ) );
		$this->assertSame( '<a href="#preferenze-cookie" class="rm-open-cookie-preferences btn big">Preferenze &amp; cookie</a>', do_shortcode( '[rm_cookie_preferences text="Preferenze & cookie" class="btn big"]' ) );
		$this->assertStringNotContainsString( '"><', do_shortcode( '[rm_cookie_preferences class="x&quot;&gt;&lt;b"]' ) );
	}

	public function test_cookie_table_shortcode(): void {
		$this->assertStringContainsString( 'class="rm-cc-cookie-table"', do_shortcode( '[rm_cookie_table]' ) );
	}
}
