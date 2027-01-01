<?php

namespace S3S\WP\DiviMigration\Cutover;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Moves a live site from Divi to a block theme in 13 steps.
 *
 * Every WP-CLI call runs in a new process, so each step sees the state that
 * the steps before it left. After step 5 that includes the new theme, which
 * the conversion in step 8 needs.
 *
 * WP-CLI gives each process the global parameters of the command line. The
 * cutover also gives it the `url`, `path` and `user` values that the command
 * runs with, which can come from the command line, a config file or an alias.
 */
class Cutover {

	/**
	 * Number of the last step.
	 */
	const LAST_STEP = 13;

	/**
	 * WP-CLI config keys that each new process gets as global parameters.
	 */
	const GLOBAL_KEYS = [ 'url', 'path', 'user' ];

	/**
	 * Step titles, by step number.
	 */
	const STEPS = [
		1  => 'Export the database',
		2  => 'Clear the Divi static CSS cache',
		3  => 'Activate the plugins',
		4  => 'Check the deploy',
		5  => 'Activate the new theme',
		6  => 'Deactivate the Classic Editor plugin',
		7  => 'Set the page template',
		8  => 'Convert the content',
		9  => 'Create the form markup',
		10 => 'Set the site verification option',
		11 => 'Deactivate Bloom and check the theme',
		12 => 'Regenerate the missing image sizes',
		13 => 'Run the site fixes',
	];

	/**
	 * First and last step that hide the site from visitors: between them, the
	 * new theme shows content that is not converted.
	 */
	const HIDDEN_STEPS = [ 5, 8 ];

	/**
	 * Action that the site fixes hook to.
	 */
	const FIXES_HOOK = 's3s_divi_migration_cutover_fixes';

	/**
	 * Key of the inactive widgets in the `sidebars_widgets` option.
	 */
	const INACTIVE_WIDGETS = 'wp_inactive_widgets';

	/**
	 * WooCommerce option that shows the store notice: `yes` or `no`.
	 */
	const STORE_NOTICE = 'woocommerce_demo_store';

	/**
	 * Option that WooCommerce sets to `yes` when a switch to a block theme
	 * turns the store notice off.
	 */
	const STORE_NOTICE_TURNED_OFF = 'woocommerce_enable_store_notice_in_classic_theme';

	/**
	 * Site values, see Config::normalize().
	 *
	 * @var array
	 */
	private array $config;

	/**
	 * Screen and file log.
	 *
	 * @var Log
	 */
	private Log $log;

	/**
	 * Whether this is a dry run.
	 *
	 * @var bool
	 */
	private bool $dry_run;

	/**
	 * First step to run.
	 *
	 * @var int
	 */
	private int $from;

	/**
	 * Whether to skip the typed confirmation.
	 *
	 * @var bool
	 */
	private bool $assume_yes;

	/**
	 * Whether to skip step 1.
	 *
	 * @var bool
	 */
	private bool $skip_export;

	/**
	 * Whether to skip step 12.
	 *
	 * @var bool
	 */
	private bool $skip_media;

	/**
	 * Whether a real run skips the dry pass of the builder content in step 8.
	 *
	 * @var bool
	 */
	private bool $skip_convert_check;

	/**
	 * Whether the preview processes of a dry run load the plugins of step 3.
	 *
	 * @var bool
	 */
	private bool $preview_plugins;

	/**
	 * Whether the dry run logged that the preview does not load the plugins of step 3.
	 *
	 * @var bool
	 */
	private bool $plugins_noted = false;

	/**
	 * Log directory. The `--log-dir` value until the preconditions resolve it.
	 *
	 * @var string
	 */
	private string $log_dir;

	/**
	 * ID of the administrator that runs the cutover.
	 *
	 * @var int
	 */
	private int $admin_id;

	/**
	 * Time stamp in the names of the files that this run writes.
	 *
	 * @var string
	 */
	private string $ts = '';

	/**
	 * Home URL of the site.
	 *
	 * @var string
	 */
	private string $home_url = '';

	/**
	 * Step that runs now. 0 before step 1.
	 *
	 * @var int
	 */
	private int $step = 0;

	/**
	 * Start time of the current step.
	 *
	 * @var int
	 */
	private int $step_start = 0;

	/**
	 * Start time of the run.
	 *
	 * @var int
	 */
	private int $run_start = 0;

	/**
	 * Database export that step 1 wrote in this run. Empty if none.
	 *
	 * @var string
	 */
	private string $export_file = '';

	/**
	 * Hash of each option value when a dry run starts, see Options::snapshot().
	 *
	 * @var array<string, string>
	 */
	private array $options_before = [];

	/**
	 * Whether a dry run took its option snapshot.
	 *
	 * @var bool
	 */
	private bool $options_taken = false;

	/**
	 * Tables when a dry run starts, see Tables::snapshot().
	 *
	 * @var string[]
	 */
	private array $tables_before = [];

	/**
	 * Whether the last checks found a changed option or table.
	 *
	 * @var bool
	 */
	private bool $checks_changed = false;

	/**
	 * STDOUT of the last WP-CLI call.
	 *
	 * @var string
	 */
	private string $out = '';

	/**
	 * STDERR of the last WP-CLI call.
	 *
	 * @var string
	 */
	private string $err = '';

	/**
	 * Sets up a run.
	 *
	 * @param array  $config   Site values, see Config::normalize().
	 * @param array  $options  Options: dry_run, from, yes, skip_export, skip_media, skip_convert_check, preview_plugins, log_dir.
	 * @param string $login    Administrator login, hidden in the log.
	 * @param int    $admin_id Administrator ID.
	 */
	public function __construct( array $config, array $options, string $login, int $admin_id ) {
		$this->config      = $config;
		$this->log         = new Log( $login );
		$this->admin_id    = $admin_id;
		$this->dry_run     = ! empty( $options['dry_run'] );
		$this->from        = (int) ( $options['from'] ?? 1 );
		$this->assume_yes  = ! empty( $options['yes'] );
		$this->skip_export = ! empty( $options['skip_export'] );
		$this->skip_media  = ! empty( $options['skip_media'] );
		$this->log_dir     = (string) ( $options['log_dir'] ?? '' );

		$this->skip_convert_check = ! empty( $options['skip_convert_check'] );
		$this->preview_plugins    = ! empty( $options['preview_plugins'] );
	}

	/**
	 * Runs the cutover from the first step that the options name.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->run_start = time();
		$this->ts        = wp_date( 'Ymd-His' );

		$this->preconditions();
		$this->confirm();

		if ( $this->dry_run ) {
			$this->options_before = Options::snapshot();
			$this->options_taken  = true;
			$this->tables_before  = Tables::snapshot();
		}

		if ( $this->from > 1 && ! $this->dry_run ) {
			$this->log->line( "Starting at step {$this->from}. Last finished step: {$this->last_done()}." );
		}
		if ( 1 === $this->from && ! $this->dry_run ) {
			file_put_contents( $this->state_file(), '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			Log::lock_file( $this->state_file() );
		}

		for ( $n = $this->from; $n <= self::LAST_STEP; $n++ ) {
			$this->step       = $n;
			$this->step_start = time();
			$this->log->line( '' );
			$this->log->line( "== Step {$n}: " . self::STEPS[ $n ] . ' == started ' . wp_date( 'Y-m-d H:i:s' ) );
			$this->set_visibility( $n );
			$this->{"step_{$n}"}();
			$this->log->line( "Step {$n} took " . ( time() - $this->step_start ) . ' seconds.' );
			$this->mark_done( $n );
		}

		$this->step = 0;
		$this->log->line( '' );
		$this->log->line( 'Total time: ' . ( time() - $this->run_start ) . ' seconds.' );

		if ( $this->dry_run ) {
			$this->option_check();
			$this->log->line( '' );
			if ( $this->checks_changed ) {
				$this->log->line( 'Dry run finished. The option check or the table check above found changes: the database changed while the command ran. Find the cause before the real run.' );
			} else {
				$this->log->line( 'Dry run finished. The command changed no content, theme or plugin, and the option and table checks found no change.' );
			}
			return;
		}

		$this->log->line( 'Cutover finished. Run the parity checks now.' );
		if ( '' !== $this->export_file && is_file( $this->export_file ) ) {
			$this->log->line( "Move the database export in {$this->log_dir} to the backup store, then delete it from the log folder." );
		}
	}

	/**
	 * Counts the rows of a `convert --format=json` report by outcome.
	 *
	 * @param array $rows Report rows.
	 * @return array{converted:int, skipped:int, failed:int, fallback:int} Counts.
	 */
	public static function count_rows( array $rows ): array {
		$counts = [
			'converted' => 0,
			'skipped'   => 0,
			'failed'    => 0,
			'fallback'  => 0,
		];

		foreach ( $rows as $row ) {
			$status   = is_array( $row ) ? (string) ( $row['status'] ?? '' ) : '';
			$fallback = is_array( $row ) ? (string) ( $row['fallback'] ?? '' ) : '';

			if ( 'converted' === $status ) {
				++$counts['converted'];
			} elseif ( str_starts_with( $status, 'skipped' ) ) {
				++$counts['skipped'];
			} elseif ( str_starts_with( $status, 'failed' ) ) {
				++$counts['failed'];
			}

			if ( '' !== $fallback ) {
				++$counts['fallback'];
			}
		}

		return $counts;
	}

	/**
	 * Returns whether a path is inside a directory or is the directory.
	 *
	 * @param string $path      Absolute path.
	 * @param string $directory Absolute directory path.
	 * @return bool True when the path is inside the directory.
	 */
	public static function is_inside( string $path, string $directory ): bool {
		return str_starts_with( rtrim( $path, '/' ) . '/', rtrim( $directory, '/' ) . '/' );
	}

	/**
	 * Returns the first root directory that holds a path.
	 *
	 * @param string   $path  Absolute path.
	 * @param string[] $roots Absolute root directories. Empty values are skipped.
	 * @return string|null The root that holds the path, or null when no root holds it.
	 */
	public static function inside_root( string $path, array $roots ): ?string {
		foreach ( $roots as $root ) {
			if ( ! is_string( $root ) || '' === $root ) {
				continue;
			}

			$root = self::abs_path( $root );
			if ( self::is_inside( $path, $root ) ) {
				return $root;
			}
		}

		return null;
	}

	/**
	 * Returns the directory that the web server serves the site from.
	 *
	 * When WordPress has its own directory, the site URL has a path below the
	 * home URL, and the home directory is the same number of levels above
	 * ABSPATH. Core get_home_path() reads the path from SCRIPT_FILENAME, which
	 * is the WP-CLI script in a WP-CLI process, so this method reads it from
	 * ABSPATH.
	 *
	 * @param string $home    Home URL.
	 * @param string $siteurl Site URL.
	 * @param string $abspath ABSPATH.
	 * @return string Directory with a trailing slash. ABSPATH when the URLs do not show a subdirectory.
	 */
	public static function home_root( string $home, string $siteurl, string $abspath ): string {
		$abspath = rtrim( $abspath, '/' ) . '/';
		$home    = rtrim( self::http_url( $home ), '/' );
		$siteurl = rtrim( self::http_url( $siteurl ), '/' );

		if ( '' === $home || ! str_starts_with( strtolower( $siteurl ), strtolower( $home ) . '/' ) ) {
			return $abspath;
		}

		// Core compares these paths without case, too.
		$relative = '/' . trim( substr( $siteurl, strlen( $home ) ), '/' ) . '/';
		if ( ! str_ends_with( strtolower( $abspath ), strtolower( $relative ) ) ) {
			return $abspath;
		}

		return substr( $abspath, 0, -strlen( $relative ) ) . '/';
	}

	/**
	 * Returns whether a directory that exists already is private to the user
	 * that runs the command.
	 *
	 * The group and other bits of the mode must be clear. On Linux, an
	 * extended access control list sets the group bits, so the list also fails.
	 *
	 * @param int      $mode  Mode from fileperms().
	 * @param int      $owner Owner ID from fileowner().
	 * @param int|null $euid  Effective user ID of the process. Null skips the owner check.
	 * @return bool True when the directory is private.
	 */
	public static function dir_is_private( int $mode, int $owner, ?int $euid ): bool {
		if ( 0 !== ( $mode & 0077 ) ) {
			return false;
		}

		return null === $euid || $owner === $euid;
	}

	/**
	 * Builds the global parameters for a new WP-CLI process from the WP-CLI
	 * config. Only the keys in GLOBAL_KEYS are used.
	 *
	 * @param array $config WP-CLI config, from WP_CLI::get_config().
	 * @return string Parameters with escaped values, such as `--url='https://example.com'`. Empty when no key has a value.
	 */
	public static function global_args( array $config ): string {
		$parts = [];

		foreach ( self::GLOBAL_KEYS as $key ) {
			$value = $config[ $key ] ?? null;
			if ( ! is_string( $value ) && ! is_int( $value ) ) {
				continue;
			}

			$value = (string) $value;
			if ( '' === $value ) {
				continue;
			}

			$parts[] = "--{$key}=" . escapeshellarg( $value );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Returns the newest file of a list of time-stamped file names.
	 *
	 * @param string[] $files Paths that differ only in a `Ymd-His` time stamp.
	 * @return string|null Newest path, or null when the list is empty.
	 */
	public static function latest_file( array $files ): ?string {
		if ( empty( $files ) ) {
			return null;
		}

		sort( $files, SORT_STRING );

		return (string) end( $files );
	}

	/**
	 * Compares a saved `sidebars_widgets` value with the current value.
	 *
	 * @param string|null $saved   Saved JSON value, or null when no saved value exists.
	 * @param string      $current Current JSON value.
	 * @return string `missing`, `changed`, `same`, or `moved` when the only change is the one that moved_widgets() accepts.
	 */
	public static function compare_widgets( ?string $saved, string $current ): string {
		if ( null === $saved ) {
			return 'missing';
		}

		$same = trim( $saved ) === trim( $current );

		if ( $same ) {
			return 'same';
		}

		return null !== self::moved_widgets( $saved, $current ) ? 'moved' : 'changed';
	}

	/**
	 * Returns the widgets that a theme switch moved to the inactive widgets,
	 * keyed by widget ID, with the area that held each widget.
	 *
	 * WordPress moves the widgets of an area that the new theme does not
	 * register. The result is null when a widget is lost or new, changed its
	 * position, or left an area that still exists.
	 *
	 * @param string $saved   Saved JSON value.
	 * @param string $current Current JSON value.
	 * @return array<string, string>|null
	 */
	public static function moved_widgets( string $saved, string $current ): ?array {
		$old = json_decode( $saved, true );
		$new = json_decode( $current, true );

		if ( ! is_array( $old ) || ! is_array( $new ) ) {
			return null;
		}

		$old          = array_filter( $old, 'is_array' );
		$new          = array_filter( $new, 'is_array' );
		$old_inactive = $old[ self::INACTIVE_WIDGETS ] ?? [];
		$new_inactive = $new[ self::INACTIVE_WIDGETS ] ?? [];
		$moved        = [];

		unset( $old[ self::INACTIVE_WIDGETS ], $new[ self::INACTIVE_WIDGETS ] );

		foreach ( $old as $area => $widgets ) {
			if ( isset( $new[ $area ] ) ) {
				if ( array_values( $widgets ) !== array_values( $new[ $area ] ) ) {
					return null;
				}

				continue;
			}

			$moved += array_fill_keys( $widgets, (string) $area );
		}

		foreach ( array_diff_key( $new, $old ) as $widgets ) {
			if ( [] !== $widgets ) {
				return null;
			}
		}

		$expected = [ ...array_values( $old_inactive ), ...array_keys( $moved ) ];

		sort( $expected );
		sort( $new_inactive );

		return $expected === $new_inactive ? $moved : null;
	}

	/**
	 * Returns the number of widgets of each area that holds widgets, without
	 * the inactive widgets.
	 *
	 * @param mixed $value Value of the `sidebars_widgets` option.
	 * @return array<string, int>
	 */
	public static function widget_areas_in_use( mixed $value ): array {
		$areas = array_filter( is_array( $value ) ? $value : [], fn( $widgets ) => is_array( $widgets ) && [] !== $widgets );

		unset( $areas[ self::INACTIVE_WIDGETS ] );

		return array_map( 'count', $areas );
	}

	/**
	 * Hides the site from visitors in the steps between the theme switch and
	 * the end of the conversion, and shows it again in the other steps.
	 *
	 * @param int $step Step that starts.
	 * @return void
	 */
	private function set_visibility( int $step ): void {
		[ $first, $last ] = self::HIDDEN_STEPS;

		$hide = $step >= $first && $step <= $last;

		if ( $this->dry_run ) {
			if ( $step === $first ) {
				$this->log->line( "[dry-run] would show visitors a maintenance page until step {$last} ends." );
			}
			return;
		}

		if ( $hide ) {
			if ( ! Maintenance::is_on() ) {
				$this->log->line( "Visitors see a maintenance page until step {$last} ends." );
			}
			Maintenance::start();
			return;
		}

		if ( Maintenance::stop() ) {
			$this->log->line( 'Visitors see the site again.' );
		}
	}

	/**
	 * Exports the database into the log directory.
	 *
	 * The export uses utf8mb4 also when DB_CHARSET is utf8, which would turn
	 * each emoji into a question mark.
	 *
	 * @return void
	 */
	private function step_1(): void {
		if ( $this->skip_export ) {
			$this->log->line( 'Skipped (--skip-export).' );
			return;
		}

		$file = "{$this->log_dir}/pre-cutover-{$this->ts}.sql";
		$this->mut( [ 'db', 'export', $file, '--default-character-set=utf8mb4' ] );

		if ( $this->dry_run ) {
			return;
		}

		if ( ! is_file( $file ) ) {
			$this->stop( "The database export is missing: {$file}" );
		}

		Log::lock_file( $file );
		$this->export_file = $file;
	}

	/**
	 * Clears the Divi static CSS cache.
	 *
	 * @return void
	 */
	private function step_2(): void {
		$this->wpx( [ 'eval', 'echo class_exists( "ET_Core_PageResource" ) ? "yes" : "no";' ] );

		if ( 'yes' !== $this->out ) {
			$this->log->line( 'WARNING: class ET_Core_PageResource not found. Divi is not loaded. The cache is not cleared.' );
			return;
		}

		$this->mut( [ 'eval', 'ET_Core_PageResource::remove_static_resources( "all", "all", true );' ] );
	}

	/**
	 * Checks that the site plugins are installed, then activates them.
	 *
	 * @return void
	 */
	private function step_3(): void {
		$this->log->line( 'Divi Migration version: ' . S3S_DIVI_MIGRATION_VERSION );

		$plugins = $this->config['plugins'];
		if ( empty( $plugins ) ) {
			$this->log->line( 'No plugins are set. Nothing to do.' );
			return;
		}

		$missing = [];
		foreach ( $plugins as $plugin ) {
			$code = $this->wp( [ 'plugin', 'is-installed', $plugin ] );
			if ( 0 !== $code ) {
				$missing[] = $plugin;
			}
		}

		if ( $missing ) {
			$this->stop( 'These plugins are not installed: ' . implode( ' ', $missing ) . '. Install them as part of the deploy, then run again with --from=3.' );
		}

		$this->mut( array_merge( [ 'plugin', 'activate' ], $plugins ) );
	}

	/**
	 * Checks the deploy: the new theme, the required files, the map and the site fixes.
	 *
	 * @return void
	 */
	private function step_4(): void {
		$theme = $this->config['new_theme'];
		$code  = $this->wp( [ 'theme', 'is-installed', $theme ] );
		if ( 0 !== $code ) {
			$this->stop( "Theme '{$theme}' is not installed." );
		}

		foreach ( $this->config['required_files'] as $file ) {
			$path = ABSPATH . ltrim( $file, '/' );
			if ( ! is_file( $path ) ) {
				$this->stop( "A required file is missing: {$path}" );
			}
		}
		if ( $this->config['required_files'] ) {
			$this->log->line( 'Required files exist: ' . implode( ', ', $this->config['required_files'] ) );
		}

		$map = $this->config['map'];
		if ( ! is_file( $map ) ) {
			$this->stop( "The map file does not exist: {$map}" );
		}
		json_decode( (string) file_get_contents( $map ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$json_error = json_last_error();
		if ( JSON_ERROR_NONE !== $json_error ) {
			$this->stop( "The map file is not valid JSON: {$map}" );
		}
		$this->log->line( "Map file is valid JSON: {$map}" );

		$this->log->line( has_action( self::FIXES_HOOK ) ? 'Site fixes are hooked for step 13.' : 'No site fixes are hooked. Step 13 does nothing.' );
	}

	/**
	 * Activates the new theme. Stops when the sidebar widgets change.
	 *
	 * WordPress moves the widgets of an area that the new theme does not
	 * register to the inactive widgets. The step accepts this change and logs
	 * a warning with the widgets. A dry run warns about the areas that hold
	 * widgets.
	 *
	 * When the new theme is active already, an earlier run activated it. Then
	 * the step compares the widgets with the snapshot that the earlier run
	 * saved before the switch, and warns when they differ.
	 *
	 * The WooCommerce store notice stays on, see keep_store_notice().
	 *
	 * @return void
	 */
	private function step_5(): void {
		$theme  = $this->config['new_theme'];
		$before = "{$this->log_dir}/sidebars-widgets-before-{$this->ts}.json";
		$after  = "{$this->log_dir}/sidebars-widgets-after-{$this->ts}.json";

		if ( $this->dry_run ) {
			$this->log->line( "[dry-run] would save sidebars_widgets, run: wp theme activate {$theme}, read sidebars_widgets again and compare." );

			$areas = self::widget_areas_in_use( get_option( 'sidebars_widgets' ) );
			if ( [] !== $areas ) {
				$list = implode( ', ', array_map( fn( $area, int $count ) => "{$area} ({$count})", array_keys( $areas ), $areas ) );
				$this->log->line( "WARNING: these areas hold widgets: {$list}. WordPress moves the widgets of each area that '{$theme}' does not register to the inactive widgets." );
			}

			if ( 'no' !== get_option( self::STORE_NOTICE, 'no' ) ) {
				$this->log->line( '[dry-run] WooCommerce turns off the store notice when a block theme replaces a classic theme. Then the step would run: wp option update ' . self::STORE_NOTICE . ' yes' );
			}
			return;
		}

		$this->wpx( [ 'option', 'get', 'stylesheet' ] );
		if ( $this->out === $theme ) {
			$this->check_resumed_widgets( $theme, $after );
			$this->keep_store_notice();
			return;
		}

		$this->wpx( [ 'option', 'get', 'sidebars_widgets', '--format=json' ], true );
		$old = $this->out;
		$this->write_file( $before, $old . "\n" );

		$this->wpx( [ 'theme', 'activate', $theme ] );

		$this->wpx( [ 'option', 'get', 'sidebars_widgets', '--format=json' ], true );
		$new = $this->out;
		$this->write_file( $after, $new . "\n" );

		$this->keep_store_notice();

		$result = self::compare_widgets( $old, $new );
		if ( 'moved' === $result ) {
			$this->warn_moved_widgets( $old, $new );
			return;
		}

		if ( 'same' !== $result ) {
			$this->stop( "sidebars_widgets changed when '{$theme}' was activated. Compare {$before} and {$after}." );
		}

		$this->log->line( 'sidebars_widgets is the same after the switch.' );
	}

	/**
	 * Deactivates the Classic Editor plugin.
	 *
	 * @return void
	 */
	private function step_6(): void {
		$this->deactivate_if_active( 'classic-editor' );
	}

	/**
	 * Sets the page template of the listed pages.
	 *
	 * @return void
	 */
	private function step_7(): void {
		global $wpdb;

		$template = $this->config['page_template'];
		if ( empty( $this->config['page_template_ids'] ) ) {
			$this->log->line( 'No pages are set. Nothing to do.' );
			return;
		}

		foreach ( $this->config['page_template_ids'] as $id ) {
			$this->mut( [ 'post', 'meta', 'update', (string) $id, '_wp_page_template', $template ] );

			if ( $this->dry_run ) {
				continue;
			}

			// Read the stored value with SQL. A plugin can filter the meta value
			// (WooCommerce does this for the shop page when a block theme is active).
			$stored = trim( (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_page_template'", $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $stored !== $template ) {
				$this->stop( "Page {$id} has stored template '{$stored}', not '{$template}'." );
			}
		}
	}

	/**
	 * Converts the site settings and the content.
	 *
	 * @return void
	 */
	private function step_8(): void {
		$map     = '--map=' . $this->config['map'];
		$builder = '--post_type=' . implode( ',', $this->config['builder_types'] );
		$classic = '--post_type=' . implode( ',', $this->config['classic_types'] );
		$include = $this->config['include_classic_editor_types'] ? [ '--include-classic-editor-types' ] : [];

		$this->log->line( '-- 8a: site settings' );
		$this->convert_site( $map );

		// A dry run converts nothing, so its passes run in a process that sees the site after step 7.
		$preview = $this->dry_run ? $this->preview_spec( 7 ) : null;

		$this->log->line( '-- 8b: builder content, dry run' );
		if ( $this->skip_convert_check && ! $this->dry_run ) {
			$this->log->line( 'Skipped (--skip-convert-check).' );
		} else {
			$this->convert_pass( 'builder dry run', true, [ '--dry-run', $builder, ...$include, $map, '--format=json' ], $preview );
		}

		$this->log->line( '-- 8c: builder content' );
		if ( $this->dry_run ) {
			$this->log->line( '[dry-run] would run: wp divi-migration convert ' . implode( ' ', [ $builder, ...$include, $map, '--format=json' ] ) );
			$this->log->line( '[dry-run] The real pass converts the posts that 8b reports as converted.' );
		} else {
			$this->convert_pass( 'builder', false, [ $builder, ...$include, $map, '--format=json' ] );
		}

		$this->log->line( '-- 8d: classic content' );
		if ( empty( $this->config['classic_types'] ) ) {
			$this->log->line( 'No classic post types are set. Nothing to do.' );
		} elseif ( $this->dry_run ) {
			$this->convert_pass( 'classic dry run', true, [ '--classic', '--dry-run', $classic, ...$include, $map, '--format=json' ], $preview );
		} else {
			$this->convert_pass( 'classic', false, [ '--classic', $classic, ...$include, $map, '--format=json' ] );
		}
	}

	/**
	 * Creates the form markup from the form shortcode.
	 *
	 * @return void
	 */
	private function step_9(): void {
		$shortcode = $this->config['form_shortcode'];
		if ( '' === $shortcode ) {
			$this->log->line( 'No form shortcode is set. Nothing to do.' );
			return;
		}

		if ( $this->dry_run ) {
			$this->log->line( '[dry-run] would write the shortcode to a temporary file and run: wp divi-migration markup --content=<file> --map=' . $this->config['map'] . ' --portable' );
			return;
		}

		$tmp = (string) tempnam( sys_get_temp_dir(), 'divi-cutover-form' );
		file_put_contents( $tmp, $shortcode ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		// Keep the full markup out of the log. It goes to the markup file.
		$code = $this->wp( [ 'divi-migration', 'markup', '--content=' . $tmp, '--map=' . $this->config['map'], '--portable' ], true );
		wp_delete_file( $tmp );

		$warnings = preg_grep( '/^Warning:/', explode( "\n", $this->err ) );
		if ( $warnings ) {
			$this->log->line( implode( "\n", $warnings ) );
		}

		preg_match_all( '/"form_id":"?(\d+)|form_id="(\d+)/', $this->out, $matches );
		$ids = array_unique( array_map( 'intval', array_filter( array_merge( $matches[1], $matches[2] ) ) ) );
		sort( $ids );
		$this->log->line( 'form_id values in the markup: ' . ( $ids ? implode( ',', $ids ) : 'none' ) );

		$file = "{$this->log_dir}/markup-{$this->ts}.txt";
		$this->write_file( $file, trim( $this->out . "\n" . $this->err ) . "\n" );
		$this->log->line( "Markup output: {$file}" );

		if ( 0 !== $code ) {
			$this->stop( "The markup command failed with exit code {$code}." );
		}
	}

	/**
	 * Copies the site verification token from the Divi integration code to an option.
	 *
	 * @return void
	 */
	private function step_10(): void {
		$option = $this->config['verification_option'];
		if ( '' === $option ) {
			$this->log->line( 'No verification option is set. Nothing to do.' );
			return;
		}

		if ( $this->dry_run ) {
			$this->log->line( "[dry-run] would run: wp eval <PHP that copies the verification token to option {$option} and prints set or not found>" );
			return;
		}

		// The token never reaches the output: the code prints only "set" or "not found".
		$php = '$o = get_option( "et_divi" );
$h = ( is_array( $o ) && isset( $o["divi_integration_head"] ) ) ? (string) $o["divi_integration_head"] : "";
$t = "";
if ( preg_match_all( "/<meta\\s[^>]*>/i", $h, $tags ) ) {
	foreach ( $tags[0] as $tag ) {
		if ( preg_match( "/name\\s*=\\s*[\"\']google-site-verification[\"\']/i", $tag ) && preg_match( "/content\\s*=\\s*[\"\']([^\"\']+)[\"\']/i", $tag, $m ) ) { $t = $m[1]; break; }
	}
}
if ( "" !== $t ) { update_option( ' . var_export( $option, true ) . ', $t ); echo "set"; } else { echo "not found"; }'; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export

		$this->wpx( [ 'eval', $php ] );

		switch ( $this->out ) {
			case 'set':
				$this->log->line( "Option {$option} is set." );
				break;
			case 'not found':
				$this->log->line( "WARNING: no google-site-verification meta tag in et_divi divi_integration_head. The option {$option} is not set." );
				break;
			default:
				$this->stop( 'Unexpected output from the verification step.' );
		}
	}

	/**
	 * Deactivates Bloom and checks the active theme.
	 *
	 * @return void
	 */
	private function step_11(): void {
		$this->deactivate_if_active( 'bloom' );

		$theme = $this->config['new_theme'];
		if ( $this->dry_run ) {
			$this->log->line( "[dry-run] would check that the active theme is {$theme}." );
			return;
		}

		$this->wpx( [ 'theme', 'list', '--status=active', '--field=name' ] );
		if ( $this->out !== $theme ) {
			$this->stop( "The active theme is '{$this->out}', not '{$theme}'." );
		}
	}

	/**
	 * Regenerates the missing image sizes.
	 *
	 * @return void
	 */
	private function step_12(): void {
		if ( $this->skip_media ) {
			$this->log->line( 'Skipped (--skip-media).' );
			return;
		}

		$this->mut( [ 'media', 'regenerate', '--only-missing', '--skip-delete', '--yes' ] );
	}

	/**
	 * Runs the site fixes in a new process, so that they see the converted content.
	 *
	 * @return void
	 */
	private function step_13(): void {
		if ( ! $this->dry_run ) {
			$this->wpx( [ 'divi-migration', 'fixes' ] );
			return;
		}

		// The fixes read the content that step 8 would save, in a process that sees the site after step 12.
		$this->log->line( '[dry-run] would run: wp divi-migration fixes' );
		$this->wpx( [ 'divi-migration', 'fixes', '--dry-run', '--preview' ], false, $this->preview_spec( 12 ) );
	}

	/**
	 * Runs the `site` command and keeps its full output in a file.
	 *
	 * The screen and the log get the output without the lines that can hold
	 * integration code. `site` prints that code last, so every line of its
	 * output after the first code label is hidden.
	 *
	 * @param string $map `--map` argument.
	 * @return void
	 */
	private function convert_site( string $map ): void {
		$args = [ 'divi-migration', 'site', '--theme=' . $this->config['old_theme'], $map ];

		// Step 10 copies the verification token, so its tag needs no hand work.
		if ( '' !== $this->config['verification_option'] ) {
			$args[] = '--skip-verification-tag';
		}

		if ( $this->dry_run ) {
			$this->log->line( '[dry-run] would run: wp ' . implode( ' ', $args ) );
			return;
		}

		$code = $this->wp( $args, true );
		$file = "{$this->log_dir}/site-output-{$this->ts}.txt";
		$this->write_file( $file, trim( $this->out . "\n" . $this->err ) . "\n" );

		$marker = "[integration code line hidden: see site-output-{$this->ts}.txt]";
		// STDOUT and STDERR are read apart, so the messages on STDERR show after the code.
		foreach ( [ $this->out, $this->err ] as $stream => $output ) {
			$in_code = false;

			foreach ( '' === $output ? [] : explode( "\n", $output ) as $line ) {
				if ( ! $in_code && 0 === $stream && preg_match( '/^Move this \S+ code by hand:/', $line ) ) {
					$in_code = true;
					$this->log->line( $line );
					continue;
				}

				$this->log->line( $in_code || preg_match( '/verification|<meta|<script|integration/i', $line ) ? $marker : $line );
			}
		}

		if ( 0 !== $code ) {
			$this->stop( "The site command failed with exit code {$code}. The full output is in {$file}." );
		}
		$this->log->line( "The full output (with any integration code) is in {$file}." );
	}

	/**
	 * Runs one converter pass and checks its counts.
	 *
	 * @param string     $label    Pass name for the log and the report file.
	 * @param bool       $dry_pass Whether the pass is the converter's own dry run.
	 * @param array      $args     `convert` arguments.
	 * @param array|null $preview  Preview spec for the process, see Preview::spec(). Null for none.
	 * @return void
	 */
	private function convert_pass( string $label, bool $dry_pass, array $args, ?array $preview = null ): void {
		if ( ! $this->dry_run ) {
			Maintenance::start();
		}

		$code = $this->wp( array_merge( [ 'divi-migration', 'convert' ], $args ), true, $preview );
		if ( '' !== $this->err ) {
			$this->log->line( $this->err );
		}

		$json = '';
		foreach ( explode( "\n", $this->out ) as $line ) {
			if ( str_starts_with( $line, '[' ) ) {
				$json = $line;
			}
		}

		$rows = json_decode( $json, true );
		if ( ! is_array( $rows ) ) {
			if ( '' !== $this->out ) {
				$this->log->line( $this->out );
			}
			$this->stop( "{$label}: the converter printed no JSON result (exit code {$code})." );
		}

		$report = "{$this->log_dir}/convert-" . str_replace( ' ', '-', $label ) . "-{$this->ts}.json";
		$this->write_file( $report, $json . "\n" );
		$this->log->line( "{$label}: full report in {$report}" );

		$counts = self::count_rows( $rows );
		$this->log->line( "{$label}: converted={$counts['converted']} skipped={$counts['skipped']} failed={$counts['failed']} fallback={$counts['fallback']}" );

		if ( $counts['failed'] > 0 ) {
			$this->log->line( 'Rows with a failure:' );
			foreach ( $rows as $row ) {
				$status = is_array( $row ) ? (string) ( $row['status'] ?? '' ) : '';
				if ( str_starts_with( $status, 'failed' ) ) {
					$this->log->line( (string) wp_json_encode( $row ) );
				}
			}

			if ( $dry_pass ) {
				$this->log->line( "WARNING: {$label} reports failures. The real pass stops on them." );
				return;
			}
			$this->stop( "{$label}: {$counts['failed']} posts failed." );
		}

		if ( 0 !== $code ) {
			$this->stop( "{$label}: the converter exited with code {$code}." );
		}
	}

	/**
	 * Compares the widgets with the snapshot from before the switch, when an
	 * earlier run activated the new theme. Logs a warning when they differ.
	 *
	 * The earlier snapshot stays as it is. The current value goes to a new file.
	 *
	 * @param string $theme New theme.
	 * @param string $after File for the current `sidebars_widgets` value.
	 * @return void
	 */
	private function check_resumed_widgets( string $theme, string $after ): void {
		$this->log->line( "'{$theme}' is active already. An earlier run activated it." );

		$this->wpx( [ 'option', 'get', 'sidebars_widgets', '--format=json' ], true );
		$current = $this->out;
		$this->write_file( $after, $current . "\n" );

		$snapshots = glob( "{$this->log_dir}/sidebars-widgets-before-*.json" );
		$earlier   = self::latest_file( is_array( $snapshots ) ? $snapshots : [] );
		$saved     = null;
		if ( null !== $earlier ) {
			$content = file_get_contents( $earlier ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$saved   = false !== $content ? $content : null;
		}

		$result = self::compare_widgets( $saved, $current );
		switch ( $result ) {
			case 'same':
				$this->log->line( "sidebars_widgets is the same as in {$earlier}, the snapshot from before the switch." );
				break;
			case 'moved':
				$this->warn_moved_widgets( (string) $saved, $current );
				break;
			case 'changed':
				$this->log->line( "WARNING: sidebars_widgets differs from the snapshot from before the switch. Compare {$earlier} and {$after}. The run continues." );
				break;
			default:
				$this->log->line( "WARNING: no readable sidebars_widgets snapshot from before the switch is in {$this->log_dir}. The widget check cannot run." );
		}
	}

	/**
	 * Turns the WooCommerce store notice on again when the theme switch turned
	 * it off.
	 *
	 * WooCommerce does this on `after_switch_theme`, which runs in the first
	 * process after the switch. So call this after another WP-CLI process ran.
	 *
	 * The step deletes the option that records the change, so a later run does
	 * not turn on a notice that the owner turned off.
	 *
	 * @return void
	 */
	private function keep_store_notice(): void {
		if ( 'yes' !== self::stored_option( self::STORE_NOTICE_TURNED_OFF ) || 'no' !== self::stored_option( self::STORE_NOTICE ) ) {
			return;
		}

		$this->log->line( 'WooCommerce turned off the store notice at the theme switch. The step turns it on again.' );
		$this->mut( [ 'option', 'update', self::STORE_NOTICE, 'yes' ] );
		$this->mut( [ 'option', 'delete', self::STORE_NOTICE_TURNED_OFF ] );
	}

	/**
	 * Reads an option from the database. The option cache of this process
	 * does not hold the changes of the WP-CLI processes.
	 *
	 * @param string $name Option name.
	 * @return string Value, or an empty string when the option does not exist.
	 */
	private static function stored_option( string $name ): string {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Logs a warning with the widgets that the theme switch moved to the
	 * inactive widgets, and the area that held each widget.
	 *
	 * @param string $saved   `sidebars_widgets` JSON from before the switch.
	 * @param string $current Current `sidebars_widgets` JSON.
	 * @return void
	 */
	private function warn_moved_widgets( string $saved, string $current ): void {
		$moved = self::moved_widgets( $saved, $current ) ?? [];

		if ( [] === $moved ) {
			$this->log->line( 'The widgets are the same after the switch. Only empty widget areas changed.' );
			return;
		}

		$list = implode( ', ', array_map( fn( $widget, string $area ) => "{$widget} ({$area})", array_keys( $moved ), $moved ) );
		$this->log->line( "WARNING: the new theme does not have the area of these widgets, so WordPress moved them to the inactive widgets: {$list}. The run continues." );
	}

	/**
	 * Builds the preview spec of the site after a step.
	 *
	 * @param int $step Last step that the preview applies.
	 * @return array Spec, see Preview::spec().
	 */
	private function preview_spec( int $step ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$theme    = wp_get_theme( $this->config['new_theme'] );
		$template = $theme->exists() ? $theme->get_template() : $this->config['new_theme'];

		$spec = Preview::spec( $this->config, $step, array_keys( get_plugins() ), $template, $this->preview_plugins );

		if ( ! $this->plugins_noted && [] !== $spec['skipped'] ) {
			$this->plugins_noted = true;
			$this->log->line( 'NOTE: the preview does not load the plugins that step 3 activates: ' . implode( ', ', $spec['skipped'] ) . '. Counts and fixes can differ from a real run for content that needs them. Pass --preview-plugins to load them.' );
		}

		return $spec;
	}

	/**
	 * Deactivates a plugin when it is active on this site. A plugin that is
	 * active for the network stays active, because its deactivation changes
	 * every site of the network. The log then gives a warning.
	 *
	 * @param string $plugin Plugin slug.
	 * @return void
	 */
	private function deactivate_if_active( string $plugin ): void {
		if ( is_multisite() && 0 === $this->wp( [ 'plugin', 'is-active', $plugin, '--network' ] ) ) {
			$this->log->line( "WARNING: {$plugin} is active for the network, so it stays active on this site. To deactivate it on every site of the network, run: wp plugin deactivate {$plugin} --network" );
			return;
		}

		$code = $this->wp( [ 'plugin', 'is-active', $plugin ] );
		if ( 0 !== $code ) {
			$this->log->line( "{$plugin} is not active. Nothing to do." );
			return;
		}

		$this->mut( [ 'plugin', 'deactivate', $plugin ] );
	}

	/**
	 * Checks the site and the user, and sets up the log directory.
	 *
	 * @return void
	 */
	private function preconditions(): void {
		$this->home_url = (string) get_option( 'home' );
		$host           = (string) wp_parse_url( $this->home_url, PHP_URL_HOST );
		$roots          = [
			ABSPATH,
			defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '',
			self::home_root( $this->home_url, (string) get_option( 'siteurl' ), ABSPATH ),
		];

		if ( '' === $this->log_dir ) {
			$home = (string) getenv( 'HOME' );
			if ( '' === $home ) {
				$this->stop( 'HOME is not set. Use --log-dir to pick the log directory.' );
			}
			$this->log_dir = rtrim( $home, '/' ) . "/divi-cutover-{$host}";
		}

		$this->log_dir = self::abs_path( $this->log_dir );
		$this->check_outside_roots( $roots );

		$created = false;
		if ( ! is_dir( $this->log_dir ) ) {
			if ( ! mkdir( $this->log_dir, 0700, true ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
				$this->stop( "Cannot create the log directory {$this->log_dir}." );
			}
			$created = true;
			Log::lock_dir( $this->log_dir );
		}

		// Resolve links again, now that the directory exists.
		$this->log_dir = self::abs_path( $this->log_dir );
		$this->check_outside_roots( $roots );

		if ( ! $created ) {
			$this->check_private_dir();
		}

		$name = $this->dry_run ? 'cutover-dry-run' : 'cutover';
		$this->log->open( "{$this->log_dir}/{$name}-{$this->ts}.log" );

		$this->log->line( "Divi cutover for {$this->home_url}" );
		$this->log->line( 'Mode: ' . ( $this->dry_run ? 'dry-run' : 'real run' ) . ", starting at step {$this->from}" );
		$this->log->line( "Log directory: {$this->log_dir}" );
		$this->log->line( "Last finished step: {$this->last_done()}" );
		$this->log->line( '' );
		$this->log->line( '== Preconditions ==' );
		$this->log->line( "Administrator user ok (ID {$this->admin_id})" );

		$this->check_eval();

		if ( 1 !== $this->from ) {
			$this->check_earlier_export();
			return;
		}

		$old    = $this->config['old_theme'];
		$active = get_stylesheet();
		$parent = get_template();
		if ( $active !== $old && $parent !== $old ) {
			$this->stop( "The active theme is '{$active}', not '{$old}' or a child of it." );
		}
		$this->log->line( "Active theme: {$active}" );
	}

	/**
	 * Stops before any change when a step of this run needs `wp eval` and the
	 * host does not allow it.
	 *
	 * @return void
	 */
	private function check_eval(): void {
		$needs = [];
		if ( $this->from <= 2 ) {
			$needs[] = 2;
		}
		if ( $this->from <= 10 && '' !== $this->config['verification_option'] ) {
			$needs[] = 10;
		}
		if ( [] === $needs ) {
			return;
		}

		if ( 0 !== $this->wp( [ 'eval', 'echo 1;' ], true ) ) {
			$this->stop( '`wp eval` does not work on this site, and these steps need it: ' . implode( ', ', $needs ) . ". Nothing changed. {$this->err}" );
		}
	}

	/**
	 * Warns when a resumed run finds no database export of an earlier run.
	 *
	 * @return void
	 */
	private function check_earlier_export(): void {
		if ( $this->skip_export ) {
			return;
		}

		$exports = glob( "{$this->log_dir}/pre-cutover-*.sql" );
		if ( ! $exports ) {
			$this->log->line( "WARNING: no database export (pre-cutover-*.sql) is in {$this->log_dir}, and this run does not make one. Make sure that a backup exists." );
		}
	}

	/**
	 * Stops when the log directory is inside a directory that the web server
	 * can serve.
	 *
	 * @param string[] $roots ABSPATH, WP_CONTENT_DIR and the home directory.
	 * @return void
	 */
	private function check_outside_roots( array $roots ): void {
		$root = self::inside_root( $this->log_dir, $roots );
		if ( null === $root ) {
			return;
		}

		$this->stop( "The log directory is inside {$root}. It must be outside the web root, the WordPress directory and wp-content. Use --log-dir to pick another directory." );
	}

	/**
	 * Stops when a log directory that exists already is not private to the
	 * user that runs the command. The command does not change such a directory.
	 *
	 * @return void
	 */
	private function check_private_dir(): void {
		$mode  = fileperms( $this->log_dir );
		$owner = fileowner( $this->log_dir );
		$euid  = function_exists( 'posix_geteuid' ) ? posix_geteuid() : null;

		if ( false !== $mode && false !== $owner && self::dir_is_private( $mode, $owner, $euid ) ) {
			return;
		}

		$this->stop( "The log directory {$this->log_dir} exists and is not private. It must belong to the user that runs the command and give no access to other users, for example with mode 700. Use --log-dir to pick a new directory, or run: chmod 700 {$this->log_dir}" );
	}

	/**
	 * Asks for the site URL before a real run changes anything.
	 *
	 * @return void
	 */
	private function confirm(): void {
		if ( $this->dry_run || $this->assume_yes ) {
			return;
		}

		fwrite( STDOUT, "\nThis run changes {$this->home_url}.\nType the site URL to continue: " ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$typed = trim( (string) fgets( STDIN ) );

		if ( $typed !== $this->home_url ) {
			$this->stop( 'The typed text does not match the site URL. Nothing changed.' );
		}
	}

	/**
	 * Runs a WP-CLI command in a new process and logs it.
	 *
	 * STDERR goes to a temporary file: WP-CLI reads STDOUT to the end before
	 * STDERR, so a long STDERR in a pipe could block the process.
	 *
	 * The command gets the global parameters from global_args() in front of
	 * the arguments. The log shows only the arguments, so it never shows the
	 * user value.
	 *
	 * With a preview spec, the process loads preview-boot.php with `--require`
	 * and reads the spec from the environment, see Preview.
	 *
	 * @param string[]   $args    Command and arguments, without `wp`.
	 * @param bool       $quiet   Whether to keep the output off the screen and out of the log.
	 * @param array|null $preview Preview spec, see Preview::spec(). Null for none.
	 * @return int Exit code. STDOUT is in $out, STDERR in $err.
	 */
	private function wp( array $args, bool $quiet = false, ?array $preview = null ): int {
		$this->log->line( '$ wp ' . implode( ' ', $args ) );

		$config   = WP_CLI::get_config();
		$globals  = self::global_args( is_array( $config ) ? $config : [] );
		$err_file = (string) tempnam( sys_get_temp_dir(), 'divi-cutover-err' );
		$command  = implode( ' ', array_map( 'escapeshellarg', $args ) ) . ' 2>' . escapeshellarg( $err_file );
		if ( null !== $preview ) {
			$this->log->line( Preview::describe( $preview ) );
			$command = '--require=' . escapeshellarg( __DIR__ . '/preview-boot.php' ) . " {$command}";
			putenv( Preview::ENV . '=' . wp_json_encode( $preview ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The launched process inherits the environment.
		}
		if ( '' !== $globals ) {
			// In front of the command, so WP-CLI reads them as global parameters also in strict
			// arguments mode. They come after the copies that WP-CLI adds, so their values win.
			$command = "{$globals} {$command}";
		}

		try {
			$result = WP_CLI::runcommand(
				$command,
				[
					'launch'     => true,
					'return'     => 'all',
					'exit_error' => false,
				]
			);
		} finally {
			if ( null !== $preview ) {
				putenv( Preview::ENV ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Removes the variable again.
			}
		}

		$this->out = trim( (string) $result->stdout );
		$this->err = trim( (string) file_get_contents( $err_file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $err_file );

		$output = trim( $this->out . "\n" . $this->err );
		if ( '' !== $output ) {
			$this->log->line( $quiet ? '(output hidden, ' . strlen( $output ) . ' characters)' : $output );
		}

		return (int) $result->return_code;
	}

	/**
	 * Runs a WP-CLI command and stops when it fails.
	 *
	 * @param string[]   $args    Command and arguments, without `wp`.
	 * @param bool       $quiet   Whether to keep the output off the screen and out of the log.
	 * @param array|null $preview Preview spec, see Preview::spec(). Null for none.
	 * @return void
	 */
	private function wpx( array $args, bool $quiet = false, ?array $preview = null ): void {
		$code = $this->wp( $args, $quiet, $preview );
		if ( 0 !== $code ) {
			$this->stop( "command failed with exit code {$code}: wp " . implode( ' ', $args ) );
		}
	}

	/**
	 * Runs a WP-CLI command that changes the site. A dry run only prints it.
	 *
	 * @param string[] $args Command and arguments, without `wp`.
	 * @return void
	 */
	private function mut( array $args ): void {
		if ( $this->dry_run ) {
			$this->log->line( '[dry-run] would run: wp ' . implode( ' ', $args ) );
			return;
		}

		$this->wpx( $args );
	}

	/**
	 * Logs the reason and the step, then ends the run with exit code 1.
	 *
	 * @param string $message Reason.
	 * @return never
	 */
	private function stop( string $message ): never {
		$where = $this->step > 0 ? "step {$this->step}" : 'before step 1';
		$this->log->error_line( "STOP ({$where}): {$message}" );

		if ( ! $this->dry_run && Maintenance::is_on() ) {
			$this->log->line( 'Visitors see a maintenance page for up to one hour, because the content is not converted. A run with --from continues from the failed step and shows the site after step ' . self::HIDDEN_STEPS[1] . '. To show the site now, run: wp option delete ' . Maintenance::OPTION );
		}

		if ( $this->dry_run && $this->options_taken ) {
			$this->option_check();
		}

		WP_CLI::halt( 1 );
	}

	/**
	 * Logs the options and tables that changed since the dry run started.
	 *
	 * @return void
	 */
	private function option_check(): void {
		$this->log->line( '== Option check ==' );
		$diff = Options::diff( $this->options_before, Options::snapshot(), $this->config['runtime_options'] );
		foreach ( Options::report( $diff ) as $line ) {
			$this->log->line( $line );
		}

		$this->log->line( '== Table check ==' );
		$tables = Tables::diff( $this->tables_before, Tables::snapshot() );
		foreach ( Tables::report( $tables, $this->preview_plugins ) as $line ) {
			$this->log->line( $line );
		}

		$this->checks_changed = Tables::changed( $tables ) || [] !== $diff['added'] || [] !== $diff['removed'] || [] !== $diff['changed'];
	}

	/**
	 * Writes a file in the log directory with mode 600.
	 *
	 * @param string $file    Path.
	 * @param string $content Content.
	 * @return void
	 */
	private function write_file( string $file, string $content ): void {
		file_put_contents( $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Log::lock_file( $file );
	}

	/**
	 * Returns the path of the state file.
	 *
	 * @return string Path.
	 */
	private function state_file(): string {
		return "{$this->log_dir}/state";
	}

	/**
	 * Records a finished step in the state file. A dry run records nothing.
	 *
	 * @param int $step Step number.
	 * @return void
	 */
	private function mark_done( int $step ): void {
		if ( $this->dry_run ) {
			return;
		}

		file_put_contents( $this->state_file(), "{$step}\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		Log::lock_file( $this->state_file() );
	}

	/**
	 * Returns the last step that the state file records.
	 *
	 * @return string Step number, or "none".
	 */
	private function last_done(): string {
		$file  = $this->state_file();
		$lines = is_file( $file ) ? file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : [];

		return $lines ? (string) end( $lines ) : 'none';
	}

	/**
	 * Returns an absolute path without a trailing slash. Resolves links when
	 * the directory exists.
	 *
	 * @param string $path Path.
	 * @return string Absolute path.
	 */
	private static function abs_path( string $path ): string {
		if ( ! str_starts_with( $path, '/' ) ) {
			$path = getcwd() . '/' . $path;
		}

		$real = is_dir( $path ) ? realpath( $path ) : false;

		return false !== $real ? $real : rtrim( $path, '/' );
	}

	/**
	 * Sets the `http` scheme on a URL, as core set_url_scheme() does, so that
	 * two URLs compare without their scheme.
	 *
	 * @param string $url URL.
	 * @return string URL with the `http` scheme.
	 */
	private static function http_url( string $url ): string {
		$url = trim( $url );
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'http:' . $url;
		}

		return (string) preg_replace( '#^\w+://#', 'http://', $url );
	}
}
