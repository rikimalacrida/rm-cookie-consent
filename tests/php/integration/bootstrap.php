<?php
/**
 * Integration bootstrap: real WordPress via wp-phpunit. The plugin must be
 * linked into the core's plugins directory (bin/test-env.sh up does it).
 */
$root = dirname( __DIR__, 3 );
require $root . '/vendor/autoload.php';
require $root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
$tests_dir = getenv( 'WP_PHPUNIT__DIR' ) ?: $root . '/vendor/wp-phpunit/wp-phpunit';
require $tests_dir . '/includes/functions.php';
$GLOBALS['wp_tests_options'] = array( 'active_plugins' => array( 'rm-cookie-consent/rm-cookie-consent.php' ) );
tests_add_filter(
	'muplugins_loaded',
	static function () {
		// Run activation once so tables and schedules exist, as on a real install.
		tests_add_filter( 'plugins_loaded', array( '\RM\CookieConsent\Plugin', 'activate' ), 1 );
	}
);
require $tests_dir . '/includes/bootstrap.php';
