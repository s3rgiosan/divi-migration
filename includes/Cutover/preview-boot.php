<?php
/**
 * Adds the preview filters of a cutover dry run to a WP-CLI process.
 *
 * The cutover passes this file with `--require`, so WP-CLI loads it before
 * WordPress. WP_CLI::add_wp_hook() stores the filters until WordPress loads,
 * so they apply before the plugins and the theme load. See Preview.
 *
 * @package S3S\WP\DiviMigration
 */

if ( ! defined( 'WP_CLI' ) || ! class_exists( 'WP_CLI' ) ) {
	return;
}

require_once __DIR__ . '/Preview.php';

$s3s_divi_migration_preview = S3S\WP\DiviMigration\Cutover\Preview::from_env();

if ( null === $s3s_divi_migration_preview ) {
	return;
}

foreach ( S3S\WP\DiviMigration\Cutover\Preview::hooks( $s3s_divi_migration_preview ) as $s3s_divi_migration_hook ) {
	WP_CLI::add_wp_hook( ...$s3s_divi_migration_hook );
}
