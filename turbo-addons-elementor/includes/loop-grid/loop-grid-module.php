<?php
/**
 * Turbo Addons — Loop Builder module.
 *
 * Wires up everything the Loop Grid widget needs:
 *  - the "Loop Item" template type (Templates > Add New > Loop Item),
 *  - the AJAX search control used for posts, terms, authors and templates,
 *  - editor AJAX actions (search, labels, create a template),
 *  - per-item dynamic CSS so every card gets its own dynamic styles.
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/loop-context.php';

if ( ! class_exists( 'TRAD_Loop_Builder' ) ) {

	class TRAD_Loop_Builder {

		/**
		 * Post IDs already shown by a Loop Grid on this request ("Avoid duplicates").
		 *
		 * @var int[]
		 */
		public static $displayed_ids = [];

		public static function init() {
			add_action( 'elementor/documents/register', [ __CLASS__, 'register_document' ] );
			add_action( 'elementor/controls/register', [ __CLASS__, 'register_controls' ] );
			add_action( 'elementor/ajax/register_actions', [ __CLASS__, 'register_ajax_actions' ] );
			add_action( 'elementor/editor/after_enqueue_scripts', [ __CLASS__, 'enqueue_editor_assets' ] );
			add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_frontend_assets' ] );
			add_action( 'elementor/preview/enqueue_styles', [ __CLASS__, 'enqueue_preview_styles' ] );

			// Elementor prints one dynamic stylesheet per document; inside a loop every
			// card needs its own, so the grid prints them per item instead.
			add_filter( 'elementor/css-file/dynamic/should_enqueue', [ __CLASS__, 'skip_document_dynamic_css' ], 10, 2 );

			// Design a Loop Item on a clean canvas (no theme header, footer or page title).
			add_filter( 'template_include', [ __CLASS__, 'loop_item_canvas' ], 20 );
		}

		public static function loop_item_canvas( $template ) {
			if ( ! is_singular( 'elementor_library' ) || ! trad_is_loop_item_template( get_queried_object_id() ) ) {
				return $template;
			}
			$modules = \Elementor\Plugin::$instance->modules_manager;
			$module  = $modules ? $modules->get_modules( 'page-templates' ) : null;
			$canvas  = $module ? $module->get_template_path( 'elementor_canvas' ) : '';

			// Header builders that print on wp_body_open (e.g. Turbo H&F Builder) should not wrap a card.
			remove_action( 'wp_body_open', 'tahefobu_render_header', 20 );
			// Scopes the "Card Width in Editor" rule to this canvas, never to pages that show the card.
			add_filter( 'body_class', static function ( $classes ) {
				$classes[] = 'trad-loop-item-canvas';
				return $classes;
			} );
			do_action( 'trad/loop_item/canvas' );

			return ( $canvas && file_exists( $canvas ) ) ? $canvas : $template;
		}

		/* ------------------------------------------------------------------ */

		public static function register_document( $documents_manager ) {
			require_once __DIR__ . '/class-loop-item-document.php';
			$documents_manager->register_document_type( TRAD_LOOP_ITEM_TYPE, 'TRAD_Loop_Item_Document' );
		}

		public static function register_controls( $controls_manager ) {
			require_once __DIR__ . '/class-query-control.php';
			$controls_manager->register( new TRAD_Loop_Query_Control() );
		}

		public static function skip_document_dynamic_css( $should_enqueue, $post_id ) {
			if ( $should_enqueue && trad_loop_current_context() && trad_is_loop_item_template( $post_id ) ) {
				return false;
			}
			return $should_enqueue;
		}

		public static function register_frontend_assets() {
			$base = TRAD_TURBO_ADDONS_PLUGIN_URL;
			$path = TRAD_TURBO_ADDONS_PLUGIN_PATH;
			wp_register_style( 'trad-loop-grid', $base . 'assets/css/custom-css/loop-grid.css', [], filemtime( $path . 'assets/css/custom-css/loop-grid.css' ) );
			wp_register_script( 'trad-loop-grid', $base . 'assets/js/loop-grid.js', [ 'jquery' ], filemtime( $path . 'assets/js/loop-grid.js' ), true );
		}

		public static function enqueue_preview_styles() {
			self::register_frontend_assets();
			wp_enqueue_style( 'trad-loop-grid' );
		}

		public static function enqueue_editor_assets() {
			$path = TRAD_TURBO_ADDONS_PLUGIN_PATH . 'assets/js/loop-grid-editor.js';
			wp_enqueue_script( 'trad-loop-grid-editor', TRAD_TURBO_ADDONS_PLUGIN_URL . 'assets/js/loop-grid-editor.js', [ 'elementor-editor', 'jquery' ], filemtime( $path ), true );
			wp_localize_script( 'trad-loop-grid-editor', 'tradLoopGrid', [
				'editUrl' => admin_url( 'post.php?action=elementor&post=' ),
				'i18n'    => [
					'searching'   => __( 'Searching…', 'turbo-addons-elementor' ),
					'noResults'   => __( 'Nothing found', 'turbo-addons-elementor' ),
					'creating'    => __( 'Creating template…', 'turbo-addons-elementor' ),
					'createError' => __( 'The template could not be created.', 'turbo-addons-elementor' ),
					'chooseFirst' => __( 'Choose a template first.', 'turbo-addons-elementor' ),
				],
			] );
		}

		/* ------------------------------------------------------------------ */
		/* Editor AJAX                                                         */
		/* ------------------------------------------------------------------ */

		public static function register_ajax_actions( $ajax ) {
			$ajax->register_ajax_action( 'trad_loop_search', [ __CLASS__, 'ajax_search' ] );
			$ajax->register_ajax_action( 'trad_loop_labels', [ __CLASS__, 'ajax_labels' ] );
			$ajax->register_ajax_action( 'trad_loop_create_template', [ __CLASS__, 'ajax_create_template' ] );
		}

		private static function check_permission() {
			if ( ! current_user_can( 'edit_posts' ) ) {
				throw new \Exception( 'Access denied.' );
			}
		}

		/**
		 * Search posts, terms, authors or Loop Item templates for the query control.
		 *
		 * @param array $data { object, q, post_type, taxonomy, source }
		 * @return array{results: array<int, array{id:string,text:string}>}
		 */
		public static function ajax_search( $data ) {
			self::check_permission();

			$object  = isset( $data['object'] ) ? sanitize_key( $data['object'] ) : 'post';
			$search  = isset( $data['q'] ) ? sanitize_text_field( wp_unslash( $data['q'] ) ) : '';
			$results = [];

			switch ( $object ) {
				case 'template':
					$args = [
						'post_type'      => 'elementor_library',
						'post_status'    => 'publish',
						'posts_per_page' => 30,
						's'              => $search,
						'meta_query'     => [ [ 'key' => '_elementor_template_type', 'value' => TRAD_LOOP_ITEM_TYPE ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					];
					foreach ( get_posts( $args ) as $post ) {
						$results[] = [ 'id' => (string) $post->ID, 'text' => self::template_label( $post->ID ) ];
					}
					break;

				case 'term':
					$allowed    = array_keys( self::get_taxonomies() );
					$taxonomies = ! empty( $data['taxonomy'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $data['taxonomy'] ), $allowed ) ) : [];
					$taxonomies = $taxonomies ? $taxonomies : $allowed;
					$terms      = get_terms( [ 'taxonomy' => $taxonomies, 'hide_empty' => false, 'search' => $search, 'number' => 40 ] );
					if ( ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$results[] = [ 'id' => (string) $term->term_id, 'text' => self::term_label( $term, count( $taxonomies ) > 1 ) ];
						}
					}
					break;

				case 'author':
					$users = get_users( [ 'search' => $search ? '*' . $search . '*' : '', 'number' => 40, 'capability' => [ 'edit_posts' ], 'fields' => [ 'ID', 'display_name' ] ] );
					foreach ( $users as $user ) {
						$results[] = [ 'id' => (string) $user->ID, 'text' => $user->display_name ];
					}
					break;

				default:
					// Only public post types: never list titles of private/internal ones.
					$allowed    = array_keys( self::get_post_types() );
					$post_types = ! empty( $data['post_type'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $data['post_type'] ), $allowed ) ) : [];
					$post_types = $post_types ? $post_types : $allowed;
					$posts      = get_posts( [ 'post_type' => $post_types, 'post_status' => 'publish', 'posts_per_page' => 40, 's' => $search, 'suppress_filters' => false ] );
					foreach ( $posts as $post ) {
						$results[] = [ 'id' => (string) $post->ID, 'text' => self::post_label( $post, count( $post_types ) > 1 ) ];
					}
			}

			return [ 'results' => $results ];
		}

		/**
		 * Labels for saved IDs, so the control can show them when the panel opens.
		 *
		 * @param array $data { object, ids }
		 * @return array<string,string>
		 */
		public static function ajax_labels( $data ) {
			self::check_permission();

			$object = isset( $data['object'] ) ? sanitize_key( $data['object'] ) : 'post';
			$ids    = array_filter( array_map( 'absint', (array) ( $data['ids'] ?? [] ) ) );
			$labels = [];

			foreach ( $ids as $id ) {
				if ( 'term' === $object ) {
					$term = get_term( $id );
					if ( $term instanceof \WP_Term ) {
						$labels[ $id ] = self::term_label( $term, true );
					}
				} elseif ( 'author' === $object ) {
					$user = get_userdata( $id );
					if ( $user ) {
						$labels[ $id ] = $user->display_name;
					}
				} elseif ( 'template' === $object ) {
					if ( get_post( $id ) && current_user_can( 'read_post', $id ) ) {
						$labels[ $id ] = self::template_label( $id );
					}
				} else {
					$post = get_post( $id );
					if ( $post && current_user_can( 'read_post', $id ) ) {
						$labels[ $id ] = self::post_label( $post, true );
					}
				}
			}

			return $labels;
		}

		/**
		 * Create a Loop Item template with a ready-made starter card.
		 *
		 * @param array $data { source: post|taxonomy, title }
		 * @return array{id:int,title:string,edit_url:string}
		 */
		public static function ajax_create_template( $data ) {
			if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'publish_posts' ) ) {
				throw new \Exception( 'Access denied.' );
			}

			$source = isset( $data['source'] ) && 'taxonomy' === $data['source'] ? 'taxonomy' : 'post';
			$title  = ! empty( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';
			$id     = self::create_template( $source, $title );

			return [
				'id'       => $id,
				'title'    => self::template_label( $id ),
				'edit_url' => admin_url( 'post.php?action=elementor&post=' . $id ),
			];
		}

		/**
		 * Create a Loop Item template (used by the widget's "Create a Template" button).
		 *
		 * @param string $source post|taxonomy.
		 * @param string $title  Optional title.
		 * @return int Template ID.
		 */
		public static function create_template( $source = 'post', $title = '' ) {
			if ( ! $title ) {
				$count = (int) ( new \WP_Query( [ 'post_type' => 'elementor_library', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_elementor_template_type', 'meta_value' => TRAD_LOOP_ITEM_TYPE ] ) )->found_posts; // phpcs:ignore WordPress.DB.SlowDBQuery
				/* translators: %d: number. */
				$title = sprintf( __( 'Loop Item #%d', 'turbo-addons-elementor' ), $count + 1 );
			}

			$document = \Elementor\Plugin::$instance->documents->create(
				TRAD_LOOP_ITEM_TYPE,
				[
					'post_title'  => $title,
					'post_status' => 'publish',
				]
			);

			if ( is_wp_error( $document ) || ! $document ) {
				throw new \Exception( 'Could not create the template.' );
			}

			$settings = [ 'trad_loop_source' => $source ];
			if ( 'taxonomy' === $source ) {
				$settings['trad_preview_taxonomy'] = 'category';
			}

			$document->save( [
				'elements' => self::starter_elements( $source ),
				'settings' => $settings,
			] );

			return (int) $document->get_main_id();
		}

		/**
		 * A clean starter card built from core widgets + Turbo Addons dynamic tags.
		 *
		 * @param string $source post|taxonomy.
		 * @return array Elementor elements data.
		 */
		public static function starter_elements( $source ) {
			$tag = function ( $name ) {
				return '[elementor-tag id="' . substr( md5( wp_rand() . $name ), 0, 7 ) . '" name="' . $name . '" settings="%7B%7D"]';
			};
			$id = function () {
				return substr( md5( wp_rand() . microtime() ), 0, 7 );
			};

			if ( 'taxonomy' === $source ) {
				$children = [
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => [ 'title' => __( 'Category name', 'turbo-addons-elementor' ), 'header_size' => 'h3', 'title_color' => '#111827', 'typography_typography' => 'custom', 'typography_font_size' => [ 'unit' => 'px', 'size' => 20 ], 'typography_font_weight' => '700', '__dynamic__' => [ 'title' => $tag( 'trad-term-name' ), 'link' => $tag( 'trad-term-url' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => [ 'editor' => '0', 'text_color' => '#6B7280', '__dynamic__' => [ 'editor' => $tag( 'trad-term-count' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'button', 'settings' => [ 'text' => __( 'View all', 'turbo-addons-elementor' ), 'size' => 'sm', '__dynamic__' => [ 'link' => $tag( 'trad-term-url' ) ] ], 'elements' => [] ],
				];
			} else {
				$children = [
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'image', 'settings' => [ 'image_size' => 'medium_large', 'width' => [ 'unit' => '%', 'size' => 100 ], 'height' => [ 'unit' => 'px', 'size' => 220 ], 'object-fit' => 'cover', 'image_border_radius' => [ 'unit' => 'px', 'top' => '8', 'right' => '8', 'bottom' => '8', 'left' => '8', 'isLinked' => true ], '__dynamic__' => [ 'image' => $tag( 'trad-featured-image' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => [ 'editor' => 'Date', 'text_color' => '#6B7280', 'typography_typography' => 'custom', 'typography_font_size' => [ 'unit' => 'px', 'size' => 13 ], '__dynamic__' => [ 'editor' => $tag( 'trad-post-date' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => [ 'title' => __( 'Post title', 'turbo-addons-elementor' ), 'header_size' => 'h3', 'title_color' => '#111827', 'typography_typography' => 'custom', 'typography_font_size' => [ 'unit' => 'px', 'size' => 20 ], 'typography_font_weight' => '700', '__dynamic__' => [ 'title' => $tag( 'trad-post-title' ), 'link' => $tag( 'trad-post-url' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => [ 'editor' => 'Excerpt', 'text_color' => '#4B5563', '__dynamic__' => [ 'editor' => $tag( 'trad-post-excerpt' ) ] ], 'elements' => [] ],
					[ 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'button', 'settings' => [ 'text' => __( 'Read more', 'turbo-addons-elementor' ), 'size' => 'sm', '__dynamic__' => [ 'link' => $tag( 'trad-post-url' ) ] ], 'elements' => [] ],
				];
			}

			$card = [
				'background_background' => 'classic',
				'background_color'      => '#FFFFFF',
				'border_border'         => 'solid',
				'border_width'          => [ 'unit' => 'px', 'top' => '1', 'right' => '1', 'bottom' => '1', 'left' => '1', 'isLinked' => true ],
				'border_color'          => '#E5E7EB',
				'border_radius'         => [ 'unit' => 'px', 'top' => '12', 'right' => '12', 'bottom' => '12', 'left' => '12', 'isLinked' => true ],
				'padding'               => [ 'unit' => 'px', 'top' => '16', 'right' => '16', 'bottom' => '20', 'left' => '16', 'isLinked' => false ],
			];

			$use_container = \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );

			if ( $use_container ) {
				return [
					[
						'id'       => $id(),
						'elType'   => 'container',
						'settings' => array_merge( $card, [
							'content_width'  => 'full',
							'flex_direction' => 'column',
							'flex_gap'       => [ 'unit' => 'px', 'size' => 10, 'column' => '10', 'row' => '10' ],
						] ),
						'elements' => $children,
					],
				];
			}

			return [
				[
					'id'       => $id(),
					'elType'   => 'section',
					'settings' => [],
					'elements' => [
						[
							'id'       => $id(),
							'elType'   => 'column',
							'settings' => array_merge( $card, [ '_column_size' => 100 ] ),
							'elements' => $children,
						],
					],
				],
			];
		}

		/* ------------------------------------------------------------------ */
		/* Helpers shared with the widget                                     */
		/* ------------------------------------------------------------------ */

		/**
		 * Public post types a loop can show.
		 *
		 * @return array<string,string>
		 */
		public static function get_post_types() {
			$types = get_post_types( [ 'public' => true, 'show_in_nav_menus' => true ], 'objects' );
			$out   = [];
			foreach ( $types as $slug => $type ) {
				if ( in_array( $slug, [ 'attachment', 'elementor_library', 'e-landing-page', 'trad_single_template' ], true ) ) {
					continue;
				}
				$out[ $slug ] = $type->labels->name;
			}
			return $out;
		}

		/**
		 * Public taxonomies a loop can show or filter by.
		 *
		 * @return array<string,string>
		 */
		public static function get_taxonomies() {
			$taxonomies = get_taxonomies( [ 'public' => true, 'show_ui' => true ], 'objects' );
			$out        = [];
			foreach ( $taxonomies as $slug => $tax ) {
				if ( in_array( $slug, [ 'post_format', 'elementor_library_type', 'elementor_library_category', 'product_shipping_class' ], true ) ) {
					continue;
				}
				$post_types = array_map( function ( $pt ) {
					$obj = get_post_type_object( $pt );
					return $obj ? $obj->labels->singular_name : $pt;
				}, (array) $tax->object_type );
				$out[ $slug ] = $tax->labels->name . ( $post_types ? ' (' . implode( ', ', $post_types ) . ')' : '' );
			}
			return $out;
		}

		public static function template_label( $id ) {
			$title = get_the_title( $id );
			return ( '' !== $title ? $title : __( '(no title)', 'turbo-addons-elementor' ) ) . ' (#' . $id . ')';
		}

		private static function post_label( $post, $with_type ) {
			$title = get_the_title( $post );
			$title = '' !== $title ? $title : __( '(no title)', 'turbo-addons-elementor' );
			if ( $with_type ) {
				$obj    = get_post_type_object( $post->post_type );
				$title .= ' — ' . ( $obj ? $obj->labels->singular_name : $post->post_type );
			}
			return $title;
		}

		private static function term_label( $term, $with_tax ) {
			$label = $term->name;
			if ( $with_tax ) {
				$tax    = get_taxonomy( $term->taxonomy );
				$label .= ' — ' . ( $tax ? $tax->labels->singular_name : $term->taxonomy );
			}
			return $label;
		}

		/**
		 * Dynamic CSS of a template for one loop item, scoped to that item.
		 *
		 * @param int    $template_id Template ID.
		 * @param string $item_class  Item class (without dot).
		 * @return string CSS.
		 */
		public static function item_dynamic_css( $template_id, $item_class ) {
			if ( ! class_exists( '\Elementor\Core\DynamicTags\Dynamic_CSS' ) ) {
				return '';
			}
			require_once __DIR__ . '/class-loop-dynamic-css.php';

			$post_css = \Elementor\Core\Files\CSS\Post::create( $template_id );
			$meta     = $post_css->get_meta();
			if ( empty( $meta['dynamic_elements_ids'] ) ) {
				return '';
			}

			$css = new TRAD_Loop_Dynamic_CSS( $template_id, $post_css, $item_class );
			return (string) $css->get_content();
		}
	}

	TRAD_Loop_Builder::init();
}
