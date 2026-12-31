<?php
/**
 * Regression tests for entry file attachments staying inside uploads.
 *
 * @package EverestForms\Tests
 * @since   3.6.4
 */

/**
 * EVF_Form_Fields_Upload_Attachment_Test class.
 */
class EVF_Form_Fields_Upload_Attachment_Test extends WP_UnitTestCase {

	/**
	 * Upload field instance under test.
	 *
	 * @var EVF_Field_File_Upload
	 */
	protected $field;

	/**
	 * Real uploads base directory.
	 *
	 * @var string
	 */
	protected $uploads_dir;

	/**
	 * Real file outside the uploads directory.
	 *
	 * @var string
	 */
	protected $outside_file;

	/**
	 * Paths to remove after each test, deepest first.
	 *
	 * @var array
	 */
	protected $cleanup = array();

	/**
	 * Create the fixtures.
	 *
	 * @before
	 */
	public function create_fixtures() {
		$reflection  = new ReflectionClass( 'EVF_Field_File_Upload' );
		$this->field = $reflection->newInstanceWithoutConstructor();
		$upload_dir  = wp_get_upload_dir();

		wp_mkdir_p( $upload_dir['basedir'] );

		$this->uploads_dir  = wp_normalize_path( realpath( $upload_dir['basedir'] ) );
		$this->outside_file = wp_normalize_path( wp_tempnam( 'evf-outside-file' ) );

		file_put_contents( $this->outside_file, 'secret' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
		$this->cleanup[] = $this->outside_file;
	}

	/**
	 * Remove the fixtures.
	 *
	 * @after
	 */
	public function remove_fixtures() {
		foreach ( array_reverse( $this->cleanup ) as $path ) {
			if ( is_link( $path ) || is_file( $path ) ) {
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

		file_put_contents( $path, 'png' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
		$this->cleanup[] = $path;

		return $path;
	}

	/**
	 * Call the protected path resolver.
	 *
	 * @param mixed $path Path to resolve.
	 * @return string|false
	 */
	protected function resolve( $path ) {
		$method = new ReflectionMethod( $this->field, 'resolve_uploads_file_path' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $this->field, $path );
	}

	/**
	 * Store an entry with the given fields, and return its ID.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $meta    Meta key to field data map.
	 * @return int
	 */
	protected function create_entry( $form_id, $meta ) {
		global $wpdb;

		$fields = array();

		foreach ( $meta as $meta_key => $field ) {
			$fields[] = array_merge( array( 'meta_key' => $meta_key ), $field ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'evf_entries',
			array(
				'form_id'      => $form_id,
				'user_id'      => 0,
				'user_device'  => '',
				'referer'      => '',
				'fields'       => wp_json_encode( $fields ),
				'status'       => 'publish',
				'viewed'       => 1,
				'date_created' => current_time( 'mysql', true ),
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * A file directly inside uploads resolves to its real path.
	 */
	public function test_file_inside_uploads_is_accepted() {
		$file = $this->make_file( $this->uploads_dir . '/evf-attach-test.png' );

		$this->assertSame( $file, $this->resolve( $file ) );
	}

	/**
	 * A file in a nested uploads directory resolves to its real path.
	 */
	public function test_file_in_nested_uploads_directory_is_accepted() {
		$file = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/evf-attach-test/signature/signature_1.png' );

		$this->assertSame( $file, $this->resolve( $file ) );
	}

	/**
	 * An existing file outside uploads is rejected.
	 */
	public function test_file_outside_uploads_is_rejected() {
		$this->assertFalse( $this->resolve( $this->outside_file ) );
		$this->assertFalse( $this->resolve( __FILE__ ) );
	}

	/**
	 * A path that starts in uploads but traverses out of it is rejected.
	 */
	public function test_directory_traversal_is_rejected() {
		$traversal = $this->uploads_dir . str_repeat( '/..', substr_count( $this->uploads_dir, '/' ) ) . $this->outside_file;

		$this->assertFileExists( $traversal );
		$this->assertFalse( $this->resolve( $traversal ) );
	}

	/**
	 * Missing files, directories, and non-string values are rejected.
	 */
	public function test_invalid_values_are_rejected() {
		$this->assertFalse( $this->resolve( $this->uploads_dir . '/evf-attach-test-missing.png' ) );
		$this->assertFalse( $this->resolve( $this->uploads_dir ) );
		$this->assertFalse( $this->resolve( '' ) );
		$this->assertFalse( $this->resolve( array( $this->outside_file ) ) );
		$this->assertFalse( $this->resolve( $this->uploads_dir . "/evf-attach-test.png\0.txt" ) );
	}

	/**
	 * A symlink inside uploads that points outside uploads is rejected.
	 */
	public function test_symlink_pointing_outside_uploads_is_rejected() {
		$link = $this->uploads_dir . '/evf-attach-test-link.png';

		if ( ! function_exists( 'symlink' ) || ! @symlink( $this->outside_file, $link ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->markTestSkipped( 'Symlinks are not supported here.' );
		}

		$this->cleanup[] = $link;

		$this->assertFalse( $this->resolve( $link ) );
	}

	/**
	 * A sibling directory that shares the uploads path as a string prefix is rejected.
	 */
	public function test_sibling_directory_sharing_uploads_prefix_is_rejected() {
		$file = $this->make_file( $this->uploads_dir . '-evf-attach-test/secret.png' );

		$this->assertFalse( $this->resolve( $file ) );
	}

	/**
	 * Only signature files from the entry's own form signature folder are attached.
	 */
	public function test_attach_entry_files_only_attaches_own_form_signatures() {
		$form_dir   = $this->uploads_dir . '/everest_forms_uploads/987654';
		$signature  = $this->make_file( $form_dir . '/signature/signature_1.png' );
		$upload     = $this->make_file( $form_dir . '/upload.png' );
		$other_form = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/987655/signature/signature_2.png' );
		$other_file = $this->make_file( $this->uploads_dir . '/evf-attach-test-other.png' );
		$upload_url = wp_get_upload_dir()['baseurl'] . '/everest_forms_uploads/987654/upload.png';
		$entry_id   = $this->create_entry(
			987654,
			array(
				'signature_valid'      => $this->signature_field( $signature ),
				'signature_upload'     => $this->signature_field( $upload ),
				'signature_other_form' => $this->signature_field( $other_form ),
				'signature_uploads'    => $this->signature_field( $other_file ),
				'signature_outside'    => $this->signature_field( $this->outside_file ),
				'signature_traversal'  => $this->signature_field( $form_dir . '/signature/../../../../../../../../../../..' . $this->outside_file ),
				'signature_php'        => $this->signature_field( __FILE__ ),
				'file_upload_1'        => array(
					'type'      => 'file-upload',
					'value'     => $upload_url,
					'value_raw' => array( array( 'value' => $upload_url ) ),
				),
			)
		);

		$this->assertSame( array( $upload, $signature ), $this->field->attach_entry_files( $entry_id ) );
	}

	/**
	 * Build a signature field holding the given value.
	 *
	 * @param string $value Stored signature value.
	 * @return array
	 */
	protected function signature_field( $value ) {
		return array(
			'type'  => 'signature',
			'value' => $value,
		);
	}

	/**
	 * Upload URLs typed into other fields, or under a signature-like meta key, are not attached.
	 */
	public function test_attach_entry_files_ignores_urls_in_other_fields() {
		$other_entry = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/987655/other.pdf' );
		$other_url   = wp_get_upload_dir()['baseurl'] . '/everest_forms_uploads/987655/other.pdf';
		$signature   = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/987654/signature/signature_3.png' );
		$entry_id    = $this->create_entry(
			987654,
			array(
				'text_1'      => array(
					'type'  => 'text',
					'value' => "hello\n" . $other_url,
				),
				'textarea_1'  => array(
					'type'  => 'textarea',
					'value' => $other_url,
				),
				'signature_1' => array(
					'type'  => 'text',
					'value' => $signature,
				),
			)
		);

		$this->assertFileExists( $other_entry );
		$this->assertSame( array(), $this->field->attach_entry_files( $entry_id ) );
	}

	/**
	 * Files uploaded through a File Upload field inside a repeater row are attached.
	 */
	public function test_attach_entry_files_attaches_repeater_uploads() {
		$upload     = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/987654/repeater.png' );
		$upload_url = wp_get_upload_dir()['baseurl'] . '/everest_forms_uploads/987654/repeater.png';
		$entry_id   = $this->create_entry(
			987654,
			array(
				'repeater_1' => array(
					'type'      => 'repeater-fields',
					'value'     => "Upload\n" . $upload_url,
					'value_raw' => array(
						array(
							'upload' => array(
								'type'      => 'file-upload',
								'value_raw' => array( array( 'value' => $upload_url ) ),
							),
						),
					),
				),
			)
		);

		$this->assertSame( array( $upload ), $this->field->attach_entry_files( $entry_id ) );
	}

	/**
	 * Submission fields keyed by field ID only attach uploaded files.
	 */
	public function test_attach_entry_files_upload_ignores_signature_values() {
		$upload = $this->make_file( $this->uploads_dir . '/everest_forms_uploads/987654/upload.png' );

		$attachments = $this->field->attach_entry_files_upload(
			array(
				'sig'    => array(
					'type'     => 'signature',
					'meta_key' => 'signature_1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'value'    => $this->outside_file,
				),
				'upload' => array(
					'type'      => 'file-upload',
					'value_raw' => array( array( 'value' => wp_get_upload_dir()['baseurl'] . '/everest_forms_uploads/987654/upload.png' ) ),
				),
			)
		);

		$this->assertSame( array( $upload ), $attachments );
	}

	/**
	 * Run the post-email cleanup for attachments created during the request.
	 *
	 * @param array  $attachment_ids     Attachment IDs created in the request.
	 * @param string $disabled_entries   The form's disabled_entries setting.
	 */
	protected function run_email_cleanup( $attachment_ids, $disabled_entries ) {
		$property = new ReflectionProperty( 'EVF_Field_File_Upload', 'request_attachments' );
		$property->setAccessible( true );
		$property->setValue( $this->field, $attachment_ids );

		$this->field->remove_csv_file_after_email_send( array(), array(), array( 'settings' => array( 'disabled_entries' => $disabled_entries ) ), 'entry-email', 'connection_1', 0 );

		if ( has_action( 'shutdown', array( $this->field, 'delete_request_attachments' ) ) ) {
			remove_action( 'shutdown', array( $this->field, 'delete_request_attachments' ) );
			$this->field->delete_request_attachments();
		}
	}

	/**
	 * Create a Media Library attachment backed by a real file.
	 *
	 * @param string $name File name.
	 * @return int Attachment ID.
	 */
	protected function create_media_attachment( $name ) {
		$file          = $this->make_file( $this->uploads_dir . '/evf-media-test/' . $name );
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'application/pdf',
				'post_title'     => $name,
				'post_status'    => 'inherit',
			),
			$file
		);

		return (int) $attachment_id;
	}

	/**
	 * With entry storage disabled, Media Library uploads made in the request are removed after the email.
	 */
	public function test_request_media_attachment_is_removed_when_entries_are_disabled() {
		$attachment_id = $this->create_media_attachment( 'evf-media-disabled.pdf' );
		$file          = get_attached_file( $attachment_id );

		$this->run_email_cleanup( array( $attachment_id ), '1' );

		$this->assertNull( get_post( $attachment_id ) );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * With entry storage disabled, the attachment is deleted at shutdown, not right after the email.
	 */
	public function test_request_media_attachment_deletion_waits_for_shutdown() {
		$attachment_id = $this->create_media_attachment( 'evf-media-deferred.pdf' );

		$property = new ReflectionProperty( 'EVF_Field_File_Upload', 'request_attachments' );
		$property->setAccessible( true );
		$property->setValue( $this->field, array( $attachment_id ) );

		$this->field->remove_csv_file_after_email_send( array(), array(), array( 'settings' => array( 'disabled_entries' => '1' ) ), 'entry-email', 'connection_1', 0 );

		$this->assertNotNull( get_post( $attachment_id ) );
		$this->assertNotFalse( has_action( 'shutdown', array( $this->field, 'delete_request_attachments' ) ) );

		remove_action( 'shutdown', array( $this->field, 'delete_request_attachments' ) );
		$this->field->delete_request_attachments();

		$this->assertNull( get_post( $attachment_id ) );
	}

	/**
	 * With entry storage disabled, an attachment set as a post's featured image is kept.
	 */
	public function test_request_media_attachment_used_as_featured_image_is_kept() {
		$attachment_id = $this->create_media_attachment( 'evf-media-featured.pdf' );
		$file          = get_attached_file( $attachment_id );
		$post_id       = self::factory()->post->create();
		update_post_meta( $post_id, '_thumbnail_id', $attachment_id );

		$this->run_email_cleanup( array( $attachment_id ), '1' );

		$this->assertNotNull( get_post( $attachment_id ) );
		$this->assertFileExists( $file );

		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * With entry storage disabled, an attachment attached to a post is kept.
	 */
	public function test_request_media_attachment_attached_to_post_is_kept() {
		$attachment_id = $this->create_media_attachment( 'evf-media-attached.pdf' );
		$post_id       = self::factory()->post->create();
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_parent' => $post_id,
			)
		);

		$this->run_email_cleanup( array( $attachment_id ), '1' );

		$this->assertNotNull( get_post( $attachment_id ) );

		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * With entry storage on, the email cleanup keeps the request's Media Library uploads.
	 */
	public function test_request_media_attachment_is_kept_when_entries_are_stored() {
		$attachment_id = $this->create_media_attachment( 'evf-media-stored.pdf' );
		$file          = get_attached_file( $attachment_id );

		$this->run_email_cleanup( array( $attachment_id ), '0' );

		$this->assertNotNull( get_post( $attachment_id ) );
		$this->assertFileExists( $file );

		wp_delete_attachment( $attachment_id, true );
	}
}
