<?php

namespace S3S\WP\DiviMigration\Cutover;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the options that change while a cutover dry run runs.
 *
 * WordPress and plugins write some options on ordinary requests and cron
 * runs. The check leaves these runtime options out, and names every other
 * option that was added, removed or changed.
 */
class Options {

	/**
	 * Patterns of runtime options. `*` matches any text.
	 *
	 * - Transients: set_transient() and set_site_transient() store them in
	 *   options on a site without a persistent object cache, for example
	 *   `doing_cron` in spawn_cron() (wp-includes/cron.php).
	 * - `cron`: _set_cron_array() writes it when an event runs or is
	 *   scheduled (wp-includes/cron.php).
	 * - `rewrite_rules`: WP_Rewrite::refresh_rewrite_rules() writes it when a
	 *   plugin or theme flushes the rules (wp-includes/class-wp-rewrite.php).
	 * - `action_scheduler_lock_*`: ActionScheduler_OptionLock::set() writes a
	 *   lock at the end of an admin request, before Action Scheduler starts
	 *   its queue (WooCommerce, ActionScheduler_QueueRunner).
	 * - `woocommerce_tracker_*`: WC_Tracker::send_tracking_data() writes the
	 *   last attempt, the last send and the failure count from a cron event
	 *   (WooCommerce, includes/class-wc-tracker.php).
	 * - `external_updates-divi-migration`: the update checker of this plugin
	 *   writes it when it looks for a new version.
	 */
	const RUNTIME = [
		'_transient_*',
		'_site_transient_*',
		'cron',
		'rewrite_rules',
		'action_scheduler_lock_*',
		'woocommerce_tracker_last_attempt',
		'woocommerce_tracker_last_send',
		'woocommerce_tracker_send_failures',
		'external_updates-divi-migration',
	];

	/**
	 * Reads a hash of every option value from the database.
	 *
	 * The query reads the table, so the snapshot holds every option and no
	 * value from a cache. It reads 500 rows at a time and hashes
	 * them in PHP, because not every database server has the same hash
	 * functions.
	 *
	 * @return array<string, string> MD5 hash of each value, keyed by option name.
	 */
	public static function snapshot(): array {
		global $wpdb;

		$hash = [];
		$last = 0;

		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_id > %d ORDER BY option_id LIMIT 500", $last ), ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = is_array( $rows ) ? $rows : [];

			foreach ( $rows as $row ) {
				$last                     = (int) $row[0];
				$hash[ (string) $row[1] ] = md5( (string) $row[2] );
			}

			$full = 500 === count( $rows );
		} while ( $full );

		return $hash;
	}

	/**
	 * Returns whether an option is a runtime option.
	 *
	 * @param string   $name  Option name.
	 * @param string[] $extra More patterns, from the `runtime_options` site value.
	 * @return bool True when a pattern matches the name.
	 */
	public static function is_runtime( string $name, array $extra = [] ): bool {
		foreach ( array_merge( self::RUNTIME, $extra ) as $pattern ) {
			if ( fnmatch( (string) $pattern, $name, FNM_NOESCAPE ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Compares two snapshots.
	 *
	 * @param array<string, string> $before Snapshot before the run.
	 * @param array<string, string> $after  Snapshot after the run.
	 * @param string[]              $extra  More runtime patterns.
	 * @return array{added:string[], removed:string[], changed:string[], runtime:string[]} Option names, sorted. `runtime` holds the runtime options that were added, removed or changed.
	 */
	public static function diff( array $before, array $after, array $extra = [] ): array {
		$result = [
			'added'   => [],
			'removed' => [],
			'changed' => [],
			'runtime' => [],
		];

		$names = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );
		sort( $names, SORT_STRING );

		foreach ( $names as $name ) {
			$name = (string) $name;

			if ( ! isset( $before[ $name ] ) ) {
				$kind = 'added';
			} elseif ( ! isset( $after[ $name ] ) ) {
				$kind = 'removed';
			} elseif ( $before[ $name ] !== $after[ $name ] ) {
				$kind = 'changed';
			} else {
				continue;
			}

			$result[ self::is_runtime( $name, $extra ) ? 'runtime' : $kind ][] = $name;
		}

		return $result;
	}

	/**
	 * Builds the log lines of a comparison.
	 *
	 * @param array $diff Result of diff().
	 * @return string[] Lines. The first line says whether an option other than a runtime option changed.
	 */
	public static function report( array $diff ): array {
		$count = count( $diff['added'] ) + count( $diff['removed'] ) + count( $diff['changed'] );
		$lines = [];

		if ( 0 === $count ) {
			$lines[] = 'No option changed during the dry run.';
		} else {
			$lines[] = "WARNING: {$count} options changed during the dry run. Find what changed them before the real run.";
			foreach ( [ 'added', 'removed', 'changed' ] as $kind ) {
				if ( [] !== $diff[ $kind ] ) {
					$lines[] = ucfirst( $kind ) . ': ' . implode( ', ', $diff[ $kind ] );
				}
			}
		}

		$runtime = $diff['runtime'];
		if ( [] !== $runtime ) {
			$shown   = array_slice( $runtime, 0, 20 );
			$more    = count( $runtime ) - count( $shown );
			$lines[] = 'Runtime options that changed and are not counted (' . count( $runtime ) . '): ' . implode( ', ', $shown ) . ( $more > 0 ? ", and {$more} more" : '' );
		}

		return $lines;
	}
}
