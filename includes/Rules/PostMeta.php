<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the blocks of a post meta line, as the Blog and Post Title modules
 * print it: the author with Divi's "by" text, the date, the categories and
 * the comments count, with a "|" between the items. The texts that Divi
 * prints between the items are plain text, with no element of their own,
 * and the theme kit shows the blocks inline, so the line is one line of
 * text.
 */
class PostMeta {

	/**
	 * Class of the meta line group.
	 */
	const CLASS_NAME = 'is-divi-post-meta';

	/**
	 * Divi's separator between the items of the meta line.
	 */
	const SEPARATOR = '|';

	/**
	 * Class of the comments count. The theme kit prints Divi's comments text
	 * in place of the number.
	 */
	const COMMENTS_CLASS = 'is-divi-comments-count';

	/**
	 * Key in the comments count's `metadata` that holds Divi's comments
	 * texts for the theme kit.
	 */
	const COMMENTS_KEY = 'diviComments';

	/**
	 * Returns the blocks of the items, with a separator between the items.
	 *
	 * The categories and the comments count can print nothing: a page has
	 * no categories, and the Post Title module hides the count of a post
	 * that takes no comments. Their separator goes in the block, as the
	 * Post Terms prefix or in the comments texts, so it shows only with the
	 * item, as in Divi. The other items always print, so their separator is
	 * plain text.
	 *
	 * When only the categories come before the comments count, the separator
	 * also depends on them: the texts name the taxonomy, and the theme kit
	 * prints the separator only for a post with terms in it.
	 *
	 * @param array[][] $items Block specs of each item.
	 * @return array[]
	 */
	public static function line( array $items ): array {
		$blocks = [];
		$prints = false;

		foreach ( array_values( array_filter( $items ) ) as $index => $item ) {
			if ( 0 < $index ) {
				if ( 'core/post-terms' === $item[0]['name'] ) {
					$item[0]['attributes']['prefix'] = self::SEPARATOR . ' ';
				} elseif ( 'core/post-comments-count' === $item[0]['name'] ) {
					$item[0]['attributes']['metadata'][ self::COMMENTS_KEY ]['prefix'] = self::SEPARATOR;

					if ( ! $prints ) {
						$item[0]['attributes']['metadata'][ self::COMMENTS_KEY ]['prefixTaxonomy'] = 'category';
					}
				} else {
					$blocks[] = self::text( self::SEPARATOR );
				}
			}

			// The categories are the only item before the comments count that can print nothing.
			$prints = $prints || 'core/post-terms' !== $item[0]['name'];

			array_push( $blocks, ...$item );
		}

		return $blocks;
	}

	/**
	 * Returns the author item: the author name with the text of Divi's
	 * pattern before and after it. `%s` in the pattern marks the author.
	 *
	 * @param string $pattern Translated pattern, such as "by %s".
	 * @return array[]
	 */
	public static function author( string $pattern ): array {
		[ $before, $after ] = array_pad( explode( '%s', $pattern, 2 ), 2, '' );

		return array_values(
			array_filter(
				[
					'' !== trim( $before ) ? self::text( trim( $before ) ) : null,
					Spec::block( 'core/post-author-name', [ 'isLink' => true ] ),
					'' !== trim( $after ) ? self::text( trim( $after ) ) : null,
				]
			)
		);
	}

	/**
	 * Returns the date item.
	 *
	 * @param string $format PHP date format.
	 * @return array[]
	 */
	public static function date( string $format ): array {
		return [ Spec::block( 'core/post-date', [ 'format' => $format ] ) ];
	}

	/**
	 * Returns the categories item, with Divi's ", " between the links.
	 *
	 * @return array[]
	 */
	public static function categories(): array {
		return [ Spec::block( 'core/post-terms', [ 'term' => 'category' ] ) ];
	}

	/**
	 * Returns the comments item: a comments count with Divi's texts for the
	 * theme kit. `%s` in a text marks the number.
	 *
	 * @param array{zero: string, one: string, more: string} $texts  Texts for 0, 1 and more comments.
	 * @param bool                                           $link   Whether the text links to the comment form, and hides when the
	 *                                                               post has no comments and takes no comments or pings.
	 * @return array[]
	 */
	public static function comments( array $texts, bool $link ): array {
		return [
			Spec::block(
				'core/post-comments-count',
				[
					'className' => self::COMMENTS_CLASS,
					'metadata'  => [ self::COMMENTS_KEY => $texts + [ 'link' => $link ] ],
				]
			),
		];
	}

	/**
	 * Returns plain text for the meta line. The text has no element of its
	 * own, as in Divi's meta line.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function text( string $text ): array {
		return Spec::block( 'core/html', [ 'content' => esc_html( $text ) ] );
	}
}
