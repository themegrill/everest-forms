<?php
/**
 * EverestForms Entry Functions - FIXED for All Forms View
 *
 * @package EverestForms\Functions
 * @since   1.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get entry.
 *
 * @param int|EVF_Entry $id Entry ID or object.
 * @param bool          $with_fields True if empty data should be present.
 * @param array         $args    Additional arguments.
 * @return EVF_Entry|null
 */
function evf_get_entry( $id, $with_fields = false, $args = array() ) {
	global $wpdb;

	if ( ! isset( $args['cap'] ) && ( is_admin() && ! wp_doing_ajax() ) ) {
		$args['cap'] = 'everest_forms_view_entry';
	}

	if ( ! empty( $args['cap'] ) && ! current_user_can( $args['cap'], $id ) ) {
		return null;
	}

	$entry = wp_cache_get( $id, 'evf-entry' );
	if ( false === $entry ) {
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}evf_entries WHERE entry_id = %d LIMIT 1;", $id ) ); // WPCS: cache ok, DB call ok.
		wp_cache_add( $id, $entry, 'evf-entry' );
	}

	if ( is_null( $entry->fields ) && empty( $entry->viewed ) ) {
		$is_viewed = $wpdb->update(
			$wpdb->prefix . 'evf_entries',
			array(
				'viewed' => 1,
				'fields' => '{}',
			),
			array(
				'entry_id' => $entry->entry_id,
			)
		);

		if ( $is_viewed ) {
			$entry->viewed = 1;
		}
	}

	$fields = evf_decode( $entry->fields );

	if ( $with_fields && ! empty( $fields ) ) {
		foreach ( $fields as $field ) {
			if ( isset( $field['meta_key'], $field['value'] ) ) {
				$entry->meta[ $field['meta_key'] ] = maybe_serialize( $field['value'] );
			}
		}
	} elseif ( apply_filters( 'everest_forms_get_entry_metadata', true ) ) {
		$results = wp_cache_get( $id, 'evf-entrymeta' );

		if ( false === $results ) {
			$results = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->prefix}evf_entrymeta WHERE entry_id = %d", $id ), ARRAY_A );
			wp_cache_add( $id, $results, 'evf-entrymeta' );
		}

		if ( $entry && is_object( $entry ) ) {
			if ( ! empty( $results ) && is_array( $results ) ) {
				$entry->meta = wp_list_pluck( $results, 'meta_value', 'meta_key' );
			} else {
				$entry->meta = array();
			}
		} else {
			$logger = evf_get_logger();
			$logger->critical(
				$entry . PHP_EOL,
				array(
					'source' => 'fatal-errors',
				)
			);
		}
	}

	return 0 !== $entry ? $entry : null;
}

/**
 * Get all entries IDs.
 *
 * @param  int $form_id Form ID.
 * @return int[]
 */
function evf_get_entries_ids( $form_id ) {
	global $wpdb;

	$results = wp_cache_get( $form_id, 'evf-entries-ids' );
	if ( false === $results ) {
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT entry_id FROM {$wpdb->prefix}evf_entries WHERE form_id = %d", $form_id ) ); // WPCS: cache ok, DB call ok.
		wp_cache_add( $form_id, $results, 'evf-entries-ids' );
	}

	return array_map( 'intval', wp_list_pluck( $results, 'entry_id' ) );
}

/**
 * Get entry statuses.
 *
 * @param array $form_data Form data.
 *
 * @return array
 */
function evf_get_entry_statuses( $form_data = array() ) {
	return apply_filters(
		'everest_forms_entry_statuses',
		array(
			'publish' => esc_html__( 'Published', 'everest-forms' ),
			'trash'   => esc_html__( 'Trash', 'everest-forms' ),
			'spam'    => esc_html__( 'Spam', 'everest-forms' ),
		),
		$form_data
	);
}


/**
 * Search entries.
 *
 * @param  array $args Search arguments. Optional form_status (form statuses to search, default publish), exclude_status
 *                     (entry statuses to leave out), date_after and date_before (GMT).
 * @return array       Array of entry IDs.
 */
function evf_search_entries( $args ) {
	global $wpdb;

	$args = wp_parse_args(
		$args,
		array(
			'limit'   => 10,
			'form_id' => 0,
			'offset'  => 0,
			'order'   => 'DESC',
			'orderby' => 'entry_id',
		)
	);

	if ( ! isset( $args['cap'] ) ) {
		$args['cap'] = 'everest_forms_view_form_entries';
	}

	if ( ! empty( $args['form_id'] ) ) {
		if ( empty( $args['form_status'] ) && ! array_key_exists( $args['form_id'], evf_get_all_forms() ) ) {
			return array();
		}

		if ( ! empty( $args['cap'] ) && ! current_user_can( $args['cap'], $args['form_id'] ) ) {
			return array();
		}
	}

	$where = array(
		'default' => "{$wpdb->prefix}evf_entries.entry_id = {$wpdb->prefix}evf_entrymeta.entry_id",
	);

	$allowed_form_ids = evf()->form->get(
		'',
		array(
			'fields'      => 'ids',
			'cap'         => $args['cap'],
			'post_status' => empty( $args['form_status'] ) ? 'publish' : $args['form_status'],
		)
	);

	$allowed_forms = implode( ',', array_map( 'intval', (array) $allowed_form_ids ) );

	if ( ! empty( $allowed_forms ) ) {
		$where['arg_form_id'] = "{$wpdb->prefix}evf_entries.form_id IN ( {$allowed_forms} )";
	} else {
		$where = array( 'return_empty' => '1=0' );
	}

	$where     = (array) apply_filters( 'everest_forms_search_entries_where', $where, $args );
	$where_sql = implode( ' AND ', $where );
	$query     = array();
	$query[]   = "SELECT DISTINCT {$wpdb->prefix}evf_entries.entry_id
	            FROM {$wpdb->prefix}evf_entries
	            INNER JOIN {$wpdb->prefix}evf_entrymeta
	            WHERE {$where_sql}";

	if ( ! empty( $args['search'] ) ) {
		$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		$query[] = $wpdb->prepare( 'AND meta_value LIKE %s', $like );

		foreach ( ! empty( $args['form_id'] ) ? array( $args['form_id'] ) : (array) $allowed_form_ids as $search_form_id ) {
			$search_form = evf()->form->get( absint( $search_form_id ), array( 'content_only' => true ) );
			$hidden_keys = array();

			foreach ( isset( $search_form['form_fields'] ) ? (array) $search_form['form_fields'] : array() as $field ) {
				if ( isset( $field['type'], $field['meta-key'] ) && 'password' === $field['type'] ) {
					$hidden_keys[] = $field['meta-key'];
				}
			}

			if ( $hidden_keys ) {
				$placeholders = implode( ',', array_fill( 0, count( $hidden_keys ), '%s' ) );
				$query[]      = $wpdb->prepare( "AND NOT ( form_id = %d AND meta_key IN ( {$placeholders} ) )", array_merge( array( absint( $search_form_id ) ), $hidden_keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}

	if ( ! empty( $args['form_id'] ) ) {
		$query[] = $wpdb->prepare( 'AND form_id = %d', absint( $args['form_id'] ) );
	}

	if ( ! empty( $args['status'] ) ) {
		if ( 'unread' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` != %s AND `viewed` = 0', 'trash' );
		} elseif ( 'starred' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` != %s AND `starred` = 1', 'trash' );
		} elseif ( 'read' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` != %s AND `viewed` = 1', 'trash' );
		} elseif ( 'pending' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` = %s', 'pending' );
		} elseif ( 'approved' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` = %s', 'approved' );
		} elseif ( 'denied' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` = %s', 'denied' );
		} elseif ( 'spam' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` = %s', 'spam' );
		} elseif ( 'unspam' === $args['status'] ) {
			$query[] = $wpdb->prepare( 'AND `status` = %s', 'publish' );
		} else {
			$query[] = $wpdb->prepare( 'AND `status` = %s', $args['status'] );
		}
	}

	if ( empty( $args['status'] ) || 'draft' !== $args['status'] ) {
		$query[] = $wpdb->prepare( 'AND `status` <> %s', 'draft' );
	}

	foreach ( isset( $args['exclude_status'] ) ? (array) $args['exclude_status'] : array() as $excluded ) {
		$query[] = $wpdb->prepare( 'AND `status` <> %s', $excluded );
	}

	if ( ! empty( $args['date_after'] ) ) {
		$query[] = $wpdb->prepare( 'AND `date_created` >= %s', $args['date_after'] );
	}

	if ( ! empty( $args['date_before'] ) ) {
		$query[] = $wpdb->prepare( 'AND `date_created` < %s', $args['date_before'] );
	}

	$valid_fields = array( 'date', 'form_id', 'title', 'status' );
	$orderby      = in_array( $args['orderby'], $valid_fields, true ) ? $args['orderby'] : 'entry_id';
	$order        = 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC';
	$orderby_sql  = sanitize_sql_orderby( "{$orderby} {$order}" );

	$query[] = "ORDER BY {$orderby_sql}";

	if ( -1 < $args['limit'] ) {
		$query[] = $wpdb->prepare( 'LIMIT %d', absint( $args['limit'] ) );
	}

	if ( 0 < $args['offset'] ) {
		$query[] = $wpdb->prepare( 'OFFSET %d', absint( $args['offset'] ) );
	}

	$results = $wpdb->get_results( implode( ' ', $query ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return wp_list_pluck( $results, 'entry_id' );
}


/**
 * Get total entries counts by status.
 *
 * @param  int $form_id Form ID.
 * @return array
 */
function evf_get_count_entries_by_status( $form_id ) {
	$form_data = evf()->form->get( $form_id, array( 'content_only' => true ) );
	$statuses  = array_keys( evf_get_entry_statuses( $form_data ) );
	$counts    = array();

	foreach ( $statuses as $status ) {
		$count = count(
			evf_search_entries(
				array(
					'limit'   => -1,
					'status'  => $status,
					'form_id' => $form_id,
				)
			)
		);

		$counts[ $status ] = $count;
	}

	return $counts;
}

/**
 * Get total next entries counts by last entry.
 *
 * @since 1.5.0
 *
 * @param  int $form_id    Form ID.
 * @param  int $last_entry Last Form ID.
 * @return int[]
 */
function evf_get_count_entries_by_last_entry( $form_id, $last_entry ) {
	global $wpdb;

	$results = wp_cache_get( $form_id, 'evf-last-entries-count' );

	if ( false === $results ) {
		$results = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(entry_id) FROM {$wpdb->prefix}evf_entries WHERE form_id = %d AND entry_id > %d", $form_id, $last_entry ) );
		wp_cache_add( $form_id, $results, 'evf-last-entries-count' );
	}

	return $results;
}

/**
 * Get all the entries by form id between the start and end date.
 *
 * @since 1.7.0
 *
 * @param int    $form_id    Form ID.
 * @param string $start_date Start date.
 * @param string $end_date   End date.
 * @param bool   $hide_trashed   Exclude trashed entries.
 *
 * @return array of entries by form ID.
 */
function evf_get_entries_by_form_id( $form_id, $start_date = '', $end_date = '', $hide_trashed = false ) {
	global $wpdb;

	$query   = array();
	$query[] = $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}evf_entries WHERE form_id=%s", $form_id );

	if ( ! empty( $start_date ) ) {
		$query[] = $wpdb->prepare( 'AND date_created  >= %s', $start_date );
	}

	if ( ! empty( $end_date ) ) {
		$query[] = $wpdb->prepare( 'AND date_created  <= %s', $end_date );
	}

	$query[] = $wpdb->prepare( 'AND status != %s', 'draft' );

	if ( $hide_trashed ) {
		$query[] = $wpdb->prepare( 'AND status != %s', 'trash' );
	}

	$results = wp_cache_get( $form_id, 'evf-search-entries' );

	if ( false === $results ) {
		$results = $wpdb->get_results( implode( ' ', $query ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		wp_cache_add( $form_id, $results, 'evf-search-entries' );
	}

	return $results;
}

/**
 * Permanently delete an entry the way the Entries screen does: its files, booked slot and meta go with it.
 *
 * @since 3.6.8
 *
 * @param int $entry_id Entry ID.
 * @param int $form_id  Form ID. Looked up when not given.
 * @return int|false Number of rows deleted, or false on a database error.
 */
function evf_delete_entry( $entry_id, $form_id = 0 ) {
	global $wpdb;

	$entry_id = absint( $entry_id );

	if ( ! $form_id ) {
		$form_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT form_id FROM {$wpdb->prefix}evf_entries WHERE entry_id = %d", $entry_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	do_action( 'everest_forms_before_delete_entries', $entry_id );

	$delete = $wpdb->delete( $wpdb->prefix . 'evf_entries', array( 'entry_id' => $entry_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( apply_filters( 'everest_forms_delete_entrymeta', true ) ) {
		$wpdb->delete( $wpdb->prefix . 'evf_entrymeta', array( 'entry_id' => $entry_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	wp_cache_delete( $entry_id, 'evf-entry' );
	wp_cache_delete( $entry_id, 'evf-entrymeta' );

	do_action( 'everest_forms_after_delete_entries', $form_id, $entry_id );

	return $delete;
}

/**
 * Move an entry to the trash the way the Entries screen does, keeping its status so a restore brings it back.
 *
 * @since 3.6.8
 *
 * @param int $entry_id Entry ID.
 * @return int|false Number of rows changed, or false on a database error.
 */
function evf_trash_entry( $entry_id ) {
	global $wpdb;

	$entry_id = absint( $entry_id );
	$current  = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}evf_entries WHERE entry_id = %d", $entry_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( null === $current ) {
		return 0;
	}

	if ( 'trash' !== $current ) {
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'evf_entrymeta',
			array(
				'entry_id'   => $entry_id,
				'meta_key'   => '_evf_trash_entry_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => sanitize_text_field( $current ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	$update = $wpdb->update( $wpdb->prefix . 'evf_entries', array( 'status' => 'trash' ), array( 'entry_id' => $entry_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	wp_cache_delete( $entry_id, 'evf-entry' );
	wp_cache_delete( $entry_id, 'evf-entrymeta' );

	if ( false !== $update && $update > 0 ) {
		do_action( 'everest_forms_entry_status_updated', $entry_id, 'trash' );
	}

	return $update;
}

/**
 * Bring an entry back from the trash with the status it had before it was trashed.
 *
 * @since 3.6.8
 *
 * @param int $entry_id Entry ID.
 * @return string|false The restored status, or false when the entry is not in the trash or the update fails.
 */
function evf_restore_entry( $entry_id ) {
	global $wpdb;

	$entry_id = absint( $entry_id );
	$current  = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}evf_entries WHERE entry_id = %d", $entry_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( 'trash' !== $current ) {
		return false;
	}

	$status = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}evf_entrymeta WHERE entry_id = %d AND meta_key = '_evf_trash_entry_status' ORDER BY meta_id DESC LIMIT 1", $entry_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$status = $status && 'trash' !== $status ? sanitize_key( $status ) : 'publish';
	$update = $wpdb->update( $wpdb->prefix . 'evf_entries', array( 'status' => $status ), array( 'entry_id' => $entry_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( ! $update ) {
		return false;
	}

	$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prefix . 'evf_entrymeta',
		array(
			'entry_id' => $entry_id,
			'meta_key' => '_evf_trash_entry_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);

	wp_cache_delete( $entry_id, 'evf-entry' );
	wp_cache_delete( $entry_id, 'evf-entrymeta' );

	do_action( 'everest_forms_entry_status_updated', $entry_id, $status );

	return $status;
}

/**
 * Remove a deleted form's entries and their meta. Runs for every deleted form, wherever it was deleted from.
 *
 * @since 3.6.8
 *
 * @param int          $form_id Form ID.
 * @param WP_Post|null $post    The deleted post, when called from the deleted_post hook.
 */
function evf_delete_form_entries( $form_id, $post = null ) {
	global $wpdb;

	if ( $post instanceof WP_Post && 'everest_form' !== $post->post_type ) {
		return;
	}

	foreach ( evf_get_entries_ids( $form_id ) as $entry_id ) {
		$wpdb->delete( $wpdb->prefix . 'evf_entries', array( 'entry_id' => $entry_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'evf_entrymeta', array( 'entry_id' => $entry_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $entry_id, 'evf-entry' );
		wp_cache_delete( $entry_id, 'evf-entrymeta' );
	}
}

/**
 * Free the date-time slot a deleted entry had booked.
 *
 * @since 3.6.8
 *
 * @param int $form_id  Form ID.
 * @param int $entry_id Entry ID.
 */
function evf_release_booked_slot( $form_id, $entry_id ) {
	$form = $form_id ? get_post( $form_id ) : null;

	if ( ! $form ) {
		return;
	}

	$form_content = json_decode( $form->post_content, true );
	$form_fields  = isset( $form_content['form_fields'] ) && is_array( $form_content['form_fields'] ) ? $form_content['form_fields'] : array();

	foreach ( $form_fields as $field ) {
		if ( isset( $field['type'] ) && 'date-time' === $field['type'] && isset( $field['slot_booking_advanced'] ) && evf_string_to_bool( $field['slot_booking_advanced'] ) ) {
			$booked_slot = evf_maybe_unserialize( get_option( 'evf_booked_slot', '' ) );

			if ( ! empty( $booked_slot ) && array_key_exists( $form_id, $booked_slot ) && array_key_exists( $entry_id, $booked_slot[ $form_id ] ) ) {
				unset( $booked_slot[ $form_id ][ $entry_id ] );
				update_option( 'evf_booked_slot', maybe_serialize( $booked_slot ) );
			}
		}
	}
}
