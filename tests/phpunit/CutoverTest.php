<?php

namespace S3S\WP\DiviMigration\Tests;

use InvalidArgumentException;
use S3S\WP\DiviMigration\Cutover\Config;
use S3S\WP\DiviMigration\Cutover\Cutover;
use S3S\WP\DiviMigration\Cutover\Log;
use S3S\WP\DiviMigration\Cutover\Maintenance;
use S3S\WP\DiviMigration\Cutover\Options;
use ReflectionMethod;
use ReflectionProperty;
use WP_CLI;
use WP_CLI_Halt;

/**
 * Tests the parts of the cutover that run without WP-CLI processes: the site
 * values, the log cleaning, the converter report counts, the log directory
 * checks, the global parameters and the resumed widget check.
 */
class CutoverTest extends TestCase {

	/**
	 * Site values with only the required keys.
	 *
	 * @var array
	 */
	const MINIMAL = [
		'old_theme' => 'old-theme',
		'new_theme' => 'new-theme',
		'map'       => '/srv/site/map.json',
	];

	/**
	 * Removes the config filters that a test added.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 's3s_divi_migration_cutover_config' );
		parent::tear_down();
	}

	/**
	 * Required values only: the lists get their defaults.
	 *
	 * @return void
	 */
	public function test_config_fills_defaults(): void {
		$config = Config::normalize( self::MINIMAL );

		$this->assertSame( 'old-theme', $config['old_theme'] );
		$this->assertSame( [], $config['plugins'] );
		$this->assertSame( [], $config['required_files'] );
		$this->assertSame( Config::BUILDER_TYPES, $config['builder_types'] );
		$this->assertSame( [], $config['classic_types'] );
		$this->assertSame( [], $config['page_template_ids'] );
		$this->assertSame( '', $config['form_shortcode'] );
		$this->assertSame( '', $config['verification_option'] );
		$this->assertFalse( $config['include_classic_editor_types'] );
		$this->assertSame( [], $config['runtime_options'] );
	}

	/**
	 * The classic editor types value takes a bool and refuses other types.
	 *
	 * @return void
	 */
	public function test_config_include_classic_editor_types(): void {
		$config = Config::normalize( self::MINIMAL + [ 'include_classic_editor_types' => true ] );

		$this->assertTrue( $config['include_classic_editor_types'] );

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'include_classic_editor_types must be true or false' );
		Config::normalize( self::MINIMAL + [ 'include_classic_editor_types' => 'yes' ] );
	}

	/**
	 * The filter gives the values.
	 *
	 * @return void
	 */
	public function test_config_reads_filter(): void {
		add_filter(
			's3s_divi_migration_cutover_config',
			fn() => self::MINIMAL + [
				'page_template_ids' => [ 12, '34' ],
				'page_template'     => 'page-with-title',
			]
		);

		$config = Config::from_filter();

		$this->assertSame( [ 12, 34 ], $config['page_template_ids'] );
		$this->assertSame( 'page-with-title', $config['page_template'] );
	}

	/**
	 * Every problem is named in one message.
	 *
	 * @return void
	 */
	public function test_config_names_every_problem(): void {
		try {
			Config::normalize(
				[
					'map'               => 'relative/map.json',
					'plugins'           => 'ws-form',
					'page_template_ids' => [ 12 ],
				]
			);
			$this->fail( 'No exception.' );
		} catch ( InvalidArgumentException $e ) {
			$message = $e->getMessage();
			$this->assertStringContainsString( 'old_theme is required', $message );
			$this->assertStringContainsString( 'new_theme is required', $message );
			$this->assertStringContainsString( 'plugins must be a list of strings', $message );
			$this->assertStringContainsString( 'page_template is required when page_template_ids is set', $message );
			$this->assertStringContainsString( 'map must be an absolute path', $message );
		}
	}

	/**
	 * A page ID that is not a positive number fails.
	 *
	 * @return void
	 */
	public function test_config_rejects_bad_page_ids(): void {
		$this->expectException( InvalidArgumentException::class );
		Config::normalize(
			self::MINIMAL + [
				'page_template_ids' => [ 'abc' ],
				'page_template'     => 'x',
			]
		);
	}

	/**
	 * Both quote styles of a content attribute lose their value.
	 *
	 * @return void
	 */
	public function test_redact_hides_content_values(): void {
		$text = '<meta name="google-site-verification" content="abc123"> <meta content=\'xyz\'>';

		$this->assertSame( '<meta name="google-site-verification" content="[redacted]"> <meta content=\'[redacted]\'>', Log::redact( $text ) );
	}

	/**
	 * The login is replaced only where it is a whole word.
	 *
	 * @return void
	 */
	public function test_scrub_login_matches_whole_words(): void {
		$this->assertSame( 'user <admin> runs wp-admin as administrator', Log::scrub_login( 'user admin runs wp-admin as administrator', 'admin' ) );
		$this->assertSame( '<admin> <admin>', Log::scrub_login( 'admin admin', 'admin' ) );
		$this->assertSame( 'id=<admin>.', Log::scrub_login( 'id=a.b+c.', 'a.b+c' ) );
		$this->assertSame( 'text', Log::scrub_login( 'text', '' ) );
	}

	/**
	 * The report rows are counted by status and fallback.
	 *
	 * @return void
	 */
	public function test_count_rows(): void {
		$rows = [
			[
				'status'   => 'converted',
				'fallback' => '',
			],
			[
				'status'   => 'converted',
				'fallback' => 'et_pb_code',
			],
			[ 'status' => 'skipped: no block editor' ],
			[ 'status' => 'skipped (map)' ],
			[ 'status' => 'failed: parse error' ],
			'not a row',
		];

		$this->assertSame(
			[
				'converted' => 2,
				'skipped'   => 2,
				'failed'    => 1,
				'fallback'  => 1,
			],
			Cutover::count_rows( $rows )
		);
	}

	/**
	 * A path is inside a directory only below a whole path segment.
	 *
	 * @return void
	 */
	public function test_is_inside(): void {
		$this->assertTrue( Cutover::is_inside( '/var/www/html', '/var/www/html/' ) );
		$this->assertTrue( Cutover::is_inside( '/var/www/html/logs', '/var/www/html' ) );
		$this->assertFalse( Cutover::is_inside( '/var/www/html-logs', '/var/www/html' ) );
		$this->assertFalse( Cutover::is_inside( '/home/user/logs', '/var/www/html' ) );
	}

	/**
	 * The first root that holds the path is returned. Empty roots are skipped.
	 *
	 * @return void
	 */
	public function test_inside_root(): void {
		$roots = [ '/srv/site/wordpress/', '', '/srv/content', '/srv/site/' ];

		$this->assertSame( '/srv/site/wordpress', Cutover::inside_root( '/srv/site/wordpress/logs', $roots ) );
		$this->assertSame( '/srv/content', Cutover::inside_root( '/srv/content/cutover', $roots ) );
		$this->assertSame( '/srv/site', Cutover::inside_root( '/srv/site/cutover', $roots ) );
		$this->assertNull( Cutover::inside_root( '/home/deploy/cutover', $roots ) );
		$this->assertNull( Cutover::inside_root( '/srv/site-logs', $roots ) );
	}

	/**
	 * A WordPress in its own directory has its home directory above ABSPATH.
	 *
	 * @return void
	 */
	public function test_home_root(): void {
		$this->assertSame( '/srv/site/', Cutover::home_root( 'https://example.com', 'https://example.com/wordpress', '/srv/site/wordpress/' ) );
		$this->assertSame( '/srv/site/', Cutover::home_root( 'http://example.com/', 'https://EXAMPLE.com/wp/core/', '/srv/site/wp/core/' ) );
		$this->assertSame( '/srv/site/', Cutover::home_root( 'https://example.com', 'https://example.com', '/srv/site' ) );
		$this->assertSame( '/srv/site/core/', Cutover::home_root( 'https://example.com', 'https://example.com/wordpress', '/srv/site/core/' ) );
		$this->assertSame( '/srv/site/', Cutover::home_root( 'https://example.com', 'https://other.example/wordpress', '/srv/site/' ) );
		$this->assertSame( '/srv/site/', Cutover::home_root( '', 'https://example.com/wordpress', '/srv/site/' ) );
	}

	/**
	 * A log directory that exists must have no group or other bits and belong
	 * to the user.
	 *
	 * @return void
	 */
	public function test_dir_is_private(): void {
		$this->assertTrue( Cutover::dir_is_private( 040700, 1000, 1000 ) );
		$this->assertTrue( Cutover::dir_is_private( 040700, 1000, null ) );
		$this->assertFalse( Cutover::dir_is_private( 041777, 0, 0 ) );
		$this->assertFalse( Cutover::dir_is_private( 040750, 1000, 1000 ) );
		$this->assertFalse( Cutover::dir_is_private( 040701, 1000, 1000 ) );
		$this->assertFalse( Cutover::dir_is_private( 040700, 1000, 0 ) );
	}

	/**
	 * Only url, path and user are used, empty values are skipped, and every
	 * value is escaped.
	 *
	 * @return void
	 */
	public function test_global_args(): void {
		$config = [
			'url'          => 'https://shop.example.com',
			'path'         => '',
			'user'         => 7,
			'skip-plugins' => 'bloom',
			'require'      => [ '/srv/extra.php' ],
		];

		$this->assertSame( "--url='https://shop.example.com' --user='7'", Cutover::global_args( $config ) );
		$this->assertSame( "--path='/srv/it'\''s site'", Cutover::global_args( [ 'path' => "/srv/it's site" ] ) );
		$this->assertSame(
			'',
			Cutover::global_args(
				[
					'url'  => null,
					'path' => false,
					'user' => true,
				]
			)
		);
	}

	/**
	 * The newest time-stamped file is returned.
	 *
	 * @return void
	 */
	public function test_latest_file(): void {
		$files = [
			'/logs/sidebars-widgets-before-20261219-101500.json',
			'/logs/sidebars-widgets-before-20261220-090000.json',
			'/logs/sidebars-widgets-before-20261219-235959.json',
		];

		$this->assertSame( '/logs/sidebars-widgets-before-20261220-090000.json', Cutover::latest_file( $files ) );
		$this->assertNull( Cutover::latest_file( [] ) );
	}

	/**
	 * The resumed widget check reports a missing, changed or equal snapshot.
	 *
	 * @return void
	 */
	public function test_compare_widgets(): void {
		$this->assertSame( 'missing', Cutover::compare_widgets( null, '{"sidebar-1":[]}' ) );
		$this->assertSame( 'same', Cutover::compare_widgets( "{\"sidebar-1\":[]}\n", '{"sidebar-1":[]}' ) );
		$this->assertSame( 'changed', Cutover::compare_widgets( '{"sidebar-1":["text-2"]}', '{"sidebar-1":[]}' ) );
	}

	/**
	 * A dry run that stops after its option snapshot logs the option check
	 * before it halts.
	 *
	 * @return void
	 */
	public function test_dry_run_stop_logs_the_option_check(): void {
		$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'dry_run' => true ], 'admin', 1 );

		$this->set_private( $cutover, 'options_before', Options::snapshot() );
		$this->set_private( $cutover, 'options_taken', true );

		try {
			$this->call_stop( $cutover );
			$this->fail( 'stop() must halt.' );
		} catch ( WP_CLI_Halt $halt ) {
			$this->assertSame( 1, $halt->exit_code );
		}

		$this->assertContains( [ 'log', '== Option check ==' ], WP_CLI::$messages );
	}

	/**
	 * A stop before the option snapshot, or in a real run, logs no option
	 * check.
	 *
	 * @return void
	 */
	public function test_stop_without_a_snapshot_logs_no_option_check(): void {
		foreach ( [ true, false ] as $dry_run ) {
			WP_CLI::reset();

			$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'dry_run' => $dry_run ], 'admin', 1 );

			try {
				$this->call_stop( $cutover );
			} catch ( WP_CLI_Halt $halt ) {
				$this->assertSame( 1, $halt->exit_code );
			}

			$this->assertNotContains( [ 'log', '== Option check ==' ], WP_CLI::$messages );
		}
	}

	/**
	 * The database export keeps emoji, also with DB_CHARSET `utf8`.
	 *
	 * @return void
	 */
	public function test_export_uses_utf8mb4(): void {
		$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'dry_run' => true ], 'admin', 1 );

		( new ReflectionMethod( $cutover, 'step_1' ) )->invoke( $cutover );

		$this->assertMatchesRegularExpression( '/would run: wp db export \S+\.sql --default-character-set=utf8mb4$/m', implode( "\n", array_column( WP_CLI::$messages, 1 ) ) );
	}

	/**
	 * Visitors do not see the site from step 5 to the end of step 8, or after
	 * a stop between them. A dry run hides nothing.
	 *
	 * @return void
	 */
	public function test_site_is_hidden_while_the_content_is_not_converted(): void {
		$hidden = function ( bool $dry_run ): array {
			$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'dry_run' => $dry_run ], 'admin', 1 );
			$steps   = [];

			for ( $step = 1; $step <= Cutover::LAST_STEP; $step++ ) {
				( new ReflectionMethod( $cutover, 'set_visibility' ) )->invoke( $cutover, $step );

				if ( Maintenance::is_on() ) {
					$steps[] = $step;
				}
			}

			return $steps;
		};

		$this->assertSame( [], $hidden( true ) );
		$this->assertSame( [ 5, 6, 7, 8 ], $hidden( false ) );

		Maintenance::start();

		try {
			$this->call_stop( new Cutover( Config::normalize( self::MINIMAL ), [], 'admin', 1 ) );
		} catch ( WP_CLI_Halt $halt ) {
			$this->assertSame( 1, $halt->exit_code );
		}

		$this->assertTrue( Maintenance::is_on() );
		$this->assertStringContainsString( 'wp option delete ' . Maintenance::OPTION, implode( "\n", array_column( WP_CLI::$messages, 1 ) ) );
	}

	/**
	 * The maintenance page has status 503. Administrators see the site, and
	 * the page ends by itself.
	 *
	 * @return void
	 */
	public function test_maintenance_page(): void {
		$status = null;

		add_filter(
			'wp_die_handler',
			function () use ( &$status ) {
				return function ( $message, $title, $args ) use ( &$status ): void {
					$status = $args['response'];
				};
			}
		);

		$request = function () use ( &$status ): ?int {
			$status = null;
			( new Maintenance() )->show();

			return $status;
		};

		$this->assertSame( 0, has_action( 'template_redirect', [ $this->maintenance_module(), 'show' ] ) );
		$this->assertNull( $request() );

		Maintenance::start();
		$this->assertSame( 503, $request() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertNull( $request() );

		wp_set_current_user( 0 );
		update_option( Maintenance::OPTION, time() - 1 );
		$this->assertNull( $request() );
	}

	/**
	 * Activation adds the autoloaded option with 0, and stop() keeps it.
	 *
	 * @return void
	 */
	public function test_maintenance_option_stays_with_zero(): void {
		delete_option( Maintenance::OPTION );
		do_action( 'activate_' . S3S_DIVI_MIGRATION_BASENAME );

		$this->assertSame( '0', (string) get_option( Maintenance::OPTION ) );
		$this->assertArrayHasKey( Maintenance::OPTION, wp_load_alloptions() );
		$this->assertFalse( Maintenance::stop() );

		Maintenance::start();
		Maintenance::activate();
		$this->assertTrue( Maintenance::is_on() );
		$this->assertTrue( Maintenance::stop() );
		$this->assertSame( '0', (string) get_option( Maintenance::OPTION ) );
	}

	/**
	 * A long `convert` renews the page when it is on, and does not start it.
	 *
	 * @return void
	 */
	public function test_convert_renews_the_maintenance_page(): void {
		$id    = $this->insert_post( 'Lorem ipsum.' );
		$ids   = array_fill( 0, 101, (string) $id );
		$flags = [
			'dry-run' => true,
			'status'  => 'publish',
			'format'  => 'table',
		];

		delete_option( Maintenance::OPTION );
		$this->command( 'convert', $ids, $flags );
		$this->assertFalse( get_option( Maintenance::OPTION ) );

		update_option( Maintenance::OPTION, time() + 30 );
		$this->command( 'convert', $ids, $flags );
		$this->assertGreaterThan( time() + 60, (int) get_option( Maintenance::OPTION ) );
	}

	/**
	 * The screen and the log get no line of the integration code, and keep
	 * the messages on STDERR.
	 *
	 * @return void
	 */
	public function test_site_output_hides_the_integration_code(): void {
		$cutover = new Cutover( Config::normalize( self::MINIMAL ), [], 'admin', 1 );
		$dir     = $this->log_dir();
		$this->set_private( $cutover, 'log_dir', $dir );

		WP_CLI::$runner = function ( string $command ): array {
			preg_match( "/2>'([^']+)'/", $command, $matches );
			file_put_contents( $matches[1], "Warning: Lorem warning.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The test double writes STDERR.

			return [ 'stdout' => "Lorem setting saved.\nMove this divi_integration_head code by hand:\n<script>\nvar exampleKey = 'lorem';\n</script>\n" ];
		};

		try {
			( new ReflectionMethod( $cutover, 'convert_site' ) )->invoke( $cutover, '--map=/srv/site/map.json' );
		} finally {
			WP_CLI::$runner = null;
			$this->remove_directory( $dir );
		}

		$log = implode( "\n", array_column( WP_CLI::$messages, 1 ) );

		$this->assertStringContainsString( 'Lorem setting saved.', $log );
		$this->assertStringContainsString( 'Move this divi_integration_head code by hand:', $log );
		$this->assertStringContainsString( 'Warning: Lorem warning.', $log );
		$this->assertStringNotContainsString( 'exampleKey', $log );
	}

	/**
	 * `site` skips the verification tag only when step 10 copies its token.
	 *
	 * @return void
	 */
	public function test_site_skips_the_verification_tag_for_step_10(): void {
		$dir = $this->log_dir();

		try {
			foreach ( [ '' => false, 'example_option' => true ] as $option => $skips ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				WP_CLI::reset();

				$cutover = new Cutover( Config::normalize( [ 'verification_option' => $option ] + self::MINIMAL ), [], 'admin', 1 );
				$this->set_private( $cutover, 'log_dir', $dir );
				( new ReflectionMethod( $cutover, 'convert_site' ) )->invoke( $cutover, '--map=/srv/site/map.json' );

				$this->assertSame( $skips, str_contains( implode( "\n", WP_CLI::$commands ), '--skip-verification-tag' ) );
			}
		} finally {
			$this->remove_directory( $dir );
		}
	}

	/**
	 * `--skip-convert-check` skips the dry pass of a real run.
	 *
	 * @return void
	 */
	public function test_skip_convert_check(): void {
		WP_CLI::$runner = fn( string $command ) => [ 'stdout' => str_contains( $command, "'convert'" ) ? '[]' : '' ];
		$dir            = $this->log_dir();

		try {
			foreach ( [ false, true ] as $skip ) {
				WP_CLI::reset();

				$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'skip_convert_check' => $skip ], 'admin', 1 );
				$this->set_private( $cutover, 'log_dir', $dir );
				( new ReflectionMethod( $cutover, 'step_8' ) )->invoke( $cutover );

				$this->assertCount( $skip ? 0 : 1, preg_grep( "/'--dry-run'/", WP_CLI::$commands ) );
				$this->assertCount( $skip ? 1 : 2, preg_grep( "/'convert'/", WP_CLI::$commands ) );
			}
		} finally {
			WP_CLI::$runner = null;
			Maintenance::stop();
			$this->remove_directory( $dir );
		}
	}

	/**
	 * A run that needs `wp eval` stops in the preconditions when it fails. A
	 * run that needs no such step does not call it.
	 *
	 * @return void
	 */
	public function test_preconditions_check_wp_eval(): void {
		$config = [ 'old_theme' => get_stylesheet() ] + self::MINIMAL;
		$option = [ 'verification_option' => 'example_option' ];
		$cases  = [
			'first step'              => [ $config, 1, true ],
			'first step, dry run'     => [ $config, 1, true, true ],
			'step 3, no option'       => [ $config, 3, false ],
			'step 10, with an option' => [ $config + $option, 10, true ],
			'step 11, with an option' => [ $config + $option, 11, false ],
		];

		WP_CLI::$runner = fn() => [ 'return_code' => 1 ];

		try {
			foreach ( $cases as $name => $case ) {
				WP_CLI::reset();

				$dir     = $this->log_dir();
				$cutover = new Cutover(
					Config::normalize( $case[0] ),
					[
						'from'    => $case[1],
						'dry_run' => $case[3] ?? false,
						'log_dir' => $dir,
					],
					'admin',
					1
				);
				$stopped = false;

				try {
					( new ReflectionMethod( $cutover, 'preconditions' ) )->invoke( $cutover );
				} catch ( WP_CLI_Halt $halt ) {
					$stopped = true;
				} finally {
					$this->remove_directory( $dir );
				}

				$this->assertSame( $case[2], $stopped, $name );
				$this->assertCount( $case[2] ? 1 : 0, WP_CLI::$commands, $name );
			}
		} finally {
			WP_CLI::$runner = null;
		}
	}

	/**
	 * A resumed run warns when the log directory holds no database export,
	 * unless the export is skipped.
	 *
	 * @return void
	 */
	public function test_resumed_run_warns_without_an_export(): void {
		$dir    = $this->log_dir();
		$warned = function ( array $options ) use ( $dir ): bool {
			WP_CLI::reset();

			$cutover = new Cutover( Config::normalize( self::MINIMAL ), $options + [ 'log_dir' => $dir ], 'admin', 1 );
			( new ReflectionMethod( $cutover, 'preconditions' ) )->invoke( $cutover );

			return str_contains( implode( "\n", array_column( WP_CLI::$messages, 1 ) ), 'WARNING: no database export' );
		};

		try {
			$this->assertTrue( $warned( [ 'from' => 3 ] ) );
			$this->assertFalse(
				$warned(
					[
						'from'        => 3,
						'skip_export' => true,
					]
				)
			);

			file_put_contents( "{$dir}/pre-cutover-20200102-030405.sql", '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test file.
			$this->assertFalse( $warned( [ 'from' => 3 ] ) );
		} finally {
			$this->remove_directory( $dir );
		}
	}

	/**
	 * Step 5 turns the WooCommerce store notice on again when the theme
	 * switch turned it off, also when an earlier run activated the theme.
	 *
	 * @return void
	 */
	public function test_step_5_keeps_the_store_notice(): void {
		$dir    = $this->log_dir();
		$update = "'option' 'update' 'woocommerce_demo_store' 'yes'";
		$step_5 = function ( bool $switched, string $active ) use ( $dir ): string {
			WP_CLI::reset();
			update_option( 'woocommerce_demo_store', 'no' );
			delete_option( 'woocommerce_enable_store_notice_in_classic_theme' );

			WP_CLI::$runner = function ( string $command ) use ( $switched, $active ): array {
				if ( str_contains( $command, "'sidebars_widgets'" ) ) {
					// WordPress runs the theme switch hooks in the process after the switch.
					if ( $switched ) {
						update_option( 'woocommerce_enable_store_notice_in_classic_theme', 'yes' );
					}

					return [ 'stdout' => '{"sidebar-1":[]}' ];
				}

				return [ 'stdout' => str_contains( $command, "'stylesheet'" ) ? $active : '' ];
			};

			$cutover = new Cutover( Config::normalize( self::MINIMAL ), [], 'admin', 1 );
			$this->set_private( $cutover, 'log_dir', $dir );
			( new ReflectionMethod( $cutover, 'step_5' ) )->invoke( $cutover );

			return implode( "\n", WP_CLI::$commands );
		};

		try {
			$this->assertStringContainsString( $update, $step_5( true, 'old-theme' ) );
			$this->assertStringContainsString( 'store notice', implode( "\n", array_column( WP_CLI::$messages, 1 ) ) );
			$this->assertStringContainsString( $update, $step_5( true, 'new-theme' ) );
			$this->assertStringNotContainsString( $update, $step_5( false, 'old-theme' ) );
		} finally {
			WP_CLI::$runner = null;
			$this->remove_directory( $dir );
		}
	}

	/**
	 * After step 5 turned the store notice on again, the owner can turn it
	 * off, and a later run leaves it off.
	 *
	 * @return void
	 */
	public function test_step_5_leaves_a_store_notice_that_the_owner_turned_off(): void {
		$dir = $this->log_dir();

		update_option( 'woocommerce_demo_store', 'no' );
		update_option( 'woocommerce_enable_store_notice_in_classic_theme', 'yes' );

		WP_CLI::$runner = function ( string $command ): array {
			if ( str_contains( $command, "'option' 'update' 'woocommerce_demo_store' 'yes'" ) ) {
				update_option( 'woocommerce_demo_store', 'yes' );
			}

			if ( str_contains( $command, "'option' 'delete' 'woocommerce_enable_store_notice_in_classic_theme'" ) ) {
				delete_option( 'woocommerce_enable_store_notice_in_classic_theme' );
			}

			return [ 'stdout' => str_contains( $command, "'stylesheet'" ) ? 'new-theme' : '{"sidebar-1":[]}' ];
		};

		$step_5 = function () use ( $dir ): void {
			$cutover = new Cutover( Config::normalize( self::MINIMAL ), [], 'admin', 1 );
			$this->set_private( $cutover, 'log_dir', $dir );
			( new ReflectionMethod( $cutover, 'step_5' ) )->invoke( $cutover );
		};

		try {
			$step_5();
			$this->assertSame( 'yes', get_option( 'woocommerce_demo_store' ) );

			update_option( 'woocommerce_demo_store', 'no' );
			$step_5();
			$this->assertSame( 'no', get_option( 'woocommerce_demo_store' ) );
		} finally {
			WP_CLI::$runner = null;
			$this->remove_directory( $dir );
		}
	}

	/**
	 * A dry run names the store notice change only when the notice is on.
	 *
	 * @return void
	 */
	public function test_dry_run_names_the_store_notice(): void {
		foreach ( [ 'yes', 'no' ] as $value ) {
			WP_CLI::reset();
			update_option( 'woocommerce_demo_store', $value );

			$cutover = new Cutover( Config::normalize( self::MINIMAL ), [ 'dry_run' => true ], 'admin', 1 );
			( new ReflectionMethod( $cutover, 'step_5' ) )->invoke( $cutover );

			$this->assertSame( 'yes' === $value, str_contains( implode( "\n", array_column( WP_CLI::$messages, 1 ) ), 'store notice' ), $value );
			$this->assertSame( [], WP_CLI::$commands );
		}
	}

	/**
	 * Creates a private log directory outside the WordPress directory.
	 *
	 * @return string Path.
	 */
	private function log_dir(): string {
		$dir = trailingslashit( get_temp_dir() ) . 'divi-migration-log-' . wp_generate_password( 8, false );
		mkdir( $dir, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Temporary test folder.

		return $dir;
	}

	/**
	 * Returns the maintenance module that the plugin registered.
	 *
	 * @return Maintenance|null
	 */
	private function maintenance_module(): ?Maintenance {
		global $wp_filter;

		foreach ( $wp_filter['template_redirect']->callbacks[0] ?? [] as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Maintenance ) {
				return $callback['function'][0];
			}
		}

		return null;
	}

	/**
	 * Calls the private `stop()` method.
	 *
	 * @param Cutover $cutover Cutover.
	 * @return void
	 */
	private function call_stop( Cutover $cutover ): void {
		( new ReflectionMethod( $cutover, 'stop' ) )->invoke( $cutover, 'Lorem ipsum.' );
	}

	/**
	 * Sets a private property.
	 *
	 * @param Cutover $cutover Cutover.
	 * @param string  $name    Property name.
	 * @param mixed   $value   Value.
	 * @return void
	 */
	private function set_private( Cutover $cutover, string $name, $value ): void {
		$property = new ReflectionProperty( $cutover, $name );
		$property->setValue( $cutover, $value );
	}

	/**
	 * Widgets of an area that the new theme does not have move to the
	 * inactive widgets. Empty areas do not count as a change of the widgets.
	 *
	 * @return void
	 */
	public function test_compare_widgets_accepts_the_widgets_of_removed_areas(): void {
		$saved = '{"wp_inactive_widgets":["text-9"],"sidebar-1":["text-2","search-3"],"footer-1":["text-4"],"empty-1":[],"array_version":3}';

		$this->assertSame( 'moved', Cutover::compare_widgets( $saved, '{"wp_inactive_widgets":["text-4","text-9"],"sidebar-1":["text-2","search-3"],"array_version":3}' ) );
		$this->assertSame( [ 'text-4' => 'footer-1' ], Cutover::moved_widgets( $saved, '{"wp_inactive_widgets":["text-4","text-9"],"sidebar-1":["text-2","search-3"],"array_version":3}' ) );
		$this->assertSame( 'moved', Cutover::compare_widgets( '{"sidebar-1":["text-2"],"empty-1":[]}', '{"sidebar-1":["text-2"],"new-1":[]}' ) );
		$this->assertSame( [], Cutover::moved_widgets( '{"sidebar-1":["text-2"],"empty-1":[]}', '{"sidebar-1":["text-2"],"new-1":[]}' ) );
	}

	/**
	 * A lost, new or reordered widget, and a widget that left an area that
	 * still exists, are a change.
	 *
	 * @return void
	 */
	public function test_compare_widgets_reports_other_changes(): void {
		$saved = '{"wp_inactive_widgets":[],"sidebar-1":["text-2","search-3"],"footer-1":["text-4"]}';

		$changes = [
			'lost'             => '{"wp_inactive_widgets":[],"sidebar-1":["text-2","search-3"]}',
			'new'              => '{"wp_inactive_widgets":["text-4","text-5"],"sidebar-1":["text-2","search-3"]}',
			'reordered'        => '{"wp_inactive_widgets":["text-4"],"sidebar-1":["search-3","text-2"]}',
			'left an area'     => '{"wp_inactive_widgets":["text-2"],"sidebar-1":["search-3"],"footer-1":["text-4"]}',
			'in another area'  => '{"wp_inactive_widgets":[],"sidebar-1":["text-2","search-3","text-4"]}',
			'not a JSON value' => 'Error',
		];

		foreach ( $changes as $name => $current ) {
			$this->assertSame( 'changed', Cutover::compare_widgets( $saved, $current ), $name );
			$this->assertNull( Cutover::moved_widgets( $saved, $current ), $name );
		}
	}

	/**
	 * Each area that holds widgets is listed with the number of its widgets.
	 * The inactive widgets are not an area of the theme.
	 *
	 * @return void
	 */
	public function test_widget_areas_in_use(): void {
		$value = [
			'wp_inactive_widgets' => [ 'text-9' ],
			'sidebar-1'           => [ 'text-2', 'search-3' ],
			'footer-1'            => [],
			'array_version'       => 3,
		];

		$this->assertSame( [ 'sidebar-1' => 2 ], Cutover::widget_areas_in_use( $value ) );
		$this->assertSame( [], Cutover::widget_areas_in_use( false ) );
	}
}
