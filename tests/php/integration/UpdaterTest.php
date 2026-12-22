<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Updater;

class UpdaterTest extends \WP_UnitTestCase {

	public function test_update_checker_registered_for_slug(): void {
		add_filter( 'rm_cc_update_repo_url', static function () {
			return 'https://github.com/example/rm-cookie-consent/';
		} );
		$checker = Updater::boot();
		$this->assertNotNull( $checker );
		$this->assertSame( 'rm-cookie-consent', $checker->slug );
		$this->assertNotFalse( has_action( 'puc_cron_check_updates-rm-cookie-consent' ) );
		$api  = $checker->getVcsApi();
		$prop = new \ReflectionProperty( $api, 'assetFilterRegex' );
		$prop->setAccessible( true );
		$this->assertSame( '/rm-cookie-consent\.zip$/', $prop->getValue( $api ) );
	}

	public function test_placeholder_repository_is_not_queried(): void {
		$this->assertNull( Updater::boot( 'https://github.com/GITHUB_OWNER/rm-cookie-consent/' ) );
	}
}
