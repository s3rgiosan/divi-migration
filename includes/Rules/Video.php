<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Serializer\RawHandler;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a video module into an Embed block for the URL of an oEmbed
 * provider, or a Video block for a file. The overlay image and the WebM
 * source have no block attribute, so the report notes them.
 *
 * A module with a different source on a tablet or a phone gives one block
 * per source in a Group. The Group holds the module ID, the module class and
 * the admin label, because the page must have one element with the ID.
 */
class Video extends Module implements Covered {

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$sources = $this->viewport_sources( $node );

		if ( [] === $sources ) {
			return [];
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'background', 'padding' ], $converter );

		$this->note_unconverted( $node, $converter, 'video overlay image', [ 'image_src' ] );

		if ( '' !== $node->attr( 'src' ) ) {
			$this->note_unconverted( $node, $converter, 'webm video source', [ 'src_webm' ] );
		}

		$hidden = [];

		foreach ( $sources as $src => $viewports ) {
			$hidden_on = $this->hidden_viewports_for( $node, $viewports );

			if ( count( $hidden_on ) < count( self::VISIBILITY_VIEWPORTS ) ) {
				$hidden[ $src ] = $hidden_on;
			}
		}

		$is_wrapped = count( $hidden ) > 1;
		$specs      = [];

		foreach ( $sources as $src => $viewports ) {
			$spec = $this->video_block( $node, (string) $src, $style, $viewports, $is_wrapped );

			if ( null !== $spec ) {
				$specs[] = $spec;
			}
		}

		if ( ! $is_wrapped ) {
			return $specs;
		}

		return [ $this->wrapper( $node, $specs, array_intersect( ...array_values( $hidden ) ) ) ];
	}

	/**
	 * Returns the Group that holds the blocks of a module with more than one
	 * source. The Group gets the module ID, the module class and the admin
	 * label. It is hidden on the viewports that hide all of its blocks.
	 *
	 * @param Node     $node   Video module node.
	 * @param array[]  $specs  Block specs, one for each source.
	 * @param string[] $hidden Viewports that hide every block.
	 * @return array
	 */
	private function wrapper( Node $node, array $specs, array $hidden ): array {
		$attributes = $this->common_attributes( $node );

		unset( $attributes['metadata']['blockVisibility'] );

		if ( [] !== $hidden ) {
			$attributes['metadata']['blockVisibility']['viewport'] = array_fill_keys( array_values( $hidden ), false );
		}

		if ( [] === ( $attributes['metadata'] ?? null ) ) {
			unset( $attributes['metadata'] );
		}

		$attributes['layout'] = [ 'type' => 'default' ];

		return Spec::block( 'core/group', $attributes, $specs );
	}

	/**
	 * Returns the viewports that hide the block of a source: the viewports
	 * that do not show the source and the viewports that `disabled_on`
	 * hides.
	 *
	 * @param Node     $node      Video module node.
	 * @param string[] $viewports Viewports that show the source.
	 * @return string[]
	 */
	private function hidden_viewports_for( Node $node, array $viewports ): array {
		$attributes = $this->common_attributes( $node );
		$disabled   = array_keys( $attributes['metadata']['blockVisibility']['viewport'] ?? [] );

		return array_values(
			array_filter(
				self::VISIBILITY_VIEWPORTS,
				fn( string $viewport ) => in_array( $viewport, $disabled, true ) || ! in_array( $viewport, $viewports, true )
			)
		);
	}

	/**
	 * Returns the viewports that show each video source.
	 *
	 * Divi keeps tablet and phone sources in `src_tablet` and `src_phone`
	 * when `src_last_edited` starts with `on`, and the same for the WebM
	 * source. A missing tablet value takes the desktop value, and a missing
	 * phone value takes the tablet value. Divi shows no video on a tablet
	 * with an empty source. On a phone with an empty source, Divi shows no
	 * video when the tablet has a source, and the desktop video when the
	 * tablet source is also empty.
	 *
	 * @param Node $node Video module node.
	 * @return array<string, string[]> Viewports per source, empty when the desktop has no source.
	 */
	private function viewport_sources( Node $node ): array {
		$values = [];

		foreach ( [ 'src', 'src_webm' ] as $name ) {
			$desktop    = $node->attr( $name );
			$responsive = str_starts_with( $node->attr( $name . '_last_edited' ), 'on' );
			$tablet     = $responsive && array_key_exists( $name . '_tablet', $node->attrs ) ? (string) $node->attrs[ $name . '_tablet' ] : $desktop;
			$phone      = $responsive && array_key_exists( $name . '_phone', $node->attrs ) ? (string) $node->attrs[ $name . '_phone' ] : $tablet;

			// Divi stores the URL as HTML text, with `&amp;` between the parameters.
			$values[ $name ] = array_map(
				fn( string $url ) => html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' ),
				[
					'desktop' => $desktop,
					'tablet'  => $tablet,
					'mobile'  => $phone,
				]
			);
		}

		$by_viewport = [];

		foreach ( [ 'desktop', 'tablet', 'mobile' ] as $viewport ) {
			$by_viewport[ $viewport ] = '' !== $values['src'][ $viewport ] ? $values['src'][ $viewport ] : $values['src_webm'][ $viewport ];
		}

		if ( '' === $by_viewport['desktop'] ) {
			return [];
		}

		if ( '' === $by_viewport['mobile'] && '' === $by_viewport['tablet'] ) {
			$by_viewport['mobile'] = $by_viewport['desktop'];
		}

		$sources = [];

		foreach ( $by_viewport as $viewport => $src ) {
			if ( '' !== $src ) {
				$sources[ $src ][] = $viewport;
			}
		}

		return $sources;
	}

	/**
	 * Builds the Embed block for the URL of an oEmbed provider, or the Video
	 * block for a file. The block is hidden on the viewports that do not
	 * show this source and on the viewports that `disabled_on` hides.
	 *
	 * A block in the Group of a module with more than one source does not
	 * get the module ID, the module class or the admin label. The Group
	 * holds them.
	 *
	 * @param Node     $node       Video module node.
	 * @param string   $src        Video source.
	 * @param StyleSet $style      Module styles.
	 * @param string[] $viewports  Viewports that show this source.
	 * @param bool     $is_wrapped Whether the block goes in the Group of a module with more than one source.
	 * @return array|null Block spec, or null when every viewport hides the block.
	 */
	private function video_block( Node $node, string $src, StyleSet $style, array $viewports, bool $is_wrapped = false ): ?array {
		$provider   = $this->provider( $src );
		$class_name = null === $provider ? '' : RawHandler::VIDEO_CLASSES;
		$attributes = $this->common_attributes( $node, $class_name );
		$hidden     = $this->hidden_viewports_for( $node, $viewports );

		if ( count( $hidden ) === count( self::VISIBILITY_VIEWPORTS ) ) {
			return null;
		}

		if ( $is_wrapped ) {
			unset( $attributes['anchor'], $attributes['className'], $attributes['metadata']['name'] );

			if ( '' !== $class_name ) {
				$attributes['className'] = $class_name;
			}

			if ( [] === ( $attributes['metadata'] ?? null ) ) {
				unset( $attributes['metadata'] );
			}
		}

		if ( [] !== $hidden ) {
			$attributes['metadata']['blockVisibility']['viewport'] = array_fill_keys( $hidden, false );
		}

		if ( null === $provider ) {
			$attributes = array_merge(
				$attributes,
				[
					'src'   => $src,
					'style' => $style->to_style(),
				]
			);

			return Spec::block( 'core/video', $this->with_attachment_id( $attributes, $src ) );
		}

		$attributes = array_merge(
			$attributes,
			[
				'url'              => self::watch_url( $src ),
				'type'             => 'video',
				'providerNameSlug' => $provider,
				'responsive'       => true,
				'style'            => $style->to_style(),
			]
		);

		return Spec::block( 'core/embed', $attributes );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		return [
			$tag => $this->common_coverage()
				->merge( $this->design_coverage( [ 'background', 'padding' ] ) )
				->handled( [ 'src' ], Declaration::RESPONSIVE, 'tablet and phone sources show on their viewport; an empty one hides the video as Divi does' )
				->partial( [ 'src_webm' ], Declaration::RESPONSIVE, 'used without src; noted as "webm video source" with src' )
				->noted( [ 'image_src' ], 'video overlay image' ),
		];
	}

	/**
	 * Returns the embed provider slug for a video URL, or null for a video
	 * file. The slug is empty for an oEmbed provider that has no embed
	 * variation.
	 *
	 * @param string $url Video URL.
	 * @return string|null
	 */
	private function provider( string $url ): ?string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		switch ( true ) {
			case self::is_host( $host, [ 'youtube.com', 'youtu.be', 'youtube-nocookie.com' ] ):
				return 'youtube';
			case self::is_host( $host, [ 'vimeo.com' ] ):
				return 'vimeo';
			default:
				break;
		}

		$path      = (string) wp_parse_url( $url, PHP_URL_PATH );
		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		if ( in_array( $extension, wp_get_video_extensions(), true ) ) {
			return null;
		}

		$endpoint = _wp_oembed_get_object()->get_provider( $url, [ 'discover' => false ] );

		if ( ! is_string( $endpoint ) || '' === $endpoint ) {
			return null;
		}

		return RawHandler::embed_provider( $url )['slug'] ?? '';
	}

	/**
	 * Returns the watch URL of a YouTube `/embed/<id>` URL, with its start
	 * time and playlist, or the playlist URL for a videoseries embed. Other URLs stay
	 * as they are.
	 *
	 * @param string $url Video URL.
	 * @return string
	 */
	private static function watch_url( string $url ): string {
		$host     = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$is_embed = 1 === preg_match( '#^/embed/([\w-]+)/?$#', $path, $matches );

		if ( ! self::is_host( $host, [ 'youtube.com', 'youtube-nocookie.com' ] ) || ! $is_embed ) {
			return $url;
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$playlist = $query['list'] ?? '';
		$has_list = is_string( $playlist ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/D', $playlist );

		if ( 'videoseries' === $matches[1] ) {
			return $has_list ? 'https://www.youtube.com/playlist?list=' . $playlist : $url;
		}

		$watch = 'https://www.youtube.com/watch?v=' . $matches[1];

		if ( $has_list ) {
			$watch .= '&list=' . $playlist;
		}

		$start = isset( $query['start'] ) && is_string( $query['start'] ) ? $query['start'] : '';

		$is_numeric_start = preg_match( '/^\d+$/', $start );

		if ( 1 === $is_numeric_start ) {
			$watch .= '&t=' . $start;
		}

		return $watch;
	}

	/**
	 * Whether a host is one of the domains or a subdomain of one.
	 *
	 * @param string   $host    Lowercase host.
	 * @param string[] $domains Domains, such as `youtube.com`.
	 * @return bool
	 */
	private static function is_host( string $host, array $domains ): bool {
		foreach ( $domains as $domain ) {
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}

		return false;
	}
}
