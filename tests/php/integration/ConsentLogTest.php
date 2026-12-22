<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\ConsentLog;

class ConsentLogTest extends \WP_UnitTestCase {

	private function row( string $date, string $id = '' ): int {
		return ConsentLog::insert(
			array(
				'consent_id'  => $id ? $id : wp_generate_uuid4(),
				'created_at'  => $date,
				'revision'    => 1,
				'snapshot_id' => 1,
				'method'      => 'banner',
				'accepted'    => 'necessary,statistics',
				'url'         => home_url( '/' ),
				'ip'          => '203.0.113.0',
				'browser'     => 'Chrome 131 / Windows',
			)
		);
	}

	public function test_table_exists(): void {
		global $wpdb;
		$this->assertSame( ConsentLog::table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', ConsentLog::table() ) ) );
	}

	public function test_purge_removes_older_than_retention(): void {
		$this->row( gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ) );
		$this->row( gmdate( 'Y-m-d H:i:s', strtotime( '-11 months' ) ) );
		$this->row( gmdate( 'Y-m-d H:i:s' ) );
		$this->assertSame( 1, ConsentLog::purge( 12 ) );
		$this->assertSame( 2, ConsentLog::query( array() )['total'] );
	}

	public function test_query_filters_by_date_and_consent_id(): void {
		$id = wp_generate_uuid4();
		$this->row( '2026-01-10 10:00:00', $id );
		$this->row( '2026-02-10 10:00:00', $id );
		$this->row( '2026-03-10 10:00:00' );
		$this->assertSame( 2, ConsentLog::query( array( 'from' => '2026-02-01', 'to' => '2026-03-31' ) )['total'] );
		$this->assertSame( 1, ConsentLog::query( array( 'to' => '2026-01-10' ) )['total'], 'to date is inclusive' );
		$by_id = ConsentLog::query( array( 'consent_id' => $id ) );
		$this->assertSame( 2, $by_id['total'] );
		$this->assertSame( '2026-02-10 10:00:00', $by_id['items'][0]['created_at'], 'newest first' );
		$page = ConsentLog::query( array( 'per_page' => 1, 'page' => 2 ) );
		$this->assertCount( 1, $page['items'] );
		$this->assertSame( 3, $page['total'] );
	}

	public function test_export_rows_streams_all(): void {
		for ( $i = 0; $i < 7; $i++ ) {
			$this->row( gmdate( 'Y-m-d H:i:s', time() - $i ) );
		}
		$rows = iterator_to_array( ConsentLog::export_rows( array(), 3 ), false );
		$this->assertCount( 7, $rows );
		$this->assertSame( 7, count( array_unique( array_column( $rows, 'id' ) ) ) );
	}

	public function test_purge_is_scheduled_daily(): void {
		$this->assertNotFalse( wp_next_scheduled( 'rm_cc_purge_log' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'rm_cc_purge_log' ) );
	}
}
