<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\ModuleCustomizer;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;
use S3S\WP\DiviMigration\Targets\CarouselData;
use S3S\WP\DiviMigration\Targets\CarouselTarget;
use S3S\WP\DiviMigration\Targets\CoreCover;
use S3S\WP\DiviMigration\Targets\Slide;
use S3S\WP\DiviMigration\Targets\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a slider module, or a full-width slider module, and hands it to the
 * carousel target.
 *
 * Each slide's background, title, text, button and image become a slide's
 * blocks; the target decides which carousel block holds them.
 */
class Slider extends Module implements Covered, Targeted {

	/**
	 * Default time between slides, in milliseconds, when autoplay is on.
	 */
	const DEFAULT_INTERVAL = 7000;

	/**
	 * Divi's slide text size, as a multiple of the body font size.
	 */
	const TEXT_SCALE = 1.14;

	/**
	 * Divi's slide text color on a light background.
	 */
	const LIGHT_TEXT_COLOR = '#333333';

	/**
	 * Divi's overlay color on a light background.
	 */
	const LIGHT_OVERLAY = 'rgba(255,255,255,0.9)';

	/**
	 * Divi's overlay color on a dark background.
	 */
	const DARK_OVERLAY = 'rgba(0,0,0,0.3)';

	/**
	 * Divi's padding of a slide's text overlay.
	 */
	const TEXT_OVERLAY_PADDING = '30px';

	/**
	 * Divi's corner radius of a slide's text overlay.
	 */
	const TEXT_OVERLAY_RADIUS = '3px';

	/**
	 * Divi's side padding of a slide, as a percentage of the slide width.
	 */
	const SLIDE_SIDE_PADDING = 6;

	/**
	 * Divi's padding of a slide's text box, as percentages of the slide's
	 * content width.
	 */
	const DESCRIPTION_PADDING = [
		'top'    => '16%',
		'right'  => '8%',
		'bottom' => '16%',
		'left'   => '8%',
	];

	/**
	 * Class of a slide's text whose size comes from the theme.
	 */
	const TEXT_CLASS = 'is-divi-slide-body';

	/**
	 * Background settings that a slider passes to its slides, with Divi's
	 * default of each on a slide. A slide has empty defaults for its
	 * background settings, except the ones that keep their default on child
	 * modules. Null stands for the theme's accent color, as Divi reads it
	 * (see `slide_color_default()`).
	 */
	const SLIDE_BACKGROUND_DEFAULTS = [
		'background_color'                           => null,
		'use_background_color_gradient'              => 'off',
		'background_color_gradient_type'             => 'linear',
		'background_color_gradient_direction'        => '180deg',
		'background_color_gradient_direction_radial' => 'center',
		'background_color_gradient_start'            => '#2b87da',
		'background_color_gradient_end'              => '#29c4a9',
		'background_color_gradient_start_position'   => '0%',
		'background_color_gradient_end_position'     => '100%',
		'background_color_gradient_overlays_image'   => 'off',
		'background_enable_image'                    => '',
		'background_image'                           => '',
		'background_size'                            => 'cover',
		'background_position'                        => 'center',
		'background_repeat'                          => 'no-repeat',
		'background_blend'                           => 'normal',
		'parallax'                                   => 'off',
		'parallax_method'                            => 'on',
		'background_enable_video_mp4'                => '',
		'background_enable_video_webm'               => '',
		'background_video_mp4'                       => '',
		'background_video_webm'                      => '',
		'background_video_width'                     => '',
		'background_video_height'                    => '',
	];

	/**
	 * Variants of each background setting that a slider passes to its
	 * slides. The default above applies to the desktop value; the other
	 * variants have an empty default.
	 */
	const SLIDE_BACKGROUND_VARIANTS = [ '', '_tablet', '_phone', '__hover' ];

	/**
	 * Background switches that a slider passes to its slides, with an empty
	 * default on a slide.
	 */
	const SLIDE_BACKGROUND_SWITCHES = [ 'background_last_edited', 'background__hover_enabled' ];

	/**
	 * Column types where Divi stacks a slide image above the text on
	 * desktops and centers the text of a slide with an image.
	 */
	const NARROW_COLUMNS = [ '1_2', '3_5', '3_8', '1_3', '2_5', '1_4', '1_5', '1_6' ];

	/**
	 * Column types where an h2 slide title is 26px and weight 400. A 3_8
	 * column inside a 3_4 column also counts.
	 */
	const MEDIUM_TITLE_COLUMNS = [ '1_2', '3_5' ];

	/**
	 * Column types where an h2 slide title is 22px and weight 400.
	 */
	const SMALL_TITLE_COLUMNS = [ '1_3', '2_5', '1_4', '1_5', '1_6' ];

	/**
	 * Column types where an h2 slide title is 18px from 981px to 1100px.
	 */
	const COMPACT_TITLE_COLUMNS = [ '1_2', '3_5', '1_3', '2_5', '1_4', '1_5', '1_6', '2_3' ];

	/**
	 * Column types where the slide text stays 14px on tablets. A 3_8
	 * column inside a 3_4 column also counts.
	 */
	const TABLET_TEXT_COLUMNS = [ '1_2', '3_5', '1_3', '2_5', '1_4', '1_5', '1_6' ];

	/**
	 * Class of a slide with content. The theme kit animates the text and the
	 * image of these slides.
	 */
	const SLIDE_CLASS = 'is-divi-slide';

	/**
	 * Class of the group that holds the text of a slide with an image.
	 */
	const TEXT_BOX_CLASS = 'is-divi-slide-text';

	/**
	 * Space above a slide button.
	 */
	const BUTTON_MARGIN = '20px';

	/**
	 * Divi's slide text size on tablets, with Divi's default body size.
	 */
	const TABLET_TEXT_SIZE = '13px';

	/**
	 * Divi's default accent color, in the case Divi writes it. Divi compares
	 * a slide's background color with this value when the theme has no
	 * accent color setting.
	 */
	const DIVI_ACCENT = '#7EBEC5';

	/**
	 * Constructor.
	 *
	 * @param Rule $fallback Rule for a slider without a carousel target.
	 */
	public function __construct( private Rule $fallback = new Fallback() ) {}

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$children = array_values( array_filter( $node->children, fn( Node $child ) => 'et_pb_slide' === $child->tag ) );

		if ( [] === $children ) {
			return [];
		}

		$target = $converter->target( 'carousel', $node->tag );

		if ( ! $target instanceof CarouselTarget ) {
			$converter->keep( $node->tag, 'no carousel plugin' );
			return $this->fallback->convert( $node, $converter );
		}

		$slides = array_map( fn( Node $child ) => $this->slide( $child, $node, $converter, $target ), $children );
		$colors = $this->navigation_colors( $children, $node, $converter );

		// The slider's padding applies to each slide.
		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'background', 'height', 'padding' ], $converter );

		$attributes          = $this->common_attributes( $node );
		$attributes['style'] = $style->to_style();

		return $target->build(
			new CarouselData(
				slides: $slides,
				autoplay: $node->is_on( 'auto' ),
				interval: (int) $node->attr( 'auto_speed', (string) self::DEFAULT_INTERVAL ),
				pause_on_hover: ! $node->is_on( 'auto_ignore_hover' ),
				height: Values::responsive( $node, 'min_height' )['desktop'],
				arrows: 'off' !== $node->attr( 'show_arrows', 'on' ),
				dots: 'off' !== $node->attr( 'show_pagination', 'on' ),
				arrow_color: $colors['arrows_custom_color'],
				dot_color: $colors['dot_nav_custom_color'],
				fullwidth: 'et_pb_fullwidth_slider' === $node->tag,
				attributes: $attributes,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$slide = $this->slide_content_coverage()
			->merge( $this->common_coverage(), $this->design_coverage( [ 'margin', 'padding' ] ), $this->new_tab_coverage(), $this->body_coverage() )
			->handled( [ 'heading', 'show_button', 'button_text', 'button_link', 'image', 'image_alt' ] )
			->meta( [ 'admin_title' ], 'the slide name in the builder' )
			->handled( [ 'custom_padding' ], Declaration::RESPONSIVE )
			->noted( [ 'video_url' ], 'slide video' )
			->partial( [ 'arrows_custom_color', 'dot_nav_custom_color' ], Declaration::DESKTOP, 'the first slide\'s color applies to every slide' )
			->handled( [ 'alignment' ] )
			->noted( [ 'use_background_color_gradient', ...self::GRADIENT_SETTINGS ], 'background gradient' )
			->noted( [ 'background_blend' ], 'background blend' )
			->noted( [ 'background_video_mp4', 'background_video_webm' ], 'background video' )
			->noted( [ 'button_bg_use_color_gradient', 'button_bg_color_gradient_*' ], 'button background gradient' );

		$inherited = 'applies to each slide without its own value';

		$slider = $this->slide_content_coverage()
			->merge( $this->common_coverage(), $this->design_coverage( [ 'background', 'height', 'padding' ] ) )
			->handled( [ 'auto', 'auto_speed', 'auto_ignore_hover', 'min_height', 'show_arrows', 'show_pagination', 'arrows_custom_color', 'dot_nav_custom_color', 'show_image_video_mobile' ] )
			->handled( [ 'custom_padding' ], Declaration::RESPONSIVE, 'applies to each slide' )
			->handled( [ 'background_color', 'background_image', 'background_position', 'background_size', 'background_repeat', 'background_enable_image' ], Declaration::RESPONSIVE, $inherited )
			->handled( [ 'background_color' ], [ 'hover' ], $inherited )
			->handled( [ 'parallax' ], Declaration::DESKTOP, $inherited )
			->partial( [ 'parallax_method' ], Declaration::DESKTOP, 'both methods give a fixed background image, on each slide without its own value' )
			->noted( [ 'use_background_color_gradient', ...self::GRADIENT_SETTINGS ], 'background gradient, on each slide without its own value' )
			->noted( [ 'background_blend' ], 'background blend, on each slide without its own value' )
			->noted( [ 'background_video_mp4', 'background_video_webm' ], 'background video, on each slide without its own value' );

		// Cover blocks have no autoplay or navigation, and a cover shows its color only without an image.
		// A cover reads the desktop background only, without parallax.
		if ( $this->target instanceof CoreCover ) {
			$backgrounds = [ 'background_color', 'background_image', 'background_enable_image', 'background_size', 'background_position', 'background_repeat' ];
			$color_note  = sprintf( 'the %s target uses it only on a slide without a background image', $this->target_name );

			$slider->ignored( [ 'auto', 'auto_speed', 'auto_ignore_hover', 'show_arrows', 'show_pagination', 'arrows_custom_color', 'dot_nav_custom_color', 'background_size', 'background_repeat' ], $this->target_drops() )
				->ignored( $backgrounds, $this->target_drops(), [ 'tablet', 'phone', 'hover' ] )
				->handled( [ 'background_image', 'background_position', 'background_enable_image' ], Declaration::DESKTOP, $inherited )
				->partial( [ 'background_color' ], Declaration::DESKTOP, $color_note )
				->noted( [ 'parallax', 'parallax_method' ], 'parallax, on each slide without its own value' );
			$slide->ignored( [ 'background_size', 'background_repeat', 'arrows_custom_color', 'dot_nav_custom_color' ], $this->target_drops() )
				->ignored( $backgrounds, $this->target_drops(), [ 'tablet', 'phone', 'hover' ] )
				->partial( [ 'background_color' ], Declaration::DESKTOP, $color_note )
				->noted( [ 'parallax', 'parallax_method' ], 'parallax' );
		}

		return [
			$tag          => $slider,
			'et_pb_slide' => $slide,
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function for_targets( Targets $targets ): ?Rule {
		return $this->with_target( $targets, 'carousel', CarouselTarget::class );
	}

	/**
	 * Reads one slide.
	 *
	 * Text, overlay and background image settings on the slider apply to
	 * every slide; a slide's own settings win.
	 *
	 * @param Node           $slide     Slide node.
	 * @param Node           $slider    Slider node.
	 * @param Converter      $converter Converter.
	 * @param CarouselTarget $target    Carousel target.
	 * @return Slide
	 */
	private function slide( Node $slide, Node $slider, Converter $converter, CarouselTarget $target ): Slide {
		$merged = self::merged_slide( $slide, $slider );

		$style = new StyleSet();
		$this->design( $merged, $style, $converter->presets, [ 'margin', 'background', 'padding' ], $converter );
		$text_style = $this->padding( $slide, $slider, $style, $converter->settings );

		$this->note_unconverted( $slide, $converter, 'slide video', [ 'video_url' ] );

		$this->note_unconverted( $merged, $converter, 'background gradient', [ 'use_background_color_gradient' ] );
		$this->note_unconverted( $merged, $converter, 'background video', [ 'background_video_mp4', 'background_video_webm' ] );

		// The core-cover target reads the desktop background only, without parallax.
		if ( $target instanceof CoreCover ) {
			$this->note_unconverted( $merged, $converter, 'parallax', [ 'parallax' ] );
		}
		$this->note_unconverted( $merged, $converter, 'button background gradient', [ 'button_bg_use_color_gradient' ] );

		$blend = $merged->attr( 'background_blend', 'normal' );

		if ( 'normal' !== $blend ) {
			$converter->note( $slide->tag, 'not converted: background blend' );
		}

		$blocks = $this->content( $merged, $slider, $converter );

		// The text of a slide with an image sits in a group with the text box padding, before the image.
		if ( ( ! $text_style->is_empty() || ModuleCustomizer::has_theme_size( $slider, 'padding' ) ) && 'core/image' === ( end( $blocks )['name'] ?? '' ) ) {
			$image  = array_pop( $blocks );
			$blocks = [
				Spec::block(
					'core/group',
					[
						'className' => self::TEXT_BOX_CLASS,
						'layout'    => [ 'type' => 'default' ],
						'style'     => $text_style->to_style(),
					],
					$blocks
				),
				$image,
			];
		}

		$style_attribute = $style->to_style();
		$background      = $this->desktop_background( $merged, $converter );

		$background_style = new StyleSet();
		$this->background( $merged, $background_style, $converter->presets );

		if ( $merged->is_on( 'use_bg_overlay' ) ) {
			$overlay = $this->overlay_color( $merged, 'bg_overlay_color', $converter );

			if ( $target instanceof CoreCover && '' !== ( $background['image'] ?? '' ) ) {
				$background['overlay'] = $overlay;
			} else {
				$converter->note( $slide->tag, 'not converted: slide background overlay' );
			}
		}

		// Divi's dark background layout sets light text on the slide, and the theme kit class makes its title white.
		$layout  = $merged->attr( 'background_layout', 'dark' );
		$classes = self::image_classes( $merged, $slider, $converter->column_types(), $converter->settings );

		if ( [] !== $blocks ) {
			$classes = trim( self::SLIDE_CLASS . ' ' . $classes );
		}

		if ( [] !== $blocks && 'dark' === $layout ) {
			$style_attribute['color']['text'] ??= $converter->presets->color( '#ffffff' );
			$classes                            = trim( $classes . ' ' . self::DARK_LAYOUT_CLASS );
		}

		return new Slide(
			blocks: $blocks,
			background: $background,
			style: $style_attribute,
			attributes: $this->common_attributes( $slide, $classes ),
			background_style: $background_style->to_style(),
		);
	}

	/**
	 * Returns the blocks inside a slide: heading, text, button and image.
	 *
	 * @param Node      $slide     Slide node, with the slider's text settings merged in.
	 * @param Node      $slider    Slider node.
	 * @param Converter $converter Converter.
	 * @return array[]
	 */
	private function content( Node $slide, Node $slider, Converter $converter ): array {
		$blocks  = [];
		$columns = $converter->column_types();
		$aligns  = self::text_alignments( $this->alignment( $slide, 'text_orientation', $converter )['desktop'], '' !== $slide->attr( 'image' ), $columns );
		$align   = $aligns['desktop'];

		$align_style = new StyleSet();
		$align_style->set( [ 'typography', 'textAlign' ], $aligns );

		$heading = $slide->attr( 'heading' );

		if ( '' !== $heading ) {
			$heading_style = new StyleSet();
			$this->typography( $slide, 'header', $heading_style, $converter->presets );
			$heading_style->set( [ 'typography', 'textAlign' ], $aligns );

			$title = esc_html( $heading );
			$link  = $slide->attr( 'button_link' );

			// Divi links the title to the button URL, also without a button.
			if ( '' !== $link && '#' !== $link ) {
				$title = sprintf( '<a href="%s">%s</a>', esc_url( $link ), $title );
			}

			$heading_block = $this->heading_block( $title, $this->heading_level( $slide, 'header_level', 2 ), $heading_style );

			$heading_block['attributes']['className'] = self::title_classes( $columns );
			$heading_block['attributes']              = $this->with_text_shadow( $slide, 'header', $heading_block['attributes'], $converter->presets );

			$blocks[] = $heading_block;
		}

		$text = trim( $slide->content );

		if ( '' !== $text ) {
			$apply = array_fill_keys( [ 'core/paragraph', 'core/heading' ], [ 'style' => $align_style->to_style() ] );

			self::note_list_alignment( $slide, $text, $align, $converter );

			$has_theme_size = '' === $slide->attr( 'body_font_size' ) && ModuleCustomizer::has_theme_size( $slider, 'text-size' );

			$text_group = [
				'className' => trim( $converter->settings->class_name( 'text' ) . ( $has_theme_size ? ' ' . self::TEXT_CLASS : '' ) ),
				'layout'    => [ 'type' => 'default' ],
				'style'     => $this->text_style( $slide, $converter, $has_theme_size )->to_style(),
			];

			$blocks[] = Spec::block( 'core/group', $this->with_text_shadow( $slide, 'body', $text_group, $converter->presets ), [ Spec::raw( $this->paragraphs( $text ), $apply ) ] );
		}

		// Divi's text overlay is a box behind the title and the text.
		if ( [] !== $blocks && $slide->is_on( 'use_text_overlay' ) ) {
			$radius = Values::css_length( $slide->attr( 'text_border_radius' ) );
			$blocks = [
				Spec::block(
					'core/group',
					[
						'layout' => [ 'type' => 'default' ],
						'style'  => [
							'color'   => [ 'background' => $this->overlay_color( $slide, 'text_overlay_color', $converter ) ],
							'spacing' => [ 'padding' => array_fill_keys( [ 'top', 'right', 'bottom', 'left' ], self::TEXT_OVERLAY_PADDING ) ],
							'border'  => [ 'radius' => '' !== $radius ? $radius : self::TEXT_OVERLAY_RADIUS ],
						],
					],
					$blocks
				),
			];
		}

		$show_button = $slide->attr( 'show_button', 'on' );

		if ( 'off' !== $show_button ) {
			$buttons = $this->button_block( $slide, 'button', $slide->attr( 'button_text' ), $slide->attr( 'button_link' ), $converter, $align );

			// The button follows the text alignment of each viewport, unless the button sets its own.
			if ( [] !== $buttons && $aligns['phone'] !== $align && '' === $slide->attr( 'button_alignment' ) ) {
				$buttons[0]['attributes']['style']['@mobile']['layout']['justifyContent'] ??= $aligns['phone'];
			}

			if ( [] !== $buttons ) {
				$buttons[0]['attributes']['style']['spacing']['margin']['top'] = self::BUTTON_MARGIN;
			}

			array_push( $blocks, ...$buttons );
		}

		$image = $slide->attr( 'image' );

		if ( '' !== $image ) {
			$image_attributes = [
				'url'      => $image,
				'alt'      => $slide->attr( 'image_alt' ),
				'sizeSlug' => 'full',
			];

			$image_attributes = $this->with_attachment_id( $image_attributes, $image );

			$blocks[] = Spec::block( 'core/image', $image_attributes );
		}

		return $blocks;
	}

	/**
	 * Returns a slide with the slider's settings that Divi gives a slide
	 * without its own value: the text, button and overlay settings, and the
	 * background settings. Divi turns an overlay on when the slide or the
	 * slider turns it on.
	 *
	 * A background setting passes when the slide's value is empty or the
	 * slide's default, and the slider's value is neither. So a slide's own
	 * value that equals the default, such as `background_size="cover"`,
	 * gives way to the slider's. The background color switch does not pass.
	 * Values compare with case, as in Divi.
	 *
	 * A slide without a background color setting, on a slider without one,
	 * gets the theme's accent color, Divi's default for a slide.
	 *
	 * @param Node $slide  Slide node.
	 * @param Node $slider Slider node.
	 * @return Node
	 */
	private static function merged_slide( Node $slide, Node $slider ): Node {
		$inherited = array_filter(
			$slider->attrs,
			function ( $value, $name ) {
				$matches = preg_match( '/^(header_|body_|button_|custom_button|text_orientation|background_layout|use_bg_overlay|bg_overlay_color|use_text_overlay|text_overlay_color|text_border_radius|arrows_custom_color|dot_nav_custom_color)/', (string) $name );

				return '' !== $value && 1 === $matches;
			},
			ARRAY_FILTER_USE_BOTH
		);

		$own = array_filter( $slide->attrs, fn( $value ) => '' !== $value );

		foreach ( [ 'use_bg_overlay', 'use_text_overlay' ] as $switch ) {
			if ( 'off' === ( $own[ $switch ] ?? '' ) ) {
				unset( $own[ $switch ] );
			}
		}

		$merged          = new Node( $slide->tag, array_merge( $inherited, $own ) );
		$merged->content = $slide->content;

		$merged->attrs = array_merge( $merged->attrs, self::inherited_background( $slide, $slider ) );

		if ( ! array_key_exists( 'background_color', $slide->attrs ) && '' === ( $merged->attrs['background_color'] ?? '' ) ) {
			$merged->attrs['background_color'] = self::accent_color();
		}

		return $merged;
	}

	/**
	 * Returns the slider's background settings that a slide takes: each
	 * setting whose slide value is empty or the slide's default, while the
	 * slider's value is neither. The switches `background_last_edited` and
	 * `background__hover_enabled` are included.
	 *
	 * @param Node $slide  Slide node.
	 * @param Node $slider Slider node.
	 * @return array<string, string> Slider values, keyed by setting name.
	 */
	public static function inherited_background( Node $slide, Node $slider ): array {
		$inherited = [];

		foreach ( self::slide_background_defaults() as $name => $default ) {
			$slider_value = $slider->attr( $name );

			if ( self::is_slide_default( $slide->attr( $name ), $default ) && ! self::is_slide_default( $slider_value, $default ) ) {
				$inherited[ $name ] = $slider_value;
			}
		}

		return $inherited;
	}

	/**
	 * Returns every background setting that a slider passes to its slides,
	 * with its default on a slide (see `SLIDE_BACKGROUND_DEFAULTS`).
	 *
	 * @return array<string, string>
	 */
	private static function slide_background_defaults(): array {
		$defaults = array_fill_keys( self::SLIDE_BACKGROUND_SWITCHES, '' );

		foreach ( self::SLIDE_BACKGROUND_DEFAULTS as $name => $default ) {
			foreach ( self::SLIDE_BACKGROUND_VARIANTS as $suffix ) {
				$defaults[ $name . $suffix ] = '' === $suffix ? ( $default ?? self::slide_color_default() ) : '';
			}
		}

		return $defaults;
	}

	/**
	 * Returns Divi's default background color of a slide: the theme's
	 * `accent_color` setting as it is stored, or Divi's default accent color
	 * when the setting does not exist.
	 *
	 * @return string
	 */
	private static function slide_color_default(): string {
		$options = get_option( 'et_divi' );
		$color   = is_array( $options ) ? ( $options['accent_color'] ?? null ) : null;

		return is_string( $color ) ? $color : self::DIVI_ACCENT;
	}

	/**
	 * Whether a slide or slider value counts as unset for a slide: empty, or
	 * the slide's default.
	 *
	 * @param string $value         Setting value.
	 * @param string $slide_default Default on a slide.
	 * @return bool
	 */
	private static function is_slide_default( string $value, string $slide_default ): bool {
		return '' === $value || $value === $slide_default;
	}

	/**
	 * Returns the arrow and dot colors of a carousel. Divi colors them with
	 * the active slide's color, then the slider's; the first slide is active
	 * when the page loads.
	 *
	 * @param Node[]    $slides    Slide nodes.
	 * @param Node      $slider    Slider node.
	 * @param Converter $converter Converter, for the report.
	 * @return array{arrows_custom_color: string, dot_nav_custom_color: string}
	 */
	private function navigation_colors( array $slides, Node $slider, Converter $converter ): array {
		$colors = [];

		foreach ( [ 'arrows_custom_color', 'dot_nav_custom_color' ] as $name ) {
			$values = array_map( fn( Node $slide ) => self::merged_slide( $slide, $slider )->attr( $name ), $slides );

			if ( count( array_unique( $values ) ) > 1 ) {
				$converter->note( $slider->tag, 'not converted: arrow and dot colors per slide' );
			}

			$colors[ $name ] = $converter->presets->color( $values[0] );
		}

		return $colors;
	}

	/**
	 * Returns the color of a slide's background or text overlay: the slide's
	 * color, or Divi's default for the slide's background layout.
	 *
	 * @param Node      $slide     Slide node, with the slider's settings merged in.
	 * @param string    $name      Color setting: `bg_overlay_color` or `text_overlay_color`.
	 * @param Converter $converter Converter.
	 * @return string
	 */
	private function overlay_color( Node $slide, string $name, Converter $converter ): string {
		$color = $slide->attr( $name );

		if ( '' === $color ) {
			$color = 'light' === $slide->attr( 'background_layout', 'dark' ) ? self::LIGHT_OVERLAY : self::DARK_OVERLAY;
		}

		return $converter->presets->color( $color );
	}

	/**
	 * Returns a slide's desktop background: image, position, size, repeat
	 * and color.
	 *
	 * @param Node      $slide     Slide node.
	 * @param Converter $converter Converter.
	 * @return array
	 */
	private function desktop_background( Node $slide, Converter $converter ): array {
		$background = [];

		$enable_color = $slide->attr( 'background_enable_color', 'on' );
		$enable_image = $slide->attr( 'background_enable_image', 'on' );

		if ( 'off' !== $enable_color ) {
			$background['color'] = $converter->presets->color( $slide->attr( 'background_color' ) );
		}

		$image = $slide->attr( 'background_image' );

		if ( '' !== $image && 'off' !== $enable_image ) {
			$size = $slide->attr( 'background_size', 'cover' );

			$background['image']    = self::css_url( $image );
			$background['id']       = max( 0, attachment_url_to_postid( $image ) );
			$background['position'] = Values::position( $slide->attr( 'background_position', 'center' ) );
			$background['size']     = 'initial' === $size ? 'auto' : $size;
			$background['repeat']   = $slide->attr( 'background_repeat', 'no-repeat' );
		}

		return array_filter( $background, fn( $value ) => '' !== $value && 0 !== $value );
	}

	/**
	 * Adds a slide's padding to its styles.
	 *
	 * Divi pads a slide by 0 6% and the slide's text box by 16% 8% of the
	 * slide's content width. The slide block holds both paddings. The custom
	 * padding of the slider, and then of the slide, replaces the text box
	 * padding per side. A slide with an image has no side padding on its
	 * text box. An empty tablet or phone side takes the side of the next
	 * larger viewport.
	 *
	 * Divi puts a slide image above the text box when it stacks them, so
	 * the top and bottom padding of the text box sit between the image and
	 * the text. For a slide with an image, the top and bottom padding go in
	 * the returned styles, for a group around the text. The group is as
	 * wide as the text box, so the padding keeps Divi's values. When Divi's
	 * content width is not its default, the left and right padding also go on
	 * that group, because the image takes its place from the slide's content
	 * box.
	 *
	 * When the theme sets the top and bottom padding of the slider, the
	 * blocks hold only the sides that the slider or the slide sets.
	 *
	 * @param Node     $slide    Slide node.
	 * @param Node     $slider   Slider node.
	 * @param StyleSet $style    Slide styles.
	 * @param Settings $settings Converter settings.
	 * @return StyleSet The text group styles of a slide with an image, else empty styles.
	 */
	private function padding( Node $slide, Node $slider, StyleSet $style, Settings $settings ): StyleSet {
		$defaults   = self::DESCRIPTION_PADDING;
		$cap        = self::content_cap( $settings );
		$text_style = new StyleSet();

		$has_image      = '' !== $slide->attr( 'image' );
		$has_theme_size = ModuleCustomizer::has_theme_size( $slider, 'padding' );

		if ( $has_image ) {
			$defaults['right'] = '0px';
			$defaults['left']  = '0px';
		}

		$sources = [
			array_map( [ Values::class, 'spacing' ], Values::responsive( $slide, 'custom_padding' ) ),
			array_map( [ Values::class, 'spacing' ], Values::responsive( $slider, 'custom_padding' ) ),
		];

		foreach ( $defaults as $side => $default ) {
			$per_viewport = [];

			$is_vertical = in_array( $side, [ 'top', 'bottom' ], true );
			$on_text     = $has_image && ( $is_vertical || $cap > 0 );
			$fallback    = $is_vertical && $has_theme_size ? '' : $default;

			foreach ( [ 'desktop', 'tablet', 'phone' ] as $viewport ) {
				$value = self::cascade( $sources, $viewport, $side, $fallback );

				$per_viewport[ $viewport ] = $on_text || '' === $value ? $value : self::slide_padding( $side, $value, $cap );
			}

			if ( $on_text ) {
				$text_style->set( [ 'spacing', 'padding', $side ], $per_viewport );
				$style->set( [ 'spacing', 'padding', $side ], [ 'desktop' => $is_vertical ? '0px' : self::slide_padding( $side, '0px', $cap ) ] );
				continue;
			}

			$style->set( [ 'spacing', 'padding', $side ], $per_viewport );
		}

		return $text_style;
	}

	/**
	 * Returns the maximum width of a slide's content box. Divi sets one only
	 * when its content width is not the default.
	 *
	 * @param Settings $settings Converter settings.
	 * @return int Width in pixels, or 0 for none.
	 */
	private static function content_cap( Settings $settings ): int {
		return Settings::DEFAULT_CONTENT_WIDTH !== $settings->content_width ? $settings->content_width : 0;
	}

	/**
	 * Returns the style of a slide's text group.
	 *
	 * Divi sets slide text to weight 400 and, on a light background, to
	 * #333333. Its size is 1.14 times the body size of each viewport that has
	 * its own body size, and 14px when the body size is Divi's default. The
	 * text inherits the body line height in pixels. A body font size or line
	 * height set on the slide or slider applies at every viewport, unless it
	 * has its own tablet or phone value.
	 *
	 * @param Node      $slide          Slide node, with the slider's text settings merged in.
	 * @param Converter $converter      Converter.
	 * @param bool      $has_theme_size Whether the theme sets the size of the text.
	 * @return StyleSet
	 */
	private function text_style( Node $slide, Converter $converter, bool $has_theme_size ): StyleSet {
		$settings = $converter->settings;
		$style    = new StyleSet();

		$font_size   = $slide->attr( 'body_font_size' );
		$line_height = $slide->attr( 'body_line_height' );
		$layout      = $slide->attr( 'background_layout', 'dark' );

		if ( '' === $font_size && ! $has_theme_size ) {
			$sizes = self::text_sizes( $settings );

			// With Divi's default body size, slide text is 13px on tablets, except in narrow columns.
			if ( self::has_default_body_size( $settings ) && ! self::in_columns( $converter->column_types(), self::TABLET_TEXT_COLUMNS, true ) ) {
				$sizes['tablet'] = self::TABLET_TEXT_SIZE;
			}

			$style->set( [ 'typography', 'fontSize' ], array_map( [ $converter->presets, 'font_size' ], $sizes ) );
		}

		if ( '' === $line_height ) {
			$style->set( [ 'typography', 'lineHeight' ], $settings->body_line_heights() );
		}

		$style->set_value( [ 'typography', 'fontWeight' ], '400' );

		if ( 'light' === $layout ) {
			$style->set_value( [ 'color', 'text' ], $converter->presets->color( self::LIGHT_TEXT_COLOR ) );
		}

		$this->typography( $slide, 'body', $style, $converter->presets );

		return $style;
	}

	/**
	 * Whether the body font size is Divi's default at every viewport.
	 *
	 * @param Settings $settings Converter settings.
	 * @return bool
	 */
	private static function has_default_body_size( Settings $settings ): bool {
		foreach ( [ 'desktop', 'tablet', 'phone' ] as $viewport ) {
			if ( Settings::DEFAULT_BODY_FONT_SIZE !== (int) $settings->body_font[ $viewport ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a module sits in a column of one of the types, at any depth.
	 *
	 * @param string[] $columns         Column types, the outer column first.
	 * @param string[] $types           Column types to find.
	 * @param bool     $with_nested_3_8 Whether a 3_8 column inside a 3_4 column also counts.
	 * @return bool
	 */
	private static function in_columns( array $columns, array $types, bool $with_nested_3_8 = false ): bool {
		if ( [] !== array_intersect( $columns, $types ) ) {
			return true;
		}

		$outer = array_search( '3_4', $columns, true );

		return $with_nested_3_8 && false !== $outer && in_array( '3_8', array_slice( $columns, $outer + 1 ), true );
	}

	/**
	 * Returns the classes of a slide title. The theme kit gives them Divi's
	 * size and weight per viewport and per column width.
	 *
	 * @param string[] $columns Column types around the slider, the outer column first.
	 * @return string
	 */
	private static function title_classes( array $columns ): string {
		$classes = [ 'is-divi-slide-title' ];

		if ( self::in_columns( $columns, self::SMALL_TITLE_COLUMNS ) ) {
			$classes[] = 'is-divi-slide-title-small';
		} elseif ( self::in_columns( $columns, self::MEDIUM_TITLE_COLUMNS, true ) ) {
			$classes[] = 'is-divi-slide-title-medium';
		}

		if ( self::in_columns( $columns, self::COMPACT_TITLE_COLUMNS ) ) {
			$classes[] = 'is-divi-slide-title-compact';
		}

		return implode( ' ', $classes );
	}

	/**
	 * Returns the text alignment of a slide per viewport.
	 *
	 * A slide's own alignment applies at every viewport. Without one, Divi
	 * centers the text, except beside an image: there it is left-aligned on
	 * desktops and tablets, and centered on phones and in narrow columns.
	 *
	 * @param string   $align     The slide's own alignment, or an empty string.
	 * @param bool     $has_image Whether the slide has an image.
	 * @param string[] $columns   Column types around the slider, the outer column first.
	 * @return array{desktop: string, tablet: string, phone: string}
	 */
	private static function text_alignments( string $align, bool $has_image, array $columns ): array {
		if ( '' !== $align ) {
			return array_fill_keys( [ 'desktop', 'tablet', 'phone' ], $align );
		}

		$side = $has_image && ! self::in_columns( $columns, self::NARROW_COLUMNS ) ? 'left' : 'center';

		return [
			'desktop' => $side,
			'tablet'  => $side,
			'phone'   => 'center',
		];
	}

	/**
	 * Returns the classes of a slide with an image. The theme kit puts the
	 * image beside the text, as Divi does: at the left, vertically centered
	 * or at the bottom, at most 80% of the slide high. In a narrow column on
	 * desktops, the image sits above the text. Phones hide the image, unless
	 * the slider shows it there. When Divi's content width is not its default,
	 * a class marks that the slide's content box has a maximum width.
	 *
	 * @param Node     $slide    Slide node, with the slider's settings merged in.
	 * @param Node     $slider   Slider node.
	 * @param string[] $columns  Column types around the slider, the outer column first.
	 * @param Settings $settings Converter settings.
	 * @return string
	 */
	private static function image_classes( Node $slide, Node $slider, array $columns, Settings $settings ): string {
		if ( '' === $slide->attr( 'image' ) ) {
			return '';
		}

		$classes = [ 'is-divi-slide-with-image' ];

		if ( 'bottom' === $slide->attr( 'alignment' ) ) {
			$classes[] = 'is-divi-slide-image-bottom';
		}

		if ( self::in_columns( $columns, self::NARROW_COLUMNS ) ) {
			$classes[] = 'is-divi-slide-image-stacked';
		}

		if ( $slider->is_on( 'show_image_video_mobile' ) ) {
			$classes[] = 'is-divi-slide-image-on-phone';
		}

		if ( self::content_cap( $settings ) > 0 ) {
			$classes[] = 'is-divi-slide-image-capped';
		}

		return implode( ' ', $classes );
	}

	/**
	 * Returns Divi's slide text size per viewport.
	 *
	 * @param Settings $settings Converter settings.
	 * @return array{desktop: string, tablet: string, phone: string}
	 */
	private static function text_sizes( Settings $settings ): array {
		$default = Settings::DEFAULT_BODY_FONT_SIZE;
		$desktop = (int) $settings->body_font['desktop'];
		$tablet  = (int) $settings->body_font['tablet'];
		$phone   = (int) $settings->body_font['phone'];

		$has_tablet_rule = $default !== $tablet && $desktop !== $tablet;
		$has_phone_rule  = $default !== $phone && $tablet !== $phone;

		$sizes            = [];
		$sizes['desktop'] = $default !== $desktop ? (int) ( $desktop * self::TEXT_SCALE ) : $default;
		$sizes['tablet']  = $has_tablet_rule ? (int) ( $tablet * self::TEXT_SCALE ) : $sizes['desktop'];
		$sizes['phone']   = $has_phone_rule ? (int) ( $phone * self::TEXT_SCALE ) : $sizes['tablet'];

		return array_map( fn( int $size ) => $size . 'px', $sizes );
	}

	/**
	 * Returns the padding side that Divi's CSS applies at a viewport.
	 *
	 * The first source wins over the second at every viewport. In a source,
	 * an empty side takes the side of the next larger viewport.
	 *
	 * @param array<int, array<string, array<string, string>>> $sources  Parsed padding per viewport, the strongest source first.
	 * @param string                                           $viewport Viewport: `desktop`, `tablet` or `phone`.
	 * @param string                                           $side     Side: `top`, `right`, `bottom` or `left`.
	 * @param string                                           $fallback Value when no source sets the side.
	 * @return string
	 */
	private static function cascade( array $sources, string $viewport, string $side, string $fallback ): string {
		$viewports = array_slice( [ 'phone', 'tablet', 'desktop' ], array_search( $viewport, [ 'phone', 'tablet', 'desktop' ], true ) );

		foreach ( $sources as $source ) {
			foreach ( $viewports as $candidate ) {
				$value = $source[ $candidate ][ $side ] ?? '';

				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		return $fallback;
	}

	/**
	 * Returns the top and bottom padding of a slide for a padding of its
	 * text box, for the theme.
	 *
	 * @param string   $value    Text box padding, such as `10%`.
	 * @param Settings $settings Settings read from Divi's theme options.
	 * @return string
	 */
	public static function theme_padding( string $value, Settings $settings ): string {
		return self::slide_padding( 'top', $value, self::content_cap( $settings ) );
	}

	/**
	 * Converts a text box padding side into a slide padding side.
	 *
	 * The text box is 88% of the slide wide: the slide minus its 6% side
	 * padding. A percentage of the text box shrinks by that factor, and a
	 * left or right side adds the slide's 6%. When Divi's content width is
	 * not its default, Divi also caps the text box at that width and centers
	 * it, and the sides become CSS calculations.
	 *
	 * @param string $side  Side: `top`, `right`, `bottom` or `left`.
	 * @param string $value Text box padding.
	 * @param int    $cap   Maximum text box width in pixels, or 0 for none.
	 * @return string
	 */
	private static function slide_padding( string $side, string $value, int $cap ): string {
		$is_horizontal = in_array( $side, [ 'left', 'right' ], true );
		$is_percent    = str_ends_with( $value, '%' );
		$is_zero       = 1 === preg_match( '/^0+(\.0+)?[a-z]*$/', $value );
		$box_percent   = 100 - 2 * self::SLIDE_SIDE_PADDING;

		if ( 0 === $cap ) {
			$extra = $is_horizontal ? self::SLIDE_SIDE_PADDING : 0;

			if ( $is_percent ) {
				return round( (float) $value * $box_percent / 100 + $extra, 4 ) . '%';
			}

			if ( ! $is_horizontal ) {
				return $value;
			}

			return $is_zero ? $extra . '%' : 'calc(' . $extra . '% + ' . $value . ')';
		}

		$box = 'min(' . $box_percent . '%, ' . $cap . 'px)';

		if ( ! $is_horizontal ) {
			return $is_percent ? 'calc(' . $box . ' * ' . round( (float) $value / 100, 4 ) . ')' : $value;
		}

		// The text box starts at the middle of the slide minus half the text box.
		if ( $is_percent ) {
			return 'calc(50% - ' . $box . ' * ' . round( 0.5 - (float) $value / 100, 4 ) . ')';
		}

		return $is_zero ? 'calc(50% - ' . $box . ' / 2)' : 'calc(50% - ' . $box . ' / 2 + ' . $value . ')';
	}

	/**
	 * Declares the settings a slide reads that a slide without its own
	 * value takes from its slider.
	 *
	 * @return Declaration
	 */
	private function slide_content_coverage(): Declaration {
		return $this->button_styles_coverage( 'button' )
			->merge( $this->typography_coverage( 'header' ), $this->typography_coverage( 'body' ), $this->alignment_coverage( 'text_orientation' ) )
			->merge( $this->text_shadow_coverage( 'header' ), $this->text_shadow_coverage( 'body' ) )
			->handled( [ 'header_level', 'button_text', 'button_link' ] )
			->handled( [ 'button_alignment' ], Declaration::RESPONSIVE )
			->handled( [ 'background_layout' ], Declaration::DESKTOP, 'dark sets white text' )
			->handled( [ 'use_text_overlay', 'text_overlay_color', 'text_border_radius' ] )
			->partial( [ 'use_bg_overlay', 'bg_overlay_color' ], Declaration::DESKTOP, 'kept on a slide with a background image and the core-cover target' );
	}
}
