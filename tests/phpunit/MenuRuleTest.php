<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the menu rule: the Navigation block, its menu binding for classic
 * and Navigation menus, and the note for the menu logo.
 */
class MenuRuleTest extends WP_UnitTestCase {

	/**
	 * Registers a menu location and assigns a new classic menu to it.
	 *
	 * @param string $location Location slug.
	 * @param string $name     Menu name.
	 * @return int Menu term ID.
	 */
	private function assign_menu( string $location, string $name ): int {
		register_nav_menu( $location, 'Lorem location' );

		$menu_id = wp_create_nav_menu( $name );

		set_theme_mod( 'nav_menu_locations', [ $location => $menu_id ] );

		return $menu_id;
	}

	/**
	 * Converts a menu module and returns the Navigation block spec.
	 *
	 * @param string         $module    Divi module.
	 * @param string         $menus     The `menus` setting.
	 * @param Converter|null $converter Receives the converter used.
	 * @return array
	 */
	private function convert( string $module, string $menus = 'classic', ?Converter &$converter = null ): array {
		$converter                  = Converter::create();
		$converter->settings->menus = $menus;

		$specs = $converter->convert_content( $module );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/navigation', $specs[0]['name'] );

		return $specs[0];
	}

	/**
	 * A classic menu converts to a Navigation block bound to the location
	 * the menu is assigned to.
	 *
	 * @return void
	 */
	public function test_classic_menu_binds_to_its_location(): void {
		$menu_id = $this->assign_menu( 'lorem-primary', 'Lorem menu' );

		$spec = $this->convert( '[et_pb_menu menu_id="' . $menu_id . '"][/et_pb_menu]' );

		$this->assertSame( 'lorem-primary', $spec['attributes']['__unstableLocation'] );
		$this->assertArrayNotHasKey( 'ref', $spec['attributes'] );
		$this->assertSame( 'mobile', $spec['attributes']['overlayMenu'] );
	}

	/**
	 * A menu that no location holds adds no binding. Without items, the
	 * block has no inner blocks.
	 *
	 * @return void
	 */
	public function test_classic_menu_without_location_has_no_binding(): void {
		$this->assign_menu( 'lorem-primary', 'Lorem menu' );
		$other = wp_create_nav_menu( 'Ipsum menu' );

		$spec = $this->convert( '[et_pb_menu menu_id="' . $other . '"][/et_pb_menu]' );

		$this->assertArrayNotHasKey( '__unstableLocation', $spec['attributes'] );
		$this->assertSame( [], $spec['innerBlocks'] );
	}

	/**
	 * With classic menus, a menu module names its classic menu in a class,
	 * also when the menu has no location, and gets no menu items. A menu
	 * with a location keeps the location too. A module without a menu ID, a
	 * menu ID that is not a menu, and Navigation menus get no class.
	 *
	 * @return void
	 */
	public function test_classic_menu_class_names_the_menu(): void {
		$located = $this->assign_menu( 'lorem-primary', 'Lorem menu' );
		$other   = wp_create_nav_menu( 'Ipsum menu' );

		wp_update_nav_menu_item(
			$other,
			0,
			[
				'menu-item-title'  => 'Lorem',
				'menu-item-url'    => 'https://example.com/lorem/',
				'menu-item-status' => 'publish',
			]
		);

		$unlocated = $this->convert( '[et_pb_menu menu_id="' . $other . '" module_class="lorem-nav"][/et_pb_menu]' );

		$this->assertSame( 'divi-classic-menu-' . $other . ' lorem-nav', $unlocated['attributes']['className'] );
		$this->assertArrayNotHasKey( '__unstableLocation', $unlocated['attributes'] );
		$this->assertSame( [], $unlocated['innerBlocks'] );

		$with_location = $this->convert( '[et_pb_fullwidth_menu menu_id="' . $located . '" active_link_color="#112233"][/et_pb_fullwidth_menu]' );

		$this->assertSame( 'divi-classic-menu-' . $located . ' has-divi-current-link-color divi-current-link-color-112233', $with_location['attributes']['className'] );
		$this->assertSame( 'lorem-primary', $with_location['attributes']['__unstableLocation'] );

		$this->assertArrayNotHasKey( 'className', $this->convert( '[et_pb_menu][/et_pb_menu]' )['attributes'] );
		$this->assertArrayNotHasKey( 'className', $this->convert( '[et_pb_menu menu_id="999999"][/et_pb_menu]' )['attributes'] );
		$this->assertArrayNotHasKey( 'className', $this->convert( '[et_pb_menu menu_id="' . $other . '"][/et_pb_menu]', 'navigation' )['attributes'] );

		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_menu menu_id="' . $other . '"][/et_pb_menu]' ) );

		$this->assertStringContainsString( '"className":"divi-classic-menu-' . $other . '"', $markup );
		$this->assertStringEndsWith( '/-->', trim( $markup ) );
	}

	/**
	 * A full-width menu converts the same way as a menu.
	 *
	 * @return void
	 */
	public function test_fullwidth_menu_binds_to_its_location(): void {
		$menu_id = $this->assign_menu( 'lorem-primary', 'Lorem menu' );

		$spec = $this->convert( '[et_pb_fullwidth_menu menu_id="' . $menu_id . '"][/et_pb_fullwidth_menu]' );

		$this->assertSame( 'lorem-primary', $spec['attributes']['__unstableLocation'] );
	}

	/**
	 * A menu without a menu ID binds to the primary menu location.
	 *
	 * @return void
	 */
	public function test_menu_without_id_binds_to_primary_location(): void {
		$spec = $this->convert( '[et_pb_menu][/et_pb_menu]' );

		$this->assertSame( 'primary-menu', $spec['attributes']['__unstableLocation'] );
	}

	/**
	 * The saved markup is a self-closing Navigation block with the location.
	 *
	 * @return void
	 */
	public function test_classic_menu_markup_holds_the_location(): void {
		$menu_id = $this->assign_menu( 'lorem-primary', 'Lorem menu' );

		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_menu menu_id="' . $menu_id . '"][/et_pb_menu]' ) );

		$this->assertStringStartsWith( '<!-- wp:navigation ', $markup );
		$this->assertStringContainsString( '"__unstableLocation":"lorem-primary"', $markup );
		$this->assertStringEndsWith( '/-->', trim( $markup ) );
	}

	/**
	 * With the navigation setting, the block points to the Navigation post
	 * that has the slug of the classic menu.
	 *
	 * @return void
	 */
	public function test_navigation_setting_sets_ref_to_navigation_post(): void {
		$menu_id = $this->assign_menu( 'lorem-primary', 'Lorem menu' );
		$menu    = wp_get_nav_menu_object( $menu_id );

		$navigation = self::factory()->post->create(
			[
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_name'    => $menu->slug,
				'post_content' => '',
			]
		);

		$spec = $this->convert( '[et_pb_menu menu_id="' . $menu_id . '"][/et_pb_menu]', 'navigation' );

		$this->assertSame( $navigation, $spec['attributes']['ref'] );
		$this->assertArrayNotHasKey( '__unstableLocation', $spec['attributes'] );
	}

	/**
	 * With the navigation setting and no matching Navigation post, the block
	 * has neither a reference nor a location.
	 *
	 * @return void
	 */
	public function test_navigation_setting_without_post_has_no_ref(): void {
		$menu_id = $this->assign_menu( 'lorem-primary', 'Lorem menu' );

		$spec = $this->convert( '[et_pb_menu menu_id="' . $menu_id . '"][/et_pb_menu]', 'navigation' );

		$this->assertArrayNotHasKey( 'ref', $spec['attributes'] );
		$this->assertArrayNotHasKey( '__unstableLocation', $spec['attributes'] );
	}

	/**
	 * The menu style sets the flex justification of the block.
	 *
	 * @return void
	 */
	public function test_menu_style_sets_justification(): void {
		$default  = $this->convert( '[et_pb_menu][/et_pb_menu]' );
		$centered = $this->convert( '[et_pb_menu menu_style="centered"][/et_pb_menu]' );
		$logo     = $this->convert( '[et_pb_menu menu_style="inline_centered_logo"][/et_pb_menu]' );

		$this->assertSame(
			[
				'type'           => 'flex',
				'justifyContent' => 'left',
			],
			$default['attributes']['layout']
		);
		$this->assertSame( 'center', $centered['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'center', $logo['attributes']['layout']['justifyContent'] );
	}

	/**
	 * A palette text color sets `textColor` and a custom background color
	 * sets `customBackgroundColor`, and `style.color` goes away. The other
	 * styles stay in `style`.
	 *
	 * @return void
	 */
	public function test_preset_text_color_and_custom_background_color_set_attributes(): void {
		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$specs = $converter->convert_content( '[et_pb_menu menu_text_color="#aabbcc" menu_font_size="18px" background_color="#123456"][/et_pb_menu]' );

		$attributes = $specs[0]['attributes'];

		$this->assertSame( 'accent', $attributes['textColor'] );
		$this->assertSame( '#123456', $attributes['customBackgroundColor'] );
		$this->assertArrayNotHasKey( 'customTextColor', $attributes );
		$this->assertArrayNotHasKey( 'backgroundColor', $attributes );
		$this->assertArrayNotHasKey( 'color', $attributes['style'] );
		$this->assertArrayHasKey( 'fontSize', $attributes['style']['typography'] );

		$markup = $converter->serializer()->serialize( $specs );

		$this->assertStringContainsString( '"textColor":"accent"', $markup );
		$this->assertStringNotContainsString( '"color":{', $markup );
	}

	/**
	 * A custom text color sets `customTextColor` and a palette background
	 * color sets `backgroundColor`. With no other styles, the block has no
	 * `style` attribute.
	 *
	 * @return void
	 */
	public function test_custom_text_color_and_preset_background_color_set_attributes(): void {
		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$attributes = $converter->convert_content( '[et_pb_menu menu_text_color="#123456" background_color="#aabbcc"][/et_pb_menu]' )[0]['attributes'];

		$this->assertSame( '#123456', $attributes['customTextColor'] );
		$this->assertSame( 'accent', $attributes['backgroundColor'] );
		$this->assertArrayNotHasKey( 'textColor', $attributes );
		$this->assertArrayNotHasKey( 'customBackgroundColor', $attributes );
		$this->assertArrayNotHasKey( 'style', $attributes );
	}

	/**
	 * The rendered Navigation block shows the colors that the attributes
	 * set.
	 *
	 * @return void
	 */
	public function test_rendered_navigation_shows_the_colors(): void {
		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$markup = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_menu menu_text_color="#aabbcc" background_color="#123456"][/et_pb_menu]' ) );
		$html   = do_blocks( $markup );

		$this->assertStringContainsString( 'has-accent-color', $html );
		$this->assertStringContainsString( 'background-color: #123456', $html );
	}

	/**
	 * A menu logo adds a note, and a menu without one adds none.
	 *
	 * @return void
	 */
	public function test_menu_logo_adds_note(): void {
		$converter = null;
		$this->convert( '[et_pb_menu logo="https://example.com/logo.png"][/et_pb_menu]', 'classic', $converter );

		$this->assertSame( 1, $converter->report()['et_pb_menu']['not converted: menu logo'] );

		$this->convert( '[et_pb_menu][/et_pb_menu]', 'classic', $converter );

		$this->assertArrayNotHasKey( 'not converted: menu logo', $converter->report()['et_pb_menu'] ?? [] );
	}

	/**
	 * The logo link and alt text add no note without a logo, as Divi renders
	 * no logo then. With a logo, the full-width menu adds the note.
	 *
	 * @return void
	 */
	public function test_menu_logo_link_and_alt_add_no_note_without_logo(): void {
		$converter = null;
		$this->convert( '[et_pb_fullwidth_menu logo_url="https://example.com/" logo_alt="Lorem"][/et_pb_fullwidth_menu]', 'classic', $converter );

		$this->assertArrayNotHasKey( 'not converted: menu logo', $converter->report()['et_pb_fullwidth_menu'] ?? [] );

		$this->convert( '[et_pb_fullwidth_menu logo="https://example.com/logo.png" logo_url="https://example.com/"][/et_pb_fullwidth_menu]', 'classic', $converter );

		$this->assertArrayHasKey( 'not converted: menu logo', $converter->report()['et_pb_fullwidth_menu'] );
	}

	/**
	 * The active link color becomes the class of the current link color and
	 * a class that holds the color: hex digits, or the slug of a palette
	 * color. An `rgba()` color gets eight hex digits.
	 *
	 * @return void
	 */
	public function test_active_link_color_sets_classes(): void {
		$spec = $this->convert( '[et_pb_fullwidth_menu active_link_color="#112233" module_class="lorem"][/et_pb_fullwidth_menu]' );

		$this->assertSame( 'has-divi-current-link-color divi-current-link-color-112233 lorem', $spec['attributes']['className'] );

		$spec = $this->convert( '[et_pb_menu active_link_color="rgba(17,34,51,0.5)"][/et_pb_menu]' );

		$this->assertSame( 'has-divi-current-link-color divi-current-link-color-11223380', $spec['attributes']['className'] );

		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$specs = $converter->convert_content( '[et_pb_menu active_link_color="#aabbcc"][/et_pb_menu]' );

		$this->assertSame( 'has-divi-current-link-color divi-current-link-color-preset-accent', $specs[0]['attributes']['className'] );

		$spec = $this->convert( '[et_pb_menu][/et_pb_menu]' );

		$this->assertArrayNotHasKey( 'className', $spec['attributes'] );
	}

	/**
	 * A color that is not hex, `rgb()` or `rgba()` adds a note.
	 *
	 * @return void
	 */
	public function test_unknown_active_link_color_adds_note(): void {
		$converter = null;
		$spec      = $this->convert( '[et_pb_menu active_link_color="hsl(10,20%,30%)"][/et_pb_menu]', 'classic', $converter );

		$this->assertArrayNotHasKey( 'className', $spec['attributes'] );
		$this->assertSame( 1, $converter->report()['et_pb_menu']['not converted: active link color hsl(10,20%,30%)'] );
	}

	/**
	 * The classes stay in the saved markup when an author without
	 * `unfiltered_html` and `edit_css` saves the post.
	 *
	 * @return void
	 */
	public function test_active_link_classes_survive_author_save_filters(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_menu active_link_color="#112233"][/et_pb_menu]' ) );
		$author    = self::factory()->user->create( [ 'role' => 'author' ] );

		wp_set_current_user( $author );
		kses_init();
		wp_custom_css_kses_init();

		$post_id = wp_insert_post(
			[
				'post_content' => wp_slash( $markup ),
				'post_status'  => 'publish',
				'post_author'  => $author,
			]
		);

		$saved  = (string) get_post_field( 'post_content', $post_id );
		$blocks = parse_blocks( $saved );

		kses_remove_filters();
		wp_custom_css_remove_filters();
		wp_set_current_user( 0 );

		$this->assertSame( 'core/navigation', $blocks[0]['blockName'] );
		$this->assertSame( 'has-divi-current-link-color divi-current-link-color-112233', $blocks[0]['attrs']['className'] );
	}
}
