<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Divi's post image crops under the names that Divi Migration
 * writes on post lists: `post-wide` (1080 by 675) for full-width lists and
 * `post-card` (400 by 250) for grid lists.
 *
 * Until the sizes are regenerated, an upload shows the file of the same crop
 * that the Divi theme made. The stored attachment metadata stays as it is.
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
		add_filter( 'image_downsize', [ $this, 'use_legacy_crops' ], 10, 3 );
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
	 * Serves the Divi crop of an upload that has no `post-wide` or `post-card`
	 * file. Both crops have the same size. The stored metadata is not changed,
	 * so `wp media regenerate --only-missing` creates the real sizes.
	 *
	 * @param mixed $downsize Image data from an earlier filter, or false.
	 * @param mixed $id       Attachment ID.
	 * @param mixed $size     Requested size name, or a width and height.
	 * @return mixed Image data (URL, width, height and an intermediate flag), or the incoming value.
	 */
	public function use_legacy_crops( $downsize, $id = 0, $size = '' ) {
		if ( false !== $downsize || ! is_string( $size ) || ! isset( self::LEGACY[ $size ] ) ) {
			return $downsize;
		}

		$metadata = wp_get_attachment_metadata( (int) $id, true );

		if ( ! is_array( $metadata ) || ! isset( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) ) {
			return $downsize;
		}

		$legacy = $metadata['sizes'][ self::LEGACY[ $size ] ] ?? null;

		if ( ! empty( $metadata['sizes'][ $size ] ) || ! is_array( $legacy ) || ! isset( $legacy['file'], $legacy['width'], $legacy['height'] ) || ! is_string( $legacy['file'] ) ) {
			return $downsize;
		}

		$url = wp_get_attachment_url( (int) $id );

		if ( ! is_string( $url ) || '' === $url ) {
			return $downsize;
		}

		return [
			str_replace( wp_basename( $url ), $legacy['file'], $url ),
			(int) $legacy['width'],
			(int) $legacy['height'],
			true,
		];
	}
}
