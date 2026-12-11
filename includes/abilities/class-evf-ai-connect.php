<?php
/**
 * Connect MCP: connects an AI app to the site.
 *
 * @package EverestForms\Abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Makes the AI user and its application passwords, builds what each AI app needs and checks the site is ready.
 */
class EVF_AI_Connect {

	/**
	 * Nonce action of the Connect MCP requests.
	 */
	const NONCE = 'evf_ai_connect';

	/**
	 * Role of the AI user. It holds the form and entry capabilities only.
	 */
	const ROLE = 'everest_forms_ai';

	/**
	 * Plugin file of the WordPress MCP Adapter.
	 */
	const ADAPTER_FILE = 'mcp-adapter/mcp-adapter.php';

	/**
	 * WordPress.org slug of the MCP Adapter.
	 */
	const ADAPTER_SLUG = 'mcp-adapter';

	/**
	 * REST route of the MCP Adapter default server.
	 */
	const ADAPTER_ROUTE = 'mcp/mcp-adapter-default-server';

	/**
	 * MCP address Everest Forms served itself before the MCP Adapter, from 3.5.0.
	 */
	const OLD_ROUTE = 'everest-forms/v1/mcp';

	/**
	 * Option set when an AI app calls that address while the MCP Adapter is inactive: 'yes' shows the notice, 'dismissed' keeps it hidden.
	 */
	const MOVED_OPTION = 'everest_forms_ai_moved_notice';

	/**
	 * Option kept on sites updated from a version with the old MCP address, whose AI apps may use their own passwords.
	 */
	const OLD_SITE_OPTION = 'everest_forms_ai_from_before';

	/**
	 * Hook the Connect MCP pane and its requests.
	 */
	public static function init() {
		add_action( 'everest_forms_admin_field_evf_ai_connect', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_evf_ai_connect_create', array( __CLASS__, 'ajax_create' ) );
		add_action( 'wp_ajax_evf_ai_connect_check', array( __CLASS__, 'ajax_check' ) );
		add_action( 'wp_ajax_evf_ai_connect_remove', array( __CLASS__, 'ajax_remove' ) );
		add_action( 'wp_ajax_evf_ai_connect_revoke', array( __CLASS__, 'ajax_revoke' ) );
		add_action( 'wp_ajax_evf_ai_connect_adapter', array( __CLASS__, 'ajax_adapter' ) );
		add_action( 'wp_ajax_evf_ai_connect_log', array( __CLASS__, 'ajax_log' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_old_route' ) );
		add_action( 'admin_notices', array( __CLASS__, 'moved_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'moved_notice_style' ) );
		add_action( 'admin_post_evf_ai_install_adapter', array( __CLASS__, 'install_from_notice' ) );
		add_action( 'everest_forms_hide_ai_moved_notice', array( __CLASS__, 'forget_moved' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'limit_rest' ), 10, 3 );
		add_filter( 'wp_register_ability_args', array( __CLASS__, 'limit_abilities' ), 10, 2 );
		add_filter( 'wp_authenticate_application_password_errors', array( __CLASS__, 'rest_only' ), 10, 2 );
		add_action( 'add_option_' . EVF_AI_Access::ENABLED_OPTION, array( __CLASS__, 'revoke_when_off' ), 10, 2 );
		add_action( 'update_option_' . EVF_AI_Access::ENABLED_OPTION, array( __CLASS__, 'revoke_when_off' ), 10, 2 );
		register_deactivation_hook( EVF_PLUGIN_FILE, array( __CLASS__, 'revoke_all' ) );
	}

	/**
	 * Whether a user is the AI user.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function is_ai_user( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;

		return $user && in_array( self::ROLE, (array) $user->roles, true );
	}

	/**
	 * Keep the AI user to the MCP Adapter route, so its password cannot use the rest of the REST API or other MCP servers.
	 *
	 * @since 3.6.8
	 *
	 * @param mixed           $result  Response so far.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function limit_rest( $result, $server, $request ) {
		$route = $request->get_route();

		if ( null !== $result || in_array( $route, array( '/' . self::ADAPTER_ROUTE, '/' . self::OLD_ROUTE ), true ) || ! self::is_ai_user( get_current_user_id() ) ) {
			return $result;
		}

		return new WP_Error( 'evf_ai_rest_limited', __( 'This login only works for AI apps, through the MCP connection.', 'everest-forms' ), array( 'status' => 403 ) );
	}

	/**
	 * Keep the AI user to Everest Forms abilities, so the MCP Adapter cannot hand it other plugins' tools.
	 *
	 * @since 3.6.8
	 *
	 * @param array  $args Ability arguments.
	 * @param string $name Ability name, with its namespace.
	 * @return array
	 */
	public static function limit_abilities( $args, $name ) {
		if ( 0 === strpos( $name, EVF_Abilities::NAMESPACE_ID . '/' ) || ! isset( $args['permission_callback'] ) || ! is_callable( $args['permission_callback'] ) ) {
			return $args;
		}

		$own        = function ( $ability ) {
			return is_string( $ability ) && 0 === strpos( $ability, EVF_Abilities::NAMESPACE_ID . '/' );
		};
		$adapter    = 0 === strpos( $name, self::ADAPTER_SLUG . '/' );
		$permission = $args['permission_callback'];

		$args['permission_callback'] = function () use ( $permission, $adapter, $own ) {
			$input = func_get_args();

			if ( self::is_ai_user( get_current_user_id() ) ) {
				$target = isset( $input[0]['ability_name'] ) ? $input[0]['ability_name'] : null;

				if ( ! $adapter || ( null !== $target && ! $own( $target ) ) ) {
					return new WP_Error( 'evf_ai_ability_limited', __( 'This login only works with Everest Forms abilities.', 'everest-forms' ), array( 'status' => 403 ) );
				}
			}

			return call_user_func_array( $permission, $input );
		};

		if ( self::ADAPTER_SLUG . '/discover-abilities' === $name && isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] ) ) {
			$execute = $args['execute_callback'];

			$args['execute_callback'] = function () use ( $execute, $own ) {
				$result = call_user_func_array( $execute, func_get_args() );

				if ( self::is_ai_user( get_current_user_id() ) && isset( $result['abilities'] ) && is_array( $result['abilities'] ) ) {
					$result['abilities'] = array_values(
						array_filter(
							$result['abilities'],
							function ( $ability ) use ( $own ) {
								return isset( $ability['name'] ) && $own( $ability['name'] );
							}
						)
					);
				}

				return $result;
			};
		}

		return $args;
	}

	/**
	 * Refuse the AI user's password outside the REST API, such as over XML-RPC.
	 *
	 * @since 3.6.8
	 *
	 * @param WP_Error $error Errors so far.
	 * @param WP_User  $user  User the password belongs to.
	 * @return WP_Error
	 */
	public static function rest_only( $error, $user ) {
		if ( $user instanceof WP_User && self::is_ai_user( $user->ID ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$error->add( 'evf_ai_rest_only', __( 'This login only works for AI apps, through the MCP connection.', 'everest-forms' ) );
		}

		return $error;
	}

	/**
	 * Remove every AI password when Enable AI Abilities is switched off.
	 *
	 * @since 3.6.8
	 *
	 * @param mixed $old   Previous value, or the option name when the option is first saved.
	 * @param mixed $value New value.
	 */
	public static function revoke_when_off( $old, $value ) {
		if ( 'yes' !== $value ) {
			self::revoke_all();
		}
	}

	/**
	 * Remove every AI password, for when AI Abilities or the plugin is switched off.
	 *
	 * @since 3.6.8
	 */
	public static function revoke_all() {
		self::revoke( '' );
	}

	/**
	 * MCP address AI apps connect to: the default server of the MCP Adapter.
	 *
	 * @since 3.6.8
	 *
	 * @return string
	 */
	public static function endpoint() {
		return rest_url( self::ADAPTER_ROUTE );
	}

	/**
	 * Whether MCP Adapter serves AI apps on a WordPress that has the Abilities API: its plugin is active, or another
	 * plugin, such as Elementor, starts its own copy. A copy that is only bundled as a library, as in WooCommerce,
	 * registers no MCP address and does not count.
	 *
	 * @return bool
	 */
	private static function adapter_active() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active( self::ADAPTER_FILE ) ) {
			return true;
		}

		$routes = rest_get_server()->get_routes();

		return isset( $routes[ '/' . self::ADAPTER_ROUTE ] );
	}

	/**
	 * The AI user, if one was made.
	 *
	 * @since 3.6.8
	 *
	 * @return WP_User|null
	 */
	public static function ai_user() {
		$users = get_users(
			array(
				'role'   => self::ROLE,
				'number' => 1,
			)
		);

		return $users ? $users[0] : null;
	}

	/**
	 * Application passwords of the AI user.
	 *
	 * @return array
	 */
	private static function passwords() {
		$user = self::ai_user();

		return $user && class_exists( 'WP_Application_Passwords' ) ? WP_Application_Passwords::get_user_application_passwords( $user->ID ) : array();
	}

	/**
	 * Capabilities the AI user has while this version of Everest Forms runs. The role saves none of them, so after
	 * a rollback or removal the AI user can do nothing.
	 *
	 * @since 3.6.8
	 *
	 * @return array Capability => true.
	 */
	public static function caps() {
		$capabilities = EVF_Install::get_core_capabilities();

		return array_fill_keys( array_merge( $capabilities['forms'], $capabilities['entries'], array( 'everest_forms_view_payment_settings' ) ), true );
	}

	/**
	 * Add the AI role when it is missing, keeping only `read` saved on it.
	 */
	private static function ensure_role() {
		$role = get_role( self::ROLE );

		if ( ! $role ) {
			add_role( self::ROLE, __( 'Everest Forms AI', 'everest-forms' ), array( 'read' => true ) );
			return;
		}

		foreach ( array_keys( $role->capabilities ) as $capability ) {
			if ( 'read' !== $capability ) {
				$role->remove_cap( $capability );
			}
		}
	}

	/**
	 * Make the AI user. Its password is random and never shown, so it signs in only with application passwords.
	 *
	 * @return WP_User|WP_Error
	 */
	private static function create_user() {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$login = 'evf-ai-assistant';
		$count = 1;

		while ( username_exists( $login ) ) {
			++$count;
			$login = 'evf-ai-assistant-' . $count;
		}

		$id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_pass'            => wp_generate_password( 64 ),
				'user_email'           => $login . '@' . ( false !== strpos( $host, '.' ) ? $host : 'example.invalid' ),
				'display_name'         => __( 'Everest Forms AI', 'everest-forms' ),
				'role'                 => self::ROLE,
				'show_admin_bar_front' => 'false',
			)
		);

		return is_wp_error( $id ) ? $id : get_userdata( $id );
	}

	/**
	 * Make the AI user if there is none, and an application password for it.
	 *
	 * @since 3.6.8
	 *
	 * @param string $app_name Name of the AI app, saved as the name of the application password.
	 * @return array|WP_Error Login, password (shown once), endpoint and snippets.
	 */
	public static function create_connection( $app_name ) {
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! wp_is_application_passwords_available() ) {
			return new WP_Error( 'evf_ai_passwords_off', __( 'Application passwords are turned off on this site. Your host or a security plugin may have turned them off.', 'everest-forms' ) );
		}

		self::ensure_role();

		$user = self::ai_user();

		if ( ! $user ) {
			$user = self::create_user();

			if ( is_wp_error( $user ) ) {
				return $user;
			}
		}

		$app_name = substr( sanitize_text_field( $app_name ), 0, 100 );
		$created  = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => '' === $app_name ? __( 'AI app', 'everest-forms' ) : $app_name ) );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$code     = base64_encode( $user->user_login . ':' . $created[0] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Builds the Basic authorization header.
		$endpoint = self::endpoint();

		return array(
			'login'    => $user->user_login,
			'password' => WP_Application_Passwords::chunk_password( $created[0] ),
			'endpoint' => $endpoint,
			'snippets' => self::snippets( $endpoint, $code ),
			'links'    => self::install_links( $endpoint, $code ),
			'bundle'   => self::bundle( $endpoint, $code ),
		);
	}

	/**
	 * Name AI apps list this site's server under.
	 *
	 * @return string
	 */
	private static function server_name() {
		$host = sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		return 'everest-forms' . ( '' === $host ? '' : '-' . $host );
	}

	/**
	 * Links that open VS Code or Cursor and ask to add this site's server.
	 *
	 * @since 3.6.8
	 *
	 * @param string $endpoint MCP address.
	 * @param string $code     Base64 of login:password.
	 * @return array Links keyed vscode and cursor.
	 */
	public static function install_links( $endpoint, $code ) {
		$name    = self::server_name();
		$headers = array( 'Authorization' => 'Basic ' . $code );
		$cursor  = wp_json_encode(
			array(
				'url'     => $endpoint,
				'headers' => $headers,
			),
			JSON_UNESCAPED_SLASHES
		);

		return array(
			'vscode' => 'vscode:mcp/install?' . rawurlencode(
				wp_json_encode(
					array(
						'name'    => $name,
						'type'    => 'http',
						'url'     => $endpoint,
						'headers' => $headers,
					),
					JSON_UNESCAPED_SLASHES
				)
			),
			'cursor' => 'cursor://anysphere.cursor-deeplink/mcp/install?name=' . rawurlencode( $name ) . '&config=' . rawurlencode( base64_encode( $cursor ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Cursor reads its install config as base64.
		);
	}

	/**
	 * A Claude Desktop extension (.mcpb) that connects to this site, to open and install in one click.
	 *
	 * @since 3.6.8
	 *
	 * @param string $endpoint MCP address.
	 * @param string $code     Base64 of login:password.
	 * @return array File name, and the file as base64.
	 */
	public static function bundle( $endpoint, $code ) {
		$name     = self::server_name();
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$site     = '' === trim( $site ) ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : $site;
		$manifest = array(
			'manifest_version' => '0.3',
			'name'             => $name,
			/* translators: %s: site title. */
			'display_name'     => sprintf( __( 'Everest Forms on %s', 'everest-forms' ), $site ),
			'version'          => '1.0.0',
			/* translators: %s: site title. */
			'description'      => sprintf( __( 'Lets Claude work with Everest Forms on %s.', 'everest-forms' ), $site ),
			'author'           => array( 'name' => $site ),
			'server'           => array(
				'type'        => 'node',
				'entry_point' => 'server/index.js',
				'mcp_config'  => array(
					'command' => 'node',
					'args'    => array( '${__dirname}/server/index.js' ),
					'env'     => array(
						'MCP_URL'  => $endpoint,
						'MCP_AUTH' => 'Basic ' . $code,
					),
				),
			),
		);

		return array(
			'file' => $name . '.mcpb',
			'data' => base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Sends the file to the browser to download.
				self::zip(
					array(
						'manifest.json'   => wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
						'server/index.js' => self::bundle_server(),
					)
				)
			),
		);
	}

	/**
	 * Zip files without compression.
	 *
	 * @param array $files Path in the zip => contents.
	 * @return string
	 */
	private static function zip( $files ) {
		$body    = '';
		$central = '';
		$date    = ( 44 << 9 ) | ( 1 << 5 ) | 1;

		foreach ( $files as $path => $data ) {
			$crc      = crc32( $data );
			$size     = strlen( $data );
			$length   = strlen( $path );
			$central .= pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, $date, $crc, $size, $size, $length, 0, 0, 0, 0, 0, strlen( $body ) ) . $path;
			$body    .= pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, $date, $crc, $size, $size, $length, 0 ) . $path . $data;
		}

		return $body . $central . pack( 'VvvvvVVv', 0x06054b50, 0, 0, count( $files ), count( $files ), strlen( $central ), strlen( $body ), 0 );
	}

	/**
	 * Script inside the Claude Desktop extension: passes messages between Claude Desktop and this site, streaming
	 * replies as they come so the site can ask the user a question in the middle of a call.
	 *
	 * @return string
	 */
	private static function bundle_server() {
		return <<<'JS'
const endpoint = process.env.MCP_URL;
const auth = process.env.MCP_AUTH;
let session = '';
let buffer = '';

const send = (message) => process.stdout.write(JSON.stringify(message) + '\n');

const fail = (message, error) => {
	if (message && undefined !== message.id && message.method) {
		send({ jsonrpc: '2.0', id: message.id, error: { code: -32000, message: String(error) } });
	}
};

const relay = async (line) => {
	let message;
	try {
		message = JSON.parse(line);
	} catch (error) {
		return;
	}
	try {
		const headers = { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', Authorization: auth };
		if (session) headers['Mcp-Session-Id'] = session;
		const response = await fetch(endpoint, { method: 'POST', headers, body: line });
		session = response.headers.get('mcp-session-id') || session;
		if ((response.headers.get('content-type') || '').includes('text/event-stream') && response.body) {
			const decoder = new TextDecoder();
			let rest = '';
			let data = [];
			const flush = () => {
				if (data.length) send(JSON.parse(data.join('\n')));
				data = [];
			};
			for await (const chunk of response.body) {
				rest += decoder.decode(chunk, { stream: true });
				let end;
				while ((end = rest.indexOf('\n')) >= 0) {
					const row = rest.slice(0, end).replace(/\r$/, '');
					rest = rest.slice(end + 1);
					if ('' === row) flush();
					else if (row.startsWith('data:')) data.push(row.slice(5).replace(/^ /, ''));
				}
			}
			flush();
			return;
		}
		const body = (await response.text()).trim();
		if (!body) return;
		try {
			send(JSON.parse(body));
		} catch (error) {
			fail(message, 'HTTP ' + response.status);
		}
	} catch (error) {
		fail(message, error);
	}
};

process.stdin.setEncoding('utf8');
process.stdin.on('data', (chunk) => {
	buffer += chunk;
	let end;
	while ((end = buffer.indexOf('\n')) >= 0) {
		const line = buffer.slice(0, end).trim();
		buffer = buffer.slice(end + 1);
		if (line) relay(line);
	}
});
JS;
	}

	/**
	 * Remove application passwords of the AI user: one by UUID, or all of them.
	 *
	 * @since 3.6.8
	 *
	 * @param string $uuid Password UUID, or an empty string for all.
	 * @return int How many were removed.
	 */
	public static function revoke( $uuid ) {
		$user  = self::ai_user();
		$count = 0;

		foreach ( self::passwords() as $item ) {
			if ( '' === $uuid || $uuid === $item['uuid'] ) {
				$count += WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] ) ? 1 : 0;
			}
		}

		return $count;
	}

	/**
	 * Build what each AI app needs to connect.
	 *
	 * @since 3.6.8
	 *
	 * @param string $endpoint MCP address.
	 * @param string $code     Base64 of login:password.
	 * @return array Snippets keyed desktop, claude, cursor, vscode, codex and prompt.
	 */
	public static function snippets( $endpoint, $code ) {
		$name = self::server_name();
		$json = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;

		return array(
			'desktop' => wp_json_encode(
				array(
					'mcpServers' => array(
						$name => array(
							'command' => 'npx',
							'args'    => array( '-y', 'mcp-remote', $endpoint, '--header', 'Authorization:${EVF_AI_AUTH}' ),
							'env'     => array( 'EVF_AI_AUTH' => 'Basic ' . $code ),
						),
					),
				),
				$json
			),
			'claude'  => 'claude mcp remove --scope user ' . $name . "\n" . 'claude mcp add --transport http --scope user ' . $name . ' "' . $endpoint . '" --header "Authorization: Basic ' . $code . '"',
			'cursor'  => wp_json_encode(
				array(
					'mcpServers' => array(
						$name => array(
							'url'     => $endpoint,
							'headers' => array( 'Authorization' => 'Basic ' . $code ),
						),
					),
				),
				$json
			),
			'vscode'  => wp_json_encode(
				array(
					'servers' => array(
						$name => array(
							'type'    => 'http',
							'url'     => $endpoint,
							'headers' => array( 'Authorization' => 'Basic ' . $code ),
						),
					),
				),
				$json
			),
			'codex'   => "[mcp_servers.{$name}]\nurl = \"{$endpoint}\"\nhttp_headers = { Authorization = \"Basic {$code}\" }",
			'prompt'  => 'Add an MCP server to your own configuration. Name: ' . $name . '. Type: HTTP. URL: ' . $endpoint . '. Header: Authorization: Basic ' . $code . '. Then list my Everest Forms forms to check it works.',
		);
	}

	/**
	 * The AI apps offered, in tab order.
	 *
	 * @since 3.6.8
	 *
	 * @return array Key => label, intro and the snippets it shows.
	 */
	public static function apps() {
		return array(
			'claude' => array(
				'label'    => 'Claude',
				'intro'    => __( 'One password works for Claude Code and Claude Desktop.', 'everest-forms' ),
				'snippets' => array(
					array(
						'key'   => 'claude',
						'label' => 'Claude Code',
						'hint'  => __( 'Run these in your terminal, then start a new Claude Code session.', 'everest-forms' ),
					),
					array(
						'key'   => 'desktop',
						'label' => 'Claude Desktop',
						'hint'  => __( 'Or add this to claude_desktop_config.json (Settings, Developer, Edit Config), then restart Claude Desktop. It needs Node.js installed.', 'everest-forms' ),
						'quick' => array(
							'type'  => 'bundle',
							'label' => __( 'Download for Claude Desktop', 'everest-forms' ),
							'hint'  => __( 'Then open Claude Desktop, go to Settings, Extensions, Advanced settings, Install Extension…, and choose the downloaded file. On a Mac you can open the file instead. It holds your password, so keep it private.', 'everest-forms' ),
						),
					),
				),
			),
			'codex'  => array(
				'label'    => 'Codex',
				'intro'    => __( 'Generate a password, then add it to the Codex config.', 'everest-forms' ),
				'snippets' => array(
					array(
						'key'   => 'codex',
						'label' => 'config.toml',
						'hint'  => __( 'Add this to ~/.codex/config.toml, then restart Codex.', 'everest-forms' ),
					),
				),
			),
			'cursor' => array(
				'label'    => 'Cursor',
				'intro'    => __( 'Generate a password, then add it to Cursor in one click.', 'everest-forms' ),
				'snippets' => array(
					array(
						'key'   => 'cursor',
						'label' => 'mcp.json',
						'hint'  => __( 'Or add this to ~/.cursor/mcp.json, or to Settings, MCP, then reload Cursor.', 'everest-forms' ),
						'quick' => array(
							'type'  => 'link',
							'link'  => 'cursor',
							'label' => __( 'Add to Cursor', 'everest-forms' ),
							'hint'  => __( 'Opens Cursor, which asks you to install the server.', 'everest-forms' ),
						),
					),
				),
			),
			'vscode' => array(
				'label'    => 'VS Code',
				'intro'    => __( 'Generate a password, then add it to VS Code in one click.', 'everest-forms' ),
				'snippets' => array(
					array(
						'key'   => 'vscode',
						'label' => 'mcp.json',
						'hint'  => __( 'Or add this to .vscode/mcp.json, or run MCP: Add Server from the Command Palette.', 'everest-forms' ),
						'quick' => array(
							'type'  => 'link',
							'link'  => 'vscode',
							'label' => __( 'Add to VS Code', 'everest-forms' ),
							'hint'  => __( 'Opens VS Code, which asks you to install the server.', 'everest-forms' ),
						),
					),
				),
			),
			'other'  => array(
				'label'    => __( 'Other', 'everest-forms' ),
				'intro'    => __( 'For any other AI app that can add an MCP server.', 'everest-forms' ),
				'snippets' => array(
					array(
						'key'   => 'prompt',
						'label' => __( 'Prompt', 'everest-forms' ),
						'hint'  => __( 'Paste this into the app. It asks the app to set itself up.', 'everest-forms' ),
					),
				),
			),
		);
	}

	/**
	 * Questions to try once connected, each tagged with its area and whether it changes anything, so only the ones
	 * the AI Abilities settings allow are shown.
	 *
	 * @since 3.6.8
	 *
	 * @return array[] Each with area, write and text.
	 */
	public static function prompts() {
		$prompts = array(
			array( 'forms', true, __( 'Create an Event Registration form with Name, Email, Phone and a Ticket Type dropdown.', 'everest-forms' ) ),
			array( 'entries', false, __( 'Show my unread entries from this week across all forms, with each person\'s name and email.', 'everest-forms' ) ),
			array( 'analytics', false, __( 'How did my forms do in the last 30 days? Show the top forms by entries and any that got none.', 'everest-forms' ) ),
			array( 'forms', false, __( 'Why am I not getting emails from my Contact Form? Check it for problems.', 'everest-forms' ) ),
			array( 'entries', true, __( 'Check today\'s entries and mark the obvious spam as Spam.', 'everest-forms' ) ),
			array( 'notifications', false, __( 'Who gets emailed when someone submits my Contact Form?', 'everest-forms' ) ),
			array( 'styling', true, __( 'Make the submit button on my Contact Form green with white text.', 'everest-forms' ) ),
			array( 'payments', false, __( 'How much did my forms take in payments this month, and was anything refunded?', 'everest-forms' ) ),
			array( 'integrations', false, __( 'Did any integration fail to send my form submissions this week?', 'everest-forms' ) ),
			array( 'forms', false, __( 'Can I add a file upload field to my forms? Tell me which add-on it needs.', 'everest-forms' ) ),
			array( 'forms', true, __( 'Add a Phone field and a \'How did you hear about us?\' dropdown to my Contact Form.', 'everest-forms' ) ),
			array( 'entries', false, __( 'Summarize the latest 20 entries of my Contact Form and group them by topic.', 'everest-forms' ) ),
			array( 'analytics', false, __( 'Which forms do people view but not submit? Show views and conversion for the last 30 days.', 'everest-forms' ) ),
			array( 'forms', false, __( 'Which pages is my Contact Form on?', 'everest-forms' ) ),
			array( 'notifications', true, __( 'Change the subject of my Contact Form\'s admin email to \'New enquiry\'.', 'everest-forms' ) ),
			array( 'styling', false, __( 'What colours and fonts does my Contact Form use?', 'everest-forms' ) ),
			array( 'addons', false, __( 'Which Everest Forms add-ons are installed, and which of them are switched off?', 'everest-forms' ) ),
			array( 'addons', true, __( 'Switch on the add-on that adds a Signature field, if it is installed.', 'everest-forms' ) ),
			array( 'forms', true, __( 'Duplicate my Contact Form as Support Request and change its submit button text to \'Get Help\'.', 'everest-forms' ) ),
			array( 'entries', true, __( 'Star every entry from this month that mentions a refund.', 'everest-forms' ) ),
			array( 'analytics', false, __( 'How did people answer the Ticket Type question on my Event Registration form?', 'everest-forms' ) ),
			array( 'forms', true, __( 'Turn off my Newsletter form so it stops taking new entries.', 'everest-forms' ) ),
		);

		return array_map(
			function ( $prompt ) {
				return array_combine( array( 'area', 'write', 'text' ), $prompt );
			},
			$prompts
		);
	}

	/**
	 * Checks that the site is ready for an AI app to connect.
	 *
	 * @since 3.6.8
	 *
	 * @return array Each with label, ok, fix and optionally do (a fix button) and optional (not counted).
	 */
	public static function checks() {
		$has_pass = array() !== self::passwords();
		$adapter  = self::adapter_active();
		$logging  = 'yes' === get_option( 'everest_forms_enable_log', 'no' );
		$old_site = 'yes' === get_option( self::OLD_SITE_OPTION );

		return array(
			array(
				'label' => __( 'WordPress 6.9 or newer', 'everest-forms' ),
				'ok'    => EVF_Abilities::has_abilities_api(),
				/* translators: %s: WordPress version of this site. */
				'fix'   => sprintf( __( 'This site runs WordPress %s. Update WordPress to use AI abilities.', 'everest-forms' ), get_bloginfo( 'version' ) ),
			),
			array(
				'label' => __( 'AI abilities are switched on', 'everest-forms' ),
				'ok'    => EVF_AI_Access::is_on(),
				'fix'   => __( 'Switch on Enable AI Abilities and save.', 'everest-forms' ),
			),
			array(
				'label' => __( 'The AI can see at least one ability', 'everest-forms' ),
				'ok'    => array() !== EVF_AI_Access::enabled_areas(),
				'fix'   => __( 'Choose at least one area in Enabled Abilities and save.', 'everest-forms' ),
			),
			array(
				'label' => __( 'The site address is secure', 'everest-forms' ),
				'ok'    => is_ssl() || in_array( wp_get_environment_type(), array( 'local', 'development' ), true ),
				'fix'   => __( 'Use https. Application passwords need it on a live site.', 'everest-forms' ),
			),
			array(
				'label' => __( 'Application passwords are available', 'everest-forms' ),
				'ok'    => class_exists( 'WP_Application_Passwords' ) && wp_is_application_passwords_available(),
				'fix'   => __( 'Your host or a security plugin has turned application passwords off. Turn them back on.', 'everest-forms' ),
			),
			array(
				'label' => __( 'MCP Adapter is active', 'everest-forms' ),
				'ok'    => $adapter,
				'fix'   => __( 'AI apps connect through MCP Adapter, the official WordPress plugin. Install and activate it.', 'everest-forms' ),
				'do'    => $adapter ? '' : self::adapter_step(),
			),
			array(
				'label'    => $old_site ? __( 'A user for the AI exists, with a password (optional)', 'everest-forms' ) : __( 'A user for the AI exists, with a password', 'everest-forms' ),
				'ok'       => $has_pass,
				'fix'      => $old_site ? __( 'AI apps you connected before this update keep working with their own passwords. Generate one here for a new app.', 'everest-forms' ) : __( 'Generate a password in the Connect MCP tab.', 'everest-forms' ),
				'do'       => $has_pass ? '' : 'connect',
				'optional' => $old_site,
			),
			array(
				'label'    => __( 'AI actions are recorded in Tools, Logs (optional)', 'everest-forms' ),
				'ok'       => $logging,
				'fix'      => __( 'The AI works without it, but nothing is recorded. Turn on Enable Log to keep a record of what AI apps read, change and delete.', 'everest-forms' ),
				'do'       => $logging ? '' : 'log',
				'optional' => true,
			),
		);
	}

	/**
	 * What can be done about a missing MCP Adapter from this screen.
	 *
	 * @return string install, activate, or an empty string when nothing can be done here.
	 */
	private static function adapter_step() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return '';
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! array_key_exists( self::ADAPTER_FILE, get_plugins() ) ) {
			return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ) && wp_is_file_mod_allowed( 'evf_ai_install_adapter' ) ? 'install' : '';
		}

		return current_user_can( 'activate_plugins' ) ? 'activate' : '';
	}

	/**
	 * Say in one line how the checks went.
	 *
	 * @since 3.6.8
	 *
	 * @param array $checks Checks from self::checks().
	 * @return array ok and text.
	 */
	public static function checks_summary( $checks ) {
		$failed = 0;

		foreach ( $checks as $check ) {
			$failed += $check['ok'] || ! empty( $check['optional'] ) ? 0 : 1;
		}

		if ( 0 === $failed ) {
			return array(
				'ok'   => true,
				'text' => __( 'Your site is ready', 'everest-forms' ),
			);
		}

		return array(
			'ok'   => false,
			/* translators: %d: number of checks that did not pass. */
			'text' => sprintf( _n( '%d thing needs attention', '%d things need attention', $failed, 'everest-forms' ), $failed ),
		);
	}

	/**
	 * Build the list of checks.
	 *
	 * @param array $checks Checks from self::checks().
	 * @return string Escaped markup.
	 */
	private static function checks_html( $checks ) {
		$html = '';

		foreach ( $checks as $check ) {
			$state = $check['ok'] ? 'is-ok' : ( empty( $check['optional'] ) ? 'is-bad' : 'is-optional' );
			$mark  = $check['ok'] ? '&#10003;' : ( 'is-bad' === $state ? '&#10005;' : '&#8211;' );
			$html .= '<li class="' . $state . '"><span class="evf-ai-checks__mark" aria-hidden="true">' . $mark . '</span><span>' . esc_html( $check['label'] )
				. ( $check['ok'] ? '' : ' <em>' . esc_html( $check['fix'] ) . '</em>' . self::fix_button( $check ) ) . '</span></li>';
		}

		return $html;
	}

	/**
	 * Make the button that fixes a check from this screen, when it has one.
	 *
	 * @param array $check A check.
	 * @return string Escaped markup, empty when there is nothing to press.
	 */
	private static function fix_button( $check ) {
		$labels = array(
			'activate' => __( 'Activate', 'everest-forms' ),
			'install'  => __( 'Install and activate', 'everest-forms' ),
			'connect'  => __( 'Go to Connect MCP', 'everest-forms' ),
			'log'      => __( 'Turn on logging', 'everest-forms' ),
		);

		if ( empty( $check['do'] ) || ! isset( $labels[ $check['do'] ] ) ) {
			return '';
		}

		return '<button type="button" class="button button-small evf-ai-fix" data-do="' . esc_attr( $check['do'] ) . '">' . esc_html( $labels[ $check['do'] ] ) . '</button>';
	}

	/**
	 * What the site needs before an AI app can connect, while the MCP Adapter is not active.
	 *
	 * @since 3.6.8
	 *
	 * @return string
	 */
	private static function adapter_need() {
		if ( ! EVF_Abilities::has_abilities_api() ) {
			return __( 'AI apps connect through MCP Adapter, the official WordPress plugin, which needs WordPress 6.9 or newer. Update WordPress first.', 'everest-forms' );
		}

		if ( '' === self::adapter_step() ) {
			return __( 'AI apps connect through MCP Adapter, the official WordPress plugin. Ask someone who can manage plugins to install and activate it.', 'everest-forms' );
		}

		return __( 'AI apps connect through MCP Adapter, the official WordPress plugin. Install and activate it, then generate a password here.', 'everest-forms' );
	}

	/**
	 * The button that installs or activates the MCP Adapter from the Connect MCP pane, when it can be done here.
	 *
	 * @since 3.6.8
	 *
	 * @return string Escaped markup, empty when there is nothing to press.
	 */
	private static function adapter_button() {
		$step   = self::adapter_step();
		$labels = array(
			'install'  => __( 'Install and activate MCP Adapter', 'everest-forms' ),
			'activate' => __( 'Activate MCP Adapter', 'everest-forms' ),
		);

		if ( ! isset( $labels[ $step ] ) ) {
			return '';
		}

		return '<button type="button" class="everest-forms-btn everest-forms-btn-primary evf-ai-fix" data-do="' . esc_attr( $step ) . '">' . esc_html( $labels[ $step ] ) . '</button>';
	}

	/**
	 * Install the MCP Adapter from WordPress.org when it is missing, then activate it.
	 *
	 * @since 3.6.8
	 *
	 * @return true|WP_Error
	 */
	public static function install_adapter() {
		$step = self::adapter_step();

		if ( 'install' === $step ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

			if ( 'direct' !== get_filesystem_method() ) {
				return new WP_Error( 'evf_ai_adapter_filesystem', __( 'This site cannot install plugins by itself. Install the MCP Adapter plugin from the Plugins screen.', 'everest-forms' ) );
			}

			$info = plugins_api(
				'plugin_information',
				array(
					'slug'   => self::ADAPTER_SLUG,
					'fields' => array( 'sections' => false ),
				)
			);

			if ( is_wp_error( $info ) ) {
				return $info;
			}

			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->install( $info->download_link );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			if ( $skin->get_errors()->has_errors() ) {
				return $skin->get_errors();
			}

			if ( ! $result ) {
				return new WP_Error( 'evf_ai_adapter_install', __( 'The MCP Adapter plugin could not be installed. Install it from the Plugins screen.', 'everest-forms' ) );
			}

			wp_clean_plugins_cache();
		} elseif ( 'activate' !== $step ) {
			return self::adapter_active() ? true : new WP_Error( 'evf_ai_adapter_permission', __( 'You cannot install or activate plugins on this site.', 'everest-forms' ) );
		}

		$activated = activate_plugin( self::ADAPTER_FILE );

		return is_wp_error( $activated ) ? $activated : true;
	}

	/**
	 * Keep the MCP address Everest Forms served before 3.6.8, so AI apps set up with it keep working.
	 *
	 * @since 3.6.8
	 */
	public static function register_old_route() {
		register_rest_route(
			'everest-forms/v1',
			'/mcp',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( __CLASS__, 'forward_old_route' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Hand a request sent to the old MCP address to the MCP Adapter, or say what the site needs when it is missing.
	 *
	 * @since 3.6.8
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function forward_old_route( $request ) {
		if ( ! self::adapter_active() ) {
			add_option( self::MOVED_OPTION, 'yes' );

			$message = json_decode( $request->get_body(), true );

			return new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'id'      => is_array( $message ) && isset( $message['id'] ) ? $message['id'] : null,
					'error'   => array(
						'code'    => -32000,
						'message' => __( 'Everest Forms now connects AI apps through the MCP Adapter plugin. Ask the site owner to install it under Everest Forms, Settings, AI Abilities, Connect MCP. This connection then works again as it is.', 'everest-forms' ),
					),
				)
			);
		}

		$forward = new WP_REST_Request( $request->get_method(), '/' . self::ADAPTER_ROUTE );
		$forward->set_headers( $request->get_headers() );
		$forward->set_query_params( $request->get_query_params() );
		$forward->set_body( $request->get_body() );

		return rest_do_request( $forward );
	}

	/**
	 * Tell the site owner, once an AI app has called the old MCP address without the MCP Adapter, that it needs the Adapter.
	 *
	 * @since 3.6.8
	 */
	public static function moved_notice() {
		if ( ! self::on_notice_screen() ) {
			return;
		}

		$result = isset( $_GET['evf_ai_adapter'] ) ? sanitize_key( wp_unslash( $_GET['evf_ai_adapter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.
		$moved  = 'yes' === get_option( self::MOVED_OPTION );

		if ( ! $moved && 'done' !== $result ) {
			return;
		}

		if ( self::adapter_active() ) {
			delete_option( self::MOVED_OPTION );

			if ( 'done' === $result ) {
				echo '<div class="updated everest-forms-message inline"><p>' . esc_html__( 'MCP Adapter is active. AI apps you connected to Everest Forms before work again.', 'everest-forms' ) . '</p></div>';
			}

			return;
		}

		if ( ! $moved ) {
			return;
		}

		$step    = self::adapter_step();
		$labels  = array(
			'install'  => __( 'Install and activate MCP Adapter', 'everest-forms' ),
			'activate' => __( 'Activate MCP Adapter', 'everest-forms' ),
		);
		$texts   = array(
			'install'  => __( 'An AI app, such as Claude, tried to connect to Everest Forms through its old address. Install MCP Adapter, the official WordPress plugin, to keep it working. It may ask you to approve its tools again.', 'everest-forms' ),
			'activate' => __( 'An AI app, such as Claude, tried to connect to Everest Forms through its old address. Activate MCP Adapter, the official WordPress plugin, to keep it working. It may ask you to approve its tools again.', 'everest-forms' ),
		);
		$dismiss = wp_nonce_url( add_query_arg( 'evf-hide-notice', 'ai_moved' ), 'everest_forms_hide_notices_nonce', '_evf_notice_nonce' );
		?>
		<div class="updated everest-forms-message evf-ai-moved-notice inline">
			<a class="notice-dismiss" href="<?php echo esc_url( $dismiss ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss', 'everest-forms' ); ?></span></a>
			<p><strong><?php esc_html_e( 'Everest Forms: AI apps now connect through MCP Adapter', 'everest-forms' ); ?></strong></p>
			<p><?php echo esc_html( isset( $texts[ $step ] ) ? $texts[ $step ] : __( 'An AI app, such as Claude, tried to connect to Everest Forms through its old address. It needs MCP Adapter, the official WordPress plugin, to keep working.', 'everest-forms' ) ); ?></p>
			<?php if ( 'failed' === $result ) : ?>
				<p><?php esc_html_e( 'MCP Adapter could not be installed from here. Install it from the Plugins screen, or try again under Everest Forms, Settings, AI Abilities.', 'everest-forms' ); ?></p>
			<?php endif; ?>
			<p class="everest-forms-message__action submit">
				<?php if ( isset( $labels[ $step ] ) ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=evf_ai_install_adapter' ), 'evf_ai_install_adapter' ) ); ?>"><?php echo esc_html( $labels[ $step ] ); ?></a>
				<?php else : ?>
					<span><?php echo esc_html( self::adapter_need() ); ?></span>
				<?php endif; ?>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=evf-settings&tab=' . EVF_AI_Access::TAB ) ); ?>"><?php esc_html_e( 'AI Abilities settings', 'everest-forms' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Whether the current screen shows the update notice: the plugins screen and Everest Forms screens,
	 * for someone who manages the site.
	 *
	 * @since 3.6.8
	 *
	 * @return bool
	 */
	private static function on_notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return current_user_can( 'manage_options' ) && $screen && ( in_array( $screen->id, evf_get_screen_ids(), true ) || 'plugins' === $screen->id );
	}

	/**
	 * Load the Everest Forms notice styles where the update notice or its follow-up shows.
	 *
	 * @since 3.6.8
	 */
	public static function moved_notice_style() {
		$done = isset( $_GET['evf_ai_adapter'] ) && 'done' === sanitize_key( wp_unslash( $_GET['evf_ai_adapter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.

		if ( ! self::on_notice_screen() || ( ! $done && 'yes' !== get_option( self::MOVED_OPTION ) ) ) {
			return;
		}

		wp_enqueue_style( 'everest-forms-activation', plugins_url( '/assets/css/activation.css', EVF_PLUGIN_FILE ), array(), EVF_VERSION );
		wp_style_add_data( 'everest-forms-activation', 'rtl', 'replace' );
	}

	/**
	 * Install and activate the MCP Adapter from the update notice, then go back to the screen it was on.
	 *
	 * @since 3.6.8
	 */
	public static function install_from_notice() {
		check_admin_referer( 'evf_ai_install_adapter' );

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You cannot install or activate plugins on this site.', 'everest-forms' ) );
		}

		$result = self::install_adapter();
		$back   = wp_get_referer() ? wp_get_referer() : admin_url();

		wp_safe_redirect( add_query_arg( 'evf_ai_adapter', is_wp_error( $result ) ? 'failed' : 'done', remove_query_arg( 'evf_ai_adapter', $back ) ) );
		exit;
	}

	/**
	 * Stop showing the update notice once it is dismissed.
	 *
	 * @since 3.6.8
	 */
	public static function forget_moved() {
		update_option( self::MOVED_OPTION, 'dismissed' );
	}

	/**
	 * The words in the Generate confirmation. Once the AI user exists, only a new password is made.
	 *
	 * @return string
	 */
	private static function consent_text() {
		if ( self::ai_user() ) {
			return __( 'This creates a new application password for the AI user. It is shown once, so copy it right away.', 'everest-forms' );
		}

		return __( 'This creates a user just for the AI, limited to forms and entries, and an application password for it. The password is shown once, so copy it right away.', 'everest-forms' );
	}

	/**
	 * Build the list of generated passwords.
	 *
	 * @return string Escaped markup.
	 */
	private static function connections_html() {
		$user  = self::ai_user();
		$items = self::passwords();
		$head  = '<div class="evf-ai-conn__head"><h4>' . esc_html__( 'Passwords', 'everest-forms' ) . '</h4>';
		$kept  = 'yes' === get_option( self::OLD_SITE_OPTION ) ? ' ' . esc_html__( 'AI apps you connected before this update keep working with their own passwords.', 'everest-forms' ) : '';

		if ( ! $user ) {
			return $head . '</div><p class="evf-ai-conn__empty">' . esc_html__( 'No passwords generated yet.', 'everest-forms' ) . $kept . '</p>';
		}

		$login = '<a class="evf-ai-conn__user" href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->user_login ) . '</a>';

		if ( ! $items ) {
			/* translators: %s: login of the AI user. */
			return $head . '</div><p class="evf-ai-conn__empty">' . sprintf( esc_html__( 'No passwords generated yet. The AI user %s is ready.', 'everest-forms' ), $login ) . $kept . '</p>';
		}

		$html = $head . '<span class="evf-ai-conn__count">' . count( $items ) . '</span>'
			/* translators: %s: login of the AI user. */
			. '<span class="evf-ai-conn__as">' . sprintf( esc_html__( 'signed in as %s', 'everest-forms' ), $login ) . '</span>'
			. '<button type="button" class="evf-ai-link evf-ai-link--danger" id="evf-ai-revoke">' . esc_html__( 'Remove all', 'everest-forms' ) . '</button></div><ul class="evf-ai-conn">';

		foreach ( $items as $item ) {
			$used = empty( $item['last_used'] )
				? __( 'Never used', 'everest-forms' )
				/* translators: %s: how long ago, such as 2 hours. */
				: sprintf( __( 'Last used %s ago', 'everest-forms' ), human_time_diff( (int) $item['last_used'] ) );
			/* translators: 1: how long ago the password was made, 2: when it was last used. */
			$meta = sprintf( __( 'Added %1$s ago · %2$s', 'everest-forms' ), human_time_diff( (int) $item['created'] ), $used );
			/* translators: %s: name of the password. */
			$label = sprintf( __( 'Remove %s', 'everest-forms' ), $item['name'] );
			$html .= '<li><strong>' . esc_html( $item['name'] ) . '</strong><span>' . esc_html( $meta ) . '</span>'
				. '<button type="button" class="evf-ai-iconbtn evf-ai-remove-one" data-uuid="' . esc_attr( $item['uuid'] ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . self::icon( 'trash' ) . '</button></li>';
		}

		return $html . '</ul>';
	}

	/**
	 * Copy icon, and a check mark shown for a moment after copying.
	 *
	 * @return string Fixed markup.
	 */
	private static function copy_icon() {
		return '<svg class="evf-ai-iconbtn__copy" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>'
			. '<svg class="evf-ai-iconbtn__done" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
	}

	/**
	 * A small fixed icon.
	 *
	 * @param string $name One of trash, warning, close or shuffle.
	 * @return string Fixed markup.
	 */
	private static function icon( $name ) {
		$shapes = array(
			'trash'   => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
			'warning' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
			'close'   => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
			'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>',
			'shuffle' => '<polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/>',
		);

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $shapes[ $name ] . '</svg>';
	}

	/**
	 * Data for the settings script.
	 *
	 * @since 3.6.8
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( self::NONCE ),
			'switchId'  => EVF_AI_Access::ENABLED_OPTION,
			'areasId'   => EVF_AI_Access::AREAS_OPTION,
			'changesId' => EVF_AI_Access::CHANGES_OPTION,
			'fieldIds'  => array( EVF_AI_Access::AREAS_OPTION, EVF_AI_Access::CHANGES_OPTION ),
			'showcase'  => EVF_AI_Access::showcase(),
			'locked'    => EVF_AI_Access::locked_areas(),
			'apps'      => self::apps(),
			'asks'      => self::prompts(),
			'copyIcon'  => self::copy_icon(),
			'icons'     => array(
				'warning' => self::icon( 'warning' ),
				'shield'  => self::icon( 'shield' ),
			),
			'consent'   => self::consent_text(),
			'i18n'      => array(
				/* translators: 1: abilities AI apps can use now, 2: all abilities. */
				'abilitiesOn'     => __( '%1$d of %2$d abilities on.', 'everest-forms' ),
				'abilitiesTitle'  => __( 'What AI apps can do', 'everest-forms' ),
				/* translators: 1: areas switched on, 2: all areas. */
				'areasOn'         => __( '%1$d of %2$d areas on', 'everest-forms' ),
				'canMakeChanges'  => __( 'AI apps can make changes', 'everest-forms' ),
				'readOnly'        => __( 'read only', 'everest-forms' ),
				'changeWhere'     => __( 'Change these in the AI Abilities tab', 'everest-forms' ),
				'canSeeChange'    => __( 'Can see and change', 'everest-forms' ),
				'canSee'          => __( 'Can see', 'everest-forms' ),
				'showAction'      => __( 'Show the action', 'everest-forms' ),
				/* translators: %d: number of actions. */
				'showActions'     => __( 'Show the %d actions', 'everest-forms' ),
				'hideAction'      => __( 'Hide the action', 'everest-forms' ),
				/* translators: %d: number of actions. */
				'hideActions'     => __( 'Hide the %d actions', 'everest-forms' ),
				'offAreas'        => __( 'Off:', 'everest-forms' ),
				'offHint'         => __( 'AI apps cannot use these. Turn them on under Enabled Abilities.', 'everest-forms' ),
				'withPro'         => __( 'With Everest Forms Pro', 'everest-forms' ),
				'proAdds'         => __( 'See what they add', 'everest-forms' ),
				'proFeature'      => __( 'More AI abilities', 'everest-forms' ),
				'canRead'         => __( 'Can read', 'everest-forms' ),
				'canChange'       => __( 'Can change', 'everest-forms' ),
				'pro'             => __( 'Pro', 'everest-forms' ),
				'readOnlyNote'    => __( 'Allow changes is off, so AI apps can only look. Nothing on your site can be changed or deleted.', 'everest-forms' ),
				'tabAbilities'    => __( 'AI Abilities', 'everest-forms' ),
				'tabConnect'      => __( 'Connect MCP', 'everest-forms' ),
				'needsOn'         => __( 'Turn on Enable AI Abilities first.', 'everest-forms' ),
				/* translators: %s: name of the AI app. */
				'title'           => __( 'Connect %s through MCP', 'everest-forms' ),
				'manual'          => __( 'Manual setup', 'everest-forms' ),
				'generateTitle'   => __( 'Generate a password?', 'everest-forms' ),
				'generate'        => __( 'Generate', 'everest-forms' ),
				'remove'          => __( 'Remove', 'everest-forms' ),
				'removeAll'       => __( 'Remove all', 'everest-forms' ),
				'continue'        => __( 'Continue', 'everest-forms' ),
				'cancel'          => __( 'Cancel', 'everest-forms' ),
				'copy'            => __( 'Copy', 'everest-forms' ),
				'copied'          => __( 'Copied', 'everest-forms' ),
				'failed'          => __( 'Something went wrong. Try again.', 'everest-forms' ),
				'checking'        => __( 'Checking…', 'everest-forms' ),
				'removed'         => __( 'Removed.', 'everest-forms' ),
				'confirmOne'      => __( 'Remove this password? The app using it stops working until you make a new one.', 'everest-forms' ),
				'confirmAll'      => __( 'Remove every AI password? Apps already connected stop working until you make a new one.', 'everest-forms' ),
				'confirmActivate' => __( 'Activate the MCP Adapter plugin?', 'everest-forms' ),
				'confirmLog'      => __( 'Turn on Enable Log? Everest Forms then writes its logs, including what AI apps read, change and delete.', 'everest-forms' ),
				'logOn'           => __( 'Logging is on.', 'everest-forms' ),
				'confirmInstall'  => __( 'Install the MCP Adapter plugin from WordPress.org and activate it? It is the official plugin from the WordPress project that connects AI apps to your site.', 'everest-forms' ),
			),
		);
	}

	/**
	 * Draw the Connect MCP pane.
	 *
	 * @since 3.6.8
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$checks  = self::checks();
		$summary = self::checks_summary( $checks );
		$user    = self::ai_user();
		?>
		<button type="button" class="evf-ai-abilities-open" id="evf-ai-abilities-open"><?php esc_html_e( 'View abilities', 'everest-forms' ); ?></button>
		<div class="evf-ai-ready" id="evf-ai-ready">
			<button type="button" class="evf-ai-ready__status <?php echo $summary['ok'] ? 'is-ok' : 'is-bad'; ?>" id="evf-ai-ready-status" aria-haspopup="true" aria-expanded="false" aria-controls="evf-ai-ready-pop"><?php echo esc_html( $summary['text'] ); ?></button>
			<div class="evf-ai-ready__pop" id="evf-ai-ready-pop" role="dialog" aria-label="<?php esc_attr_e( 'Site checks', 'everest-forms' ); ?>" hidden>
				<div class="evf-ai-ready__pophead"><strong><?php esc_html_e( 'Site checks', 'everest-forms' ); ?></strong><button type="button" class="button button-small" id="evf-ai-check"><?php esc_html_e( 'Check again', 'everest-forms' ); ?></button></div>
				<ul class="evf-ai-checks" id="evf-ai-checks"><?php echo self::checks_html( $checks ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in checks_html(). ?></ul>
			</div>
		</div>

		<div class="everest-forms-card evf-ai-connect" id="evf-ai-connect">
			<div class="evf-ai-box">
				<div class="evf-ai-box__head">
					<div class="evf-ai-box__title">
						<h4 id="evf-ai-panel-title"></h4>
						<p id="evf-ai-panel-intro"></p>
					</div>
					<div class="evf-ai-apps" role="tablist">
						<?php foreach ( self::apps() as $key => $app ) : ?>
							<button type="button" role="tab" class="evf-ai-apps__tab<?php echo 'claude' === $key ? ' is-active' : ''; ?>" data-app="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $app['label'] ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>

				<?php if ( self::adapter_active() ) : ?>
					<div class="evf-ai-box__actions">
						<button type="button" class="everest-forms-btn everest-forms-btn-primary" id="evf-ai-create"><?php esc_html_e( 'Generate', 'everest-forms' ); ?></button>
						<button type="button" class="evf-ai-link" id="evf-ai-manual-toggle" aria-controls="evf-ai-out"><?php esc_html_e( 'Prefer manual setup?', 'everest-forms' ); ?></button>
					</div>
				<?php else : ?>
					<div class="evf-ai-need" id="evf-ai-need" tabindex="-1">
						<p><?php echo esc_html( self::adapter_need() ); ?></p>
						<?php echo self::adapter_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in adapter_button(). ?>
						<em></em>
					</div>
				<?php endif; ?>

				<div class="evf-ai-out" id="evf-ai-out" hidden>
					<div class="evf-ai-out__head">
						<div class="evf-ai-out__tabs" id="evf-ai-out-tabs" role="tablist"></div>
						<span class="evf-ai-once" id="evf-ai-once" hidden><?php echo self::icon( 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Shown once. Copy it now.', 'everest-forms' ); ?></span>
						<button type="button" class="evf-ai-iconbtn" id="evf-ai-out-close" aria-label="<?php esc_attr_e( 'Close', 'everest-forms' ); ?>" title="<?php esc_attr_e( 'Close', 'everest-forms' ); ?>"><?php echo self::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></button>
					</div>
					<div id="evf-ai-prompts"></div>
					<dl class="evf-ai-manual" id="evf-ai-manual" hidden>
						<dt><?php esc_html_e( 'Server address', 'everest-forms' ); ?></dt>
						<dd><code id="evf-ai-m-endpoint"><?php echo esc_html( self::endpoint() ); ?></code></dd>
						<dt><?php esc_html_e( 'User', 'everest-forms' ); ?></dt>
						<dd><code id="evf-ai-m-user"><?php echo esc_html( $user ? $user->user_login : '-' ); ?></code></dd>
						<dt><?php esc_html_e( 'Application password', 'everest-forms' ); ?></dt>
						<dd><code id="evf-ai-m-pass">-</code> <button type="button" class="evf-ai-iconbtn" id="evf-ai-copy-pass" aria-label="<?php esc_attr_e( 'Copy', 'everest-forms' ); ?>" title="<?php esc_attr_e( 'Copy', 'everest-forms' ); ?>" hidden><?php echo self::copy_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></button></dd>
						<dt><?php esc_html_e( 'How it signs in', 'everest-forms' ); ?></dt>
						<dd><?php esc_html_e( 'HTTP header Authorization: Basic, with the user and the application password.', 'everest-forms' ); ?></dd>
					</dl>
				</div>
			</div>

			<section id="evf-ai-connections"><?php echo self::connections_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in connections_html(). ?></section>

			<p class="evf-ai-try">
				<span class="evf-ai-try__label"><?php esc_html_e( 'Try asking', 'everest-forms' ); ?></span>
				<span class="evf-ai-try__text" id="evf-ai-ask-text"></span>
				<span class="evf-ai-try__actions">
					<button type="button" class="evf-ai-iconbtn" id="evf-ai-ask-next" aria-label="<?php esc_attr_e( 'Show a different question', 'everest-forms' ); ?>" title="<?php esc_attr_e( 'Show a different question', 'everest-forms' ); ?>"><?php echo self::icon( 'shuffle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></button>
					<button type="button" class="evf-ai-iconbtn" id="evf-ai-ask-copy" aria-label="<?php esc_attr_e( 'Copy', 'everest-forms' ); ?>" title="<?php esc_attr_e( 'Copy', 'everest-forms' ); ?>"><?php echo self::copy_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></button>
				</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Check the nonce and that the user manages the site, or end the request.
	 *
	 * @param string $capability Extra capability needed.
	 */
	private static function guard( $capability = 'manage_options' ) {
		check_ajax_referer( self::NONCE, 'security' );

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'everest-forms' ) ), 403 );
		}
	}

	/**
	 * Current checks and passwords, for the page to redraw.
	 *
	 * @return array
	 */
	private static function state() {
		$checks = self::checks();

		return array(
			'checks'      => self::checks_html( $checks ),
			'summary'     => self::checks_summary( $checks ),
			'connections' => self::connections_html(),
			'consent'     => self::consent_text(),
		);
	}

	/**
	 * Make the AI user and a password, and answer with what the AI app needs.
	 */
	public static function ajax_create() {
		self::guard( 'create_users' );

		if ( ! EVF_AI_Access::is_on() ) {
			wp_send_json_error( array( 'message' => __( 'Switch on Enable AI Abilities and save first.', 'everest-forms' ) ), 400 );
		}

		if ( ! self::adapter_active() ) {
			wp_send_json_error( array( 'message' => __( 'Install and activate the MCP Adapter plugin first.', 'everest-forms' ) ), 400 );
		}

		$app    = isset( $_POST['app'] ) ? sanitize_text_field( wp_unslash( $_POST['app'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in self::guard().
		$result = self::create_connection( $app );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result + self::state() );
	}

	/**
	 * Run the checks again.
	 */
	public static function ajax_check() {
		self::guard();

		wp_send_json_success( self::state() );
	}

	/**
	 * Remove one password of the AI user.
	 */
	public static function ajax_remove() {
		self::guard();

		$uuid = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in self::guard().

		if ( '' === $uuid || 0 === self::revoke( $uuid ) ) {
			wp_send_json_error( array( 'message' => __( 'That password was not found. Reload the page to see the current list.', 'everest-forms' ) ), 404 );
		}

		wp_send_json_success( self::state() );
	}

	/**
	 * Remove every password of the AI user.
	 */
	public static function ajax_revoke() {
		self::guard();

		self::revoke( '' );

		wp_send_json_success( self::state() );
	}

	/**
	 * Install or activate the MCP Adapter.
	 */
	public static function ajax_adapter() {
		self::guard( 'activate_plugins' );

		$result = self::install_adapter();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => html_entity_decode( wp_strip_all_tags( $result->get_error_message() ), ENT_QUOTES, get_bloginfo( 'charset' ) ) ), 400 );
		}

		wp_send_json_success( self::state() );
	}

	/**
	 * Switch on the general Enable Log setting, so AI actions are recorded, and run the checks again.
	 *
	 * @since 3.6.8
	 */
	public static function ajax_log() {
		self::guard();

		update_option( 'everest_forms_enable_log', 'yes' );

		wp_send_json_success( self::state() );
	}
}
