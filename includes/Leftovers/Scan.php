<?php

namespace S3S\WP\DiviMigration\Leftovers;

defined( 'ABSPATH' ) || exit;

/**
 * Finds code that still reads Divi data or styles Divi markup.
 *
 * The scan reads the PHP, JavaScript, CSS, HTML and JSON files of the given
 * paths. It skips `node_modules`, `vendor` and hidden folders, folders it
 * cannot read, source maps and files larger than 2 MB.
 */
class Scan {

	/**
	 * File extensions that the scan reads.
	 */
	const EXTENSIONS = [ 'php', 'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'css', 'scss', 'sass', 'less', 'html', 'twig', 'json' ];

	/**
	 * Folder names that the scan skips, with the hidden folders.
	 */
	const SKIP_DIRS = [ 'node_modules', 'vendor' ];

	/**
	 * Largest file that the scan reads, in bytes.
	 */
	const MAX_BYTES = 2097152;

	/**
	 * Characters of a line that a hit shows around its match.
	 */
	const CONTEXT = 60;

	/**
	 * Returns the paths that the scan reads by default: the active theme and
	 * its parent theme.
	 *
	 * @return string[] Absolute paths.
	 */
	public static function default_paths(): array {
		$paths = array_values( array_unique( [ get_stylesheet_directory(), get_template_directory() ] ) );

		/**
		 * Filters the paths that the leftovers code scan reads by default.
		 *
		 * @param string[] $paths Absolute paths of folders or files.
		 */
		$filtered = apply_filters( 's3s_divi_migration_leftovers_scan_paths', $paths );

		return is_array( $filtered ) ? array_values( array_filter( $filtered, 'is_string' ) ) : $paths;
	}

	/**
	 * Returns every match of the code patterns in the paths.
	 *
	 * Each hit has `file`, `line`, `pattern` (the pattern label) and `match`
	 * (the line around the match).
	 *
	 * @param string[]              $paths    Folders or files.
	 * @param array<string, string> $patterns Regular expressions by label.
	 * @return array[] Hits, by file and line.
	 */
	public static function run( array $paths, array $patterns ): array {
		$hits = [];

		foreach ( $paths as $path ) {
			foreach ( self::files( $path ) as $file ) {
				foreach ( self::scan_file( $file, $patterns ) as $hit ) {
					$hits[] = $hit;
				}
			}
		}

		return $hits;
	}

	/**
	 * Returns the files of a path that the scan reads.
	 *
	 * @param string $path Folder or file.
	 * @return string[] Absolute file paths, sorted.
	 */
	public static function files( string $path ): array {
		if ( is_file( $path ) ) {
			return self::readable( $path ) ? [ $path ] : [];
		}

		if ( ! is_dir( $path ) ) {
			return [];
		}

		// Symlinked folders are read once each. The real path of every folder is
		// kept, so a link back to a folder above does not loop.
		$seen      = [ (string) realpath( $path ) => '' ];
		$directory = new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS );
		$filter    = new \RecursiveCallbackFilterIterator(
			$directory,
			function ( \SplFileInfo $file ) use ( &$seen ): bool {
				return ! $file->isDir() || ( self::enters( $file ) && self::first_visit( $file, $seen ) );
			}
		);
		$files     = [];

		foreach ( new \RecursiveIteratorIterator( $filter, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD ) as $file ) {
			$pathname = $file->getPathname();

			if ( $file->isFile() && self::readable( $pathname ) ) {
				$files[] = $pathname;
			}
		}

		sort( $files );

		return $files;
	}

	/**
	 * Tells if the scan enters a folder: a readable folder that is not hidden
	 * and not a dependency folder.
	 *
	 * @param \SplFileInfo $dir Folder.
	 * @return bool
	 */
	private static function enters( \SplFileInfo $dir ): bool {
		$name = $dir->getFilename();

		return $dir->isReadable() && ! str_starts_with( $name, '.' ) && ! in_array( $name, self::SKIP_DIRS, true );
	}

	/**
	 * Tells if a folder is the first one seen with its real path.
	 *
	 * @param \SplFileInfo          $dir  Folder.
	 * @param array<string, string> $seen Real paths seen, with the path that reached each one first.
	 * @return bool
	 */
	private static function first_visit( \SplFileInfo $dir, array &$seen ): bool {
		$real = realpath( $dir->getPathname() );

		if ( false === $real ) {
			return false;
		}

		$seen[ $real ] ??= $dir->getPathname();

		return $seen[ $real ] === $dir->getPathname();
	}

	/**
	 * Tells if the scan reads a file: a known extension, no source map, and
	 * not too large.
	 *
	 * @param string $file File path.
	 * @return bool
	 */
	private static function readable( string $file ): bool {
		$extension = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );

		if ( ! in_array( $extension, self::EXTENSIONS, true ) || str_ends_with( $file, '.map' ) ) {
			return false;
		}

		$size = (int) filesize( $file );

		return $size <= self::MAX_BYTES;
	}

	/**
	 * Returns the hits in one file.
	 *
	 * @param string                $file     File path.
	 * @param array<string, string> $patterns Regular expressions by label.
	 * @return array[]
	 */
	private static function scan_file( string $file, array $patterns ): array {
		$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! is_string( $content ) ) {
			return [];
		}

		$hits = [];

		foreach ( preg_split( '/\r\n|\r|\n/', $content ) as $index => $line ) {
			foreach ( $patterns as $label => $pattern ) {
				if ( 1 !== preg_match( $pattern, $line, $match, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}

				$start  = max( 0, (int) $match[0][1] - self::CONTEXT );
				$hits[] = [
					'file'    => $file,
					'line'    => $index + 1,
					'pattern' => (string) $label,
					'match'   => trim( substr( $line, $start, strlen( $match[0][0] ) + 2 * self::CONTEXT ) ),
				];
			}
		}

		return $hits;
	}
}
