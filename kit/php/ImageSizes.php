<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Divi's post image crops under the names that Divi Migration
 * writes on post lists: `post-wide` (1080 by 675) for full-width lists and
 * `post-card` (400 by 250) for grid lists.
 *
 * Until the sizes are regenerated, an upload uses the file of the same crop
 * that the Divi theme made, so post lists show the cropped image.
 */
class ImageSizes {

	/**
	 * Crop names, each with the name of the same crop in the Divi theme.
	 */
	const LEGACY = [
		'post-wide' => 'et-pb-post-main-image-fullwidth',
		'post-card' => 'et-pb-post-main-image',
	];

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_image_sizes' ] );
		add_filter( 'wp_get_attachment_metadata', [ $this, 'use_legacy_crops' ] );
	}

	/**
	 * Registers the post image crops.
	 *
	 * @return void
	 */
	public function register_image_sizes(): void {
		add_image_size( 'post-wide', 1080, 675, true );
		add_image_size( 'post-card', 400, 250, true );
	}

	/**
	 * Uses the Divi crop for an upload that has no `post-wide` or `post-card`
	 * file. Both crops have the same size.
	 *
	 * @param mixed $metadata Attachment metadata.
	 * @return mixed
	 */
	public function use_legacy_crops( $metadata ) {
		if ( ! is_array( $metadata ) || empty( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) ) {
			return $metadata;
		}

		foreach ( self::LEGACY as $size => $legacy_size ) {
			if ( empty( $metadata['sizes'][ $size ] ) && ! empty( $metadata['sizes'][ $legacy_size ] ) ) {
				$metadata['sizes'][ $size ] = $metadata['sizes'][ $legacy_size ];
			}
		}

		return $metadata;
	}
}
