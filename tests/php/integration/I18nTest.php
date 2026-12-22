<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Settings;

class I18nTest extends \WP_UnitTestCase {

	private function with_italian( callable $fn ) {
		unload_textdomain( 'rm-cookie-consent' );
		load_textdomain( 'rm-cookie-consent', RM_CC_DIR . 'languages/rm-cookie-consent-it_IT.mo', 'it_IT' );
		try {
			return $fn();
		} finally {
			unload_textdomain( 'rm-cookie-consent' );
		}
	}

	public function test_italian_defaults(): void {
		$t = $this->with_italian( array( Settings::class, 'default_texts' ) );
		$this->assertSame( 'Accetta', $t['accept'] );
		$this->assertSame( 'Rifiuta', $t['reject'] );
		$this->assertSame( 'Personalizza', $t['customize'] );
		$this->assertSame( 'Accetta tutti', $t['accept_all'] );
		$this->assertSame( 'Rifiuta tutti', $t['reject_all'] );
		$this->assertSame( 'Salva le scelte', $t['save'] );
		$this->assertSame( 'Ho capito', $t['info_ok'] );
		$this->assertSame( 'Preferenze cookie', $t['prefs_title'] );
		$this->assertSame( 'Rispettiamo la tua privacy', $t['banner_title'] );
		$this->assertSame( 'Questo contenuto è fornito da %s, che potrebbe usare cookie. Per vederlo serve il tuo consenso.', $t['placeholder_text'] );
		$this->assertSame( 'Accetta e carica', $t['placeholder_button'] );
	}

	public function test_untouched_texts_follow_site_language(): void {
		// Saving the form with the default (English) texts stores nothing for them...
		$saved = Settings::sanitize( array( 'texts' => array_merge( Settings::default_texts(), array( 'banner_title' => 'Ciao' ) ) ), Settings::defaults() );
		update_option( Settings::OPTION, $saved );
		$this->assertSame( array( 'banner_title' => 'Ciao' ), get_option( Settings::OPTION )['texts'] );
		// ...so an Italian visitor gets the Italian defaults, and the customised title stays.
		$t = $this->with_italian( array( Settings::class, 'texts' ) );
		$this->assertSame( 'Accetta', $t['accept'] );
		$this->assertSame( 'Ciao', $t['banner_title'] );
	}

	public function test_polylang_strings_registered_and_translated(): void {
		require_once __DIR__ . '/fixtures/polylang-stubs.php';
		$GLOBALS['rm_pll_registered'] = array();
		do_action( 'init' );
		$this->assertArrayHasKey( 'accept', $GLOBALS['rm_pll_registered'] );
		$this->assertSame( 'Cookie Consent', $GLOBALS['rm_pll_registered']['accept'][1] );
		$this->assertSame( '[pll] Accept', Settings::texts()['accept'] );
	}

	public function test_wpml_config_declares_texts(): void {
		$xml = simplexml_load_file( RM_CC_DIR . 'wpml-config.xml' );
		$key = $xml->xpath( '//admin-texts/key[@name="rm_cc_settings"]/key[@name="texts"]/key' );
		$names = array_map( static function ( $k ) {
			return (string) $k['name'];
		}, $key );
		$this->assertEqualsCanonicalizing( array_keys( Settings::default_texts() ), $names );
	}

	public function test_pot_contains_all_strings(): void {
		$cli = getenv( 'RM_WP_CLI' ) ? getenv( 'RM_WP_CLI' ) : '/home/user/wp-env/wp-cli.phar';
		if ( ! is_readable( $cli ) ) {
			$this->markTestSkipped( 'WP-CLI not available' );
		}
		$tmp = tempnam( sys_get_temp_dir(), 'pot' );
		exec( 'php ' . escapeshellarg( $cli ) . ' i18n make-pot ' . escapeshellarg( RM_CC_DIR ) . ' ' . escapeshellarg( $tmp ) . ' --slug=rm-cookie-consent --domain=rm-cookie-consent --exclude=vendor,node_modules,tests,bin,assets/dist,build,docs --allow-root 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
		$count = static function ( $file ) {
			return preg_match_all( '/^msgid "/m', (string) file_get_contents( $file ) );
		};
		$this->assertSame( $count( $tmp ), $count( RM_CC_DIR . 'languages/rm-cookie-consent.pot' ), 'run bin/i18n.sh' );
		$po = (string) file_get_contents( RM_CC_DIR . 'languages/rm-cookie-consent-it_IT.po' );
		$this->assertSame( 0, preg_match_all( '/^msgstr ""\n\n/m', $po . "\n" ) - 0, 'every string translated' );
		unlink( $tmp );
	}
}
