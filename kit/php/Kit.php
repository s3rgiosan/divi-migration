<?php

namespace DiviCompat;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/BlockStyles.php';
require_once __DIR__ . '/Buttons.php';
require_once __DIR__ . '/ColumnBackground.php';
require_once __DIR__ . '/CommentCounts.php';
require_once __DIR__ . '/Comments.php';
require_once __DIR__ . '/Excerpts.php';
require_once __DIR__ . '/ImageSizes.php';
require_once __DIR__ . '/Menus.php';
require_once __DIR__ . '/PageLinks.php';
require_once __DIR__ . '/WooCommerce.php';

/**
 * Registers the hooks that make the blocks written by Divi Migration behave
 * as the Divi site did.
 */
class Kit {

	/**
	 * Module classes that `register()` loads by default.
	 */
	const MODULES = [
		BlockStyles::class,
		Buttons::class,
		ColumnBackground::class,
		CommentCounts::class,
		Comments::class,
		Excerpts::class,
		ImageSizes::class,
		Menus::class,
		PageLinks::class,
		WooCommerce::class,
	];

	/**
	 * Registers the hooks of each module.
	 *
	 * @param string[] $modules Module class names. Leave one out to keep the
	 *                          theme's own behaviour for it.
	 * @return void
	 */
	public static function register( array $modules = self::MODULES ): void {
		foreach ( $modules as $module ) {
			( new $module() )->register();
		}
	}
}
