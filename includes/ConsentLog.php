<?php
/**
 * Consent log table.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Storage, queries, purge and export of consent records.
 */
final class ConsentLog {

	const PURGE_HOOK = 'rm_cc_purge_log';
	const COLUMNS    = array( 'consent_id', 'created_at', 'revision', 'snapshot_id', 'method', 'accepted', 'url', 'ip', 'browser' );

	/**
	 * Table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rm_cc_log';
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
				consent_id char(36) NOT NULL,
				created_at datetime NOT NULL,
				revision int(10) unsigned NOT NULL DEFAULT 1,
				snapshot_id bigint(20) unsigned NOT NULL DEFAULT 0,
				method varchar(12) NOT NULL DEFAULT '',
				accepted varchar(64) NOT NULL DEFAULT '',
				url varchar(2048) NOT NULL DEFAULT '',
				ip varchar(45) NOT NULL DEFAULT '',
				browser varchar(40) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY consent_id (consent_id)
			) {$charset};"
		);
	}

	/**
	 * Schedule the daily purge if missing.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE_HOOK );
		}
	}

	/**
	 * Remove the purge schedule.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::PURGE_HOOK );
	}

	/**
	 * Cron callback.
	 */
	public static function run_purge(): void {
		self::purge( (int) Settings::get( 'log.retention_months', 12 ) );
	}

	/**
	 * Insert one record.
	 *
	 * @param array $row Column values.
	 * @return int New id.
	 */
	public static function insert( array $row ): int {
		global $wpdb;
		$data = array();
		foreach ( self::COLUMNS as $col ) {
			$data[ $col ] = $row[ $col ] ?? '';
		}
		$data['created_at']  = $data['created_at'] ? $data['created_at'] : gmdate( 'Y-m-d H:i:s' );
		$data['revision']    = (int) $data['revision'];
		$data['snapshot_id'] = (int) $data['snapshot_id'];
		$wpdb->insert( self::table(), $data, array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		return (int) $wpdb->insert_id;
	}

	/**
	 * WHERE clause for filters.
	 *
	 * @param array $filters from, to (Y-m-d, inclusive), consent_id.
	 */
	private static function where( array $filters ): string {
		global $wpdb;
		$parts = array( '1=1' );
		if ( ! empty( $filters['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['from'] ) ) {
			$parts[] = $wpdb->prepare( 'created_at >= %s', $filters['from'] . ' 00:00:00' );
		}
		if ( ! empty( $filters['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['to'] ) ) {
			$parts[] = $wpdb->prepare( 'created_at <= %s', $filters['to'] . ' 23:59:59' );
		}
		if ( ! empty( $filters['consent_id'] ) ) {
			$parts[] = $wpdb->prepare( 'consent_id = %s', (string) $filters['consent_id'] );
		}
		return implode( ' AND ', $parts );
	}

	/**
	 * Paged query, newest first.
	 *
	 * @param array $filters from, to, consent_id, per_page, page.
	 * @return array{items:array, total:int}
	 */
	public static function query( array $filters ): array {
		global $wpdb;
		$table    = self::table();
		$where    = self::where( $filters );
		$per_page = max( 1, min( 500, (int) ( $filters['per_page'] ?? 50 ) ) );
		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $where is built from prepared parts.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Counts for the summary: all accepted, all rejected, custom choice, info-only acknowledgements.
	 *
	 * @param array $filters Filters.
	 * @return array{total:int, accept_all:int, reject_all:int, custom:int, info:int}
	 */
	public static function summary( array $filters ): array {
		global $wpdb;
		$table = self::table();
		$where = self::where( $filters );
		$all   = implode( ',', Settings::CATEGORIES );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $where is built from prepared parts.
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(method = 'info') AS info, SUM(method <> 'info' AND accepted = %s) AS accept_all, SUM(method <> 'info' AND accepted = 'necessary') AS reject_all FROM {$table} WHERE {$where}", $all ), ARRAY_A );
		$total  = (int) ( $row['total'] ?? 0 );
		$info   = (int) ( $row['info'] ?? 0 );
		$accept = (int) ( $row['accept_all'] ?? 0 );
		$reject = (int) ( $row['reject_all'] ?? 0 );
		return array(
			'total'      => $total,
			'accept_all' => $accept,
			'reject_all' => $reject,
			'custom'     => max( 0, $total - $info - $accept - $reject ),
			'info'       => $info,
		);
	}

	/**
	 * Delete records older than N months.
	 *
	 * @param int $months Retention.
	 * @return int Rows deleted.
	 */
	public static function purge( int $months ): int {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-' . max( 1, $months ) . ' months' ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE created_at < %s', $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- custom table.
	}

	/**
	 * Stream every matching row in batches (keyset pagination on id).
	 *
	 * @param array $filters Filters.
	 * @param int   $batch   Batch size.
	 * @return \Generator<array>
	 */
	public static function export_rows( array $filters, int $batch = 1000 ): \Generator {
		global $wpdb;
		$table   = self::table();
		$where   = self::where( $filters );
		$last_id = PHP_INT_MAX;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $where is built from prepared parts.
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT %d", $last_id, $batch ), ARRAY_A );
			$rows    = (array) $rows;
			$fetched = count( $rows );
			foreach ( $rows as $row ) {
				$last_id = (int) $row['id'];
				yield $row;
			}
		} while ( $fetched === $batch );
	}
}
