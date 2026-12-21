<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Parser\Node;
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

	/**
	 * Divi switches the background color hover with the background group's
	 * switch, and every other hover value with its own switch.
	 *
	 * @return void
	 */
	public function test_hover_reads_the_divi_switch(): void {
		$background = new Node(
			'et_pb_text',
			[
				'background_color__hover'   => '#112233',
				'background__hover_enabled' => 'on|hover',
			]
		);
		$own_switch = new Node(
			'et_pb_text',
			[
				'background_color__hover'         => '#112233',
				'background_color__hover_enabled' => 'on|hover',
			]
		);
		$text       = new Node(
			'et_pb_text',
			[
				'text_text_color__hover'         => '#223344',
				'text_text_color__hover_enabled' => 'on|desktop',
			]
		);

		$this->assertSame( '#112233', Values::hover( $background, 'background_color' ) );
		$this->assertSame( '', Values::hover( $own_switch, 'background_color' ) );
		$this->assertSame( '#223344', Values::hover( $text, 'text_text_color' ) );
	}

	/**
	 * A button saved before Divi 3.16 keeps its hover value in
	 * `<name>_hover`, which Divi uses as it is.
	 *
	 * @return void
	 */
	public function test_button_hover_reads_the_legacy_value(): void {
		$legacy = new Node(
			'et_pb_button',
			[
				'button_bg_color_hover' => '#112233',
				'_builder_version'      => '3.15',
			]
		);
		$recent = new Node(
			'et_pb_button',
			[
				'button_bg_color_hover' => '#112233',
				'_builder_version'      => '3.16',
			]
		);

		$this->assertSame( '#112233', Values::button_hover( $legacy, 'button_bg_color' ) );
		$this->assertSame( '#112233', Values::button_hover( new Node( 'et_pb_button', [ 'button_bg_color_hover' => '#112233' ] ), 'button_bg_color' ) );
		$this->assertSame( '', Values::button_hover( $recent, 'button_bg_color' ) );
	}
}
