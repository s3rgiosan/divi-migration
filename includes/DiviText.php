<?php

namespace S3S\WP\DiviMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Translates the strings that Divi prints on the front end, in its
 * `et_builder` text domain and the site locale.
 *
 * Divi loads this domain from the builder's language folder of the parent
 * theme. When the domain is not loaded, for example because another theme
 * is active during the conversion, the translation comes from the file that
 * WordPress would load for Divi: `et_builder-<locale>.mo` in the themes
 * folder of the WordPress language folder first, then `<locale>.mo` in the
 * builder's language folder of the Divi or Extra theme. Without a file, the
 * string stays in English, as on Divi. The gettext filters apply, as for a
 * string that Divi translates.
 */
class DiviText {

	/**
	 * Divi's text domain of the builder strings.
	 */
	const DOMAIN = 'et_builder';

	/**
	 * Builder language folder in a Divi theme.
	 */
	const LANGUAGES = 'includes/builder/languages';

	/**
	 * Locales whose translation file was looked for.
	 *
	 * @var array<string, true>
	 */
	private static array $searched = [];

	/**
	 * Returns the translation of a string.
	 *
	 * @param string $text    String.
	 * @param string $context Translation context.
	 * @return string
	 */
	public static function translate( string $text, string $context = '' ): string {
		$translation = (string) self::translations()->translate( $text, '' !== $context ? $context : null );

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core gettext filters, as translate() applies them.
		if ( '' === $context ) {
			$translation = apply_filters( 'gettext', $translation, $text, self::DOMAIN );
			return apply_filters( 'gettext_' . self::DOMAIN, $translation, $text, self::DOMAIN );
		}

		$translation = apply_filters( 'gettext_with_context', $translation, $text, $context, self::DOMAIN );
		return apply_filters( 'gettext_with_context_' . self::DOMAIN, $translation, $text, $context, self::DOMAIN );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Returns the translation of the singular or plural form of a string for
	 * a number.
	 *
	 * @param string $single  Singular form.
	 * @param string $plural  Plural form.
	 * @param int    $number  Number.
	 * @param string $context Translation context.
	 * @return string
	 */
	public static function translate_plural( string $single, string $plural, int $number, string $context = '' ): string {
		$translation = (string) self::translations()->translate_plural( $single, $plural, $number, '' !== $context ? $context : null );

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core gettext filters, as _n() and _nx() apply them.
		if ( '' === $context ) {
			$translation = apply_filters( 'ngettext', $translation, $single, $plural, $number, self::DOMAIN );
			return apply_filters( 'ngettext_' . self::DOMAIN, $translation, $single, $plural, $number, self::DOMAIN );
		}

		$translation = apply_filters( 'ngettext_with_context', $translation, $single, $plural, $number, $context, self::DOMAIN );
		return apply_filters( 'ngettext_with_context_' . self::DOMAIN, $translation, $single, $plural, $number, $context, self::DOMAIN );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Returns the translation files that WordPress would load for Divi in a
	 * locale, in the order it tries them.
	 *
	 * @param string $locale Locale.
	 * @return string[]
	 */
	public static function files( string $locale ): array {
		$files = [ WP_LANG_DIR . '/themes/' . self::DOMAIN . '-' . $locale . '.mo' ];

		foreach ( DiviVersion::THEMES as $stylesheet ) {
			$theme = wp_get_theme( $stylesheet );

			if ( $theme->exists() ) {
				$files[] = $theme->get_stylesheet_directory() . '/' . self::LANGUAGES . '/' . $locale . '.mo';
			}
		}

		return $files;
	}

	/**
	 * Returns the translations of the domain, and loads them from Divi's
	 * file when the domain is not loaded.
	 *
	 * @return \Translations|\NOOP_Translations|\WP_Translations
	 */
	private static function translations() {
		$translations = get_translations_for_domain( self::DOMAIN );

		if ( is_textdomain_loaded( self::DOMAIN ) ) {
			return $translations;
		}

		$locale = determine_locale();

		if ( isset( self::$searched[ $locale ] ) ) {
			return $translations;
		}

		self::$searched[ $locale ] = true;

		foreach ( self::files( $locale ) as $file ) {
			if ( is_readable( $file ) && load_textdomain( self::DOMAIN, $file, $locale ) ) {
				return get_translations_for_domain( self::DOMAIN );
			}
		}

		return $translations;
	}
}
