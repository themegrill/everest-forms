<?php
/**
 * Tests for the functions that clean and format values.
 *
 * @package EverestForms\Tests
 */

/**
 * EVF_Formatting_Functions_Test class.
 */
class EVF_Formatting_Functions_Test extends WP_UnitTestCase {

	/**
	 * Lists are cleaned at every level, and 0 and keys are kept.
	 */
	public function test_evf_clean() {
		$this->assertSame(
			array(
				'name' => 'Ann',
				'list' => array( 'a' => '0', 'b' => 'two lines' ),
				'none' => null,
			),
			evf_clean(
				array(
					'name' => ' <b>Ann</b><script>alert(1)</script> ',
					'list' => array( 'a' => 0, 'b' => "two\nlines" ),
					'none' => null,
				)
			)
		);
	}

	/**
	 * A paragraph answer keeps its lines but not its HTML.
	 */
	public function test_evf_sanitize_textarea_keeps_lines() {
		$this->assertSame( "First\n\nThird", evf_sanitize_textarea( "First\n\n<b>Third</b>" ) );
	}

	/**
	 * Rich text keeps its formatting, but nothing that can run code or trigger admin scripts.
	 */
	public function test_evf_sanitize_wysiwyg() {
		$clean = evf_sanitize_wysiwyg( '<p class="c" id="i" data-evf="x" onclick="alert(1)" style="text-align:center">Hi <strong>you</strong></p><script>alert(1)</script>' );

		$this->assertStringContainsString( '<strong>you</strong>', $clean );
		$this->assertStringContainsString( 'text-align:center', $clean );

		foreach ( array( 'class=', 'id=', 'data-evf', 'onclick', '<script' ) as $removed ) {
			$this->assertStringNotContainsString( $removed, $clean );
		}

		$this->assertSame( '', evf_sanitize_wysiwyg( array( '<p>Hi</p>' ) ), 'A list is not rich text.' );
	}

	/**
	 * Attributes can't be closed early by their value.
	 */
	public function test_evf_implode_html_attributes_escapes() {
		$this->assertSame(
			'data-max="0" title="&quot; onclick=&quot;alert(1)"',
			evf_implode_html_attributes( array( 'data-max' => 0, 'title' => '" onclick="alert(1)' ) )
		);
	}

	/**
	 * Settings are saved as text, so each way to write yes and no must be understood.
	 *
	 * @dataProvider switches
	 *
	 * @param mixed $value    Saved value.
	 * @param bool  $expected Whether it means yes.
	 */
	public function test_evf_string_to_bool( $value, $expected ) {
		$this->assertSame( $expected, evf_string_to_bool( $value ) );
		$this->assertSame( $expected ? 'yes' : 'no', evf_bool_to_string( $value ) );
	}

	/**
	 * Values for test_evf_string_to_bool().
	 *
	 * @return array
	 */
	public function switches() {
		return array(
			'yes'        => array( 'yes', true ),
			'text 1'     => array( '1', true ),
			'number 1'   => array( 1, true ),
			'true'       => array( true, true ),
			'text true'  => array( 'true', true ),
			'no'         => array( 'no', false ),
			'text 0'     => array( '0', false ),
			'empty'      => array( '', false ),
			'text false' => array( 'false', false ),
			'missing'    => array( null, false ),
		);
	}
}
