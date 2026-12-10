<?php
/**
 * Answers with a JSON-RPC error when PHP dies inside an MCP request (T4).
 *
 * Without this a fatal, an out-of-memory, a timeout, an exit() or a wp_die()
 * inside a tool leaves the client with WordPress's generic error or a dead
 * socket, and agents retry the same call. Two layers:
 *
 * 1. wp_die handlers. WordPress's own fatal-error handler ends in wp_die(),
 *    and shutdown functions registered after it never run once it exits, so
 *    the JSON-RPC answer has to come from the die handler.
 * 2. A shutdown function, for sites that disabled WordPress's fatal handler
 *    and for a tool that called exit().
 *
 * Either way the running call is written to the activity log as "fatal".
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

use MasterAddons\Inc\Mcp\Store\Activity;

defined( 'ABSPATH' ) || exit;

/**
 * Shutdown and wp_die guard for the MCP route.
 */
final class Fatal_Guard {

	const FATAL_TYPES = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/** Bytes held back so the guard can still run after an out-of-memory. */
	const RESERVE_BYTES = 262144;

	/**
	 * Memory reserved at arm time.
	 *
	 * @var string|null
	 */
	private static $reserve = null;

	/**
	 * Whether an answer was already sent.
	 *
	 * @var bool
	 */
	private static $answered = false;

	/**
	 * Installs the guard. Idempotent.
	 *
	 * @return void
	 */
	public static function arm() {
		static $armed = false;
		if ( $armed ) {
			return;
		}
		$armed = true;

		self::$reserve = str_repeat( ' ', self::RESERVE_BYTES );

		add_filter( 'wp_die_json_handler', array( __CLASS__, 'die_handler_callback' ), 99 );
		add_filter( 'wp_die_handler', array( __CLASS__, 'die_handler_callback' ), 99 );
		register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
	}

	/**
	 * Returns our die handler.
	 *
	 * @return callable
	 */
	public static function die_handler_callback() {
		return array( __CLASS__, 'die_handler' );
	}

	/**
	 * wp_die() during an MCP request: answer in JSON-RPC and stop.
	 *
	 * @param string|\WP_Error $message Ignored; may contain HTML or paths.
	 * @param string           $title   Ignored.
	 * @param array            $args    Ignored.
	 * @return void
	 */
	public static function die_handler( $message = '', $title = '', $args = array() ) {
		$error  = error_get_last();
		$reason = ( $error && in_array( $error['type'], self::FATAL_TYPES, true ) ) ? 'fatal' : 'wp_die';
		self::answer( $reason, $error );
		exit;
	}

	/**
	 * Shutdown: answer if PHP died, or a tool ended the request with exit().
	 *
	 * @return void
	 */
	public static function on_shutdown() {
		self::$reserve = null;

		if ( self::$answered ) {
			return;
		}

		$error    = error_get_last();
		$is_fatal = $error && in_array( $error['type'], self::FATAL_TYPES, true );

		if ( $is_fatal ) {
			self::answer( 'fatal', $error );
			return;
		}

		if ( null !== Request_Context::current_call() ) {
			self::answer( 'exit', null );
		}
	}

	/**
	 * Writes the activity row and the JSON-RPC error, once.
	 *
	 * @param string     $reason fatal, wp_die or exit.
	 * @param array|null $error  error_get_last().
	 * @return void
	 */
	private static function answer( $reason, $error ) {
		if ( self::$answered ) {
			return;
		}
		self::$answered = true;
		self::$reserve  = null;

		if ( $error && false !== strpos( (string) $error['message'], 'Allowed memory size' ) ) {
			// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- give the guard room to answer after an OOM.
			@ini_set( 'memory_limit', '-1' );
		}

		$call    = Request_Context::current_call();
		$call_id = $call ? $call['call_id'] : '';

		self::log( $reason, $error, $call );

		$messages = array(
			'fatal'  => 'A PHP fatal error stopped the tool. The site administrator can see the cause on the Activity screen.',
			'wp_die' => 'WordPress stopped the request before the tool finished.',
			'exit'   => 'The tool ended the request before it returned a result.',
		);

		$body = array(
			'jsonrpc' => '2.0',
			'id'      => Request_Context::response_id(),
			'error'   => array(
				'code'    => -32603,
				'message' => $messages[ $reason ],
				'data'    => array(
					'code'    => 'jltma_mcp_' . $reason,
					'call_id' => $call_id,
				),
			),
		);

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		if ( ! headers_sent() ) {
			status_header( 500 );
			header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
			header( 'Cache-Control: no-store' );
		}

		echo wp_json_encode( $body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON body, encoded.
	}

	/**
	 * Records the crash. The message keeps the error text but not the
	 * absolute path, which is reduced to a path inside wp-content.
	 *
	 * @param string     $reason Reason.
	 * @param array|null $error  Error.
	 * @param array|null $call   Running call.
	 * @return void
	 */
	private static function log( $reason, $error, $call ) {
		$detail = array( 'reason' => $reason );
		if ( $error ) {
			$detail['error'] = self::strip_paths( (string) $error['message'] );
			$detail['file']  = self::strip_paths( (string) $error['file'] ) . ':' . (int) $error['line'];
		}

		$row = $call ? $call : array( 'method' => Request_Context::method() );

		$row['status']      = 'fatal';
		$row['error_code']  = 'jltma_mcp_' . $reason;
		$row['detail']      = $detail;
		$row['duration_ms'] = isset( $call['started'] ) ? (int) round( ( microtime( true ) - $call['started'] ) * 1000 ) : 0;
		unset( $row['started'] );

		Activity::write( $row );
	}

	/**
	 * Replaces the install path so no absolute path reaches the log.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function strip_paths( $text ) {
		return str_replace( array( wp_normalize_path( ABSPATH ), ABSPATH ), '', wp_normalize_path( $text ) );
	}
}
