<?php

namespace S3S\WP\DiviMigration\Cutover;

use S3S\WP\DiviMigration\Content;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and changes post content for the site fixes of step 13, and records
 * each change.
 *
 * The `s3s_divi_migration_cutover_fixes` action gets this object as its
 * second argument. A fix that reads with content() and writes with update()
 * works the same in a real run and in a dry run. In a dry run update() saves
 * nothing, and the next content() call of the post returns the changed text.
 * In the preview of a cutover dry run, content() returns the markup that
 * step 8 would save, so the fixes see the converted content.
 */
class Fixes {

	/**
	 * Whether the fixes only report their changes.
	 *
	 * @var bool
	 */
	private bool $dry_run;

	/**
	 * Returns the content that step 8 would save for a post. Null outside the preview.
	 *
	 * @var callable|null
	 */
	private $preview;

	/**
	 * Content of each post that a dry run changed or that the preview converted, by post ID.
	 *
	 * @var array<int, string>
	 */
	private array $contents = [];

	/**
	 * Recorded changes.
	 *
	 * @var array<int, array{post_id:int, note:string, before:int, after:int}>
	 */
	private array $changes = [];

	/**
	 * Sets up the helper.
	 *
	 * @param bool          $dry_run Whether the fixes only report their changes.
	 * @param callable|null $preview Callback that gets a WP_Post and returns the content that step 8 would save.
	 */
	public function __construct( bool $dry_run, ?callable $preview = null ) {
		$this->dry_run = $dry_run;
		$this->preview = $preview;
	}

	/**
	 * Returns whether the fixes only report their changes.
	 *
	 * @return bool True in a dry run.
	 */
	public function is_dry_run(): bool {
		return $this->dry_run;
	}

	/**
	 * Returns the content of a post as the fixes must read it.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Content, or null when the post does not exist.
	 */
	public function content( int $post_id ): ?string {
		if ( isset( $this->contents[ $post_id ] ) ) {
			return $this->contents[ $post_id ];
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		if ( null === $this->preview ) {
			return (string) $post->post_content;
		}

		$this->contents[ $post_id ] = (string) ( $this->preview )( $post );

		return $this->contents[ $post_id ];
	}

	/**
	 * Saves post content with the content filters of the post author, then
	 * puts back the filters of the current user.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content New content.
	 * @return int|\WP_Error Post ID, or the error of the save.
	 */
	private static function save_as_author( WP_Post $post, string $content ): int|\WP_Error {
		kses_remove_filters();
		remove_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
		remove_filter( 'content_filtered_save_pre', 'wp_strip_custom_css_from_blocks', 8 );

		$added = Content::add_author_save_filters( (int) $post->post_author );

		try {
			return Content::update_content( $post, $content );
		} finally {
			Content::remove_filters( $added );
			kses_init();

			if ( ! current_user_can( 'edit_css' ) ) {
				add_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
				add_filter( 'content_filtered_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
			}
		}
	}

	/**
	 * Changes the content of a post and records the change. A dry run saves nothing.
	 *
	 * A real run saves through the converter's save, which keeps the status
	 * and the dates of the post. As `convert` does, the save applies the
	 * content filters of the post author, not of the WP-CLI user: kses when
	 * the author lacks `unfiltered_html`, and the custom CSS filter when the
	 * author lacks `edit_css`. So a fix saves the same markup with or without
	 * `--user`.
	 *
	 * `reset` restores a post that only the conversion and the fixes changed.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content New content.
	 * @param string $note    What the fix changes, for the log.
	 * @return bool True when the content changed (or would change).
	 * @throws \RuntimeException When the post does not exist or the save fails.
	 */
	public function update( int $post_id, string $content, string $note ): bool {
		$current = $this->content( $post_id );
		if ( null === $current ) {
			throw new \RuntimeException( esc_html( "Post {$post_id} does not exist." ) );
		}

		if ( $current === $content ) {
			return false;
		}

		if ( $this->dry_run ) {
			$this->contents[ $post_id ] = $content;
		} else {
			$post = get_post( $post_id );

			// A post that someone edited after its conversion stays an edited post.
			$is_ours = $post instanceof WP_Post && Content::is_converted( $post ) && ( ! Content::is_edited( $post ) || Content::is_fixed( $post ) );

			$result = $post instanceof WP_Post ? self::save_as_author( $post, $content ) : 0;
			if ( is_wp_error( $result ) || 0 === $result ) {
				$reason = is_wp_error( $result ) ? $result->get_error_message() : 'the post does not exist';
				throw new \RuntimeException( esc_html( "Post {$post_id} was not saved: {$reason}." ) );
			}

			if ( $is_ours ) {
				Content::mark_fixed( $post );
			}

			$kept = Content::keep_dates_and_status( $post );
			if ( is_wp_error( $kept ) ) {
				throw new \RuntimeException( esc_html( "Post {$post_id} was saved, but: {$kept->get_error_message()}" ) );
			}
		}

		$this->changes[] = [
			'post_id' => $post_id,
			'note'    => $note,
			'before'  => strlen( $current ),
			'after'   => strlen( $content ),
		];

		return true;
	}

	/**
	 * Returns the recorded changes, in their order.
	 *
	 * @return array<int, array{post_id:int, note:string, before:int, after:int}> Changes.
	 */
	public function changes(): array {
		return $this->changes;
	}

	/**
	 * Builds the log lines of the recorded changes.
	 *
	 * @return string[] One line per change, then a total.
	 */
	public function report(): array {
		$lines = [];
		$verb  = $this->dry_run ? 'Would change' : 'Changed';

		foreach ( $this->changes as $change ) {
			$lines[] = sprintf( '%s post %d: %s (%d to %d characters).', $verb, $change['post_id'], $change['note'], $change['before'], $change['after'] );
		}

		$posts   = count( array_unique( array_column( $this->changes, 'post_id' ) ) );
		$lines[] = sprintf( 'Fix changes through the helper: %d in %d posts%s.', count( $this->changes ), $posts, $this->dry_run ? ' (dry run, nothing saved)' : '' );

		return $lines;
	}
}
