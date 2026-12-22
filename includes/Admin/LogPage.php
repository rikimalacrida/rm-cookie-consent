<?php
/**
 * Consent log admin page, CSV export and snapshot viewer.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\ConsentLog;
use RM\CookieConsent\Csv;
use RM\CookieConsent\Snapshots;

defined( 'ABSPATH' ) || exit;

/**
 * Log page controller.
 */
final class LogPage {

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'rm_cc_admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_rm_cc_export_log', array( self::class, 'handle_export' ) );
		add_action( 'admin_post_rm_cc_view_snapshot', array( self::class, 'handle_snapshot' ) );
	}

	/**
	 * Submenu.
	 */
	public static function menu(): void {
		add_submenu_page( 'rm-cc', __( 'Consent log', 'rm-cookie-consent' ), __( 'Consent log', 'rm-cookie-consent' ), Admin::CAP, 'rm-cc-log', array( self::class, 'render' ) );
	}

	/**
	 * Capability + nonce gate.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rm-cookie-consent' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Page output.
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$filters = LogTable::filters();
		$table   = new LogTable();
		$table->prepare_items();
		$sum = ConsentLog::summary( $filters );
		$pct = static function ( int $n ) use ( $sum ): string {
			$base = $sum['total'] - $sum['info'];
			return $base > 0 ? number_format_i18n( 100 * $n / $base, 0 ) . '%' : '—';
		};
		echo '<div class="wrap rm-cc-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Consent log', 'rm-cookie-consent' ) . '</h1>';
		$export = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'rm_cc_export_log' ), array_intersect_key( $filters, array_flip( array( 'from', 'to' ) ) ) ), admin_url( 'admin-post.php' ) ), 'rm_cc_export_log' );
		echo ' <a href="' . esc_url( $export ) . '" class="page-title-action">' . esc_html__( 'Download CSV', 'rm-cookie-consent' ) . '</a><hr class="wp-header-end">';
		echo '<p class="rm-cc-summary">';
		printf(
			/* translators: 1: number of records, 2: percentage, 3: percentage, 4: percentage. */
			esc_html__( '%1$s choices in the period · accepted all: %2$s · rejected all: %3$s · custom choice: %4$s', 'rm-cookie-consent' ),
			'<strong>' . esc_html( number_format_i18n( $sum['total'] ) ) . '</strong>',
			esc_html( $pct( $sum['accept_all'] ) ),
			esc_html( $pct( $sum['reject_all'] ) ),
			esc_html( $pct( $sum['custom'] ) )
		);
		echo '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="rm-cc-log">';
		echo '<p class="search-box rm-cc-filters">';
		printf( '<label for="rm-cc-from">%s</label> <input type="date" id="rm-cc-from" name="from" value="%s"> ', esc_html__( 'From', 'rm-cookie-consent' ), esc_attr( $filters['from'] ?? '' ) );
		printf( '<label for="rm-cc-to">%s</label> <input type="date" id="rm-cc-to" name="to" value="%s"> ', esc_html__( 'To', 'rm-cookie-consent' ), esc_attr( $filters['to'] ?? '' ) );
		printf( '<label for="rm-cc-s">%s</label> <input type="search" id="rm-cc-s" name="s" value="%s" placeholder="%s"> ', esc_html__( 'Consent ID', 'rm-cookie-consent' ), esc_attr( $filters['consent_id'] ?? '' ), esc_attr__( 'Search by ID', 'rm-cookie-consent' ) );
		submit_button( __( 'Filter', 'rm-cookie-consent' ), 'secondary', '', false );
		echo '</p>';
		$table->display();
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'IP addresses are stored anonymized. Records older than the retention period set in the Advanced tab are deleted automatically.', 'rm-cookie-consent' ) . '</p></div>';
	}

	/**
	 * Export file name.
	 *
	 * @param array $filters Filters.
	 */
	public static function export_filename( array $filters ): string {
		$from = $filters['from'] ?? 'inizio';
		$to   = $filters['to'] ?? gmdate( 'Y-m-d' );
		return sanitize_file_name( 'registro-consensi-' . $from . '-' . $to . '.csv' );
	}

	/**
	 * CSV lines: UTF-8 BOM, header, one line per record.
	 *
	 * @param array $filters Filters.
	 * @return \Generator<string>
	 */
	public static function csv_lines( array $filters ): \Generator {
		yield "\xEF\xBB\xBF";
		yield Csv::row(
			array(
				__( 'Date', 'rm-cookie-consent' ),
				__( 'Consent ID', 'rm-cookie-consent' ),
				__( 'Method', 'rm-cookie-consent' ),
				__( 'Accepted', 'rm-cookie-consent' ),
				__( 'Rejected', 'rm-cookie-consent' ),
				__( 'Revision', 'rm-cookie-consent' ),
				__( 'Snapshot', 'rm-cookie-consent' ),
				__( 'Page', 'rm-cookie-consent' ),
				__( 'IP', 'rm-cookie-consent' ),
				__( 'Browser', 'rm-cookie-consent' ),
			)
		);
		$methods = LogTable::methods();
		foreach ( ConsentLog::export_rows( $filters ) as $row ) {
			yield Csv::row(
				array(
					LogTable::local_time( $row['created_at'] ),
					$row['consent_id'],
					$methods[ $row['method'] ] ?? $row['method'],
					LogTable::labels( explode( ',', $row['accepted'] ) ),
					LogTable::labels( LogTable::rejected( $row['accepted'] ) ),
					$row['revision'],
					$row['snapshot_id'],
					$row['url'],
					$row['ip'],
					$row['browser'],
				)
			);
		}
	}

	/**
	 * Stream the CSV.
	 */
	public static function handle_export(): void {
		self::guard( 'rm_cc_export_log' );
		$filters = LogTable::filters();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::export_filename( $filters ) . '"' );
		foreach ( self::csv_lines( $filters ) as $line ) {
			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file body, cells quoted by Csv::row.
		}
		exit;
	}

	/**
	 * Snapshot as pretty JSON, or null.
	 *
	 * @param int $id Snapshot id.
	 */
	public static function snapshot_json( int $id ): ?string {
		$snap = Snapshots::get( $id );
		if ( ! $snap ) {
			return null;
		}
		return (string) wp_json_encode( $snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Show or download a snapshot.
	 */
	public static function handle_snapshot(): void {
		self::guard( 'rm_cc_view_snapshot' );
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
		$json = self::snapshot_json( $id );
		if ( null === $json ) {
			wp_die( esc_html__( 'Snapshot not found.', 'rm-cookie-consent' ), 404 );
		}
		nocache_headers();
		if ( ! empty( $_GET['download'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="istantanea-' . $id . '.json"' );
			echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file body.
			exit;
		}
		$download = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_view_snapshot&download=1&id=' . $id ), 'rm_cc_view_snapshot' );
		header( 'Content-Type: text/html; charset=utf-8' );
		/* translators: %d: snapshot number. */
		$title = sprintf( __( 'Snapshot #%d', 'rm-cookie-consent' ), $id );
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html( $title ) . '</title></head><body style="font:14px/1.5 system-ui,sans-serif;margin:24px">';
		echo '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'What the visitor was shown when they made their choice.', 'rm-cookie-consent' ) . ' <a href="' . esc_url( $download ) . '">' . esc_html__( 'Download JSON', 'rm-cookie-consent' ) . '</a></p>';
		echo '<pre style="white-space:pre-wrap;background:#f6f7f7;padding:16px;border:1px solid #dcdcde">' . esc_html( $json ) . '</pre></body></html>';
		exit;
	}
}
