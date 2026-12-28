<?php

namespace S3S\WP\DiviMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Records the embeds whose oEmbed request fails while a command saves posts.
 *
 * A plugin can render a post when it is saved, and core then requests the HTML
 * of each embed. Core keeps a failed request in the post meta as
 * `{{unknown}}`, and the page shows a plain link from then on. The recorder
 * stops that write, so core requests the embed again on the next page view.
 * Values that the post already had stay.
 */
class FailedEmbeds {

	/**
	 * Value that core stores for a failed request, see WP_Embed::shortcode().
	 */
	const UNKNOWN = '{{unknown}}';

	/**
	 * Failed URLs, keyed by post ID.
	 *
	 * @var array<int, string[]>
	 */
	private array $urls = [];

	/**
	 * Starts to record. The filter stays until the process ends, because a
	 * plugin can also render posts on shutdown.
	 *
	 * @return void
	 */
	public function listen(): void {
		add_filter( 'update_post_metadata', [ $this, 'record' ], 10, 4 );
	}

	/**
	 * Records a failed request and stops core from saving it.
	 *
	 * @param mixed  $check      Null, or the result of an earlier filter.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return mixed True for a failed request, which skips the write. The given `$check` for other meta.
	 */
	public function record( $check, $post_id, $meta_key, $meta_value ) {
		global $wp_embed;

		if ( self::UNKNOWN !== $meta_value || ! str_starts_with( (string) $meta_key, '_oembed_' ) ) {
			return $check;
		}

		// The meta key holds only a hash. Core sets `last_url` before each request.
		$url = $wp_embed instanceof \WP_Embed ? str_replace( '&amp;', '&', (string) $wp_embed->last_url ) : '';
		$url = '' !== $url ? $url : 'unknown URL';

		if ( ! in_array( $url, $this->urls[ $post_id ] ?? [], true ) ) {
			$this->urls[ $post_id ][] = $url;
		}

		return true;
	}

	/**
	 * Builds one line per failed embed, then a total with what to do.
	 *
	 * @return string[] Lines. Empty when no request failed.
	 */
	public function report(): array {
		$lines = [];

		foreach ( $this->urls as $post_id => $urls ) {
			foreach ( $urls as $url ) {
				$lines[] = sprintf( 'Post %d: the embed request failed for %s', $post_id, $url );
			}
		}

		if ( [] !== $lines ) {
			$lines[] = sprintf( 'Failed embeds: %d in %d posts. The failures are not saved: WordPress requests each embed again on the next page view, and shows a plain link if that fails too. Check that the server can reach the provider and that the video exists.', count( $lines ), count( $this->urls ) );
		}

		return $lines;
	}
}
