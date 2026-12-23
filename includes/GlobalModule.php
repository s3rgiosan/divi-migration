<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Parser\Parser;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a Divi global module the way Divi renders it on the front end, for
 * the converter and for coverage.
 */
final class GlobalModule {

	/**
	 * Returns a global module as Divi renders it.
	 *
	 * Divi starts from the copy saved in the page and replaces each setting
	 * the Library item also sets, except the settings the item leaves out of
	 * the sync (`_et_pb_excluded_global_options`) and a section's
	 * `next_background_color` and `prev_background_color`. The content comes
	 * from the item when it is synced, otherwise from the page. An item with
	 * the excluded settings meta syncs its content unless the list holds
	 * `et_pb_content_field`. An item without the meta uses Divi's older
	 * sync: the content syncs only when the page module's `saved_tabs` holds
	 * `general` or is `all`. An inner row reads a Library row as an inner
	 * row with inner columns.
	 *
	 * @param Node   $node   Module node with a `global_module` setting.
	 * @param Parser $parser Parser for the Library item's content.
	 * @return Node|null The merged module without `global_module`, or null
	 *                   when the node is not global, or the Library item or
	 *                   its module is missing.
	 */
	public static function resolve( Node $node, Parser $parser ): ?Node {
		$layout_id = (int) $node->attr( 'global_module' );

		if ( $layout_id <= 0 ) {
			return null;
		}

		$layout = get_post( $layout_id );

		if ( ! $layout instanceof \WP_Post || 'et_pb_layout' !== $layout->post_type ) {
			return null;
		}

		// A converted Library item keeps its Divi content in the backup.
		$source = Content::source( $layout );

		if ( 'et_pb_row_inner' === $node->tag ) {
			$source = str_replace( [ 'et_pb_row', 'et_pb_column' ], [ 'et_pb_row_inner', 'et_pb_column_inner' ], $source );
		}

		$global = self::find( $parser->parse( $source ), $node->tag );

		if ( null === $global ) {
			return null;
		}

		$excluded   = self::excluded( $layout_id );
		$saved_tabs = $node->attr( 'saved_tabs' );
		$content    = metadata_exists( 'post', $layout_id, '_et_pb_excluded_global_options' )
			? ! in_array( 'et_pb_content_field', $excluded, true )
			: str_contains( $saved_tabs, 'general' ) || 'all' === $saved_tabs;

		if ( 'et_pb_section' === $node->tag ) {
			array_push( $excluded, 'next_background_color', 'prev_background_color' );
		}

		$merged = new Node( $node->tag, array_merge( $node->attrs, array_diff_key( $global->attrs, array_flip( $excluded ) ) ) );

		$merged->children = $content ? $global->children : $node->children;
		$merged->content  = $content ? $global->content : $node->content;
		$merged->segments = $content ? $global->segments : $node->segments;

		unset( $merged->attrs['global_module'] );

		return $merged;
	}

	/**
	 * Returns the settings that a Library item leaves out of the sync.
	 *
	 * @param int $layout_id Library item ID.
	 * @return string[]
	 */
	public static function excluded( int $layout_id ): array {
		$excluded = json_decode( (string) get_post_meta( $layout_id, '_et_pb_excluded_global_options', true ), true );

		return is_array( $excluded ) ? array_values( array_filter( $excluded, 'is_string' ) ) : [];
	}

	/**
	 * Returns the first node with a tag, searching depth first.
	 *
	 * @param Node   $node Node to search.
	 * @param string $tag  Tag to find.
	 * @return Node|null
	 */
	private static function find( Node $node, string $tag ): ?Node {
		foreach ( $node->children as $child ) {
			if ( $child->tag === $tag ) {
				return $child;
			}

			$match = self::find( $child, $tag );

			if ( null !== $match ) {
				return $match;
			}
		}

		return null;
	}
}
