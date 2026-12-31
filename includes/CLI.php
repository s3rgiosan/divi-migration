<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Parser\Parser;
use WP_CLI;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Converts Divi content into blocks, inspects it, and restores converted
 * posts.
 */
class CLI extends BaseModule {

	/**
	 * Report outcomes that `convert` leaves out of its notes: the outcomes of
	 * every conversion, and outcomes that other columns show.
	 */
	const ROUTINE_OUTCOMES = [ 'converted', 'fallback', 'skipped (map)', 'replaced (map)', 'restored description' ];

	/**
	 * Status of a post that `convert` skips because its post type does not
	 * use the block editor.
	 */
	const NO_BLOCK_EDITOR = 'skipped: no block editor';

	/**
	 * Reason of a form or opt-in that a rule keeps because no form plugin is
	 * active. A user does not change this outcome.
	 */
	const NO_FORM_PLUGIN = 'no form plugin';

	/**
	 * Columns of the `leftovers` and `cleanup` tables.
	 */
	const LEFTOVER_FIELDS = [ 'group', 'kind', 'name', 'count', 'size', 'autoload', 'action' ];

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
		WP_CLI::add_command( 'divi-migration', $this );
	}

	/**
	 * Counts the Divi modules used across posts, and the settings each one uses.
	 *
	 * With `--coverage`, it lists each setting the modules use, after Divi's
	 * Global Presets fill them, with how the converter handles it: `handled`,
	 * `partial` (some values or viewports only), `noted` (not converted, and
	 * the conversion report says so), `ignored-meta` (a builder setting
	 * without a visual effect) or `ignored` (no rule reads it). A module
	 * without a rule, or whose rule has no target and falls back, is
	 * `no-rule`. A contact form lists its settings when the map names its
	 * form target, also when the form plugin is not active.
	 * A module that the map skips or replaces is `handled`, and
	 * the modules and text inside it have no rows. A rule that converts into
	 * a target, such as a carousel, declares only the settings that the
	 * target keeps. Responsive, hover and sticky values have a row per
	 * variant. Divi's page settings (`_et_pb_*` post meta) have rows with the
	 * module `(page)`, and the other shortcodes in the modules' text have a
	 * row each, with the modules whose text convert keeps or drops. A
	 * bracketed name that no code registers as a shortcode is `text`, because
	 * the page shows it as text. Divi's `[button]` and the shortcodes that
	 * the map replaces are `partial`, because convert replaces them only when
	 * they stand alone.
	 * `uses` counts the values that change how the page looks, and
	 * `uses_all` counts every value: a value equal to Divi's default, or one
	 * that its switch turns off, makes no change. A global module counts as
	 * Divi renders it, with its Library item's settings and content. The
	 * settings to decide come first, and the rows without such a value
	 * (`default-only`) come last.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types.
	 * ---
	 * default: post,page,product,et_pb_layout,et_header_layout,et_body_layout,et_footer_layout
	 * ---
	 *
	 * [--coverage]
	 * : List each setting the content uses, with how the converter handles it.
	 *
	 * [--map=<file>]
	 * : Migration map JSON file. Works only with `--coverage`: the modules that the map skips or replaces, and the shortcodes that it replaces, say so, and an `ignored` or `no-rule` row that its `accepted` list covers is `accepted`.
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function analyze( array $args, array $assoc_args ): void {
		$has_coverage = self::flag( $assoc_args, 'coverage' );

		if ( isset( $assoc_args['map'] ) && ! $has_coverage ) {
			WP_CLI::error( 'The --map option works only with --coverage.' );
		}

		$ids      = Content::find( $this->list_option( $assoc_args, 'post_type' ), [ 'publish', 'draft', 'private', 'future', 'pending' ] );
		$parser   = new Parser();
		$counts   = [];
		$builds   = [];
		$coverage = null;
		$presets  = null;

		if ( $has_coverage ) {
			$map       = $this->map( $assoc_args );
			$converter = Converter::create( $map );
			$presets   = ModulePresets::from_options();
			$coverage  = new Coverage\Report( $converter->rules(), $map, $this->page_defaults(), $converter->targets(), $presets );
		}

		foreach ( $ids as $index => $id ) {
			Content::flush_runtime_cache( $index );

			$post = get_post( $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$source = Content::source( $post );
			$builds = DiviVersion::merge( $builds, DiviVersion::census( $source ) );
			$root   = $parser->parse( $source );

			if ( null === $coverage ) {
				$this->count( $root, $id, $counts );
				continue;
			}

			// The converter reads the Global Presets' settings as the module's own.
			$presets?->apply( $root );
			$coverage->add_content( $id, $root );
			$coverage->add_meta( $id, (array) get_post_meta( $id ) );
		}

		$this->report_versions( $builds, 'table' === $assoc_args['format'] );

		$theme_warning = PageLayout::theme_warning( get_stylesheet(), get_template(), get_stylesheet_directory() );

		if ( '' !== $theme_warning ) {
			WP_CLI::warning( $theme_warning );
		}

		if ( null !== $coverage ) {
			$this->report_coverage( $coverage, $assoc_args['format'] );
			return;
		}

		$rows = [];

		foreach ( $counts as $tag => $count ) {
			$rows[] = [
				'module'   => $tag,
				'uses'     => $count['uses'],
				'posts'    => count( $count['posts'] ),
				'settings' => count( $count['settings'] ),
			];
		}

		usort( $rows, fn( $a, $b ) => $b['uses'] <=> $a['uses'] );

		WP_CLI\Utils\format_items( $assoc_args['format'], $rows, [ 'module', 'uses', 'posts', 'settings' ] );
	}

	/**
	 * Picks few test routes that show every Divi setting family the content
	 * uses, and every kind of classic content.
	 *
	 * The families are the module types, and the rows of `analyze --coverage`
	 * with a use that changes how the page looks: one per module, setting
	 * family and variant (desktop, tablet, phone, hover, sticky), page
	 * setting and shortcode, read from posts of every status. Classic content (no Divi modules and
	 * no blocks) adds one family per post type with classic posts, and one
	 * per classic feature: `images`, `floated images` (an image aligned left
	 * or right in a paragraph with text), `captions`, `galleries`, `embeds`,
	 * `lists`, `tables`, `headings`, `quotes` and `shortcodes`.
	 *
	 * A route is a published post without a password, of a viewable post
	 * type, other than the posts page. A Theme Builder layout adds its
	 * families to the URL where its template applies; a Library item has no
	 * route of its own. The pick takes the route with the most families
	 * that no route shows yet, then the route with fewer modules, then the
	 * most recent. The `covers` column lists the families that each route
	 * adds. The table format then lists each family without a route, with
	 * the posts that hold it, such as drafts, private posts or Library
	 * items. Check that each layout route shows its layout: Divi picks one
	 * template per URL by priority.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types of the routes. Defaults to every viewable public post type except attachments. Library items and Theme Builder layouts are always read.
	 *
	 * [--map=<file>]
	 * : Migration map JSON file: the modules that it skips or replaces count as one family.
	 *
	 * [--max=<routes>]
	 * : Most routes to pick. `0` picks as many as the families need.
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--gaps]
	 * : Print only the families without a route.
	 *
	 * [--format=<format>]
	 * : Output format. `paths` prints one root-relative path per line, for a `routes.txt` file.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - paths
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration routes --map=divi-migration.json --format=paths > routes.txt
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function routes( array $args, array $assoc_args ): void {
		$format  = (string) ( $assoc_args['format'] ?? 'table' );
		$max     = (string) ( $assoc_args['max'] ?? '0' );
		$is_gaps = self::flag( $assoc_args, 'gaps' );

		if ( ! ctype_digit( $max ) ) {
			WP_CLI::error( 'The --max option needs a whole number, 0 or more.' );
		}

		if ( $is_gaps && 'paths' === $format ) {
			WP_CLI::error( 'The paths format works only without --gaps.' );
		}

		$types     = isset( $assoc_args['post_type'] ) ? $this->list_option( $assoc_args, 'post_type' ) : self::route_types();
		$statuses  = [ 'publish', 'draft', 'private', 'future', 'pending' ];
		$map       = $this->map( $assoc_args );
		$converter = Converter::create( $map );
		$presets   = ModulePresets::from_options();
		$coverage  = new Coverage\Report( $converter->rules(), $map, $this->page_defaults(), $converter->targets(), $presets );
		$parser    = new Parser();
		$routes    = new Coverage\Routes();
		$scanned   = array_values( array_unique( array_merge( $types, [ 'et_pb_layout' ], Coverage\TemplateRoutes::LAYOUT_TYPES ) ) );

		foreach ( Content::find( $scanned, $statuses ) as $index => $id ) {
			Content::flush_runtime_cache( $index );

			$post = get_post( $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$root = $parser->parse( Content::source( $post ) );

			// The converter reads the Global Presets' settings as the module's own.
			$presets?->apply( $root );
			$coverage->add_content( $id, $root );
			$coverage->add_meta( $id, (array) get_post_meta( $id ) );

			$kind = in_array( $post->post_type, Coverage\TemplateRoutes::LAYOUT_TYPES, true ) ? Coverage\Routes::LAYOUT : Coverage\Routes::BUILDER;

			[ $url, $note ] = $this->route_url( $post, $types );

			$routes->add_post( $id, $post->post_type, $kind, self::module_count( $root ), $post->post_date, $url, $note );
		}

		$routes->add_modules( $coverage->module_posts() );
		$routes->add_coverage( $coverage->effective_rows() );

		foreach ( Content::find_classic( $types, $statuses ) as $index => $id ) {
			Content::flush_runtime_cache( $index );

			$post = get_post( $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			[ $url, $note ] = $this->route_url( $post, $types );

			$routes->add_classic( $id, $post->post_type, Content::source( $post ) );
			$routes->add_post( $id, $post->post_type, Coverage\Routes::CLASSIC_KIND, 0, $post->post_date, $url, $note );
		}

		foreach ( ( new Coverage\TemplateRoutes() )->routes() as $layout ) {
			$routes->add_layout( $layout['layout'], $layout['url'], $layout['note'] );
		}

		$result = $routes->pick( (int) $max );

		if ( $is_gaps ) {
			WP_CLI\Utils\format_items( $format, $result['gaps'], Coverage\Routes::GAP_FIELDS );
			return;
		}

		if ( 'paths' === $format ) {
			foreach ( $result['routes'] as $route ) {
				WP_CLI::line( wp_make_link_relative( $route['url'] ) );
			}
		} else {
			WP_CLI\Utils\format_items( $format, $result['routes'], Coverage\Routes::FIELDS );
		}

		$gaps = count( $result['gaps'] );

		if ( 'table' !== $format ) {
			if ( $gaps > 0 ) {
				WP_CLI::warning( sprintf( '%d families have no route. Run with --gaps to list them.', $gaps ) );
			}

			return;
		}

		$covered = array_sum( array_column( $result['routes'], 'new' ) );

		WP_CLI::log( sprintf( 'Routes: %d. Families with a route: %d of %d.', count( $result['routes'] ), $covered, $covered + $gaps ) );

		if ( 0 === $gaps ) {
			WP_CLI::log( 'Every family has a route.' );
			return;
		}

		WP_CLI::log( 'Families without a route:' );
		WP_CLI\Utils\format_items( $format, $result['gaps'], Coverage\Routes::GAP_FIELDS );
	}

	/**
	 * Lists posts that hold Divi content or were converted from it.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types.
	 * ---
	 * default: post,page,product
	 * ---
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 * ---
	 * default: publish,draft,private,future,pending
	 * ---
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list( array $args, array $assoc_args ): void {
		$ids  = Content::find( $this->list_option( $assoc_args, 'post_type' ), $this->list_option( $assoc_args, 'status' ) );
		$rows = [];

		foreach ( $ids as $index => $id ) {
			Content::flush_runtime_cache( $index );

			$post = get_post( $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$rows[] = [
				'ID'        => $id,
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'title'     => $post->post_title,
				'converted' => Content::is_converted( $post ) ? 'yes' : 'no',
			];
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $rows, [ 'ID', 'post_type', 'status', 'title', 'converted' ] );
	}

	/**
	 * Prints the block specs and the conversion report for a post.
	 *
	 * The preview creates no forms.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Post ID.
	 *
	 * [--tree]
	 * : Print only the parsed Divi tree.
	 *
	 * [--map=<file>]
	 * : Migration map (JSON).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function preview( array $args, array $assoc_args ): void {
		$post = get_post( (int) $args[0] );

		if ( ! $post instanceof WP_Post ) {
			WP_CLI::error( 'Post not found.' );
		}

		$this->warn_versions( DiviVersion::census( Content::source( $post ) ) );

		if ( self::flag( $assoc_args, 'tree' ) ) {
			WP_CLI::line( (string) wp_json_encode( ( new Parser() )->parse( Content::source( $post ) )->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		$converter          = Converter::create( $this->map( $assoc_args ) );
		$converter->dry_run = true;
		$specs              = $converter->convert_post( $post );

		WP_CLI::line(
			(string) wp_json_encode(
				[
					'specs'  => $specs,
					'report' => $converter->report(),
				],
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			)
		);
	}

	/**
	 * Moves Divi's site-wide settings to the block theme.
	 *
	 * Sets the Site Logo from Divi's logo and carries the menus over, then
	 * prints Divi's integration code, which moves by hand.
	 *
	 * With classic menus (the default), each menu stays assigned to the same
	 * location in the active theme; the theme registers those locations and
	 * binds its Navigation blocks to them. With Navigation menus, each menu is
	 * copied into a Navigation post and its ID is printed per location.
	 *
	 * Run it with the block theme active and before converting content, so menu
	 * modules convert into Navigation blocks bound to the same menus.
	 *
	 * ## OPTIONS
	 *
	 * [--theme=<stylesheet>]
	 * : Theme whose menu locations to read, such as a Divi child theme. Defaults to
	 * the active theme when it runs on Divi. Required when the active theme does not
	 * run on Divi: core clears the record of the previous theme on the first load
	 * after a theme switch.
	 *
	 * [--map=<file>]
	 * : Migration map (JSON), for its `menus` setting.
	 *
	 * [--menus=<mode>]
	 * : How menus carry over. Defaults to the `menus` setting.
	 * ---
	 * options:
	 *   - classic
	 *   - navigation
	 * ---
	 *
	 * [--force]
	 * : Replace a site logo that is already set and, with classic menus, the menus of
	 * locations that are already set. With Navigation menus, `site` always updates
	 * the Navigation posts, matched by slug.
	 *
	 * [--skip-verification-tag]
	 * : Do not print the head code when it holds only the Google site verification
	 * tag. `cutover` passes it when step 10 copies the token of that tag.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function site( array $args, array $assoc_args ): void {
		$template = get_template();

		if ( ! isset( $assoc_args['theme'] ) && 'Divi' !== $template ) {
			WP_CLI::error( sprintf( 'The active theme is %s, not Divi. Pass the Divi theme with --theme=<stylesheet>.', $template ) );
		}

		$force = self::flag( $assoc_args, 'force' );
		$logo  = SiteSettings::import_logo( $force );

		if ( is_wp_error( $logo ) ) {
			WP_CLI::warning( $logo->get_error_message() );
		} elseif ( $logo['kept'] ) {
			WP_CLI::log( sprintf( 'Site logo: kept attachment %d.', $logo['attachment'] ) );
		} else {
			WP_CLI::log( sprintf( 'Site logo: attachment %d.', $logo['attachment'] ) );
		}

		$stylesheet = (string) ( $assoc_args['theme'] ?? '' );
		$mode       = (string) ( $assoc_args['menus'] ?? Settings::from_options( $this->map( $assoc_args ) )->menus );
		$results    = 'navigation' === $mode ? SiteSettings::import_menus( $stylesheet ) : SiteSettings::keep_menus( $stylesheet, $force );
		$rows       = [];
		$kept       = 0;

		foreach ( $results as $location => $result ) {
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( sprintf( '%s: %s', $location, $result->get_error_message() ) );
				continue;
			}

			if ( 'navigation' === $mode ) {
				$rows[] = array_merge( [ 'location' => $location ], $result );
				continue;
			}

			$kept  += $result['kept'] ? 1 : 0;
			$rows[] = [
				'location' => $location,
				'menu'     => $result['menu'],
				'status'   => $result['kept'] ? 'kept' : 'assigned',
			];
		}

		$total = count( $rows );

		if ( 0 === $total ) {
			$menu_theme = SiteSettings::menu_theme( $stylesheet );

			// Without --theme, the theme read can be a guess, so the warning names the option.
			WP_CLI::warning(
				'' !== $stylesheet
					? sprintf( 'No menu locations found: the theme %s assigns no menu to a location.', $menu_theme )
					: sprintf( 'No menu locations found in the theme %s. When it is not the Divi theme, pass the Divi theme with --theme.', '' !== $menu_theme ? $menu_theme : '(none)' )
			);
		} elseif ( 'navigation' === $mode ) {
			WP_CLI\Utils\format_items( 'table', $rows, [ 'location', 'menu', 'navigation' ] );
		} else {
			WP_CLI::log( $kept === $total ? 'All menu locations are already set; pass --force to replace them.' : 'Classic menus kept. Register these locations in the theme:' );
			WP_CLI\Utils\format_items( 'table', $rows, [ 'location', 'menu', 'status' ] );
		}

		$skip_tag = self::flag( $assoc_args, 'skip-verification-tag' );

		foreach ( SiteSettings::integration_code() as $key => $code ) {
			if ( $skip_tag && 'divi_integration_head' === $key && SiteSettings::is_verification_tag( $code ) ) {
				continue;
			}

			// The label and the code both go to stdout, so the label prints first.
			WP_CLI::log( sprintf( 'Move this %s code by hand:', $key ) );
			WP_CLI::line( $code );
		}
	}

	/**
	 * Converts Divi content into blocks and saves it.
	 *
	 * Each post converts from its original content. The first conversion
	 * keeps that content in post meta before it saves, so running the command
	 * again starts over. `reset` puts the original content back. Each post
	 * keeps its status, its dates and its modified date: a scheduled post
	 * whose date has passed stays scheduled.
	 *
	 * A post is skipped when its blocks need a block type that is not
	 * registered, or a static block that the converter has no save for.
	 * A post whose conversion is empty is skipped. A converted post is
	 * skipped when its content changed after the conversion. `--force`
	 * converts these posts too.
	 *
	 * A post ID whose content is not Divi content is skipped. With
	 * `--classic`, a post ID whose content is not classic content is skipped.
	 * A post ID whose post type or status is not selected is skipped.
	 * Revisions are always skipped.
	 *
	 * The markup saves without the kses filters when the post author has the
	 * `unfiltered_html` capability, and without the filter that strips block
	 * custom CSS when the author has the `edit_css` capability. These filters
	 * run on the content only. Before the kses filters, `rgb()` and `rgba()`
	 * colors in block styles become hex colors, which kses keeps. When the
	 * filters change the markup, the post gets the note `filtered on save`,
	 * with the tags, HTML attributes, style properties and custom CSS that
	 * they removed. The cell widths of Table blocks, which are custom CSS,
	 * stay for every author.
	 *
	 * When a Divi global module converts into other blocks than in an earlier
	 * run, it gets a new synced pattern. The old pattern goes to the trash,
	 * unless someone edited it or something on the site refers to it. When
	 * WordPress has no trash (`EMPTY_TRASH_DAYS` is 0), old patterns stay.
	 *
	 * A converted post gets a page template of the theme kit when its Divi
	 * page layout (`_et_pb_page_layout`) differs from the theme's own
	 * template: a page without the builder gets its title and the sidebar,
	 * and a post gets the other sidebar side, no sidebar, or the full width.
	 * A post that already has a template keeps it. The original template is
	 * backed up, and `reset` restores it. The `notes` column names the
	 * template, and the page settings that are not converted. See
	 * PageLayout.
	 *
	 * With the map's `excerpts` set to `divi`, a converted post or page with
	 * an empty excerpt gets Divi's automatic archive excerpt: the first 270
	 * characters of its text without the last word, then "...". A dry run
	 * writes no excerpt. The `notes` column names a manual excerpt that is
	 * kept, and a post that gets no excerpt, and a line after the table
	 * counts them. `reset` removes the excerpts. See Excerpt.
	 *
	 * A post that fails gets the status `failed: <reason>`, and the other
	 * posts still convert. The command exits with code 1 when a post fails.
	 *
	 * A plugin can render a post when it is saved, which requests its embeds.
	 * A warning names the post and the URL of each embed whose request
	 * failed, after all other output. The failure is not saved, so WordPress
	 * requests the embed again on the next page view. See FailedEmbeds.
	 *
	 * The `fallback` column lists the modules that keep a fallback marker.
	 * The `notes` column lists each report outcome that needs a check. With
	 * `--format=json` or `--format=csv`, the command prints no success
	 * message, so the output holds only the rows.
	 *
	 * With `--classic`, the command converts classic content: posts without
	 * Divi modules or blocks, such as blog posts written in the classic
	 * editor, through the same HTML conversion as text modules.
	 *
	 * A post whose post type does not use the block editor, such as a
	 * WooCommerce product, is skipped with the status `skipped: no block
	 * editor`. Such a post opens in the classic editor, and editors would
	 * edit block markup there. A warning names each such post type with the
	 * number of posts skipped. A product whose layout holds only WooCommerce
	 * modules still gets its description back, because that content stays
	 * classic content. `--include-classic-editor-types` converts these posts
	 * too.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Post IDs. Defaults to every post with Divi content, or with classic content with `--classic`.
	 *
	 * [--classic]
	 * : Convert classic content: posts without Divi modules or blocks.
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types. Defaults to `post,page,product`, or to `post,page` with `--classic`, because WooCommerce edits product descriptions as classic content.
	 *
	 * [--include-classic-editor-types]
	 * : Also convert posts whose post type does not use the block editor.
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 * ---
	 * default: publish,draft,private,future,pending
	 * ---
	 *
	 * [--map=<file>]
	 * : Migration map (JSON).
	 *
	 * [--dry-run]
	 * : Report without saving.
	 *
	 * [--force]
	 * : Save posts with missing blocks too; each missing block becomes a hidden placeholder. Also save posts whose conversion is empty, and convert posts whose content changed after their conversion, which discards those changes.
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function convert( array $args, array $assoc_args ): void {
		$map     = $this->map( $assoc_args );
		$dry_run = self::flag( $assoc_args, 'dry-run' );
		$force   = self::flag( $assoc_args, 'force' );
		$classic = self::flag( $assoc_args, 'classic' );
		$types   = $this->list_option( $assoc_args, 'post_type', $classic ? 'post,page' : 'post,page,product' );
		$states  = $this->list_option( $assoc_args, 'status' );
		$ids     = [] !== $args ? array_map( 'intval', $args ) : ( $classic ? Content::find_classic( $types, $states ) : Content::find( $types, $states ) );
		$builds  = [];

		$no_block_editor = $this->no_block_editor_types( $assoc_args, $types );

		foreach ( Content::load_posts( $ids ) as $post ) {
			if ( $post instanceof WP_Post ) {
				$builds = DiviVersion::merge( $builds, DiviVersion::census( Content::source( $post ) ) );
			}
		}

		$this->warn_versions( $builds );

		// Divi content holds markup the site stored unfiltered, such as scripts and iframes in code
		// modules, and converts into per-block custom CSS. save() adds the filters back for authors
		// who may not save them.
		$this->remove_save_filters();

		if ( ! $dry_run ) {
			( new FailedEmbeds() )->listen();
		}

		SyncedPatterns::reset_used();

		$rows   = [];
		$counts = [
			'converted' => 0,
			'skipped'   => 0,
			'failed'    => 0,
		];

		try {
			foreach ( $ids as $index => $id ) {
				Content::flush_runtime_cache( $index );

				// A long pass must not outlive the maintenance page of a cutover.
				if ( $index > 0 && 0 === $index % 100 ) {
					Cutover\Maintenance::extend();
				}

				$post = get_post( $id );

				if ( ! $post instanceof WP_Post ) {
					$rows[] = [
						'ID'        => $id,
						'post_type' => '',
						'title'     => '',
						'status'    => 'failed: not found',
						'fallback'  => '',
						'missing'   => '',
						'notes'     => '',
					];

					++$counts['failed'];

					continue;
				}

				$row   = $this->convert_one( $post, $map, $classic, $force, $dry_run, $types, $states, $no_block_editor );
				$group = explode( ':', $row['status'], 2 )[0];

				++$counts[ $group ];

				$rows[] = $row;
			}

			// The trash saves each pattern again, so it runs without the save filters too.
			$old_patterns = $dry_run ? [] : SyncedPatterns::trash_unused();
		} finally {
			$this->restore_save_filters();
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $rows, [ 'ID', 'post_type', 'title', 'status', 'fallback', 'missing', 'notes' ] );

		$this->warn_no_block_editor( $rows );

		if ( [] !== $old_patterns ) {
			WP_CLI::warning( sprintf( 'Moved old synced patterns of global modules to the trash, because no content uses them: %s.', implode( ', ', $old_patterns ) ) );
		}

		if ( 'divi' === ( $map->settings['excerpts'] ?? 'keep' ) && 'table' === $assoc_args['format'] ) {
			$outcomes = array_count_values( array_filter( array_column( $rows, 'excerpt' ) ) );

			WP_CLI::log( sprintf( 'Excerpts: %d %s, %d manual excerpts kept, %d not written.', $outcomes['written'] ?? 0, $dry_run ? 'to write' : 'written', $outcomes['kept'] ?? 0, $outcomes['not written'] ?? 0 ) );
		}

		$summary = sprintf( '%s %d posts, skipped %d, failed %d.', $dry_run ? 'Would convert' : 'Converted', $counts['converted'], $counts['skipped'], $counts['failed'] );

		// WP-CLI writes a warning to STDERR and a success message to STDOUT. Only the table
		// format gets the success message, so JSON and CSV output stays machine-readable.
		if ( $counts['skipped'] + $counts['failed'] > 0 ) {
			WP_CLI::warning( $summary );
		} elseif ( 'table' === $assoc_args['format'] ) {
			WP_CLI::success( $summary );
		}

		if ( $counts['failed'] > 0 ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Lists the classes the converted markup keeps that the block editor does
	 * not write and the map does not translate, with their uses and posts.
	 *
	 * Run it while writing the map's `classes`: each class either becomes a
	 * block style, preset classes or block attributes, or is dropped.
	 *
	 * Each post is read as `convert` reads it: classic content (see
	 * `convert --classic`) through the HTML conversion, Divi content through
	 * the rules. A post ID whose post type or status is not selected is
	 * skipped with a warning. A post that `convert` skips because its post
	 * type does not use the block editor is skipped too, and a warning names
	 * each such post type with its post count.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Post IDs. Defaults to every post with Divi or classic content.
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types. Defaults to `post,page,product` for posts with Divi content and to `post,page` for posts with classic content, as `convert` does.
	 *
	 * [--include-classic-editor-types]
	 * : Also read posts whose post type does not use the block editor, as `convert` does with this option.
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 * ---
	 * default: publish,draft,private,future,pending
	 * ---
	 *
	 * [--map=<file>]
	 * : Migration map (JSON).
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function classes( array $args, array $assoc_args ): void {
		$map           = $this->map( $assoc_args );
		$divi_types    = $this->list_option( $assoc_args, 'post_type', 'post,page,product' );
		$classic_types = $this->list_option( $assoc_args, 'post_type', 'post,page' );
		$states        = $this->list_option( $assoc_args, 'status' );
		$census        = [];
		$skipped       = [];

		$no_block_editor = $this->no_block_editor_types( $assoc_args, array_values( array_unique( [ ...$divi_types, ...$classic_types ] ) ) );

		if ( [] !== $args ) {
			$ids = array_map( 'intval', $args );
		} else {
			$ids = array_values( array_unique( [ ...Content::find( $divi_types, $states ), ...Content::find_classic( $classic_types, $states ) ] ) );
			sort( $ids );
		}

		foreach ( $ids as $index => $id ) {
			Content::flush_runtime_cache( $index );

			$post = get_post( $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$classic = Content::is_classic( $post );

			if ( ! $classic && ! Content::is_divi( Content::source( $post ) ) ) {
				continue;
			}

			if ( ! $this->is_selected( $post, $classic ? $classic_types : $divi_types, $states ) ) {
				WP_CLI::warning( sprintf( 'Post %d: skipped: post type or status not selected', $id ) );
				continue;
			}

			$converter          = Converter::create( $map );
			$converter->dry_run = true;

			if ( $this->skips_for_editor( $post, $converter, $classic, $no_block_editor ) ) {
				$skipped[] = [
					'post_type' => $post->post_type,
					'status'    => self::NO_BLOCK_EDITOR,
				];

				continue;
			}

			$serializer = $converter->serializer();

			$this->post_markup( $post, $converter, $serializer, $classic );

			foreach ( $serializer->classes->census as $class_name => $uses ) {
				$census[ $class_name ]['uses']    = ( $census[ $class_name ]['uses'] ?? 0 ) + $uses;
				$census[ $class_name ]['posts'][] = $id;
			}
		}

		uasort( $census, fn( array $a, array $b ) => $b['uses'] <=> $a['uses'] );

		$rows = [];

		foreach ( $census as $class_name => $entry ) {
			$rows[] = [
				'class' => $class_name,
				'uses'  => $entry['uses'],
				'posts' => implode( ',', $entry['posts'] ),
			];
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $rows, [ 'class', 'uses', 'posts' ] );

		$this->warn_no_block_editor( $skipped );
	}

	/**
	 * Lists the shortcode tags in content and widgets, with the code that
	 * registers each tag on this site.
	 *
	 * Divi module shortcodes (`et_pb_*`) are left out. A tag with an empty
	 * `registered_by` does not render on this site. Run the command on the
	 * Divi site, or on the copy before the theme switch, to see the tags that
	 * Divi or its plugins register: those stop rendering without them.
	 *
	 * A tag that no code registers is listed when it has a `name=value`
	 * attribute, when the text closes it (`[/tag]`), or when its name has two
	 * or more lowercase letters, digits, underscores or hyphens. A tag right
	 * after a letter, digit or underscore (`items[key]`, `a[href]`) is not
	 * listed. The table format names the other bracketed text, such as `[i]`
	 * or `[Note]`, in one line after the table.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types.
	 * ---
	 * default: post,page,product,et_pb_layout,et_header_layout,et_body_layout,et_footer_layout
	 * ---
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 * ---
	 * default: publish,draft,private,future,pending
	 * ---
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function shortcodes( array $args, array $assoc_args ): void {
		$census = new Shortcodes\Census();

		$census->add_posts( $this->list_option( $assoc_args, 'post_type' ), $this->list_option( $assoc_args, 'status' ) );
		$census->add_widgets();

		WP_CLI\Utils\format_items( $assoc_args['format'], $census->rows(), [ 'tag', 'uses', 'places', 'registered_by' ] );

		$text = $census->text();

		// The line goes to STDOUT, so the JSON and CSV formats do not get it.
		if ( 'table' !== $assoc_args['format'] || [] === $text ) {
			return;
		}

		$items = [];

		foreach ( $text as $tag => $uses ) {
			$items[] = $uses > 1 ? sprintf( '[%s] (%d)', $tag, $uses ) : sprintf( '[%s]', $tag );
		}

		WP_CLI::log( sprintf( 'Not shortcodes, left out: %s.', implode( ', ', $items ) ) );
	}

	/**
	 * Lists the content that repeats across posts: candidates for synced
	 * patterns and template parts.
	 *
	 * - `global`: a Divi global module, with the posts that use it. `convert`
	 *   makes it a synced pattern (map key `globals`).
	 * - `section` and `row`: a section or row that is the same in several
	 *   posts but is not a global module. The key is the start of its hash,
	 *   and the name is the start of its text. A row inside a listed section
	 *   is not listed again.
	 * - `shortcode`: a shortcode with the same attributes in several posts,
	 *   such as a Bloom opt-in. The map's `shortcodes` key can put a template
	 *   part or a pattern in its place.
	 *
	 * Global modules are listed at any count. Converted posts are read from
	 * their backup.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<types>]
	 * : Comma-separated post types.
	 * ---
	 * default: post,page,product,et_header_layout,et_body_layout,et_footer_layout
	 * ---
	 *
	 * [--status=<statuses>]
	 * : Comma-separated post statuses.
	 * ---
	 * default: publish,draft,private,future,pending
	 * ---
	 *
	 * [--min=<posts>]
	 * : Smallest number of posts for a section, row or shortcode.
	 * ---
	 * default: 3
	 * ---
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
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function reuse( array $args, array $assoc_args ): void {
		$types    = $this->list_option( $assoc_args, 'post_type' );
		$statuses = $this->list_option( $assoc_args, 'status' );
		$min      = max( 2, (int) $assoc_args['min'] );
		$reuse    = new Reuse();

		$reuse->add_divi_posts( Content::find( $types, $statuses ) );
		$reuse->add_classic_posts( Content::find_classic( $types, $statuses ) );

		WP_CLI\Utils\format_items( $assoc_args['format'], $reuse->rows( $min ), [ 'kind', 'key', 'name', 'posts', 'post_ids' ] );
	}

	/**
	 * Prints the block markup for Divi content, without saving it.
	 *
	 * For template parts and patterns: the content of a post, a Theme Builder
	 * layout or a Library item; Divi content from a file, such as a child
	 * theme's template built from shortcodes; or a widget area.
	 *
	 * The command creates the forms that a form target needs, because its
	 * output goes into theme templates. Run it with `--user=<admin>`: WS Form
	 * creates forms only for a user who may.
	 *
	 * ## OPTIONS
	 *
	 * [<id>]
	 * : Post ID.
	 *
	 * [--content=<file>]
	 * : File that holds Divi content.
	 *
	 * [--widget-area=<id>]
	 * : Widget area ID, such as `sidebar-1`. The command stops with an error when the area is not found or has no widgets.
	 *
	 * [--specs=<file>]
	 * : JSON file with a list of block specs. Prints a JSON list with the markup of each spec.
	 *
	 * [--map=<file>]
	 * : Migration map (JSON).
	 *
	 * [--portable]
	 * : Drop attachment IDs from media blocks and make upload URLs root-relative, for theme files.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function markup( array $args, array $assoc_args ): void {
		$converter = Converter::create( $this->map( $assoc_args ) );

		// Templates and parts hold no database IDs.
		$converter->sync_globals = false;

		$serializer = $converter->serializer();

		if ( isset( $assoc_args['specs'] ) ) {
			$specs = json_decode( (string) $this->read_file( $assoc_args['specs'] ), true );

			if ( ! is_array( $specs ) || ! array_is_list( $specs ) ) {
				WP_CLI::error( 'The specs file must hold a JSON list of block specs.' );
			}

			foreach ( $specs as $index => $spec ) {
				if ( ! is_array( $spec ) ) {
					WP_CLI::error( sprintf( 'The spec at index %d is not a JSON object.', $index ) );
				}
			}

			$portable = self::flag( $assoc_args, 'portable' );
			$markup   = array_map(
				function ( array $spec ) use ( $serializer, $portable ) {
					$markup = $serializer->serialize( [ $spec ] );

					return $portable ? Serializer\Portable::markup( $markup ) : $markup;
				},
				$specs
			);

			$this->warn_missing( $serializer );

			WP_CLI::line( (string) wp_json_encode( $markup, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		$widget_notes = [];

		if ( isset( $assoc_args['widget-area'] ) ) {
			$specs = Widgets::to_specs( (string) $assoc_args['widget-area'], $widget_notes, $converter );

			if ( is_wp_error( $specs ) ) {
				WP_CLI::error( $specs->get_error_message() );
			}
		} elseif ( isset( $assoc_args['content'] ) ) {
			$specs = $converter->convert_content( (string) $this->read_file( $assoc_args['content'] ) );
		} else {
			$post = get_post( (int) ( $args[0] ?? 0 ) );

			if ( ! $post instanceof WP_Post ) {
				WP_CLI::error( 'Pass a post ID, --content or --widget-area.' );
			}

			$specs = $converter->convert_post( $post );
		}

		$markup = $serializer->serialize( $specs );

		if ( self::flag( $assoc_args, 'portable' ) ) {
			$markup = Serializer\Portable::markup( $markup );
		}

		$this->warn_missing( $serializer );
		$this->warn_notes( $converter, $serializer );

		foreach ( $widget_notes as $note ) {
			WP_CLI::warning( $note );
		}

		WP_CLI::line( $markup );
	}

	/**
	 * Restores the original Divi or classic content of converted posts.
	 *
	 * The content saves without the kses and custom CSS filters, as it was
	 * before the conversion. Each post keeps its status, its dates and its
	 * modified date. The backup is deleted only when the saved content equals
	 * it. The post gets back its builder setting and its page template, and
	 * loses the excerpt that the conversion wrote, unless it was changed.
	 *
	 * A post whose content changed after its conversion is skipped, unless
	 * `--force` is passed. The changes of the cutover's site fixes do not
	 * count, when they were saved through Cutover\Fixes. A post that is not found or fails to restore gets a
	 * warning, and the command exits with code 1 after the other posts.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Post IDs. Pass post IDs or `--all`.
	 *
	 * [--all]
	 * : Restore every post that has a backup of its original content, of any post type and status.
	 *
	 * [--force]
	 * : Restore posts edited after conversion too; discards the edits.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function reset( array $args, array $assoc_args ): void {
		$all = self::flag( $assoc_args, 'all' );

		if ( [] === $args && ! $all ) {
			WP_CLI::error( 'Pass the IDs of the posts to restore, or --all to restore every post with a backup: wp divi-migration reset <id>... | --all' );
		}

		$ids      = $all ? Content::find_backed_up() : array_map( 'intval', $args );
		$force    = self::flag( $assoc_args, 'force' );
		$total    = count( $ids );
		$restored = 0;
		$failed   = 0;

		$this->remove_save_filters();

		try {
			foreach ( $ids as $index => $id ) {
				Content::flush_runtime_cache( $index );

				$post = get_post( $id );

				if ( ! $post instanceof WP_Post ) {
					WP_CLI::warning( sprintf( 'Post %d: failed: not found.', $id ) );
					++$failed;
					continue;
				}

				if ( ! $force && Content::is_edited( $post ) && ! Content::is_fixed( $post ) ) {
					WP_CLI::warning( sprintf( 'Post %d: skipped: edited after conversion', $id ) );
					continue;
				}

				try {
					$result = Content::restore( $post );
				} catch ( \Throwable $error ) {
					$result = new WP_Error( 's3s_divi_migration_restore_failed', $error->getMessage() );
				}

				if ( is_wp_error( $result ) ) {
					WP_CLI::warning( sprintf( 'Post %d: failed: %s', $id, $result->get_error_message() ) );
					++$failed;
					continue;
				}

				++$restored;
			}
		} finally {
			$this->restore_save_filters();
		}

		$summary = sprintf( 'Restored %d of %d posts.', $restored, $total );

		if ( $restored < $total ) {
			WP_CLI::warning( $summary );
		} else {
			WP_CLI::success( $summary );
		}

		if ( $failed > 0 ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Moves the site from Divi to the block theme in 13 steps.
	 *
	 * A site plugin sets the site values with the `s3s_divi_migration_cutover_config`
	 * filter, and hooks its content fixes to `s3s_divi_migration_cutover_fixes`
	 * (step 13). Each step runs its WP-CLI calls in new processes. Each process
	 * gets the global parameters of the command line, and the `url`, `path` and
	 * `user` values that the command runs with, also when an alias sets them.
	 *
	 * Steps: 1 export the database, 2 clear the Divi static CSS cache, 3 activate
	 * the plugins, 4 check the deploy, 5 activate the new theme, 6 deactivate
	 * Classic Editor, 7 set the page template, 8 convert the content, 9 create the
	 * form markup, 10 set the site verification option, 11 deactivate Bloom and
	 * check the theme, 12 regenerate the missing image sizes, 13 run the site fixes.
	 *
	 * A dry run changes nothing. Its converter passes and its site fixes run
	 * in processes that see the site as the real run leaves it before steps 8
	 * and 13: the new theme of step 5 loads, Classic Editor (step 6) and, for
	 * step 13, Bloom (step 11) do not, and the pages read the template of step
	 * 7. The plugins of step 3 load only with `--preview-plugins`, and the log
	 * names them when they do not. See Cutover\Preview. The run ends with an
	 * option check and a table check, and its last line says whether either
	 * found a change.
	 *
	 * In a real run, visitors see a maintenance page from step 5 to the end of
	 * step 8, while the new theme is active and the content is not converted.
	 * After a stop in these steps, the page stays for up to one hour.
	 *
	 * A real run asks for the site URL before it changes anything. The log
	 * directory holds the log, the database export, the converter reports and
	 * the state file. It must be outside the web root, the WordPress directory
	 * and wp-content. A new directory gets mode 700 and every file mode 600. A
	 * directory that exists already must belong to the user and give no access
	 * to other users.
	 *
	 * Pass the administrator with the global `--user` parameter.
	 *
	 * ## OPTIONS
	 *
	 * [--from=<step>]
	 * : Start at this step.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--dry-run]
	 * : Print every step and command. Run only read-only checks, the converter's dry runs and the fixes' dry run, in processes that see the site as the real run leaves it before steps 8 and 13. List the options that changed during the run.
	 *
	 * [--yes]
	 * : Skip the typed confirmation.
	 *
	 * [--skip-export]
	 * : Skip step 1 (database export).
	 *
	 * [--skip-media]
	 * : Skip step 12 (image regeneration).
	 *
	 * [--skip-convert-check]
	 * : In a real run, skip the dry pass of the builder content in step 8. Use it when you reviewed the output of `cutover --dry-run`.
	 *
	 * [--preview-plugins]
	 * : With `--dry-run`, also load the plugins of step 3 in the preview processes. A plugin can install itself when it loads and write to the database. Use it on a copy, or on production only when the plugins do not install on load. The option check and the table check at the end name each option that changed and each table that was added or removed.
	 *
	 * [--log-dir=<dir>]
	 * : Log directory. Default: $HOME/divi-cutover-<home host>.
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration cutover --user=admin --dry-run
	 *     wp divi-migration cutover --user=admin
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function cutover( array $args, array $assoc_args ): void {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			WP_CLI::error( 'Pass the administrator with --user=<login>.' );
		}
		if ( ! in_array( 'administrator', (array) $user->roles, true ) ) {
			WP_CLI::error( 'The user does not have the administrator role.' );
		}

		$from_value = (string) ( $assoc_args['from'] ?? '1' );
		$from       = ctype_digit( $from_value ) ? (int) $from_value : 0;
		if ( $from < 1 || $from > Cutover\Cutover::LAST_STEP ) {
			WP_CLI::error( '--from must be a number from 1 to ' . Cutover\Cutover::LAST_STEP . '.' );
		}

		try {
			$config = Cutover\Config::from_filter();
		} catch ( \InvalidArgumentException $e ) {
			WP_CLI::error( 'The cutover site values are not valid: ' . $e->getMessage() . ' Set them with the s3s_divi_migration_cutover_config filter.' );
		}

		$cutover = new Cutover\Cutover(
			$config,
			[
				'dry_run'            => self::flag( $assoc_args, 'dry-run' ),
				'from'               => $from,
				'yes'                => self::flag( $assoc_args, 'yes' ),
				'skip_export'        => self::flag( $assoc_args, 'skip-export' ),
				'skip_media'         => self::flag( $assoc_args, 'skip-media' ),
				'skip_convert_check' => self::flag( $assoc_args, 'skip-convert-check' ),
				'preview_plugins'    => self::flag( $assoc_args, 'preview-plugins' ),
				'log_dir'            => (string) ( $assoc_args['log-dir'] ?? '' ),
			],
			$user->user_login,
			$user->ID
		);
		$cutover->run();
	}

	/**
	 * Runs the site fixes that a site plugin hooks to `s3s_divi_migration_cutover_fixes`.
	 *
	 * Step 13 of `cutover` runs this command. Each fix gets the dry-run flag
	 * and a Cutover\Fixes object, logs with `WP_CLI::log()`, and stops the run
	 * with `WP_CLI::error()`. The command lists each change that a fix made
	 * through Cutover\Fixes::update().
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Print what the fixes would change. Save nothing.
	 *
	 * [--preview]
	 * : With `--dry-run`, Cutover\Fixes::content() returns the content that step 8 of the cutover would save, so the fixes run on the converted content. The cutover dry run passes it.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 * @throws \Throwable The error of a site fix.
	 */
	public function fixes( array $args, array $assoc_args ): void {
		if ( ! has_action( Cutover\Cutover::FIXES_HOOK ) ) {
			WP_CLI::log( 'No site fixes are hooked. Nothing to do.' );
			return;
		}

		$dry_run = self::flag( $assoc_args, 'dry-run' );
		$preview = null;

		if ( self::flag( $assoc_args, 'preview' ) ) {
			if ( ! $dry_run ) {
				WP_CLI::error( '--preview works only with --dry-run.' );
			}

			try {
				$preview = $this->cutover_preview( Cutover\Config::from_filter() );
			} catch ( \InvalidArgumentException $e ) {
				WP_CLI::error( 'The cutover site values are not valid: ' . $e->getMessage() );
			}
		}

		$fixes  = new Cutover\Fixes( $dry_run, $preview );
		$embeds = new FailedEmbeds();

		if ( ! $dry_run ) {
			$embeds->listen();
		}

		try {
			/**
			 * Runs the site content fixes after the cutover conversion.
			 *
			 * @param bool           $dry_run Whether to print the changes without saving them.
			 * @param Cutover\Fixes $fixes   Reads and changes post content, and records each change.
			 */
			do_action( Cutover\Cutover::FIXES_HOOK, $dry_run, $fixes );
		} catch ( \Throwable $error ) {
			// Core's fatal error handler ends the process before the `shutdown` action.
			$embeds->warn();

			throw $error;
		}

		foreach ( $fixes->report() as $line ) {
			WP_CLI::log( $line );
		}
	}

	/**
	 * Returns a callback that gives the content that step 8 of the cutover
	 * would save for a post: the builder pass first, then the classic pass,
	 * with the statuses that `convert` selects by default. A post that no
	 * pass converts keeps its content.
	 *
	 * The converter runs as in its dry run, so it creates no forms.
	 *
	 * @param array $config Site values, see Cutover\Config::normalize().
	 * @return callable Callback that gets a WP_Post and returns its content.
	 */
	private function cutover_preview( array $config ): callable {
		$map = $this->map( [ 'map' => $config['map'] ] );

		// The default of the `--status` option of `convert`, which step 8 does not pass.
		$states = $this->list_option( [], 'status', 'publish,draft,private,future,pending' );
		$flags  = $config['include_classic_editor_types'] ? [ 'include-classic-editor-types' => true ] : [];
		$passes = [ [ false, $config['builder_types'], $this->no_block_editor_types( $flags, $config['builder_types'] ) ] ];

		if ( [] !== $config['classic_types'] ) {
			$passes[] = [ true, $config['classic_types'], $this->no_block_editor_types( $flags, $config['classic_types'] ) ];
		}

		return function ( WP_Post $post ) use ( $map, $states, $passes ): string {
			foreach ( $passes as [ $classic, $types, $no_block_editor ] ) {
				$row = $this->convert_one( $post, $map, $classic, false, true, $types, $states, $no_block_editor );
				if ( 'converted' !== $row['status'] ) {
					continue;
				}

				$converter          = Converter::create( $map );
				$converter->dry_run = true;

				return $this->post_markup( $post, $converter, $converter->serializer(), $classic );
			}

			return (string) $post->post_content;
		};
	}

	/**
	 * Copies the Divi compatibility kit into a block theme.
	 *
	 * The kit holds the theme parts that every converted Divi site needs: PHP
	 * modules (post image crops, character excerpts, classic menus in
	 * Navigation blocks, Buttons justification, comment form texts, opt-in
	 * block styles), stylesheets for Divi's layout and text defaults, and the
	 * style variation partials (`section`, `section-fullwidth`, `row`,
	 * `row-inner`, `text`). The copy does not need this plugin at runtime.
	 *
	 * The PHP files get the namespace `<namespace>\DiviCompat`, the theme's
	 * text domain and the hook prefix. The command does not change
	 * functions.php or theme.json: it prints the lines to add, and the path
	 * of the theme.json fragment to merge.
	 *
	 * The command stops without writing when a file exists with other
	 * contents, unless `--force` is passed. A file with the same contents is
	 * `unchanged`. A template or template part of the theme with other
	 * contents is `kept`. When the theme already has the kit, a template or
	 * part that the theme does not have is `skipped`, so a file that you
	 * removed does not come back. Pass `--templates` to copy it. When the
	 * theme has none of the WooCommerce templates, `--woocommerce=classic`
	 * copies them also without `--templates`.
	 *
	 * ## OPTIONS
	 *
	 * <theme-dir>
	 * : Theme folder. It must hold a style.css.
	 *
	 * --namespace=<namespace>
	 * : PHP namespace of the theme, such as `Acme\Theme`. The kit classes go in `<namespace>\DiviCompat`.
	 *
	 * [--text-domain=<domain>]
	 * : Text domain of the strings. Default: the `Text Domain` header of style.css, or the folder name.
	 *
	 * [--prefix=<prefix>]
	 * : Prefix of the hook names. Default: the text domain with underscores.
	 *
	 * [--php-dir=<dir>]
	 * : Folder of the PHP files, relative to the theme.
	 * ---
	 * default: includes/DiviCompat
	 * ---
	 *
	 * [--css-dir=<dir>]
	 * : Folder of the stylesheets, relative to the theme.
	 * ---
	 * default: assets/css/divi-compat
	 * ---
	 *
	 * [--woocommerce=<mode>]
	 * : WooCommerce templates. `classic` copies theme templates for the shop, products, product categories, tags and attributes, and product search, which render WooCommerce's classic templates through the `woocommerce/legacy-template` block. `blocks` copies none, so WooCommerce's block templates render. A template that the theme already has with other contents is kept, also with `--force`. The map's `woocommerce` value sets what `convert` does with the cart, checkout and account shortcodes. Default: the map's `woocommerce` value, else `classic` when WooCommerce is active, otherwise no WooCommerce template.
	 * ---
	 * options:
	 *   - classic
	 *   - blocks
	 * ---
	 *
	 * [--map=<file>]
	 * : Migration map (JSON). Its `woocommerce` value is the default WooCommerce mode. The command stops when `--woocommerce` sets another mode.
	 *
	 * [--dry-run]
	 * : List the files and what would happen to each. Write nothing.
	 *
	 * [--force]
	 * : Overwrite files that exist with other contents. The theme's own templates and template parts are not overwritten: delete a file and pass `--templates` to get the kit's copy.
	 *
	 * [--templates]
	 * : Also copy the templates and template parts that a theme with the kit does not have.
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration theme-kit wp-content/themes/acme-theme --namespace='Acme\Theme' --dry-run
	 *     wp divi-migration theme-kit wp-content/themes/acme-theme --namespace='Acme\Theme'
	 *
	 * @subcommand theme-kit
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function theme_kit( array $args, array $assoc_args ): void {
		if ( ! isset( $args[0] ) || '' === $args[0] ) {
			WP_CLI::error( 'Pass the theme folder.' );
		}

		$kit     = new ThemeKit();
		$dry_run = self::flag( $assoc_args, 'dry-run' );
		$force   = self::flag( $assoc_args, 'force' );
		$values  = array_merge( $assoc_args, [ 'map-woocommerce' => (string) ( $this->map( $assoc_args )->settings['woocommerce'] ?? '' ) ] );

		try {
			$options = $kit->options( (string) $args[0], $values );
			$plan    = $kit->plan( $options, $force, self::flag( $assoc_args, 'templates' ) );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		WP_CLI\Utils\format_items(
			'table',
			array_map( fn( array $row ) => array_intersect_key( $row, array_flip( [ 'file', 'status' ] ) ), $plan ),
			[ 'file', 'status' ]
		);

		$kept = array_column( array_filter( $plan, fn( array $row ) => 'kept' === $row['status'] ), 'file' );

		if ( [] !== $kept ) {
			WP_CLI::warning( sprintf( 'These theme templates and parts differ from the kit and stay as they are: %s. To get the copy of the kit, delete the file and run the command again with --templates.', implode( ', ', $kept ) ) );
		}

		$skipped = array_column( array_filter( $plan, fn( array $row ) => 'skipped' === $row['status'] ), 'file' );

		if ( [] !== $skipped ) {
			WP_CLI::warning( sprintf( 'The theme has the kit, but not these templates and parts of the kit: %s. Pass --templates to copy them.', implode( ', ', $skipped ) ) );
		}

		$conflicts = array_column( array_filter( $plan, fn( array $row ) => 'exists' === $row['status'] ), 'file' );

		if ( [] !== $conflicts ) {
			$message = sprintf( '%d files exist with other contents: %s. Pass --force to overwrite them.', count( $conflicts ), implode( ', ', $conflicts ) );

			if ( ! $dry_run ) {
				WP_CLI::error( "{$message} Nothing was written." );
			}

			WP_CLI::warning( $message );
		}

		if ( $dry_run ) {
			WP_CLI::log( 'Dry run: nothing was written.' );
		} else {
			try {
				$kit->write( $plan );
			} catch ( \RuntimeException $e ) {
				WP_CLI::error( $e->getMessage() );
			}

			$written = count( array_filter( $plan, fn( array $row ) => in_array( $row['status'], [ 'create', 'overwrite' ], true ) ) );

			WP_CLI::success( sprintf( 'Wrote %d files to %s.', $written, $options['theme_dir'] ) );
		}

		$settings = Settings::from_options();

		foreach ( [ ...$kit->instructions( $options, $skipped ), ...$kit->slide_title_instructions( $settings ), ...$kit->module_size_instructions( ModuleCustomizer::from_options(), $settings ) ] as $line ) {
			WP_CLI::log( $line );
		}
	}

	/**
	 * Reports the data that Divi and the other Elegant Themes products leave
	 * on the site, and the code that still uses it.
	 *
	 * The report lists post meta keys, options, user meta keys, posts of the
	 * Divi post types, terms of the Divi taxonomies, tables, cron events and
	 * cache folders, in groups by product. The `action` column tells if
	 * `cleanup` deletes the item, or why it keeps it. The `other` group holds
	 * `et_` names that no product group lists: check them before a cleanup.
	 * Add names or groups with the `s3s_divi_migration_leftovers` filter.
	 *
	 * The code scan reads the active theme and its parent, the paths that the
	 * `s3s_divi_migration_leftovers_scan_paths` filter adds, and the paths
	 * given here. Each hit is code that reads Divi data or styles Divi markup.
	 *
	 * ## OPTIONS
	 *
	 * [<path>...]
	 * : More folders or files to scan.
	 *
	 * [--skip-scan]
	 * : Report the stored data only.
	 *
	 * [--format=<format>]
	 * : Output format. The JSON output is one object with `items` and `hits`.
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
	 *     wp divi-migration leftovers
	 *     wp divi-migration leftovers wp-content/mu-plugins --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function leftovers( array $args, array $assoc_args ): void {
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		$groups = Leftovers\Catalog::groups();
		$items  = Leftovers\Inventory::find( $groups );
		$rows   = $this->leftover_rows( $items, $groups, Leftovers\Catalog::active_products(), false );
		$hits   = self::flag( $assoc_args, 'skip-scan' ) ? [] : Leftovers\Scan::run( $this->scan_paths( $args ), Leftovers\Catalog::code_patterns() );

		if ( 'json' === $format ) {
			WP_CLI::line(
				(string) wp_json_encode(
					[
						'items' => $rows,
						'hits'  => $hits,
					],
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				)
			);
			return;
		}

		WP_CLI\Utils\format_items( $format, $rows, self::LEFTOVER_FIELDS );

		if ( 'table' !== $format ) {
			if ( [] !== $hits ) {
				WP_CLI::warning( sprintf( 'The code scan found %d places that use Divi data or markup. Use --format=table or json to list them.', count( $hits ) ) );
			}
			return;
		}

		foreach ( $this->group_totals( $rows, $groups ) as $line ) {
			WP_CLI::log( $line );
		}

		$this->report_hits( $hits, self::flag( $assoc_args, 'skip-scan' ) );
	}

	/**
	 * Deletes the data that Divi and the other Elegant Themes products leave on the site.
	 *
	 * Run it after the owner accepts the migration. It deletes the items that
	 * `leftovers` marks `delete`, in this order: posts of the Divi post types,
	 * terms of the Divi taxonomies, post meta, user meta, options, cron
	 * events, tables and cache folders. It keeps the data of an active
	 * product: the Divi or Extra theme, or the Divi Builder, Bloom or Monarch
	 * plugin. It keeps the backups that `reset` needs and the form map,
	 * unless `--include-backup` is passed.
	 *
	 * The command stops before it deletes anything when the code scan finds
	 * code that still uses Divi data or markup (see `leftovers`). It also
	 * stops when it would delete the Divi data while posts still hold Divi
	 * shortcodes, unless `--allow-divi-content` is passed. A real run
	 * needs `--export=<file>`, which exports the database first, or
	 * `--skip-export` when a backup exists. It lists the items that it deletes,
	 * then asks for the site URL, unless `--yes` is passed.
	 *
	 * ## OPTIONS
	 *
	 * [<path>...]
	 * : More folders or files to scan.
	 *
	 * [--dry-run]
	 * : List what a real run would delete. Delete nothing. The exit code is 1 when the code scan or the Divi shortcodes would stop a real run.
	 *
	 * [--group=<groups>]
	 * : Comma-separated groups to clean: monarch, bloom, divi, et-core, other, backup, or a group that a filter adds. Default: all.
	 *
	 * [--include-backup]
	 * : Also delete the original content that `convert` keeps for `reset`, and the form map. After this, `reset` cannot restore a post.
	 *
	 * [--allow-divi-content]
	 * : Delete the Divi data also while posts still hold Divi shortcodes. Those posts can then lose their layout for good.
	 *
	 * [--export=<file>]
	 * : Export the database to this file first. The file must not exist, and must be outside the web root, the WordPress directory and the content directory.
	 *
	 * [--skip-export]
	 * : Run without an export. Use it only when a backup of the site exists.
	 *
	 * [--yes]
	 * : Skip the typed confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp divi-migration cleanup --dry-run
	 *     wp divi-migration cleanup --export=$HOME/pre-cleanup.sql
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function cleanup( array $args, array $assoc_args ): void {
		$dry_run        = self::flag( $assoc_args, 'dry-run' );
		$include_backup = self::flag( $assoc_args, 'include-backup' );
		$groups         = Leftovers\Catalog::groups();
		$selected       = isset( $assoc_args['group'] ) ? $this->list_option( $assoc_args, 'group' ) : array_keys( $groups );
		$unknown        = array_diff( $selected, array_keys( $groups ) );

		if ( [] !== $unknown ) {
			WP_CLI::error( sprintf( 'Unknown group: %s. Groups: %s.', implode( ', ', $unknown ), implode( ', ', array_keys( $groups ) ) ) );
		}

		$items  = array_values( array_filter( Leftovers\Inventory::find( $groups ), fn( array $item ) => in_array( $item['group'], $selected, true ) ) );
		$rows   = $this->leftover_rows( $items, $groups, Leftovers\Catalog::active_products(), $include_backup );
		$delete = [];

		foreach ( $rows as $index => $row ) {
			if ( 'delete' === $row['action'] ) {
				$delete[] = $items[ $index ];
			}
		}

		if ( [] === $delete ) {
			WP_CLI::success( 'Nothing to delete.' );
			return;
		}

		$hits    = Leftovers\Scan::run( $this->scan_paths( $args ), Leftovers\Catalog::code_patterns() );
		$stopped = [] !== $hits;

		if ( $stopped ) {
			$this->report_hits( $hits, false );

			$message = sprintf( 'The code still uses Divi data or markup in %d places. Change that code, then run the cleanup again.', count( $hits ) );

			if ( ! $dry_run ) {
				WP_CLI::error( "{$message} Nothing was deleted." );
			}

			WP_CLI::warning( "{$message} A real run stops here." );
		}

		if ( ! self::flag( $assoc_args, 'allow-divi-content' ) && in_array( 'divi', array_column( $delete, 'group' ), true ) ) {
			$stopped = $this->check_divi_content( (array) ( $groups['divi']['post_type'] ?? [] ), $dry_run ) || $stopped;
		}

		$bytes = array_sum( array_column( $delete, 'bytes' ) );

		if ( $dry_run ) {
			WP_CLI\Utils\format_items( 'table', $rows, self::LEFTOVER_FIELDS );

			$summary = sprintf( '%d items (%s)', count( $delete ), size_format( $bytes ) );

			if ( $stopped ) {
				WP_CLI::warning( "A real run would stop and delete nothing. Without the problems above, it would delete {$summary}." );
				WP_CLI::halt( 1 );
			}

			WP_CLI::success( "Would delete {$summary}. Nothing was deleted." );
			return;
		}

		$export = (string) ( $assoc_args['export'] ?? '' );
		$skip   = self::flag( $assoc_args, 'skip-export' );

		if ( '' === $export && ! $skip ) {
			WP_CLI::error( 'Pass --export=<file> to export the database first, or --skip-export when a backup of the site exists.' );
		}

		if ( '' !== $export && $skip ) {
			WP_CLI::error( 'Pass --export or --skip-export, not both.' );
		}

		WP_CLI\Utils\format_items( 'table', array_values( array_filter( $rows, fn( array $row ) => 'delete' === $row['action'] ) ), self::LEFTOVER_FIELDS );

		if ( ! self::flag( $assoc_args, 'yes' ) ) {
			$this->confirm_site( count( $delete ) );
		}

		if ( '' !== $export ) {
			$this->export_database( $export );
		}

		$failed = 0;

		foreach ( $delete as $item ) {
			try {
				$count = Leftovers\Cleaner::delete( $item );
				WP_CLI::log( sprintf( 'Deleted %s %s (%d).', $item['kind'], $item['name'], $count ) );
			} catch ( \RuntimeException $error ) {
				WP_CLI::warning( sprintf( 'Failed: %s %s: %s', $item['kind'], $item['name'], $error->getMessage() ) );
				++$failed;
			}
		}

		$deleted = count( $delete ) - $failed;
		$summary = sprintf( 'Deleted %d of %d items.', $deleted, count( $delete ) );

		if ( $failed > 0 ) {
			WP_CLI::warning( $summary );
			WP_CLI::halt( 1 );
		}

		WP_CLI::success( $summary );
	}

	/**
	 * Returns a post's block markup.
	 *
	 * @param WP_Post               $post       Post.
	 * @param Converter             $converter  Converter.
	 * @param Serializer\Serializer $serializer Serializer.
	 * @param bool                  $classic    Whether the post holds classic content.
	 * @return string
	 */
	private function post_markup( WP_Post $post, Converter $converter, Serializer\Serializer $serializer, bool $classic ): string {
		if ( $classic ) {
			// Classic content gets its paragraphs on display, from wpautop(). Then
			// shortcode_unautop() takes the paragraph from a shortcode on its own line.
			return $serializer->serialize( [ Spec::raw( shortcode_unautop( wpautop( Content::source( $post ) ) ) ) ] );
		}

		return $serializer->serialize( $converter->convert_post( $post ) );
	}

	/**
	 * Converts one post and returns its table row.
	 *
	 * An error thrown while the post converts or saves fails that post only.
	 *
	 * @param WP_Post  $post    Post.
	 * @param Map      $map     Migration map.
	 * @param bool     $classic Whether to convert classic content.
	 * @param bool     $force   Whether to save posts that would be skipped (see `convert`).
	 * @param bool     $dry_run Whether to report without saving.
	 * @param string[] $types           Selected post types.
	 * @param string[] $states          Selected post statuses.
	 * @param string[] $no_block_editor Selected post types to skip because they do not use the block editor.
	 * @return array<string, int|string> Row with the post's status, fallback modules, missing blocks and notes.
	 */
	private function convert_one( WP_Post $post, Map $map, bool $classic, bool $force, bool $dry_run, array $types, array $states, array $no_block_editor = [] ): array {
		$row = [
			'ID'        => $post->ID,
			'post_type' => $post->post_type,
			'title'     => $post->post_title,
			'status'    => $this->skip_reason( $post, $classic, $force, $types, $states ),
			'fallback'  => '',
			'missing'   => '',
			'notes'     => '',
		];

		if ( '' !== $row['status'] ) {
			return $row;
		}

		try {
			// The first pass creates no forms: only a post that is saved gets its forms.
			$converter          = Converter::create( $map );
			$converter->dry_run = true;

			if ( $this->skips_for_editor( $post, $converter, $classic, $no_block_editor ) ) {
				$row['status'] = self::NO_BLOCK_EDITOR;

				return $row;
			}

			$serializer = $converter->serializer();
			$markup     = $this->post_markup( $post, $converter, $serializer, $classic );
			$trimmed    = trim( $markup );

			$missing = array_values( array_unique( array_merge( $serializer->missing, $serializer->unsupported ) ) );
			$pass    = self::pass_report( $converter, $serializer );
			$notes   = $pass['notes'];

			$row['fallback'] = implode( ', ', $pass['fallback'] );
			$row['missing']  = implode( ', ', $missing );

			if ( [] !== $missing && ! $force ) {
				$row['status'] = 'skipped';
			} elseif ( '' === $trimmed && ! $force ) {
				$row['status'] = 'skipped: empty result';
			} elseif ( $dry_run ) {
				$row['status'] = 'converted';

				array_push( $notes, ...PageLayout::plan( $post, $map )['notes'] );

				$excerpt        = $this->excerpt( $post, $map, true );
				$row['excerpt'] = $excerpt['outcome'];

				array_push( $notes, ...$excerpt['notes'] );
			} else {
				$converter          = Converter::create( $map );
				$converter->dry_run = false;
				$serializer         = $converter->serializer();
				$markup             = $this->post_markup( $post, $converter, $serializer, $classic );

				// The save pass creates the forms, so its report holds a form that could not be created.
				$pass            = self::pass_report( $converter, $serializer );
				$notes           = $pass['notes'];
				$row['fallback'] = implode( ', ', $pass['fallback'] );

				$saved         = $this->save( $post, $markup, $classic );
				$row['status'] = $saved['status'];

				if ( '' !== $saved['filtered'] ) {
					$notes[] = $saved['filtered'];
				}

				if ( '' !== $saved['note'] ) {
					$notes[] = $saved['note'];
				}

				if ( 'converted' === $saved['status'] ) {
					$layout = PageLayout::plan( $post, $map );

					PageLayout::apply( $post, $layout['template'] );

					array_push( $notes, ...$layout['notes'] );

					$excerpt        = $this->excerpt( $post, $map, false );
					$row['excerpt'] = $excerpt['outcome'];

					array_push( $notes, ...$excerpt['notes'] );
				}
			}

			$row['notes'] = implode( '; ', $notes );
		} catch ( \Throwable $error ) {
			$row['status'] = 'failed: ' . $error->getMessage();
		}

		return $row;
	}

	/**
	 * Writes Divi's archive excerpt into a converted post's empty excerpt,
	 * when the map's `excerpts` is `divi`. A dry run writes nothing.
	 *
	 * @param WP_Post $post    Post.
	 * @param Map     $map     Migration map.
	 * @param bool    $dry_run Whether to report without saving.
	 * @return array{outcome: string, notes: string[]} Outcome (see Excerpt::plan()) and report notes.
	 */
	private function excerpt( WP_Post $post, Map $map, bool $dry_run ): array {
		$result = [
			'outcome' => '',
			'notes'   => [],
		];

		if ( 'divi' !== ( $map->settings['excerpts'] ?? 'keep' ) ) {
			return $result;
		}

		$current = get_post( $post->ID );
		$plan    = Excerpt::plan( $current instanceof WP_Post ? $current : $post );

		$result['outcome'] = $plan['outcome'];

		if ( '' !== $plan['note'] ) {
			$result['notes'][] = $plan['note'];
		}

		if ( 'written' === $plan['outcome'] && ! $dry_run && ! Excerpt::write( $post, $plan['excerpt'] ) ) {
			$result['outcome'] = 'not written';
			$result['notes'][] = 'excerpt not written: the save failed';
		}

		return $result;
	}

	/**
	 * Whether a post has one of the selected post types and statuses. A
	 * revision is never selected.
	 *
	 * @param WP_Post  $post   Post.
	 * @param string[] $types  Selected post types.
	 * @param string[] $states Selected post statuses.
	 * @return bool
	 */
	private function is_selected( WP_Post $post, array $types, array $states ): bool {
		return 'revision' !== $post->post_type
			&& in_array( $post->post_type, $types, true )
			&& in_array( $post->post_status, $states, true );
	}

	/**
	 * Returns why a post is not converted, or an empty string when it is.
	 *
	 * @param WP_Post  $post    Post.
	 * @param bool     $classic Whether to convert classic content.
	 * @param bool     $force   Whether to convert posts edited after their conversion.
	 * @param string[] $types   Selected post types.
	 * @param string[] $states  Selected post statuses.
	 * @return string
	 */
	private function skip_reason( WP_Post $post, bool $classic, bool $force, array $types, array $states ): string {
		if ( ! $this->is_selected( $post, $types, $states ) ) {
			return 'skipped: post type or status not selected';
		}

		if ( $classic && ! Content::is_classic( $post ) ) {
			return 'skipped: not classic content';
		}

		if ( ! $classic && ! Content::is_divi( Content::source( $post ) ) ) {
			return 'skipped: not Divi content';
		}

		if ( ! $force && Content::is_edited( $post ) ) {
			return 'skipped: edited after conversion';
		}

		return '';
	}

	/**
	 * Backs up a post's original content, saves its block markup, and marks
	 * it as converted.
	 *
	 * The post keeps its status, its dates and its modified date, so a
	 * scheduled post whose date has passed is not published. The save
	 * filters are removed again after the save, also when it throws.
	 *
	 * A backup exists only for a post that is marked as converted. When the
	 * save fails, the backup that this call created is deleted, so a later
	 * edit of the post is not lost to a later conversion or reset. A backup
	 * from an earlier conversion stays, unless it is outdated (see
	 * Content::backup()). When the save throws after the
	 * content was written, the post is marked as converted, and the row gets
	 * the error as a note.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $markup  Block markup.
	 * @param bool    $classic Whether the post holds classic content.
	 * @return array{status: string, filtered: string, note: string} Status (`converted`, or `failed: <reason>`),
	 *                                                                a note about what the save filters removed,
	 *                                                                and a note about the save; an empty string without a note.
	 * @throws \Throwable The error of a save that threw before it wrote the content.
	 */
	private function save( WP_Post $post, string $markup, bool $classic = false ): array {
		$had_backup = metadata_exists( 'post', $post->ID, Content::BACKUP_META );

		if ( ! Content::backup( $post ) ) {
			return [
				'status'   => 'failed: the original content could not be backed up',
				'filtered' => '',
				'note'     => '',
			];
		}

		$this->add_author_save_filters( $post );

		try {
			$result = Content::update_content( $post, $markup );
		} catch ( \Throwable $error ) {
			$result = $error;
		} finally {
			$this->remove_save_filters();
		}

		$notes = [];

		if ( $result instanceof \Throwable ) {
			clean_post_cache( $post->ID );

			// The content changed, so the save wrote it before the error.
			if ( (string) get_post_field( 'post_content', $post->ID, 'raw' ) === $post->post_content ) {
				$this->delete_new_backup( $post, $had_backup );

				throw $result;
			}

			$notes[] = 'error after the save: ' . $result->getMessage();
		} elseif ( is_wp_error( $result ) ) {
			$this->delete_new_backup( $post, $had_backup );

			return [
				'status'   => 'failed: ' . $result->get_error_message(),
				'filtered' => '',
				'note'     => '',
			];
		}

		Content::mark_converted( $post, $classic );

		$kept = Content::keep_dates_and_status( $post );

		if ( is_wp_error( $kept ) ) {
			$notes[] = $kept->get_error_message();
		}

		$saved = (string) get_post_field( 'post_content', $post->ID, 'raw' );

		return [
			'status'   => 'converted',
			'filtered' => Content::filter_note( $markup, $saved ),
			'note'     => implode( '; ', $notes ),
		];
	}

	/**
	 * Deletes the backup of a post whose save failed, when the backup did not
	 * exist before the save.
	 *
	 * @param WP_Post $post       Post.
	 * @param bool    $had_backup Whether the post had a backup before the save.
	 * @return void
	 */
	private function delete_new_backup( WP_Post $post, bool $had_backup ): void {
		if ( ! $had_backup ) {
			delete_post_meta( $post->ID, Content::BACKUP_META );
		}
	}

	/**
	 * Removes the kses filters and the filters that strip block custom CSS,
	 * so content saves as it is.
	 *
	 * @return void
	 */
	private function remove_save_filters(): void {
		kses_remove_filters();
		remove_filter( 'content_save_pre', [ Content::class, 'hex_colors_slashed' ], 7 );
		remove_filter( 'content_save_pre', [ Content::class, 'hold_table_widths' ], 7 );
		remove_filter( 'content_save_pre', [ Content::class, 'restore_table_widths' ], 11 );
		remove_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
		remove_filter( 'content_filtered_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
	}

	/**
	 * Adds the content filters that core applies for the post author: the
	 * kses filters without `unfiltered_html`, and the custom CSS filter
	 * without `edit_css`.
	 *
	 * Only `content_save_pre` gets them, so the title, excerpt and filtered
	 * content, which the save does not change, are not filtered again.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	private function add_author_save_filters( WP_Post $post ): void {
		Content::add_author_save_filters( (int) $post->post_author );
	}

	/**
	 * Puts back the save filters that core sets for the current user, after
	 * a command removed them.
	 *
	 * @return void
	 */
	private function restore_save_filters(): void {
		kses_init();

		if ( ! current_user_can( 'edit_css' ) ) {
			add_filter( 'content_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
			add_filter( 'content_filtered_save_pre', 'wp_strip_custom_css_from_blocks', 8 );
		}
	}

	/**
	 * Warns about each block that a serializer wrote no markup for.
	 *
	 * @param Serializer\Serializer $serializer Serializer.
	 * @return void
	 */
	private function warn_missing( Serializer\Serializer $serializer ): void {
		foreach ( array_unique( array_merge( $serializer->missing, $serializer->unsupported ) ) as $name ) {
			WP_CLI::warning( sprintf( 'No markup for %s: the block is not registered or has no save.', $name ) );
		}
	}

	/**
	 * Returns the selected post types whose posts `convert` and `classes`
	 * skip: registered post types that do not use the block editor. With
	 * `--include-classic-editor-types`, returns no post type.
	 *
	 * A post type that is not registered, such as a Divi post type after the
	 * theme switch, is not skipped. No editor is known for it yet, and the
	 * site plugin can register it for the block editor.
	 *
	 * @param array    $assoc_args Associative arguments.
	 * @param string[] $types      Selected post types.
	 * @return string[]
	 */
	private function no_block_editor_types( array $assoc_args, array $types ): array {
		if ( self::flag( $assoc_args, 'include-classic-editor-types' ) ) {
			return [];
		}

		// Core opens the block editor when the filtered value is truthy, so the same test applies here.
		return array_values(
			array_filter( $types, fn( string $type ) => post_type_exists( $type ) && ! (bool) use_block_editor_for_post_type( $type ) )
		);
	}

	/**
	 * Whether a post is skipped because its post type does not use the block
	 * editor. A product whose layout holds only WooCommerce modules is not
	 * skipped: its restored description stays classic content, which the
	 * classic editor edits. The check runs before the conversion, so a post
	 * that would fail to convert is skipped too.
	 *
	 * @param WP_Post   $post            Post.
	 * @param Converter $converter       Converter.
	 * @param bool      $classic         Whether the post holds classic content.
	 * @param string[]  $no_block_editor Post types to skip.
	 * @return bool
	 */
	private function skips_for_editor( WP_Post $post, Converter $converter, bool $classic, array $no_block_editor ): bool {
		if ( ! in_array( $post->post_type, $no_block_editor, true ) ) {
			return false;
		}

		return $classic || null === $converter->product_description( $post );
	}

	/**
	 * Warns about the posts that `convert` or `classes` skipped because their
	 * post type does not use the block editor: each post type with its count,
	 * and the option that includes them.
	 *
	 * @param array[] $rows Rows with the `post_type` and `status` of each post.
	 * @return void
	 */
	private function warn_no_block_editor( array $rows ): void {
		$counts = [];

		foreach ( $rows as $row ) {
			if ( self::NO_BLOCK_EDITOR === $row['status'] ) {
				$counts[ $row['post_type'] ] = ( $counts[ $row['post_type'] ] ?? 0 ) + 1;
			}
		}

		if ( [] === $counts ) {
			return;
		}

		$items = [];

		foreach ( $counts as $type => $count ) {
			$items[] = sprintf( '%s (%d)', $type, $count );
		}

		WP_CLI::warning(
			sprintf(
				'Skipped post types that do not use the block editor: %s. Editors would edit their blocks in the classic editor. Pass --include-classic-editor-types to include them.',
				implode( ', ', $items )
			)
		);
	}

	/**
	 * Warns about each note of a conversion, the notes that `convert` lists.
	 * When a form target could not build a contact form or a Bloom opt-in and
	 * no user is set, also tells how to run the command, because WS Form
	 * creates forms only for a user who may.
	 *
	 * @param Converter             $converter  Converter.
	 * @param Serializer\Serializer $serializer Serializer.
	 * @return void
	 */
	private function warn_notes( Converter $converter, Serializer\Serializer $serializer ): void {
		$notes = self::pass_report( $converter, $serializer )['notes'];

		foreach ( $notes as $note ) {
			WP_CLI::warning( $note );
		}

		$need_user = array_filter( $notes, fn( string $note ) => self::needs_user( $note ) );
		$user_id   = get_current_user_id();

		if ( [] !== $need_user && 0 === $user_id ) {
			WP_CLI::warning( 'No user is set. Run the command with --user=<admin>: WS Form creates forms only for a user who may.' );
		}
	}

	/**
	 * Whether a note is about a contact form or a Bloom opt-in that the form
	 * target could not build, such as `et_pb_contact_form kept: <error>` or
	 * `Bloom opt-in <id> kept: <error>`. A user can change this outcome,
	 * because the form plugin creates forms only for a user who may. Other
	 * kept modules, and forms kept because no form plugin is active, do not
	 * need a user.
	 *
	 * @param string $note Note.
	 * @return bool
	 */
	private static function needs_user( string $note ): bool {
		// The reason is the form plugin's error, which can be empty or span lines.
		$is_form_note = preg_match( '/^(?:et_pb_contact_form|Bloom opt-in .+?) kept: (.*?)(?: \(\d+\))?$/sD', $note, $matches );

		if ( 1 !== $is_form_note ) {
			return false;
		}

		return self::NO_FORM_PLUGIN !== $matches[1];
	}

	/**
	 * Returns the migration map from the `--map` option, or an empty map.
	 *
	 * @param array $assoc_args Associative arguments.
	 * @return Map
	 */
	private function map( array $assoc_args ): Map {
		if ( ! isset( $assoc_args['map'] ) ) {
			return new Map();
		}

		$map = Map::from_file( (string) $assoc_args['map'] );

		if ( $map instanceof WP_Error ) {
			WP_CLI::error( $map->get_error_message() );
		}

		return $map;
	}

	/**
	 * Reads a comma-separated list option: splits it, trims each item and drops
	 * empty items. Stops with an error when no item is left.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Option name.
	 * @param string $fallback   List to use when the option is not set.
	 * @return string[]
	 */
	private function list_option( array $assoc_args, string $name, string $fallback = '' ): array {
		$value = (string) ( $assoc_args[ $name ] ?? $fallback );
		$items = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), fn( string $item ) => '' !== $item ) );

		if ( [] === $items ) {
			WP_CLI::error( sprintf( 'The --%s option needs at least one comma-separated value.', $name ) );
		}

		return $items;
	}

	/**
	 * Whether a flag is on.
	 *
	 * WP-CLI sets `--no-<flag>` to false and `--<flag>=<value>` to the value.
	 * So a negated flag, and values such as `0`, `false` and `no`, turn the
	 * flag off.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param string $name       Flag name.
	 * @return bool
	 */
	private static function flag( array $assoc_args, string $name ): bool {
		return filter_var( WP_CLI\Utils\get_flag_value( $assoc_args, $name, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Returns a file's contents, or stops with an error.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	private function read_file( string $path ): string {
		if ( ! is_readable( $path ) ) {
			WP_CLI::error( sprintf( 'Cannot read %s.', $path ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return (string) file_get_contents( $path );
	}

	/**
	 * Adds a node's modules to the counts.
	 *
	 * @param Node  $node   Parsed node.
	 * @param int   $id     Post ID.
	 * @param array $counts Counts keyed by tag.
	 * @return void
	 */
	private function count( Node $node, int $id, array &$counts ): void {
		foreach ( $node->children as $child ) {
			$counts[ $child->tag ]['uses']         = ( $counts[ $child->tag ]['uses'] ?? 0 ) + 1;
			$counts[ $child->tag ]['posts'][ $id ] = true;

			foreach ( array_keys( $child->attrs ) as $name ) {
				$counts[ $child->tag ]['settings'][ $name ] = true;
			}

			$counts[ $child->tag ]['settings'] ??= [];

			$this->count( $child, $id, $counts );
		}
	}

	/**
	 * Returns the default post types of `routes`: the viewable public post
	 * types, except attachments.
	 *
	 * @return string[]
	 */
	private static function route_types(): array {
		$types = array_filter(
			get_post_types( [ 'public' => true ] ),
			fn( string $type ) => 'attachment' !== $type && is_post_type_viewable( $type )
		);

		return array_values( $types );
	}

	/**
	 * Returns the URL of a post that can be a route, with an empty note, or
	 * an empty URL with the reason the post is not a route.
	 *
	 * @param WP_Post  $post  Post.
	 * @param string[] $types Post types of the routes.
	 * @return array{0: string, 1: string}
	 */
	private function route_url( WP_Post $post, array $types ): array {
		if ( 'et_pb_layout' === $post->post_type ) {
			return [ '', 'Library item' ];
		}

		if ( in_array( $post->post_type, Coverage\TemplateRoutes::LAYOUT_TYPES, true ) ) {
			return [ '', 'no live Theme Builder template uses it' ];
		}

		if ( ! in_array( $post->post_type, $types, true ) || ! is_post_type_viewable( $post->post_type ) ) {
			return [ '', 'post type not viewable' ];
		}

		if ( 'publish' !== $post->post_status ) {
			return [ '', $post->post_status ];
		}

		if ( '' !== $post->post_password ) {
			return [ '', 'password-protected' ];
		}

		if ( (int) get_option( 'page_for_posts' ) === $post->ID ) {
			return [ '', 'posts page' ];
		}

		$url = get_permalink( $post );

		return is_string( $url ) && '' !== $url ? [ $url, '' ] : [ '', 'no permalink' ];
	}

	/**
	 * Returns the number of modules in a parsed node, sections, rows and
	 * columns included.
	 *
	 * @param Node $node Parsed node.
	 * @return int
	 */
	private static function module_count( Node $node ): int {
		$count = 0;

		foreach ( $node->children as $child ) {
			$count += 1 + self::module_count( $child );
		}

		return $count;
	}

	/**
	 * Prints the settings coverage rows. The table format adds the totals per
	 * status and the posts that use ignored settings or modules without a rule.
	 *
	 * @param Coverage\Report $coverage Coverage report.
	 * @param string          $format   Output format.
	 * @return void
	 */
	private function report_coverage( Coverage\Report $coverage, string $format ): void {
		WP_CLI\Utils\format_items( $format, $coverage->rows(), Coverage\Report::FIELDS );

		if ( 'table' !== $format ) {
			return;
		}

		$summary = $coverage->summary();
		$totals  = [];

		foreach ( $summary['statuses'] as $status => $total ) {
			$totals[] = sprintf( '%s %d (%d uses)', $status, $total['rows'], $total['uses'] );
		}

		WP_CLI::log( sprintf( 'Settings per status: %s', implode( ', ', $totals ) ) );
		WP_CLI::log( sprintf( 'Default-only settings, not in the totals: %d (%d uses)', $summary['default_only']['rows'], $summary['default_only']['uses'] ) );
		WP_CLI::log( sprintf( 'Posts with ignored settings: %d', $summary['ignored_posts'] ) );
		WP_CLI::log( sprintf( 'Posts with modules or shortcodes without a rule: %d', $summary['no_rule_posts'] ) );
	}

	/**
	 * Returns the page setting defaults that depend on the site: the gutter
	 * width of Divi's theme options, which pages use when their own is
	 * empty.
	 *
	 * @return array<string, string>
	 */
	private function page_defaults(): array {
		if ( ! function_exists( 'et_get_option' ) ) {
			return [];
		}

		$gutter_width = et_get_option( 'gutter_width', '3' );

		return is_scalar( $gutter_width ) ? [ '_et_pb_gutter_width' => (string) $gutter_width ] : [];
	}

	/**
	 * Prints the installed, tested and content Divi versions, then warns when
	 * they differ from the tested version.
	 *
	 * @param array<string, int> $builds Module count keyed by `_builder_version`.
	 * @param bool               $verbose Whether to print the versions.
	 * @return void
	 */
	private function report_versions( array $builds, bool $verbose ): void {
		if ( $verbose ) {
			$installed = DiviVersion::installed();
			$versions  = [];

			uksort( $builds, 'version_compare' );

			foreach ( $builds as $version => $count ) {
				$versions[] = sprintf( '%s (%d)', $version, $count );
			}

			WP_CLI::log( sprintf( 'Divi installed: %s', null === $installed ? 'not found' : $installed['version'] . ' (' . $installed['source'] . ')' ) );
			WP_CLI::log( sprintf( 'Divi tested: %s', DiviVersion::TESTED ) );
			WP_CLI::log( sprintf( 'Content builder versions (modules): %s', [] === $versions ? 'none' : implode( ', ', $versions ) ) );
		}

		$this->warn_versions( $builds );
	}

	/**
	 * Warns when the installed Divi version or the content's builder versions
	 * differ from the tested version.
	 *
	 * @param array<string, int> $builds Module count keyed by `_builder_version`.
	 * @return void
	 */
	private function warn_versions( array $builds ): void {
		$installed = DiviVersion::installed();
		$warning   = DiviVersion::warning( null === $installed ? '' : $installed['version'], $builds );

		if ( '' !== $warning ) {
			WP_CLI::warning( $warning );
		}
	}

	/**
	 * Returns the notes of a conversion report: one note per tag and outcome
	 * that is not routine, such as `et_pb_text not converted: list text alignment`.
	 * A note gets its count when the outcome occurs more than once.
	 *
	 * @param array<string, array<string, int>> $report Outcome counts keyed by module tag.
	 * @return string[]
	 */
	private static function report_notes( array $report ): array {
		$notes = [];

		foreach ( $report as $tag => $outcomes ) {
			foreach ( $outcomes as $outcome => $count ) {
				if ( in_array( $outcome, self::ROUTINE_OUTCOMES, true ) || str_starts_with( $outcome, 'target: ' ) ) {
					continue;
				}

				$notes[] = $count > 1 ? sprintf( '%s %s (%d)', $tag, $outcome, $count ) : $tag . ' ' . $outcome;
			}
		}

		return $notes;
	}

	/**
	 * Returns the `fallback` and `notes` values of one conversion pass: the
	 * modules that left a fallback marker, and the serializer and report notes.
	 *
	 * @param Converter             $converter  Converter that ran the pass.
	 * @param Serializer\Serializer $serializer Serializer that ran the pass.
	 * @return array{fallback: string[], notes: string[]}
	 */
	private static function pass_report( Converter $converter, Serializer\Serializer $serializer ): array {
		$report = $converter->report();

		return [
			'fallback' => array_keys( array_filter( $report, fn( array $outcomes ) => isset( $outcomes['fallback'] ) ) ),
			'notes'    => [ ...array_values( array_unique( [ ...$serializer->notes, ...$converter->pattern_notes ] ) ), ...self::report_notes( $report ) ],
		];
	}

	/**
	 * Returns the table rows of leftover items, each with its size and the
	 * action that `cleanup` takes: `delete`, or `keep:` and the reason.
	 *
	 * @param array[]              $items          Items from Leftovers\Inventory::find().
	 * @param array<string, array> $groups         Groups from Leftovers\Catalog::groups().
	 * @param string[]             $active         Active products.
	 * @param bool                 $include_backup Whether the cleanup deletes the backup group.
	 * @return array[] Rows, in the order of the items.
	 */
	private function leftover_rows( array $items, array $groups, array $active, bool $include_backup ): array {
		$rows = [];

		foreach ( $items as $item ) {
			$reason = Leftovers\Catalog::item_keep_reason( $item, $groups[ $item['group'] ] ?? [], $active, $include_backup, is_multisite() );
			$rows[] = [
				'group'    => $item['group'],
				'kind'     => $item['kind'],
				'name'     => $item['name'],
				'count'    => $item['count'],
				'size'     => size_format( $item['bytes'] ),
				'bytes'    => $item['bytes'],
				'autoload' => $item['autoload'],
				'action'   => '' === $reason ? 'delete' : "keep: {$reason}",
			];
		}

		return $rows;
	}

	/**
	 * Returns one line per group with its item count and size.
	 *
	 * @param array[]              $rows   Rows from leftover_rows().
	 * @param array<string, array> $groups Groups from Leftovers\Catalog::groups().
	 * @return string[]
	 */
	private function group_totals( array $rows, array $groups ): array {
		$totals = [];

		foreach ( $rows as $row ) {
			$totals[ $row['group'] ]['items'] = ( $totals[ $row['group'] ]['items'] ?? 0 ) + 1;
			$totals[ $row['group'] ]['bytes'] = ( $totals[ $row['group'] ]['bytes'] ?? 0 ) + $row['bytes'];
		}

		$lines = [];

		foreach ( $totals as $group => $total ) {
			$label   = $groups[ $group ]['label'] ?? $group;
			$lines[] = sprintf( '%s (%s): %d items, %s.', $label, $group, $total['items'], size_format( $total['bytes'] ) );
		}

		return $lines;
	}

	/**
	 * Prints the code scan hits as a table, or a line when there are none.
	 *
	 * @param array[] $hits    Hits from Leftovers\Scan::run().
	 * @param bool    $skipped Whether the scan did not run.
	 * @return void
	 */
	private function report_hits( array $hits, bool $skipped ): void {
		if ( $skipped ) {
			WP_CLI::log( 'Code scan: skipped (--skip-scan).' );
			return;
		}

		if ( [] === $hits ) {
			WP_CLI::log( 'Code scan: no code uses Divi data or markup.' );
			return;
		}

		$rows = array_map(
			fn( array $hit ) => [
				'place'   => "{$hit['file']}:{$hit['line']}",
				'pattern' => $hit['pattern'],
				'match'   => $hit['match'],
			],
			$hits
		);

		WP_CLI::warning( sprintf( 'Code scan: %d places use Divi data or markup.', count( $hits ) ) );
		WP_CLI\Utils\format_items( 'table', $rows, [ 'place', 'pattern', 'match' ] );
	}

	/**
	 * Returns the paths that the code scan reads: the default paths and the
	 * paths given to the command. A path that does not exist stops the command.
	 *
	 * @param string[] $args Paths given to the command.
	 * @return string[]
	 */
	private function scan_paths( array $args ): array {
		foreach ( $args as $path ) {
			if ( ! file_exists( $path ) ) {
				WP_CLI::error( "The path to scan does not exist: {$path}" );
			}
		}

		return array_values( array_unique( [ ...Leftovers\Scan::default_paths(), ...$args ] ) );
	}

	/**
	 * Stops a real run, or warns in a dry run, when the current content of a
	 * post still holds Divi shortcodes. Revisions, trashed posts, auto-drafts
	 * and the posts that the cleanup deletes do not count.
	 *
	 * @param string[] $divi_types Divi post types.
	 * @param bool     $dry_run    Whether this is a dry run.
	 * @return bool Whether a post still holds Divi shortcodes.
	 */
	private function check_divi_content( array $divi_types, bool $dry_run ): bool {
		global $wpdb;

		$types        = [ 'revision', ...array_values( $divi_types ) ];
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$values       = [ '%' . $wpdb->esc_like( '[et_pb_' ) . '%', ...$types ];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built above.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ({$placeholders}) AND post_status NOT IN ('trash', 'auto-draft') ORDER BY ID", $values ) );

		if ( [] === $ids ) {
			return false;
		}

		$message = sprintf( '%d posts still hold Divi shortcodes (first IDs: %s). Convert them first, or pass --allow-divi-content.', count( $ids ), implode( ', ', array_slice( $ids, 0, 5 ) ) );

		if ( $dry_run ) {
			WP_CLI::warning( "{$message} A real run stops here." );
			return true;
		}

		WP_CLI::error( "{$message} Nothing was deleted." );
	}

	/**
	 * Asks for the site URL, and stops when the typed text does not match.
	 *
	 * @param int $count Number of items to delete.
	 * @return void
	 */
	private function confirm_site( int $count ): void {
		$home = home_url();

		fwrite( STDOUT, "\nThe cleanup deletes {$count} items from {$home}.\nType the site URL to continue: " ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$typed = trim( (string) fgets( STDIN ) );

		if ( $typed !== $home ) {
			WP_CLI::error( 'The typed text does not match the site URL. Nothing was deleted.' );
		}
	}

	/**
	 * Exports the database to a new file with mode 600, and stops when the
	 * export fails.
	 *
	 * @param string $file Export file. It must not exist, and must be outside the web root, the WordPress directory and the content directory.
	 * @return void
	 */
	private function export_database( string $file ): void {
		if ( ! str_starts_with( $file, '/' ) ) {
			$file = getcwd() . '/' . $file;
		}

		// The folder is resolved, so a symlink or `..` cannot hide that the file is inside a root.
		$dir = realpath( dirname( $file ) );

		if ( false === $dir || ! is_dir( $dir ) ) {
			WP_CLI::error( 'The folder of the export file does not exist: ' . dirname( $file ) );
		}

		$file = rtrim( $dir, '/' ) . '/' . basename( $file );

		if ( file_exists( $file ) || is_link( $file ) ) {
			WP_CLI::error( "The export file exists already: {$file}" );
		}

		$home_root = Cutover\Cutover::home_root( (string) get_option( 'home' ), (string) get_option( 'siteurl' ), ABSPATH );
		$root      = Cutover\Cutover::inside_root( $file, [ ABSPATH, WP_CONTENT_DIR, $home_root ] );

		if ( null !== $root ) {
			WP_CLI::error( "The export file is inside {$root}, where the web server can serve it. Pick a file outside it." );
		}

		// The new process must export this site, also when an alias or a config file picks it.
		$config  = WP_CLI::get_config();
		$globals = Cutover\Cutover::global_args( is_array( $config ) ? $config : [] );
		$command = trim( "{$globals} db export " . escapeshellarg( $file ) . ' --porcelain' );

		// The export is private from its first byte.
		$umask = umask( 0077 );

		try {
			$result = WP_CLI::runcommand(
				$command,
				[
					'launch'     => true,
					'return'     => 'all',
					'exit_error' => false,
				]
			);
		} finally {
			umask( $umask );
		}

		if ( 0 !== (int) $result->return_code || ! is_file( $file ) ) {
			// The file did not exist before, so a partial export is safe to delete.
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}

			WP_CLI::error( 'The database export failed. Nothing was deleted. ' . trim( (string) $result->stderr ) );
		}

		Cutover\Log::lock_file( $file );
		WP_CLI::log( "Exported the database to {$file}." );
	}
}
