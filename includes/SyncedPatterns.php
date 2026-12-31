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
			self::refresh( $found, $markup );

			self::$used[ $layout_id ][] = $found;

			return $found;
		}

		$title = trim( (string) get_post_field( 'post_title', $layout_id, 'raw' ) );
		$title = '' !== $title ? $title : sprintf( 'Divi global module %d', $layout_id );
		$count = count( self::find_all( $layout_id, [ 'any', 'trash' ] ) );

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
	 * Saves a pattern again when an earlier version of the plugin saved it
	 * without the cell widths of its tables. Such a pattern has no hash of
	 * the saved content, and holds the markup as the filters of its author
	 * leave it without the filters that keep the widths. A pattern with
	 * other content was edited, so it stays as it is.
	 *
	 * @param int    $id     Pattern ID.
	 * @param string $markup Block markup of the Library item.
	 * @return void
	 */
	private static function refresh( int $id, string $markup ): void {
		$content = (string) get_post_field( 'post_content', $id, 'raw' );
		$hash    = get_post_meta( $id, self::SAVED_HASH_META, true );

		if ( ( is_string( $hash ) && '' !== $hash ) || $content === $markup ) {
			return;
		}

		$added = Content::add_author_save_filters( (int) get_post_field( 'post_author', $id, 'raw' ) );

		try {
			$is_held = remove_filter( 'content_save_pre', [ Content::class, 'hold_table_widths' ], 7 );

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The core filter that a save runs.
			$without_widths = wp_unslash( apply_filters( 'content_save_pre', wp_slash( $markup ) ) );

			if ( $is_held ) {
				add_filter( 'content_save_pre', [ Content::class, 'hold_table_widths' ], 7 );
			}

			if ( $without_widths !== $content ) {
				return;
			}

			$saved = wp_update_post(
				[
					'ID'           => $id,
					'post_content' => wp_slash( $markup ),
				],
				true
			);

			if ( ! is_wp_error( $saved ) ) {
				update_post_meta( $id, self::SAVED_HASH_META, md5( (string) get_post_field( 'post_content', $id, 'raw' ) ) );
			}
		} finally {
			Content::remove_filters( $added );
		}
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
	 * A pattern stays when someone edited its content, or when something on
	 * the site refers to it (see references()). All patterns stay when
	 * WordPress has no trash, or when the search for references fails.
	 *
	 * @return int[] IDs of the patterns moved to the trash.
	 */
	public static function trash_unused(): array {
		$old = [];

		foreach ( self::$used as $layout_id => $used ) {
			array_push( $old, ...array_filter( array_diff( self::find_all( $layout_id ), $used ), fn( int $id ) => ! self::is_edited( $id ) ) );
		}

		if ( [] === $old || ! EMPTY_TRASH_DAYS ) {
			return [];
		}

		$references = self::references( $old );

		if ( null === $references ) {
			return [];
		}

		$trashed = [];

		// An old pattern can hold the only reference to another one, so each pass can free more patterns.
		do {
			$has_new = false;

			foreach ( array_diff( $old, $trashed ) as $id ) {
				if ( [] === array_diff( $references[ $id ] ?? [], $trashed ) && wp_trash_post( $id ) instanceof \WP_Post ) {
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
	 * Finds what refers to patterns: posts of any type and status, post
	 * meta, options such as the block widgets, and the templates, parts and
	 * patterns of the installed themes. Revisions and transients do not
	 * count.
	 *
	 * @param int[] $ids Pattern IDs.
	 * @return array<int, int[]>|null IDs of the posts that refer to each pattern, with 0 for another place, or null when a database query fails.
	 */
	private static function references( array $ids ): ?array {
		global $wpdb;

		$found = [];
		$add   = function ( int $source, string $text ) use ( &$found, $ids ): void {
			preg_match_all( '/ref\\\\*":\s*(\d+)/', $text, $matches );

			foreach ( array_intersect( $ids, array_map( 'intval', $matches[1] ) ) as $id ) {
				$found[ $id ][] = $source;
			}
		};

		foreach ( self::theme_files() as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$add( 0, (string) file_get_contents( $file ) );
		}

		$like    = '%' . $wpdb->esc_like( 'wp:block ' ) . '%';
		$queries = [
			"SELECT ID AS id, ID AS source, post_content AS text FROM {$wpdb->posts} WHERE ID > %d AND post_type <> 'revision' AND post_content LIKE %s ORDER BY ID LIMIT 200",
			"SELECT meta_id AS id, 0 AS source, meta_value AS text FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_value LIKE %s ORDER BY meta_id LIMIT 200",
			"SELECT option_id AS id, 0 AS source, option_value AS text FROM {$wpdb->options} WHERE option_id > %d AND option_value LIKE %s AND option_name NOT LIKE '\\_transient\\_%%' AND option_name NOT LIKE '\\_site\\_transient\\_%%' ORDER BY option_id LIMIT 200",
		];

		foreach ( $queries as $query ) {
			$last = 0;

			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The queries above hold only table names and placeholders.
				$rows = $wpdb->get_results( $wpdb->prepare( $query, $last, $like ) );

				if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
					return null;
				}

				foreach ( $rows as $row ) {
					$last = (int) $row->id;

					$add( (int) $row->source, (string) $row->text );
				}
			} while ( [] !== $rows );
		}

		return $found;
	}

	/**
	 * Lists the template, part and pattern files of the installed themes.
	 *
	 * @return string[] Absolute paths.
	 */
	private static function theme_files(): array {
		$files = [];

		foreach ( wp_get_themes() as $theme ) {
			foreach ( [ 'templates', 'parts', 'patterns', 'block-templates', 'block-template-parts' ] as $folder ) {
				$dir = $theme->get_stylesheet_directory() . '/' . $folder;

				if ( ! is_dir( $dir ) ) {
					continue;
				}

				foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
					if ( $file instanceof \SplFileInfo && $file->isFile() && $file->isReadable() && in_array( $file->getExtension(), [ 'html', 'php' ], true ) ) {
						$files[] = $file->getPathname();
					}
				}
			}
		}

		return $files;
	}

	/**
	 * Returns the IDs of the patterns made of a Library item.
	 *
	 * @param int             $layout_id Library item ID.
	 * @param string|string[] $status    Post statuses. Default: any status except the trash.
	 * @return int[]
	 */
	public static function find_all( int $layout_id, string|array $status = 'any' ): array {
		return array_map(
			'intval',
			get_posts(
				[
					'post_type'        => 'wp_block',
					'post_status'      => $status,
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
