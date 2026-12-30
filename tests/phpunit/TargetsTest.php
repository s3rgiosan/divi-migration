<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Targets\CarouselData;
use S3S\WP\DiviMigration\Targets\CoreCover;
use S3S\WP\DiviMigration\Targets\CoreTable;
use S3S\WP\DiviMigration\Targets\FlexibleTable;
use S3S\WP\DiviMigration\Targets\OutstandCarousel;
use S3S\WP\DiviMigration\Targets\Slide;
use S3S\WP\DiviMigration\Targets\Target;
use S3S\WP\DiviMigration\Targets\Targets;
use S3S\WP\DiviMigration\Targets\WsForm;

/**
 * Tests how the registry picks the target of each kind.
 */
class TargetsTest extends TestCase {

	/**
	 * The default targets are listed per kind, in order of preference.
	 *
	 * @return void
	 */
	public function test_names_lists_the_default_targets(): void {
		$targets = new Targets();

		$this->assertSame( [ 'outstand-carousel', 'core-cover' ], $targets->names( 'carousel' ) );
		$this->assertSame( [ 'outstand-accordion', 'core-accordion' ], $targets->names( 'accordion' ) );
		$this->assertSame( [ 'core-table', 'flexible-table' ], $targets->names( 'table' ) );
		$this->assertSame( [ 'ws-form' ], $targets->names( 'form' ) );
		$this->assertNull( $targets->names( 'bogus' ) );
	}

	/**
	 * A named preference wins, also when the target's blocks are not
	 * registered.
	 *
	 * @return void
	 */
	public function test_resolve_returns_the_named_target(): void {
		$resolved = ( new Targets( [ 'carousel' => 'core-cover' ] ) )->resolve( 'carousel' );

		$this->assertSame( 'core-cover', $resolved[0] );
		$this->assertInstanceOf( CoreCover::class, $resolved[1] );

		$resolved = ( new Targets( [ 'table' => 'flexible-table' ] ) )->resolve( 'table' );

		$this->assertSame( 'flexible-table', $resolved[0] );
		$this->assertInstanceOf( FlexibleTable::class, $resolved[1] );
		$this->assertFalse( ( new Targets() )->is_available( $resolved[1] ) );

		$resolved = ( new Targets( [ 'carousel' => 'outstand-carousel' ] ) )->resolve( 'carousel' );

		$this->assertSame( 'outstand-carousel', $resolved[0] );
		$this->assertInstanceOf( OutstandCarousel::class, $resolved[1] );
	}

	/**
	 * With `auto`, or without a preference, the first target whose blocks
	 * are all registered wins.
	 *
	 * @return void
	 */
	public function test_resolve_auto_picks_the_first_registered_target(): void {
		foreach ( [ [], [ 'table' => 'auto' ], [ 'table' => 'nope' ] ] as $preferences ) {
			$resolved = ( new Targets( $preferences ) )->resolve( 'table' );

			$this->assertSame( 'core-table', $resolved[0] );
			$this->assertInstanceOf( CoreTable::class, $resolved[1] );
		}

		$this->set_targets(
			[
				'carousel' => [
					'first'  => $this->target( [ 'example/unregistered' ] ),
					'second' => $this->target( [ 'core/paragraph' ] ),
					'third'  => $this->target( [ 'core/paragraph' ] ),
				],
			]
		);

		$this->assertSame( 'second', ( new Targets() )->resolve( 'carousel' )[0] );
	}

	/**
	 * When the preferred target's blocks are registered, auto picks it.
	 *
	 * @return void
	 */
	public function test_resolve_auto_prefers_the_first_target_when_its_blocks_are_registered(): void {
		$this->set_targets(
			[
				'carousel' => [
					'first'  => $this->target( [ 'core/paragraph', 'core/group' ] ),
					'second' => $this->target( [ 'core/paragraph' ] ),
				],
			]
		);

		$this->assertSame( 'first', ( new Targets() )->resolve( 'carousel' )[0] );
	}

	/**
	 * When no target is available, the last target is the fallback.
	 *
	 * @return void
	 */
	public function test_resolve_falls_back_to_the_last_target(): void {
		$last = $this->target( [ 'example/also-unregistered' ] );

		$this->set_targets(
			[
				'carousel' => [
					'first' => $this->target( [ 'example/unregistered' ] ),
					'last'  => $last,
				],
			]
		);

		$resolved = ( new Targets() )->resolve( 'carousel' );

		$this->assertSame( 'last', $resolved[0] );
		$this->assertSame( $last, $resolved[1] );
	}

	/**
	 * A kind without targets, or an unknown kind, resolves to null.
	 *
	 * @return void
	 */
	public function test_resolve_returns_null_without_targets(): void {
		$this->set_targets( [ 'carousel' => [] ] );

		$targets = new Targets();

		$this->assertNull( $targets->resolve( 'carousel' ) );
		$this->assertNull( $targets->resolve( 'bogus' ) );
		$this->assertSame( [], $targets->names( 'carousel' ) );
	}

	/**
	 * A target that a filter adds is listed, resolved by name, and picked by
	 * `auto` when it comes first and its blocks are registered.
	 *
	 * @return void
	 */
	public function test_filter_adds_a_target(): void {
		$added = $this->target( [ 'core/paragraph' ] );

		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ) use ( $added ) {
				$targets['form'] = array_merge( [ 'lorem-form' => $added ], $targets['form'] );

				return $targets;
			}
		);

		$targets = new Targets();

		$this->assertSame( [ 'lorem-form', 'ws-form' ], $targets->names( 'form' ) );
		$this->assertSame( [ 'lorem-form', $added ], $targets->resolve( 'form' ) );
		$this->assertSame( 'ws-form', ( new Targets( [ 'form' => 'ws-form' ] ) )->resolve( 'form' )[0] );
		$this->assertTrue( ( new Targets( [ 'form' => 'ws-form' ] ) )->is_chosen( 'form', 'ws-form' ) );
		$this->assertFalse( ( new Targets() )->is_chosen( 'form', 'ws-form' ) );
		$this->assertFalse( ( new Targets( [ 'form' => 'auto' ] ) )->is_chosen( 'form', 'ws-form' ) );
		$this->assertInstanceOf( WsForm::class, ( new Targets( [ 'form' => 'ws-form' ] ) )->resolve( 'form' )[1] );
	}

	/**
	 * A target is available when all its blocks are registered, and a target
	 * without blocks is available.
	 *
	 * @return void
	 */
	public function test_is_available_needs_every_block(): void {
		$targets = new Targets();

		$this->assertTrue( $targets->is_available( new CoreTable() ) );
		$this->assertTrue( $targets->is_available( $this->target( [] ) ) );
		$this->assertTrue( $targets->is_available( $this->target( [ 'core/paragraph', 'core/group' ] ) ) );
		$this->assertFalse( $targets->is_available( $this->target( [ 'core/paragraph', 'example/unregistered' ] ) ) );
		$this->assertFalse( $targets->is_available( $this->target( [ 'example/unregistered' ] ) ) );
	}

	/**
	 * A zero slide height sets no minimum height on the covers.
	 *
	 * @return void
	 */
	public function test_core_cover_skips_zero_minimum_height(): void {
		$cover = fn( string $height ) => ( new CoreCover() )->build(
			new CarouselData( [ new Slide( [], [ 'color' => '#123456' ], [], [] ) ], false, 0, false, $height, false, false, '', '', false, [] )
		)[0]['innerBlocks'][0]['attributes'];

		$this->assertArrayNotHasKey( 'minHeight', $cover( '0px' ) );
		$this->assertArrayNotHasKey( 'minHeight', $cover( '0vh' ) );
		$this->assertSame( 40.0, $cover( '40vh' )['minHeight'] );
		$this->assertSame( 'vh', $cover( '40vh' )['minHeightUnit'] );
	}

	/**
	 * The carousel block gets a slide aspect ratio only when the data has
	 * one.
	 *
	 * @return void
	 */
	public function test_outstand_carousel_aspect_ratio(): void {
		$slide = new Slide( [], [], [], [] );
		$build = fn( string $ratio ) => ( new OutstandCarousel() )->build(
			new CarouselData( [ $slide ], false, 0, false, '', false, false, '', '', false, [], $ratio )
		)[0]['attributes'];

		$this->assertArrayNotHasKey( 'aspectRatio', $build( '' ) );
		$this->assertSame( '16/9', $build( '16/9' )['aspectRatio'] );
	}

	/**
	 * A slider fades from slide to slide in 0.7 seconds, and goes from the last
	 * slide to the first one, as Divi's sliders do.
	 *
	 * @return void
	 */
	public function test_outstand_carousel_fades(): void {
		$carousel   = new CarouselData( [ new Slide( [], [], [], [] ), new Slide( [], [], [], [] ) ], true, 7000, true, '', true, true, '', '', false, [] );
		$attributes = ( new OutstandCarousel() )->build( $carousel )[0]['attributes'];

		$this->assertSame( 'fade', $attributes['type'] );
		$this->assertTrue( $attributes['rewind'] );
		$this->assertSame( 700, $attributes['speed'] );
	}

	/**
	 * The group of covers gets the classes that the theme kit styles, in
	 * front of the slider's own classes.
	 *
	 * @return void
	 */
	public function test_core_cover_group_has_the_slider_classes(): void {
		$slide = new Slide( [], [ 'color' => '#123456' ], [], [] );
		$build = fn( array $attributes ) => ( new CoreCover() )->build(
			new CarouselData( [ $slide, $slide ], false, 0, false, '', false, false, '', '', false, $attributes )
		)[0];

		$this->assertSame( 'is-divi-slider', $build( [] )['attributes']['className'] );
		$this->assertSame( 'is-divi-slider lorem-slider', $build( [ 'className' => 'lorem-slider' ] )['attributes']['className'] );
		$this->assertSame( [ 'core/cover', 'core/cover' ], array_column( $build( [] )['innerBlocks'], 'name' ) );
	}

	/**
	 * Replaces the targets with a list.
	 *
	 * @param array<string, array<string, Target>> $replacement Targets per kind.
	 * @return void
	 */
	private function set_targets( array $replacement ): void {
		add_filter( 's3s_divi_migration_targets', fn() => $replacement );
	}

	/**
	 * Returns a target that needs blocks.
	 *
	 * @param string[] $blocks Block names.
	 * @return Target
	 */
	private function target( array $blocks ): Target {
		return new class( $blocks ) implements Target {

			/**
			 * Constructor.
			 *
			 * @param string[] $blocks Block names.
			 */
			public function __construct( private array $blocks ) {}

			/**
			 * {@inheritDoc}
			 *
			 * @return string[]
			 */
			public function blocks(): array {
				return $this->blocks;
			}
		};
	}

	/**
	 * The arrows of the carousel are Divi's chevrons at Divi's 48px.
	 *
	 * @return void
	 */
	public function test_outstand_carousel_arrows_are_chevrons(): void {
		$slide    = new Slide( blocks: [], background: [], style: [], attributes: [] );
		$carousel = new CarouselData(
			slides: [ $slide, $slide ],
			autoplay: false,
			interval: 7000,
			pause_on_hover: true,
			height: '',
			arrows: true,
			dots: false,
			arrow_color: '#112233',
			dot_color: '',
			fullwidth: false,
			attributes: [],
		);

		$navigation = ( new OutstandCarousel() )->build( $carousel )[0]['innerBlocks'][1];

		$this->assertSame( 'outstand/carousel-navigation', $navigation['name'] );
		$this->assertSame( 'core/chevron-left', $navigation['attributes']['previousIcon'] );
		$this->assertSame( 'core/chevron-right', $navigation['attributes']['nextIcon'] );
		$this->assertSame( 48, $navigation['attributes']['iconSize'] );
		$this->assertSame( '#112233', $navigation['attributes']['style']['color']['text'] );
	}
}
