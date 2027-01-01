<?php
/**
 * Save hooks in a folder named like a WPML plugin: a static method and a
 * closure.
 *
 * @package S3S\WP\DiviMigration
 */

/**
 * Counts the calls of the hooks.
 */
class WPML_Example_Hooks {

	/**
	 * Post IDs of the calls.
	 *
	 * @var int[]
	 */
	public static array $calls = [];

	/**
	 * Records a save.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function record( $post_id ): void {
		self::$calls[] = (int) $post_id;
	}

	/**
	 * Returns a closure that records a save.
	 *
	 * @return Closure
	 */
	public static function closure(): Closure {
		return function ( $post_id ): void {
			self::record( $post_id );
		};
	}
}
