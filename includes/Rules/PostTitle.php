<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\DiviText;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a post title module into the post's featured image, title and
 * meta line (author, date, categories and comments count), as the module
 * shows them.
 */
class PostTitle extends Module implements Covered {

	/**
	 * Divi's color of the meta line and its links on a light background.
	 */
	const META_COLOR = '#666666';

	/**
	 * Divi's default date format of the meta line.
	 */
	const DATE_FORMAT = 'M j, Y';

	/**
	 * Class of an h1 title. The theme kit gives it Divi's 26px, 18px at 767px
	 * and below, and 18px in a narrow column. Divi's rules select only h1, so
	 * a title of another level keeps the theme's size for that level.
	 */
	const TITLE_CLASS = 'is-divi-post-title';

	/**
	 * Divi's column types that give the title 18px at every width. Divi's
	 * customizer heading size does not reach the title in these columns.
	 */
	const NARROW_COLUMNS = [ '1_3', '2_5', '1_4', '1_5', '1_6' ];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets   = $converter->presets;
		$align     = $this->alignment( $node, 'text_orientation', $converter )['desktop'];
		$align     = '' !== $align ? $align : 'left';
		$placement = $node->attr( 'featured_placement', 'below' );
		$show      = [];
		$inner     = [];

		foreach ( [ 'featured_image', 'title', 'meta', 'author', 'date', 'categories', 'comments' ] as $setting ) {
			$show[ $setting ] = 'off' !== $node->attr( $setting, 'on' );
		}

		$image = $show['featured_image'] ? [ Spec::block( 'core/post-featured-image', [] ) ] : [];

		if ( 'above' === $placement ) {
			array_push( $inner, ...$image );
		}

		if ( $show['title'] ) {
			$title_style = new StyleSet();
			$this->typography( $node, 'title', $title_style, $presets );

			if ( $node->is_on( 'title_all_caps' ) ) {
				$title_style->set_value( [ 'typography', 'textTransform' ], 'uppercase' );
			}

			$title_style->set_value( [ 'typography', 'textAlign' ], $align );

			// Divi's customizer sets the heading size option on the title at every width; its tablet and phone rules do not reach it.
			$narrow = [] !== array_intersect( Column::class_types( $converter->column_types() ), self::NARROW_COLUMNS );
			$level  = $this->heading_level( $node, 'title_level', 1 );
			$is_h1  = 1 === $level;

			if ( $is_h1 && ! $narrow && [] === array_filter( Values::responsive( $node, 'title_font_size' ) ) ) {
				$title_style->set_value( [ 'typography', 'fontSize' ], self::customizer_size( $converter ) );
			}

			$inner[] = Spec::block(
				'core/post-title',
				[
					'level'     => $level,
					'className' => $is_h1 ? self::TITLE_CLASS : '',
					'style'     => $title_style->to_style(),
				]
			);
		}

		if ( $show['meta'] ) {
			$meta = PostMeta::line(
				[
					$show['author'] ? PostMeta::author( DiviText::translate( 'by' ) . ' %s' ) : [],
					$show['date'] ? PostMeta::date( wp_unslash( $node->attr( 'date_format', self::DATE_FORMAT ) ) ) : [],
					$show['categories'] ? PostMeta::categories() : [],
					$show['comments'] ? PostMeta::comments( self::comments_texts(), true ) : [],
				]
			);

			if ( [] !== $meta ) {
				$meta_style = [];

				// The default dark text color puts the module on a light background, where Divi colors the meta and its links.
				// A meta text color of the module wins over this color in Divi, so the meta keeps the theme color then.
				if ( 'light' !== $node->attr( 'text_color', 'dark' ) && '' === $node->attr( 'meta_text_color' ) ) {
					$meta_color = $presets->color( self::META_COLOR );

					$meta_style['color']    = [ 'text' => $meta_color ];
					$meta_style['elements'] = [ 'link' => [ 'color' => [ 'text' => $meta_color ] ] ];
				}

				$inner[] = Spec::block(
					'core/group',
					[
						'className' => trim( PostMeta::CLASS_NAME . ' ' . ( in_array( $align, [ 'center', 'right' ], true ) ? 'has-text-align-' . $align : '' ) ),
						'style'     => $meta_style,
					],
					$meta
				);
			}
		}

		if ( 'above' !== $placement ) {
			array_push( $inner, ...$image );
		}

		$style = new StyleSet();
		$this->design( $node, $style, $presets, [], $converter );

		$attributes = $this->group_attributes( $node, $style );

		return [ Spec::block( 'core/group', $attributes, $inner ) ];
	}

	/**
	 * Returns the title size of Divi's customizer rule, or an empty string
	 * when the heading size option is the default.
	 *
	 * @param Converter $converter Converter.
	 * @return string
	 */
	private static function customizer_size( Converter $converter ): string {
		$size = $converter->settings->header_rule_sizes( 1.0 )['desktop'];

		return '' !== $size ? $converter->presets->font_size( $size ) : '';
	}

	/**
	 * Returns Divi's comments texts of the meta line for 0, 1 and more
	 * comments. `%s` marks the number.
	 *
	 * @return array{zero: string, one: string, more: string}
	 */
	private static function comments_texts(): array {
		return [
			'zero' => DiviText::translate( '0 comments' ),
			'one'  => DiviText::translate( '1 comment' ),
			'more' => '%s ' . DiviText::translate( 'comments' ),
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage(), $this->typography_coverage( 'title' ), $this->alignment_coverage( 'text_orientation' ) )
				->handled( [ 'featured_placement', 'featured_image', 'title', 'meta', 'author', 'date', 'date_format', 'categories', 'comments', 'title_all_caps', 'title_level' ] ),
		];
	}
}
