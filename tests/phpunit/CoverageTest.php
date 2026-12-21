<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Coverage\Declaration;
use S3S\WP\DiviMigration\Coverage\Effect;
use S3S\WP\DiviMigration\Coverage\Report;
use S3S\WP\DiviMigration\Map;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Rules\Covered;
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
	 * Removes the temporary files.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}

		$this->files = [];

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
					'tablet'      => Declaration::IGNORED,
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
		$id = $this->insert_post( $this->divi_page( '[et_pb_team_member name="Example"][/et_pb_team_member][et_pb_slider][et_pb_slide heading="Lorem" video_url="https://example.org/a.mp4"][/et_pb_slide][/et_pb_slider]' ) );

		$this->analyze();

		$this->assertSame(
			[
				'module'   => 'et_pb_team_member',
				'family'   => Report::WHOLE_MODULE,
				'variant'  => '',
				'status'   => Report::NO_RULE,
				'uses'     => 1,
				'uses_all' => 1,
				'posts'    => 1,
				'sample'   => $id,
				'note'     => 'fallback: kept in a hidden marker',
			],
			$this->find_row( 'et_pb_team_member', Report::WHOLE_MODULE, '' )
		);
		$this->assertSame( Declaration::HANDLED, $this->find_row( 'et_pb_slide', 'heading', 'desktop' )['status'] );
		$this->assertSame( Declaration::NOTED, $this->find_row( 'et_pb_slide', 'video_url', 'desktop' )['status'] );
		$this->assertSame( 'slide video', $this->find_row( 'et_pb_slide', 'video_url', 'desktop' )['note'] );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
	}

	/**
	 * A module that the map skips or replaces says so.
	 *
	 * @return void
	 */
	public function test_map_action_is_noted(): void {
		$this->insert_post( $this->divi_page( '[et_pb_team_member name="Example"][/et_pb_team_member][et_pb_code]Lorem[/et_pb_code]' ) );

		$map = wp_tempnam( 'divi-migration-map' );

		$this->files[] = $map;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents(
			$map,
			(string) wp_json_encode(
				[
					'modules' => [
						'et_pb_team_member' => 'skip',
						'et_pb_code'        => [ 'markup' => '<!-- wp:separator /-->' ],
					],
				]
			)
		);

		$this->analyze( [ 'map' => $map ] );

		$member = $this->find_row( 'et_pb_team_member', Report::WHOLE_MODULE, '' );
		$code   = $this->find_row( 'et_pb_code', Report::WHOLE_MODULE, '' );

		$this->assertSame( [ Report::NO_RULE, 'map: skip' ], [ $member['status'], $member['note'] ] );
		$this->assertSame( [ Declaration::HANDLED, 'map: replace' ], [ $code['status'], $code['note'] ] );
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

		$this->assertSame( Declaration::IGNORED, $layout['status'] );
		$this->assertSame( 2, $layout['posts'] );
		$this->assertSame( min( $first, $second ), $layout['sample'] );
		$this->assertSame( 'values: et_full_width_page (2)', $layout['note'] );
		$this->assertSame( Declaration::IGNORED, $this->find_row( Report::PAGE, '_et_pb_custom_css', '' )['status'] );
		$this->assertSame( Declaration::HANDLED, $this->find_row( Report::PAGE, '_et_pb_use_builder', '' )['status'] );
		$this->assertSame( Declaration::IGNORED_META, $this->find_row( Report::PAGE, '_et_pb_static_css_file', '' )['status'] );
		$this->assertNull( $this->find_row( Report::PAGE, '_et_pb_gutter_width', '' ) );
		$this->assertContains( 'Posts with ignored settings: 2', $this->messages( 'log' ) );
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
		$this->assertSame( 'not a Divi module; convert drops it in et_pb_column', $this->find_row( 'lorem_slider', Report::WHOLE_MODULE, '' )['note'] );
		$this->assertNull( $this->find_row( 'Note', Report::WHOLE_MODULE, '' ) );
		$this->assertContains( 'Posts with modules or shortcodes without a rule: 1', $this->messages( 'log' ) );
	}

	/**
	 * Convert drops the text of a column, with its shortcodes, and keeps
	 * the text of a Text module, as the shortcode rows say.
	 *
	 * @return void
	 */
	public function test_convert_drops_column_text(): void {
		$specs = (string) wp_json_encode( Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][lorem_slider id="1"][et_pb_text]<p>[ipsum_list count="2"]</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' ) );

		$this->assertStringNotContainsString( 'lorem_slider', $specs );
		$this->assertStringContainsString( 'ipsum_list', $specs );
	}

	/**
	 * A shortcode that the map's `shortcodes` replaces is handled.
	 *
	 * @return void
	 */
	public function test_mapped_shortcode_is_handled(): void {
		$this->insert_post( $this->divi_page( '[et_pb_text]<p>[ipsum_list count="2"]</p>[/et_pb_text]' ) );

		$map = wp_tempnam( 'divi-migration-map' );

		$this->files[] = $map;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents( $map, (string) wp_json_encode( [ 'shortcodes' => [ 'ipsum_list' => 'skip' ] ] ) );

		$this->analyze( [ 'map' => $map ] );

		$row = $this->find_row( 'ipsum_list', Report::WHOLE_MODULE, '' );

		$this->assertSame( Declaration::HANDLED, $row['status'] );
		$this->assertSame( 'not a Divi module; map: shortcodes; convert keeps it in the text of et_pb_text', $row['note'] );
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
}
