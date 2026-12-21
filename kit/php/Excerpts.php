<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_Post;

/**
 * Builds the automatic excerpts of the Post Excerpt block from characters, as
 * Divi's post lists do: the first 270 characters of the post text, without
 * the last partial word, followed by "...". A manual excerpt is not used,
 * which is Divi's default ("Use excerpts when defined" off).
 */
class Excerpts {

	/**
	 * Number of characters that the excerpt keeps.
	 */
	const LENGTH = 270;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block_data', [ $this, 'start_excerpt' ] );
		add_filter( 'render_block_core/post-excerpt', [ $this, 'stop_excerpt' ] );
	}

	/**
	 * Builds the excerpt of a Post Excerpt block from characters, and keeps
	 * the block's word limit from cutting it again.
	 *
	 * @param mixed $parsed_block Parsed block.
	 * @return mixed
	 */
	public function start_excerpt( $parsed_block ) {
		if ( ! is_array( $parsed_block ) || 'core/post-excerpt' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return $parsed_block;
		}

		add_filter( 'get_the_excerpt', [ $this, 'get_excerpt' ], 20, 2 );
		add_filter( 'wp_trim_words', [ $this, 'keep_words' ], 10, 4 );

		return $parsed_block;
	}

	/**
	 * Stops building excerpts from characters after a Post Excerpt block.
	 *
	 * @param mixed $block_content Block markup.
	 * @return mixed
	 */
	public function stop_excerpt( $block_content ) {
		remove_filter( 'get_the_excerpt', [ $this, 'get_excerpt' ], 20 );
		remove_filter( 'wp_trim_words', [ $this, 'keep_words' ] );

		return $block_content;
	}

	/**
	 * Returns the text that `wp_trim_words()` received, without a cut.
	 *
	 * @param mixed $text          Trimmed text.
	 * @param mixed $num_words     Number of words.
	 * @param mixed $more          Text after a trimmed text.
	 * @param mixed $original_text Text before the trim.
	 * @return mixed
	 */
	public function keep_words( $text, $num_words, $more, $original_text ) {
		return is_string( $original_text ) ? $original_text : $text;
	}

	/**
	 * Builds the excerpt of a post from the characters of its text.
	 *
	 * @param mixed $excerpt Excerpt.
	 * @param mixed $post    Post.
	 * @return mixed
	 */
	public function get_excerpt( $excerpt, $post ) {
		if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
			return $excerpt;
		}

		$text = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		$text = trim( (string) preg_replace( '/[\n\r\t ]+/', ' ', wp_strip_all_tags( $text ) ) );

		if ( mb_strlen( $text ) <= self::LENGTH ) {
			return $text;
		}

		$words = explode( ' ', rtrim( mb_substr( $text, 0, self::LENGTH ) ) );

		if ( count( $words ) > 1 ) {
			array_pop( $words );
		}

		// Entities keep `wptexturize()` from turning the three dots into an ellipsis.
		return implode( ' ', $words ) . '&#46;&#46;&#46;';
	}
}
