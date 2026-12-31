<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Divi's grid of items (`.et_pb_grid_item`), which the gallery and the
 * portfolio modules use: the items per row and the space between them on
 * desktops, by the type of the column that holds the module.
 */
trait GridItems {

	/**
	 * Divi's grid rules, by column type, in the order of Divi's style sheet:
	 * a later rule wins when the module sits in nested columns. Each rule
	 * holds the column type, the items per row on desktops, and the space
	 * between items in percent of the column width for gutter widths 1 to 4.
	 *
	 * @var array<int, array{0: string, 1: int, 2: float[]}>
	 */
	private static array $grid_item_rules = [
		[ '4_4', 4, [ 0, 3, 5.5, 8 ] ],
		[ '3_4', 3, [ 0, 4.04, 7.47, 10.959 ] ],
		[ '2_3', 2, [ 0, 4.569, 8.483, 12.5 ] ],
		[ '3_5', 2, [ 0, 5.102, 9.516, 14.085 ] ],
		[ '1_2', 2, [ 0, 6.186, 11.64, 17.391 ] ],
		[ '2_5', 1, [ 0, 7.853, 14.986, 22.727 ] ],
		[ '1_3', 1, [ 0, 9.574, 18.539, 28.571 ] ],
		[ '1_4', 1, [ 0, 13.187, 26.347, 42.105 ] ],
		[ '1_5', 1, [ 0, 17.045, 35.256, 58.824 ] ],
		[ '1_6', 1, [ 0, 21.176, 45.517, 80 ] ],
	];

	/**
	 * Column types of the rows whose narrow columns show one item per row at
	 * 980px and below, with a larger space between the items.
	 *
	 * @var string[]
	 */
	private static array $narrow_item_rows = [
		'1-2 1-4 1-4',
		'1-4 1-4',
		'1-4 1-4 1-2',
		'1-4 1-4 1-4 1-4',
		'1-5 1-5 3-5',
		'3-5 1-5 1-5',
		'1-5 1-5 1-5 1-5 1-5',
		'1-2 1-6 1-6 1-6',
		'1-6 1-6 1-6',
		'1-6 1-6 1-6 1-2',
		'1-6 1-6 1-6 1-6',
		'1-6 1-6 1-6 1-6 1-6 1-6',
	];

	/**
	 * Returns the Divi rule that sets the grid, from the types of the
	 * columns that hold the module, innermost last. A module outside a
	 * column, or in columns of other types, follows the full-width rule.
	 *
	 * @param string[] $types Column types, such as `4_4`.
	 * @return array{0: string, 1: int, 2: float[]}
	 */
	private static function grid_item_rule( array $types ): array {
		$found = self::$grid_item_rules[0];

		foreach ( self::$grid_item_rules as $rule ) {
			if ( in_array( $rule[0], $types, true ) ) {
				$found = $rule;
			}
		}

		return $found;
	}

	/**
	 * Returns the items per row on desktops.
	 *
	 * @param string[] $types Column types, innermost last.
	 * @return int
	 */
	protected static function grid_item_columns( array $types ): int {
		return self::grid_item_rule( $types )[1];
	}

	/**
	 * Returns the space that the last row of a gallery grid leaves below it,
	 * per viewport, in percent of the column width.
	 *
	 * Each item has a bottom margin. On desktops, Divi removes the margin of
	 * the last row when the grid has more than one item per row and is the
	 * last module of its column. On phones, the theme kit gives the custom
	 * property Divi's smaller space from 480px up.
	 *
	 * @param Converter $converter Converter, for the columns around the module.
	 * @return array{desktop: string, tablet: string, phone: string}
	 */
	protected static function grid_end_space( Converter $converter ): array {
		[ , $columns, $gaps ] = self::grid_item_rule( $converter->column_types() );

		$gutter = $converter->settings->gutter_width;

		if ( 1 === $gutter ) {
			return array_fill_keys( [ 'desktop', 'tablet', 'phone' ], '' );
		}

		$row       = str_replace( '_', '-', implode( ' ', $converter->row_types() ) );
		$is_narrow = in_array( $row, self::$narrow_item_rows, true ) && in_array( ( $converter->column_types()[ array_key_last( $converter->column_types() ) ] ?? '' ), [ '1_4', '1_5', '1_6' ], true );

		return [
			'desktop' => $columns > 1 && $converter->is_last_child() ? '' : ( $gaps[ $gutter - 1 ] ?? $gaps[2] ) . '%',
			'tablet'  => $is_narrow ? '11.5%' : '7.5%',
			'phone'   => $is_narrow ? '11.5%' : 'var(--divi-gallery-end-space, 11.5%)',
		];
	}

	/**
	 * Returns the block gap of the grid: the space between columns in
	 * percent, and the space between rows in pixels.
	 *
	 * Divi spaces the items with margins in percent of the column width.
	 * A percentage row gap has no effect in a grid or flex container, so the
	 * row gap is the margin of a column of the content width and the
	 * column's share of it.
	 *
	 * @param string[] $types    Column types, innermost last.
	 * @param Settings $settings Converter settings.
	 * @return array{top?: string, left?: string}
	 */
	protected static function grid_item_gap( array $types, Settings $settings ): array {
		[ $type, $columns, $gaps ] = self::grid_item_rule( $types );

		$percent = (float) ( $gaps[ $settings->gutter_width - 1 ] ?? $gaps[2] );

		if ( 0.0 === $percent ) {
			return [
				'top'  => '0px',
				'left' => '0px',
			];
		}

		[ $numerator, $denominator ] = array_map( 'intval', explode( '_', $type ) );

		$column_width = $settings->content_width * $numerator / $denominator;
		$gap          = [ 'top' => round( $column_width * $percent / 100, 2 ) . 'px' ];

		if ( $columns > 1 ) {
			$gap['left'] = $percent . '%';
		}

		return $gap;
	}
}
