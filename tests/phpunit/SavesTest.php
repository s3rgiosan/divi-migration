<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Serializer\Portable;
use S3S\WP\DiviMigration\Serializer\Supports;
use S3S\WP\DiviMigration\Spec;
use WP_Block_Type_Registry;

/**
 * Tests the saved markup of static blocks.
 */
class SavesTest extends TestCase {

	/**
	 * The separator's background color also sets its text color class or
	 * style.
	 *
	 * @return void
	 */
	public function test_separator_writes_color_classes_and_styles(): void {
		$preset = $this->markup( Spec::block( 'core/separator', [ 'backgroundColor' => 'contrast' ] ) );
		$custom = $this->markup( Spec::block( 'core/separator', [ 'style' => [ 'color' => [ 'background' => '#123456' ] ] ] ) );

		$this->assertStringContainsString( '<hr class="wp-block-separator has-text-color has-contrast-color has-alpha-channel-opacity has-contrast-background-color has-background"/>', $preset );
		$this->assertStringContainsString( 'class="wp-block-separator has-text-color has-alpha-channel-opacity has-background" style="background-color:#123456;color:#123456"', $custom );
	}

	/**
	 * A paragraph has no drop cap class when its text is centered or aligned
	 * to the end of the line.
	 *
	 * @return void
	 */
	public function test_paragraph_drop_cap_depends_on_text_alignment(): void {
		$cases = [
			'center' => false,
			'right'  => false,
			'left'   => true,
		];

		foreach ( $cases as $text_align => $has_drop_cap ) {
			$markup = $this->markup(
				Spec::block(
					'core/paragraph',
					[
						'content' => 'Lorem ipsum.',
						'dropCap' => true,
						'style'   => [ 'typography' => [ 'textAlign' => $text_align ] ],
					]
				)
			);

			$this->assertSame( $has_drop_cap, str_contains( $markup, 'has-drop-cap' ), $text_align );
		}
	}

	/**
	 * The button link gets the text alignment class.
	 *
	 * @return void
	 */
	public function test_button_link_gets_text_alignment_class(): void {
		$markup = $this->markup(
			Spec::block(
				'core/button',
				[
					'text'  => 'Lorem',
					'url'   => 'https://example.com/',
					'style' => [ 'typography' => [ 'textAlign' => 'center' ] ],
				]
			)
		);

		$this->assertStringContainsString( '<a class="wp-block-button__link has-text-align-center wp-element-button" href="https://example.com/">Lorem</a>', $markup );
	}

	/**
	 * The cover writes its gradient on the background element.
	 *
	 * @return void
	 */
	public function test_cover_writes_gradient(): void {
		$preset = $this->markup(
			Spec::block(
				'core/cover',
				[
					'url'      => 'https://example.com/lorem.jpg',
					'gradient' => 'vivid-cyan-blue-to-vivid-purple',
					'dimRatio' => 50,
				]
			)
		);
		$custom = $this->markup( Spec::block( 'core/cover', [ 'customGradient' => 'linear-gradient(135deg,rgb(0,0,0) 0%,rgb(255,255,255) 100%)' ] ) );

		$this->assertStringContainsString( '<span aria-hidden="true" class="wp-block-cover__background has-background-dim wp-block-cover__gradient-background has-background-gradient has-vivid-cyan-blue-to-vivid-purple-gradient-background"></span>', $preset );
		$this->assertStringContainsString( 'class="wp-block-cover__background has-background-dim-100 has-background-dim has-background-gradient" style="background:linear-gradient(135deg,rgb(0,0,0) 0%,rgb(255,255,255) 100%)"', $custom );
	}

	/**
	 * A zero minimum height writes no `min-height` style. A height above zero
	 * writes it with its unit.
	 *
	 * @return void
	 */
	public function test_cover_without_minimum_height_writes_no_min_height(): void {
		$zero    = $this->markup(
			Spec::block(
				'core/cover',
				[
					'minHeight'     => 0.0,
					'minHeightUnit' => 'px',
				]
			)
		);
		$none    = $this->markup( Spec::block( 'core/cover', [ 'minHeight' => 0 ] ) );
		$nonzero = $this->markup(
			Spec::block(
				'core/cover',
				[
					'minHeight'     => 40.0,
					'minHeightUnit' => 'vh',
				]
			)
		);

		$this->assertStringNotContainsString( 'min-height', $zero );
		$this->assertStringNotContainsString( 'min-height', $none );
		$this->assertStringContainsString( 'style="min-height:40vh"', $nonzero );
	}

	/**
	 * The cover writes a video or an embedded video background.
	 *
	 * @return void
	 */
	public function test_cover_writes_video_backgrounds(): void {
		$video = $this->markup(
			Spec::block(
				'core/cover',
				[
					'url'            => 'https://example.com/lorem.mp4',
					'backgroundType' => 'video',
					'focalPoint'     => [
						'x' => 0.3,
						'y' => 0.6,
					],
				]
			)
		);
		$embed = $this->markup(
			Spec::block(
				'core/cover',
				[
					'url'            => 'https://www.youtube.com/watch?v=lorem&t=1',
					'backgroundType' => 'embed-video',
				]
			)
		);

		$this->assertStringContainsString( '<video class="wp-block-cover__video-background intrinsic-ignore" autoplay muted loop playsinline src="https://example.com/lorem.mp4" style="object-position:30% 60%" data-object-fit="cover" data-object-position="30% 60%"></video>', $video );
		$this->assertStringContainsString( '<figure class="wp-block-cover__video-background wp-block-cover__embed-background wp-block-embed"><div class="wp-block-embed__wrapper">https://www.youtube.com/watch?v=lorem&amp;t=1</div></figure>', $embed );
	}

	/**
	 * A column with a width of zero has no flex basis; a width of `0` as text
	 * has one.
	 *
	 * @return void
	 */
	public function test_column_without_width_has_no_flex_basis(): void {
		$markup = $this->markup(
			Spec::block(
				'core/columns',
				[],
				[
					Spec::block( 'core/column', [ 'width' => 0 ] ),
					Spec::block( 'core/column', [ 'width' => '0' ] ),
				]
			)
		);

		$this->assertStringContainsString( "<!-- wp:column {\"width\":0} -->\n<div class=\"wp-block-column\"></div>", $markup );
		$this->assertStringContainsString( '<div class="wp-block-column" style="flex-basis:0"></div>', $markup );
	}

	/**
	 * The Shortcode block's save drops HTML comments from the text, so a
	 * block delimiter cannot end the block early.
	 *
	 * @return void
	 */
	public function test_shortcode_save_drops_comments(): void {
		$markup = $this->markup( Spec::block( 'core/shortcode', [ 'text' => '[lorem]<!-- /wp:shortcode --><<!--!--x[/lorem]' ] ) );

		$this->assertSame( "<!-- wp:shortcode -->\n[lorem]x[/lorem]\n<!-- /wp:shortcode -->", $markup );
	}

	/**
	 * Portable markup equals the save of the same image without an ID, at a
	 * root-relative upload URL, and keeps the image's other classes.
	 *
	 * @return void
	 */
	public function test_portable_markup_drops_ids_and_host(): void {
		$base_url = wp_get_upload_dir()['baseurl'];
		$relative = wp_make_link_relative( $base_url );

		$with_id = $this->markup(
			Spec::block(
				'core/image',
				[
					'id'       => 12,
					'url'      => $base_url . '/2020/01/lorem.png',
					'sizeSlug' => 'full',
				]
			)
		);
		$without = $this->markup(
			Spec::block(
				'core/image',
				[
					'url'      => $relative . '/2020/01/lorem.png',
					'sizeSlug' => 'full',
				]
			)
		);

		$raw = '<p><img src="' . $base_url . '/x.png" class="wp-image-7 alignnone size-full"></p>';

		$this->assertSame( $without, Portable::markup( $with_id ) );
		$this->assertSame( '<p><img src="' . $relative . '/x.png" class="alignnone size-full"></p>', Portable::markup( $raw ) );
	}

	/**
	 * Portable markup drops the attachment ID of a background image, at the
	 * base style and in a viewport state.
	 *
	 * @return void
	 */
	public function test_portable_markup_drops_background_image_ids(): void {
		$image = [
			'url'    => 'https://example.com/lorem.png',
			'source' => 'file',
			'title'  => '',
			'id'     => 55,
		];

		$markup = $this->markup(
			Spec::block(
				'core/group',
				[
					'style' => [
						'background' => [ 'backgroundImage' => $image ],
						'@tablet'    => [ 'background' => [ 'backgroundImage' => $image ] ],
					],
				]
			)
		);

		$portable = Portable::markup( $markup );

		$this->assertStringContainsString( '"id":55', $markup );
		$this->assertStringNotContainsString( '"id":55', $portable );
		$this->assertStringContainsString( 'https://example.com/lorem.png', $portable );
	}

	/**
	 * Portable markup drops the attachment ID of a background image on a
	 * block with a namespace, and keeps the other attributes.
	 *
	 * @return void
	 */
	public function test_portable_markup_drops_background_image_ids_of_namespaced_blocks(): void {
		$markup = '<!-- wp:outstand/slide {"style":{"background":{"backgroundImage":{"url":"https://example.com/example.jpg","id":123,"source":"file"}}}} -->'
			. "\n" . '<div class="wp-block-outstand-slide"></div>'
			. "\n" . '<!-- /wp:outstand/slide -->';

		$this->assertSame(
			'<!-- wp:outstand/slide {"style":{"background":{"backgroundImage":{"url":"https://example.com/example.jpg","source":"file"}}}} -->'
				. "\n" . '<div class="wp-block-outstand-slide"></div>'
				. "\n" . '<!-- /wp:outstand/slide -->',
			Portable::markup( $markup )
		);
	}

	/**
	 * Portable markup drops the ID attributes of a core block, with or
	 * without the `core/` namespace, and keeps the `id` attribute of a block
	 * in another namespace.
	 *
	 * @return void
	 */
	public function test_portable_markup_drops_ids_of_core_blocks_only(): void {
		$this->assertSame( '<!-- wp:image {"sizeSlug":"full"} /-->', Portable::markup( '<!-- wp:image {"id":123,"sizeSlug":"full"} /-->' ) );
		$this->assertSame( '<!-- wp:core/image {"sizeSlug":"full"} /-->', Portable::markup( '<!-- wp:core/image {"id":123,"sizeSlug":"full"} /-->' ) );
		$this->assertSame( '<!-- wp:media-text {"mediaType":"image"} /-->', Portable::markup( '<!-- wp:media-text {"mediaId":123,"mediaLink":"https://example.com/?attachment_id=123","mediaType":"image"} /-->' ) );
		$this->assertSame( '<!-- wp:example/image {"id":123} /-->', Portable::markup( '<!-- wp:example/image {"id":123} /-->' ) );
	}

	/**
	 * The social icons write their size, label and icon color classes on a
	 * list.
	 *
	 * @return void
	 */
	public function test_social_links_write_their_classes(): void {
		$plain  = $this->markup( Spec::block( 'core/social-links' ) );
		$styled = $this->markup(
			Spec::block(
				'core/social-links',
				[
					'className'                => 'is-style-logos-only',
					'size'                     => 'has-large-icon-size',
					'showLabels'               => true,
					'iconColorValue'           => '#123456',
					'iconBackgroundColorValue' => '#654321',
				]
			)
		);

		$this->assertStringContainsString( '<ul class="wp-block-social-links"></ul>', $plain );
		$this->assertStringContainsString( '<ul class="wp-block-social-links has-large-icon-size has-visible-labels has-icon-color has-icon-background-color is-style-logos-only"></ul>', $styled );
	}

	/**
	 * A block without color support gets no color classes.
	 *
	 * @return void
	 */
	public function test_block_without_color_support_gets_no_color_classes(): void {
		$attributes = [
			'backgroundColor' => 'contrast',
			'textColor'       => 'base',
		];

		$spacer    = new Supports( WP_Block_Type_Registry::get_instance()->get_registered( 'core/spacer' ) );
		$paragraph = new Supports( WP_Block_Type_Registry::get_instance()->get_registered( 'core/paragraph' ) );

		$this->assertSame( 'wp-block-spacer', $spacer->props( $attributes )['class'] );
		$this->assertStringContainsString( 'has-contrast-background-color', $paragraph->props( $attributes )['class'] );
	}

	/**
	 * A gradient drops the background color class: a custom gradient on a
	 * block wrapper with gradient support, and any gradient on an inner
	 * element.
	 *
	 * @return void
	 */
	public function test_gradient_drops_background_color_class(): void {
		$group = new Supports( WP_Block_Type_Registry::get_instance()->get_registered( 'core/group' ) );

		$custom = $group->props(
			[
				'backgroundColor' => 'contrast',
				'style'           => [ 'color' => [ 'gradient' => 'linear-gradient(red,blue)' ] ],
			]
		)['class'];

		$this->assertStringNotContainsString( 'has-contrast-background-color', $custom );
		$this->assertStringContainsString( 'has-background', $custom );

		$inner = $group->color_classes(
			[
				'backgroundColor' => 'contrast',
				'gradient'        => 'vivid',
			],
			true
		);

		$this->assertStringNotContainsString( 'has-contrast-background-color', $inner );
		$this->assertStringContainsString( 'has-vivid-gradient-background', $inner );
	}

	/**
	 * A preset font size goes in the `fontSize` attribute, which the editor
	 * reads, and the style keeps the other typography values. A custom font
	 * size stays in the style.
	 *
	 * @return void
	 */
	public function test_preset_font_size_goes_in_font_size_attribute(): void {
		$preset = $this->markup(
			Spec::block(
				'core/paragraph',
				[
					'content' => 'Lorem ipsum.',
					'style'   => [ 'typography' => [ 'fontSize' => 'var:preset|font-size|medium' ] ],
				]
			)
		);
		$mixed  = $this->markup(
			Spec::block(
				'core/paragraph',
				[
					'content' => 'Lorem ipsum.',
					'style'   => [
						'typography' => [
							'fontSize'   => 'var:preset|font-size|large',
							'lineHeight' => '1.5',
						],
					],
				]
			)
		);
		$custom = $this->markup(
			Spec::block(
				'core/paragraph',
				[
					'content' => 'Lorem ipsum.',
					'style'   => [ 'typography' => [ 'fontSize' => '17px' ] ],
				]
			)
		);

		$preset_attributes = parse_blocks( $preset )[0]['attrs'];
		$mixed_attributes  = parse_blocks( $mixed )[0]['attrs'];
		$custom_attributes = parse_blocks( $custom )[0]['attrs'];

		$this->assertSame( 'medium', $preset_attributes['fontSize'] );
		$this->assertArrayNotHasKey( 'style', $preset_attributes );
		$this->assertStringContainsString( 'has-medium-font-size', $preset );

		$this->assertSame( 'large', $mixed_attributes['fontSize'] );
		$this->assertSame( [ 'typography' => [ 'lineHeight' => '1.5' ] ], $mixed_attributes['style'] );

		$this->assertArrayNotHasKey( 'fontSize', $custom_attributes );
		$this->assertSame( '17px', $custom_attributes['style']['typography']['fontSize'] );
	}

	/**
	 * Returns the block markup for a block spec.
	 *
	 * @param array $spec Block spec.
	 * @return string
	 */
	private function markup( array $spec ): string {
		return Converter::create()->serializer()->serialize( [ $spec ] );
	}
}
