<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Targets\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * A rule that converts its modules into the blocks of a target, so the
 * settings it converts depend on the target.
 */
interface Targeted {

	/**
	 * Returns a copy of the rule whose coverage follows the target that
	 * `convert()` picks from the registry, or null when `convert()` hands
	 * the modules to the fallback because there is no target.
	 *
	 * A rule can return its copy for a target that the map names, also
	 * when `convert()` falls back because the target's plugin is not active.
	 *
	 * @param Targets $targets Target registry.
	 * @return Rule|null
	 */
	public function for_targets( Targets $targets ): ?Rule;
}
