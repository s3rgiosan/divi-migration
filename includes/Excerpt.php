<?php

namespace S3S\WP\DiviMigration;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Divi's automatic excerpt of a post, as Divi's archive and search pages
 * show it (`index.php`, `truncate_post( 270 )`).
 *
 * Divi builds the excerpt from the post content: it removes the caption,
 * post navigation, audio and embed shortcodes and the HTML tags, runs the
 * content filters, keeps the first 270 characters of the text, drops the
 * last word and adds "...". A post that uses the Divi Builder takes the
 * content from the excerpt cache that Divi keeps in post meta.
 *
 * The excerpt keeps the character references of Divi's output, such as
 * `&#8217;`, so the page shows the same text.
 */
final class Excerpt {

	/**
	 * Post meta that holds the excerpt that the conversion wrote, so a
	 * reset removes it and a new conversion writes it again.
	 */
	const META = '_s3s_divi_migration_excerpt';

	/**
	 * Post meta that holds a second copy of the written excerpt. The theme
	 * kit compares it with the excerpt to find an excerpt that no editor
	 * changed. `cleanup` keeps it, so it stays after the cutover and after
	 * the plugin is removed.
	 */
	const SAVED_META = '_divi_list_excerpt';

	/**
	 * Number of characters that Divi keeps.
	 */
	const LENGTH = 270;

	/**
	 * Post types that Divi's archive and search pages list with an
	 * excerpt. A product keeps its short description.
	 */
	const POST_TYPES = [ 'post', 'page' ];

	/**
	 * Post formats that Divi's archive pages list without an excerpt.
	 */
	const NO_EXCERPT_FORMATS = [ 'link', 'audio', 'quote' ];

	/**
	 * Divi's excerpt cache of a builder post, and the time it was built.
	 */
	const CACHE_META      = '_et_pb_truncate_post';
	const CACHE_DATE_META = '_et_pb_truncate_post_date';

	/**
	 * Returns the excerpt to write for a post, or an empty excerpt, with a
	 * note for the report when the post gets no excerpt for a reason that
	 * needs a check.
	 *
	 * @param WP_Post $post Post.
	 * @return array{excerpt: string, outcome: string, note: string} Outcome: `written`, `kept`, `not written`, or empty when the post type or format has no excerpt.
	 */
	public static function plan( WP_Post $post ): array {
		$plan = [
			'excerpt' => '',
			'outcome' => '',
			'note'    => '',
		];

		if ( ! in_array( $post->post_type, self::POST_TYPES, true ) || in_array( get_post_format( $post ), self::NO_EXCERPT_FORMATS, true ) ) {
			return $plan;
		}

		$written = get_post_meta( $post->ID, self::META, true );

		if ( '' !== $post->post_excerpt && $post->post_excerpt !== $written ) {
			$plan['outcome'] = 'kept';
			$plan['note']    = 'excerpt kept: manual excerpt';

			return $plan;
		}

		// Divi shows the password form in place of the excerpt.
		if ( '' !== $post->post_password ) {
			$plan['outcome'] = 'not written';
			$plan['note']    = 'excerpt not written: password-protected post';

			return $plan;
		}

		$excerpt = self::divi( $post );

		if ( null === $excerpt ) {
			$plan['outcome'] = 'not written';
			$plan['note']    = 'excerpt not written: no Divi excerpt cache';

			return $plan;
		}

		if ( '' === $excerpt ) {
			$plan['outcome'] = 'not written';
			$plan['note']    = 'excerpt not written: the post has no text';

			return $plan;
		}

		// Divi runs the shortcodes, which the conversion cannot do.
		if ( self::has_shortcode( $excerpt ) ) {
			$plan['outcome'] = 'not written';
			$plan['note']    = 'excerpt not written: shortcode in the excerpt';

			return $plan;
		}

		$plan['excerpt'] = self::protect( $excerpt );
		$plan['outcome'] = 'written';

		return $plan;
	}

	/**
	 * Returns Divi's excerpt of a post, or null when Divi builds it from
	 * the rendered builder content and its excerpt cache is not valid.
	 *
	 * @param WP_Post $post Post.
	 * @return string|null
	 */
	public static function divi( WP_Post $post ): ?string {
		$content = Content::source( $post );

		foreach ( [ 'caption', 'et_pb_post_nav', 'audio', 'embed' ] as $tag ) {
			$content = (string) preg_replace( '@\[' . $tag . '[^\]]*?\].*?\[\/' . $tag . ']@si', '', $content );
		}

		$content = wp_strip_all_tags( $content );

		if ( PageLayout::used_builder( $post ) ) {
			$cached = self::cached( $post, $content );

			if ( '' === $cached ) {
				return null;
			}

			return self::truncate( $cached );
		}

		return self::truncate( self::render( $content ) );
	}

	/**
	 * Runs the content filters of WordPress that change the text of
	 * content without tags: a URL on its own line with an oEmbed provider
	 * becomes an embed, which has no text, then texturize, paragraphs,
	 * "WordPress" and smilies. Shortcodes stay as they are.
	 *
	 * @param string $text Content without HTML tags.
	 * @return string HTML.
	 */
	public static function render( string $text ): string {
		if ( 1 === preg_match( '#(^|\s|>)https?://#i', $text ) ) {
			$oembed = _wp_oembed_get_object();
			$text   = (string) preg_replace_callback(
				'|^(\s*)(https?://[^\s<>"]+)(\s*)$|im',
				fn( array $matches ) => false !== $oembed->get_provider( $matches[2], [ 'discover' => false ] ) ? $matches[1] . $matches[3] : $matches[0],
				$text
			);
		}

		$text = wptexturize( $text );
		$text = wpautop( $text );
		$text = shortcode_unautop( $text );
		$text = capital_P_dangit( $text );

		return convert_smilies( $text );
	}

	/**
	 * Cuts rendered content as Divi's `truncate_post()` does: the first 270
	 * characters of its text without the last word, then "...". The dots
	 * and the cut apply when the rendered content is longer than 270 bytes.
	 *
	 * @param string $html Rendered content.
	 * @return string
	 */
	public static function truncate( string $html ): string {
		$dots = strlen( $html ) > self::LENGTH ? '...' : '';

		$text = (string) preg_replace( '/<span class="et-pb-icon .*<\/span>/', '', $html );
		$text = wp_strip_all_tags( $text );
		$text = trim( (string) preg_replace( "/[\n\r\t ]+/", ' ', $text ), ' ' );

		preg_match_all( '/./u', $text, $characters );

		$text = rtrim( implode( '', array_slice( $characters[0], 0, self::LENGTH ) ) );

		if ( '' === $dots ) {
			return $text;
		}

		$words = explode( ' ', $text );

		if ( count( $words ) > 1 ) {
			array_pop( $words );
		}

		$text = implode( ' ', $words );

		return '' !== $text ? $text . $dots : '';
	}

	/**
	 * Writes the characters that Divi left untexturized as character
	 * references, so the `wptexturize()` of the page shows them as they
	 * are: straight double and single quotes, and three dots that are not
	 * at the end. The three dots at the end stay, because the theme kit
	 * writes them as references when it shows the excerpt. Character
	 * references that are in the excerpt stay as they are.
	 *
	 * @param string $excerpt Divi's excerpt.
	 * @return string
	 */
	public static function protect( string $excerpt ): string {
		$excerpt = str_replace( [ '"', "'" ], [ '&quot;', '&#039;' ], $excerpt );

		return (string) preg_replace( '/\.\.\.(?!\s*$)/', '&#46;&#46;&#46;', $excerpt );
	}

	/**
	 * Writes a post's excerpt, and keeps it in the conversion meta. The
	 * post keeps its modified date.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $excerpt Excerpt.
	 * @return bool Whether the excerpt was saved.
	 */
	public static function write( WP_Post $post, string $excerpt ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_post() changes the modified date.
		$updated = $wpdb->update( $wpdb->posts, [ 'post_excerpt' => $excerpt ], [ 'ID' => $post->ID ] );

		clean_post_cache( $post->ID );

		if ( false === $updated ) {
			return false;
		}

		update_post_meta( $post->ID, self::META, wp_slash( $excerpt ) );
		update_post_meta( $post->ID, self::SAVED_META, wp_slash( $excerpt ) );

		return true;
	}

	/**
	 * Removes the excerpt that the conversion wrote, and its copies in post
	 * meta. An excerpt that was changed after the conversion stays.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function restore( WP_Post $post ): void {
		global $wpdb;

		if ( ! metadata_exists( 'post', $post->ID, self::META ) ) {
			return;
		}

		$written = get_post_meta( $post->ID, self::META, true );
		$current = (string) get_post_field( 'post_excerpt', $post->ID, 'raw' );

		if ( $current === $written ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_post() changes the modified date.
			$wpdb->update( $wpdb->posts, [ 'post_excerpt' => '' ], [ 'ID' => $post->ID ] );

			clean_post_cache( $post->ID );
		}

		if ( get_post_meta( $post->ID, self::SAVED_META, true ) === $written ) {
			delete_post_meta( $post->ID, self::SAVED_META );
		}

		delete_post_meta( $post->ID, self::META );
	}

	/**
	 * Whether text holds a shortcode that the site renders: a registered
	 * shortcode, or a Divi module. Other text in brackets prints as it is.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function has_shortcode( string $text ): bool {
		preg_match_all( '/\[\/?([a-zA-Z_][\w-]*)/', $text, $matches );

		foreach ( $matches[1] as $tag ) {
			if ( shortcode_exists( $tag ) || str_starts_with( $tag, 'et_pb_' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns Divi's excerpt cache of a builder post, or an empty string
	 * when the post has none or a global module in it changed after the
	 * cache was built.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content Post content without HTML tags.
	 * @return string
	 */
	private static function cached( WP_Post $post, string $content ): string {
		$cached = get_post_meta( $post->ID, self::CACHE_META, true );

		if ( ! is_string( $cached ) || ! $cached ) {
			return '';
		}

		$date = get_post_meta( $post->ID, self::CACHE_DATE_META, true );
		$date = is_string( $date ) && '' !== $date ? $date : $post->post_modified;

		preg_match_all( '/\sglobal_module="(\d+)"/', $content, $matches );

		foreach ( array_unique( array_map( 'intval', $matches[1] ) ) as $layout_id ) {
			// Both dates use the `Y-m-d H:i:s` format, so they compare as strings.
			if ( $layout_id > 0 && strcmp( (string) get_post_field( 'post_modified', $layout_id ), $date ) > 0 ) {
				return '';
			}
		}

		return $cached;
	}
}
