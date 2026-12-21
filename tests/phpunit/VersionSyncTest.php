<?php

namespace S3S\WP\DiviMigration\Tests;

use WP_UnitTestCase;

/**
 * Tests that the skill carries the plugin version, so a release bump
 * includes the skill.
 */
class VersionSyncTest extends WP_UnitTestCase {

	/**
	 * The skill, its manifest and package.json have the version of plugin.php.
	 *
	 * @return void
	 */
	public function test_skill_version_equals_plugin_version(): void {
		$root = dirname( __DIR__, 2 );

		$plugin = $this->read( $root . '/plugin.php' );
		$skill  = $this->read( $root . '/skill/skills/wp-divi-migration/SKILL.md' );

		$this->assertSame( 1, preg_match( '/^ \* Version:\s+(\S+)$/m', $plugin, $plugin_version ) );
		$this->assertSame( 1, preg_match( '/\A---\n.*?^version:\s*(\S+)$.*?^---$/ms', $skill, $skill_version ), 'SKILL.md front matter has a version field.' );

		$manifest = json_decode( $this->read( $root . '/skill/.claude-plugin/plugin.json' ), true );
		$package  = json_decode( $this->read( $root . '/package.json' ), true );

		$this->assertSame( $plugin_version[1], $skill_version[1], 'SKILL.md version differs from plugin.php.' );
		$this->assertSame( $plugin_version[1], $manifest['version'], 'skill/.claude-plugin/plugin.json version differs from plugin.php.' );
		$this->assertSame( $plugin_version[1], $package['version'], 'package.json version differs from plugin.php.' );
	}

	/**
	 * Returns the contents of a repository file.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	private function read( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		return (string) file_get_contents( $path );
	}
}
