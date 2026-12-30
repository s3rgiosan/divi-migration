<?php

namespace S3S\WP\DiviMigration\Targets;

use S3S\WP\DiviMigration\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Outstand Carousel: a carousel that fades between its slides, with arrows and
 * dots. It goes from the last slide to the first one.
 */
class OutstandCarousel implements CarouselTarget {

	/**
	 * Duration of Divi's fade between slides, in milliseconds.
	 */
	const SPEED = 700;

	/**
	 * Icons and icon size of Divi's arrows.
	 */
	const ARROWS = [
		'previousIcon' => 'core/chevron-left',
		'nextIcon'     => 'core/chevron-right',
		'iconSize'     => 48,
	];

	/**
	 * {@inheritDoc}
	 */
	public function blocks(): array {
		return [
			'outstand/carousel',
			'outstand/slides',
			'outstand/slide',
			'outstand/carousel-navigation',
			'outstand/carousel-pagination',
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function build( CarouselData $carousel ): array {
		$slides = array_map( [ $this, 'slide' ], $carousel->slides );
		$inner  = [ Spec::block( 'outstand/slides', [], $slides ) ];
		$count  = count( $slides );

		if ( $carousel->arrows && $count > 1 ) {
			$inner[] = Spec::block( 'outstand/carousel-navigation', array_merge( self::ARROWS, [ 'style' => [ 'color' => [ 'text' => $carousel->arrow_color ] ] ] ) );
		}

		if ( $carousel->dots && $count > 1 ) {
			$inner[] = Spec::block( 'outstand/carousel-pagination', [ 'style' => [ 'color' => [ 'text' => $carousel->dot_color ] ] ] );
		}

		$attributes = array_merge(
			$carousel->attributes,
			[
				'type'         => 'fade',
				'rewind'       => true,
				'speed'        => self::SPEED,
				'height'       => $carousel->height,
				'autoplay'     => $carousel->autoplay,
				'interval'     => $carousel->interval,
				'pauseOnHover' => $carousel->pause_on_hover,
				'align'        => $carousel->fullwidth ? 'full' : '',
			]
		);

		// With an aspect ratio, the block fits each slide's image to the slide width and height.
		if ( '' !== $carousel->aspect_ratio ) {
			$attributes['aspectRatio'] = $carousel->aspect_ratio;
		}

		return [ Spec::block( 'outstand/carousel', $attributes, $inner ) ];
	}

	/**
	 * Returns the spec for one slide: a vertical flex container with the
	 * slide's background styles, per viewport and on hover, and content.
	 *
	 * @param Slide $slide Slide.
	 * @return array
	 */
	private function slide( Slide $slide ): array {
		$style = array_replace_recursive( $slide->style, $slide->background_style );

		$attributes = array_merge(
			$slide->attributes,
			[
				'layout' => [
					'type'              => 'flex',
					'orientation'       => 'vertical',
					'justifyContent'    => 'center',
					'verticalAlignment' => 'center',
				],
				'style'  => $style,
			]
		);

		return Spec::block( 'outstand/slide', $attributes, $slide->blocks );
	}
}
