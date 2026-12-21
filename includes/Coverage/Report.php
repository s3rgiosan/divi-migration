<?php

namespace S3S\WP\DiviMigration\Coverage;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Lists every Divi setting that content uses, with how the converter handles
 * it, so the settings it drops are known before a migration.
 *
 * Each row is a module tag, a setting family and a variant, with its status:
 * the status the module's rule declares (see `Declaration`), `ignored` for a
 * setting no rule declares, or `no-rule` for a module without a rule. Divi's
 * page settings (`_et_pb_*` post meta) have rows of their own.
 */
class Report {

	/**
	 * Status of a module that no rule converts.
	 */
	const NO_RULE = 'no-rule';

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
	const FIELDS = [ 'module', 'family', 'variant', 'status', 'uses', 'posts', 'sample', 'note' ];

	/**
	 * Sort rank per status: the settings to decide first.
	 */
	const RANKS = [
		Declaration::IGNORED      => 0,
		self::NO_RULE             => 0,
		Declaration::PARTIAL      => 1,
		Declaration::NOTED        => 2,
		Declaration::HANDLED      => 3,
		Declaration::IGNORED_META => 4,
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
	 * @var array<string, array{uses: int, posts: array<int, true>, sample: int}>
	 */
	private array $modules = [];

	/**
	 * Uses of each setting, keyed by tag, family and variant.
	 *
	 * @var array<string, array<string, array<string, array{uses: int, posts: array<int, true>, sample: int}>>>
	 */
	private array $settings = [];

	/**
	 * Uses of each page setting, with its values, keyed by meta key.
	 *
	 * @var array<string, array{uses: int, posts: array<int, true>, sample: int, values: array<string, int>}>
	 */
	private array $page = [];

	/**
	 * Creates a report.
	 *
	 * @param array<string, Rules\Rule> $rules Rules keyed by shortcode tag.
	 * @param Map                       $map   Migration map, for the modules it skips or replaces.
	 */
	public function __construct( array $rules, private Map $map = new Map() ) {
		foreach ( $rules as $tag => $rule ) {
			$this->ruled[ $tag ] = $rule instanceof Rules\Covered;

			if ( ! $rule instanceof Rules\Covered ) {
				continue;
			}

			foreach ( $rule->coverage( (string) $tag ) as $covered_tag => $declaration ) {
				$this->declared[ $covered_tag ] = ( $this->declared[ $covered_tag ] ?? Converter::coverage() )->merge( $declaration );
			}
		}
	}

	/**
	 * Declares the page settings the converter reads, and the builder page
	 * settings that do not change how a page looks.
	 *
	 * @return Declaration
	 */
	public static function page_settings(): Declaration {
		return ( new Declaration() )
			->handled( [ Content::DIVI_BUILDER_META ], Declaration::DESKTOP, 'turned off by convert, restored by reset' )
			->handled( [ '_et_pb_excluded_global_options' ], Declaration::DESKTOP, 'settings a global module keeps from the page' )
			->partial( [ '_et_pb_old_content' ], Declaration::DESKTOP, 'read for products whose layout holds only WooCommerce modules' )
			->meta( [ '_et_pb_built_for_post_type', '_et_pb_static_css_file', '_et_pb_show_page_creation', '_et_pb_predefined_layout', '_et_pb_truncate_post', '_et_pb_truncate_post_date', '_et_pb_first_image', '_et_pb_enable_shortcode_tracking', '_et_pb_module_type', '_et_pb_layout_applicability', '_et_pb_row_layout', '_et_pb_color_palette', '_et_pb_woo_page_content_status' ] );
	}

	/**
	 * Adds the modules of a post's parsed content.
	 *
	 * @param int  $id   Post ID.
	 * @param Node $node Parsed content.
	 * @return void
	 */
	public function add_content( int $id, Node $node ): void {
		foreach ( $node->children as $child ) {
			$this->modules[ $child->tag ] = self::tally( $this->modules[ $child->tag ] ?? null, $id );

			foreach ( $child->attrs as $name => $value ) {
				if ( ! is_scalar( $value ) || '' === (string) $value ) {
					continue;
				}

				[ $family, $variant ] = Declaration::split( (string) $name );

				$this->settings[ $child->tag ][ $family ][ $variant ] = self::tally( $this->settings[ $child->tag ][ $family ][ $variant ] ?? null, $id );
			}

			$this->add_content( $id, $child );
		}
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

				$entry = self::tally( $this->page[ $key ] ?? null, $id );

				$entry['values'] = $this->page[ $key ]['values'] ?? [];

				if ( strlen( $value ) <= self::VALUE_LENGTH ) {
					$entry['values'][ $value ] = ( $entry['values'][ $value ] ?? 0 ) + 1;
				}

				$this->page[ $key ] = $entry;
			}
		}
	}

	/**
	 * Returns the report rows, the settings to decide first: `ignored` and
	 * `no-rule`, then `partial`, `noted`, `handled` and `ignored-meta`, each
	 * by uses.
	 *
	 * @return array<int, array{module: string, family: string, variant: string, status: string, uses: int, posts: int, sample: int, note: string}>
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
	 * Returns the totals per status, in report order, and the posts that
	 * use an ignored setting or a module without a rule.
	 *
	 * @return array{statuses: array<string, array{rows: int, uses: int}>, ignored_posts: int, no_rule_posts: int}
	 */
	public function summary(): array {
		$statuses = array_fill_keys(
			array_keys( self::RANKS ),
			[
				'rows' => 0,
				'uses' => 0,
			]
		);

		$posts = [
			Declaration::IGNORED => [],
			self::NO_RULE        => [],
		];

		foreach ( $this->build() as $row ) {
			++$statuses[ $row['status'] ]['rows'];
			$statuses[ $row['status'] ]['uses'] += $row['uses'];

			if ( isset( $posts[ $row['status'] ] ) ) {
				$posts[ $row['status'] ] += $row['posts'];
			}
		}

		return [
			'statuses'      => $statuses,
			'ignored_posts' => count( $posts[ Declaration::IGNORED ] ),
			'no_rule_posts' => count( $posts[ self::NO_RULE ] ),
		];
	}

	/**
	 * Builds the sorted rows, with the IDs of the posts of each row.
	 *
	 * @return array<int, array{module: string, family: string, variant: string, status: string, uses: int, posts: array<int, true>, sample: int, note: string}>
	 */
	private function build(): array {
		$rows = [];

		foreach ( $this->modules as $tag => $module ) {
			array_push( $rows, ...$this->module_rows( (string) $tag, $module ) );
		}

		$page_settings = self::page_settings();

		foreach ( $this->page as $key => $entry ) {
			$declared = $page_settings->status( $key, 'desktop' );

			$rows[] = self::row( self::PAGE, $key, '', $declared['status'], $entry, '' !== $declared['note'] ? $declared['note'] : self::values_note( $entry['values'] ) );
		}

		usort(
			$rows,
			function ( array $a, array $b ): int {
				$variants = array_flip( Declaration::VARIANTS );

				return [ self::RANKS[ $a['status'] ], $b['uses'], $a['module'], $a['family'], $variants[ $a['variant'] ] ?? -1 ]
					<=> [ self::RANKS[ $b['status'] ], $a['uses'], $b['module'], $b['family'], $variants[ $b['variant'] ] ?? -1 ];
			}
		);

		return $rows;
	}

	/**
	 * Returns the rows of one module type: one row for a module that the map
	 * skips or replaces or that has no rule, otherwise one row per setting
	 * family and variant.
	 *
	 * @param string                                                 $tag    Module tag.
	 * @param array{uses: int, posts: array<int, true>, sample: int} $module Module uses.
	 * @return array[]
	 */
	private function module_rows( string $tag, array $module ): array {
		$action   = $this->map->module( $tag );
		$declared = $this->declared[ $tag ] ?? null;
		$has_rule = isset( $this->ruled[ $tag ] ) || null !== $declared;

		if ( null !== $action ) {
			$note = 'skip' === $action ? 'map: skip' : 'map: replace';

			return [ self::row( $tag, self::WHOLE_MODULE, '', $has_rule ? Declaration::HANDLED : self::NO_RULE, $module, $note ) ];
		}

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
	 * Returns a report row.
	 *
	 * @param string                                                 $module  Module tag.
	 * @param string                                                 $family  Setting family.
	 * @param string                                                 $variant Variant.
	 * @param string                                                 $status  Status.
	 * @param array{uses: int, posts: array<int, true>, sample: int} $entry   Uses.
	 * @param string                                                 $note    Note.
	 * @return array{module: string, family: string, variant: string, status: string, uses: int, posts: array<int, true>, sample: int, note: string}
	 */
	private static function row( string $module, string $family, string $variant, string $status, array $entry, string $note ): array {
		return [
			'module'  => $module,
			'family'  => $family,
			'variant' => $variant,
			'status'  => $status,
			'uses'    => $entry['uses'],
			'posts'   => $entry['posts'],
			'sample'  => $entry['sample'],
			'note'    => $note,
		];
	}

	/**
	 * Adds one use in a post to a count.
	 *
	 * @param array|null $entry Count so far, or null.
	 * @param int        $id    Post ID.
	 * @return array{uses: int, posts: array<int, true>, sample: int}
	 */
	private static function tally( ?array $entry, int $id ): array {
		$entry ??= [
			'uses'   => 0,
			'posts'  => [],
			'sample' => $id,
		];

		++$entry['uses'];

		$entry['posts'][ $id ] = true;
		$entry['sample']       = min( $entry['sample'], $id );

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
