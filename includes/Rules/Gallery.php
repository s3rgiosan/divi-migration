<?php

namespace S3S\WP\DiviMigration\Rules;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\StyleSet;
use S3S\WP\DiviMigration\Targets\CarouselData;
use S3S\WP\DiviMigration\Targets\CarouselTarget;
use S3S\WP\DiviMigration\Targets\CoreCover;
use S3S\WP\DiviMigration\Targets\Slide;
use S3S\WP\DiviMigration\Targets\Targets;

defined( 'ABSPATH' ) || exit;

/**
 * Converts a gallery module into a Gallery block with one Image block per
 * image, in Divi's order.
 *
 * The grid layout has as many images per row as Divi shows for the column
 * that holds the module, cropped to Divi's landscape or portrait shape, with
 * each image's title and caption below it. Without pagination, the grid holds
 * only the images of Divi's first page. A click opens the image in the
 * lightbox.
 * The slider layout (`fullwidth="on"`) becomes a carousel of the carousel
 * target, one image per slide. With the `core-cover` target, which has no
 * carousel, it stays a Gallery block.
 */
class Gallery extends Module implements Covered, Targeted {

	use GridItems;

	/**
	 * Aspect ratios of Divi's grid thumbnails: 400 by 284 pixels for
	 * landscape and 400 by 516 for portrait.
	 */
	const ASPECT_RATIOS = [
		'landscape' => '400/284',
		'portrait'  => '400/516',
	];

	/**
	 * Divi's images per page in the grid.
	 */
	const PER_PAGE = 4;

	/**
	 * Default time between slides, in milliseconds, when autoplay is on.
	 */
	const DEFAULT_INTERVAL = 7000;

	/**
	 * {@inheritDoc}
	 */
	public function convert( Node $node, Converter $converter ): array {
		$images = $this->images( $node, $converter );

		if ( [] === $images ) {
			return [];
		}

		$this->note_unconverted( $node, $converter, 'overlay icon and color', [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ] );

		if ( $node->is_on( 'fullwidth' ) ) {
			$target = $converter->target( 'carousel', $node->tag );

			if ( $target instanceof CarouselTarget && ! $target instanceof CoreCover ) {
				return $this->wrap( $node, $this->carousel( $node, $images, $target, $converter ), new StyleSet() );
			}

			$converter->note( $node->tag, 'not converted: slider layout, shown as a gallery' );
		}

		return $this->wrap( $node, [ $this->gallery( $node, $images, $converter ) ], new StyleSet() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function coverage( string $tag ): array {
		$declared = $this->common_coverage()
			->merge( $this->design_coverage( [ 'height' ] ), $this->sized_layout_coverage() )
			->handled( [ 'gallery_ids', 'gallery_orderby', 'fullwidth', 'orientation', 'show_title_and_caption' ] )
			->partial( [ 'show_pagination', 'posts_number' ], Declaration::DESKTOP, 'with pagination, every image shows on one page' )
			->noted( [ 'hover_icon', 'zoom_icon_color', 'hover_overlay_color' ], 'overlay icon and color' )
			->meta( [ 'gallery_captions' ], 'Divi does not read it' );

		if ( $this->target instanceof CoreCover ) {
			$declared
				->ignored( [ 'auto', 'auto_speed' ], $this->target_drops() )
				->noted( [ 'fullwidth' ], 'slider layout, shown as a gallery' );
		} else {
			$declared
				->handled( [ 'auto', 'auto_speed' ] )
				->partial( [ 'gallery_orderby' ], Declaration::DESKTOP, 'random order applies in the grid layout only' );
		}

		return [ $tag => $declared ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function for_targets( Targets $targets ): ?Rule {
		return $this->with_target( $targets, 'carousel', CarouselTarget::class ) ?? $this;
	}

	/**
	 * Returns the gallery's images, in Divi's order: the image attachments
	 * of `gallery_ids`, in the order of the list. IDs that are not image
	 * attachments are dropped, as Divi drops them, and the report notes them.
	 *
	 * @param Node      $node      Module node.
	 * @param Converter $converter Converter, for the report.
	 * @return array<int, array{id: int, url: string, alt: string, caption: string, title: string}>
	 */
	private function images( Node $node, Converter $converter ): array {
		$images  = [];
		$missing = false;

		foreach ( explode( ',', $node->attr( 'gallery_ids' ) ) as $value ) {
			$id = (int) trim( $value );

			if ( $id <= 0 ) {
				continue;
			}

			$attachment = get_post( $id );
			$url        = $attachment instanceof \WP_Post && 'attachment' === $attachment->post_type && 'inherit' === $attachment->post_status && wp_attachment_is_image( $attachment )
				? wp_get_attachment_image_url( $id, 'large' )
				: false;

			if ( ! $attachment instanceof \WP_Post || ! is_string( $url ) || '' === $url ) {
				$missing = true;
				continue;
			}

			$alt     = get_post_meta( $id, '_wp_attachment_image_alt', true );
			$caption = wp_get_attachment_caption( $id );

			$images[ $id ] = [
				'id'      => $id,
				'url'     => $url,
				'alt'     => is_string( $alt ) ? $alt : '',
				'caption' => is_string( $caption ) ? trim( $caption ) : '',
				'title'   => trim( $attachment->post_title ),
			];
		}

		if ( $missing ) {
			$converter->note( $node->tag, 'not converted: missing gallery images' );
		}

		return array_values( $images );
	}

	/**
	 * Returns the Gallery block.
	 *
	 * @param Node      $node      Module node.
	 * @param array[]   $images    Images from `images()`.
	 * @param Converter $converter Converter.
	 * @return array
	 */
	private function gallery( Node $node, array $images, Converter $converter ): array {
		$is_grid      = ! $node->is_on( 'fullwidth' );
		$show_caption = $is_grid && 'off' !== $node->attr( 'show_title_and_caption', 'on' );
		$orientation  = 'portrait' === $node->attr( 'orientation' ) ? 'portrait' : 'landscape';
		$ratio        = self::ASPECT_RATIOS[ $orientation ];
		$per_page     = (int) $node->attr( 'posts_number' );
		$per_page     = $per_page > 0 ? $per_page : self::PER_PAGE;

		if ( $is_grid && 'off' === $node->attr( 'show_pagination', 'on' ) ) {
			if ( 'rand' === $node->attr( 'gallery_orderby' ) && count( $images ) > $per_page ) {
				$converter->note( $node->tag, 'not converted: random choice from all gallery images' );
			}

			$images = array_slice( $images, 0, $per_page );
		}

		$count = count( $images );

		if ( $is_grid && $count > $per_page ) {
			$converter->note( $node->tag, 'not converted: gallery pagination' );
		}

		$blocks = [];

		foreach ( $images as $image ) {
			$blocks[] = Spec::block(
				'core/image',
				[
					'id'              => $image['id'],
					'url'             => $image['url'],
					'alt'             => $image['alt'],
					'caption'         => $show_caption ? self::caption( $image['title'], $image['caption'] ) : '',
					'sizeSlug'        => 'large',
					'linkDestination' => 'none',
					'lightbox'        => [ 'enabled' => true ],
					'aspectRatio'     => $is_grid ? $ratio : '',
					'scale'           => $is_grid ? 'cover' : '',
				]
			);
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'height' ], $converter );

		if ( $is_grid ) {
			$own    = $style->to_style();
			$bottom = $own['spacing']['padding']['bottom'] ?? '';
			$ends   = self::grid_end_space( $converter );

			// The space of the last items comes on top of the module's own bottom padding.
			foreach ( array_combine( array_keys( $ends ), [ $own, $own['@tablet'] ?? [], $own['@mobile'] ?? [] ] ) as $viewport => $state ) {
				$ends[ $viewport ] = self::css_sum( $state['spacing']['padding']['bottom'] ?? $bottom, $ends[ $viewport ] );
			}

			$style->set( [ 'spacing', 'padding', 'bottom' ], $ends );
		}

		// The slider layout shows one image at a time, so without a carousel the images stack.
		$columns = $is_grid ? self::grid_item_columns( $converter->column_types() ) : 1;
		$gap     = $is_grid ? [ 'spacing' => [ 'blockGap' => self::grid_item_gap( $converter->column_types(), $converter->settings ) ] ] : [];

		$attributes = array_merge(
			$this->common_attributes( $node ),
			[
				'columns'     => $columns,
				'linkTo'      => 'lightbox',
				'sizeSlug'    => 'large',
				'randomOrder' => 'rand' === $node->attr( 'gallery_orderby' ),
				'aspectRatio' => $is_grid ? $ratio : '',
				'style'       => array_replace_recursive( $gap, $style->to_style() ),
			]
		);

		return Spec::block( 'core/gallery', $attributes, $blocks );
	}

	/**
	 * Returns an image caption: the title in bold, then the caption text on
	 * the next line. A part that is empty is left out.
	 *
	 * @param string $title Image title.
	 * @param string $text  Image caption.
	 * @return string
	 */
	private static function caption( string $title, string $text ): string {
		$title = wp_kses_post( $title );
		$text  = wp_kses_post( $text );

		return implode( '<br>', array_filter( [ '' !== $title ? '<strong>' . $title . '</strong>' : '', $text ], fn( string $part ) => '' !== $part ) );
	}

	/**
	 * Returns the carousel of the slider layout: one slide per image, with
	 * Divi's arrows and dots, and autoplay when `auto` is on.
	 *
	 * @param Node           $node      Module node.
	 * @param array[]        $images    Images from `images()`.
	 * @param CarouselTarget $target    Carousel target.
	 * @param Converter      $converter Converter.
	 * @return array[]
	 */
	private function carousel( Node $node, array $images, CarouselTarget $target, Converter $converter ): array {
		if ( 'rand' === $node->attr( 'gallery_orderby' ) ) {
			$converter->note( $node->tag, 'not converted: random order in the slider layout' );
		}

		$slides = [];

		foreach ( $images as $image ) {
			$slides[] = new Slide(
				blocks: [
					Spec::block(
						'core/image',
						[
							'id'       => $image['id'],
							'url'      => $image['url'],
							'alt'      => $image['alt'],
							'sizeSlug' => 'large',
						]
					),
				],
				background: [],
				style: [],
				attributes: [],
			);
		}

		$style = new StyleSet();
		$this->design( $node, $style, $converter->presets, [ 'height' ], $converter );

		$attributes          = $this->common_attributes( $node );
		$attributes['style'] = $style->to_style();

		return $target->build(
			new CarouselData(
				slides: $slides,
				autoplay: $node->is_on( 'auto' ),
				interval: (int) $node->attr( 'auto_speed', (string) self::DEFAULT_INTERVAL ),
				pause_on_hover: true,
				height: '',
				arrows: true,
				dots: true,
				arrow_color: '',
				dot_color: '',
				fullwidth: false,
				attributes: $attributes,
				aspect_ratio: self::first_image_ratio( $images ),
			)
		);
	}

	/**
	 * Returns the aspect ratio of the first image's large size, such as
	 * `800/450`, or an empty string when the size is not known.
	 *
	 * Divi shows each slider image at the module width and its own height,
	 * and the module takes the height of the image on view. A carousel
	 * slide with this ratio shows the first image as Divi does on load. An
	 * image with another ratio shows whole, at the same height.
	 *
	 * @param array[] $images Images from `images()`.
	 * @return string
	 */
	private static function first_image_ratio( array $images ): string {
		$source = isset( $images[0]['id'] ) ? wp_get_attachment_image_src( (int) $images[0]['id'], 'large' ) : false;

		if ( ! is_array( $source ) || ! is_int( $source[1] ?? null ) || ! is_int( $source[2] ?? null ) || $source[1] <= 0 || $source[2] <= 0 ) {
			return '';
		}

		return $source[1] . '/' . $source[2];
	}

	/**
	 * Returns the sum of two CSS lengths. An empty or zero length does not
	 * count.
	 *
	 * @param string $first  Length, or an empty string.
	 * @param string $second Length, or an empty string.
	 * @return string
	 */
	private static function css_sum( string $first, string $second ): string {
		$lengths = array_filter( [ $first, $second ], fn( string $length ) => '' !== $length && 1 !== preg_match( '/^0(?:\.0+)?[a-z%]*$/i', $length ) );

		return count( $lengths ) > 1 ? 'calc(' . implode( ' + ', $lengths ) . ')' : (string) ( reset( $lengths ) ?: $first );
	}
}
