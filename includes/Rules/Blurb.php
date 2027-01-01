<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a blurb into a Group with an image, a heading and text.
 *
 * With the image on the left (`icon_placement="left"`), the image and the
 * text sit side by side in a row. Divi icon fonts have no block counterpart;
 * a blurb with an icon and no image keeps its heading and text. The content
 * is centred and at most 550px wide, or the blurb's content width.
 */
class Blurb extends Module implements Covered {

	/**
	 * Divi's width of an image beside the text.
	 */
	const SIDE_IMAGE_WIDTH = '32px';

	/**
	 * Divi's space between the text and an image beside it.
	 */
	const SIDE_IMAGE_GAP = '15px';

	/**
	 * Divi's space below a blurb image placed above the text.
	 */
	const IMAGE_GAP = '30px';

	/**
	 * Divi's maximum width of a blurb's content (`.et_pb_blurb_content`).
	 */
	const CONTENT_WIDTH = '550px';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets = $converter->presets;
		$url     = $node->attr( 'url' );
		$image   = $this->image( $node, $url );
		$blank   = $node->is_on( 'url_new_window' );
		$text    = [];
		$align   = $this->alignment( $node, 'text_orientation', $converter )['desktop'];

		$title = $node->attr( 'title' );

		if ( '' !== $title ) {
			$heading_style = new StyleSet();
			$this->typography( $node, 'header', $heading_style, $presets );
			$heading_style->set_value( [ 'typography', 'textAlign' ], $align );

			$level   = $this->heading_level( $node, 'header_level', 4 );
			$content = esc_html( $title );

			if ( '' !== $url ) {
				$content = sprintf( '<a href="%s"%s>%s</a>', esc_attr( self::url( $url ) ), $blank ? ' target="_blank" rel="noopener"' : '', $content );
			}

			$heading = $this->heading_block( $content, $level, $heading_style );

			$heading['attributes'] = $this->with_text_shadow( $node, 'header', $heading['attributes'], $presets );

			$text[] = $heading;
		}

		$variants = $this->viewport_contents( $node );

		if ( [] !== $variants ) {
			$body_style = new StyleSet();
			$this->typography( $node, 'body', $body_style, $presets );

			$paragraph = $this->with_text_shadow( $node, 'body', array_filter( [ 'style' => $body_style->to_style() ] ), $presets );
			$build     = fn( string $body ) => [ Spec::raw( $this->paragraphs( $body ), $this->text_block_attributes( $node, $body, $align, $converter, $paragraph ) ) ];

			array_push( $text, ...$this->variant_blocks( $variants, $build ) );
		}

		$style = new StyleSet();
		$this->design( $node, $style, $presets, [], $converter );
		$layout = $this->background_layout( $node, $style, $presets );

		if ( $node->is_on( 'use_icon' ) ) {
			$this->note_unconverted( $node, $converter, 'icon font', [ 'font_icon' ] );
		}

		$text_class = $converter->settings->class_name( 'text' );
		$is_left    = 'left' === $node->attr( 'icon_placement', 'top' ) && [] !== $image;

		$inner = $is_left
			? [
				Spec::block(
					'core/group',
					[
						'layout' => [
							'type'              => 'flex',
							'flexWrap'          => 'nowrap',
							'verticalAlignment' => 'top',
						],
						'style'  => [ 'spacing' => [ 'blockGap' => self::SIDE_IMAGE_GAP ] ],
					],
					[
						...$image,
						Spec::block(
							'core/group',
							[
								'className' => $text_class,
								'layout'    => [ 'type' => 'default' ],
							],
							$text
						),
					]
				),
			]
			: [
				...$image,
				Spec::block(
					'core/group',
					[
						'className' => $text_class,
						'layout'    => [ 'type' => 'default' ],
					],
					$text
				),
			];

		$attributes = array_replace_recursive( $this->group_attributes( $node, $style, $layout ), $this->content_layout( $node ) );

		return $this->wrap( $node, [ Spec::block( 'core/group', $attributes, $inner ) ], new StyleSet() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge(
					$this->design_coverage(),
					$this->sized_layout_coverage(),
					$this->background_layout_coverage(),
					$this->viewport_contents_coverage(),
					$this->body_coverage(),
					$this->typography_coverage( 'header' ),
					$this->typography_coverage( 'body' ),
					$this->alignment_coverage( 'text_orientation' ),
					$this->new_tab_coverage()
				)
				->handled( [ 'title', 'url', 'header_level', 'image', 'alt', 'image_max_width', 'icon_placement', 'use_icon' ] )
				->handled( [ 'content_max_width' ], Declaration::RESPONSIVE )
				->merge( $this->text_shadow_coverage( 'header' ), $this->text_shadow_coverage( 'body' ) )
				->noted( [ 'font_icon', 'icon_color', 'use_circle', 'circle_color', 'use_circle_border', 'circle_border_color', 'use_icon_font_size', 'icon_font_size' ], 'icon font' )
				->noted( self::GRADIENT_SETTINGS, 'background gradient' )
				->meta( [ 'title_text' ], 'Divi 4.9.11 does not read it' ),
		];
	}

	/**
	 * Returns the blurb's image block, or an empty list.
	 *
	 * @param Node   $node Blurb node.
	 * @param string $url  Blurb link.
	 * @return array[]
	 */
	private function image( Node $node, string $url ): array {
		$src = $node->attr( 'image' );

		if ( '' === $src || $node->is_on( 'use_icon' ) ) {
			return [];
		}

		$is_top     = 'left' !== $node->attr( 'icon_placement', 'top' );
		$attributes = [
			'url'      => $src,
			'alt'      => $node->attr( 'alt' ),
			'sizeSlug' => 'full',
			'align'    => $is_top ? 'center' : '',
		];

		// Divi leaves 30px between an image on top and the blurb text.
		if ( $is_top ) {
			$attributes['style'] = [ 'spacing' => [ 'margin' => [ 'bottom' => self::IMAGE_GAP ] ] ];
		}

		$attributes = $this->with_attachment_id( $attributes, $src );

		$max_width = Values::css_length( $node->attr( 'image_max_width' ) );

		if ( '' !== $max_width ) {
			$attributes['width'] = $max_width;
		} elseif ( ! $is_top ) {
			$attributes['width'] = self::SIDE_IMAGE_WIDTH;
		}

		if ( '' !== $url ) {
			$attributes['href']            = self::url( $url );
			$attributes['linkDestination'] = 'custom';

			$attributes = $this->with_new_tab( $node, $attributes );
		}

		return [ Spec::block( 'core/image', $attributes ) ];
	}

	/**
	 * Returns the layout that limits the blurb content to its width.
	 *
	 * The width is `content_max_width`, with its tablet and phone values when
	 * responsive values are on, or Divi's 550px. A bare number is in pixels.
	 * The tablet and phone states apply at separate widths, so each one that
	 * differs from the desktop width is written, even when both are equal.
	 *
	 * @param Node $node Blurb node.
	 * @return array Group attributes: the layout, and the viewport layouts in the style.
	 */
	private function content_layout( Node $node ): array {
		$widths = array_map(
			fn( string $width ) => Values::css_length( $width ),
			Values::responsive( $node, 'content_max_width' )
		);

		$desktop = Values::is_length( $widths['desktop'] ) && 'auto' !== $widths['desktop'] ? $widths['desktop'] : self::CONTENT_WIDTH;

		$attributes = [
			'layout' => [
				'type'        => 'constrained',
				'contentSize' => $desktop,
			],
		];

		foreach ( [
			'tablet' => '@tablet',
			'phone'  => '@mobile',
		] as $viewport => $state ) {
			$width = $widths[ $viewport ];

			if ( ! Values::is_length( $width ) || 'auto' === $width || $width === $desktop ) {
				continue;
			}

			$attributes['style'][ $state ]['layout'] = [ 'contentSize' => $width ];
		}

		return $attributes;
	}
}
