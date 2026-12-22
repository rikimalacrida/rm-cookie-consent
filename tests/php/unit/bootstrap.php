<?php
/**
 * Unit test bootstrap: no WordPress. Loads the plugin autoloader and constants only.
 */
define( 'RM_CC_UNIT_TESTS', true );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require dirname( __DIR__, 3 ) . '/vendor/autoload.php';
require dirname( __DIR__, 3 ) . '/rm-cookie-consent.php';

// Minimal i18n stubs so pure classes (catalog data) can be loaded without WordPress.
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) { // phpcs:ignore
		return $text;
	}
}
