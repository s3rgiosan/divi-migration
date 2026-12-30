<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\ModuleCustomizer;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\ThemeKit;

/**
 * Tests how the sizes of Divi's module customizer move to the theme.
 */
class ModuleCustomizerTest extends TestCase {

	/**
	 * Sets Divi's customizer sizes, and lists their module types.
	 *
	 * @param array<string, mixed> $sizes  Sizes keyed by option name, such as `et_pb_cta-header_font_size`.
	 * @param string[]|null        $listed Module types that Divi prints, or null for the types of the sizes.
	 * @return void
	 */
	private function customize( array $sizes, ?array $listed = null ): void {
		$listed ??= array_map( fn( string $name ) => explode( '-', $name )[0], array_keys( $sizes ) );

		update_option( 'et_divi', $sizes + [ 'builder_custom_defaults_unmigrated' => (object) array_fill_keys( $listed, (object) [ 'lorem' => '1' ] ) ] );
	}

	/**
	 * Converts content.
	 *
	 * @param string $content    Divi content.
	 * @return array[]
	 */
	private function specs( string $content ): array {
		return Converter::create()->convert_content( $content );
	}

	/**
	 * Returns the attributes of the first block of a type.
	 *
	 * @param array[] $specs Block specs.
	 * @param string  $name  Block name.
	 * @return array|null
	 */
	private function first( array $specs, string $name ): ?array {
		foreach ( $specs as $spec ) {
			if ( $name === ( $spec['name'] ?? '' ) ) {
				return $spec['attributes'];
			}

			$found = $this->first( $spec['innerBlocks'] ?? [], $name );

			if ( null !== $found ) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * Returns the font size of the first block of a type.
	 *
	 * @param string $content    Divi content.
	 * @param string $name    Block name.
	 * @return string|null
	 */
	private function size( string $content, string $name = 'core/heading' ): ?string {
		return $this->first( $this->specs( $content ), $name )['style']['typography']['fontSize'] ?? null;
	}

	/**
	 * Returns the classes of the first block that has a module size class.
	 *
	 * @param string $content    Divi content.
	 * @return string[]
	 */
	private function classes( string $content ): array {
		preg_match_all( '/has-divi-[a-z-]+-(?:size|padding)(?:-narrow)?/', (string) wp_json_encode( $this->specs( $content ) ), $matches );

		return array_values( array_unique( $matches[0] ) );
	}

	/**
	 * A module without a size gets the class of the size, and no size on its
	 * blocks. Its own size, and a heading level that Divi's selector does not
	 * match, keep the class out.
	 *
	 * @return void
	 */
	public function test_module_gets_a_class_and_no_size(): void {
		$this->customize( [ 'et_pb_blurb-header_font_size' => '24' ] );

		$blurb = '[et_pb_blurb title="Lorem" module_class="ipsum"]Ipsum[/et_pb_blurb]';

		$this->assertSame( [ 'has-divi-blurb-title-size' ], $this->classes( $blurb ) );
		$this->assertStringContainsString( 'ipsum has-divi-blurb-title-size', (string) wp_json_encode( $this->specs( $blurb ) ) );
		$this->assertNull( $this->size( $blurb ) );
		$this->assertSame( [], $this->classes( '[et_pb_blurb title="Lorem" header_font_size="30px"]Ipsum[/et_pb_blurb]' ) );
		$this->assertSame( '30px', $this->size( '[et_pb_blurb title="Lorem" header_font_size="30px"]Ipsum[/et_pb_blurb]' ) );
		$this->assertSame( [], $this->classes( '[et_pb_blurb title="Lorem" header_level="h3"]Ipsum[/et_pb_blurb]' ) );
	}

	/**
	 * Divi prints a size only for a listed module type, and only when the
	 * size is not the default.
	 *
	 * @return void
	 */
	public function test_sizes_that_divi_does_not_print(): void {
		$blurb = '[et_pb_blurb title="Lorem"]Ipsum[/et_pb_blurb]';

		$this->customize( [ 'et_pb_blurb-header_font_size' => '24' ], [ 'et_pb_cta' ] );
		$this->assertSame( [], $this->classes( $blurb ) );

		$this->customize( [ 'et_pb_blurb-header_font_size' => '18' ] );
		$this->assertSame( [], $this->classes( $blurb ) );

		$this->customize( [ 'et_pb_blurb-header_font_size' => '' ] );
		$this->assertSame( [], $this->classes( $blurb ) );

		update_option( 'et_divi', [ 'et_pb_blurb-header_font_size' => '24' ] );
		$this->assertSame( [], $this->classes( $blurb ) );
		$this->assertSame( [], ModuleCustomizer::from_options()->theme_values() );
	}

	/**
	 * In a narrow column, the class of the title size has its own ending.
	 * The padding that a module sets stays on the block, per side.
	 *
	 * @return void
	 */
	public function test_call_to_action(): void {
		$this->customize(
			[
				'et_pb_cta-header_font_size' => '52',
				'et_pb_cta-custom_padding'   => '30',
			]
		);

		$cta = fn( string $attrs = '' ) => '[et_pb_cta title="Lorem" ' . $attrs . ']Ipsum[/et_pb_cta]';
		$row = '[et_pb_section][et_pb_row][et_pb_column type="1_3"]' . $cta() . '[/et_pb_column][et_pb_column type="2_3"][/et_pb_column][/et_pb_row][/et_pb_section]';

		$this->assertSame( [ 'has-divi-cta-title-size', 'has-divi-cta-padding' ], $this->classes( $cta() ) );
		$this->assertSame( [ 'has-divi-cta-title-size-narrow', 'has-divi-cta-padding' ], $this->classes( $row ) );

		$padding = fn( string $attrs = '' ) => $this->first( $this->specs( $cta( $attrs ) ), 'core/group' )['style']['spacing']['padding'] ?? [];

		$this->assertSame( [], $padding() );
		$this->assertSame( [ 'top' => '10px' ], $padding( 'custom_padding="10px|||"' ) );
	}

	/**
	 * Slides leave the text size and the top and bottom padding to the
	 * theme, also around the text next to an image. A side that a slide sets
	 * stays on the block.
	 *
	 * @return void
	 */
	public function test_slider(): void {
		$this->customize(
			[
				'et_pb_slider-header_font_size' => '40',
				'et_pb_slider-body_font_size'   => '20',
				'et_pb_slider-padding'          => '10',
			]
		);

		$slider = fn( string $attrs = '' ) => $this->specs( '[et_pb_slider][et_pb_slide heading="Lorem" ' . $attrs . ']Ipsum[/et_pb_slide][/et_pb_slider]' );
		$json   = (string) wp_json_encode( $slider() );
		$cover  = $this->first( $slider(), 'core/cover' )['style']['spacing']['padding'];

		$this->assertStringContainsString( 'has-divi-slider-title-size has-divi-slider-text-size has-divi-slider-padding', $json );
		$this->assertStringContainsString( 'is-divi-slide-body', $json );
		$this->assertStringNotContainsString( 'fontSize', $json );
		$this->assertSame( [ 'right', 'left' ], array_keys( $cover ) );
		$this->assertSame( [ 'top', 'right', 'left' ], array_keys( $this->first( $slider( 'custom_padding="5%|||"' ), 'core/cover' )['style']['spacing']['padding'] ) );
		$this->assertStringContainsString( 'is-divi-slide-text', (string) wp_json_encode( $slider( 'image="https://example.org/a.png"' ) ) );
		$this->assertStringContainsString( '"fontSize":"22px"', (string) wp_json_encode( $slider( 'body_font_size="22px"' ) ) );
	}

	/**
	 * Modules whose blocks hold Divi's default size leave it out when the
	 * theme sets the size.
	 *
	 * @param string $option     Option name.
	 * @param string $content    Divi content.
	 * @param string $markup     Divi's default on the blocks.
	 * @param string $class_name Class of the size.
	 * @return void
	 *
	 * @dataProvider default_sizes
	 */
	public function test_default_size_gives_way_to_the_theme( string $option, string $content, string $markup, string $class_name ): void {
		$this->assertStringContainsString( $markup, (string) wp_json_encode( $this->specs( $content ) ) );

		$this->customize( [ $option => '33' ] );

		$json = (string) wp_json_encode( $this->specs( $content ) );

		$this->assertStringNotContainsString( $markup, $json );
		$this->assertStringNotContainsString( '33px', $json );
		$this->assertSame( [ $class_name ], $this->classes( $content ) );
	}

	/**
	 * Returns modules whose blocks hold a default size.
	 *
	 * @return array<string, string[]>
	 */
	public function default_sizes(): array {
		return [
			'number'            => [ 'et_pb_number_counter-number_font_size', '[et_pb_number_counter number="5"][/et_pb_number_counter]', '"fontSize":"72px"', 'has-divi-number-counter-number-size' ],
			'number title'      => [ 'et_pb_number_counter-title_font_size', '[et_pb_number_counter title="Lorem" number="5"][/et_pb_number_counter]', '"fontSize":"18px"', 'has-divi-number-counter-title-size' ],
			'counter title'     => [ 'et_pb_counters-title_font_size', '[et_pb_counters use_percentages="off"][et_pb_counter percent="50"]Lorem[/et_pb_counter][/et_pb_counters]', '"fontSize":"12px"', 'has-divi-counters-title-size' ],
			'blog meta'         => [ 'et_pb_blog-meta_font_size', '[et_pb_blog][/et_pb_blog]', '"fontSize":"14px"', 'has-divi-blog-meta-size' ],
			'portfolio meta'    => [ 'et_pb_portfolio-caption_font_size', '[et_pb_filterable_portfolio][/et_pb_filterable_portfolio]', '"fontSize":"14px"', 'has-divi-portfolio-meta-size' ],
			'accordion padding' => [ 'et_pb_accordion-custom_padding', '[et_pb_accordion][et_pb_accordion_item title="Lorem"]Ipsum[/et_pb_accordion_item][/et_pb_accordion]', '"padding":{"top":"20px","right":"20px"', 'has-divi-accordion-padding' ],
		];
	}

	/**
	 * The list and grid layouts of a blog have their own sizes, and the
	 * filterable portfolio takes the portfolio sizes that it does not have.
	 *
	 * @return void
	 */
	public function test_blog_and_portfolio(): void {
		$this->customize(
			[
				'et_pb_blog-header_font_size'         => '31',
				'et_pb_blog_masonry-header_font_size' => '32',
				'et_pb_portfolio-title_font_size'     => '33',
				'et_pb_portfolio-caption_font_size'   => '15',
				'et_pb_filterable_portfolio-title_font_size' => '34',
			]
		);

		$this->assertSame( [ 'has-divi-blog-title-size' ], $this->classes( '[et_pb_blog][/et_pb_blog]' ) );
		$this->assertSame( [ 'has-divi-blog-grid-title-size' ], $this->classes( '[et_pb_blog fullwidth="off"][/et_pb_blog]' ) );
		$this->assertSame( [ 'has-divi-portfolio-title-size', 'has-divi-portfolio-meta-size' ], $this->classes( '[et_pb_portfolio fullwidth="off"][/et_pb_portfolio]' ) );
		$this->assertSame( [ 'has-divi-filterable-portfolio-title-size', 'has-divi-portfolio-meta-size' ], $this->classes( '[et_pb_filterable_portfolio][/et_pb_filterable_portfolio]' ) );
	}

	/**
	 * The theme-kit command gives the sizes as theme.json values. The
	 * padding of a slide is the padding of its text box, which is 88% of the
	 * slide wide, or the content width of the site when it is smaller.
	 *
	 * @return void
	 */
	public function test_theme_json_values(): void {
		$kit = new ThemeKit();

		$this->assertSame( [], $kit->module_size_instructions( new ModuleCustomizer(), new Settings() ) );

		$this->customize(
			[
				'et_pb_cta-header_font_size'       => '52',
				'et_pb_slider-padding'             => '10',
				'et_pb_counters-percent_font_size' => '20',
			]
		);

		$lines = fn( Settings $settings ) => $kit->module_size_instructions( ModuleCustomizer::from_options(), $settings );

		$this->assertSame(
			[
				'Set the module sizes from Divi\'s module customizer in settings.custom.kit:',
				"\t\"ctaTitleSize\": \"52px\"",
				"\t\"sliderPadding\": \"8.8%\"",
				"\t\"sliderPaddingText\": \"10%\"",
			],
			$lines( new Settings() )
		);
		$this->assertContains( "\t\"sliderPadding\": \"calc(min(88%, 1200px) * 0.1)\"", $lines( new Settings( content_width: 1200 ) ) );
	}

	/**
	 * The kit styles the class of every size, with its theme.json value.
	 *
	 * @return void
	 */
	public function test_kit_styles_every_size(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/kit/css/blocks/module-sizes.css' );

		foreach ( ModuleCustomizer::THEME_VALUES as $settings ) {
			foreach ( $settings as [ $name ] ) {
				$slug = _wp_to_kebab_case( $name );

				$this->assertStringContainsString( ".has-divi-{$slug} ", $css, $name );
				$this->assertStringContainsString( "var(--wp--custom--kit--{$slug}, ", $css, $name );
			}
		}

		foreach ( ModuleCustomizer::NARROW_VALUES as $name ) {
			$this->assertStringContainsString( '.has-divi-' . _wp_to_kebab_case( $name ) . '-narrow ', $css, $name );
		}
	}

	/**
	 * A size that the kit does not style is in the report of the module type.
	 *
	 * @return void
	 */
	public function test_other_sizes_are_noted(): void {
		$this->customize( [ 'et_pb_counters-percent_font_size' => '20' ] );

		$converter = Converter::create();
		$converter->convert_content( '[et_pb_counters][et_pb_counter percent="50"]Lorem[/et_pb_counter][/et_pb_counters]' );

		$this->assertSame( 1, $converter->report()['et_pb_counters']['not converted: module customizer percent_font_size'] );
	}

	/**
	 * An image beside the text of a blurb has Divi's 32px width and 15px
	 * space, unless the blurb sets the image width.
	 *
	 * @return void
	 */
	public function test_blurb_side_image(): void {
		$blurb = fn( string $attrs ) => $this->specs( '[et_pb_blurb title="Lorem" image="https://example.org/a.png" ' . $attrs . ']Ipsum[/et_pb_blurb]' );

		$this->assertSame( '32px', $this->first( $blurb( 'icon_placement="left"' ), 'core/image' )['width'] );
		$this->assertSame( '60px', $this->first( $blurb( 'icon_placement="left" image_max_width="60px"' ), 'core/image' )['width'] );
		$this->assertArrayNotHasKey( 'width', $this->first( $blurb( '' ), 'core/image' ) );
		$this->assertStringContainsString( '"blockGap":"15px"', (string) wp_json_encode( $blurb( 'icon_placement="left"' ) ) );
	}

	/**
	 * A global module that sets the size itself stays a synced pattern, and
	 * gets no class. One without the size gets the class.
	 *
	 * @return void
	 */
	public function test_global_module_stays_a_synced_pattern(): void {
		$this->customize( [ 'et_pb_cta-header_font_size' => '52' ] );

		foreach ( [
			'header_font_size="30px"' => false,
			''                        => true,
		] as $attrs => $has_class ) {
			$layout    = $this->insert_post( "[et_pb_cta title=\"Lorem\" {$attrs}]Ipsum[/et_pb_cta]", 0, 'et_pb_layout' );
			$converter = Converter::create();

			$converter->sync_globals = true;
			$converter->dry_run      = false;

			$specs = $converter->convert_content( "[et_pb_cta global_module=\"{$layout}\" saved_tabs=\"all\"][/et_pb_cta]" );

			$this->assertSame( 'core/block', $specs[0]['name'], $attrs );
			$this->assertSame( $has_class, str_contains( get_post( $specs[0]['attributes']['ref'] )->post_content, 'has-divi-cta-title-size' ), $attrs );
		}
	}

	/**
	 * Divi's meta size wins over the body size that the site sets, so the
	 * blocks leave the body size out.
	 *
	 * @return void
	 */
	public function test_blog_meta_size_wins_over_the_body_size(): void {
		$meta = function ( array $options ): array {
			$this->customize( $options, [ 'et_pb_blog' ] );

			foreach ( $this->groups( $this->specs( '[et_pb_blog][/et_pb_blog]' ) ) as $attributes ) {
				if ( 'is-divi-post-meta' === ( $attributes['className'] ?? '' ) ) {
					return $attributes['style']['typography'] ?? [];
				}
			}

			return [];
		};

		$this->assertSame( '16px', $meta( [ 'body_font_size' => '16' ] )['fontSize'] );

		$typography = $meta(
			[
				'body_font_size'            => '16',
				'et_pb_blog-meta_font_size' => '20',
			]
		);

		$this->assertArrayNotHasKey( 'fontSize', $typography );
		$this->assertArrayHasKey( 'lineHeight', $typography );
	}

	/**
	 * Returns the attributes of all Group blocks.
	 *
	 * @param array[] $specs Block specs.
	 * @return array[]
	 */
	private function groups( array $specs ): array {
		$found = [];

		foreach ( $specs as $spec ) {
			if ( 'core/group' === ( $spec['name'] ?? '' ) ) {
				$found[] = $spec['attributes'];
			}

			array_push( $found, ...$this->groups( $spec['innerBlocks'] ?? [] ) );
		}

		return $found;
	}
}
