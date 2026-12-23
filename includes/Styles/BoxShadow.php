<?php

namespace S3S\WP\DiviMigration\Styles;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Targets\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Divi's box shadow settings of a module.
 *
 * Divi prints `box-shadow: <position> <horizontal> <vertical> <blur>
 * <spread> <color>`. Each length and the position default to the value of
 * the shadow style (`preset1` to `preset7`), and the color defaults to
 * `rgba(0,0,0,0.3)`. A set value replaces the style's value.
 */
final class BoxShadow {

	/**
	 * Divi's shadow styles: horizontal, vertical, blur and spread lengths,
	 * and the position.
	 */
	const PRESETS = [
		'preset1' => [ '0px', '2px', '18px', '0px', 'outer' ],
		'preset2' => [ '6px', '6px', '18px', '0px', 'outer' ],
		'preset3' => [ '0px', '12px', '18px', '-6px', 'outer' ],
		'preset4' => [ '10px', '10px', '0px', '0px', 'outer' ],
		'preset5' => [ '0px', '6px', '0px', '10px', 'outer' ],
		'preset6' => [ '0px', '0px', '18px', '0px', 'inner' ],
		'preset7' => [ '10px', '10px', '0px', '0px', 'inner' ],
	];

	/**
	 * Length settings, in Divi's order.
	 */
	const LENGTHS = [ 'box_shadow_horizontal', 'box_shadow_vertical', 'box_shadow_blur', 'box_shadow_spread' ];

	/**
	 * Default shadow color.
	 */
	const COLOR = 'rgba(0,0,0,0.3)';

	/**
	 * Settings of a box shadow: style, lengths, color and position.
	 */
	const SETTINGS = [ 'box_shadow_style', 'box_shadow_horizontal', 'box_shadow_vertical', 'box_shadow_blur', 'box_shadow_spread', 'box_shadow_color', 'box_shadow_position' ];

	/**
	 * Returns the desktop box shadow of a module as a CSS `box-shadow`
	 * value, or an empty string without a shadow. An inner shadow starts
	 * with `inset`.
	 *
	 * @param Node    $node    Module node.
	 * @param Presets $presets Theme presets.
	 * @return string
	 */
	public static function value( Node $node, Presets $presets ): string {
		$style = $node->attr( 'box_shadow_style' );

		if ( ! isset( self::PRESETS[ $style ] ) ) {
			return '';
		}

		$parts = [];

		foreach ( self::LENGTHS as $index => $setting ) {
			$value   = trim( $node->attr( $setting ) );
			$parts[] = self::is_length( $value ) ? $value : self::PRESETS[ $style ][ $index ];
		}

		$color = trim( $node->attr( 'box_shadow_color' ) );
		$color = self::is_color( $color ) ? $color : self::COLOR;

		// The presets return an empty string for a transparent color.
		$preset  = $presets->color( $color );
		$parts[] = '' !== $preset ? Css::color( $preset ) : 'transparent';

		$position = $node->attr( 'box_shadow_position' );
		$position = in_array( $position, [ 'outer', 'inner' ], true ) ? $position : self::PRESETS[ $style ][4];

		return ( 'inner' === $position ? 'inset ' : '' ) . implode( ' ', $parts );
	}

	/**
	 * Whether a value is a length that Divi's shadow fields accept.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_length( string $value ): bool {
		return 1 === preg_match( '/^-?(?:\d+(?:\.\d+)?|\.\d+)(?:em|rem|px|cm|mm|in|pt|pc|ex|vh|vw)$|^-?0$/D', $value );
	}

	/**
	 * Whether a value is a hex, `rgb()`, `rgba()`, `hsl()` or `hsla()` color,
	 * or a color keyword.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_color( string $value ): bool {
		return 1 === preg_match( '/^#[0-9a-f]{3,8}$|^(?:rgba?|hsla?)\([\d\s.,%]+\)$|^[a-z]+$/iD', $value );
	}
}
