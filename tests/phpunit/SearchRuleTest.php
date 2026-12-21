<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;

/**
 * Tests the search rule: a Search block with the button inside the field,
 * Divi's colors and border, and the module's exclusions as hidden fields.
 */
class SearchRuleTest extends TestCase {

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
	 * Asserts that a color is set as a preset attribute or as a custom value.
	 *
	 * @param string $color      CSS color.
	 * @param array  $attributes Block attributes.
	 * @param string $preset     Preset attribute.
	 * @param array  $path       Path of the custom value inside `style`.
	 * @return void
	 */
	private function assert_color( string $color, array $attributes, string $preset, array $path ): void {
		$value = $this->color( $color );

		if ( str_starts_with( $value, 'var:preset|color|' ) ) {
			$this->assertSame( substr( $value, strlen( 'var:preset|color|' ) ), $attributes[ $preset ] );
		} else {
			$this->assertSame( $color, $attributes['style'][ $path[0] ][ $path[1] ] );
		}
	}

	/**
	 * A search module becomes a Search block with a hidden label, the
	 * placeholder, the button inside the field, Divi's gray button and
	 * border, and 3px corners.
	 *
	 * @return void
	 */
	public function test_search_block(): void {
		$specs = Converter::create()->convert_content( '[et_pb_search placeholder="Lorem ipsum" module_id="lorem-search"][/et_pb_search]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/search', $specs[0]['name'] );

		$attributes = $specs[0]['attributes'];

		$this->assertFalse( $attributes['showLabel'] );
		$this->assertSame( 'Search', $attributes['label'] );
		$this->assertSame( 'Search', $attributes['buttonText'] );
		$this->assertSame( 'Lorem ipsum', $attributes['placeholder'] );
		$this->assertSame( 'button-inside', $attributes['buttonPosition'] );
		$this->assertSame( 'lorem-search', $attributes['anchor'] );
		$this->assertArrayNotHasKey( 'query', $attributes );
		$this->assertSame( '1px', $attributes['style']['border']['width'] );
		$this->assertSame( '3px', $attributes['style']['border']['radius'] );
		$this->assert_color( '#dddddd', $attributes, 'backgroundColor', [ 'color', 'background' ] );
		$this->assert_color( '#666666', $attributes, 'textColor', [ 'color', 'text' ] );
		$this->assert_color( '#dddddd', $attributes, 'borderColor', [ 'border', 'color' ] );
	}

	/**
	 * The button color, a hidden button and the module's border settings.
	 *
	 * @return void
	 */
	public function test_button_and_border_settings(): void {
		$attributes = Converter::create()->convert_content( '[et_pb_search show_button="off" button_color="#112233" border_width_all="2px" border_color_all="#223344" border_radii="on|5px|5px|5px|5px"][/et_pb_search]' )[0]['attributes'];

		$this->assertSame( 'no-button', $attributes['buttonPosition'] );
		$this->assertSame( '2px', $attributes['style']['border']['width'] );
		$this->assertSame(
			[
				'topLeft'     => '5px',
				'topRight'    => '5px',
				'bottomRight' => '5px',
				'bottomLeft'  => '5px',
			],
			$attributes['style']['border']['radius']
		);
		$this->assert_color( '#112233', $attributes, 'backgroundColor', [ 'color', 'background' ] );
		$this->assert_color( '#223344', $attributes, 'borderColor', [ 'border', 'color' ] );
	}

	/**
	 * Excluded pages search posts only. Excluded categories become a
	 * negative `cat` field.
	 *
	 * @return void
	 */
	public function test_exclusions_become_hidden_fields(): void {
		$attributes = Converter::create()->convert_content( '[et_pb_search exclude_pages="on" include_categories="3,7,3"][/et_pb_search]' )[0]['attributes'];

		$this->assertSame(
			[
				'post_type' => 'post',
				'cat'       => '-3,-7',
			],
			$attributes['query']
		);

		$both = Converter::create()->convert_content( '[et_pb_search exclude_pages="on" exclude_posts="on"][/et_pb_search]' )[0]['attributes'];

		$this->assertSame( [ 'post_type' => 'post' ], $both['query'] );
	}

	/**
	 * A search of pages only cannot be built from a search form, so the
	 * block searches every type and the report notes it. A placeholder
	 * color is noted too.
	 *
	 * @return void
	 */
	public function test_pages_only_and_placeholder_color_are_noted(): void {
		$converter  = Converter::create();
		$attributes = $converter->convert_content( '[et_pb_search exclude_posts="on" placeholder_color="#112233"][/et_pb_search]' )[0]['attributes'];

		$this->assertArrayNotHasKey( 'query', $attributes );
		$this->assertSame( 1, $converter->report()['et_pb_search']['not converted: search in pages only'] );
		$this->assertSame( 1, $converter->report()['et_pb_search']['not converted: placeholder color'] );
	}

	/**
	 * The module's background and padding go on a Group around the block.
	 *
	 * @return void
	 */
	public function test_background_goes_on_a_group(): void {
		$specs = Converter::create()->convert_content( '[et_pb_search background_color="#112233" custom_padding="10px|10px|10px|10px"][/et_pb_search]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( '10px', $specs[0]['attributes']['style']['spacing']['padding']['top'] );
		$this->assertSame( 'core/search', $specs[0]['innerBlocks'][0]['name'] );
	}

	/**
	 * The block renders the `cat` field, and WordPress leaves the posts of
	 * that category out of the search results.
	 *
	 * @return void
	 */
	public function test_excluded_category_leaves_search_results(): void {
		$category = self::factory()->category->create();
		$excluded = self::factory()->post->create(
			[
				'post_title'    => 'Lorem excluded',
				'post_category' => [ $category ],
			]
		);
		$kept     = self::factory()->post->create( [ 'post_title' => 'Lorem kept' ] );

		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( sprintf( '[et_pb_search exclude_pages="on" include_categories="%d"][/et_pb_search]', $category ) ) );

		$this->assertStringContainsString( sprintf( '<input type="hidden" name="cat" value="-%d" />', $category ), do_blocks( $markup ) );
		$this->assertStringContainsString( '<input type="hidden" name="post_type" value="post" />', do_blocks( $markup ) );

		$this->go_to(
			add_query_arg(
				[
					's'         => 'Lorem',
					'cat'       => '-' . $category,
					'post_type' => 'post',
				],
				home_url( '/' )
			)
		);

		$found = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );

		$this->assertContains( $kept, $found );
		$this->assertNotContains( $excluded, $found );
	}
}
