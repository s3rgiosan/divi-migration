<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Rules\Module;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\TextShadow;
use WP_UnitTestCase;

/**
 * Tests the settings that Divi gives every module (module link, entrance
 * animation, custom CSS, filters), text shadows, and the module settings
 * that the rules convert or note.
 */
class SharedModuleSettingsTest extends WP_UnitTestCase {

	/**
	 * Returns the blocks with a name, at any depth.
	 *
	 * @param array[] $specs Block specs.
	 * @param string  $name  Block name.
	 * @return array[]
	 */
	private function find( array $specs, string $name ): array {
		$found = [];

		foreach ( $specs as $spec ) {
			if ( ( $spec['name'] ?? '' ) === $name ) {
				$found[] = $spec;
			}

			array_push( $found, ...$this->find( $spec['innerBlocks'] ?? [], $name ) );
		}

		return $found;
	}

	/**
	 * Returns the notes of a module in a converter's report.
	 *
	 * @param Converter $converter Converter.
	 * @param string    $tag       Module tag.
	 * @return string[]
	 */
	private function notes( Converter $converter, string $tag ): array {
		return array_values( array_filter( array_keys( $converter->report()[ $tag ] ?? [] ), fn( string $key ) => str_starts_with( $key, 'not converted' ) ) );
	}

	/**
	 * A module link on a module that converts to a Group goes in that Group,
	 * as the last block: a paragraph with the link, named after the first
	 * heading.
	 *
	 * @return void
	 */
	public function test_module_link_in_the_module_group(): void {
		$specs = Converter::create()->convert_content( '[et_pb_cta title="Lorem ipsum" link_option_url="https://example.com/lorem/" link_option_url_new_window="on"]Dolor[/et_pb_cta]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertStringContainsString( 'has-divi-module-link', $specs[0]['attributes']['className'] );

		$link = end( $specs[0]['innerBlocks'] );

		$this->assertSame( 'divi-module-link', $link['attributes']['className'] );
		$this->assertSame( '<a href="https://example.com/lorem/" target="_blank" rel="noopener">Lorem ipsum</a>', $link['attributes']['content'] );
	}

	/**
	 * A module that converts to loose blocks gets a Group around them for its
	 * module link. Without a heading, the link text is the link's host.
	 *
	 * @return void
	 */
	public function test_module_link_wraps_loose_blocks(): void {
		$specs = Converter::create()->convert_content( '[et_pb_code link_option_url="https://example.com/lorem/"]<b>Lorem</b>[/et_pb_code]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'has-divi-module-link', $specs[0]['attributes']['className'] );
		$this->assertSame( 'core/html', $specs[0]['innerBlocks'][0]['name'] );
		$this->assertSame( '<a href="https://example.com/lorem/">example.com</a>', end( $specs[0]['innerBlocks'] )['attributes']['content'] );
	}

	/**
	 * A text module keeps its module link in its text Group.
	 *
	 * @return void
	 */
	public function test_module_link_in_the_text_group(): void {
		$specs = Converter::create()->convert_content( '[et_pb_text link_option_url="https://example.com/lorem/"]<p>Lorem ipsum.</p>[/et_pb_text]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'is-style-text has-divi-module-link', $specs[0]['attributes']['className'] );
		$this->assertSame( 'divi-module-link', end( $specs[0]['innerBlocks'] )['attributes']['className'] );
	}

	/**
	 * A module that converts to a Cover gets a Group around the Cover for its
	 * module link, so the link paragraph is a direct child of the Group. The
	 * Group takes the Cover's full alignment.
	 *
	 * @return void
	 */
	public function test_module_link_wraps_a_cover(): void {
		$specs = Converter::create()->convert_content( '[et_pb_fullwidth_header title="Lorem" link_option_url="/lorem/" background_image="https://example.com/a.jpg"][/et_pb_fullwidth_header]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'has-divi-module-link', $specs[0]['attributes']['className'] );
		$this->assertSame( 'full', $specs[0]['attributes']['align'] );
		$this->assertCount( 2, $specs[0]['innerBlocks'] );

		$cover = $specs[0]['innerBlocks'][0];
		$link  = $specs[0]['innerBlocks'][1];

		$this->assertSame( 'core/cover', $cover['name'] );
		$this->assertArrayNotHasKey( 'align', $cover['attributes'] );
		$this->assertStringNotContainsString( 'has-divi-module-link', (string) ( $cover['attributes']['className'] ?? '' ) );
		$this->assertSame( 'divi-module-link', $link['attributes']['className'] );
		$this->assertSame( '<a href="/lorem/">Lorem</a>', $link['attributes']['content'] );
	}

	/**
	 * The text of a module link is the module's first heading, also when the
	 * heading is in the module's HTML.
	 *
	 * @return void
	 */
	public function test_module_link_takes_the_heading_text(): void {
		$specs = Converter::create()->convert_content( '[et_pb_text link_option_url="/lorem/"]<h3>Lorem &amp; ipsum</h3><p>Dolor.</p>[/et_pb_text]' );
		$link  = end( $specs[0]['innerBlocks'] );

		$this->assertSame( '<a href="/lorem/">Lorem &amp; ipsum</a>', $link['attributes']['content'] );
	}

	/**
	 * Divi gives a button and an image no module link.
	 *
	 * @return void
	 */
	public function test_modules_without_module_link(): void {
		$specs = Converter::create()->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" link_option_url="https://example.com/ipsum/"][/et_pb_button]' );

		$this->assertSame( [], $this->find( $specs, 'core/paragraph' ) );
	}

	/**
	 * An entrance animation, custom CSS and a CSS filter add notes. Divi's
	 * defaults add none.
	 *
	 * @return void
	 */
	public function test_shared_settings_add_notes(): void {
		$cases = [
			'animation'        => [ '[et_pb_text animation_style="fade"]<p>Lorem</p>[/et_pb_text]', 'et_pb_text', 'not converted: entrance animation' ],
			'legacy animation' => [ '[et_pb_image src="https://example.com/a.jpg" _builder_version="3.0.50"][/et_pb_image]', 'et_pb_image', 'not converted: entrance animation' ],
			'part custom CSS'  => [ '[et_pb_cta title="Lorem" custom_css_promo_title="color: red;"]Ipsum[/et_pb_cta]', 'et_pb_cta', 'not converted: custom CSS of a module part' ],
			'custom CSS'       => [ '[et_pb_code custom_css_main_element="color: red;"]<b>Lorem</b>[/et_pb_code]', 'et_pb_code', 'not converted: custom CSS' ],
			'filter'           => [ '[et_pb_text filter_contrast="120%"]<p>Lorem</p>[/et_pb_text]', 'et_pb_text', 'not converted: CSS filter' ],
		];

		foreach ( $cases as $label => [ $content, $tag, $note ] ) {
			$converter = Converter::create();
			$converter->convert_content( $content );

			$this->assertContains( $note, $this->notes( $converter, $tag ), $label );
		}

		$converter = Converter::create();
		$converter->convert_content( '[et_pb_text animation_style="none" filter_contrast="100%"]<p>Lorem</p>[/et_pb_text][et_pb_image src="https://example.com/a.jpg" animation="off" _builder_version="3.0.50"][/et_pb_image][et_pb_image src="https://example.com/a.jpg" _builder_version="4.9.11"][/et_pb_image]' );

		$this->assertSame( [], $this->notes( $converter, 'et_pb_text' ) );
		$this->assertSame( [], $this->notes( $converter, 'et_pb_image' ) );
	}

	/**
	 * Divi animates an image saved before 3.0.72 by default, and reads
	 * `animation_style` first.
	 *
	 * @return void
	 */
	public function test_has_animation(): void {
		$this->assertTrue( Module::has_animation( new Node( 'et_pb_image', [] ) ) );
		$this->assertFalse( Module::has_animation( new Node( 'et_pb_fullwidth_image', [] ) ) );
		$this->assertTrue( Module::has_animation( new Node( 'et_pb_fullwidth_image', [ 'animation' => 'top' ] ) ) );
		$this->assertFalse( Module::has_animation( new Node( 'et_pb_image', [ 'animation_style' => 'none' ] ) ) );
		$this->assertTrue( Module::has_animation( new Node( 'et_pb_blurb', [ 'animation_style' => 'zoom' ] ) ) );
		$this->assertFalse( Module::has_animation( new Node( 'et_pb_blurb', [ 'animation' => 'left' ] ) ) );
	}

	/**
	 * A text shadow becomes the kit class of its preset. The color, and each
	 * length that differs from the preset, go in custom CSS properties.
	 *
	 * @return void
	 */
	public function test_text_shadow_attributes(): void {
		$presets = new Presets();

		$this->assertSame( [], TextShadow::attributes( new Node( 'et_pb_text', [ 'header_text_shadow_style' => 'none' ] ), 'header', $presets ) );
		$this->assertSame( [ 'className' => 'has-divi-text-shadow-preset2' ], TextShadow::attributes( new Node( 'et_pb_text', [ 'header_text_shadow_style' => 'preset2' ] ), 'header', $presets ) );

		$attributes = TextShadow::attributes(
			new Node(
				'et_pb_text',
				[
					'header_text_shadow_style'             => 'preset1',
					'header_text_shadow_horizontal_length' => '0em',
					'header_text_shadow_vertical_length'   => '0.2em',
					'header_text_shadow_color'             => '#112233',
				]
			),
			'header',
			$presets
		);

		$this->assertSame( 'has-divi-text-shadow-preset1', $attributes['className'] );
		$this->assertSame( '--divi-text-shadow-y: 0.2em; --divi-text-shadow-color: #112233;', $attributes['style']['css'] );
	}

	/**
	 * Text module headings take their own alignment per viewport and their
	 * text shadow class.
	 *
	 * @return void
	 */
	public function test_text_heading_alignment_and_shadow(): void {
		$specs = Converter::create()->convert_content( '[et_pb_text header_2_text_align="center" header_2_text_align_tablet="left" header_2_text_align_last_edited="on|tablet" header_2_text_shadow_style="preset3"]<h2>Lorem</h2><p>Ipsum</p>[/et_pb_text]' );
		$apply = (array) $specs[0]['innerBlocks'][0]['apply'];
		$h2    = $apply['core/heading:2'];

		$this->assertSame( 'center', $h2['style']['typography']['textAlign'] );
		$this->assertSame( 'left', $h2['style']['@tablet']['typography']['textAlign'] );
		$this->assertSame( 'has-divi-text-shadow-preset3', $h2['className'] );
	}

	/**
	 * A dark button gets the kit class. A changed icon adds a note.
	 *
	 * @return void
	 */
	public function test_button_dark_layout_and_icon(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" background_layout="dark" custom_button="on" button_icon_placement="left"][/et_pb_button]' );
		$button    = $this->find( $specs, 'core/button' )[0];

		$this->assertStringContainsString( 'has-divi-dark-layout', $button['attributes']['className'] );
		$this->assertContains( 'not converted: button icon', $this->notes( $converter, 'et_pb_button' ) );

		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" button_icon_placement="left"][/et_pb_button]' );

		$this->assertArrayNotHasKey( 'className', $this->find( $specs, 'core/button' )[0]['attributes'] );
		$this->assertSame( [], $this->notes( $converter, 'et_pb_button' ) );
	}

	/**
	 * A button saved before Divi 3.16 keeps its hover color in
	 * `<name>_hover`. A newer one reads `<name>__hover`.
	 *
	 * @return void
	 */
	public function test_button_legacy_hover(): void {
		$legacy = $this->find( Converter::create()->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" custom_button="on" button_bg_color_hover="#112233" button_letter_spacing_hover="2px" _builder_version="3.0.50"][/et_pb_button]' ), 'core/button' )[0];
		$recent = $this->find( Converter::create()->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" custom_button="on" button_bg_color__hover="#223344" button_bg_color__hover_enabled="on|hover" button_bg_color_hover="#112233" _builder_version="4.9.11"][/et_pb_button]' ), 'core/button' )[0];

		$this->assertStringContainsString( '112233', wp_json_encode( $legacy['attributes']['style'][':hover'] ) );
		$this->assertSame( '2px', $legacy['attributes']['style'][':hover']['typography']['letterSpacing'] );
		$this->assertStringContainsString( '223344', wp_json_encode( $recent['attributes']['style'][':hover'] ) );
		$this->assertStringNotContainsString( '112233', wp_json_encode( $recent['attributes']['style'] ) );
	}

	/**
	 * A slide with a background overlay and a text overlay: the Cover takes
	 * the overlay color over the image, and a Group holds the text on the
	 * overlay color.
	 *
	 * @return void
	 */
	public function test_slide_overlays_on_core_cover(): void {
		$map   = Map::from_array( [ 'targets' => [ 'carousel' => 'core-cover' ] ] );
		$specs = Converter::create( $map )->convert_content( '[et_pb_slider use_text_overlay="on" text_overlay_color="rgba(17,34,51,0.5)"][et_pb_slide heading="Lorem" image="" background_image="https://example.com/bg.jpg" use_bg_overlay="on" bg_overlay_color="rgba(0,0,0,0.25)" text_border_radius="6px"]<p>Ipsum</p>[/et_pb_slide][/et_pb_slider]' );
		$cover = $this->find( $specs, 'core/cover' )[0]['attributes'];

		$this->assertSame( 100, $cover['dimRatio'] );
		$this->assertSame( 'rgba(0,0,0,0.25)', $cover['customOverlayColor'] );

		$overlay = array_values( array_filter( $this->find( $specs, 'core/group' ), fn( array $group ) => isset( $group['attributes']['style']['border']['radius'] ) ) );

		$this->assertCount( 1, $overlay );
		$this->assertSame( '6px', $overlay[0]['attributes']['style']['border']['radius'] );
		$this->assertSame( 'rgba(17,34,51,0.5)', $overlay[0]['attributes']['style']['color']['background'] );
		$this->assertSame( '30px', $overlay[0]['attributes']['style']['spacing']['padding']['top'] );
	}

	/**
	 * The blog module takes the meta font, the title level, the card shadow
	 * of older content and the border of full-width posts.
	 *
	 * @return void
	 */
	public function test_blog_settings(): void {
		$grid  = Converter::create()->convert_content( '[et_pb_blog fullwidth="off" header_level="h3" meta_text_color="#112233" meta_font_size="12px" use_dropshadow="on" _builder_version="3.0.50"][/et_pb_blog]' );
		$title = $this->find( $grid, 'core/post-title' )[0]['attributes'];
		$card  = $this->find( $this->find( $grid, 'core/post-template' ), 'core/group' )[0]['attributes'];

		$this->assertSame( 3, $title['level'] );
		$this->assertSame( '0 1px 5px rgba(0,0,0,.1)', $card['style']['shadow'] );

		$meta = array_values( array_filter( $this->find( $grid, 'core/group' ), fn( array $group ) => 'is-divi-post-meta' === ( $group['attributes']['className'] ?? '' ) ) )[0]['attributes'];

		$this->assertStringContainsString( '112233', wp_json_encode( $meta['style']['color']['text'] ) );

		$list = Converter::create()->convert_content( '[et_pb_blog border_width_all_fullwidth="2px" border_color_all_fullwidth="#112233" border_radii_fullwidth="on|4px|4px|4px|4px"][/et_pb_blog]' );
		$post = $this->find( $this->find( $list, 'core/post-template' ), 'core/group' )[0]['attributes'];

		$this->assertSame( '2px', $post['style']['border']['width'] );
		$this->assertSame( '4px', $post['style']['border']['radius']['topLeft'] );
	}

	/**
	 * An image with `show_bottom_space` off, or an older image with `sticky`
	 * on, has no bottom margin.
	 *
	 * @return void
	 */
	public function test_image_bottom_space(): void {
		$image  = Converter::create()->convert_content( '[et_pb_image src="https://example.com/a.jpg" show_bottom_space="off"][/et_pb_image]' )[0];
		$legacy = Converter::create()->convert_content( '[et_pb_image src="https://example.com/a.jpg" sticky="on" animation="off" _builder_version="3.0.50"][/et_pb_image]' )[0];
		$plain  = Converter::create()->convert_content( '[et_pb_image src="https://example.com/a.jpg"][/et_pb_image]' )[0];

		$this->assertSame( '0', $image['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertSame( '0', $legacy['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'spacing', $plain['attributes']['style'] ?? [] );
	}

	/**
	 * A toggle saved before Divi 3.0.87 takes its border from the older
	 * settings when `use_border_color` is on.
	 *
	 * @return void
	 */
	public function test_toggle_legacy_border(): void {
		$specs = Converter::create()->convert_content( '[et_pb_toggle title="Lorem" use_border_color="on" border_color="#112233" border_width="3px" _builder_version="3.0.50"]Ipsum[/et_pb_toggle]' );
		$json  = wp_json_encode( $specs );

		$this->assertStringContainsString( '"width":"3px"', $json );
		$this->assertStringContainsString( '112233', $json );
	}

	/**
	 * A text module with parallax gets a fixed background image, with
	 * Divi's CSS method and with its default method.
	 *
	 * @return void
	 */
	public function test_text_parallax(): void {
		foreach ( [ 'parallax_method="off"', '' ] as $method ) {
			$specs = Converter::create()->convert_content( '[et_pb_text background_image="https://example.com/bg.jpg" parallax="on" ' . $method . ']<p>Lorem</p>[/et_pb_text]' );

			$this->assertSame( 'fixed', $specs[0]['attributes']['style']['background']['backgroundAttachment'], $method );
		}
	}

	/**
	 * A Group's hover style goes in its custom CSS as an `&:hover` rule,
	 * which WordPress prints. A button keeps `style[':hover']`, which
	 * WordPress renders for buttons.
	 *
	 * @return void
	 */
	public function test_group_hover_renders_through_custom_css(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_text background_color="#223344" background_color__hover="#112233" background__hover_enabled="on|hover"]<p>Lorem</p>[/et_pb_text]' ) );
		$group     = parse_blocks( $markup )[0];

		$this->assertArrayNotHasKey( ':hover', $group['attrs']['style'] );
		$this->assertSame( '&:hover{background-color: #112233 !important;}', $group['attrs']['style']['css'] );
		$this->assertStringContainsString( 'has-custom-css', $markup );

		do_blocks( $markup );

		$printed = implode( "\n", (array) wp_styles()->get_data( 'wp-block-custom-css', 'after' ) );

		$this->assertMatchesRegularExpression( '/:root :where\(\.wp-custom-css-[0-9a-f]+:hover\)\{background-color: #112233 !important;\}/', $printed );

		$button = Converter::create()->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" custom_button="on" button_bg_color__hover="#112233" button_bg_color__hover_enabled="on|hover" _builder_version="4.9.11"][/et_pb_button]' );
		$markup = Converter::create()->serializer()->serialize( $button );

		$this->assertStringContainsString( '":hover"', $markup );
	}

	/**
	 * Custom CSS pieces keep the block's own declarations before the nested
	 * rules, as WordPress reads them.
	 *
	 * @return void
	 */
	public function test_custom_css_join_puts_own_declarations_first(): void {
		$this->assertSame( "--a: 1;\n--b: 2;\n&::before{content: \"\";}\n&:hover{color: red !important;}", \S3S\WP\DiviMigration\Styles\CustomCss::join( '&::before{content: "";}', '--a: 1;', '--b: 2; &:hover{color: red !important;}' ) );
	}

	/**
	 * A grid card takes the module's border, or Divi's 1px #d8d8d8 border.
	 * The Query block has no border.
	 *
	 * @return void
	 */
	public function test_blog_border_goes_on_each_grid_card(): void {
		$specs = Converter::create()->convert_content( '[et_pb_blog fullwidth="off" border_width_all="3px" border_color_all="#112233" border_radii="on|5px|5px|5px|5px"][/et_pb_blog]' );
		$card  = $this->find( $this->find( $specs, 'core/post-template' ), 'core/group' )[0]['attributes']['style'];
		$query = $this->find( $specs, 'core/query' )[0]['attributes'];

		$this->assertSame( '3px', $card['border']['width'] );
		$this->assertStringContainsString( '112233', wp_json_encode( $card['border']['color'] ) );
		$this->assertSame( '5px', $card['border']['radius']['topLeft'] );
		$this->assertArrayNotHasKey( 'border', $query['style'] ?? [] );

		$plain = $this->find( $this->find( Converter::create()->convert_content( '[et_pb_blog fullwidth="off"][/et_pb_blog]' ), 'core/post-template' ), 'core/group' )[0]['attributes']['style'];

		$this->assertSame( '1px', $plain['border']['width'] );
		$this->assertSame( 'solid', $plain['border']['style'] );

		$list = $this->find( $this->find( Converter::create()->convert_content( '[et_pb_blog border_width_all="3px"][/et_pb_blog]' ), 'core/post-template' ), 'core/group' )[0]['attributes'];

		$this->assertArrayNotHasKey( 'style', $list );
	}

	/**
	 * The buttons of a call to action, a slide and a full-width header take
	 * the dark layout class when their module is dark, which is Divi's
	 * default for these modules.
	 *
	 * @return void
	 */
	public function test_module_buttons_follow_the_dark_layout(): void {
		$dark  = [
			'cta'    => '[et_pb_cta title="Lorem" button_text="Ipsum" button_url="https://example.com/"]Dolor[/et_pb_cta]',
			'slide'  => '[et_pb_slider][et_pb_slide heading="Lorem" button_text="Ipsum" button_link="https://example.com/"]Dolor[/et_pb_slide][/et_pb_slider]',
			'header' => '[et_pb_fullwidth_header title="Lorem" button_one_text="Ipsum" button_one_url="https://example.com/"]Dolor[/et_pb_fullwidth_header]',
		];
		$light = [
			'cta'    => '[et_pb_cta title="Lorem" button_text="Ipsum" button_url="https://example.com/" background_layout="light"]Dolor[/et_pb_cta]',
			'slide'  => '[et_pb_slider background_layout="light"][et_pb_slide heading="Lorem" button_text="Ipsum" button_link="https://example.com/"]Dolor[/et_pb_slide][/et_pb_slider]',
			'header' => '[et_pb_fullwidth_header title="Lorem" button_one_text="Ipsum" button_one_url="https://example.com/" background_layout="light"]Dolor[/et_pb_fullwidth_header]',
		];
		$map   = Map::from_array( [ 'targets' => [ 'carousel' => 'core-cover' ] ] );

		foreach ( $dark as $label => $content ) {
			$button = $this->find( Converter::create( $map )->convert_content( $content ), 'core/button' )[0]['attributes'];

			$this->assertStringContainsString( 'has-divi-dark-layout', $button['className'] ?? '', $label );
		}

		foreach ( $light as $label => $content ) {
			$button = $this->find( Converter::create( $map )->convert_content( $content ), 'core/button' )[0]['attributes'];

			$this->assertStringNotContainsString( 'has-divi-dark-layout', $button['className'] ?? '', $label );
		}
	}

	/**
	 * A heading with its own class in the text keeps that class and gets the
	 * text shadow class.
	 *
	 * @return void
	 */
	public function test_heading_keeps_its_class_and_the_shadow_class(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_text header_2_text_shadow_style="preset1"]<h2 class="lorem-ipsum">Lorem</h2><p>Ipsum</p>[/et_pb_text]' ) );
		$heading   = parse_blocks( $markup )[0]['innerBlocks'][0];

		$this->assertSame( 'core/heading', $heading['blockName'] );
		$this->assertStringContainsString( 'lorem-ipsum', $heading['attrs']['className'] );
		$this->assertStringContainsString( 'has-divi-text-shadow-preset1', $heading['attrs']['className'] );
	}

	/**
	 * A module's own custom CSS goes in its block's custom CSS: the main
	 * element declarations first, then the `::before` and `::after` rules.
	 * A button module's custom CSS goes on the Button block. A text shadow
	 * on the same block keeps its declarations before the nested rules.
	 *
	 * @return void
	 */
	public function test_module_custom_css(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_text custom_css_main_element="color: #112233;||margin: 0;" custom_css_before="content: \'\';" text_text_shadow_style="preset1" text_text_shadow_color="#223344"]<p>Lorem</p>[/et_pb_text]' );

		$this->assertSame( "--divi-text-shadow-color: #223344;\ncolor: #112233;\nmargin: 0;\n&::before {\ncontent: '';\n}", $specs[0]['attributes']['style']['css'] );
		$this->assertSame( [], $this->notes( $converter, 'et_pb_text' ) );

		$button = $this->find( Converter::create()->convert_content( '[et_pb_button button_text="Lorem" button_url="https://example.com/" custom_css_after="display: none;"][/et_pb_button]' ), 'core/button' )[0];

		$this->assertSame( "&::after {\ndisplay: none;\n}", $button['attributes']['style']['css'] );
	}

	/**
	 * The image at the top edge of a post with rounded corners has the same
	 * top corners, less the width of the border. In a grid, the image leaves
	 * the border of a rounded card in view.
	 *
	 * @return void
	 */
	public function test_blog_image_follows_the_corners_of_its_post(): void {
		$image = fn( string $settings ) => $this->find( Converter::create()->convert_content( '[et_pb_blog ' . $settings . '][/et_pb_blog]' ), 'core/post-featured-image' )[0]['attributes']['style'];

		$this->assertSame(
			[
				'topLeft'  => '5px',
				'topRight' => '8px',
			],
			$image( 'fullwidth="off" border_radii="off|6px|9px|3px|3px"' )['border']['radius']
		);
		$this->assertSame(
			[
				'top'    => '-19px',
				'right'  => '-19px',
				'bottom' => '30px',
				'left'   => '-19px',
			],
			$image( 'fullwidth="off" border_radii="off|0px|0px|6px|6px"' )['spacing']['margin']
		);
		$this->assertSame( '3px', $image( 'fullwidth="off" border_width_all="3px" border_radii="on|6px|6px|6px|6px"' )['border']['radius']['topLeft'] );
		$this->assertSame( '4px', $image( 'border_width_all_fullwidth="2px" border_radii_fullwidth="on|6px|6px|6px|6px"' )['border']['radius']['topLeft'] );
		$this->assertSame( 'calc(1em - 2px)', $image( 'border_width_all_fullwidth="2px" border_radii_fullwidth="on|1em|1em|1em|1em"' )['border']['radius']['topLeft'] );
		$this->assertArrayNotHasKey( 'border', $image( 'fullwidth="off"' ) );
		$this->assertSame( '-19px', $image( 'fullwidth="off" border_radii="on|0px|0px|0px|0px"' )['spacing']['margin']['top'] );
		$this->assertSame( '-20px', $image( 'fullwidth="off" border_radii="on||||"' )['spacing']['margin']['top'] );
		$this->assertArrayNotHasKey( 'border', $image( 'fullwidth="off" border_radii="on||||"' ) );
	}

	/**
	 * A padding or margin side without a phone value takes the tablet value,
	 * as the tablet styles of Divi also apply on phones. A side without a
	 * tablet value keeps the desktop value.
	 *
	 * @return void
	 */
	public function test_phone_spacing_follows_the_tablet_per_side(): void {
		foreach ( [ 'padding', 'margin' ] as $property ) {
			$settings = sprintf( 'custom_%1$s="10px|5px||" custom_%1$s_tablet="40px||30px|" custom_%1$s_phone="|||20px" custom_%1$s_last_edited="on|phone"', $property );
			$style    = Converter::create()->convert_content( '[et_pb_text ' . $settings . ']<p>Lorem</p>[/et_pb_text]' )[0]['attributes']['style'];

			$this->assertSame(
				[
					'top'   => '10px',
					'right' => '5px',
				],
				$style['spacing'][ $property ]
			);
			$this->assertSame(
				[
					'top'    => '40px',
					'bottom' => '30px',
				],
				$style['@tablet']['spacing'][ $property ]
			);
			$this->assertSame(
				[
					'top'    => '40px',
					'bottom' => '30px',
					'left'   => '20px',
				],
				$style['@mobile']['spacing'][ $property ]
			);
		}
	}

	/**
	 * A phone value that equals the desktop value needs no phone style,
	 * because tablet styles do not apply on phones. Stored tablet values do not apply when the responsive
	 * setting is off.
	 *
	 * @return void
	 */
	public function test_phone_spacing_edge_values(): void {
		$style = fn( string $settings ) => Converter::create()->convert_content( '[et_pb_text ' . $settings . ']<p>Lorem</p>[/et_pb_text]' )[0]['attributes']['style'];
		$equal = $style( 'custom_padding="10px|||" custom_padding_tablet="40px|||" custom_padding_phone="10px|||" custom_padding_last_edited="on|phone"' );
		$zero  = $style( 'custom_padding="10px|||" custom_padding_tablet="0px|||" custom_padding_phone="|||20px" custom_padding_last_edited="on|phone"' );
		$off   = $style( 'custom_padding="10px|||" custom_padding_tablet="40px|||" custom_padding_phone="|||20px" custom_padding_last_edited="off|desktop"' );

		$this->assertSame( '40px', $equal['@tablet']['spacing']['padding']['top'] );
		$this->assertArrayNotHasKey( '@mobile', $equal );
		$this->assertSame( '0px', $zero['@mobile']['spacing']['padding']['top'] );
		$this->assertArrayNotHasKey( '@tablet', $off );
		$this->assertArrayNotHasKey( '@mobile', $off );
	}
}
