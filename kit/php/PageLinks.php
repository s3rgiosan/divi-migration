<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the old addresses of the page links in a post list. A post list on
 * a page used `<page>/page/2/`, and its Query block uses `?query-page=2`.
 */
class PageLinks {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before redirect_canonical(), which runs at priority 10.
		add_action( 'template_redirect', [ $this, 'redirect' ], 9 );
	}

	/**
	 * Redirects an old page link to the same page of the Query block.
	 *
	 * @return void
	 */
	public function redirect(): void {
		$url = $this->url();

		if ( '' !== $url && wp_safe_redirect( $url, 301 ) ) {
			exit;
		}
	}

	/**
	 * Returns the new address of the current request, or an empty string when
	 * the request is not an old page link.
	 *
	 * @return string
	 */
	public function url(): string {
		$post = is_singular() ? get_queried_object() : null;

		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		$number = (int) get_query_var( 'paged' );

		// On a static front page, WordPress moves the number of `/page/2/` to `page`, which also counts the parts of a split page.
		if ( $number < 2 && is_front_page() && ! str_contains( $post->post_content, '<!--nextpage-->' ) ) {
			$number = (int) get_query_var( 'page' );
		}

		if ( $number < 2 ) {
			return '';
		}

		$key = $this->page_key( parse_blocks( $post->post_content ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public link; it changes nothing.
		$query = wp_unslash( $_GET );

		if ( '' === $key || isset( $query[ $key ] ) ) {
			return '';
		}

		// Arguments without a value, such as the marker of the old page links, go away.
		$query = array_filter( $query, fn( $value ) => '' !== $value );

		unset( $query['paged'], $query['page'], $query['page_id'], $query['p'] );

		$query[ $key ] = $number;

		return add_query_arg( urlencode_deep( $query ), get_permalink( $post ) );
	}

	/**
	 * Returns the page argument of the first Query block that has page links
	 * and its own query, or an empty string. Synced patterns count too.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @param int[]   $seen   IDs of the synced patterns around the blocks.
	 * @return string
	 */
	private function page_key( array $blocks, array $seen = [] ): string {
		foreach ( $blocks as $block ) {
			$attributes = $block['attrs'] ?? [];
			$inner      = $block['innerBlocks'] ?? [];
			$inside     = $seen;

			if ( 'core/query' === $block['blockName'] && empty( $attributes['query']['inherit'] ) && $this->has_page_links( $inner ) ) {
				return isset( $attributes['queryId'] ) ? 'query-' . (int) $attributes['queryId'] . '-page' : 'query-page';
			}

			if ( 'core/block' === $block['blockName'] ) {
				$id      = (int) ( $attributes['ref'] ?? 0 );
				$pattern = $id > 0 && ! in_array( $id, $seen, true ) ? get_post( $id ) : null;

				if ( $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status ) {
					$inner    = parse_blocks( $pattern->post_content );
					$inside[] = $id;
				}
			}

			$key = $this->page_key( $inner, $inside );

			if ( '' !== $key ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Tells whether the blocks hold page links, at any depth.
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return bool
	 */
	private function has_page_links( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( 'core/query-pagination' === $block['blockName'] || $this->has_page_links( $block['innerBlocks'] ?? [] ) ) {
				return true;
			}
		}

		return false;
	}
}
