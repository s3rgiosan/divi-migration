<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a social media follow module into a Social Icons block with one
 * Social Icon per network.
 *
 * Divi shows each network as a white icon on the network's color. The
 * Social Icons block does the same with its default style, so a network
 * that keeps Divi's color keeps the block's own network color. The links
 * open in a new tab unless the module says otherwise.
 */
class SocialMediaFollow extends Module implements Covered {

	/**
	 * Tag of a network inside the module.
	 */
	const NETWORK_TAG = 'et_pb_social_media_follow_network';

	/**
	 * Divi's networks mapped to Social Icon services. A network without a
	 * service has a name for the report instead.
	 */
	const SERVICES = [
		'facebook'    => 'facebook',
		'twitter'     => 'x',
		'pinterest'   => 'pinterest',
		'linkedin'    => 'linkedin',
		'tumblr'      => 'tumblr',
		'instagram'   => 'instagram',
		'flikr'       => 'flickr',
		'dribbble'    => 'dribbble',
		'youtube'     => 'youtube',
		'vimeo'       => 'vimeo',
		'rss'         => 'feed',
		'google-plus' => [ 'Google+' ],
		'myspace'     => [ 'MySpace' ],
		'skype'       => [ 'Skype' ],
	];

	/**
	 * Divi's color of each network, which it saves as the network's
	 * background color.
	 */
	const NETWORK_COLORS = [
		'facebook'    => '#3b5998',
		'twitter'     => '#00aced',
		'google-plus' => '#dd4b39',
		'pinterest'   => '#cb2027',
		'linkedin'    => '#007bb6',
		'tumblr'      => '#32506d',
		'instagram'   => '#ea2c59',
		'skype'       => '#12A5F4',
		'flikr'       => '#ff0084',
		'myspace'     => '#3b5998',
		'dribbble'    => '#ea4c8d',
		'youtube'     => '#a82400',
		'vimeo'       => '#45bbff',
		'rss'         => '#ff8a3c',
	];

	/**
	 * Divi's icon size, in pixels.
	 */
	const ICON_SIZE = 16;

	/**
	 * Divi's space between the icons.
	 */
	const ICON_GAP = '8px';

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$networks = array_values( array_filter( $node->children, fn( Node $child ) => self::NETWORK_TAG === $child->tag ) );
		$links    = [];

		foreach ( $networks as $network ) {
			$link = $this->link( $network, $converter, $node->tag );

			if ( [] !== $link ) {
				$links[] = $link;
			}
		}

		if ( [] === $links ) {
			return [];
		}

		$this->note_unconverted( $node, $converter, 'follow button', [ 'follow_button' ] );

		$presets    = $converter->presets;
		$align      = $this->alignment( $node, 'text_orientation', $converter )['desktop'];
		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'openInNewTab' => 'off' !== $node->attr( 'url_new_window', 'on' ),
				'size'         => self::social_icon_size( $node, self::ICON_SIZE ),
				'layout'       => [
					'type'           => 'flex',
					'justifyContent' => in_array( $align, [ 'center', 'right' ], true ) ? $align : '',
				],
			],
			$this->icon_colors( $node, $networks, $presets, $converter )
		);

		$style = new StyleSet();
		$style->set_value( [ 'spacing', 'blockGap', 'top' ], self::ICON_GAP );
		$style->set_value( [ 'spacing', 'blockGap', 'left' ], self::ICON_GAP );
		$this->design( $node, $style, $presets, [ 'height' ], $converter );

		$attributes['style'] = $style->to_style();

		return $this->wrap( $node, [ Spec::block( 'core/social-links', $attributes, $links ) ], new StyleSet() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag              => $this->common_coverage()
				->merge( $this->design_coverage( [ 'height' ] ), $this->sized_layout_coverage(), $this->alignment_coverage( 'text_orientation' ) )
				->handled( [ 'url_new_window', 'icon_color' ] )
				->partial( [ 'use_icon_font_size', 'icon_font_size' ], Declaration::DESKTOP, 'the nearest Social Icons size: 16, 24, 36 or 48px' )
				->noted( [ 'follow_button' ], 'follow button' ),
			self::NETWORK_TAG => ( new Declaration() )
				->handled( [ 'social_network', 'url' ] )
				->partial( [ 'background_color', 'icon_color' ], Declaration::DESKTOP, 'one color for every icon; a network with Divi\'s color keeps the Social Icon color' )
				->ignored( [ 'content' ], 'the network name; each Social Icon has its service name as its label' )
				->noted( [ 'skype_url', 'skype_action' ], 'Skype link' )
				->noted( [ 'use_icon_font_size', 'icon_font_size' ], 'icon size per network' ),
		];
	}

	/**
	 * Returns the Social Icon of a network, or an empty list for a network
	 * that has no Social Icon service. The report notes it.
	 *
	 * @param Node      $network   Network node.
	 * @param Converter $converter Converter, for the report.
	 * @param string    $tag       Module tag, for the report.
	 * @return array
	 */
	private function link( Node $network, Converter $converter, string $tag ): array {
		$name    = $network->attr( 'social_network' );
		$service = self::SERVICES[ $name ] ?? null;

		if ( null === $service ) {
			$converter->note( $tag, 'not converted: unknown social network' );
			return [];
		}

		if ( is_array( $service ) ) {
			$converter->note( $tag, sprintf( 'not converted: %s link', $service[0] ) );
			return [];
		}

		if ( $network->is_on( 'use_icon_font_size' ) ) {
			$converter->note( $tag, 'not converted: icon size per network' );
		}

		// Divi links a network without a URL to `#`.
		return Spec::block(
			'core/social-link',
			[
				'url'     => self::url( $network->attr( 'url', '#' ) ),
				'service' => $service,
			]
		);
	}

	/**
	 * Returns the icon and icon background color attributes.
	 *
	 * The icon color is the module's, or the one the networks share. The
	 * background is the color the networks share when it is not Divi's
	 * network color. Colors that differ per network are not converted, and
	 * the report notes them.
	 *
	 * @param Node      $node      Module node.
	 * @param Node[]    $networks  Network nodes.
	 * @param Presets   $presets   Theme presets.
	 * @param Converter $converter Converter, for the report.
	 * @return array
	 */
	private function icon_colors( Node $node, array $networks, Presets $presets, Converter $converter ): array {
		$icon_colors       = [];
		$background_colors = [];

		foreach ( $networks as $network ) {
			$icon_colors[] = $network->attr( 'icon_color' );

			$background = strtolower( $network->attr( 'background_color' ) );
			$divi_color = strtolower( self::NETWORK_COLORS[ $network->attr( 'social_network' ) ] ?? '' );

			$background_colors[] = $background === $divi_color ? '' : $background;
		}

		$attributes = [];
		$icon_color = $node->attr( 'icon_color' );
		$shared     = array_unique( $icon_colors );

		if ( '' === $icon_color && 1 === count( $shared ) ) {
			$icon_color = (string) reset( $shared );
		} elseif ( [] !== array_diff( $shared, [ '', $icon_color ] ) ) {
			$converter->note( $node->tag, 'not converted: icon color per network' );
		}

		if ( '' !== $icon_color ) {
			$attributes = array_merge( $attributes, self::color_attributes( $presets->color( $icon_color ), $icon_color, 'iconColor', 'customIconColor', 'iconColorValue' ) );
		}

		$backgrounds = array_unique( $background_colors );

		if ( 1 === count( $backgrounds ) && '' !== reset( $backgrounds ) ) {
			$background = (string) reset( $backgrounds );
			$attributes = array_merge( $attributes, self::color_attributes( $presets->color( $background ), $background, 'iconBackgroundColor', 'customIconBackgroundColor', 'iconBackgroundColorValue' ) );
		} elseif ( count( $backgrounds ) > 1 ) {
			$converter->note( $node->tag, 'not converted: icon background color per network' );
		}

		return $attributes;
	}

	/**
	 * Returns a Social Icons color as a preset slug or a custom color, with
	 * the color value the block keeps for its icons.
	 *
	 * @param string $preset    Color from `Presets::color()`.
	 * @param string $color     CSS color.
	 * @param string $slug_key  Attribute of the preset slug.
	 * @param string $color_key Attribute of the custom color.
	 * @param string $value_key Attribute of the color value.
	 * @return array
	 */
	private static function color_attributes( string $preset, string $color, string $slug_key, string $color_key, string $value_key ): array {
		if ( '' === $preset ) {
			return [];
		}

		$slug       = self::color_slug( $preset );
		$attributes = '' !== $slug ? [ $slug_key => $slug ] : [ $color_key => $color ];

		$attributes[ $value_key ] = $color;

		return $attributes;
	}
}
