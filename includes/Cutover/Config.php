<?php

namespace S3S\WP\DiviMigration\Cutover;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Site values of the cutover, from the `s3s_divi_migration_cutover_config` filter.
 */
class Config {

	/**
	 * Post types that the builder pass converts when the site sets none.
	 */
	const BUILDER_TYPES = [ 'post', 'page', 'product', 'et_pb_layout', 'et_header_layout', 'et_body_layout', 'et_footer_layout' ];

	/**
	 * Reads the site values from the filter.
	 *
	 * @return array Site values, see normalize().
	 * @throws InvalidArgumentException When a value is missing or has the wrong type.
	 */
	public static function from_filter(): array {
		/**
		 * Filters the site values of `wp divi-migration cutover`.
		 *
		 * @param array $config {
		 *     Site values.
		 *
		 *     @type string   $old_theme           Theme that is active before the cutover. A child theme of it is also valid. Required.
		 *     @type string   $new_theme           Theme that the cutover activates. Required.
		 *     @type string   $map                 Absolute path of the migration map. Required.
		 *     @type string[] $plugins             Plugins that must be installed, activated in step 3.
		 *     @type string[] $required_files      Files that must exist, relative to ABSPATH (step 4).
		 *     @type int[]    $page_template_ids   Pages that get $page_template in step 7.
		 *     @type string   $page_template       Page template slug for step 7.
		 *     @type string[] $builder_types       Post types of the builder pass (step 8).
		 *     @type string[] $classic_types       Post types of the classic pass (step 8). Empty skips the pass.
		 *     @type bool     $include_classic_editor_types Whether the convert passes of step 8 get `--include-classic-editor-types`, so they also convert post types that do not use the block editor. Default false.
		 *     @type string   $form_shortcode      Shortcode that step 9 converts into form markup. Empty skips step 9.
		 *     @type string   $verification_option Option that receives the site verification token in step 10. Empty skips step 10.
		 *     @type string[] $runtime_options     More option name patterns (`*` matches any text) that the option check of a dry run does not count, see Options::RUNTIME.
		 * }
		 */
		$config = apply_filters( 's3s_divi_migration_cutover_config', [] );

		return self::normalize( is_array( $config ) ? $config : [] );
	}

	/**
	 * Checks the site values and fills in the defaults.
	 *
	 * @param array $config Site values from the filter.
	 * @return array Site values with every key set.
	 * @throws InvalidArgumentException When a value is missing or has the wrong type.
	 */
	public static function normalize( array $config ): array {
		$errors = [];
		$out    = [];

		foreach ( [ 'old_theme', 'new_theme', 'map' ] as $key ) {
			$value = $config[ $key ] ?? '';
			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				$errors[] = "{$key} is required";
				continue;
			}
			$out[ $key ] = trim( $value );
		}

		foreach ( [ 'page_template', 'form_shortcode', 'verification_option' ] as $key ) {
			$value = $config[ $key ] ?? '';
			if ( ! is_string( $value ) ) {
				$errors[] = "{$key} must be a string";
				continue;
			}
			$out[ $key ] = trim( $value );
		}

		$lists = [
			'plugins'         => [],
			'required_files'  => [],
			'builder_types'   => self::BUILDER_TYPES,
			'classic_types'   => [],
			'runtime_options' => [],
		];
		foreach ( $lists as $key => $fallback ) {
			$value = $config[ $key ] ?? $fallback;
			if ( ! is_array( $value ) ) {
				$errors[] = "{$key} must be a list of strings";
				continue;
			}
			$items = [];
			foreach ( $value as $item ) {
				if ( ! is_string( $item ) || '' === trim( $item ) ) {
					$errors[] = "{$key} must be a list of strings";
					continue 2;
				}
				$items[] = trim( $item );
			}
			$out[ $key ] = $items;
		}

		$include = $config['include_classic_editor_types'] ?? false;
		if ( ! is_bool( $include ) ) {
			$errors[] = 'include_classic_editor_types must be true or false';
		} else {
			$out['include_classic_editor_types'] = $include;
		}

		$ids = $config['page_template_ids'] ?? [];
		if ( ! is_array( $ids ) ) {
			$errors[] = 'page_template_ids must be a list of post IDs';
		} else {
			$out['page_template_ids'] = [];
			foreach ( $ids as $id ) {
				$is_number = is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) );
				$post_id   = $is_number ? (int) $id : 0;
				if ( $post_id < 1 ) {
					$errors[] = 'page_template_ids must be a list of post IDs';
					break;
				}
				$out['page_template_ids'][] = $post_id;
			}
		}

		if ( ! empty( $out['page_template_ids'] ) && '' === ( $out['page_template'] ?? '' ) ) {
			$errors[] = 'page_template is required when page_template_ids is set';
		}

		if ( isset( $out['map'] ) && ! str_starts_with( $out['map'], '/' ) ) {
			$errors[] = 'map must be an absolute path';
		}

		if ( isset( $out['builder_types'] ) && empty( $out['builder_types'] ) ) {
			$errors[] = 'builder_types must not be empty';
		}

		if ( $errors ) {
			throw new InvalidArgumentException( implode( '; ', array_unique( $errors ) ) . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints it as text.
		}

		return $out;
	}
}
