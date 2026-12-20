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
	 * Returns a page that uses a Library item as a global text module.
	 *
	 * @param int    $layout Library item ID.
	 * @param string $attrs  Settings of the page copy.
	 * @return string
	 */
	private function page( int $layout, string $attrs = '' ): string {
		return $this->divi_page( sprintf( '[et_pb_text global_module="%d"%s]<p>Stale page copy.</p>[/et_pb_text]', $layout, $attrs ) );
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

		$this->assertCount( 2, $patterns );

		$new = array_values( array_diff( $patterns, [ $old ] ) )[0];

		$this->assertSame( 'Lorem layout (2)', get_the_title( $new ) );
		$this->assertStringContainsString( sprintf( '<!-- wp:block {"ref":%d} /-->', $new ), $this->stored_content( $id ) );
	}
}
