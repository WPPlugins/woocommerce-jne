<?php
/**
 * AgenWebsite Shipping - Smart Store Analysis
 * Sends store URL to API for AI-powered risk analysis
 * The AI fetches and analyzes the website directly via urlContext
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Smart_Analysis')):

    class AWShipping_Smart_Analysis
    {
        /**
         * Constructor
         */
        public function __construct()
        {
            // Register AJAX handlers
            add_action('wp_ajax_aw_shipping_smart_analysis', array($this, 'ajax_run_analysis'));
            add_action('wp_ajax_aw_shipping_retry_analysis', array($this, 'ajax_retry_analysis'));
            add_action('wp_ajax_aw_shipping_get_analysis_status', array($this, 'ajax_get_analysis_status'));
        }

        /**
         * Collect store data for analysis
         * Simplified: Only URL and products_count are sent to API
         * The AI fetches and analyzes the website directly via urlContext
         *
         * @return array
         */
        public function collect_store_data()
        {
            $store_data = array(
                'url' => get_site_url(),
                'products_count' => $this->get_products_count(),
            );

            return $store_data;
        }

        /**
         * Get total products count
         *
         * @return int
         */
        private function get_products_count()
        {
            $count = wp_count_posts('product');
            return isset($count->publish) ? intval($count->publish) : 0;
        }

        /**
         * Run store analysis via API
         *
         * @param array $store_data
         * @return array
         */
        public function run_analysis($store_data = null)
        {
            if (is_null($store_data)) {
                $store_data = $this->collect_store_data();
            }

            $license = aw_shipping_license();

            $body = array(
                'license' => $license,
                'product' => 'agenwebsite-shipping',
                'store_data' => $store_data,
            );

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/shipment/store-analysis', array(
                'timeout' => 60,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    // Hyphenated like AWShipping_Api: nginx drops header names with underscores.
                    'plugin-version' => AW_SHIPPING_VERSION,
                    'site-url' => get_site_url(),
                ),
                'body' => wp_json_encode($body),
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
                // Store analysis result
                $analysis_result = $body['data'];
                update_option('aw_shipping_analysis_result', $analysis_result);
                update_option('aw_shipping_analysis_timestamp', current_time('timestamp'));

                return array(
                    'success' => true,
                    'data' => $analysis_result,
                );
            }

            return array(
                'success' => false,
                'message' => $body['message'] ?? 'Gagal menganalisis toko',
            );
        }

        /**
         * Get stored analysis result
         *
         * @return array|null
         */
        public function get_analysis_result()
        {
            return get_option('aw_shipping_analysis_result', null);
        }

        /**
         * Check if store can retry analysis
         *
         * @return bool
         */
        public function can_retry_analysis()
        {
            $result = $this->get_analysis_result();

            if (!$result) {
                return true;
            }

            // Can retry if result is "development" and can_retry is true
            if (isset($result['result']) && $result['result'] === 'development') {
                return isset($result['can_retry']) && $result['can_retry'];
            }

            return false;
        }

        /**
         * AJAX: Run smart analysis
         */
        public function ajax_run_analysis()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            // Collect store data
            $store_data = $this->collect_store_data();

            // Run analysis
            $result = $this->run_analysis($store_data);

            if ($result['success']) {
                wp_send_json_success(array(
                    'message' => 'Analisis berhasil',
                    'data' => $result['data'],
                    'store_data' => $store_data,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $result['message'],
                ));
            }
        }

        /**
         * AJAX: Retry analysis
         */
        public function ajax_retry_analysis()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            if (!$this->can_retry_analysis()) {
                wp_send_json_error(array('message' => 'Tidak dapat mengulang analisis'));
                return;
            }

            // Clear previous result
            delete_option('aw_shipping_analysis_result');
            delete_option('aw_shipping_analysis_timestamp');

            // Run new analysis
            $store_data = $this->collect_store_data();
            $result = $this->run_analysis($store_data);

            if ($result['success']) {
                wp_send_json_success(array(
                    'message' => 'Analisis ulang berhasil',
                    'data' => $result['data'],
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $result['message'],
                ));
            }
        }

        /**
         * AJAX: Get analysis status
         */
        public function ajax_get_analysis_status()
        {
            check_ajax_referer('aw-wizard-nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return;
            }

            $result = $this->get_analysis_result();
            $timestamp = get_option('aw_shipping_analysis_timestamp', 0);

            if ($result) {
                wp_send_json_success(array(
                    'has_result' => true,
                    'data' => $result,
                    'timestamp' => $timestamp,
                    'can_retry' => $this->can_retry_analysis(),
                ));
            } else {
                wp_send_json_success(array(
                    'has_result' => false,
                ));
            }
        }

        /**
         * Check if user is approved for fulfillment
         *
         * @return bool
         */
        public function is_approved()
        {
            $result = $this->get_analysis_result();
            return $result && isset($result['result']) && $result['result'] === 'approved';
        }

        /**
         * Check if user is pending review
         *
         * @return bool
         */
        public function is_pending_review()
        {
            $result = $this->get_analysis_result();
            return $result && isset($result['result']) && $result['result'] === 'pending_review';
        }

        /**
         * Check if user is in development (can retry)
         *
         * @return bool
         */
        public function is_development()
        {
            $result = $this->get_analysis_result();
            return $result && isset($result['result']) && $result['result'] === 'development';
        }

        /**
         * Check if user can use fulfillment features
         * Approved = full access
         * Pending Review = dashboard only, no shipment
         * Development = no access
         *
         * @return bool
         */
        public function can_use_fulfillment()
        {
            return $this->is_approved();
        }

        /**
         * Check if user can access dashboard (but not shipment)
         *
         * @return bool
         */
        public function can_access_dashboard()
        {
            return $this->is_approved() || $this->is_pending_review();
        }

        /**
         * Check eligibility via API (for store analysis status)
         * Called on page load - synchronous
         *
         * @return array Eligibility data with keys: eligible, analysis_status, risk_level, risk_score, message
         */
        public function check_eligibility_api()
        {
            $license = aw_shipping_license();

            $response = wp_remote_post(AW_SHIPPING_API_URL . '/shipment/eligibility', array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(
                    'license' => $license,
                    'product' => 'agenwebsite-shipping',
                    'action' => 'store_analysis',
                )),
            ));

            // Default response for errors
            $default = array(
                'eligible' => false,
                'analysis_status' => 'error',
                'risk_level' => null,
                'risk_score' => null,
                'message' => 'Failed to check eligibility',
            );

            if (is_wp_error($response)) {
                $default['message'] = $response->get_error_message();
                return $default;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200 && isset($body['status']) && $body['status'] === 'success') {
                return array(
                    'eligible' => $body['data']['eligible'] ?? false,
                    'analysis_status' => $body['data']['analysis_status'] ?? 'not_analyzed',
                    'risk_level' => $body['data']['risk_level'] ?? null,
                    'risk_score' => $body['data']['risk_score'] ?? null,
                    'message' => $body['data']['message'] ?? '',
                );
            }

            $default['message'] = $body['message'] ?? 'Unknown error';
            return $default;
        }
    }

endif;

// Initialize the class
new AWShipping_Smart_Analysis();
