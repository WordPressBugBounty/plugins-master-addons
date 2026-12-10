<?php
/**
 * MCP module entry point.
 *
 * What runs on a normal page load (design R2): this class is autoloaded and
 * boot() adds four hooks. No option is read, the vendored adapter is not
 * loaded and no ability is registered. The adapter, the tool store and the
 * abilities are only touched when the request is for our MCP route and the
 * module has been turned on by an administrator (T17).
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

use MasterAddons\Inc\Mcp\Admin\Admin_Rest;
use MasterAddons\Inc\Mcp\Store\Activity;
use MasterAddons\Inc\Mcp\Store\Clients;
use MasterAddons\Inc\Mcp\Store\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the MCP module.
 */
final class Module {

	/** REST namespace of our MCP server. Never the adapter's default. */
	const REST_NAMESPACE = 'jltma-mcp/v1';

	/** Route inside the namespace. */
	const ROUTE = 'mcp';

	/** Server id handed to the adapter. */
	const SERVER_ID = 'jltma-mcp-server';

	/** Abilities API floor (design §4.8). */
	const MIN_WP = '6.9';

	/** Cron hook that prunes the activity log. */
	const PRUNE_HOOK = 'jltma_mcp_prune_activity';

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Adds the module's hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Admin screens' REST routes. Fires only on REST requests.
		add_action( 'rest_api_init', array( Admin_Rest::class, 'register_routes' ) );

		// An MCP credential (Application Password made by our screen) only
		// authenticates on the MCP route. Fires only when a password is checked.
		add_action( 'wp_authenticate_application_password_errors', array( Clients::class, 'enforce_scope' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( Clients::class, 'enforce_route' ), 5, 3 );

		add_action( self::PRUNE_HOOK, array( Activity::class, 'prune' ) );

		if ( ! self::is_supported() ) {
			return;
		}

		if ( self::is_mcp_request() && Settings::is_enabled() ) {
			Server::prepare();
		}

		if ( is_admin() ) {
			add_action( 'admin_init', array( Install::class, 'maybe_upgrade' ) );
		}
	}

	/**
	 * Whether this site can run the MCP server at all.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return '' === self::unsupported_reason();
	}

	/**
	 * Why the server cannot run here, in words an administrator can act on.
	 *
	 * @return string Empty when supported.
	 */
	public static function unsupported_reason() {
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			return __( 'The MCP server needs PHP 7.4 or newer.', 'master-addons' );
		}
		if ( ! function_exists( 'wp_register_ability' ) || version_compare( get_bloginfo( 'version' ), self::MIN_WP, '<' ) ) {
			/* translators: %s: WordPress version. */
			return sprintf( __( 'The MCP server needs WordPress %s or newer, which ships the Abilities API.', 'master-addons' ), self::MIN_WP );
		}
		return '';
	}

	/**
	 * Whether the current HTTP request targets our MCP route.
	 *
	 * Works before parse_request, from the raw request, so the decision can be
	 * made at plugin load. Handles pretty permalinks, subdirectory installs and
	 * the ?rest_route= form used by plain permalinks.
	 *
	 * @return bool
	 */
	public static function is_mcp_request() {
		static $result = null;
		if ( null !== $result ) {
			return $result;
		}

		$route = '/' . self::REST_NAMESPACE . '/' . self::ROUTE;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, no state change.
		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$requested = untrailingslashit( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) );
			$result    = ( $requested === $route );
			return $result;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri ) {
			$result = false;
			return $result;
		}

		$path   = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path   = untrailingslashit( rawurldecode( $path ) );
		$suffix = '/' . rest_get_url_prefix() . $route;
		$result = ( substr( $path, -strlen( $suffix ) ) === $suffix );

		return $result;
	}

	/**
	 * The public MCP endpoint URL.
	 *
	 * @return string
	 */
	public static function endpoint_url() {
		return rest_url( self::REST_NAMESPACE . '/' . self::ROUTE );
	}

	/**
	 * A site-derived server alias: jltma-<host>-<path>. Keeps live, staging
	 * and local apart in one client config (design §8).
	 *
	 * @return string
	 */
	public static function server_alias() {
		$parts = wp_parse_url( home_url() );
		$host  = isset( $parts['host'] ) ? $parts['host'] : 'site';
		$path  = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		$alias = 'jltma-' . $host . ( '' !== $path ? '-' . $path : '' );
		$alias = strtolower( (string) preg_replace( '/[^a-zA-Z0-9]+/', '-', $alias ) );
		return trim( $alias, '-' );
	}

	/**
	 * Schedules the daily prune. Called when the module is turned on.
	 *
	 * @return void
	 */
	public static function schedule_prune() {
		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	/**
	 * Removes the daily prune.
	 *
	 * @return void
	 */
	public static function unschedule_prune() {
		wp_clear_scheduled_hook( self::PRUNE_HOOK );
	}
}
