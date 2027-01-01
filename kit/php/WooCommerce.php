<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps WooCommerce's classic cart, checkout and notices in a block theme.
 *
 * In a block theme, WooCommerce shows its own block templates on the cart,
 * checkout and order confirmation pages, and prints notices with the markup
 * of its blocks. A store whose cart and checkout pages hold the classic
 * shortcodes keeps the template of the page and the classic notices. A store
 * with the Cart and Checkout blocks keeps what WooCommerce does.
 */
class WooCommerce {

	/**
	 * Names of the block templates that WooCommerce adds, keyed by the page
	 * that shows them. The order confirmation is part of the checkout page.
	 */
	const TEMPLATES = [
		'cart'     => [ 'cart', 'page-cart' ],
		'checkout' => [ 'checkout', 'page-checkout', 'order-confirmation' ],
	];

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// After WooCommerce, which adds its templates at priority 1, and before the default priority.
		add_filter( 'page_template_hierarchy', [ $this, 'use_page_template' ], 2 );

		// After WooCommerce, which selects the block notices at priority 10.
		add_filter( 'wc_get_template', [ $this, 'use_classic_notices' ], 11, 5 );
	}

	/**
	 * Removes WooCommerce's block templates of the classic pages from the
	 * template names of a page. A template that the theme has, or that the
	 * page selects, stays.
	 *
	 * @param mixed $templates Template names, in order.
	 * @return mixed
	 */
	public function use_page_template( mixed $templates ): mixed {
		if ( ! is_array( $templates ) ) {
			return $templates;
		}

		$names = [];

		foreach ( self::TEMPLATES as $page => $page_names ) {
			if ( $this->is_classic( $page ) ) {
				array_push( $names, ...$page_names );
			}
		}

		$selected = (string) get_page_template_slug();
		$names    = array_filter( $names, fn( string $name ) => $name !== $selected && ! file_exists( get_theme_file_path( "templates/{$name}.html" ) ) );

		// Core adds `page-<slug>.php`, which also finds the block template of that name.
		return array_values(
			array_filter( $templates, fn( $template ) => ! in_array( preg_replace( '/\.php$/', '', (string) $template ), $names, true ) )
		);
	}

	/**
	 * Returns the classic template of a notice in place of the block one. An
	 * override in the theme's `woocommerce/notices/` folder stays.
	 *
	 * @param mixed  $template      Path of the template.
	 * @param string $template_name Name of the template, such as `notices/error.php`.
	 * @param mixed  $args          Template arguments.
	 * @param string $template_path Template folder in the theme.
	 * @param string $default_path  Default template folder.
	 * @return mixed
	 */
	public function use_classic_notices( mixed $template, $template_name, $args = [], $template_path = '', $default_path = '' ): mixed {
		$is_block_notice = is_string( $template ) && str_contains( wp_normalize_path( $template ), '/templates/block-notices/' );

		if ( ! $is_block_notice || ! $this->is_classic( 'cart' ) || ! $this->is_classic( 'checkout' ) ) {
			return $template;
		}

		return wc_locate_template( $template_name, $template_path, $default_path );
	}

	/**
	 * Whether a WooCommerce page exists and holds no Cart or Checkout block,
	 * also not in a synced pattern.
	 *
	 * @param string $page `cart` or `checkout`.
	 * @return bool
	 */
	private function is_classic( string $page ): bool {
		$id   = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $page ) : 0;
		$post = $id > 0 ? get_post( $id ) : null;

		return $post instanceof \WP_Post && ! $this->holds_block( "woocommerce/{$page}", parse_blocks( $post->post_content ) );
	}

	/**
	 * Whether the blocks hold a block, at any depth. Synced patterns count
	 * too.
	 *
	 * @param string  $name   Block name.
	 * @param array[] $blocks Parsed blocks.
	 * @param int[]   $seen   IDs of the synced patterns around the blocks.
	 * @return bool
	 */
	private function holds_block( string $name, array $blocks, array $seen = [] ): bool {
		foreach ( $blocks as $block ) {
			if ( $name === $block['blockName'] ) {
				return true;
			}

			$inner  = $block['innerBlocks'];
			$inside = $seen;

			if ( 'core/block' === $block['blockName'] ) {
				$id      = (int) ( $block['attrs']['ref'] ?? 0 );
				$pattern = $id > 0 && ! in_array( $id, $seen, true ) ? get_post( $id ) : null;

				if ( $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status ) {
					$inner    = parse_blocks( $pattern->post_content );
					$inside[] = $id;
				}
			}

			if ( $this->holds_block( $name, $inner, $inside ) ) {
				return true;
			}
		}

		return false;
	}
}
