<?php
/**
 * The single entry point for the vendored MCP adapter.
 *
 * inc/mcp/vendor is wordpress/mcp-adapter 0.6.1 and wordpress/php-mcp-schema,
 * prefixed by php-scoper under MasterAddons\Vendor\ (design T21). Rebuild it with
 * `composer scope`; never edit it by hand.
 *
 * Included by MasterAddons\Inc\Mcp\Server::prepare(), on a request for our MCP
 * route only, and by the MCP admin REST routes (design R2/R5). Never on a
 * normal front-end request. Loading the classes is cheap, but
 * McpAdapter::instance() hooks rest_api_init, so the caller owns that decision.
 *
 * Do not load the adapter's own mcp-adapter.php: it is not shipped, because it
 * define()s the global WP_MCP_DIR / WP_MCP_VERSION constants that other plugins
 * bundling the adapter also define.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the autoloader for the prefixed adapter, once.
 *
 * @return bool True when the prefixed adapter classes can be autoloaded. False
 *              means inc/mcp/vendor is missing or broken; the caller must surface
 *              that (Troubleshoot screen), not boot the MCP server.
 */
function load_vendor(): bool {
	static $loaded = null;

	if ( null !== $loaded ) {
		return $loaded;
	}

	$autoload = __DIR__ . '/vendor/autoload.php';

	if ( ! is_readable( $autoload ) ) {
		$loaded = false;
		return $loaded;
	}

	require_once $autoload;

	$loaded = class_exists( 'MasterAddons\\Vendor\\WP\\MCP\\Core\\McpAdapter' );

	return $loaded;
}
