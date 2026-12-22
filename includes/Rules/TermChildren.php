<?php

namespace S3S\WP\DiviMigration\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the child terms to a list of term IDs.
 *
 * A Divi module that filters posts by term uses the default of a tax query,
 * which includes the posts of child terms. The Query Loop block includes
 * only the listed terms, so a converted query lists the children too.
 */
final class TermChildren {

	/**
	 * Returns the term IDs followed by the IDs of all their child terms, at
	 * every depth.
	 *
	 * While the taxonomy is registered, the children come from WordPress, and
	 * a taxonomy that is not hierarchical has none. Without the taxonomy, as
	 * after Divi is gone, the children come from the parents stored in the
	 * database.
	 *
	 * @param int[]  $ids      Term IDs.
	 * @param string $taxonomy Taxonomy of the terms.
	 * @return int[]
	 */
	public static function add( array $ids, string $taxonomy ): array {
		if ( [] === $ids ) {
			return [];
		}

		$all = $ids;

		if ( taxonomy_exists( $taxonomy ) ) {
			if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
				return $ids;
			}

			foreach ( $ids as $id ) {
				$children = get_term_children( $id, $taxonomy );

				if ( is_array( $children ) ) {
					array_push( $all, ...array_map( 'intval', $children ) );
				}
			}
		} else {
			$parents = self::stored_parents( $taxonomy );

			foreach ( $ids as $id ) {
				array_push( $all, ...self::descendants( $id, $parents ) );
			}
		}

		return array_values( array_unique( $all ) );
	}

	/**
	 * Returns the parent of each term of a taxonomy that has one, as the
	 * database stores it.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, int> Parent IDs keyed by term ID.
	 */
	private static function stored_parents( string $taxonomy ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the taxonomy is not registered, so no term API reads it.
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, parent FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND parent > 0", $taxonomy ), ARRAY_A );
		$parents = [];

		foreach ( (array) $rows as $row ) {
			$parents[ (int) $row['term_id'] ] = (int) $row['parent'];
		}

		return $parents;
	}

	/**
	 * Returns the IDs of a term's children at every depth.
	 *
	 * @param int             $id      Term ID.
	 * @param array<int, int> $parents Parent IDs keyed by term ID.
	 * @return int[]
	 */
	private static function descendants( int $id, array $parents ): array {
		$found = [];
		$queue = [ $id ];

		while ( [] !== $queue ) {
			$parent = array_shift( $queue );

			foreach ( array_keys( $parents, $parent, true ) as $child ) {
				if ( $child !== $id && ! in_array( $child, $found, true ) ) {
					$found[] = $child;
					$queue[] = $child;
				}
			}
		}

		return $found;
	}
}
