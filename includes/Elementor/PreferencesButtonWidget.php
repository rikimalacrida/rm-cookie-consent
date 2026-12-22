<?php
/**
 * Elementor widget: button that reopens the cookie preferences.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use RM\CookieConsent\Shortcodes;

defined( 'ABSPATH' ) || exit;

/**
 * "Cookie preferences button" widget.
 */
class PreferencesButtonWidget extends Widget_Base {

	/**
	 * Name.
	 */
	public function get_name() {
		return 'rm-cookie-preferences-button';
	}

	/**
	 * Title.
	 */
	public function get_title() {
		return __( 'Cookie preferences button', 'rm-cookie-consent' );
	}

	/**
	 * Icon.
	 */
	public function get_icon() {
		return 'eicon-lock-user';
	}

	/**
	 * Categories.
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Keywords.
	 */
	public function get_keywords() {
		return array( 'cookie', 'privacy', 'consent', 'gdpr', 'preferenze' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Button', 'rm-cookie-consent' ) ) );
		$this->add_control(
			'text',
			array(
				'label'   => __( 'Text', 'rm-cookie-consent' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Cookie preferences', 'rm-cookie-consent' ),
			)
		);
		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => __( 'Left', 'rm-cookie-consent' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'rm-cookie-consent' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'rm-cookie-consent' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array( '{{WRAPPER}} .elementor-widget-container, {{WRAPPER}}' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Button', 'rm-cookie-consent' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .rm-open-cookie-preferences',
			)
		);
		$this->start_controls_tabs( 'colors' );
		foreach ( array(
			'normal' => array( __( 'Normal', 'rm-cookie-consent' ), '' ),
			'hover'  => array( __( 'Hover', 'rm-cookie-consent' ), ':hover, {{WRAPPER}} .rm-open-cookie-preferences:focus-visible' ),
		) as $state => $info ) {
			$this->start_controls_tab( 'colors_' . $state, array( 'label' => $info[0] ) );
			$this->add_control(
				'color_' . $state,
				array(
					'label'     => __( 'Text color', 'rm-cookie-consent' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .rm-open-cookie-preferences' . $info[1] => 'color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'background_' . $state,
				array(
					'label'     => __( 'Background', 'rm-cookie-consent' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .rm-open-cookie-preferences' . $info[1] => 'background-color: {{VALUE}};' ),
				)
			);
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->add_responsive_control(
			'padding',
			array(
				'label'      => __( 'Padding', 'rm-cookie-consent' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'separator'  => 'before',
				'selectors'  => array( '{{WRAPPER}} .rm-open-cookie-preferences' => 'display: inline-block; padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'border',
				'selector' => '{{WRAPPER}} .rm-open-cookie-preferences',
			)
		);
		$this->add_control(
			'radius',
			array(
				'label'      => __( 'Border radius', 'rm-cookie-consent' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .rm-open-cookie-preferences' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output (the editor preview prints the same link; it has no action there).
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		echo Shortcodes::link( (string) $settings['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Shortcodes::link().
	}
}
