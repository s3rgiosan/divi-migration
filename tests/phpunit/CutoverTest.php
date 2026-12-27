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
}
