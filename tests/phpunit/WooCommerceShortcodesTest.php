<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Report;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Serializer\RawHandler;
use S3S\WP\DiviMigration\Serializer\Serializer;
use S3S\WP\DiviMigration\Shortcodes\WooCommerce;
use S3S\WP\DiviMigration\Spec;
use WP_UnitTestCase;

/**
 * Tests the map's `woocommerce` mode: `blocks` replaces the cart and
 * checkout shortcodes with WooCommerce's blocks and puts the account
 * shortcode in a Shortcode block, and `classic` keeps the shortcodes.
 */
class WooCommerceShortcodesTest extends WP_UnitTestCase {

	/**
	 * Block markup that stands in for the markup WooCommerce writes.
	 */
	const CART = "<!-- wp:woocommerce/cart -->\n<div class=\"wp-block-woocommerce-cart alignwide is-loading\">Lorem</div>\n<!-- /wp:woocommerce/cart -->";

	/**
	 * Block markup that stands in for the markup WooCommerce writes.
	 */
	const CHECKOUT = "<!-- wp:woocommerce/checkout -->\n<div class=\"wp-block-woocommerce-checkout alignwide wc-block-checkout is-loading\">Ipsum</div>\n<!-- /wp:woocommerce/checkout -->";

	/**
	 * Serializes HTML with the WooCommerce replacement.
	 *
	 * @param string      $html       HTML.
	 * @param WooCommerce $woocommerce Replacement.
	 * @return array{0: string, 1: string[]} Markup and notes.
	 */
	private function serialize( string $html, WooCommerce $woocommerce ): array {
		$serializer = new Serializer( new RawHandler(), replacements: [ $woocommerce ] );
		$markup     = $serializer->serialize( [ Spec::raw( $html ) ] );

		return [ $markup, $serializer->notes ];
	}

	/**
	 * Returns a replacement whose markup comes from the constants.
	 *
	 * @return WooCommerce
	 */
	private function replacement(): WooCommerce {
		return new WooCommerce(
			fn( string $tag ) => [
				'woocommerce_cart'     => self::CART,
				'woocommerce_checkout' => self::CHECKOUT,
			][ $tag ] ?? null
		);
	}

	/**
	 * The cart and checkout shortcodes become the block markup that
	 * WooCommerce writes, alone in a paragraph or in classic content.
	 * Attributes that the blocks cannot keep get a note.
	 *
	 * @return void
	 */
	public function test_cart_and_checkout_become_blocks(): void {
		[ $markup, $notes ] = $this->serialize( "<p>[woocommerce_cart]</p>\n\n[woocommerce_checkout lorem=\"ipsum\"]", $this->replacement() );

		$this->assertStringContainsString( self::CART, $markup );
		$this->assertStringContainsString( self::CHECKOUT, $markup );
		$this->assertStringNotContainsString( '[woocommerce_', $markup );
		$this->assertSame( [ 'woocommerce_checkout attributes not kept: lorem' ], $notes );
	}

	/**
	 * The account shortcode goes in a Shortcode block with its attributes,
	 * as WooCommerce writes the account page.
	 *
	 * @return void
	 */
	public function test_account_goes_in_a_shortcode_block(): void {
		[ $markup ] = $this->serialize( '<p>[woocommerce_my_account lorem="ipsum"]</p>', $this->replacement() );

		$this->assertSame( '<!-- wp:shortcode -->[woocommerce_my_account lorem="ipsum"]<!-- /wp:shortcode -->', $markup );
	}

	/**
	 * A shortcode inside other text stays, and without WooCommerce the cart
	 * shortcode stays with a note.
	 *
	 * @return void
	 */
	public function test_shortcodes_stay_inside_text_or_without_woocommerce(): void {
		[ $markup ] = $this->serialize( '<p>Lorem [woocommerce_cart] ipsum.</p>', $this->replacement() );

		$this->assertStringContainsString( 'Lorem [woocommerce_cart] ipsum.', $markup );
		$this->assertStringNotContainsString( 'wp:woocommerce/cart', $markup );

		[ $markup, $notes ] = $this->serialize( '<p>[woocommerce_cart]</p>', new WooCommerce( fn() => null ) );

		$this->assertStringContainsString( '[woocommerce_cart]', $markup );
		$this->assertSame( [ 'woocommerce_cart kept: WooCommerce is not active' ], $notes );
	}

	/**
	 * The converter replaces the shortcodes only with the map's
	 * `woocommerce: blocks`. Without the mode, a shortcode alone in a text
	 * module stays in a Shortcode block. Without WooCommerce, which the
	 * tests do not load, the cart shortcode stays with a note.
	 *
	 * @return void
	 */
	public function test_map_mode_selects_the_replacement(): void {
		$content = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>[woocommerce_my_account]</p><p>[woocommerce_cart]</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

		foreach ( [ [], [ 'woocommerce' => 'classic' ] ] as $data ) {
			$converter = Converter::create( Map::from_array( $data ) );
			$markup    = $converter->serializer()->serialize( $converter->convert_content( $content ) );

			$this->assertStringContainsString( "<!-- wp:shortcode -->\n[woocommerce_cart]\n<!-- /wp:shortcode -->", $markup );
			$this->assertStringNotContainsString( 'wp:woocommerce/', $markup );
		}

		$converter  = Converter::create( Map::from_array( [ 'woocommerce' => 'blocks' ] ) );
		$serializer = $converter->serializer();
		$markup     = $serializer->serialize( $converter->convert_content( $content ) );

		$this->assertStringContainsString( '<!-- wp:shortcode -->[woocommerce_my_account]<!-- /wp:shortcode -->', $markup );
		$this->assertStringContainsString( '[woocommerce_cart]', $markup );
		$this->assertSame( [ 'woocommerce_cart kept: WooCommerce is not active' ], $serializer->notes );
	}

	/**
	 * Coverage lists the WooCommerce page shortcodes as handled, with a note
	 * on the map's mode, and as partial where convert drops them.
	 *
	 * @return void
	 */
	public function test_coverage_follows_the_map_mode(): void {
		$root = ( new Parser() )->parse( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>[woocommerce_cart]</p>[/et_pb_text][et_pb_image src="https://example.com/lorem.png"]<p>[woocommerce_checkout]</p>[/et_pb_image][/et_pb_column][/et_pb_row][/et_pb_section]' );

		foreach ( [ 'classic', 'blocks' ] as $mode ) {
			$report = new Report( Converter::create()->rules(), Map::from_array( [ 'woocommerce' => $mode ] ) );
			$report->add_content( 1, $root );

			$rows = array_column( $report->rows(), null, 'module' );

			$this->assertSame( 'handled', $rows['woocommerce_cart']['status'], $mode );
			$this->assertStringContainsString( "map: woocommerce {$mode}", $rows['woocommerce_cart']['note'] );
			$this->assertSame( 'partial', $rows['woocommerce_checkout']['status'], $mode );
		}
	}
}
