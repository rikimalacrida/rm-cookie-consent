<?php
/**
 * Settings page with tabs.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Admin;

use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;
use RM\CookieConsent\Snapshots;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabs of the settings page.
 */
final class SettingsPage {

	/**
	 * Tab slug => label.
	 */
	public static function tabs(): array {
		return array(
			'banner'   => __( 'Banner', 'rm-cookie-consent' ),
			'design'   => __( 'Design', 'rm-cookie-consent' ),
			'services' => __( 'Services', 'rm-cookie-consent' ),
			'scripts'  => __( 'Custom scripts', 'rm-cookie-consent' ),
			'advanced' => __( 'Advanced', 'rm-cookie-consent' ),
			'tools'    => __( 'Tools', 'rm-cookie-consent' ),
		);
	}

	/**
	 * Tabs that the agency lock makes read-only, with their settings group.
	 */
	const LOCKED_TABS = array(
		'services' => 'blocking',
		'scripts'  => 'blocking',
		'advanced' => 'consent',
	);

	/**
	 * Category labels.
	 */
	public static function category_labels(): array {
		return array(
			'necessary'   => __( 'Necessary', 'rm-cookie-consent' ),
			'preferences' => __( 'Preferences', 'rm-cookie-consent' ),
			'statistics'  => __( 'Statistics', 'rm-cookie-consent' ),
			'marketing'   => __( 'Marketing', 'rm-cookie-consent' ),
		);
	}

	/**
	 * Current tab.
	 */
	private static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'banner'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'banner';
	}

	/**
	 * Page output.
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$tab              = self::current_tab();
		$locked           = isset( self::LOCKED_TABS[ $tab ] ) && Settings::is_locked( self::LOCKED_TABS[ $tab ] );
		Fields::$disabled = $locked;
		echo '<div class="wrap rm-cc-admin"><h1>' . esc_html__( 'Cookie Consent', 'rm-cookie-consent' ) . '</h1>';
		settings_errors();
		self::messages();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::tabs() as $slug => $label ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( Admin::url( $slug ) ), $slug === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		if ( $locked ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'These settings are managed by the agency that built the site and cannot be changed here.', 'rm-cookie-consent' ) . '</p></div>';
		}
		if ( 'tools' === $tab ) {
			self::tab_tools();
		} else {
			echo '<form method="post" action="options.php" class="rm-cc-form">';
			settings_fields( 'rm_cc' );
			self::{'tab_' . $tab}();
			if ( ! $locked ) {
				submit_button();
			}
			echo '</form>';
			if ( 'advanced' === $tab ) {
				self::reconsent_form( $locked );
			}
		}
		echo '</div>';
		Fields::$disabled = false;
	}

	/**
	 * Result messages after actions.
	 */
	private static function messages(): void {
		$msg  = isset( $_GET['rm-cc-msg'] ) ? sanitize_key( wp_unslash( $_GET['rm-cc-msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$list = array(
			'confirmed'    => array( 'success', __( 'Service confirmed.', 'rm-cookie-consent' ) ),
			'reconsent'    => array( 'success', __( 'Done: every visitor will be asked for consent again.', 'rm-cookie-consent' ) ),
			'imported'     => array( 'success', __( 'Settings imported.', 'rm-cookie-consent' ) ),
			'import-error' => array( 'error', __( 'Import failed: the file is not a valid Cookie Consent export.', 'rm-cookie-consent' ) ),
		);
		if ( isset( $list[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $list[ $msg ][0] ), esc_html( $list[ $msg ][1] ) );
		}
	}

	/**
	 * Table row helper.
	 *
	 * @param string   $label  Label.
	 * @param callable $render Renderer.
	 * @param string   $label_for Field id for the label.
	 */
	private static function row( string $label, callable $render, string $label_for = '' ): void {
		echo '<tr><th scope="row">';
		if ( '' !== $label_for ) {
			echo '<label for="' . esc_attr( $label_for ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
		$render();
		echo '</td></tr>';
	}

	/**
	 * Banner tab.
	 */
	private static function tab_banner(): void {
		echo '<table class="form-table" role="presentation">';
		self::row(
			__( 'Layout', 'rm-cookie-consent' ),
			static function () {
				Fields::select(
					'layout',
					array(
						'box'   => __( 'Box in the corner', 'rm-cookie-consent' ),
						'bar'   => __( 'Bar at the bottom', 'rm-cookie-consent' ),
						'modal' => __( 'Centered window', 'rm-cookie-consent' ),
					)
				);
			},
			Fields::id( 'layout' )
		);
		self::row(
			__( 'Corner', 'rm-cookie-consent' ),
			static function () {
				Fields::select(
					'position',
					array(
						'bottom-left'  => __( 'Bottom left', 'rm-cookie-consent' ),
						'bottom-right' => __( 'Bottom right', 'rm-cookie-consent' ),
					),
					__( 'For the box and the floating icon.', 'rm-cookie-consent' )
				);
			},
			Fields::id( 'position' )
		);
		self::row(
			__( 'Close button', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'show_close', __( 'Show the X (it counts as rejecting)', 'rm-cookie-consent' ) );
			}
		);
		self::row(
			__( 'Floating icon', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'floating_icon', __( 'Show an icon that reopens the preferences', 'rm-cookie-consent' ), __( 'Any link to #preferenze-cookie or element with the class rm-open-cookie-preferences also reopens them.', 'rm-cookie-consent' ) );
			}
		);
		self::row(
			__( 'Cookie policy page', 'rm-cookie-consent' ),
			static function () {
				Fields::page_select( 'policy_page_id' );
				$privacy = Snapshots::privacy_url();
				echo '<p class="description">';
				if ( '' !== $privacy ) {
					printf(
						/* translators: %s: link to the privacy policy page. */
						esc_html__( 'The banner also links the privacy policy chosen in Settings › Privacy: %s', 'rm-cookie-consent' ),
						'<a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener">' . esc_html( $privacy ) . '</a>'
					);
				} else {
					printf(
						/* translators: %s: "Settings › Privacy" link. */
						esc_html__( 'To link the privacy policy too, publish it and choose it in %s.', 'rm-cookie-consent' ),
						'<a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">' . esc_html__( 'Settings › Privacy', 'rm-cookie-consent' ) . '</a>'
					);
				}
				echo '</p>';
			},
			Fields::id( 'policy_page_id' )
		);
		echo '</table><h2>' . esc_html__( 'Texts', 'rm-cookie-consent' ) . '</h2><table class="form-table" role="presentation">';
		$labels = array(
			'banner_title'          => __( 'Banner title', 'rm-cookie-consent' ),
			'banner_text'           => __( 'Banner text', 'rm-cookie-consent' ),
			'accept'                => __( 'Accept button', 'rm-cookie-consent' ),
			'reject'                => __( 'Reject button', 'rm-cookie-consent' ),
			'customize'             => __( 'Customize link', 'rm-cookie-consent' ),
			'close_label'           => __( 'Close button (screen readers)', 'rm-cookie-consent' ),
			'policy_link'           => __( 'Cookie policy link', 'rm-cookie-consent' ),
			'privacy_link'          => __( 'Privacy policy link', 'rm-cookie-consent' ),
			'info_text'             => __( 'Text when only technical cookies are used', 'rm-cookie-consent' ),
			'info_ok'               => __( '"Got it" button', 'rm-cookie-consent' ),
			'prefs_title'           => __( 'Preferences title', 'rm-cookie-consent' ),
			'prefs_text'            => __( 'Preferences text', 'rm-cookie-consent' ),
			'accept_all'            => __( 'Accept all button', 'rm-cookie-consent' ),
			'reject_all'            => __( 'Reject all button', 'rm-cookie-consent' ),
			'save'                  => __( 'Save button', 'rm-cookie-consent' ),
			'always_on'             => __( '"Always active" label', 'rm-cookie-consent' ),
			'services_label'        => __( '"Services" label', 'rm-cookie-consent' ),
			'consent_id_label'      => __( 'Consent ID label', 'rm-cookie-consent' ),
			/* translators: %s is shown literally: it marks where the service name goes. */
			'placeholder_text'      => __( 'Placeholder text (%s = service)', 'rm-cookie-consent' ),
			'placeholder_button'    => __( 'Placeholder button', 'rm-cookie-consent' ),
			'cat_necessary_title'   => __( 'Necessary: title', 'rm-cookie-consent' ),
			'cat_necessary_desc'    => __( 'Necessary: description', 'rm-cookie-consent' ),
			'cat_preferences_title' => __( 'Preferences: title', 'rm-cookie-consent' ),
			'cat_preferences_desc'  => __( 'Preferences: description', 'rm-cookie-consent' ),
			'cat_statistics_title'  => __( 'Statistics: title', 'rm-cookie-consent' ),
			'cat_statistics_desc'   => __( 'Statistics: description', 'rm-cookie-consent' ),
			'cat_marketing_title'   => __( 'Marketing: title', 'rm-cookie-consent' ),
			'cat_marketing_desc'    => __( 'Marketing: description', 'rm-cookie-consent' ),
		);
		foreach ( $labels as $key => $label ) {
			$path = 'texts.' . $key;
			self::row(
				$label,
				static function () use ( $key, $path ) {
					if ( in_array( $key, Settings::RICH_TEXTS, true ) ) {
						Fields::textarea( $path, __( 'Allowed: links, bold, italics.', 'rm-cookie-consent' ) );
					} else {
						Fields::text( $path );
					}
				},
				Fields::id( $path )
			);
		}
		echo '</table>';
	}

	/**
	 * Design tab.
	 */
	private static function tab_design(): void {
		echo '<table class="form-table" role="presentation">';
		$colors = array(
			'primary'    => __( 'Main color (buttons)', 'rm-cookie-consent' ),
			'on_primary' => __( 'Button text', 'rm-cookie-consent' ),
			'background' => __( 'Background', 'rm-cookie-consent' ),
			'text'       => __( 'Text', 'rm-cookie-consent' ),
			'border'     => __( 'Border', 'rm-cookie-consent' ),
		);
		foreach ( $colors as $key => $label ) {
			self::row(
				$label,
				static function () use ( $key ) {
					Fields::color( 'design.' . $key );
				},
				Fields::id( 'design.' . $key )
			);
		}
		$numbers = array(
			'radius'       => array( __( 'Corner radius (px)', 'rm-cookie-consent' ), 0, 32 ),
			'font_size'    => array( __( 'Text size (px)', 'rm-cookie-consent' ), 12, 20 ),
			'banner_width' => array( __( 'Box width (px)', 'rm-cookie-consent' ), 280, 720 ),
			'z_index'      => array( __( 'Stacking order (z-index)', 'rm-cookie-consent' ), 1, 2147483647 ),
		);
		foreach ( $numbers as $key => $n ) {
			self::row(
				$n[0],
				static function () use ( $key, $n ) {
					Fields::number( 'design.' . $key, $n[1], $n[2] );
				},
				Fields::id( 'design.' . $key )
			);
		}
		self::row(
			__( 'Font', 'rm-cookie-consent' ),
			static function () {
				Fields::text( 'design.font_family', __( '"inherit" uses the site font.', 'rm-cookie-consent' ) );
			},
			Fields::id( 'design.font_family' )
		);
		self::row(
			__( 'Elementor colors', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'design.use_elementor_globals', __( 'Use the Elementor global colors (primary, text) when available', 'rm-cookie-consent' ) );
			}
		);
		echo '</table>';
	}

	/**
	 * Services tab: catalog + custom rules.
	 */
	private static function tab_services(): void {
		$settings = Settings::all();
		$enabled  = $settings['blocking']['enabled_services'];
		$detected = Services::detected();
		$labels   = self::category_labels();
		$dis      = Fields::$disabled ? ' disabled' : '';
		echo '<p>' . esc_html__( 'Every service in this list is blocked until the visitor consents, even if it is not active. Activate the services the site uses so they appear in the preferences and in the cookie table.', 'rm-cookie-consent' ) . '</p>';
		self::fonts_hint( in_array( 'google_fonts', $enabled, true ) || isset( $detected['google_fonts'] ) );
		printf( '<input type="hidden" name="%s" value="">', esc_attr( Fields::name( 'blocking.enabled_services' ) . '[]' ) );
		echo '<table class="widefat striped rm-cc-services"><thead><tr><th scope="col">' . esc_html__( 'Active', 'rm-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Service', 'rm-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Category', 'rm-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Status', 'rm-cookie-consent' ) . '</th></tr></thead><tbody>';
		foreach ( Services::catalog()->all() as $key => $entry ) {
			if ( ! empty( $entry['auto'] ) ) {
				continue;
			}
			$is_detected = isset( $detected[ $key ] );
			$checked     = in_array( $key, $enabled, true ) || $is_detected;
			$cat         = $settings['blocking']['service_categories'][ $key ] ?? $entry['category'];
			$id          = 'rm-cc-svc-' . $key;
			echo '<tr><td>';
			printf( '<input type="checkbox" id="%s" name="%s[]" value="%s"%s%s>', esc_attr( $id ), esc_attr( Fields::name( 'blocking.enabled_services' ) ), esc_attr( $key ), checked( $checked, true, false ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
			echo '</td><td><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $entry['name'] ) . '</strong></label><br><span class="description">' . esc_html( $entry['provider'] ) . '</span>';
			if ( ! empty( $entry['note'] ) ) {
				echo '<br><span class="description">' . esc_html( $entry['note'] ) . '</span>';
			}
			echo '</td><td>';
			/* translators: %s: service name. */
			$aria = sprintf( __( 'Category of %s', 'rm-cookie-consent' ), $entry['name'] );
			printf( '<select name="%s" aria-label="%s"%s>', esc_attr( Fields::name( 'blocking.service_categories.' . $key ) ), esc_attr( $aria ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
			foreach ( $labels as $value => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $cat, $value, false ), esc_html( $label ) );
			}
			echo '</select></td><td>';
			if ( $is_detected ) {
				printf(
					/* translators: 1: date, 2: page URL. */
					esc_html__( 'Detected on %1$s at %2$s', 'rm-cookie-consent' ),
					esc_html( wp_date( get_option( 'date_format' ), (int) $detected[ $key ]['first_seen'] ) ),
					'<a href="' . esc_url( $detected[ $key ]['url'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $detected[ $key ]['url'], PHP_URL_PATH ) ? wp_parse_url( $detected[ $key ]['url'], PHP_URL_PATH ) : '/' ) . '</a>'
				);
				if ( ! Fields::$disabled ) {
					$url = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_confirm_detected&key=' . rawurlencode( $key ) ), 'rm_cc_confirm_detected' );
					echo ' <a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Confirm', 'rm-cookie-consent' ) . '</a>';
				}
			} elseif ( in_array( $key, $enabled, true ) ) {
				esc_html_e( 'Active', 'rm-cookie-consent' );
			} else {
				esc_html_e( 'Blocked if found', 'rm-cookie-consent' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Custom blocking rules', 'rm-cookie-consent' ) . '</h2>';
		echo '<p>' . esc_html__( 'For trackers that are not in the list: a domain or a piece of code (or a regular expression starting with re:). Matching scripts and iframes are blocked like the services above.', 'rm-cookie-consent' ) . '</p>';
		$name = Fields::name( 'blocking.custom_rules' );
		printf( '<input type="hidden" name="%s[_]" value="">', esc_attr( $name ) );
		echo '<table class="widefat rm-cc-repeater" data-rm-repeater="rules"><thead><tr><th scope="col">' . esc_html__( 'Label', 'rm-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Domain or code', 'rm-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Category', 'rm-cookie-consent' ) . '</th><th></th></tr></thead><tbody>';
		$rules = $settings['blocking']['custom_rules'];
		foreach ( $rules as $i => $rule ) {
			self::rule_row( (string) $i, $rule );
		}
		echo '</tbody></table>';
		if ( ! Fields::$disabled ) {
			echo '<template data-rm-template="rules">';
			self::rule_row(
				'__i__',
				array(
					'label'    => '',
					'pattern'  => '',
					'category' => 'statistics',
				)
			);
			echo '</template><p><button type="button" class="button" data-rm-add="rules">' . esc_html__( 'Add rule', 'rm-cookie-consent' ) . '</button></p>';
		}
	}

	/**
	 * Advice while Google Fonts is in use: loading the fonts from the site itself removes the
	 * service (and the wait for consent before the fonts show).
	 *
	 * @param bool $in_use Google Fonts is active or detected.
	 */
	private static function fonts_hint( bool $in_use ): void {
		if ( ! $in_use ) {
			return;
		}
		echo '<div class="notice notice-info inline rm-cc-fonts-hint"><p>';
		if ( Services::elementor_active() && '1' !== (string) get_option( 'elementor_local_google_fonts', '0' ) ) {
			printf(
				/* translators: %s: link to the Elementor performance settings. */
				esc_html__( 'Google Fonts is in use: until visitors accept the Preferences category, the site shows its fallback fonts. Elementor can load the fonts from this site instead, so they always show and Google receives no data: turn on "Load Google Fonts Locally" in %s, then run the site analysis again.', 'rm-cookie-consent' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=elementor-settings#tab-performance' ) ) . '">' . esc_html__( 'Elementor › Settings › Performance', 'rm-cookie-consent' ) . '</a>'
			);
		} else {
			esc_html_e( 'Google Fonts is in use: until visitors accept the Preferences category, the site shows its fallback fonts. Loading the fonts from this site through the theme or Elementor options removes the need for consent; plugins that rewrite the finished page to host the fonts may not see the blocked links, so check the result with the site analysis. If Elementor already loads them locally, the theme or another plugin still uses Google Fonts: run the site analysis to find where.', 'rm-cookie-consent' );
		}
		echo '</p></div>';
	}

	/**
	 * One custom rule row.
	 *
	 * @param string $i    Index.
	 * @param array  $rule Rule.
	 */
	private static function rule_row( string $i, array $rule ): void {
		$base = Fields::name( 'blocking.custom_rules' ) . '[' . $i . ']';
		$dis  = Fields::$disabled ? ' disabled' : '';
		echo '<tr>';
		printf( '<td><input type="text" name="%s[label]" value="%s" aria-label="%s"%s></td>', esc_attr( $base ), esc_attr( $rule['label'] ), esc_attr__( 'Label', 'rm-cookie-consent' ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		printf( '<td><input type="text" class="regular-text code" name="%s[pattern]" value="%s" aria-label="%s"%s></td>', esc_attr( $base ), esc_attr( $rule['pattern'] ), esc_attr__( 'Domain or code', 'rm-cookie-consent' ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		echo '<td>';
		self::category_select( $base . '[category]', $rule['category'] );
		echo '</td><td>';
		if ( ! Fields::$disabled ) {
			echo '<button type="button" class="button-link button-link-delete" data-rm-remove>' . esc_html__( 'Remove', 'rm-cookie-consent' ) . '</button>';
		}
		echo '</td></tr>';
	}

	/**
	 * Category select with a raw name.
	 *
	 * @param string $name    Name attribute.
	 * @param string $current Current value.
	 * @param bool   $all     Include "necessary".
	 */
	private static function category_select( string $name, string $current, bool $all = false ): void {
		printf( '<select name="%s" aria-label="%s"%s>', esc_attr( $name ), esc_attr__( 'Category', 'rm-cookie-consent' ), Fields::$disabled ? ' disabled' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		foreach ( self::category_labels() as $value => $label ) {
			if ( 'necessary' === $value && ! $all ) {
				continue;
			}
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Custom scripts tab.
	 */
	private static function tab_scripts(): void {
		$can_code = current_user_can( 'unfiltered_html' );
		echo '<p>' . esc_html__( 'Paste tracking codes here (Google Analytics, Meta Pixel, Hotjar…). They are printed blocked and run only after the visitor accepts their category. This is the most reliable method.', 'rm-cookie-consent' ) . '</p>';
		if ( ! $can_code ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Your account cannot edit code (unfiltered_html). You can change names and categories only.', 'rm-cookie-consent' ) . '</p></div>';
		}
		printf( '<input type="hidden" name="%s[_]" value="">', esc_attr( Fields::name( 'blocking.custom_services' ) ) );
		echo '<div class="rm-cc-repeater" data-rm-repeater="services">';
		foreach ( Settings::get( 'blocking.custom_services' ) as $i => $svc ) {
			self::service_box( (string) $i, $svc, $can_code );
		}
		echo '</div>';
		if ( ! Fields::$disabled ) {
			echo '<template data-rm-template="services">';
			self::service_box(
				'__i__',
				array(
					'id'       => '',
					'name'     => '',
					'category' => 'statistics',
					'head'     => '',
					'body'     => '',
					'cookies'  => array(),
				),
				$can_code
			);
			echo '</template><p><button type="button" class="button" data-rm-add="services">' . esc_html__( 'Add service', 'rm-cookie-consent' ) . '</button></p>';
		}
	}

	/**
	 * One custom service box.
	 *
	 * @param string $i        Index.
	 * @param array  $svc      Service.
	 * @param bool   $can_code Whether code fields are editable.
	 */
	private static function service_box( string $i, array $svc, bool $can_code ): void {
		$base    = Fields::name( 'blocking.custom_services' ) . '[' . $i . ']';
		$dis     = Fields::$disabled ? ' disabled' : '';
		$ro      = ( Fields::$disabled || ! $can_code ) ? ' readonly' : '';
		$cookies = '';
		foreach ( $svc['cookies'] as $c ) {
			$cookies .= $c['name'] . ' | ' . $c['duration'] . ' | ' . $c['purpose'] . "\n";
		}
		echo '<fieldset class="rm-cc-service-box">';
		printf( '<input type="hidden" name="%s[id]" value="%s">', esc_attr( $base ), esc_attr( $svc['id'] ) );
		printf( '<p><label>%s<br><input type="text" class="regular-text" name="%s[name]" value="%s"%s></label></p>', esc_html__( 'Name', 'rm-cookie-consent' ), esc_attr( $base ), esc_attr( $svc['name'] ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		echo '<p><label>' . esc_html__( 'Category', 'rm-cookie-consent' ) . '<br>';
		self::category_select( $base . '[category]', $svc['category'] );
		echo '</label></p>';
		printf( '<p><label>%s<br><textarea class="large-text code" rows="4" name="%s[head]"%s%s>%s</textarea></label></p>', esc_html__( 'Code for <head>', 'rm-cookie-consent' ), esc_attr( $base ), $dis, $ro, esc_textarea( $svc['head'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attributes.
		printf( '<p><label>%s<br><textarea class="large-text code" rows="3" name="%s[body]"%s%s>%s</textarea></label></p>', esc_html__( 'Code for the end of <body>', 'rm-cookie-consent' ), esc_attr( $base ), $dis, $ro, esc_textarea( $svc['body'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attributes.
		printf( '<p><label>%s<br><textarea class="large-text" rows="2" name="%s[cookies_text]"%s>%s</textarea></label><span class="description">%s</span></p>', esc_html__( 'Cookies it sets', 'rm-cookie-consent' ), esc_attr( $base ), $dis, esc_textarea( $cookies ), esc_html__( 'One per line: name | duration | purpose', 'rm-cookie-consent' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		if ( ! Fields::$disabled ) {
			echo '<p><button type="button" class="button-link button-link-delete" data-rm-remove>' . esc_html__( 'Remove service', 'rm-cookie-consent' ) . '</button></p>';
		}
		echo '</fieldset>';
	}

	/**
	 * Advanced tab.
	 */
	private static function tab_advanced(): void {
		echo '<table class="form-table" role="presentation">';
		self::row(
			__( 'Consent duration (days)', 'rm-cookie-consent' ),
			static function () {
				Fields::number( 'consent.days', 1, 365, __( 'Default 180 (6 months). Maximum 365.', 'rm-cookie-consent' ) );
			},
			Fields::id( 'consent.days' )
		);
		self::row(
			__( 'Google Consent Mode v2', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'consent.consent_mode', __( 'Send the consent state to Google tags', 'rm-cookie-consent' ) );
				echo '<br>';
				Fields::checkbox( 'consent.ads_data_redaction', __( 'ads_data_redaction', 'rm-cookie-consent' ) );
				echo '<br>';
				Fields::checkbox( 'consent.url_passthrough', __( 'url_passthrough', 'rm-cookie-consent' ) );
			}
		);
		self::row(
			__( 'Google Tag Manager', 'rm-cookie-consent' ),
			static function () {
				Fields::select(
					'consent.gtm_mode',
					array(
						'after_consent' => __( 'Load GTM only after consent to statistics', 'rm-cookie-consent' ),
						'consent_mode'  => __( 'Load GTM always: tags follow Consent Mode', 'rm-cookie-consent' ),
					),
					__( 'The second option needs Consent Mode and tags configured for it in GTM.', 'rm-cookie-consent' )
				);
			},
			Fields::id( 'consent.gtm_mode' )
		);
		self::row(
			__( 'Global Privacy Control', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'consent.gpc', __( 'Respect the GPC browser signal (marketing starts rejected)', 'rm-cookie-consent' ) );
			}
		);
		self::row(
			__( 'Automatic blocking', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'blocking.auto_block', __( 'Block known services wherever they were added (Elementor, widgets, other plugins, theme)', 'rm-cookie-consent' ), __( 'Add data-rm-ignore to a script to exclude it.', 'rm-cookie-consent' ) );
			}
		);
		echo '</table>';
		$was              = Fields::$disabled;
		Fields::$disabled = false;
		echo '<h2>' . esc_html__( 'Consent log and data', 'rm-cookie-consent' ) . '</h2><table class="form-table" role="presentation">';
		self::row(
			__( 'Keep consent records for (months)', 'rm-cookie-consent' ),
			static function () {
				Fields::number( 'log.retention_months', 1, 60 );
			},
			Fields::id( 'log.retention_months' )
		);
		self::row(
			__( 'Uninstall', 'rm-cookie-consent' ),
			static function () {
				Fields::checkbox( 'delete_data_on_uninstall', __( 'Delete settings, consent log and snapshots when the plugin is deleted', 'rm-cookie-consent' ) );
			}
		);
		echo '</table>';
		if ( $was ) {
			submit_button();
		}
		Fields::$disabled = $was;
	}

	/**
	 * Separate form for "ask everyone again".
	 *
	 * @param bool $locked Agency lock.
	 */
	private static function reconsent_form( bool $locked ): void {
		echo '<hr><h2>' . esc_html__( 'Ask again', 'rm-cookie-consent' ) . '</h2>';
		echo '<p>' . esc_html__( 'Shows the banner again to every visitor, for example after changing the cookie policy.', 'rm-cookie-consent' ) . '</p>';
		if ( $locked ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rm_cc_force_reconsent' );
		echo '<input type="hidden" name="action" value="rm_cc_force_reconsent">';
		submit_button( __( 'Request consent again from everyone', 'rm-cookie-consent' ), 'secondary', 'rm-cc-reconsent', false );
		echo '</form>';
	}

	/**
	 * Tools tab: export / import.
	 */
	private static function tab_tools(): void {
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=rm_cc_export_settings' ), 'rm_cc_export_settings' );
		echo '<h2>' . esc_html__( 'Export settings', 'rm-cookie-consent' ) . '</h2>';
		echo '<p>' . esc_html__( 'Download a JSON file with every setting, to reuse it on another site. The consent log is not included.', 'rm-cookie-consent' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Download settings', 'rm-cookie-consent' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'Import settings', 'rm-cookie-consent' ) . '</h2>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rm_cc_import_settings' );
		echo '<input type="hidden" name="action" value="rm_cc_import_settings">';
		echo '<p><label for="rm-cc-import">' . esc_html__( 'Settings file (.json)', 'rm-cookie-consent' ) . '</label><br><input type="file" id="rm-cc-import" name="rm_cc_import" accept="application/json,.json" required></p>';
		if ( Settings::is_locked( 'blocking' ) ) {
			echo '<p class="description">' . esc_html__( 'Settings managed by the agency are not imported.', 'rm-cookie-consent' ) . '</p>';
		}
		submit_button( __( 'Import', 'rm-cookie-consent' ), 'secondary' );
		echo '</form>';
	}
}
