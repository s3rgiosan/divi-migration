<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Effect;
use S3S\WP\DiviMigration\Coverage\Report;
use S3S\WP\DiviMigration\Parser\Parser;
use WP_UnitTestCase;

/**
 * Tests the values that coverage counts as uses: values that Divi does not
 * read, or that equal its default, give no use, and a value of the same
 * setting that Divi renders gives a use.
 */
class EffectTest extends WP_UnitTestCase {

	/**
	 * A sticky transition counts on a sticky module or with a sticky style,
	 * and never on a slide, which takes it from its slider. `on` is the
	 * default.
	 *
	 * @return void
	 */
	public function test_sticky_transition(): void {
		$this->assertFalse( Effect::module( 'sticky_transition', 'on', [ 'sticky_transition' => 'on' ], 'et_pb_slide' ) );
		$this->assertFalse( Effect::module( 'sticky_transition', 'off', [ 'sticky_position' => 'top' ], 'et_pb_slide' ) );
		$this->assertFalse( Effect::module( 'sticky_transition', 'off', [], 'et_pb_text' ) );
		$this->assertFalse( Effect::module( 'sticky_transition', 'on', [ 'sticky_position' => 'top' ], 'et_pb_text' ) );
		$this->assertTrue( Effect::module( 'sticky_transition', 'off', [ 'sticky_position' => 'top' ], 'et_pb_text' ) );
		$this->assertTrue( Effect::module( 'sticky_transition', 'off', [ 'background_color__sticky_enabled' => 'on|sticky' ], 'et_pb_text' ) );
	}

	/**
	 * A section's inner shadow is off by default.
	 *
	 * @return void
	 */
	public function test_section_inner_shadow(): void {
		$this->assertFalse( Effect::module( 'inner_shadow', 'off', [], 'et_pb_section' ) );
		$this->assertTrue( Effect::module( 'inner_shadow', 'on', [], 'et_pb_section' ) );
	}

	/**
	 * An accordion item opens by its position, so its `open` setting gives
	 * no use. A toggle reads it.
	 *
	 * @return void
	 */
	public function test_accordion_item_open(): void {
		$this->assertFalse( Effect::module( 'open', 'on', [], 'et_pb_accordion_item' ) );
		$this->assertFalse( Effect::module( 'open', 'off', [], 'et_pb_accordion_item' ) );
		$this->assertTrue( Effect::module( 'open', 'on', [], 'et_pb_toggle' ) );
	}

	/**
	 * A tablet or phone gradient value counts when the gradient is on for
	 * that viewport. The switch counts when it turns the gradient on or off
	 * against the larger viewport.
	 *
	 * @return void
	 */
	public function test_responsive_gradient(): void {
		$off = [
			'background_last_edited'                 => 'on|phone',
			'use_background_color_gradient_tablet'   => 'off',
			'background_color_gradient_start_tablet' => '#112233',
			'background_color_gradient_type_phone'   => 'radial',
		];

		$this->assertFalse( Effect::module( 'background_color_gradient_start_tablet', '#112233', $off, 'et_pb_section' ) );
		$this->assertFalse( Effect::module( 'background_color_gradient_type_phone', 'radial', $off, 'et_pb_section' ) );
		$this->assertFalse( Effect::module( 'use_background_color_gradient_tablet', 'off', $off, 'et_pb_section' ) );

		$tablet = array_merge( $off, [ 'use_background_color_gradient_tablet' => 'on' ] );

		$this->assertTrue( Effect::module( 'background_color_gradient_start_tablet', '#112233', $tablet, 'et_pb_section' ) );
		$this->assertTrue( Effect::module( 'background_color_gradient_type_phone', 'radial', $tablet, 'et_pb_section' ) );
		$this->assertTrue( Effect::module( 'use_background_color_gradient_tablet', 'on', $tablet, 'et_pb_section' ) );

		$desktop = [
			'background_last_edited'               => 'on|tablet',
			'use_background_color_gradient'        => 'on',
			'use_background_color_gradient_tablet' => 'off',
		];

		$this->assertTrue( Effect::module( 'use_background_color_gradient_tablet', 'off', $desktop, 'et_pb_row' ) );
		$this->assertTrue(
			Effect::module(
				'background_color_gradient_end_phone',
				'#445566',
				[
					'background_last_edited'        => 'on|phone',
					'use_background_color_gradient' => 'on',
				],
				'et_pb_row'
			)
		);
	}

	/**
	 * The font select helpers of the old builder give no use. The font
	 * setting does.
	 *
	 * @return void
	 */
	public function test_font_select_helpers(): void {
		$this->assertFalse( Effect::module( 'header_font_select', 'Lorem', [], 'et_pb_slide' ) );
		$this->assertFalse( Effect::module( 'body_font_select', 'Lorem', [], 'et_pb_slide' ) );
		$this->assertTrue( Effect::module( 'header_font', 'Lorem||||||||', [], 'et_pb_slide' ) );
	}

	/**
	 * A slider does not read `background_enable_color`. `on` is the default
	 * of the background switches.
	 *
	 * @return void
	 */
	public function test_slider_background_switches(): void {
		$image = [ 'background_image' => 'https://example.com/lorem.png' ];

		$this->assertFalse( Effect::module( 'background_enable_color', 'off', [], 'et_pb_slider' ) );
		$this->assertFalse( Effect::module( 'background_enable_color', 'off', [], 'et_pb_fullwidth_slider' ) );
		$this->assertFalse( Effect::module( 'background_enable_image', 'on', $image, 'et_pb_slider' ) );
		$this->assertTrue( Effect::module( 'background_enable_image', 'off', $image, 'et_pb_slider' ) );
		$this->assertTrue( Effect::module( 'background_enable_color', 'off', [ 'background_color' => '#112233' ], 'et_pb_slide' ) );
	}

	/**
	 * A slider's image switch hides the slider's background image and the
	 * image of each slide without its own switch value. A slide that sets
	 * the switch, also to `on`, keeps its image.
	 *
	 * @return void
	 */
	public function test_slider_image_switch_needs_an_image_it_hides(): void {
		$image  = [ 'background_image' => 'https://example.com/lorem.png' ];
		$own_on = array_merge( $image, [ 'background_enable_image' => 'on' ] );
		$tablet = [
			'background_last_edited'         => 'on|desktop',
			'background_enable_image_tablet' => 'off',
		];

		$this->assertFalse( Effect::module( 'background_enable_image', 'off', [], 'et_pb_slider', [], [ [] ] ) );
		$this->assertFalse( Effect::module( 'background_enable_image', 'off', [], 'et_pb_slider', [], [ $own_on ] ) );
		$this->assertTrue( Effect::module( 'background_enable_image', 'off', [], 'et_pb_slider', [], [ $own_on, $image ] ) );
		$this->assertTrue( Effect::module( 'background_enable_image', 'off', [], 'et_pb_fullwidth_slider', [], [ [ 'background_image_phone' => 'https://example.com/lorem.png' ] ] ) );
		$this->assertTrue( Effect::module( 'background_enable_image_tablet', 'off', $tablet, 'et_pb_slider', [], [ $own_on ] ) );
		$this->assertFalse( Effect::module( 'background_enable_image_tablet', 'off', $tablet, 'et_pb_slider', [], [ array_merge( $own_on, [ 'background_enable_image_tablet' => 'on' ] ) ] ) );

		$report = new Report( Converter::create()->rules() );

		$report->add_content( 1, ( new Parser() )->parse( '[et_pb_slider background_enable_image="off"][et_pb_slide background_enable_image="on" background_image="https://example.com/lorem.png"]Lorem[/et_pb_slide][/et_pb_slider][et_pb_slider background_enable_image="off"][et_pb_slide background_image="https://example.com/lorem.png"]Lorem[/et_pb_slide][/et_pb_slider]' ) );

		$rows = array_values( array_filter( $report->rows(), fn( array $row ) => 'et_pb_slider' === $row['module'] && 'background_enable_image' === $row['family'] ) );

		$this->assertCount( 1, $rows );
		$this->assertSame( [ 1, 2 ], [ $rows[0]['uses'], $rows[0]['uses_all'] ] );
	}

	/**
	 * Sections, rows and columns have no `title_text` field.
	 *
	 * @return void
	 */
	public function test_structure_title_text_is_not_read(): void {
		foreach ( [ 'et_pb_section', 'et_pb_row', 'et_pb_row_inner', 'et_pb_column', 'et_pb_column_inner' ] as $tag ) {
			$this->assertFalse( Effect::module( 'title_text', 'Lorem', [], $tag ) );
			$this->assertFalse( Effect::module( 'title_text_phone', 'Lorem', [ 'title_text_last_edited' => 'on|phone' ], $tag ) );
		}

		$this->assertTrue( Effect::module( 'title_text', 'Lorem', [], 'et_pb_image' ) );
	}

	/**
	 * The icon size switch counts with an icon size only.
	 *
	 * @return void
	 */
	public function test_icon_size_switch(): void {
		$this->assertFalse( Effect::module( 'use_icon_font_size', 'on', [ 'use_icon_font_size' => 'on' ], 'et_pb_accordion' ) );
		$this->assertFalse( Effect::module( 'use_icon_font_size', 'on', [ 'icon_font_size_last_edited' => 'on|phone' ], 'et_pb_accordion' ) );
		$this->assertTrue( Effect::module( 'use_icon_font_size', 'on', [ 'icon_font_size' => '20px' ], 'et_pb_accordion' ) );
		$this->assertTrue( Effect::module( 'use_icon_font_size', 'on', [ 'icon_font_size_tablet' => '20px' ], 'et_pb_blurb' ) );
	}

	/**
	 * Module defaults: a testimonial is left aligned, a sidebar is on the
	 * left with a border and light text, and a menu's dropdowns open
	 * downwards.
	 *
	 * @return void
	 */
	public function test_module_defaults(): void {
		$this->assertFalse( Effect::module( 'text_orientation', 'left', [], 'et_pb_testimonial' ) );
		$this->assertTrue( Effect::module( 'text_orientation', 'center', [], 'et_pb_testimonial' ) );
		$this->assertTrue( Effect::module( 'text_orientation', 'left', [], 'et_pb_text' ) );

		$this->assertFalse( Effect::module( 'show_border', 'on', [], 'et_pb_sidebar' ) );
		$this->assertTrue( Effect::module( 'show_border', 'off', [], 'et_pb_sidebar' ) );
		$this->assertFalse( Effect::module( 'orientation', 'left', [], 'et_pb_sidebar' ) );
		$this->assertTrue( Effect::module( 'orientation', 'right', [], 'et_pb_sidebar' ) );
		$this->assertFalse( Effect::module( 'background_layout', 'light', [], 'et_pb_sidebar' ) );
		$this->assertTrue( Effect::module( 'background_layout', 'dark', [], 'et_pb_sidebar' ) );

		$this->assertFalse( Effect::module( 'submenu_direction', 'downwards', [], 'et_pb_fullwidth_menu' ) );
		$this->assertTrue( Effect::module( 'submenu_direction', 'upwards', [], 'et_pb_fullwidth_menu' ) );
		$this->assertFalse( Effect::module( 'text_orientation', 'left', [], 'et_pb_fullwidth_menu' ) );
		$this->assertTrue( Effect::module( 'text_orientation', 'center', [], 'et_pb_fullwidth_menu' ) );

		$this->assertFalse( Effect::module( 'show_image_video_mobile', 'off', [], 'et_pb_slider' ) );
		$this->assertTrue( Effect::module( 'show_image_video_mobile', 'on', [], 'et_pb_fullwidth_slider' ) );
	}

	/**
	 * Old setting names count on a module saved before Divi renamed them,
	 * when their opposite value differs from the new setting's default.
	 *
	 * @return void
	 */
	public function test_renamed_settings(): void {
		$this->assertFalse( Effect::module( 'hide_content_on_mobile', 'off', [], 'et_pb_slider' ) );
		$this->assertFalse( Effect::module( 'hide_cta_on_mobile', 'off', [], 'et_pb_fullwidth_slider' ) );
		$this->assertTrue( Effect::module( 'hide_cta_on_mobile', 'on', [], 'et_pb_fullwidth_slider' ) );
		$this->assertTrue( Effect::module( 'remove_inner_shadow', 'off', [], 'et_pb_slider' ) );
		$this->assertFalse( Effect::module( 'remove_inner_shadow', 'off', [ '_builder_version' => '4.9.11' ], 'et_pb_slider' ) );
		$this->assertFalse( Effect::module( 'hide_content_on_mobile', 'on', [ '_builder_version' => '3.0.74' ], 'et_pb_slider' ) );

		$this->assertFalse( Effect::module( 'remove_border', 'on', [ '_builder_version' => '3.0.92' ], 'et_pb_sidebar' ) );
		$this->assertFalse( Effect::module( 'remove_border', 'off', [], 'et_pb_sidebar' ) );
		$this->assertTrue( Effect::module( 'remove_border', 'on', [], 'et_pb_sidebar' ) );
		$this->assertFalse( Effect::module( 'remove_border', 'on', [], 'et_pb_text' ) );
	}

	/**
	 * The old border settings count on a module saved before Divi moved
	 * them to the border options, and with `use_border_color` on.
	 *
	 * @return void
	 */
	public function test_old_border_settings(): void {
		$new = [
			'_builder_version' => '4.6.1',
			'use_border_color' => 'on',
		];

		$this->assertFalse( Effect::module( 'border_color', '#112233', $new, 'et_pb_blog' ) );
		$this->assertFalse( Effect::module( 'border_style', 'solid', $new, 'et_pb_blog' ) );
		$this->assertFalse( Effect::module( 'use_border_color', 'on', $new, 'et_pb_blog' ) );

		$old = [ 'use_border_color' => 'on' ];

		$this->assertTrue( Effect::module( 'border_color', '#112233', $old, 'et_pb_blog' ) );
		$this->assertTrue( Effect::module( 'use_border_color', 'on', $old, 'et_pb_blog' ) );
	}

	/**
	 * A blog's date format counts when the date shows on some viewport or
	 * on hover. The date shows by default.
	 *
	 * @return void
	 */
	public function test_blog_date_format(): void {
		$this->assertFalse( Effect::module( 'meta_date', 'j M, Y', [ 'show_date' => 'off' ], 'et_pb_blog' ) );
		$this->assertTrue( Effect::module( 'meta_date', 'j M, Y', [], 'et_pb_blog' ) );
		$this->assertTrue(
			Effect::module(
				'meta_date',
				'j M, Y',
				[
					'show_date'       => 'off',
					'show_date_phone' => 'on',
				],
				'et_pb_blog'
			)
		);
	}

	/**
	 * A video's play icon and overlay settings count with an overlay image.
	 *
	 * @return void
	 */
	public function test_video_overlay_settings(): void {
		$this->assertFalse( Effect::module( 'play_icon_color', '#112233', [], 'et_pb_video' ) );
		$this->assertTrue( Effect::module( 'play_icon_color', '#112233', [ 'image_src' => 'https://example.com/lorem.jpg' ], 'et_pb_video' ) );
		$this->assertTrue( Effect::module( 'play_icon_color', '#112233', [], 'et_pb_video_slider' ) );
	}

	/**
	 * The A/B test bounce rate limit is 5 by default.
	 *
	 * @return void
	 */
	public function test_bounce_rate_limit(): void {
		$this->assertFalse( Effect::page( '_et_pb_ab_bounce_rate_limit', '5' ) );
		$this->assertTrue( Effect::page( '_et_pb_ab_bounce_rate_limit', '10' ) );
	}

	/**
	 * A Library item's settings that it leaves out of the sync give no use,
	 * because the pages that use it keep their own values. This holds for
	 * sections and rows too.
	 *
	 * @return void
	 */
	public function test_unsynced_settings_of_a_library_item(): void {
		$layout = self::factory()->post->create(
			[
				'post_type'    => 'et_pb_layout',
				'post_content' => '[et_pb_sidebar text_orientation="center" orientation="right" area="sidebar-1" /]',
			]
		);

		update_post_meta( $layout, '_et_pb_excluded_global_options', wp_slash( wp_json_encode( [ 'text_orientation' ] ) ) );

		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		update_post_meta( $page, '_et_pb_excluded_global_options', wp_slash( wp_json_encode( [ 'text_orientation' ] ) ) );

		$this->assertSame( [ 'text_orientation' ], Effect::unsynced( $layout ) );
		$this->assertSame( [], Effect::unsynced( $page ) );
		$this->assertFalse( Effect::module( 'text_orientation', 'center', [], 'et_pb_sidebar', [ 'text_orientation' ] ) );
		$this->assertTrue( Effect::module( 'orientation', 'right', [], 'et_pb_sidebar', [ 'text_orientation' ] ) );
		$this->assertFalse( Effect::module( 'inner_shadow', 'on', [], 'et_pb_section', [ 'inner_shadow' ] ) );

		$report = new Report( Converter::create()->rules() );

		$report->add_content( $layout, ( new Parser() )->parse( (string) get_post_field( 'post_content', $layout ) ) );

		$uses = [];

		foreach ( $report->rows() as $row ) {
			$uses[ $row['family'] ] = $row['uses'];
		}

		$this->assertSame( 0, $uses['text_orientation'] );
		$this->assertSame( 1, $uses['orientation'] );
	}
}
