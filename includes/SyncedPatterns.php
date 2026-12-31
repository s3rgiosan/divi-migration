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
	 * Meta key for the hash of the content that WordPress saved, which the
	 * save filters can change.
	 */
	const SAVED_HASH_META = '_s3s_divi_migration_layout_saved_hash';

	/**
	 * IDs of the patterns that ref() returned since the last reset_used(),
	 * per Library item.
	 *
	 * @var array<int, int[]>
	 */
	private static array $used = [];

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
			self::$used[ $layout_id ][] = $found;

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

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_post_meta( (int) $id, self::SAVED_HASH_META, md5( (string) get_post_field( 'post_content', (int) $id, 'raw' ) ) );

		self::$used[ $layout_id ][] = (int) $id;

		return (int) $id;
	}

	/**
	 * Forgets the patterns that ref() returned.
	 *
	 * @return void
	 */
	public static function reset_used(): void {
		self::$used = [];
	}

	/**
	 * Moves the old patterns of the Library items that ref() saw to the
	 * trash. An old pattern is one that ref() did not return.
	 *
	 * A pattern stays when someone edited its content, or when a post, a
	 * block widget or a customized template refers to it.
	 *
	 * @return int[] IDs of the patterns moved to the trash.
	 */
	public static function trash_unused(): array {
		$old = [];

		foreach ( self::$used as $layout_id => $used ) {
			array_push( $old, ...array_filter( array_diff( self::find_all( $layout_id ), $used ), fn( int $id ) => ! self::is_edited( $id ) ) );
		}

		$trashed = [];

		// An old pattern can hold the only reference to another one, so each pass can free more patterns.
		do {
			$has_new = false;

			foreach ( array_diff( $old, $trashed ) as $id ) {
				if ( ! self::is_referenced( $id, $trashed ) && wp_trash_post( $id ) instanceof \WP_Post ) {
					$trashed[] = $id;
					$has_new   = true;
				}
			}
		} while ( $has_new );

		return $trashed;
	}

	/**
	 * Whether the content of a pattern differs from the content that the
	 * converter saved. A pattern without the hash of the saved content
	 * compares with the hash of the markup.
	 *
	 * @param int $id Pattern ID.
	 * @return bool
	 */
	private static function is_edited( int $id ): bool {
		$hash = get_post_meta( $id, self::SAVED_HASH_META, true );
		$hash = is_string( $hash ) && '' !== $hash ? $hash : get_post_meta( $id, self::HASH_META, true );

		return md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) !== $hash;
	}

	/**
	 * Whether a post of any type and status, or a block widget, refers to a
	 * pattern. Revisions do not count.
	 *
	 * @param int   $id     Pattern ID.
	 * @param int[] $ignore IDs of posts whose references do not count.
	 * @return bool
	 */
	private static function is_referenced( int $id, array $ignore ): bool {
		global $wpdb;

		$pattern = '/"ref":\s*' . $id . '(?!\d)/';
		$widgets = get_option( 'widget_block' );

		foreach ( is_array( $widgets ) ? $widgets : [] as $widget ) {
			$content = is_array( $widget ) ? ( $widget['content'] ?? '' ) : '';

			if ( is_string( $content ) && 1 === preg_match( $pattern, $content ) ) {
				return true;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WP_Query cannot read all post types and statuses by content.
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s",
				'%' . $wpdb->esc_like( '"ref":' ) . '%' . $wpdb->esc_like( (string) $id ) . '%'
			)
		);

		foreach ( is_array( $posts ) ? $posts : [] as $post ) {
			if ( ! in_array( (int) $post->ID, $ignore, true ) && 1 === preg_match( $pattern, (string) $post->post_content ) ) {
				return true;
			}
		}

		return false;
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
