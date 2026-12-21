<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the social media follow rule: a Social Icons block with one Social
 * Icon per network.
 */
class SocialMediaFollowRuleTest extends WP_UnitTestCase {

	/**
	 * Returns a social media follow module.
	 *
	 * @param string $networks Network shortcodes.
	 * @param string $attrs    Module attributes.
	 * @return string
	 */
	private function module( string $networks, string $attrs = '' ): string {
		return sprintf( '[et_pb_social_media_follow %s]%s[/et_pb_social_media_follow]', $attrs, $networks );
	}

	/**
	 * Returns a network shortcode.
	 *
	 * @param string $network Divi network.
	 * @param string $attrs   Other attributes.
	 * @return string
	 */
	private function network( string $network, string $attrs = '' ): string {
		return sprintf( '[et_pb_social_media_follow_network social_network="%s" %s]Lorem[/et_pb_social_media_follow_network]', $network, $attrs );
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
	 * Each network becomes a Social Icon with its link. Twitter uses the X
	 * icon and RSS the feed icon. The links open in a new tab, the icons are
	 * 16px and 8px apart, and a network with Divi's color keeps the block's
	 * network color.
	 *
	 * @return void
	 */
	public function test_networks_become_social_icons(): void {
		$specs = Converter::create()->convert_content(
			$this->module(
				$this->network( 'facebook', 'url="https://facebook.com/example" background_color="#3b5998"' )
				. $this->network( 'twitter', 'url="https://twitter.com/example" background_color="#00aced"' )
				. $this->network( 'rss', 'url="/feed/" background_color="#ff8a3c"' )
			)
		);

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/social-links', $specs[0]['name'] );

		$attributes = $specs[0]['attributes'];

		$this->assertTrue( $attributes['openInNewTab'] );
		$this->assertSame( 'has-small-icon-size', $attributes['size'] );
		$this->assertSame(
			[
				'top'  => '8px',
				'left' => '8px',
			],
			$attributes['style']['spacing']['blockGap']
		);
		$this->assertArrayNotHasKey( 'iconBackgroundColorValue', $attributes );
		$this->assertArrayNotHasKey( 'className', $attributes );
		$this->assertSame(
			[
				[
					'url'     => 'https://facebook.com/example',
					'service' => 'facebook',
				],
				[
					'url'     => 'https://twitter.com/example',
					'service' => 'x',
				],
				[
					'url'     => '/feed/',
					'service' => 'feed',
				],
			],
			array_column( $specs[0]['innerBlocks'], 'attributes' )
		);
	}

	/**
	 * Networks that have no Social Icon service are dropped, and the report
	 * notes each of them. A module with no network left gives no block.
	 *
	 * @return void
	 */
	public function test_networks_without_a_service_are_noted(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content(
			$this->module(
				$this->network( 'google-plus', 'url="https://plus.google.com/example"' )
				. $this->network( 'myspace', 'url="https://myspace.com/example"' )
				. $this->network( 'skype', 'skype_url="example" skype_action="chat"' )
				. $this->network( 'lorem', 'url="https://example.org/"' )
				. $this->network( 'youtube', 'url="https://youtube.com/example"' )
			)
		);
		$report    = $converter->report()['et_pb_social_media_follow'];

		$this->assertSame( [ 'youtube' ], array_column( array_column( $specs[0]['innerBlocks'], 'attributes' ), 'service' ) );
		$this->assertSame( 1, $report['not converted: Google+ link'] );
		$this->assertSame( 1, $report['not converted: MySpace link'] );
		$this->assertSame( 1, $report['not converted: Skype link'] );
		$this->assertSame( 1, $report['not converted: unknown social network'] );

		$this->assertSame( [], Converter::create()->convert_content( $this->module( $this->network( 'skype' ) ) ) );
		$this->assertSame( [], Converter::create()->convert_content( $this->module( '' ) ) );
	}

	/**
	 * A network without a link links to `#`, as in Divi. With
	 * `url_new_window="off"`, the links open in the same tab.
	 *
	 * @return void
	 */
	public function test_link_defaults(): void {
		$specs = Converter::create()->convert_content( $this->module( $this->network( 'facebook' ), 'url_new_window="off"' ) );

		$this->assertArrayNotHasKey( 'openInNewTab', array_filter( $specs[0]['attributes'] ) );
		$this->assertSame( '#', $specs[0]['innerBlocks'][0]['attributes']['url'] );
	}

	/**
	 * The module's icon color colors every icon. A background color that the
	 * networks share and that is not Divi's network color is the icon
	 * background.
	 *
	 * @return void
	 */
	public function test_shared_colors(): void {
		$attributes = Converter::create()->convert_content(
			$this->module(
				$this->network( 'facebook', 'url="https://facebook.com/example" background_color="#112233"' )
				. $this->network( 'linkedin', 'url="https://linkedin.com/example" background_color="#112233"' ),
				'icon_color="#223344"'
			)
		)[0]['attributes'];

		$this->assertSame( '#223344', $attributes['iconColorValue'] );
		$this->assertSame( '#112233', $attributes['iconBackgroundColorValue'] );

		$icon       = $this->color( '#223344' );
		$background = $this->color( '#112233' );

		$this->assertSame( str_starts_with( $icon, 'var:preset|color|' ) ? substr( $icon, 17 ) : '#223344', $attributes['iconColor'] ?? $attributes['customIconColor'] );
		$this->assertSame( str_starts_with( $background, 'var:preset|color|' ) ? substr( $background, 17 ) : '#112233', $attributes['iconBackgroundColor'] ?? $attributes['customIconBackgroundColor'] );
	}

	/**
	 * An icon color the networks share is used when the module sets none.
	 * Colors that differ per network are not converted, and the report notes
	 * them.
	 *
	 * @return void
	 */
	public function test_colors_per_network(): void {
		$shared = Converter::create()->convert_content(
			$this->module(
				$this->network( 'facebook', 'url="https://facebook.com/example" icon_color="#445566"' )
				. $this->network( 'vimeo', 'url="https://vimeo.com/example" icon_color="#445566"' )
			)
		)[0]['attributes'];

		$this->assertSame( '#445566', $shared['iconColorValue'] );

		$converter  = Converter::create();
		$attributes = $converter->convert_content(
			$this->module(
				$this->network( 'facebook', 'url="https://facebook.com/example" icon_color="#445566" background_color="#3b5998"' )
				. $this->network( 'vimeo', 'url="https://vimeo.com/example" icon_color="#556677" background_color="#112233"' )
			)
		)[0]['attributes'];
		$report     = $converter->report()['et_pb_social_media_follow'];

		$this->assertArrayNotHasKey( 'iconColorValue', $attributes );
		$this->assertArrayNotHasKey( 'iconBackgroundColorValue', $attributes );
		$this->assertSame( 1, $report['not converted: icon color per network'] );
		$this->assertSame( 1, $report['not converted: icon background color per network'] );
	}

	/**
	 * The icon size is the nearest Social Icons size. A network's own icon
	 * size and the follow button are noted. Centered text centers the icons.
	 *
	 * @return void
	 */
	public function test_size_alignment_and_notes(): void {
		$converter  = Converter::create();
		$attributes = $converter->convert_content(
			$this->module(
				$this->network( 'facebook', 'url="https://facebook.com/example" use_icon_font_size="on" icon_font_size="20px"' ),
				'use_icon_font_size="on" icon_font_size="32px" follow_button="on" text_orientation="center"'
			)
		)[0]['attributes'];
		$report     = $converter->report()['et_pb_social_media_follow'];

		$this->assertSame( 'has-large-icon-size', $attributes['size'] );
		$this->assertSame( 'center', $attributes['layout']['justifyContent'] );
		$this->assertSame( 1, $report['not converted: follow button'] );
		$this->assertSame( 1, $report['not converted: icon size per network'] );
	}

	/**
	 * The block serializes into Social Icons markup with dynamic Social Icon
	 * blocks.
	 *
	 * @return void
	 */
	public function test_social_icons_markup(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( $this->module( $this->network( 'instagram', 'url="https://instagram.com/example"' ) ) ) );

		$this->assertStringContainsString( '<!-- wp:social-link {"url":"https://instagram.com/example","service":"instagram"} /-->', $markup );
		$this->assertStringContainsString( '<ul class="wp-block-social-links has-small-icon-size">', $markup );
		$this->assertStringContainsString( '"openInNewTab":true', $markup );
	}
}
