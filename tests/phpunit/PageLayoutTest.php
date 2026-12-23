<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Coverage\Report;
use S3S\WP\DiviMigration\PageLayout;

/**
 * Tests the page template that `convert` sets from Divi's page layout, and
 * the page settings rows of the coverage report.
 */
class PageLayoutTest extends TestCase {

	/**
	 * Divi content with one text module.
	 */
	const DIVI = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor sit amet.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

	/**
	 * Removes the Divi theme options.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( 'et_divi' );

		parent::tear_down();
	}

	/**
	 * Returns post types, builder flags, layouts, original templates and the
	 * expected template, for a site whose default sidebar is on the right.
	 *
	 * @return array[]
	 */
	public static function data_decisions(): array {
		return [
			'builder page'                       => [ 'page', true, 'et_left_sidebar', '', '' ],
			'builder project'                    => [ 'project', true, 'et_left_sidebar', '', '' ],
			'product'                            => [ 'product', false, 'et_left_sidebar', '', '' ],
			'page, right sidebar'                => [ 'page', false, 'et_right_sidebar', '', 'page-sidebar-right' ],
			'page, left sidebar'                 => [ 'page', false, 'et_left_sidebar', 'default', 'page-sidebar-left' ],
			'page, no layout'                    => [ 'page', false, '', '', 'page-sidebar-right' ],
			'page, no sidebar'                   => [ 'page', false, 'et_no_sidebar', '', 'page-with-title' ],
			'page, full width'                   => [ 'page', false, 'et_full_width_page', '', 'page-with-title' ],
			'page with its own template'         => [ 'page', false, 'et_left_sidebar', 'page-template-blank.php', '' ],
			'post, default side'                 => [ 'post', true, 'et_right_sidebar', '', '' ],
			'post, no layout'                    => [ 'post', false, '', '', '' ],
			'post, left sidebar'                 => [ 'post', true, 'et_left_sidebar', '', 'single-sidebar-left' ],
			'post, no sidebar'                   => [ 'post', false, 'et_no_sidebar', '', 'single-no-sidebar' ],
			'builder post, full width'           => [ 'post', true, 'et_full_width_page', '', 'single-full-width' ],
			'post without builder, full width'   => [ 'post', false, 'et_full_width_page', '', 'single-no-sidebar' ],
			'builder post, no layout'            => [ 'post', true, '', '', 'single-no-sidebar' ],
			'custom post type, left sidebar'     => [ 'example_type', true, 'et_left_sidebar', '', 'single-sidebar-left' ],
			'project without builder, no layout' => [ 'project', false, 'et_no_sidebar', '', 'single-no-sidebar' ],
		];
	}

	/**
	 * Each post type, builder flag and layout gets Divi's rendering as a kit
	 * template, or keeps its template.
	 *
	 * @dataProvider data_decisions
	 *
	 * @param string $post_type Post type.
	 * @param bool   $builder   Whether the post used the builder.
	 * @param string $layout    Divi's page layout.
	 * @param string $current   Original page template.
	 * @param string $expected  Expected template, or an empty string.
	 * @return void
	 */
	public function test_decide( string $post_type, bool $builder, string $layout, string $current, string $expected ): void {
		$this->assertSame( $expected, PageLayout::decide( $post_type, $builder, $layout, $current, PageLayout::RIGHT )['template'] );
	}

	/**
	 * A site whose default sidebar is on the left keeps that side as the
	 * default of posts, and gives a right-sidebar post its template.
	 *
	 * @return void
	 */
	public function test_default_side_follows_the_theme_option(): void {
		$side = PageLayout::default_side( [ 'divi_sidebar' => 'et_left_sidebar' ], false );

		$this->assertSame( PageLayout::LEFT, $side );
		$this->assertSame( PageLayout::RIGHT, PageLayout::default_side( [ 'divi_sidebar' => 'example' ], false ) );
		$this->assertSame( PageLayout::LEFT, PageLayout::default_side( [], true ) );
		$this->assertSame( '', PageLayout::decide( 'post', false, 'et_left_sidebar', '', $side )['template'] );
		$this->assertSame( 'single-sidebar-right', PageLayout::decide( 'post', false, 'et_right_sidebar', '', $side )['template'] );
		$this->assertSame( 'page-sidebar-left', PageLayout::decide( 'page', false, '', '', $side )['template'] );
	}

	/**
	 * The notes name the template and the layout, a template that is kept,
	 * the sidebar below a builder post, and the settings that are not
	 * converted.
	 *
	 * @return void
	 */
	public function test_notes(): void {
		$this->assertSame( 'page template: page-sidebar-right (default et_right_sidebar)', PageLayout::decide( 'page', false, '', '', PageLayout::RIGHT )['note'] );
		$this->assertSame( 'page template kept: page-template-blank.php', PageLayout::decide( 'page', false, '', 'page-template-blank.php', PageLayout::RIGHT )['note'] );
		$this->assertSame( 'page template: single-no-sidebar (default et_right_sidebar); not converted: sidebar below the content', PageLayout::decide( 'post', true, '', '', PageLayout::RIGHT )['note'] );
		$this->assertSame( 'not converted: product page layout et_full_width_page', PageLayout::decide( 'product', true, 'et_full_width_page', '', PageLayout::RIGHT )['note'] );
		$this->assertSame( '', PageLayout::decide( 'page', true, 'et_right_sidebar', '', PageLayout::RIGHT )['note'] );

		$this->assertSame( [ 'not converted: header navigation hidden until scroll', 'not converted: post title hidden' ], PageLayout::notes( 'post', true, 'on', 'off', [] ) );
		$this->assertSame( [], PageLayout::notes( 'page', true, 'default', 'off', [] ) );
		$this->assertSame( [], PageLayout::notes( 'post', false, 'on', 'off', [] ) );
		$this->assertSame( [ 'not converted: header navigation shown, the site hides it until scroll' ], PageLayout::notes( 'page', true, 'no', '', [ 'hide_nav' => true ] ) );
	}

	/**
	 * `convert` sets the template of a page without the builder and notes
	 * it; `--dry-run` only notes it; `reset` puts the original back.
	 *
	 * @return void
	 */
	public function test_convert_sets_and_reset_restores_the_template(): void {
		$id = $this->insert_post( self::DIVI, 0, 'page' );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'off' );
		update_post_meta( $id, PageLayout::LAYOUT_META, 'et_left_sidebar' );
		update_post_meta( $id, PageLayout::TEMPLATE_META, 'default' );

		$this->convert( [ $id ], [ 'dry-run' => true ] );

		$this->assertSame( 'page template: page-sidebar-left (et_left_sidebar)', $this->row( $id )['notes'] );
		$this->assertSame( 'default', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( 'page template: page-sidebar-left (et_left_sidebar)', $this->row( $id )['notes'] );
		$this->assertSame( 'page-sidebar-left', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );

		// A second run decides from the original template.
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( 'page-sidebar-left', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );

		$this->reset_posts( [ $id ] );

		$this->assertSame( 'default', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );
		$this->assertFalse( metadata_exists( 'post', $id, PageLayout::BACKUP_META ) );
	}

	/**
	 * A builder page keeps its template: Divi shows it without a sidebar.
	 * A builder post reads the original builder flag on a second run,
	 * after `convert` turned the builder off.
	 *
	 * @return void
	 */
	public function test_builder_posts(): void {
		$page = $this->insert_post( self::DIVI, 0, 'page' );
		$post = $this->insert_post( self::DIVI );

		foreach ( [ $page, $post ] as $id ) {
			update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );
			update_post_meta( $id, PageLayout::LAYOUT_META, 'et_full_width_page' );
		}

		$this->convert( [ $page, $post ] );

		$this->assertFalse( metadata_exists( 'post', $page, PageLayout::TEMPLATE_META ) );
		$this->assertSame( '', $this->row( $page )['notes'] );
		$this->assertSame( 'single-full-width', get_post_meta( $post, PageLayout::TEMPLATE_META, true ) );

		$this->convert( [ $post ] );

		$this->assertSame( 'single-full-width', get_post_meta( $post, PageLayout::TEMPLATE_META, true ) );

		$this->reset_posts( [ $post ] );

		$this->assertFalse( metadata_exists( 'post', $post, PageLayout::TEMPLATE_META ) );
	}

	/**
	 * A post whose layout no longer needs a template on a later run gets
	 * its original template back.
	 *
	 * @return void
	 */
	public function test_later_run_without_a_template_restores_the_original(): void {
		$id = $this->insert_post( self::DIVI );

		update_post_meta( $id, PageLayout::LAYOUT_META, 'et_left_sidebar' );

		$this->convert( [ $id ] );
		$this->assertSame( 'single-sidebar-left', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );

		update_option( 'et_divi', [ 'divi_sidebar' => 'et_left_sidebar' ] );

		$this->convert( [ $id ] );

		$this->assertFalse( metadata_exists( 'post', $id, PageLayout::TEMPLATE_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, PageLayout::BACKUP_META ) );
	}

	/**
	 * The map's `pageTemplates` replace the stock decision, by kind and
	 * layout, and the note names the map.
	 *
	 * @return void
	 */
	public function test_map_overrides(): void {
		$map = [
			'single' => [
				'et_no_sidebar' => 'default',
				'none'          => 'single-sidebar-left',
			],
			'page'   => [ 'et_full_width_page' => 'page-sidebar-left' ],
		];

		$post = PageLayout::decide( 'post', false, 'et_no_sidebar', '', PageLayout::RIGHT, $map );

		$this->assertSame( '', $post['template'] );
		$this->assertSame( 'page template: theme default (map pageTemplates.single.et_no_sidebar)', $post['note'] );

		$none = PageLayout::decide( 'post', false, '', '', PageLayout::RIGHT, $map );

		$this->assertSame( 'single-sidebar-left', $none['template'] );
		$this->assertSame( 'page template: single-sidebar-left (map pageTemplates.single.none)', $none['note'] );

		$page = PageLayout::decide( 'page', false, 'et_full_width_page', '', PageLayout::RIGHT, $map );

		$this->assertSame( 'page-sidebar-left', $page['template'] );

		// A layout without an entry keeps the stock decision.
		$this->assertSame( 'single-sidebar-left', PageLayout::decide( 'post', false, 'et_left_sidebar', '', PageLayout::RIGHT, $map )['template'] );

		// A product, and a post with a template of its own, keep their decision.
		$this->assertSame( '', PageLayout::decide( 'product', false, '', '', PageLayout::RIGHT, [ 'single' => [ 'none' => 'single-no-sidebar' ] ] )['template'] );
		$this->assertSame( 'page template kept: page-template-blank.php', PageLayout::decide( 'post', false, 'et_no_sidebar', 'page-template-blank.php', PageLayout::RIGHT, $map )['note'] );
	}

	/**
	 * `convert` applies the map's template, and `default` puts the original
	 * template back.
	 *
	 * @return void
	 */
	public function test_convert_reads_the_map(): void {
		$id = $this->insert_post( self::DIVI );

		update_post_meta( $id, PageLayout::LAYOUT_META, 'et_no_sidebar' );

		$this->convert( [ $id ] );
		$this->assertSame( 'single-no-sidebar', get_post_meta( $id, PageLayout::TEMPLATE_META, true ) );

		$map = wp_tempnam( 'divi-migration-map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents( $map, (string) wp_json_encode( [ 'pageTemplates' => [ 'single' => [ 'et_no_sidebar' => 'default' ] ] ] ) );

		$this->convert( [ $id ], [ 'map' => $map ] );
		wp_delete_file( $map );

		$this->assertFalse( metadata_exists( 'post', $id, PageLayout::TEMPLATE_META ) );
		$this->assertSame( 'page template: theme default (map pageTemplates.single.et_no_sidebar)', $this->row( $id )['notes'] );
	}

	/**
	 * A post type without pages of its own gets no template and no note.
	 *
	 * @return void
	 */
	public function test_post_types_without_pages(): void {
		foreach ( PageLayout::NOT_VIEWABLE as $type ) {
			$this->assertSame(
				[
					'template' => '',
					'note'     => '',
				],
				PageLayout::decide( $type, false, 'et_no_sidebar', '', PageLayout::RIGHT, [ 'single' => [ 'et_no_sidebar' => 'single-no-sidebar' ] ] ),
				$type
			);
		}

		register_post_type( 'example_private', [ 'public' => false ] );
		register_post_type( 'example_public', [ 'public' => true ] );

		$this->assertSame( '', PageLayout::decide( 'example_private', false, 'et_no_sidebar', '', PageLayout::RIGHT )['template'] );
		$this->assertSame( 'single-no-sidebar', PageLayout::decide( 'example_public', false, 'et_no_sidebar', '', PageLayout::RIGHT )['template'] );
		$this->assertTrue( PageLayout::viewable( 'example_unregistered' ) );

		// A registered Divi type is not viewable, in any case.
		register_post_type( 'et_pb_layout', [ 'public' => true ] );
		$this->assertFalse( PageLayout::viewable( 'et_pb_layout' ) );

		unregister_post_type( 'example_private' );
		unregister_post_type( 'example_public' );
		unregister_post_type( 'et_pb_layout' );
	}

	/**
	 * The theme warning names the files of a child theme that replace
	 * Divi's templates.
	 *
	 * @return void
	 */
	public function test_theme_warning(): void {
		$dir = trailingslashit( get_temp_dir() ) . 'divi-migration-theme-' . wp_generate_password( 8, false );

		wp_mkdir_p( $dir );

		$this->assertSame( '', PageLayout::theme_warning( 'example-child', 'Divi', $dir ) );

		foreach ( [ 'single-post.php', 'single-example_type.php', 'functions.php', 'archive.php' ] as $file ) {
			touch( $dir . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- A test fixture.
		}

		$warning = PageLayout::theme_warning( 'example-child', 'Divi', $dir );

		$this->assertStringContainsString( 'single-example_type.php, single-post.php', $warning );
		$this->assertStringContainsString( 'pageTemplates', $warning );
		$this->assertStringNotContainsString( 'functions.php', $warning );
		$this->assertSame( '', PageLayout::theme_warning( 'Divi', 'Divi', $dir ) );

		array_map( 'wp_delete_file', (array) glob( $dir . '/*.php' ) );
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- A test fixture.
	}

	/**
	 * The page settings that `convert` reads or notes have their status.
	 *
	 * @return void
	 */
	public function test_page_settings_statuses(): void {
		$declared = Report::page_settings();

		$this->assertSame( Declaration::HANDLED, $declared->status( '_et_pb_page_layout', 'desktop' )['status'] );
		$this->assertSame( Declaration::PARTIAL, $declared->status( '_et_pb_product_page_layout', 'desktop' )['status'] );
		$this->assertSame( Declaration::NOTED, $declared->status( '_et_pb_post_hide_nav', 'desktop' )['status'] );
		$this->assertSame( Declaration::NOTED, $declared->status( '_et_pb_show_title', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED, $declared->status( '_et_pb_side_nav', 'desktop' )['status'] );
	}
}
