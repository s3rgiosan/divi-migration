<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Rules\FullwidthHeader;
use WP_UnitTestCase;

/**
 * Tests the full-width header rule: the Cover or Group, the container, the
 * header content, the buttons, the header image and the background.
 */
class FullwidthHeaderRuleTest extends WP_UnitTestCase {

	/**
	 * Converts Divi content into block specs.
	 *
	 * @param string $content Divi content.
	 * @return array[]
	 */
	private function specs( string $content ): array {
		return Converter::create()->convert_content( $content );
	}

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
	 * Returns a color the way a rule writes it, as a preset reference when
	 * the theme's palette holds it.
	 *
	 * @param string $color CSS color.
	 * @return string
	 */
	private function color( string $color ): string {
		return Converter::create()->presets->color( $color );
	}

	/**
	 * A typical header becomes a full-width Group with Divi's accent color,
	 * padding and white text, a container of Divi's width and the content on
	 * the left: an h1 title, the subtitle and the text.
	 *
	 * @return void
	 */
	public function test_typical_header(): void {
		$specs = $this->specs( '[et_pb_fullwidth_header title="Lorem ipsum" subhead="Dolor sit"]<p>Amet consectetur.</p>[/et_pb_fullwidth_header]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'full', $specs[0]['attributes']['align'] );

		$style = $specs[0]['attributes']['style'];

		$this->assertSame( $this->color( '#7ebec5' ), $style['color']['background'] );
		$this->assertSame( $this->color( '#ffffff' ), $style['color']['text'] );
		$this->assertSame(
			[
				'top'    => '50px',
				'right'  => '0px',
				'bottom' => '50px',
				'left'   => '0px',
			],
			$style['spacing']['padding']
		);

		$container = $specs[0]['innerBlocks'][0];

		$this->assertSame(
			[
				'type'        => 'constrained',
				'contentSize' => 'min(80%, 1080px)',
			],
			$container['attributes']['layout']
		);

		$content = $container['innerBlocks'][0];

		$this->assertSame( [ 'type' => 'default' ], $content['attributes']['layout'] );
		$this->assertSame( '0px', $content['attributes']['style']['spacing']['padding']['left'] );
		$this->assertSame( '10px', $content['attributes']['style']['spacing']['padding']['right'] );

		$heading = $this->find( $specs, 'core/heading' );

		$this->assertSame( 1, $heading[0]['attributes']['level'] );
		$this->assertSame( 'Lorem ipsum', $heading[0]['attributes']['content'] );
		$this->assertSame( 'left', $heading[0]['attributes']['style']['typography']['textAlign'] );

		$subhead = $this->find( $specs, 'core/paragraph' );

		$this->assertSame( 'Dolor sit', $subhead[0]['attributes']['content'] );
		$this->assertStringContainsString( 'Amet consectetur.', $content['innerBlocks'][2]['raw'] );
	}

	/**
	 * A minimal header keeps its background and padding, with no content.
	 *
	 * @return void
	 */
	public function test_minimal_header(): void {
		$specs = $this->specs( '[et_pb_fullwidth_header][/et_pb_fullwidth_header]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( [], $specs[0]['innerBlocks'] );
		$this->assertSame( $this->color( '#7ebec5' ), $specs[0]['attributes']['style']['color']['background'] );
	}

	/**
	 * A header with most of its settings: title level and typography,
	 * colors, right-aligned text with a logo and a header image, content
	 * width, vertical alignment, its own width, and module attributes.
	 *
	 * @return void
	 */
	public function test_header_with_all_options(): void {
		$content = '[et_pb_fullwidth_header admin_label="Lorem header" module_id="lorem" module_class="ipsum" title="Lorem" subhead="Ipsum" title_level="h2"'
			. ' text_orientation="right" title_font="Lorem Sans|700|||||||" title_font_size="48px" title_font_size_tablet="36px" title_font_size_last_edited="on|tablet"'
			. ' title_text_color="#112233" subhead_text_color="#223344" content_font_size="18px" content_text_color="#334455" background_layout="light"'
			. ' background_color="#445566" logo_image_url="https://example.org/logo.png" logo_alt_text="Logo alt" logo_title="Logo title"'
			. ' header_image_url="https://example.org/header.jpg" image_alt_text="Header alt" image_title="Header title"'
			. ' content_orientation="bottom" image_orientation="center" content_max_width="600px" max_width="900px"'
			. ' custom_padding="10px||20px|" button_one_text="One" button_one_url="https://example.org/one"]<p>Dolor</p>[/et_pb_fullwidth_header]';

		$specs = $this->specs( $content );

		// A header with its own width sits in a full-width wrapper of that width.
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'full', $specs[0]['attributes']['align'] );
		$this->assertSame( '900px', $specs[0]['attributes']['layout']['contentSize'] );

		$header = $specs[0]['innerBlocks'][0];

		$this->assertArrayNotHasKey( 'align', $header['attributes'] );
		$this->assertSame( 'lorem', $header['attributes']['anchor'] );
		$this->assertSame( 'ipsum', $header['attributes']['className'] );
		$this->assertSame( 'Lorem header', $header['attributes']['metadata']['name'] );
		$this->assertSame( '#445566', $header['attributes']['style']['color']['background'] );
		$this->assertArrayNotHasKey( 'text', $header['attributes']['style']['color'] );
		$this->assertSame(
			[
				'top'    => '10px',
				'right'  => '0px',
				'bottom' => '20px',
				'left'   => '0px',
			],
			$header['attributes']['style']['spacing']['padding']
		);

		// Right-aligned text shows the image first side by side: the row reverses, and the content comes first when the columns stack.
		$row     = $this->find( $specs, 'core/columns' )[0];
		$columns = $row['innerBlocks'];

		$this->assertSame( 'flex-direction: row-reverse;', $row['attributes']['style']['css'] );
		$this->assertSame( FullwidthHeader::COLUMNS_CLASS, $row['attributes']['className'] );
		$this->assertSame( 'core/image', $columns[1]['innerBlocks'][0]['name'] );
		$this->assertSame( 'https://example.org/header.jpg', $columns[1]['innerBlocks'][0]['attributes']['url'] );
		$this->assertSame( 'Header alt', $columns[1]['innerBlocks'][0]['attributes']['alt'] );
		$this->assertSame( 'Header title', $columns[1]['innerBlocks'][0]['attributes']['title'] );
		$this->assertSame( 'center', $columns[1]['attributes']['verticalAlignment'] );
		$this->assertSame( 'bottom', $columns[0]['attributes']['verticalAlignment'] );

		// The content width goes on a Group around the content, so the width includes the content padding.
		$sized = $columns[0]['innerBlocks'][0];
		$text  = $sized['innerBlocks'][0];

		$this->assertSame(
			[
				'type'           => 'constrained',
				'contentSize'    => '600px',
				'justifyContent' => 'right',
			],
			$sized['attributes']['layout']
		);
		$this->assertSame( [ 'type' => 'default' ], $text['attributes']['layout'] );
		$this->assertSame( '0px', $text['attributes']['style']['spacing']['padding']['right'] );

		// A right-aligned logo sits in a flex Group.
		$this->assertSame( 'right', $text['innerBlocks'][0]['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'Logo alt', $text['innerBlocks'][0]['innerBlocks'][0]['attributes']['alt'] );
		$this->assertSame( 'Logo title', $text['innerBlocks'][0]['innerBlocks'][0]['attributes']['title'] );

		$heading = $this->find( $specs, 'core/heading' )[0]['attributes'];

		$this->assertSame( 2, $heading['level'] );
		$this->assertSame( 'right', $heading['style']['typography']['textAlign'] );
		$this->assertSame( '700', $heading['style']['typography']['fontWeight'] );
		$this->assertSame( '48px', $heading['style']['typography']['fontSize'] );
		$this->assertSame( '36px', $heading['style']['@tablet']['typography']['fontSize'] );
		$this->assertSame( '#112233', $heading['style']['color']['text'] );

		$this->assertSame( '#223344', $text['innerBlocks'][2]['attributes']['style']['color']['text'] );

		$body = $text['innerBlocks'][3];

		$this->assertSame( 'core/group', $body['name'] );
		$this->assertSame( '18px', $body['attributes']['style']['typography']['fontSize'] );
		$this->assertSame( '#334455', $body['attributes']['style']['color']['text'] );

		$this->assertSame( 'right', $this->find( $specs, 'core/buttons' )[0]['attributes']['layout']['justifyContent'] );
	}

	/**
	 * A background image makes a Cover with the image, its focal point and
	 * no dimming. The Cover gets a height of 1px, so the content sets it.
	 * Without an image, the header is a Group with its background color or
	 * gradient. An overlay color over a gradient that overlays the image is
	 * a layer of the Cover gradient.
	 *
	 * @return void
	 */
	public function test_background_image_and_color(): void {
		$image = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_image="https://example.org/bg.jpg" background_position="top_center" background_color="#445566"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'core/cover', $image['name'] );
		$this->assertSame( 'https://example.org/bg.jpg', $image['attributes']['url'] );
		$this->assertSame( 0, $image['attributes']['dimRatio'] );
		$this->assertSame(
			[
				'x' => 0.5,
				'y' => 0,
			],
			$image['attributes']['focalPoint']
		);
		$this->assertSame( 1, $image['attributes']['minHeight'] );
		$this->assertSame( 'px', $image['attributes']['minHeightUnit'] );
		$this->assertArrayNotHasKey( 'customOverlayColor', $image['attributes'] );

		$overlay = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_image="https://example.org/bg.jpg" background_overlay_color="rgba(0,0,0,0.4)"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'rgba(0,0,0,0.4)', $overlay['attributes']['customOverlayColor'] );
		$this->assertSame( 100, $overlay['attributes']['dimRatio'] );

		$gradient = '[et_pb_fullwidth_header title="Lorem" use_background_color_gradient="on" background_color_gradient_start="#112233" background_color_gradient_end="rgba(0,0,0,0.5)" background_color_gradient_direction="90deg" background_color_gradient_end_position="80"%s][/et_pb_fullwidth_header]';
		$expected = 'linear-gradient(90deg,#112233 0%,rgba(0,0,0,0.5) 80%)';

		$over_image = $this->specs( sprintf( $gradient, ' background_image="https://example.org/bg.jpg" background_color_gradient_overlays_image="on"' ) )[0];

		$this->assertSame( $expected, $over_image['attributes']['customGradient'] );
		$this->assertSame( 100, $over_image['attributes']['dimRatio'] );

		$layered = $this->specs( sprintf( $gradient, ' background_image="https://example.org/bg.jpg" background_color_gradient_overlays_image="on" background_overlay_color="rgba(0,0,0,0.4)"' ) )[0];

		$this->assertSame( 'linear-gradient(rgba(0,0,0,0.4),rgba(0,0,0,0.4)),' . $expected, $layered['attributes']['customGradient'] );
		$this->assertSame( 100, $layered['attributes']['dimRatio'] );
		$this->assertArrayNotHasKey( 'customOverlayColor', $layered['attributes'] );

		$under_image = $this->specs( sprintf( $gradient, ' background_image="https://example.org/bg.jpg"' ) )[0];

		$this->assertArrayNotHasKey( 'customGradient', $under_image['attributes'] );

		$group_gradient = $this->specs( sprintf( $gradient, '' ) )[0];

		$this->assertSame( 'core/group', $group_gradient['name'] );
		$this->assertSame( $expected, $group_gradient['attributes']['style']['color']['gradient'] );
		$this->assertArrayNotHasKey( 'background', $group_gradient['attributes']['style']['color'] );

		$radial = $this->specs( '[et_pb_fullwidth_header use_background_color_gradient="on" background_color_gradient_type="radial" background_color_gradient_direction_radial="top left"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'radial-gradient(circle at top left,#2b87da 0%,#29c4a9 100%)', $radial['attributes']['style']['color']['gradient'] );

		$color = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_color="#445566"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'core/group', $color['name'] );
		$this->assertSame( '#445566', $color['attributes']['style']['color']['background'] );

		$off = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_enable_color="off"][/et_pb_fullwidth_header]' )[0];

		$this->assertArrayNotHasKey( 'background', $off['attributes']['style']['color'] );
	}

	/**
	 * A background video makes a Cover with the video: the MP4 file, or the
	 * WebM file when there is no MP4 file. Parallax applies to a background
	 * image with either parallax method.
	 *
	 * @return void
	 */
	public function test_background_video_and_parallax(): void {
		$mp4 = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_video_mp4="https://example.org/lorem.mp4" background_video_webm="https://example.org/lorem.webm"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'core/cover', $mp4['name'] );
		$this->assertSame( 'video', $mp4['attributes']['backgroundType'] );
		$this->assertSame( 'https://example.org/lorem.mp4', $mp4['attributes']['url'] );
		$this->assertSame( 'Lorem', $this->find( [ $mp4 ], 'core/heading' )[0]['attributes']['content'] );

		$webm = $this->specs( '[et_pb_fullwidth_header title="Lorem" background_video_webm="https://example.org/lorem.webm"][/et_pb_fullwidth_header]' )[0];

		$this->assertSame( 'core/cover', $webm['name'] );
		$this->assertSame( 'https://example.org/lorem.webm', $webm['attributes']['url'] );

		foreach ( [ 'on', 'off' ] as $method ) {
			$parallax = $this->specs( sprintf( '[et_pb_fullwidth_header title="Lorem" background_image="https://example.org/bg.jpg" parallax="on" parallax_method="%s"][/et_pb_fullwidth_header]', $method ) )[0];

			$this->assertTrue( $parallax['attributes']['hasParallax'], $method );
		}
	}

	/**
	 * Left-aligned text with a header image makes two columns: the content
	 * first, then the image, each with its own vertical alignment.
	 *
	 * @return void
	 */
	public function test_left_text_with_image(): void {
		$specs   = $this->specs( '[et_pb_fullwidth_header title="Lorem" subhead="Ipsum" text_orientation="left" content_orientation="bottom" image_orientation="center" header_image_url="https://example.org/header.jpg"]<p>Dolor</p>[/et_pb_fullwidth_header]' );
		$columns = $this->find( $specs, 'core/columns' );

		$this->assertCount( 1, $columns );

		[ $text, $image ] = $columns[0]['innerBlocks'];

		$this->assertCount( 2, $columns[0]['innerBlocks'] );
		$this->assertSame( 'bottom', $text['attributes']['verticalAlignment'] );
		$this->assertSame( 'center', $image['attributes']['verticalAlignment'] );

		// The content column holds the header text and no image.
		$this->assertSame( 'Lorem', $this->find( [ $text ], 'core/heading' )[0]['attributes']['content'] );
		$this->assertSame( 'Ipsum', $this->find( [ $text ], 'core/paragraph' )[0]['attributes']['content'] );
		$this->assertSame( [], $this->find( [ $text ], 'core/image' ) );

		// The image column holds the header image only.
		$this->assertCount( 1, $image['innerBlocks'] );
		$this->assertSame( 'core/image', $image['innerBlocks'][0]['name'] );
		$this->assertSame( 'https://example.org/header.jpg', $image['innerBlocks'][0]['attributes']['url'] );
		$this->assertSame( 'left', $this->find( $specs, 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );
	}

	/**
	 * The two buttons share one Buttons block, aligned with the text, with
	 * Divi's space above and between them. Each button keeps its own
	 * custom styles.
	 *
	 * @return void
	 */
	public function test_two_buttons(): void {
		$specs = $this->specs( '[et_pb_fullwidth_header text_orientation="center" button_one_text="One" button_one_url="https://example.org/one" custom_button_one="on" button_one_bg_color="#112233" button_two_text="Two" button_two_url="/two/" button_two_bg_color="#223344"][/et_pb_fullwidth_header]' );

		$buttons = $this->find( $specs, 'core/buttons' );

		$this->assertCount( 1, $buttons );
		$this->assertSame( 'center', $buttons[0]['attributes']['layout']['justifyContent'] );
		$this->assertSame( '15px', $buttons[0]['attributes']['style']['spacing']['blockGap'] );
		$this->assertSame( '20px', $buttons[0]['attributes']['style']['spacing']['margin']['top'] );

		[ $one, $two ] = $buttons[0]['innerBlocks'];

		$this->assertSame( 'One', $one['attributes']['text'] );
		$this->assertSame( 'https://example.org/one', $one['attributes']['url'] );
		$this->assertSame( '#112233', $one['attributes']['style']['color']['background'] );
		$this->assertSame( 'Two', $two['attributes']['text'] );
		$this->assertSame( '/two/', $two['attributes']['url'] );

		// The second button's styles apply only with its custom styles on.
		$this->assertArrayNotHasKey( 'style', $two['attributes'] );
	}

	/**
	 * A fullscreen header is a Cover of the viewport height without padding,
	 * with its content at the bottom when Divi says so. Without an image,
	 * the Cover takes the header's color.
	 *
	 * @return void
	 */
	public function test_fullscreen_header(): void {
		$specs = $this->specs( '[et_pb_fullwidth_header title="Lorem" header_fullscreen="on" content_orientation="bottom" background_color="#445566"][/et_pb_fullwidth_header]' );

		$cover = $specs[0];

		$this->assertSame( 'core/cover', $cover['name'] );
		$this->assertSame( 100, $cover['attributes']['minHeight'] );
		$this->assertSame( 'vh', $cover['attributes']['minHeightUnit'] );
		$this->assertSame( 'bottom center', $cover['attributes']['contentPosition'] );
		$this->assertSame( '#445566', $cover['attributes']['customOverlayColor'] );
		$this->assertSame( 100, $cover['attributes']['dimRatio'] );
		$this->assertSame( '0px', $cover['attributes']['style']['spacing']['padding']['top'] );
		$this->assertSame( '80%', $cover['innerBlocks'][0]['attributes']['layout']['contentSize'] );
	}

	/**
	 * Centered text puts the header image below the content, which is 80% of
	 * the container wide and at most 800px, padding included: a constrained
	 * Group holds the content Group, whose blocks fill it. Divi's `justified`
	 * becomes `center`.
	 *
	 * @return void
	 */
	public function test_centered_header_with_image(): void {
		$specs = $this->specs( '[et_pb_fullwidth_header title="Lorem" text_orientation="justified" header_image_url="https://example.org/header.jpg" logo_image_url="https://example.org/logo.png"][/et_pb_fullwidth_header]' );

		$inner = $specs[0]['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( [], $this->find( $specs, 'core/columns' ) );
		$this->assertSame( 'core/group', $inner[0]['name'] );
		$this->assertSame( 'min(80%, 800px)', $inner[0]['attributes']['layout']['contentSize'] );
		$this->assertSame( 'center', $inner[0]['attributes']['layout']['justifyContent'] );

		$content = $inner[0]['innerBlocks'][0];

		$this->assertSame( [ 'type' => 'default' ], $content['attributes']['layout'] );
		$this->assertSame( '20px', $content['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame( '10px', $content['attributes']['style']['spacing']['padding']['left'] );
		$this->assertSame( 'center', $content['innerBlocks'][0]['attributes']['align'] );
		$this->assertSame( 'core/image', $inner[1]['name'] );
		$this->assertSame( 'center', $inner[1]['attributes']['align'] );
		$this->assertSame( 'center', $this->find( $specs, 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );
	}

	/**
	 * Content saved before Divi 3.0.84 keeps its old font colors, which Divi
	 * copies into the text colors. Later content ignores them.
	 *
	 * @return void
	 */
	public function test_old_font_colors(): void {
		$old = $this->specs( '[et_pb_fullwidth_header _builder_version="3.0.50" title="Lorem" title_font_color="#112233"][/et_pb_fullwidth_header]' );
		$new = $this->specs( '[et_pb_fullwidth_header _builder_version="4.9.11" title="Lorem" title_font_color="#112233"][/et_pb_fullwidth_header]' );

		$this->assertSame( '#112233', $this->find( $old, 'core/heading' )[0]['attributes']['style']['color']['text'] );
		$this->assertArrayNotHasKey( 'color', $this->find( $new, 'core/heading' )[0]['attributes']['style'] );
	}

	/**
	 * The scroll down icon is not converted, and the report says so.
	 *
	 * @return void
	 */
	public function test_scroll_down_icon_is_noted(): void {
		$converter = Converter::create();
		$converter->convert_content( '[et_pb_fullwidth_header title="Lorem" header_scroll_down="on"][/et_pb_fullwidth_header]' );

		$this->assertSame( 1, $converter->report()['et_pb_fullwidth_header']['not converted: scroll down icon'] );
	}

	/**
	 * The header serializes into Cover and Group markup.
	 *
	 * @return void
	 */
	public function test_header_markup(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_fullwidth_header title="Lorem" background_image="https://example.org/bg.jpg" button_one_text="One" button_one_url="#one"][/et_pb_fullwidth_header]' ) );

		$this->assertStringStartsWith( '<!-- wp:cover ', $markup );
		$this->assertStringContainsString( 'style="color:#ffffff;padding-top:50px;padding-right:0px;padding-bottom:50px;padding-left:0px;min-height:1px"', $markup );
		$this->assertStringContainsString( '<img class="wp-block-cover__image-background size-full" alt="" src="https://example.org/bg.jpg" data-object-fit="cover"/>', $markup );
		$this->assertStringContainsString( '<h1 class="wp-block-heading has-text-align-left">Lorem</h1>', $markup );
		$this->assertStringContainsString( '<a class="wp-block-button__link wp-element-button" href="#one">One</a>', $markup );
	}
}
