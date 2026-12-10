<?php
/**
 * REST routes behind the MCP admin screens, under master-addons/v1/mcp.
 *
 * Every route needs manage_options and a cookie session: core enforces the
 * wp_rest nonce on cookie auth, and an Application Password is refused here,
 * so a leaked key can never mint new keys or turn the server on.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Admin;

use MasterAddons\Inc\Mcp\Module;
use MasterAddons\Inc\Mcp\Settings;
use MasterAddons\Inc\Mcp\Store\Activity;
use MasterAddons\Inc\Mcp\Store\Clients;
use MasterAddons\Inc\Mcp\Store\Install;
use MasterAddons\Inc\Mcp\Tools\Tool_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Admin REST controller.
 */
final class Admin_Rest {

	const NAMESPACE_V1 = 'master-addons/v1';

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$admin = array( __CLASS__, 'can_manage' );

		$routes = array(
			'/mcp/state'              => array( 'GET', 'get_state', array() ),
			'/mcp/settings'           => array( 'POST', 'save_settings', self::settings_args() ),
			'/mcp/clients'            => array(
				array( 'GET', 'list_clients', array() ),
				array( 'POST', 'create_client', array( 'label' => array( 'type' => 'string', 'required' => true, 'maxLength' => Clients::MAX_LABEL, 'sanitize_callback' => 'sanitize_text_field' ) ) ),
			),
			'/mcp/clients/revoke-all' => array( 'POST', 'revoke_all', array() ),
			'/mcp/clients/(?P<uuid>[a-f0-9\-]{36})' => array( 'DELETE', 'revoke_client', array() ),
			'/mcp/activity'           => array( 'GET', 'list_activity', self::activity_args() ),
			'/mcp/troubleshoot'       => array( 'GET', 'troubleshoot', array() ),
			'/mcp/repair'             => array( 'POST', 'repair', array() ),
		);

		foreach ( $routes as $route => $spec ) {
			$endpoints = is_array( $spec[0] ) ? $spec : array( $spec );
			$args      = array();
			foreach ( $endpoints as $endpoint ) {
				$args[] = array(
					'methods'             => $endpoint[0],
					'callback'            => array( __CLASS__, $endpoint[1] ),
					'permission_callback' => $admin,
					'args'                => $endpoint[2],
				);
			}
			register_rest_route( self::NAMESPACE_V1, $route, $args );
		}
	}

	/**
	 * Permission: administrators, over a cookie session only.
	 *
	 * @return bool|\WP_Error
	 */
	public static function can_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			return new \WP_Error( 'jltma_mcp_cookie_only', __( 'MCP settings can only be changed from wp-admin.', 'master-addons' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET state: everything the Connection, Security and API endpoints
	 * screens show.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_state() {
		return self::response( self::state() );
	}

	/**
	 * The state payload.
	 *
	 * @return array
	 */
	public static function state() {
		$supported = Module::is_supported();
		$versions  = array( '2025-11-25', '2025-06-18', '2024-11-05' );

		if ( $supported ) {
			require_once JLTMA_PATH . 'inc/mcp/bootstrap.php';
			if ( \MasterAddons\Inc\Mcp\load_vendor() ) {
				$versions = \MasterAddons\Vendor\WP\MCP\Core\McpVersionNegotiator::SUPPORTED_PROTOCOL_VERSIONS;
			}
		}

		$settings = Settings::all();
		$user     = wp_get_current_user();

		return array(
			'supported'               => $supported,
			'unsupported_reason'      => Module::unsupported_reason(),
			'enabled'                 => $settings['enabled'],
			'settings'                => array(
				'door'            => $settings['door'],
				'rate_per_minute' => $settings['rate_per_minute'],
				'retention_days'  => $settings['retention_days'],
			),
			'enabled_at'              => $settings['enabled_at'],
			'first_success_at'        => $settings['first_success_at'],
			'endpoint_url'            => Module::endpoint_url(),
			'server_alias'            => Module::server_alias(),
			'protocol_versions'       => array_values( $versions ),
			'https'                   => wp_is_using_https(),
			'app_passwords_available' => wp_is_application_passwords_available(),
			'pretty_permalinks'       => '' !== (string) get_option( 'permalink_structure' ),
			'current_user'            => array(
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
			),
			'clients_count'           => $supported ? count( Clients::all() ) : 0,
			'health'                  => $settings['enabled'] ? Install::health() : null,
			'tools'                   => $supported ? Tool_Registry::catalog() : array(),
		);
	}

	/**
	 * POST settings. Turning on installs storage first and refuses when it
	 * cannot be created, so an unlogged server never runs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_settings( \WP_REST_Request $request ) {
		$changes = array();
		foreach ( array( 'door', 'rate_per_minute', 'retention_days' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}

		$enabled = $request->get_param( 'enabled' );
		$before  = Settings::is_enabled();

		if ( true === $enabled && ! $before ) {
			if ( ! Module::is_supported() ) {
				return new \WP_Error( 'jltma_mcp_unsupported', Module::unsupported_reason(), array( 'status' => 400 ) );
			}
			if ( ! Install::install() ) {
				$health = Install::health();
				return new \WP_Error( 'jltma_mcp_storage_missing', $health['message'], array( 'status' => 500 ) );
			}
			$changes['enabled']    = true;
			$changes['enabled_by'] = get_current_user_id();
			$changes['enabled_at'] = time();
			Module::schedule_prune();
		} elseif ( false === $enabled && $before ) {
			$changes['enabled'] = false;
			Module::unschedule_prune();
		}

		Settings::update( $changes );

		if ( $before !== Settings::is_enabled() || array_diff_key( $changes, array_flip( array( 'enabled', 'enabled_by', 'enabled_at' ) ) ) ) {
			self::audit( 'settings', array_diff_key( $changes, array_flip( array( 'enabled_by', 'enabled_at' ) ) ) );
		}

		return self::response( self::state() );
	}

	/**
	 * GET clients.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_clients() {
		$health  = Install::health();
		$clients = array();
		foreach ( Clients::all() as $client ) {
			$last              = $health['ok'] ? Activity::last_for_credential( $client['uuid'] ) : null;
			$client['last_seen'] = $last ? array(
				'at'     => $last['created_at'],
				'client' => $last['client'],
				'tool'   => $last['tool'],
				'status' => $last['status'],
			) : null;
			$clients[]         = $client;
		}
		return self::response( array( 'clients' => $clients ) );
	}

	/**
	 * POST clients: a new key for the current user. The password is in this
	 * response only; it is never stored in plain text or logged.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_client( \WP_REST_Request $request ) {
		$created = Clients::create( get_current_user_id(), (string) $request->get_param( 'label' ) );
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		self::audit(
			'key_created',
			array( 'label' => $created['label'] ),
			$created['uuid']
		);

		$created['authorization'] = 'Basic ' . base64_encode( $created['username'] . ':' . $created['password'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header.
		$created['endpoint_url']  = Module::endpoint_url();
		$created['server_alias']  = Module::server_alias();

		return self::response( $created, 201 );
	}

	/**
	 * DELETE clients/<uuid>.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function revoke_client( \WP_REST_Request $request ) {
		$uuid    = strtolower( (string) $request->get_param( 'uuid' ) );
		$revoked = Clients::revoke( $uuid );
		if ( is_wp_error( $revoked ) ) {
			return $revoked;
		}
		self::audit( 'key_revoked', array( 'label' => $revoked['label'], 'user' => $revoked['user'] ), $uuid );
		return self::response( array( 'revoked' => $uuid ) );
	}

	/**
	 * POST clients/revoke-all. Reports partial failure by name.
	 *
	 * @return \WP_REST_Response
	 */
	public static function revoke_all() {
		$result = Clients::revoke_all();
		self::audit( 'keys_revoked_all', $result );
		return self::response( $result );
	}

	/**
	 * GET activity.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_activity( \WP_REST_Request $request ) {
		$health = Install::health();
		if ( ! $health['ok'] ) {
			return new \WP_Error( 'jltma_mcp_storage_missing', $health['message'], array( 'status' => 503 ) );
		}
		return self::response(
			Activity::query(
				array(
					'page'       => $request->get_param( 'page' ),
					'per_page'   => $request->get_param( 'per_page' ),
					'status'     => $request->get_param( 'status' ),
					'tool'       => $request->get_param( 'tool' ),
					'session_id' => $request->get_param( 'session_id' ),
					'search'     => $request->get_param( 'search' ),
				)
			)
		);
	}

	/**
	 * GET troubleshoot.
	 *
	 * @return \WP_REST_Response
	 */
	public static function troubleshoot() {
		$checks = Troubleshoot::run();
		return self::response(
			array(
				'checks' => $checks,
				'report' => Troubleshoot::report( $checks ),
			)
		);
	}

	/**
	 * POST repair: re-runs the table install.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function repair() {
		if ( ! Install::install() ) {
			$health = Install::health();
			return new \WP_Error( 'jltma_mcp_storage_missing', $health['message'] . ' ' . $GLOBALS['wpdb']->last_error, array( 'status' => 500 ) );
		}
		return self::troubleshoot();
	}

	/**
	 * Writes an admin action to the activity log when the table exists.
	 *
	 * @param string $action     Action.
	 * @param array  $detail     Detail.
	 * @param string $credential Credential uuid.
	 * @return void
	 */
	private static function audit( $action, array $detail, $credential = '' ) {
		Install::flush_health();
		if ( ! Install::health()['ok'] ) {
			return;
		}
		Activity::write(
			array(
				'method'     => 'admin',
				'tool'       => $action,
				'credential' => '' === $credential ? 'cookie' : $credential,
				'status'     => 'ok',
				'detail'     => $detail,
			)
		);
	}

	/**
	 * A no-store response. Key material must not be cached anywhere.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 * @return \WP_REST_Response
	 */
	private static function response( $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Settings route args.
	 *
	 * @return array
	 */
	private static function settings_args() {
		return array(
			'enabled'         => array( 'type' => 'boolean' ),
			'door'            => array(
				'type' => 'string',
				'enum' => array_keys( Settings::DOORS ),
			),
			'rate_per_minute' => array(
				'type'    => 'integer',
				'minimum' => Settings::MIN_RATE,
				'maximum' => Settings::MAX_RATE,
			),
			'retention_days'  => array(
				'type'    => 'integer',
				'minimum' => Settings::MIN_DAYS,
				'maximum' => Settings::MAX_DAYS,
			),
		);
	}

	/**
	 * Activity route args.
	 *
	 * @return array
	 */
	private static function activity_args() {
		return array(
			'page'       => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page'   => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => Activity::MAX_PER_PAGE,
				'default' => 25,
			),
			'status'     => array(
				'type' => 'string',
				'enum' => array_merge( array( '' ), Activity::STATUSES ),
			),
			'tool'       => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'session_id' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'search'     => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}
}
