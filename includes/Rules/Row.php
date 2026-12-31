<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Migrations;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a row (or inner row) into a Columns block, or into a Group when
 * the row has a single full-width column. A narrower column alone in its
 * row keeps its width in a Columns block. A row with text outside its
 * columns becomes a Group that holds the text and the Columns block.
 *
 * Column widths follow Divi's grid: a k/n column spans k of n equal units
 * and the k - 1 gutters between them, so its width is f × (100% + gap) - gap.
 * With the gutter as the Columns block's gap, the columns and gaps add up to
 * the full row width.
 */
class Row extends Module implements Covered {

	/**
	 * Divi's space between columns stacked on tablets and phones.
	 */
	const STACKED_GAP = '30px';

	/**
	 * Alignment of a row with its own width.
	 */
	const SIZED_ALIGN = 'wide';

	/**
	 * Class of the Group that places a row of Divi's default width at its
	 * side margin. The theme kit gives the row the whole content column in
	 * the templates with a sidebar.
	 */
	const OFFSET_CLASS = 'is-divi-offset-row';

	/**
	 * Divi column types, mapped to their share of the row.
	 *
	 * The keys are strings; the sniff reads them as numbers with underscore separators.
	 */
	// phpcs:disable Universal.Arrays.DuplicateArrayKey.Found
	const FRACTIONS = [
		'4_4' => 1,
		'1_2' => 1 / 2,
		'1_3' => 1 / 3,
		'2_3' => 2 / 3,
		'1_4' => 1 / 4,
		'3_4' => 3 / 4,
		'1_5' => 1 / 5,
		'2_5' => 2 / 5,
		'3_5' => 3 / 5,
		'4_5' => 4 / 5,
		'1_6' => 1 / 6,
		'5_6' => 5 / 6,
	];
	// phpcs:enable

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$place = 'et_pb_row' === $node->tag ? $this->side_place( $node, $converter ) : [];
		$specs = $this->row( $node, $converter, [] !== $place );

		return [] !== $place ? [ Spec::block( 'core/group', $place, array_map( [ self::class, 'without_placement' ], $specs ) ) ] : $specs;
	}

	/**
	 * Converts a row or an inner row, with its margins on its own block.
	 *
	 * @param Node      $node      Row node.
	 * @param Converter $converter Converter.
	 * @param bool      $is_placed Whether a Group around the row holds its width.
	 * @return array[]
	 */
	private function row( Node $node, Converter $converter, bool $is_placed ): array {
		$role  = 'et_pb_row_inner' === $node->tag ? 'row_inner' : 'row';
		$style = new StyleSet();

		$this->design( $node, $style, $converter->presets, [], $converter );
		$this->custom_css( $node, $style );
		$this->legacy_bottom_padding( $node, $style, $converter->settings );

		$attributes = $this->common_attributes( $node, $converter->settings->class_name( $role ) );
		$columns    = array_values( array_filter( $node->children, fn( Node $child ) => str_starts_with( $child->tag, 'et_pb_column' ) ) );

		$column_count = count( $columns );

		// A narrower column alone in its row keeps its width, so it goes in a Columns block like the columns of a full row.
		$is_full_width = 1 === $column_count && 1.0 === (float) ( self::FRACTIONS[ $columns[0]->attr( 'type', '4_4' ) ] ?? 1 );

		if ( $is_full_width && ! $this->has_design( $columns[0] ) ) {
			// The group stands for the column too, so it keeps the column's class, ID, label and visibility.
			$column_attributes   = $this->common_attributes( $columns[0] );
			$class_name          = trim( ( $attributes['className'] ?? '' ) . ' ' . ( $column_attributes['className'] ?? '' ) );
			$attributes          = array_replace_recursive( $column_attributes, $attributes );
			$attributes['style'] = $style->to_style();

			if ( '' !== $class_name ) {
				$attributes['className'] = $class_name;
			}

			$gap  = self::gutter_gap( $node, $converter );
			$text = self::outside_text( $node, $converter );

			// Divi styles a module by the type of each column around it, also of a column alone in its row.
			$inner = $converter->with_module_gap(
				self::module_gap( $gap, 100 ),
				fn() => $converter->with_column_type( $columns[0]->attr( 'type' ), fn() => $converter->convert_children( $columns[0] ) )
			);

			$sized = $this->sized( $node, $attributes, $converter->settings );
			$size  = $sized['layout']['contentSize'] ?? '';

			// The space between modules applies to the column's own blocks, so the row's text does not count.
			if ( '' !== $size ) {
				$inner = self::module_margins( $inner, self::sized_module_gap( $gap, $is_placed ? '100%' : $size ) );
			}

			$inner = array_merge( $text['before'], $inner, $text['after'] );

			return [ Spec::block( 'core/group', $sized, $inner ) ];
		}

		$gap     = self::gutter_gap( $node, $converter );
		$text    = self::outside_text( $node, $converter );
		$columns = $this->columns( $node, $converter, $gap );
		$sized   = $this->sized( $node, $attributes, $converter->settings );

		$has_text = [] !== $text['before'] || [] !== $text['after'];

		// A row with text outside its columns wraps the text and the columns in a Group that holds the row's settings.
		if ( $sized === $attributes && $has_text ) {
			$attributes['style'] = $style->to_style();

			$columns_block = Spec::block( 'core/columns', [ 'style' => [ 'spacing' => [ 'blockGap' => self::gap( $gap ) ] ] ], $columns );

			return [ Spec::block( 'core/group', $attributes, array_merge( $text['before'], [ $columns_block ], $text['after'] ) ) ];
		}

		if ( $sized === $attributes ) {
			foreach ( self::gap( $gap ) as $side => $value ) {
				$style->set_value( [ 'spacing', 'blockGap', $side ], $value );
			}

			$attributes['style'] = $style->to_style();

			return [ Spec::block( 'core/columns', $attributes, $columns ) ];
		}

		// A row with its own width wraps its columns in a Group that holds the size.
		$sized['style'] = array_replace_recursive( $style->to_style(), $sized['style'] ?? [] );

		// Without a desktop width, the row has the theme's content size on desktop, and the theme's space between modules fits.
		if ( isset( $sized['layout']['contentSize'] ) ) {
			$columns = self::sized_module_margins( $columns, $gap );
		}

		$columns_block = Spec::block( 'core/columns', [ 'style' => [ 'spacing' => [ 'blockGap' => self::gap( $gap ) ] ] ], $columns );

		return [ Spec::block( 'core/group', $sized, array_merge( $text['before'], [ $columns_block ], $text['after'] ) ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()
			->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->custom_css_coverage(), self::column_options_coverage() )
			->handled( [ 'use_custom_gutter', 'gutter_width', 'padding_mobile', 'padding_top_*', 'padding_right_*', 'padding_bottom_*', 'padding_left_*' ] )
			->handled( Migrations::ROW_WIDTH_FIELDS, Declaration::DESKTOP, 'old custom width, read as width and maximum width' )
			->handled( [ 'make_equal' ] )
			->meta( [ 'column_structure' ], 'the type of each column holds its width' )
			->meta( [ 'title_text' ], 'not a row setting; Divi does not read it' );

		return [ $tag => $declared ];
	}

	/**
	 * Returns the column gap of a row or specialty section.
	 *
	 * A custom gutter width of 0 counts as 1. Without a custom gutter, the
	 * site's gutter width applies.
	 *
	 * @param Node      $node      Row or section node.
	 * @param Converter $converter Converter.
	 * @return string Column gap, as a percentage of the row.
	 */
	public static function gutter_gap( Node $node, Converter $converter ): string {
		$width = 0;

		$gutter_width = $node->attr( 'gutter_width' );

		if ( $node->is_on( 'use_custom_gutter' ) && '' !== $gutter_width ) {
			$width = max( 1, (int) $gutter_width );
		}

		return $converter->settings->gutter( $width );
	}

	/**
	 * Returns the block gap of a Columns block: the column gap, and Divi's
	 * space between columns once they stack.
	 *
	 * @param string $gap Column gap, as a percentage of the row.
	 * @return array{top: string, left: string}
	 */
	public static function gap( string $gap ): array {
		return [
			'top'  => self::STACKED_GAP,
			'left' => $gap,
		];
	}

	/**
	 * Returns the space Divi leaves between the modules of a column.
	 *
	 * On desktop it is half the column gap of the row, written as a share of
	 * the column width. At 980px and below it is 30px, or none with no gap.
	 *
	 * @param string $gap   Column gap, as a percentage of the row.
	 * @param float  $width Column width, as a percentage of the row.
	 * @return array{desktop: string, tablet: string, phone: string}
	 */
	public static function module_gap( string $gap, float $width ): array {
		$half = (float) $gap / 2;

		if ( $half <= 0 || $width <= 0 ) {
			return array_fill_keys( [ 'desktop', 'tablet', 'phone' ], '0px' );
		}

		return [
			'desktop' => round( $half / $width * 100, 3 ) . '%',
			'tablet'  => self::STACKED_GAP,
			'phone'   => self::STACKED_GAP,
		];
	}

	/**
	 * Adds Divi's desktop space between modules to the blocks of each column
	 * of a row with its own desktop width (see module_margins()).
	 *
	 * @param array[] $columns Block specs of the columns.
	 * @param string  $gap     Column gap, as a percentage of the row.
	 * @param string  $skip    Class name of blocks that get no space, such as inner rows, or an empty string.
	 * @return array[]
	 */
	public static function sized_module_margins( array $columns, string $gap, string $skip = '' ): array {
		foreach ( $columns as &$column ) {
			$width = (float) ( $column['attributes']['width'] ?? 0 );

			if ( 'core/column' === ( $column['name'] ?? '' ) && $width > 0 ) {
				$column['innerBlocks'] = self::module_margins( $column['innerBlocks'] ?? [], self::module_gap( $gap, $width )['desktop'], $skip );
			}
		}
		unset( $column );

		return $columns;
	}

	/**
	 * Converts a node's column children into Column blocks.
	 *
	 * @param Node      $node      Row or specialty section node.
	 * @param Converter $converter Converter.
	 * @param string    $gap       Column gap, as a percentage of the row.
	 * @return array[]
	 */
	public function columns( Node $node, Converter $converter, string $gap = '' ): array {
		$columns = array_values( array_filter( $node->children, fn( Node $child ) => str_starts_with( $child->tag, 'et_pb_column' ) ) );
		$gap     = '' === $gap ? $converter->settings->gutter( 0 ) : $gap;
		$types   = str_starts_with( $node->tag, 'et_pb_row' ) ? array_map( fn( Node $column ) => $column->attr( 'type', '4_4' ), $columns ) : [];
		$specs   = [];

		foreach ( $columns as $index => $column ) {
			$fraction = self::FRACTIONS[ $column->attr( 'type', '4_4' ) ] ?? 1;
			$width    = round( $fraction * ( 100 + (float) $gap ) - (float) $gap, 4 ) . '%';
			$padding  = $this->legacy_column_padding( $node, $index + 1 );
			$mobile   = 'et_pb_section' === $node->tag ? self::section_column_padding( $node, $index + 1 ) : [];

			$column_specs = $converter->with_row_types(
				$types,
				fn() => $converter->with_module_gap( self::module_gap( $gap, (float) $width ), fn() => $converter->convert_node( $column ) )
			);

			foreach ( $column_specs as &$spec ) {
				if ( 'core/column' === ( $spec['name'] ?? '' ) ) {
					$spec['attributes']['width'] = $width;

					if ( [] !== $padding ) {
						$spec['attributes']['style']['spacing']['padding'] = array_merge( $padding, $spec['attributes']['style']['spacing']['padding'] ?? [] );
					}

					foreach ( $mobile as $state => $sides ) {
						$spec['attributes']['style'][ $state ]['spacing']['padding'] = array_merge( $sides, $spec['attributes']['style'][ $state ]['spacing']['padding'] ?? [] );
					}

					if ( ! $node->is_on( 'make_equal' ) && ! isset( $spec['attributes']['verticalAlignment'] ) && self::has_box( $spec['attributes']['style'] ?? [] ) ) {
						$spec['attributes']['verticalAlignment'] = 'top';
					}
				}
			}
			unset( $spec );

			array_push( $specs, ...$column_specs );
		}

		return $specs;
	}

	/**
	 * Whether a column's style shows its box: a background, a border or
	 * custom CSS, such as a background image.
	 *
	 * Divi floats the columns of a row, so each column is as tall as its
	 * content, unless the row equalizes the column heights. Core stretches
	 * the columns of a row to the same height, so a column whose box shows
	 * is aligned to the top instead.
	 *
	 * @param array $style Style attribute of a Column block.
	 * @return bool
	 */
	private static function has_box( array $style ): bool {
		foreach ( [ $style, $style['@tablet'] ?? [], $style['@mobile'] ?? [] ] as $values ) {
			if ( isset( $values['color']['background'] ) || isset( $values['color']['gradient'] ) || ! empty( $values['background'] ) || ! empty( $values['border'] ) || ! empty( $values['shadow'] ) ) {
				return true;
			}
		}

		return '' !== trim( (string) ( $style['css'] ?? '' ) );
	}

	/**
	 * Returns the text of a row or specialty section outside its columns,
	 * as block specs to put before and after the Columns block.
	 *
	 * A Columns block holds only columns, so text between two columns
	 * follows the Columns block, and the report notes it.
	 *
	 * @param Node      $node      Row or specialty section node.
	 * @param Converter $converter Converter.
	 * @return array{before: array[], after: array[]}
	 */
	public static function outside_text( Node $node, Converter $converter ): array {
		$indexes = array_keys( array_filter( $node->children, fn( Node $child ) => str_starts_with( $child->tag, 'et_pb_column' ) ) );
		$first   = [] !== $indexes ? min( $indexes ) : count( $node->children );
		$last    = [] !== $indexes ? max( $indexes ) : count( $node->children );
		$text    = [
			'before' => [],
			'after'  => [],
		];

		$positions = array_keys( $node->segments );
		sort( $positions );

		foreach ( $positions as $index ) {
			$specs = $converter->text_before( $node, $index );

			if ( [] === $specs ) {
				continue;
			}

			if ( $index <= $first ) {
				array_push( $text['before'], ...$specs );
				continue;
			}

			if ( $index <= $last ) {
				$converter->note( $node->tag, 'text between columns: placed after the columns' );
			}

			array_push( $text['after'], ...$specs );
		}

		return $text;
	}

	/**
	 * Adds a row's own width to its attributes.
	 *
	 * The row is wide-aligned and spans the content box of its section, which
	 * sets its wide size to 100% (see Section). A full-aligned row would also
	 * cover the section's own side padding. The row holds the width as its
	 * content size, so its columns or modules take that width per viewport.
	 * Without a width, the row keeps the section's content size and the
	 * attributes are unchanged.
	 *
	 * @param Node     $node       Row node.
	 * @param array    $attributes Row attributes.
	 * @param Settings $settings   Site settings, for Divi's content width.
	 * @return array
	 */
	private function sized( Node $node, array $attributes, Settings $settings ): array {
		$layout = $this->sized_layout( $node, true, self::size_defaults( $settings ) );

		if ( [] === $layout ) {
			return $attributes;
		}

		$attributes['align']  = self::SIZED_ALIGN;
		$attributes['layout'] = $layout['base'];

		foreach ( $layout['viewports'] as $state => $viewport_layout ) {
			$attributes['style'][ $state ]['layout'] = $viewport_layout;
		}

		return $attributes;
	}

	/**
	 * Returns the attributes of the wide-aligned Group that places a row
	 * with a side margin on desktop as Divi does, or an empty array for a row
	 * that its margins do not move.
	 *
	 * A section has the constrained layout, which sets the side margins of
	 * its children to `auto !important`. The Group replaces the side margins:
	 * its layout holds the row's width and side, and its padding holds the
	 * space at that side. A row with a left margin starts there, also when it
	 * has a right margin, because its width is set. A row with only a right
	 * margin ends there. The row alignment wins over the margins. Each
	 * viewport takes the values of its own settings, and a side without a
	 * value takes the one of the next larger viewport. A negative margin
	 * counts as 0, with a note.
	 *
	 * @param Node      $node      Row node.
	 * @param Converter $converter Converter, for the size defaults and the report.
	 * @return array
	 */
	private function side_place( Node $node, Converter $converter ): array {
		$margins = Values::responsive_spacing( Values::responsive( $node, 'custom_margin' ) );

		if ( ! isset( $margins['desktop']['left'] ) && ! isset( $margins['desktop']['right'] ) ) {
			return [];
		}

		$margins['tablet'] += $margins['desktop'];
		$margins['phone']  += $margins['desktop'];

		$defaults  = self::size_defaults( $converter->settings );
		$default   = self::smallest_length( array_values( $defaults ) );
		$layout    = $this->sized_layout( $node, true, $defaults );
		$alignment = Values::responsive( $node, 'module_alignment' );
		$placed    = [];
		$moves     = false;

		$unconverted = [];

		foreach ( [
			'desktop' => '',
			'tablet'  => '@tablet',
			'phone'   => '@mobile',
		] as $viewport => $state ) {
			$size    = $layout['viewports'][ $state ]['contentSize'] ?? $layout['base']['contentSize'] ?? $default;
			$size    = self::THEME_CONTENT_SIZE === $size ? $default : $size;
			$side    = '' !== $alignment[ $viewport ] ? $alignment[ $viewport ] : $alignment['desktop'];
			$padding = '0px';
			$beside  = '0px';

			if ( ! in_array( $side, [ 'left', 'center', 'right' ], true ) ) {
				$side = 'center';

				foreach ( [ 'left', 'right' ] as $margin_side ) {
					$margin = $margins[ $viewport ][ $margin_side ] ?? 'auto';

					if ( 'auto' === $margin ) {
						continue;
					}

					if ( ! Values::is_length( $margin ) ) {
						$unconverted[ $margin ] = 'not converted: side margin ' . $margin;
						continue;
					}

					if ( (float) $margin < 0 ) {
						$unconverted[ $margin ] = 'side margin ' . $margin . ' set to 0';
						$margin                 = '0px';
					}

					$side    = $margin_side;
					$padding = 'right' === $side ? self::free_space( $margin, $size ) : $margin;

					// The width counts the whole margin: a wider maximum width has no effect where the margin does not fit.
					$beside = '0px' === $padding ? $padding : $margin;
					break;
				}
			}

			$moves            = $moves || 0.0 !== (float) $beside || ( 'center' !== $side && '100%' !== $size );
			$placed[ $state ] = [
				'layout'  => [
					'contentSize'    => self::beside_padding( $size, $beside ),
					'justifyContent' => $side,
				],
				'padding' => [
					'right' => 'right' === $side ? $padding : '0px',
					'left'  => 'left' === $side ? $padding : '0px',
				],
			];
		}

		foreach ( $unconverted as $note ) {
			$converter->note( $node->tag, $note );
		}

		if ( ! $moves ) {
			return [];
		}

		$base  = $placed[''];
		$style = [ 'spacing' => [ 'padding' => $base['padding'] ] ];

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			$state_layout  = array_diff_assoc( $placed[ $state ]['layout'], $base['layout'] );
			$state_padding = array_diff_assoc( $placed[ $state ]['padding'], $base['padding'] );

			if ( [] !== $state_layout ) {
				$style[ $state ]['layout'] = $state_layout;
			}

			if ( [] !== $state_padding ) {
				$style[ $state ]['spacing']['padding'] = $state_padding;
			}
		}

		$place = [
			'align'  => self::SIZED_ALIGN,
			'layout' => [ 'type' => 'constrained' ] + $base['layout'],
			'style'  => $style,
		];

		if ( [] === $layout ) {
			$place['className'] = self::OFFSET_CLASS;
		}

		return $place;
	}

	/**
	 * Returns a right margin, and at most the space that the row's width
	 * leaves. Divi keeps the width of the row and drops the part of the
	 * margin that does not fit. The space beside `min(80%, 1080px)` is
	 * `max(20%, 100% - 1080px)`.
	 *
	 * @param string $margin Right margin.
	 * @param string $size   Row width, such as `min(80%, 1080px)`.
	 * @return string
	 */
	private static function free_space( string $margin, string $size ): string {
		if ( 0.0 === (float) $margin || '100%' === $size ) {
			return '0px';
		}

		$free = array_map(
			fn( string $length ) => str_ends_with( $length, '%' ) ? max( 0, 100 - (float) $length ) . '%' : '100% - ' . $length,
			explode( ', ', preg_replace( '/^min\((.*)\)$/', '$1', $size ) ?? $size )
		);

		return sprintf( 'min(%s, %s)', $margin, 1 === count( $free ) ? $free[0] : 'max(' . implode( ', ', $free ) . ')' );
	}

	/**
	 * Returns a row's width for a Group with padding at one side.
	 *
	 * A percentage of the row counts the width without the padding, so the
	 * padding's share is added: 80% beside 100px is `calc(80% + 80px)`.
	 *
	 * @param string $size    Row width, such as `min(80%, 1080px)`.
	 * @param string $padding Side padding.
	 * @return string
	 */
	private static function beside_padding( string $size, string $padding ): string {
		$amount = (float) $padding;
		$unit   = ltrim( $padding, '-.0123456789' );
		$unit   = '' !== $unit ? $unit : 'px';

		if ( 0.0 === $amount ) {
			return $size;
		}

		return preg_replace_callback(
			'/(\d*\.?\d+)%/',
			function ( array $percent ) use ( $amount, $unit ): string {
				$share = (float) $percent[1] / 100;

				if ( '%' === $unit && $amount >= 100 ) {
					return '100%';
				}

				if ( '%' === $unit ) {
					return round( $share * 100 / ( 1 - $amount / 100 ), 4 ) . '%';
				}

				return sprintf( 'calc(%s + %s%s)', $percent[0], round( $share * $amount, 4 ), $unit );
			},
			$size
		) ?? $size;
	}

	/**
	 * Returns a row block without the side margins, alignment and width that
	 * the Group around it holds.
	 *
	 * @param array $spec Row block.
	 * @return array
	 */
	private static function without_placement( array $spec ): array {
		$style = $spec['attributes']['style'] ?? [];

		unset( $spec['attributes']['align'], $spec['attributes']['layout'] );
		unset( $style['spacing']['margin']['left'], $style['spacing']['margin']['right'] );

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			unset( $style[ $state ]['layout'], $style[ $state ]['spacing']['margin']['left'], $style[ $state ]['spacing']['margin']['right'] );

			$style[ $state ] = self::without_empty( $style[ $state ] ?? [] );
		}

		$style = self::without_empty( $style );

		unset( $spec['attributes']['style'] );

		if ( [] !== $style ) {
			$spec['attributes']['style'] = $style;
		}

		return $spec;
	}

	/**
	 * Returns a style without its empty groups.
	 *
	 * @param array $style Style.
	 * @return array
	 */
	private static function without_empty( array $style ): array {
		if ( [] === ( $style['spacing']['margin'] ?? null ) ) {
			unset( $style['spacing']['margin'] );
		}

		return array_filter( $style, fn( $value ) => [] !== $value );
	}

	/**
	 * Returns Divi's default row size: 80% wide, and at most the site's
	 * content width (1080px by default).
	 *
	 * @param Settings $settings Site settings.
	 * @return array<string, string>
	 */
	public static function size_defaults( Settings $settings ): array {
		return [
			'width'     => '80%',
			'max_width' => $settings->content_width . 'px',
		];
	}

	/**
	 * Returns a column's padding set on its row in Divi's older format,
	 * `padding_<side>_<column number>`, with values in pixels.
	 *
	 * A specialty section renders these settings. A row renders them only
	 * through the ColumnOptions migration, so a row of Divi 3.25 or later
	 * gets no padding from them.
	 *
	 * @param Node $row    Row node.
	 * @param int  $number Column number, from 1.
	 * @return array<string, string>
	 */
	private function legacy_column_padding( Node $row, int $number ): array {
		$padding = [];

		if ( 'et_pb_section' !== $row->tag && ! Migrations::is_before( $row, Migrations::COLUMN_OPTIONS ) ) {
			return $padding;
		}

		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			$value = $row->attr( 'padding_' . $side . '_' . $number );

			if ( '' === $value ) {
				continue;
			}

			$padding[ $side ] = is_numeric( $value ) ? $value . 'px' : $value;
		}

		return $padding;
	}

	/**
	 * Returns the tablet and phone padding that a specialty section sets on
	 * one of its columns, in `padding_<column number>_tablet` and
	 * `padding_<column number>_phone`.
	 *
	 * @param Node $section Section node.
	 * @param int  $number  Column number, from 1.
	 * @return array<string, array<string, string>> Padding per viewport state that has one.
	 */
	private static function section_column_padding( Node $section, int $number ): array {
		$padding = Values::responsive_spacing( Values::responsive( $section, 'padding_' . $number ) );

		return array_filter(
			[
				'@tablet' => $padding['tablet'],
				'@mobile' => $padding['phone'],
			]
		);
	}

	/**
	 * Adds the bottom padding of a row's padding in Divi's older two-part
	 * format, `top|bottom`.
	 *
	 * Divi renders a row's custom padding twice. Its shared padding rule reads
	 * the parts as top, right, bottom and left, so two parts set the top and
	 * right padding at every width. Its row rule reads two parts as the top
	 * and bottom padding, which adds the bottom padding. Older content sets
	 * `padding_mobile="off"` on a row: when the row has no tablet or phone
	 * padding, the row rule applies at 981px and up only, and at 980px and
	 * below the row gets Divi's row height at the bottom.
	 *
	 * @param Node     $node     Row node.
	 * @param StyleSet $style    Row styles.
	 * @param Settings $settings Converter settings.
	 * @return void
	 */
	private function legacy_bottom_padding( Node $node, StyleSet $style, Settings $settings ): void {
		$parts      = explode( '|', $node->attr( 'custom_padding' ) );
		$part_count = count( $parts );

		if ( 2 !== $part_count ) {
			return;
		}

		$bottom = Values::spacing( '||' . $parts[1] )['bottom'] ?? '';

		if ( '' === $bottom ) {
			return;
		}

		$is_responsive   = str_starts_with( $node->attr( 'custom_padding_last_edited' ), 'on' );
		$mobile_padding  = $node->attr( 'padding_mobile' );
		$is_desktop_only = 'off' === $mobile_padding && ! $is_responsive;
		$path            = [ 'spacing', 'padding', 'bottom' ];

		if ( ! $is_desktop_only ) {
			$style->set_value( $path, $bottom );
			return;
		}

		$style->set(
			$path,
			[
				'desktop' => $bottom,
				'tablet'  => $settings->row_heights['tablet'] . 'px',
				'phone'   => $settings->row_heights['phone'] . 'px',
			]
		);
	}

	/**
	 * Returns the space between the modules of a one-column row with its own
	 * width.
	 *
	 * The modules' containing block is the row Group, which spans the
	 * section, so a percentage margin resolves against the section's width.
	 * A row in a Group that holds its width is as wide as its content, so
	 * its size is 100%.
	 * The desktop space is half the column gap times the row's content size.
	 *
	 * @param string $gap  Column gap, as a percentage of the row.
	 * @param string $size Row's content size, such as `800px` or `min(60%, 800px)`.
	 * @return string Desktop space between modules.
	 */
	private static function sized_module_gap( string $gap, string $size ): string {
		$share = round( (float) $gap / 200, 5 );

		if ( $share <= 0 ) {
			return '0px';
		}

		return sprintf( 'calc(%s * %s)', $size, $share );
	}

	/**
	 * Adds Divi's space between modules to each block but the last of a
	 * column, as a bottom margin per viewport.
	 *
	 * The theme's stylesheet spaces modules by the theme's content size. A
	 * row with its own width needs its own space on desktop, so the blocks
	 * of such a row get it as their style. The inline desktop margin also
	 * applies on tablets and phones, so those get Divi's 30px. A block with
	 * its own bottom margin keeps it, as in Divi, and so does a bottom
	 * margin for tablets or phones. A block without bottom margin support,
	 * such as Custom HTML or a synced pattern, and a spec that is not a
	 * block keep the theme's space.
	 *
	 * @param array[] $specs   Block specs of a column.
	 * @param string  $desktop Desktop space between modules.
	 * @param string  $skip    Class name of blocks that get no space, or an empty string.
	 * @return array[]
	 */
	private static function module_margins( array $specs, string $desktop, string $skip = '' ): array {
		$last = array_key_last( $specs );

		foreach ( $specs as $index => &$spec ) {
			if ( $index === $last || isset( $spec['attributes']['style']['spacing']['margin']['bottom'] ) || ! self::has_bottom_margin( $spec ) ) {
				continue;
			}

			if ( '' !== $skip && in_array( $skip, explode( ' ', $spec['attributes']['className'] ?? '' ), true ) ) {
				continue;
			}

			$spec['attributes']['style']['spacing']['margin']['bottom'] = $desktop;

			foreach ( [ '@tablet', '@mobile' ] as $state ) {
				if ( ! isset( $spec['attributes']['style'][ $state ]['spacing']['margin']['bottom'] ) ) {
					$spec['attributes']['style'][ $state ]['spacing']['margin']['bottom'] = self::STACKED_GAP;
				}
			}
		}
		unset( $spec );

		return $specs;
	}

	/**
	 * Whether a spec is a block whose type supports a bottom margin.
	 *
	 * The margin support is `true` or a list of sides.
	 *
	 * @param array $spec Block spec.
	 * @return bool
	 */
	private static function has_bottom_margin( array $spec ): bool {
		$name = $spec['name'] ?? '';

		if ( '' === $name ) {
			return false;
		}

		$type    = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$support = block_has_support( $type, [ 'spacing', 'margin' ] );

		return true === $support || ( is_array( $support ) && in_array( 'bottom', $support, true ) );
	}

	/**
	 * Whether a column has its own background, spacing or border.
	 *
	 * @param Node $column Column node.
	 * @return bool
	 */
	private function has_design( Node $column ): bool {
		$style = new StyleSet();
		$this->design( $column, $style, new Presets() );
		$this->custom_css( $column, $style );
		return ! $style->is_empty();
	}

	/**
	 * Declares the settings a row keeps per column, which move to the
	 * columns (see Migrations).
	 *
	 * @return Declaration
	 */
	private static function column_options_coverage(): Declaration {
		$families = [
			'handled' => [ 'module_id', 'module_class', 'background_color', 'bg_img', 'background_size', 'background_position', 'background_repeat', 'parallax', 'custom_css_before', 'custom_css_main', 'custom_css_after' ],
			'partial' => [ 'parallax_method' ],
			'noted'   => [ 'use_background_color_gradient' ],
			'padding' => [ 'padding' ],
		];
		$names    = array_fill_keys( array_keys( $families ), [] );

		for ( $number = 1; $number <= Migrations::MAX_COLUMNS['et_pb_row']; $number++ ) {
			foreach ( $families as $status => $bases ) {
				foreach ( $bases as $base ) {
					$names[ $status ][] = $base . '_' . $number;
				}
			}
		}

		return ( new Declaration() )
			->handled( $names['handled'], Declaration::DESKTOP, 'column setting, applied to the column' )
			->handled( $names['padding'], Declaration::RESPONSIVE, 'column padding, applied to the column' )
			->partial( $names['partial'], Declaration::DESKTOP, 'both methods give a fixed background image; Divi\'s default method moves the image with a script' )
			->noted( $names['noted'], 'background gradient' );
	}
}
