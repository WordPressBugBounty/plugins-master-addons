<?php
/**
 * MCP credentials: WordPress Application Passwords made by the Connected
 * clients screen, marked with our app_id.
 *
 * Two rules keep them contained:
 * - The MCP door accepts only these, never another app's password.
 * - These authenticate only on the MCP route. An Application Password is a
 *   general REST and XML-RPC credential by default; enforce_scope() stops a
 *   leaked MCP key from being used against /wp/v2 or xmlrpc.php.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Store;

use MasterAddons\Inc\Mcp\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, lists and revokes MCP credentials.
 */
final class Clients {

	/** app_id stamped on every MCP Application Password. */
	const APP_ID = '6a3f1e2c-4b7d-4c8e-9f10-6d2a5b8c9e01';

	/** Prefix of the credential's display name. */
	const NAME_PREFIX = 'Master Addons MCP';

	const MAX_LABEL = 60;

	/**
	 * Whether an Application Password item is one of ours.
	 *
	 * @param array $item Item from WP_Application_Passwords.
	 * @return bool
	 */
	public static function is_mcp_item( $item ) {
		return is_array( $item ) && isset( $item['app_id'] ) && self::APP_ID === $item['app_id'];
	}

	/**
	 * Whether uuid is an MCP credential of this user.
	 *
	 * @param int    $user_id User.
	 * @param string $uuid    Password uuid.
	 * @return bool
	 */
	public static function is_mcp_credential( $user_id, $uuid ) {
		if ( '' === (string) $uuid || ! class_exists( 'WP_Application_Passwords' ) ) {
			return false;
		}
		$item = \WP_Application_Passwords::get_user_application_password( (int) $user_id, (string) $uuid );
		return self::is_mcp_item( $item );
	}

	/**
	 * wp_authenticate_application_password_errors: refuse an MCP credential
	 * anywhere but the MCP route.
	 *
	 * @param \WP_Error $error Error collector.
	 * @param \WP_User  $user  User.
	 * @param array     $item  Matched password.
	 * @return void
	 */
	public static function enforce_scope( $error, $user, $item ) {
		if ( ! $error instanceof \WP_Error || ! self::is_mcp_item( $item ) ) {
			return;
		}
		if ( Module::is_mcp_request() && ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}
		$error->add(
			'jltma_mcp_credential_scope',
			__( 'This Master Addons MCP key only works on the MCP endpoint.', 'master-addons' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * rest_pre_dispatch: the same rule against the route WordPress actually
	 * matched, so it cannot be argued with through an odd request URI.
	 *
	 * @param mixed            $result  Short-circuit value.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function enforce_route( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request || ! function_exists( 'rest_get_authenticated_app_password' ) ) {
			return $result;
		}
		$uuid = rest_get_authenticated_app_password();
		if ( ! $uuid || ! self::is_mcp_credential( get_current_user_id(), $uuid ) ) {
			return $result;
		}
		$route = '/' . Module::REST_NAMESPACE . '/' . Module::ROUTE;
		if ( untrailingslashit( $request->get_route() ) === $route ) {
			return $result;
		}
		return new \WP_Error(
			'jltma_mcp_credential_scope',
			__( 'This Master Addons MCP key only works on the MCP endpoint.', 'master-addons' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Creates a credential for the current user. The plain password is
	 * returned once and never stored or logged by us.
	 *
	 * @param int    $user_id User.
	 * @param string $label   Client label, e.g. "Claude Code".
	 * @return array|\WP_Error {uuid, name, username, password}
	 */
	public static function create( $user_id, $label ) {
		if ( ! wp_is_application_passwords_available_for_user( get_userdata( $user_id ) ) ) {
			return new \WP_Error( 'jltma_mcp_app_passwords_unavailable', __( 'Application Passwords are turned off for this user or site.', 'master-addons' ), array( 'status' => 400 ) );
		}

		$label = mb_substr( trim( sanitize_text_field( $label ) ), 0, self::MAX_LABEL );
		$label = '' === $label ? __( 'AI client', 'master-addons' ) : $label;
		$name  = self::NAME_PREFIX . ' · ' . $label;

		$created = \WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name'   => $name,
				'app_id' => self::APP_ID,
			)
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		list( $password, $item ) = $created;
		$user = get_userdata( $user_id );

		return array(
			'uuid'     => $item['uuid'],
			'name'     => $name,
			'label'    => $label,
			'username' => $user ? $user->user_login : '',
			'password' => \WP_Application_Passwords::chunk_password( $password ),
		);
	}

	/**
	 * All MCP credentials that can open this site's door, any user.
	 * Connection state is site-wide so a second administrator sees the truth
	 * (design §8), and revoke/revoke-all/uninstall reach every key.
	 *
	 * @return array[]
	 */
	public static function all() {
		$out = array();
		foreach ( self::holders() as $user ) {
			foreach ( \WP_Application_Passwords::get_user_application_passwords( (int) $user->ID ) as $item ) {
				if ( ! self::is_mcp_item( $item ) ) {
					continue;
				}
				$label = 0 === strpos( $item['name'], self::NAME_PREFIX . ' · ' ) ? substr( $item['name'], strlen( self::NAME_PREFIX . ' · ' ) ) : $item['name'];
				$out[] = array(
					'uuid'      => $item['uuid'],
					'label'     => $label,
					'user_id'   => (int) $user->ID,
					'user'      => $user->display_name,
					'login'     => $user->user_login,
					'created'   => (int) $item['created'],
					'last_used' => empty( $item['last_used'] ) ? 0 : (int) $item['last_used'],
					'last_ip'   => empty( $item['last_ip'] ) ? '' : (string) $item['last_ip'],
				);
			}
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		return $out;
	}

	/**
	 * Users holding Application Passwords who can pass this site's door.
	 *
	 * get_users() on multisite only returns members of the current site, but
	 * a super admin passes the door on every site without being a member. Their
	 * keys were invisible here, so "Revoke all" reported success and left them
	 * working. Super admins are added explicitly. No row cap: a kill switch
	 * must not stop at the first N users.
	 *
	 * @return \WP_User[]|object[] Objects with ID, user_login, display_name.
	 */
	private static function holders() {
		$meta_key = \WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS;
		$fields   = array( 'ID', 'user_login', 'display_name' );

		$users = get_users(
			array(
				'meta_key' => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen only.
				'fields'   => $fields,
			)
		);

		if ( is_multisite() ) {
			$logins = get_super_admins();
			if ( $logins ) {
				$supers = get_users(
					array(
						'blog_id'    => 0,
						'login__in'  => $logins,
						'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen only.
						'fields'     => $fields,
					)
				);
				$users = array_merge( $users, $supers );
			}
		}

		$unique = array();
		foreach ( $users as $user ) {
			$unique[ (int) $user->ID ] = $user;
		}
		return array_values( $unique );
	}

	/**
	 * Revokes one MCP credential. Refuses anything that is not ours.
	 *
	 * @param string $uuid Password uuid.
	 * @return array|\WP_Error The revoked entry.
	 */
	public static function revoke( $uuid ) {
		foreach ( self::all() as $client ) {
			if ( $client['uuid'] !== $uuid ) {
				continue;
			}
			$deleted = \WP_Application_Passwords::delete_application_password( $client['user_id'], $uuid );
			return is_wp_error( $deleted ) ? $deleted : $client;
		}
		return new \WP_Error( 'jltma_mcp_client_not_found', __( 'No MCP key with that id exists.', 'master-addons' ), array( 'status' => 404 ) );
	}

	/**
	 * Revokes every MCP credential.
	 *
	 * @return array{revoked: int, failed: string[]}
	 */
	public static function revoke_all() {
		$revoked = 0;
		$failed  = array();
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return array(
				'revoked' => 0,
				'failed'  => array(),
			);
		}
		foreach ( self::all() as $client ) {
			$deleted = \WP_Application_Passwords::delete_application_password( $client['user_id'], $client['uuid'] );
			if ( is_wp_error( $deleted ) ) {
				$failed[] = $client['label'] . ' (' . $client['user'] . ')';
			} else {
				++$revoked;
			}
		}
		return array(
			'revoked' => $revoked,
			'failed'  => $failed,
		);
	}
}
