<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Rules\Button;
use WP_UnitTestCase;

/**
 * Tests the button, code and post title rules.
 */
class ButtonCodePostTitleRuleTest extends WP_UnitTestCase {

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
	 * Returns the block markup for Divi content.
	 *
	 * @param string $content Divi content.
	 * @return string
	 */
	private function markup( string $content ): string {
		$converter = Converter::create();

		return $converter->serializer()->serialize( $converter->convert_content( $content ) );
	}

	/**
	 * Returns the names of the blocks in a list of specs.
	 *
	 * @param array[] $specs Block specs.
	 * @return string[]
	 */
	private function names( array $specs ): array {
		return array_map( fn( $spec ) => $spec['name'], $specs );
	}

	/**
	 * Returns the first block of a name in a tree of specs.
	 *
	 * @param array[] $specs Block specs.
	 * @param string  $name  Block name.
	 * @return array|null
	 */
	private function find_block( array $specs, string $name ): ?array {
		foreach ( $specs as $spec ) {
			if ( $name === $spec['name'] ) {
				return $spec;
			}

			$found = $this->find_block( $spec['innerBlocks'] ?? [], $name );

			if ( null !== $found ) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * A button converts to a Buttons block with one Button that has the
	 * escaped text and the URL.
	 *
	 * @return void
	 */
	public function test_button_has_text_and_url(): void {
		$specs = $this->specs( '[et_pb_button button_text="Lorem &amp; ipsum" button_url="https://example.com/lorem?a=1&b=2"][/et_pb_button]' );

		$this->assertSame( 'core/buttons', $specs[0]['name'] );
		$this->assertSame( [ 'core/button' ], $this->names( $specs[0]['innerBlocks'] ) );

		$button = $specs[0]['innerBlocks'][0]['attributes'];

		$this->assertSame( 'https://example.com/lorem?a=1&b=2', $button['url'] );
		$this->assertStringContainsString( 'Lorem', $button['text'] );
		$this->assertArrayNotHasKey( 'linkTarget', $button );
		$this->assertArrayNotHasKey( 'rel', $button );
	}

	/**
	 * The saved button markup holds the link with the text and URL.
	 *
	 * @return void
	 */
	public function test_button_markup_holds_link(): void {
		$markup = $this->markup( '[et_pb_button button_text="Lorem ipsum" button_url="https://example.com/lorem"][/et_pb_button]' );

		$this->assertStringContainsString( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com/lorem">Lorem ipsum</a></div>', $markup );
	}

	/**
	 * The new window setting sets the target and rel of the button.
	 *
	 * @return void
	 */
	public function test_button_new_window_sets_target_and_rel(): void {
		$specs = $this->specs( '[et_pb_button button_text="Lorem" button_url="https://example.com/" url_new_window="on"][/et_pb_button]' );

		$button = $specs[0]['innerBlocks'][0]['attributes'];

		$this->assertSame( '_blank', $button['linkTarget'] );
		$this->assertSame( 'noopener', $button['rel'] );

		$markup = $this->markup( '[et_pb_button button_text="Lorem" button_url="https://example.com/" url_new_window="on"][/et_pb_button]' );

		$this->assertStringContainsString( 'href="https://example.com/" target="_blank" rel="noopener">Lorem</a>', $markup );
	}

	/**
	 * A button without text converts to nothing.
	 *
	 * @return void
	 */
	public function test_button_without_text_converts_to_nothing(): void {
		$this->assertSame( [], $this->specs( '[et_pb_button button_url="https://example.com/"][/et_pb_button]' ) );
	}

	/**
	 * The alignment sets the flex justification, and a different tablet or
	 * phone alignment adds a viewport override.
	 *
	 * @return void
	 */
	public function test_button_alignment_sets_justification(): void {
		$none  = $this->specs( '[et_pb_button button_text="Lorem"][/et_pb_button]' );
		$right = $this->specs( '[et_pb_button button_text="Lorem" button_alignment="right"][/et_pb_button]' );
		$mixed = $this->specs( '[et_pb_button button_text="Lorem" button_alignment="left" button_alignment_last_edited="on|tablet" button_alignment_tablet="center" button_alignment_phone="left"][/et_pb_button]' );

		$this->assertSame( [ 'type' => 'flex' ], $none[0]['attributes']['layout'] );
		$this->assertSame( 'right', $right[0]['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'left', $mixed[0]['attributes']['layout']['justifyContent'] );
		$this->assertSame( 'center', $mixed[0]['attributes']['style']['@tablet']['layout']['justifyContent'] );
		$this->assertArrayNotHasKey( '@mobile', $mixed[0]['attributes']['style'] );
	}

	/**
	 * Button styles apply only when custom button styles are on.
	 *
	 * @return void
	 */
	public function test_button_styles_need_custom_button(): void {
		$off = $this->specs( '[et_pb_button button_text="Lorem" button_bg_color="#112233" button_text_color="#445566"][/et_pb_button]' );
		$on  = $this->specs( '[et_pb_button button_text="Lorem" custom_button="on" button_bg_color="#112233" button_text_color="#445566"][/et_pb_button]' );

		$this->assertArrayNotHasKey( 'color', $off[0]['innerBlocks'][0]['attributes']['style'] ?? [] );
		$this->assertArrayHasKey( 'color', $on[0]['innerBlocks'][0]['attributes']['style'] );
	}

	/**
	 * The button padding comes from `custom_padding`, as in Divi.
	 * `button_custom_padding` has no effect on the button module, and the
	 * coverage report lists it as `ignored-meta`.
	 *
	 * @return void
	 */
	public function test_button_padding_ignores_button_custom_padding(): void {
		$only_button = $this->specs( '[et_pb_button button_text="Lorem" custom_button="on" button_custom_padding="12px|28px|12px|28px|true|true"][/et_pb_button]' );
		$both        = $this->specs( '[et_pb_button button_text="Lorem" custom_button="on" custom_padding="10px|20px|10px|20px|true|true" button_custom_padding="12px|28px|12px|28px|true|true"][/et_pb_button]' );

		$this->assertArrayNotHasKey( 'spacing', $only_button[0]['innerBlocks'][0]['attributes']['style'] ?? [] );
		$this->assertSame(
			[
				'top'    => '10px',
				'right'  => '20px',
				'bottom' => '10px',
				'left'   => '20px',
			],
			$both[0]['innerBlocks'][0]['attributes']['style']['spacing']['padding']
		);

		$declared = ( new Button() )->coverage( 'et_pb_button' )['et_pb_button'];

		$this->assertSame( Declaration::IGNORED_META, $declared->status( 'button_custom_padding', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $declared->status( 'button_custom_padding', 'phone' )['status'] );
		$this->assertSame( Declaration::HANDLED, $declared->status( 'custom_padding', 'desktop' )['status'] );
	}

	/**
	 * HTML in a code module converts to a Custom HTML block with the code
	 * as it is.
	 *
	 * @return void
	 */
	public function test_code_html_becomes_html_block(): void {
		$code  = '<div class="lorem"><script>console.log("ipsum");</script></div>';
		$specs = $this->specs( '[et_pb_code]' . $code . '[/et_pb_code]' );

		$this->assertSame( 'core/html', $specs[0]['name'] );
		$this->assertSame( $code, $specs[0]['attributes']['content'] );
		$this->assertSame( '<!-- wp:html -->' . "\n" . $code . "\n" . '<!-- /wp:html -->', trim( $this->markup( '[et_pb_code]' . $code . '[/et_pb_code]' ) ) );
	}

	/**
	 * The quotes in the text of the code are escaped, so wptexturize keeps
	 * them straight. Quotes in tags, shortcodes and scripts stay.
	 *
	 * @return void
	 */
	public function test_code_text_quotes_stay_straight(): void {
		$code    = '<a href="#lorem" title=\'ipsum\'>Lorem "ipsum" it\'s</a>[dolor id="1"]<script>var a = "b";</script><!-- "c" -->';
		$escaped = '<a href="#lorem" title=\'ipsum\'>Lorem &quot;ipsum&quot; it&#039;s</a>[dolor id="1"]<script>var a = "b";</script><!-- "c" -->';
		$specs   = $this->specs( '[et_pb_code]' . $code . '[/et_pb_code]' );

		$this->assertSame( $escaped, $specs[0]['attributes']['content'] );
		$this->assertSame( 'Lorem &quot;ipsum&quot; it&#039;s', wptexturize( 'Lorem &quot;ipsum&quot; it&#039;s' ) );
	}

	/**
	 * The content of a registered shortcode that wptexturize skips keeps its
	 * quotes. Without the shortcode, its content is text like any other.
	 *
	 * @return void
	 */
	public function test_code_keeps_quotes_in_skipped_shortcodes(): void {
		$code = '<p>"Lorem"</p>[code lang="js"]var a = "b";[/code]';

		add_shortcode( 'code', '__return_empty_string' );

		$kept = $this->specs( '[et_pb_code]' . $code . '[/et_pb_code]' );

		remove_shortcode( 'code' );

		$escaped = $this->specs( '[et_pb_code]' . $code . '[/et_pb_code]' );

		$this->assertSame( '<p>&quot;Lorem&quot;</p>[code lang="js"]var a = "b";[/code]', $kept[0]['attributes']['content'] );
		$this->assertSame( '<p>&quot;Lorem&quot;</p>[code lang="js"]var a = &quot;b&quot;;[/code]', $escaped[0]['attributes']['content'] );
	}

	/**
	 * The code is trimmed, and a full-width code module converts the same way.
	 *
	 * @return void
	 */
	public function test_code_is_trimmed_and_fullwidth_converts(): void {
		$specs = $this->specs( '[et_pb_fullwidth_code]  <p>Lorem</p>  [/et_pb_fullwidth_code]' );

		$this->assertSame( 'core/html', $specs[0]['name'] );
		$this->assertSame( '<p>Lorem</p>', $specs[0]['attributes']['content'] );
	}

	/**
	 * A single shortcode converts to a Shortcode block in a Group.
	 *
	 * @return void
	 */
	public function test_code_single_shortcode_becomes_shortcode_block(): void {
		$specs = $this->specs( '[et_pb_code][lorem id="1"]ipsum[/lorem][/et_pb_code]' );

		$this->assertSame( [ 'core/group' ], $this->names( $specs ) );
		$this->assertSame( [ 'type' => 'default' ], $specs[0]['attributes']['layout'] );
		$this->assertSame( [ 'core/shortcode' ], $this->names( $specs[0]['innerBlocks'] ) );
		$this->assertSame( '[lorem id="1"]ipsum[/lorem]', $specs[0]['innerBlocks'][0]['attributes']['text'] );
		$this->assertStringContainsString( '<!-- wp:shortcode -->' . "\n" . '[lorem id="1"]ipsum[/lorem]' . "\n" . '<!-- /wp:shortcode -->', $this->markup( '[et_pb_code][lorem id="1"]ipsum[/lorem][/et_pb_code]' ) );
	}

	/**
	 * A shortcode that prints nothing still leaves the code module's Group
	 * after the module before it, so that module is not the last child of
	 * its column and keeps the space below it.
	 *
	 * @return void
	 */
	public function test_code_shortcode_that_prints_nothing_keeps_an_element(): void {
		add_shortcode( 'lorem_empty', '__return_empty_string' );

		$markup = $this->markup( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_post_title meta="off" featured_image="off" custom_margin="20px||||false|false"][/et_pb_post_title][et_pb_code][lorem_empty id="1"][/et_pb_code][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$html   = (string) apply_filters( 'the_content', $markup );

		remove_shortcode( 'lorem_empty' );

		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR );

		$kids = [];

		foreach ( ( new \DOMXPath( $document ) )->query( '//div[contains(@style, "margin-top:20px")]/../*' ) as $child ) {
			$kids[] = $child instanceof \DOMElement ? $child->getAttribute( 'class' ) : '';
		}

		$this->assertCount( 2, $kids );
		$this->assertStringContainsString( 'wp-block-group', $kids[1] );
	}

	/**
	 * A code module that has its own Group, such as for a module class,
	 * holds the Shortcode block in that Group only.
	 *
	 * @return void
	 */
	public function test_code_shortcode_with_module_class_has_one_group(): void {
		$specs = $this->specs( '[et_pb_code module_class="lorem-code"][ipsum][/et_pb_code]' );

		$this->assertSame( [ 'core/group' ], $this->names( $specs ) );
		$this->assertSame( 'lorem-code', $specs[0]['attributes']['className'] );
		$this->assertSame( [ 'core/shortcode' ], $this->names( $specs[0]['innerBlocks'] ) );
	}

	/**
	 * A shortcode with other text around it stays HTML.
	 *
	 * @return void
	 */
	public function test_code_shortcode_with_text_stays_html(): void {
		$specs = $this->specs( '[et_pb_code]<p>Lorem</p>[ipsum][/et_pb_code]' );

		$this->assertSame( 'core/html', $specs[0]['name'] );
	}

	/**
	 * An empty code module converts to an empty Group, as Divi prints its
	 * element too.
	 *
	 * @return void
	 */
	public function test_empty_code_becomes_empty_group(): void {
		$specs = $this->specs( '[et_pb_code]   [/et_pb_code]' );

		$this->assertSame( [ 'core/group' ], $this->names( $specs ) );
		$this->assertSame( [ 'type' => 'default' ], $specs[0]['attributes']['layout'] );
		$this->assertSame( [], $specs[0]['innerBlocks'] );
	}

	/**
	 * An empty code module with a module class keeps the class on its
	 * empty Group.
	 *
	 * @return void
	 */
	public function test_empty_code_with_module_class_keeps_class(): void {
		$specs = $this->specs( '[et_pb_code module_class="lorem-code"][/et_pb_code]' );

		$this->assertSame( [ 'core/group' ], $this->names( $specs ) );
		$this->assertSame( 'lorem-code', $specs[0]['attributes']['className'] );
		$this->assertSame( [], $specs[0]['innerBlocks'] );
	}

	/**
	 * An empty code module leaves an element after the module before it, so
	 * that module is not the last child of its column and keeps the space
	 * below it.
	 *
	 * @return void
	 */
	public function test_empty_code_keeps_an_element(): void {
		$markup = $this->markup( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_post_title meta="off" featured_image="off" custom_margin="20px||||false|false"][/et_pb_post_title][et_pb_code] [/et_pb_code][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$html   = (string) apply_filters( 'the_content', $markup );

		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR );

		$kids = [];

		foreach ( ( new \DOMXPath( $document ) )->query( '//div[contains(@style, "margin-top:20px")]/../*' ) as $child ) {
			$kids[] = $child instanceof \DOMElement ? $child->getAttribute( 'class' ) : '';
		}

		$this->assertCount( 2, $kids );
		$this->assertStringContainsString( 'wp-block-group', $kids[1] );
	}

	/**
	 * A code module with a module class is wrapped in a Group with the class.
	 *
	 * @return void
	 */
	public function test_code_with_module_class_is_wrapped(): void {
		$specs = $this->specs( '[et_pb_code module_class="lorem-code"]<p>Ipsum</p>[/et_pb_code]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'lorem-code', $specs[0]['attributes']['className'] );
		$this->assertSame( [ 'core/html' ], $this->names( $specs[0]['innerBlocks'] ) );
	}

	/**
	 * A post title module shows the title, the meta line and the featured
	 * image below by default. The meta line holds Divi's texts: "by" before
	 * the author, a "|" between the items, the date in Divi's date format and
	 * the comments texts for the theme kit. The categories and the comments
	 * count hold their own separator.
	 *
	 * @return void
	 */
	public function test_post_title_defaults(): void {
		$specs = $this->specs( '[et_pb_post_title][/et_pb_post_title]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( [ 'core/post-title', 'core/group', 'core/post-featured-image' ], $this->names( $specs[0]['innerBlocks'] ) );
		$this->assertSame( 1, $specs[0]['innerBlocks'][0]['attributes']['level'] );

		$meta = array_map( fn( $spec ) => 'core/html' === $spec['name'] ? $spec['attributes']['content'] : $spec['name'], $specs[0]['innerBlocks'][1]['innerBlocks'] );

		$this->assertSame( [ 'by', 'core/post-author-name', '|', 'core/post-date', 'core/post-terms', 'core/post-comments-count' ], $meta );
		$this->assertSame( 'is-divi-post-meta', $specs[0]['innerBlocks'][1]['attributes']['className'] );
		$this->assertSame( 'M j, Y', $specs[0]['innerBlocks'][1]['innerBlocks'][3]['attributes']['format'] );
		$this->assertSame( 'category', $specs[0]['innerBlocks'][1]['innerBlocks'][4]['attributes']['term'] );
		$this->assertSame( '| ', $specs[0]['innerBlocks'][1]['innerBlocks'][4]['attributes']['prefix'] );
		$this->assertSame(
			[
				'zero'   => '0 comments',
				'one'    => '1 comment',
				'more'   => '%s comments',
				'link'   => true,
				'prefix' => '|',
			],
			$specs[0]['innerBlocks'][1]['innerBlocks'][5]['attributes']['metadata']['diviComments']
		);
		$this->assertSame( 'd/m/Y', $this->specs( '[et_pb_post_title date_format="d/m/Y"][/et_pb_post_title]' )[0]['innerBlocks'][1]['innerBlocks'][3]['attributes']['format'] );
	}

	/**
	 * The meta group and its links get Divi's meta color #666 on the default
	 * light background. A light text color (dark background) or a meta text
	 * color of the module gets no color.
	 *
	 * @return void
	 */
	public function test_post_title_meta_color(): void {
		$color = Converter::create()->presets->color( '#666666' );
		$meta  = fn( string $attrs ) => $this->specs( '[et_pb_post_title ' . $attrs . '][/et_pb_post_title]' )[0]['innerBlocks'][1]['attributes']['style'] ?? [];

		$default = $meta( '' );

		$this->assertSame( $color, $default['color']['text'] );
		$this->assertSame( $color, $default['elements']['link']['color']['text'] );
		$this->assertSame( $color, $meta( 'text_color="dark"' )['color']['text'] );
		$this->assertArrayNotHasKey( 'color', $meta( 'text_color="light"' ) );
		$this->assertArrayNotHasKey( 'elements', $meta( 'text_color="light"' ) );
		$this->assertArrayNotHasKey( 'color', $meta( 'meta_text_color="#123456"' ) );
	}

	/**
	 * The title has the kit class for Divi's 26px and 18px. When the Divi
	 * site changes the heading size, the title gets that size at every
	 * width, unless the module sets a title size or the title is in a
	 * narrow column. The tablet and phone heading sizes do not reach the
	 * title.
	 *
	 * @return void
	 */
	public function test_post_title_size(): void {
		$title   = fn( string $attrs = '' ) => $this->specs( '[et_pb_post_title ' . $attrs . '][/et_pb_post_title]' )[0]['innerBlocks'][0]['attributes'];
		$presets = Converter::create()->presets;

		$this->assertSame( 'is-divi-post-title', $title()['className'] );
		$this->assertArrayNotHasKey( 'fontSize', $title()['style']['typography'] );

		update_option( 'et_divi', [ 'tablet_header_font_size' => '20' ] );

		$this->assertArrayNotHasKey( 'fontSize', $title()['style']['typography'] );

		update_option(
			'et_divi',
			[
				'body_header_size'        => '24',
				'tablet_header_font_size' => '20',
				'phone_header_font_size'  => '18',
			]
		);

		$this->assertSame( $presets->font_size( '24px' ), $title()['style']['typography']['fontSize'] );
		$this->assertArrayNotHasKey( '@tablet', $title()['style'] );
		$this->assertArrayNotHasKey( '@mobile', $title()['style'] );
		$this->assertSame( $presets->font_size( '40px' ), $title( 'title_font_size="40px"' )['style']['typography']['fontSize'] );

		$in_column = fn( string $type, string $other ) => $this->specs( '[et_pb_section][et_pb_row][et_pb_column type="' . $type . '"][et_pb_post_title][/et_pb_post_title][/et_pb_column][et_pb_column type="' . $other . '"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$found     = fn( array $specs ) => $this->find_block( $specs, 'core/post-title' )['attributes']['style']['typography'];

		$this->assertArrayNotHasKey( 'fontSize', $found( $in_column( '1_3', '2_3' ) ) );
		$this->assertArrayNotHasKey( 'fontSize', $found( $in_column( '1_4', '3_4' ) ) );
		$this->assertSame( $presets->font_size( '24px' ), $found( $in_column( '1_2', '1_2' ) )['fontSize'] );
	}

	/**
	 * The meta setting off removes the whole meta group.
	 *
	 * @return void
	 */
	public function test_post_title_meta_off_removes_meta_group(): void {
		$specs = $this->specs( '[et_pb_post_title meta="off"][/et_pb_post_title]' );

		$this->assertSame( [ 'core/post-title', 'core/post-featured-image' ], $this->names( $specs[0]['innerBlocks'] ) );
	}

	/**
	 * Each meta item has its own toggle, and the group is dropped when all
	 * items are off.
	 *
	 * @return void
	 */
	public function test_post_title_meta_items_toggle(): void {
		$some = $this->specs( '[et_pb_post_title author="off" categories="off"][/et_pb_post_title]' );
		$none = $this->specs( '[et_pb_post_title author="off" date="off" categories="off" comments="off"][/et_pb_post_title]' );

		$meta = array_map( fn( $spec ) => 'core/html' === $spec['name'] ? $spec['attributes']['content'] : $spec['name'], $some[0]['innerBlocks'][1]['innerBlocks'] );

		$this->assertSame( [ 'core/post-date', 'core/post-comments-count' ], $meta );
		$this->assertSame( [ 'core/post-title', 'core/post-featured-image' ], $this->names( $none[0]['innerBlocks'] ) );
	}

	/**
	 * When only the categories come before the comments count, the count
	 * names their taxonomy, so its separator can hide with them. After an
	 * item that always prints, the separator does not depend on them.
	 *
	 * @return void
	 */
	public function test_post_title_comments_separator_follows_the_categories(): void {
		$texts = function ( string $attrs ): array {
			$blocks = $this->specs( '[et_pb_post_title ' . $attrs . '][/et_pb_post_title]' )[0]['innerBlocks'][1]['innerBlocks'];

			return end( $blocks )['attributes']['metadata']['diviComments'];
		};

		$first = $texts( 'author="off" date="off"' );

		$this->assertSame( '|', $first['prefix'] );
		$this->assertSame( 'category', $first['prefixTaxonomy'] );
		$this->assertArrayNotHasKey( 'prefixTaxonomy', $texts( 'author="off"' ) );
		$this->assertArrayNotHasKey( 'prefixTaxonomy', $texts( 'author="off" categories="off"' ) );
		$this->assertArrayNotHasKey( 'prefix', $texts( 'author="off" date="off" categories="off"' ) );
	}

	/**
	 * The title and featured image toggles remove their blocks, and the
	 * placement sets where the image goes.
	 *
	 * @return void
	 */
	public function test_post_title_toggles_and_image_placement(): void {
		$no_title = $this->specs( '[et_pb_post_title title="off" featured_image="off"][/et_pb_post_title]' );
		$above    = $this->specs( '[et_pb_post_title featured_placement="above"][/et_pb_post_title]' );

		$this->assertSame( [ 'core/group' ], $this->names( $no_title[0]['innerBlocks'] ) );
		$this->assertSame( [ 'core/post-featured-image', 'core/post-title', 'core/group' ], $this->names( $above[0]['innerBlocks'] ) );
	}

	/**
	 * The text alignment reaches the title and the meta group.
	 *
	 * @return void
	 */
	public function test_post_title_alignment_reaches_title_and_meta(): void {
		$specs = $this->specs( '[et_pb_post_title text_orientation="center" title_all_caps="on"][/et_pb_post_title]' );

		$title = $specs[0]['innerBlocks'][0]['attributes']['style']['typography'];

		$this->assertSame( 'center', $title['textAlign'] );
		$this->assertSame( 'uppercase', $title['textTransform'] );
		$this->assertSame( 'is-divi-post-meta has-text-align-center', $specs[0]['innerBlocks'][1]['attributes']['className'] );
		$this->assertSame( 'is-divi-post-meta', $this->specs( '[et_pb_post_title][/et_pb_post_title]' )[0]['innerBlocks'][1]['attributes']['className'] );
	}

	/**
	 * The saved markup holds the post blocks in order.
	 *
	 * @return void
	 */
	public function test_post_title_markup_holds_post_blocks(): void {
		$markup = $this->markup( '[et_pb_post_title][/et_pb_post_title]' );

		$this->assertStringContainsString( '<!-- wp:post-title {"level":1,"style":{"typography":{"textAlign":"left"}},"className":"is-divi-post-title"} /-->', $markup );
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"category","prefix":"| "} /-->', $markup );
		$this->assertLessThan( strpos( $markup, '<!-- wp:post-featured-image /-->' ), strpos( $markup, '<!-- wp:post-title ' ) );
	}

	/**
	 * The title takes the level of the module. Divi sizes only an h1 title in
	 * this module, so a title of another level has the theme's size.
	 *
	 * @return void
	 */
	public function test_post_title_level(): void {
		update_option( 'et_divi', [ 'body_header_size' => '24' ] );

		$title = fn( string $attrs ) => $this->specs( '[et_pb_post_title ' . $attrs . '][/et_pb_post_title]' )[0]['innerBlocks'][0]['attributes'];
		$h2    = $title( 'title_level="h2"' );

		$this->assertSame( 2, $h2['level'] );
		$this->assertArrayNotHasKey( 'className', $h2 );
		$this->assertArrayNotHasKey( 'fontSize', $h2['style']['typography'] );
		$this->assertSame( 1, $title( 'title_level="h1"' )['level'] );
		$this->assertSame( 'is-divi-post-title', $title( 'title_level="h1"' )['className'] );
	}

	/**
	 * A custom button with a background and no text color has Divi's link
	 * color as its text color on a light layout: the link color option, else
	 * the accent color, else Divi's default. The underline of the button
	 * font carries over.
	 *
	 * @return void
	 */
	public function test_button_with_background_keeps_a_visible_text_color(): void {
		update_option( 'et_divi', [ 'accent_color' => '#112233' ] );

		$presets = Converter::create()->presets;
		$style   = fn( string $attrs ) => $this->find_block( $this->specs( '[et_pb_button button_text="Lorem" button_url="#" ' . $attrs . '][/et_pb_button]' ), 'core/button' )['attributes']['style'] ?? [];

		$white = $style( 'custom_button="on" button_bg_color="#ffffff" button_font="|||on|on||||"' );

		$this->assertSame( $presets->color( '#112233' ), $white['color']['text'] );
		$this->assertSame( 'underline', $white['typography']['textDecoration'] );
		$this->assertSame( $presets->color( '#445566' ), $style( 'custom_button="on" button_bg_color="#ffffff" button_text_color="#445566"' )['color']['text'] );
		$this->assertArrayNotHasKey( 'text', $style( 'custom_button="on" button_bg_color="#ffffff" background_layout="dark"' )['color'] );
		$this->assertArrayNotHasKey( 'color', $style( 'custom_button="on" button_border_width="1px"' ) );
		$this->assertSame( [], $style( 'button_bg_color="#ffffff"' ) );

		$cta = fn() => $this->find_block( $this->specs( '[et_pb_cta title="Lorem" button_text="Lorem" button_url="#" background_layout="light" custom_button="on" button_bg_color="#ffffff"][/et_pb_cta]' ), 'core/button' )['attributes']['style']['color']['text'];

		update_option(
			'et_divi',
			[
				'accent_color' => '#112233',
				'link_color'   => '#000000',
			]
		);

		$this->assertSame( $presets->color( '#000000' ), $style( 'custom_button="on" button_bg_color="#ffffff"' )['color']['text'] );
		$this->assertSame( $presets->color( '#112233' ), $cta() );

		update_option(
			'et_divi',
			[
				'accent_color'           => '#112233',
				'link_color'             => '#000000',
				'all_buttons_text_color' => '#778899',
			]
		);

		$this->assertSame( $presets->color( '#778899' ), $style( 'custom_button="on" button_bg_color="#ffffff"' )['color']['text'] );
		$this->assertSame( $presets->color( '#778899' ), $cta() );

		delete_option( 'et_divi' );

		$this->assertSame( $presets->color( '#2ea3f2' ), $style( 'custom_button="on" button_bg_color="#ffffff"' )['color']['text'] );
		$this->assertSame( $presets->color( '#2ea3f2' ), $cta() );
	}

	/**
	 * A button whose icon always shows has Divi's padding for the icon, on
	 * each side without a padding of its own.
	 *
	 * @return void
	 */
	public function test_button_with_visible_icon_keeps_the_icon_padding(): void {
		$padding = fn( string $attrs ) => $this->find_block( $this->specs( '[et_pb_button button_text="Lorem" button_url="#" custom_button="on" ' . $attrs . '][/et_pb_button]' ), 'core/button' )['attributes']['style']['spacing']['padding'] ?? [];

		$left  = $padding( 'button_on_hover="off" button_icon_placement="left"' );
		$right = $padding( 'button_on_hover="off"' );
		$own   = $padding( 'button_on_hover="off" custom_padding="||5px|40px|false|false"' );

		$this->assertSame( [ '2em', '0.7em' ], [ $left['left'], $left['right'] ] );
		$this->assertSame( [ '0.7em', '2em' ], [ $right['left'], $right['right'] ] );
		$this->assertSame( [ '40px', '2em', '5px' ], [ $own['left'], $own['right'], $own['bottom'] ] );
		$this->assertSame( [], $padding( 'button_icon_placement="left"' ) );
		$this->assertSame( [], $padding( 'button_on_hover="off" button_use_icon="off"' ) );
	}
}
