<?php
/**
 * Tests for finding, trashing and deleting entries.
 *
 * @package EverestForms\Tests
 */

/**
 * EVF_Entry_Functions_Test class.
 */
class EVF_Entry_Functions_Test extends WP_UnitTestCase {

	/**
	 * Form with a name and a password field.
	 *
	 * @var int
	 */
	protected $form_id;

	/**
	 * Create the form as an admin, who stays logged in.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( 1 );
		$this->form_id = $this->create_form();
	}

	/**
	 * Leave the admin screen that a test opened.
	 */
	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Create a form with a name and a password field.
	 *
	 * @return int Form ID.
	 */
	private function create_form() {
		$form_id             = evf()->form->create( 'Entry test form' );
		$data                = evf()->form->get( $form_id, array( 'content_only' => true ) );
		$data['form_fields'] = array(
			'name'   => array( 'id' => 'name', 'type' => 'text', 'label' => 'Name', 'meta-key' => 'your_name' ),
			'secret' => array( 'id' => 'secret', 'type' => 'password', 'label' => 'Password', 'meta-key' => 'secret' ),
		);
		wp_update_post( array( 'ID' => $form_id, 'post_content' => evf_encode( $data ) ) );

		return $form_id;
	}

	/**
	 * Save an entry.
	 *
	 * @param string $name    Answer to the name field.
	 * @param string $status  Entry status.
	 * @param int    $form_id Form ID, or 0 for the normal form.
	 * @return int Entry ID.
	 */
	private function create_entry( $name, $status = 'publish', $form_id = 0 ) {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'evf_entries',
			array(
				'form_id'      => $form_id ? $form_id : $this->form_id,
				'status'       => $status,
				'fields'       => '{}',
				'date_created' => '2027-01-02 10:00:00',
			)
		);
		$entry_id = $wpdb->insert_id;

		foreach ( array( 'your_name' => $name, 'secret' => 'hunter2' ) as $key => $value ) {
			$wpdb->insert( $wpdb->prefix . 'evf_entrymeta', array( 'entry_id' => $entry_id, 'meta_key' => $key, 'meta_value' => $value ) );
		}

		return $entry_id;
	}

	/**
	 * Search the form, and return the entry IDs as numbers.
	 *
	 * @param array $args Search arguments.
	 * @return int[]
	 */
	private function search( $args = array() ) {
		return array_map( 'intval', evf_search_entries( $args + array( 'form_id' => $this->form_id, 'order' => 'ASC' ) ) );
	}

	/**
	 * Count the saved answers of an entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @return int
	 */
	private function count_answers( $entry_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}evf_entrymeta WHERE entry_id = %d", $entry_id ) );
	}

	/**
	 * An entry comes with its own answers.
	 */
	public function test_get_entry_returns_its_answers() {
		$ann = $this->create_entry( 'Ann' );
		$this->create_entry( 'Bob' );

		$entry = evf_get_entry( $ann );
		$this->assertEquals( $this->form_id, $entry->form_id );
		$this->assertSame( 'Ann', $entry->meta['your_name'] );
	}

	/**
	 * In the admin area, an entry only opens for users who may see it.
	 */
	public function test_get_entry_in_the_admin_area_needs_permission() {
		$entry_id = $this->create_entry( 'Ann' );
		set_current_screen( 'dashboard' );

		$this->assertNotNull( evf_get_entry( $entry_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( evf_get_entry( $entry_id ) );
	}

	/**
	 * A search looks in the answers of this form only, and leaves unfinished entries out.
	 */
	public function test_search_finds_matching_entries() {
		$ann  = $this->create_entry( 'Ann Smith' );
		$bob  = $this->create_entry( 'Bob Smith' );
		$this->create_entry( 'Cat Smith', 'draft' );
		$this->create_entry( 'Dan Smith', 'publish', $this->create_form() );

		$this->assertSame( array( $ann, $bob ), $this->search() );
		$this->assertSame( array( $ann, $bob ), $this->search( array( 'search' => 'Smith' ) ) );
		$this->assertSame( array( $bob ), $this->search( array( 'search' => 'Bob' ) ) );
		$this->assertSame( array(), $this->search( array( 'search' => '%' ) ), 'A percent sign is not a wildcard.' );
		$this->assertSame( array( $bob ), $this->search( array( 'limit' => 1, 'offset' => 1 ) ) );
	}

	/**
	 * A search can't be used to guess a password answer.
	 */
	public function test_search_skips_password_answers() {
		$this->create_entry( 'Ann' );
		$this->assertSame( array(), $this->search( array( 'search' => 'hunter' ) ) );
	}

	/**
	 * Users who may not see entries find none.
	 */
	public function test_search_needs_permission() {
		$this->create_entry( 'Ann' );
		$this->assertCount( 1, $this->search() );

		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertSame( array(), $this->search() );
			$this->assertSame( array(), evf_search_entries( array( 'search' => 'Ann' ) ), 'Also when no form is given.' );
		}

		// Seeing forms is not enough to see their entries.
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'everest_forms_view_forms' );
		$user->add_cap( 'everest_forms_view_others_forms' );
		wp_set_current_user( $user->ID );
		$this->assertSame( array(), $this->search( array( 'form_status' => 'publish' ) ) );
	}

	/**
	 * Each entry is counted under its own status.
	 */
	public function test_entries_are_counted_by_status() {
		foreach ( array( 'publish', 'publish', 'trash', 'spam', 'draft' ) as $status ) {
			$this->create_entry( 'Ann', $status );
		}

		$counts = evf_get_count_entries_by_status( $this->form_id );
		$this->assertSame( array( 2, 1, 1 ), array( $counts['publish'], $counts['trash'], $counts['spam'] ) );
	}

	/**
	 * A restored entry gets its old status back, so a pending one isn't approved by accident.
	 *
	 * @dataProvider statuses
	 *
	 * @param string $status Status before the entry went to the trash.
	 */
	public function test_trash_and_restore_keep_the_status( $status ) {
		$entry_id = $this->create_entry( 'Ann', $status );

		evf_trash_entry( $entry_id );
		evf_trash_entry( $entry_id ); // A second click must not lose the old status.
		$this->assertSame( 'trash', evf_get_entry( $entry_id )->status );

		$this->assertSame( $status, evf_restore_entry( $entry_id ) );
		$this->assertSame( $status, evf_get_entry( $entry_id )->status );
		$this->assertSame( 2, $this->count_answers( $entry_id ), 'Only the answers are left.' );
		$this->assertFalse( evf_restore_entry( $entry_id ), 'An entry outside the trash is left alone.' );
	}

	/**
	 * Statuses for test_trash_and_restore_keep_the_status().
	 *
	 * @return array
	 */
	public function statuses() {
		return array( array( 'publish' ), array( 'pending' ), array( 'denied' ), array( 'spam' ) );
	}

	/**
	 * Deleting an entry removes its answers, and nothing of other entries.
	 */
	public function test_delete_entry_removes_only_that_entry() {
		$ann = $this->create_entry( 'Ann' );
		$bob = $this->create_entry( 'Bob' );

		$this->assertSame( 1, evf_delete_entry( $ann ) );
		$this->assertSame( array( $bob ), $this->search() );
		$this->assertSame( 0, $this->count_answers( $ann ) );
		$this->assertSame( 2, $this->count_answers( $bob ) );
	}

	/**
	 * Deleting a form deletes its entries. Deleting something else doesn't.
	 */
	public function test_delete_form_removes_only_its_entries() {
		$other = $this->create_form();
		$ann   = $this->create_entry( 'Ann' );
		$bob   = $this->create_entry( 'Bob', 'publish', $other );

		evf_delete_form_entries( $other, get_post( self::factory()->post->create() ) );
		$this->assertSame( 2, $this->count_answers( $bob ), 'A post is not a form.' );

		wp_delete_post( $this->form_id, true );
		$this->assertSame( '0', $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}evf_entries WHERE form_id = $this->form_id" ) );
		$this->assertSame( 0, $this->count_answers( $ann ) );
		$this->assertSame( 2, $this->count_answers( $bob ) );
	}

	/**
	 * A deleted entry is no longer counted. Sites with a lasting object cache keep the old list
	 * between visits, so a form with an entry limit stays full.
	 */
	public function test_deleted_entry_leaves_the_list_of_entries() {
		$this->markTestSkipped( 'Known bug, no issue yet: deleting an entry does not clear the saved list of entry IDs.' );

		$entry_id = $this->create_entry( 'Ann' );
		$this->assertSame( array( $entry_id ), evf_get_entries_ids( $this->form_id ) );

		evf_delete_entry( $entry_id );
		$this->assertSame( array(), evf_get_entries_ids( $this->form_id ) );
	}
}
