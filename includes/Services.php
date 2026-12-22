<?php
/**
 * Active services, automatic detection, consent revisions.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Static service registry built from settings + catalog + detection.
 */
final class Services {

	const DETECTED_OPTION    = 'rm_cc_detected';
	const REVISION_OPTION    = 'rm_cc_revision';
	const FINGERPRINT_OPTION = 'rm_cc_fingerprint';
	const TEXT_HASH_OPTION   = 'rm_cc_text_hash';

	/**
	 * Shared catalog with the site's custom rules.
	 *
	 * @var Catalog|null
	 */
	private static $catalog = null;

	/**
	 * Catalog with custom rules applied.
	 */
	public static function catalog(): Catalog {
		if ( null === self::$catalog ) {
			self::$catalog = new Catalog();
		}
		return self::$catalog->with_custom_rules( (array) Settings::get( 'blocking.custom_rules', array() ) );
	}

	/**
	 * Whether Elementor is active on this site.
	 */
	public static function elementor_active(): bool {
		/**
		 * Filters whether Elementor counts as active.
		 *
		 * @param bool $active Default: the Elementor constant is defined.
		 */
		return (bool) apply_filters( 'rm_cc_elementor_active', defined( 'ELEMENTOR_VERSION' ) );
	}

	/**
	 * Effective category of a service key.
	 *
	 * @param string $key Service key.
	 */
	public static function category_for( string $key ): string {
		$settings = Settings::all();
		if ( 'gtm' === $key && $settings['consent']['consent_mode'] && 'consent_mode' === $settings['consent']['gtm_mode'] ) {
			return 'necessary';
		}
		if ( 0 === strpos( $key, 'custom:' ) ) {
			$rule = $settings['blocking']['custom_rules'][ (int) substr( $key, 7 ) ] ?? null;
			return $rule['category'] ?? 'marketing';
		}
		if ( 0 === strpos( $key, 'custom-' ) ) {
			foreach ( $settings['blocking']['custom_services'] as $svc ) {
				if ( 'custom-' . $svc['id'] === $key ) {
					return $svc['category'];
				}
			}
			return 'marketing';
		}
		if ( isset( $settings['blocking']['service_categories'][ $key ] ) ) {
			return $settings['blocking']['service_categories'][ $key ];
		}
		$entry = self::catalog()->find( $key );
		return $entry ? $entry['category'] : 'marketing';
	}

	/**
	 * Services shown to visitors.
	 *
	 * @return array<int, array{key:string,name:string,provider:string,category:string,cookies:array,source:string}>
	 */
	public static function active(): array {
		$settings = Settings::all();
		$catalog  = self::catalog();
		$out      = array();
		$seen     = array();
		$add      = static function ( string $key, string $source ) use ( $catalog, &$out, &$seen ) {
			$entry = $catalog->find( $key );
			if ( ! $entry || isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'key'         => $key,
				'name'        => $entry['name'],
				'provider'    => $entry['provider'],
				'category'    => self::category_for( $key ),
				'cookies'     => $entry['cookies'],
				'privacy_url' => $entry['privacy_url'],
				'source'      => $source,
			);
		};
		foreach ( $settings['blocking']['enabled_services'] as $key ) {
			$add( $key, 'catalog' );
		}
		foreach ( array_keys( self::detected() ) as $key ) {
			$add( (string) $key, 'detected' );
		}
		if ( self::elementor_active() ) {
			$add( 'elementor', 'auto' );
			$last                     = count( $out ) - 1;
			$out[ $last ]['provider'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
				$out[ $last ]['cookies'][] = array(
					'name'     => '*-evergreen_due_date',
					'duration' => __( 'Until deleted (browser storage)', 'rm-cookie-consent' ),
					'purpose'  => __( 'Keeps the end time of evergreen countdown timers (local storage, not a cookie).', 'rm-cookie-consent' ),
				);
			}
		}
		foreach ( $settings['blocking']['custom_rules'] as $index => $rule ) {
			$out[] = array(
				'key'         => 'custom:' . $index,
				'name'        => '' !== $rule['label'] ? $rule['label'] : $rule['pattern'],
				'provider'    => '',
				'category'    => $rule['category'],
				'cookies'     => array(),
				'privacy_url' => '',
				'source'      => 'custom',
			);
		}
		foreach ( $settings['blocking']['custom_services'] as $svc ) {
			$out[] = array(
				'key'         => 'custom-' . $svc['id'],
				'name'        => $svc['name'],
				'provider'    => '',
				'category'    => $svc['category'],
				'cookies'     => $svc['cookies'],
				'privacy_url' => '',
				'source'      => 'custom',
			);
		}
		return $out;
	}

	/**
	 * Whether any active service needs consent.
	 */
	public static function has_optional(): bool {
		foreach ( self::active() as $svc ) {
			if ( 'necessary' !== $svc['category'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Services detected on pages but not yet confirmed by the admin.
	 *
	 * @return array<string, array{first_seen:int, url:string}>
	 */
	public static function detected(): array {
		$value = get_option( self::DETECTED_OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Record services seen on a page. Only catalog keys not already enabled or detected count.
	 *
	 * @param string[] $keys Service keys found.
	 * @param string   $url  Page where they were found.
	 * @return bool Whether anything new was added.
	 */
	public static function record_detected( array $keys, string $url ): bool {
		$enabled  = (array) Settings::get( 'blocking.enabled_services', array() );
		$detected = self::detected();
		$catalog  = self::catalog();
		$added    = false;
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( isset( $detected[ $key ] ) || in_array( $key, $enabled, true ) || null === $catalog->find( $key ) ) {
				continue;
			}
			$detected[ $key ] = array(
				'first_seen' => time(),
				'url'        => esc_url_raw( $url ),
			);
			$added            = true;
		}
		if ( $added ) {
			update_option( self::DETECTED_OPTION, $detected, false );
			self::sync();
		}
		return $added;
	}

	/**
	 * Confirm a detected service: it becomes an enabled catalog service.
	 *
	 * @param string $key Service key.
	 */
	public static function confirm_detected( string $key ): void {
		$detected = self::detected();
		unset( $detected[ $key ] );
		update_option( self::DETECTED_OPTION, $detected, false );
		$settings = Settings::all();
		if ( ! in_array( $key, $settings['blocking']['enabled_services'], true ) ) {
			$settings['blocking']['enabled_services'][] = $key;
			update_option( Settings::OPTION, $settings );
		}
	}

	/**
	 * Forget a detected service (e.g. the analysis no longer finds it).
	 *
	 * @param string $key Service key.
	 */
	public static function remove_detected( string $key ): void {
		$detected = self::detected();
		if ( ! isset( $detected[ $key ] ) ) {
			return;
		}
		unset( $detected[ $key ] );
		update_option( self::DETECTED_OPTION, $detected, false );
		self::sync();
	}

	/**
	 * Drop detected entries the admin has since enabled.
	 */
	private static function prune_detected(): void {
		$detected = self::detected();
		$enabled  = (array) Settings::get( 'blocking.enabled_services', array() );
		$kept     = array_diff_key( $detected, array_flip( $enabled ) );
		if ( count( $kept ) !== count( $detected ) ) {
			update_option( self::DETECTED_OPTION, $kept, false );
		}
	}

	/**
	 * Hash of the sorted key→category pairs.
	 */
	public static function fingerprint(): string {
		// Automatic necessary entries (Elementor) never ask visitors again: the snapshot records them.
		$chosen = array_filter(
			self::active(),
			static function ( $svc ) {
				return 'auto' !== $svc['source'];
			}
		);
		$pairs  = array_column( $chosen, 'category', 'key' );
		ksort( $pairs );
		return sha1( (string) wp_json_encode( $pairs ) );
	}

	/**
	 * Hash of everything else the snapshot records (texts, policy link).
	 */
	private static function text_hash(): string {
		return sha1( (string) wp_json_encode( array( Settings::get( 'texts' ), Snapshots::policy_url(), Snapshots::privacy_url(), self::auto_keys() ) ) );
	}

	/**
	 * Keys of the automatic entries in use.
	 */
	private static function auto_keys(): array {
		$keys = array();
		foreach ( self::active() as $svc ) {
			if ( 'auto' === $svc['source'] ) {
				$keys[] = $svc['key'];
			}
		}
		return $keys;
	}

	/**
	 * Current consent revision.
	 */
	public static function revision(): int {
		return max( 1, (int) get_option( self::REVISION_OPTION, 1 ) );
	}

	/**
	 * Compare the current state with the stored one and record a new revision or snapshot.
	 */
	public static function sync(): void {
		self::prune_detected();
		$fingerprint = self::fingerprint();
		$text_hash   = self::text_hash();
		$stored_fp   = get_option( self::FINGERPRINT_OPTION, null );
		$stored_th   = get_option( self::TEXT_HASH_OPTION, null );
		if ( null === $stored_fp ) {
			update_option( self::FINGERPRINT_OPTION, $fingerprint, false );
			update_option( self::TEXT_HASH_OPTION, $text_hash, false );
			return;
		}
		if ( $stored_fp !== $fingerprint ) {
			update_option( self::FINGERPRINT_OPTION, $fingerprint, false );
			update_option( self::TEXT_HASH_OPTION, $text_hash, false );
			self::bump();
			return;
		}
		if ( $stored_th !== $text_hash ) {
			update_option( self::TEXT_HASH_OPTION, $text_hash, false );
			Snapshots::create( self::revision(), false );
		}
	}

	/**
	 * Ask every visitor again.
	 */
	public static function force_reconsent(): void {
		self::bump();
	}

	/**
	 * Increase the revision and snapshot it.
	 */
	private static function bump(): void {
		$revision = self::revision() + 1;
		update_option( self::REVISION_OPTION, $revision, false );
		Snapshots::create( $revision, true );
		do_action( 'rm_cc_revision_changed', $revision );
		self::purge_page_caches();
	}

	/**
	 * Ask the common page caches to drop their copies: cached pages still carry the old
	 * revision and service list.
	 */
	private static function purge_page_caches(): void {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		do_action( 'sg_cachepress_purge_everything' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SiteGround Optimizer's own purge hook.
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache' ) as $fn ) {
			if ( function_exists( $fn ) ) {
				$fn();
			}
		}
	}
}
