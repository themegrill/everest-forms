<?php
/**
 * Regression tests for sanitizing every submitted field.
 *
 * @package EverestForms\Tests
 * @since   3.7.0
 */

/**
 * EVF_Sanitize_Entry_Test class.
 */
class EVF_Sanitize_Entry_Test extends WP_UnitTestCase {

	/**
	 * Form ID used across the tests.
	 *
	 * @var int
	 */
	protected $form_id;

	/**
	 * Create a form whose first field is a plain text field.
	 *
	 * @before
	 */
	public function create_fixtures() {
		$types = array(
			'first' => 'text',
			'text'  => 'text',
			'email' => 'email',
			'area'  => 'textarea',
			'addr'  => 'address',
			'radio' => 'radio',
			'check' => 'checkbox',
			'sign'  => 'signature',
			'pass'  => 'password',
		);

		$form_fields = array();
		foreach ( $types as $id => $type ) {
			$form_fields[ $id ] = array(
				'id'   => $id,
				'type' => $type,
			);
		}

		$this->form_id = self::factory()->post->create(
			array(
				'post_type'    => 'everest_form',
				'post_content' => evf_encode( array( 'form_fields' => $form_fields ) ),
			)
		);
	}

	/**
	 * Sanitize submitted values.
	 *
	 * @param array $form_fields Submitted values by field ID.
	 * @return array
	 */
	protected function sanitize( $form_fields ) {
		$entry = evf_sanitize_entry(
			array(
				'id'          => $this->form_id,
				'form_fields' => $form_fields,
			)
		);

		return $entry['form_fields'];
	}

	/**
	 * Fields after the first one are sanitized too.
	 */
	public function test_every_field_is_sanitized() {
		$bad = '<b>Bold</b><script>alert(1)</script>';

		$this->assertSame(
			array(
				'first' => 'Bold',
				'text'  => 'Bold',
				'email' => 'Bold',
				'area'  => "Line Bold\nx < 5 and y > 3",
				'addr'  => array(
					'address1' => 'Bold',
					'city'     => 'Bold',
				),
			),
			$this->sanitize(
				array(
					'first' => $bad,
					'text'  => $bad,
					'email' => $bad,
					'area'  => "Line $bad\nx < 5 and y > 3",
					'addr'  => array(
						'address1' => $bad,
						'city'     => $bad,
					),
				)
			)
		);
	}

	/**
	 * Choices keep the markup their saved labels have, so they still match.
	 */
	public function test_choices_still_match_saved_labels() {
		$this->assertSame(
			array(
				'radio' => '&lt; 18',
				'check' => array( '<strong>Pro</strong>', 'Basic' ),
			),
			$this->sanitize(
				array(
					'radio' => '< 18',
					'check' => array( '<strong onclick="alert(1)">Pro</strong>', 'Basic' ),
				)
			)
		);
	}

	/**
	 * A drawn signature and a password reach processing unchanged.
	 */
	public function test_signature_and_password_are_kept() {
		$fields = array(
			'sign' => array( 'signature_image' => 'data:image/png;base64,iVBORw0KGgo=' ),
			'pass' => array(
				'primary'   => 'Kx9%a3Bq!z<p>',
				'secondary' => 'Kx9%a3Bq!z<p>',
			),
		);

		$this->assertSame( $fields, $this->sanitize( $fields ) );
	}
}
