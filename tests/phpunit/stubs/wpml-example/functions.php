<?php
/**
 * Save hook function in a folder named like a WPML plugin.
 *
 * @package S3S\WP\DiviMigration
 */

/**
 * Records a save.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function wpml_example_record( $post_id ): void {
	WPML_Example_Hooks::record( $post_id );
}
