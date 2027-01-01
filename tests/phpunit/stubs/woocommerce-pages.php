<?php
/**
 * Stand-ins for the WooCommerce functions that the theme kit calls.
 *
 * @package S3S\WP\DiviMigration
 */

/**
 * Returns the ID of a WooCommerce page from its option.
 *
 * @param string $page Page name.
 * @return int ID, or -1 without a page.
 */
function wc_get_page_id( $page ) {
	$id = (int) get_option( "woocommerce_{$page}_page_id" );

	return $id > 0 ? $id : -1;
}

/**
 * Returns the path of a classic template.
 *
 * @param string $template_name Template name.
 * @return string
 */
function wc_locate_template( $template_name ) {
	return '/srv/woocommerce/templates/' . $template_name;
}
