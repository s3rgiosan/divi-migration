<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Coverage\Declaration;

defined( 'ABSPATH' ) || exit;

/**
 * A rule that declares the Divi settings it reads, for the settings
 * coverage report of `analyze --coverage`.
 */
interface Covered {

	/**
	 * Returns the settings the rule reads, keyed by module tag: the tag the
	 * rule converts, and the tags of the child modules it reads, such as a
	 * slider's slides.
	 *
	 * @param string $tag Tag the rule converts.
	 * @return array<string, Declaration>
	 */
	public function coverage( string $tag ): array;
}
