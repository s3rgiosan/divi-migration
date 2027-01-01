<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a search module into a Search block with the button inside the
 * field, as Divi shows it, and a hidden label.
 *
 * Divi searches posts and pages. The Search block searches every post type
 * that shows in search results, unless the module excludes pages: then it
 * searches posts only. Excluded categories become a negative `cat` value,
 * which WordPress reads from the search form.
 */
class Search extends Module implements Covered {

	/**
	 * Divi's button color.
	 */
	const BUTTON_COLOR = '#dddddd';

	/**
	 * Divi's border color.
	 */
	const BORDER_COLOR = '#dddddd';

	/**
	 * Divi's button text color.
	 */
	const BUTTON_TEXT_COLOR = '#666666';

	/**
	 * Divi's border width.
	 */
	const BORDER_WIDTH = '1px';

	/**
	 * Divi's corner radius.
	 */
	const BORDER_RADIUS = '3px';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets    = $converter->presets;
		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'label'          => __( 'Search', 'divi-migration' ),
				'showLabel'      => false,
				'placeholder'    => $node->attr( 'placeholder' ),
				'buttonText'     => __( 'Search', 'divi-migration' ),
				'buttonPosition' => 'off' === $node->attr( 'show_button', 'on' ) ? 'no-button' : 'button-inside',
				'query'          => $this->query( $node, $converter ),
			]
		);

		$this->note_unconverted( $node, $converter, 'placeholder color', [ 'placeholder_color' ] );

		$button = $presets->color( $node->attr( 'button_color', self::BUTTON_COLOR ) );

		// The Search block writes custom colors as they are, so a preset goes in its own attribute.
		$attributes = array_replace_recursive(
			$attributes,
			self::color( $button, 'backgroundColor', [ 'color', 'background' ] ),
			self::color( $presets->color( self::BUTTON_TEXT_COLOR ), 'textColor', [ 'color', 'text' ] ),
			$this->border( $node, $presets, $converter )
		);

		// The module's background, spacing and size go on a Group around the block.
		$wrapper = new StyleSet();
		$this->design( $node, $wrapper, $presets, [ 'border' ], $converter );

		return $this->wrap( $node, [ Spec::block( 'core/search', $attributes ) ], $wrapper );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage(), $this->sized_layout_coverage() )
				->handled( [ 'placeholder', 'show_button', 'exclude_pages', 'button_color' ] )
				->partial( [ 'text_orientation' ], Declaration::DESKTOP, 'read only as the alignment of a module saved before Divi 3.0.74' )
				->partial( [ 'exclude_posts' ], Declaration::DESKTOP, 'core cannot search pages only; with pages excluded too, the block searches posts' )
				->partial( [ 'include_categories' ], Declaration::DESKTOP, 'excluded with their child categories' )
				->noted( [ 'placeholder_color' ], 'placeholder color' ),
		];
	}

	/**
	 * Returns the hidden fields of the search form: the post type when the
	 * module excludes pages, and the excluded categories.
	 *
	 * Divi searches posts when pages are excluded, also when posts are
	 * excluded too. WordPress cannot search pages only from a search form,
	 * because pages are not publicly queryable, so that case keeps every
	 * post type and the report notes it.
	 *
	 * @param Node      $node      Module node.
	 * @param Converter $converter Converter, for the report.
	 * @return array<string, string>
	 */
	private function query( Node $node, Converter $converter ): array {
		$query = [];

		if ( $node->is_on( 'exclude_pages' ) ) {
			$query['post_type'] = 'post';
		} elseif ( $node->is_on( 'exclude_posts' ) ) {
			$converter->note( $node->tag, 'not converted: search in pages only' );
		}

		$excluded = [];

		foreach ( explode( ',', $node->attr( 'include_categories' ) ) as $value ) {
			$id = (int) trim( $value );

			if ( $id > 0 ) {
				$excluded[] = '-' . $id;
			}
		}

		if ( [] !== $excluded ) {
			$query['cat'] = implode( ',', array_unique( $excluded ) );
		}

		return $query;
	}

	/**
	 * Returns the border around the field and the button: Divi's 1px gray
	 * border with 3px corners, or the module's border settings.
	 *
	 * @param Node      $node      Module node.
	 * @param Presets   $presets   Theme presets.
	 * @param Converter $converter Converter, for the report.
	 * @return array
	 */
	private function border( Node $node, Presets $presets, Converter $converter ): array {
		$style = new StyleSet();
		$this->design( $node, $style, $presets, [ 'background', 'padding', 'margin', 'height' ], $converter );

		$border     = $style->to_style()['border'] ?? [];
		$attributes = [
			'style' => [
				'border' => [
					'width'  => $border['width'] ?? self::BORDER_WIDTH,
					'style'  => $border['style'] ?? 'solid',
					'radius' => $border['radius'] ?? self::BORDER_RADIUS,
				],
			],
		];

		$color = $border['color'] ?? $presets->color( self::BORDER_COLOR );

		return array_replace_recursive( $attributes, self::color( $color, 'borderColor', [ 'border', 'color' ] ) );
	}

	/**
	 * Returns a color as a preset attribute, such as `backgroundColor`, or as
	 * a custom value in `style`.
	 *
	 * @param string   $color     Color from `Presets::color()`.
	 * @param string   $attribute Preset attribute.
	 * @param string[] $path      Path of the custom value inside `style`.
	 * @return array
	 */
	private static function color( string $color, string $attribute, array $path ): array {
		if ( '' === $color ) {
			return [];
		}

		$slug = self::color_slug( $color );

		if ( '' !== $slug ) {
			return [ $attribute => $slug ];
		}

		return [ 'style' => [ $path[0] => [ $path[1] => $color ] ] ];
	}
}
