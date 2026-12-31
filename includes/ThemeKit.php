<?php

namespace S3S\WP\DiviMigration;

use S3S\WP\DiviMigration\Rules\Slider;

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
	 * Stylesheet of the kit that imports the other stylesheets.
	 */
	const CSS_INDEX = 'css/index.css';

	/**
	 * Stylesheet that the copy builds from CSS_INDEX and its imports, for a
	 * theme without a build.
	 */
	const CSS_BUNDLE = 'css/index.bundle.css';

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
	 * WooCommerce template modes: `classic` copies the theme templates that
	 * render WooCommerce's classic templates, `blocks` copies none, so
	 * WooCommerce's block templates render.
	 */
	const WOOCOMMERCE_MODES = [ 'classic', 'blocks' ];

	/**
	 * Kit folder of the classic WooCommerce templates.
	 */
	const WOOCOMMERCE_DIR = 'woocommerce';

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
	 * The WooCommerce mode comes from the `woocommerce` option, else from the
	 * map's `woocommerce` value. When the two differ, the copy stops, because
	 * the templates and the converted pages must use the same mode. Without
	 * both, the mode is `classic` when WooCommerce is active, and `none`
	 * otherwise: the copy writes no WooCommerce template.
	 *
	 * @param string $theme_dir Theme folder.
	 * @param array  $values    Options: `namespace` (required), `text-domain`,
	 *                          `prefix`, `php-dir`, `css-dir`, `woocommerce`
	 *                          (`classic` or `blocks`) and `map-woocommerce`
	 *                          (the map's `woocommerce` value).
	 * @return array{theme_dir: string, namespace: string, text_domain: string, prefix: string, php_dir: string, css_dir: string, woocommerce: string, map_woocommerce: string, add_woocommerce: bool}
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

		$woocommerce = trim( (string) ( $values['woocommerce'] ?? '' ) );
		$from_map    = trim( (string) ( $values['map-woocommerce'] ?? '' ) );

		if ( '' !== $woocommerce && '' !== $from_map && $woocommerce !== $from_map ) {
			throw new \InvalidArgumentException( sprintf( 'The --woocommerce option is %1$s, but the map sets woocommerce to %2$s. Use one mode, so the templates and the converted pages match.', $woocommerce, $from_map ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		$woocommerce = '' !== $woocommerce ? $woocommerce : $from_map;

		if ( '' === $woocommerce ) {
			$woocommerce = $this->woocommerce_active() ? 'classic' : 'none';
		} elseif ( ! in_array( $woocommerce, self::WOOCOMMERCE_MODES, true ) ) {
			throw new \InvalidArgumentException( sprintf( 'The --woocommerce option must be %s.', implode( ' or ', self::WOOCOMMERCE_MODES ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- WP-CLI prints the message as text.
		}

		return [
			'theme_dir'       => $real,
			'namespace'       => $namespace,
			'text_domain'     => $text_domain,
			'prefix'          => $prefix,
			'php_dir'         => self::relative_dir( (string) ( $values['php-dir'] ?? self::PHP_DIR ), 'php-dir' ),
			'css_dir'         => self::relative_dir( (string) ( $values['css-dir'] ?? self::CSS_DIR ), 'css-dir' ),
			'woocommerce'     => $woocommerce,
			'map_woocommerce' => $from_map,
			'add_woocommerce' => 'classic' === trim( (string) ( $values['woocommerce'] ?? '' ) ),
		];
	}

	/**
	 * Lists the files that a copy writes, with their contents and status:
	 * `create` (new file), `unchanged` (same contents), `overwrite` (other
	 * contents, with `$force`) or `exists` (other contents, without `$force`).
	 * A template or template part of the theme with other contents is `kept`,
	 * also with `$force`: the site owns it. In a theme that already has the
	 * kit, a missing template or template part is `skipped` without
	 * `$templates`: the site removed it. The WooCommerce templates are not
	 * `skipped` when the theme has none of them and the command asks for the
	 * `classic` mode: the first copy can be older than WooCommerce. The list
	 * also holds CSS_BUNDLE, which has the contents of CSS_INDEX with each
	 * import in place.
	 *
	 * @param array $options   Options from options().
	 * @param bool  $force     Whether to overwrite files with other contents.
	 * @param bool  $templates Whether to copy missing templates and template parts to a theme that already has the kit.
	 * @return array<int, array{file: string, target: string, status: string, contents: string}>
	 * @throws \RuntimeException When a kit file cannot be read.
	 */
	public function plan( array $options, bool $force, bool $templates = false ): array {
		$plan = [];

		$sources = $this->sources();

		if ( 'classic' === ( $options['woocommerce'] ?? '' ) ) {
			$sources = array_merge( $sources, $this->woocommerce_sources() );
		}

		$files = [];

		foreach ( $sources as $source => $relative ) {
			$files[ $relative ] = $this->contents( $source, $options );

			if ( self::CSS_INDEX === $relative ) {
				$files[ self::CSS_BUNDLE ] = $this->bundle( $files[ $relative ], $options );
			}
		}

		// The site edits these folders, so a copy never replaces their files.
		$site_folders = [ self::TEMPLATES_DIR, self::PARTS_DIR, self::WOOCOMMERCE_DIR ];
		$has_kit      = is_file( $options['theme_dir'] . '/' . $options['php_dir'] . '/Kit.php' );
		$add_shop     = ( $options['add_woocommerce'] ?? false ) && [] === array_filter( $this->woocommerce_templates(), fn( string $file ) => file_exists( $options['theme_dir'] . '/' . $file ) );

		foreach ( $files as $relative => $contents ) {
			$target       = $options['theme_dir'] . '/' . $this->target_path( $relative, $options );
			$folder       = strstr( $relative, '/', true );
			$is_site_file = in_array( $folder, $site_folders, true );
			$is_wanted    = $templates || ( $add_shop && self::WOOCOMMERCE_DIR === $folder );
			$status       = $has_kit && $is_site_file && ! $is_wanted ? 'skipped' : 'create';

			if ( file_exists( $target ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				$current = is_file( $target ) ? file_get_contents( $target ) : false;

				if ( $current === $contents ) {
					$status = 'unchanged';
				} elseif ( $is_site_file ) {
					$status = 'kept';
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
	 * Kit.php goes last: it marks a theme that has the kit, so a copy that
	 * fails can run again with all its files.
	 *
	 * @param array $plan Plan from plan().
	 * @return void
	 * @throws \RuntimeException When a folder or a file cannot be written.
	 */
	public function write( array $plan ): void {
		usort( $plan, fn( array $a, array $b ) => ( 'Kit.php' === basename( $a['target'] ) ) <=> ( 'Kit.php' === basename( $b['target'] ) ) );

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
	 * @param array    $options Options from options().
	 * @param string[] $skipped Files of the plan that the copy skipped, relative to the theme.
	 * @return string[]
	 */
	public function instructions( array $options, array $skipped = [] ): array {
		$class  = '\\' . $options['namespace'] . '\\' . self::NAMESPACE_TOKEN . '\\Kit';
		$css    = $this->target_path( self::CSS_INDEX, $options );
		$bundle = $this->target_path( self::CSS_BUNDLE, $options );

		return [
			'Add to functions.php:',
			sprintf( "\trequire_once __DIR__ . '/%s/Kit.php';", $options['php_dir'] ),
			sprintf( "\t%s::register();", $class ),
			sprintf( 'Import %s first in the theme stylesheet source, so the build inlines it:', $css ),
			sprintf( "\t@import \"<path from the stylesheet source>/%s\";", $css ),
			sprintf( 'Or, without a build, enqueue %s, which holds all the imported styles:', $bundle ),
			sprintf( "\twp_enqueue_style( '%s-divi-compat', get_theme_file_uri( '%s' ), [], wp_get_theme()->get( 'Version' ) );", $options['text_domain'], $bundle ),
			'And add it to the editor styles, in an after_setup_theme callback:',
			sprintf( "\tadd_editor_style( '%s' );", $bundle ),
			sprintf( 'Merge %s/theme.json into the theme.json:', $this->kit_dir ),
			"\tsettings.viewport, settings.typography.fluid, settings.custom.kit,",
			"\tstyles.spacing.blockGap, styles.elements.heading and button,",
			"\tstyles.blocks core/group and core/columns variations,",
			"\tcustomTemplates and templateParts for the page templates and parts.",
			"\tSet settings.custom.kit to the Divi site's values: spacing caps from content_width, gutter, sidebar width, tablet and phone body sizes.",
			'Replace parts/sidebar.html with the blocks of the sidebar-1 widget area, and parts/post-header.html and parts/post-comments.html with the blocks of the site\'s single template.',
			...$this->woocommerce_instructions( $options, $skipped ),
		];
	}

	/**
	 * Returns the lines that give the theme.json values of the slide title
	 * sizes, which Divi derives from the customizer's heading size.
	 *
	 * @param Settings $settings Settings read from Divi's theme options.
	 * @return string[]
	 */
	public function slide_title_instructions( Settings $settings ): array {
		$names  = [
			'desktop' => 'slideTitleSize',
			'tablet'  => 'slideTitleSizeTablet',
			'phone'   => 'slideTitleSizePhone',
		];
		$values = array_filter( $settings->slide_title_sizes() );

		if ( [] === $values ) {
			return [ 'Slide titles keep Divi\'s sizes: leave slideTitleSize, slideTitleSizeTablet and slideTitleSizePhone out of settings.custom.kit.' ];
		}

		$lines = [ 'Set the slide title sizes from Divi\'s heading size option in settings.custom.kit:' ];

		foreach ( $values as $viewport => $size ) {
			$lines[] = sprintf( "\t\"%s\": \"%s\"", $names[ $viewport ], $size );
		}

		$missing = array_diff_key( $names, $values );

		if ( [] !== $missing ) {
			$lines[] = sprintf( "\tLeave %s out.", implode( ' and ', $missing ) );
		}

		return $lines;
	}

	/**
	 * Returns the lines that give the theme.json values of the module sizes
	 * from Divi's module customizer. The converted blocks have classes for
	 * these sizes, and the kit styles the classes.
	 *
	 * @param ModuleCustomizer $customizer Sizes of Divi's module customizer.
	 * @param Settings         $settings   Settings read from Divi's theme options.
	 * @return string[]
	 */
	public function module_size_instructions( ModuleCustomizer $customizer, Settings $settings ): array {
		$values = $customizer->theme_values();

		// The slide holds the padding of its text box, except next to an image.
		foreach ( [ 'sliderPadding', 'fullwidthSliderPadding' ] as $name ) {
			if ( isset( $values[ $name ] ) ) {
				$values[ $name . 'Text' ] = $values[ $name ];
				$values[ $name ]          = Slider::theme_padding( $values[ $name ], $settings );
			}
		}

		if ( [] === $values ) {
			return [];
		}

		$lines = [ 'Set the module sizes from Divi\'s module customizer in settings.custom.kit:' ];

		foreach ( $values as $name => $value ) {
			$lines[] = sprintf( "\t\"%s\": \"%s\"", $name, $value );
		}

		return $lines;
	}

	/**
	 * Returns the lines about the WooCommerce templates of a copy.
	 *
	 * In `blocks` mode, the theme templates that still hold the
	 * `woocommerce/legacy-template` block are listed: they render the classic
	 * templates until someone deletes them.
	 *
	 * @param array    $options Options from options().
	 * @param string[] $skipped Files of the plan that the copy skipped, relative to the theme.
	 * @return string[]
	 */
	public function woocommerce_instructions( array $options, array $skipped = [] ): array {
		$mode      = $options['woocommerce'] ?? 'none';
		$templates = array_diff( $this->woocommerce_templates(), $skipped );

		if ( 'classic' === $mode && [] === $templates ) {
			return [ 'WooCommerce: the theme has no classic template, so WooCommerce\'s block templates render. Pass --woocommerce=classic to copy the classic templates.' ];
		}

		if ( 'classic' === $mode ) {
			return [
				sprintf( 'WooCommerce: classic templates. %s hold the woocommerce/legacy-template block, which renders WooCommerce\'s classic templates. A template the theme already has with other contents is kept. Cart, checkout and account pages keep their shortcodes.', implode( ', ', $templates ) ),
			];
		}

		if ( 'blocks' !== $mode ) {
			return [ 'WooCommerce is not active: no WooCommerce templates were copied. Pass --woocommerce=classic or --woocommerce=blocks to choose them.' ];
		}

		$legacy = [];

		foreach ( glob( $options['theme_dir'] . '/' . self::TEMPLATES_DIR . '/*.html' ) ?: [] as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$contents = (string) file_get_contents( $file );

			if ( str_contains( $contents, '<!-- wp:woocommerce/legacy-template' ) ) {
				$legacy[] = self::TEMPLATES_DIR . '/' . basename( $file );
			}
		}

		$lines = [ 'WooCommerce: block templates. The kit copies no WooCommerce template, so WooCommerce\'s block templates render.' ];

		$lines[] = 'blocks' === ( $options['map_woocommerce'] ?? '' )
			? "\tconvert with this map replaces the cart and checkout shortcodes with the Cart and Checkout blocks, and puts the account shortcode in a Shortcode block."
			: "\tSet \"woocommerce\": \"blocks\" in the migration map, so convert replaces the cart and checkout shortcodes with the Cart and Checkout blocks.";

		if ( [] !== $legacy ) {
			$lines[] = sprintf( "\tThese theme templates hold the woocommerce/legacy-template block and still render the classic templates: %s. Delete them to use the block templates.", implode( ', ', $legacy ) );
		}

		return $lines;
	}

	/**
	 * Whether WooCommerce is active on the site that runs the copy.
	 *
	 * @return bool
	 */
	protected function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Lists the theme templates of the classic WooCommerce mode.
	 *
	 * @return string[] Paths relative to the theme folder.
	 */
	public function woocommerce_templates(): array {
		return array_values(
			array_map(
				fn( string $relative ) => self::TEMPLATES_DIR . '/' . substr( $relative, strlen( self::WOOCOMMERCE_DIR ) + 1 ),
				$this->woocommerce_sources()
			)
		);
	}

	/**
	 * Lists the classic WooCommerce templates of the kit, keyed by absolute
	 * path, with their path in the kit.
	 *
	 * @return array<string, string>
	 */
	private function woocommerce_sources(): array {
		$files = [];

		foreach ( glob( $this->kit_dir . '/' . self::WOOCOMMERCE_DIR . '/*.html' ) ?: [] as $file ) {
			$path           = wp_normalize_path( $file );
			$files[ $path ] = self::WOOCOMMERCE_DIR . '/' . basename( $path );
		}

		ksort( $files );

		return $files;
	}

	/**
	 * Lists the kit files to copy, keyed by absolute path, with their path in
	 * the kit. The theme.json fragment and the WooCommerce templates are left
	 * out.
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
			'php'                 => $options['php_dir'],
			'css'                 => $options['css_dir'],
			'styles'              => self::STYLES_DIR,
			'templates'           => self::TEMPLATES_DIR,
			'parts'               => self::PARTS_DIR,
			self::WOOCOMMERCE_DIR => self::TEMPLATES_DIR,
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
		$contents = is_readable( $source ) ? file_get_contents( $source ) : false;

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
	 * Returns the index stylesheet with each `@import` line replaced by the
	 * contents of its file. An empty line separates the files.
	 *
	 * @param string $index   Contents of the index stylesheet.
	 * @param array  $options Options from options().
	 * @return string
	 * @throws \RuntimeException When an imported file cannot be read.
	 */
	private function bundle( string $index, array $options ): string {
		$bundle = (string) preg_replace_callback(
			'/^@import "\.\/([^"]+)";\R?/m',
			fn( array $matches ) => $this->contents( $this->kit_dir . '/' . dirname( self::CSS_INDEX ) . '/' . $matches[1], $options ) . "\n",
			$index
		);

		return rtrim( $bundle ) . "\n";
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
