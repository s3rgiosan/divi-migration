<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the rule for the Post Type Archive module of Custom Modules for
 * Divi: a Query Loop of the module's post type.
 */
class PostTypeArchiveRuleTest extends WP_UnitTestCase {

	/**
	 * Removes the post type, the taxonomy and the hooks that a test added.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( taxonomy_exists( 'lorem_genre' ) ) {
			unregister_taxonomy( 'lorem_genre' );
		}

		if ( post_type_exists( 'lorem_book' ) ) {
			unregister_post_type( 'lorem_book' );
		}

		remove_all_actions( 'custom_modules_for_divi_post_type_archive_after_title' );
		remove_all_filters( 'custom_modules_for_divi_post_type_archive_image_width' );

		parent::tear_down();
	}

	/**
	 * Registers a public post type with a public hierarchical taxonomy.
	 *
	 * @return void
	 */
	private function register_books(): void {
		register_post_type( 'lorem_book', [ 'public' => true ] );
		register_taxonomy(
			'lorem_genre',
			'lorem_book',
			[
				'public'       => true,
				'hierarchical' => true,
			]
		);
	}

	/**
	 * Returns the blocks with a name, at any depth.
	 *
	 * @param array[] $specs Block specs.
	 * @param string  $name  Block name.
	 * @return array[]
	 */
	private function find( array $specs, string $name ): array {
		$found = [];

		foreach ( $specs as $spec ) {
			if ( ( $spec['name'] ?? '' ) === $name ) {
				$found[] = $spec;
			}

			array_push( $found, ...$this->find( $spec['innerBlocks'] ?? [], $name ) );
		}

		return $found;
	}

	/**
	 * The default module lists ten posts per page, each with its whole
	 * featured image and its linked title, with previous and next links.
	 * Without included taxonomies the posts show no terms.
	 *
	 * @return void
	 */
	public function test_default_list(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[post_type_archive][/post_type_archive]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/query', $specs[0]['name'] );
		$this->assertSame(
			[
				'perPage'  => 10,
				'postType' => 'post',
				'order'    => 'desc',
				'orderBy'  => 'date',
				'inherit'  => false,
			],
			$specs[0]['attributes']['query']
		);

		$template = $this->find( $specs, 'core/post-template' )[0];

		$this->assertSame( [ 'type' => 'default' ], $template['attributes']['layout'] );
		$this->assertSame( 'is-divi-portfolio', $template['attributes']['className'] );

		$card = $template['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( [ 'core/post-featured-image', 'core/post-title' ], array_column( $card, 'name' ) );
		$this->assertTrue( $card[0]['attributes']['isLink'] );
		$this->assertSame( 'large', $card[0]['attributes']['sizeSlug'] );
		$this->assertArrayNotHasKey( 'aspectRatio', $card[0]['attributes'] );
		$this->assertSame( 2, $card[1]['attributes']['level'] );
		$this->assertTrue( $card[1]['attributes']['isLink'] );
		$this->assertSame( '10px', $card[1]['attributes']['style']['spacing']['margin']['top'] );

		$pagination = $this->find( $specs, 'core/query-pagination' )[0];

		$this->assertSame( [ 'core/query-pagination-previous', 'core/query-pagination-next' ], array_column( $pagination['innerBlocks'], 'name' ) );
		$this->assertSame( [ 'post_type_archive' => [ 'converted' => 1 ] ], $converter->report() );
	}

	/**
	 * The grid layout has Divi's posts per row and cropped images. Included
	 * terms filter the query, IDs that are not terms of the taxonomy are
	 * dropped, and each post shows its terms of that taxonomy.
	 *
	 * @return void
	 */
	public function test_grid_with_included_terms(): void {
		$this->register_books();

		$first  = self::factory()->term->create( [ 'taxonomy' => 'lorem_genre' ] );
		$second = self::factory()->term->create( [ 'taxonomy' => 'lorem_genre' ] );
		$other  = self::factory()->category->create();

		$specs    = Converter::create()->convert_content( sprintf( '[post_type_archive fullwidth="off" post_type="lorem_book" posts_number="6" include_taxonomy_lorem_genre="%d,%d,%d" title_level="h3"][/post_type_archive]', $first, $other, $second ) );
		$query    = $specs[0]['attributes']['query'];
		$template = $this->find( $specs, 'core/post-template' )[0];
		$card     = $template['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( 'lorem_book', $query['postType'] );
		$this->assertSame( 6, $query['perPage'] );
		$this->assertSame( [ 'lorem_genre' => [ $first, $second ] ], $query['taxQuery'] );
		$this->assertSame(
			[
				'type'        => 'grid',
				'columnCount' => 4,
			],
			$template['attributes']['layout']
		);
		$this->assertSame( [ 'columnCount' => 3 ], $template['attributes']['style']['@tablet']['layout'] );
		$this->assertSame( [ 'core/post-featured-image', 'core/post-title', 'core/post-terms' ], array_column( $card, 'name' ) );
		$this->assertSame( '400/284', $card[0]['attributes']['aspectRatio'] );
		$this->assertSame( 3, $card[1]['attributes']['level'] );
		$this->assertSame( 'lorem_genre', $card[2]['attributes']['term'] );
		$this->assertSame( '0.4em', $card[2]['attributes']['style']['spacing']['margin']['top'] );
	}

	/**
	 * The posts per row follow the column that holds the module.
	 *
	 * @return void
	 */
	public function test_grid_follows_the_column_type(): void {
		$specs = Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="1_2"][post_type_archive fullwidth="off"][/post_type_archive][/et_pb_column][et_pb_column type="1_2"][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertSame( 2, $this->find( $specs, 'core/post-template' )[0]['attributes']['layout']['columnCount'] );
	}

	/**
	 * A taxonomy setting without a term of the taxonomy leaves the query
	 * unfiltered, and the report notes that the module shows no posts. The
	 * switches turn off the title, the terms and the pagination.
	 *
	 * @return void
	 */
	public function test_hidden_parts_and_missing_terms(): void {
		$this->register_books();

		$term      = self::factory()->term->create( [ 'taxonomy' => 'lorem_genre' ] );
		$converter = Converter::create();
		$specs     = $converter->convert_content( sprintf( '[post_type_archive post_type="lorem_book" include_taxonomy_lorem_genre="999999" include_taxonomy_category="" show_title="off" show_categories="off" show_pagination="off"][/post_type_archive][post_type_archive post_type="lorem_book" include_taxonomy_lorem_genre="%d" show_categories="off"][/post_type_archive]', $term ) );

		$this->assertArrayNotHasKey( 'taxQuery', $specs[0]['attributes']['query'] );
		$this->assertSame( [ 'core/post-featured-image' ], array_column( $this->find( [ $specs[0] ], 'core/group' )[0]['innerBlocks'], 'name' ) );
		$this->assertSame( [], $this->find( [ $specs[0] ], 'core/query-pagination' ) );
		$this->assertSame( 1, $converter->report()['post_type_archive']['not converted: include_taxonomy_lorem_genre lists no lorem_genre term, so the module shows no posts'] );

		$this->assertSame( [ 'lorem_genre' => [ $term ] ], $specs[1]['attributes']['query']['taxQuery'] );
		$this->assertSame( [], $this->find( [ $specs[1] ], 'core/post-terms' ) );
	}

	/**
	 * The report notes the module's hooks that code uses, a post type that
	 * is not registered and Divi's project post type.
	 *
	 * @return void
	 */
	public function test_report_notes(): void {
		$converter = Converter::create();
		$converter->convert_content( '[post_type_archive post_type="lorem_missing"][/post_type_archive]' );

		$this->assertArrayNotHasKey( 'needs the project post type: Divi registers it', $converter->report()['post_type_archive'] );
		$this->assertSame( 1, $converter->report()['post_type_archive']['needs the lorem_missing post type: it is not registered'] );

		add_action( 'custom_modules_for_divi_post_type_archive_after_title', '__return_null' );
		add_filter( 'custom_modules_for_divi_post_type_archive_image_width', fn() => 600 );

		$hooked = Converter::create();
		$hooked->convert_content( '[post_type_archive post_type="project" zoom_icon_color="#112233"][/post_type_archive]' );

		$report = $hooked->report()['post_type_archive'];

		$this->assertSame( 1, $report['not converted: output of the custom_modules_for_divi_post_type_archive_after_title action'] );
		$this->assertSame( 1, $report['not converted: image width of the custom_modules_for_divi_post_type_archive_image_width filter'] );
		$this->assertSame( 1, $report['needs the project post type: Divi registers it'] );
		$this->assertArrayNotHasKey( 'not converted: output of the custom_modules_for_divi_post_type_archive_before_content action', $report );
		$this->assertArrayHasKey( 'not converted: overlay icon and color', $report );
	}

	/**
	 * The Query Loop renders the posts of the post type with their titles.
	 *
	 * @return void
	 */
	public function test_query_renders_the_posts(): void {
		self::factory()->post->create(
			[
				'post_title'  => 'Lorem ipsum dolor',
				'post_status' => 'publish',
			]
		);

		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[post_type_archive posts_number="3"][/post_type_archive]' ) );

		$this->assertStringContainsString( '<!-- wp:query {"query":{"perPage":3,"postType":"post","order":"desc","orderBy":"date","inherit":false}} -->', $markup );

		$html = do_blocks( $markup );

		$this->assertStringContainsString( 'Lorem ipsum dolor', $html );
		$this->assertStringContainsString( 'is-divi-portfolio', $html );
	}

	/**
	 * A post type archive that includes a term of a hierarchical taxonomy
	 * also lists its child terms. A taxonomy that is not hierarchical adds
	 * none.
	 *
	 * @return void
	 */
	public function test_included_terms_add_child_terms(): void {
		$this->register_books();
		register_taxonomy( 'lorem_mood', 'lorem_book', [ 'public' => true ] );

		$parent = self::factory()->term->create( [ 'taxonomy' => 'lorem_genre' ] );
		$child  = self::factory()->term->create(
			[
				'taxonomy' => 'lorem_genre',
				'parent'   => $parent,
			]
		);
		$mood   = self::factory()->term->create( [ 'taxonomy' => 'lorem_mood' ] );

		$specs = Converter::create()->convert_content( sprintf( '[post_type_archive post_type="lorem_book" include_taxonomy_lorem_genre="%d" include_taxonomy_lorem_mood="%d"][/post_type_archive]', $parent, $mood ) );
		$query = $this->find( $specs, 'core/query' )[0]['attributes']['query'];

		unregister_taxonomy( 'lorem_mood' );

		$this->assertSame(
			[
				'lorem_genre' => [ $parent, $child ],
				'lorem_mood'  => [ $mood ],
			],
			$query['taxQuery']
		);
	}
}
