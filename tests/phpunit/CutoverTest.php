<?php

namespace S3S\WP\DiviMigration\Tests;

use InvalidArgumentException;
use S3S\WP\DiviMigration\Cutover\Config;
use S3S\WP\DiviMigration\Cutover\Cutover;
use S3S\WP\DiviMigration\Cutover\Log;

/**
 * Tests the parts of the cutover that run without WP-CLI processes: the site
 * values, the log cleaning and the converter report counts.
 */
class CutoverTest extends TestCase {

	/**
	 * Site values with only the required keys.
	 *
	 * @var array
	 */
	const MINIMAL = [
		'old_theme' => 'old-theme',
		'new_theme' => 'new-theme',
		'map'       => '/srv/site/map.json',
	];

	/**
	 * Removes the config filters that a test added.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 's3s_divi_migration_cutover_config' );
		parent::tear_down();
	}

	/**
	 * Required values only: the lists get their defaults.
	 *
	 * @return void
	 */
	public function test_config_fills_defaults(): void {
		$config = Config::normalize( self::MINIMAL );

		$this->assertSame( 'old-theme', $config['old_theme'] );
		$this->assertSame( [], $config['plugins'] );
		$this->assertSame( [], $config['required_files'] );
		$this->assertSame( Config::BUILDER_TYPES, $config['builder_types'] );
		$this->assertSame( [], $config['classic_types'] );
		$this->assertSame( [], $config['page_template_ids'] );
		$this->assertSame( '', $config['form_shortcode'] );
		$this->assertSame( '', $config['verification_option'] );
	}

	/**
	 * The filter gives the values.
	 *
	 * @return void
	 */
	public function test_config_reads_filter(): void {
		add_filter(
			's3s_divi_migration_cutover_config',
			fn() => self::MINIMAL + [
				'page_template_ids' => [ 12, '34' ],
				'page_template'     => 'page-with-title',
			]
		);

		$config = Config::from_filter();

		$this->assertSame( [ 12, 34 ], $config['page_template_ids'] );
		$this->assertSame( 'page-with-title', $config['page_template'] );
	}

	/**
	 * Every problem is named in one message.
	 *
	 * @return void
	 */
	public function test_config_names_every_problem(): void {
		try {
			Config::normalize(
				[
					'map'               => 'relative/map.json',
					'plugins'           => 'ws-form',
					'page_template_ids' => [ 12 ],
				]
			);
			$this->fail( 'No exception.' );
		} catch ( InvalidArgumentException $e ) {
			$message = $e->getMessage();
			$this->assertStringContainsString( 'old_theme is required', $message );
			$this->assertStringContainsString( 'new_theme is required', $message );
			$this->assertStringContainsString( 'plugins must be a list of strings', $message );
			$this->assertStringContainsString( 'page_template is required when page_template_ids is set', $message );
			$this->assertStringContainsString( 'map must be an absolute path', $message );
		}
	}

	/**
	 * A page ID that is not a positive number fails.
	 *
	 * @return void
	 */
	public function test_config_rejects_bad_page_ids(): void {
		$this->expectException( InvalidArgumentException::class );
		Config::normalize(
			self::MINIMAL + [
				'page_template_ids' => [ 'abc' ],
				'page_template'     => 'x',
			]
		);
	}

	/**
	 * Both quote styles of a content attribute lose their value.
	 *
	 * @return void
	 */
	public function test_redact_hides_content_values(): void {
		$text = '<meta name="google-site-verification" content="abc123"> <meta content=\'xyz\'>';

		$this->assertSame( '<meta name="google-site-verification" content="[redacted]"> <meta content=\'[redacted]\'>', Log::redact( $text ) );
	}

	/**
	 * The login is replaced only where it is a whole word.
	 *
	 * @return void
	 */
	public function test_scrub_login_matches_whole_words(): void {
		$this->assertSame( 'user <admin> runs wp-admin as administrator', Log::scrub_login( 'user admin runs wp-admin as administrator', 'admin' ) );
		$this->assertSame( '<admin> <admin>', Log::scrub_login( 'admin admin', 'admin' ) );
		$this->assertSame( 'id=<admin>.', Log::scrub_login( 'id=a.b+c.', 'a.b+c' ) );
		$this->assertSame( 'text', Log::scrub_login( 'text', '' ) );
	}

	/**
	 * The report rows are counted by status and fallback.
	 *
	 * @return void
	 */
	public function test_count_rows(): void {
		$rows = [
			[
				'status'   => 'converted',
				'fallback' => '',
			],
			[
				'status'   => 'converted',
				'fallback' => 'et_pb_code',
			],
			[ 'status' => 'skipped: no block editor' ],
			[ 'status' => 'skipped (map)' ],
			[ 'status' => 'failed: parse error' ],
			'not a row',
		];

		$this->assertSame(
			[
				'converted' => 2,
				'skipped'   => 2,
				'failed'    => 1,
				'fallback'  => 1,
			],
			Cutover::count_rows( $rows )
		);
	}

	/**
	 * A path is inside a directory only below a whole path segment.
	 *
	 * @return void
	 */
	public function test_is_inside(): void {
		$this->assertTrue( Cutover::is_inside( '/var/www/html', '/var/www/html/' ) );
		$this->assertTrue( Cutover::is_inside( '/var/www/html/logs', '/var/www/html' ) );
		$this->assertFalse( Cutover::is_inside( '/var/www/html-logs', '/var/www/html' ) );
		$this->assertFalse( Cutover::is_inside( '/home/user/logs', '/var/www/html' ) );
	}
}
