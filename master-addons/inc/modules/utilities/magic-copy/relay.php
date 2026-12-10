<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Magic Copy — per-user clipboard endpoint.
 *
 * MA Copy POSTs the element here and MA Paste GETs it back, both from the
 * editor of this site (same origin, logged in, REST nonce). Each user has their
 * own slot with a 1h TTL: one user can never plant an element that another user
 * (for example an administrator) then pastes, and nothing is readable without
 * logging in. A copy made on another site travels through the system clipboard
 * instead (see jltma-cross-copy-paste.js).
 *
 * Functions are named jltma_magic_copy_clipboard_*() because a Pro release from
 * before Magic Copy moved to free still loads its own relay declaring
 * jltma_magic_copy_relay_*(); the route below is registered with override so
 * this stricter version replaces that older one.
 */

if ( ! defined( 'JLTMA_MAGIC_COPY_RELAY_KEY' ) ) {
	define( 'JLTMA_MAGIC_COPY_RELAY_KEY', 'jltma_magic_copy_clipboard' );
}

// Priority 20: after an older Pro relay registered the same route at 10.
add_action( 'rest_api_init', 'jltma_magic_copy_clipboard_routes', 20 );
function jltma_magic_copy_clipboard_routes() {
	register_rest_route( 'masteraddons/v1', '/magic-copy', array(
		array(
			'methods'             => 'GET',
			'callback'            => 'jltma_magic_copy_clipboard_get',
			'permission_callback' => 'jltma_magic_copy_clipboard_permission',
		),
		array(
			'methods'             => 'POST',
			'callback'            => 'jltma_magic_copy_clipboard_set',
			'permission_callback' => 'jltma_magic_copy_clipboard_permission',
		),
	), true );
}

/**
 * Both directions need a logged-in editor user. REST cookie auth only counts
 * when the request carries a valid X-WP-Nonce, which also covers CSRF.
 */
function jltma_magic_copy_clipboard_permission() {
	return current_user_can( 'edit_posts' );
}

/**
 * Storage key of the current user's slot.
 */
function jltma_magic_copy_clipboard_key() {
	return JLTMA_MAGIC_COPY_RELAY_KEY . '_' . get_current_user_id();
}

/**
 * True when the payload is {elementType, elementCode:{elType:<known type>,...}}.
 */
function jltma_magic_copy_clipboard_is_valid( $payload ) {
	return is_array( $payload )
		&& isset( $payload['elementCode'] )
		&& is_array( $payload['elementCode'] )
		&& isset( $payload['elementCode']['elType'] )
		&& in_array( $payload['elementCode']['elType'], array( 'widget', 'column', 'section', 'container', 'e-flexbox', 'e-div-block', 'e-grid' ), true );
}

/**
 * Hand the request to the Site Importer's clipboard route when that plugin
 * registered it (per-user storage + needs_import flag). Null when it did not,
 * so the caller falls back to the transient below.
 */
function jltma_magic_copy_clipboard_forward( \WP_REST_Request $request ) {
	$route = '/masteraddons/v2/clipboard';
	if ( ! array_key_exists( $route, rest_get_server()->get_routes() ) ) {
		return null;
	}
	$forward = new \WP_REST_Request( $request->get_method(), $route );
	$forward->set_headers( $request->get_headers() );
	$forward->set_query_params( $request->get_query_params() );
	$forward->set_body( $request->get_body() );
	return rest_do_request( $forward );
}

/**
 * Store the copied payload (raw JSON string {elementType, elementCode}).
 */
function jltma_magic_copy_clipboard_set( \WP_REST_Request $request ) {
	$body = (string) $request->get_body();
	if ( '' === trim( $body ) ) {
		return new \WP_REST_Response( array( 'success' => false, 'data' => 'empty' ), 400 );
	}
	if ( strlen( $body ) > 3 * 1024 * 1024 ) { // 3MB guard
		return new \WP_REST_Response( array( 'success' => false, 'data' => 'too large' ), 413 );
	}
	if ( ! jltma_magic_copy_clipboard_is_valid( json_decode( $body, true ) ) ) {
		return new \WP_REST_Response( array( 'success' => false, 'data' => 'invalid' ), 400 );
	}
	$forwarded = jltma_magic_copy_clipboard_forward( $request );
	if ( $forwarded ) {
		return $forwarded;
	}
	set_transient( jltma_magic_copy_clipboard_key(), $body, HOUR_IN_SECONDS );
	return new \WP_REST_Response( array( 'success' => true ), 200 );
}

/**
 * Return the current user's last copied payload (or null).
 */
function jltma_magic_copy_clipboard_get( \WP_REST_Request $request ) {
	$forwarded = jltma_magic_copy_clipboard_forward( $request );
	if ( $forwarded ) {
		return $forwarded;
	}
	$data = get_transient( jltma_magic_copy_clipboard_key() );
	return new \WP_REST_Response( array( 'success' => true, 'data' => ( $data ? $data : null ) ), 200 );
}
