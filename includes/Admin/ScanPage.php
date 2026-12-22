<?php
/**
 * Site analysis screen.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\Scanner;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Pages to analyse, the start button (assets/admin/scan.js does the work in the
 * administrator's browser) and the last report.
 */
final class ScanPage {

	const SLUG      = 'rm-cc-scan';
	const MAX_PAGES = 20;

	/**
	 * Pages proposed for the analysis: home, policy pages, recent pages and posts.
	 *
	 * @return array<int, array{url:string, label:string, checked:bool}>
	 */
	public static function proposed_pages(): array {
		$list = array(
			home_url( '/' ) => __( 'Home page', 'rm-cookie-consent' ),
		);
		$ids  = array_filter(
			array(
				(int) Settings::get( 'policy_page_id' ),
				(int) get_option( 'wp_page_for_privacy_policy' ),
			)
		);
		$ids  = array_merge(
			$ids,
			get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 12,
					'orderby'        => 'menu_order date',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			),
			get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 2,
					'fields'         => 'ids',
				)
			)
		);
		foreach ( array_unique( $ids ) as $id ) {
			if ( 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$url = (string) get_permalink( $id );
			if ( '' !== $url && ! isset( $list[ $url ] ) ) {
				$list[ $url ] = get_the_title( $id );
			}
		}
		$out = array();
		foreach ( array_slice( $list, 0, self::MAX_PAGES, true ) as $url => $label ) {
			$out[] = array(
				'url'     => $url,
				'label'   => '' !== $label ? $label : $url,
				'checked' => count( $out ) < 10,
			);
		}
		return $out;
	}

	/**
	 * Script settings for assets/admin/scan.js.
	 */
	public static function script_data(): array {
		return array(
			'token' => Scanner::token(),
			'rest'  => rest_url( 'rm-cc/v1/scan' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'home'  => home_url( '/' ),
			'max'   => self::MAX_PAGES,
			'texts' => array(
				/* translators: 1: page number, 2: number of pages, 3: page address. */
				'progress' => __( 'Page %1$d of %2$d: %3$s', 'rm-cookie-consent' ),
				'deny'     => __( 'as a visitor who has not chosen yet', 'rm-cookie-consent' ),
				'accept'   => __( 'as a visitor who accepted everything', 'rm-cookie-consent' ),
				'saving'   => __( 'Saving the report…', 'rm-cookie-consent' ),
				'none'     => __( 'Choose at least one page.', 'rm-cookie-consent' ),
				'failed'   => __( 'The analysis could not be saved. Reload the page and try again.', 'rm-cookie-consent' ),
				'foreign'  => __( 'Only addresses of this site can be analysed.', 'rm-cookie-consent' ),
			),
		);
	}

	/**
	 * Screen output.
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		echo '<div class="wrap rm-cc-admin rm-cc-scan"><h1>' . esc_html__( 'Site analysis', 'rm-cookie-consent' ) . '</h1>';
		echo '<p>' . esc_html__( 'The analysis opens the chosen pages in this browser twice: as a visitor who has not chosen yet, and as one who accepted everything. It lists the services found (they are added to the banner), the external files loaded before consent, and the cookies the pages create.', 'rm-cookie-consent' ) . '</p>';
		self::report();
		echo '<h2>' . esc_html__( 'Pages to analyse', 'rm-cookie-consent' ) . '</h2>';
		echo '<fieldset class="rm-cc-scan-pages"><legend class="screen-reader-text">' . esc_html__( 'Pages to analyse', 'rm-cookie-consent' ) . '</legend>';
		foreach ( self::proposed_pages() as $i => $page ) {
			printf(
				'<label><input type="checkbox" name="rm_cc_scan_page" value="%1$s"%2$s> %3$s <span class="description">%4$s</span></label><br>',
				esc_attr( $page['url'] ),
				checked( $page['checked'], true, false ),
				esc_html( $page['label'] ),
				esc_html( (string) wp_parse_url( $page['url'], PHP_URL_PATH ) )
			);
		}
		echo '</fieldset>';
		echo '<p><label for="rm-cc-scan-extra">' . esc_html__( 'Other addresses of this site (one per line)', 'rm-cookie-consent' ) . '</label><br><textarea id="rm-cc-scan-extra" class="large-text code" rows="3"></textarea></p>';
		echo '<p><button type="button" class="button button-primary" id="rm-cc-scan-start">' . esc_html__( 'Analyse the site', 'rm-cookie-consent' ) . '</button></p>';
		echo '<p id="rm-cc-scan-status" role="status" aria-live="polite"></p>';
		echo '<div id="rm-cc-scan-preview" class="rm-cc-scan-preview" hidden></div>';
		echo '<p class="description">' . esc_html__( 'Limits: only the chosen pages are analysed; cookies of other domains and cookies hidden from scripts (HttpOnly) cannot be read; a service that starts only after a click or a form may not show up.', 'rm-cookie-consent' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Last report.
	 */
	private static function report(): void {
		$report = Scanner::report();
		if ( null === $report ) {
			return;
		}
		$labels   = SettingsPage::category_labels();
		$optional = array_filter(
			$report['services'],
			static function ( $svc ) {
				return 'necessary' !== $svc['category'];
			}
		);
		$problems = array_filter( array_column( $report['before'], 'problem' ) );
		$unknown  = array_filter(
			$report['cookies'],
			static function ( $c ) {
				return 'unknown' === $c['source'];
			}
		);
		$tracking = array_filter(
			$report['cookies'],
			static function ( $c ) {
				return 'catalog' === $c['source'] && 'necessary' !== $c['category'];
			}
		);
		echo '<div class="rm-cc-scan-report">';
		echo '<h2>' . esc_html__( 'Last analysis', 'rm-cookie-consent' ) . '</h2>';
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: number of pages. */
					_n( '%1$s, %2$d page.', '%1$s, %2$d pages.', count( $report['pages'] ), 'rm-cookie-consent' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['time'] ),
					count( $report['pages'] )
				)
			)
		);
		if ( ! empty( $report['skipped'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html(
				sprintf(
					/* translators: %s: list of page paths. */
					__( 'Not analysed, because they cannot be opened inside the analysis (a security setting forbids frames): %s', 'rm-cookie-consent' ),
					self::paths( $report['skipped'] )
				)
			) . '</p></div>';
		}
		if ( ! $report['pages'] ) {
			echo '<div class="notice notice-error inline rm-cc-verdict-none"><p>' . esc_html__( 'No page could be analysed, so there is no result. Choose pages that can be opened, or check the security settings that forbid frames.', 'rm-cookie-consent' ) . '</p></div></div>';
			return;
		}
		$others = (array) ( $report['unknown_hosts'] ?? array() );
		if ( ! $optional && ! $problems && ! $unknown && ! $tracking && ! $others ) {
			echo '<div class="notice notice-success inline rm-cc-verdict-ok"><p>' . esc_html__( 'On the pages analysed the site only uses technical cookies and loads nothing from other sites before consent.', 'rm-cookie-consent' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning inline rm-cc-verdict-warn"><p>';
			$parts = array();
			if ( $optional ) {
				/* translators: %d: number of services. */
				$parts[] = sprintf( _n( '%d service needs consent and is now in the banner.', '%d services need consent and are now in the banner.', count( $optional ), 'rm-cookie-consent' ), count( $optional ) );
			}
			if ( $problems ) {
				/* translators: %d: number of sites. */
				$parts[] = sprintf( _n( '%d external site is contacted before consent.', '%d external sites are contacted before consent.', count( $problems ), 'rm-cookie-consent' ), count( $problems ) );
			}
			if ( $unknown ) {
				/* translators: %d: number of cookies. */
				$parts[] = sprintf( _n( '%d cookie is unknown: check what sets it.', '%d cookies are unknown: check what sets them.', count( $unknown ), 'rm-cookie-consent' ), count( $unknown ) );
			}
			if ( $others ) {
				/* translators: %d: number of sites. */
				$parts[] = sprintf( _n( '%d unknown site is contacted after consent: check it.', '%d unknown sites are contacted after consent: check them.', count( $others ), 'rm-cookie-consent' ), count( $others ) );
			}
			if ( ! $optional && $tracking ) {
				$parts[] = __( 'Cookies of known services were found.', 'rm-cookie-consent' );
			}
			echo esc_html( implode( ' ', $parts ) );
			echo '</p></div>';
		}

		echo '<h3>' . esc_html__( 'Services found', 'rm-cookie-consent' ) . '</h3>';
		if ( $report['services'] ) {
			self::table(
				array( __( 'Service', 'rm-cookie-consent' ), __( 'Category', 'rm-cookie-consent' ), __( 'Pages', 'rm-cookie-consent' ) ),
				array_map(
					static function ( $svc ) use ( $labels ) {
						return array( $svc['name'], $labels[ $svc['category'] ] ?? $svc['category'], self::paths( $svc['pages'] ) );
					},
					$report['services']
				)
			);
		} else {
			echo '<p>' . esc_html__( 'No known service found.', 'rm-cookie-consent' ) . '</p>';
		}

		echo '<h3>' . esc_html__( 'Loaded from other sites before consent', 'rm-cookie-consent' ) . '</h3>';
		if ( $report['before'] ) {
			echo '<p>' . esc_html__( 'Before the visitor chooses, the pages contacted these sites. Necessary services are fine; for the others the visitor\'s IP address reaches the site without consent: remove them, load the files from this site, or add a custom blocking rule.', 'rm-cookie-consent' ) . '</p>';
			self::table(
				array( __( 'Site', 'rm-cookie-consent' ), __( 'Service', 'rm-cookie-consent' ), __( 'Category', 'rm-cookie-consent' ), __( 'Pages', 'rm-cookie-consent' ) ),
				array_map(
					static function ( $row ) use ( $labels ) {
						return array(
							( $row['problem'] ? '⚠ ' : '' ) . $row['host'],
							'' !== $row['name'] ? $row['name'] : __( 'Unknown', 'rm-cookie-consent' ),
							'' !== $row['category'] ? ( $labels[ $row['category'] ] ?? $row['category'] ) : '—',
							self::paths( $row['pages'] ),
						);
					},
					$report['before']
				)
			);
		} else {
			echo '<p>' . esc_html__( 'Nothing: before consent the pages only load files from this site.', 'rm-cookie-consent' ) . '</p>';
		}

		echo '<h3>' . esc_html__( 'Cookies found in the browser', 'rm-cookie-consent' ) . '</h3>';
		if ( $report['cookies'] ) {
			$sources = array(
				'plugin'  => __( 'Cookie Consent (your choice)', 'rm-cookie-consent' ),
				'core'    => __( 'WordPress (technical)', 'rm-cookie-consent' ),
				'unknown' => __( 'Unknown', 'rm-cookie-consent' ),
			);
			self::table(
				array( __( 'Cookie', 'rm-cookie-consent' ), __( 'Set by', 'rm-cookie-consent' ), __( 'Category', 'rm-cookie-consent' ) ),
				array_map(
					static function ( $c ) use ( $labels, $sources ) {
						return array(
							$c['name'],
							'catalog' === $c['source'] ? $c['service_name'] : $sources[ $c['source'] ],
							'' !== $c['category'] ? ( $labels[ $c['category'] ] ?? $c['category'] ) : '—',
						);
					},
					$report['cookies']
				)
			);
			if ( $unknown ) {
				echo '<p class="description">' . esc_html__( 'Unknown cookies: find the plugin or code that sets them. If they track visitors, block that code with a custom rule or move it to the custom scripts; if they are technical, add them to the cookie table under Advanced.', 'rm-cookie-consent' ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'No readable cookie.', 'rm-cookie-consent' ) . '</p>';
		}

		if ( $report['unknown_hosts'] ) {
			echo '<h3>' . esc_html__( 'Other sites contacted after consent', 'rm-cookie-consent' ) . '</h3>';
			echo '<p>' . esc_html__( 'Not recognised as a known service. If one of them tracks visitors, add a custom blocking rule for it.', 'rm-cookie-consent' ) . '</p><ul class="ul-disc">';
			foreach ( $report['unknown_hosts'] as $host ) {
				echo '<li><code>' . esc_html( $host ) . '</code></li>';
			}
			echo '</ul>';
		}

		$stale = array_intersect( $report['stale'], array_keys( Services::detected() ) );
		if ( $stale ) {
			echo '<h3>' . esc_html__( 'Detected earlier, not found now', 'rm-cookie-consent' ) . '</h3>';
			echo '<p>' . esc_html__( 'These services were detected on some page in the past but not on the pages analysed. If the site no longer uses them, remove them from the banner.', 'rm-cookie-consent' ) . '</p><ul>';
			$catalog = Services::catalog();
			foreach ( $stale as $key ) {
				$entry = $catalog->find( $key );
				$url   = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_remove_detected&key=' . rawurlencode( $key ) ), 'rm_cc_remove_detected' );
				printf(
					'<li>%1$s <a class="button button-small" href="%2$s">%3$s</a></li>',
					esc_html( $entry ? $entry['name'] : $key ),
					esc_url( $url ),
					esc_html__( 'Remove', 'rm-cookie-consent' )
				);
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * Paths of page addresses, for compact tables.
	 *
	 * @param string[] $urls Addresses.
	 */
	private static function paths( array $urls ): string {
		return implode(
			', ',
			array_unique(
				array_map(
					static function ( $url ) {
						$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
						$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
						return ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
					},
					$urls
				)
			)
		);
	}

	/**
	 * Simple escaped table.
	 *
	 * @param string[] $head Column titles.
	 * @param array    $rows Rows of cell texts.
	 */
	private static function table( array $head, array $rows ): void {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $head as $cell ) {
			echo '<th scope="col">' . esc_html( $cell ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . esc_html( (string) $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
