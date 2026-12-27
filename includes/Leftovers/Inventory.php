<?php

namespace S3S\WP\DiviMigration\Leftovers;

use S3S\WP\DiviMigration\Cutover\Maintenance;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the stored data that the catalog lists, with its size.
 *
 * Each item is one name of one kind: a post meta key, an option, a user meta
 * key, a post type, a taxonomy, a table, a cron hook or a directory.
 */
class Inventory {

	/**
	 * Returns the stored data that a group lists, in catalog kind order.
	 *
	 * Each item has `group`, `kind`, `name`, `count` (rows, posts, terms,
	 * events or files), `bytes` and `autoload` (options only).
	 *
	 * @param array<string, array> $groups Groups from Catalog::groups().
	 * @return array[] Items.
	 */
	public static function find( array $groups ): array {
		$items = [];

		foreach ( Catalog::KINDS as $kind ) {
			foreach ( self::find_kind( $groups, $kind ) as $item ) {
				$group = Catalog::group_of( $groups, $kind, $item['name'] );

				if ( null === $group ) {
					continue;
				}

				$items[] = [ 'group' => $group ] + $item + [ 'kind' => $kind ];
			}
		}

		return array_map( fn( $item ) => self::shape( $item ), $items );
	}

	/**
	 * Returns the absolute directory of a listed path. A path that starts
	 * with `uploads/` is inside the uploads directory, any other one inside
	 * the content directory.
	 *
	 * @param string $name Listed path.
	 * @return string
	 */
	public static function path( string $name ): string {
		if ( str_starts_with( $name, 'uploads/' ) ) {
			$uploads = wp_upload_dir( null, false );

			return rtrim( (string) $uploads['basedir'], '/' ) . '/' . substr( $name, strlen( 'uploads/' ) );
		}

		return rtrim( WP_CONTENT_DIR, '/' ) . '/' . $name;
	}

	/**
	 * Returns the full name of a listed table.
	 *
	 * @param string $name Listed table name, without the prefix.
	 * @return string
	 */
	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . $name;
	}

	/**
	 * Returns the items of one kind.
	 *
	 * @param array<string, array> $groups Groups.
	 * @param string               $kind   Kind of data.
	 * @return array[] Items with `name`, `count`, `bytes` and `autoload`.
	 */
	private static function find_kind( array $groups, string $kind ): array {
		$names = [];

		foreach ( $groups as $group ) {
			foreach ( $group[ $kind ] ?? [] as $name ) {
				$names[] = $name;
			}
		}

		$names = array_values( array_unique( $names ) );

		if ( [] === $names ) {
			return [];
		}

		switch ( $kind ) {
			case 'post_meta':
				return self::find_meta( 'postmeta', $names );
			case 'user_meta':
				return self::find_meta( 'usermeta', $names );
			case 'option':
				return self::find_options( $names );
			case 'post_type':
				return self::find_post_types( $names );
			case 'taxonomy':
				return self::find_taxonomies( $names );
			case 'table':
				return self::find_tables( $names );
			case 'cron':
				return self::find_cron( $names );
			case 'path':
				return self::find_paths( $names );
			default:
				return [];
		}
	}

	/**
	 * Finds meta keys that match the listed names.
	 *
	 * @param string   $table Table property of wpdb: `postmeta` or `usermeta`.
	 * @param string[] $names Listed names.
	 * @return array[]
	 */
	private static function find_meta( string $table, array $names ): array {
		global $wpdb;

		[ $where, $values ] = self::like_clause( 'meta_key', $names );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The table is a wpdb property and the clause has placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key AS name, COUNT(*) AS count, SUM(LENGTH(meta_value)) AS bytes FROM {$wpdb->$table} WHERE {$where} GROUP BY meta_key", $values ), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Finds options that match the listed names.
	 *
	 * @param string[] $names Listed names.
	 * @return array[]
	 */
	private static function find_options( array $names ): array {
		global $wpdb;

		[ $where, $values ] = self::like_clause( 'option_name', $names );

		// The maintenance option with the value 0 is its normal state, not a leftover.
		$values[] = Maintenance::OPTION;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The clause has placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name AS name, 1 AS count, LENGTH(option_value) AS bytes, autoload FROM {$wpdb->options} WHERE {$where} AND NOT (option_name = %s AND option_value = '0')", $values ), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Counts the posts of each listed post type, in any status.
	 *
	 * @param string[] $names Post types.
	 * @return array[]
	 */
	private static function find_post_types( array $names ): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $names ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_type AS name, COUNT(*) AS count, SUM(LENGTH(post_content)) AS bytes FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) GROUP BY post_type", $names ), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Counts the terms of each listed taxonomy.
	 *
	 * @param string[] $names Taxonomies.
	 * @return array[]
	 */
	private static function find_taxonomies( array $names ): array {
		global $wpdb;

		$placeholders = implode( ', ', array_fill( 0, count( $names ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT taxonomy AS name, COUNT(*) AS count, 0 AS bytes FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ({$placeholders}) GROUP BY taxonomy", $names ), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Finds the listed tables, with their row count and data size.
	 *
	 * @param string[] $names Table names without the prefix.
	 * @return array[]
	 */
	private static function find_tables( array $names ): array {
		global $wpdb;

		$items = [];

		foreach ( $names as $name ) {
			$table  = self::table( $name );
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			if ( ! is_array( $status ) ) {
				continue;
			}

			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The catalog allows only letters, digits and underscores in table names.

			$items[] = [
				'name'  => $name,
				'count' => $count,
				'bytes' => (int) ( $status['Data_length'] ?? 0 ) + (int) ( $status['Index_length'] ?? 0 ),
			];
		}

		return $items;
	}

	/**
	 * Counts the scheduled events of each listed hook, with any arguments.
	 *
	 * @param string[] $names Cron hooks.
	 * @return array[]
	 */
	private static function find_cron( array $names ): array {
		$cron   = get_option( 'cron' );
		$counts = array_fill_keys( $names, 0 );

		if ( ! is_array( $cron ) ) {
			return [];
		}

		foreach ( $cron as $events ) {
			if ( ! is_array( $events ) ) {
				continue;
			}

			foreach ( $events as $hook => $instances ) {
				if ( isset( $counts[ $hook ] ) && is_array( $instances ) ) {
					$counts[ $hook ] += count( $instances );
				}
			}
		}

		$items = [];

		foreach ( array_filter( $counts ) as $hook => $count ) {
			$items[] = [
				'name'  => (string) $hook,
				'count' => $count,
				'bytes' => 0,
			];
		}

		return $items;
	}

	/**
	 * Finds the listed directories, with their file count and size.
	 *
	 * @param string[] $names Listed paths.
	 * @return array[]
	 */
	private static function find_paths( array $names ): array {
		$items = [];

		foreach ( $names as $name ) {
			$dir = self::path( $name );

			if ( ! is_dir( $dir ) ) {
				continue;
			}

			$count = 0;
			$bytes = 0;
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $files as $file ) {
				if ( $file->isFile() ) {
					++$count;
					$bytes += (int) $file->getSize();
				}
			}

			$items[] = [
				'name'  => $name,
				'count' => $count,
				'bytes' => $bytes,
			];
		}

		return $items;
	}

	/**
	 * Builds a WHERE clause that matches a column against the listed names.
	 *
	 * @param string   $column Column name.
	 * @param string[] $names  Listed names. A trailing `*` matches a prefix.
	 * @return array{0: string, 1: string[]} Clause with placeholders, and its values.
	 */
	private static function like_clause( string $column, array $names ): array {
		global $wpdb;

		$parts  = [];
		$values = [];

		foreach ( $names as $name ) {
			if ( str_ends_with( $name, '*' ) ) {
				$parts[]  = "{$column} LIKE %s";
				$values[] = $wpdb->esc_like( substr( $name, 0, -1 ) ) . '%';
				continue;
			}

			$parts[]  = "{$column} = %s";
			$values[] = $name;
		}

		return [ '(' . implode( ' OR ', $parts ) . ')', $values ];
	}

	/**
	 * Gives an item its fields in a fixed order, with numbers as integers.
	 *
	 * @param array $item Item.
	 * @return array
	 */
	private static function shape( array $item ): array {
		return [
			'group'    => (string) $item['group'],
			'kind'     => (string) $item['kind'],
			'name'     => (string) $item['name'],
			'count'    => (int) $item['count'],
			'bytes'    => (int) $item['bytes'],
			'autoload' => (string) ( $item['autoload'] ?? '' ),
		];
	}
}
