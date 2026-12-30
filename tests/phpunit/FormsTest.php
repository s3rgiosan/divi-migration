<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Spec;
use S3S\WP\DiviMigration\Targets\FormData;
use S3S\WP\DiviMigration\Targets\FormTarget;
use WP_Block_Type_Registry;

/**
 * Tests how contact forms and Bloom opt-ins convert without a form plugin,
 * and with a form target that creates forms once.
 */
class FormsTest extends TestCase {

	/**
	 * Divi contact form module.
	 */
	const CONTACT_FORM = '[et_pb_contact_form title="Lorem contact" email="admin@example.com"][et_pb_contact_field field_title="Name" field_type="input"][/et_pb_contact_field][/et_pb_contact_form]';

	/**
	 * Text module that holds a Bloom opt-in shortcode on its own.
	 */
	const BLOOM_OPTIN = '[et_pb_text]<p>[et_bloom_inline optin_id="optin_1"]</p>[/et_pb_text]';

	/**
	 * Hint that `markup` gives when a form needs a user.
	 */
	const USER_HINT = 'No user is set. Run the command with --user=<admin>: WS Form creates forms only for a user who may.';

	/**
	 * Fake form target.
	 *
	 * @var object
	 */
	private object $target;

	/**
	 * Saves the Bloom opt-in that the tests use.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		update_option(
			'et_bloom_options',
			[
				'optin_1' => [
					'optin_name'      => 'Lorem optin',
					'optin_title'     => '&lt;h2&gt;Lorem ipsum&lt;/h2&gt;',
					'email_text'      => 'Email',
					'button_text'     => 'Join',
					'success_message' => 'Thank you',
				],
			]
		);
	}

	/**
	 * Without WS Form, a contact form falls back: the `fallback` column lists
	 * it with its fields, and the row notes why.
	 *
	 * @return void
	 */
	public function test_contact_form_without_form_plugin_keeps_the_module(): void {
		$this->skip_when_ws_form_is_active();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$row = $this->row( $id );

		$this->assertSame( 'et_pb_contact_field, et_pb_contact_form', $row['fallback'] );
		$this->assertStringContainsString( 'et_pb_contact_form kept: no form plugin', $row['notes'] );
		$this->assertStringNotContainsString( 'wsf-block', $this->stored_content( $id ) );
	}

	/**
	 * A map that names the WS Form target does not change convert without
	 * WS Form: the contact form still falls back.
	 *
	 * @return void
	 */
	public function test_contact_form_with_map_form_target_and_no_plugin_keeps_the_module(): void {
		$this->skip_when_ws_form_is_active();

		$map = wp_tempnam( 'divi-migration-map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test fixture.
		file_put_contents( $map, (string) wp_json_encode( [ 'targets' => [ 'form' => 'ws-form' ] ] ) );

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM ) );

		try {
			$this->assertSame( 'converted', $this->convert( [ $id ], [ 'map' => $map ] )[ $id ] );
		} finally {
			wp_delete_file( $map );
		}

		$row = $this->row( $id );

		$this->assertSame( 'et_pb_contact_field, et_pb_contact_form', $row['fallback'] );
		$this->assertStringContainsString( 'et_pb_contact_form kept: no form plugin', $row['notes'] );
		$this->assertStringNotContainsString( 'wsf-block', $this->stored_content( $id ) );
	}

	/**
	 * `markup` prints the notes that `convert` lists as warnings. A contact
	 * form kept because no form plugin is active gets no hint to run with
	 * `--user`: a user does not change that outcome.
	 *
	 * @return void
	 */
	public function test_markup_warns_about_a_kept_contact_form(): void {
		$this->skip_when_ws_form_is_active();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM ) );

		wp_set_current_user( 0 );
		$this->command( 'markup', [ (string) $id ], [] );

		$this->assertContains( 'et_pb_contact_form kept: no form plugin', $this->messages( 'warning' ) );
		$this->assertNotContains( self::USER_HINT, $this->messages( 'warning' ) );
	}

	/**
	 * A kept module that is not a form, such as a slider without a carousel
	 * target, gets no hint to run with `--user`.
	 *
	 * @return void
	 */
	public function test_markup_gives_no_user_hint_for_a_kept_slider(): void {
		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ): array {
				$targets['carousel'] = [];
				return $targets;
			}
		);

		$id = $this->insert_post( $this->divi_page( '[et_pb_slider][et_pb_slide heading="Lorem"]Ipsum[/et_pb_slide][/et_pb_slider]' ) );

		wp_set_current_user( 0 );
		$this->command( 'markup', [ (string) $id ], [] );

		$this->assertContains( 'et_pb_slider kept: no carousel plugin', $this->messages( 'warning' ) );
		$this->assertNotContains( self::USER_HINT, $this->messages( 'warning' ) );
	}

	/**
	 * A Bloom opt-in in a file, such as a shortcode that a theme prints from
	 * PHP, that the form target cannot build without a user gets the hint to
	 * run with `--user`. With a user, the hint does not show.
	 *
	 * @return void
	 */
	public function test_markup_gives_the_user_hint_for_a_kept_optin(): void {
		$this->use_failing_form_target();

		$file = (string) wp_tempnam( 'optin' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $file, '[et_bloom_inline optin_id="optin_1"]' );

		wp_set_current_user( 0 );
		$this->command( 'markup', [], [ 'content' => $file ] );

		$this->assertContains( 'Bloom opt-in optin_1 kept: Lorem error', $this->messages( 'warning' ) );
		$this->assertContains( self::USER_HINT, $this->messages( 'warning' ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->command( 'markup', [], [ 'content' => $file ] );

		wp_delete_file( $file );

		$this->assertContains( 'Bloom opt-in optin_1 kept: Lorem error', $this->messages( 'warning' ) );
		$this->assertNotContains( self::USER_HINT, $this->messages( 'warning' ) );
	}

	/**
	 * Form plugin errors that are empty or span lines.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function form_errors(): array {
		return [
			'empty error'      => [ '' ],
			'multi-line error' => [ "Lorem error.\nIpsum detail." ],
		];
	}

	/**
	 * A form plugin error that is empty or spans lines still gives the hint
	 * to run with `--user`, for a Bloom opt-in and for a contact form.
	 *
	 * @dataProvider form_errors
	 *
	 * @param string $error Error of the form target.
	 * @return void
	 */
	public function test_markup_gives_the_user_hint_for_any_form_error( string $error ): void {
		$this->use_failing_form_target( $error );

		$file = (string) wp_tempnam( 'optin' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $file, '[et_bloom_inline optin_id="optin_1"]' );

		wp_set_current_user( 0 );
		$this->command( 'markup', [], [ 'content' => $file ] );

		wp_delete_file( $file );

		$this->assertContains( 'Bloom opt-in optin_1 kept: ' . $error, $this->messages( 'warning' ) );
		$this->assertContains( self::USER_HINT, $this->messages( 'warning' ) );

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM ) );

		$this->command( 'markup', [ (string) $id ], [] );

		$this->assertContains( 'et_pb_contact_form kept: ' . $error, $this->messages( 'warning' ) );
		$this->assertContains( self::USER_HINT, $this->messages( 'warning' ) );
	}

	/**
	 * Files that hold a Bloom opt-in shortcode on its own line, as a theme
	 * prints it or as a builder module holds it.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function optin_files(): array {
		return [
			'bare shortcode'             => [ '[et_bloom_inline optin_id="optin_1"]' ],
			'bare shortcode with text'   => [ "<p>Lorem ipsum.</p>\n[et_bloom_inline optin_id=\"optin_1\"]\n<p>Dolor sit amet.</p>" ],
			'shortcode in a paragraph'   => [ '<p>[et_bloom_inline optin_id="optin_1"]</p>' ],
			'shortcode in a code module' => [ $this->divi_page( '[et_pb_code][et_bloom_inline optin_id="optin_1"][/et_pb_code]' ) ],
		];
	}

	/**
	 * `markup --content` builds the form of a Bloom opt-in in a file, so a
	 * template that shows the form finds it. A second run reuses the form.
	 *
	 * @dataProvider optin_files
	 *
	 * @param string $content File content.
	 * @return void
	 */
	public function test_markup_content_creates_the_optin_form( string $content ): void {
		$this->use_form_target();

		$file = (string) wp_tempnam( 'optin' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $file, $content );

		$this->command( 'markup', [], [ 'content' => $file ] );

		$output = implode( "\n", $this->messages( 'line' ) );

		$this->command( 'markup', [], [ 'content' => $file ] );

		wp_delete_file( $file );

		$this->assertSame( [ 'bloom:optin_1' ], $this->target->created );
		$this->assertStringContainsString( 'form: 1', $output );
		$this->assertStringNotContainsString( '[et_bloom_inline', $output );
		$this->assertSame( $output, implode( "\n", $this->messages( 'line' ) ) );
	}

	/**
	 * Without WS Form, a Bloom shortcode stays in the content and the row
	 * has a note.
	 *
	 * @return void
	 */
	public function test_bloom_without_form_plugin_keeps_the_shortcode(): void {
		$this->skip_when_ws_form_is_active();

		$id = $this->insert_post( $this->divi_page( self::BLOOM_OPTIN ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertStringContainsString( 'Bloom opt-in optin_1 kept: no form plugin', $this->row( $id )['notes'] );
		$this->assertStringContainsString( '[et_bloom_inline optin_id="optin_1"]', $this->stored_content( $id ) );
	}

	/**
	 * A Bloom shortcode for an opt-in that does not exist stays, with a note.
	 *
	 * @return void
	 */
	public function test_bloom_with_unknown_optin_keeps_the_shortcode(): void {
		$id = $this->insert_post( $this->divi_page( '[et_pb_text]<p>[et_bloom_inline optin_id="optin_9"]</p>[/et_pb_text]' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertStringContainsString( 'Bloom opt-in optin_9 not found', $this->row( $id )['notes'] );
		$this->assertStringContainsString( '[et_bloom_inline optin_id="optin_9"]', $this->stored_content( $id ) );
	}

	/**
	 * A map entry for a Bloom opt-in in a classed `<div>` puts its markup in
	 * place of the opt-in, and the form target creates no form.
	 *
	 * @return void
	 */
	public function test_map_entry_replaces_optin_before_the_form_target(): void {
		$this->use_form_target();

		$map = (string) wp_tempnam( 'map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $map, '{ "shortcodes": { "et_bloom_inline": [ { "attrs": { "optin_id": "optin_1" }, "markup": "<!-- wp:template-part {\\"slug\\":\\"lorem\\"} /-->" } ] } }' );

		$id = $this->insert_post( $this->divi_page( '[et_pb_text]<div class="ipsum">[et_bloom_inline optin_id="optin_1"]</div>[/et_pb_text]' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'map' => $map ] )[ $id ] );

		$stored = $this->stored_content( $id );

		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"lorem"} /-->', $stored );
		$this->assertStringNotContainsString( '[et_bloom_inline', $stored );
		$this->assertCount( 0, $this->target->created );

		wp_delete_file( $map );
	}

	/**
	 * A map entry can hold the shortcode it replaces. Inside the entry, the
	 * shortcode keeps the converter's handling: a Bloom opt-in still becomes
	 * a form, and another shortcode stays. An entry also replaces a code
	 * module that is only its shortcode.
	 *
	 * @return void
	 */
	public function test_map_entry_can_hold_its_own_shortcode(): void {
		$this->use_form_target();

		$map = (string) wp_tempnam( 'map' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary test file.
		file_put_contents( $map, '{ "shortcodes": { "et_bloom_inline": { "markup": "<div class=\"lorem\">[et_bloom_inline optin_id=\"optin_1\"]</div>" }, "ipsum": { "markup": "<div class=\"dolor\">[ipsum id=\"1\"]</div>" }, "sit": { "markup": "<p>[sit id=\"2\"]</p>" }, "amet": { "markup": "<!-- wp:template-part {\"slug\":\"amet\"} /-->" } } }' );

		$id = $this->insert_post( $this->divi_page( '[et_pb_text]<p>[et_bloom_inline optin_id="optin_1"]</p><p>[ipsum id="1"]</p><p>[sit id="2"]</p>[/et_pb_text][et_pb_code][amet id="3"][/et_pb_code]' ) );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'map' => $map ] )[ $id ] );

		$stored = $this->stored_content( $id );

		$this->assertStringContainsString( 'wp-block-group lorem', $stored );
		$this->assertStringNotContainsString( '[et_bloom_inline', $stored );
		$this->assertCount( 1, $this->target->created );
		$this->assertStringContainsString( 'wp-block-group dolor', $stored );
		$this->assertSame( 1, substr_count( $stored, '[ipsum id="1"]' ) );
		$this->assertSame( 1, substr_count( $stored, '[sit id="2"]' ) );
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"amet"} /-->', $stored );

		wp_delete_file( $map );
	}

	/**
	 * With a form target, the contact form and the Bloom opt-in become its
	 * blocks, and each form is created once.
	 *
	 * @return void
	 */
	public function test_form_target_builds_forms(): void {
		$this->use_form_target();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM . self::BLOOM_OPTIN ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$stored = $this->stored_content( $id );

		$this->assertStringContainsString( 'form: 1', $stored );
		$this->assertStringContainsString( 'form: 2', $stored );
		$this->assertStringNotContainsString( '[et_bloom_inline', $stored );
		$this->assertStringNotContainsString( 'kept: no form plugin', $this->row( $id )['notes'] );
		$this->assertCount( 2, $this->target->created );
		$this->assertStringStartsWith( 'divi-contact:', $this->target->created[0] );
		$this->assertSame( 'bloom:optin_1', $this->target->created[1] );
	}

	/**
	 * An opt-in with the form beside the header becomes a Columns block. The
	 * header columns sit at the top and the form column at the middle, and
	 * an image beside the text is 40% of the header's inner width.
	 *
	 * @return void
	 */
	public function test_optin_columns_follow_bloom_layout(): void {
		$this->use_form_target();

		$options = get_option( 'et_bloom_options' );

		$options['optin_1']['form_orientation']  = 'right';
		$options['optin_1']['image_orientation'] = 'left';
		$options['optin_1']['image_url']         = [ 'url' => 'https://example.com/lorem.png' ];

		update_option( 'et_bloom_options', $options );

		$id     = $this->insert_post( $this->divi_page( self::BLOOM_OPTIN ) );
		$status = $this->convert( [ $id ] )[ $id ];
		$stored = $this->stored_content( $id );

		$this->assertSame( 'converted', $status );
		$this->assertSame( 2, substr_count( $stored, 'wp-block-column is-vertically-aligned-top' ) );
		$this->assertSame( 1, substr_count( $stored, 'wp-block-column is-vertically-aligned-center' ) );
		$this->assertStringContainsString( 'flex-basis:calc(26.4% + 3px)', $stored );
		$this->assertStringContainsString( 'padding-top:30px;padding-right:15px;padding-bottom:30px;padding-left:30px;flex-basis:calc(26.4% + 3px)', $stored );
		$this->assertStringContainsString( 'flex-basis:34%', $stored );
		$this->assertStringContainsString( '"@mobile":{"spacing":{"padding":{"top":"30px","right":"30px","bottom":"15px","left":"30px"}}}', $stored );
		$this->assertStringContainsString( '"@mobile":{"spacing":{"padding":{"top":"15px","right":"30px","bottom":"30px","left":"30px"}}}', $stored );
		$this->assertStringContainsString( 'padding-bottom:0', $stored );
		$this->assertStringNotContainsString( '"@tablet"', $stored );
	}

	/**
	 * An image beside the text with the form below is a Columns block of its
	 * own, which the theme stacks at tablet widths, so its stacked padding
	 * starts on tablets.
	 *
	 * @return void
	 */
	public function test_optin_header_columns_stack_on_tablets(): void {
		$this->use_form_target();

		$options = get_option( 'et_bloom_options' );

		$options['optin_1']['form_orientation']  = 'bottom';
		$options['optin_1']['image_orientation'] = 'left';
		$options['optin_1']['image_url']         = [ 'url' => 'https://example.com/lorem.png' ];

		update_option( 'et_bloom_options', $options );

		$id     = $this->insert_post( $this->divi_page( self::BLOOM_OPTIN ) );
		$status = $this->convert( [ $id ] )[ $id ];
		$stored = $this->stored_content( $id );
		$first  = '{"spacing":{"padding":{"top":"30px","right":"30px","bottom":"15px","left":"30px"}}}';

		$this->assertSame( 'converted', $status );
		$this->assertStringContainsString( 'flex-basis:calc(40% + 3px)', $stored );
		$this->assertStringContainsString( '"@tablet":' . $first . ',"@mobile":' . $first, $stored );
	}

	/**
	 * The header text keeps a font-kerning style, its spans and strong
	 * elements get Bloom's fonts, and its paragraphs get Bloom's top margin
	 * unless they set their own.
	 *
	 * @return void
	 */
	public function test_optin_text_keeps_kerning_and_margin(): void {
		$this->use_form_target();

		$options = get_option( 'et_bloom_options' );

		$options['optin_1']['optin_title']   = '&lt;h2&gt;Lorem &lt;strong&gt;dolor&lt;/strong&gt;&lt;/h2&gt;';
		$options['optin_1']['header_font']   = 'Lorem Serif';
		$options['optin_1']['body_font']     = 'Lorem Sans';
		$options['optin_1']['optin_message'] = '&lt;p&gt;Lorem&lt;/p&gt;&lt;p style=&quot;margin: 0px;&quot;&gt;&lt;span class=&quot;s1&quot; style=&quot;font-kerning: none;&quot;&gt;Ipsum&lt;/span&gt;&lt;/p&gt;';

		update_option( 'et_bloom_options', $options );

		$id     = $this->insert_post( $this->divi_page( self::BLOOM_OPTIN ) );
		$status = $this->convert( [ $id ] )[ $id ];
		$stored = $this->stored_content( $id );

		$this->assertSame( 'converted', $status );
		$this->assertStringContainsString( '<span class="s1" style="font-family: \'Lorem Sans\'; font-kerning: none">Ipsum</span>', $stored );
		$this->assertStringContainsString( '<strong style="font-family: \'Lorem Serif\';">dolor</strong>', $stored );
		$this->assertSame( 1, substr_count( $stored, 'margin-top:0.5em' ) );
	}

	/**
	 * A second run reuses the stored forms.
	 *
	 * @return void
	 */
	public function test_second_run_reuses_the_stored_form_ids(): void {
		$this->use_form_target();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM . self::BLOOM_OPTIN ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$first = $this->stored_content( $id );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );
		$this->assertSame( $first, $this->stored_content( $id ) );
		$this->assertCount( 2, $this->target->created );
		$this->assertSame( $this->divi_page( self::CONTACT_FORM . self::BLOOM_OPTIN ), get_post_meta( $id, Content::BACKUP_META, true ) );
	}

	/**
	 * With `--dry-run`, no form is created and the post stays as it is.
	 *
	 * @return void
	 */
	public function test_dry_run_creates_no_forms(): void {
		$this->use_form_target();

		$source = $this->divi_page( self::CONTACT_FORM . self::BLOOM_OPTIN );
		$id     = $this->insert_post( $source );

		$this->assertSame( 'converted', $this->convert( [ $id ], [ 'dry-run' => true ] )[ $id ] );
		$this->assertSame( [], $this->target->created );
		$this->assertCount( 2, $this->target->builds );
		$this->assertStringStartsWith( 'divi-contact:', $this->target->builds[0][0] );
		$this->assertSame( 'bloom:optin_1', $this->target->builds[1][0] );
		$this->assertSame( [ false ], array_values( array_unique( array_column( $this->target->builds, 1 ) ) ) );
		$this->assertFalse( get_option( 'lorem_forms' ) );
		$this->assertSame( $source, $this->stored_content( $id ) );
	}

	/**
	 * The preview creates no forms.
	 *
	 * @return void
	 */
	public function test_preview_creates_no_forms(): void {
		$this->use_form_target();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM . self::BLOOM_OPTIN ) );

		$this->command( 'preview', [ (string) $id ], [] );

		$output = json_decode( $this->messages( 'line' )[0], true );

		$this->assertIsArray( $output );
		$this->assertArrayHasKey( 'specs', $output );
		$this->assertSame( [], $this->target->created );
		$this->assertFalse( get_option( 'lorem_forms' ) );
	}

	/**
	 * A contact form whose form the target cannot create stays as a fallback
	 * in the saved post. The `fallback` column lists it, and the row notes the
	 * target's error.
	 *
	 * @return void
	 */
	public function test_contact_form_kept_on_save_shows_in_the_row(): void {
		$this->use_failing_form_target();

		$id = $this->insert_post( $this->divi_page( self::CONTACT_FORM ) );

		$this->assertSame( 'converted', $this->convert( [ $id ] )[ $id ] );

		$row = $this->row( $id );

		$this->assertSame( 'et_pb_contact_field, et_pb_contact_form', $row['fallback'] );
		$this->assertStringContainsString( 'et_pb_contact_form kept: Lorem error', $row['notes'] );
		$this->assertStringContainsString( 'data-divi-module="et_pb_contact_form"', $this->stored_content( $id ) );
	}

	/**
	 * Skips the test when a WS Form block is registered.
	 *
	 * @return void
	 */
	private function skip_when_ws_form_is_active(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'wsf-block/form-add' ) ) {
			$this->markTestSkipped( 'WS Form is active.' );
		}
	}

	/**
	 * Registers a form target that stores its form IDs in an option, so each
	 * form is created once.
	 *
	 * @return void
	 */
	private function use_form_target(): void {
		$this->target = new class() implements FormTarget {

			/**
			 * Keys of the forms that the target created.
			 *
			 * @var string[]
			 */
			public array $created = [];

			/**
			 * Calls to `build()`: the form key and whether to create.
			 *
			 * @var array[]
			 */
			public array $builds = [];

			/**
			 * {@inheritDoc}
			 *
			 * @return string[]
			 */
			public function blocks(): array {
				return [ 'core/paragraph' ];
			}

			/**
			 * {@inheritDoc}
			 *
			 * @param FormData $form   Form.
			 * @param bool     $create Whether to create a missing form.
			 * @return array|null
			 */
			public function build( FormData $form, bool $create = true ): ?array {
				$this->builds[] = [ $form->key, $create ];

				$forms = get_option( 'lorem_forms', [] );

				if ( ! isset( $forms[ $form->key ] ) ) {
					if ( ! $create ) {
						return Spec::block( 'core/paragraph', [ 'content' => 'form: none' ] );
					}

					$forms[ $form->key ] = count( $forms ) + 1;
					$this->created[]     = $form->key;

					update_option( 'lorem_forms', $forms );
				}

				return Spec::block( 'core/paragraph', [ 'content' => 'form: ' . $forms[ $form->key ] ] );
			}

			/**
			 * {@inheritDoc}
			 *
			 * @return string
			 */
			public function error(): string {
				return '';
			}
		};

		$target = $this->target;

		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ) use ( $target ) {
				$targets['form'] = [ 'lorem-form' => $target ];

				return $targets;
			}
		);
	}

	/**
	 * Registers a form target that builds a form without creating it, and
	 * fails with an error when it must create the form.
	 *
	 * @param string $error Error of the target.
	 * @return void
	 */
	private function use_failing_form_target( string $error = 'Lorem error' ): void {
		$target = new class( $error ) implements FormTarget {

			/**
			 * Constructor.
			 *
			 * @param string $error Error of the target.
			 */
			public function __construct( private string $error ) {}

			/**
			 * {@inheritDoc}
			 *
			 * @return string[]
			 */
			public function blocks(): array {
				return [ 'core/paragraph' ];
			}

			/**
			 * {@inheritDoc}
			 *
			 * @param FormData $form   Form.
			 * @param bool     $create Whether to create a missing form.
			 * @return array|null
			 */
			public function build( FormData $form, bool $create = true ): ?array {
				return $create ? null : Spec::block( 'core/paragraph', [ 'content' => 'form: none' ] );
			}

			/**
			 * {@inheritDoc}
			 *
			 * @return string
			 */
			public function error(): string {
				return $this->error;
			}
		};

		add_filter(
			's3s_divi_migration_targets',
			function ( array $targets ) use ( $target ) {
				$targets['form'] = [ 'lorem-form' => $target ];

				return $targets;
			}
		);
	}

	/**
	 * An opt-in whose message holds only a video keeps it. An opt-in with an
	 * empty title and no message has no header.
	 *
	 * @return void
	 */
	public function test_optin_header_with_only_media_stays(): void {
		$this->use_form_target();

		$options = get_option( 'et_bloom_options' );
		$stored  = function ( string $title, string $message ) use ( $options ): string {
			$options['optin_1']['optin_title']   = $title;
			$options['optin_1']['optin_message'] = $message;

			update_option( 'et_bloom_options', $options );

			$id = $this->insert_post( $this->divi_page( self::BLOOM_OPTIN ) );

			$this->convert( [ $id ] );

			return $this->stored_content( $id );
		};

		$this->assertStringContainsString( 'https://example.com/lorem.mp4', $stored( '', '&lt;video src="https://example.com/lorem.mp4" controls&gt;&lt;/video&gt;' ) );
		$this->assertStringNotContainsString( 'wp:heading', $stored( '&lt;h2&gt; &lt;/h2&gt;', '' ) );
	}
}
