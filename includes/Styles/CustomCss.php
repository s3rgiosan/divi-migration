<?php

namespace S3S\WP\DiviMigration\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the custom CSS of a block (`style.css`).
 *
 * WordPress reads the declarations before the first `&` as the block's own
 * declarations, and each `&<selector>{…}` after it as a nested rule
 * (`WP_Theme_JSON::process_blocks_custom_css()`). So the block's own
 * declarations must come first.
 */
final class CustomCss {

	/**
	 * Joins pieces of custom CSS: the block's own declarations of every
	 * piece first, then the nested rules of every piece.
	 *
	 * @param string ...$pieces Custom CSS pieces.
	 * @return string
	 */
	public static function join( string ...$pieces ): string {
		$own    = [];
		$nested = [];

		foreach ( $pieces as $piece ) {
			$at = strpos( $piece, '&' );

			$own[]    = trim( false === $at ? $piece : substr( $piece, 0, $at ) );
			$nested[] = false === $at ? '' : trim( substr( $piece, $at ) );
		}

		return implode( "\n", array_filter( [ ...$own, ...$nested ], fn( string $part ) => '' !== $part ) );
	}

	/**
	 * Returns a nested hover rule for CSS declarations. Each declaration is
	 * `!important`, so it wins over the block's inline styles and preset
	 * color classes.
	 *
	 * @param array<string, string> $declarations CSS declarations keyed by property.
	 * @return string
	 */
	public static function hover( array $declarations ): string {
		$rules = [];

		foreach ( $declarations as $property => $value ) {
			$value = trim( (string) $value );

			if ( '' !== $value ) {
				$rules[] = sprintf( '%s: %s !important;', $property, $value );
			}
		}

		return [] === $rules ? '' : '&:hover{' . implode( ' ', $rules ) . '}';
	}
}
