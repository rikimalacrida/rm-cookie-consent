<?php
/**
 * Snapshots: what the visitor was shown when consenting (proof of consent).
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Snapshot table access.
 */
final class Snapshots {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'rm_cc_db_version';

	/**
	 * Table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rm_cc_snapshots';
	}

	/**
	 * Create or upgrade the table.
	 */
	public static function install_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				revision int(10) unsigned NOT NULL DEFAULT 1,
				reconsent tinyint(1) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				data longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY revision (revision)
			) {$charset};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Run install_table() when the stored schema version is older (plugins_loaded).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install_table();
		}
	}

	/**
	 * Data shown to visitors right now.
	 */
	public static function current_data(): array {
		$texts      = Settings::get( 'texts' );
		$categories = array();
		foreach ( Settings::CATEGORIES as $cat ) {
			$categories[] = array(
				'key'         => $cat,
				'title'       => $texts[ 'cat_' . $cat . '_title' ] ?? $cat,
				'description' => $texts[ 'cat_' . $cat . '_desc' ] ?? '',
			);
		}
		return array(
			'services'   => array_map(
				static function ( $svc ) {
					return array(
						'key'      => $svc['key'],
						'name'     => $svc['name'],
						'provider' => $svc['provider'],
						'category' => $svc['category'],
					);
				},
				Services::active()
			),
			'categories' => $categories,
			'texts'      => $texts,
			'policy_url' => self::policy_url(),
		);
	}

	/**
	 * Cookie policy URL ('' when not set).
	 */
	public static function policy_url(): string {
		$page = (int) Settings::get( 'policy_page_id' );
		if ( $page <= 0 ) {
			return '';
		}
		$url = get_permalink( $page );
		return $url ? (string) $url : '';
	}

	/**
	 * Store a snapshot of the current data.
	 *
	 * @param int  $revision  Revision.
	 * @param bool $reconsent Whether this snapshot asks visitors again.
	 * @return int New id.
	 */
	public static function create( int $revision, bool $reconsent ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			self::table(),
			array(
				'revision'   => $revision,
				'reconsent'  => $reconsent ? 1 : 0,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'data'       => wp_json_encode( self::current_data() ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
		wp_cache_delete( 'current_id', 'rm_cc' );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Highest snapshot id, creating the first one when the table is empty.
	 */
	public static function current_id(): int {
		$cached = wp_cache_get( 'current_id', 'rm_cc' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- table name only.
		if ( 0 === $id ) {
			$id = self::create( Services::revision(), false );
		}
		wp_cache_set( 'current_id', $id, 'rm_cc' );
		return $id;
	}

	/**
	 * One snapshot with decoded data, or null.
	 *
	 * @param int $id Id.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- table name only.
		if ( ! $row ) {
			return null;
		}
		$row['data'] = json_decode( (string) $row['data'], true );
		return $row;
	}
}
