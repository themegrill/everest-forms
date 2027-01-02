<?php
/**
 * Test for the core functions.
 *
 * @since 1.0.0
 */
class Core_Functions_Tests extends WP_UnitTestCase {

	/**
	 * Test evf string translation function.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public function test_evf_string_translation() {
		$value = evf_string_translation( 10, 'first_name', 'john', 'home' );
		$this->assertEquals( 'john', $value, 'Value should not change when WPML doens\'t exit' );

		// Stand in for WPML's translation function.
		function icl_t( $context, $name, $value ) {
			return array( 'everest_forms_10', 'first_name', 'john' ) === array( $context, $name, $value ) ? 'doe' : $value;
		}

		$value = evf_string_translation( 10, 'first_name', 'john' );
		$this->assertEquals( 'doe', $value, 'Value shoud change when WPML exists' );
	}

	/**
	 * [text](address) becomes a link. Other text stays as it is.
	 */
	public function test_evf_process_hyperlink_syntax() {
		$this->assertSame( 'Hello', evf_process_hyperlink_syntax( 'Hello' ) );

		$text = evf_process_hyperlink_syntax( 'Read [our terms](https://example.com/terms) first' );
		$this->assertStringContainsString( 'href="https://example.com/terms"', $text );
		$this->assertStringContainsString( '>our terms</a> first', $text );
		$this->assertStringNotContainsString( '[', $text );

		$this->assertSame( 'https://example.com', evf_process_hyperlink_syntax( '[Site](https://example.com)', true ), 'Only the address is kept for plain text.' );
	}

	/**
	 * A link to a page by its ID opens that page.
	 */
	public function test_link_to_a_page_by_its_id() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$text    = evf_process_hyperlink_syntax( "[Policy](?page_id=$page_id)" );

		$this->assertStringContainsString( 'href="' . get_page_link( $page_id ) . '"', $text );
		$this->assertStringContainsString( "data-page-id=\"$page_id\"", $text );
	}

	/**
	 * Links and styles work together, and HTML typed in a label is not run.
	 */
	public function test_evf_process_syntaxes() {
		$text = evf_process_syntaxes( ' I accept the `new` [terms](https://example.com) <script>alert(1)</script> ' );

		$this->assertStringStartsWith( 'I accept the <i>new</i> <a ', $text );
		$this->assertStringContainsString( '>terms</a>', $text );
		$this->assertStringContainsString( '&lt;script&gt;', $text );
		$this->assertStringNotContainsString( '<script>', $text );

		$this->assertSame( ' <b>label</b> ', evf_process_syntaxes( ' <b>label</b> ', false, false ), 'Spaces and HTML are kept when asked.' );
	}

	/**
	 * Test extract page ids function.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public function test_evf_extract_page_ids() {
		$page_id = evf_extract_page_ids('https://wpeverest.me/page_id=20' );
		$this->assertEquals( array(20), $page_id, 'Page id should extract from the text' );
	}

	/**
	 * Text between backticks is italic, and \` stays a normal backtick.
	 */
	public function test_evf_process_italic_syntax() {
		$this->assertSame( 'Label', evf_process_italic_syntax( 'Label' ) );
		$this->assertSame( 'A <i>nice</i> <i>label</i>', evf_process_italic_syntax( 'A `nice` `label`' ) );
		$this->assertSame( 'Not `italic`', evf_process_italic_syntax( 'Not \\`italic\\`' ) );
	}

	/**
	 * Test date range function.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public function test_evf_date_range() {

		$dates   = evf_date_range( '07/04/2021', '07/06/2021', '+1 day', 'Y/m/d' );
		$this->assertEquals( array('2021/07/04','2021/07/05','2021/07/06'), $dates, 'Date List should be shown from the first day to last with particular format step by 1 day' );

	}

	/**
	 * Test parse args function.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public function test_evf_parse_args(){
		$args = array(
			'abc' => array( 123, 124 ),
			'xyz' => 245
		);
		$defaults  = array( 'pqr' => 526 );
		$result   = evf_parse_args( $args, $defaults );
		$this->assertEquals(
			array(
				'pqr' => 526,
			   	'abc' => array( 123, 124 ),
			    'xyz' => 245
			), $result, 'Value should change' );

	}
}
