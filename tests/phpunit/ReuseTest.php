<?php

namespace S3S\WP\DiviMigration\Tests;

use WP_CLI;

/**
 * Tests the report of content that repeats across posts.
 */
class ReuseTest extends TestCase {

	/**
	 * Returns the report rows keyed by kind and key.
	 *
	 * @param array $assoc_args Options of the command.
	 * @return array<string, array>
	 */
	private function report( array $assoc_args = [] ): array {
		$this->command(
			'reuse',
			[],
			array_merge(
				[
					'post_type' => 'post,page',
					'status'    => 'publish,draft,private,future,pending',
					'min'       => '3',
					'format'    => 'table',
				],
				$assoc_args
			)
		);

		$rows = [];

		foreach ( WP_CLI::$rows as $row ) {
			$rows[ $row['kind'] . ':' . $row['key'] ] = $row;
		}

		return $rows;
	}

	/**
	 * The report lists a global module with its posts, a row that repeats in
	 * three posts but not the column inside it, and a shortcode with the
	 * same attributes in three posts. A row in two posts is not listed.
	 *
	 * @return void
	 */
	public function test_report_lists_globals_repeats_and_shortcodes(): void {
		add_shortcode( 'lorem_box', '__return_empty_string' );

		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields( $layout, [ 'post_title' => 'Lorem layout' ] );

		$repeated = '[et_pb_row _builder_version="%s"][et_pb_column type="4_4"][et_pb_text]<p>Ipsum   repeated row.</p>[/et_pb_text][/et_pb_column][/et_pb_row]';
		$twice    = '[et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Dolor twice.</p>[/et_pb_text][/et_pb_column][/et_pb_row]';
		$ids      = [];

		foreach ( [ '4.1', '4.2', '4.3' ] as $index => $version ) {
			$content  = '[et_pb_section]' . sprintf( $repeated, $version ) . ( $index < 2 ? $twice : '' ) . '[/et_pb_section]';
			$content .= sprintf( '[et_pb_section global_module="%d"][/et_pb_section]', $layout );
			$content .= '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Own text ' . $index . ' [lorem_box id="1"]</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

			$ids[] = $this->insert_post( $content );
		}

		sort( $ids );

		$rows = $this->report();

		$this->assertSame( 'Lorem layout', $rows[ 'global:' . $layout ]['name'] );
		$this->assertSame( 3, $rows[ 'global:' . $layout ]['posts'] );

		$repeats = array_values( array_filter( $rows, fn( array $row ) => 'row' === $row['kind'] ) );

		$this->assertCount( 1, $repeats );
		$this->assertSame( 'Ipsum repeated row.', $repeats[0]['name'] );
		$this->assertSame( implode( ',', $ids ), $repeats[0]['post_ids'] );

		$this->assertSame( 3, $rows['shortcode:[lorem_box id="1"]']['posts'] );

		$this->assertArrayNotHasKey( 'shortcode:[lorem_box id="1"]', $this->report( [ 'min' => '4' ] ) );

		remove_shortcode( 'lorem_box' );
	}

	/**
	 * Two sections with the same modules and text count apart when the text
	 * of a row sits in another place, as convert keeps it there.
	 *
	 * @return void
	 */
	public function test_report_tells_text_positions_apart(): void {
		$section = '[et_pb_section][et_pb_row]%s[et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum.</p>[/et_pb_text][/et_pb_column]%s[/et_pb_row][/et_pb_section]';

		for ( $copy = 0; $copy < 3; $copy++ ) {
			$this->insert_post( sprintf( $section, 'Dolor sit', '' ) );
			$this->insert_post( sprintf( $section, '', 'Dolor sit' ) );
		}

		$sections = array_values( array_filter( $this->report(), fn( array $row ) => 'section' === $row['kind'] ) );

		$this->assertCount( 2, $sections );
		$this->assertSame( [ 3, 3 ], array_column( $sections, 'posts' ) );
	}

	/**
	 * Rows with the same number of posts keep the order in which the posts
	 * hold them, past posts with nothing repeated.
	 *
	 * @return void
	 */
	public function test_report_keeps_the_order_of_repeats(): void {
		$row = '[et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>%s</p>[/et_pb_text][/et_pb_column][/et_pb_row]';

		foreach ( [ 'Alpha', 'Beta' ] as $text ) {
			$this->insert_post( '[et_pb_section]' . sprintf( $row, $text . ' only' ) . '[/et_pb_section]' );

			for ( $copy = 0; $copy < 3; $copy++ ) {
				$this->insert_post( '[et_pb_section]' . sprintf( $row, $text ) . sprintf( $row, $text . $copy ) . '[/et_pb_section]' );
			}
		}

		$this->assertSame( [ 'Alpha', 'Beta' ], array_column( array_values( $this->report() ), 'name' ) );
	}
}
