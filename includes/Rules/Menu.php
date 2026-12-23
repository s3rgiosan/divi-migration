<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Targets\Css;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a menu module, or a full-width menu module, into a Navigation block.
 *
 * With classic menus (the `menus` setting, the default), the block names the
 * module's classic menu in the class `divi-classic-menu-<term ID>`, and the
 * theme kit renders that menu's items, as Divi shows the module's menu by its
 * ID. A menu that has a location also gets the location in
 * `__unstableLocation`. With Navigation menus, the block points to the
 * Navigation post made from the same classic menu (matched by slug). A
 * module without a menu ID uses the `primary-menu` location.
 * `wp divi-migration site` sets up either one; without it, the block
 * shows WordPress's fallback menu.
 */
class Menu extends Module implements Covered {

	/**
	 * Menu location of a menu module without a menu ID.
	 */
	const PRIMARY_LOCATION = 'primary-menu';

	/**
	 * Divi menu styles, mapped to flex justification.
	 */
	const JUSTIFY = [
		'left_aligned'         => 'left',
		'centered'             => 'center',
		'inline_centered_logo' => 'center',
	];

	/**
	 * Class of a Navigation block whose current menu item links have their
	 * own color. The theme kit reads the color from the class that starts
	 * with `CURRENT_LINK_PREFIX`.
	 */
	const CURRENT_LINK_CLASS = 'has-divi-current-link-color';

	/**
	 * Prefix of the class that holds the current link color: `preset-` and
	 * a palette slug, or the hex digits of the color.
	 */
	const CURRENT_LINK_PREFIX = 'divi-current-link-color-';

	/**
	 * Prefix of the class that names the classic menu of the block, with the
	 * menu term ID after it. The theme kit renders the items of that menu.
	 */
	const CLASSIC_MENU_PREFIX = 'divi-classic-menu-';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$style = new StyleSet();

		$this->typography( $node, 'menu', $style, $converter->presets );
		$this->design( $node, $style, $converter->presets, [], $converter );
		$this->note_unconverted( $node, $converter, 'menu logo', [ 'logo' ] );

		// A menu without an ID shows the menu of the primary menu location.
		$by_location = '' === $node->attr( 'menu_id' );
		$menu_id     = (int) $node->attr( 'menu_id' );
		$is_classic  = 'navigation' !== $converter->settings->menus;
		$classes     = $this->current_link_classes( $node, $converter );

		if ( $is_classic && ! $by_location && wp_get_nav_menu_object( $menu_id ) instanceof WP_Term ) {
			$classes = trim( self::CLASSIC_MENU_PREFIX . $menu_id . ' ' . $classes );
		}

		$attributes = array_merge(
			$this->common_attributes( $node, $classes ),
			[
				'overlayMenu' => 'mobile',
				'layout'      => [
					'type'           => 'flex',
					'justifyContent' => self::JUSTIFY[ $node->attr( 'menu_style', 'left_aligned' ) ] ?? 'left',
				],
			],
			$this->colors( $style )
		);

		if ( ! $is_classic ) {
			if ( $by_location ) {
				$menu_id = (int) ( get_nav_menu_locations()[ self::PRIMARY_LOCATION ] ?? 0 );
			}

			$navigation_id = $this->navigation_id( $menu_id );

			if ( $navigation_id > 0 ) {
				$attributes['ref'] = $navigation_id;
			}
		} else {
			$location = $by_location ? self::PRIMARY_LOCATION : $this->location( $menu_id );

			if ( '' !== $location ) {
				$attributes['__unstableLocation'] = $location;
			}
		}

		return [ Spec::block( 'core/navigation', $attributes ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage(), $this->typography_coverage( 'menu' ) )
				->handled( [ 'menu_id', 'active_link_color' ] )
				->partial( [ 'menu_style' ], Declaration::DESKTOP, 'left_aligned, centered and inline_centered_logo only' )
				->noted( [ 'logo' ], 'menu logo' ),
		];
	}

	/**
	 * Returns the `style` attribute and the color attributes of the block.
	 *
	 * The Navigation block has no color support. It reads its text and
	 * background colors from the `textColor`, `customTextColor`,
	 * `backgroundColor` and `customBackgroundColor` attributes, so these
	 * colors move out of `style.color`. A preset reference sets the preset
	 * slug, and any other color sets the custom value.
	 *
	 * @param StyleSet $style Block styles.
	 * @return array
	 */
	private function colors( StyleSet $style ): array {
		$style_attribute = $style->to_style();
		$attributes      = [];
		$names           = [
			'text'       => [ 'textColor', 'customTextColor' ],
			'background' => [ 'backgroundColor', 'customBackgroundColor' ],
		];

		foreach ( $names as $key => [ $preset_name, $custom_name ] ) {
			$color = $style_attribute['color'][ $key ] ?? '';

			if ( ! is_string( $color ) || '' === $color ) {
				continue;
			}

			if ( str_starts_with( $color, Css::PRESET_PREFIX ) ) {
				$attributes[ $preset_name ] = substr( $color, strlen( Css::PRESET_PREFIX ) );
			} else {
				$attributes[ $custom_name ] = $color;
			}

			unset( $style_attribute['color'][ $key ] );
		}

		if ( [] === ( $style_attribute['color'] ?? null ) ) {
			unset( $style_attribute['color'] );
		}

		$attributes['style'] = $style_attribute;

		return $attributes;
	}

	/**
	 * Returns the classes that give the current menu item links Divi's
	 * active link color (`active_link_color`), or an empty string.
	 *
	 * The Navigation block has no setting for this color, and a class is
	 * kept for every author, so the color goes into a class: a palette color
	 * as its slug, and any other color as hex digits. The theme kit turns
	 * the class into the color of the links in `.current-menu-item`.
	 *
	 * @param Node      $node      Menu node.
	 * @param Converter $converter Converter, for the presets and the notes.
	 * @return string
	 */
	private function current_link_classes( Node $node, Converter $converter ): string {
		$color = trim( $node->attr( 'active_link_color' ) );

		if ( '' === $color ) {
			return '';
		}

		$preset = $converter->presets->color( $color );
		$slug   = str_starts_with( $preset, Css::PRESET_PREFIX ) ? substr( $preset, strlen( Css::PRESET_PREFIX ) ) : '';
		$value  = 1 === preg_match( '/^[a-z0-9-]+$/D', $slug ) ? 'preset-' . $slug : self::hex( $color );

		if ( '' === $value ) {
			$converter->note( $node->tag, 'not converted: active link color ' . $color );
			return '';
		}

		return self::CURRENT_LINK_CLASS . ' ' . self::CURRENT_LINK_PREFIX . $value;
	}

	/**
	 * Returns the hex digits of a hex, `rgb()` or `rgba()` color, or of
	 * `transparent`, without the `#`, or an empty string for any other value.
	 * A color with alpha below 1 gets eight digits.
	 *
	 * @param string $color CSS color.
	 * @return string
	 */
	private static function hex( string $color ): string {
		$color = strtolower( $color );

		if ( 1 === preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/D', $color, $hex ) ) {
			return $hex[1];
		}

		if ( 'transparent' === $color ) {
			return '00000000';
		}

		if ( 1 !== preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(\d*\.?\d+)\s*)?\)$/D', $color, $rgb ) ) {
			return '';
		}

		$channels = array_map( 'intval', array_slice( $rgb, 1, 3 ) );

		if ( max( $channels ) > 255 ) {
			return '';
		}

		$alpha  = isset( $rgb[4] ) ? min( 1.0, (float) $rgb[4] ) : 1.0;
		$digits = vsprintf( '%02x%02x%02x', $channels );

		return $alpha < 1 ? $digits . sprintf( '%02x', (int) round( $alpha * 255 ) ) : $digits;
	}

	/**
	 * Returns the active theme's location a classic menu is assigned to, or an
	 * empty string.
	 *
	 * @param int $menu_id Classic menu term ID.
	 * @return string
	 */
	private function location( int $menu_id ): string {
		$location = array_search( $menu_id, array_map( 'intval', get_nav_menu_locations() ), true );

		return is_string( $location ) ? $location : '';
	}

	/**
	 * Returns the Navigation post made from a classic menu, or 0.
	 *
	 * @param int $menu_id Classic menu term ID.
	 * @return int
	 */
	private function navigation_id( int $menu_id ): int {
		$menu = wp_get_nav_menu_object( $menu_id );

		if ( ! $menu instanceof WP_Term ) {
			return 0;
		}

		$navigation = get_page_by_path( $menu->slug, OBJECT, 'wp_navigation' );

		return $navigation instanceof WP_Post ? $navigation->ID : 0;
	}
}
