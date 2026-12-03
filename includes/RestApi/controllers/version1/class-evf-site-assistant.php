<?php
/**
 * Site Assistant API Controller.
 *
 * REST API endpoints for managing site assistant setup and configuration.
 *
 * @package EverestForms
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * EVF_Site_Assistant Class.
 */
class EVF_Site_Assistant {

	protected $namespace = 'everest-forms/v1';
	protected $rest_base = 'site-assistant';

	const TEST_EMAIL_SENT         = 'everest_forms_test_email_sent';
	const SPAM_PROTECTION_SKIPPED = 'everest_forms_spam_protection_skipped';
	const CREATE_FORM_SKIPPED     = 'everest_forms_create_form_skipped';
	const SEND_TEST_EMAIL_SKIPPED = 'everest_forms_send_test_email_skipped';
	const AI_INTEGRATION_SKIPPED  = 'everest_forms_ai_integration_skipped';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Ensure the test-email option exists and defaults to false on first run.
		$initial_test_email = get_option( self::TEST_EMAIL_SENT, null );
		if ( null === $initial_test_email ) {
			add_option( self::TEST_EMAIL_SENT, false );
		}

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/skip-setup',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'skip_setup' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
					'args'                => array(
						'step' => array(
							'required'          => false,
							'type'              => 'string',
							'default'           => 'all',
							'description'       => 'Step to skip, e.g. "spam_protection" or "all".',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/enable-ai',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'enable_ai' ),
					'permission_callback' => array( $this, 'check_settings_permissions' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/test-email',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'send_test_email' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
					'args'                => array(
						'email' => array(
							'required'          => true,
							'type'              => 'string',
							'description'       => 'Email address to send test email to.',
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => 'is_email',
						),
					),
				),
			)
		);
	}

	/**
	 * Check if spam protection (reCAPTCHA) is configured.
	 *
	 * Checks all possible reCAPTCHA types to see if any have BOTH keys configured.
	 *
	 * @return bool True if any captcha type has BOTH keys configured, false otherwise.
	 */
	protected function is_spam_protection_configured() {
		$captcha_configs = array(
			array(
				'site_key'   => get_option( 'everest_forms_recaptcha_v2_site_key', '' ),
				'secret_key' => get_option( 'everest_forms_recaptcha_v2_secret_key', '' ),
			),
			array(
				'site_key'   => get_option( 'everest_forms_recaptcha_v2_invisible_site_key', '' ),
				'secret_key' => get_option( 'everest_forms_recaptcha_v2_invisible_secret_key', '' ),
			),
			array(
				'site_key'   => get_option( 'everest_forms_recaptcha_v3_site_key', '' ),
				'secret_key' => get_option( 'everest_forms_recaptcha_v3_secret_key', '' ),
			),
			array(
				'site_key'   => get_option( 'everest_forms_recaptcha_hcaptcha_site_key', '' ),
				'secret_key' => get_option( 'everest_forms_recaptcha_hcaptcha_secret_key', '' ),
			),
			array(
				'site_key'   => get_option( 'everest_forms_recaptcha_turnstile_site_key', '' ),
				'secret_key' => get_option( 'everest_forms_recaptcha_turnstile_secret_key', '' ),
			),
		);

		foreach ( $captcha_configs as $config ) {
			if ( ! empty( $config['site_key'] ) && ! empty( $config['secret_key'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if spam protection step is completed.
	 *
	 * Spam protection is considered completed if:
	 * 1. User manually skipped it, OR
	 * 2. Any reCAPTCHA type is configured (has BOTH keys)
	 *
	 * @return bool True if spam protection is completed, false otherwise.
	 */
	protected function is_spam_protection_completed() {
		$manually_skipped        = (bool) get_option( self::SPAM_PROTECTION_SKIPPED, false );
		$is_configured           = $this->is_spam_protection_configured();
		$is_recaptcha_configured = $this->is_recaptcha_keys_set();

		return $manually_skipped || $is_configured || $is_recaptcha_configured;
	}

	protected function is_recaptcha_keys_set() {
		$site_key   = get_option( 'everest_forms_recaptcha_v2_site_key', '' );
		$secret_key = get_option( 'everest_forms_recaptcha_v2_secret_key', '' );

		return ! empty( $site_key ) && ! empty( $secret_key );
	}

	/**
	 * Check if Smart SMTP plugin is installed (not necessarily active).
	 *
	 * @return bool
	 */
	protected function is_smart_smtp_installed() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return isset( get_plugins()['smart-smtp/smart-smtp.php'] );
	}

	/**
	 * Check if Smart SMTP plugin is active.
	 *
	 * @return bool
	 */
	protected function is_smart_smtp_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'smart-smtp/smart-smtp.php' );
	}

	/**
	 * Check if SMTP transport was used for the last outbound mail from this flow.
	 *
	 * `process_test_email()` records the PHPMailer transport in `everest_forms_runtime_smtp_active`.
	 *
	 * @return bool
	 */
	protected function is_smtp_active() {
		return (bool) get_option( 'everest_forms_runtime_smtp_active', false );
	}

	/**
	 * Check if any forms exist.
	 *
	 * @return bool True if forms exist, false otherwise.
	 */
	protected function has_forms() {
		$forms = evf_get_all_forms();
		return ! empty( $forms );
	}

	/**
	 * Get setup status.
	 *
	 * @param WP_REST_Request $request Full request object.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_status( $request ) {
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->status_data(),
			)
		);
	}

	/**
	 * The state of every setup step, as the Site Assistant screen reads it.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	protected function status_data() {
		$skipped_steps = array();

		if ( $this->is_spam_protection_completed() ) {
			$skipped_steps[] = 'spam_protection';
		}

		if ( get_option( self::CREATE_FORM_SKIPPED, false ) ) {
			$skipped_steps[] = 'create_form';
		}

		if ( get_option( self::SEND_TEST_EMAIL_SKIPPED, false ) ) {
			$skipped_steps[] = 'send_test_email';
		}

		if ( get_option( self::AI_INTEGRATION_SKIPPED, false ) ) {
			$skipped_steps[] = 'ai_integration';
		}

		return array(
			'skipped_steps'              => $skipped_steps,
			'test_email_sent'            => (bool) get_option( self::TEST_EMAIL_SENT, false ),
			'spam_protection_configured' => $this->is_spam_protection_configured(),
			'all_steps_completed'        => $this->are_all_steps_completed(),
			'has_forms'                  => $this->has_forms(),
			'last_form_email_status'     => get_option( 'everest_forms_last_form_email_status', '' ),
			'is_smtp_active'             => $this->is_smtp_active(),
			'is_smart_smtp_installed'    => $this->is_smart_smtp_installed(),
			'is_smart_smtp_active'       => $this->is_smart_smtp_active(),
			'ai_enabled'                 => $this->is_ai_enabled(),
		);
	}

	/**
	 * Whether AI abilities are switched on.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	protected function is_ai_enabled() {
		return class_exists( 'EVF_AI_Access' ) && EVF_AI_Access::is_on();
	}

	/**
	 * Switch AI abilities on from the Site Assistant.
	 *
	 * @since 3.6.8
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function enable_ai() {
		if ( ! class_exists( 'EVF_AI_Access' ) ) {
			return new \WP_Error( 'evf_ai_unavailable', __( 'AI Integration is not available on this site.', 'everest-forms' ), array( 'status' => 400 ) );
		}

		update_option( EVF_AI_Access::ENABLED_OPTION, 'yes' );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $this->status_data(),
			)
		);
	}

	/**
	 * Check the user can change site settings, which switching AI on is.
	 *
	 * @since 3.6.8
	 *
	 * @return bool|WP_Error
	 */
	public function check_settings_permissions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to change this setting.', 'everest-forms' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Skip setup steps.
	 *
	 * @param WP_REST_Request $request Full request object.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function skip_setup( $request ) {
		$step = $request->get_param( 'step' );
		$step = is_string( $step ) ? sanitize_text_field( $step ) : 'all';

		$skipped = array();

		if ( 'all' === $step ) {
			update_option( self::SPAM_PROTECTION_SKIPPED, true );
			update_option( self::CREATE_FORM_SKIPPED, true );
			$skipped[] = 'spam_protection';
			$skipped[] = 'create_form';
		} elseif ( 'spam_protection' === $step ) {
			update_option( self::SPAM_PROTECTION_SKIPPED, true );
			$skipped[] = 'spam_protection';
		} elseif ( 'create_form' === $step ) {
			update_option( self::CREATE_FORM_SKIPPED, true );
			$skipped[] = 'create_form';
		} elseif ( 'send_test_email' === $step ) {
			update_option( self::SEND_TEST_EMAIL_SKIPPED, true );
			$skipped[] = 'send_test_email';
		} elseif ( 'ai_integration' === $step ) {
			update_option( self::AI_INTEGRATION_SKIPPED, true );
			$skipped[] = 'ai_integration';
		} else {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Invalid step provided.', 'everest-forms' ),
				array( 'status' => 400 )
			);
		}

		do_action( 'everest_forms_setup_skipped', $step );

		if ( $this->is_spam_protection_completed() && get_option( self::CREATE_FORM_SKIPPED, false ) ) {
			update_option( 'everest_forms_site_assistant', array( 'all_steps_completed' => true ) );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => sprintf(
					__( 'Setup steps skipped: %s', 'everest-forms' ),
					implode( ',', $skipped )
				),
				'data'    => $this->status_data(),
			)
		);
	}


	/**
	 * Send test email.
	 *
	 * @param WP_REST_Request $request Full request object.
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function send_test_email( $request ) {
		$email = $request->get_param( 'email' );

		if ( ! is_email( $email ) ) {
			return new \WP_Error(
				'invalid_email',
				__( 'Invalid email address provided.', 'everest-forms' ),
				array( 'status' => 400 )
			);
		}

		$email_sent = $this->process_test_email( $email );

		if ( $email_sent ) {
			update_option( self::TEST_EMAIL_SENT, true );
			do_action( 'everest_forms_test_email_sent', $email );

			return rest_ensure_response(
				array(
					'success' => true,
					'message' => __( 'Test email sent successfully. Didn\'t receive it? Please check your Spam or Junk folder.', 'everest-forms' ),
					'data'    => array_merge(
						$this->status_data(),
						array(
							'email_sent'      => true,
							'test_email_sent' => true,
						)
					),
				)
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array_merge(
					$this->status_data(),
					array(
						'email_sent'      => false,
						'test_email_sent' => false,
					)
				),
			)
		);
	}

	/**
	 * Process and send the test email.
	 *
	 * @param string $email Email address to send to.
	 * @return bool True if email sent successfully, false otherwise.
	 */
	protected function process_test_email( $email ) {
		$from    = esc_attr( get_bloginfo( 'name', 'display' ) );
		$to      = $email;
		$subject = 'Everest Form: ' . sprintf( esc_html__( 'Test email from %s', 'everest-forms' ), $from );
		$header  = "Reply-To: {{from}} \r\n";
		$header .= 'Content-Type: text/html; charset=UTF-8';
		$message = sprintf(
			'%s <br /> %s <br /> %s <br /> %s <br /> %s',
			__( 'Congratulations,', 'everest-forms' ),
			__( 'Your test email has been received successfully.', 'everest-forms' ),
			__( 'We thank you for trying out Everest Forms and joining our mission to make sure you get your emails delivered.', 'everest-forms' ),
			__( 'Regards,', 'everest-forms' ),
			__( 'Everest Forms Team', 'everest-forms' )
		);

		$mailer_transport = '';
		$capture_mailer   = static function ( $phpmailer ) use ( &$mailer_transport ) {
			$mailer_transport = strtolower( (string) $phpmailer->Mailer );
		};

		add_action( 'phpmailer_init', $capture_mailer, 999 );
		$sent = wp_mail( $to, $subject, $message, $header );
		remove_action( 'phpmailer_init', $capture_mailer, 999 );

		update_option( 'everest_forms_runtime_smtp_active', 'smtp' === $mailer_transport );

		return $sent;
	}

	/**
	 * Check if all setup steps are completed.
	 *
	 * @return bool True if all steps completed, false otherwise.
	 */
	protected function are_all_steps_completed() {
		$create_form_completed     = (bool) get_option( self::CREATE_FORM_SKIPPED, false ) || $this->has_forms();
		$spam_protection_completed = $this->is_spam_protection_completed();
		$test_email_sent           = (bool) get_option( self::TEST_EMAIL_SENT, false )
				|| (bool) get_option( self::SEND_TEST_EMAIL_SKIPPED, false );
		$ai_completed              = $this->is_ai_enabled() || (bool) get_option( self::AI_INTEGRATION_SKIPPED, false );

		return $create_form_completed && $spam_protection_completed && $test_email_sent && $ai_completed;
	}

	/**
	 * Check admin permissions.
	 *
	 * @param WP_REST_Request $request Full request object.
	 * @return bool|WP_Error True if permitted, WP_Error otherwise.
	 */
	public function check_admin_permissions( $request ) {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_everest_forms' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to access this resource.', 'everest-forms' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}
}
