<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Cutover\Fixes;

/**
 * Tests the round trip through `convert` and `reset` for content that the
 * kses filters change: scripts and iframes.
 */
class ResetTest extends TestCase {

	/**
	 * Divi content with a code module that holds a script and an iframe.
	 */
	const DIVI = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor sit amet.</p>[/et_pb_text][et_pb_code]<script>console.log("Lorem ipsum");</script><iframe src="https://example.com"></iframe>[/et_pb_code][/et_pb_column][/et_pb_row][/et_pb_section]';

	/**
	 * Classic content with an iframe.
	 */
	const CLASSIC = "Lorem ipsum dolor sit amet.\n\n<iframe src=\"https://example.com/embed\" width=\"560\" height=\"315\"></iframe>\n\nConsectetur adipiscing elit.";

	/**
	 * Returns the users that run `reset`: no user, and a user without the
	 * `unfiltered_html` capability.
	 *
	 * @return array[]
	 */
	public static function data_users(): array {
		return [
			'no user'     => [ '' ],
			'author role' => [ 'author' ],
		];
	}

	/**
	 * Divi content converts and restores byte for byte, with the backup
	 * deleted and the modified date kept.
	 *
	 * @dataProvider data_users
	 *
	 * @param string $role Role of the user that runs `reset`, or empty for no user.
	 * @return void
	 */
	public function test_reset_restores_divi_content( string $role ): void {
		$id = $this->insert_post( self::DIVI );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertStringContainsString( '<script>', $this->stored_content( $id ) );
		$this->assertSame( 'off', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );

		$this->set_filtered_user( $role );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assert_reset( $id );
		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
	}

	/**
	 * `reset` restores the original builder meta value.
	 *
	 * @return void
	 */
	public function test_reset_restores_the_original_builder_meta(): void {
		$id = $this->insert_post( self::DIVI );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'custom' );

		$this->convert( [ $id ] );
		$this->assertSame( 'off', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );

		$this->reset_posts( [ $id ] );

		$this->assertSame( 'custom', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::BUILDER_BACKUP_META ) );
	}

	/**
	 * `reset` deletes the builder meta when the post had none.
	 *
	 * @return void
	 */
	public function test_reset_deletes_builder_meta_the_post_did_not_have(): void {
		$id = $this->insert_post( self::DIVI );

		delete_post_meta( $id, Content::DIVI_BUILDER_META );

		$this->convert( [ $id ] );
		$this->assertSame( 'off', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );

		$this->reset_posts( [ $id ] );

		$this->assertFalse( metadata_exists( 'post', $id, Content::DIVI_BUILDER_META ) );
	}

	/**
	 * A post converted before the builder meta was backed up gets `on`.
	 *
	 * @return void
	 */
	public function test_reset_without_a_builder_backup_sets_the_builder_on(): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );
		delete_post_meta( $id, Content::BUILDER_BACKUP_META );

		$this->reset_posts( [ $id ] );

		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
	}

	/**
	 * A post converted before the builder backup existed keeps the `on`
	 * fallback after a forced conversion.
	 *
	 * @return void
	 */
	public function test_forced_reconversion_of_a_legacy_post_keeps_the_on_fallback(): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );
		delete_post_meta( $id, Content::BUILDER_BACKUP_META );
		update_post_meta( $id, Content::DIVI_BUILDER_META, 'off' );

		$this->convert( [ $id ], [ 'force' => true ] );

		$this->assertFalse( metadata_exists( 'post', $id, Content::BUILDER_BACKUP_META ) );

		$this->reset_posts( [ $id ] );

		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
	}

	/**
	 * Classic content converts and restores byte for byte, with the backup
	 * deleted and the modified date kept.
	 *
	 * @dataProvider data_users
	 *
	 * @param string $role Role of the user that runs `reset`, or empty for no user.
	 * @return void
	 */
	public function test_reset_restores_classic_content( string $role ): void {
		$id = $this->insert_post( self::CLASSIC );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'classic' => true ] )[ $id ] );
		$this->assertStringContainsString( '<iframe', $this->stored_content( $id ) );

		$this->set_filtered_user( $role );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( self::CLASSIC, $this->stored_content( $id ) );
		$this->assert_reset( $id );
	}

	/**
	 * A run that stopped after the backup and before the save leaves the
	 * content as it was, and the post converts from it.
	 *
	 * @return void
	 */
	public function test_interrupted_run_before_the_save_converts_the_original(): void {
		$id = $this->interrupt_run( self::DIVI, self::DIVI );

		$this->assertSame( self::DIVI, Content::source( get_post( $id ) ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assert_original( $id, self::DIVI );
	}

	/**
	 * Data for the edits made after an interrupted run.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<string, bool>}>
	 */
	public static function data_edits(): array {
		return [
			'Divi'    => [ self::DIVI, '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Edited later.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]', [] ],
			'classic' => [ '<p>Lorem ipsum.</p>', '<p>Edited later.</p>', [ 'classic' => true ] ],
		];
	}

	/**
	 * A post edited after an interrupted run converts from the edit, and reset
	 * gives the edit back.
	 *
	 * @dataProvider data_edits
	 *
	 * @param string              $original Content that the run backed up.
	 * @param string              $edited   Content of the post now.
	 * @param array<string, bool> $flags    Options of `convert`.
	 * @return void
	 */
	public function test_edit_after_an_interrupted_run_is_the_original( string $original, string $edited, array $flags ): void {
		$id = $this->interrupt_run( $original, $edited );

		$this->assertSame( $edited, Content::source( get_post( $id ) ) );
		$this->assertSame( 'converted', $this->convert( [ $id ], $flags )[ $id ] );
		$this->assertStringContainsString( 'Edited later.', $this->stored_content( $id ) );
		$this->assert_original( $id, $edited );
	}

	/**
	 * A reset straight after an interrupted run keeps a later edit.
	 *
	 * @return void
	 */
	public function test_reset_keeps_an_edit_made_after_an_interrupted_run(): void {
		$edited = str_replace( 'Lorem', 'Edited', self::DIVI );
		$id     = $this->interrupt_run( self::DIVI, $edited );

		$this->assert_original( $id, $edited );
	}

	/**
	 * Data for content that keeps the backup as the original.
	 *
	 * @return array<string, array{0: string, 1?: string}>
	 */
	public static function data_kept_backups(): array {
		return [
			'saved blocks'        => [ '<!-- wp:paragraph --><p>Converted.</p><!-- /wp:paragraph -->' ],
			'blocks and Divi'     => [ '<!-- wp:paragraph --><p>Added.</p><!-- /wp:paragraph -->' . self::DIVI ],
			'empty content'       => [ '' ],
			'product description' => [ '<p>Restored description.</p>', 'product' ],
		];
	}

	/**
	 * A backup stays the original when the content can be what the
	 * conversion saved.
	 *
	 * @dataProvider data_kept_backups
	 *
	 * @param string $content   Content of the post now.
	 * @param string $post_type Post type.
	 * @return void
	 */
	public function test_interrupted_run_keeps_the_backup( string $content, string $post_type = 'post' ): void {
		$id = $this->interrupt_run( self::DIVI, $content, $post_type );

		$this->assertSame( self::DIVI, Content::source( get_post( $id ) ) );
		$this->assertTrue( Content::backup( get_post( $id ) ) );
		$this->assert_original( $id, self::DIVI );
	}

	/**
	 * A restore that saves other content than the backup keeps the backup as
	 * the original, also for a post without a conversion mark.
	 *
	 * @return void
	 */
	public function test_failed_restore_without_a_mark_keeps_the_backup(): void {
		$id = $this->interrupt_run( self::DIVI, '<!-- wp:paragraph --><p>Converted.</p><!-- /wp:paragraph -->' );

		add_filter( 'content_save_pre', fn( string $content ) => $content . ' changed' );

		$this->assertWPError( Content::restore( get_post( $id ) ) );
		$this->assertSame( self::DIVI, Content::source( get_post( $id ) ) );
	}

	/**
	 * Creates a post with a backup and no conversion mark.
	 *
	 * @param string $original  Backed up content.
	 * @param string $current   Content of the post now.
	 * @param string $post_type Post type.
	 * @return int Post ID.
	 */
	private function interrupt_run( string $original, string $current, string $post_type = 'post' ): int {
		$id = $this->insert_post( $original, 0, $post_type );

		$this->assertTrue( Content::backup( get_post( $id ) ) );
		$this->set_post_fields( $id, [ 'post_content' => $current ] );

		return $id;
	}

	/**
	 * Asserts that reset gives a post the expected content back.
	 *
	 * @param int    $id      Post ID.
	 * @param string $content Original content.
	 * @return void
	 */
	private function assert_original( int $id, string $content ): void {
		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( $content, $this->stored_content( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );
	}

	/**
	 * `reset --all` restores every post with a backup.
	 *
	 * @return void
	 */
	public function test_reset_all_restores_divi_and_classic_posts(): void {
		$divi    = $this->insert_post( self::DIVI );
		$classic = $this->insert_post( self::CLASSIC );

		$this->convert( [ $divi ] );
		$this->convert( [ $classic ], [ 'classic' => true ] );

		$this->assertSame( 'Restored 2 of 2 posts.', $this->reset_posts( [], [ 'all' => true ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $divi ) );
		$this->assertSame( self::CLASSIC, $this->stored_content( $classic ) );
	}

	/**
	 * A post edited after its conversion is skipped and keeps the edits;
	 * `--force` restores the original content.
	 *
	 * @return void
	 */
	public function test_reset_skips_edited_post_unless_forced(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => wp_slash( $this->stored_content( $id ) . "\n\n<!-- wp:paragraph -->\n<p>Edited lorem ipsum.</p>\n<!-- /wp:paragraph -->" ),
			]
		);

		$edited = $this->stored_content( $id );

		$this->assertSame( 'Restored 0 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertContains( sprintf( 'Post %d: skipped: edited after conversion', $id ), $this->messages( 'warning' ) );
		$this->assertNull( $this->halted );
		$this->assertSame( $edited, $this->stored_content( $id ) );
		$this->assertTrue( $this->has_backup( $id ) );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ], [ 'force' => true ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );
	}

	/**
	 * `reset` restores a post that the site fixes of the cutover changed, and
	 * `convert` still skips it. An edit before or after a fix keeps the post.
	 *
	 * @return void
	 */
	public function test_reset_restores_a_post_that_the_fixes_changed(): void {
		$fix  = function ( int $id, string $from, string $to ): void {
			$fixes = new Fixes( false );
			$fixes->update( $id, str_replace( $from, $to, $this->stored_content( $id ) ), 'lorem' );
		};
		$edit = function ( int $id ): void {
			wp_update_post(
				[
					'ID'           => $id,
					'post_content' => wp_slash( $this->stored_content( $id ) . '<!-- wp:paragraph --><p>Edited.</p><!-- /wp:paragraph -->' ),
				]
			);
		};

		[ $fixed, $edited_first, $edited_last ] = [ $this->insert_post( self::DIVI ), $this->insert_post( self::DIVI ), $this->insert_post( self::DIVI ) ];

		$this->convert( [ $fixed, $edited_first, $edited_last ] );

		$edit( $edited_first );

		foreach ( [ $fixed, $edited_first, $edited_last ] as $id ) {
			$fix( $id, 'Lorem ipsum dolor', 'Dolor' );
			$fix( $id, 'Dolor sit', 'Sit' );
			$this->assertStringContainsString( 'Sit amet.', $this->stored_content( $id ) );
		}

		$edit( $edited_last );

		$this->assertSame( 'skipped: edited after conversion', $this->convert( [ $fixed ] )[ $fixed ] );
		$this->assertSame( 'Restored 1 of 3 posts.', $this->reset_posts( [ $fixed, $edited_first, $edited_last ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $fixed ) );
		$this->assert_reset( $fixed );
		$this->assertFalse( metadata_exists( 'post', $fixed, Content::FIX_HASH_META ) );
		$this->assertTrue( $this->has_backup( $edited_first ) );
		$this->assertTrue( $this->has_backup( $edited_last ) );
	}

	/**
	 * Content with character references that core rewrites on save, such as
	 * `&#146;` and `&#129;`, restores byte for byte. The rewrite filter is
	 * back at its priority after the reset.
	 *
	 * @return void
	 */
	public function test_reset_restores_character_references_that_core_rewrites(): void {
		$divi = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem&#146;s ipsum&#129; dolor.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
		$id   = $this->insert_post( $divi );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertFalse( Content::is_edited( get_post( $id ) ) );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertNull( $this->halted );
		$this->assertSame( $divi, $this->stored_content( $id ) );
		$this->assert_reset( $id );
		$this->assertSame( 10, has_filter( 'content_save_pre', 'convert_invalid_entities' ) );
	}

	/**
	 * Returns the values that WP-CLI gives a flag that is off: `--no-<flag>`
	 * gives false, and `--<flag>=0` gives the string `0`.
	 *
	 * @return array[]
	 */
	public static function data_off_flags(): array {
		return [
			'negated flag' => [ false ],
			'zero value'   => [ '0' ],
		];
	}

	/**
	 * With the `--all` flag off and no post IDs, the command stops with an
	 * error and restores no post.
	 *
	 * @dataProvider data_off_flags
	 *
	 * @param mixed $value Flag value.
	 * @return void
	 */
	public function test_reset_with_all_off_is_an_error( mixed $value ): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );

		try {
			$this->reset_posts( [], [ 'all' => $value ] );
			$this->fail( 'The command did not stop with an error.' );
		} catch ( \WP_CLI_Error $error ) {
			$this->assertStringStartsWith( 'Pass the IDs of the posts to restore', $error->getMessage() );
		}

		$this->assertTrue( $this->has_backup( $id ) );
	}

	/**
	 * With the `--force` flag off, a post edited after its conversion is
	 * skipped.
	 *
	 * @dataProvider data_off_flags
	 *
	 * @param mixed $value Flag value.
	 * @return void
	 */
	public function test_reset_with_force_off_skips_edited_post( mixed $value ): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => wp_slash( $this->stored_content( $id ) . "\n\n<!-- wp:paragraph -->\n<p>Edited lorem ipsum.</p>\n<!-- /wp:paragraph -->" ),
			]
		);

		$this->assertSame( 'Restored 0 of 1 posts.', $this->reset_posts( [ $id ], [ 'force' => $value ] ) );
		$this->assertTrue( $this->has_backup( $id ) );
	}

	/**
	 * Without post IDs and without `--all`, the command stops with an error.
	 *
	 * @return void
	 */
	public function test_reset_without_ids_or_all_is_an_error(): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );

		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'Pass the IDs of the posts to restore, or --all to restore every post with a backup: wp divi-migration reset <id>... | --all' );

		$this->reset_posts( [] );
	}

	/**
	 * A restore that fails keeps the backup and the converted content, and
	 * the command halts with code 1 after the summary.
	 *
	 * @return void
	 */
	public function test_reset_halts_when_a_restore_fails(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$converted = $this->stored_content( $id );

		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->assertSame( 'Restored 0 of 1 posts.', $this->reset_posts( [ $id ] ) );

		$warnings = $this->messages( 'warning' );

		$this->assertStringStartsWith( sprintf( 'Post %d: failed: ', $id ), $warnings[0] );
		$this->assertSame( 1, $this->halted );
		$this->assertSame( $converted, $this->stored_content( $id ) );
		$this->assertTrue( $this->has_backup( $id ) );
	}

	/**
	 * A post that is not found fails, and the other posts still restore.
	 *
	 * @return void
	 */
	public function test_reset_reports_a_missing_post_and_restores_the_others(): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );

		$this->assertSame( 'Restored 1 of 2 posts.', $this->reset_posts( [ 999999, $id ] ) );
		$this->assertContains( 'Post 999999: failed: not found.', $this->messages( 'warning' ) );
		$this->assertSame( 1, $this->halted );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
	}

	/**
	 * A reset post keeps its status, its dates and its modified date, also for
	 * a scheduled post whose date has passed: no post changes to `publish`
	 * and no publish event appears.
	 *
	 * @return void
	 */
	public function test_reset_keeps_overdue_scheduled_post_scheduled(): void {
		$id = $this->insert_post( self::DIVI );

		$this->set_post_fields(
			$id,
			[
				'post_status'   => 'future',
				'post_date'     => '2019-05-06 07:08:09',
				'post_date_gmt' => '2019-05-06 07:08:09',
			]
		);

		$before = $this->post_state( $id );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$transitions = $this->spy_transitions();

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertSame( 'future', $before['post_status'] );
		$this->assertSame( $before, $this->post_state( $id ) );
		$this->assertNotContains( 'publish', $transitions->getArrayCopy() );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', [ $id ] ) );
	}

	/**
	 * A reset post keeps the timestamp of its publish event.
	 *
	 * @return void
	 */
	public function test_reset_keeps_publish_event_timestamp(): void {
		$id   = $this->insert_post( self::DIVI );
		$time = time() + DAY_IN_SECONDS;

		$this->set_post_fields(
			$id,
			[
				'post_status'   => 'future',
				'post_date'     => gmdate( 'Y-m-d H:i:s', $time ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
			]
		);

		wp_schedule_single_event( $time, 'publish_future_post', [ $id ] );

		$before = $this->post_state( $id );

		$this->convert( [ $id ] );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( $time, wp_next_scheduled( 'publish_future_post', [ $id ] ) );
		$this->assertSame( $before, $this->post_state( $id ) );
	}

	/**
	 * Sets the current user, and checks that the kses filters are on, as core
	 * sets them for a user without `unfiltered_html`.
	 *
	 * @param string $role Role, or empty for no user.
	 * @return void
	 */
	private function set_filtered_user( string $role ): void {
		$user_id = '' === $role ? 0 : self::factory()->user->create( [ 'role' => $role ] );

		wp_set_current_user( $user_id );
		kses_init();

		$this->assertFalse( current_user_can( 'unfiltered_html' ) );
		$this->assertNotFalse( has_filter( 'content_save_pre', 'wp_filter_post_kses' ) );
	}

	/**
	 * Checks that a reset post has no conversion meta and kept its modified
	 * date.
	 *
	 * @param int $id Post ID.
	 * @return void
	 */
	private function assert_reset( int $id ): void {
		$this->assertFalse( $this->has_backup( $id ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::CONVERTED_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::MARKUP_HASH_META ) );
		$this->assertSame( [ self::MODIFIED, self::MODIFIED ], $this->stored_modified( $id ) );
	}
}
