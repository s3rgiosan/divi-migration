<?php

namespace S3S\WP\DiviMigration;

use WP_CLI;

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
	 * Failed URLs, keyed by post ID. The key 0 holds the requests without a post.
	 *
	 * @var array<int, string[]>
	 */
	private array $urls = [];

	/**
	 * Starts to record, and prints the report when the process ends.
	 *
	 * The report runs last on `shutdown`: a plugin can render the saved posts
	 * there, and a site fix can stop the command with an error.
	 *
	 * @return void
	 */
	public function listen(): void {
		add_filter( 'update_post_metadata', [ $this, 'record_meta' ], 10, 4 );
		add_filter( 'wp_insert_post_empty_content', [ $this, 'record_cache_post' ], 10, 2 );
		add_action( 'shutdown', [ $this, 'warn' ], PHP_INT_MAX );
	}

	/**
	 * Records a failed request of a post and stops core from saving it.
	 *
	 * @param mixed  $check      Null, or the result of an earlier filter.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return mixed True for a failed request, which skips the write. The given `$check` for other meta.
	 */
	public function record_meta( $check, $post_id, $meta_key, $meta_value ) {
		if ( self::UNKNOWN !== $meta_value || ! str_starts_with( (string) $meta_key, '_oembed_' ) ) {
			return $check;
		}

		$this->add( (int) $post_id );

		return true;
	}

	/**
	 * Records a failed request that core made without a current post, and
	 * stops core from saving it. Core keeps these in `oembed_cache` posts.
	 *
	 * @param mixed $is_empty Whether core treats the new post as empty.
	 * @param array $postarr  Post data.
	 * @return mixed True for a failed request, which skips the insert. The given `$is_empty` for other posts.
	 */
	public function record_cache_post( $is_empty, $postarr ) {
		if ( 'oembed_cache' !== ( $postarr['post_type'] ?? '' ) || self::UNKNOWN !== ( $postarr['post_content'] ?? '' ) ) {
			return $is_empty;
		}

		$this->add( 0 );

		return true;
	}

	/**
	 * Warns about each failed embed, then prints the total and what to do.
	 * Prints nothing when no request failed. Each failure prints once: a later
	 * call prints only the failures recorded since.
	 *
	 * @return void
	 */
	public function warn(): void {
		$count = 0;

		foreach ( $this->urls as $post_id => $urls ) {
			foreach ( $urls as $url ) {
				++$count;

				WP_CLI::warning( sprintf( '%s: the embed request failed for %s', $post_id > 0 ? "Post {$post_id}" : 'Unknown post', $url ) );
			}
		}

		$this->urls = [];

		if ( $count > 0 ) {
			WP_CLI::warning( sprintf( 'Failed embeds: %d. The failures are not saved: WordPress requests each embed again on the next page view, and shows a plain link if that fails too. Check that the server can reach the provider and that the video exists.', $count ) );
		}
	}

	/**
	 * Adds the URL of the current request to the failed URLs of a post.
	 *
	 * @param int $post_id Post ID, or 0 when core had no current post.
	 * @return void
	 */
	private function add( int $post_id ): void {
		global $wp_embed;

		// The stored key holds only a hash. Core sets `last_url` before each request.
		$url = $wp_embed instanceof \WP_Embed ? str_replace( '&amp;', '&', (string) $wp_embed->last_url ) : '';
		$url = '' !== $url ? $url : 'unknown URL';

		if ( ! in_array( $url, $this->urls[ $post_id ] ?? [], true ) ) {
			$this->urls[ $post_id ][] = $url;
		}
	}
}
