<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use WP_UnitTestCase;

/**
 * Tests the portfolio rule: a Query Loop of projects for the portfolio and
 * the filterable portfolio modules.
 */
class PortfolioRuleTest extends WP_UnitTestCase {

	/**
	 * Removes the project post type and taxonomy that a test registered.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( taxonomy_exists( 'project_category' ) ) {
			unregister_taxonomy( 'project_category' );
		}

		if ( post_type_exists( 'project' ) ) {
			unregister_post_type( 'project' );
		}

		parent::tear_down();
	}

	/**
	 * Registers the project post type and its category taxonomy, as Divi
	 * does.
	 *
	 * @return void
	 */
	private function register_projects(): void {
		register_post_type( 'project', [ 'public' => true ] );
		register_taxonomy(
			'project_category',
			'project',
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
	 * Converts a module inside the first of two columns.
	 *
	 * @param string $module Module shortcode.
	 * @param string $type   Column type.
	 * @param string $other  Type of the second column.
	 * @return array[]
	 */
	private function in_column( string $module, string $type, string $other ): array {
		return Converter::create()->convert_content( sprintf( '[et_pb_section][et_pb_row][et_pb_column type="%s"]%s[/et_pb_column][et_pb_column type="%s"][/et_pb_column][/et_pb_row][/et_pb_section]', $type, $module, $other ) );
	}

	/**
	 * The default full-width layout lists ten projects per page, each with
	 * its whole featured image, its linked title and its categories, and
	 * previous and next links. The report says the site needs the project
	 * post type.
	 *
	 * @return void
	 */
	public function test_fullwidth_layout(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_portfolio][/et_pb_portfolio]' );

		$this->assertCount( 1, $specs );
		$this->assertSame( 'core/query', $specs[0]['name'] );
		$this->assertSame(
			[
				'perPage'  => 10,
				'postType' => 'project',
				'order'    => 'desc',
				'orderBy'  => 'date',
				'inherit'  => false,
			],
			$specs[0]['attributes']['query']
		);

		$template = $this->find( $specs, 'core/post-template' )[0];

		$this->assertSame( [ 'type' => 'default' ], $template['attributes']['layout'] );

		$card = $template['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( [ 'core/post-featured-image', 'core/post-title', 'core/post-terms' ], array_column( $card, 'name' ) );
		$this->assertTrue( $card[0]['attributes']['isLink'] );
		$this->assertSame( 'large', $card[0]['attributes']['sizeSlug'] );
		$this->assertArrayNotHasKey( 'aspectRatio', $card[0]['attributes'] );
		$this->assertSame( 2, $card[1]['attributes']['level'] );
		$this->assertTrue( $card[1]['attributes']['isLink'] );
		$this->assertSame( '10px', $card[1]['attributes']['style']['spacing']['margin']['top'] );
		$this->assertSame( 'project_category', $card[2]['attributes']['term'] );

		$pagination = $this->find( $specs, 'core/query-pagination' )[0];

		$this->assertSame( [ 'core/query-pagination-previous', 'core/query-pagination-next' ], array_column( $pagination['innerBlocks'], 'name' ) );
		$this->assertSame( 1, $converter->report()['et_pb_portfolio']['needs the project post type and project_category taxonomy: Divi registers them'] );
	}

	/**
	 * The grid layout outside a column has four projects per row, three on
	 * tablets and one on phones, with cropped images. The title size comes
	 * from the theme kit, so the title has no font size of its own.
	 *
	 * @return void
	 */
	public function test_grid_layout(): void {
		$specs    = Converter::create()->convert_content( '[et_pb_portfolio fullwidth="off" posts_number="8" title_level="h3"][/et_pb_portfolio]' );
		$template = $this->find( $specs, 'core/post-template' )[0];

		$this->assertSame( 8, $specs[0]['attributes']['query']['perPage'] );
		$this->assertSame(
			[
				'type'        => 'grid',
				'columnCount' => 4,
			],
			$template['attributes']['layout']
		);
		$this->assertSame( [ 'columnCount' => 3 ], $template['attributes']['style']['@tablet']['layout'] );
		$this->assertSame( [ 'columnCount' => 1 ], $template['attributes']['style']['@mobile']['layout'] );
		$this->assertSame(
			[
				'top'  => '59.4px',
				'left' => '5.5%',
			],
			$template['attributes']['style']['spacing']['blockGap']
		);

		$card = $template['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( '400/284', $card[0]['attributes']['aspectRatio'] );
		$this->assertSame( 'aspect-ratio:400/284', safecss_filter_attr( 'aspect-ratio:400/284' ) );
		$this->assertSame( 3, $card[1]['attributes']['level'] );
		$this->assertArrayNotHasKey( 'typography', $card[1]['attributes']['style'] ?? [] );
	}

	/**
	 * When the Divi site changes the heading size, a grid project title gets
	 * 0.53 times that size, unless the module sets a title size. A list
	 * keeps the theme's size.
	 *
	 * @return void
	 */
	public function test_grid_title_follows_the_heading_size_option(): void {
		update_option( 'et_divi', [ 'body_header_size' => '24' ] );

		$title   = fn( string $content ) => $this->find( Converter::create()->convert_content( $content ), 'core/post-title' )[0]['attributes']['style'] ?? [];
		$presets = Converter::create()->presets;

		$this->assertSame( $presets->font_size( '12px' ), $title( '[et_pb_portfolio fullwidth="off"][/et_pb_portfolio]' )['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '12px' ), $title( '[et_pb_filterable_portfolio fullwidth="off"][/et_pb_filterable_portfolio]' )['typography']['fontSize'] );
		$this->assertSame( $presets->font_size( '22px' ), $title( '[et_pb_portfolio fullwidth="off" title_font_size="22px"][/et_pb_portfolio]' )['typography']['fontSize'] );
		$this->assertArrayNotHasKey( 'typography', $title( '[et_pb_portfolio][/et_pb_portfolio]' ) );

		// Divi's rule selects only h2.
		$this->assertArrayNotHasKey( 'typography', $title( '[et_pb_portfolio fullwidth="off" title_level="h3"][/et_pb_portfolio]' ) );
	}

	/**
	 * The projects per row follow the column that holds the module.
	 *
	 * @return void
	 */
	public function test_grid_follows_the_column_type(): void {
		$half = $this->find( $this->in_column( '[et_pb_portfolio fullwidth="off"][/et_pb_portfolio]', '1_2', '1_2' ), 'core/post-template' )[0];

		$this->assertSame( 2, $half['attributes']['layout']['columnCount'] );

		$third = $this->find( $this->in_column( '[et_pb_portfolio fullwidth="off"][/et_pb_portfolio]', '1_3', '2_3' ), 'core/post-template' )[0];

		$this->assertSame( 1, $third['attributes']['layout']['columnCount'] );
		$this->assertArrayNotHasKey( 'layout', $third['attributes']['style']['@mobile'] );
		$this->assertArrayNotHasKey( 'left', $third['attributes']['style']['spacing']['blockGap'] );
	}

	/**
	 * Included project categories filter the query. `all` leaves it
	 * unfiltered, and IDs that are not project categories are dropped.
	 *
	 * @return void
	 */
	public function test_included_categories(): void {
		$this->register_projects();

		$first  = self::factory()->term->create( [ 'taxonomy' => 'project_category' ] );
		$second = self::factory()->term->create( [ 'taxonomy' => 'project_category' ] );
		$other  = self::factory()->category->create();

		$query = Converter::create()->convert_content( sprintf( '[et_pb_portfolio include_categories="%d,%d,%d,current"][/et_pb_portfolio]', $first, $other, $second ) )[0]['attributes']['query'];

		$this->assertSame( [ 'project_category' => [ $first, $second ] ], $query['taxQuery'] );

		$all = Converter::create()->convert_content( sprintf( '[et_pb_portfolio include_categories="%d,all"][/et_pb_portfolio]', $first ) )[0]['attributes']['query'];

		$this->assertArrayNotHasKey( 'taxQuery', $all );
	}

	/**
	 * The child terms of an included project category follow it at every
	 * depth, as Divi's query includes their projects. Without the taxonomy,
	 * the children come from the stored parents.
	 *
	 * @return void
	 */
	public function test_included_categories_add_child_terms(): void {
		$this->register_projects();

		$parent     = self::factory()->term->create( [ 'taxonomy' => 'project_category' ] );
		$child      = self::factory()->term->create(
			[
				'taxonomy' => 'project_category',
				'parent'   => $parent,
			]
		);
		$grandchild = self::factory()->term->create(
			[
				'taxonomy' => 'project_category',
				'parent'   => $child,
			]
		);
		$other      = self::factory()->term->create( [ 'taxonomy' => 'project_category' ] );
		$content    = sprintf( '[et_pb_filterable_portfolio include_categories="%d,%d"][/et_pb_filterable_portfolio]', $other, $parent );

		$registered = Converter::create()->convert_content( $content )[0]['attributes']['query'];

		unregister_taxonomy( 'project_category' );

		$unregistered = Converter::create()->convert_content( $content )[0]['attributes']['query'];

		$this->assertSame( [ 'project_category' => [ $other, $parent, $child, $grandchild ] ], $registered['taxQuery'] );
		$this->assertSame( $registered['taxQuery'], $unregistered['taxQuery'] );
	}

	/**
	 * Without the taxonomy, as after Divi is gone, the IDs stay.
	 *
	 * @return void
	 */
	public function test_categories_without_the_taxonomy(): void {
		$query = Converter::create()->convert_content( '[et_pb_portfolio include_categories="12,15"][/et_pb_portfolio]' )[0]['attributes']['query'];

		$this->assertSame( [ 'project_category' => [ 12, 15 ] ], $query['taxQuery'] );
	}

	/**
	 * The filterable portfolio numbers its pages, and the report notes its
	 * category filter buttons.
	 *
	 * @return void
	 */
	public function test_filterable_portfolio(): void {
		$converter  = Converter::create();
		$specs      = $converter->convert_content( '[et_pb_filterable_portfolio fullwidth="off"][/et_pb_filterable_portfolio]' );
		$pagination = $this->find( $specs, 'core/query-pagination' )[0];
		$report     = $converter->report()['et_pb_filterable_portfolio'];

		$this->assertSame( 'core/query', $specs[0]['name'] );
		$this->assertSame( [ 'core/query-pagination-previous', 'core/query-pagination-numbers', 'core/query-pagination-next' ], array_column( $pagination['innerBlocks'], 'name' ) );
		$this->assertSame( 1, $report['not converted: category filter buttons'] );
		$this->assertSame( 1, $report['needs the project post type and project_category taxonomy: Divi registers them'] );
	}

	/**
	 * The title, the categories and the pagination can be turned off, and
	 * the overlay settings are noted.
	 *
	 * @return void
	 */
	public function test_hidden_parts_and_overlay(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_portfolio show_title="off" show_categories="off" show_pagination="off" zoom_icon_color="#112233"][/et_pb_portfolio]' );
		$card      = $this->find( $specs, 'core/post-template' )[0]['innerBlocks'][0]['innerBlocks'];

		$this->assertSame( [ 'core/post-featured-image' ], array_column( $card, 'name' ) );
		$this->assertSame( [], $this->find( $specs, 'core/query-pagination' ) );
		$this->assertSame( 1, $converter->report()['et_pb_portfolio']['not converted: overlay icon and color'] );
	}

	/**
	 * The module's background goes on a Group around the Query Loop, which
	 * has no style supports.
	 *
	 * @return void
	 */
	public function test_background_goes_on_a_group(): void {
		$specs = Converter::create()->convert_content( '[et_pb_portfolio background_color="#112233" module_class="lorem-projects"][/et_pb_portfolio]' );

		$this->assertSame( 'core/group', $specs[0]['name'] );
		$this->assertSame( 'core/query', $specs[0]['innerBlocks'][0]['name'] );
		$this->assertSame( 'lorem-projects', $specs[0]['innerBlocks'][0]['attributes']['className'] );
	}

	/**
	 * The Query Loop serializes with its dynamic inner blocks.
	 *
	 * @return void
	 */
	public function test_query_markup(): void {
		$converter = Converter::create();
		$markup    = $converter->serializer()->serialize( $converter->convert_content( '[et_pb_portfolio][/et_pb_portfolio]' ) );

		$this->assertStringContainsString( '<!-- wp:query {"query":{"perPage":10,"postType":"project","order":"desc","orderBy":"date","inherit":false}} -->', $markup );
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"project_category"', $markup );
		$this->assertStringContainsString( '<div class="wp-block-query">', $markup );
	}

	/**
	 * The filterable portfolio gets a list of links: the project archive,
	 * then the included categories by name, without their child categories.
	 * A category without projects is not in the list.
	 *
	 * @return void
	 */
	public function test_filterable_portfolio_links_to_the_categories(): void {
		register_post_type(
			'project',
			[
				'public'      => true,
				'has_archive' => true,
			]
		);
		register_taxonomy(
			'project_category',
			'project',
			[
				'public'       => true,
				'hierarchical' => true,
			]
		);

		$term    = fn( string $name, int $parent_id = 0 ) => self::factory()->term->create(
			[
				'taxonomy' => 'project_category',
				'name'     => $name,
				'parent'   => $parent_id,
			]
		);
		$lorem   = $term( 'Lorem & co' );
		$dolor   = $term( 'Dolor' );
		$child   = $term( 'Child', $lorem );
		$empty   = $term( 'Empty' );
		$project = self::factory()->post->create( [ 'post_type' => 'project' ] );

		wp_set_object_terms( $project, [ $lorem, $dolor, $child ], 'project_category' );

		$links = function ( string $categories ): array {
			$converter = Converter::create();
			$specs     = $converter->convert_content( sprintf( '[et_pb_filterable_portfolio include_categories="%s"][/et_pb_filterable_portfolio]', $categories ) );
			$report    = $converter->report()['et_pb_filterable_portfolio'];

			$this->assertArrayNotHasKey( 'not converted: category filter buttons', $report );
			$this->assertSame( 1, $report['category filter buttons became links to the category archives'] );
			$this->assertStringContainsString( 'is-divi-portfolio-filter', $this->find( $specs, 'core/list' )[0]['attributes']['className'] );
			$this->assertCount( 1, $this->find( $specs, 'core/query' ) );

			return array_map( fn( array $item ) => $item['attributes']['content'], $this->find( $specs, 'core/list-item' ) );
		};
		$link  = fn( int $id, string $name ) => sprintf( '<a href="%s">%s</a>', esc_url( get_term_link( $id, 'project_category' ) ), $name );
		$all   = sprintf( '<a href="%s">All</a>', esc_url( get_post_type_archive_link( 'project' ) ) );

		// The links and the projects hide together, and share the module's custom CSS.
		$converter = Converter::create();
		$hidden    = $converter->convert_content( '[et_pb_filterable_portfolio disabled_on="on|off|off" module_id="lorem" custom_css_main_element="color:red;"][/et_pb_filterable_portfolio]' );

		$this->assertCount( 1, $hidden );
		$this->assertSame( 'core/group', $hidden[0]['name'] );
		$this->assertSame( 'lorem', $hidden[0]['attributes']['anchor'] );
		$this->assertArrayHasKey( 'blockVisibility', $hidden[0]['attributes']['metadata'] );
		$this->assertStringContainsString( 'color:red', $hidden[0]['attributes']['style']['css'] );
		$this->assertArrayNotHasKey( 'metadata', $this->find( $hidden, 'core/query' )[0]['attributes'] );
		$this->assertArrayNotHasKey( 'not converted: custom CSS', $converter->report()['et_pb_filterable_portfolio'] );
		$this->assertCount( 1, Converter::create()->convert_content( '[et_pb_filterable_portfolio][/et_pb_filterable_portfolio]' ) );

		$this->assertSame( [ $all, $link( $dolor, 'Dolor' ), $link( $lorem, 'Lorem &amp; co' ) ], $links( "{$lorem},{$dolor},{$empty}" ) );
		$this->assertSame( [ $all, $link( $child, 'Child' ), $link( $dolor, 'Dolor' ), $link( $lorem, 'Lorem &amp; co' ) ], $links( '' ) );
	}

	/**
	 * On tablets and phones, the categories have no space above them, and
	 * the grid rows have Divi's space for these widths.
	 *
	 * @return void
	 */
	public function test_tablet_and_phone_spaces(): void {
		$specs = Converter::create()->convert_content( '[et_pb_portfolio fullwidth="off"][/et_pb_portfolio]' );
		$terms = $this->find( $specs, 'core/post-terms' )[0]['attributes']['style'];
		$grid  = $this->find( $specs, 'core/post-template' )[0]['attributes']['style'];

		$this->assertSame( '0.4em', $terms['spacing']['margin']['top'] );
		$this->assertSame( '0px', $terms['@tablet']['spacing']['margin']['top'] );
		$this->assertSame( '0px', $terms['@mobile']['spacing']['margin']['top'] ?? $terms['@tablet']['spacing']['margin']['top'] );
		$this->assertSame( '6vw', $grid['@tablet']['spacing']['blockGap']['top'] );
		$this->assertSame( '9.2vw', $grid['@mobile']['spacing']['blockGap']['top'] );
	}
}
