<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_Classic_To_Block_Menu_Converter;
use WP_Post;
use WP_Term;

/**
 * Keeps the classic menus. Editors change the menus in Appearance → Menus,
 * and each Navigation block with a location shows the menu of that location.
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
	 * Gives a Navigation block with a `__unstableLocation` attribute the menu
	 * of that location. Core reads this attribute only with the Gutenberg
	 * plugin.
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
		$location   = $attributes['__unstableLocation'] ?? '';

		if ( ! is_string( $location ) || '' === $location || isset( $attributes['ref'] ) || ! empty( $parsed_block['innerBlocks'] ) ) {
			return $parsed_block;
		}

		$menu = $this->get_location_menu( $location );

		if ( ! $menu instanceof WP_Term ) {
			return $parsed_block;
		}

		/**
		 * Filters whether location-bound Navigation blocks use Navigation posts.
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
