<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Rules;
use S3S\WP\DiviMigration\Styles\Presets;

defined( 'ABSPATH' ) || exit;

/**
 * Converts Divi content into block specs, one rule per module type.
 */
class Converter {

	/**
	 * Tags whose text outside child modules Divi prints in place: the page
	 * itself, sections, rows and columns.
	 */
	const TEXT_PARENTS = [ 'root', 'et_pb_section', 'et_pb_row', 'et_pb_row_inner', 'et_pb_column', 'et_pb_column_inner' ];

	/**
	 * Matches one opening shortcode tag with nothing around it.
	 */
	const LONE_SHORTCODE_PATTERN = '/^\[[a-z][a-z0-9_-]*(?:\s[^\[\]]*)?\]$/i';

	/**
	 * Matches one opening, closing or self-closing shortcode tag. The first
	 * group holds the `/` of a closing tag, the second the tag name.
	 */
	const SHORTCODE_TAG_PATTERN = '/\[(\/?)([a-zA-Z][\w-]*)(?=[\s\]\/])[^\[\]]*\]/';

	/**
	 * Matches the closing paragraph tags and line breaks at the start of
	 * text that follows a module or the opening tag of its parent.
	 */
	const STRAY_START_PATTERN = '#^(?:\s*(?:</p>|<br\s*/?>))+#i';

	/**
	 * Matches the opening paragraph tags and line breaks at the end of text
	 * that comes before a module or the closing tag of its parent.
	 */
	const STRAY_END_PATTERN = '#(?:(?:<p(?:\s[^>]*)?>|<br\s*/?>)\s*)+$#i';

	/**
	 * Matches the closing paragraph tags at the start of root text that
	 * follows a module.
	 */
	const ROOT_START_PATTERN = '#^\s*(?:</p>\s*)+#i';

	/**
	 * Matches the opening paragraph tags at the end of root text that comes
	 * before a module.
	 */
	const ROOT_END_PATTERN = '#(?:\s*<p(?:\s[^>]*)?>)+\s*$#i';

	/**
	 * Matches an inline element that holds only white space or comments.
	 */
	const EMPTY_INLINE_PATTERN = '#<(a|b|em|font|i|small|span|strong|u)\b[^>]*>(?:<!--.*?-->|&nbsp;|\xC2\xA0|\s)*</\1>#is';

	/**
	 * Matches the parts of text that show no content: white space, no-break
	 * spaces, paragraph tags, line breaks and HTML comments.
	 */
	const BLANK_PATTERN = '#<!--.*?-->|</?p(?:\s[^>]*)?>|<br\s*/?>|&nbsp;|&\#160;|&\#xa0;|\xC2\xA0|\s#is';

	/**
	 * Matches the parts at the start or end of text that show no content
	 * around a shortcode: white space, no-break spaces, plain paragraph
	 * tags, line breaks and HTML comments.
	 */
	const BLANK_EDGES_PATTERN = '#^(?:<!--.*?-->|</?p>|<br\s*/?>|&nbsp;|\xC2\xA0|\s)+|(?:<!--.*?-->|</?p>|<br\s*/?>|&nbsp;|\xC2\xA0|\s)+$#is';

	/**
	 * Whether the conversion only reports: targets do not create anything,
	 * such as forms in a form plugin.
	 *
	 * @var bool
	 */
	public bool $dry_run = false;

	/**
	 * Conversion outcome per module tag: `converted` or `fallback` counts.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $report = [];

	/**
	 * Library items being converted, which stops a global module that
	 * contains itself from looping.
	 *
	 * @var array<int, true>
	 */
	private array $resolving = [];

	/**
	 * Nodes that convert_node() has handled.
	 *
	 * @var \WeakMap<Node, true>|null
	 */
	private ?\WeakMap $converted = null;

	/**
	 * Space between modules in each column being converted, innermost last.
	 *
	 * @var array<int, array{desktop: string, tablet: string, phone: string}>
	 */
	private array $module_gaps = [];

	/**
	 * Types of the columns being converted, such as `4_4`, innermost last.
	 *
	 * @var string[]
	 */
	private array $column_types = [];

	/**
	 * Column types of each row being converted, innermost last.
	 *
	 * @var array<int, string[]>
	 */
	private array $row_types = [];

	/**
	 * Whether each module being converted is the last one of its container,
	 * innermost last.
	 *
	 * @var bool[]
	 */
	private array $last_children = [];

	/**
	 * Whether a global module becomes a synced pattern. Theme files cannot
	 * hold a pattern ID, so `markup` turns it off.
	 *
	 * @var bool
	 */
	public bool $sync_globals = true;

	/**
	 * Notes of the serializers that wrote synced patterns. The page's own
	 * serializer sees only the reference to the pattern.
	 *
	 * @var string[]
	 */
	public array $pattern_notes = [];

	/**
	 * Targets for module types that can convert into different block plugins.
	 *
	 * @var Targets\Targets
	 */
	private Targets\Targets $targets;

	/**
	 * Creates a converter.
	 *
	 * @param Settings                  $settings Site-wide settings.
	 * @param Presets                   $presets  Theme presets.
	 * @param array<string, Rules\Rule> $rules    Rules keyed by shortcode tag.
	 * @param Rules\Rule                $fallback Rule for modules without a rule.
	 * @param Map                       $map      Migration map.
	 * @param ModulePresets             $module_presets Divi's Global Presets.
	 * @param ModuleCustomizer          $module_customizer Sizes of Divi's module customizer.
	 */
	public function __construct(
		public Settings $settings,
		public Presets $presets,
		private array $rules,
		private Rules\Rule $fallback,
		public Map $map = new Map(),
		public ModulePresets $module_presets = new ModulePresets(),
		public ModuleCustomizer $module_customizer = new ModuleCustomizer(),
	) {
		$this->targets      = new Targets\Targets( $settings->targets );
		$this->sync_globals = 'inline' !== ( $map->settings['globals'] ?? 'synced' );
	}

	/**
	 * Creates a converter with the default rules, the active theme's presets
	 * and the migration map.
	 *
	 * @param Map|null $map Migration map.
	 * @return Converter
	 */
	public static function create( ?Map $map = null ): Converter {
		$map ??= new Map();

		$rules = [
			'et_pb_section'              => new Rules\Section(),
			'et_pb_row'                  => new Rules\Row(),
			'et_pb_row_inner'            => new Rules\Row(),
			'et_pb_column'               => new Rules\Column(),
			'et_pb_column_inner'         => new Rules\Column(),
			'et_pb_text'                 => new Rules\Text(),
			'et_pb_image'                => new Rules\Image(),
			'et_pb_fullwidth_image'      => new Rules\Image(),
			'et_pb_button'               => new Rules\Button(),
			'et_pb_code'                 => new Rules\Code(),
			'et_pb_fullwidth_code'       => new Rules\Code(),
			'et_pb_menu'                 => new Rules\Menu(),
			'et_pb_fullwidth_menu'       => new Rules\Menu(),
			'et_pb_slider'               => new Rules\Slider(),
			'et_pb_fullwidth_slider'     => new Rules\Slider(),
			'et_pb_blurb'                => new Rules\Blurb(),
			'et_pb_cta'                  => new Rules\CallToAction(),
			'et_pb_fullwidth_header'     => new Rules\FullwidthHeader(),
			'et_pb_team_member'          => new Rules\TeamMember(),
			'et_pb_testimonial'          => new Rules\Testimonial(),
			'et_pb_counters'             => new Rules\Counters(),
			'et_pb_number_counter'       => new Rules\NumberCounter(),
			'et_pb_video'                => new Rules\Video(),
			'et_pb_post_title'           => new Rules\PostTitle(),
			'et_pb_blog'                 => new Rules\Blog(),
			'et_pb_sidebar'              => new Rules\Sidebar(),
			'et_pb_accordion'            => new Rules\Accordion(),
			'et_pb_toggle'               => new Rules\Accordion(),
			'et_pb_contact_form'         => new Rules\ContactForm(),
			'et_pb_gallery'              => new Rules\Gallery(),
			'et_pb_search'               => new Rules\Search(),
			'et_pb_portfolio'            => new Rules\Portfolio(),
			'et_pb_filterable_portfolio' => new Rules\Portfolio(),
			'et_pb_social_media_follow'  => new Rules\SocialMediaFollow(),
			'et_pb_map'                  => new Rules\Map(),
			'et_pb_fullwidth_map'        => new Rules\Map(),
			'post_type_archive'          => new Rules\PostTypeArchive(),
		];

		/**
		 * Filters the conversion rules.
		 *
		 * Add a rule for a module type, or replace a default one, keyed by the
		 * module's shortcode tag (`et_pb_text`).
		 *
		 * @param array<string, Rules\Rule> $rules Rules keyed by shortcode tag.
		 */
		$rules = apply_filters( 's3s_divi_migration_rules', $rules );

		return new self(
			Settings::from_options( $map ),
			Presets::from_global_settings()->with( $map->colors, $map->fonts ),
			$rules,
			new Rules\Fallback(),
			$map,
			ModulePresets::from_options(),
			ModuleCustomizer::from_options(),
		);
	}

	/**
	 * Converts Divi content into block specs.
	 *
	 * @param string $content Divi content.
	 * @return array[]
	 */
	public function convert_content( string $content ): array {
		$parser = new Parser();
		$root   = $parser->parse( $content );

		foreach ( $parser->unresolved() as $item ) {
			$this->note( $item['tag'], 'unresolved dynamic content: ' . $item['type'] );
		}

		$this->module_presets->apply( $root );
		$this->customize( $root );
		Migrations::apply( $root );

		return $this->convert_children( $root );
	}

	/**
	 * Converts a post's Divi content into block specs.
	 *
	 * A product whose builder layout holds only WooCommerce modules (Divi's
	 * product page layout) gets its description back from the content Divi
	 * kept before the builder took over. The description stays classic
	 * content, because WooCommerce edits product descriptions in the classic
	 * editor. The block theme's product template then renders the page.
	 *
	 * @param \WP_Post $post Post.
	 * @return array[]
	 */
	public function convert_post( \WP_Post $post ): array {
		$description = $this->product_description( $post );

		if ( null !== $description ) {
			$trimmed = trim( $description );

			return '' === $trimmed ? [] : [ Spec::classic( $description ) ];
		}

		return $this->convert_content( Content::source( $post ) );
	}

	/**
	 * Returns the description Divi kept for a product whose builder layout
	 * holds only WooCommerce modules, or null for any other post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string|null
	 */
	public function product_description( \WP_Post $post ): ?string {
		if ( 'product' !== $post->post_type || ! $this->is_product_layout( ( new Parser() )->parse( Content::source( $post ) ) ) ) {
			return null;
		}

		$this->report['et_pb_wc_*']['restored description'] = 1;

		return (string) get_post_meta( $post->ID, '_et_pb_old_content', true );
	}

	/**
	 * Converts one module node.
	 *
	 * @param Node $node Module node.
	 * @return array[]
	 */
	public function convert_node( Node $node ): array {
		$this->converted ??= new \WeakMap();

		$this->converted[ $node ] = true;

		$layout_id = (int) $node->attr( 'global_module' );
		$global    = $this->resolve_global( $node, $layout_id );

		if ( null !== $global ) {
			$item = null;

			if ( $this->sync_globals && ! $this->dry_run ) {
				// The Library item as Divi shows it with no page settings, with its content, for the synced pattern.
				// The page copy already counted the item's notes.
				$report       = $this->report;
				$item         = $this->resolve_global(
					new Node(
						$node->tag,
						[
							'global_module' => (string) $layout_id,
							'saved_tabs'    => 'all',
						]
					),
					$layout_id
				);
				$this->report = $report;
			}

			$this->resolving[ $layout_id ] = true;

			try {
				$specs = $this->convert_node( $global );

				return null !== $item ? $this->synced( $node->tag, $layout_id, $item, $specs ) : $specs;
			} finally {
				unset( $this->resolving[ $layout_id ] );
			}
		}

		$action = $this->map->module( $node->tag );

		if ( null !== $action ) {
			$outcome = 'skip' === $action ? 'skipped (map)' : 'replaced (map)';

			$this->report[ $node->tag ][ $outcome ] = ( $this->report[ $node->tag ][ $outcome ] ?? 0 ) + 1;

			return 'skip' === $action ? [] : [ Spec::markup( $action ) ];
		}

		$rule    = $this->rules[ $node->tag ] ?? null;
		$outcome = $rule instanceof Rules\Rule ? 'converted' : 'fallback';

		$this->report[ $node->tag ][ $outcome ] = ( $this->report[ $node->tag ][ $outcome ] ?? 0 ) + 1;

		$specs = ( $rule ?? $this->fallback )->convert( $node, $this );

		if ( $rule instanceof Rules\Module ) {
			$specs = $rule->shared_settings( $node, $specs, $this );
		}

		return array_merge( $specs, $this->convert_nested_copies( $node ) );
	}

	/**
	 * Converts the children that have the same tag as their parent.
	 *
	 * A module is never inside a module of its own type, so such a child
	 * comes from an unclosed tag, such as `[et_pb_text][et_pb_text]a[/et_pb_text]`.
	 * A child that the rule already converted is skipped. Any other child
	 * follows the parent's blocks, and the report notes it.
	 *
	 * @param Node $node Module node.
	 * @return array[]
	 */
	private function convert_nested_copies( Node $node ): array {
		$specs = [];

		foreach ( $node->children as $child ) {
			if ( $child->tag !== $node->tag || isset( $this->converted[ $child ] ) ) {
				continue;
			}

			$this->note( $node->tag, 'unclosed tag: nested module converted after its parent' );

			array_push( $specs, ...$this->convert_node( $child ) );
		}

		return $specs;
	}

	/**
	 * Converts a node's child modules.
	 *
	 * Text outside any module stays in its place before, between or after
	 * the modules. This applies to the root and to sections, rows and
	 * columns, where Divi prints such text too: for example content written
	 * before the page used the builder, or a shortcode placed in a column.
	 * A shortcode that wraps modules in the root, a section, row or column is dropped,
	 * and the report notes it (see `wrapping_shortcodes()`).
	 *
	 * @param Node $node Parent node.
	 * @return array[]
	 */
	public function convert_children( Node $node ): array {
		$specs = [];

		// A node built without segments keeps its text before the first module.
		if ( [] === $node->segments ) {
			array_push( $specs, ...$this->text_specs( $node->tag, $node->content ) );
		}

		foreach ( $node->children as $index => $child ) {
			array_push( $specs, ...$this->text_before( $node, $index ) );

			$this->last_children[] = array_key_last( $node->children ) === $index;

			try {
				array_push( $specs, ...$this->convert_node( $child ) );
			} finally {
				array_pop( $this->last_children );
			}
		}

		array_push( $specs, ...$this->text_before( $node, count( $node->children ) ) );

		return $specs;
	}

	/**
	 * Returns the block specs of a node's text before one of its children,
	 * or after the last child when the index is the number of children.
	 * The list is empty for blank text, and for a node whose text Divi
	 * does not print. The tags of a shortcode that wraps modules are left
	 * out, and the report notes the shortcode once, with its opening tag.
	 *
	 * @param Node $node  Parent node.
	 * @param int  $index Index of the child that follows the text.
	 * @return array[]
	 */
	public function text_before( Node $node, int $index ): array {
		$text = $node->segments[ $index ] ?? '';
		$cuts = [];

		foreach ( self::wrapping_shortcodes( $node ) as $wrapper ) {
			if ( $index === $wrapper['open'][0] ) {
				$this->note( $node->tag, 'wrapping shortcode dropped: [' . $wrapper['tag'] . ']' );

				$cuts[] = $wrapper['open'];
			}

			if ( $index === $wrapper['close'][0] ) {
				$cuts[] = $wrapper['close'];
			}
		}

		// Cut from the end, so the offsets of the other tags stay valid.
		usort( $cuts, fn( array $a, array $b ) => $b[1] <=> $a[1] );

		foreach ( $cuts as [ , $offset, $length ] ) {
			$text = substr_replace( $text, '', $offset, $length );
		}

		// A paragraph around modules leaves one of its tags on each side of them.
		if ( 'root' === $node->tag && $index > 0 ) {
			$text = preg_replace( self::ROOT_START_PATTERN, '', $text ) ?? $text;
		}

		if ( 'root' === $node->tag && $index < count( $node->children ) ) {
			$text = preg_replace( self::ROOT_END_PATTERN, '', $text ) ?? $text;
		}

		return $this->text_specs( $node->tag, $text );
	}

	/**
	 * Whether Divi prints the text of a node outside its child modules.
	 *
	 * @param string $tag Node tag, or `root`.
	 * @return bool
	 */
	public static function keeps_text( string $tag ): bool {
		return in_array( $tag, self::TEXT_PARENTS, true );
	}

	/**
	 * Returns the shortcodes that wrap modules in the root, a section, row or column:
	 * the opening tag is in the text before one child, and its closing tag
	 * is in the text before a later child or after the last child.
	 *
	 * A block cannot hold other blocks inside a shortcode, so convert drops
	 * both tags and converts the modules between them. Each tag position
	 * holds the index of the text, the byte offset in it and the length.
	 *
	 * @param Node $node Root, section, row or column node.
	 * @return array<int, array{tag: string, open: array{0: int, 1: int, 2: int}, close: array{0: int, 1: int, 2: int}}>
	 */
	public static function wrapping_shortcodes( Node $node ): array {
		if ( ! self::keeps_text( $node->tag ) ) {
			return [];
		}

		$segments = $node->segments;
		$openers  = [];
		$wrappers = [];

		ksort( $segments );

		foreach ( $segments as $index => $text ) {
			preg_match_all( self::SHORTCODE_TAG_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

			foreach ( $matches as $match ) {
				$tag      = $match[2][0];
				$position = [ (int) $index, (int) $match[0][1], strlen( $match[0][0] ) ];

				if ( '/' !== $match[1][0] ) {
					$is_self_closed = str_ends_with( $match[0][0], '/]' );

					if ( ! $is_self_closed ) {
						$openers[ $tag ][] = $position;
					}

					continue;
				}

				$open_tags       = $openers[ $tag ] ?? [];
				$open            = array_pop( $open_tags );
				$openers[ $tag ] = $open_tags;

				// A shortcode closed in the same text stays in that text.
				if ( null === $open || $open[0] === $position[0] ) {
					continue;
				}

				$wrappers[] = [
					'tag'   => $tag,
					'open'  => $open,
					'close' => $position,
				];
			}
		}

		return $wrappers;
	}

	/**
	 * Returns a serializer for the converter's block specs, whose raw handler
	 * converts tables with the table target, matches inline styles to the
	 * theme's presets, and replaces the shortcodes the map names. Classes
	 * translate as the map says, and Bloom opt-ins become forms of the form
	 * target. With the map's `woocommerce: blocks`, the WooCommerce cart and
	 * checkout shortcodes become the Cart and Checkout blocks.
	 *
	 * @return Serializer\Serializer
	 */
	public function serializer(): Serializer\Serializer {
		$table = $this->targets->resolve( 'table' );
		$table = null !== $table && $table[1] instanceof Targets\TableTarget ? $table[1] : new Targets\CoreTable();
		$form  = $this->targets->resolve( 'form' );
		$form  = null !== $form && $form[1] instanceof Targets\FormTarget ? $form[1] : null;

		$classes      = new Serializer\Classes( $this->map->classes );
		$replacements = [ new Shortcodes\Bloom( $form, ! $this->dry_run, $this->presets, $this->targets ) ];

		if ( 'blocks' === ( $this->map->settings['woocommerce'] ?? 'classic' ) ) {
			$replacements[] = new Shortcodes\WooCommerce();
		}

		return new Serializer\Serializer(
			new Serializer\RawHandler( $table, $this->presets, $this->map->shortcodes, 'drop' === ( $this->map->settings['emptyParagraphs'] ?? 'keep' ), $classes ),
			$classes,
			$replacements,
		);
	}

	/**
	 * Returns the target for a kind, and notes its name in the report.
	 *
	 * @param string $kind Kind, such as `carousel`.
	 * @param string $tag  Tag of the module being converted.
	 * @return Targets\Target|null
	 */
	public function target( string $kind, string $tag ): ?Targets\Target {
		$resolved = $this->targets->resolve( $kind );

		if ( null === $resolved ) {
			return null;
		}

		[ $name, $target ] = $resolved;

		$this->report[ $tag ][ 'target: ' . $name ] = ( $this->report[ $tag ][ 'target: ' . $name ] ?? 0 ) + 1;

		if ( $target instanceof Targets\CoreCover ) {
			$this->note( $tag, 'slides stacked: no carousel block' );
		}

		return $target;
	}

	/**
	 * Whether all of a target's blocks are registered.
	 *
	 * @param Targets\Target $target Target.
	 * @return bool
	 */
	public function is_available( Targets\Target $target ): bool {
		return $this->targets->is_available( $target );
	}

	/**
	 * Adds a note on a module to the report.
	 *
	 * @param string $tag  Module tag.
	 * @param string $note Note.
	 * @return void
	 */
	public function note( string $tag, string $note ): void {
		$this->report[ $tag ][ $note ] = ( $this->report[ $tag ][ $note ] ?? 0 ) + 1;
	}

	/**
	 * Notes that a rule keeps its module as a fallback, and why.
	 *
	 * The report counts the module as a fallback, not as converted, so the
	 * `fallback` column of `convert` lists it.
	 *
	 * @param string $tag    Module tag.
	 * @param string $reason Reason, such as `no form plugin`.
	 * @return void
	 */
	public function keep( string $tag, string $reason ): void {
		$this->note( $tag, 'kept: ' . $reason );
		$this->note( $tag, 'fallback' );

		$converted = ( $this->report[ $tag ]['converted'] ?? 0 ) - 1;

		if ( $converted > 0 ) {
			$this->report[ $tag ]['converted'] = $converted;
		} else {
			unset( $this->report[ $tag ]['converted'] );
		}
	}

	/**
	 * Runs a conversion inside a column, with the space Divi leaves between the
	 * column's modules.
	 *
	 * @param array{desktop: string, tablet: string, phone: string} $gap     Space between modules, per viewport.
	 * @param callable                                              $convert Conversion; returns block specs.
	 * @return array[]
	 */
	public function with_module_gap( array $gap, callable $convert ): array {
		$this->module_gaps[] = $gap;

		try {
			return $convert();
		} finally {
			array_pop( $this->module_gaps );
		}
	}

	/**
	 * Returns the space between modules in the column being converted, or
	 * null outside a column.
	 *
	 * @return array{desktop: string, tablet: string, phone: string}|null
	 */
	public function module_gap(): ?array {
		return [] !== $this->module_gaps ? $this->module_gaps[ array_key_last( $this->module_gaps ) ] : null;
	}

	/**
	 * Runs a conversion inside a column of a type, such as `4_4`.
	 *
	 * @param string   $type    Column type.
	 * @param callable $convert Conversion; returns block specs.
	 * @return array[]
	 */
	public function with_column_type( string $type, callable $convert ): array {
		$this->column_types[] = $type;

		try {
			return $convert();
		} finally {
			array_pop( $this->column_types );
		}
	}

	/**
	 * Returns the types of the columns being converted, innermost last. The
	 * list is empty outside a column.
	 *
	 * @return string[]
	 */
	public function column_types(): array {
		return $this->column_types;
	}

	/**
	 * Runs a conversion inside a row whose columns have these types.
	 *
	 * @param string[] $types   Column types of the row, in order.
	 * @param callable $convert Conversion; returns block specs.
	 * @return array[]
	 */
	public function with_row_types( array $types, callable $convert ): array {
		$this->row_types[] = $types;

		try {
			return $convert();
		} finally {
			array_pop( $this->row_types );
		}
	}

	/**
	 * Returns the column types of the innermost row being converted, in
	 * order. The list is empty outside a row with several columns.
	 *
	 * @return string[]
	 */
	public function row_types(): array {
		return [] !== $this->row_types ? $this->row_types[ array_key_last( $this->row_types ) ] : [];
	}

	/**
	 * Whether the module being converted is the last one of its container.
	 *
	 * @return bool
	 */
	public function is_last_child(): bool {
		return [] === $this->last_children || $this->last_children[ array_key_last( $this->last_children ) ];
	}

	/**
	 * Returns how many modules of each type were converted or fell back.
	 *
	 * @return array<string, array<string, int>>
	 */
	public function report(): array {
		ksort( $this->report );
		return $this->report;
	}

	/**
	 * Returns the rules, keyed by shortcode tag.
	 *
	 * @return array<string, Rules\Rule>
	 */
	public function rules(): array {
		return $this->rules;
	}

	/**
	 * Returns the registry that picks the target of each kind.
	 *
	 * @return Targets\Targets
	 */
	public function targets(): Targets\Targets {
		return $this->targets;
	}

	/**
	 * Declares the settings of every module that the converter reads before
	 * a rule does: the module's Global Preset, and the Library item of a
	 * global module with the tabs the page copy syncs.
	 *
	 * @return Coverage\Declaration
	 */
	public static function coverage(): Coverage\Declaration {
		return ( new Coverage\Declaration() )
			->handled( [ '_module_preset', 'global_module', 'saved_tabs' ] )
			->meta( Coverage\Declaration::BUILDER_META );
	}

	/**
	 * Whether a layout holds only sections, rows, columns and WooCommerce modules.
	 *
	 * @param Node $node Parsed layout.
	 * @return bool
	 */
	public function is_product_layout( Node $node ): bool {
		$has_woocommerce = false;

		foreach ( $node->children as $child ) {
			if ( str_starts_with( $child->tag, 'et_pb_wc_' ) ) {
				$has_woocommerce = true;
				continue;
			}

			$is_layout = preg_match( '/^et_pb_(section|row|row_inner|column|column_inner)$/', $child->tag );

			if ( 1 !== $is_layout ) {
				return false;
			}

			if ( [] !== $child->children && ! $this->is_product_layout( $child ) ) {
				return false;
			}

			$has_woocommerce = $has_woocommerce || $this->contains_woocommerce( $child );
		}

		return $has_woocommerce;
	}

	/**
	 * Returns a reference to the synced pattern of a global module, or the
	 * module's blocks when the page copy converts into other blocks than the
	 * Library item, for example because the page keeps settings that the
	 * item leaves out of the sync.
	 *
	 * The item converts in the page's place, so a row in a column of another
	 * width can give other blocks and another pattern.
	 *
	 * @param string  $tag       Module tag.
	 * @param int     $layout_id Library item ID.
	 * @param Node    $item      Library item module with no page settings.
	 * @param array[] $specs     Blocks of the page copy.
	 * @return array[]
	 */
	private function synced( string $tag, int $layout_id, Node $item, array $specs ): array {
		// The page copy already counted the item's notes.
		$report     = $this->report;
		$item_specs = $this->convert_node( $item );

		$this->report = $report;

		if ( wp_json_encode( $item_specs ) !== wp_json_encode( $specs ) ) {
			$this->note( $tag, "global module {$layout_id} differs from the Library item: inline copy" );

			return $specs;
		}

		$serializer = $this->serializer();
		$markup     = $serializer->serialize( $specs );

		array_push( $this->pattern_notes, ...$serializer->notes );

		$ref = SyncedPatterns::ref( $layout_id, $markup );

		if ( is_wp_error( $ref ) ) {
			$this->note( $tag, "global module {$layout_id}: inline copy, the pattern could not be saved: " . $ref->get_error_message() );

			return $specs;
		}

		$this->note( $tag, "global module {$layout_id}: synced pattern {$ref}" );

		$filtered = Content::filter_note( $markup, (string) get_post_field( 'post_content', $ref, 'raw' ) );

		if ( '' !== $filtered ) {
			$this->note( $tag, "global module {$layout_id}: synced pattern {$ref} {$filtered}" );
		}

		return [ Spec::block( 'core/block', [ 'ref' => $ref ] ) ];
	}

	/**
	 * Returns a global module as Divi renders it (see `GlobalModule::resolve()`),
	 * with the Global Presets and Divi's migrations applied.
	 *
	 * @param Node $node      Module node.
	 * @param int  $layout_id Library item ID from `global_module`.
	 * @return Node|null The merged module, or null when the node is not global,
	 *                   the item is missing, or the item is already being converted.
	 */
	private function resolve_global( Node $node, int $layout_id ): ?Node {
		if ( $layout_id <= 0 || isset( $this->resolving[ $layout_id ] ) ) {
			return null;
		}

		$parser = new Parser();
		$merged = GlobalModule::resolve( ModuleCustomizer::without_classes( $node ), $parser );

		foreach ( $parser->unresolved() as $item ) {
			$this->note( $item['tag'], 'unresolved dynamic content: ' . $item['type'] );
		}

		if ( null === $merged ) {
			return null;
		}

		$this->note_unpublished( $node->tag, $layout_id );

		// The Library item's modules get their presets as the page's modules do.
		$this->module_presets->apply( $merged );
		$this->customize( $merged );
		Migrations::apply( $merged );

		return $merged;
	}

	/**
	 * Adds the classes of Divi's module customizer sizes to a node and its
	 * descendants, and notes the sizes that the theme kit does not style.
	 *
	 * @param Node $node Node.
	 * @return void
	 */
	private function customize( Node $node ): void {
		foreach ( $this->module_customizer->apply( $node, $this->column_types ) as $tag => $settings ) {
			$this->note( $tag, 'not converted: module customizer ' . implode( ', ', $settings ) );
		}
	}

	/**
	 * Notes once that a global module's Library item is not published, so
	 * content such as a draft, private or trashed text is in the converted
	 * post.
	 *
	 * @param string $tag       Module tag.
	 * @param int    $layout_id Library item ID.
	 * @return void
	 */
	private function note_unpublished( string $tag, int $layout_id ): void {
		$layout = get_post( $layout_id );

		if ( ! $layout instanceof \WP_Post || 'publish' === $layout->post_status ) {
			return;
		}

		$note = "global module {$layout_id}: Library item status is {$layout->post_status}";

		// The report holds the note when another module already used the item.
		foreach ( $this->report as $outcomes ) {
			if ( isset( $outcomes[ $note ] ) ) {
				return;
			}
		}

		$this->note( $tag, $note );
	}

	/**
	 * Whether a node holds a WooCommerce module at any depth.
	 *
	 * @param Node $node Node.
	 * @return bool
	 */
	private function contains_woocommerce( Node $node ): bool {
		foreach ( $node->children as $child ) {
			if ( str_starts_with( $child->tag, 'et_pb_wc_' ) || $this->contains_woocommerce( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the block specs of text outside the modules of a node.
	 *
	 * Root text that is not blank becomes raw HTML. In a section, row or
	 * column, the paragraph tags and line breaks that automatic paragraphs
	 * leave next to the modules are removed first. Text that then shows no
	 * content gives no block: white space, no-break spaces, empty
	 * paragraphs and inline elements, line breaks and HTML comments. A
	 * shortcode alone there becomes a paragraph of its own, so the raw
	 * handler treats it as a standalone shortcode.
	 *
	 * @param string $tag  Tag of the node that holds the text.
	 * @param string $text Text.
	 * @return array[]
	 */
	private function text_specs( string $tag, string $text ): array {
		if ( ! self::keeps_text( $tag ) ) {
			return [];
		}

		$trimmed = trim( $text );

		if ( 'root' === $tag ) {
			return '' === $trimmed ? [] : [ Spec::raw( $text ) ];
		}

		$text    = preg_replace( [ self::STRAY_START_PATTERN, self::STRAY_END_PATTERN ], '', $text ) ?? $text;
		$visible = $text;

		// An inline element can hold another empty one, so the pattern runs until nothing changes.
		do {
			$previous = $visible;
			$visible  = preg_replace( self::EMPTY_INLINE_PATTERN, '', $visible ) ?? $visible;
		} while ( $visible !== $previous );

		$visible = preg_replace( self::BLANK_PATTERN, '', $visible ) ?? $visible;

		if ( '' === $visible ) {
			return [];
		}

		$core              = preg_replace( self::BLANK_EDGES_PATTERN, '', $text ) ?? $text;
		$is_lone_shortcode = 1 === preg_match( self::LONE_SHORTCODE_PATTERN, $core );

		return [ Spec::raw( $is_lone_shortcode ? '<p>' . $core . '</p>' : $text ) ];
	}
}
