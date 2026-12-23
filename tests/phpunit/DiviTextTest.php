<?php

namespace S3S\WP\DiviMigration\Tests;

use S3S\WP\DiviMigration\Converter;
use S3S\WP\DiviMigration\DiviText;
use S3S\WP\DiviMigration\Parser\Node;
use S3S\WP\DiviMigration\Rules\ContactForm;
use WP_UnitTestCase;

/**
 * Tests the translation of Divi's front-end strings and the meta lines that
 * use them.
 */
class DiviTextTest extends WP_UnitTestCase {

	/**
	 * Translation file that a test writes.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * Removes the translation file and unloads Divi's domain.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unload_textdomain( DiviText::DOMAIN );

		if ( '' !== $this->file && file_exists( $this->file ) ) {
			wp_delete_file( $this->file );
		}

		parent::tear_down();
	}

	/**
	 * Sets the locale for the test.
	 *
	 * @param string $locale Locale.
	 * @return void
	 */
	private function use_locale( string $locale ): void {
		add_filter( 'pre_determine_locale', fn() => $locale );
	}

	/**
	 * Returns the texts of a module's meta line: the plain texts as they are
	 * and the other blocks by name.
	 *
	 * @param string $content Divi content.
	 * @return string[]
	 */
	private function meta_line( string $content ): array {
		$found = [];
		$walk  = function ( array $specs ) use ( &$walk, &$found ): void {
			foreach ( $specs as $spec ) {
				if ( 'is-divi-post-meta' === strtok( $spec['attributes']['className'] ?? '', ' ' ) ) {
					$found = $spec['innerBlocks'];
					return;
				}

				$walk( $spec['innerBlocks'] ?? [] );
			}
		};

		$walk( Converter::create()->convert_content( $content ) );

		return array_map( fn( array $block ) => 'core/html' === $block['name'] ? $block['attributes']['content'] : $block['name'], $found );
	}

	/**
	 * Without a translation file, Divi's strings stay in English, and the
	 * plural form follows the English rule.
	 *
	 * @return void
	 */
	public function test_strings_stay_english_without_a_translation(): void {
		$this->use_locale( 'xx_XX' );

		$this->assertSame( 'by %s', DiviText::translate( 'by %s' ) );
		$this->assertSame( '%s Comments', DiviText::translate_plural( '%s Comment', '%s Comments', 0, 'number of comments' ) );
		$this->assertSame( '%s Comment', DiviText::translate_plural( '%s Comment', '%s Comments', 1, 'number of comments' ) );
	}

	/**
	 * The gettext filters change Divi's strings, as on the Divi site. The
	 * Blog meta line puts the text before and after the author.
	 *
	 * @return void
	 */
	public function test_gettext_filters_apply(): void {
		$this->use_locale( 'pt_PT' );

		add_filter(
			'gettext_et_builder',
			fn( string $translation, string $text ) => 'by %s' === $text ? 'Lorem %s ipsum' : $translation,
			10,
			2
		);
		add_filter(
			'ngettext_with_context_et_builder',
			fn( string $translation, string $single, string $plural, int $number ) => '%s Comment' === $single ? ( 1 === $number ? '%s Lorem' : '%s Lorems' ) : $translation,
			10,
			4
		);

		$this->assertSame( 'Lorem %s ipsum', DiviText::translate( 'by %s' ) );
		$this->assertSame( [ 'Lorem', 'core/post-author-name', 'ipsum' ], $this->meta_line( '[et_pb_blog show_date="off" show_categories="off"][/et_pb_blog]' ) );

		$count = $this->meta_line( '[et_pb_blog show_author="off" show_date="off" show_categories="off" show_comments="on"][/et_pb_blog]' );

		$this->assertSame( [ 'core/post-comments-count' ], $count );
		$this->assertSame( '%s Lorems', DiviText::translate_plural( '%s Comment', '%s Comments', 2, 'number of comments' ) );
	}

	/**
	 * When Divi's domain is not loaded, the translation comes from Divi's
	 * file in the WordPress language folder, with its plural forms. The
	 * Post Title meta line puts the translated "by" before the author.
	 *
	 * @return void
	 */
	public function test_translation_file_loads_when_the_domain_is_not_loaded(): void {
		$this->use_locale( 'yy_YY' );

		$files = DiviText::files( 'yy_YY' );

		$this->assertSame( WP_LANG_DIR . '/themes/et_builder-yy_YY.mo', $files[0] );

		$mo = new \MO();
		$mo->set_header( 'Plural-Forms', 'nplurals=2; plural=(n > 1);' );
		$mo->add_entry(
			new \Translation_Entry(
				[
					'singular'     => 'by',
					'translations' => [ 'lorem' ],
				]
			)
		);
		$mo->add_entry(
			new \Translation_Entry(
				[
					'singular'     => '1 comment',
					'translations' => [ '1 ipsum' ],
				]
			)
		);
		$mo->add_entry(
			new \Translation_Entry(
				[
					'singular'     => '%s Comment',
					'plural'       => '%s Comments',
					'context'      => 'number of comments',
					'translations' => [ '%s ipsum', '%s ipsums' ],
				]
			)
		);

		wp_mkdir_p( dirname( $files[0] ) );
		$this->file = $files[0];
		$this->assertTrue( $mo->export_to_file( $this->file ) );
		$this->assertFalse( is_textdomain_loaded( DiviText::DOMAIN ) );

		$this->assertSame( 'lorem', DiviText::translate( 'by' ) );
		$this->assertTrue( is_textdomain_loaded( DiviText::DOMAIN ) );
		$this->assertSame( '1 ipsum', DiviText::translate( '1 comment' ) );
		$this->assertSame( '%s ipsum', DiviText::translate_plural( '%s Comment', '%s Comments', 0, 'number of comments' ) );
		$this->assertSame( '%s ipsums', DiviText::translate_plural( '%s Comment', '%s Comments', 2, 'number of comments' ) );
		$this->assertSame( [ 'lorem', 'core/post-author-name' ], $this->meta_line( '[et_pb_post_title date="off" categories="off" comments="off"][/et_pb_post_title]' ) );
	}

	/**
	 * A contact form without fields gets Divi's default labels, button text
	 * and message from Divi's translation file, also when Divi's domain is
	 * not loaded.
	 *
	 * @return void
	 */
	public function test_contact_form_defaults_use_the_translation_file(): void {
		$this->use_locale( 'yy_YY' );

		$mo = new \MO();

		foreach ( [
			'Name'                     => 'Lorem',
			'Email Address'            => 'Ipsum',
			'Message'                  => 'Dolor',
			'Submit'                   => 'Sit',
			'Thanks for contacting us' => 'Amet',
		] as $singular => $translation ) {
			$mo->add_entry(
				new \Translation_Entry(
					[
						'singular'     => $singular,
						'translations' => [ $translation ],
					]
				)
			);
		}

		$this->file = DiviText::files( 'yy_YY' )[0];
		wp_mkdir_p( dirname( $this->file ) );
		$this->assertTrue( $mo->export_to_file( $this->file ) );
		$this->assertFalse( is_textdomain_loaded( DiviText::DOMAIN ) );

		$rule = new ContactForm();
		$form = ( new \ReflectionMethod( $rule, 'form' ) )->invoke( $rule, new Node( 'et_pb_contact_form' ) );

		$this->assertSame( [ 'Lorem', 'Ipsum', 'Dolor' ], array_column( $form->fields, 'label' ) );
		$this->assertSame( 'Sit', $form->submit );
		$this->assertSame( 'Amet', $form->success );
	}
}
