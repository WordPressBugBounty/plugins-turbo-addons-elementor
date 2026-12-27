<?php
/**
 * Dynamic CSS of a Loop Item template, scoped to one loop item.
 *
 * Elementor builds dynamic styles (for example a background image that comes
 * from the Featured Image tag) once per document. In a Loop Grid every card is
 * a different post, so each card gets its own copy with its own selector.
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'TRAD_Loop_Dynamic_CSS' ) && class_exists( '\Elementor\Core\DynamicTags\Dynamic_CSS' ) ) {

	class TRAD_Loop_Dynamic_CSS extends \Elementor\Core\DynamicTags\Dynamic_CSS {

		/**
		 * Class of the loop item wrapper (without the dot).
		 *
		 * @var string
		 */
		private $item_class;

		public function __construct( $post_id, $post_css_file, $item_class ) {
			$this->item_class = sanitize_html_class( $item_class );
			parent::__construct( $post_id, $post_css_file );
		}

		public function get_name() {
			return 'trad-loop-dynamic';
		}

		protected function get_file_handle_id() {
			return 'trad-loop-dynamic-' . $this->item_class;
		}

		public function get_element_unique_selector( \Elementor\Element_Base $element ) {
			return '.' . $this->item_class . ' .elementor-element' . $element->get_unique_selector();
		}
	}
}
