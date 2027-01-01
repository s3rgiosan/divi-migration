<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Moves old Divi settings to the settings that Divi 4.9 reads, as Divi's
 * settings migrations do when it renders a module
 * (`includes/builder/module/settings/migration/`).
 *
 * A migration applies to a module whose `_builder_version` is lower than
 * the migration's version. A module without a version counts as 3.0.47, as
 * in Divi. The migrations here:
 *
 * - `OptionsHarmony` (3.0.74): a section's `transparent_background` becomes
 *   a transparent background color, an image's `sticky` becomes
 *   `show_bottom_space` with the opposite value, and centred text in a Text
 *   or Search module also centres the module.
 * - `RowCustomWidthToSizing` (3.22): the custom width of a row, and the
 *   custom width of a section for its specialty row, become width and
 *   maximum width settings.
 * - `OptionsHarmony2` (3.23): an image's `always_center_on_mobile` centres
 *   the image on tablets and phones.
 * - `ColumnOptions` (3.25): the column settings that a row keeps per column
 *   (`bg_img_1`, `padding_top_2`) move to the columns.
 */
class Migrations {

	/**
	 * Version of a module that has no `_builder_version`.
	 */
	const DEFAULT_VERSION = '3.0.47';

	/**
	 * Version of the `OptionsHarmony` migration.
	 */
	const OPTIONS_HARMONY = '3.0.74';

	/**
	 * Version of the `RowCustomWidthToSizing` migration.
	 */
	const ROW_WIDTH = '3.22';

	/**
	 * Version of the `OptionsHarmony2` migration.
	 */
	const OPTIONS_HARMONY_2 = '3.23';

	/**
	 * Version of the `ColumnOptions` migration.
	 */
	const COLUMN_OPTIONS = '3.25';

	/**
	 * Old custom width settings of rows and sections.
	 */
	const ROW_WIDTH_FIELDS = [ 'make_fullwidth', 'use_custom_width', 'width_unit', 'custom_width_px', 'custom_width_percent' ];

	/**
	 * Width and maximum width per gutter width of a full-width row.
	 */
	const FULLWIDTH_WIDTHS = [
		1 => '100%',
		2 => '94%',
		3 => '89%',
		4 => '86%',
	];

	/**
	 * Row settings per column, keyed by the base name on the row, with the
	 * column setting that each one becomes. The row adds `_<column number>`
	 * to the base name, before a `__hover` suffix.
	 */
	const COLUMN_FIELDS = [
		'module_id'                                  => 'module_id',
		'module_class'                               => 'module_class',
		'background_color'                           => 'background_color',
		'bg_img'                                     => 'background_image',
		'background_size'                            => 'background_size',
		'background_position'                        => 'background_position',
		'background_repeat'                          => 'background_repeat',
		'background_blend'                           => 'background_blend',
		'parallax'                                   => 'parallax',
		'parallax_method'                            => 'parallax_method',
		'custom_css_before'                          => 'custom_css_before',
		'custom_css_main'                            => 'custom_css_main_element',
		'custom_css_after'                           => 'custom_css_after',
		'use_background_color_gradient'              => 'use_background_color_gradient',
		'background_color_gradient_type'             => 'background_color_gradient_type',
		'background_color_gradient_direction'        => 'background_color_gradient_direction',
		'background_color_gradient_direction_radial' => 'background_color_gradient_direction_radial',
		'background_color_gradient_start'            => 'background_color_gradient_start',
		'background_color_gradient_end'              => 'background_color_gradient_end',
		'background_color_gradient_start_position'   => 'background_color_gradient_start_position',
		'background_color_gradient_end_position'     => 'background_color_gradient_end_position',
		'background_color_gradient_overlays_image'   => 'background_color_gradient_overlays_image',
		'background_video_mp4'                       => 'background_video_mp4',
		'background_video_webm'                      => 'background_video_webm',
		'background_video_width'                     => 'background_video_width',
		'background_video_height'                    => 'background_video_height',
		'allow_player_pause'                         => 'allow_player_pause',
		'background_video_pause_outside_viewport'    => 'background_video_pause_outside_viewport',
	];

	/**
	 * Row settings per column with a suffix, keyed by the row setting with
	 * `%d` for the column number, with the column setting.
	 */
	const COLUMN_SUFFIXED_FIELDS = [
		'background_color_%d__hover'         => 'background_color__hover',
		'background_color_%d__hover_enabled' => 'background__hover_enabled',
		'padding_%d_tablet'                  => 'custom_padding_tablet',
		'padding_%d_phone'                   => 'custom_padding_phone',
		'padding_%d_last_edited'             => 'custom_padding_last_edited',
	];

	/**
	 * Sides of a column's padding on its row, in the order of Divi's spacing value.
	 */
	const PADDING_SIDES = [ 'top', 'right', 'bottom', 'left' ];

	/**
	 * Most columns a row and an inner row keep settings for.
	 */
	const MAX_COLUMNS = [
		'et_pb_row'       => 6,
		'et_pb_row_inner' => 4,
	];

	/**
	 * Applies the migrations to a node and its descendants.
	 *
	 * @param Node $node Node.
	 * @return void
	 */
	public static function apply( Node $node ): void {
		switch ( $node->tag ) {
			case 'et_pb_section':
				self::transparent_background( $node );
				self::row_width( $node, 'inner_' );
				break;
			case 'et_pb_row':
				self::row_width( $node, '' );
				self::column_options( $node );
				break;
			case 'et_pb_row_inner':
				self::column_options( $node );
				break;
			case 'et_pb_image':
				self::image( $node );
				break;
			case 'et_pb_text':
			case 'et_pb_search':
				self::centred_text( $node );
				break;
		}

		foreach ( $node->children as $child ) {
			self::apply( $child );
		}
	}

	/**
	 * Whether a module is older than a migration.
	 *
	 * @param Node   $node    Module node.
	 * @param string $version Migration version.
	 * @return bool
	 */
	public static function is_before( Node $node, string $version ): bool {
		return version_compare( $node->attr( '_builder_version', self::DEFAULT_VERSION ), $version, '<' );
	}

	/**
	 * Returns the width settings that Divi reads from a row's or section's
	 * old custom width, keyed by setting name, or an empty list when Divi
	 * keeps the current settings.
	 *
	 * With a custom width in pixels, the value is the maximum width. With a
	 * width in percent, it is the width and the maximum width, and the
	 * maximum width is 80% without a value. A full-width row has the width
	 * of its gutter (89% with gutter 3) on desktop and 80% on tablets and
	 * phones, or 100% everywhere with gutter 1.
	 *
	 * @param array<string, string> $attrs Module attributes.
	 * @return array<string, string>
	 */
	public static function custom_width( array $attrs ): array {
		$value = fn( string $name, string $fallback = '' ) => '' !== (string) ( $attrs[ $name ] ?? '' ) ? (string) $attrs[ $name ] : $fallback;

		if ( 'on' === $value( 'use_custom_width' ) ) {
			$percent = 'off' === $value( 'width_unit' );

			if ( $percent ) {
				return [
					'width'     => $value( 'custom_width_percent' ),
					'max_width' => $value( 'custom_width_percent', '80%' ),
				];
			}

			return [ 'max_width' => $value( 'custom_width_px' ) ];
		}

		if ( 'on' !== $value( 'make_fullwidth' ) ) {
			return [];
		}

		$gutter  = (int) $value( 'gutter_width' );
		$desktop = self::FULLWIDTH_WIDTHS[ $gutter ] ?? self::FULLWIDTH_WIDTHS[3];
		$tablet  = 1 === $gutter ? '100%' : '80%';

		return [
			'width'                 => $desktop,
			'max_width'             => $desktop,
			'width_tablet'          => $tablet,
			'max_width_tablet'      => $tablet,
			'width_last_edited'     => 'on|desktop',
			'max_width_last_edited' => 'on|desktop',
		];
	}

	/**
	 * Applies `RowCustomWidthToSizing` to a row, or to a section's specialty
	 * row with the prefix `inner_`.
	 *
	 * @param Node   $node   Row or section node.
	 * @param string $prefix Prefix of the width settings.
	 * @return void
	 */
	private static function row_width( Node $node, string $prefix ): void {
		if ( ! self::is_before( $node, self::ROW_WIDTH ) || [] === array_intersect_key( $node->attrs, array_flip( self::ROW_WIDTH_FIELDS ) ) ) {
			return;
		}

		foreach ( self::custom_width( $node->attrs ) as $name => $value ) {
			$node->attrs[ $prefix . $name ] = $value;
		}
	}

	/**
	 * Applies `ColumnOptions`: the row's settings per column move to its
	 * columns. A column that is older than the migration takes each value
	 * the row has; its own padding wins over the row's. The row keeps none
	 * of them.
	 *
	 * @param Node $row Row or inner row node.
	 * @return void
	 */
	private static function column_options( Node $row ): void {
		if ( ! self::is_before( $row, self::COLUMN_OPTIONS ) ) {
			return;
		}

		$columns = array_values( array_filter( $row->children, fn( Node $child ) => str_starts_with( $child->tag, 'et_pb_column' ) ) );
		$moved   = [];
		$max     = self::MAX_COLUMNS[ $row->tag ];

		for ( $number = 1; $number <= $max; $number++ ) {
			$values = self::row_column_values( $row, $number );

			array_push( $moved, ...array_keys( $values['fields'] ) );

			$column = $columns[ $number - 1 ] ?? null;

			if ( null === $column || ! self::is_before( $column, self::COLUMN_OPTIONS ) ) {
				continue;
			}

			foreach ( $values['settings'] as $name => $value ) {
				if ( '' !== $value ) {
					$column->attrs[ $name ] = $value;
				}
			}

			if ( '' === $column->attr( 'custom_padding' ) && '' !== $values['padding'] ) {
				$column->attrs['custom_padding'] = $values['padding'];
			}
		}

		foreach ( $moved as $name ) {
			unset( $row->attrs[ $name ] );
		}
	}

	/**
	 * Returns a row's settings for one column: the column settings they
	 * become, the combined padding, and the row settings they come from.
	 *
	 * @param Node $row    Row node.
	 * @param int  $number Column number, from 1.
	 * @return array{settings: array<string, string>, padding: string, fields: array<string, true>}
	 */
	private static function row_column_values( Node $row, int $number ): array {
		$settings = [];
		$fields   = [];

		foreach ( self::COLUMN_FIELDS as $base => $column_name ) {
			$name = $base . '_' . $number;

			if ( isset( $row->attrs[ $name ] ) ) {
				$settings[ $column_name ] = $row->attr( $name );
				$fields[ $name ]          = true;
			}
		}

		foreach ( self::COLUMN_SUFFIXED_FIELDS as $pattern => $column_name ) {
			$name = sprintf( $pattern, $number );

			if ( isset( $row->attrs[ $name ] ) ) {
				$settings[ $column_name ] = $row->attr( $name );
				$fields[ $name ]          = true;
			}
		}

		$sides = [];

		foreach ( self::PADDING_SIDES as $side ) {
			$name    = 'padding_' . $side . '_' . $number;
			$sides[] = $row->attr( $name );

			if ( isset( $row->attrs[ $name ] ) ) {
				$fields[ $name ] = true;
			}
		}

		$padding = implode( '|', $sides );

		return [
			'settings' => $settings,
			'padding'  => '|||' === $padding ? '' : $padding,
			'fields'   => $fields,
		];
	}

	/**
	 * Applies `OptionsHarmony` to a section: `transparent_background` on
	 * gives a transparent background color.
	 *
	 * @param Node $node Section node.
	 * @return void
	 */
	private static function transparent_background( Node $node ): void {
		if ( ! self::is_before( $node, self::OPTIONS_HARMONY ) ) {
			return;
		}

		foreach ( [ 'transparent_background', 'transparent_background_fb' ] as $name ) {
			if ( $node->is_on( $name ) ) {
				$node->attrs['background_color'] = 'rgba(255,255,255,0)';
			}
		}
	}

	/**
	 * Applies `OptionsHarmony` to a Text or Search module: centred text also
	 * centres a module that has no alignment of its own.
	 *
	 * @param Node $node Module node.
	 * @return void
	 */
	private static function centred_text( Node $node ): void {
		if ( 'center' === $node->attr( 'text_orientation' ) && '' === $node->attr( 'module_alignment' ) && self::is_before( $node, self::OPTIONS_HARMONY ) ) {
			$node->attrs['module_alignment'] = 'center';
		}
	}

	/**
	 * Applies `OptionsHarmony` and `OptionsHarmony2` to an image: `sticky`
	 * on removes the space below the image, and `always_center_on_mobile`
	 * on centres it at 980px and below.
	 *
	 * @param Node $node Image node.
	 * @return void
	 */
	private static function image( Node $node ): void {
		$sticky = $node->attr( 'sticky' );

		if ( '' !== $sticky && self::is_before( $node, self::OPTIONS_HARMONY ) ) {
			$node->attrs['show_bottom_space'] = 'on' === $sticky ? 'off' : 'on';
		}

		$center = (string) ( $node->attrs['always_center_on_mobile'] ?? '' );

		if ( isset( $node->attrs['always_center_on_mobile'] ) && 'off' !== $center && self::is_before( $node, self::OPTIONS_HARMONY_2 ) ) {
			$node->attrs['align_tablet']      = 'center';
			$node->attrs['align_last_edited'] = 'on|desktop';
		}
	}
}
