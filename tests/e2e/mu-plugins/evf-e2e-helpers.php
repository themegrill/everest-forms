<?php
/**
 * Plugin Name: Everest Forms E2E Helpers
 * Description: Test-only helpers. Mounted into the wp-env site by tests/e2e/.wp-env.json; never shipped with the plugin.
 *
 * The functions are called from the tests through `wp eval`, so there is no public endpoint to protect.
 * mu-plugins load before Everest Forms: do not call its functions at file level.
 *
 * @package EverestForms\Tests\E2E
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keep every email in an option instead of sending it. Read it with evf_e2e_mailbox().
 */
add_filter(
	'pre_wp_mail',
	function ( $result, $atts ) {
		$mailbox   = evf_e2e_mailbox();
		$mailbox[] = array(
			'to'      => $atts['to'],
			'subject' => $atts['subject'],
			'message' => $atts['message'],
			'headers' => $atts['headers'],
		);
		update_option( 'evf_e2e_mailbox', $mailbox, false );

		return true;
	},
	10,
	2
);

/**
 * Emails caught since the site was last reset.
 *
 * @return array
 */
function evf_e2e_mailbox() {
	return get_option( 'evf_e2e_mailbox', array() );
}

/**
 * Create a contact form from the plugin's own template file, on a published page.
 *
 * The template file is read directly because the template picker downloads its list from the internet.
 *
 * @param string $title   Form title.
 * @param array  $changes Form data to add or replace, in the shape the builder saves.
 * @return array Form id and page URL.
 * @throws RuntimeException When the form or the page could not be saved.
 */
function evf_e2e_create_contact_form( $title, $changes = array() ) {
	wp_set_current_user( 1 );

	$form_id = evf()->form->create( $title );
	if ( ! $form_id ) {
		throw new RuntimeException( 'Everest Forms did not create the form.' );
	}

	$form_template = array();
	include EVF_ABSPATH . 'includes/templates/contact.php';
	$content                           = array_merge( array( 'id' => $form_id ), $form_template['contact'] );
	$content['settings']['form_title'] = $title;
	$content                           = array_replace_recursive( $content, $changes );

	$saved = wp_update_post(
		array(
			'ID'           => $form_id,
			'post_content' => evf_encode( $content ),
		),
		true
	);
	if ( is_wp_error( $saved ) ) {
		throw new RuntimeException( $saved->get_error_message() );
	}

	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => '[everest_form id="' . $form_id . '"]',
		),
		true
	);
	if ( is_wp_error( $page_id ) ) {
		throw new RuntimeException( $page_id->get_error_message() );
	}

	return array(
		'formId'  => $form_id,
		'pageUrl' => get_permalink( $page_id ),
	);
}
