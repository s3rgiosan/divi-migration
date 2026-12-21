<?php

namespace S3S\WP\DiviMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Copies the Divi compatibility kit (`kit/` in the plugin) into a block
 * theme: the PHP modules, the stylesheets, the style variation partials,
 * and the page templates and template parts.
 *
 * The copy makes the theme independent of this plugin. The PHP files get the
 * theme's namespace, text domain and hook prefix in place of the kit's
 * placeholders. The theme.json fragment is not copied: the theme merges it
 * into its own theme.json.
 */
class ThemeKit {

	/**
	 * Namespace of the kit's PHP files. A copy uses `<namespace>\DiviCompat`.
	 */
	const NAMESPACE_TOKEN = 'DiviCompat';

	/**
	 * Text domain of the kit's PHP strings.
	 */
	const TEXT_DOMAIN_TOKEN = 'divi-compat';

	/**
	 * Prefix of the kit's hook names.
	 */
	const PREFIX_TOKEN = 'divi_compat';

	/**
	 * Default folder of the PHP files, relative to the theme.
	 */
	const PHP_DIR = 'includes/DiviCompat';

	/**
	 * Default folder of the stylesheets, relative to the theme.
	 */
	const CSS_DIR = 'assets/css/divi-compat';

	/**
	 * Folder of the style variation partials, relative to the theme. WordPress
	 * reads them from this folder.
	 */
	const STYLES_DIR = 'styles';

	/**
	 * Folder of the block templates, relative to the theme.
	 */
	const TEMPLATES_DIR = 'templates';

	/**
	 * Folder of the template parts, relative to the theme.
	 */
	const PARTS_DIR = 'parts';

	/**
	 * Kit folder.
	 *
	 * @var string
	 */
	private string $kit_dir;

	/**
	 * Constructor.
	 *
	 * @param string $kit_dir Kit folder. Default: `kit/` in the plugin.
	 */
	public function __construct( string $kit_dir = '' ) {
		$this->kit_dir = untrailingslashit( '' !== $kit_dir ? $kit_dir : S3S_DIVI_MIGRATION_PATH . 'kit' );
	}

	/**
	 * Returns the kit folder.
	 *
	 * @return string
	 */
	public function kit_dir(): string {
		return $this->kit_dir;
	}

	/**
	 * Checks the copy options and fills in the defaults.
	 *
	 * @param string $theme_dir Theme folder.
	 * @param array  $values    Options: `namespace` (required), `text-domain`,
	 *                          `prefix`, `php-dir` and `css-dir`.
	 * @return array{theme_dir: string, namespace: string, text_domain: string, prefix: string, php_dir: string, css_dir: string}
	 * @throws \InvalidArgumentException When an option is not valid.
	 */
	public function options( string $theme_dir, array $values ): array {
		$real = realpath( $theme_dir );

		if ( false === $real || ! is_dir( $real ) ) {
			throw new \InvalidArgumentException( sprintf( 'The theme folder %s does not exist.', $theme_dir ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		if ( ! is_file( $real . '/style.css' ) ) {
			throw new \InvalidArgumentException( sprintf( 'The folder %s has no style.css. Pass the folder of a theme.', $real ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		$namespace = ltrim( trim( (string) ( $values['namespace'] ?? '' ) ), '\\' );

		if ( 1 !== preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $namespace ) ) {
			throw new \InvalidArgumentException( 'Pass the theme\'s PHP namespace with --namespace, for example --namespace=Acme\\Theme.' );
		}

		$text_domain = trim( (string) ( $values['text-domain'] ?? '' ) );

		if ( '' === $text_domain ) {
			$headers     = get_file_data( $real . '/style.css', [ 'text_domain' => 'Text Domain' ] );
			$text_domain = trim( (string) ( $headers['text_domain'] ?? '' ) );
		}

		if ( '' === $text_domain ) {
			$text_domain = basename( $real );
		}

		if ( 1 !== preg_match( '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $text_domain ) ) {
			throw new \InvalidArgumentException( sprintf( 'The text domain %s is not valid. Use lowercase letters, digits and hyphens, or pass --text-domain.', $text_domain ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		$prefix = trim( (string) ( $values['prefix'] ?? '' ) );

		if ( '' === $prefix ) {
			$prefix = str_replace( '-', '_', $text_domain );
		}

		if ( 1 !== preg_match( '/^[a-z_][a-z0-9_]*$/', $prefix ) ) {
			throw new \InvalidArgumentException( sprintf( 'The hook prefix %s is not valid. Use lowercase letters, digits and underscores.', $prefix ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		return [
			'theme_dir'   => $real,
			'namespace'   => $namespace,
			'text_domain' => $text_domain,
			'prefix'      => $prefix,
			'php_dir'     => self::relative_dir( (string) ( $values['php-dir'] ?? self::PHP_DIR ), 'php-dir' ),
			'css_dir'     => self::relative_dir( (string) ( $values['css-dir'] ?? self::CSS_DIR ), 'css-dir' ),
		];
	}

	/**
	 * Lists the files that a copy writes, with their contents and status:
	 * `create` (new file), `unchanged` (same contents), `overwrite` (other
	 * contents, with `$force`) or `exists` (other contents, without `$force`).
	 *
	 * @param array $options Options from options().
	 * @param bool  $force   Whether to overwrite files with other contents.
	 * @return array<int, array{file: string, target: string, status: string, contents: string}>
	 * @throws \RuntimeException When a kit file cannot be read.
	 */
	public function plan( array $options, bool $force ): array {
		$plan = [];

		foreach ( $this->sources() as $source => $relative ) {
			$target   = $options['theme_dir'] . '/' . $this->target_path( $relative, $options );
			$contents = $this->contents( $source, $options );
			$status   = 'create';

			if ( file_exists( $target ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				$current = is_file( $target ) ? file_get_contents( $target ) : false;

				if ( $current === $contents ) {
					$status = 'unchanged';
				} else {
					$status = $force && is_file( $target ) ? 'overwrite' : 'exists';
				}
			}

			$plan[] = [
				'file'     => $this->target_path( $relative, $options ),
				'target'   => $target,
				'status'   => $status,
				'contents' => $contents,
			];
		}

		return $plan;
	}

	/**
	 * Writes the files of a plan whose status is `create` or `overwrite`.
	 *
	 * @param array $plan Plan from plan().
	 * @return void
	 * @throws \RuntimeException When a folder or a file cannot be written.
	 */
	public function write( array $plan ): void {
		foreach ( $plan as $row ) {
			if ( ! in_array( $row['status'], [ 'create', 'overwrite' ], true ) ) {
				continue;
			}

			$dir = dirname( $row['target'] );

			if ( ! wp_mkdir_p( $dir ) ) {
				throw new \RuntimeException( sprintf( 'Cannot create the folder %s.', $dir ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A theme file that WP-CLI writes.
			if ( false === file_put_contents( $row['target'], $row['contents'] ) ) {
				throw new \RuntimeException( sprintf( 'Cannot write %s.', $row['target'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
			}
		}
	}

	/**
	 * Returns the lines that tell what the theme must add to load the kit.
	 *
	 * @param array $options Options from options().
	 * @return string[]
	 */
	public function instructions( array $options ): array {
		$class = '\\' . $options['namespace'] . '\\' . self::NAMESPACE_TOKEN . '\\Kit';
		$css   = $options['css_dir'] . '/index.css';

		return [
			'Add to functions.php:',
			sprintf( "\trequire_once __DIR__ . '/%s/Kit.php';", $options['php_dir'] ),
			sprintf( "\t%s::register();", $class ),
			sprintf( 'Import %s first in the theme stylesheet source, so the build inlines it:', $css ),
			sprintf( "\t@import \"<path from the stylesheet source>/%s\";", $css ),
			'Or, without a build, enqueue it as is:',
			sprintf( "\twp_enqueue_style( '%s-divi-compat', get_theme_file_uri( '%s' ), [], wp_get_theme()->get( 'Version' ) );", $options['text_domain'], $css ),
			sprintf( 'Merge %s/theme.json into the theme.json:', $this->kit_dir ),
			"\tsettings.viewport, settings.typography.fluid, settings.custom.diviCompat,",
			"\tstyles.spacing.blockGap, styles.elements.heading and button,",
			"\tstyles.blocks core/group and core/columns variations,",
			"\tcustomTemplates and templateParts for the page templates and parts.",
			"\tSet settings.custom.diviCompat to the Divi site's values: spacing caps from content_width, gutter, sidebar width, tablet and phone body sizes.",
			'Replace parts/sidebar.html with the blocks of the sidebar-1 widget area, and parts/post-header.html and parts/post-comments.html with the blocks of the site\'s single template.',
		];
	}

	/**
	 * Lists the kit files to copy, keyed by absolute path, with their path in
	 * the kit. The theme.json fragment is left out.
	 *
	 * @return array<string, string>
	 * @throws \RuntimeException When the kit folder is missing.
	 */
	private function sources(): array {
		if ( ! is_dir( $this->kit_dir ) ) {
			throw new \RuntimeException( sprintf( 'The kit folder %s is missing.', $this->kit_dir ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		$files = [];

		foreach ( [ 'php', 'css', 'styles', 'templates', 'parts' ] as $folder ) {
			$dir = $this->kit_dir . '/' . $folder;

			if ( ! is_dir( $dir ) ) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $iterator as $file ) {
				if ( ! $file instanceof \SplFileInfo || ! $file->isFile() ) {
					continue;
				}

				$path           = wp_normalize_path( $file->getPathname() );
				$files[ $path ] = substr( $path, strlen( wp_normalize_path( $this->kit_dir ) ) + 1 );
			}
		}

		ksort( $files );

		return $files;
	}

	/**
	 * Returns the path of a kit file in the theme.
	 *
	 * @param string $relative Path in the kit, such as `php/Kit.php`.
	 * @param array  $options  Options from options().
	 * @return string Path relative to the theme folder.
	 */
	private function target_path( string $relative, array $options ): string {
		[ $folder, $rest ] = explode( '/', $relative, 2 );

		$dirs = [
			'php'       => $options['php_dir'],
			'css'       => $options['css_dir'],
			'styles'    => self::STYLES_DIR,
			'templates' => self::TEMPLATES_DIR,
			'parts'     => self::PARTS_DIR,
		];

		return $dirs[ $folder ] . '/' . $rest;
	}

	/**
	 * Returns the contents of a kit file for the theme: a PHP file gets the
	 * theme's namespace, text domain and hook prefix.
	 *
	 * @param string $source  Kit file.
	 * @param array  $options Options from options().
	 * @return string
	 * @throws \RuntimeException When the file cannot be read.
	 */
	private function contents( string $source, array $options ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$contents = file_get_contents( $source );

		if ( false === $contents ) {
			throw new \RuntimeException( sprintf( 'Cannot read %s.', $source ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		if ( ! str_ends_with( $source, '.php' ) ) {
			return $contents;
		}

		$namespace = $options['namespace'] . '\\' . self::NAMESPACE_TOKEN;
		$contents  = (string) preg_replace_callback(
			'/^namespace ' . self::NAMESPACE_TOKEN . ';$/m',
			fn() => 'namespace ' . $namespace . ';',
			$contents
		);

		return strtr(
			$contents,
			[
				"'" . self::TEXT_DOMAIN_TOKEN . "'" => "'" . $options['text_domain'] . "'",
				self::PREFIX_TOKEN . '_'            => $options['prefix'] . '_',
			]
		);
	}

	/**
	 * Checks a folder option: a relative path without `.` or `..` parts.
	 *
	 * @param string $value  Folder.
	 * @param string $option Option name.
	 * @return string Folder without slashes at the ends.
	 * @throws \InvalidArgumentException When the folder is not valid.
	 */
	private static function relative_dir( string $value, string $option ): string {
		$dir = trim( wp_normalize_path( $value ), '/' );

		if ( path_is_absolute( $value ) || 1 !== preg_match( '#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#', $dir ) ) {
			throw new \InvalidArgumentException( sprintf( 'The --%s option must be a folder inside the theme, such as %s.', $option, 'php-dir' === $option ? self::PHP_DIR : self::CSS_DIR ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		return $dir;
	}
}
