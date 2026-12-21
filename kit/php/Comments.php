<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

use WP_HTML_Tag_Processor;

/**
 * Sets Divi's comment form title and button text, and shows the label of
 * each field as its placeholder. The labels stay for screen readers.
 */
class Comments {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'comment_form_defaults', [ $this, 'set_form_texts' ] );
		add_filter( 'comment_form_fields', [ $this, 'set_field_placeholders' ] );
	}

	/**
	 * Sets the form title and the button text.
	 *
	 * @param mixed $defaults Comment form arguments.
	 * @return mixed
	 */
	public function set_form_texts( $defaults ) {
		if ( ! is_array( $defaults ) ) {
			return $defaults;
		}

		$defaults['title_reply']  = __( 'Submit a Comment', 'divi-compat' );
		$defaults['label_submit'] = __( 'Submit Comment', 'divi-compat' );

		return $defaults;
	}

	/**
	 * Shows the label text of each field as its placeholder, and hides the
	 * label for all but screen readers.
	 *
	 * @param mixed $fields Comment form fields markup, keyed by field name.
	 * @return mixed
	 */
	public function set_field_placeholders( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		foreach ( [ 'comment', 'author', 'email', 'url' ] as $name ) {
			if ( ! isset( $fields[ $name ] ) || ! is_string( $fields[ $name ] ) ) {
				continue;
			}

			$label     = trim( wp_strip_all_tags( $fields[ $name ] ) );
			$tag_name  = 'comment' === $name ? 'textarea' : 'input';
			$processor = new WP_HTML_Tag_Processor( $fields[ $name ] );

			if ( $processor->next_tag( 'label' ) ) {
				$processor->add_class( 'screen-reader-text' );
			}

			if ( $processor->next_tag( $tag_name ) ) {
				$processor->set_attribute( 'placeholder', $label );
			}

			$fields[ $name ] = $processor->get_updated_html();
		}

		return $fields;
	}
}
