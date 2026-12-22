<?php
/**
 * Cookie table for the cookie policy page, built from the active services.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie table renderer.
 */
final class CookieTable {

	/**
	 * Rows grouped by category, in category order.
	 *
	 * @return array<string, array<int, array{name:string,provider:string,purpose:string,duration:string}>>
	 */
	public static function rows(): array {
		$rows                = array_fill_keys( Settings::CATEGORIES, array() );
		$rows['necessary'][] = array(
			'name'     => 'rm_consent',
			'provider' => wp_parse_url( home_url(), PHP_URL_HOST ),
			'purpose'  => __( 'Stores your cookie choice.', 'rm-cookie-consent' ),
			/* translators: %d: number of days. */
			'duration' => sprintf( _n( '%d day', '%d days', (int) Settings::get( 'consent.days' ), 'rm-cookie-consent' ), (int) Settings::get( 'consent.days' ) ),
		);
		$catalog             = Services::catalog();
		foreach ( Services::active() as $svc ) {
			$entry = $catalog->find( $svc['key'] );
			if ( array() === $svc['cookies'] && ! empty( $entry['table_note'] ) ) {
				// No cookies, but the service still receives data (e.g. Google Fonts and the IP address).
				$rows[ $svc['category'] ][] = array(
					'name'     => $svc['name'],
					'provider' => $svc['provider'],
					'purpose'  => (string) $entry['table_note'],
					'duration' => '—',
				);
			}
			foreach ( $svc['cookies'] as $cookie ) {
				$rows[ $svc['category'] ][] = array(
					'name'     => (string) $cookie['name'],
					'provider' => '' !== (string) ( $cookie['provider'] ?? '' ) ? (string) $cookie['provider'] : ( '' !== $svc['provider'] ? $svc['provider'] : $svc['name'] ),
					'purpose'  => (string) ( $cookie['purpose'] ?? '' ),
					'duration' => (string) ( $cookie['duration'] ?? '' ),
				);
			}
		}
		foreach ( (array) Settings::get( 'blocking.extra_cookies', array() ) as $cookie ) {
			$rows[ $cookie['category'] ][] = array(
				'name'     => $cookie['name'],
				'provider' => $cookie['provider'],
				'purpose'  => $cookie['purpose'],
				'duration' => $cookie['duration'],
			);
		}
		return array_filter( $rows );
	}

	/**
	 * HTML of the table.
	 */
	public static function render(): string {
		$texts = Settings::texts();
		$rows  = self::rows();
		$html  = '<div class="rm-cc-cookie-table">';
		if ( 1 === count( $rows ) && isset( $rows['necessary'] ) ) {
			$html .= '<p class="rm-cc-cookie-table-only">' . esc_html__( 'This site only uses technical cookies.', 'rm-cookie-consent' ) . '</p>';
		}
		foreach ( $rows as $cat => $list ) {
			$html .= '<section class="rm-cc-cookie-table-cat" data-rm-cat="' . esc_attr( $cat ) . '">';
			$html .= '<h3>' . esc_html( $texts[ 'cat_' . $cat . '_title' ] ?? $cat ) . '</h3>';
			$html .= '<p>' . wp_kses_post( $texts[ 'cat_' . $cat . '_desc' ] ?? '' ) . '</p>';
			$html .= '<table><thead><tr>';
			foreach ( array( __( 'Name', 'rm-cookie-consent' ), __( 'Provider', 'rm-cookie-consent' ), __( 'Purpose', 'rm-cookie-consent' ), __( 'Duration', 'rm-cookie-consent' ) ) as $head ) {
				$html .= '<th scope="col">' . esc_html( $head ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';
			foreach ( $list as $row ) {
				$html .= '<tr><td>' . esc_html( $row['name'] ) . '</td><td>' . esc_html( $row['provider'] ) . '</td><td>' . esc_html( $row['purpose'] ) . '</td><td>' . esc_html( $row['duration'] ) . '</td></tr>';
			}
			$html .= '</tbody></table></section>';
		}
		return $html . '</div>';
	}
}
