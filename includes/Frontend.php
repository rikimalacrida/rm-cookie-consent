<?php
/**
 * Visitor-facing output: config, head script, tokens, banner markup, custom scripts, assets.
 *
 * No branch here reads the consent cookie: every visitor gets the same HTML, so page caches stay safe.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend renderer.
 */
final class Frontend {

	const HEAD_PRIORITY = -1000;

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'print_head' ), self::HEAD_PRIORITY );
		add_action( 'wp_head', array( self::class, 'print_custom_head' ), 20 );
		add_action( 'wp_footer', array( self::class, 'print_markup' ), 5 );
		add_action( 'wp_footer', array( self::class, 'print_custom_body' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( self::class, 'script_tag' ), 10, 2 );
		add_filter( 'show_admin_bar', array( self::class, 'admin_bar' ), 99 );
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'rocket_exclude_inline_js', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes' ) as $filter ) {
			add_filter( $filter, array( self::class, 'optimizer_exclusions' ) );
		}
	}

	/**
	 * Attributes that tell optimizers (WP Rocket, LiteSpeed, Autoptimize, Cloudflare Rocket
	 * Loader) to leave a script alone: the consent defaults and the banner must run at once.
	 */
	const NO_OPTIMIZE = array(
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-cfasync'     => 'false',
		'nowprocket'       => true,
	);

	/**
	 * No admin bar in scan mode: the analysis must see the page as a visitor does (the bar
	 * loads avatars from Gravatar, for example).
	 *
	 * @param mixed $show Default.
	 */
	public static function admin_bar( $show ): bool {
		return null === Context::scan_mode() ? (bool) $show : false;
	}

	/**
	 * Keep our scripts out of optimizers that delay, defer or combine scripts.
	 *
	 * @param mixed $patterns Patterns.
	 */
	public static function optimizer_exclusions( $patterns ): array {
		return array_merge( is_array( $patterns ) ? $patterns : array(), array( 'rm-cookie-consent', 'rmConsentConfig', 'rm-cc-' ) );
	}

	/**
	 * Mark the consent.js tag for optimizers.
	 *
	 * @param string $tag    Tag.
	 * @param string $handle Handle.
	 */
	public static function script_tag( $tag, $handle ) {
		if ( 'rm-cc-consent' !== $handle || ! is_string( $tag ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket ', $tag );
	}

	/**
	 * Configuration passed to the browser as window.rmConsentConfig.
	 */
	public static function config(): array {
		$s        = Settings::all();
		$texts    = Settings::texts();
		$active   = Services::active();
		$services = array();
		$cookies  = array(
			'preferences' => array(),
			'statistics'  => array(),
			'marketing'   => array(),
		);
		foreach ( $active as $svc ) {
			$services[] = array(
				'key'      => $svc['key'],
				'name'     => $svc['name'],
				'category' => $svc['category'],
			);
			if ( isset( $cookies[ $svc['category'] ] ) ) {
				foreach ( $svc['cookies'] as $cookie ) {
					$cookies[ $svc['category'] ][] = $cookie['name'];
				}
			}
		}
		foreach ( $s['blocking']['extra_cookies'] as $cookie ) {
			if ( isset( $cookies[ $cookie['category'] ] ) ) {
				$cookies[ $cookie['category'] ][] = $cookie['name'];
			}
		}
		foreach ( $cookies as $cat => $names ) {
			$cookies[ $cat ] = array_values( array_unique( $names ) );
		}
		return array(
			'cookie'            => 'rm_consent',
			'days'              => (int) $s['consent']['days'],
			'revision'          => Services::revision(),
			'snapshot'          => Snapshots::current_id(),
			'layout'            => $s['layout'],
			'position'          => $s['position'],
			'showClose'         => (bool) $s['show_close'],
			'categories'        => Settings::CATEGORIES,
			'services'          => $services,
			'infoOnly'          => ! Services::has_optional(),
			'consentMode'       => (bool) $s['consent']['consent_mode'],
			'adsDataRedaction'  => (bool) $s['consent']['ads_data_redaction'],
			'urlPassthrough'    => (bool) $s['consent']['url_passthrough'],
			'gpc'               => (bool) $s['consent']['gpc'],
			'logUrl'            => rest_url( 'rm-cc/v1/consent' ),
			'floatingIcon'      => (bool) $s['floating_icon'],
			'texts'             => array(
				'placeholder'       => $texts['placeholder_text'],
				'placeholderButton' => $texts['placeholder_button'],
			),
			'cookiesByCategory' => $cookies,
			'scan'              => Context::scan_mode() ?? false,
		);
	}

	/**
	 * Config, head script and design tokens (very early in wp_head).
	 */
	public static function print_head(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$json = wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		wp_print_inline_script_tag( 'window.rmConsentConfig=' . $json . ';', array( 'id' => 'rm-cc-config' ) + self::NO_OPTIMIZE );
		$head = file_get_contents( RM_CC_DIR . 'assets/js/head.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		wp_print_inline_script_tag( (string) $head, array( 'id' => 'rm-cc-head' ) + self::NO_OPTIMIZE );
		echo '<style id="rm-cc-tokens">' . self::tokens_css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values sanitized on save (hex colors, ints, filtered font list).
	}

	/**
	 * CSS custom properties from the design settings.
	 */
	public static function tokens_css(): string {
		$d    = Settings::get( 'design' );
		$glob = ! empty( $d['use_elementor_globals'] );
		$wrap = static function ( string $token, string $value ) use ( $glob ): string {
			return $glob ? 'var(--e-global-color-' . $token . ', ' . $value . ')' : $value;
		};
		$vars = array(
			'--rm-cc-primary'    => $wrap( 'primary', $d['primary'] ),
			'--rm-cc-on-primary' => $d['on_primary'],
			'--rm-cc-bg'         => $d['background'],
			'--rm-cc-text'       => $wrap( 'text', $d['text'] ),
			'--rm-cc-border'     => $d['border'],
			'--rm-cc-radius'     => (int) $d['radius'] . 'px',
			'--rm-cc-font'       => str_replace( array( '<', '>', '{', '}', ';' ), '', $d['font_family'] ),
			'--rm-cc-font-size'  => (int) $d['font_size'] . 'px',
			'--rm-cc-width'      => (int) $d['banner_width'] . 'px',
			'--rm-cc-z'          => (string) (int) $d['z_index'],
		);
		$css  = '';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		return '#rm-cc,.rm-cc-placeholder{' . $css . '}';
	}

	/**
	 * Head code of custom services, inert until consent.
	 */
	public static function print_custom_head(): void {
		self::print_custom( 'head' );
	}

	/**
	 * Body code of custom services, inert until consent.
	 */
	public static function print_custom_body(): void {
		self::print_custom( 'body' );
	}

	/**
	 * Print one field of every custom service through the blocker.
	 *
	 * @param string $field head|body.
	 */
	private static function print_custom( string $field ): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$blocker = new HtmlBlocker( Services::catalog(), array( Services::class, 'category_for' ) );
		foreach ( (array) Settings::get( 'blocking.custom_services', array() ) as $svc ) {
			if ( empty( $svc[ $field ] ) ) {
				continue;
			}
			echo $blocker->block_all( $svc[ $field ], $svc['category'], 'custom-' . $svc['id'] ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin code saved with unfiltered_html, made inert by the blocker.
		}
	}

	/**
	 * Enqueue the runtime (minified build when present).
	 */
	public static function enqueue(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$dist = file_exists( RM_CC_DIR . 'assets/dist/consent.js' ) && ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
		$js   = $dist ? 'assets/dist/consent.js' : 'assets/js/consent.js';
		$css  = $dist ? 'assets/dist/consent.css' : 'assets/css/consent.css';
		wp_enqueue_style( 'rm-cc-consent', RM_CC_URL . $css, array(), RM_CC_VERSION );
		wp_enqueue_script(
			'rm-cc-consent',
			RM_CC_URL . $js,
			array(),
			RM_CC_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => false,
			)
		);
	}

	/**
	 * Paragraph with the cookie policy and privacy policy links ('' when neither page is published).
	 *
	 * @param array $t Texts.
	 */
	public static function policy_links( array $t ): string {
		$links  = array();
		$cookie = Snapshots::policy_url();
		$priv   = Snapshots::privacy_url();
		if ( '' !== $cookie ) {
			$links[] = '<a href="' . esc_url( $cookie ) . '">' . esc_html( $t['policy_link'] ) . '</a>';
		}
		if ( '' !== $priv && untrailingslashit( $priv ) !== untrailingslashit( $cookie ) ) {
			$links[] = '<a href="' . esc_url( $priv ) . '">' . esc_html( $t['privacy_link'] ?? __( 'Privacy policy', 'rm-cookie-consent' ) ) . '</a>';
		}
		return $links ? '<p class="rm-cc-policy">' . implode( ' <span aria-hidden="true">·</span> ', $links ) . "</p>\n" : '';
	}

	/**
	 * Banner, info banner, preferences dialog and optional launcher.
	 */
	public static function print_markup(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$s      = Settings::all();
		$t      = Settings::texts();
		$policy = self::policy_links( $t );
		$by_cat = array();
		foreach ( Services::active() as $svc ) {
			$by_cat[ $svc['category'] ][] = $svc['name'];
		}
		$rich  = array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);
		$close = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 16 16"><path d="M3 3l10 10M13 3L3 13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		$btn   = 'rm-cc-btn rm-cc-btn--primary';
		ob_start();
		?>
<div id="rm-cc" class="rm-cc rm-cc--<?php echo esc_attr( $s['layout'] ); ?> rm-cc--<?php echo esc_attr( $s['position'] ); ?>" data-rm-ignore hidden>
	<div class="rm-cc-overlay" data-rm-view="overlay" hidden></div>
	<section class="rm-cc-banner" data-rm-view="banner" aria-labelledby="rm-cc-banner-title" hidden>
		<?php if ( $s['show_close'] ) : ?>
		<button type="button" class="rm-cc-close" data-rm-action="close" aria-label="<?php echo esc_attr( $t['close_label'] ); ?>"><?php echo $close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></button>
		<?php endif; ?>
		<h2 id="rm-cc-banner-title" class="rm-cc-title"><?php echo esc_html( $t['banner_title'] ); ?></h2>
		<p class="rm-cc-text"><?php echo wp_kses( $t['banner_text'], $rich ); ?></p>
		<?php echo $policy; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url/esc_html in policy_links(). ?>
		<div class="rm-cc-actions">
			<button type="button" class="<?php echo esc_attr( $btn ); ?>" data-rm-action="reject"><?php echo esc_html( $t['reject'] ); ?></button>
			<button type="button" class="<?php echo esc_attr( $btn ); ?>" data-rm-action="accept"><?php echo esc_html( $t['accept'] ); ?></button>
			<button type="button" class="rm-cc-link" data-rm-action="customize" aria-haspopup="dialog"><?php echo esc_html( $t['customize'] ); ?></button>
		</div>
	</section>
	<section class="rm-cc-banner rm-cc-banner--info" data-rm-view="info" aria-labelledby="rm-cc-info-title" hidden>
		<h2 id="rm-cc-info-title" class="rm-cc-title"><?php echo esc_html( $t['banner_title'] ); ?></h2>
		<p class="rm-cc-text"><?php echo wp_kses( $t['info_text'], $rich ); ?></p>
		<?php echo $policy; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url/esc_html in policy_links(). ?>
		<div class="rm-cc-actions">
			<button type="button" class="<?php echo esc_attr( $btn ); ?>" data-rm-action="ok"><?php echo esc_html( $t['info_ok'] ); ?></button>
		</div>
	</section>
	<div class="rm-cc-prefs" role="dialog" aria-modal="true" aria-labelledby="rm-cc-prefs-title" data-rm-view="prefs" tabindex="-1" hidden>
		<div class="rm-cc-prefs-head">
			<h2 id="rm-cc-prefs-title" class="rm-cc-title"><?php echo esc_html( $t['prefs_title'] ); ?></h2>
			<button type="button" class="rm-cc-close" data-rm-action="prefs-close" aria-label="<?php echo esc_attr__( 'Close', 'rm-cookie-consent' ); ?>"><?php echo $close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></button>
		</div>
		<div class="rm-cc-prefs-body">
			<p class="rm-cc-text"><?php echo wp_kses( $t['prefs_text'], $rich ); ?></p>
			<ul class="rm-cc-cats">
				<?php foreach ( Settings::CATEGORIES as $cat ) : ?>
				<li class="rm-cc-cat" data-rm-cat="<?php echo esc_attr( $cat ); ?>">
					<div class="rm-cc-cat-head">
						<h3 id="rm-cc-cat-<?php echo esc_attr( $cat ); ?>" class="rm-cc-cat-title"><?php echo esc_html( $t[ 'cat_' . $cat . '_title' ] ); ?></h3>
						<?php if ( 'necessary' === $cat ) : ?>
						<span class="rm-cc-always"><?php echo esc_html( $t['always_on'] ); ?></span>
						<?php else : ?>
						<button type="button" class="rm-cc-switch" role="switch" aria-checked="false" aria-labelledby="rm-cc-cat-<?php echo esc_attr( $cat ); ?>" aria-describedby="rm-cc-cat-<?php echo esc_attr( $cat ); ?>-desc" data-rm-switch="<?php echo esc_attr( $cat ); ?>"><span class="rm-cc-switch-knob"></span></button>
						<?php endif; ?>
					</div>
					<p id="rm-cc-cat-<?php echo esc_attr( $cat ); ?>-desc" class="rm-cc-cat-desc"><?php echo wp_kses( $t[ 'cat_' . $cat . '_desc' ], $rich ); ?></p>
					<?php if ( ! empty( $by_cat[ $cat ] ) ) : ?>
					<p class="rm-cc-services"><span><?php echo esc_html( $t['services_label'] ); ?></span> <?php echo esc_html( implode( ', ', $by_cat[ $cat ] ) ); ?></p>
					<?php endif; ?>
				</li>
				<?php endforeach; ?>
			</ul>
			<p class="rm-cc-id" data-rm-label="<?php echo esc_attr( $t['consent_id_label'] ); ?>"></p>
		</div>
		<div class="rm-cc-actions rm-cc-prefs-actions">
			<button type="button" class="<?php echo esc_attr( $btn ); ?>" data-rm-action="reject-all"><?php echo esc_html( $t['reject_all'] ); ?></button>
			<button type="button" class="rm-cc-btn rm-cc-btn--outline" data-rm-action="save"><?php echo esc_html( $t['save'] ); ?></button>
			<button type="button" class="<?php echo esc_attr( $btn ); ?>" data-rm-action="accept-all"><?php echo esc_html( $t['accept_all'] ); ?></button>
		</div>
	</div>
		<?php if ( $s['floating_icon'] ) : ?>
	<button type="button" class="rm-cc-launcher" aria-label="<?php echo esc_attr( $t['prefs_title'] ); ?>" data-rm-action="customize" aria-haspopup="dialog"><svg aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-4-4 4 4 0 0 1-4-4 2 2 0 0 0-2-2zm-4 8a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm4 5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5-1a1 1 0 1 1 0 2 1 1 0 0 1 0-2zM9 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/></svg></button>
		<?php endif; ?>
</div>
		<?php
		echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}
