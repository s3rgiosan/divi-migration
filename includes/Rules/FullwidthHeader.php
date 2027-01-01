<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;
use S3S\WP\DiviMigration\Targets\CoreCover;
use S3S\WP\DiviMigration\Targets\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a full-width header into a full-width Cover or Group.
 *
 * A header with a background image or video, or a fullscreen header, becomes
 * a Cover block; another header becomes a Group with its background color or
 * gradient. Inside, a Group of Divi's container width (80% of the header, at
 * most Divi's content width) holds the header content: the logo, the title,
 * the subtitle, the text and up to two buttons. A header image sits next to
 * the content (`text_orientation` left or right) or below it (center).
 */
class FullwidthHeader extends Module implements Covered {

	/**
	 * Class of the header's text and image columns. The theme kit keeps them
	 * side by side down to 768px, where Divi stacks them.
	 */
	const COLUMNS_CLASS = 'is-divi-header-columns';

	/**
	 * Divi's top and bottom padding of a header that is not fullscreen.
	 */
	const PADDING = '50px';

	/**
	 * Divi's width of the header container, as a share of the header.
	 */
	const CONTAINER_WIDTH = '80%';

	/**
	 * Divi's maximum width of centered header content.
	 */
	const CENTER_CONTENT_WIDTH = '800px';

	/**
	 * Divi's padding of the header content.
	 */
	const CONTENT_PADDING = '10px';

	/**
	 * Divi's space above and below centered header content.
	 */
	const CENTER_CONTENT_MARGIN = '20px';

	/**
	 * Divi's space above the buttons.
	 */
	const BUTTON_MARGIN = '20px';

	/**
	 * Divi's space between the two buttons.
	 */
	const BUTTON_GAP = '15px';

	/**
	 * Height of a fullscreen header, in `vh`.
	 */
	const FULLSCREEN_HEIGHT = 100;

	/**
	 * Height of a Cover block that has no height of its own. Core gives such
	 * a Cover 430px; a Divi header is as tall as its content.
	 */
	const CONTENT_HEIGHT = 1;

	/**
	 * The Divi version that moved `<group>_font_color` to `<group>_text_color`.
	 * Divi copies the old value into an empty new one in older content.
	 */
	const FONT_COLOR_VERSION = '3.0.84';

	/**
	 * Font groups of the header.
	 */
	const FONT_GROUPS = [ 'title', 'subhead', 'content' ];

	/**
	 * Divi's background gradient defaults.
	 */
	const GRADIENT_DEFAULTS = [
		'type'             => 'linear',
		'direction'        => '180deg',
		'direction_radial' => 'center',
		'start'            => '#2b87da',
		'end'              => '#29c4a9',
		'start_position'   => '0%',
		'end_position'     => '100%',
	];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$node       = self::with_text_colors( $node );
		$presets    = $converter->presets;
		$fullscreen = $node->is_on( 'header_fullscreen' );
		$align      = self::orientation( $node );
		$background = $this->background_data( $node, $converter );
		$has_media  = '' !== $background['image'] || '' !== $background['video'];
		$is_cover   = $has_media || $fullscreen;

		$this->note_unconverted( $node, $converter, 'scroll down icon', [ 'header_scroll_down' ] );

		$style = new StyleSet();
		$this->padding( $node, $style, $fullscreen );
		$this->design( $node, $style, $presets, $is_cover ? [ 'background', 'padding', 'height' ] : [ 'background', 'padding' ], $converter );
		$layout = $this->background_layout( $node, $style, $presets, 'dark' );

		$inner = $this->container( $node, $converter, $align, $fullscreen );

		$attributes = array_merge( $this->common_attributes( $node, $layout ), [ 'align' => 'full' ] );

		if ( $is_cover ) {
			$block = Spec::block( 'core/cover', array_merge( $attributes, $this->cover_attributes( $node, $background, $style, $fullscreen ) ), $inner );
		} else {
			if ( '' !== $background['gradient'] ) {
				$style->set_value( [ 'color', 'gradient' ], $background['gradient'] );
			} else {
				$style->set_value( [ 'color', 'background' ], $background['color'] );
			}

			$attributes['layout'] = [ 'type' => 'default' ];
			$attributes['style']  = $style->to_style();

			$block = Spec::block( 'core/group', $attributes, $inner );
		}

		$sized = $this->sized_layout( $node );

		if ( [] === $sized ) {
			return [ $block ];
		}

		// A header with its own width sits in a full-width Group whose content size is that width.
		unset( $block['attributes']['align'] );

		$specs = $this->wrap( $node, [ $block ], new StyleSet() );

		$specs[0]['attributes']['align'] = 'full';

		return $specs;
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$gradient = [ 'use_background_color_gradient', 'background_color_gradient_type', 'background_color_gradient_direction', 'background_color_gradient_direction_radial', 'background_color_gradient_start', 'background_color_gradient_end', 'background_color_gradient_start_position', 'background_color_gradient_end_position' ];
		$declared = $this->common_coverage()
			->merge(
				$this->design_coverage( [ 'background', 'padding' ] ),
				$this->sized_layout_coverage(),
				$this->background_layout_coverage(),
				$this->typography_coverage( 'title' ),
				$this->typography_coverage( 'subhead' ),
				$this->typography_coverage( 'content' ),
				$this->button_styles_coverage( 'button_one' ),
				$this->button_styles_coverage( 'button_two' ),
				$this->viewport_contents_coverage(),
				$this->body_coverage(),
				$this->text_shadow_coverage( 'title' ),
				$this->text_shadow_coverage( 'subhead' ),
				$this->text_shadow_coverage( 'content' ),
				$this->text_shadow_coverage( '' )
			)
			->handled( [ 'title', 'subhead', 'title_level', 'button_one_text', 'button_one_url', 'button_two_text', 'button_two_url', 'text_orientation', 'header_fullscreen', 'content_orientation', 'image_orientation', 'content_max_width' ] )
			->handled( [ 'logo_image_url', 'logo_alt_text', 'logo_title', 'header_image_url', 'image_alt_text', 'image_title' ] )
			->handled( [ 'title_font_color', 'subhead_font_color', 'content_font_color' ], Declaration::DESKTOP, 'the text color of content saved before Divi 3.0.84' )
			->handled( [ 'custom_padding' ], Declaration::RESPONSIVE, 'empty sides keep Divi\'s 50px top and bottom padding, 0 on a fullscreen header' )
			->partial( [ 'min_height' ], [ 'tablet', 'phone' ], 'lost on a Cover block: a header with a background image or video, or a fullscreen header' )
			->handled( [ 'background_enable_color', 'background_enable_image', 'background_image', 'background_video_mp4', 'background_video_webm', 'parallax' ] )
			->handled( $gradient )
			->partial( [ 'background_color_gradient_overlays_image' ], Declaration::DESKTOP, 'with a background image, the gradient shows only when it overlays the image, under the overlay color; over a video, the overlay color replaces it' )
			->partial( [ 'background_color' ], Declaration::DESKTOP, 'hidden behind a background image or video; an empty color is Divi\'s accent color' )
			->partial( [ 'background_overlay_color' ], Declaration::DESKTOP, 'shows only over a background image or video' )
			->handled( [ 'background_position' ], Declaration::DESKTOP, 'the Cover focal point' )
			->partial( [ 'background_repeat' ], Declaration::DESKTOP, 'any repeat repeats on both axes' )
			->ignored( [ 'parallax_method' ], 'the Cover block has one parallax mode' )
			->ignored( [ 'background_size' ], 'a Cover block always covers, unless the image repeats' )
			->noted( [ 'header_scroll_down', 'scroll_down_icon', 'scroll_down_icon_color', 'scroll_down_icon_size' ], 'scroll down icon' );

		return [ $tag => $declared ];
	}

	/**
	 * Returns the header's text alignment: Divi's `left` default, or
	 * `center` for `justified`, which Divi migrates to `center`.
	 *
	 * @param Node $node Header node.
	 * @return string `left`, `center` or `right`.
	 */
	private static function orientation( Node $node ): string {
		$value = $node->attr( 'text_orientation', 'left' );

		if ( 'justified' === $value ) {
			return 'center';
		}

		return in_array( $value, [ 'center', 'right' ], true ) ? $value : 'left';
	}

	/**
	 * Returns the node with the old font colors of content saved before Divi
	 * 3.0.84 copied into the empty text colors, as Divi does.
	 *
	 * @param Node $node Header node.
	 * @return Node
	 */
	private static function with_text_colors( Node $node ): Node {
		$version = $node->attr( '_builder_version', Values::LEGACY_BUILDER_VERSION );

		if ( version_compare( $version, self::FONT_COLOR_VERSION, '>=' ) ) {
			return $node;
		}

		$attrs = $node->attrs;

		foreach ( self::FONT_GROUPS as $group ) {
			$text_color = $node->attr( $group . '_text_color' );
			$font_color = $node->attr( $group . '_font_color' );

			if ( '' === $text_color && '' !== $font_color ) {
				$attrs[ $group . '_text_color' ] = $font_color;
			}
		}

		$copy           = new Node( $node->tag, $attrs );
		$copy->content  = $node->content;
		$copy->children = $node->children;

		return $copy;
	}

	/**
	 * Sets the header's padding: the custom padding, and Divi's padding on
	 * the sides it leaves empty.
	 *
	 * @param Node     $node       Header node.
	 * @param StyleSet $style      Header styles.
	 * @param bool     $fullscreen Whether the header is fullscreen.
	 * @return void
	 */
	private function padding( Node $node, StyleSet $style, bool $fullscreen ): void {
		$defaults = [
			'top'    => $fullscreen ? '0px' : self::PADDING,
			'right'  => '0px',
			'bottom' => $fullscreen ? '0px' : self::PADDING,
			'left'   => '0px',
		];

		foreach ( $defaults as $side => $value ) {
			$style->set_value( [ 'spacing', 'padding', $side ], $value );
		}

		$this->spacing( $node, 'custom_padding', [ 'spacing', 'padding' ], $style );
	}

	/**
	 * Returns the header's background: color, gradient, image, video and
	 * overlay color.
	 *
	 * @param Node      $node      Header node.
	 * @param Converter $converter Converter.
	 * @return array{color: string, gradient: string, over_image: bool, image: string, video: string, overlay: string}
	 */
	private function background_data( Node $node, Converter $converter ): array {
		$presets = $converter->presets;

		$enable_color = $node->attr( 'background_enable_color', 'on' );
		$enable_image = $node->attr( 'background_enable_image', 'on' );
		$color        = '';

		if ( 'off' !== $enable_color ) {
			$color = $presets->color( $node->attr( 'background_color', self::accent_color() ) );
		}

		$image = 'off' !== $enable_image ? $node->attr( 'background_image' ) : '';

		return [
			'color'      => $color,
			'gradient'   => $node->is_on( 'use_background_color_gradient' ) ? self::gradient( $node ) : '',
			'over_image' => $node->is_on( 'background_color_gradient_overlays_image' ),
			'image'      => self::css_url( $image ),
			'video'      => $node->attr( 'background_video_mp4', $node->attr( 'background_video_webm' ) ),
			'overlay'    => $presets->color( $node->attr( 'background_overlay_color' ) ),
		];
	}

	/**
	 * Returns Divi's background gradient as CSS, with Divi's defaults for the
	 * parts the module does not set.
	 *
	 * @param Node $node Header node.
	 * @return string
	 */
	private static function gradient( Node $node ): string {
		$parts = [];

		foreach ( self::GRADIENT_DEFAULTS as $part => $default ) {
			$value = trim( $node->attr( 'background_color_gradient_' . $part, $default ) );

			// Keep the characters of colors, angles, keywords and lengths only.
			$parts[ $part ] = (string) preg_replace( '/[^#\w\s(),.%-]/', '', $value );
		}

		foreach ( [ 'start_position', 'end_position' ] as $position ) {
			if ( Values::is_number( $parts[ $position ] ) ) {
				$parts[ $position ] .= '%';
			}
		}

		$is_radial = 'radial' === $parts['type'];
		$direction = $is_radial ? 'circle at ' . $parts['direction_radial'] : $parts['direction'];

		return sprintf(
			'%s-gradient(%s,%s %s,%s %s)',
			$is_radial ? 'radial' : 'linear',
			$direction,
			$parts['start'],
			$parts['start_position'],
			$parts['end'],
			$parts['end_position']
		);
	}

	/**
	 * Returns the Cover attributes of the header's background, height and
	 * content position, with the header styles.
	 *
	 * @param Node     $node       Header node.
	 * @param array    $background Background from `background_data()`.
	 * @param StyleSet $style      Header styles.
	 * @param bool     $fullscreen Whether the header is fullscreen.
	 * @return array
	 */
	private function cover_attributes( Node $node, array $background, StyleSet $style, bool $fullscreen ): array {
		$attributes = [
			'dimRatio' => 0,
			'style'    => $style->to_style(),
		];

		$layout = $node->attr( 'background_layout', 'dark' );

		// The Cover's light mode gives its text a dark color when the header sets none.
		if ( 'light' === $layout ) {
			$attributes['isDark'] = false;
		}

		if ( '' !== $background['video'] ) {
			$attributes['backgroundType'] = 'video';
			$attributes['url']            = $background['video'];
		} elseif ( '' !== $background['image'] ) {
			$attributes['url']      = $background['image'];
			$attributes['sizeSlug'] = 'full';
			$attributes             = $this->with_attachment_id( $attributes, $background['image'] );

			$position    = Values::position( $node->attr( 'background_position', 'center' ) );
			$focal_point = CoreCover::focal_point( $position );

			if ( null !== $focal_point && [ 0.5, 0.5 ] !== [ $focal_point['x'], $focal_point['y'] ] ) {
				$attributes['focalPoint'] = $focal_point;
			}

			$repeat = $node->attr( 'background_repeat', 'no-repeat' );

			if ( 'no-repeat' !== $repeat ) {
				$attributes['isRepeated'] = true;
			}

			if ( $node->is_on( 'parallax' ) ) {
				$attributes['hasParallax'] = true;
			}
		}

		$has_media = isset( $attributes['url'] );
		$overlay   = $background['overlay'];
		$gradient  = $background['gradient'];

		$is_image = $has_media && 'video' !== ( $attributes['backgroundType'] ?? '' );

		// Divi layers the overlay color over a gradient that overlays the image: one Cover gradient holds both layers.
		// Over other media, the overlay color covers the gradient. Without media, the header's own background fills the cover.
		if ( $is_image && '' !== $overlay && '' !== $gradient && $background['over_image'] ) {
			$layer = Css::color( $overlay );

			$attributes['customGradient'] = sprintf( 'linear-gradient(%1$s,%1$s),%2$s', $layer, $gradient );
			$attributes['dimRatio']       = 100;
		} elseif ( $has_media && '' !== $overlay ) {
			$attributes = array_merge( $attributes, self::overlay_color( $overlay ) );
		} elseif ( '' !== $gradient && ( ! $has_media || $background['over_image'] ) ) {
			$attributes['customGradient'] = $gradient;
			$attributes['dimRatio']       = 100;
		} elseif ( ! $has_media && '' !== $background['color'] ) {
			$attributes = array_merge( $attributes, self::overlay_color( $background['color'] ) );
		}

		$attributes = array_merge( $attributes, self::cover_height( $node, $fullscreen ) );

		$content_orientation = $node->attr( 'content_orientation' );

		if ( $fullscreen && 'bottom' === $content_orientation ) {
			$attributes['contentPosition'] = 'bottom center';
		}

		return $attributes;
	}

	/**
	 * Returns the Cover attributes of a solid overlay color.
	 *
	 * @param string $color Preset reference or CSS color.
	 * @return array
	 */
	private static function overlay_color( string $color ): array {
		if ( str_starts_with( $color, Css::PRESET_PREFIX ) ) {
			return [
				'dimRatio'     => 100,
				'overlayColor' => substr( $color, strlen( Css::PRESET_PREFIX ) ),
			];
		}

		return [
			'dimRatio'           => 100,
			'customOverlayColor' => $color,
		];
	}

	/**
	 * Returns the Cover's minimum height: the full viewport for a fullscreen
	 * header, the module's minimum height, or a height that lets the content
	 * set it.
	 *
	 * @param Node $node       Header node.
	 * @param bool $fullscreen Whether the header is fullscreen.
	 * @return array
	 */
	private static function cover_height( Node $node, bool $fullscreen ): array {
		if ( $fullscreen ) {
			return [
				'minHeight'     => self::FULLSCREEN_HEIGHT,
				'minHeightUnit' => 'vh',
			];
		}

		$found = preg_match( '/^(\d*\.?\d+)(px|vh|vw|em|rem|%)?$/', Values::responsive( $node, 'min_height' )['desktop'], $matches );

		if ( 1 === $found && (float) $matches[1] > 0 ) {
			return [
				'minHeight'     => (float) $matches[1],
				'minHeightUnit' => '' !== ( $matches[2] ?? '' ) ? $matches[2] : 'px',
			];
		}

		return [
			'minHeight'     => self::CONTENT_HEIGHT,
			'minHeightUnit' => 'px',
		];
	}

	/**
	 * Returns the header container: a Group of Divi's container width that
	 * holds the content and the header image, or an empty list when the
	 * header has neither.
	 *
	 * @param Node      $node       Header node.
	 * @param Converter $converter  Converter.
	 * @param string    $align      Text alignment.
	 * @param bool      $fullscreen Whether the header is fullscreen.
	 * @return array[]
	 */
	private function container( Node $node, Converter $converter, string $align, bool $fullscreen ): array {
		$content = $this->content( $node, $converter, $align );
		$image   = $this->header_image( $node );

		if ( [] === $content && [] === $image ) {
			return [];
		}

		if ( [] === $image ) {
			$inner = $content;
		} elseif ( 'center' === $align ) {
			$inner = [ ...$content, ...$image ];
		} else {
			// The content and the image share the width. With right-aligned text, Divi shows the image first
			// side by side, and the content first when they stack, so the columns keep that order and reverse the row.
			$columns = [
				Spec::block( 'core/column', [ 'verticalAlignment' => self::vertical( $node->attr( 'content_orientation' ) ) ], $content ),
				Spec::block( 'core/column', [ 'verticalAlignment' => self::vertical( $node->attr( 'image_orientation' ) ) ], $image ),
			];
			$row     = [ 'className' => self::COLUMNS_CLASS ];

			if ( [] === $content ) {
				array_shift( $columns );
			} elseif ( 'right' === $align ) {
				$row['style'] = [ 'css' => 'flex-direction: row-reverse;' ];
			}

			$inner = [ Spec::block( 'core/columns', $row, $columns ) ];
		}

		$width = $fullscreen ? self::CONTAINER_WIDTH : sprintf( 'min(%s, %dpx)', self::CONTAINER_WIDTH, $converter->settings->content_width );

		return [
			Spec::block(
				'core/group',
				[
					'layout' => [
						'type'        => 'constrained',
						'contentSize' => $width,
					],
				],
				$inner
			),
		];
	}

	/**
	 * Returns a column's vertical alignment for Divi's `center` or `bottom`.
	 *
	 * @param string $orientation Divi orientation.
	 * @return string
	 */
	private static function vertical( string $orientation ): string {
		return 'bottom' === $orientation ? 'bottom' : 'center';
	}

	/**
	 * Returns the header content Group: the logo, the title, the subtitle,
	 * the text and the buttons, or an empty list when there is none.
	 *
	 * @param Node      $node      Header node.
	 * @param Converter $converter Converter.
	 * @param string    $align     Text alignment.
	 * @return array[]
	 */
	private function content( Node $node, Converter $converter, string $align ): array {
		$presets = $converter->presets;
		$blocks  = $this->logo( $node, $align );

		$title = $node->attr( 'title' );

		if ( '' !== $title ) {
			$title_style = new StyleSet();
			$this->typography( $node, 'title', $title_style, $presets );
			$title_style->set_value( [ 'typography', 'textAlign' ], $align );

			$heading = $this->heading_block( esc_html( $title ), $this->heading_level( $node, 'title_level', 1 ), $title_style );

			$heading['attributes'] = $this->with_text_shadow( $node, 'title', $heading['attributes'], $presets );

			$blocks[] = $heading;
		}

		$subhead = $node->attr( 'subhead' );

		if ( '' !== $subhead ) {
			$subhead_style = new StyleSet();
			$this->typography( $node, 'subhead', $subhead_style, $presets );
			$subhead_style->set_value( [ 'typography', 'textAlign' ], $align );

			$blocks[] = Spec::block(
				'core/paragraph',
				$this->with_text_shadow(
					$node,
					'subhead',
					[
						'content' => esc_html( $subhead ),
						'style'   => $subhead_style->to_style(),
					],
					$presets
				)
			);
		}

		$variants = $this->viewport_contents( $node );

		if ( [] !== $variants ) {
			$text_style = new StyleSet();
			$this->typography( $node, 'content', $text_style, $presets );

			// The text settings go on a Group, so the lists and headings in the text get them too.
			$text_group = $this->with_text_shadow(
				$node,
				'content',
				[
					'layout' => [ 'type' => 'default' ],
					'style'  => $text_style->to_style(),
				],
				$presets
			);

			$build = fn( string $text ) => $text_style->is_empty() && ! isset( $text_group['className'] )
				? [ Spec::raw( $this->paragraphs( $text ), $this->text_block_attributes( $node, $text, $align, $converter ) ) ]
				: [ Spec::block( 'core/group', $text_group, [ Spec::raw( $this->paragraphs( $text ), $this->text_block_attributes( $node, $text, $align, $converter ) ) ] ) ];

			array_push( $blocks, ...$this->variant_blocks( $variants, $build ) );
		}

		array_push( $blocks, ...$this->buttons( $node, $converter, $align ) );

		if ( [] === $blocks ) {
			return [];
		}

		// The module's own text shadow applies to the whole header content.
		$group = Spec::block( 'core/group', $this->with_text_shadow( $node, '', $this->content_attributes( $align ), $presets ), $blocks );
		$width = $this->content_width( $node, $align );

		if ( '' === $width ) {
			return [ $group ];
		}

		// A constrained layout sizes its children, so a Group around the content gives the content Group Divi's width, padding included.
		return [
			Spec::block(
				'core/group',
				[
					'layout' => [
						'type'           => 'constrained',
						'contentSize'    => $width,
						'justifyContent' => $align,
					],
				],
				[ $group ]
			),
		];
	}

	/**
	 * Returns the attributes of the header content Group: Divi's padding,
	 * and Divi's space above and below centered content. The content fills
	 * the Group.
	 *
	 * @param string $align Text alignment.
	 * @return array
	 */
	private function content_attributes( string $align ): array {
		$padding = array_fill_keys( [ 'top', 'right', 'bottom', 'left' ], self::CONTENT_PADDING );
		$style   = [];

		if ( 'center' === $align ) {
			$style['spacing']['margin'] = [
				'top'    => self::CENTER_CONTENT_MARGIN,
				'bottom' => self::CENTER_CONTENT_MARGIN,
			];
		} else {
			$padding[ $align ] = '0px';
		}

		$style['spacing']['padding'] = $padding;

		return [
			'layout' => [ 'type' => 'default' ],
			'style'  => $style,
		];
	}

	/**
	 * Returns the width of the header content Group, or an empty string
	 * when the content fills the container.
	 *
	 * Centered content is 80% of the container wide and at most 800px, or
	 * the module's content width. Content on the left or right fills the
	 * container, up to the module's content width. The width includes the
	 * content padding, as in Divi.
	 *
	 * @param Node   $node  Header node.
	 * @param string $align Text alignment.
	 * @return string
	 */
	private function content_width( Node $node, string $align ): string {
		$max_width = Values::css_length( $node->attr( 'content_max_width' ) );
		$max_width = 'auto' !== $max_width ? $max_width : '';

		if ( 'center' === $align ) {
			return sprintf( 'min(%s, %s)', self::CONTAINER_WIDTH, '' !== $max_width ? $max_width : self::CENTER_CONTENT_WIDTH );
		}

		return $max_width;
	}

	/**
	 * Returns the logo image, aligned with the text, or an empty list.
	 *
	 * @param Node   $node  Header node.
	 * @param string $align Text alignment.
	 * @return array[]
	 */
	private function logo( Node $node, string $align ): array {
		$url = $node->attr( 'logo_image_url' );

		if ( '' === $url ) {
			return [];
		}

		$attributes = [
			'url'      => $url,
			'alt'      => $node->attr( 'logo_alt_text' ),
			'title'    => $node->attr( 'logo_title' ),
			'sizeSlug' => 'full',
			'align'    => 'center' === $align ? 'center' : '',
		];

		$image = Spec::block( 'core/image', $this->with_attachment_id( $attributes, $url ) );

		if ( 'right' !== $align ) {
			return [ $image ];
		}

		// A right-aligned Image block floats, so a flex Group moves the logo to the right.
		return [
			Spec::block(
				'core/group',
				[
					'layout' => [
						'type'           => 'flex',
						'justifyContent' => 'right',
					],
				],
				[ $image ]
			),
		];
	}

	/**
	 * Returns the header image, centered, or an empty list.
	 *
	 * @param Node $node Header node.
	 * @return array[]
	 */
	private function header_image( Node $node ): array {
		$url = $node->attr( 'header_image_url' );

		if ( '' === $url ) {
			return [];
		}

		$attributes = [
			'url'      => $url,
			'alt'      => $node->attr( 'image_alt_text' ),
			'title'    => $node->attr( 'image_title' ),
			'sizeSlug' => 'full',
			'align'    => 'center',
		];

		return [ Spec::block( 'core/image', $this->with_attachment_id( $attributes, $url ) ) ];
	}

	/**
	 * Returns a Buttons block with the header's buttons, or an empty list.
	 *
	 * @param Node      $node      Header node.
	 * @param Converter $converter Converter.
	 * @param string    $align     Text alignment.
	 * @return array[]
	 */
	private function buttons( Node $node, Converter $converter, string $align ): array {
		$buttons = [];

		foreach ( [ 'button_one', 'button_two' ] as $prefix ) {
			$text = $node->attr( $prefix . '_text' );

			if ( '' !== $text ) {
				$buttons[] = Spec::block( 'core/button', $this->button_attributes( $node, $prefix, $text, $node->attr( $prefix . '_url' ), $converter ) );
			}
		}

		if ( [] === $buttons ) {
			return [];
		}

		return [
			Spec::block(
				'core/buttons',
				[
					'layout' => [
						'type'           => 'flex',
						'justifyContent' => $align,
					],
					'style'  => [
						'spacing' => [
							'blockGap' => self::BUTTON_GAP,
							'margin'   => [ 'top' => self::BUTTON_MARGIN ],
						],
					],
				],
				$buttons
			),
		];
	}
}
