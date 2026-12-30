<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\BoxShadow;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Converts an image module, or a full-width image module, into an Image block.
 */
class Image extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$url = $node->attr( 'src' );

		if ( '' === $url ) {
			return [];
		}

		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'url'      => $url,
				'alt'      => $node->attr( 'alt' ),
				'title'    => $node->attr( 'title_text' ),
				'sizeSlug' => 'full',
			]
		);

		$attributes = $this->with_attachment_id( $attributes, $url );

		$link = self::url( $node->attr( 'url' ) );

		// Divi shows its hover overlay on a linked image or a lightbox image only.
		if ( $node->is_on( 'use_overlay' ) && ( $node->is_on( 'show_in_lightbox' ) || '' !== $link ) ) {
			$converter->note( $node->tag, 'not converted: image hover overlay' );
		}

		if ( $node->is_on( 'show_in_lightbox' ) ) {
			$attributes['lightbox'] = [ 'enabled' => true ];
		} elseif ( '' !== $link ) {
			$attributes['href']            = $link;
			$attributes['linkDestination'] = 'custom';

			$attributes = $this->with_new_tab( $node, $attributes );
		}

		$alignments = Values::responsive( $node, 'align' );
		$is_full    = 'et_pb_fullwidth_image' === $node->tag || $node->is_on( 'force_fullwidth' );
		$alignment  = $alignments['desktop'];

		// Core floats a left or right aligned image, and Divi does not: a right image sits in a flex Group, a left image needs nothing.
		$by_group = ! $is_full && ( 'right' === $alignment || self::has_viewport_alignment( $alignments ) );

		if ( $is_full ) {
			$attributes['width'] = '100%';
		} elseif ( ! $by_group && 'center' === $alignment ) {
			$attributes['align'] = $alignment;
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'background', 'padding', 'height' ], $converter );
		$attributes['style'] = $style->to_style();

		$shadow = BoxShadow::value( $node, $converter->presets );

		// Core puts the shadow on the img element, where an inner shadow does not show above the image.
		if ( str_starts_with( $shadow, 'inset ' ) ) {
			$converter->note( $node->tag, 'not converted: inner box shadow' );
		} elseif ( '' !== $shadow ) {
			$attributes['style']['shadow'] = $shadow;
		}

		$image = Spec::block( 'core/image', $attributes );

		if ( $by_group ) {
			$image = self::aligner( $image, $alignments );
		}

		// The module's background and padding surround the image, so they go on a wrapper.
		$wrapper = new StyleSet();
		$this->design( $node, $wrapper, $converter->presets, [ 'margin', 'border' ], $converter );

		$specs = $this->wrap( self::module_position( $node ), [ $image ], $wrapper );

		$specs[0]['attributes']['style'] = self::bottom_space( $node, $specs[0]['attributes']['style'] ?? [] );

		return $specs;
	}

	/**
	 * Whether the image has a different alignment on tablets or phones than
	 * on desktops.
	 *
	 * @param array{desktop: string, tablet: string, phone: string} $alignments Alignment per viewport.
	 * @return bool
	 */
	private static function has_viewport_alignment( array $alignments ): bool {
		$desktop = self::justify( $alignments['desktop'] );

		foreach ( [ 'tablet', 'phone' ] as $viewport ) {
			if ( '' !== $alignments[ $viewport ] && self::justify( $alignments[ $viewport ] ) !== $desktop ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the node that places the module with a width in its column.
	 *
	 * Divi centres an image module with a width (`margin: auto`), and the
	 * image alignment sets the margin on its side to 0, per viewport. The
	 * alignment is `left` when it is not set, so the image sits on the left.
	 * A module alignment (`module_alignment`) overrides both.
	 *
	 * @param Node $node Image node.
	 * @return Node
	 */
	private static function module_position( Node $node ): Node {
		foreach ( [ '', '_tablet', '_phone' ] as $suffix ) {
			if ( '' !== $node->attr( 'module_alignment' . $suffix ) ) {
				return $node;
			}
		}

		$position = clone $node;

		$position->attrs['module_alignment'] = self::justify( $node->attr( 'align' ) );

		foreach ( [ '_tablet', '_phone', '_last_edited' ] as $suffix ) {
			$position->attrs[ 'module_alignment' . $suffix ] = $node->attr( 'align' . $suffix );
		}

		return $position;
	}

	/**
	 * Returns a flex layout position for a Divi image alignment.
	 *
	 * @param string $alignment Divi alignment: `left`, `center`, `right` or empty.
	 * @return string
	 */
	private static function justify( string $alignment ): string {
		return in_array( $alignment, [ 'center', 'right' ], true ) ? $alignment : 'left';
	}

	/**
	 * Puts an image in a vertical flex Group that places it per viewport.
	 *
	 * Divi aligns the image in its module with `text-align` per viewport.
	 * The Image block has one alignment for all viewports, and a left or
	 * right Image block floats, so the Group places the image instead. The
	 * image's top margin moves to the Group, because a margin inside a flex
	 * container does not collapse with the space around it.
	 *
	 * @param array                                                 $image      Image block spec.
	 * @param array{desktop: string, tablet: string, phone: string} $alignments Alignment per viewport.
	 * @return array
	 */
	private static function aligner( array $image, array $alignments ): array {
		$desktop = self::justify( $alignments['desktop'] );
		$style   = [];

		foreach ( [
			'tablet' => '@tablet',
			'phone'  => '@mobile',
		] as $viewport => $state ) {
			$value = '' !== $alignments[ $viewport ] ? self::justify( $alignments[ $viewport ] ) : $desktop;

			if ( $value !== $desktop ) {
				$style[ $state ]['layout']['justifyContent'] = $value;
			}
		}

		foreach ( [ null, '@tablet', '@mobile' ] as $state ) {
			$own = null === $state ? ( $image['attributes']['style'] ?? [] ) : ( $image['attributes']['style'][ $state ] ?? [] );
			$top = $own['spacing']['margin']['top'] ?? null;

			if ( null === $top ) {
				continue;
			}

			if ( null === $state ) {
				$style['spacing']['margin']['top'] = $top;
				unset( $image['attributes']['style']['spacing']['margin']['top'] );
			} else {
				$style[ $state ]['spacing']['margin']['top'] = $top;
				unset( $image['attributes']['style'][ $state ]['spacing']['margin']['top'] );
			}
		}

		$image['attributes'] = Spec::clean( $image['attributes'] );

		return Spec::block(
			'core/group',
			[
				'layout' => [
					'type'           => 'flex',
					'orientation'    => 'vertical',
					'justifyContent' => $desktop,
				],
				'style'  => $style,
			],
			[ $image ]
		);
	}

	/**
	 * Adds Divi's space below the image to the outer block's style.
	 *
	 * With `show_bottom_space` off, Divi removes the module's bottom margin.
	 * On tablets and phones, on gives a 30px bottom margin and off removes
	 * it. Both override the module's own margin.
	 *
	 * @param Node  $node  Image node.
	 * @param array $style Style attribute of the outer block.
	 * @return array
	 */
	private static function bottom_space( Node $node, array $style ): array {
		$values = Values::responsive( $node, 'show_bottom_space' );
		$space  = [ 'desktop' => 'off' === $node->attr( 'show_bottom_space', 'on' ) ? '0' : '' ];

		foreach ( [ 'tablet', 'phone' ] as $viewport ) {
			$space[ $viewport ] = [
				'on'  => '30px',
				'off' => '0',
			][ $values[ $viewport ] ] ?? '';
		}

		$states = [
			'desktop' => null,
			'tablet'  => '@tablet',
			'phone'   => '@mobile',
		];

		foreach ( $states as $viewport => $state ) {
			if ( '' === $space[ $viewport ] || ( 'desktop' !== $viewport && $space[ $viewport ] === $space['desktop'] ) ) {
				continue;
			}

			if ( null === $state ) {
				$style['spacing']['margin']['bottom'] = $space[ $viewport ];
			} else {
				$style[ $state ]['spacing']['margin']['bottom'] = $space[ $viewport ];
			}
		}

		return $style;
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage(), $this->sized_layout_coverage(), $this->new_tab_coverage() )
				->handled( [ 'src', 'alt', 'title_text', 'url', 'show_in_lightbox', 'force_fullwidth' ] )
				->handled( [ 'align', 'show_bottom_space' ], Declaration::RESPONSIVE )
				->handled( [ 'sticky', 'always_center_on_mobile' ] )
				->handled( [ 'box_shadow_horizontal', 'box_shadow_vertical', 'box_shadow_blur', 'box_shadow_spread', 'box_shadow_color' ] )
				->partial( [ 'box_shadow_style', 'box_shadow_position' ], Declaration::DESKTOP, 'outer shadows; an inner shadow is noted' )
				->noted( [ 'use_overlay', 'overlay_icon_color', 'hover_overlay_color', 'hover_icon' ], 'image hover overlay' ),
		];
	}
}
