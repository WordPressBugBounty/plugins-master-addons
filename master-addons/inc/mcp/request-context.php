<?php
/**
 * What we know about the MCP HTTP request being served.
 *
 * Captured once, at the door, from the WP_REST_Request. The pipeline uses it
 * to stamp session and call ids on every activity row (T18); the fatal guard
 * uses it to answer with the right JSON-RPC id when PHP dies (T4).
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Per-request state, static because one PHP request serves one HTTP request.
 */
final class Request_Context {

	/**
	 * Credential label of a WordPress cookie session (core checked the nonce).
	 */
	const CREDENTIAL_COOKIE = 'cookie';

	/**
	 * Credential label of any other login (JWT, OAuth, Basic-auth plugins).
	 */
	const CREDENTIAL_OTHER = 'other';

	/**
	 * Mcp-Session-Id header, if it looks like one.
	 *
	 * @var string
	 */
	private static $session_id = '';

	/**
	 * Pending tools/call messages: list of array{id: scalar|null, name: string}.
	 *
	 * @var array
	 */
	private static $pending_calls = array();

	/**
	 * JSON-RPC id of a single, non-batch message.
	 *
	 * @var string|int|null
	 */
	private static $single_id = null;

	/**
	 * JSON-RPC method of a single message.
	 *
	 * @var string
	 */
	private static $method = '';

	/**
	 * How the user authenticated: an app password uuid, or "cookie".
	 *
	 * @var string
	 */
	private static $credential = '';

	/**
	 * The call currently executing, for the fatal guard.
	 *
	 * @var array|null
	 */
	private static $current_call = null;

	/**
	 * Reads ids from the request. Never stores the body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return void
	 */
	public static function capture( \WP_REST_Request $request ) {
		$session            = (string) $request->get_header( 'Mcp-Session-Id' );
		self::$session_id   = self::clean_id( $session );
		self::$pending_calls = array();
		self::$single_id    = null;
		self::$method       = '';

		// Before the body: a DELETE (session end) has none, and the door
		// still needs to know how the caller authenticated.
		self::$credential = self::detect_credential();

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return;
		}

		$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 );
		$messages = $is_batch ? $body : array( $body );

		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || ! isset( $message['method'] ) || ! is_string( $message['method'] ) ) {
				continue;
			}
			$id = isset( $message['id'] ) && ( is_string( $message['id'] ) || is_int( $message['id'] ) ) ? $message['id'] : null;
			if ( ! $is_batch ) {
				self::$single_id = $id;
				self::$method    = substr( sanitize_text_field( $message['method'] ), 0, 32 );
			}
			if ( 'tools/call' === $message['method'] ) {
				$name                  = isset( $message['params']['name'] ) && is_string( $message['params']['name'] ) ? $message['params']['name'] : '';
				self::$pending_calls[] = array(
					'id'   => $id,
					'name' => $name,
				);
			}
		}
	}

	/**
	 * Session id, or empty.
	 *
	 * @return string
	 */
	public static function session_id() {
		return self::$session_id;
	}

	/**
	 * JSON-RPC method of a single message.
	 *
	 * @return string
	 */
	public static function method() {
		return self::$method;
	}

	/**
	 * Credential label: an Application Password uuid, CREDENTIAL_COOKIE or
	 * CREDENTIAL_OTHER.
	 *
	 * @return string
	 */
	public static function credential() {
		return self::$credential;
	}

	/**
	 * How the current request authenticated. A cookie session only counts
	 * when core validated the auth cookie for this REST request
	 * ($wp_rest_auth_cookie), because only then does core enforce the REST
	 * nonce. Any other login is CREDENTIAL_OTHER.
	 *
	 * @return string
	 */
	private static function detect_credential() {
		$app_password = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : null;
		if ( $app_password ) {
			return (string) $app_password;
		}
		if ( isset( $GLOBALS['wp_rest_auth_cookie'] ) && true === $GLOBALS['wp_rest_auth_cookie'] ) {
			return self::CREDENTIAL_COOKIE;
		}
		return self::CREDENTIAL_OTHER;
	}

	/**
	 * Takes the JSON-RPC id for the next execution of a tool.
	 *
	 * @param string $tool_name MCP tool name.
	 * @return string
	 */
	public static function take_rpc_id( $tool_name ) {
		foreach ( self::$pending_calls as $index => $call ) {
			if ( $call['name'] === $tool_name ) {
				unset( self::$pending_calls[ $index ] );
				return null === $call['id'] ? '' : (string) $call['id'];
			}
		}
		return null === self::$single_id ? '' : (string) self::$single_id;
	}

	/**
	 * Marks a tool as running.
	 *
	 * @param array $call Activity fields of the running call.
	 * @return void
	 */
	public static function begin_call( array $call ) {
		self::$current_call = $call;
	}

	/**
	 * Marks the running tool as finished.
	 *
	 * @return void
	 */
	public static function end_call() {
		self::$current_call = null;
	}

	/**
	 * The call that was running, if PHP died inside it.
	 *
	 * @return array|null
	 */
	public static function current_call() {
		return self::$current_call;
	}

	/**
	 * The id to answer with when the whole request fails.
	 *
	 * @return string|int|null
	 */
	public static function response_id() {
		if ( null !== self::$current_call && '' !== self::$current_call['rpc_id'] ) {
			return self::$current_call['rpc_id'];
		}
		return self::$single_id;
	}

	/**
	 * Resets state. Tests use it.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$session_id    = '';
		self::$pending_calls = array();
		self::$single_id     = null;
		self::$method        = '';
		self::$credential    = '';
		self::$current_call  = null;
	}

	/**
	 * Keeps only id-shaped strings.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function clean_id( $value ) {
		return (string) preg_replace( '/[^A-Za-z0-9\-_.]/', '', substr( $value, 0, 64 ) );
	}
}
