<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\DiviText;
use S3S\WP\DiviMigration\ModuleCustomizer;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a portfolio module, or a filterable portfolio module, into a
 * Query Loop of Divi's projects (the `project` post type).
 *
 * The grid layout (`fullwidth="off"`) has as many projects per row as Divi
 * shows for the column that holds the module, with cropped images; the
 * full-width layout lists them with whole images. Each project shows its
 * featured image, its title and its project categories, linked as in Divi.
 * The filterable portfolio gets a list of links above the projects, to the
 * project archive and to the archive of each category, in place of Divi's
 * filter buttons.
 *
 * Divi registers the `project` post type and the `project_category`
 * taxonomy, so the site must register them once Divi is gone. The report
 * notes it on each module.
 */
class Portfolio extends Module implements Covered {

	use GridItems;

	/**
	 * Divi's post type of projects.
	 */
	const POST_TYPE = 'project';

	/**
	 * Divi's taxonomy of project categories.
	 */
	const TAXONOMY = 'project_category';

	/**
	 * Tag of the filterable portfolio.
	 */
	const FILTERABLE_TAG = 'et_pb_filterable_portfolio';

	/**
	 * Divi's projects per page.
	 */
	const PER_PAGE = 10;

	/**
	 * Aspect ratio of Divi's grid images: 400 by 284 pixels.
	 */
	const GRID_ASPECT_RATIO = '400/284';

	/**
	 * Projects per row from 768px to 980px.
	 */
	const GRID_COLUMNS_TABLET = 3;

	/**
	 * Projects per row at 767px and below.
	 */
	const GRID_COLUMNS_PHONE = 1;

	/**
	 * Divi's space above the title.
	 */
	const TITLE_GAP = '10px';

	/**
	 * Divi's font size of the categories.
	 */
	const META_FONT_SIZE = '14px';

	/**
	 * Size of a grid project title as a multiple of the heading size
	 * option, in Divi's customizer rules.
	 */
	const GRID_TITLE_FACTOR = 0.53;

	/**
	 * Divi's space above the categories.
	 */
	const META_GAP = '0.4em';

	/**
	 * Space between grid rows at 980px and below: Divi's 7.5% margin on
	 * tablets and 11.5% on phones, of a row that is 80% of the window.
	 */
	const GRID_ROW_GAPS = [
		'@tablet' => '6vw',
		'@mobile' => '9.2vw',
	];

	/**
	 * Divi's space between grid columns at 980px and below.
	 */
	const GRID_COLUMN_GAP = '5.5%';

	/**
	 * Class of the list of category links. The theme kit shows it as Divi's
	 * filter buttons.
	 */
	const FILTER_CLASS = 'is-divi-portfolio-filter';

	/**
	 * Divi's space below the filter.
	 */
	const FILTER_MARGIN = '40px';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets       = $converter->presets;
		$is_grid       = 'off' === $node->attr( 'fullwidth', 'on' );
		$is_filterable = self::FILTERABLE_TAG === $node->tag;

		$converter->note( $node->tag, 'needs the project post type and project_category taxonomy: Divi registers them' );

		$filter = $is_filterable ? $this->filter_list( $node->attr( 'include_categories' ) ) : [];

		if ( $is_filterable ) {
			$converter->note( $node->tag, [] !== $filter ? 'category filter buttons became links to the category archives' : 'not converted: category filter buttons' );
		}

		$this->note_unconverted( $node, $converter, 'overlay icon and color', [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ] );

		$card = [
			Spec::block(
				'core/post-featured-image',
				[
					'isLink'      => true,
					'sizeSlug'    => 'large',
					'aspectRatio' => $is_grid ? self::GRID_ASPECT_RATIO : '',
				]
			),
		];

		if ( 'off' !== $node->attr( 'show_title', 'on' ) ) {
			$title_style = new StyleSet();
			$title_style->set_value( [ 'spacing', 'margin', 'top' ], self::TITLE_GAP );

			$this->typography( $node, 'title', $title_style, $presets );

			$title_level = $this->heading_level( $node, 'title_level', 2 );

			// Divi's customizer rule for these titles selects only h2. A title of another level keeps the theme's size for that level.
			if ( $is_grid && 2 === $title_level ) {
				$this->header_rule_size( $node, 'title', $title_style, $converter, self::GRID_TITLE_FACTOR );
			}

			$card[] = Spec::block(
				'core/post-title',
				[
					'level'  => $title_level,
					'isLink' => true,
					'style'  => $title_style->to_style(),
				]
			);
		}

		if ( 'off' !== $node->attr( 'show_categories', 'on' ) ) {
			$meta_style = new StyleSet();
			$meta_style->set_value( [ 'spacing', 'margin', 'top' ], self::META_GAP );
			$meta_style->set_value( [ 'typography', 'fontSize' ], ModuleCustomizer::has_theme_size( $node, 'meta-size' ) ? '' : $presets->font_size( self::META_FONT_SIZE ) );
			$this->typography( $node, 'caption', $meta_style, $presets );
			self::flatten_meta_gap( $meta_style );

			$card[] = Spec::block(
				'core/post-terms',
				[
					'term'  => self::TAXONOMY,
					'style' => $meta_style->to_style(),
				]
			);
		}

		$inner = [
			Spec::block(
				'core/post-template',
				[
					'layout' => $is_grid
						? [
							'type'        => 'grid',
							'columnCount' => self::grid_item_columns( $converter->column_types() ),
						]
						: [ 'type' => 'default' ],
					'style'  => $is_grid ? $this->grid_style( $converter ) : [],
				],
				[ Spec::block( 'core/group', [ 'layout' => [ 'type' => 'default' ] ], $card ) ]
			),
		];

		if ( 'off' !== $node->attr( 'show_pagination', 'on' ) ) {
			$links = [ Spec::block( 'core/query-pagination-previous', [] ) ];

			// The filterable portfolio numbers its pages.
			if ( $is_filterable ) {
				$links[] = Spec::block( 'core/query-pagination-numbers', [] );
			}

			$links[] = Spec::block( 'core/query-pagination-next', [] );

			$inner[] = Spec::block(
				'core/query-pagination',
				[
					'layout' => [
						'type'           => 'flex',
						'justifyContent' => 'space-between',
					],
				],
				$links
			);
		}

		$per_page = (int) $node->attr( 'posts_number', (string) self::PER_PAGE );
		$query    = [
			'perPage'  => $per_page > 0 ? $per_page : self::PER_PAGE,
			'postType' => self::POST_TYPE,
			'order'    => 'desc',
			'orderBy'  => 'date',
			'inherit'  => false,
		];

		$categories = $this->categories( $node->attr( 'include_categories' ) );

		if ( [] !== $categories ) {
			$query['taxQuery'] = [ self::TAXONOMY => $categories ];
		}

		$common = $this->common_attributes( $node );

		// The links and the projects share a Group with the module's class, anchor and visibility.
		$attributes = array_merge( [] === $filter ? $common : [], [ 'query' => $query ] );

		// The Query Loop block has no style supports, so the module's styles go on a Group around it.
		$style = new StyleSet();
		$this->design( $node, $style, $presets, [], $converter );

		return $this->wrap( $node, [ ...$filter, Spec::block( 'core/query', $attributes, $inner ) ], $style, [] === $filter ? [] : array_merge( $common, [ 'layout' => [ 'type' => 'default' ] ] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()
			->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->typography_coverage( 'title' ), $this->typography_coverage( 'caption' ) )
			->handled( [ 'fullwidth', 'posts_number', 'include_categories', 'show_title', 'show_categories', 'show_pagination', 'title_level' ] )
			->noted( [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ], 'overlay icon and color' );

		return [ $tag => $declared ];
	}

	/**
	 * Removes the space above the categories at 980px and below, where Divi
	 * has none.
	 *
	 * @param StyleSet $style Styles of the categories.
	 * @return void
	 */
	protected static function flatten_meta_gap( StyleSet $style ): void {
		$style->set(
			[ 'spacing', 'margin', 'top' ],
			[
				'desktop' => self::META_GAP,
				'tablet'  => '0px',
				'phone'   => '0px',
			]
		);
	}

	/**
	 * Returns the list of links for a filterable portfolio: the project
	 * archive, then each category by name. Divi lists the included
	 * categories without their child categories, or every category that has
	 * projects.
	 *
	 * The links need the taxonomy and its archives, so the result is empty
	 * without them.
	 *
	 * @param string $value Comma-separated categories of the module.
	 * @return array[]
	 */
	private function filter_list( string $value ): array {
		$all = get_post_type_archive_link( self::POST_TYPE );

		if ( ! taxonomy_exists( self::TAXONOMY ) || ! is_taxonomy_viewable( self::TAXONOMY ) ) {
			return [];
		}

		$terms = get_terms(
			[
				'taxonomy' => self::TAXONOMY,
				'include'  => array_filter( wp_parse_id_list( $value ) ),
				'orderby'  => 'name',
				'order'    => 'ASC',
			]
		);
		$items = [];

		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$url = $term instanceof \WP_Term ? get_term_link( $term ) : '';

			if ( is_string( $url ) && '' !== $url ) {
				$items[] = self::filter_item( $term->name, $url );
			}
		}

		if ( [] === $items ) {
			return [];
		}

		// Without a project archive, no page lists every project.
		if ( is_string( $all ) && '' !== $all ) {
			array_unshift( $items, self::filter_item( DiviText::translate( 'All' ), $all ) );
		}

		$attributes = [
			'className' => self::FILTER_CLASS,
			'style'     => [ 'spacing' => [ 'margin' => [ 'bottom' => self::FILTER_MARGIN ] ] ],
		];

		return [ Spec::block( 'core/list', $attributes, $items ) ];
	}

	/**
	 * Returns a List Item block with a link.
	 *
	 * @param string $text Link text.
	 * @param string $url  Link URL.
	 * @return array
	 */
	private static function filter_item( string $text, string $url ): array {
		return Spec::block( 'core/list-item', [ 'content' => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $text ) ) ] );
	}

	/**
	 * Returns the term IDs of a taxonomy that a module includes.
	 *
	 * Divi stores IDs and the keywords `all` and `current`. With `all` in
	 * the list, Divi shows every project, so the query is unfiltered.
	 * `current` adds no ID: on a page it stands for the page's project
	 * categories, which pages do not have. While the taxonomy is registered,
	 * IDs that are not terms of it are dropped, as Divi drops them. The
	 * child terms follow, since Divi's query includes their posts.
	 *
	 * @param string $value    Comma-separated categories.
	 * @param string $taxonomy Taxonomy of the terms.
	 * @return int[]
	 */
	protected function categories( string $value, string $taxonomy = self::TAXONOMY ): array {
		$values = array_map( 'trim', explode( ',', $value ) );

		if ( in_array( 'all', $values, true ) ) {
			return [];
		}

		$is_registered = taxonomy_exists( $taxonomy );
		$ids           = [];

		foreach ( $values as $item ) {
			$id = (int) $item;

			if ( $id <= 0 ) {
				continue;
			}

			if ( ! $is_registered || get_term( $id, $taxonomy ) instanceof \WP_Term ) {
				$ids[] = $id;
			}
		}

		return TermChildren::add( array_values( array_unique( $ids ) ), $taxonomy );
	}

	/**
	 * Returns the style of a grid of projects: Divi's space between them,
	 * three projects per row from 768px to 980px, and one at 767px and below.
	 *
	 * @param Converter $converter Converter.
	 * @return array
	 */
	protected function grid_style( Converter $converter ): array {
		$types   = $converter->column_types();
		$desktop = self::grid_item_columns( $types );
		$style   = [ 'spacing' => [ 'blockGap' => self::grid_item_gap( $types, $converter->settings ) ] ];

		if ( self::GRID_COLUMNS_TABLET !== $desktop ) {
			$style['@tablet']['layout'] = [ 'columnCount' => self::GRID_COLUMNS_TABLET ];
		}

		if ( self::GRID_COLUMNS_PHONE !== $desktop ) {
			$style['@mobile']['layout'] = [ 'columnCount' => self::GRID_COLUMNS_PHONE ];
		}

		// Gutter width 1 has no space between the items at any width.
		if ( $converter->settings->gutter_width > 1 ) {
			foreach ( self::GRID_ROW_GAPS as $state => $gap ) {
				$style[ $state ]['spacing']['blockGap'] = [
					'top'  => $gap,
					'left' => self::GRID_COLUMN_GAP,
				];
			}
		}

		return $style;
	}
}
