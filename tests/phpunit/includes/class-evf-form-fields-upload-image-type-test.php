<?php
/**
 * Regression tests for Image Upload fields accepting only image files.
 *
 * @package EverestForms\Tests
 * @since   3.6.8
 */

/**
 * EVF_Form_Fields_Upload_Image_Type_Test class.
 */
class EVF_Form_Fields_Upload_Image_Type_Test extends WP_UnitTestCase {

	/**
	 * Form ID used by the format() tests.
	 *
	 * @var int
	 */
	const FORM_ID = 9259;

	/**
	 * Paths and directories to remove after each test.
	 *
	 * @var array
	 */
	protected $cleanup = array();

	/**
	 * Remove the fixtures.
	 *
	 * @after
	 */
	public function remove_fixtures() {
		foreach ( array_reverse( $this->cleanup ) as $path ) {
			if ( is_dir( $path ) ) {
				$this->rmdir( $path );
				$this->delete_folders( $path );
			} elseif ( is_file( $path ) ) {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
			}
		}

		$this->cleanup = array();
		$_POST         = array();

		unset( evf()->task->form_fields['img'], evf()->task->errors[ self::FORM_ID ] );
	}

	/**
	 * Configured non-image extensions are dropped from an Image Upload field.
	 */
	public function test_image_field_drops_configured_non_image_extensions() {
		$extensions = $this->extensions( 'EVF_Field_Image_Upload', 'jpg,png,pdf' );

		$this->assertEqualsCanonicalizing( array( 'jpg', 'png' ), $extensions );
	}

	/**
	 * An Image Upload field limited to non-image extensions falls back to image types.
	 */
	public function test_image_field_with_only_non_image_extensions_allows_images() {
		$extensions = $this->extensions( 'EVF_Field_Image_Upload', 'pdf' );

		$this->assertNotContains( 'pdf', $extensions );
		$this->assertContains( 'png', $extensions );
		$this->assertContains( 'jpg', $extensions );
	}

	/**
	 * An Image Upload field with no extensions allows image types only.
	 */
	public function test_image_field_without_extensions_allows_only_images() {
		$extensions = $this->extensions( 'EVF_Field_Image_Upload', '' );

		$this->assertNotContains( 'pdf', $extensions );
		$this->assertNotContains( 'txt', $extensions );
		$this->assertContains( 'png', $extensions );
	}

	/**
	 * File Upload fields keep their configured extensions.
	 */
	public function test_file_upload_field_keeps_configured_extensions() {
		$extensions = $this->extensions( 'EVF_Field_File_Upload', 'pdf,txt' );

		$this->assertEqualsCanonicalizing( array( 'pdf', 'txt' ), $extensions );
	}

	/**
	 * The upload request rejects a PDF for an Image Upload field.
	 */
	public function test_upload_rejects_pdf_for_image_field() {
		$field = $this->field( 'EVF_Field_Image_Upload', array( 'extensions' => '' ) );
		$path  = $this->make_file( get_temp_dir() . 'evf-1259-doc.pdf', $this->pdf() );

		$this->assertContains( 'File type is not allowed.', $field->ajax_validate( UPLOAD_ERR_OK, 'pdf', $path, 'doc.pdf' ) );
	}

	/**
	 * The upload request accepts an image with an uppercase name.
	 */
	public function test_upload_accepts_uppercase_image_name() {
		$field = $this->field( 'EVF_Field_Image_Upload', array( 'extensions' => 'jpg,png' ) );
		$path  = $this->make_file( get_temp_dir() . 'evf-1259-pic.png', $this->png() );

		$this->assertSame( array(), $field->ajax_validate( UPLOAD_ERR_OK, 'png', $path, 'PIC.PNG' ) );
	}

	/**
	 * The upload request still accepts a PDF for a File Upload field.
	 */
	public function test_upload_accepts_pdf_for_file_upload_field() {
		$field = $this->field( 'EVF_Field_File_Upload', array( 'extensions' => 'pdf' ) );
		$path  = $this->make_file( get_temp_dir() . 'evf-1259-doc.pdf', $this->pdf() );

		$this->assertSame( array(), $field->ajax_validate( UPLOAD_ERR_OK, 'pdf', $path, 'doc.pdf' ) );
	}

	/**
	 * A temporary PDF submitted through an Image Upload field is rejected.
	 */
	public function test_submit_rejects_temp_pdf_in_image_field() {
		$this->submit_tmp_file( 'evf-1259-doc.pdf', 'doc.pdf', $this->pdf() );

		try {
			$this->format();
		} catch ( Exception $e ) {
			$this->assertSame( 'File type is not allowed.', evf()->task->errors[ self::FORM_ID ]['img'] );
			return;
		}

		$this->fail( 'A PDF submitted through an Image Upload field was accepted.' );
	}

	/**
	 * A temporary image with an uppercase name is stored on submit.
	 */
	public function test_submit_accepts_uppercase_image_name() {
		$this->submit_tmp_file( 'evf-1259-pic.png', 'PIC.PNG', $this->png() );

		$this->format();

		$this->assertCount( 1, evf()->task->form_fields['img']['value_raw'] );
	}

	/**
	 * Get the allowed extensions of a field.
	 *
	 * @param string $class      Field class.
	 * @param string $extensions Configured extensions.
	 * @return array
	 */
	protected function extensions( $class, $extensions ) {
		$field    = $this->field( $class, array( 'extensions' => $extensions ) );
		$ext_type = $this->call( $field, 'get_field_ext_type' );
		$allowed  = $this->call( $field, 'get_extensions', array( $ext_type ) );

		return array_values( $allowed );
	}

	/**
	 * Build a field without running its constructor.
	 *
	 * @param string $class      Field class.
	 * @param array  $field_data Field settings.
	 * @return EVF_Form_Fields_Upload
	 */
	protected function field( $class, $field_data ) {
		$reflection = new ReflectionClass( $class );
		$field      = $reflection->newInstanceWithoutConstructor();
		$type       = 'EVF_Field_Image_Upload' === $class ? 'image-upload' : 'file-upload';

		$field->type       = $type;
		$field->field_data = array_merge( array( 'type' => $type ), $field_data );

		return $field;
	}

	/**
	 * Call a protected method.
	 *
	 * @param object $field  Field instance.
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	protected function call( $field, $method, $args = array() ) {
		$method = new ReflectionMethod( $field, $method );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invokeArgs( $field, $args );
	}

	/**
	 * Put a file in the temporary uploads folder and post it for the image field.
	 *
	 * @param string $tmp_name Temporary file name.
	 * @param string $name     Original file name.
	 * @param string $contents File contents.
	 */
	protected function submit_tmp_file( $tmp_name, $name, $contents ) {
		$uploads = wp_upload_dir();
		$root    = untrailingslashit( $uploads['basedir'] ) . '/everest_forms_uploads';

		wp_mkdir_p( $root . '/tmp' );
		$this->cleanup[] = $root;
		$this->make_file( $root . '/tmp/' . $tmp_name, $contents );

		$_POST[ 'everest_forms_' . self::FORM_ID . '_img' ] = wp_json_encode(
			array(
				array(
					'file' => $tmp_name,
					'name' => $name,
				),
			)
		);
	}

	/**
	 * Run format() for the image field.
	 */
	protected function format() {
		$field     = $this->field( 'EVF_Field_Image_Upload', array() );
		$form_data = array(
			'id'          => self::FORM_ID,
			'created'     => '2026-12-04',
			'form_fields' => array(
				'img' => array(
					'id'         => 'img',
					'type'       => 'image-upload',
					'label'      => 'Image',
					'extensions' => 'jpg,png',
				),
			),
		);

		$field->format( 'img', array(), $form_data, 'image_upload' );
	}

	/**
	 * Create a file and track it for cleanup.
	 *
	 * @param string $path     File path.
	 * @param string $contents File contents.
	 * @return string
	 */
	protected function make_file( $path, $contents ) {
		file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
		$this->cleanup[] = $path;

		return $path;
	}

	/**
	 * A 1x1 PNG image.
	 *
	 * @return string
	 */
	protected function png() {
		return base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Test fixture.
	}

	/**
	 * A minimal PDF document.
	 *
	 * @return string
	 */
	protected function pdf() {
		return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
	}
}
