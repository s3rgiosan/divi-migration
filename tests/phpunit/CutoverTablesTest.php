<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Cutover\Tables;

/**
 * Tests the table check of a cutover dry run.
 */
class CutoverTablesTest extends TestCase {

	/**
	 * Names of the tables that a test created.
	 *
	 * @var string[]
	 */
	private array $created = [];

	/**
	 * Lets CREATE TABLE and DROP TABLE make real tables, which SHOW TABLES lists.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		remove_filter( 'query', [ $this, '_create_temporary_tables' ] );
		remove_filter( 'query', [ $this, '_drop_temporary_tables' ] );
	}

	/**
	 * Drops the tables that a test created.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wpdb;

		foreach ( $this->created as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		}
		$this->created = [];

		parent::tear_down();
	}

	/**
	 * Creates a table with the site prefix.
	 *
	 * @param string $suffix Name after the prefix.
	 * @return string Full table name.
	 */
	private function create_table( string $suffix ): string {
		global $wpdb;

		$table = $wpdb->base_prefix . $suffix;
		$wpdb->query( "CREATE TABLE `{$table}` ( id INT )" ); // phpcs:ignore WordPress.DB
		$this->created[] = $table;

		return $table;
	}

	/**
	 * The snapshot lists a new table, and the diff names it as added.
	 *
	 * @return void
	 */
	public function test_added_table_is_reported(): void {
		$before = Tables::snapshot();
		$this->assertContains( $GLOBALS['wpdb']->posts, $before );

		$table = $this->create_table( 'dmtest_lorem' );
		$diff  = Tables::diff( $before, Tables::snapshot() );

		$this->assertSame( [ $table ], $diff['added'] );
		$this->assertSame( [], $diff['removed'] );
		$this->assertTrue( Tables::changed( $diff ) );

		$lines = Tables::report( $diff );
		$this->assertStringStartsWith( 'WARNING: 1 tables', $lines[0] );
		$this->assertSame( "Added: {$table}", $lines[1] );
		$this->assertCount( 2, $lines );
	}

	/**
	 * A dropped table is named as removed.
	 *
	 * @return void
	 */
	public function test_removed_table_is_reported(): void {
		global $wpdb;

		$table  = $this->create_table( 'dmtest_ipsum' );
		$before = Tables::snapshot();
		$wpdb->query( "DROP TABLE `{$table}`" ); // phpcs:ignore WordPress.DB
		$diff = Tables::diff( $before, Tables::snapshot() );

		$this->assertSame( [], $diff['added'] );
		$this->assertSame( [ $table ], $diff['removed'] );
	}

	/**
	 * Without a change the report says so, and the preview plugin hint stays out.
	 *
	 * @return void
	 */
	public function test_no_change(): void {
		$snapshot = Tables::snapshot();
		$diff     = Tables::diff( $snapshot, $snapshot );

		$this->assertFalse( Tables::changed( $diff ) );
		$this->assertSame( [ 'No table was added or removed during the dry run.' ], Tables::report( $diff, true ) );
	}

	/**
	 * A change with --preview-plugins adds the install hint.
	 *
	 * @return void
	 */
	public function test_preview_plugins_hint(): void {
		$diff = [
			'added'   => [ 'wp_lorem' ],
			'removed' => [],
		];

		$this->assertStringContainsString( 'install themselves', implode( "\n", Tables::report( $diff, true ) ) );
		$this->assertStringNotContainsString( 'install themselves', implode( "\n", Tables::report( $diff, false ) ) );
	}
}
