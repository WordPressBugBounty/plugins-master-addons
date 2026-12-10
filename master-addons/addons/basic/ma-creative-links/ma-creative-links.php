<?php

namespace MasterAddons\Addons;

use MasterAddons\Inc\Classes\Base\Master_Widget;
use \Elementor\Controls_Manager as Controls_Manager;
use \Elementor\Group_Control_Border as Group_Control_Border;
use \Elementor\Group_Control_Box_Shadow as Group_Control_Box_Shadow;
use \Elementor\Group_Control_Typography as Group_Control_Typography;
use \Elementor\Core\Kits\Documents\Tabs\Global_Typography;
use MasterAddons\Inc\Classes\Helper;
use MasterAddons\Inc\Admin\Config;

/**
 * Author Name: Liton Arefin
 * Author URL : https: //jeweltheme.com
 * Date       : 6/27/19
 */

if (!defined('ABSPATH')) exit; // If this file is called directly, abort.

class Creative_Links extends Master_Widget
{
	use \MasterAddons\Inc\Traits\Widget_Notice;
	use \MasterAddons\Inc\Traits\Widget_Assets_Trait;

	public function get_name()
	{
		return 'ma-creative-links';
	}

	public function get_title()
	{
		return esc_html__('Creative Links', 'master-addons');
	}

	public function get_icon()
	{
		return 'jltma-icon ' . Config::get_addon_icon($this->get_name());
	}

	protected function register_controls()
	{

		// Style Presets
		$this->start_controls_section(
			'ma_el_creative_link_content_section',
			[
				'label' => esc_html__('Contents', 'master-addons')
			]
		);

		// Define default free options - Pro version overrides via filter
		$link_effect_options = apply_filters('master_addons/addons/creative_links/link_effect', [
			'jltma-cl-effect-1'    => esc_html__('Brackets', 'master-addons'),
			'jltma-cl-effect-3'    => esc_html__('Bottom Line Slide', 'master-addons'),
			'jltma-cl-effect-4'    => esc_html__('Bottom Border Enlarge', 'master-addons'),
			'jltma-cl-effect-7'    => esc_html__('2nd Border Slide Up', 'master-addons'),
			'jltma-cl-effect-11'   => esc_html__('Text Fill', 'master-addons'),
			'jltma-cl-effect-13'   => esc_html__('Three Dots', 'master-addons'),
			'jltma-cl-effect-15'   => esc_html__('Scale Down', 'master-addons'),
			'jltma-cl-effect-17'   => esc_html__('Move Up', 'master-addons'),
			'jltma-cl-effect-21'   => esc_html__('Basic Effect', 'master-addons'),
			'jltma-cl-effect-22'   => esc_html__('Effect 22', 'master-addons'),
			'cl-pro-link-1'        => esc_html__('3D Effect (Pro)', 'master-addons'),
			'cl-pro-link-2'        => esc_html__('Slide In (Pro)', 'master-addons'),
			'cl-pro-link-3'        => esc_html__('Border Slide Down (Pro)', 'master-addons'),
			'cl-pro-link-4'        => esc_html__('Border Translate (Pro)', 'master-addons'),
			'cl-pro-link-5'        => esc_html__('2nd Text and Border (Pro)', 'master-addons'),
			'cl-pro-link-6'        => esc_html__('Reveal Push Out (Pro)', 'master-addons'),
			'cl-pro-link-7'        => esc_html__('Circle (Pro)', 'master-addons'),
			'cl-pro-link'          => esc_html__('Border Switch (Pro)', 'master-addons'),
			'cl-pro-link-8'        => esc_html__('Fall Down (Pro)', 'master-addons'),
			'cl-pro-link-9'        => esc_html__('Cross (Pro)', 'master-addons'),
			'cl-pro-link-10'       => esc_html__('3D Slide (Pro)', 'master-addons'),
			'cl-pro-link-11'       => esc_html__('3D Slide Down (Pro)', 'master-addons'),
		]);

		$this->add_control(
			'creative_link_effect',
			[
				'label'       => esc_html__('Effects', 'master-addons'),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'jltma-cl-effect-1',
				'options'     => $link_effect_options,
				'description' => Helper::upgrade_to_pro('14+ more effects on'),
			]
		);

		// Text Fill: which side the fill starts from.
		$this->add_control(
			'ma_el_creative_link_fill_direction',
			[
				'label'        => esc_html__('Fill Direction', 'master-addons'),
				'type'         => Controls_Manager::CHOOSE,
				'options'      => [
					'ltr' => [
						'title' => esc_html__('Left to Right', 'master-addons'),
						'icon'  => 'eicon-arrow-right',
					],
					'rtl' => [
						'title' => esc_html__('Right to Left', 'master-addons'),
						'icon'  => 'eicon-arrow-left',
					],
				],
				'default'      => 'ltr',
				'toggle'       => false,
				'prefix_class' => 'jltma-cl-fill-',
				'condition'    => [
					'creative_link_effect' => 'jltma-cl-effect-11',
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_item_alignment',
			[
				'label'       => esc_html__('Item Alignment', 'master-addons'),
				'type'        => Controls_Manager::CHOOSE,
				'label_block' => false,
				'options'     => [
					'flex-start' => [
						'title' => esc_html__('Left', 'master-addons'),
						'icon'  => 'eicon-text-align-left',
					],
					'center' => [
						'title' => esc_html__('Center', 'master-addons'),
						'icon'  => 'eicon-text-align-center',
					],
					'flex-end' => [
						'title' => esc_html__('Right', 'master-addons'),
						'icon'  => 'eicon-text-align-right',
					],
				],
				'default'   => 'center',
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link' => 'justify-content: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'creative_link_text',
			[
				'label'       => esc_html__('Link Text', 'master-addons'),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'default'     => 'Click Here',
				'placeholder' => esc_html__('Enter Link text', 'master-addons'),
				'title'       => esc_html__('Enter Link text here', 'master-addons'),
			]
		);

		$this->add_control(
			'ma_el_creative_link_icon',
			[
				'label'            => esc_html__('Icon', 'master-addons'),
				'description'      => esc_html__('Please choose an icon from the list.', 'master-addons'),
				'type'             => Controls_Manager::ICONS,
				'render_type' => 'template',
				'condition' => [
					'creative_link_effect!' => 'jltma-cl-effect-11',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_icon_alignment',
			[
				'label'   => esc_html__('Icon Position', 'master-addons'),
				'type'    => Controls_Manager::CHOOSE,
				'default' => 'right',
				'options' => [
					'left'  => [
						'title' => esc_html__('Left', 'master-addons'),
						'icon'  => 'eicon-h-align-left',
					],
					'right' => [
						'title' => esc_html__('Right', 'master-addons'),
						'icon'  => 'eicon-h-align-right',
					],
				],
				'condition' => [
					'ma_el_creative_link_icon[value]!' => '',
				],
			]
		);

		$this->add_control(
			'creative_alternative_link_text',
			[
				'label'       => esc_html__('Alternative Link Text', 'master-addons'),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'default'     => 'Go!',
				'placeholder' => esc_html__('Enter Alternative Link text', 'master-addons'),
				'title'       => esc_html__('Enter Alternative Link text here', 'master-addons'),
				'condition' => [
					'ma_el_creative_link_icon!' => '',
					// These effects show a copy of the Link Text, not the alternative text.
					'creative_link_effect!' => ['jltma-cl-effect-11', 'jltma-cl-effect-15', 'jltma-cl-effect-16', 'jltma-cl-effect-17'],
				],
			]
		);

		$this->add_control(
			'creative_link_url',
			[
				'label'       => esc_html__('Link URL', 'master-addons'),
				'type'        => Controls_Manager::URL,
				'label_block' => true,
				'default'     => [
					'url'         => '#',
					'is_external' => '',
				],
				'show_external' => true,
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_alignment',
			[
				'label'       => esc_html__('Link Alignment', 'master-addons'),
				'type'        => Controls_Manager::CHOOSE,
				'label_block' => false,
				'options'     => Helper::jltma_content_alignment(),
				'default'   => 'center',
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-1 .jltma-creative-link .jltma-creative-link-item,
						{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-2 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-2 .jltma-creative-link .jltma-creative-link-item span,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-3 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-4 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-5 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-6 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-7 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-8 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-9 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-10 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-11 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-12 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-14 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-17 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-18 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-19 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-20 .jltma-creative-link .jltma-creative-link-item,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-20 .jltma-creative-link span,
                        {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-21 .jltma-creative-link .jltma-creative-link-item' => 'text-align: {{VALUE}};',
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_after_text_alignment',
			[
				'label'       => esc_html__('Back Text Alignment', 'master-addons'),
				'type'        => Controls_Manager::CHOOSE,
				'default'   => 'center',
				'options' => [
					'flex-start' => [
						'title' => __('Left', 'master-addons'),
						'icon' => 'fa fa-align-left',
					],
					'center' => [
						'title' => __('Center', 'master-addons'),
						'icon' => 'fa fa-align-center',
					],
					'flex-end' => [
						'title' => __('Right', 'master-addons'),
						'icon' => 'fa fa-align-right',
					],
				],
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item:before' => 'justify-content: {{VALUE}};',
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item:after' => 'justify-content: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_icon_indent',
			[
				'label' => esc_html__('Icon Spacing', 'master-addons'),
				'type'  => Controls_Manager::SLIDER,
				'range' => [
					'px' => [
						'max' => 60,
					],
				],
				'condition' => [
					'ma_el_creative_link_icon!' => '',
				],
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-link-icon-right' => 'margin-left: {{SIZE}}px;',
					'{{WRAPPER}} .jltma-creative-link-icon-left'  => 'margin-right: {{SIZE}}px;',
					'{{WRAPPER}} .jltma-creative-link i'          => 'left: -{{SIZE}}px;',
				],
			]
		);

		$this->end_controls_section();

		// Help Docs section (links from config.php)
		$this->jltma_help_docs();

		$this->upgrade_to_pro_message();

		/*
			 * Master Addons: Style Controls
			 */
		$this->start_controls_section(
			'ma_el_creative_link_settings',
			[
				'label' => esc_html__('Link Styles', 'master-addons'),
				'tab'   => Controls_Manager::TAB_STYLE
			]
		);

		// Which effects draw what, so each colour/size control shows only where it changes something.
		// Effects with a front face (<span data-hover>): 3D Effect, Slide In, 3D Slide, 3D Slide Down.
		$face_effects = ['jltma-cl-effect-2', 'jltma-cl-effect-5', 'jltma-cl-effect-19', 'jltma-cl-effect-20'];
		// Effects whose link ::before is a shape (line, box, ring) or the hover copy of the text with its own background.
		$before_bg_effects = [
			'jltma-cl-effect-6', 'jltma-cl-effect-7', 'jltma-cl-effect-8', 'jltma-cl-effect-9', 'jltma-cl-effect-10',
			'jltma-cl-effect-12', 'jltma-cl-effect-14', 'jltma-cl-effect-15', 'jltma-cl-effect-16', 'jltma-cl-effect-17',
			'jltma-cl-effect-18', 'jltma-cl-effect-21', 'jltma-cl-effect-22',
		];
		// Effects whose link ::after is a shape (line, box, ring).
		$after_bg_effects = [
			'jltma-cl-effect-3', 'jltma-cl-effect-4', 'jltma-cl-effect-6', 'jltma-cl-effect-7', 'jltma-cl-effect-8',
			'jltma-cl-effect-9', 'jltma-cl-effect-12', 'jltma-cl-effect-14', 'jltma-cl-effect-17', 'jltma-cl-effect-18',
			'jltma-cl-effect-21', 'jltma-cl-effect-22',
		];
		// Effects that render no icon (the text is copied into a pseudo-element).
		$no_icon_effects = ['jltma-cl-effect-10', 'jltma-cl-effect-11', 'jltma-cl-effect-15', 'jltma-cl-effect-16', 'jltma-cl-effect-17'];

		$this->add_responsive_control(
			'ma_el_creative_link_width',
			[
				'label'      => esc_html__('Width', 'master-addons'),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => ['px', '%'],
				'range'      => [
					'px' => [
						'min'  => 0,
						'max'  => 500,
						'step' => 1,
					],
					'%' => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-link' => 'width: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_icon_size',
			[
				'label'   => __('Icon Size (px)', 'master-addons'),
				'type'    => Controls_Manager::SLIDER,
				'default' => [
					'size' => 15,
				],
				'range' => [
					'px' => [
						'min' => 10,
						'max' => 100,
					],
				],
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link i' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link a svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				],
				'condition' => [
					'creative_link_effect!' => $no_icon_effects,
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'ma_el_creative_link_typography',
				'global'   => [
					'default' => Global_Typography::TYPOGRAPHY_PRIMARY,
				],
				'selector' => '{{WRAPPER}} .jltma-creative-links .jltma-creative-link .jltma-creative-link-item',
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_padding',
			[
				'label'      => esc_html__('Link Padding', 'master-addons'),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => ['px', 'em', '%'],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-link-item'                              => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-11 .jltma-creative-link-item::before'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-5 .jltma-creative-link-item > span'    => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-10 .jltma-creative-link-item::before'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-15 .jltma-creative-link-item::before'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-16 .jltma-creative-link-item::before'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-cl-effect-17 .jltma-creative-link-item::before'  => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'ma_el_creative_link_border',
				'selector' => '{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item',
				'fields_options' => [
					'border' => [
						'default' => 'solid',
					],
					'width' => [
						'default' => [
							'top'      => '1',
							'right'    => '1',
							'bottom'   => '1',
							'left'     => '1',
							'isLinked' => true,
						],
					],
					'color' => [
						'default' => '#E2E8F0',
					],
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_border_radius',
			[
				'label'      => esc_html__('Border Radius', 'master-addons'),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => ['px', 'em', '%'],
				'default'    => [
					'top'      => '8',
					'right'    => '8',
					'bottom'   => '8',
					'left'     => '8',
					'unit'     => 'px',
					'isLinked' => true,
				],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item'            => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					// Circle (12) draws round rings on ::before/::after - keep them round.
					'{{WRAPPER}} .jltma-creative-links:not(.jltma-cl-effect-12) .jltma-creative-link-item::before' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-creative-links:not(.jltma-cl-effect-12) .jltma-creative-link-item::after'  => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item span'       => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'link_box_shadow',
				// The button itself, not the full-width row wrapper.
				'selector' => '{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item',
			]
		);

		// Face = the <span> inside the link: the <span data-hover> face on 3D Effect, Slide In, 3D Slide and
		// 3D Slide Down (plus their ::before back face / flap), the text span on every other effect.
		$this->add_responsive_control(
			'ma_el_creative_link_face_padding',
			[
				'label'      => esc_html__('Face Padding', 'master-addons'),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => ['px', 'em', '%'],
				'separator'  => 'before',
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item > span,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-2 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-5 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-19 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-20 .jltma-creative-link-item > span::before' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				// Face effects only. Not Slide In: it forces the link's padding to 0, so Link Padding already
				// pads its face and Face Padding would override it.
				'condition'  => [
					'creative_link_effect' => ['jltma-cl-effect-2', 'jltma-cl-effect-19', 'jltma-cl-effect-20'],
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_face_border_radius',
			[
				'label'      => esc_html__('Face Border Radius', 'master-addons'),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => ['px', 'em', '%'],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item > span,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-2 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-5 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-19 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-20 .jltma-creative-link-item > span::before' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
				'condition'  => [
					'creative_link_effect' => $face_effects,
				],
			]
		);

		// Three Dots: move and size the dots.
		$this->add_responsive_control(
			'ma_el_creative_link_dots_vertical',
			[
				'label'      => esc_html__('Dots Vertical Position', 'master-addons'),
				'type'       => Controls_Manager::SLIDER,
				'separator'  => 'before',
				'size_units' => ['px'],
				'range'      => [
					'px' => [
						'min' => -60,
						'max' => 60,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13' => '--jltma-cl-dots-y: {{SIZE}}{{UNIT}};',
				],
				'condition'  => [
					'creative_link_effect' => 'jltma-cl-effect-13',
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_dots_horizontal',
			[
				'label'      => esc_html__('Dots Horizontal Position', 'master-addons'),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => ['%', 'px'],
				'range'      => [
					'%' => [
						'min' => 0,
						'max' => 100,
					],
					'px' => [
						'min' => -200,
						'max' => 400,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13' => '--jltma-cl-dots-x: {{SIZE}}{{UNIT}};',
				],
				'condition'  => [
					'creative_link_effect' => 'jltma-cl-effect-13',
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_dots_size',
			[
				'label'      => esc_html__('Dots Size', 'master-addons'),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => ['px'],
				'range'      => [
					'px' => [
						'min' => 6,
						'max' => 60,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13' => '--jltma-cl-dots-size: {{SIZE}}{{UNIT}};',
				],
				'condition'  => [
					'creative_link_effect' => 'jltma-cl-effect-13',
				],
			]
		);

		$this->add_responsive_control(
			'ma_el_creative_link_dots_spacing',
			[
				'label'      => esc_html__('Dots Spacing', 'master-addons'),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => ['px'],
				'range'      => [
					'px' => [
						'min' => 2,
						'max' => 40,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13' => '--jltma-cl-dots-gap: {{SIZE}}{{UNIT}};',
				],
				'condition'  => [
					'creative_link_effect' => 'jltma-cl-effect-13',
				],
			]
		);

		// Link Style Tabs
		$this->start_controls_tabs('ma_el_creative_link_tabs');

		$this->start_controls_tab('normal', ['label' => esc_html__('Normal', 'master-addons')]);

		$this->add_control(
			'ma_el_creative_link_text_color',
			[
				'label'     => esc_html__('Text Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#fff',
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link a' =>  'color: {{VALUE}};',
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link a svg' => 'fill: {{VALUE}};',
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-8 a::before,
                    {{WRAPPER}} .jltma-creative-links.jltma-cl-effect-8 a::after' => 'border: 3px solid {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_background_color',
			[
				'label'     => esc_html__('Background Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#020817',
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item' => 'background-color: {{VALUE}};'
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_background_span_color',
			[
				'label'     => esc_html__('Front BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [

					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item span' => 'background-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => $face_effects,
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_before_background_color',
			[
				'label'     => esc_html__('Before BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [
					// Not Text Fill (11) or Three Dots (13): there ::before is the fill text / the dots, not a background shape.
					'{{WRAPPER}} .jltma-creative-links:not(.jltma-cl-effect-11):not(.jltma-cl-effect-13) .jltma-creative-link-item:before' => 'background-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => $before_bg_effects,
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_after_background_color',
			[
				'label'     => esc_html__('After BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [

					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item:after' => 'background-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => $after_bg_effects,
				],
			]
		);
		$this->add_control(
			'ma_el_creative_link_hover_fill_text_color',
			[
				'label'     => esc_html__('Text Fill Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [

					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-11 a::before' => 'color: {{VALUE}};border-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => 'jltma-cl-effect-11'
				]
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab('ma_el_creative_link_hover', [
			'label' => esc_html__('Hover', 'master-addons')
		]);

		$this->add_control(
			'ma_el_creative_link_hover_text_color',
			[
				'label'     => esc_html__('Text Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#E2E8F0',
				'selectors' => [
					// 3D Slide Down's flap keeps its own dark text: the light default here was unreadable on the white flap.
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link a:hover,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-9 a span:last-child' => 'color: {{VALUE}};',
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link a:hover svg' => 'fill: {{VALUE}};',
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-8 a::after' => 'border-color: {{VALUE}};',
				],
			]
		);

		// Three Dots: colour of the dots shown on hover (defaults to the hover text colour).
		$this->add_control(
			'ma_el_creative_link_hover_dots_color',
			[
				'label'     => esc_html__('Dots Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-13' => '--jltma-cl-dots-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => 'jltma-cl-effect-13',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_hover_background_color',
			[
				'label'     => esc_html__('Background Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [
					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item:hover' => 'background-color: {{VALUE}};',
					// 3D Slide: the "Go!" face shown on hover takes this colour too.
					'{{WRAPPER}} .jltma-creative-links' => '--jltma-cl-hover-bg: {{VALUE}};',
				],
				// 3D Slide Down: the frame keeps its normal Background Color on hover (the flap uses Back BG Color).
				'condition' => [
					'creative_link_effect!' => 'jltma-cl-effect-20',
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_hover_background_span_color',
			[
				'label'     => esc_html__('Back BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [

					// Not on 3D Slide Down: there the face keeps its Front BG Color; Back BG Color colours only the flap.
					'{{WRAPPER}} .jltma-creative-links:not(.jltma-cl-effect-20) .jltma-creative-link-item:hover span' => 'background-color: {{VALUE}};',
					// 3D Effect / 3D Slide Down: the face shown on hover is the span's ::before (face / flap).
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-2 .jltma-creative-link-item > span::before,
					{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-20 .jltma-creative-link-item > span::before' => 'background-color: {{VALUE}};',
					// 3D Slide: the "Go!" face shown on hover.
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-19 .jltma-creative-link-item:hover > span::before' => 'background-color: {{VALUE}};',
				],
				'condition' => [
					'creative_link_effect' => $face_effects,
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_hover_before_background_color',
			[
				'label'     => esc_html__('Before BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [
					// Not Text Fill (11) or Three Dots (13): there ::before is the fill text / the dots, not a background shape.
					'{{WRAPPER}} .jltma-creative-links:not(.jltma-cl-effect-11):not(.jltma-cl-effect-13) .jltma-creative-link-item:hover:before' => 'background-color: {{VALUE}};',
					// Circle: colours the outer ring's line instead of filling it.
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-12 .jltma-creative-link-item:hover:before' => 'border-color: {{VALUE}}; background-color: transparent;',
				],
				'condition' => [
					'creative_link_effect' => $before_bg_effects,
				],
			]
		);

		$this->add_control(
			'ma_el_creative_link_hover_after_background_color',
			[
				'label'     => esc_html__('After BG Color', 'master-addons'),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => [

					'{{WRAPPER}} .jltma-creative-links .jltma-creative-link-item:hover:after' => 'background-color: {{VALUE}};',
					// Circle: colours the inner ring's line instead of filling it.
					'{{WRAPPER}} .jltma-creative-links.jltma-cl-effect-12 .jltma-creative-link-item:hover:after' => 'border-color: {{VALUE}}; background-color: transparent;',
				],
				'condition' => [
					'creative_link_effect' => $after_bg_effects,
				],
			]
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	protected function render()
	{
		$settings = $this->get_settings();
		$link_id  = $this->get_id();
		$effect   = $settings['creative_link_effect'];

		// Effects that need data-hover attribute
		$data_hover_effects = [
			'jltma-cl-effect-10', 'jltma-cl-effect-11', 'jltma-cl-effect-15',
			'jltma-cl-effect-16', 'jltma-cl-effect-17', 'jltma-cl-effect-18',
			'jltma-cl-effect-19', 'jltma-cl-effect-20'
		];

		// Effects that need 3D wrapper
		$transform_3d_effects = ['jltma-cl-effect-2', 'jltma-cl-effect-19', 'jltma-cl-effect-20'];

		// Effects that need span wrapper for content
		$span_wrapper_effects = ['jltma-cl-effect-2', 'jltma-cl-effect-5', 'jltma-cl-effect-19', 'jltma-cl-effect-20'];

		// Effects where icon should not show (text fill effects)
		$no_icon_effects = ['jltma-cl-effect-10', 'jltma-cl-effect-11', 'jltma-cl-effect-15', 'jltma-cl-effect-16', 'jltma-cl-effect-17'];

		$this->add_render_attribute('ma_el_creative_links_wrapper', [
			'class'	=> ['jltma-creative-links', esc_attr($effect)],
			'id' => 'ma-creative-link-' . esc_attr($link_id)
		]);

		$this->add_render_attribute('ma_el_creative_link', 'class', 'jltma-creative-link-item');

		if (!empty($settings['creative_link_url']['url'])) {
			$this->add_link_attributes('ma_el_creative_link', $settings['creative_link_url']);
		}

		// Add data-hover for effects that need it
		if (in_array($effect, $data_hover_effects)) {
			$data_hover_text = in_array($effect, ['jltma-cl-effect-11', 'jltma-cl-effect-15', 'jltma-cl-effect-16', 'jltma-cl-effect-17'])
				? $settings['creative_link_text']
				: (!empty($settings['creative_alternative_link_text']) ? $settings['creative_alternative_link_text'] : $settings['creative_link_text']);
			$this->add_render_attribute('ma_el_creative_link', 'data-hover', esc_attr($data_hover_text));
		}

		// Icon settings
		$has_icon      = !empty($settings['ma_el_creative_link_icon']['value']);
		$icon_position = $settings['ma_el_creative_link_icon_alignment'];
		$show_icon     = $has_icon && !in_array($effect, $no_icon_effects);
		$migrated      = isset($settings['__fa4_migrated']['ma_el_creative_link_icon']);
		$is_new        = empty($settings['icon']) && \Elementor\Icons_Manager::is_migration_allowed();

		// 3D wrapper start
		if (in_array($effect, $transform_3d_effects)) {
			echo '<div class="csstransforms3d">';
		}
		?>

		<div <?php echo $this->get_render_attribute_string('ma_el_creative_links_wrapper'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor::get_render_attribute_string returns sanitized HTML attributes ?>>
			<div class="jltma-creative-link">
				<a <?php echo $this->get_render_attribute_string('ma_el_creative_link'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor::get_render_attribute_string returns sanitized HTML attributes ?>>
					<?php
					// Span wrapper start for specific effects
					if (in_array($effect, $span_wrapper_effects)) {
						$span_data_hover = !empty($settings['creative_alternative_link_text']) ? $settings['creative_alternative_link_text'] : $settings['creative_link_text'];
						echo '<span data-hover="' . esc_attr($span_data_hover) . '">';
					}

					// Icon Before Text
					if ($show_icon && $icon_position === 'left') {
						if ($is_new || $migrated) {
							\Elementor\Icons_Manager::render_icon($settings['ma_el_creative_link_icon'], ['aria-hidden' => 'true', 'class' => 'jltma-creative-link-icon-left']);
						} else {
							echo '<i class="jltma-creative-link-icon-left ' . esc_attr($settings['icon']) . '" aria-hidden="true"></i>';
						}
					}

					// Text content
					if ($effect === 'jltma-cl-effect-10') {
						echo '<span>' . esc_html($this->parse_text_editor($settings['creative_link_text'])) . '</span>';
					} else {
						echo '<span class="jltma-creative-link-text">' . esc_html($this->parse_text_editor($settings['creative_link_text'])) . '</span>';
					}

					// Alternative text for effect 9
					if ($effect === 'jltma-cl-effect-9') {
						$alt_text = !empty($settings['creative_alternative_link_text']) ? $settings['creative_alternative_link_text'] : $settings['creative_link_text'];
						echo '<span>' . esc_html($this->parse_text_editor($alt_text)) . '</span>';
					}

					// Icon After Text
					if ($show_icon && $icon_position === 'right') {
						if ($is_new || $migrated) {
							\Elementor\Icons_Manager::render_icon($settings['ma_el_creative_link_icon'], ['aria-hidden' => 'true', 'class' => 'jltma-creative-link-icon-right']);
						} else {
							echo '<i class="jltma-creative-link-icon-right ' . esc_attr($settings['icon']) . '" aria-hidden="true"></i>';
						}
					}

					// Span wrapper end for specific effects
					if (in_array($effect, $span_wrapper_effects)) {
						echo '</span>';
					}
					?>
				</a>
			</div>
		</div>

		<?php
		// 3D wrapper end
		if (in_array($effect, $transform_3d_effects)) {
			echo '</div>';
		}
	}
}
