<?php
/**
 * Adapter observability handler. Writes one activity row per initialize, so a
 * client connecting shows up on the Activity screen with its name and the
 * session it was given. Tool calls are logged by the pipeline, which knows
 * more about them.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

use MasterAddons\Inc\Mcp\Store\Activity;
use MasterAddons\Vendor\WP\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Logs client connections.
 */
final class Observability implements McpObservabilityHandlerInterface {

	/**
	 * Receives adapter events.
	 *
	 * @param string     $event       Event name.
	 * @param array      $tags        Tags.
	 * @param float|null $duration_ms Duration.
	 * @return void
	 */
	public function record_event( string $event, array $tags = array(), ?float $duration_ms = null ): void {
		if ( 'mcp.request' !== $event || ! isset( $tags['method'] ) || 'initialize' !== $tags['method'] ) {
			return;
		}

		$client  = isset( $tags['params']['client_name'] ) && is_string( $tags['params']['client_name'] ) ? $tags['params']['client_name'] : '';
		$session = isset( $tags['new_session_id'] ) && is_string( $tags['new_session_id'] ) ? $tags['new_session_id'] : Request_Context::session_id();
		$version = isset( $tags['params']['protocolVersion'] ) && is_string( $tags['params']['protocolVersion'] ) ? $tags['params']['protocolVersion'] : '';

		$ok = isset( $tags['status'] ) && 'success' === $tags['status'];
		if ( $ok && ! Settings::get( 'first_success_at' ) ) {
			Settings::update( array( 'first_success_at' => time() ) );
		}

		// Sessions are capped per user, rows were not: a loop of handshakes
		// would grow the table at the HTTP rate.
		if ( ! Rate_Limiter::may_log_initialize( get_current_user_id() ) ) {
			return;
		}

		Activity::write(
			array(
				'method'      => 'initialize',
				'session_id'  => $session,
				'rpc_id'      => isset( $tags['request_id'] ) && is_scalar( $tags['request_id'] ) ? (string) $tags['request_id'] : '',
				'user_id'     => get_current_user_id(),
				'client'      => $client,
				'status'      => $ok ? 'ok' : 'error',
				'duration_ms' => null === $duration_ms ? 0 : (int) round( $duration_ms ),
				'detail'      => array( 'protocol_version' => $version ),
			)
		);
	}
}
