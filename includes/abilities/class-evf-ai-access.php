<?php
/**
 * AI Abilities settings: what AI apps can use.
 *
 * @package EverestForms\Abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides which abilities AI apps can use and holds the AI Abilities settings.
 */
class EVF_AI_Access {

	/**
	 * Settings tab.
	 */
	const TAB = 'ai_integration';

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
		/**
		 * Filters the area and kind of each ability, so Pro and add-ons can place the abilities they add through
		 * `everest_forms_ability_definitions`. An ability missing here is never offered to AI apps.
		 *
		 * @since 3.6.8
		 *
		 * @param array $abilities Ability name => array( area slug, 'read' or 'write' ).
		 */
		return apply_filters( 'everest_forms_ai_abilities', self::core_abilities() );
	}

	/**
	 * Area and kind of the abilities Everest Forms itself ships.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function core_abilities() {
		return array(
			'list-forms'                => array( 'forms', 'read' ),
			'get-form'                  => array( 'forms', 'read' ),
			'get-form-health'           => array( 'forms', 'read' ),
			'get-form-usage'            => array( 'forms', 'read' ),
			'create-form'               => array( 'forms', 'write' ),
			'duplicate-form'            => array( 'forms', 'write' ),
			'update-form'               => array( 'forms', 'write' ),
			'update-form-status'        => array( 'forms', 'write' ),
			'restore-form'              => array( 'forms', 'write' ),
			'delete-form'               => array( 'forms', 'write' ),
			'list-entries'              => array( 'entries', 'read' ),
			'get-entry'                 => array( 'entries', 'read' ),
			'count-entries'             => array( 'entries', 'read' ),
			'create-entry'              => array( 'entries', 'write' ),
			'update-entry-fields'       => array( 'entries', 'write' ),
			'update-entry-status'       => array( 'entries', 'write' ),
			'bulk-update-entry-status'  => array( 'entries', 'write' ),
			'set-entry-starred'         => array( 'entries', 'write' ),
			'set-entry-viewed'          => array( 'entries', 'write' ),
			'restore-entry'             => array( 'entries', 'write' ),
			'delete-entry'              => array( 'entries', 'write' ),
			'bulk-delete-entries'       => array( 'entries', 'write' ),
			'list-field-types'          => array( 'fields', 'read' ),
			'describe-field-type'       => array( 'fields', 'read' ),
			'list-addons'               => array( 'fields', 'read' ),
			'activate-addon'            => array( 'fields', 'write' ),
			'analytics-summary'         => array( 'analytics', 'read' ),
			'get-submission-trends'     => array( 'analytics', 'read' ),
			'summarize-field-responses' => array( 'analytics', 'read' ),
			'list-notifications'        => array( 'notifications', 'read' ),
			'update-form-notifications' => array( 'notifications', 'write' ),
			'get-style-options'         => array( 'styling', 'read' ),
			'get-form-style'            => array( 'styling', 'read' ),
			'update-form-style'         => array( 'styling', 'write' ),
			'apply-style-template'      => array( 'styling', 'write' ),
			'reset-form-style'          => array( 'styling', 'write' ),
			'restore-form-style'        => array( 'styling', 'write' ),
			'get-payment-settings'      => array( 'payments', 'read' ),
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
	 * Ability areas in display order, each with a label and a plain description.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function areas() {
		/**
		 * Filters the ability areas, so Pro and add-ons can add their own. A new area starts switched off.
		 *
		 * @since 3.6.8
		 *
		 * @param array $areas Area slug => array( 'label' => string, 'description' => string ).
		 */
		return apply_filters( 'everest_forms_ai_ability_areas', self::core_areas() );
	}

	/**
	 * Ability areas Everest Forms itself ships.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function core_areas() {
		return array(
			'forms'         => array(
				'label'       => __( 'Forms', 'everest-forms' ),
				'description' => __( 'Look through your forms, and build, copy, edit, publish or delete them.', 'everest-forms' ),
			),
			'entries'       => array(
				'label'       => __( 'Entries', 'everest-forms' ),
				'description' => __( 'Read and count submissions, and add, edit, sort or delete them.', 'everest-forms' ),
			),
			'fields'        => array(
				'label'       => __( 'Field types and add-ons', 'everest-forms' ),
				'description' => __( 'Learn which fields can go in a form, and switch on installed add-ons that bring more.', 'everest-forms' ),
			),
			'analytics'     => array(
				'label'       => __( 'Analytics', 'everest-forms' ),
				'description' => __( 'See totals, trends, your busiest forms and how people answered, as counts only.', 'everest-forms' ),
			),
			'styling'       => array(
				'label'       => __( 'Form styling', 'everest-forms' ),
				'description' => __( 'See and change a form\'s colours, fonts, spacing and template in the Style Customizer, one form at a time. Never Custom CSS.', 'everest-forms' ),
			),
			'notifications' => array(
				'label'       => __( 'Email notifications', 'everest-forms' ),
				'description' => __( 'See who gets emailed, and turn notifications on or off or change their subject, message and recipients. Off until you turn it on.', 'everest-forms' ),
			),
			'payments'      => array(
				'label'       => __( 'Payment settings (read only)', 'everest-forms' ),
				'description' => __( 'Read the currency and gateway settings, never secret keys. Read only, and off until you turn it on.', 'everest-forms' ),
			),
		);
	}

	/**
	 * Areas used until the list is saved. Email notifications, payment settings and areas added by Pro or add-ons wait until the site owner chooses them.
	 *
	 * @since 3.6.8
	 *
	 * @return string[]
	 */
	public static function default_areas() {
		return array_values( array_diff( array_keys( self::core_areas() ), array( 'notifications', 'payments' ) ) );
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
	 * Keep every placed ability, or none while AI abilities are off. The list stays the same whatever areas are
	 * chosen, because AI apps keep the list from when they connected; each ability checks the settings when it runs.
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

		$abilities = self::abilities();
		$kept      = array();

		foreach ( $definitions as $definition ) {
			if ( ! isset( $abilities[ $definition['name'] ] ) ) {
				continue;
			}

			$name       = $definition['name'];
			$level      = 'read' === $abilities[ $name ][1] ? 'read' : ( false !== strpos( $name, 'delete' ) ? 'delete' : 'write' );
			$permission = isset( $definition['args']['permission_callback'] ) ? $definition['args']['permission_callback'] : null;

			$definition['args']['permission_callback'] = EVF_AI_Activity::wrap_permission(
				$name,
				$level,
				function ( $input = array() ) use ( $name, $permission ) {
					$blocked = EVF_AI_Access::blocked( $name );

					if ( $blocked ) {
						return $blocked;
					}

					return is_callable( $permission ) ? call_user_func( $permission, $input ) : true;
				}
			);

			if ( isset( $definition['args']['execute_callback'] ) ) {
				$definition['args']['execute_callback'] = EVF_AI_Activity::wrap_execute( $name, $level, $definition['args']['execute_callback'] );
			}

			$kept[] = $definition;
		}

		return $kept;
	}

	/**
	 * Why an ability cannot run right now under the AI Abilities settings, or null when it can.
	 *
	 * @since 3.6.8
	 *
	 * @param string $name Ability name.
	 * @return WP_Error|null
	 */
	public static function blocked( $name ) {
		$abilities = self::abilities();

		if ( ! self::is_on() || ! isset( $abilities[ $name ] ) ) {
			return new WP_Error(
				'evf_ai_off',
				__( 'AI abilities are switched off on this site. The site owner can turn them on under Everest Forms, Settings, AI Abilities.', 'everest-forms' ),
				array( 'status' => 403 )
			);
		}

		$area  = $abilities[ $name ][0];
		$areas = self::areas();

		if ( ! in_array( $area, self::enabled_areas(), true ) ) {
			return new WP_Error(
				'evf_ai_area_off',
				sprintf(
					/* translators: %s: name of the ability area, such as Entries. */
					__( '%s is not in the Enabled Abilities list, so AI apps cannot use it on this site. AI abilities are on; only this area is left out. The site owner can add it to the Enabled Abilities list under Everest Forms, Settings, AI Abilities.', 'everest-forms' ),
					isset( $areas[ $area ]['label'] ) ? $areas[ $area ]['label'] : $area
				),
				array( 'status' => 403 )
			);
		}

		if ( 'read' !== $abilities[ $name ][1] && ! self::can_change() ) {
			return self::changes_off_error();
		}

		return null;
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
			__( 'Changes are switched off, so AI apps can only read on this site. The site owner can turn on Allow changes under Everest Forms, Settings, AI Abilities.', 'everest-forms' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Settings of the AI Abilities tab.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function get_settings() {
		return array(
			array(
				'title' => esc_html__( 'AI Abilities', 'everest-forms' ),
				'type'  => 'title',
				'desc'  => '',
				'id'    => 'ai_integration_options',
			),
			array(
				'title'    => esc_html__( 'Enable AI Abilities', 'everest-forms' ),
				'desc'     => esc_html__( 'Let AI apps such as Claude, Codex and Cursor connect to this site through MCP. Once on, you choose what they can do. An app that tried to connect while this was off needs to reconnect.', 'everest-forms' ),
				'id'       => self::ENABLED_OPTION,
				'type'     => 'toggle',
				'default'  => 'yes',
				'desc_tip' => true,
			),
			array(
				'title'    => esc_html__( 'Enabled Abilities', 'everest-forms' ),
				'desc'     => esc_html__( 'The parts of Everest Forms AI apps can work with. They can only read them, unless you allow changes below. Changes here reach apps that are already connected right away.', 'everest-forms' ),
				'id'       => self::AREAS_OPTION,
				'type'     => 'multiselect',
				'class'    => 'evf-enhanced-select',
				'css'      => 'min-width: 350px;',
				'default'  => self::default_areas(),
				'options'  => wp_list_pluck( self::areas(), 'label' ),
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
	 * Every area with the abilities it holds, split into read and change, for the "See what AI can do" list.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function showcase() {
		$labels     = wp_list_pluck( wp_list_pluck( EVF_Abilities::ability_definitions(), 'args', 'name' ), 'label' );
		$core       = self::core_abilities();
		$core_areas = self::core_areas();
		$list       = array();

		foreach ( self::areas() as $slug => $area ) {
			$list[ $slug ] = array(
				'label'       => $area['label'],
				'description' => isset( $area['description'] ) ? $area['description'] : '',
				'pro'         => ! isset( $core_areas[ $slug ] ),
				'read'        => array(),
				'write'       => array(),
			);
		}

		foreach ( self::abilities() as $name => $place ) {
			if ( isset( $labels[ $name ], $list[ $place[0] ] ) ) {
				$list[ $place[0] ][ 'read' === $place[1] ? 'read' : 'write' ][] = array(
					'label'  => $labels[ $name ],
					'pro'    => ! isset( $core[ $name ] ),
					'delete' => false !== strpos( $name, 'delete' ),
				);
			}
		}

		return $list;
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
	 * Load the script and styles on the AI Abilities tab.
	 *
	 * @since 3.6.8
	 */
	public static function enqueue() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which assets to load.

		if ( self::TAB !== $tab ) {
			return;
		}

		$suffix = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		wp_enqueue_style( 'evf-ai-integration', evf()->plugin_url() . '/assets/css/ai-integration.css', array(), EVF_VERSION );
		wp_style_add_data( 'evf-ai-integration', 'rtl', 'replace' );
		wp_enqueue_script( 'evf-ai-integration', evf()->plugin_url() . '/assets/js/admin/ai-integration' . $suffix . '.js', array( 'jquery', 'jquery-confirm', 'everest-forms-admin' ), EVF_VERSION, true );
		wp_localize_script( 'evf-ai-integration', 'evfAiIntegration', EVF_AI_Connect::script_data() );
	}
}
