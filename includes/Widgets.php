<?php

namespace S3S\WP\DiviMigration;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a widget area into block specs, for a template part.
 *
 * Text widgets (core and Black Studio TinyMCE) become their HTML as blocks,
 * Search and Custom HTML widgets become their block counterparts, Block
 * widgets keep their blocks, Widgetify Divi Layouts widgets become the
 * blocks of their Divi layout, and any other widget becomes a Legacy Widget
 * block. Widget titles become headings.
 */
class Widgets {

	/**
	 * Widget types whose HTML converts to blocks, mapped to the instance key
	 * that holds the HTML.
	 */
	const TEXT_WIDGETS = [
		'text'                 => 'text',
		'black-studio-tinymce' => 'text',
		'custom_html'          => 'content',
	];

	/**
	 * Heading level for widget titles.
	 */
	const TITLE_LEVEL = 4;

	/**
	 * Type of the Widgetify Divi Layouts widget, which shows the content of
	 * a Divi layout.
	 */
	const LAYOUT_WIDGET = 'widgetify-divi-layouts-layout';

	/**
	 * Returns block specs for a widget area.
	 *
	 * @param string         $area_id   Widget area ID, such as `sidebar-1`.
	 * @param string[]       $notes     Receives a note for each widget that needs a check.
	 * @param Converter|null $converter Converter for the Divi content of layout widgets. Its report gets the notes of that content. By default, a converter without a map and without synced patterns.
	 * @return array[]|WP_Error Block specs, or an error when the area is not found or has no widgets.
	 */
	public static function to_specs( string $area_id, array &$notes = [], ?Converter $converter = null ): array|WP_Error {
		$areas = wp_get_sidebars_widgets();

		if ( ! is_array( $areas[ $area_id ] ?? null ) ) {
			return new WP_Error( 's3s_divi_migration_widget_area', sprintf( 'Widget area %s not found.', $area_id ) );
		}

		$widgets = $areas[ $area_id ];

		if ( [] === $widgets ) {
			return new WP_Error( 's3s_divi_migration_widget_area', sprintf( 'Widget area %s has no widgets.', $area_id ) );
		}

		$specs = [];

		foreach ( $widgets as $widget_id ) {
			array_push( $specs, ...self::widget_specs( (string) $widget_id, $notes, $converter ) );
		}

		return $specs;
	}

	/**
	 * Returns block specs for one widget.
	 *
	 * @param string         $widget_id Widget ID, such as `text-3`.
	 * @param string[]       $notes     Receives a note for each widget that needs a check.
	 * @param Converter|null $converter Converter for the Divi content of layout widgets.
	 * @return array[]
	 */
	private static function widget_specs( string $widget_id, array &$notes, ?Converter &$converter ): array {
		$matched = preg_match( '/^(.+)-(\d+)$/', $widget_id, $matches );
		$id_base = 1 === $matched ? $matches[1] : $widget_id;

		$instance = [];

		if ( 1 === $matched ) {
			$instances = get_option( 'widget_' . $id_base, [] );
			$instance  = is_array( $instances ) && is_array( $instances[ (int) $matches[2] ] ?? null ) ? $instances[ (int) $matches[2] ] : [];
		}

		$layout = [];

		if ( self::LAYOUT_WIDGET === $id_base ) {
			$layout = self::layout_specs( $widget_id, $instance, $notes, $converter );

			// The widget prints nothing when its layout is missing or empty.
			if ( [] === $layout ) {
				return [];
			}
		}

		$specs = [];
		$title = trim( (string) ( $instance['title'] ?? '' ) );

		if ( '' !== $title ) {
			$specs[] = Spec::block(
				'core/heading',
				[
					'level'     => self::TITLE_LEVEL,
					'content'   => esc_html( $title ),
					'className' => 'widget-title',
				]
			);
		}

		if ( isset( self::TEXT_WIDGETS[ $id_base ] ) ) {
			$html = trim( (string) ( $instance[ self::TEXT_WIDGETS[ $id_base ] ] ?? '' ) );

			if ( '' !== $html ) {
				$specs[] = 'custom_html' === $id_base
					? Spec::block( 'core/html', [ 'content' => $html ] )
					: Spec::raw( wpautop( $html ) );
			}
		} elseif ( 'search' === $id_base ) {
			// WordPress's own "Search" string, so the label and the button
			// show in the site language in the editor and on the front end.
			// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WordPress's own string, in WordPress's translations.
			$search = __( 'Search', 'default' );

			$specs[] = Spec::block(
				'core/search',
				[
					'label'      => $search,
					'showLabel'  => false,
					'buttonText' => $search,
				]
			);
		} elseif ( self::LAYOUT_WIDGET === $id_base ) {
			array_push( $specs, ...$layout );
		} elseif ( 'block' === $id_base ) {
			$content = trim( (string) ( $instance['content'] ?? '' ) );

			if ( '' !== $content ) {
				$specs[] = Spec::markup( $content );
			}
		} else {
			$specs[] = self::legacy_widget( $widget_id, $id_base, $instance, $notes );
		}

		return [
			Spec::block(
				'core/group',
				[
					'className' => 'widget widget-' . $id_base,
					'layout'    => [ 'type' => 'default' ],
				],
				$specs
			),
		];
	}

	/**
	 * Returns the block specs of a Widgetify Divi Layouts widget: the Divi
	 * content of its layout, converted as post content is.
	 *
	 * For a layout that `convert` already converted, the conversion reads
	 * the backup of its Divi content. The widget has no title setting.
	 *
	 * @param string         $widget_id Widget ID.
	 * @param array          $instance  Widget settings.
	 * @param string[]       $notes     Receives a note when the layout is missing or empty.
	 * @param Converter|null $converter Converter; created without a map and without synced patterns when null.
	 * @return array[] Block specs, or an empty list when the layout is missing or empty.
	 */
	private static function layout_specs( string $widget_id, array $instance, array &$notes, ?Converter &$converter ): array {
		$layout_id = $instance['layout_id'] ?? '';
		$layout    = is_numeric( $layout_id ) ? get_post( (int) $layout_id ) : null;

		if ( ! $layout instanceof \WP_Post || '' === trim( Content::source( $layout ) ) ) {
			$notes[] = sprintf( 'Widget %s not converted: Divi layout %s not found or empty.', $widget_id, is_scalar( $layout_id ) && '' !== (string) $layout_id ? (string) $layout_id : '(none)' );

			return [];
		}

		if ( null === $converter ) {
			$converter = Converter::create();

			// Template parts hold no database IDs.
			$converter->sync_globals = false;
		}

		return $converter->convert_post( $layout );
	}

	/**
	 * Returns the Legacy Widget block spec for a widget.
	 *
	 * A widget of a registered multi-instance type keeps its type and its
	 * settings in the block, so the block does not depend on a widget area.
	 * Any other widget keeps its ID, which renders only on a site that has
	 * the widget in an area of the active theme.
	 *
	 * @param string   $widget_id Widget ID.
	 * @param string   $id_base   Widget type.
	 * @param array    $instance  Widget settings.
	 * @param string[] $notes     Receives a note for the widget.
	 * @return array
	 */
	private static function legacy_widget( string $widget_id, string $id_base, array $instance, array &$notes ): array {
		global $wp_widget_factory;

		$is_multi = $wp_widget_factory instanceof \WP_Widget_Factory && '' !== $wp_widget_factory->get_widget_key( $id_base );

		if ( ! $is_multi ) {
			$notes[] = sprintf( 'Widget %s renders only where it is in a widget area of the active theme.', $widget_id );

			return Spec::block( 'core/legacy-widget', [ 'id' => $widget_id ] );
		}

		// The block renders the encoded settings only when the hash matches.
		// The hash depends on the salts of this site.
		$serialized = serialize( $instance ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The format core uses for Legacy Widget settings.

		$notes[] = sprintf( 'Widget %s renders only on this site: its settings are signed with the salts of this site.', $widget_id );

		return Spec::block(
			'core/legacy-widget',
			[
				'idBase'   => $id_base,
				'instance' => [
					'encoded' => base64_encode( $serialized ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The format core uses for Legacy Widget settings.
					'hash'    => wp_hash( $serialized ),
				],
			]
		);
	}
}
