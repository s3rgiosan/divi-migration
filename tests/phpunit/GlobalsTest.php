<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\SyncedPatterns;

/**
 * Tests how Divi global modules become synced patterns.
 */
class GlobalsTest extends TestCase {

	/**
	 * Creates a Library item that holds a text module.
	 *
	 * @param string $text Text of the module.
	 * @return int Library item ID.
	 */
	private function layout( string $text = 'Lorem global.' ): int {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields( $layout, [ 'post_content' => sprintf( '[et_pb_text global_module="%d"]<p>%s</p>[/et_pb_text]', $layout, $text ) ] );

		return $layout;
	}

	/**
	 * Creates a Library item that holds a code module with a script, and
	 * returns a page that uses it.
	 *
	 * @param int $author Author ID, or 0 for a new administrator.
	 * @return int[] Library item ID and page ID.
	 */
	private function script_layout( int $author = 0 ): array {
		$layout = $this->insert_post( '', $author, 'et_pb_layout' );

		$this->set_post_fields( $layout, [ 'post_content' => sprintf( '[et_pb_code global_module="%d"]<script>console.log("Lorem");</script>[/et_pb_code]', $layout ) ] );

		$id = $this->insert_post( $this->divi_page( sprintf( '[et_pb_code global_module="%d" saved_tabs="all"]Stale page copy.[/et_pb_code]', $layout ) ) );

		return [ $layout, $id ];
	}

	/**
	 * Returns a page that uses a Library item as a global text module.
	 *
	 * @param int    $layout Library item ID.
	 * @param string $attrs  Settings of the page copy.
	 * @return string
	 */
	private function page( int $layout, string $attrs = '' ): string {
		return $this->divi_page( sprintf( '[et_pb_text global_module="%d" saved_tabs="all"%s]<p>Stale page copy.</p>[/et_pb_text]', $layout, $attrs ) );
	}

	/**
	 * Writes a map file and returns its path.
	 *
	 * @param string $json Map JSON.
	 * @return string
	 */
	private function map_file( string $json ): string {
		$file = (string) wp_tempnam( 'map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $file, $json );

		return $file;
	}

	/**
	 * Pages that use the same global module refer to one synced pattern,
	 * which holds the Library item's blocks.
	 *
	 * @return void
	 */
	public function test_global_module_becomes_one_synced_pattern(): void {
		$layout = $this->layout();
		$first  = $this->insert_post( $this->page( $layout ) );
		$second = $this->insert_post( $this->page( $layout ) );

		$statuses = $this->convert( [ $first, $second ] );

		$this->assertSame( 'converted', $statuses[ $first ] );
		$this->assertSame( 'converted', $statuses[ $second ] );

		$patterns = SyncedPatterns::find_all( $layout );

		$this->assertCount( 1, $patterns );

		$pattern = get_post( $patterns[0] );

		$this->assertSame( 'wp_block', $pattern->post_type );
		$this->assertSame( 'publish', $pattern->post_status );
		$this->assertStringContainsString( 'Lorem global.', $pattern->post_content );
		$this->assertSame( '', get_post_meta( $pattern->ID, 'wp_pattern_sync_status', true ) );

		foreach ( [ $first, $second ] as $id ) {
			$stored = $this->stored_content( $id );

			$this->assertStringContainsString( sprintf( '<!-- wp:block {"ref":%d} /-->', $pattern->ID ), $stored );
			$this->assertStringNotContainsString( 'Lorem global.', $stored );
			$this->assertStringContainsString( sprintf( 'global module %d: synced pattern %d', $layout, $pattern->ID ), $this->row( $id )['notes'] );
		}
	}

	/**
	 * A page copy that keeps a setting the Library item leaves out of the
	 * sync converts into other blocks, so the page keeps its own copy.
	 *
	 * @return void
	 */
	public function test_page_copy_with_excluded_setting_stays_inline(): void {
		$layout = $this->layout();

		update_post_meta( $layout, '_et_pb_excluded_global_options', wp_json_encode( [ 'background_color' ] ) );

		$id = $this->insert_post( $this->page( $layout, ' background_color="#123456"' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$stored = $this->stored_content( $id );

		$this->assertStringContainsString( 'Lorem global.', $stored );
		$this->assertStringNotContainsString( '<!-- wp:block ', $stored );
		$this->assertSame( [], SyncedPatterns::find_all( $layout ) );
		$this->assertStringContainsString( sprintf( 'global module %d differs from the Library item: inline copy', $layout ), $this->row( $id )['notes'] );
	}

	/**
	 * With the map key `globals` set to `inline`, each page keeps its own
	 * copy of a global module.
	 *
	 * @return void
	 */
	public function test_map_keeps_global_modules_inline(): void {
		$layout = $this->layout();
		$id     = $this->insert_post( $this->page( $layout ) );
		$map    = $this->map_file( '{ "globals": "inline" }' );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'map' => $map ] )[ $id ] );
		$this->assertStringContainsString( 'Lorem global.', $this->stored_content( $id ) );
		$this->assertSame( [], SyncedPatterns::find_all( $layout ) );

		wp_delete_file( $map );
	}

	/**
	 * A dry run creates no pattern.
	 *
	 * @return void
	 */
	public function test_dry_run_creates_no_pattern(): void {
		$layout = $this->layout();
		$id     = $this->insert_post( $this->page( $layout ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'dry-run' => true ] )[ $id ] );
		$this->assertSame( [], SyncedPatterns::find_all( $layout ) );
	}

	/**
	 * `markup` prints the global module's blocks, as templates and parts
	 * cannot hold a pattern ID.
	 *
	 * @return void
	 */
	public function test_markup_keeps_global_modules_inline(): void {
		$layout = $this->layout();
		$id     = $this->insert_post( $this->page( $layout ) );

		$this->command( 'markup', [ (string) $id ] );

		$this->assertStringContainsString( 'Lorem global.', implode( "\n", $this->messages( 'line' ) ) );
		$this->assertSame( [], SyncedPatterns::find_all( $layout ) );
	}

	/**
	 * A Library item that converts into new blocks, after the converter
	 * changed, gets a new pattern with a numbered title.
	 *
	 * @return void
	 */
	public function test_changed_blocks_get_a_new_pattern(): void {
		$layout = $this->layout();

		wp_update_post(
			[
				'ID'         => $layout,
				'post_title' => 'Lorem layout',
			]
		);

		$old = SyncedPatterns::ref( $layout, '<!-- wp:paragraph --><p>Old.</p><!-- /wp:paragraph -->' );
		$id  = $this->insert_post( $this->page( $layout ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$patterns = SyncedPatterns::find_all( $layout );

		$this->assertCount( 1, $patterns );
		$this->assertNotContains( $old, $patterns );

		$new = $patterns[0];

		$this->assertSame( 'Lorem layout (2)', get_the_title( $new ) );
		$this->assertStringContainsString( sprintf( '<!-- wp:block {"ref":%d} /-->', $new ), $this->stored_content( $id ) );
	}

	/**
	 * A pattern saves with the content filters of the Library item's
	 * author, and the row notes the filter.
	 *
	 * @return void
	 */
	public function test_pattern_saves_filtered_for_author_without_unfiltered_html(): void {
		$author          = self::factory()->user->create( [ 'role' => 'author' ] );
		[ $layout, $id ] = $this->script_layout( $author );

		$this->assertFalse( user_can( $author, 'unfiltered_html' ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$patterns = SyncedPatterns::find_all( $layout );

		$this->assertCount( 1, $patterns );

		$pattern = get_post( $patterns[0] );

		$this->assertStringNotContainsString( '<script>', $pattern->post_content );
		$this->assertSame( $author, (int) $pattern->post_author );
		$this->assertStringContainsString( sprintf( 'global module %d: synced pattern %d filtered on save', $layout, $pattern->ID ), $this->row( $id )['notes'] );
	}

	/**
	 * A pattern of a Library item whose author has `unfiltered_html` keeps
	 * its script.
	 *
	 * @return void
	 */
	public function test_pattern_keeps_script_for_admin_author(): void {
		[ $layout, $id ] = $this->script_layout();

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$pattern = get_post( SyncedPatterns::find_all( $layout )[0] );

		$this->assertStringContainsString( '<script>console.log("Lorem");</script>', $pattern->post_content );
		$this->assertStringNotContainsString( 'filtered on save', $this->row( $id )['notes'] );
	}

	/**
	 * The notes of the serializer that writes a pattern reach the row.
	 *
	 * @return void
	 */
	public function test_pattern_notes_reach_the_row(): void {
		$layout = $this->layout( '[et_bloom_inline optin_id="optin_9"]' );
		$id     = $this->insert_post( $this->page( $layout ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$notes = $this->row( $id )['notes'];

		$this->assertStringContainsString( sprintf( 'global module %d: synced pattern', $layout ), $notes );
		$this->assertStringContainsString( 'Bloom opt-in optin_9 not found', $notes );
	}

	/**
	 * A note from the Library item counts once per page.
	 *
	 * @return void
	 */
	public function test_library_note_counts_once(): void {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );
		$value  = '@ET-DC@' . base64_encode( (string) wp_json_encode( [ 'content' => 'post_title' ] ) ) . '@'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$this->set_post_fields( $layout, [ 'post_content' => sprintf( '[et_pb_text global_module="%d" text_font="%s"]<p>Lorem.</p>[/et_pb_text]', $layout, $value ) ] );

		$id = $this->insert_post( $this->page( $layout ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$notes = explode( '; ', $this->row( $id )['notes'] );

		$this->assertContains( 'et_pb_text unresolved dynamic content: post_title', $notes );
		$this->assertNotContains( 'et_pb_text unresolved dynamic content: post_title (2)', $notes );
	}

	/**
	 * A pattern takes the Library item's title as it is stored.
	 *
	 * @return void
	 */
	public function test_pattern_takes_the_raw_title(): void {
		$layout = $this->layout();

		$this->set_post_fields(
			$layout,
			[
				'post_title'  => "Lorem's layout",
				'post_status' => 'private',
			]
		);

		$id = $this->insert_post( $this->page( $layout ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( "Lorem's layout", get_post_field( 'post_title', SyncedPatterns::find_all( $layout )[0], 'raw' ) );
	}

	/**
	 * A run that makes a new pattern of a global module moves the old one to
	 * the trash, also when only another old pattern refers to it. An edited
	 * pattern and a pattern that other content uses stay.
	 *
	 * @return void
	 */
	public function test_old_patterns_go_to_the_trash(): void {
		$layout  = $this->layout();
		$markup  = fn( string $text ) => "<!-- wp:paragraph --><p>{$text}</p><!-- /wp:paragraph -->";
		$old     = SyncedPatterns::ref( $layout, $markup( 'Old.' ) );
		$outer   = SyncedPatterns::ref( $layout, sprintf( '<!-- wp:block {"ref":%d} /-->', $old ) );
		$edited  = SyncedPatterns::ref( $layout, $markup( 'Edited.' ) );
		$in_use  = SyncedPatterns::ref( $layout, $markup( 'In use.' ) );
		$widget  = SyncedPatterns::ref( $layout, $markup( 'In a widget.' ) );
		$meta    = SyncedPatterns::ref( $layout, $markup( 'In post meta.' ) );
		$theme   = SyncedPatterns::ref( $layout, $markup( 'In a theme.' ) );
		$id      = $this->insert_post( $this->page( $layout ) );
		$dry_run = fn() => $this->convert( [ $id ], [ 'dry-run' => true ] );

		$this->set_post_fields( $edited, [ 'post_content' => $markup( 'Edited by hand.' ) ] );
		$this->insert_post( sprintf( '<!-- wp:block {"ref":%d} /-->', $in_use ) );
		// The ID of the old pattern is the start of this ID.
		$this->insert_post( sprintf( '<!-- wp:block {"ref":%d1} /-->', $old ) );
		update_option( 'widget_block', [ 2 => [ 'content' => sprintf( '<!-- wp:block {"ref":%d} /-->', $widget ) ] ] );

		update_post_meta( $edited, 'lorem', wp_slash( (string) wp_json_encode( [ 'content' => sprintf( '<!-- wp:block {"ref":%d} /-->', $meta ) ] ) ) );

		$themes = get_temp_dir() . 'divi-migration-themes-' . wp_generate_password( 8, false );

		wp_mkdir_p( $themes . '/lorem/parts' );
		wp_mkdir_p( $themes . '/lorem/templates' );
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test files.
		file_put_contents( $themes . '/lorem/style.css', "/*\nTheme Name: Lorem\n*/" );
		file_put_contents( $themes . '/lorem/templates/index.html', 'Lorem' );
		file_put_contents( $themes . '/lorem/parts/ipsum.html', sprintf( '<!-- wp:block {"ref":%d} /-->', $theme ) );
		// phpcs:enable
		register_theme_directory( $themes );
		wp_clean_themes_cache();

		$dry_run();
		$this->assertSame( 'publish', get_post_status( $old ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$this->assertSame( [ 'trash', 'trash' ], [ get_post_status( $old ), get_post_status( $outer ) ] );
		$this->assertSame( [ 'publish', 'publish', 'publish', 'publish', 'publish' ], array_map( 'get_post_status', [ $edited, $in_use, $widget, $meta, $theme ] ) );
		$this->assertCount( 6, SyncedPatterns::find_all( $layout ) );
		$this->assertCount( 1, preg_grep( '/^Moved old synced patterns of global modules to the trash/', $this->messages( 'warning' ) ) );
	}

	/**
	 * A pattern that was saved without the cell widths of its table gets them
	 * back when a run uses it again. An edited pattern stays as it is.
	 *
	 * @return void
	 */
	public function test_pattern_without_table_widths_is_saved_again(): void {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$layout = $this->layout();
		$markup = '<!-- wp:table {"style":{"css":"\u0026 tr \u003e :nth-child(1){width: 25%;}"}} --><figure class="wp-block-table"><table><tbody><tr><td>Lorem</td></tr></tbody></table></figure><!-- /wp:table -->';

		$this->set_post_fields( $layout, [ 'post_author' => $author ] );

		$id    = SyncedPatterns::ref( $layout, $markup );
		$saved = get_post_field( 'post_content', $id, 'raw' );
		$old   = str_replace( ' {"style":{"css":"\u0026 tr \u003e :nth-child(1){width: 25%;}"}}', '', $markup );

		$this->assertStringContainsString( 'width: 25%', $saved );

		foreach ( [
			$old                                  => $saved,
			str_replace( 'Lorem', 'Ipsum', $old ) => str_replace( 'Lorem', 'Ipsum', $old ),
		] as $content => $expected ) {
			delete_post_meta( $id, SyncedPatterns::SAVED_HASH_META );
			$this->set_post_fields( $id, [ 'post_content' => $content ] );

			$this->assertSame( $id, SyncedPatterns::ref( $layout, $markup ) );
			$this->assertSame( $expected, get_post_field( 'post_content', $id, 'raw' ) );
		}
	}

	/**
	 * A section with a global row that has a side margin or its own width
	 * gets the wide size of a section with such a row, because WordPress
	 * prints the blocks of the pattern as children of the section.
	 *
	 * @return void
	 */
	public function test_section_makes_room_for_a_wide_global_row(): void {
		$sections = [];

		foreach ( [ 'custom_margin="|100px||auto"', 'max_width="600px"', '' ] as $settings ) {
			$layout = $this->insert_post( '', 0, 'et_pb_layout' );
			$row    = sprintf( '[et_pb_row global_module="%d" %s][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row]', $layout, $settings );

			$this->set_post_fields( $layout, [ 'post_content' => $row ] );

			$id = $this->insert_post( '[et_pb_section]' . $row . '[/et_pb_section]' );

			$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

			$sections[] = parse_blocks( $this->stored_content( $id ) )[0];
		}

		$this->assertSame( 'core/block', $sections[0]['innerBlocks'][0]['blockName'] );
		$this->assertSame( '100%', $sections[0]['attrs']['layout']['wideSize'] );
		$this->assertSame( '100%', $sections[1]['attrs']['layout']['wideSize'] );
		$this->assertArrayNotHasKey( 'wideSize', $sections[2]['attrs']['layout'] );
	}
}
