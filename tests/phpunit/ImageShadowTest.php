<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the box shadow of an image module, which becomes the Image block's
 * shadow.
 */
class ImageShadowTest extends WP_UnitTestCase {

	/**
	 * Converts content and returns the first Image block spec.
	 *
	 * @param string         $content   Divi content.
	 * @param Converter|null $converter Receives the converter used.
	 * @return array
	 */
	private function image( string $content, ?Converter &$converter = null ): array {
		$converter = $converter ?? Converter::create();
		$image     = $this->find( $converter->convert_content( $content ) );

		$this->assertNotNull( $image );

		return $image;
	}

	/**
	 * Returns the first Image block spec in a list of specs, at any depth.
	 *
	 * @param array[] $specs Block specs.
	 * @return array|null
	 */
	private function find( array $specs ): ?array {
		foreach ( $specs as $spec ) {
			if ( 'core/image' === ( $spec['name'] ?? '' ) ) {
				return $spec;
			}

			$inner = $this->find( $spec['innerBlocks'] ?? [] );

			if ( null !== $inner ) {
				return $inner;
			}
		}

		return null;
	}

	/**
	 * A shadow style gives the style's lengths and Divi's default color, on
	 * the image and on a full-width image.
	 *
	 * @return void
	 */
	public function test_preset_gives_its_shadow(): void {
		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset2"][/et_pb_image]' );

		$this->assertSame( '6px 6px 18px 0px rgba(0,0,0,0.3)', $image['attributes']['style']['shadow'] );

		$image = $this->image( '[et_pb_fullwidth_image src="https://example.com/lorem.jpg" box_shadow_style="preset3"][/et_pb_fullwidth_image]' );

		$this->assertSame( '0px 12px 18px -6px rgba(0,0,0,0.3)', $image['attributes']['style']['shadow'] );
	}

	/**
	 * The custom lengths and color replace the style's values, and a palette
	 * color becomes its custom property.
	 *
	 * @return void
	 */
	public function test_custom_values_replace_the_preset(): void {
		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset1" box_shadow_horizontal="-8px" box_shadow_vertical="12px" box_shadow_blur="24px" box_shadow_spread="4px" box_shadow_color="#112233"][/et_pb_image]' );

		$this->assertSame( '-8px 12px 24px 4px #112233', $image['attributes']['style']['shadow'] );

		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset4" box_shadow_blur="lorem" box_shadow_color="#aabbcc"][/et_pb_image]', $converter );

		$this->assertSame( '10px 10px 0px 0px var(--wp--preset--color--accent)', $image['attributes']['style']['shadow'] );
	}

	/**
	 * Without a shadow style, the image has no shadow, also with shadow
	 * lengths.
	 *
	 * @return void
	 */
	public function test_no_style_gives_no_shadow(): void {
		foreach ( [ '', ' box_shadow_style="none"' ] as $style ) {
			$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_blur="10px"' . $style . '][/et_pb_image]' );

			$this->assertArrayNotHasKey( 'shadow', $image['attributes']['style'] ?? [] );
		}
	}

	/**
	 * Core draws the shadow on the img element, below the image, so an inner
	 * shadow gets a note. An inner style moved to the outside converts.
	 *
	 * @return void
	 */
	public function test_inner_shadow_adds_a_note(): void {
		$converter = Converter::create();

		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset6"][/et_pb_image]', $converter );

		$this->assertArrayNotHasKey( 'shadow', $image['attributes']['style'] ?? [] );
		$this->assertSame( 1, $converter->report()['et_pb_image']['not converted: inner box shadow'] );

		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset7" box_shadow_position="outer"][/et_pb_image]' );

		$this->assertSame( '10px 10px 0px 0px rgba(0,0,0,0.3)', $image['attributes']['style']['shadow'] );

		$image = $this->image( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset1" box_shadow_position="inner"][/et_pb_image]' );

		$this->assertArrayNotHasKey( 'shadow', $image['attributes']['style'] ?? [] );
	}

	/**
	 * The saved markup and the rendered block put the shadow on the img
	 * element, as the Image block's save function does.
	 *
	 * @return void
	 */
	public function test_markup_puts_the_shadow_on_the_img(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset2"][/et_pb_image]' ) );

		$this->assertStringContainsString( '"shadow":"6px 6px 18px 0px rgba(0,0,0,0.3)"', $markup );
		$this->assertMatchesRegularExpression( '/<img [^>]*style="[^"]*box-shadow:\s*6px 6px 18px 0px rgba\(0,0,0,0.3\)/', $markup );
		$this->assertMatchesRegularExpression( '/<img [^>]*style="[^"]*box-shadow:\s*6px 6px 18px 0px rgba\(0,0,0,0.3\)/', do_blocks( $markup ) );
	}

	/**
	 * The shadow stays in the saved markup when an author without
	 * `unfiltered_html` and `edit_css` saves the post.
	 *
	 * @return void
	 */
	public function test_shadow_survives_author_save_filters(): void {
		$converter = Converter::create();
		$converter->presets->with( [ '#aabbcc' => 'accent' ], [] );

		$markup = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset2" box_shadow_color="#aabbcc"][/et_pb_image]' ) );
		$author = self::factory()->user->create( [ 'role' => 'author' ] );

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

		$saved = (string) get_post_field( 'post_content', $post_id );

		kses_remove_filters();
		wp_custom_css_remove_filters();
		wp_set_current_user( 0 );

		$this->assertSame( parse_blocks( $markup )[0]['attrs'], parse_blocks( $saved )[0]['attrs'] );
		$this->assertStringContainsString( 'box-shadow:6px 6px 18px 0px var(--wp--preset--color--accent)', $saved );
	}
}
