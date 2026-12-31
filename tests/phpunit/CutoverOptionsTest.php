<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Cutover\Options;

/**
 * Tests the option check of a cutover dry run.
 */
class CutoverOptionsTest extends TestCase {

	/**
	 * Writes the options that WordPress, WooCommerce and the plugin's update
	 * checker write on ordinary requests and cron runs.
	 *
	 * @param int $run Run number, so each run writes other values.
	 * @return void
	 */
	private function write_runtime_options( int $run ): void {
		global $wpdb;

		set_transient( 'doing_cron', (string) ( 1000 + $run ) );
		set_site_transient( 'update_plugins', [ 'checked' => $run ] );
		update_option( 'cron', array_merge( _get_cron_array(), [ 2000000000 + $run => [] ] ) );
		update_option( 'rewrite_rules', [ "lorem-{$run}/?$" => 'index.php' ] );
		update_option( 'woocommerce_tracker_last_send', 1700000000 + $run );
		update_option( 'woocommerce_tracker_last_attempt', 1700000000 + $run );
		update_option( 'woocommerce_tracker_send_failures', $run );
		update_option( 'external_updates-divi-migration', (object) [ 'lastCheck' => 1700000000 + $run ] );

		// Action Scheduler writes its lock with SQL.
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->options,
			[
				'option_name'  => 'action_scheduler_lock_async-request-runner',
				'option_value' => "lock-{$run}|" . ( 1700000000 + $run ),
				'autoload'     => 'off',
			]
		);
	}

	/**
	 * Two dry runs in a row that write only runtime options report no
	 * changed option, and list the runtime options apart.
	 *
	 * @return void
	 */
	public function test_runtime_writes_are_not_counted(): void {
		foreach ( [ 1, 2 ] as $run ) {
			$before = Options::snapshot();
			$this->write_runtime_options( $run );
			$diff = Options::diff( $before, Options::snapshot() );

			$this->assertSame( [], $diff['added'], "Run {$run}" );
			$this->assertSame( [], $diff['removed'], "Run {$run}" );
			$this->assertSame( [], $diff['changed'], "Run {$run}" );
			$this->assertContains( 'cron', $diff['runtime'] );
			$this->assertContains( 'action_scheduler_lock_async-request-runner', $diff['runtime'] );
			$this->assertSame( 'No option changed during the dry run.', Options::report( $diff )[0] );
		}
	}

	/**
	 * A real change is listed by name next to the runtime writes: an
	 * added, a removed and a changed option.
	 *
	 * @return void
	 */
	public function test_real_changes_are_listed(): void {
		update_option( 'lorem_removed', 'a' );
		update_option( 'lorem_changed', 'a' );

		$before = Options::snapshot();

		$this->write_runtime_options( 3 );
		update_option( 'lorem_added', 'b' );
		update_option( 'lorem_changed', 'b' );
		delete_option( 'lorem_removed' );

		$diff = Options::diff( $before, Options::snapshot() );

		$this->assertSame( [ 'lorem_added' ], $diff['added'] );
		$this->assertSame( [ 'lorem_removed' ], $diff['removed'] );
		$this->assertSame( [ 'lorem_changed' ], $diff['changed'] );

		$report = Options::report( $diff );

		$this->assertSame( 'WARNING: 3 options changed during the dry run. Find what changed them before the real run.', $report[0] );
		$this->assertContains( 'Added: lorem_added', $report );
		$this->assertContains( 'Removed: lorem_removed', $report );
		$this->assertContains( 'Changed: lorem_changed', $report );
	}

	/**
	 * The snapshot reads every option, also past the first 500 rows.
	 *
	 * @return void
	 */
	public function test_snapshot_reads_every_row(): void {
		global $wpdb;

		for ( $i = 1; $i <= 600; $i++ ) {
			add_option( "lorem_option_{$i}", "value {$i}", '', false );
		}

		$snapshot = Options::snapshot();
		$count    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->assertCount( $count, $snapshot );
		$this->assertSame( md5( 'value 600' ), $snapshot['lorem_option_600'] );
	}

	/**
	 * The `runtime_options` site value adds patterns.
	 *
	 * @return void
	 */
	public function test_extra_runtime_patterns(): void {
		$this->assertFalse( Options::is_runtime( 'lorem_notice_dismissed' ) );
		$this->assertTrue( Options::is_runtime( 'lorem_notice_dismissed', [ 'lorem_notice_*' ] ) );
		$this->assertTrue( Options::is_runtime( '_transient_timeout_lorem' ) );
		$this->assertTrue( Options::is_runtime( '_site_transient_timeout_lorem' ) );
		$this->assertFalse( Options::is_runtime( 'crontab' ) );

		$diff = Options::diff( [ 'lorem_notice_a' => '1' ], [ 'lorem_notice_a' => '2' ], [ 'lorem_notice_*' ] );

		$this->assertSame( [], $diff['changed'] );
		$this->assertSame( [ 'lorem_notice_a' ], $diff['runtime'] );
	}

	/**
	 * The report shows at most 20 runtime options.
	 *
	 * @return void
	 */
	public function test_report_shortens_the_runtime_list(): void {
		$runtime = [];
		for ( $i = 1; $i <= 25; $i++ ) {
			$runtime[] = sprintf( '_transient_lorem_%02d', $i );
		}

		$report = Options::report(
			[
				'added'   => [],
				'removed' => [],
				'changed' => [],
				'runtime' => $runtime,
			]
		);

		$this->assertStringEndsWith( '_transient_lorem_20, and 5 more', $report[1] );
		$this->assertStringContainsString( '(25)', $report[1] );
	}
}
