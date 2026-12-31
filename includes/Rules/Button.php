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
 * Converts a button module into a Buttons block with one Button.
 *
 * The button's own styles apply only when the module turns on Divi's custom
 * button styles (`custom_button`); otherwise the theme's button styles apply.
 */
class Button extends Module implements Covered {

	/**
	 * Divi button alignments, mapped to flex justification.
	 */
	const JUSTIFY = [
		'left'   => 'left',
		'center' => 'center',
		'right'  => 'right',
	];

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$text = $node->attr( 'button_text' );

		if ( '' === $text ) {
			return [];
		}

		$button = [
			'text' => esc_html( $text ),
			'url'  => self::url( $node->attr( 'button_url' ) ),
		];

		$button = $this->with_new_tab( $node, $button );

		$style = new StyleSet();
		$this->spacing( $node, 'custom_padding', [ 'spacing', 'padding' ], $style );

		// Divi reads the button module's padding from `custom_padding`, above, and not from `button_custom_padding`.
		if ( $node->is_on( 'custom_button' ) ) {
			$this->button_styles( $node, 'button', $style, $converter->presets, false );
			$this->icon_padding( $node, 'button', $style );

			if ( 'dark' !== $node->attr( 'background_layout' ) ) {
				$this->light_button_text( $node, 'button', $style, $converter->presets );
			}
		}

		$button['style'] = $style->to_style();
		$button          = self::with_percent_padding( $button );

		$this->note_button_icon( $node, 'button', $converter );

		$button = $this->with_text_shadow( $node, 'button', $button, $converter->presets );

		// Divi gives a button on a dark background white text and a lighter hover background.
		if ( 'dark' === $node->attr( 'background_layout' ) ) {
			$button = self::with_class_and_css( $button, [ 'className' => self::DARK_LAYOUT_CLASS ] );
		}

		$wrapper = new StyleSet();
		$this->spacing( $node, 'custom_margin', [ 'spacing', 'margin' ], $wrapper );

		$alignment = Values::responsive( $node, 'button_alignment' );
		$layout    = [ 'type' => 'flex' ];

		if ( isset( self::JUSTIFY[ $alignment['desktop'] ] ) ) {
			$layout['justifyContent'] = self::JUSTIFY[ $alignment['desktop'] ];
		}

		$wrapper_style = $wrapper->to_style();

		foreach ( [
			'tablet' => '@tablet',
			'phone'  => '@mobile',
		] as $viewport => $state ) {
			$justify = self::JUSTIFY[ $alignment[ $viewport ] ] ?? '';

			if ( '' !== $justify && $justify !== ( $layout['justifyContent'] ?? '' ) ) {
				$wrapper_style[ $state ]['layout']['justifyContent'] = $justify;
			}
		}

		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'layout' => $layout,
				'style'  => $wrapper_style,
			]
		);

		return [ Spec::block( 'core/buttons', $attributes, [ Spec::block( 'core/button', $button ) ] ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->button_styles_coverage( 'button' ), $this->new_tab_coverage() )
				->handled( [ 'button_text', 'button_url' ] )
				->handled( [ 'custom_padding', 'custom_margin', 'button_alignment' ], Declaration::RESPONSIVE )
				->handled( [ 'background_layout' ], Declaration::DESKTOP, 'dark adds a theme kit class: white text and a lighter hover background' )
				->meta( [ 'background_color' ], 'Divi 4.9.11 has no module background on a button' )
				->meta( [ 'button_custom_padding' ], 'Divi does not read it; the button padding is custom_padding' ),
		];
	}
}
