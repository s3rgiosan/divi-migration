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
 * wide-aligned Group, so the margin applies. A row with a side margin on
 * desktops sits in a wide-aligned Group that has the margin as its padding.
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

		if ( ! $is_fullwidth ) {
			$inner = array_map( fn( array $spec ) => self::desktop_side_margins( $spec, $converter ), $inner );
		}

		$has_sized_row = [] !== array_filter( $inner, fn( array $spec ) => Row::SIZED_ALIGN === ( $spec['attributes']['align'] ?? '' ) );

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
	 * Wraps a row that has a side margin on desktops in a wide-aligned Group
	 * that shows the margin.
	 *
	 * A constrained layout gives its children `auto !important` side margins,
	 * which win over a block's own margins. So the wrapper has the margin as
	 * its side padding, and its layout puts the row on that side. The left
	 * margin places a row that has both, as CSS does in a page written from
	 * left to right. The wrapper holds the side margins of every viewport.
	 *
	 * A negative margin, a unit that offset_size() does not know, and a row
	 * with its own width stay as they are, with a note.
	 *
	 * @param array     $spec      Block spec of a row.
	 * @param Converter $converter Converter.
	 * @return array
	 */
	private static function desktop_side_margins( array $spec, Converter $converter ): array {
		$style   = $spec['attributes']['style'] ?? [];
		$align   = $spec['attributes']['align'] ?? '';
		$desktop = $style['spacing']['margin'] ?? [];
		$classes = explode( ' ', $spec['attributes']['className'] ?? '' );
		$is_row  = in_array( $converter->settings->class_name( 'row' ), $classes, true );

		if ( ! $is_row || [] === array_diff( [ $desktop['left'] ?? 'auto', $desktop['right'] ?? 'auto' ], [ 'auto' ] ) ) {
			return $spec;
		}

		$places = [];

		foreach ( [ '', '@tablet', '@mobile' ] as $state ) {
			$margin = '' === $state ? $desktop : array_merge( $desktop, $style[ $state ]['spacing']['margin'] ?? [] );
			$place  = '' === $align ? self::row_place( $margin, $converter ) : [];

			if ( [] === $place ) {
				$converter->note( 'et_pb_row', 'not converted: side margin' );

				return $spec;
			}

			$places[ $state ] = $place;
		}

		$wrapper = [
			'align'  => Row::SIZED_ALIGN,
			'layout' => [ 'type' => 'constrained' ] + $places['']['layout'],
			'style'  => [ 'spacing' => [ 'padding' => $places['']['padding'] ] ],
		];

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			$layout  = array_diff_assoc( $places[ $state ]['layout'], $places['']['layout'] );
			$padding = array_diff_assoc( $places[ $state ]['padding'], $places['']['padding'] );

			// The desktop padding also applies at this width, so a side without a margin sets it to 0.
			foreach ( array_diff_key( $places['']['padding'], $places[ $state ]['padding'] ) as $side => $value ) {
				$padding[ $side ] = '0px';
			}

			if ( [] !== $padding ) {
				$wrapper['style'][ $state ]['spacing']['padding'] = $padding;
			}

			if ( [] !== $layout ) {
				$wrapper['style'][ $state ]['layout'] = $layout;
			}
		}

		$spec['attributes']['style'] = self::without_side_margins( $style );

		return Spec::block( 'core/group', $wrapper, [ $spec ] );
	}

	/**
	 * Returns the padding and layout that place a row of Divi's default size
	 * at its side margin.
	 *
	 * On a narrow screen, a right margin can be wider than the space beside
	 * the row. CSS then keeps the width of the row and drops the rest of the
	 * margin, so the padding is at most that space.
	 *
	 * @param array<string, string> $margin    Margin per side.
	 * @param Converter             $converter Converter.
	 * @return array{padding?: array<string, string>, layout?: array<string, string>} Empty when the blocks cannot show the margin.
	 */
	private static function row_place( array $margin, Converter $converter ): array {
		$side   = 'center';
		$offset = '';

		foreach ( [ 'left', 'right' ] as $name ) {
			if ( 'auto' !== ( $margin[ $name ] ?? 'auto' ) ) {
				$side   = $name;
				$offset = $margin[ $name ];
				break;
			}
		}

		$defaults = Row::size_defaults( $converter->settings );
		$width    = self::offset_size( (float) $defaults['width'], '' === $offset ? '0px' : $offset );

		if ( '' === $width ) {
			return [];
		}

		if ( 'right' === $side ) {
			$offset = sprintf( 'min(%s, max(%s%%, 100%% - %s))', $offset, 100 - (float) $defaults['width'], $defaults['max_width'] );
		}

		return [
			'padding' => 'center' === $side ? [] : [ $side => $offset ],
			'layout'  => [
				'contentSize'    => self::smallest_length( [ $width, $defaults['max_width'] ] ),
				'justifyContent' => $side,
			],
		];
	}

	/**
	 * Returns a share of the width of a box, as a length inside its padding.
	 *
	 * @param float  $share   Share of the width with the padding, as a percentage.
	 * @param string $padding Padding on one side.
	 * @return string CSS length, or an empty string for a padding that is negative or has another unit.
	 */
	private static function offset_size( float $share, string $padding ): string {
		if ( 1 !== preg_match( '/^(\d*\.?\d+)(px|em|rem|vw|%)$/D', $padding, $parts ) ) {
			return '';
		}

		$value = (float) $parts[1];

		if ( 0.0 === $value ) {
			return $share . '%';
		}

		if ( '%' === $parts[2] ) {
			return $value < 100 ? round( $share / ( 1 - $value / 100 ), 4 ) . '%' : '';
		}

		return sprintf( 'calc(%s%% + %s%s)', $share, round( $value * $share / 100, 4 ), $parts[2] );
	}

	/**
	 * Removes the side margins of every viewport from a style attribute.
	 *
	 * @param array $style Style attribute.
	 * @return array
	 */
	private static function without_side_margins( array $style ): array {
		unset( $style['spacing']['margin']['left'], $style['spacing']['margin']['right'] );

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			if ( isset( $style[ $state ] ) ) {
				$style[ $state ] = self::without_side_margins( $style[ $state ] );
			}
		}

		if ( [] === ( $style['spacing']['margin'] ?? null ) ) {
			unset( $style['spacing']['margin'] );
		}

		if ( [] === ( $style['spacing'] ?? null ) ) {
			unset( $style['spacing'] );
		}

		return array_filter( $style, fn( mixed $value ) => [] !== $value );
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
