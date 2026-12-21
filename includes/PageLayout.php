<?php

namespace S3S\WP\DiviMigration;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the page template that gives a converted post Divi's page layout:
 * the sidebar, its side and the post title, from the post type, the builder
 * flag and Divi's page layout setting (`_et_pb_page_layout`). The templates
 * come from the theme kit (`kit/templates/`).
 *
 * Divi renders the layouts as follows:
 *
 * - A page that uses the builder shows no title and no sidebar, whatever its
 *   layout (`page.php`). It keeps the theme's default page template.
 * - A page without the builder shows its title, then the sidebar, except
 *   with the layout `et_no_sidebar` or `et_full_width_page` (`page.php`,
 *   `sidebar.php`).
 * - A post, and a post of another type without its own Divi template, shows
 *   the sidebar except with these two layouts (`single.php`). With the
 *   builder, `et_full_width_page` makes the content span the page.
 * - A project that uses the builder shows no sidebar (`single-project.php`).
 * - A product keeps the WooCommerce templates.
 *
 * Without a layout, the sidebar goes on the side of the `divi_sidebar`
 * theme option, or on the right (the left for a right-to-left language).
 * A post that uses the builder and has no layout gets the class
 * `et_no_sidebar`, so its content spans the container, but Divi still
 * prints the sidebar below the content. It gets the template without a
 * sidebar, and a note.
 */
class PageLayout {

	/**
	 * Divi's page layout meta key.
	 */
	const LAYOUT_META = '_et_pb_page_layout';

	/**
	 * Core's page template meta key.
	 */
	const TEMPLATE_META = '_wp_page_template';

	/**
	 * Meta key for the original page template: `exists` says whether the
	 * post had the meta, and `value` holds its value.
	 */
	const BACKUP_META = '_s3s_divi_migration_template';

	/**
	 * Divi's layout values.
	 */
	const RIGHT = 'et_right_sidebar';
	const LEFT  = 'et_left_sidebar';
	const NONE  = 'et_no_sidebar';
	const FULL  = 'et_full_width_page';

	/**
	 * Kit templates, keyed by kind and sidebar side.
	 */
	const TEMPLATES = [
		'page'   => [
			self::RIGHT => 'page-sidebar-right',
			self::LEFT  => 'page-sidebar-left',
			self::NONE  => 'page-with-title',
		],
		'single' => [
			self::RIGHT => 'single-sidebar-right',
			self::LEFT  => 'single-sidebar-left',
			self::NONE  => 'single-no-sidebar',
			self::FULL  => 'single-full-width',
		],
	];

	/**
	 * Returns the kit template for a post, or an empty string when the post
	 * keeps its template, with the note for the convert report.
	 *
	 * @param string $post_type    Post type.
	 * @param bool   $builder      Whether the post used the Divi Builder.
	 * @param string $layout       Divi's page layout value, or an empty string.
	 * @param string $current      The post's original page template, or an empty string.
	 * @param string $default_side Side of the sidebar without a layout: `et_right_sidebar` or `et_left_sidebar`.
	 * @return array{template: string, note: string}
	 */
	public static function decide( string $post_type, bool $builder, string $layout, string $current, string $default_side ): array {
		$none = [
			'template' => '',
			'note'     => '',
		];

		if ( 'product' === $post_type ) {
			return '' === $layout ? $none : [
				'template' => '',
				'note'     => 'not converted: product page layout ' . $layout,
			];
		}

		if ( ( 'page' === $post_type || 'project' === $post_type ) && $builder ) {
			return $none;
		}

		if ( '' !== $current && 'default' !== $current ) {
			return [
				'template' => '',
				'note'     => 'page template kept: ' . $current,
			];
		}

		$source = '' !== $layout ? $layout : 'default ' . $default_side;

		if ( 'page' === $post_type ) {
			$side     = in_array( $layout, [ self::NONE, self::FULL ], true ) ? self::NONE : ( in_array( $layout, [ self::LEFT, self::RIGHT ], true ) ? $layout : $default_side );
			$template = self::TEMPLATES['page'][ $side ];

			return [
				'template' => $template,
				'note'     => sprintf( 'page template: %s (%s)', $template, $source ),
			];
		}

		$note = '';

		if ( '' === $layout && $builder ) {
			$side = self::NONE;
			$note = 'not converted: sidebar below the content';
		} elseif ( self::FULL === $layout ) {
			$side = $builder ? self::FULL : self::NONE;
		} elseif ( in_array( $layout, [ self::NONE, self::LEFT, self::RIGHT ], true ) ) {
			$side = $layout;
		} else {
			$side = $default_side;
		}

		// The site's single template holds the default layout.
		if ( $side === $default_side ) {
			return $none;
		}

		$template = self::TEMPLATES['single'][ $side ];
		$notes    = array_filter( [ sprintf( 'page template: %s (%s)', $template, $source ), $note ] );

		return [
			'template' => $template,
			'note'     => implode( '; ', $notes ),
		];
	}

	/**
	 * Returns the side of the sidebar for a post without a layout.
	 *
	 * @param array $options Divi's theme options (`et_divi`).
	 * @param bool  $rtl     Whether the site language is right to left.
	 * @return string `et_right_sidebar` or `et_left_sidebar`.
	 */
	public static function default_side( array $options, bool $rtl ): string {
		$side = $options['divi_sidebar'] ?? '';

		if ( in_array( $side, [ self::LEFT, self::RIGHT ], true ) ) {
			return $side;
		}

		return $rtl ? self::LEFT : self::RIGHT;
	}

	/**
	 * Returns the notes for page settings that the converter does not
	 * convert: the header navigation hidden until scroll, and a post title
	 * that the builder hides.
	 *
	 * @param string $post_type Post type.
	 * @param bool   $builder   Whether the post used the Divi Builder.
	 * @param string $hide_nav  Value of `_et_pb_post_hide_nav`.
	 * @param string $show_title Value of `_et_pb_show_title`.
	 * @param array  $options   Divi's theme options (`et_divi`).
	 * @return string[]
	 */
	public static function notes( string $post_type, bool $builder, string $hide_nav, string $show_title, array $options ): array {
		$notes = [];

		if ( 'on' === $hide_nav && $builder ) {
			$notes[] = 'not converted: header navigation hidden until scroll';
		}

		if ( 'no' === $hide_nav && true === ( $options['hide_nav'] ?? false ) ) {
			$notes[] = 'not converted: header navigation shown, the site hides it until scroll';
		}

		if ( 'off' === $show_title && $builder && ! in_array( $post_type, [ 'page', 'project', 'product' ], true ) ) {
			$notes[] = 'not converted: post title hidden';
		}

		return $notes;
	}

	/**
	 * Returns the template and the notes for a post, from its meta and
	 * Divi's theme options.
	 *
	 * @param WP_Post $post Post.
	 * @return array{template: string, notes: string[]}
	 */
	public static function plan( WP_Post $post ): array {
		$options = get_option( 'et_divi', [] );
		$options = is_array( $options ) ? $options : [];
		$builder = self::used_builder( $post );

		$decision = self::decide(
			$post->post_type,
			$builder,
			(string) get_post_meta( $post->ID, self::LAYOUT_META, true ),
			self::original_template( $post ),
			self::default_side( $options, is_rtl() )
		);

		$notes = self::notes(
			$post->post_type,
			$builder,
			(string) get_post_meta( $post->ID, '_et_pb_post_hide_nav', true ),
			(string) get_post_meta( $post->ID, '_et_pb_show_title', true ),
			$options
		);

		return [
			'template' => $decision['template'],
			'notes'    => array_values( array_filter( [ $decision['note'], ...$notes ] ) ),
		];
	}

	/**
	 * Sets a post's page template. The original template is backed up once,
	 * so reset restores it. Without a template, a template that an earlier
	 * conversion set goes back to the original.
	 *
	 * @param WP_Post $post     Post.
	 * @param string  $template Template slug, or an empty string.
	 * @return void
	 */
	public static function apply( WP_Post $post, string $template ): void {
		if ( '' === $template ) {
			self::restore( $post );
			return;
		}

		if ( ! metadata_exists( 'post', $post->ID, self::BACKUP_META ) ) {
			$exists = metadata_exists( 'post', $post->ID, self::TEMPLATE_META );

			update_post_meta(
				$post->ID,
				self::BACKUP_META,
				wp_slash(
					[
						'exists' => $exists,
						'value'  => $exists ? (string) get_post_meta( $post->ID, self::TEMPLATE_META, true ) : '',
					]
				)
			);
		}

		update_post_meta( $post->ID, self::TEMPLATE_META, $template );
	}

	/**
	 * Puts back the page template a post had before its first conversion,
	 * when a conversion changed it.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function restore( WP_Post $post ): void {
		$original = get_post_meta( $post->ID, self::BACKUP_META, true );

		if ( ! is_array( $original ) ) {
			return;
		}

		if ( ! empty( $original['exists'] ) ) {
			update_post_meta( $post->ID, self::TEMPLATE_META, wp_slash( (string) ( $original['value'] ?? '' ) ) );
		} else {
			delete_post_meta( $post->ID, self::TEMPLATE_META );
		}

		delete_post_meta( $post->ID, self::BACKUP_META );
	}

	/**
	 * Returns the page template a post had before its first conversion.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function original_template( WP_Post $post ): string {
		$original = get_post_meta( $post->ID, self::BACKUP_META, true );

		if ( is_array( $original ) ) {
			return (string) ( $original['value'] ?? '' );
		}

		return (string) get_post_meta( $post->ID, self::TEMPLATE_META, true );
	}

	/**
	 * Whether a post used the Divi Builder before its conversion, which
	 * turns the builder off.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function used_builder( WP_Post $post ): bool {
		$original = get_post_meta( $post->ID, Content::BUILDER_BACKUP_META, true );

		if ( is_array( $original ) ) {
			return ! empty( $original['exists'] ) && 'on' === ( $original['value'] ?? '' );
		}

		// A post converted before the builder backup existed had the builder on when it held Divi content.
		if ( Content::is_converted( $post ) ) {
			return Content::is_divi( Content::source( $post ) );
		}

		return 'on' === get_post_meta( $post->ID, Content::DIVI_BUILDER_META, true );
	}
}
