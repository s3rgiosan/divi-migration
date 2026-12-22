<?php

namespace S3S\WP\DiviMigration\Shortcodes;

use S3S\WP\DiviMigration\Serializer\ShortcodeReplacement;
use S3S\WP\DiviMigration\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the WooCommerce page shortcodes with the content that WooCommerce
 * writes for the pages of a new store, for the map's `woocommerce: blocks`
 * mode.
 *
 * The cart and checkout shortcodes become the Cart and Checkout blocks, with
 * the markup of `WC_Install::get_cart_block_content()` and
 * `get_checkout_block_content()`, so the blocks match the WooCommerce
 * version of the site. The account shortcode goes in a Shortcode block, as
 * WooCommerce writes it: no block shows the account pages.
 */
class WooCommerce implements ShortcodeReplacement {

	/**
	 * The `WC_Install` method that returns the block markup, per shortcode tag.
	 */
	const CONTENT_METHODS = [
		'woocommerce_cart'     => 'get_cart_block_content',
		'woocommerce_checkout' => 'get_checkout_block_content',
	];

	/**
	 * The account shortcode tag.
	 */
	const ACCOUNT = 'woocommerce_my_account';

	/**
	 * Notes for the conversion report.
	 *
	 * @var string[]
	 */
	private array $notes = [];

	/**
	 * Constructor.
	 *
	 * @param \Closure|null $content Returns the block markup for a shortcode tag, or null. Default: `block_content()`.
	 */
	public function __construct( private ?\Closure $content = null ) {}

	/**
	 * {@inheritDoc}
	 */
	public function tags(): array {
		return [ ...array_keys( self::CONTENT_METHODS ), self::ACCOUNT ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function specs( string $tag, array $attrs ): ?array {
		if ( self::ACCOUNT === $tag ) {
			return [ Spec::markup( '<!-- wp:shortcode -->' . self::shortcode( $tag, $attrs ) . '<!-- /wp:shortcode -->' ) ];
		}

		$markup = null !== $this->content ? ( $this->content )( $tag ) : self::block_content( $tag );

		if ( ! is_string( $markup ) || '' === $markup ) {
			$this->notes[] = sprintf( '%s kept: WooCommerce is not active', $tag );
			return null;
		}

		if ( [] !== $attrs ) {
			$this->notes[] = sprintf( '%s attributes not kept: %s', $tag, implode( ', ', array_map( 'strval', array_keys( $attrs ) ) ) );
		}

		return [ Spec::markup( $markup ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function notes(): array {
		$notes       = $this->notes;
		$this->notes = [];

		return $notes;
	}

	/**
	 * Returns the text of a shortcode with its attributes.
	 *
	 * @param string $tag   Shortcode tag.
	 * @param array  $attrs Shortcode attributes, as `shortcode_parse_atts()` returns them.
	 * @return string
	 */
	private static function shortcode( string $tag, array $attrs ): string {
		$parts = [ $tag ];

		foreach ( $attrs as $name => $value ) {
			$parts[] = is_int( $name ) ? (string) $value : sprintf( '%s="%s"', $name, str_replace( '"', '&quot;', (string) $value ) );
		}

		return '[' . implode( ' ', $parts ) . ']';
	}

	/**
	 * Returns the block markup that WooCommerce writes for the page of a
	 * shortcode, or null when WooCommerce is not active or has no such
	 * method.
	 *
	 * @param string $tag Shortcode tag.
	 * @return string|null
	 */
	public static function block_content( string $tag ): ?string {
		$method = self::CONTENT_METHODS[ $tag ] ?? null;

		if ( null === $method || ! class_exists( 'WC_Install' ) || ! method_exists( 'WC_Install', $method ) ) {
			return null;
		}

		// The method is protected: WooCommerce calls it only when it creates the store pages.
		$markup = ( new \ReflectionMethod( 'WC_Install', $method ) )->invoke( null );

		return is_string( $markup ) && str_contains( $markup, '<!-- wp:woocommerce/' ) ? $markup : null;
	}
}
