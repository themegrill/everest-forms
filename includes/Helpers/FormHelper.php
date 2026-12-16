<?php

/**
 * Core function for the plugin.
 *
 * @package EverestForms\Helpers
 * @since 3.2.0
 */

namespace EverestForms\Helpers;

/**
 * FormHelper.
 *
 * @since 3.2.0
 */
class FormHelper
{
	/**
	 * Get all the form category list.
	 *
	 * @since 3.2.0
	 * @param string $key The key.
	 */
	public static function get_all_form_tags($key = 'slug')
	{
		$form_tags = get_terms(
			array(
				'taxonomy'   => \EVF_Post_Types::TAGS_TAXONOMY,
				'hide_empty' => false,
			)
		);

		$form_tags    = is_wp_error($form_tags) ? array() : (array) $form_tags;
		$tags_options = wp_list_pluck($form_tags, 'name', $key);

		return $tags_options;
	}

	/**
	 * Particular form tags.
	 *
	 * @since 3.2.0
	 * @param [type] $form_id The form id.
	 * @param string $key The option key type.
	 */
	public static function get_form_tags($form_id, $key = 'term_id')
	{
		$form_tags = wp_get_post_terms(
			$form_id,
			\EVF_Post_Types::TAGS_TAXONOMY,
			true
		);

		$form_tags    = is_wp_error($form_tags) ? array() : (array) $form_tags;
		$tags_options = wp_list_pluck($form_tags, 'name', $key);

		return $tags_options;
	}

	/**
	 * Get all the form tags based on the forms.
	 *
	 * @param [type] $form_ids The form list.
	 */
	public static function get_selected_forms_tags($form_ids)
	{
		$all_tags = array();
		foreach ($form_ids as $form_id) {

			$tags     = self::get_form_tags($form_id);
			$all_tags = $all_tags + $tags;
		}

		return $all_tags;
	}

	/**
	 * Save CleanTalk settings.
	 *
	 * @since 3.3.0
	 *
	 * @param string $access_key The access key.
	 * @return bool
	 */
	public static function evf_save_clean_talk_settings($access_key)
	{
		$clean_talk_request = array(
			'method_name' => 'notice_paid_till',
			'auth_key'    => sanitize_text_field($access_key),
		);

		$response = wp_remote_post(
			'https://api.cleantalk.org/',
			array(
				'body'    => \http_build_query($clean_talk_request, true),
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
			)
		);
		$response = json_decode(wp_remote_retrieve_body($response));
		if ($response->data->moderate == 1 && $response->data->valid == 1 && $response->data->product_id == 1) {
			update_option('everest_forms_recaptcha_cleantalk_access_key', sanitize_text_field($access_key));
			return true;
		} else {
			return false;
		}
	}

	/**
	 * Check the file type.
	 *
	 * @param [type] $ext The extension.
	 */
	public static function evf_file_upload_check_file_types($ext)
	{
		$supportedFileTypes = array(
			'pdf',
			'doc',
			'xls',
			'ppt',
			'mp3',
			'mp4',
			'zip',
		);
		$newMsFileTypes     = array('docx', 'xlsx', 'pptx');
		$imageFileTypes     = array('jpg', 'jpeg', 'png', 'gif');

		$fileIcon = null;

		if (in_array($ext, $supportedFileTypes)) {
			$fileIcon = $ext;
		} elseif (in_array($ext, $newMsFileTypes)) {
			$fileIcon = substr($ext, 0, -1);
		} elseif (! in_array($ext, $imageFileTypes)) {
			$fileIcon = 'default';
		}

		return $fileIcon;
	}

	/**
	 * Remove the file.
	 *
	 * @param [type] $file_url The file url.
	 */
	public static function remove_file($file_url)
	{
		$path_from_url = is_string( $file_url ) ? wp_normalize_path( (string) wp_parse_url( $file_url, PHP_URL_PATH ) ) : '';
		$offset        = strpos( $path_from_url, '/everest_forms_uploads/' );

		if ( false === $offset || false !== strpos( $path_from_url, "\0" ) || in_array( '..', explode( '/', $path_from_url ), true ) ) {
			return;
		}

		$uploads  = wp_upload_dir();
		$base_dir = realpath( $uploads['basedir'] . '/everest_forms_uploads' );

		if ( ! $base_dir ) {
			return;
		}

		$relative_path = substr( $path_from_url, $offset + strlen( '/everest_forms_uploads/' ) );
		$resolved_path = realpath( $base_dir . '/' . $relative_path );

		if ( ! $resolved_path || ! is_file( $resolved_path ) ) {
			return;
		}

		$resolved_path = wp_normalize_path( $resolved_path );

		if ( 0 !== strpos( $resolved_path, trailingslashit( wp_normalize_path( $base_dir ) ) ) || in_array( strtolower( wp_basename( $resolved_path ) ), array( 'index.html', 'index.php', '.htaccess', '.htpasswd' ), true ) ) {
			return;
		}

		if ( ! current_user_can( 'everest_forms_edit_entries' ) && self::is_file_in_submitted_entry( $relative_path ) ) {
			return;
		}

		wp_delete_file( $resolved_path );
	}

	/**
	 * Check whether a submitted (non-draft) entry still uses a file in everest_forms_uploads.
	 *
	 * @since 3.6.7
	 * @param string $relative_path File path relative to everest_forms_uploads.
	 */
	private static function is_file_in_submitted_entry( $relative_path ) {
		global $wpdb;

		$form_id = absint( strtok( $relative_path, '-/' ) );

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must reflect the entries as they are right now.
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->prefix}evf_entrymeta AS m INNER JOIN {$wpdb->prefix}evf_entries AS e ON e.entry_id = m.entry_id WHERE e.status <> 'draft' AND ( 0 = %d OR e.form_id = %d ) AND m.meta_value LIKE %s LIMIT 1",
				$form_id,
				$form_id,
				'%' . $wpdb->esc_like( 'everest_forms_uploads/' . $relative_path ) . '%'
			)
		);
	}

	/**
	 * Check whether another entry of the form uses a file.
	 *
	 * @since 3.7.1
	 * @param string $file      File URL, or the end of its path starting with a slash.
	 * @param int    $entry_id  Entry to leave out.
	 * @param int    $form_id   Form of the entry.
	 * @param array  $meta_keys Meta keys that hold files.
	 * @param bool   $drafts    Whether to look in draft entries only.
	 */
	public static function is_file_in_other_entry( $file, $entry_id, $form_id, $meta_keys, $drafts = false ) {
		global $wpdb;

		if ( empty( $meta_keys ) ) {
			return false;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$file         = $wpdb->esc_like( $file );

		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				"SELECT 1 FROM {$wpdb->prefix}evf_entrymeta AS m INNER JOIN {$wpdb->prefix}evf_entries AS e ON e.entry_id = m.entry_id WHERE e.form_id = %d AND ( %d = 0 OR e.status = 'draft' ) AND m.entry_id <> %d AND m.meta_key IN ( $placeholders ) AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s ) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $form_id, (int) $drafts, $entry_id ), $meta_keys, array( '%' . $file, '%' . $file . "\n%" ) )
			)
		);
	}

	/**
	 * Get the key that ties an existing file to the form field it was displayed in.
	 *
	 * @since 3.6.7
	 * @param int    $form_id  Form ID.
	 * @param string $field_id Field ID.
	 * @param string $file_url File URL.
	 */
	public static function get_file_key( $form_id, $field_id, $file_url ) {
		return wp_hash( absint( $form_id ) . '|' . $field_id . '|' . $file_url );
	}

	/**
	 * Check that submitted existing-file data carries a valid key for the form field.
	 *
	 * @since 3.6.7
	 * @param int    $form_id  Form ID.
	 * @param string $field_id Field ID.
	 * @param mixed  $file     Decoded file data.
	 */
	public static function is_valid_file_key( $form_id, $field_id, $file ) {
		return is_array( $file ) && ! empty( $file['value'] ) && ! empty( $file['key'] ) && is_string( $file['value'] ) && is_string( $file['key'] )
			&& hash_equals( self::get_file_key( $form_id, $field_id, $file['value'] ), $file['key'] );
	}
}
