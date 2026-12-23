<?php

namespace S3S\WP\DiviMigration\Coverage;

use S3S\WP\DiviMigration\GlobalModule;
use S3S\WP\DiviMigration\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a Divi setting value changes how a page looks, the way Divi
 * 4.9 reads it on the front end.
 *
 * A value has no effect when Divi does not read it: a tablet or phone value
 * whose responsive switch is off, a hover or sticky value whose switch is
 * off, a shadow length whose shadow style is `none`, an old border value
 * without `use_border_color` or on a module saved after Divi moved the old
 * borders, a tablet or phone gradient value while the gradient is off on
 * that viewport, a value that depends on a setting the module does not set,
 * a setting that a module overrides or never reads, a slider's image switch
 * that hides no image, an old setting name on a module saved after Divi
 * renamed it, a setting that a global module's Library item leaves out of
 * the sync, or a value equal to Divi's default.
 *
 * The defaults are a fixed list of the Divi 4.9.11 defaults. Divi builds
 * its module fields on the `wp` action, which WP-CLI does not run, so they
 * are not read from the site.
 */
class Effect {

	/**
	 * Divi 4.9.11 desktop defaults that Divi renders as if the setting were
	 * empty, keyed by setting family: animation, hover transition, filters
	 * and blend modes, link target, background gradient, parallax and video,
	 * the old row width switches, equal column heights, the image bottom
	 * space, and the module's disabled switch.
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
		'make_fullwidth'                          => 'off',
		'use_custom_width'                        => 'off',
		'make_equal'                              => 'off',
		'show_bottom_space'                       => 'on',
		'allow_player_pause'                      => 'off',
		'background_video_pause_outside_viewport' => 'on',
		'background_enable_color'                 => 'on',
		'background_enable_image'                 => 'on',
		'sticky_transition'                       => 'on',
		'inner_shadow'                            => 'off',
		'disabled'                                => 'off',
	];

	/**
	 * Divi 4.9.11 desktop defaults of one module, keyed by module and
	 * setting, over `DEFAULTS`. A menu's `submenu_direction` of `downwards`
	 * only adds a class that no Divi style reads.
	 */
	const MODULE_DEFAULTS = [
		'et_pb_testimonial'      => [ 'text_orientation' => 'left' ],
		'et_pb_sidebar'          => [
			'orientation'       => 'left',
			'show_border'       => 'on',
			'background_layout' => 'light',
		],
		'et_pb_menu'             => [
			'text_orientation'  => 'left',
			'background_layout' => 'light',
			'submenu_direction' => 'downwards',
		],
		'et_pb_fullwidth_menu'   => [
			'text_orientation'  => 'left',
			'background_layout' => 'light',
			'submenu_direction' => 'downwards',
		],
		'et_pb_slider'           => [
			'show_content_on_mobile'  => 'on',
			'show_cta_on_mobile'      => 'on',
			'show_image_video_mobile' => 'off',
		],
		'et_pb_fullwidth_slider' => [
			'show_content_on_mobile'  => 'on',
			'show_cta_on_mobile'      => 'on',
			'show_image_video_mobile' => 'off',
		],
	];

	/**
	 * Settings that a module never reads, keyed by module: an accordion item
	 * opens by its position, a slide takes `sticky_transition` from its
	 * slider, a slider neither draws its background color nor passes
	 * `background_enable_color` to its slides, and sections, rows and
	 * columns have no `title_text` field.
	 */
	const MODULE_NOT_READ = [
		'et_pb_accordion_item'   => [ 'open' ],
		'et_pb_slide'            => [ 'sticky_transition' ],
		'et_pb_slider'           => [ 'background_enable_color' ],
		'et_pb_fullwidth_slider' => [ 'background_enable_color' ],
		'et_pb_section'          => [ 'title_text' ],
		'et_pb_row'              => [ 'title_text' ],
		'et_pb_row_inner'        => [ 'title_text' ],
		'et_pb_column'           => [ 'title_text' ],
		'et_pb_column_inner'     => [ 'title_text' ],
	];

	/**
	 * Modules that pass their background settings to their slides.
	 */
	const SLIDER_PARENTS = [ 'et_pb_slider', 'et_pb_fullwidth_slider' ];

	/**
	 * Settings that Divi reads only when the module sets one of the listed
	 * settings, in any variant, keyed by setting. The icon size switch needs
	 * an icon size.
	 */
	const READ_WITH = [
		'use_icon_font_size' => [ 'icon_font_size' ],
	];

	/**
	 * Settings that Divi reads only when the module sets one of the listed
	 * settings, in any variant, keyed by module and setting. The video play
	 * icon and its overlay show only with an overlay image.
	 */
	const MODULE_READ_WITH = [
		'et_pb_video' => [
			'play_icon_color'         => [ 'image_src' ],
			'icon_font_size'          => [ 'image_src' ],
			'thumbnail_overlay_color' => [ 'image_src' ],
		],
	];

	/**
	 * Old setting names that Divi's `OptionsHarmony` migration (3.0.74)
	 * renames, with the opposite value, on the listed modules: the new name
	 * and the modules. Divi reads the old name on a module saved before the
	 * migration only.
	 */
	const RENAMED = [
		'remove_inner_shadow'    => [ 'show_inner_shadow', self::SLIDERS ],
		'hide_content_on_mobile' => [ 'show_content_on_mobile', self::SLIDERS ],
		'hide_cta_on_mobile'     => [ 'show_cta_on_mobile', self::SLIDERS ],
		'remove_border'          => [ 'show_border', [ 'et_pb_sidebar' ] ],
	];

	/**
	 * Modules in the slider group of Divi's `OptionsHarmony` migration.
	 */
	const SLIDERS = [ 'et_pb_slider', 'et_pb_fullwidth_slider', 'et_pb_post_slider', 'et_pb_fullwidth_post_slider' ];

	/**
	 * Version of Divi's `BorderOptions` migration, the only reader of the old
	 * border settings.
	 */
	const BORDER_OPTIONS = '3.0.87';

	/**
	 * Default of every text shadow style (`*text_shadow_style`) and of every
	 * box shadow style (`box_shadow_style*`).
	 */
	const NO_SHADOW = 'none';

	/**
	 * Divi 4.9.11 defaults of the page settings that Divi compares with a
	 * default, keyed by meta key. Divi treats a value equal to the default
	 * as unset. The gutter width default is the site's `gutter_width` theme
	 * option, `3` when unset.
	 */
	const PAGE_DEFAULTS = [
		'_et_pb_gutter_width'                  => '3',
		'_et_pb_light_text_color'              => '#ffffff',
		'_et_pb_dark_text_color'               => '#666666',
		'_et_pb_content_area_background_color' => 'rgba(255,255,255,0)',
		'_et_pb_section_background_color'      => '#ffffff',
		'_et_pb_ab_bounce_rate_limit'          => '5',
	];

	/**
	 * Page settings that have an effect with some values only, keyed by
	 * meta key: dot navigation shows when the value is `on`, and the header
	 * navigation hides until scroll when the value is `on`, or stays when
	 * the value is `no` and the theme hides it. A builder post hides its
	 * title when `_et_pb_show_title` is `off`.
	 */
	const PAGE_VALUES = [
		'_et_pb_side_nav'      => [ 'on' ],
		'_et_pb_post_hide_nav' => [ 'on', 'no' ],
		'_et_pb_show_title'    => [ 'off' ],
	];

	/**
	 * Old border settings that Divi reads only when `use_border_color` is
	 * `on`.
	 */
	const OLD_BORDER = [ 'border_color', 'border_style', 'border_width' ];

	/**
	 * Whether a module attribute changes how the module looks.
	 *
	 * @param string               $name     Attribute name.
	 * @param string               $value    Attribute value.
	 * @param array<string, mixed> $attrs    All attributes of the module.
	 * @param string               $tag      Module shortcode tag, or an empty string.
	 * @param string[]             $unsynced Attributes that the post, a global module's Library item, leaves out of the sync (see `unsynced()`).
	 * @param array[]              $children Attributes of each child module.
	 * @return bool
	 */
	public static function module( string $name, string $value, array $attrs, string $tag = '', array $unsynced = [], array $children = [] ): bool {
		[ $family, $variant ] = Declaration::split( $name );

		// Pages that use the Library item keep their own value of these settings.
		if ( in_array( $name, $unsynced, true ) ) {
			return false;
		}

		if ( in_array( $family, self::MODULE_NOT_READ[ $tag ] ?? [], true ) || str_ends_with( $family, '_font_select' ) ) {
			return false;
		}

		if ( isset( self::RENAMED[ $family ] ) ) {
			return self::renamed( $family, $value, $attrs, $tag );
		}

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

		if ( ! self::is_read( $family, $attrs, $tag ) ) {
			return false;
		}

		if ( 'background_enable_image' === $family && in_array( $tag, self::SLIDER_PARENTS, true ) && ! self::slider_has_image( $name, $attrs, $children ) ) {
			return false;
		}

		if ( in_array( $variant, [ 'tablet', 'phone' ], true ) && self::is_gradient( $family ) ) {
			return self::gradient_counts( $family, $variant, $attrs );
		}

		$default = self::MODULE_DEFAULTS[ $tag ][ $family ] ?? self::desktop_default( $family );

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
	 * Returns the attributes that a post, the Library item of a global
	 * module, leaves out of the sync (`_et_pb_excluded_global_options`).
	 * Divi renders the page's own value of these attributes, so the value
	 * of the item's module shows nowhere.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function unsynced( int $post_id ): array {
		if ( 'et_pb_layout' !== get_post_type( $post_id ) ) {
			return [];
		}

		return GlobalModule::excluded( $post_id );
	}

	/**
	 * Whether a slider's image switch can hide an image. The switch hides
	 * the slider's own background image. Divi also gives the switch to each
	 * slide without its own value of the switch, so it hides that slide's
	 * background image. A slide's own value, also `on`, wins.
	 *
	 * @param string               $name     Switch attribute name, such as `background_enable_image_tablet`.
	 * @param array<string, mixed> $attrs    Slider attributes.
	 * @param array[]              $children Attributes of each slide.
	 * @return bool
	 */
	private static function slider_has_image( string $name, array $attrs, array $children ): bool {
		if ( self::sets_any( $attrs, [ 'background_image' ] ) ) {
			return true;
		}

		foreach ( $children as $child ) {
			if ( '' === self::value( $child, $name ) && self::sets_any( $child, [ 'background_image' ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an old setting name changes how the module looks. Divi reads
	 * it on a module saved before the migration only, with the opposite
	 * value under the new name, so a value whose opposite is the new
	 * setting's default has no effect.
	 *
	 * @param string               $family Old setting name.
	 * @param string               $value  Attribute value.
	 * @param array<string, mixed> $attrs  All attributes of the module.
	 * @param string               $tag    Module shortcode tag.
	 * @return bool
	 */
	private static function renamed( string $family, string $value, array $attrs, string $tag ): bool {
		[ $new_name, $modules ] = self::RENAMED[ $family ];

		if ( ! in_array( $tag, $modules, true ) || ! self::is_before( $attrs, Migrations::OPTIONS_HARMONY ) ) {
			return false;
		}

		$default = self::MODULE_DEFAULTS[ $tag ][ $new_name ] ?? null;

		return null === $default || ( 'on' === $value ? 'off' : 'on' ) !== $default;
	}

	/**
	 * Whether a family is a module background gradient setting.
	 *
	 * @param string $family Setting family.
	 * @return bool
	 */
	private static function is_gradient( string $family ): bool {
		return 'use_background_color_gradient' === $family || str_starts_with( $family, 'background_color_gradient_' );
	}

	/**
	 * Whether a tablet or phone gradient value changes how the module looks.
	 *
	 * Divi draws a gradient on a viewport when the gradient switch resolves
	 * to `on` there (see `gradient_on()`). A gradient setting counts then. The
	 * switch itself counts when it turns the gradient on or off against the
	 * larger viewport.
	 *
	 * @param string               $family  Setting family.
	 * @param string               $variant `tablet` or `phone`.
	 * @param array<string, mixed> $attrs   All attributes of the module.
	 * @return bool
	 */
	private static function gradient_counts( string $family, string $variant, array $attrs ): bool {
		$is_on = self::gradient_on( $attrs, $variant );

		if ( 'use_background_color_gradient' === $family ) {
			return $is_on !== self::gradient_on( $attrs, 'phone' === $variant ? 'tablet' : 'desktop' );
		}

		return $is_on;
	}

	/**
	 * Whether Divi draws the module background gradient on a viewport.
	 *
	 * Divi checks the viewport, then each larger one: a switch that is not
	 * `off` with a start or end color turns the gradient on, and a switch
	 * that is `off` turns it off. A desktop switch that is not `off` always
	 * has colors, since the desktop colors have defaults. Without a value,
	 * the gradient is off.
	 *
	 * @param array<string, mixed> $attrs    Module attributes.
	 * @param string               $viewport `desktop`, `tablet` or `phone`.
	 * @return bool
	 */
	private static function gradient_on( array $attrs, string $viewport ): bool {
		$suffixes = [
			'desktop' => [ '' ],
			'tablet'  => [ '_tablet', '' ],
			'phone'   => [ '_phone', '_tablet', '' ],
		][ $viewport ];

		foreach ( $suffixes as $suffix ) {
			if ( '' === $suffix ) {
				return ! in_array( self::value( $attrs, 'use_background_color_gradient' ), [ '', 'off' ], true );
			}

			$switch     = self::value( $attrs, 'use_background_color_gradient' . $suffix );
			$has_colors = '' !== self::value( $attrs, 'background_color_gradient_start' . $suffix ) || '' !== self::value( $attrs, 'background_color_gradient_end' . $suffix );

			if ( 'off' === $switch ) {
				return false;
			}

			if ( $has_colors ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a module was saved with a Divi version before a migration. A
	 * module without a version counts as 3.0.47, as in Divi.
	 *
	 * @param array<string, mixed> $attrs   Module attributes.
	 * @param string               $version Migration version.
	 * @return bool
	 */
	private static function is_before( array $attrs, string $version ): bool {
		$saved = self::value( $attrs, '_builder_version' );

		return version_compare( '' !== $saved ? $saved : Migrations::DEFAULT_VERSION, $version, '<' );
	}

	/**
	 * Whether the module sets a value of one of the families, on any
	 * viewport, on hover or when sticky. Switches do not count.
	 *
	 * @param array<string, mixed> $attrs    Module attributes.
	 * @param string[]             $families Setting families.
	 * @return bool
	 */
	private static function sets_any( array $attrs, array $families ): bool {
		foreach ( $attrs as $name => $value ) {
			[ $family, $variant ] = Declaration::split( (string) $name );

			$is_value = in_array( $variant, [ 'desktop', 'tablet', 'phone', 'hover', 'sticky' ], true );

			if ( $is_value && in_array( $family, $families, true ) && is_scalar( $value ) && '' !== (string) $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the family whose switch turns a family's responsive, hover and
	 * sticky values on. Divi switches the module background as one group,
	 * with `background_last_edited`, `background__hover_enabled` and
	 * `background__sticky_enabled`.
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
	 * @param string               $tag    Module shortcode tag, or an empty string.
	 * @return bool
	 */
	private static function is_read( string $family, array $attrs, string $tag = '' ): bool {
		$read_with = self::MODULE_READ_WITH[ $tag ][ $family ] ?? self::READ_WITH[ $family ] ?? null;

		if ( null !== $read_with && ! self::sets_any( $attrs, $read_with ) ) {
			return false;
		}

		$is_text_shadow = preg_match( '/^(.*text_shadow_)(horizontal_length|vertical_length|blur_strength|color)$/', $family, $text_parts );

		if ( 1 === $is_text_shadow ) {
			return self::has_shadow( $attrs, $text_parts[1] . 'style' );
		}

		$is_box_shadow = preg_match( '/^box_shadow_(horizontal|vertical|blur|spread|color|position)(.*)$/', $family, $box_parts );

		if ( 1 === $is_box_shadow ) {
			return self::has_shadow( $attrs, 'box_shadow_style' . $box_parts[2] );
		}

		// Only Divi's `BorderOptions` migration reads the old border settings.
		if ( 'use_border_color' === $family ) {
			return self::is_before( $attrs, self::BORDER_OPTIONS );
		}

		if ( in_array( $family, self::OLD_BORDER, true ) ) {
			return 'on' === self::value( $attrs, 'use_border_color' ) && self::is_before( $attrs, self::BORDER_OPTIONS );
		}

		// A blog prints the date in its format when the date shows on some viewport or on hover.
		if ( 'meta_date' === $family ) {
			return self::can_be_on( $attrs, 'show_date', 'on' );
		}

		// A sticky transition applies to a sticky module, or to a sticky style.
		if ( 'sticky_transition' === $family ) {
			return ! in_array( self::value( $attrs, 'sticky_position' ), [ '', 'none' ], true ) || self::has_sticky_style( $attrs );
		}

		if ( 'link_option_url_new_window' === $family ) {
			return '' !== self::value( $attrs, 'link_option_url' );
		}

		if ( in_array( $family, [ 'width_unit', 'custom_width_px', 'custom_width_percent' ], true ) ) {
			return 'on' === self::value( $attrs, 'use_custom_width' );
		}

		// The parallax method of a module, or of a row's column (`parallax_method_2`), applies to a parallax image only.
		if ( 1 === preg_match( '/^parallax_method(_\d)?$/', $family, $parallax_parts ) ) {
			return 'on' === self::value( $attrs, 'parallax' . ( $parallax_parts[1] ?? '' ) );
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

		// A row's setting for one column (`parallax_1`) has the default of the column setting.
		$base = preg_replace( '/_\d$/', '', $family );

		return self::DEFAULTS[ $family ] ?? self::DEFAULTS[ $base ] ?? null;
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
	 * Whether a switch is `on` on desktop, where an empty value takes the
	 * default, or on any other variant.
	 *
	 * @param array<string, mixed> $attrs   Module attributes.
	 * @param string               $name    Switch attribute name.
	 * @param string               $fallback Desktop default.
	 * @return bool
	 */
	private static function can_be_on( array $attrs, string $name, string $fallback ): bool {
		$desktop = self::value( $attrs, $name );

		if ( 'on' === ( '' !== $desktop ? $desktop : $fallback ) ) {
			return true;
		}

		foreach ( [ '_tablet', '_phone', '__hover' ] as $suffix ) {
			if ( 'on' === self::value( $attrs, $name . $suffix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the module turns a sticky style on (`*__sticky_enabled`).
	 *
	 * @param array<string, mixed> $attrs Module attributes.
	 * @return bool
	 */
	private static function has_sticky_style( array $attrs ): bool {
		foreach ( $attrs as $name => $value ) {
			if ( str_ends_with( (string) $name, '__sticky_enabled' ) && is_scalar( $value ) && str_starts_with( (string) $value, 'on' ) ) {
				return true;
			}
		}

		return false;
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
