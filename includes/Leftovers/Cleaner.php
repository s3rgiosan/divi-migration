<?php

namespace S3S\WP\DiviMigration\Leftovers;

use S3S\WP\DiviMigration\Content;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes the Divi leftovers that the inventory found.
 *
 * Posts of the Divi post types and terms of the Divi taxonomies are deleted
 * with the core functions, so their meta and term relationships go too. A
 * Divi taxonomy is registered for the time of the deletion when no plugin
 * registers it, because `wp_delete_term()` needs a registered taxonomy.
 */
class Cleaner {

	/**
	 * Deletes one item.
	 *
	 * @param array $item Item from Inventory::find().
	 * @return int Number of rows, posts, terms, events or files deleted.
	 * @throws \RuntimeException When the item cannot be deleted.
	 */
	public static function delete( array $item ): int {
		$name = (string) $item['name'];

		switch ( $item['kind'] ) {
			case 'post_type':
				return self::delete_posts( $name );
			case 'taxonomy':
				return self::delete_terms( $name );
			case 'post_meta':
				return self::delete_meta( 'post', $name );
			case 'user_meta':
				return self::delete_meta( 'user', $name );
			case 'option':
				return self::remove_option( $name );
			case 'cron':
				return self::delete_cron( $name );
			case 'table':
				return self::drop_table( $name, (int) $item['count'] );
			case 'path':
				return self::delete_path( $name, (int) $item['count'] );
			default:
				throw new \RuntimeException( esc_html( "unknown kind {$item['kind']}" ) );
		}
	}

	/**
	 * Deletes every post of a post type, with its meta and terms.
	 *
	 * @param string $post_type Post type.
	 * @return int Posts deleted.
	 * @throws \RuntimeException When a post cannot be deleted.
	 */
	private static function delete_posts( string $post_type ): int {
		global $wpdb;

		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = 0;

		foreach ( $ids as $id ) {
			$result = wp_delete_post( (int) $id, true );

			if ( ! $result instanceof \WP_Post ) {
				throw new \RuntimeException( esc_html( "post {$id} was not deleted" ) );
			}

			Content::flush_runtime_cache( ++$deleted );
		}

		return $deleted;
	}

	/**
	 * Deletes every term of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int Terms deleted.
	 * @throws \RuntimeException When a term cannot be deleted.
	 */
	private static function delete_terms( string $taxonomy ): int {
		global $wpdb;

		$registered = taxonomy_exists( $taxonomy );

		if ( ! $registered ) {
			register_taxonomy(
				$taxonomy,
				[],
				[
					'public'    => false,
					'rewrite'   => false,
					'query_var' => false,
				]
			);
		}

		try {
			$term_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$deleted  = 0;

			foreach ( $term_ids as $term_id ) {
				$result = wp_delete_term( (int) $term_id, $taxonomy );

				if ( true !== $result ) {
					$reason = is_wp_error( $result ) ? $result->get_error_message() : 'not deleted';
					throw new \RuntimeException( esc_html( "term {$term_id}: {$reason}" ) );
				}

				Content::flush_runtime_cache( ++$deleted );
			}

			return $deleted;
		} finally {
			if ( ! $registered ) {
				unregister_taxonomy( $taxonomy );
			}
		}
	}

	/**
	 * Deletes a meta key from every object, and checks in the table that no
	 * row is left: `delete_metadata()` can return without a deletion when its
	 * query fails or a filter stops it.
	 *
	 * @param string $meta_type Meta type: `post` or `user`.
	 * @param string $key       Meta key.
	 * @return int Rows deleted.
	 * @throws \RuntimeException When rows of the key are left.
	 */
	private static function delete_meta( string $meta_type, string $key ): int {
		$before = self::count_meta( $meta_type, $key );

		if ( 0 === $before ) {
			return 0;
		}

		delete_metadata( $meta_type, 0, $key, '', true );

		$after = self::count_meta( $meta_type, $key );

		if ( $after > 0 ) {
			throw new \RuntimeException( esc_html( "{$after} of {$before} rows were not deleted" ) );
		}

		return $before;
	}

	/**
	 * Returns the number of rows of a meta key.
	 *
	 * @param string $meta_type Meta type: `post` or `user`.
	 * @param string $key       Meta key.
	 * @return int
	 */
	private static function count_meta( string $meta_type, string $key ): int {
		global $wpdb;

		$table = 'post' === $meta_type ? $wpdb->postmeta : $wpdb->usermeta;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE meta_key = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is a wpdb property.
	}

	/**
	 * Deletes an option, and checks in the table that it is gone.
	 *
	 * @param string $name Option name.
	 * @return int 1 when the option was deleted, 0 when it was gone already.
	 * @throws \RuntimeException When the option is still in the table.
	 */
	private static function remove_option( string $name ): int {
		global $wpdb;

		$exists = fn() => null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( ! $exists() ) {
			return 0;
		}

		delete_option( $name );

		if ( $exists() ) {
			throw new \RuntimeException( 'the option was not deleted' );
		}

		return 1;
	}

	/**
	 * Removes every scheduled event of a hook.
	 *
	 * @param string $hook Cron hook.
	 * @return int Events removed.
	 * @throws \RuntimeException When the events cannot be removed.
	 */
	private static function delete_cron( string $hook ): int {
		$result = wp_unschedule_hook( $hook, true );

		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( esc_html( $result->get_error_message() ) );
		}

		return (int) $result;
	}

	/**
	 * Drops a table.
	 *
	 * @param string $name  Table name without the prefix.
	 * @param int    $count Rows in the table.
	 * @return int Rows deleted with the table.
	 * @throws \RuntimeException When the table cannot be dropped.
	 */
	private static function drop_table( string $name, int $count ): int {
		global $wpdb;

		if ( 1 !== preg_match( '/^[A-Za-z0-9_]+$/', $name ) ) {
			throw new \RuntimeException( esc_html( "invalid table name {$name}" ) );
		}

		$table = Inventory::table( $name );

		if ( false === $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The name is checked above.
			throw new \RuntimeException( esc_html( "table {$table} was not dropped: {$wpdb->last_error}" ) );
		}

		return $count;
	}

	/**
	 * Deletes a directory and its files. The directory must be inside the
	 * content directory or the uploads directory.
	 *
	 * @param string $name  Listed path.
	 * @param int    $count Files in the directory.
	 * @return int Files deleted.
	 * @throws \RuntimeException When the directory is outside the allowed folders or cannot be deleted.
	 */
	private static function delete_path( string $name, int $count ): int {
		global $wp_filesystem;

		$dir  = realpath( Inventory::path( $name ) );
		$root = self::allowed_root( (string) $dir );

		if ( false === $dir || '' === $root ) {
			throw new \RuntimeException( esc_html( "{$name} is not inside the content or uploads directory" ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! WP_Filesystem() || ! $wp_filesystem->rmdir( $dir, true ) ) {
			throw new \RuntimeException( esc_html( "{$dir} was not deleted" ) );
		}

		return $count;
	}

	/**
	 * Returns the content or uploads directory that holds a path, below the
	 * directory itself.
	 *
	 * @param string $dir Absolute, resolved path.
	 * @return string Root, or an empty string.
	 */
	private static function allowed_root( string $dir ): string {
		$uploads = wp_upload_dir( null, false );
		$roots   = [ realpath( WP_CONTENT_DIR ), realpath( (string) $uploads['basedir'] ) ];

		foreach ( $roots as $root ) {
			if ( is_string( $root ) && '' !== $dir && str_starts_with( $dir, rtrim( $root, '/' ) . '/' ) ) {
				return $root;
			}
		}

		return '';
	}
}
