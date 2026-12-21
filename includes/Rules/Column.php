<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a column into a Column block. The row rule sets its width.
 *
 * Divi hides an empty column at 980px and below, so the Column block of an
 * empty column is hidden on tablets and phones.
 */
class Column extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$style = new StyleSet();

		$this->design( $node, $style, $converter->presets, [ 'margin' ], $converter );
		$this->custom_css( $node, $style );

		$attributes          = $this->common_attributes( $node );
		$attributes['style'] = $style->to_style();

		$inner = $converter->with_column_type( $node->attr( 'type' ), fn() => $converter->convert_children( $node ) );

		if ( [] === $inner ) {
			$attributes['metadata']['blockVisibility']['viewport']['mobile'] = false;
			$attributes['metadata']['blockVisibility']['viewport']['tablet'] = false;
		}

		return [ Spec::block( 'core/column', $attributes, $inner ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage( [ 'margin' ] ), $this->custom_css_coverage() )
				->handled( [ 'type' ] )
				->meta( [ 'saved_specialty_column_type' ], 'type of the specialty column around the inner row; Divi names the inner column classes with it' ),
		];
	}
}
