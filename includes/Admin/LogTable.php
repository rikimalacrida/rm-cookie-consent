<?php
/**
 * Consent log list table.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\ConsentLog;
use RM\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WP_List_Table over ConsentLog::query().
 */
class LogTable extends \WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'rm-cc-record',
				'plural'   => 'rm-cc-records',
				'ajax'     => false,
				'screen'   => 'rm-cc-log',
			)
		);
	}

	/**
	 * Filters from the request.
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$out = array();
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( ! empty( $_GET[ $key ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
					$out[ $key ] = $value;
				}
			}
		}
		if ( ! empty( $_GET['s'] ) ) {
			$out['consent_id'] = strtolower( sanitize_text_field( wp_unslash( $_GET['s'] ) ) );
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Optional categories not in an accepted list.
	 *
	 * @param string $accepted Comma separated categories.
	 */
	public static function rejected( string $accepted ): array {
		$yes = explode( ',', $accepted );
		return array_values( array_diff( array_diff( Settings::CATEGORIES, array( 'necessary' ) ), $yes ) );
	}

	/**
	 * Category labels for a list.
	 *
	 * @param array $cats Categories.
	 */
	public static function labels( array $cats ): string {
		$labels = SettingsPage::category_labels();
		$out    = array();
		foreach ( $cats as $cat ) {
			if ( isset( $labels[ $cat ] ) ) {
				$out[] = $labels[ $cat ];
			}
		}
		return $out ? implode( ', ', $out ) : '—';
	}

	/**
	 * Method labels.
	 */
	public static function methods(): array {
		return array(
			'banner'      => __( 'Banner', 'rm-cookie-consent' ),
			'preferences' => __( 'Preferences', 'rm-cookie-consent' ),
			'placeholder' => __( 'Content placeholder', 'rm-cookie-consent' ),
			'close'       => __( 'Closed (X)', 'rm-cookie-consent' ),
			'info'        => __( 'Notice acknowledged', 'rm-cookie-consent' ),
		);
	}

	/**
	 * Local time for a UTC datetime.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 */
	public static function local_time( string $utc ): string {
		$ts = strtotime( $utc . ' UTC' );
		return $ts ? wp_date( get_option( 'date_format' ) . ' H:i', $ts ) : $utc;
	}

	/**
	 * Columns.
	 */
	public function get_columns() {
		return array(
			'created_at'  => __( 'Date', 'rm-cookie-consent' ),
			'consent_id'  => __( 'Consent ID', 'rm-cookie-consent' ),
			'method'      => __( 'Method', 'rm-cookie-consent' ),
			'accepted'    => __( 'Accepted', 'rm-cookie-consent' ),
			'rejected'    => __( 'Rejected', 'rm-cookie-consent' ),
			'revision'    => __( 'Revision', 'rm-cookie-consent' ),
			'snapshot_id' => __( 'Snapshot', 'rm-cookie-consent' ),
			'url'         => __( 'Page', 'rm-cookie-consent' ),
			'ip'          => __( 'IP', 'rm-cookie-consent' ),
			'browser'     => __( 'Browser', 'rm-cookie-consent' ),
		);
	}

	/**
	 * Load the page of items.
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$filters               = self::filters();
		$filters['per_page']   = self::PER_PAGE;
		$filters['page']       = $this->get_pagenum();
		$result                = ConsentLog::query( $filters );
		$this->items           = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No consent records in this period.', 'rm-cookie-consent' );
	}

	/**
	 * Cell output.
	 *
	 * @param array  $item   Row.
	 * @param string $column Column.
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'created_at':
				return esc_html( self::local_time( $item['created_at'] ) );
			case 'consent_id':
				return '<code>' . esc_html( $item['consent_id'] ) . '</code>';
			case 'method':
				$methods = self::methods();
				return esc_html( $methods[ $item['method'] ] ?? $item['method'] );
			case 'accepted':
				return esc_html( self::labels( explode( ',', $item['accepted'] ) ) );
			case 'rejected':
				return esc_html( self::labels( self::rejected( $item['accepted'] ) ) );
			case 'snapshot_id':
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_view_snapshot&id=' . (int) $item['snapshot_id'] ), 'rm_cc_view_snapshot' );
				return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">#' . (int) $item['snapshot_id'] . '</a>';
			case 'url':
				$path = wp_parse_url( $item['url'], PHP_URL_PATH );
				return '<a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $path ? $path : '/' ) . '</a>';
			default:
				return esc_html( (string) ( $item[ $column ] ?? '' ) );
		}
	}
}
