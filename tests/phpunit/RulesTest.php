<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Rules\Column;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Targets\Css;
use S3S\WP\DiviMigration\Targets\FormData;
use S3S\WP\DiviMigration\Targets\FormTarget;
use WP_UnitTestCase;

/**
 * Tests the conversion rules of single modules: Divi defaults that an absent
 * attribute stands for, and the attributes a module sets.
 */
class RulesTest extends WP_UnitTestCase {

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
	 * The dark background layout sets light text on a text module, unless the
	 * module sets a text color.
	 *
	 * @return void
	 */
	public function test_text_dark_layout_sets_light_text(): void {
		$dark = $this->specs( '[et_pb_text background_layout="dark"]<p>Lorem ipsum</p>[/et_pb_text]' );
		$own  = $this->specs( '[et_pb_text background_layout="dark" text_text_color="#112233"]<p>Lorem ipsum</p>[/et_pb_text]' );
		$none = $this->specs( '[et_pb_text]<p>Lorem ipsum</p>[/et_pb_text]' );

		$this->assertSame( $this->color( '#ffffff' ), $dark[0]['attributes']['style']['color']['text'] );
		$this->assertSame( '#112233', $own[0]['attributes']['style']['color']['text'] );
		$this->assertArrayNotHasKey( 'color', $none[0]['attributes']['style'] ?? [] );
	}

	/**
	 * The dark background layout reaches the other modules that have one,
	 * and a call to action is dark without the attribute.
	 *
	 * @return void
	 */
	public function test_dark_layout_on_other_modules(): void {
		$white = $this->color( '#ffffff' );

		$blurb = $this->specs( '[et_pb_blurb title="Lorem ipsum" background_layout="dark"]Lorem[/et_pb_blurb]' );
		$this->assertSame( $white, $blurb[0]['attributes']['style']['color']['text'] );

		$cta = $this->specs( '[et_pb_cta title="Lorem ipsum"]Lorem[/et_pb_cta]' );
		$this->assertSame( $white, $cta[0]['attributes']['style']['color']['text'] );

		$light_cta = $this->specs( '[et_pb_cta title="Lorem ipsum" background_layout="light"]Lorem[/et_pb_cta]' );
		$this->assertArrayNotHasKey( 'text', $light_cta[0]['attributes']['style']['color'] ?? [] );

		$testimonial = $this->specs( '[et_pb_testimonial author="Lorem" background_layout="dark"]Lorem[/et_pb_testimonial]' );
		$this->assertSame( $white, $testimonial[0]['attributes']['style']['color']['text'] );
		$this->assertSame( '1.5', $testimonial[0]['attributes']['style']['typography']['lineHeight'] );

		$number = $this->specs( '[et_pb_number_counter title="Lorem" number="10" background_layout="dark"][/et_pb_number_counter]' );
		$this->assertSame( $white, $number[0]['attributes']['style']['color']['text'] );

		$counters = $this->specs( '[et_pb_counters background_layout="dark"][et_pb_counter percent="40"]Lorem[/et_pb_counter][/et_pb_counters]' );
		$this->assertSame( $white, $counters[0]['attributes']['style']['color']['text'] );
	}

	/**
	 * A module on the dark background layout gets the theme kit class that
	 * makes its headings white, also with its own text color. A tablet or
	 * phone layout that differs from the next larger viewport adds its own
	 * class.
	 *
	 * @return void
	 */
	public function test_dark_layout_classes(): void {
		$class = fn( string $content ) => $this->specs( $content )[0]['attributes']['className'] ?? '';

		$this->assertSame( 'is-style-text has-divi-dark-layout', $class( '[et_pb_text background_layout="dark"]<h2>Lorem</h2>[/et_pb_text]' ) );
		$this->assertSame( 'is-style-text has-divi-dark-layout', $class( '[et_pb_text background_layout="dark" text_text_color="#112233"]<h2>Lorem</h2>[/et_pb_text]' ) );
		$this->assertSame( 'is-style-text', $class( '[et_pb_text]<h2>Lorem</h2>[/et_pb_text]' ) );
		$this->assertSame( 'is-style-text has-divi-dark-layout has-divi-light-layout-tablet', $class( '[et_pb_text background_layout="dark" background_layout_tablet="light" background_layout_last_edited="on|tablet"]<h2>Lorem</h2>[/et_pb_text]' ) );
		$this->assertSame( 'is-style-text has-divi-dark-layout-mobile', $class( '[et_pb_text background_layout="light" background_layout_tablet="light" background_layout_phone="dark" background_layout_last_edited="on|phone"]<h2>Lorem</h2>[/et_pb_text]' ) );
		$this->assertSame( 'is-style-text has-divi-dark-layout', $class( '[et_pb_cta title="Lorem"]Ipsum[/et_pb_cta]' ) );
		$this->assertSame( 'is-style-text', $class( '[et_pb_cta title="Lorem" background_layout="light"]Ipsum[/et_pb_cta]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_blurb title="Lorem" background_layout="dark"]Ipsum[/et_pb_blurb]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_testimonial author="Lorem" background_layout="dark"]Ipsum[/et_pb_testimonial]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_number_counter title="Lorem" number="10" background_layout="dark"][/et_pb_number_counter]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_counters background_layout="dark"][et_pb_counter percent="40"]Lorem[/et_pb_counter][/et_pb_counters]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_team_member name="Lorem" background_layout="dark"]Ipsum[/et_pb_team_member]' ) );
		$this->assertStringContainsString( 'has-divi-dark-layout', $class( '[et_pb_fullwidth_header title="Lorem"]Ipsum[/et_pb_fullwidth_header]' ) );
		$this->assertStringNotContainsString( 'has-divi-dark-layout', $class( '[et_pb_fullwidth_header title="Lorem" background_layout="light"]Ipsum[/et_pb_fullwidth_header]' ) );
	}

	/**
	 * A column gets the class of Divi's column type. An inner column of a
	 * specialty section takes Divi's type of the whole row.
	 *
	 * @return void
	 */
	public function test_column_type_class(): void {
		$classes = function ( string $content ): array {
			$columns = $this->find( $this->specs( $content ), 'core/column' );

			return array_map( fn( array $column ) => $column['attributes']['className'] ?? '', $columns );
		};

		$this->assertSame( [ 'is-divi-column-1-3', 'is-divi-column-2-3' ], $classes( '[et_pb_section][et_pb_row][et_pb_column type="1_3"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="2_3"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ) );
		$this->assertSame( [ 'is-divi-column-1-4 lorem-column', 'is-divi-column-3-4' ], $classes( '[et_pb_section][et_pb_row][et_pb_column type="1_4" module_class="lorem-column"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="3_4"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ) );

		$specialty = '[et_pb_section specialty="on"][et_pb_column type="1_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="3_4" specialty_columns="3"][et_pb_row_inner][et_pb_column_inner type="1_3"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column_inner][et_pb_column_inner type="1_3" saved_specialty_column_type="3_4"][et_pb_text]<p>Dolor</p>[/et_pb_text][/et_pb_column_inner][/et_pb_row_inner][et_pb_row_inner][et_pb_column_inner type="1_2"][et_pb_text]<p>Sit</p>[/et_pb_text][/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][/et_pb_section]';

		$this->assertSame( [ 'is-divi-column-1-4', 'is-divi-column-3-4', 'is-divi-column-1-4', 'is-divi-column-1-4', 'is-divi-column-3-8' ], $classes( $specialty ) );
	}

	/**
	 * A post grid has the kit class for Divi's grid title sizes. When the
	 * Divi site changes the heading size, a grid post title gets 0.6 times
	 * that size per viewport, unless the module sets a title size. A list
	 * keeps the theme's size.
	 *
	 * @return void
	 */
	public function test_blog_grid_title_size(): void {
		$grid    = '[et_pb_blog fullwidth="off"][/et_pb_blog]';
		$title   = fn( string $content ) => $this->find( $this->specs( $content ), 'core/post-title' )[0]['attributes']['style'] ?? [];
		$presets = Converter::create()->presets;

		$this->assertSame( 'is-divi-blog-grid', $this->find( $this->specs( $grid ), 'core/post-template' )[0]['attributes']['className'] );
		$this->assertArrayNotHasKey( 'typography', $title( $grid ) );

		update_option( 'et_divi', [ 'body_header_size' => '24' ] );

		$this->assertSame( $presets->font_size( '14px' ), $title( $grid )['typography']['fontSize'] );
		$this->assertArrayNotHasKey( 'typography', $title( $grid )['@tablet'] ?? [] );
		$this->assertArrayNotHasKey( 'typography', $title( '[et_pb_blog][/et_pb_blog]' ) );
		$this->assertSame( $presets->font_size( '20px' ), $title( '[et_pb_blog fullwidth="off" header_font_size="20px"][/et_pb_blog]' )['typography']['fontSize'] );

		update_option(
			'et_divi',
			[
				'body_header_size'        => '24',
				'tablet_header_font_size' => '20',
				'phone_header_font_size'  => '18',
			]
		);

		$sizes = $title( $grid );

		$this->assertSame( $presets->font_size( '14px' ), $sizes['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '12px' ), $sizes['@tablet']['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '10px' ), $sizes['@mobile']['typography']['fontSize'] );

		update_option( 'et_divi', [ 'tablet_header_font_size' => '20' ] );

		$sizes = $title( $grid );

		$this->assertArrayNotHasKey( 'fontSize', $sizes['typography'] ?? [] );
		$this->assertSame( $presets->font_size( '12px' ), $sizes['@tablet']['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '12px' ), $sizes['@mobile']['typography']['fontSize'] );
	}

	/**
	 * Divi's customizer size for grid and narrow list titles applies only to
	 * h2. A title of another level keeps the theme's size for its level.
	 *
	 * @return void
	 */
	public function test_blog_title_size_applies_only_to_h2(): void {
		update_option( 'et_divi', [ 'body_header_size' => '40' ] );

		$title = fn( string $content ) => $this->find( $this->specs( $content ), 'core/post-title' )[0]['attributes'];
		$list  = '[et_pb_section][et_pb_row][et_pb_column type="1_3"][et_pb_blog header_level="h4"][/et_pb_blog][/et_pb_column][et_pb_column type="2_3"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

		$this->assertSame( Converter::create()->presets->font_size( '24px' ), $title( '[et_pb_blog fullwidth="off" header_level="h2"][/et_pb_blog]' )['style']['typography']['fontSize'] );

		$grid = $title( '[et_pb_blog fullwidth="off" header_level="h3"][/et_pb_blog]' );

		$this->assertSame( 3, $grid['level'] );
		$this->assertArrayNotHasKey( 'typography', $grid['style'] ?? [] );
		$this->assertSame( 4, $title( $list )['level'] );
		$this->assertArrayNotHasKey( 'typography', $title( $list )['style'] ?? [] );
	}

	/**
	 * When the Divi site changes the heading size, a list post title in a
	 * column of Divi type 1/3 or 1/4 gets 0.6 times that size per viewport,
	 * also as an inner column of that type in the whole row. A list in a
	 * wider column keeps the theme's size.
	 *
	 * @return void
	 */
	public function test_blog_list_title_size_in_narrow_columns(): void {
		$list    = '[et_pb_blog][/et_pb_blog]';
		$row     = fn( string $type, string $other ) => '[et_pb_section][et_pb_row][et_pb_column type="' . $type . '"]' . $list . '[/et_pb_column][et_pb_column type="' . $other . '"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
		$inner   = '[et_pb_section specialty="on"][et_pb_column type="1_2" specialty_columns="2"][et_pb_row_inner][et_pb_column_inner type="1_2"]' . $list . '[/et_pb_column_inner][et_pb_column_inner type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_section]';
		$title   = fn( string $content ) => $this->find( $this->specs( $content ), 'core/post-title' )[0]['attributes']['style'] ?? [];
		$presets = Converter::create()->presets;

		$this->assertArrayNotHasKey( 'typography', $title( $row( '1_3', '2_3' ) ) );

		update_option(
			'et_divi',
			[
				'body_header_size'        => '24',
				'tablet_header_font_size' => '20',
			]
		);

		foreach ( [ $row( '1_3', '2_3' ), $row( '1_4', '3_4' ), $inner ] as $content ) {
			$sizes = $title( $content );

			$this->assertSame( $presets->font_size( '14px' ), $sizes['typography']['fontSize'] );
			$this->assertSame( $presets->font_size( '12px' ), $sizes['@tablet']['typography']['fontSize'] );
		}

		$this->assertArrayNotHasKey( 'typography', $title( $row( '1_2', '1_2' ) ) );
		$this->assertArrayNotHasKey( 'typography', $title( $list ) );
		$this->assertSame( $presets->font_size( '20px' ), $title( str_replace( '[et_pb_blog]', '[et_pb_blog header_font_size="20px"]', $row( '1_3', '2_3' ) ) )['typography']['fontSize'] );
	}

	/**
	 * Divi's class types of the columns around a module map an inner column
	 * to its type in the whole row.
	 *
	 * @return void
	 */
	public function test_column_class_types(): void {
		$this->assertSame( [ '1_3' ], Column::class_types( [ '1_3' ] ) );
		$this->assertSame( [ '1_2', '1_4' ], Column::class_types( [ '1_2', '1_2' ] ) );
		$this->assertSame( [ '3_4', '3_8' ], Column::class_types( [ '3_4', '1_2' ] ) );
		$this->assertSame( [ '2_3', '4_4' ], Column::class_types( [ '2_3', '1_1' ] ) );
	}

	/**
	 * A toggle reads its title settings from `title_*`, and the open title
	 * color falls back to the title color.
	 *
	 * @return void
	 */
	public function test_toggle_reads_title_settings(): void {
		$specs = $this->specs( '[et_pb_toggle title="Lorem ipsum" title_level="h3" title_font_size="30px" toggle_font_size="12px" title_text_color="#111111" open_toggle_text_color="#222222"]Lorem[/et_pb_toggle]' );

		$headings = $this->find( $specs, 'core/accordion-heading' );
		$items    = $this->find( $specs, 'core/accordion-item' );

		$this->assertCount( 1, $headings );
		$this->assertSame( 3, $headings[0]['attributes']['level'] );
		$this->assertSame( '30px', $headings[0]['attributes']['style']['typography']['fontSize'] );

		$css = $items[0]['attributes']['style']['css'];

		$this->assertStringContainsString( 'color: #111111;', $css );
		$this->assertStringContainsString( '&.is-open .wp-block-accordion-heading { color: #222222; }', $css );
	}

	/**
	 * Without a state color or a title color, a toggle and an accordion get
	 * Divi's title colors: #666 when closed and #333 when open. Both
	 * accordion targets write them.
	 *
	 * @return void
	 */
	public function test_accordion_default_title_colors(): void {
		$closed = sprintf( '& %%s { color: %s; }', Css::color( $this->color( '#666666' ) ) );
		$open   = sprintf( '&.is-open %%s { color: %s; }', Css::color( $this->color( '#333333' ) ) );

		$toggle    = $this->find( $this->specs( '[et_pb_toggle title="Lorem ipsum"]Lorem[/et_pb_toggle]' ), 'core/accordion-item' );
		$accordion = $this->find( $this->specs( '[et_pb_accordion][et_pb_accordion_item title="Lorem"]Lorem[/et_pb_accordion_item][/et_pb_accordion]' ), 'core/accordion-item' );

		foreach ( [ $toggle, $accordion ] as $items ) {
			$this->assertStringContainsString( sprintf( $closed, '.wp-block-accordion-heading' ), $items[0]['attributes']['style']['css'] );
			$this->assertStringContainsString( sprintf( $open, '.wp-block-accordion-heading' ), $items[0]['attributes']['style']['css'] );
		}

		$map = Map::from_array( [ 'targets' => [ 'accordion' => 'outstand-accordion' ] ] );

		$this->assertInstanceOf( Map::class, $map );

		$outstand = Converter::create( $map )->convert_content( '[et_pb_toggle title="Lorem ipsum"]Lorem[/et_pb_toggle]' );
		$item     = $this->find( $outstand, 'outstand/accordion-item' );

		$this->assertCount( 1, $item );
		$this->assertStringContainsString( sprintf( $closed, '.wp-block-outstand-accordion-header' ), $item[0]['attributes']['style']['css'] );
		$this->assertStringContainsString( sprintf( $open, '.wp-block-outstand-accordion-header' ), $item[0]['attributes']['style']['css'] );

		// A title color goes to both states, and a state color wins over it.
		$styled = $this->find( $this->specs( '[et_pb_toggle title="Lorem ipsum" title_text_color="#111111" closed_toggle_text_color="#222222"]Lorem[/et_pb_toggle]' ), 'core/accordion-item' );
		$css    = $styled[0]['attributes']['style']['css'];

		$this->assertStringContainsString( '& .wp-block-accordion-heading { color: #222222; }', $css );
		$this->assertStringContainsString( '&.is-open .wp-block-accordion-heading { color: #111111; }', $css );
	}

	/**
	 * In a column, accordion items are spaced like modules: half the row gap,
	 * as a share of the column, and 30px on tablets and phones. Outside a
	 * column they keep Divi's 10px.
	 *
	 * @return void
	 */
	public function test_accordion_item_gap(): void {
		$accordion = '[et_pb_accordion][et_pb_accordion_item title="Lorem"]Lorem[/et_pb_accordion_item][/et_pb_accordion]';

		$full = $this->find( $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]' . $accordion . '[/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/accordion' )[0]['attributes']['style'];
		$half = $this->find( $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="1_2"]' . $accordion . '[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/accordion' )[0]['attributes']['style'];
		$bare = $this->find( $this->specs( $accordion ), 'core/accordion' )[0]['attributes']['style'];

		$this->assertSame( '2.75%', $full['spacing']['blockGap'] );
		$this->assertSame( '30px', $full['@tablet']['spacing']['blockGap'] );
		$this->assertSame( '30px', $full['@mobile']['spacing']['blockGap'] );
		$this->assertSame( '5.82%', $half['spacing']['blockGap'] );
		$this->assertSame( '10px', $bare['spacing']['blockGap'] );
		$this->assertArrayNotHasKey( '@tablet', $bare );
	}

	/**
	 * An accordion reads `toggle_*` settings, and the open title color falls
	 * back to the title color when `open_toggle_text_color` is missing.
	 *
	 * @return void
	 */
	public function test_accordion_open_title_color(): void {
		$specs = $this->specs( '[et_pb_accordion toggle_level="h2" toggle_text_color="#111111"][et_pb_accordion_item title="Lorem ipsum"]Lorem[/et_pb_accordion_item][/et_pb_accordion]' );

		$items   = $this->find( $specs, 'core/accordion-item' );
		$heading = $this->find( $specs, 'core/accordion-heading' );

		$this->assertSame( 2, $heading[0]['attributes']['level'] );
		$this->assertStringContainsString( '&.is-open .wp-block-accordion-heading { color: #111111; }', $items[0]['attributes']['style']['css'] );
	}

	/**
	 * A toggle without border settings gets Divi's border, and a width alone
	 * takes Divi's color and style.
	 *
	 * @return void
	 */
	public function test_accordion_border_defaults(): void {
		$default = $this->find( $this->specs( '[et_pb_toggle title="Lorem ipsum"]Lorem[/et_pb_toggle]' ), 'core/accordion-item' );
		$width   = $this->find( $this->specs( '[et_pb_toggle title="Lorem ipsum" border_width_all="3px"]Lorem[/et_pb_toggle]' ), 'core/accordion-item' );

		$expected = [
			'width' => '1px',
			'style' => 'solid',
			'color' => $this->color( '#d9d9d9' ),
		];

		$this->assertSame( $expected, $default[0]['attributes']['style']['border']['top'] );
		$this->assertSame(
			[
				'width' => '3px',
				'style' => 'solid',
				'color' => $this->color( '#d9d9d9' ),
			],
			$width[0]['attributes']['style']['border']['left']
		);
	}

	/**
	 * A blog shows the author and the pagination unless they are off.
	 *
	 * @return void
	 */
	public function test_blog_author_and_pagination_default_on(): void {
		$defaults = $this->specs( '[et_pb_blog][/et_pb_blog]' );
		$off      = $this->specs( '[et_pb_blog show_author="off" show_pagination="off"][/et_pb_blog]' );

		$this->assertCount( 1, $this->find( $defaults, 'core/post-author-name' ) );
		$this->assertCount( 1, $this->find( $defaults, 'core/query-pagination' ) );
		$this->assertCount( 0, $this->find( $off, 'core/post-author-name' ) );
		$this->assertCount( 0, $this->find( $off, 'core/query-pagination' ) );
	}

	/**
	 * Without WP-PageNavi, a blog's page links are the previous and next
	 * links at both ends. With it, as Divi prints the plugin's links, they
	 * are the previous arrow, the page numbers and the next arrow at the
	 * right, with the class that the theme kit styles.
	 *
	 * The test loads the WP-PageNavi double after the first check, so later
	 * tests in the same run see the plugin as active.
	 *
	 * @return void
	 */
	public function test_blog_pagination_with_pagenavi(): void {
		$names = fn( array $pagination ) => array_column( $pagination['innerBlocks'], 'name' );

		if ( ! function_exists( 'wp_pagenavi' ) ) {
			$plain = $this->find( $this->specs( '[et_pb_blog][/et_pb_blog]' ), 'core/query-pagination' )[0];

			$this->assertSame( [ 'core/query-pagination-previous', 'core/query-pagination-next' ], $names( $plain ) );
			$this->assertSame( 'space-between', $plain['attributes']['layout']['justifyContent'] );
			$this->assertArrayNotHasKey( 'className', $plain['attributes'] );
		}

		require_once __DIR__ . '/stubs/wp-pagenavi.php';

		$converter  = Converter::create();
		$specs      = $converter->convert_content( '[et_pb_blog posts_number="12"][/et_pb_blog]' );
		$pagination = $this->find( $specs, 'core/query-pagination' )[0];

		$this->assertSame( [ 'core/query-pagination-previous', 'core/query-pagination-numbers', 'core/query-pagination-next' ], $names( $pagination ) );
		$this->assertSame( 'chevron', $pagination['attributes']['paginationArrow'] );
		$this->assertFalse( $pagination['attributes']['showLabel'] );
		$this->assertSame( 'is-divi-pagenavi', $pagination['attributes']['className'] );
		$this->assertSame( 'right', $pagination['attributes']['layout']['justifyContent'] );

		$markup = $converter->serializer()->serialize( $specs );

		$this->assertMatchesRegularExpression( '/<!-- wp:query-pagination \{[^}]*"paginationArrow":"chevron","showLabel":false/', $markup );
		$this->assertStringContainsString( '<!-- wp:query-pagination-numbers /-->', $markup );
		$this->assertStringContainsString( 'is-divi-pagenavi', $markup );
	}

	/**
	 * A post title shows the featured image, the author and the comments
	 * count unless they are off.
	 *
	 * @return void
	 */
	public function test_post_title_defaults(): void {
		$defaults = $this->specs( '[et_pb_post_title][/et_pb_post_title]' );
		$off      = $this->specs( '[et_pb_post_title featured_image="off" author="off" comments="off"][/et_pb_post_title]' );

		$this->assertCount( 1, $this->find( $defaults, 'core/post-featured-image' ) );
		$this->assertCount( 1, $this->find( $defaults, 'core/post-author-name' ) );
		$this->assertCount( 1, $this->find( $defaults, 'core/post-comments-count' ) );
		$this->assertCount( 0, $this->find( $off, 'core/post-featured-image' ) );
		$this->assertCount( 0, $this->find( $off, 'core/post-author-name' ) );
		$this->assertCount( 0, $this->find( $off, 'core/post-comments-count' ) );
	}

	/**
	 * A slide inherits the slider's custom button styles, and its text is
	 * centered without a setting.
	 *
	 * @return void
	 */
	public function test_slider_inherits_button_styles_and_centers_text(): void {
		$specs = $this->specs( '[et_pb_slider custom_button="on" button_bg_color="#123456"][et_pb_slide heading="Lorem ipsum" button_text="Lorem" button_link="https://example.com"]Lorem[/et_pb_slide][/et_pb_slider]' );

		$button  = $this->find( $specs, 'core/button' );
		$heading = $this->find( $specs, 'core/heading' );
		$buttons = $this->find( $specs, 'core/buttons' );

		$this->assertCount( 1, $button );
		$this->assertSame( '#123456', $button[0]['attributes']['style']['color']['background'] );
		$this->assertSame( 'center', $heading[0]['attributes']['style']['typography']['textAlign'] );
		$this->assertSame( 'center', $buttons[0]['attributes']['layout']['justifyContent'] );
	}

	/**
	 * A slide without its own image switch takes the slider's, so the
	 * slider's `off` hides the slide's background image. A slide that sets
	 * the switch to `on` keeps its image.
	 *
	 * @return void
	 */
	public function test_slide_takes_the_slider_image_switch(): void {
		$slides = $this->slides( '[et_pb_slider background_enable_image="off"][et_pb_slide heading="Lorem" background_image="https://example.com/lorem-slide.png"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" background_enable_image="on" background_image="https://example.com/ipsum-slide.png"]Ipsum[/et_pb_slide][/et_pb_slider]' );

		$this->assertCount( 2, $slides );
		$this->assertStringNotContainsString( 'lorem-slide.png', (string) wp_json_encode( $slides[0] ) );
		$this->assertStringContainsString( 'ipsum-slide.png', (string) wp_json_encode( $slides[1] ) );
	}

	/**
	 * A slide takes each background setting of the slider when its own value
	 * is empty or the slide's default. A slide's own value that is not the
	 * default wins, and the slider's default value does not pass.
	 *
	 * @return void
	 */
	public function test_slide_takes_the_slider_background(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_slider background_color="#112233" background_image="https://example.com/lorem-slider.png" background_position="top_left" use_background_color_gradient="on"][et_pb_slide heading="Lorem" background_position="center"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" background_color="#445566" background_image="https://example.com/ipsum-slide.png" background_position="bottom_right"]Ipsum[/et_pb_slide][/et_pb_slider]' );
		$slides    = array_merge( $this->find( $specs, 'outstand/slide' ), $this->find( $specs, 'core/cover' ) );

		$this->assertCount( 2, $slides );

		$first  = (string) wp_json_encode( $slides[0] );
		$second = (string) wp_json_encode( $slides[1] );

		$this->assertStringContainsString( 'lorem-slider.png', $first );
		$this->assertStringContainsString( '"focalPoint":{"x":0,"y":0}', $first );
		$this->assertStringContainsString( 'ipsum-slide.png', $second );
		$this->assertStringNotContainsString( 'lorem-slider.png', $second );
		$this->assertStringContainsString( '"focalPoint":{"x":1,"y":1}', $second );
		$this->assertArrayHasKey( 'not converted: background gradient', $converter->report()['et_pb_slide'] );

		$colors = $this->specs( '[et_pb_slider background_color="#112233"][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" background_color="#445566"]Ipsum[/et_pb_slide][/et_pb_slider]' );
		$colors = array_merge( $this->find( $colors, 'outstand/slide' ), $this->find( $colors, 'core/cover' ) );

		$this->assertStringContainsString( wp_json_encode( $this->color( '#112233' ) ), (string) wp_json_encode( $colors[0] ) );
		$this->assertStringContainsString( wp_json_encode( $this->color( '#445566' ) ), (string) wp_json_encode( $colors[1] ) );
		$this->assertStringNotContainsString( wp_json_encode( $this->color( '#112233' ) ), (string) wp_json_encode( $colors[1] ) );
	}

	/**
	 * A slide without a background color setting, on a slider without one,
	 * gets the theme's accent color. An empty setting or a color switch that
	 * is off gives no color. The slide's color compares with the accent
	 * color with case.
	 *
	 * @return void
	 */
	public function test_slide_without_color_takes_the_accent_color(): void {
		$cover = fn( string $content ) => (string) wp_json_encode( $this->find( $this->specs( $content ), 'core/cover' ) );

		$this->assertStringContainsString( wp_json_encode( $this->color( '#7ebec5' ) ), $cover( '[et_pb_slider][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][/et_pb_slider]' ) );
		$this->assertStringNotContainsString( 'OverlayColor', $cover( '[et_pb_slider][et_pb_slide heading="Lorem" background_color=""]Lorem[/et_pb_slide][/et_pb_slider]' ) );
		$this->assertStringNotContainsString( 'OverlayColor', $cover( '[et_pb_slider][et_pb_slide heading="Lorem" background_enable_color="off"]Lorem[/et_pb_slide][/et_pb_slider]' ) );

		update_option( 'et_divi', [ 'accent_color' => '#445566' ] );

		$this->assertStringContainsString( wp_json_encode( $this->color( '#445566' ) ), $cover( '[et_pb_slider][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][/et_pb_slider]' ) );

		update_option( 'et_divi', [ 'accent_color' => '#AABBCC' ] );

		$slides = $this->find( $this->specs( '[et_pb_slider background_color="#112233"][et_pb_slide heading="Lorem" background_color="#AABBCC"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" background_color="#aabbcc"]Ipsum[/et_pb_slide][/et_pb_slider]' ), 'core/cover' );

		$this->assertStringContainsString( wp_json_encode( $this->color( '#112233' ) ), (string) wp_json_encode( $slides[0] ) );
		$this->assertStringContainsString( wp_json_encode( $this->color( '#aabbcc' ) ), (string) wp_json_encode( $slides[1] ) );
		$this->assertStringNotContainsString( wp_json_encode( $this->color( '#112233' ) ), (string) wp_json_encode( $slides[1] ) );
	}

	/**
	 * With the `outstand-carousel` target, a slide keeps its tablet, phone
	 * and hover backgrounds and its parallax, and takes the slider's when it
	 * has none. The `core-cover` target keeps the desktop background only.
	 *
	 * @return void
	 */
	public function test_slide_responsive_and_hover_background(): void {
		$content = '[et_pb_slider background_color_tablet="#223344" background_last_edited="on|tablet" parallax="on" background_image="https://example.com/lorem.png"][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" background_color="#445566" background_color_tablet="#556677" background_color_phone="#667788" background_last_edited="on|phone" background__hover_enabled="on|hover" background_color__hover="#778899" background_image_tablet="https://example.com/ipsum-tablet.png"]Ipsum[/et_pb_slide][/et_pb_slider]';
		$map     = Map::from_array( [ 'targets' => [ 'carousel' => 'outstand-carousel' ] ] );

		$this->assertInstanceOf( Map::class, $map );

		$converter = Converter::create( $map );
		$slides    = $this->find( $converter->convert_content( $content ), 'outstand/slide' );
		$first     = $slides[0]['attributes']['style'];
		$second    = $slides[1]['attributes']['style'];

		$this->assertSame( $this->color( '#7ebec5' ), $first['color']['background'] );
		$this->assertSame( $this->color( '#223344' ), $first['@tablet']['color']['background'] );
		$this->assertSame( $this->color( '#223344' ), $first['@mobile']['color']['background'] );
		$this->assertSame( 'fixed', $first['background']['backgroundAttachment'] );

		$this->assertSame( $this->color( '#445566' ), $second['color']['background'] );
		$this->assertSame( $this->color( '#556677' ), $second['@tablet']['color']['background'] );
		$this->assertSame( $this->color( '#667788' ), $second['@mobile']['color']['background'] );
		$this->assertSame( 'https://example.com/ipsum-tablet.png', $second['@tablet']['background']['backgroundImage']['url'] );
		$this->assertSame( $this->color( '#778899' ), $second[':hover']['color']['background'] );
		$this->assertArrayNotHasKey( 'not converted: parallax', $converter->report()['et_pb_slide'] ?? [] );

		$converter = Converter::create();
		$covers    = $this->find( $converter->convert_content( $content ), 'core/cover' );

		$this->assertCount( 2, $covers );
		$this->assertArrayNotHasKey( '@tablet', $covers[1]['attributes']['style'] );
		$this->assertArrayNotHasKey( ':hover', $covers[1]['attributes']['style'] );
		$this->assertArrayHasKey( 'not converted: parallax', $converter->report()['et_pb_slide'] );
	}

	/**
	 * A call to action without a background color gets the theme's accent
	 * color, and Divi's default accent color without the setting.
	 *
	 * @return void
	 */
	public function test_cta_uses_accent_color(): void {
		$content = '[et_pb_cta title="Lorem ipsum"]Lorem[/et_pb_cta]';

		$default = $this->specs( $content );
		$this->assertSame( $this->color( '#7ebec5' ), $default[0]['attributes']['style']['color']['background'] );

		update_option( 'et_divi', [ 'accent_color' => '#445566' ] );

		$custom = $this->specs( $content );
		$this->assertSame( '#445566', $custom[0]['attributes']['style']['color']['background'] );

		update_option( 'et_divi', 'not an array' );

		$corrupt = $this->specs( $content );
		$this->assertSame( $this->color( '#7ebec5' ), $corrupt[0]['attributes']['style']['color']['background'] );

		$own = $this->specs( '[et_pb_cta title="Lorem ipsum" background_color="#778899"]Lorem[/et_pb_cta]' );
		$this->assertSame( '#778899', $own[0]['attributes']['style']['color']['background'] );

		$off = $this->specs( '[et_pb_cta title="Lorem ipsum" use_background_color="off"]Lorem[/et_pb_cta]' );
		$this->assertArrayNotHasKey( 'background', $off[0]['attributes']['style']['color'] ?? [] );
	}

	/**
	 * A justified call to action title is left-aligned, and the report notes
	 * it.
	 *
	 * @return void
	 */
	public function test_cta_justified_title_is_left(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_cta title="Lorem ipsum" header_text_align="justified"]Lorem[/et_pb_cta]' );

		$this->assertSame( 'left', $this->find( $specs, 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );
		$this->assertSame( 1, $converter->report()['et_pb_cta']['justified text set to left'] );
	}

	/**
	 * A checkbox field without options becomes one option, labelled by the
	 * field title.
	 *
	 * @return void
	 */
	public function test_contact_form_checkbox_without_options(): void {
		$target = new class() implements FormTarget {
			/**
			 * Form the rule built.
			 *
			 * @var FormData|null
			 */
			public ?FormData $form = null;

			/**
			 * {@inheritDoc}
			 */
			public function blocks(): array {
				return [];
			}

			/**
			 * {@inheritDoc}
			 */
			public function build( FormData $form, bool $create = true ): ?array {
				$this->form = $form;
				return Spec::block( 'core/paragraph', [ 'content' => 'form' ] );
			}

			/**
			 * {@inheritDoc}
			 */
			public function error(): string {
				return '';
			}
		};

		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ) use ( $target ): array {
				$targets['form'] = [ 'test' => $target ];
				return $targets;
			}
		);

		$specs = $this->specs( '[et_pb_contact_form title="Lorem" title_font_size="19"][et_pb_contact_field field_id="agree" field_title="Lorem ipsum" field_type="checkbox" /][/et_pb_contact_form]' );

		remove_all_filters( 's3s_divi_migration_targets' );

		$this->assertInstanceOf( FormData::class, $target->form );
		$this->assertSame( 'checkbox', $target->form->fields[0]['type'] );
		$this->assertSame( [ 'Lorem ipsum' ], $target->form->fields[0]['options'] );

		// The title keeps its own settings and Divi's space below it.
		$title = $this->find( $specs, 'core/heading' )[0]['attributes']['style'];

		$this->assertSame( Converter::create()->presets->font_size( '19px' ), $title['typography']['fontSize'] );
		$this->assertSame( '16px', $title['spacing']['padding']['bottom'] );
	}

	/**
	 * The lightbox wins over the link, and the image block gets no height.
	 *
	 * @return void
	 */
	public function test_image_lightbox_wins_and_height_is_skipped(): void {
		$specs = $this->specs( '[et_pb_image src="https://example.com/lorem.jpg" url="https://example.com/ipsum" show_in_lightbox="on" min_height="300px"][/et_pb_image]' );

		$images = $this->find( $specs, 'core/image' );

		$this->assertSame( [ 'enabled' => true ], $images[0]['attributes']['lightbox'] );
		$this->assertArrayNotHasKey( 'href', $images[0]['attributes'] );
		$this->assertArrayNotHasKey( 'dimensions', $images[0]['attributes']['style'] ?? [] );

		$linked = $this->find( $this->specs( '[et_pb_image src="https://example.com/lorem.jpg" url="https://example.com/ipsum"][/et_pb_image]' ), 'core/image' );

		$this->assertSame( 'https://example.com/ipsum', $linked[0]['attributes']['href'] );
	}

	/**
	 * A button link keeps relative URLs and drops unsafe protocols.
	 *
	 * @return void
	 */
	public function test_cta_button_url_is_escaped(): void {
		foreach ( [ '/contact', '#top', '?page=1', 'contact/', 'lorem/ipsum.html?page=1#top', 'https://example.com/lorem' ] as $url ) {
			$buttons = $this->find( $this->specs( '[et_pb_cta button_text="Lorem" button_url="' . $url . '"][/et_pb_cta]' ), 'core/button' );

			$this->assertSame( $url, $buttons[0]['attributes']['url'] );
		}

		$unsafe = $this->find( $this->specs( '[et_pb_cta button_text="Lorem" button_url="javascript:alert(1)"][/et_pb_cta]' ), 'core/button' );

		$this->assertArrayNotHasKey( 'url', $unsafe[0]['attributes'] );
	}

	/**
	 * A relative path without a leading slash stays relative in button, image
	 * and blurb links, as Divi writes it.
	 *
	 * @return void
	 */
	public function test_relative_path_link_stays_relative(): void {
		$buttons = $this->find( $this->specs( '[et_pb_button button_text="Lorem" button_url="lorem/ipsum/"][/et_pb_button]' ), 'core/button' );
		$images  = $this->find( $this->specs( '[et_pb_image src="https://example.com/lorem.jpg" url="lorem/ipsum/"][/et_pb_image]' ), 'core/image' );
		$blurb   = $this->specs( '[et_pb_blurb title="Lorem ipsum" url="lorem/ipsum/" image="https://example.com/lorem.jpg"]Lorem[/et_pb_blurb]' );

		$this->assertSame( 'lorem/ipsum/', $buttons[0]['attributes']['url'] );
		$this->assertSame( 'lorem/ipsum/', $images[0]['attributes']['href'] );
		$this->assertSame( 'lorem/ipsum/', $this->find( $blurb, 'core/image' )[0]['attributes']['href'] );
		$this->assertStringContainsString( '<a href="lorem/ipsum/">', $this->find( $blurb, 'core/heading' )[0]['attributes']['content'] );
	}

	/**
	 * A blurb that opens its link in a new tab sets the target on the image
	 * link and on the heading link.
	 *
	 * @return void
	 */
	public function test_blurb_new_window_link(): void {
		$specs = $this->specs( '[et_pb_blurb title="Lorem ipsum" url="https://example.com/ipsum" url_new_window="on" image="https://example.com/lorem.jpg"]Lorem[/et_pb_blurb]' );

		$images   = $this->find( $specs, 'core/image' );
		$headings = $this->find( $specs, 'core/heading' );

		$this->assertSame( '_blank', $images[0]['attributes']['linkTarget'] );
		$this->assertSame( 'noopener', $images[0]['attributes']['rel'] );
		$this->assertStringContainsString( 'target="_blank" rel="noopener"', $headings[0]['attributes']['content'] );
	}

	/**
	 * A section saved before Divi 3.0.74 without "Keep padding on mobile"
	 * gets 50px top and bottom padding on tablets and phones. Newer content,
	 * or a saved responsive setting that is off, keeps its own padding.
	 *
	 * @return void
	 */
	public function test_section_mobile_padding_migration(): void {
		$row = '[et_pb_row][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row]';

		$old = $this->specs( '[et_pb_section padding_mobile="off"]' . $row . '[/et_pb_section]' )[0]['attributes']['style'];
		$new = $this->specs( '[et_pb_section padding_mobile="off" _builder_version="4.9.11"]' . $row . '[/et_pb_section]' )[0]['attributes']['style'] ?? [];
		$off = $this->specs( '[et_pb_section padding_mobile="off" custom_padding_last_edited="off|desktop"]' . $row . '[/et_pb_section]' )[0]['attributes']['style'] ?? [];

		$this->assertSame(
			[
				'top'    => '50px',
				'right'  => '0px',
				'bottom' => '50px',
				'left'   => '0px',
			],
			$old['@tablet']['spacing']['padding']
		);
		$this->assertArrayNotHasKey( '@tablet', $new );
		$this->assertArrayNotHasKey( '@tablet', $off );
	}

	/**
	 * The meta line is a group with the kit class. It holds "by" and the
	 * author, the date in Divi's date format, the categories and, when it is
	 * on, the comments count with Divi's texts, with a "|" between the items
	 * that show. The text is plain HTML, with no element of its own. The
	 * categories and the comments count hold their own separator.
	 *
	 * @return void
	 */
	public function test_blog_meta_line(): void {
		$line = function ( string $attrs ): array {
			$specs = $this->specs( '[et_pb_blog ' . $attrs . '][/et_pb_blog]' );
			$group = array_values( array_filter( $this->find( $specs, 'core/group' ), fn( array $group ) => 'is-divi-post-meta' === ( $group['attributes']['className'] ?? '' ) ) );

			return $group[0]['innerBlocks'] ?? [];
		};
		$read = fn( array $blocks ): array => array_map( fn( array $block ) => 'core/html' === $block['name'] ? $block['attributes']['content'] : $block['name'], $blocks );

		$this->assertSame( [ 'by', 'core/post-author-name', '|', 'core/post-date', 'core/post-terms' ], $read( $line( '' ) ) );
		$this->assertSame( 'M j, Y', $line( '' )[3]['attributes']['format'] );
		$this->assertSame( '| ', $line( '' )[4]['attributes']['prefix'] );
		$this->assertSame( [ 'core/post-date', 'core/post-terms' ], $read( $line( 'show_author="off"' ) ) );
		$this->assertSame( [ 'by', 'core/post-author-name', 'core/post-terms' ], $read( $line( 'show_date="off"' ) ) );
		$this->assertSame( [ 'core/post-terms' ], $read( $line( 'show_author="off" show_date="off"' ) ) );
		$this->assertArrayNotHasKey( 'prefix', $line( 'show_author="off" show_date="off"' )[0]['attributes'] );
		$this->assertSame( 'd/m/Y', $line( 'meta_date="d/m/Y"' )[3]['attributes']['format'] );
		$this->assertSame( [], $line( 'show_author="off" show_date="off" show_categories="off"' ) );
		$this->assertSame( [ 'core/post-date', 'core/post-comments-count' ], $read( $line( 'show_author="off" show_categories="off" show_comments="on"' ) ) );
		$this->assertSame(
			[
				'zero'   => '%s Comments',
				'one'    => '%s Comment',
				'more'   => '%s Comments',
				'link'   => false,
				'prefix' => '|',
			],
			$line( 'show_comments="on"' )[5]['attributes']['metadata']['diviComments']
		);
		$this->assertSame( 'is-divi-comments-count', $line( 'show_comments="on"' )[5]['attributes']['className'] );
		$this->assertArrayNotHasKey( 'prefix', $line( 'show_author="off" show_date="off" show_categories="off" show_comments="on"' )[0]['attributes']['metadata']['diviComments'] );

		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_blog show_date="off"][/et_pb_blog]' ) );

		$this->assertStringContainsString( "<!-- wp:html -->\nby\n<!-- /wp:html -->", $markup );
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"category","prefix":"| "} /-->', $markup );
	}

	/**
	 * Full-width posts are 60px apart, and 42px on tablets and phones. The
	 * list has a class for the kit's 42px from 981px to 1100px, and for the
	 * kit's title sizes and padding on small screens. The title has no
	 * padding of its own.
	 *
	 * @return void
	 */
	public function test_blog_fullwidth_gap(): void {
		$specs    = $this->specs( '[et_pb_blog][/et_pb_blog]' );
		$block    = $this->find( $specs, 'core/post-template' )[0]['attributes'];
		$template = $block['style'];
		$title    = $this->find( $specs, 'core/post-title' )[0]['attributes']['style'] ?? [];

		$this->assertSame( 'is-divi-post-list', $block['className'] );
		$this->assertSame( '60px', $template['spacing']['blockGap'] );
		$this->assertSame( '42px', $template['@tablet']['spacing']['blockGap'] );
		$this->assertSame( '42px', $template['@mobile']['spacing']['blockGap'] );
		$this->assertArrayNotHasKey( '@mobile', $title );
		$this->assertArrayNotHasKey( 'padding', $title['spacing'] ?? [] );
	}

	/**
	 * A grid of posts spaces its rows from the row width, as Divi's card
	 * margins do, also on tablets, and its columns by the gutter.
	 *
	 * @return void
	 */
	public function test_blog_grid_gap(): void {
		$template = $this->find( $this->specs( '[et_pb_blog fullwidth="off"][/et_pb_blog]' ), 'core/post-template' )[0];
		$style    = $template['attributes']['style'];

		$this->assertSame( '59.4px', $style['spacing']['blockGap']['top'] );
		$this->assertSame( '5.5%', $style['spacing']['blockGap']['left'] );
		$this->assertSame( '6.13vw', $style['@tablet']['spacing']['blockGap']['top'] );
		$this->assertSame( '5.5%', $style['@tablet']['spacing']['blockGap']['left'] );
		$this->assertSame( '9.2vw', $style['@mobile']['spacing']['blockGap']['top'] );
		$this->assertSame( '30px', $style['spacing']['margin']['bottom'] );
	}

	/**
	 * The featured image of a grid card has 30px below it: Divi's 29px image
	 * container margin and 30px image link margin collapse into 30px.
	 *
	 * @return void
	 */
	public function test_blog_grid_image_gap(): void {
		$image = $this->find( $this->specs( '[et_pb_blog fullwidth="off"][/et_pb_blog]' ), 'core/post-featured-image' )[0]['attributes']['style'];

		$this->assertSame( '30px', $image['spacing']['margin']['bottom'] );
		$this->assertSame( '-20px', $image['spacing']['margin']['top'] );
	}

	/**
	 * A grid card has the height of its content, as in Divi. Its title
	 * keeps the theme's heading padding; the kit removes the bottom padding
	 * at 479px and below.
	 *
	 * @return void
	 */
	public function test_blog_grid_card_height_and_title_padding(): void {
		$specs = $this->specs( '[et_pb_blog fullwidth="off"][/et_pb_blog]' );
		$card  = $this->find( $specs, 'core/post-template' )[0]['innerBlocks'][0]['attributes']['style'];
		$title = $this->find( $specs, 'core/post-title' )[0]['attributes']['style'] ?? [];

		$this->assertArrayNotHasKey( 'dimensions', $card );
		$this->assertSame( '19px', $card['spacing']['padding']['top'] );
		$this->assertArrayNotHasKey( '@mobile', $title );
		$this->assertArrayNotHasKey( 'padding', $title['spacing'] ?? [] );

		$list = $this->find( $this->specs( '[et_pb_blog][/et_pb_blog]' ), 'core/post-template' )[0]['innerBlocks'][0]['attributes'];

		$this->assertArrayNotHasKey( 'style', $list );
	}

	/**
	 * A grid of posts shows as many posts per row as Divi does for the
	 * columns that hold it, then two on tablets and one on phones.
	 *
	 * @dataProvider data_blog_grid_columns
	 *
	 * @param string   $content Content around the blog module.
	 * @param int      $desktop Posts per row on desktops.
	 * @param int|null $tablet  Posts per row on tablets, or null when the desktop count applies.
	 * @param int|null $phone   Posts per row on phones, or null when the desktop count applies.
	 * @return void
	 */
	public function test_blog_grid_columns( string $content, int $desktop, ?int $tablet, ?int $phone ): void {
		$blog     = '[et_pb_blog fullwidth="off"][/et_pb_blog]';
		$template = $this->find( $this->specs( sprintf( $content, $blog ) ), 'core/post-template' )[0];
		$layout   = $template['attributes']['layout'];
		$style    = $template['attributes']['style'];

		$this->assertSame( 'grid', $layout['type'] );
		$this->assertSame( $desktop, $layout['columnCount'] );
		$this->assertSame( $tablet, $style['@tablet']['layout']['columnCount'] ?? null );
		$this->assertSame( $phone, $style['@mobile']['layout']['columnCount'] ?? null );
	}

	/**
	 * Column structures and the posts per row they give.
	 *
	 * @return array
	 */
	public function data_blog_grid_columns(): array {
		$row       = '[et_pb_section][et_pb_row][et_pb_column type="%1$s"]%%s[/et_pb_column][et_pb_column type="%2$s"][/et_pb_column][/et_pb_row][/et_pb_section]';
		$full      = '[et_pb_section][et_pb_row][et_pb_column type="4_4"]%s[/et_pb_column][/et_pb_row][/et_pb_section]';
		$specialty = '[et_pb_section specialty="on"][et_pb_column type="%1$s" specialty_columns="2"][et_pb_row_inner]%2$s[/et_pb_row_inner][/et_pb_column][et_pb_column type="%3$s"][/et_pb_column][/et_pb_section]';

		return [
			'no column'          => [ '%s', 3, 2, 1 ],
			'full-width column'  => [ $full, 3, 2, 1 ],
			'3/4 column'         => [ sprintf( $row, '3_4', '1_4' ), 2, null, 1 ],
			'2/3 column'         => [ sprintf( $row, '2_3', '1_3' ), 2, null, 1 ],
			'1/2 column'         => [ sprintf( $row, '1_2', '1_2' ), 1, 2, null ],
			'1/3 column'         => [ sprintf( $row, '1_3', '2_3' ), 1, 2, null ],
			'3/8 column in 3/4'  => [ sprintf( $specialty, '3_4', '[et_pb_column_inner type="3_8"]%s[/et_pb_column_inner][et_pb_column_inner type="3_8"][/et_pb_column_inner]', '1_4' ), 1, 2, null ],
			'1/3 column in 2/3'  => [ sprintf( $specialty, '2_3', '[et_pb_column_inner type="1_3"]%s[/et_pb_column_inner][et_pb_column_inner type="1_3"][/et_pb_column_inner]', '1_3' ), 1, 2, null ],
			'full column in 3/4' => [ sprintf( $specialty, '3_4', '[et_pb_column_inner type="4_4"]%s[/et_pb_column_inner]', '1_4' ), 2, null, 1 ],
			'full column in 2/3' => [ sprintf( $specialty, '2_3', '[et_pb_column_inner type="4_4"]%s[/et_pb_column_inner]', '1_3' ), 2, null, 1 ],
		];
	}

	/**
	 * A testimonial's quote sits in a text group, before the author, and
	 * gets no empty paragraph style. The author has Divi's space above it.
	 *
	 * @return void
	 */
	public function test_testimonial_quote_text_group(): void {
		$group = $this->specs( '[et_pb_testimonial author="Lorem"]<p>Lorem</p><p>Ipsum</p>[/et_pb_testimonial]' )[0];
		$quote = $group['innerBlocks'][0];

		$this->assertSame( 'core/group', $quote['name'] );
		$this->assertSame( 'is-style-text', $quote['attributes']['className'] );
		$this->assertEquals( (object) [], $quote['innerBlocks'][0]['apply'] );
		$this->assertSame( 'core/paragraph', $group['innerBlocks'][1]['name'] );
		$this->assertSame( '32px', $group['innerBlocks'][1]['attributes']['style']['spacing']['margin']['top'] );

		$alone = $this->specs( '[et_pb_testimonial author="Lorem"][/et_pb_testimonial]' )[0];

		$this->assertSame( '12px', $alone['innerBlocks'][0]['attributes']['style']['spacing']['margin']['top'] );
	}

	/**
	 * Columns keep the column gap and Divi's 30px space between stacked
	 * columns, with or without a row width.
	 *
	 * @return void
	 */
	public function test_columns_stacked_gap(): void {
		$plain = $this->find( $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="1_2"]Lorem[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/columns' )[0];
		$sized = $this->find( $this->specs( '[et_pb_section][et_pb_row max_width="800px"][et_pb_column type="1_2"]Lorem[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/columns' )[0];

		foreach ( [ $plain, $sized ] as $columns ) {
			$this->assertSame( '30px', $columns['attributes']['style']['spacing']['blockGap']['top'] );
			$this->assertArrayHasKey( 'left', $columns['attributes']['style']['spacing']['blockGap'] );
		}
	}

	/**
	 * A row with its own width is wide-aligned, and its section sets the wide
	 * size to 100% and keeps the theme's content size for its other rows, so
	 * the row stays inside the section's side padding. A section without such
	 * a row keeps the theme's sizes.
	 *
	 * @return void
	 */
	public function test_sized_row_spans_section_content_box(): void {
		$sized = $this->specs( '[et_pb_section custom_padding="|10%||10%"][et_pb_row width_tablet="100%" width_last_edited="on|tablet"][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];
		$plain = $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];

		$this->assertSame( '100%', $sized['attributes']['layout']['wideSize'] );
		$this->assertSame( 'var(--wp--style--global--content-size)', $sized['attributes']['layout']['contentSize'] );
		$this->assertSame( 'wide', $sized['innerBlocks'][0]['attributes']['align'] );
		$this->assertArrayNotHasKey( 'wideSize', $plain['attributes']['layout'] );
		$this->assertArrayNotHasKey( 'align', $plain['innerBlocks'][0]['attributes'] );
	}

	/**
	 * A row with its own width and several columns holds the size and the row
	 * class on a wrapper Group. The Columns block has no class: the row
	 * variation's padding stays on the Group only.
	 *
	 * @return void
	 */
	public function test_sized_row_wraps_columns(): void {
		$converter = Converter::create();

		$converter->settings->class_names['row'] = 'is-style-lorem';

		$specs   = $converter->convert_content( '[et_pb_section][et_pb_row width="60%" max_width="750px"][et_pb_column type="1_2"]Lorem[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' );
		$wrapper = $specs[0]['innerBlocks'][0];

		$this->assertSame( 'core/group', $wrapper['name'] );
		$this->assertSame( 'wide', $wrapper['attributes']['align'] );
		$this->assertSame( 'is-style-lorem', $wrapper['attributes']['className'] );
		$this->assertSame( 'core/columns', $wrapper['innerBlocks'][0]['name'] );
		$this->assertArrayNotHasKey( 'className', $wrapper['innerBlocks'][0]['attributes'] );
	}

	/**
	 * In a row with its own width, each module but the last of a column has
	 * Divi's desktop space below it: half the column gap of the row, as a
	 * share of the row width. In a one-column row the row width is the row's
	 * content size; in columns the space is a share of the column width. On
	 * tablets and phones the space is 30px. A module's own bottom margin
	 * stays, also on tablets and phones, and a row without its own width
	 * gets no margins.
	 *
	 * @return void
	 */
	public function test_module_margins_in_sized_row(): void {
		$modules = '[et_pb_text]A[/et_pb_text][et_pb_text custom_margin="|||" custom_margin_tablet="||12px|" custom_margin_last_edited="on|tablet"]B[/et_pb_text][et_pb_text custom_margin="||10px|"]C[/et_pb_text][et_pb_text]D[/et_pb_text]';
		$single  = $this->specs( '[et_pb_row max_width="800px"][et_pb_column type="4_4"]' . $modules . '[/et_pb_column][/et_pb_row]' )[0]['innerBlocks'];
		$columns = $this->specs( '[et_pb_row width="60%"][et_pb_column type="1_2"]' . $modules . '[/et_pb_column][et_pb_column type="1_2"][et_pb_text]E[/et_pb_text][/et_pb_column][/et_pb_row]' )[0]['innerBlocks'][0]['innerBlocks'];
		$plain   = $this->specs( '[et_pb_row][et_pb_column type="4_4"]' . $modules . '[/et_pb_column][/et_pb_row]' )[0]['innerBlocks'];

		$this->assertSame( 'calc(min(80%, 800px) * 0.0275)', $single[0]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $single[0]['attributes']['style']['@tablet']['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $single[0]['attributes']['style']['@mobile']['spacing']['margin']['bottom'] );
		$this->assertSame( 'calc(min(80%, 800px) * 0.0275)', $single[1]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertSame( '12px', $single[1]['attributes']['style']['@tablet']['spacing']['margin']['bottom'] );
		$this->assertSame( '12px', $single[1]['attributes']['style']['@mobile']['spacing']['margin']['bottom'] );
		$this->assertSame( '10px', $single[2]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( '@tablet', $single[2]['attributes']['style'] );
		$this->assertArrayNotHasKey( 'margin', $single[3]['attributes']['style']['spacing'] ?? [] );

		$this->assertSame( '5.82%', $columns[0]['innerBlocks'][0]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'margin', $columns[0]['innerBlocks'][3]['attributes']['style']['spacing'] ?? [] );
		$this->assertArrayNotHasKey( 'margin', $columns[1]['innerBlocks'][0]['attributes']['style']['spacing'] ?? [] );

		$this->assertArrayNotHasKey( 'margin', $plain[0]['attributes']['style']['spacing'] ?? [] );
	}

	/**
	 * In a row with its own width, the saved markup of a module carries the
	 * space below it. A Custom HTML block has no margin support, so it keeps
	 * the theme's space. With gutter 1, modules have no desktop space and
	 * 30px on tablets and phones. A row with a width on tablets and phones
	 * only has the theme's content size on desktop, so its modules get no
	 * margins.
	 *
	 * @return void
	 */
	public function test_module_margins_in_sized_row_markup(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_row width="60%"][et_pb_column type="1_2"][et_pb_text]A[/et_pb_text][et_pb_code]<span>raw</span>[/et_pb_code][et_pb_text]B[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]C[/et_pb_text][/et_pb_column][/et_pb_row]' );
		$column    = $specs[0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'];
		$markup    = $converter->serializer()->serialize( $specs );

		$this->assertSame( 'core/html', $column[1]['name'] );
		$this->assertArrayNotHasKey( 'style', $column[1]['attributes'] );
		$this->assertStringContainsString( '<div class="wp-block-group is-style-text" style="margin-bottom:5.82%">', $markup );
		$this->assertStringContainsString( '"@tablet":{"spacing":{"margin":{"bottom":"30px"}}}', $markup );
		$this->assertStringContainsString( "<!-- wp:html -->\n<span>raw</span>\n<!-- /wp:html -->", $markup );

		$gutter_1 = $this->specs( '[et_pb_row max_width="800px" use_custom_gutter="on" gutter_width="1"][et_pb_column type="4_4"][et_pb_text]A[/et_pb_text][et_pb_text]B[/et_pb_text][/et_pb_column][/et_pb_row]' )[0]['innerBlocks'][0]['attributes']['style'];

		$this->assertSame( '0px', $gutter_1['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $gutter_1['@tablet']['spacing']['margin']['bottom'] );
		$this->assertSame( '30px', $gutter_1['@mobile']['spacing']['margin']['bottom'] );

		$tablet  = 'width_tablet="70%" width_phone="" width_last_edited="on|tablet"';
		$single  = $this->specs( '[et_pb_row ' . $tablet . '][et_pb_column type="4_4"][et_pb_text]A[/et_pb_text][et_pb_text]B[/et_pb_text][/et_pb_column][/et_pb_row]' )[0];
		$columns = $this->specs( '[et_pb_row ' . $tablet . '][et_pb_column type="1_2"][et_pb_text]A[/et_pb_text][et_pb_text]B[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]C[/et_pb_text][/et_pb_column][/et_pb_row]' )[0];

		$this->assertSame( 'wide', $single['attributes']['align'] );
		$this->assertArrayNotHasKey( 'margin', $single['innerBlocks'][0]['attributes']['style']['spacing'] ?? [] );
		$this->assertSame( 'wide', $columns['attributes']['align'] );
		$this->assertArrayNotHasKey( 'margin', $columns['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0]['attributes']['style']['spacing'] ?? [] );
	}

	/**
	 * In a section with a sized row, a row with a side margin on tablets or
	 * phones sits in a wide-aligned Group, so the section's centring does not
	 * replace the margin. A sized row's wrapper has the default layout, and
	 * the row is not aligned. Another row's wrapper has a constrained layout
	 * without sizes. Rows without side margins, and rows in a section without
	 * a sized row, are not wrapped.
	 *
	 * @return void
	 */
	public function test_row_side_margins_in_section_with_sized_row(): void {
		$margins = 'custom_margin_tablet="|50px||50px|false|false" custom_margin_phone="|20px||20px|false|false" custom_margin_last_edited="on|phone"';
		$section = $this->specs( '[et_pb_section][et_pb_row max_width="800px" ' . $margins . '][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][et_pb_row ' . $margins . '][et_pb_column type="4_4"]Ipsum[/et_pb_column][/et_pb_row][et_pb_row][et_pb_column type="4_4"]Dolor[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];
		$plain   = $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Dolor[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];
		$control = $this->specs( '[et_pb_section][et_pb_row ' . $margins . '][et_pb_column type="4_4"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];

		[ $sized_wrapper, $row_wrapper, $row ] = $section['innerBlocks'];

		$this->assertSame( '100%', $section['attributes']['layout']['wideSize'] );

		$this->assertSame( 'core/group', $sized_wrapper['name'] );
		$this->assertSame(
			[
				'align'  => 'wide',
				'layout' => [ 'type' => 'default' ],
			],
			$sized_wrapper['attributes']
		);
		$this->assertArrayNotHasKey( 'align', $sized_wrapper['innerBlocks'][0]['attributes'] );
		$this->assertSame( 'min(80%, 800px)', $sized_wrapper['innerBlocks'][0]['attributes']['layout']['contentSize'] );
		$this->assertSame( '50px', $sized_wrapper['innerBlocks'][0]['attributes']['style']['@tablet']['spacing']['margin']['left'] );
		$this->assertSame( '20px', $sized_wrapper['innerBlocks'][0]['attributes']['style']['@mobile']['spacing']['margin']['right'] );

		$this->assertSame(
			[
				'align'  => 'wide',
				'layout' => [ 'type' => 'constrained' ],
			],
			$row_wrapper['attributes']
		);
		$this->assertSame( '50px', $row_wrapper['innerBlocks'][0]['attributes']['style']['@tablet']['spacing']['margin']['left'] );

		$this->assertSame( wp_json_encode( $plain['innerBlocks'][0] ), wp_json_encode( $row ) );

		$this->assertCount( 1, $control['innerBlocks'] );
		$this->assertSame( '50px', $control['innerBlocks'][0]['attributes']['style']['@tablet']['spacing']['margin']['left'] );
	}

	/**
	 * A side margin on phones only, or on one side only, also puts the row in
	 * a wide-aligned Group. In a section with its own width, the wrappers sit
	 * in the section Group inside the full-width Group. A sized row without
	 * side margins is not wrapped.
	 *
	 * @return void
	 */
	public function test_row_side_margins_on_one_side_or_phones(): void {
		$phone   = 'custom_margin_phone="|||20px|false|false" custom_margin_last_edited="on|phone"';
		$wrapper = $this->specs( '[et_pb_section max_width="900px"][et_pb_row max_width="800px"][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][et_pb_row ' . $phone . '][et_pb_column type="4_4"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];

		$this->assertSame( 'full', $wrapper['attributes']['align'] );
		$this->assertSame( '900px', $wrapper['attributes']['layout']['contentSize'] );

		[ $sized, $row_wrapper ] = $wrapper['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( '100%', $wrapper['innerBlocks'][0]['attributes']['layout']['wideSize'] );
		$this->assertSame( 'wide', $sized['attributes']['align'] );
		$this->assertSame( 'min(80%, 800px)', $sized['attributes']['layout']['contentSize'] );
		$this->assertSame(
			[
				'align'  => 'wide',
				'layout' => [ 'type' => 'constrained' ],
			],
			$row_wrapper['attributes']
		);
		$this->assertSame( '20px', $row_wrapper['innerBlocks'][0]['attributes']['style']['@mobile']['spacing']['margin']['left'] );
		$this->assertArrayNotHasKey( 'right', $row_wrapper['innerBlocks'][0]['attributes']['style']['@mobile']['spacing']['margin'] );
	}

	/**
	 * A blurb's content is centred and at most 550px wide, as in Divi, or the
	 * blurb's content width per viewport. A bare number is in pixels, and a
	 * tablet width without a phone width applies to phones too.
	 *
	 * @return void
	 */
	public function test_blurb_content_width(): void {
		$default = $this->specs( '[et_pb_blurb title="Lorem"]Ipsum[/et_pb_blurb]' )[0];
		$custom  = $this->specs( '[et_pb_blurb title="Lorem" content_max_width="400" content_max_width_tablet="80%" content_max_width_last_edited="on|tablet"]Ipsum[/et_pb_blurb]' )[0];
		$fixed   = $this->specs( '[et_pb_blurb title="Lorem" content_max_width="400px" content_max_width_tablet="80%"]Ipsum[/et_pb_blurb]' )[0];

		$this->assertSame(
			[
				'type'        => 'constrained',
				'contentSize' => '550px',
			],
			$default['attributes']['layout']
		);
		$this->assertArrayNotHasKey( '@tablet', $default['attributes']['style'] ?? [] );

		$this->assertSame( '400px', $custom['attributes']['layout']['contentSize'] );
		$this->assertSame( [ 'contentSize' => '80%' ], $custom['attributes']['style']['@tablet']['layout'] );
		$this->assertSame( [ 'contentSize' => '80%' ], $custom['attributes']['style']['@mobile']['layout'] );

		$this->assertSame( '400px', $fixed['attributes']['layout']['contentSize'] );
		$this->assertArrayNotHasKey( '@tablet', $fixed['attributes']['style'] ?? [] );
	}

	/**
	 * A custom row gutter of 0 counts as 1, as in Divi, and a row without a
	 * custom gutter uses the site's gutter.
	 *
	 * @return void
	 */
	public function test_row_gutter_zero_counts_as_one(): void {
		$columns = '[et_pb_column type="1_2"]Lorem[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column]';

		$zero    = $this->find( $this->specs( '[et_pb_section][et_pb_row use_custom_gutter="on" gutter_width="0"]' . $columns . '[/et_pb_row][/et_pb_section]' ), 'core/columns' )[0];
		$default = $this->find( $this->specs( '[et_pb_section][et_pb_row use_custom_gutter="off" gutter_width="1"]' . $columns . '[/et_pb_row][/et_pb_section]' ), 'core/columns' )[0];

		$this->assertSame( '0%', $zero['attributes']['style']['spacing']['blockGap']['left'] );
		$this->assertSame( '50%', $zero['innerBlocks'][0]['attributes']['width'] );
		$this->assertSame( '5.5%', $default['attributes']['style']['spacing']['blockGap']['left'] );
	}

	/**
	 * A specialty section gives its columns and its block gap the same
	 * gutter, and reads the gutter width only with the custom gutter on.
	 *
	 * @return void
	 */
	public function test_specialty_section_gutter(): void {
		$columns = '[et_pb_column type="1_2"]Lorem[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column]';

		$custom = $this->find( $this->specs( '[et_pb_section specialty="on" use_custom_gutter="on" gutter_width="4"]' . $columns . '[/et_pb_section]' ), 'core/columns' )[0];
		$off    = $this->find( $this->specs( '[et_pb_section specialty="on" use_custom_gutter="off" gutter_width="1"]' . $columns . '[/et_pb_section]' ), 'core/columns' )[0];
		$zero   = $this->find( $this->specs( '[et_pb_section specialty="on" use_custom_gutter="on" gutter_width="0"]' . $columns . '[/et_pb_section]' ), 'core/columns' )[0];

		$this->assertSame( '8%', $custom['attributes']['style']['spacing']['blockGap']['left'] );
		$this->assertSame( '46%', $custom['innerBlocks'][0]['attributes']['width'] );
		$this->assertSame( '5.5%', $off['attributes']['style']['spacing']['blockGap']['left'] );
		$this->assertSame( '47.25%', $off['innerBlocks'][0]['attributes']['width'] );
		$this->assertSame( '0%', $zero['attributes']['style']['spacing']['blockGap']['left'] );
	}

	/**
	 * A module without a rule keeps its non-empty attributes as JSON on the
	 * hidden marker.
	 *
	 * @return void
	 */
	public function test_fallback_keeps_module_attributes(): void {
		$specs = $this->specs( '[et_pb_circle_counter title="Lorem" number="" bar_bg_color="#123456"][/et_pb_circle_counter]' );

		$this->assertSame( 'core/html', $specs[0]['name'] );

		$content = $specs[0]['attributes']['content'];

		$this->assertStringContainsString( 'data-divi-module="et_pb_circle_counter"', $content );
		$this->assertSame( 1, preg_match( '/data-divi-attrs="([^"]*)"/', $content, $matches ) );

		$attrs = json_decode( html_entity_decode( $matches[1] ), true );

		$this->assertSame( 'Lorem', $attrs['title'] );
		$this->assertSame( '#123456', $attrs['bar_bg_color'] );
		$this->assertArrayNotHasKey( 'number', $attrs );
	}

	/**
	 * A module ID keeps every character but whitespace.
	 *
	 * @return void
	 */
	public function test_module_id_keeps_valid_characters(): void {
		$specs = $this->specs( '[et_pb_text module_id="lorem.ipsum:dolor%20 sit"]Lorem[/et_pb_text]' );

		$this->assertSame( 'lorem.ipsum:dolor%20sit', $specs[0]['attributes']['anchor'] );
	}

	/**
	 * List text alignment has no block attribute, so lists get none and the
	 * report notes it.
	 *
	 * @return void
	 */
	public function test_text_alignment_skips_lists(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_text text_orientation="center"]<p>Lorem</p><ul><li>Ipsum</li></ul>[/et_pb_text]' );
		$blocks    = parse_blocks( $converter->serializer()->serialize( $specs ) );
		$list      = $this->find_parsed( $blocks, 'core/list' );
		$paragraph = $this->find_parsed( $blocks, 'core/paragraph' );

		$this->assertNotSame( [], $paragraph );
		$this->assertSame( 'center', $paragraph[0]['attrs']['style']['typography']['textAlign'] ?? 'none' );
		$this->assertNotSame( [], $list );
		$this->assertArrayNotHasKey( 'style', $list[0]['attrs'] );
		$this->assertArrayHasKey( 'not converted: list text alignment', $converter->report()['et_pb_text'] );
	}

	/**
	 * Returns the parsed blocks with a name, at any depth.
	 *
	 * @param array[] $blocks Blocks that `parse_blocks()` returns.
	 * @param string  $name   Block name.
	 * @return array[]
	 */
	private function find_parsed( array $blocks, string $name ): array {
		$found = [];

		foreach ( $blocks as $block ) {
			if ( $block['blockName'] === $name ) {
				$found[] = $block;
			}

			array_push( $found, ...$this->find_parsed( $block['innerBlocks'], $name ) );
		}

		return $found;
	}

	/**
	 * An accordion without an accordion target stays as a marked fallback.
	 * The report notes why and counts it as a fallback, not as converted.
	 *
	 * @return void
	 */
	public function test_accordion_without_target_falls_back(): void {
		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ): array {
				$targets['accordion'] = [];
				return $targets;
			}
		);

		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_accordion][et_pb_accordion_item title="Lorem"]Ipsum[/et_pb_accordion_item][/et_pb_accordion]' );

		remove_all_filters( 's3s_divi_migration_targets' );

		$this->assertNotSame( [], $specs );
		$this->assertStringContainsString( 'data-divi-module="et_pb_accordion"', $specs[0]['attributes']['content'] );
		$this->assertArrayHasKey( 'kept: no accordion plugin', $converter->report()['et_pb_accordion'] );
		$this->assertSame( 1, $converter->report()['et_pb_accordion']['fallback'] );
		$this->assertArrayNotHasKey( 'converted', $converter->report()['et_pb_accordion'] );
	}

	/**
	 * A slider without a carousel target stays as a marked fallback. The
	 * report notes why and counts it as a fallback, not as converted.
	 *
	 * @return void
	 */
	public function test_slider_without_target_falls_back(): void {
		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ): array {
				$targets['carousel'] = [];
				return $targets;
			}
		);

		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_slider][et_pb_slide heading="Lorem"]Ipsum[/et_pb_slide][/et_pb_slider]' );

		remove_all_filters( 's3s_divi_migration_targets' );

		$this->assertNotSame( [], $specs );
		$this->assertStringContainsString( 'data-divi-module="et_pb_slider"', $specs[0]['attributes']['content'] );
		$this->assertArrayHasKey( 'kept: no carousel plugin', $converter->report()['et_pb_slider'] );
		$this->assertSame( 1, $converter->report()['et_pb_slider']['fallback'] );
		$this->assertArrayNotHasKey( 'converted', $converter->report()['et_pb_slider'] );
	}

	/**
	 * A contact form keeps one key in every locale.
	 *
	 * @return void
	 */
	public function test_contact_form_key_ignores_locale(): void {
		$key = function (): string {
			$form = new \S3S\WP\DiviMigration\Rules\ContactForm();
			$call = new \ReflectionMethod( $form, 'form' );

			return $call->invoke( $form, new \S3S\WP\DiviMigration\Parser\Node( 'et_pb_contact_form' ) )->key;
		};

		$english = $key();

		add_filter(
			'gettext',
			fn( string $text, string $original, string $domain ) => 'et_builder' === $domain ? 'Lorem ' . $original : $text,
			10,
			3
		);

		$this->assertSame( $english, $key() );
	}

	/**
	 * A blurb image on top keeps Divi's 30px space above the text; an image on
	 * the left gets none.
	 *
	 * @return void
	 */
	public function test_blurb_image_gap(): void {
		$top  = $this->find( $this->specs( '[et_pb_blurb title="Lorem" image="https://example.com/lorem.jpg"]Lorem[/et_pb_blurb]' ), 'core/image' )[0];
		$left = $this->find( $this->specs( '[et_pb_blurb title="Lorem" icon_placement="left" image="https://example.com/lorem.jpg"]Lorem[/et_pb_blurb]' ), 'core/image' )[0];

		$this->assertSame( '30px', $top['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'style', $left['attributes'] );
	}

	/**
	 * A single-column row without column styles keeps the column's class, ID,
	 * label and visibility on its group.
	 *
	 * @return void
	 */
	public function test_single_column_row_keeps_column_attributes(): void {
		$specs = $this->specs( '[et_pb_section][et_pb_row module_class="row-lorem"][et_pb_column type="4_4" module_class="column-ipsum" module_id="column-id" admin_label="Lorem column" disabled_on="on|off|off"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' );

		$group = $specs[0]['innerBlocks'][0];

		$this->assertSame( 'core/group', $group['name'] );
		$this->assertStringContainsString( 'row-lorem', $group['attributes']['className'] );
		$this->assertStringContainsString( 'column-ipsum', $group['attributes']['className'] );
		$this->assertSame( 'column-id', $group['attributes']['anchor'] );
		$this->assertSame( 'Lorem column', $group['attributes']['metadata']['name'] );
		$this->assertSame( [ 'mobile' => false ], $group['attributes']['metadata']['blockVisibility']['viewport'] );
	}

	/**
	 * Each bar counter keeps its own track color, and the module's color
	 * applies to the others.
	 *
	 * @return void
	 */
	public function test_counters_use_own_track_color(): void {
		$specs = $this->specs( '[et_pb_counters background_color="#abcdef"][et_pb_counter percent="40" background_color="#123456"]Lorem[/et_pb_counter][et_pb_counter percent="60"]Ipsum[/et_pb_counter][/et_pb_counters]' );

		$bars = $specs[0]['innerBlocks'];

		$this->assertSame( '#123456', $bars[0]['innerBlocks'][1]['attributes']['style']['color']['background'] );
		$this->assertSame( '#abcdef', $bars[1]['innerBlocks'][1]['attributes']['style']['color']['background'] );
	}

	/**
	 * A counter's title sits above its bar, and the percentage sits inside
	 * the filled part. The last bar has no space below.
	 *
	 * @return void
	 */
	public function test_counter_title_above_bar(): void {
		$bars = $this->specs( '[et_pb_counters][et_pb_counter percent="10"]Lorem[/et_pb_counter][et_pb_counter percent="90"]Ipsum[/et_pb_counter][/et_pb_counters]' )[0]['innerBlocks'];

		[ $title, $track ] = $bars[0]['innerBlocks'];

		$fill = $track['innerBlocks'][0];

		$this->assertSame( 'Lorem', $title['attributes']['content'] );
		$this->assertSame( '12px', $title['attributes']['style']['typography']['fontSize'] );
		$this->assertSame( 'width: 10%; overflow: hidden; white-space: nowrap;', $fill['attributes']['style']['css'] );
		$this->assertSame( '10%', $fill['innerBlocks'][0]['attributes']['content'] );
		$this->assertSame( '10px', $track['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'spacing', $bars[1]['innerBlocks'][1]['attributes']['style'] );
	}

	/**
	 * A number counter title uses its heading level, `h3` without a setting.
	 *
	 * @return void
	 */
	public function test_number_counter_title_level(): void {
		$default = $this->find( $this->specs( '[et_pb_number_counter title="Lorem" number="10"][/et_pb_number_counter]' ), 'core/heading' );
		$custom  = $this->find( $this->specs( '[et_pb_number_counter title="Lorem" number="10" title_level="h2"][/et_pb_number_counter]' ), 'core/heading' );

		$this->assertSame( 3, $default[0]['attributes']['level'] );
		$this->assertSame( 2, $custom[0]['attributes']['level'] );
	}

	/**
	 * Colors match the palette after normalizing, and a transparent tablet
	 * color stays while a transparent desktop color is dropped.
	 *
	 * @return void
	 */
	public function test_presets_normalize_colors_and_keep_transparent_overrides(): void {
		$presets = ( new Presets() )->with(
			[
				'#ABC'               => 'lorem',
				'rgba(1, 2, 3, 0.5)' => 'ipsum',
			],
			[]
		);

		$this->assertSame( 'var:preset|color|lorem', $presets->color( '#aabbcc' ) );
		$this->assertSame( 'var:preset|color|lorem', $presets->color( ' #AABBCC ' ) );
		$this->assertSame( 'var:preset|color|ipsum', $presets->color( 'rgba(1,2,3,0.5)' ) );

		$colors = $presets->responsive(
			[
				'desktop' => 'rgba(0, 0, 0, 0)',
				'tablet'  => 'transparent',
				'phone'   => '#ff0000',
			]
		);

		$this->assertSame( '', $colors['desktop'] );
		$this->assertSame( '', $colors['tablet'] );
		$this->assertSame( '#ff0000', $colors['phone'] );

		$overrides = $presets->responsive(
			[
				'desktop' => '#ff0000',
				'tablet'  => 'transparent',
				'phone'   => '',
			]
		);

		$this->assertSame( 'transparent', $overrides['tablet'] );
	}

	/**
	 * A two-part padding is the top and bottom padding of a section, the
	 * top, right and bottom padding of a row, and the top and right padding
	 * of other modules.
	 *
	 * @return void
	 */
	public function test_two_part_padding(): void {
		$specs = $this->specs( '[et_pb_section custom_padding="0|50px"][et_pb_row custom_padding="10px|20px"][et_pb_column type="4_4"][et_pb_blog custom_padding="10px|20px"][/et_pb_blog][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$section = $specs[0];
		$row     = $section['innerBlocks'][0];
		$query   = $this->find( $specs, 'core/query' );

		$this->assertSame(
			[
				'top'    => '0px',
				'bottom' => '50px',
			],
			$section['attributes']['style']['spacing']['padding']
		);
		$this->assertSame(
			[
				'top'    => '10px',
				'right'  => '20px',
				'bottom' => '20px',
			],
			$row['attributes']['style']['spacing']['padding']
		);
		$this->assertSame(
			[
				'top'   => '10px',
				'right' => '20px',
			],
			$query[0]['attributes']['style']['spacing']['padding']
		);
	}

	/**
	 * A section with a width sits in a full-width wrapper that holds the
	 * width and the alignment. A section without one is full width.
	 *
	 * @return void
	 */
	public function test_section_width(): void {
		$sized = $this->specs( '[et_pb_section width="80%" module_alignment="center" background_color="#123456"][et_pb_row][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' );
		$plain = $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' );

		$wrapper = $sized[0];
		$section = $wrapper['innerBlocks'][0];

		$this->assertSame( 'full', $wrapper['attributes']['align'] );
		$this->assertSame(
			[
				'type'           => 'constrained',
				'contentSize'    => '80%',
				'justifyContent' => 'center',
			],
			$wrapper['attributes']['layout']
		);
		$this->assertArrayNotHasKey( 'align', $section['attributes'] );
		$this->assertSame( $this->color( '#123456' ), $section['attributes']['style']['color']['background'] );
		$this->assertSame( 'full', $plain[0]['attributes']['align'] );
		$this->assertSame( 'core/group', $plain[0]['innerBlocks'][0]['name'] );
		$this->assertArrayNotHasKey( 'contentSize', $plain[0]['attributes']['layout'] );
	}

	/**
	 * With responsive widths on, an empty tablet or phone width is Divi's
	 * default width: the full width for a section, and the theme's content
	 * size for a row. An empty phone width takes the tablet width. Without
	 * responsive widths, the desktop width applies to every viewport.
	 *
	 * @return void
	 */
	public function test_empty_responsive_width_gets_default_width(): void {
		$row = '[et_pb_row][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row]';

		$section_desktop = $this->specs( '[et_pb_section width="80%" width_last_edited="on|desktop"]' . $row . '[/et_pb_section]' )[0];
		$section_tablet  = $this->specs( '[et_pb_section width="80%" width_last_edited="on|tablet" width_tablet="90%"]' . $row . '[/et_pb_section]' )[0];
		$section_fixed   = $this->specs( '[et_pb_section width="80%"]' . $row . '[/et_pb_section]' )[0];

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			$this->assertSame( [ 'contentSize' => '100%' ], $section_desktop['attributes']['style'][ $state ]['layout'], $state );
			$this->assertSame( [ 'contentSize' => '90%' ], $section_tablet['attributes']['style'][ $state ]['layout'], $state );
			$this->assertArrayNotHasKey( $state, $section_fixed['attributes']['style'] ?? [], $state );
		}

		$this->assertSame( '80%', $section_desktop['attributes']['layout']['contentSize'] );

		$sized_rows = $this->find( $this->specs( '[et_pb_section][et_pb_row max_width="800px" max_width_last_edited="on|desktop"][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/group' );
		$sized_rows = array_values( array_filter( $sized_rows, fn( array $spec ) => 'min(80%, 800px)' === ( $spec['attributes']['layout']['contentSize'] ?? '' ) ) );

		$this->assertCount( 1, $sized_rows );

		foreach ( [ '@tablet', '@mobile' ] as $state ) {
			$this->assertSame( [ 'contentSize' => 'var(--wp--style--global--content-size)' ], $sized_rows[0]['attributes']['style'][ $state ]['layout'], $state );
		}
	}

	/**
	 * A bare number in a font size, a letter spacing or a large line height
	 * is a pixel value. A small line height stays a bare number.
	 *
	 * @return void
	 */
	public function test_bare_numbers_in_typography(): void {
		$small = $this->find( $this->specs( '[et_pb_blog header_font_size="19" header_letter_spacing="1" header_line_height="1.5" header_font_size_last_edited="on|phone" header_font_size_phone="17"][/et_pb_blog]' ), 'core/post-title' );
		$large = $this->find( $this->specs( '[et_pb_blog header_line_height="30"][/et_pb_blog]' ), 'core/post-title' );

		$typography = $small[0]['attributes']['style']['typography'];

		$this->assertSame( '19px', $typography['fontSize'] );
		$this->assertSame( '1px', $typography['letterSpacing'] );
		$this->assertSame( '1.5', $typography['lineHeight'] );
		$this->assertSame( '17px', $small[0]['attributes']['style']['@mobile']['typography']['fontSize'] );
		$this->assertSame( '30px', $large[0]['attributes']['style']['typography']['lineHeight'] );
	}

	/**
	 * The "read more" link has its own line in a full-width blog list and
	 * follows the excerpt in a grid.
	 *
	 * @return void
	 */
	public function test_blog_read_more_line(): void {
		$list = $this->find( $this->specs( '[et_pb_blog show_more="on"][/et_pb_blog]' ), 'core/post-excerpt' );
		$grid = $this->find( $this->specs( '[et_pb_blog fullwidth="off" show_more="on"][/et_pb_blog]' ), 'core/post-excerpt' );

		$this->assertTrue( $list[0]['attributes']['showMoreOnNewLine'] );
		$this->assertFalse( $grid[0]['attributes']['showMoreOnNewLine'] );
	}

	/**
	 * A slide holds Divi's slide and text box padding. The custom padding of
	 * the slider and of the slide replaces the text box padding per side.
	 *
	 * @return void
	 */
	public function test_slide_padding(): void {
		$default = $this->slides( '[et_pb_slider][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][/et_pb_slider]' );
		$custom  = $this->slides( '[et_pb_slider custom_padding="10px|||"][et_pb_slide heading="Lorem" custom_padding="|20px||20px|false|false" custom_padding_phone="70px|18px||18px|false|false" custom_padding_last_edited="on|desktop"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" image="https://example.com/image.png"]Ipsum[/et_pb_slide][/et_pb_slider]' );

		$this->assertSame(
			[
				'top'    => '14.08%',
				'right'  => '13.04%',
				'bottom' => '14.08%',
				'left'   => '13.04%',
			],
			$default[0]['attributes']['style']['spacing']['padding']
		);

		$slide = $custom[0]['attributes']['style'];

		$this->assertSame(
			[
				'top'    => '10px',
				'right'  => 'calc(6% + 20px)',
				'bottom' => '14.08%',
				'left'   => 'calc(6% + 20px)',
			],
			$slide['spacing']['padding']
		);
		$this->assertSame(
			[
				'top'   => '70px',
				'right' => 'calc(6% + 18px)',
				'left'  => 'calc(6% + 18px)',
			],
			$slide['@mobile']['spacing']['padding']
		);
		$this->assertArrayNotHasKey( '@tablet', $slide );
		$this->assertSame( '6%', $custom[1]['attributes']['style']['spacing']['padding']['left'] );
	}

	/**
	 * With a content width other than Divi's default, the slide padding
	 * follows Divi's text box, which is capped at that width and centered.
	 *
	 * @return void
	 */
	public function test_slide_padding_with_content_width(): void {
		update_option( 'et_divi', [ 'content_width' => '1090' ] );

		$slides = $this->slides( '[et_pb_slider][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum" custom_padding="|20px||0px"]Ipsum[/et_pb_slide][/et_pb_slider]' );

		$this->assertSame(
			[
				'top'    => 'calc(min(88%, 1090px) * 0.16)',
				'right'  => 'calc(50% - min(88%, 1090px) * 0.42)',
				'bottom' => 'calc(min(88%, 1090px) * 0.16)',
				'left'   => 'calc(50% - min(88%, 1090px) * 0.42)',
			],
			$slides[0]['attributes']['style']['spacing']['padding']
		);
		$this->assertSame( 'calc(50% - min(88%, 1090px) / 2 + 20px)', $slides[1]['attributes']['style']['spacing']['padding']['right'] );
		$this->assertSame( 'calc(50% - min(88%, 1090px) / 2)', $slides[1]['attributes']['style']['spacing']['padding']['left'] );
	}

	/**
	 * With a content width other than Divi's default, a slide with an image
	 * gets a class for the theme kit and keeps equal side padding. Its custom
	 * side padding goes on the text group.
	 *
	 * @return void
	 */
	public function test_slide_with_image_and_content_width(): void {
		$content = '[et_pb_slider][et_pb_slide heading="Lorem" image="https://example.com/image.png" custom_padding="|20px||40px"]Lorem[/et_pb_slide][et_pb_slide heading="Ipsum"]Ipsum[/et_pb_slide][/et_pb_slider]';
		$default = $this->slides( $content );

		$this->assertStringNotContainsString( 'is-divi-slide-image-capped', $default[0]['attributes']['className'] );
		$this->assertSame( 'calc(6% + 40px)', $default[0]['attributes']['style']['spacing']['padding']['left'] );

		update_option( 'et_divi', [ 'content_width' => '1280' ] );

		$slides = $this->slides( $content );

		$this->assertStringContainsString( 'is-divi-slide-image-capped', $slides[0]['attributes']['className'] );
		$this->assertStringNotContainsString( 'is-divi-slide-image-capped', $slides[1]['attributes']['className'] ?? '' );
		$this->assertSame(
			[
				'top'    => '0px',
				'right'  => 'calc(50% - min(88%, 1280px) / 2)',
				'bottom' => '0px',
				'left'   => 'calc(50% - min(88%, 1280px) / 2)',
			],
			$slides[0]['attributes']['style']['spacing']['padding']
		);
		$this->assertSame(
			[
				'top'    => '16%',
				'right'  => '20px',
				'bottom' => '16%',
				'left'   => '40px',
			],
			$slides[0]['innerBlocks'][0]['attributes']['style']['spacing']['padding']
		);
	}

	/**
	 * With `padding_mobile="off"`, the bottom padding of a two-part row
	 * padding applies on desktop only, and tablets and phones get Divi's row
	 * height. A four-part padding applies at every width.
	 *
	 * @return void
	 */
	public function test_row_padding_mobile_off(): void {
		update_option( 'et_divi', [ 'tablet_row_height' => '12' ] );

		$two_part  = $this->specs( '[et_pb_section][et_pb_row custom_padding="10px|40px" padding_mobile="off"][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$four_part = $this->specs( '[et_pb_section][et_pb_row custom_padding="10px|20px|40px|20px" padding_mobile="off"][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$style = $two_part[0]['innerBlocks'][0]['attributes']['style'];

		$this->assertSame(
			[
				'top'    => '10px',
				'right'  => '40px',
				'bottom' => '40px',
			],
			$style['spacing']['padding']
		);
		$this->assertSame( [ 'bottom' => '12px' ], $style['@tablet']['spacing']['padding'] );
		$this->assertSame( [ 'bottom' => '12px' ], $style['@mobile']['spacing']['padding'] );
		$this->assertArrayNotHasKey( '@tablet', $four_part[0]['innerBlocks'][0]['attributes']['style'] );
	}

	/**
	 * An empty column is hidden on tablets and phones, as in Divi.
	 *
	 * @return void
	 */
	public function test_empty_column_hidden_on_small_screens(): void {
		$columns = $this->find( $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="1_2"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_row][/et_pb_section]' ), 'core/column' );

		$this->assertArrayNotHasKey( 'metadata', $columns[0]['attributes'] );
		$this->assertSame(
			[
				'mobile' => false,
				'tablet' => false,
			],
			$columns[1]['attributes']['metadata']['blockVisibility']['viewport']
		);
	}

	/**
	 * A blog's meta line and excerpt use the desktop body size at every
	 * viewport and the body line height in pixels, when the body size is
	 * not Divi's default.
	 *
	 * @return void
	 */
	public function test_blog_post_text_uses_body_size(): void {
		$default = $this->specs( '[et_pb_blog][/et_pb_blog]' );

		update_option(
			'et_divi',
			[
				'body_font_size'        => '15',
				'tablet_body_font_size' => '17',
			]
		);

		$custom  = $this->specs( '[et_pb_blog][/et_pb_blog]' );
		$presets = Converter::create()->presets;

		$this->assertSame( $presets->font_size( '14px' ), $this->blog_meta( $default )['typography']['fontSize'] );
		$this->assertSame( '6px', $this->blog_meta( $default )['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'style', array_filter( $this->find( $default, 'core/post-excerpt' )[0]['attributes'] ) );

		$excerpt = $this->find( $custom, 'core/post-excerpt' )[0]['attributes']['style'];

		foreach ( [ $this->blog_meta( $custom ), $excerpt ] as $style ) {
			$this->assertSame( $presets->font_size( '15px' ), $style['typography']['fontSize'] );
			$this->assertSame( '25.5px', $style['typography']['lineHeight'] );
			$this->assertSame( '28.9px', $style['@tablet']['typography']['lineHeight'] );
			$this->assertSame( '28.9px', $style['@mobile']['typography']['lineHeight'] );
			$this->assertArrayNotHasKey( 'fontSize', $style['@tablet']['typography'] );
		}
	}

	/**
	 * A slide's text sits in a text group with Divi's slide text size,
	 * weight, color and line height. With Divi's default body size, the
	 * text is 13px on tablets.
	 *
	 * @return void
	 */
	public function test_slide_text_defaults(): void {
		$content = '[et_pb_slider][et_pb_slide heading="Lorem" background_layout="light"]Lorem[/et_pb_slide][/et_pb_slider]';
		$default = $this->slide_text( $content );

		update_option(
			'et_divi',
			[
				'body_font_size'        => '15',
				'tablet_body_font_size' => '17',
			]
		);

		$custom  = $this->slide_text( $content );
		$presets = Converter::create()->presets;

		$this->assertSame( 'is-style-text', $default['attributes']['className'] );
		$this->assertSame( $presets->font_size( '14px' ), $default['attributes']['style']['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '13px' ), $default['attributes']['style']['@tablet']['typography']['fontSize'] );
		$this->assertArrayNotHasKey( 'fontSize', $default['attributes']['style']['@mobile']['typography'] ?? [] );
		$this->assertSame( '400', $default['attributes']['style']['typography']['fontWeight'] );
		$this->assertSame( $presets->color( '#333333' ), $default['attributes']['style']['color']['text'] );

		$style = $custom['attributes']['style'];

		$this->assertSame( $presets->font_size( '17px' ), $style['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '19px' ), $style['@tablet']['typography']['fontSize'] );
		$this->assertSame( '25.5px', $style['typography']['lineHeight'] );
		$this->assertSame( '28.9px', $style['@tablet']['typography']['lineHeight'] );

		// The slider's own body size applies at every viewport.
		$own = $this->slide_text( '[et_pb_slider body_font_size="14px"][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][/et_pb_slider]' )['attributes']['style'];

		$this->assertSame( $presets->font_size( '14px' ), $own['typography']['fontSize'] );
		$this->assertArrayNotHasKey( 'fontSize', $own['@tablet']['typography'] ?? [] );
		$this->assertArrayNotHasKey( 'fontSize', $own['@mobile']['typography'] ?? [] );
	}

	/**
	 * A slide title gets classes for Divi's title sizes: its column group and,
	 * in a column of 2/3 or less, the compact size from 981px to 1100px.
	 *
	 * @return void
	 */
	public function test_slide_title_classes(): void {
		$slider = '[et_pb_slider][et_pb_slide heading="Lorem"]Ipsum[/et_pb_slide][/et_pb_slider]';
		$title  = function ( string $content ): string {
			$headings = $this->find( $this->slides( $content )[0]['innerBlocks'], 'core/heading' );

			return $headings[0]['attributes']['className'] ?? '';
		};
		$nest   = fn( string ...$types ): string => array_reduce(
			array_reverse( $types ),
			fn( string $inner, string $type ): string => '[et_pb_row_inner][et_pb_column_inner type="' . $type . '"]' . $inner . '[/et_pb_column_inner][et_pb_column_inner type="' . $type . '"]Ipsum[/et_pb_column_inner][/et_pb_row_inner]',
			$slider
		);
		$in     = fn( string $outer, string ...$inner ): string => '[et_pb_section][et_pb_row][et_pb_column type="' . $outer . '"]' . $nest( ...$inner ) . '[/et_pb_column][et_pb_column type="' . $outer . '"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]';

		$this->assertSame( 'is-divi-slide-title', $title( $slider ) );
		$this->assertSame( 'is-divi-slide-title', $title( $in( '4_4' ) ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-compact', $title( $in( '2_3' ) ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-medium is-divi-slide-title-compact', $title( $in( '1_2' ) ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-small is-divi-slide-title-compact', $title( $in( '1_3' ) ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-medium', $title( $in( '3_4', '3_8' ) ) );
		$this->assertSame( 'is-divi-slide-title', $title( $in( '3_8' ) ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-small is-divi-slide-title-compact', $title( $in( '1_2', '1_4' ) ) );
	}

	/**
	 * A column alone in its row, or in an inner row, counts for the
	 * column-based slide rules, as in Divi.
	 *
	 * @return void
	 */
	public function test_slide_title_classes_in_a_column_alone_in_its_row(): void {
		$slider = '[et_pb_slider][et_pb_slide heading="Lorem"]Ipsum[/et_pb_slide][/et_pb_slider]';
		$title  = function ( string $content ): string {
			$headings = $this->find( $this->slides( $content )[0]['innerBlocks'], 'core/heading' );

			return $headings[0]['attributes']['className'] ?? '';
		};

		$alone  = '[et_pb_section][et_pb_row][et_pb_column type="1_2"]' . $slider . '[/et_pb_column][/et_pb_row][/et_pb_section]';
		$nested = '[et_pb_section][et_pb_row][et_pb_column type="3_4"][et_pb_row_inner][et_pb_column_inner type="3_8"]' . $slider . '[/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][et_pb_column type="1_4"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]';

		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-medium is-divi-slide-title-compact', $title( $alone ) );
		$this->assertSame( 'is-divi-slide-title is-divi-slide-title-medium', $title( $nested ) );
	}

	/**
	 * A slide with an image keeps the top and bottom padding of Divi's text
	 * box on a group around its text, before the image, so a stacked image
	 * sits above the padding. Its button has Divi's 20px above it.
	 *
	 * @return void
	 */
	public function test_slide_image_text_box_padding(): void {
		$image  = 'image="https://example.com/lorem.jpg" heading="Lorem" button_text="Ipsum" button_link="https://example.com/"';
		$slide  = $this->slides( '[et_pb_slider][et_pb_slide ' . $image . ']<p>Dolor</p>[/et_pb_slide][/et_pb_slider]' )[0];
		$custom = $this->slides( '[et_pb_slider][et_pb_slide ' . $image . ' custom_padding="40px|0px|10%|0px" custom_padding_tablet="20px||" custom_padding_last_edited="on|tablet"]<p>Dolor</p>[/et_pb_slide][/et_pb_slider]' )[0];
		$plain  = $this->slides( '[et_pb_slider][et_pb_slide heading="Lorem" button_text="Ipsum"]Dolor[/et_pb_slide][/et_pb_slider]' )[0];

		$padding = $slide['attributes']['style']['spacing']['padding'];

		$this->assertSame( '0px', $padding['top'] );
		$this->assertSame( '0px', $padding['bottom'] );
		$this->assertSame( '6%', $padding['left'] );
		$this->assertSame( [ 'core/group', 'core/image' ], array_column( $slide['innerBlocks'], 'name' ) );

		$text = $slide['innerBlocks'][0];

		$this->assertSame( 'is-divi-slide-text', $text['attributes']['className'] );
		$this->assertSame( '16%', $text['attributes']['style']['spacing']['padding']['top'] );
		$this->assertSame( '16%', $text['attributes']['style']['spacing']['padding']['bottom'] );
		$this->assertSame( [ 'core/heading', 'core/group', 'core/buttons' ], array_column( $text['innerBlocks'], 'name' ) );

		$custom_text = $custom['innerBlocks'][0]['attributes']['style'];

		$this->assertSame( '40px', $custom_text['spacing']['padding']['top'] );
		$this->assertSame( '10%', $custom_text['spacing']['padding']['bottom'] );
		$this->assertSame( '20px', $custom_text['@tablet']['spacing']['padding']['top'] );

		$this->assertSame( '14.08%', $plain['attributes']['style']['spacing']['padding']['top'] );
		$this->assertNotContains( 'is-divi-slide-text', array_column( array_column( $plain['innerBlocks'], 'attributes' ), 'className' ) );

		$buttons = $this->find( $plain['innerBlocks'], 'core/buttons' )[0];

		$this->assertSame( '20px', $buttons['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame( '20px', $this->find( $text['innerBlocks'], 'core/buttons' )[0]['attributes']['style']['spacing']['margin']['top'] );
	}

	/**
	 * A slide title links to the button URL, as in Divi, unless the URL is
	 * empty or `#`.
	 *
	 * @return void
	 */
	public function test_slide_title_link(): void {
		$heading = function ( string $link ): string {
			$content  = '[et_pb_slider][et_pb_slide heading="Lorem ipsum" button_link="' . $link . '"]Ipsum[/et_pb_slide][/et_pb_slider]';
			$headings = $this->find( $this->slides( $content )[0]['innerBlocks'], 'core/heading' );

			return $headings[0]['attributes']['content'] ?? '';
		};

		$this->assertSame( '<a href="https://example.com/lorem">Lorem ipsum</a>', $heading( 'https://example.com/lorem' ) );
		$this->assertStringNotContainsString( '<a', $heading( '#' ) );
		$this->assertStringNotContainsString( '<a', $heading( '' ) );
	}

	/**
	 * A slide with an image gets the classes of Divi's image layout, and
	 * its text is left-aligned on desktops and tablets and centered on
	 * phones. In a narrow column, the image sits above centered text.
	 *
	 * @return void
	 */
	public function test_slide_image_layout(): void {
		$image  = 'image="https://example.com/lorem.jpg" heading="Lorem" button_text="Ipsum" button_link="https://example.com/"';
		$wide   = $this->slides( '[et_pb_slider show_image_video_mobile="on"][et_pb_slide ' . $image . ' alignment="bottom"]<p>Dolor</p>[/et_pb_slide][/et_pb_slider]' )[0];
		$narrow = $this->slides( '[et_pb_section][et_pb_row][et_pb_column type="1_2"][et_pb_slider][et_pb_slide ' . $image . ']<p>Dolor</p>[/et_pb_slide][/et_pb_slider][/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];
		$plain  = $this->slides( '[et_pb_slider][et_pb_slide heading="Lorem"]Dolor[/et_pb_slide][/et_pb_slider]' )[0];
		$own    = $this->slides( '[et_pb_slider][et_pb_slide ' . $image . ' text_orientation="right"]Dolor[/et_pb_slide][/et_pb_slider]' )[0];

		$this->assertSame( 'is-divi-slide is-divi-slide-with-image is-divi-slide-image-bottom is-divi-slide-image-on-phone has-divi-dark-layout', $wide['attributes']['className'] );
		$this->assertSame( 'is-divi-slide is-divi-slide-with-image is-divi-slide-image-stacked has-divi-dark-layout', $narrow['attributes']['className'] );
		$this->assertSame( 'is-divi-slide has-divi-dark-layout', $plain['attributes']['className'] );

		$heading = $this->find( $wide['innerBlocks'], 'core/heading' )[0]['attributes']['style'];
		$buttons = $this->find( $wide['innerBlocks'], 'core/buttons' )[0]['attributes'];

		$this->assertSame( 'left', $heading['typography']['textAlign'] );
		$this->assertSame( 'center', $heading['@mobile']['typography']['textAlign'] );
		$this->assertArrayNotHasKey( '@tablet', $heading );
		$this->assertSame( 'left', $buttons['layout']['justifyContent'] );
		$this->assertSame( 'center', $buttons['style']['@mobile']['layout']['justifyContent'] );
		$this->assertStringContainsString( '"textAlign":"left"', wp_json_encode( $this->find( $wide['innerBlocks'], 'core/group' )[0] ) );

		$this->assertSame( 'center', $this->find( $narrow['innerBlocks'], 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );
		$this->assertSame( 'center', $this->find( $plain['innerBlocks'], 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );

		$own_heading = $this->find( $own['innerBlocks'], 'core/heading' )[0]['attributes']['style'];

		$this->assertSame( 'right', $own_heading['typography']['textAlign'] );
		$this->assertArrayNotHasKey( '@mobile', $own_heading );
	}

	/**
	 * Slide text stays 14px on tablets in a half or narrower column.
	 *
	 * @return void
	 */
	public function test_slide_text_size_in_narrow_columns(): void {
		$slider  = '[et_pb_slider][et_pb_slide heading="Lorem"]Lorem[/et_pb_slide][/et_pb_slider]';
		$half    = $this->slide_text( '[et_pb_section][et_pb_row][et_pb_column type="1_2"]' . $slider . '[/et_pb_column][et_pb_column type="1_2"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )['attributes']['style'];
		$nested  = $this->slide_text( '[et_pb_section][et_pb_row][et_pb_column type="3_4"][et_pb_row_inner][et_pb_column_inner type="3_8"]' . $slider . '[/et_pb_column_inner][et_pb_column_inner type="3_8"]Ipsum[/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][et_pb_column type="1_4"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )['attributes']['style'];
		$two     = $this->slide_text( '[et_pb_section][et_pb_row][et_pb_column type="2_3"]' . $slider . '[/et_pb_column][et_pb_column type="1_3"]Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' )['attributes']['style'];
		$presets = Converter::create()->presets;

		$this->assertArrayNotHasKey( '@tablet', $half );
		$this->assertArrayNotHasKey( '@tablet', $nested );
		$this->assertSame( $presets->font_size( '13px' ), $two['@tablet']['typography']['fontSize'] );
	}

	/**
	 * A text module with other content on tablets and phones gets one text
	 * group per content, each hidden where it does not apply. An empty value
	 * hides the content there.
	 *
	 * @return void
	 */
	public function test_responsive_content(): void {
		$text  = $this->specs( '[et_pb_text content_last_edited="on|tablet" content_tablet="<p>Ipsum</p>"]<p>Lorem</p>[/et_pb_text]' );
		$blurb = $this->specs( '[et_pb_blurb title="Lorem" content_last_edited="on|phone" content_tablet="" content_phone=""]Ipsum[/et_pb_blurb]' );
		$plain = $this->specs( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' );

		$variants = $text[0]['innerBlocks'];

		$this->assertCount( 2, $variants );
		$this->assertSame(
			[
				'tablet' => false,
				'mobile' => false,
			],
			$variants[0]['attributes']['metadata']['blockVisibility']['viewport']
		);
		$this->assertSame( [ 'desktop' => false ], $variants[1]['attributes']['metadata']['blockVisibility']['viewport'] );
		$this->assertStringContainsString( 'Ipsum', $variants[1]['innerBlocks'][0]['raw'] );

		$hidden = array_filter( $this->find( $blurb, 'core/group' ), fn( array $group ) => isset( $group['attributes']['metadata']['blockVisibility'] ) );

		$this->assertCount( 1, $hidden );
		$this->assertArrayHasKey( 'raw', $plain[0]['innerBlocks'][0] );
	}

	/**
	 * A text module with its own font size and no line height gets the body
	 * line height in pixels.
	 *
	 * @return void
	 */
	public function test_text_size_keeps_body_line_height(): void {
		update_option( 'et_divi', [ 'body_font_size' => '15' ] );

		$sized = $this->specs( '[et_pb_text text_font_size="25"]<p>Lorem</p>[/et_pb_text]' );
		$plain = $this->specs( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' );

		$this->assertSame( '25.5px', $sized[0]['attributes']['style']['typography']['lineHeight'] );
		$this->assertArrayNotHasKey( 'typography', $plain[0]['attributes']['style'] ?? [] );
	}

	/**
	 * A number counter title is sized like an h4, and the number has 20px
	 * below it.
	 *
	 * @return void
	 */
	public function test_number_counter_title_size(): void {
		update_option( 'et_divi', [ 'body_header_size' => '24' ] );

		$specs   = $this->specs( '[et_pb_number_counter title="Lorem" number="10"][/et_pb_number_counter]' );
		$number  = $this->find( $specs, 'core/paragraph' )[0];
		$heading = $this->find( $specs, 'core/heading' )[0];

		$this->assertSame( '20px', $number['attributes']['style']['spacing']['padding']['bottom'] );
		$this->assertSame( Converter::create()->presets->font_size( '14px' ), $heading['attributes']['style']['typography']['fontSize'] );
	}

	/**
	 * An accordion panel has no layout role class. Its blocks sit in a Group
	 * with the text class, which is a Group block style.
	 *
	 * @return void
	 */
	public function test_accordion_panel_text_group(): void {
		$specs  = $this->specs( '[et_pb_accordion][et_pb_accordion_item title="Lorem"]<p>Ipsum</p>[/et_pb_accordion_item][/et_pb_accordion]' );
		$panels = array_merge( $this->find( $specs, 'outstand/accordion-panel' ), $this->find( $specs, 'core/accordion-panel' ) );

		$this->assertCount( 1, $panels );
		$this->assertArrayNotHasKey( 'className', $panels[0]['attributes'] );
		$this->assertSame( 'core/group', $panels[0]['innerBlocks'][0]['name'] );
		$this->assertSame( 'is-style-text', $panels[0]['innerBlocks'][0]['attributes']['className'] );
	}

	/**
	 * A module gets the settings of its Global Preset, or of its type's
	 * default preset, where it sets none itself.
	 *
	 * @return void
	 */
	public function test_global_presets_fill_settings(): void {
		update_option(
			'et_divi',
			[
				'builder_global_presets' => (object) [
					'et_pb_text' => (object) [
						'default' => 'lorem',
						'presets' => (object) [
							'lorem' => (object) [ 'settings' => (object) [ 'text_text_color' => '#123456' ] ],
							'ipsum' => (object) [
								'settings' => (object) [
									'text_text_color' => '#654321',
									'text_font_size'  => '19px',
								],
							],
						],
					],
				],
			]
		);

		$default = $this->specs( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' );
		$named   = $this->specs( '[et_pb_text _module_preset="ipsum" text_text_color="#abcdef"]<p>Lorem</p>[/et_pb_text]' );

		$this->assertSame( '#123456', $default[0]['attributes']['style']['color']['text'] );
		$this->assertSame( '#abcdef', $named[0]['attributes']['style']['color']['text'] );
		$this->assertSame( Converter::create()->presets->font_size( '19px' ), $named[0]['attributes']['style']['typography']['fontSize'] );
	}

	/**
	 * A blog with `all` in its categories is unfiltered, and IDs that are not
	 * categories are dropped, as in Divi.
	 *
	 * @return void
	 */
	public function test_blog_categories(): void {
		$category = self::factory()->category->create();

		$all      = $this->find( $this->specs( '[et_pb_blog include_categories="' . $category . ',all,current"][/et_pb_blog]' ), 'core/query' );
		$filtered = $this->find( $this->specs( '[et_pb_blog include_categories="' . $category . ',999999,current"][/et_pb_blog]' ), 'core/query' );

		$this->assertArrayNotHasKey( 'taxQuery', $all[0]['attributes']['query'] );
		$this->assertSame( [ 'category' => [ $category ] ], $filtered[0]['attributes']['query']['taxQuery'] );
	}

	/**
	 * A blog that includes a category also lists its child categories, as
	 * Divi's `cat` query includes their posts.
	 *
	 * @return void
	 */
	public function test_blog_categories_add_child_categories(): void {
		$parent = self::factory()->category->create();
		$child  = self::factory()->category->create( [ 'parent' => $parent ] );

		$query = $this->find( $this->specs( '[et_pb_blog include_categories="' . $parent . '"][/et_pb_blog]' ), 'core/query' );

		$this->assertSame( [ 'category' => [ $parent, $child ] ], $query[0]['attributes']['query']['taxQuery'] );
	}

	/**
	 * Returns the style of a blog's meta line.
	 *
	 * @param array[] $specs Block specs.
	 * @return array
	 */
	private function blog_meta( array $specs ): array {
		$terms = $this->find( $specs, 'core/post-terms' );

		foreach ( $this->find( $specs, 'core/group' ) as $group ) {
			if ( in_array( $terms[0], $group['innerBlocks'], true ) ) {
				return $group['attributes']['style'];
			}
		}

		return [];
	}

	/**
	 * Returns the text group of a slider's first slide.
	 *
	 * @param string $content Divi content.
	 * @return array
	 */
	private function slide_text( string $content ): array {
		$groups = $this->find( $this->slides( $content )[0]['innerBlocks'], 'core/group' );

		return $groups[0] ?? [];
	}

	/**
	 * Converts slider content and returns its slides, at any depth.
	 *
	 * @param string $content Divi content.
	 * @return array[]
	 */
	private function slides( string $content ): array {
		$specs = $this->specs( $content );

		return array_merge( $this->find( $specs, 'outstand/slide' ), $this->find( $specs, 'core/cover' ) );
	}

	/**
	 * An unclosed module keeps the module inside it: its blocks follow the
	 * parent's, and the report notes it.
	 *
	 * @return void
	 */
	public function test_unclosed_module_keeps_nested_content(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_text]<p>a</p>[et_pb_text]<p>b</p>[/et_pb_text]' );
		$output    = wp_json_encode( $specs );

		$this->assertStringContainsString( '>a<', $output );
		$this->assertStringContainsString( '>b<', $output );
		$this->assertArrayHasKey( 'unclosed tag: nested module converted after its parent', $converter->report()['et_pb_text'] );
	}

	/**
	 * The testimonial portrait width is a CSS length: a bare number gets px
	 * and anything else falls back to the default.
	 *
	 * @return void
	 */
	public function test_testimonial_portrait_width_is_validated(): void {
		$width = function ( string $value ): string {
			$specs = $this->specs( '[et_pb_testimonial portrait_url="https://example.com/lorem.jpg" portrait_width="' . $value . '"]Lorem[/et_pb_testimonial]' );

			return $this->find( $specs, 'core/image' )[0]['attributes']['width'];
		};

		$this->assertSame( '100px', $width( '100' ) );
		$this->assertSame( '50%', $width( '50%' ) );
		$this->assertSame( '90px', $width( '90px;position:fixed' ) );
	}

	/**
	 * The blurb image width is a CSS length: a bare number gets px and
	 * anything else is dropped.
	 *
	 * @return void
	 */
	public function test_blurb_image_width_is_validated(): void {
		$width = function ( string $value ): ?string {
			$specs = $this->specs( '[et_pb_blurb title="Lorem" image="https://example.com/lorem.jpg" image_max_width="' . $value . '"]Lorem[/et_pb_blurb]' );

			return $this->find( $specs, 'core/image' )[0]['attributes']['width'] ?? null;
		};

		$this->assertSame( '120px', $width( '120' ) );
		$this->assertSame( '40%', $width( '40%' ) );
		$this->assertNull( $width( '10px;position:fixed' ) );
	}

	/**
	 * A nested module that a rule converts itself is not converted again.
	 *
	 * @return void
	 */
	public function test_unclosed_container_does_not_duplicate_nested_content(): void {
		$cases = [
			'[et_pb_section][et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]',
			'[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_column type="4_4"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]',
			'[et_pb_unknown_module][et_pb_unknown_module][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_unknown_module][/et_pb_unknown_module]',
		];

		foreach ( $cases as $content ) {
			$converter = Converter::create();
			$output    = wp_json_encode( $converter->convert_content( $content ) );

			$this->assertSame( 1, substr_count( $output, 'Lorem' ), $content );
		}
	}

	/**
	 * Divi does not print a line height that equals the body line height
	 * option, so the text inherits the body line height in pixels.
	 *
	 * @return void
	 */
	public function test_text_default_line_height_is_not_written(): void {
		$style = fn( string $attrs ) => $this->specs( '[et_pb_text ' . $attrs . ']<p>Lorem</p>[/et_pb_text]' )[0]['attributes']['style'] ?? [];

		$this->assertSame( [], $style( 'text_line_height="1.7em"' ) );
		$this->assertSame( $style( 'text_font_size="20px"' ), $style( 'text_font_size="20px" text_line_height="1.7em"' ) );
		$this->assertSame( '1.5', $style( 'text_line_height="1.5em"' )['typography']['lineHeight'] );

		update_option( 'et_divi', [ 'body_font_height' => '1.5' ] );

		$this->assertSame( [], $style( 'text_line_height="1.5em"' ) );
		$this->assertSame( [], $style( 'text_line_height="1.7em"' ) );
		$this->assertSame( '1.6', $style( 'text_line_height="1.6em"' )['typography']['lineHeight'] );
	}

	/**
	 * A call to action has 20px between its text and its button, also
	 * without a body text. The title keeps its own alignment.
	 *
	 * @return void
	 */
	public function test_cta_space_before_the_button(): void {
		$empty = $this->specs( '[et_pb_cta title="Lorem ipsum" button_text="Dolor" button_url="#" header_text_align="center" text_orientation="left"][/et_pb_cta]' );
		$body  = $this->specs( '[et_pb_cta title="Lorem ipsum" button_text="Dolor" button_url="#"]Sit amet[/et_pb_cta]' );

		$this->assertSame( '20px', $this->find( $empty, 'core/buttons' )[0]['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame( '20px', $this->find( $body, 'core/buttons' )[0]['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame( 'center', $this->find( $empty, 'core/heading' )[0]['attributes']['style']['typography']['textAlign'] );
	}

	/**
	 * A button with a percentage in its padding has the class that the theme
	 * kit styles.
	 *
	 * @return void
	 */
	public function test_button_with_percent_padding_has_a_class(): void {
		$class = function ( string $content ): string {
			preg_match( '/has-divi-percent-padding/', (string) wp_json_encode( Converter::create()->convert_content( $content ) ), $matches );

			return $matches[0] ?? '';
		};

		$this->assertSame( 'has-divi-percent-padding', $class( '[et_pb_button button_text="Lorem" custom_padding="1%|2%|1%|2%"][/et_pb_button]' ) );
		$this->assertSame( 'has-divi-percent-padding', $class( '[et_pb_cta title="Lorem" button_text="Ipsum" button_url="#" custom_button="on" button_custom_padding="1%|2%|1%|2%"][/et_pb_cta]' ) );
		$this->assertSame( '', $class( '[et_pb_button button_text="Lorem" custom_padding="1px|2px|1px|2px"][/et_pb_button]' ) );
	}

	/**
	 * An image whose only margin moved to its Group has no empty margin.
	 *
	 * @return void
	 */
	public function test_aligned_image_has_no_empty_margin(): void {
		$specs = Converter::create()->convert_content( '[et_pb_image src="https://example.org/a.jpg" custom_margin="-20px|||" align="right"][/et_pb_image]' );

		$this->assertSame( '-20px', $specs[0]['attributes']['style']['spacing']['margin']['top'] );
		$this->assertArrayNotHasKey( 'style', $specs[0]['innerBlocks'][0]['attributes'] );
	}

	/**
	 * A slider without a carousel block has a note.
	 *
	 * @return void
	 */
	public function test_stacked_slides_are_noted(): void {
		$converter = Converter::create();
		$converter->convert_content( '[et_pb_slider][et_pb_slide heading="Lorem"]Ipsum[/et_pb_slide][/et_pb_slider]' );

		$this->assertSame( 1, $converter->report()['et_pb_slider']['slides stacked: no carousel block'] );
	}

	/**
	 * The headings in the text of a module take its text alignment, as the
	 * paragraphs do. The report notes a list in centered text.
	 *
	 * @return void
	 */
	public function test_headings_in_module_text_take_its_alignment(): void {
		$body = '<h3>Lorem</h3><p>Ipsum</p>';

		foreach ( [
			'[et_pb_cta button_text="Lorem" button_url="#"]%s[/et_pb_cta]',
			'[et_pb_blurb text_orientation="center"]%s[/et_pb_blurb]',
			'[et_pb_fullwidth_header text_orientation="center"]%s[/et_pb_fullwidth_header]',
			'[et_pb_team_member text_orientation="center"]%s[/et_pb_team_member]',
			'[et_pb_slider][et_pb_slide heading="Dolor"]%s[/et_pb_slide][/et_pb_slider]',
		] as $module ) {
			$converter = Converter::create();
			$markup    = $converter->serializer()->serialize( $converter->convert_content( sprintf( $module, $body ) ) );

			$this->assertMatchesRegularExpression( '/<h3 class="[^"]*has-text-align-center[^"]*">Lorem/', $markup, $module );
			$this->assertMatchesRegularExpression( '/<p class="[^"]*has-text-align-center[^"]*">Ipsum/', $markup, $module );
		}

		$converter = Converter::create();
		$converter->convert_content( '[et_pb_cta]<ul><li>Lorem</li></ul>[/et_pb_cta]' );

		$this->assertStringContainsString( 'not converted: list text alignment', (string) wp_json_encode( $converter->report() ) );

		$converter = Converter::create();
		$converter->convert_content( '[et_pb_slider][et_pb_slide heading="Dolor"]<ul><li>Lorem</li></ul>[/et_pb_slide][/et_pb_slider]' );

		$this->assertArrayHasKey( 'not converted: list text alignment', $converter->report()['et_pb_slide'] );
	}

	/**
	 * A text module keeps a line height of 1.7em when its Global Preset sets
	 * a line height.
	 *
	 * @return void
	 */
	public function test_preset_line_height_is_written(): void {
		$style = function ( string $line_height, string $attrs = '' ): array {
			update_option(
				'et_divi',
				[
					'body_font_height'       => '1.5',
					'builder_global_presets' => (object) [
						'et_pb_text' => (object) [
							'default' => 'lorem',
							'presets' => (object) [ 'lorem' => (object) [ 'settings' => (object) [ 'text_line_height' => $line_height ] ] ],
						],
					],
				]
			);

			return $this->specs( '[et_pb_text ' . $attrs . ']<p>Lorem</p>[/et_pb_text]' )[0]['attributes']['style'] ?? [];
		};

		$this->assertSame( '1.7', $style( '1.7em' )['typography']['lineHeight'] );
		$this->assertSame( '1.7', $style( '2em', 'text_line_height="1.7em"' )['typography']['lineHeight'] );
	}

	/**
	 * A row with a side margin on desktop sits in a wide-aligned Group whose
	 * layout and padding place it, because a constrained section sets the
	 * side margins of its children.
	 *
	 * @return void
	 */
	public function test_row_side_margins_on_desktop(): void {
		$section = fn( string $settings, string $column = '4_4' ) => $this->specs( '[et_pb_section][et_pb_row ' . $settings . '][et_pb_column type="' . $column . '"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' )[0];

		$right   = $section( 'custom_margin="10px|100px||auto||"' );
		$wrapper = $right['innerBlocks'][0];

		$this->assertSame( '100%', $right['attributes']['layout']['wideSize'] );
		$this->assertSame(
			[
				'align'     => 'wide',
				'layout'    => [
					'type'           => 'constrained',
					'contentSize'    => 'min(calc(80% + 80px), 1080px)',
					'justifyContent' => 'right',
				],
				'style'     => [
					'spacing' => [
						'padding' => [
							'right' => 'min(100px, max(20%, 100% - 1080px))',
							'left'  => '0px',
						],
					],
				],
				'className' => 'is-divi-offset-row',
			],
			$wrapper['attributes']
		);
		$this->assertSame( [ 'top' => '10px' ], $wrapper['innerBlocks'][0]['attributes']['style']['spacing']['margin'] );

		$this->assertArrayNotHasKey( 'style', $section( 'custom_margin="|100px||auto"' )['innerBlocks'][0]['innerBlocks'][0]['attributes'] );

		// A right margin takes at most the space beside the row.
		$padding = fn( string $settings ) => $section( $settings )['innerBlocks'][0]['attributes']['style']['spacing']['padding']['right'];

		$this->assertSame( 'min(30%, max(20%, 100% - 1080px))', $padding( 'custom_margin="|30%||auto"' ) );
		$this->assertSame( 'min(500px, max(0%, 100% - 1080px))', $padding( 'width="100%" custom_margin="|500px||auto"' ) );
		$this->assertSame( 'min(40px, 40%)', $padding( 'width="60%" max_width="none" custom_margin="|40px||auto"' ) );

		// The left margin places a row that has both.
		$both = $section( 'custom_margin="|10%||20%"', '1_2' )['innerBlocks'][0];

		$this->assertSame( 'left', $both['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'min(100%, 1080px)', $both['attributes']['layout']['contentSize'] );
		$this->assertSame( '20%', $both['attributes']['style']['spacing']['padding']['left'] );
		$this->assertSame( 'core/columns', $both['innerBlocks'][0]['name'] );

		// The Group takes the width of a sized row.
		$sized = $section( 'max_width="600px" custom_margin="|||50px"' )['innerBlocks'][0];

		$this->assertSame( 'min(calc(80% + 40px), 600px)', $sized['attributes']['layout']['contentSize'] );
		$this->assertArrayNotHasKey( 'className', $sized['attributes'] );
		$this->assertArrayNotHasKey( 'layout', $sized['innerBlocks'][0]['attributes'] );
		$this->assertArrayNotHasKey( 'align', $sized['innerBlocks'][0]['attributes'] );
	}

	/**
	 * Tablets and phones can have another side margin. The row alignment wins
	 * over the margins.
	 *
	 * @return void
	 */
	public function test_row_side_margins_on_desktop_per_viewport(): void {
		$row   = fn( string $settings ) => $this->specs( '[et_pb_section][et_pb_row ' . $settings . '][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' )[0]['innerBlocks'][0];
		$style = $row( 'custom_margin="|100px||auto" custom_margin_tablet="|auto||auto" custom_margin_phone="|auto||20px" custom_margin_last_edited="on|phone"' )['attributes']['style'];

		$this->assertSame(
			[
				'contentSize'    => 'min(80%, 1080px)',
				'justifyContent' => 'center',
			],
			$style['@tablet']['layout']
		);
		$this->assertSame( [ 'right' => '0px' ], $style['@tablet']['spacing']['padding'] );
		$this->assertSame( 'left', $style['@mobile']['layout']['justifyContent'] );
		$this->assertSame(
			[
				'right' => '0px',
				'left'  => '20px',
			],
			$style['@mobile']['spacing']['padding']
		);

		$aligned = $row( 'module_alignment="left" custom_margin="|100px||auto"' )['attributes'];

		$this->assertSame( 'left', $aligned['layout']['justifyContent'] );
		$this->assertSame( 'min(80%, 1080px)', $aligned['layout']['contentSize'] );
	}

	/**
	 * A row that its side margins do not move gets no Group around it. A
	 * negative side margin counts as 0 at its viewport, with a note.
	 *
	 * @return void
	 */
	public function test_row_side_margins_that_do_not_apply(): void {
		$content = fn( string $settings ) => '[et_pb_section][et_pb_row ' . $settings . '][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]';

		foreach ( [ 'custom_margin="10px|auto|10px|auto"', 'custom_margin="10px||10px|"' ] as $settings ) {
			$this->assertArrayNotHasKey( 'align', $this->specs( $content( $settings ) )[0]['innerBlocks'][0]['attributes'], $settings );
		}

		$full = $this->specs( $content( 'width="100%" max_width="none" custom_margin="0px|0px|0px|0px"' ) )[0]['innerBlocks'][0];

		$this->assertArrayNotHasKey( 'padding', $full['attributes']['style']['spacing'] );

		$converter = Converter::create();
		$group     = $converter->convert_content( $content( 'custom_margin="|100px||auto" custom_margin_phone="|-20px||auto" custom_margin_last_edited="on|phone"' ) )[0]['innerBlocks'][0]['attributes'];

		$this->assertSame( 'min(100px, max(20%, 100% - 1080px))', $group['style']['spacing']['padding']['right'] );
		$this->assertSame( '0px', $group['style']['@mobile']['spacing']['padding']['right'] );
		$this->assertStringContainsString( 'side margin -20px set to 0', wp_json_encode( $converter->report() ) );
	}

	/**
	 * A side without a phone value takes the tablet value, as the tablet
	 * styles of Divi also apply on phones.
	 *
	 * @return void
	 */
	public function test_row_side_margin_on_phones_follows_the_tablet(): void {
		$row = $this->specs( '[et_pb_section][et_pb_row custom_margin="|100px||auto" custom_margin_tablet="|auto||20px" custom_margin_phone="40px|||" custom_margin_last_edited="on|phone"][et_pb_column type="4_4"]Lorem[/et_pb_column][/et_pb_row][/et_pb_section]' )[0]['innerBlocks'][0];

		$this->assertSame( 'left', $row['attributes']['style']['@mobile']['layout']['justifyContent'] );
		$this->assertSame( '20px', $row['attributes']['style']['@mobile']['spacing']['padding']['left'] );
	}

	/**
	 * The space between the modules of a row with a side margin and its own
	 * width is a share of the row, because the row is as wide as its content.
	 *
	 * @return void
	 */
	public function test_row_side_margin_keeps_the_module_space(): void {
		$gap = function ( string $settings ): string {
			$text = '[et_pb_text]Lorem[/et_pb_text]';
			$row  = $this->specs( '[et_pb_section][et_pb_row width="60%" ' . $settings . '][et_pb_column type="4_4"]' . $text . $text . '[/et_pb_column][/et_pb_row][/et_pb_section]' )[0]['innerBlocks'][0];
			$row  = 'is-style-row' === ( $row['attributes']['className'] ?? '' ) ? $row : $row['innerBlocks'][0];

			return $row['innerBlocks'][0]['attributes']['style']['spacing']['margin']['bottom'];
		};

		$this->assertSame( 'calc(min(60%, 1080px) * 0.0275)', $gap( '' ) );
		$this->assertSame( 'calc(100% * 0.0275)', $gap( 'custom_margin="|100px||auto"' ) );
	}
}
