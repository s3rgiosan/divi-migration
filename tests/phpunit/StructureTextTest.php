<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Parser;
use WP_UnitTestCase;

/**
 * Tests that text and shortcodes outside any module in a section, row or
 * column keep their place, as Divi prints them there.
 */
class StructureTextTest extends WP_UnitTestCase {

	/**
	 * The parser records the text of every node by the index of the child
	 * that follows it.
	 *
	 * @return void
	 */
	public function test_parser_records_nested_segments(): void {
		$root   = ( new Parser() )->parse( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Lorem [et_pb_text]Alpha[/et_pb_text] Ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' );
		$column = $root->children[0]->children[0]->children[0];

		$this->assertSame(
			[
				0 => 'Lorem ',
				1 => ' Ipsum',
			],
			$column->segments
		);
		$this->assertSame( [ 0 => 'Alpha' ], $column->children[0]->segments );
	}

	/**
	 * A shortcode alone in a column becomes a Shortcode block in that column.
	 *
	 * @return void
	 */
	public function test_lone_shortcode_in_column_becomes_shortcode_block(): void {
		$blocks  = $this->blocks( "[et_pb_section][et_pb_row][et_pb_column type=\"1_2\"]\n[lorem_archive post_type=\"post\" count=\"3\"]\n[/et_pb_column][et_pb_column type=\"1_2\"][et_pb_text]Ipsum[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]" );
		$columns = $this->named( $blocks[0]['innerBlocks'] )[0];
		$column  = $this->named( $columns['innerBlocks'] )[0];

		$this->assertSame( 'core/columns', $columns['blockName'] );
		$this->assertSame( [ 'core/shortcode' ], $this->names( $column['innerBlocks'] ) );
		$this->assertSame( '[lorem_archive post_type="post" count="3"]', trim( $this->named( $column['innerBlocks'] )[0]['innerHTML'] ) );
	}

	/**
	 * A map entry in `shortcodes` replaces a shortcode alone in a column.
	 *
	 * @return void
	 */
	public function test_map_replaces_lone_shortcode_in_column(): void {
		$map = Map::from_array( [ 'shortcodes' => [ 'lorem_archive' => [ 'markup' => '<!-- wp:paragraph --><p>Replaced</p><!-- /wp:paragraph -->' ] ] ] );

		$this->assertInstanceOf( Map::class, $map );

		$markup = $this->markup( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][lorem_archive count="3"][/et_pb_column][/et_pb_row][/et_pb_section]', Converter::create( $map ) );

		$this->assertStringContainsString( '<p>Replaced</p>', $markup );
		$this->assertStringNotContainsString( 'lorem_archive', $markup );
	}

	/**
	 * Text with a shortcode in a column becomes raw HTML in that column.
	 *
	 * @return void
	 */
	public function test_text_with_shortcode_in_column_is_kept(): void {
		$blocks = $this->blocks( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Lorem ipsum [lorem_archive count="3"][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$row    = $this->named( $blocks[0]['innerBlocks'] )[0];
		$inner  = $this->named( $row['innerBlocks'] );

		$this->assertSame( [ 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum [lorem_archive count="3"]', $inner[0]['innerHTML'] );
	}

	/**
	 * Text in a column keeps its order with the column's modules.
	 *
	 * @return void
	 */
	public function test_column_text_keeps_order_with_modules(): void {
		$markup = $this->markup( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][lorem_archive count="2"][et_pb_text]Beta[/et_pb_text] Gamma[/et_pb_column][/et_pb_row][/et_pb_section]' );

		$positions = [
			strpos( $markup, 'Alpha' ),
			strpos( $markup, '<!-- wp:shortcode -->' ),
			strpos( $markup, 'Beta' ),
			strpos( $markup, 'Gamma' ),
		];

		$this->assertNotContains( false, $positions, 'Every piece of content is converted.' );

		$sorted = $positions;
		sort( $sorted );

		$this->assertSame( $sorted, $positions );
	}

	/**
	 * White space, empty paragraphs and line breaks between modules produce
	 * no block, in a section, a row or a column.
	 *
	 * @return void
	 */
	public function test_blank_text_between_modules_is_skipped(): void {
		$blank   = "\n <p></p> <br />\n";
		$with    = Converter::create()->convert_content( "[et_pb_section]{$blank}[et_pb_row]{$blank}[et_pb_column type=\"1_2\"]{$blank}[et_pb_text]Alpha[/et_pb_text]{$blank}[et_pb_text]Beta[/et_pb_text]{$blank}[/et_pb_column]{$blank}[et_pb_column type=\"1_2\"][/et_pb_column]{$blank}[/et_pb_row]{$blank}[/et_pb_section]" );
		$without = Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][et_pb_text]Beta[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertSame( wp_json_encode( $without ), wp_json_encode( $with ) );
	}

	/**
	 * Text in a section outside its rows keeps its place among the rows.
	 *
	 * @return void
	 */
	public function test_section_text_keeps_its_place(): void {
		$blocks = $this->blocks( '[et_pb_section][lorem_archive count="1"][et_pb_row][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][/et_pb_row]Dolor sit[/et_pb_section]' );
		$inner  = $this->named( $blocks[0]['innerBlocks'] );

		$this->assertSame( [ 'core/shortcode', 'core/group', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertStringContainsString( 'Alpha', serialize_block( $inner[1] ) );
		$this->assertStringContainsString( 'Dolor sit', $inner[2]['innerHTML'] );
	}

	/**
	 * Text in a row with one column stays in the row's Group, before and
	 * after the column's blocks.
	 *
	 * @return void
	 */
	public function test_text_in_one_column_row_stays_in_the_row(): void {
		$blocks = $this->blocks( '[et_pb_section][et_pb_row][lorem_archive count="1"][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][/et_pb_column]Dolor sit[/et_pb_row][/et_pb_section]' );
		$row    = $this->named( $blocks[0]['innerBlocks'] )[0];

		$this->assertSame( [ 'core/shortcode', 'core/group', 'core/paragraph' ], $this->names( $row['innerBlocks'] ) );
	}

	/**
	 * Text in a row with several columns goes before or after the Columns
	 * block, in the row's Group. Text between two columns goes after it, and
	 * the report notes it.
	 *
	 * @return void
	 */
	public function test_text_in_row_goes_around_the_columns(): void {
		$converter = Converter::create();
		$blocks    = $this->named( parse_blocks( $this->markup( '[et_pb_section][et_pb_row][lorem_archive count="1"][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column]Lorem ipsum[et_pb_column type="1_2"][et_pb_text]Beta[/et_pb_text][/et_pb_column]Dolor sit[/et_pb_row][/et_pb_section]', $converter ) ) );
		$row       = $this->named( $blocks[0]['innerBlocks'] );
		$inner     = $this->named( $row[0]['innerBlocks'] );

		$this->assertSame( [ 'core/group' ], array_column( $row, 'blockName' ) );

		$this->assertSame( [ 'core/shortcode', 'core/columns', 'core/paragraph', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertSame( [ 'core/column', 'core/column' ], $this->names( $inner[1]['innerBlocks'] ) );
		$this->assertStringContainsString( 'Lorem ipsum', $inner[2]['innerHTML'] );
		$this->assertStringContainsString( 'Dolor sit', $inner[3]['innerHTML'] );
		$this->assertSame( 1, $converter->report()['et_pb_row']['text between columns: placed after the columns'] ?? 0 );
	}

	/**
	 * Text in a specialty section outside its columns goes before or after
	 * the Columns block.
	 *
	 * @return void
	 */
	public function test_text_in_specialty_section_goes_around_the_columns(): void {
		$blocks = $this->blocks( '[et_pb_section specialty="on"][lorem_archive count="1"][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][et_pb_column type="1_2" specialty_columns="2"][et_pb_row_inner][et_pb_column_inner type="1_2"][ipsum_list count="2"][/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][/et_pb_section]' );
		$inner  = $this->named( $blocks[0]['innerBlocks'] );

		$this->assertSame( [ 'core/shortcode', 'core/columns' ], array_column( $inner, 'blockName' ) );
		$this->assertStringContainsString( '[ipsum_list count="2"]', serialize_block( $inner[1] ) );
	}

	/**
	 * A section, row or column without a rule keeps its text once, in place.
	 *
	 * @return void
	 */
	public function test_fallback_column_keeps_text_once(): void {
		$remove_column = function ( array $rules ): array {
			unset( $rules['et_pb_column'] );
			return $rules;
		};

		add_filter( 's3s_divi_migration_rules', $remove_column );

		$json = (string) wp_json_encode( Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="1_2"]Lorem ipsum[/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_row][/et_pb_section]' ) );

		remove_filter( 's3s_divi_migration_rules', $remove_column );

		$this->assertSame( 1, substr_count( $json, 'Lorem ipsum' ) );
	}

	/**
	 * A row with several columns and text outside them becomes a Group with
	 * the row's settings: class, anchor, visibility and styles. The Columns
	 * block inside it holds only the column gap. A row without such text
	 * stays one Columns block with the row's settings.
	 *
	 * @return void
	 */
	public function test_row_text_keeps_row_settings(): void {
		$row     = '[et_pb_row module_class="lorem-row" module_id="lorem-anchor" background_color="#123456" disabled_on="on|on|off"][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]Beta[/et_pb_text][/et_pb_column]%s[/et_pb_row]';
		$plain   = Converter::create()->convert_content( '[et_pb_section]' . sprintf( $row, '' ) . '[/et_pb_section]' )[0]['innerBlocks'];
		$with    = Converter::create()->convert_content( '[et_pb_section]' . sprintf( $row, 'Lorem ipsum' ) . '[/et_pb_section]' )[0]['innerBlocks'];
		$columns = $plain[0];

		$this->assertCount( 1, $plain );
		$this->assertSame( 'core/columns', $columns['name'] );
		$this->assertStringContainsString( 'lorem-row', $columns['attributes']['className'] );

		$expected = $columns['attributes'];
		$gap      = $expected['style']['spacing']['blockGap'];

		unset( $expected['style']['spacing']['blockGap'] );

		if ( [] === $expected['style']['spacing'] ) {
			unset( $expected['style']['spacing'] );
		}

		$this->assertCount( 1, $with );
		$this->assertSame( 'core/group', $with[0]['name'] );
		$this->assertSame( $expected, $with[0]['attributes'] );
		$this->assertSame( 'lorem-anchor', $with[0]['attributes']['anchor'] );
		$this->assertArrayHasKey( 'blockVisibility', $with[0]['attributes']['metadata'] );
		$this->assertSame( [ 'core/columns', 'Lorem ipsum' ], [ $with[0]['innerBlocks'][0]['name'], $with[0]['innerBlocks'][1]['raw'] ?? '' ] );
		$this->assertSame( [ 'style' => [ 'spacing' => [ 'blockGap' => $gap ] ] ], $with[0]['innerBlocks'][0]['attributes'] );
	}

	/**
	 * Text in a specialty section after its columns and between two columns
	 * goes after the Columns block, in the section's Group. The report notes
	 * the text between columns on the section.
	 *
	 * @return void
	 */
	public function test_specialty_section_text_after_and_between_columns(): void {
		$converter = Converter::create();
		$blocks    = $this->named( parse_blocks( $this->markup( '[et_pb_section specialty="on" module_class="lorem-section"][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column]Lorem ipsum[et_pb_column type="1_2" specialty_columns="2"][et_pb_row_inner][et_pb_column_inner type="4_4"][et_pb_text]Beta[/et_pb_text][/et_pb_column_inner][/et_pb_row_inner][/et_pb_column]Dolor sit[/et_pb_section]', $converter ) ) );
		$inner     = $this->named( $blocks[0]['innerBlocks'] );

		$this->assertStringContainsString( 'lorem-section', $blocks[0]['attrs']['className'] );
		$this->assertSame( [ 'core/columns', 'core/paragraph', 'core/paragraph' ], array_column( $inner, 'blockName' ) );
		$this->assertSame( [ 'core/column', 'core/column' ], $this->names( $inner[0]['innerBlocks'] ) );
		$this->assertStringContainsString( 'Lorem ipsum', $inner[1]['innerHTML'] );
		$this->assertStringContainsString( 'Dolor sit', $inner[2]['innerHTML'] );
		$this->assertSame( 1, $converter->report()['et_pb_section']['text between columns: placed after the columns'] ?? 0 );
	}

	/**
	 * The paragraph tags and line breaks that automatic paragraphs leave next
	 * to the modules of a column give no empty Paragraph block.
	 *
	 * @return void
	 */
	public function test_stray_paragraph_tags_next_to_modules_give_no_block(): void {
		$blocks = $this->blocks( "[et_pb_section][et_pb_row][et_pb_column type=\"4_4\"]</p>\n<p>Lorem ipsum</p>\n<p>[et_pb_text]Alpha[/et_pb_text]</p>\n<p>Dolor sit<br />\n[et_pb_text]Beta[/et_pb_text]<br />\n[/et_pb_column][/et_pb_row][/et_pb_section]" );
		$row    = $this->named( $blocks[0]['innerBlocks'] )[0];
		$inner  = $this->named( $row['innerBlocks'] );

		$this->assertSame( [ 'core/paragraph', 'core/group', 'core/paragraph', 'core/group' ], array_column( $inner, 'blockName' ) );
		$this->assertStringContainsString( 'Lorem ipsum', $inner[0]['innerHTML'] );
		$this->assertStringContainsString( 'Dolor sit', $inner[2]['innerHTML'] );
	}

	/**
	 * A shortcode next to the paragraph tags that automatic paragraphs leave
	 * in a column still stands alone, so the map's `shortcodes` replaces it.
	 *
	 * @return void
	 */
	public function test_map_replaces_shortcode_next_to_stray_paragraph_tags(): void {
		$map = Map::from_array( [ 'shortcodes' => [ 'lorem_form' => [ 'markup' => '<!-- wp:paragraph --><p>Replaced</p><!-- /wp:paragraph -->' ] ] ] );

		$this->assertInstanceOf( Map::class, $map );

		$markup = $this->markup( "[et_pb_section][et_pb_row][et_pb_column type=\"4_4\"][lorem_form id=\"1\"]</p>\n<p>[et_pb_text]Alpha[/et_pb_text]</p>\n<p>[lorem_form id=\"2\"]<br />\n[/et_pb_column][/et_pb_row][/et_pb_section]", Converter::create( $map ) );

		$this->assertSame( 2, substr_count( $markup, '<p>Replaced</p>' ) );
		$this->assertStringNotContainsString( 'lorem_form', $markup );
		$this->assertStringNotContainsString( '<p></p>', $markup );
	}

	/**
	 * No-break spaces, empty paragraphs with attributes or with a no-break
	 * space or a line break, and HTML comments between modules give no
	 * block. Root text keeps its blocks.
	 *
	 * @return void
	 */
	public function test_blank_markup_between_modules_is_skipped(): void {
		$blank   = "&nbsp; \u{00A0} <p class=\"lorem\"></p> <p>&nbsp;</p> <p><br></p> <p><span class=\"lorem\"><strong></strong></span></p> <!-- lorem -->";
		$with    = Converter::create()->convert_content( "[et_pb_section]{$blank}[et_pb_row]{$blank}[et_pb_column type=\"4_4\"]{$blank}[et_pb_text]Alpha[/et_pb_text]{$blank}[et_pb_text]Beta[/et_pb_text]{$blank}[/et_pb_column]{$blank}[/et_pb_row]{$blank}[/et_pb_section]" );
		$without = Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][et_pb_text]Beta[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$root    = Converter::create()->convert_content( '<p>&nbsp;</p>[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertSame( wp_json_encode( $without ), wp_json_encode( $with ) );
		$this->assertSame( '<p>&nbsp;</p>', $root[0]['raw'] ?? '' );
	}

	/**
	 * A shortcode that wraps modules in a column is dropped: its opening and
	 * closing tags give no block and no text, and the modules between them
	 * convert. Other text next to the tags stays, and the report notes the
	 * shortcode on the column.
	 *
	 * @return void
	 */
	public function test_wrapping_shortcode_in_column_is_dropped(): void {
		$converter = Converter::create();
		$markup    = $this->markup( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]Lorem ipsum [lorem_restrict level="2"][et_pb_text]Alpha[/et_pb_text][et_pb_text]Beta[/et_pb_text][/lorem_restrict] Dolor sit[/et_pb_column][/et_pb_row][/et_pb_section]', $converter );
		$row       = $this->named( $this->named( parse_blocks( $markup ) )[0]['innerBlocks'] )[0];

		$this->assertStringNotContainsString( 'lorem_restrict', $markup );
		$this->assertSame( [ 'core/paragraph', 'core/group', 'core/group', 'core/paragraph' ], $this->names( $row['innerBlocks'] ) );
		$this->assertStringContainsString( 'Alpha', $markup );
		$this->assertStringContainsString( 'Beta', $markup );
		$this->assertStringContainsString( 'Lorem ipsum', $markup );
		$this->assertStringContainsString( 'Dolor sit', $markup );
		$this->assertSame( 1, $converter->report()['et_pb_column']['wrapping shortcode dropped: [lorem_restrict]'] ?? 0 );
	}

	/**
	 * A shortcode that wraps the columns of a row is dropped too. A shortcode
	 * closed in the same text stays in that text.
	 *
	 * @return void
	 */
	public function test_wrapping_shortcode_in_row_is_dropped(): void {
		$converter = Converter::create();
		$markup    = $this->markup( '[et_pb_section][et_pb_row][lorem_restrict][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]Beta[/et_pb_text][lorem_box]Ipsum[/lorem_box][/et_pb_column][/lorem_restrict][/et_pb_row][/et_pb_section]', $converter );

		$this->assertStringNotContainsString( 'lorem_restrict', $markup );
		$this->assertStringContainsString( '[lorem_box]Ipsum[/lorem_box]', $markup );
		$this->assertSame( 1, $converter->report()['et_pb_row']['wrapping shortcode dropped: [lorem_restrict]'] ?? 0 );
		$this->assertArrayNotHasKey( 'wrapping shortcode dropped: [lorem_box]', $converter->report()['et_pb_column'] ?? [] );
	}

	/**
	 * In a one-column row with its own width, the space between modules
	 * applies to the column's modules only: the last module has no bottom
	 * margin when the row has text after the column.
	 *
	 * @return void
	 */
	public function test_row_text_does_not_change_module_margins(): void {
		$inner = Converter::create()->convert_content( '[et_pb_section][et_pb_row max_width="800px"][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][et_pb_text]Beta[/et_pb_text][/et_pb_column]Lorem ipsum[/et_pb_row][/et_pb_section]' )[0]['innerBlocks'][0]['innerBlocks'];

		$this->assertCount( 3, $inner );
		$this->assertSame( 'calc(min(80%, 800px) * 0.0275)', $inner[0]['attributes']['style']['spacing']['margin']['bottom'] );
		$this->assertArrayNotHasKey( 'margin', $inner[1]['attributes']['style']['spacing'] ?? [] );
		$this->assertSame( 'Lorem ipsum', $inner[2]['raw'] ?? '' );
	}
	/**
	 * Returns the block markup for Divi content.
	 *
	 * @param string         $content   Divi content.
	 * @param Converter|null $converter Converter, or null for the default one.
	 * @return string
	 */
	private function markup( string $content, ?Converter $converter = null ): string {
		$converter ??= Converter::create();

		return $converter->serializer()->serialize( $converter->convert_content( $content ) );
	}

	/**
	 * A paragraph around the modules of the root leaves no empty paragraph.
	 * Other text there stays, with its empty paragraphs.
	 *
	 * @return void
	 */
	public function test_paragraph_around_root_modules_is_dropped(): void {
		$section = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Alpha[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

		foreach ( [ "<p>{$section}</p>", "<p class=\"lorem\">{$section}</p>\n", "<p>{$section}</p>\n<p>{$section}</p>" ] as $content ) {
			$this->assertSame( [ 'core/group' ], array_values( array_unique( $this->names( $this->blocks( $content ) ) ) ), $content );
		}

		$this->assertSame( [ 'core/paragraph', 'core/group', 'core/paragraph' ], $this->names( $this->blocks( "<p>Lorem</p><p>{$section}</p><p>Ipsum</p>" ) ) );
		$this->assertSame( [ 'core/group', 'core/paragraph', 'core/paragraph' ], $this->names( $this->blocks( "{$section}<p>Lorem</p></p>" ) ) );
	}

	/**
	 * An empty paragraph at the start of a module's text gives no block. One
	 * in the middle stays.
	 *
	 * @return void
	 */
	public function test_empty_paragraph_at_the_start_of_a_module_is_dropped(): void {
		$modules = [
			'[et_pb_text]%s[/et_pb_text]',
			'[et_pb_blurb title="Dolor"]%s[/et_pb_blurb]',
			'[et_pb_cta title="Dolor"]%s[/et_pb_cta]',
			'[et_pb_testimonial author="Dolor"]%s[/et_pb_testimonial]',
			'[et_pb_team_member name="Dolor"]%s[/et_pb_team_member]',
			'[et_pb_fullwidth_header title="Dolor"]%s[/et_pb_fullwidth_header]',
			'[et_pb_toggle title="Dolor"]%s[/et_pb_toggle]',
			'[et_pb_slider][et_pb_slide heading="Dolor"]%s[/et_pb_slide][/et_pb_slider]',
		];

		foreach ( $modules as $module ) {
			$plain  = $this->markup( sprintf( $module, '<p>Lorem</p><p>Ipsum</p>' ) );
			$start  = $this->markup( sprintf( $module, '<p></p><p>Lorem</p><p>Ipsum</p>' ) );
			$middle = $this->markup( sprintf( $module, '<p>Lorem</p><p></p><p>Ipsum</p>' ) );

			$this->assertStringContainsString( 'Lorem', $plain, $module );
			$this->assertSame( $plain, $start, $module );
			$this->assertSame( preg_match_all( '#<p[^>]*></p>#', $plain ) + 1, preg_match_all( '#<p[^>]*></p>#', $middle ), $module );
		}
	}

	/**
	 * Returns the parsed blocks of Divi content, without the blank blocks
	 * between them.
	 *
	 * @param string $content Divi content.
	 * @return array[]
	 */
	private function blocks( string $content ): array {
		return $this->named( parse_blocks( $this->markup( $content ) ) );
	}

	/**
	 * Returns the blocks that have a name.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private function named( array $blocks ): array {
		return array_values( array_filter( $blocks, fn( array $block ) => null !== $block['blockName'] ) );
	}

	/**
	 * Returns the names of the blocks that have a name.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return string[]
	 */
	private function names( array $blocks ): array {
		return array_column( $this->named( $blocks ), 'blockName' );
	}
}
