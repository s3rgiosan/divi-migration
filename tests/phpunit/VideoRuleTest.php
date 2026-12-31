<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the video rule: embeds for video services, the Video block for
 * files, the host check and the attachment lookup.
 */
class VideoRuleTest extends WP_UnitTestCase {

	/**
	 * Converts a video module with a source.
	 *
	 * @param string $src Video source.
	 * @return array[]
	 */
	private function specs( string $src ): array {
		return Converter::create()->convert_content( '[et_pb_video src="' . $src . '"][/et_pb_video]' );
	}

	/**
	 * Returns the block markup for a video module with a source.
	 *
	 * @param string $src Video source.
	 * @return string
	 */
	private function markup( string $src ): string {
		$converter = Converter::create();

		return $converter->serializer()->serialize( $converter->convert_content( '[et_pb_video src="' . $src . '"][/et_pb_video]' ) );
	}

	/**
	 * Video service URLs convert to an Embed block with the provider.
	 *
	 * @return void
	 */
	public function test_video_service_urls_become_embeds(): void {
		$urls = [
			'https://www.youtube.com/watch?v=abc123' => 'youtube',
			'https://youtu.be/abc123'                => 'youtube',
			'https://vimeo.com/123456'               => 'vimeo',
			'https://player.vimeo.com/video/123456'  => 'vimeo',
			'https://YOUTUBE.com/watch?v=abc123'     => 'youtube',
		];

		foreach ( $urls as $url => $provider ) {
			$specs = $this->specs( $url );

			$this->assertCount( 1, $specs, $url );
			$this->assertSame( 'core/embed', $specs[0]['name'], $url );
			$this->assertSame( $url, $specs[0]['attributes']['url'], $url );
			$this->assertSame( 'video', $specs[0]['attributes']['type'], $url );
			$this->assertSame( $provider, $specs[0]['attributes']['providerNameSlug'], $url );
			$this->assertTrue( $specs[0]['attributes']['responsive'], $url );
			$this->assertSame( 'wp-embed-aspect-16-9 wp-has-aspect-ratio', $specs[0]['attributes']['className'], $url );
		}
	}

	/**
	 * A YouTube `/embed/<id>` URL becomes the watch URL that oEmbed resolves,
	 * preserving both the playlist and start time in the watch URL.
	 *
	 * We keep the playlist even though YouTube oEmbed can omit the start
	 * time from the rendered player when a playlist is present.
	 *
	 * @return void
	 */
	public function test_youtube_embed_urls_become_watch_urls(): void {
		$urls = [
			'https://www.youtube-nocookie.com/embed/abc123' => 'https://www.youtube.com/watch?v=abc123',
			'https://www.youtube.com/embed/abc123'       => 'https://www.youtube.com/watch?v=abc123',
			'https://www.youtube.com/embed/abc123?start=42&rel=0' => 'https://www.youtube.com/watch?v=abc123&t=42',
			'https://www.youtube.com/embed/abc123?list=PLabc_1-2' => 'https://www.youtube.com/watch?v=abc123&list=PLabc_1-2',
			'https://www.youtube-nocookie.com/embed/abc123?list=PLabc&start=42' => 'https://www.youtube.com/watch?v=abc123&list=PLabc&t=42',
			'https://www.youtube.com/embed/abc123?list%5B%5D=bad' => 'https://www.youtube.com/watch?v=abc123',
			'https://www.youtube.com/embed/abc123?start=lorem' => 'https://www.youtube.com/watch?v=abc123',
			'https://www.youtube.com/watch?v=abc123&t=5' => 'https://www.youtube.com/watch?v=abc123&t=5',
			'https://youtu.be/abc123'                    => 'https://youtu.be/abc123',
		];

		foreach ( $urls as $url => $expected ) {
			$specs = $this->specs( $url );

			$this->assertSame( 'core/embed', $specs[0]['name'], $url );
			$this->assertSame( 'youtube', $specs[0]['attributes']['providerNameSlug'], $url );
			$this->assertSame( $expected, $specs[0]['attributes']['url'], $url );
		}
	}

	/**
	 * A videoseries embed identifies a playlist instead of a single video.
	 *
	 * @return void
	 */
	public function test_youtube_playlist_embeds_keep_the_list_id(): void {
		$expected = 'https://www.youtube.com/playlist?list=PLabc_1-2';

		foreach ( [ 'www.youtube.com', 'www.youtube-nocookie.com' ] as $host ) {
			$specs = $this->specs( 'https://' . $host . '/embed/videoseries?list=PLabc_1-2' );

			$this->assertSame( $expected, $specs[0]['attributes']['url'] );
		}

		$url = 'https://www.youtube.com/embed/videoseries';

		$this->assertSame( $url, $this->specs( $url )[0]['attributes']['url'] );
	}

	/**
	 * The embed markup holds the provider classes and the URL.
	 *
	 * @return void
	 */
	public function test_embed_markup_holds_provider_and_url(): void {
		$markup = $this->markup( 'https://vimeo.com/123456' );

		$this->assertStringStartsWith( '<!-- wp:embed ', $markup );
		$this->assertStringContainsString( '"providerNameSlug":"vimeo"', $markup );
		$this->assertStringContainsString( 'is-provider-vimeo wp-block-embed-vimeo', $markup );
		$this->assertStringContainsString( '<div class="wp-block-embed__wrapper">' . "\n" . 'https://vimeo.com/123456' . "\n" . '</div>', $markup );
	}

	/**
	 * The URL of any oEmbed provider becomes an Embed block, and the slug is
	 * the editor's slug for the provider.
	 *
	 * @return void
	 */
	public function test_other_oembed_providers_become_embeds(): void {
		$specs = $this->specs( 'https://www.dailymotion.com/video/lorem' );

		$this->assertSame( 'core/embed', $specs[0]['name'] );
		$this->assertSame( 'dailymotion', $specs[0]['attributes']['providerNameSlug'] );
		$this->assertTrue( $specs[0]['attributes']['responsive'] );

		$unknown = $this->specs( 'https://example.com/lorem' );

		$this->assertSame( 'core/video', $unknown[0]['name'] );
	}

	/**
	 * A video file on an oEmbed provider's host stays a Video block.
	 *
	 * @return void
	 */
	public function test_video_file_on_provider_host_stays_video(): void {
		$specs = $this->specs( 'https://wordpress.tv/wp-content/uploads/lorem.mp4' );

		$this->assertSame( 'core/video', $specs[0]['name'] );
	}

	/**
	 * The overlay image, and the WebM source next to an MP4 source, add notes.
	 *
	 * @return void
	 */
	public function test_dropped_overlay_and_webm_add_notes(): void {
		$converter = Converter::create();
		$converter->convert_content( '[et_pb_video src="https://example.com/lorem.mp4" src_webm="https://example.com/lorem.webm" image_src="https://example.com/lorem.png"][/et_pb_video]' );

		$this->assertArrayHasKey( 'not converted: video overlay image', $converter->report()['et_pb_video'] );
		$this->assertArrayHasKey( 'not converted: webm video source', $converter->report()['et_pb_video'] );

		$alone = Converter::create();
		$alone->convert_content( '[et_pb_video src_webm="https://example.com/lorem.webm"][/et_pb_video]' );

		$this->assertArrayNotHasKey( 'not converted: webm video source', $alone->report()['et_pb_video'] ?? [] );
	}

	/**
	 * A file URL converts to a Video block with the source.
	 *
	 * @return void
	 */
	public function test_file_url_becomes_video_block(): void {
		$specs = $this->specs( 'https://example.com/wp-content/uploads/lorem.mp4' );

		$this->assertSame( 'core/video', $specs[0]['name'] );
		$this->assertSame( 'https://example.com/wp-content/uploads/lorem.mp4', $specs[0]['attributes']['src'] );
		$this->assertArrayNotHasKey( 'id', $specs[0]['attributes'] );

		$markup = $this->markup( 'https://example.com/wp-content/uploads/lorem.mp4' );

		$this->assertStringContainsString( '<figure class="wp-block-video"><video controls src="https://example.com/wp-content/uploads/lorem.mp4"></video></figure>', $markup );
	}

	/**
	 * The WebM source is the fallback when the module has no MP4 source.
	 *
	 * @return void
	 */
	public function test_webm_source_is_the_fallback(): void {
		$specs = Converter::create()->convert_content( '[et_pb_video src_webm="https://example.com/wp-content/uploads/lorem.webm"][/et_pb_video]' );

		$this->assertSame( 'core/video', $specs[0]['name'] );
		$this->assertSame( 'https://example.com/wp-content/uploads/lorem.webm', $specs[0]['attributes']['src'] );
	}

	/**
	 * A module without a source converts to nothing.
	 *
	 * @return void
	 */
	public function test_module_without_source_converts_to_nothing(): void {
		$this->assertSame( [], Converter::create()->convert_content( '[et_pb_video][/et_pb_video]' ) );
	}

	/**
	 * A host that only ends with a service name, or has it in the path or
	 * query, is not that service.
	 *
	 * @return void
	 */
	public function test_spoofed_hosts_are_not_embeds(): void {
		$urls = [
			'https://notyoutube.com/watch?v=abc123',
			'https://youtube.com.example.com/watch?v=abc123',
			'https://example.com/youtube.com/lorem.mp4',
			'https://example.com/lorem.mp4?ref=vimeo.com',
			'https://fakevimeo.com/123456',
		];

		foreach ( $urls as $url ) {
			$specs = $this->specs( $url );

			$this->assertSame( 'core/video', $specs[0]['name'], $url );
			$this->assertSame( $url, $specs[0]['attributes']['src'], $url );
		}
	}

	/**
	 * A file in the media library gets the attachment ID.
	 *
	 * @return void
	 */
	public function test_media_library_file_gets_attachment_id(): void {
		$attachment = self::factory()->attachment->create(
			[
				'post_mime_type' => 'video/mp4',
				'file'           => '2020/01/lorem.mp4',
			]
		);
		$url        = wp_get_upload_dir()['baseurl'] . '/2020/01/lorem.mp4';

		$specs = $this->specs( $url );

		$this->assertSame( 'core/video', $specs[0]['name'] );
		$this->assertSame( $attachment, $specs[0]['attributes']['id'] );
		$this->assertStringContainsString( '"id":' . $attachment, $this->markup( $url ) );
	}

	/**
	 * The module class and anchor reach the block.
	 *
	 * @return void
	 */
	public function test_module_class_and_anchor_reach_the_block(): void {
		$specs = Converter::create()->convert_content( '[et_pb_video src="https://youtu.be/abc123" module_class="lorem-video" module_id="ipsum"][/et_pb_video]' );

		$this->assertSame( 'wp-embed-aspect-16-9 wp-has-aspect-ratio lorem-video', $specs[0]['attributes']['className'] );
		$this->assertSame( 'ipsum', $specs[0]['attributes']['anchor'] );
	}

	/**
	 * A module with a different phone source puts its module ID on one
	 * Group around the blocks, so the page has one element with the ID.
	 *
	 * @return void
	 */
	public function test_sources_per_viewport_share_one_anchor(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_video src="https://example.com/lorem.mp4" src_phone="https://youtu.be/abc123" src_last_edited="on|phone" module_id="ipsum" module_class="lorem-video" admin_label="Dolor"][/et_pb_video]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'ipsum', $specs[0]['attributes']['anchor'] );
		$this->assertSame( 'lorem-video', $specs[0]['attributes']['className'] );
		$this->assertSame( 'Dolor', $specs[0]['attributes']['metadata']['name'] );
		$this->assertArrayNotHasKey( 'blockVisibility', $specs[0]['attributes']['metadata'] );
		$this->assertCount( 2, $specs[0]['innerBlocks'] );

		foreach ( $specs[0]['innerBlocks'] as $inner ) {
			$this->assertArrayNotHasKey( 'anchor', $inner['attributes'] );
			$this->assertArrayNotHasKey( 'name', $inner['attributes']['metadata'] );
			$this->assertStringNotContainsString( 'lorem-video', $inner['attributes']['className'] ?? '' );
		}

		$this->assertSame( 'wp-embed-aspect-16-9 wp-has-aspect-ratio', $specs[0]['innerBlocks'][1]['attributes']['className'] );

		$markup = $converter->serializer()->serialize( $specs );

		$this->assertSame( 1, substr_count( $markup, 'id="ipsum"' ) );
	}

	/**
	 * The Group of a module with more than one source is hidden on the
	 * viewports that hide all of its blocks.
	 *
	 * @return void
	 */
	public function test_source_group_hides_where_no_source_shows(): void {
		$specs = Converter::create()->convert_content( '[et_pb_video src="https://example.com/lorem.mp4" src_tablet="https://example.com/ipsum.mp4" src_phone="" src_last_edited="on|phone"][/et_pb_video]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( [ 'mobile' => false ], $specs[0]['attributes']['metadata']['blockVisibility']['viewport'] );
		$this->assertArrayNotHasKey( 'anchor', $specs[0]['attributes'] );
	}

	/**
	 * A module with one source keeps its module ID on the Video or Embed
	 * block, with no Group.
	 *
	 * @return void
	 */
	public function test_single_source_keeps_anchor_on_block(): void {
		$converter = Converter::create();
		$blocks    = [
			'https://example.com/lorem.mp4' => 'core/video',
			'https://youtu.be/abc123'       => 'core/embed',
		];

		foreach ( $blocks as $src => $name ) {
			$specs = $converter->convert_content( '[et_pb_video src="' . $src . '" module_id="ipsum"][/et_pb_video]' );

			$this->assertCount( 1, $specs, $src );
			$this->assertSame( $name, $specs[0]['name'], $src );
			$this->assertSame( 'ipsum', $specs[0]['attributes']['anchor'], $src );
			$this->assertSame( 1, substr_count( $converter->serializer()->serialize( $specs ), 'id="ipsum"' ), $src );
		}
	}

	/**
	 * Returns the block name, source and hidden viewports of each block that
	 * a video module converts to. The blocks of a module with more than one
	 * source come from inside the module's Group.
	 *
	 * @param string $attributes Module attributes.
	 * @return array<int, array{0: string, 1: string, 2: array<string, bool>}>
	 */
	private function variants( string $attributes ): array {
		$specs = Converter::create()->convert_content( '[et_pb_video ' . $attributes . '][/et_pb_video]' );

		if ( 1 === count( $specs ) && 'core/group' === $specs[0]['name'] ) {
			$specs = $specs[0]['innerBlocks'];
		}

		return array_map(
			fn( array $spec ) => [
				$spec['name'],
				$spec['attributes']['src'] ?? $spec['attributes']['url'],
				$spec['attributes']['metadata']['blockVisibility']['viewport'] ?? [],
			],
			$specs
		);
	}

	/**
	 * An empty tablet source hides the video on tablets. An empty phone
	 * source after an empty tablet source shows the desktop video, as Divi
	 * does.
	 *
	 * @return void
	 */
	public function test_empty_tablet_source_hides_video_on_tablet(): void {
		$expected = [ [ 'core/video', 'https://example.com/lorem.mp4', [ 'tablet' => false ] ] ];

		$this->assertSame( $expected, $this->variants( 'src="https://example.com/lorem.mp4" src_tablet="" src_phone="" src_last_edited="on|phone"' ) );
		$this->assertSame( $expected, $this->variants( 'src="https://example.com/lorem.mp4" src_tablet="" src_last_edited="on|tablet"' ) );
	}

	/**
	 * An empty phone source hides the video on phones when the tablet has a
	 * source, and each source shows only on its viewports.
	 *
	 * @return void
	 */
	public function test_sources_per_viewport(): void {
		$this->assertSame(
			[
				[
					'core/video',
					'https://example.com/lorem.mp4',
					[
						'mobile' => false,
						'tablet' => false,
					],
				],
				[
					'core/video',
					'https://example.com/ipsum.mp4',
					[
						'mobile'  => false,
						'desktop' => false,
					],
				],
			],
			$this->variants( 'src="https://example.com/lorem.mp4" src_tablet="https://example.com/ipsum.mp4" src_phone="" src_last_edited="on|phone"' )
		);

		$this->assertSame(
			[
				[ 'core/video', 'https://example.com/lorem.mp4', [ 'mobile' => false ] ],
				[
					'core/embed',
					'https://youtu.be/abc123',
					[
						'tablet'  => false,
						'desktop' => false,
					],
				],
			],
			$this->variants( 'src="https://example.com/lorem.mp4" src_phone="https://youtu.be/abc123" src_last_edited="on|phone"' )
		);

		$this->assertSame(
			[ [ 'core/video', 'https://example.com/lorem.mp4', [ 'mobile' => false ] ] ],
			$this->variants( 'src="https://example.com/lorem.mp4" src_phone="" src_last_edited="on|phone"' )
		);
	}

	/**
	 * Responsive sources apply only when `src_last_edited` starts with `on`,
	 * and the viewports that `disabled_on` hides stay hidden.
	 *
	 * @return void
	 */
	public function test_responsive_sources_need_the_switch_and_keep_disabled_on(): void {
		$this->assertSame(
			[ [ 'core/video', 'https://example.com/lorem.mp4', [] ] ],
			$this->variants( 'src="https://example.com/lorem.mp4" src_tablet="" src_phone="" src_last_edited="off|desktop"' )
		);

		$this->assertSame(
			[
				[
					'core/video',
					'https://example.com/lorem.mp4',
					[
						'mobile' => false,
						'tablet' => false,
					],
				],
			],
			$this->variants( 'src="https://example.com/lorem.mp4" src_tablet="" src_last_edited="on|tablet" disabled_on="on|off|off"' )
		);

		$this->assertSame( [], $this->variants( 'src="https://example.com/lorem.mp4" src_tablet="" src_phone="" src_last_edited="on|phone" disabled_on="on|off|on"' ) );
	}

	/**
	 * A URL with HTML entities between its parameters is decoded.
	 *
	 * @return void
	 */
	public function test_source_url_is_decoded(): void {
		$url = fn( string $src ) => $this->specs( $src )[0]['attributes'];

		$this->assertSame( 'https://www.youtube.com/watch?v=abc123&t=42', $url( 'https://www.youtube.com/watch?v=abc123&amp;t=42' )['url'] );
		$this->assertSame( 'https://www.youtube.com/watch?v=abc123&t=42', $url( 'https://www.youtube.com/embed/abc123?rel=0&#038;start=42' )['url'] );
		$this->assertSame( 'https://example.com/lorem.mp4?a=1&b=2', $url( 'https://example.com/lorem.mp4?a=1&amp;b=2' )['src'] );
	}
}
