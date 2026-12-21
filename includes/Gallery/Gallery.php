<?php

namespace S3S\WP\DiviMigration\Gallery;

use WP_Error;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, lists and removes the module gallery: published pages of
 * fabricated Divi content, one per module family, under a parent page, with
 * the media, posts, category and menu that the modules show.
 *
 * Every item the gallery creates has the `GALLERY_META` post or term meta,
 * whose value names the item, so `remove()` deletes exactly these items.
 */
class Gallery {

	/**
	 * Post and term meta that marks a gallery item. The value is the item's
	 * kind and name, such as `page:text` or `media:landscape`.
	 */
	const GALLERY_META = '_s3s_divi_migration_gallery';

	/**
	 * Kinds of gallery items, as the `kind` of each row of `items()`.
	 */
	const KINDS = [ 'page', 'parent', 'post', 'project', 'media', 'category', 'project-category', 'menu' ];

	/**
	 * Slug of the parent page. The gallery pages have the path
	 * `dm-gallery/<fixture name>`.
	 */
	const PARENT_SLUG = 'dm-gallery';

	/**
	 * Divi version that the fixtures are written for. Each module without a
	 * `_builder_version` gets this one, as Divi saves it.
	 */
	const DIVI_VERSION = '4.9.11';

	/**
	 * Slug of the category of the gallery posts.
	 */
	const CATEGORY_SLUG = 'dm-gallery';

	/**
	 * Divi's post type of projects, which the portfolio modules list.
	 */
	const PROJECT_TYPE = 'project';

	/**
	 * Divi's taxonomy of project categories.
	 */
	const PROJECT_TAXONOMY = 'project_category';

	/**
	 * Slug of the project category of the gallery projects.
	 */
	const PROJECT_CATEGORY_SLUG = 'dm-gallery-projects';

	/**
	 * Titles of the gallery projects, with their featured image.
	 */
	const PROJECTS = [
		'Example project one'   => 'landscape',
		'Example project two'   => 'square',
		'Example project three' => 'portrait',
		'Example project four'  => 'landscape',
	];

	/**
	 * Name of the gallery menu.
	 */
	const MENU_NAME = 'DM Gallery menu';

	/**
	 * Titles of the gallery posts, which the blog modules list.
	 */
	const POST_TITLES = [ 'Example post one', 'Example post two', 'Example post three' ];

	/**
	 * Titles and links of the gallery menu items.
	 */
	const MENU_ITEMS = [
		'Lorem' => '#lorem',
		'Ipsum' => '#ipsum',
		'Dolor' => '#dolor',
	];

	/**
	 * Folder that holds `fixtures/` and `media/`.
	 *
	 * @var string
	 */
	private string $directory;

	/**
	 * Creates a gallery.
	 *
	 * @param string $directory Folder that holds `fixtures/` and `media/`. Defaults to the plugin's `gallery` folder.
	 */
	public function __construct( string $directory = '' ) {
		$this->directory = '' !== $directory ? untrailingslashit( $directory ) : dirname( __DIR__, 2 ) . '/gallery';
	}

	/**
	 * Returns the fixture files keyed by fixture name, sorted by name.
	 *
	 * @return array<string, string>
	 */
	public function fixtures(): array {
		$files = glob( $this->directory . '/fixtures/*.txt' );
		$names = [];

		foreach ( false === $files ? [] : $files as $file ) {
			$name = basename( $file, '.txt' );

			if ( 1 === preg_match( '/^[a-z0-9-]+$/', $name ) ) {
				$names[ $name ] = $file;
			}
		}

		ksort( $names );

		return $names;
	}

	/**
	 * Returns the media files keyed by name (the file name without its
	 * extension), sorted by name.
	 *
	 * @return array<string, string>
	 */
	public function media_files(): array {
		$files = glob( $this->directory . '/media/*.*' );
		$names = [];

		foreach ( false === $files ? [] : $files as $file ) {
			$names[ pathinfo( $file, PATHINFO_FILENAME ) ] = $file;
		}

		ksort( $names );

		return $names;
	}

	/**
	 * Returns a fixture's Divi content with its placeholders filled and the
	 * builder version on each module.
	 *
	 * Placeholders: `{{media:<name>}}` gives the URL of a gallery media file,
	 * `{{media-id:<name>}}` its attachment ID, `{{category}}` the ID of the
	 * gallery category, `{{project-category}}` the ID of the gallery project
	 * category and `{{menu}}` the ID of the gallery menu. An unknown
	 * placeholder stays as it is.
	 *
	 * @param string                $fixture Fixture content.
	 * @param array<string, string> $values  Values keyed by placeholder, such as `media:landscape` or `category`.
	 * @return string
	 */
	public static function content( string $fixture, array $values ): string {
		$content = (string) preg_replace_callback(
			'/\{\{([a-z-]+(?::[a-z0-9-]+)?)\}\}/',
			fn( array $matches ) => $values[ $matches[1] ] ?? $matches[0],
			trim( $fixture )
		);

		// Adds the builder version to each opening module tag that has none.
		return (string) preg_replace(
			'/\[(et_pb_[a-z0-9_]+)(?![a-z0-9_])(?![^\]]*\s_builder_version=)/',
			'[$1 _builder_version="' . self::DIVI_VERSION . '"',
			$content
		);
	}

	/**
	 * Creates the gallery items that are missing. Existing items stay as they
	 * are, so a converted gallery page keeps its blocks.
	 *
	 * The projects and their category need Divi's `project` post type and
	 * `project_category` taxonomy. When the site does not register them, the
	 * projects get a `skipped` row and the portfolio pages list nothing.
	 *
	 * @param string[] $names Fixture names to create pages for. An empty list means every fixture.
	 * @return array<int, array<string, int|string>>|WP_Error Rows with `ID`, `kind`, `name`, `status` and `url`, or an error.
	 */
	public function seed( array $names = [] ) {
		$fixtures = $this->fixtures();
		$unknown  = array_diff( $names, array_keys( $fixtures ) );

		if ( [] !== $unknown ) {
			return new WP_Error( 'dm_gallery_unknown_fixture', sprintf( 'Unknown gallery page: %s. Known pages: %s.', implode( ', ', $unknown ), implode( ', ', array_keys( $fixtures ) ) ) );
		}

		if ( [] !== $names ) {
			$fixtures = array_intersect_key( $fixtures, array_flip( $names ) );
		}

		$existing = $this->existing_posts();
		$author   = self::author();
		$rows     = [];
		$values   = [];

		foreach ( $this->media_files() as $name => $file ) {
			$row = $this->seed_media( $name, $file, $existing );

			if ( is_wp_error( $row ) ) {
				return $row;
			}

			$rows[]                        = $row;
			$values[ 'media:' . $name ]    = (string) $row['url'];
			$values[ 'media-id:' . $name ] = (string) $row['ID'];
		}

		$category = $this->seed_term( 'category', 'category', 'DM Gallery', self::CATEGORY_SLUG );

		if ( is_wp_error( $category ) ) {
			return $category;
		}

		$rows[]             = $category;
		$values['category'] = (string) $category['ID'];

		foreach ( self::POST_TITLES as $index => $title ) {
			$row = $this->seed_post( 'post', $index + 1, $title, (int) $category['ID'], 'category', (int) ( $existing['media:landscape'] ?? 0 ), $author, $existing );

			if ( is_wp_error( $row ) ) {
				return $row;
			}

			$rows[] = $row;
		}

		$menu = $this->seed_menu();

		if ( is_wp_error( $menu ) ) {
			return $menu;
		}

		$rows[]         = $menu;
		$values['menu'] = (string) $menu['ID'];

		$projects = $this->seed_projects( $author, $existing );

		if ( is_wp_error( $projects ) ) {
			return $projects;
		}

		foreach ( $projects as $row ) {
			$rows[] = $row;

			if ( 'project-category' === $row['kind'] ) {
				$values['project-category'] = (string) $row['ID'];
			}
		}

		$parent = $this->seed_parent( $author, $existing );

		if ( is_wp_error( $parent ) ) {
			return $parent;
		}

		$rows[] = $parent;

		foreach ( $fixtures as $name => $file ) {
			$row = $this->seed_page( $name, (string) file_get_contents( $file ), (int) $parent['ID'], $values, $author, $existing ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture file.

			if ( is_wp_error( $row ) ) {
				return $row;
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Returns every gallery item: posts, pages and media first, then the
	 * category and the menu.
	 *
	 * @return array<int, array<string, int|string>> Rows with `ID`, `kind`, `name` and `url`.
	 */
	public function items(): array {
		$rows = [];

		foreach ( $this->marked_posts() as $post ) {
			[ $kind, $name ] = self::split_mark( (string) get_post_meta( $post->ID, self::GALLERY_META, true ) );

			$rows[] = [
				'ID'   => $post->ID,
				'kind' => $kind,
				'name' => $name,
				'url'  => 'attachment' === $post->post_type ? (string) wp_get_attachment_url( $post->ID ) : (string) get_permalink( $post ),
			];
		}

		foreach ( $this->marked_terms() as $term ) {
			[ $kind, $name ] = self::split_mark( (string) get_term_meta( $term->term_id, self::GALLERY_META, true ) );

			$link = 'nav_menu' !== $term->taxonomy ? get_term_link( $term ) : '';

			$rows[] = [
				'ID'   => $term->term_id,
				'kind' => $kind,
				'name' => $name,
				'url'  => is_string( $link ) ? $link : '',
			];
		}

		return $rows;
	}

	/**
	 * Deletes every gallery item, with its files and menu items.
	 *
	 * @return array<int, array<string, int|string>> Rows with `ID`, `kind`, `name` and `status`.
	 */
	public function remove(): array {
		$rows = [];

		foreach ( $this->marked_posts() as $post ) {
			[ $kind, $name ] = self::split_mark( (string) get_post_meta( $post->ID, self::GALLERY_META, true ) );

			$deleted = 'attachment' === $post->post_type ? wp_delete_attachment( $post->ID, true ) : wp_delete_post( $post->ID, true );

			$rows[] = [
				'ID'     => $post->ID,
				'kind'   => $kind,
				'name'   => $name,
				'status' => $deleted instanceof WP_Post ? 'removed' : 'failed',
			];
		}

		foreach ( $this->marked_terms() as $term ) {
			[ $kind, $name ] = self::split_mark( (string) get_term_meta( $term->term_id, self::GALLERY_META, true ) );

			$deleted = 'nav_menu' === $term->taxonomy ? wp_delete_nav_menu( $term->term_id ) : wp_delete_term( $term->term_id, $term->taxonomy );

			$rows[] = [
				'ID'     => $term->term_id,
				'kind'   => $kind,
				'name'   => $name,
				'status' => true === $deleted ? 'removed' : 'failed',
			];
		}

		return $rows;
	}

	/**
	 * Returns the IDs of the gallery posts, pages and media, keyed by their
	 * mark, such as `page:text`.
	 *
	 * @return array<string, int>
	 */
	private function existing_posts(): array {
		$ids = [];

		foreach ( $this->marked_posts() as $post ) {
			$ids[ (string) get_post_meta( $post->ID, self::GALLERY_META, true ) ] = $post->ID;
		}

		return $ids;
	}

	/**
	 * Returns the posts, pages and media that have the gallery mark, in any
	 * status, ordered by ID.
	 *
	 * @return WP_Post[]
	 */
	private function marked_posts(): array {
		$posts = get_posts(
			[
				'post_type'        => [ 'page', 'post', self::PROJECT_TYPE, 'attachment' ],
				'post_status'      => array_keys( get_post_stati() ),
				'meta_key'         => self::GALLERY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Runs only from WP-CLI.
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			]
		);

		return array_values( array_filter( $posts, fn( $post ) => $post instanceof WP_Post ) );
	}

	/**
	 * Returns the categories and menu that have the gallery mark, in the
	 * taxonomies that the site registers.
	 *
	 * @return WP_Term[]
	 */
	private function marked_terms(): array {
		$terms = get_terms(
			[
				'taxonomy'   => array_values( array_filter( [ 'category', self::PROJECT_TAXONOMY, 'nav_menu' ], 'taxonomy_exists' ) ),
				'hide_empty' => false,
				'meta_key'   => self::GALLERY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Runs only from WP-CLI.
				'orderby'    => 'term_id',
			]
		);

		if ( ! is_array( $terms ) ) {
			return [];
		}

		return array_values( array_filter( $terms, fn( $term ) => $term instanceof WP_Term ) );
	}

	/**
	 * Returns the author of the gallery posts and pages: the current user
	 * when that user may post unfiltered HTML, or else the first
	 * administrator. `convert` saves the blocks with the author's save
	 * filters, so an author who may post unfiltered HTML keeps the markup as
	 * it is on a real site.
	 *
	 * @return int User ID, or 0 when the site has no administrator.
	 */
	private static function author(): int {
		$current = get_current_user_id();

		if ( $current > 0 && user_can( $current, 'unfiltered_html' ) ) {
			return $current;
		}

		$administrators = get_users(
			[
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			]
		);

		return (int) ( $administrators[0] ?? 0 );
	}

	/**
	 * Splits a gallery mark into its kind and name.
	 *
	 * @param string $mark Mark, such as `page:text` or `category`.
	 * @return array{0: string, 1: string}
	 */
	private static function split_mark( string $mark ): array {
		$parts = explode( ':', $mark, 2 );

		return [ $parts[0], $parts[1] ?? '' ];
	}

	/**
	 * Adds a media file to the media library, unless the gallery has it.
	 *
	 * @param string             $name     Media name.
	 * @param string             $file     File path.
	 * @param array<string, int> $existing Gallery post IDs keyed by mark. Gets the new ID.
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_media( string $name, string $file, array &$existing ) {
		$mark = 'media:' . $name;

		if ( isset( $existing[ $mark ] ) ) {
			return $this->row( $existing[ $mark ], 'media', $name, 'exists', (string) wp_get_attachment_url( $existing[ $mark ] ) );
		}

		$upload = wp_upload_bits( 'dm-gallery-' . basename( $file ), null, (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local media file.

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'dm_gallery_upload', sprintf( 'Cannot upload %s: %s', basename( $file ), $upload['error'] ) );
		}

		$type = wp_check_filetype( $upload['file'] );
		$id   = wp_insert_attachment(
			[
				'post_mime_type' => (string) $type['type'],
				'post_title'     => 'Gallery ' . $name,
				'post_status'    => 'inherit',
			],
			$upload['file'],
			0,
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, self::GALLERY_META, $mark );

		$existing[ $mark ] = $id;

		return $this->row( $id, 'media', $name, 'created', (string) wp_get_attachment_url( $id ) );
	}

	/**
	 * Creates a gallery term, unless the gallery has one in the taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $kind     Item kind, which is also the term's mark.
	 * @param string $name     Term name.
	 * @param string $slug     Term slug.
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_term( string $taxonomy, string $kind, string $name, string $slug ) {
		foreach ( $this->marked_terms() as $term ) {
			if ( $taxonomy === $term->taxonomy ) {
				return $this->row( $term->term_id, $kind, $term->slug, 'exists', '' );
			}
		}

		$term = wp_insert_term( $name, $taxonomy, [ 'slug' => $slug ] );

		if ( is_wp_error( $term ) ) {
			return $term;
		}

		add_term_meta( $term['term_id'], self::GALLERY_META, $kind, true );

		return $this->row( (int) $term['term_id'], $kind, $slug, 'created', '' );
	}

	/**
	 * Creates the project category and the projects that the portfolio
	 * modules list, unless the gallery has them. Without Divi's post type
	 * and taxonomy, returns one `skipped` row.
	 *
	 * @param int                $author   Author ID.
	 * @param array<string, int> $existing Gallery post IDs keyed by mark. Gets the new IDs.
	 * @return array<int, array<string, int|string>>|WP_Error
	 */
	private function seed_projects( int $author, array &$existing ) {
		if ( ! post_type_exists( self::PROJECT_TYPE ) || ! taxonomy_exists( self::PROJECT_TAXONOMY ) ) {
			return [ $this->row( 0, 'project', '', 'skipped: no project post type', '' ) ];
		}

		$category = $this->seed_term( self::PROJECT_TAXONOMY, 'project-category', 'DM Gallery projects', self::PROJECT_CATEGORY_SLUG );

		if ( is_wp_error( $category ) ) {
			return $category;
		}

		$rows   = [ $category ];
		$number = 0;

		foreach ( self::PROJECTS as $title => $image ) {
			$row = $this->seed_post( self::PROJECT_TYPE, ++$number, $title, (int) $category['ID'], self::PROJECT_TAXONOMY, (int) ( $existing[ 'media:' . $image ] ?? 0 ), $author, $existing );

			if ( is_wp_error( $row ) ) {
				return $row;
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Creates one of the posts that the blog modules list, or one of the
	 * projects that the portfolio modules list, unless the gallery has it.
	 *
	 * @param string             $type     Post type: `post` or `project`.
	 * @param int                $number   Post number, from 1.
	 * @param string             $title    Post title.
	 * @param int                $term     Term ID.
	 * @param string             $taxonomy Taxonomy of the term.
	 * @param int                $image    Featured image ID, or 0.
	 * @param int                $author   Author ID.
	 * @param array<string, int> $existing Gallery post IDs keyed by mark. Gets the new ID.
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_post( string $type, int $number, string $title, int $term, string $taxonomy, int $image, int $author, array &$existing ) {
		$mark = $type . ':' . $number;

		if ( isset( $existing[ $mark ] ) ) {
			return $this->row( $existing[ $mark ], $type, (string) $number, 'exists', (string) get_permalink( $existing[ $mark ] ) );
		}

		$id = wp_insert_post(
			[
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_author'  => $author,
				'post_title'   => $title,
				'post_content' => '<!-- wp:paragraph --><p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.</p><!-- /wp:paragraph -->',
				'post_excerpt' => '',
				'post_date'    => sprintf( '2020-01-%02d 10:00:00', $number ),
				'meta_input'   => [ self::GALLERY_META => $mark ],
			],
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$terms = wp_set_object_terms( $id, [ $term ], $taxonomy );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		if ( $image > 0 ) {
			set_post_thumbnail( $id, $image );
		}

		$existing[ $mark ] = $id;

		return $this->row( $id, $type, (string) $number, 'created', (string) get_permalink( $id ) );
	}

	/**
	 * Creates the gallery menu with its items, unless the gallery has it.
	 *
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_menu() {
		foreach ( $this->marked_terms() as $term ) {
			if ( 'nav_menu' === $term->taxonomy ) {
				return $this->row( $term->term_id, 'menu', $term->name, 'exists', '' );
			}
		}

		$menu_id = wp_create_nav_menu( self::MENU_NAME );

		if ( is_wp_error( $menu_id ) ) {
			return $menu_id;
		}

		add_term_meta( $menu_id, self::GALLERY_META, 'menu', true );

		foreach ( self::MENU_ITEMS as $title => $url ) {
			$item = wp_update_nav_menu_item(
				$menu_id,
				0,
				[
					'menu-item-title'  => $title,
					'menu-item-url'    => $url,
					'menu-item-type'   => 'custom',
					'menu-item-status' => 'publish',
				]
			);

			if ( is_wp_error( $item ) ) {
				return $item;
			}
		}

		return $this->row( $menu_id, 'menu', self::MENU_NAME, 'created', '' );
	}

	/**
	 * Creates the parent page, unless the gallery has it. A page with the
	 * same path that the gallery did not create is an error, because the
	 * gallery pages would get other paths.
	 *
	 * @param int                $author   Author ID.
	 * @param array<string, int> $existing Gallery post IDs keyed by mark. Gets the new ID.
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_parent( int $author, array &$existing ) {
		if ( isset( $existing['parent'] ) ) {
			return $this->row( $existing['parent'], 'parent', self::PARENT_SLUG, 'exists', (string) get_permalink( $existing['parent'] ) );
		}

		$other = get_page_by_path( self::PARENT_SLUG, OBJECT, 'page' );

		if ( $other instanceof WP_Post ) {
			return new WP_Error( 'dm_gallery_path_taken', sprintf( 'Page %d already has the path %s. Move or delete it, then seed again.', $other->ID, self::PARENT_SLUG ) );
		}

		$id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_author' => $author,
				'post_title'  => 'Divi Migration gallery',
				'post_name'   => self::PARENT_SLUG,
				'meta_input'  => [ self::GALLERY_META => 'parent' ],
			],
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$existing['parent'] = $id;

		return $this->row( $id, 'parent', self::PARENT_SLUG, 'created', (string) get_permalink( $id ) );
	}

	/**
	 * Creates a gallery page from a fixture, unless the gallery has it. The
	 * content is written straight to the database, so it is stored byte for
	 * byte, as Divi stores it, whatever the current user may post.
	 *
	 * @param string                $name      Fixture name, which becomes the page slug.
	 * @param string                $fixture   Fixture content.
	 * @param int                   $parent_id Parent page ID.
	 * @param array<string, string> $values    Placeholder values.
	 * @param int                   $author    Author ID.
	 * @param array<string, int>    $existing  Gallery post IDs keyed by mark. Gets the new ID.
	 * @return array<string, int|string>|WP_Error
	 */
	private function seed_page( string $name, string $fixture, int $parent_id, array $values, int $author, array &$existing ) {
		global $wpdb;

		$mark = 'page:' . $name;

		if ( isset( $existing[ $mark ] ) ) {
			return $this->row( $existing[ $mark ], 'page', $name, 'exists', (string) get_permalink( $existing[ $mark ] ) );
		}

		$id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_author' => $author,
				'post_title'  => 'Gallery: ' . $name,
				'post_name'   => $name,
				'post_parent' => $parent_id,
				'meta_input'  => [
					self::GALLERY_META           => $mark,
					'_et_pb_use_builder'         => 'on',
					'_et_pb_page_layout'         => 'et_no_sidebar',
					'_et_pb_side_nav'            => 'off',
					'_et_pb_post_hide_nav'       => 'default',
					'_et_builder_version'        => 'VB|Divi|' . self::DIVI_VERSION,
					'_et_pb_built_for_post_type' => 'page',
				],
			],
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stores the content without the save filters.
		$wpdb->update( $wpdb->posts, [ 'post_content' => self::content( $fixture, $values ) ], [ 'ID' => $id ] );

		clean_post_cache( $id );

		$existing[ $mark ] = $id;

		return $this->row( $id, 'page', $name, 'created', (string) get_permalink( $id ) );
	}

	/**
	 * Returns a result row.
	 *
	 * @param int    $id     Item ID.
	 * @param string $kind   Item kind.
	 * @param string $name   Item name.
	 * @param string $status `created` or `exists`.
	 * @param string $url    Item URL, or an empty string.
	 * @return array<string, int|string>
	 */
	private function row( int $id, string $kind, string $name, string $status, string $url ): array {
		return [
			'ID'     => $id,
			'kind'   => $kind,
			'name'   => $name,
			'status' => $status,
			'url'    => $url,
		];
	}
}
