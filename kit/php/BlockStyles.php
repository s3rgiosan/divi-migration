<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the opt-in block styles of the form block. Divi Migration writes
 * these style classes on the forms that it makes from Bloom opt-ins, so the
 * editor shows them as styles. The theme stylesheet styles them.
 */
class BlockStyles {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_styles' ] );
	}

	/**
	 * Registers the block styles.
	 *
	 * @return void
	 */
	public function register_styles(): void {
		register_block_style(
			'wsf-block/form-add',
			[
				'name'  => 'optin',
				'label' => __( 'Opt-in', 'divi-compat' ),
			]
		);

		register_block_style(
			'wsf-block/form-add',
			[
				'name'  => 'optin-light',
				'label' => __( 'Opt-in (light text)', 'divi-compat' ),
			]
		);
	}
}
