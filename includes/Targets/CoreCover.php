<?php

namespace S3S\WP\DiviMigration\Targets;

use S3S\WP\DiviMigration\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Core blocks without a carousel: each slide becomes a Cover block in a
 * group.
 *
 * Every slide keeps its background and content, and the slides show one
 * below the other. Core blocks have no arrows, dots or autoplay. The group
 * has the class `is-divi-slider`: the theme kit removes core's minimum cover
 * height and makes every cover as tall as the tallest slide, as Divi does.
 */
class CoreCover implements CarouselTarget {

	/**
	 * Classes of the group that holds the covers. The theme kit styles them.
	 */
	const CLASS_NAMES = 'is-divi-slider';

	/**
	 * Background position keywords, mapped to Cover focal point coordinates.
	 */
	const FOCAL_POINTS = [
		'left'   => 0,
		'top'    => 0,
		'center' => 0.5,
		'right'  => 1,
		'bottom' => 1,
	];

	/**
	 * {@inheritDoc}
	 */
	public function blocks(): array {
		return [ 'core/cover', 'core/group' ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function build( CarouselData $carousel ): array {
		$covers = [];

		foreach ( $carousel->slides as $slide ) {
			$covers[] = $this->cover( $slide, $carousel->height );
		}

		$attributes = array_merge(
			$carousel->attributes,
			[
				'align'     => $carousel->fullwidth ? 'full' : '',
				'layout'    => [ 'type' => 'default' ],
				'className' => trim( self::CLASS_NAMES . ' ' . ( $carousel->attributes['className'] ?? '' ) ),
			]
		);

		return [ Spec::block( 'core/group', $attributes, $covers ) ];
	}

	/**
	 * Converts a CSS background position, such as `right center`, into a focal point.
	 *
	 * @param string $position Background position keywords.
	 * @return array{x: float, y: float}|null
	 */
	public static function focal_point( string $position ): ?array {
		$parts = explode( ' ', trim( $position ) );
		$count = count( $parts );

		if ( 2 !== $count || ! isset( self::FOCAL_POINTS[ $parts[0] ], self::FOCAL_POINTS[ $parts[1] ] ) ) {
			return null;
		}

		return [
			'x' => self::FOCAL_POINTS[ $parts[0] ],
			'y' => self::FOCAL_POINTS[ $parts[1] ],
		];
	}

	/**
	 * Returns the Cover attribute of an overlay color: `overlayColor` for a
	 * preset reference, `customOverlayColor` for any other color.
	 *
	 * @param string $color Preset reference or CSS color.
	 * @return array<string, string>
	 */
	private static function overlay_color( string $color ): array {
		return str_starts_with( $color, Css::PRESET_PREFIX )
			? [ 'overlayColor' => substr( $color, strlen( Css::PRESET_PREFIX ) ) ]
			: [ 'customOverlayColor' => $color ];
	}

	/**
	 * Returns the Cover spec for one slide.
	 *
	 * @param Slide  $slide  Slide.
	 * @param string $height Minimum height (CSS length), or an empty string.
	 * @return array
	 */
	private function cover( Slide $slide, string $height ): array {
		$attributes = array_merge(
			$slide->attributes,
			[
				'align'           => 'full',
				'contentPosition' => 'center center',
				'style'           => $slide->style,
			]
		);

		$image = $slide->background['image'] ?? '';
		$color = $slide->background['color'] ?? '';

		$overlay = $slide->background['overlay'] ?? '';

		if ( '' !== $image ) {
			$attributes['url']      = $image;
			$attributes['dimRatio'] = 0;

			// The overlay color holds its own opacity, so it covers the image in full.
			if ( '' !== $overlay ) {
				$attributes             = array_merge( $attributes, self::overlay_color( $overlay ) );
				$attributes['dimRatio'] = 100;
			}

			if ( ! empty( $slide->background['id'] ) ) {
				$attributes['id'] = $slide->background['id'];
			}

			$focal_point = self::focal_point( $slide->background['position'] ?? '' );

			if ( null !== $focal_point ) {
				$attributes['focalPoint'] = $focal_point;
			}
		} elseif ( '' !== $color ) {
			$attributes['dimRatio'] = 100;
			$attributes             = array_merge( $attributes, self::overlay_color( $color ) );
		}

		$found = preg_match( '/^(\d*\.?\d+)(px|vh|vw|em|rem|%)$/', $height, $matches );

		// A zero height sets no minimum height.
		if ( 1 === $found && (float) $matches[1] > 0 ) {
			$attributes['minHeight']     = (float) $matches[1];
			$attributes['minHeightUnit'] = $matches[2];
		}

		return Spec::block( 'core/cover', $attributes, $slide->blocks );
	}
}
