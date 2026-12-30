<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts the Post Type Archive module of the Custom Modules for Divi
 * plugin (`post_type_archive`) into a Query Loop of the module's post type.
 *
 * The module prints its posts with the markup and classes of Divi's
 * portfolio, so the Query Loop has the layout of the portfolio rule: a grid
 * with Divi's posts per row and cropped images, or a list with whole
 * images. Each post shows its featured image and its linked title. The
 * module's `include_taxonomy_<taxonomy>` settings filter the query, and each
 * of these taxonomies shows the post's terms below the title.
 *
 * The report notes the module's actions and image size filters when code
 * hooks into them, because the blocks do not run them.
 */
class PostTypeArchive extends Portfolio {

	/**
	 * The module's post type when it has none.
	 */
	const DEFAULT_POST_TYPE = 'post';

	/**
	 * Prefix of the settings that hold the included terms of a taxonomy.
	 */
	const TAXONOMY_PREFIX = 'include_taxonomy_';

	/**
	 * Class of the post template, for the theme kit's title sizes.
	 */
	const TEMPLATE_CLASS = 'is-divi-portfolio';

	/**
	 * The module's hooks that change its output, with the report note when
	 * code hooks into them.
	 */
	const HOOKS = [
		'custom_modules_for_divi_post_type_archive_before_content' => 'not converted: output of the %s action',
		'custom_modules_for_divi_post_type_archive_before_title'   => 'not converted: output of the %s action',
		'custom_modules_for_divi_post_type_archive_after_title'    => 'not converted: output of the %s action',
		'custom_modules_for_divi_post_type_archive_after_content'  => 'not converted: output of the %s action',
		'custom_modules_for_divi_post_type_archive_image_width'    => 'not converted: image width of the %s filter',
		'custom_modules_for_divi_post_type_archive_image_height'   => 'not converted: image height of the %s filter',
	];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets   = $converter->presets;
		$is_grid   = 'off' === $node->attr( 'fullwidth', 'on' );
		$post_type = sanitize_key( $node->attr( 'post_type', self::DEFAULT_POST_TYPE ) );
		$post_type = '' !== $post_type ? $post_type : self::DEFAULT_POST_TYPE;

		if ( self::POST_TYPE === $post_type ) {
			$converter->note( $node->tag, 'needs the project post type: Divi registers it' );
		} elseif ( ! post_type_exists( $post_type ) ) {
			$converter->note( $node->tag, sprintf( 'needs the %s post type: it is not registered', $post_type ) );
		}

		foreach ( self::HOOKS as $hook => $note ) {
			if ( has_filter( $hook ) ) {
				$converter->note( $node->tag, sprintf( $note, $hook ) );
			}
		}

		$this->note_unconverted( $node, $converter, 'overlay icon and color', [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ] );

		$terms = $this->included_terms( $node, $converter );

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

			$card[] = Spec::block(
				'core/post-title',
				[
					'level'  => $this->heading_level( $node, 'title_level', 2 ),
					'isLink' => true,
					'style'  => $title_style->to_style(),
				]
			);
		}

		// The module prints the meta only for the taxonomies that filter it.
		if ( 'off' !== $node->attr( 'show_categories', 'on' ) ) {
			foreach ( array_keys( $terms ) as $taxonomy ) {
				$meta_style = new StyleSet();
				$meta_style->set_value( [ 'spacing', 'margin', 'top' ], self::META_GAP );
				$meta_style->set_value( [ 'typography', 'fontSize' ], $presets->font_size( self::META_FONT_SIZE ) );
				$this->typography( $node, 'caption', $meta_style, $presets );
				self::flatten_meta_gap( $meta_style );

				$card[] = Spec::block(
					'core/post-terms',
					[
						'term'  => $taxonomy,
						'style' => $meta_style->to_style(),
					]
				);
			}
		}

		$inner = [
			Spec::block(
				'core/post-template',
				[
					'className' => self::TEMPLATE_CLASS,
					'layout'    => $is_grid
						? [
							'type'        => 'grid',
							'columnCount' => self::grid_item_columns( $converter->column_types() ),
						]
						: [ 'type' => 'default' ],
					'style'     => $is_grid ? $this->grid_style( $converter ) : [],
				],
				[ Spec::block( 'core/group', [ 'layout' => [ 'type' => 'default' ] ], $card ) ]
			),
		];

		if ( 'off' !== $node->attr( 'show_pagination', 'on' ) ) {
			$inner[] = Spec::block(
				'core/query-pagination',
				[
					'layout' => [
						'type'           => 'flex',
						'justifyContent' => 'space-between',
					],
				],
				[
					Spec::block( 'core/query-pagination-previous', [] ),
					Spec::block( 'core/query-pagination-next', [] ),
				]
			);
		}

		$per_page = (int) $node->attr( 'posts_number', (string) self::PER_PAGE );
		$query    = [
			'perPage'  => $per_page > 0 ? $per_page : self::PER_PAGE,
			'postType' => $post_type,
			'order'    => 'desc',
			'orderBy'  => 'date',
			'inherit'  => false,
		];

		if ( [] !== $terms ) {
			$query['taxQuery'] = $terms;
		}

		$attributes = array_merge( $this->common_attributes( $node ), [ 'query' => $query ] );

		// The Query Loop block has no style supports, so the module's styles go on a Group around it.
		$style = new StyleSet();
		$this->design( $node, $style, $presets, [], $converter );

		return $this->wrap( $node, [ Spec::block( 'core/query', $attributes, $inner ) ], $style );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()
			->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->typography_coverage( 'title' ), $this->typography_coverage( 'caption' ) )
			->handled( [ 'fullwidth', 'post_type', 'posts_number', self::TAXONOMY_PREFIX . '*', 'show_title', 'show_categories', 'show_pagination', 'title_level' ] )
			->noted( [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ], 'overlay icon and color' );

		return [ $tag => $declared ];
	}

	/**
	 * Returns the term IDs that the module includes, keyed by taxonomy, in
	 * the order of the module's settings.
	 *
	 * The module drops IDs that are not terms of the taxonomy. A taxonomy
	 * whose setting has no term left makes the module show no posts; the
	 * query leaves that taxonomy out, and the report notes it.
	 *
	 * @param Node      $node      Module node.
	 * @param Converter $converter Converter, for the report.
	 * @return array<string, int[]>
	 */
	private function included_terms( Node $node, Converter $converter ): array {
		$terms = [];

		foreach ( $node->attrs as $name => $value ) {
			$name  = (string) $name;
			$value = trim( (string) $value );

			if ( ! str_starts_with( $name, self::TAXONOMY_PREFIX ) || '' === $value ) {
				continue;
			}

			$taxonomy = substr( $name, strlen( self::TAXONOMY_PREFIX ) );
			$ids      = $this->categories( $value, $taxonomy );

			if ( [] === $ids ) {
				$converter->note( $node->tag, sprintf( 'not converted: %s lists no %s term, so the module shows no posts', $name, $taxonomy ) );
				continue;
			}

			$terms[ $taxonomy ] = $ids;
		}

		return $terms;
	}
}
