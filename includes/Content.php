<?php

namespace S3S\WP\DiviMigration;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, backs up and restores the original content of posts.
 *
 * The original content is kept in post meta, so a post can be converted
 * again from its Divi or classic source, or restored.
 *
 * A run can stop after the backup and before the conversion mark. When the
 * post is edited after that, its content replaces the backup as the original
 * (see is_backup_outdated()).
 */
class Content {

	/**
	 * Meta key for the original content.
	 */
	const BACKUP_META = '_s3s_divi_migration_content';

	/**
	 * Meta key for the time of the last conversion.
	 */
	const CONVERTED_META = '_s3s_divi_migration_converted_at';

	/**
	 * Meta key for the MD5 hash of the content the last conversion saved.
	 */
	const MARKUP_HASH_META = '_s3s_divi_migration_markup_hash';

	/**
	 * Meta key for the MD5 hash of the content that the last site fix of the
	 * cutover saved.
	 */
	const FIX_HASH_META = '_s3s_divi_migration_fix_hash';

	/**
	 * Style key that holds the cell widths of a Table block while the save
	 * filters run.
	 */
	private const HELD_WIDTHS_KEY = 's3sTableWidths';

	/**
	 * Divi's meta key that turns the builder on for a post.
	 */
	const DIVI_BUILDER_META = '_et_pb_use_builder';

	/**
	 * Meta key for the original value of Divi's builder meta: `exists` says
	 * whether the post had the meta, and `value` holds its value.
	 */
	const BUILDER_BACKUP_META = '_s3s_divi_migration_builder';

	/**
	 * Whether content holds Divi Builder modules.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function is_divi( string $content ): bool {
		return str_contains( $content, '[et_pb_' );
	}

	/**
	 * Whether a post holds classic content: no Divi modules and no blocks, or
	 * a backup of classic content from an earlier conversion.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_classic( WP_Post $post ): bool {
		$backup = get_post_meta( $post->ID, self::BACKUP_META, true );

		if ( is_string( $backup ) && '' !== $backup && ! self::is_backup_outdated( $post ) ) {
			return ! self::is_divi( $backup );
		}

		$content = trim( $post->post_content );

		if ( '' === $content ) {
			return false;
		}

		return ! self::is_divi( $content ) && ! has_blocks( $content );
	}

	/**
	 * Returns the content to convert: the backup when the post has one that is
	 * not outdated, otherwise the current content.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function source( WP_Post $post ): string {
		$backup = get_post_meta( $post->ID, self::BACKUP_META, true );
		return is_string( $backup ) && '' !== $backup && ! self::is_backup_outdated( $post ) ? $backup : $post->post_content;
	}

	/**
	 * Whether a post was converted.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_converted( WP_Post $post ): bool {
		$converted_at = get_post_meta( $post->ID, self::CONVERTED_META, true );
		return is_string( $converted_at ) && '' !== $converted_at;
	}

	/**
	 * Whether a converted post's content changed after its last conversion.
	 *
	 * A converted post with no stored hash counts as not edited.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_edited( WP_Post $post ): bool {
		if ( ! self::is_converted( $post ) ) {
			return false;
		}

		$hash = get_post_meta( $post->ID, self::MARKUP_HASH_META, true );

		if ( ! is_string( $hash ) || '' === $hash ) {
			return false;
		}

		$current = md5( $post->post_content );

		return $current !== $hash;
	}

	/**
	 * Whether the current content of a converted post is what the last site
	 * fix of the cutover saved.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_fixed( WP_Post $post ): bool {
		$hash = get_post_meta( $post->ID, self::FIX_HASH_META, true );

		return is_string( $hash ) && md5( $post->post_content ) === $hash;
	}

	/**
	 * Marks the saved content of a post as the work of a site fix, so that a
	 * reset does not take it for an edit.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function mark_fixed( WP_Post $post ): void {
		update_post_meta( $post->ID, self::FIX_HASH_META, md5( (string) get_post_field( 'post_content', $post->ID, 'raw' ) ) );
	}

	/**
	 * Backs up a post's current content when it has no backup yet, or when its
	 * backup is outdated.
	 *
	 * @param WP_Post $post Post.
	 * @return bool Whether the post has a backup.
	 */
	public static function backup( WP_Post $post ): bool {
		if ( metadata_exists( 'post', $post->ID, self::BACKUP_META ) && ! self::is_backup_outdated( $post ) ) {
			$backup = get_post_meta( $post->ID, self::BACKUP_META, true );
			return is_string( $backup ) && '' !== $backup;
		}

		if ( '' === $post->post_content ) {
			return false;
		}

		update_post_meta( $post->ID, self::BACKUP_META, wp_slash( $post->post_content ) );

		$saved = get_post_meta( $post->ID, self::BACKUP_META, true );

		return $saved === $post->post_content;
	}

	/**
	 * Whether the content of a post is newer than its backup: the post was
	 * edited after a run that stopped before it marked the post as converted.
	 *
	 * Without the mark, the post holds the original content, the converted
	 * blocks or a later edit. Content with blocks counts as converted, and so
	 * does empty content: the backup stays the original. A converted product
	 * can hold its classic description without blocks, so the Divi backup of a
	 * product is outdated only when the content is Divi content too.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_backup_outdated( WP_Post $post ): bool {
		if ( metadata_exists( 'post', $post->ID, self::CONVERTED_META ) ) {
			return false;
		}

		$backup  = get_post_meta( $post->ID, self::BACKUP_META, true );
		$content = $post->post_content;

		if ( ! is_string( $backup ) || '' === $backup || $backup === $content || '' === trim( $content ) || has_blocks( $content ) ) {
			return false;
		}

		return 'product' !== $post->post_type || ! self::is_divi( $backup ) || self::is_divi( $content );
	}

	/**
	 * Marks a post as converted after its block markup was saved.
	 *
	 * Keeps the time of the conversion and the hash of the saved content, and
	 * turns the Divi Builder off for a post converted from Divi content. The
	 * original builder meta is backed up once, so a reset restores it.
	 *
	 * @param WP_Post $post    Post.
	 * @param bool    $classic Whether the post was converted from classic content.
	 * @return void
	 */
	public static function mark_converted( WP_Post $post, bool $classic ): void {
		$saved = (string) get_post_field( 'post_content', $post->ID, 'raw' );

		// A converted post with no builder backup has `off` already: a backup would store `off`.
		$is_legacy = metadata_exists( 'post', $post->ID, self::CONVERTED_META ) && ! metadata_exists( 'post', $post->ID, self::BUILDER_BACKUP_META );

		update_post_meta( $post->ID, self::CONVERTED_META, gmdate( 'c' ) );
		update_post_meta( $post->ID, self::MARKUP_HASH_META, md5( $saved ) );
		delete_post_meta( $post->ID, self::FIX_HASH_META );

		if ( ! $classic ) {
			if ( ! $is_legacy && ! metadata_exists( 'post', $post->ID, self::BUILDER_BACKUP_META ) ) {
				$exists = metadata_exists( 'post', $post->ID, self::DIVI_BUILDER_META );
				$value  = $exists ? (string) get_post_meta( $post->ID, self::DIVI_BUILDER_META, true ) : '';

				update_post_meta(
					$post->ID,
					self::BUILDER_BACKUP_META,
					wp_slash(
						[
							'exists' => $exists,
							'value'  => $value,
						]
					)
				);
			}

			update_post_meta( $post->ID, self::DIVI_BUILDER_META, 'off' );
		}
	}

	/**
	 * Adds the content filters that core applies for an author: the kses
	 * filters without `unfiltered_html`, and the custom CSS filter without
	 * `edit_css`. A filter that is already there is not added again.
	 *
	 * The kses filters drop inline styles with `rgb()` and `rgba()` colors, so
	 * hex_colors() runs before them.
	 *
	 * The cell widths that the converter writes as custom CSS of a Table
	 * block stay: hold_table_widths() runs before the filters, and
	 * restore_table_widths() after them.
	 *
	 * Only `content_save_pre` gets them, so the title, excerpt and filtered
	 * content are not filtered again.
	 *
	 * @param int $author User ID.
	 * @return array<int, array{0: callable, 1: int}> The filters added, with their priority, for remove_filters().
	 */
	public static function add_author_save_filters( int $author ): array {
		$filters = [];

		if ( ! user_can( $author, 'unfiltered_html' ) ) {
			$filters[] = [ [ self::class, 'hex_colors_slashed' ], 7 ];
			$filters[] = [ 'wp_filter_global_styles_post', 9 ];
			$filters[] = [ 'wp_filter_post_kses', 10 ];
		}

		if ( ! user_can( $author, 'edit_css' ) ) {
			$filters[] = [ 'wp_strip_custom_css_from_blocks', 8 ];
		}

		if ( [] !== $filters ) {
			$filters[] = [ [ self::class, 'hold_table_widths' ], 7 ];
			$filters[] = [ [ self::class, 'restore_table_widths' ], 11 ];
		}

		$added = [];

		foreach ( $filters as [ $callback, $priority ] ) {
			if ( false === has_filter( 'content_save_pre', $callback ) ) {
				add_filter( 'content_save_pre', $callback, $priority );

				$added[] = [ $callback, $priority ];
			}
		}

		return $added;
	}

	/**
	 * Removes the `content_save_pre` filters that add_author_save_filters()
	 * added.
	 *
	 * @param array<int, array{0: callable, 1: int}> $filters Filters with their priority.
	 * @return void
	 */
	public static function remove_filters( array $filters ): void {
		foreach ( $filters as [ $callback, $priority ] ) {
			remove_filter( 'content_save_pre', $callback, $priority );
		}
	}

	/**
	 * Moves the cell widths in the custom CSS of Table blocks to a style key
	 * that the save filters do not change. Other custom CSS stays, so the
	 * filters remove it.
	 *
	 * @param string $content Block markup, with slashes.
	 * @return string Block markup, with slashes.
	 */
	public static function hold_table_widths( string $content ): string {
		return self::rename_table_style(
			$content,
			'css',
			self::HELD_WIDTHS_KEY,
			fn( string $css ) => self::is_table_widths( $css ) ? bin2hex( $css ) : null
		);
	}

	/**
	 * Moves the cell widths that hold_table_widths() kept back to the custom
	 * CSS of the Table blocks. A value that is not cell widths is removed.
	 *
	 * @param string $content Block markup, with slashes.
	 * @return string Block markup, with slashes.
	 */
	public static function restore_table_widths( string $content ): string {
		return self::rename_table_style(
			$content,
			self::HELD_WIDTHS_KEY,
			'css',
			function ( string $held ): string {
				$css = 1 === preg_match( '/^(?:[0-9a-f]{2})+$/D', $held ) ? (string) hex2bin( $held ) : '';

				return self::is_table_widths( $css ) ? $css : '';
			}
		);
	}

	/**
	 * Whether custom CSS holds only the cell widths that the core Table
	 * target writes.
	 *
	 * @param string $css Custom CSS.
	 * @return bool
	 */
	private static function is_table_widths( string $css ): bool {
		$rule = '& (?:t(?:head|body|foot) > )?tr(?::nth-child\(\d+\))? > :nth-child\(\d+\)\{width: \d*\.?\d+(?:px|%|em|rem|vw);\}';

		return 1 === preg_match( "/^{$rule}(?:\n{$rule})*$/D", $css );
	}

	/**
	 * Gives a style key of the Table blocks another name and value. The key
	 * keeps its place.
	 *
	 * @param string   $content Block markup, with slashes.
	 * @param string   $from    Style key.
	 * @param string   $to      New style key.
	 * @param callable $value   Returns the new value, an empty string to remove the key, or null to keep the key as it is.
	 * @return string Block markup, with slashes.
	 */
	private static function rename_table_style( string $content, string $from, string $to, callable $value ): string {
		if ( ! str_contains( $content, $from ) ) {
			return $content;
		}

		$markup = wp_unslash( $content );
		$result = preg_replace_callback(
			'/(<!--\s+wp:table)(\s+)(\{.*?\})(\s+\/?-->)/s',
			function ( array $found ) use ( $from, $to, $value ): string {
				$attributes = json_decode( $found[3], true );
				$current    = $attributes['style'][ $from ] ?? null;
				$new        = is_string( $current ) ? $value( $current ) : null;

				if ( null === $new ) {
					return $found[0];
				}

				$style = [];

				foreach ( $attributes['style'] as $key => $item ) {
					if ( $key !== $from ) {
						$style[ $key ] = $item;
					} elseif ( '' !== $new ) {
						$style[ $to ] = $new;
					}
				}

				$attributes['style'] = $style;
				$attributes          = array_filter( $attributes, fn( mixed $attribute ) => [] !== $attribute );

				// WordPress does not read a block comment with an empty attribute list as a block.
				return $found[1] . ( [] !== $attributes ? $found[2] . serialize_block_attributes( $attributes ) : '' ) . $found[4];
			},
			$markup
		);

		return is_string( $result ) && $result !== $markup ? wp_slash( $result ) : $content;
	}

	/**
	 * Returns block markup with the `rgb()` and `rgba()` colors of its styles
	 * as hex colors, which look the same. The styles are the inline styles of
	 * HTML tags, and the style, color and gradient attributes of blocks. Both
	 * change together, so the blocks stay valid. Other text does not change.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	public static function hex_colors( string $markup ): string {
		$result = preg_replace_callback(
			'/(<!--\s+wp:[a-z][a-z0-9\/_-]*\s+)(\{.*?\})(\s+\/?-->)/s',
			fn( array $found ) => $found[1] . self::hex_attributes( $found[2] ) . $found[3],
			$markup
		) ?? $markup;

		return preg_replace_callback(
			'/<[a-z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*>/i',
			fn( array $tag ) => preg_replace_callback(
				'/\sstyle=(?:"[^"]*"|\'[^\']*\')/i',
				fn( array $style ) => self::hex_text( $style[0] ),
				$tag[0]
			) ?? $tag[0],
			$result
		) ?? $result;
	}

	/**
	 * Runs hex_colors() on slashed content, for the `content_save_pre` filter.
	 *
	 * @param mixed $content Slashed content.
	 * @return mixed
	 */
	public static function hex_colors_slashed( mixed $content ): mixed {
		return is_string( $content ) ? wp_slash( self::hex_colors( wp_unslash( $content ) ) ) : $content;
	}

	/**
	 * Returns the JSON attributes of a block with hex colors in the `style`
	 * attribute and in the attributes named after a color or a gradient.
	 *
	 * @param string $json Attributes, as in the block comment.
	 * @return string
	 */
	private static function hex_attributes( string $json ): string {
		$attributes = json_decode( $json );

		if ( ! $attributes instanceof \stdClass || ! str_contains( strtolower( $json ), 'rgb' ) ) {
			return $json;
		}

		$changed = false;

		foreach ( get_object_vars( $attributes ) as $name => $value ) {
			if ( 'style' === $name || 1 === preg_match( '/(?:color|gradient)$/i', (string) $name ) ) {
				$hex                 = self::hex_value( $value );
				$changed             = $changed || wp_json_encode( $hex ) !== wp_json_encode( $value );
				$attributes->{$name} = $hex;
			}
		}

		return $changed ? serialize_block_attributes( $attributes ) : $json;
	}

	/**
	 * Returns a decoded JSON value with hex colors in its strings.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function hex_value( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return self::hex_text( $value );
		}

		if ( is_array( $value ) ) {
			return array_map( [ self::class, 'hex_value' ], $value );
		}

		if ( $value instanceof \stdClass ) {
			$copy = new \stdClass();

			foreach ( get_object_vars( $value ) as $name => $item ) {
				$copy->{$name} = self::hex_value( $item );
			}

			return $copy;
		}

		return $value;
	}

	/**
	 * Returns text with each `rgb()` and `rgba()` color as a hex color, for
	 * the notation with commas and the one with spaces.
	 *
	 * @param string $text Text, such as an inline style.
	 * @return string
	 */
	private static function hex_text( string $text ): string {
		return preg_replace_callback(
			'/\brgba?\(\s*(\d{1,3})(?:\s*,\s*|\s+)(\d{1,3})(?:\s*,\s*|\s+)(\d{1,3})\s*(?:[,\/]\s*(\d*\.?\d+)(%?)\s*)?\)/i',
			[ self::class, 'hex_color' ],
			$text
		) ?? $text;
	}

	/**
	 * Returns the hex color of a matched `rgb()` or `rgba()` color. A color
	 * with a part above 255 stays as it is.
	 *
	 * @param string[] $color Match: the color, its red, green and blue parts, and its alpha and percent sign when set.
	 * @return string
	 */
	private static function hex_color( array $color ): string {
		$parts = array_map( 'intval', array_slice( $color, 1, 3 ) );

		if ( max( $parts ) > 255 ) {
			return $color[0];
		}

		$alpha = '' !== ( $color[4] ?? '' ) ? (float) $color[4] / ( '%' === ( $color[5] ?? '' ) ? 100 : 1 ) : 1.0;

		if ( $alpha < 1 ) {
			$parts[] = (int) round( $alpha * 255 );
		}

		return '#' . implode( '', array_map( fn( int $part ) => sprintf( '%02x', $part ), $parts ) );
	}

	/**
	 * Returns a note about what the save filters removed from block markup,
	 * or an empty string when the saved content is the markup, or differs
	 * only in the notation of its colors, the order of HTML attributes, or
	 * the last semicolon of a style.
	 *
	 * @param string $markup Block markup before the save.
	 * @param string $saved  Saved content.
	 * @return string `filtered on save`, with the removed tags, HTML attributes, style properties and custom CSS when they are known.
	 */
	public static function filter_note( string $markup, string $saved ): string {
		if ( $saved === $markup || self::comparable( self::hex_colors( $markup ) ) === self::comparable( $saved ) ) {
			return '';
		}

		$removed = [];
		$gone    = [];
		$kept    = self::markup_parts( $saved );

		foreach ( self::markup_parts( $markup ) as $part => $count ) {
			$lost = $count - ( $kept[ $part ] ?? 0 );

			if ( $lost <= 0 ) {
				continue;
			}

			// The tag parts come first. When no tag of a name is left, its attributes are gone with it, so the note names the tag only.
			if ( str_starts_with( $part, '<' ) ) {
				if ( ! isset( $kept[ $part ] ) ) {
					$gone[] = $part;
				}
			} elseif ( str_starts_with( $part, 'attribute ' ) && in_array( substr( $part, (int) strpos( $part, '<' ) ), $gone, true ) ) {
				continue;
			}

			$removed[] = 1 === $lost ? $part : "{$part} ({$lost})";
		}

		return 'filtered on save' . ( [] !== $removed ? ': removed ' . implode( ', ', $removed ) : '' );
	}

	/**
	 * Returns block markup with the attributes of each HTML tag in
	 * alphabetical order, no semicolon at the end of a style and no slash at
	 * the end of a tag, to compare markup before and after kses, which
	 * changes all three.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	private static function comparable( string $markup ): string {
		return preg_replace_callback(
			'/<([a-z][a-z0-9-]*)((?:\s+[a-z_:][\w:.-]*="[^"]*")*)\s*\/?>/i',
			function ( array $tag ): string {
				preg_match_all( '/\s+([a-z_:][\w:.-]*="[^"]*")/i', $tag[2], $attributes );
				sort( $attributes[1] );

				$attributes[1] = preg_replace( '/^(style="[^"]*?);\s*"$/', '$1"', $attributes[1] ) ?? $attributes[1];

				return '<' . implode( ' ', [ $tag[1], ...$attributes[1] ] ) . '>';
			},
			$markup
		) ?? $markup;
	}

	/**
	 * Counts the HTML tags, their attributes, the inline style properties and
	 * the custom CSS of blocks in block markup. A `style` attribute counts
	 * through its properties. The tags come first.
	 *
	 * @param string $markup Block markup.
	 * @return array<string, int> Counts keyed by part, such as `<iframe>`, `attribute id of <p>`, `style max-width` or `block custom CSS`.
	 */
	private static function markup_parts( string $markup ): array {
		$html  = preg_replace( '/<!--.*?-->/s', '', $markup ) ?? $markup;
		$parts = [];

		preg_match_all( '/<([a-z][a-z0-9-]*)(?=[\s>\/])/i', $html, $tags );

		foreach ( $tags[1] as $tag ) {
			$parts[] = '<' . strtolower( $tag ) . '>';
		}

		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? [] as $attribute ) {
				if ( 'style' !== $attribute ) {
					$parts[] = sprintf( 'attribute %s of <%s>', $attribute, strtolower( (string) $processor->get_tag() ) );
				}
			}
		}

		preg_match_all( '/\sstyle="([^"]*)"/i', $html, $styles );

		foreach ( $styles[1] as $style ) {
			preg_match_all( '/(?:^|;)\s*([a-z-]+)\s*:/i', html_entity_decode( $style, ENT_QUOTES, 'UTF-8' ), $properties );

			foreach ( $properties[1] as $property ) {
				$parts[] = 'style ' . strtolower( $property );
			}
		}

		preg_match_all( '/<!--\s+wp:.*?-->/s', $markup, $comments );

		$css = array_filter( $comments[0], fn( string $comment ) => str_contains( $comment, '"css":"' ) );

		return array_count_values( [ ...$parts, ...array_fill( 0, count( $css ), 'block custom CSS' ) ] );
	}

	/**
	 * Restores a post's original content from the backup, and keeps its
	 * status and dates (see keep_dates_and_status()).
	 *
	 * An outdated backup first gets the current content, so a later edit is not
	 * lost. The backup is deleted only when the saved content equals it. The
	 * original builder meta and page template come back too, and the
	 * excerpt that the conversion wrote is removed.
	 *
	 * Call it with the kses and custom CSS filters removed, so the content
	 * saves as it was. The save also runs without core's
	 * convert_invalid_entities() filter, which rewrites character references
	 * such as `&#146;`. The filter is put back at its priority after the save.
	 *
	 * @param WP_Post $post Post.
	 * @return true|WP_Error True when the backup was restored.
	 */
	public static function restore( WP_Post $post ): true|WP_Error {
		if ( self::is_backup_outdated( $post ) && ! self::backup( $post ) ) {
			return new WP_Error( 's3s_divi_migration_no_backup', 'The current content could not be backed up.' );
		}

		$backup = get_post_meta( $post->ID, self::BACKUP_META, true );

		if ( ! is_string( $backup ) || '' === $backup ) {
			return new WP_Error( 's3s_divi_migration_no_backup', 'The post has no backup.' );
		}

		// A save that changes the backup content must not make the backup look outdated.
		$was_converted = self::is_converted( $post );

		if ( ! $was_converted ) {
			update_post_meta( $post->ID, self::CONVERTED_META, gmdate( 'c' ) );
		}

		$entities_priority = has_filter( 'content_save_pre', 'convert_invalid_entities' );

		if ( is_int( $entities_priority ) ) {
			remove_filter( 'content_save_pre', 'convert_invalid_entities', $entities_priority );
		}

		try {
			$result = self::update_content( $post, $backup );
		} finally {
			if ( is_int( $entities_priority ) ) {
				add_filter( 'content_save_pre', 'convert_invalid_entities', $entities_priority );
			}
		}

		if ( is_wp_error( $result ) ) {
			// Nothing was saved, so the post stays without a mark.
			if ( ! $was_converted ) {
				delete_post_meta( $post->ID, self::CONVERTED_META );
			}

			return $result;
		}

		$kept = self::keep_dates_and_status( $post );

		if ( is_wp_error( $kept ) ) {
			return $kept;
		}

		$restored = (string) get_post_field( 'post_content', $post->ID, 'raw' );

		if ( $restored !== $backup ) {
			return new WP_Error( 's3s_divi_migration_restore_mismatch', 'The saved content differs from the backup. The backup is kept.' );
		}

		delete_post_meta( $post->ID, self::BACKUP_META );
		delete_post_meta( $post->ID, self::CONVERTED_META );
		delete_post_meta( $post->ID, self::MARKUP_HASH_META );
		delete_post_meta( $post->ID, self::FIX_HASH_META );

		self::restore_builder_meta( $post, $backup );
		PageLayout::restore( $post );
		Excerpt::restore( $post );

		return true;
	}

	/**
	 * Saves new content for a post, and keeps its status and dates.
	 *
	 * A save through wp_update_post() gives a draft without a date the
	 * current date, and publishes a scheduled post whose date is less than
	 * a minute ahead. A `wp_insert_post_data` filter for this post writes the
	 * original status and dates into the saved data, so the post keeps them
	 * and no status transition, such as a publish, happens. The filter runs
	 * last and is removed after the save.
	 *
	 * The save of a scheduled post schedules its publish event again, at the
	 * post date. After the save, the event is put back as it was: at its old
	 * time, or removed when the post had none. So the save never changes
	 * whether or when the post is published.
	 *
	 * The save keeps the page template meta of the post. The save allows a
	 * template that the active theme does not have, so core does not return
	 * an error for it.
	 *
	 * The save does not run the hook that schedules pings and enclosure
	 * checks for a published post.
	 *
	 * The save does not run the save hooks of WPML (see WpmlHooks).
	 *
	 * The save keeps the terms of the post. Core gives a post with no terms
	 * the default category, and the default term of each taxonomy that has
	 * one. After the save, these taxonomies get back the terms they had.
	 *
	 * Call keep_dates_and_status() after the save to put back the modified
	 * date.
	 *
	 * @param WP_Post $post    Post as it was before the save.
	 * @param string  $content New content, unslashed.
	 * @return int|WP_Error Post ID, or the error of the save.
	 */
	public static function update_content( WP_Post $post, string $content ): int|WP_Error {
		$event_args = [ $post->ID ];
		$event_time = wp_next_scheduled( 'publish_future_post', $event_args );

		$keep = function ( array $data, array $postarr ) use ( $post ): array {
			$id = (int) ( $postarr['ID'] ?? 0 );

			if ( $id !== $post->ID ) {
				return $data;
			}

			$data['post_status']   = $post->post_status;
			$data['post_date']     = $post->post_date;
			$data['post_date_gmt'] = $post->post_date_gmt;

			return $data;
		};

		$template = get_post_meta( $post->ID, '_wp_page_template', true );

		$allow_template = function ( $templates, $theme, $current ) use ( $post, $template ) {
			if ( ! is_array( $templates ) || ! $current instanceof WP_Post || $current->ID !== $post->ID ) {
				return $templates;
			}

			if ( is_string( $template ) && '' !== $template && ! isset( $templates[ $template ] ) ) {
				$templates[ $template ] = $template;
			}

			return $templates;
		};

		$terms         = self::default_terms_snapshot( $post );
		$ping_priority = has_action( 'publish_post', '_publish_post_hook' );
		$wpml_hooks    = WpmlHooks::remove( $post->post_type );

		add_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX, 2 );
		add_filter( 'theme_templates', $allow_template, PHP_INT_MAX, 3 );

		if ( false !== $ping_priority ) {
			remove_action( 'publish_post', '_publish_post_hook', $ping_priority );
		}

		try {
			$result = wp_update_post(
				[
					'ID'           => $post->ID,
					'post_content' => wp_slash( $content ),
				],
				true
			);
		} finally {
			remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
			remove_filter( 'theme_templates', $allow_template, PHP_INT_MAX );
			WpmlHooks::restore( $wpml_hooks );

			if ( false !== $ping_priority ) {
				add_action( 'publish_post', '_publish_post_hook', $ping_priority, 1 );
			}

			self::restore_terms( $post, $terms );

			wp_clear_scheduled_hook( 'publish_future_post', $event_args );

			if ( is_int( $event_time ) ) {
				wp_schedule_single_event( $event_time, 'publish_future_post', $event_args );
			}
		}

		return is_wp_error( $result ) ? $result : (int) $result;
	}

	/**
	 * Returns the term IDs of a post in the taxonomies whose terms core sets
	 * on save: `category`, and each taxonomy with a default term.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, int[]> Sorted term IDs, keyed by taxonomy.
	 */
	private static function default_terms_snapshot( WP_Post $post ): array {
		$snapshot = [];

		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy => $object ) {
			if ( 'category' !== $taxonomy && ( ! $object instanceof \WP_Taxonomy || empty( $object->default_term ) ) ) {
				continue;
			}

			$ids = self::term_ids( $post, $taxonomy );

			if ( is_array( $ids ) ) {
				$snapshot[ $taxonomy ] = $ids;
			}
		}

		return $snapshot;
	}

	/**
	 * Gives each taxonomy of a snapshot its terms back, when a save changed
	 * them.
	 *
	 * @param WP_Post              $post     Post.
	 * @param array<string, int[]> $snapshot Sorted term IDs, keyed by taxonomy.
	 * @return void
	 */
	private static function restore_terms( WP_Post $post, array $snapshot ): void {
		foreach ( $snapshot as $taxonomy => $ids ) {
			if ( self::term_ids( $post, $taxonomy ) !== $ids ) {
				wp_set_object_terms( $post->ID, $ids, $taxonomy );
			}
		}
	}

	/**
	 * Returns the sorted term IDs of a post in a taxonomy.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $taxonomy Taxonomy.
	 * @return int[]|null Term IDs, or null when the terms could not be read.
	 */
	private static function term_ids( WP_Post $post, string $taxonomy ): ?array {
		$ids = wp_get_object_terms( $post->ID, $taxonomy, [ 'fields' => 'ids' ] );

		if ( ! is_array( $ids ) ) {
			return null;
		}

		$ids = array_map( 'intval', $ids );

		sort( $ids );

		return $ids;
	}

	/**
	 * Puts back a post's modified dates after a save that changes only its
	 * markup, and its status and dates when a filter changed them.
	 *
	 * A save through wp_update_post() always sets the modified date to now.
	 * The post's publish event stays as update_content() left it.
	 *
	 * @param WP_Post $post Post as it was before the save.
	 * @return true|WP_Error True when the fields are back, or the error of the update.
	 */
	public static function keep_dates_and_status( WP_Post $post ): true|WP_Error {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No API saves a post without changing these fields.
		$updated = $wpdb->update(
			$wpdb->posts,
			[
				'post_status'       => $post->post_status,
				'post_date'         => $post->post_date,
				'post_date_gmt'     => $post->post_date_gmt,
				'post_modified'     => $post->post_modified,
				'post_modified_gmt' => $post->post_modified_gmt,
			],
			[ 'ID' => $post->ID ]
		);

		clean_post_cache( $post->ID );

		if ( false === $updated ) {
			return new WP_Error( 's3s_divi_migration_keep_dates', 'The status and dates of the post could not be put back.' );
		}

		return true;
	}

	/**
	 * Returns the IDs of posts with classic content (see is_classic()).
	 *
	 * @param string[] $post_types Post types.
	 * @param string[] $statuses   Post statuses.
	 * @return int[]
	 */
	public static function find_classic( array $post_types, array $statuses ): array {
		$ids = get_posts(
			[
				'post_type'      => $post_types,
				'post_status'    => $statuses,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			]
		);

		$found = [];

		foreach ( self::load_posts( array_map( 'intval', $ids ) ) as $id => $post ) {
			if ( $post instanceof WP_Post && self::is_classic( $post ) ) {
				$found[] = $id;
			}
		}

		return $found;
	}

	/**
	 * Returns the IDs of posts that hold Divi content, or were converted from it.
	 *
	 * @param string[] $post_types Post types.
	 * @param string[] $statuses   Post statuses.
	 * @return int[]
	 */
	public static function find( array $post_types, array $statuses ): array {
		global $wpdb;

		$types_in    = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$statuses_in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// The IN lists hold one placeholder per value, so the SQL is built from placeholders only.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type IN ($types_in) AND p.post_status IN ($statuses_in)
				AND ( p.post_content LIKE %s OR m.meta_id IS NOT NULL )
				ORDER BY p.ID",
				self::BACKUP_META,
				...$post_types,
				...$statuses,
				...[ '%' . $wpdb->esc_like( '[et_pb_' ) . '%' ]
			)
		);
		// phpcs:enable

		// A backup can hold classic content too (`convert --classic`): keep the posts whose original content is Divi.
		$found = [];

		foreach ( self::load_posts( array_map( 'intval', $ids ) ) as $id => $post ) {
			if ( self::is_divi( (string) get_post_field( 'post_content', $id, 'raw' ) ) || self::is_divi( (string) get_post_meta( $id, self::BACKUP_META, true ) ) ) {
				$found[] = $id;
			}
		}

		return $found;
	}

	/**
	 * Returns the IDs of posts that have a backup of their original content,
	 * of any post type and status.
	 *
	 * @return int[]
	 */
	public static function find_backed_up(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No API selects posts by meta key across every post type and status.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id",
				self::BACKUP_META
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Yields the posts of a loop, loaded into the cache 100 at a time, and
	 * empties the in-memory object cache after each 100.
	 *
	 * @param int[] $ids  Post IDs.
	 * @param bool  $meta Whether the loop reads post meta.
	 * @return \Generator<int, WP_Post|null> Post, or null when it is not found, keyed by ID.
	 */
	public static function load_posts( array $ids, bool $meta = true ): \Generator {
		$processed = 0;

		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			_prime_post_caches( $chunk, false, $meta );

			foreach ( $chunk as $id ) {
				yield $id => get_post( $id );

				self::flush_runtime_cache( ++$processed );
			}
		}
	}

	/**
	 * Empties the in-memory object cache once for every 100 posts of a loop,
	 * so a long run does not fill the memory.
	 *
	 * Nothing happens when the object cache cannot flush its memory alone.
	 * With an external object cache, the drop-in must define
	 * wp_cache_flush_runtime() itself: core's fallback for that function
	 * empties the whole cache.
	 *
	 * @param int $processed Number of posts processed so far.
	 * @return void
	 */
	public static function flush_runtime_cache( int $processed ): void {
		if ( $processed < 1 || 0 !== $processed % 100 || ! wp_cache_supports( 'flush_runtime' ) ) {
			return;
		}

		if ( wp_using_ext_object_cache() ) {
			$file = (string) ( new \ReflectionFunction( 'wp_cache_flush_runtime' ) )->getFileName();

			if ( str_ends_with( wp_normalize_path( $file ), '/cache-compat.php' ) ) {
				return;
			}
		}

		wp_cache_flush_runtime();
	}

	/**
	 * Puts back Divi's builder meta after a restore.
	 *
	 * The original value comes back, or the meta is deleted when the post had
	 * none. A post with no stored backup gets `on` when its original content is
	 * Divi content.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $backup Original content.
	 * @return void
	 */
	private static function restore_builder_meta( WP_Post $post, string $backup ): void {
		$original = get_post_meta( $post->ID, self::BUILDER_BACKUP_META, true );

		if ( ! is_array( $original ) ) {
			if ( self::is_divi( $backup ) ) {
				update_post_meta( $post->ID, self::DIVI_BUILDER_META, 'on' );
			}

			return;
		}

		if ( ! empty( $original['exists'] ) ) {
			update_post_meta( $post->ID, self::DIVI_BUILDER_META, wp_slash( (string) ( $original['value'] ?? '' ) ) );
		} else {
			delete_post_meta( $post->ID, self::DIVI_BUILDER_META );
		}

		delete_post_meta( $post->ID, self::BUILDER_BACKUP_META );
	}
}
