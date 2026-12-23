<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Content;
use S3S\WP\DiviMigration\Excerpt;
use S3S\WP\DiviMigration\Leftovers\Catalog;
use S3S\WP\DiviMigration\Leftovers\Inventory;
use S3S\WP\DiviMigration\Map;
use WP_CLI;
use WP_Error;

/**
 * Tests Divi's archive excerpt and its write during `convert`.
 */
class ExcerptTest extends TestCase {

	/**
	 * A sentence of 57 characters with the space after it.
	 */
	const SENTENCE = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. ';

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
	 * Text of 270 bytes or less stays whole. Longer text keeps its first 270
	 * characters without the last word, then "...". The byte length of the
	 * rendered content decides the cut, and characters count as characters.
	 *
	 * @return void
	 */
	public function test_truncate_cuts_like_divi(): void {
		$this->assertSame( 'Lorem ipsum.', Excerpt::truncate( '<p>Lorem ipsum.</p>' ) );

		$long  = str_repeat( self::SENTENCE, 6 );
		$text  = rtrim( mb_substr( $long, 0, 270 ) );
		$words = explode( ' ', $text );

		array_pop( $words );

		$this->assertSame( implode( ' ', $words ) . '...', Excerpt::truncate( '<p>' . $long . '</p>' ) );

		// 266 characters of text, but more than 270 bytes with the paragraph tags.
		$short = rtrim( str_repeat( 'Lorem ipsum ', 21 ) ) . ' dolor sit amet';

		$this->assertSame( 266, strlen( $short ) );
		$this->assertSame( rtrim( str_repeat( 'Lorem ipsum ', 21 ) ) . ' dolor sit...', Excerpt::truncate( '<p>' . $short . '</p>' ) );

		$accents = str_repeat( 'Ação é ', 50 );

		$this->assertSame( rtrim( str_repeat( 'Ação é ', 38 ) ) . '...', Excerpt::truncate( $accents ) );
	}

	/**
	 * The content filters texturize the text and drop a URL on its own line
	 * that has an oEmbed provider. Another URL stays.
	 *
	 * @return void
	 */
	public function test_render_runs_the_content_filters(): void {
		$html = Excerpt::render( "Lorem's ipsum.\nhttps://www.youtube.com/watch?v=lorem\nhttps://example.com/ipsum\nDolor." );

		$this->assertStringContainsString( 'Lorem&#8217;s ipsum.', $html );
		$this->assertStringNotContainsString( 'youtube.com', $html );
		$this->assertStringContainsString( 'https://example.com/ipsum', $html );
		$this->assertStringStartsWith( '<p>', $html );
	}

	/**
	 * With `excerpts` set to `divi`, `convert` writes the excerpt of a post
	 * and keeps the modified date. A dry run writes nothing, and `reset`
	 * removes the excerpt.
	 *
	 * @return void
	 */
	public function test_convert_writes_the_excerpt(): void {
		$content = "Lorem's ipsum.\n\n" . str_repeat( self::SENTENCE, 6 );
		$id      = $this->bare_post( $content );
		$map     = $this->map_file( [ 'excerpts' => 'divi' ] );
		$post    = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );

		$expected = Excerpt::divi( $post );

		$this->assertIsString( $expected );
		$this->assertStringEndsWith( '...', $expected );

		$this->assertStringStartsWith( 'Lorem&#8217;s ipsum. Lorem ipsum', $expected );

		$this->convert(
			[ $id ],
			[
				'map'     => $map,
				'classic' => true,
				'dry-run' => true,
			]
		);

		$this->assertSame( '', get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertContains( 'Excerpts: 1 to write, 0 manual excerpts kept, 0 not written.', array_column( WP_CLI::$messages, 1 ) );

		$this->assertSame(
			'converted',
			$this->convert(
				[ $id ],
				[
					'map'     => $map,
					'classic' => true,
				]
			)[ $id ]
		);
		$this->assertSame( $expected, get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertSame( $expected, get_post_meta( $id, Excerpt::META, true ) );
		$this->assertSame( $expected, get_post_meta( $id, Excerpt::SAVED_META, true ) );
		$this->assertSame( self::MODIFIED, get_post_field( 'post_modified', $id, 'raw' ) );
		$this->assertContains( 'Excerpts: 1 written, 0 manual excerpts kept, 0 not written.', array_column( WP_CLI::$messages, 1 ) );

		$this->reset_posts( [ $id ] );

		$this->assertSame( '', get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertFalse( metadata_exists( 'post', $id, Excerpt::META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Excerpt::SAVED_META ) );
		$this->assertSame( self::MODIFIED, get_post_field( 'post_modified', $id, 'raw' ) );
	}

	/**
	 * Without the map value, a manual excerpt, a product or a link post, no
	 * excerpt is written. The notes name the manual excerpt.
	 *
	 * @return void
	 */
	public function test_convert_skips_posts_without_divi_excerpt(): void {
		$content = '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]<p>' . str_repeat( self::SENTENCE, 6 ) . '</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
		$map     = $this->map_file( [ 'excerpts' => 'divi' ] );

		$plain = $this->bare_post( $content );
		$this->convert( [ $plain ] );
		$this->assertSame( '', get_post_field( 'post_excerpt', $plain, 'raw' ) );

		$manual = $this->bare_post( $content );
		$this->set_post_fields( $manual, [ 'post_excerpt' => 'Ipsum.' ] );
		$this->convert( [ $manual ], [ 'map' => $map ] );
		$this->assertSame( 'Ipsum.', get_post_field( 'post_excerpt', $manual, 'raw' ) );
		$this->assertStringContainsString( 'excerpt kept: manual excerpt', (string) WP_CLI::$rows[0]['notes'] );

		$product = $this->bare_post( $content, 0, 'page' );
		register_post_type( 'product' );
		$this->set_post_fields( $product, [ 'post_type' => 'product' ] );
		$this->convert(
			[ $product ],
			[
				'map'                          => $map,
				'include-classic-editor-types' => true,
			]
		);
		$this->assertSame( '', get_post_field( 'post_excerpt', $product, 'raw' ) );
		unregister_post_type( 'product' );

		$link = $this->bare_post( $content );
		set_post_format( $link, 'link' );
		$this->convert( [ $link ], [ 'map' => $map ] );
		$this->assertSame( '', get_post_field( 'post_excerpt', $link, 'raw' ) );
	}

	/**
	 * A post that used the Divi Builder takes Divi's excerpt cache. Without
	 * a cache, or with a global module that changed after the cache, the
	 * post gets no excerpt and a note.
	 *
	 * @return void
	 */
	public function test_builder_post_uses_the_divi_cache(): void {
		$layout = self::factory()->post->create( [ 'post_type' => 'et_pb_layout' ] );
		$id     = $this->bare_post( '[et_pb_section global_module="' . $layout . '"][et_pb_row][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );

		$this->set_post_fields( $layout, [ 'post_modified' => '2019-01-01 00:00:00' ] );
		update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );

		$post = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'excerpt not written: no Divi excerpt cache', Excerpt::plan( $post )['note'] );

		update_post_meta( $id, Excerpt::CACHE_META, '<div class="et-l"><p>Ipsum dolor.</p></div>' );

		$this->assertSame( 'Ipsum dolor.', Excerpt::plan( $post )['excerpt'] );

		$this->set_post_fields( $layout, [ 'post_modified' => '2021-01-01 00:00:00' ] );

		$this->assertNull( Excerpt::divi( $post ) );

		update_post_meta( $id, Excerpt::CACHE_DATE_META, '2022-01-01 00:00:00' );

		$this->assertSame( 'Ipsum dolor.', Excerpt::divi( $post ) );
	}

	/**
	 * The written excerpt keeps the straight quotes and the three dots
	 * that Divi left untexturized as character references. The page's
	 * `wptexturize()`, after the theme kit's change of the final dots,
	 * shows the same text as Divi.
	 *
	 * @return void
	 */
	public function test_excerpt_keeps_untexturized_characters(): void {
		$this->assertSame( 'Lorem &quot;ipsum&quot; dolor&#039;s &#46;&#46;&#46; sit&#8217;s &amp; amet...', Excerpt::protect( 'Lorem "ipsum" dolor\'s ... sit&#8217;s &amp; amet...' ) );
		$this->assertSame( 'Lorem&#46;&#46;&#46;.', Excerpt::protect( 'Lorem....' ) );
		$this->assertSame( 'Lorem &#8220;ipsum&#8221; dolor.', Excerpt::protect( 'Lorem &#8220;ipsum&#8221; dolor.' ) );

		$id = $this->bare_post( '[et_pb_section][et_pb_row][et_pb_column type="4_4"][et_pb_text]Lorem[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]' );

		update_post_meta( $id, Content::DIVI_BUILDER_META, 'on' );
		update_post_meta( $id, Excerpt::CACHE_META, '<p>"Lorem" ipsum\'s choose... ' . str_repeat( self::SENTENCE, 5 ) . '</p>' );

		$post = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );

		$divi    = Excerpt::divi( $post );
		$excerpt = Excerpt::plan( $post )['excerpt'];

		$this->assertIsString( $divi );
		$this->assertStringStartsWith( '&quot;Lorem&quot; ipsum&#039;s choose&#46;&#46;&#46; Lorem', $excerpt );
		$this->assertStringEndsWith( '...', $excerpt );

		$printed = wptexturize( (string) preg_replace( '/\.\.\.(\s*)$/', '&#46;&#46;&#46;$1', $excerpt ) );

		$this->assertSame( html_entity_decode( $divi, ENT_QUOTES | ENT_HTML5 ), html_entity_decode( $printed, ENT_QUOTES | ENT_HTML5 ) );
		$this->assertSame( wptexturize( $printed ), $printed );
	}

	/**
	 * The write keeps a copy of the excerpt in a post meta that `cleanup`
	 * does not list. The restore removes the copy, and keeps an excerpt
	 * that an editor changed.
	 *
	 * @return void
	 */
	public function test_saved_excerpt_meta_outlives_cleanup(): void {
		global $wpdb;

		$id   = $this->bare_post( 'Lorem ipsum.' );
		$post = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertTrue( Excerpt::write( $post, 'Lorem &quot;ipsum&quot;...' ) );
		$this->assertSame( 'Lorem &quot;ipsum&quot;...', get_post_meta( $id, Excerpt::SAVED_META, true ) );

		$groups = Catalog::groups();
		$names  = array_column( array_filter( Inventory::find( $groups ), fn( $item ) => 'post_meta' === $item['kind'] ), 'name' );

		$this->assertNull( Catalog::group_of( $groups, 'post_meta', Excerpt::SAVED_META ) );
		$this->assertContains( Excerpt::META, $names );
		$this->assertNotContains( Excerpt::SAVED_META, $names );

		Excerpt::restore( $post );

		$this->assertSame( '', get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertFalse( metadata_exists( 'post', $id, Excerpt::SAVED_META ) );
		$this->assertFalse( metadata_exists( 'post', $id, Excerpt::META ) );

		Excerpt::write( $post, 'Lorem.' );
		$wpdb->update( $wpdb->posts, [ 'post_excerpt' => 'Ipsum.' ], [ 'ID' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An edit that keeps the modified date.
		clean_post_cache( $id );
		Excerpt::restore( $post );

		$this->assertSame( 'Ipsum.', get_post_field( 'post_excerpt', $id, 'raw' ) );
		$this->assertFalse( metadata_exists( 'post', $id, Excerpt::SAVED_META ) );
	}

	/**
	 * A registered shortcode in the excerpt, which Divi would run, or a
	 * password stops the write. Other text in brackets stays.
	 *
	 * @return void
	 */
	public function test_shortcode_or_password_stops_the_write(): void {
		add_shortcode( 'lorem_box', '__return_empty_string' );

		$id   = $this->bare_post( 'Lorem [lorem_box]ipsum[/lorem_box] dolor.' );
		$post = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'excerpt not written: shortcode in the excerpt', Excerpt::plan( $post )['note'] );

		remove_shortcode( 'lorem_box' );

		$this->assertSame( 'written', Excerpt::plan( $post )['outcome'] );
		$this->assertSame( 'Lorem [lorem_box]ipsum[/lorem_box] dolor.', Excerpt::plan( $post )['excerpt'] );

		$this->set_post_fields( $id, [ 'post_password' => 'lorem' ] );

		$post = get_post( $id );

		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'excerpt not written: password-protected post', Excerpt::plan( $post )['note'] );
	}

	/**
	 * A post with only an image or only a caption has an empty excerpt.
	 * The post gets a note, and no excerpt meta.
	 *
	 * @return void
	 */
	public function test_post_without_text_gets_no_excerpt(): void {
		$image    = '<img src="https://example.com/lorem.jpg" alt="" width="300" height="200" />';
		$contents = [
			'image'   => $image,
			'caption' => '[caption width="300"]' . $image . ' Lorem ipsum.[/caption]',
		];
		$map      = $this->map_file( [ 'excerpts' => 'divi' ] );

		foreach ( $contents as $label => $content ) {
			$id = $this->bare_post( $content );

			$this->convert(
				[ $id ],
				[
					'map'     => $map,
					'classic' => true,
				]
			);

			$this->assertStringContainsString( 'excerpt not written: the post has no text', (string) WP_CLI::$rows[0]['notes'], $label );
			$this->assertSame( 'not written', WP_CLI::$rows[0]['excerpt'], $label );
			$this->assertSame( '', get_post_field( 'post_excerpt', $id, 'raw' ), $label );
			$this->assertFalse( metadata_exists( 'post', $id, Excerpt::META ), $label );
			$this->assertFalse( metadata_exists( 'post', $id, Excerpt::SAVED_META ), $label );
		}
	}

	/**
	 * The map accepts `keep` and `divi` for `excerpts`.
	 *
	 * @return void
	 */
	public function test_map_validates_excerpts(): void {
		$this->assertInstanceOf( Map::class, Map::from_array( [ 'excerpts' => 'divi' ] ) );
		$this->assertInstanceOf( Map::class, Map::from_array( [ 'excerpts' => 'keep' ] ) );

		$error = Map::from_array( [ 'excerpts' => 'lorem' ] );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'The map key excerpts must be keep or divi.', $error->get_error_message() );
	}

	/**
	 * Inserts a post without the excerpt that the post factory gives it.
	 *
	 * @param string $content   Post content.
	 * @param int    $author    Author ID, or 0 for a new administrator.
	 * @param string $post_type Post type.
	 * @return int Post ID.
	 */
	private function bare_post( string $content, int $author = 0, string $post_type = 'post' ): int {
		$id = $this->insert_post( $content, $author, $post_type );

		$this->set_post_fields( $id, [ 'post_excerpt' => '' ] );

		return $id;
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
