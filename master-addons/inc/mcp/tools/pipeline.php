<?php
/**
 * Every tool call runs through here: capability, storage health, rate limit,
 * audit, execution, logging. One error idiom: tools return WP_Error with a
 * named jltma_mcp_* code; the adapter turns it into an MCP error result.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Tools;

use MasterAddons\Inc\Mcp\Rate_Limiter;
use MasterAddons\Inc\Mcp\Request_Context;
use MasterAddons\Inc\Mcp\Settings;
use MasterAddons\Inc\Mcp\Store\Activity;
use MasterAddons\Inc\Mcp\Store\Install;
use MasterAddons\Vendor\WP\MCP\Transport\Infrastructure\SessionManager;

defined( 'ABSPATH' ) || exit;

/**
 * Runs tools.
 */
final class Pipeline {

	/**
	 * Permission callback of every ability: the tool's own capability.
	 * Object-level checks happen inside the tool.
	 *
	 * @param array $definition Definition.
	 * @param mixed $input      Input.
	 * @return true|\WP_Error
	 */
	public static function permit( array $definition, $input = null ) {
		$definition = self::resolve( $definition );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		if ( current_user_can( $definition['capability'] ) ) {
			return true;
		}

		Activity::write_refusal(
			array(
				'method'     => 'tools/call',
				'tool'       => $definition['tool_name'],
				'error_code' => 'jltma_mcp_forbidden',
				'client'     => self::client_name(),
			)
		);

		return new \WP_Error(
			'jltma_mcp_forbidden',
			/* translators: 1: tool name, 2: capability. */
			sprintf( __( 'You are not allowed to use %1$s. It needs the "%2$s" capability.', 'master-addons' ), $definition['tool_name'], $definition['capability'] )
		);
	}

	/**
	 * Execute callback of every ability.
	 *
	 * @param array $definition Definition.
	 * @param mixed $input      Validated input.
	 * @return mixed|\WP_Error
	 */
	public static function run( array $definition, $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$started = microtime( true );

		$call = array(
			'method'  => 'tools/call',
			'tool'    => $definition['tool_name'],
			'call_id' => wp_generate_uuid4(),
			'rpc_id'  => Request_Context::take_rpc_id( $definition['tool_name'] ),
			'client'  => self::client_name(),
			'user_id' => get_current_user_id(),
			'started' => $started,
		);

		// T1: a missing table is named as such, never as an auth failure.
		$health = Install::health();
		if ( ! $health['ok'] ) {
			return new \WP_Error( 'jltma_mcp_storage_missing', $health['message'] . ' ' . __( 'Open Master Addons → MCP → Troubleshoot.', 'master-addons' ) );
		}

		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			// Over the limit, the log is capped too: otherwise every refused
			// call still adds a row and the table grows at the HTTP rate.
			$row                = self::row( $call, $input );
			$row['error_code']  = $limited->get_error_code();
			$row['duration_ms'] = self::ms( $started );
			Activity::write_refusal( $row );
			return $limited;
		}

		// The definition handed in comes from a stored option. Run what the
		// live provider defines under that name, never what the option says.
		$definition = self::resolve( $definition );
		if ( is_wp_error( $definition ) ) {
			self::log( $call, 'error', $definition->get_error_code(), $input );
			return $definition;
		}
		$callable = array( $definition['provider'], $definition['method'] );

		// T5: a locked-group tool writes its audit row first, and does not run
		// when that write fails.
		$audit_id = 0;
		if ( $definition['locked'] ) {
			$audit_id = Activity::write( array_merge( self::row( $call, $input ), array( 'status' => 'started' ) ) );
			if ( ! $audit_id ) {
				return new \WP_Error( 'jltma_mcp_audit_unavailable', __( 'This tool did not run because its activity record could not be written.', 'master-addons' ) );
			}
		}

		Request_Context::begin_call( array_merge( self::row( $call, $input ), array( 'started' => $started ) ) );

		try {
			$result = call_user_func( $callable, $input );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'jltma_mcp_tool_failed', __( 'The tool failed with an internal error. The site administrator can see the cause on the Activity screen.', 'master-addons' ), array( 'exception' => get_class( $e ) . ': ' . str_replace( ABSPATH, '', $e->getMessage() ) ) );
		}

		Request_Context::end_call();

		$status = is_wp_error( $result ) ? 'error' : 'ok';
		$code   = is_wp_error( $result ) ? $result->get_error_code() : '';
		$extra  = is_wp_error( $result ) ? array( 'message' => $result->get_error_message(), 'data' => $result->get_error_data() ) : array( 'result_bytes' => strlen( (string) wp_json_encode( $result ) ) );

		if ( $audit_id ) {
			Activity::finish(
				$audit_id,
				array(
					'status'      => $status,
					'error_code'  => $code,
					'duration_ms' => self::ms( $started ),
					'detail'      => array_merge( array( 'args' => $input ), $extra ),
				)
			);
		} else {
			self::log( $call, $status, $code, $input, $extra );
		}

		if ( 'ok' === $status && ! Settings::get( 'first_success_at' ) ) {
			Settings::update( array( 'first_success_at' => time() ) );
		}

		// Strip internal exception text before it reaches the client.
		if ( is_wp_error( $result ) && 'jltma_mcp_tool_failed' === $code ) {
			return new \WP_Error( $code, $result->get_error_message() );
		}
		return $result;
	}

	/**
	 * Per-user calls per minute.
	 *
	 * @return true|\WP_Error
	 */
	private static function rate_limit() {
		$limit = (int) Settings::get( 'rate_per_minute' );
		if ( Rate_Limiter::hit( get_current_user_id(), 'call' ) > $limit ) {
			/* translators: %d: calls per minute. */
			return new \WP_Error( 'jltma_mcp_rate_limited', sprintf( __( 'Too many tool calls. The limit is %d per minute; wait a minute and retry.', 'master-addons' ), $limit ) );
		}
		return true;
	}

	/**
	 * The live definition of a tool: what a registered provider defines under
	 * this name now. Capability, locked flag, provider and method all come
	 * from there; a stored definition that disagrees is refused, so whoever
	 * can write the store option cannot point a tool at another method.
	 *
	 * @param array $definition Definition, usually from the store.
	 * @return array|\WP_Error
	 */
	private static function resolve( array $definition ) {
		$name = isset( $definition['name'] ) && is_string( $definition['name'] ) ? $definition['name'] : '';
		$live = '' === $name ? null : Tool_Registry::live( $name );

		$unavailable = new \WP_Error( 'jltma_mcp_tool_unavailable', __( 'This tool is not available. Open Master Addons → MCP → Troubleshoot.', 'master-addons' ) );
		if ( null === $live ) {
			return $unavailable;
		}
		foreach ( array( 'provider', 'method', 'capability', 'locked' ) as $key ) {
			if ( isset( $definition[ $key ] ) && $definition[ $key ] !== $live[ $key ] ) {
				return $unavailable;
			}
		}
		if ( ! preg_match( '/^[a-z_][a-z0-9_]*$/i', (string) $live['method'] ) || ! is_callable( array( $live['provider'], $live['method'] ) ) ) {
			return $unavailable;
		}
		return $live;
	}

	/**
	 * Writes the row for a finished call.
	 *
	 * @param array  $call   Call fields.
	 * @param string $status Status.
	 * @param string $code   Error code.
	 * @param array  $input  Arguments.
	 * @param array  $extra  Extra detail.
	 * @return void
	 */
	private static function log( array $call, $status, $code, array $input, array $extra = array() ) {
		$row                = self::row( $call, $input );
		$row['status']      = $status;
		$row['error_code']  = $code;
		$row['duration_ms'] = self::ms( $call['started'] );
		$row['detail']      = array_merge( $row['detail'], $extra );
		Activity::write( $row );
	}

	/**
	 * The activity fields of a call.
	 *
	 * @param array $call  Call.
	 * @param array $input Arguments.
	 * @return array
	 */
	private static function row( array $call, array $input ) {
		$row = $call;
		unset( $row['started'] );
		$row['detail'] = array( 'args' => $input );
		return $row;
	}

	/**
	 * Milliseconds since $started.
	 *
	 * @param float $started Start.
	 * @return int
	 */
	private static function ms( $started ) {
		return (int) round( ( microtime( true ) - $started ) * 1000 );
	}

	/**
	 * The client name the session was opened with, from the adapter's session.
	 *
	 * @return string
	 */
	private static function client_name() {
		$session_id = Request_Context::session_id();
		if ( '' === $session_id || ! class_exists( SessionManager::class ) ) {
			return '';
		}
		$session = SessionManager::get_session( get_current_user_id(), $session_id );
		if ( ! is_array( $session ) || ! isset( $session['client_params']['clientInfo']['name'] ) ) {
			return '';
		}
		$name    = (string) $session['client_params']['clientInfo']['name'];
		$version = isset( $session['client_params']['clientInfo']['version'] ) ? ' ' . (string) $session['client_params']['clientInfo']['version'] : '';
		return $name . $version;
	}
}
