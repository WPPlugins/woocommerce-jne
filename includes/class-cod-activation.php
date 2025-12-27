<?php
/**
 * AgenWebsite Shipping - COD Activation
 * Handles COD (Cash on Delivery) feature activation and management
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_COD_Activation')):

    class AWShipping_COD_Activation
    {
        /**
         * KYC Portal URL
         *
         * @var string
         */
        private $kyc_url = 'https://kyc.agenwebsite.com';

        /**
         * Constructor
         */
        public function __construct()
        {
            // Register AJAX handlers
            add_action('wp_ajax_aw_shipping_activate_cod', array($this, 'ajax_activate_cod'));
            add_action('wp_ajax_aw_shipping_deactivate_cod', array($this, 'ajax_deactivate_cod'));
            add_action('wp_ajax_aw_shipping_get_cod_status', array($this, 'ajax_get_cod_status'));
            add_action('wp_ajax_aw_shipping_get_kyc_url', array($this, 'ajax_get_kyc_url'));
        }

        /**
         * Check if COD is enabled for this store
         *
         * @return bool
         */
        public function is_cod_enabled()
        {
            return get_option('aw_shipping_cod_enabled', false);
        }

        /**
         * Check if user is KYC verified (required for COD)
         *
         * @return bool
         */
        public function is_kyc_verified()
        {
            $kyc_status = $this->get_kyc_status();
            return $kyc_status && isset($kyc_status['status']) && $kyc_status['status'] === 'verified';
        }

        /**
         * Get KYC status from API
         *
         * @return array|null
         */
        public function get_kyc_status()
        {
            $cached = get_transient('aw_shipping_kyc_status');
            if ($cached !== false) {
                return $cached;
            }

            $license = aw_shipping_license();
            if (empty($license)) {
                return null;
            }

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/payment/kyc/status', array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'license' => $license,
                    'product' => 'agenwebsite-shipping',
                )),
            ));

            if (is_wp_error($response)) {
                return null;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200 && isset($body['status']) && $body['status'] === 'success') {
                $status = $body['data'];
                set_transient('aw_shipping_kyc_status', $status, 5 * MINUTE_IN_SECONDS);
                return $status;
            }

            return null;
        }

        /**
         * Get COD eligibility and status from API
         *
         * @return array|null
         */
        public function get_cod_status()
        {
            $license = aw_shipping_license();
            if (empty($license)) {
                return null;
            }

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/shipment/cod/status', array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'license' => $license,
                    'product' => 'agenwebsite-shipping',
                )),
            ));

            if (is_wp_error($response)) {
                return array(
                    'cod_enabled' => false,
                    'cod_eligible' => false,
                    'pending_settlement' => 0,
                    'reason' => 'Gagal terhubung ke server',
                );
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200 && isset($body['status']) && $body['status'] === 'success') {
                return $body['data'];
            }

            return array(
                'cod_enabled' => false,
                'cod_eligible' => false,
                'pending_settlement' => 0,
                'reason' => $body['message'] ?? 'Gagal mendapatkan status COD',
            );
        }

        /**
         * Generate KYC portal URL with token
         *
         * @return string|null
         */
        public function generate_kyc_url()
        {
            $license = aw_shipping_license();
            if (empty($license)) {
                return null;
            }

            // Get site info
            $site_url = get_site_url();
            $admin_email = get_option('admin_email');

            // Build KYC URL with params
            $params = array(
                'license' => $license,
                'product' => 'agenwebsite-shipping',
                'callback_url' => admin_url('admin.php?page=aw-setup&step=cod-activation&kyc_callback=1'),
                'site_url' => $site_url,
                'email' => $admin_email,
            );

            // Generate token for secure handoff
            $token = wp_create_nonce('aw_kyc_token_' . $license);
            $params['token'] = $token;

            return add_query_arg($params, $this->kyc_url);
        }

        /**
         * Activate COD for this store
         *
         * @return array
         */
        public function activate_cod()
        {
            // Check KYC first
            if (!$this->is_kyc_verified()) {
                return array(
                    'success' => false,
                    'message' => 'KYC verification required',
                    'kyc_required' => true,
                    'kyc_url' => $this->generate_kyc_url(),
                );
            }

            $license = aw_shipping_license();

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/shipment/cod/activate', array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'license' => $license,
                    'product' => 'agenwebsite-shipping',
                    'action' => 'activate',
                )),
            ));

            if (is_wp_error($response)) {
                return array(
                    'success' => false,
                    'message' => $response->get_error_message(),
                );
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200 && isset($body['status']) && $body['status'] === 'success') {
                update_option('aw_shipping_cod_enabled', true);
                update_option('aw_shipping_cod_activated_at', current_time('timestamp'));

                return array(
                    'success' => true,
                    'message' => 'COD berhasil diaktifkan',
                    'data' => $body['data'] ?? null,
                );
            }

            return array(
                'success' => false,
                'message' => $body['message'] ?? 'Gagal mengaktifkan COD',
            );
        }

        /**
         * Deactivate COD for this store
         *
         * @return array
         */
        public function deactivate_cod()
        {
            $license = aw_shipping_license();

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/shipment/cod/deactivate', array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'license' => $license,
                    'product' => 'agenwebsite-shipping',
                    'action' => 'deactivate',
                )),
            ));

            if (is_wp_error($response)) {
                return array(
                    'success' => false,
                    'message' => $response->get_error_message(),
                );
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200 && isset($body['status']) && $body['status'] === 'success') {
                update_option('aw_shipping_cod_enabled', false);
                delete_option('aw_shipping_cod_activated_at');

                return array(
                    'success' => true,
                    'message' => 'COD berhasil dinonaktifkan',
                );
            }

            return array(
                'success' => false,
                'message' => $body['message'] ?? 'Gagal menonaktifkan COD',
            );
        }

        /**
         * AJAX: Activate COD
         */
        public function ajax_activate_cod()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            $result = $this->activate_cod();

            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result);
            }
        }

        /**
         * AJAX: Deactivate COD
         */
        public function ajax_deactivate_cod()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            $result = $this->deactivate_cod();

            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result);
            }
        }

        /**
         * AJAX: Get COD status
         */
        public function ajax_get_cod_status()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            $cod_status = $this->get_cod_status();
            $kyc_status = $this->get_kyc_status();

            wp_send_json_success(array(
                'cod' => $cod_status,
                'kyc' => $kyc_status,
                'cod_enabled_local' => $this->is_cod_enabled(),
                'kyc_verified' => $this->is_kyc_verified(),
            ));
        }

        /**
         * AJAX: Get KYC URL
         */
        public function ajax_get_kyc_url()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            $url = $this->generate_kyc_url();

            if ($url) {
                wp_send_json_success(array(
                    'url' => $url,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => 'Gagal membuat URL KYC',
                ));
            }
        }

        /**
         * Handle KYC callback
         */
        public function handle_kyc_callback()
        {
            if (!isset($_GET['kyc_callback']) || $_GET['kyc_callback'] != '1') {
                return;
            }

            // Clear KYC cache to refresh status
            delete_transient('aw_shipping_kyc_status');

            // Get fresh KYC status
            $kyc_status = $this->get_kyc_status();

            // Store callback result
            if ($kyc_status && $kyc_status['status'] === 'verified') {
                update_option('aw_shipping_kyc_verified', true);
                update_option('aw_shipping_kyc_verified_at', current_time('timestamp'));
            }
        }
    }

endif;

// Initialize the class
new AWShipping_COD_Activation();
