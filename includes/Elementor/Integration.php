<?php
/**
 * Elementor integration: widgets and blocked YouTube video widgets.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Elementor;

use RM\CookieConsent\Context;
use RM\CookieConsent\Services;
use RM\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into Elementor when it is active (the hooks never fire otherwise).
 */
final class Integration {

	/**
	 * Ids of video widgets rewritten during this request.
	 *
	 * @var array<string, bool>
	 */
	private static $rewritten = array();

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'elementor/widgets/register', array( self::class, 'register_widgets' ) );
		add_filter( 'elementor/widget/render_content', array( self::class, 'video_content' ), 10, 2 );
		add_action( 'elementor/element/after_add_attributes', array( self::class, 'video_settings' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'clear_cache' ) );
	}

	/**
	 * Register our widgets.
	 *
	 * @param object $manager Elementor widgets manager.
	 */
	public static function register_widgets( $manager ): void {
		$manager->register( new PreferencesButtonWidget() );
		$manager->register( new CookieTableWidget() );
	}

	/**
	 * Elementor caches widget and CSS output: clear it when our settings change, so blocking
	 * and design changes reach pages built with Elementor.
	 */
	public static function clear_cache(): void {
		// Never on a visitor's request: the page being sent links CSS files this would delete.
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * The Elementor video widget loads YouTube through the YouTube API script, which the page
	 * blocker cannot see. On public pages it is printed as a plain embed iframe instead, so the
	 * blocker turns it into a placeholder and consent.js loads it after consent.
	 *
	 * @param string $content Widget HTML.
	 * @param object $widget  Widget.
	 */
	public static function video_content( $content, $widget ) {
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) || 'video' !== $widget->get_name() ) {
			return $content;
		}
		if ( ! Context::is_public_page() || ! Settings::get( 'blocking.auto_block', true ) ) {
			return $content;
		}
		$settings = $widget->get_settings_for_display();
		if ( ! empty( $settings['lightbox'] ) ) {
			return self::lightbox_content( (string) $content );
		}
		if ( 'youtube' !== ( $settings['video_type'] ?? '' ) || empty( $settings['youtube_url'] ) || ! class_exists( '\Elementor\Embed' ) ) {
			return $content;
		}
		$params = method_exists( $widget, 'get_embed_params' ) ? (array) $widget->get_embed_params() : array();
		$iframe = \Elementor\Embed::get_embed_html( $settings['youtube_url'], $params, array( 'privacy' => ! empty( $settings['yt_privacy'] ) ) );
		if ( ! $iframe || false === strpos( (string) $content, '<div class="elementor-video"></div>' ) ) {
			return $content;
		}
		self::$rewritten[ $widget->get_id() ] = true;
		return str_replace( '<div class="elementor-video"></div>', $iframe, (string) $content );
	}

	/**
	 * A lightbox video is built by Elementor's JavaScript on click, which the page blocker
	 * cannot see: mark its overlay with the service and category, so consent.js shows a
	 * placeholder in its place until the visitor consents.
	 *
	 * @param string $content Widget HTML.
	 */
	private static function lightbox_content( string $content ): string {
		if ( ! preg_match( '~data-elementor-lightbox="([^"]*)"~', $content, $m ) ) {
			return $content;
		}
		$options = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		$url     = is_array( $options ) && isset( $options['url'] ) ? (string) $options['url'] : '';
		$key     = '' === $url ? null : Services::catalog()->match_iframe( $url );
		if ( null === $key ) {
			return $content;
		}
		$category = Services::category_for( $key );
		if ( 'necessary' === $category ) {
			return $content;
		}
		$marker = 'data-elementor-open-lightbox="yes"';
		$pos    = strpos( $content, $marker );
		if ( false === $pos ) {
			return $content;
		}
		return substr_replace( $content, $marker . ' data-rm-lightbox="' . esc_attr( $category ) . '" data-rm-service="' . esc_attr( $key ) . '"', $pos, strlen( $marker ) );
	}

	/**
	 * Tell the Elementor video handler not to start the YouTube API for rewritten widgets:
	 * runs after Elementor adds data-settings to the wrapper and before it is printed.
	 *
	 * @param object $element Element.
	 */
	public static function video_settings( $element ): void {
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_id' ) || ! isset( self::$rewritten[ $element->get_id() ] ) ) {
			return;
		}
		$settings               = (array) $element->get_frontend_settings();
		$settings['video_type'] = 'rm_embed';
		$element->set_render_attribute( '_wrapper', 'data-settings', wp_json_encode( $settings ) );
	}
}
