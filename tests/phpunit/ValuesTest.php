<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Styles\Values;
use WP_UnitTestCase;

/**
 * Tests the value helpers.
 */
class ValuesTest extends WP_UnitTestCase {

	/**
	 * Spacing adds px to plain numbers only.
	 *
	 * @return void
	 */
	public function test_spacing_adds_px_to_plain_numbers_only(): void {
		$sides = Values::spacing( '10|1e3| 5.5 |2em' );

		$this->assertSame( '10px', $sides['top'] );
		$this->assertSame( '1e3', $sides['right'] );
		$this->assertSame( '5.5px', $sides['bottom'] );
		$this->assertSame( '2em', $sides['left'] );
	}

	/**
	 * A unit is added to plain numbers only.
	 *
	 * @return void
	 */
	public function test_with_unit_adds_px_to_plain_numbers_only(): void {
		$this->assertSame( '12px', Values::with_unit( '12' ) );
		$this->assertSame( '-1.5px', Values::with_unit( '-1.5' ) );
		$this->assertSame( '1e3', Values::with_unit( '1e3' ) );
		$this->assertSame( '2', Values::with_unit( '2', true ) );
		$this->assertSame( '4px', Values::with_unit( '4', true ) );
	}

	/**
	 * A CSS length gets px when it is a bare number and is empty when unsafe.
	 *
	 * @return void
	 */
	public function test_css_length(): void {
		$this->assertSame( '100px', Values::css_length( '100' ) );
		$this->assertSame( '2.5em', Values::css_length( '2.5em' ) );
		$this->assertSame( 'auto', Values::css_length( 'auto' ) );
		$this->assertSame( '', Values::css_length( '90px;position:fixed' ) );
		$this->assertSame( '', Values::css_length( '1e3' ) );
		$this->assertSame( '', Values::css_length( '' ) );
	}
}
