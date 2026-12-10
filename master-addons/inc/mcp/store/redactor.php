<?php
/**
 * Removes secrets before anything is stored or logged (T15, TH-11).
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Key- and value-based redaction with a size cap.
 */
final class Redactor {

	const MASK = '[redacted]';

	/** Stored detail is capped at this many bytes. */
	const MAX_BYTES = 4096;

	/** Array keys whose values are always masked. */
	const SENSITIVE_KEY = '/(pass(word|wd)?|secret|token|api[_-]?key|auth|cookie|nonce|signature|credential|private[_-]?key|session[_-]?key|salt)/i';

	/**
	 * Value shapes that are masked wherever they appear.
	 *
	 * @return string[]
	 */
	private static function patterns() {
		return array(
			'/\b(Basic|Bearer)\s+[A-Za-z0-9+\/=._~-]{8,}/i',      // Authorization header values.
			'/\b[A-Za-z0-9]{4}(?: [A-Za-z0-9]{4}){5}\b/',         // WordPress application password.
			'/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/', // JWT.
			'/\b(sk|pk|rk)[-_](live|test|proj|ant)?[-_]?[A-Za-z0-9_-]{16,}/', // Provider keys.
			'/\b(ghp|gho|ghs|github_pat|xox[abprs])_[A-Za-z0-9_]{16,}/',      // GitHub, Slack.
			'/\bAKIA[0-9A-Z]{16}\b/',                                         // AWS access key id.
			'/-----BEGIN [A-Z ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z ]*PRIVATE KEY-----/',
			'/\b[A-Fa-f0-9]{40,}\b/',                                         // Long hex secrets.
		);
	}

	/**
	 * Redacts a value of any shape.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function redact( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = ( is_string( $key ) && preg_match( self::SENSITIVE_KEY, $key ) ) ? self::MASK : self::redact( $item );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			return self::redact_text( $value );
		}
		return is_scalar( $value ) || null === $value ? $value : self::MASK;
	}

	/**
	 * Redacts secrets inside free text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function redact_text( $text ) {
		return (string) preg_replace( self::patterns(), self::MASK, (string) $text );
	}

	/**
	 * Redacts, encodes and caps a value for storage.
	 *
	 * @param mixed $value Value.
	 * @return string JSON, at most MAX_BYTES.
	 */
	public static function to_stored_json( $value ) {
		$json = wp_json_encode( self::redact( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return '';
		}
		if ( strlen( $json ) <= self::MAX_BYTES ) {
			return $json;
		}
		$cut = wp_json_encode(
			array(
				'truncated' => true,
				'bytes'     => strlen( $json ),
				'head'      => mb_strcut( $json, 0, self::MAX_BYTES - 200 ),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		return false === $cut ? '' : $cut;
	}
}
