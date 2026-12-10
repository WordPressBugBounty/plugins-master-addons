<?php

namespace MasterAddons\Modules\Utilities;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// No autoload: only this file declares the class.
if (!class_exists(JLTMA_Magic_Copy::class, false)) {
    class JLTMA_Magic_Copy
    {

        private $dir;

        public function __construct() {

            // get current directory path
            $this->dir = dirname(__FILE__) . '/';

            // enqueue styles and scripts
            add_action('elementor/editor/after_enqueue_scripts', [$this, 'editor_scripts']);

            // include all necessary files
            $this->include_files();

        }

        /**
         * Include necessary classes for the module
         *
         * @return void
         */
        public function include_files() {

            include_once $this->dir . 'ajax.php';
            // REST clipboard route; registered on every request while the extension is on.
            require_once $this->dir . 'relay.php';

            new Copy_Paste_Ajax();
        }

        /**
         * Enqueue and add javascript codes for this module
         *
         * @return void
         */
        public function editor_scripts() {

            if (!is_admin()) {
                return;
            }

            $base_url = defined('JLTMA_URL') ? JLTMA_URL : (defined('JLTMA_PRO_URL') ? untrailingslashit(JLTMA_PRO_URL) : '');
            $base_dir = defined('JLTMA_PATH') ? untrailingslashit(JLTMA_PATH) : (defined('JLTMA_PRO_PATH') ? untrailingslashit(JLTMA_PRO_PATH) : '');
            $version  = defined('JLTMA_VER') ? JLTMA_VER : (defined('JLTMA_PRO_VER') ? JLTMA_PRO_VER : '1.0.0');

            // Cache-bust by file mtime so a rebuilt bundle is picked up without a
            // plugin version bump (the editor otherwise serves the cached old JS).
            $flatten_rel = '/assets/js/modules/globals-flatten.min.js';
            $capture_rel = '/assets/js/modules/computed-style-capture.min.js';
            $copy_rel    = '/assets/js/modules/jltma-cross-copy-paste.min.js';
            $flatten_ver = ( $base_dir && file_exists( $base_dir . $flatten_rel ) ) ? $version . '.' . filemtime( $base_dir . $flatten_rel ) : $version;
            $capture_ver = ( $base_dir && file_exists( $base_dir . $capture_rel ) ) ? $version . '.' . filemtime( $base_dir . $capture_rel ) : $version;
            $copy_ver    = ( $base_dir && file_exists( $base_dir . $copy_rel ) ) ? $version . '.' . filemtime( $base_dir . $copy_rel ) : $version;

            wp_enqueue_script('jltma-magic-copy-flatten', $base_url . $flatten_rel, [], $flatten_ver, true);
            wp_enqueue_script('jltma-magic-copy-capture', $base_url . $capture_rel, [], $capture_ver, true);
            wp_enqueue_script('jltma-magic-copy', $base_url . $copy_rel, ['elementor-editor', 'jltma-magic-copy-flatten', 'jltma-magic-copy-capture'], $copy_ver, true);
            wp_localize_script('jltma-magic-copy', 'jltma_cp_xd', [
                'ajaxurl'  => admin_url('admin-ajax.php'),
                'adminurl' => admin_url('admin.php'),
                'nonce'    => wp_create_nonce('jltma_magic_copy'),
                'rest_nonce' => wp_create_nonce('wp_rest'),
                // Current-site clipboard endpoint: this plugin's relay route, which
                // hands off to the Site Importer's /masteraddons/v2/clipboard when that
                // plugin is active (see relay.php). Not resolved here on purpose:
                // rest_get_server() would fire rest_api_init inside the editor page.
                'clipboard_url' => esc_url_raw( apply_filters( 'jltma_magic_copy_clipboard_url', rest_url( 'masteraddons/v1/magic-copy' ) ) ),
                // Back-compat: legacy central relay (older builds). Unused when
                // clipboard_url is present.
                'relay_url' => esc_url_raw( apply_filters( 'jltma_magic_copy_relay_url', '' ) ),
                'message'  => [
                    'copy'        => esc_html__('Element copied successfully!', 'master-addons'),
                    'import_wait' => esc_html__('Processing media import! Please wait', 'master-addons'),
                    'paste'       => esc_html__('Element pasted successfully!', 'master-addons'),
                    'error'       => esc_html__('Something went wrong!', 'master-addons'),
                    'empty_copy'  => esc_html__('No copied element found!', 'master-addons'),
                    'storage_key' => 'jltma-cross-domain-copy-paste-key',
                ],
            ]);
        }
    }

    new JLTMA_Magic_Copy();
}
