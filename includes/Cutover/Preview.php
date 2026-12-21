<?php

namespace S3S\WP\DiviMigration\Cutover;

// WP-CLI loads this file through preview-boot.php before WordPress, so ABSPATH is not defined yet.
defined( 'ABSPATH' ) || defined( 'WP_CLI' ) || exit;

/**
 * Shows a WP-CLI process the site as the cutover leaves it after a step,
 * without a change to the database.
 *
 * A dry run of the cutover runs its converter passes (step 8) and the site
 * fixes (step 13) in such a process. Up to the step of the spec, the process
 * loads the new theme (step 5), does not load Classic Editor (step 6), reads
 * the page template of step 7 and does not load Bloom (step 11). It loads the
 * plugins that step 3 activates only when the spec asks for it, because a
 * plugin can install itself on load. The filters change only what the
 * process reads. Activation hooks and theme switch hooks do not run.
 *
 * The cutover passes the spec in the environment variable ENV. preview-boot.php
 * reads it and adds the filters before WordPress loads its plugins.
 */
class Preview {

	/**
	 * Environment variable that holds the spec as JSON.
	 */
	const ENV = 'S3S_DIVI_MIGRATION_PREVIEW';

	/**
	 * Plugins that the cutover deactivates, by step.
	 */
	const DEACTIVATED = [
		6  => 'classic-editor',
		11 => 'bloom',
	];

	/**
	 * Builds the spec of the site after a step.
	 *
	 * @param array    $config    Site values, see Config::normalize().
	 * @param int      $step      Last step that the preview applies.
	 * @param string[] $installed Plugin files of the installed plugins, such as `bloom/bloom.php`.
	 * @param string   $template  Template (parent theme) of the new theme.
	 * @param bool     $plugins   Whether the process loads the plugins of step 3. Without it, `skipped` lists them.
	 * @return array{step:int, activate:string[], skipped:string[], deactivate:string[], stylesheet:string, template:string, page_templates:array<int, string>} Spec.
	 */
	public static function spec( array $config, int $step, array $installed, string $template, bool $plugins = false ): array {
		$deactivate = [];
		foreach ( self::DEACTIVATED as $at => $slug ) {
			if ( $step >= $at ) {
				$deactivate = array_merge( $deactivate, self::plugin_files( [ $slug ], $installed ) );
			}
		}

		$page_templates = [];
		if ( $step >= 7 ) {
			foreach ( $config['page_template_ids'] as $id ) {
				$page_templates[ (int) $id ] = (string) $config['page_template'];
			}
		}

		$step_3 = $step >= 3 ? self::plugin_files( $config['plugins'], $installed ) : [];

		return [
			'step'           => $step,
			'activate'       => $plugins ? $step_3 : [],
			'skipped'        => $plugins ? [] : $step_3,
			'deactivate'     => $deactivate,
			'stylesheet'     => $step >= 5 ? (string) $config['new_theme'] : '',
			'template'       => $step >= 5 ? $template : '',
			'page_templates' => $page_templates,
		];
	}

	/**
	 * Returns the plugin files that plugin names point to. WP-CLI names a
	 * plugin by its folder, or by its file name without `.php` when the
	 * plugin is a single file.
	 *
	 * @param string[] $names     Plugin names or plugin files.
	 * @param string[] $installed Plugin files of the installed plugins.
	 * @return string[] Plugin files. A name without an installed plugin is left out.
	 */
	public static function plugin_files( array $names, array $installed ): array {
		$files = [];

		foreach ( $installed as $file ) {
			$name = str_contains( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			if ( in_array( $name, $names, true ) || in_array( $file, $names, true ) ) {
				$files[] = $file;
			}
		}

		return $files;
	}

	/**
	 * Returns the active plugins that the preview loads: the active plugins
	 * with the activated ones added and the deactivated ones removed. As core
	 * does on activation, the list is sorted when a plugin is added.
	 *
	 * @param mixed $plugins Value of the `active_plugins` option.
	 * @param array $spec    Spec, see spec().
	 * @return string[] Plugin files.
	 */
	public static function active_plugins( mixed $plugins, array $spec ): array {
		$plugins = is_array( $plugins ) ? array_values( $plugins ) : [];
		$added   = array_diff( $spec['activate'] ?? [], $plugins );

		if ( [] !== $added ) {
			$plugins = array_merge( $plugins, $added );
			sort( $plugins );
		}

		return array_values( array_diff( $plugins, $spec['deactivate'] ?? [] ) );
	}

	/**
	 * Returns the network-active plugins without the deactivated ones.
	 *
	 * @param mixed $plugins Value of the `active_sitewide_plugins` network option, keyed by plugin file.
	 * @param array $spec    Spec, see spec().
	 * @return mixed The value without the deactivated plugins, or the value as it is when it is not an array.
	 */
	public static function sitewide_plugins( mixed $plugins, array $spec ): mixed {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		return array_diff_key( $plugins, array_flip( $spec['deactivate'] ?? [] ) );
	}

	/**
	 * Returns the filters that show the site of a spec, each as
	 * `[ hook, callback, priority, accepted args ]`.
	 *
	 * @param array $spec Spec, see spec().
	 * @return array<int, array{0:string, 1:callable, 2:int, 3:int}> Filters.
	 */
	public static function hooks( array $spec ): array {
		$hooks = [
			[ 'option_active_plugins', static fn( $plugins ) => self::active_plugins( $plugins, $spec ), 1000, 1 ],
			[ 'site_option_active_sitewide_plugins', static fn( $plugins ) => self::sitewide_plugins( $plugins, $spec ), 1000, 1 ],
		];

		foreach ( [ 'stylesheet', 'template' ] as $option ) {
			$value = (string) ( $spec[ $option ] ?? '' );
			if ( '' !== $value ) {
				$hooks[] = [ "pre_option_{$option}", static fn() => $value, 1000, 0 ];
			}
		}

		$templates = $spec['page_templates'] ?? [];
		if ( is_array( $templates ) && [] !== $templates ) {
			$hooks[] = [
				'get_post_metadata',
				static function ( $value, $post_id, $meta_key ) use ( $templates ) {
					if ( '_wp_page_template' !== $meta_key || ! isset( $templates[ (int) $post_id ] ) ) {
						return $value;
					}

					// Core returns the first item for a single value.
					return [ (string) $templates[ (int) $post_id ] ];
				},
				1000,
				3,
			];
		}

		return $hooks;
	}

	/**
	 * Reads the spec from the environment.
	 *
	 * @return array|null Spec, or null when the variable is not set or holds no JSON object.
	 */
	public static function from_env(): ?array {
		$json = getenv( self::ENV );
		if ( ! is_string( $json ) || '' === $json ) {
			return null;
		}

		$spec = json_decode( $json, true );

		return is_array( $spec ) ? $spec : null;
	}

	/**
	 * Describes a spec in one line for the log.
	 *
	 * @param array $spec Spec, see spec().
	 * @return string Description.
	 */
	public static function describe( array $spec ): string {
		$parts = [];

		if ( ! empty( $spec['activate'] ) ) {
			$parts[] = 'loads ' . implode( ', ', $spec['activate'] );
		}
		if ( ! empty( $spec['skipped'] ) ) {
			$parts[] = 'does not load the step 3 plugins ' . implode( ', ', $spec['skipped'] );
		}
		if ( ! empty( $spec['deactivate'] ) ) {
			$parts[] = 'does not load ' . implode( ', ', $spec['deactivate'] );
		}
		if ( ! empty( $spec['stylesheet'] ) ) {
			$parts[] = "uses the theme {$spec['stylesheet']}";
		}
		if ( ! empty( $spec['page_templates'] ) ) {
			$parts[] = 'reads the page template of step 7';
		}

		$what = [] === $parts ? 'changes nothing' : implode( '; ', $parts );

		return "Preview of the site after step {$spec['step']}: the process {$what}. The database does not change.";
	}
}
