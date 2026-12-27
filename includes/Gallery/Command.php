<?php

namespace S3S\WP\DiviMigration\Gallery;

use S3S\WP\DiviMigration\BaseModule;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, lists and removes the module gallery: one published page of
 * fabricated Divi content per module family, under the page `dm-gallery`.
 *
 * Each module case in the gallery has the CSS class `dmg-<module>-<case>`.
 * The style probe (`tests/gallery/probe.js`) finds the cases by that class
 * on the Divi site and on the converted copy, and `tests/gallery/diff.js`
 * compares the two captures.
 */
class Command extends BaseModule {

	/**
	 * Columns of the `seed` and `remove` tables.
	 */
	const FIELDS = [ 'ID', 'kind', 'name', 'status' ];

	/**
	 * Gallery to work on.
	 *
	 * @var Gallery
	 */
	private Gallery $gallery;

	/**
	 * Environment type of the site. Null reads it from WordPress.
	 *
	 * @var string|null
	 */
	private ?string $environment;

	/**
	 * Creates the command.
	 *
	 * @param Gallery|null $gallery     Gallery to work on. Defaults to the plugin's gallery.
	 * @param string|null  $environment Environment type. Defaults to wp_get_environment_type().
	 */
	public function __construct( ?Gallery $gallery = null, ?string $environment = null ) {
		$this->gallery     = $gallery ?? new Gallery();
		$this->environment = $environment;
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_register(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		WP_CLI::add_command( 'divi-migration gallery', $this );
	}

	/**
	 * Creates the gallery pages and the items their modules show.
	 *
	 * Creates the parent page `dm-gallery`, one published page per fixture
	 * under it (path `dm-gallery/<fixture>`), the placeholder media, three
	 * posts in the category `dm-gallery` for the blog modules, and a menu for
	 * the menu modules, and four projects in the project category
	 * `dm-gallery-projects` for the portfolio modules. Each item gets the post
	 * or term meta `_s3s_divi_migration_gallery`, which `remove` reads.
	 *
	 * The projects need Divi's `project` post type and `project_category`
	 * taxonomy. Without them, `seed` warns and skips the projects.
	 *
	 * Items that exist stay as they are, so a run on a converted copy keeps
	 * the converted pages. To get the current fixtures, run `remove`, then
	 * `seed`.
	 *
	 * A site whose environment type is `production` needs `--allow-production`.
	 * WordPress reports `production` when no environment type is set.
	 *
	 * ## OPTIONS
	 *
	 * [--allow-production]
	 * : Also create the gallery when the environment type is `production`.
	 *
	 * [--pages=<names>]
	 * : Comma-separated fixture names, such as `text,button`. Defaults to every fixture.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration gallery seed
	 *     wp divi-migration gallery seed --pages=text,button
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function seed( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI passes both arguments.
		if ( 'production' === ( $this->environment ?? wp_get_environment_type() ) && empty( $assoc_args['allow-production'] ) ) {
			WP_CLI::error( 'The environment type of this site is production, which is also the WordPress default. `gallery seed` publishes test pages. On a test site, pass --allow-production, or set WP_ENVIRONMENT_TYPE to local, development or staging.' );
		}

		$names = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['pages'] ?? '' ) ) ), fn( string $name ) => '' !== $name ) );
		$rows  = $this->gallery->seed( $names );

		if ( is_wp_error( $rows ) ) {
			WP_CLI::error( $rows->get_error_message() );
		}

		$format = $assoc_args['format'] ?? 'table';

		WP_CLI\Utils\format_items( $format, $rows, [ ...self::FIELDS, 'url' ] );

		foreach ( $rows as $row ) {
			if ( str_starts_with( (string) $row['status'], 'skipped: ' ) ) {
				WP_CLI::warning( sprintf( 'Skipped the gallery %s items: %s. Register Divi\'s project post type and project_category taxonomy, then seed again.', $row['kind'], substr( (string) $row['status'], 9 ) ) );
			}
		}

		if ( 'table' === $format ) {
			$created = count( array_filter( $rows, fn( array $row ) => 'created' === $row['status'] ) );
			$existed = count( array_filter( $rows, fn( array $row ) => 'exists' === $row['status'] ) );

			WP_CLI::success( sprintf( 'Created %d gallery items, %d existed.', $created, $existed ) );
		}
	}

	/**
	 * Lists the gallery items.
	 *
	 * ## OPTIONS
	 *
	 * [--kind=<kinds>]
	 * : Comma-separated kinds: `page`, `parent`, `post`, `project`, `media`, `category`, `project-category`, `menu`. Defaults to every kind.
	 *
	 * [--format=<format>]
	 * : Output format. `ids` prints the IDs on one line, separated by spaces.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - ids
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration gallery list
	 *     ids=$(wp divi-migration gallery list --kind=page --format=ids) && wp divi-migration convert $ids --map=<file>
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI passes both arguments.
		$kinds = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['kind'] ?? '' ) ) ), fn( string $kind ) => '' !== $kind ) );

		$unknown = array_values( array_diff( $kinds, Gallery::KINDS ) );

		if ( [] !== $unknown ) {
			WP_CLI::error( sprintf( 'Unknown gallery kind: %s. Allowed kinds: %s.', implode( ', ', $unknown ), implode( ', ', Gallery::KINDS ) ) );
		}

		$rows = $this->gallery->items();

		if ( [] !== $kinds ) {
			$rows = array_values( array_filter( $rows, fn( array $row ) => in_array( $row['kind'], $kinds, true ) ) );
		}

		$format = $assoc_args['format'] ?? 'table';

		if ( 'ids' === $format ) {
			if ( [] === $rows ) {
				WP_CLI::error( 'No gallery item matches. Run `wp divi-migration gallery seed` first.' );
			}

			WP_CLI::line( implode( ' ', array_column( $rows, 'ID' ) ) );

			return;
		}

		WP_CLI\Utils\format_items( $format, $rows, [ 'ID', 'kind', 'name', 'url' ] );
	}

	/**
	 * Deletes every gallery item: the pages, posts, projects, media files,
	 * categories and menu that `seed` created, found by their meta.
	 *
	 * Blocks and posts that `convert` created from the gallery pages, such as
	 * synced patterns or navigation menus, are not gallery items and stay.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration gallery remove
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function remove( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI passes both arguments.
		$rows   = $this->gallery->remove();
		$format = $assoc_args['format'] ?? 'table';

		WP_CLI\Utils\format_items( $format, $rows, self::FIELDS );

		$failed = count( array_filter( $rows, fn( array $row ) => 'removed' !== $row['status'] ) );

		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( 'Could not remove %d gallery items.', $failed ) );
		}

		if ( 'table' === $format ) {
			WP_CLI::success( sprintf( 'Removed %d gallery items.', count( $rows ) ) );
		}
	}
}
