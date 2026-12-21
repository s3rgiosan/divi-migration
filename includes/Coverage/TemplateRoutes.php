<?php

namespace S3S\WP\DiviMigration\Coverage;

use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Finds a URL where each Theme Builder layout shows.
 *
 * Divi's live Theme Builder (the published `et_theme_builder` post) lists
 * its templates. Each enabled `et_template` post points to a header, body
 * and footer layout, and lists the conditions where it applies (`_et_use_on`).
 * The URL of a template is the first URL that one of its conditions
 * matches, from the published content. The default template applies where
 * no other template does: its URL is the 404 page, then the search results,
 * then the home page, the first that no other template claims.
 *
 * Divi picks one template per request by condition priority. A template's
 * URL can match a condition of a template with a higher priority too, so
 * check that the route shows the layout.
 */
class TemplateRoutes {

	/**
	 * Theme Builder layout post types.
	 */
	const LAYOUT_TYPES = [ 'et_header_layout', 'et_body_layout', 'et_footer_layout' ];

	/**
	 * Layout areas of a template, each with its `_et_<area>_layout_id` and
	 * `_et_<area>_layout_enabled` meta.
	 */
	const AREAS = [ 'header', 'body', 'footer' ];

	/**
	 * Path of the 404 route: a path that no content uses.
	 */
	const NOT_FOUND_PATH = '/divi-migration-route-not-found/';

	/**
	 * Search term of the search route.
	 */
	const SEARCH_TERM = 'lorem';

	/**
	 * Returns the URL of each layout of each enabled live template. A layout
	 * of a template without a URL, or of a disabled template, has an empty
	 * URL and a note that says why.
	 *
	 * @return array<int, array{layout: int, url: string, note: string}>
	 */
	public function routes(): array {
		$templates = $this->templates();
		$claimed   = [];

		foreach ( $templates as $template ) {
			if ( $template['enabled'] && ! $template['default'] ) {
				$claimed = array_merge( $claimed, $template['use_on'] );
			}
		}

		$routes = [];

		foreach ( $templates as $template ) {
			[ $url, $note ] = $this->template_url( $template, $claimed );

			foreach ( $template['layouts'] as $layout ) {
				$routes[] = [
					'layout' => $layout,
					'url'    => $url,
					'note'   => $note,
				];
			}
		}

		return $routes;
	}

	/**
	 * Returns the URL of a condition, or an empty string when no published
	 * content matches it or the condition is not known. A singular
	 * condition picks the most recent published post without a password
	 * that the template does not exclude.
	 *
	 * @param string   $condition Condition, such as `singular:post_type:post:all`.
	 * @param string[] $excluded  The template's `_et_exclude_from` conditions.
	 * @return string
	 */
	public function url( string $condition, array $excluded = [] ): string {
		$parts = explode( ':', $condition );

		switch ( $parts[0] ) {
			case 'homepage':
				return home_url( '/' );

			case 'search':
				return add_query_arg( 's', self::SEARCH_TERM, home_url( '/' ) );

			case '404':
				return home_url( self::NOT_FOUND_PATH );

			case 'singular':
				return $this->singular_url( $parts, $excluded );

			case 'archive':
				return $this->archive_url( $parts );
		}

		return '';
	}

	/**
	 * Returns the URL of a singular condition.
	 *
	 * @param string[] $parts    Condition parts.
	 * @param string[] $excluded Excluded conditions.
	 * @return string
	 */
	private function singular_url( array $parts, array $excluded ): string {
		$post_type = $parts[2] ?? '';
		$args      = [];

		if ( 'post_type' === $parts[1] && 'all' === ( $parts[3] ?? '' ) ) {
			$args = [ 'post_type' => $post_type ];
		} elseif ( 'post_type' === $parts[1] && 'id' === ( $parts[3] ?? '' ) ) {
			$args = [
				'post_type' => $post_type,
				'p'         => (int) ( $parts[4] ?? 0 ),
			];
		} elseif ( 'post_type' === $parts[1] && 'children' === ( $parts[3] ?? '' ) ) {
			$args = [
				'post_type'   => $post_type,
				'post_parent' => (int) ( $parts[5] ?? 0 ),
			];
		} elseif ( 'taxonomy' === $parts[1] && 'term' === ( $parts[3] ?? '' ) ) {
			$args = [
				'post_type' => 'any',
				'tax_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One query per template condition.
					[
						'taxonomy' => $post_type,
						'terms'    => [ (int) ( $parts[5] ?? 0 ) ],
					],
				],
			];
		}

		if ( [] === $args ) {
			return '';
		}

		$ids = get_posts(
			array_merge(
				[
					'post_status'      => 'publish',
					'has_password'     => false,
					'numberposts'      => 20,
					'orderby'          => 'date',
					'order'            => 'DESC',
					'fields'           => 'ids',
					'suppress_filters' => true,
				],
				$args
			)
		);

		$page_for_posts = (int) get_option( 'page_for_posts' );

		foreach ( $ids as $id ) {
			$id = (int) $id;

			if ( $id === $page_for_posts || in_array( implode( ':', [ 'singular', 'post_type', (string) get_post_type( $id ), 'id', (string) $id ] ), $excluded, true ) ) {
				continue;
			}

			$url = get_permalink( $id );

			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Returns the URL of an archive condition. The posts archive needs a
	 * posts page: with posts on the front page, Divi treats the front page
	 * as the home page.
	 *
	 * @param string[] $parts Condition parts.
	 * @return string
	 */
	private function archive_url( array $parts ): string {
		$type = $parts[1] ?? '';
		$url  = '';

		if ( 'post_type' === $type ) {
			$post_type = $parts[2] ?? '';

			if ( 'post' === $post_type && ( 'page' !== get_option( 'show_on_front' ) || 0 === (int) get_option( 'page_for_posts' ) ) ) {
				return '';
			}

			$url = get_post_type_archive_link( $post_type );
		} elseif ( 'taxonomy' === $type && 'term' === ( $parts[3] ?? '' ) ) {
			$url = get_term_link( (int) ( $parts[5] ?? 0 ), $parts[2] ?? '' );
		} elseif ( 'taxonomy' === $type && 'all' === ( $parts[3] ?? '' ) ) {
			$url = $this->first_term_url( $parts[2] ?? '' );
		} elseif ( 'user' === $type && 'id' === ( $parts[2] ?? '' ) ) {
			$url = get_author_posts_url( (int) ( $parts[3] ?? 0 ) );
		} elseif ( 'user' === $type && 'all' === ( $parts[2] ?? '' ) ) {
			$latest = $this->latest_post();
			$url    = null === $latest ? '' : get_author_posts_url( (int) $latest->post_author );
		} elseif ( 'date' === $type || 'all' === $type ) {
			$latest = $this->latest_post();
			$url    = null === $latest ? '' : get_year_link( (int) substr( $latest->post_date, 0, 4 ) );
		}

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Returns the URL of the first term of a taxonomy that has posts.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private function first_term_url( string $taxonomy ): string {
		$terms = get_terms(
			[
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => 1,
			]
		);

		if ( ! is_array( $terms ) || ! ( ( $terms[0] ?? null ) instanceof WP_Term ) ) {
			return '';
		}

		$url = get_term_link( $terms[0] );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Returns the most recent published post of the `post` post type.
	 *
	 * @return \WP_Post|null
	 */
	private function latest_post(): ?\WP_Post {
		$posts = get_posts(
			[
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			]
		);

		$post = $posts[0] ?? null;

		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * Returns a template's URL and the note that names the template and the
	 * condition, or why the template has no URL.
	 *
	 * @param array{id: int, default: bool, enabled: bool, use_on: string[], exclude_from: string[], layouts: int[]} $template Template.
	 * @param string[]                                                                                               $claimed  Conditions of the other enabled templates.
	 * @return array{0: string, 1: string}
	 */
	private function template_url( array $template, array $claimed ): array {
		if ( ! $template['enabled'] ) {
			return [ '', sprintf( 'template %d is disabled', $template['id'] ) ];
		}

		$conditions = $template['use_on'];

		if ( $template['default'] ) {
			$conditions = array_values( array_diff( [ '404', 'search', 'homepage' ], $claimed ) );
		}

		foreach ( $conditions as $condition ) {
			$url = $this->url( $condition, $template['exclude_from'] );

			if ( '' !== $url ) {
				return [ $url, sprintf( 'template %d: %s', $template['id'], $template['default'] ? 'default, ' . $condition : $condition ) ];
			}
		}

		return [ '', sprintf( 'template %d: no published content matches %s', $template['id'], [] === $conditions ? 'its conditions' : implode( ', ', $conditions ) ) ];
	}

	/**
	 * Returns the templates of the live Theme Builder, with their enabled
	 * layouts. Divi reads the template IDs from the backup option that it
	 * writes while it saves the templates, otherwise from the Theme Builder
	 * post's `_et_template` meta.
	 *
	 * @return array<int, array{id: int, default: bool, enabled: bool, use_on: string[], exclude_from: string[], layouts: int[]}>
	 */
	private function templates(): array {
		$builders = get_posts(
			[
				'post_type'        => 'et_theme_builder',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			]
		);

		$builder = (int) ( $builders[0] ?? 0 );

		if ( 0 === $builder ) {
			return [];
		}

		$ids = get_option( 'et_tb_templates_backup_' . $builder, false );
		$ids = false === $ids ? get_post_meta( $builder, '_et_template', false ) : $ids;
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : [];

		$templates = [];

		foreach ( $ids as $id ) {
			if ( 'et_template' !== get_post_type( $id ) ) {
				continue;
			}

			$layouts = [];

			foreach ( self::AREAS as $area ) {
				$layout = (int) get_post_meta( $id, '_et_' . $area . '_layout_id', true );

				if ( $layout > 0 && '1' === get_post_meta( $id, '_et_' . $area . '_layout_enabled', true ) ) {
					$layouts[] = $layout;
				}
			}

			$templates[] = [
				'id'           => $id,
				'default'      => '1' === get_post_meta( $id, '_et_default', true ),
				'enabled'      => '1' === get_post_meta( $id, '_et_enabled', true ),
				'use_on'       => self::strings( get_post_meta( $id, '_et_use_on', false ) ),
				'exclude_from' => self::strings( get_post_meta( $id, '_et_exclude_from', false ) ),
				'layouts'      => $layouts,
			];
		}

		return $templates;
	}

	/**
	 * Returns the string values of a meta list.
	 *
	 * @param mixed $values Meta values.
	 * @return string[]
	 */
	private static function strings( mixed $values ): array {
		return array_values( array_filter( is_array( $values ) ? $values : [], 'is_string' ) );
	}
}
