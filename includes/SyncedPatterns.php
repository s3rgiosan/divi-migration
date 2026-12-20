<?php

namespace S3S\WP\DiviMigration;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the synced patterns (`wp_block` posts) that the converter makes of
 * Divi global modules.
 *
 * A pattern is found by its Library item and a hash of its markup. A global
 * module that converts into other markup in another place, such as a row in
 * a column of another width, gets a pattern of its own.
 */
final class SyncedPatterns {

	/**
	 * Meta key for the ID of the Library item that a pattern comes from.
	 */
	const LAYOUT_META = '_s3s_divi_migration_layout';

	/**
	 * Meta key for the hash of the markup that the converter wrote.
	 */
	const HASH_META = '_s3s_divi_migration_layout_hash';

	/**
	 * Returns the ID of the published pattern that holds the markup of a
	 * Library item, and creates the pattern when there is none.
	 *
	 * The pattern belongs to the Library item's author, and saves with the
	 * content filters that core applies for that author, as a converted
	 * post saves with its own author's.
	 *
	 * @param int    $layout_id Library item ID.
	 * @param string $markup    Block markup.
	 * @return int|WP_Error Pattern ID, or the error of the save.
	 */
	public static function ref( int $layout_id, string $markup ): int|WP_Error {
		$hash  = md5( $markup );
		$found = self::find( $layout_id, $hash );

		if ( $found > 0 ) {
			return $found;
		}

		$title = trim( (string) get_post_field( 'post_title', $layout_id, 'raw' ) );
		$title = '' !== $title ? $title : sprintf( 'Divi global module %d', $layout_id );
		$count = count( self::find_all( $layout_id ) );

		if ( $count > 0 ) {
			$title = sprintf( '%s (%d)', $title, $count + 1 );
		}

		$author = (int) get_post_field( 'post_author', $layout_id, 'raw' );
		$added  = Content::add_author_save_filters( $author );
		$data   = [
			'post_type'    => 'wp_block',
			'post_status'  => 'publish',
			'post_title'   => wp_slash( $title ),
			'post_content' => wp_slash( $markup ),
			'meta_input'   => [
				self::LAYOUT_META => $layout_id,
				self::HASH_META   => $hash,
			],
		];

		if ( $author > 0 ) {
			$data['post_author'] = $author;
		}

		try {
			$id = wp_insert_post( $data, true );
		} finally {
			Content::remove_filters( $added );
		}

		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Returns the IDs of the patterns made of a Library item, of any status.
	 *
	 * @param int $layout_id Library item ID.
	 * @return int[]
	 */
	public static function find_all( int $layout_id ): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'        => 'wp_block',
					'post_status'      => 'any',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A few patterns per site.
					'meta_query'       => [
						[
							'key'   => self::LAYOUT_META,
							'value' => (string) $layout_id,
						],
					],
				]
			)
		);
	}

	/**
	 * Returns the ID of the published pattern of a Library item with the
	 * markup hash, or 0.
	 *
	 * @param int    $layout_id Library item ID.
	 * @param string $hash      Markup hash.
	 * @return int
	 */
	private static function find( int $layout_id, string $hash ): int {
		$ids = get_posts(
			[
				'post_type'        => 'wp_block',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A few patterns per site.
				'meta_query'       => [
					[
						'key'   => self::LAYOUT_META,
						'value' => (string) $layout_id,
					],
					[
						'key'   => self::HASH_META,
						'value' => $hash,
					],
				],
			]
		);

		return (int) ( $ids[0] ?? 0 );
	}
}
