<?php

namespace S3S\WP\DiviMigration\Tests;

use RuntimeException;
use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Rules\Rule;
use WP_CLI;

/**
 * Tests `wp divi-migration convert`: which posts it skips, the backup it
 * keeps, and what a failed save leaves.
 */
class ConvertTest extends TestCase {

	/**
	 * Divi content with a text module.
	 */
	const DIVI = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>Lorem ipsum dolor sit amet.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';

	/**
	 * Divi content with a script in a code module.
	 */
	const SCRIPT_PAGE = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_code]<script>console.log("Lorem ipsum");</script>[/et_pb_code][/et_pb_column][/et_pb_row][/et_pb_section]';

	/**
	 * Classic content: paragraphs separated by blank lines.
	 */
	const CLASSIC = "Lorem ipsum dolor sit amet.\n\nConsectetur <em>adipiscing</em> elit.\n\n<a href=\"https://example.com\">Sed do eiusmod</a>";

	/**
	 * Block markup.
	 */
	const BLOCKS = "<!-- wp:paragraph -->\n<p>Lorem ipsum dolor sit amet.</p>\n<!-- /wp:paragraph -->";

	/**
	 * A post that holds block markup is not Divi content: it is skipped and
	 * keeps its content.
	 *
	 * @return void
	 */
	public function test_convert_skips_block_markup(): void {
		$id = $this->insert_post( self::BLOCKS );

		$statuses = $this->convert( [ $id ] );

		$this->assertSame( 'skipped: not Divi content', $statuses[ $id ] );
		$this->assertSame( self::BLOCKS, $this->stored_content( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );
	}

	/**
	 * With `--classic`, a post that holds block markup is not classic content.
	 *
	 * @return void
	 */
	public function test_convert_classic_skips_block_markup(): void {
		$id = $this->insert_post( self::BLOCKS );

		$statuses = $this->convert( [ $id ], [ 'classic' => true ] );

		$this->assertSame( 'skipped: not classic content', $statuses[ $id ] );
		$this->assertSame( self::BLOCKS, $this->stored_content( $id ) );
	}

	/**
	 * With `--classic`, a `[caption]` shortcode on its own line is not in a
	 * paragraph, as `shortcode_unautop()` takes the paragraph away on
	 * display. The caption box gets no empty paragraphs.
	 *
	 * @return void
	 */
	public function test_convert_classic_caption_gets_no_empty_paragraphs(): void {
		$id = $this->insert_post( "Lorem ipsum.\n\n[caption id=\"attachment_100\" align=\"aligncenter\" width=\"300\"]<img src=\"https://example.com/lorem.jpg\" alt=\"\" width=\"300\" height=\"200\" /> Lorem caption.[/caption]\n\nDolor sit." );

		$statuses = $this->convert( [ $id ], [ 'classic' => true ] );
		$blocks   = array_values( array_filter( parse_blocks( $this->stored_content( $id ) ), fn( array $block ) => null !== $block['blockName'] ) );

		$this->assertSame( 'converted', $statuses[ $id ] );
		$this->assertSame( [ 'core/paragraph', 'core/image', 'core/paragraph' ], array_column( $blocks, 'blockName' ) );
		$this->assertStringContainsString( 'wp-caption', $blocks[1]['attrs']['className'] );
		$this->assertStringNotContainsString( '<p></p>', $this->stored_content( $id ) );
	}

	/**
	 * With `--classic`, a classic post converts and keeps a backup, and
	 * `reset` restores the original content byte for byte.
	 *
	 * @return void
	 */
	public function test_convert_classic_then_reset_restores_original(): void {
		$id = $this->insert_post( self::CLASSIC );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );

		$statuses = $this->convert( [ $id ], [ 'classic' => true ] );
		$stored   = $this->stored_content( $id );

		$this->assertSame( 'converted', $statuses[ $id ] );
		$this->assertTrue( has_blocks( $stored ) );
		$this->assertSame( 3, substr_count( $stored, '<!-- wp:paragraph -->' ) );
		$this->assertStringContainsString( '<p>Lorem ipsum dolor sit amet.</p>', $stored );
		$this->assertStringContainsString( '<em>adipiscing</em>', $stored );
		$this->assertStringContainsString( '<a href="https://example.com">Sed do eiusmod</a>', $stored );
		$this->assertSame( self::CLASSIC, get_post_meta( $id, Content::BACKUP_META, true ) );

		// A classic post never used the builder, so its builder setting stays as it was.
		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );

		$this->reset_posts( [ $id ] );

		$this->assertSame( self::CLASSIC, $this->stored_content( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );
		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
	}

	/**
	 * A second conversion starts from the backup and keeps it: the backup
	 * still holds the Divi content, not the blocks of the first conversion.
	 *
	 * @return void
	 */
	public function test_convert_twice_keeps_original_backup(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$first = $this->stored_content( $id );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( self::DIVI, get_post_meta( $id, Content::BACKUP_META, true ) );
		$this->assertSame( $first, $this->stored_content( $id ) );
	}

	/**
	 * A converted post edited afterwards is skipped and keeps the edits;
	 * `--force` converts it again from the backup.
	 *
	 * @return void
	 */
	public function test_convert_skips_post_edited_after_conversion_unless_forced(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$converted = $this->stored_content( $id );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => wp_slash( $converted . "\n\n<!-- wp:paragraph -->\n<p>Edited lorem ipsum.</p>\n<!-- /wp:paragraph -->" ),
			]
		);

		$edited = $this->stored_content( $id );

		$this->assertNotSame( $converted, $edited );
		$this->assertSame( 'skipped: edited after conversion', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( $edited, $this->stored_content( $id ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'force' => true ] )[ $id ] );
		$this->assertSame( $converted, $this->stored_content( $id ) );
		$this->assertSame( self::DIVI, get_post_meta( $id, Content::BACKUP_META, true ) );
	}

	/**
	 * When `wp_update_post()` fails, the post is not marked as converted and
	 * keeps its content and its Divi Builder setting.
	 *
	 * @return void
	 */
	public function test_failed_save_does_not_mark_post_converted(): void {
		$id = $this->insert_post( self::DIVI );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );
		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$statuses = $this->convert( [ $id ] );

		$this->assertStringStartsWith( 'failed', $statuses[ $id ] );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::CONVERTED_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::MARKUP_HASH_META ) );
		$this->assertSame( 'on', get_post_meta( $id, Content::DIVI_BUILDER_META, true ) );
		$this->assertSame( [ self::MODIFIED, self::MODIFIED ], $this->stored_modified( $id ) );
	}

	/**
	 * A save that returns an error deletes the backup that the run created,
	 * so a later edit of the post is not lost to a later `convert`.
	 *
	 * @return void
	 */
	public function test_failed_save_deletes_the_backup_of_the_run(): void {
		$id = $this->insert_post( self::DIVI );

		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->assertStringStartsWith( 'failed', $this->convert( [ $id ] )[ $id ] );
		$this->assertFalse( metadata_exists( 'post', $id, Content::BACKUP_META ) );
	}

	/**
	 * A save that fails keeps a backup from an earlier conversion, and the
	 * post stays converted.
	 *
	 * @return void
	 */
	public function test_failed_save_keeps_an_earlier_backup(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		add_filter( 'wp_insert_post_empty_content', '__return_true' );

		$this->assertStringStartsWith( 'failed', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( self::DIVI, get_post_meta( $id, Content::BACKUP_META, true ) );
		$this->assertTrue( Content::is_converted( get_post( $id ) ) );
	}

	/**
	 * An error thrown before the content is written fails the post and
	 * deletes the backup that the run created.
	 *
	 * @return void
	 */
	public function test_error_before_the_write_deletes_the_backup_of_the_run(): void {
		$id = $this->insert_post( self::DIVI );

		add_filter(
			'wp_insert_post_data',
			function (): array {
				throw new RuntimeException( 'Lorem error.' );
			}
		);

		$this->assertSame( 'failed: Lorem error.', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::BACKUP_META ) );
		$this->assertFalse( Content::is_converted( get_post( $id ) ) );
	}

	/**
	 * An error thrown after the content is written marks the post as
	 * converted, keeps the backup and notes the error. A later edit is
	 * detected, and `reset` restores the original content.
	 *
	 * @return void
	 */
	public function test_error_after_the_write_marks_the_post_converted(): void {
		$id = $this->insert_post( self::DIVI );

		$throw = function (): void {
			throw new RuntimeException( 'Lorem error.' );
		};

		add_action( 'save_post', $throw );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertStringContainsString( 'Lorem error.', $this->row( $id )['notes'] );

		remove_action( 'save_post', $throw );

		$post = get_post( $id );

		$this->assertStringContainsString( '<!-- wp:', $post->post_content );
		$this->assertSame( self::DIVI, get_post_meta( $id, Content::BACKUP_META, true ) );
		$this->assertTrue( Content::is_converted( $post ) );
		$this->assertFalse( Content::is_edited( $post ) );
		$this->assertSame( [ self::MODIFIED, self::MODIFIED ], $this->stored_modified( $id ) );

		$this->assertSame( 'Restored 1 of 1 posts.', $this->reset_posts( [ $id ] ) );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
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
	 * Flags that are off do not turn on a dry run, classic content or a
	 * forced conversion.
	 *
	 * @dataProvider data_off_flags
	 *
	 * @param mixed $value Flag value.
	 * @return void
	 */
	public function test_convert_flags_that_are_off_do_not_apply( mixed $value ): void {
		$id = $this->insert_post( self::DIVI );

		$flags = [
			'dry-run' => $value,
			'classic' => $value,
			'force'   => $value,
		];

		$this->assertSame( 'converted', $this->convert( [ $id ], $flags )[ $id ] );
		$this->assertTrue( Content::is_converted( get_post( $id ) ) );

		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => wp_slash( $this->stored_content( $id ) . "\n\n<!-- wp:paragraph -->\n<p>Edited lorem ipsum.</p>\n<!-- /wp:paragraph -->" ),
			]
		);

		$this->assertSame( 'skipped: edited after conversion', $this->convert( [ $id ], $flags )[ $id ] );
	}

	/**
	 * With the `--include-classic-editor-types` flag off, a post type without
	 * the block editor is skipped.
	 *
	 * @dataProvider data_off_flags
	 *
	 * @param mixed $value Flag value.
	 * @return void
	 */
	public function test_include_classic_editor_types_off_skips_the_post_type( mixed $value ): void {
		register_post_type(
			'lorem_item',
			[
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => [ 'title', 'editor' ],
			]
		);

		$id = $this->insert_post( self::DIVI, 0, 'lorem_item' );

		add_filter( 'use_block_editor_for_post_type', fn( bool $block_editor, string $type ) => 'lorem_item' === $type ? false : $block_editor, 10, 2 );

		$statuses = $this->convert(
			[ $id ],
			[
				'post_type'                    => 'lorem_item',
				'include-classic-editor-types' => $value,
			]
		);

		$this->assertSame( 'skipped: no block editor', $statuses[ $id ] );
	}

	/**
	 * Returns the statuses a post can have before it converts.
	 *
	 * @return array[]
	 */
	public static function data_statuses(): array {
		return [
			'publish' => [ 'publish' ],
			'draft'   => [ 'draft' ],
			'private' => [ 'private' ],
			'pending' => [ 'pending' ],
		];
	}

	/**
	 * A converted post keeps its status, its dates and its modified date.
	 *
	 * @dataProvider data_statuses
	 *
	 * @param string $status Post status.
	 * @return void
	 */
	public function test_convert_keeps_status_dates_and_modified_date( string $status ): void {
		$id = $this->insert_post( self::DIVI );

		$this->set_post_fields(
			$id,
			[
				'post_status'   => $status,
				'post_date'     => '2019-05-06 07:08:09',
				'post_date_gmt' => '2019-05-06 07:08:09',
			]
		);

		$before = $this->post_state( $id );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( $before, $this->post_state( $id ) );
		$this->assertSame( $status, $before['post_status'] );
		$this->assertSame( self::MODIFIED, $before['post_modified'] );
	}

	/**
	 * A scheduled post whose date has passed stays scheduled: its status and
	 * dates stay, no post changes to `publish`, and no publish event appears.
	 *
	 * @return void
	 */
	public function test_convert_keeps_overdue_scheduled_post_scheduled(): void {
		$id = $this->insert_post( self::DIVI );

		$this->set_post_fields(
			$id,
			[
				'post_status'   => 'future',
				'post_date'     => '2019-05-06 07:08:09',
				'post_date_gmt' => '2019-05-06 07:08:09',
			]
		);

		$before      = $this->post_state( $id );
		$transitions = $this->spy_transitions();

		$this->assertFalse( wp_next_scheduled( 'publish_future_post', [ $id ] ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$this->assertSame( 'future', $before['post_status'] );
		$this->assertSame( $before, $this->post_state( $id ) );
		$this->assertNotContains( 'publish', $transitions->getArrayCopy() );
		$this->assertFalse( wp_next_scheduled( 'publish_future_post', [ $id ] ) );
		$this->assertTrue( has_blocks( $this->stored_content( $id ) ) );
	}

	/**
	 * A scheduled post keeps the timestamp of its publish event.
	 *
	 * @return void
	 */
	public function test_convert_keeps_publish_event_timestamp(): void {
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

		$this->assertSame( $time, wp_next_scheduled( 'publish_future_post', [ $id ] ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( $time, wp_next_scheduled( 'publish_future_post', [ $id ] ) );
		$this->assertSame( $before, $this->post_state( $id ) );
	}

	/**
	 * With `--dry-run`, no backup, meta, content or date changes.
	 *
	 * @return void
	 */
	public function test_convert_dry_run_changes_nothing(): void {
		$id     = $this->insert_post( self::DIVI );
		$before = $this->post_state( $id );

		$statuses = $this->convert( [ $id ], [ 'dry-run' => true ] );

		$this->assertSame( 'converted', $statuses[ $id ] );
		$this->assertSame( [ 'Would convert 1 posts, skipped 0, failed 0.' ], $this->messages( 'success' ) );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertSame( $before, $this->post_state( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::CONVERTED_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::MARKUP_HASH_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::DIVI_BUILDER_META ) );
	}

	/**
	 * Returns the blocks a rule can name that the converter cannot write: a
	 * block type that is not registered, and a static block type without a save.
	 *
	 * @return array[]
	 */
	public static function data_missing_blocks(): array {
		return [
			'not registered'      => [ 'example/not-registered', false ],
			'static without save' => [ 'example/without-save', true ],
		];
	}

	/**
	 * A post that needs a missing block is skipped and keeps its content.
	 * With `--force`, the post saves, and a block type that is not registered
	 * becomes a hidden placeholder.
	 *
	 * @dataProvider data_missing_blocks
	 *
	 * @param string $block      Block name.
	 * @param bool   $registered Whether to register the block type.
	 * @return void
	 */
	public function test_convert_skips_post_with_missing_block_unless_forced( string $block, bool $registered ): void {
		if ( $registered ) {
			register_block_type( $block, [ 'attributes' => [] ] );
		}

		try {
			$this->add_rules( [ 'et_pb_code' => $this->rule( fn() => [ [ 'name' => $block ] ] ) ] );

			$source = $this->divi_page( '[et_pb_code]<p>Lorem ipsum</p>[/et_pb_code]' );
			$id     = $this->insert_post( $source );
			$before = $this->post_state( $id );

			$this->assertSame( 'skipped', $this->convert( [ $id ] )[ $id ] );
			$this->assertSame( $block, $this->row( $id )['missing'] );
			$this->assertSame( $source, $this->stored_content( $id ) );
			$this->assertSame( $before, $this->post_state( $id ) );
			$this->assertFalse( $this->has_backup( $id ) );

			$this->assertSame( 'converted', $this->convert( [ $id ], [ 'force' => true ] )[ $id ] );
			$this->assertSame( $block, $this->row( $id )['missing'] );
			$this->assertSame( $source, get_post_meta( $id, Content::BACKUP_META, true ) );

			$stored = $this->stored_content( $id );

			if ( $registered ) {
				$this->assertStringContainsString( '<!-- wp:' . $block . ' ', $stored );
			} else {
				$this->assertStringContainsString( '<!-- wp:html -->', $stored );
				$this->assertStringContainsString( 'hidden', $stored );
				$this->assertStringContainsString( 'data-divi-module-block="' . $block . '"', $stored );
			}
		} finally {
			if ( $registered ) {
				unregister_block_type( $block );
			}
		}
	}

	/**
	 * A post whose conversion is empty is skipped. With `--force`, it saves
	 * the empty content and keeps the original in the backup.
	 *
	 * @return void
	 */
	public function test_convert_skips_empty_result_unless_forced(): void {
		$this->add_rules( [ 'et_pb_section' => $this->rule( fn() => [] ) ] );

		$id = $this->insert_post( self::DIVI );

		$this->assertSame( 'skipped: empty result', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( self::DIVI, $this->stored_content( $id ) );
		$this->assertFalse( $this->has_backup( $id ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'force' => true ] )[ $id ] );
		$this->assertSame( '', $this->stored_content( $id ) );
		$this->assertSame( self::DIVI, get_post_meta( $id, Content::BACKUP_META, true ) );
	}

	/**
	 * A post ID whose post type or status is not selected is skipped.
	 *
	 * @return void
	 */
	public function test_convert_skips_explicit_id_that_is_not_selected(): void {
		$page = $this->insert_post( self::DIVI, 0, 'page' );
		$post = $this->insert_post( self::DIVI );

		$this->set_post_fields( $post, [ 'post_status' => 'draft' ] );

		$by_type = $this->convert( [ $page ], [ 'post_type' => 'post' ] );

		$this->assertSame( 'skipped: post type or status not selected', $by_type[ $page ] );
		$this->assertSame( self::DIVI, $this->stored_content( $page ) );
		$this->assertFalse( $this->has_backup( $page ) );

		$by_status = $this->convert( [ $post ], [ 'status' => 'publish' ] );

		$this->assertSame( 'skipped: post type or status not selected', $by_status[ $post ] );
		$this->assertSame( self::DIVI, $this->stored_content( $post ) );
	}

	/**
	 * A revision is always skipped, even when its type and status are listed.
	 *
	 * @return void
	 */
	public function test_convert_skips_revision(): void {
		$id       = $this->insert_post( self::DIVI );
		$revision = _wp_put_post_revision( get_post( $id ) );

		$this->assertIsInt( $revision );
		$this->assertSame( 'revision', get_post_type( $revision ) );
		$this->assertTrue( Content::is_divi( get_post_field( 'post_content', $revision, 'raw' ) ) );

		$statuses = $this->convert(
			[ $revision ],
			[
				'post_type' => 'post,revision',
				'status'    => 'publish,inherit',
			]
		);

		$this->assertSame( 'skipped: post type or status not selected', $statuses[ $revision ] );
		$this->assertSame( self::DIVI, $this->stored_content( $revision ) );
		$this->assertFalse( $this->has_backup( $revision ) );
	}

	/**
	 * A rule that throws fails that post only: the post keeps its content,
	 * the next post converts, and the command halts with code 1 at the end.
	 *
	 * @return void
	 */
	public function test_convert_failed_rule_fails_one_post_and_halts_at_the_end(): void {
		$this->add_rules(
			[
				'et_pb_text' => $this->rule(
					function () {
						throw new \RuntimeException( 'Lorem rule error' );
					}
				),
			]
		);

		$failing = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Lorem ipsum</p>[/et_pb_text]' ) );
		$working = $this->insert_post( $this->divi_page( '[et_pb_code]<p>Dolor sit amet</p>[/et_pb_code]' ) );

		$statuses = $this->convert( [ $failing, $working ] );

		$this->assertSame( 'failed: Lorem rule error', $statuses[ $failing ] );
		$this->assertSame( 'converted', $statuses[ $working ] );
		$this->assertFalse( $this->has_backup( $failing ) );
		$this->assertStringNotContainsString( '[et_pb_text]', $this->stored_content( $working ) );
		$this->assertTrue( has_blocks( $this->stored_content( $working ) ) );
		$this->assertContains( 'Converted 1 posts, skipped 0, failed 1.', $this->messages( 'warning' ) );
		$this->assertSame( 1, $this->halted );
	}

	/**
	 * A command without a failure does not halt.
	 *
	 * @return void
	 */
	public function test_convert_without_failure_does_not_halt(): void {
		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ] );

		$this->assertNull( $this->halted );
		$this->assertSame( [ 'Converted 1 posts, skipped 0, failed 0.' ], $this->messages( 'success' ) );
	}

	/**
	 * The notes of a `convert` row list each report outcome that is not
	 * routine, with its count when the outcome occurs more than once.
	 *
	 * @return void
	 */
	public function test_convert_notes_list_report_outcomes(): void {
		$list    = '[et_pb_text text_orientation="center"]<p>Lorem</p><ul><li>Ipsum</li></ul>[/et_pb_text]';
		$dynamic = '@ET-DC@' . base64_encode( (string) wp_json_encode( [ 'content' => 'post_title' ] ) ) . '@'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$id      = $this->insert_post( $this->divi_page( $list . $list . '[et_pb_text text_orientation="justified" text_font="' . $dynamic . '"]<p>Dolor</p>[/et_pb_text]' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'dry-run' => true ] )[ $id ] );

		$notes = explode( '; ', (string) $this->row( $id )['notes'] );

		$this->assertContains( 'et_pb_text not converted: list text alignment (2)', $notes );
		$this->assertContains( 'et_pb_text justified text set to left', $notes );
		$this->assertContains( 'et_pb_text unresolved dynamic content: post_title', $notes );

		foreach ( $notes as $note ) {
			$this->assertDoesNotMatchRegularExpression( '/ (converted|fallback)( \(\d+\))?$/', $note );
		}
	}

	/**
	 * With `--format=json` or `--format=csv`, a run without skipped or failed
	 * posts prints no success message, so the output stays machine-readable.
	 * The table format prints it.
	 *
	 * @return void
	 */
	public function test_convert_prints_success_only_for_the_table_format(): void {
		foreach ( [ 'json', 'csv' ] as $format ) {
			$id = $this->insert_post( self::DIVI );

			$this->convert(
				[ $id ],
				[
					'dry-run' => true,
					'format'  => $format,
				]
			);

			$this->assertSame( [], $this->messages( 'success' ), $format );
			$this->assertNotContains( 'Would convert 1 posts, skipped 0, failed 0.', $this->messages( 'warning' ), $format );
			$this->assertCount( 1, WP_CLI::$rows, $format );
		}

		$id = $this->insert_post( self::DIVI );

		$this->convert( [ $id ], [ 'dry-run' => true ] );

		$this->assertSame( [ 'Would convert 1 posts, skipped 0, failed 0.' ], $this->messages( 'success' ) );
	}

	/**
	 * With `--format=json`, a run with skipped posts still warns: WP-CLI
	 * writes warnings to STDERR.
	 *
	 * @return void
	 */
	public function test_convert_json_warns_about_skipped_posts(): void {
		$id = $this->insert_post( self::BLOCKS );

		$this->convert( [ $id ], [ 'format' => 'json' ] );

		$this->assertSame( [], $this->messages( 'success' ) );
		$this->assertContains( 'Converted 0 posts, skipped 1, failed 0.', $this->messages( 'warning' ) );
	}

	/**
	 * For an author without `unfiltered_html`, the content saves filtered and
	 * the row notes it; the title and the excerpt stay byte for byte.
	 *
	 * @return void
	 */
	public function test_convert_filters_content_for_author_without_unfiltered_html(): void {
		$author  = self::factory()->user->create( [ 'role' => 'author' ] );
		$id      = $this->insert_post( self::SCRIPT_PAGE, $author );
		$title   = 'Lorem <b onclick="x()">ipsum</b> & dolor';
		$excerpt = '<script>console.log("Lorem");</script> Sit amet';

		$this->set_post_fields(
			$id,
			[
				'post_title'   => $title,
				'post_excerpt' => $excerpt,
			]
		);

		$this->assertFalse( user_can( $author, 'unfiltered_html' ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$this->assertStringNotContainsString( '<script>', $this->stored_content( $id ) );
		$this->assertStringContainsString( 'filtered on save', $this->row( $id )['notes'] );
		$this->assertSame( $title, get_post_field( 'post_title', $id, 'raw' ) );
		$this->assertSame( $excerpt, get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertSame( self::SCRIPT_PAGE, get_post_meta( $id, Content::BACKUP_META, true ) );
	}

	/**
	 * For an author with `unfiltered_html`, the content keeps its script and
	 * the row has no filter note.
	 *
	 * @return void
	 */
	public function test_convert_keeps_script_for_admin_author(): void {
		$author = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$id     = $this->insert_post( self::SCRIPT_PAGE, $author );

		$this->assertTrue( user_can( $author, 'unfiltered_html' ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$this->assertStringContainsString( '<script>console.log("Lorem ipsum");</script>', $this->stored_content( $id ) );
		$this->assertStringNotContainsString( 'filtered on save', $this->row( $id )['notes'] );
	}

	/**
	 * A converted post with no stored markup hash counts as not edited, so
	 * `convert` converts it instead of skipping it.
	 *
	 * @return void
	 */
	public function test_is_edited_is_false_when_no_hash_is_stored(): void {
		$id = $this->insert_post( self::DIVI );

		$this->assertFalse( Content::is_edited( get_post( $id ) ) );

		update_post_meta( $id, Content::CONVERTED_META, gmdate( 'c' ) );
		clean_post_cache( $id );

		$this->assertTrue( Content::is_converted( get_post( $id ) ) );
		$this->assertFalse( metadata_exists( 'post', $id, Content::MARKUP_HASH_META ) );
		$this->assertFalse( Content::is_edited( get_post( $id ) ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		update_post_meta( $id, Content::MARKUP_HASH_META, '' );
		clean_post_cache( $id );

		$this->assertFalse( Content::is_edited( get_post( $id ) ) );
	}

	/**
	 * A product built only from WooCommerce modules gets its old description
	 * back as classic content. `preview` and `markup` show the content that
	 * `convert` saves.
	 *
	 * @return void
	 */
	public function test_product_layout_keeps_description_as_classic_content(): void {
		$description = "Lorem ipsum dolor sit amet.\r\n\r\n• Consectetur\r\n• Adipiscing elit";
		$id          = $this->insert_post( $this->divi_page( '[et_pb_wc_title][/et_pb_wc_title][et_pb_wc_description][/et_pb_wc_description]' ), 0, 'product' );

		update_post_meta( $id, '_et_pb_old_content', $description );

		$this->command( 'preview', [ (string) $id ] );

		$preview = json_decode( $this->messages( 'line' )[0], true );

		$this->assertSame( [ [ 'classic' => $description ] ], $preview['specs'] );

		$this->command( 'markup', [ (string) $id ] );

		$this->assertSame( [ $description ], $this->messages( 'line' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'post_type' => 'product' ] )[ $id ] );
		$this->assertSame( $description, $this->stored_content( $id ) );
		$this->assertSame( [], $this->block_editor_warnings() );
	}

	/**
	 * Without IDs and options, a product with builder content is skipped when
	 * WooCommerce takes products off the block editor, in a dry run too. A
	 * warning names the post type and its count. A product built only from
	 * WooCommerce modules still gets its description back.
	 * `--include-classic-editor-types` converts the product.
	 *
	 * @return void
	 */
	public function test_default_run_skips_products_without_the_block_editor(): void {
		$this->register_classic_products();

		$description = 'Lorem ipsum dolor sit amet.';
		$page        = $this->insert_post( self::DIVI, 0, 'page' );
		$product     = $this->insert_post( self::DIVI, 0, 'product' );
		$layout      = $this->insert_post( $this->divi_page( '[et_pb_wc_title][/et_pb_wc_title][et_pb_wc_description][/et_pb_wc_description]' ), 0, 'product' );

		update_post_meta( $layout, '_et_pb_old_content', $description );

		$this->assertFalse( use_block_editor_for_post_type( 'product' ) );

		$statuses = $this->convert( [], [ 'dry-run' => true ] );

		$this->assertSame( 'converted', $statuses[ $page ] );
		$this->assertSame( 'skipped: no block editor', $statuses[ $product ] );
		$this->assertSame( 'converted', $statuses[ $layout ] );
		$this->assertSame( [ self::warning( 'product (1)' ) ], $this->block_editor_warnings() );

		$statuses = $this->convert( [] );

		$this->assertSame( 'converted', $statuses[ $page ] );
		$this->assertSame( 'skipped: no block editor', $statuses[ $product ] );
		$this->assertSame( 'converted', $statuses[ $layout ] );
		$this->assertSame( self::DIVI, $this->stored_content( $product ) );
		$this->assertSame( $description, $this->stored_content( $layout ) );
		$this->assertSame( [ self::warning( 'product (1)' ) ], $this->block_editor_warnings() );

		$this->assertSame( 'converted', $this->convert( [ $product ], [ 'include-classic-editor-types' => true ] )[ $product ] );
		$this->assertStringContainsString( '<!-- wp:', $this->stored_content( $product ) );
		$this->assertSame( [], $this->block_editor_warnings() );
	}

	/**
	 * A post type that a `use_block_editor_for_post_type` filter takes off
	 * the block editor is skipped in the Divi pass and in the classic pass.
	 * `--include-classic-editor-types` converts it in the classic pass. The
	 * post type converts when the block editor edits it.
	 *
	 * @return void
	 */
	public function test_post_type_without_the_block_editor_is_skipped(): void {
		register_post_type(
			'lorem_item',
			[
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => [ 'title', 'editor' ],
			]
		);

		$divi    = $this->insert_post( self::DIVI, 0, 'lorem_item' );
		$classic = $this->insert_post( self::CLASSIC, 0, 'lorem_item' );
		$filter  = fn( bool $block_editor, string $type ) => 'lorem_item' === $type ? false : $block_editor;
		$flags   = [
			'classic'   => true,
			'post_type' => 'lorem_item',
		];

		add_filter( 'use_block_editor_for_post_type', $filter, 10, 2 );

		$this->assertSame( 'skipped: no block editor', $this->convert( [ $divi ], [ 'post_type' => 'lorem_item' ] )[ $divi ] );
		$this->assertSame( [ self::warning( 'lorem_item (1)' ) ], $this->block_editor_warnings() );
		$this->assertSame( 'skipped: no block editor', $this->convert( [ $classic ], $flags )[ $classic ] );
		$this->assertSame( self::CLASSIC, $this->stored_content( $classic ) );
		$this->assertSame(
			'converted',
			$this->convert(
				[ $classic ],
				[
					...$flags,
					'include-classic-editor-types' => true,
				]
			)[ $classic ]
		);
		$this->assertStringContainsString( '<!-- wp:paragraph -->', $this->stored_content( $classic ) );

		remove_filter( 'use_block_editor_for_post_type', $filter, 10 );

		$this->assertSame( 'converted', $this->convert( [ $divi ], [ 'post_type' => 'lorem_item' ] )[ $divi ] );
		$this->assertSame( [], $this->block_editor_warnings() );
	}

	/**
	 * A post type that is not registered, such as a Divi post type after the
	 * theme switch, converts with no warning.
	 *
	 * @return void
	 */
	public function test_unregistered_post_type_converts(): void {
		$id = $this->insert_post( self::DIVI, 0, 'lorem_project' );

		$this->assertFalse( post_type_exists( 'lorem_project' ) );
		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'post_type' => 'lorem_project' ] )[ $id ] );
		$this->assertSame( [], $this->block_editor_warnings() );
		$this->assertNull( $this->halted );
	}

	/**
	 * The skip comes before the conversion: a product whose conversion would
	 * fail is skipped, and the command does not exit with an error. With
	 * `--include-classic-editor-types`, the product converts and fails.
	 *
	 * @return void
	 */
	public function test_skip_comes_before_the_conversion(): void {
		$this->register_classic_products();
		$this->add_rules(
			[
				'et_pb_text' => new class() implements Rule {

					/**
					 * {@inheritDoc}
					 *
					 * @param Node      $node      Module node.
					 * @param Converter $converter Converter.
					 * @return array[]
					 * @throws RuntimeException Always, to fail the conversion.
					 */
					public function convert( Node $node, Converter $converter ): array {
						throw new RuntimeException( 'Lorem failure' );
					}
				},
			]
		);

		$id = $this->insert_post( self::DIVI, 0, 'product' );

		$this->assertSame( 'skipped: no block editor', $this->convert( [ $id ], [ 'post_type' => 'product' ] )[ $id ] );
		$this->assertNull( $this->halted );

		$flags = [
			'post_type'                    => 'product',
			'include-classic-editor-types' => true,
		];

		$this->assertSame( 'failed: Lorem failure', $this->convert( [ $id ], $flags )[ $id ] );
		$this->assertSame( 1, $this->halted );
	}

	/**
	 * `classes` skips a post that `convert` skips because its post type does
	 * not use the block editor, and names the post type in a warning.
	 *
	 * @return void
	 */
	public function test_classes_skips_post_types_without_the_block_editor(): void {
		$this->register_classic_products();

		$content = $this->divi_page( '[et_pb_text]<p class="lorem-note">Lorem ipsum.</p>[/et_pb_text]' );
		$page    = $this->insert_post( $content, 0, 'page' );

		$this->insert_post( $content, 0, 'product' );

		$flags = [
			'status' => 'publish,draft,private,future,pending',
			'format' => 'table',
		];

		$this->command( 'classes', [], $flags );

		$this->assertSame( [ (string) $page ], array_column( WP_CLI::$rows, 'posts' ) );
		$this->assertSame( [ self::warning( 'product (1)' ) ], $this->block_editor_warnings() );

		$this->command(
			'classes',
			[],
			[
				...$flags,
				'include-classic-editor-types' => true,
			]
		);

		$this->assertCount( 2, explode( ',', WP_CLI::$rows[0]['posts'] ) );
		$this->assertSame( [], $this->block_editor_warnings() );
	}

	/**
	 * Registers the `product` post type with the filter WooCommerce adds,
	 * which takes products off the block editor.
	 *
	 * @return void
	 */
	private function register_classic_products(): void {
		register_post_type(
			'product',
			[
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => [ 'title', 'editor' ],
			]
		);

		add_filter( 'use_block_editor_for_post_type', fn( $can_edit, $post_type ) => 'product' === $post_type ? false : $can_edit, 10, 2 );
	}

	/**
	 * Returns the warning about skipped post types.
	 *
	 * @param string $items Post types with their counts, such as `product (1)`.
	 * @return string
	 */
	private static function warning( string $items ): string {
		return sprintf( 'Skipped post types that do not use the block editor: %s. Editors would edit their blocks in the classic editor. Pass --include-classic-editor-types to include them.', $items );
	}

	/**
	 * Returns the warnings of the last command about post types that do not
	 * use the block editor.
	 *
	 * @return string[]
	 */
	private function block_editor_warnings(): array {
		return array_values( array_filter( $this->messages( 'warning' ), fn( string $text ) => str_starts_with( $text, 'Skipped post types that do not use the block editor' ) ) );
	}

	/**
	 * For an author without `unfiltered_html`, `rgba()` colors save as hex
	 * colors in the inline styles and in the block attributes, so they stay
	 * and the row has no filter note.
	 *
	 * @return void
	 */
	public function test_convert_keeps_transparent_colors_for_author_without_unfiltered_html(): void {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$id     = $this->insert_post( $this->divi_page( '[et_pb_text background_color="rgba(17,34,51,0.5)"]<p>Lorem rgba(1,2,3,0.5) <span style="color: #445566;">ipsum</span></p>[/et_pb_text]' ), $author );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$content = $this->stored_content( $id );

		$this->assertStringContainsString( '"background":"#11223380"', $content );
		$this->assertStringContainsString( 'background-color:#11223380', $content );
		$this->assertStringContainsString( 'background-color:#00000000', $content );
		$this->assertStringContainsString( 'Lorem rgba(1,2,3,0.5)', $content );
		$this->assertStringNotContainsString( 'filtered on save', $this->row( $id )['notes'] );

		// The filter of this save does not reach the next author.
		$admin = $this->insert_post( $this->divi_page( '[et_pb_text background_color="rgba(17,34,51,0.5)"]<p>Lorem</p>[/et_pb_text]' ), self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->convert( [ $id, $admin ] );
		$this->assertStringContainsString( 'rgba(17,34,51,0.5)', $this->stored_content( $admin ) );
	}

	/**
	 * Colors change to hex only in the styles of HTML tags, and in the style
	 * and color attributes of blocks. Visible text and other attributes stay.
	 *
	 * @return void
	 */
	public function test_hex_colors_changes_only_styles(): void {
		$text = '<!-- wp:lorem/ipsum {"label":"Type rgb(1,2,3) here"} /--><code>&lt;p style="color: rgb(1,2,3)"&gt;</code> style="color: rgb(1,2,3)"';

		$this->assertSame( $text, Content::hex_colors( $text ) );
		$this->assertSame(
			'<!-- wp:cover {"customOverlayColor":"#01020380","style":{"color":{"text":"#010203"}},"label":"rgb(1,2,3)"} --><p style="color:#010203">',
			Content::hex_colors( '<!-- wp:cover {"customOverlayColor":"rgba(1,2,3,.5)","style":{"color":{"text":"rgb(1,2,3)"}},"label":"rgb(1,2,3)"} --><p style="color:rgb(1,2,3)">' )
		);
		$this->assertSame( "<p style='color:#00000080'>", Content::hex_colors( "<p style='color:rgb(0 0 0 / 50%)'>" ) );
		$this->assertSame( wp_slash( '<p title="Lorem" style="color:#010203">' ), Content::hex_colors_slashed( wp_slash( '<p title="Lorem" style="color:rgb(1,2,3)">' ) ) );
		$this->assertSame( '', Content::filter_note( '<p style="color:red;">Lorem</p>', '<p style="color:red">Lorem</p>' ) );
	}

	/**
	 * The filter note names the removed tags, style properties and custom
	 * CSS.
	 *
	 * @return void
	 */
	public function test_filter_note_names_the_removed_parts(): void {
		$markup = '<!-- wp:group {"style":{"css":"color: red;"}} --><div style="color:#fff;display:grid"><iframe src="#"></iframe><iframe src="#"></iframe></div><!-- /wp:group -->';

		$this->assertSame( '', Content::filter_note( $markup, $markup ) );
		$this->assertSame( '', Content::filter_note( '<p style="color:rgb(0, 0, 0)">Lorem</p>', '<p style="color:#000000">Lorem</p>' ) );
		$this->assertSame( '', Content::filter_note( '<img src="a.jpg" alt="" /><br/><hr />', '<img src="a.jpg" alt=""><br><hr>' ) );
		$this->assertSame( 'filtered on save', Content::filter_note( 'Lorem', 'Ipsum' ) );
		$this->assertSame(
			'filtered on save: removed <iframe> (2), style display, block custom CSS',
			Content::filter_note( $markup, '<!-- wp:group --><div style="color:#fff"></div><!-- /wp:group -->' )
		);
	}

	/**
	 * The cell widths of a table stay for an author without `edit_css` and
	 * `unfiltered_html`, and other custom CSS goes.
	 *
	 * @return void
	 */
	public function test_convert_keeps_table_widths_for_author_without_edit_css(): void {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$table  = '<table><tbody><tr><td style="width: 25%;">Lorem &amp; "ipsum"</td><td style="width: 75%;">Dolor</td></tr></tbody></table>';
		$id     = $this->insert_post( $this->divi_page( '[et_pb_text]' . $table . '[/et_pb_text]' ), $author );

		$this->assertFalse( user_can( $author, 'edit_css' ) );
		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$blocks = parse_blocks( $this->stored_content( $id ) );
		$find   = function ( array $blocks ) use ( &$find ): ?array {
			foreach ( $blocks as $block ) {
				$found = 'core/table' === $block['blockName'] ? $block : $find( $block['innerBlocks'] );

				if ( null !== $found ) {
					return $found;
				}
			}

			return null;
		};

		$this->assertSame( [ 'css' => "& tr > :nth-child(1){width: 25%;}\n& tr > :nth-child(2){width: 75%;}" ], $find( $blocks )['attrs']['style'] );
		$this->assertStringNotContainsString( 'filtered on save', $this->row( $id )['notes'] );
		$this->assertFalse( has_filter( 'content_save_pre', [ Content::class, 'hold_table_widths' ] ) );
		$this->assertFalse( has_filter( 'content_save_pre', [ Content::class, 'restore_table_widths' ] ) );
	}

	/**
	 * Only the custom CSS that sets cell widths passes the save filters.
	 *
	 * @return void
	 */
	public function test_other_table_css_does_not_pass_the_filters(): void {
		$widths = "& tbody > tr:nth-child(2) > :nth-child(1){width: 1.5em;}\n& tbody > tr:nth-child(2) > :nth-child(2){width: 20px;}";
		$block  = fn( array $style ) => wp_slash( '<!-- wp:table ' . serialize_block_attributes( [ 'style' => $style ] ) . ' --><p>"Lorem"</p><!-- /wp:table -->' );
		$held   = Content::hold_table_widths( $block( [ 'css' => $widths ] ) );
		$void   = wp_slash( '<!-- wp:table {"className":"lorem"} /-->' );

		$this->assertStringNotContainsString( 'css', $held );
		$this->assertSame( $block( [ 'css' => $widths ] ), Content::restore_table_widths( $held ) );

		foreach ( [ 'color: red;', $widths . "\ncolor: red;", $widths . "\n", '& tr > :nth-child(1){width: 5px;background: url(//example.com);}' ] as $css ) {
			$this->assertSame( $block( [ 'css' => $css ] ), Content::hold_table_widths( $block( [ 'css' => $css ] ) ) );
			$this->assertStringNotContainsString( 'css', Content::restore_table_widths( $block( [ 's3sTableWidths' => bin2hex( $css ) ] ) ) );
		}

		$restored = wp_unslash( Content::restore_table_widths( $block( [ 's3sTableWidths' => 'lorem' ] ) ) );

		$this->assertSame( '<!-- wp:table --><p>"Lorem"</p><!-- /wp:table -->', $restored );
		$this->assertSame( 'core/table', parse_blocks( $restored )[0]['blockName'] );

		$this->assertSame( $void . $held, Content::hold_table_widths( $void . $block( [ 'css' => $widths ] ) ) );
	}

	/**
	 * The filter note names a removed HTML attribute with its tag, and
	 * leaves out the attributes of a removed tag.
	 *
	 * @return void
	 */
	public function test_filter_note_names_the_removed_attributes(): void {
		$markup = '<!-- wp:paragraph --><p id="lorem"><span size="3" class="a">Lorem</span> <span size="4">ipsum</span><iframe src="#" width="10"></iframe></p><!-- /wp:paragraph -->';

		$this->assertSame(
			'filtered on save: removed attribute size of <span> (2)',
			Content::filter_note( $markup, str_replace( [ ' size="3"', ' size="4"' ], '', $markup ) )
		);
		$this->assertSame(
			'filtered on save: removed <iframe>',
			Content::filter_note( $markup, str_replace( '<iframe src="#" width="10"></iframe>', '', $markup ) )
		);
		$this->assertSame(
			'filtered on save: removed style color',
			Content::filter_note( '<p style="color:red">Lorem</p>', '<p>Lorem</p>' )
		);
		$this->assertSame(
			'filtered on save: removed <span>, attribute class of <span>, attribute size of <span>',
			Content::filter_note( '<span class="a">Lorem</span><span size="3">ipsum</span>', 'Lorem<span>ipsum</span>' )
		);
		$this->assertSame( 'filtered on save', Content::filter_note( '<a href="#a">Lorem</a>', '<a href="#b">Lorem</a>' ) );
	}
}
