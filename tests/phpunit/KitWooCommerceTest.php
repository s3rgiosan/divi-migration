<?php

namespace S3S\WP\DiviMigration\Tests;

use DiviCompat\WooCommerce;
use WP_UnitTestCase;

/**
 * Tests the theme kit module that keeps WooCommerce's classic cart, checkout
 * and notices in a block theme.
 */
class KitWooCommerceTest extends WP_UnitTestCase {

	/**
	 * Loads the kit module and the WooCommerce stand-ins.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		require_once __DIR__ . '/stubs/woocommerce-pages.php';
		require_once S3S_DIVI_MIGRATION_PATH . 'kit/php/WooCommerce.php';
	}

	/**
	 * Creates the cart and checkout pages.
	 *
	 * @param string $cart     Content of the cart page.
	 * @param string $checkout Content of the checkout page.
	 * @return void
	 */
	private function pages( string $cart, string $checkout ): void {
		foreach ( compact( 'cart', 'checkout' ) as $name => $content ) {
			$id = self::factory()->post->create(
				[
					'post_type'    => 'page',
					'post_name'    => $name,
					'post_content' => $content,
				]
			);

			update_option( "woocommerce_{$name}_page_id", $id );
		}
	}

	/**
	 * The template of the page wins on classic pages, and WooCommerce's
	 * templates stay on pages with the Cart and Checkout blocks.
	 *
	 * @return void
	 */
	public function test_classic_pages_use_the_template_of_the_page(): void {
		$module   = new WooCommerce();
		$cart     = [ 'cart', 'page-cart', 'page-full', 'page-cart.php', 'page-7.php', 'page.php' ];
		$checkout = [ 'order-confirmation', 'checkout', 'page-checkout', 'page-checkout.php', 'page.php' ];

		$this->assertSame( $cart, $module->use_page_template( $cart ), 'No WooCommerce pages.' );

		$this->pages( '[woocommerce_cart]', '[woocommerce_checkout]' );
		$this->assertSame( [ 'page-full', 'page-7.php', 'page.php' ], $module->use_page_template( $cart ) );
		$this->assertSame( [ 'page.php' ], $module->use_page_template( $checkout ) );
		$this->assertSame( [ 'page-lorem.php', 'page.php' ], $module->use_page_template( [ 'page-lorem.php', 'page.php' ] ) );

		$this->pages( '[woocommerce_cart]', '<!-- wp:woocommerce/checkout /-->' );
		$this->assertSame( [ 'page-full', 'page-7.php', 'page.php' ], $module->use_page_template( $cart ) );
		$this->assertSame( $checkout, $module->use_page_template( $checkout ) );
	}

	/**
	 * A Cart block in a synced pattern counts as a block of the page. A
	 * pattern that holds itself ends the search.
	 *
	 * @return void
	 */
	public function test_cart_block_in_a_synced_pattern_counts(): void {
		$pattern = self::factory()->post->create(
			[
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:woocommerce/cart /--></div><!-- /wp:group -->',
			]
		);
		$loop    = self::factory()->post->create( [ 'post_type' => 'wp_block' ] );
		$names   = [ 'cart', 'page-cart', 'page.php' ];

		wp_update_post(
			[
				'ID'           => $loop,
				'post_content' => '<!-- wp:block {"ref":' . $loop . '} /-->',
			]
		);

		$this->pages( '<!-- wp:block {"ref":' . $pattern . '} /-->', '[woocommerce_checkout]' );
		$this->assertSame( $names, ( new WooCommerce() )->use_page_template( $names ) );

		$this->pages( '<!-- wp:block {"ref":' . $loop . '} /-->', '[woocommerce_checkout]' );
		$this->assertSame( [ 'page.php' ], ( new WooCommerce() )->use_page_template( $names ) );
	}

	/**
	 * A WooCommerce template that the page selects stays.
	 *
	 * @return void
	 */
	public function test_selected_template_stays(): void {
		$this->pages( '[woocommerce_cart]', '[woocommerce_checkout]' );

		$id = (int) get_option( 'woocommerce_cart_page_id' );

		update_post_meta( $id, '_wp_page_template', 'page-cart' );
		$this->go_to( get_permalink( $id ) );

		$this->assertSame( [ 'page-cart', 'page.php' ], ( new WooCommerce() )->use_page_template( [ 'cart', 'page-cart', 'page.php' ] ) );
	}

	/**
	 * A cart template that the theme has stays.
	 *
	 * @return void
	 */
	public function test_theme_cart_template_stays(): void {
		$this->pages( '[woocommerce_cart]', '[woocommerce_checkout]' );

		$file = wp_tempnam( 'divi-migration-template' );
		$path = fn( string $path, string $name ) => 'templates/page-cart.html' === $name ? $file : $path;

		add_filter( 'theme_file_path', $path, 10, 2 );

		try {
			$this->assertSame( [ 'page-cart', 'page.php' ], ( new WooCommerce() )->use_page_template( [ 'cart', 'page-cart', 'page.php' ] ) );
		} finally {
			remove_filter( 'theme_file_path', $path );
			wp_delete_file( $file );
		}
	}

	/**
	 * A classic store prints the classic notices. Theme overrides and other
	 * templates stay, and so do the notices of a store with the blocks.
	 *
	 * @return void
	 */
	public function test_classic_store_prints_classic_notices(): void {
		$module = new WooCommerce();
		$block  = '/srv/woocommerce/templates/block-notices/error.php';

		$this->pages( '[woocommerce_cart]', '[woocommerce_checkout]' );
		$this->assertSame( '/srv/woocommerce/templates/notices/error.php', $module->use_classic_notices( $block, 'notices/error.php' ) );

		foreach ( [ '/srv/theme/woocommerce/notices/error.php', '/srv/woocommerce/templates/cart/cart.php' ] as $template ) {
			$this->assertSame( $template, $module->use_classic_notices( $template, 'notices/error.php' ) );
		}

		$this->pages( '<!-- wp:woocommerce/cart /-->', '[woocommerce_checkout]' );
		$this->assertSame( $block, $module->use_classic_notices( $block, 'notices/error.php' ) );
	}
}
