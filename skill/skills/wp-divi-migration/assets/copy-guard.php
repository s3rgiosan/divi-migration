<?php
/**
 * Plugin Name: Copy guard
 * Description: Stops outgoing mail and outgoing HTTP requests on a copy of the site.
 */

// Report each message as sent, so callers treat it as delivered.
add_filter( 'pre_wp_mail', '__return_true' );

add_filter(
	'pre_http_request',
	static function ( $response, array $args, string $url ) {
		$host      = (string) wp_parse_url( $url, PHP_URL_HOST );
		$allowlist = [
			(string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'wordpress.org',
			'youtube.com',
			'vimeo.com',
		];

		foreach ( $allowlist as $allowed ) {
			if ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) {
				return $response;
			}
		}

		return new WP_Error( 'copy_guard', sprintf( 'Request to %s blocked on the copy.', $host ) );
	},
	10,
	3
);
