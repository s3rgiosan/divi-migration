<?php

namespace S3S\WP\DiviMigration\Cutover;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the database tables that appear or disappear while a cutover dry run runs.
 *
 * A plugin that loads in a preview process can create its own tables.
 */
class Tables {

	/**
	 * Lists the tables that start with the site prefix.
	 *
	 * @return string[] Table names, sorted.
	 */
	public static function snapshot(): array {
		global $wpdb;

		$like   = $wpdb->esc_like( $wpdb->base_prefix ) . '%';
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tables = is_array( $tables ) ? array_map( 'strval', $tables ) : [];
		sort( $tables, SORT_STRING );

		return $tables;
	}

	/**
	 * Compares two lists.
	 *
	 * @param string[] $before List before the run.
	 * @param string[] $after  List after the run.
	 * @return array{added:string[], removed:string[]} Table names, sorted.
	 */
	public static function diff( array $before, array $after ): array {
		$added   = array_values( array_diff( $after, $before ) );
		$removed = array_values( array_diff( $before, $after ) );
		sort( $added, SORT_STRING );
		sort( $removed, SORT_STRING );

		return [
			'added'   => $added,
			'removed' => $removed,
		];
	}

	/**
	 * Builds the log lines of a comparison.
	 *
	 * @param array $diff            Result of diff().
	 * @param bool  $preview_plugins Whether the run loaded the plugins of step 3.
	 * @return string[] Lines. The first line says whether a table was added or removed.
	 */
	public static function report( array $diff, bool $preview_plugins = false ): array {
		$count = count( $diff['added'] ) + count( $diff['removed'] );

		if ( 0 === $count ) {
			return [ 'No table was added or removed during the dry run.' ];
		}

		$lines = [ "WARNING: {$count} tables were added or removed during the dry run. Find what changed them before the real run." ];
		foreach ( [ 'added', 'removed' ] as $kind ) {
			if ( [] !== $diff[ $kind ] ) {
				$lines[] = ucfirst( $kind ) . ': ' . implode( ', ', $diff[ $kind ] );
			}
		}
		if ( $preview_plugins ) {
			$lines[] = 'The preview plugins can install themselves when they load. Run the dry run on a copy, or leave out --preview-plugins.';
		}

		return $lines;
	}

	/**
	 * Returns whether a comparison holds a change.
	 *
	 * @param array $diff Result of diff().
	 * @return bool True when a table was added or removed.
	 */
	public static function changed( array $diff ): bool {
		return [] !== $diff['added'] || [] !== $diff['removed'];
	}
}
