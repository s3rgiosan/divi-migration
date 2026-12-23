<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the person rule: the image beside or above the text, the name, the
 * position, the text and the social links.
 */
class TeamMemberRuleTest extends WP_UnitTestCase {

	/**
	 * A person module with an image, a position, text and every social link.
	 */
	const MEMBER = '[et_pb_team_member name="Jane Roe" position="Lorem ipsum" image_url="https://example.org/portrait.jpg" facebook_url="https://facebook.com/example" twitter_url="https://twitter.com/example" google_url="https://plus.google.com/example" linkedin_url="https://www.linkedin.com/in/example"]<p>Dolor sit amet.</p>[/et_pb_team_member]';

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
	 * Wraps a module in the first column of a row, followed by an empty
	 * column that fills the row.
	 *
	 * @param string $module Module shortcode.
	 * @param string $type   Column type, such as `1_3`.
	 * @param string $other  Type of the second column, such as `2_3`.
	 * @return string
	 */
	private function in_column( string $module, string $type, string $other ): string {
		return sprintf( '[et_pb_section][et_pb_row][et_pb_column type="%s"]%s[/et_pb_column][et_pb_column type="%s"][/et_pb_column][/et_pb_row][/et_pb_section]', $type, $module, $other );
	}

	/**
	 * Returns the module's blocks in the first column of the converted row.
	 *
	 * @param string $module Module shortcode.
	 * @param string $type   Column type, such as `1_3`.
	 * @param string $other  Type of the second column, such as `2_3`.
	 * @return array[]
	 */
	private function column_blocks( string $module, string $type, string $other ): array {
		return $this->find( $this->specs( $this->in_column( $module, $type, $other ) ), 'core/column' )[0]['innerBlocks'];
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
	 * In a two-thirds column, and outside a column, the image sits left of
	 * the text in a 320px column. The image takes the name as its
	 * alternative text, and the text holds the name, the position, the text
	 * and the social links.
	 *
	 * @return void
	 */
	public function test_image_beside_the_text_in_a_wide_column(): void {
		$this->assertSame( 'core/columns', $this->specs( self::MEMBER )[0]['innerBlocks'][0]['name'] );

		$columns = $this->find( $this->column_blocks( self::MEMBER, '2_3', '1_3' ), 'core/columns' );

		$this->assertCount( 1, $columns );
		$this->assertSame(
			[
				'top'  => '12px',
				'left' => '30px',
			],
			$columns[0]['attributes']['style']['spacing']['blockGap']
		);

		[ $image_column, $text_column ] = $columns[0]['innerBlocks'];

		$this->assertSame( '320px', $image_column['attributes']['width'] );

		$image = $image_column['innerBlocks'][0];

		$this->assertSame( 'core/image', $image['name'] );
		$this->assertSame( 'https://example.org/portrait.jpg', $image['attributes']['url'] );
		$this->assertSame( 'Jane Roe', $image['attributes']['alt'] );

		$text = $text_column['innerBlocks'][0];

		$this->assertSame( 'is-style-text', $text['attributes']['className'] );
		$this->assertSame( 'core/heading', $text['innerBlocks'][0]['name'] );
		$this->assertSame( 4, $text['innerBlocks'][0]['attributes']['level'] );
		$this->assertSame( 'Jane Roe', $text['innerBlocks'][0]['attributes']['content'] );

		$position = $text['innerBlocks'][1]['attributes'];

		$this->assertSame( 'Lorem ipsum', $position['content'] );
		$this->assertSame( $this->color( '#aaaaaa' ), $position['style']['color']['text'] );
		$this->assertSame( '7px', $position['style']['spacing']['padding']['bottom'] );
		$this->assertStringContainsString( 'Dolor sit amet.', $text['innerBlocks'][2]['raw'] );
		$this->assertSame( 'core/social-links', $text['innerBlocks'][3]['name'] );
	}

	/**
	 * In a narrower column, the image sits above the text, with Divi's space
	 * below it. An image whose width is not known is 320px wide.
	 *
	 * @return void
	 */
	public function test_image_above_the_text_in_a_narrow_column(): void {
		$blocks = $this->column_blocks( self::MEMBER, '1_3', '2_3' );

		$this->assertSame( [], $this->find( $blocks, 'core/columns' ) );

		$group = $blocks[0];

		$this->assertSame( 'core/image', $group['innerBlocks'][0]['name'] );
		$this->assertSame( 'center', $group['innerBlocks'][0]['attributes']['align'] );
		$this->assertSame( '12px', $group['innerBlocks'][0]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertSame( '320px', $group['innerBlocks'][0]['attributes']['width'] );
		$this->assertSame( 'is-style-text', $group['innerBlocks'][1]['attributes']['className'] );
	}

	/**
	 * A full-width column alone in an inner row keeps the image above the
	 * text when a narrow column holds the row, as Divi does. A column alone
	 * in its row puts the image beside the text.
	 *
	 * @return void
	 */
	public function test_image_above_the_text_in_a_column_alone_in_a_narrow_column(): void {
		$inner  = '[et_pb_row_inner][et_pb_column_inner type="4_4"]' . self::MEMBER . '[/et_pb_column_inner][/et_pb_row_inner]';
		$nested = $this->column_blocks( $inner, '1_2', '1_2' );
		$alone  = $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]' . self::MEMBER . '[/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertSame( [], $this->find( $nested, 'core/columns' ) );
		$this->assertNotSame( [], $this->find( $alone, 'core/columns' ) );
	}

	/**
	 * A module with an image and no text holds the image only, 320px wide,
	 * without columns or space below the image.
	 *
	 * @return void
	 */
	public function test_image_without_text(): void {
		$specs = $this->specs( '[et_pb_team_member image_url="https://example.org/portrait.jpg"][/et_pb_team_member]' );

		$this->assertSame( [], $this->find( $specs, 'core/columns' ) );
		$this->assertCount( 1, $specs[0]['innerBlocks'] );

		$image = $specs[0]['innerBlocks'][0];

		$this->assertSame( 'core/image', $image['name'] );
		$this->assertSame( '320px', $image['attributes']['width'] );
		$this->assertArrayNotHasKey( 'style', $image['attributes'] );
	}

	/**
	 * The image column takes the width of a media library image narrower
	 * than 320px, and a wider image is 320px wide.
	 *
	 * @return void
	 */
	public function test_image_width_follows_the_attachment(): void {
		$sizes = [
			'2020/01/narrow.jpg' => 200,
			'2020/01/wide.jpg'   => 900,
		];

		$widths = [];

		foreach ( $sizes as $file => $width ) {
			$id = self::factory()->attachment->create(
				[
					'post_mime_type' => 'image/jpeg',
					'file'           => $file,
				]
			);

			wp_update_attachment_metadata(
				$id,
				[
					'width'  => $width,
					'height' => $width,
					'file'   => $file,
				]
			);

			$url    = wp_get_upload_dir()['baseurl'] . '/' . $file;
			$module = sprintf( '[et_pb_team_member name="Jane Roe" image_url="%s"][/et_pb_team_member]', $url );

			$beside = $this->find( $this->specs( $module ), 'core/column' )[0];
			$above  = $this->find( $this->column_blocks( $module, '1_2', '1_2' ), 'core/image' )[0];

			$widths[] = [ $beside['attributes']['width'], $above['attributes']['width'] ?? '', $above['attributes']['id'] === $id ];
		}

		$this->assertSame(
			[
				[ '200px', '', true ],
				[ '320px', '320px', true ],
			],
			$widths
		);
	}

	/**
	 * A module without an image or social links is a Group with the text
	 * only.
	 *
	 * @return void
	 */
	public function test_without_image_and_social_links(): void {
		$specs = $this->specs( '[et_pb_team_member name="Jane Roe" position="Lorem ipsum"]<p>Dolor.</p>[/et_pb_team_member]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( [], $this->find( $specs, 'core/columns' ) );
		$this->assertSame( [], $this->find( $specs, 'core/image' ) );
		$this->assertSame( [], $this->find( $specs, 'core/social-links' ) );
		$this->assertSame( 'is-style-text', $specs[0]['innerBlocks'][0]['attributes']['className'] );
	}

	/**
	 * The social links become logos-only Social Icons in Divi's gray, at
	 * the small size, with Divi's spacing. Google+ has no Social Icon, so
	 * the report notes it.
	 *
	 * @return void
	 */
	public function test_social_links(): void {
		$converter = Converter::create();
		$links     = $this->find( $converter->convert_content( self::MEMBER ), 'core/social-links' )[0];

		$this->assertSame( 'is-style-logos-only', $links['attributes']['className'] );
		$this->assertSame( 'has-small-icon-size', $links['attributes']['size'] );
		$this->assertSame( '#b2b2b2', $links['attributes']['iconColorValue'] );
		$this->assertSame( '15px', $links['attributes']['style']['spacing']['blockGap']['left'] );
		$this->assertSame( '20px', $links['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame(
			[
				[ 'https://facebook.com/example', 'facebook' ],
				[ 'https://twitter.com/example', 'x' ],
				[ 'https://www.linkedin.com/in/example', 'linkedin' ],
			],
			array_map( fn( array $link ) => [ $link['attributes']['url'], $link['attributes']['service'] ], $links['innerBlocks'] )
		);
		$this->assertSame( 1, $converter->report()['et_pb_team_member']['not converted: Google+ link'] );

		$custom = $this->find( $this->specs( '[et_pb_team_member name="Jane Roe" facebook_url="https://facebook.com/example" icon_color="#123456" use_icon_font_size="on" icon_font_size="34px" text_orientation="center"][/et_pb_team_member]' ), 'core/social-links' )[0];

		$this->assertSame( '#123456', $custom['attributes']['iconColorValue'] );
		$this->assertSame( '#123456', $custom['attributes']['customIconColor'] );
		$this->assertSame( 'has-large-icon-size', $custom['attributes']['size'] );
		$this->assertSame( 'center', $custom['attributes']['layout']['justifyContent'] );
	}

	/**
	 * A social link without a scheme stays a relative path, as the module
	 * link does, and an unsafe link is dropped.
	 *
	 * @return void
	 */
	public function test_social_link_urls(): void {
		$links = $this->find( $this->specs( '[et_pb_team_member name="Jane Roe" facebook_url="social/jane/" twitter_url="/social/jane/" linkedin_url="javascript:alert(1)"][/et_pb_team_member]' ), 'core/social-link' );

		$this->assertSame(
			[ 'social/jane/', '/social/jane/' ],
			array_map( fn( array $link ) => $link['attributes']['url'], $links )
		);
	}

	/**
	 * A transparent icon color, which hides the icons, becomes Divi's gray.
	 *
	 * @return void
	 */
	public function test_transparent_icon_color(): void {
		$links = $this->find( $this->specs( '[et_pb_team_member name="Jane Roe" facebook_url="https://facebook.com/example" icon_color="rgba(0,0,0,0)"][/et_pb_team_member]' ), 'core/social-links' )[0];
		$gray  = $this->color( '#b2b2b2' );
		$slug  = str_starts_with( $gray, 'var:preset|color|' ) ? substr( $gray, strlen( 'var:preset|color|' ) ) : '';

		$this->assertSame( '#b2b2b2', $links['attributes']['iconColorValue'] );
		$this->assertSame( '' !== $slug ? $slug : '#b2b2b2', $links['attributes']['iconColor'] ?? $links['attributes']['customIconColor'] );
	}

	/**
	 * The module link is a stretched link at the end of the module's Group,
	 * named after the person. The name and the image have no link.
	 *
	 * @return void
	 */
	public function test_module_link(): void {
		$specs = $this->specs( '[et_pb_team_member name="Jane Roe" image_url="https://example.org/portrait.jpg" link_option_url="/team/jane/" link_option_url_new_window="on"][/et_pb_team_member]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'has-divi-module-link', $specs[0]['attributes']['className'] );
		$this->assertSame( 'Jane Roe', $this->find( $specs, 'core/heading' )[0]['attributes']['content'] );
		$this->assertArrayNotHasKey( 'href', $this->find( $specs, 'core/image' )[0]['attributes'] );

		$link = end( $specs[0]['innerBlocks'] );

		$this->assertSame( 'core/paragraph', $link['name'] );
		$this->assertSame( 'divi-module-link', $link['attributes']['className'] );
		$this->assertSame( '<a href="/team/jane/" target="_blank" rel="noopener">Jane Roe</a>', $link['attributes']['content'] );
	}

	/**
	 * The name, the position and the text take their own text alignment,
	 * or the module's. The text styles go on a Group around the text.
	 *
	 * @return void
	 */
	public function test_text_alignment_and_settings(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_team_member name="Jane Roe" position="Lorem" text_orientation="center" header_text_align="right" header_level="h3" header_text_color="#112233" position_text_color="#223344" body_font_size="18px" border_width_all="2px" border_color_all="#334455" background_layout="dark"]<p>Dolor.</p>[/et_pb_team_member]' );

		$heading = $this->find( $specs, 'core/heading' )[0]['attributes'];

		$this->assertSame( 3, $heading['level'] );
		$this->assertSame( 'right', $heading['style']['typography']['textAlign'] );
		$this->assertSame( '#112233', $heading['style']['color']['text'] );

		$position = $this->find( $specs, 'core/paragraph' )[0]['attributes'];

		$this->assertSame( 'center', $position['style']['typography']['textAlign'] );
		$this->assertSame( '#223344', $position['style']['color']['text'] );

		$body = $specs[0]['innerBlocks'][0]['innerBlocks'][2];

		$this->assertSame( 'core/group', $body['name'] );
		$this->assertSame( '18px', $body['attributes']['style']['typography']['fontSize'] );
		$this->assertSame( 'center', $body['innerBlocks'][0]['apply']->{'core/paragraph'}['style']['typography']['textAlign'] );

		$style = $specs[0]['attributes']['style'];

		$this->assertSame( '2px', $style['border']['width'] );
		$this->assertSame( $this->color( '#ffffff' ), $style['color']['text'] );
	}

	/**
	 * Justified text alignment of the name, the position and the text is
	 * left, and the report notes it.
	 *
	 * @return void
	 */
	public function test_justified_text_is_left(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_team_member name="Jane Roe" position="Lorem" header_text_align="justified" position_text_align="justified" body_text_align="justified"]<p>Dolor.</p>[/et_pb_team_member]' );
		$text      = $specs[0]['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( 'left', $text[0]['attributes']['style']['typography']['textAlign'] );
		$this->assertSame( 'left', $text[1]['attributes']['style']['typography']['textAlign'] );
		$this->assertSame( 'left', $text[2]['apply']->{'core/paragraph'}['style']['typography']['textAlign'] );
		$this->assertSame( 3, $converter->report()['et_pb_team_member']['justified text set to left'] );
	}

	/**
	 * The text color and size reach the lists in the text through the Group
	 * around the text.
	 *
	 * @return void
	 */
	public function test_text_styles_reach_lists(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_team_member name="Jane Roe" body_font_size="18px" body_text_color="#112233"]<p>Dolor.</p><ul><li>Lorem</li></ul>[/et_pb_team_member]' ) );

		$this->assertStringContainsString( '<div class="wp-block-group has-text-color" style="color:#112233;font-size:18px"><!-- wp:paragraph -->', $markup );
		$this->assertStringContainsString( '<ul class="wp-block-list">', $markup );
	}

	/**
	 * The social links serialize into Social Icons markup.
	 *
	 * @return void
	 */
	public function test_social_links_markup(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_team_member name="Jane Roe" facebook_url="https://facebook.com/example"][/et_pb_team_member]' ) );

		$this->assertStringContainsString( '<ul class="wp-block-social-links has-small-icon-size has-icon-color is-style-logos-only" style="margin-top:20px"><!-- wp:social-link {"url":"https://facebook.com/example","service":"facebook"} /--></ul>', $markup );
	}
}
