<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Coverage\Routes;
use S3S\WP\DiviMigration\Coverage\TemplateRoutes;
use WP_CLI;

/**
 * Tests the test route pick (`Routes`), the Theme Builder layout URLs
 * (`TemplateRoutes`) and the `routes` command.
 */
class RoutesTest extends TestCase {

	/**
	 * Returns a coverage row with the posts that use it.
	 *
	 * @param string $module  Module.
	 * @param string $family  Family.
	 * @param int[]  $posts   Post IDs.
	 * @param string $variant Variant.
	 * @param string $status  Status.
	 * @return array{module: string, family: string, variant: string, status: string, posts: int[]}
	 */
	private static function coverage_row( string $module, string $family, array $posts, string $variant = 'desktop', string $status = Declaration::HANDLED ): array {
		return [
			'module'  => $module,
			'family'  => $family,
			'variant' => $variant,
			'status'  => $status,
			'posts'   => $posts,
		];
	}

	/**
	 * The pick takes the route with the most new families first, and stops
	 * when every family has a route.
	 *
	 * @return void
	 */
	public function test_pick_takes_the_fewest_routes(): void {
		$routes = new Routes();

		$routes->add_coverage(
			[
				self::coverage_row( 'et_pb_text', 'background_color', [ 1, 3 ] ),
				self::coverage_row( 'et_pb_text', 'text_font', [ 2, 3 ] ),
				self::coverage_row( 'et_pb_text', 'text_font', [ 2, 3 ], 'tablet' ),
				self::coverage_row( 'et_pb_image', 'url', [ 1 ] ),
			]
		);

		$routes->add_post( 1, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/one/', '' );
		$routes->add_post( 2, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/two/', '' );
		$routes->add_post( 3, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/three/', '' );

		$result = $routes->pick();

		$this->assertSame( [ 'https://example.com/three/', 'https://example.com/one/' ], array_column( $result['routes'], 'url' ) );
		$this->assertSame( [ 3, 1 ], array_column( $result['routes'], 'new' ) );
		$this->assertSame( 'et_pb_text background_color, et_pb_text text_font, et_pb_text text_font (tablet)', $result['routes'][0]['covers'] );
		$this->assertSame( 'et_pb_image url', $result['routes'][1]['covers'] );
		$this->assertSame( [], $result['gaps'] );
	}

	/**
	 * On a tie, the route with fewer modules comes first, then the most
	 * recent route.
	 *
	 * @return void
	 */
	public function test_pick_breaks_ties_by_modules_then_date(): void {
		$routes = new Routes();

		$routes->add_coverage( [ self::coverage_row( 'et_pb_text', 'background_color', [ 1, 2, 3 ] ) ] );

		$routes->add_post( 1, 'page', Routes::BUILDER, 9, '2024-01-01 00:00:00', 'https://example.com/large/', '' );
		$routes->add_post( 2, 'page', Routes::BUILDER, 3, '2020-01-01 00:00:00', 'https://example.com/old/', '' );
		$routes->add_post( 3, 'page', Routes::BUILDER, 3, '2022-01-01 00:00:00', 'https://example.com/recent/', '' );

		$this->assertSame( [ 'https://example.com/recent/' ], array_column( $routes->pick()['routes'], 'url' ) );
	}

	/**
	 * Builder settings without a visual effect and the switch variants are
	 * no families.
	 *
	 * @return void
	 */
	public function test_coverage_leaves_out_meta_and_switches(): void {
		$routes = new Routes();

		$routes->add_coverage(
			[
				self::coverage_row( 'et_pb_text', 'admin_label', [ 1 ], 'desktop', Declaration::IGNORED_META ),
				self::coverage_row( 'et_pb_text', 'text_font', [ 1 ], 'last_edited' ),
				self::coverage_row( 'et_pb_text', 'background_color', [ 1 ], 'hover_enabled' ),
			]
		);

		$routes->add_post( 1, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/one/', '' );

		$this->assertSame(
			[
				'routes' => [],
				'gaps'   => [],
			],
			$routes->pick()
		);
	}

	/**
	 * A family that only posts without a route hold is a gap, and its
	 * reason names those posts. A family that the route limit leaves out
	 * says so.
	 *
	 * @return void
	 */
	public function test_gaps_name_the_posts_or_the_limit(): void {
		$routes = new Routes();

		$routes->add_modules( [ 'et_pb_divider' => [ 4 ] ] );
		$routes->add_coverage(
			[
				self::coverage_row( 'et_pb_text', 'background_color', [ 1 ] ),
				self::coverage_row( 'et_pb_image', 'url', [ 2 ] ),
				self::coverage_row( 'et_pb_text', 'text_font', [ 3, 4 ], 'phone' ),
			]
		);

		$routes->add_post( 1, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/one/', '' );
		$routes->add_post( 2, 'post', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/two/', '' );
		$routes->add_post( 3, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', '', 'draft' );
		$routes->add_post( 4, 'et_pb_layout', Routes::BUILDER, 4, '2020-01-01 00:00:00', '', 'Library item' );

		$result = $routes->pick( 1 );

		$this->assertCount( 1, $result['routes'] );

		$gaps = [];

		foreach ( $result['gaps'] as $gap ) {
			$gaps[ $gap['module'] . ' ' . $gap['family'] . ' ' . $gap['variant'] ] = [ $gap['posts'], $gap['reason'] ];
		}

		$this->assertSame(
			[
				'et_pb_divider * '           => [ 1, 'only in 4 (et_pb_layout, Library item)' ],
				'et_pb_image url desktop'    => [ 1, 'over the route limit (--max)' ],
				'et_pb_text text_font phone' => [ 2, 'only in 3 (page, draft); 4 (et_pb_layout, Library item)' ],
			],
			$gaps
		);
	}

	/**
	 * A layout's families join the route at its URL, with the post there.
	 *
	 * @return void
	 */
	public function test_layout_joins_the_post_at_its_url(): void {
		$routes = new Routes();

		$routes->add_coverage(
			[
				self::coverage_row( 'et_pb_text', 'background_color', [ 1 ] ),
				self::coverage_row( 'et_pb_menu', 'menu_id', [ 9 ] ),
			]
		);

		$routes->add_post( 1, 'page', Routes::BUILDER, 4, '2020-01-01 00:00:00', 'https://example.com/', '' );
		$routes->add_post( 9, 'et_header_layout', Routes::LAYOUT, 5, '2019-01-01 00:00:00', '', 'no live Theme Builder template uses it' );
		$routes->add_layout( 9, 'https://example.com/', 'template 8: homepage' );

		$result = $routes->pick();

		$this->assertCount( 1, $result['routes'] );
		$this->assertSame( '1, 9', $result['routes'][0]['ID'] );
		$this->assertSame( 'page, et_header_layout', $result['routes'][0]['post_type'] );
		$this->assertSame( 'builder, layout', $result['routes'][0]['kind'] );
		$this->assertSame( 9, $result['routes'][0]['modules'] );
		$this->assertSame( 'template 8: homepage', $result['routes'][0]['note'] );
		$this->assertSame( [], $result['gaps'] );
	}

	/**
	 * A layout without a URL is a gap with the template's note.
	 *
	 * @return void
	 */
	public function test_layout_without_url_is_a_gap(): void {
		$routes = new Routes();

		$routes->add_coverage( [ self::coverage_row( 'et_pb_menu', 'menu_id', [ 9 ] ) ] );
		$routes->add_post( 9, 'et_footer_layout', Routes::LAYOUT, 5, '2019-01-01 00:00:00', '', 'no live Theme Builder template uses it' );
		$routes->add_layout( 9, '', 'template 8 is disabled' );

		$result = $routes->pick();

		$this->assertSame( [], $result['routes'] );
		$this->assertSame( 'only in 9 (et_footer_layout, template 8 is disabled)', $result['gaps'][0]['reason'] );
	}

	/**
	 * Classic posts add a family per post type and per feature.
	 *
	 * @return void
	 */
	public function test_classic_families(): void {
		$routes = new Routes();

		$routes->add_classic( 1, 'post', '<p>Lorem ipsum.</p>' );
		$routes->add_classic( 2, 'post', "<ul><li>Lorem</li></ul>\n<img src=\"https://example.com/a.jpg\" alt=\"\">" );
		$routes->add_classic( 3, 'page', '<h2>Lorem</h2>' );

		foreach ( [ 1, 2, 3 ] as $id ) {
			$routes->add_post( $id, 1 === $id ? 'post' : ( 2 === $id ? 'post' : 'page' ), Routes::CLASSIC_KIND, 0, '2020-01-0' . $id . ' 00:00:00', 'https://example.com/' . $id . '/', '' );
		}

		$result = $routes->pick();

		$this->assertSame( [ 'https://example.com/2/', 'https://example.com/3/' ], array_column( $result['routes'], 'url' ) );
		$this->assertSame( '(classic) post, (classic feature) images, (classic feature) lists', $result['routes'][0]['covers'] );
		$this->assertSame( '(classic) page, (classic feature) headings', $result['routes'][1]['covers'] );
	}

	/**
	 * The classic features of a content.
	 *
	 * @return void
	 */
	public function test_features(): void {
		$this->assertSame( [], Routes::features( '<p>Lorem ipsum.</p>' ) );
		$this->assertSame( [ 'images', 'captions' ], Routes::features( '[caption id="attachment_1"]<img src="https://example.com/a.jpg" alt=""> Lorem[/caption]' ) );
		$this->assertSame( [ 'galleries' ], Routes::features( '[gallery ids="1,2"]' ) );
		$this->assertSame( [ 'embeds' ], Routes::features( "Lorem\nhttps://www.youtube.com/watch?v=example\nIpsum" ) );
		$this->assertSame( [ 'embeds' ], Routes::features( '<p>https://vimeo.com/1</p>' ) );
		$this->assertSame( [ 'embeds' ], Routes::features( '<iframe src="https://example.com/"></iframe>' ) );
		$this->assertSame( [], Routes::features( 'Read <a href="https://example.com/">https://example.com/</a> now.' ) );
		$this->assertSame( [ 'lists', 'tables', 'headings', 'quotes' ], Routes::features( '<blockquote>Lorem</blockquote><h3>Ipsum</h3><table></table><ol><li>Dolor</li></ol>' ) );
		$this->assertSame( [ 'shortcodes' ], Routes::features( '[lorem_form id="1"]' ) );
	}

	/**
	 * An image aligned left or right in a paragraph with text is a feature of
	 * its own. An image alone in its paragraph, a centred image and a
	 * captioned image are not.
	 *
	 * @return void
	 */
	public function test_floated_image_in_text_is_a_feature(): void {
		$image = '<a href="https://example.com/"><img class="%s size-medium" src="https://example.com/a.jpg" alt="Lorem" /></a>';
		$left  = sprintf( $image, 'alignleft' );
		$right = sprintf( $image, 'wp-image-1 alignright' );

		$this->assertSame( [ 'images', 'floated images' ], Routes::features( "Lorem.\n\n{$left}Ipsum dolor.\n\nSit amet." ) );
		$this->assertSame( [ 'images', 'floated images' ], Routes::features( '<p>Lorem ' . $right . '</p>' ) );
		$this->assertSame( [ 'images' ], Routes::features( "Lorem.\n\n{$left}\n\nIpsum." ) );
		$this->assertSame( [ 'images' ], Routes::features( '<p>Lorem.</p><p>' . $left . '&nbsp;</p><p>Ipsum.</p>' ) );
		$this->assertSame( [ 'images' ], Routes::features( 'Lorem ' . sprintf( $image, 'aligncenter' ) ) );
		$this->assertSame( [ 'images', 'captions' ], Routes::features( '[caption align="alignleft" width="300"]' . $left . ' Lorem[/caption]' ) );
	}

	/**
	 * The `routes` command picks published builder and classic posts, and
	 * lists the families of a draft as a gap.
	 *
	 * @return void
	 */
	public function test_command_picks_routes_and_lists_gaps(): void {
		$rich   = $this->insert_post( $this->divi_page( '[et_pb_text background_color="#112233"]<p>Lorem</p>[/et_pb_text][et_pb_divider][/et_pb_divider]' ), 0, 'page' );
		$simple = $this->insert_post( $this->divi_page( '[et_pb_text background_color="#112233"]<p>Ipsum</p>[/et_pb_text]' ), 0, 'page' );
		$draft  = $this->insert_post( $this->divi_page( '[et_pb_text background_color="#445566" text_orientation="center"]<p>Dolor</p>[/et_pb_text]' ), 0, 'page' );
		$plain  = $this->insert_post( '<p>Sit amet.</p><ul><li>Lorem</li></ul>' );

		$this->set_post_fields( $draft, [ 'post_status' => 'draft' ] );

		$this->command(
			'routes',
			[],
			[
				'post_type' => 'post,page',
				'max'       => '0',
				'format'    => 'json',
			]
		);

		$this->assertSame( Routes::FIELDS, WP_CLI::$fields );

		$ids = array_column( WP_CLI::$rows, 'ID' );

		$this->assertSame( [ (string) $rich, (string) $plain ], $ids );
		$this->assertNotContains( (string) $simple, $ids );
		$this->assertSame( [ 'builder', 'classic' ], array_column( WP_CLI::$rows, 'kind' ) );
		$this->assertSame( get_permalink( $rich ), WP_CLI::$rows[0]['url'] );
		$this->assertStringContainsString( 'et_pb_divider', WP_CLI::$rows[0]['covers'] );
		$this->assertStringContainsString( 'et_pb_text background_color', WP_CLI::$rows[0]['covers'] );
		$this->assertSame( '(classic) post, (classic feature) lists', WP_CLI::$rows[1]['covers'] );
		$this->assertCount( 1, $this->messages( 'warning' ) );

		$this->command(
			'routes',
			[],
			[
				'post_type' => 'post,page',
				'gaps'      => true,
				'format'    => 'json',
			]
		);

		$this->assertSame( Routes::GAP_FIELDS, WP_CLI::$fields );
		$this->assertNotEmpty( WP_CLI::$rows );

		foreach ( WP_CLI::$rows as $gap ) {
			$this->assertSame( 'et_pb_text', $gap['module'] );
			$this->assertSame( sprintf( 'only in %d (page, draft)', $draft ), $gap['reason'] );
		}
	}

	/**
	 * The `paths` format prints root-relative paths, and the table format
	 * ends with the gaps table.
	 *
	 * @return void
	 */
	public function test_command_paths_and_table(): void {
		$page = $this->insert_post( $this->divi_page( '[et_pb_text background_color="#112233"]<p>Lorem</p>[/et_pb_text]' ), 0, 'page' );

		$this->command(
			'routes',
			[],
			[
				'post_type' => 'page',
				'format'    => 'paths',
			]
		);

		$this->assertSame( [ wp_make_link_relative( (string) get_permalink( $page ) ) ], $this->messages( 'line' ) );

		$this->command(
			'routes',
			[],
			[
				'post_type' => 'page',
				'format'    => 'table',
			]
		);

		$this->assertContains( 'Every family has a route.', $this->messages( 'log' ) );
	}

	/**
	 * The `routes` command stops on a wrong `--max`.
	 *
	 * @return void
	 */
	public function test_command_rejects_a_wrong_max(): void {
		$this->expectException( \WP_CLI_Error::class );

		$this->command( 'routes', [], [ 'max' => '-1' ] );
	}

	/**
	 * A Theme Builder layout gets the URL of its template's condition, and
	 * the default template's layouts get the 404 URL.
	 *
	 * @return void
	 */
	public function test_template_routes(): void {
		$page    = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$header  = self::factory()->post->create( [ 'post_type' => 'et_header_layout' ] );
		$footer  = self::factory()->post->create( [ 'post_type' => 'et_footer_layout' ] );
		$body    = self::factory()->post->create( [ 'post_type' => 'et_body_layout' ] );
		$builder = self::factory()->post->create( [ 'post_type' => 'et_theme_builder' ] );

		$default = $this->template(
			[
				'_et_default'               => '1',
				'_et_enabled'               => '1',
				'_et_header_layout_id'      => (string) $header,
				'_et_header_layout_enabled' => '1',
				'_et_footer_layout_id'      => (string) $footer,
				'_et_footer_layout_enabled' => '0',
			]
		);

		$single = $this->template(
			[
				'_et_default'             => '0',
				'_et_enabled'             => '1',
				'_et_body_layout_id'      => (string) $body,
				'_et_body_layout_enabled' => '1',
			],
			[ 'singular:post_type:page:id:' . $page ]
		);

		add_post_meta( $builder, '_et_template', (string) $default );
		add_post_meta( $builder, '_et_template', (string) $single );

		$this->assertSame(
			[
				[
					'layout' => $header,
					'url'    => home_url( TemplateRoutes::NOT_FOUND_PATH ),
					'note'   => sprintf( 'template %d: default, 404', $default ),
				],
				[
					'layout' => $body,
					'url'    => get_permalink( $page ),
					'note'   => sprintf( 'template %d: singular:post_type:page:id:%d', $single, $page ),
				],
			],
			( new TemplateRoutes() )->routes()
		);
	}

	/**
	 * A singular condition skips excluded posts, and an unknown condition
	 * has no URL.
	 *
	 * @return void
	 */
	public function test_template_condition_urls(): void {
		$older = self::factory()->post->create( [ 'post_date' => '2020-01-01 00:00:00' ] );
		$newer = self::factory()->post->create( [ 'post_date' => '2021-01-01 00:00:00' ] );

		$routes = new TemplateRoutes();

		$this->assertSame( get_permalink( $newer ), $routes->url( 'singular:post_type:post:all' ) );
		$this->assertSame( get_permalink( $older ), $routes->url( 'singular:post_type:post:all', [ 'singular:post_type:post:id:' . $newer ] ) );
		$this->assertSame( add_query_arg( 's', TemplateRoutes::SEARCH_TERM, home_url( '/' ) ), $routes->url( 'search' ) );
		$this->assertSame( '', $routes->url( 'archive:post_type:post' ) );
		$this->assertSame( '', $routes->url( 'archive:user:role:editor' ) );
	}

	/**
	 * Creates a Theme Builder template with meta.
	 *
	 * @param array<string, string> $meta   Meta.
	 * @param string[]              $use_on Conditions.
	 * @return int
	 */
	private function template( array $meta, array $use_on = [] ): int {
		$id = self::factory()->post->create( [ 'post_type' => 'et_template' ] );

		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}

		foreach ( $use_on as $condition ) {
			add_post_meta( $id, '_et_use_on', $condition );
		}

		return $id;
	}
}
