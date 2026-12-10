<?php
/**
 * MCP storage: one table in phase 1, the activity log (decision T33).
 *
 * OAuth clients, tokens and codes have no consumer before phase 1.5, so their
 * tables are not created; codes will be transients. Sessions live where the
 * adapter keeps them, in user meta.
 *
 * dbDelta is given a plain CREATE TABLE, never IF NOT EXISTS, so a schema
 * change on a version bump actually migrates (T34). Tables use $wpdb->prefix,
 * so each multisite subsite gets its own (T35).
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Store;

use MasterAddons\Inc\Mcp\Module;
use MasterAddons\Inc\Mcp\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, checks and removes MCP storage.
 */
final class Install {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'jltma_mcp_db_version';

	/** Columns the code relies on. The health check verifies each one. */
	const COLUMNS = array( 'id', 'created_at', 'session_id', 'call_id', 'rpc_id', 'user_id', 'credential', 'client', 'method', 'tool', 'status', 'error_code', 'duration_ms', 'ip', 'detail' );

	/**
	 * Per-request health result.
	 *
	 * @var array|null
	 */
	private static $health = null;

	/**
	 * Activity table name for the current site.
	 *
	 * @return string
	 */
	public static function activity_table() {
		global $wpdb;
		return $wpdb->prefix . 'jltma_mcp_activity';
	}

	/**
	 * Creates or migrates the table.
	 *
	 * @return bool True when the table is healthy afterwards.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::activity_table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  session_id varchar(64) NOT NULL DEFAULT '',
  call_id varchar(36) NOT NULL DEFAULT '',
  rpc_id varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  credential varchar(36) NOT NULL DEFAULT '',
  client varchar(100) NOT NULL DEFAULT '',
  method varchar(32) NOT NULL DEFAULT '',
  tool varchar(128) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT '',
  error_code varchar(64) NOT NULL DEFAULT '',
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  ip varchar(45) NOT NULL DEFAULT '',
  detail text NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY session_id (session_id),
  KEY tool (tool),
  KEY credential (credential)
) {$charset};";

		$suppress = $wpdb->suppress_errors( true );
		dbDelta( $sql );
		$wpdb->suppress_errors( $suppress );

		self::$health = null;
		$healthy      = self::health()['ok'];

		if ( $healthy ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
		return $healthy;
	}

	/**
	 * Runs install() when the stored schema version is behind. Only for a
	 * site that turned MCP on; a site that never did has no table to keep.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( ! Settings::is_enabled() ) {
			return;
		}
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Health of the storage (T1). Names the real cause so a missing table is
	 * never reported as an authentication problem.
	 *
	 * @return array{ok: bool, table: string, exists: bool, missing_columns: string[], message: string}
	 */
	public static function health() {
		if ( null !== self::$health ) {
			return self::$health;
		}
		global $wpdb;

		$table    = self::activity_table();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check.
		$found  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$exists = ( $found === $table );

		$missing = array();
		if ( $exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is ours.
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
			$missing = array_values( array_diff( self::COLUMNS, is_array( $columns ) ? $columns : array() ) );
		}
		$wpdb->suppress_errors( $suppress );

		if ( ! $exists ) {
			/* translators: %s: database table name. */
			$message = sprintf( __( 'The activity table %s does not exist. Tool calls are refused until it is repaired, because nothing could be recorded.', 'master-addons' ), $table );
		} elseif ( $missing ) {
			/* translators: 1: table name, 2: column list. */
			$message = sprintf( __( 'The activity table %1$s is missing columns: %2$s.', 'master-addons' ), $table, implode( ', ', $missing ) );
		} else {
			$message = '';
		}

		self::$health = array(
			'ok'              => $exists && ! $missing,
			'table'           => $table,
			'exists'          => $exists,
			'missing_columns' => $missing,
			'message'         => $message,
		);
		return self::$health;
	}

	/**
	 * Forgets the cached health result.
	 *
	 * @return void
	 */
	public static function flush_health() {
		self::$health = null;
	}

	/**
	 * Removes every MCP table, option, credential and session (T32). Hooked to
	 * Freemius's after_uninstall, because a root uninstall.php would replace
	 * Freemius's own uninstall hook.
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;

		Clients::revoke_all();
		Module::unschedule_prune();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- dropping our own table.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . self::activity_table() . '`' );

		delete_option( Settings::OPTION );
		delete_option( self::DB_VERSION_OPTION );
		delete_option( \MasterAddons\Inc\Mcp\Tools\Tool_Registry::STORE_OPTION );
		\MasterAddons\Inc\Mcp\Rate_Limiter::delete_all();

		// Adapter sessions (renamed key, blog-scoped on multisite).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk meta cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'jltma_mcp_adapter_sessions' ) . '%' ) );

		Settings::flush();
	}
}
