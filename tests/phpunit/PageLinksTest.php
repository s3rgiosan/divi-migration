<?php

namespace S3S\WP\DiviMigration\Tests;

use DiviCompat\PageLinks;
use WP_UnitTestCase;

/**
 * Tests for the old page links of a post list, in the theme kit.
 */
class PageLinksTest extends WP_UnitTestCase {

	const QUERY = '<!-- wp:query {"query":{"perPage":1,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:query-pagination --><!-- wp:query-pagination-next /--><!-- /wp:query-pagination --></div><!-- /wp:query -->';

	/**
	 * Loads the kit module and sets pretty permalinks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		require_once S3S_DIVI_MIGRATION_PATH . 'kit/php/PageLinks.php';
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * Returns the new address for a request, without the home URL.
	 *
	 * @param string $path Path and query of the request.
	 * @return string
	 */
	private function target( string $path ): string {
		$this->go_to( home_url( $path ) );

		return str_replace( home_url(), '', ( new PageLinks() )->url() );
	}

	/**
	 * Creates a page.
	 *
	 * @param string $slug    Slug.
	 * @param string $content Content.
	 * @param string $type    Post type.
	 * @return int
	 */
	private function page( string $slug, string $content, string $type = 'page' ): int {
		return self::factory()->post->create(
			[
				'post_type'    => $type,
				'post_name'    => $slug,
				'post_content' => $content,
			]
		);
	}

	/**
	 * An old page link goes to the same page of the Query block.
	 *
	 * @return void
	 */
	public function test_old_page_links_redirect(): void {
		$this->page( 'lorem', '<!-- wp:group --><div class="wp-block-group">' . self::QUERY . '</div><!-- /wp:group -->' );

		$this->assertSame( '/lorem/?query-page=2', $this->target( '/lorem/page/2/?et_blog' ) );
		$this->assertSame( '/lorem/?utm_source=a+b&query-page=3', $this->target( '/lorem/page/3/?et_blog&utm_source=a%20b' ) );
		$this->assertSame( '', $this->target( '/lorem/' ) );
		$this->assertSame( '', $this->target( '/lorem/page/1/' ) );
		$this->assertSame( '', $this->target( '/lorem/?query-page=2' ) );
	}

	/**
	 * The editor gives a Query block an ID, which is part of its argument.
	 *
	 * @return void
	 */
	public function test_query_id_is_in_the_argument(): void {
		$this->page( 'lorem', str_replace( '{"query"', '{"queryId":7,"query"', self::QUERY ) );

		$this->assertSame( '/lorem/?query-7-page=2', $this->target( '/lorem/page/2/' ) );
	}

	/**
	 * A post list in a synced pattern counts, and a pattern that holds
	 * itself does not loop.
	 *
	 * @return void
	 */
	public function test_synced_pattern(): void {
		$pattern = $this->page( 'ipsum', self::QUERY, 'wp_block' );
		$loop    = $this->page( 'dolor', '', 'wp_block' );
		wp_update_post(
			[
				'ID'           => $loop,
				'post_content' => '<!-- wp:block {"ref":' . $loop . '} /-->',
			]
		);
		$this->page( 'lorem', '<!-- wp:block {"ref":' . $loop . '} /--><!-- wp:block {"ref":' . $pattern . '} /-->' );

		$this->assertSame( '/lorem/?query-page=2', $this->target( '/lorem/page/2/' ) );
	}

	/**
	 * A page without its own list, or without page links, stays.
	 *
	 * @return void
	 */
	public function test_other_pages_stay(): void {
		$this->page( 'text', '<!-- wp:paragraph --><p>Lorem</p><!-- /wp:paragraph -->' );
		$this->page( 'inherit', str_replace( '"inherit":false', '"inherit":true', self::QUERY ) );
		$this->page( 'no-links', '<!-- wp:query {"query":{"inherit":false}} --><div class="wp-block-query"></div><!-- /wp:query -->' );

		foreach ( [ 'text', 'inherit', 'no-links' ] as $slug ) {
			$this->assertSame( '', $this->target( "/{$slug}/page/2/" ), $slug );
		}
	}

	/**
	 * On a static front page, `/page/2/` is an old page link, unless the page
	 * is split in parts.
	 *
	 * @return void
	 */
	public function test_front_page(): void {
		$id = $this->page( 'home', self::QUERY );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );

		$this->assertSame( '/?query-page=2', $this->target( '/page/2/?et_blog' ) );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => self::QUERY . '<!--nextpage-->Lorem',
			]
		);
		$this->assertSame( '', $this->target( '/page/2/' ) );
	}

	/**
	 * Without pretty permalinks, the page number is in the query.
	 *
	 * @return void
	 */
	public function test_plain_permalinks(): void {
		$this->set_permalink_structure( '' );
		$id = $this->page( 'lorem', self::QUERY );

		$this->assertSame( "/?page_id={$id}&query-page=2", $this->target( "/?page_id={$id}&paged=2" ) );
	}
}
