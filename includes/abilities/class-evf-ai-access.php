<?php
/**
 * AI Integration settings: what AI apps can use.
 *
 * @package EverestForms\Abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides which abilities AI apps can use and holds the AI Integration settings.
 */
class EVF_AI_Access {

	/**
	 * Settings section under Advanced.
	 */
	const SECTION = 'ai_integration';

	/**
	 * Option holding the master switch.
	 */
	const ENABLED_OPTION = 'everest_forms_enable_ai_abilities';

	/**
	 * Option holding the ability areas AI apps can use.
	 */
	const AREAS_OPTION = 'everest_forms_ai_ability_areas';

	/**
	 * Option holding whether AI apps can also make changes.
	 */
	const CHANGES_OPTION = 'everest_forms_ai_allow_changes';

	/**
	 * Area and kind of each ability, keyed by ability name. A `read` ability only looks; `write` changes or deletes.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function abilities() {
		return array(
			'list-forms'           => array( 'forms', 'read' ),
			'get-form'             => array( 'forms', 'read' ),
			'create-form'          => array( 'forms', 'write' ),
			'duplicate-form'       => array( 'forms', 'write' ),
			'update-form'          => array( 'forms', 'write' ),
			'update-form-status'   => array( 'forms', 'write' ),
			'delete-form'          => array( 'forms', 'write' ),
			'list-entries'         => array( 'entries', 'read' ),
			'get-entry'            => array( 'entries', 'read' ),
			'count-entries'        => array( 'entries', 'read' ),
			'create-entry'         => array( 'entries', 'write' ),
			'update-entry-fields'  => array( 'entries', 'write' ),
			'update-entry-status'  => array( 'entries', 'write' ),
			'set-entry-starred'    => array( 'entries', 'write' ),
			'set-entry-viewed'     => array( 'entries', 'write' ),
			'delete-entry'         => array( 'entries', 'write' ),
			'bulk-delete-entries'  => array( 'entries', 'write' ),
			'list-field-types'     => array( 'fields', 'read' ),
			'describe-field-type'  => array( 'fields', 'read' ),
			'list-addons'          => array( 'fields', 'read' ),
			'activate-addon'       => array( 'fields', 'write' ),
			'analytics-summary'    => array( 'analytics', 'read' ),
			'get-payment-settings' => array( 'payments', 'read' ),
		);
	}

	/**
	 * Hook the sanitizer and the assets.
	 */
	public static function init() {
		add_filter( 'everest_forms_admin_settings_sanitize_option_' . self::AREAS_OPTION, array( __CLASS__, 'sanitize_areas' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether AI abilities are switched on. Sites updated from a version without the switch keep them on.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	public static function is_on() {
		return 'yes' === get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * Whether AI apps can make changes. Sites updated from a version without the switch keep them allowed.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	public static function can_change() {
		return 'yes' === get_option( self::CHANGES_OPTION, 'yes' );
	}

	/**
	 * Labels of the ability areas, in display order.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function areas() {
		return array(
			'forms'     => __( 'Forms', 'everest-forms' ),
			'entries'   => __( 'Entries', 'everest-forms' ),
			'fields'    => __( 'Field types and add-ons', 'everest-forms' ),
			'analytics' => __( 'Analytics', 'everest-forms' ),
			'payments'  => __( 'Payment settings (read only)', 'everest-forms' ),
		);
	}

	/**
	 * Areas used until the list is saved. Payment settings wait until the site owner chooses them.
	 *
	 * @since 3.6.8
	 *
	 * @return string[]
	 */
	public static function default_areas() {
		return array_values( array_diff( array_keys( self::areas() ), array( 'payments' ) ) );
	}

	/**
	 * Areas AI apps can use.
	 *
	 * @since 3.6.8
	 *
	 * @return string[]
	 */
	public static function enabled_areas() {
		$saved = get_option( self::AREAS_OPTION, null );

		return is_array( $saved ) ? self::sanitize_areas( $saved ) : self::default_areas();
	}

	/**
	 * Keep the definitions of the chosen areas, or none while AI abilities are off. While changes are off, the
	 * abilities that change things stay listed but refuse to run, so the AI can tell the site owner why.
	 *
	 * @since 3.6.8
	 *
	 * @param array $definitions Ability definitions.
	 * @return array
	 */
	public static function filter_definitions( $definitions ) {
		if ( ! self::is_on() ) {
			return array();
		}

		$areas     = self::enabled_areas();
		$change    = self::can_change();
		$abilities = self::abilities();
		$kept      = array();

		foreach ( $definitions as $definition ) {
			if ( ! isset( $abilities[ $definition['name'] ] ) || ! in_array( $abilities[ $definition['name'] ][0], $areas, true ) ) {
				continue;
			}

			if ( ! $change && 'read' !== $abilities[ $definition['name'] ][1] ) {
				$definition['args']['description']         = __( 'Switched off: the site owner has not allowed changes.', 'everest-forms' ) . ' ' . $definition['args']['description'];
				$definition['args']['permission_callback'] = array( __CLASS__, 'changes_off_error' );
			}

			$kept[] = $definition;
		}

		return $kept;
	}

	/**
	 * Refuse an ability that changes things while changes are off.
	 *
	 * @since 3.6.8
	 *
	 * @return WP_Error
	 */
	public static function changes_off_error() {
		return new WP_Error(
			'evf_ai_changes_off',
			__( 'Changes are switched off, so AI apps can only read on this site. The site owner can turn on Allow changes under Everest Forms, Settings, Advanced, AI Integration.', 'everest-forms' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Settings of the AI Integration section.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function get_settings() {
		return array(
			array(
				'title' => esc_html__( 'AI Integration', 'everest-forms' ),
				'type'  => 'title',
				'desc'  => '',
				'id'    => 'ai_integration_options',
			),
			array(
				'title'    => esc_html__( 'Enable AI Abilities', 'everest-forms' ),
				'desc'     => esc_html__( 'Let AI apps such as Claude, Codex and Cursor connect to this site through MCP. Once on, you choose what they can do.', 'everest-forms' ),
				'id'       => self::ENABLED_OPTION,
				'type'     => 'toggle',
				'default'  => 'yes',
				'desc_tip' => true,
			),
			array(
				'title'    => esc_html__( 'Enabled Abilities', 'everest-forms' ),
				'desc'     => esc_html__( 'The parts of Everest Forms AI apps can work with. They can only read them, unless you allow changes below.', 'everest-forms' ),
				'id'       => self::AREAS_OPTION,
				'type'     => 'multiselect',
				'class'    => 'evf-enhanced-select',
				'css'      => 'min-width: 350px;',
				'default'  => self::default_areas(),
				'options'  => self::areas(),
				'desc_tip' => true,
			),
			array(
				'title'    => esc_html__( 'Allow changes', 'everest-forms' ),
				'desc'     => esc_html__( 'Let AI apps also create, change and delete forms and entries in the chosen areas.', 'everest-forms' ),
				'id'       => self::CHANGES_OPTION,
				'type'     => 'toggle',
				'default'  => 'yes',
				'desc_tip' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ai_integration_options',
			),
			array(
				'id'   => 'evf_ai_connect',
				'type' => 'evf_ai_connect',
			),
		);
	}

	/**
	 * Keep only known area slugs.
	 *
	 * @since 3.6.8
	 *
	 * @param mixed $value Posted list.
	 * @return string[]
	 */
	public static function sanitize_areas( $value ) {
		return array_values( array_intersect( array_keys( self::areas() ), (array) $value ) );
	}

	/**
	 * Load the script and styles on the AI Integration section.
	 *
	 * @since 3.6.8
	 */
	public static function enqueue() {
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which assets to load.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which assets to load.

		if ( 'advanced' !== $tab || self::SECTION !== $section ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style( 'evf-ai-integration', evf()->plugin_url() . '/assets/css/ai-integration.css', array(), EVF_VERSION );
		wp_style_add_data( 'evf-ai-integration', 'rtl', 'replace' );
		wp_enqueue_script( 'evf-ai-integration', evf()->plugin_url() . '/assets/js/admin/ai-integration' . $suffix . '.js', array( 'jquery', 'jquery-confirm', 'everest-forms-admin' ), EVF_VERSION, true );
		wp_localize_script( 'evf-ai-integration', 'evfAiIntegration', EVF_AI_Connect::script_data() );
	}
}
