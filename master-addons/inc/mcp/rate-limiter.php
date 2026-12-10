<?php
/**
 * Per-user, per-minute counters for MCP: the tool-call limit and the caps on
 * how many refusal and handshake rows one user can add to the activity log.
 *
 * The counter is atomic. With a persistent object cache it uses
 * wp_cache_incr(); otherwise it uses a single INSERT … ON DUPLICATE KEY UPDATE
 * on a non-autoloaded option row. A get_transient()/set_transient() pair let
 * parallel requests read the same count and all pass.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Atomic per-minute counters.
 */
final class Rate_Limiter {

	/**
	 * Option-name prefix of counter rows (no-cache fallback).
	 */
	const PREFIX = '_jltma_mcp_rl_';

	/**
	 * Object-cache group.
	 */
	const GROUP = 'jltma_mcp_rate';

	/**
	 * Most refusal rows of one error code one user can log per minute. Each
	 * code has its own budget, so a flood of one kind (rate_limited) cannot
	 * hide another (foreign_credential, forbidden).
	 */
	const REFUSAL_LOG_PER_MINUTE = 5;

	/**
	 * refusal_slot(): write the row.
	 */
	const SLOT_LOG = 'log';

	/**
	 * refusal_slot(): write one last row that says further rows are suppressed.
	 */
	const SLOT_NOTICE = 'notice';

	/**
	 * refusal_slot(): write nothing.
	 */
	const SLOT_SKIP = 'skip';

	/**
	 * Most handshake (initialize) rows one user can log per minute.
	 */
	const INITIALIZE_LOG_PER_MINUTE = 10;

	/**
	 * Most stale counter rows one sweep deletes.
	 */
	const SWEEP_BATCH = 500;

	/**
	 * Counts one event for a user in the current minute.
	 *
	 * @param int    $user_id User.
	 * @param string $scope   Counter name, [a-z_] only.
	 * @return int The count after this event. Concurrent requests may see a
	 *             higher number than their own increment, never a lower one.
	 */
	public static function hit( $user_id, $scope ) {
		$name = self::name( $user_id, $scope, self::minute() );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $name, 0, self::GROUP, 2 * MINUTE_IN_SECONDS );
			$count = wp_cache_incr( $name, 1, self::GROUP );
			if ( false === $count ) {
				// Evicted between add and incr. Restart in the cache rather
				// than falling back to the database, which would keep a second,
				// separate count for the same minute.
				wp_cache_set( $name, 1, self::GROUP, 2 * MINUTE_IN_SECONDS );
				$count = 1;
			}
			return (int) $count;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic counter; the Options API has no increment.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $name ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

		if ( 1 === $count ) {
			self::sweep();
		}
		return $count;
	}

	/**
	 * Whether a user may add another refusal row with this code this minute.
	 *
	 * @param int    $user_id User.
	 * @param string $code    Error code.
	 * @return string SLOT_LOG, SLOT_NOTICE (the first one over the cap) or SLOT_SKIP.
	 */
	public static function refusal_slot( $user_id, $code ) {
		$count = self::hit( $user_id, 'log_refused_' . strtolower( (string) $code ) );
		if ( $count <= self::REFUSAL_LOG_PER_MINUTE ) {
			return self::SLOT_LOG;
		}
		return self::REFUSAL_LOG_PER_MINUTE + 1 === $count ? self::SLOT_NOTICE : self::SLOT_SKIP;
	}

	/**
	 * Whether a user may add another initialize row this minute.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function may_log_initialize( $user_id ) {
		return self::hit( $user_id, 'log_initialize' ) <= self::INITIALIZE_LOG_PER_MINUTE;
	}

	/**
	 * Deletes every counter row (uninstall).
	 *
	 * @return void
	 */
	public static function delete_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
	}

	/**
	 * Deletes counter rows from minutes before the previous one. Runs on the
	 * first hit of a counter (at most once per user, scope and minute) and
	 * from the daily activity prune, so rows don't outlive a quiet site.
	 *
	 * The age test is in SQL: the minute is the name's last "_" segment.
	 * Filtering in PHP after a LIMIT could see only current rows and never
	 * reach the stale ones.
	 *
	 * @return void
	 */
	public static function sweep() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_name, '_', -1 ) AS UNSIGNED ) < %d LIMIT %d",
				$wpdb->esc_like( self::PREFIX ) . '%',
				self::minute() - 1,
				self::SWEEP_BATCH
			)
		);
	}

	/**
	 * Counter name.
	 *
	 * @param int    $user_id User.
	 * @param string $scope   Scope.
	 * @param int    $minute  Minute number.
	 * @return string
	 */
	private static function name( $user_id, $scope, $minute ) {
		return self::PREFIX . preg_replace( '/[^a-z_]/', '', (string) $scope ) . '_' . (int) $user_id . '_' . (int) $minute;
	}

	/**
	 * The current minute number.
	 *
	 * @return int
	 */
	private static function minute() {
		return (int) floor( time() / MINUTE_IN_SECONDS );
	}
}
