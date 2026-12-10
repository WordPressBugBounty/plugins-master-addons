<?php
/**
 * MCP module settings, one autoloaded option.
 *
 * The module is OFF by default and stays off after an upgrade (T17): nothing
 * but an explicit administrator action turns it on.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes jltma_mcp_settings.
 */
final class Settings {

	const OPTION = 'jltma_mcp_settings';

	/** Who may connect: the capability each door choice maps to. */
	const DOORS = array(
		'administrator' => 'manage_options',
		'editor'        => 'edit_others_posts',
	);

	const MIN_RATE  = 10;
	const MAX_RATE  = 600;
	const MIN_DAYS  = 1;
	const MAX_DAYS  = 365;

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults. enabled is false: never auto-enable a remote-control surface.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'          => false,
			'enabled_by'       => 0,
			'enabled_at'       => 0,
			'door'             => 'administrator',
			'rate_per_minute'  => 120,
			'retention_days'   => 30,
			'first_success_at' => 0,
		);
	}

	/**
	 * All settings, merged over defaults and type-checked.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		self::$cache = self::sanitize( array_merge( self::defaults(), $stored ) );
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether the MCP server is turned on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return true === self::get( 'enabled' );
	}

	/**
	 * The capability a user needs to pass the MCP door.
	 *
	 * @return string
	 */
	public static function door_capability() {
		$door = self::get( 'door' );
		return isset( self::DOORS[ $door ] ) ? self::DOORS[ $door ] : self::DOORS['administrator'];
	}

	/**
	 * Merges changes and saves. Returns the new settings.
	 *
	 * @param array $changes Partial settings.
	 * @return array
	 */
	public static function update( array $changes ) {
		$next = self::sanitize( array_merge( self::all(), $changes ) );
		update_option( self::OPTION, $next, true );
		self::$cache = $next;
		return $next;
	}

	/**
	 * Drops the per-request cache. Tests and the uninstaller use it.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Coerces every field to its type and range.
	 *
	 * @param array $raw Raw settings.
	 * @return array
	 */
	private static function sanitize( array $raw ) {
		$defaults = self::defaults();
		$door     = isset( $raw['door'] ) ? sanitize_key( $raw['door'] ) : $defaults['door'];

		return array(
			'enabled'          => true === $raw['enabled'],
			'enabled_by'       => absint( $raw['enabled_by'] ),
			'enabled_at'       => absint( $raw['enabled_at'] ),
			'door'             => isset( self::DOORS[ $door ] ) ? $door : $defaults['door'],
			'rate_per_minute'  => min( self::MAX_RATE, max( self::MIN_RATE, absint( $raw['rate_per_minute'] ) ) ),
			'retention_days'   => min( self::MAX_DAYS, max( self::MIN_DAYS, absint( $raw['retention_days'] ) ) ),
			'first_success_at' => absint( $raw['first_success_at'] ),
		);
	}
}
