<?php
/**
 * Plugin Name:       Cookie Consent
 * Description:       Cookie banner and preferences with real script blocking, Google Consent Mode v2, WP Consent API support and a consent log.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Tested up to:      7.2
 * Author:            RM
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rm-cookie-consent
 * Domain Path:       /languages
 * Update URI:        https://github.com/rikimalacrida/rm-cookie-consent
 *
 * @package RM\CookieConsent
 */

defined( 'ABSPATH' ) || exit;

define( 'RM_CC_VERSION', '0.1.0' );
define( 'RM_CC_FILE', __FILE__ );
define( 'RM_CC_DIR', __DIR__ . '/' );
define( 'RM_CC_URL', function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : '' );
define( 'RM_CC_REPO_URL', 'https://github.com/rikimalacrida/rm-cookie-consent/' );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'RM\\CookieConsent\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = RM_CC_DIR . 'includes/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

if ( function_exists( 'add_action' ) ) {
	register_activation_hook( __FILE__, array( '\RM\CookieConsent\Plugin', 'activate' ) );
	register_deactivation_hook( __FILE__, array( '\RM\CookieConsent\Plugin', 'deactivate' ) );
	add_action( 'plugins_loaded', array( \RM\CookieConsent\Plugin::instance(), 'boot' ) );
}
