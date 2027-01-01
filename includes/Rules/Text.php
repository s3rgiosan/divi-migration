<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Settings;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Styles\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a text module's HTML into core blocks.
 *
 * The editor's raw handler turns the HTML into paragraphs, headings, lists
 * and images. They sit in a Group, one per module, which keeps the module's
 * spacing between paragraphs and holds the body text settings its blocks
 * inherit. Heading settings, set per level in Divi, go on each heading.
 */
class Text extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$variants = $this->viewport_contents( $node );

		if ( [] === $variants ) {
			return [];
		}

		$node    = self::without_default_line_height( $node, $converter );
		$presets = $converter->presets;
		$wrapper = new StyleSet();

		$this->design( $node, $wrapper, $presets, [], $converter );
		$this->typography( $node, 'text', $wrapper, $presets );
		$this->inherited_line_height( $node, $wrapper, $converter );
		$layout = $this->background_layout( $node, $wrapper, $presets );
		$this->links( $node, $wrapper, $converter );

		$apply = $this->heading_styles( $node, $converter );
		$align = $this->alignment( $node, 'text_orientation', $converter );

		$aligned = implode( '', $align );

		if ( '' !== $aligned ) {
			$alignment = new StyleSet();
			$alignment->set( [ 'typography', 'textAlign' ], $align );

			// The List block has no text alignment support.
			foreach ( [ 'core/paragraph', 'core/heading' ] as $name ) {
				$apply[ $name ] = array_replace_recursive( $apply[ $name ] ?? [], [ 'style' => $alignment->to_style() ] );
			}

			foreach ( range( 1, 6 ) as $level ) {
				$key = 'core/heading:' . $level;

				if ( ! isset( $apply[ $key ] ) ) {
					continue;
				}

				$module_align  = $alignment->to_style();
				$heading_align = $apply[ $key ]['style']['typography']['textAlign'] ?? '';

				// A heading's own alignment applies at every width, over the module's tablet and phone alignment.
				foreach ( [ '@tablet', '@mobile' ] as $state ) {
					if ( '' !== $heading_align && isset( $module_align[ $state ]['typography']['textAlign'] ) ) {
						$apply[ $key ]['style'][ $state ]['typography']['textAlign'] ??= $heading_align;
					}
				}

				$apply[ $key ] = array_replace_recursive( [ 'style' => $module_align ], $apply[ $key ] );
			}
		}

		// Divi pages get paragraphs from `wpautop` on `the_content`, which runs before shortcodes render.
		$specs = $this->variant_blocks(
			$variants,
			function ( string $html ) use ( $apply, $aligned, $node, $converter ) {
				$has_list = preg_match( '/<(ul|ol)[\s>]/i', $html );

				if ( '' !== $aligned && 1 === $has_list ) {
					$converter->note( $node->tag, 'not converted: list text alignment' );
				}

				return [ Spec::raw( $this->paragraphs( $html ), $apply ) ];
			}
		);

		$attributes = $this->with_text_shadow( $node, 'text', $this->common_attributes( $node, trim( $converter->settings->class_name( 'text' ) . ' ' . $layout ) ), $presets );

		return $this->wrap( $node, $specs, $wrapper, $attributes );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()->merge(
			$this->design_coverage(),
			$this->sized_layout_coverage(),
			$this->typography_coverage( 'text' ),
			$this->background_layout_coverage(),
			$this->viewport_contents_coverage(),
			$this->body_coverage(),
			$this->alignment_coverage( 'text_orientation', Declaration::RESPONSIVE )
		);

		foreach ( range( 1, 6 ) as $level ) {
			$prefix = 1 === $level ? 'header' : 'header_' . $level;

			$declared->merge( $this->typography_coverage( $prefix ), $this->text_shadow_coverage( $prefix ), $this->alignment_coverage( $prefix . '_text_align', Declaration::RESPONSIVE ) );
		}

		return [
			$tag => $declared
				->merge( $this->text_shadow_coverage( 'text' ) )
				->handled( [ 'link_text_color' ] )
				->meta( [ 'text_text_align' ], 'Divi does not print the text alignment of the body text' ),
		];
	}

	/**
	 * Returns heading styles per level, keyed `core/heading:<level>`.
	 *
	 * Divi names the first level's settings `header_*` and the others
	 * `header_<level>_*`.
	 *
	 * @param Node      $node      Text module node.
	 * @param Converter $converter Converter.
	 * @return array<string, array>
	 */
	private function heading_styles( Node $node, Converter $converter ): array {
		$apply = [];

		foreach ( range( 1, 6 ) as $level ) {
			$prefix = 1 === $level ? 'header' : 'header_' . $level;
			$style  = new StyleSet();

			$this->typography( $node, $prefix, $style, $converter->presets );
			$style->set( [ 'typography', 'textAlign' ], $this->alignment( $node, $prefix . '_text_align', $converter ) );

			$attributes = $this->with_text_shadow( $node, $prefix, $style->is_empty() ? [] : [ 'style' => $style->to_style() ], $converter->presets );

			if ( [] !== $attributes ) {
				$apply[ 'core/heading:' . $level ] = $attributes;
			}
		}

		return $apply;
	}

	/**
	 * Adds the link color and font settings to the wrapper's link element.
	 *
	 * @param Node      $node      Text module node.
	 * @param StyleSet  $wrapper   Wrapper styles.
	 * @param Converter $converter Converter.
	 * @return void
	 */
	private function links( Node $node, StyleSet $wrapper, Converter $converter ): void {
		$color = $node->attr( 'link_text_color' );

		if ( '' !== $color ) {
			$wrapper->set_value( [ 'elements', 'link', 'color', 'text' ], $converter->presets->color( $color ) );
		}
	}

	/**
	 * Returns the node without a line height that equals Divi's body line
	 * height option or Divi's own default of the setting, `1.7em`.
	 *
	 * Divi prints no style for a desktop value that equals one of them. It
	 * prints `1.7em` when the module's Global Preset sets a line height.
	 *
	 * @param Node      $node      Text module node.
	 * @param Converter $converter Converter.
	 * @return Node
	 */
	private static function without_default_line_height( Node $node, Converter $converter ): Node {
		$defaults = [ $converter->settings->body_font['line_height'] . 'em' ];

		if ( ! in_array( 'text_line_height', $node->preset_settings, true ) ) {
			$defaults[] = Settings::DEFAULT_BODY_LINE_HEIGHT . 'em';
		}

		if ( ! in_array( trim( $node->attr( 'text_line_height' ) ), $defaults, true ) ) {
			return $node;
		}

		$node = clone $node;
		unset( $node->attrs['text_line_height'] );

		return $node;
	}

	/**
	 * Sets the body line height in pixels on a text module that sets its own
	 * font size and no line height.
	 *
	 * Divi sets the body line height in `em`, so the module text inherits it
	 * in pixels and not as a multiple of the module's font size.
	 *
	 * @param Node      $node      Text module node.
	 * @param StyleSet  $wrapper   Wrapper styles.
	 * @param Converter $converter Converter.
	 * @return void
	 */
	private function inherited_line_height( Node $node, StyleSet $wrapper, Converter $converter ): void {
		$sizes        = implode( '', Values::responsive( $node, 'text_font_size' ) );
		$line_heights = implode( '', Values::responsive( $node, 'text_line_height' ) );

		if ( '' === $sizes || '' !== $line_heights ) {
			return;
		}

		$wrapper->set( [ 'typography', 'lineHeight' ], $converter->settings->body_line_heights() );
	}
}
