<?php
/**
 * Adapter error handler: the message only, to the debug log, only when the
 * site has asked for one. The adapter's context arrays can carry exception
 * text and tool arguments, so they are never written.
 *
 * Loaded only after load_vendor(), because it implements a prefixed interface.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

use MasterAddons\Vendor\WP\MCP\Infrastructure\ErrorHandling\Contracts\McpErrorHandlerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Writes adapter errors to the PHP error log when WP_DEBUG_LOG is on.
 */
final class Error_Handler implements McpErrorHandlerInterface {

	/**
	 * Logs one adapter message.
	 *
	 * @param string $message Message.
	 * @param array  $context Ignored on purpose.
	 * @param string $type    Severity.
	 * @return void
	 */
	public function log( string $message, array $context = array(), string $type = 'error' ): void {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- opt-in debug logging.
		error_log( sprintf( '[Master Addons MCP] %s: %s', sanitize_key( $type ), Store\Redactor::redact_text( $message ) ) );
	}
}
