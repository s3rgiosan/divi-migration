<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Cutover\Cutover;
use S3S\WP\DiviMigration\Cutover\Fixes;
use S3S\WP\DiviMigration\Cutover\Preview;
use WP_CLI;

/**
 * Tests the preview of a cutover dry run: its converter counts match a real
 * run, and the site fixes see the converted content.
 */
class CutoverPreviewTest extends TestCase {

	/**
	 * Divi content with a text module.
	 */
	const DIVI = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor sit amet.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

	/**
	 * Classic content.
	 */
	const CLASSIC = "Lorem ipsum dolor sit amet.\n\nConsectetur <em>adipiscing</em> elit.";

	/**
	 * Plugin file of the Classic Editor stand-in.
	 */
	const CLASSIC_EDITOR = 'classic-editor/classic-editor.php';

	/**
	 * Plugin file of the Bloom stand-in.
	 */
	const BLOOM = 'bloom/bloom.php';

	/**
	 * Map file of the test.
	 *
	 * @var string
	 */
	private string $map = '';

	/**
	 * Preview filters that the test added.
	 *
	 * @var array[]
	 */
	private array $preview_hooks = [];

	/**
	 * Writes an empty map.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->map = wp_tempnam( 'divi-migration-map' );
		file_put_contents( $this->map, '{}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
	}

	/**
	 * Removes the map, the preview filters and the stand-in filter.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_delete_file( $this->map );
		$this->remove_preview();
		remove_filter( 'use_block_editor_for_post_type', '__return_false', 100 );

		parent::tear_down();
	}

	/**
	 * A dry run with the preview reports the same counts as a real run of
	 * steps 6 and 8 on the same content, with Classic Editor active before the
	 * run. Without the preview, Classic Editor makes the dry run skip every post.
	 *
	 * @return void
	 */
	public function test_dry_run_counts_match_a_real_run(): void {
		$builder = [ $this->insert_post( self::DIVI, 0, 'page' ), $this->insert_post( self::DIVI, 0, 'post' ) ];
		$classic = [ $this->insert_post( self::CLASSIC ), $this->insert_post( self::CLASSIC, 0, 'page' ) ];

		update_option( 'active_plugins', [ self::CLASSIC_EDITOR ] );
		update_option( 'classic-editor-replace', 'classic' );

		$config = $this->config();

		// Dry run without the preview: Classic Editor is loaded.
		$this->boot_plugins();
		$old = $this->step_8_passes( $config, true );

		$this->assertSame( 0, $old['builder']['converted'] );
		$this->assertSame( 0, $old['classic']['converted'] );

		// Dry run with the preview of the site after step 7, with --preview-plugins.
		$this->add_preview( Preview::spec( $config, 7, [ self::CLASSIC_EDITOR, self::BLOOM ], get_template(), true ) );
		$this->boot_plugins();
		$dry = $this->step_8_passes( $config, true );
		$this->remove_preview();

		// The dry run changed nothing.
		$this->assertSame( [ self::CLASSIC_EDITOR ], get_option( 'active_plugins' ) );
		foreach ( array_merge( $builder, $classic ) as $id ) {
			$this->assertFalse( metadata_exists( 'post', $id, Content::BACKUP_META ) );
		}

		// Real run: step 6 deactivates Classic Editor, step 8 converts.
		update_option( 'active_plugins', [] );
		$this->boot_plugins();
		$real = $this->step_8_passes( $config, false );

		$this->assertSame( $real, $dry );
		$this->assertGreaterThanOrEqual( 2, $real['builder']['converted'] );
		$this->assertGreaterThanOrEqual( 2, $real['classic']['converted'] );

		foreach ( array_merge( $builder, $classic ) as $id ) {
			$this->assertTrue( Content::is_converted( get_post( $id ) ) );
		}
	}

	/**
	 * The spec applies the steps up to its step.
	 *
	 * @return void
	 */
	public function test_spec_follows_the_steps(): void {
		$config    = $this->config();
		$installed = [ self::CLASSIC_EDITOR, self::BLOOM, 'lorem-forms/lorem-forms.php', 'ipsum.php' ];

		$config['new_theme']         = 'new-theme';
		$config['plugins']           = [ 'lorem-forms', 'ipsum', 'missing-plugin' ];
		$config['page_template_ids'] = [ 12 ];
		$config['page_template']     = 'page-wide';

		$step_2 = Preview::spec( $config, 2, $installed, 'parent-theme' );
		$this->assertSame( [], $step_2['activate'] );
		$this->assertSame( [], $step_2['deactivate'] );
		$this->assertSame( '', $step_2['stylesheet'] );

		$step_7 = Preview::spec( $config, 7, $installed, 'parent-theme', true );
		$this->assertSame( [ 'lorem-forms/lorem-forms.php', 'ipsum.php' ], $step_7['activate'] );
		$this->assertSame( [], $step_7['skipped'] );
		$this->assertSame( [ self::CLASSIC_EDITOR ], $step_7['deactivate'] );
		$this->assertSame( 'new-theme', $step_7['stylesheet'] );
		$this->assertSame( 'parent-theme', $step_7['template'] );
		$this->assertSame( [ 12 => 'page-wide' ], $step_7['page_templates'] );

		$step_12 = Preview::spec( $config, 12, $installed, 'parent-theme' );
		$this->assertSame( [ self::CLASSIC_EDITOR, self::BLOOM ], $step_12['deactivate'] );
	}

	/**
	 * By default the preview loads no plugin of step 3 and names them. With
	 * `--preview-plugins` it loads them. Both modes leave out Classic Editor.
	 *
	 * @return void
	 */
	public function test_preview_loads_step_3_plugins_only_with_the_flag(): void {
		$config            = $this->config();
		$config['plugins'] = [ 'lorem-forms' ];
		$installed         = [ self::CLASSIC_EDITOR, 'lorem-forms/lorem-forms.php' ];

		update_option( 'active_plugins', [ self::CLASSIC_EDITOR, 'akismet/akismet.php' ] );

		$default = Preview::spec( $config, 7, $installed, get_template() );
		$this->assertSame( [], $default['activate'] );
		$this->assertSame( [ 'lorem-forms/lorem-forms.php' ], $default['skipped'] );
		$this->assertStringContainsString( 'does not load the step 3 plugins lorem-forms/lorem-forms.php', Preview::describe( $default ) );

		$this->add_preview( $default );
		$this->assertSame( [ 'akismet/akismet.php' ], get_option( 'active_plugins' ) );
		$this->remove_preview();

		$this->add_preview( Preview::spec( $config, 7, $installed, get_template(), true ) );
		$this->assertSame( [ 'akismet/akismet.php', 'lorem-forms/lorem-forms.php' ], get_option( 'active_plugins' ) );
		$this->remove_preview();

		$this->assertSame( [ self::CLASSIC_EDITOR, 'akismet/akismet.php' ], get_option( 'active_plugins' ) );
	}

	/**
	 * The active plugins get the activated plugins, sorted, and lose the deactivated ones.
	 *
	 * @return void
	 */
	public function test_active_plugins(): void {
		$spec = [
			'activate'   => [ 'lorem/lorem.php', 'akismet/akismet.php' ],
			'deactivate' => [ self::CLASSIC_EDITOR ],
		];

		$this->assertSame(
			[ 'akismet/akismet.php', 'lorem/lorem.php', 'zeta/zeta.php' ],
			Preview::active_plugins( [ 'zeta/zeta.php', self::CLASSIC_EDITOR, 'akismet/akismet.php' ], $spec )
		);
		$this->assertSame( [ 'lorem/lorem.php' ], Preview::active_plugins( false, [ 'activate' => [ 'lorem/lorem.php' ] ] ) );

		// A real run keeps network-active plugins, so the preview does not filter them.
		$this->assertNotContains( 'site_option_active_sitewide_plugins', array_column( Preview::hooks( $spec ), 0 ) );
	}

	/**
	 * The preview filters change what the process reads, not the database.
	 *
	 * @return void
	 */
	public function test_hooks_change_what_wordpress_reads(): void {
		global $wpdb;

		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_post_meta( $page, '_wp_page_template', 'default' );
		update_option( 'active_plugins', [ self::CLASSIC_EDITOR ] );

		$this->add_preview(
			[
				'step'           => 7,
				'activate'       => [ 'lorem/lorem.php' ],
				'deactivate'     => [ self::CLASSIC_EDITOR ],
				'stylesheet'     => 'lorem-theme',
				'template'       => 'ipsum-theme',
				'page_templates' => [ $page => 'page-wide' ],
			]
		);

		$this->assertSame( [ 'lorem/lorem.php' ], get_option( 'active_plugins' ) );
		$this->assertSame( 'lorem-theme', get_stylesheet() );
		$this->assertSame( 'ipsum-theme', get_template() );
		$this->assertSame( 'page-wide', get_post_meta( $page, '_wp_page_template', true ) );
		$this->assertSame( [ 'page-wide' ], get_post_meta( $page, '_wp_page_template', false ) );

		$stored = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'active_plugins'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( [ self::CLASSIC_EDITOR ], maybe_unserialize( $stored ) );

		$this->remove_preview();

		$this->assertSame( 'default', get_post_meta( $page, '_wp_page_template', true ) );
	}

	/**
	 * The spec goes through the environment as JSON and comes back the same.
	 *
	 * @return void
	 */
	public function test_spec_round_trip_through_the_environment(): void {
		$spec = Preview::spec( $this->config(), 12, [ self::CLASSIC_EDITOR ], get_template() );

		putenv( Preview::ENV . '=' . wp_json_encode( $spec ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The test sets the variable as the cutover does.
		$read = Preview::from_env();
		putenv( Preview::ENV ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Removes it again.

		$this->assertSame( $spec, $read );
		$this->assertNull( Preview::from_env() );
		$this->assertStringContainsString( 'does not load ' . self::CLASSIC_EDITOR, Preview::describe( $spec ) );
	}

	/**
	 * In a dry run with the preview, the fixes read the content that step 8
	 * would save. The change they report is the change that the real run
	 * makes after the conversion, and the dry run saves nothing.
	 *
	 * @return void
	 */
	public function test_fixes_preview_matches_the_real_fixes(): void {
		$id = $this->insert_post( self::DIVI, 0, 'page' );

		add_filter( 's3s_divi_migration_cutover_config', fn() => $this->config() );

		$seen = [];
		add_action(
			Cutover::FIXES_HOOK,
			function ( bool $dry_run, Fixes $fixes ) use ( $id, &$seen ) {
				$content = (string) $fixes->content( $id );
				$seen[]  = $content;

				$fixes->update( $id, str_replace( 'Lorem ipsum dolor sit amet.', 'Dolor sit amet.', $content ), 'shorter text' );
			},
			10,
			2
		);

		$this->command(
			'fixes',
			[],
			[
				'dry-run' => true,
				'preview' => true,
			]
		);

		$this->assertStringContainsString( '<!-- wp:', $seen[0] );
		$this->assertStringContainsString( "Would change post {$id}: shorter text", implode( "\n", $this->messages( 'log' ) ) );
		$this->assertSame( self::DIVI, get_post( $id )->post_content );

		$expected = str_replace( 'Lorem ipsum dolor sit amet.', 'Dolor sit amet.', $seen[0] );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'post_type' => 'page' ] )[ $id ] );
		$this->command( 'fixes' );

		$this->assertSame( $seen[0], $seen[1] );
		$this->assertStringContainsString( "Changed post {$id}: shorter text", implode( "\n", $this->messages( 'log' ) ) );
		$this->assertSame( $expected, get_post( $id )->post_content );
	}

	/**
	 * In a dry run, a second fix of the same post sees the first change, and
	 * an update that changes nothing is not recorded.
	 *
	 * @return void
	 */
	public function test_fixes_chain_in_a_dry_run(): void {
		$id    = $this->insert_post( self::CLASSIC );
		$fixes = new Fixes( true );

		$this->assertTrue( $fixes->update( $id, 'Lorem.', 'first' ) );
		$this->assertSame( 'Lorem.', $fixes->content( $id ) );
		$this->assertFalse( $fixes->update( $id, 'Lorem.', 'same' ) );
		$this->assertTrue( $fixes->update( $id, 'Ipsum.', 'second' ) );

		$this->assertCount( 2, $fixes->changes() );
		$this->assertSame( self::CLASSIC, get_post( $id )->post_content );
		$this->assertSame( 'Fix changes through the helper: 2 in 1 posts (dry run, nothing saved).', array_slice( $fixes->report(), -1 )[0] );
	}

	/**
	 * A fix saves with the content filters of the post author, as `convert`
	 * does: markup that kses strips stays for an author with
	 * `unfiltered_html`, also when the WP-CLI user has none, and goes for an
	 * author without it, also when the WP-CLI user has it. The filters of the
	 * current user come back after the save.
	 *
	 * @return void
	 */
	public function test_fixes_save_with_the_author_filters(): void {
		$markup = '<p>Lorem.</p><iframe src="https://example.com/embed/"></iframe>';
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$writer = self::factory()->user->create( [ 'role' => 'contributor' ] );
		$own    = self::factory()->post->create(
			[
				'post_author'  => $admin,
				'post_content' => self::CLASSIC,
			]
		);
		$other  = self::factory()->post->create(
			[
				'post_author'  => $writer,
				'post_content' => self::CLASSIC,
			]
		);

		wp_set_current_user( 0 );
		kses_init();

		( new Fixes( false ) )->update( $own, $markup, 'embed' );

		$this->assertSame( 10, has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );

		wp_set_current_user( $admin );
		kses_init();

		( new Fixes( false ) )->update( $other, $markup, 'embed' );

		$this->assertFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
		$this->assertSame( $markup, get_post( $own )->post_content );
		$this->assertStringNotContainsString( '<iframe', get_post( $other )->post_content );
		$this->assertStringContainsString( '<p>Lorem.</p>', get_post( $other )->post_content );
	}

	/**
	 * `--preview` needs `--dry-run`.
	 *
	 * @return void
	 */
	public function test_fixes_preview_needs_dry_run(): void {
		add_action( Cutover::FIXES_HOOK, '__return_null' );

		$this->expectException( \WP_CLI_Error::class );
		$this->command( 'fixes', [], [ 'preview' => true ] );
	}

	/**
	 * Returns valid site values with the test map. The new theme is the
	 * active theme, so the preview loads a theme that exists.
	 *
	 * @return array Site values.
	 */
	private function config(): array {
		return \S3S\WP\DiviMigration\Cutover\Config::normalize(
			[
				'old_theme'     => 'Divi',
				'new_theme'     => get_stylesheet(),
				'map'           => $this->map,
				'builder_types' => [ 'post', 'page' ],
				'classic_types' => [ 'post', 'page' ],
			]
		);
	}

	/**
	 * Runs the converter passes of step 8 as the cutover runs them, and
	 * returns the counts of the pass that a real run saves with.
	 *
	 * @param array $config  Site values.
	 * @param bool  $dry_run Whether the cutover is a dry run.
	 * @return array{builder: array, classic: array} Counts of the builder and the classic pass.
	 */
	private function step_8_passes( array $config, bool $dry_run ): array {
		$common = [
			'map'    => $config['map'],
			'format' => 'json',
			'status' => 'publish,draft,private,future,pending',
		];

		$builder_args = $common + [ 'post_type' => implode( ',', $config['builder_types'] ) ];

		// 8b runs in both modes. 8c saves only in a real run.
		$this->command( 'convert', [], $builder_args + [ 'dry-run' => true ] );
		$builder = Cutover::count_rows( WP_CLI::$rows );

		if ( ! $dry_run ) {
			$this->command( 'convert', [], $builder_args );
			$builder = Cutover::count_rows( WP_CLI::$rows );
		}

		$classic_args = $common + [
			'post_type' => implode( ',', $config['classic_types'] ),
			'classic'   => true,
		];
		if ( $dry_run ) {
			$classic_args['dry-run'] = true;
		}

		$this->command( 'convert', [], $classic_args );

		return [
			'builder' => $builder,
			'classic' => Cutover::count_rows( WP_CLI::$rows ),
		];
	}

	/**
	 * Loads the plugins as a new process does: the Classic Editor stand-in
	 * adds its filter only when it is active. Classic Editor 1.7.0 adds this
	 * filter on `plugins_loaded` when its `classic-editor-replace` option
	 * selects the classic editor and users may not choose.
	 *
	 * @return void
	 */
	private function boot_plugins(): void {
		remove_filter( 'use_block_editor_for_post_type', '__return_false', 100 );

		$active  = in_array( self::CLASSIC_EDITOR, (array) get_option( 'active_plugins', [] ), true );
		$classic = ! in_array( get_option( 'classic-editor-replace' ), [ 'block', 'no-replace' ], true );
		$choose  = 'allow' === get_option( 'classic-editor-allow-users' );

		if ( $active && $classic && ! $choose ) {
			add_filter( 'use_block_editor_for_post_type', '__return_false', 100 );
		}
	}

	/**
	 * Adds the preview filters of a spec, as preview-boot.php does.
	 *
	 * @param array $spec Spec.
	 * @return void
	 */
	private function add_preview( array $spec ): void {
		$this->preview_hooks = Preview::hooks( $spec );

		foreach ( $this->preview_hooks as [ $hook, $callback, $priority, $args ] ) {
			add_filter( $hook, $callback, $priority, $args );
		}
	}

	/**
	 * Removes the preview filters.
	 *
	 * @return void
	 */
	private function remove_preview(): void {
		foreach ( $this->preview_hooks as [ $hook, $callback, $priority ] ) {
			remove_filter( $hook, $callback, $priority );
		}

		$this->preview_hooks = [];
	}
}
