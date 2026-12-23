<?php
/**
 * Test double for the WP-PageNavi plugin. The blog rule checks only that
 * `wp_pagenavi()` exists, as Divi does.
 *
 * @package S3S\WP\DiviMigration
 */

/**
 * Prints nothing. The plugin prints the page links.
 *
 * @return void
 */
function wp_pagenavi(): void {}
