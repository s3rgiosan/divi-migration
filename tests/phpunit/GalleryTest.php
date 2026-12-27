<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Gallery\Command;
use S3S\WP\DiviMigration\Gallery\Gallery;
use WP_CLI;
use WP_Post;
use WP_Term;

/**
 * Tests `wp divi-migration gallery`: the pages and items that `seed`
 * creates, that a second `seed` creates nothing, that `remove` deletes
 * exactly the gallery items, and that the converter keeps each case's
 * marker class.
 */
class GalleryTest extends TestCase {

	/**
	 * Marker classes that the converted blocks do not keep, with the reason.
	 * Without a form plugin, the contact form becomes a hidden placeholder.
	 */
	const MARKERS_NOT_KEPT = [
		'dmg-contact-form-default' => 'no form plugin',
	];

	/**
	 * Files that the uploads folder held before the test, so the test removes
	 * only the files that it added.
	 *
	 * @var string[]
	 */
	private array $uploads_before = [];

	/**
	 * Records the files in the uploads folder, and registers Divi's project
	 * post type and taxonomy, as a Divi site does.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->uploads_before = $this->upload_files();

		register_post_type( Gallery::PROJECT_TYPE, [ 'public' => true ] );
		register_taxonomy( Gallery::PROJECT_TAXONOMY, Gallery::PROJECT_TYPE, [ 'public' => true ] );
	}

	/**
	 * Deletes the files that the test uploaded, and the project post type
	 * and taxonomy.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( array_diff( $this->upload_files(), $this->uploads_before ) as $file ) {
			wp_delete_file( $file );
		}

		if ( taxonomy_exists( Gallery::PROJECT_TAXONOMY ) ) {
			unregister_taxonomy( Gallery::PROJECT_TAXONOMY );
		}

		if ( post_type_exists( Gallery::PROJECT_TYPE ) ) {
			unregister_post_type( Gallery::PROJECT_TYPE );
		}

		parent::tear_down();
	}

	/**
	 * `seed` creates the parent page, one published page per fixture under
	 * it, the media, the posts, the projects, their categories and the menu,
	 * each with the gallery mark.
	 *
	 * @return void
	 */
	public function test_seed_creates_the_gallery(): void {
		$gallery = new Gallery();

		$this->run_gallery( 'seed' );

		$rows  = WP_CLI::$rows;
		$kinds = array_count_values( array_column( $rows, 'kind' ) );

		$this->assertSame( [ 'ID', 'kind', 'name', 'status', 'url' ], WP_CLI::$fields );
		$this->assertSame( [ 'created' ], array_values( array_unique( array_column( $rows, 'status' ) ) ) );
		$this->assertSame( count( $gallery->fixtures() ), $kinds['page'] );
		$this->assertSame( count( $gallery->media_files() ), $kinds['media'] );
		$this->assertSame( 1, $kinds['parent'] );
		$this->assertSame( 3, $kinds['post'] );
		$this->assertSame( 4, $kinds['project'] );
		$this->assertSame( 1, $kinds['category'] );
		$this->assertSame( 1, $kinds['project-category'] );
		$this->assertSame( 1, $kinds['menu'] );

		$parent = get_page_by_path( Gallery::PARENT_SLUG, OBJECT, 'page' );

		$this->assertInstanceOf( WP_Post::class, $parent );

		$page = get_page_by_path( Gallery::PARENT_SLUG . '/text', OBJECT, 'page' );

		$this->assertInstanceOf( WP_Post::class, $page );
		$this->assertSame( 'publish', $page->post_status );
		$this->assertSame( $parent->ID, $page->post_parent );
		$this->assertSame( 'page:text', get_post_meta( $page->ID, Gallery::GALLERY_META, true ) );
		$this->assertSame( 'on', get_post_meta( $page->ID, '_et_pb_use_builder', true ) );
		$this->assertTrue( user_can( (int) $page->post_author, 'unfiltered_html' ) );
		$this->assertStringContainsString( 'module_class="dmg-text-basic"', $page->post_content );
		$this->assertStringContainsString( '[et_pb_text _builder_version="4.9.11" module_class="dmg-text-basic"]', $page->post_content );
		$this->assertCount( 3, $this->menu_items() );

		// Each page holds its placeholders' values, and the media, category and menu IDs exist.
		foreach ( $rows as $row ) {
			if ( 'page' !== $row['kind'] ) {
				continue;
			}

			$content = (string) get_post_field( 'post_content', (int) $row['ID'], 'raw' );

			$this->assertStringNotContainsString( '{{', $content, $row['name'] );
		}

		$image = get_page_by_path( Gallery::PARENT_SLUG . '/image', OBJECT, 'page' );
		$urls  = array_column( array_filter( $rows, fn( array $row ) => 'media' === $row['kind'] ), 'url', 'name' );

		$this->assertInstanceOf( WP_Post::class, $image );
		$this->assertStringContainsString( 'src="' . $urls['landscape'] . '"', $image->post_content );

		// The gallery module lists the media IDs, and the portfolio module the project category.
		$ids              = array_column( array_filter( $rows, fn( array $row ) => 'media' === $row['kind'] ), 'ID', 'name' );
		$project_category = (int) array_column( $rows, 'ID', 'kind' )['project-category'];
		$gallery_page     = get_page_by_path( Gallery::PARENT_SLUG . '/gallery', OBJECT, 'page' );
		$portfolio_page   = get_page_by_path( Gallery::PARENT_SLUG . '/portfolio', OBJECT, 'page' );

		$this->assertInstanceOf( WP_Post::class, $gallery_page );
		$this->assertInstanceOf( WP_Post::class, $portfolio_page );
		$this->assertStringContainsString( sprintf( 'gallery_ids="%d,%d,%d"', $ids['landscape'], $ids['square'], $ids['portrait'] ), $gallery_page->post_content );
		$this->assertStringContainsString( sprintf( 'include_categories="%d"', $project_category ), $portfolio_page->post_content );

		foreach ( array_filter( $rows, fn( array $row ) => 'project' === $row['kind'] ) as $row ) {
			$this->assertSame( Gallery::PROJECT_TYPE, get_post_type( (int) $row['ID'] ) );
			$this->assertSame( [ $project_category ], wp_get_object_terms( (int) $row['ID'], Gallery::PROJECT_TAXONOMY, [ 'fields' => 'ids' ] ) );
			$this->assertGreaterThan( 0, get_post_thumbnail_id( (int) $row['ID'] ) );
		}
	}

	/**
	 * Without Divi's project post type, `seed` skips the projects with a
	 * warning, and creates the rest.
	 *
	 * @return void
	 */
	public function test_seed_skips_projects_without_the_post_type(): void {
		unregister_taxonomy( Gallery::PROJECT_TAXONOMY );
		unregister_post_type( Gallery::PROJECT_TYPE );

		$this->run_gallery( 'seed' );

		$projects = array_values( array_filter( WP_CLI::$rows, fn( array $row ) => in_array( $row['kind'], [ 'project', 'project-category' ], true ) ) );

		$this->assertCount( 1, $projects );
		$this->assertSame( 'skipped: no project post type', $projects[0]['status'] );
		$this->assertCount( 1, $this->messages( 'warning' ) );
		$this->assertStringContainsString( 'Skipped the gallery project items', $this->messages( 'warning' )[0] );
		$this->assertSame( [ 'Created 37 gallery items, 0 existed.' ], $this->messages( 'success' ) );
	}

	/**
	 * A second `seed` creates nothing and leaves the pages as they are, so a
	 * converted page keeps its blocks.
	 *
	 * @return void
	 */
	public function test_seed_twice_creates_nothing(): void {
		$this->run_gallery( 'seed' );

		$first = array_column( WP_CLI::$rows, 'ID', 'name' );
		$page  = get_page_by_path( Gallery::PARENT_SLUG . '/text', OBJECT, 'page' );

		$this->assertInstanceOf( WP_Post::class, $page );
		$this->set_post_fields( $page->ID, [ 'post_content' => '<!-- wp:paragraph --><p>Converted.</p><!-- /wp:paragraph -->' ] );

		$this->run_gallery( 'seed' );

		$this->assertSame( [ 'exists' ], array_values( array_unique( array_column( WP_CLI::$rows, 'status' ) ) ) );
		$this->assertSame( $first, array_column( WP_CLI::$rows, 'ID', 'name' ) );
		$this->assertSame( '<!-- wp:paragraph --><p>Converted.</p><!-- /wp:paragraph -->', $this->stored_content( $page->ID ) );
		$this->assertCount( 3, $this->menu_items() );
	}

	/**
	 * `--pages` creates only the named pages, with every shared item.
	 *
	 * @return void
	 */
	public function test_seed_named_pages(): void {
		$this->run_gallery( 'seed', [ 'pages' => 'text, button' ] );

		$pages = array_column( array_filter( WP_CLI::$rows, fn( array $row ) => 'page' === $row['kind'] ), 'name' );

		$this->assertSame( [ 'button', 'text' ], $pages );
	}

	/**
	 * An unknown page name stops `seed` before it creates anything.
	 *
	 * @return void
	 */
	public function test_seed_unknown_page_is_an_error(): void {
		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'Unknown gallery page: lorem.' );

		try {
			$this->run_gallery( 'seed', [ 'pages' => 'text,lorem' ] );
		} finally {
			$this->assertSame( [], ( new Gallery() )->items() );
		}
	}

	/**
	 * A page that the gallery did not create and that has the parent's path
	 * stops `seed`, because the gallery pages would get other paths.
	 *
	 * @return void
	 */
	public function test_seed_stops_when_the_parent_path_is_taken(): void {
		$other = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => Gallery::PARENT_SLUG,
			]
		);

		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( sprintf( 'Page %d already has the path dm-gallery.', $other ) );

		$this->run_gallery( 'seed' );
	}

	/**
	 * `remove` deletes every gallery item, with the media files and the menu
	 * items, and leaves the other content alone.
	 *
	 * @return void
	 */
	public function test_remove_deletes_only_the_gallery(): void {
		$page     = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$post     = self::factory()->post->create();
		$category = self::factory()->category->create();
		$menu     = wp_create_nav_menu( 'Lorem menu' );

		$this->assertIsInt( $menu );

		$this->run_gallery( 'seed' );

		$seeded = WP_CLI::$rows;
		$files  = array_map( 'get_attached_file', array_column( array_filter( $seeded, fn( array $row ) => 'media' === $row['kind'] ), 'ID' ) );
		$items  = wp_list_pluck( $this->menu_items(), 'ID' );

		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}

		$this->run_gallery( 'remove' );

		$this->assertSame( [ 'ID', 'kind', 'name', 'status' ], WP_CLI::$fields );
		$this->assertCount( count( $seeded ), WP_CLI::$rows );
		$this->assertSame( [ 'removed' ], array_values( array_unique( array_column( WP_CLI::$rows, 'status' ) ) ) );
		$this->assertSame( [], ( new Gallery() )->items() );

		foreach ( $seeded as $row ) {
			if ( in_array( $row['kind'], [ 'category', 'project-category', 'menu' ], true ) ) {
				$this->assertNotInstanceOf( WP_Term::class, get_term( (int) $row['ID'] ), $row['name'] );
			} else {
				$this->assertNull( get_post( (int) $row['ID'] ), $row['name'] );
			}
		}

		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}

		foreach ( $items as $item ) {
			$this->assertNull( get_post( $item ) );
		}

		$this->assertInstanceOf( WP_Post::class, get_post( $page ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $post ) );
		$this->assertInstanceOf( WP_Term::class, get_term( $category ) );
		$this->assertInstanceOf( WP_Term::class, wp_get_nav_menu_object( $menu ) );
	}

	/**
	 * `list` prints the gallery items, and `--format=ids` with `--kind`
	 * prints the IDs of the chosen kinds on one line.
	 *
	 * @return void
	 */
	public function test_list_prints_the_items(): void {
		$this->run_gallery( 'seed' );

		$pages = array_column( array_filter( WP_CLI::$rows, fn( array $row ) => 'page' === $row['kind'] ), 'ID' );

		$this->run_gallery( 'list' );

		$this->assertSame( [ 'ID', 'kind', 'name', 'url' ], WP_CLI::$fields );
		// The parent, the 3 posts, the 4 projects, both categories and the menu.
		$this->assertCount( count( $pages ) + count( ( new Gallery() )->media_files() ) + 11, WP_CLI::$rows );

		$this->run_gallery(
			'list',
			[
				'kind'   => 'page',
				'format' => 'ids',
			]
		);

		$this->assertSame( [ implode( ' ', $pages ) ], $this->messages( 'line' ) );
	}

	/**
	 * An unknown kind stops `list` and names the allowed kinds.
	 *
	 * @return void
	 */
	public function test_list_unknown_kind_is_an_error(): void {
		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'Unknown gallery kind: pages. Allowed kinds: ' . implode( ', ', Gallery::KINDS ) . '.' );

		$this->run_gallery( 'list', [ 'kind' => 'page,pages' ] );
	}

	/**
	 * `list --format=ids` with no matching item is an error, so a `convert`
	 * call after it does not run without IDs.
	 *
	 * @return void
	 */
	public function test_list_ids_without_rows_is_an_error(): void {
		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'No gallery item matches. Run `wp divi-migration gallery seed` first.' );

		$this->run_gallery( 'list', [ 'format' => 'ids' ] );
	}

	/**
	 * The fixture content gets the builder version on each module without
	 * one, and its placeholders' values. Closing tags, a module with its own
	 * version and unknown placeholders stay as they are.
	 *
	 * @return void
	 */
	public function test_content_fills_placeholders_and_versions(): void {
		$content = Gallery::content(
			"\n[et_pb_section][et_pb_image src=\"{{media:landscape}}\"][/et_pb_image][et_pb_text _builder_version=\"4.0.0\"]{{lorem}} {{menu}}[/et_pb_text][/et_pb_section]\n",
			[
				'media:landscape' => 'https://example.org/landscape.png',
				'menu'            => '7',
			]
		);

		$this->assertSame(
			'[et_pb_section _builder_version="4.9.11"][et_pb_image _builder_version="4.9.11" src="https://example.org/landscape.png"][/et_pb_image][et_pb_text _builder_version="4.0.0"]{{lorem}} 7[/et_pb_text][/et_pb_section]',
			$content
		);
	}

	/**
	 * Each module case's marker class (`module_class="dmg-…"`) is in the
	 * `className` of a converted block, so the probe finds the case on both
	 * sites.
	 *
	 * @return void
	 */
	public function test_converted_blocks_keep_the_markers(): void {
		$this->run_gallery( 'seed' );

		$pages = array_filter( WP_CLI::$rows, fn( array $row ) => 'page' === $row['kind'] );
		$ids   = array_map( 'intval', array_column( $pages, 'ID' ) );

		$statuses = $this->convert( $ids, [ 'post_type' => 'page' ] );

		foreach ( $ids as $id ) {
			$this->assertSame( 'converted', $statuses[ $id ] ?? '', (string) $id );
		}

		$fixtures = ( new Gallery() )->fixtures();

		foreach ( $pages as $row ) {
			$classes = $this->block_classes( parse_blocks( $this->stored_content( (int) $row['ID'] ) ) );

			preg_match_all( '/module_class="(dmg-[a-z0-9-]+)"/', (string) file_get_contents( $fixtures[ $row['name'] ] ), $matches ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture file.

			foreach ( $matches[1] as $marker ) {
				$this->assertSame( ! isset( self::MARKERS_NOT_KEPT[ $marker ] ), in_array( $marker, $classes, true ), $marker );
			}
		}
	}

	/**
	 * Returns the class names in the `className` attributes of blocks and
	 * their inner blocks.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return string[]
	 */
	private function block_classes( array $blocks ): array {
		$classes = [];

		foreach ( $blocks as $block ) {
			$class_name = $block['attrs']['className'] ?? '';

			if ( is_string( $class_name ) ) {
				$classes = array_merge( $classes, preg_split( '/\s+/', $class_name, -1, PREG_SPLIT_NO_EMPTY ) );
			}

			$classes = array_merge( $classes, $this->block_classes( $block['innerBlocks'] ?? [] ) );
		}

		return $classes;
	}

	/**
	 * On a `production` site, `seed` creates nothing without
	 * `--allow-production`.
	 *
	 * @return void
	 */
	public function test_seed_refuses_production_without_the_flag(): void {
		$command = new Command( null, 'production' );

		try {
			$command->seed( [], [ 'format' => 'table' ] );
			$this->fail( 'seed did not stop.' );
		} catch ( \WP_CLI_Error $error ) {
			$this->assertStringContainsString( '--allow-production', $error->getMessage() );
			$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', $error->getMessage() );
		}

		$this->assertNull( get_page_by_path( Gallery::PARENT_SLUG, OBJECT, 'page' ) );

		$command->seed(
			[],
			[
				'format'           => 'table',
				'pages'            => 'text',
				'allow-production' => true,
			]
		);

		$this->assertInstanceOf( WP_Post::class, get_page_by_path( Gallery::PARENT_SLUG, OBJECT, 'page' ) );
	}

	/**
	 * Runs a gallery subcommand. A `WP_CLI::error()` call throws.
	 *
	 * @param string $method     Subcommand.
	 * @param array  $assoc_args Associative arguments.
	 * @return void
	 */
	private function run_gallery( string $method, array $assoc_args = [] ): void {
		WP_CLI::reset();

		( new Command( null, 'local' ) )->$method( [], array_merge( [ 'format' => 'table' ], $assoc_args ) );
	}

	/**
	 * Returns the items of the gallery menu.
	 *
	 * @return WP_Post[]
	 */
	private function menu_items(): array {
		$menu  = wp_get_nav_menu_object( Gallery::MENU_NAME );
		$items = $menu instanceof WP_Term ? wp_get_nav_menu_items( $menu->term_id ) : false;

		return is_array( $items ) ? $items : [];
	}

	/**
	 * Returns the files in the uploads folder.
	 *
	 * @return string[]
	 */
	private function upload_files(): array {
		$base  = wp_upload_dir()['basedir'];
		$files = [];

		if ( ! is_dir( $base ) ) {
			return [];
		}

		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $iterator as $file ) {
			$files[] = $file->getPathname();
		}

		return $files;
	}
}
