<?php

namespace S3S\WP\DiviMigration\Cutover;

use S3S\WP\DiviMigration\BaseModule;

defined( 'ABSPATH' ) || exit;

/**
 * Shows visitors a maintenance page while the new theme is active and the
 * content is not converted.
 *
 * An option holds the time when the page ends by itself, so a cutover that
 * is killed does not hide the site for longer than that. Only the front end
 * of this site is hidden. Administrators see the site.
 */
class Maintenance extends BaseModule {

	/**
	 * Option that holds the end time, as a Unix timestamp.
	 */
	const OPTION = 's3s_divi_migration_maintenance';

	/**
	 * Longest time that the page shows after the last start, in seconds.
	 */
	const DURATION = HOUR_IN_SECONDS;

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'template_redirect', [ $this, 'show' ], 0 );
	}

	/**
	 * Hides the site from visitors, or extends the time when it is hidden.
	 *
	 * @return void
	 */
	public static function start(): void {
		update_option( self::OPTION, time() + self::DURATION, true );
	}

	/**
	 * Extends the time when the site is hidden. A site that visitors see stays
	 * as it is.
	 *
	 * @return void
	 */
	public static function extend(): void {
		if ( self::is_on() ) {
			self::start();
		}
	}

	/**
	 * Shows the site to visitors again.
	 *
	 * The option stays, autoloaded, with the value 0: a missing option costs a
	 * query on each front-end request without a persistent object cache.
	 *
	 * @return bool Whether the page was on, or the option held an end time.
	 */
	public static function stop(): bool {
		$until = (int) get_option( self::OPTION, 0 );

		update_option( self::OPTION, 0, true );

		return 0 !== $until;
	}

	/**
	 * Adds the autoloaded option with the value 0 when it is missing. Runs on
	 * plugin activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		add_option( self::OPTION, 0, '', true );
	}

	/**
	 * Whether the site is hidden from visitors.
	 *
	 * @return bool
	 */
	public static function is_on(): bool {
		return (int) get_option( self::OPTION, 0 ) > time();
	}

	/**
	 * Ends a front-end request with the maintenance page and status 503.
	 *
	 * @return void
	 */
	public function show(): void {
		if ( ! self::is_on() || current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! headers_sent() ) {
			header( 'Retry-After: 60' );
		}

		wp_die(
			esc_html__( 'Briefly unavailable for scheduled maintenance. Check back in a minute.', 'divi-migration' ),
			esc_html__( 'Maintenance', 'divi-migration' ),
			[ 'response' => 503 ]
		);
	}
}
