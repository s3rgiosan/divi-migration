<?php

namespace S3S\WP\DiviMigration\Tests;

use WP_UnitTestCase;

/**
 * Tests the update checker that plugin.php sets up.
 */
class UpdateCheckerTest extends WP_UnitTestCase {

	/**
	 * Updates come from the latest release or tag, never from the branch.
	 *
	 * @return void
	 */
	public function test_updates_come_from_releases_and_tags_only(): void {
		$strategies = [
			'latest_release' => '__return_null',
			'latest_tag'     => '__return_null',
			'branch'         => '__return_null',
		];

		$filtered = apply_filters( 'puc_vcs_update_detection_strategies-divi-migration', $strategies, 'divi-migration' );

		$this->assertSame( [ 'latest_release', 'latest_tag' ], array_keys( $filtered ) );
	}
}
