<?php

namespace S3S\WP\DiviMigration\Shortcodes;

use S3S\WP\DiviMigration\Content;
use ReflectionFunction;
use ReflectionMethod;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the shortcode tags that content and widgets use, with the code that
 * registers each tag on the running site.
 *
 * Divi module shortcodes (`et_pb_*`) are left out: the conversion rules read
 * them. A tag that no code registers stops rendering; so does a tag whose
 * code goes away with Divi or one of its plugins.
 *
 * Text in square brackets that no code registers counts as a shortcode only
 * when it looks like one (see `is_shortcode()`). Other bracketed text, such
 * as script indexes (`[i]`) and words in brackets (`[Note]`), is counted apart.
 */
class Census {

	/**
	 * Matches an opening shortcode tag: a letter, then word characters or
	 * hyphens, then a space, `]` or `/`. Numbers, closing tags and `[CDATA[`
	 * do not match. The second group holds the text after the tag up to the
	 * next bracket: the attributes, if any.
	 */
	const TAG_PATTERN = '/\[([a-zA-Z][\w-]*)(?=[\s\]\/])([^\[\]]*)/';

	/**
	 * Matches a tag name that a plugin can register without attributes: two
	 * or more lowercase letters, digits, underscores or hyphens.
	 */
	const BARE_NAME_PATTERN = '/^[a-z][a-z0-9_-]+$/';

	/**
	 * Tag prefixes that the conversion rules read.
	 */
	const SKIPPED_PREFIXES = [ 'et_pb_' ];

	/**
	 * Widget options and the instance key that holds their text.
	 */
	const WIDGET_OPTIONS = [
		'widget_text'        => 'text',
		'widget_custom_html' => 'content',
		'widget_block'       => 'content',
	];

	/**
	 * Uses per tag: the use count and the places, keyed by tag.
	 *
	 * @var array<string, array{uses: int, places: string[]}>
	 */
	private array $tags = [];

	/**
	 * Uses of bracketed text that is not a shortcode, keyed by the text.
	 *
	 * @var array<string, int>
	 */
	private array $text = [];

	/**
	 * Counts the tags in the content of posts.
	 *
	 * @param string[] $post_types Post types.
	 * @param string[] $statuses   Post statuses.
	 * @return void
	 */
	public function add_posts( array $post_types, array $statuses ): void {
		$ids = get_posts(
			[
				'post_type'        => $post_types,
				'post_status'      => $statuses,
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			]
		);

		$processed = 0;

		foreach ( $ids as $id ) {
			$this->add_text( (string) get_post_field( 'post_content', (int) $id, 'raw' ), (string) $id );

			Content::flush_runtime_cache( ++$processed );
		}
	}

	/**
	 * Counts the tags in text, HTML and block widgets.
	 *
	 * @return void
	 */
	public function add_widgets(): void {
		foreach ( self::WIDGET_OPTIONS as $option => $key ) {
			$instances = get_option( $option, [] );

			if ( ! is_array( $instances ) ) {
				continue;
			}

			$id_base = substr( $option, strlen( 'widget_' ) );

			foreach ( $instances as $number => $instance ) {
				if ( ! is_array( $instance ) || ! is_string( $instance[ $key ] ?? null ) ) {
					continue;
				}

				$this->add_text( $instance[ $key ], 'widget:' . str_replace( '_', '-', $id_base ) . '-' . $number );
			}
		}
	}

	/**
	 * Counts the tags in one text.
	 *
	 * @param string $text  Text.
	 * @param string $place Where the text comes from: a post ID or `widget:<id>`.
	 * @return void
	 */
	public function add_text( string $text, string $place ): void {
		foreach ( self::matches( $text ) as $match ) {
			$tag = $match['tag'];

			if ( ! $match['shortcode'] ) {
				$this->text[ $tag ] = ( $this->text[ $tag ] ?? 0 ) + 1;
				continue;
			}

			$this->tags[ $tag ]['uses'] = ( $this->tags[ $tag ]['uses'] ?? 0 ) + 1;

			if ( ! in_array( $place, $this->tags[ $tag ]['places'] ?? [], true ) ) {
				$this->tags[ $tag ]['places'][] = $place;
			}
		}
	}

	/**
	 * Returns each opening tag in a text that the conversion rules do not
	 * read, in order, and whether it counts as a shortcode (see
	 * `is_shortcode()`).
	 *
	 * @param string $text Text.
	 * @return array<int, array{tag: string, shortcode: bool}>
	 */
	public static function matches( string $text ): array {
		$found = preg_match_all( self::TAG_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		if ( ! $found ) {
			return [];
		}

		$tags = [];

		foreach ( $matches as $match ) {
			$tag = $match[1][0];

			if ( self::is_skipped( $tag ) ) {
				continue;
			}

			$offset   = (int) $match[0][1];
			$previous = $offset > 0 ? $text[ $offset - 1 ] : '';

			$tags[] = [
				'tag'       => $tag,
				'shortcode' => self::is_shortcode( $tag, $match[2][0], $previous, $text ),
			];
		}

		return $tags;
	}

	/**
	 * Returns one row per tag, the most used first.
	 *
	 * @return array<int, array{tag: string, uses: int, places: string, registered_by: string}>
	 */
	public function rows(): array {
		global $shortcode_tags;

		$tags = $this->tags;
		uasort( $tags, fn( array $a, array $b ) => $b['uses'] <=> $a['uses'] );

		$rows = [];

		foreach ( $tags as $tag => $entry ) {
			$rows[] = [
				'tag'           => $tag,
				'uses'          => $entry['uses'],
				'places'        => implode( ',', $entry['places'] ),
				'registered_by' => isset( $shortcode_tags[ $tag ] ) ? self::owner( $shortcode_tags[ $tag ] ) : '',
			];
		}

		return $rows;
	}

	/**
	 * Returns the uses of bracketed text that is not a shortcode, keyed by
	 * the text, the most used first.
	 *
	 * @return array<string, int>
	 */
	public function text(): array {
		$text = $this->text;
		arsort( $text );

		return $text;
	}

	/**
	 * Whether a tag in text is a shortcode.
	 *
	 * A registered tag is a shortcode. A tag that no code registers is a
	 * shortcode when it has a `name=value` attribute, or when the text closes it
	 * (`[/tag]`), or when its name has two or more lowercase letters, digits,
	 * underscores or hyphens (`[some-plugin-feed]`). A tag right after a
	 * letter, digit or underscore is never such a shortcode: it is an index
	 * in a script (`items[key]`) or a CSS attribute selector (`a[href]`).
	 *
	 * @param string $tag      Tag name.
	 * @param string $rest     Text after the tag up to the next bracket: its attributes.
	 * @param string $previous Character before the opening bracket, or an empty string.
	 * @param string $text     Text that holds the tag.
	 * @return bool
	 */
	private static function is_shortcode( string $tag, string $rest, string $previous, string $text ): bool {
		if ( shortcode_exists( $tag ) ) {
			return true;
		}

		$is_after_word = 1 === preg_match( '/^\w$/', $previous );

		if ( $is_after_word ) {
			return false;
		}

		$has_attributes = str_contains( $rest, '=' );
		$is_closed      = str_contains( $text, '[/' . $tag . ']' );
		$is_bare_name   = 1 === preg_match( self::BARE_NAME_PATTERN, $tag );

		return $has_attributes || $is_closed || $is_bare_name;
	}

	/**
	 * Whether the conversion rules read a tag.
	 *
	 * @param string $tag Shortcode tag.
	 * @return bool
	 */
	private static function is_skipped( string $tag ): bool {
		foreach ( self::SKIPPED_PREFIXES as $prefix ) {
			if ( str_starts_with( $tag, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns where a shortcode callback is defined: `core`, `plugin:<slug>`,
	 * `mu-plugin:<file>`, `theme:<slug>`, or the file path.
	 *
	 * @param callable $callback Shortcode callback.
	 * @return string
	 */
	private static function owner( $callback ): string {
		try {
			if ( is_array( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$reflection = new ReflectionMethod( $callback );
			} else {
				$reflection = new ReflectionFunction( $callback );
			}
		} catch ( Throwable $error ) {
			return 'unknown';
		}

		$file = wp_normalize_path( (string) $reflection->getFileName() );

		$roots = [
			'plugin:'    => wp_normalize_path( WP_PLUGIN_DIR ) . '/',
			'mu-plugin:' => wp_normalize_path( WPMU_PLUGIN_DIR ) . '/',
			'theme:'     => wp_normalize_path( get_theme_root() ) . '/',
		];

		foreach ( $roots as $label => $root ) {
			if ( str_starts_with( $file, $root ) ) {
				return $label . strtok( substr( $file, strlen( $root ) ), '/' );
			}
		}

		if ( str_starts_with( $file, wp_normalize_path( ABSPATH . WPINC ) ) ) {
			return 'core';
		}

		return '' !== $file ? $file : 'unknown';
	}
}
