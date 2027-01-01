<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a call to action into a Group with a heading, text and a button.
 *
 * Divi gives the module the theme's accent color as its background unless
 * `use_background_color` is off, and centers the text by default.
 */
class CallToAction extends Module implements Covered {

	/**
	 * Divi's space between the text and the button.
	 */
	const BUTTON_MARGIN = '20px';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$presets = $converter->presets;
		$align   = $this->alignment( $node, 'text_orientation', $converter )['desktop'];
		$align   = '' !== $align ? $align : 'center';
		$inner   = [];

		$title = $node->attr( 'title' );

		if ( '' !== $title ) {
			$heading_style = new StyleSet();
			$this->typography( $node, 'header', $heading_style, $presets );
			$heading_style->set_value( [ 'typography', 'textAlign' ], $this->text_align( $node, 'header_text_align', $align, $converter ) );

			$heading = $this->heading_block( esc_html( $title ), $this->heading_level( $node, 'header_level', 2 ), $heading_style );

			$heading['attributes'] = $this->with_text_shadow( $node, 'header', $heading['attributes'], $presets );

			$inner[] = $heading;
		}

		$body = trim( $node->content );

		if ( '' !== $body ) {
			$body_style = new StyleSet();
			$this->typography( $node, 'body', $body_style, $presets );

			$paragraph = $this->with_text_shadow( $node, 'body', array_filter( [ 'style' => $body_style->to_style() ] ), $presets );
			$inner[]   = Spec::raw( $this->paragraphs( $body ), $this->text_block_attributes( $node, $body, $align, $converter, $paragraph ) );
		}

		$buttons = $this->button_block( $node, 'button', $node->attr( 'button_text' ), $node->attr( 'button_url' ), $converter, $align );

		if ( [] !== $inner && [] !== $buttons ) {
			$buttons[0]['attributes']['style']['spacing']['margin']['top'] = self::BUTTON_MARGIN;
		}

		array_push( $inner, ...$buttons );

		$style          = new StyleSet();
		$use_color      = $node->attr( 'use_background_color', 'on' );
		$enable_color   = $node->attr( 'background_enable_color', 'on' );
		$has_background = 'off' !== $use_color;
		$skip           = $has_background ? [] : [ 'background' ];

		$this->design( $node, $style, $presets, $skip, $converter );

		$background = $style->to_style()['color']['background'] ?? '';

		if ( $has_background && '' === $background && 'off' !== $enable_color ) {
			$style->set_value( [ 'color', 'background' ], $presets->color( self::accent_color() ) );
		}

		$layout = $this->background_layout( $node, $style, $presets, 'dark' );

		$attributes = $this->group_attributes( $node, $style, trim( $converter->settings->class_name( 'text' ) . ' ' . $layout ) );

		return $this->wrap( $node, [ Spec::block( 'core/group', $attributes, $inner ) ], new StyleSet() );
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
					$this->typography_coverage( 'header' ),
					$this->typography_coverage( 'body' ),
					$this->alignment_coverage( 'text_orientation' ),
					$this->alignment_coverage( 'header_text_align' ),
					$this->button_block_coverage( 'button' ),
					$this->body_coverage(),
					$this->text_shadow_coverage( 'header' ),
					$this->text_shadow_coverage( 'body' )
				)
				->handled( [ 'title', 'header_level', 'button_text', 'button_url', 'use_background_color' ] ),
		];
	}
}
