<?php
/**
 * Updates from the plugin's GitHub releases (Plugin Update Checker).
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

defined( 'ABSPATH' ) || exit;

/**
 * Update checker bootstrap.
 */
final class Updater {

	const SLUG = 'rm-cookie-consent';

	/**
	 * Start the update checker. Returns null when the repository is still the placeholder.
	 *
	 * @param string|null $repo Repository URL (defaults to RM_CC_REPO_URL, filterable).
	 * @return object|null The update checker.
	 */
	public static function boot( ?string $repo = null ) {
		static $checker = null;
		$repo           = (string) apply_filters( 'rm_cc_update_repo_url', null === $repo ? RM_CC_REPO_URL : $repo );
		if ( '' === $repo || false !== strpos( $repo, 'GITHUB_OWNER' ) ) {
			return null;
		}
		if ( null !== $checker ) {
			return $checker; // One checker per request: the update library refuses a second one for the same slug.
		}
		if ( ! class_exists( PucFactory::class ) ) {
			$loader = RM_CC_DIR . 'vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';
			if ( ! is_readable( $loader ) ) {
				return null;
			}
			require_once $loader;
		}
		$checker = PucFactory::buildUpdateChecker( $repo, RM_CC_FILE, self::SLUG );
		$checker->getVcsApi()->enableReleaseAssets( '/rm-cookie-consent\.zip$/' );
		return $checker;
	}
}
