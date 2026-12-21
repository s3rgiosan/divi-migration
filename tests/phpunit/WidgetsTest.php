<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Widgets;
use WP_UnitTestCase;

/**
 * Tests the conversion of widget areas into block specs.
 */
class WidgetsTest extends WP_UnitTestCase {

	/**
	 * A Search widget becomes a Search block whose label and button text are
	 * WordPress's translated "Search", in the site language.
	 *
	 * @return void
	 */
	public function test_search_widget_uses_the_site_language(): void {
		update_option( 'widget_search', [ 2 => [ 'title' => '' ] ] );

		add_filter(
			'gettext',
			fn( string $translation, string $text, string $domain ) => 'default' === $domain && 'Search' === $text ? 'Lorem' : $translation,
			10,
			3
		);

		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'search-2' ] ] );

		$specs = Widgets::to_specs( 'sidebar-lorem' );

		$this->assertIsArray( $specs );

		$search = $specs[0]['innerBlocks'][0] ?? null;

		$this->assertIsArray( $search );
		$this->assertSame( 'core/search', $search['name'] );
		$this->assertSame(
			[
				'label'      => 'Lorem',
				'showLabel'  => false,
				'buttonText' => 'Lorem',
			],
			$search['attributes']
		);

		$html = do_blocks( Converter::create()->serializer()->serialize( $specs ) );

		$this->assertStringContainsString( '>Lorem</label>', $html );
		$this->assertStringContainsString( '>Lorem</button>', $html );
	}

	/**
	 * A Categories widget becomes a Legacy Widget block with its type and
	 * signed settings, and the block renders without a widget area.
	 *
	 * @return void
	 */
	public function test_multi_widget_becomes_a_legacy_widget_with_its_settings(): void {
		update_option( 'widget_categories', [ 2 => [ 'title' => '' ] ] );
		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'categories-2' ] ] );

		$notes = [];
		$specs = Widgets::to_specs( 'sidebar-lorem', $notes );

		$this->assertIsArray( $specs );

		$block = $specs[0]['innerBlocks'][0] ?? null;

		$this->assertIsArray( $block );
		$this->assertSame( 'core/legacy-widget', $block['name'] );
		$this->assertSame( 'categories', $block['attributes']['idBase'] );
		$this->assertArrayNotHasKey( 'id', $block['attributes'] );
		$this->assertArrayHasKey( 'instance', $block['attributes'] );
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'categories-2', $notes[0] );

		$html = do_blocks( Converter::create()->serializer()->serialize( $specs ) );

		$this->assertStringContainsString( 'widget_categories', $html );
	}

	/**
	 * A Block widget becomes the blocks it holds.
	 *
	 * @return void
	 */
	public function test_block_widget_becomes_its_blocks(): void {
		update_option(
			'widget_block',
			[ 3 => [ 'content' => '<!-- wp:paragraph --><p>Lorem ipsum</p><!-- /wp:paragraph -->' ] ]
		);
		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'block-3' ] ] );

		$notes = [];
		$specs = Widgets::to_specs( 'sidebar-lorem', $notes );

		$this->assertIsArray( $specs );

		$markup = Converter::create()->serializer()->serialize( $specs );

		$this->assertStringContainsString( '<!-- wp:paragraph -->', $markup );
		$this->assertStringContainsString( 'Lorem ipsum', $markup );
		$this->assertStringNotContainsString( 'legacy-widget', $markup );
		$this->assertSame( [], $notes );
	}

	/**
	 * Creates a Divi Library layout with a text module and a button module.
	 *
	 * @return int Layout ID.
	 */
	private function create_layout(): int {
		return self::factory()->post->create(
			[
				'post_type'    => 'et_pb_layout',
				'post_status'  => 'publish',
				'post_content' => '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor</p>[/et_pb_text][et_pb_button button_url="https://example.com/" button_text="Sit amet"][/et_pb_button][/et_pb_column][/et_pb_row][/et_pb_section]',
			]
		);
	}

	/**
	 * A Widgetify Divi Layouts widget becomes the blocks of its layout's
	 * Divi content, in the widget's Group, with no title and no Legacy
	 * Widget block.
	 *
	 * @return void
	 */
	public function test_layout_widget_becomes_the_blocks_of_its_layout(): void {
		update_option( 'widget_widgetify-divi-layouts-layout', [ 2 => [ 'layout_id' => (string) $this->create_layout() ] ] );
		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'widgetify-divi-layouts-layout-2' ] ] );

		$notes = [];
		$specs = Widgets::to_specs( 'sidebar-lorem', $notes );

		$this->assertIsArray( $specs );
		$this->assertCount( 1, $specs );
		$this->assertSame( 'widget widget-widgetify-divi-layouts-layout', $specs[0]['attributes']['className'] );
		$this->assertSame( [], $notes );

		$markup = Converter::create()->serializer()->serialize( $specs );

		$this->assertStringContainsString( 'Lorem ipsum dolor', $markup );
		$this->assertStringContainsString( '<!-- wp:button', $markup );
		$this->assertStringContainsString( 'Sit amet', $markup );
		$this->assertStringNotContainsString( 'legacy-widget', $markup );
		$this->assertStringNotContainsString( 'wp:heading', $markup );
		$this->assertStringNotContainsString( '[et_pb_', $markup );
	}

	/**
	 * The layout converts with the converter that the caller passes, so the
	 * map applies and the converter's report holds the layout's modules.
	 * A layout that `convert` already converted converts from its backup.
	 *
	 * @return void
	 */
	public function test_layout_widget_uses_the_given_converter(): void {
		$layout_id = $this->create_layout();

		wp_update_post(
			[
				'ID'           => $layout_id,
				'post_content' => '<!-- wp:paragraph --><p>Converted</p><!-- /wp:paragraph -->',
			]
		);
		update_post_meta( $layout_id, Content::BACKUP_META, '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor</p>[/et_pb_text][et_pb_button button_text="Sit amet"][/et_pb_button][/et_pb_column][/et_pb_row][/et_pb_section]' );
		update_option( 'widget_widgetify-divi-layouts-layout', [ 3 => [ 'layout_id' => (string) $layout_id ] ] );
		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'widgetify-divi-layouts-layout-3' ] ] );

		$converter = Converter::create( new Map( modules: [ 'et_pb_button' => 'skip' ] ) );
		$notes     = [];
		$specs     = Widgets::to_specs( 'sidebar-lorem', $notes, $converter );

		$this->assertIsArray( $specs );

		$markup = $converter->serializer()->serialize( $specs );

		$this->assertStringContainsString( 'Lorem ipsum dolor', $markup );
		$this->assertStringNotContainsString( 'Converted', $markup );
		$this->assertStringNotContainsString( 'Sit amet', $markup );
		$this->assertSame( 1, $converter->report()['et_pb_button']['skipped (map)'] );
		$this->assertSame( 1, $converter->report()['et_pb_text']['converted'] );
	}

	/**
	 * A layout widget whose layout is missing or empty prints nothing, as
	 * the widget does, and gets a note.
	 *
	 * @return void
	 */
	public function test_layout_widget_without_a_layout_is_dropped(): void {
		$empty = self::factory()->post->create(
			[
				'post_type'    => 'et_pb_layout',
				'post_content' => '',
			]
		);

		update_option(
			'widget_widgetify-divi-layouts-layout',
			[
				4 => [ 'layout_id' => '999999' ],
				5 => [ 'layout_id' => (string) $empty ],
				6 => [ 'layout_id' => '' ],
			]
		);
		add_filter( 'sidebars_widgets', fn() => [ 'sidebar-lorem' => [ 'widgetify-divi-layouts-layout-4', 'widgetify-divi-layouts-layout-5', 'widgetify-divi-layouts-layout-6' ] ] );

		$notes = [];
		$specs = Widgets::to_specs( 'sidebar-lorem', $notes );

		$this->assertSame( [], $specs );
		$this->assertSame(
			[
				'Widget widgetify-divi-layouts-layout-4 not converted: Divi layout 999999 not found or empty.',
				sprintf( 'Widget widgetify-divi-layouts-layout-5 not converted: Divi layout %d not found or empty.', $empty ),
				'Widget widgetify-divi-layouts-layout-6 not converted: Divi layout (none) not found or empty.',
			],
			$notes
		);
	}
}
