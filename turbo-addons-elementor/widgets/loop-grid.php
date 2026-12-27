<?php
/**
 * Turbo Addons — Loop Grid widget.
 *
 * Repeats a "Loop Item" template for every post (or term) of a query, in a grid.
 * Feature set follows Elementor Pro's Loop Grid: template + alternate templates,
 * full query (post types, manual selection, current query, include/exclude,
 * date, order, offset, avoid duplicates, query ID), columns, masonry, equal
 * height, numbers / prev-next / load more / infinite scroll pagination (with
 * AJAX page loading) and a "nothing found" message.
 *
 * @package Turbo_Addons_Elementor
 * @since   1.9.7
 */

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Plugin;
use Elementor\Repeater;
use Elementor\Widget_Base;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TRAD_Loop_Grid extends Widget_Base {

	/**
	 * Templates whose CSS was already printed on this request.
	 *
	 * @var array<int,bool>
	 */
	private static $css_printed = [];

	/**
	 * Nesting depth (a card that contains another Loop Grid).
	 *
	 * @var int
	 */
	private static $depth = 0;

	public function get_name() {
		return 'trad-loop-grid';
	}

	public function get_title() {
		return esc_html__( 'Loop Grid', 'turbo-addons-elementor' );
	}

	public function get_icon() {
		return 'eicon-loop-builder trad-icon';
	}

	public function get_categories() {
		return [ 'turbo-addons' ];
	}

	public function get_keywords() {
		return [ 'loop', 'grid', 'posts', 'query', 'archive', 'listing', 'custom post type', 'cpt', 'products', 'template', 'turbo' ];
	}

	public function get_style_depends() {
		return [ 'trad-loop-grid' ];
	}

	public function get_script_depends() {
		return [ 'trad-loop-grid' ];
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/* ===================================================================== */
	/* Controls                                                              */
	/* ===================================================================== */

	protected function register_controls() {
		$this->register_layout_controls();
		$this->register_alternate_controls();
		$this->register_query_controls();
		$this->register_taxonomy_query_controls();
		$this->register_pagination_controls();
		$this->register_additional_controls();

		$this->register_style_layout_controls();
		$this->register_style_pagination_controls();
		$this->register_style_load_more_controls();
		$this->register_style_nothing_found_controls();
	}

	private function register_layout_controls() {
		$this->start_controls_section( 'section_layout', [ 'label' => esc_html__( 'Layout', 'turbo-addons-elementor' ) ] );

		$this->add_control(
			'source',
			[
				'label'   => esc_html__( 'Choose Template Type', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'post',
				'options' => [
					'post'     => esc_html__( 'Posts', 'turbo-addons-elementor' ),
					'taxonomy' => esc_html__( 'Taxonomy terms', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'template_id',
			[
				'label'       => esc_html__( 'Choose a Template', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'template',
				'label_block' => true,
				'placeholder' => esc_html__( 'Search Loop Item templates', 'turbo-addons-elementor' ),
				'description' => esc_html__( 'A Loop Item template is the card design repeated for every item.', 'turbo-addons-elementor' ),
			]
		);

		$this->add_control(
			'create_template',
			[
				'type'        => Controls_Manager::BUTTON,
				'text'        => esc_html__( 'Create a Template', 'turbo-addons-elementor' ),
				'event'       => 'trad:loopGrid:createTemplate',
				'button_type' => 'success',
				'show_label'  => false,
				'condition'   => [ 'template_id' => '' ],
			]
		);

		$this->add_control(
			'edit_template',
			[
				'type'        => Controls_Manager::BUTTON,
				'text'        => esc_html__( 'Edit Template', 'turbo-addons-elementor' ),
				'event'       => 'trad:loopGrid:editTemplate',
				'button_type' => 'default',
				'show_label'  => false,
				'condition'   => [ 'template_id!' => '' ],
			]
		);

		$this->add_responsive_control(
			'columns',
			[
				'label'          => esc_html__( 'Columns', 'turbo-addons-elementor' ),
				'type'           => Controls_Manager::NUMBER,
				'min'            => 1,
				'max'            => 12,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'separator'      => 'before',
				'selectors'      => [
					'{{WRAPPER}} .trad-loop-grid' => '--trad-lg-columns: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'posts_per_page',
			[
				'label'     => esc_html__( 'Items Per Page', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 100,
				'default'   => 6,
				'condition' => [ 'post_type!' => 'current_query' ],
			]
		);

		$this->add_control(
			'masonry',
			[
				'label'        => esc_html__( 'Masonry', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Cards keep their own height and stack without gaps.', 'turbo-addons-elementor' ),
			]
		);

		$this->add_control(
			'equal_height',
			[
				'label'        => esc_html__( 'Equal Height', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => [ 'masonry!' => 'yes' ],
				'prefix_class' => 'trad-loop-grid-equal-',
			]
		);

		$this->end_controls_section();
	}

	private function register_alternate_controls() {
		$this->start_controls_section(
			'section_alternate',
			[
				'label'     => esc_html__( 'Alternate Templates', 'turbo-addons-elementor' ),
				'condition' => [ 'template_id!' => '' ],
			]
		);

		$this->add_control(
			'alternate_template',
			[
				'label'        => esc_html__( 'Apply an Alternate Template', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			]
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'template_id',
			[
				'label'       => esc_html__( 'Choose a Template', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'template',
				'label_block' => true,
			]
		);

		$repeater->add_control(
			'static_item',
			[
				'label'        => esc_html__( 'Static Item', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Shows this template as an extra card (an ad, a banner...) instead of using it for a post.', 'turbo-addons-elementor' ),
			]
		);

		$repeater->add_control(
			'position',
			[
				'label'       => esc_html__( 'Position in Grid', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'default'     => 2,
				'description' => esc_html__( 'Item number in the grid. Repeats every N items unless "Apply Once" is on.', 'turbo-addons-elementor' ),
			]
		);

		$repeater->add_control(
			'apply_once',
			[
				'label'        => esc_html__( 'Apply Once', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$repeater->add_control(
			'column_span',
			[
				'label'       => esc_html__( 'Column Span', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => [
					''  => esc_html__( 'Default (1)', 'turbo-addons-elementor' ),
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				],
				'description' => esc_html__( 'How many columns this card covers. Not used with masonry.', 'turbo-addons-elementor' ),
			]
		);

		$this->add_control(
			'alternate_templates',
			[
				'label'       => esc_html__( 'Templates', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => [ [ 'position' => 2, 'apply_once' => 'yes' ] ],
				'title_field' => '{{{ static_item === "yes" ? "' . esc_js( __( 'Static', 'turbo-addons-elementor' ) ) . '" : "' . esc_js( __( 'Template', 'turbo-addons-elementor' ) ) . '" }}} — ' . esc_js( __( 'position', 'turbo-addons-elementor' ) ) . ' {{{ position }}}{{{ apply_once === "yes" ? "" : "+" }}}',
				'condition'   => [ 'alternate_template' => 'yes' ],
			]
		);

		$this->end_controls_section();
	}

	private function register_query_controls() {
		$this->start_controls_section(
			'section_query',
			[
				'label'     => esc_html__( 'Query', 'turbo-addons-elementor' ),
				'condition' => [ 'source' => 'post' ],
			]
		);

		$post_types = TRAD_Loop_Builder::get_post_types();

		$this->add_control(
			'post_type',
			[
				'label'   => esc_html__( 'Source', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'post',
				'options' => $post_types + [
					'by_id'         => esc_html__( 'Manual Selection', 'turbo-addons-elementor' ),
					'current_query' => esc_html__( 'Current Query', 'turbo-addons-elementor' ),
					'related'       => esc_html__( 'Related', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'related_taxonomies',
			[
				'label'       => esc_html__( 'Related By', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => [ 'category', 'post_tag' ],
				'options'     => TRAD_Loop_Builder::get_taxonomies(),
				'description' => esc_html__( 'Shows posts that share a term with the post being viewed. Use it on single post templates or below an article.', 'turbo-addons-elementor' ),
				'condition'   => [ 'post_type' => 'related' ],
			]
		);

		$this->add_control(
			'related_fallback',
			[
				'label'     => esc_html__( 'Fallback', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'recent',
				'options'   => [
					'none'   => esc_html__( 'None', 'turbo-addons-elementor' ),
					'recent' => esc_html__( 'Recent posts', 'turbo-addons-elementor' ),
				],
				'description' => esc_html__( 'What to show when nothing is related.', 'turbo-addons-elementor' ),
				'condition' => [ 'post_type' => 'related' ],
			]
		);

		$this->add_control(
			'current_query_note',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Shows the posts of the page being viewed: an archive, a category, search results... Use it in an archive template. In the editor it previews your latest posts.', 'turbo-addons-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
				'condition'       => [ 'post_type' => 'current_query' ],
			]
		);

		$this->add_control(
			'posts_ids',
			[
				'label'       => esc_html__( 'Search & Select', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'post',
				'multiple'    => true,
				'label_block' => true,
				'condition'   => [ 'post_type' => 'by_id' ],
			]
		);

		$this->start_controls_tabs( 'query_tabs', [ 'condition' => [ 'post_type!' => [ 'current_query', 'by_id', 'related' ] ] ] );

		// Include.
		$this->start_controls_tab( 'tab_include', [ 'label' => esc_html__( 'Include', 'turbo-addons-elementor' ) ] );

		$this->add_control(
			'include',
			[
				'label'       => esc_html__( 'Include By', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => [
					'terms'   => esc_html__( 'Term', 'turbo-addons-elementor' ),
					'authors' => esc_html__( 'Author', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'include_term_ids',
			[
				'label'       => esc_html__( 'Term', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'term',
				'multiple'    => true,
				'label_block' => true,
				'description' => esc_html__( 'Terms of the same taxonomy match any; different taxonomies must all match.', 'turbo-addons-elementor' ),
				'condition'   => [ 'include' => 'terms' ],
			]
		);

		$this->add_control(
			'include_authors',
			[
				'label'       => esc_html__( 'Author', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'author',
				'multiple'    => true,
				'label_block' => true,
				'condition'   => [ 'include' => 'authors' ],
			]
		);

		$this->end_controls_tab();

		// Exclude.
		$this->start_controls_tab( 'tab_exclude', [ 'label' => esc_html__( 'Exclude', 'turbo-addons-elementor' ) ] );

		$this->add_control(
			'exclude',
			[
				'label'       => esc_html__( 'Exclude By', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => [
					'current_post'     => esc_html__( 'Current Post', 'turbo-addons-elementor' ),
					'manual_selection' => esc_html__( 'Manual Selection', 'turbo-addons-elementor' ),
					'terms'            => esc_html__( 'Term', 'turbo-addons-elementor' ),
					'authors'          => esc_html__( 'Author', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'exclude_ids',
			[
				'label'       => esc_html__( 'Search & Select', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'post',
				'post_type_control' => 'post_type',
				'multiple'    => true,
				'label_block' => true,
				'condition'   => [ 'exclude' => 'manual_selection' ],
			]
		);

		$this->add_control(
			'exclude_term_ids',
			[
				'label'       => esc_html__( 'Term', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'term',
				'multiple'    => true,
				'label_block' => true,
				'condition'   => [ 'exclude' => 'terms' ],
			]
		);

		$this->add_control(
			'exclude_authors',
			[
				'label'       => esc_html__( 'Author', 'turbo-addons-elementor' ),
				'type'        => 'trad-query',
				'object'      => 'author',
				'multiple'    => true,
				'label_block' => true,
				'condition'   => [ 'exclude' => 'authors' ],
			]
		);

		$this->add_control(
			'avoid_duplicates',
			[
				'label'        => esc_html__( 'Avoid Duplicates', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Skips posts already shown by a Loop Grid above this one on the page.', 'turbo-addons-elementor' ),
			]
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_control(
			'date_range',
			[
				'label'     => esc_html__( 'Date', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'anytime',
				'separator' => 'before',
				'options'   => [
					'anytime' => esc_html__( 'All', 'turbo-addons-elementor' ),
					'today'   => esc_html__( 'Past Day', 'turbo-addons-elementor' ),
					'week'    => esc_html__( 'Past Week', 'turbo-addons-elementor' ),
					'month'   => esc_html__( 'Past Month', 'turbo-addons-elementor' ),
					'quarter' => esc_html__( 'Past Quarter', 'turbo-addons-elementor' ),
					'year'    => esc_html__( 'Past Year', 'turbo-addons-elementor' ),
					'exact'   => esc_html__( 'Custom', 'turbo-addons-elementor' ),
				],
				'condition' => [ 'post_type!' => [ 'current_query', 'by_id' ] ],
			]
		);

		$this->add_control(
			'date_after',
			[
				'label'          => esc_html__( 'After', 'turbo-addons-elementor' ),
				'type'           => Controls_Manager::DATE_TIME,
				'picker_options' => [ 'enableTime' => false ],
				'condition'      => [ 'date_range' => 'exact', 'post_type!' => [ 'current_query', 'by_id' ] ],
			]
		);

		$this->add_control(
			'date_before',
			[
				'label'          => esc_html__( 'Before', 'turbo-addons-elementor' ),
				'type'           => Controls_Manager::DATE_TIME,
				'picker_options' => [ 'enableTime' => false ],
				'condition'      => [ 'date_range' => 'exact', 'post_type!' => [ 'current_query', 'by_id' ] ],
			]
		);

		$this->add_control(
			'orderby',
			[
				'label'     => esc_html__( 'Order By', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'date',
				'options'   => [
					'date'          => esc_html__( 'Date', 'turbo-addons-elementor' ),
					'title'         => esc_html__( 'Title', 'turbo-addons-elementor' ),
					'modified'      => esc_html__( 'Last Modified', 'turbo-addons-elementor' ),
					'menu_order'    => esc_html__( 'Menu Order', 'turbo-addons-elementor' ),
					'comment_count' => esc_html__( 'Comment Count', 'turbo-addons-elementor' ),
					'ID'            => esc_html__( 'ID', 'turbo-addons-elementor' ),
					'post__in'      => esc_html__( 'Manual Selection Order', 'turbo-addons-elementor' ),
					'rand'          => esc_html__( 'Random', 'turbo-addons-elementor' ),
				],
				'condition' => [ 'post_type!' => 'current_query' ],
			]
		);

		$this->add_control(
			'order',
			[
				'label'     => esc_html__( 'Order', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'desc',
				'options'   => [
					'asc'  => esc_html__( 'ASC', 'turbo-addons-elementor' ),
					'desc' => esc_html__( 'DESC', 'turbo-addons-elementor' ),
				],
				'condition' => [ 'post_type!' => 'current_query', 'orderby!' => [ 'rand', 'post__in' ] ],
			]
		);

		$this->add_control(
			'ignore_sticky_posts',
			[
				'label'        => esc_html__( 'Ignore Sticky Posts', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Sticky posts only move to the top on the "Posts" source.', 'turbo-addons-elementor' ),
				'condition'    => [ 'post_type' => 'post' ],
			]
		);

		$this->add_control(
			'offset',
			[
				'label'       => esc_html__( 'Offset', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => 0,
				'description' => esc_html__( 'Skip this many posts at the start.', 'turbo-addons-elementor' ),
				'condition'   => [ 'post_type!' => [ 'current_query', 'by_id' ] ],
			]
		);

		$this->add_control(
			'query_id',
			[
				'label'       => esc_html__( 'Query ID', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'separator'   => 'before',
				'description' => esc_html__( 'For developers: runs the elementor/query/{ID} action (and trad/loop_grid/query/{ID}) so you can change the query in code.', 'turbo-addons-elementor' ),
				'condition'   => [ 'post_type!' => 'current_query' ],
			]
		);

		$this->end_controls_section();
	}

	private function register_taxonomy_query_controls() {
		$this->start_controls_section(
			'section_query_taxonomy',
			[
				'label'     => esc_html__( 'Query', 'turbo-addons-elementor' ),
				'condition' => [ 'source' => 'taxonomy' ],
			]
		);

		$this->add_control(
			'taxonomy',
			[
				'label'   => esc_html__( 'Taxonomy', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'category',
				'options' => TRAD_Loop_Builder::get_taxonomies(),
			]
		);

		$this->add_control(
			'term_include',
			[
				'label'            => esc_html__( 'Include Terms', 'turbo-addons-elementor' ),
				'type'             => 'trad-query',
				'object'           => 'term',
				'taxonomy_control' => 'taxonomy',
				'multiple'         => true,
				'label_block'      => true,
				'placeholder'      => esc_html__( 'All', 'turbo-addons-elementor' ),
			]
		);

		$this->add_control(
			'term_exclude',
			[
				'label'            => esc_html__( 'Exclude Terms', 'turbo-addons-elementor' ),
				'type'             => 'trad-query',
				'object'           => 'term',
				'taxonomy_control' => 'taxonomy',
				'multiple'         => true,
				'label_block'      => true,
			]
		);

		$this->add_control(
			'term_parent',
			[
				'label'   => esc_html__( 'Show', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'all',
				'options' => [
					'all'     => esc_html__( 'All terms', 'turbo-addons-elementor' ),
					'top'     => esc_html__( 'Top level only', 'turbo-addons-elementor' ),
					'current' => esc_html__( 'Children of the current term', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'term_hide_empty',
			[
				'label'        => esc_html__( 'Hide Empty', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'term_orderby',
			[
				'label'   => esc_html__( 'Order By', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'name',
				'options' => [
					'name'       => esc_html__( 'Name', 'turbo-addons-elementor' ),
					'count'      => esc_html__( 'Post Count', 'turbo-addons-elementor' ),
					'slug'       => esc_html__( 'Slug', 'turbo-addons-elementor' ),
					'term_order' => esc_html__( 'Term Order', 'turbo-addons-elementor' ),
					'term_id'    => esc_html__( 'ID', 'turbo-addons-elementor' ),
					'include'    => esc_html__( 'Manual Selection Order', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'term_order',
			[
				'label'   => esc_html__( 'Order', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'asc',
				'options' => [
					'asc'  => esc_html__( 'ASC', 'turbo-addons-elementor' ),
					'desc' => esc_html__( 'DESC', 'turbo-addons-elementor' ),
				],
			]
		);

		$this->add_control(
			'term_number',
			[
				'label'       => esc_html__( 'Number of Terms', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => 0,
				'description' => esc_html__( '0 shows all.', 'turbo-addons-elementor' ),
			]
		);

		$this->end_controls_section();
	}

	private function register_pagination_controls() {
		$this->start_controls_section(
			'section_pagination',
			[
				'label'     => esc_html__( 'Pagination', 'turbo-addons-elementor' ),
				'condition' => [ 'source' => 'post' ],
			]
		);

		$this->add_control(
			'pagination_type',
			[
				'label'   => esc_html__( 'Pagination', 'turbo-addons-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => [
					''                          => esc_html__( 'None', 'turbo-addons-elementor' ),
					'numbers'                   => esc_html__( 'Numbers', 'turbo-addons-elementor' ),
					'prev_next'                 => esc_html__( 'Previous/Next', 'turbo-addons-elementor' ),
					'numbers_and_prev_next'     => esc_html__( 'Numbers + Previous/Next', 'turbo-addons-elementor' ),
					'load_more_on_click'        => esc_html__( 'Load on Click', 'turbo-addons-elementor' ),
					'load_more_infinite_scroll' => esc_html__( 'Infinite Scroll', 'turbo-addons-elementor' ),
				],
			]
		);

		$numbered = [ 'numbers', 'prev_next', 'numbers_and_prev_next' ];

		$this->add_control(
			'pagination_page_limit',
			[
				'label'     => esc_html__( 'Page Limit', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'default'   => 5,
				'description' => esc_html__( '0 means no limit.', 'turbo-addons-elementor' ),
				'condition' => [ 'pagination_type!' => '' ],
			]
		);

		$this->add_control(
			'pagination_numbers_shorten',
			[
				'label'        => esc_html__( 'Shorten', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => [ 'pagination_type' => [ 'numbers', 'numbers_and_prev_next' ] ],
			]
		);

		$this->add_control(
			'pagination_prev_label',
			[
				'label'     => esc_html__( 'Previous Label', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( '« Previous', 'turbo-addons-elementor' ),
				'condition' => [ 'pagination_type' => [ 'prev_next', 'numbers_and_prev_next' ] ],
			]
		);

		$this->add_control(
			'pagination_next_label',
			[
				'label'     => esc_html__( 'Next Label', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Next »', 'turbo-addons-elementor' ),
				'condition' => [ 'pagination_type' => [ 'prev_next', 'numbers_and_prev_next' ] ],
			]
		);

		$this->add_responsive_control(
			'pagination_align',
			[
				'label'     => esc_html__( 'Alignment', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => [
					'flex-start' => [ 'title' => esc_html__( 'Left', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-left' ],
					'center'     => [ 'title' => esc_html__( 'Center', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-center' ],
					'flex-end'   => [ 'title' => esc_html__( 'Right', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-right' ],
				],
				'default'   => 'center',
				'selectors' => [
					'{{WRAPPER}} .trad-loop-grid__pagination, {{WRAPPER}} .trad-loop-grid__load-more-wrap' => 'justify-content: {{VALUE}};',
				],
				'condition' => [ 'pagination_type!' => [ '', 'load_more_infinite_scroll' ] ],
			]
		);

		$this->add_control(
			'pagination_load_type',
			[
				'label'     => esc_html__( 'Load Type', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'page_reload',
				'options'   => [
					'page_reload' => esc_html__( 'Page Reload', 'turbo-addons-elementor' ),
					'ajax'        => esc_html__( 'AJAX (no reload)', 'turbo-addons-elementor' ),
				],
				'condition' => [ 'pagination_type' => $numbered ],
			]
		);

		$this->add_control(
			'auto_scroll',
			[
				'label'        => esc_html__( 'Autoscroll', 'turbo-addons-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Scrolls back to the top of the grid after a new page loads.', 'turbo-addons-elementor' ),
				'condition'    => [ 'pagination_type' => $numbered, 'pagination_load_type' => 'ajax' ],
			]
		);

		$this->add_control(
			'auto_scroll_offset',
			[
				'label'     => esc_html__( 'Autoscroll Offset', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 0,
				'description' => esc_html__( 'Space for a sticky header (px).', 'turbo-addons-elementor' ),
				'condition' => [ 'pagination_type' => $numbered, 'pagination_load_type' => 'ajax', 'auto_scroll' => 'yes' ],
			]
		);

		$this->add_control(
			'load_more_text',
			[
				'label'     => esc_html__( 'Button Text', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Load More', 'turbo-addons-elementor' ),
				'separator' => 'before',
				'condition' => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->add_control(
			'load_more_no_more',
			[
				'label'     => esc_html__( 'No More Items Message', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'You have seen everything.', 'turbo-addons-elementor' ),
				'condition' => [ 'pagination_type' => [ 'load_more_on_click', 'load_more_infinite_scroll' ] ],
			]
		);

		$this->end_controls_section();
	}

	private function register_additional_controls() {
		$this->start_controls_section( 'section_additional', [ 'label' => esc_html__( 'Additional Options', 'turbo-addons-elementor' ) ] );

		$this->add_control(
			'nothing_found_message',
			[
				'label'       => esc_html__( 'Nothing Found Message', 'turbo-addons-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'Nothing to show here yet.', 'turbo-addons-elementor' ),
				'description' => esc_html__( 'Shown when the query has no results. Leave empty to hide the widget.', 'turbo-addons-elementor' ),
			]
		);

		$this->end_controls_section();
	}

	private function register_style_layout_controls() {
		$this->start_controls_section( 'section_style_layout', [ 'label' => esc_html__( 'Layout', 'turbo-addons-elementor' ), 'tab' => Controls_Manager::TAB_STYLE ] );

		$this->add_responsive_control(
			'column_gap',
			[
				'label'      => esc_html__( 'Gap Between Columns', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 20 ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid' => '--trad-lg-column-gap: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'row_gap',
			[
				'label'      => esc_html__( 'Gap Between Rows', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 100 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 20 ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid' => '--trad-lg-row-gap: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'items_vertical_align',
			[
				'label'     => esc_html__( 'Vertical Align', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => [
					'start'   => [ 'title' => esc_html__( 'Top', 'turbo-addons-elementor' ), 'icon' => 'eicon-v-align-top' ],
					'center'  => [ 'title' => esc_html__( 'Middle', 'turbo-addons-elementor' ), 'icon' => 'eicon-v-align-middle' ],
					'end'     => [ 'title' => esc_html__( 'Bottom', 'turbo-addons-elementor' ), 'icon' => 'eicon-v-align-bottom' ],
				],
				'selectors' => [ '{{WRAPPER}} .trad-loop-grid__items' => 'align-items: {{VALUE}};' ],
				'condition' => [ 'masonry!' => 'yes', 'equal_height!' => 'yes' ],
			]
		);

		$this->end_controls_section();
	}

	private function register_style_pagination_controls() {
		$this->start_controls_section(
			'section_style_pagination',
			[
				'label'     => esc_html__( 'Pagination', 'turbo-addons-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => [ 'source' => 'post', 'pagination_type' => [ 'numbers', 'prev_next', 'numbers_and_prev_next' ] ],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'pagination_typography',
				'selector' => '{{WRAPPER}} .trad-loop-grid__pagination .page-numbers',
			]
		);

		$this->add_responsive_control(
			'pagination_spacing_top',
			[
				'label'      => esc_html__( 'Space From Grid', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 120 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 32 ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__pagination' => 'margin-top: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'pagination_gap',
			[
				'label'      => esc_html__( 'Gap Between Items', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 40 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 8 ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__pagination' => 'gap: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'pagination_padding',
			[
				'label'      => esc_html__( 'Padding', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em' ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__pagination .page-numbers' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
			]
		);

		$this->add_control(
			'pagination_radius',
			[
				'label'      => esc_html__( 'Border Radius', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 50 ] ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__pagination .page-numbers' => 'border-radius: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->start_controls_tabs( 'pagination_colors' );

		foreach ( [
			'normal' => [ esc_html__( 'Normal', 'turbo-addons-elementor' ), '.page-numbers:not(.current):not(.dots)' ],
			'hover'  => [ esc_html__( 'Hover', 'turbo-addons-elementor' ), 'a.page-numbers:hover' ],
			'active' => [ esc_html__( 'Active', 'turbo-addons-elementor' ), '.page-numbers.current' ],
		] as $state => $info ) {
			$this->start_controls_tab( 'pagination_tab_' . $state, [ 'label' => $info[0] ] );
			$this->add_control(
				'pagination_color_' . $state,
				[
					'label'     => esc_html__( 'Text Color', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__pagination ' . $info[1] => 'color: {{VALUE}};' ],
				]
			);
			$this->add_control(
				'pagination_bg_' . $state,
				[
					'label'     => esc_html__( 'Background', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__pagination ' . $info[1] => 'background-color: {{VALUE}};' ],
				]
			);
			$this->add_control(
				'pagination_border_color_' . $state,
				[
					'label'     => esc_html__( 'Border Color', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__pagination ' . $info[1] => 'border-color: {{VALUE}};' ],
				]
			);
			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	private function register_style_load_more_controls() {
		$this->start_controls_section(
			'section_style_load_more',
			[
				'label'     => esc_html__( 'Load More', 'turbo-addons-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => [ 'source' => 'post', 'pagination_type' => [ 'load_more_on_click', 'load_more_infinite_scroll' ] ],
			]
		);

		$this->add_responsive_control(
			'load_more_spacing',
			[
				'label'      => esc_html__( 'Space From Grid', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 120 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 32 ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__load-more-wrap' => 'margin-top: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'      => 'load_more_typography',
				'selector'  => '{{WRAPPER}} .trad-loop-grid__load-more',
				'condition' => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->add_responsive_control(
			'load_more_padding',
			[
				'label'      => esc_html__( 'Padding', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em' ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__load-more' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
				'condition'  => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->start_controls_tabs( 'load_more_colors', [ 'condition' => [ 'pagination_type' => 'load_more_on_click' ] ] );
		foreach ( [ 'normal' => [ esc_html__( 'Normal', 'turbo-addons-elementor' ), '' ], 'hover' => [ esc_html__( 'Hover', 'turbo-addons-elementor' ), ':hover' ] ] as $state => $info ) {
			$this->start_controls_tab( 'load_more_tab_' . $state, [ 'label' => $info[0] ] );
			$this->add_control(
				'load_more_color_' . $state,
				[
					'label'     => esc_html__( 'Text Color', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__load-more' . $info[1] => 'color: {{VALUE}};' ],
				]
			);
			$this->add_control(
				'load_more_bg_' . $state,
				[
					'label'     => esc_html__( 'Background', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__load-more' . $info[1] => 'background-color: {{VALUE}};' ],
				]
			);
			$this->add_control(
				'load_more_border_color_' . $state,
				[
					'label'     => esc_html__( 'Border Color', 'turbo-addons-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [ '{{WRAPPER}} .trad-loop-grid__load-more' . $info[1] => 'border-color: {{VALUE}};' ],
				]
			);
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'      => 'load_more_border',
				'selector'  => '{{WRAPPER}} .trad-loop-grid__load-more',
				'separator' => 'before',
				'condition' => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->add_control(
			'load_more_radius',
			[
				'label'      => esc_html__( 'Border Radius', 'turbo-addons-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [ '{{WRAPPER}} .trad-loop-grid__load-more' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
				'condition'  => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'      => 'load_more_shadow',
				'selector'  => '{{WRAPPER}} .trad-loop-grid__load-more',
				'condition' => [ 'pagination_type' => 'load_more_on_click' ],
			]
		);

		$this->add_control(
			'load_more_spinner_color',
			[
				'label'     => esc_html__( 'Loading Spinner Color', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'separator' => 'before',
				'selectors' => [ '{{WRAPPER}} .trad-loop-grid' => '--trad-lg-spinner: {{VALUE}};' ],
			]
		);

		$this->add_control(
			'load_more_message_color',
			[
				'label'     => esc_html__( 'Message Color', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .trad-loop-grid__no-more' => 'color: {{VALUE}};' ],
			]
		);

		$this->end_controls_section();
	}

	private function register_style_nothing_found_controls() {
		$this->start_controls_section(
			'section_style_nothing_found',
			[
				'label' => esc_html__( 'Nothing Found Message', 'turbo-addons-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'nothing_found_typography',
				'selector' => '{{WRAPPER}} .trad-loop-grid__nothing-found',
			]
		);

		$this->add_control(
			'nothing_found_color',
			[
				'label'     => esc_html__( 'Color', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .trad-loop-grid__nothing-found' => 'color: {{VALUE}};' ],
			]
		);

		$this->add_responsive_control(
			'nothing_found_align',
			[
				'label'     => esc_html__( 'Alignment', 'turbo-addons-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => [
					'left'   => [ 'title' => esc_html__( 'Left', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-left' ],
					'center' => [ 'title' => esc_html__( 'Center', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-center' ],
					'right'  => [ 'title' => esc_html__( 'Right', 'turbo-addons-elementor' ), 'icon' => 'eicon-text-align-right' ],
				],
				'selectors' => [ '{{WRAPPER}} .trad-loop-grid__nothing-found' => 'text-align: {{VALUE}};' ],
			]
		);

		$this->end_controls_section();
	}

	/* ===================================================================== */
	/* Query                                                                 */
	/* ===================================================================== */

	private function is_editor() {
		return Plugin::$instance->editor->is_edit_mode() || ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'elementor_ajax' === $_REQUEST['action'] ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Query string key that holds this widget's page number.
	 */
	private function get_page_param() {
		return 'trad-lg-' . $this->get_id();
	}

	/**
	 * The post being viewed (or edited in the editor).
	 */
	private function get_viewed_post_id() {
		if ( $this->is_editor() ) {
			$doc = Plugin::$instance->documents->get_current();
			return $doc ? (int) $doc->get_main_id() : 0;
		}
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	private function uses_current_query( $settings ) {
		return 'current_query' === $settings['post_type'];
	}

	private function get_current_page( $settings ) {
		if ( $this->uses_current_query( $settings ) && ! $this->is_editor() ) {
			return max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		}
		$param = $this->get_page_param();
		return isset( $_GET[ $param ] ) ? max( 1, absint( $_GET[ $param ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Group term IDs by taxonomy for a tax_query.
	 *
	 * @param array  $term_ids Term IDs.
	 * @param string $operator IN | NOT IN.
	 * @return array
	 */
	private function terms_tax_query( $term_ids, $operator ) {
		$by_tax = [];
		foreach ( array_filter( array_map( 'absint', (array) $term_ids ) ) as $term_id ) {
			$term = get_term( $term_id );
			if ( $term instanceof \WP_Term ) {
				$by_tax[ $term->taxonomy ][] = $term_id;
			}
		}
		$query = [];
		foreach ( $by_tax as $taxonomy => $ids ) {
			$query[] = [
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $ids,
				'operator'         => $operator,
				'include_children' => 'IN' === $operator,
			];
		}
		return $query;
	}

	/**
	 * Build the WP_Query for the "Posts" source.
	 *
	 * @param array $settings Settings.
	 * @param int   $paged    Page number.
	 * @return \WP_Query
	 */
	public function build_query( $settings, $paged ) {
		if ( $this->uses_current_query( $settings ) ) {
			global $wp_query;
			$main = $wp_query;
			if ( ! $this->is_editor() && $main instanceof \WP_Query && ! $main->is_singular() ) {
				return $main;
			}
			// In the editor (or on a single page) preview the latest posts.
			return new \WP_Query( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => (int) get_option( 'posts_per_page', 10 ), 'paged' => $paged, 'ignore_sticky_posts' => true ] );
		}

		$per_page = max( 1, (int) $settings['posts_per_page'] );
		$post_type = $settings['post_type'];

		$args = [
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $paged,
			'orderby'             => $settings['orderby'] ? $settings['orderby'] : 'date',
			'order'               => 'asc' === $settings['order'] ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => ! ( 'post' === $post_type && 'yes' !== $settings['ignore_sticky_posts'] ),
			'suppress_filters'    => false,
		];

		$not_in    = [];
		$tax_query = [];
		$offset    = 0;

		if ( 'by_id' === $post_type ) {
			$ids                = array_filter( array_map( 'absint', (array) $settings['posts_ids'] ) );
			$args['post_type']  = array_keys( TRAD_Loop_Builder::get_post_types() );
			$args['post__in']   = $ids ? $ids : [ 0 ];
		} elseif ( 'related' === $post_type ) {
			$current           = $this->get_viewed_post_id();
			$current_type      = $current ? get_post_type( $current ) : '';
			$args['post_type'] = ( $current_type && 'page' !== $current_type && is_post_type_viewable( $current_type ) ) ? $current_type : 'post';
			$related           = [];
			foreach ( (array) $settings['related_taxonomies'] as $taxonomy ) {
				$terms = $current ? wp_get_post_terms( $current, sanitize_key( $taxonomy ), [ 'fields' => 'ids' ] ) : [];
				if ( ! is_wp_error( $terms ) && $terms ) {
					$related[] = [ 'taxonomy' => sanitize_key( $taxonomy ), 'field' => 'term_id', 'terms' => $terms ];
				}
			}
			if ( $current ) {
				$not_in[] = $current;
			}
			if ( $related ) {
				$args['tax_query'] = array_merge( [ 'relation' => 'OR' ], $related ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			} elseif ( 'recent' !== $settings['related_fallback'] ) {
				$args['post__in'] = [ 0 ];
			}
		} else {
			// Only the public post types offered in the panel.
			$args['post_type'] = array_key_exists( $post_type, TRAD_Loop_Builder::get_post_types() ) ? $post_type : 'post';

			$include = (array) $settings['include'];
			if ( in_array( 'terms', $include, true ) && ! empty( $settings['include_term_ids'] ) ) {
				$tax_query = array_merge( $tax_query, $this->terms_tax_query( $settings['include_term_ids'], 'IN' ) );
			}
			if ( in_array( 'authors', $include, true ) && ! empty( $settings['include_authors'] ) ) {
				$args['author__in'] = array_map( 'absint', (array) $settings['include_authors'] );
			}

			$exclude = (array) $settings['exclude'];
			if ( in_array( 'current_post', $exclude, true ) ) {
				$current = $this->get_viewed_post_id();
				if ( $current ) {
					$not_in[] = $current;
				}
			}
			if ( in_array( 'manual_selection', $exclude, true ) && ! empty( $settings['exclude_ids'] ) ) {
				$not_in = array_merge( $not_in, array_map( 'absint', (array) $settings['exclude_ids'] ) );
			}
			if ( in_array( 'terms', $exclude, true ) && ! empty( $settings['exclude_term_ids'] ) ) {
				$tax_query = array_merge( $tax_query, $this->terms_tax_query( $settings['exclude_term_ids'], 'NOT IN' ) );
			}
			if ( in_array( 'authors', $exclude, true ) && ! empty( $settings['exclude_authors'] ) ) {
				$args['author__not_in'] = array_map( 'absint', (array) $settings['exclude_authors'] );
			}
			if ( 'yes' === $settings['avoid_duplicates'] && TRAD_Loop_Builder::$displayed_ids ) {
				$not_in = array_merge( $not_in, TRAD_Loop_Builder::$displayed_ids );
			}

			// Date.
			$range = $settings['date_range'];
			if ( $range && 'anytime' !== $range ) {
				if ( 'exact' === $range ) {
					$date = [ 'inclusive' => true ];
					if ( ! empty( $settings['date_after'] ) ) {
						$date['after'] = $settings['date_after'];
					}
					if ( ! empty( $settings['date_before'] ) ) {
						$date['before'] = $settings['date_before'];
					}
					if ( count( $date ) > 1 ) {
						$args['date_query'] = [ $date ];
					}
				} else {
					$map = [ 'today' => '-1 day', 'week' => '-1 week', 'month' => '-1 month', 'quarter' => '-3 month', 'year' => '-1 year' ];
					$args['date_query'] = [ [ 'after' => $map[ $range ] ?? '-1 year', 'inclusive' => true ] ];
				}
			}

			// Offset that still paginates correctly.
			$offset = max( 0, (int) $settings['offset'] );
			if ( $offset ) {
				$args['offset'] = $offset + ( $paged - 1 ) * $per_page;
			}

			// WooCommerce: respect catalog visibility.
			if ( 'product' === $post_type && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
				$vis     = wc_get_product_visibility_term_ids();
				$exclude_vis = [ $vis['exclude-from-catalog'] ?? 0 ];
				if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
					$exclude_vis[] = $vis['outofstock'] ?? 0;
				}
				$tax_query[] = [ 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => array_filter( $exclude_vis ), 'operator' => 'NOT IN' ];
			}
		}

		if ( $not_in ) {
			$args['post__not_in'] = array_values( array_unique( array_filter( $not_in ) ) );
		}
		if ( $tax_query ) {
			$args['tax_query'] = array_merge( [ 'relation' => 'AND' ], $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		// Related: nothing shared and the fallback is "recent" -> query again without terms.
		if ( 'related' === $post_type && ! empty( $args['tax_query'] ) && 'recent' === $settings['related_fallback'] ) {
			$probe = new \WP_Query( array_merge( $args, [ 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ] ) );
			if ( ! $probe->posts ) {
				unset( $args['tax_query'] );
			}
		}
		if ( 'post__in' === $args['orderby'] && empty( $args['post__in'] ) ) {
			$args['orderby'] = 'date';
		}

		$query_id = isset( $settings['query_id'] ) ? sanitize_key( $settings['query_id'] ) : '';
		$widget   = $this;
		$hook     = null;

		if ( $query_id ) {
			$hook = function ( $query ) use ( $query_id, $widget ) {
				do_action( 'elementor/query/' . $query_id, $query, $widget );
				do_action( 'trad/loop_grid/query/' . $query_id, $query, $widget );
			};
			add_action( 'pre_get_posts', $hook );
		}

		/**
		 * Filter the Loop Grid query arguments.
		 *
		 * @param array          $args     WP_Query arguments.
		 * @param array          $settings Widget settings.
		 * @param TRAD_Loop_Grid $widget   Widget.
		 */
		$args  = apply_filters( 'trad/loop_grid/query_args', $args, $settings, $this );
		$query = new \WP_Query( $args );

		if ( $hook ) {
			remove_action( 'pre_get_posts', $hook );
		}

		if ( $offset ) {
			$query->found_posts   = max( 0, $query->found_posts - $offset );
			$query->max_num_pages = (int) ceil( $query->found_posts / $per_page );
		}

		return $query;
	}

	/**
	 * Terms for the "Taxonomy" source.
	 *
	 * @param array $settings Settings.
	 * @return \WP_Term[]
	 */
	public function get_terms( $settings ) {
		$taxonomy = $settings['taxonomy'] ? sanitize_key( $settings['taxonomy'] ) : 'category';
		$args     = [
			'taxonomy'   => $taxonomy,
			'hide_empty' => 'yes' === $settings['term_hide_empty'],
			'orderby'    => $settings['term_orderby'] ? $settings['term_orderby'] : 'name',
			'order'      => 'desc' === $settings['term_order'] ? 'DESC' : 'ASC',
			'number'     => max( 0, (int) $settings['term_number'] ),
		];

		if ( ! empty( $settings['term_include'] ) ) {
			$args['include'] = array_map( 'absint', (array) $settings['term_include'] );
		} elseif ( 'include' === $args['orderby'] ) {
			$args['orderby'] = 'name';
		}
		if ( ! empty( $settings['term_exclude'] ) ) {
			$args['exclude'] = array_map( 'absint', (array) $settings['term_exclude'] );
		}
		if ( 'top' === $settings['term_parent'] ) {
			$args['parent'] = 0;
		} elseif ( 'current' === $settings['term_parent'] ) {
			$queried        = get_queried_object();
			$args['parent'] = ( $queried instanceof \WP_Term && $queried->taxonomy === $taxonomy ) ? $queried->term_id : 0;
		}

		$args  = apply_filters( 'trad/loop_grid/terms_args', $args, $settings, $this );
		$terms = get_terms( $args );

		return is_wp_error( $terms ) ? [] : $terms;
	}

	/* ===================================================================== */
	/* Render                                                                */
	/* ===================================================================== */

	/**
	 * Alternate template rules, cleaned up.
	 *
	 * @param array $settings Settings.
	 * @return array<int, array{template:int,static:bool,position:int,once:bool,span:int}>
	 */
	private function get_alternate_rules( $settings ) {
		if ( 'yes' !== $settings['alternate_template'] || empty( $settings['alternate_templates'] ) ) {
			return [];
		}
		$rules = [];
		foreach ( (array) $settings['alternate_templates'] as $row ) {
			$template = absint( $row['template_id'] ?? 0 );
			$position = max( 1, (int) ( $row['position'] ?? 1 ) );
			if ( ! $template || ! trad_is_loop_item_template( $template ) || ! $this->can_show_template( $template ) ) {
				continue;
			}
			$rules[] = [
				'template' => $template,
				'static'   => 'yes' === ( $row['static_item'] ?? '' ),
				'position' => $position,
				'once'     => 'yes' === ( $row['apply_once'] ?? 'yes' ),
				'span'     => (int) ( $row['column_span'] ?? 0 ),
			];
		}
		return $rules;
	}

	/**
	 * Unpublished templates are shown only in the editor, to users who may read them.
	 *
	 * @param int $template_id Template.
	 * @return bool
	 */
	private function can_show_template( $template_id ) {
		return 'publish' === get_post_status( $template_id ) || ( $this->is_editor() && current_user_can( 'read_post', $template_id ) );
	}

	private static function rule_matches( $rule, $cell ) {
		return $cell === $rule['position'] || ( ! $rule['once'] && 0 === $cell % $rule['position'] );
	}

	/**
	 * In the editor the grid is rendered over AJAX, so the Google Fonts a Loop Item
	 * template uses are never enqueued. Print their stylesheet link next to the item.
	 *
	 * @param int $template_id Template.
	 */
	private function print_template_fonts( $template_id ) {
		$frontend = Plugin::$instance->frontend;
		if ( ! method_exists( $frontend, 'get_stable_google_fonts_url' ) || ! class_exists( '\Elementor\Fonts' ) ) {
			return;
		}
		if ( method_exists( '\Elementor\Fonts', 'is_google_fonts_enabled' ) && ! \Elementor\Fonts::is_google_fonts_enabled() ) {
			return;
		}
		$meta   = \Elementor\Core\Files\CSS\Post::create( $template_id )->get_meta();
		$google = [];
		foreach ( (array) ( $meta['fonts'] ?? [] ) as $font ) {
			if ( \Elementor\Fonts::GOOGLE === \Elementor\Fonts::get_font_type( $font ) ) {
				$google[] = $font;
			}
		}
		if ( $google ) {
			echo '<link rel="stylesheet" href="' . esc_url( $frontend->get_stable_google_fonts_url( $google ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- editor-only AJAX render.
		}
	}

	/**
	 * Render one card.
	 *
	 * @param int    $template_id Template.
	 * @param string $type        post|term|static.
	 * @param int    $object_id   Post/term ID.
	 * @param int    $span        Column span.
	 * @param bool   $masonry     Masonry on.
	 */
	private function render_item( $template_id, $type, $object_id, $span, $masonry ) {
		$item_class = 'trad-loop-item-' . $this->get_id() . '-' . ( 'term' === $type ? 't' : ( 'static' === $type ? 's' : 'p' ) ) . $object_id;
		$editor     = Plugin::$instance->editor;
		$was_edit   = $editor->is_edit_mode();
		$with_css   = empty( self::$css_printed[ $template_id ] );

		self::$css_printed[ $template_id ] = true;

		global $post;
		$saved_post    = $post;
		$saved_product = $GLOBALS['product'] ?? null;

		if ( 'post' === $type ) {
			$post = get_post( $object_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $post );
			if ( function_exists( 'wc_get_product' ) && 'product' === $post->post_type ) {
				$GLOBALS['product'] = wc_get_product( $object_id );
			}
			trad_loop_push_context( 'post', $object_id );
		} elseif ( 'term' === $type ) {
			trad_loop_push_context( 'term', $object_id );
		}

		$force_css = function () use ( $with_css ) {
			return $with_css;
		};
		add_filter( 'elementor/frontend/builder_content/before_print_css', $force_css, 999 );

		$editor->set_edit_mode( false );
		$html = Plugin::$instance->frontend->get_builder_content( $template_id, $with_css );
		$dynamic_css = 'static' === $type ? '' : TRAD_Loop_Builder::item_dynamic_css( $template_id, $item_class );
		$editor->set_edit_mode( $was_edit );

		remove_filter( 'elementor/frontend/builder_content/before_print_css', $force_css, 999 );

		if ( 'static' !== $type ) {
			trad_loop_pop_context();
		}
		if ( 'post' === $type ) {
			$post = $saved_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			if ( $saved_post instanceof \WP_Post ) {
				setup_postdata( $saved_post );
			}
			$GLOBALS['product'] = $saved_product;
		}

		$style = ( $span > 1 && ! $masonry ) ? ' style="grid-column: span ' . (int) $span . ';"' : '';

		echo '<div class="trad-loop-grid__item e-loop-item ' . esc_attr( $item_class ) . ( 'static' === $type ? ' trad-loop-grid__item--static' : '' ) . '"' . $style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $with_css && $this->is_editor() ) {
			$this->print_template_fonts( $template_id );
		}
		if ( $dynamic_css ) {
			echo '<style>' . $dynamic_css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor generated CSS.
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor rendered template.
		echo '</div>';
	}

	private function render_editor_notice( $message, $with_button = false ) {
		if ( ! $this->is_editor() ) {
			return;
		}
		echo '<div class="trad-loop-grid__placeholder"><span class="eicon-loop-builder" aria-hidden="true"></span><p>' . esc_html( $message ) . '</p></div>';
	}

	protected function render() {
		$settings    = $this->get_settings_for_display();
		$template_id = absint( is_array( $settings['template_id'] ) ? reset( $settings['template_id'] ) : $settings['template_id'] );

		if ( ! $template_id || ! trad_is_loop_item_template( $template_id ) ) {
			$this->render_editor_notice( esc_html__( 'Choose a Loop Item template, or click "Create a Template" in the panel to start with a ready-made card.', 'turbo-addons-elementor' ) );
			return;
		}

		if ( ! $this->can_show_template( $template_id ) ) {
			return;
		}

		if ( self::$depth > 1 ) {
			return;
		}
		self::$depth++;

		$is_taxonomy = 'taxonomy' === $settings['source'];
		$masonry     = 'yes' === $settings['masonry'];
		$rules       = $this->get_alternate_rules( $settings );
		$items       = [];
		$paged       = 1;
		$max_pages   = 1;

		if ( $is_taxonomy ) {
			foreach ( $this->get_terms( $settings ) as $term ) {
				$items[] = [ 'term', (int) $term->term_id ];
			}
		} else {
			$paged = $this->get_current_page( $settings );
			$query = $this->build_query( $settings, $paged );
			foreach ( $query->posts as $p ) {
				$items[] = [ 'post', is_object( $p ) ? (int) $p->ID : (int) $p ];
			}
			$max_pages = (int) $query->max_num_pages;
			$limit     = (int) $settings['pagination_page_limit'];
			if ( $limit > 0 ) {
				$max_pages = min( $max_pages, $limit );
			}
		}

		$pagination = $is_taxonomy ? '' : (string) $settings['pagination_type'];
		$classes    = [ 'trad-loop-grid' ];
		if ( $masonry ) {
			$classes[] = 'trad-loop-grid--masonry';
		}

		$data = [
			'masonry'    => $masonry,
			'pagination' => $pagination,
			'loadType'   => in_array( $pagination, [ 'numbers', 'prev_next', 'numbers_and_prev_next' ], true ) ? $settings['pagination_load_type'] : '',
			'autoScroll' => 'yes' === $settings['auto_scroll'],
			'offset'     => (int) $settings['auto_scroll_offset'],
			'page'       => $paged,
			'maxPage'    => $max_pages,
		];

		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-trad-loop="' . esc_attr( wp_json_encode( $data ) ) . '">';

		if ( ! $items ) {
			$message = trim( (string) $settings['nothing_found_message'] );
			if ( '' !== $message ) {
				echo '<div class="trad-loop-grid__nothing-found">' . wp_kses_post( $message ) . '</div>';
			} else {
				$this->render_editor_notice( esc_html__( 'This query has no results. The widget is hidden on the live page.', 'turbo-addons-elementor' ) );
			}
			echo '</div>';
			self::$depth--;
			return;
		}

		echo '<div class="trad-loop-grid__items">';

		// Positions count across pages, so "Apply Once" stays once with Load More / page 2.
		$cell = 1;
		if ( ! $is_taxonomy && $paged > 1 && isset( $query ) ) {
			$per_page = (int) $query->get( 'posts_per_page' );
			$cell     = $per_page > 0 ? ( $paged - 1 ) * $per_page + 1 : 1;
		}
		foreach ( $items as $item ) {
			// Static items take their own cell, before the post at that position.
			foreach ( $rules as $rule ) {
				if ( $rule['static'] && self::rule_matches( $rule, $cell ) ) {
					$this->render_item( $rule['template'], 'static', $rule['template'] . 'c' . $cell, $rule['span'], $masonry );
					$cell++;
				}
			}

			$template = $template_id;
			$span     = 0;
			foreach ( $rules as $rule ) {
				if ( ! $rule['static'] && self::rule_matches( $rule, $cell ) ) {
					$template = $rule['template'];
					$span     = $rule['span'];
					break;
				}
			}

			$this->render_item( $template, $item[0], $item[1], $span, $masonry );

			if ( 'post' === $item[0] ) {
				TRAD_Loop_Builder::$displayed_ids[] = $item[1];
			}
			$cell++;
		}

		echo '</div>';

		if ( $pagination && $max_pages > 1 ) {
			$this->render_pagination( $settings, $pagination, $paged, $max_pages );
		}

		echo '</div>';

		self::$depth--;
	}

	/**
	 * URL of page N for this grid.
	 */
	private function get_page_url( $settings, $page ) {
		if ( $this->is_editor() ) {
			return '#';
		}
		if ( $this->uses_current_query( $settings ) ) {
			return get_pagenum_link( $page );
		}
		$param = $this->get_page_param();
		$url   = remove_query_arg( $param );
		return $page > 1 ? add_query_arg( $param, $page, $url ) : $url;
	}

	private function render_pagination( $settings, $type, $paged, $max_pages ) {
		if ( in_array( $type, [ 'load_more_on_click', 'load_more_infinite_scroll' ], true ) ) {
			$next = $paged < $max_pages ? $this->get_page_url( $settings, $paged + 1 ) : '';
			echo '<div class="trad-loop-grid__load-more-wrap' . ( 'load_more_infinite_scroll' === $type ? ' trad-loop-grid__load-more-wrap--infinite' : '' ) . '">';
			if ( $next ) {
				if ( 'load_more_on_click' === $type ) {
					echo '<a class="trad-loop-grid__load-more elementor-button" href="' . esc_url( $next ) . '" data-next="' . esc_url( $next ) . '" role="button"><span class="trad-loop-grid__load-more-text">' . esc_html( $settings['load_more_text'] ) . '</span></a>';
				} else {
					echo '<a class="trad-loop-grid__load-more trad-loop-grid__load-more--infinite" href="' . esc_url( $next ) . '" data-next="' . esc_url( $next ) . '" aria-hidden="true" tabindex="-1"></a>';
				}
			}
			echo '<span class="trad-loop-grid__spinner" aria-hidden="true"></span>';
			echo '<span class="trad-loop-grid__no-more" hidden>' . esc_html( $settings['load_more_no_more'] ) . '</span>';
			echo '</div>';
			return;
		}

		$links = [];
		$show_numbers = in_array( $type, [ 'numbers', 'numbers_and_prev_next' ], true );
		$show_prev    = in_array( $type, [ 'prev_next', 'numbers_and_prev_next' ], true );

		if ( $show_prev ) {
			$links[] = $paged > 1
				? '<a class="page-numbers prev" href="' . esc_url( $this->get_page_url( $settings, $paged - 1 ) ) . '" data-page="' . ( $paged - 1 ) . '">' . esc_html( $settings['pagination_prev_label'] ) . '</a>'
				: '<span class="page-numbers prev disabled">' . esc_html( $settings['pagination_prev_label'] ) . '</span>';
		}

		if ( $show_numbers ) {
			$shorten = 'yes' === $settings['pagination_numbers_shorten'];
			$dots    = false;
			for ( $i = 1; $i <= $max_pages; $i++ ) {
				$near = abs( $i - $paged ) <= 1 || 1 === $i || $max_pages === $i;
				if ( $shorten && ! $near ) {
					if ( ! $dots ) {
						$links[] = '<span class="page-numbers dots">&hellip;</span>';
						$dots    = true;
					}
					continue;
				}
				$dots = false;
				if ( $i === $paged ) {
					$links[] = '<span aria-current="page" class="page-numbers current">' . $i . '</span>';
				} else {
					$links[] = '<a class="page-numbers" href="' . esc_url( $this->get_page_url( $settings, $i ) ) . '" data-page="' . $i . '">' . $i . '</a>';
				}
			}
		}

		if ( $show_prev ) {
			$links[] = $paged < $max_pages
				? '<a class="page-numbers next" href="' . esc_url( $this->get_page_url( $settings, $paged + 1 ) ) . '" data-page="' . ( $paged + 1 ) . '">' . esc_html( $settings['pagination_next_label'] ) . '</a>'
				: '<span class="page-numbers next disabled">' . esc_html( $settings['pagination_next_label'] ) . '</span>';
		}

		echo '<nav class="trad-loop-grid__pagination" aria-label="' . esc_attr__( 'Pagination', 'turbo-addons-elementor' ) . '">' . implode( '', $links ) . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}
}

Plugin::instance()->widgets_manager->register( new TRAD_Loop_Grid() );
