<?php
/**
 * EverestForms AI Integration Settings
 *
 * @package EverestForms\Admin
 * @version 3.6.8
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'EVF_Settings_AI_Integration', false ) ) {
	return new EVF_Settings_AI_Integration();
}

/**
 * EVF_Settings_AI_Integration.
 */
class EVF_Settings_AI_Integration extends EVF_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = EVF_AI_Access::TAB;
		$this->label = esc_html__( 'AI Integration', 'everest-forms' );

		parent::__construct();
	}

	/**
	 * Get settings array.
	 *
	 * @return array
	 */
	public function get_settings() {
		return apply_filters( 'everest_forms_get_settings_' . $this->id, EVF_AI_Access::get_settings() );
	}
}

return new EVF_Settings_AI_Integration();
