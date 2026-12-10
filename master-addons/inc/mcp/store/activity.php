<?php
/**
 * The activity log: one row per client connection, tool call, refusal,
 * crash and credential change. Every row carries the session id and a call id
 * (T18), so one conversation can be pulled back as a group weeks later.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Store;

use MasterAddons\Inc\Mcp\Rate_Limiter;
use MasterAddons\Inc\Mcp\Request_Context;
use MasterAddons\Inc\Mcp\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Writes, reads and prunes activity rows.
 */
final class Activity {

	const STATUSES = array( 'ok', 'error', 'refused', 'fatal', 'started' );

	const MAX_PER_PAGE = 100;

	/**
	 * Last write error, for tests and Troubleshoot.
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * Writes a refusal row, within its per-user, per-code, per-minute budget.
	 * The first refusal over the budget is still written, marked so an admin
	 * can see that more of the same were not logged.
	 *
	 * @param array $row Row; error_code required, user_id defaults to the current user.
	 * @return int Row id, or 0 when nothing was written.
	 */
	public static function write_refusal( array $row ) {
		$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : get_current_user_id();
		$code    = isset( $row['error_code'] ) ? (string) $row['error_code'] : '';
		$slot    = Rate_Limiter::refusal_slot( $user_id, $code );

		if ( Rate_Limiter::SLOT_SKIP === $slot ) {
			return 0;
		}
		if ( Rate_Limiter::SLOT_NOTICE === $slot ) {
			$detail        = isset( $row['detail'] ) && is_array( $row['detail'] ) ? $row['detail'] : array();
			$row['detail'] = array_merge(
				$detail,
				array(
					/* translators: %d: rows per minute. */
					'suppressed' => sprintf( __( 'More than %d refusals with this code from this user in one minute; the rest of this minute is not logged.', 'master-addons' ), Rate_Limiter::REFUSAL_LOG_PER_MINUTE ),
				)
			);
		}
		$row['status'] = 'refused';
		return self::write( $row );
	}

	/**
	 * Inserts a row. Never echoes a database error into the response.
	 *
	 * @param array $row Fields; unknown keys are ignored.
	 * @return int Row id, or 0 when the write failed.
	 */
	public static function write( array $row ) {
		global $wpdb;

		/**
		 * Lets a test simulate a failed audit write (T5).
		 *
		 * @param bool  $fail Whether to fail.
		 * @param array $row  Row.
		 */
		if ( apply_filters( 'jltma_mcp_activity_write_fail', false, $row ) ) {
			self::$last_error = 'forced';
			return 0;
		}

		$data = self::normalize( $row );

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		$ok = $wpdb->insert( Install::activity_table(), $data );
		$wpdb->suppress_errors( $suppress );

		if ( false === $ok ) {
			self::$last_error = (string) $wpdb->last_error;
			return 0;
		}
		self::$last_error = '';
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates a row written with status "started" (locked-group tools write
	 * before they run, T5).
	 *
	 * @param int   $id     Row id.
	 * @param array $fields Fields.
	 * @return bool
	 */
	public static function finish( $id, array $fields ) {
		global $wpdb;

		$allowed = array_intersect_key( self::normalize( $fields ), array_flip( array( 'status', 'error_code', 'duration_ms', 'detail' ) ) );

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$ok = $wpdb->update( Install::activity_table(), $allowed, array( 'id' => absint( $id ) ) );
		$wpdb->suppress_errors( $suppress );

		return false !== $ok;
	}

	/**
	 * The last write error.
	 *
	 * @return string
	 */
	public static function last_error() {
		return self::$last_error;
	}

	/**
	 * Lists rows, newest first.
	 *
	 * @param array $args page, per_page, status, tool, session_id, search.
	 * @return array{rows: array, total: int, page: int, per_page: int}
	 */
	public static function query( array $args ) {
		global $wpdb;

		$table    = Install::activity_table();
		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = min( self::MAX_PER_PAGE, max( 1, absint( isset( $args['per_page'] ) ? $args['per_page'] : 25 ) ) );

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['tool'] ) ) {
			$where[]  = 'tool = %s';
			$params[] = sanitize_text_field( $args['tool'] );
		}
		if ( ! empty( $args['session_id'] ) ) {
			$where[]  = 'session_id = %s';
			$params[] = sanitize_text_field( $args['session_id'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[]  = '(tool LIKE %s OR client LIKE %s OR error_code LIKE %s OR call_id LIKE %s OR session_id LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like, $like, $like ) );
		}

		$where_sql = implode( ' AND ', $where );

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where_sql holds placeholders only.
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql );

		$list_sql = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		$wpdb->suppress_errors( $suppress );

		return array(
			'rows'     => array_map( array( __CLASS__, 'present' ), is_array( $rows ) ? $rows : array() ),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Most recent row for a credential, for the Connected clients screen.
	 *
	 * @param string $credential App password uuid.
	 * @return array|null
	 */
	public static function last_for_credential( $credential ) {
		global $wpdb;
		$table    = Install::activity_table();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE credential = %s AND method IN ('initialize','tools/call') ORDER BY id DESC LIMIT 1", $credential ), ARRAY_A );
		$wpdb->suppress_errors( $suppress );
		return is_array( $row ) ? self::present( $row ) : null;
	}

	/**
	 * Deletes rows older than the retention window. Cron callback.
	 *
	 * @return int Rows deleted.
	 */
	public static function prune() {
		global $wpdb;
		$days   = (int) Settings::get( 'retention_days' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table  = Install::activity_table();

		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < %s", $cutoff ) );
		$wpdb->suppress_errors( $suppress );

		Rate_Limiter::sweep();

		return (int) $deleted;
	}

	/**
	 * Fills defaults from the request context and coerces every field.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function normalize( array $row ) {
		$detail = isset( $row['detail'] ) ? Redactor::to_stored_json( $row['detail'] ) : '';

		return array(
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			'session_id'  => self::field( $row, 'session_id', Request_Context::session_id(), 64 ),
			'call_id'     => self::field( $row, 'call_id', '', 36 ),
			'rpc_id'      => self::field( $row, 'rpc_id', '', 64 ),
			'user_id'     => isset( $row['user_id'] ) ? absint( $row['user_id'] ) : get_current_user_id(),
			'credential'  => self::field( $row, 'credential', Request_Context::credential(), 36 ),
			'client'      => self::field( $row, 'client', '', 100 ),
			'method'      => self::field( $row, 'method', '', 32 ),
			'tool'        => self::field( $row, 'tool', '', 128 ),
			'status'      => isset( $row['status'] ) && in_array( $row['status'], self::STATUSES, true ) ? $row['status'] : 'ok',
			'error_code'  => self::field( $row, 'error_code', '', 64 ),
			'duration_ms' => isset( $row['duration_ms'] ) ? absint( $row['duration_ms'] ) : 0,
			'ip'          => self::ip(),
			'detail'      => $detail,
		);
	}

	/**
	 * A sanitized, length-capped text field.
	 *
	 * @param array  $row      Row.
	 * @param string $key      Key.
	 * @param string $fallback Default.
	 * @param int    $max      Max length.
	 * @return string
	 */
	private static function field( array $row, $key, $fallback, $max ) {
		$value = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : (string) $fallback;
		return mb_substr( Redactor::redact_text( sanitize_text_field( $value ) ), 0, $max );
	}

	/**
	 * REMOTE_ADDR only. Forwarded headers are client-controlled.
	 *
	 * @return string
	 */
	private static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Shapes a row for the admin screen.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function present( array $row ) {
		$user   = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;
		$detail = '' !== (string) $row['detail'] ? json_decode( (string) $row['detail'], true ) : null;

		return array(
			'id'          => (int) $row['id'],
			'created_at'  => mysql_to_rfc3339( $row['created_at'] ),
			'session_id'  => $row['session_id'],
			'call_id'     => $row['call_id'],
			'rpc_id'      => $row['rpc_id'],
			'user'        => $user ? $user->display_name : '',
			'credential'  => $row['credential'],
			'client'      => $row['client'],
			'method'      => $row['method'],
			'tool'        => $row['tool'],
			'status'      => $row['status'],
			'error_code'  => $row['error_code'],
			'duration_ms' => (int) $row['duration_ms'],
			'ip'          => $row['ip'],
			'detail'      => $detail,
		);
	}
}
