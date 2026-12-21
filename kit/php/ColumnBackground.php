<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the Column block show a background image. Divi Migration writes the
 * background image of a Divi column on its Column block, and the Column
 * block does not support background images by default.
 */
class ColumnBackground {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'block_type_metadata', [ $this, 'add_support' ] );
	}

	/**
	 * Adds the background image and size support to the Column block.
	 *
	 * @param array $metadata Metadata for registering a block type.
	 * @return array
	 */
	public function add_support( $metadata ) {
		if ( ! is_array( $metadata ) || 'core/column' !== ( $metadata['name'] ?? '' ) ) {
			return $metadata;
		}

		$background = $metadata['supports']['background'] ?? [];

		$metadata['supports']['background'] = array_merge(
			is_array( $background ) ? $background : [],
			[
				'backgroundImage' => true,
				'backgroundSize'  => true,
			]
		);

		return $metadata;
	}
}
