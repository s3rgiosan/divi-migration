<?php

namespace S3S\WP\DiviMigration\Tests;

use ReflectionMethod;
use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\Parser\DynamicContent;
use S3S\WP\DiviMigration\Parser\Parser;
use S3S\WP\DiviMigration\Rules\Module;
use S3S\WP\DiviMigration\Serializer\Html;
use S3S\WP\DiviMigration\Targets\FormData;
use S3S\WP\DiviMigration\Targets\WsForm;

/**
 * Tests that Divi values cannot add scripts or styles, and that conversion
 * does not lose content.
 */
class ConversionSafetyTest extends TestCase {

	/**
	 * Returns Divi links and the value each becomes.
	 *
	 * @return array[]
	 */
	public static function data_urls(): array {
		return [
			'brace'              => [ '{javascript:alert(1)', '' ],
			'caret'              => [ '^javascript:alert(1)', '' ],
			'tab'                => [ "java\tscript:alert(1)", '' ],
			'named colon'        => [ 'javascript&colon;alert(1)', '' ],
			'numbered colon'     => [ '{javascript&#58alert(1)', '' ],
			'relative'           => [ 'about-us', 'about-us' ],
			'query'              => [ 'contact/?a=1&b=2', 'contact/?a=1&b=2' ],
			'fragment'           => [ 'example.com/a#x', 'example.com/a#x' ],
			'colon after slash'  => [ 'page/a:b', 'page/a:b' ],
			'colon in the query' => [ 'x?u=a:b', 'x?u=a:b' ],
		];
	}

	/**
	 * A link with a protocol that is not allowed is removed, and a relative
	 * path stays as it is.
	 *
	 * @dataProvider data_urls
	 *
	 * @param string $url      Divi link.
	 * @param string $expected Sanitized link.
	 * @return void
	 */
	public function test_url( string $url, string $expected ): void {
		$this->assertSame( $expected, ( new ReflectionMethod( Module::class, 'url' ) )->invoke( null, $url ) );
	}

	/**
	 * A background image URL cannot end the CSS `url()` value.
	 *
	 * @return void
	 */
	public function test_css_url(): void {
		$method = new ReflectionMethod( Module::class, 'css_url' );
		$normal = 'https://example.com/wp-content/uploads/2020/01/lorem.jpg?w=10&h=10';

		$this->assertSame( $normal, $method->invoke( null, $normal ) );
		$this->assertSame(
			'https://example.com/a.jpg%29%3Bcolor:red%3Bx:url%28',
			$method->invoke( null, 'https://example.com/a.jpg);color:red;x:url(' )
		);
	}

	/**
	 * A slide background image keeps CSS out of the saved style.
	 *
	 * @return void
	 */
	public function test_slider_background_adds_no_css(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_slider parallax="on"][et_pb_slide heading="Lorem" parallax="on" background_image="https://example.com/a.jpg);color:red"][/et_pb_slide][/et_pb_slider][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$markup    = $converter->serializer()->serialize( $specs );

		$this->assertStringContainsString( 'a.jpg%29%3Bcolor:red', $markup );
		$this->assertStringNotContainsString( ');color:red', $markup );
	}

	/**
	 * Returns a dynamic content value for the site title.
	 *
	 * @param string $before Text before the title.
	 * @param string $after  Text after the title.
	 * @return string
	 */
	private function dynamic( string $before, string $after ): string {
		$data = [
			'content'  => 'site_title',
			'settings' => [
				'before' => $before,
				'after'  => $after,
			],
		];

		return '@ET-DC@' . base64_encode( (string) wp_json_encode( $data ) ) . '@'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * The HTML around dynamic content is filtered, and plain text stays as
	 * it is.
	 *
	 * @return void
	 */
	public function test_dynamic_content_filters_html(): void {
		update_option( 'blogname', 'Example & Site' );

		$title = get_bloginfo( 'name' );

		$this->assertSame(
			'<span>' . $title . '</span>',
			DynamicContent::resolve( $this->dynamic( '<span onmouseover=alert(1)>', '</span>' ) )
		);
		$this->assertSame( 'A & B ' . $title . ' & C', DynamicContent::resolve( $this->dynamic( 'A & B ', ' & C' ) ) );
	}

	/**
	 * A `[button]` inside an attribute value stays text.
	 *
	 * @return void
	 */
	public function test_button_in_attribute_stays_text(): void {
		$converter = Converter::create();
		$specs     = $converter->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p><a href="#" title="[button]&lt;img src=x onerror=alert(1)&gt;[/button]">x</a> [button link="https://example.com"]<strong>Go</strong>[/button] y</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );
		$markup    = $converter->serializer()->serialize( $specs );
		$tags      = new \WP_HTML_Tag_Processor( $markup );
		$titles    = [];
		$images    = 0;
		$buttons   = 0;

		while ( $tags->next_tag() ) {
			$images  += 'IMG' === $tags->get_tag() ? 1 : 0;
			$buttons += $tags->has_class( 'wp-element-button' ) ? 1 : 0;

			if ( null !== $tags->get_attribute( 'title' ) ) {
				$titles[] = $tags->get_attribute( 'title' );
			}
		}

		$this->assertSame( [ '[button]<img src=x onerror=alert(1)>[/button]' ], $titles );
		$this->assertSame( 0, $images );
		$this->assertSame( 1, $buttons );
		$this->assertStringContainsString( '<strong>Go</strong></a>', $markup );
	}

	/**
	 * Text next to many line breaks stays.
	 *
	 * @return void
	 */
	public function test_text_after_many_line_breaks_stays(): void {
		$specs = Converter::create()->convert_content( '[et_pb_section][et_pb_row][et_pb_column type="4_4"]' . str_repeat( '<br>', 20000 ) . 'Lorem ipsum[/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->assertStringContainsString( 'Lorem ipsum', (string) wp_json_encode( $specs ) );
	}

	/**
	 * When the patterns fail, comments are still removed and the text stays.
	 *
	 * @return void
	 */
	public function test_failed_pattern_keeps_content(): void {
		$jit   = (string) ini_get( 'pcre.jit' );
		$limit = (string) ini_get( 'pcre.backtrack_limit' );

		// phpcs:disable WordPress.PHP.IniSet.Risky -- Makes the patterns fail.
		ini_set( 'pcre.jit', '0' );
		ini_set( 'pcre.backtrack_limit', '1' );

		try {
			$stripped = Html::strip_comments( 'Lorem <!-- ' . str_repeat( 'x', 100 ) . ' -->ipsum' );
			$quotes   = ( new ReflectionMethod( \S3S\WP\DiviMigration\Rules\Code::class, 'straight_quotes' ) )->invoke( null, '<script>var a = "' . str_repeat( 'x', 100 ) . '";</script>' );
		} finally {
			ini_set( 'pcre.jit', $jit );
			ini_set( 'pcre.backtrack_limit', $limit );
		}
		// phpcs:enable

		$this->assertSame( 'Lorem ipsum', $stripped );
		$this->assertStringNotContainsString( '&quot;', $quotes );
	}

	/**
	 * A post that uses a Library item that is not published gets one note for
	 * the item, also on a dry run.
	 *
	 * @return void
	 */
	public function test_unpublished_library_item_is_noted(): void {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields(
			$layout,
			[
				'post_content' => sprintf( '[et_pb_text global_module="%d"]<p>Lorem.</p>[/et_pb_text]', $layout ),
				'post_title'   => 'Example Item',
				'post_status'  => 'draft',
			]
		);

		$module = sprintf( '[et_pb_text global_module="%d" saved_tabs="all"]<p>Ipsum.</p>[/et_pb_text]', $layout );
		$id     = $this->insert_post( $this->divi_page( $module . $module ) );
		$note   = sprintf( 'global module %d: Library item status is draft', $layout );

		foreach ( [ [ 'dry-run' => true ], [] ] as $args ) {
			\WP_CLI::reset();
			$this->convert( [ $id ], $args );

			$notes = $this->row( $id )['notes'];

			$this->assertSame( 1, substr_count( $notes, $note ) );
			$this->assertStringNotContainsString( $note . ' (', $notes );
			$this->assertStringNotContainsString( 'Example Item', $notes );
		}
	}

	/**
	 * A trashed Library item gets the note too.
	 *
	 * @return void
	 */
	public function test_trashed_library_item_is_noted(): void {
		$layout = $this->insert_post( '', 0, 'et_pb_layout' );

		$this->set_post_fields(
			$layout,
			[
				'post_content' => sprintf( '[et_pb_text global_module="%d"]<p>Lorem.</p>[/et_pb_text]', $layout ),
				'post_status'  => 'trash',
			]
		);

		$id = $this->insert_post( $this->divi_page( sprintf( '[et_pb_text global_module="%d" saved_tabs="all"]<p>Ipsum.</p>[/et_pb_text]', $layout ) ) );

		$this->convert( [ $id ], [ 'dry-run' => true ] );

		$this->assertStringContainsString( sprintf( 'global module %d: Library item status is trash', $layout ), $this->row( $id )['notes'] );
	}

	/**
	 * WS Form gets labels without HTML.
	 *
	 * @return void
	 */
	public function test_form_labels_have_no_html(): void {
		$form = new FormData(
			key: 'lorem',
			label: 'Lorem',
			fields: [
				[
					'type'        => 'select',
					'label'       => '<img src=x onerror=alert(1)>Name',
					'placeholder' => '<b>Name</b>',
					'options'     => [ '<script>alert(1)</script>One', '<18' ],
				],
			],
			submit: 'Send',
		);

		$definition = ( new ReflectionMethod( WsForm::class, 'definition' ) )->invoke( new WsForm(), $form );
		$field      = $definition['groups'][0]['sections'][0]['fields'][0];

		$this->assertSame( 'Name', $field['label'] );
		$this->assertSame( 'Name', $field['meta']->placeholder );
		$this->assertSame( 'One', $field['meta']->options[0]['label'] );
		$this->assertSame( '<18', $field['meta']->options[1]['label'] );
	}

	/**
	 * WS Form gets the success message without scripts.
	 *
	 * @return void
	 */
	public function test_form_success_message_is_filtered(): void {
		if ( ! class_exists( 'WS_Form_Meta' ) ) {
			require_once __DIR__ . '/stubs/ws-form.php';
		}

		$data        = [
			'id'   => 'message',
			'meta' => [ 'action_message_message' => '' ],
		];
		$form_object = (object) [
			'id'     => 3,
			'groups' => [],
			'meta'   => (object) [
				'action' => (object) [
					'groups' => [ (object) [ 'rows' => [ (object) [ 'data' => [ 'Show Message', wp_json_encode( $data ) ] ] ] ] ],
				],
			],
		];
		$form        = new FormData( 'contact:1', 'Contact', [], 'Send', '<p onclick="alert(1)">Lorem</p>' );

		( new ReflectionMethod( WsForm::class, 'adjust_actions' ) )->invoke( new WsForm(), $form_object, $form );

		$saved = json_decode( \WS_Form_Meta::$saved->action->groups[0]->rows[0]->data[1] );

		$this->assertSame( '<p>Lorem</p>', $saved->meta->action_message_message );
	}
}
