<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Shortcodes\Census;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the content that repeats across posts, as candidates for synced
 * patterns and template parts.
 *
 * - Global modules: the Library items that pages use, and the posts that
 *   use each one. `convert` makes each one a synced pattern.
 * - Sections and rows that are the same in several posts but are not
 *   global modules. Two copies are the same when their modules, settings
 *   and text are the same; the settings that Divi changes on each save,
 *   such as the builder version, do not count. A repeated row inside a
 *   repeated section is not listed again.
 * - Shortcodes with the same attributes in several posts, such as a Bloom
 *   opt-in. The map's `shortcodes` key can put a part in their place.
 */
final class Reuse {

	/**
	 * Settings that Divi changes on each save, or that do not change how a
	 * module looks.
	 */
	const VOLATILE = [ '_builder_version', '_module_preset', '_dynamic_attributes', 'global_colors_info', 'theme_builder_area', 'sticky_enabled', 'hover_enabled' ];

	/**
	 * Module tags that the report compares.
	 */
	const UNITS = [ 'et_pb_section', 'et_pb_fullwidth_section', 'et_pb_specialty_section', 'et_pb_row', 'et_pb_row_inner' ];

	/**
	 * Posts per global module, keyed by Library item ID.
	 *
	 * @var array<int, array<int, true>>
	 */
	private array $globals = [];

	/**
	 * Posts and a text sample per repeated section or row, keyed by hash.
	 *
	 * @var array<string, array{tag: string, posts: array<int, true>, sample: string}>
	 */
	private array $units = [];

	/**
	 * Posts per shortcode, keyed by the shortcode as written.
	 *
	 * @var array<string, array<int, true>>
	 */
	private array $shortcodes = [];

	/**
	 * Posts with Divi content, in the order they were read, for the second
	 * pass.
	 *
	 * @var array<int, true>
	 */
	private array $divi_ids = [];

	/**
	 * Reads the Divi content of posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return void
	 */
	public function add_divi_posts( array $ids ): void {
		foreach ( Content::load_posts( $ids ) as $id => $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$source = Content::source( $post );
			$root   = ( new Parser() )->parse( $source );

			$this->divi_ids[ $id ] = true;

			$this->count( $root, $id );
			$this->add_shortcodes( $source, $id );
		}
	}

	/**
	 * Reads the shortcodes of classic posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return void
	 */
	public function add_classic_posts( array $ids ): void {
		foreach ( Content::load_posts( $ids ) as $id => $post ) {
			if ( $post instanceof WP_Post ) {
				$this->add_shortcodes( Content::source( $post ), $id );
			}
		}
	}

	/**
	 * Returns the candidates used in at least a number of posts, most used
	 * first.
	 *
	 * @param int $min Smallest number of posts.
	 * @return array<int, array{kind: string, key: string, name: string, posts: int, post_ids: string}>
	 */
	public function rows( int $min ): array {
		$rows = [];

		foreach ( $this->globals as $layout_id => $posts ) {
			$type   = get_post_type( $layout_id );
			$title  = false !== $type ? get_the_title( $layout_id ) : '(missing Library item)';
			$rows[] = self::row( 'global', (string) $layout_id, $title, array_keys( $posts ) );
		}

		foreach ( $this->repeated_units( $min ) as $hash => $unit ) {
			$rows[] = self::row( str_replace( [ 'et_pb_', '_inner' ], '', $unit['tag'] ), substr( $hash, 0, 8 ), $unit['sample'], array_keys( $unit['posts'] ) );
		}

		foreach ( $this->shortcodes as $shortcode => $posts ) {
			if ( count( $posts ) >= $min ) {
				$rows[] = self::row( 'shortcode', $shortcode, '', array_keys( $posts ) );
			}
		}

		usort( $rows, fn( array $a, array $b ) => [ $b['posts'], $a['kind'] ] <=> [ $a['posts'], $b['kind'] ] );

		return $rows;
	}

	/**
	 * Returns the sections and rows used in at least a number of posts. A
	 * row or section inside a listed one is not listed.
	 *
	 * @param int $min Smallest number of posts.
	 * @return array<string, array{tag: string, posts: array<int, true>, sample: string}>
	 */
	private function repeated_units( int $min ): array {
		$listed = [];

		$walk = function ( Node $node ) use ( &$walk, &$listed, $min ): void {
			foreach ( $node->children as $child ) {
				if ( '' !== $child->attr( 'global_module' ) ) {
					continue;
				}

				if ( in_array( $child->tag, self::UNITS, true ) ) {
					$hash = self::hash( $child );

					if ( count( $this->units[ $hash ]['posts'] ?? [] ) >= $min ) {
						$listed[ $hash ] = $this->units[ $hash ];

						continue;
					}
				}

				$walk( $child );
			}
		};

		// The trees are not kept, so parse again the posts that can hold a listed section or row.
		$candidates = [];

		foreach ( $this->units as $unit ) {
			if ( count( $unit['posts'] ) >= $min ) {
				$candidates += $unit['posts'];
			}
		}

		foreach ( Content::load_posts( array_keys( array_intersect_key( $this->divi_ids, $candidates ) ) ) as $post ) {
			if ( $post instanceof WP_Post ) {
				$walk( ( new Parser() )->parse( Content::source( $post ) ) );
			}
		}

		return $listed;
	}

	/**
	 * Counts the global modules, sections and rows of a module tree.
	 *
	 * @param Node $node Module.
	 * @param int  $id   Post ID.
	 * @return void
	 */
	private function count( Node $node, int $id ): void {
		foreach ( $node->children as $child ) {
			$layout_id = (int) $child->attr( 'global_module' );

			if ( $layout_id > 0 ) {
				$this->globals[ $layout_id ][ $id ] = true;

				continue;
			}

			if ( in_array( $child->tag, self::UNITS, true ) && self::has_modules( $child ) ) {
				$hash = self::hash( $child );

				$this->units[ $hash ] ??= [
					'tag'    => $child->tag,
					'posts'  => [],
					'sample' => self::sample( $child ),
				];

				$this->units[ $hash ]['posts'][ $id ] = true;
			}

			$this->count( $child, $id );
		}
	}

	/**
	 * Counts the shortcodes in content that a plugin registers, or that
	 * an Elegant Themes plugin such as Bloom or Monarch writes. Module
	 * shortcodes that the parser reads are left out.
	 *
	 * @param string $content Content.
	 * @param int    $id      Post ID.
	 * @return void
	 */
	private function add_shortcodes( string $content, int $id ): void {
		preg_match_all( Census::TAG_PATTERN, $content, $matches, PREG_SET_ORDER );

		foreach ( $matches as [ , $tag, $rest ] ) {
			$is_module = Parser::is_module( $tag );
			$is_known  = shortcode_exists( $tag ) || str_starts_with( $tag, 'et_' );

			if ( $is_module || ! $is_known ) {
				continue;
			}

			$attrs = trim( (string) preg_replace( '/\s+/', ' ', rtrim( $rest, '/ ' ) ) );
			$key   = '[' . $tag . ( '' !== $attrs ? ' ' . $attrs : '' ) . ']';

			$this->shortcodes[ $key ][ $id ] = true;
		}
	}

	/**
	 * Returns a report row.
	 *
	 * @param string $kind  Kind: `global`, `section`, `row` or `shortcode`.
	 * @param string $key   Library item ID, hash or shortcode.
	 * @param string $name  Title or text sample.
	 * @param int[]  $posts Post IDs.
	 * @return array{kind: string, key: string, name: string, posts: int, post_ids: string}
	 */
	private static function row( string $kind, string $key, string $name, array $posts ): array {
		sort( $posts );

		$shown = array_slice( $posts, 0, 10 );
		$more  = count( $posts ) - count( $shown );

		return [
			'kind'     => $kind,
			'key'      => $key,
			'name'     => $name,
			'posts'    => count( $posts ),
			'post_ids' => implode( ',', $shown ) . ( $more > 0 ? " (+{$more})" : '' ),
		];
	}

	/**
	 * Returns a hash of a module tree: its tags, settings and text, without
	 * the volatile settings.
	 *
	 * @param Node $node Module.
	 * @return string
	 */
	private static function hash( Node $node ): string {
		return md5( (string) wp_json_encode( self::shape( $node ) ) );
	}

	/**
	 * Returns a module tree as nested arrays, without the volatile settings
	 * and with spaces collapsed in the text.
	 *
	 * Convert keeps the text of a section, row or column in its place among
	 * the children, so the shape of a node with children also holds the
	 * position of each piece of text that is not blank. A node without
	 * children or without such text has no positions in its shape.
	 *
	 * @param Node $node Module.
	 * @return array
	 */
	private static function shape( Node $node ): array {
		$attrs = array_filter(
			array_diff_key( $node->attrs, array_flip( self::VOLATILE ) ),
			fn( $value, $name ) => ! str_ends_with( (string) $name, '_last_edited' ),
			ARRAY_FILTER_USE_BOTH
		);

		ksort( $attrs );

		$shape = [
			$node->tag,
			$attrs,
			trim( (string) preg_replace( '/\s+/', ' ', $node->content ) ),
			array_map( [ self::class, 'shape' ], $node->children ),
		];

		$segments = [];

		foreach ( $node->segments as $index => $text ) {
			$collapsed = trim( (string) preg_replace( '/\s+/', ' ', $text ) );

			if ( '' !== $collapsed ) {
				$segments[ $index ] = $collapsed;
			}
		}

		if ( [] !== $node->children && [] !== $segments ) {
			ksort( $segments );

			$shape[] = $segments;
		}

		return $shape;
	}

	/**
	 * Whether a section or row holds at least one module.
	 *
	 * @param Node $node Section or row.
	 * @return bool
	 */
	private static function has_modules( Node $node ): bool {
		foreach ( $node->children as $child ) {
			$is_layout = in_array( $child->tag, [ ...self::UNITS, 'et_pb_column', 'et_pb_column_inner' ], true );

			if ( ! $is_layout || self::has_modules( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the first words of the text of a module tree.
	 *
	 * @param Node $node Module.
	 * @return string
	 */
	private static function sample( Node $node ): string {
		$text = $node->content;

		foreach ( $node->children as $child ) {
			$text .= ' ' . self::sample( $child );
		}

		$text = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( $text ) ), ENT_QUOTES, 'UTF-8' ) ) );

		return mb_strlen( $text ) > 60 ? rtrim( mb_substr( $text, 0, 59 ) ) . '…' : $text;
	}
}
