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
 * Converts a map module, or a full-width map module, into an OpenStreetMap
 * map: an iframe in a Custom HTML block.
 *
 * Divi shows a Google map at the module's center and zoom, with a marker
 * for each pin. The OpenStreetMap embed shows a bounding box and one
 * marker. The box is the area around Divi's center that Divi shows at its
 * zoom, and the marker is on the first pin.
 *
 * The iframe fills a vertical flex Group whose minimum height is Divi's
 * map height for each viewport.
 *
 * A Custom HTML block keeps the iframe only when the post author has the
 * `unfiltered_html` capability. Without it, WordPress removes the iframe
 * when the post is saved.
 */
class Map extends Module implements Covered {

	/**
	 * Tag of a pin inside the module.
	 */
	const PIN_TAG = 'et_pb_map_pin';

	/**
	 * Address of the OpenStreetMap embed.
	 */
	const EMBED_URL = 'https://www.openstreetmap.org/export/embed.html';

	/**
	 * Divi's zoom level.
	 */
	const ZOOM = 18;

	/**
	 * Divi's map height on desktops, as pairs of a column type and a height
	 * in pixels, in the order of Divi's style sheet: a later rule wins when
	 * the module sits in nested columns. A module outside these columns is
	 * 440px high.
	 */
	const COLUMN_HEIGHTS = [
		[ '2_3', 400 ],
		[ '1_2', 280 ],
		[ '3_5', 280 ],
		[ '3_8', 280 ],
		[ '1_3', 230 ],
		[ '2_5', 230 ],
		[ '1_4', 230 ],
		[ '1_5', 230 ],
		[ '1_6', 230 ],
	];

	/**
	 * Divi's map height on desktops outside the columns above.
	 */
	const HEIGHT = 440;

	/**
	 * Divi's map height from 768px to 980px.
	 */
	const HEIGHT_TABLET = 350;

	/**
	 * Divi's map height at 479px and below. From 480px to 767px, Divi
	 * shows the map 220px high.
	 */
	const HEIGHT_PHONE = 200;

	/**
	 * Width of the world in pixels at zoom level 0 in Google Maps, which
	 * doubles at each zoom level.
	 */
	const WORLD_SIZE = 256;

	/**
	 * Highest latitude of the Web Mercator projection.
	 */
	const MAX_LATITUDE = 85.0511287798;

	/**
	 * Share of the map height that the bounding box covers. The embed fits
	 * the box into the iframe, and a box a little smaller than the map keeps
	 * the fitted zoom at Divi's zoom when the embed rounds it.
	 */
	const BOX_SHARE = 0.9;

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$pins   = array_values( array_filter( $node->children, fn( Node $child ) => self::PIN_TAG === $child->tag ) );
		$marker = [] !== $pins ? self::location( $pins[0]->attr( 'pin_address_lat' ), $pins[0]->attr( 'pin_address_lng' ) ) : null;
		$center = self::location( $node->attr( 'address_lat' ), $node->attr( 'address_lng' ) ) ?? $marker;

		if ( null === $center ) {
			$converter->note( $node->tag, 'not converted: map without a location' );
			return [];
		}

		$this->notes( $node, $pins, $converter );

		$heights = $this->heights( $node, $converter->column_types() );
		$zoom    = (int) $node->attr( 'zoom_level', (string) self::ZOOM );
		$box     = self::bounding_box( $center[0], $center[1], max( 0, min( 22, $zoom ) ), self::BOX_SHARE * $heights['size'] );
		$query   = 'bbox=' . implode( ',', array_map( fn( float $value ) => self::number( $value ), $box ) ) . '&layer=mapnik';

		if ( null !== $marker ) {
			$query .= '&marker=' . self::number( $marker[0] ) . ',' . self::number( $marker[1] );
		}

		$iframe = sprintf(
			'<iframe src="%s" title="%s" loading="lazy" style="display:block;width:100%%;min-height:0;flex:1 1 0;border:0"></iframe>',
			esc_url( self::EMBED_URL . '?' . $query ),
			esc_attr( $this->title( $node, $pins ) )
		);

		$map_style = new StyleSet();
		$map_style->set( [ 'dimensions', 'minHeight' ], $heights['viewports'] );

		$map = Spec::block(
			'core/group',
			[
				'layout' => [
					'type'           => 'flex',
					'orientation'    => 'vertical',
					'justifyContent' => 'stretch',
					'flexWrap'       => 'nowrap',
				],
				'style'  => $map_style->to_style(),
			],
			[ Spec::block( 'core/html', [ 'content' => $iframe ] ) ]
		);

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'height' ], $converter );

		return $this->wrap( $node, [ $map ], $style, $this->common_attributes( $node ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag          => $this->common_coverage()
				->merge( $this->design_coverage( [ 'height' ] ), $this->sized_layout_coverage() )
				->handled( [ 'address_lat', 'address_lng', 'zoom_level' ] )
				->handled( [ 'height' ], Declaration::RESPONSIVE )
				->partial( [ 'address' ], Declaration::DESKTOP, 'the iframe title; the map uses address_lat and address_lng' )
				->ignored( [ 'google_api_key' ], 'the OpenStreetMap embed needs no key' )
				->noted( [ 'min_height', 'max_height' ], 'map minimum and maximum height' )
				->noted( [ 'mouse_wheel', 'mobile_dragging' ], 'map controls' )
				->noted( [ 'use_grayscale_filter', 'grayscale_filter_amount' ], 'grayscale filter' ),
			self::PIN_TAG => ( new Declaration() )
				->handled( [ 'pin_address_lat', 'pin_address_lng' ], Declaration::DESKTOP )
				->ignored( [ 'pin_address' ], 'the address text; the marker uses pin_address_lat and pin_address_lng' )
				->ignored( [ 'zoom_level' ], 'Divi does not read it' )
				->partial( [ 'title' ], Declaration::DESKTOP, 'the iframe title when the map has no address' )
				->noted( [ 'content' ], 'pin text' ),
		];
	}

	/**
	 * Adds the report notes for the settings the embed cannot show.
	 *
	 * @param Node      $node      Map node.
	 * @param Node[]    $pins      Pin nodes.
	 * @param Converter $converter Converter, for the report.
	 * @return void
	 */
	private function notes( Node $node, array $pins, Converter $converter ): void {
		if ( count( $pins ) > 1 ) {
			$converter->note( $node->tag, 'not converted: map pins after the first' );
		}

		foreach ( $pins as $pin ) {
			if ( '' !== trim( $pin->attr( 'title' ) ) || '' !== trim( $pin->content ) ) {
				$converter->note( $node->tag, 'not converted: pin title and text' );
				break;
			}
		}

		// Divi turns both controls on by default.
		if ( 'off' === $node->attr( 'mouse_wheel' ) || 'off' === $node->attr( 'mobile_dragging' ) ) {
			$converter->note( $node->tag, 'not converted: map controls' );
		}

		if ( $node->is_on( 'use_grayscale_filter' ) && 0 !== (int) $node->attr( 'grayscale_filter_amount' ) ) {
			$converter->note( $node->tag, 'not converted: grayscale filter' );
		}

		$this->note_unconverted( $node, $converter, 'map minimum and maximum height', [ 'min_height', 'max_height' ] );
	}

	/**
	 * Returns the map height per viewport, and the desktop height in pixels
	 * for the bounding box.
	 *
	 * Divi prints the module's height without a media query, so a desktop
	 * height applies on every viewport that has no height of its own.
	 * Without a height, Divi's defaults apply: by column on desktops, 350px
	 * on tablets and 200px on phones.
	 *
	 * @param Node     $node  Map node.
	 * @param string[] $types Column types, innermost last.
	 * @return array{viewports: array{desktop: string, tablet: string, phone: string}, size: float}
	 */
	private function heights( Node $node, array $types ): array {
		$default = self::HEIGHT;

		foreach ( self::COLUMN_HEIGHTS as [ $type, $height ] ) {
			if ( in_array( $type, $types, true ) ) {
				$default = $height;
			}
		}

		$set     = array_map( fn( string $value ) => Values::is_length( $value ) && 'auto' !== $value ? ( is_numeric( $value ) ? $value . 'px' : $value ) : '', Values::responsive( $node, 'height' ) );
		$desktop = '' !== $set['desktop'] ? $set['desktop'] : $default . 'px';
		$tablet  = '' !== $set['tablet'] ? $set['tablet'] : ( '' !== $set['desktop'] ? $set['desktop'] : self::HEIGHT_TABLET . 'px' );
		$phone   = '' !== $set['phone'] ? $set['phone'] : ( '' !== $set['tablet'] || '' !== $set['desktop'] ? $tablet : self::HEIGHT_PHONE . 'px' );

		return [
			'viewports' => [
				'desktop' => $desktop,
				'tablet'  => $tablet,
				'phone'   => $phone,
			],
			'size'      => str_ends_with( $desktop, 'px' ) && is_numeric( substr( $desktop, 0, -2 ) ) ? (float) substr( $desktop, 0, -2 ) : (float) $default,
		];
	}

	/**
	 * Returns the iframe title: the module's address, the first pin's
	 * title, or "Map".
	 *
	 * @param Node   $node Map node.
	 * @param Node[] $pins Pin nodes.
	 * @return string
	 */
	private function title( Node $node, array $pins ): string {
		$address = trim( $node->attr( 'address' ) );

		if ( '' !== $address ) {
			return $address;
		}

		$pin_title = [] !== $pins ? trim( $pins[0]->attr( 'title' ) ) : '';

		return '' !== $pin_title ? $pin_title : __( 'Map', 'divi-migration' );
	}

	/**
	 * Returns a latitude and longitude, or null when either is not a number.
	 * Divi accepts a decimal comma and strips quote entities from pins.
	 *
	 * @param string $lat Latitude.
	 * @param string $lng Longitude.
	 * @return array{0: float, 1: float}|null
	 */
	private static function location( string $lat, string $lng ): ?array {
		$values = array_map( fn( string $value ) => trim( str_replace( [ ',', '&#8221;', '&#8243;' ], [ '.', '', '' ], $value ) ), [ $lat, $lng ] );

		if ( ! is_numeric( $values[0] ) || ! is_numeric( $values[1] ) ) {
			return null;
		}

		return [ (float) $values[0], (float) $values[1] ];
	}

	/**
	 * Returns the bounding box of a square map around a center, at a Google
	 * Maps zoom level, as west, south, east and north in degrees.
	 *
	 * At zoom level `z`, the world is `256 × 2^z` pixels wide. Half the side
	 * of the square, `s / 2` pixels, is `(s / 2) × 360 / (256 × 2^z)`
	 * degrees of longitude. Latitudes use the Web Mercator `y`, which is
	 * `ln(tan(π/4 + φ/2))`: the box spans `(s / 2) × 2π / (256 × 2^z)`
	 * above and below the center's `y`, and `φ = 2 × atan(e^y) − π/2`
	 * turns each edge back into a latitude.
	 *
	 * @param float $lat  Center latitude.
	 * @param float $lng  Center longitude.
	 * @param int   $zoom Zoom level.
	 * @param float $size Side of the square, in pixels.
	 * @return float[]
	 */
	public static function bounding_box( float $lat, float $lng, int $zoom, float $size ): array {
		$world = self::WORLD_SIZE * 2 ** $zoom;
		$half  = $size / 2;
		$lat   = max( -self::MAX_LATITUDE, min( self::MAX_LATITUDE, $lat ) );

		$lng_span = $half * 360 / $world;
		$y        = log( tan( M_PI / 4 + deg2rad( $lat ) / 2 ) );
		$y_span   = $half * 2 * M_PI / $world;
		$south    = rad2deg( 2 * atan( exp( $y - $y_span ) ) - M_PI / 2 );
		$north    = rad2deg( 2 * atan( exp( $y + $y_span ) ) - M_PI / 2 );

		return [
			max( -180.0, $lng - $lng_span ),
			max( -self::MAX_LATITUDE, $south ),
			min( 180.0, $lng + $lng_span ),
			min( self::MAX_LATITUDE, $north ),
		];
	}

	/**
	 * Returns a coordinate with at most six decimals, about 10cm.
	 *
	 * @param float $value Coordinate.
	 * @return string
	 */
	private static function number( float $value ): string {
		$number = rtrim( rtrim( sprintf( '%.6F', $value ), '0' ), '.' );

		return '-0' === $number ? '0' : $number;
	}
}
