<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_Classic_To_Block_Menu_Converter;
use WP_HTML_Tag_Processor;
use WP_Post;
use WP_Term;

/**
 * Keeps the classic menus. Editors change the menus in Appearance → Menus,
 * and each Navigation block shows its classic menu: the menu that its
 * `divi-classic-menu-<term ID>` class names, or else the menu of its
 * location. A Navigation block can also color the links of its current menu
 * item.
 */
class Menus {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_locations' ] );

		add_filter( 'render_block_data', [ $this, 'fill_location_navigation' ] );
		add_filter( 'render_block_core/navigation', [ $this, 'set_current_link_color' ], 10, 2 );
		add_filter( 'wp_navigation_should_create_fallback', '__return_false' );
	}

	/**
	 * Registers Divi's menu locations. Register other locations of the site
	 * in the theme.
	 *
	 * @return void
	 */
	public function register_locations(): void {
		register_nav_menus(
			[
				'primary-menu'   => __( 'Primary Menu', 'divi-compat' ),
				'secondary-menu' => __( 'Secondary Menu', 'divi-compat' ),
				'footer-menu'    => __( 'Footer Menu', 'divi-compat' ),
			]
		);
	}

	/**
	 * Gives a Navigation block without a `ref` or inner blocks the items of
	 * its classic menu: the menu that its `divi-classic-menu-<term ID>` class
	 * names, or else the menu of its `__unstableLocation` attribute. Core
	 * reads that attribute only with the Gutenberg plugin.
	 *
	 * The block gets the menu items as inner blocks on each render, so menu
	 * changes show at once. When the `divi_compat_block_menus` filter returns
	 * true, the block gets a `ref` to the Navigation post that has the slug
	 * of the menu.
	 *
	 * @param mixed $parsed_block Parsed block.
	 * @return mixed
	 */
	public function fill_location_navigation( $parsed_block ) {
		if ( ! is_array( $parsed_block ) || 'core/navigation' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return $parsed_block;
		}

		$attributes = is_array( $parsed_block['attrs'] ?? null ) ? $parsed_block['attrs'] : [];

		if ( isset( $attributes['ref'] ) || ! empty( $parsed_block['innerBlocks'] ) ) {
			return $parsed_block;
		}

		$location = $attributes['__unstableLocation'] ?? '';
		$menu     = $this->get_class_menu( $attributes['className'] ?? '' );

		if ( ! $menu instanceof WP_Term && is_string( $location ) && '' !== $location ) {
			$menu = $this->get_location_menu( $location );
		}

		if ( ! $menu instanceof WP_Term ) {
			return $parsed_block;
		}

		/**
		 * Filters whether Navigation blocks with a classic menu use Navigation posts.
		 *
		 * @param bool $block_menus True to use the Navigation post that has the menu slug.
		 */
		if ( true === apply_filters( 'divi_compat_block_menus', false ) ) {
			$navigation = get_page_by_path( $menu->slug, OBJECT, 'wp_navigation' );

			if ( $navigation instanceof WP_Post ) {
				$parsed_block['attrs']['ref'] = $navigation->ID;
			}

			return $parsed_block;
		}

		$inner_blocks = $this->get_menu_blocks( $menu );

		if ( [] === $inner_blocks ) {
			return $parsed_block;
		}

		$parsed_block['innerBlocks']  = $inner_blocks;
		$parsed_block['innerContent'] = array_fill( 0, count( $inner_blocks ), null );

		return $parsed_block;
	}

	/**
	 * Gives a Navigation block with the `has-divi-current-link-color` class
	 * the `--divi-current-link-color` custom property, which colors the links
	 * of the current menu item. The color comes from the block's
	 * `divi-current-link-color-<value>` class: `preset-<slug>` for a palette
	 * color, or the hex digits of a color.
	 *
	 * @param mixed $block_content Rendered block.
	 * @param mixed $block         Parsed block.
	 * @return mixed
	 */
	public function set_current_link_color( $block_content, $block ) {
		$class_name = is_array( $block ) ? ( $block['attrs']['className'] ?? '' ) : '';

		if ( ! is_string( $block_content ) || '' === $block_content || ! is_string( $class_name ) ) {
			return $block_content;
		}

		$classes = preg_split( '/\s+/', $class_name, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $classes ) || ! in_array( 'has-divi-current-link-color', $classes, true ) ) {
			return $block_content;
		}

		$color = '';

		foreach ( $classes as $class ) {
			if ( 1 === preg_match( '/^divi-current-link-color-preset-([a-z0-9-]+)$/D', $class, $slug ) ) {
				$color = 'var(--wp--preset--color--' . $slug[1] . ')';
			} elseif ( 1 === preg_match( '/^divi-current-link-color-([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/D', $class, $hex ) ) {
				$color = '#' . $hex[1];
			}
		}

		$tags = new WP_HTML_Tag_Processor( $block_content );

		if ( '' === $color || ! $tags->next_tag() ) {
			return $block_content;
		}

		$style = $tags->get_attribute( 'style' );
		$style = is_string( $style ) && '' !== trim( $style ) ? rtrim( trim( $style ), ';' ) . ';' : '';

		$tags->set_attribute( 'style', $style . '--divi-current-link-color:' . $color . ';' );

		return $tags->get_updated_html();
	}

	/**
	 * Returns the classic menu that a `divi-classic-menu-<term ID>` class
	 * names, or null when the classes name none or the menu does not exist.
	 *
	 * @param mixed $class_name Block class names.
	 * @return WP_Term|null
	 */
	private function get_class_menu( $class_name ): ?WP_Term {
		if ( ! is_string( $class_name ) || 1 !== preg_match( '/(?:^|\s)divi-classic-menu-([1-9][0-9]*)(?:\s|$)/', $class_name, $match ) ) {
			return null;
		}

		$menu = wp_get_nav_menu_object( (int) $match[1] );

		return $menu instanceof WP_Term ? $menu : null;
	}

	/**
	 * Returns the menu assigned to a location.
	 *
	 * @param string $location Menu location.
	 * @return WP_Term|null
	 */
	private function get_location_menu( string $location ): ?WP_Term {
		$locations = get_nav_menu_locations();
		$menu_id   = (int) ( $locations[ $location ] ?? 0 );

		if ( 0 === $menu_id ) {
			return null;
		}

		$menu = wp_get_nav_menu_object( $menu_id );

		return $menu instanceof WP_Term ? $menu : null;
	}

	/**
	 * Returns the menu items as parsed Navigation link blocks.
	 *
	 * @param WP_Term $menu Menu.
	 * @return array[]
	 */
	private function get_menu_blocks( WP_Term $menu ): array {
		$markup = WP_Classic_To_Block_Menu_Converter::convert( $menu );

		if ( ! is_string( $markup ) || '' === $markup ) {
			return [];
		}

		$blocks = array_filter(
			parse_blocks( $markup ),
			static fn( array $block ): bool => null !== $block['blockName']
		);

		return array_values( $blocks );
	}
}
