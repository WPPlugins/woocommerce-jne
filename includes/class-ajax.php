<?php
/**
 * AgenWebsite Shipping Settings
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Ajax')):

    class AWShipping_Ajax
    {

        /* @var string */
        private static $nonce_admin = 'aw_shipping_nonce';

        /**
         * Constructor
         *
         * @return void
         * @since 1.0.0
         */
        public function __construct()
        {
            // ajax_event => nopriv
            $ajax_event_loop = array(
                'license_status' => false,
                'search_data' => true
            );
            foreach ($ajax_event_loop as $ajax_event => $nopriv) {
                add_action('wp_ajax_agenwebsite_shipping_' . $ajax_event, array(__CLASS__, $ajax_event));
                if ($nopriv) {
                    add_action('wp_ajax_nopriv_agenwebsite_shipping_' . $ajax_event, array(__CLASS__, $ajax_event));
                }
            }
        }

        public static function license_status()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            $output = array(
                'status' => 'error',
                'message' => 'Invalid request'
            );

            $options = aw_shipping_options();
            $license = $options['license'] ?? '';

            if ($license) {
                $starttime = microtime(true);

                $api = new AWShipping_Api();

                $body = [
                    'license' => $license
                ];

                $response = $api->remote_post('license', [], $body);

                $stoptime = microtime(true);
                $response_access = floor(($stoptime - $starttime) * 1000);
                $result['result']['response_access_time'] = $response_access . "ms";

                $data = [
                    'message' => $response['message'],
                    'success' => $response['status'] == 'success' ? true : false,
                    'result' => $response['result']
                ];

                ob_start();
                require_once aw_shipping_plugin_path() . '/views/settings/license-product-status.php';
                $output['message'] = ob_get_clean();

                $output['status'] = 'success';
            }

            wp_send_json($output);
            wp_die();
        }

        public static function search_data()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            $output = array(
                'status' => 'error',
                'message' => 'Terjadi kesalahan saat mengambil data silahkan coba lagi'
            );


            $options = aw_shipping_options();
            $license = $options['license'] ?? '';

            if ($license) {
                $starttime = microtime(true);

                $api = new AWShipping_Api();
                $body = [
                    'keyword' => sanitize_text_field($_POST['q']['term']),
                    'latlng' => sanitize_text_field($_POST['latlng']),
                ];
                $response = $api->remote_post('search_data', [], $body);
                if ($response['status'] == 'success') {
                    $output['status'] = 'success';
                    $output['data'] = $response['result'];
                    $output['message'] = 'Data berhasil diambil';
                }
            }

            wp_send_json($output);
            wp_die();
        }
    }

    new AWShipping_Ajax();
endif;
