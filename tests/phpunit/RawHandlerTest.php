<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Serializer\Classes;
use S3S\WP\DiviMigration\Serializer\RawHandler;
use S3S\WP\DiviMigration\Serializer\Serializer;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Targets\CoreTable;

/**
 * Tests the raw handler through the serializer, with classic content as
 * `convert --classic` reads it: after `wpautop()`.
 */
class RawHandlerTest extends TestCase {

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
	 * Returns the cases for the `more` comment: the classic content and the
	 * More block attributes it gets.
	 *
	 * @return array[]
	 */
	public static function data_more(): array {
		return [
			'bare'                  => [ "Lorem ipsum.\n\n<!--more-->\n\nDolor sit amet.", [] ],
			'in a paragraph'        => [ "<p>Lorem ipsum.</p>\n<p><!--more--></p>\n<p>Dolor sit amet.</p>", [] ],
			'inline after text'     => [ 'Lorem ipsum.<!--more-->Dolor sit amet.', [] ],
			'custom text'           => [ "Lorem ipsum.\n\n<!--more Read on-->\n\nDolor sit amet.", [ 'customText' => 'Read on' ] ],
			'noteaser on same line' => [ "Lorem ipsum.\n\n<!--more--><!--noteaser-->\n\nDolor sit amet.", [ 'noTeaser' => true ] ],
			'qTranslate comments'   => [ '<!--:en-->Lorem ipsum.<!--:--><!--more--><!--:en-->Dolor sit amet.<!--:-->', [] ],
		];
	}

	/**
	 * The `more` comment becomes a More block between the paragraphs around
	 * it.
	 *
	 * @dataProvider data_more
	 *
	 * @param string $html       Classic content.
	 * @param array  $attributes More block attributes.
	 * @return void
	 */
	public function test_more_comment_becomes_more_block( string $html, array $attributes ): void {
		$blocks = $this->blocks( $html );

		$this->assertSame( [ 'core/paragraph', 'core/more', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( $attributes, $blocks[1]['attrs'] );
		$this->assertStringContainsString( 'Lorem ipsum.', $blocks[0]['innerHTML'] );
		$this->assertStringContainsString( 'Dolor sit amet.', $blocks[2]['innerHTML'] );
		$this->assertStringNotContainsString( '<!--:', $this->markup( $html ) );
	}

	/**
	 * A `noteaser` comment on the line after `more` sets `noTeaser`, as core
	 * reads it anywhere in the content and the editor's raw handler reads it
	 * from any later sibling of `more`. `wpautop()` puts a `<br />` between
	 * the two comments.
	 *
	 * @return void
	 */
	public function test_noteaser_on_next_line_sets_no_teaser(): void {
		$blocks = $this->blocks( "Lorem ipsum.\n\n<!--more-->\n<!--noteaser-->\n\nDolor sit amet." );
		$more   = array_values( array_filter( $blocks, fn( array $block ) => 'core/more' === $block['blockName'] ) );

		$this->assertCount( 1, $more );
		$this->assertSame( [ 'noTeaser' => true ], $more[0]['attrs'] );
		$this->assertSame( [ 'core/paragraph', 'core/more', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
	}

	/**
	 * The `nextpage` comment becomes a Page Break block.
	 *
	 * @return void
	 */
	public function test_nextpage_comment_becomes_page_break_block(): void {
		$blocks = $this->blocks( "Lorem ipsum.\n\n<!--nextpage-->\n\nDolor sit amet." );

		$this->assertSame( [ 'core/paragraph', 'core/nextpage', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
	}

	/**
	 * Block comments on their own lines in classic content stay out of the
	 * HTML of the blocks around them.
	 *
	 * @return void
	 */
	public function test_block_comments_on_own_lines_stay_out_of_block_html(): void {
		$blocks = $this->blocks( "<p>Lorem ipsum.</p>\n<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->\n<p>Dolor sit amet.</p>" );

		$this->assertContains( 'core/separator', array_column( $blocks, 'blockName' ) );
		$this->assert_flat_blocks( $blocks );
	}

	/**
	 * A block comment on the line after text stays out of the paragraph's
	 * HTML. `wpautop()` puts the comment inside the paragraph; the block
	 * stays a block with its attributes, and the paragraph before it ends
	 * without a line break.
	 *
	 * @return void
	 */
	public function test_block_comment_after_text_line_stays_out_of_paragraph_html(): void {
		$blocks = $this->blocks( "Lorem ipsum.\n<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Dolor sit amet.</p>\n<!-- /wp:paragraph -->" );

		$this->assert_flat_blocks( $blocks );
		$this->assertSame( [ 'core/paragraph', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( [ 'align' => 'center' ], $blocks[1]['attrs'] );
		$this->assertSame( '<p>Lorem ipsum.</p>', trim( $blocks[0]['innerHTML'] ) );
	}

	/**
	 * Serialized blocks in text keep their attributes and markup, and the
	 * paragraph tags that `wpautop()` writes around their delimiters leave no
	 * empty paragraph and no line break.
	 *
	 * @return void
	 */
	public function test_serialized_blocks_in_text_stay_as_they_are(): void {
		$blocks = $this->blocks( "Lorem ipsum.\n<!-- wp:group {\"className\":\"is-style-lorem\"} -->\n<div class=\"wp-block-group is-style-lorem\"><!-- wp:paragraph -->\n<p>Dolor sit amet.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->\nConsectetur adipiscing." );

		$this->assertSame( [ 'core/paragraph', 'core/group', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( [ 'className' => 'is-style-lorem' ], $blocks[1]['attrs'] );
		$this->assertSame( "\n<div class=\"wp-block-group is-style-lorem\">", $blocks[1]['innerContent'][0] );
		$this->assertSame( '<p>Dolor sit amet.</p>', trim( $blocks[1]['innerBlocks'][0]['innerHTML'] ) );
		$this->assertSame( '<p>Lorem ipsum.</p>', trim( $blocks[0]['innerHTML'] ) );
		$this->assertSame( '<p>Consectetur adipiscing.</p>', trim( $blocks[2]['innerHTML'] ) );
	}

	/**
	 * Returns the cases for block markup in a Divi text module: as the Divi
	 * builder saves it, and with the paragraph tags that `wpautop()` writes.
	 *
	 * @return array[]
	 */
	public static function data_block_markup_in_divi_text(): array {
		return [
			'as saved'    => [ "Lorem ipsum.\n<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Dolor sit amet.</p>\n<!-- /wp:paragraph -->" ],
			'after autop' => [ "<p>Lorem ipsum.<br />\n<!-- wp:paragraph {\"align\":\"center\"} --></p>\n<p class=\"has-text-align-center\">Dolor sit amet.</p>\n<p><!-- /wp:paragraph --></p>" ],
		];
	}

	/**
	 * Block markup in a Divi text module stays a block with its attributes.
	 * The text before it gets no line break, and no empty paragraph follows
	 * the block.
	 *
	 * @dataProvider data_block_markup_in_divi_text
	 *
	 * @param string $text Text module content.
	 * @return void
	 */
	public function test_block_markup_in_divi_text_keeps_its_attributes( string $text ): void {
		$blocks = $this->divi_text_blocks( $text );

		$this->assertSame( [ 'core/paragraph', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( '<p>Lorem ipsum.</p>', trim( $blocks[0]['innerHTML'] ) );
		$this->assertSame( [ 'align' => 'center' ], $blocks[1]['attrs'] );
		$this->assertSame( '<p class="has-text-align-center">Dolor sit amet.</p>', trim( $blocks[1]['innerHTML'] ) );
	}

	/**
	 * Block delimiters that do not pair up are removed, and the HTML around
	 * them converts as usual.
	 *
	 * @return void
	 */
	public function test_unpaired_block_delimiters_are_removed(): void {
		$blocks = $this->raw_blocks( '<p>Lorem ipsum.</p><!-- wp:paragraph --><p>Dolor sit amet.</p>' );

		$this->assert_flat_blocks( $blocks );
		$this->assertSame( [ 'core/paragraph', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
	}

	/**
	 * A linked image already in a figure stays in that figure and keeps its
	 * link, relationship and target.
	 *
	 * @return void
	 */
	public function test_linked_image_in_figure_keeps_link(): void {
		$blocks = $this->raw_blocks( '<figure class="wp-block-image"><a href="https://example.com/lorem/" rel="noopener" target="_blank"><img src="https://example.com/lorem.jpg" alt="Lorem"></a></figure>' );

		$this->assertSame( [ 'core/image' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( 'custom', $blocks[0]['attrs']['linkDestination'] );
		$this->assertSame( 1, substr_count( $blocks[0]['innerHTML'], '<figure' ) );
		$this->assertStringContainsString( '<a href="https://example.com/lorem/" target="_blank" rel="noopener"><img src="https://example.com/lorem.jpg" alt="Lorem"/></a>', $blocks[0]['innerHTML'] );
	}

	/**
	 * Image size attributes with the value `undefined` are dropped, in a
	 * figure and in a paragraph with text.
	 *
	 * @return void
	 */
	public function test_image_size_undefined_is_dropped(): void {
		$inline = $this->raw_blocks( '<p>Lorem <img src="https://example.com/lorem.svg" width="undefined" height="undefined" alt="Lorem" class="wp-image-5"> ipsum</p>' );
		$alone  = $this->raw_blocks( '<p><img src="https://example.com/lorem.svg" width="undefined" height="undefined" alt="Lorem"></p>' );
		$markup = $inline[0]['innerHTML'] . $alone[0]['innerHTML'] . wp_json_encode( [ $inline, $alone ] );

		$this->assertStringNotContainsString( 'undefined', $markup );
		$this->assertStringContainsString( '<img src="https://example.com/lorem.svg"', $inline[0]['innerHTML'] );
	}

	/**
	 * An image with a width in percent keeps it as the block width, with an
	 * automatic height.
	 *
	 * @return void
	 */
	public function test_image_keeps_percent_width(): void {
		$plain  = $this->raw_blocks( '<p><img class="aligncenter" src="https://example.com/lorem.jpg" alt="" width="80%" /></p>' )[0];
		$height = $this->raw_blocks( '<p><img src="https://example.com/lorem.jpg" alt="" width="62.5%" height="300" /></p>' )[0];

		$this->assertSame( '80%', $plain['attrs']['width'] );
		$this->assertSame( 'auto', $plain['attrs']['height'] );
		$this->assertStringContainsString( 'style="width:80%;height:auto"', $plain['innerHTML'] );
		$this->assertStringContainsString( 'is-resized', $plain['innerHTML'] );

		$this->assertSame( '62.5%', $height['attrs']['width'] );
		$this->assertSame( 'auto', $height['attrs']['height'] );
		$this->assertArrayNotHasKey( 'aspectRatio', $height['attrs'] );
	}

	/**
	 * A paragraph that holds only an image, alone or in a link, gives an
	 * Image block and no empty Paragraph block. A paragraph with text next
	 * to an aligned image keeps its text.
	 *
	 * @return void
	 */
	public function test_image_only_paragraph_leaves_no_empty_paragraph(): void {
		$alone   = $this->raw_blocks( "<p><img src=\"https://example.com/lorem.svg\" width=\"undefined\" alt=\"Lorem\"></p>\n<p>Lorem ipsum.</p>" );
		$linked  = $this->raw_blocks( '<p>&nbsp;<a href="https://example.com/"><img src="https://example.com/lorem.jpg" alt="Lorem"></a></p>' );
		$aligned = $this->raw_blocks( '<blockquote><p><img class="alignright" src="https://example.com/lorem.jpg" alt="Lorem">Dolor sit amet.</p></blockquote>' );
		$quote   = $this->raw_blocks( '<blockquote><p><img src="https://example.com/lorem.jpg" alt="Lorem"></p></blockquote>' );
		$divi    = $this->divi_text_blocks( '<p><img src="https://example.com/lorem.svg" width="undefined" height="undefined" alt="Lorem"></p>' );

		$this->assertSame( [ 'core/image', 'core/paragraph' ], array_column( $alone, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum.', $alone[1]['innerHTML'] );
		$this->assertSame( [ 'core/image' ], array_column( $linked, 'blockName' ) );
		$this->assertSame( [ 'core/image', 'core/paragraph' ], array_column( $aligned[0]['innerBlocks'], 'blockName' ) );
		$this->assertStringContainsString( 'Dolor sit amet.', $aligned[0]['innerBlocks'][1]['innerHTML'] );
		$this->assertSame( [ 'core/image' ], array_column( $quote[0]['innerBlocks'], 'blockName' ) );
		$this->assertSame( [ 'core/image' ], array_column( array_filter( $divi, fn( array $block ) => null !== $block['blockName'] ), 'blockName' ) );
	}

	/**
	 * An image in a paragraph inside a `<div>` keeps its paragraph in the
	 * Custom HTML block, so the space around it stays the paragraph's.
	 *
	 * @return void
	 */
	public function test_image_paragraph_in_div_keeps_its_paragraph(): void {
		$image  = '<a href="https://example.com/a.jpg"><img class="aligncenter size-large" src="https://example.com/a.jpg" alt=""></a>';
		$blocks = $this->blocks( "<div>\n\n{$image}\n<div>{$image}</div>\nLorem ipsum.\n\n</div>" );

		$this->assertSame( [ 'core/html' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( '<p>' . $image, $blocks[0]['innerHTML'] );
		$this->assertStringContainsString( '<div>' . $image . '</div>', $blocks[0]['innerHTML'] );
		$this->assertStringNotContainsString( '<figure', $blocks[0]['innerHTML'] );
	}

	/**
	 * An image alone in a `<div>` becomes an Image block with no space below
	 * it, as a `<div>` has none, and leaves no empty `<div>`.
	 *
	 * @return void
	 */
	public function test_image_alone_in_div_has_no_space_below(): void {
		$image  = '<img class="aligncenter wp-image-7" src="https://example.com/a.jpg" alt="">';
		$blocks = $this->blocks( "<p>Lorem.</p>\n<div style=\"text-align: center;\">{$image}</div>\n<p>Ipsum.</p>\n<p>{$image}</p>\n<p>Dolor.</p>" );

		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph', 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( [ 'spacing' => [ 'margin' => [ 'bottom' => '0' ] ] ], $blocks[1]['attrs']['style'] );
		$this->assertStringContainsString( 'style="margin-bottom:0"', $blocks[1]['innerHTML'] );
		$this->assertArrayNotHasKey( 'style', $blocks[3]['attrs'] );
	}

	/**
	 * An empty `<div>` whose style takes space or clears floats stays after
	 * its image. One whose style takes no space goes.
	 *
	 * @return void
	 */
	public function test_image_alone_in_div_keeps_space_of_div_style(): void {
		$image = '<img src="https://example.com/a.jpg" alt="">';

		foreach ( [ 'margin-bottom:40px', 'clear:both', 'color:red; padding: 0 0 10px' ] as $style ) {
			$blocks = $this->blocks( "<div style=\"{$style}\">{$image}</div>\n<p>Lorem.</p>" );

			$this->assertSame( [ 'core/image', 'core/html', 'core/paragraph' ], array_column( $blocks, 'blockName' ), $style );
			$this->assertStringContainsString( "<div style=\"{$style}\"></div>", $blocks[1]['innerHTML'] );
		}

		foreach ( [ 'margin:0 auto', 'line-height:20px' ] as $style ) {
			$blocks = $this->blocks( "<div style=\"{$style}\">{$image}</div>\n<p>Lorem.</p>" );

			$this->assertSame( [ 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ), $style );
		}
	}

	/**
	 * The last paragraph of a `<div>` that a caption box splits keeps the
	 * bottom padding of its own style.
	 *
	 * @return void
	 */
	public function test_caption_in_div_keeps_own_padding_of_last_paragraph(): void {
		$caption = '[caption id="attachment_7" align="alignleft" width="300"]<img src="https://example.com/a.jpg" alt="" width="300" height="200" /> Lorem[/caption]';
		$blocks  = $this->blocks( "<div>\n\n{$caption}\n\n<p style=\"padding-bottom: 20px;\">Ipsum.</p>\n\n</div>" );
		$last    = end( $blocks );

		$this->assertSame( 'core/paragraph', $last['blockName'] );
		$this->assertSame( [ 'spacing' => [ 'padding' => [ 'bottom' => '20px' ] ] ], $last['attrs']['style'] );
	}

	/**
	 * A caption box splits the `<div>` around it. The last paragraph of the
	 * `<div>` keeps no space below it; the paragraphs before and after it
	 * keep theirs.
	 *
	 * @return void
	 */
	public function test_caption_in_div_keeps_last_paragraph_without_space(): void {
		$caption = '[caption id="attachment_7" align="alignleft" width="300"]<img src="https://example.com/a.jpg" alt="" width="300" height="200" /> Lorem[/caption]';
		$blocks  = $this->blocks( "<div>\n\n{$caption}\n\nIpsum.\n\nDolor.\n\n</div>\nSit amet.\n\nConsectetur." );
		$texts   = [];

		foreach ( $blocks as $block ) {
			if ( 'core/paragraph' === $block['blockName'] ) {
				$texts[ trim( wp_strip_all_tags( $block['innerHTML'] ) ) ] = $block['attrs']['style'] ?? null;
			}
		}

		$this->assertSame(
			[
				'Ipsum.'       => null,
				'Dolor.'       => [ 'spacing' => [ 'padding' => [ 'bottom' => '0' ] ] ],
				'Sit amet.'    => null,
				'Consectetur.' => null,
			],
			array_diff_key( $texts, [ '' => null ] )
		);
	}

	/**
	 * A caption box in a `<div>` whose last element is not a paragraph, and a
	 * caption box after a closed `<div>`, set no paragraph space.
	 *
	 * @return void
	 */
	public function test_caption_without_last_paragraph_in_div_sets_no_space(): void {
		$caption = '[caption id="attachment_7" align="alignleft" width="300"]<img src="https://example.com/a.jpg" alt="" width="300" height="200" /> Lorem[/caption]';

		$this->assertStringNotContainsString( 'padding', $this->markup( "<div>\n\n{$caption}\n\nIpsum.\n<div>Dolor.</div>\n</div>\nSit amet." ) );
		$this->assertStringNotContainsString( 'padding', $this->markup( "<div>Lorem.</div>\n\n{$caption}\n\nIpsum.\n\n<div>Dolor.</div>\nSit amet." ) );
	}

	/**
	 * An image in a heading stays inline in the heading, with no figure.
	 *
	 * @return void
	 */
	public function test_image_in_heading_gets_no_figure(): void {
		$linked = $this->raw_blocks( '<h6><a href="https://example.com/lorem.pdf"><img src="https://example.com/lorem.jpg" width="1024" height="1024" alt="" class="alignnone"></a></h6>' );
		$nested = $this->raw_blocks( '<div class="lorem"><h2><img src="https://example.com/lorem.jpg" alt="Lorem"></h2></div>' );

		$this->assertSame( [ 'core/heading' ], array_column( $linked, 'blockName' ) );
		$this->assertStringNotContainsString( '<figure', $linked[0]['innerHTML'] );
		$this->assertStringContainsString( '<h6 class="wp-block-heading"><a href="https://example.com/lorem.pdf"><img', $linked[0]['innerHTML'] );
		$this->assertSame( [ 'core/heading' ], array_column( $nested[0]['innerBlocks'], 'blockName' ) );
		$this->assertStringNotContainsString( '<figure', $nested[0]['innerBlocks'][0]['innerHTML'] );
		$this->assertStringContainsString( '<img src="https://example.com/lorem.jpg" alt="Lorem">', $nested[0]['innerBlocks'][0]['innerHTML'] );
	}

	/**
	 * The ID of a paragraph or heading becomes its anchor.
	 *
	 * @return void
	 */
	public function test_text_ids_become_anchors(): void {
		$blocks = $this->raw_blocks( '<p id="lorem">Lorem ipsum.</p><h2 id="dolor">Dolor sit amet</h2>' );

		$this->assertSame( [ 'anchor' => 'lorem' ], $blocks[0]['attrs'] );
		$this->assertSame( [ 'anchor' => 'dolor' ], $blocks[1]['attrs'] );
		$this->assertStringContainsString( '<p id="lorem">', $blocks[0]['innerHTML'] );
		$this->assertStringContainsString( 'id="dolor"', $blocks[1]['innerHTML'] );
	}

	/**
	 * The text of a list item before its nested list keeps its entities and
	 * the white space between its elements.
	 *
	 * @return void
	 */
	public function test_list_item_text_before_nested_list_keeps_entities(): void {
		$blocks = $this->raw_blocks( '<ul><li>Lorem &lt;b&gt; &amp; <b>ipsum</b> <i>dolor</i><ul><li>Sit amet.</li></ul></li></ul>' );
		$item   = $blocks[0]['innerBlocks'][0];

		$this->assertSame( 'core/list-item', $item['blockName'] );
		$this->assertStringStartsWith( '<li>Lorem &lt;b&gt; &amp; <b>ipsum</b> <i>dolor</i>', trim( $item['innerContent'][0] ) );
		$this->assertSame( 'core/list', $item['innerBlocks'][0]['blockName'] );
	}

	/**
	 * The rows of several table bodies, and rows outside a section, all go to
	 * the table body in their order.
	 *
	 * @return void
	 */
	public function test_table_sections_keep_all_rows(): void {
		$blocks = $this->raw_blocks( '<table><thead><tr><th>Lorem</th></tr></thead><tbody><tr><td>Ipsum</td></tr></tbody><tbody><tr><td>Dolor</td></tr></tbody><tr><td>Sit</td></tr></table>' );

		$this->assertSame( [ 'core/table' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( '<tbody><tr><td>Ipsum</td></tr><tr><td>Dolor</td></tr><tr><td>Sit</td></tr></tbody>', $blocks[0]['innerHTML'] );
	}

	/**
	 * A video that plays from `<source>` elements becomes a Custom HTML block
	 * with the video, and a video with a `src` becomes a Video block.
	 *
	 * @return void
	 */
	public function test_video_with_sources_becomes_custom_html(): void {
		$blocks = $this->raw_blocks( '<p><video controls><source src="https://example.com/lorem.mp4" type="video/mp4"></video></p><p><video src="https://example.com/ipsum.mp4"></video></p>' );

		$this->assertSame( [ 'core/html', 'core/video' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( '<video controls=""><source src="https://example.com/lorem.mp4" type="video/mp4"></video>', $blocks[0]['innerHTML'] );
	}

	/**
	 * A classed `<div>` becomes a Group with its ID as anchor and its inline
	 * styles as attributes. A `<div>` with other attributes becomes a Custom
	 * HTML block.
	 *
	 * @return void
	 */
	public function test_classed_div_keeps_id_styles_and_attributes(): void {
		$blocks = $this->raw_blocks( '<div class="lorem" id="ipsum" style="padding:20px;color:#123456"><p>Dolor.</p></div><div class="lorem" data-lorem="ipsum"><p>Sit amet.</p></div>' );

		$this->assertSame( [ 'core/group', 'core/html' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( 'ipsum', $blocks[0]['attrs']['anchor'] );
		$this->assertSame( '#123456', $blocks[0]['attrs']['style']['color']['text'] );
		$this->assertSame( '20px', $blocks[0]['attrs']['style']['spacing']['padding']['top'] );
		$this->assertStringContainsString( 'id="ipsum"', $blocks[0]['innerContent'][0] );
		$this->assertStringContainsString( '<div class="lorem" data-lorem="ipsum"><p>Sit amet.</p></div>', $blocks[1]['innerHTML'] );
	}

	/**
	 * A block delimiter inside a shortcode stays out of the Shortcode block,
	 * so the block ends where it should.
	 *
	 * @return void
	 */
	public function test_comment_in_shortcode_stays_out_of_shortcode_block(): void {
		$blocks = $this->raw_blocks( '<p>[lorem]<!-- /wp:shortcode -->Ipsum.[/lorem]</p><p>Dolor sit amet.</p>' );

		$this->assertSame( [ 'core/shortcode', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( '[lorem]Ipsum.[/lorem]', trim( $blocks[0]['innerHTML'] ) );
	}

	/**
	 * A `[caption]` shortcode inside a paragraph becomes an Image block, even
	 * with text next to the image. The box closes the paragraph, so empty
	 * paragraphs come before and after it.
	 *
	 * @return void
	 */
	public function test_caption_in_paragraph_becomes_image(): void {
		$blocks = $this->raw_blocks( '<p>[caption id="attachment_100" align="alignnone" width="300"]<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" /> Lorem ipsum.[/caption]</p>' );

		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum.</figcaption>', $blocks[1]['innerHTML'] );
		$this->assertSame( '<p></p>', trim( $blocks[0]['innerHTML'] ) );
		$this->assertSame( '<p></p>', trim( $blocks[2]['innerHTML'] ) );
	}

	/**
	 * Returns the cases for the caption box: the `[caption]` shortcode and
	 * the classes of the Image block.
	 *
	 * @return array[]
	 */
	public static function data_caption_box(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		return [
			'width and caption'      => [ '[caption id="attachment_100" align="aligncenter" width="300"]' . $image . ' Lorem ipsum.[/caption]', true ],
			'linked, styled caption' => [ '[caption id="attachment_100" align="alignleft" width="300"]<a href="https://example.com/">' . $image . '</a> <span style="color: #112233;">Lorem</span>[/caption]', true ],
			'no width'               => [ '[caption id="attachment_100" align="aligncenter"]' . $image . ' Lorem ipsum.[/caption]', false ],
			'zero width'             => [ '[caption id="attachment_100" align="aligncenter" width="0"]' . $image . ' Lorem ipsum.[/caption]', false ],
			'no caption'             => [ '[caption id="attachment_100" align="aligncenter" width="300"]' . $image . '[/caption]', false ],
			'linked, no caption'     => [ '[caption id="attachment_100" align="aligncenter" width="300"]<a href="https://example.com/">' . $image . '</a> [/caption]', false ],
		];
	}

	/**
	 * A `[caption]` shortcode with a width and a caption gets the
	 * `wp-caption` class, as WordPress draws a box around it. Without a width
	 * or a caption, WordPress shows only the image.
	 *
	 * @dataProvider data_caption_box
	 *
	 * @param string $shortcode Shortcode.
	 * @param bool   $box       Whether the Image block gets the class.
	 * @return void
	 */
	public function test_caption_box_gets_class( string $shortcode, bool $box ): void {
		$blocks  = $this->raw_blocks( $shortcode );
		$classes = explode( ' ', (string) ( $blocks[0]['attrs']['className'] ?? '' ) );

		$this->assertSame( 'core/image', $blocks[0]['blockName'] );
		$this->assertSame( $box, in_array( 'wp-caption', $classes, true ) );
		$this->assertSame( $box, 1 === preg_match( '/^<figure class="[^"]*\bwp-caption\b/', trim( $blocks[0]['innerHTML'] ) ) );
	}

	/**
	 * The caption box is the shortcode width plus 10px, with 8px padding and
	 * a 1px border, so the Image block gets the shortcode width less 8px.
	 * Without the box, the image keeps its own size.
	 *
	 * @dataProvider data_caption_box
	 *
	 * @param string $shortcode Shortcode.
	 * @param bool   $box       Whether WordPress draws the box.
	 * @return void
	 */
	public function test_caption_box_sets_image_width( string $shortcode, bool $box ): void {
		$blocks = $this->raw_blocks( $shortcode );

		$this->assertSame( $box ? '292px' : null, $blocks[0]['attrs']['width'] ?? null );
		$this->assertSame( $box, str_contains( $blocks[0]['innerHTML'], 'style="width:292px;height:auto"' ) );
	}

	/**
	 * The classes of a caption's image or link stay on that element. The
	 * figure gets only the Image block's own classes and `wp-caption`.
	 *
	 * @return void
	 */
	public function test_caption_image_classes_stay_on_image(): void {
		$image  = '<img class="wp-image-100 size-full" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$bare   = $this->raw_blocks( '[caption id="attachment_100" align="alignnone" width="300"]' . $image . ' Lorem ipsum.[/caption]' );
		$linked = $this->raw_blocks( '[caption id="attachment_100" align="alignnone" width="300"]<a class="lorem-link" href="https://example.com/">' . $image . '</a> Lorem ipsum.[/caption]' );

		$this->assertSame( 'wp-caption', $bare[0]['attrs']['className'] );
		$this->assertStringContainsString( '<figure class="wp-block-image alignnone is-resized wp-caption"><img src="https://example.com/lorem.jpg" alt="" class="wp-image-100"', $bare[0]['innerHTML'] );

		$this->assertSame( 'wp-caption', $linked[0]['attrs']['className'] );
		$this->assertStringContainsString( '<figure class="wp-block-image alignnone is-resized wp-caption"><a class="lorem-link" href="https://example.com/">', $linked[0]['innerHTML'] );
	}

	/**
	 * Returns the cases for the `caption` attribute of the `[caption]`
	 * shortcode: the shortcode and the caption of the Image block.
	 *
	 * @return array[]
	 */
	public static function data_caption_attribute(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		return [
			'attribute only'            => [ '[caption id="attachment_100" width="300" caption="Lorem ipsum."]' . $image . '[/caption]', 'Lorem ipsum.' ],
			'attribute with HTML'       => [ '[caption id="attachment_100" width="300" caption="<strong>Lorem</strong> <blink>ipsum</blink><script></script>"]' . $image . '[/caption]', '<strong>Lorem</strong> ipsum' ],
			'empty attribute'           => [ '[caption id="attachment_100" width="300" caption=""]' . $image . '[/caption]', null ],
			'content without attribute' => [ '[caption id="attachment_100" width="300"]' . $image . ' Dolor sit.[/caption]', 'Dolor sit.' ],
		];
	}

	/**
	 * The `caption` attribute of the `[caption]` shortcode, when set, is the
	 * caption, as WordPress shows it. Without it, the text after the image is
	 * the caption.
	 *
	 * @dataProvider data_caption_attribute
	 *
	 * @param string      $shortcode Shortcode.
	 * @param string|null $caption   Caption of the Image block, or null for none.
	 * @return void
	 */
	public function test_caption_attribute_sets_caption( string $shortcode, ?string $caption ): void {
		$blocks = $this->raw_blocks( $shortcode );

		$this->assertSame( [ 'core/image' ], array_column( $blocks, 'blockName' ) );

		if ( null === $caption ) {
			$this->assertStringNotContainsString( '<figcaption', $blocks[0]['innerHTML'] );
			$this->assertStringNotContainsString( 'wp-caption', $blocks[0]['innerHTML'] );

			return;
		}

		$this->assertStringContainsString( '<figcaption class="wp-element-caption">' . $caption . '</figcaption>', $blocks[0]['innerHTML'] );
		$this->assertStringContainsString( 'wp-caption', (string) ( $blocks[0]['attrs']['className'] ?? '' ) );
	}

	/**
	 * With a `caption` attribute and the caption box, WordPress prints the
	 * whole shortcode content in the box, then the caption. The box becomes
	 * a Group with the box classes, the content in its order, with the text
	 * next to the image in `wp-caption-inline` paragraphs, and the caption
	 * as a `wp-caption-text` paragraph.
	 *
	 * @return void
	 */
	public function test_caption_attribute_keeps_content_in_box(): void {
		$image  = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$blocks = $this->raw_blocks( '[caption id="attachment_100" align="alignleft" width="300" caption="Lorem caption." class="lorem-box"]Ipsum <a href="https://example.com/">' . $image . '</a> Dolor sit.[/caption]' );

		$this->assertSame( [ 'core/group' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( 'wp-caption alignleft lorem-box', $blocks[0]['attrs']['className'] );

		$inner = array_values( array_filter( $blocks[0]['innerBlocks'], fn( array $block ) => null !== $block['blockName'] ) );

		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertSame( '<p class="wp-caption-inline">Ipsum</p>', trim( $inner[0]['innerHTML'] ) );
		$this->assertSame(
			[
				'id'    => 100,
				'width' => '292px',
			],
			$inner[1]['attrs']
		);
		$this->assertStringNotContainsString( '<figcaption', $inner[1]['innerHTML'] );
		$this->assertStringContainsString( '<a href="https://example.com/"><img src="https://example.com/lorem.jpg" alt="" class="wp-image-100" style="width:292px;height:auto"/></a>', $inner[1]['innerHTML'] );
		$this->assertSame( '<p class="wp-caption-inline">Dolor sit.</p>', trim( $inner[2]['innerHTML'] ) );
		$this->assertSame( 'wp-caption-text', $inner[3]['attrs']['className'] );
		$this->assertSame( '<p class="wp-caption-text">Lorem caption.</p>', trim( $inner[3]['innerHTML'] ) );
	}

	/**
	 * With a `caption` attribute and no caption box, WordPress prints the
	 * whole shortcode content, so the text after the image follows it.
	 *
	 * @return void
	 */
	public function test_caption_attribute_without_box_keeps_content(): void {
		$image  = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$blocks = $this->raw_blocks( '<p>[caption id="attachment_100" align="aligncenter" width="300" caption=""]' . $image . ' Dolor sit.[/caption]</p>' );

		$this->assertSame( [ 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringNotContainsString( 'wp-caption', $blocks[0]['innerHTML'] );
		$this->assertSame( '<p>Dolor sit.</p>', trim( $blocks[1]['innerHTML'] ) );
	}

	/**
	 * Returns the parsed blocks and the converter notes for HTML.
	 *
	 * @param string $html HTML.
	 * @return array{0: array[], 1: string[]}
	 */
	private function raw_blocks_and_notes( string $html ): array {
		$serializer = Converter::create()->serializer();
		$markup     = $serializer->serialize( [ Spec::raw( $html ) ] );
		$blocks     = array_values( array_filter( parse_blocks( $markup ), fn( array $block ) => null !== $block['blockName'] ) );

		return [ $blocks, $serializer->notes ];
	}

	/**
	 * Returns the inner blocks of a block, without the whitespace between
	 * them.
	 *
	 * @param array $block Parsed block.
	 * @return array[]
	 */
	private function inner( array $block ): array {
		return array_values( array_filter( $block['innerBlocks'], fn( array $inner ) => null !== $inner['blockName'] ) );
	}

	/**
	 * Returns the cases for a `[caption]` shortcode without the caption
	 * box because it has no width: the shortcode, and whether the caption
	 * shows on Divi.
	 *
	 * @return array[]
	 */
	public static function data_caption_without_width(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		return [
			'no width'              => [ '[caption id="attachment_100" align="aligncenter"]' . $image . ' Lorem ipsum.[/caption]' ],
			'zero width'            => [ '[caption id="attachment_100" align="aligncenter" width="0"]' . $image . ' Lorem ipsum.[/caption]' ],
			'attribute, zero width' => [ '[caption id="attachment_100" align="aligncenter" width="0" caption="Lorem ipsum."]' . $image . '[/caption]' ],
		];
	}

	/**
	 * Without a width, WordPress prints the image with no caption element
	 * and does not show the caption. The caption text stays as a paragraph
	 * after the image, with a note.
	 *
	 * @dataProvider data_caption_without_width
	 *
	 * @param string $shortcode Shortcode.
	 * @return void
	 */
	public function test_caption_without_width_keeps_text_as_paragraph( string $shortcode ): void {
		[ $blocks, $notes ] = $this->raw_blocks_and_notes( '<p>' . $shortcode . '</p>' );

		$this->assertSame( [ 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringNotContainsString( '<figcaption', $blocks[0]['innerHTML'] );
		$this->assertStringNotContainsString( 'wp-caption', $blocks[0]['innerHTML'] );
		$this->assertSame( '<p>Lorem ipsum.</p>', trim( $blocks[1]['innerHTML'] ) );
		$this->assertContains( 'not shown on Divi: caption of a caption shortcode without a width', $notes );
	}

	/**
	 * Without a `caption` attribute, WordPress does not show the text
	 * before the image. The text stays as blocks before the image, with a
	 * note, also when it shares a paragraph with the image. The text after
	 * the image in that paragraph is the caption.
	 *
	 * @return void
	 */
	public function test_caption_keeps_text_before_image(): void {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		foreach ( [ 'Dolor ' . $image . ' Lorem ipsum.', '<span>Dolor ' . $image . ' Lorem ipsum.</span>', '<strong>Dolor <a href="https://example.com/">' . $image . '</a> Lorem ipsum.</strong>' ] as $content ) {
			[ $blocks, $notes ] = $this->raw_blocks_and_notes( '[caption id="attachment_100" align="alignnone" width="300"]' . $content . '[/caption]' );

			$this->assertSame( [ 'core/paragraph', 'core/image' ], array_column( $blocks, 'blockName' ), $content );
			$this->assertStringContainsString( 'Dolor', $blocks[0]['innerHTML'], $content );
			$this->assertStringNotContainsString( 'Lorem', $blocks[0]['innerHTML'], $content );
			$this->assertMatchesRegularExpression( '#<figcaption class="wp-element-caption">(<span>|<strong>)? ?Lorem ipsum\.(</span>|</strong>)?</figcaption>#', $blocks[1]['innerHTML'], $content );
			$this->assertStringNotContainsString( 'Dolor', $blocks[1]['innerHTML'], $content );
			$this->assertContains( 'not shown on Divi: text before the caption image', $notes, $content );
		}
	}

	/**
	 * Without text before the image, the converter adds no note.
	 *
	 * @return void
	 */
	public function test_caption_without_text_before_image_adds_no_note(): void {
		[ $blocks, $notes ] = $this->raw_blocks_and_notes( '[caption id="attachment_100" width="300"]<span><img src="https://example.com/lorem.jpg" alt="" /> Lorem ipsum.</span>[/caption]' );

		$this->assertSame( [ 'core/image' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( '<figcaption class="wp-element-caption">Lorem ipsum.</figcaption>', $blocks[0]['innerHTML'] );
		$this->assertNotContains( 'not shown on Divi: text before the caption image', $notes );
	}

	/**
	 * With a `caption` attribute, text in the same paragraph as the image
	 * stays on its side of the image, in the caption box and without it.
	 *
	 * @return void
	 */
	public function test_caption_attribute_splits_image_paragraph(): void {
		$content = '<span>Dolor <a href="https://example.com/"><img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" /></a> sit amet.</span>';

		[ $boxed ] = $this->raw_blocks_and_notes( '[caption id="attachment_100" width="300" caption="Lorem caption."]' . $content . '[/caption]' );
		$inner     = $this->inner( $boxed[0] );

		$this->assertSame( [ 'core/group' ], array_column( $boxed, 'blockName' ) );
		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertSame( '<p class="wp-caption-inline"><span>Dolor </span></p>', trim( $inner[0]['innerHTML'] ) );
		$this->assertStringContainsString( '<a href="https://example.com/"><img', $inner[1]['innerHTML'] );
		$this->assertSame( '<p class="wp-caption-inline"><span> sit amet.</span></p>', trim( $inner[2]['innerHTML'] ) );
		$this->assertSame( '<p class="wp-caption-text">Lorem caption.</p>', trim( $inner[3]['innerHTML'] ) );

		[ $plain ] = $this->raw_blocks_and_notes( '<p>[caption id="attachment_100" width="300" caption=""]' . $content . '[/caption]</p>' );

		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph' ], array_column( $plain, 'blockName' ) );
		$this->assertSame( '<p><span>Dolor </span></p>', trim( $plain[0]['innerHTML'] ) );
		$this->assertSame( '<p><span> sit amet.</span></p>', trim( $plain[2]['innerHTML'] ) );
	}

	/**
	 * Returns the cases for a `[caption]` shortcode with block elements in
	 * it: the HTML, as stored or after `wpautop()`, and the text of each
	 * block, with `IMAGE` for the Image block.
	 *
	 * @return array[]
	 */
	public static function data_caption_with_block_elements(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		return [
			'paragraph in the shortcode'  => [ '[caption id="attachment_100" width="300"]<p>' . $image . ' Lorem ipsum.</p>[/caption]', [ 'IMAGE' ] ],
			'after wpautop'               => [ wpautop( '[caption id="attachment_100" width="300"]<p>' . $image . ' Lorem ipsum.</p>[/caption]' ), [ '', 'IMAGE', '' ] ],
			'next to text, after wpautop' => [ wpautop( "Dolor sit.\n\n[caption id=\"attachment_100\" width=\"300\"]<p>" . $image . " Lorem ipsum.</p>[/caption]\n\nAmet." ), [ 'Dolor sit.', '', 'IMAGE', '', 'Amet.' ] ],
		];
	}

	/**
	 * A `[caption]` shortcode with block elements in it, also over several
	 * paragraphs after `wpautop()`, converts to one Image block with the
	 * caption box, as WordPress renders it. No shortcode text stays. In a
	 * paragraph, the box has an empty paragraph before and after it, and
	 * the cut elements add no other empty paragraph.
	 *
	 * @dataProvider data_caption_with_block_elements
	 *
	 * @param string   $html     HTML.
	 * @param string[] $expected Text of each block, with `IMAGE` for the Image block.
	 * @return void
	 */
	public function test_caption_with_block_elements_becomes_image( string $html, array $expected ): void {
		$blocks = $this->raw_blocks( $html );
		$images = array_values( array_filter( $blocks, fn( array $block ) => 'core/image' === $block['blockName'] ) );
		$markup = implode( '', array_column( $blocks, 'innerHTML' ) );

		$this->assertCount( 1, $images );
		$this->assertSame( 'wp-caption', $images[0]['attrs']['className'] );
		$this->assertStringContainsString( '<figcaption class="wp-element-caption">Lorem ipsum.</figcaption>', $images[0]['innerHTML'] );
		$this->assertStringNotContainsString( '[caption', $markup );
		$this->assertStringNotContainsString( '[/caption]', $markup );
		$this->assertSame( $expected, array_map( fn( array $block ) => 'core/image' === $block['blockName'] ? 'IMAGE' : wp_strip_all_tags( $block['innerHTML'], true ), $blocks ) );
	}

	/**
	 * Text next to a `[caption]` shortcode over several paragraphs stays
	 * in its own paragraphs, in its order.
	 *
	 * @return void
	 */
	public function test_caption_over_paragraphs_keeps_text_around(): void {
		$blocks = $this->raw_blocks( wpautop( "Dolor sit.\n\n[caption id=\"attachment_100\" width=\"300\"]<p><img src=\"https://example.com/lorem.jpg\" alt=\"\" /> Lorem ipsum.</p>[/caption]\n\nAmet." ) );

		$this->assertSame( [ 'core/paragraph', 'core/paragraph', 'core/image', 'core/paragraph', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( '<p>Dolor sit.</p>', trim( $blocks[0]['innerHTML'] ) );
		$this->assertSame( '<p></p>', trim( $blocks[1]['innerHTML'] ) );
		$this->assertSame( '<p></p>', trim( $blocks[3]['innerHTML'] ) );
		$this->assertSame( '<p>Amet.</p>', trim( $blocks[4]['innerHTML'] ) );
	}

	/**
	 * Block elements before the image in a `[caption]` shortcode without a
	 * `caption` attribute: the text stays before the caption box, with a
	 * note, and no empty paragraph from the cut element.
	 *
	 * @return void
	 */
	public function test_caption_block_elements_before_image(): void {
		[ $blocks, $notes ] = $this->raw_blocks_and_notes( '[caption id="attachment_100" width="300"]<p>Dolor</p><p><img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" /></p><p>Lorem</p><p>Ipsum</p>[/caption]' );

		$this->assertSame( [ 'core/paragraph', 'core/group' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( '<p>Dolor</p>', trim( $blocks[0]['innerHTML'] ) );
		$this->assertContains( 'not shown on Divi: text before the caption image', $notes );
	}

	/**
	 * Returns the cases for the caption box compared with the HTML
	 * WordPress prints: the shortcode as stored, and whether `wpautop()`
	 * runs on it first.
	 *
	 * @return array[]
	 */
	public static function data_caption_box_as_rendered(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$open  = '[caption id="attachment_100" align="aligncenter" width="300"]';
		$attr  = '[caption id="attachment_100" align="aligncenter" width="300" caption="Lorem caption."]';

		return [
			'one line'                       => [ $open . $image . ' Lorem ipsum.[/caption]', true ],
			'paragraph inside, as stored'    => [ $open . '<p>' . $image . ' Lorem ipsum.</p>[/caption]', false ],
			'paragraph inside, wpautop'      => [ $open . '<p>' . $image . ' Lorem ipsum.</p>[/caption]', true ],
			'blank line, wpautop'            => [ $open . $image . "\n\nLorem ipsum.[/caption]", true ],
			'three paragraphs, wpautop'      => [ $open . $image . " Lorem.\n\nIpsum.\n\nDolor.[/caption]", true ],
			'paragraphs after the image'     => [ $open . '<p>' . $image . '</p><p>Lorem</p><p>Ipsum</p>[/caption]', false ],
			'attribute, blank line, wpautop' => [ $attr . $image . "\n\nIpsum dolor.[/caption]", true ],
			'attribute, text around image'   => [ $attr . 'Ipsum ' . $image . ' dolor.[/caption]', true ],
			'attribute, paragraphs'          => [ $attr . '<p>Dolor</p><p>' . $image . '</p><p>Lorem</p><p>Ipsum</p>[/caption]', false ],
		];
	}

	/**
	 * The caption box holds what a browser builds from the HTML WordPress
	 * prints for the shortcode without HTML5 captions, as Divi does: the
	 * image, the text next to it, the caption paragraph and the other
	 * paragraphs, in their order, with the same text.
	 *
	 * @dataProvider data_caption_box_as_rendered
	 *
	 * @param string $stored  Shortcode as stored.
	 * @param bool   $autop   Whether `wpautop()` runs on it first.
	 * @return void
	 */
	public function test_caption_box_matches_rendered_html( string $stored, bool $autop ): void {
		$html    = $autop ? wpautop( $stored ) : $stored;
		$support = get_theme_support( 'html5' );

		remove_theme_support( 'html5' );

		try {
			$rendered = do_shortcode( $html );
		} finally {
			if ( is_array( $support ) ) {
				add_theme_support( 'html5', ...$support );
			}
		}

		$this->assertSame( $this->rendered_caption_box( $rendered ), $this->block_caption_box( $this->raw_blocks( $html ) ), $rendered );
	}

	/**
	 * Returns the cases for the blocks around a caption box compared with
	 * the HTML WordPress prints: the HTML that the shortcodes render in.
	 *
	 * @return array[]
	 */
	public static function data_caption_box_in_text_as_rendered(): array {
		$box    = '[caption id="attachment_100" align="aligncenter" width="300"]<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" /> Lorem caption.[/caption]';
		$spread = '[caption id="attachment_100" align="aligncenter" width="300"]<p><img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" /> Lorem caption.</p>[/caption]';

		return [
			'box alone in a paragraph'             => [ wpautop( $box ) ],
			'box between text paragraphs'          => [ wpautop( "Lorem ipsum.\n\n" . $box . "\n\nDolor sit." ) ],
			'box at the end of a text line'        => [ wpautop( "Lorem ipsum.\n\nDolor " . $box . "\n\nSit amet." ) ],
			'box with paragraphs inside'           => [ wpautop( "Lorem ipsum.\n\n" . $spread . "\n\nDolor sit." ) ],
			'box alone, not in a paragraph'        => [ shortcode_unautop( wpautop( $box ) ) ],
			'box between text, not in a paragraph' => [ shortcode_unautop( wpautop( "Lorem ipsum.\n\n" . $box . "\n\nDolor sit." ) ) ],
		];
	}

	/**
	 * The blocks around a caption box are the nodes a browser builds from
	 * the HTML WordPress prints without HTML5 captions, as Divi does. A box
	 * in a paragraph closes it, and the `</p>` after the box makes a new
	 * empty paragraph. A box that is not in a paragraph gets no empty
	 * paragraph.
	 *
	 * @dataProvider data_caption_box_in_text_as_rendered
	 *
	 * @param string $html HTML that the shortcodes render in.
	 * @return void
	 */
	public function test_caption_box_in_text_matches_rendered_html( string $html ): void {
		$support = get_theme_support( 'html5' );

		remove_theme_support( 'html5' );

		try {
			$rendered = do_shortcode( $html );
		} finally {
			if ( is_array( $support ) ) {
				add_theme_support( 'html5', ...$support );
			}
		}

		$norm   = fn( string $text ) => trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		$blocks = array_map(
			function ( array $block ) use ( $norm ) {
				if ( in_array( 'wp-caption', explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true ) ) {
					return 'BOX';
				}

				return 'core/paragraph' === $block['blockName'] ? 'P:' . $norm( wp_strip_all_tags( $block['innerHTML'] ) ) : $block['blockName'];
			},
			$this->raw_blocks( $html )
		);

		$this->assertSame( $this->rendered_top_level( $rendered ), $blocks, $rendered );
	}

	/**
	 * When the map drops empty paragraphs, a caption box in a paragraph
	 * gets no empty paragraphs.
	 *
	 * @return void
	 */
	public function test_caption_box_in_paragraph_without_empty_paragraphs(): void {
		$html   = '<p>Lorem ipsum.</p><p>[caption id="attachment_100" align="aligncenter" width="300"]<img src="https://example.com/lorem.jpg" alt="" width="300" height="200" /> Lorem caption.[/caption]</p><p>Dolor sit.</p>';
		$markup = ( new Serializer( new RawHandler( drop_empty: true ) ) )->serialize( [ Spec::raw( $html ) ] );
		$blocks = array_values( array_filter( parse_blocks( $markup ), fn( array $block ) => null !== $block['blockName'] ) );

		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringNotContainsString( '<p></p>', $markup );
	}

	/**
	 * Returns the top-level nodes that a browser builds from HTML: `BOX` for
	 * a caption box, `P:<text>` for a paragraph, `TEXT:<text>` for text
	 * outside elements, and the tag name of other elements.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	private function rendered_top_level( string $html ): array {
		$processor = \WP_HTML_Processor::create_fragment( $html );
		$items     = [];
		$current   = null;
		$norm      = fn( string $text ) => trim( (string) preg_replace( '/\s+/', ' ', $text ) );

		// Top-level elements of a body fragment open at depth 3. A closer reports the depth after it.
		while ( $processor->next_token() ) {
			$depth = $processor->get_current_depth();
			$name  = $processor->get_token_name();

			if ( null === $current && '#text' === $name && 3 === $depth ) {
				$text = $norm( $processor->get_modifiable_text() );

				if ( '' !== $text ) {
					$items[] = 'TEXT:' . $text;
				}
			} elseif ( null === $current && 3 === $depth && ! $processor->is_tag_closer() && '#' !== $name[0] ) {
				$current = [
					'name' => 'DIV' === $name && $processor->has_class( 'wp-caption' ) ? 'BOX' : $name,
					'text' => '',
				];
			} elseif ( null !== $current && '#text' === $name ) {
				$current['text'] .= $processor->get_modifiable_text();
			} elseif ( null !== $current && 2 === $depth && $processor->is_tag_closer() ) {
				$items[] = 'P' === $current['name'] ? 'P:' . $norm( $current['text'] ) : $current['name'];
				$current = null;
			}
		}

		$this->assertNull( $processor->get_last_error() );

		return $items;
	}

	/**
	 * Returns the nodes of the caption box that a browser builds from HTML:
	 * `IMG`, `TEXT:<text>` for text outside paragraphs, and `P:<text>` or
	 * `P.wp-caption-text:<text>` for paragraphs. A paragraph that holds the
	 * image gives its text before the image as text, the image, and its
	 * text after the image as a paragraph.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	private function rendered_caption_box( string $html ): array {
		$processor = \WP_HTML_Processor::create_fragment( $html );
		$box       = null;
		$items     = [];
		$run       = '';
		$paragraph = null;
		$norm      = fn( string $text ) => trim( (string) preg_replace( '/\s+/', ' ', $text ) );

		$flush = function () use ( &$items, &$run, $norm ) {
			if ( '' !== $norm( $run ) ) {
				$items[] = 'TEXT:' . $norm( $run );
			}

			$run = '';
		};

		while ( $processor->next_token() ) {
			$depth  = $processor->get_current_depth();
			$name   = $processor->get_token_name();
			$closer = $processor->is_tag_closer();

			if ( null === $box ) {
				$box = 'DIV' === $name && ! $closer && $processor->has_class( 'wp-caption' ) ? $depth : null;
				continue;
			}

			if ( $depth < $box ) {
				break;
			}

			if ( 'P' === $name && ! $closer && $box + 1 === $depth ) {
				$flush();
				$paragraph = [
					'caption' => (bool) $processor->has_class( 'wp-caption-text' ),
					'before'  => '',
					'after'   => '',
					'image'   => false,
				];
			} elseif ( 'P' === $name && $closer && $box === $depth ) {
				if ( $paragraph['caption'] ) {
					$items[] = 'P.wp-caption-text:' . $norm( $paragraph['before'] );
				} elseif ( $paragraph['image'] ) {
					if ( '' !== $norm( $paragraph['before'] ) ) {
						$items[] = 'TEXT:' . $norm( $paragraph['before'] );
					}

					array_push( $items, 'IMG', 'P:' . $norm( $paragraph['after'] ) );
				} else {
					$items[] = 'P:' . $norm( $paragraph['before'] );
				}

				$paragraph = null;
			} elseif ( 'IMG' === $name ) {
				if ( null !== $paragraph ) {
					$paragraph['image'] = true;
				} else {
					$flush();
					$items[] = 'IMG';
				}
			} elseif ( '#text' === $name ) {
				$text = $processor->get_modifiable_text();

				if ( null === $paragraph ) {
					$run .= $text;
				} else {
					$paragraph[ $paragraph['image'] ? 'after' : 'before' ] .= $text;
				}
			}
		}

		$flush();

		// An empty last paragraph after the caption, or after no paragraph, has no space and changes no other paragraph.
		$paragraphs = array_values( array_filter( $items, fn( string $item ) => str_starts_with( $item, 'P' ) ) );
		$count      = count( $paragraphs );

		if ( 'P:' === end( $items ) && ( 1 === $count || str_starts_with( $paragraphs[ $count - 2 ], 'P.wp-caption-text:' ) ) ) {
			array_pop( $items );
		}

		return $items;
	}

	/**
	 * Returns the nodes of the converted caption box, in the form of
	 * `rendered_caption_box()`.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return string[]
	 */
	private function block_caption_box( array $blocks ): array {
		$norm = fn( string $html ) => trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );

		foreach ( $blocks as $block ) {
			$classes = explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) );

			if ( ! in_array( 'wp-caption', $classes, true ) ) {
				continue;
			}

			if ( 'core/image' === $block['blockName'] ) {
				preg_match( '#<figcaption[^>]*>(.*)</figcaption>#s', $block['innerHTML'], $caption );

				return [ 'IMG', 'P.wp-caption-text:' . $norm( $caption[1] ?? '' ) ];
			}

			$items = [];

			foreach ( $this->inner( $block ) as $inner ) {
				$class = (string) ( $inner['attrs']['className'] ?? '' );

				if ( 'core/image' === $inner['blockName'] ) {
					$items[] = 'IMG';
				} elseif ( 'wp-caption-inline' === $class ) {
					$items[] = 'TEXT:' . $norm( $inner['innerHTML'] );
				} elseif ( 'wp-caption-text' === $class ) {
					$items[] = 'P.wp-caption-text:' . $norm( $inner['innerHTML'] );
				} else {
					$items[] = 'P:' . $norm( $inner['innerHTML'] );
				}
			}

			return $items;
		}

		return [];
	}

	/**
	 * Returns the cases for the `class` attribute of the `[caption]`
	 * shortcode: the shortcode and the class name of the Image block.
	 *
	 * @return array[]
	 */
	public static function data_caption_class(): array {
		$image = '<img class="wp-image-100" src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';

		return [
			'box'      => [ '[caption id="attachment_100" width="300" class=" lorem-box  ipsum-box "]' . $image . ' Lorem ipsum.[/caption]', 'wp-caption lorem-box ipsum-box' ],
			'no box'   => [ '[caption id="attachment_100" class="lorem-box"]' . $image . ' Lorem ipsum.[/caption]', null ],
			'no class' => [ '[caption id="attachment_100" width="300"]' . $image . ' Lorem ipsum.[/caption]', 'wp-caption' ],
		];
	}

	/**
	 * The `class` attribute of the `[caption]` shortcode goes to the caption
	 * box, as WordPress prints it. Without the box, WordPress prints no
	 * container for the classes.
	 *
	 * @dataProvider data_caption_class
	 *
	 * @param string      $shortcode  Shortcode.
	 * @param string|null $class_name Class name of the Image block, or null for none.
	 * @return void
	 */
	public function test_caption_class_goes_to_box( string $shortcode, ?string $class_name ): void {
		$blocks = $this->raw_blocks( $shortcode );

		$this->assertSame( 'core/image', $blocks[0]['blockName'] );
		$this->assertSame( $class_name, $blocks[0]['attrs']['className'] ?? null );
	}

	/**
	 * Text outside an element keeps its escaped entities.
	 *
	 * @return void
	 */
	public function test_top_level_text_keeps_entities(): void {
		$blocks = $this->raw_blocks( 'Lorem &amp;lt;b&amp;gt; ipsum.' );

		$this->assertSame( '<p>Lorem &amp;lt;b&amp;gt; ipsum.</p>', trim( $blocks[0]['innerHTML'] ) );
	}

	/**
	 * A `[gallery]` shortcode becomes a Gallery block with an Image block per
	 * attachment, with the attachment's URL, alternative text and caption.
	 *
	 * @return void
	 */
	public function test_gallery_shortcode_becomes_gallery_block(): void {
		$ids = [];

		foreach ( [ 'Lorem', 'Ipsum' ] as $label ) {
			$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

			update_post_meta( $id, '_wp_attachment_image_alt', $label . ' alt' );
			wp_update_post(
				[
					'ID'           => $id,
					'post_excerpt' => $label . ' caption',
				]
			);

			$ids[] = $id;
		}

		$blocks = $this->blocks( sprintf( '[gallery ids="%s" columns="2" link="file"]', implode( ',', $ids ) ) );

		$this->assertSame( [ 'core/gallery' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( 2, $blocks[0]['attrs']['columns'] );
		$this->assertSame( 'media', $blocks[0]['attrs']['linkTo'] );
		$this->assertCount( 2, $blocks[0]['innerBlocks'] );

		foreach ( [ 'Lorem', 'Ipsum' ] as $index => $label ) {
			$image = $blocks[0]['innerBlocks'][ $index ];
			$url   = (string) wp_get_attachment_url( $ids[ $index ] );

			$this->assertSame( 'core/image', $image['blockName'] );
			$this->assertSame( $ids[ $index ], $image['attrs']['id'] );
			$this->assertSame( 'media', $image['attrs']['linkDestination'] );
			$this->assertStringContainsString( 'alt="' . $label . ' alt"', $image['innerHTML'] );
			$this->assertStringContainsString( $label . ' caption', $image['innerHTML'] );
			$this->assertStringContainsString( 'href="' . $url . '"', $image['innerHTML'] );
			$this->assertStringContainsString( 'class="wp-image-' . $ids[ $index ] . '"', $image['innerHTML'] );
		}
	}

	/**
	 * A `[gallery]` shortcode leaves out the IDs that have no attachment, as
	 * WordPress does when it prints the shortcode.
	 *
	 * @return void
	 */
	public function test_gallery_shortcode_skips_missing_attachments(): void {
		$first   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$missing = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$last    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		wp_delete_attachment( $missing, true );

		$blocks = $this->blocks( sprintf( '[gallery ids="%d,%d,%d"]', $first, $missing, $last ) );
		$images = $blocks[0]['innerBlocks'];

		$this->assertSame( [ $first, $last ], array_column( array_column( $images, 'attrs' ), 'id' ) );
	}

	/**
	 * A `[gallery]` shortcode leaves out files that are not images and images
	 * in the trash, also when no image is left.
	 *
	 * @return void
	 */
	public function test_gallery_shortcode_skips_files_that_are_not_shown(): void {
		$image   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$trashed = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$pdf     = self::factory()->attachment->create_object(
			[
				'file'           => 'lorem.pdf',
				'post_mime_type' => 'application/pdf',
			]
		);

		wp_update_post(
			[
				'ID'          => $trashed,
				'post_status' => 'trash',
			]
		);

		$this->assertSame( 'trash', get_post( $trashed )->post_status );

		$mixed = $this->blocks( sprintf( '[gallery ids="%d,%d,%d"]', $pdf, $image, $trashed ) )[0];
		$files = $this->blocks( sprintf( '[gallery ids="%d"]', $pdf ) )[0];

		$this->assertSame( [ $image ], array_column( array_column( $mixed['innerBlocks'], 'attrs' ), 'id' ) );
		$this->assertSame( 'core/gallery', $files['blockName'] );
		$this->assertSame( [], $files['innerBlocks'] );
		$this->assertStringNotContainsString( '.pdf', $files['innerHTML'] );
	}

	/**
	 * A `[gallery]` shortcode with no size shows thumbnails at their own
	 * size, the shortcode's default. Another size stays as it is.
	 *
	 * @return void
	 */
	public function test_gallery_shortcode_without_size_shows_thumbnails(): void {
		$id        = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$thumbnail = (string) wp_get_attachment_image_url( $id, 'thumbnail' );
		$medium    = (string) wp_get_attachment_image_url( $id, 'medium' );

		$default = $this->blocks( sprintf( '[gallery ids="%d"]', $id ) )[0];
		$sized   = $this->blocks( sprintf( '[gallery ids="%d" size="medium"]', $id ) )[0];

		$this->assertNotSame( $medium, $thumbnail );
		$this->assertSame( 'thumbnail', $default['attrs']['sizeSlug'] );
		$this->assertFalse( $default['attrs']['imageCrop'] );
		$this->assertStringNotContainsString( 'is-cropped', $default['innerHTML'] );
		$this->assertStringContainsString( 'src="' . $thumbnail . '"', $default['innerBlocks'][0]['innerHTML'] );
		$this->assertStringContainsString( 'size-thumbnail', $default['innerBlocks'][0]['innerHTML'] );

		$this->assertSame( 'medium', $sized['attrs']['sizeSlug'] );
		$this->assertStringContainsString( 'is-cropped', $sized['innerHTML'] );
		$this->assertStringContainsString( 'src="' . $medium . '"', $sized['innerBlocks'][0]['innerHTML'] );
	}

	/**
	 * Text written as bare `<div>` lines becomes one paragraph with line
	 * breaks. Divs next to other elements, or with attributes, stay.
	 *
	 * @return void
	 */
	public function test_div_lines_become_one_paragraph(): void {
		$lines = $this->blocks( "<div>Lorem ipsum</div>\n<div><strong>Dolor</strong> sit</div>\n<div></div>" );
		$mixed = $this->blocks( '<p>Lorem</p><div>Ipsum</div>' );
		$class = $this->blocks( '<div class="lorem">Ipsum</div>' );

		$this->assertSame( [ 'core/paragraph' ], array_column( $lines, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum<br><strong>Dolor</strong> sit', $lines[0]['innerHTML'] );
		$this->assertSame( [ 'core/paragraph', 'core/html' ], array_column( $mixed, 'blockName' ) );
		$this->assertNotSame( [ 'core/paragraph' ], array_column( $class, 'blockName' ) );
	}

	/**
	 * A bare `<div>` that holds only media is not empty, so it stays. A
	 * `<div>` with nothing in it is dropped.
	 *
	 * @return void
	 */
	public function test_div_lines_keep_divs_with_media_only(): void {
		$video  = $this->blocks( "<div>Lorem</div>\n<div><video src=\"https://example.com/lorem.mp4\" controls></video></div>" );
		$audio  = $this->blocks( "<div>Lorem</div>\n<div><audio src=\"https://example.com/lorem.mp3\" controls></audio></div>" );
		$empty  = $this->blocks( "<div>Lorem</div>\n<div></div>\n<div> </div>" );
		$iframe = $this->blocks( "<div>Lorem</div>\n<div><iframe src=\"https://example.com/lorem\"></iframe></div>" );

		$this->assertStringContainsString( '<video', wp_json_encode( $video ) );
		$this->assertStringContainsString( '<audio', wp_json_encode( $audio ) );
		$this->assertStringContainsString( '<iframe', wp_json_encode( $iframe ) );
		$this->assertStringNotContainsString( '<br>', $empty[0]['innerHTML'] );
		$this->assertSame( [ 'core/paragraph' ], array_column( $empty, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem', $video[0]['innerHTML'] );
	}

	/**
	 * Module attributes apply as defaults: a paragraph keeps its own inline
	 * text alignment.
	 *
	 * @return void
	 */
	public function test_apply_attributes_do_not_override_own_attributes(): void {
		$apply = [ 'core/paragraph' => [ 'style' => [ 'typography' => [ 'textAlign' => 'center' ] ] ] ];

		$own     = Converter::create()->serializer()->blocks( [ Spec::raw( '<p style="text-align:right">Lorem</p>', $apply ) ] );
		$default = Converter::create()->serializer()->blocks( [ Spec::raw( '<p>Ipsum</p>', $apply ) ] );

		$this->assertSame( 'right', $own[0]['attrs']['style']['typography']['textAlign'] );
		$this->assertSame( 'center', $default[0]['attrs']['style']['typography']['textAlign'] );
	}

	/**
	 * A `[button]` link goes through URL sanitizing.
	 *
	 * @return void
	 */
	public function test_button_shortcode_link_is_sanitized(): void {
		$markup = $this->markup( '[button link="javascript:alert(1)"]Lorem[/button]' );

		$this->assertStringContainsString( 'wp-block-button', $markup );
		$this->assertStringNotContainsString( 'javascript:', $markup );
	}

	/**
	 * A paragraph with inline images drops the HTML comments in its content.
	 *
	 * @return void
	 */
	public function test_inline_image_paragraph_drops_comments(): void {
		$markup = $this->markup( '<p>Lorem <img src="https://example.com/a.png"> <!-- ipsum --> dolor <img src="https://example.com/b.png"></p>' );

		$this->assertStringNotContainsString( 'ipsum', $markup );
		$this->assertStringContainsString( 'dolor', $markup );
	}

	/**
	 * Audio and video flags read the string `false` as off.
	 *
	 * @return void
	 */
	public function test_media_shortcode_flags_read_false_as_off(): void {
		$off = $this->markup( '[audio src="https://example.com/a.mp3" loop="false" autoplay="false"][/audio]' );
		$on  = $this->markup( '[video src="https://example.com/a.mp4" loop="true" autoplay="1"][/video]' );

		// Both flags are source attributes of the block, so the saved element holds them.
		$this->assertStringContainsString( '<audio ', $off );
		$this->assertDoesNotMatchRegularExpression( '/<audio[^>]*\s(loop|autoplay)[\s=>]/', $off );
		$this->assertMatchesRegularExpression( '/<video[^>]*\sloop[\s=>]/', $on );
		$this->assertMatchesRegularExpression( '/<video[^>]*\sautoplay[\s=>]/', $on );
	}

	/**
	 * A YouTube or Vimeo URL in classic content gets the 16:9 classes, so the
	 * player follows the width of its container. A YouTube Short is a portrait
	 * video, and other providers have no fixed shape, so they get no classes.
	 *
	 * @return void
	 */
	public function test_video_embeds_keep_their_shape(): void {
		$videos = [
			'https://www.youtube.com/watch?v=lorem',
			'https://youtu.be/lorem',
			'https://vimeo.com/123456',
		];

		foreach ( $videos as $url ) {
			foreach ( [ "<p>{$url}</p>", "[embed]{$url}[/embed]" ] as $html ) {
				$specs = ( new Serializer( new RawHandler( wp_version: '7.2' ) ) )->expand( [ Spec::raw( $html ) ] );

				$this->assertCount( 1, $specs, $html );
				$this->assertSame( 'core/embed', $specs[0]['name'], $html );
				$this->assertSame( 'video', $specs[0]['attributes']['type'] ?? null, $html );
				$this->assertSame( 'wp-embed-aspect-16-9 wp-has-aspect-ratio', $specs[0]['attributes']['className'] ?? null, $html );
			}
		}

		$specs = ( new Serializer( new RawHandler( wp_version: '7.2' ) ) )->expand( [ Spec::raw( '<p class="lorem">https://youtu.be/lorem</p>' ) ] );

		$this->assertSame( 'wp-embed-aspect-16-9 wp-has-aspect-ratio lorem', $specs[0]['attributes']['className'] );

		$others = [
			'https://www.youtube.com/shorts/lorem',
			'https://twitter.com/lorem/status/1',
			'https://example.com/lorem',
		];

		foreach ( $others as $url ) {
			$specs = ( new Serializer( new RawHandler( wp_version: '7.2' ) ) )->expand( [ Spec::raw( "<p>{$url}</p>" ) ] );

			$this->assertSame( 'core/embed', $specs[0]['name'], $url );
			$this->assertArrayNotHasKey( 'type', $specs[0]['attributes'], $url );
			$this->assertArrayNotHasKey( 'className', $specs[0]['attributes'], $url );
		}
	}

	/**
	 * An embed's URL holds no HTML entities, on its own line and in the
	 * `[embed]` shortcode. The saved markup has the ampersand escaped once.
	 *
	 * @return void
	 */
	public function test_embed_urls_hold_no_entities(): void {
		$url = 'https://www.youtube.com/watch?v=lorem&t=10s';

		foreach ( [ '&', '&amp;', '&#038;' ] as $ampersand ) {
			$source = str_replace( '&', $ampersand, $url );

			foreach ( [ "<p>{$source}</p>", "[embed]{$source}[/embed]", "<p>[embed]{$source}[/embed]</p>" ] as $html ) {
				$serializer = new Serializer( new RawHandler( wp_version: '7.2' ) );
				$specs      = $serializer->expand( [ Spec::raw( $html ) ] );

				$this->assertCount( 1, $specs, $html );
				$this->assertSame( 'core/embed', $specs[0]['name'], $html );
				$this->assertSame( $url, $specs[0]['attributes']['url'], $html );
				$this->assertStringContainsString( "\nhttps://www.youtube.com/watch?v=lorem&amp;t=10s\n", $serializer->serialize( $specs ), $html );
			}
		}
	}

	/**
	 * The embed provider table holds the editor's Instagram, Facebook and
	 * WordPress variations with their responsive settings.
	 *
	 * @return void
	 */
	public function test_embed_providers_hold_editor_variations(): void {
		$this->assertTrue( RawHandler::EMBED_PROVIDERS['instagram'][0] );
		$this->assertTrue( RawHandler::EMBED_PROVIDERS['facebook'][0] );
		$this->assertFalse( RawHandler::EMBED_PROVIDERS['wordpress'][0] );
		$this->assertSame( 'dailymotion', RawHandler::embed_provider( 'https://www.dailymotion.com/video/lorem' )['slug'] );
		$this->assertSame( [], RawHandler::embed_provider( 'https://example.com/lorem' ) );
	}

	/**
	 * A text alignment with no block attribute adds a note to the serializer.
	 *
	 * @return void
	 */
	public function test_dropped_text_align_adds_note(): void {
		$paragraph = Converter::create()->serializer();
		$paragraph->serialize( [ Spec::raw( '<p style="text-align:justify">Lorem</p>' ) ] );

		$this->assertContains( 'dropped inline style: text-align', $paragraph->notes );

		$list = Converter::create()->serializer();
		$list->serialize( [ Spec::raw( '<ul><li style="text-align:center">Lorem</li></ul>' ) ] );

		$this->assertContains( 'dropped inline style: text-align', $list->notes );

		$kept = Converter::create()->serializer();
		$kept->serialize( [ Spec::raw( '<p style="text-align:center">Lorem</p>' ) ] );

		$this->assertNotContains( 'dropped inline style: text-align', $kept->notes );
	}

	/**
	 * An inline style with no block attribute adds a note to the serializer.
	 *
	 * @return void
	 */
	public function test_dropped_inline_style_adds_note(): void {
		$serializer = Converter::create()->serializer();

		$serializer->serialize( [ Spec::raw( '<div class="lorem" style="float:left;color:#123456">Ipsum</div>' ) ] );

		$this->assertContains( 'dropped inline style: float', $serializer->notes );
		$this->assertNotContains( 'dropped inline style: color', $serializer->notes );
	}

	/**
	 * A span with only a background color keeps the text color around it: the
	 * `<mark>` it becomes has black text in browsers.
	 *
	 * @return void
	 */
	public function test_background_span_inherits_the_text_color(): void {
		$markup = $this->markup( '<p>Lorem <span style="background-color:#ffffff">ipsum</span> <span style="color:#112233">dolor</span></p>' );

		$this->assertStringContainsString( '<mark style="background-color:#ffffff;color:inherit" class="has-inline-color">ipsum</mark>', $markup );
		$this->assertStringContainsString( ';color:#112233" class="has-inline-color">dolor</mark>', $markup );
		$this->assertSame( 1, substr_count( $markup, 'inherit' ) );
	}

	/**
	 * An image that its inline style centers becomes a centered Image block.
	 * Automatic margins do nothing on an inline or a floated image, and an
	 * alignment class wins.
	 *
	 * @return void
	 */
	public function test_image_with_automatic_side_margins_is_centered(): void {
		$styles = [
			'display: block; margin-left: auto; margin-right: auto;' => 'center',
			'display:block;margin:0 auto 10px'             => 'center',
			'margin: 10px AUTO !important; display: Block' => 'center',
			'margin-left:auto;margin-right:auto'           => null,
			'display:block;margin-left:auto'               => null,
			'display:block;margin:0 auto;margin-right:0'   => null,
			'display:block;float:left;margin:auto'         => null,
			''                                             => null,
		];

		foreach ( $styles as $style => $align ) {
			$image = '<img style="' . $style . '" src="https://example.com/a.jpg" alt="" width="300" height="200" />';

			foreach ( [ $image, '<a href="https://example.com/">' . $image . '</a>' ] as $html ) {
				$blocks = $this->blocks( $html );

				$this->assertSame( 'core/image', $blocks[0]['blockName'], $style );
				$this->assertSame( $align, $blocks[0]['attrs']['align'] ?? null, $style );
			}
		}

		$blocks = $this->blocks( '<img class="alignright" style="display:block;margin:0 auto" src="https://example.com/a.jpg" alt="" />' );

		$this->assertSame( 'right', $blocks[0]['attrs']['align'] );
	}

	/**
	 * A palette color slug becomes its kebab-case class in the text color
	 * format.
	 *
	 * @return void
	 */
	public function test_inline_color_class_uses_kebab_case_slug(): void {
		$presets    = ( new Presets() )->with( [ '#aabbcc' => 'accent_1' ], [] );
		$serializer = new Serializer( new RawHandler( new CoreTable(), $presets ) );

		$markup = $serializer->serialize( [ Spec::raw( '<p>Lorem <span style="color:#aabbcc">ipsum</span></p>' ) ] );

		$this->assertStringContainsString( 'has-accent-1-color', $markup );
		$this->assertStringNotContainsString( 'has-accent_1-color', $markup );
	}


	/**
	 * Returns the cases for a shortcode alone at the top level that the
	 * serializer does not replace: the WordPress version, the HTML and the
	 * block specs it gets. The specs are the specs the editor's raw handler
	 * gives in that version.
	 *
	 * @return array[]
	 */
	public static function data_top_level_shortcodes(): array {
		$cases = [];

		foreach ( [ '7.1', '7.2' ] as $version ) {
			$cases[ "gallery between headings, $version" ] = [
				$version,
				"<h2>Photos</h2>\n[gallery ids=\"1,2,3\"]\n<h2>More</h2>",
				'[{"name":"core\/heading","attributes":{"content":"Photos","level":2},"innerBlocks":[]},{"name":"core\/gallery","attributes":{"columns":3,"linkTo":"none","randomOrder":false},"innerBlocks":[{"name":"core\/image","attributes":{"id":1},"innerBlocks":[]},{"name":"core\/image","attributes":{"id":2},"innerBlocks":[]},{"name":"core\/image","attributes":{"id":3},"innerBlocks":[]}]},{"name":"core\/heading","attributes":{"content":"More","level":2},"innerBlocks":[]}]',
			];
			$cases[ "audio between blocks, $version" ]     = [
				$version,
				"<h2>Lorem</h2>\n[audio src=\"https://example.com/a.mp3\"]\n<p>Ipsum</p>",
				'[{"name":"core\/heading","attributes":{"content":"Lorem","level":2},"innerBlocks":[]},{"name":"core\/audio","attributes":{"src":"https:\/\/example.com\/a.mp3"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":"Ipsum"},"innerBlocks":[]}]',
			];
			$cases[ "bracketed text, $version" ]           = [
				$version,
				"<h2>Lorem</h2>\n[Note]\n<p>Ipsum</p>",
				'[{"name":"core\/heading","attributes":{"content":"Lorem","level":2},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":"\n[Note]\n"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":"Ipsum"},"innerBlocks":[]}]',
			];
		}

		return array_merge(
			$cases,
			[
				'bare gallery, 7.1'              => [
					'7.1',
					'[gallery ids="999013" orderby="rand"]',
					'[{"name":"core\/paragraph","attributes":{"content":"[gallery ids=\"999013\" orderby=\"rand\"]"},"innerBlocks":[]}]',
				],
				'bare gallery, 7.2'              => [
					'7.2',
					'[gallery ids="999013" orderby="rand"]',
					'[{"name":"core\/gallery","attributes":{"columns":3,"linkTo":"none","randomOrder":true},"innerBlocks":[{"name":"core\/image","attributes":{"id":999013},"innerBlocks":[]}]}]',
				],
				'gallery after a paragraph, 7.1' => [
					'7.1',
					"<p>A</p>\n[gallery ids=\"999013\"]",
					'[{"name":"core\/paragraph","attributes":{"content":"A\n[gallery ids=\"999013\"]"},"innerBlocks":[]}]',
				],
				'gallery after a paragraph, 7.2' => [
					'7.2',
					"<p>A</p>\n[gallery ids=\"999013\"]",
					'[{"name":"core\/paragraph","attributes":{"content":"A"},"innerBlocks":[]},{"name":"core\/gallery","attributes":{"columns":3,"linkTo":"none","randomOrder":false},"innerBlocks":[{"name":"core\/image","attributes":{"id":999013},"innerBlocks":[]}]}]',
				],
				'bare embed, 7.1'                => [
					'7.1',
					'[embed]https://example.com/page/[/embed]',
					'[{"name":"core\/paragraph","attributes":{"content":"[embed]https:\/\/example.com\/page\/[\/embed]"},"innerBlocks":[]}]',
				],
				'bare embed, 7.2'                => [
					'7.2',
					'[embed]https://example.com/page/[/embed]',
					'[{"name":"core\/embed","attributes":{"url":"https:\/\/example.com\/page\/"},"innerBlocks":[]}]',
				],
			]
		);
	}

	/**
	 * A shortcode alone at the top level that the serializer does not
	 * replace keeps the editor's handling: a shortcode on its own line gets
	 * its own block, and other text stays in a paragraph. In WordPress 7.2,
	 * the start and the end of the HTML also count as line boundaries.
	 *
	 * @dataProvider data_top_level_shortcodes
	 *
	 * @param string $version  WordPress version.
	 * @param string $html     HTML.
	 * @param string $expected Block specs as JSON.
	 * @return void
	 */
	public function test_top_level_shortcode_keeps_the_editor_handling( string $version, string $html, string $expected ): void {
		$specs = ( new Serializer( new RawHandler( wp_version: $version ) ) )->expand( [ Spec::raw( $html ) ] );

		$this->assertSame( $expected, (string) wp_json_encode( $specs ) );
	}

	/**
	 * Returns the cases for a `[caption]` shortcode in a line of text: the
	 * WordPress version, the HTML and the block specs it gets. The specs are
	 * the specs the editor's raw handler gives in that version.
	 *
	 * @return array[]
	 */
	public static function data_captions_in_text(): array {
		$start  = '<p>[caption align="alignleft" width="300"]<img src="https://example.com/a.jpg" alt="" />Lorem[/caption] Ipsum.</p>';
		$end    = '<p>Lorem [caption width="300"]<img src="https://example.com/a.jpg" alt="" />Ipsum[/caption]</p>';
		$inside = '<p>Lorem [caption align="aligncenter" width="300"]<img src="https://example.com/a.jpg" alt="" />Ipsum[/caption] dolor.</p>';

		return [
			'aligned at line start, 7.1'   => [
				'7.1',
				$start,
				'[{"name":"core\/paragraph","attributes":[],"innerBlocks":[]},{"name":"core\/image","attributes":{"url":"https:\/\/example.com\/a.jpg","caption":"Lorem","align":"left","className":"wp-caption","width":"292px"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":" Ipsum."},"innerBlocks":[]},{"name":"core\/paragraph","attributes":[],"innerBlocks":[]}]',
			],
			'aligned at line start, 7.2'   => [
				'7.2',
				$start,
				'[{"name":"core\/paragraph","attributes":[],"innerBlocks":[]},{"name":"core\/image","attributes":{"url":"https:\/\/example.com\/a.jpg","caption":"Lorem","align":"left","className":"wp-caption","width":"292px"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":" Ipsum."},"innerBlocks":[]}]',
			],
			'not aligned at line end, 7.1' => [
				'7.1',
				$end,
				'[{"name":"core\/paragraph","attributes":{"content":"Lorem "},"innerBlocks":[]},{"name":"core\/image","attributes":{"url":"https:\/\/example.com\/a.jpg","caption":"Ipsum","align":"none","className":"wp-caption","width":"292px"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":[],"innerBlocks":[]}]',
			],
			'not aligned at line end, 7.2' => [
				'7.2',
				$end,
				'[{"name":"core\/paragraph","attributes":{"content":"Lorem [caption width=\"300\"]<img src=\"https:\/\/example.com\/a.jpg\" alt=\"\">Ipsum[\/caption]"},"innerBlocks":[]}]',
			],
			'inside a line, 7.1'           => [
				'7.1',
				$inside,
				'[{"name":"core\/paragraph","attributes":{"content":"Lorem "},"innerBlocks":[]},{"name":"core\/image","attributes":{"url":"https:\/\/example.com\/a.jpg","caption":"Ipsum","align":"center","className":"wp-caption","width":"292px"},"innerBlocks":[]},{"name":"core\/paragraph","attributes":{"content":" dolor."},"innerBlocks":[]},{"name":"core\/paragraph","attributes":[],"innerBlocks":[]}]',
			],
			'inside a line, 7.2'           => [
				'7.2',
				$inside,
				'[{"name":"core\/paragraph","attributes":{"content":"Lorem [caption align=\"aligncenter\" width=\"300\"]<img src=\"https:\/\/example.com\/a.jpg\" alt=\"\">Ipsum[\/caption] dolor."},"innerBlocks":[]}]',
			],
		];
	}

	/**
	 * A `[caption]` shortcode in a line of text follows the editor's raw
	 * handler. In WordPress 7.1, a shortcode that wraps HTML always becomes
	 * a block. In WordPress 7.2, a shortcode at only the start or the end of
	 * a line becomes a block only when it is aligned, and a shortcode inside
	 * a line stays in the text. A caption box that starts its paragraph gets
	 * an empty paragraph before it, and one that ends its paragraph gets an
	 * empty paragraph after it.
	 *
	 * @dataProvider data_captions_in_text
	 *
	 * @param string $version  WordPress version.
	 * @param string $html     HTML.
	 * @param string $expected Block specs as JSON.
	 * @return void
	 */
	public function test_caption_in_text_follows_the_editor_version( string $version, string $html, string $expected ): void {
		$specs = ( new Serializer( new RawHandler( wp_version: $version ) ) )->expand( [ Spec::raw( $html ) ] );

		$this->assertSame( $expected, (string) wp_json_encode( $specs ) );
	}

	/**
	 * A pre-release of WordPress 7.2 splits shortcodes as WordPress 7.2
	 * does.
	 *
	 * @return void
	 */
	public function test_pre_release_follows_its_version(): void {
		$specs = ( new Serializer( new RawHandler( wp_version: '7.2-RC1' ) ) )->expand( [ Spec::raw( '[gallery ids="999013"]' ) ] );

		$this->assertSame( [ 'core/gallery' ], array_column( $specs, 'name' ) );
	}

	/**
	 * A `[caption]` shortcode with paragraphs inside a table cell stays in
	 * the cell, and the table keeps all its cells, in WordPress 7.2.
	 *
	 * @return void
	 */
	public function test_caption_with_paragraphs_keeps_table_whole(): void {
		$blocks = $this->line_blocks( "<table>\n<tr>\n<td>" . $this->paragraph_caption() . "</td>\n<td>Dolor</td>\n</tr>\n</table>" );

		$this->assertSame( [ 'core/table' ], array_column( $blocks, 'blockName' ) );
		$this->assertMatchesRegularExpression( '#<td>\[caption width="300"\].*lorem\.jpg.*Lorem ipsum\.\[/caption\].*</td><td>Dolor</td></tr>#s', $blocks[0]['innerHTML'] );
	}

	/**
	 * A `[caption]` shortcode with paragraphs inside a list item stays in the
	 * item, and the list keeps all its items, in WordPress 7.2.
	 *
	 * @return void
	 */
	public function test_caption_with_paragraphs_keeps_list_whole(): void {
		$blocks = $this->line_blocks( "<ul>\n<li>One</li>\n<li>" . $this->paragraph_caption() . "</li>\n<li>Three</li>\n</ul>" );

		$this->assertSame( [ 'core/list' ], array_column( $blocks, 'blockName' ) );
		$this->assertCount( 3, $blocks[0]['innerBlocks'] );
		$this->assertMatchesRegularExpression( '#<li>\[caption width="300"\].*lorem\.jpg.*Lorem ipsum\.\[/caption\].*</li>#s', $blocks[0]['innerBlocks'][1]['innerHTML'] );
		$this->assertStringContainsString( 'Three', $blocks[0]['innerBlocks'][2]['innerHTML'] );
	}

	/**
	 * A `[caption]` shortcode with paragraphs inside a classed `<div>`
	 * converts inside the Group, between the text around it.
	 *
	 * @return void
	 */
	public function test_caption_with_paragraphs_converts_inside_classed_div(): void {
		$blocks = $this->blocks( "<div class=\"lorem\">\n\nBefore\n\n" . $this->paragraph_caption() . "\n\nAfter\n\n</div>" );

		$this->assertSame( [ 'core/group' ], array_column( $blocks, 'blockName' ) );
		$this->assertSame( 'lorem', $blocks[0]['attrs']['className'] );

		$inner = array_values( array_filter( $blocks[0]['innerBlocks'], fn( array $block ) => '<p></p>' !== trim( $block['innerHTML'] ) ) );

		$this->assertSame( [ 'core/paragraph', 'core/group', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertStringContainsString( 'Before', $inner[0]['innerHTML'] );
		$this->assertSame( 'wp-caption alignnone', $inner[1]['attrs']['className'] );
		$this->assertStringContainsString( 'lorem.jpg', $inner[1]['innerBlocks'][0]['innerHTML'] );
		$this->assertStringContainsString( 'After', $inner[2]['innerHTML'] );
	}

	/**
	 * A `[caption]` shortcode that stays in a table does not stop the
	 * conversion of the next one, which is outside the table, in WordPress 7.2.
	 *
	 * @return void
	 */
	public function test_caption_after_caption_in_table_converts(): void {
		$caption = $this->paragraph_caption();
		$blocks  = $this->line_blocks( "<table>\n<tr>\n<td>" . $caption . "</td>\n<td>Dolor</td>\n</tr>\n</table>\n\nBefore\n\n" . $caption . "\n\nAfter" );
		$blocks  = array_values( array_filter( $blocks, fn( array $block ) => '<p></p>' !== trim( $block['innerHTML'] ) ) );

		$this->assertSame( [ 'core/table', 'core/paragraph', 'core/group', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum.[/caption]', $blocks[0]['innerHTML'] );
		$this->assertStringContainsString( '<td>Dolor</td>', $blocks[0]['innerHTML'] );
		$this->assertSame( 'wp-caption alignnone', $blocks[2]['attrs']['className'] );
		$this->assertStringContainsString( 'After', $blocks[3]['innerHTML'] );
	}

	/**
	 * A `[caption]` shortcode inside a table cell or a list item stays there
	 * in each WordPress version, also on its own line, and the shortcodes
	 * after the table or the list still convert.
	 *
	 * @return void
	 */
	public function test_caption_keeps_table_and_list_whole_in_each_version(): void {
		$image    = '<img src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$captions = [
			'one line'   => "[caption width=\"300\"]{$image} Lorem ipsum.[/caption]",
			'paragraphs' => $this->paragraph_caption(),
			'own line'   => "\n\n[caption width=\"300\"]{$image} Lorem ipsum.[/caption]\n\n",
		];

		foreach ( [ '7.1', '7.2' ] as $version ) {
			foreach ( $captions as $label => $caption ) {
				$table = $this->version_blocks( $version, "<table>\n<tr>\n<td>{$caption}</td>\n<td>Dolor</td>\n</tr>\n</table>\n\n[gallery ids=\"1,2\"]" );

				$this->assertSame( [ 'core/table', 'core/gallery' ], array_column( $table, 'blockName' ), "{$version}, table, {$label}" );
				$this->assertMatchesRegularExpression( '#<td>.*\[caption width="300"\].*lorem\.jpg.*Lorem ipsum\.\[/caption\].*</td><td>Dolor</td></tr>#s', $table[0]['innerHTML'], "{$version}, table, {$label}" );

				$list = $this->version_blocks( $version, "<ul>\n<li>One</li>\n<li>{$caption}</li>\n<li>Three</li>\n</ul>\n\n[gallery ids=\"1,2\"]" );

				$this->assertSame( [ 'core/list', 'core/gallery' ], array_column( $list, 'blockName' ), "{$version}, list, {$label}" );
				$this->assertCount( 3, $list[0]['innerBlocks'], "{$version}, list, {$label}" );
				$this->assertStringContainsString( 'Lorem ipsum.[/caption]', $list[0]['innerBlocks'][1]['innerHTML'], "{$version}, list, {$label}" );
			}
		}
	}

	/**
	 * Returns a `[caption]` shortcode with a blank line before its text, so
	 * `wpautop()` adds paragraph tags inside it.
	 *
	 * @return string
	 */
	private function paragraph_caption(): string {
		return "[caption width=\"300\"]<img src=\"https://example.com/lorem.jpg\" alt=\"\" width=\"300\" height=\"200\" />\n\nLorem ipsum.[/caption]";
	}

	/**
	 * Checks that no block holds a block comment in its HTML, which
	 * `parse_blocks()` reads as inner blocks.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return void
	 */
	private function assert_flat_blocks( array $blocks ): void {
		foreach ( $blocks as $block ) {
			$this->assertSame( [], $block['innerBlocks'], sprintf( 'Bug: a block comment is kept inside the HTML of a %s block.', $block['blockName'] ) );
			$this->assertDoesNotMatchRegularExpression( '/<!--\s*\/?wp:/', $block['innerHTML'] );
		}

		$text = implode( '', array_column( $blocks, 'innerHTML' ) );

		$this->assertStringContainsString( 'Lorem ipsum.', $text );
		$this->assertStringContainsString( 'Dolor sit amet.', $text );
	}

	/**
	 * Returns the block markup for classic content.
	 *
	 * @param string $html Classic content.
	 * @return string
	 */
	private function markup( string $html ): string {
		return Converter::create()->serializer()->serialize( [ Spec::raw( wpautop( $html ) ) ] );
	}

	/**
	 * Returns the parsed blocks for classic content, without the whitespace
	 * between blocks.
	 *
	 * @param string $html Classic content.
	 * @return array[]
	 */
	private function blocks( string $html ): array {
		return array_values( array_filter( parse_blocks( $this->markup( $html ) ), fn( array $block ) => null !== $block['blockName'] ) );
	}

	/**
	 * Returns the parsed blocks for classic content with the shortcode rules
	 * of WordPress 7.2, without the whitespace between blocks.
	 *
	 * @param string $html Classic content.
	 * @return array[]
	 */
	private function line_blocks( string $html ): array {
		return $this->version_blocks( '7.2', $html );
	}

	/**
	 * Returns the parsed blocks for classic content with the shortcode rules
	 * of a WordPress version, without the whitespace between blocks.
	 *
	 * @param string $version WordPress version.
	 * @param string $html    Classic content.
	 * @return array[]
	 */
	private function version_blocks( string $version, string $html ): array {
		$markup = ( new Serializer( new RawHandler( wp_version: $version ) ) )->serialize( [ Spec::raw( wpautop( $html ) ) ] );

		return array_values( array_filter( parse_blocks( $markup ), fn( array $block ) => null !== $block['blockName'] ) );
	}

	/**
	 * Returns the parsed blocks for HTML, without `wpautop()` and without the
	 * whitespace between blocks.
	 *
	 * @param string $html HTML.
	 * @return array[]
	 */
	private function raw_blocks( string $html ): array {
		$markup = Converter::create()->serializer()->serialize( [ Spec::raw( $html ) ] );

		return array_values( array_filter( parse_blocks( $markup ), fn( array $block ) => null !== $block['blockName'] ) );
	}

	/**
	 * Returns the blocks inside the block of a Divi text module, without the
	 * whitespace between blocks.
	 *
	 * @param string $text Text module content.
	 * @return array[]
	 */
	private function divi_text_blocks( string $text ): array {
		$converter = Converter::create();
		$content   = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]' . $text . '[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
		$markup    = $converter->serializer()->serialize( $converter->convert_content( $content ) );
		$block     = parse_blocks( $markup )[0];

		while ( 'is-style-text' !== ( $block['attrs']['className'] ?? '' ) && [] !== $block['innerBlocks'] ) {
			$block = $block['innerBlocks'][0];
		}

		return $block['innerBlocks'];
	}

	/**
	 * A plain `<p></p>` gives no Paragraph block, because `wpautop()` removes
	 * it. The other empty paragraphs take space on the page, so they stay.
	 *
	 * @return void
	 */
	public function test_empty_paragraphs_that_take_space_stay(): void {
		$blocks = $this->raw_blocks( '<p>Lorem</p><p></p><p> </p><p>&nbsp;</p><p>Ipsum</p>' );

		foreach ( [ '<p><!--:en--></p>', '<p><span style="display:none"><script>var lorem;</script></span></p>', '</p>', '<p style="text-align:center"> </p>', '<p><strong></strong></p>', '<p><time></time></p>' ] as $empty ) {
			$html  = '<p>Lorem</p>' . $empty . '<p>Ipsum</p>';
			$texts = fn( array $specs ) => array_map( fn( array $spec ) => $spec['name'] . ':' . wp_strip_all_tags( $spec['attributes']['content'] ?? '' ), $specs );

			$this->assertSame( [ 'core/paragraph:Lorem', 'core/paragraph:', 'core/paragraph:Ipsum' ], $texts( ( new RawHandler() )->specs( $html ) ), $empty );
			$this->assertSame( [ 'core/paragraph:Lorem', 'core/paragraph:Ipsum' ], $texts( ( new RawHandler( drop_empty: true ) )->specs( $html ) ), $empty );
		}

		$this->assertStringNotContainsString( 'stray', wp_json_encode( ( new RawHandler() )->specs( '<div class="lorem"></p></div><table><tr><td>A</p></td></tr></table></p>' ) ) );

		$this->assertStringContainsString( 'id="lorem"', $this->raw_blocks( '<p id="lorem"></p><p>Ipsum</p>' )[0]['innerHTML'] );
		$this->assertStringContainsString( 'class="lorem"', $this->raw_blocks( '<p class="lorem"></p><p>Ipsum</p>' )[0]['innerHTML'] );
		$this->assertSame( [ '<p>Lorem</p>', '<p>&nbsp;</p>', '<p>Ipsum</p>' ], array_map( fn( array $block ) => str_replace( "\u{00a0}", '&nbsp;', trim( $block['innerHTML'] ) ), $blocks ) );
	}

	/**
	 * Cell widths, from a style or the `width` attribute, become custom CSS
	 * per column. With spans, the CSS selects only the cells of the row that
	 * the widths come from. A table with widths has no fixed layout, so its
	 * columns shrink to fit.
	 *
	 * @return void
	 */
	public function test_table_cell_widths_become_custom_css(): void {
		$css = fn( string $rows ) => $this->raw_blocks( '<table><tbody>' . $rows . '</tbody></table>' )[0]['attrs']['style']['css'] ?? '';

		$this->assertSame( "& tr > :nth-child(1){width: 30%;}\n& tr > :nth-child(2){width: 70%;}", $css( '<tr><td width="30%">A</td><td style="width: 70%; height: 20px">B</td></tr>' ) );
		$this->assertSame( '& tr > :nth-child(2){width: 120px;}', $css( '<tr><td>A</td><td width="120">B</td></tr>' ) );
		$this->assertSame( '& tr > :nth-child(1){width: 25%;}', $css( '<tr><td style="width: 25% !important">A</td><td>B</td></tr>' ) );
		$this->assertSame( '', $css( '<tr><td>A</td><td width="auto">B</td></tr>' ) );

		$spans = fn( string $rows ) => $this->raw_blocks( '<table>' . $rows . '</table>' )[0]['attrs'];

		$colspan = $spans( '<thead><tr><th colspan="2" width="100%">A</th></tr></thead><tbody><tr><td width="10%" style="width:40%">B</td><td>C</td></tr></tbody>' );
		$rowspan = $spans( '<tbody><tr><td rowspan="2">A</td><td>B</td></tr><tr><td width="30%">C</td></tr></tbody>' );

		$this->assertSame( '& tbody > tr:nth-child(1) > :nth-child(1){width: 40%;}', $colspan['style']['css'] );
		$this->assertSame( '& tbody > tr:nth-child(2) > :nth-child(1){width: 30%;}', $rowspan['style']['css'] );
		$this->assertFalse( $colspan['hasFixedLayout'] );
		$this->assertFalse( $rowspan['hasFixedLayout'] );
		$this->assertFalse( $spans( '<tbody><tr><td width="300">A</td><td width="400">B</td></tr></tbody>' )['hasFixedLayout'] );
		$this->assertArrayNotHasKey( 'hasFixedLayout', $spans( '<tbody><tr><td>A</td><td>B</td></tr></tbody>' ) );
	}

	/**
	 * Paragraph tags in a comment, a script or a style are text: the comment
	 * stays hidden, adds no empty paragraph, and the script gets no marker.
	 *
	 * @return void
	 */
	public function test_paragraph_tags_in_comments_and_scripts_are_text(): void {
		foreach ( [ false, true ] as $drop ) {
			$markup = fn( string $html ) => ( new Serializer( new RawHandler( drop_empty: $drop ) ) )->serialize( [ Spec::raw( $html ) ] );

			foreach ( [ '<h2>Lorem<!-- </p> Hidden --></h2>', '<div class="lorem"><!-- </p> Hidden --></div>', '<table><tr><td>Lorem<!-- </p> Hidden --></td></tr></table>', '<p>Lorem</p><!-- </p> Hidden --><p>Ipsum</p>' ] as $html ) {
				$this->assertStringNotContainsString( 'Hidden', $markup( $html ), $html );
			}

			foreach ( [ '<!-- </p> -->', '<!-- <div>Dolor</div></p> -->' ] as $comment ) {
				$this->assertSame( $markup( '<p>Lorem</p><p>Ipsum</p>' ), $markup( '<p>Lorem</p>' . $comment . '<p>Ipsum</p>' ), $comment );
			}

			$script = $markup( '<div><script>lorem = "</p>";</script></div>' );

			$this->assertStringContainsString( 'lorem = "<\/p>";', $script );
			$this->assertStringNotContainsString( 'stray', $script );
		}
	}

	/**
	 * An empty paragraph between the tags of a shortcode does not split the
	 * shortcode. One after a closed shortcode stays a block.
	 *
	 * @return void
	 */
	public function test_empty_paragraph_does_not_split_a_shortcode(): void {
		foreach ( [ '<p><span></span></p>', '<p><!--:en--></p>', '<p style="text-align:center"></p>' ] as $empty ) {
			$inside = $this->raw_blocks( "<p>[lorem id=\"1\"]</p>\n{$empty}\n<p>Ipsum</p>\n<p>[/lorem]</p>" );
			$after  = $this->raw_blocks( "<p>[lorem]Ipsum[/lorem]</p>\n{$empty}\n<p>Dolor</p>" );

			$this->assertSame( [ 'core/shortcode' ], array_column( $inside, 'blockName' ), $empty );
			$this->assertSame( [ 'core/shortcode', 'core/paragraph', 'core/paragraph' ], array_column( $after, 'blockName' ), $empty );
		}
	}

	/**
	 * A line break at the start of the text in a classed `<div>` shows an
	 * empty line, so it stays when the span around it goes because the map
	 * drops its class.
	 *
	 * @return void
	 */
	public function test_line_break_at_start_of_dropped_span_stays(): void {
		$lines = $this->dropped_class_content( "<div class=\"ipsum\"><span class=\"lorem\">\nLorem\nDolor</span></div>" );
		$outer = $this->dropped_class_content( "<div class=\"ipsum\"><span class=\"lorem\"><span class=\"lorem\">\nLorem\nDolor</span></span></div>" );
		$paras = $this->dropped_class_content( "<div class=\"ipsum\"><span class=\"lorem\">\nLorem\n\nDolor</span></div>" );
		$after = $this->dropped_class_content( '<div class="ipsum">Lorem<span class="lorem"><br />Dolor</span></div>' );
		$none  = $this->dropped_class_content( '<div class="ipsum"><span class="lorem">Lorem</span></div>' );

		$this->assertSame( [ '<span><br></span>Lorem<br>Dolor' ], $lines );
		$this->assertSame( [ '<span><br></span>Lorem<br>Dolor' ], $outer );
		$this->assertSame( [ '<span><br></span>Lorem', 'Dolor' ], $paras );
		$this->assertSame( [ 'Lorem<br>Dolor' ], $after );
		$this->assertSame( [ 'Lorem' ], $none );
	}

	/**
	 * A `</p>` after loose text ends the paragraph that the text becomes, so
	 * it adds no empty paragraph. One after a block element, or after another
	 * one, still does.
	 *
	 * @return void
	 */
	public function test_paragraph_end_after_loose_text_adds_no_empty_paragraph(): void {
		$text  = $this->dropped_class_content( "<div class=\"ipsum\">\n<div class=\"dolor\"><span class=\"lorem\">Lorem\nipsum\n\nDolor\n\n<strong>Sit</strong></span></div>\n</div>" );
		$image = ( new RawHandler() )->specs( '<div class="ipsum"><img src="https://example.com/lorem.jpg"></p><p>Lorem</p></div>' )[0]['innerBlocks'];

		$this->assertSame( [ 'Lorem<br>ipsum', 'Dolor', '<strong>Sit</strong>' ], $text );
		$this->assertSame( [ 'Lorem', '', 'Ipsum' ], $this->dropped_class_content( '<div class="ipsum">Lorem</p></p><p>Ipsum</p></div>' ) );
		$this->assertSame( [ 'Lorem', '', 'Ipsum' ], $this->dropped_class_content( '<div class="ipsum"><p>Lorem</p></p><p>Ipsum</p></div>' ) );
		$this->assertSame( [ 'core/image', 'core/paragraph', 'core/paragraph' ], array_column( $image, 'name' ) );
	}

	/**
	 * Browsers ignore the end tag of a span that opened before the current
	 * paragraph, so the text after the tag stays in that paragraph.
	 *
	 * @return void
	 */
	public function test_span_end_in_later_paragraph_keeps_the_line(): void {
		$open  = $this->markup( "<div id=\"lorem\"><span lang=\"pt\">Lorem\n\nipsum</span> <a href=\"#\">dolor</a> sit</div>\n<p>Amet</p>" );
		$inner = $this->markup( "<div id=\"lorem\"><span lang=\"pt\"><span title=\"a\">Lorem</span>\n\n<span title=\"b\">ipsum</span></span> <a href=\"#\">dolor</a></div>" );
		$block = $this->raw_blocks( '<div><span lang="pt"><p>Lorem</p></span> <a href="#">dolor</a></div>' );

		$this->assertStringContainsString( '<p>ipsum <a href="#">dolor</a> sit</p></span></div>', $open );
		$this->assertStringContainsString( '<p>Amet</p>', $open );
		$this->assertStringContainsString( '<p><span title="b">ipsum</span> <a href="#">dolor</a></p></span></div>', $inner );
		$this->assertStringContainsString( '<p>Lorem</p></span> <a href="#">dolor</a></div>', $block[0]['innerHTML'] );
		$this->assertSame( [ 'dolor <a href="#">sit</a>' ], array_slice( $this->dropped_class_content( "<div class=\"ipsum\"><span class=\"lorem\">Lorem\n\ndolor</span> <a href=\"#\">sit</a></div>" ), 1 ) );
	}

	/**
	 * A block element closes the paragraph before it, so a span that ends
	 * after the block element still ends there.
	 *
	 * @return void
	 */
	public function test_span_end_after_closed_paragraph_stays(): void {
		$list = $this->raw_blocks( '<div id="lorem"><span lang="pt"><p>Lorem<ul><li>Ipsum</li></ul></span> dolor</div>' );
		$div  = $this->raw_blocks( '<div id="lorem"><span lang="pt"><div><p>Lorem</div></span> dolor</div>' );

		$rule = $this->raw_blocks( '<div id="lorem"><span lang="pt"><p>Lorem<hr></span> dolor</div>' );

		$this->assertStringContainsString( '</ul></span> dolor</div>', $list[0]['innerHTML'] );
		$this->assertStringContainsString( '<hr></span> dolor</div>', $rule[0]['innerHTML'] );
		$this->assertStringContainsString( '</div></span> dolor</div>', $div[0]['innerHTML'] );
	}

	/**
	 * The white space between two inline elements of loose text stays. At the
	 * edges of the text and next to a line break it shows nothing, so it goes.
	 *
	 * @return void
	 */
	public function test_space_between_loose_inline_elements_stays(): void {
		$content = fn( string $html ) => $this->dropped_class_content( '<div class="ipsum">' . $html . '</div>' );

		$this->assertSame( [ '<em>Lorem.</em> <em>Ipsum.</em>' ], $content( '<em>Lorem.</em> <em>Ipsum.</em>' ) );
		$this->assertSame( [ "<em>Lorem.</em>\u{00a0}<em>Ipsum.</em>" ], str_replace( '&nbsp;', "\u{00a0}", $content( '<em>Lorem.</em>&nbsp;<em>Ipsum.</em>' ) ) );
		$this->assertSame( [ '<em>Lorem.</em><br><em>Ipsum.</em>' ], $content( ' <em>Lorem.</em> <br /> <em>Ipsum.</em> ' ) );
		$this->assertSame( [ '<em>Lorem.</em>', 'Ipsum.' ], $content( '<em>Lorem.</em> <p>Ipsum.</p>' ) );
	}

	/**
	 * An inline element around several paragraphs goes into each of them, so
	 * no paragraph holds another one. Its ID stays on the first part only.
	 *
	 * @return void
	 */
	public function test_inline_element_around_paragraphs_goes_into_each(): void {
		$span   = $this->dropped_class_content( "<div class=\"ipsum\"><span id=\"a\" title=\"b\">Lorem\n\n<em>dolor</em></span></div>" );
		$nested = ( new RawHandler() )->specs( '<div class="ipsum"><strong><em><p>Lorem</p><p>dolor</p></em></strong></div>' )[0]['innerBlocks'];
		$list   = ( new RawHandler() )->specs( '<div class="ipsum"><em><p>Lorem</p><ul><li>Dolor</li></ul></em></div>' )[0]['innerBlocks'];

		$this->assertSame( [ '<span id="a" title="b">Lorem</span>', '<span title="b"><em>dolor</em></span>' ], $span );
		$this->assertSame( [ '<strong><em>Lorem</em></strong>', '<strong><em>dolor</em></strong>' ], array_column( array_column( $nested, 'attributes' ), 'content' ) );
		$this->assertSame( [ 'core/paragraph', 'core/list' ], array_column( $list, 'name' ) );
		$this->assertStringContainsString( '<em>Dolor</em>', wp_json_encode( $list[1], JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Browsers end a text format such as `<strong>` inside a later paragraph
	 * without ending the paragraph: the format also starts in the paragraph.
	 *
	 * @return void
	 */
	public function test_format_end_in_later_paragraph_keeps_the_line(): void {
		$strong = $this->markup( "<div id=\"lorem\"><strong>Lorem\n\ndolor</strong> sit</div>" );
		$link   = $this->markup( "<div id=\"lorem\"><a id=\"a\" href=\"#\"><em>Lorem\n\ndolor</em></a> sit</div>" );

		$this->assertStringContainsString( '<p><strong>dolor</strong> sit</p></div>', $strong );
		$this->assertStringContainsString( '<p><a href="#"><em>dolor</em></a> sit</p></div>', $link );
		$this->assertSame( [ '<em>Lorem</em>', '<em>dolor</em> sit' ], $this->dropped_class_content( "<div class=\"ipsum\"><em>Lorem\n\ndolor</em> sit</div>" ) );
	}

	/**
	 * A `>` or an ` id=` in an attribute value is text: the start tag that a
	 * later paragraph gets keeps its attributes, and no text is lost.
	 *
	 * @return void
	 */
	public function test_format_in_later_paragraph_keeps_attribute_values(): void {
		$link = $this->dropped_class_content( "<div class=\"ipsum\"><a href=\"#\" title=\"Lorem > ipsum\">Lorem\n\ndolor</a> sit</div>" );
		$id   = $this->dropped_class_content( "<div class=\"ipsum\"><a id=\"a\" title='Lorem id=5' href=\"#\">Lorem\n\ndolor</a> sit</div>" );
		$both = $this->dropped_class_content( "<div class=\"ipsum\"><strong><span style=\"font-size:12px\">Lorem\n\ndolor</span></strong> sit</div>" );
		$para = $this->raw_blocks( '<div><strong>Lorem<p title="a>b">ipsum</strong> dolor</p></div>' );

		$this->assertSame( [ '<a href="#" title="Lorem &gt; ipsum">Lorem</a>', '<a href="#" title="Lorem &gt; ipsum">dolor</a> sit' ], $link );
		$this->assertSame( [ '<a id="a" title="Lorem id=5" href="#">Lorem</a>', '<a title="Lorem id=5" href="#">dolor</a> sit' ], $id );
		$this->assertSame( [ '<strong><span style="font-size:12px">Lorem</span></strong>', '<strong><span style="font-size:12px">dolor</span></strong> sit' ], $both );
		$this->assertSame( [ '<em><cite>Lorem</cite></em>', '<cite><em>dolor</em> sit</cite>' ], $this->dropped_class_content( "<div class=\"ipsum\"><em><cite>Lorem\n\ndolor</em> sit</cite></div>" ) );
		$this->assertStringContainsString( '<strong>Lorem</strong><p title="a&gt;b"><strong>ipsum</strong> dolor</p>', $para[0]['innerHTML'] );
	}

	/**
	 * A format with no text before the paragraph moves into the paragraph
	 * with its ID, so links to the ID work.
	 *
	 * @return void
	 */
	public function test_format_right_before_paragraph_keeps_its_id(): void {
		$specs = ( new RawHandler() )->specs( '<div class="ipsum"><a id="lorem" href="#"> <em><p>Lorem</em></a> ipsum</p></div>' );

		$this->assertSame( [ '<a id="lorem" href="#"><em>Lorem</em></a> ipsum' ], array_column( array_column( $specs[0]['innerBlocks'], 'attributes' ), 'content' ) );
	}

	/**
	 * Every inline text element around paragraphs goes into each of them. The
	 * paragraphs in a media element are its fallback, so it stays whole.
	 *
	 * @return void
	 */
	public function test_split_covers_text_elements_and_skips_media(): void {
		foreach ( [ 'font', 'cite', 'label', 'big' ] as $tag ) {
			$content = $this->dropped_class_content( "<div class=\"ipsum\"><em><{$tag}>Lorem\n\ndolor</{$tag}></em></div>" );

			$this->assertSame( [ "<em><{$tag}>Lorem</{$tag}></em>", "<em><{$tag}>dolor</{$tag}></em>" ], $content, $tag );
		}

		$center = ( new RawHandler() )->specs( '<div class="ipsum"><em><center><p>Lorem</p></center></em></div>' )[0]['innerBlocks'];
		$video  = wp_json_encode( ( new RawHandler() )->specs( wpautop( '<div class="ipsum"><video src="a.mp4">Lorem<p>Ipsum</p></video></div>' ) ) );
		$object = wp_json_encode( ( new RawHandler() )->specs( '<object data="a.swf"><param name="b" value="c"><p>Lorem</p></object>' ) );

		$this->assertSame( '<center><p><em>Lorem</em></p></center>', $center[0]['attributes']['content'] );
		$this->assertSame( 1, substr_count( $video, '<video' ) );
		$this->assertStringContainsString( '<param', $object );
	}

	/**
	 * Content that shows no text, such as a no-break space, is no loose text,
	 * so the empty paragraph after it stays.
	 *
	 * @return void
	 */
	public function test_paragraph_end_without_loose_text_keeps_the_empty_paragraph(): void {
		$content = fn( string $html ) => array_map( fn( array $spec ) => str_replace( '&nbsp;', '', wp_strip_all_tags( $spec['attributes']['content'] ?? '' ) ), ( new RawHandler() )->specs( $html ) );

		foreach ( [ '&nbsp;', '<br />', '<span></span>' ] as $blank ) {
			$this->assertSame( [ 'Ipsum', '', 'Dolor' ], $content( '<p>Ipsum</p>' . $blank . '</p><p>Dolor</p>' ), $blank );
			$this->assertSame( [ 'Ipsum', 'Dolor' ], $content( 'Ipsum' . $blank . '</p><p>Dolor</p>' ), $blank );
		}
	}

	/**
	 * Elements without an end tag hold nothing, so the content after them
	 * stays: text after a `<wbr>`, and each source, track, image and fallback
	 * of a media element.
	 *
	 * @return void
	 */
	public function test_content_after_void_elements_stays(): void {
		$picture = '<picture><source srcset="a.webp"><source srcset="b.webp"><img src="a.jpg" alt=""></picture>';
		$video   = '<video controls=""><source src="a.webm"><source src="a.mp4"><track src="a.vtt">Lorem <a href="a.mp4">ipsum</a></video>';
		$audio   = '<audio controls=""><source src="a.ogg"><source src="a.mp3">Lorem</audio>';

		$this->assertSame( '<p>Lorem<wbr>ipsum</p>', trim( $this->raw_blocks( wpautop( 'Lorem<wbr>ipsum' ) )[0]['innerHTML'] ) );
		$this->assertStringContainsString( $picture, $this->raw_blocks( wpautop( $picture ) )[0]['innerHTML'] );
		$this->assertStringContainsString( $audio, $this->raw_blocks( wpautop( $audio ) )[0]['innerHTML'] );

		foreach ( [ $video, str_replace( '<video ', '<video src="b.mp4" ', $video ) ] as $html ) {
			$blocks = $this->raw_blocks( wpautop( $html ) );

			$this->assertSame( [ 'core/html' ], array_column( $blocks, 'blockName' ) );
			$this->assertSame( $html, trim( $blocks[0]['innerHTML'] ) );
		}

		// A fallback image stays in its element, and an image in a `<picture>` becomes an Image block.
		foreach ( [ 'audio', 'canvas', 'object', 'video' ] as $tag ) {
			$fallback = "<{$tag} id=\"a\"><img src=\"a.jpg\" alt=\"\"></{$tag}>";

			$this->assertStringContainsString( $fallback, $this->raw_blocks( '<p>' . $fallback . '</p>' )[0]['innerHTML'] );
		}

		$this->assertSame( [ 'core/image' ], array_column( $this->raw_blocks( '<p>' . $picture . '</p>' ), 'blockName' ) );
		$this->assertSame( [ 'core/image' ], array_column( $this->raw_blocks( '<div>' . $picture . '</div>' ), 'blockName' ) );
		$this->assertStringContainsString( '<a href="#"><img src="a.jpg"', $this->raw_blocks( '<p><a href="#">' . $picture . '</a></p>' )[0]['innerHTML'] );
		$this->assertStringContainsString( $picture, $this->raw_blocks( '<p>Lorem ' . $picture . '</p>' )[0]['innerHTML'] );
	}

	/**
	 * A video with a source URL and no content becomes a Video block. Line
	 * breaks and white space are no content.
	 *
	 * @return void
	 */
	public function test_video_without_content_becomes_a_video_block(): void {
		$names = fn( string $html ) => array_column( $this->raw_blocks( wpautop( $html ) ), 'blockName' );

		$this->assertSame( [ 'core/video' ], $names( "<video src=\"a.mp4\" controls>\n</video>" ) );
		$this->assertSame( [ 'core/html' ], $names( '<video src="a.mp4">Lorem</video>' ) );
		$this->assertSame( [ 'core/html' ], $names( '<video src="a.mp4"><track src="a.vtt"></video>' ) );
		$this->assertSame( [ 'core/html' ], $names( '<video controls></video>' ) );
	}

	/**
	 * An `<object>` or `<embed>` on its own becomes a Custom HTML block with
	 * all its content, also in a `<div>` with a class.
	 *
	 * @return void
	 */
	public function test_object_and_embed_become_custom_html(): void {
		$object = '<object width="425"><param name="movie" value="https://example.com/a"><param name="b" value="c"><embed src="https://example.com/a"></object>';
		$old    = str_replace( [ '"https://example.com/a"><param', '"c">' ], [ '"https://example.com/a"></param><param', '"c"></param>' ], str_replace( '"></object>', '"></embed></object>', $object ) );

		$cases = [
			$object                 => $object,
			$old                    => $object,
			'<embed src="a.swf" />' => '<embed src="a.swf">',
		];

		foreach ( $cases as $html => $expected ) {
			$blocks = $this->raw_blocks( wpautop( $html ) );
			$group  = $this->raw_blocks( wpautop( '<div class="ipsum">' . $html . '</div>' ) );

			$this->assertSame( [ 'core/html' ], array_column( $blocks, 'blockName' ), $html );
			$this->assertSame( $expected, trim( $blocks[0]['innerHTML'] ) );
			$this->assertSame( $expected, trim( $group[0]['innerBlocks'][0]['innerHTML'] ?? '' ) );
		}

		foreach ( [ '<p><strong>' . $object . '</strong></p>', '<h2><embed src="a.swf"></h2>', '<p><embed src="a.swf"><embed src="b.swf"></p>' ] as $html ) {
			foreach ( [ true, false ] as $drop_empty ) {
				$specs = ( new RawHandler( drop_empty: $drop_empty ) )->specs( $html );

				$this->assertStringContainsString( $specs[0]['attributes']['content'] ?? '-', $html );
			}
		}

		$this->assertStringContainsString( '<embed src="a.swf"> Lorem', $this->raw_blocks( '<p><embed src="a.swf"> Lorem</p>' )[0]['innerHTML'] );
	}

	/**
	 * A text format that is open at the end of a paragraph starts again in the
	 * next text, as in browsers, without its ID. A span does not.
	 *
	 * @return void
	 */
	public function test_text_format_goes_on_in_the_next_paragraph(): void {
		$content = fn( string $html ) => array_map( fn( array $spec ) => $spec['attributes']['content'] ?? '', ( new RawHandler() )->specs( wpautop( $html ) ) );
		$quote   = ( new RawHandler() )->specs( wpautop( "<blockquote><em>Lorem\n\nipsum</em> dolor</blockquote>" ) );
		$table   = wp_json_encode( ( new RawHandler() )->specs( '<table><tr><td><strong>Lorem</td><td>ipsum</td></tr></table><p>dolor</p>' ) );

		$this->assertSame( [ '<strong>Lorem</strong>', '<strong>ipsum</strong> dolor' ], $content( "<strong>Lorem\n\nipsum</strong> dolor" ) );
		$this->assertSame( [ '<a id="a" name="a" href="#"><em>Lorem</em></a>', '<a href="#"><em>ipsum</em> dolor</a> sit' ], $content( "<a id=\"a\" name=\"a\" href=\"#\"><em>Lorem\n\nipsum</em> dolor</a> sit" ) );
		$this->assertSame( [ '<b>Lorem</b>', '<b>ipsum</b>', '<b>dolor</b> sit' ], $content( "<b>Lorem\n\n<h3>ipsum</h3>\n\ndolor</b> sit" ) );
		$this->assertSame( [ '<b>Lorem <i>ipsum</i></b><i> dolor</i> sit' ], $content( '<b>Lorem <i>ipsum</b> dolor</i> sit' ) );
		$this->assertSame( [ '<span lang="pt">Lorem</span>', 'ipsum' ], $content( "<span lang=\"pt\">Lorem\n\nipsum</span>" ) );
		$this->assertSame( [ '<em>Lorem</em>', '<em>ipsum</em>' ], array_column( array_column( ( new RawHandler() )->specs( '<p><em>Lorem</p><p></em><em>ipsum</em></p>' ), 'attributes' ), 'content' ) );
		$this->assertSame( [ '<em>Lorem</em>', '<em>ipsum</em> dolor' ], array_column( array_column( $quote[0]['innerBlocks'], 'attributes' ), 'content' ) );
		$this->assertSame( 1, substr_count( $table, '<strong>' ) );

		foreach ( [ 'b', 'i', 'u', 'strong', 'em' ] as $tag ) {
			$expected = [ "<{$tag}>Lorem</{$tag}>", "<{$tag}>ipsum</{$tag}>", "<{$tag}>dolor</{$tag}> sit" ];

			$this->assertSame( $expected, $this->dropped_class_content( "<div class=\"ipsum\"><{$tag}>Lorem\n\nipsum\n\ndolor</{$tag}> sit</div>" ), $tag );

			// The paragraph with only the end of the format takes space on the page, so it stays.
			$this->assertCount( 3, ( new RawHandler() )->specs( wpautop( "<div class=\"ipsum\"><{$tag}>Lorem\n\nipsum\n\n</{$tag}></div>" ) )[0]['innerBlocks'], $tag );
		}
	}

	/**
	 * A text format without an end tag ends with its paragraph, so a mistake
	 * such as `<strong>Lorem<strong>` does not change the content after it.
	 *
	 * @return void
	 */
	public function test_text_format_without_end_tag_ends_with_its_paragraph(): void {
		$specs = ( new RawHandler() )->specs( wpautop( str_repeat( "<strong>Lorem<strong>\n\n", 150 ) . '<a name="a">ipsum' . "\n\n<h2>dolor</h2>\n\nsit" ) );

		$this->assertCount( 153, $specs );
		$this->assertSame( 'dolor', $specs[151]['attributes']['content'] );
		$this->assertSame( 'sit', $specs[152]['attributes']['content'] );

		// The PHP parser drops content that is more than 255 elements deep.
		$deep = ( new RawHandler() )->specs( wpautop( str_repeat( "<strong>Lorem\n\n", 260 ) . str_repeat( "ipsum</strong>\n\n", 260 ) ) );

		$this->assertSame( 260, substr_count( (string) wp_json_encode( $deep ), 'ipsum' ) );
	}

	/**
	 * A text format around several blocks goes only around text: shortcodes,
	 * the More tag, nested lists and SVG images in it stay as they are.
	 *
	 * @return void
	 */
	public function test_text_format_around_blocks_keeps_the_blocks(): void {
		$names   = fn( string $html ) => array_column( $this->raw_blocks( wpautop( $html ) ), 'blockName' );
		$list    = $this->raw_blocks( wpautop( "<strong>Lorem\n<ul>\n<li>ipsum\n<ul>\n<li>dolor</li>\n</ul>\n</li>\n</ul>\n</strong>" ) );
		$list    = array_values( array_filter( $list, fn( array $block ) => 'core/list' === $block['blockName'] ) );
		$caption = wp_json_encode( ( new RawHandler() )->specs( wpautop( "<b>Lorem\n\n<div class=\"a\">\n\n[caption align=\"alignleft\" width=\"300\"]<img src=\"a.jpg\" width=\"300\" height=\"200\" />\n\nipsum[/caption]\n\n</div>\n\ndolor</b>" ) ) );
		$svg     = '<svg viewBox="0 0 1 1"><text>T</text><path d="M0 0h1v1H0z"></path></svg>';

		$this->assertSame( [ 'core/paragraph', 'core/paragraph', 'core/more', 'core/paragraph', 'core/paragraph' ], $names( "<strong>Lorem\n\nipsum\n<!--more-->\ndolor</strong>\n\nsit" ) );
		$this->assertSame( [ 'core/paragraph', 'core/more', 'core/paragraph' ], $names( "<strong>Lorem\n<!--more-->\nipsum</strong>" ) );
		$this->assertSame( [ 'core/paragraph', 'core/shortcode', 'core/buttons', 'core/paragraph' ], $names( "<strong>Lorem\n\n[box type=\"info\"]ipsum <a href=\"#\">dolor</a>[/box]\n\n[button link=\"https://example.com/\"]sit[/button]\n\namet</strong>" ) );
		$this->assertContains( 'core/shortcode', $names( "<i>Lorem\n\n<svg><text>ipsum</text></svg>\n<!--more-->\n[note]\n<table><tr><td>dolor</td></tr></table></i>" ) );
		$this->assertStringContainsString( '<strong> dolor</strong> sit', serialize_blocks( $this->raw_blocks( '<p>[a]Lorem[/a] <strong>ipsum<!--more--> dolor</strong> sit</p>' ) ) );
		$this->assertStringContainsString( '<a href="#"> [icon] ipsum</a>', serialize_blocks( $this->raw_blocks( '<p><a href="#">Lorem<!--more--> [icon] ipsum</a></p>' ) ) );
		$this->assertSame( 'core/list', $list[0]['innerBlocks'][0]['innerBlocks'][0]['blockName'] ?? '' );
		$this->assertStringContainsString( '<strong>ipsum', $list[0]['innerBlocks'][0]['innerHTML'] );
		$this->assertStringNotContainsString( '<b>ipsum', $caption );
		$this->assertStringContainsString( str_replace( 'viewBox', 'viewbox', $svg ), str_replace( 'viewBox', 'viewbox', serialize_blocks( $this->raw_blocks( wpautop( "<b>Lorem\n\n{$svg}\n\nipsum</b>" ) ) ) ) );
	}

	/**
	 * Returns the content of the paragraphs in the innermost `<div>` of
	 * classic content, converted with a map that drops the class `lorem`.
	 *
	 * @param string $html Classic content.
	 * @return string[]
	 */
	private function dropped_class_content( string $html ): array {
		$specs = ( new RawHandler( classes: new Classes( [ 'lorem' => '' ] ) ) )->specs( wpautop( $html ) );

		while ( 'core/group' === $specs[0]['name'] ) {
			$specs = $specs[0]['innerBlocks'];
		}

		return array_map( fn( array $spec ) => str_replace( "\n", '', $spec['attributes']['content'] ?? '' ), $specs );
	}

	/**
	 * The characters `<` and `>` in an attribute stay encoded, so the content
	 * filters of WordPress read the whole tag.
	 *
	 * @return void
	 */
	public function test_angle_brackets_in_attributes_stay_encoded(): void {
		$html = '<p>Lorem <span title="&gt; ipsum &lt;b&gt; &quot;dolor&quot; &amp; sit">amet</span> elit</p>';

		foreach ( [ $this->markup( $html ), $this->markup( '<div>' . $html . '</div>' ) ] as $markup ) {
			$this->assertStringContainsString( '<span title="&gt; ipsum &lt;b&gt; &quot;dolor&quot; &amp; sit">amet</span>', $markup );
			$this->assertStringContainsString( ' &amp; sit">amet</span>', wptexturize( $markup ) );
		}
	}
}
