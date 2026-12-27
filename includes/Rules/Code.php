<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a code module into a Custom HTML block, or a Shortcode block in a
 * Group when the code is a single shortcode. An empty code module becomes an
 * empty Group.
 *
 * Shortcodes inside HTML still render, since WordPress runs shortcodes on the
 * post content after rendering its blocks. The quotes in the text of the HTML
 * are escaped, so they stay straight.
 */
class Code extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$code  = trim( $node->content );
		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [], $converter );

		// Divi prints an empty code module as an element too, so the module before it keeps the space below it.
		if ( '' === $code ) {
			$wrapped = $this->wrap( $node, [], $style, $this->common_attributes( $node ) );

			return [] !== $wrapped ? $wrapped : [ Spec::block( 'core/group', [ 'layout' => [ 'type' => 'default' ] ] ) ];
		}

		$shortcode = 1 === preg_match( '/^\[[^\[\]]+\](?:[^\[]*\[\/[^\]]+\])?$/s', $code );
		$specs     = $shortcode
			? [ Spec::block( 'core/shortcode', [ 'text' => $code ] ) ]
			: [ Spec::block( 'core/html', [ 'content' => self::straight_quotes( $code ) ] ) ];
		$wrapped   = $this->wrap( $node, $specs, $style, $this->common_attributes( $node ) );

		/*
		 * Divi prints a code module in its own element, also when its
		 * shortcode prints nothing. A Shortcode block has no element of its
		 * own, so a Group holds it: the module before it keeps the space below
		 * it, and the module stays one element when the shortcode prints many.
		 */
		if ( $shortcode && 'core/group' !== $wrapped[0]['name'] ) {
			return [ Spec::block( 'core/group', [ 'layout' => [ 'type' => 'default' ] ], $specs ) ];
		}

		return $wrapped;
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [ $tag => $this->common_coverage()->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->body_coverage() ) ];
	}

	/**
	 * Escapes the quotes in the text of the code, so wptexturize keeps them
	 * straight, as in Divi, which turns wptexturize off for code modules.
	 *
	 * Tags, comments, shortcodes, the contents of script, style, pre, code
	 * and textarea elements, and the contents of registered shortcodes that
	 * wptexturize skips (`no_texturize_shortcodes`) stay as they are. Other
	 * wptexturize changes, such as dashes and ellipses, still apply.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function straight_quotes( string $code ): string {
		/** This filter is documented in wp-includes/formatting.php */
		$skipped = array_filter( (array) apply_filters( 'no_texturize_shortcodes', [ 'code' ] ), fn( $name ) => is_string( $name ) && shortcode_exists( $name ) );
		$skipped = implode( '|', array_map( fn( string $name ) => preg_quote( $name, '#' ), $skipped ) );
		$pattern = '#<!--.*?-->|<(script|style|pre|code|textarea)\b.*?</\1\s*>|<[^>]*>'
			. ( '' !== $skipped ? '|\[(?<name>' . $skipped . ')(?=[\s\]/])[^\[\]]*\].*?\[/\k<name>\]' : '' )
			. '|\[[^\[\]]*\]#is';

		$found = preg_match_all( $pattern, $code, $matches, PREG_OFFSET_CAPTURE );

		// When the pattern fails, the parts to keep are unknown, so no quote changes.
		if ( false === $found ) {
			return $code;
		}

		if ( 0 === $found ) {
			return self::escape_quotes( $code );
		}

		$result = '';
		$offset = 0;

		foreach ( $matches[0] as [ $kept, $start ] ) {
			$result .= self::escape_quotes( substr( $code, $offset, $start - $offset ) ) . $kept;
			$offset  = $start + strlen( $kept );
		}

		return $result . self::escape_quotes( substr( $code, $offset ) );
	}

	/**
	 * Replaces the double and single quotes of a text with HTML entities.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape_quotes( string $text ): string {
		return str_replace( [ '"', "'" ], [ '&quot;', '&#039;' ], $text );
	}
}
