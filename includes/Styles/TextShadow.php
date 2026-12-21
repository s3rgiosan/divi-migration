<?php

namespace S3S\WP\DiviMigration\Styles;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Targets\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Divi's text shadow settings of a text group, such as `header`.
 *
 * Divi prints `text-shadow: <horizontal> <vertical> <blur> <color>`. Each
 * length defaults to the value of the shadow style (`preset1` to
 * `preset5`), and the color defaults to `rgba(0,0,0,0.4)`. The theme kit
 * holds one class per style, `has-divi-text-shadow-<style>`, that reads the
 * color and the lengths from custom properties. A block gets the class, and
 * per-block custom CSS sets the color and each length that differs from the
 * style.
 */
final class TextShadow {

	/**
	 * Divi's shadow styles: horizontal, vertical and blur lengths.
	 */
	const PRESETS = [
		'preset1' => [ '0em', '0.1em', '0.1em' ],
		'preset2' => [ '0.08em', '0.08em', '0.08em' ],
		'preset3' => [ '0em', '0em', '0.3em' ],
		'preset4' => [ '0em', '0.08em', '0em' ],
		'preset5' => [ '0.08em', '0.08em', '0em' ],
	];

	/**
	 * Length settings, in Divi's order, mapped to the kit's custom properties.
	 */
	const LENGTHS = [
		'horizontal_length' => '--divi-text-shadow-x',
		'vertical_length'   => '--divi-text-shadow-y',
		'blur_strength'     => '--divi-text-shadow-blur',
	];

	/**
	 * The kit's custom property of the shadow color.
	 */
	const COLOR_PROPERTY = '--divi-text-shadow-color';

	/**
	 * Prefix of the kit's text shadow classes.
	 */
	const CLASS_PREFIX = 'has-divi-text-shadow-';

	/**
	 * Settings of a text shadow, after the prefix: style, lengths and color.
	 */
	const SETTINGS = [ 'text_shadow_style', 'text_shadow_horizontal_length', 'text_shadow_vertical_length', 'text_shadow_blur_strength', 'text_shadow_color' ];

	/**
	 * Returns the block attributes of a text group's shadow: the kit class
	 * and the custom CSS, or an empty list without a shadow.
	 *
	 * @param Node    $node    Module node.
	 * @param string  $prefix  Text group, such as `header`, or an empty string for the module's text shadow.
	 * @param Presets $presets Theme presets.
	 * @return array{className?: string, style?: array{css: string}}
	 */
	public static function attributes( Node $node, string $prefix, Presets $presets ): array {
		$name  = self::name( $prefix );
		$style = $node->attr( $name . 'text_shadow_style' );

		if ( ! isset( self::PRESETS[ $style ] ) ) {
			return [];
		}

		$declarations = [];
		$index        = 0;

		foreach ( self::LENGTHS as $setting => $property ) {
			$value = trim( $node->attr( $name . 'text_shadow_' . $setting ) );

			if ( self::is_length( $value ) && $value !== self::PRESETS[ $style ][ $index ] ) {
				$declarations[] = sprintf( '%s: %s;', $property, $value );
			}

			++$index;
		}

		$color = trim( $node->attr( $name . 'text_shadow_color' ) );

		if ( self::is_color( $color ) ) {
			// The presets return an empty string for a transparent color.
			$preset         = $presets->color( $color );
			$declarations[] = sprintf( '%s: %s;', self::COLOR_PROPERTY, '' !== $preset ? Css::color( $preset ) : 'transparent' );
		}

		$attributes = [ 'className' => self::CLASS_PREFIX . $style ];

		if ( [] !== $declarations ) {
			$attributes['style']['css'] = implode( ' ', $declarations );
		}

		return $attributes;
	}

	/**
	 * Returns the setting names of a text group's shadow.
	 *
	 * @param string $prefix Text group, such as `header`, or an empty string.
	 * @return string[]
	 */
	public static function settings( string $prefix ): array {
		return array_map( fn( string $setting ) => self::name( $prefix ) . $setting, self::SETTINGS );
	}

	/**
	 * Returns the prefix of a text group's shadow settings.
	 *
	 * @param string $prefix Text group, or an empty string.
	 * @return string
	 */
	private static function name( string $prefix ): string {
		return '' === $prefix ? '' : $prefix . '_';
	}

	/**
	 * Whether a value is a length that Divi's shadow fields accept.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_length( string $value ): bool {
		return 1 === preg_match( '/^-?(?:\d+(?:\.\d+)?|\.\d+)(?:em|rem|px|cm|mm|in|pt|pc|ex|vh|vw)$|^0$/D', $value );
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
