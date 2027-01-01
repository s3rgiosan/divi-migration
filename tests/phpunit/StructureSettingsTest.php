<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Migrations;
use S3S\WP\DiviMigration\Parser\Node;
use WP_UnitTestCase;

/**
 * Tests Divi's settings migrations and the structure settings that use them:
 * the old row width, the row settings per column, the specialty inner width,
 * parallax backgrounds, equal column heights, custom CSS, and the image
 * alignment and bottom space per viewport.
 */
class StructureSettingsTest extends WP_UnitTestCase {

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
	 * Wraps a row in a section.
	 *
	 * @param string $row Row shortcode.
	 * @return string
	 */
	private function section( string $row ): string {
		return '[et_pb_section]' . $row . '[/et_pb_section]';
	}

	/**
	 * Wraps modules in a section, a row and a full-width column.
	 *
	 * @param string $modules Module shortcodes.
	 * @return string
	 */
	private function page( string $modules ): string {
		return $this->section( '[et_pb_row][et_pb_column type="4_4"]' . $modules . '[/et_pb_column][/et_pb_row]' );
	}

	/**
	 * The old custom width gives a maximum width in pixels, or a width and
	 * a maximum width in percent. A full-width row has the width of its
	 * gutter on desktops and 80% on tablets and phones.
	 *
	 * @return void
	 */
	public function test_custom_width(): void {
		$this->assertSame(
			[ 'max_width' => '700px' ],
			Migrations::custom_width(
				[
					'use_custom_width' => 'on',
					'custom_width_px'  => '700px',
				]
			)
		);
		$this->assertSame(
			[
				'width'     => '70%',
				'max_width' => '70%',
			],
			Migrations::custom_width(
				[
					'use_custom_width'     => 'on',
					'width_unit'           => 'off',
					'custom_width_percent' => '70%',
					'make_fullwidth'       => 'on',
				]
			)
		);
		$this->assertSame(
			[
				'width'     => '',
				'max_width' => '80%',
			],
			Migrations::custom_width(
				[
					'use_custom_width' => 'on',
					'width_unit'       => 'off',
				]
			)
		);

		$fullwidth = Migrations::custom_width( [ 'make_fullwidth' => 'on' ] );

		$this->assertSame( [ '89%', '89%', '80%', '80%', 'on|desktop' ], [ $fullwidth['width'], $fullwidth['max_width'], $fullwidth['width_tablet'], $fullwidth['max_width_tablet'], $fullwidth['width_last_edited'] ] );
		$this->assertSame(
			[ '100%', '100%' ],
			[
				Migrations::custom_width(
					[
						'make_fullwidth' => 'on',
						'gutter_width'   => '1',
					]
				)['width'],
				Migrations::custom_width(
					[
						'make_fullwidth' => 'on',
						'gutter_width'   => '1',
					]
				)['width_tablet'],
			]
		);
		$this->assertSame(
			'94%',
			Migrations::custom_width(
				[
					'make_fullwidth' => 'on',
					'gutter_width'   => '2',
				]
			)['width']
		);
		$this->assertSame(
			[],
			Migrations::custom_width(
				[
					'make_fullwidth'   => 'off',
					'use_custom_width' => 'off',
				]
			)
		);
	}

	/**
	 * A row saved before Divi 3.22 with a custom width becomes a row with
	 * its own width. A newer row keeps its width settings only.
	 *
	 * @return void
	 */
	public function test_old_row_width_sizes_the_row(): void {
		$old   = $this->specs( $this->section( '[et_pb_row use_custom_width="on" custom_width_px="700px"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );
		$group = $old[0]['innerBlocks'][0];

		$this->assertSame( 'core/group', $group['name'] );
		$this->assertSame( 'wide', $group['attributes']['align'] );
		$this->assertSame( 'min(80%, 700px)', $group['attributes']['layout']['contentSize'] );

		$new = $this->specs( $this->section( '[et_pb_row use_custom_width="on" custom_width_px="700px" _builder_version="4.9.11"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );

		$this->assertSame( 'core/columns', $new[0]['innerBlocks'][0]['name'] );
	}

	/**
	 * An old full-width row has 89% of the section on desktops and 80% on
	 * tablets and phones.
	 *
	 * @return void
	 */
	public function test_old_fullwidth_row(): void {
		$specs = $this->specs( $this->section( '[et_pb_row make_fullwidth="on"][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );
		$row   = $specs[0]['innerBlocks'][0];

		$this->assertSame( '89%', $row['attributes']['layout']['contentSize'] );
		$this->assertSame( '80%', $row['attributes']['style']['@tablet']['layout']['contentSize'] );
		$this->assertSame( '80%', $row['attributes']['style']['@mobile']['layout']['contentSize'] );
	}

	/**
	 * The inner width of a specialty section sizes a row Group around the
	 * section's columns, and the section spans it.
	 *
	 * @return void
	 */
	public function test_specialty_inner_width(): void {
		$specs   = $this->specs( '[et_pb_section specialty="on" inner_max_width="1200px" inner_max_width_tablet="600px" inner_max_width_last_edited="on|tablet"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_section]' );
		$section = $specs[0];
		$row     = $section['innerBlocks'][0];

		$this->assertSame( '100%', $section['attributes']['layout']['wideSize'] );
		$this->assertSame( 'core/group', $row['name'] );
		$this->assertSame( 'wide', $row['attributes']['align'] );
		$this->assertStringContainsString( 'row', $row['attributes']['className'] );
		$this->assertSame( 'min(80%, 1200px)', $row['attributes']['layout']['contentSize'] );
		$this->assertSame( 'min(80%, 600px)', $row['attributes']['style']['@tablet']['layout']['contentSize'] );
		$this->assertSame( 'core/columns', $row['innerBlocks'][0]['name'] );
		$this->assertCount( 2, $row['innerBlocks'][0]['innerBlocks'] );

		$plain = $this->specs( '[et_pb_section specialty="on"][et_pb_column type="1_2"][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_section]' );

		$this->assertSame( 'core/columns', $plain[0]['innerBlocks'][0]['name'] );
	}

	/**
	 * An old specialty section's custom width is the width of its row.
	 *
	 * @return void
	 */
	public function test_old_section_width_sizes_the_specialty_row(): void {
		$specs = $this->specs( '[et_pb_section specialty="on" use_custom_width="on" custom_width_px="900px"][et_pb_column type="1_2"][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_section]' );

		$this->assertSame( 'min(80%, 900px)', $specs[0]['innerBlocks'][0]['attributes']['layout']['contentSize'] );
	}

	/**
	 * An old row's settings per column move to its columns: background,
	 * padding, class and parallax. A column's own padding wins.
	 *
	 * @return void
	 */
	public function test_row_column_settings_move_to_columns(): void {
		$specs   = $this->specs( $this->section( '[et_pb_row background_color_1="#112233" padding_top_1="10px" padding_1_tablet="5px|||" padding_1_last_edited="on|tablet" module_class_1="lorem" bg_img_2="https://example.org/a.jpg" background_position_2="top_left" padding_left_2="20px"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2" custom_padding="1px|||"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );
		$columns = $this->find( $specs, 'core/column' );

		$this->assertSame( '#112233', $columns[0]['attributes']['style']['color']['background'] );
		$this->assertSame( '10px', $columns[0]['attributes']['style']['spacing']['padding']['top'] );
		$this->assertSame( '5px', $columns[0]['attributes']['style']['@tablet']['spacing']['padding']['top'] );
		$this->assertStringContainsString( 'lorem', $columns[0]['attributes']['className'] );
		$this->assertSame( 'https://example.org/a.jpg', $columns[1]['attributes']['style']['background']['backgroundImage']['url'] );
		$this->assertSame( 'left top', $columns[1]['attributes']['style']['background']['backgroundPosition'] );
		$this->assertSame( '1px', $columns[1]['attributes']['style']['spacing']['padding']['top'] );
		$this->assertArrayNotHasKey( 'left', $columns[1]['attributes']['style']['spacing']['padding'] );
	}

	/**
	 * A row's per-column hover color and its switch move to the column, and
	 * the switch is the background group's switch that Divi reads.
	 *
	 * @return void
	 */
	public function test_row_column_hover_color_moves_to_columns(): void {
		$specs   = $this->specs( $this->section( '[et_pb_row background_color_1="#223344" background_color_1__hover="#112233" background_color_1__hover_enabled="on|hover"][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );
		$columns = $this->find( $specs, 'core/column' );

		$this->assertSame( '#223344', $columns[0]['attributes']['style']['color']['background'] );
		$this->assertStringContainsString( '#112233', wp_json_encode( $columns[0]['attributes']['style'][':hover']['color']['background'] ) );
	}

	/**
	 * A row saved with Divi 3.25 or later keeps no settings per column.
	 *
	 * @return void
	 */
	public function test_new_row_keeps_no_column_settings(): void {
		$row = new Node(
			'et_pb_row',
			[
				'_builder_version' => '3.25',
				'bg_img_1'         => 'https://example.org/a.jpg',
			]
		);

		$row->children[] = new Node( 'et_pb_column', [ 'type' => '4_4' ] );

		Migrations::apply( $row );

		$this->assertSame( 'https://example.org/a.jpg', $row->attrs['bg_img_1'] );
		$this->assertArrayNotHasKey( 'background_image', $row->children[0]->attrs );
	}

	/**
	 * A row saved with Divi 3.25 or later gives its columns no padding from
	 * its padding settings per column, as in Divi. A specialty section
	 * gives its columns that padding with any version.
	 *
	 * @return void
	 */
	public function test_new_row_column_padding_is_not_applied(): void {
		$columns = $this->find( $this->specs( $this->section( '[et_pb_row padding_top_1="40px" padding_bottom_1="40px" _builder_version="4.9.11"][et_pb_column type="1_2" _builder_version="4.9.11"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2" _builder_version="4.9.11"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) ), 'core/column' );

		$this->assertArrayNotHasKey( 'padding', $columns[0]['attributes']['style']['spacing'] ?? [] );

		$old = $this->find( $this->specs( $this->section( '[et_pb_row padding_top_1="40px"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) ), 'core/column' );

		$this->assertSame( '40px', $old[0]['attributes']['style']['spacing']['padding']['top'] );

		$specialty = $this->find( $this->specs( '[et_pb_section specialty="on" padding_top_1="40px" _builder_version="4.9.11"][et_pb_column type="1_2" _builder_version="4.9.11"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2" _builder_version="4.9.11"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_section]' ), 'core/column' );

		$this->assertSame( '40px', $specialty[0]['attributes']['style']['spacing']['padding']['top'] );

		$responsive = $this->find( $this->specs( '[et_pb_section specialty="on" padding_top_1="10px" padding_1_tablet="40px|||" padding_1_phone="|||20px" padding_1_last_edited="on|phone" padding_2_tablet="40px|||" padding_2_last_edited="off|desktop"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_section]' ), 'core/column' );
		$style      = $responsive[0]['attributes']['style'];

		$this->assertSame( '10px', $style['spacing']['padding']['top'] );
		$this->assertSame( [ 'top' => '40px' ], $style['@tablet']['spacing']['padding'] );
		$this->assertSame(
			[
				'left' => '20px',
				'top'  => '40px',
			],
			$style['@mobile']['spacing']['padding']
		);
		$this->assertArrayNotHasKey( '@tablet', $responsive[1]['attributes']['style'] ?? [] );
	}

	/**
	 * A parallax background image is fixed, covers the block and sits at the
	 * top centre, with either parallax method.
	 *
	 * @return void
	 */
	public function test_parallax_background_is_fixed(): void {
		foreach ( [ 'on', 'off' ] as $method ) {
			$specs      = $this->specs( '[et_pb_section background_image="https://example.org/a.jpg" background_size="contain" background_position="bottom_left" parallax="on" parallax_method="' . $method . '"][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );
			$background = $specs[0]['attributes']['style']['background'];

			$this->assertSame( [ 'fixed', 'cover', 'center top', 'no-repeat' ], [ $background['backgroundAttachment'], $background['backgroundSize'], $background['backgroundPosition'], $background['backgroundRepeat'] ], $method );
		}

		$still = $this->specs( '[et_pb_section background_image="https://example.org/a.jpg"][/et_pb_section]' );

		$this->assertArrayNotHasKey( 'backgroundAttachment', $still[0]['attributes']['style']['background'] );
	}

	/**
	 * Without equal column heights, a column with a background is as tall as
	 * its content, as Divi's floated columns are.
	 *
	 * @return void
	 */
	public function test_columns_without_equal_heights_align_to_the_top(): void {
		$row = '[et_pb_row%s][et_pb_column type="1_2" background_color="#112233"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row]';

		$columns = $this->find( $this->specs( $this->section( sprintf( $row, '' ) ) ), 'core/column' );

		$this->assertSame( 'top', $columns[0]['attributes']['verticalAlignment'] );
		$this->assertArrayNotHasKey( 'verticalAlignment', $columns[1]['attributes'] );

		$equal = $this->find( $this->specs( $this->section( sprintf( $row, ' make_equal="on"' ) ) ), 'core/column' );

		$this->assertArrayNotHasKey( 'verticalAlignment', $equal[0]['attributes'] );
	}

	/**
	 * Custom CSS of a section, a row and a column goes into the block's
	 * custom CSS, with Divi's line breaks.
	 *
	 * @return void
	 */
	public function test_custom_css(): void {
		$specs = $this->specs( '[et_pb_section custom_css_main_element="color: #112233;||margin: 0;"][et_pb_row custom_css_before="content: \'\';" custom_css_after="display: none;"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2" custom_css_main_element="opacity: 0.5;"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertSame( "color: #112233;\nmargin: 0;", $specs[0]['attributes']['style']['css'] );
		$this->assertSame( "&::before {\ncontent: '';\n}\n&::after {\ndisplay: none;\n}", $specs[0]['innerBlocks'][0]['attributes']['style']['css'] );
		$this->assertSame( 'opacity: 0.5;', $this->find( $specs, 'core/column' )[1]['attributes']['style']['css'] );
	}

	/**
	 * An old section with a transparent background has no background color.
	 *
	 * @return void
	 */
	public function test_old_transparent_section(): void {
		$section = new Node(
			'et_pb_section',
			[
				'transparent_background' => 'on',
				'background_color'       => '#112233',
			]
		);

		Migrations::apply( $section );

		$this->assertSame( 'rgba(255,255,255,0)', $section->attrs['background_color'] );

		$specs = $this->specs( '[et_pb_section transparent_background="on" background_color="#112233"][/et_pb_section]' );

		$this->assertSame( '', $specs[0]['attributes']['style']['color']['background'] ?? '' );

		$new = $this->specs( '[et_pb_section transparent_background="on" background_color="#112233" _builder_version="4.9.11"][/et_pb_section]' );

		$this->assertSame( '#112233', $new[0]['attributes']['style']['color']['background'] );
	}

	/**
	 * An image with another alignment on tablets or phones sits in a
	 * vertical flex Group that places it per viewport.
	 *
	 * @return void
	 */
	public function test_image_alignment_per_viewport(): void {
		$specs = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="right" align_tablet="center" align_last_edited="on|tablet" _builder_version="4.9.11"][/et_pb_image]' ) );
		$group = $this->find( $specs, 'core/group' )[2];
		$image = $this->find( $specs, 'core/image' )[0];

		$this->assertSame(
			[
				'type'           => 'flex',
				'orientation'    => 'vertical',
				'justifyContent' => 'right',
			],
			$group['attributes']['layout']
		);
		$this->assertSame( 'center', $group['attributes']['style']['@tablet']['layout']['justifyContent'] );
		$this->assertSame( 'center', $group['attributes']['style']['@mobile']['layout']['justifyContent'] );
		$this->assertArrayNotHasKey( 'align', $image['attributes'] );

		$plain = $this->find( $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="center" align_tablet="center" align_last_edited="on|tablet"][/et_pb_image]' ) ), 'core/image' )[0];

		$this->assertSame( 'center', $plain['attributes']['align'] );
	}

	/**
	 * An image saved before Divi 3.23 that is always centred on mobile is
	 * centred on tablets and phones.
	 *
	 * @return void
	 */
	public function test_old_image_centred_on_mobile(): void {
		$specs = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" always_center_on_mobile="on"][/et_pb_image]' ) );
		$group = $this->find( $specs, 'core/group' )[2];

		$this->assertSame( 'left', $group['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'center', $group['attributes']['style']['@tablet']['layout']['justifyContent'] );

		$off = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" always_center_on_mobile="off"][/et_pb_image]' ) );

		$this->assertSame( 'core/image', $off[0]['innerBlocks'][0]['innerBlocks'][0]['name'] );
	}

	/**
	 * Without bottom space, an image has no bottom margin. On tablets and
	 * phones, bottom space on gives 30px.
	 *
	 * @return void
	 */
	public function test_image_bottom_space(): void {
		$image = $this->find( $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" show_bottom_space="off" show_bottom_space_tablet="on" show_bottom_space_last_edited="on|tablet" _builder_version="4.9.11"][/et_pb_image]' ) ), 'core/image' )[0];

		$this->assertSame( '0', $image['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $image['attributes']['style']['@tablet']['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $image['attributes']['style']['@mobile']['spacing']['margin']['bottom'] );

		$sticky = $this->find( $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" sticky="on"][/et_pb_image]' ) ), 'core/image' )[0];

		$this->assertSame( '0', $sticky['attributes']['style']['spacing']['margin']['bottom'] );

		$wrapped = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" show_bottom_space="off" background_color="#112233" _builder_version="4.9.11"][/et_pb_image]' ) );
		$wrapper = $wrapped[0]['innerBlocks'][0]['innerBlocks'][0];

		$this->assertSame( 'core/group', $wrapper['name'] );
		$this->assertSame( '0', $wrapper['attributes']['style']['spacing']['margin']['bottom'] );
	}

	/**
	 * A row that sets only its width or only its maximum width keeps Divi's
	 * default of the other: 80% wide, at most the site's content width.
	 *
	 * @return void
	 */
	public function test_row_size_keeps_divi_defaults(): void {
		$row = '[et_pb_row %s][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row]';

		$width = $this->specs( $this->section( sprintf( $row, 'width="90%" width_tablet="70%" width_last_edited="on|tablet"' ) ) )[0]['innerBlocks'][0];

		$this->assertSame( 'min(90%, 1080px)', $width['attributes']['layout']['contentSize'] );
		$this->assertSame( 'min(70%, 1080px)', $width['attributes']['style']['@tablet']['layout']['contentSize'] );

		$both = $this->specs( $this->section( sprintf( $row, 'width="90%" max_width="900px"' ) ) )[0]['innerBlocks'][0];

		$this->assertSame( 'min(90%, 900px)', $both['attributes']['layout']['contentSize'] );

		update_option( 'et_divi', [ 'content_width' => '1280' ] );

		$site = $this->specs( $this->section( sprintf( $row, 'width="90%"' ) ) )[0]['innerBlocks'][0];

		$this->assertSame( 'min(90%, 1280px)', $site['attributes']['layout']['contentSize'] );
	}

	/**
	 * A left or right image does not float. A right image sits at the right
	 * of a flex Group, a left image needs no alignment, and a centred image
	 * keeps the core alignment.
	 *
	 * @return void
	 */
	public function test_image_left_and_right_do_not_float(): void {
		$right = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="right"][/et_pb_image]' ) );
		$group = $this->find( $right, 'core/group' )[2];

		$this->assertSame( 'right', $group['attributes']['layout']['justifyContent'] );
		$this->assertArrayNotHasKey( '@tablet', $group['attributes']['style'] );
		$this->assertArrayNotHasKey( 'align', $this->find( $right, 'core/image' )[0]['attributes'] );

		$left = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="left"][/et_pb_image]' ) );

		$this->assertSame( 'core/image', $left[0]['innerBlocks'][0]['innerBlocks'][0]['name'] );
		$this->assertArrayNotHasKey( 'align', $left[0]['innerBlocks'][0]['innerBlocks'][0]['attributes'] );

		$center = $this->find( $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="center"][/et_pb_image]' ) ), 'core/image' )[0];

		$this->assertSame( 'center', $center['attributes']['align'] );
	}

	/**
	 * An image module with a width sits on the side of its image alignment,
	 * and on the left without one. A module alignment wins.
	 *
	 * @return void
	 */
	public function test_image_module_position(): void {
		$position = function ( string $attrs ): string {
			$specs = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" max_width="300px" ' . $attrs . '][/et_pb_image]' ) );

			return $specs[0]['innerBlocks'][0]['innerBlocks'][0]['attributes']['layout']['justifyContent'];
		};

		$this->assertSame( 'left', $position( '' ) );
		$this->assertSame( 'center', $position( 'align="center"' ) );
		$this->assertSame( 'right', $position( 'align="right"' ) );
		$this->assertSame( 'left', $position( 'align="left"' ) );
		$this->assertSame( 'left', $position( 'align="right" module_alignment="left"' ) );

		$tablet = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" max_width="300px" align="right" align_tablet="center" align_last_edited="on|tablet"][/et_pb_image]' ) )[0]['innerBlocks'][0]['innerBlocks'][0];

		$this->assertSame( 'center', $tablet['attributes']['style']['@tablet']['layout']['justifyContent'] );
	}

	/**
	 * The theme kit lets the Column block show a background image.
	 *
	 * @return void
	 */
	public function test_kit_adds_column_background_support(): void {
		require_once S3S_DIVI_MIGRATION_PATH . 'kit/php/ColumnBackground.php';

		$kit = new \DiviCompat\ColumnBackground();

		$column = $kit->add_support(
			[
				'name'     => 'core/column',
				'supports' => [ 'color' => [ 'gradients' => true ] ],
			]
		);

		$this->assertTrue( $column['supports']['background']['backgroundImage'] );
		$this->assertTrue( $column['supports']['background']['backgroundSize'] );
		$this->assertTrue( $column['supports']['color']['gradients'] );
		$this->assertSame( [ 'name' => 'core/group' ], $kit->add_support( [ 'name' => 'core/group' ] ) );
	}

	/**
	 * A row with Divi's default width and maximum width is a row without a
	 * width of its own, so percentages in its modules use the row's width.
	 *
	 * @return void
	 */
	public function test_row_with_the_default_size_has_no_size(): void {
		$row = fn( string $attrs ) => $this->specs( '[et_pb_section][et_pb_row ' . $attrs . '][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' )[0]['innerBlocks'][0]['attributes'];

		$plain = $row( '' );

		$this->assertSame( $plain, $row( 'width="80%" max_width="1080px"' ) );
		$this->assertSame( $plain, $row( 'width="80%"' ) );
		$this->assertSame( 'wide', $row( 'width="80%" max_width="1080px" module_alignment="left"' )['align'] );
		$this->assertSame( 'wide', $row( 'width="80%" max_width="1080px" max_width_phone="200px" max_width_last_edited="on|phone"' )['align'] );

		update_option( 'et_divi', [ 'content_width' => '1200' ] );

		$this->assertSame( 'wide', $row( 'width="80%" max_width="1080px"' )['align'] );
		$this->assertArrayNotHasKey( 'align', $row( 'width="80%" max_width="1200px"' ) );
	}

	/**
	 * A maximum width of `none` removes Divi's default maximum width, and
	 * the default width stays.
	 *
	 * @return void
	 */
	public function test_max_width_none_removes_the_default_maximum(): void {
		$section = $this->specs( '[et_pb_section specialty="on" inner_width="auto" inner_max_width="none"][et_pb_column type="1_2"][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_section]' );
		$row     = $this->specs( $this->section( '[et_pb_row max_width="none"][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row]' ) );

		$this->assertSame( '80%', $section[0]['innerBlocks'][0]['attributes']['layout']['contentSize'] );
		$this->assertSame( '80%', $row[0]['innerBlocks'][0]['attributes']['layout']['contentSize'] );
	}

	/**
	 * The top margin of an image that a Group places goes on the Group, so
	 * it collapses with the space around the Group.
	 *
	 * @return void
	 */
	public function test_aligned_image_top_margin_goes_on_the_group(): void {
		$specs = $this->specs( $this->page( '[et_pb_image src="https://example.org/a.jpg" align="right" custom_margin="-20px||10px||" custom_margin_tablet="-10px||10px||" custom_margin_last_edited="on|tablet" _builder_version="4.9.11"][/et_pb_image]' ) );
		$image = $this->find( $specs, 'core/image' )[0]['attributes']['style'] ?? [];
		$group = array_values( array_filter( $this->find( $specs, 'core/group' ), fn( array $spec ) => 'vertical' === ( $spec['attributes']['layout']['orientation'] ?? '' ) ) )[0]['attributes']['style'];

		$this->assertSame( '-20px', $group['spacing']['margin']['top'] );
		$this->assertSame( '-10px', $group['@tablet']['spacing']['margin']['top'] );
		$this->assertArrayNotHasKey( 'top', $image['spacing']['margin'] );
		$this->assertArrayNotHasKey( 'top', $image['@tablet']['spacing']['margin'] ?? [] );
	}

	/**
	 * A centred Text or Search module saved before Divi 3.0.74 is centred in
	 * its column too, unless it has its own alignment.
	 *
	 * @return void
	 */
	public function test_old_centred_module_is_centred_in_its_column(): void {
		$justify = function ( string $attrs, string $tag = 'et_pb_text' ): string {
			$specs = $this->specs( $this->page( "[{$tag} max_width=\"610px\" {$attrs}]<p>Lorem ipsum.</p>[/{$tag}]" ) );

			foreach ( $this->find( $specs, 'core/group' ) as $group ) {
				if ( '610px' === ( $group['attributes']['layout']['contentSize'] ?? '' ) ) {
					return $group['attributes']['layout']['justifyContent'];
				}
			}

			return '';
		};

		$this->assertSame( 'center', $justify( 'text_orientation="center" _builder_version="3.0.62"' ) );
		$this->assertSame( 'center', $justify( 'text_orientation="center"' ) );
		$this->assertSame( 'center', $justify( 'text_orientation="center" _builder_version="3.0.62"', 'et_pb_search' ) );
		$this->assertSame( 'left', $justify( 'text_orientation="center" _builder_version="3.0.74"' ) );
		$this->assertSame( 'left', $justify( 'text_orientation="right" _builder_version="3.0.62"' ) );
		$this->assertSame( 'right', $justify( 'text_orientation="center" module_alignment="right" _builder_version="3.0.62"' ) );
	}
}
