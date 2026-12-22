<?php
/**
 * WP Consent API registration (the browser side lives in consent.js).
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Integration with the WP Consent API plugin.
 */
final class WpConsentApi {

	/**
	 * Register when the API is present.
	 */
	public static function boot(): void {
		if ( ! function_exists( 'wp_set_consent' ) ) {
			return;
		}
		add_filter( 'wp_consent_api_registered_' . plugin_basename( RM_CC_FILE ), '__return_true' );
		add_filter(
			'wp_get_consent_type',
			static function () {
				return 'optin';
			}
		);
	}
}
