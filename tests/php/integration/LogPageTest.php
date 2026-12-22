<?php
namespace RM\CookieConsent\Tests\Integration;

use RM\CookieConsent\Admin\LogPage;
use RM\CookieConsent\Admin\LogTable;
use RM\CookieConsent\ConsentLog;
use RM\CookieConsent\Snapshots;

class LogPageTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		unset( $_REQUEST['_wpnonce'], $_GET['from'], $_GET['to'], $_GET['s'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function row( string $date, string $accepted, string $method = 'banner', string $url = '' ): void {
		ConsentLog::insert(
			array(
				'consent_id'  => wp_generate_uuid4(),
				'created_at'  => $date,
				'revision'    => 2,
				'snapshot_id' => 5,
				'method'      => $method,
				'accepted'    => $accepted,
				'url'         => $url ? $url : home_url( '/' ),
				'ip'          => '203.0.113.0',
				'browser'     => 'Firefox 133 / Linux',
			)
		);
	}

	public function test_export_requires_capability_and_nonce(): void {
		try {
			LogPage::handle_export();
			$this->fail( 'expected wp_die without nonce' );
		} catch ( \WPDieException $e ) {
			$this->assertTrue( true );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rm_cc_export_log' );
		try {
			LogPage::handle_export();
			$this->fail( 'expected wp_die for editors' );
		} catch ( \WPDieException $e ) {
			$this->assertTrue( true );
		}
	}

	public function test_export_contains_header_and_filtered_rows(): void {
		$this->row( '2026-03-01 10:00:00', 'necessary,preferences,statistics,marketing' );
		$this->row( '2026-03-15 10:00:00', 'necessary' );
		$this->row( '2026-05-01 10:00:00', 'necessary,statistics' );
		$csv = implode( '', iterator_to_array( LogPage::csv_lines( array( 'from' => '2026-03-01', 'to' => '2026-03-31' ) ), false ) );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$lines = explode( "\r\n", trim( substr( $csv, 3 ) ) );
		$this->assertCount( 3, $lines, 'header + 2 rows in March' );
		$this->assertStringContainsString( '"Consent ID"', $lines[0] );
		$this->assertStringContainsString( '"Rejected"', $lines[0] );
		$this->assertStringContainsString( '"Firefox 133 / Linux"', $lines[1] );
		$this->assertSame( 'registro-consensi-2026-03-01-2026-03-31.csv', LogPage::export_filename( array( 'from' => '2026-03-01', 'to' => '2026-03-31' ) ) );
	}

	public function test_csv_formula_injection_escaped(): void {
		$this->row( '2026-03-01 10:00:00', 'necessary', 'banner', home_url( '/?q==HYPERLINK("x")' ) );
		$csv = implode( '', iterator_to_array( LogPage::csv_lines( array() ), false ) );
		$this->assertStringNotContainsString( ',"=', $csv );
		$this->assertStringContainsString( 'HYPERLINK', $csv );
		ConsentLog::insert( array( 'consent_id' => wp_generate_uuid4(), 'method' => 'banner', 'accepted' => 'necessary', 'browser' => '=cmd|calc', 'url' => home_url( '/' ) ) );
		$csv = implode( '', iterator_to_array( LogPage::csv_lines( array() ), false ) );
		$this->assertStringContainsString( "\"'=cmd|calc\"", $csv );
	}

	public function test_snapshot_view_returns_json(): void {
		$id   = Snapshots::create( 4, true );
		$json = LogPage::snapshot_json( $id );
		$data = json_decode( $json, true );
		$this->assertSame( $id, (int) $data['id'] );
		$this->assertSame( 4, (int) $data['revision'] );
		$this->assertArrayHasKey( 'texts', $data['data'] );
		$this->assertNull( LogPage::snapshot_json( 999999 ) );
	}

	public function test_rejected_column_is_complement_of_accepted(): void {
		$this->assertSame( array( 'preferences', 'marketing' ), LogTable::rejected( 'necessary,statistics' ) );
		$this->assertSame( array(), LogTable::rejected( 'necessary,preferences,statistics,marketing' ) );
		$this->assertSame( array( 'preferences', 'statistics', 'marketing' ), LogTable::rejected( 'necessary' ) );
	}

	public function test_summary_counts(): void {
		$this->row( '2026-03-01 10:00:00', 'necessary,preferences,statistics,marketing' );
		$this->row( '2026-03-02 10:00:00', 'necessary,preferences,statistics,marketing' );
		$this->row( '2026-03-03 10:00:00', 'necessary' );
		$this->row( '2026-03-04 10:00:00', 'necessary,statistics', 'preferences' );
		$this->row( '2026-03-05 10:00:00', 'necessary', 'info' );
		$s = ConsentLog::summary( array( 'from' => '2026-03-01', 'to' => '2026-03-31' ) );
		$this->assertSame( array( 'total' => 5, 'accept_all' => 2, 'reject_all' => 1, 'custom' => 1, 'info' => 1 ), $s );
	}

	public function test_table_renders_rows_with_site_timezone(): void {
		update_option( 'timezone_string', 'Europe/Rome' );
		$this->row( '2026-03-01 10:00:00', 'necessary,statistics' );
		$table = new LogTable();
		$table->prepare_items();
		ob_start();
		$table->display();
		$html = ob_get_clean();
		$this->assertStringContainsString( '11:00', $html, 'UTC 10:00 shown as 11:00 in Rome' );
		$this->assertStringContainsString( 'Firefox 133 / Linux', $html );
		$this->assertStringContainsString( 'rm_cc_view_snapshot', $html );
		update_option( 'timezone_string', '' );
	}
}
