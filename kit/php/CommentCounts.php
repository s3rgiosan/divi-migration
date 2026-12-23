<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Counts comments as the Divi theme does, and prints Divi's comments text in
 * a post meta line.
 *
 * On the front end and in AJAX requests, the number of comments of a post
 * counts only its approved comments, not its pingbacks and trackbacks. This
 * number replaces core's number at priority 0 of the `get_comments_number`
 * filter, so the Comments Title block, `comments_number()` and the other
 * filters use it. The admin screens keep core's number.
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
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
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
