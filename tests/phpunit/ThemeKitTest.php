<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Leftovers\Catalog;
use S3S\WP\DiviMigration\Leftovers\Scan;
use S3S\WP\DiviMigration\PageLayout;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Rules\FullwidthHeader;
use S3S\WP\DiviMigration\Rules\Row;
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

		foreach ( [ 'includes/DiviCompat/Kit.php', 'includes/DiviCompat/Menus.php', 'assets/css/divi-compat/index.css', 'assets/css/divi-compat/base/layout.css', 'assets/css/divi-compat/blocks/columns.css', 'styles/row.json', 'styles/section.json', 'templates/page-sidebar-right.html', 'templates/single-full-width.html', 'parts/sidebar.html' ] as $file ) {
			$this->assertContains( $file, $files );
			$this->assertFileExists( $this->theme_dir . '/' . $file );
		}

		$this->assertNotContains( 'theme.json', $files );
		$this->assertFileDoesNotExist( $this->theme_dir . '/theme.json' );
		$this->assertSame( count( $files ), count( $this->kit_files() ) );

		$menus = $this->read( 'includes/DiviCompat/Menus.php' );

		$this->assertStringContainsString( "namespace KitTest\\Theme\\DiviCompat;\n", $menus );
		$this->assertStringContainsString( "__( 'Primary Menu', 'example-theme' )", $menus );
		$this->assertStringContainsString( "apply_filters( 'example_theme_block_menus', false )", $menus );

		foreach ( $files as $file ) {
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
		$this->assertContains( "\twp_enqueue_style( 'example-theme-divi-compat', get_theme_file_uri( 'assets/css/divi-compat/index.css' ), [], wp_get_theme()->get( 'Version' ) );", $log );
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
		$this->assertContains( 'Wrote ' . ( count( $this->kit_files() ) - 1 ) . ' files to ' . realpath( $this->theme_dir ) . '.', $this->messages( 'success' ) );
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
		$this->assertSame( [ 'The theme has its own WooCommerce templates, which stay as they are: templates/single-product.html.' ], $this->messages( 'warning' ) );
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
	 * The copied PHP files load, and each module does what Divi did.
	 *
	 * @return void
	 */
	public function test_copied_modules_load_and_run(): void {
		$this->command( 'theme_kit', [ $this->theme_dir ], $this->flags() );

		require_once $this->theme_dir . '/includes/DiviCompat/Kit.php';

		$kit = self::NAMESPACE . '\\DiviCompat\\Kit';

		$this->assertTrue( class_exists( $kit, false ) );

		foreach ( $kit::MODULES as $module ) {
			$this->assertTrue( class_exists( $module, false ), $module );
			$this->assertStringStartsWith( self::NAMESPACE . '\\DiviCompat\\', $module );
		}

		// Excerpts: 270 characters without the last partial word, then three dots.
		$excerpts = $this->module( 'Excerpts' );
		$post     = self::factory()->post->create_and_get( [ 'post_content' => '<p>' . str_repeat( 'lorem ipsum ', 40 ) . '</p>' ] );

		$this->assertInstanceOf( WP_Post::class, $post );

		$excerpt = $excerpts->get_excerpt( 'manual', $post );

		$this->assertStringEndsWith( 'ipsum&#46;&#46;&#46;', $excerpt );
		$this->assertLessThanOrEqual( 270, mb_strlen( substr( $excerpt, 0, -15 ) ) );
		$this->assertSame( 'manual', $excerpts->get_excerpt( 'manual', null ) );
		$this->assertSame( 'original', $excerpts->keep_words( 'trimmed', 10, null, 'original' ) );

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
			$this->assertStringContainsString( '--wp--custom--divi-compat--' . $name . ':', $css );
		}

		$kit_css = '';

		foreach ( $this->kit_files() as $file ) {
			$kit_css .= $this->read_kit( $file );
		}

		preg_match_all( '/--wp--custom--divi-compat--[a-z-]+[a-z]/', $kit_css, $matches );

		foreach ( array_unique( $matches[0] ) as $property ) {
			$this->assertStringContainsString( $property . ':', $css, $property );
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

				$this->assertSame( 1, preg_match( '/<div class="wp-block-column" style="flex-basis:([\d.]+%)"/', $markup, $width ), "$gutter $type" );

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
}
