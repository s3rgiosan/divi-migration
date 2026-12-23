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
 *
 * A child theme can replace Divi's single template, so the map key
 * `pageTemplates` sets the template per kind (`page` or `single`) and Divi
 * layout, after the decision above. A post type that is not viewable (a
 * Divi Library item or a Theme Builder layout) gets no template.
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
	 * Divi post types that have no page of their own, whether or not Divi
	 * is active.
	 */
	const NOT_VIEWABLE = [ 'et_pb_layout', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'et_template', 'et_theme_builder' ];

	/**
	 * Map value for a layout that a post does not have.
	 */
	const NO_LAYOUT = 'none';

	/**
	 * Map value for no template: the theme's own template.
	 */
	const THEME_TEMPLATE = 'default';

	/**
	 * Files of a child theme that replace Divi's page and single templates.
	 */
	const THEME_FILES = [ 'single.php', 'single-post.php', 'page.php' ];

	/**
	 * Returns the kit template for a post, or an empty string when the post
	 * keeps its template, with the note for the convert report.
	 *
	 * @param string                               $post_type    Post type.
	 * @param bool                                 $builder      Whether the post used the Divi Builder.
	 * @param string                               $layout       Divi's page layout value, or an empty string.
	 * @param string                               $current      The post's original page template, or an empty string.
	 * @param string                               $default_side Side of the sidebar without a layout: `et_right_sidebar` or `et_left_sidebar`.
	 * @param array<string, array<string, string>> $overrides The map's `pageTemplates`: template per kind and layout.
	 * @return array{template: string, note: string}
	 */
	public static function decide( string $post_type, bool $builder, string $layout, string $current, string $default_side, array $overrides = [] ): array {
		if ( ! self::viewable( $post_type ) ) {
			return [
				'template' => '',
				'note'     => '',
			];
		}

		$decision = self::stock( $post_type, $builder, $layout, $current, $default_side );
		$kind     = 'page' === $post_type ? 'page' : 'single';
		$key      = '' === $layout ? self::NO_LAYOUT : $layout;
		$mapped   = $overrides[ $kind ][ $key ] ?? null;

		// A product keeps WooCommerce's templates, and a post keeps a template of its own.
		if ( null === $mapped || 'product' === $post_type || ( '' !== $current && 'default' !== $current ) ) {
			return $decision;
		}

		$template = self::THEME_TEMPLATE === $mapped ? '' : $mapped;
		$source   = sprintf( 'map pageTemplates.%s.%s', $kind, $key );

		return [
			'template' => $template,
			'note'     => sprintf( 'page template: %s (%s)', '' === $template ? 'theme default' : $template, $source ),
		];
	}

	/**
	 * Whether a post type has pages of its own. A registered type answers
	 * through core; a type that is not registered (Divi inactive) is
	 * viewable unless it is one of Divi's layout types.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function viewable( string $post_type ): bool {
		if ( in_array( $post_type, self::NOT_VIEWABLE, true ) ) {
			return false;
		}

		if ( ! post_type_exists( $post_type ) ) {
			return true;
		}

		return is_post_type_viewable( $post_type );
	}

	/**
	 * Returns the warning for a child theme that replaces Divi's page and
	 * single templates, or an empty string.
	 *
	 * @param string $stylesheet Active theme directory name (`get_stylesheet()`).
	 * @param string $template   Parent theme directory name (`get_template()`).
	 * @param string $directory  Active theme directory (`get_stylesheet_directory()`).
	 * @return string
	 */
	public static function theme_warning( string $stylesheet, string $template, string $directory ): string {
		if ( $stylesheet === $template ) {
			return '';
		}

		$files = [];

		foreach ( self::THEME_FILES as $file ) {
			if ( is_file( trailingslashit( $directory ) . $file ) ) {
				$files[] = $file;
			}
		}

		foreach ( (array) glob( trailingslashit( $directory ) . 'single-*.php' ) as $path ) {
			$file = basename( $path );

			if ( ! in_array( $file, $files, true ) ) {
				$files[] = $file;
			}
		}

		if ( [] === $files ) {
			return '';
		}

		sort( $files );

		return sprintf(
			'The active theme %1$s is a child of %2$s and has %3$s. Divi\'s page layout may not match what they print. Check each, and set the template per layout with the map key pageTemplates.',
			$stylesheet,
			$template,
			implode( ', ', $files )
		);
	}

	/**
	 * Returns the stock kit template for a post, as Divi's own templates
	 * render it.
	 *
	 * @param string $post_type    Post type.
	 * @param bool   $builder      Whether the post used the Divi Builder.
	 * @param string $layout       Divi's page layout value, or an empty string.
	 * @param string $current      The post's original page template, or an empty string.
	 * @param string $default_side Side of the sidebar without a layout.
	 * @return array{template: string, note: string}
	 */
	private static function stock( string $post_type, bool $builder, string $layout, string $current, string $default_side ): array {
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
	 * @param WP_Post  $post Post.
	 * @param Map|null $map  Migration map; its `pageTemplates` set the template.
	 * @return array{template: string, notes: string[]}
	 */
	public static function plan( WP_Post $post, ?Map $map = null ): array {
		$options = get_option( 'et_divi', [] );
		$options = is_array( $options ) ? $options : [];
		$builder = self::used_builder( $post );

		$decision = self::decide(
			$post->post_type,
			$builder,
			(string) get_post_meta( $post->ID, self::LAYOUT_META, true ),
			self::original_template( $post ),
			self::default_side( $options, is_rtl() ),
			(array) ( $map?->settings['pageTemplates'] ?? [] )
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
