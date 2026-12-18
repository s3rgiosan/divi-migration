<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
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
}
