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
	 * Ability running now, while it lends capabilities.
	 *
	 * @var string
	 */
	private static $running = '';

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
		return apply_filters( 'everest_forms_ai_abilities', self::core_abilities() + ( self::pro() ? wp_list_pluck( self::pro_abilities(), 'place' ) : array() ) );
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
			'list-field-types'          => array( 'forms', 'read' ),
			'describe-field-type'       => array( 'forms', 'read' ),
			'list-addons'               => array( 'addons', 'read' ),
			'activate-addon'            => array( 'addons', 'write' ),
			'list-notifications'        => array( 'notifications', 'read' ),
			'update-form-notifications' => array( 'notifications', 'write' ),
		);
	}

	/**
	 * Whether Everest Forms Pro is active.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	public static function pro() {
		return defined( 'EFP_PLUGIN_FILE' );
	}

	/**
	 * Abilities that need Everest Forms Pro: offered with Pro, shown locked without it. Label is set for the ones
	 * Pro registers itself.
	 *
	 * @since 3.6.8
	 *
	 * @return array Ability name => array( 'place' => array( area, read|write ), 'label' => string ).
	 */
	public static function pro_abilities() {
		$list = array(
			'analytics-summary'         => array( 'analytics', 'read' ),
			'get-submission-trends'     => array( 'analytics', 'read' ),
			'summarize-field-responses' => array( 'analytics', 'read' ),
			'get-form-analytics'        => array( 'analytics', 'read', __( 'Form analytics', 'everest-forms' ) ),
			'get-style-options'         => array( 'styling', 'read' ),
			'get-form-style'            => array( 'styling', 'read' ),
			'update-form-style'         => array( 'styling', 'write' ),
			'apply-style-template'      => array( 'styling', 'write' ),
			'reset-form-style'          => array( 'styling', 'write' ),
			'restore-form-style'        => array( 'styling', 'write' ),
			'get-payment-settings'      => array( 'payments', 'read' ),
			'list-payments'             => array( 'payments', 'read', __( 'List payments', 'everest-forms' ) ),
			'list-integration-logs'     => array( 'integrations', 'read', __( 'List integration logs', 'everest-forms' ) ),
		);

		foreach ( $list as $name => $item ) {
			$list[ $name ] = array(
				'place' => array( $item[0], $item[1] ),
				'label' => isset( $item[2] ) ? $item[2] : '',
			);
		}

		return $list;
	}

	/**
	 * Ability areas that need Everest Forms Pro.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function pro_areas() {
		return array(
			'analytics'    => array(
				'label'       => __( 'Analytics', 'everest-forms' ),
				'description' => __( 'See totals, trends, your busiest forms, views and conversion, and how people answered, as counts only.', 'everest-forms' ),
			),
			'styling'      => array(
				'label'       => __( 'Form styling', 'everest-forms' ),
				'description' => __( 'See and change a form\'s colours, fonts, spacing and template in the Style Customizer, one form at a time. Never Custom CSS.', 'everest-forms' ),
				'read_only'   => __( 'See a form\'s colours, fonts, spacing and template.', 'everest-forms' ),
			),
			'payments'     => array(
				'label'       => __( 'Payments', 'everest-forms' ),
				'description' => __( 'Read payment totals and the list of payments, plus the currency and gateway settings. Never card details, customer details, transaction ids or secret keys.', 'everest-forms' ),
			),
			'integrations' => array(
				'label'       => __( 'Integration logs', 'everest-forms' ),
				'description' => __( 'See whether integrations such as Mailchimp, HubSpot or webhooks are failing on submissions. Never the data that was sent or received.', 'everest-forms' ),
			),
		);
	}

	/**
	 * Hook the sanitizer and the assets.
	 */
	public static function init() {
		add_filter( 'everest_forms_admin_settings_sanitize_option_' . self::AREAS_OPTION, array( __CLASS__, 'save_areas' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'lend_caps' ), 10, 4 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether AI abilities are switched on. They stay off until the site owner turns them on.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	public static function is_on() {
		return 'yes' === get_option( self::ENABLED_OPTION, 'no' );
	}

	/**
	 * Whether AI apps can make changes. They only read until the site owner allows changes.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	public static function can_change() {
		return 'yes' === get_option( self::CHANGES_OPTION, 'no' );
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
		 * @param array $areas Area slug => array( 'label' => string, 'description' => string ), plus optional 'read_only'
		 *                     (the description while changes are off) and 'note' (a safeguard shown while they are on).
		 */
		return apply_filters( 'everest_forms_ai_ability_areas', self::core_areas() + ( self::pro() ? self::pro_areas() : array() ) );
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
				'description' => __( 'Look through your forms, learn which fields a form can have, and build, copy, edit, publish or delete them.', 'everest-forms' ),
				'read_only'   => __( 'Look through your forms, check where they are used, and learn which fields a form can have.', 'everest-forms' ),
				'note'        => __( 'Can delete forms. They go to the trash first, where you can restore them, and their entries stay.', 'everest-forms' ),
			),
			'entries'       => array(
				'label'       => __( 'Entries', 'everest-forms' ),
				'description' => __( 'Read and count submissions, and add, edit, sort or delete them.', 'everest-forms' ),
				'read_only'   => __( 'Read and count submissions.', 'everest-forms' ),
				'note'        => __( 'Can delete entries. They go to the trash first, and are deleted for good only when you ask.', 'everest-forms' ),
			),
			'addons'        => array(
				'label'       => __( 'Add-ons', 'everest-forms' ),
				'description' => __( 'See which Everest Forms add-ons are installed, and switch on the ones a form needs.', 'everest-forms' ),
				'read_only'   => __( 'See which Everest Forms add-ons are installed and which are on.', 'everest-forms' ),
				'note'        => __( 'Can switch on installed Everest Forms add-ons, never other plugins, and asks for your yes first.', 'everest-forms' ),
			),
			'notifications' => array(
				'label'       => __( 'Email notifications', 'everest-forms' ),
				'description' => __( 'See who gets emailed, and turn notifications on or off or change their subject, message and recipients.', 'everest-forms' ),
				'read_only'   => __( 'See who gets emailed when a form is submitted.', 'everest-forms' ),
				'note'        => __( 'Sending submissions to an address outside your site needs your yes first.', 'everest-forms' ),
			),
		);
	}

	/**
	 * Areas used until the list is saved: forms and entries, plus analytics with Pro. Every other area waits until
	 * the site owner chooses it.
	 *
	 * @since 3.6.8
	 *
	 * @return string[]
	 */
	public static function default_areas() {
		return array_values( array_intersect( array( 'forms', 'entries', 'analytics' ), array_keys( self::areas() ) ) );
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
				self::lend(
					$name,
					function ( $input = array() ) use ( $name, $permission ) {
						$blocked = EVF_AI_Access::blocked( $name );

						if ( $blocked ) {
							return $blocked;
						}

						return is_callable( $permission ) ? call_user_func( $permission, $input ) : false;
					}
				)
			);

			if ( isset( $definition['args']['execute_callback'] ) ) {
				$definition['args']['execute_callback'] = EVF_AI_Activity::wrap_execute( $name, $level, self::lend( $name, $definition['args']['execute_callback'] ) );
			}

			$kept[] = $definition;
		}

		return $kept;
	}

	/**
	 * Run a callback of an ability with the capabilities that ability lends the AI user.
	 *
	 * @since 3.6.8
	 *
	 * @param string   $name     Ability name.
	 * @param callable $callback Permission check or what the ability runs.
	 * @return callable
	 */
	private static function lend( $name, $callback ) {
		if ( array() === self::lent( $name ) ) {
			return $callback;
		}

		return function ( $input = null ) use ( $name, $callback ) {
			self::$running = $name;

			try {
				return call_user_func( $callback, $input );
			} finally { // phpcs:ignore PHPCompatibility.Keywords.NewKeywords.t_finallyFound -- The plugin requires PHP 7.2.
				self::$running = '';
			}
		};
	}

	/**
	 * Capabilities the AI user borrows only while an ability runs, as asked for with current_user_can().
	 *
	 * @since 3.6.8
	 *
	 * @param string $name Ability name.
	 * @return string[]
	 */
	private static function lent( $name ) {
		$lent = array(
			'activate-addon'  => array( 'activate_plugins' ),
			'get-form-usage'  => array( 'read_post', 'read_page' ),
			'get-form-health' => array( 'manage_everest_forms' ),
		);

		return isset( $lent[ $name ] ) ? $lent[ $name ] : array();
	}

	/**
	 * Whether a check may be passed by lending: never when WordPress refuses it outright or a multisite network
	 * keeps plugins to itself.
	 *
	 * @since 3.6.8
	 *
	 * @param string[] $caps Capabilities the check needs.
	 * @return bool
	 */
	private static function lendable( $caps ) {
		return ! array_intersect( $caps, array( 'do_not_allow', 'manage_network_plugins' ) );
	}

	/**
	 * Give the AI user its capabilities, plus the ones the running ability lends.
	 *
	 * @since 3.6.8
	 *
	 * @param array   $allcaps Capabilities the user has.
	 * @param array   $caps    Capabilities the check needs.
	 * @param array   $args    The capability asked for, then its arguments.
	 * @param WP_User $user    User being checked.
	 * @return array
	 */
	public static function lend_caps( $allcaps, $caps, $args, $user ) {
		if ( ! in_array( EVF_AI_Connect::ROLE, (array) $user->roles, true ) ) {
			return $allcaps;
		}

		$allcaps = array_merge( EVF_AI_Connect::caps(), $allcaps );

		if (
			'' === self::$running
			|| ! in_array( $args[0], self::lent( self::$running ), true )
			|| ! self::lendable( $caps )
		) {
			return $allcaps;
		}

		return array_merge( $allcaps, array_fill_keys( $caps, true ) );
	}

	/**
	 * Whether the current user may do what a capability allows in an ability: they have it, or they are the AI user
	 * and the ability lends it.
	 *
	 * @since 3.6.8
	 *
	 * @param string $capability Capability.
	 * @param string $name       Ability name.
	 * @return bool
	 */
	public static function may( $capability, $name ) {
		if ( current_user_can( $capability ) ) {
			return true;
		}

		return in_array( $capability, self::lent( $name ), true )
			&& in_array( EVF_AI_Connect::ROLE, (array) wp_get_current_user()->roles, true )
			&& self::lendable( map_meta_cap( $capability, get_current_user_id() ) );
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
				'default'  => 'no',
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
				'options'  => wp_list_pluck( self::areas(), 'label' ) + self::locked_areas(),
				'desc_tip' => true,
			),
			array(
				'title'    => esc_html__( 'Allow changes', 'everest-forms' ),
				'desc'     => esc_html__( 'Let AI apps also make changes in the chosen areas, not only read them. For example, build or delete forms, edit entries, change email notifications or switch on add-ons. Deleted forms and entries go to the trash first.', 'everest-forms' ),
				'id'       => self::CHANGES_OPTION,
				'type'     => 'toggle',
				'default'  => 'no',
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
		$pro        = self::pro_abilities();
		$pro_areas  = self::pro_areas();
		$locked     = ! self::pro();
		$areas      = self::areas() + ( $locked ? $pro_areas : array() );
		$abilities  = self::abilities() + ( $locked ? wp_list_pluck( $pro, 'place' ) : array() );
		$list       = array();

		foreach ( $areas as $slug => $area ) {
			$list[ $slug ] = array(
				'label'       => $area['label'],
				'description' => isset( $area['description'] ) ? $area['description'] : '',
				'read_only'   => isset( $area['read_only'] ) ? $area['read_only'] : '',
				'note'        => isset( $area['note'] ) ? $area['note'] : '',
				'pro'         => ! isset( $core_areas[ $slug ] ),
				'locked'      => $locked && isset( $pro_areas[ $slug ] ),
				'read'        => array(),
				'write'       => array(),
			);
		}

		foreach ( $abilities as $name => $place ) {
			$label = isset( $labels[ $name ] ) ? $labels[ $name ] : ( isset( $pro[ $name ] ) ? $pro[ $name ]['label'] : '' );

			if ( '' !== $label && isset( $list[ $place[0] ] ) ) {
				$list[ $place[0] ][ 'read' === $place[1] ? 'read' : 'write' ][] = array(
					'label'  => $label,
					'pro'    => ! isset( $core[ $name ] ),
					'locked' => $locked && isset( $pro[ $name ] ),
					'delete' => false !== strpos( $name, 'delete' ),
				);
			}
		}

		return $list;
	}

	/**
	 * Pro areas shown locked in the Enabled Abilities list while Pro is not active, as slug => label.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function locked_areas() {
		return self::pro() ? array() : wp_list_pluck( self::pro_areas(), 'label' );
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
	 * Areas to save: the known ones chosen, plus the Pro areas already saved while Pro is not active, so they are
	 * still chosen when Pro is back.
	 *
	 * @since 3.6.8
	 *
	 * @param mixed $value Posted list.
	 * @return string[]
	 */
	public static function save_areas( $value ) {
		$areas = self::sanitize_areas( $value );

		if ( ! self::pro() ) {
			$areas = array_merge( $areas, array_intersect( array_keys( self::pro_areas() ), (array) get_option( self::AREAS_OPTION, array() ) ) );
		}

		return array_values( array_unique( $areas ) );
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
