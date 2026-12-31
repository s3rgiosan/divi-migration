<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Leftovers\Catalog;
use S3S\WP\DiviMigration\Leftovers\Scan;
use S3S\WP\DiviMigration\PageLayout;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Excerpt;
use S3S\WP\DiviMigration\Rules\FullwidthHeader;
use S3S\WP\DiviMigration\Rules\Row;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\Targets\CoreCover;
use S3S\WP\DiviMigration\ThemeKit;
use WP_CLI;
use WP_Post;
use WP_Theme_JSON;

/**
 * Tests `wp divi-migration theme-kit`, which copies the Divi compatibility
 * kit into a theme, and the copied PHP modules.
 */
class ThemeKitTest extends TestCase {

	/**
	 * Namespace that the tests give the copy.
	 */
	const NAMESPACE = 'KitTest\\Theme';

	/**
	 * Temporary theme folder.
	 *
	 * @var string
	 */
	private string $theme_dir = '';

	/**
	 * Creates a temporary theme folder with a style.css.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->theme_dir = trailingslashit( get_temp_dir() ) . 'divi-migration-kit-' . wp_generate_password( 8, false ) . '/example-theme';

		wp_mkdir_p( $this->theme_dir );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/style.css', "/*\nTheme Name: Example\nText Domain: example-theme\n*/\n" );
	}

	/**
	 * Removes the temporary theme folder.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( '' !== $this->theme_dir && is_dir( dirname( $this->theme_dir ) ) ) {
			$this->remove_directory( dirname( $this->theme_dir ) );
		}

		parent::tear_down();
	}

	/**
	 * The copy writes the PHP modules, the stylesheets and the partials, with
	 * the theme's namespace, text domain and hook prefix, and prints the
	 * lines that the theme must add.
	 *
	 * @return void
	 */
	public function test_copies_the_kit_with_the_theme_names(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		$this->assertSame( [ 'file', 'status' ], WP_CLI::$fields );
		$this->assertSame( [ 'create' ], array_values( array_unique( array_column( WP_CLI::$rows, 'status' ) ) ) );

		$files = array_column( WP_CLI::$rows, 'file' );

		foreach ( [ 'includes/DiviCompat/Kit.php', 'includes/DiviCompat/Menus.php', 'assets/css/divi-compat/index.css', 'assets/css/divi-compat/index.bundle.css', 'assets/css/divi-compat/base/layout.css', 'assets/css/divi-compat/blocks/columns.css', 'styles/row.json', 'styles/section.json', 'templates/page-sidebar-right.html', 'templates/single-full-width.html', 'parts/sidebar.html' ] as $file ) {
			$this->assertContains( $file, $files );
			$this->assertFileExists( $this->theme_dir . '/' . $file );
		}

		$this->assertNotContains( 'theme.json', $files );
		$this->assertFileDoesNotExist( $this->theme_dir . '/theme.json' );
		// The copy also builds the CSS bundle.
		$this->assertSame( count( $this->kit_files() ) + 1, count( $files ) );

		$menus = $this->read( 'includes/DiviCompat/Menus.php' );

		$this->assertStringContainsString( "namespace KitTest\\Theme\\DiviCompat;\n", $menus );
		$this->assertStringContainsString( "__( 'Primary Menu', 'example-theme' )", $menus );
		$this->assertStringContainsString( "apply_filters( 'example_theme_block_menus', false )", $menus );

		foreach ( $files as $file ) {
			if ( 'assets/css/divi-compat/index.bundle.css' === $file ) {
				continue;
			}

			if ( ! str_ends_with( $file, '.php' ) ) {
				$this->assertSame( $this->read_kit( $file ), $this->read( $file ), $file );
				continue;
			}

			$contents = $this->read( $file );

			$this->assertStringNotContainsString( 'namespace DiviCompat;', $contents, $file );
			$this->assertStringNotContainsString( "'divi-compat'", $contents, $file );
			$this->assertStringNotContainsString( 'divi_compat_', $contents, $file );
		}

		$this->assertContains( 'Wrote ' . count( $files ) . ' files to ' . realpath( $this->theme_dir ) . '.', $this->messages( 'success' ) );

		$log = $this->messages( 'log' );

		$this->assertContains( "\trequire_once __DIR__ . '/includes/DiviCompat/Kit.php';", $log );
		$this->assertContains( "\t\\KitTest\\Theme\\DiviCompat\\Kit::register();", $log );
		$this->assertContains( "\twp_enqueue_style( 'example-theme-divi-compat', get_theme_file_uri( 'assets/css/divi-compat/index.bundle.css' ), [], wp_get_theme()->get( 'Version' ) );", $log );
		$this->assertContains( "\tadd_editor_style( 'assets/css/divi-compat/index.bundle.css' );", $log );
		$this->assertContains( 'Merge ' . untrailingslashit( S3S_DIVI_MIGRATION_PATH ) . '/kit/theme.json into the theme.json:', $log );
	}

	/**
	 * `--text-domain`, `--prefix`, `--php-dir` and `--css-dir` replace the
	 * defaults.
	 *
	 * @return void
	 */
	public function test_options_replace_the_defaults(): void {
		$this->command(
			'theme_kit',
			[ $this->theme_dir ],
			$this->flags(
				[
					'text-domain' => 'other-domain',
					'prefix'      => 'other',
					'php-dir'     => 'src/Compat/',
					'css-dir'     => 'css/compat',
				]
			)
		);

		$menus = $this->read( 'src/Compat/Menus.php' );

		$this->assertStringContainsString( "'other-domain'", $menus );
		$this->assertStringContainsString( "'other_block_menus'", $menus );
		$this->assertFileExists( $this->theme_dir . '/css/compat/index.css' );
		$this->assertContains( "\trequire_once __DIR__ . '/src/Compat/Kit.php';", $this->messages( 'log' ) );
	}

	/**
	 * Without a `Text Domain` header, the text domain is the folder name.
	 *
	 * @return void
	 */
	public function test_text_domain_falls_back_to_the_folder_name(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/style.css', "/*\nTheme Name: Example\n*/\n" );

		$options = ( new ThemeKit() )->options( $this->theme_dir, [ 'namespace' => self::NAMESPACE ] );

		$this->assertSame( 'example-theme', $options['text_domain'] );
		$this->assertSame( 'example_theme', $options['prefix'] );
	}

	/**
	 * A dry run lists the files and writes nothing.
	 *
	 * @return void
	 */
	public function test_dry_run_writes_nothing(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'dry-run' => true ] ) );

		$this->assertNotEmpty( WP_CLI::$rows );
		$this->assertDirectoryDoesNotExist( $this->theme_dir . '/includes' );
		$this->assertDirectoryDoesNotExist( $this->theme_dir . '/styles' );
		$this->assertContains( 'Dry run: nothing was written.', $this->messages( 'log' ) );
		$this->assertSame( [], $this->messages( 'success' ) );
	}

	/**
	 * A file with other contents stops the copy before any write, unless
	 * `--force` is passed. A file with the same contents is `unchanged`.
	 *
	 * @return void
	 */
	public function test_refuses_to_overwrite_without_force(): void {
		wp_mkdir_p( $this->theme_dir . '/styles' );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test files.
		file_put_contents( $this->theme_dir . '/styles/row.json', "{}\n" );
		file_put_contents( $this->theme_dir . '/styles/text.json', $this->read_kit( 'styles/text.json' ) );
		// phpcs:enable

		try {
			$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );
			$this->fail( 'The command did not stop.' );
		} catch ( \WP_CLI_Error $e ) {
			$this->assertSame( '1 files exist with other contents: styles/row.json. Pass --force to overwrite them. Nothing was written.', $e->getMessage() );
		}

		$statuses = array_column( WP_CLI::$rows, 'status', 'file' );

		$this->assertSame( 'exists', $statuses['styles/row.json'] );
		$this->assertSame( 'unchanged', $statuses['styles/text.json'] );
		$this->assertSame( 'create', $statuses['styles/section.json'] );
		$this->assertFileDoesNotExist( $this->theme_dir . '/styles/section.json' );
		$this->assertSame( "{}\n", $this->read( 'styles/row.json' ) );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'force' => true ] ) );

		$statuses = array_column( WP_CLI::$rows, 'status', 'file' );

		$this->assertSame( 'overwrite', $statuses['styles/row.json'] );
		$this->assertSame( 'unchanged', $statuses['styles/text.json'] );
		$this->assertSame( $this->read_kit( 'styles/row.json' ), $this->read( 'styles/row.json' ) );
		$this->assertContains( 'Wrote ' . count( $this->kit_files() ) . ' files to ' . realpath( $this->theme_dir ) . '.', $this->messages( 'success' ) );
	}

	/**
	 * A dry run reports the files that exist with other contents and goes on.
	 *
	 * @return void
	 */
	public function test_dry_run_warns_about_existing_files(): void {
		wp_mkdir_p( $this->theme_dir . '/styles' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/styles/row.json', "{}\n" );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'dry-run' => true ] ) );

		$this->assertSame( [ '1 files exist with other contents: styles/row.json. Pass --force to overwrite them.' ], $this->messages( 'warning' ) );
		$this->assertSame( "{}\n", $this->read( 'styles/row.json' ) );
	}

	/**
	 * A template or template part that the theme changed stays, with and
	 * without `--force`, and does not stop the copy. A deleted one stays out
	 * of a later copy, and comes back with `--templates`.
	 *
	 * @return void
	 */
	public function test_changed_templates_and_parts_are_kept(): void {
		$files   = [ 'parts/sidebar.html', 'templates/page-with-title.html' ];
		$changed = "<!-- wp:paragraph -->\n<p>Lorem</p>\n<!-- /wp:paragraph -->\n";

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
			file_put_contents( $this->theme_dir . '/' . $file, $changed );
		}

		foreach ( [ [], [ 'force' => true ] ] as $flags ) {
			$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( $flags ) );

			$statuses = array_column( WP_CLI::$rows, 'status', 'file' );

			foreach ( $files as $file ) {
				$this->assertSame( 'kept', $statuses[ $file ], $file );
				$this->assertSame( $changed, $this->read( $file ), $file );
			}
		}

		wp_delete_file( $this->theme_dir . '/parts/sidebar.html' );
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'force' => true ] ) );

		$this->assertSame( 'skipped', array_column( WP_CLI::$rows, 'status', 'file' )['parts/sidebar.html'] );
		$this->assertFileDoesNotExist( $this->theme_dir . '/parts/sidebar.html' );
		$this->assertContains( 'The theme has the kit, but not these templates and parts of the kit: parts/sidebar.html. Pass --templates to copy them.', $this->messages( 'warning' ) );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'templates' => true ] ) );

		$this->assertSame( $this->read_kit( 'parts/sidebar.html' ), $this->read( 'parts/sidebar.html' ) );
	}

	/**
	 * The CSS bundle holds every imported stylesheet, in the order of the
	 * imports, and no `@import`. It has the status rules of other files.
	 *
	 * @return void
	 */
	public function test_css_bundle_holds_every_partial(): void {
		$file = 'assets/css/divi-compat/index.bundle.css';

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		$bundle = $this->read( $file );
		$last   = 0;

		$this->assertStringNotContainsString( '@import', $bundle );
		$this->assertDoesNotMatchRegularExpression( '/url\(/', $bundle );

		preg_match_all( '#^@import "\./([^"]+)";#m', $this->read_kit( 'css/index.css' ), $imports );

		$partials = array_filter( $this->kit_files(), fn( string $path ) => str_starts_with( $path, 'css/' ) && 'css/index.css' !== $path );

		$this->assertEqualsCanonicalizing( array_values( $partials ), array_map( fn( string $path ) => 'css/' . $path, $imports[1] ) );

		foreach ( $imports[1] as $import ) {
			$position = strpos( $bundle, $this->read_kit( 'css/' . $import ) );

			$this->assertIsInt( $position, $import );
			$this->assertGreaterThan( $last, $position, $import );
			$last = $position;
		}

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );
		$this->assertSame( 'unchanged', array_column( WP_CLI::$rows, 'status', 'file' )[ $file ] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/' . $file, "body {}\n" );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'dry-run' => true ] ) );
		$this->assertSame( 'exists', array_column( WP_CLI::$rows, 'status', 'file' )[ $file ] );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'force' => true ] ) );
		$this->assertSame( 'overwrite', array_column( WP_CLI::$rows, 'status', 'file' )[ $file ] );
		$this->assertSame( $bundle, $this->read( $file ) );
	}

	/**
	 * One query counts the comments of the queried posts, with the same
	 * numbers as `get_comments()`. A new comment shows at once, and a filter
	 * on the comment queries applies.
	 *
	 * @return void
	 */
	public function test_copied_comment_counts_use_one_query(): void {
		global $wpdb;

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$counts = $this->module( 'CommentCounts' );
		$posts  = self::factory()->post->create_many( 3 );

		foreach ( $posts as $index => $post_id ) {
			self::factory()->comment->create_many( $index + 1, [ 'comment_post_ID' => $post_id ] );
			self::factory()->comment->create(
				[
					'comment_post_ID' => $post_id,
					'comment_type'    => 'pingback',
				]
			);
		}

		// Old comments have an empty type.
		$old = self::factory()->comment->create( [ 'comment_post_ID' => $posts[0] ] );
		$wpdb->update( $wpdb->comments, [ 'comment_type' => '' ], [ 'comment_ID' => $old ] );
		wp_cache_set_comments_last_changed();

		$counts->register();
		get_posts( [ 'suppress_filters' => false ] );

		$queries = [];
		$record  = function ( $query ) use ( &$queries, $wpdb ) {
			if ( str_contains( $query, 'COUNT' ) && str_contains( $query, $wpdb->comments ) ) {
				$queries[] = $query;
			}

			return $query;
		};

		add_filter( 'query', $record );
		$this->assertSame( [ '2', '2', '3' ], array_map( fn( int $post_id ) => get_comments_number( $post_id ), $posts ) );
		$this->assertCount( 1, $queries );

		self::factory()->comment->create( [ 'comment_post_ID' => $posts[2] ] );
		$queries = [];
		$this->assertSame( '4', get_comments_number( $posts[2] ) );
		$this->assertSame( '2', get_comments_number( $posts[0] ) );
		$this->assertCount( 1, $queries );
		remove_filter( 'query', $record );

		$filter = fn() => 7;

		add_filter( 'comments_pre_query', $filter );
		$this->assertSame( '7', get_comments_number( $posts[0] ) );
		remove_filter( 'comments_pre_query', $filter );
		$this->assertSame( '2', get_comments_number( $posts[0] ) );
	}

	/**
	 * A text of the Comments Count block that is not a string is left out,
	 * without a PHP warning.
	 *
	 * @return void
	 */
	public function test_copied_comment_counts_ignore_non_string_texts(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$counts = $this->module( 'CommentCounts' );
		$post   = self::factory()->post->create();
		$markup = '<div class="wp-block-post-comments-count">0</div>';
		$render = function ( array $texts ) use ( $counts, $markup, $post ) {
			$parsed = [
				'blockName'    => 'core/post-comments-count',
				'attrs'        => [ 'metadata' => [ 'diviComments' => $texts ] ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			];

			return $counts->print_text( $markup, $parsed, new \WP_Block( $parsed, [ 'postId' => $post ] ) );
		};

		$this->assertSame( $markup, $render( [ 'zero' => [ 'Lorem' ] ] ) );
		$this->assertSame(
			'<div class="wp-block-post-comments-count">Lorem</div>',
			$render(
				[
					'zero'           => 'Lorem',
					'prefix'         => [ '|' ],
					'prefixTaxonomy' => [ 'category' ],
				]
			)
		);
	}

	/**
	 * While a Post Excerpt block renders, core does not build its excerpt, and
	 * core's filter comes back at the same priority. A protected post keeps
	 * core's result, and the filter stays when another callback of its
	 * priority runs after it.
	 *
	 * @return void
	 */
	public function test_copied_excerpts_skip_core_excerpt_in_the_block(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$excerpts = $this->module( 'Excerpts' );
		$block    = [ 'blockName' => 'core/post-excerpt' ];
		$post     = self::factory()->post->create_and_get(
			[
				'post_content' => '<p>Lorem ipsum.</p>',
				'post_excerpt' => '',
			]
		);
		$locked   = self::factory()->post->create_and_get(
			[
				'post_excerpt'  => '',
				'post_password' => 'lorem',
			]
		);

		$this->assertSame( 10, has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) );

		$excerpts->start_excerpt( $block );
		$excerpts->start_excerpt( $block );

		$this->assertFalse( has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) );
		$this->assertSame( 'Lorem ipsum.', get_the_excerpt( $post ) );
		$this->assertSame( wp_trim_excerpt( '', $locked ), $excerpts->get_excerpt( '', $locked ) );

		$excerpts->stop_excerpt( '' );

		$this->assertSame( 10, has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) );
		$this->assertSame( 'manual', $excerpts->get_excerpt( 'manual', $locked ) );

		add_filter( 'get_the_excerpt', 'strval' );
		$excerpts->start_excerpt( $block );
		$this->assertSame( 10, has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) );
		$excerpts->stop_excerpt( '' );
		remove_filter( 'get_the_excerpt', 'strval' );
	}

	/**
	 * Invalid options stop the command with an error.
	 *
	 * @dataProvider data_invalid_options
	 *
	 * @param array  $flags   Flags that replace the valid ones.
	 * @param string $message Start of the error message.
	 * @return void
	 */
	public function test_invalid_options_stop_the_command( array $flags, string $message ): void {
		try {
			$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( $flags ) );
			$this->fail( 'The command did not stop.' );
		} catch ( \WP_CLI_Error $e ) {
			$this->assertStringStartsWith( $message, $e->getMessage() );
		}

		$this->assertDirectoryDoesNotExist( $this->theme_dir . '/includes' );
	}

	/**
	 * Invalid options and the start of their error messages.
	 *
	 * @return array[]
	 */
	public function data_invalid_options(): array {
		return [
			'no namespace'      => [ [ 'namespace' => '' ], 'Pass the theme\'s PHP namespace' ],
			'invalid namespace' => [ [ 'namespace' => 'Acme\\1Theme' ], 'Pass the theme\'s PHP namespace' ],
			'invalid domain'    => [ [ 'text-domain' => 'Example Theme' ], 'The text domain Example Theme is not valid.' ],
			'invalid prefix'    => [ [ 'prefix' => 'acme-theme' ], 'The hook prefix acme-theme is not valid.' ],
			'parent folder'     => [ [ 'php-dir' => '../outside' ], 'The --php-dir option must be a folder inside the theme' ],
			'absolute folder'   => [ [ 'css-dir' => '/tmp/css' ], 'The --css-dir option must be a folder inside the theme' ],
			'woocommerce mode'  => [ [ 'woocommerce' => 'legacy' ], 'The --woocommerce option must be classic or blocks.' ],
		];
	}

	/**
	 * The classic WooCommerce mode copies one theme template per WooCommerce
	 * template type, each with the legacy template block for its slug. A
	 * template that the theme already has with other contents stays, also
	 * with `--force`, and so do the classic overrides in `woocommerce/`.
	 *
	 * @return void
	 */
	public function test_woocommerce_classic_copies_legacy_templates(): void {
		$slugs = [ 'archive-product', 'product-search-results', 'single-product', 'taxonomy-product_attribute', 'taxonomy-product_cat', 'taxonomy-product_tag' ];

		wp_mkdir_p( $this->theme_dir . '/templates' );
		wp_mkdir_p( $this->theme_dir . '/woocommerce' );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary test files.
		file_put_contents( $this->theme_dir . '/templates/single-product.html', "<!-- wp:paragraph -->\n<p>Lorem</p>\n<!-- /wp:paragraph -->\n" );
		file_put_contents( $this->theme_dir . '/woocommerce/content-product.php', "<?php // Lorem.\n" );
		// phpcs:enable

		$flags = [
			'woocommerce' => 'classic',
			'force'       => true,
		];

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( $flags ) );

		$statuses = array_column( WP_CLI::$rows, 'status', 'file' );

		$this->assertSame( 'kept', $statuses['templates/single-product.html'] );
		$this->assertStringContainsString( '<p>Lorem</p>', $this->read( 'templates/single-product.html' ) );
		$this->assertSame( "<?php // Lorem.\n", $this->read( 'woocommerce/content-product.php' ) );
		$this->assertSame( [ 'These theme templates and parts differ from the kit and stay as they are: templates/single-product.html. To get the copy of the kit, delete the file and run the command again with --templates.' ], $this->messages( 'warning' ) );
		$this->assertSame( array_map( fn( string $slug ) => 'templates/' . $slug . '.html', $slugs ), ( new ThemeKit() )->woocommerce_templates() );

		foreach ( $slugs as $slug ) {
			$file = 'templates/' . $slug . '.html';

			if ( 'single-product' === $slug ) {
				continue;
			}

			$this->assertSame( 'create', $statuses[ $file ], $file );

			$legacy = array_values( array_filter( $this->flatten( parse_blocks( $this->read( $file ) ) ), fn( array $block ) => 'woocommerce/legacy-template' === $block['blockName'] ) );

			$this->assertCount( 1, $legacy, $file );
			$this->assertSame( [ 'template' => $slug ], $legacy[0]['attrs'], $file );
		}

		$this->assertNotEmpty( array_filter( $this->messages( 'log' ), fn( string $line ) => str_starts_with( $line, 'WooCommerce: classic templates.' ) ) );
	}

	/**
	 * The blocks WooCommerce mode copies no WooCommerce template, keeps the
	 * theme's own, and names the theme templates that still hold the legacy
	 * template block. Without the option and without WooCommerce, the copy
	 * has no WooCommerce template; with WooCommerce, the default is classic.
	 *
	 * @return void
	 */
	public function test_woocommerce_blocks_and_default_modes(): void {
		wp_mkdir_p( $this->theme_dir . '/templates' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/templates/archive-product.html', $this->read_kit( 'woocommerce/archive-product.html' ) );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'woocommerce' => 'blocks' ] ) );

		$files = array_column( WP_CLI::$rows, 'file' );

		$this->assertNotContains( 'templates/archive-product.html', $files );
		$this->assertFileDoesNotExist( $this->theme_dir . '/templates/single-product.html' );
		$this->assertFileExists( $this->theme_dir . '/templates/archive-product.html' );
		$this->assertContains( "\tThese theme templates hold the woocommerce/legacy-template block and still render the classic templates: templates/archive-product.html. Delete them to use the block templates.", $this->messages( 'log' ) );

		$kit = new ThemeKit();

		$this->assertSame( 'none', $kit->options( $this->theme_dir, $this->flags() )['woocommerce'] );

		$active = new class() extends ThemeKit {
			/**
			 * WooCommerce is active.
			 *
			 * @return bool
			 */
			protected function woocommerce_active(): bool {
				return true;
			}
		};

		$this->assertSame( 'classic', $active->options( $this->theme_dir, $this->flags() )['woocommerce'] );
		$this->assertSame( 'blocks', $active->options( $this->theme_dir, $this->flags( [ 'woocommerce' => 'blocks' ] ) )['woocommerce'] );
	}

	/**
	 * The map's `woocommerce` value is the default mode, and a different
	 * `--woocommerce` option stops the copy.
	 *
	 * @return void
	 */
	public function test_woocommerce_mode_from_map(): void {
		$map = wp_tempnam( 'divi-migration-map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $map, '{"woocommerce":"blocks"}' );

		try {
			$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'map' => $map ] ) );
		} finally {
			wp_delete_file( $map );
		}

		$this->assertFileDoesNotExist( $this->theme_dir . '/templates/single-product.html' );
		$this->assertContains( "\tconvert with this map replaces the cart and checkout shortcodes with the Cart and Checkout blocks, and puts the account shortcode in a Shortcode block.", $this->messages( 'log' ) );

		$kit = new ThemeKit();

		$this->assertSame( 'classic', $kit->options( $this->theme_dir, $this->flags( [ 'map-woocommerce' => 'classic' ] ) )['woocommerce'] );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The --woocommerce option is blocks, but the map sets woocommerce to classic. Use one mode, so the templates and the converted pages match.' );

		$flags = [
			'woocommerce'     => 'blocks',
			'map-woocommerce' => 'classic',
		];

		$kit->options( $this->theme_dir, $this->flags( $flags ) );
	}

	/**
	 * A folder without a style.css is not a theme.
	 *
	 * @return void
	 */
	public function test_folder_without_style_css_stops_the_command(): void {
		wp_delete_file( $this->theme_dir . '/style.css' );

		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'has no style.css' );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );
	}

	/**
	 * While a post has the excerpt that the conversion stored, the Yoast SEO
	 * social descriptions and the feed get the 55-word excerpt that
	 * WordPress builds from the content. Other descriptions, other objects
	 * and an excerpt that an editor changed stay as they are.
	 *
	 * @return void
	 */
	public function test_copied_excerpts_give_core_excerpt_to_social_and_feed(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$excerpts = $this->module( 'Excerpts' );

		$this->assertSame( Excerpt::SAVED_META, $excerpts::SAVED_META );

		$words  = explode( ' ', trim( str_repeat( 'lorem ipsum dolor sit amet ', 30 ) ) );
		$stored = 'Lorem &quot;ipsum&quot; dolor...';
		$post   = self::factory()->post->create_and_get(
			[
				'post_content' => '<p>' . implode( ' ', $words ) . '</p>',
				'post_excerpt' => $stored,
			]
		);

		$this->assertInstanceOf( WP_Post::class, $post );

		update_post_meta( $post->ID, Excerpt::SAVED_META, $stored );

		$core         = implode( ' ', array_slice( $words, 0, 55 ) ) . ' [&hellip;]';
		$presentation = (object) [
			'model' => (object) [
				'object_type' => 'post',
				'object_id'   => $post->ID,
			],
		];

		$this->assertTrue( $excerpts->has_saved_excerpt( $post ) );
		$this->assertSame( $core, $excerpts->social_description( wp_strip_all_tags( $stored ), $presentation ) );
		$this->assertSame( 'Lorem ipsum.', $excerpts->social_description( 'Lorem ipsum.', $presentation ) );
		$term = (object) [
			'model' => (object) [
				'object_type' => 'term',
				'object_id'   => $post->ID,
			],
		];

		$this->assertSame( $stored, $excerpts->social_description( $stored, $term ) );
		$this->assertSame( $stored, $excerpts->social_description( $stored, null ) );

		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the_excerpt_rss() reads the current post.

		$this->assertSame( $core, $excerpts->feed_excerpt( $stored ) );

		// Inside a Post Excerpt block, the feed text keeps the word limit, and the block keeps its own filter.
		$excerpts->start_excerpt( [ 'blockName' => 'core/post-excerpt' ] );

		$this->assertSame( $core, $excerpts->feed_excerpt( $stored ) );
		$this->assertSame( 10, has_filter( 'wp_trim_words', [ $excerpts, 'keep_words' ] ) );

		$excerpts->stop_excerpt( '' );

		$excerpts->register();

		$this->assertSame( str_replace( '&hellip;', '&#8230;', $core ), apply_filters( 'the_excerpt_rss', $stored ) );

		wp_update_post(
			[
				'ID'           => $post->ID,
				'post_excerpt' => 'Lorem ipsum.',
			]
		);

		$post = get_post( $post->ID );

		$this->assertInstanceOf( WP_Post::class, $post );

		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the_excerpt_rss() reads the current post.

		$this->assertFalse( $excerpts->has_saved_excerpt( $post ) );
		$this->assertSame( 'Lorem ipsum.', $excerpts->feed_excerpt( 'Lorem ipsum.' ) );
		$this->assertSame( 'Lorem ipsum.', $excerpts->social_description( 'Lorem ipsum.', $presentation ) );

		update_post_meta( $post->ID, Excerpt::SAVED_META, 'Lorem ipsum.' );
		wp_update_post(
			[
				'ID'            => $post->ID,
				'post_password' => 'lorem',
			]
		);

		$this->assertSame( 'Lorem ipsum.', $excerpts->social_description( 'Lorem ipsum.', $presentation ) );
	}

	/**
	 * A Comments Count block with Divi's texts prints the text for the
	 * post's number of comments, after its separator. With the link on, the text links to the
	 * comment form, and the block prints nothing for a post with no comments
	 * that takes no comments or pings. A block without the texts keeps the
	 * number. The number counts approved comments only, not pingbacks,
	 * trackbacks or unapproved comments, and the other
	 * `get_comments_number` filters apply to it.
	 *
	 * @return void
	 */
	public function test_copied_comment_counts_print_divi_texts(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$counts = $this->module( 'CommentCounts' );
		$post   = self::factory()->post->create_and_get( [ 'comment_status' => 'open' ] );

		add_filter( 'get_comments_number', [ $counts, 'count_comments' ], 0, 2 );
		$texts  = [
			'zero' => '%s Lorems',
			'one'  => '%s Lorem',
			'more' => '%s Lorems',
		];
		$markup = '<div class="wp-block-post-comments-count is-divi-comments-count">0</div>';
		$render = function ( array $attrs, int $post_id ) use ( $counts, $markup ) {
			$parsed   = [
				'blockName'    => 'core/post-comments-count',
				'attrs'        => $attrs,
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			];
			$instance = new \WP_Block( $parsed, [ 'postId' => $post_id ] );

			return $counts->print_text( $markup, $parsed, $instance );
		};

		$this->assertSame( '<div class="wp-block-post-comments-count is-divi-comments-count">0 Lorems</div>', $render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => false ] ] ], $post->ID ) );

		self::factory()->comment->create( [ 'comment_post_ID' => $post->ID ] );

		foreach ( [ 'pingback', 'trackback' ] as $type ) {
			self::factory()->comment->create(
				[
					'comment_post_ID' => $post->ID,
					'comment_type'    => $type,
				]
			);
		}

		self::factory()->comment->create(
			[
				'comment_post_ID'  => $post->ID,
				'comment_approved' => '0',
			]
		);

		$this->assertSame( '<div class="wp-block-post-comments-count is-divi-comments-count">1 Lorem</div>', $render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => false ] ] ], $post->ID ) );

		$add_five = fn( $count ) => (int) $count + 5;

		add_filter( 'get_comments_number', $add_five );
		$this->assertSame( '<div class="wp-block-post-comments-count is-divi-comments-count">6 Lorems</div>', $render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => false ] ] ], $post->ID ) );
		remove_filter( 'get_comments_number', $add_five );

		self::factory()->comment->create( [ 'comment_post_ID' => $post->ID ] );
		$this->assertSame(
			'<div class="wp-block-post-comments-count is-divi-comments-count"><a href="' . esc_url( get_permalink( $post->ID ) . '#respond' ) . '">2 Lorems</a></div>',
			$render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => true ] ] ], $post->ID )
		);
		$this->assertSame(
			'<div class="wp-block-post-comments-count is-divi-comments-count">| 2 Lorems</div>',
			$render( [ 'metadata' => [ 'diviComments' => $texts + [ 'prefix' => '|' ] ] ], $post->ID )
		);
		$this->assertSame( $markup, $render( [], $post->ID ) );

		// A separator that depends on the categories prints only for a post with categories.
		$page = self::factory()->post->create(
			[
				'post_type'      => 'page',
				'comment_status' => 'open',
			]
		);
		$term = [
			'metadata' => [
				'diviComments' => $texts + [
					'prefix'         => '|',
					'prefixTaxonomy' => 'category',
				],
			],
		];

		self::factory()->comment->create( [ 'comment_post_ID' => $page ] );
		wp_set_object_terms( $post->ID, [ self::factory()->category->create() ], 'category' );

		$this->assertSame( '<div class="wp-block-post-comments-count is-divi-comments-count">1 Lorem</div>', $render( $term, $page ) );
		$this->assertSame( '<div class="wp-block-post-comments-count is-divi-comments-count">| 2 Lorems</div>', $render( $term, $post->ID ) );

		$closed = self::factory()->post->create(
			[
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			]
		);

		$this->assertSame( '', $render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => true ] ] ], $closed ) );
		$this->assertStringContainsString( '0 Lorems', $render( [ 'metadata' => [ 'diviComments' => $texts + [ 'link' => false ] ] ], $closed ) );
	}

	/**
	 * On the front end and in AJAX requests, `get_comments_number()` counts
	 * only approved comments, without pingbacks and trackbacks, as a numeric
	 * string. The Comments Title block and `comments_number()` use this
	 * number. The admin keeps core's number.
	 *
	 * @return void
	 */
	public function test_copied_comment_counts_leave_out_pings(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$counts  = $this->module( 'CommentCounts' );
		$post_id = self::factory()->post->create();

		self::factory()->comment->create( [ 'comment_post_ID' => $post_id ] );

		foreach ( [ 'pingback', 'trackback' ] as $type ) {
			self::factory()->comment->create(
				[
					'comment_post_ID' => $post_id,
					'comment_type'    => $type,
				]
			);
		}

		self::factory()->comment->create(
			[
				'comment_post_ID'  => $post_id,
				'comment_approved' => '0',
			]
		);

		$this->assertSame( '3', get_comments_number( $post_id ) );

		$counts->register();
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( '1', get_comments_number( $post_id ) );
		$this->assertSame( '1', get_comments_number() );

		ob_start();
		comments_number( 'Lorem', 'Ipsum', '% Dolor' );
		$this->assertSame( 'Ipsum', ob_get_clean() );

		$title = do_blocks( '<!-- wp:comments-title {"showPostTitle":false} /-->' );

		$this->assertStringContainsString( '>One response</h2>', $title );

		// Core's number includes the pings, so a post with the number 0 needs no query.
		$empty   = self::factory()->post->create();
		$queries = 0;
		$count   = function ( $comments ) use ( &$queries ) {
			++$queries;

			return $comments;
		};

		add_filter( 'comments_pre_query', $count );
		$this->assertSame( '0', get_comments_number( $empty ) );
		$this->assertSame( 0, $queries );
		$this->assertSame( '1', get_comments_number( $post_id ) );
		$this->assertSame( 1, $queries );
		remove_filter( 'comments_pre_query', $count );

		set_current_screen( 'edit-post' );
		$this->assertSame( '3', get_comments_number( $post_id ) );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( '1', get_comments_number( $post_id ) );

		set_current_screen( 'front' );
	}

	/**
	 * The copied PHP files load, and each module does what Divi did.
	 *
	 * @return void
	 */
	public function test_copied_modules_load_and_run(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$kit = self::NAMESPACE . '\\DiviCompat\\Kit';

		$this->assertTrue( class_exists( $kit, false ) );

		foreach ( $kit::MODULES as $module ) {
			$this->assertTrue( class_exists( $module, false ), $module );
			$this->assertStringStartsWith( self::NAMESPACE . '\\DiviCompat\\', $module );
		}

		// Excerpts: 270 characters without the last partial word, then three dots.
		$excerpts = $this->module( 'Excerpts' );
		$post     = self::factory()->post->create_and_get(
			[
				'post_content' => '<p>' . str_repeat( 'lorem ipsum ', 40 ) . '</p>',
				'post_excerpt' => '',
			]
		);

		$this->assertInstanceOf( WP_Post::class, $post );

		$excerpt = $excerpts->get_excerpt( 'manual', $post );

		$this->assertStringEndsWith( 'ipsum&#46;&#46;&#46;', $excerpt );
		$this->assertLessThanOrEqual( 270, mb_strlen( substr( $excerpt, 0, -15 ) ) );
		$this->assertSame( 'manual', $excerpts->get_excerpt( 'manual', null ) );
		$this->assertSame( 'original', $excerpts->keep_words( 'trimmed', 10, null, 'original' ) );

		// Excerpts: a stored excerpt shows as it is, and its final three dots stay dots after wptexturize().
		$stored = 'Lorem&#8217;s &#8220;ipsum&#8221; &#8211; ' . str_repeat( 'dolor ', 60 ) . 'sit...';
		$post   = self::factory()->post->create_and_get( [ 'post_excerpt' => $stored ] );

		$this->assertInstanceOf( WP_Post::class, $post );

		$excerpt = $excerpts->get_excerpt( 'filtered', $post );

		$this->assertSame( substr( $stored, 0, -3 ) . '&#46;&#46;&#46;', $excerpt );
		$this->assertSame( $excerpt, wptexturize( $excerpt ) );
		$this->assertSame( 'Lorem.', $excerpts->get_excerpt( 'filtered', self::factory()->post->create_and_get( [ 'post_excerpt' => 'Lorem.' ] ) ) );

		// Excerpts: the Post Excerpt block shows the stored excerpt without its word limit.
		$excerpts->register();

		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- render_block() reads the post ID from it.

		$markup = render_block(
			[
				'blockName'    => 'core/post-excerpt',
				'attrs'        => [ 'excerptLength' => 10 ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		// WordPress 7.1 prints a space after the excerpt, and WordPress 7.2 does not.
		$this->assertMatchesRegularExpression( '~>' . preg_quote( $excerpt, '~' ) . ' ?</p>~', $markup );

		remove_filter( 'render_block_data', [ $excerpts, 'start_excerpt' ] );
		remove_filter( 'render_block_core/post-excerpt', [ $excerpts, 'stop_excerpt' ] );

		// Buttons: a viewport justification removes the justification class.
		$buttons = $this->module( 'Buttons' );
		$markup  = '<div class="wp-block-buttons is-content-justification-center is-layout-flex"></div>';
		$block   = [ 'attrs' => [ 'style' => [ '@mobile' => [ 'layout' => [ 'justifyContent' => 'left' ] ] ] ] ];

		$this->assertSame( '<div class="wp-block-buttons is-layout-flex"></div>', $buttons->remove_justification_class( $markup, $block ) );
		$this->assertSame( $markup, $buttons->remove_justification_class( $markup, [ 'attrs' => [] ] ) );

		// Image sizes: the Divi crop shows where a size is missing, and the metadata is unchanged.
		$sizes = $this->module( 'ImageSizes' );

		$attachment_id = self::factory()->attachment->create_object(
			[
				'file'           => 'lorem.jpg',
				'post_mime_type' => 'image/jpeg',
			]
		);

		$legacy = [
			'file'   => 'lorem-400x250.jpg',
			'width'  => 400,
			'height' => 250,
		];

		wp_update_attachment_metadata( $attachment_id, [ 'sizes' => [ 'et-pb-post-main-image' => $legacy ] ] );

		$url       = wp_get_attachment_url( $attachment_id );
		$directory = substr( $url, 0, strlen( $url ) - strlen( wp_basename( $url ) ) );

		$this->assertSame( [ $directory . 'lorem-400x250.jpg', 400, 250, true ], $sizes->use_legacy_crops( false, $attachment_id, 'post-card' ) );
		$this->assertFalse( $sizes->use_legacy_crops( false, $attachment_id, 'post-wide' ) );
		$this->assertFalse( $sizes->use_legacy_crops( false, $attachment_id, 'medium' ) );
		$this->assertFalse( $sizes->use_legacy_crops( false, $attachment_id, [ 400, 250 ] ) );
		$this->assertSame( [ 'lorem' ], $sizes->use_legacy_crops( [ 'lorem' ], $attachment_id, 'post-card' ) );
		$this->assertSame( [ 'et-pb-post-main-image' ], array_keys( wp_get_attachment_metadata( $attachment_id, true )['sizes'] ) );

		$real = [
			'file'   => 'lorem-real-400x250.jpg',
			'width'  => 400,
			'height' => 250,
		];

		wp_update_attachment_metadata(
			$attachment_id,
			[
				'sizes' => [
					'et-pb-post-main-image' => $legacy,
					'post-card'             => $real,
				],
			]
		);

		$this->assertFalse( $sizes->use_legacy_crops( false, $attachment_id, 'post-card' ) );

		// Comments: Divi's texts, and the labels as placeholders.
		$comments = $this->module( 'Comments' );
		$texts    = $comments->set_form_texts( [] );
		$fields   = $comments->set_field_placeholders( [ 'author' => '<p class="comment-form-author"><label for="author">Name</label> <input id="author" name="author" type="text" /></p>' ] );

		$this->assertSame( 'Submit a Comment', $texts['title_reply'] );
		$this->assertSame( 'Submit Comment', $texts['label_submit'] );
		$this->assertStringContainsString( '<label class="screen-reader-text" for="author">', $fields['author'] );
		$this->assertStringContainsString( 'placeholder="Name"', $fields['author'] );

		// Menus: a location-bound Navigation block gets the menu items.
		$menu_id = wp_create_nav_menu( 'Main' );

		$this->assertIsInt( $menu_id );

		wp_update_nav_menu_item(
			$menu_id,
			0,
			[
				'menu-item-title'  => 'Home',
				'menu-item-url'    => 'https://example.org/',
				'menu-item-status' => 'publish',
			]
		);
		set_theme_mod( 'nav_menu_locations', [ 'primary-menu' => $menu_id ] );

		$filled = $this->module( 'Menus' )->fill_location_navigation(
			[
				'blockName'    => 'core/navigation',
				'attrs'        => [ '__unstableLocation' => 'primary-menu' ],
				'innerBlocks'  => [],
				'innerContent' => [],
			]
		);

		$this->assertSame( 'core/navigation-link', $filled['innerBlocks'][0]['blockName'] );
		$this->assertSame( 'Home', $filled['innerBlocks'][0]['attrs']['label'] );
		$this->assertSame( [ null ], $filled['innerContent'] );
	}

	/**
	 * The kit has no Divi names or selectors that the leftovers scan reports,
	 * so a theme with the kit passes the `cleanup` check.
	 *
	 * @return void
	 */
	public function test_copy_passes_the_leftovers_scan(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		$this->assertSame( [], Scan::run( [ $this->theme_dir ], Catalog::CODE_PATTERNS ) );
	}

	/**
	 * The theme.json fragment gives buttons Divi's padding and line height,
	 * as global styles that the theme's own theme.json values replace.
	 *
	 * @return void
	 */
	public function test_theme_json_fragment_sets_the_button_line_height(): void {
		$data = json_decode( $this->read_kit( 'theme.json' ), true );

		$this->assertSame( '1.7em', $data['styles']['elements']['button']['typography']['lineHeight'] );

		$css = ( new WP_Theme_JSON( $data, 'theme' ) )->get_stylesheet( [ 'styles' ] );

		$this->assertMatchesRegularExpression( '/:root :where\(\.wp-element-button, \.wp-block-button__link\)\{[^}]*line-height: 1\.7em;/', $css );
	}

	/**
	 * The theme.json fragment gives the custom properties that the stylesheets
	 * and the partials read, and the tablet and phone variation styles.
	 *
	 * @return void
	 */
	public function test_theme_json_fragment_prints_the_custom_properties(): void {
		$data = json_decode( $this->read_kit( 'theme.json' ), true );

		$this->assertIsArray( $data );

		$css = ( new WP_Theme_JSON( $data, 'theme' ) )->get_stylesheet( [ 'variables' ] );

		foreach ( [ 'section-padding', 'section-padding-tablet', 'section-padding-phone', 'row-padding', 'row-padding-tablet', 'row-padding-phone', 'module-gap', 'gutter', 'body-font-size-tablet', 'body-font-size-phone' ] as $name ) {
			$this->assertStringContainsString( '--wp--custom--kit--' . $name . ':', $css );
		}

		$kit_css = '';

		foreach ( $this->kit_files() as $file ) {
			$kit_css .= $this->read_kit( $file );
		}

		preg_match_all( '/--wp--custom--kit--[a-z-]+[a-z]/', $kit_css, $matches );

		// The slide title sizes are set only where the Divi site changes them, so the stylesheet falls back to Divi's sizes.
		$optional = [ '--wp--custom--kit--slide-title-size', '--wp--custom--kit--slide-title-size-tablet', '--wp--custom--kit--slide-title-size-phone' ];

		// The module sizes too: Divi's module customizer sets them.
		preg_match_all( '/--wp--custom--kit--[a-z-]+[a-z]/', $this->read_kit( 'css/blocks/module-sizes.css' ), $module_sizes );
		$optional = array_unique( [ ...$optional, ...$module_sizes[0] ] );

		foreach ( array_diff( array_unique( $matches[0] ), $optional ) as $property ) {
			$this->assertStringContainsString( $property . ':', $css, $property );
		}

		foreach ( $optional as $property ) {
			$this->assertStringContainsString( $property, $kit_css, $property );
			$this->assertStringNotContainsString( $property . ':', $css, $property );
		}
	}

	/**
	 * The page templates give the page title 20px below it, and the comment
	 * form's name, e-mail and site fields fill the row at 767px and below,
	 * as in Divi.
	 *
	 * @return void
	 */
	public function test_page_title_margin_and_phone_comment_fields(): void {
		foreach ( [ 'page-with-title', 'page-sidebar-left', 'page-sidebar-right' ] as $template ) {
			$titles = array_values( array_filter( $this->flatten( parse_blocks( $this->read_kit( 'templates/' . $template . '.html' ) ) ), fn( array $block ) => 'core/post-title' === $block['blockName'] ) );

			$this->assertCount( 1, $titles, $template );
			$this->assertSame( '20px', $titles[0]['attrs']['style']['spacing']['margin']['bottom'] ?? null, $template );
		}

		$css   = $this->read_kit( 'css/blocks/post-comments-form.css' );
		$phone = substr( $css, (int) strpos( $css, '@media (max-width: 767px)' ) );

		$this->assertStringContainsString( '@media (max-width: 767px)', $css );
		$this->assertMatchesRegularExpression( '/comment-form-author, \.comment-form-email, \.comment-form-url\) input[^{]*\{\s*box-sizing: border-box;\s*width: 100%;/', $phone );
	}

	/**
	 * Page links that WP-PageNavi numbers get Divi's line above them, gray
	 * 14px links 5px apart and the accent color on the current page, and
	 * the kit imports the styles.
	 *
	 * @return void
	 */
	public function test_pagenavi_page_links(): void {
		$css = $this->read_kit( 'css/blocks/query-pagination.css' );

		$this->assertStringContainsString( '@import "./blocks/query-pagination.css";', $this->read_kit( 'css/index.css' ) );
		$this->assertMatchesRegularExpression( '/\n\.wp-block-query-pagination\.is-divi-pagenavi \{\s*border-top: 1px solid #e2e2e2;\s*font-size: 14px;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-block-query-pagination-next\) \{\s*color: #666;\s*margin: 0 5px;/', $css );
		$this->assertMatchesRegularExpression( '/\.page-numbers\.current, a:hover\) \{\s*color: var\(--wp--custom--kit--accent-color, #2ea3f2\);/', $css );
	}

	/**
	 * Slide titles get Divi's size and weight per viewport and column width,
	 * and the kit imports the slide styles.
	 *
	 * @return void
	 */
	public function test_slide_title_sizes(): void {
		$css = $this->read_kit( 'css/blocks/slide.css' );

		$this->assertStringContainsString( '@import "./blocks/slide.css";', $this->read_kit( 'css/index.css' ) );
		$this->assertMatchesRegularExpression( '/\n\.wp-block-heading\.is-divi-slide-title \{\s*font-size: var\(--wp--custom--kit--slide-title-size, 46px\);\s*font-weight: 300;\s*\}/', $css );
		$this->assertMatchesRegularExpression( '/\nh2\.is-divi-slide-title\.is-divi-slide-title-medium \{\s*font-size: 26px;\s*font-weight: 400;\s*\}/', $css );
		$this->assertMatchesRegularExpression( '/\nh2\.is-divi-slide-title\.is-divi-slide-title-small \{\s*font-size: 22px;\s*font-weight: 400;\s*\}/', $css );
		$this->assertMatchesRegularExpression( '/@media \(min-width: 981px\) and \(max-width: 1100px\) \{\s*h2\.is-divi-slide-title\.is-divi-slide-title-compact \{\s*font-size: 18px;/', $css );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 980px\) \{[^@]*font-weight: 500;[^@]*\.wp-block-heading\.is-divi-slide-title:not\(h2\) \{\s*font-size: var\(--wp--custom--kit--slide-title-size-tablet, var\(--wp--custom--kit--slide-title-size, 46px\)\);[^@]*h2\.is-divi-slide-title:not\(\.is-divi-slide-title-medium, \.is-divi-slide-title-small\),\s*h2\.is-divi-slide-title\.is-divi-slide-title-medium \{\s*font-size: var\(--wp--custom--kit--slide-title-size-tablet, 26px\);[^@]*-small \{\s*font-size: var\(--wp--custom--kit--slide-title-size-tablet, 22px\);/', $css );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 767px\) \{\s*\.wp-block-heading\.is-divi-slide-title:not\(h2\) \{\s*font-size: var\(--wp--custom--kit--slide-title-size-phone, var\(--wp--custom--kit--slide-title-size-tablet, var\(--wp--custom--kit--slide-title-size, 46px\)\)\);\s*\}\s*h2\.is-divi-slide-title\.is-divi-slide-title \{\s*font-size: 20px;/', $css );
		$this->assertMatchesRegularExpression( '/\.is-divi-slide-title a \{\s*color: inherit;\s*text-decoration: none;\s*\}/', $css );
	}

	/**
	 * The theme-kit command gives the theme.json values of the slide title
	 * sizes from Divi's heading size option, only where Divi changes them.
	 *
	 * @return void
	 */
	public function test_slide_title_instructions(): void {
		$kit  = new ThemeKit();
		$with = fn( int $desktop, int $tablet, int $phone ) => $kit->slide_title_instructions(
			new Settings(
				header_font: [
					'desktop' => $desktop,
					'tablet'  => $tablet,
					'phone'   => $phone,
				]
			)
		);

		$this->assertSame( [ 'Slide titles keep Divi\'s sizes: leave slideTitleSize, slideTitleSizeTablet and slideTitleSizePhone out of settings.custom.kit.' ], $with( 30, 30, 30 ) );
		$this->assertSame(
			[
				'Set the slide title sizes from Divi\'s heading size option in settings.custom.kit:',
				"\t\"slideTitleSize\": \"36px\"",
				"\tLeave slideTitleSizeTablet and slideTitleSizePhone out.",
			],
			$with( 24, 30, 30 )
		);
		$this->assertSame(
			[
				'Set the slide title sizes from Divi\'s heading size option in settings.custom.kit:',
				"\t\"slideTitleSizeTablet\": \"30px\"",
				"\t\"slideTitleSizePhone\": \"27px\"",
				"\tLeave slideTitleSize out.",
			],
			$with( 30, 20, 18 )
		);
		$same = new Settings(
			header_font: [
				'desktop' => 24,
				'tablet'  => 24,
				'phone'   => 24,
			]
		);

		$this->assertSame(
			[
				'desktop' => '36px',
				'tablet'  => '',
				'phone'   => '',
			],
			$same->slide_title_sizes()
		);
		$this->assertSame(
			[
				'desktop' => '14px',
				'tablet'  => '14px',
				'phone'   => '14px',
			],
			$same->header_rule_sizes( 0.6 )
		);

		$tablet = new Settings(
			header_font: [
				'desktop' => 30,
				'tablet'  => 20,
				'phone'   => 20,
			]
		);

		$this->assertSame(
			[
				'desktop' => '',
				'tablet'  => '10px',
				'phone'   => '10px',
			],
			$tablet->header_rule_sizes( 0.53 )
		);
	}

	/**
	 * A slide image sits beside the text from 768px, above it in a narrow
	 * column on desktops, and shows on phones only with its class.
	 *
	 * @return void
	 */
	public function test_slide_image_layout(): void {
		$css = $this->read_kit( 'css/blocks/slide.css' );

		$this->assertMatchesRegularExpression( '/@media \(min-width: 768px\) \{[^@]*margin-left: 52\.75%;[^@]*position: absolute;\s*top: 10%;\s*width: 41\.58%;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-block-outstand-slide\.is-divi-slide-image-bottom > \.wp-block-image \{\s*align-items: flex-end;\s*bottom: 0;\s*top: auto;/', $css );
		$this->assertMatchesRegularExpression( '/@media \(min-width: 981px\) \{[^@]*\.wp-block-outstand-slide\.is-divi-slide-image-stacked > \.wp-block-image \{[^}]*margin-top: 10%;[^}]*width: 100%;/', $css );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 767px\) \{[^@]*is-divi-slide-with-image > \.wp-block-image \{\s*display: none;[^@]*max-height: 300px;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-block-outstand-slide\.is-divi-slide-image-capped > \.wp-block-image \{\s*left: calc\(50% - 50cqw\);\s*width: 47\.25cqw;/', $css );
		$this->assertStringNotContainsString( 'margin-inline', $css );
	}

	/**
	 * The covers of a `core-cover` slider show one below the other, have no
	 * minimum height of their own and share the height of the tallest one.
	 *
	 * @return void
	 */
	public function test_cover_slider_covers_share_the_tallest_height(): void {
		$css = $this->read_kit( 'css/blocks/carousel.css' );

		$this->assertMatchesRegularExpression( '/\n\.is-divi-slider \{\s*display: grid;\s*grid-auto-rows: 1fr;/', $css );
		$this->assertMatchesRegularExpression( '/\n\.is-divi-slider > \.wp-block-cover \{\s*min-height: 0;\s*\}/', $css );
		$this->assertStringNotContainsString( 'visibility: hidden', $css );
		$this->assertSame( 'is-divi-slider', CoreCover::CLASS_NAMES );
	}

	/**
	 * The full-width header columns do not stack at 980px and below, and
	 * stay side by side from 768px to 781px, where core stacks columns.
	 *
	 * @return void
	 */
	public function test_header_columns_stack_at_767px(): void {
		$css    = $this->read_kit( 'css/blocks/columns.css' );
		$tablet = substr( $css, (int) strpos( $css, '@media (max-width: 980px)' ), 600 );
		$narrow = substr( $css, (int) strpos( $css, '@media (min-width: 768px) and (max-width: 781px)' ) );

		$this->assertSame( 2, substr_count( $tablet, ':not(.is-not-stacked-on-mobile, .' . FullwidthHeader::COLUMNS_CLASS . ')' ) );
		$this->assertStringContainsString( '@media (min-width: 768px) and (max-width: 781px)', $css );
		$this->assertMatchesRegularExpression( '/\.wp-block-columns\.' . FullwidthHeader::COLUMNS_CLASS . ':not\(\.is-not-stacked-on-mobile\) \{\s*flex-wrap: nowrap !important;/', $narrow );
		$this->assertMatchesRegularExpression( '/' . FullwidthHeader::COLUMNS_CLASS . ':not\(\.is-not-stacked-on-mobile\) > \.wp-block-column \{\s*flex-basis: 0 !important;/', $narrow );
	}

	/**
	 * On desktops, a module in a column at a Divi grid width gets the
	 * percentage of the column that the converter computes for a row with
	 * its own width. The rule matches the flex basis the converter writes,
	 * per gutter width and column type. Gutter width 1 gives no space.
	 *
	 * @return void
	 */
	public function test_module_gap_follows_column_width(): void {
		$css       = $this->read_kit( 'css/base/layout.css' );
		$desktop   = substr( $css, (int) strpos( $css, '@media (min-width: 981px)' ) );
		$converter = Converter::create();

		$gaps = [
			1 => '0%',
			2 => '3%',
			3 => '5.5%',
			4 => '8%',
		];

		foreach ( $gaps as $gutter => $gap ) {
			foreach ( [ '3_4', '2_3', '3_5', '1_2', '2_5', '1_3', '1_4', '1_5', '1_6' ] as $type ) {
				$column  = sprintf( '[et_pb_column type="%s"][et_pb_text]<p>Lorem</p>[/et_pb_text][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column]', $type );
				$content = sprintf( '[et_pb_section][et_pb_row use_custom_gutter="on" gutter_width="%d"]%s%s[/et_pb_row][/et_pb_section]', $gutter, $column, $column );
				$markup  = $converter->serializer()->serialize( $converter->convert_content( $content ) );

				$this->assertSame( 1, preg_match( '/<div class="wp-block-column[^"]*" style="flex-basis:([\d.]+%)"/', $markup, $width ), "$gutter $type" );

				$pattern = '/\[style\*="flex-basis:' . preg_quote( $width[1], '/' ) . '"\][^{]*\{\s*margin-block-end: ([\d.]+)%?;/';
				$this->assertSame( 1, preg_match( $pattern, $desktop, $rule ), "$gutter $type {$width[1]}" );

				$expected = (float) Row::module_gap( $gap, (float) $width[1] )['desktop'];
				$this->assertEqualsWithDelta( $expected, (float) $rule[1], 0.002, "$gutter $type {$width[1]}" );
			}
		}
	}

	/**
	 * Accordion and toggle titles keep 50px on their right for the icon, on
	 * the Outstand Accordion and core Accordion targets, and the icon sits
	 * in that space.
	 *
	 * @return void
	 */
	public function test_accordion_title_keeps_icon_space(): void {
		$css = $this->read_kit( 'css/blocks/accordion.css' );

		$this->assertMatchesRegularExpression( '/\.wp-block-outstand-accordion-header__toggle,\s*\.wp-block-accordion-heading__toggle:has\(> \.wp-block-accordion-heading__toggle-icon:last-child\) \{\s*padding-inline-end: 50px;\s*position: relative;/', $css );
		$this->assertMatchesRegularExpression( '/\.wp-block-outstand-accordion-icon,\s*\.wp-block-accordion-heading__toggle > \.wp-block-accordion-heading__toggle-icon:last-child \{[^}]*inset-inline-end: 0;\s*position: absolute;/', $css );
	}

	/**
	 * A Navigation block with the current link color classes gets the
	 * custom property that the stylesheet reads for the links of the
	 * current menu item. Other blocks stay as they are.
	 *
	 * @return void
	 */
	public function test_menus_set_the_current_link_color(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$menus = $this->module( 'Menus' );
		$nav   = '<nav class="wp-block-navigation" style="font-size:18px"><ul><li class="current-menu-item"><a href="#">Lorem</a></li></ul></nav>';
		$block = fn( string $class_name ): array => [
			'blockName' => 'core/navigation',
			'attrs'     => [ 'className' => $class_name ],
		];

		$this->assertStringStartsWith( '<nav class="wp-block-navigation" style="font-size:18px;--divi-current-link-color:#112233;">', $menus->set_current_link_color( $nav, $block( 'has-divi-current-link-color divi-current-link-color-112233' ) ) );
		$this->assertStringStartsWith( '<nav class="wp-block-navigation" style="font-size:18px;--divi-current-link-color:var(--wp--preset--color--accent);">', $menus->set_current_link_color( $nav, $block( 'lorem has-divi-current-link-color divi-current-link-color-preset-accent' ) ) );
		$this->assertStringStartsWith( '<nav style="--divi-current-link-color:#11223380;">', $menus->set_current_link_color( '<nav></nav>', $block( 'has-divi-current-link-color divi-current-link-color-11223380' ) ) );
		$this->assertSame( $nav, $menus->set_current_link_color( $nav, $block( 'divi-current-link-color-112233' ) ) );
		$this->assertSame( $nav, $menus->set_current_link_color( $nav, $block( 'has-divi-current-link-color divi-current-link-color-12345' ) ) );
		$this->assertSame( $nav, $menus->set_current_link_color( $nav, [ 'blockName' => 'core/navigation' ] ) );

		$css = $this->read_kit( 'css/blocks/navigation.css' );

		$this->assertMatchesRegularExpression( '/\.wp-block-navigation\.has-divi-current-link-color \.current-menu-item a \{\s*color: var\(--divi-current-link-color\);/', $css );
	}

	/**
	 * A Navigation block with a `divi-classic-menu-<term ID>` class shows the
	 * live items of that classic menu, also when the menu has no location.
	 * An item added to the menu later shows on the next render. The class
	 * wins over the location, and a class that names no menu changes nothing.
	 *
	 * @return void
	 */
	public function test_menus_render_the_classic_menu_of_the_class(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		if ( ! class_exists( self::NAMESPACE . '\\DiviCompat\\Kit', false ) ) {
			require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';
		}

		$menus   = $this->module( 'Menus' );
		$menu_id = wp_create_nav_menu( 'Lorem menu' );
		$other   = wp_create_nav_menu( 'Ipsum menu' );

		$this->assertIsInt( $menu_id );
		$this->assertIsInt( $other );

		$add_item = function ( int $menu, string $title ): void {
			wp_update_nav_menu_item(
				$menu,
				0,
				[
					'menu-item-title'  => $title,
					'menu-item-url'    => 'https://example.com/' . strtolower( $title ) . '/',
					'menu-item-status' => 'publish',
				]
			);
		};

		$add_item( $menu_id, 'Lorem' );
		$add_item( $other, 'Ipsum' );
		set_theme_mod( 'nav_menu_locations', [ 'primary-menu' => $other ] );

		$block  = fn( string $class_name, array $attrs = [] ): array => [
			'blockName'    => 'core/navigation',
			'attrs'        => array_merge( [ 'className' => $class_name ], $attrs ),
			'innerBlocks'  => [],
			'innerContent' => [],
		];
		$labels = fn( array $parsed_block ): array => array_map( fn( array $inner ): string => $inner['attrs']['label'], $parsed_block['innerBlocks'] );

		$location = [ '__unstableLocation' => 'primary-menu' ];

		$this->assertSame( [ 'Lorem' ], $labels( $menus->fill_location_navigation( $block( 'lorem divi-classic-menu-' . $menu_id ) ) ) );
		$this->assertSame( [ 'Lorem' ], $labels( $menus->fill_location_navigation( $block( 'divi-classic-menu-' . $menu_id, $location ) ) ) );
		$this->assertSame( [ 'Ipsum' ], $labels( $menus->fill_location_navigation( $block( 'divi-classic-menu-999999', $location ) ) ) );
		$this->assertSame( [], $menus->fill_location_navigation( $block( 'divi-classic-menu-999999' ) )['innerBlocks'] );
		$this->assertSame( [], $menus->fill_location_navigation( $block( 'divi-classic-menu-' . $menu_id . '0x' ) )['innerBlocks'] );
		$this->assertSame( [], $menus->fill_location_navigation( $block( 'divi-classic-menu-' . $menu_id, [ 'ref' => 1 ] ) )['innerBlocks'] );

		add_filter( 'render_block_data', [ $menus, 'fill_location_navigation' ] );

		$markup = '<!-- wp:navigation {"className":"divi-classic-menu-' . $menu_id . '"} /-->';
		$before = do_blocks( $markup );

		$add_item( $menu_id, 'Dolor' );

		$after = do_blocks( $markup );

		remove_filter( 'render_block_data', [ $menus, 'fill_location_navigation' ] );

		$this->assertStringContainsString( 'https://example.com/lorem/', $before );
		$this->assertStringNotContainsString( 'https://example.com/dolor/', $before );
		$this->assertStringContainsString( 'https://example.com/lorem/', $after );
		$this->assertStringContainsString( 'https://example.com/dolor/', $after );
		$this->assertStringNotContainsString( 'https://example.com/ipsum/', $after );
	}

	/**
	 * Returns the blocks and all their inner blocks, in document order.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private function flatten( array $blocks ): array {
		$all = [];

		foreach ( $blocks as $block ) {
			$all[] = $block;
			array_push( $all, ...$this->flatten( $block['innerBlocks'] ) );
		}

		return $all;
	}

	/**
	 * Each template and part of the kit parses into registered blocks with
	 * known attributes, and theme.json names each template and each part
	 * that the templates use.
	 *
	 * @return void
	 */
	public function test_templates_and_parts_are_valid(): void {
		$data      = json_decode( $this->read_kit( 'theme.json' ), true );
		$templates = array_column( $data['customTemplates'] ?? [], 'name' );
		$parts     = array_column( $data['templateParts'] ?? [], 'name' );
		$registry  = \WP_Block_Type_Registry::get_instance();
		$used      = [];
		$files     = array_filter( $this->kit_files(), fn( string $file ) => str_starts_with( $file, 'templates/' ) || str_starts_with( $file, 'parts/' ) );

		foreach ( array_merge( ...array_values( array_map( 'array_values', PageLayout::TEMPLATES ) ) ) as $slug ) {
			$this->assertContains( $slug, $templates );
			$this->assertFileExists( S3S_DIVI_MIGRATION_PATH . 'kit/templates/' . $slug . '.html' );
		}

		foreach ( $files as $file ) {
			$name = basename( $file, '.html' );

			if ( str_starts_with( $file, 'templates/' ) ) {
				$this->assertContains( $name, $templates, $file );
			} else {
				$this->assertContains( $name, $parts, $file );
			}

			$blocks = parse_blocks( $this->read_kit( $file ) );

			$this->assertNotEmpty( $blocks, $file );

			$walk = function ( array $blocks ) use ( &$walk, $registry, $file, &$used ): void {
				foreach ( $blocks as $block ) {
					if ( null === $block['blockName'] ) {
						$this->assertSame( '', trim( $block['innerHTML'] ), $file );
						continue;
					}

					$type = $registry->get_registered( $block['blockName'] );

					$this->assertNotNull( $type, $file . ': ' . $block['blockName'] );

					$known = array_keys( $type->get_attributes() );

					foreach ( array_keys( $block['attrs'] ) as $attribute ) {
						$this->assertContains( $attribute, $known, $file . ': ' . $block['blockName'] );
					}

					if ( 'core/template-part' === $block['blockName'] ) {
						$used[] = $block['attrs']['slug'];
					}

					$walk( $block['innerBlocks'] );
				}
			};

			$walk( $blocks );
		}

		foreach ( array_diff( array_unique( $used ), [ 'header', 'footer' ] ) as $slug ) {
			$this->assertContains( $slug, $parts );
			$this->assertFileExists( S3S_DIVI_MIGRATION_PATH . 'kit/parts/' . $slug . '.html' );
		}

		// The converter's sidebar modules use the same part.
		$this->assertContains( 'sidebar', $used );
	}

	/**
	 * The release package keeps the kit: `.gitattributes` does not leave it
	 * out of `git archive`.
	 *
	 * @return void
	 */
	public function test_release_package_keeps_the_kit(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$attributes = (string) file_get_contents( dirname( __DIR__, 2 ) . '/.gitattributes' );

		$this->assertDoesNotMatchRegularExpression( '#^/kit\b.*export-ignore#m', $attributes );
		$this->assertDirectoryExists( S3S_DIVI_MIGRATION_PATH . 'kit/php' );
	}

	/**
	 * Returns the command flags, with a valid namespace.
	 *
	 * @param array $flags Flags that replace or add to the defaults.
	 * @return array
	 */
	private function flags( array $flags = [] ): array {
		return array_merge(
			[
				'namespace' => self::NAMESPACE,
				'php-dir'   => ThemeKit::PHP_DIR,
				'css-dir'   => ThemeKit::CSS_DIR,
			],
			$flags
		);
	}

	/**
	 * Returns a new instance of a copied module.
	 *
	 * @param string $name Class name without the namespace.
	 * @return object
	 */
	private function module( string $name ): object {
		$class = self::NAMESPACE . '\\DiviCompat\\' . $name;

		return new $class();
	}

	/**
	 * Returns the kit files that the command copies, relative to the kit.
	 *
	 * @return string[]
	 */
	private function kit_files(): array {
		$kit   = S3S_DIVI_MIGRATION_PATH . 'kit/';
		$files = [];

		foreach ( [ 'php', 'css', 'styles', 'templates', 'parts' ] as $folder ) {
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $kit . $folder, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $iterator as $file ) {
				$files[] = substr( wp_normalize_path( $file->getPathname() ), strlen( wp_normalize_path( $kit ) ) );
			}
		}

		return $files;
	}

	/**
	 * Reads a file of the temporary theme.
	 *
	 * @param string $file Path relative to the theme.
	 * @return string
	 */
	private function read( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return (string) file_get_contents( $this->theme_dir . '/' . $file );
	}

	/**
	 * Reads a kit file, by its path in the theme or in the kit.
	 *
	 * @param string $file Path relative to the theme (`styles/`, the CSS
	 *                     folder) or to the kit.
	 * @return string
	 */
	private function read_kit( string $file ): string {
		$file = (string) preg_replace( '#^' . preg_quote( ThemeKit::CSS_DIR, '#' ) . '/#', 'css/', $file );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return (string) file_get_contents( S3S_DIVI_MIGRATION_PATH . 'kit/' . $file );
	}

	/**
	 * An empty line separates the partials in the bundle, so a comment at
	 * the start of a partial has an empty line before it.
	 *
	 * @return void
	 */
	public function test_css_bundle_separates_the_partials(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		$bundle = $this->read( 'assets/css/divi-compat/index.bundle.css' );

		$this->assertDoesNotMatchRegularExpression( '#\}\n/\*#', $bundle );
		$this->assertDoesNotMatchRegularExpression( '/\n\n\n\z|\n\n\z/', $bundle );
	}

	/**
	 * Only desktops have space below the content of a layout with a sidebar.
	 *
	 * @return void
	 */
	public function test_sidebar_layout_space_below_the_content(): void {
		[ $base, $desktop ] = explode( '@media (min-width: 981px) {', $this->read_kit( 'css/base/sidebar-layout.css' ), 2 );

		$this->assertStringNotContainsString( 'padding-bottom: 23px', $base );
		$this->assertStringContainsString( 'padding-bottom: 23px', $desktop );
	}

	/**
	 * The titles of a post list are 18px at 767px and below, and 16px at
	 * 479px and below. The narrower rule comes last, so it wins on phones.
	 *
	 * @return void
	 */
	public function test_post_list_title_rules_keep_their_order(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		$bundle = $this->read( 'assets/css/divi-compat/index.bundle.css' );

		preg_match_all( '/@media \(max-width: (\d+)px\) \{\s*\.wp-block-post-template\.is-divi-post-list h2\.wp-block-post-title \{[^}]*font-size: (\d+)px/', $bundle, $rules );

		$this->assertSame( [ '767', '479' ], $rules[1] );
		$this->assertSame( [ '18', '16' ], $rules[2] );
	}

	/**
	 * A theme that got the kit without WooCommerce gets the classic templates
	 * with `--woocommerce=classic`. A template that the site removed later
	 * does not come back.
	 *
	 * @return void
	 */
	public function test_woocommerce_templates_after_the_first_copy(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );
		$this->assertFileDoesNotExist( $this->theme_dir . '/templates/single-product.html' );

		wp_delete_file( $this->theme_dir . '/parts/sidebar.html' );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'woocommerce' => 'classic' ] ) );
		$this->assertFileExists( $this->theme_dir . '/templates/single-product.html' );
		$this->assertFileDoesNotExist( $this->theme_dir . '/parts/sidebar.html' );

		wp_delete_file( $this->theme_dir . '/templates/single-product.html' );

		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags( [ 'woocommerce' => 'classic' ] ) );
		$this->assertFileDoesNotExist( $this->theme_dir . '/templates/single-product.html' );

		$lines = ( new ThemeKit() )->woocommerce_instructions( [ 'woocommerce' => 'classic' ], [ 'templates/single-product.html' ] );

		$this->assertStringNotContainsString( 'single-product', $lines[0] );
		$this->assertStringContainsString( 'archive-product', $lines[0] );
	}

	/**
	 * A copy that fails on a template can run again with all its files.
	 *
	 * @return void
	 */
	public function test_failed_copy_can_run_again(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $this->theme_dir . '/templates', 'Lorem' );

		$kit     = new ThemeKit();
		$options = $kit->options( $this->theme_dir, $this->flags() );
		$failed  = false;

		try {
			$kit->write( $kit->plan( $options, false ) );
		} catch ( \RuntimeException $e ) {
			$failed = true;
		}

		$this->assertTrue( $failed );

		wp_delete_file( $this->theme_dir . '/templates' );

		$this->assertNotContains( 'skipped', array_column( $kit->plan( $options, false ), 'status' ) );
	}
}
