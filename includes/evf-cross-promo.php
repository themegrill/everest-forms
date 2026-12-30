<?php
/**
 * Promotes User Registration & Membership through the ThemeGrill SDK.
 *
 * @package EverestForms
 * @since   x.x.x
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the promotion. The SDK decides who sees it.
 *
 * @since x.x.x
 *
 * @param array $promotions Promotions, keyed by ID.
 * @return array
 */
function evf_cross_promotions( $promotions ) {
	$promotions['evf-to-urm'] = array(
		'source'      => array(
			'free' => 'everest-forms',
			'pro'  => 'everest-forms-pro',
		),
		'target'      => array(
			'name' => 'User Registration & Membership',
			'free' => 'user-registration',
			'pro'  => 'user-registration-pro',
			'logo' => plugins_url( 'assets/images/user-registration-logo.svg', EVF_PLUGIN_FILE ),
		),
		'triggers'    => array(
			'ultimate-member',
			'wp-user-avatar',
			'profile-builder',
			'profile-builder-pro',
			'profile-builder-hobbyist',
			'paid-memberships-pro',
			'memberpress',
			'simple-membership',
			'restrict-content',
			'restrict-content-pro',
			'custom-registration-form-builder-with-submission-manager',
		),
		'texts'       => array(
			'new'     => array(
				'title'   => __( 'Need registration forms too?', 'everest-forms' ),
				'message' => __( 'Try User Registration & Membership, from the team behind Everest Forms. Add registration and login forms, user profiles and paid memberships.', 'everest-forms' ),
			),
			'upgrade' => array(
				'title'   => __( 'You already use two of our plugins.', 'everest-forms' ),
				'message' => __( 'User Registration Pro adds recurring subscriptions, trials and a member directory.', 'everest-forms' ),
			),
			'gift'    => array(
				'title'   => __( 'Your Everest Forms license includes a gift: 1 year of User Registration Pro', 'everest-forms' ),
				'message' => __( 'Everest Forms can already create user accounts from a form. User Registration Pro adds member profiles, paid memberships and content restriction. <strong>Free for one year, for one site.</strong>', 'everest-forms' ),
			),
		),
		// Add 'coupon' and 'claim_url' here once they are approved. See the phase 2 guide.
		'pro_url'     => 'https://wpuserregistration.com/pricing/',
		'utm'         => array(
			'campaign' => 'cross-promo-urm',
			'medium'   => defined( 'EFP_PLUGIN_FILE' ) ? 'evf-pro-notice' : 'evf-free-notice',
		),
		'own_screens' => 'evf_is_cross_promo_screen',
		'labels'      => array(
			'install'  => __( 'Install Free Version', 'everest-forms' ),
			'try'      => __( 'Try the Free Version', 'everest-forms' ),
			'activate' => __( 'Activate', 'everest-forms' ),
			'pro'      => __( 'See Pro Plans', 'everest-forms' ),
			'claim'    => __( 'Claim My Free Year', 'everest-forms' ),
			'copy'     => __( 'Copy', 'everest-forms' ),
			'copied'   => __( 'Copied!', 'everest-forms' ),
			'dismiss'  => __( 'Close this notice for good', 'everest-forms' ),
		),
	);

	return $promotions;
}
add_filter( 'themegrill_sdk_cross_promotions', 'evf_cross_promotions' );

/**
 * Check for an Everest Forms screen other than the form builder and the setup wizard.
 *
 * @since x.x.x
 *
 * @return bool
 */
function evf_is_cross_promo_screen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

	if ( 'evf-builder' === $page ) {
		return ! isset( $_GET['form_id'] ) && ! isset( $_GET['create-form'] );
	}
	// phpcs:enable

	return 0 === strpos( $page, 'evf-' ) && 'evf-welcome' !== $page;
}
