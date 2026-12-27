<?php
/**
 * Searchable select control for posts, terms, authors and Loop Item templates.
 *
 * Works like Elementor's Select2 control, but loads its options with AJAX as
 * you type, so it stays fast on sites with thousands of posts.
 *
 * Extra control args:
 *  - object:            post | term | author | template
 *  - post_type_control: name of a sibling control holding the post type(s) to search
 *  - taxonomy_control:  name of a sibling control holding the taxonomy to search
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'TRAD_Loop_Query_Control' ) ) {

	class TRAD_Loop_Query_Control extends \Elementor\Control_Select2 {

		const TYPE = 'trad-query';

		public function get_type() {
			return self::TYPE;
		}

		protected function get_default_settings() {
			return array_merge(
				parent::get_default_settings(),
				[
					'object'            => 'post',
					'post_type_control' => '',
					'taxonomy_control'  => '',
					'options'           => [],
					'select2options'    => [ 'minimumInputLength' => 0 ],
				]
			);
		}
	}
}
