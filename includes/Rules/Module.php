<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\ModuleCustomizer;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\CustomCss;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\TextShadow;
use S3S\WP\DiviMigration\Styles\Values;
use S3S\WP\DiviMigration\Targets\Css;
use S3S\WP\DiviMigration\Targets\Target;
use S3S\WP\DiviMigration\Targets\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * Shared handling of the design settings every Divi module has.
 */
abstract class Module implements Rule {

	/**
	 * Divi's `disabled_on` positions, mapped to block visibility viewports.
	 */
	const VISIBILITY_VIEWPORTS = [ 'mobile', 'tablet', 'desktop' ];

	/**
	 * Text color of Divi's dark background layout.
	 */
	const DARK_LAYOUT_TEXT = '#ffffff';

	/**
	 * Modules whose padding in Divi's older `top|bottom` format Divi rewrites
	 * to the four-part format before it renders them.
	 */
	const LEGACY_PADDING_TAGS = [ 'et_pb_section' ];

	/**
	 * The theme's content size, which a row without a width has.
	 */
	const THEME_CONTENT_SIZE = 'var(--wp--style--global--content-size)';

	/**
	 * Divi's accent color when the theme's `accent_color` option is not set.
	 */
	const DEFAULT_ACCENT = '#7ebec5';

	/**
	 * Color of links and button text in Divi's style sheet, without an
	 * `accent_color` option.
	 */
	const DEFAULT_LINK_COLOR = '#2ea3f2';

	/**
	 * Side padding that Divi gives a button whose icon always shows: the
	 * side with the icon, and the other side.
	 */
	const ICON_PADDING = [ '2em', '0.7em' ];

	/**
	 * Social Icons sizes, in pixels.
	 */
	const SOCIAL_ICON_SIZES = [
		'has-small-icon-size'  => 16,
		'has-normal-icon-size' => 24,
		'has-large-icon-size'  => 36,
		'has-huge-icon-size'   => 48,
	];

	/**
	 * Section, row and column tags.
	 */
	const STRUCTURE_TAGS = [ 'et_pb_section', 'et_pb_row', 'et_pb_row_inner', 'et_pb_column', 'et_pb_column_inner' ];

	/**
	 * Divi's custom CSS settings that apply to the module itself, and the
	 * rule each one becomes in the block's custom CSS. Other `custom_css_*`
	 * settings style parts inside the module.
	 */
	const CUSTOM_CSS_SLOTS = [
		'custom_css_main_element' => '%s',
		'custom_css_before'       => "&::before {\n%s\n}",
		'custom_css_after'        => "&::after {\n%s\n}",
	];

	/**
	 * Theme kit class of a button or a module on Divi's dark background layout.
	 */
	const DARK_LAYOUT_CLASS = 'has-divi-dark-layout';

	/**
	 * Class of a button with a percentage in its padding.
	 */
	const PERCENT_PADDING_CLASS = 'has-divi-percent-padding';

	/**
	 * Divi's default background layout of the modules whose buttons follow
	 * it. Other modules default to `light`.
	 */
	const BUTTON_LAYOUT_DEFAULTS = [
		'et_pb_cta'              => 'dark',
		'et_pb_fullwidth_header' => 'dark',
		'et_pb_slide'            => 'dark',
	];

	/**
	 * Modules that Divi gives no module link.
	 */
	const NO_MODULE_LINK_TAGS = [ 'et_pb_button', 'et_pb_image', 'et_pb_fullwidth_image', 'et_pb_video', 'et_pb_search', 'et_pb_social_media_follow' ];

	/**
	 * Theme kit class of a module's container that holds the module link.
	 */
	const MODULE_LINK_WRAPPER_CLASS = 'has-divi-module-link';

	/**
	 * Theme kit class of the paragraph that holds the module link.
	 */
	const MODULE_LINK_CLASS = 'divi-module-link';

	/**
	 * Divi's filter and blend mode settings, with their defaults. Divi
	 * applies the `child_` variants to a module's image.
	 */
	const FILTER_DEFAULTS = [
		'filter_hue_rotate' => '0deg',
		'filter_saturate'   => '100%',
		'filter_brightness' => '100%',
		'filter_contrast'   => '100%',
		'filter_invert'     => '0%',
		'filter_sepia'      => '0%',
		'filter_opacity'    => '100%',
		'filter_blur'       => '0px',
		'mix_blend_mode'    => 'normal',
	];

	/**
	 * The Divi version that moved the Image module's `animation` setting to
	 * `animation_style` and the other animation settings.
	 */
	const ANIMATION_VERSION = '3.0.72';

	/**
	 * Divi's background gradient settings, besides the switch
	 * `use_background_color_gradient`.
	 */
	const GRADIENT_SETTINGS = [ 'background_color_gradient_type', 'background_color_gradient_direction', 'background_color_gradient_direction_radial', 'background_color_gradient_start', 'background_color_gradient_end', 'background_color_gradient_start_position', 'background_color_gradient_end_position', 'background_color_gradient_overlays_image' ];

	/**
	 * Button length settings that have a hover value, keyed by attribute
	 * suffix, mapped to their style path.
	 */
	const BUTTON_HOVER_LENGTHS = [
		'_text_size'      => [ 'typography', 'fontSize' ],
		'_letter_spacing' => [ 'typography', 'letterSpacing' ],
		'_border_width'   => [ 'border', 'width' ],
		'_border_radius'  => [ 'border', 'radius' ],
	];

	/**
	 * Button settings that only change Divi's button icon, which has no
	 * block equivalent: on, the icon, its place, and whether it shows on
	 * hover only.
	 */
	const BUTTON_ICON_SUFFIXES = [ '_use_icon', '_icon', '_icon_placement', '_on_hover', '_icon_color' ];

	/**
	 * Target that the rule's coverage follows, or null when the coverage
	 * lists every setting the rule can read.
	 *
	 * @var Target|null
	 */
	protected ?Target $target = null;

	/**
	 * Name of the target that the rule's coverage follows.
	 *
	 * @var string
	 */
	protected string $target_name = '';

	/**
	 * Returns the attributes every converted block shares: anchor, class
	 * name, the module's label and its visibility per viewport.
	 *
	 * @param Node   $node       Module node.
	 * @param string $class_name Extra class name for the block.
	 * @return array
	 */
	protected function common_attributes( Node $node, string $class_name = '' ): array {
		$attributes = [];
		$classes    = trim( $class_name . ' ' . $node->attr( 'module_class' ) );

		if ( '' !== $classes ) {
			$attributes['className'] = $classes;
		}

		// An HTML ID holds any character but whitespace.
		$module_id = (string) preg_replace( '/[ \t\n\f\r]+/', '', $node->attr( 'module_id' ) );

		if ( '' !== $module_id ) {
			$attributes['anchor'] = $module_id;
		}

		$admin_label = $node->attr( 'admin_label' );

		if ( '' !== $admin_label ) {
			$attributes['metadata']['name'] = $admin_label;
		}

		$hidden = $this->hidden_viewports( $node );

		if ( [] !== $hidden ) {
			$attributes['metadata']['blockVisibility']['viewport'] = array_fill_keys( $hidden, false );
		}

		return $attributes;
	}

	/**
	 * Declares the settings `common_attributes()` reads.
	 *
	 * @return Declaration
	 */
	protected function common_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'module_class', 'module_id', 'admin_label', 'disabled_on' ] );
	}

	/**
	 * Applies the settings that Divi gives every module to the blocks of a
	 * converted module: the module's custom CSS, the module link, and the
	 * report notes of the entrance animation and the CSS filters, which are
	 * not converted.
	 *
	 * @param Node      $node      Module node.
	 * @param array[]   $specs     Block specs of the module.
	 * @param Converter $converter Converter, for the report.
	 * @return array[]
	 */
	public function shared_settings( Node $node, array $specs, Converter $converter ): array {
		if ( self::has_animation( $node ) ) {
			$converter->note( $node->tag, 'not converted: entrance animation' );
		}

		$specs = $this->module_custom_css( $node, $specs, $converter );

		foreach ( self::FILTER_DEFAULTS as $name => $default ) {
			foreach ( [ $name, 'child_' . $name ] as $setting ) {
				$value = strtolower( $node->attr( $setting ) );

				if ( '' !== $value && strtolower( $default ) !== $value ) {
					$converter->note( $node->tag, 'not converted: CSS filter' );
					break 2;
				}
			}
		}

		return $this->module_link( $node, $specs );
	}

	/**
	 * Adds a module's own custom CSS (`custom_css_main_element`, `_before`,
	 * `_after`) to the custom CSS of the module's block, and notes the custom
	 * CSS of the module's parts, such as `custom_css_title`. Section, row and
	 * column rules add their own custom CSS.
	 *
	 * Divi applies the button module's custom CSS to the button, so it goes
	 * on the Button block. A module that converts to more than one block, or
	 * to a block without custom CSS support, keeps a note.
	 *
	 * @param Node      $node      Module node.
	 * @param array[]   $specs     Block specs of the module.
	 * @param Converter $converter Converter, for the report.
	 * @return array[]
	 */
	private function module_custom_css( Node $node, array $specs, Converter $converter ): array {
		if ( in_array( $node->tag, self::STRUCTURE_TAGS, true ) ) {
			return $specs;
		}

		foreach ( $node->attrs as $name => $value ) {
			if ( str_starts_with( (string) $name, 'custom_css_' ) && ! isset( self::CUSTOM_CSS_SLOTS[ $name ] ) && '' !== trim( (string) $value ) ) {
				$converter->note( $node->tag, 'not converted: custom CSS of a module part' );
				break;
			}
		}

		$css = self::custom_css_text( $node );

		if ( '' === $css ) {
			return $specs;
		}

		$is_button = 'et_pb_button' === $node->tag;
		$spec      = 1 === count( $specs ) ? ( $is_button ? ( $specs[0]['innerBlocks'][0] ?? null ) : $specs[0] ) : null;
		$type      = is_array( $spec ) && isset( $spec['name'] ) ? \WP_Block_Type_Registry::get_instance()->get_registered( (string) $spec['name'] ) : null;

		if ( ! $type instanceof \WP_Block_Type || ! block_has_support( $type, 'customCSS', true ) ) {
			$converter->note( $node->tag, 'not converted: custom CSS' );

			return $specs;
		}

		$spec['attributes'] = self::with_class_and_css( $spec['attributes'] ?? [], [ 'style' => [ 'css' => $css ] ] );

		if ( $is_button ) {
			$specs[0]['innerBlocks'][0] = $spec;
		} else {
			$specs[0] = $spec;
		}

		return $specs;
	}

	/**
	 * Declares the settings `shared_settings()` reads for a module type.
	 *
	 * @param string $tag Module tag.
	 * @return Declaration
	 */
	public static function shared_settings_coverage( string $tag ): Declaration {
		$declared = ( new Declaration() )
			->noted( [ 'animation*' ], 'entrance animation', Declaration::RESPONSIVE )
			->noted( [ 'custom_css_*' ], 'custom CSS of a module part' )
			->noted( [ ...array_keys( self::FILTER_DEFAULTS ), ...array_map( fn( string $name ) => 'child_' . $name, array_keys( self::FILTER_DEFAULTS ) ) ], 'CSS filter', Declaration::RESPONSIVE );

		if ( ! in_array( $tag, self::STRUCTURE_TAGS, true ) ) {
			$declared->handled( array_keys( self::CUSTOM_CSS_SLOTS ), Declaration::DESKTOP, 'the block\'s custom CSS, which needs the edit_css capability to survive an editor save' );
		}

		if ( ! in_array( $tag, [ ...self::STRUCTURE_TAGS, ...self::NO_MODULE_LINK_TAGS ], true ) ) {
			$declared->handled( [ 'link_option_url', 'link_option_url_new_window' ], Declaration::DESKTOP, 'a theme kit stretched link over the module' );
		}

		return $declared;
	}

	/**
	 * Whether Divi animates a module when it scrolls into view.
	 *
	 * Divi animates a module whose `animation_style` is not `none`. An image
	 * saved before Divi 3.0.72 keeps the older `animation` setting, which
	 * Divi reads when `animation_style` is empty: `off` turns it off, and an
	 * empty value is Divi's `left` on the Image module.
	 *
	 * @param Node $node Module node.
	 * @return bool
	 */
	public static function has_animation( Node $node ): bool {
		$style = $node->attr( 'animation_style' );

		if ( '' !== $style ) {
			return 'none' !== $style;
		}

		$version = $node->attr( '_builder_version', Values::LEGACY_BUILDER_VERSION );

		if ( ! in_array( $node->tag, [ 'et_pb_image', 'et_pb_fullwidth_image' ], true ) || version_compare( $version, self::ANIMATION_VERSION, '>=' ) ) {
			return false;
		}

		$legacy = $node->attr( 'animation' );

		return '' === $legacy ? 'et_pb_image' === $node->tag : 'off' !== $legacy;
	}

	/**
	 * Returns a module's blocks with Divi's module link: a link with the
	 * module's URL inside the module's container, which the theme kit
	 * stretches over the container, so the whole module is clickable.
	 *
	 * The link sits in a paragraph at the end of the container: a single
	 * Group or Column the module converts into, or a new Group around the
	 * module's blocks. A Cover gets a new Group, because the Cover puts its
	 * inner blocks in an inner container, and the theme kit needs the link
	 * paragraph as a direct child of the container. Its text, which screen
	 * readers announce, is the module's first heading, or the link's host, or
	 * the link itself.
	 *
	 * @param Node    $node  Module node.
	 * @param array[] $specs Block specs of the module.
	 * @return array[]
	 */
	protected function module_link( Node $node, array $specs ): array {
		$url = self::url( $node->attr( 'link_option_url' ) );

		if ( '' === $url || [] === $specs || in_array( $node->tag, [ ...self::STRUCTURE_TAGS, ...self::NO_MODULE_LINK_TAGS ], true ) ) {
			return $specs;
		}

		$target = $node->is_on( 'link_option_url_new_window' ) ? ' target="_blank" rel="noopener"' : '';
		$link   = Spec::block(
			'core/paragraph',
			[
				'className' => self::MODULE_LINK_CLASS,
				'content'   => sprintf( '<a href="%s"%s>%s</a>', esc_attr( $url ), $target, esc_html( self::link_name( $specs, $url ) ) ),
			]
		);

		$is_container = 1 === count( $specs ) && in_array( $specs[0]['name'] ?? '', [ 'core/group', 'core/column' ], true );

		if ( ! $is_container ) {
			$wrapper = [
				'className' => self::MODULE_LINK_WRAPPER_CLASS,
				'layout'    => [ 'type' => 'default' ],
			];

			// The new Group takes the wide or full alignment of a single block, so the module keeps its width.
			if ( 1 === count( $specs ) && in_array( $specs[0]['attributes']['align'] ?? '', [ 'wide', 'full' ], true ) ) {
				$wrapper['align'] = $specs[0]['attributes']['align'];
				unset( $specs[0]['attributes']['align'] );
			}

			return [ Spec::block( 'core/group', $wrapper, [ ...$specs, $link ] ) ];
		}

		$specs[0]['attributes']    = self::with_class_and_css( $specs[0]['attributes'] ?? [], [ 'className' => self::MODULE_LINK_WRAPPER_CLASS ] );
		$specs[0]['innerBlocks'][] = $link;

		return $specs;
	}

	/**
	 * Returns the text of a module link: the text of the module's first
	 * heading, or the link's host, or the link itself.
	 *
	 * @param array[] $specs Block specs of the module.
	 * @param string  $url   Module link.
	 * @return string
	 */
	private static function link_name( array $specs, string $url ): string {
		$heading = self::first_heading( $specs );

		if ( '' !== $heading ) {
			return $heading;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) && '' !== $host ? $host : $url;
	}

	/**
	 * Returns the plain text of the first heading in block specs, in a
	 * Heading block or in raw HTML, or an empty string.
	 *
	 * @param array[] $specs Block specs.
	 * @return string
	 */
	private static function first_heading( array $specs ): string {
		foreach ( $specs as $spec ) {
			$html = '';

			if ( 'core/heading' === ( $spec['name'] ?? '' ) ) {
				$html = (string) ( $spec['attributes']['content'] ?? '' );
			} elseif ( isset( $spec['raw'] ) && 1 === preg_match( '#<h[1-6][^>]*>(.*?)</h[1-6]>#is', (string) $spec['raw'], $matches ) ) {
				$html = $matches[1];
			}

			$text = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );

			if ( '' !== $text ) {
				return $text;
			}

			$inner = self::first_heading( $spec['innerBlocks'] ?? [] );

			if ( '' !== $inner ) {
				return $inner;
			}
		}

		return '';
	}

	/**
	 * Adds a module's background, spacing, border and minimum height settings
	 * to a style set.
	 *
	 * @param Node           $node    Module node.
	 * @param StyleSet       $style   Style set to fill.
	 * @param Presets        $presets Theme presets.
	 * @param array          $skip    Settings to leave out: `background`, `padding`, `margin`, `border`, `height`.
	 * @param Converter|null $converter Converter, for the report of settings that are not converted.
	 * @return void
	 */
	protected function design( Node $node, StyleSet $style, Presets $presets, array $skip = [], ?Converter $converter = null ): void {
		if ( ! in_array( 'background', $skip, true ) ) {
			$this->background( $node, $style, $presets, $converter );
		}

		foreach ( [
			'padding' => 'custom_padding',
			'margin'  => 'custom_margin',
		] as $property => $attribute ) {
			if ( in_array( $property, $skip, true ) ) {
				continue;
			}

			$this->spacing( $node, $attribute, [ 'spacing', $property ], $style );
		}

		if ( ! in_array( 'border', $skip, true ) ) {
			$this->border( $node, $style, $presets, $converter );
		}

		if ( ! in_array( 'height', $skip, true ) ) {
			$style->set( [ 'dimensions', 'minHeight' ], array_map( fn( $value ) => Values::is_length( $value ) ? ( is_numeric( $value ) ? $value . 'px' : $value ) : '', Values::responsive( $node, 'min_height' ) ) );
		}
	}

	/**
	 * Declares the settings `design()` reads, with the same settings to
	 * leave out.
	 *
	 * @param array $skip Settings to leave out: `background`, `padding`, `margin`, `border`, `height`.
	 * @return Declaration
	 */
	protected function design_coverage( array $skip = [] ): Declaration {
		$declared = new Declaration();

		if ( ! in_array( 'background', $skip, true ) ) {
			$declared
				->noted( [ 'use_background_color_gradient' ], 'background gradient' )
				->handled( [ 'background_color', 'background_image', 'background_enable_image', 'background_size', 'background_position', 'background_repeat' ], Declaration::RESPONSIVE )
				->handled( [ 'background_enable_color', 'parallax' ] )
				->partial( [ 'parallax_method' ], Declaration::DESKTOP, 'both methods give a fixed background image; Divi\'s default method moves the image with a script' )
				->handled( [ 'background_color' ], [ 'hover' ] );
		}

		foreach ( [
			'padding' => 'custom_padding',
			'margin'  => 'custom_margin',
		] as $property => $attribute ) {
			if ( ! in_array( $property, $skip, true ) ) {
				$declared->handled( [ $attribute ], Declaration::RESPONSIVE );
			}
		}

		if ( ! in_array( 'border', $skip, true ) ) {
			$sides = [];

			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				foreach ( [ 'width', 'color', 'style' ] as $property ) {
					$sides[] = sprintf( 'border_%s_%s', $property, $side );
				}
			}

			$declared
				->handled( [ 'border_width_all', 'border_style_all', 'border_color_all', 'border_radii' ] )
				->noted( $sides, 'border per side' );
		}

		if ( ! in_array( 'height', $skip, true ) ) {
			$declared->handled( [ 'min_height' ], Declaration::RESPONSIVE );
		}

		return $declared;
	}

	/**
	 * Adds a Divi spacing setting to a style set, per viewport.
	 *
	 * @param Node     $node      Module node.
	 * @param string   $attribute Spacing attribute, such as `custom_padding`.
	 * @param string[] $path      Style path, such as `[ 'spacing', 'padding' ]`.
	 * @param StyleSet $style     Style set to fill.
	 * @return void
	 */
	protected function spacing( Node $node, string $attribute, array $path, StyleSet $style ): void {
		$values = Values::responsive( $node, $attribute );

		if ( 'custom_padding' === $attribute && in_array( $node->tag, self::LEGACY_PADDING_TAGS, true ) ) {
			$values            = Values::legacy_mobile_padding( $node, $values );
			$values['desktop'] = Values::legacy_padding( $values['desktop'] );
		}

		$sides = Values::responsive_spacing( $values );

		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			$style->set( [ ...$path, $side ], array_map( fn( array $viewport ) => $viewport[ $side ] ?? '', $sides ) );
		}
	}

	/**
	 * Adds typography settings for a Divi text group, such as `header_2`.
	 *
	 * @param Node     $node    Module node.
	 * @param string   $prefix  Attribute prefix, such as `text` or `header_2`.
	 * @param StyleSet $style   Style set to fill.
	 * @param Presets  $presets Theme presets.
	 * @return void
	 */
	protected function typography( Node $node, string $prefix, StyleSet $style, Presets $presets ): void {
		$font = Values::font( $node->attr( $prefix . '_font' ) );

		if ( isset( $font['family'] ) ) {
			$style->set_value( [ 'typography', 'fontFamily' ], $presets->font_family( $font['family'] ) );
		}

		if ( isset( $font['weight'] ) ) {
			$style->set_value( [ 'typography', 'fontWeight' ], $font['weight'] );
		}

		if ( ! empty( $font['italic'] ) ) {
			$style->set_value( [ 'typography', 'fontStyle' ], 'italic' );
		}

		if ( ! empty( $font['uppercase'] ) ) {
			$style->set_value( [ 'typography', 'textTransform' ], 'uppercase' );
		}

		if ( ! empty( $font['underline'] ) ) {
			$style->set_value( [ 'typography', 'textDecoration' ], 'underline' );
		} elseif ( ! empty( $font['strikethrough'] ) ) {
			$style->set_value( [ 'typography', 'textDecoration' ], 'line-through' );
		}

		$sizes = array_map( fn( string $size ) => $presets->font_size( Values::with_unit( $size ) ), Values::responsive( $node, $prefix . '_font_size' ) );
		$style->set( [ 'typography', 'fontSize' ], $sizes );

		$line_heights = array_map( fn( string $height ) => self::line_height( Values::with_unit( $height, true ) ), Values::responsive( $node, $prefix . '_line_height' ) );
		$style->set( [ 'typography', 'lineHeight' ], $line_heights );

		$style->set( [ 'typography', 'letterSpacing' ], array_map( [ Values::class, 'with_unit' ], Values::responsive( $node, $prefix . '_letter_spacing' ) ) );

		$style->set( [ 'color', 'text' ], $presets->responsive( Values::responsive( $node, $prefix . '_text_color' ) ) );
	}

	/**
	 * Sets the size that Divi's customizer rules give a module title, as a
	 * multiple of the heading size option, when the module sets no size of
	 * its own. A module size wins over the customizer rules in Divi, and so
	 * does a size of the module customizer, which the theme styles.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $prefix    Settings prefix of the title, such as `header`.
	 * @param StyleSet  $style     Title style set.
	 * @param Converter $converter Converter.
	 * @param float     $factor    Multiple of the heading size option.
	 * @return void
	 */
	protected function header_rule_size( Node $node, string $prefix, StyleSet $style, Converter $converter, float $factor ): void {
		if ( [] !== array_filter( Values::responsive( $node, $prefix . '_font_size' ) ) || ModuleCustomizer::has_theme_size( $node, 'title-size' ) ) {
			return;
		}

		$sizes = array_map( fn( string $size ) => '' !== $size ? $converter->presets->font_size( $size ) : '', $converter->settings->header_rule_sizes( $factor ) );
		$style->set( [ 'typography', 'fontSize' ], $sizes );
	}

	/**
	 * Declares the settings `typography()` reads for a text group.
	 *
	 * @param string $prefix Attribute prefix, such as `text` or `header_2`.
	 * @return Declaration
	 */
	protected function typography_coverage( string $prefix ): Declaration {
		return ( new Declaration() )
			->partial( [ $prefix . '_font' ], Declaration::DESKTOP, 'small caps and the line color and style are lost' )
			->handled( [ $prefix . '_font_size', $prefix . '_line_height', $prefix . '_letter_spacing', $prefix . '_text_color' ], Declaration::RESPONSIVE );
	}

	/**
	 * Returns block attributes with a text group's shadow added: the kit's
	 * shadow class, and the custom CSS that sets its color and lengths.
	 *
	 * @param Node    $node       Module node.
	 * @param string  $prefix     Text group, such as `header`, or an empty string for the module's text shadow.
	 * @param array   $attributes Block attributes.
	 * @param Presets $presets    Theme presets.
	 * @return array
	 */
	protected function with_text_shadow( Node $node, string $prefix, array $attributes, Presets $presets ): array {
		return self::with_class_and_css( $attributes, TextShadow::attributes( $node, $prefix, $presets ) );
	}

	/**
	 * Declares the text shadow settings of a text group as handled.
	 *
	 * @param string $prefix Text group, such as `header`, or an empty string.
	 * @return Declaration
	 */
	protected function text_shadow_coverage( string $prefix ): Declaration {
		return ( new Declaration() )->handled( TextShadow::settings( $prefix ), Declaration::DESKTOP, 'a theme kit text shadow class' );
	}

	/**
	 * Adds a class name and custom CSS to block attributes, after the ones
	 * the attributes have.
	 *
	 * @param array $attributes Block attributes.
	 * @param array $extra      Attributes with `className` and `style.css`, both optional.
	 * @return array
	 */
	protected static function with_class_and_css( array $attributes, array $extra ): array {
		$class_name = trim( ( $attributes['className'] ?? '' ) . ' ' . ( $extra['className'] ?? '' ) );
		$css        = CustomCss::join( (string) ( $attributes['style']['css'] ?? '' ), (string) ( $extra['style']['css'] ?? '' ) );

		if ( '' !== $class_name ) {
			$attributes['className'] = $class_name;
		}

		if ( '' !== $css ) {
			$attributes['style']        = is_array( $attributes['style'] ?? null ) ? $attributes['style'] : [];
			$attributes['style']['css'] = $css;
		}

		return $attributes;
	}

	/**
	 * Adds a module's custom button styles, set with a prefix such as `button`
	 * or `button_one` (`button_text_size`, `button_bg_color`, …).
	 *
	 * @param Node     $node    Module node.
	 * @param string   $prefix  Attribute prefix.
	 * @param StyleSet $style   Button styles.
	 * @param Presets  $presets Theme presets.
	 * @param bool     $padding Whether to read `<prefix>_custom_padding`. Divi's button module reads its button padding from `custom_padding`.
	 * @return void
	 */
	protected function button_styles( Node $node, string $prefix, StyleSet $style, Presets $presets, bool $padding = true ): void {
		$style->set( [ 'typography', 'fontSize' ], array_map( [ Values::class, 'with_unit' ], Values::responsive( $node, $prefix . '_text_size' ) ) );
		$style->set( [ 'typography', 'letterSpacing' ], array_map( [ Values::class, 'with_unit' ], Values::responsive( $node, $prefix . '_letter_spacing' ) ) );
		$style->set( [ 'color', 'text' ], $presets->responsive( Values::responsive( $node, $prefix . '_text_color' ) ) );
		$style->set( [ 'color', 'background' ], $presets->responsive( Values::responsive( $node, $prefix . '_bg_color' ) ) );
		$style->set( [ 'border', 'width' ], array_map( [ Values::class, 'with_unit' ], Values::responsive( $node, $prefix . '_border_width' ) ) );
		$style->set( [ 'border', 'color' ], $presets->responsive( Values::responsive( $node, $prefix . '_border_color' ) ) );
		$style->set( [ 'border', 'radius' ], array_map( [ Values::class, 'with_unit' ], Values::responsive( $node, $prefix . '_border_radius' ) ) );

		$style->set_hover( [ 'color', 'text' ], $presets->color( Values::button_hover( $node, $prefix . '_text_color' ) ) );
		$style->set_hover( [ 'color', 'background' ], $presets->color( Values::button_hover( $node, $prefix . '_bg_color' ) ) );
		$style->set_hover( [ 'border', 'color' ], $presets->color( Values::button_hover( $node, $prefix . '_border_color' ) ) );

		foreach ( self::BUTTON_HOVER_LENGTHS as $suffix => $path ) {
			$style->set_hover( $path, Values::with_unit( Values::button_hover( $node, $prefix . $suffix ) ) );
		}

		$font = Values::font( $node->attr( $prefix . '_font' ) );

		if ( isset( $font['family'] ) ) {
			$style->set_value( [ 'typography', 'fontFamily' ], $presets->font_family( $font['family'] ) );
		}

		if ( isset( $font['weight'] ) ) {
			$style->set_value( [ 'typography', 'fontWeight' ], $font['weight'] );
		}

		if ( ! empty( $font['italic'] ) ) {
			$style->set_value( [ 'typography', 'fontStyle' ], 'italic' );
		}

		if ( ! empty( $font['uppercase'] ) ) {
			$style->set_value( [ 'typography', 'textTransform' ], 'uppercase' );
		}

		if ( ! empty( $font['underline'] ) ) {
			$style->set_value( [ 'typography', 'textDecoration' ], 'underline' );
		} elseif ( ! empty( $font['strikethrough'] ) ) {
			$style->set_value( [ 'typography', 'textDecoration' ], 'line-through' );
		}

		if ( $padding ) {
			$this->spacing( $node, $prefix . '_custom_padding', [ 'spacing', 'padding' ], $style );
		}
	}

	/**
	 * Sets the text color of a button that has its own background and no text
	 * color, in a module with the light background layout.
	 *
	 * Divi gives this text the customizer's button text color. Without it,
	 * the text has the accent color, and the text of a Button module has the
	 * link color. The theme's own text color can match the background of
	 * the module's button.
	 *
	 * @param Node     $node    Module node.
	 * @param string   $prefix  Attribute prefix, such as `button`.
	 * @param StyleSet $style   Button styles.
	 * @param Presets  $presets Theme presets.
	 * @return void
	 */
	protected function light_button_text( Node $node, string $prefix, StyleSet $style, Presets $presets ): void {
		if ( '' === $node->attr( $prefix . '_bg_color' ) || '' !== $node->attr( $prefix . '_text_color' ) ) {
			return;
		}

		$accent = self::color_option( 'accent_color', self::DEFAULT_LINK_COLOR );
		$color  = 'et_pb_button' === $node->tag ? self::color_option( 'link_color', $accent ) : $accent;

		$style->set_value( [ 'color', 'text' ], $presets->color( self::color_option( 'all_buttons_text_color', $color ) ) );
	}

	/**
	 * Sets the side padding of a button whose icon always shows, on each side
	 * without a padding of its own. The text keeps its place without the icon.
	 *
	 * @param Node     $node   Module node.
	 * @param string   $prefix Attribute prefix, such as `button`.
	 * @param StyleSet $style  Button styles, with the module's own padding.
	 * @return void
	 */
	protected function icon_padding( Node $node, string $prefix, StyleSet $style ): void {
		if ( 'off' !== $node->attr( $prefix . '_on_hover' ) || 'off' === $node->attr( $prefix . '_use_icon' ) ) {
			return;
		}

		$own     = $style->to_style()['spacing']['padding'] ?? [];
		$is_left = 'left' === $node->attr( $prefix . '_icon_placement' );
		$padding = array_combine( $is_left ? [ 'left', 'right' ] : [ 'right', 'left' ], self::ICON_PADDING );

		foreach ( $padding as $side => $value ) {
			if ( '' === ( $own[ $side ] ?? '' ) ) {
				$style->set_value( [ 'spacing', 'padding', $side ], $value );
			}
		}
	}

	/**
	 * Declares the settings `button_styles()` reads, and the setting that
	 * turns them on.
	 *
	 * @param string $prefix Attribute prefix, such as `button`.
	 * @return Declaration
	 */
	protected function button_styles_coverage( string $prefix ): Declaration {
		$suffixes = [ '_text_size', '_letter_spacing', '_text_color', '_bg_color', '_border_width', '_border_color', '_border_radius', '_custom_padding' ];
		$hovered  = array_map( fn( string $suffix ) => $prefix . $suffix, [ '_text_color', '_bg_color', '_border_color', ...array_keys( self::BUTTON_HOVER_LENGTHS ) ] );

		return ( new Declaration() )
			->handled( [ 'custom_' . $prefix ] )
			->handled( array_map( fn( string $suffix ) => $prefix . $suffix, $suffixes ), Declaration::RESPONSIVE )
			->handled( $hovered, [ 'hover' ] )
			->handled( array_map( fn( string $family ) => $family . '_hover', $hovered ), Declaration::DESKTOP, 'the hover value of content saved before Divi 3.16' )
			->noted( array_map( fn( string $suffix ) => $prefix . $suffix, self::BUTTON_ICON_SUFFIXES ), 'button icon' )
			->merge( $this->text_shadow_coverage( $prefix ) )
			->partial( [ $prefix . '_font' ], Declaration::DESKTOP, 'small caps and the line color and style are lost' );
	}

	/**
	 * Adds a note to the report when a module with custom button styles sets
	 * Divi's button icon.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $prefix    Attribute prefix, such as `button`.
	 * @param Converter $converter Converter, for the report.
	 * @return void
	 */
	protected function note_button_icon( Node $node, string $prefix, Converter $converter ): void {
		if ( ! $node->is_on( 'custom_' . $prefix ) ) {
			return;
		}

		// Divi's defaults: the icon on, Divi's arrow, the text color, on the right, on hover only.
		$sets_icon = 'off' === $node->attr( $prefix . '_use_icon' )
			|| '' !== $node->attr( $prefix . '_icon' )
			|| '' !== $node->attr( $prefix . '_icon_color' )
			|| 'left' === $node->attr( $prefix . '_icon_placement' )
			|| 'off' === $node->attr( $prefix . '_on_hover' );

		if ( $sets_icon ) {
			$converter->note( $node->tag, 'not converted: button icon' );
		}
	}

	/**
	 * Returns a Buttons block with one Button, or an empty list without text.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $prefix    Attribute prefix, such as `button`.
	 * @param string    $text      Button text.
	 * @param string    $url       Button link.
	 * @param Converter $converter Converter.
	 * @param string    $justify   Default alignment: `left`, `center` or `right`.
	 * @return array[]
	 */
	protected function button_block( Node $node, string $prefix, string $text, string $url, Converter $converter, string $justify = 'left' ): array {
		if ( '' === $text ) {
			return [];
		}

		$button = $this->with_new_tab( $node, $this->button_attributes( $node, $prefix, $text, $url, $converter ) );

		$alignment = Values::responsive( $node, $prefix . '_alignment' );
		$layout    = [
			'type'           => 'flex',
			'justifyContent' => in_array( $alignment['desktop'], [ 'left', 'center', 'right' ], true ) ? $alignment['desktop'] : $justify,
		];

		$wrapper_style = [];

		foreach ( [
			'tablet' => '@tablet',
			'phone'  => '@mobile',
		] as $viewport => $state ) {
			$value = $alignment[ $viewport ];

			if ( in_array( $value, [ 'left', 'center', 'right' ], true ) && $value !== $layout['justifyContent'] ) {
				$wrapper_style[ $state ]['layout']['justifyContent'] = $value;
			}
		}

		return [
			Spec::block(
				'core/buttons',
				[
					'layout' => $layout,
					'style'  => $wrapper_style,
				],
				[ Spec::block( 'core/button', $button ) ]
			),
		];
	}

	/**
	 * Returns the attributes of a Button block: its text, its link and, when
	 * the module turns on the custom styles of the button, those styles.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $prefix    Attribute prefix, such as `button`.
	 * @param string    $text      Button text.
	 * @param string    $url       Button link.
	 * @param Converter $converter Converter.
	 * @return array
	 */
	protected function button_attributes( Node $node, string $prefix, string $text, string $url, Converter $converter ): array {
		$style   = new StyleSet();
		$is_dark = 'dark' === $node->attr( 'background_layout', self::BUTTON_LAYOUT_DEFAULTS[ $node->tag ] ?? 'light' );

		if ( $node->is_on( 'custom_' . $prefix ) ) {
			$this->button_styles( $node, $prefix, $style, $converter->presets );
			$this->icon_padding( $node, $prefix, $style );

			if ( ! $is_dark ) {
				$this->light_button_text( $node, $prefix, $style, $converter->presets );
			}
		}

		$this->note_button_icon( $node, $prefix, $converter );

		$attributes = [
			'text'  => esc_html( $text ),
			'url'   => self::url( $url ),
			'style' => $style->to_style(),
		];

		// On a dark background, Divi gives the module's button the module's white text and a lighter hover background.
		if ( $is_dark ) {
			$attributes['className'] = self::DARK_LAYOUT_CLASS;
		}

		return $this->with_text_shadow( $node, $prefix, self::with_percent_padding( $attributes ), $converter->presets );
	}

	/**
	 * Returns the attributes of a Button block with the class that the theme
	 * kit needs to size a percentage in the button's padding, when the
	 * padding has one at any viewport.
	 *
	 * @param array $attributes Button attributes.
	 * @return array
	 */
	protected static function with_percent_padding( array $attributes ): array {
		$style = $attributes['style'] ?? [];

		foreach ( [ $style, $style['@tablet'] ?? [], $style['@mobile'] ?? [] ] as $state ) {
			if ( str_contains( implode( ' ', (array) ( $state['spacing']['padding'] ?? [] ) ), '%' ) ) {
				return self::with_class_and_css( $attributes, [ 'className' => self::PERCENT_PADDING_CLASS ] );
			}
		}

		return $attributes;
	}

	/**
	 * Declares the settings `button_block()` reads, besides the button's text
	 * and link.
	 *
	 * @param string $prefix Attribute prefix, such as `button`.
	 * @return Declaration
	 */
	protected function button_block_coverage( string $prefix ): Declaration {
		return $this->button_styles_coverage( $prefix )
			->handled( [ $prefix . '_alignment' ], Declaration::RESPONSIVE )
			->merge( $this->new_tab_coverage() );
	}

	/**
	 * Wraps specs in a constrained Group when the module has a width, a maximum
	 * width or an alignment, so they keep the module's size and position.
	 *
	 * @param Node     $node  Module node.
	 * @param array[]  $specs Specs to wrap.
	 * @param StyleSet $style Module styles for the wrapper.
	 * @param array    $attributes Extra wrapper attributes.
	 * @return array[]
	 */
	protected function wrap( Node $node, array $specs, StyleSet $style, array $attributes = [] ): array {
		$layout = $this->sized_layout( $node );

		if ( [] === $layout && $style->is_empty() && [] === $attributes ) {
			return $specs;
		}

		$style_attribute = $style->to_style();

		foreach ( $layout['viewports'] ?? [] as $state => $viewport_layout ) {
			$style_attribute[ $state ]['layout'] = $viewport_layout;
		}

		// The extra attributes can carry a style too, such as the custom CSS of a text shadow.
		$extra_style = is_array( $attributes['style'] ?? null ) ? $attributes['style'] : [];
		$css         = CustomCss::join( (string) ( $extra_style['css'] ?? '' ), (string) ( $style_attribute['css'] ?? '' ) );

		$style_attribute = array_replace_recursive( $extra_style, $style_attribute );

		if ( '' !== $css ) {
			$style_attribute['css'] = $css;
		}

		return [
			Spec::block(
				'core/group',
				array_merge(
					$attributes,
					[
						'layout' => $layout['base'] ?? [ 'type' => 'default' ],
						'style'  => $style_attribute,
					]
				),
				$specs
			),
		];
	}

	/**
	 * Returns a constrained layout for a module's width and alignment.
	 *
	 * A row has Divi's default width and maximum width in its CSS. With
	 * `$defaults`, a viewport that sets only one of the two keeps the
	 * default of the other, so the size is the smaller of both. A maximum
	 * width of `none` removes the default maximum. A centred row with the
	 * default size at every width has no size of its own.
	 *
	 * @param Node                  $node            Module node.
	 * @param bool                  $inherit_desktop Whether a missing desktop width keeps the theme's content size. When false, a missing desktop width is the full width.
	 * @param array<string, string> $defaults        Default `width` and `max_width`, or an empty list.
	 * @return array{base?: array, viewports?: array<string, array>}
	 */
	protected function sized_layout( Node $node, bool $inherit_desktop = false, array $defaults = [] ): array {
		$alignment = Values::responsive( $node, 'module_alignment' );
		$lengths   = [
			'desktop' => [],
			'tablet'  => [],
			'phone'   => [],
		];
		$defaulted = $lengths;
		$uncapped  = [];

		/*
		 * Divi prints a width without responsive values for every viewport.
		 * With responsive values, it prints the desktop width from 981px up
		 * only, so an empty tablet or phone width is Divi's default width.
		 */
		foreach ( [ 'width', 'max_width' ] as $name ) {
			$values        = Values::responsive( $node, $name );
			$is_responsive = Values::is_responsive( $node, $name );

			foreach ( array_keys( $lengths ) as $viewport ) {
				$length = 'desktop' === $viewport || $is_responsive ? $values[ $viewport ] : $values['desktop'];

				if ( 'max_width' === $name && 'none' === $length && isset( $defaults[ $name ] ) ) {
					$uncapped[ $viewport ] = true;
				} elseif ( Values::is_length( $length ) && 'auto' !== $length ) {
					$lengths[ $viewport ][]   = $length;
					$defaulted[ $viewport ][] = $length;
				} elseif ( '' === $length && isset( $defaults[ $name ] ) ) {
					$defaulted[ $viewport ][] = $defaults[ $name ];
				}
			}
		}

		// The defaults apply only where the module sets a size.
		foreach ( $lengths as $viewport => $found ) {
			if ( [] !== $found || isset( $uncapped[ $viewport ] ) ) {
				$lengths[ $viewport ] = $defaulted[ $viewport ];
			}
		}

		$size  = array_map( fn( array $found ) => self::smallest_length( $found ), $lengths );
		$sizes = implode( '', $size );

		$is_default = [] !== $defaults
			&& [] === array_diff( $size, [ '', self::smallest_length( array_values( $defaults ) ) ] )
			&& [] === array_diff( $alignment, [ '', 'center' ] );

		if ( '' === $sizes || $is_default ) {
			return [];
		}

		$justify = [
			'left'   => 'left',
			'center' => 'center',
			'right'  => 'right',
		];

		$base = [
			'type'           => 'constrained',
			'contentSize'    => '' !== $size['desktop'] ? $size['desktop'] : ( $inherit_desktop ? '' : '100%' ),
			'justifyContent' => $justify[ $alignment['desktop'] ] ?? ( $inherit_desktop ? 'center' : 'left' ),
		];

		if ( '' === $base['contentSize'] ) {
			unset( $base['contentSize'] );
		}

		$viewports = [];

		$default_size = $inherit_desktop ? self::THEME_CONTENT_SIZE : '100%';

		foreach ( [
			'tablet' => '@tablet',
			'phone'  => '@mobile',
		] as $viewport => $state ) {
			$viewport_layout = [];
			$viewport_size   = '' !== $size[ $viewport ] ? $size[ $viewport ] : $default_size;

			if ( $viewport_size !== ( $base['contentSize'] ?? self::THEME_CONTENT_SIZE ) ) {
				$viewport_layout['contentSize'] = $viewport_size;
			}

			if ( isset( $justify[ $alignment[ $viewport ] ] ) && $justify[ $alignment[ $viewport ] ] !== $base['justifyContent'] ) {
				$viewport_layout['justifyContent'] = $justify[ $alignment[ $viewport ] ];
			}

			if ( [] !== $viewport_layout ) {
				$viewports[ $state ] = $viewport_layout;
			}
		}

		return [
			'base'      => $base,
			'viewports' => $viewports,
		];
	}

	/**
	 * Declares the settings `sized_layout()` reads, which `wrap()` uses too.
	 *
	 * @return Declaration
	 */
	protected function sized_layout_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'width', 'max_width', 'module_alignment' ], Declaration::RESPONSIVE );
	}

	/**
	 * Returns the smaller of up to two CSS lengths. Lengths with the same
	 * unit are compared; others become a CSS `min()` call.
	 *
	 * @param string[] $lengths Lengths, none to two.
	 * @return string
	 */
	protected static function smallest_length( array $lengths ): string {
		if ( [] === $lengths ) {
			return '';
		}

		$count = count( $lengths );

		if ( 1 === $count ) {
			return $lengths[0];
		}

		[ $first, $second ] = $lengths;

		$pattern      = '/^(-?\d*\.?\d+)(px|em|rem|%|vw|vh|vmin|vmax)?$/';
		$first_found  = preg_match( $pattern, $first, $first_parts );
		$second_found = preg_match( $pattern, $second, $second_parts );

		if ( 1 === $first_found && 1 === $second_found && ( $first_parts[2] ?? '' ) === ( $second_parts[2] ?? '' ) ) {
			return (float) $first_parts[1] <= (float) $second_parts[1] ? $first : $second;
		}

		return 'min(' . $first . ', ' . $second . ')';
	}

	/**
	 * Adds a module's custom CSS to its block's custom CSS (`style.css`).
	 *
	 * Divi applies `custom_css_main_element` to the module, and
	 * `custom_css_before` and `custom_css_after` to its `::before` and
	 * `::after`. Divi's editor writes a line break as `||`.
	 *
	 * @param Node     $node  Module node.
	 * @param StyleSet $style Style set to fill.
	 * @return void
	 */
	protected function custom_css( Node $node, StyleSet $style ): void {
		$style->set_value( [ 'css' ], self::custom_css_text( $node ) );
	}

	/**
	 * Returns a module's custom CSS for its block's `style.css`: the
	 * `custom_css_main_element` declarations, then `custom_css_before` and
	 * `custom_css_after` as `&::before` and `&::after` rules. Divi's editor
	 * writes a line break as `||`.
	 *
	 * @param Node $node Module node.
	 * @return string
	 */
	public static function custom_css_text( Node $node ): string {
		$parts = [];

		foreach ( self::CUSTOM_CSS_SLOTS as $name => $format ) {
			$css = trim( str_replace( '||', "\n", $node->attr( $name ) ) );

			if ( '' !== $css ) {
				$parts[] = sprintf( $format, $css );
			}
		}

		return CustomCss::join( ...$parts );
	}

	/**
	 * Declares the settings `custom_css()` reads.
	 *
	 * @return Declaration
	 */
	protected function custom_css_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'custom_css_main_element', 'custom_css_before', 'custom_css_after' ] );
	}

	/**
	 * Adds a note to the report when a Divi setting of a module has a value
	 * and no conversion. An empty value and `off` are Divi's defaults.
	 *
	 * @param Node      $node       Module node.
	 * @param Converter $converter  Converter, for the report.
	 * @param string    $message    What is not converted, such as `icon font`.
	 * @param string[]  $attributes Divi settings that hold the data.
	 * @return void
	 */
	protected function note_unconverted( Node $node, Converter $converter, string $message, array $attributes ): void {
		foreach ( $attributes as $attribute ) {
			$value = $node->attr( $attribute );

			if ( '' !== $value && 'off' !== $value ) {
				$converter->note( $node->tag, 'not converted: ' . $message );
				return;
			}
		}
	}

	/**
	 * Returns an alignment attribute per viewport. Divi's `justified`
	 * becomes `left`, which the blocks' text alignment supports.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $attribute Attribute name, such as `text_orientation`.
	 * @param Converter $converter Converter, for the report.
	 * @return array{desktop: string, tablet: string, phone: string}
	 */
	protected function alignment( Node $node, string $attribute, Converter $converter ): array {
		$values = Values::responsive( $node, $attribute );

		foreach ( $values as $viewport => $value ) {
			if ( 'justified' === $value ) {
				$values[ $viewport ] = 'left';
				$converter->note( $node->tag, 'justified text set to left' );
			}
		}

		return $values;
	}

	/**
	 * Returns the desktop value of a text alignment setting, or the fallback
	 * when the setting is empty. Divi's `justified` becomes `left`, as in
	 * `alignment()`.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $attribute Attribute name, such as `header_text_align`.
	 * @param string    $fallback  Alignment when the setting is empty.
	 * @param Converter $converter Converter, for the report.
	 * @return string
	 */
	protected function text_align( Node $node, string $attribute, string $fallback, Converter $converter ): string {
		$value = $this->alignment( $node, $attribute, $converter )['desktop'];

		return '' !== $value ? $value : $fallback;
	}

	/**
	 * Declares an alignment setting that `alignment()` reads.
	 *
	 * @param string   $attribute Attribute name, such as `text_orientation`.
	 * @param string[] $variants  Variants the rule uses.
	 * @return Declaration
	 */
	protected function alignment_coverage( string $attribute, array $variants = Declaration::DESKTOP ): Declaration {
		return ( new Declaration() )->partial( [ $attribute ], $variants, 'justified becomes left' );
	}

	/**
	 * Sets light text on a style set for Divi's dark background layout, unless
	 * the style set has a text color. Returns the theme kit classes of the
	 * layout, which color the module's headings as Divi does: white on a dark
	 * layout, also when the module has a text color.
	 *
	 * @param Node     $node     Module node.
	 * @param StyleSet $style    Style set to fill.
	 * @param Presets  $presets  Theme presets.
	 * @param string   $fallback Layout when the module sets none: `light` or `dark`.
	 * @return string Space-separated class names, or an empty string.
	 */
	protected function background_layout( Node $node, StyleSet $style, Presets $presets, string $fallback = 'light' ): string {
		$layouts = Values::responsive( $node, 'background_layout' );
		$layouts = [
			'desktop' => '' !== $layouts['desktop'] ? $layouts['desktop'] : $fallback,
			'tablet'  => $layouts['tablet'],
			'phone'   => $layouts['phone'],
		];

		if ( ! isset( $style->to_style()['color']['text'] ) ) {
			$colors = array_map( fn( string $layout ) => 'dark' === $layout ? $presets->color( self::DARK_LAYOUT_TEXT ) : '', $layouts );
			$style->set( [ 'color', 'text' ], $colors );
		}

		return self::background_layout_classes( $layouts );
	}

	/**
	 * Returns the theme kit classes of a background layout per viewport:
	 * `has-divi-dark-layout` on desktops, and `has-divi-<layout>-layout-tablet`
	 * or `-mobile` where a tablet or phone layout differs from the next
	 * larger viewport.
	 *
	 * @param array<string, string> $layouts Layouts keyed by `desktop`, `tablet` and `phone`: `light`, `dark` or an empty string.
	 * @return string
	 */
	protected static function background_layout_classes( array $layouts ): string {
		$classes = 'dark' === $layouts['desktop'] ? [ self::DARK_LAYOUT_CLASS ] : [];
		$current = $layouts['desktop'];

		$suffixes = [
			'tablet' => 'tablet',
			'phone'  => 'mobile',
		];

		foreach ( $suffixes as $viewport => $suffix ) {
			$layout = $layouts[ $viewport ] ?? '';

			if ( in_array( $layout, [ 'light', 'dark' ], true ) && $layout !== $current ) {
				$classes[] = 'has-divi-' . $layout . '-layout-' . $suffix;
				$current   = $layout;
			}
		}

		return implode( ' ', $classes );
	}

	/**
	 * Declares the setting `background_layout()` reads.
	 *
	 * @return Declaration
	 */
	protected function background_layout_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'background_layout' ], Declaration::RESPONSIVE, 'dark sets white text when no text color is set' );
	}

	/**
	 * Returns a module's content per viewport, one entry per distinct text.
	 *
	 * Divi keeps tablet and phone content in `content_tablet` and
	 * `content_phone` when `content_last_edited` starts with `on`. A missing
	 * tablet value takes the desktop content, and a missing phone value takes
	 * the tablet value. Divi hides the content on a viewport whose value is
	 * empty.
	 *
	 * @param Node $node Module node.
	 * @return array<int, array{content: string, hidden: string[]}> Each non-empty content, with the block visibility viewports where it is hidden.
	 */
	protected function viewport_contents( Node $node ): array {
		$desktop = trim( $node->content );

		if ( ! str_starts_with( $node->attr( 'content_last_edited' ), 'on' ) ) {
			return '' === $desktop ? [] : [
				[
					'content' => $desktop,
					'hidden'  => [],
				],
			];
		}

		$tablet = array_key_exists( 'content_tablet', $node->attrs ) ? trim( (string) $node->attrs['content_tablet'] ) : $desktop;
		$phone  = array_key_exists( 'content_phone', $node->attrs ) ? trim( (string) $node->attrs['content_phone'] ) : $tablet;

		$by_viewport = [
			'desktop' => $desktop,
			'tablet'  => $tablet,
			'mobile'  => $phone,
		];

		$variants = [];

		foreach ( array_unique( array_filter( $by_viewport, fn( string $content ) => '' !== $content ) ) as $content ) {
			$variants[] = [
				'content' => $content,
				'hidden'  => array_keys( array_filter( $by_viewport, fn( string $other ) => $other !== $content ) ),
			];
		}

		return $variants;
	}

	/**
	 * Declares the content per viewport that `viewport_contents()` reads.
	 *
	 * @return Declaration
	 */
	protected function viewport_contents_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'content' ], [ 'tablet', 'phone' ] );
	}

	/**
	 * Declares the module's text, between its opening and closing tags, as
	 * converted. The coverage report reads it to tell whether a shortcode in
	 * the text stays.
	 *
	 * @return Declaration
	 */
	protected function body_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'content' ] );
	}

	/**
	 * Builds the blocks of each content variant. When the content differs per
	 * viewport, each variant sits in a Group that is hidden where the variant
	 * does not apply.
	 *
	 * @param array<int, array{content: string, hidden: string[]}> $variants   Content variants from `viewport_contents()`.
	 * @param callable                                             $build      Returns the block specs for one content.
	 * @param string                                               $class_name Class name for the variant Groups.
	 * @return array[]
	 */
	protected function variant_blocks( array $variants, callable $build, string $class_name = '' ): array {
		$variant_count = count( $variants );

		if ( 1 === $variant_count && [] === $variants[0]['hidden'] ) {
			return $build( $variants[0]['content'] );
		}

		$specs = [];

		foreach ( $variants as $variant ) {
			$attributes = [
				'layout'   => [ 'type' => 'default' ],
				'metadata' => [ 'blockVisibility' => [ 'viewport' => array_fill_keys( $variant['hidden'], false ) ] ],
			];

			if ( '' !== $class_name ) {
				$attributes['className'] = $class_name;
			}

			$specs[] = Spec::block( 'core/group', $attributes, $build( $variant['content'] ) );
		}

		return $specs;
	}

	/**
	 * Converts a Divi line height in `em` to a unitless value.
	 *
	 * @param string $value Line height, such as `1.6em`.
	 * @return string
	 */
	protected static function line_height( string $value ): string {
		return str_ends_with( $value, 'em' ) && ! str_ends_with( $value, 'rem' ) ? substr( $value, 0, -2 ) : $value;
	}

	/**
	 * Sanitizes a Divi link for the database, and keeps a relative path
	 * relative.
	 *
	 * Divi writes a path such as `contact/` in the link as it is.
	 * `esc_url_raw()` adds `http://` to a path that does not start with `/`,
	 * `#` or `?`. The path is sanitized with a leading slash, which is then
	 * removed. Core does not check the protocol of a value that starts with a
	 * slash, so the path is checked again. A link with a protocol that is not
	 * allowed gives an empty string.
	 *
	 * @param string $url Divi link.
	 * @return string
	 */
	protected static function url( string $url ): string {
		$url        = trim( $url );
		$has_scheme = 1 === preg_match( '/^[a-z][a-z0-9+.-]*:/i', $url );

		if ( '' === $url || $has_scheme || in_array( $url[0], [ '/', '#', '?' ], true ) ) {
			return esc_url_raw( $url );
		}

		$path  = substr( esc_url_raw( '/' . $url ), 1 );
		$parts = preg_split( '/:|&#0*58;?|&#x0*3a;?|&colon;/i', $path, 2 );

		// A colon after a `/`, `?` or `#` is part of the path. A `#` in an HTML entity does not count.
		$may_have_protocol = isset( $parts[1] ) && false === strpbrk( (string) preg_replace( '/&#x?[0-9a-f]+;?/i', '', $parts[0] ), '/?#' );

		return $may_have_protocol && wp_kses_bad_protocol( $path, wp_allowed_protocols() ) !== $path ? '' : $path;
	}

	/**
	 * Sanitizes an image URL that a block writes in a CSS `url()` without
	 * quotes. Characters that end the value or the declaration are
	 * percent-encoded.
	 *
	 * @param string $url Divi image URL.
	 * @return string
	 */
	protected static function css_url( string $url ): string {
		return self::url( str_replace( [ '(', ')', ' ', '"', "'", ';', '\\' ], [ '%28', '%29', '%20', '%22', '%27', '%3B', '%5C' ], trim( $url ) ) );
	}

	/**
	 * Returns the accent color of the Divi theme: the `accent_color` setting
	 * in the `et_divi` option, or Divi's default.
	 *
	 * @return string
	 */
	protected static function accent_color(): string {
		return self::color_option( 'accent_color', self::DEFAULT_ACCENT );
	}

	/**
	 * Returns a color of the `et_divi` option, or the fallback when the
	 * option has no valid color.
	 *
	 * @param string $name     Setting name, such as `link_color`.
	 * @param string $fallback Color without the setting.
	 * @return string
	 */
	private static function color_option( string $name, string $fallback ): string {
		$options = get_option( 'et_divi' );
		$color   = is_array( $options ) ? ( $options[ $name ] ?? '' ) : '';
		$color   = is_string( $color ) ? trim( $color ) : '';
		$valid   = 1 === preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\))$/i', $color );

		return $valid ? $color : $fallback;
	}

	/**
	 * Returns a module's text with automatic paragraphs.
	 *
	 * `wpautop()` turns an empty paragraph at the start into a closing tag.
	 * Divi removes the closing tags after a module's opening tag.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected function paragraphs( string $text ): string {
		$html = wpautop( $text );

		return preg_replace( '#^\s*(?:</p>\s*)+#i', '', $html ) ?? $html;
	}

	/**
	 * Returns the attributes for the blocks of a module's text, with the
	 * module's text alignment on the paragraphs and the headings. The List
	 * block has no text alignment, so the report notes a list that Divi
	 * centers or aligns to the right.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $html      Text of the module.
	 * @param string    $align     Text alignment, or an empty string.
	 * @param Converter $converter Converter, for the report.
	 * @param array     $paragraph Other attributes of the paragraphs.
	 * @return array<string, array>
	 */
	protected function text_block_attributes( Node $node, string $html, string $align, Converter $converter, array $paragraph = [] ): array {
		$aligned = '' !== $align ? [ 'style' => [ 'typography' => [ 'textAlign' => $align ] ] ] : [];

		self::note_list_alignment( $node, $html, $align, $converter );

		return array_filter(
			[
				'core/paragraph' => array_replace_recursive( $aligned, $paragraph ),
				'core/heading'   => $aligned,
			]
		);
	}

	/**
	 * Notes a list in the text of a module that Divi centers or aligns to
	 * the right.
	 *
	 * @param Node      $node      Module node.
	 * @param string    $html      Text of the module.
	 * @param string    $align     Text alignment, or an empty string.
	 * @param Converter $converter Converter, for the report.
	 * @return void
	 */
	protected static function note_list_alignment( Node $node, string $html, string $align, Converter $converter ): void {
		if ( in_array( $align, [ 'center', 'right' ], true ) && 1 === preg_match( '/<(ul|ol)[\s>]/i', $html ) ) {
			$converter->note( $node->tag, 'not converted: list text alignment' );
		}
	}

	/**
	 * Returns the heading level (1 to 6) from a module's level setting such
	 * as `h3`, or the fallback level when the setting is not a valid level.
	 *
	 * @param Node   $node     Module node.
	 * @param string $key      Level setting name.
	 * @param int    $fallback Level to use when the setting is invalid.
	 * @return int
	 */
	protected function heading_level( Node $node, string $key, int $fallback ): int {
		$level = (int) ltrim( $node->attr( $key, 'h' . $fallback ), 'h' );

		return $level >= 1 && $level <= 6 ? $level : $fallback;
	}

	/**
	 * Returns the Social Icons size class nearest a module's icon size: the
	 * default size, or `icon_font_size` in pixels when `use_icon_font_size`
	 * is on.
	 *
	 * @param Node  $node    Module node.
	 * @param float $fallback Divi's icon size, in pixels.
	 * @return string
	 */
	protected static function social_icon_size( Node $node, float $fallback ): string {
		$size = $fallback;

		if ( $node->is_on( 'use_icon_font_size' ) ) {
			$value = Values::with_unit( $node->attr( 'icon_font_size' ) );

			$found = preg_match( '/^(\d*\.?\d+)px$/', $value, $matches );

			if ( 1 === $found ) {
				$size = (float) $matches[1];
			}
		}

		$nearest = '';
		$best    = INF;

		foreach ( self::SOCIAL_ICON_SIZES as $class_name => $pixels ) {
			$distance = abs( $pixels - $size );

			if ( $distance < $best ) {
				$nearest = $class_name;
				$best    = $distance;
			}
		}

		return $nearest;
	}

	/**
	 * Returns the slug of a color preset reference, such as `primary` for
	 * `var:preset|color|primary`, or an empty string for any other value.
	 *
	 * @param string $color Color from `Presets::color()`.
	 * @return string
	 */
	protected static function color_slug( string $color ): string {
		return str_starts_with( $color, Css::PRESET_PREFIX ) ? substr( $color, strlen( Css::PRESET_PREFIX ) ) : '';
	}

	/**
	 * Returns the block attributes with the ID of the media library
	 * attachment for a URL, when the URL belongs to one.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $url        Media URL.
	 * @return array
	 */
	protected function with_attachment_id( array $attributes, string $url ): array {
		$attachment_id = attachment_url_to_postid( $url );

		if ( $attachment_id > 0 ) {
			$attributes['id'] = $attachment_id;
		}

		return $attributes;
	}

	/**
	 * Returns the block attributes with the link set to open in a new tab,
	 * when the module's link opens in a new window.
	 *
	 * @param Node  $node       Module node.
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	protected function with_new_tab( Node $node, array $attributes ): array {
		if ( $node->is_on( 'url_new_window' ) ) {
			$attributes['linkTarget'] = '_blank';
			$attributes['rel']        = 'noopener';
		}

		return $attributes;
	}

	/**
	 * Declares the setting `with_new_tab()` reads.
	 *
	 * @return Declaration
	 */
	protected function new_tab_coverage(): Declaration {
		return ( new Declaration() )->handled( [ 'url_new_window' ] );
	}

	/**
	 * Returns the attributes of a group block that wraps a module's content:
	 * the common attributes, the default layout and the style.
	 *
	 * @param Node     $node       Module node.
	 * @param StyleSet $style      Style of the group.
	 * @param string   $class_name Extra class name for the block.
	 * @return array
	 */
	protected function group_attributes( Node $node, StyleSet $style, string $class_name = '' ): array {
		return array_merge(
			$this->common_attributes( $node, $class_name ),
			[
				'layout' => [ 'type' => 'default' ],
				'style'  => $style->to_style(),
			]
		);
	}

	/**
	 * Returns a heading block.
	 *
	 * @param string   $content Heading HTML content.
	 * @param int      $level   Heading level.
	 * @param StyleSet $style   Style of the heading.
	 * @return array
	 */
	protected function heading_block( string $content, int $level, StyleSet $style ): array {
		return Spec::block(
			'core/heading',
			[
				'level'   => $level,
				'content' => $content,
				'style'   => $style->to_style(),
			]
		);
	}

	/**
	 * Returns a copy of the rule whose coverage follows the target that the
	 * registry picks for a kind, as `convert()` does, or null when the
	 * registry has no target of the type.
	 *
	 * @param Targets $targets Target registry.
	 * @param string  $kind    Kind, such as `carousel`.
	 * @param string  $type    Interface the target implements, such as `CarouselTarget::class`.
	 * @return static|null
	 */
	protected function with_target( Targets $targets, string $kind, string $type ): ?static {
		$resolved = $targets->resolve( $kind );

		if ( null === $resolved || ! $resolved[1] instanceof $type ) {
			return null;
		}

		$rule              = clone $this;
		$rule->target_name = $resolved[0];
		$rule->target      = $resolved[1];

		return $rule;
	}

	/**
	 * Returns the note of a setting that the rule's target drops.
	 *
	 * @return string
	 */
	protected function target_drops(): string {
		return sprintf( 'the %s target drops it', $this->target_name );
	}

	/**
	 * Adds background color and image settings to a style set.
	 *
	 * @param Node           $node    Module node.
	 * @param StyleSet       $style   Style set to fill.
	 * @param Presets        $presets Theme presets.
	 * @param Converter|null $converter Converter, for the report.
	 * @return void
	 */
	protected function background( Node $node, StyleSet $style, Presets $presets, ?Converter $converter = null ): void {
		if ( $converter instanceof Converter ) {
			$this->note_unconverted( $node, $converter, 'background gradient', [ 'use_background_color_gradient' ] );
		}

		$enable_color = $node->attr( 'background_enable_color', 'on' );

		if ( 'off' !== $enable_color ) {
			$style->set( [ 'color', 'background' ], $presets->responsive( Values::responsive( $node, 'background_color', 'background' ) ) );
			$style->set_hover( [ 'color', 'background' ], $presets->color( Values::hover( $node, 'background_color' ) ) );
		}

		$images   = Values::responsive( $node, 'background_image', 'background' );
		$enabled  = Values::responsive( $node, 'background_enable_image', 'background' );
		$sizes    = Values::responsive( $node, 'background_size', 'background' );
		$places   = Values::responsive( $node, 'background_position', 'background' );
		$repeats  = Values::responsive( $node, 'background_repeat', 'background' );
		$parallax = $node->is_on( 'parallax' );
		$values   = [];

		foreach ( [ 'desktop', 'tablet', 'phone' ] as $viewport ) {
			$image = '' !== $images[ $viewport ] ? $images[ $viewport ] : ( 'phone' === $viewport && '' !== $images['tablet'] ? $images['tablet'] : $images['desktop'] );
			$on    = '' !== $enabled[ $viewport ] ? $enabled[ $viewport ] : $enabled['desktop'];

			if ( '' === $image || 'off' === $on ) {
				continue;
			}

			$background_image = [
				'url'    => $image,
				'source' => 'file',
				'title'  => '',
			];

			$background_image = $this->with_attachment_id( $background_image, $image );

			$size = '' !== $sizes[ $viewport ] ? $sizes[ $viewport ] : $node->attr( 'background_size', 'cover' );

			$values['backgroundImage'][ $viewport ]    = $background_image;
			$values['backgroundSize'][ $viewport ]     = 'initial' === $size ? 'auto' : $size;
			$values['backgroundPosition'][ $viewport ] = Values::position( '' !== $places[ $viewport ] ? $places[ $viewport ] : $node->attr( 'background_position', 'center' ) );
			$values['backgroundRepeat'][ $viewport ]   = '' !== $repeats[ $viewport ] ? $repeats[ $viewport ] : $node->attr( 'background_repeat', 'no-repeat' );

			// Divi shows a parallax image in its own layer at the top centre, covering the module. Its CSS method fixes
			// the image to the viewport. Its default method moves the image with a script; a fixed image is the nearest style.
			if ( $parallax ) {
				$values['backgroundSize'][ $viewport ]       = 'cover';
				$values['backgroundPosition'][ $viewport ]   = Values::position( 'top_center' );
				$values['backgroundRepeat'][ $viewport ]     = 'no-repeat';
				$values['backgroundAttachment'][ $viewport ] = 'fixed';
			}
		}

		foreach ( $values as $property => $per_viewport ) {
			$style->set( [ 'background', $property ], $per_viewport );
		}
	}

	/**
	 * Adds border width, color, style and radius settings to a style set.
	 *
	 * @param Node           $node    Module node.
	 * @param StyleSet       $style   Style set to fill.
	 * @param Presets        $presets Theme presets.
	 * @param Converter|null $converter Converter, for the report.
	 * @return void
	 */
	private function border( Node $node, StyleSet $style, Presets $presets, ?Converter $converter = null ): void {
		if ( $converter instanceof Converter ) {
			$sides = [];

			foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
				foreach ( [ 'width', 'color', 'style' ] as $property ) {
					$sides[] = sprintf( 'border_%s_%s', $property, $side );
				}
			}

			$this->note_unconverted( $node, $converter, 'border per side', $sides );
		}

		$width = $node->attr( 'border_width_all' );

		if ( '' !== $width ) {
			$style->set_value( [ 'border', 'width' ], $width );
			$style->set_value( [ 'border', 'style' ], $node->attr( 'border_style_all', 'solid' ) );
			$style->set_value( [ 'border', 'color' ], $presets->color( $node->attr( 'border_color_all', '#333333' ) ) );
		}

		// Divi stores `linked|top-left|top-right|bottom-right|bottom-left`.
		$radii  = explode( '|', $node->attr( 'border_radii' ) );
		$values = implode( '', array_slice( $radii, 1, 4 ) );

		$radii_count = count( $radii );

		if ( $radii_count < 5 || '' === $values ) {
			return;
		}

		$corners = [ 'topLeft', 'topRight', 'bottomRight', 'bottomLeft' ];

		foreach ( $corners as $index => $corner ) {
			$radius = trim( $radii[ $index + 1 ] );

			if ( '' !== $radius ) {
				$style->set_value( [ 'border', 'radius', $corner ], $radius );
			}
		}
	}

	/**
	 * Returns the viewports a module is hidden on, from `disabled_on`
	 * (`phone|tablet|desktop`).
	 *
	 * @param Node $node Module node.
	 * @return string[]
	 */
	private function hidden_viewports( Node $node ): array {
		$flags  = explode( '|', $node->attr( 'disabled_on' ) );
		$hidden = [];

		foreach ( self::VISIBILITY_VIEWPORTS as $index => $viewport ) {
			if ( 'on' === ( $flags[ $index ] ?? '' ) ) {
				$hidden[] = $viewport;
			}
		}

		return $hidden;
	}
}
