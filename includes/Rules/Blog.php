<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\DiviText;
use S3S\WP\DiviMigration\ModuleCustomizer;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a blog module into a Query Loop.
 *
 * The grid layout (`fullwidth="off"`) shows the posts as cards, with as many
 * posts per row as Divi shows for the column that holds the module; the
 * full-width layout lists them. The featured image, title, meta and excerpt
 * follow the module's show settings.
 */
class Blog extends Module implements Covered {

	/**
	 * Column types where Divi shows one grid post per row on desktops.
	 */
	const ONE_COLUMN_TYPES = [ '1_2', '3_5', '1_3', '2_5', '1_4', '1_5', '1_6' ];

	/**
	 * Column types where Divi shows two grid posts per row on desktops.
	 */
	const TWO_COLUMN_TYPES = [ '3_4', '2_3' ];

	/**
	 * Grid posts per row on desktops in a full-width column, and in a column
	 * type that Divi gives no count.
	 */
	const GRID_COLUMNS = 3;

	/**
	 * Grid posts per row from 768px to 980px.
	 */
	const GRID_COLUMNS_TABLET = 2;

	/**
	 * Grid posts per row at 767px and below.
	 */
	const GRID_COLUMNS_PHONE = 1;

	/**
	 * Divi's default excerpt length, in characters.
	 */
	const EXCERPT_LENGTH = '270';

	/**
	 * Average characters per word, with the space, to turn Divi's excerpt
	 * length into the word count the Excerpt block takes.
	 */
	const CHARACTERS_PER_WORD = 6;

	/**
	 * Divi's space between posts in a full-width list.
	 */
	const FULLWIDTH_GAP = '60px';

	/**
	 * Divi's space between full-width posts at 1100px and below.
	 */
	const FULLWIDTH_GAP_MOBILE = '42px';

	/**
	 * Class of a full-width post list. The theme kit gives it the 42px
	 * space from 981px to 1100px, and gives its post titles 18px at 767px
	 * and below and 16px at 479px and below, which the viewport style keys
	 * cannot express.
	 */
	const FULLWIDTH_CLASS = 'is-divi-post-list';

	/**
	 * Class of a post grid. The theme kit gives its post titles Divi's
	 * 18px, and 16px at 479px and below, which the viewport style keys
	 * cannot express.
	 */
	const GRID_CLASS = 'is-divi-blog-grid';

	/**
	 * Size of a grid post title, and of a post title in a 1/3 or 1/4
	 * column, as a multiple of the heading size option, in Divi's
	 * customizer rules.
	 */
	const GRID_TITLE_FACTOR = 0.6;

	/**
	 * Divi's column types whose post titles get the customizer size of a
	 * grid post title.
	 */
	const NARROW_TITLE_COLUMNS = [ '1_3', '1_4' ];

	/**
	 * Divi's space between grid columns.
	 */
	const GRID_COLUMN_GAP = '5.5%';

	/**
	 * Divi's space between grid rows on desktop, as a share of the row width.
	 */
	const GRID_ROW_GAP = 0.055;

	/**
	 * Divi's space between grid rows on tablets, as a share of the row width:
	 * 16.21% of a column that is 47.25% of the row wide.
	 */
	const GRID_ROW_GAP_TABLET = 0.1621 * 0.4725;

	/**
	 * Divi's space between grid posts on phones, as a share of the row width.
	 */
	const GRID_ROW_GAP_PHONE = 0.115;

	/**
	 * Divi's bottom margin of the last posts of a grid.
	 */
	const GRID_BOTTOM_GAP = '30px';

	/**
	 * Divi's row width, in percent of the viewport.
	 */
	const ROW_WIDTH = 80;

	/**
	 * Divi's space below a post's image in a full-width list.
	 */
	const FULLWIDTH_IMAGE_GAP = '30px';

	/**
	 * Divi's shadow below a grid card, for content saved before Divi 3.0.94.
	 */
	const CARD_SHADOW = '0 1px 5px rgba(0,0,0,.1)';

	/**
	 * The `_builder_version` Divi assumes for a blog module without one, and
	 * the version that dropped the card shadow.
	 */
	const DROP_SHADOW_VERSION     = '3.0.93';
	const DROP_SHADOW_END_VERSION = '3.0.94';

	/**
	 * Divi's border of a grid card (`.et_pb_blog_grid .et_pb_post`).
	 */
	const CARD_BORDER = [
		'width' => '1px',
		'style' => 'solid',
		'color' => '#d8d8d8',
	];

	/**
	 * Divi's border of a post in the list layout: none, until the module
	 * sets a width.
	 */
	const FULLWIDTH_BORDER = [
		'width' => '0px',
		'style' => 'solid',
		'color' => '#333333',
	];

	/**
	 * Divi's font size of a post's meta line.
	 */
	const META_FONT_SIZE = '14px';

	/**
	 * Divi's space below a post's meta line.
	 */
	const META_GAP = '6px';

	/**
	 * Divi's default date format of the meta line.
	 */
	const META_DATE_FORMAT = 'M j, Y';

	/**
	 * Class of the page links when WP-PageNavi numbers the pages. The theme
	 * kit gives them Divi's look of the WP-PageNavi links.
	 */
	const PAGENAVI_CLASS = 'is-divi-pagenavi';

	/**
	 * Divi's default for the corners of a post, which prints no CSS.
	 */
	const DEFAULT_RADII = 'on||||';

	/**
	 * Margins that take a grid card's image to the card's edges, over its
	 * padding and border, with 30px below: the 29px bottom margin of Divi's
	 * image container and the 30px bottom margin of the image link collapse
	 * into 30px.
	 *
	 * Divi clips a card with its own corner settings at the inner edge of its
	 * border, so the image of such a card goes over the padding only. See
	 * grid_image_style().
	 */
	const GRID_IMAGE_MARGIN = [
		'top'    => '-20px',
		'right'  => '-20px',
		'bottom' => '30px',
		'left'   => '-20px',
	];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets        = $converter->presets;
		$fullwidth      = $node->attr( 'fullwidth', 'on' );
		$show_thumbnail = $node->attr( 'show_thumbnail', 'on' );
		$show_excerpt   = $node->attr( 'show_excerpt', 'on' );
		$show_paging    = $node->attr( 'show_pagination', 'on' );
		$is_grid        = 'off' === $fullwidth;

		$title_style = new StyleSet();
		$this->typography( $node, 'header', $title_style, $presets );

		$title_level = $this->heading_level( $node, 'header_level', 2 );

		// Divi's customizer rule for these titles selects only h2. A title of another level keeps the theme's size for that level.
		if ( 2 === $title_level && ( $is_grid || [] !== array_intersect( Column::class_types( $converter->column_types() ), self::NARROW_TITLE_COLUMNS ) ) ) {
			$this->header_rule_size( $node, 'header', $title_style, $converter, self::GRID_TITLE_FACTOR );
		}

		$card = [];

		if ( 'off' !== $show_thumbnail ) {
			// The theme registers these sizes with Divi's dimensions: 400 by 250 for a grid card and 1080 by 675 for a full-width post, both cropped.
			$card[] = Spec::block(
				'core/post-featured-image',
				array_merge(
					[
						'isLink'   => true,
						'sizeSlug' => $converter->settings->image_size( $is_grid ? 'card' : 'wide' ),
					],
					// A grid card's image reaches the card's edges; a full-width post leaves 30px between its image and its title.
					[
						'style' => $is_grid ? self::grid_image_style( $node, self::grid_card_style( $node, $presets ) ) : [ 'spacing' => [ 'margin' => [ 'bottom' => self::FULLWIDTH_IMAGE_GAP ] ] ] + self::image_corners( self::fullwidth_post_style( $node, $presets ) ),
					]
				)
			);
		}

		$card[] = Spec::block(
			'core/post-title',
			[
				'level'  => $title_level,
				'isLink' => true,
				'style'  => $title_style->to_style(),
			]
		);

		$post_text = self::post_text_style( $converter->settings, $presets );

		$meta = $this->meta_items( $node );

		if ( [] !== $meta ) {
			$meta_style = new StyleSet();
			$this->typography( $node, 'meta', $meta_style, $presets );

			$meta_text = $post_text;

			// Divi's meta size wins over the body size.
			if ( ModuleCustomizer::has_theme_size( $node, 'meta-size' ) ) {
				unset( $meta_text['typography']['fontSize'] );
			}

			$card[] = Spec::block(
				'core/group',
				[
					'className' => PostMeta::CLASS_NAME,
					'style'     => array_replace_recursive(
						[
							'spacing'    => [
								'margin' => [ 'bottom' => self::META_GAP ],
							],
							'typography' => ModuleCustomizer::has_theme_size( $node, 'meta-size' ) ? [] : [ 'fontSize' => $presets->font_size( self::META_FONT_SIZE ) ],
							'color'      => [ 'text' => $presets->color( '#666666' ) ],
						],
						$meta_text,
						$meta_style->to_style()
					),
				],
				$meta
			);
		}

		if ( $node->is_on( 'show_content' ) ) {
			$card[] = Spec::block( 'core/post-content', [ 'style' => $post_text ] );
		} elseif ( 'off' !== $show_excerpt ) {
			$manual_excerpt = $node->attr( 'use_manual_excerpt' );

			if ( 'off' === $manual_excerpt ) {
				$converter->note( $node->tag, 'not converted: ignore manual excerpts' );
			}

			// Divi cuts excerpts by characters. The "read more" link has its own line in a full-width list and follows the text in a grid card.
			$card[] = Spec::block(
				'core/post-excerpt',
				[
					'moreText'          => $node->is_on( 'show_more' ) ? __( 'read more', 'divi-migration' ) : '',
					'showMoreOnNewLine' => ! $is_grid,
					'excerptLength'     => max( 10, (int) round( (int) $node->attr( 'excerpt_length', self::EXCERPT_LENGTH ) / self::CHARACTERS_PER_WORD ) ),
					'style'             => $post_text,
				]
			);
		}

		$template = Spec::block(
			'core/post-template',
			array_merge(
				[ 'className' => $is_grid ? self::GRID_CLASS : self::FULLWIDTH_CLASS ],
				[
					'layout' => $is_grid
						? [
							'type'        => 'grid',
							'columnCount' => self::grid_columns( $converter->column_types() ),
						]
						: [ 'type' => 'default' ],
					'style'  => $is_grid ? self::grid_style( $converter ) : self::fullwidth_gap(),
				]
			),
			[
				Spec::block(
					'core/group',
					array_merge(
						[ 'layout' => [ 'type' => 'default' ] ],
						array_filter( [ 'style' => $is_grid ? self::grid_card_style( $node, $presets ) : self::fullwidth_post_style( $node, $presets ) ] )
					),
					$card
				),
			]
		);

		$inner = [ $template ];

		if ( 'off' !== $show_paging ) {
			$inner[] = self::pagination();
		}

		$query = [
			'perPage'  => (int) $node->attr( 'posts_number', '10' ),
			'postType' => 'post',
			'order'    => 'desc',
			'orderBy'  => 'date',
			'offset'   => (int) $node->attr( 'offset_number', '0' ),
			'inherit'  => false,
		];

		$categories = $this->categories( $node->attr( 'include_categories', 'all' ) );

		if ( [] !== $categories ) {
			$query['taxQuery'] = [ 'category' => $categories ];
		}

		// Divi puts the module's border on each grid card, and the `*_fullwidth` border on each listed post.
		$style = new StyleSet();
		$this->design( $node, $style, $presets, [ 'border' ], $converter );
		$this->note_unconverted( $node, $converter, 'border per side', self::border_sides() );

		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'query' => $query,
				'style' => $style->to_style(),
			]
		);

		return [ Spec::block( 'core/query', $attributes, $inner ) ];
	}

	/**
	 * Returns the blocks of a post's meta line, as Divi prints it: Divi's
	 * "by %s" text with the author, the date in the module's date format,
	 * the categories and the comments count, with a "|" between the items.
	 *
	 * @param Node $node Blog module node.
	 * @return array[]
	 */
	private function meta_items( Node $node ): array {
		$comments = [];

		if ( $node->is_on( 'show_comments' ) ) {
			$text     = fn( int $number ) => DiviText::translate_plural( '%s Comment', '%s Comments', $number, 'number of comments' );
			$comments = PostMeta::comments(
				[
					'zero' => $text( 0 ),
					'one'  => $text( 1 ),
					'more' => $text( 2 ),
				],
				false
			);
		}

		return PostMeta::line(
			[
				'off' !== $node->attr( 'show_author', 'on' ) ? PostMeta::author( DiviText::translate( 'by %s' ) ) : [],
				'off' !== $node->attr( 'show_date', 'on' ) ? PostMeta::date( $node->attr( 'meta_date', self::META_DATE_FORMAT ) ) : [],
				'off' !== $node->attr( 'show_categories', 'on' ) ? PostMeta::categories() : [],
				$comments,
			]
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage( [ 'border' ] ), $this->typography_coverage( 'header' ), $this->typography_coverage( 'meta' ) )
				->handled( [ 'border_width_all', 'border_style_all', 'border_color_all', 'border_radii' ], Declaration::DESKTOP, 'the border of each grid card; Divi shows none in the list layout' )
				->noted( self::border_sides(), 'border per side' )
				->handled( [ 'header_level', 'use_dropshadow', 'border_width_all_fullwidth', 'border_style_all_fullwidth', 'border_color_all_fullwidth', 'border_radii_fullwidth' ] )
				->handled( [ 'fullwidth', 'show_thumbnail', 'show_author', 'show_date', 'meta_date', 'show_categories', 'show_comments', 'show_excerpt', 'show_pagination', 'show_content', 'show_more', 'excerpt_length', 'posts_number', 'offset_number', 'include_categories' ] )
				->noted( [ 'use_manual_excerpt' ], 'ignore manual excerpts' ),
		];
	}

	/**
	 * Returns the category IDs a blog module includes.
	 *
	 * Divi stores IDs and the keywords `all` and `current`. With `all` in the
	 * list, Divi shows posts of every category, so the query is unfiltered.
	 * `current` adds no ID: on a page it stands for the page's categories,
	 * which pages do not have. IDs that are not categories are dropped, as
	 * Divi drops them. The child categories follow, since Divi's query
	 * includes their posts.
	 *
	 * @param string $value Comma-separated categories.
	 * @return int[]
	 */
	private function categories( string $value ): array {
		$values = array_map( 'trim', explode( ',', $value ) );

		if ( in_array( 'all', $values, true ) ) {
			return [];
		}

		$ids = [];

		foreach ( $values as $item ) {
			$id   = (int) $item;
			$term = $id > 0 ? get_term( $id, 'category' ) : null;

			if ( $term instanceof \WP_Term ) {
				$ids[] = $id;
			}
		}

		return TermChildren::add( array_values( array_unique( $ids ) ), 'category' );
	}

	/**
	 * Returns the text style of a post's meta line and excerpt.
	 *
	 * When the body font size is not Divi's default of 14px, Divi sets the
	 * paragraphs of a listed post to the desktop body size at every viewport.
	 * The paragraphs inherit the body line height in pixels.
	 *
	 * @param Settings $settings Converter settings.
	 * @param Presets  $presets  Theme presets.
	 * @return array
	 */
	private static function post_text_style( Settings $settings, Presets $presets ): array {
		$sizes = $settings->body_font_sizes();

		if ( Settings::DEFAULT_BODY_FONT_SIZE === $sizes['desktop'] ) {
			return [];
		}

		$style = new StyleSet();
		$style->set_value( [ 'typography', 'fontSize' ], $presets->font_size( $sizes['desktop'] . 'px' ) );
		$style->set( [ 'typography', 'lineHeight' ], $settings->body_line_heights() );

		return $style->to_style();
	}

	/**
	 * Returns the gap between full-width posts: Divi's 60px, and 42px at
	 * 980px and below. The kit sets 42px from 981px to 1100px.
	 *
	 * @return array
	 */
	private static function fullwidth_gap(): array {
		return [
			'spacing' => [ 'blockGap' => self::FULLWIDTH_GAP ],
			'@tablet' => [ 'spacing' => [ 'blockGap' => self::FULLWIDTH_GAP_MOBILE ] ],
			'@mobile' => [ 'spacing' => [ 'blockGap' => self::FULLWIDTH_GAP_MOBILE ] ],
		];
	}

	/**
	 * Returns the grid posts per row on desktops for the columns that hold
	 * the module, innermost last.
	 *
	 * Divi sets the count with one rule per group of column types, and a
	 * later group wins when the module sits in nested columns: one post per
	 * row for a narrow column (and for a 3/8 column in a 3/4 column), then
	 * two for a 3/4 or 2/3 column, then three for a full-width column.
	 *
	 * @param string[] $types Column types, such as `4_4`.
	 * @return int
	 */
	private static function grid_columns( array $types ): int {
		$is_narrow = [] !== array_intersect( $types, self::ONE_COLUMN_TYPES ) || ( in_array( '3_4', $types, true ) && in_array( '3_8', $types, true ) );

		if ( $is_narrow ) {
			return 1;
		}

		if ( [] !== array_intersect( $types, self::TWO_COLUMN_TYPES ) ) {
			return 2;
		}

		return self::GRID_COLUMNS;
	}

	/**
	 * Returns the style of a grid of posts: its gaps, and two posts per row
	 * from 768px to 980px and one at 767px and below.
	 *
	 * @param Converter $converter Converter.
	 * @return array
	 */
	private static function grid_style( Converter $converter ): array {
		$style   = self::grid_gap( $converter->settings );
		$desktop = self::grid_columns( $converter->column_types() );

		if ( self::GRID_COLUMNS_TABLET !== $desktop ) {
			$style['@tablet']['layout'] = [ 'columnCount' => self::GRID_COLUMNS_TABLET ];
		}

		if ( self::GRID_COLUMNS_PHONE !== $desktop ) {
			$style['@mobile']['layout'] = [ 'columnCount' => self::GRID_COLUMNS_PHONE ];
		}

		return $style;
	}

	/**
	 * Returns the gaps of a grid of posts.
	 *
	 * Divi spaces the columns by its 5.5% gutter. It spaces the rows by a
	 * bottom margin on each card, a percentage of the column width: 5.5% of
	 * the row on desktop, 16.21% of a two-column grid's column on tablets,
	 * and 11.5% of the row on phones, where one column fills the row. The
	 * row is 80% of the viewport, up to the content width. WordPress drops a
	 * block gap with a CSS function, so the desktop gap is the one of a
	 * full-width row, and the tablet and phone gaps are in viewport units.
	 * The last cards keep Divi's 30px bottom margin.
	 *
	 * @param Settings $settings Converter settings.
	 * @return array
	 */
	private static function grid_gap( Settings $settings ): array {
		return [
			'spacing' => [
				'blockGap' => [
					'top'  => round( $settings->content_width * self::GRID_ROW_GAP, 2 ) . 'px',
					'left' => self::GRID_COLUMN_GAP,
				],
				'margin'   => [ 'bottom' => self::GRID_BOTTOM_GAP ],
			],
			'@tablet' => [
				'spacing' => [
					'blockGap' => [
						'top'  => round( self::ROW_WIDTH * self::GRID_ROW_GAP_TABLET, 2 ) . 'vw',
						'left' => self::GRID_COLUMN_GAP,
					],
				],
			],
			'@mobile' => [
				'spacing' => [
					'blockGap' => [
						'top'  => round( self::ROW_WIDTH * self::GRID_ROW_GAP_PHONE, 2 ) . 'vw',
						'left' => self::GRID_COLUMN_GAP,
					],
				],
			],
		];
	}

	/**
	 * Returns the style of a grid card: Divi's white box with a grey border,
	 * and the shadow of older content.
	 *
	 * @param Node    $node    Blog node.
	 * @param Presets $presets Theme presets.
	 * @return array
	 */
	private static function grid_card_style( Node $node, Presets $presets ): array {
		$version = $node->attr( '_builder_version', self::DROP_SHADOW_VERSION );

		// Content saved before Divi 3.0.94 can turn on a shadow below each card.
		$shadow = $node->is_on( 'use_dropshadow' ) && version_compare( $version, self::DROP_SHADOW_END_VERSION, '<' ) ? [ 'shadow' => self::CARD_SHADOW ] : [];

		return $shadow + self::post_border( $node, $presets, '', self::CARD_BORDER ) + [
			'color'   => [ 'background' => $presets->color( '#ffffff' ) ],
			'spacing' => [
				'padding' => [
					'top'    => '19px',
					'right'  => '19px',
					'bottom' => '19px',
					'left'   => '19px',
				],
			],
		];
	}

	/**
	 * Returns the style of a post in the full-width layout: the border that
	 * the `*_fullwidth` border settings set, or an empty array.
	 *
	 * @param Node    $node    Blog node.
	 * @param Presets $presets Theme presets.
	 * @return array
	 */
	private static function fullwidth_post_style( Node $node, Presets $presets ): array {
		return self::post_border( $node, $presets, '_fullwidth', self::FULLWIDTH_BORDER );
	}

	/**
	 * Returns the border style of each listed post: the module's border
	 * settings with a suffix (`_fullwidth` for the list layout), or Divi's
	 * default for the layout. A width of 0 leaves the border out.
	 *
	 * @param Node                  $node     Blog node.
	 * @param Presets               $presets  Theme presets.
	 * @param string                $suffix   Settings suffix: empty for the grid layout, `_fullwidth` for the list layout.
	 * @param array<string, string> $defaults Divi's `width`, `style` and `color` for the layout.
	 * @return array
	 */
	private static function post_border( Node $node, Presets $presets, string $suffix, array $defaults ): array {
		$style = new StyleSet();
		$width = $node->attr( 'border_width_all' . $suffix, $defaults['width'] );

		if ( Values::is_length( $width ) && 0.0 !== (float) $width ) {
			$style->set_value( [ 'border', 'width' ], $width );
			$style->set_value( [ 'border', 'style' ], $node->attr( 'border_style_all' . $suffix, $defaults['style'] ) );
			$style->set_value( [ 'border', 'color' ], $presets->color( $node->attr( 'border_color_all' . $suffix, $defaults['color'] ) ) );
		}

		// Divi stores `linked|top-left|top-right|bottom-right|bottom-left`.
		$radii = explode( '|', $node->attr( 'border_radii' . $suffix ) );

		foreach ( [ 'topLeft', 'topRight', 'bottomRight', 'bottomLeft' ] as $index => $corner ) {
			$radius = trim( $radii[ $index + 1 ] ?? '' );

			if ( '' !== $radius ) {
				$style->set_value( [ 'border', 'radius', $corner ], $radius );
			}
		}

		return $style->to_style();
	}

	/**
	 * Returns the margins and the border radius of a grid card's image. Divi
	 * clips a card that has its own corner settings, also when they are 0, so
	 * the image stops at the inner edge of the card's border.
	 *
	 * @param Node  $node Blog node.
	 * @param array $card Style of the card.
	 * @return array
	 */
	private static function grid_image_style( Node $node, array $card ): array {
		$corners = self::image_corners( $card );
		$margin  = self::GRID_IMAGE_MARGIN;
		$radii   = $node->attr( 'border_radii', self::DEFAULT_RADII );

		if ( self::DEFAULT_RADII !== $radii && 5 === count( explode( '|', $radii ) ) ) {
			foreach ( [ 'top', 'right', 'left' ] as $side ) {
				$margin[ $side ] = '-' . $card['spacing']['padding'][ $side ];
			}
		}

		return [ 'spacing' => [ 'margin' => $margin ] ] + $corners;
	}

	/**
	 * Returns the border radius of a post's image, or an empty array.
	 *
	 * Divi clips a post with rounded corners at the inner edge of its
	 * border, so the image at its top edge is round too. Its radius is the
	 * radius of the post less the width of the border.
	 *
	 * @param array $post Style of the post.
	 * @return array
	 */
	private static function image_corners( array $post ): array {
		$border = $post['border'] ?? [];
		$width  = (string) ( $border['width'] ?? '0px' );
		$inset  = str_ends_with( $width, 'px' ) || is_numeric( $width ) ? (float) $width : 0;
		$radius = [];

		foreach ( [ 'topLeft', 'topRight' ] as $corner ) {
			$value = (string) ( $border['radius'][ $corner ] ?? '' );

			if ( '' === $value || 0.0 === (float) $value ) {
				continue;
			}

			if ( $inset > 0 ) {
				$value = str_ends_with( $value, 'px' ) ? max( 0, (float) $value - $inset ) . 'px' : "calc({$value} - {$inset}px)";
			}

			$radius[ $corner ] = $value;
		}

		return [] !== $radius ? [ 'border' => [ 'radius' => $radius ] ] : [];
	}

	/**
	 * Returns Divi's border settings per side, such as `border_width_top`.
	 *
	 * @return string[]
	 */
	private static function border_sides(): array {
		$sides = [];

		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			foreach ( [ 'width', 'color', 'style' ] as $property ) {
				$sides[] = sprintf( 'border_%s_%s', $property, $side );
			}
		}

		return $sides;
	}

	/**
	 * Returns the page links of the Query Loop.
	 *
	 * Divi prints WP-PageNavi's links when the plugin is active, and its own
	 * older and newer entries links otherwise. With WP-PageNavi, the block
	 * has the previous arrow, the page numbers and the next arrow, at the
	 * right, as Divi aligns them.
	 *
	 * @return array
	 */
	private static function pagination(): array {
		if ( ! function_exists( 'wp_pagenavi' ) ) {
			return Spec::block(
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

		return Spec::block(
			'core/query-pagination',
			[
				'paginationArrow' => 'chevron',
				'showLabel'       => false,
				'className'       => self::PAGENAVI_CLASS,
				'layout'          => [
					'type'           => 'flex',
					'justifyContent' => 'right',
				],
			],
			[
				Spec::block( 'core/query-pagination-previous', [] ),
				Spec::block( 'core/query-pagination-numbers', [] ),
				Spec::block( 'core/query-pagination-next', [] ),
			]
		);
	}
}
