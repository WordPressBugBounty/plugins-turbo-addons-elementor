<?php
/**
 * Turbo Addons — Loop context.
 *
 * Tells dynamic tags which post (or term) they belong to. Outside a loop the
 * tags keep using the page being viewed. Inside a Loop Grid every item pushes
 * its own post/term, and while a Loop Item template is open in the editor the
 * template's preview item is used, so the card shows real content.
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'TRAD_LOOP_ITEM_TYPE' ) ) {
	define( 'TRAD_LOOP_ITEM_TYPE', 'trad-loop-item' );
}

if ( ! function_exists( 'trad_loop_push_context' ) ) {
	/**
	 * Start rendering a loop item.
	 *
	 * @param string $type 'post' or 'term'.
	 * @param int    $id   Post or term ID.
	 */
	function trad_loop_push_context( $type, $id ) {
		if ( ! isset( $GLOBALS['trad_loop_context_stack'] ) || ! is_array( $GLOBALS['trad_loop_context_stack'] ) ) {
			$GLOBALS['trad_loop_context_stack'] = [];
		}
		$GLOBALS['trad_loop_context_stack'][] = [
			'type' => 'term' === $type ? 'term' : 'post',
			'id'   => absint( $id ),
		];
	}

	/**
	 * Finish rendering a loop item.
	 */
	function trad_loop_pop_context() {
		if ( ! empty( $GLOBALS['trad_loop_context_stack'] ) ) {
			array_pop( $GLOBALS['trad_loop_context_stack'] );
		}
	}

	/**
	 * The loop item being rendered right now, if any.
	 *
	 * @return array{type:string,id:int}|null
	 */
	function trad_loop_current_context() {
		if ( empty( $GLOBALS['trad_loop_context_stack'] ) ) {
			return null;
		}
		return end( $GLOBALS['trad_loop_context_stack'] );
	}
}

if ( ! function_exists( 'trad_is_loop_item_template' ) ) {
	/**
	 * Whether a post is a Turbo Addons Loop Item template.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function trad_is_loop_item_template( $post_id ) {
		$post_id = absint( $post_id );
		return $post_id && TRAD_LOOP_ITEM_TYPE === get_post_meta( $post_id, '_elementor_template_type', true );
	}
}

if ( ! function_exists( 'trad_loop_preview_context' ) ) {
	/**
	 * When a Loop Item template is being edited or previewed, the item it previews.
	 *
	 * @return array{type:string,id:int}|null
	 */
	function trad_loop_preview_context() {
		static $cache = [];

		$candidates = [];

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			$current = \Elementor\Plugin::$instance->documents->get_current();
			if ( $current ) {
				$candidates[] = (int) $current->get_main_id();
			}
		}

		if ( did_action( 'wp' ) ) {
			$candidates[] = (int) get_queried_object_id();
		}

		if ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof \WP_Post ) {
			$candidates[] = (int) $GLOBALS['post']->ID;
		}

		foreach ( array_unique( array_filter( $candidates ) ) as $template_id ) {
			if ( ! trad_is_loop_item_template( $template_id ) ) {
				continue;
			}
			if ( ! array_key_exists( $template_id, $cache ) ) {
				$cache[ $template_id ] = trad_loop_template_preview_item( $template_id );
			}
			return $cache[ $template_id ];
		}

		return null;
	}

	/**
	 * Resolve the preview item saved in a Loop Item template's settings.
	 * Falls back to the newest published post of the template's source.
	 *
	 * @param int $template_id Template ID.
	 * @return array{type:string,id:int}|null
	 */
	function trad_loop_template_preview_item( $template_id ) {
		$settings = get_post_meta( $template_id, '_elementor_page_settings', true );
		$settings = is_array( $settings ) ? $settings : [];

		$source = ! empty( $settings['trad_loop_source'] ) ? $settings['trad_loop_source'] : 'post';

		if ( 'taxonomy' === $source ) {
			$taxonomy = ! empty( $settings['trad_preview_taxonomy'] ) ? sanitize_key( $settings['trad_preview_taxonomy'] ) : 'category';
			$term_id  = ! empty( $settings['trad_preview_term'] ) ? absint( $settings['trad_preview_term'] ) : 0;
			if ( $term_id && get_term( $term_id ) instanceof \WP_Term ) {
				return [ 'type' => 'term', 'id' => $term_id ];
			}
			$terms = get_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 1, 'orderby' => 'count', 'order' => 'DESC' ] );
			return ( ! is_wp_error( $terms ) && $terms ) ? [ 'type' => 'term', 'id' => (int) $terms[0]->term_id ] : null;
		}

		$post_id = ! empty( $settings['trad_preview_post'] ) ? absint( $settings['trad_preview_post'] ) : 0;
		if ( $post_id && 'publish' === get_post_status( $post_id ) ) {
			return [ 'type' => 'post', 'id' => $post_id ];
		}

		$post_type = ! empty( $settings['trad_preview_post_type'] ) ? sanitize_key( $settings['trad_preview_post_type'] ) : 'post';
		$latest    = get_posts( [ 'post_type' => $post_type, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => false ] );

		return $latest ? [ 'type' => 'post', 'id' => (int) $latest[0] ] : null;
	}
}

if ( ! function_exists( 'trad_get_context_post_id' ) ) {
	/**
	 * The post dynamic tags should read: the loop item, the template preview item,
	 * or the singular page being viewed.
	 *
	 * @return int
	 */
	function trad_get_context_post_id() {
		$ctx = trad_loop_current_context();
		if ( $ctx ) {
			return 'post' === $ctx['type'] ? $ctx['id'] : 0;
		}

		$preview = trad_loop_preview_context();
		if ( $preview ) {
			return 'post' === $preview['type'] ? $preview['id'] : 0;
		}

		return is_singular() ? (int) get_queried_object_id() : 0;
	}
}

if ( ! function_exists( 'trad_get_context_term' ) ) {
	/**
	 * The term dynamic tags should read: the loop item, the template preview item,
	 * or the term archive being viewed.
	 *
	 * @return \WP_Term|null
	 */
	function trad_get_context_term() {
		$ctx = trad_loop_current_context();
		if ( ! $ctx ) {
			$ctx = trad_loop_preview_context();
		}
		if ( $ctx ) {
			$term = 'term' === $ctx['type'] ? get_term( $ctx['id'] ) : null;
			return $term instanceof \WP_Term ? $term : null;
		}

		$queried = did_action( 'wp' ) ? get_queried_object() : null;
		return $queried instanceof \WP_Term ? $queried : null;
	}
}
