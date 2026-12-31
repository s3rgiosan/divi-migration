<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Migrations;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a section into a full-width Group.
 *
 * A regular section uses a constrained layout, so its rows take the theme's
 * content width. A full-width section lets its modules span the page. A
 * specialty section holds columns directly; they become a Columns block.
 * A section with a width, a maximum width or an alignment keeps them through
 * a full-width wrapper Group. A section that holds a row with its own width
 * sets its wide size to 100%, so that row spans the section's content box.
 * In that section, a row with a side margin on tablets or phones sits in a
 * wide-aligned Group, so the margin applies.
 */
class Section extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$is_fullwidth = $node->is_on( 'fullwidth' );
		$role         = $is_fullwidth ? 'section_fullwidth' : 'section';
		$style        = new StyleSet();

		$this->design( $node, $style, $converter->presets, [], $converter );
		$this->custom_css( $node, $style );

		$inner = $node->is_on( 'specialty' )
			? $this->specialty_columns( $node, $converter )
			: $converter->convert_children( $node );

		$attributes = array_merge(
			$this->common_attributes( $node, $converter->settings->class_name( $role ) ),
			[
				'align'  => 'full',
				'layout' => [ 'type' => $is_fullwidth ? 'default' : 'constrained' ],
				'style'  => $style->to_style(),
			]
		);

		$has_sized_row = [] !== array_filter( $inner, [ self::class, 'is_sized' ] );

		/*
		 * Core uses the wide size for every child when the content size is
		 * empty, so the section also names the theme's content size.
		 */
		if ( ! $is_fullwidth && $has_sized_row ) {
			$attributes['layout']['contentSize'] = self::THEME_CONTENT_SIZE;
			$attributes['layout']['wideSize']    = '100%';

			$inner = array_map( [ self::class, 'keep_side_margins' ], $inner );
		}

		$layout = $this->sized_layout( $node );

		if ( [] === $layout ) {
			return [ Spec::block( 'core/group', $attributes, $inner ) ];
		}

		// A section with its own width sits in a full-width Group whose content size is that width.
		unset( $attributes['align'] );

		$wrapper_style = [];

		foreach ( $layout['viewports'] as $state => $viewport_layout ) {
			$wrapper_style[ $state ]['layout'] = $viewport_layout;
		}

		return [
			Spec::block(
				'core/group',
				[
					'align'  => 'full',
					'layout' => $layout['base'],
					'style'  => $wrapper_style,
				],
				[ Spec::block( 'core/group', $attributes, $inner ) ]
			),
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()
			->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->custom_css_coverage() )
			->handled( [ 'fullwidth', 'specialty', 'use_custom_gutter', 'gutter_width', 'padding_mobile', 'padding_top_*', 'padding_right_*', 'padding_bottom_*', 'padding_left_*', 'transparent_background' ] )
			->handled( [ 'padding_1', 'padding_2', 'padding_3' ], Declaration::RESPONSIVE )
			->handled( [ 'inner_width', 'inner_max_width', 'inner_module_alignment' ], Declaration::RESPONSIVE )
			->handled( Migrations::ROW_WIDTH_FIELDS, Declaration::DESKTOP, 'old custom width of the specialty row, read as its inner width' )
			->meta( [ 'alt', 'title_text' ], 'not section settings; Divi does not read them' )
			->meta( [ 'prev_background_color', 'next_background_color' ], 'colors of the neighbouring sections, for section dividers' );

		return [ $tag => $declared ];
	}

	/**
	 * Class of the row of a specialty section. Divi gives this row no
	 * padding, and each inner row its own. The theme kit does the same.
	 */
	const SPECIALTY_CLASS = 'is-divi-specialty-row';

	/**
	 * Converts a specialty section's columns into one Columns block, with
	 * the section's text outside the columns before and after it.
	 *
	 * @param Node      $node      Section node.
	 * @param Converter $converter Converter.
	 * @return array[]
	 */
	private function specialty_columns( Node $node, Converter $converter ): array {
		$gap     = Row::gutter_gap( $node, $converter );
		$text    = Row::outside_text( $node, $converter );
		$columns = ( new Row() )->columns( $node, $converter, $gap );
		$layout  = $this->sized_layout( self::inner_sizing( $node ), true, Row::size_defaults( $converter->settings ) );

		$class_name = trim( $converter->settings->class_name( 'row' ) . ' ' . self::SPECIALTY_CLASS );

		if ( [] === $layout ) {
			$columns_block = Spec::block(
				'core/columns',
				[
					'className' => $class_name,
					'style'     => [ 'spacing' => [ 'blockGap' => Row::gap( $gap ) ] ],
				],
				$columns
			);

			return array_merge( $text['before'], [ $columns_block ], $text['after'] );
		}

		// The specialty row with its own width is a Group that holds the size around the columns, as a row with its own width.
		$attributes = [
			'className' => $class_name,
			'align'     => Row::SIZED_ALIGN,
			'layout'    => $layout['base'],
		];

		foreach ( $layout['viewports'] as $state => $viewport_layout ) {
			$attributes['style'][ $state ]['layout'] = $viewport_layout;
		}

		if ( isset( $layout['base']['contentSize'] ) ) {
			$columns = Row::sized_module_margins( $columns, $gap, $converter->settings->class_name( 'row_inner' ) );
		}

		$columns_block = Spec::block( 'core/columns', [ 'style' => [ 'spacing' => [ 'blockGap' => Row::gap( $gap ) ] ] ], $columns );

		return array_merge( $text['before'], [ Spec::block( 'core/group', $attributes, [ $columns_block ] ) ], $text['after'] );
	}

	/**
	 * Returns a node that holds the width settings of a section's specialty
	 * row under the names `sized_layout()` reads.
	 *
	 * Divi sizes the row of a specialty section with the section's inner
	 * width, inner maximum width and row alignment, per viewport. An inner
	 * width of `auto` is Divi's default, which keeps the row's default width.
	 *
	 * @param Node $node Section node.
	 * @return Node
	 */
	private static function inner_sizing( Node $node ): Node {
		$attrs = [];

		foreach ( [ 'width', 'max_width', 'module_alignment' ] as $name ) {
			foreach ( [ '', '_tablet', '_phone', '_last_edited' ] as $suffix ) {
				$value = $node->attr( 'inner_' . $name . $suffix );

				if ( '' !== $value && 'auto' !== $value ) {
					$attrs[ $name . $suffix ] = $value;
				}
			}
		}

		return new Node( $node->tag, $attrs );
	}

	/**
	 * Whether a block of a section is a wide-aligned row, or a synced pattern
	 * that starts with one. WordPress prints the blocks of a pattern as
	 * children of the section.
	 *
	 * @param array $spec Block spec.
	 * @return bool
	 */
	private static function is_sized( array $spec ): bool {
		if ( 'core/block' !== ( $spec['name'] ?? '' ) ) {
			return Row::SIZED_ALIGN === ( $spec['attributes']['align'] ?? '' );
		}

		$pattern = get_post( (int) ( $spec['attributes']['ref'] ?? 0 ) );
		$blocks  = $pattern instanceof \WP_Post ? parse_blocks( $pattern->post_content ) : [];

		return Row::SIZED_ALIGN === ( $blocks[0]['attrs']['align'] ?? '' );
	}

	/**
	 * Wraps a row that has a side margin on tablets or phones in a
	 * wide-aligned Group, so the margin applies.
	 *
	 * A section with its own content and wide sizes prints `auto !important`
	 * side margins for its children after the children's viewport styles, so
	 * these win over the row's side margins. The wrapper spans the section's
	 * content box. For a row with its own width, the wrapper has the default
	 * layout, which sets no side margins, and the row is not aligned. For
	 * another row, the wrapper has a constrained layout without sizes: the
	 * row gets the theme's content size and centring from the global styles,
	 * which print before the row's viewport styles, as in a section without
	 * sizes.
	 *
	 * @param array $spec Block spec of a row.
	 * @return array
	 */
	private static function keep_side_margins( array $spec ): array {
		$style = $spec['attributes']['style'] ?? [];
		$align = $spec['attributes']['align'] ?? '';

		$has_side_margin = false;

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			$margin = $style[ $state ]['spacing']['margin'] ?? [];

			if ( isset( $margin['left'] ) || isset( $margin['right'] ) ) {
				$has_side_margin = true;
			}
		}

		if ( ! $has_side_margin || ! in_array( $align, [ '', Row::SIZED_ALIGN ], true ) ) {
			return $spec;
		}

		$is_sized = Row::SIZED_ALIGN === $align;

		unset( $spec['attributes']['align'] );

		return Spec::block(
			'core/group',
			[
				'align'  => Row::SIZED_ALIGN,
				'layout' => [ 'type' => $is_sized ? 'default' : 'constrained' ],
			],
			[ $spec ]
		);
	}
}
