<?php
/**
 * Test double for WS Form's meta class. It keeps what the form target saves.
 *
 * @package S3S\WP\DiviMigration
 */

/**
 * Records the last saved object.
 */
class WS_Form_Meta {

	/**
	 * Last object passed to `db_update_from_object()`.
	 *
	 * @var ?object
	 */
	public static ?object $saved = null;

	/**
	 * Type of the parent.
	 *
	 * @var string
	 */
	public string $object = '';

	/**
	 * ID of the parent.
	 *
	 * @var int
	 */
	public int $parent_id = 0;

	/**
	 * Records the object.
	 *
	 * @param object $meta Meta to save.
	 * @return void
	 */
	public function db_update_from_object( object $meta ): void {
		self::$saved = $meta;
	}
}
