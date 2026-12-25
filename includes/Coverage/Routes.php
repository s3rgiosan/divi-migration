<?php

namespace S3S\WP\DiviMigration\Coverage;

use S3S\WP\DiviMigration\Serializer\RawHandler;
use S3S\WP\DiviMigration\Shortcodes\Census;

defined( 'ABSPATH' ) || exit;

/**
 * Picks few test routes that together show every Divi setting family that
 * the content uses, and every kind of classic content.
 *
 * A family is a module type, or a coverage row with a use that changes how
 * the page looks: a module, setting family and variant, a page setting, or
 * a shortcode (see `Report`). Classic content adds one family per post type that has classic
 * posts, and one per classic content feature (see `FEATURES`).
 *
 * A route is a published post's URL, or the URL where a Theme Builder layout
 * shows (see `TemplateRoutes`). Posts and layouts at the same URL make one
 * route. The pick is a greedy set cover: the route that shows the most
 * families without a route comes first; on a tie, the route with fewer
 * modules, then the most recent route, then the first URL in sort order.
 */
class Routes {

	/**
	 * Module column of the family of a post type's classic posts.
	 */
	const CLASSIC = '(classic)';

	/**
	 * Module column of the family of a classic content feature.
	 */
	const CLASSIC_FEATURE = '(classic feature)';

	/**
	 * Classic content features that change how a post renders. Each one is a
	 * family of its own.
	 */
	const FEATURES = [ 'images', 'floated images', 'captions', 'galleries', 'embeds', 'lists', 'tables', 'headings', 'quotes', 'shortcodes' ];

	/**
	 * Shortcodes that a feature of their own covers.
	 */
	const FEATURE_SHORTCODES = [
		'caption'    => 'captions',
		'wp_caption' => 'captions',
		'gallery'    => 'galleries',
		'embed'      => 'embeds',
	];

	/**
	 * Columns of the route table.
	 */
	const FIELDS = [ 'url', 'ID', 'post_type', 'kind', 'modules', 'new', 'covers', 'note' ];

	/**
	 * Columns of the table of families without a route.
	 */
	const GAP_FIELDS = [ 'module', 'family', 'variant', 'posts', 'reason' ];

	/**
	 * Most posts that the reason of a family without a route names.
	 */
	const HOLDERS = 5;

	/**
	 * Kind of a route post with Divi content.
	 */
	const BUILDER = 'builder';

	/**
	 * Kind of a route post with classic content.
	 */
	const CLASSIC_KIND = 'classic';

	/**
	 * Kind of a Theme Builder layout.
	 */
	const LAYOUT = 'layout';

	/**
	 * Families, keyed by family key.
	 *
	 * @var array<string, array{module: string, family: string, variant: string}>
	 */
	private array $families = [];

	/**
	 * Family keys of each post, keyed by post ID.
	 *
	 * @var array<int, array<string, true>>
	 */
	private array $post_families = [];

	/**
	 * Posts, keyed by post ID.
	 *
	 * @var array<int, array{post_type: string, kind: string, modules: int, date: string, url: string, note: string}>
	 */
	private array $posts = [];

	/**
	 * URLs where Theme Builder layouts show.
	 *
	 * @var array<int, array{layout: int, url: string, note: string}>
	 */
	private array $layouts = [];

	/**
	 * Adds the families of a coverage report: its rows with a use that
	 * changes how the page looks (see `Report::effective_rows()`). Rows of
	 * builder settings without a visual effect (`ignored-meta`) and of the
	 * hover, sticky and responsive switches are left out.
	 *
	 * @param array<int, array{module: string, family: string, variant: string, status: string, posts: int[]}> $rows Coverage rows.
	 * @return void
	 */
	public function add_coverage( array $rows ): void {
		foreach ( $rows as $row ) {
			if ( Declaration::IGNORED_META === $row['status'] || in_array( $row['variant'], Declaration::SWITCHES, true ) ) {
				continue;
			}

			$key = $this->add_family( $row['module'], $row['family'], $row['variant'] );

			foreach ( $row['posts'] as $id ) {
				$this->post_families[ (int) $id ][ $key ] = true;
			}
		}
	}

	/**
	 * Adds one family per module type, so that a module used with Divi's
	 * defaults only has a route too.
	 *
	 * @param array<string, int[]> $modules Post IDs keyed by module tag (see `Report::module_posts()`).
	 * @return void
	 */
	public function add_modules( array $modules ): void {
		foreach ( $modules as $tag => $ids ) {
			$key = $this->add_family( (string) $tag, Report::WHOLE_MODULE, '' );

			foreach ( $ids as $id ) {
				$this->post_families[ (int) $id ][ $key ] = true;
			}
		}
	}

	/**
	 * Adds the families of a classic post: its post type, and each classic
	 * content feature it has.
	 *
	 * @param int    $id        Post ID.
	 * @param string $post_type Post type.
	 * @param string $content   Post content.
	 * @return void
	 */
	public function add_classic( int $id, string $post_type, string $content ): void {
		$keys = [ $this->add_family( self::CLASSIC, $post_type, '' ) ];

		foreach ( self::features( $content ) as $feature ) {
			$keys[] = $this->add_family( self::CLASSIC_FEATURE, $feature, '' );
		}

		foreach ( $keys as $key ) {
			$this->post_families[ $id ][ $key ] = true;
		}
	}

	/**
	 * Adds a post that holds families: a post with Divi or classic content,
	 * a Library item or a Theme Builder layout.
	 *
	 * @param int    $id        Post ID.
	 * @param string $post_type Post type.
	 * @param string $kind      `builder`, `classic` or `layout`.
	 * @param int    $modules   Number of modules in the post.
	 * @param string $date      Post date, `Y-m-d H:i:s`.
	 * @param string $url       URL of the post, or an empty string when the post is not a route.
	 * @param string $note      Why the post is not a route, such as its status.
	 * @return void
	 */
	public function add_post( int $id, string $post_type, string $kind, int $modules, string $date, string $url, string $note ): void {
		$this->posts[ $id ] = [
			'post_type' => $post_type,
			'kind'      => $kind,
			'modules'   => $modules,
			'date'      => $date,
			'url'       => $url,
			'note'      => $note,
		];
	}

	/**
	 * Adds a URL where a Theme Builder layout shows. An empty URL keeps the
	 * layout out of the routes, and the note says why.
	 *
	 * @param int    $layout Layout post ID.
	 * @param string $url    URL, or an empty string.
	 * @param string $note   Template and condition that show the layout there, or why no URL shows it.
	 * @return void
	 */
	public function add_layout( int $layout, string $url, string $note ): void {
		$this->layouts[] = [
			'layout' => $layout,
			'url'    => $url,
			'note'   => $note,
		];
	}

	/**
	 * Picks the routes, and lists the families that no route shows.
	 *
	 * @param int $max Most routes to pick, or 0 for no limit.
	 * @return array{routes: array<int, array{url: string, ID: string, post_type: string, kind: string, modules: int, new: int, covers: string, note: string}>, gaps: array<int, array{module: string, family: string, variant: string, posts: int, reason: string}>}
	 */
	public function pick( int $max = 0 ): array {
		$candidates = $this->candidates();
		$uncovered  = array_fill_keys( array_keys( $this->families ), true );
		$routes     = [];

		$left = 0 === $max ? PHP_INT_MAX : $max;

		while ( [] !== $uncovered && $left > 0 ) {
			$best_url  = null;
			$best_rank = null;

			foreach ( $candidates as $url => $candidate ) {
				$gain = count( array_intersect_key( $candidate['families'], $uncovered ) );

				if ( 0 === $gain ) {
					continue;
				}

				// More new families, fewer modules, a later date, then the URL.
				$rank = [ -$gain, $candidate['modules'], self::negate_date( $candidate['date'] ), (string) $url ];

				if ( null === $best_rank || $rank < $best_rank ) {
					$best_url  = (string) $url;
					$best_rank = $rank;
				}
			}

			if ( null === $best_url ) {
				break;
			}

			$candidate = $candidates[ $best_url ];
			$new       = array_intersect_key( $uncovered, $candidate['families'] );
			$uncovered = array_diff_key( $uncovered, $new );

			$routes[] = [
				'url'       => $best_url,
				'ID'        => implode( ', ', $candidate['ids'] ),
				'post_type' => implode( ', ', array_unique( $candidate['post_types'] ) ),
				'kind'      => implode( ', ', array_unique( $candidate['kinds'] ) ),
				'modules'   => $candidate['modules'],
				'new'       => count( $new ),
				'covers'    => implode( ', ', array_map( [ $this, 'label' ], array_keys( $new ) ) ),
				'note'      => implode( '; ', $candidate['notes'] ),
			];

			unset( $candidates[ $best_url ] );
			--$left;
		}

		$gaps = [];

		foreach ( array_keys( $uncovered ) as $key ) {
			$gaps[] = $this->gap( $key, $candidates );
		}

		return [
			'routes' => $routes,
			'gaps'   => $gaps,
		];
	}

	/**
	 * Returns the classic content features of a post's content, in the order
	 * of `FEATURES`:
	 *
	 * - `images`: an `img` element;
	 * - `floated images`: an image aligned left or right in a paragraph with
	 *   text;
	 * - `captions`: a `[caption]` or `[wp_caption]` shortcode;
	 * - `galleries`: a `[gallery]` shortcode;
	 * - `embeds`: an `iframe`, an `[embed]` shortcode, or a URL that core
	 *   embeds, alone on its line or in a paragraph (see `WP_Embed::autoembed()`);
	 * - `lists`: a `ul` or `ol` element;
	 * - `tables`: a `table` element;
	 * - `headings`: an `h1` to `h6` element;
	 * - `quotes`: a `blockquote` element;
	 * - `shortcodes`: any other shortcode.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	public static function features( string $content ): array {
		$found = [];
		$tags  = [];

		foreach ( Census::matches( $content ) as $match ) {
			if ( $match['shortcode'] ) {
				$tags[ $match['tag'] ] = true;
			}
		}

		foreach ( self::FEATURE_SHORTCODES as $tag => $feature ) {
			if ( isset( $tags[ $tag ] ) ) {
				$found[ $feature ] = true;
			}
		}

		$patterns = [
			'images'   => '/<img\b/i',
			'embeds'   => '/<iframe\b|^\s*https?:\/\/[^\s<>"]+\s*$|<p(?: [^>]*)?>\s*https?:\/\/[^\s<>"]+\s*<\/p>/im',
			'lists'    => '/<(?:ul|ol)\b/i',
			'tables'   => '/<table\b/i',
			'headings' => '/<h[1-6]\b/i',
			'quotes'   => '/<blockquote\b/i',
		];

		foreach ( $patterns as $feature => $pattern ) {
			if ( 1 === preg_match( $pattern, $content ) ) {
				$found[ $feature ] = true;
			}
		}

		if ( self::has_floated_image( $content ) ) {
			$found['floated images'] = true;
		}

		if ( [] !== array_diff_key( $tags, self::FEATURE_SHORTCODES ) ) {
			$found['shortcodes'] = true;
		}

		return array_values( array_filter( self::FEATURES, fn( string $feature ) => isset( $found[ $feature ] ) ) );
	}

	/**
	 * Whether a paragraph holds text and an image aligned left or right. A
	 * paragraph ends at a blank line or at a block element's tag, as in
	 * `wpautop()`. Captioned images do not count.
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	private static function has_floated_image( string $content ): bool {
		$content    = (string) preg_replace( '#\[(caption|wp_caption)\b.*?\[/\1\]#is', "\n\n", $content );
		$paragraphs = (array) preg_split( '#\n\s*\n|</?(?:' . implode( '|', RawHandler::BLOCK_ELEMENTS ) . '|li|td|th)\b[^>]*>#i', $content );

		foreach ( $paragraphs as $paragraph ) {
			if ( 1 !== preg_match( '/<img\b[^>]*\sclass=["\'][^"\']*\balign(?:left|right)\b/i', $paragraph ) ) {
				continue;
			}

			if ( '' !== preg_replace( '/[\s\x{00a0}]|&nbsp;/u', '', wp_strip_all_tags( $paragraph ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Adds a family and returns its key.
	 *
	 * @param string $module  Module column.
	 * @param string $family  Family column.
	 * @param string $variant Variant column.
	 * @return string
	 */
	private function add_family( string $module, string $family, string $variant ): string {
		$key = $module . "\0" . $family . "\0" . $variant;

		$this->families[ $key ] ??= [
			'module'  => $module,
			'family'  => $family,
			'variant' => $variant,
		];

		return $key;
	}

	/**
	 * Returns the routes to pick from, keyed by URL: the posts with a URL,
	 * and the URLs where layouts show. Posts and layouts with the same URL
	 * make one route, with the families, modules and notes of each.
	 *
	 * @return array<string, array{ids: string[], post_types: string[], kinds: string[], modules: int, date: string, families: array<string, true>, notes: string[]}>
	 */
	private function candidates(): array {
		$candidates = [];
		$entries    = [];

		foreach ( $this->posts as $id => $post ) {
			if ( '' !== $post['url'] ) {
				$entries[] = [ (int) $id, $post['url'], '' ];
			}
		}

		foreach ( $this->layouts as $layout ) {
			if ( '' !== $layout['url'] && isset( $this->posts[ $layout['layout'] ] ) ) {
				$entries[] = [ $layout['layout'], $layout['url'], $layout['note'] ];
			}
		}

		foreach ( $entries as [ $id, $url, $note ] ) {
			$post = $this->posts[ $id ];

			$candidate = $candidates[ $url ] ?? [
				'ids'        => [],
				'post_types' => [],
				'kinds'      => [],
				'modules'    => 0,
				'date'       => '',
				'families'   => [],
				'notes'      => [],
			];

			if ( ! in_array( (string) $id, $candidate['ids'], true ) ) {
				$candidate['ids'][]        = (string) $id;
				$candidate['post_types'][] = $post['post_type'];
				$candidate['kinds'][]      = $post['kind'];
				$candidate['modules']     += $post['modules'];
				$candidate['date']         = max( $candidate['date'], $post['date'] );
				$candidate['families']    += $this->post_families[ $id ] ?? [];
			}

			if ( '' !== $note ) {
				$candidate['notes'][] = $note;
			}

			$candidates[ $url ] = $candidate;
		}

		return $candidates;
	}

	/**
	 * Returns the row of a family without a route. The reason names the
	 * posts that hold the family, lowest ID first, and why none is a route,
	 * or says that the route limit left it out.
	 *
	 * @param string $key        Family key.
	 * @param array  $candidates Routes that the pick left, keyed by URL.
	 * @return array{module: string, family: string, variant: string, posts: int, reason: string}
	 */
	private function gap( string $key, array $candidates ): array {
		$holders = [];

		foreach ( $this->post_families as $id => $families ) {
			if ( isset( $families[ $key ] ) ) {
				$holders[] = (int) $id;
			}
		}

		sort( $holders );

		$reason = '';

		foreach ( $candidates as $candidate ) {
			if ( isset( $candidate['families'][ $key ] ) ) {
				$reason = 'over the route limit (--max)';
				break;
			}
		}

		if ( '' === $reason ) {
			$names = [];

			foreach ( array_slice( $holders, 0, self::HOLDERS ) as $id ) {
				$post    = $this->posts[ $id ] ?? null;
				$names[] = null === $post ? sprintf( '%d', $id ) : sprintf( '%d (%s, %s)', $id, $post['post_type'], $this->holder_note( $id ) );
			}

			$more   = count( $holders ) - self::HOLDERS;
			$reason = 'only in ' . implode( '; ', $names ) . ( $more > 0 ? sprintf( '; and %d more', $more ) : '' );
		}

		return [
			'module'  => $this->families[ $key ]['module'],
			'family'  => $this->families[ $key ]['family'],
			'variant' => $this->families[ $key ]['variant'],
			'posts'   => count( $holders ),
			'reason'  => $reason,
		];
	}

	/**
	 * Returns why a post that holds a family is not a route: its own note,
	 * or the notes of its layout URLs.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function holder_note( int $id ): string {
		$notes = [];

		foreach ( $this->layouts as $layout ) {
			if ( $layout['layout'] === $id && '' !== $layout['note'] ) {
				$notes[] = $layout['note'];
			}
		}

		return [] !== $notes ? implode( '; ', array_unique( $notes ) ) : $this->posts[ $id ]['note'];
	}

	/**
	 * Returns a family's label for the route table, such as
	 * `et_pb_text text_font (tablet)`. A whole-module row shows the module
	 * only, and a desktop row has no variant.
	 *
	 * @param string $key Family key.
	 * @return string
	 */
	private function label( string $key ): string {
		$family = $this->families[ $key ];
		$label  = Report::WHOLE_MODULE === $family['family'] ? $family['module'] : $family['module'] . ' ' . $family['family'];

		if ( '' !== $family['variant'] && 'desktop' !== $family['variant'] ) {
			$label .= ' (' . $family['variant'] . ')';
		}

		return $label;
	}

	/**
	 * Returns a sort key that puts later dates first: each digit of the
	 * date subtracted from 9.
	 *
	 * @param string $date Date, `Y-m-d H:i:s`, or an empty string.
	 * @return string
	 */
	private static function negate_date( string $date ): string {
		if ( '' === $date ) {
			return '~';
		}

		return strtr( $date, '0123456789', '9876543210' );
	}
}
