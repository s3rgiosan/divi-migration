<?php

namespace S3S\WP\DiviMigration\Cutover;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Prints cutover lines to the screen and appends them to the log file.
 *
 * Every line loses the values of `content` attributes, which can hold a site
 * verification token, and the administrator login.
 */
class Log {

	/**
	 * Log file. Empty until the log directory exists.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * Administrator login to hide.
	 *
	 * @var string
	 */
	private string $login;

	/**
	 * Sets the login that the log hides.
	 *
	 * @param string $login Administrator login.
	 */
	public function __construct( string $login ) {
		$this->login = $login;
	}

	/**
	 * Creates the log file with mode 600. Later lines are appended to it.
	 *
	 * @param string $file Path of the log file.
	 * @return void
	 */
	public function open( string $file ): void {
		file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		self::lock_file( $file );
		$this->file = $file;
	}

	/**
	 * Returns the path of the log file.
	 *
	 * @return string Path, or an empty string before open().
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Prints a text and appends it to the log file, without secrets.
	 *
	 * @param string $text Text, one or more lines.
	 * @return void
	 */
	public function line( string $text ): void {
		$clean = $this->clean( $text );
		WP_CLI::log( $clean );
		$this->append( $clean );
	}

	/**
	 * Prints a text to STDERR and appends it to the log file, without secrets.
	 *
	 * @param string $text Text, one or more lines.
	 * @return void
	 */
	public function error_line( string $text ): void {
		$clean = $this->clean( $text );
		fwrite( STDERR, $clean . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$this->append( $clean );
	}

	/**
	 * Removes the secrets from a text.
	 *
	 * @param string $text Text.
	 * @return string Text with `content` values and the login replaced.
	 */
	public function clean( string $text ): string {
		return self::scrub_login( self::redact( $text ), $this->login );
	}

	/**
	 * Replaces the value of every `content="..."` and `content='...'` attribute.
	 *
	 * @param string $text Text.
	 * @return string Text with `[redacted]` values.
	 */
	public static function redact( string $text ): string {
		return (string) preg_replace(
			[ '/content="[^"]*"/', "/content='[^']*'/" ],
			[ 'content="[redacted]"', "content='[redacted]'" ],
			$text
		);
	}

	/**
	 * Replaces the login with `<admin>` where it is a whole word.
	 *
	 * Letters, digits, `_`, `-`, `<` and `>` count as part of a word, so
	 * "wp-admin" and "administrator" stay as they are for the login "admin".
	 *
	 * @param string $text  Text.
	 * @param string $login Login.
	 * @return string Text without the login.
	 */
	public static function scrub_login( string $text, string $login ): string {
		if ( '' === $login ) {
			return $text;
		}

		$pattern = '/(?<![A-Za-z0-9_<>-])' . preg_quote( $login, '/' ) . '(?![A-Za-z0-9_<>-])/';

		return (string) preg_replace( $pattern, '<admin>', $text );
	}

	/**
	 * Sets mode 600 on a file, after it removes its access control lists.
	 *
	 * A default ACL on the parent folder can give other users access.
	 *
	 * @param string $path File path.
	 * @return void
	 */
	public static function lock_file( string $path ): void {
		if ( ! file_exists( $path ) ) {
			return;
		}

		self::remove_acl( $path );
		chmod( $path, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	}

	/**
	 * Sets mode 700 on a directory, after it removes its access control lists.
	 *
	 * The mode also clears the setgid bit that the directory can inherit. Call
	 * it only on a directory that the cutover created.
	 *
	 * @param string $path Directory path.
	 * @return void
	 */
	public static function lock_dir( string $path ): void {
		self::remove_acl( $path );
		chmod( $path, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	}

	/**
	 * Appends a text to the log file.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function append( string $text ): void {
		if ( '' === $this->file ) {
			return;
		}

		file_put_contents( $this->file, $text . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Removes the access control lists of a path when `setfacl` exists.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	private static function remove_acl( string $path ): void {
		$setfacl = trim( (string) shell_exec( 'command -v setfacl 2>/dev/null' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec

		if ( '' === $setfacl ) {
			return;
		}

		shell_exec( escapeshellarg( $setfacl ) . ' -b ' . escapeshellarg( $path ) . ' 2>/dev/null' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
	}
}
