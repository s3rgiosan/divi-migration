<?php

namespace S3S\WP\DiviMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Holds back the save hooks of the WPML plugins while a post is saved.
 *
 * On each save, WPML copies featured images, media and terms to the
 * translations, and updates the content of the translations when the process ends. A change
 * of the markup needs none of this, and a reset cannot undo it.
 */
class WpmlHooks {

	/**
	 * Hooks that run while a post is saved. WordPress sets the categories of
	 * the post again on each save, which runs `set_object_terms`. The hooks
	 * with the post type in their name come from names().
	 */
	const HOOKS = [ 'set_object_terms', 'edit_post', 'save_post', 'wp_insert_post', 'wp_after_insert_post' ];

	/**
	 * Matches the path of a file in a WPML plugin folder.
	 */
	const PATH_PATTERN = '#/(?:sitepress-multilingual-cms|wpml-[^/]+)/#';

	/**
	 * Removes the WPML callbacks from the save hooks.
	 *
	 * @param string $post_type Post type of the saved post.
	 * @return array<int, array{hook: string, callback: callable, priority: int, args: int}> Removed callbacks, for restore().
	 */
	public static function remove( string $post_type ): array {
		global $wp_filter;

		$removed = [];

		foreach ( self::names( $post_type ) as $hook ) {
			foreach ( $wp_filter[ $hook ]->callbacks ?? [] as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( self::is_wpml( $callback['function'] ) ) {
						$removed[] = [
							'hook'     => $hook,
							'callback' => $callback['function'],
							'priority' => (int) $priority,
							'args'     => (int) $callback['accepted_args'],
						];
					}
				}
			}
		}

		foreach ( $removed as $item ) {
			remove_filter( $item['hook'], $item['callback'], $item['priority'] );
		}

		return $removed;
	}

	/**
	 * Puts back the callbacks that remove() removed.
	 *
	 * @param array<int, array{hook: string, callback: callable, priority: int, args: int}> $removed Removed callbacks.
	 * @return void
	 */
	public static function restore( array $removed ): void {
		foreach ( $removed as $item ) {
			add_filter( $item['hook'], $item['callback'], $item['priority'], $item['args'] );
		}
	}

	/**
	 * Returns the names of the save hooks for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	private static function names( string $post_type ): array {
		return [ ...self::HOOKS, 'edit_post_' . $post_type, 'save_post_' . $post_type ];
	}

	/**
	 * Whether the code of a callback is in a WPML plugin folder.
	 *
	 * @param mixed $callback Callback.
	 * @return bool
	 */
	private static function is_wpml( mixed $callback ): bool {
		try {
			if ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}

			if ( is_array( $callback ) ) {
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_object( $callback ) && ! $callback instanceof \Closure ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				$reflection = new \ReflectionFunction( $callback );
			}
		} catch ( \ReflectionException ) {
			return false;
		}

		return 1 === preg_match( self::PATH_PATTERN, wp_normalize_path( (string) $reflection->getFileName() ) );
	}
}
