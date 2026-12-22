<?php
/**
 * Elementor widget: cookie table.
 *
 * @package RM\CookieConsent
 */

namespace RM\CookieConsent\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use RM\CookieConsent\CookieTable;

defined( 'ABSPATH' ) || exit;

/**
 * "Cookie table" widget.
 */
class CookieTableWidget extends Widget_Base {

	/**
	 * Name.
	 */
	public function get_name() {
		return 'rm-cookie-table';
	}

	/**
	 * Title.
	 */
	public function get_title() {
		return __( 'Cookie table', 'rm-cookie-consent' );
	}

	/**
	 * Icon.
	 */
	public function get_icon() {
		return 'eicon-table';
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
		return array( 'cookie', 'policy', 'privacy', 'table', 'tabella' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'style_headings',
			array(
				'label' => __( 'Category titles', 'rm-cookie-consent' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .rm-cc-cookie-table h3',
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Color', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table h3' => 'color: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style_header',
			array(
				'label' => __( 'Table header', 'rm-cookie-consent' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'header_typography',
				'selector' => '{{WRAPPER}} .rm-cc-cookie-table th',
			)
		);
		$this->add_control(
			'header_color',
			array(
				'label'     => __( 'Text color', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table th' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'header_background',
			array(
				'label'     => __( 'Background', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table th' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style_rows',
			array(
				'label' => __( 'Rows', 'rm-cookie-consent' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'row_typography',
				'selector' => '{{WRAPPER}} .rm-cc-cookie-table td, {{WRAPPER}} .rm-cc-cookie-table p',
			)
		);
		$this->add_control(
			'row_color',
			array(
				'label'     => __( 'Text color', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table td' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'row_background',
			array(
				'label'     => __( 'Background', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table td' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'border_color',
			array(
				'label'     => __( 'Border color', 'rm-cookie-consent' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .rm-cc-cookie-table th, {{WRAPPER}} .rm-cc-cookie-table td' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output: real data, in the editor too.
	 */
	protected function render() {
		echo CookieTable::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in CookieTable::render().
	}
}
