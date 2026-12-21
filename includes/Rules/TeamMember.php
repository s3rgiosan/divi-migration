<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;
use S3S\WP\DiviMigration\Targets\Css;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a person module into a Group with the image, the name, the
 * position, the text and the social links.
 *
 * In a full-width, two-thirds or three-quarters column, the image sits left
 * of the text in a Columns block, which stacks on phones. In a narrower
 * column, or without text, the image sits above the text or alone. The image
 * is at most 320px wide, and 320px wide when its width is not known.
 */
class TeamMember extends Module implements Covered {

	/**
	 * Divi's maximum image width, in pixels.
	 */
	const IMAGE_WIDTH = 320;

	/**
	 * Divi's space right of an image beside the text.
	 */
	const IMAGE_GAP = '30px';

	/**
	 * Divi's space below an image above the text.
	 */
	const STACKED_IMAGE_GAP = '12px';

	/**
	 * Column types in which Divi puts the image beside the text.
	 */
	const SIDE_BY_SIDE_COLUMNS = [ '4_4', '2_3', '3_4' ];

	/**
	 * Divi's position color.
	 */
	const POSITION_COLOR = '#aaaaaa';

	/**
	 * Divi's space below the position.
	 */
	const POSITION_PADDING = '7px';

	/**
	 * Divi's social icon color.
	 */
	const ICON_COLOR = '#b2b2b2';

	/**
	 * Divi's social icon size, in pixels.
	 */
	const ICON_SIZE = 16;

	/**
	 * Divi's space between the social icons.
	 */
	const ICON_GAP = '15px';

	/**
	 * Divi's space above the social icons.
	 */
	const ICON_MARGIN = '20px';

	/**
	 * Social Icons sizes, in pixels.
	 */
	const ICON_SIZES = [
		'has-small-icon-size'  => 16,
		'has-normal-icon-size' => 24,
		'has-large-icon-size'  => 36,
		'has-huge-icon-size'   => 48,
	];

	/**
	 * Divi's social link settings, in Divi's order, mapped to Social Icon
	 * services.
	 */
	const SERVICES = [
		'facebook_url' => 'facebook',
		'twitter_url'  => 'x',
		'linkedin_url' => 'linkedin',
	];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$align = $this->alignment( $node, 'text_orientation', $converter )['desktop'];
		$text  = $this->description( $node, $converter, $align );
		$image = $this->image( $node );

		$this->note_unconverted( $node, $converter, 'Google+ link', [ 'google_url' ] );

		if ( [] === $image ) {
			$inner = $text;
		} elseif ( [] !== $text && $this->is_side_by_side( $converter ) ) {
			$inner = [
				Spec::block(
					'core/columns',
					[
						'style' => [
							'spacing' => [
								'blockGap' => [
									'top'  => self::STACKED_IMAGE_GAP,
									'left' => self::IMAGE_GAP,
								],
							],
						],
					],
					[
						Spec::block( 'core/column', [ 'width' => self::image_width( $node->attr( 'image_url' ), self::IMAGE_WIDTH . 'px' ) ], $image ),
						Spec::block( 'core/column', [], $text ),
					]
				),
			];
		} else {
			// The image sits above the text, or stands alone.
			if ( [] !== $text ) {
				$image[0]['attributes']['style']['spacing']['margin']['bottom'] = self::STACKED_IMAGE_GAP;
			}

			$width = self::image_width( $node->attr( 'image_url' ), self::IMAGE_WIDTH . 'px' );

			// A narrower image keeps its own width.
			if ( self::IMAGE_WIDTH . 'px' === $width ) {
				$image[0]['attributes']['width'] = $width;
			}

			$inner = [ ...$image, ...$text ];
		}

		if ( [] === $inner ) {
			return [];
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [], $converter );
		$this->background_layout( $node, $style, $converter->presets );

		return $this->wrap( $node, [ Spec::block( 'core/group', $this->group_attributes( $node, $style ), $inner ) ], new StyleSet() );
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
					$this->typography_coverage( 'position' ),
					$this->alignment_coverage( 'text_orientation' ),
					$this->alignment_coverage( 'header_text_align' ),
					$this->alignment_coverage( 'position_text_align' ),
					$this->alignment_coverage( 'body_text_align' )
				)
				->handled( [ 'name', 'position', 'image_url', 'header_level', 'facebook_url', 'twitter_url', 'linkedin_url', 'icon_color', 'link_option_url_new_window' ] )
				->partial( [ 'use_icon_font_size', 'icon_font_size' ], Declaration::DESKTOP, 'the nearest Social Icons size: 16, 24, 36 or 48px' )
				->partial( [ 'link_option_url' ], Declaration::DESKTOP, 'links the name and the image; Divi makes the whole module clickable' )
				->noted( [ 'google_url' ], 'Google+ link' ),
		];
	}

	/**
	 * Whether the module sits in a column in which Divi puts the image beside
	 * the text. A module outside a column has the full width.
	 *
	 * @param Converter $converter Converter.
	 * @return bool
	 */
	private function is_side_by_side( Converter $converter ): bool {
		$types = $converter->column_types();

		return [] === $types || in_array( end( $types ), self::SIDE_BY_SIDE_COLUMNS, true );
	}

	/**
	 * Returns the width of an image capped at Divi's 320px, from the width of
	 * its media library attachment, or the fallback when the width is not
	 * known.
	 *
	 * @param string $url      Image URL.
	 * @param string $fallback Width when the image is not an attachment with a width.
	 * @return string
	 */
	private static function image_width( string $url, string $fallback ): string {
		$attachment_id = attachment_url_to_postid( $url );
		$metadata      = $attachment_id > 0 ? wp_get_attachment_metadata( $attachment_id ) : false;
		$width         = is_array( $metadata ) && isset( $metadata['width'] ) && is_numeric( $metadata['width'] ) ? (int) $metadata['width'] : 0;

		return $width > 0 ? min( $width, self::IMAGE_WIDTH ) . 'px' : $fallback;
	}

	/**
	 * Returns the module link, or an empty string.
	 *
	 * @param Node $node Module node.
	 * @return string
	 */
	private static function link( Node $node ): string {
		return self::url( $node->attr( 'link_option_url' ) );
	}

	/**
	 * Returns the image, centered and linked to the module link, or an empty
	 * list. Divi uses the name as its alternative text.
	 *
	 * @param Node $node Module node.
	 * @return array[]
	 */
	private function image( Node $node ): array {
		$url = $node->attr( 'image_url' );

		if ( '' === $url ) {
			return [];
		}

		$attributes = [
			'url'      => $url,
			'alt'      => $node->attr( 'name' ),
			'sizeSlug' => 'full',
			'align'    => 'center',
		];

		$link = self::link( $node );

		if ( '' !== $link ) {
			$attributes['href']            = $link;
			$attributes['linkDestination'] = 'custom';

			if ( $node->is_on( 'link_option_url_new_window' ) ) {
				$attributes['linkTarget'] = '_blank';
				$attributes['rel']        = 'noopener';
			}
		}

		return [ Spec::block( 'core/image', $this->with_attachment_id( $attributes, $url ) ) ];
	}

	/**
	 * Returns the text Group: the name, the position, the text and the
	 * social links, or an empty list when there is none.
	 *
	 * @param Node      $node      Module node.
	 * @param Converter $converter Converter.
	 * @param string    $align     Text alignment, or an empty string.
	 * @return array[]
	 */
	private function description( Node $node, Converter $converter, string $align ): array {
		$presets = $converter->presets;
		$blocks  = [];

		$name = $node->attr( 'name' );

		if ( '' !== $name ) {
			$heading_style = new StyleSet();
			$this->typography( $node, 'header', $heading_style, $presets );
			$heading_style->set_value( [ 'typography', 'textAlign' ], $this->text_align( $node, 'header_text_align', $align, $converter ) );

			$content = esc_html( $name );
			$link    = self::link( $node );

			if ( '' !== $link ) {
				$target  = $node->is_on( 'link_option_url_new_window' ) ? ' target="_blank" rel="noopener"' : '';
				$content = sprintf( '<a href="%s"%s>%s</a>', esc_attr( $link ), $target, $content );
			}

			$blocks[] = $this->heading_block( $content, $this->heading_level( $node, 'header_level', 4 ), $heading_style );
		}

		$position = $node->attr( 'position' );

		if ( '' !== $position ) {
			$position_style = new StyleSet();
			$position_style->set_value( [ 'color', 'text' ], $presets->color( self::POSITION_COLOR ) );
			$position_style->set_value( [ 'spacing', 'padding', 'bottom' ], self::POSITION_PADDING );
			$this->typography( $node, 'position', $position_style, $presets );
			$position_style->set_value( [ 'typography', 'textAlign' ], $this->text_align( $node, 'position_text_align', $align, $converter ) );

			$blocks[] = Spec::block(
				'core/paragraph',
				[
					'content' => esc_html( $position ),
					'style'   => $position_style->to_style(),
				]
			);
		}

		$variants = $this->viewport_contents( $node );

		if ( [] !== $variants ) {
			$body_style = new StyleSet();
			$this->typography( $node, 'body', $body_style, $presets );

			// The text settings go on a Group, so the lists and headings in the text get them too.
			$body_align = $this->text_align( $node, 'body_text_align', $align, $converter );
			$apply      = '' !== $body_align ? [ 'core/paragraph' => [ 'style' => [ 'typography' => [ 'textAlign' => $body_align ] ] ] ] : [];
			$build      = fn( string $body ) => $body_style->is_empty()
				? [ Spec::raw( wpautop( $body ), $apply ) ]
				: [
					Spec::block(
						'core/group',
						[
							'layout' => [ 'type' => 'default' ],
							'style'  => $body_style->to_style(),
						],
						[ Spec::raw( wpautop( $body ), $apply ) ]
					),
				];

			array_push( $blocks, ...$this->variant_blocks( $variants, $build ) );
		}

		array_push( $blocks, ...$this->social_links( $node, $converter, $align ) );

		if ( [] === $blocks ) {
			return [];
		}

		return [
			Spec::block(
				'core/group',
				[
					'className' => $converter->settings->class_name( 'text' ),
					'layout'    => [ 'type' => 'default' ],
				],
				$blocks
			),
		];
	}

	/**
	 * Returns the Social Icons block of the module's links, or an empty list.
	 *
	 * The icons show as logos only, in Divi's gray or the module's icon
	 * color, at the Social Icons size nearest the module's icon size.
	 *
	 * @param Node      $node      Module node.
	 * @param Converter $converter Converter.
	 * @param string    $align     Text alignment, or an empty string.
	 * @return array[]
	 */
	private function social_links( Node $node, Converter $converter, string $align ): array {
		$links = [];

		foreach ( self::SERVICES as $attribute => $service ) {
			$url = self::url( $node->attr( $attribute ) );

			if ( '' !== $url ) {
				$links[] = Spec::block(
					'core/social-link',
					[
						'url'     => $url,
						'service' => $service,
					]
				);
			}
		}

		if ( [] === $links ) {
			return [];
		}

		$color  = $node->attr( 'icon_color', self::ICON_COLOR );
		$preset = $converter->presets->color( $color );

		// A transparent color hides the icons, so they take Divi's gray.
		if ( '' === $preset ) {
			$color  = self::ICON_COLOR;
			$preset = $converter->presets->color( $color );
		}

		$attributes = [
			'className'      => 'is-style-logos-only',
			'size'           => self::icon_size( $node ),
			'iconColorValue' => $color,
			'layout'         => [
				'type'           => 'flex',
				'justifyContent' => in_array( $align, [ 'center', 'right' ], true ) ? $align : '',
			],
			'style'          => [
				'spacing' => [
					'blockGap' => [ 'left' => self::ICON_GAP ],
					'margin'   => [ 'top' => self::ICON_MARGIN ],
				],
			],
		];

		if ( str_starts_with( $preset, Css::PRESET_PREFIX ) ) {
			$attributes['iconColor'] = substr( $preset, strlen( Css::PRESET_PREFIX ) );
		} else {
			$attributes['customIconColor'] = $color;
		}

		return [ Spec::block( 'core/social-links', $attributes, $links ) ];
	}

	/**
	 * Returns the Social Icons size class nearest the module's icon size:
	 * Divi's 16px, or `icon_font_size` in pixels when `use_icon_font_size`
	 * is on.
	 *
	 * @param Node $node Module node.
	 * @return string
	 */
	private static function icon_size( Node $node ): string {
		$size = self::ICON_SIZE;

		if ( $node->is_on( 'use_icon_font_size' ) ) {
			$value = Values::with_unit( $node->attr( 'icon_font_size' ) );

			$found = preg_match( '/^(\d*\.?\d+)px$/', $value, $matches );

			if ( 1 === $found ) {
				$size = (float) $matches[1];
			}
		}

		$nearest = '';
		$best    = INF;

		foreach ( self::ICON_SIZES as $class_name => $pixels ) {
			$distance = abs( $pixels - $size );

			if ( $distance < $best ) {
				$nearest = $class_name;
				$best    = $distance;
			}
		}

		return $nearest;
	}
}
