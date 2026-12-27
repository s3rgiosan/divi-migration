<?php

namespace S3S\WP\DiviMigration\Tests;

use ReflectionMethod;
use S3S\WP\DiviMigration\Targets\FormData;
use S3S\WP\DiviMigration\Targets\WsForm;

/**
 * Tests the actions that the WS Form target sets on a form.
 */
class WsFormTest extends TestCase {

	/**
	 * Loads the WS Form test double.
	 *
	 * @return void
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		if ( ! class_exists( 'WS_Form_Meta' ) ) {
			require_once __DIR__ . '/stubs/ws-form.php';
		}
	}

	/**
	 * A reply goes to the address in the last required email field, as on Divi.
	 *
	 * @return void
	 */
	public function test_email_action_replies_to_the_last_required_email_field(): void {
		$this->assertSame( '#field(9)', $this->reply_to( [ 'text', 'email', 'email', 'textarea' ], [] ) );
	}

	/**
	 * An email field that is not required does not supply the reply address.
	 *
	 * @return void
	 */
	public function test_optional_email_field_is_not_the_reply_address(): void {
		$this->assertSame( '#field(7)', $this->reply_to( [ 'email', 'email', 'textarea' ], [], [ 1 ] ) );
		$this->assertSame( '', $this->reply_to( [ 'text', 'email' ], [], [ 1 ] ) );
	}

	/**
	 * A form with its own recipients gets the same reply address.
	 *
	 * @return void
	 */
	public function test_reply_address_does_not_depend_on_the_recipients(): void {
		$this->assertSame( '#field(7)', $this->reply_to( [ 'email', 'textarea' ], [ 'team@example.com' ] ) );
	}

	/**
	 * A form with no email field keeps the empty reply address.
	 *
	 * @return void
	 */
	public function test_form_without_an_email_field_has_no_reply_address(): void {
		$this->assertSame( '', $this->reply_to( [ 'text', 'textarea' ], [] ) );
	}

	/**
	 * The fields and the button get their widths in the second breakpoint of
	 * the active framework, and the consent checkbox goes. WS Form has no
	 * `breakpoint_framework()` method here.
	 *
	 * @return void
	 */
	public function test_fields_get_their_widths(): void {
		$field  = fn( int $id, string $type ) => (object) [
			'id'    => $id,
			'type'  => $type,
			'label' => 'Lorem',
			'meta'  => (object) [],
		];
		$source = fn( string $type, float $width ) => [
			'label' => 'Lorem',
			'type'  => $type,
			'width' => $width,
		];
		$form   = new FormData( 'contact:1', 'Contact', [ $source( 'text', 0.5 ), $source( 'checkbox', 0.5 ), $source( 'textarea', 1 ) ], 'Send', '', [] );

		$form->submit_width = 0.25;

		$fields = [ $field( 1, 'text' ), $field( 2, 'checkbox' ), $field( 3, 'textarea' ), $field( 4, 'checkbox' ), $field( 5, 'submit' ) ];

		\WS_Form_Field::$fields = [];

		( new ReflectionMethod( WsForm::class, 'adjust_fields' ) )->invoke(
			new WsForm(),
			(object) [
				'id'     => 3,
				'groups' => [ (object) [ 'sections' => [ (object) [ 'fields' => $fields ] ] ] ],
			],
			$form
		);

		$widths = array_map( fn( ?object $saved ) => null === $saved ? 'deleted' : ( $saved->meta->breakpoint_size_50 ?? '' ), \WS_Form_Field::$fields );

		$this->assertSame(
			[
				1 => '12',
				2 => '12',
				3 => '',
				4 => 'deleted',
				5 => '6',
			],
			$widths
		);
		$this->assertSame( 'Send', \WS_Form_Field::$fields[5]->label );
	}

	/**
	 * A form whose option entry is gone is found by the source key that it
	 * keeps, without the forms in the trash, and the option gets its ID again.
	 *
	 * @return void
	 */
	public function test_form_is_found_again_without_the_option(): void {
		global $wpdb;

		$target = new WsForm();

		$remember = new ReflectionMethod( $target, 'remember' );
		$remember->invoke( $target, 3, 'contact:1' );

		$meta = (array) \WS_Form_Meta::$saved;

		// phpcs:disable WordPress.DB -- The tables of WS Form exist only in this test.
		$wpdb->query( "CREATE TEMPORARY TABLE {$wpdb->prefix}wsf_form ( id int, status varchar(20) )" );
		$wpdb->query( "CREATE TEMPORARY TABLE {$wpdb->prefix}wsf_form_meta ( parent_id int, meta_key varchar(191), meta_value longtext )" );

		foreach ( [
			2 => 'trash',
			3 => 'publish',
			4 => 'publish',
		] as $id => $status ) {
			$wpdb->insert(
				$wpdb->prefix . 'wsf_form',
				[
					'id'     => $id,
					'status' => $status,
				]
			);
			$wpdb->insert(
				$wpdb->prefix . 'wsf_form_meta',
				[
					'parent_id'  => $id,
					'meta_key'   => array_key_first( $meta ),
					'meta_value' => reset( $meta ),
				]
			);
		}

		try {
			delete_option( WsForm::OPTION );

			$form = new FormData( 'contact:1', 'Contact', [], 'Send', '', [] );

			$this->assertSame( '3', $target->build( $form, false )['attributes']['form_id'] );
			$this->assertFalse( get_option( WsForm::OPTION ) );
			$this->assertSame( '3', $target->build( $form )['attributes']['form_id'] );
			$this->assertSame( [ 'contact:1' => 3 ], get_option( WsForm::OPTION ) );
			$this->assertSame( '', $target->build( new FormData( 'contact:2', 'Contact', [], 'Send', '', [] ), false )['attributes']['form_id'] ?? '' );
		} finally {
			$wpdb->query( "DROP TEMPORARY TABLE {$wpdb->prefix}wsf_form, {$wpdb->prefix}wsf_form_meta" );
		}
		// phpcs:enable WordPress.DB
	}

	/**
	 * Returns the reply address that the target saves. The fields get the IDs
	 * 7, 8 and so on.
	 *
	 * @param string[] $types    Field types.
	 * @param string[] $email    Recipients.
	 * @param int[]    $optional Indexes of the fields that are not required.
	 * @return string
	 */
	private function reply_to( array $types, array $email, array $optional = [] ): string {
		$fields = [];

		foreach ( $types as $index => $type ) {
			$fields[] = (object) [
				'id'   => $index + 7,
				'type' => $type,
				'meta' => (object) [ 'required' => in_array( $index, $optional, true ) ? '' : 'on' ],
			];
		}

		$data = [
			'id'   => 'email',
			'meta' => [ 'action_email_reply_to_email' => '' ],
		];

		$form_object = (object) [
			'id'     => 3,
			'groups' => [ (object) [ 'sections' => [ (object) [ 'fields' => $fields ] ] ] ],
			'meta'   => (object) [
				'action' => (object) [
					'groups' => [ (object) [ 'rows' => [ (object) [ 'data' => [ 'Send Email', wp_json_encode( $data ) ] ] ] ] ],
				],
			],
		];

		$method = new ReflectionMethod( WsForm::class, 'adjust_actions' );
		$method->invoke( new WsForm(), $form_object, new FormData( 'contact:1', 'Contact', [], 'Send', '', $email ) );

		$saved = json_decode( \WS_Form_Meta::$saved->action->groups[0]->rows[0]->data[1] );

		return $saved->meta->action_email_reply_to_email;
	}
}
