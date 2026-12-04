<?php
/**
 * Record of what AI apps did on the site, written to the plugin's own log.
 *
 * @package EverestForms\Abilities
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes one log line for every AI action and hands each entry to a hook. Only the facts needed to answer who, what
 * and how it went are kept: the user, the AI app, the ability, the outcome, the ids it touched and how many items it
 * returned. Form content, entry values and other input are never written.
 */
class EVF_AI_Activity {

	/**
	 * Log source, as listed in Tools, Logs. Like every plugin log, it is written only while Enable Log is on.
	 */
	const SOURCE = 'everest-forms-ai';

	/**
	 * The id of the AI request being served.
	 *
	 * @var string
	 */
	private static $request_id = '';

	/**
	 * The id of this AI request. It is written to the log and added to an error, so one request can be followed from
	 * the AI app to the log.
	 *
	 * @since 3.6.8
	 *
	 * @return string
	 */
	public static function request_id() {
		if ( '' === self::$request_id ) {
			self::$request_id = wp_generate_uuid4();
		}

		return self::$request_id;
	}

	/**
	 * Add the request id to an error, so the AI app can quote it.
	 *
	 * @since 3.6.8
	 *
	 * @param mixed $result What an ability or a permission check returned.
	 * @return mixed The same result.
	 */
	public static function tag_error( $result ) {
		if ( is_wp_error( $result ) ) {
			$data               = $result->get_error_data();
			$data               = is_array( $data ) ? $data : array();
			$data['request_id'] = self::request_id();

			$result->add_data( $data );
		}

		return $result;
	}

	/**
	 * Wrap a permission check so a refused call is recorded.
	 *
	 * @since 3.6.8
	 *
	 * @param string   $name     Ability name.
	 * @param string   $level    Ability level: read, write or delete.
	 * @param callable $callback Permission check.
	 * @return callable
	 */
	public static function wrap_permission( $name, $level, $callback ) {
		return function ( $input = null ) use ( $name, $level, $callback ) {
			$result = call_user_func( $callback, $input );

			if ( is_wp_error( $result ) || ! $result ) {
				self::record(
					array(
						'ability' => $name,
						'level'   => $level,
						'outcome' => 'refused',
						'code'    => is_wp_error( $result ) ? $result->get_error_code() : 'forbidden',
						'targets' => self::targets( $input ),
					)
				);
			}

			return self::tag_error( $result );
		};
	}

	/**
	 * Wrap an ability so every run is recorded, with how it went and how long it took.
	 *
	 * @since 3.6.8
	 *
	 * @param string   $name     Ability name.
	 * @param string   $level    Ability level: read, write or delete.
	 * @param callable $callback What the ability runs.
	 * @return callable
	 */
	public static function wrap_execute( $name, $level, $callback ) {
		return function ( $input = null ) use ( $name, $level, $callback ) {
			$start = microtime( true );

			try {
				$result = call_user_func( $callback, $input );
			} catch ( Throwable $error ) { // phpcs:ignore PHPCompatibility.Interfaces.NewInterfaces.throwableFound -- The plugin requires PHP 7.2.
				self::record(
					array(
						'ability'     => $name,
						'level'       => $level,
						'outcome'     => 'error',
						'code'        => 'exception',
						'targets'     => self::targets( $input ),
						'duration_ms' => self::since( $start ),
					)
				);

				throw $error;
			}

			self::record(
				array(
					'ability'     => $name,
					'level'       => $level,
					'targets'     => self::targets( $input ),
					'duration_ms' => self::since( $start ),
				) + self::describe( $result )
			);

			return self::tag_error( $result );
		};
	}

	/**
	 * Write one log line and pass the entry to the hook. Never stops the ability.
	 *
	 * @since 3.6.8
	 *
	 * @param array $entry Ability, level, outcome, code, targets, items, duration_ms and the HTTP status of an error.
	 */
	public static function record( $entry ) {
		$level   = isset( $entry['level'] ) ? $entry['level'] : '';
		$outcome = isset( $entry['outcome'] ) ? $entry['outcome'] : '';
		$row     = array(
			'user_id'     => (int) get_current_user_id(),
			'app'         => self::app_name(),
			'ability'     => substr( sanitize_text_field( isset( $entry['ability'] ) ? (string) $entry['ability'] : '' ), 0, 100 ),
			'level'       => in_array( $level, array( 'write', 'delete' ), true ) ? $level : 'read',
			'outcome'     => in_array( $outcome, array( 'refused', 'error' ), true ) ? $outcome : 'success',
			'code'        => substr( sanitize_key( isset( $entry['code'] ) ? (string) $entry['code'] : '' ), 0, 100 ),
			'targets'     => substr( isset( $entry['targets'] ) ? (string) $entry['targets'] : '', 0, 255 ),
			'items'       => isset( $entry['items'] ) ? (int) $entry['items'] : null,
			'duration_ms' => isset( $entry['duration_ms'] ) ? (int) $entry['duration_ms'] : 0,
			'request_id'  => self::request_id(),
		);

		if ( function_exists( 'evf_get_logger' ) ) {
			// A mistake the AI can fix, such as an unknown id, is a warning. Only a real fault is an error.
			$client = isset( $entry['status'] ) && $entry['status'] >= 400 && $entry['status'] < 500;
			$method = 'refused' === $row['outcome'] || ( 'error' === $row['outcome'] && $client ) ? 'warning' : ( 'error' === $row['outcome'] ? 'error' : 'info' );

			evf_get_logger()->{ $method }( self::line( $row ), array( 'source' => self::SOURCE ) );
		}

		/**
		 * Fires after an AI action is recorded, so an activity log plugin can pick it up.
		 *
		 * @since 3.6.8
		 *
		 * @param array $row user_id, app, ability, level, outcome, code, targets (ids), items, duration_ms and request_id.
		 *                   It holds no form content or entry values.
		 */
		do_action( 'everest_forms_ai_activity_logged', $row );
	}

	/**
	 * Build the log line for an entry.
	 *
	 * @param array $row The entry.
	 * @return string
	 */
	private static function line( $row ) {
		$details = array_filter(
			array(
				$row['outcome'],
				$row['code'],
				$row['targets'],
				null === $row['items'] ? '' : $row['items'] . ' items',
				$row['duration_ms'] . ' ms',
				'request ' . $row['request_id'],
			),
			'strlen'
		);

		return sprintf(
			'AI [%1$s] %2$s by %3$s%4$s: %5$s',
			strtoupper( $row['level'] ),
			$row['ability'],
			self::who( $row['user_id'] ),
			'' === $row['app'] ? '' : ' via ' . $row['app'],
			implode( ', ', $details )
		);
	}

	/**
	 * Name the account the AI app signed in with: its username with its ID, since a username can change later.
	 *
	 * @param int $user_id User ID.
	 * @return string For example `evf-ai-assistant (user #7)`, or `user 7` when the user cannot be read.
	 */
	private static function who( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;

		return $user ? sprintf( '%s (user #%d)', sanitize_user( $user->user_login, true ), $user_id ) : 'user ' . (int) $user_id;
	}

	/**
	 * Work out the outcome of a finished run.
	 *
	 * @param mixed $result What the ability returned.
	 * @return array outcome, code, status and items.
	 */
	private static function describe( $result ) {
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();

			return array(
				'outcome' => 'error',
				'code'    => $result->get_error_code(),
				'status'  => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0,
			);
		}

		if ( is_array( $result ) && ! empty( $result['dry_run'] ) ) {
			return array( 'code' => 'dry_run' );
		}

		if ( is_array( $result ) && isset( $result['items'] ) && is_array( $result['items'] ) ) {
			return array( 'items' => count( $result['items'] ) );
		}

		return is_array( $result ) && array_values( $result ) === $result ? array( 'items' => count( $result ) ) : array();
	}

	/**
	 * Collect the record ids an ability was asked about. Names, values and other input are left out.
	 *
	 * @param mixed $input Input of the ability.
	 * @return string Ids as `key:number`, separated by commas.
	 */
	private static function targets( $input ) {
		$ids = array();

		foreach ( is_array( $input ) ? $input : array() as $key => $value ) {
			$key = (string) $key;

			if ( ( 'id' === $key || '_id' === substr( $key, -3 ) ) && is_int( $value ) && $value > 0 ) {
				$ids[] = $key . ':' . $value;
			} elseif ( '_ids' === substr( $key, -4 ) && is_array( $value ) ) {
				$ids[] = $key . ':' . implode( '|', array_filter( array_map( 'absint', $value ) ) );
			}
		}

		return implode( ',', $ids );
	}

	/**
	 * Milliseconds since a start time.
	 *
	 * @param float $start Result of microtime( true ).
	 * @return int
	 */
	private static function since( $start ) {
		return (int) round( ( microtime( true ) - $start ) * 1000 );
	}

	/**
	 * Get the name of the AI app, which is the name the admin gave its application password.
	 *
	 * @since 3.6.8
	 *
	 * @return string Empty when the call did not come through an application password.
	 */
	public static function app_name() {
		if ( ! function_exists( 'rest_get_authenticated_app_password' ) || ! class_exists( 'WP_Application_Passwords' ) ) {
			return '';
		}

		$uuid = rest_get_authenticated_app_password();

		foreach ( $uuid ? WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) : array() as $item ) {
			if ( isset( $item['uuid'], $item['name'] ) && $uuid === $item['uuid'] ) {
				return substr( sanitize_text_field( $item['name'] ), 0, 100 );
			}
		}

		return '';
	}
}
