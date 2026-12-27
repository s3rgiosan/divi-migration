<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Cutover\Maintenance;
use S3S\WP\DiviMigration\Targets\WsForm;

/**
 * Tests `uninstall.php`.
 */
class UninstallTest extends TestCase {

	/**
	 * Uninstall deletes the plugin's state options and keeps the backups and the form map.
	 *
	 * @return void
	 */
	public function test_uninstall_deletes_options_and_keeps_backups(): void {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Content::BACKUP_META, 'Lorem ipsum.' );
		update_option( WsForm::OPTION, [ 'example' => 1 ] );
		update_option( Maintenance::OPTION, 0 );
		update_site_option( 'external_updates-divi-migration', 'lorem' );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', S3S_DIVI_MIGRATION_BASENAME );
		}

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertSame( [ 'example' => 1 ], get_option( WsForm::OPTION ) );
		$this->assertFalse( get_option( Maintenance::OPTION ) );
		$this->assertFalse( get_site_option( 'external_updates-divi-migration' ) );
		$this->assertSame( 'Lorem ipsum.', get_post_meta( $post_id, Content::BACKUP_META, true ) );
	}
}
