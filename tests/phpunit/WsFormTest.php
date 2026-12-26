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
