<?php
/**
 * Regression tests for FormHelper::remove_file() and the existing-file keys.
 *
 * @package EverestForms\Tests
 * @since   3.6.7
 */

use EverestForms\Helpers\FormHelper;

/**
 * EVF_Form_Helper_Remove_File_Test class.
 */
class EVF_Form_Helper_Remove_File_Test extends WP_UnitTestCase {

	/**
	 * Real uploads base directory.
	 *
	 * @var string
	 */
	protected $uploads_dir;

	/**
	 * Uploads base URL.
	 *
	 * @var string
	 */
	protected $uploads_url;

	/**
	 * Paths to remove after each test, deepest first.
	 *
	 * @var array
	 */
	protected $cleanup = array();

	/**
	 * Resolve the uploads base.
	 *
	 * @before
	 */
	public function create_fixtures() {
		$upload_dir = wp_get_upload_dir();
		wp_mkdir_p( $upload_dir['basedir'] );
		$this->uploads_dir = wp_normalize_path( realpath( $upload_dir['basedir'] ) );
		$this->uploads_url = $upload_dir['baseurl'];
	}

	/**
	 * Remove the fixtures.
	 *
	 * @after
	 */
	public function remove_fixtures() {
		foreach ( array_reverse( $this->cleanup ) as $path ) {
			if ( is_file( $path ) ) {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
			} elseif ( is_dir( $path ) ) {
				rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
			}
		}

		$this->cleanup = array();
	}

	/**
	 * Create a file and track it, and any directories it needs, for cleanup.
	 *
	 * @param string $path File path.
	 * @return string Normalized file path.
	 */
	protected function make_file( $path ) {
		$path    = wp_normalize_path( $path );
		$missing = array();
		$dir     = dirname( $path );

		while ( ! is_dir( $dir ) ) {
			$missing[] = $dir;
			$dir       = dirname( $dir );
		}

		wp_mkdir_p( dirname( $path ) );
		$this->cleanup = array_merge( $this->cleanup, array_reverse( $missing ) );

		if ( ! file_exists( $path ) ) {
			file_put_contents( $path, 'data' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
			$this->cleanup[] = $path;
		}

		return $path;
	}

	/**
	 * Traversal out of everest_forms_uploads must not delete the target.
	 */
	public function test_traversal_outside_plugin_uploads_is_not_deleted() {
		$root    = $this->make_file( $this->uploads_dir . '/evf-remove-file-victim.txt' );
		$media   = $this->make_file( $this->uploads_dir . '/2026/11/evf-remove-file-victim.txt' );
		$sibling = $this->make_file( $this->uploads_dir . '-evf-sibling/evf-remove-file-victim.txt' );

		FormHelper::remove_file( $this->uploads_url . '/2026/11/evf-remove-file-victim.txt' );
		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/../evf-remove-file-victim.txt' );
		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/..\\2026/11/evf-remove-file-victim.txt' );
		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/../../' . basename( $this->uploads_dir ) . '-evf-sibling/evf-remove-file-victim.txt' );

		$this->assertFileExists( $root );
		$this->assertFileExists( $media );
		$this->assertFileExists( $sibling );
	}

	/**
	 * A ".." segment is rejected even when it resolves inside everest_forms_uploads.
	 */
	public function test_dot_dot_segment_is_rejected() {
		$file = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1-evftest/evf-remove-file.txt' );

		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/1-evftest/../1-evftest/evf-remove-file.txt' );

		$this->assertFileExists( $file );
	}

	/**
	 * Protected files and non-string input are ignored.
	 */
	public function test_protected_files_are_not_deleted() {
		$index = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1-evftest/index.html' );

		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/1-evftest/index.html' );
		FormHelper::remove_file( array( 'not-a-url' ) );

		$this->assertFileExists( $index );
	}

	/**
	 * Upload and signature files inside everest_forms_uploads are still removed.
	 */
	public function test_plugin_upload_files_are_deleted() {
		$upload    = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1-evftest/evf-remove-file.pdf' );
		$signature = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1/signature/signature_1.png' );
		$named     = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1-evftest/report-uploads.pdf' );
		$scheme    = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/1-evftest/evf-remove-file-https.pdf' );

		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/1-evftest/evf-remove-file.pdf' );
		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/1/signature/signature_1.png' );
		FormHelper::remove_file( $this->uploads_url . '/everest_forms_uploads/1-evftest/report-uploads.pdf' );
		FormHelper::remove_file( set_url_scheme( $this->uploads_url, 'https' ) . '/everest_forms_uploads/1-evftest/evf-remove-file-https.pdf' );

		$this->assertFileNotExists( $upload );
		$this->assertFileNotExists( $signature );
		$this->assertFileNotExists( $named );
		$this->assertFileNotExists( $scheme );
	}

	/**
	 * A key is only valid for the form, field and URL it was issued for.
	 */
	public function test_file_key_is_bound_to_form_field_and_url() {
		$url  = $this->uploads_url . '/everest_forms_uploads/1-evftest/a.pdf';
		$file = array(
			'value' => $url,
			'key'   => FormHelper::get_file_key( 1, 'fu-1', $url ),
		);

		$this->assertTrue( FormHelper::is_valid_file_key( 1, 'fu-1', $file ) );
		$this->assertFalse( FormHelper::is_valid_file_key( 2, 'fu-1', $file ) );
		$this->assertFalse( FormHelper::is_valid_file_key( 1, 'fu-2', $file ) );
		$this->assertFalse( FormHelper::is_valid_file_key( 1, 'fu-1', array_merge( $file, array( 'value' => $url . 'x' ) ) ) );
		$this->assertFalse( FormHelper::is_valid_file_key( 1, 'fu-1', array( 'value' => $url ) ) );
		$this->assertFalse(
			FormHelper::is_valid_file_key(
				1,
				'fu-1',
				array(
					'value' => array( $url ),
					'key'   => array( 'x' ),
				)
			)
		);
		$this->assertFalse( FormHelper::is_valid_file_key( 1, 'fu-1', null ) );
	}
}
