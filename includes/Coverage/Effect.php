<?php

namespace S3S\WP\DiviMigration\Coverage;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a Divi setting value changes how a page looks, the way Divi
 * 4.9 reads it on the front end.
 *
 * A value has no effect when Divi does not read it: a tablet or phone value
 * whose responsive switch is off, a hover or sticky value whose switch is
 * off, a shadow length whose shadow style is `none`, an old border value
 * without `use_border_color`, or a value equal to Divi's default.
 *
 * The defaults are a fixed list taken from the Divi 4.9.11 field
 * definitions. Divi builds its module fields on the `wp` action, which
 * WP-CLI does not run, so they are not read from the site.
 */
class Effect {

	/**
	 * Desktop values that Divi renders as if the setting were empty, keyed
	 * by setting family. Divi 4.9.11 sources:
	 *
	 * - `animation_style`: includes/builder/class-et-builder-element.php:6118
	 * - `hover_transition_*`: class-et-builder-element.php:6645, 6666, 6682
	 * - `filter_*` and `mix_blend_mode`: class-et-builder-element.php:6835-7018
	 * - `child_filter_*` and `child_mix_blend_mode`: class-et-builder-element.php:7068-7250
	 * - `link_option_url_new_window`: class-et-builder-element.php:8213
	 * - `use_background_color_gradient`: class-et-builder-element.php:9555
	 * - `parallax`: class-et-builder-element.php:9825
	 * - `allow_player_pause`, `background_video_pause_outside_viewport`:
	 *   includes/builder/main-structure-elements.php:102, 105
	 * - `disabled`: class-et-builder-element.php:12065
	 */
	const DEFAULTS = [
		'animation_style'                         => 'none',
		'hover_transition_duration'               => '300ms',
		'hover_transition_delay'                  => '0ms',
		'hover_transition_speed_curve'            => 'ease',
		'filter_hue_rotate'                       => '0deg',
		'filter_saturate'                         => '100%',
		'filter_brightness'                       => '100%',
		'filter_contrast'                         => '100%',
		'filter_invert'                           => '0%',
		'filter_sepia'                            => '0%',
		'filter_opacity'                          => '100%',
		'filter_blur'                             => '0px',
		'mix_blend_mode'                          => 'normal',
		'child_filter_hue_rotate'                 => '0deg',
		'child_filter_saturate'                   => '100%',
		'child_filter_brightness'                 => '100%',
		'child_filter_contrast'                   => '100%',
		'child_filter_invert'                     => '0%',
		'child_filter_sepia'                      => '0%',
		'child_filter_opacity'                    => '100%',
		'child_filter_blur'                       => '0px',
		'child_mix_blend_mode'                    => 'normal',
		'link_option_url_new_window'              => 'off',
		'use_background_color_gradient'           => 'off',
		'parallax'                                => 'off',
		'allow_player_pause'                      => 'off',
		'background_video_pause_outside_viewport' => 'on',
		'disabled'                                => 'off',
	];

	/**
	 * Default of every text shadow style (`*text_shadow_style`), from
	 * includes/builder/module/field/TextShadow.php:269, and of every box
	 * shadow style (`box_shadow_style*`), from
	 * includes/builder/module/field/BoxShadow.php:163.
	 */
	const NO_SHADOW = 'none';

	/**
	 * Page settings that Divi compares with a default, keyed by meta key.
	 * Divi treats a value equal to the default as unset
	 * (includes/builder/class-et-builder-settings.php:660-699). Sources:
	 * the field defaults in class-et-builder-settings.php:428 (gutter width,
	 * the site's `gutter_width` theme option, `3` when unset), 438, 446, 551
	 * and 560.
	 */
	const PAGE_DEFAULTS = [
		'_et_pb_gutter_width'                  => '3',
		'_et_pb_light_text_color'              => '#ffffff',
		'_et_pb_dark_text_color'               => '#666666',
		'_et_pb_content_area_background_color' => 'rgba(255,255,255,0)',
		'_et_pb_section_background_color'      => '#ffffff',
	];

	/**
	 * Page settings that have an effect with some values only, keyed by
	 * meta key. Sources, in the Divi theme's functions.php: dot navigation
	 * shows when the value is `on` (7557); the header navigation hides until
	 * scroll when the value is `on` (7630), and `no` keeps it when the theme
	 * hides it (7594).
	 */
	const PAGE_VALUES = [
		'_et_pb_side_nav'      => [ 'on' ],
		'_et_pb_post_hide_nav' => [ 'on', 'no' ],
	];

	/**
	 * Old border settings that Divi reads only when `use_border_color` is
	 * `on` (includes/builder/module/settings/migration/BorderOptions.php:280-288).
	 */
	const OLD_BORDER = [ 'border_color', 'border_style', 'border_width' ];

	/**
	 * Whether a module attribute changes how the module looks.
	 *
	 * @param string               $name  Attribute name.
	 * @param string               $value Attribute value.
	 * @param array<string, mixed> $attrs All attributes of the module.
	 * @return bool
	 */
	public static function module( string $name, string $value, array $attrs ): bool {
		[ $family, $variant ] = Declaration::split( $name );

		switch ( $variant ) {
			case 'tablet':
			case 'phone':
				if ( ! self::is_on( $attrs, self::switch_family( $family ) . '_last_edited' ) ) {
					return false;
				}
				break;
			case 'hover':
				if ( ! self::is_on( $attrs, self::switch_family( $family ) . '__hover_enabled' ) ) {
					return false;
				}
				break;
			case 'sticky':
				if ( ! self::is_on( $attrs, self::switch_family( $family ) . '__sticky_enabled' ) ) {
					return false;
				}
				break;
			case 'last_edited':
			case 'hover_enabled':
			case 'sticky_enabled':
				return str_starts_with( $value, 'on' );
			default:
				break;
		}

		if ( ! self::is_read( $family, $attrs ) ) {
			return false;
		}

		$default = self::desktop_default( $family );

		return 'desktop' !== $variant || null === $default || $default !== $value;
	}

	/**
	 * Whether a page setting changes how the page looks.
	 *
	 * @param string                $key      Meta key.
	 * @param string                $value    Meta value.
	 * @param array<string, string> $defaults Page setting defaults of the site, keyed by meta key, over `PAGE_DEFAULTS`.
	 * @return bool
	 */
	public static function page( string $key, string $value, array $defaults = [] ): bool {
		if ( isset( self::PAGE_VALUES[ $key ] ) ) {
			return in_array( $value, self::PAGE_VALUES[ $key ], true );
		}

		$default = $defaults[ $key ] ?? self::PAGE_DEFAULTS[ $key ] ?? null;

		return null === $default || strtolower( $value ) !== strtolower( $default );
	}

	/**
	 * Returns the family whose switch turns a family's responsive, hover and
	 * sticky values on. Divi switches the module background as one group,
	 * with `background_last_edited`, `background__hover_enabled` and
	 * `background__sticky_enabled` (includes/builder/class-et-builder-element.php:13936,
	 * 14179; includes/builder/module/helpers/HoverOptions.php:68-71).
	 *
	 * @param string $family Setting family.
	 * @return string
	 */
	private static function switch_family( string $family ): string {
		$is_background = str_starts_with( $family, 'background_' ) && 'background_layout' !== $family;

		return $is_background || 'use_background_color_gradient' === $family ? 'background' : $family;
	}

	/**
	 * Whether Divi reads a family, given the setting it depends on.
	 *
	 * @param string               $family Setting family.
	 * @param array<string, mixed> $attrs  All attributes of the module.
	 * @return bool
	 */
	private static function is_read( string $family, array $attrs ): bool {
		if ( 1 === preg_match( '/^(.*text_shadow_)(horizontal_length|vertical_length|blur_strength|color)$/', $family, $parts ) ) {
			return self::has_shadow( $attrs, $parts[1] . 'style' );
		}

		if ( 1 === preg_match( '/^box_shadow_(horizontal|vertical|blur|spread|color|position)(.*)$/', $family, $parts ) ) {
			return self::has_shadow( $attrs, 'box_shadow_style' . $parts[2] );
		}

		if ( in_array( $family, self::OLD_BORDER, true ) ) {
			return 'on' === self::value( $attrs, 'use_border_color' );
		}

		if ( 'link_option_url_new_window' === $family ) {
			return '' !== self::value( $attrs, 'link_option_url' );
		}

		return true;
	}

	/**
	 * Returns Divi's default desktop value of a family, or null when the
	 * default is not known.
	 *
	 * @param string $family Setting family.
	 * @return string|null
	 */
	private static function desktop_default( string $family ): ?string {
		$is_shadow_style = str_ends_with( $family, 'text_shadow_style' ) || str_starts_with( $family, 'box_shadow_style' );

		if ( $is_shadow_style ) {
			return self::NO_SHADOW;
		}

		if ( 'use_border_color' === $family ) {
			return 'off';
		}

		return self::DEFAULTS[ $family ] ?? null;
	}

	/**
	 * Whether a shadow style is set to a shadow.
	 *
	 * @param array<string, mixed> $attrs Module attributes.
	 * @param string               $name  Style attribute name.
	 * @return bool
	 */
	private static function has_shadow( array $attrs, string $name ): bool {
		$style = self::value( $attrs, $name );

		return '' !== $style && self::NO_SHADOW !== $style;
	}

	/**
	 * Whether a Divi switch value starts with `on`, such as `on|desktop`.
	 *
	 * @param array<string, mixed> $attrs Module attributes.
	 * @param string               $name  Switch attribute name.
	 * @return bool
	 */
	private static function is_on( array $attrs, string $name ): bool {
		return str_starts_with( self::value( $attrs, $name ), 'on' );
	}

	/**
	 * Returns an attribute value as a string.
	 *
	 * @param array<string, mixed> $attrs Module attributes.
	 * @param string               $name  Attribute name.
	 * @return string
	 */
	private static function value( array $attrs, string $name ): string {
		$value = $attrs[ $name ] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}
}
