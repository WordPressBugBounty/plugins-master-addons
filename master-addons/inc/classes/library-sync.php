<?php

namespace MasterAddons\Inc\Classes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lets the Refresh buttons of the template, kit, widget and popup libraries
 * reach the library server's current data.
 *
 * The library server answers its API from a LiteSpeed page cache that is kept
 * for a day and is not purged when a template or kit changes, and it ignores
 * no-cache request headers. Clearing this site's own caches therefore fetched
 * the same stale copy again. A different query string is a different cache
 * entry, so every Refresh stamps a new token and API requests carry it from
 * then on: the first request after a Refresh reaches the origin, and the ones
 * after it are cached under the new URL as before.
 *
 * Expiry times of the local caches are unchanged; this only decides what a
 * fetch gets once it is made.
 */
class Library_Sync
{
    const OPTION = 'jltma_library_sync_token';
    const PARAM  = 'jltma_sync';
    const HOST   = 'el.master-addons.com';
    const PATH   = '/wp-json/masteraddons/v2/';

    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_filter('pre_http_request', [$this, 'add_token'], 10, 3);
    }

    /**
     * Called by each library's Refresh handler.
     */
    public static function bump()
    {
        update_option(self::OPTION, time(), false);
    }

    /**
     * Re-issue a library API GET with the current token in its query string.
     *
     * @param false|array|\WP_Error $pre
     * @param array                 $args
     * @param string                $url
     * @return false|array|\WP_Error
     */
    public function add_token($pre, $args, $url)
    {
        if (false !== $pre) {
            return $pre;
        }

        $token = (int) get_option(self::OPTION, 0);
        if (!$token || (isset($args['method']) && 'GET' !== strtoupper($args['method']))) {
            return $pre;
        }

        $parts = wp_parse_url($url);
        if (empty($parts['host']) || self::HOST !== strtolower($parts['host'])
            || empty($parts['path']) || 0 !== strpos($parts['path'], self::PATH)) {
            return $pre;
        }

        // The re-issued request comes back through this filter; the token in
        // its query string is what lets it through untouched.
        if (!empty($parts['query']) && false !== strpos($parts['query'], self::PARAM . '=')) {
            return $pre;
        }

        return wp_remote_request(add_query_arg(self::PARAM, $token, $url), $args);
    }
}
