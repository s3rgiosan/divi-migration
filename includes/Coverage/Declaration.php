<?php

namespace S3S\WP\DiviMigration\Coverage;

defined( 'ABSPATH' ) || exit;

/**
 * The Divi settings of one module type that the converter reads, and how.
 *
 * A setting family is the base name of an attribute, such as
 * `background_color`. Divi keeps responsive, hover and sticky values in
 * attributes with a suffix (`background_color_tablet`,
 * `background_color__hover`), and each of these variants has its own status.
 * A family name that ends with `*` matches every family that starts with the
 * text before it.
 *
 * A variant that is not declared is `ignored`, except the variants that only
 * switch other values on (`last_edited`, `hover_enabled`,
 * `sticky_enabled`), which are `ignored-meta`.
 */
class Declaration {

	/**
	 * The converter writes the setting into the blocks.
	 */
	const HANDLED = 'handled';

	/**
	 * The converter writes some values of the setting only.
	 */
	const PARTIAL = 'partial';

	/**
	 * The converter does not write the setting, and notes it in its report.
	 */
	const NOTED = 'noted';

	/**
	 * A builder setting that does not change how the module looks.
	 */
	const IGNORED_META = 'ignored-meta';

	/**
	 * The converter does not read the setting.
	 */
	const IGNORED = 'ignored';

	/**
	 * The desktop value only.
	 */
	const DESKTOP = [ 'desktop' ];

	/**
	 * The desktop, tablet and phone values.
	 */
	const RESPONSIVE = [ 'desktop', 'tablet', 'phone' ];

	/**
	 * Every variant, in report order.
	 */
	const VARIANTS = [ 'desktop', 'tablet', 'phone', 'last_edited', 'hover', 'hover_enabled', 'sticky', 'sticky_enabled' ];

	/**
	 * Variants that switch other values on and have no value of their own.
	 */
	const SWITCHES = [ 'last_edited', 'hover_enabled', 'sticky_enabled' ];

	/**
	 * Attribute suffixes per variant, longest first.
	 */
	const SUFFIXES = [
		'__hover_enabled'  => 'hover_enabled',
		'__sticky_enabled' => 'sticky_enabled',
		'_last_edited'     => 'last_edited',
		'__hover'          => 'hover',
		'__sticky'         => 'sticky',
		'_tablet'          => 'tablet',
		'_phone'           => 'phone',
	];

	/**
	 * Builder settings that every module can have and that do not change how
	 * it looks: the builder version, the marks of the builder that saved the
	 * module, the list of dynamic values, global color links, the hover and
	 * sticky tabs of the builder, and the builder's lock, collapse and layout
	 * state.
	 */
	const BUILDER_META = [ '_builder_version', '_dynamic_attributes', 'fb_built', 'bb_built', 'global_colors_info', 'hover_enabled', 'sticky_enabled', 'locked', 'collapsed', 'global_parent', 'theme_builder_area', 'template_type', 'specialty_columns' ];

	/**
	 * Status and note per variant, keyed by family.
	 *
	 * @var array<string, array<string, array{status: string, note: string}>>
	 */
	private array $families = [];

	/**
	 * Splits an attribute name into its family and variant.
	 *
	 * @param string $attribute Attribute name, such as `custom_padding_tablet`.
	 * @return array{0: string, 1: string} Family and variant, such as `[ 'custom_padding', 'tablet' ]`.
	 */
	public static function split( string $attribute ): array {
		foreach ( self::SUFFIXES as $suffix => $variant ) {
			$family = substr( $attribute, 0, -strlen( $suffix ) );

			if ( str_ends_with( $attribute, $suffix ) && '' !== $family ) {
				return [ $family, $variant ];
			}
		}

		return [ $attribute, 'desktop' ];
	}

	/**
	 * Declares families as handled.
	 *
	 * @param string[] $families Setting families.
	 * @param string[] $variants Variants the converter reads.
	 * @param string   $note     What the report says about them.
	 * @return static
	 */
	public function handled( array $families, array $variants = self::DESKTOP, string $note = '' ): static {
		return $this->set( self::HANDLED, $families, $variants, $note );
	}

	/**
	 * Declares families whose values the converter writes in part.
	 *
	 * @param string[] $families Setting families.
	 * @param string[] $variants Variants the converter reads.
	 * @param string   $note     Which values are lost.
	 * @return static
	 */
	public function partial( array $families, array $variants = self::DESKTOP, string $note = '' ): static {
		return $this->set( self::PARTIAL, $families, $variants, $note );
	}

	/**
	 * Declares families that the converter notes in its report as not converted.
	 *
	 * @param string[] $families Setting families.
	 * @param string   $note     The converter's note.
	 * @param string[] $variants Variants whose value makes the note.
	 * @return static
	 */
	public function noted( array $families, string $note, array $variants = self::DESKTOP ): static {
		return $this->set( self::NOTED, $families, $variants, $note );
	}

	/**
	 * Declares families as builder settings without a visual effect, in
	 * every variant.
	 *
	 * @param string[] $families Setting families.
	 * @param string   $note     Why they have no effect.
	 * @return static
	 */
	public function meta( array $families, string $note = '' ): static {
		return $this->set( self::IGNORED_META, $families, self::VARIANTS, $note );
	}

	/**
	 * Declares families that the converter does not read, to say why in
	 * the report.
	 *
	 * @param string[] $families Setting families.
	 * @param string   $note     Why they are not read.
	 * @param string[] $variants Variants that are not read.
	 * @return static
	 */
	public function ignored( array $families, string $note, array $variants = self::RESPONSIVE ): static {
		return $this->set( self::IGNORED, $families, $variants, $note );
	}

	/**
	 * Adds the declarations of another declaration. Its statuses win.
	 *
	 * @param Declaration ...$others Declarations to add.
	 * @return static
	 */
	public function merge( Declaration ...$others ): static {
		foreach ( $others as $other ) {
			foreach ( $other->families as $family => $variants ) {
				$this->families[ $family ] = array_merge( $this->families[ $family ] ?? [], $variants );
			}
		}

		return $this;
	}

	/**
	 * Returns the status and note of a family's variant.
	 *
	 * @param string $family  Setting family.
	 * @param string $variant Variant, one of `VARIANTS`.
	 * @return array{status: string, note: string}
	 */
	public function status( string $family, string $variant ): array {
		$declared = $this->families[ $family ] ?? $this->pattern( $family );

		if ( isset( $declared[ $variant ] ) ) {
			return $declared[ $variant ];
		}

		return [
			'status' => in_array( $variant, self::SWITCHES, true ) ? self::IGNORED_META : self::IGNORED,
			'note'   => '',
		];
	}

	/**
	 * Returns the declared families.
	 *
	 * @return string[]
	 */
	public function families(): array {
		return array_keys( $this->families );
	}

	/**
	 * Sets the status of families' variants.
	 *
	 * @param string   $status   Status.
	 * @param string[] $families Setting families.
	 * @param string[] $variants Variants.
	 * @param string   $note     Note.
	 * @return static
	 */
	private function set( string $status, array $families, array $variants, string $note ): static {
		foreach ( $families as $family ) {
			foreach ( $variants as $variant ) {
				$this->families[ $family ][ $variant ] = [
					'status' => $status,
					'note'   => $note,
				];
			}
		}

		return $this;
	}

	/**
	 * Returns the declaration of the longest family pattern that matches a
	 * family, or an empty list.
	 *
	 * @param string $family Setting family.
	 * @return array<string, array{status: string, note: string}>
	 */
	private function pattern( string $family ): array {
		$match  = [];
		$length = 0;

		foreach ( $this->families as $name => $variants ) {
			$prefix        = substr( $name, 0, -1 );
			$prefix_length = strlen( $prefix );

			if ( str_ends_with( $name, '*' ) && str_starts_with( $family, $prefix ) && $prefix_length >= $length ) {
				$match  = $variants;
				$length = $prefix_length;
			}
		}

		return $match;
	}
}
