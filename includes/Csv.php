<?php
/**
 * CSV encoding.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * RFC 4180 rows, safe for spreadsheets.
 */
final class Csv {

	/**
	 * One CSV line (CRLF). Cells starting with = + - @ are prefixed with a quote.
	 *
	 * @param array $cells Cells.
	 */
	public static function row( array $cells ): string {
		$out = array();
		foreach ( $cells as $cell ) {
			$cell = (string) $cell;
			if ( '' !== $cell && false !== strpos( '=+-@', $cell[0] ) ) {
				$cell = "'" . $cell;
			}
			$out[] = '"' . str_replace( '"', '""', $cell ) . '"';
		}
		return implode( ',', $out ) . "\r\n";
	}
}
