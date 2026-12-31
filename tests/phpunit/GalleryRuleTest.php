<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;

/**
 * Tests the gallery rule: a Gallery block in the grid layout, and a
 * carousel or a stacked Gallery block in the slider layout.
 */
class GalleryRuleTest extends TestCase {

	/**
	 * Removes the files that the attachment factory uploads.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Uploads image attachments with alternative text, a caption and a
	 * title.
	 *
	 * @param string[] $labels One label per image.
	 * @return int[] Attachment IDs.
	 */
	private function images( array $labels ): array {
		$ids = [];

		foreach ( $labels as $label ) {
			$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

			update_post_meta( $id, '_wp_attachment_image_alt', $label . ' alt' );
			wp_update_post(
				[
					'ID'           => $id,
					'post_title'   => $label . ' title',
					'post_excerpt' => $label . ' caption',
				]
			);

			$ids[] = $id;
		}

		return $ids;
	}

	/**
	 * Returns a gallery module.
	 *
	 * @param int[]  $ids   Attachment IDs.
	 * @param string $attrs Other attributes.
	 * @return string
	 */
	private function module( array $ids, string $attrs = '' ): string {
		return sprintf( '[et_pb_gallery gallery_ids="%s" %s][/et_pb_gallery]', implode( ',', $ids ), $attrs );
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
	 * The grid layout outside a column has four images per row, cropped to
	 * Divi's 400 by 284 landscape shape, in the order of `gallery_ids`. Each
	 * image has its alternative text and caption, and opens in the lightbox.
	 *
	 * @return void
	 */
	public function test_grid_layout(): void {
		$ids     = $this->images( [ 'Lorem', 'Ipsum' ] );
		$ordered = [ $ids[1], $ids[0] ];
		$specs   = Converter::create()->convert_content( $this->module( $ordered ) );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/gallery', $specs[0]['name'] );

		$gallery = $specs[0]['attributes'];

		$this->assertSame( 4, $gallery['columns'] );
		$this->assertSame( 'lightbox', $gallery['linkTo'] );
		$this->assertSame( '400/284', $gallery['aspectRatio'] );
		$this->assertFalse( $gallery['randomOrder'] );
		$this->assertSame(
			[
				'top'  => '59.4px',
				'left' => '5.5%',
			],
			$gallery['style']['spacing']['blockGap']
		);

		$images = $specs[0]['innerBlocks'];

		$this->assertSame( $ordered, array_map( fn( array $image ) => $image['attributes']['id'], $images ) );

		$first = $images[0]['attributes'];

		$this->assertSame( wp_get_attachment_image_url( $ids[1], 'large' ), $first['url'] );
		$this->assertSame( 'Ipsum alt', $first['alt'] );
		$this->assertSame( '<strong>Ipsum title</strong><br>Ipsum caption', $first['caption'] );
		$this->assertSame( [ 'enabled' => true ], $first['lightbox'] );
		$this->assertSame( '400/284', $first['aspectRatio'] );
		$this->assertSame( 'cover', $first['scale'] );
	}

	/**
	 * The images per row follow the column that holds the module.
	 *
	 * @return void
	 */
	public function test_columns_follow_the_column_type(): void {
		$ids = $this->images( [ 'Lorem' ] );

		foreach ( [
			[ '1_2', '1_2', 2 ],
			[ '1_3', '2_3', 1 ],
			[ '3_4', '1_4', 3 ],
		] as [ $type, $other, $columns ] ) {
			$specs = Converter::create()->convert_content( sprintf( '[et_pb_section][et_pb_row][et_pb_column type="%s"]%s[/et_pb_column][et_pb_column type="%s"][/et_pb_column][/et_pb_row][/et_pb_section]', $type, $this->module( $ids ), $other ) );

			$this->assertSame( $columns, $this->find( $specs, 'core/gallery' )[0]['attributes']['columns'], $type );
		}
	}

	/**
	 * The portrait orientation crops to Divi's 400 by 516 shape, and a random
	 * order stays random.
	 *
	 * @return void
	 */
	public function test_portrait_and_random_order(): void {
		$ids     = $this->images( [ 'Lorem' ] );
		$gallery = Converter::create()->convert_content( $this->module( $ids, 'orientation="portrait" gallery_orderby="rand"' ) )[0];

		$this->assertSame( '400/516', $gallery['attributes']['aspectRatio'] );
		$this->assertTrue( $gallery['attributes']['randomOrder'] );
		$this->assertSame( '400/516', $gallery['innerBlocks'][0]['attributes']['aspectRatio'] );
	}

	/**
	 * With titles and captions shown, the title is in bold above the caption
	 * text. With them hidden, the images have no caption.
	 *
	 * @return void
	 */
	public function test_titles_and_captions(): void {
		$ids     = $this->images( [ 'Lorem' ] );
		$caption = fn( string $attrs = '' ) => Converter::create()->convert_content( $this->module( $ids, $attrs ) )[0]['innerBlocks'][0]['attributes']['caption'] ?? null;

		$this->assertSame( '<strong>Lorem title</strong><br>Lorem caption', $caption() );
		$this->assertNull( $caption( 'show_title_and_caption="off"' ) );

		wp_update_post(
			[
				'ID'           => $ids[0],
				'post_title'   => 'Lorem & "ipsum"',
				'post_excerpt' => '',
			]
		);

		$this->assertSame( '<strong>Lorem &amp; "ipsum"</strong>', $caption() );

		wp_update_post(
			[
				'ID'           => $ids[0],
				'post_title'   => '',
				'post_excerpt' => 'Dolor',
			]
		);

		$this->assertSame( 'Dolor', $caption() );
	}

	/**
	 * With the pagination on, every image shows on one page, and the report
	 * notes the pagination when Divi shows fewer images per page.
	 *
	 * @return void
	 */
	public function test_pagination_is_noted(): void {
		$ids       = $this->images( [ 'Lorem', 'Ipsum', 'Dolor' ] );
		$converter = Converter::create();
		$specs     = $converter->convert_content( $this->module( $ids, 'posts_number="2"' ) );

		$this->assertCount( 3, $specs[0]['innerBlocks'] );
		$this->assertSame( 1, $converter->report()['et_pb_gallery']['not converted: gallery pagination'] );

		$all = Converter::create();
		$all->convert_content( $this->module( $ids ) );

		$this->assertArrayNotHasKey( 'not converted: gallery pagination', $all->report()['et_pb_gallery'] );
	}

	/**
	 * Without pagination, Divi picks the random images from the whole
	 * gallery. The block shuffles the images that it has, so the report has
	 * a note.
	 *
	 * @return void
	 */
	public function test_random_grid_without_pagination_is_noted(): void {
		$ids    = $this->images( [ 'a', 'b', 'c' ] );
		$note   = 'not converted: random choice from all gallery images';
		$report = function ( string $attrs ) use ( $ids ): array {
			$converter = Converter::create();
			$converter->convert_content( $this->module( $ids, $attrs ) );

			return $converter->report()['et_pb_gallery'];
		};

		$this->assertSame( 1, $report( 'posts_number="2" show_pagination="off" gallery_orderby="rand"' )[ $note ] );
		$this->assertArrayNotHasKey( $note, $report( 'posts_number="3" show_pagination="off" gallery_orderby="rand"' ) );
		$this->assertArrayNotHasKey( $note, $report( 'posts_number="2" show_pagination="off"' ) );
	}

	/**
	 * Without pagination, Divi shows only the images of the first page in
	 * the grid. The slider layout shows every image.
	 *
	 * @return void
	 */
	public function test_grid_without_pagination_shows_the_first_page(): void {
		$ids       = $this->images( [ 'Lorem', 'Ipsum', 'Dolor' ] );
		$converter = Converter::create();
		$specs     = $converter->convert_content( $this->module( $ids, 'posts_number="2" show_pagination="off"' ) );

		$this->assertSame( array_slice( $ids, 0, 2 ), array_map( fn( array $image ) => $image['attributes']['id'], $specs[0]['innerBlocks'] ) );
		$this->assertArrayNotHasKey( 'not converted: gallery pagination', $converter->report()['et_pb_gallery'] );
		$this->assertCount( 3, $this->find( Converter::create()->convert_content( $this->module( $ids, 'posts_number="2" show_pagination="off" fullwidth="on"' ) ), 'core/image' ) );
	}

	/**
	 * IDs that are not image attachments are dropped, and the report notes
	 * them. A gallery without images gives no block.
	 *
	 * @return void
	 */
	public function test_missing_images_are_dropped(): void {
		$ids       = $this->images( [ 'Lorem' ] );
		$page      = self::factory()->post->create();
		$converter = Converter::create();
		$specs     = $converter->convert_content( $this->module( [ $ids[0], $page, 999999 ] ) );

		$this->assertCount( 1, $specs[0]['innerBlocks'] );
		$this->assertSame( 1, $converter->report()['et_pb_gallery']['not converted: missing gallery images'] );

		$this->assertSame( [], Converter::create()->convert_content( $this->module( [ 999999 ] ) ) );
		$this->assertSame( [], Converter::create()->convert_content( '[et_pb_gallery][/et_pb_gallery]' ) );
	}

	/**
	 * Without a carousel block, the slider layout is a Gallery block with one
	 * uncropped image per row and no captions, and the report notes it.
	 *
	 * @return void
	 */
	public function test_slider_without_carousel_is_a_stacked_gallery(): void {
		$ids       = $this->images( [ 'Lorem', 'Ipsum' ] );
		$converter = Converter::create();
		$specs     = $converter->convert_content( $this->module( $ids, 'fullwidth="on"' ) );
		$gallery   = $specs[0]['attributes'];

		$this->assertSame( 'core/gallery', $specs[0]['name'] );
		$this->assertSame( 1, $gallery['columns'] );
		$this->assertArrayNotHasKey( 'aspectRatio', $gallery );
		$this->assertArrayNotHasKey( 'caption', $specs[0]['innerBlocks'][0]['attributes'] );
		$this->assertSame( 1, $converter->report()['et_pb_gallery']['not converted: slider layout, shown as a gallery'] );
	}

	/**
	 * With a carousel target, the slider layout is a carousel with one image
	 * per slide, arrows, dots and Divi's autoplay.
	 *
	 * @return void
	 */
	public function test_slider_with_carousel_target(): void {
		$ids = $this->images( [ 'Lorem', 'Ipsum' ] );
		$map = Map::from_array( [ 'targets' => [ 'carousel' => 'outstand-carousel' ] ] );

		$this->assertInstanceOf( Map::class, $map );

		$specs    = Converter::create( $map )->convert_content( $this->module( $ids, 'fullwidth="on" auto="on" auto_speed="5000"' ) );
		$carousel = $specs[0];

		$this->assertSame( 'outstand/carousel', $carousel['name'] );
		$this->assertTrue( $carousel['attributes']['autoplay'] );

		// The slides take the ratio of the first image's large size, so that image fills the module width.
		$large = wp_get_attachment_image_src( $ids[0], 'large' );

		$this->assertIsArray( $large );
		$this->assertSame( $large[1] . '/' . $large[2], $carousel['attributes']['aspectRatio'] );
		$this->assertSame( 5000, $carousel['attributes']['interval'] );

		$slides = $this->find( $specs, 'outstand/slide' );

		$this->assertCount( 2, $slides );
		$this->assertSame( 'core/image', $slides[0]['innerBlocks'][0]['name'] );
		$this->assertSame( $ids[0], $slides[0]['innerBlocks'][0]['attributes']['id'] );
		$this->assertCount( 1, $this->find( $specs, 'outstand/carousel-navigation' ) );
		$this->assertCount( 1, $this->find( $specs, 'outstand/carousel-pagination' ) );
	}

	/**
	 * The overlay settings are noted, and the module's border goes on the
	 * Gallery block.
	 *
	 * @return void
	 */
	public function test_overlay_note_and_design(): void {
		$ids       = $this->images( [ 'Lorem' ] );
		$converter = Converter::create();
		$specs     = $converter->convert_content( $this->module( $ids, 'hover_overlay_color="#112233" border_width_all="2px" border_color_all="#223344" module_class="lorem-gallery"' ) );
		$gallery   = $specs[0]['attributes'];

		$this->assertSame( 1, $converter->report()['et_pb_gallery']['not converted: overlay icon and color'] );
		$this->assertSame( '2px', $gallery['style']['border']['width'] );
		$this->assertSame( 'lorem-gallery', $gallery['className'] );
	}

	/**
	 * The Gallery block serializes with core's markup.
	 *
	 * @return void
	 */
	public function test_gallery_markup(): void {
		$ids       = $this->images( [ 'Lorem' ] );
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( $this->module( $ids ) ) );

		$this->assertStringContainsString( '<figure class="wp-block-gallery has-nested-images columns-4 is-cropped', $markup );
		$this->assertStringContainsString( sprintf( '<figure class="wp-block-image size-large"><img src="%s" alt="Lorem alt" class="wp-image-%d" style="aspect-ratio:400/284;object-fit:cover"/><figcaption class="wp-element-caption"><strong>Lorem title</strong><br>Lorem caption</figcaption></figure>', wp_get_attachment_image_url( $ids[0], 'large' ), $ids[0] ), $markup );
	}

	/**
	 * A gallery grid keeps the bottom margin that Divi gives the items of the
	 * last row: at every width with one image per row, and on tablets and
	 * phones with more. A bottom padding of the module takes its place.
	 *
	 * @return void
	 */
	public function test_grid_leaves_a_space_at_the_end(): void {
		$ids   = $this->images( [ 'Lorem' ] );
		$phone = 'var(--divi-gallery-end-space, 11.5%)';
		$style = function ( string $type, string $attrs = '' ) use ( $ids ): array {
			$specs = Converter::create()->convert_content( sprintf( '[et_pb_section][et_pb_row][et_pb_column type="%s"]%s[/et_pb_column][/et_pb_row][/et_pb_section]', $type, $this->module( $ids, $attrs ) ) );
			$style = $this->find( $specs, 'core/gallery' )[0]['attributes']['style'] ?? [];

			return array_map( fn( array $state ) => $state['spacing']['padding']['bottom'] ?? '', [ $style, $style['@tablet'] ?? [], $style['@mobile'] ?? [] ] );
		};

		$this->assertSame( [ '18.539%', '7.5%', $phone ], $style( '1_3' ) );
		$this->assertSame( [ '', '7.5%', $phone ], $style( '1_2' ) );
		$this->assertSame( [ 'calc(20px + 18.539%)', 'calc(20px + 7.5%)', "calc(20px + {$phone})" ], $style( '1_3', 'custom_padding="||20px||false|false"' ) );
		$this->assertSame( [ '18.539%', 'calc(9px + 7.5%)', "calc(9px + {$phone})" ], $style( '1_3', 'custom_padding_tablet="||9px||false|false" custom_padding_last_edited="on|tablet"' ) );
		$this->assertSame( [ '20px', 'calc(20px + 7.5%)', "calc(20px + {$phone})" ], $style( '1_2', 'custom_padding="||20px||false|false"' ) );
		$this->assertSame( [ '18.539%', '7.5%', $phone ], $style( '1_3', 'custom_padding="||0px||false|false"' ) );
		$this->assertSame( [ '', '', '' ], $style( '1_3', 'fullwidth="on"' ) );

		update_option( 'et_divi', [ 'gutter_width' => '1' ] );

		$this->assertSame( [ '', '', '' ], $style( '1_3' ) );
	}

	/**
	 * A narrow column of a row with several narrow columns has the larger
	 * space on tablets. A gallery that is not the last module of its column
	 * keeps the space of its last row on desktops.
	 *
	 * @return void
	 */
	public function test_grid_end_space_follows_the_row_and_the_place(): void {
		$gallery = $this->module( $this->images( [ 'Lorem' ] ) );
		$bottom  = function ( string $row ): array {
			$style = $this->find( Converter::create()->convert_content( "[et_pb_section][et_pb_row]{$row}[/et_pb_row][/et_pb_section]" ), 'core/gallery' )[0]['attributes']['style'] ?? [];

			return array_map( fn( array $state ) => $state['spacing']['padding']['bottom'] ?? '', [ $style, $style['@tablet'] ?? [], $style['@mobile'] ?? [] ] );
		};
		$column  = fn( string $type, string $content = '[et_pb_text]Lorem[/et_pb_text]' ) => sprintf( '[et_pb_column type="%s"]%s[/et_pb_column]', $type, $content );
		$phone   = 'var(--divi-gallery-end-space, 11.5%)';

		$this->assertSame( [ '26.347%', '11.5%', '11.5%' ], $bottom( $column( '1_4', $gallery ) . str_repeat( $column( '1_4' ), 3 ) ) );
		$this->assertSame( [ '26.347%', '7.5%', $phone ], $bottom( $column( '1_4', $gallery ) . $column( '3_4' ) ) );
		$this->assertSame( [ '', '7.5%', $phone ], $bottom( $column( '1_2', $gallery ) . $column( '1_4' ) . $column( '1_4' ) ) );
		$this->assertSame( [ '', '7.5%', $phone ], $bottom( $column( '4_4', '[et_pb_text]Lorem[/et_pb_text]' . $gallery ) ) );
		$this->assertSame( [ '5.5%', '7.5%', $phone ], $bottom( $column( '4_4', $gallery . '[et_pb_text]Lorem[/et_pb_text]' ) ) );
	}
}
