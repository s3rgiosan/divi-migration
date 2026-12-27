<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_Post;

/**
 * Builds the automatic excerpts of the Post Excerpt block from characters, as
 * Divi's post lists do: the first 270 characters of the post text, without
 * the last partial word, followed by "...".
 *
 * A post with a stored excerpt shows it as it is stored, without a cut. The
 * conversion can store Divi's own excerpt there (the map's `excerpts`), with
 * a copy in the `_divi_list_excerpt` post meta. While the two are equal, the
 * Yoast SEO social descriptions and the feed use the excerpt that WordPress
 * builds from the post content, as on the Divi site. An excerpt that an
 * editor changed is used everywhere.
 */
class Excerpts {

	/**
	 * Number of characters that the excerpt keeps.
	 */
	const LENGTH = 270;

	/**
	 * Post meta that holds a copy of the excerpt that the conversion stored.
	 */
	const SAVED_META = '_divi_list_excerpt';

	/**
	 * Priority of core's `wp_trim_excerpt` filter while this class has it
	 * removed, or null.
	 *
	 * @var int|null
	 */
	private ?int $core_priority = null;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block_data', [ $this, 'start_excerpt' ] );
		add_filter( 'render_block_core/post-excerpt', [ $this, 'stop_excerpt' ] );
		add_filter( 'wpseo_opengraph_desc', [ $this, 'social_description' ], 10, 2 );
		add_filter( 'wpseo_twitter_description', [ $this, 'social_description' ], 10, 2 );
		add_filter( 'the_excerpt_rss', [ $this, 'feed_excerpt' ], 1 );
	}

	/**
	 * Whether the stored excerpt of a post is the one that the conversion
	 * stored and no editor changed.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function has_saved_excerpt( WP_Post $post ): bool {
		return has_excerpt( $post ) && get_post_meta( $post->ID, self::SAVED_META, true ) === $post->post_excerpt;
	}

	/**
	 * Returns the excerpt that WordPress builds from the post content: 55
	 * words, then the "more" text. The character excerpt of a Post Excerpt
	 * block does not apply to it.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public function content_excerpt( WP_Post $post ): string {
		$keep_words = remove_filter( 'wp_trim_words', [ $this, 'keep_words' ] );
		$excerpt    = (string) wp_trim_excerpt( '', $post );

		if ( $keep_words ) {
			add_filter( 'wp_trim_words', [ $this, 'keep_words' ], 10, 4 );
		}

		return $excerpt;
	}

	/**
	 * Replaces a Yoast SEO social description that comes from the saved
	 * excerpt with the excerpt built from the post content. Yoast SEO uses
	 * the excerpt when the post has no description of its own.
	 *
	 * @param mixed $description  Description.
	 * @param mixed $presentation Yoast SEO presentation of the page.
	 * @return mixed
	 */
	public function social_description( $description, $presentation ) {
		if ( ! is_string( $description ) || '' === $description || ! is_object( $presentation ) || ! isset( $presentation->model ) || ! is_object( $presentation->model ) ) {
			return $description;
		}

		$model = $presentation->model;

		if ( 'post' !== ( $model->object_type ?? '' ) ) {
			return $description;
		}

		$post = get_post( (int) ( $model->object_id ?? 0 ) );

		if ( ! $post instanceof WP_Post || post_password_required( $post ) || ! $this->has_saved_excerpt( $post ) ) {
			return $description;
		}

		// Yoast SEO strips the tags and joins the white space of the excerpt.
		$plain = fn( string $text ): string => trim( (string) preg_replace( '/[\t\n\r\f ]+/', ' ', strip_shortcodes( wp_strip_all_tags( $text ) ) ) );

		if ( $plain( $description ) !== $plain( $post->post_excerpt ) ) {
			return $description;
		}

		return strip_shortcodes( wp_strip_all_tags( $this->content_excerpt( $post ) ) );
	}

	/**
	 * Gives the feed the excerpt built from the post content when the post
	 * has the saved excerpt.
	 *
	 * @param mixed $excerpt Excerpt.
	 * @return mixed
	 */
	public function feed_excerpt( $excerpt ) {
		$post = get_post();

		if ( ! $post instanceof WP_Post || post_password_required( $post ) || ! $this->has_saved_excerpt( $post ) ) {
			return $excerpt;
		}

		return $this->content_excerpt( $post );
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
		$this->remove_core_excerpt();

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

		if ( null !== $this->core_priority ) {
			add_filter( 'get_the_excerpt', 'wp_trim_excerpt', $this->core_priority, 2 );
			$this->core_priority = null;
		}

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
	 * Returns the stored excerpt of a post, or builds the excerpt from the
	 * characters of its text.
	 *
	 * @param mixed $excerpt Excerpt.
	 * @param mixed $post    Post.
	 * @return mixed
	 */
	public function get_excerpt( $excerpt, $post ) {
		if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
			// These cases keep the excerpt of core, also when its filter is removed.
			return null !== $this->core_priority && is_string( $excerpt ) ? wp_trim_excerpt( $excerpt, $post ) : $excerpt;
		}

		if ( has_excerpt( $post ) ) {
			// Entities keep `wptexturize()` from turning the final three dots into an ellipsis.
			return (string) preg_replace( '/\.\.\.(\s*)$/', '&#46;&#46;&#46;$1', $post->post_excerpt );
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

	/**
	 * Removes core's excerpt filter, so it does not build an excerpt that
	 * get_excerpt() replaces.
	 *
	 * The filter stays when other callbacks of its priority run after it,
	 * because adding it back would move it behind them.
	 *
	 * @return void
	 */
	private function remove_core_excerpt(): void {
		global $wp_filter;

		$priority = has_filter( 'get_the_excerpt', 'wp_trim_excerpt' );

		if ( ! is_int( $priority ) || 'wp_trim_excerpt' !== array_key_last( $wp_filter['get_the_excerpt']->callbacks[ $priority ] ) ) {
			return;
		}

		remove_filter( 'get_the_excerpt', 'wp_trim_excerpt', $priority );
		$this->core_priority = $priority;
	}
}
