<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_HTML_Tag_Processor;

/**
 * Lets the tablet and phone justification of a Buttons block apply.
 *
 * Core styles `.wp-block-buttons.is-content-justification-*` with two
 * classes, and the layout support prints the tablet and phone justification
 * on one container class. The two-class rule wins at every width. When a
 * Buttons block has a tablet or phone justification, this module removes the
 * justification class from the front-end markup. The container class then
 * sets the justification at every width.
 */
class Buttons {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'render_block_core/buttons', [ $this, 'remove_justification_class' ], 10, 2 );
	}

	/**
	 * Removes the justification class when the block has a viewport justification.
	 *
	 * @param mixed $block_content Block markup.
	 * @param mixed $block         Parsed block.
	 * @return mixed
	 */
	public function remove_justification_class( $block_content, $block ) {
		if ( ! is_string( $block_content ) || ! is_array( $block ) ) {
			return $block_content;
		}

		if ( ! $this->has_viewport_justification( $block['attrs']['style'] ?? [] ) ) {
			return $block_content;
		}

		$processor = new WP_HTML_Tag_Processor( $block_content );

		if ( ! $processor->next_tag( [ 'class_name' => 'wp-block-buttons' ] ) ) {
			return $block_content;
		}

		foreach ( [ 'left', 'center', 'right', 'space-between' ] as $justification ) {
			$processor->remove_class( 'is-content-justification-' . $justification );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Whether the block style sets a tablet or phone justification.
	 *
	 * @param mixed $style Block style attribute.
	 * @return bool
	 */
	private function has_viewport_justification( $style ): bool {
		if ( ! is_array( $style ) ) {
			return false;
		}

		foreach ( [ '@tablet', '@mobile' ] as $viewport ) {
			if ( isset( $style[ $viewport ]['layout']['justifyContent'] ) ) {
				return true;
			}
		}

		return false;
	}
}
