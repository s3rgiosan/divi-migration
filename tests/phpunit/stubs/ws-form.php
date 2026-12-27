<?php
/**
 * Test doubles for WS Form's classes, as in the versions where
 * `WS_Form_Form_AI` has no `breakpoint_framework()` method. They keep what
 * the form target saves.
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

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The test doubles of one plugin.

/**
 * Creates forms.
 */
class WS_Form_Form_AI {}

/**
 * Reads the WS Form options.
 */
class WS_Form_Common {

	/**
	 * Returns an option.
	 *
	 * @param string $name     Option name.
	 * @param mixed  $fallback Value when the option is not set.
	 * @return mixed
	 */
	public static function option_get( string $name, $fallback = false ) {
		return [
			'framework'              => 'lorem',
			'framework_column_count' => 24,
		][ $name ] ?? $fallback;
	}
}

/**
 * Holds the frameworks.
 */
class WS_Form_Config {

	/**
	 * Returns the frameworks.
	 *
	 * @return array
	 */
	public static function get_frameworks(): array {
		return [
			'types' => [
				'lorem' => [
					'breakpoints' => [
						25 => [],
						50 => [],
						75 => [],
					],
				],
			],
		];
	}
}

/**
 * Records the saved and the deleted fields.
 */
class WS_Form_Field {

	/**
	 * Saved fields, keyed by ID. A deleted field is null.
	 *
	 * @var array<int, ?object>
	 */
	public static array $fields = [];

	/**
	 * Field ID.
	 *
	 * @var int
	 */
	public int $id = 0;

	/**
	 * Form ID.
	 *
	 * @var int
	 */
	public int $form_id = 0;

	/**
	 * Records a field.
	 *
	 * @param object $field Field.
	 * @return void
	 */
	public function db_update_from_object( object $field ): void {
		self::$fields[ $this->id ] = $field;
	}

	/**
	 * Records that a field is deleted.
	 *
	 * @return void
	 */
	public function db_delete(): void {
		self::$fields[ $this->id ] = null;
	}
}
