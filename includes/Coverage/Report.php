<?php

namespace S3S\WP\DiviMigration\Coverage;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\GlobalModule;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\ModulePresets;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Rules;
use S3S\WP\DiviMigration\Shortcodes\Census;
use S3S\WP\DiviMigration\Shortcodes\WooCommerce;
use S3S\WP\DiviMigration\Targets\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * Lists every Divi setting that content uses, with how the converter handles
 * it, so the settings it drops are known before a migration.
 *
 * Each row is a module tag, a setting family and a variant, with its
 * status: the status the module's rule declares (see `Declaration`),
 * `ignored` for a setting no rule declares, or `no-rule` for a module
 * without a rule. An `ignored` or `no-rule` row that the map's `accepted`
 * list covers is `accepted`. A module that the map skips or replaces has
 * one `handled` row, and the modules and text inside it have no rows.
 * Divi's page settings (`_et_pb_*` post meta) and the other shortcodes in
 * the modules' text have rows of their own. A bracketed name in the text
 * that no code registers as a shortcode is `text`: the page shows it as it
 * is.
 *
 * `uses` counts the values that change how the page looks (see `Effect`),
 * and `uses_all` counts every value. A row whose values all have no effect
 * is `default-only`: it keeps its status and comes last. A global module
 * counts as Divi renders it, with its Library item's settings and content
 * (see `GlobalModule::resolve()`).
 */
class Report {

	/**
	 * Status of a module that no rule converts.
	 */
	const NO_RULE = 'no-rule';

	/**
	 * Status of an `ignored` or `no-rule` row that the map's `accepted` list covers.
	 */
	const ACCEPTED = 'accepted';

	/**
	 * Status of a bracketed name that is not a registered shortcode: the
	 * page shows it as text.
	 */
	const TEXT = 'text';

	/**
	 * Module column of the page setting rows.
	 */
	const PAGE = '(page)';

	/**
	 * Family column of a row about the whole module.
	 */
	const WHOLE_MODULE = '*';

	/**
	 * Prefix of Divi's page settings in post meta.
	 */
	const PAGE_META_PREFIX = '_et_pb_';

	/**
	 * Columns of the report.
	 */
	const FIELDS = [ 'module', 'family', 'variant', 'status', 'uses', 'uses_all', 'posts', 'sample', 'note' ];

	/**
	 * Sort rank per status: the settings to decide first.
	 */
	const RANKS = [
		Declaration::IGNORED      => 0,
		self::NO_RULE             => 0,
		Declaration::PARTIAL      => 1,
		Declaration::NOTED        => 2,
		self::ACCEPTED            => 2,
		Declaration::HANDLED      => 3,
		Declaration::IGNORED_META => 4,
		self::TEXT                => 5,
	];

	/**
	 * Longest page setting value that the note quotes.
	 */
	const VALUE_LENGTH = 40;

	/**
	 * Most page setting values that the note quotes.
	 */
	const VALUE_COUNT = 3;

	/**
	 * Note of a row whose values all have no effect.
	 */
	const DEFAULT_ONLY = 'default-only';

	/**
	 * Note start of a shortcode that is not a Divi module.
	 */
	const NOT_DIVI = 'not a Divi module';

	/**
	 * Declared settings, keyed by module tag.
	 *
	 * @var array<string, Declaration>
	 */
	private array $declared = [];

	/**
	 * Whether the rule of each tag declares its settings, keyed by tag.
	 *
	 * @var array<string, bool>
	 */
	private array $ruled = [];

	/**
	 * Uses of each module, keyed by tag.
	 *
	 * @var array<string, array>
	 */
	private array $modules = [];

	/**
	 * Uses of each setting, keyed by tag, family and variant.
	 *
	 * @var array<string, array<string, array<string, array>>>
	 */
	private array $settings = [];

	/**
	 * Uses of each page setting, with its values, keyed by meta key.
	 *
	 * @var array<string, array>
	 */
	private array $page = [];

	/**
	 * Library items whose global module is being added, keyed by ID, so a
	 * module that uses its own item is added once.
	 *
	 * @var array<int, true>
	 */
	private array $resolving = [];

	/**
	 * Uses of each shortcode found in the modules' text that is not a Divi
	 * module, with the tags of the modules that hold it and of those where
	 * it wraps modules, keyed by tag.
	 *
	 * @var array<string, array>
	 */
	private array $shortcodes = [];

	/**
	 * Creates a report.
	 *
	 * A rule that converts into a target declares the settings of the target
	 * that the registry picks. A rule without a target is left out, so its
	 * modules are `no-rule`, as `convert()` hands them to the fallback.
	 * Without a registry, a rule declares every setting it can read.
	 *
	 * @param array<string, Rules\Rule> $rules         Rules keyed by shortcode tag.
	 * @param Map                       $map           Migration map, for the modules it skips or replaces and the shortcodes it replaces.
	 * @param array<string, string>     $page_defaults Page setting defaults of the site, keyed by meta key (see `Effect::page()`).
	 * @param Targets|null              $targets       Target registry of the converter, or null.
	 * @param ModulePresets             $presets       Divi's Global Presets, for the modules of the Library items that global modules bring in.
	 */
	public function __construct( array $rules, private Map $map = new Map(), private array $page_defaults = [], ?Targets $targets = null, private ModulePresets $presets = new ModulePresets() ) {
		foreach ( $rules as $tag => $rule ) {
			if ( null !== $targets && $rule instanceof Rules\Targeted ) {
				$rule = $rule->for_targets( $targets );
			}

			if ( null === $rule ) {
				continue;
			}

			$this->ruled[ $tag ] = $rule instanceof Rules\Covered;

			if ( ! $rule instanceof Rules\Covered ) {
				continue;
			}

			// The converter applies the settings every module shares to the modules it converts with a rule. The rule's own declarations win.
			if ( $rule instanceof Rules\Module ) {
				$this->declared[ $tag ] = ( $this->declared[ $tag ] ?? Converter::coverage() )->merge( Rules\Module::shared_settings_coverage( (string) $tag ) );
			}

			foreach ( $rule->coverage( (string) $tag ) as $covered_tag => $declaration ) {
				$this->declared[ $covered_tag ] = ( $this->declared[ $covered_tag ] ?? Converter::coverage() )->merge( $declaration );
			}
		}
	}

	/**
	 * Declares the page settings the converter reads or notes, and the
	 * builder page settings that do not change how a page looks.
	 *
	 * @return Declaration
	 */
	public static function page_settings(): Declaration {
		return ( new Declaration() )
			->handled( [ Content::DIVI_BUILDER_META ], Declaration::DESKTOP, 'turned off by convert, restored by reset' )
			->handled( [ '_et_pb_excluded_global_options' ], Declaration::DESKTOP, 'settings a global module keeps from the page' )
			->partial( [ '_et_pb_old_content' ], Declaration::DESKTOP, 'read for products whose layout holds only WooCommerce modules' )
			->ignored( [ '_et_pb_side_nav' ], 'dot navigation; counts only when on' )
			->handled( [ '_et_pb_page_layout' ], Declaration::DESKTOP, 'convert sets the theme kit page template; builder pages keep the default template' )
			->partial( [ '_et_pb_product_page_layout' ], Declaration::DESKTOP, 'convert restores the description of a product layout, and the WooCommerce templates render the page' )
			->noted( [ '_et_pb_post_hide_nav' ], 'hides the header navigation until scroll; counts only when on or no' )
			->noted( [ '_et_pb_show_title' ], 'hides the title of a builder post; counts only when off' )
			->meta( [ '_et_pb_built_for_post_type', '_et_pb_static_css_file', '_et_pb_show_page_creation', '_et_pb_predefined_layout', '_et_pb_truncate_post', '_et_pb_truncate_post_date', '_et_pb_first_image', '_et_pb_enable_shortcode_tracking', '_et_pb_ab_current_shortcode', '_et_pb_ab_stats_refresh_interval', '_et_pb_module_type', '_et_pb_layout_applicability', '_et_pb_row_layout', '_et_pb_color_palette', '_et_pb_woo_page_content_status' ] );
	}

	/**
	 * Adds the modules of a post's parsed content, and the other shortcodes
	 * in their text. A module that the map skips or replaces counts with its
	 * own settings, but convert does not read the modules and text inside
	 * it, so they are not added. A global module counts as Divi renders it:
	 * the Library item's settings replace the page's own values, and the
	 * Library item's modules and text replace the page's when the item
	 * syncs its content.
	 *
	 * @param int  $id   Post ID.
	 * @param Node $node Parsed content.
	 * @return void
	 */
	public function add_content( int $id, Node $node ): void {
		$this->add_shortcodes( $id, $node );

		// The settings that a Library item leaves out of the sync belong to the item's module, at the top.
		$unsynced = 'root' === $node->tag ? Effect::unsynced( $id ) : [];

		foreach ( $node->children as $child ) {
			$layout_id = (int) $child->attr( 'global_module' );
			$rendered  = $layout_id > 0 && ! isset( $this->resolving[ $layout_id ] ) ? GlobalModule::resolve( $child, new Parser() ) : null;

			if ( null === $rendered ) {
				$this->add_module( $id, $child, $unsynced, $node );
				continue;
			}

			// The Library item's modules get their presets as the page's modules do.
			$this->presets->apply( $rendered );

			// The page's global modules keep their `global_module` row.
			$rendered->attrs['global_module'] = (string) $layout_id;

			$this->resolving[ $layout_id ] = true;

			try {
				$this->add_module( $id, $rendered, $unsynced, $node );
			} finally {
				unset( $this->resolving[ $layout_id ] );
			}
		}
	}

	/**
	 * Adds one module with its settings, then the modules and text inside it.
	 *
	 * A slide's settings count with the background settings it takes from
	 * its slider, as the converter merges them.
	 *
	 * @param int      $id       Post ID.
	 * @param Node     $module   Module node.
	 * @param string[] $unsynced Settings that the post, a Library item, leaves out of the sync.
	 * @param Node     $holder   Node that holds the module.
	 * @return void
	 */
	private function add_module( int $id, Node $module, array $unsynced, Node $holder ): void {
		$this->modules[ $module->tag ] = self::tally( $this->modules[ $module->tag ] ?? null, $id, true );

		$children = array_map( fn( Node $child ) => $child->attrs, $module->children );
		$context  = $module->attrs;

		if ( 'et_pb_slide' === $module->tag && in_array( $holder->tag, Effect::SLIDER_PARENTS, true ) ) {
			$context = array_merge( $context, Rules\Slider::inherited_background( $module, $holder ) );
		}

		foreach ( $module->attrs as $name => $value ) {
			$value = is_scalar( $value ) ? (string) $value : '';

			if ( '' === $value ) {
				continue;
			}

			[ $family, $variant ] = Declaration::split( (string) $name );

			$this->settings[ $module->tag ][ $family ][ $variant ] = self::tally( $this->settings[ $module->tag ][ $family ][ $variant ] ?? null, $id, Effect::module( (string) $name, $value, $context, $module->tag, $unsynced, $children ) );
		}

		if ( null !== $this->map->module( $module->tag ) ) {
			return;
		}

		$this->add_content( $id, $module );
	}

	/**
	 * Adds a post's Divi page settings.
	 *
	 * @param int                     $id   Post ID.
	 * @param array<string, string[]> $meta The post's meta, as `get_post_meta()` returns it without a key.
	 * @return void
	 */
	public function add_meta( int $id, array $meta ): void {
		foreach ( $meta as $key => $values ) {
			$key = (string) $key;

			if ( ! str_starts_with( $key, self::PAGE_META_PREFIX ) ) {
				continue;
			}

			foreach ( (array) $values as $value ) {
				$value = is_scalar( $value ) ? (string) $value : '';

				if ( '' === $value ) {
					continue;
				}

				$entry = self::tally( $this->page[ $key ] ?? null, $id, Effect::page( $key, $value, $this->page_defaults ) );

				$entry['values'] = $this->page[ $key ]['values'] ?? [];

				$value_length = strlen( $value );

				if ( $value_length <= self::VALUE_LENGTH ) {
					$entry['values'][ $value ] = ( $entry['values'][ $value ] ?? 0 ) + 1;
				}

				$this->page[ $key ] = $entry;
			}
		}
	}

	/**
	 * Returns the report rows, the settings to decide first: `ignored` and
	 * `no-rule`, then `partial`, `noted` and `accepted`, `handled`,
	 * `ignored-meta` and `text`, each by uses, then the `default-only` rows.
	 *
	 * The `posts` and `sample` columns count the posts with a use that has an
	 * effect, or every post of a `default-only` row.
	 *
	 * @return array<int, array{module: string, family: string, variant: string, status: string, uses: int, uses_all: int, posts: int, sample: int, note: string}>
	 */
	public function rows(): array {
		return array_map(
			function ( array $row ): array {
				$row['posts'] = count( $row['posts'] );
				return $row;
			},
			$this->build()
		);
	}

	/**
	 * Returns the report rows with a use that changes how the page looks,
	 * each with the IDs of the posts that have such a use, in report order.
	 *
	 * @return array<int, array{module: string, family: string, variant: string, status: string, uses: int, uses_all: int, posts: int[], sample: int, note: string}>
	 */
	public function effective_rows(): array {
		$rows = [];

		foreach ( $this->build() as $row ) {
			if ( 0 === $row['uses'] ) {
				continue;
			}

			$row['posts'] = array_map( 'intval', array_keys( $row['posts'] ) );
			$rows[]       = $row;
		}

		return $rows;
	}

	/**
	 * Returns the IDs of the posts that use each module, keyed by module tag.
	 * The modules inside a module that the map skips or replaces are left
	 * out (see `add_content()`).
	 *
	 * @return array<string, int[]>
	 */
	public function module_posts(): array {
		$posts = [];

		foreach ( $this->modules as $tag => $module ) {
			$posts[ (string) $tag ] = array_map( 'intval', array_keys( $module['posts_all'] ) );
		}

		return $posts;
	}

	/**
	 * Returns the totals per status, in report order, without the
	 * `default-only` rows, the totals of the `default-only` rows, and the
	 * posts that use an ignored setting or a module or shortcode without
	 * a rule.
	 *
	 * @return array{statuses: array<string, array{rows: int, uses: int}>, default_only: array{rows: int, uses: int}, ignored_posts: int, no_rule_posts: int}
	 */
	public function summary(): array {
		$empty = [
			'rows' => 0,
			'uses' => 0,
		];

		$statuses     = array_fill_keys( array_keys( self::RANKS ), $empty );
		$default_only = $empty;

		$posts = [
			Declaration::IGNORED => [],
			self::NO_RULE        => [],
		];

		foreach ( $this->build() as $row ) {
			if ( 0 === $row['uses'] ) {
				++$default_only['rows'];
				$default_only['uses'] += $row['uses_all'];
				continue;
			}

			++$statuses[ $row['status'] ]['rows'];
			$statuses[ $row['status'] ]['uses'] += $row['uses'];

			if ( isset( $posts[ $row['status'] ] ) ) {
				$posts[ $row['status'] ] += $row['posts'];
			}
		}

		return [
			'statuses'      => $statuses,
			'default_only'  => $default_only,
			'ignored_posts' => count( $posts[ Declaration::IGNORED ] ),
			'no_rule_posts' => count( $posts[ self::NO_RULE ] ),
		];
	}

	/**
	 * Adds the shortcodes in a module's text that are not Divi modules, with
	 * the module that holds them.
	 *
	 * @param int  $id   Post ID.
	 * @param Node $node Module node, or the root node.
	 * @return void
	 */
	private function add_shortcodes( int $id, Node $node ): void {
		$wrapping = array_count_values( array_column( Converter::wrapping_shortcodes( $node ), 'tag' ) );

		foreach ( Census::matches( $node->content ) as $match ) {
			if ( ! $match['shortcode'] ) {
				continue;
			}

			$tag   = $match['tag'];
			$entry = self::tally( $this->shortcodes[ $tag ] ?? null, $id, true );
			$wraps = $wrapping[ $tag ] ?? 0;

			$entry['parents'] = $this->shortcodes[ $tag ]['parents'] ?? [];
			$entry['wraps']   = $this->shortcodes[ $tag ]['wraps'] ?? [];

			// Convert drops a shortcode that wraps modules (see `Converter::wrapping_shortcodes()`).
			if ( $wraps > 0 ) {
				$entry['wraps'][ $node->tag ] = true;
				$wrapping[ $tag ]             = $wraps - 1;
			} else {
				$entry['parents'][ $node->tag ] = true;
			}

			$this->shortcodes[ $tag ] = $entry;
		}
	}

	/**
	 * Builds the sorted rows, with the IDs of the posts of each row.
	 *
	 * @return array<int, array{module: string, family: string, variant: string, status: string, uses: int, uses_all: int, posts: array<int, true>, sample: int, note: string}>
	 */
	private function build(): array {
		$rows = [];

		foreach ( $this->modules as $tag => $module ) {
			array_push( $rows, ...$this->module_rows( (string) $tag, $module ) );
		}

		foreach ( $this->shortcodes as $tag => $entry ) {
			$rows[] = $this->shortcode_row( (string) $tag, $entry );
		}

		$page_settings = self::page_settings();

		foreach ( $this->page as $key => $entry ) {
			$declared = $page_settings->status( $key, 'desktop' );
			$note     = implode( '; ', array_filter( [ $declared['note'], self::values_note( $entry['values'] ) ] ) );

			$rows[] = self::row( self::PAGE, $key, '', $declared['status'], $entry, $note );
		}

		foreach ( $rows as &$row ) {
			$reason = in_array( $row['status'], [ Declaration::IGNORED, self::NO_RULE ], true ) ? $this->map->accepted( $row['module'], $row['family'], $row['variant'] ) : null;

			if ( null !== $reason ) {
				$row['status'] = self::ACCEPTED;
				$row['note']   = implode( '; ', array_filter( [ "accepted: {$reason}", $row['note'] ] ) );
			}
		}
		unset( $row );

		usort(
			$rows,
			function ( array $a, array $b ): int {
				$variants = array_flip( Declaration::VARIANTS );

				return [ 0 === $a['uses'], self::RANKS[ $a['status'] ], $b['uses'], $b['uses_all'], $a['module'], $a['family'], $variants[ $a['variant'] ] ?? -1 ]
					<=> [ 0 === $b['uses'], self::RANKS[ $b['status'] ], $a['uses'], $a['uses_all'], $b['module'], $b['family'], $variants[ $b['variant'] ] ?? -1 ];
			}
		);

		return $rows;
	}

	/**
	 * Returns the rows of one module type: one `handled` row for a module
	 * that the map skips or replaces, with or without a rule, one `no-rule`
	 * row for a module without a rule, otherwise one row per setting family
	 * and variant.
	 *
	 * @param string $tag    Module tag.
	 * @param array  $module Module uses, from `tally()`.
	 * @return array[]
	 */
	private function module_rows( string $tag, array $module ): array {
		$action = $this->map->module( $tag );

		if ( null !== $action ) {
			$note = 'skip' === $action ? 'map: skip' : 'map: replace';

			return [ self::row( $tag, self::WHOLE_MODULE, '', Declaration::HANDLED, $module, $note ) ];
		}

		$declared = $this->declared[ $tag ] ?? null;
		$has_rule = isset( $this->ruled[ $tag ] ) || null !== $declared;

		if ( ! $has_rule ) {
			return [ self::row( $tag, self::WHOLE_MODULE, '', self::NO_RULE, $module, 'fallback: kept in a hidden marker' ) ];
		}

		// A rule that declares nothing gets the settings every module shares.
		$fallback_note = null === $declared ? 'the rule declares no settings' : '';
		$declared    ??= Converter::coverage();
		$rows          = [];

		foreach ( $this->settings[ $tag ] ?? [] as $family => $variants ) {
			foreach ( $variants as $variant => $entry ) {
				$status = $declared->status( (string) $family, (string) $variant );

				$rows[] = self::row( $tag, (string) $family, (string) $variant, $status['status'], $entry, '' !== $status['note'] ? $status['note'] : $fallback_note );
			}
		}

		return $rows;
	}

	/**
	 * Returns the row of a shortcode that is not a Divi module. Its note says
	 * which modules' text convert keeps, with the shortcode in it, and which
	 * it drops, and in which sections, rows and columns convert drops it
	 * because it wraps modules. A shortcode that the map's `shortcodes` replaces, and Divi's
	 * `[button]`, are `partial`: convert replaces them only when they stand
	 * alone. The WooCommerce page shortcodes are `handled` as the map's
	 * `woocommerce` mode says, or `partial` when convert drops them in a
	 * module. Any other tag that no code registers is `text`, since WordPress
	 * and Divi show it as text, so `no-rule` lists only shortcodes that run.
	 *
	 * @param string $tag   Shortcode tag.
	 * @param array  $entry Shortcode uses, from `tally()`, with the tags of the modules that hold it and of those where it wraps modules.
	 * @return array
	 */
	private function shortcode_row( string $tag, array $entry ): array {
		$kept    = [];
		$dropped = [];

		foreach ( array_keys( $entry['parents'] ) as $parent ) {
			if ( $this->keeps_text( (string) $parent ) ) {
				$kept[] = $parent;
			} else {
				$dropped[] = $parent;
			}
		}

		$wrapped = array_keys( $entry['wraps'] ?? [] );

		sort( $kept );
		sort( $dropped );
		sort( $wrapped );

		$is_mapped      = isset( $this->map->shortcodes[ $tag ] );
		$is_button      = 'button' === $tag;
		$is_woocommerce = ! $is_mapped && in_array( $tag, ( new WooCommerce() )->tags(), true );
		$notes          = [ self::NOT_DIVI ];

		if ( $is_mapped ) {
			$notes[] = $this->map_note( $tag );
		}

		if ( $is_woocommerce ) {
			$notes[] = $this->woocommerce_note( $tag );
		}

		if ( $is_button ) {
			$notes[] = 'convert turns it into a Button block only when it stands alone in a paragraph';
		}

		if ( [] !== $kept ) {
			$notes[] = 'convert keeps it in the text of ' . implode( ', ', $kept );
		}

		if ( [] !== $dropped ) {
			$notes[] = 'convert drops it in ' . implode( ', ', $dropped );
		}

		if ( [] !== $wrapped ) {
			$notes[] = 'convert drops it where it wraps modules in ' . implode( ', ', $wrapped );
		}

		$status = $is_mapped || $is_button ? Declaration::PARTIAL : self::NO_RULE;

		if ( $is_woocommerce ) {
			$status = [] === $dropped && [] === $wrapped ? Declaration::HANDLED : Declaration::PARTIAL;
		}

		if ( self::NO_RULE === $status && ! shortcode_exists( $tag ) ) {
			$status = self::TEXT;
			array_splice( $notes, 1, 0, [ 'not a registered shortcode, so the page shows it as text' ] );
		}

		return self::row( $tag, self::WHOLE_MODULE, '', $status, $entry, implode( '; ', $notes ) );
	}

	/**
	 * Returns the note of a shortcode that the map's `shortcodes` replaces.
	 * The map replaces a shortcode only when it stands alone in a paragraph
	 * or block, and an entry with `attrs` only when the shortcode's
	 * attributes match them.
	 *
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	private function map_note( string $tag ): string {
		$entries = $this->map->shortcodes[ $tag ];
		$entries = is_array( $entries ) && array_is_list( $entries ) ? $entries : [ $entries ];

		foreach ( $entries as $entry ) {
			$attrs = is_array( $entry ) ? (array) ( $entry['attrs'] ?? [] ) : [];

			if ( [] === $attrs ) {
				return 'map: shortcodes, only when it stands alone in a paragraph or block';
			}
		}

		return 'map: shortcodes, only when it stands alone in a paragraph or block and its attrs match';
	}

	/**
	 * Returns the note of a WooCommerce page shortcode, for the map's
	 * `woocommerce` mode.
	 *
	 * @param string $tag Shortcode tag.
	 * @return string
	 */
	private function woocommerce_note( string $tag ): string {
		if ( 'blocks' !== ( $this->map->settings['woocommerce'] ?? 'classic' ) ) {
			return 'map: woocommerce classic, convert keeps the shortcode and WooCommerce renders it';
		}

		if ( WooCommerce::ACCOUNT === $tag ) {
			return 'map: woocommerce blocks, convert puts it in a Shortcode block, as WooCommerce writes the account page, when it stands alone in a paragraph or block';
		}

		$block = 'woocommerce_cart' === $tag ? 'Cart' : 'Checkout';

		return "map: woocommerce blocks, convert replaces it with the {$block} block that WooCommerce writes, when it stands alone in a paragraph or block; elsewhere the shortcode stays";
	}

	/**
	 * Whether convert keeps the text of a module: the root text, the text of
	 * a section, row or column outside its modules, the text of a module
	 * without a rule (the fallback keeps it), and the text of a module whose
	 * rule declares its `content`. The text of a module that the map skips
	 * or replaces is not added (see `add_content()`).
	 *
	 * @param string $tag Module tag, or `root`.
	 * @return bool
	 */
	private function keeps_text( string $tag ): bool {
		if ( Converter::keeps_text( $tag ) ) {
			return true;
		}

		$declared = $this->declared[ $tag ] ?? null;

		if ( null === $declared ) {
			return ! isset( $this->ruled[ $tag ] );
		}

		$status = $declared->status( 'content', 'desktop' )['status'];

		return in_array( $status, [ Declaration::HANDLED, Declaration::PARTIAL ], true );
	}

	/**
	 * Returns a report row. A row whose uses all have no effect counts the
	 * posts of every use, and its note starts with `default-only`.
	 *
	 * @param string $module  Module tag.
	 * @param string $family  Setting family.
	 * @param string $variant Variant.
	 * @param string $status  Status.
	 * @param array  $entry   Uses, from `tally()`.
	 * @param string $note    Note.
	 * @return array{module: string, family: string, variant: string, status: string, uses: int, uses_all: int, posts: array<int, true>, sample: int, note: string}
	 */
	private static function row( string $module, string $family, string $variant, string $status, array $entry, string $note ): array {
		$is_default_only = 0 === $entry['uses'];

		if ( $is_default_only ) {
			$note = '' === $note ? self::DEFAULT_ONLY : self::DEFAULT_ONLY . '; ' . $note;
		}

		return [
			'module'   => $module,
			'family'   => $family,
			'variant'  => $variant,
			'status'   => $status,
			'uses'     => $entry['uses'],
			'uses_all' => $entry['uses_all'],
			'posts'    => $is_default_only ? $entry['posts_all'] : $entry['posts'],
			'sample'   => $is_default_only ? $entry['sample_all'] : $entry['sample'],
			'note'     => $note,
		];
	}

	/**
	 * Adds one use in a post to a count. Only a use with an effect counts in
	 * `uses`, `posts` and `sample`; every use counts in `uses_all`,
	 * `posts_all` and `sample_all`.
	 *
	 * @param array|null $entry     Count so far, or null.
	 * @param int        $id        Post ID.
	 * @param bool       $effective Whether the use changes how the page looks.
	 * @return array{uses: int, posts: array<int, true>, sample: int, uses_all: int, posts_all: array<int, true>, sample_all: int}
	 */
	private static function tally( ?array $entry, int $id, bool $effective ): array {
		$entry ??= [
			'uses'       => 0,
			'posts'      => [],
			'sample'     => 0,
			'uses_all'   => 0,
			'posts_all'  => [],
			'sample_all' => $id,
		];

		++$entry['uses_all'];

		$entry['posts_all'][ $id ] = true;
		$entry['sample_all']       = min( $entry['sample_all'], $id );

		if ( $effective ) {
			$entry['sample'] = 0 === $entry['uses'] ? $id : min( $entry['sample'], $id );

			++$entry['uses'];

			$entry['posts'][ $id ] = true;
		}

		return $entry;
	}

	/**
	 * Returns a note with a page setting's most used values, such as
	 * `values: et_full_width_page (3), et_no_sidebar (1)`.
	 *
	 * @param array<string, int> $values Uses per value.
	 * @return string
	 */
	private static function values_note( array $values ): string {
		if ( [] === $values ) {
			return '';
		}

		arsort( $values );

		$parts = [];

		foreach ( array_slice( $values, 0, self::VALUE_COUNT, true ) as $value => $count ) {
			$parts[] = sprintf( '%s (%d)', $value, $count );
		}

		return 'values: ' . implode( ', ', $parts );
	}
}
