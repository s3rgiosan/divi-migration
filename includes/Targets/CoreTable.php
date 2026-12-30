<?php

namespace S3S\WP\DiviMigration\Targets;

use S3S\WP\DiviMigration\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a table into the core Table block: each cell keeps its tag,
 * content, spans and text alignment, and the caption carries over. The
 * block has no cell widths, so the widths go in its custom CSS, per column.
 */
class CoreTable implements TableTarget {

	/**
	 * {@inheritDoc}
	 */
	public function blocks(): array {
		return [ 'core/table' ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function build( TableData $table ): array {
		$attributes = [];

		foreach ( $table->sections as $section => $rows ) {
			$attributes[ $section ] = array_map(
				fn( array $cells ) => [ 'cells' => array_map( [ $this, 'cell' ], $cells ) ],
				$rows
			);
		}

		if ( '' !== $table->class_name ) {
			$attributes['className'] = $table->class_name;
		}

		$css = self::column_css( $table );

		if ( '' !== $css ) {
			$attributes['style'] = [ 'css' => $css ];
		}

		$caption = trim( $table->caption );

		if ( '' !== $caption ) {
			$attributes['caption'] = $table->caption;
		}

		return Spec::block( 'core/table', $attributes );
	}

	/**
	 * Returns custom CSS with the width of each column, from the first row
	 * that has a cell width and no cell over several columns.
	 *
	 * @param TableData $table Table.
	 * @return string
	 */
	private static function column_css( TableData $table ): string {
		foreach ( array_merge( ...array_values( $table->sections ) ) as $cells ) {
			$widths = array_filter( array_map( [ self::class, 'width' ], $cells ) );
			$spans  = array_filter( $cells, fn( TableCell $cell ) => null !== self::span( $cell->colspan ) );

			if ( [] === $widths || [] !== $spans ) {
				continue;
			}

			$rules = [];

			foreach ( $widths as $index => $width ) {
				$rules[] = sprintf( '& tr > :nth-child(%d){width: %s;}', $index + 1, $width );
			}

			return implode( "\n", $rules );
		}

		return '';
	}

	/**
	 * Returns the width in a cell's inline styles, or an empty string.
	 *
	 * @param TableCell $cell Cell.
	 * @return string
	 */
	private static function width( TableCell $cell ): string {
		$found = preg_match( '/(?:^|;)\s*width\s*:\s*(\d*\.?\d+(?:px|%|em|rem|vw))\s*(?:;|$)/i', $cell->styles, $matches );

		return 1 === $found && (float) $matches[1] > 0 ? strtolower( $matches[1] ) : '';
	}

	/**
	 * Returns a cell's attributes.
	 *
	 * @param TableCell $cell Cell.
	 * @return array
	 */
	private function cell( TableCell $cell ): array {
		$align = 1 === preg_match( '/(?:^|;)\s*text-align\s*:\s*(left|center|right)\s*(?:;|$)/i', $cell->styles, $matches ) ? strtolower( $matches[1] ) : null;

		return array_filter(
			[
				'tag'     => $cell->tag,
				'content' => $cell->content,
				'rowspan' => self::span( $cell->rowspan ),
				'colspan' => self::span( $cell->colspan ),
				'align'   => $align,
			],
			fn( $value ) => null !== $value
		);
	}

	/**
	 * Returns a row or column span as the editor keeps it: a string, or null
	 * for 1, a negative or a missing value.
	 *
	 * @param string $value Attribute value.
	 * @return string|null
	 */
	private static function span( string $value ): ?string {
		$found = preg_match( '/^\s*([+-]?\d+)/', $value, $matches );

		if ( 1 !== $found ) {
			return null;
		}

		$span = (int) $matches[1];

		return $span < 0 || 1 === $span ? null : (string) $span;
	}
}
