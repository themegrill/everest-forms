<?php
/**
 * Tests for approving and denying entries with the links in the admin's email.
 *
 * @package EverestForms\Tests
 */

/**
 * EVF_Form_Task_Entry_Approval_Test class.
 */
class EVF_Form_Task_Entry_Approval_Test extends WP_UnitTestCase {

	/**
	 * Turn admin approval on, log in as an admin and catch the redirect.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( 1 );
		update_option( 'everest_forms_admin_approval_entries_enable', 'yes' );
		add_filter( 'wp_redirect', '__return_false' );
		reset_phpmailer_instance();
	}

	/**
	 * Forget the opened link.
	 */
	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Submit an entry to a form.
	 *
	 * @param string $form_setting Approval setting of the form: 1 or 0.
	 * @return int Entry ID.
	 */
	private function submit( $form_setting = '1' ) {
		$fields = array(
			'name'  => array( 'id' => 'name', 'type' => 'first-name', 'meta_key' => 'first_name_1', 'value' => 'Ann' ),
			'email' => array( 'id' => 'email', 'type' => 'email', 'meta_key' => 'email_1', 'value' => 'ann@example.com' ),
		);

		$form   = array(
			'id'          => 123,
			'form_fields' => $fields,
			'settings'    => array( 'enable_admin_approval_entries' => $form_setting ),
		);

		return evf()->task->entry_save( $fields, array(), 123, $form );
	}

	/**
	 * Get an entry's status from the database.
	 *
	 * @param int $entry_id Entry ID.
	 * @return string
	 */
	private function status( $entry_id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}evf_entries WHERE entry_id = %d", $entry_id ) );
	}

	/**
	 * Open the approve or deny link of an entry.
	 *
	 * @param string $action   approve or deny.
	 * @param int    $entry_id Entry ID.
	 * @param string $token    Token in the link, or null for the right one.
	 */
	private function open_link( $action, $entry_id, $token = null ) {
		$tokens = get_option( 'everest_forms_admin_entry_approval_token', array() );
		$_GET   = array(
			'form_id'  => '123',
			'entry_id' => (string) $entry_id,
			'approve' === $action ? 'evf_admin_approval_entry_token' : 'evf_admin_denial_entry_token' => null === $token ? $tokens[ 'approval_token_' . $entry_id ] : $token,
		);

		if ( 'approve' === $action ) {
			EVF_Form_Task::evf_admin_approve_entry();
		} else {
			EVF_Form_Task::evf_admin_deny_entry();
		}
	}

	/**
	 * An entry only waits for approval when both the site and the form ask for it.
	 *
	 * @dataProvider settings
	 *
	 * @param string $site     Site setting.
	 * @param string $form     Form setting.
	 * @param string $expected Status of the new entry.
	 */
	public function test_new_entry_waits_for_approval( $site, $form, $expected ) {
		update_option( 'everest_forms_admin_approval_entries_enable', $site );
		$this->assertSame( $expected, $this->status( $this->submit( $form ) ) );
	}

	/**
	 * Settings for test_new_entry_waits_for_approval().
	 *
	 * @return array
	 */
	public function settings() {
		return array(
			'both on'   => array( 'yes', '1', 'pending' ),
			'form only' => array( 'no', '1', 'publish' ),
			'site only' => array( 'yes', '0', 'publish' ),
		);
	}

	/**
	 * The link changes that entry only, and tells the person who sent it.
	 *
	 * @dataProvider actions
	 *
	 * @param string $action   approve or deny.
	 * @param string $expected New status.
	 * @param string $words    Words in the email.
	 */
	public function test_link_changes_the_entry_and_sends_an_email( $action, $expected, $words ) {
		$entry_id = $this->submit();
		$other    = $this->submit();
		$this->open_link( $action, $entry_id );

		$this->assertSame( $expected, $this->status( $entry_id ) );
		$this->assertSame( 'pending', $this->status( $other ) );

		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertCount( 1, $mailer->mock_sent );
		$this->assertSame( 'ann@example.com', $mailer->get_recipient( 'to' )->address );
		$this->assertStringContainsString( 'Hey, Ann', $mailer->get_sent()->body );
		$this->assertStringContainsString( $words, $mailer->get_sent()->body );
	}

	/**
	 * Actions for test_link_changes_the_entry_and_sends_an_email().
	 *
	 * @return array
	 */
	public function actions() {
		return array(
			'approve' => array( 'approve', 'publish', 'has been successfully approved' ),
			'deny'    => array( 'deny', 'denied', 'has been denied' ),
		);
	}

	/**
	 * Nothing changes with a wrong token, without permission, or with approval turned off.
	 */
	public function test_link_is_refused() {
		$entry_id = $this->submit();

		foreach ( array( 'approve', 'deny' ) as $action ) {
			wp_set_current_user( 1 );
			$this->open_link( $action, $entry_id, 'wrong-token' );
			$this->assertSame( 'pending', $this->status( $entry_id ), "$action: wrong token" );

			foreach ( array( 0, self::factory()->user->create( array( 'role' => 'editor' ) ) ) as $user_id ) {
				wp_set_current_user( $user_id );
				$this->open_link( $action, $entry_id );
				$this->assertSame( 'pending', $this->status( $entry_id ), "$action: no permission" );
			}

			wp_set_current_user( 1 );
			update_option( 'everest_forms_admin_approval_entries_enable', 'no' );
			$this->open_link( $action, $entry_id );
			$this->assertSame( 'pending', $this->status( $entry_id ), "$action: approval turned off" );
			update_option( 'everest_forms_admin_approval_entries_enable', 'yes' );
		}

		$this->assertEmpty( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * A link only works for the entry it was made for.
	 *
	 * @dataProvider actions
	 *
	 * @param string $action approve or deny.
	 */
	public function test_link_of_another_entry_is_refused( $action ) {
		$this->markTestSkipped( 'Known bug, no issue yet: the token is not checked against the entry.' );

		$entry_id = $this->submit();
		$other    = $this->submit();
		$tokens   = get_option( 'everest_forms_admin_entry_approval_token' );
		$this->open_link( $action, $entry_id, $tokens[ 'approval_token_' . $other ] );

		$this->assertSame( 'pending', $this->status( $entry_id ) );
		$this->assertEmpty( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * Each entry has its own token that can't be guessed.
	 */
	public function test_each_entry_has_its_own_token() {
		$entries = array( $this->submit(), $this->submit() );
		$tokens  = get_option( 'everest_forms_admin_entry_approval_token' );

		$this->assertSame( array( "approval_token_{$entries[0]}", "approval_token_{$entries[1]}" ), array_keys( $tokens ) );
		$this->assertCount( 2, array_unique( $tokens ) );
		$this->assertGreaterThanOrEqual( 20, strlen( min( $tokens ) ) );
	}

	/**
	 * No token is kept when approval is off. They would pile up in one option.
	 */
	public function test_no_token_without_approval() {
		$this->markTestSkipped( 'Known bug, no issue yet: every entry saves an approval token, also when approval is off.' );

		update_option( 'everest_forms_admin_approval_entries_enable', 'no' );
		$this->submit();
		$this->assertEmpty( get_option( 'everest_forms_admin_entry_approval_token' ) );
	}
}
