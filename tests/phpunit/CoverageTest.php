<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Coverage\Effect;
use S3S\WP\DiviMigration\Coverage\Report;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Rules\Covered;
use WP_Block_Type_Registry;
use WP_CLI;

/**
 * Tests the settings coverage report of `analyze --coverage`.
 */
class CoverageTest extends TestCase {

	/**
	 * Default `--post_type` of `analyze`.
	 */
	const ANALYZE_TYPES = 'post,page,product,et_pb_layout,et_header_layout,et_body_layout,et_footer_layout';

	/**
	 * Temporary files that the test created.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Removes the temporary files and the shortcodes that tests register.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}

		$this->files = [];

		foreach ( [ 'lorem_slider', 'ipsum_list', 'lorem_restrict' ] as $tag ) {
			remove_shortcode( $tag );
		}

		parent::tear_down();
	}

	/**
	 * A setting that the module's rule declares has the rule's status.
	 *
	 * @return void
	 */
	public function test_declared_setting_is_handled(): void {
		$id = $this->insert_post( $this->divi_page( '[et_pb_text text_font_size="20px"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze();

		$this->assertSame(
			[
				'module'   => 'et_pb_text',
				'family'   => 'text_font_size',
				'variant'  => 'desktop',
				'status'   => Declaration::HANDLED,
				'uses'     => 1,
				'uses_all' => 1,
				'posts'    => 1,
				'sample'   => $id,
				'note'     => '',
			],
			$this->find_row( 'et_pb_text', 'text_font_size', 'desktop' )
		);
	}

	/**
	 * A setting that no rule declares is ignored, and comes before the
	 * handled settings.
	 *
	 * @return void
	 */
	public function test_undeclared_setting_is_ignored_and_listed_first(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text text_font_size="20px" box_shadow_style="preset1"]<p>Lorem</p>[/et_pb_text]' ) );
		$this->insert_post( $this->divi_page( '[et_pb_text box_shadow_style="preset2"]<p>Ipsum</p>[/et_pb_text]' ) );

		$this->analyze();

		$row = $this->find_row( 'et_pb_text', 'box_shadow_style', 'desktop' );

		$this->assertSame( Declaration::IGNORED, $row['status'] );
		$this->assertSame( 2, $row['uses'] );
		$this->assertSame( 2, $row['posts'] );
		$this->assertSame( $row, WP_CLI::$rows[0] );
	}

	/**
	 * Responsive, hover and sticky values are rows of their setting family,
	 * each variant with its own status.
	 *
	 * @return void
	 */
	public function test_variants_are_grouped_under_their_family(): void {
		$this->insert_post( $this->divi_page( '[et_pb_image src="https://example.org/a.jpg" align="center" align_tablet="left" align_last_edited="on|tablet" custom_margin="1px|||" custom_margin_phone="2px|||" custom_margin__hover="3px|||" custom_margin__hover_enabled="on|hover" custom_margin__sticky="4px|||"][/et_pb_image]' ) );

		$this->analyze();

		$statuses = [];

		foreach ( WP_CLI::$rows as $row ) {
			if ( 'et_pb_image' === $row['module'] && in_array( $row['family'], [ 'align', 'custom_margin' ], true ) ) {
				$statuses[ $row['family'] ][ $row['variant'] ] = $row['status'];
			}
		}

		$this->assertEqualsCanonicalizing(
			[
				'align'         => [
					'desktop'     => Declaration::HANDLED,
					'tablet'      => Declaration::HANDLED,
					'last_edited' => Declaration::IGNORED_META,
				],
				'custom_margin' => [
					'desktop'       => Declaration::HANDLED,
					'phone'         => Declaration::HANDLED,
					'hover'         => Declaration::IGNORED,
					'hover_enabled' => Declaration::IGNORED_META,
					'sticky'        => Declaration::IGNORED,
				],
			],
			$statuses
		);
		$this->assertArrayNotHasKey( 'align_tablet', array_column( WP_CLI::$rows, 'family', 'family' ) );
	}

	/**
	 * A module without a rule has one `no-rule` row; the modules that a rule
	 * reads as children of another module, such as slides, are not listed as
	 * modules without a rule.
	 *
	 * @return void
	 */
	public function test_module_without_rule_is_no_rule(): void {
		$id = $this->insert_post( $this->divi_page( '[et_pb_circle_counter title="Example"][/et_pb_circle_counter][et_pb_slider][et_pb_slide heading="Lorem" video_url="https://example.org/a.mp4"][/et_pb_slide][/et_pb_slider]' ) );

		$this->analyze();

		$this->assertSame(
			[
				'module'   => 'et_pb_circle_counter',
				'family'   => Report::WHOLE_MODULE,
				'variant'  => '',
				'status'   => Report::NO_RULE,
				'uses'     => 1,
				'uses_all' => 1,
				'posts'    => 1,
				'sample'   => $id,
				'note'     => 'fallback: kept in a hidden marker',
			],
			$this->find_row( 'et_pb_circle_counter', Report::WHOLE_MODULE, '' )
		);
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slide', 'heading', 'desktop' )['status'] );
		$this->assertSame( Declaration::NOTED, $this->find_row( 'et_pb_slide', 'video_url', 'desktop' )['status'] );
		$this->assertSame( 'slide video', $this->find_row( 'et_pb_slide', 'video_url', 'desktop' )['note'] );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
	}

	/**
	 * A bracketed name that no code registers as a shortcode is `text`, as
	 * the page shows it as text, and does not count as a post without a
	 * rule. A registered shortcode next to it stays `no-rule`.
	 *
	 * @return void
	 */
	public function test_unregistered_shortcode_is_text(): void {
		add_shortcode( 'ipsum_list', '__return_empty_string' );

		$id = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Lorem [dolor-sit] ipsum [ipsum_list count="2"].</p>[/et_pb_text]' ) );
		$this->insert_post( $this->divi_page( '[et_pb_text]<p>Amet [dolor-sit] consectetur.</p>[/et_pb_text]' ) );

		$this->analyze();

		$row = $this->find_row( 'dolor-sit', Report::WHOLE_MODULE, '' );

		$this->assertSame( Report::TEXT, $row['status'] );
		$this->assertSame( 2, $row['posts'] );
		$this->assertSame( 'not a Divi module; not a registered shortcode, so the page shows it as text; convert keeps it in the text of et_pb_text', $row['note'] );
		$this->assertSame( Report::NO_RULE, $this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' )['status'] );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
		$this->assertSame( $id, $this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' )['sample'] );
	}

	/**
	 * A module that the map skips or replaces is handled, with or without a
	 * rule, and says so.
	 *
	 * @return void
	 */
	public function test_map_action_is_noted(): void {
		$this->insert_post( $this->divi_page( '[et_pb_circle_counter title="Example"][/et_pb_circle_counter][et_pb_code]Lorem[/et_pb_code]' ) );

		$map = wp_tempnam( 'divi-migration-map' );

		$this->files[] = $map;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents(
			$map,
			(string) wp_json_encode(
				[
					'modules' => [
						'et_pb_circle_counter' => 'skip',
						'et_pb_code'           => [ 'markup' => '<!-- wp:separator /-->' ],
					],
				]
			)
		);

		$this->analyze( [ 'map' => $map ] );

		$counter = $this->find_row( 'et_pb_circle_counter', Report::WHOLE_MODULE, '' );
		$code    = $this->find_row( 'et_pb_code', Report::WHOLE_MODULE, '' );

		$this->assertSame( [ Declaration::HANDLED, 'map: skip' ], [ $counter['status'], $counter['note'] ] );
		$this->assertSame( [ Declaration::HANDLED, 'map: replace' ], [ $code['status'], $code['note'] ] );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 0', $this->messages( 'log' ) );
	}

	/**
	 * Convert does not read the modules and text inside a module that the
	 * map skips, so they have no rows and no posts in the totals.
	 *
	 * @return void
	 */
	public function test_map_skipped_module_hides_its_contents(): void {
		$this->insert_post( $this->divi_page( '[et_pb_slider][et_pb_slide heading="Lorem" box_shadow_style="preset1"]<p>[ipsum_list count="2"]</p>[/et_pb_slide][/et_pb_slider]' ) );

		$this->analyze( [ 'map' => $this->map_file( [ 'modules' => [ 'et_pb_slider' => 'skip' ] ] ) ] );

		$slider = $this->find_row( 'et_pb_slider', Report::WHOLE_MODULE, '' );

		$this->assertSame( [ Declaration::HANDLED, 'map: skip' ], [ $slider['status'], $slider['note'] ] );
		$this->assertNotContains( 'et_pb_slide', array_column( WP_CLI::$rows, 'module' ) );
		$this->assertNull( $this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' ) );
		$this->assertContains( 'Posts with ignored settings: 0', $this->messages( 'log' ) );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 0', $this->messages( 'log' ) );
	}

	/**
	 * With the `core-cover` target, the slider's autoplay and navigation
	 * settings and the slide's background size and repeat are ignored, with
	 * a note that names the target. The `outstand-carousel` target keeps them.
	 *
	 * @return void
	 */
	public function test_core_cover_target_drops_carousel_settings(): void {
		$families = [ 'auto', 'auto_speed', 'auto_ignore_hover', 'show_arrows', 'show_pagination', 'arrows_custom_color', 'dot_nav_custom_color' ];

		$this->insert_post( $this->divi_page( '[et_pb_slider auto="on" auto_speed="5000" auto_ignore_hover="on" show_arrows="off" show_pagination="off" arrows_custom_color="#000000" dot_nav_custom_color="#000000" min_height="400px"][et_pb_slide heading="Lorem" background_color="#000000" background_size="contain" background_repeat="repeat"]<p>Ipsum</p>[/et_pb_slide][/et_pb_slider]' ) );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'carousel' => 'core-cover' ] ] ) ] );

		foreach ( $families as $family ) {
			$row = $this->find_row( 'et_pb_slider', $family, 'desktop' );

			$this->assertSame( [ Declaration::IGNORED, 'the core-cover target drops it' ], [ $row['status'], $row['note'] ], $family );
		}

		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_slide', 'background_size', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_slide', 'background_repeat', 'desktop' )['status'] );
		$this->assertSame( Declaration::PARTIAL, $this->find_row( 'et_pb_slide', 'background_color', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slider', 'min_height', 'desktop' )['status'] );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'carousel' => 'outstand-carousel' ] ] ) ] );

		foreach ( $families as $family ) {
			$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slider', $family, 'desktop' )['status'], $family );
		}
	}

	/**
	 * A contact form lists the settings of the form target that the map
	 * names, also when the form plugin is not active. Without a map target
	 * and without the plugin, the module has one `no-rule` row.
	 *
	 * @return void
	 */
	public function test_contact_form_follows_the_map_form_target_without_the_plugin(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'wsf-block/form-add' ) ) {
			$this->markTestSkipped( 'WS Form is active.' );
		}

		$this->insert_post( $this->divi_page( '[et_pb_contact_form title="Lorem" captcha="off" custom_button="on"][et_pb_contact_field field_title="Name"][/et_pb_contact_field][/et_pb_contact_form]' ) );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'form' => 'ws-form' ] ] ) ] );

		$this->assertNull( $this->find_row( 'et_pb_contact_form', Report::WHOLE_MODULE, '' ) );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_contact_form', 'title', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_contact_form', 'custom_button', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_contact_field', 'field_title', 'desktop' )['status'] );

		$this->analyze();

		$whole = $this->find_row( 'et_pb_contact_form', Report::WHOLE_MODULE, '' );

		$this->assertSame( [ Report::NO_RULE, 'fallback: kept in a hidden marker' ], [ $whole['status'], $whole['note'] ] );
		$this->assertNull( $this->find_row( 'et_pb_contact_form', 'title', 'desktop' ) );
	}

	/**
	 * With the `core-accordion` target, the title line height of an
	 * accordion and of a toggle is ignored, in every viewport.
	 *
	 * @return void
	 */
	public function test_core_accordion_target_drops_title_line_height(): void {
		$this->insert_post( $this->divi_page( '[et_pb_accordion toggle_font_size="20px" toggle_line_height="2em" toggle_line_height_tablet="1.5em" toggle_line_height_last_edited="on|tablet"][et_pb_accordion_item title="Lorem"]<p>Ipsum</p>[/et_pb_accordion_item][/et_pb_accordion][et_pb_toggle title="Dolor" title_line_height="2em"]<p>Sit</p>[/et_pb_toggle]' ) );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'accordion' => 'core-accordion' ] ] ) ] );

		$dropped = [ Declaration::IGNORED, 'the core-accordion target drops it' ];

		foreach ( [ [ 'et_pb_accordion', 'toggle_line_height', 'desktop' ], [ 'et_pb_accordion', 'toggle_line_height', 'tablet' ], [ 'et_pb_toggle', 'title_line_height', 'desktop' ] ] as [ $module, $family, $variant ] ) {
			$row = $this->find_row( $module, $family, $variant );

			$this->assertSame( $dropped, [ $row['status'], $row['note'] ], $module . ' ' . $family . ' ' . $variant );
		}

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_accordion', 'toggle_font_size', 'desktop' )['status'] );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'accordion' => 'outstand-accordion' ] ] ) ] );

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_toggle', 'title_line_height', 'desktop' )['status'] );
	}

	/**
	 * A module whose rule has no target falls back, so it is `no-rule` like a
	 * module without a rule, and its settings have no rows.
	 *
	 * @return void
	 */
	public function test_module_without_target_is_no_rule(): void {
		add_filter( 's3s_divi_migration_targets', fn( array $targets ) => array_merge( $targets, [ 'carousel' => [] ] ) );

		$this->insert_post( $this->divi_page( '[et_pb_slider auto="on"][et_pb_slide heading="Lorem"]<p>Ipsum</p>[/et_pb_slide][/et_pb_slider]' ) );

		$this->analyze();

		$fallback = [ Report::NO_RULE, 'fallback: kept in a hidden marker' ];
		$slider   = $this->find_row( 'et_pb_slider', Report::WHOLE_MODULE, '' );
		$slide    = $this->find_row( 'et_pb_slide', Report::WHOLE_MODULE, '' );

		$this->assertSame( $fallback, [ $slider['status'], $slider['note'] ] );
		$this->assertSame( $fallback, [ $slide['status'], $slide['note'] ] );
		$this->assertNull( $this->find_row( 'et_pb_slider', 'auto', 'desktop' ) );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
	}

	/**
	 * The column padding that a specialty section sets per column is handled.
	 *
	 * @return void
	 */
	public function test_specialty_section_column_padding_is_handled(): void {
		$this->insert_post( '[et_pb_section specialty="on" padding_top_1="10px" padding_right_2="20px" padding_1_tablet="5px|||" padding_1_last_edited="on|tablet"][et_pb_column type="1_2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/et_pb_column][et_pb_column type="1_2"][et_pb_text]<p>Ipsum</p>[/et_pb_text][/et_pb_column][/et_pb_section]' );

		$this->analyze();

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_section', 'padding_top_1', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_section', 'padding_right_2', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_section', 'padding_1', 'tablet' )['status'] );
	}

	/**
	 * The full-width header rule declares its content, background, image and
	 * scroll down settings. The Cover block ignores the parallax method and
	 * the background size.
	 *
	 * @return void
	 */
	public function test_fullwidth_header_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_fullwidth_header title="Lorem" title_level="h2" background_image="https://example.org/bg.jpg" background_overlay_color="rgba(0,0,0,0.5)" header_scroll_down="on" scroll_down_icon_color="#112233" button_one_text="Ipsum" title_text_shadow_style="preset1" parallax="on" parallax_method="off" background_size="contain"]<p>Dolor</p>[/et_pb_fullwidth_header]' ) );

		$this->analyze();

		$expected = [
			[ 'title', Declaration::HANDLED ],
			[ 'title_level', Declaration::HANDLED ],
			[ 'background_image', Declaration::HANDLED ],
			[ 'background_overlay_color', Declaration::PARTIAL ],
			[ 'button_one_text', Declaration::HANDLED ],
			[ 'header_scroll_down', Declaration::NOTED ],
			[ 'scroll_down_icon_color', Declaration::NOTED ],
			[ 'title_text_shadow_style', Declaration::HANDLED ],
			[ 'parallax', Declaration::HANDLED ],
			[ 'parallax_method', Declaration::IGNORED ],
			[ 'background_size', Declaration::IGNORED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'et_pb_fullwidth_header', $family, 'desktop' )['status'], $family );
		}

		$this->assertSame( 'scroll down icon', $this->find_row( 'et_pb_fullwidth_header', 'scroll_down_icon_color', 'desktop' )['note'] );
		$this->assertSame( 'the Cover block has one parallax mode', $this->find_row( 'et_pb_fullwidth_header', 'parallax_method', 'desktop' )['note'] );
	}

	/**
	 * The settings every module shares: the module link is handled, except
	 * on modules without one; animations, custom CSS and filters are noted.
	 * Text shadows, heading alignments and the background hover are handled.
	 *
	 * @return void
	 */
	public function test_shared_module_setting_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text link_option_url="/lorem/" animation_style="fade" custom_css_main_element="color: red;" custom_css_free_form="color: blue;" filter_contrast="120%" header_text_shadow_style="preset1" header_2_text_align="center" text_text_align="center" parallax="on" background_color__hover="#112233" background__hover_enabled="on|hover"]<h2>Lorem</h2>[/et_pb_text][et_pb_button button_text="Lorem" link_option_url="/ipsum/" background_layout="dark" button_on_hover="off"][/et_pb_button]' ) );

		$this->analyze();

		$expected = [
			[ 'et_pb_text', 'link_option_url', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_text', 'animation_style', 'desktop', Declaration::NOTED ],
			[ 'et_pb_text', 'custom_css_main_element', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_text', 'custom_css_free_form', 'desktop', Declaration::NOTED ],
			[ 'et_pb_text', 'filter_contrast', 'desktop', Declaration::NOTED ],
			[ 'et_pb_text', 'header_text_shadow_style', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_text', 'header_2_text_align', 'desktop', Declaration::PARTIAL ],
			[ 'et_pb_text', 'text_text_align', 'desktop', Declaration::IGNORED_META ],
			[ 'et_pb_text', 'parallax', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_text', 'background_color', 'hover', Declaration::HANDLED ],
			[ 'et_pb_button', 'link_option_url', 'desktop', Declaration::IGNORED ],
			[ 'et_pb_button', 'background_layout', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_button', 'button_on_hover', 'desktop', Declaration::NOTED ],
		];

		foreach ( $expected as [ $module, $family, $variant, $status ] ) {
			$this->assertSame( $status, $this->find_row( $module, $family, $variant )['status'] ?? null, $module . ' ' . $family );
		}
	}

	/**
	 * The person rule declares its content, link and social link settings.
	 * Its text alignments are partial, because justified becomes left.
	 *
	 * @return void
	 */
	public function test_team_member_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_team_member name="Lorem" position="Ipsum" image_url="https://example.org/a.jpg" facebook_url="https://facebook.com/example" google_url="https://plus.google.com/example" link_option_url="/lorem/" header_text_align="center"]<p>Dolor</p>[/et_pb_team_member]' ) );

		$this->analyze();

		$expected = [
			[ 'name', Declaration::HANDLED ],
			[ 'position', Declaration::HANDLED ],
			[ 'image_url', Declaration::HANDLED ],
			[ 'facebook_url', Declaration::HANDLED ],
			[ 'header_text_align', Declaration::PARTIAL ],
			[ 'google_url', Declaration::NOTED ],
			[ 'link_option_url', Declaration::HANDLED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'et_pb_team_member', $family, 'desktop' )['status'], $family );
		}

		$this->assertNull( $this->find_row( 'et_pb_team_member', Report::WHOLE_MODULE, '' ) );
	}

	/**
	 * The search rule declares its text, button and exclusion settings. A
	 * search of pages only and the excluded categories are partial.
	 *
	 * @return void
	 */
	public function test_search_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_search placeholder="Lorem" show_button="off" exclude_pages="on" exclude_posts="on" include_categories="3" button_color="#112233" placeholder_color="#223344" form_field_text_color="#334455"][/et_pb_search]' ) );

		$this->analyze();

		$expected = [
			[ 'placeholder', Declaration::HANDLED ],
			[ 'show_button', Declaration::HANDLED ],
			[ 'exclude_pages', Declaration::HANDLED ],
			[ 'button_color', Declaration::HANDLED ],
			[ 'exclude_posts', Declaration::PARTIAL ],
			[ 'include_categories', Declaration::PARTIAL ],
			[ 'placeholder_color', Declaration::NOTED ],
			[ 'form_field_text_color', Declaration::IGNORED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'et_pb_search', $family, 'desktop' )['status'], $family );
		}

		$this->assertNull( $this->find_row( 'et_pb_search', Report::WHOLE_MODULE, '' ) );
	}

	/**
	 * The gallery rule declares its image, layout and caption settings.
	 * Without a carousel block, the `core-cover` carousel target keeps the
	 * slider layout as a gallery, so the slider settings are noted or
	 * ignored. The `outstand-carousel` target handles them.
	 *
	 * @return void
	 */
	public function test_gallery_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_gallery gallery_ids="1,2" fullwidth="on" auto="on" orientation="portrait" show_title_and_caption="on" show_pagination="on" posts_number="8" hover_icon="%%3%%" gallery_orderby="rand"][/et_pb_gallery]' ) );

		$this->analyze();

		$expected = [
			[ 'gallery_ids', Declaration::HANDLED ],
			[ 'orientation', Declaration::HANDLED ],
			[ 'gallery_orderby', Declaration::HANDLED ],
			[ 'fullwidth', Declaration::NOTED ],
			[ 'auto', Declaration::IGNORED ],
			[ 'show_title_and_caption', Declaration::HANDLED ],
			[ 'show_pagination', Declaration::PARTIAL ],
			[ 'posts_number', Declaration::PARTIAL ],
			[ 'hover_icon', Declaration::NOTED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'et_pb_gallery', $family, 'desktop' )['status'], $family );
		}

		$this->assertSame( 'the core-cover target drops it', $this->find_row( 'et_pb_gallery', 'auto', 'desktop' )['note'] );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'carousel' => 'outstand-carousel' ] ] ) ] );

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_gallery', 'fullwidth', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_gallery', 'auto', 'desktop' )['status'] );
		$this->assertSame( Declaration::PARTIAL, $this->find_row( 'et_pb_gallery', 'gallery_orderby', 'desktop' )['status'] );
	}

	/**
	 * The portfolio rule declares the settings of both portfolio modules.
	 *
	 * @return void
	 */
	public function test_portfolio_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_portfolio fullwidth="off" posts_number="6" include_categories="3" show_title="on" show_categories="off" title_level="h3" title_font_size="20px" zoom_icon_color="#112233"][/et_pb_portfolio][et_pb_filterable_portfolio show_pagination="off" filter_font_size="16px"][/et_pb_filterable_portfolio]' ) );

		$this->analyze();

		$expected = [
			[ 'fullwidth', Declaration::HANDLED ],
			[ 'posts_number', Declaration::HANDLED ],
			[ 'include_categories', Declaration::HANDLED ],
			[ 'show_title', Declaration::HANDLED ],
			[ 'show_categories', Declaration::HANDLED ],
			[ 'title_level', Declaration::HANDLED ],
			[ 'title_font_size', Declaration::HANDLED ],
			[ 'zoom_icon_color', Declaration::NOTED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'et_pb_portfolio', $family, 'desktop' )['status'], $family );
		}

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_filterable_portfolio', 'show_pagination', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_filterable_portfolio', 'filter_font_size', 'desktop' )['status'] );
	}

	/**
	 * The Post Type Archive rule declares the module's settings, with every
	 * `include_taxonomy_<taxonomy>` setting. The module has module rows, not
	 * the row of a shortcode that is not a Divi module.
	 *
	 * @return void
	 */
	public function test_post_type_archive_rows(): void {
		$this->insert_post( $this->divi_page( '[post_type_archive fullwidth="off" post_type="lorem_book" posts_number="6" include_taxonomy_lorem_genre="3" show_title="on" show_categories="off" show_pagination="off" title_level="h3" title_font_size="20px" hover_icon="%%3%%" pagination_font_size="16px"][/post_type_archive]' ) );

		$this->analyze();

		$expected = [
			[ 'fullwidth', Declaration::HANDLED ],
			[ 'post_type', Declaration::HANDLED ],
			[ 'posts_number', Declaration::HANDLED ],
			[ 'include_taxonomy_lorem_genre', Declaration::HANDLED ],
			[ 'show_title', Declaration::HANDLED ],
			[ 'show_categories', Declaration::HANDLED ],
			[ 'show_pagination', Declaration::HANDLED ],
			[ 'title_level', Declaration::HANDLED ],
			[ 'title_font_size', Declaration::HANDLED ],
			[ 'hover_icon', Declaration::NOTED ],
			[ 'pagination_font_size', Declaration::IGNORED ],
		];

		foreach ( $expected as [ $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( 'post_type_archive', $family, 'desktop' )['status'], $family );
		}

		$this->assertNull( $this->find_row( 'post_type_archive', Report::WHOLE_MODULE, '' ) );
	}

	/**
	 * The social media follow rule declares the module's settings and the
	 * settings of its networks.
	 *
	 * @return void
	 */
	public function test_social_media_follow_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_social_media_follow url_new_window="off" follow_button="on" icon_color="#112233" use_icon_font_size="on" icon_font_size="24px"][et_pb_social_media_follow_network social_network="facebook" url="https://facebook.com/example" background_color="#3b5998" skype_url="example"]Facebook[/et_pb_social_media_follow_network][/et_pb_social_media_follow]' ) );

		$this->analyze();

		$expected = [
			[ 'et_pb_social_media_follow', 'url_new_window', Declaration::HANDLED ],
			[ 'et_pb_social_media_follow', 'icon_color', Declaration::HANDLED ],
			[ 'et_pb_social_media_follow', 'icon_font_size', Declaration::PARTIAL ],
			[ 'et_pb_social_media_follow', 'follow_button', Declaration::NOTED ],
			[ 'et_pb_social_media_follow_network', 'social_network', Declaration::HANDLED ],
			[ 'et_pb_social_media_follow_network', 'url', Declaration::HANDLED ],
			[ 'et_pb_social_media_follow_network', 'background_color', Declaration::PARTIAL ],
			[ 'et_pb_social_media_follow_network', 'skype_url', Declaration::NOTED ],
		];

		foreach ( $expected as [ $module, $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( $module, $family, 'desktop' )['status'], $module . ' ' . $family );
		}

		$this->assertNull( $this->find_row( 'et_pb_social_media_follow_network', Report::WHOLE_MODULE, '' ) );
	}

	/**
	 * The map rule declares the module's settings and the settings of its
	 * pins.
	 *
	 * @return void
	 */
	public function test_map_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_map address="Example Street 1" address_lat="38.7" address_lng="-9.14" zoom_level="15" height="300px" mouse_wheel="off" use_grayscale_filter="on" grayscale_filter_amount="40" google_api_key="example"][et_pb_map_pin title="Lorem" pin_address="Example Street 2" pin_address_lat="38.71" pin_address_lng="-9.15" zoom_level="18"]Ipsum[/et_pb_map_pin][/et_pb_map]' ) );

		$this->analyze();

		$expected = [
			[ 'et_pb_map', 'address_lat', Declaration::HANDLED ],
			[ 'et_pb_map', 'zoom_level', Declaration::HANDLED ],
			[ 'et_pb_map', 'height', Declaration::HANDLED ],
			[ 'et_pb_map', 'address', Declaration::PARTIAL ],
			[ 'et_pb_map', 'google_api_key', Declaration::IGNORED ],
			[ 'et_pb_map', 'mouse_wheel', Declaration::NOTED ],
			[ 'et_pb_map', 'use_grayscale_filter', Declaration::NOTED ],
			[ 'et_pb_map_pin', 'pin_address_lat', Declaration::HANDLED ],
			[ 'et_pb_map_pin', 'pin_address', Declaration::IGNORED ],
			[ 'et_pb_map_pin', 'title', Declaration::PARTIAL ],
		];

		foreach ( $expected as [ $module, $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( $module, $family, 'desktop' )['status'], $module . ' ' . $family );
		}

		$this->assertSame( 'the iframe title; the map uses address_lat and address_lng', $this->find_row( 'et_pb_map', 'address', 'desktop' )['note'] );
		$this->assertSame( 'the iframe title when the map has no address', $this->find_row( 'et_pb_map_pin', 'title', 'desktop' )['note'] );
		$this->assertNull( $this->find_row( 'et_pb_map', Report::WHOLE_MODULE, '' ) );
		$this->assertNull( $this->find_row( 'et_pb_map_pin', Report::WHOLE_MODULE, '' ) );
	}

	/**
	 * Rows that the map's `accepted` list covers get the status `accepted`
	 * with the reason, sort after the rows to decide, and count in the totals.
	 *
	 * @return void
	 */
	public function test_accepted_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text box_shadow_style="preset1" box_shadow_style_last_edited="on|tablet" box_shadow_style_tablet="preset2" text_font_size="20px"]<p>Lorem</p>[/et_pb_text][et_pb_circle_counter title="Example"][/et_pb_circle_counter]' ) );

		$this->analyze();
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_text', 'box_shadow_style', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_text', 'box_shadow_style', 'tablet' )['status'] );
		$this->assertSame( Report::NO_RULE, $this->find_row( 'et_pb_circle_counter', Report::WHOLE_MODULE, '' )['status'] );

		$this->analyze(
			[
				'map' => $this->map_file(
					[
						'accepted' => [
							[
								'module'  => 'et_pb_text',
								'family'  => 'box_shadow_style',
								'variant' => 'desktop',
								'reason'  => 'Lorem ipsum',
							],
							[
								'module' => 'et_pb_circle_counter',
								'family' => '*',
								'reason' => 'Dolor sit',
							],
						],
					]
				),
			]
		);

		$desktop = $this->find_row( 'et_pb_text', 'box_shadow_style', 'desktop' );
		$this->assertSame( Report::ACCEPTED, $desktop['status'] );
		$this->assertSame( 'accepted: Lorem ipsum', $desktop['note'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_text', 'box_shadow_style', 'tablet' )['status'] );

		$counter = $this->find_row( 'et_pb_circle_counter', Report::WHOLE_MODULE, '' );
		$this->assertSame( Report::ACCEPTED, $counter['status'] );
		$this->assertStringStartsWith( 'accepted: Dolor sit', $counter['note'] );

		$statuses = array_column( WP_CLI::$rows, 'status' );
		$this->assertSame( Declaration::IGNORED, $statuses[0] );
		$this->assertLessThan( array_search( Report::ACCEPTED, $statuses, true ), array_search( Declaration::IGNORED, $statuses, true ) );

		$this->assertTrue( 1 === count( array_filter( $this->messages( 'log' ), fn( $line ) => str_contains( (string) $line, 'accepted 2 (' ) ) ) );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 0', $this->messages( 'log' ) );
	}

	/**
	 * A family of `*` and no variant accept the whole module in every variant.
	 *
	 * @return void
	 */
	public function test_accepted_whole_module_covers_every_variant(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text box_shadow_style="preset1" box_shadow_style_last_edited="on|tablet" box_shadow_style_tablet="preset2"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze(
			[
				'map' => $this->map_file(
					[
						'accepted' => [
							[
								'module'  => 'et_pb_text',
								'family'  => '*',
								'variant' => '',
								'reason'  => 'Lorem',
							],
						],
					]
				),
			]
		);

		$this->assertSame( Report::ACCEPTED, $this->find_row( 'et_pb_text', 'box_shadow_style', 'desktop' )['status'] );
		$this->assertSame( Report::ACCEPTED, $this->find_row( 'et_pb_text', 'box_shadow_style', 'tablet' )['status'] );
	}

	/**
	 * A bad `accepted` list is a map error.
	 *
	 * @dataProvider bad_accepted
	 *
	 * @param mixed  $accepted The `accepted` value.
	 * @param string $message  Part of the error message.
	 * @return void
	 */
	public function test_bad_accepted_is_a_map_error( mixed $accepted, string $message ): void {
		$map = \S3S\WP\DiviMigration\Map::from_array( [ 'accepted' => $accepted ] );

		$this->assertWPError( $map );
		$this->assertStringContainsString( $message, $map->get_error_message() );
	}

	/**
	 * Bad `accepted` values.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function bad_accepted(): array {
		$ok = [
			'module' => 'et_pb_text',
			'family' => 'x',
			'reason' => 'Lorem',
		];

		return [
			'not a list'      => [ [ 'a' => $ok ], 'must be a list' ],
			'entry not array' => [ [ 'et_pb_text' ], 'needs an object at position 0' ],
			'missing reason'  => [
				[
					[
						'module' => 'm',
						'family' => 'f',
					],
				],
				'non-empty string reason at position 0',
			],
			'empty module'    => [ [ array_merge( $ok, [ 'module' => '' ] ) ], 'non-empty string module' ],
			'bad variant'     => [ [ array_merge( $ok, [ 'variant' => 'mobile' ] ) ], 'needs a variant from' ],
			'unknown key'     => [ [ array_merge( $ok, [ 'why' => 'x' ] ) ], 'unknown keys at position 0: why' ],
		];
	}

	/**
	 * `--map` works only with `--coverage`.
	 *
	 * @return void
	 */
	public function test_map_needs_coverage(): void {
		$this->expectException( \WP_CLI_Error::class );
		$this->expectExceptionMessage( 'The --map option works only with --coverage.' );

		$this->command(
			'analyze',
			[],
			[
				'post_type' => self::ANALYZE_TYPES,
				'format'    => 'table',
				'map'       => $this->map_file( [] ),
			]
		);
	}

	/**
	 * A setting whose rule converts some of its values only is `partial`,
	 * with a note that says what is lost.
	 *
	 * @return void
	 */
	public function test_partial_setting(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text text_font="Lorem|700|||||||"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze();

		$row = $this->find_row( 'et_pb_text', 'text_font', 'desktop' );

		$this->assertSame( [ Declaration::PARTIAL, 'small caps and the line color and style are lost' ], [ $row['status'], $row['note'] ] );
	}

	/**
	 * A sticky switch has a `sticky_enabled` row of its own, and turns the
	 * sticky value on.
	 *
	 * @return void
	 */
	public function test_sticky_switch_has_a_row(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text custom_margin__sticky="4px|||" custom_margin__sticky_enabled="on|sticky"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze();

		$switch = $this->find_row( 'et_pb_text', 'custom_margin', 'sticky_enabled' );
		$sticky = $this->find_row( 'et_pb_text', 'custom_margin', 'sticky' );

		$this->assertSame( [ Declaration::IGNORED_META, 1, 1 ], [ $switch['status'], $switch['uses'], $switch['uses_all'] ] );
		$this->assertSame( [ 1, 1 ], [ $sticky['uses'], $sticky['uses_all'] ] );
	}

	/**
	 * A module setting equal to Divi's default counts in `uses_all` only,
	 * and stays out of the totals and of the posts with ignored settings.
	 *
	 * @return void
	 */
	public function test_module_default_value_is_default_only(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text filter_contrast="100%"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze();

		$row = $this->find_row( 'et_pb_text', 'filter_contrast', 'desktop' );

		$this->assertSame( [ 0, 1, 1 ], [ $row['uses'], $row['uses_all'], $row['posts'] ] );
		$this->assertSame( Report::DEFAULT_ONLY . '; CSS filter', $row['note'] );
		$this->assertContains( 'Default-only settings, not in the totals: 1 (1 uses)', $this->messages( 'log' ) );
		$this->assertContains( 'Posts with ignored settings: 0', $this->messages( 'log' ) );
	}

	/**
	 * With `--format=csv`, the rows have the report's fields and no summary
	 * lines are printed.
	 *
	 * @return void
	 */
	public function test_csv_format_shape(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text text_font_size="20px"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze( [ 'format' => 'csv' ] );

		$this->assertSame( Report::FIELDS, WP_CLI::$fields );
		$this->assertNotSame( [], WP_CLI::$rows );
		$this->assertSame( [], $this->messages( 'log' ) );

		foreach ( WP_CLI::$rows as $row ) {
			$this->assertSame( Report::FIELDS, array_keys( $row ) );
		}
	}

	/**
	 * An unknown `--format` stops the output before the summary lines.
	 *
	 * @return void
	 */
	public function test_unknown_format_prints_no_summary(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text text_font_size="20px"]<p>Lorem</p>[/et_pb_text]' ) );

		try {
			$this->analyze( [ 'format' => 'xml' ] );
			$this->fail( 'An unknown format must stop the output.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertSame( 'Unknown format: xml', $e->getMessage() );
		}

		$this->assertSame( [], $this->messages( 'log' ) );
	}

	/**
	 * Divi's page settings have rows of their own: the ones the converter
	 * reads, builder settings without a visual effect, and ignored ones with
	 * their values.
	 *
	 * @return void
	 */
	public function test_page_settings_have_rows(): void {
		$first  = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' ) );
		$second = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Ipsum</p>[/et_pb_text]' ) );

		foreach ( [ $first, $second ] as $id ) {
			update_post_meta( $id, '_et_pb_use_builder', 'on' );
			update_post_meta( $id, '_et_pb_page_layout', 'et_full_width_page' );
		}

		update_post_meta( $second, '_et_pb_custom_css', '.example { color: red; }' );
		update_post_meta( $second, '_et_pb_static_css_file', 'off' );
		update_post_meta( $second, '_et_pb_gutter_width', '' );

		$this->analyze();

		$layout = $this->find_row( Report::PAGE, '_et_pb_page_layout', '' );

		$this->assertSame( Declaration::HANDLED, $layout['status'] );
		$this->assertSame( 2, $layout['posts'] );
		$this->assertSame( min( $first, $second ), $layout['sample'] );
		$this->assertSame( 'convert sets the theme kit page template; builder pages keep the default template; values: et_full_width_page (2)', $layout['note'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( Report::PAGE, '_et_pb_custom_css', '' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( Report::PAGE, '_et_pb_use_builder', '' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $this->find_row( Report::PAGE, '_et_pb_static_css_file', '' )['status'] );
		$this->assertNull( $this->find_row( Report::PAGE, '_et_pb_gutter_width', '' ) );
		$this->assertContains( 'Posts with ignored settings: 1', $this->messages( 'log' ) );
	}

	/**
	 * With `--format=json`, the rows have the report's fields and no
	 * summary lines are printed.
	 *
	 * @return void
	 */
	public function test_json_format_shape(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text text_font_size="20px"]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze( [ 'format' => 'json' ] );

		$this->assertSame( Report::FIELDS, WP_CLI::$fields );
		$this->assertNotSame( [], WP_CLI::$rows );
		$this->assertSame( [], $this->messages( 'log' ) );

		foreach ( WP_CLI::$rows as $row ) {
			$this->assertSame( Report::FIELDS, array_keys( $row ) );
			$this->assertIsString( $row['status'] );
			$this->assertIsInt( $row['uses'] );
			$this->assertIsInt( $row['posts'] );
			$this->assertIsInt( $row['sample'] );
		}
	}

	/**
	 * The settings a Global Preset gives a module count as the module's own.
	 *
	 * @return void
	 */
	public function test_preset_settings_count(): void {
		update_option(
			'et_divi',
			[
				'builder_global_presets' => (object) [
					'et_pb_text' => (object) [
						'default' => 'lorem',
						'presets' => (object) [
							'lorem' => (object) [ 'settings' => (object) [ 'text_shadow_style' => 'preset1' ] ],
						],
					],
				],
			]
		);

		$this->insert_post( $this->divi_page( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' ) );

		$this->analyze();

		$this->assertSame( Declaration::IGNORED, $this->find_row( 'et_pb_text', 'text_shadow_style', 'desktop' )['status'] );
	}

	/**
	 * Builder settings without a visual effect are `ignored-meta`, and the
	 * settings the converter reads for every module are handled.
	 *
	 * @return void
	 */
	public function test_builder_settings_are_meta(): void {
		$report = new Report( Converter::create()->rules() );

		$report->add_content( 1, ( new Parser() )->parse( '[et_pb_text _builder_version="4.9.11" hover_enabled="0" admin_label="Lorem" _module_preset="default"]<p>Lorem</p>[/et_pb_text]' ) );

		$statuses = array_column( $report->rows(), 'status', 'family' );

		$this->assertSame( Declaration::IGNORED_META, $statuses['_builder_version'] );
		$this->assertSame( Declaration::IGNORED_META, $statuses['hover_enabled'] );
		$this->assertSame( Declaration::HANDLED, $statuses['admin_label'] );
		$this->assertSame( Declaration::HANDLED, $statuses['_module_preset'] );
	}

	/**
	 * The image rules convert the box shadow, outer shadows only, and the
	 * menu rules convert the active link color.
	 *
	 * @return void
	 */
	public function test_image_box_shadow_and_menu_active_link_color(): void {
		$report = new Report( Converter::create()->rules() );

		$report->add_content( 1, ( new Parser() )->parse( '[et_pb_image src="https://example.com/lorem.jpg" box_shadow_style="preset2" box_shadow_blur="20px" box_shadow_position="inner"][/et_pb_image][et_pb_fullwidth_image src="https://example.com/lorem.jpg" box_shadow_style="preset1" box_shadow_color="#112233"][/et_pb_fullwidth_image][et_pb_menu active_link_color="#112233"][/et_pb_menu][et_pb_fullwidth_menu active_link_color="#112233"][/et_pb_fullwidth_menu]' ) );

		$statuses = [];

		foreach ( $report->rows() as $row ) {
			$statuses[ $row['module'] . ' ' . $row['family'] . ' ' . $row['variant'] ] = $row['status'];
		}

		$this->assertSame( Declaration::PARTIAL, $statuses['et_pb_image box_shadow_style desktop'] );
		$this->assertSame( Declaration::PARTIAL, $statuses['et_pb_image box_shadow_position desktop'] );
		$this->assertSame( Declaration::HANDLED, $statuses['et_pb_image box_shadow_blur desktop'] );
		$this->assertSame( Declaration::PARTIAL, $statuses['et_pb_fullwidth_image box_shadow_style desktop'] );
		$this->assertSame( Declaration::HANDLED, $statuses['et_pb_fullwidth_image box_shadow_color desktop'] );
		$this->assertSame( Declaration::HANDLED, $statuses['et_pb_menu active_link_color desktop'] );
		$this->assertSame( Declaration::HANDLED, $statuses['et_pb_fullwidth_menu active_link_color desktop'] );
	}

	/**
	 * Every default rule declares the settings it reads.
	 *
	 * @return void
	 */
	public function test_default_rules_declare_coverage(): void {
		foreach ( Converter::create( new Map() )->rules() as $tag => $rule ) {
			$this->assertInstanceOf( Covered::class, $rule, $tag );
			$this->assertArrayHasKey( $tag, $rule->coverage( $tag ), $tag );
		}
	}

	/**
	 * Splits attribute names into a family and a variant.
	 *
	 * @return void
	 */
	public function test_split_attribute_names(): void {
		$this->assertSame( [ 'background_color', 'hover_enabled' ], Declaration::split( 'background_color__hover_enabled' ) );
		$this->assertSame( [ 'background', 'last_edited' ], Declaration::split( 'background_last_edited' ) );
		$this->assertSame( [ 'content', 'phone' ], Declaration::split( 'content_phone' ) );
		$this->assertSame( [ 'hover_enabled', 'desktop' ], Declaration::split( 'hover_enabled' ) );
		$this->assertSame( [ 'padding_mobile', 'desktop' ], Declaration::split( 'padding_mobile' ) );
	}

	/**
	 * A shortcode in a module's text that is not a Divi module has a row,
	 * which says in which modules convert keeps or drops it. Words in
	 * brackets are not shortcodes.
	 *
	 * @return void
	 */
	public function test_other_shortcodes_have_rows(): void {
		add_shortcode( 'lorem_slider', '__return_empty_string' );
		add_shortcode( 'ipsum_list', '__return_empty_string' );

		$id = $this->insert_post( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][lorem_slider id="1"][et_pb_text]<p>[ipsum_list count="2"] [Note]</p>[/et_pb_text][et_pb_code][ipsum_list count="3"][/et_pb_code][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->analyze();

		$this->assertSame(
			[
				'module'   => 'ipsum_list',
				'family'   => Report::WHOLE_MODULE,
				'variant'  => '',
				'status'   => Report::NO_RULE,
				'uses'     => 2,
				'uses_all' => 2,
				'posts'    => 1,
				'sample'   => $id,
				'note'     => 'not a Divi module; convert keeps it in the text of et_pb_code, et_pb_text',
			],
			$this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' )
		);
		$this->assertSame( 'not a Divi module; convert keeps it in the text of et_pb_column', $this->find_row( 'lorem_slider', Report::WHOLE_MODULE, '' )['note'] );
		$this->assertNull( $this->find_row( 'Note', Report::WHOLE_MODULE, '' ) );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
	}

	/**
	 * Convert keeps the text of a column, with its shortcodes, before the
	 * Text module that follows it, as the shortcode rows say.
	 *
	 * @return void
	 */
	public function test_convert_keeps_column_text(): void {
		$specs = (string) wp_json_encode( Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][lorem_slider id="1"][et_pb_text]<p>[ipsum_list count="2"]</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ) );

		$slider = strpos( $specs, 'lorem_slider' );
		$list   = strpos( $specs, 'ipsum_list' );

		$this->assertIsInt( $slider );
		$this->assertIsInt( $list );
		$this->assertLessThan( $list, $slider );
	}

	/**
	 * A shortcode that wraps modules in a column has a note that convert
	 * drops it there. The same shortcode closed in the column's text stays.
	 *
	 * @return void
	 */
	public function test_wrapping_shortcode_note_says_convert_drops_it(): void {
		add_shortcode( 'lorem_restrict', '__return_empty_string' );

		$this->insert_post( $this->divi_page( '[lorem_restrict level="2"][et_pb_text]<p>Lorem</p>[/et_pb_text][/lorem_restrict][lorem_restrict level="3"]Ipsum[/lorem_restrict]' ) );

		$this->analyze();

		$row = $this->find_row( 'lorem_restrict', Report::WHOLE_MODULE, '' );

		$this->assertSame( Report::NO_RULE, $row['status'] );
		$this->assertSame( 2, $row['uses'] );
		$this->assertSame( 'not a Divi module; convert keeps it in the text of et_pb_column; convert drops it where it wraps modules in et_pb_column', $row['note'] );
	}

	/**
	 * A shortcode that the map's `shortcodes` replaces is partial: the map
	 * replaces it only when it stands alone, and only when its attributes
	 * match an entry's `attrs`.
	 *
	 * @return void
	 */
	public function test_mapped_shortcode_is_partial(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text]<p>[ipsum_list count="2"]</p><p>[lorem_form id="1"]</p>[/et_pb_text]' ) );

		$map = $this->map_file(
			[
				'shortcodes' => [
					'ipsum_list' => 'skip',
					'lorem_form' => [
						[
							'attrs'  => [ 'id' => '1' ],
							'markup' => '<p>Lorem</p>',
						],
					],
				],
			]
		);

		$this->analyze( [ 'map' => $map ] );

		$list = $this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' );
		$form = $this->find_row( 'lorem_form', Report::WHOLE_MODULE, '' );

		$this->assertSame( Declaration::PARTIAL, $list['status'] );
		$this->assertSame( 'not a Divi module; map: shortcodes, only when it stands alone in a paragraph or block; convert keeps it in the text of et_pb_text', $list['note'] );
		$this->assertSame( Declaration::PARTIAL, $form['status'] );
		$this->assertSame( 'not a Divi module; map: shortcodes, only when it stands alone in a paragraph or block and its attrs match; convert keeps it in the text of et_pb_text', $form['note'] );
	}

	/**
	 * Divi's `[button]` is partial: convert turns it into a Button block only
	 * when it stands alone in a paragraph.
	 *
	 * @return void
	 */
	public function test_button_shortcode_is_partial(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text]<p>[button link="https://example.org"]Lorem[/button]</p>[/et_pb_text]' ) );

		$this->analyze();

		$row = $this->find_row( 'button', Report::WHOLE_MODULE, '' );

		$this->assertSame( Declaration::PARTIAL, $row['status'] );
		$this->assertSame( 'not a Divi module; convert turns it into a Button block only when it stands alone in a paragraph; convert keeps it in the text of et_pb_text', $row['note'] );
	}

	/**
	 * Builder settings of sections, slides and pages without a visual
	 * effect are `ignored-meta`.
	 *
	 * @return void
	 */
	public function test_builder_only_keys_are_meta(): void {
		$id = $this->insert_post( '[et_pb_section bb_built="1"][et_pb_row][et_pb_column type="4_4"][et_pb_slider][et_pb_slide heading="Lorem" admin_title="Ipsum"][/et_pb_slide][/et_pb_slider][/et_pb_column][/et_pb_row][/et_pb_section]' );

		update_post_meta( $id, '_et_pb_ab_current_shortcode', '[et_pb_split_track id="1" /]' );
		update_post_meta( $id, '_et_pb_ab_stats_refresh_interval', 'hourly' );

		$this->analyze();

		$this->assertSame( Declaration::IGNORED_META, $this->find_row( 'et_pb_section', 'bb_built', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $this->find_row( 'et_pb_slide', 'admin_title', 'desktop' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $this->find_row( Report::PAGE, '_et_pb_ab_current_shortcode', '' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $this->find_row( Report::PAGE, '_et_pb_ab_stats_refresh_interval', '' )['status'] );
	}

	/**
	 * Page settings count only with a value that changes the page: dot
	 * navigation `on`, a navigation setting `on` or `no`, and a value that
	 * differs from Divi's default.
	 *
	 * @return void
	 */
	public function test_page_settings_count_values_with_an_effect(): void {
		$first  = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Lorem</p>[/et_pb_text]' ) );
		$second = $this->insert_post( $this->divi_page( '[et_pb_text]<p>Ipsum</p>[/et_pb_text]' ) );

		update_post_meta( $first, '_et_pb_side_nav', 'off' );
		update_post_meta( $second, '_et_pb_side_nav', 'on' );
		update_post_meta( $first, '_et_pb_post_hide_nav', 'default' );
		update_post_meta( $first, '_et_pb_gutter_width', '3' );
		update_post_meta( $first, '_et_pb_section_background_color', '#FFFFFF' );

		$this->analyze();

		$side_nav = $this->find_row( Report::PAGE, '_et_pb_side_nav', '' );
		$hide_nav = $this->find_row( Report::PAGE, '_et_pb_post_hide_nav', '' );

		$this->assertSame( [ 1, 2, 1, $second ], [ $side_nav['uses'], $side_nav['uses_all'], $side_nav['posts'], $side_nav['sample'] ] );
		$this->assertSame( [ 0, 1 ], [ $hide_nav['uses'], $hide_nav['uses_all'] ] );
		$this->assertStringStartsWith( Report::DEFAULT_ONLY, $hide_nav['note'] );
		$this->assertSame( 0, $this->find_row( Report::PAGE, '_et_pb_gutter_width', '' )['uses'] );
		$this->assertSame( 0, $this->find_row( Report::PAGE, '_et_pb_section_background_color', '' )['uses'] );
	}

	/**
	 * The site's gutter width is the default of the page gutter width.
	 *
	 * @return void
	 */
	public function test_site_gutter_width_is_the_page_default(): void {
		$report = new Report( Converter::create()->rules(), new Map(), [ '_et_pb_gutter_width' => '2' ] );

		$report->add_meta( 1, [ '_et_pb_gutter_width' => [ '2' ] ] );
		$report->add_meta( 2, [ '_et_pb_gutter_width' => [ '3' ] ] );

		$row = $report->rows()[0];

		$this->assertSame( [ 1, 2, 2 ], [ $row['uses'], $row['uses_all'], $row['sample'] ] );
	}

	/**
	 * Values that Divi does not read, or that equal its default, count in
	 * `uses_all` only, and their rows come last with a `default-only` note.
	 * The totals leave them out and say how many there are.
	 *
	 * @return void
	 */
	public function test_values_without_effect_are_default_only(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text header_text_shadow_style="none" header_text_shadow_blur_strength="0.1em" text_text_shadow_style="preset2" text_text_shadow_blur_strength="0.2em" box_shadow_style="none" box_shadow_blur="10px" use_border_color="off" border_color="#000000" z_index_tablet="5" custom_padding__hover="1px|||"]<p>Lorem</p>[/et_pb_text]' ) );
		$this->insert_post( $this->divi_page( '[et_pb_text text_text_shadow_style="preset2" z_index_tablet="6" z_index_last_edited="on|tablet" custom_padding__hover="2px|||" custom_padding__hover_enabled="on|hover"]<p>Ipsum</p>[/et_pb_text]' ) );

		$this->analyze();

		$uses = [];

		foreach ( [ 'header_text_shadow_style', 'header_text_shadow_blur_strength', 'text_text_shadow_blur_strength', 'box_shadow_style', 'box_shadow_blur', 'use_border_color', 'border_color' ] as $family ) {
			$row = $this->find_row( 'et_pb_text', $family, 'desktop' );

			$uses[ $family ] = [ $row['uses'], $row['uses_all'] ];
		}

		$this->assertSame(
			[
				'header_text_shadow_style'         => [ 0, 1 ],
				'header_text_shadow_blur_strength' => [ 0, 1 ],
				'text_text_shadow_blur_strength'   => [ 1, 1 ],
				'box_shadow_style'                 => [ 0, 1 ],
				'box_shadow_blur'                  => [ 0, 1 ],
				'use_border_color'                 => [ 0, 1 ],
				'border_color'                     => [ 0, 1 ],
			],
			$uses
		);

		$z_index = $this->find_row( 'et_pb_text', 'z_index', 'tablet' );
		$padding = $this->find_row( 'et_pb_text', 'custom_padding', 'hover' );

		$this->assertSame( [ 1, 2 ], [ $z_index['uses'], $z_index['uses_all'] ] );
		$this->assertSame( [ 1, 2 ], [ $padding['uses'], $padding['uses_all'] ] );

		$blur = $this->find_row( 'et_pb_text', 'box_shadow_blur', 'desktop' );

		$this->assertSame( Declaration::IGNORED, $blur['status'] );
		$this->assertSame( Report::DEFAULT_ONLY, $blur['note'] );

		$first_default = array_search( 0, array_column( WP_CLI::$rows, 'uses' ), true );

		$this->assertIsInt( $first_default );
		$this->assertSame( [ 0 ], array_values( array_unique( array_column( array_slice( WP_CLI::$rows, $first_default ), 'uses' ) ) ) );
		$this->assertContains( 'Default-only settings, not in the totals: 6 (6 uses)', $this->messages( 'log' ) );
	}

	/**
	 * Divi switches the module background's hover, sticky and responsive
	 * values with one switch per group.
	 *
	 * @return void
	 */
	public function test_background_values_use_the_background_switch(): void {
		$attrs = [
			'background_color__hover'   => '#000000',
			'background__hover_enabled' => 'on|hover',
		];

		$this->assertTrue( Effect::module( 'background_color__hover', '#000000', $attrs ) );
		$this->assertFalse( Effect::module( 'background_color__hover', '#000000', [ 'background_color__hover_enabled' => 'on|hover' ] ) );
		$this->assertTrue( Effect::module( 'background_image_tablet', 'https://example.org/a.jpg', [ 'background_last_edited' => 'on|tablet' ] ) );
		$this->assertFalse( Effect::module( 'background_layout_tablet', 'dark', [ 'background_last_edited' => 'on|tablet' ] ) );
		$this->assertFalse( Effect::module( 'box_shadow_blur_image', '4px', [ 'box_shadow_style' => 'preset1' ] ) );
		$this->assertTrue( Effect::module( 'box_shadow_blur_image', '4px', [ 'box_shadow_style_image' => 'preset1' ] ) );
		$this->assertFalse( Effect::module( 'link_option_url_new_window', 'on', [] ) );
		$this->assertFalse( Effect::module( 'hover_transition_duration', '300ms', [] ) );
		$this->assertTrue( Effect::module( 'hover_transition_duration', '500ms', [] ) );
	}

	/**
	 * The structure rules declare the old row width, the row settings per
	 * column, the specialty inner width, the custom CSS, the image alignment
	 * per viewport and the image bottom space.
	 *
	 * @return void
	 */
	public function test_structure_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_section specialty="on" inner_width="90%" inner_max_width="1200px" transparent_background="on" custom_css_main_element="color: #112233;" alt="Lorem" title_text="Ipsum" _builder_version="3.0.47"][et_pb_column type="1_2"][et_pb_row_inner][et_pb_column_inner type="1_2" saved_specialty_column_type="1_2"][/et_pb_column_inner][/et_pb_row_inner][/et_pb_column][/et_pb_section]' ) );
		$this->insert_post( $this->divi_page( '[et_pb_section][et_pb_row use_custom_width="on" width_unit="off" custom_width_percent="70%" make_fullwidth="on" make_equal="on" bg_img_1="https://example.org/a.jpg" background_position_1="top_left" parallax_1="on" parallax_method_1="off" use_background_color_gradient_1="on" padding_1_tablet="10px|||" padding_1_last_edited="on|tablet"][et_pb_column type="4_4"][et_pb_image src="https://example.org/b.jpg" align_tablet="center" align_last_edited="on|tablet" show_bottom_space="off" sticky="on" always_center_on_mobile="on"][/et_pb_image][/et_pb_column][/et_pb_row][/et_pb_section]' ) );

		$this->analyze();

		$expected = [
			[ 'et_pb_section', 'inner_width', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_section', 'inner_max_width', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_section', 'transparent_background', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_section', 'custom_css_main_element', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_section', 'alt', 'desktop', Declaration::IGNORED_META ],
			[ 'et_pb_section', 'title_text', 'desktop', Declaration::IGNORED_META ],
			[ 'et_pb_column_inner', 'saved_specialty_column_type', 'desktop', Declaration::IGNORED_META ],
			[ 'et_pb_row', 'use_custom_width', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'width_unit', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'custom_width_percent', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'make_fullwidth', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'make_equal', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'bg_img_1', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'background_position_1', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'parallax_1', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_row', 'parallax_method_1', 'desktop', Declaration::PARTIAL ],
			[ 'et_pb_row', 'use_background_color_gradient_1', 'desktop', Declaration::NOTED ],
			[ 'et_pb_row', 'padding_1', 'tablet', Declaration::HANDLED ],
			[ 'et_pb_image', 'align', 'tablet', Declaration::HANDLED ],
			[ 'et_pb_image', 'show_bottom_space', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_image', 'sticky', 'desktop', Declaration::HANDLED ],
			[ 'et_pb_image', 'always_center_on_mobile', 'desktop', Declaration::HANDLED ],
		];

		foreach ( $expected as [ $module, $family, $variant, $status ] ) {
			$this->assertSame( $status, $this->find_row( $module, $family, $variant )['status'], $module . ' ' . $family . ' ' . $variant );
		}
	}

	/**
	 * The old row width settings, the parallax method and the row settings
	 * per column have an effect with Divi's switches only.
	 *
	 * @return void
	 */
	public function test_structure_values_with_an_effect(): void {
		$this->assertFalse( Effect::module( 'make_fullwidth', 'off', [] ) );
		$this->assertFalse( Effect::module( 'make_equal', 'off', [] ) );
		$this->assertFalse( Effect::module( 'width_unit', 'off', [ 'use_custom_width' => 'off' ] ) );
		$this->assertTrue( Effect::module( 'custom_width_px', '700px', [ 'use_custom_width' => 'on' ] ) );
		$this->assertFalse( Effect::module( 'parallax_method_1', 'off', [] ) );
		$this->assertTrue( Effect::module( 'parallax_method_1', 'off', [ 'parallax_1' => 'on' ] ) );
		$this->assertFalse( Effect::module( 'parallax_2', 'off', [] ) );
		$this->assertFalse( Effect::module( 'show_bottom_space', 'on', [] ) );
		$this->assertTrue( Effect::page( '_et_pb_show_title', 'off' ) );
		$this->assertFalse( Effect::page( '_et_pb_show_title', 'on' ) );
	}

	/**
	 * A global module counts as Divi renders it. The Library item's
	 * settings replace the page copy's, the page keeps the settings that the
	 * item leaves out of the sync and the settings that the item does not
	 * set, and the item's modules replace the page copy's when the item
	 * syncs its content. The Library item itself counts too.
	 *
	 * @return void
	 */
	public function test_global_module_counts_as_divi_renders_it(): void {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields( $layout, [ 'post_content' => sprintf( '[et_pb_section global_module="%d" inner_shadow="on" custom_padding="10px||10px||true|false"][et_pb_row][et_pb_column type="4_4"][et_pb_text text_orientation="center"]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]', $layout ) ] );

		update_post_meta( $layout, '_et_pb_excluded_global_options', wp_slash( wp_json_encode( [ 'custom_padding' ] ) ) );

		$this->insert_post( sprintf( '[et_pb_section global_module="%d" inner_shadow="off" custom_padding="20px||20px||true|false" min_height="300px"][et_pb_row][et_pb_column type="4_4"][et_pb_text text_orientation="right" header_level="h3"]Ipsum[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]', $layout ), 0, 'page' );

		$this->analyze();

		$expected = [
			[ 'et_pb_section', 'inner_shadow', 2, 2 ],
			[ 'et_pb_section', 'custom_padding', 1, 2 ],
			[ 'et_pb_section', 'min_height', 1, 1 ],
			[ 'et_pb_text', 'text_orientation', 2, 2 ],
			[ 'et_pb_section', 'global_module', 2, 2 ],
		];

		foreach ( $expected as [ $module, $family, $uses, $uses_all ] ) {
			$row = $this->find_row( $module, $family, 'desktop' );

			$this->assertSame( [ $uses, $uses_all ], [ $row['uses'], $row['uses_all'] ], $module . ' ' . $family );
		}

		$this->assertNull( $this->find_row( 'et_pb_text', 'header_level', 'desktop' ) );
	}

	/**
	 * A global module whose Library item is missing counts with the page
	 * copy, as Divi renders it.
	 *
	 * @return void
	 */
	public function test_global_module_without_library_item_counts_the_page_copy(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text global_module="999999" text_orientation="right"]Lorem[/et_pb_text]' ), 0, 'page' );

		$this->analyze();

		$this->assertSame( 1, $this->find_row( 'et_pb_text', 'text_orientation', 'desktop' )['uses'] );
	}

	/**
	 * A global module whose Library item has no excluded settings meta, and
	 * whose page copy has no `saved_tabs`, counts the page's modules and the
	 * item's settings, as Divi renders it.
	 *
	 * @return void
	 */
	public function test_legacy_global_module_counts_the_page_content(): void {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields( $layout, [ 'post_content' => '[et_pb_section inner_shadow="on"][et_pb_row][et_pb_column type="4_4"][et_pb_text text_orientation="center"]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ] );

		$this->insert_post( sprintf( '[et_pb_section global_module="%d"][et_pb_row][et_pb_column type="4_4"][et_pb_text text_orientation="right" header_level="h3"]Ipsum[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]', $layout ), 0, 'page' );

		$this->analyze();

		$this->assertSame( 2, $this->find_row( 'et_pb_section', 'inner_shadow', 'desktop' )['uses'] );
		$this->assertSame( 2, $this->find_row( 'et_pb_text', 'text_orientation', 'desktop' )['uses'] );
		$this->assertSame( 1, $this->find_row( 'et_pb_text', 'header_level', 'desktop' )['uses_all'] );
	}

	/**
	 * A slider's background settings apply to each slide without its own
	 * value.
	 *
	 * @return void
	 */
	public function test_slider_background_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_slider background_image="https://example.com/lorem.png" use_background_color_gradient="on" parallax="on" background_video_mp4="https://example.com/lorem.mp4"][et_pb_slide heading="Lorem" background_video_webm="https://example.com/lorem.webm"]Lorem[/et_pb_slide][/et_pb_slider]' ), 0, 'page' );

		$this->analyze();

		$expected = [
			[ 'et_pb_slider', 'background_image', Declaration::HANDLED ],
			[ 'et_pb_slider', 'use_background_color_gradient', Declaration::NOTED ],
			[ 'et_pb_slider', 'parallax', Declaration::NOTED ],
			[ 'et_pb_slider', 'background_video_mp4', Declaration::NOTED ],
			[ 'et_pb_slide', 'background_video_webm', Declaration::NOTED ],
		];

		foreach ( $expected as [ $module, $family, $status ] ) {
			$this->assertSame( $status, $this->find_row( $module, $family, 'desktop' )['status'], $module . ' ' . $family );
		}
	}

	/**
	 * The `outstand-carousel` target handles a slide's tablet, phone and
	 * hover backgrounds, and the slider's for each slide without its own.
	 * The `core-cover` target drops them.
	 *
	 * @return void
	 */
	public function test_slide_background_variant_rows(): void {
		$this->insert_post( $this->divi_page( '[et_pb_slider background_color_tablet="#223344" background_last_edited="on|tablet" parallax="on" background_image="https://example.com/lorem.png"][et_pb_slide heading="Lorem" background_color_phone="#445566" background__hover_enabled="on|hover" background_color__hover="#556677"]Lorem[/et_pb_slide][/et_pb_slider]' ), 0, 'page' );

		$this->analyze();

		foreach ( [ [ 'et_pb_slider', 'tablet' ], [ 'et_pb_slide', 'phone' ], [ 'et_pb_slide', 'hover' ] ] as [ $module, $variant ] ) {
			$row = $this->find_row( $module, 'background_color', $variant );

			$this->assertSame( Declaration::IGNORED, $row['status'], $module . ' ' . $variant );
			$this->assertSame( 'the core-cover target drops it', $row['note'], $module . ' ' . $variant );
		}

		$this->assertSame( Declaration::NOTED, $this->find_row( 'et_pb_slider', 'parallax', 'desktop' )['status'] );

		$this->analyze( [ 'map' => $this->map_file( [ 'targets' => [ 'carousel' => 'outstand-carousel' ] ] ) ] );

		foreach ( [ [ 'et_pb_slider', 'tablet' ], [ 'et_pb_slide', 'phone' ], [ 'et_pb_slide', 'hover' ] ] as [ $module, $variant ] ) {
			$this->assertSame( Declaration::HANDLED, $this->find_row( $module, 'background_color', $variant )['status'], $module . ' ' . $variant );
		}

		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slider', 'parallax', 'desktop' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slider', 'background_image', 'desktop' )['status'] );
	}

	/**
	 * A slide's tablet and hover values count when the slide, or the slider
	 * for a slide without its own switch, turns them on.
	 *
	 * @return void
	 */
	public function test_slide_counts_the_slider_background_switches(): void {
		$slide = '[et_pb_slide heading="Lorem" background_color_tablet="#223344" background_color__hover="#445566"%s]Lorem[/et_pb_slide]';
		$cases = [
			'slider switches'  => [ ' background_last_edited="on|tablet" background__hover_enabled="on|hover"', '', 1 ],
			'own switches off' => [ ' background_last_edited="on|tablet" background__hover_enabled="on|hover"', ' background_last_edited="off|desktop" background__hover_enabled="off|desktop"', 0 ],
			'no switches'      => [ '', '', 0 ],
		];

		foreach ( $cases as $label => [ $slider, $own, $uses ] ) {
			$post_id = $this->insert_post( $this->divi_page( sprintf( '[et_pb_slider%s]%s[/et_pb_slider]', $slider, sprintf( $slide, $own ) ) ), 0, 'page' );

			$this->analyze();

			$this->assertSame( $uses, $this->find_row( 'et_pb_slide', 'background_color', 'tablet' )['uses'], $label . ' tablet' );
			$this->assertSame( $uses, $this->find_row( 'et_pb_slide', 'background_color', 'hover' )['uses'], $label . ' hover' );

			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * A row's `title_text` is not a row setting, so it is builder meta
	 * without a use.
	 *
	 * @return void
	 */
	public function test_row_title_text_is_meta(): void {
		$this->insert_post( '[et_pb_section][et_pb_row title_text="Lorem"][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]', 0, 'page' );

		$this->analyze();

		$row = $this->find_row( 'et_pb_row', 'title_text', 'desktop' );

		$this->assertSame( Declaration::IGNORED_META, $row['status'] );
		$this->assertSame( [ 0, 1 ], [ $row['uses'], $row['uses_all'] ] );
	}

	/**
	 * Runs `analyze --coverage`.
	 *
	 * @param array $assoc_args Extra associative arguments.
	 * @return void
	 */
	private function analyze( array $assoc_args = [] ): void {
		$this->command(
			'analyze',
			[],
			array_merge(
				[
					'post_type' => self::ANALYZE_TYPES,
					'format'    => 'table',
					'coverage'  => true,
				],
				$assoc_args
			)
		);
	}

	/**
	 * Returns a row of the last report, or null.
	 *
	 * @param string $module  Module tag.
	 * @param string $family  Setting family.
	 * @param string $variant Variant.
	 * @return array|null
	 */
	private function find_row( string $module, string $family, string $variant ): ?array {
		foreach ( WP_CLI::$rows as $row ) {
			if ( $row['module'] === $module && $row['family'] === $family && $row['variant'] === $variant ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Writes a migration map to a temporary file, removed after the test.
	 *
	 * @param array $data Map data.
	 * @return string File path.
	 */
	private function map_file( array $data ): string {
		$map = wp_tempnam( 'divi-migration-map' );

		$this->files[] = $map;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents( $map, (string) wp_json_encode( (object) $data ) );

		return $map;
	}
}
