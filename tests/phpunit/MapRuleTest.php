<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Rules\Map;

/**
 * Tests the map rule: an OpenStreetMap iframe in a Custom HTML block, in a
 * Group with Divi's map height.
 */
class MapRuleTest extends TestCase {

	/**
	 * Converts content and returns the specs and the report entries by tag.
	 *
	 * @param string $content Divi content.
	 * @return array{0: array, 1: array<string, string[]>}
	 */
	private function convert_map( string $content ): array {
		$converter = Converter::create();
		$specs     = $converter->convert_content( $content );

		return [ $specs, array_map( 'array_keys', $converter->report() ) ];
	}

	/**
	 * Returns the iframe `src` of a map, decoded.
	 *
	 * @param array $group Map Group spec.
	 * @return array<string, string> Query arguments.
	 */
	private function query( array $group ): array {
		$this->assertSame( 1, preg_match( '/src="([^"]+)"/', $group['innerBlocks'][0]['attributes']['content'], $match ) );

		$url = html_entity_decode( $match[1] );

		$this->assertStringStartsWith( 'https://www.openstreetmap.org/export/embed.html?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return $query;
	}

	/**
	 * A map with one pin becomes a Group with Divi's heights that holds an
	 * iframe with the bounding box around the center, the marker on the pin,
	 * a title and lazy loading.
	 *
	 * @return void
	 */
	public function test_map_with_one_pin(): void {
		[ $specs ] = $this->convert_map( '[et_pb_map address="Example Street 1" address_lat="38.7" address_lng="-9.14" zoom_level="15"][et_pb_map_pin pin_address_lat="38.71" pin_address_lng="-9.15"][/et_pb_map_pin][/et_pb_map]' );

		$this->assertCount( 1, $specs );

		$group = $specs[0];

		$this->assertSame( 'core/group', $group['name'] );
		$this->assertSame( 'vertical', $group['attributes']['layout']['orientation'] );
		$this->assertSame( 'stretch', $group['attributes']['layout']['justifyContent'] );
		$this->assertSame( '440px', $group['attributes']['style']['dimensions']['minHeight'] );
		$this->assertSame( '350px', $group['attributes']['style']['@tablet']['dimensions']['minHeight'] );
		$this->assertSame( '200px', $group['attributes']['style']['@mobile']['dimensions']['minHeight'] );
		$this->assertSame( 'core/html', $group['innerBlocks'][0]['name'] );

		$html = $group['innerBlocks'][0]['attributes']['content'];

		$this->assertStringContainsString( 'title="Example Street 1"', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );
		$this->assertStringContainsString( 'width:100%', $html );

		$query = $this->query( $group );
		$box   = array_map( 'floatval', explode( ',', $query['bbox'] ) );

		$this->assertSame( 'mapnik', $query['layer'] );
		$this->assertSame( '38.71,-9.15', $query['marker'] );
		$this->assertCount( 4, $box );
		$this->assertEqualsWithDelta( -9.14, ( $box[0] + $box[2] ) / 2, 0.000001 );
		$this->assertLessThan( 38.7, $box[1] );
		$this->assertGreaterThan( 38.7, $box[3] );
	}

	/**
	 * The bounding box spans the degrees that a square of the given side
	 * shows at a Google Maps zoom level: at zoom 0, 256 pixels are the
	 * whole world, 360 degrees of longitude.
	 *
	 * @return void
	 */
	public function test_bounding_box(): void {
		$world = Map::bounding_box( 0, 0, 0, 256 );

		$this->assertEqualsWithDelta( -180, $world[0], 0.000001 );
		$this->assertEqualsWithDelta( 180, $world[2], 0.000001 );
		$this->assertEqualsWithDelta( -85.0511287798, $world[1], 0.000001 );
		$this->assertEqualsWithDelta( 85.0511287798, $world[3], 0.000001 );

		// At zoom 10, 256 pixels are 360 / 1024 degrees of longitude.
		$box = Map::bounding_box( 0, 10, 10, 256 );

		$this->assertEqualsWithDelta( 360 / 1024, $box[2] - $box[0], 0.000001 );

		// At the equator, latitude and longitude spans are nearly equal.
		$this->assertEqualsWithDelta( $box[2] - $box[0], $box[3] - $box[1], 0.0001 );
	}

	/**
	 * A map with several pins marks the first pin, and the report notes the
	 * other pins, the pin text, the controls and the grayscale filter.
	 *
	 * @return void
	 */
	public function test_map_with_several_pins(): void {
		[ $specs, $notes ] = $this->convert_map( '[et_pb_map address_lat="38.7" address_lng="-9.14" mouse_wheel="off" use_grayscale_filter="on" grayscale_filter_amount="50"][et_pb_map_pin title="One" pin_address_lat="38,71" pin_address_lng="-9,15"]<p>Lorem</p>[/et_pb_map_pin][et_pb_map_pin title="Two" pin_address_lat="38.72" pin_address_lng="-9.16"][/et_pb_map_pin][/et_pb_map]' );

		$this->assertSame( '38.71,-9.15', $this->query( $specs[0] )['marker'] );

		$this->assertContains( 'not converted: map pins after the first', $notes['et_pb_map'] );
		$this->assertContains( 'not converted: pin title and text', $notes['et_pb_map'] );
		$this->assertContains( 'not converted: map controls', $notes['et_pb_map'] );
		$this->assertContains( 'not converted: grayscale filter', $notes['et_pb_map'] );

		// Without an address, the first pin's title is the iframe title.
		$this->assertStringContainsString( 'title="One"', $specs[0]['innerBlocks'][0]['attributes']['content'] );
	}

	/**
	 * Without a center, the map centers on the first pin. Without a center
	 * and pins, the module is dropped and the report notes it.
	 *
	 * @return void
	 */
	public function test_map_location(): void {
		[ $specs ] = $this->convert_map( '[et_pb_map][et_pb_map_pin pin_address_lat="10" pin_address_lng="20"][/et_pb_map_pin][/et_pb_map]' );

		$query = $this->query( $specs[0] );
		$box   = array_map( 'floatval', explode( ',', $query['bbox'] ) );

		$this->assertEqualsWithDelta( 20, ( $box[0] + $box[2] ) / 2, 0.000001 );
		$this->assertStringContainsString( 'title="Map"', $specs[0]['innerBlocks'][0]['attributes']['content'] );

		[ $empty, $notes ] = $this->convert_map( '[et_pb_map][/et_pb_map]' );

		$this->assertSame( [], $empty );
		$this->assertContains( 'not converted: map without a location', $notes['et_pb_map'] );
	}

	/**
	 * The map height comes from the module's height, which applies on every
	 * viewport without a height of its own, or from Divi's column defaults.
	 *
	 * @return void
	 */
	public function test_map_heights(): void {
		[ $set ] = $this->convert_map( '[et_pb_map address_lat="1" address_lng="2" height="300px" module_class="lorem"][/et_pb_map]' );

		// The module class goes on a Group around the map.
		$this->assertSame( 'lorem', $set[0]['attributes']['className'] );

		$map = $set[0]['innerBlocks'][0];

		$this->assertSame( '300px', $map['attributes']['style']['dimensions']['minHeight'] );
		$this->assertArrayNotHasKey( '@tablet', $map['attributes']['style'] );
		$this->assertArrayNotHasKey( '@mobile', $map['attributes']['style'] );

		[ $responsive ] = $this->convert_map( '[et_pb_map address_lat="1" address_lng="2" height="300px" height_tablet="250px" height_last_edited="on|tablet"][/et_pb_map]' );

		// The phone inherits the tablet height.
		$this->assertSame( '250px', $responsive[0]['attributes']['style']['@tablet']['dimensions']['minHeight'] );
		$this->assertSame( '250px', $responsive[0]['attributes']['style']['@mobile']['dimensions']['minHeight'] );

		[ $column ] = $this->convert_map( '[et_pb_row][et_pb_column type="1_2"][et_pb_map address_lat="1" address_lng="2"][/et_pb_map][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_row]' );

		$groups  = $this->find( $column, 'core/group' );
		$heights = array_filter( array_map( fn( array $spec ) => $spec['attributes']['style']['dimensions']['minHeight'] ?? '', $groups ) );

		$this->assertContains( '280px', $heights );
	}

	/**
	 * A full-width map uses the same rule.
	 *
	 * @return void
	 */
	public function test_fullwidth_map(): void {
		[ $specs ] = $this->convert_map( '[et_pb_fullwidth_map address_lat="1" address_lng="2"][/et_pb_fullwidth_map]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( '440px', $specs[0]['attributes']['style']['dimensions']['minHeight'] );
	}

	/**
	 * The coverage declares the map and pin settings.
	 *
	 * @return void
	 */
	public function test_coverage(): void {
		$coverage = ( new Map() )->coverage( 'et_pb_map' );

		$this->assertArrayHasKey( 'et_pb_map_pin', $coverage );
		$this->assertSame( Declaration::HANDLED, $coverage['et_pb_map']->status( 'zoom_level', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $coverage['et_pb_map']->status( 'height', 'phone' )['status'] );
		$this->assertSame( Declaration::NOTED, $coverage['et_pb_map']->status( 'use_grayscale_filter', 'desktop' )['status'] );
		$this->assertSame( Declaration::PARTIAL, $coverage['et_pb_map_pin']->status( 'title', 'desktop' )['status'] );
	}

	/**
	 * Returns every spec with a block name, at any depth.
	 *
	 * @param array  $specs Block specs.
	 * @param string $name  Block name.
	 * @return array[]
	 */
	private function find( array $specs, string $name ): array {
		$found = [];

		foreach ( $specs as $spec ) {
			if ( ( $spec['name'] ?? '' ) === $name ) {
				$found[] = $spec;
			}

			$found = array_merge( $found, $this->find( $spec['innerBlocks'] ?? [], $name ) );
		}

		return $found;
	}
}
