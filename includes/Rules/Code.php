<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a code module into a Custom HTML block, or a Shortcode block when
 * the code is a single shortcode.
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
		$code = trim( $node->content );

		if ( '' === $code ) {
			return [];
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [], $converter );

		$specs = 1 === preg_match( '/^\[[^\[\]]+\](?:[^\[]*\[\/[^\]]+\])?$/s', $code )
			? [ Spec::block( 'core/shortcode', [ 'text' => $code ] ) ]
			: [ Spec::block( 'core/html', [ 'content' => self::straight_quotes( $code ) ] ) ];

		return $this->wrap( $node, $specs, $style, $this->common_attributes( $node ) );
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

		if ( ! preg_match_all( $pattern, $code, $matches, PREG_OFFSET_CAPTURE ) ) {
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
