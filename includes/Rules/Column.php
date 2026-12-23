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
	 * Prefix of the column class that holds Divi's column type, such as
	 * `is-divi-column-1-3`. The theme kit gives headings in narrow columns
	 * Divi's smaller sizes with it.
	 */
	const TYPE_CLASS_PREFIX = 'is-divi-column-';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$style = new StyleSet();

		$this->design( $node, $style, $converter->presets, [ 'margin' ], $converter );
		$this->custom_css( $node, $style );

		$attributes          = $this->common_attributes( $node, self::type_class( $node, $converter->column_types() ) );
		$attributes['style'] = $style->to_style();

		$inner = $converter->with_column_type( $node->attr( 'type' ), fn() => $converter->convert_children( $node ) );

		if ( [] === $inner ) {
			$attributes['metadata']['blockVisibility']['viewport']['mobile'] = false;
			$attributes['metadata']['blockVisibility']['viewport']['tablet'] = false;
		}

		return [ Spec::block( 'core/column', $attributes, $inner ) ];
	}

	/**
	 * Returns the class of Divi's column type, as Divi prints it in the
	 * column's `et_pb_column_<type>` class. An inner column of a specialty
	 * section takes a type of the whole row: a half inside a 3/4 column is
	 * a 3/8 column.
	 *
	 * @param Node     $node    Column node.
	 * @param string[] $columns Types of the columns around the column, the outer column first.
	 * @return string
	 */
	public static function type_class( Node $node, array $columns ): string {
		$type = $node->attr( 'type', '4_4' );

		if ( 'et_pb_column_inner' === $node->tag ) {
			$type = self::inner_type( $type, $node->attr( 'saved_specialty_column_type', (string) end( $columns ) ) );
		}

		return 1 === preg_match( '/^\d_\d$/', $type ) ? self::TYPE_CLASS_PREFIX . str_replace( '_', '-', $type ) : '';
	}

	/**
	 * Returns Divi's class types of the columns around a module, the outer
	 * column first. An inner column takes its type in the whole row, from
	 * the type of the column around it.
	 *
	 * @param string[] $columns Column types, the outer column first.
	 * @return string[]
	 */
	public static function class_types( array $columns ): array {
		$columns = array_values( $columns );
		$types   = [];

		foreach ( $columns as $index => $type ) {
			$types[] = 0 === $index ? $type : self::inner_type( $type, $columns[ $index - 1 ] );
		}

		return $types;
	}

	/**
	 * Returns Divi's class type of an inner column in a specialty column.
	 *
	 * @param string $type      Type of the inner column.
	 * @param string $specialty Type of the specialty column around it.
	 * @return string
	 */
	private static function inner_type( string $type, string $specialty ): string {
		$type = '1_1' === $type ? '4_4' : $type;

		return match ( $specialty . ' ' . $type ) {
			'1_2 1_2' => '1_4',
			'1_2 1_3' => '1_6',
			'2_3 1_3' => '2_9',
			'2_3 1_2' => '1_3',
			'2_3 1_4' => '1_6',
			'3_4 1_2' => '3_8',
			'3_4 1_3' => '1_4',
			default   => $type,
		};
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
