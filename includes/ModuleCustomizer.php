<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Rules\Column;

defined( 'ABSPATH' ) || exit;

/**
 * Moves the sizes of Divi's module customizer to the theme.
 *
 * Divi prints these sizes as site-wide CSS for each module type that its
 * `builder_custom_defaults_unmigrated` option lists. The converted blocks
 * hold none of them: a module that takes a size gets a class, the theme kit
 * styles the class, and the size is a `settings.custom.kit` value in
 * theme.json. A module's own setting and its preset stay on the block and
 * win over the class.
 */
class ModuleCustomizer {

	/**
	 * Divi's default of each setting. Divi prints no CSS for a value that
	 * equals its default.
	 */
	const DEFAULTS = [
		'et_pb_accordion'            => [
			'toggle_font_size' => '16',
			'custom_padding'   => '20',
		],
		'et_pb_blog'                 => [
			'header_font_size' => '18',
			'meta_font_size'   => '14',
		],
		'et_pb_blog_masonry'         => [
			'header_font_size' => '26',
			'meta_font_size'   => '14',
		],
		'et_pb_blurb'                => [ 'header_font_size' => '18' ],
		'et_pb_contact_form'         => [
			'title_font_size'      => '26',
			'form_field_font_size' => '14',
			'captcha_font_size'    => '14',
			'padding'              => '16',
		],
		'et_pb_counters'             => [
			'title_font_size'   => '12',
			'percent_font_size' => '12',
			'padding'           => '0',
		],
		'et_pb_cta'                  => [
			'header_font_size' => '26',
			'custom_padding'   => '40',
		],
		'et_pb_filterable_portfolio' => [
			'title_font_size'   => '18',
			'caption_font_size' => '14',
			'filter_font_size'  => '14',
		],
		'et_pb_fullwidth_slider'     => [
			'header_font_size' => '46',
			'body_font_size'   => '16',
			'padding'          => '16',
		],
		'et_pb_gallery'              => [
			'title_font_size'   => '16',
			'caption_font_size' => '14',
		],
		'et_pb_number_counter'       => [
			'title_font_size'  => '16',
			'number_font_size' => '72',
		],
		'et_pb_portfolio'            => [
			'title_font_size'   => '18',
			'caption_font_size' => '14',
		],
		'et_pb_sidebar'              => [ 'header_font_size' => '18' ],
		'et_pb_slider'               => [
			'header_font_size' => '46',
			'body_font_size'   => '16',
			'padding'          => '16',
		],
		'et_pb_social_media_follow'  => [ 'icon_size' => '14' ],
		'et_pb_team_member'          => [
			'header_font_size'    => '18',
			'subheader_font_size' => '14',
		],
		'et_pb_toggle'               => [
			'title_font_size' => '16',
			'custom_padding'  => '20',
		],
	];

	/**
	 * Sizes that the theme kit styles, per module type and customizer
	 * setting: the theme.json value, the module setting that wins over it,
	 * and the setting and value of the heading level that Divi's selector
	 * needs. Padding has no module setting here, because a module can set
	 * each side.
	 */
	const THEME_VALUES = [
		'et_pb_accordion'            => [
			'toggle_font_size' => [ 'accordionTitleSize', 'toggle_font_size' ],
			'custom_padding'   => [ 'accordionPadding' ],
		],
		'et_pb_blog'                 => [
			'header_font_size' => [ 'blogTitleSize', 'header_font_size', 'header_level', 'h2' ],
			'meta_font_size'   => [ 'blogMetaSize', 'meta_font_size' ],
		],
		'et_pb_blog_masonry'         => [
			'header_font_size' => [ 'blogGridTitleSize', 'header_font_size', 'header_level', 'h2' ],
			'meta_font_size'   => [ 'blogGridMetaSize', 'meta_font_size' ],
		],
		'et_pb_blurb'                => [ 'header_font_size' => [ 'blurbTitleSize', 'header_font_size', 'header_level', 'h4' ] ],
		'et_pb_contact_form'         => [ 'title_font_size' => [ 'contactFormTitleSize', 'title_font_size' ] ],
		'et_pb_counters'             => [ 'title_font_size' => [ 'countersTitleSize', 'title_font_size' ] ],
		'et_pb_cta'                  => [
			'header_font_size' => [ 'ctaTitleSize', 'header_font_size', 'header_level', 'h2' ],
			'custom_padding'   => [ 'ctaPadding' ],
		],
		'et_pb_filterable_portfolio' => [
			'title_font_size'   => [ 'filterablePortfolioTitleSize', 'title_font_size', 'title_level', 'h2' ],
			'caption_font_size' => [ 'filterablePortfolioMetaSize', 'caption_font_size' ],
		],
		'et_pb_fullwidth_slider'     => [
			'header_font_size' => [ 'fullwidthSliderTitleSize', 'header_font_size' ],
			'body_font_size'   => [ 'fullwidthSliderTextSize', 'body_font_size' ],
			'padding'          => [ 'fullwidthSliderPadding' ],
		],
		'et_pb_number_counter'       => [
			'title_font_size'  => [ 'numberCounterTitleSize', 'title_font_size', 'title_level', 'h3' ],
			'number_font_size' => [ 'numberCounterNumberSize', 'number_font_size' ],
		],
		'et_pb_portfolio'            => [
			'title_font_size'   => [ 'portfolioTitleSize', 'title_font_size', 'title_level', 'h2' ],
			'caption_font_size' => [ 'portfolioMetaSize', 'caption_font_size' ],
		],
		'et_pb_slider'               => [
			'header_font_size' => [ 'sliderTitleSize', 'header_font_size' ],
			'body_font_size'   => [ 'sliderTextSize', 'body_font_size' ],
			'padding'          => [ 'sliderPadding' ],
		],
		'et_pb_team_member'          => [
			'header_font_size'    => [ 'teamMemberTitleSize', 'header_font_size', 'header_level', 'h4' ],
			'subheader_font_size' => [ 'teamMemberPositionSize', 'position_font_size' ],
		],
		'et_pb_toggle'               => [
			'title_font_size' => [ 'toggleTitleSize', 'title_font_size', 'title_level', 'h5' ],
			'custom_padding'  => [ 'togglePadding' ],
		],
	];

	/**
	 * Values with a smaller size in a 1/3 or 1/4 column. The class of the
	 * module ends in `-narrow` there, and the theme kit has Divi's factor.
	 */
	const NARROW_VALUES = [ 'blogTitleSize', 'contactFormTitleSize', 'ctaTitleSize', 'sliderTitleSize', 'sliderTextSize' ];

	/**
	 * Column types of NARROW_VALUES.
	 */
	const NARROW_COLUMNS = [ '1_3', '1_4' ];

	/**
	 * Start of the classes.
	 */
	const CLASS_PREFIX = 'has-divi-';

	/**
	 * Sizes that Divi prints, per module type and customizer setting.
	 *
	 * @var array<string, array<string, float>>
	 */
	private array $sizes;

	/**
	 * Creates the module customizer.
	 *
	 * @param array<string, array<string, float>> $sizes Sizes that Divi prints, per module type and customizer setting.
	 */
	public function __construct( array $sizes = [] ) {
		$this->sizes = $sizes;
	}

	/**
	 * Reads the sizes from Divi's theme options.
	 *
	 * @return ModuleCustomizer
	 */
	public static function from_options(): ModuleCustomizer {
		$options = get_option( 'et_divi', [] );
		$options = is_array( $options ) ? $options : [];
		$listed  = array_filter( (array) ( $options['builder_custom_defaults_unmigrated'] ?? [] ), fn( $entry ) => [] !== (array) $entry && ! empty( $entry ) );
		$sizes   = [];

		foreach ( array_intersect_key( self::DEFAULTS, $listed ) as $type => $defaults ) {
			foreach ( $defaults as $setting => $default ) {
				$value = $options[ $type . '-' . $setting ] ?? '';

				if ( is_numeric( $value ) && ! empty( $value ) && $default !== (string) $value ) {
					$sizes[ $type ][ $setting ] = (float) $value;
				}
			}
		}

		return new self( $sizes );
	}

	/**
	 * Adds the classes to a node and its descendants.
	 *
	 * @param Node     $node    Node.
	 * @param string[] $columns Types of the columns around the node, the outer column first.
	 * @return array<string, string[]> Customizer settings that the theme kit does not style, per module type.
	 */
	public function apply( Node $node, array $columns = [] ): array {
		if ( [] === $this->sizes ) {
			return [];
		}

		$type      = $this->type( $node );
		$settings  = array_fill_keys( array_keys( $this->sizes[ $type ] ?? [] ), $type );
		$unapplied = [];

		// Divi's portfolio rules also select the filterable portfolio, whose own rules come later.
		if ( 'et_pb_filterable_portfolio' === $type ) {
			$settings += array_fill_keys( array_keys( $this->sizes['et_pb_portfolio'] ?? [] ), 'et_pb_portfolio' );
		}

		foreach ( $settings as $setting => $source ) {
			if ( isset( self::THEME_VALUES[ $source ][ $setting ] ) ) {
				self::add_class( $node, self::THEME_VALUES[ $source ][ $setting ], $columns );
			} else {
				$unapplied[ $node->tag ][] = $setting;
			}
		}

		if ( in_array( $node->tag, [ 'et_pb_column', 'et_pb_column_inner' ], true ) ) {
			$columns[] = $node->attr( 'type', '4_4' );
		}

		foreach ( $node->children as $child ) {
			foreach ( $this->apply( $child, $columns ) as $child_type => $child_settings ) {
				$unapplied[ $child_type ] = array_values( array_unique( [ ...( $unapplied[ $child_type ] ?? [] ), ...$child_settings ] ) );
			}
		}

		return $unapplied;
	}

	/**
	 * Returns the sizes as `settings.custom.kit` values.
	 *
	 * @return array<string, string> Sizes keyed by value name.
	 */
	public function theme_values(): array {
		$values = [];

		foreach ( $this->sizes as $type => $settings ) {
			foreach ( $settings as $setting => $size ) {
				$name = self::THEME_VALUES[ $type ][ $setting ][0] ?? '';

				if ( '' !== $name ) {
					// Divi pads the text box of a slide in percent.
					$values[ $name ] = $size . ( str_ends_with( $name, 'SliderPadding' ) || 'sliderPadding' === $name ? '%' : 'px' );
				}
			}
		}

		return $values;
	}

	/**
	 * Whether a module takes a size from the theme, so its blocks leave
	 * Divi's default out.
	 *
	 * @param Node   $node Module node.
	 * @param string $size End of the class, such as `title-size` or `padding`.
	 * @return bool
	 */
	public static function has_theme_size( Node $node, string $size ): bool {
		return 1 === preg_match( '/(?:^|\s)' . self::CLASS_PREFIX . '[a-z-]+-' . preg_quote( $size, '/' ) . '(?:-narrow)?(?:\s|$)/', $node->attr( 'module_class' ) );
	}

	/**
	 * Returns a copy of a node without the size classes. The page copy of a
	 * global module has no settings of its own, so its classes do not tell
	 * which sizes the Library item sets.
	 *
	 * @param Node $node Module node.
	 * @return Node
	 */
	public static function without_classes( Node $node ): Node {
		$pattern = '/^' . self::CLASS_PREFIX . '[a-z-]+-(?:size|padding)(?:-narrow)?$/';
		$classes = preg_grep( $pattern, explode( ' ', $node->attr( 'module_class' ) ) );

		if ( [] === $classes || false === $classes ) {
			return $node;
		}

		$copy = clone $node;

		$copy->attrs['module_class'] = implode( ' ', array_diff( explode( ' ', $node->attr( 'module_class' ) ), $classes ) );

		if ( '' === $copy->attrs['module_class'] ) {
			unset( $copy->attrs['module_class'] );
		}

		return $copy;
	}

	/**
	 * Returns the type that the customizer files a module under. A blog with
	 * a grid layout has its own type.
	 *
	 * @param Node $node Module node.
	 * @return string
	 */
	private function type( Node $node ): string {
		return 'et_pb_blog' === $node->tag && 'off' === $node->attr( 'fullwidth', 'on' ) ? 'et_pb_blog_masonry' : $node->tag;
	}

	/**
	 * Adds the class of a size to a module that does not set the size, and
	 * whose heading level Divi's selector matches.
	 *
	 * @param Node     $node    Module node.
	 * @param string[] $value   Entry of THEME_VALUES.
	 * @param string[] $columns Types of the columns around the module.
	 * @return void
	 */
	private static function add_class( Node $node, array $value, array $columns ): void {
		[ $name, $setting, $level_name, $level ] = $value + [ '', '', '', '' ];

		if ( ( '' !== $setting && '' !== $node->attr( $setting ) ) || ( '' !== $level_name && $level !== $node->attr( $level_name, $level ) ) ) {
			return;
		}

		$class = self::CLASS_PREFIX . strtolower( (string) preg_replace( '/(?=[A-Z])/', '-', $name ) );

		if ( in_array( $name, self::NARROW_VALUES, true ) && [] !== array_intersect( Column::class_types( $columns ), self::NARROW_COLUMNS ) ) {
			$class .= '-narrow';
		}

		$classes = array_filter( explode( ' ', $node->attr( 'module_class' ) ) );

		$node->attrs['module_class'] = implode( ' ', array_unique( [ ...$classes, $class ] ) );
	}
}
