<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Cutover\Cutover;
use S3S\WP\DiviMigration\Cutover\Fixes;

/**
 * Tests that `convert` and `fixes` report the embeds whose request fails
 * while a plugin renders the saved post, and keep the failure out of the meta.
 */
class FailedEmbedsTest extends TestCase {

	/**
	 * URL whose request fails.
	 */
	const FAILS = 'https://www.youtube.com/watch?v=lorem&t=10s';

	/**
	 * URL whose request works.
	 */
	const WORKS = 'https://www.youtube.com/watch?v=ipsum';

	/**
	 * Number of oEmbed requests.
	 *
	 * @var int
	 */
	private int $requests = 0;

	/**
	 * Whether the posts render with a current post.
	 *
	 * @var bool
	 */
	private bool $has_post = true;

	/**
	 * Answers the oEmbed requests, and renders each post when it is saved.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->requests = 0;
		$this->has_post = true;

		// The tests fire `shutdown`, and this callback closes PHPUnit's output buffers.
		remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

		add_filter(
			'pre_http_request',
			function ( $response, array $args, string $url ) {
				++$this->requests;

				$works = str_contains( $url, 'ipsum' );

				return [
					'headers'  => [],
					'cookies'  => [],
					'filename' => null,
					'response' => [
						'code'    => $works ? 200 : 403,
						'message' => '',
					],
					'body'     => $works ? '{"version":"1.0","type":"video","html":"<iframe src=\"https://www.youtube.com/embed/ipsum\"></iframe>","width":500,"height":281}' : '',
				];
			},
			10,
			3
		);

		add_action( 'save_post', fn( int $id ) => $this->render( $id ) );
	}

	/**
	 * `convert` names the post and the URL of a failed embed, saves no
	 * failure, and keeps the HTML of an embed that works.
	 *
	 * @return void
	 */
	public function test_convert_reports_failed_embeds(): void {
		$failed = $this->insert_post( $this->video( self::FAILS ) );
		$works  = $this->insert_post( $this->video( self::WORKS ) );

		$this->convert( [ $failed, $works ] );

		$warnings = $this->embed_warnings();

		$this->assertContains( "Post {$failed}: the embed request failed for " . self::FAILS, $warnings );
		$this->assertCount( 2, $warnings );
		$this->assertStringStartsWith( 'Failed embeds: 1.', $warnings[1] );
		$this->assertSame( [], $this->cache( $failed ) );
		$this->assertCount( 1, $this->cache( $works ) );
		$this->assertStringContainsString( '<iframe', $this->cache( $works )[0] );

		// The next page view requests the failed embed again.
		$requests = $this->requests;
		$this->render( $failed );
		$this->assertGreaterThan( $requests, $this->requests );
	}

	/**
	 * A failure that the post had before the conversion stays, and other
	 * post meta saves.
	 *
	 * @return void
	 */
	public function test_convert_keeps_earlier_values(): void {
		$id = $this->insert_post( $this->video( self::WORKS ) );

		update_post_meta( $id, '_oembed_lorem', '{{unknown}}' );

		$this->convert( [ $id ] );
		update_post_meta( $id, 'lorem', '{{unknown}}' );

		$this->assertContains( '{{unknown}}', $this->cache( $id ) );
		$this->assertSame( '{{unknown}}', get_post_meta( $id, 'lorem', true ) );
		$this->assertSame( [], $this->embed_warnings() );
	}

	/**
	 * `fixes` reports the failed embeds of the posts that a fix saves.
	 *
	 * @return void
	 */
	public function test_fixes_report_failed_embeds(): void {
		$id = $this->insert_post( '<!-- wp:paragraph --><p>Lorem</p><!-- /wp:paragraph -->' );

		add_action(
			Cutover::FIXES_HOOK,
			fn( bool $dry_run, Fixes $fixes ) => $fixes->update( $id, "\n" . self::FAILS . "\n", 'add a video' ),
			10,
			2
		);

		$this->command( 'fixes' );

		$this->assertContains( "Post {$id}: the embed request failed for " . self::FAILS, $this->embed_warnings() );
		$this->assertSame( [], $this->cache( $id ) );
	}

	/**
	 * A fix that stops the run keeps the report of the posts saved before it.
	 *
	 * @return void
	 */
	public function test_fixes_report_failed_embeds_when_a_fix_stops_the_run(): void {
		$id = $this->insert_post( '<!-- wp:paragraph --><p>Lorem</p><!-- /wp:paragraph -->' );

		add_action(
			Cutover::FIXES_HOOK,
			function ( bool $dry_run, Fixes $fixes ) use ( $id ): void {
				$fixes->update( $id, "\n" . self::FAILS . "\n", 'add a video' );
				\WP_CLI::error( 'Lorem ipsum.' );
			},
			10,
			2
		);

		try {
			$this->command( 'fixes' );
			$this->fail( 'The command did not stop.' );
		} catch ( \WP_CLI_Error $error ) {
			$this->assertSame( 'Lorem ipsum.', $error->getMessage() );
		}

		$this->assertContains( "Post {$id}: the embed request failed for " . self::FAILS, $this->embed_warnings() );
	}

	/**
	 * A fix that throws keeps the report too, printed once and before the
	 * error reaches core's fatal error handler.
	 *
	 * @return void
	 */
	public function test_fixes_report_failed_embeds_when_a_fix_throws(): void {
		$id = $this->insert_post( '<!-- wp:paragraph --><p>Lorem</p><!-- /wp:paragraph -->' );

		add_action(
			Cutover::FIXES_HOOK,
			function ( bool $dry_run, Fixes $fixes ) use ( $id ): void {
				$fixes->update( $id, "\n" . self::FAILS . "\n", 'add a video' );
				$fixes->update( PHP_INT_MAX, 'Lorem ipsum.', 'missing post' );
			},
			10,
			2
		);

		try {
			$this->command( 'fixes' );
			$this->fail( 'The command did not throw.' );
		} catch ( \RuntimeException $error ) {
			$this->assertSame( 'Post ' . PHP_INT_MAX . ' does not exist.', $error->getMessage() );
		}

		$line = "Post {$id}: the embed request failed for " . self::FAILS;

		$this->assertContains( $line, $this->messages( 'warning' ) );
		$this->assertCount( 1, array_keys( $this->embed_warnings(), $line, true ) );
	}

	/**
	 * An embed that fails when a plugin renders on `shutdown` is reported.
	 *
	 * @return void
	 */
	public function test_convert_reports_embeds_that_fail_on_shutdown(): void {
		remove_all_actions( 'save_post' );

		$id = $this->insert_post( $this->video( self::FAILS ) );

		add_action( 'shutdown', fn() => $this->render( $id ) );

		$this->convert( [ $id ] );

		$this->assertContains( "Post {$id}: the embed request failed for " . self::FAILS, $this->embed_warnings() );
		$this->assertSame( [], $this->cache( $id ) );
	}

	/**
	 * An embed that fails without a current post is reported, and core saves
	 * no `oembed_cache` post for it. The post of an embed that works saves.
	 *
	 * @return void
	 */
	public function test_convert_reports_failed_embeds_without_a_current_post(): void {
		$this->has_post = false;

		$ids = [ $this->insert_post( $this->video( self::FAILS ) ), $this->insert_post( $this->video( self::WORKS ) ) ];

		$this->convert( $ids );

		$warnings = $this->embed_warnings();
		$cached   = get_posts(
			[
				'post_type'   => 'oembed_cache',
				'post_status' => 'any',
				'numberposts' => -1,
			]
		);

		$this->assertCount( 2, $warnings );
		$this->assertSame( 'Unknown post: the embed request failed for ' . self::FAILS, $warnings[0] );
		$this->assertCount( 1, $cached );
		$this->assertStringContainsString( '<iframe', $cached[0]->post_content );
	}

	/**
	 * A dry run saves nothing and reports no embeds.
	 *
	 * @return void
	 */
	public function test_dry_run_reports_no_embeds(): void {
		$this->convert( [ $this->insert_post( $this->video( self::FAILS ) ) ], [ 'dry-run' => true ] );

		$this->assertSame( [], $this->embed_warnings() );
	}

	/**
	 * Renders a post as its page does.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function render( int $id ): string {
		$GLOBALS['post'] = $this->has_post ? get_post( $id ) : null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Embeds read the global post.

		return (string) apply_filters( 'the_content', get_post( $id )->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
	}

	/**
	 * Returns the values of a post's oEmbed cache, without the times.
	 *
	 * @param int $id Post ID.
	 * @return string[]
	 */
	private function cache( int $id ): array {
		$values = [];

		foreach ( get_post_meta( $id ) as $key => $value ) {
			if ( str_starts_with( $key, '_oembed_' ) && ! str_starts_with( $key, '_oembed_time_' ) ) {
				$values[] = $value[0];
			}
		}

		return $values;
	}

	/**
	 * Ends the process of the last command, and returns its warnings about
	 * embeds.
	 *
	 * @return string[]
	 */
	private function embed_warnings(): array {
		do_action( 'shutdown' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.

		return array_values( array_filter( $this->messages( 'warning' ), fn( string $text ) => 1 === preg_match( '/embed/i', $text ) ) );
	}

	/**
	 * Returns Divi content with a video module.
	 *
	 * @param string $url Video URL.
	 * @return string
	 */
	private function video( string $url ): string {
		return $this->divi_page( '[et_pb_video src="' . $url . '"][/et_pb_video]' );
	}
}
