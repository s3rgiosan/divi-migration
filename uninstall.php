<?php
/**
 * Deletes the plugin's state options when an administrator deletes the plugin.
 *
 * The post meta backups stay, because `reset` restores posts from them when
 * the plugin is installed again. The form map stays too, so `convert` reuses
 * its forms.
 *
 * @package S3S\WP\DiviMigration
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function (): void {
	// The update checker stores its state for the whole network.
	delete_site_option( 'external_updates-divi-migration' );

	if ( ! is_multisite() ) {
		delete_option( 's3s_divi_migration_maintenance' );
		return;
	}

	$offset = 0;

	do {
		$sites = get_sites(
			[
				'fields' => 'ids',
				'number' => 100,
				'offset' => $offset,
			]
		);

		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			delete_option( 's3s_divi_migration_maintenance' );
			restore_current_blog();
		}

		$offset += 100;
		$found   = count( $sites );
	} while ( 100 === $found );
} )();
