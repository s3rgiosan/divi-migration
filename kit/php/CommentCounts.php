<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Counts comments as the Divi theme does, and prints Divi's comments text in
 * a post meta line.
 *
 * On the front end and in AJAX requests, the number of comments of a post
 * counts only its approved comments, not its pingbacks and trackbacks. One
 * query counts the comments of all the listed posts. This number replaces
 * core's number at priority 0 of the `get_comments_number` filter, so the
 * Comments Title block, `comments_number()` and the other filters use it. The
 * admin screens keep core's number.
 *
 * Divi Migration writes a Comments Count block with the class
 * `is-divi-comments-count` and Divi's texts for 0, 1 and more comments in
 * the block's `metadata.diviComments`. This module prints the text for the
 * post's number of comments in place of the bare number, after the
 * separator in `prefix`. With `prefixTaxonomy`, the separator prints only
 * for a post with terms in that taxonomy. With `link` on, the text links to
 * the comment form, and the block prints nothing when the post has no
 * comments and takes no comments or pings.
 */
class CommentCounts {

	/**
	 * Key in the block's `metadata` that holds the texts.
	 */
	const KEY = 'diviComments';

	/**
	 * IDs of the posts with comments that the request queried, as keys.
	 *
	 * @var array<int, true>
	 */
	private array $listed = [];

	/**
	 * Numbers of comments by post ID.
	 *
	 * @var array<int, int>
	 */
	private array $counts = [];

	/**
	 * Last change of the comments when `$counts` was filled.
	 *
	 * @var string
	 */
	private string $changed = '';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'the_posts', [ $this, 'list_posts' ] );
		add_filter( 'get_comments_number', [ $this, 'count_comments' ], 0, 2 );
		add_filter( 'render_block_core/post-comments-count', [ $this, 'print_text' ], 10, 3 );
	}

	/**
	 * Returns the number of approved comments of a post, without pingbacks
	 * and trackbacks. In the admin, except in AJAX requests, the number stays
	 * as core gives it. Core's number includes the pingbacks and trackbacks,
	 * so 0 needs no query.
	 *
	 * The number is a numeric string, as core's number from the post's
	 * `comment_count`, because the Comments Title block compares it with
	 * strings such as '0' and '1'.
	 *
	 * @param mixed $count   Number of comments.
	 * @param mixed $post_id Post ID.
	 * @return mixed
	 */
	public function count_comments( $count, $post_id ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! is_numeric( $post_id ) || (int) $post_id <= 0 || 0 === (int) $count ) {
			return $count;
		}

		$counted = $this->grouped_count( (int) $post_id );

		if ( null !== $counted ) {
			return (string) $counted;
		}

		$comments = get_comments(
			[
				'post_id' => (int) $post_id,
				'status'  => 'approve',
				'type'    => 'comment',
				'count'   => true,
			]
		);

		// The `comments_pre_query` filter can return a value of any type.
		return is_numeric( $comments ) ? (string) (int) $comments : $count;
	}

	/**
	 * Keeps the IDs of the queried posts that have comments, so one query can
	 * count the comments of all of them.
	 *
	 * @param mixed $posts Queried posts.
	 * @return mixed
	 */
	public function list_posts( $posts ) {
		foreach ( is_array( $posts ) ? $posts : [] as $post ) {
			if ( $post instanceof \WP_Post && (int) $post->comment_count > 0 ) {
				$this->listed[ $post->ID ] = true;
			}
		}

		return $posts;
	}

	/**
	 * Returns the number of comments of a post from one query for all the
	 * listed posts. It counts what `get_comments()` counts for approved
	 * comments of the type `comment`, which includes the empty type.
	 *
	 * Returns null when a plugin filters the comment queries, because only
	 * `get_comments()` applies those filters, and when the query fails.
	 *
	 * @param int $post_id Post ID.
	 * @return int|null
	 */
	private function grouped_count( int $post_id ): ?int {
		global $wpdb;

		foreach ( [ 'parse_comment_query', 'pre_get_comments', 'comments_pre_query', 'comments_clauses' ] as $hook ) {
			if ( has_filter( $hook ) ) {
				return null;
			}
		}

		$changed = wp_cache_get_last_changed( 'comment' );

		if ( $changed !== $this->changed ) {
			$this->changed = $changed;
			$this->counts  = [];
		}

		if ( isset( $this->counts[ $post_id ] ) ) {
			return $this->counts[ $post_id ];
		}

		$this->listed[ $post_id ] = true;

		$ids          = array_keys( array_diff_key( $this->listed, $this->counts ) );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One grouped count of the listed posts, kept for the request.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT comment_post_ID, COUNT(*) AS total FROM {$wpdb->comments} WHERE comment_approved = '1' AND comment_type IN ( '', 'comment' ) AND comment_post_ID IN ( {$placeholders} ) GROUP BY comment_post_ID", $ids )
		);
		// phpcs:enable

		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			return null;
		}

		$this->counts += array_fill_keys( $ids, 0 );

		foreach ( $rows as $row ) {
			$this->counts[ (int) $row->comment_post_ID ] = (int) $row->total;
		}

		return $this->counts[ $post_id ];
	}

	/**
	 * Replaces the number of a Comments Count block with Divi's text.
	 *
	 * @param mixed $block_content Block markup.
	 * @param mixed $block         Parsed block.
	 * @param mixed $instance      Block instance.
	 * @return mixed
	 */
	public function print_text( $block_content, $block, $instance = null ) {
		$texts = is_array( $block ) ? ( $block['attrs']['metadata'][ self::KEY ] ?? null ) : null;

		if ( ! is_string( $block_content ) || ! is_array( $texts ) || ! $instance instanceof \WP_Block || ! isset( $instance->context['postId'] ) ) {
			return $block_content;
		}

		$post_id = (int) $instance->context['postId'];
		$number  = (int) get_comments_number( $post_id );
		$link    = ! empty( $texts['link'] );

		// The block metadata can hold any type, and only strings are texts.
		$texts = array_filter( $texts, 'is_string' );

		if ( $link && 0 === $number && ! comments_open( $post_id ) && ! pings_open( $post_id ) ) {
			return '';
		}

		$key  = 0 === $number ? 'zero' : ( 1 === $number ? 'one' : 'more' );
		$text = esc_html( str_replace( '%s', number_format_i18n( $number ), (string) ( $texts[ $key ] ?? '' ) ) );

		if ( '' === $text ) {
			return $block_content;
		}

		if ( $link ) {
			$text = '<a href="' . esc_url( get_permalink( $post_id ) . '#respond' ) . '">' . $text . '</a>';
		}

		$taxonomy = (string) ( $texts['prefixTaxonomy'] ?? '' );
		$terms    = '' !== $taxonomy ? get_the_terms( $post_id, $taxonomy ) : null;

		if ( '' !== (string) ( $texts['prefix'] ?? '' ) && ( '' === $taxonomy || ( is_array( $terms ) && [] !== $terms ) ) ) {
			$text = esc_html( (string) $texts['prefix'] ) . ' ' . $text;
		}

		$start = strpos( $block_content, '>' );
		$end   = strrpos( $block_content, '</' );

		if ( false === $start || false === $end || $end < $start ) {
			return $block_content;
		}

		return substr( $block_content, 0, $start + 1 ) . $text . substr( $block_content, $end );
	}
}
