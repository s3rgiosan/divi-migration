<?php

namespace S3S\WP\DiviMigration\Serializer;

defined( 'ABSPATH' ) || exit;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Styles\Presets;
use S3S\WP\DiviMigration\Targets\CoreTable;
use S3S\WP\DiviMigration\Targets\TableCell;
use S3S\WP\DiviMigration\Targets\TableData;
use S3S\WP\DiviMigration\Targets\TableTarget;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_HTML_Processor;
use WP_HTML_Tag_Processor;
use WP_Post;

// PHP's DOM classes name their properties in camel case.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Turns HTML into block specs.
 *
 * Paragraphs, headings, lists, images, quotes, separators, tables, videos,
 * embeds (a URL on its own) and shortcodes on their own line become their
 * blocks: `[caption]` an Image, `[gallery]` a Gallery, `[audio]`, `[video]`
 * and `[embed]` their blocks, other shortcodes a Shortcode block. Any other
 * element becomes a Custom HTML block, so no markup is lost.
 *
 * Tables go to the table target. Gallery images get their URL, alternative
 * text, caption and link from the attachment.
 *
 * Inline styles on paragraphs, headings and list items become block
 * attributes (palette colors, font sizes and font families as their
 * presets), text colored with a `<span>` becomes the text color format,
 * Divi's `[button]` shortcode becomes a Buttons block, and the migration map
 * can replace or drop other shortcodes.
 *
 * Before the raw handler steps, serialized blocks in the HTML stay as they
 * are, a `<div>` with classes becomes a Group with those classes, its ID and
 * its inline styles, and a paragraph with an image next to other images or
 * text stays a paragraph. Empty paragraphs, such as the `<p>&nbsp;</p>`
 * spacers of classic content, stay unless the handler drops them.
 */
final class RawHandler {

	/**
	 * Elements that sit inside a paragraph.
	 */
	const PHRASING = [ 'a', 'abbr', 'audio', 'b', 'bdi', 'bdo', 'br', 'canvas', 'code', 'data', 'del', 'dfn', 'em', 'embed', 'i', 'img', 'ins', 'kbd', 'mark', 'object', 'q', 'rp', 'rt', 'ruby', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'video', 'wbr' ];

	/**
	 * Elements that show content with no text, so a `<div>` that holds one is not empty.
	 */
	const MEDIA_ELEMENTS = [ 'audio', 'canvas', 'embed', 'iframe', 'img', 'object', 'picture', 'svg', 'video' ];

	/**
	 * Pattern for an element that shows something in rich text with no text.
	 */
	const OBJECT_PATTERN = '/<(audio|br|canvas|embed|iframe|img|input|object|picture|svg|video)\b/i';

	/**
	 * Inline elements that show nothing without text. Text pasted from Word
	 * has `o:p` elements.
	 */
	const TEXT_ELEMENTS = [ 'a', 'abbr', 'b', 'bdi', 'bdo', 'big', 'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'label', 'mark', 'o:p', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr' ];

	/**
	 * Paragraph that browsers make from a stray `</p>`, with a comment that
	 * marks it.
	 */
	const STRAY_PARAGRAPH = '<p><!--stray--></p>';

	/**
	 * Elements without an end tag.
	 */
	const VOID_ELEMENTS = [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ];

	/**
	 * Elements without an end tag that the PHP parser does not know as such.
	 * It puts the content after them in them.
	 */
	const UNKNOWN_VOID_ELEMENTS = [ 'embed', 'source', 'track', 'wbr' ];

	/**
	 * Pattern for a tag, a comment, a script or a style. A `>` in a quoted
	 * attribute value does not end the tag.
	 */
	const TAG_PATTERN = '#(<!--.*?-->|<(?:script|style)\b.*?</(?:script|style)\s*>|</?[a-z](?:[^>=]++|=\s*"[^"]*"|=\s*\'[^\']*\'|=)*+>)#is';

	/**
	 * Inline elements whose end tag browsers ignore inside a paragraph that
	 * started after the element.
	 */
	const PLAIN_INLINE = [ 'abbr', 'bdi', 'bdo', 'cite', 'del', 'dfn', 'ins', 'kbd', 'label', 'mark', 'q', 'samp', 'span', 'sub', 'sup', 'time', 'var' ];

	/**
	 * Text formats: inline elements that browsers start again in a paragraph
	 * when they end in it and started before it.
	 */
	const FORMATS = [ 'a', 'b', 'big', 'code', 'em', 'font', 'i', 's', 'small', 'strike', 'strong', 'tt', 'u' ];

	/**
	 * Text formats that the PHP parser ends when a paragraph starts in them.
	 */
	const ENDED_BY_PARAGRAPH = [ 'b', 'big', 'i', 's', 'small', 'strike', 'tt', 'u' ];

	/**
	 * Number of open elements from which no text format starts again. The PHP
	 * parser drops content that is more than 255 elements deep.
	 */
	const MAX_REPEAT_DEPTH = 100;

	/**
	 * Parts of lists and tables, which hold text or blocks.
	 */
	const PARTS = [ 'caption', 'dd', 'dt', 'li', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ];

	/**
	 * Elements that a paragraph around them does not reach into: a tag inside
	 * them closes no paragraph outside.
	 */
	const PARAGRAPH_SCOPE = [ 'button', 'caption', 'object', 'table', 'td', 'th' ];

	/**
	 * Elements that close an open paragraph when they start.
	 */
	const BLOCK_ELEMENTS = [ 'address', 'article', 'aside', 'blockquote', 'details', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'main', 'menu', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul' ];

	/**
	 * Ordered list types and their list style.
	 */
	const LIST_STYLES = [
		'A' => 'upper-alpha',
		'a' => 'lower-alpha',
		'I' => 'upper-roman',
		'i' => 'lower-roman',
	];

	/**
	 * Embed providers: whether their embeds are responsive, and the URL patterns
	 * that pick the provider.
	 */
	const EMBED_PROVIDERS = [
		'twitter'       => [ true, [ '#^https?://(www\.)?twitter\.com/.+#i' ] ],
		'youtube'       => [ true, [ '#^https?://((m|www)\.)?youtube\.com/.+#i', '#^https?://youtu\.be/.+#i' ] ],
		'facebook'      => [ true, [] ],
		'instagram'     => [ true, [] ],
		'wordpress'     => [ false, [] ],
		'collegehumor'  => [ true, [] ],
		'soundcloud'    => [ true, [ '#^https?://(www\.)?soundcloud\.com/.+#i' ] ],
		'spotify'       => [ true, [ '#^https?://(open|play)\.spotify\.com/.+#i' ] ],
		'flickr'        => [ true, [ '#^https?://(www\.)?flickr\.com/.+#i', '#^https?://flic\.kr/.+#i' ] ],
		'vimeo'         => [ true, [ '#^https?://(www\.)?vimeo\.com/.+#i' ] ],
		'animoto'       => [ true, [ '#^https?://(www\.)?(animoto|video214)\.com/.+#i' ] ],
		'cloudup'       => [ true, [ '#^https?://cloudup\.com/.+#i' ] ],
		'crowdsignal'   => [ true, [ '#^https?://((.+\.)?polldaddy\.com|poll\.fm|.+\.crowdsignal\.net|.+\.survey\.fm)/.+#i' ] ],
		'dailymotion'   => [ true, [ '#^https?://(www\.)?dailymotion\.com/.+#i' ] ],
		'imgur'         => [ true, [ '#^https?://(.+\.)?imgur\.com/.+#i' ] ],
		'issuu'         => [ true, [ '#^https?://(www\.)?issuu\.com/.+#i' ] ],
		'kickstarter'   => [ true, [ '#^https?://(www\.)?kickstarter\.com/.+#i', '#^https?://kck\.st/.+#i' ] ],
		'mixcloud'      => [ true, [ '#^https?://(www\.)?mixcloud\.com/.+#i' ] ],
		'pocket-casts'  => [ true, [ '#^https://pca.st/\w+#i' ] ],
		'reddit'        => [ true, [ '#^https?://(www\.)?reddit\.com/.+#i' ] ],
		'reverbnation'  => [ true, [ '#^https?://(www\.)?reverbnation\.com/.+#i' ] ],
		'scribd'        => [ true, [ '#^https?://(www\.)?scribd\.com/.+#i' ] ],
		'smugmug'       => [ true, [ '#^https?://(.+\.)?smugmug\.com/.*#i' ] ],
		'speaker-deck'  => [ true, [ '#^https?://(www\.)?speakerdeck\.com/.+#i' ] ],
		'tiktok'        => [ true, [ '#^https?://(www\.)?tiktok\.com/.+#i' ] ],
		'ted'           => [ true, [ '#^https?://(www\.|embed\.)?ted\.com/.+#i' ] ],
		'tumblr'        => [ true, [ '#^https?://(.+)\.tumblr\.com/.+#i' ] ],
		'videopress'    => [ true, [ '#^https?://videopress\.com/.+#i' ] ],
		'wordpress-tv'  => [ true, [ '#^https?://wordpress\.tv/.+#i' ] ],
		'amazon-kindle' => [ false, [ '#^https?://([a-z0-9-]+\.)?(amazon|amzn)(\.[a-z]{2,4})+/.+#i', '#^https?://(www\.)?(a\.co|z\.cn)/.+#i' ] ],
		'pinterest'     => [ false, [ '#^https?://([a-z]{2}|www)\.pinterest\.com(\.(au|mx))?/.*#i' ] ],
		'wolfram-cloud' => [ true, [ '#^https?://(www\.)?wolframcloud\.com/obj/.+#i' ] ],
		'bluesky'       => [ false, [ '#^https?://bsky\.app/profile/.+/post/.+#i' ] ],
	];

	/**
	 * Embed providers whose embeds are videos in 16:9.
	 */
	const VIDEO_PROVIDERS = [ 'youtube', 'vimeo' ];

	/**
	 * Classes of a 16:9 embed. With them, the player follows the width of its
	 * container.
	 */
	const VIDEO_CLASSES = 'wp-embed-aspect-16-9 wp-has-aspect-ratio';

	/**
	 * Attribute that marks a figure with no space below it, while the raw
	 * handler works on the HTML.
	 */
	const NO_SPACE = 'data-divi-migration-no-space';

	/**
	 * Shortcode tag pattern: a letter, then letters, digits, `_` or `-`.
	 */
	const SHORTCODE_TAG = '[a-z][a-z0-9_-]*';

	/**
	 * The image of a `[caption]` shortcode, with the link right around it,
	 * and the rest of the content: the pattern of `img_caption_shortcode()`.
	 */
	const CAPTION_IMAGE = '#((?:<a [^>]+>\s*)?<img [^>]+>(?:\s*</a>)?)(.*)#is';

	/**
	 * Shortcodes with their own block, in the order they are tried.
	 * Any other shortcode becomes a Shortcode block.
	 */
	const SHORTCODE_BLOCKS = [
		'caption' => 'core/image',
		'gallery' => 'core/gallery',
		'audio'   => 'core/audio',
		'embed'   => 'core/embed',
		'video'   => 'core/video',
	];

	/**
	 * Block delimiter pattern, as `WP_Block_Parser` reads delimiters.
	 */
	const BLOCK_DELIMITER = '/<!--[ \t\f\r\n]+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)[ \t\f\r\n]+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}[ \t\f\r\n]+\/?-->).)*+)?}[ \t\f\r\n]+)?(?P<void>\/)?-->/s';

	/**
	 * Gallery `link` values and the image link destination they set.
	 */
	const GALLERY_LINKS = [
		'post' => 'attachment',
		'file' => 'media',
	];

	/**
	 * WordPress version whose raw handler splits shortcodes at line
	 * boundaries only (see `line_shortcode_pieces()`).
	 */
	const SHORTCODE_LINES_VERSION = '7.2';

	/**
	 * Inline style properties and the typography attributes they set.
	 */
	const TYPOGRAPHY = [
		'font-weight'     => 'fontWeight',
		'font-style'      => 'fontStyle',
		'text-transform'  => 'textTransform',
		'text-decoration' => 'textDecoration',
		'letter-spacing'  => 'letterSpacing',
	];

	/**
	 * How deep `specs()` runs inside a classed `<div>`, whose HTML was already
	 * read once.
	 *
	 * @var int
	 */
	private int $depth = 0;

	/**
	 * Receives a note for the conversion report, or null.
	 *
	 * @var callable|null
	 */
	private $notifier = null;

	/**
	 * Shortcode tags that the serializer replaces with blocks, in lowercase.
	 *
	 * @var string[]
	 */
	private array $replaced_tags = [];

	/**
	 * Shortcodes whose map entry is being converted, as tag and attributes.
	 *
	 * @var string[]
	 */
	private array $mapping = [];

	/**
	 * Constructor.
	 *
	 * @param TableTarget  $table_target Target for tables.
	 * @param Presets|null $presets      Theme presets that inline colors, font sizes and font families match.
	 * @param array        $shortcodes   Shortcodes to replace or drop, keyed by tag (see `Map`).
	 * @param bool         $drop_empty   Whether to drop empty paragraphs.
	 * @param Classes      $classes      Class translations for inline elements.
	 * @param string|null  $wp_version   WordPress version whose raw handler to follow, or null for the running version.
	 */
	public function __construct(
		private TableTarget $table_target = new CoreTable(),
		private ?Presets $presets = null,
		private array $shortcodes = [],
		private bool $drop_empty = false,
		private Classes $classes = new Classes(),
		private ?string $wp_version = null,
	) {}

	/**
	 * Sets the callback that receives notes for the conversion report.
	 *
	 * @param callable|null $notifier Callback that takes one note string.
	 * @return void
	 */
	public function set_notifier( ?callable $notifier ): void {
		$this->notifier = $notifier;
	}

	/**
	 * Sets the shortcode tags that the serializer replaces with blocks. A
	 * shortcode with one of these tags that stands alone at the top level
	 * becomes a Shortcode block, so the serializer can replace it.
	 *
	 * @param string[] $tags Shortcode tags.
	 * @return void
	 */
	public function set_replaced_tags( array $tags ): void {
		$this->replaced_tags = array_map( 'strtolower', $tags );
	}

	/**
	 * Returns the embed provider slug and responsive setting for a URL, or an
	 * empty array when no provider pattern matches.
	 *
	 * @param string $url URL.
	 * @return array{slug?: string, responsive?: bool}
	 */
	public static function embed_provider( string $url ): array {
		foreach ( self::EMBED_PROVIDERS as $slug => [ $responsive, $patterns ] ) {
			foreach ( $patterns as $pattern ) {
				$matches = 1 === preg_match( $pattern, $url );

				if ( $matches ) {
					return [
						'slug'       => $slug,
						'responsive' => $responsive,
					];
				}
			}
		}

		return [];
	}

	/**
	 * Returns the blocks that the map puts in place of a shortcode. Inside the
	 * HTML of its own entry, the shortcode keeps the converter's handling.
	 *
	 * @param string $tag   Shortcode tag.
	 * @param array  $attrs Shortcode attributes.
	 * @return array[]|null Block specs, empty when the map drops the shortcode, or null when the map keeps it.
	 */
	public function shortcode_specs( string $tag, array $attrs ): ?array {
		$key    = $tag . ' ' . wp_json_encode( $attrs );
		$action = in_array( $key, $this->mapping, true ) ? null : $this->shortcode_action( $tag, $attrs );

		if ( null === $action ) {
			return null;
		}

		if ( 'skip' === $action ) {
			return [];
		}

		if ( str_contains( $action, '<!-- wp:' ) ) {
			return [ Spec::markup( $action ) ];
		}

		$this->mapping[] = $key;

		try {
			return $this->specs( $action );
		} finally {
			array_pop( $this->mapping );
		}
	}

	/**
	 * Returns the block specs for HTML.
	 *
	 * @param string $html HTML.
	 * @return array[]
	 */
	public function specs( string $html ): array {
		$segments = $this->block_segments( $html );

		if ( null !== $segments ) {
			return $this->segment_specs( $segments );
		}

		$spread = $this->spread_caption( $html );

		if ( null !== $spread ) {
			$caption = $this->caption_specs( 'caption', $spread['shortcode'], $this->shortcode_spec( 'caption', $spread['shortcode'] ), $spread['html_before'], $spread['html_after'] );

			return [ ...$this->specs( $spread['before'] ), ...$caption, ...$this->specs( $spread['after'] ) ];
		}

		$body    = $this->load( $this->late_inline_ends( $this->repeat_formats( $html ) ), true );
		$specs   = [];
		$pending = '';

		$this->color_spans( $body );

		if ( 0 === $this->depth ) {
			$this->inline_classes( $body );
		}

		$this->split_inline( $body );

		$flush = function () use ( &$specs, &$pending ) {
			$trimmed = trim( $pending );

			if ( '' !== $trimmed ) {
				array_push( $specs, ...array_filter( $this->raw( $pending ), fn( array $spec ) => ! $this->is_dropped_paragraph( $spec, $pending ) ) );
			}

			$pending = '';
		};

		foreach ( $this->children( $body ) as $node ) {
			$node_tag = $node instanceof DOMElement ? $this->tag( $node ) : '';

			if ( 'div' === $node_tag && '' !== $node->getAttribute( 'class' ) ) {
				$flush();
				$specs[] = $this->group_spec( $node );
				continue;
			}

			// A shortcode that fills a classed `<div>` stands on its own line. At the top level, only a
			// shortcode that the serializer replaces does: the other shortcodes keep the editor's handling.
			$text              = trim( $node->textContent );
			$shortcode_match   = preg_match( '/^\[([a-z][a-z0-9_-]*)(\s[^\[\]]*)?\]$/i', $text, $shortcode_parts );
			$text_is_shortcode = 1 === $shortcode_match;
			$is_shortcode_text = XML_TEXT_NODE === $node->nodeType && $text_is_shortcode;
			$is_replaced       = $text_is_shortcode && in_array( strtolower( $shortcode_parts[1] ), $this->replaced_tags, true );

			if ( $is_shortcode_text && ( $this->depth > 0 || $is_replaced ) && $this->is_alone( $node ) ) {
				$flush();
				$specs[] = Spec::block( 'core/shortcode', [ 'text' => $text ] );
				continue;
			}

			if ( ! $this->drop_empty && $node instanceof DOMElement && $this->is_blank_line( $node ) && ! $this->is_in_shortcode( $node, $pending ) ) {
				$flush();

				if ( ! $this->ends_loose_text( $node, $specs ) ) {
					array_push( $specs, ...$this->raw( $this->outer_html( $node ) ) );
				}

				continue;
			}

			$shortcode = $node instanceof DOMElement && 'p' === $this->tag( $node ) ? $this->standalone_shortcode( $node ) : null;

			if ( null !== $shortcode ) {
				$flush();
				array_push( $specs, ...$shortcode );
				continue;
			}

			if ( $node instanceof DOMElement && $this->has_inline_images( $node ) && ! $this->has_block_shortcode( $node ) ) {
				$flush();

				foreach ( $node->getElementsByTagName( 'img' ) as $inline_image ) {
					$this->drop_unknown_sizes( $inline_image );
				}

				$attributes = [ 'content' => $this->inline_buttons( Html::strip_comments( $this->inner_html( $node ) ) ) ];
				$text_align = $this->text_align( $node );

				if ( '' !== $text_align ) {
					$attributes['style'] = [ 'typography' => [ 'textAlign' => $text_align ] ];
				}

				$specs[] = Spec::block( 'core/paragraph', self::merge( $attributes, $this->style_attributes( $node->getAttribute( 'style' ), false ) ) );
				continue;
			}

			if ( $node instanceof DOMElement ) {
				$pending .= $this->inline_buttons( str_replace( self::STRAY_PARAGRAPH, '<p></p>', $this->outer_html( $node ) ) );
			} elseif ( XML_TEXT_NODE === $node->nodeType ) {
				$pending .= $this->inline_buttons( $this->outer_html( $node ) );
			} else {
				$marker = $this->comment_marker( $node );

				if ( null !== $marker ) {
					$pending .= $this->outer_html( $node );
				}
			}
		}

		$flush();

		return $specs;
	}

	/**
	 * Finds the first `[caption]` shortcode with block element tags inside
	 * it, such as the paragraphs `wpautop()` adds around its parts, and
	 * returns the HTML before it, the shortcode and the HTML after it.
	 *
	 * The shortcode converts before the HTML splits into elements, so its
	 * parts stay together, as WordPress renders it. A paragraph that
	 * `wpautop()` opened before the shortcode and closed after it goes, and
	 * a paragraph cut by the shortcode closes or opens at the cut.
	 *
	 * Only a paragraph can be open at the shortcode. The search skips a
	 * shortcode inside another element, such as a table cell or a list item,
	 * so the cut does not split that element. A classed `<div>` converts its
	 * own HTML, so a shortcode inside it converts there.
	 *
	 * The result also keeps the HTML before and after the shortcode as it
	 * was, in `html_before` and `html_after`.
	 *
	 * @param string $html HTML.
	 * @return array{before: string, shortcode: array, after: string, html_before: string, html_after: string}|null
	 */
	private function spread_caption( string $html ): ?array {
		$block_tag  = '#</?(?:' . implode( '|', self::BLOCK_ELEMENTS ) . ')\b[^>]*>#i';
		$candidates = [];
		$shortcode  = $this->next_shortcode( $html, 0, 'caption' );

		while ( null !== $shortcode ) {
			if ( 1 === preg_match( $block_tag, $shortcode['inner'] ) ) {
				$candidates[] = $shortcode;
			}

			$shortcode = $this->next_shortcode( $html, $shortcode['index'] + strlen( $shortcode['content'] ), 'caption' );
		}

		$shortcode = $this->first_splittable( $html, $candidates );

		if ( null === $shortcode ) {
			return null;
		}

		$before      = substr( $html, 0, $shortcode['index'] );
		$after       = substr( $html, $shortcode['index'] + strlen( $shortcode['content'] ) );
		$html_before = $before;
		$html_after  = $after;

		if ( 1 === preg_match( '#<p\b[^>]*>\s*$#i', $before ) ) {
			$before = preg_replace( '#<p\b[^>]*>\s*$#i', '', $before ) ?? $before;
		} elseif ( preg_match_all( '#<p\b#i', $before ) > preg_match_all( '#</p\s*>#i', $before ) ) {
			$before .= '</p>';
		}

		if ( 1 === preg_match( '#^\s*</p\s*>#i', $after ) ) {
			$after = preg_replace( '#^\s*</p\s*>#i', '', $after ) ?? $after;
		} elseif ( 1 === preg_match( '#^(?:(?!<p\b).)*?</p\s*>#is', $after ) ) {
			$after = '<p>' . $after;
		}

		return [
			'before'      => $before,
			'shortcode'   => $shortcode,
			'after'       => $after,
			'html_before' => $html_before,
			'html_after'  => $html_after,
		];
	}

	/**
	 * Returns the first shortcode with no open element around it other than
	 * a paragraph. A shortcode in an attribute or in a comment does not count.
	 *
	 * A text mark before each shortcode shows where the shortcode is in the
	 * parsed HTML. One parse gives the open elements of all the shortcodes.
	 *
	 * @param string  $html       HTML.
	 * @param array[] $shortcodes Shortcode matches in their order (see `next_shortcode()`).
	 * @return array|null
	 */
	private function first_splittable( string $html, array $shortcodes ): ?array {
		if ( [] === $shortcodes ) {
			return null;
		}

		$marked = '';
		$offset = 0;

		foreach ( $shortcodes as $key => $shortcode ) {
			$marked .= substr( $html, $offset, $shortcode['index'] - $offset ) . '[caption-mark-' . $key . ']';
			$offset  = $shortcode['index'];
		}

		$body  = $this->load( $marked . substr( $html, $offset ) );
		$xpath = new DOMXPath( $body->ownerDocument );
		$texts = $xpath->query( './text()[contains(., "[caption-mark-")] | ./p/text()[contains(., "[caption-mark-")]', $body );

		foreach ( $texts as $text ) {
			$found = 1 === preg_match( '/\[caption-mark-(\d+)\]/', $text->textContent, $matches );

			if ( $found && isset( $shortcodes[ (int) $matches[1] ] ) ) {
				return $shortcodes[ (int) $matches[1] ];
			}
		}

		return null;
	}

	/**
	 * The raw handler: shortcodes on their own, then the HTML pieces between
	 * them through the DOM filters and the block transforms.
	 *
	 * @param string $html HTML.
	 * @return array[]
	 */
	private function raw( string $html ): array {
		$specs = [];

		foreach ( $this->shortcode_pieces( $html ) as $piece ) {
			if ( is_array( $piece ) ) {
				$specs[] = $piece;
				continue;
			}

			$body = $this->load( $piece );

			$this->convert_comments( $body );
			$this->filter( $body );
			$this->div_lines( $body );

			$body = $this->load( $this->normalise( $this->inner_html( $body ) ) );

			foreach ( $this->children( $body ) as $node ) {
				if ( $node instanceof DOMElement ) {
					$specs[] = $this->transform( $node );
				}
			}
		}

		return $specs;
	}

	/**
	 * Returns the block spec for a top-level element.
	 *
	 * @param DOMElement $node Element.
	 * @return array
	 */
	private function transform( DOMElement $node ): array {
		$tag  = $this->tag( $node );
		$spec = null;

		if ( 'wp-block' === $tag ) {
			$name = $node->getAttribute( 'data-block' );

			return Spec::block(
				$name,
				'core/more' === $name
					? [
						'customText' => $node->getAttribute( 'data-custom-text' ),
						'noTeaser'   => $node->hasAttribute( 'data-no-teaser' ),
					]
					: []
			);
		}

		$is_heading = 1 === preg_match( '/^h([1-6])$/', $tag, $matches );

		switch ( $tag ) {
			case 'ul':
			case 'ol':
				$spec = $this->list_spec( $node );
				break;
			case 'figure':
				if ( $this->first( $node, 'img' ) instanceof DOMElement ) {
					$spec = $this->image_spec( $node );
				}
				break;
			case 'blockquote':
				$spec = Spec::block( 'core/quote', [], $this->raw( $this->inner_html( $node ) ) );
				break;
			case 'table':
				$spec = $this->table_target->build( $this->table_data( $node ) );
				break;
			case 'hr':
				// The separator reads only block attributes from the element, so it keeps no class.
				return Spec::block( 'core/separator', [] );
			case 'p':
				if ( $this->is_embed( $node ) ) {
					$spec = Spec::block( 'core/embed', $this->embed_attributes( trim( $node->textContent ) ) );
				} elseif ( $this->is_video( $node ) ) {
					$spec = $this->video_spec( $this->first_element( $node ) );
				} elseif ( $this->is_lone_html( $node ) ) {
					// No block attribute holds the content of these elements.
					return Spec::block( 'core/html', [ 'content' => $this->outer_html( $this->first_element( $node ) ) ] );
				} else {
					$spec = Spec::block( 'core/paragraph', $this->text_attributes( $node ) );
				}
				break;
			default:
				if ( $is_heading ) {
					$spec = Spec::block( 'core/heading', $this->text_attributes( $node, [ 'level' => (int) $matches[1] ] ) );
				}
				break;
		}

		if ( null === $spec ) {
			return Spec::block( 'core/html', [ 'content' => $this->outer_html( $node ) ] );
		}

		if ( $node->hasAttribute( 'class' ) ) {
			$shape = 'core/embed' === $spec['name'] ? ( $spec['attributes']['className'] ?? '' ) : '';

			$spec['attributes']['className'] = trim( $shape . ' ' . $node->getAttribute( 'class' ) );
		}

		return $spec;
	}

	/**
	 * Returns a paragraph's or heading's attributes: content, anchor and
	 * text alignment.
	 *
	 * @param DOMElement $node       Element.
	 * @param array      $attributes Other attributes.
	 * @return array
	 */
	private function text_attributes( DOMElement $node, array $attributes = [] ): array {
		$content = $this->inner_html( $node );

		// Rich text drops white space and formats around no text; non-breaking spaces and line breaks stay.
		$blank_text = 1 === preg_match( '/^[ \t\n\r\f]*$/', wp_strip_all_tags( $content ) );
		$has_object = 1 === preg_match( self::OBJECT_PATTERN, $content );
		$empty      = $blank_text && ! $has_object;
		$attributes = array_merge(
			[
				'content' => $empty ? '' : $content,
				'anchor'  => $node->getAttribute( 'id' ),
			],
			$attributes
		);
		$text_align = $this->text_align( $node );

		if ( in_array( $text_align, [ 'left', 'center', 'right' ], true ) ) {
			$attributes['style'] = [ 'typography' => [ 'textAlign' => $text_align ] ];
		} elseif ( '' !== $text_align ) {
			$this->note( 'dropped inline style: text-align' );
		}

		return self::merge( $attributes, $this->style_attributes( $node->getAttribute( 'style' ), false ) );
	}

	/**
	 * Returns the List spec for a list element, with nested lists.
	 *
	 * @param DOMElement $element List element.
	 * @return array
	 */
	private function list_spec( DOMElement $element ): array {
		$type       = $element->getAttribute( 'type' );
		$attributes = array_filter(
			[
				'ordered'  => 'ol' === $this->tag( $element ),
				'anchor'   => $element->getAttribute( 'id' ),
				'start'    => $element->hasAttribute( 'start' ) && '' !== $element->getAttribute( 'start' ) ? (int) $element->getAttribute( 'start' ) : null,
				'reversed' => $element->hasAttribute( 'reversed' ) ? true : null,
				'type'     => self::LIST_STYLES[ $type ] ?? null,
			],
			fn( $value ) => null !== $value && '' !== $value
		);

			$items = [];

			foreach ( $this->children( $element ) as $item ) {
				if ( ! $item instanceof DOMElement ) {
					continue;
				}

				$children = array_values( array_filter( $this->children( $item ), fn( DOMNode $child ) => XML_TEXT_NODE !== $child->nodeType || '' !== trim( $child->textContent ) ) );
				$last     = end( $children );
				$styles   = $this->style_attributes( $item->getAttribute( 'style' ), false );

				// A list item has no text alignment attribute.
				$item_align = $this->text_align( $item );

				if ( '' !== $item_align ) {
					$this->note( 'dropped inline style: text-align' );
				}

				if ( ! $last instanceof DOMElement || ! in_array( $this->tag( $last ), [ 'ul', 'ol' ], true ) ) {
					$items[] = Spec::block( 'core/list-item', array_merge( [ 'content' => $this->inner_html( $item ) ], $styles ) );
					continue;
				}

				// The text before the nested list keeps its entities and the white space between elements.
				$content = '';

				foreach ( $this->children( $item ) as $child ) {
					if ( $child === $last ) {
						break;
					}

					$content .= $this->outer_html( $child );
				}

				$items[] = Spec::block( 'core/list-item', array_merge( [ 'content' => trim( $content ) ], $styles ), [ $this->list_spec( $last ) ] );
			}

			return Spec::block( 'core/list', $attributes, $items );
	}

	/**
	 * Returns the Image spec for a figure that holds an image.
	 *
	 * @param DOMElement $figure Figure element.
	 * @return array
	 */
	private function image_spec( DOMElement $figure ): array {
		$image   = $this->first( $figure, 'img' );
		$link    = $this->first( $figure, 'a' );
		$classes = $figure->getAttribute( 'class' ) . ' ' . $image->getAttribute( 'class' );

		$percent = $this->percent( $image->getAttribute( 'width' ) );
		$width   = $percent ?? $this->pixels( $image->getAttribute( 'width' ) );
		$height  = null === $percent ? $this->pixels( $image->getAttribute( 'height' ) ) : null;

		// The link attributes come from the first link that sits directly in a figure.
		$figure_link   = ( new DOMXPath( $figure->ownerDocument ) )->query( 'descendant-or-self::figure/a', $figure )->item( 0 );
		$figure_link   = $figure_link instanceof DOMElement ? $figure_link : null;
		$caption       = $this->first( $figure, 'figcaption' );
		$has_link_href = $link instanceof DOMElement && $link->hasAttribute( 'href' );
		$has_align     = 1 === preg_match( '/(?:^|\s)align(left|center|right)(?:$|\s)/', $classes, $align );
		$has_id        = 1 === preg_match( '/(?:^|\s)wp-image-(\d+)(?:$|\s)/', $classes, $id );

		$attributes = [
			'url'             => $image->getAttribute( 'src' ),
			'alt'             => $image->getAttribute( 'alt' ),
			'caption'         => $caption instanceof DOMElement ? $this->inner_html( $caption ) : null,
			'title'           => $image->getAttribute( 'title' ),
			'href'            => $figure_link?->getAttribute( 'href' ),
			'rel'             => $figure_link?->getAttribute( 'rel' ),
			'linkClass'       => $figure_link?->getAttribute( 'class' ),
			'linkTarget'      => $figure_link?->getAttribute( 'target' ),
			'align'           => $has_align ? $align[1] : ( ! $caption instanceof DOMElement && $this->is_centered( $image ) ? 'center' : null ),
			'id'              => $has_id ? (int) $id[1] : null,
			'linkDestination' => $has_link_href ? 'custom' : null,
			'anchor'          => $figure->getAttribute( 'id' ),
			'width'           => null !== $width ? $width : ( null !== $height ? 'auto' : null ),
			'height'          => null !== $width ? 'auto' : $height,
			'aspectRatio'     => null !== $width && null !== $height && (int) $height > 0 ? $this->ratio( (int) $width, (int) $height ) : null,
			'style'           => $figure->hasAttribute( self::NO_SPACE ) ? [ 'spacing' => [ 'margin' => [ 'bottom' => '0' ] ] ] : null,
		];

		return Spec::block( 'core/image', array_filter( $attributes, fn( $value ) => null !== $value && '' !== $value ) );
	}

	/**
	 * Whether an element's inline style centers it: a block with automatic
	 * side margins. The margins do nothing on an inline element.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function is_centered( DOMElement $node ): bool {
		$declarations = array_map( 'strtolower', $this->declarations( $node->getAttribute( 'style' ) ) );

		if ( ! in_array( $declarations['display'] ?? '', [ 'block', 'flex', 'grid', 'table' ], true ) || 'none' !== ( $declarations['float'] ?? 'none' ) ) {
			return false;
		}

		$sides = $this->box( $declarations['margin'] ?? '0' );

		return 'auto' === ( $declarations['margin-left'] ?? $sides['left'] ) && 'auto' === ( $declarations['margin-right'] ?? $sides['right'] );
	}

	/**
	 * Turns text written as one bare `<div>` per line into one paragraph,
	 * with a line break between the lines.
	 *
	 * A Custom HTML block for each `<div>` cannot be edited as text. Divi
	 * shows the lines one under the other with no space between them, as the
	 * line breaks do. The change applies only when every element of the HTML is a `<div>` without
	 * attributes that holds inline content, so no paragraph spacing appears
	 * between the lines and other blocks. Empty `<div>`s, which Divi shows
	 * with no height, are dropped. A `<div>` with an image or other media
	 * has height, so it stays.
	 *
	 * @param DOMElement $body Body element.
	 * @return void
	 */
	private function div_lines( DOMElement $body ): void {
		$lines = [];

		foreach ( $this->children( $body ) as $node ) {
			if ( XML_TEXT_NODE === $node->nodeType && $this->is_empty_node( $node ) ) {
				continue;
			}

			if ( ! $node instanceof DOMElement || ! $this->is_div_line( $node ) ) {
				return;
			}

			if ( ! $this->is_blank_div( $node ) ) {
				$lines[] = $node;
			}
		}

		if ( [] === $lines ) {
			return;
		}

		$paragraph = $body->ownerDocument->createElement( 'p' );

		foreach ( $lines as $index => $line ) {
			if ( $index > 0 ) {
				$paragraph->appendChild( $body->ownerDocument->createElement( 'br' ) );
			}

			while ( $line->firstChild ) {
				$paragraph->appendChild( $line->firstChild );
			}
		}

		while ( $body->firstChild ) {
			$body->removeChild( $body->firstChild );
		}

		$body->appendChild( $paragraph );
	}

	/**
	 * Whether an element is a `<div>` without attributes that holds only text
	 * and inline elements, or nothing.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function is_div_line( DOMElement $node ): bool {
		$node_tag = $this->tag( $node );

		if ( 'div' !== $node_tag || $node->attributes->length > 0 ) {
			return false;
		}

		foreach ( $node->getElementsByTagName( '*' ) as $descendant ) {
			if ( ! in_array( $this->tag( $descendant ), self::PHRASING, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Tells if a `<div>` has no text and no media element.
	 *
	 * @param DOMElement $node Div element.
	 * @return bool
	 */
	private function is_blank_div( DOMElement $node ): bool {
		if ( '' !== trim( $node->textContent ) ) {
			return false;
		}

		foreach ( self::MEDIA_ELEMENTS as $media ) {
			if ( $node->getElementsByTagName( $media )->length > 0 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Applies the raw handler's DOM filters to every node, children first:
	 * merges split lists, wraps images on their own in a figure and puts
	 * the text of a quote in paragraphs.
	 *
	 * @param DOMNode $node Node.
	 * @return void
	 */
	private function filter( DOMNode $node ): void {
		foreach ( $this->children( $node ) as $child ) {
			$this->filter( $child );

			if ( ! $child instanceof DOMElement || null === $child->parentNode ) {
				continue;
			}

			switch ( $this->tag( $child ) ) {
				case 'ul':
				case 'ol':
					$this->reduce_list( $child );
					break;
				case 'img':
					$this->drop_unknown_sizes( $child );
					$this->wrap_image( $child );
					break;
				case 'blockquote':
					$this->replace_children( $child, $this->normalise( $this->inner_html( $child ) ) );
					break;
				default:
					break;
			}
		}
	}

	/**
	 * Removes the width and height of an image when the value is the text
	 * `undefined`, `null` or `NaN`, which an editor writes for an image of
	 * unknown size.
	 *
	 * @param DOMElement $image Image element.
	 * @return void
	 */
	private function drop_unknown_sizes( DOMElement $image ): void {
		foreach ( [ 'width', 'height' ] as $name ) {
			if ( 1 === preg_match( '/^\s*(undefined|null|nan)\s*$/i', $image->getAttribute( $name ) ) ) {
				$image->removeAttribute( $name );
			}
		}
	}

	/**
	 * Merges a one-item list into the list before it, and moves a list that
	 * sits directly in another list into the previous item.
	 *
	 * @param DOMElement $element List element.
	 * @return void
	 */
	private function reduce_list( DOMElement $element ): void {
		$previous     = $this->previous_element( $element );
		$tag          = $this->tag( $element );
		$previous_tag = $previous instanceof DOMElement ? $this->tag( $previous ) : '';
		$item_count   = $this->element_count( $element );

		if ( $previous_tag === $tag && 1 === $item_count ) {
			while ( $element->firstChild ) {
				$previous->appendChild( $element->firstChild );
			}

			$element->parentNode->removeChild( $element );

			return;
		}

		$parent = $element->parentNode;

		$is_lone_item = $parent instanceof DOMElement && 'li' === $this->tag( $parent ) && 1 === $this->element_count( $parent );
		$item_text    = $is_lone_item ? trim( $this->shallow_text( $parent ) ) : '';

		if ( $is_lone_item && '' === $item_text ) {
			$previous_item = $this->previous_element( $parent );

			if ( $previous_item instanceof DOMElement ) {
				$previous_item->appendChild( $element );
				$parent->parentNode->removeChild( $parent );
			}
		}

		$parent = $element->parentNode;

		if ( $parent instanceof DOMElement && in_array( $this->tag( $parent ), [ 'ul', 'ol' ], true ) ) {
			$previous_item = $this->previous_element( $element );

			if ( $previous_item instanceof DOMElement ) {
				$previous_item->appendChild( $element );
			} else {
				while ( $element->firstChild ) {
					$parent->insertBefore( $element->firstChild, $element );
				}

				$parent->removeChild( $element );
			}
		}
	}

	/**
	 * Wraps an image in a figure when it stands alone in its paragraph or
	 * div, or is aligned. A link around only the image goes into the figure.
	 * An image that is already in a figure or in a heading stays there, so
	 * the heading shows it inline with no figure margin. An image in a
	 * paragraph or div inside another div stays there too: the outer div
	 * becomes a Custom HTML block, where the paragraph sets the space around
	 * the image.
	 *
	 * An image alone in a top-level div has no space below it, and the
	 * emptied div goes.
	 *
	 * @param DOMElement $image Image element.
	 * @return void
	 */
	private function wrap_image( DOMElement $image ): void {
		$picture = $image->parentNode instanceof DOMElement && 'picture' === $this->tag( $image->parentNode ) ? $image->parentNode : null;
		$holder  = null !== $picture ? $this->closest( $picture, [ 'p', 'div' ] ) : null;

		// An Image block has no place for the sources of a `<picture>`.
		if ( $holder instanceof DOMElement && '' === $this->js_trim( $holder->textContent ) ) {
			$picture->parentNode->replaceChild( $image, $picture );
		}

		$node   = $image;
		$parent = $image->parentNode;

		$parent_tag = $parent instanceof DOMElement ? $this->tag( $parent ) : '';

		if ( 'a' === $parent_tag && 1 === $parent->childNodes->length ) {
			$node = $parent;
		}

		$container = $node->parentNode;

		$container_tag = $container instanceof DOMElement ? $this->tag( $container ) : '';

		if ( 'figure' === $container_tag ) {
			return;
		}

		if ( $this->closest( $node, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ] ) instanceof DOMElement ) {
			return;
		}

		// The image is the fallback of the element.
		if ( $this->closest( $node, [ 'audio', 'canvas', 'object', 'video' ] ) instanceof DOMElement ) {
			return;
		}

		$wrapper = $this->closest( $node, [ 'p', 'div' ] );

		if ( $wrapper instanceof DOMElement ) {
			if ( null !== $wrapper->parentNode && $this->closest( $wrapper->parentNode, [ 'div' ] ) instanceof DOMElement ) {
				return;
			}

			$aligned = 1 === preg_match( '/(?:^|\s)align(left|right|center)(?:$|\s)/', $image->getAttribute( 'class' ) );

			$wrapper_text = $this->js_trim( $wrapper->textContent );

			if ( $aligned || '' === $wrapper_text ) {
				$figure = $this->wrap_in_figure( $node, $wrapper );

				if ( '' === $wrapper_text && 'div' === $this->tag( $wrapper ) && 'body' === $this->tag( $wrapper->parentNode ) ) {
					$figure->setAttribute( self::NO_SPACE, '' );
				}

				$this->drop_emptied_wrapper( $wrapper );
			}

			return;
		}

		if ( 'picture' !== $container_tag ) {
			$this->wrap_in_figure( $node, $node );
		}
	}

	/**
	 * Removes a paragraph or a top-level div that has no element and no text
	 * left after its images moved into figures, so it gives no empty block.
	 * A div with a class or an ID stays, and so does one whose style takes
	 * space or clears floats, or one with a non-breaking space, which has the
	 * height of a line.
	 *
	 * @param DOMElement $wrapper Paragraph or div that held the image.
	 * @return void
	 */
	private function drop_emptied_wrapper( DOMElement $wrapper ): void {
		if ( null === $wrapper->parentNode || null !== $this->first_element( $wrapper ) ) {
			return;
		}

		$is_empty = 'p' === $this->tag( $wrapper )
			? '' === $this->js_trim( $wrapper->textContent )
			: '' === trim( $wrapper->textContent )
				&& ! $wrapper->hasAttribute( 'class' )
				&& ! $wrapper->hasAttribute( 'id' )
				&& 1 !== preg_match( '/(?:^|;)\s*(?:clear\s*:|(?:margin|padding|border|height|min-height)[a-z-]*\s*:[^;]*[1-9])/i', $wrapper->getAttribute( 'style' ) );

		if ( $is_empty ) {
			$wrapper->parentNode->removeChild( $wrapper );
		}
	}

	/**
	 * Moves a node into a new figure placed before another node.
	 *
	 * @param DOMNode $node   Node to wrap.
	 * @param DOMNode $before Node to place the figure before.
	 * @return DOMElement The figure.
	 */
	private function wrap_in_figure( DOMNode $node, DOMNode $before ): DOMElement {
		$figure = $node->ownerDocument->createElement( 'figure' );

		$before->parentNode->insertBefore( $figure, $before );
		$figure->appendChild( $node );

		return $figure;
	}

	/**
	 * Puts loose text and inline elements into paragraphs, turns two line
	 * breaks into a paragraph break, and drops the comments that
	 * `convert_comments()` left.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function normalise( string $html ): string {
		$source = $this->load( $html );
		$doc    = $this->load( '' );
		$target = $doc;

		while ( $source->firstChild ) {
			$node = $source->firstChild;
			$last = $target->lastChild;

			if ( XML_TEXT_NODE === $node->nodeType ) {
				if ( $this->is_empty_node( $node ) && ! $this->is_space( $node, $last ) ) {
					$source->removeChild( $node );
					continue;
				}

				$this->paragraph_for( $target )->appendChild( $target->ownerDocument->importNode( $node, true ) );
				$source->removeChild( $node );
				continue;
			}

			if ( ! $node instanceof DOMElement ) {
				$source->removeChild( $node );
				continue;
			}

			$tag = $this->tag( $node );

			if ( 'br' === $tag ) {
				$next = $node->nextSibling;

				$next_tag = $next instanceof DOMElement ? $this->tag( $next ) : '';

				if ( 'br' === $next_tag ) {
					$target->appendChild( $target->ownerDocument->createElement( 'p' ) );
					$source->removeChild( $next );
				}

				$last = $target->lastChild;

				$last_tag = $last instanceof DOMElement ? $this->tag( $last ) : '';

				if ( 'p' === $last_tag && $last->hasChildNodes() ) {
					$last->appendChild( $target->ownerDocument->importNode( $node, true ) );
				}

				$source->removeChild( $node );
				continue;
			}

			if ( 'p' !== $tag && in_array( $tag, self::PHRASING, true ) ) {
				$this->paragraph_for( $target )->appendChild( $target->ownerDocument->importNode( $node, true ) );
			} else {
				$target->appendChild( $target->ownerDocument->importNode( $node, true ) );
			}

			$source->removeChild( $node );
		}

		return $this->inner_html( $target );
	}

	/**
	 * Whether a text node with only white space is between inline content, so
	 * it shows a space.
	 *
	 * @param DOMNode      $node Text node.
	 * @param DOMNode|null $last Last element before it in the result, or null.
	 * @return bool
	 */
	private function is_space( DOMNode $node, ?DOMNode $last ): bool {
		$next = $node->nextSibling;

		if ( ! $last instanceof DOMElement || 'p' !== $this->tag( $last ) || ! $next instanceof DOMElement ) {
			return false;
		}

		$next_tag = $this->tag( $next );
		$end      = $last->lastChild;
		$is_break = $end instanceof DOMElement && 'br' === $this->tag( $end );

		return $end instanceof DOMNode && ! $is_break && 'br' !== $next_tag && in_array( $next_tag, self::PHRASING, true );
	}

	/**
	 * Returns the last paragraph of a container, adding one when the last
	 * child is not a paragraph.
	 *
	 * @param DOMElement $container Container.
	 * @return DOMElement
	 */
	private function paragraph_for( DOMElement $container ): DOMElement {
		$last = $container->lastChild;

		$last_tag = $last instanceof DOMElement ? $this->tag( $last ) : '';

		if ( 'p' === $last_tag ) {
			return $last;
		}

		return $container->appendChild( $container->ownerDocument->createElement( 'p' ) );
	}

	/**
	 * Returns the blocks for a paragraph that holds only a shortcode the
	 * converter replaces: Divi's `[button]`, or a shortcode the map replaces
	 * or drops. Returns null for any other paragraph.
	 *
	 * @param DOMElement $paragraph Paragraph.
	 * @return array[]|null Block specs, empty to drop the paragraph, or null.
	 */
	private function standalone_shortcode( DOMElement $paragraph ): ?array {
		$html  = trim( str_replace( [ '&nbsp;', "\u{00a0}" ], ' ', $this->inner_html( $paragraph ) ) );
		$match = '' !== $html ? $this->next_shortcode( $html, 0, '*' ) : null;

		$html_length = strlen( $html );

		$match_length = null !== $match ? strlen( $match['content'] ) : 0;

		if ( null === $match || 0 !== $match['index'] || $match_length !== $html_length ) {
			return null;
		}

		$tag = $match['tag'];

		if ( 'button' === $tag ) {
			return [ $this->button_spec( $match, $this->text_align( $paragraph ) ) ];
		}

		return $this->shortcode_specs( $tag, $match['attrs'] );
	}

	/**
	 * Returns what the map does with a shortcode: `skip`, markup to put in
	 * its place, or null to keep it.
	 *
	 * A map entry is `"skip"`, `{ "markup": "…" }`, or a list of those with
	 * an `attrs` object that the shortcode's attributes must match.
	 *
	 * @param string $tag   Shortcode tag.
	 * @param array  $attrs Shortcode attributes.
	 * @return string|null
	 */
	private function shortcode_action( string $tag, array $attrs ): ?string {
		$entries = $this->shortcodes[ $tag ] ?? null;

		if ( null === $entries ) {
			return null;
		}

		$entries = is_array( $entries ) && array_is_list( $entries ) ? $entries : [ $entries ];

		foreach ( $entries as $entry ) {
			if ( 'skip' === $entry ) {
				return 'skip';
			}

			if ( ! is_array( $entry ) || array_diff_assoc( (array) ( $entry['attrs'] ?? [] ), $attrs ) ) {
				continue;
			}

			if ( ! empty( $entry['skip'] ) ) {
				return 'skip';
			}

			if ( is_string( $entry['markup'] ?? null ) ) {
				return $entry['markup'];
			}
		}

		return null;
	}

	/**
	 * Returns the Buttons spec for Divi's `[button]` shortcode, justified as
	 * the paragraph that held it.
	 *
	 * @param array  $shortcode  Shortcode match (see `next_shortcode()`).
	 * @param string $text_align The paragraph's text alignment.
	 * @return array
	 */
	private function button_spec( array $shortcode, string $text_align ): array {
		$attrs   = $shortcode['attrs'];
		$new_tab = 'yes' === ( $attrs['newwindow'] ?? 'no' );
		$button  = [
			'text'       => trim( Html::strip_comments( $shortcode['inner'] ) ),
			'url'        => esc_url_raw( (string) ( $attrs['link'] ?? '#' ) ),
			'linkTarget' => $new_tab ? '_blank' : null,
			'rel'        => $new_tab ? 'noreferrer noopener' : null,
			'anchor'     => $attrs['id'] ?? null,
			'className'  => $this->button_classes( $attrs ),
		];

		$justify = in_array( $text_align, [ 'left', 'center', 'right' ], true ) ? $text_align : null;

		return Spec::block(
			'core/buttons',
			null !== $justify ? [
				'layout' => [
					'type'           => 'flex',
					'justifyContent' => $justify,
				],
			] : [],
			[ Spec::block( 'core/button', $button ) ]
		);
	}

	/**
	 * Returns the classes Divi gives a `[button]`: its type, its color, and
	 * the shortcode's own class, so the theme can style them.
	 *
	 * @param array $attrs Shortcode attributes.
	 * @return string
	 */
	private function button_classes( array $attrs ): string {
		$type  = (string) ( $attrs['type'] ?? 'small' );
		$color = (string) ( $attrs['color'] ?? 'blue' );
		$extra = trim( (string) ( $attrs['class'] ?? '' ) );

		$classes = 'icon' === $type
			? [ 'icon-button', ( $attrs['icon'] ?? 'download' ) . '-icon' ]
			: [ $type . '-button', $type . $color ];

		return trim( implode( ' ', $classes ) . ' ' . $extra );
	}

	/**
	 * Turns Divi's `[button]` shortcodes inside text into links styled as
	 * buttons, since the shortcode stops working without Divi. A shortcode
	 * inside a tag, such as in an attribute value, stays as it is.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function inline_buttons( string $html ): string {
		if ( ! str_contains( $html, '[button' ) ) {
			return $html;
		}

		$masked = $this->mask_tags( $html );

		$buttons = preg_replace_callback(
			$this->shortcode_pattern( 'button' ),
			function ( array $matches ) {
				if ( '[' === $matches[1] && ']' === ( $matches[7] ?? '' ) ) {
					return $matches[0];
				}

				$attrs  = shortcode_parse_atts( $matches[3] );
				$attrs  = is_array( $attrs ) ? $attrs : [];
				$target = 'yes' === ( $attrs['newwindow'] ?? 'no' ) ? ' target="_blank" rel="noreferrer noopener"' : '';

				return $matches[1] . '<a class="wp-element-button" href="' . esc_url( $attrs['link'] ?? '#' ) . '"' . $target . '>' . ( $matches[5] ?? '' ) . '</a>' . ( $matches[7] ?? '' );
			},
			$masked
		);

		return null === $buttons ? $html : str_replace( [ "\x01", "\x02" ], [ '[', ']' ], $buttons );
	}

	/**
	 * Hides the brackets inside tags and comments from the shortcode pattern,
	 * so a shortcode in an attribute value stays text. The result has the
	 * length of the input, so match offsets apply to both.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function mask_tags( string $html ): string {
		// Attribute values can hold `<` and `>`.
		return preg_replace_callback(
			'/<(?:!--.*?--|\/?[a-z](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>/is',
			fn( array $tag ) => str_replace( [ '[', ']' ], [ "\x01", "\x02" ], $tag[0] ),
			$html
		) ?? $html;
	}

	/**
	 * Returns block attributes for an element's inline styles: colors, font
	 * sizes and font families that match the theme's presets become their
	 * preset attributes (`textColor`, `fontSize`, …), other values go to the
	 * style attribute. Properties without a block attribute are left out.
	 *
	 * @param string $styles     Inline styles.
	 * @param bool   $text_align Whether to read the text alignment too.
	 * @return array
	 */
	private function style_attributes( string $styles, bool $text_align ): array {
		$attributes = [];

		foreach ( $this->declarations( $styles ) as $property => $value ) {
			switch ( $property ) {
				case 'text-align':
					if ( $text_align && in_array( $value, [ 'left', 'center', 'right' ], true ) ) {
						$attributes['style']['typography']['textAlign'] = $value;
					}
					break;
				case 'color':
					$attributes = self::merge( $attributes, $this->preset( 'color', $value, 'textColor', [ 'color', 'text' ] ) );
					break;
				case 'background-color':
					$attributes = self::merge( $attributes, $this->preset( 'color', $value, 'backgroundColor', [ 'color', 'background' ] ) );
					break;
				case 'font-size':
					$attributes = self::merge( $attributes, $this->preset( 'font-size', $value, 'fontSize', [ 'typography', 'fontSize' ] ) );
					break;
				case 'font-family':
					$attributes = self::merge( $attributes, $this->preset( 'font-family', $value, 'fontFamily', [ 'typography', 'fontFamily' ] ) );
					break;
				case 'line-height':
					$attributes['style']['typography']['lineHeight'] = (string) preg_replace( '/^(\d*\.?\d+)em$/', '$1', $value );
					break;
				case 'margin':
				case 'padding':
					$attributes['style']['spacing'][ $property ] = $this->box( $value );
					break;
				default:
					$is_side = 1 === preg_match( '/^(margin|padding)-(top|right|bottom|left)$/', $property, $side );

					if ( isset( self::TYPOGRAPHY[ $property ] ) ) {
						$attributes['style']['typography'][ self::TYPOGRAPHY[ $property ] ] = $value;
					} elseif ( $is_side ) {
						$attributes['style']['spacing'][ $side[1] ][ $side[2] ] = $value;
					} else {
						$this->note( 'dropped inline style: ' . $property );
					}
			}
		}

		return $attributes;
	}

	/**
	 * Returns the attributes for a color, font size or font family: the
	 * preset attribute when the value matches a theme preset, otherwise the
	 * value in the style attribute.
	 *
	 * @param string   $kind      Preset kind: `color`, `font-size` or `font-family`.
	 * @param string   $value     CSS value.
	 * @param string   $attribute Preset attribute, such as `textColor`.
	 * @param string[] $path      Path in the style attribute, such as `[ 'color', 'text' ]`.
	 * @return array
	 */
	private function preset( string $kind, string $value, string $attribute, array $path ): array {
		$reference = $value;

		if ( $this->presets instanceof Presets ) {
			$reference = match ( $kind ) {
				'color'     => $this->presets->color( $value ),
				'font-size' => $this->presets->font_size( $value ),
				default     => $this->presets->font_family( trim( (string) strtok( $value, ',' ), " \"'" ) ),
			};

			if ( 'font-family' === $kind && ! str_starts_with( $reference, 'var:' ) ) {
				$reference = $value;
			}
		}

		if ( '' === $reference ) {
			return [];
		}

		$prefix = 'var:preset|' . $kind . '|';

		if ( str_starts_with( $reference, $prefix ) ) {
			return [ $attribute => substr( $reference, strlen( $prefix ) ) ];
		}

		return [ 'style' => [ $path[0] => [ $path[1] => $reference ] ] ];
	}

	/**
	 * Returns the sides of a `margin` or `padding` shorthand.
	 *
	 * @param string $value CSS value: one to four lengths.
	 * @return array<string, string>
	 */
	private function box( string $value ): array {
		$parts = preg_split( '/\s+/', trim( $value ) );
		$top   = $parts[0];
		$right = $parts[1] ?? $top;

		return [
			'top'    => $top,
			'right'  => $right,
			'bottom' => $parts[2] ?? $top,
			'left'   => $parts[3] ?? $right,
		];
	}

	/**
	 * Returns an inline style's declarations, without `!important`.
	 *
	 * @param string $styles Inline styles.
	 * @return array<string, string> Values keyed by lowercase property.
	 */
	private function declarations( string $styles ): array {
		$declarations = [];

		foreach ( explode( ';', $styles ) as $declaration ) {
			$separator = strpos( $declaration, ':' );

			if ( false === $separator ) {
				continue;
			}

			$property = strtolower( trim( substr( $declaration, 0, $separator ) ) );
			$value    = trim( (string) preg_replace( '/\s*!important\s*$/i', '', substr( $declaration, $separator + 1 ) ) );

			if ( '' !== $property && '' !== $value ) {
				$declarations[ $property ] = $value;
			}
		}

		return $declarations;
	}

	/**
	 * Turns `<span>`s that only set a text or background color into the
	 * text color format: `<mark class="has-inline-color">`, with the
	 * palette color's class when the color is in the palette.
	 *
	 * @param DOMElement $body Document body.
	 * @return void
	 */
	private function color_spans( DOMElement $body ): void {
		foreach ( iterator_to_array( $body->getElementsByTagName( 'span' ) ) as $span ) {
			$declarations = $this->declarations( $span->getAttribute( 'style' ) );

			$other_properties = array_diff( array_keys( $declarations ), [ 'color', 'background-color' ] );

			if ( [] === $declarations || [] !== $other_properties || $span->hasAttribute( 'class' ) || $span->hasAttribute( 'id' ) ) {
				continue;
			}

			$classes = [ 'has-inline-color' ];
			$styles  = [ 'background-color:' . ( $declarations['background-color'] ?? 'rgba(0, 0, 0, 0)' ) ];

			if ( isset( $declarations['color'] ) ) {
				$color = $this->presets instanceof Presets ? $this->presets->color( $declarations['color'] ) : $declarations['color'];

				if ( str_starts_with( $color, 'var:preset|color|' ) ) {
					$classes[] = 'has-' . _wp_to_kebab_case( substr( $color, strlen( 'var:preset|color|' ) ) ) . '-color';
				} else {
					$styles[] = 'color:' . $declarations['color'];
				}
			} else {
				// Browsers give `<mark>` black text.
				$styles[] = 'color:inherit';
			}

			$mark = $span->ownerDocument->createElement( 'mark' );
			$mark->setAttribute( 'style', implode( ';', $styles ) );
			$mark->setAttribute( 'class', implode( ' ', $classes ) );

			while ( $span->firstChild ) {
				$mark->appendChild( $span->firstChild );
			}

			$span->parentNode->replaceChild( $mark, $span );
		}
	}

	/**
	 * Merges attributes; nested arrays merge, other values replace.
	 *
	 * @param array $target Base attributes.
	 * @param array $source Attributes to merge in.
	 * @return array
	 */
	private static function merge( array $target, array $source ): array {
		foreach ( $source as $key => $value ) {
			$target[ $key ] = is_array( $value ) && is_array( $target[ $key ] ?? null ) ? self::merge( $target[ $key ], $value ) : $value;
		}

		return $target;
	}

	/**
	 * Splits HTML at shortcodes that stand on their own line, or that wrap
	 * HTML, which become blocks, as the raw handler of WordPress 7.1 does.
	 * From WordPress 7.2, `line_shortcode_pieces()` splits the HTML.
	 *
	 * It picks the first shortcode block whose tag appears in the HTML, and
	 * converts the shortcodes with that tag; the HTML around each one goes
	 * through the same steps.
	 *
	 * A `[caption]` inside a table or a list stays in the HTML, in every
	 * WordPress version, so the table or the list stays whole.
	 *
	 * @param string   $html     HTML.
	 * @param int      $index    Offset to search from.
	 * @param string[] $excluded Shortcode tags to leave to the next block.
	 * @return array<string|array> HTML pieces and block specs.
	 */
	private function shortcode_pieces( string $html, int $index = 0, array $excluded = [] ): array {
		$tag = $this->shortcode_tag( $html, $excluded );

		if ( null === $tag ) {
			return [ $html ];
		}

		$match = $this->next_shortcode( $html, $index, $tag );

		if ( null === $match ) {
			return [ $html ];
		}

		$end = $match['index'] + strlen( $match['content'] );

		if ( 'caption' === $match['tag'] && $this->in_table_or_list( $html, $match['index'] ) ) {
			// After the last caption, the search goes on with the other shortcode blocks.
			$is_last = '*' !== $tag && null === $this->next_shortcode( $html, $end, $tag );

			return $is_last ? $this->shortcode_pieces( $html, 0, [ ...$excluded, $tag ] ) : $this->shortcode_pieces( $html, $end, $excluded );
		}

		if ( $this->shortcode_lines() ) {
			return $this->line_shortcode_pieces( $html, $index, $excluded, $tag, $match );
		}

		$before = substr( $html, 0, $match['index'] );
		$after  = substr( $html, $end );

		$before_line = '/(\n|<p>|<br\s*\/?>)\s*$/';
		$after_line  = '/^\s*(\n|<\/p>|<br\s*\/?>)/';
		$own_line    = 1 === preg_match( $before_line, $before ) && 1 === preg_match( $after_line, $after );

		if ( ! str_contains( $match['inner'], '<' ) && ! $own_line ) {
			return $this->shortcode_pieces( $html, $end );
		}

		if ( 'gallery' === $tag && ! isset( $match['attrs']['ids'] ) ) {
			return $this->shortcode_pieces( $html, $index, [ ...$excluded, $tag ] );
		}

		return [
			...$this->shortcode_pieces( preg_replace( $before_line, '', $before ) ?? $before ),
			...$this->caption_specs( $tag, $match, $this->shortcode_spec( $tag, $match ), $before, $after ),
			...$this->shortcode_pieces( $this->end_split_div( $before, preg_replace( $after_line, '', $after ) ?? $after ) ),
		];
	}

	/**
	 * Keeps the end of a `<div>` that a shortcode splits. The blocks after
	 * the shortcode have no `<div>` around them, so the last paragraph of the
	 * `<div>` gets no bottom padding, as in the `<div>`. A padding in the
	 * paragraph's own style stays.
	 *
	 * @param string $before HTML before the shortcode.
	 * @param string $after  HTML after the shortcode.
	 * @return string The HTML after the shortcode.
	 */
	private function end_split_div( string $before, string $after ): string {
		if ( preg_match_all( '#<div\b#i', $before ) <= preg_match_all( '#</div\s*>#i', $before ) ) {
			return $after;
		}

		preg_match_all( '#<(/?)div\b[^>]*>#i', $after, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		$depth = 0;
		$end   = null;

		foreach ( $tags as $tag ) {
			$depth += '/' === $tag[1][0] ? -1 : 1;

			if ( $depth < 0 ) {
				$end = $tag[0][1];
				break;
			}
		}

		$inside = null === $end ? '' : substr( $after, 0, $end );

		if ( 1 !== preg_match( '#</p\s*>\s*$#iD', $inside ) || 0 === preg_match_all( '#<p\b[^>]*>#i', $inside, $openings, PREG_OFFSET_CAPTURE ) ) {
			return $after;
		}

		[ $opening, $offset ] = end( $openings[0] );

		$paragraph = $this->first( $this->load( $opening . '</p>' ), 'p' );

		if ( ! $paragraph instanceof DOMElement ) {
			return $after;
		}

		$paragraph->setAttribute( 'style', rtrim( 'padding-bottom:0;' . $paragraph->getAttribute( 'style' ), '; ' ) );

		return substr( $after, 0, $offset )
			. substr( $this->outer_html( $paragraph ), 0, -strlen( '</p>' ) )
			. substr( $after, $offset + strlen( $opening ) );
	}

	/**
	 * Whether an offset in HTML is inside a table or a list. A text mark at
	 * the offset shows where it is in the parsed HTML.
	 *
	 * @param string $html   HTML.
	 * @param int    $offset Offset of a shortcode.
	 * @return bool
	 */
	private function in_table_or_list( string $html, int $offset ): bool {
		$before = substr( $html, 0, $offset );

		if ( 1 !== preg_match( '/<(?:table|ul|ol)\b/i', $before ) ) {
			return false;
		}

		$body  = $this->load( $before . '[caption-mark]' . substr( $html, $offset ) );
		$xpath = new DOMXPath( $body->ownerDocument );
		$texts = $xpath->query( './/text()[contains(., "[caption-mark]")][ancestor::table or ancestor::ul or ancestor::ol]', $body );

		return $texts->length > 0;
	}

	/**
	 * Splits HTML at a shortcode as the raw handler of WordPress 7.2 does.
	 *
	 * The start and the end of the HTML also count as line boundaries. A
	 * shortcode on its own line becomes a block. A shortcode at only the
	 * start or the end of a line becomes a block only when the block is
	 * aligned left, center or right. A shortcode in the middle of a line
	 * stays in the text, also when it wraps HTML.
	 *
	 * @param string   $html      HTML.
	 * @param int      $index     Offset that the search started from.
	 * @param string[] $excluded  Shortcode tags to leave to the next block.
	 * @param string   $tag       Shortcode tag, or `*` for the Shortcode block.
	 * @param array    $shortcode Shortcode match (see `next_shortcode()`).
	 * @return array<string|array> HTML pieces and block specs.
	 */
	private function line_shortcode_pieces( string $html, int $index, array $excluded, string $tag, array $shortcode ): array {
		$end    = $shortcode['index'] + strlen( $shortcode['content'] );
		$before = substr( $html, 0, $shortcode['index'] );
		$after  = substr( $html, $end );

		$before_line = '/(^|\n|<p>|<br\s*\/?>)\s*$/D';
		$after_line  = '/^\s*($|\n|<\/p>|<br\s*\/?>)/D';
		$line_start  = 1 === preg_match( $before_line, $before, $start, PREG_OFFSET_CAPTURE );
		$line_end    = 1 === preg_match( $after_line, $after );

		if ( ! $line_start && ! $line_end ) {
			return $this->shortcode_pieces( $html, $end );
		}

		if ( 'gallery' === $tag && ! isset( $shortcode['attrs']['ids'] ) ) {
			return $this->shortcode_pieces( $html, $index, [ ...$excluded, $tag ] );
		}

		$spec  = $this->shortcode_spec( $tag, $shortcode );
		$specs = $this->caption_specs( $tag, $shortcode, $spec, $before, $after );

		if ( $line_start && $line_end ) {
			return [
				...$this->shortcode_pieces( preg_replace( $before_line, '', $before ) ?? $before ),
				...$specs,
				...$this->shortcode_pieces( $this->end_split_div( $before, preg_replace( $after_line, '', $after ) ?? $after ) ),
			];
		}

		if ( ! in_array( $spec['attributes']['align'] ?? null, [ 'left', 'center', 'right' ], true ) ) {
			return $this->shortcode_pieces( $html, $end );
		}

		if ( $line_start ) {
			// The text after the shortcode keeps the line start, such as `<p>`.
			$line_offset = $start[0][1];

			return [
				...$this->shortcode_pieces( substr( $before, 0, $line_offset ) ),
				...$specs,
				...$this->shortcode_pieces( substr( $before, $line_offset ) . $this->end_split_div( $before, $after ) ),
			];
		}

		return [
			...$this->shortcode_pieces( $before ),
			...$specs,
			...$this->shortcode_pieces( $this->end_split_div( $before, preg_replace( $after_line, '', $after ) ?? $after ) ),
		];
	}

	/**
	 * Whether shortcodes split as the raw handler of WordPress 7.2 splits
	 * them (see `line_shortcode_pieces()`). A pre-release of 7.2 counts as
	 * 7.2.
	 *
	 * @return bool
	 */
	private function shortcode_lines(): bool {
		$version = (string) preg_replace( '/-.*$/', '', $this->wp_version ?? wp_get_wp_version() );

		return version_compare( $version, self::SHORTCODE_LINES_VERSION, '>=' );
	}

	/**
	 * Returns the tag of the first shortcode block that appears in the HTML:
	 * a shortcode with its own block, or any shortcode for the Shortcode
	 * block.
	 *
	 * @param string   $html     HTML.
	 * @param string[] $excluded Tags to skip.
	 * @return string|null Shortcode tag, `*` for any shortcode, or null.
	 */
	private function shortcode_tag( string $html, array $excluded ): ?string {
		$registry = WP_Block_Type_Registry::get_instance();
		$html     = $this->mask_tags( $html );

		foreach ( self::SHORTCODE_BLOCKS as $tag => $block ) {
			if ( in_array( $tag, $excluded, true ) || ! $registry->is_registered( $block ) ) {
				continue;
			}

			$found = 1 === preg_match( $this->shortcode_pattern( $tag ), $html );

			if ( $found ) {
				return $tag;
			}
		}

		$found = 1 === preg_match( $this->shortcode_pattern( '*' ), $html );

		return $found ? '*' : null;
	}

	/**
	 * Whether an element holds a shortcode that has its own block, such as
	 * `[caption]`.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function has_block_shortcode( DOMElement $node ): bool {
		$html = $this->inner_html( $node );
		$tag  = str_contains( $html, '[' ) ? $this->shortcode_tag( $html, [] ) : null;

		return null !== $tag && '*' !== $tag;
	}

	/**
	 * Returns the block spec for a shortcode.
	 *
	 * @param string $tag       Shortcode tag, or `*` for the Shortcode block.
	 * @param array  $shortcode Shortcode match (see `next_shortcode()`).
	 * @return array
	 */
	private function shortcode_spec( string $tag, array $shortcode ): array {
		// A block delimiter in the shortcode would end the block early, so its comments go.
		$shortcode['content'] = Html::strip_comments( $shortcode['content'] );
		$shortcode['inner']   = Html::strip_comments( $shortcode['inner'] );

		$attrs = $shortcode['attrs'];

		switch ( $tag ) {
			case 'caption':
				$spec = Spec::block( 'core/image', $this->caption_attributes( $shortcode['inner'], $attrs ) );
				break;
			case 'gallery':
				$spec = $this->gallery_spec( $attrs );
				break;
			case 'audio':
				$spec = Spec::block(
					'core/audio',
					[
						'src'      => $attrs['src'] ?? $attrs['mp3'] ?? $attrs['m4a'] ?? $attrs['ogg'] ?? $attrs['wav'] ?? $attrs['wma'] ?? null,
						'loop'     => self::flag( $attrs, 'loop' ),
						'autoplay' => self::flag( $attrs, 'autoplay' ),
						'preload'  => $attrs['preload'] ?? null,
					]
				);
				break;
			case 'video':
				$spec = Spec::block(
					'core/video',
					[
						'src'      => $attrs['src'] ?? $attrs['mp4'] ?? $attrs['m4v'] ?? $attrs['webm'] ?? $attrs['ogv'] ?? $attrs['flv'] ?? null,
						'poster'   => $attrs['poster'] ?? null,
						'loop'     => self::flag( $attrs, 'loop' ),
						'autoplay' => self::flag( $attrs, 'autoplay' ),
						'preload'  => $attrs['preload'] ?? null,
					]
				);
				break;
			case 'embed':
				// The shortcode's content is HTML, and the block's URL attribute is plain text.
				$url  = html_entity_decode( trim( $shortcode['inner'] ), ENT_QUOTES, 'UTF-8' );
				$spec = Spec::block( 'core/embed', $this->embed_attributes( $url ) );
				break;
			default:
				return Spec::block( 'core/shortcode', [ 'text' => trim( $shortcode['content'] ) ] );
		}

		// The classes of a caption's image or link stay on that element, so they do not go to the figure.
		// An embed holds only a URL and keeps the classes of its shape.
		$spec = $this->fix_attributes( $spec, $shortcode['inner'], ! in_array( $tag, [ 'caption', 'embed' ], true ) );

		$width = (int) ( $attrs['width'] ?? 0 );

		// WordPress draws a box around a captioned image only when the shortcode has a width and a caption.
		// The box also gets the classes of the shortcode's `class` attribute.
		if ( 'caption' === $tag && $width >= 1 && '' !== ( $spec['attributes']['caption'] ?? '' ) ) {
			$spec['attributes']['className'] = trim( ( $spec['attributes']['className'] ?? '' ) . ' wp-caption ' . trim( (string) ( $attrs['class'] ?? '' ) ) );

			/*
			 * The box is the shortcode width plus 10px wide, with 8px padding
			 * and a 1px border inside it, so the image is 8px narrower than
			 * the shortcode width. The theme kit fits the box to the image.
			 */
			if ( $width > 8 ) {
				$spec['attributes']['width'] = ( $width - 8 ) . 'px';
			}
		}

		return $spec;
	}

	/**
	 * Returns the block specs of a shortcode block: the spec itself, or for
	 * a `[caption]` shortcode, the blocks of what WordPress prints.
	 *
	 * Without a `caption` attribute, WordPress prints the image, with the
	 * link right around it, and takes the rest of the content as the
	 * caption. Text before the image does not show, so it becomes blocks
	 * before the image, with a note. With the attribute, WordPress prints
	 * the whole content and the attribute is the caption. Without the
	 * caption box (no width, or no caption), WordPress prints no caption
	 * element: the content becomes blocks, and a caption that does not
	 * show becomes blocks after the image, with a note. With the box, see
	 * `caption_box_specs()`.
	 *
	 * The caption box is a `div`. In a paragraph, the box closes the
	 * paragraph, and the `</p>` after the box makes a new empty paragraph.
	 * So an empty paragraph comes before the box when the shortcode starts
	 * the paragraph, and after the box when the shortcode ends it. Empty
	 * paragraphs are not added when the map drops empty paragraphs.
	 *
	 * @param string $tag       Shortcode tag.
	 * @param array  $shortcode Shortcode match (see `next_shortcode()`).
	 * @param array  $spec      Block spec of the shortcode (see `shortcode_spec()`).
	 * @param string $before    HTML before the shortcode.
	 * @param string $after     HTML after the shortcode.
	 * @return array[]
	 */
	private function caption_specs( string $tag, array $shortcode, array $spec, string $before = '', string $after = '' ): array {
		if ( 'caption' !== $tag ) {
			return [ $spec ];
		}

		$attrs   = $shortcode['attrs'];
		$content = trim( Html::strip_comments( $shortcode['inner'] ) );
		$caption = (string) ( $spec['attributes']['caption'] ?? '' );
		$box     = in_array( 'wp-caption', explode( ' ', (string) ( $spec['attributes']['className'] ?? '' ) ), true );

		if ( $box && ! $this->drop_empty && $this->in_paragraph( $before ) ) {
			$empty = Spec::block( 'core/paragraph', [] );
			$start = 1 === preg_match( '#<p\b[^>]*>\s*$#i', $before );
			$end   = 1 === preg_match( '#^\s*</p\s*>#i', $after );

			return [ ...( $start ? [ $empty ] : [] ), ...$this->caption_specs( $tag, $shortcode, $spec ), ...( $end ? [ $empty ] : [] ) ];
		}

		$image = $spec;
		unset( $image['attributes']['caption'] );

		if ( ! isset( $attrs['caption'] ) ) {
			// Without an image, WordPress finds no caption and prints the content.
			if ( 1 !== preg_match( self::CAPTION_IMAGE, $content, $match, PREG_OFFSET_CAPTURE ) ) {
				return $this->html_specs( $content );
			}

			// The hidden text keeps its words only: an empty paragraph from a cut element shows nothing.
			$before = substr( $content, 0, $match[1][1] );
			$specs  = $this->has_content( $before ) ? array_values( array_filter( $this->html_specs( $before ), fn( array $block ) => ! $this->is_empty_paragraph( $block ) ) ) : [];

			if ( [] !== $specs ) {
				$this->note( 'not shown on Divi: text before the caption image' );
			}

			if ( $box ) {
				return [ ...$specs, ...$this->caption_box_specs( $match[1][0] . '<p class="wp-caption-text">' . $caption . '</p>', $spec, $attrs ) ];
			}

			if ( ! $this->has_content( $caption ) ) {
				return [ ...$specs, $image ];
			}

			$this->note( 'not shown on Divi: caption of a caption shortcode without a width' );

			return [ ...$specs, $image, ...array_filter( $this->html_specs( $caption ), fn( array $block ) => ! $this->is_empty_paragraph( $block ) ) ];
		}

		if ( $box ) {
			return $this->caption_box_specs( $content . '<p class="wp-caption-text">' . $caption . '</p>', $spec, $attrs );
		}

		$split  = $this->split_at_image( $content );
		$before = $this->html_specs( $split['before'] ?? $content );
		$after  = $this->html_specs( $split['after'] ?? '' );
		$hidden = [];

		if ( '' !== $caption ) {
			$this->note( 'not shown on Divi: caption of a caption shortcode without a width' );
			$hidden[] = Spec::block( 'core/paragraph', [ 'content' => $caption ] );
		}

		return [ ...$before, ...( null !== $split ? [ $image ] : [] ), ...$after, ...$hidden ];
	}

	/**
	 * Whether the end of HTML is inside an open paragraph.
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	private function in_paragraph( string $html ): bool {
		return preg_match_all( '#<p\b#i', $html ) > preg_match_all( '#</p\s*>#i', $html );
	}

	/**
	 * Returns the blocks of a caption box, from the HTML WordPress prints in
	 * the box: the content, then the caption paragraph.
	 *
	 * The box holds the nodes a browser builds from that HTML. A stray
	 * `</p>` makes an empty paragraph, and a paragraph that the caption
	 * opens ends at the end of the box. When the box holds only the image
	 * and a caption paragraph, the Image block keeps the caption and the
	 * `wp-caption` class. Otherwise a Group with the box classes holds:
	 *
	 * - the Image block, with its width and no caption;
	 * - the text next to the image in a `wp-caption-inline` paragraph, which
	 *   has no space below it, as text outside a paragraph;
	 * - the caption paragraph, with the `wp-caption-text` class, also when
	 *   it is empty, as its padding shows;
	 * - the other paragraphs and elements as their blocks. An empty
	 *   paragraph stays when it has space below it, or when it makes the
	 *   paragraph before it not the last one.
	 *
	 * @param string $html  HTML in the box.
	 * @param array  $spec  Image block spec with the caption box.
	 * @param array  $attrs Shortcode attributes.
	 * @return array[]
	 */
	private function caption_box_specs( string $html, array $spec, array $attrs ): array {
		$children = $this->box_children( $html );

		if ( null === $children ) {
			$spec['attributes']['caption'] = trim( $this->inner_html( $this->load( (string) $spec['attributes']['caption'] ) ) );

			return [ $spec ];
		}

		$children = array_values( array_filter( $children, fn( array $child ) => '#inline' !== $child['tag'] || $this->has_content( $child['html'] ) ) );
		$is_p     = fn( ?array $child, string $class_name = '' ) => null !== $child && 'p' === $child['tag'] && ( '' === $class_name || in_array( $class_name, explode( ' ', $child['class'] ), true ) );
		$p_before = function ( int $position ) use ( $children, $is_p ): ?array {
			for ( $index = $position - 1; $index >= 0; $index-- ) {
				if ( $is_p( $children[ $index ] ) ) {
					return $children[ $index ];
				}
			}

			return null;
		};

		/*
		 * The last paragraph has no space below it. An empty last paragraph
		 * goes when the paragraph before it is the caption, or when there is
		 * none: it changes nothing. After another paragraph, it stays, so that
		 * paragraph keeps its space.
		 */
		$last = count( $children ) - 1;

		if ( $last >= 0 && $is_p( $children[ $last ] ) && ! $this->has_content( $children[ $last ]['html'] ) ) {
			$previous = $p_before( $last );

			if ( null === $previous || $is_p( $previous, 'wp-caption-text' ) ) {
				array_pop( $children );
			}
		}

		$count = count( $children );

		// Only the image and the caption: the Image block shows the caption.
		if ( 2 === $count && '#inline' === $children[0]['tag'] && $is_p( $children[1], 'wp-caption-text' ) ) {
			$split   = $this->split_at_image( $children[0]['html'] );
			$caption = $this->element_inner( $children[1]['html'] );

			if ( null !== $split && '' === $split['before'] && '' === $split['after'] && '' !== $caption ) {
				$spec['attributes']['caption'] = $caption;

				return [ $spec ];
			}
		}

		$image = $spec;
		unset( $image['attributes']['caption'], $image['attributes']['className'], $image['attributes']['align'] );

		$paragraphs = array_keys( array_filter( $children, fn( array $child ) => $is_p( $child ) ) );
		$last       = [] !== $paragraphs ? max( $paragraphs ) : -1;
		$placed     = false;
		$specs      = [];

		foreach ( $children as $position => $child ) {
			$split = ! $placed && str_contains( $child['html'], '<img' ) ? $this->split_at_image( 'p' === $child['tag'] ? $this->element_inner( $child['html'] ) : $child['html'] ) : null;

			if ( null !== $split && in_array( $child['tag'], [ '#inline', 'p' ], true ) ) {
				$placed = true;

				if ( '' !== $split['before'] ) {
					$specs[] = Spec::block(
						'core/paragraph',
						[
							'content'   => trim( $split['before'] ),
							'className' => 'wp-caption-inline',
						]
					);
				}

				$specs[] = $image;

				if ( '#inline' === $child['tag'] ) {
					if ( '' !== $split['after'] ) {
						$specs[] = Spec::block(
							'core/paragraph',
							[
								'content'   => trim( $split['after'] ),
								'className' => 'wp-caption-inline',
							]
						);
					}

					continue;
				}

				// The rest of the image's paragraph keeps the space below the paragraph.
				if ( '' !== $split['after'] || $position !== $last ) {
					$specs[] = Spec::block( 'core/paragraph', [ 'content' => trim( $split['after'] ) ] );
				}

				continue;
			}

			if ( '#inline' === $child['tag'] ) {
				$specs[] = Spec::block(
					'core/paragraph',
					[
						'content'   => trim( $child['html'] ),
						'className' => 'wp-caption-inline',
					]
				);
				continue;
			}

			if ( $is_p( $child, 'wp-caption-text' ) ) {
				$specs[] = Spec::block(
					'core/paragraph',
					[
						'content'   => $this->element_inner( $child['html'] ),
						'className' => 'wp-caption-text',
					]
				);
				continue;
			}

			// An empty paragraph left here has space below it, or keeps the space of the paragraph before it.
			if ( $is_p( $child ) && ! $this->has_content( $child['html'] ) ) {
				$specs[] = Spec::block( 'core/paragraph', [] );
				continue;
			}

			array_push( $specs, ...$this->html_specs( $child['html'] ) );
		}

		// WordPress prints the classes `wp-caption`, the `align` attribute and the `class` attribute on the box.
		$align      = (string) ( $attrs['align'] ?? 'alignnone' );
		$class_name = trim( 'wp-caption ' . $align . ' ' . trim( (string) ( $attrs['class'] ?? '' ) ) );

		return [
			Spec::block(
				'core/group',
				[
					'className' => $class_name,
					'layout'    => [ 'type' => 'default' ],
				],
				$specs
			),
		];
	}

	/**
	 * Returns the top-level nodes that a browser builds from HTML: each
	 * element with its tag, classes and HTML, and each run of text and
	 * inline elements as `#inline`. Null when the HTML API cannot parse the
	 * HTML.
	 *
	 * @param string $html HTML.
	 * @return array<array{tag: string, class: string, html: string}>|null
	 */
	private function box_children( string $html ): ?array {
		$processor = WP_HTML_Processor::create_fragment( $html );

		if ( ! $processor instanceof WP_HTML_Processor ) {
			return null;
		}

		$children = [];

		while ( $processor->next_token() ) {
			$name  = strtolower( $processor->get_token_name() ?? '' );
			$token = $processor->serialize_token();
			$last  = count( $children ) - 1;

			// Nodes at the top level of a `<body>` fragment are three levels deep: html, body, node.
			if ( 3 !== $processor->get_current_depth() || $processor->is_tag_closer() ) {
				if ( $last >= 0 ) {
					$children[ $last ]['html'] .= $token;
				}

				continue;
			}

			$is_inline = ! in_array( $name, self::BLOCK_ELEMENTS, true );

			if ( $is_inline && $last >= 0 && '#inline' === $children[ $last ]['tag'] ) {
				$children[ $last ]['html'] .= $token;
				continue;
			}

			$class      = $is_inline ? null : $processor->get_attribute( 'class' );
			$children[] = [
				'tag'   => $is_inline ? '#inline' : $name,
				'class' => is_string( $class ) ? $class : '',
				'html'  => $token,
			];
		}

		return null === $processor->get_last_error() ? $children : null;
	}

	/**
	 * Returns the inner HTML of the first element in HTML.
	 *
	 * @param string $html HTML of an element.
	 * @return string
	 */
	private function element_inner( string $html ): string {
		$element = $this->first_element( $this->load( $html ) );

		return $element instanceof DOMElement ? trim( $this->inner_html( $element ) ) : '';
	}

	/**
	 * Whether HTML has text or media.
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	private function has_content( string $html ): bool {
		$body = $this->load( $html );

		foreach ( self::MEDIA_ELEMENTS as $media ) {
			if ( null !== $this->first( $body, $media ) ) {
				return true;
			}
		}

		return '' !== trim( $body->textContent );
	}

	/**
	 * Returns the block specs for a piece of shortcode content, or none for
	 * empty content.
	 *
	 * @param string $html HTML.
	 * @return array[]
	 */
	private function html_specs( string $html ): array {
		return '' !== trim( $html ) ? $this->nested_specs( trim( $html ) ) : [];
	}

	/**
	 * Splits shortcode content at its first image, or at the link that
	 * holds only that image. The elements around the image split too, so
	 * text next to the image in the same paragraph stays on its side.
	 *
	 * @param string $content Shortcode content.
	 * @return array{before: string, after: string}|null The HTML before and after the image, or null without an image.
	 */
	private function split_at_image( string $content ): ?array {
		$body  = $this->load( $content );
		$image = $this->first( $body, 'img' );

		if ( ! $image instanceof DOMElement ) {
			return null;
		}

		$path = [];

		for ( $node = $this->image_unit( $image ); $node !== $body && $node->parentNode instanceof DOMNode; $node = $node->parentNode ) {
			array_unshift( $path, array_search( $node, $this->children( $node->parentNode ), true ) );
		}

		return [
			'before' => $this->cut_at( $this->load( $content ), $path, true ),
			'after'  => $this->cut_at( $this->load( $content ), $path, false ),
		];
	}

	/**
	 * Returns the image, or the link around it when the link holds nothing
	 * else.
	 *
	 * @param DOMElement $image Image element.
	 * @return DOMElement
	 */
	private function image_unit( DOMElement $image ): DOMElement {
		$parent = $image->parentNode;

		if ( ! $parent instanceof DOMElement || 'a' !== $this->tag( $parent ) ) {
			return $image;
		}

		foreach ( $this->children( $parent ) as $child ) {
			if ( $child !== $image && ( ! $child instanceof DOMText || '' !== trim( $child->textContent ) ) ) {
				return $image;
			}
		}

		return $parent;
	}

	/**
	 * Returns the HTML before or after a node, with the elements that hold
	 * the node cut at it. Empty when that side has no text and no media.
	 *
	 * @param DOMElement $body   Body of the content.
	 * @param int[]      $path   Child positions from the body down to the node.
	 * @param bool       $before Whether to keep the side before the node.
	 * @return string
	 */
	private function cut_at( DOMElement $body, array $path, bool $before ): string {
		$node = $body;
		$last = count( $path ) - 1;

		foreach ( $path as $depth => $index ) {
			$children = $this->children( $node );

			foreach ( $children as $position => $child ) {
				if ( $before ? $position > $index : $position < $index ) {
					$node->removeChild( $child );
				}
			}

			if ( $depth === $last ) {
				$node->removeChild( $children[ $index ] );
			} else {
				$node = $children[ $index ];
			}
		}

		foreach ( self::MEDIA_ELEMENTS as $media ) {
			if ( null !== $this->first( $body, $media ) ) {
				return trim( $this->inner_html( $body ) );
			}
		}

		return '' !== trim( $body->textContent ) ? trim( $this->inner_html( $body ) ) : '';
	}

	/**
	 * Returns an Image block's attributes from a `[caption]` shortcode.
	 *
	 * Without a `caption` attribute, the caption is the rest of the content
	 * after the image, as WordPress reads it, so it can hold the ends of
	 * elements that started before the image.
	 *
	 * @param string $content Shortcode content: the image, maybe in a link, then the caption.
	 * @param array  $attrs   Shortcode attributes.
	 * @return array
	 */
	private function caption_attributes( string $content, array $attrs ): array {
		$body   = $this->load( $content );
		$image  = $this->first( $body, 'img' );
		$parent = $image?->parentNode;
		$link   = $parent instanceof DOMElement && 'a' === $this->tag( $parent ) ? $parent : null;

		// WordPress takes the caption from the `caption` attribute when it is set, and from the text after the image otherwise.
		if ( isset( $attrs['caption'] ) ) {
			$caption = (string) $attrs['caption'];
			$caption = str_contains( $caption, '<' ) ? wp_kses( $caption, 'post' ) : $caption;
		} else {
			$caption = 1 === preg_match( self::CAPTION_IMAGE, $content, $match ) ? trim( $match[2] ) : '';
		}

		$attributes = [
			'url'       => $image?->hasAttribute( 'src' ) ? $image->getAttribute( 'src' ) : null,
			'alt'       => $image?->hasAttribute( 'alt' ) ? $image->getAttribute( 'alt' ) : null,
			'caption'   => $caption,
			'href'      => $link?->hasAttribute( 'href' ) ? $link->getAttribute( 'href' ) : null,
			'rel'       => $link?->hasAttribute( 'rel' ) ? $link->getAttribute( 'rel' ) : null,
			'linkClass' => $link?->hasAttribute( 'class' ) ? $link->getAttribute( 'class' ) : null,
			'align'     => preg_replace( '/align/', '', (string) ( $attrs['align'] ?? 'alignnone' ), 1 ),
		];

		$attachment = str_replace( 'attachment_', '', (string) ( $attrs['id'] ?? '' ) );
		$has_id     = 1 === preg_match( '/^\s*(\d+)/', $attachment, $id );

		if ( ! empty( $attrs['id'] ) && $has_id ) {
			$attributes['id'] = (int) $id[1];
		}

		return array_filter( $attributes, fn( $value ) => null !== $value );
	}

	/**
	 * Returns the Gallery spec for a `[gallery]` shortcode, with an Image
	 * block per image. As when WordPress prints the shortcode, IDs with no
	 * attachment, files that are not images and images in the trash are left
	 * out, and a shortcode with no size shows thumbnails at their own size.
	 * When no attachment exists, the images keep only their IDs, as in the
	 * editor.
	 *
	 * @param array $attrs Shortcode attributes.
	 * @return array
	 */
	private function gallery_spec( array $attrs ): array {
		$size     = (string) ( $attrs['size'] ?? '' );
		$link_to  = self::GALLERY_LINKS[ $attrs['link'] ?? '' ] ?? 'none';
		$images   = [];
		$ids      = array_filter( array_map( 'trim', explode( ',', (string) $attrs['ids'] ) ), fn( $id ) => 1 === preg_match( '/^-?\d/', $id ) );
		$existing = array_filter( $ids, fn( $id ) => 'attachment' === get_post_type( (int) $id ) );
		$shown    = [] !== $existing ? array_filter( $existing, fn( $id ) => $this->is_gallery_image( (int) $id ) ) : $ids;

		$is_default_size = '' === $size && [] !== $existing;

		if ( $is_default_size ) {
			$size = 'thumbnail';
		}

		foreach ( $shown as $id ) {
			$images[] = Spec::block(
				'core/image',
				array_merge(
					[
						'id'       => (int) $id,
						'sizeSlug' => '' !== $size ? $size : null,
					],
					$this->gallery_image( (int) $id, $size, $link_to )
				)
			);
		}

		return Spec::block(
			'core/gallery',
			array_merge(
				[
					'columns'     => (int) ( $attrs['columns'] ?? 3 ),
					'linkTo'      => $link_to,
					'randomOrder' => 'rand' === ( $attrs['orderby'] ?? '' ),
					'sizeSlug'    => '' !== $size ? $size : null,
				],
				$is_default_size ? [ 'imageCrop' => false ] : []
			),
			$images
		);
	}

	/**
	 * Whether WordPress shows an attachment in a `[gallery]` shortcode: an
	 * image with the status of an attachment in use.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	private function is_gallery_image( int $id ): bool {
		$attachment = get_post( $id );

		return $attachment instanceof WP_Post
			&& 'inherit' === $attachment->post_status
			&& str_starts_with( $attachment->post_mime_type, 'image/' );
	}

	/**
	 * Returns a gallery image's attributes from its attachment: URL at the
	 * gallery's size, alternative text, caption and link. Empty when the
	 * attachment does not exist.
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $size    Image size.
	 * @param string $link_to Gallery link destination: `none`, `media` or `attachment`.
	 * @return array
	 */
	private function gallery_image( int $id, string $size, string $link_to ): array {
		$attachment = get_post( $id );

		if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type ) {
			return [];
		}

		$source = wp_get_attachment_image_src( $id, $size );
		$link   = [
			'media'      => wp_get_attachment_url( $id ),
			'attachment' => get_permalink( $id ),
		];

		return [
			'url'             => is_array( $source ) ? $source[0] : wp_get_attachment_url( $id ),
			'alt'             => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption'         => $attachment->post_excerpt,
			'sizeSlug'        => $size,
			'href'            => isset( $link[ $link_to ] ) && is_string( $link[ $link_to ] ) ? $link[ $link_to ] : null,
			'linkDestination' => $link_to,
		];
	}

	/**
	 * Fixes a block made from a shortcode: classes,
	 * ID and label on the content's first element carry over when the block
	 * supports them.
	 *
	 * @param array  $spec    Block spec.
	 * @param string $content Shortcode content.
	 * @param bool   $classes Whether the classes of the content's first element carry over.
	 * @return array
	 */
	private function fix_attributes( array $spec, string $content, bool $classes = true ): array {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $spec['name'] );

		if ( ! $type instanceof WP_Block_Type ) {
			return $spec;
		}

		$root     = $this->first_element( $this->load( $content ) );
		$supports = $type->supports ?? [];

		if ( $classes && false !== ( $supports['customClassName'] ?? true ) ) {
			$without = $spec;
			unset( $without['attributes']['className'] );
			$without['innerBlocks'] = [];

			$markup   = preg_replace( '/<!--.*?-->/s', '', ( new Serializer() )->serialize( [ $without ] ) ) ?? Html::strip_comments( ( new Serializer() )->serialize( [ $without ] ) );
			$defaults = $this->classes( $this->first_element( $this->load( $markup ) ) );
			$custom   = array_values( array_diff( $this->classes( $root ), $defaults ) );

			$trimmed_markup = trim( $markup );

			if ( [] !== $custom ) {
				$spec['attributes']['className'] = implode( ' ', $custom );
			} elseif ( '' !== $trimmed_markup ) {
				unset( $spec['attributes']['className'] );
			}
		}

		if ( ! empty( $supports['ariaLabel'] ) && $root?->hasAttribute( 'aria-label' ) && '' !== $root->getAttribute( 'aria-label' ) ) {
			$spec['attributes']['ariaLabel'] = $root->getAttribute( 'aria-label' );
		}

		if ( ! empty( $supports['anchor'] ) && $root?->hasAttribute( 'id' ) && '' !== $root->getAttribute( 'id' ) ) {
			$spec['attributes']['anchor'] = $root->getAttribute( 'id' );
		}

		return $spec;
	}

	/**
	 * Returns the pattern that matches a shortcode with a tag.
	 *
	 * @param string $tag Shortcode tag, or `*` for any shortcode.
	 * @return string
	 */
	private function shortcode_pattern( string $tag ): string {
		$tag = '*' === $tag ? self::SHORTCODE_TAG : preg_quote( $tag, '/' );

		return '/\[(\[?)(' . $tag . ')(?![\w-])([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)(?:(\/)\]|\](?:([^\[]*(?:\[(?!\/\2\])[^\[]*)*)(\[\/\2\]))?)(\]?)/';
	}

	/**
	 * Finds the next shortcode with a tag, skipping escaped ones (`[[tag]]`).
	 *
	 * @param string $html  HTML.
	 * @param int    $index Offset to search from.
	 * @param string $tag   Shortcode tag, or `*` for any shortcode.
	 * @return array{index: int, content: string, tag: string, inner: string, attrs: array}|null
	 */
	private function next_shortcode( string $html, int $index, string $tag ): ?array {
		$found = 1 === preg_match( $this->shortcode_pattern( $tag ), $this->mask_tags( $html ), $matches, PREG_OFFSET_CAPTURE, $index );

		if ( ! $found ) {
			return null;
		}

		$open  = $matches[1][0] ?? '';
		$close = $matches[7][0] ?? '';

		if ( '[' === $open && ']' === $close ) {
			return $this->next_shortcode( $html, $matches[0][1] + strlen( $matches[0][0] ), $tag );
		}

		// The pattern ran on the masked HTML, so the text of each group comes from the input.
		foreach ( $matches as $group => [ $text, $start ] ) {
			if ( $start >= 0 ) {
				$matches[ $group ][0] = substr( $html, $start, strlen( $text ) );
			}
		}

		$content = $matches[0][0];
		$offset  = $matches[0][1];

		if ( '' !== $open ) {
			$content = substr( $content, 1 );
			++$offset;
		}

		if ( '' !== $close ) {
			$content = substr( $content, 0, -1 );
		}

		$attrs = shortcode_parse_atts( $matches[3][0] ?? '' );

		return [
			'index'   => $offset,
			'content' => $content,
			'tag'     => $matches[2][0],
			'inner'   => isset( $matches[5] ) && $matches[5][1] >= 0 ? $matches[5][0] : '',
			'attrs'   => is_array( $attrs ) ? $attrs : [],
		];
	}

	/**
	 * Returns a table's sections, cells and caption.
	 *
	 * Rows outside a section go to the body, as browsers read them. The rows
	 * of several sections of one kind join in their order.
	 *
	 * @param DOMElement $table Table element.
	 * @return TableData
	 */
	private function table_data( DOMElement $table ): TableData {
		$sections = [];
		$loose    = [];
		$caption  = null;

		$add = function ( string $section, array $rows ) use ( &$sections ) {
			$sections[ $section ] = array_merge( $sections[ $section ] ?? [], $this->table_rows( $rows ) );
		};

		$flush = function () use ( $add, &$loose ) {
			if ( [] !== $loose ) {
				$add( 'body', $loose );
				$loose = [];
			}
		};

		foreach ( $this->children( $table ) as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			$tag = $this->tag( $child );

			if ( 'tr' === $tag ) {
				$loose[] = $child;
				continue;
			}

			$flush();

			if ( in_array( $tag, [ 'thead', 'tbody', 'tfoot' ], true ) ) {
				$add( substr( $tag, 1 ), $this->children( $child ) );
			} elseif ( 'caption' === $tag ) {
				$caption = $child;
			}
		}

		$flush();

		return new TableData(
			sections: $sections,
			styles: $table->getAttribute( 'style' ),
			class_name: $table->getAttribute( 'class' ),
			caption: $caption instanceof DOMElement ? $this->inner_html( $caption ) : '',
			caption_styles: $caption instanceof DOMElement ? $caption->getAttribute( 'style' ) : '',
		);
	}

	/**
	 * Returns the cells of table rows; rows without cells are left out.
	 *
	 * @param DOMNode[] $rows Row elements.
	 * @return TableCell[][]
	 */
	private function table_rows( array $rows ): array {
		$cells = [];

		foreach ( $rows as $row ) {
			$row_elements = $row instanceof DOMElement ? $this->element_count( $row ) : 0;

			if ( ! $row instanceof DOMElement || 0 === $row_elements ) {
				continue;
			}

			$cells[] = array_map(
				fn( DOMElement $cell ) => new TableCell(
					tag: $this->tag( $cell ),
					content: $this->inner_html( $cell ),
					styles: $this->cell_styles( $cell ),
					class_name: $cell->getAttribute( 'class' ),
					id: $cell->getAttribute( 'id' ),
					headers: $cell->getAttribute( 'headers' ),
					scope: $cell->getAttribute( 'scope' ),
					rowspan: $cell->getAttribute( 'rowspan' ),
					colspan: $cell->getAttribute( 'colspan' ),
				),
				array_values( array_filter( $this->children( $row ), fn( DOMNode $node ) => $node instanceof DOMElement ) )
			);
		}

		return $cells;
	}

	/**
	 * Returns the inline styles of a table cell. The `width` attribute of the
	 * cell becomes a style when the cell has no width style, which wins in
	 * browsers.
	 *
	 * @param DOMElement $cell Table cell.
	 * @return string
	 */
	private function cell_styles( DOMElement $cell ): string {
		$styles = $cell->getAttribute( 'style' );
		$found  = preg_match( '/^\s*(\d*\.?\d+)\s*(%|px)?\s*$/i', $cell->getAttribute( 'width' ), $matches );

		if ( 1 !== $found || (float) $matches[1] <= 0 || isset( $this->declarations( $styles )['width'] ) ) {
			return $styles;
		}

		$width = 'width:' . $matches[1] . ( '%' === ( $matches[2] ?? '' ) ? '%' : 'px' );

		return implode( ';', array_filter( [ rtrim( trim( $styles ), ';' ), $width ] ) );
	}

	/**
	 * Whether a paragraph holds only a video element with a source URL and
	 * without content.
	 *
	 * @param DOMElement $node Paragraph.
	 * @return bool
	 */
	private function is_video( DOMElement $node ): bool {
		$video = $this->lone_element( $node, [ 'video' ] );

		if ( ! $video instanceof DOMElement || '' === $video->getAttribute( 'src' ) ) {
			return false;
		}

		// `wpautop()` writes a line break for a new line in the element.
		$breaks = $video->getElementsByTagName( 'br' )->length;

		return $video->getElementsByTagName( '*' )->length === $breaks && '' === trim( $video->textContent );
	}

	/**
	 * Whether a paragraph holds only an `<object>`, an `<embed>`, or a video
	 * that the Video block cannot hold: one with `<source>` elements or other
	 * content, or without a source URL.
	 *
	 * @param DOMElement $node Paragraph.
	 * @return bool
	 */
	private function is_lone_html( DOMElement $node ): bool {
		return $this->lone_element( $node, [ 'embed', 'object', 'video' ] ) instanceof DOMElement && ! $this->is_video( $node );
	}

	/**
	 * Returns the element that a paragraph holds on its own when it has one
	 * of the tags, or null. White space around the element is allowed, since
	 * rich text in a paragraph would drop the element.
	 *
	 * @param DOMElement $node Paragraph.
	 * @param string[]   $tags Tags.
	 * @return DOMElement|null
	 */
	private function lone_element( DOMElement $node, array $tags ): ?DOMElement {
		$element = $this->first_element( $node );
		$text    = trim( $this->shallow_text( $node ) );

		if ( ! $element instanceof DOMElement || 1 !== $this->element_count( $node ) || '' !== $text ) {
			return null;
		}

		return in_array( $this->tag( $element ), $tags, true ) ? $element : null;
	}

	/**
	 * Returns the Video spec for a video element.
	 *
	 * @param DOMElement $video Video element.
	 * @return array
	 */
	private function video_spec( DOMElement $video ): array {
		return Spec::block(
			'core/video',
			array_filter(
				[
					'autoplay'    => $video->hasAttribute( 'autoplay' ) ? true : null,
					'controls'    => $video->hasAttribute( 'controls' ) ? null : false,
					'loop'        => $video->hasAttribute( 'loop' ) ? true : null,
					'muted'       => $video->hasAttribute( 'muted' ) ? true : null,
					'preload'     => $this->attribute( $video, 'preload' ),
					'playsInline' => $video->hasAttribute( 'playsinline' ) ? true : null,
					'poster'      => $this->attribute( $video, 'poster' ),
					'src'         => $this->attribute( $video, 'src' ),
				],
				fn( $value ) => null !== $value
			)
		);
	}

	/**
	 * Returns an attribute's value, or null when it is empty or missing.
	 *
	 * @param DOMElement $node Element.
	 * @param string     $name Attribute name.
	 * @return string|null
	 */
	private function attribute( DOMElement $node, string $name ): ?string {
		$value = $node->getAttribute( $name );

		return '' !== $value ? $value : null;
	}

	/**
	 * Whether a paragraph holds only one HTTPS URL, not to a file, which
	 * becomes an embed.
	 *
	 * @param DOMElement $node Paragraph.
	 * @return bool
	 */
	private function is_embed( DOMElement $node ): bool {
		$url       = trim( $node->textContent );
		$is_https  = 1 === preg_match( '#^https://#i', $url );
		$url_count = preg_match_all( '#https://#i', $url );
		$valid     = filter_var( $url, FILTER_VALIDATE_URL );

		if ( ! $is_https || 1 !== $url_count || false === $valid ) {
			return false;
		}

		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$filename = basename( $path );
		$is_file  = 1 === preg_match( '/\.(?!(html?|php)$)[a-z0-9]+$/i', $filename );

		return ! $is_file;
	}

	/**
	 * Returns an embed's attributes: its URL, and the provider and responsive
	 * setting when a provider's pattern matches. A video also gets its type and
	 * the 16:9 classes, except a YouTube Short, which is a portrait video.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function embed_attributes( string $url ): array {
		// x.com links embed as twitter.com.
		$url = (string) preg_replace( '#^(https?://)x\.com(?=[/?\#:]|$)#i', '$1twitter.com', $url );

		$provider = self::embed_provider( $url );

		if ( [] === $provider ) {
			return [ 'url' => $url ];
		}

		$is_short = 1 === preg_match( '#^https?://[^/]+/shorts/#i', $url );
		$is_video = in_array( $provider['slug'], self::VIDEO_PROVIDERS, true ) && ! $is_short;

		return array_filter(
			[
				'url'              => $url,
				'type'             => $is_video ? 'video' : null,
				'providerNameSlug' => $provider['slug'],
				'responsive'       => $provider['responsive'],
				'className'        => $is_video ? self::VIDEO_CLASSES : null,
			]
		);
	}

	/**
	 * Returns true when a shortcode attribute turns a media option on, or
	 * null when the attribute is absent or off.
	 *
	 * @param array  $attrs Shortcode attributes.
	 * @param string $name  Attribute name.
	 * @return bool|null
	 */
	private static function flag( array $attrs, string $name ): ?bool {
		return isset( $attrs[ $name ] ) && wp_validate_boolean( $attrs[ $name ] ) ? true : null;
	}

	/**
	 * Reports a note to the conversion report.
	 *
	 * @param string $note Note.
	 * @return void
	 */
	private function note( string $note ): void {
		if ( null !== $this->notifier ) {
			( $this->notifier )( $note );
		}
	}

	/**
	 * Whether a paragraph holds an image next to other images or text.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function has_inline_images( DOMElement $node ): bool {
		$node_tag = $this->tag( $node );

		if ( 'p' !== $node_tag ) {
			return false;
		}

		$images = $node->getElementsByTagName( 'img' )->length;
		$text   = preg_replace( '/[\s\x{00a0}]/u', '', $node->textContent );

		return $images > 1 || ( 1 === $images && '' !== $text );
	}

	/**
	 * Whether a spec is a paragraph without visible content, such as the
	 * `<p>&nbsp;</p>` spacers of classic content.
	 *
	 * @param array $spec Block spec.
	 * @return bool
	 */
	private function is_empty_paragraph( array $spec ): bool {
		if ( 'core/paragraph' !== ( $spec['name'] ?? '' ) ) {
			return false;
		}

		$html       = (string) ( $spec['attributes']['content'] ?? '' );
		$has_object = 1 === preg_match( self::OBJECT_PATTERN, $html );
		$text       = preg_replace( '/[\s\x{00a0}]|&nbsp;/u', '', wp_strip_all_tags( $html ) );

		return ! $has_object && '' === $text;
	}

	/**
	 * Whether an element is a paragraph without text that takes the space of
	 * a line on the old site. `wpautop()` removes only a `<p></p>` without
	 * attributes, so a paragraph with an attribute, a comment, a script or an
	 * empty inline element stays on the page, and so does the paragraph that
	 * browsers make from a stray `</p>`.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function is_blank_line( DOMElement $node ): bool {
		if ( 'p' !== $this->tag( $node ) ) {
			return false;
		}

		$is_kept = $node->hasAttributes();
		$nodes   = $this->children( $node );

		while ( [] !== $nodes ) {
			$child = array_shift( $nodes );

			if ( XML_TEXT_NODE === $child->nodeType ) {
				if ( '' !== trim( $child->textContent ) ) {
					return false;
				}

				continue;
			}

			if ( $child instanceof DOMElement ) {
				$tag = $this->tag( $child );

				if ( in_array( $tag, [ 'script', 'style' ], true ) ) {
					$is_kept = true;
					continue;
				}

				if ( ! in_array( $tag, self::TEXT_ELEMENTS, true ) ) {
					return false;
				}

				array_push( $nodes, ...$this->children( $child ) );
			} elseif ( null !== $this->comment_marker( $child ) ) {
				return false;
			}

			$is_kept = true;
		}

		return $is_kept;
	}

	/**
	 * Whether an element is the empty paragraph from a stray `</p>` right
	 * after loose text that became a paragraph. The paragraph of the text has
	 * the space that the empty one has on the old site. Content that shows no
	 * text, such as a no-break space, does not count.
	 *
	 * @param DOMElement $node  Element.
	 * @param array[]    $specs Specs of the HTML before the element.
	 * @return bool
	 */
	private function ends_loose_text( DOMElement $node, array $specs ): bool {
		$last = end( $specs );

		if ( self::STRAY_PARAGRAPH !== $this->outer_html( $node ) || ! is_array( $last ) || 'core/paragraph' !== ( $last['name'] ?? '' ) || $this->is_empty_paragraph( $last ) ) {
			return false;
		}

		for ( $previous = $node->previousSibling; $previous; $previous = $previous->previousSibling ) {
			$is_text = $previous instanceof DOMElement ? in_array( $this->tag( $previous ), [ ...self::PHRASING, ...self::TEXT_ELEMENTS ], true ) : null === $this->comment_marker( $previous );

			if ( ! $is_text ) {
				return false;
			}

			if ( XML_COMMENT_NODE !== $previous->nodeType && '' !== $this->js_trim( $previous->textContent ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an element is between the opening and the closing tag of a
	 * shortcode.
	 *
	 * @param DOMElement $node   Element.
	 * @param string     $before HTML before the element.
	 * @return bool
	 */
	private function is_in_shortcode( DOMElement $node, string $before ): bool {
		if ( ! preg_match_all( '/(?<!\[)\[([a-z][a-z0-9_-]*)(?=[\s\]])/i', $before, $matches ) ) {
			return false;
		}

		$after = '';

		for ( $next = $node->nextSibling; $next; $next = $next->nextSibling ) {
			$after .= $next->textContent;
		}

		foreach ( array_count_values( $matches[1] ) as $tag => $count ) {
			$end = '[/' . $tag . ']';

			if ( str_contains( $after, $end ) && $count > substr_count( $before, $end ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a block is a Paragraph block to leave out: one without any
	 * content, or, with `$drop_empty`, one that shows nothing. A paragraph
	 * with a no-break space shows an empty line, so it stays. The empty
	 * paragraphs around a caption box are in the page that WordPress
	 * renders, so they stay too, and so does a paragraph that a link, a style
	 * or a script can select by its anchor or class.
	 *
	 * @param array  $spec Block spec.
	 * @param string $html HTML that the block comes from.
	 * @return bool
	 */
	private function is_dropped_paragraph( array $spec, string $html ): bool {
		if ( $this->drop_empty ) {
			return $this->is_empty_paragraph( $spec );
		}

		if ( 1 === preg_match( '/\[(wp_)?caption\b/i', $html ) ) {
			return false;
		}

		$attributes = $spec['attributes'] ?? [];
		$content    = trim( (string) ( $attributes['content'] ?? '' ) );
		$is_target  = '' !== ( $attributes['anchor'] ?? '' ) . ( $attributes['className'] ?? '' );

		return 'core/paragraph' === ( $spec['name'] ?? '' ) && '' === $content && ! $is_target && ! isset( $attributes['metadata']['bindings'] );
	}

	/**
	 * Loads HTML and returns its body.
	 *
	 * @param string $html       HTML.
	 * @param bool   $mark_stray Whether a paragraph from a stray `</p>` holds a comment that marks it.
	 * @return DOMElement
	 */
	private function load( string $html, bool $mark_stray = false ): DOMElement {
		$doc = new DOMDocument();

		// HTML parsers read a stray `</br>` as a line break, and a stray `</p>` as an empty paragraph.
		$html = $this->stray_paragraph_ends( preg_replace( '#</br\s*>#i', '<br>', $html ) ?? $html, $mark_stray ? self::STRAY_PARAGRAPH : '<p></p>' );
		$html = $this->end_void_elements( $this->escape_script_tags( $html ) );

		$doc->loadHTML(
			'<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>',
			LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
		);

		$body = $doc->getElementsByTagName( 'body' )->item( 0 );

		if ( ! $body instanceof DOMElement ) {
			$body = $doc->appendChild( $doc->createElement( 'body' ) );
		}

		return $body;
	}

	/**
	 * Writes an end tag right after each start tag of the elements that the
	 * PHP parser does not know as elements without an end tag.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function end_void_elements( string $html ): string {
		$names = implode( '|', self::UNKNOWN_VOID_ELEMENTS );

		if ( 1 !== preg_match( '/<(?:' . $names . ')\b/i', $html ) ) {
			return $html;
		}

		return preg_replace_callback(
			self::TAG_PATTERN,
			function ( array $matches ) use ( $names ) {
				if ( 1 !== preg_match( '#^<(/?)(' . $names . ')(?=[\s/>])#i', $matches[0], $tag ) ) {
					return $matches[0];
				}

				return '/' === $tag[1] ? '' : $matches[0] . '</' . $tag[2] . '>';
			},
			$html
		) ?? $html;
	}

	/**
	 * Writes `</` as `<\/` in JavaScript and JSON, because the HTML parser
	 * removes closing tags from a script. In a string, both are the same.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function escape_script_tags( string $html ): string {
		return preg_replace_callback(
			'#(<script\b([^>]*)>)(.*?)(</script\s*>)#is',
			function ( array $matches ) {
				$has_type = 1 === preg_match( '/\btype\s*=\s*["\']?([^"\'\s>]*)/i', $matches[2], $type );

				if ( $has_type && '' !== $type[1] && 1 !== preg_match( '/javascript|ecmascript|json|^module$/i', $type[1] ) ) {
					return $matches[0];
				}

				return $matches[1] . str_replace( '</', '<\/', $matches[3] ) . $matches[4];
			},
			$html
		) ?? $html;
	}

	/**
	 * Turns each `</p>` that closes no paragraph into `<p></p>`, as HTML
	 * parsers do. A paragraph closes when one opens, and before a block
	 * element. Tags in a comment, a script or a style are text.
	 *
	 * @param string $html      HTML.
	 * @param string $paragraph Paragraph to write.
	 * @return string
	 */
	private function stray_paragraph_ends( string $html, string $paragraph ): string {
		if ( ! str_contains( strtolower( $html ), '</p' ) ) {
			return $html;
		}

		$open = false;

		return preg_replace_callback(
			'#<!--.*?-->|<(script|style)\b.*?</\1\s*>|<(/?)([a-z][a-z0-9]*)\b[^>]*>#is',
			function ( array $matches ) use ( &$open, $paragraph ) {
				if ( ! isset( $matches[3] ) ) {
					return $matches[0];
				}

				$closing = '/' === $matches[2];
				$tag     = strtolower( $matches[3] );

				if ( 'p' === $tag ) {
					if ( $closing && ! $open ) {
						return $paragraph;
					}

					$open = ! $closing;
				} elseif ( ! $closing && in_array( $tag, self::BLOCK_ELEMENTS, true ) ) {
					$open = false;
				}

				return $matches[0];
			},
			$html
		) ?? $html;
	}

	/**
	 * Starts a text format again in the text after the element that it was open
	 * in, as browsers do: in `<p><strong>…</p><p>…</strong></p>`, both
	 * paragraphs are bold. The PHP parser ends the format with the element, and
	 * it ends some formats where a paragraph starts in them.
	 *
	 * A format without an end tag, such as `<strong>…<strong>`, ends with its
	 * element. Blocks, markers such as `<!--more-->` and text that starts with
	 * a shortcode stay outside the format, so they can become blocks.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function repeat_formats( string $html ): string {
		$tokens = preg_split( self::TAG_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		$with_end = $this->formats_with_end( $tokens );

		if ( [] === $with_end ) {
			return $html;
		}

		// The open elements, and the formats to start again. For each: its tag, its start tag, the
		// number of table cells and other elements around it that a format does not leave, whether it
		// is a format with an end tag, whether it started again, and whether it is around paragraphs.
		$open    = [];
		$formats = [];
		$scope   = 0;

		// No format starts again while this number of elements is open.
		$hold = null;

		// Whether a marker ended a format in the paragraph, so the next text has it again.
		$is_marked = false;

		$set_hold = function () use ( &$open, &$hold ): void {
			$hold = null !== $hold && count( $open ) >= $hold ? $hold : count( $open );
		};

		$push = function ( array $item ) use ( &$open, &$scope ): void {
			$item['scope'] = $scope;
			$open[]        = $item;
			$scope        += in_array( $item['tag'], self::PARAGRAPH_SCOPE, true ) ? 1 : 0;
		};

		// Closes the open elements from a position on. The formats in the first one start again later.
		$close = function ( int $position ) use ( &$open, &$formats, &$scope ): void {
			$closed = array_splice( $open, $position );
			$scope  = $closed[0]['scope'];
			$inner  = array_filter( array_slice( $closed, 1 ), fn( array $item ) => $item['has_end'] );

			$formats = array_values( array_filter( [ ...$formats, ...$inner ], fn( array $item ) => $item['scope'] <= $scope ) );
		};

		// Ends the innermost formats that pass a test, to start them again later, and returns their end tags.
		$interrupt = function ( callable $test, bool $is_outer = false ) use ( &$open, &$formats ): string {
			$ends = '';

			while ( [] !== $open && end( $open )['has_end'] && $test( end( $open ) ) ) {
				$item             = array_pop( $open );
				$item['is_outer'] = $is_outer || $item['is_outer'];
				$ends            .= '</' . $item['tag'] . '>';

				array_unshift( $formats, $item );
			}

			return $ends;
		};

		// Returns the start tags of the formats to start again, and opens them.
		$repeat = function () use ( &$open, &$formats, &$scope, &$hold, $push ): string {
			$hold = null !== $hold && count( $open ) >= $hold ? $hold : null;

			if ( null !== $hold || count( $open ) + count( $formats ) > self::MAX_REPEAT_DEPTH ) {
				return '';
			}

			$again   = array_filter( $formats, fn( array $item ) => $item['scope'] === $scope );
			$formats = array_values( array_diff_key( $formats, $again ) );
			$starts  = '';

			foreach ( $again as $item ) {
				$item['start']    = $this->without_id( $item['start'] );
				$item['is_again'] = true;
				$starts          .= $item['start'];

				$push( $item );
			}

			return $starts;
		};

		foreach ( $tokens as $index => $token ) {
			$is_tag = 1 === $index % 2 && 1 === preg_match( '#^<(/?)([a-z][^\s/>]*)#i', $token, $matches );
			$tag    = $is_tag ? strtolower( $matches[2] ) : '';

			if ( 0 === $index % 2 ) {
				$text = $this->js_trim( str_replace( '&nbsp;', ' ', $token ) );

				// The start of a shortcode, or the end of one that started in another paragraph.
				if ( ! $is_marked && 1 === preg_match( '#^\[[a-z]|\[/[a-z]#i', $text ) ) {
					$set_hold();
				}

				$is_marked = $is_marked && '' === $text;

				$tokens[ $index ] = ( '' !== $text ? $repeat() : '' ) . $token;
				continue;
			}

			if ( ! $is_tag ) {
				$is_marker = 1 === preg_match( '/^<!--\s*(?:more\b|nextpage|noteaser)/', $token );

				if ( $is_marker ) {
					$ends             = $interrupt( fn() => true );
					$is_marked        = '' !== $ends;
					$hold             = $is_marked ? null : $hold;
					$tokens[ $index ] = $ends . $token;
				}

				continue;
			}

			if ( in_array( $tag, [ 'script', 'style' ], true ) || ( 'hr' !== $tag && in_array( $tag, self::VOID_ELEMENTS, true ) ) ) {
				$tokens[ $index ] = ( 'img' === $tag ? $repeat() : '' ) . $token;
				continue;
			}

			$tags      = array_column( $open, 'tag' );
			$paragraph = self::last_index( $tags, 'p' );
			$is_start  = '/' !== $matches[1];
			$is_format = in_array( $tag, self::FORMATS, true );
			$is_block  = in_array( $tag, self::BLOCK_ELEMENTS, true );

			if ( $is_start && $is_block ) {
				$hold      = null;
				$is_marked = false;

				if ( null !== $paragraph && [] === array_intersect( array_slice( $tags, $paragraph ), self::PARAGRAPH_SCOPE ) ) {
					$close( $paragraph );
				}

				$tokens[ $index ] = $interrupt( fn( array $item ) => $item['is_again'] ) . $token;
			}

			// A `</p>` without a paragraph is an empty paragraph.
			if ( 'p' === $tag && ( $is_start || null === $paragraph ) ) {
				$tokens[ $index ] = $interrupt( fn( array $item ) => in_array( $item['tag'], self::ENDED_BY_PARAGRAPH, true ), true ) . $tokens[ $index ];
			}

			if ( $is_start ) {
				if ( $is_format || in_array( $tag, self::PLAIN_INLINE, true ) ) {
					// A link ends the link before it.
					$formats = 'a' === $tag ? array_values( array_filter( $formats, fn( array $item ) => 'a' !== $item['tag'] ) ) : $formats;

					$tokens[ $index ] = $repeat() . $token;
				}

				if ( 'hr' !== $tag ) {
					$push(
						[
							'tag'      => $tag,
							'start'    => $token,
							'has_end'  => isset( $with_end[ $index ] ),
							'is_again' => false,
							'is_outer' => false,
						]
					);
				}

				// The text of these elements holds no HTML format.
				if ( in_array( $tag, [ 'math', 'select', 'svg', 'textarea' ], true ) ) {
					$set_hold();
				}

				continue;
			}

			$start = self::last_index( $tags, $tag );

			if ( $is_format && null === $start ) {
				$ended = self::last_index( array_column( $formats, 'tag' ), $tag );

				if ( null !== $ended ) {
					// Browsers keep a format around the paragraphs also in the last one, without text.
					$tokens[ $index ] = $formats[ $ended ]['is_outer'] && null !== $paragraph ? '<' . $tag . '>' . $token : '';

					array_splice( $formats, $ended, 1 );
				}

				continue;
			}

			if ( null === $start ) {
				continue;
			}

			$is_inline = $is_format || in_array( $tag, self::PLAIN_INLINE, true );

			if ( ! $is_inline || [] === array_intersect( array_slice( $tags, $start ), [ ...self::BLOCK_ELEMENTS, ...self::PARTS ] ) ) {
				$close( $start );
			} elseif ( $is_format ) {
				// The format started before the paragraph, and its content stays open.
				array_splice( $open, $start, 1 );
			}
		}

		return implode( '', $tokens );
	}

	/**
	 * Returns the text formats that have an end tag, as the indexes of their
	 * start tags. A format does not end outside its table cell.
	 *
	 * @param string[] $tokens Parts of the HTML: text at the even indexes, tags at the odd ones.
	 * @return array<int, bool>
	 */
	private function formats_with_end( array $tokens ): array {
		$found  = [];
		$scopes = [ [] ];

		foreach ( $tokens as $index => $token ) {
			if ( 0 === $index % 2 || 1 !== preg_match( '#^<(/?)([a-z][^\s/>]*)#i', $token, $matches ) ) {
				continue;
			}

			$tag    = strtolower( $matches[2] );
			$is_end = '/' === $matches[1];
			$last   = count( $scopes ) - 1;

			if ( in_array( $tag, self::PARAGRAPH_SCOPE, true ) ) {
				if ( ! $is_end ) {
					$scopes[] = [];
				} elseif ( $last > 0 ) {
					array_pop( $scopes );
				}
			} elseif ( in_array( $tag, self::FORMATS, true ) ) {
				if ( ! $is_end ) {
					$scopes[ $last ][ $tag ][] = $index;
				} elseif ( [] !== ( $scopes[ $last ][ $tag ] ?? [] ) ) {
					$found[ array_pop( $scopes[ $last ][ $tag ] ) ] = true;
				}
			}
		}

		return $found;
	}

	/**
	 * Rewrites the end tag of an inline element that started before the
	 * paragraph it ends in. Browsers keep the paragraph open there, so the
	 * text after the tag stays in it. The PHP parser ends the paragraph.
	 *
	 * A text format, such as `<strong>`, ends before the paragraph and starts
	 * again in it, as in browsers, with the other inline elements in it. For an
	 * element that is not in such a format, the end tag moves behind the
	 * paragraph.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function late_inline_ends( string $html ): string {
		if ( ! str_contains( strtolower( $html ), '<p' ) ) {
			return $html;
		}

		$tokens = preg_split( self::TAG_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE );

		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		// The open elements, as their tags and the indexes of their start tags.
		$open    = [];
		$indexes = [];

		// End tags to write behind the paragraph, by the index of their start tag.
		$late = [];

		// The tags to write before and after a token.
		$before = [];
		$after  = [];

		// Closes the open elements from a position on, and returns the end tags to write for it.
		$close = function ( int $position ) use ( &$open, &$indexes, &$late ): string {
			$closed = array_splice( $open, $position );
			$ends   = [] !== $late && in_array( 'p', $closed, true ) ? '</p>' . implode( '', $late ) : '';
			$late   = '' !== $ends ? [] : $late;

			array_splice( $indexes, $position );

			return $ends;
		};

		foreach ( $tokens as $index => $token ) {
			$is_tag = 1 === $index % 2 && 1 === preg_match( '#^<(/?)([a-z][^\s/>]*)#i', $token, $matches );
			$tag    = $is_tag ? strtolower( $matches[2] ) : '';

			if ( in_array( $tag, [ '', 'script', 'style' ], true ) || ( 'hr' !== $tag && in_array( $tag, self::VOID_ELEMENTS, true ) ) ) {
				continue;
			}

			$paragraph = self::last_index( $open, 'p' );

			if ( '/' !== $matches[1] ) {
				$is_block  = in_array( $tag, self::BLOCK_ELEMENTS, true );
				$is_closed = $is_block && null !== $paragraph && [] === array_intersect( array_slice( $open, $paragraph ), self::PARAGRAPH_SCOPE );

				$before[ $index ] = $is_closed ? $close( $paragraph ) : '';

				if ( 'hr' !== $tag ) {
					$open[]    = $tag;
					$indexes[] = $index;
				}

				continue;
			}

			$start = self::last_index( $open, $tag );

			if ( null === $start ) {
				continue;
			}

			$is_late = null !== $paragraph && $start < $paragraph;

			if ( $is_late && in_array( $tag, self::PLAIN_INLINE, true ) ) {
				$late[ $indexes[ $start ] ] = $token;
				$tokens[ $index ]           = '';

				array_splice( $open, $start, 1 );
				array_splice( $indexes, $start, 1 );
				continue;
			}

			if ( $is_late && in_array( $tag, self::FORMATS, true ) ) {
				$first = $indexes[ $start ];
				$begin = $indexes[ $paragraph ];

				// The inline elements in the format, before the paragraph: still open, and with a late end tag.
				$is_inner = fn( int $at ) => $at > $first && $at < $begin;
				$is_plain = fn( int $position ) => $position > $start && $position < $paragraph && in_array( $open[ $position ], self::PLAIN_INLINE, true );
				$kept     = array_filter( array_keys( $open ), $is_plain );
				$outer    = array_map( fn( int $position ) => $indexes[ $position ], $kept );
				$ended    = array_filter( array_keys( $late ), $is_inner );

				sort( $ended );

				$moved = [ ...$outer, $first, ...$ended ];
				$text  = implode( '', array_diff_key( array_slice( $tokens, $first, $begin - $first, true ), array_flip( $moved ) ) ) . $before[ $begin ];
				$again = array_map( fn( int $at ) => $tokens[ $at ], $moved );

				if ( '' === trim( $text ) ) {
					// The format has no text before the paragraph, so it moves into it.
					foreach ( $moved as $at ) {
						$tokens[ $at ] = '';
					}
				} else {
					$inner = [ ...$outer, ...$ended ];

					rsort( $inner );

					$before[ $begin ] .= implode( '', array_map( fn( int $at ) => '</' . strtolower( substr( $tokens[ $at ], 1, strcspn( $tokens[ $at ], " \t\r\n/>", 1 ) ) ) . '>', $inner ) ) . $token;

					$again = array_map( fn( string $start_tag ) => $this->without_id( $start_tag ), $again );
				}

				// The formats that ended in this paragraph before this one are inside it.
				$after[ $begin ] = implode( '', $again ) . ( $after[ $begin ] ?? '' );

				$late = array_diff_key( $late, array_flip( $ended ) );

				// The elements that are still open are in the paragraph now.
				foreach ( array_reverse( $kept ) as $position ) {
					array_splice( $open, $paragraph + 1, 0, [ $open[ $position ] ] );
					array_splice( $indexes, $paragraph + 1, 0, [ $begin ] );
				}

				foreach ( [ ...array_reverse( $kept ), $start ] as $position ) {
					array_splice( $open, $position, 1 );
					array_splice( $indexes, $position, 1 );
				}

				continue;
			}

			$ends = $close( $start );

			$tokens[ $index ] = 'p' === $tag && '' !== $ends ? $ends : $ends . $token;
		}

		foreach ( $tokens as $index => $token ) {
			$tokens[ $index ] = ( $before[ $index ] ?? '' ) . $token . ( $after[ $index ] ?? '' );
		}

		return implode( '', $tokens ) . $close( 0 );
	}

	/**
	 * Returns a start tag without its ID and name, which a link uses as an
	 * anchor.
	 *
	 * @param string $tag Start tag.
	 * @return string
	 */
	private function without_id( string $tag ): string {
		$processor = new WP_HTML_Tag_Processor( $tag );

		if ( $processor->next_tag() ) {
			$processor->remove_attribute( 'id' );
			$processor->remove_attribute( 'name' );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Returns the index of the last item of a list with a value, or null.
	 *
	 * @param string[] $items Items.
	 * @param string   $value Value.
	 * @return int|null
	 */
	private static function last_index( array $items, string $value ): ?int {
		$indexes = array_keys( $items, $value, true );

		return [] === $indexes ? null : end( $indexes );
	}

	/**
	 * Replaces an element's children with HTML.
	 *
	 * @param DOMElement $node Element.
	 * @param string     $html HTML.
	 * @return void
	 */
	private function replace_children( DOMElement $node, string $html ): void {
		while ( $node->firstChild ) {
			$node->removeChild( $node->firstChild );
		}

		foreach ( $this->children( $this->load( $html ) ) as $child ) {
			$node->appendChild( $node->ownerDocument->importNode( $child, true ) );
		}
	}

	/**
	 * Returns a node's children as an array, safe to change while looping.
	 *
	 * @param DOMNode $node Node.
	 * @return DOMNode[]
	 */
	private function children( DOMNode $node ): array {
		return $node->hasChildNodes() ? iterator_to_array( $node->childNodes ) : [];
	}

	/**
	 * Returns a node's HTML, written the way a browser serializes it. `<` and
	 * `>` in an attribute are encoded, because `wptexturize()` ends a tag at
	 * the first `>`.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function outer_html( DOMNode $node ): string {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$parent = $node->parentNode ? $this->tag( $node->parentNode ) : '';

			return in_array( $parent, [ 'script', 'style', 'iframe', 'noscript', 'xmp' ], true )
				? $node->textContent
				: str_replace( [ '&', "\u{00a0}", '<', '>' ], [ '&amp;', '&nbsp;', '&lt;', '&gt;' ], $node->textContent );
		}

		if ( XML_COMMENT_NODE === $node->nodeType ) {
			return '<!--' . $node->textContent . '-->';
		}

		if ( XML_CDATA_SECTION_NODE === $node->nodeType ) {
			return $node->textContent;
		}

		if ( ! $node instanceof DOMElement ) {
			return '';
		}

		$tag  = $this->tag( $node );
		$html = '<' . $tag;

		foreach ( $node->attributes as $attribute ) {
			$html .= ' ' . $attribute->name . '="' . str_replace( [ '&', "\u{00a0}", '"', '<', '>' ], [ '&amp;', '&nbsp;', '&quot;', '&lt;', '&gt;' ], $attribute->value ) . '"';
		}

		$html .= '>';

		if ( in_array( $tag, self::VOID_ELEMENTS, true ) ) {
			return $html;
		}

		return $html . $this->inner_html( $node ) . '</' . $tag . '>';
	}

	/**
	 * Returns the HTML inside an element.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function inner_html( DOMNode $node ): string {
		$html = '';

		foreach ( $this->children( $node ) as $child ) {
			$html .= $this->outer_html( $child );
		}

		return $html;
	}

	/**
	 * Returns an element's lowercase tag name.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function tag( DOMNode $node ): string {
		return strtolower( $node->nodeName );
	}

	/**
	 * Returns a node's first child element.
	 *
	 * @param DOMNode $node Node.
	 * @return DOMElement|null
	 */
	private function first_element( DOMNode $node ): ?DOMElement {
		foreach ( $this->children( $node ) as $child ) {
			if ( $child instanceof DOMElement ) {
				return $child;
			}
		}

		return null;
	}

	/**
	 * Returns an element's class names.
	 *
	 * @param DOMElement|null $node Element.
	 * @return string[]
	 */
	private function classes( ?DOMElement $node ): array {
		return $node instanceof DOMElement ? array_values( array_filter( preg_split( '/\s+/', trim( $node->getAttribute( 'class' ) ) ) ) ) : [];
	}

	/**
	 * Returns the first descendant with a tag name.
	 *
	 * @param DOMElement $node Element.
	 * @param string     $tag  Tag name.
	 * @return DOMElement|null
	 */
	private function first( DOMElement $node, string $tag ): ?DOMElement {
		$found = $node->getElementsByTagName( $tag )->item( 0 );

		return $found instanceof DOMElement ? $found : null;
	}

	/**
	 * Returns the node or its nearest ancestor with one of the tag names,
	 * inside the document body.
	 *
	 * @param DOMNode  $node Node.
	 * @param string[] $tags Tag names.
	 * @return DOMElement|null
	 */
	private function closest( DOMNode $node, array $tags ): ?DOMElement {
		$current = $node;

		while ( $current instanceof DOMElement ) {
			$tag = $this->tag( $current );

			if ( 'body' === $tag ) {
				return null;
			}

			if ( in_array( $tag, $tags, true ) ) {
				return $current;
			}

			$current = $current->parentNode;
		}

		return null;
	}

	/**
	 * Returns the previous sibling element.
	 *
	 * @param DOMNode $node Node.
	 * @return DOMElement|null
	 */
	private function previous_element( DOMNode $node ): ?DOMElement {
		for ( $sibling = $node->previousSibling; null !== $sibling; $sibling = $sibling->previousSibling ) {
			if ( $sibling instanceof DOMElement ) {
				return $sibling;
			}
		}

		return null;
	}

	/**
	 * Returns how many child elements a node has.
	 *
	 * @param DOMNode $node Node.
	 * @return int
	 */
	private function element_count( DOMNode $node ): int {
		return count( array_filter( $this->children( $node ), fn( DOMNode $child ) => $child instanceof DOMElement ) );
	}

	/**
	 * Returns the text of a node's own text children.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function shallow_text( DOMNode $node ): string {
		$text = '';

		foreach ( $this->children( $node ) as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType ) {
				$text .= $child->textContent;
			}
		}

		return $text;
	}

	/**
	 * Whether a text node holds only white space.
	 *
	 * @param DOMNode $node Text node.
	 * @return bool
	 */
	private function is_empty_node( DOMNode $node ): bool {
		return 1 === preg_match( '/^[ \f\n\r\t\v\x{00a0}]*$/u', (string) $node->nodeValue );
	}

	/**
	 * Whether a node is a comment or a text node with only white space.
	 *
	 * @param DOMNode $node Node.
	 * @return bool
	 */
	private function is_blank( DOMNode $node ): bool {
		if ( XML_COMMENT_NODE === $node->nodeType ) {
			return true;
		}

		$text = trim( $node->textContent );

		return XML_TEXT_NODE === $node->nodeType && '' === $text;
	}

	/**
	 * Trims white space, non-breaking spaces included.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function js_trim( string $text ): string {
		return preg_replace( '/^[\s\x{00a0}\x{feff}]+|[\s\x{00a0}\x{feff}]+$/u', '', $text ) ?? $text;
	}

	/**
	 * Returns the text alignment in an element's inline style.
	 *
	 * @param DOMElement $node Element.
	 * @return string
	 */
	private function text_align( DOMElement $node ): string {
		$found = 1 === preg_match( '/(?:^|;)\s*text-align\s*:\s*([a-z-]+)/i', $node->getAttribute( 'style' ), $matches );

		return $found ? strtolower( $matches[1] ) : '';
	}

	/**
	 * Returns a pixel dimension from a bare number, or null.
	 *
	 * @param string $value Attribute value.
	 * @return string|null
	 */
	private function pixels( string $value ): ?string {
		$is_number = 1 === preg_match( '/^\d+$/', $value );

		return $is_number ? $value . 'px' : null;
	}

	/**
	 * Returns a width attribute in percent, or null for another value.
	 *
	 * @param string $value Attribute value.
	 * @return string|null
	 */
	private function percent( string $value ): ?string {
		$is_percent = 1 === preg_match( '/^\d+(?:\.\d+)?%$/', $value );

		return $is_percent && (float) $value > 0 ? $value : null;
	}

	/**
	 * Returns an aspect ratio as JavaScript prints the division.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string
	 */
	private function ratio( int $width, int $height ): string {
		return Html::number( $width / $height );
	}

	/**
	 * Returns the block specs for the HTML of a classed `<div>`.
	 *
	 * @param string $html HTML.
	 * @return array[]
	 */
	private function nested_specs( string $html ): array {
		++$this->depth;

		try {
			return $this->specs( $html );
		} finally {
			--$this->depth;
		}
	}

	/**
	 * Returns the Group spec for a classed `<div>`, with its ID as anchor and
	 * its inline styles as block attributes. A `<div>` with other attributes,
	 * such as `data-*`, becomes a Custom HTML block, so the attributes stay.
	 *
	 * @param DOMElement $node Element.
	 * @return array
	 */
	private function group_spec( DOMElement $node ): array {
		foreach ( $node->attributes as $attribute ) {
			if ( ! in_array( $attribute->name, [ 'class', 'id', 'style' ], true ) ) {
				return Spec::block( 'core/html', [ 'content' => $this->outer_html( $node ) ] );
			}
		}

		$attributes = [
			'className' => $node->getAttribute( 'class' ),
			'anchor'    => $node->getAttribute( 'id' ),
			'layout'    => [ 'type' => 'default' ],
		];

		$group_align = $this->text_align( $node );

		if ( '' !== $group_align ) {
			$this->note( 'dropped inline style: text-align' );
		}

		return Spec::block(
			'core/group',
			self::merge( $attributes, $this->style_attributes( $node->getAttribute( 'style' ), false ) ),
			$this->nested_specs( $this->inner_html( $node ) )
		);
	}

	/**
	 * Splits HTML at the serialized blocks it holds at the top level. Returns
	 * the pieces in order, each `[ 'html' => … ]` or `[ 'markup' => … ]`, or
	 * null when the HTML holds no block delimiter or its delimiters do not
	 * pair up.
	 *
	 * @param string $html HTML.
	 * @return array<array{html?: string, markup?: string}>|null
	 */
	private function block_segments( string $html ): ?array {
		$found = preg_match_all( self::BLOCK_DELIMITER, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		if ( ! $found ) {
			return null;
		}

		$segments = [];
		$stack    = [];
		$offset   = 0;
		$start    = 0;

		foreach ( $matches as $match ) {
			[ $delimiter, $position ] = $match[0];

			$end       = $position + strlen( $delimiter );
			$namespace = '' !== $match['namespace'][0] ? $match['namespace'][0] : 'core/';
			$name      = $namespace . $match['name'][0];
			$is_closer = '' !== ( $match['closer'][0] ?? '' );
			$is_void   = '' !== ( $match['void'][0] ?? '' );

			if ( $is_closer ) {
				$open = end( $stack );

				if ( $open !== $name ) {
					return null;
				}

				array_pop( $stack );

				if ( [] === $stack ) {
					$segments[] = [ 'markup' => $this->unwrap_delimiters( substr( $html, $start, $end - $start ) ) ];
					$offset     = $end;
				}

				continue;
			}

			if ( [] === $stack ) {
				$segments[] = [ 'html' => substr( $html, $offset, $position - $offset ) ];
				$start      = $position;
			}

			if ( $is_void ) {
				if ( [] === $stack ) {
					$segments[] = [ 'markup' => $delimiter ];
					$offset     = $end;
				}

				continue;
			}

			$stack[] = $name;
		}

		if ( [] !== $stack ) {
			return null;
		}

		$segments[] = [ 'html' => substr( $html, $offset ) ];

		return $segments;
	}

	/**
	 * Removes the paragraph tags that `wpautop()` writes around block
	 * delimiters: a paragraph end right after an opening delimiter, and a
	 * paragraph start right before a closing delimiter.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	private function unwrap_delimiters( string $markup ): string {
		preg_match_all( self::BLOCK_DELIMITER, $markup, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		$result      = '';
		$offset      = 0;
		$after_start = false;

		foreach ( $matches as $match ) {
			[ $delimiter, $position ] = $match[0];

			$is_closer = '' !== ( $match['closer'][0] ?? '' );
			$is_void   = '' !== ( $match['void'][0] ?? '' );
			$between   = substr( $markup, $offset, $position - $offset );

			if ( $after_start ) {
				$between = preg_replace( '#^(\s*)</p>#i', '$1', $between ) ?? $between;
			}

			if ( $is_closer ) {
				$between = preg_replace( '#<p>(\s*)$#i', '$1', $between ) ?? $between;
			}

			$result     .= $between . $delimiter;
			$offset      = $position + strlen( $delimiter );
			$after_start = ! $is_closer && ! $is_void;
		}

		return $result . substr( $markup, $offset );
	}

	/**
	 * Starts a paragraph when a paragraph end comes before any paragraph
	 * start: the text before it is the rest of a paragraph that a block
	 * split.
	 *
	 * @param string $html HTML after a block.
	 * @return string
	 */
	private function reopen_paragraph( string $html ): string {
		$has_end = 1 === preg_match( '#</p\s*>#i', $html, $end, PREG_OFFSET_CAPTURE );

		if ( ! $has_end ) {
			return $html;
		}

		$has_start = 1 === preg_match( '#<p[\s>]#i', $html, $start, PREG_OFFSET_CAPTURE );

		if ( $has_start && $start[0][1] < $end[0][1] ) {
			return $html;
		}

		return '<p>' . $html;
	}

	/**
	 * Returns the block specs for HTML split at serialized blocks: the blocks
	 * stay as they are, and the HTML around them is converted.
	 *
	 * `wpautop()` writes a paragraph start and a line break before a block,
	 * and a line break and a paragraph end after it. These go, so they leave
	 * no empty paragraph and no line break at the end of a paragraph. Text
	 * after a block that ends a paragraph gets its own paragraph.
	 *
	 * @param array<array{html?: string, markup?: string}> $segments Pieces from `block_segments()`.
	 * @return array[]
	 */
	private function segment_specs( array $segments ): array {
		$specs = [];
		$last  = count( $segments ) - 1;

		foreach ( $segments as $index => $segment ) {
			if ( isset( $segment['markup'] ) ) {
				$specs[] = Spec::markup( $segment['markup'] );
				continue;
			}

			$html = $segment['html'];

			if ( $index < $last ) {
				$html = preg_replace( '#(?:\s|<br\s*/?>|<p(?:\s[^>]*)?>)+$#i', '', $html ) ?? $html;
			}

			if ( $index > 0 ) {
				$html = $this->reopen_paragraph( preg_replace( '#^(?:\s|</p\s*>|<br\s*/?>)+#i', '', $html ) ?? $html );
			}

			$trimmed = trim( $html );

			if ( '' !== $trimmed ) {
				array_push( $specs, ...$this->specs( $html ) );
			}
		}

		return $specs;
	}

	/**
	 * Translates the classes of inline elements, and unwraps the `<span>`s
	 * left without attributes. Block elements keep theirs: their blocks
	 * translate them as class names.
	 *
	 * A line break that starts the loose text of a container shows an empty
	 * line. It keeps its span, because `normalise()` drops a bare one there.
	 *
	 * @param DOMElement $body Body.
	 * @return void
	 */
	private function inline_classes( DOMElement $body ): void {
		foreach ( iterator_to_array( $body->getElementsByTagName( '*' ) ) as $element ) {
			if ( ! $element instanceof DOMElement || ! $element->hasAttribute( 'class' ) || ! in_array( $this->tag( $element ), self::PHRASING, true ) ) {
				continue;
			}

			$classes = $this->classes->element( $element->getAttribute( 'class' ) );

			if ( '' !== $classes ) {
				$element->setAttribute( 'class', $classes );
				continue;
			}

			$element->removeAttribute( 'class' );

			$element_tag = $this->tag( $element );

			if ( 'span' === $element_tag && 0 === $element->attributes->length ) {
				$break = $this->leading_break( $element );

				while ( $element->lastChild && $element->lastChild !== $break ) {
					$element->parentNode->insertBefore( $element->lastChild, $element->nextSibling );
				}

				if ( null === $break ) {
					$element->parentNode->removeChild( $element );
				}
			}
		}
	}

	/**
	 * Splits each inline element at the top level of a container that is
	 * around paragraphs: the element goes into each paragraph, and into the
	 * text of the other blocks in it. A paragraph cannot hold another one. The
	 * paragraphs in a media element are its fallback, so it stays whole.
	 *
	 * @param DOMElement $container Container.
	 * @return void
	 */
	private function split_inline( DOMElement $container ): void {
		foreach ( $this->children( $container ) as $node ) {
			if ( ! $node instanceof DOMElement || ! $this->is_inline_text( $node ) || 0 === $node->getElementsByTagName( 'p' )->length ) {
				continue;
			}

			$this->split_inline( $node );

			$wrapper = $node->cloneNode( false );

			if ( $wrapper instanceof DOMElement ) {
				$this->wrap_text( $node, $wrapper );
			}

			while ( $node->firstChild ) {
				$container->insertBefore( $node->firstChild, $node );
			}

			$container->removeChild( $node );
		}
	}

	/**
	 * Puts a copy of an inline element around each run of text and inline
	 * elements in a container and its blocks. The ID goes on the first copy.
	 *
	 * @param DOMElement $container Container.
	 * @param DOMElement $wrapper   Inline element without children.
	 * @return void
	 */
	private function wrap_text( DOMElement $container, DOMElement $wrapper ): void {
		$copy = null;

		foreach ( $this->children( $container ) as $node ) {
			$is_block = $node instanceof DOMElement && in_array( $this->tag( $node ), [ ...self::BLOCK_ELEMENTS, ...self::PARTS, 'center' ], true );

			if ( $is_block ) {
				$copy = null;

				$this->wrap_text( $node, $wrapper );
				continue;
			}

			$is_marker = XML_COMMENT_NODE === $node->nodeType && null !== $this->comment_marker( $node );

			if ( $is_marker || ( null === $copy && $this->is_blank( $node ) ) ) {
				$copy = null;
				continue;
			}

			if ( null === $copy ) {
				$copy = $container->insertBefore( $wrapper->cloneNode( false ), $node );

				$wrapper->removeAttribute( 'id' );
			}

			$copy->appendChild( $node );
		}
	}

	/**
	 * Whether an element is inline and holds text, and not a media element
	 * with its fallback.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function is_inline_text( DOMElement $node ): bool {
		return in_array( $this->tag( $node ), array_diff( [ ...self::PHRASING, ...self::TEXT_ELEMENTS ], self::MEDIA_ELEMENTS ), true );
	}

	/**
	 * Returns the line break at the start of a `<span>` that starts the loose
	 * text of a `<div>` or of the body, or null.
	 *
	 * @param DOMElement $span Span.
	 * @return DOMElement|null
	 */
	private function leading_break( DOMElement $span ): ?DOMElement {
		$first = $span->firstChild;

		if ( ! $first instanceof DOMElement || 'br' !== $this->tag( $first ) || ! in_array( $this->tag( $span->parentNode ), [ 'body', 'div' ], true ) ) {
			return null;
		}

		for ( $previous = $span->previousSibling; $previous; $previous = $previous->previousSibling ) {
			if ( ! $this->is_blank( $previous ) ) {
				return null;
			}
		}

		return $first;
	}

	/**
	 * Whether a node has no inline content beside it: its siblings are block
	 * elements or blank text.
	 *
	 * @param DOMNode $node Node.
	 * @return bool
	 */
	private function is_alone( DOMNode $node ): bool {
		foreach ( [ 'previousSibling', 'nextSibling' ] as $direction ) {
			$sibling = $node->$direction;

			while ( $sibling instanceof DOMNode && $this->is_blank( $sibling ) ) {
				$sibling = $sibling->$direction;
			}

			$is_block = $sibling instanceof DOMElement && in_array( $this->tag( $sibling ), self::BLOCK_ELEMENTS, true );

			if ( $sibling instanceof DOMNode && ! $is_block ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Replaces the top-level `more` and `nextpage` comments, bare or inside a
	 * paragraph, with `wp-block` elements that `transform()` turns into
	 * blocks. A paragraph splits at the comment. Other comments in a split
	 * paragraph are dropped. A `noteaser` comment after a `more` comment
	 * becomes its `data-no-teaser` attribute.
	 *
	 * @param DOMElement $body Body.
	 * @return void
	 */
	private function convert_comments( DOMElement $body ): void {
		$this->remove_comments( $body );

		foreach ( $this->children( $body ) as $node ) {
			if ( null === $node->parentNode ) {
				continue;
			}

			$node_tag = $node instanceof DOMElement ? $this->tag( $node ) : '';

			if ( XML_COMMENT_NODE === $node->nodeType ) {
				$nodes = [ $node ];
			} elseif ( 'p' === $node_tag ) {
				$nodes = $this->children( $node );
			} else {
				continue;
			}

			$pieces = $this->split_at_markers( $node, $nodes );

			if ( null === $pieces ) {
				continue;
			}

			foreach ( $pieces as $piece ) {
				$node->parentNode->insertBefore( $piece, $node );
			}

			$node->parentNode->removeChild( $node );
		}
	}

	/**
	 * Splits the content of a top-level comment or paragraph at its `more` and
	 * `nextpage` comments. Returns the `wp-block` elements and the paragraphs
	 * around them, without the other comments and without empty paragraphs, or
	 * null when the content holds no such comment.
	 *
	 * @param DOMNode   $node  Top-level node.
	 * @param DOMNode[] $nodes Child nodes of a paragraph, or the comment itself.
	 * @return DOMNode[]|null
	 */
	private function split_at_markers( DOMNode $node, array $nodes ): ?array {
		$count   = count( $nodes );
		$pieces  = [];
		$segment = [];
		$found   = false;

		for ( $index = 0; $index < $count; $index++ ) {
			$child  = $nodes[ $index ];
			$marker = $this->comment_marker( $child );

			if ( XML_COMMENT_NODE !== $child->nodeType ) {
				$segment[] = $child;
				continue;
			}

			if ( null === $marker || 'noteaser' === $marker['kind'] ) {
				continue;
			}

			$found = true;

			array_push( $pieces, ...$this->paragraph_piece( $node, $segment ) );
			$segment = [];

			$element = $node->ownerDocument->createElement( 'wp-block' );
			$element->setAttribute( 'data-block', 'more' === $marker['kind'] ? 'core/more' : 'core/nextpage' );

			if ( 'more' === $marker['kind'] ) {
				if ( '' !== $marker['text'] ) {
					$element->setAttribute( 'data-custom-text', $marker['text'] );
				}

				$this->read_no_teaser( $node, $nodes, $index, $element );
			}

			$pieces[] = $element;
		}

		if ( ! $found ) {
			return null;
		}

		array_push( $pieces, ...$this->paragraph_piece( $node, $segment ) );

		return $pieces;
	}

	/**
	 * Marks a `more` element when a `noteaser` comment follows it: anywhere
	 * later in the same paragraph, or as a later top-level node, which this
	 * removes.
	 *
	 * @param DOMNode   $node    Top-level node.
	 * @param DOMNode[] $nodes   Nodes being split.
	 * @param int       $index   Index of the `more` comment.
	 * @param DOMNode   $element The `wp-block` element for `more`.
	 * @return void
	 */
	private function read_no_teaser( DOMNode $node, array $nodes, int $index, DOMNode $element ): void {
		$count = count( $nodes );

		for ( $next = $index + 1; $next < $count; $next++ ) {
			$marker = $this->comment_marker( $nodes[ $next ] );

			if ( null !== $marker && 'noteaser' === $marker['kind'] ) {
				$element->setAttribute( 'data-no-teaser', 'true' );

				return;
			}
		}

		$following = $node->nextSibling;

		while ( $following instanceof DOMNode ) {
			$following_comment = $this->lone_comment( $following );
			$following_marker  = $following_comment instanceof DOMNode ? $this->comment_marker( $following_comment ) : null;
			$after             = $following->nextSibling;

			if ( null !== $following_marker && 'noteaser' === $following_marker['kind'] ) {
				$element->setAttribute( 'data-no-teaser', 'true' );
				$following->parentNode->removeChild( $following );

				return;
			}

			$following = $after;
		}
	}

	/**
	 * Removes every comment except the `more`, `nextpage` and `noteaser`
	 * comments that sit at the top level or directly in a top-level
	 * paragraph. A block delimiter never stays in rich-text content.
	 *
	 * @param DOMElement $body Body.
	 * @return void
	 */
	private function remove_comments( DOMElement $body ): void {
		$xpath = new DOMXPath( $body->ownerDocument );

		foreach ( iterator_to_array( $xpath->query( './/comment()', $body ) ) as $comment ) {
			$parent    = $comment->parentNode;
			$is_marker = null !== $this->comment_marker( $comment );
			$is_top    = $parent === $body || ( $parent instanceof DOMElement && 'p' === $this->tag( $parent ) && $parent->parentNode === $body );

			if ( ! $is_marker || ! $is_top ) {
				$parent->removeChild( $comment );
			}
		}
	}

	/**
	 * Returns a paragraph that holds nodes, with the attributes of the
	 * paragraph they came from, or no paragraph when the nodes hold only
	 * blank text and line breaks.
	 *
	 * @param DOMNode   $source Top-level node the nodes came from.
	 * @param DOMNode[] $nodes  Nodes.
	 * @return DOMElement[]
	 */
	private function paragraph_piece( DOMNode $source, array $nodes ): array {
		$has_content = false;

		foreach ( $nodes as $node ) {
			$is_break = $node instanceof DOMElement && 'br' === $this->tag( $node );

			if ( ! $is_break && ( ! $node instanceof DOMText || ! $this->is_empty_node( $node ) ) ) {
				$has_content = true;
			}
		}

		if ( ! $has_content ) {
			return [];
		}

		$paragraph = $source->ownerDocument->createElement( 'p' );

		if ( $source instanceof DOMElement ) {
			foreach ( $source->attributes as $attribute ) {
				$paragraph->setAttribute( $attribute->name, $attribute->value );
			}
		}

		foreach ( $nodes as $node ) {
			$paragraph->appendChild( $node );
		}

		return [ $paragraph ];
	}

	/**
	 * Returns the comment a node stands for: the node itself, or the only
	 * comment in a paragraph that holds nothing else but blank text.
	 *
	 * @param DOMNode $node Node.
	 * @return DOMNode|null
	 */
	private function lone_comment( DOMNode $node ): ?DOMNode {
		if ( XML_COMMENT_NODE === $node->nodeType ) {
			return $node;
		}

		$node_tag = $node instanceof DOMElement ? $this->tag( $node ) : '';

		if ( 'p' !== $node_tag ) {
			return null;
		}

		$found = null;

		foreach ( $this->children( $node ) as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType && $this->is_empty_node( $child ) ) {
				continue;
			}

			if ( XML_COMMENT_NODE !== $child->nodeType || null !== $found ) {
				return null;
			}

			$found = $child;
		}

		return $found;
	}

	/**
	 * Reads a comment that becomes a block: `more` with
	 * optional text, `nextpage`, or the `noteaser` that follows `more`.
	 *
	 * @param DOMNode $node Node.
	 * @return array{kind: string, text: string}|null Null for any other node.
	 */
	private function comment_marker( DOMNode $node ): ?array {
		if ( XML_COMMENT_NODE !== $node->nodeType ) {
			return null;
		}

		$data    = trim( $node->textContent );
		$is_more = 1 === preg_match( '/^more(?:\s+(.*))?$/s', $data, $matches );

		if ( 'nextpage' === $data || 'noteaser' === $data ) {
			return [
				'kind' => $data,
				'text' => '',
			];
		}

		if ( $is_more ) {
			return [
				'kind' => 'more',
				'text' => trim( $matches[1] ?? '' ),
			];
		}

		return null;
	}
}
