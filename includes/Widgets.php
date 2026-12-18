<?php

namespace S3S\WP\DiviMigration;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a widget area into block specs, for a template part.
 *
 * Text widgets (core and Black Studio TinyMCE) become their HTML as blocks,
 * Search and Custom HTML widgets become their block counterparts, Block
 * widgets keep their blocks, and any other widget becomes a Legacy Widget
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
	 * Returns block specs for a widget area.
	 *
	 * @param string   $area_id Widget area ID, such as `sidebar-1`.
	 * @param string[] $notes   Receives a note for each widget that needs a check.
	 * @return array[]|WP_Error Block specs, or an error when the area is not found or has no widgets.
	 */
	public static function to_specs( string $area_id, array &$notes = [] ): array|WP_Error {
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
			array_push( $specs, ...self::widget_specs( (string) $widget_id, $notes ) );
		}

		return $specs;
	}

	/**
	 * Returns block specs for one widget.
	 *
	 * @param string   $widget_id Widget ID, such as `text-3`.
	 * @param string[] $notes     Receives a note for each widget that needs a check.
	 * @return array[]
	 */
	private static function widget_specs( string $widget_id, array &$notes ): array {
		$matched = preg_match( '/^(.+)-(\d+)$/', $widget_id, $matches );
		$id_base = 1 === $matched ? $matches[1] : $widget_id;

		$instance = [];

		if ( 1 === $matched ) {
			$instances = get_option( 'widget_' . $id_base, [] );
			$instance  = is_array( $instances ) && is_array( $instances[ (int) $matches[2] ] ?? null ) ? $instances[ (int) $matches[2] ] : [];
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
