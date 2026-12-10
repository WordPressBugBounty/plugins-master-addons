<?php
/**
 * Self-tests for the Troubleshoot screen, and the support report.
 *
 * Each check names the real cause and the fix. The two loopback checks hit
 * the live MCP endpoint without a valid credential: one proves the route
 * answers and refuses anonymous callers, the other proves the web server
 * passes the Authorization header through to PHP (a common reason
 * Application Passwords "do not work").
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Admin;

use MasterAddons\Inc\Mcp\Module;
use MasterAddons\Inc\Mcp\Settings;
use MasterAddons\Inc\Mcp\Store\Install;
use MasterAddons\Inc\Mcp\Tools\Tool_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Runs checks.
 */
final class Troubleshoot {

	const LOOPBACK_TIMEOUT = 10;

	/** A username that cannot exist, used only to test header passthrough. */
	const PROBE_USER = 'jltma-mcp-header-probe';

	/**
	 * All checks, failures first.
	 *
	 * @return array[] {id, label, status: pass|warn|fail, message, fix}
	 */
	public static function run() {
		$checks = array(
			self::check_php(),
			self::check_wordpress(),
			self::check_vendor(),
			self::check_enabled(),
			self::check_storage(),
			self::check_https(),
			self::check_app_passwords(),
			self::check_tools(),
			self::check_cron(),
		);

		if ( Settings::is_enabled() && Module::is_supported() ) {
			$checks[] = self::check_endpoint();
			$checks[] = self::check_auth_header();
		}

		$checks[] = self::check_other_adapters();

		$rank = array(
			'fail' => 0,
			'warn' => 1,
			'pass' => 2,
		);
		usort(
			$checks,
			static function ( $a, $b ) use ( $rank ) {
				return $rank[ $a['status'] ] <=> $rank[ $b['status'] ];
			}
		);
		return $checks;
	}

	/**
	 * Plain-text support report. Holds no key, cookie or password.
	 *
	 * @param array[] $checks Checks.
	 * @return string
	 */
	public static function report( array $checks ) {
		$settings = Settings::all();
		$lines    = array(
			'Master Addons MCP support report',
			'Generated: ' . gmdate( 'c' ),
			'Site: ' . home_url( '/' ),
			'Endpoint: ' . Module::endpoint_url(),
			'WordPress: ' . get_bloginfo( 'version' ) . ' · PHP: ' . PHP_VERSION . ' · Master Addons: ' . ( defined( 'JLTMA_VER' ) ? JLTMA_VER : '?' ),
			'Elementor: ' . ( defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : 'not active' ),
			'Server software: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown' ),
			'Enabled: ' . ( $settings['enabled'] ? 'yes' : 'no' ) . ' · Door: ' . $settings['door'] . ' · Rate: ' . $settings['rate_per_minute'] . '/min · Retention: ' . $settings['retention_days'] . ' days',
			'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			'',
			'Checks:',
		);
		foreach ( $checks as $check ) {
			$lines[] = sprintf( '[%s] %s — %s', strtoupper( $check['status'] ), $check['label'], $check['message'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A check result.
	 *
	 * @param string $id      Id.
	 * @param string $label   Label.
	 * @param string $status  pass|warn|fail.
	 * @param string $message What was found.
	 * @param string $fix     What to do.
	 * @return array
	 */
	private static function result( $id, $label, $status, $message, $fix = '' ) {
		return compact( 'id', 'label', 'status', 'message', 'fix' );
	}

	/**
	 * PHP floor.
	 *
	 * @return array
	 */
	private static function check_php() {
		$ok = version_compare( PHP_VERSION, '7.4', '>=' );
		return self::result( 'php', __( 'PHP version', 'master-addons' ), $ok ? 'pass' : 'fail', 'PHP ' . PHP_VERSION, $ok ? '' : __( 'Ask your host for PHP 7.4 or newer.', 'master-addons' ) );
	}

	/**
	 * WordPress and Abilities API.
	 *
	 * @return array
	 */
	private static function check_wordpress() {
		$reason = Module::unsupported_reason();
		return self::result(
			'wordpress',
			__( 'WordPress and the Abilities API', 'master-addons' ),
			'' === $reason ? 'pass' : 'fail',
			'' === $reason ? 'WordPress ' . get_bloginfo( 'version' ) : $reason,
			'' === $reason ? '' : __( 'Update WordPress.', 'master-addons' )
		);
	}

	/**
	 * Vendored adapter loads.
	 *
	 * @return array
	 */
	private static function check_vendor() {
		require_once JLTMA_PATH . 'inc/mcp/bootstrap.php';
		$ok = \MasterAddons\Inc\Mcp\load_vendor();
		return self::result(
			'vendor',
			__( 'MCP adapter files', 'master-addons' ),
			$ok ? 'pass' : 'fail',
			$ok ? __( 'The bundled MCP adapter loads.', 'master-addons' ) : __( 'inc/mcp/vendor is missing or incomplete.', 'master-addons' ),
			$ok ? '' : __( 'Reinstall Master Addons from a fresh download.', 'master-addons' )
		);
	}

	/**
	 * Module switch.
	 *
	 * @return array
	 */
	private static function check_enabled() {
		$on = Settings::is_enabled();
		return self::result(
			'enabled',
			__( 'MCP server switch', 'master-addons' ),
			$on ? 'pass' : 'warn',
			$on ? __( 'On.', 'master-addons' ) : __( 'Off. The endpoint answers 404 until it is turned on.', 'master-addons' ),
			$on ? '' : __( 'Turn it on under Settings → Connection.', 'master-addons' )
		);
	}

	/**
	 * Activity table (T1).
	 *
	 * @return array
	 */
	private static function check_storage() {
		Install::flush_health();
		$health = Install::health();
		if ( ! Settings::is_enabled() && ! $health['exists'] ) {
			return self::result( 'storage', __( 'Activity table', 'master-addons' ), 'pass', __( 'Not created yet. It is created when the server is turned on.', 'master-addons' ) );
		}
		return self::result(
			'storage',
			__( 'Activity table', 'master-addons' ),
			$health['ok'] ? 'pass' : 'fail',
			$health['ok'] ? $health['table'] : $health['message'],
			$health['ok'] ? '' : __( 'Press Repair. If it fails again, the database user may lack CREATE or ALTER rights; ask your host.', 'master-addons' )
		);
	}

	/**
	 * HTTPS.
	 *
	 * @return array
	 */
	private static function check_https() {
		$ok = wp_is_using_https();
		return self::result(
			'https',
			__( 'HTTPS', 'master-addons' ),
			$ok ? 'pass' : 'warn',
			$ok ? __( 'The site address uses HTTPS.', 'master-addons' ) : __( 'The site address is not HTTPS. Keys would cross the network readable.', 'master-addons' ),
			$ok ? '' : __( 'Serve the site over HTTPS before connecting a client.', 'master-addons' )
		);
	}

	/**
	 * Application Passwords.
	 *
	 * @return array
	 */
	private static function check_app_passwords() {
		$ok = wp_is_application_passwords_available();
		return self::result(
			'app_passwords',
			__( 'Application Passwords', 'master-addons' ),
			$ok ? 'pass' : 'fail',
			$ok ? __( 'Available.', 'master-addons' ) : __( 'Turned off on this site, or the site is not on HTTPS.', 'master-addons' ),
			$ok ? '' : __( 'Enable HTTPS, or remove the plugin or code that filters wp_is_application_passwords_available.', 'master-addons' )
		);
	}

	/**
	 * Tool store builds.
	 *
	 * @return array
	 */
	private static function check_tools() {
		$count = Module::is_supported() ? count( Tool_Registry::definitions() ) : 0;
		return self::result(
			'tools',
			__( 'Tools', 'master-addons' ),
			$count > 0 ? 'pass' : 'fail',
			/* translators: %d: number of tools. */
			sprintf( _n( '%d tool available.', '%d tools available.', $count, 'master-addons' ), $count )
		);
	}

	/**
	 * Prune schedule.
	 *
	 * @return array
	 */
	private static function check_cron() {
		if ( ! Settings::is_enabled() ) {
			return self::result( 'cron', __( 'Activity cleanup', 'master-addons' ), 'pass', __( 'Scheduled when the server is turned on.', 'master-addons' ) );
		}
		$next = wp_next_scheduled( Module::PRUNE_HOOK );
		return self::result(
			'cron',
			__( 'Activity cleanup', 'master-addons' ),
			$next ? 'pass' : 'warn',
			$next ? __( 'Daily cleanup is scheduled.', 'master-addons' ) : __( 'Daily cleanup is not scheduled; the log will grow.', 'master-addons' ),
			$next ? '' : __( 'Turn the server off and on again.', 'master-addons' )
		);
	}

	/**
	 * Loopback: the route exists and refuses an anonymous caller.
	 *
	 * @return array
	 */
	private static function check_endpoint() {
		$response = self::probe( array() );
		$label    = __( 'Endpoint reachable', 'master-addons' );

		if ( is_wp_error( $response ) ) {
			return self::result( 'endpoint', $label, 'warn', $response->get_error_message(), __( 'The server could not reach itself. This often only affects the self-test; try Test connection on the Connection screen.', 'master-addons' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			/* translators: %d: HTTP status. */
			return self::result( 'endpoint', $label, 'pass', sprintf( __( 'Answers, and refuses an unauthenticated call (HTTP %d).', 'master-addons' ), $code ) );
		}
		if ( 404 === $code ) {
			return self::result( 'endpoint', $label, 'fail', __( 'HTTP 404: the route is not registered.', 'master-addons' ), __( 'Re-save Settings → Permalinks, and check that no security plugin blocks the REST API.', 'master-addons' ) );
		}
		/* translators: %d: HTTP status. */
		return self::result( 'endpoint', $label, 'fail', sprintf( __( 'Unexpected HTTP %d.', 'master-addons' ), $code ), __( 'Copy the support report and send it to support.', 'master-addons' ) );
	}

	/**
	 * Loopback: the Authorization header reaches WordPress. A bogus Basic
	 * credential must be rejected as a bad username; if WordPress answers as
	 * if no credential was sent, the server strips the header.
	 *
	 * @return array
	 */
	private static function check_auth_header() {
		$response = self::probe( array( 'Authorization' => 'Basic ' . base64_encode( self::PROBE_USER . ':not-a-password' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth probe.
		$label    = __( 'Authorization header reaches WordPress', 'master-addons' );

		if ( is_wp_error( $response ) ) {
			return self::result( 'auth_header', $label, 'warn', $response->get_error_message() );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$code = is_array( $body ) && isset( $body['code'] ) ? (string) $body['code'] : '';

		if ( in_array( $code, array( 'invalid_username', 'incorrect_password', 'invalid_email' ), true ) ) {
			return self::result( 'auth_header', $label, 'pass', __( 'The web server passes the header through.', 'master-addons' ) );
		}
		return self::result(
			'auth_header',
			$label,
			'fail',
			/* translators: %s: error code. */
			sprintf( __( 'WordPress never saw the credential (answered "%s").', 'master-addons' ), '' === $code ? 'no code' : $code ),
			__( 'On Apache add "CGIPassAuth On" or "SetEnvIf Authorization \"(.*)\" HTTP_AUTHORIZATION=$1" to .htaccess; on nginx with PHP-FPM pass fastcgi_param HTTP_AUTHORIZATION $http_authorization.', 'master-addons' )
		);
	}

	/**
	 * Other plugins bundling the MCP adapter. Informational: ours is prefixed.
	 *
	 * @return array
	 */
	private static function check_other_adapters() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$known = array(
			'premium-addons-for-elementor/premium-addons-for-elementor.php' => 'Premium Addons',
			'woocommerce/woocommerce.php'                                    => 'WooCommerce',
			'mcp-adapter/mcp-adapter.php'                                    => 'MCP Adapter',
		);
		$active = array();
		foreach ( $known as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		return self::result(
			'adapters',
			__( 'Other MCP servers on this site', 'master-addons' ),
			'pass',
			$active
				/* translators: %s: plugin names. */
				? sprintf( __( 'Also active: %s. Our adapter copy is namespaced, so they do not clash.', 'master-addons' ), implode( ', ', $active ) )
				: __( 'None detected.', 'master-addons' )
		);
	}

	/**
	 * POSTs an initialize to our own endpoint.
	 *
	 * @param array $headers Extra headers.
	 * @return array|\WP_Error
	 */
	private static function probe( array $headers ) {
		return wp_remote_post(
			Module::endpoint_url(),
			array(
				'timeout'   => self::LOOPBACK_TIMEOUT,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'headers'   => array_merge(
					array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json, text/event-stream',
					),
					$headers
				),
				'body'      => wp_json_encode(
					array(
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'initialize',
						'params'  => array(
							'protocolVersion' => '2025-06-18',
							'capabilities'    => new \stdClass(),
							'clientInfo'      => array(
								'name'    => 'master-addons-self-test',
								'version' => '1',
							),
						),
					)
				),
			)
		);
	}
}
