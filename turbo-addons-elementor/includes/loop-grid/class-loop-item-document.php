<?php
/**
 * "Loop Item" template type.
 *
 * A Loop Item is the card design a Loop Grid repeats for every post (or term).
 * It lives in Templates like any other Elementor template, and is built with
 * normal widgets + Turbo Addons dynamic tags (Post Title, Featured Image, ...).
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

use Elementor\Controls_Manager;
use Elementor\Modules\Library\Documents\Library_Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'TRAD_Loop_Item_Document' ) ) {

	class TRAD_Loop_Item_Document extends Library_Document {

		public static function get_type() {
			return TRAD_LOOP_ITEM_TYPE;
		}

		public static function get_title() {
			return esc_html__( 'Loop Item', 'turbo-addons-elementor' );
		}

		public static function get_plural_title() {
			return esc_html__( 'Loop Items', 'turbo-addons-elementor' );
		}

		public static function get_properties() {
			$properties = parent::get_properties();

			$properties['support_kit']           = true;
			$properties['show_in_finder']        = true;
			$properties['support_page_layout']   = false;
			$properties['support_wp_page_templates'] = false;

			return $properties;
		}

		public function get_css_wrapper_selector() {
			return '.elementor-' . $this->get_main_id();
		}

		public function get_initial_config() {
			$config = parent::get_initial_config();

			// A Loop Grid inside its own card would loop forever.
			$config['panel']['widgets_settings']['trad-loop-grid'] = [ 'show_in_panel' => false ];

			return $config;
		}

		/**
		 * Every rendered card gets the classes of the post (or term) it shows.
		 */
		public function get_container_attributes() {
			$attributes = parent::get_container_attributes();
			$ctx        = function_exists( 'trad_loop_current_context' ) ? trad_loop_current_context() : null;

			$attributes['class'] .= ' trad-loop-item-template';

			if ( $ctx ) {
				if ( 'post' === $ctx['type'] ) {
					$attributes['class'] .= ' ' . esc_attr( implode( ' ', get_post_class( [], $ctx['id'] ) ) );
				} else {
					$term = get_term( $ctx['id'] );
					if ( $term instanceof \WP_Term ) {
						$attributes['class'] .= ' ' . sanitize_html_class( $term->taxonomy . '-' . $term->slug );
					}
				}
			}

			return $attributes;
		}

		protected function register_controls() {
			parent::register_controls();

			$this->start_controls_section(
				'trad_loop_item_settings',
				[
					'label' => esc_html__( 'Loop Item', 'turbo-addons-elementor' ),
					'tab'   => Controls_Manager::TAB_SETTINGS,
				]
			);

			$this->add_control(
				'trad_loop_source',
				[
					'label'       => esc_html__( 'Source Type', 'turbo-addons-elementor' ),
					'type'        => Controls_Manager::SELECT,
					'default'     => 'post',
					'options'     => [
						'post'     => esc_html__( 'Posts (any post type)', 'turbo-addons-elementor' ),
						'taxonomy' => esc_html__( 'Taxonomy terms (categories, tags...)', 'turbo-addons-elementor' ),
					],
					'description' => esc_html__( 'What one card shows: a post, or a category/tag.', 'turbo-addons-elementor' ),
				]
			);

			$this->add_control(
				'trad_preview_heading',
				[
					'label'     => esc_html__( 'Preview', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::HEADING,
					'separator' => 'before',
				]
			);

			$this->add_control(
				'trad_preview_post_type',
				[
					'label'     => esc_html__( 'Preview Post Type', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'post',
					'options'   => TRAD_Loop_Builder::get_post_types(),
					'condition' => [ 'trad_loop_source' => 'post' ],
				]
			);

			$this->add_control(
				'trad_preview_post',
				[
					'label'             => esc_html__( 'Preview With', 'turbo-addons-elementor' ),
					'type'              => TRAD_Loop_Query_Control_Type::post(),
					'object'            => 'post',
					'post_type_control' => 'trad_preview_post_type',
					'placeholder'       => esc_html__( 'Latest post', 'turbo-addons-elementor' ),
					'label_block'       => true,
					'condition'         => [ 'trad_loop_source' => 'post' ],
				]
			);

			$this->add_control(
				'trad_preview_taxonomy',
				[
					'label'     => esc_html__( 'Preview Taxonomy', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'category',
					'options'   => TRAD_Loop_Builder::get_taxonomies(),
					'condition' => [ 'trad_loop_source' => 'taxonomy' ],
				]
			);

			$this->add_control(
				'trad_preview_term',
				[
					'label'            => esc_html__( 'Preview With', 'turbo-addons-elementor' ),
					'type'             => TRAD_Loop_Query_Control_Type::post(),
					'object'           => 'term',
					'taxonomy_control' => 'trad_preview_taxonomy',
					'placeholder'      => esc_html__( 'Most used term', 'turbo-addons-elementor' ),
					'label_block'      => true,
					'condition'        => [ 'trad_loop_source' => 'taxonomy' ],
				]
			);

			$this->add_control(
				'trad_preview_apply',
				[
					'type'        => Controls_Manager::BUTTON,
					'text'        => esc_html__( 'Apply & Preview', 'turbo-addons-elementor' ),
					'event'       => 'trad:loopItem:applyPreview',
					'button_type' => 'default',
					'separator'   => 'after',
				]
			);

			$this->add_responsive_control(
				'trad_preview_width',
				[
					'label'       => esc_html__( 'Card Width in Editor', 'turbo-addons-elementor' ),
					'type'        => Controls_Manager::SLIDER,
					'size_units'  => [ 'px' ],
					'range'       => [ 'px' => [ 'min' => 200, 'max' => 1200 ] ],
					'default'     => [ 'unit' => 'px', 'size' => 380 ],
					'description' => esc_html__( 'Only for designing. In a Loop Grid the card fills its column.', 'turbo-addons-elementor' ),
					'selectors'   => [
						'body.elementor-editor-active.trad-loop-item-canvas {{WRAPPER}}' => 'width: {{SIZE}}{{UNIT}}; max-width: 100%; margin: 40px auto;',
					],
				]
			);

			$this->end_controls_section();
		}
	}
}

if ( ! class_exists( 'TRAD_Loop_Query_Control_Type' ) ) {
	/**
	 * Name of the searchable select control (registered by TRAD_Loop_Builder).
	 */
	class TRAD_Loop_Query_Control_Type {
		public static function post() {
			return 'trad-query';
		}
	}
}
