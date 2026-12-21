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
	 * block. Text between two columns goes after it, and the report notes it.
	 *
	 * @return void
	 */
	public function test_text_in_row_goes_around_the_columns(): void {
		$converter = Converter::create();
		$blocks    = $this->named( parse_blocks( $this->markup( '[et_pb_section][et_pb_row][lorem_archive count="1"][et_pb_column type="1_2"][et_pb_text]Alpha[/et_pb_text][/et_pb_column]Lorem ipsum[et_pb_column type="1_2"][et_pb_text]Beta[/et_pb_text][/et_pb_column]Dolor sit[/et_pb_row][/et_pb_section]', $converter ) ) );
		$inner     = $this->named( $blocks[0]['innerBlocks'] );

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
}
