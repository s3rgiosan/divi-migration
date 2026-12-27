<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Cutover\Maintenance;
use S3S\WP\DiviMigration\Leftovers\Catalog;
use S3S\WP\DiviMigration\Leftovers\Cleaner;
use S3S\WP\DiviMigration\Leftovers\Inventory;
use S3S\WP\DiviMigration\Leftovers\Scan;
use WP_CLI;

/**
 * Tests the `leftovers` report and the `cleanup` command: the groups, the
 * actions, the code scan and the deletion of each kind of data.
 */
class LeftoversTest extends TestCase {

	/**
	 * Folder that the code scan reads in a test.
	 *
	 * @var string
	 */
	private string $scan_dir = '';

	/**
	 * Theme root with a fake Divi theme and a child theme, or an empty string.
	 *
	 * @var string
	 */
	private string $theme_root = '';

	/**
	 * Post with Divi meta and a backup of its original content.
	 *
	 * @var int
	 */
	private int $post_id = 0;

	/**
	 * Adds Divi data of every kind, and points the code scan at an empty folder.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->scan_dir = trailingslashit( get_temp_dir() ) . 'divi-migration-scan-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->scan_dir );
		add_filter( 's3s_divi_migration_leftovers_scan_paths', fn() => [ $this->scan_dir ] );

		update_option( 'et_divi', [ 'divi_logo' => 'logo.png' ] );
		update_option( 'theme_mods_Divi', [ 'custom_logo' => 1 ] );
		update_option( 'et_bloom_options', [ 'optin_1' => [] ] );
		update_option( 'et_monarch_options', [ 'general' => [] ] );
		update_option( 'et_core_version', '4.9.11' );
		update_option( 'et_example_unlisted', 'value' );
		update_option( 'site_unrelated_option', 'value' );

		$this->post_id = self::factory()->post->create();
		update_post_meta( $this->post_id, '_et_pb_use_builder', 'on' );
		update_post_meta( $this->post_id, '_et_builder_module_features_cache', str_repeat( 'x', 100 ) );
		update_post_meta( $this->post_id, '_s3s_divi_migration_content', '[et_pb_section][/et_pb_section]' );
		update_post_meta( $this->post_id, '_unrelated_meta', 'value' );

		update_user_meta( 1, '_et_support_center_safe_mode', 'off' );

		self::factory()->post->create( [ 'post_type' => 'et_pb_layout' ] );

		register_taxonomy( 'layout_type', 'et_pb_layout' );
		wp_insert_term( 'Module', 'layout_type' );
		unregister_taxonomy( 'layout_type' );

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'et_pb_ab_cron' );

		wp_mkdir_p( WP_CONTENT_DIR . '/et-cache/1' );
		file_put_contents( WP_CONTENT_DIR . '/et-cache/1/et-core-unified-1.min.css', 'body{}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.
	}

	/**
	 * Removes the scan folder, the cache folder, the theme root and the filters.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wp_theme_directories;

		remove_all_filters( 's3s_divi_migration_leftovers' );
		remove_all_filters( 's3s_divi_migration_leftovers_scan_paths' );
		remove_all_filters( 's3s_divi_migration_leftovers_code_patterns' );
		wp_unschedule_hook( 'et_pb_ab_cron' );

		$this->delete_dir( $this->scan_dir );
		$this->delete_dir( WP_CONTENT_DIR . '/et-cache' );

		if ( '' !== $this->theme_root ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Removes the theme root that the test registered.
			$wp_theme_directories = array_values( array_diff( $wp_theme_directories, [ $this->theme_root ] ) );
			$this->delete_dir( $this->theme_root );
			$this->theme_root = '';
			wp_clean_themes_cache();
		}

		parent::tear_down();
	}

	/**
	 * Each stored name lands in the first group that lists it, and the
	 * backups are kept.
	 *
	 * @return void
	 */
	public function test_report_puts_each_name_in_its_group(): void {
		$items = $this->report_items();

		$this->assertSame( 'divi', $items['option:et_divi']['group'] );
		$this->assertSame( 'divi', $items['option:theme_mods_Divi']['group'] );
		$this->assertSame( 'bloom', $items['option:et_bloom_options']['group'] );
		$this->assertSame( 'monarch', $items['option:et_monarch_options']['group'] );
		$this->assertSame( 'et-core', $items['option:et_core_version']['group'] );
		$this->assertSame( 'other', $items['option:et_example_unlisted']['group'] );
		$this->assertSame( 'divi', $items['post_meta:_et_pb_use_builder']['group'] );
		$this->assertSame( 'et-core', $items['user_meta:_et_support_center_safe_mode']['group'] );
		$this->assertSame( 'divi', $items['post_type:et_pb_layout']['group'] );
		$this->assertSame( 1, $items['taxonomy:layout_type']['count'] );
		$this->assertSame( 1, $items['cron:et_pb_ab_cron']['count'] );
		$this->assertSame( 1, $items['path:et-cache']['count'] );
		$this->assertSame( 100, $items['post_meta:_et_builder_module_features_cache']['bytes'] );

		$this->assertSame( 'backup', $items['post_meta:_s3s_divi_migration_content']['group'] );
		$this->assertStringStartsWith( 'keep: reset and convert need it', $items['post_meta:_s3s_divi_migration_content']['action'] );
		$this->assertSame( 'delete', $items['option:et_divi']['action'] );

		$this->assertArrayNotHasKey( 'option:site_unrelated_option', $items );
		$this->assertArrayNotHasKey( 'post_meta:_unrelated_meta', $items );
	}

	/**
	 * An active plugin keeps its own group and the shared groups.
	 *
	 * @return void
	 */
	public function test_active_plugin_keeps_its_data(): void {
		update_option( 'active_plugins', [ 'bloom/bloom.php' ] );

		$items = $this->report_items();

		$this->assertSame( 'keep: bloom is active', $items['option:et_bloom_options']['action'] );
		$this->assertSame( 'keep: an Elegant Themes product is active: bloom', $items['option:et_core_version']['action'] );
		$this->assertSame( 'keep: an Elegant Themes product is active: bloom', $items['option:et_example_unlisted']['action'] );
		$this->assertSame( 'delete', $items['option:et_divi']['action'] );
		$this->assertSame( 'delete', $items['option:et_monarch_options']['action'] );
	}

	/**
	 * An active Divi child theme keeps the Divi data, and its theme mods
	 * join the Divi group.
	 *
	 * @return void
	 */
	public function test_active_divi_child_theme_keeps_divi_data(): void {
		$this->install_divi_child( 'divi-child' );
		switch_theme( 'divi-child' );
		update_option( 'theme_mods_divi-child', [ 'header' => 1 ] );

		$items = $this->report_items();

		$this->assertSame( 'divi', $items['option:theme_mods_divi-child']['group'] );
		$this->assertSame( 'keep: divi is active', $items['option:et_divi']['action'] );
		$this->assertSame( 'keep: divi is active', $items['post_type:et_pb_layout']['action'] );
	}

	/**
	 * A dry run lists the items and deletes nothing.
	 *
	 * @return void
	 */
	public function test_dry_run_deletes_nothing(): void {
		$this->command( 'cleanup', [], [ 'dry-run' => true ] );

		$this->assertStringStartsWith( 'Would delete', $this->messages( 'success' )[0] );
		$this->assertNotFalse( get_option( 'et_divi' ) );
		$this->assertSame( 'on', get_post_meta( $this->post_id, '_et_pb_use_builder', true ) );
		$this->assertDirectoryExists( WP_CONTENT_DIR . '/et-cache' );
	}

	/**
	 * A real run deletes every kind of Divi data, keeps the backups, and
	 * leaves other data alone.
	 *
	 * @return void
	 */
	public function test_cleanup_deletes_divi_data_and_keeps_backups(): void {
		$this->command(
			'cleanup',
			[],
			[
				'skip-export' => true,
				'yes'         => true,
			]
		);

		$this->assertNull( $this->halted );
		$this->assertStringStartsWith( 'Deleted', $this->messages( 'success' )[0] );

		foreach ( [ 'et_divi', 'theme_mods_Divi', 'et_bloom_options', 'et_monarch_options', 'et_core_version', 'et_example_unlisted' ] as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}

		wp_cache_flush();

		$this->assertSame( '', get_post_meta( $this->post_id, '_et_pb_use_builder', true ) );
		$this->assertSame( '', get_post_meta( $this->post_id, '_et_builder_module_features_cache', true ) );
		$this->assertSame( '', get_user_meta( 1, '_et_support_center_safe_mode', true ) );
		$this->assertSame(
			[],
			get_posts(
				[
					'post_type'   => 'et_pb_layout',
					'post_status' => 'any',
				]
			)
		);
		$this->assertSame( 0, $this->count_terms( 'layout_type' ) );
		$this->assertFalse( taxonomy_exists( 'layout_type' ) );
		$this->assertFalse( wp_next_scheduled( 'et_pb_ab_cron' ) );
		$this->assertDirectoryDoesNotExist( WP_CONTENT_DIR . '/et-cache' );

		$this->assertSame( '[et_pb_section][/et_pb_section]', get_post_meta( $this->post_id, '_s3s_divi_migration_content', true ) );
		$this->assertSame( 'value', get_option( 'site_unrelated_option' ) );
		$this->assertSame( 'value', get_post_meta( $this->post_id, '_unrelated_meta', true ) );
	}

	/**
	 * `--include-backup` deletes the backups too.
	 *
	 * @return void
	 */
	public function test_include_backup_deletes_backups(): void {
		$this->command(
			'cleanup',
			[],
			[
				'group'          => 'backup',
				'include-backup' => true,
				'skip-export'    => true,
				'yes'            => true,
			]
		);

		wp_cache_flush();

		$this->assertSame( '', get_post_meta( $this->post_id, '_s3s_divi_migration_content', true ) );
		$this->assertNotFalse( get_option( 'et_divi' ) );
	}

	/**
	 * Code that still uses Divi data stops a real run before it deletes
	 * anything. A dry run lists the items and ends with exit code 1.
	 *
	 * @return void
	 */
	public function test_code_hits_stop_the_cleanup(): void {
		file_put_contents( $this->scan_dir . '/functions.php', "<?php\n\$layout = get_post_meta( \$id, '_et_pb_page_layout', true );\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.

		try {
			$this->command(
				'cleanup',
				[],
				[
					'skip-export' => true,
					'yes'         => true,
				]
			);
			$this->fail( 'The cleanup did not stop.' );
		} catch ( \WP_CLI_Error $error ) {
			$this->assertStringContainsString( 'Nothing was deleted', $error->getMessage() );
		}

		$this->assertNotFalse( get_option( 'et_divi' ) );
		$this->assertSame( $this->scan_dir . '/functions.php:2', WP_CLI::$rows[0]['place'] );

		$this->assert_dry_run_stops( 'A real run stops here' );
	}

	/**
	 * Checks that a dry run warns, lists the items, and ends with exit code 1
	 * and no success message.
	 *
	 * @param string $warning Part of the expected warning.
	 * @return void
	 */
	private function assert_dry_run_stops( string $warning ): void {
		$this->command( 'cleanup', [], [ 'dry-run' => true ] );
		$this->assertSame( 1, $this->halted );

		$warnings = implode( "\n", $this->messages( 'warning' ) );

		$this->assertStringContainsString( $warning, $warnings );
		$this->assertStringContainsString( 'A real run would stop and delete nothing.', $warnings );
		$this->assertSame( [], $this->messages( 'success' ) );
		$this->assertContains( 'delete', array_column( WP_CLI::$rows, 'action' ) );
		$this->assertNotFalse( get_option( 'et_divi' ) );
	}

	/**
	 * A real run needs an export or `--skip-export`, and not both.
	 *
	 * @return void
	 */
	public function test_real_run_needs_an_export_choice(): void {
		$this->assert_error( 'Pass --export=<file>', [ 'yes' => true ] );
		$this->assert_error(
			'not both',
			[
				'export'      => '/tmp/x.sql',
				'skip-export' => true,
				'yes'         => true,
			]
		);
		$this->assertNotFalse( get_option( 'et_divi' ) );
	}

	/**
	 * An unknown group stops the command.
	 *
	 * @return void
	 */
	public function test_unknown_group_stops(): void {
		$this->assert_error(
			'Unknown group: nope',
			[
				'group'   => 'divi,nope',
				'dry-run' => true,
			]
		);
	}

	/**
	 * The filter adds a group, and the catalog drops names it cannot read.
	 *
	 * @return void
	 */
	public function test_filter_adds_a_group_and_drops_invalid_names(): void {
		update_option( 'acme_divi_settings', 'value' );

		add_filter(
			's3s_divi_migration_leftovers',
			function ( array $groups ) {
				$groups['acme'] = [
					'label'   => 'Acme Divi plugin',
					'product' => 'acme',
					'option'  => [ 'acme_divi_*' ],
					'table'   => [ 'acme_*', 'acme; DROP' ],
					'path'    => [ '../outside' ],
				];

				return $groups;
			}
		);

		$groups = Catalog::groups();

		$this->assertSame( [ 'acme_divi_*' ], $groups['acme']['option'] );
		$this->assertArrayNotHasKey( 'table', $groups['acme'] );
		$this->assertArrayNotHasKey( 'path', $groups['acme'] );

		$items = $this->report_items();

		$this->assertSame( 'acme', $items['option:acme_divi_settings']['group'] );
		$this->assertSame( 'delete', $items['option:acme_divi_settings']['action'] );
	}

	/**
	 * The code patterns find Divi names, functions and selectors, and leave
	 * common class names alone.
	 *
	 * @return void
	 */
	public function test_code_patterns(): void {
		$lines = [
			"get_post_meta( \$id, '_et_pb_page_layout', true );",
			"\$value = et_get_option( 'divi_logo' );",
			'.et_pb_row { width: 80%; }',
			'#main-content .container { padding: 0; }',
			"get_terms( [ 'taxonomy' => 'layout_category' ] );",
			'.content-area { margin: 0; }',
			'.site-main { margin: 0; }',
		];

		file_put_contents( $this->scan_dir . '/sample.php', implode( "\n", $lines ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.

		$hit_lines = array_unique( array_column( Scan::run( [ $this->scan_dir ], Catalog::code_patterns() ), 'line' ) );

		$this->assertSame( [ 1, 2, 3, 4, 5 ], array_values( $hit_lines ) );
	}

	/**
	 * The scan skips dependency and hidden folders, and files it does not read.
	 *
	 * @return void
	 */
	public function test_scan_skips_dependency_and_hidden_folders(): void {
		foreach ( [ 'node_modules/pkg', 'vendor/pkg', '.cache', 'src' ] as $dir ) {
			wp_mkdir_p( "{$this->scan_dir}/{$dir}" );
			file_put_contents( "{$this->scan_dir}/{$dir}/style.css", '.et_pb_row {}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.
		}

		file_put_contents( "{$this->scan_dir}/src/notes.txt", '.et_pb_row {}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.

		$this->assertSame( [ "{$this->scan_dir}/src/style.css" ], Scan::files( $this->scan_dir ) );
	}

	/**
	 * A meta key whose rows stay after the delete counts as a failure, and
	 * the command ends with exit code 1.
	 *
	 * @return void
	 */
	public function test_meta_left_after_delete_is_a_failure(): void {
		$keep = fn( $check, $object_id, $meta_key ) => '_et_pb_use_builder' === $meta_key ? false : $check;
		add_filter( 'delete_post_metadata', $keep, 10, 3 );

		$this->command(
			'cleanup',
			[],
			[
				'skip-export' => true,
				'yes'         => true,
			]
		);

		remove_filter( 'delete_post_metadata', $keep, 10 );

		$this->assertSame( 1, $this->halted );
		$this->assertStringContainsString( 'Failed: post_meta _et_pb_use_builder: 1 of 1 rows were not deleted', implode( "\n", $this->messages( 'warning' ) ) );
		$this->assertSame( 'on', get_post_meta( $this->post_id, '_et_pb_use_builder', true ) );
		$this->assertFalse( get_option( 'et_divi' ) );
	}

	/**
	 * On a multisite network, user meta stays, because every site shares it.
	 *
	 * @return void
	 */
	public function test_network_keeps_user_meta(): void {
		$group = Catalog::groups()['et-core'];
		$item  = [ 'kind' => 'user_meta' ];

		$this->assertSame( 'user meta is shared by every site of the network', Catalog::item_keep_reason( $item, $group, [], false, true ) );
		$this->assertSame( '', Catalog::item_keep_reason( $item, $group, [], false, false ) );
		$this->assertSame( '', Catalog::item_keep_reason( [ 'kind' => 'option' ], $group, [], false, true ) );
	}

	/**
	 * The scan reads symlinked folders once, and a link back to a folder
	 * above does not loop.
	 *
	 * @return void
	 */
	public function test_scan_follows_symlinked_folders(): void {
		$outside = $this->scan_dir . '-linked';
		wp_mkdir_p( $outside );
		file_put_contents( "{$outside}/style.css", '.et_pb_row {}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.
		symlink( $outside, "{$this->scan_dir}/linked" );
		symlink( $this->scan_dir, "{$this->scan_dir}/loop" );

		try {
			$this->assertSame( [ "{$this->scan_dir}/linked/style.css" ], Scan::files( $this->scan_dir ) );
		} finally {
			$this->delete_dir( $outside );
		}
	}

	/**
	 * The export file check resolves the folder, so `..` or a symlink cannot
	 * place the export inside the WordPress directory.
	 *
	 * @return void
	 */
	public function test_export_inside_wordpress_is_refused(): void {
		$link = $this->scan_dir . '-export';
		symlink( untrailingslashit( ABSPATH ), $link );

		try {
			foreach ( [ '/..' . untrailingslashit( ABSPATH ) . '/leftovers.sql', "{$link}/leftovers.sql" ] as $file ) {
				$this->assert_error(
					'where the web server can serve it',
					[
						'export' => $file,
						'yes'    => true,
					]
				);
			}
		} finally {
			unlink( $link ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Temporary test link.
		}

		$this->assertFileDoesNotExist( ABSPATH . 'leftovers.sql' );
		$this->assertNotFalse( get_option( 'et_divi' ) );
	}

	/**
	 * A real run stops while a post still holds Divi shortcodes, a dry run
	 * warns, and `--allow-divi-content` passes.
	 *
	 * @return void
	 */
	public function test_divi_content_stops_the_cleanup(): void {
		$id = $this->insert_post( '[et_pb_section][/et_pb_section]' );
		$this->insert_post( '[et_pb_section][/et_pb_section]', 0, 'et_pb_layout' );
		$this->set_post_fields( $this->insert_post( '[et_pb_section][/et_pb_section]' ), [ 'post_status' => 'trash' ] );

		$this->assert_error(
			"1 posts still hold Divi shortcodes (first IDs: {$id}).",
			[
				'skip-export' => true,
				'yes'         => true,
			]
		);
		$this->assertNotFalse( get_option( 'et_divi' ) );

		$this->assert_dry_run_stops( "first IDs: {$id}" );

		$this->command(
			'cleanup',
			[],
			[
				'allow-divi-content' => true,
				'dry-run'            => true,
			]
		);
		$this->assertStringStartsWith( 'Would delete', $this->messages( 'success' )[0] );

		// A run without the Divi group does not check.
		$this->command(
			'cleanup',
			[],
			[
				'group'       => 'bloom',
				'skip-export' => true,
				'yes'         => true,
			]
		);
		$this->assertFalse( get_option( 'et_bloom_options' ) );

		$this->command(
			'cleanup',
			[],
			[
				'allow-divi-content' => true,
				'skip-export'        => true,
				'yes'                => true,
			]
		);
		$this->assertFalse( get_option( 'et_divi' ) );
	}

	/**
	 * A real run lists the items that it deletes, also with `--yes`.
	 *
	 * @return void
	 */
	public function test_real_run_lists_the_items(): void {
		$this->command(
			'cleanup',
			[],
			[
				'skip-export' => true,
				'yes'         => true,
			]
		);

		$this->assertContains( 'et_example_unlisted', array_column( WP_CLI::$rows, 'name' ) );
		$this->assertSame( [ 'delete' ], array_values( array_unique( array_column( WP_CLI::$rows, 'action' ) ) ) );
	}

	/**
	 * On a network, the folders that every site shares stay. A folder in the
	 * uploads directory of the site does not.
	 *
	 * @return void
	 */
	public function test_network_keeps_shared_folders(): void {
		$group  = Catalog::groups()['divi'];
		$shared = [
			'kind' => 'path',
			'name' => 'et-cache',
		];
		$own    = [
			'kind' => 'path',
			'name' => 'uploads/et_temp',
		];

		$this->assertSame( 'this folder is shared by every site of the network', Catalog::item_keep_reason( $shared, $group, [], false, true ) );
		$this->assertSame( '', Catalog::item_keep_reason( $shared, $group, [], false, false ) );
		$this->assertSame( '', Catalog::item_keep_reason( $own, $group, [], false, true ) );
		$this->assertSame( wp_upload_dir( null, false )['basedir'] . '/et_temp', Inventory::path( 'uploads/et_temp' ) );
	}

	/**
	 * The maintenance option with the value 0 is not a leftover.
	 *
	 * @return void
	 */
	public function test_report_leaves_out_the_idle_maintenance_option(): void {
		update_option( Maintenance::OPTION, 0 );
		$this->assertArrayNotHasKey( 'option:' . Maintenance::OPTION, $this->report_items() );

		update_option( Maintenance::OPTION, 100 );
		$this->assertArrayHasKey( 'option:' . Maintenance::OPTION, $this->report_items() );
	}

	/**
	 * The deletion of many posts and terms flushes the runtime cache.
	 *
	 * @return void
	 */
	public function test_deletion_flushes_the_runtime_cache(): void {
		self::factory()->post->create_many( 99, [ 'post_type' => 'et_pb_layout' ] );

		register_taxonomy( 'layout_type', 'et_pb_layout' );
		for ( $n = 1; $n < 100; $n++ ) {
			wp_insert_term( "Lorem {$n}", 'layout_type' );
		}
		unregister_taxonomy( 'layout_type' );

		$items = [
			'post_type' => 'et_pb_layout',
			'taxonomy'  => 'layout_type',
		];

		foreach ( $items as $kind => $name ) {
			wp_cache_set( 'sentinel', 'lorem', 's3s-test' );

			$this->assertSame(
				100,
				Cleaner::delete(
					[
						'kind'  => $kind,
						'name'  => $name,
						'count' => 100,
					]
				)
			);
			$this->assertFalse( wp_cache_get( 'sentinel', 's3s-test' ), $kind );
		}
	}

	/**
	 * The export runs on this site, creates a private file, and leaves no
	 * partial file when it fails.
	 *
	 * @return void
	 */
	public function test_export_runs_on_this_site_with_a_private_file(): void {
		$file  = $this->scan_dir . '-export.sql';
		$umask = umask();
		$seen  = [];
		$code  = 1;

		WP_CLI::$config = [
			'path' => '/srv/site',
			'url'  => 'https://example.com',
		];
		WP_CLI::$runner = function () use ( $file, &$seen, &$code ): array {
			$seen[] = [ WP_CLI::$commands[0], umask() ];
			file_put_contents( $file, 'partial' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.

			return [ 'return_code' => $code ];
		};

		try {
			$this->assert_error(
				'The database export failed',
				[
					'export' => $file,
					'yes'    => true,
				]
			);
			$this->assertFileDoesNotExist( $file );
			$this->assertSame( $umask, umask() );
			$this->assertStringStartsWith( "--url='https://example.com' --path='/srv/site' db export ", $seen[0][0] );
			$this->assertSame( 0077, $seen[0][1] );
			$this->assertNotFalse( get_option( 'et_divi' ) );

			$code = 0;
			$this->command(
				'cleanup',
				[],
				[
					'export' => $file,
					'yes'    => true,
				]
			);
			$this->assertSame( 0600, fileperms( $file ) & 0777 );
			$this->assertFalse( get_option( 'et_divi' ) );
		} finally {
			WP_CLI::$config = [];
			WP_CLI::$runner = null;
			wp_delete_file( $file );
		}
	}

	/**
	 * The export file check covers the home directory above WordPress.
	 *
	 * @return void
	 */
	public function test_export_inside_the_home_root_is_refused(): void {
		update_option( 'home', 'http://example.org' );
		update_option( 'siteurl', 'http://example.org/' . basename( ABSPATH ) );

		$this->assert_error(
			'where the web server can serve it',
			[
				'export' => dirname( ABSPATH ) . '/leftovers.sql',
				'yes'    => true,
			]
		);
		$this->assertSame( [], WP_CLI::$commands );
	}

	/**
	 * Runs the report as JSON and returns its items by `kind:name`.
	 *
	 * @return array<string, array>
	 */
	private function report_items(): array {
		$this->command( 'leftovers', [], [ 'format' => 'json' ] );

		$report = json_decode( $this->messages( 'line' )[0], true );
		$items  = [];

		foreach ( $report['items'] as $item ) {
			$items[ "{$item['kind']}:{$item['name']}" ] = $item;
		}

		return $items;
	}

	/**
	 * Runs `cleanup` and checks that it stops with a message.
	 *
	 * @param string $message    Text the error contains.
	 * @param array  $assoc_args Associative arguments.
	 * @return void
	 */
	private function assert_error( string $message, array $assoc_args ): void {
		try {
			$this->command( 'cleanup', [], $assoc_args );
			$this->fail( "The cleanup did not stop with: {$message}" );
		} catch ( \WP_CLI_Error $error ) {
			$this->assertStringContainsString( $message, $error->getMessage() );
		}
	}

	/**
	 * Installs a fake Divi theme and a child theme of it, until the end of the test.
	 *
	 * @param string $child Child theme stylesheet.
	 * @return void
	 */
	private function install_divi_child( string $child ): void {
		$this->theme_root = trailingslashit( get_temp_dir() ) . 'divi-migration-child-' . wp_generate_password( 8, false );

		wp_mkdir_p( "{$this->theme_root}/Divi" );
		wp_mkdir_p( "{$this->theme_root}/{$child}" );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test files.
		file_put_contents( "{$this->theme_root}/Divi/style.css", "/*\nTheme Name: Divi\nVersion: 4.9.11\n*/\n" );
		file_put_contents( "{$this->theme_root}/Divi/index.php", "<?php\n" );
		file_put_contents( "{$this->theme_root}/{$child}/style.css", "/*\nTheme Name: Divi child\nTemplate: Divi\n*/\n" );
		// phpcs:enable

		register_theme_directory( $this->theme_root );
		wp_clean_themes_cache();
	}

	/**
	 * Counts the terms of a taxonomy in the database.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private function count_terms( string $taxonomy ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes a folder and its files.
	 *
	 * @param string $dir Folder.
	 * @return void
	 */
	private function delete_dir( string $dir ): void {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}

		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );

		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- Temporary test files.
			$file->isDir() && ! $file->isLink() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}

		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Temporary test folder.
	}
}
