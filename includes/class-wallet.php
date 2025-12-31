<?php
/**
 * AgenWebsite Shipping Wallet
 *
 * Handles wallet/balance operations for the fulfillment feature
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Wallet')) :

    class AWShipping_Wallet
    {
        /**
         * Product name
         */
        private $product = 'agenwebsite-shipping';

        /**
         * Constructor
         *
         * @return void
         * @since 2.2.0
         */
        public function __construct()
        {
            // Register AJAX handlers
            add_action('wp_ajax_aw_shipping_get_balance', array($this, 'ajax_get_balance'));
            add_action('wp_ajax_aw_shipping_create_topup', array($this, 'ajax_create_topup'));
            add_action('wp_ajax_aw_shipping_topup_history', array($this, 'ajax_topup_history'));
            add_action('wp_ajax_aw_shipping_check_topup_status', array($this, 'ajax_check_topup_status'));
            add_action('wp_ajax_aw_shipping_get_kyc_status', array($this, 'ajax_get_kyc_status'));
            add_action('wp_ajax_aw_shipping_get_recent_resi', array($this, 'ajax_get_recent_resi'));
            add_action('wp_ajax_aw_shipping_get_cod_status', array($this, 'ajax_get_cod_status'));
            add_action('wp_ajax_aw_shipping_save_awb_config', array($this, 'ajax_save_awb_config'));
            add_action('wp_ajax_aw_shipping_get_deduction_history', array($this, 'ajax_get_deduction_history'));

            // API Log handlers
            add_action('wp_ajax_aw_shipping_get_api_logs', array($this, 'ajax_get_api_logs'));
            add_action('wp_ajax_aw_shipping_get_api_log_detail', array($this, 'ajax_get_api_log_detail'));
            add_action('wp_ajax_aw_shipping_clear_api_logs', array($this, 'ajax_clear_api_logs'));

            // Gamification handlers
            add_action('wp_ajax_aw_shipping_get_gamification_tasks', array($this, 'ajax_get_gamification_tasks'));
        }

        /**
         * Get license data
         *
         * @return array
         */
        private function get_license_data()
        {
            $license = get_option('aw_shipping_license', array());
            return array(
                'code' => aw_shipping_license(),
                'email' => isset($license['email']) ? $license['email'] : '',
                'type' => isset($license['type']) ? $license['type'] : 'free',
            );
        }

        /**
         * Endpoints to exclude from API logging
         */
        private $no_log_endpoints = array(
            '/payment/balance',
            '/payment/topup/history',
            '/payment/deduction/history',
            '/v2/gamification/tasks',
        );

        /**
         * Make API request
         *
         * @param string $endpoint
         * @param array $body
         * @param string $method
         * @return array
         */
        private function api_request($endpoint, $body = array(), $method = 'POST')
        {
            // Initialize API logger (skip for certain endpoints)
            $should_log = !in_array($endpoint, $this->no_log_endpoints);
            $logger = null;
            $log_id = null;

            if ($should_log) {
                $logger = AWShipping_API_Logger::get_instance();
                $log_id = $logger->log_request($endpoint, $body, $method);
            }

            $license_data = $this->get_license_data();

            $body['license'] = $license_data['code'];
            $body['product'] = $this->product;

            $args = array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'User-Agent' => sprintf('AgenWebsite;%s;%s', parse_url(get_site_url(), PHP_URL_HOST), '2.2.0'),
                ),
                'body' => json_encode($body),
            );

            $url = AW_SHIPPING_API_URL . $endpoint;

            if ($method === 'POST') {
                $response = wp_remote_post($url, $args);
            } else {
                $response = wp_remote_get($url, $args);
            }

            // Log response (only if logging is enabled for this endpoint)
            if ($should_log && $logger && $log_id) {
                $http_code = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);
                $logger->log_response($log_id, $response, $http_code);
            }

            if (is_wp_error($response)) {
                return array(
                    'status' => 'error',
                    'message' => 'Gagal terhubung ke server: ' . $response->get_error_message(),
                );
            }

            $response_body = wp_remote_retrieve_body($response);
            $code = wp_remote_retrieve_response_code($response);

            $parsed_body = json_decode($response_body, true);

            // Accept 200 and 201 as success codes
            if ($code >= 200 && $code < 300) {
                // Check if API returned success status in body
                if (isset($parsed_body['status']) && $parsed_body['status'] === 'success') {
                    return array(
                        'status' => 'success',
                        'data' => $parsed_body['data'] ?? $parsed_body,
                        'message' => $parsed_body['message'] ?? 'Success',
                        'pagination' => $parsed_body['pagination'] ?? null,
                        'summary' => $parsed_body['summary'] ?? null,
                    );
                }
                // Fallback for APIs that don't have status field
                return array(
                    'status' => 'success',
                    'data' => $parsed_body['data'] ?? $parsed_body,
                    'message' => $parsed_body['message'] ?? 'Success',
                    'pagination' => $parsed_body['pagination'] ?? null,
                    'summary' => $parsed_body['summary'] ?? null,
                );
            }

            return array(
                'status' => 'error',
                'message' => $parsed_body['message'] ?? 'Gagal terhubung ke server (HTTP ' . $code . ')',
            );
        }

        /**
         * AJAX: Get balance
         *
         * @return void
         */
        public function ajax_get_balance()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/balance', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                $balance = $response['data']['available_balance'] ?? 0;
                wp_send_json_success(array(
                    'balance' => $balance,
                    'available_balance' => $balance,
                    'reserved_balance' => $response['data']['reserved_balance'] ?? 0,
                    'total_topup' => $response['data']['total_topup'] ?? 0,
                    'total_spent' => $response['data']['total_spent'] ?? 0,
                    'formatted_balance' => 'Rp ' . number_format($balance, 0, ',', '.'),
                    'currency' => 'IDR',
                    'is_kyc_verified' => $response['data']['is_kyc_verified'] ?? false,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Create topup
         *
         * @return void
         */
        public function ajax_create_topup()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $amount = isset($_POST['amount']) ? intval($_POST['amount']) : 0;

            if ($amount < 10000) {
                wp_send_json_error(array('message' => 'Minimum topup adalah Rp 10.000'));
            }

            if ($amount > 100000000) {
                wp_send_json_error(array('message' => 'Maximum topup adalah Rp 100.000.000'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/topup', array(
                'email' => $license_data['email'],
                'amount' => $amount,
                'callback_url' => admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'),
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success(array(
                    'payment_url' => $response['data']['payment_url'] ?? '',
                    'reference' => $response['data']['reference'] ?? '',
                    'amount' => $amount,
                    'formatted_amount' => 'Rp ' . number_format($amount, 0, ',', '.'),
                    'expires_at' => $response['data']['expires_at'] ?? '',
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Get topup history
         *
         * @return void
         */
        public function ajax_topup_history()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10;

            $response = $this->api_request('/payment/topup/history', array(
                'page' => $page,
                'limit' => $limit,
                'callback_url' => admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'),
            ));

            if ($response['status'] === 'success') {
                // API returns transactions directly in data array
                $raw_transactions = is_array($response['data']) ? $response['data'] : array();
                $transactions = array();

                // Format transactions for frontend
                foreach ($raw_transactions as $tx) {
                    // Map API status to frontend status
                    // API returns: "paid", "pending", "expired", "failed"
                    // Frontend expects: "completed", "pending", "failed"
                    $api_status = $tx['status'] ?? 'pending';
                    $status = $api_status;
                    if ($api_status === 'paid') {
                        $status = 'completed';
                    } elseif ($api_status === 'expired') {
                        $status = 'failed';
                    }

                    $transactions[] = array(
                        'reference' => $tx['transaction_id'] ?? '',
                        'amount' => $tx['topup_amount'] ?? 0,
                        'admin_fee' => $tx['admin_fee'] ?? 0,
                        'total_amount' => $tx['total_amount'] ?? 0,
                        'formatted_amount' => 'Rp ' . number_format($tx['topup_amount'] ?? 0, 0, ',', '.'),
                        'formatted_total' => 'Rp ' . number_format($tx['total_amount'] ?? 0, 0, ',', '.'),
                        'status' => $status,
                        'payment_url' => $tx['payment_url'] ?? '',
                        'invoice_url' => $tx['payment_url'] ?? '', // Use payment_url as invoice for now
                        'formatted_date' => isset($tx['created_at']) ? date('d M Y H:i', strtotime($tx['created_at'])) : '-',
                        'paid_at' => $tx['paid_at'] ?? null,
                        'expires_at' => $tx['expires_at'] ?? null,
                        'created_at' => $tx['created_at'] ?? null,
                    );
                }

                wp_send_json_success(array(
                    'transactions' => $transactions,
                    'total' => $response['pagination']['total'] ?? count($transactions),
                    'page' => $response['pagination']['page'] ?? $page,
                    'limit' => $response['pagination']['limit'] ?? $limit,
                    'total_pages' => $response['pagination']['totalPages'] ?? 1,
                    'has_next' => $response['pagination']['hasNext'] ?? false,
                    'has_prev' => $response['pagination']['hasPrev'] ?? false,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Check topup status
         *
         * @return void
         */
        public function ajax_check_topup_status()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $reference = isset($_POST['reference']) ? sanitize_text_field($_POST['reference']) : '';

            if (empty($reference)) {
                wp_send_json_error(array('message' => 'Reference is required'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/topup/status', array(
                'email' => $license_data['email'],
                'reference' => $reference,
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success(array(
                    'status' => $response['data']['status'] ?? 'pending',
                    'amount' => $response['data']['amount'] ?? 0,
                    'formatted_amount' => 'Rp ' . number_format($response['data']['amount'] ?? 0, 0, ',', '.'),
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Get KYC status
         *
         * @return void
         */
        public function ajax_get_kyc_status()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/kyc/status', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                $is_verified = $response['data']['is_verified'] ?? false;

                wp_send_json_success(array(
                    'status' => $is_verified ? 'approved' : 'not_submitted',
                    'label' => $is_verified ? 'Terverifikasi' : 'Belum Diajukan',
                    'is_verified' => $is_verified,
                    'verified_at' => $response['data']['verified_at'] ?? null,
                    'kyc_url' => $response['data']['kyc_url'] ?? 'https://kyc.agenwebsite.com/?license=' . urlencode($license_data['code']),
                ));
            } else {
                wp_send_json_success(array(
                    'status' => 'not_submitted',
                    'label' => 'Belum Diajukan',
                    'is_verified' => false,
                    'kyc_url' => 'https://kyc.agenwebsite.com/?license=' . urlencode($license_data['code']),
                ));
            }
        }

        /**
         * AJAX: Get recent resi (AWBs)
         *
         * @return void
         */
        public function ajax_get_recent_resi()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 5;

            // Get orders with fulfillment tracking numbers
            $orders = wc_get_orders(array(
                'limit' => $limit,
                'orderby' => 'date',
                'order' => 'DESC',
                'meta_key' => '_aw_fulfillment_tracking_number',
                'meta_compare' => 'EXISTS',
            ));

            $resi_list = array();

            foreach ($orders as $order) {
                $tracking_number = $order->get_meta('_aw_fulfillment_tracking_number', true);
                $courier = $order->get_meta('_aw_fulfillment_courier', true);
                $status = $order->get_meta('_aw_fulfillment_status', true);

                if (empty($tracking_number)) {
                    continue;
                }

                // Map status to display label
                $status_labels = array(
                    'shipped' => 'Dikirim',
                    'in_transit' => 'Dalam Perjalanan',
                    'delivered' => 'Terkirim',
                    'pending' => 'Pending',
                );

                $resi_list[] = array(
                    'order_id' => $order->get_id(),
                    'tracking_number' => $tracking_number,
                    'courier' => strtoupper($courier),
                    'status' => $status ?: 'shipped',
                    'status_label' => $status_labels[$status] ?? 'Dikirim',
                    'date' => $order->get_date_created()->format('d M Y'),
                );
            }

            wp_send_json_success(array(
                'resi' => $resi_list,
                'count' => count($resi_list),
            ));
        }

        /**
         * AJAX: Get COD status
         *
         * @return void
         */
        public function ajax_get_cod_status()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/shipment/cod/status', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success(array(
                    'cod_enabled' => $response['data']['cod_enabled'] ?? false,
                    'cod_eligible' => $response['data']['cod_eligible'] ?? false,
                    'pending_settlement' => $response['data']['pending_settlement'] ?? 0,
                    'formatted_pending' => 'Rp ' . number_format($response['data']['pending_settlement'] ?? 0, 0, ',', '.'),
                    'next_settlement_date' => $response['data']['next_settlement_date'] ?? null,
                    'settlement_period' => $response['data']['settlement_period'] ?? 'T+7',
                ));
            } else {
                wp_send_json_success(array(
                    'cod_enabled' => false,
                    'cod_eligible' => false,
                    'pending_settlement' => 0,
                    'formatted_pending' => 'Rp 0',
                ));
            }
        }

        /**
         * Get balance (non-AJAX)
         *
         * @return array
         */
        public function get_balance()
        {
            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/balance', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                $balance = $response['data']['available_balance'] ?? 0;
                return array(
                    'balance' => $balance,
                    'available_balance' => $balance,
                    'reserved_balance' => $response['data']['reserved_balance'] ?? 0,
                    'formatted' => 'Rp ' . number_format($balance, 0, ',', '.'),
                    'is_kyc_verified' => $response['data']['is_kyc_verified'] ?? false,
                );
            }

            return array(
                'balance' => 0,
                'available_balance' => 0,
                'reserved_balance' => 0,
                'formatted' => 'Rp 0',
                'is_kyc_verified' => false,
            );
        }

        /**
         * Get KYC status (non-AJAX)
         *
         * @return array
         */
        public function get_kyc_status()
        {
            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/kyc/status', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                return array(
                    'status' => $response['data']['is_verified'] ? 'approved' : 'not_submitted',
                    'is_verified' => $response['data']['is_verified'] ?? false,
                    'verified_at' => $response['data']['verified_at'] ?? null,
                    'kyc_url' => $response['data']['kyc_url'] ?? null,
                );
            }

            return array(
                'status' => 'not_submitted',
                'is_verified' => false,
            );
        }

        /**
         * AJAX: Save AWB configuration
         *
         * @return void
         */
        public function ajax_save_awb_config()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            // Get existing settings
            $settings = get_option('aw_shipping_settings', array());

            // Get AWB data from POST
            $awb = isset($_POST['awb']) ? $_POST['awb'] : array();

            // Sanitize AWB settings (shipper info only)
            $awb_settings = array(
                'shipper' => array(
                    'name' => sanitize_text_field($awb['shipper']['name'] ?? ''),
                    'phone' => sanitize_text_field($awb['shipper']['phone'] ?? ''),
                    'email' => sanitize_email($awb['shipper']['email'] ?? ''),
                    'address' => sanitize_textarea_field($awb['shipper']['address'] ?? ''),
                    'province' => sanitize_text_field($awb['shipper']['province'] ?? ''),
                    'city' => sanitize_text_field($awb['shipper']['city'] ?? ''), // Combined: City, District, Subdistrict
                    'postcode' => sanitize_text_field($awb['shipper']['postcode'] ?? ''),
                ),
            );

            // Update settings
            $settings['awb'] = $awb_settings;

            // Save to database
            $saved = update_option('aw_shipping_settings', $settings);

            if ($saved) {
                wp_send_json_success(array(
                    'message' => __('Konfigurasi AWB berhasil disimpan', 'agenwebsite-shipping'),
                ));
            } else {
                // Check if the value is unchanged
                $current = get_option('aw_shipping_settings', array());
                if (isset($current['awb']) && $current['awb'] === $awb_settings) {
                    wp_send_json_success(array(
                        'message' => __('Konfigurasi AWB berhasil disimpan', 'agenwebsite-shipping'),
                    ));
                } else {
                    wp_send_json_error(array(
                        'message' => __('Gagal menyimpan konfigurasi', 'agenwebsite-shipping'),
                    ));
                }
            }
        }

        /**
         * AJAX: Get deduction history
         *
         * @return void
         */
        public function ajax_get_deduction_history()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10;

            $response = $this->api_request('/payment/deduction/history', array(
                'page' => $page,
                'limit' => $limit,
            ));

            if ($response['status'] === 'success') {
                $raw_transactions = is_array($response['data']) ? $response['data'] : array();
                $transactions = array();

                // Format transactions for frontend - only necessary fields
                foreach ($raw_transactions as $tx) {
                    $transaction_type = $tx['transaction_type'] ?? 'deduction';

                    // Credit types include: payment_credit, refund, gamification_reward
                    $is_credit = in_array($transaction_type, array('payment_credit', 'refund', 'gamification_reward'));
                    $total_amount = $tx['total_amount'] ?? 0;

                    // Format total with sign based on transaction type
                    $formatted_total = $is_credit
                        ? '+Rp ' . number_format($total_amount, 0, ',', '.')
                        : '-Rp ' . number_format($total_amount, 0, ',', '.');

                    // Get display label for transaction type
                    $type_labels = array(
                        'deduction' => 'Pemotongan',
                        'payment_credit' => 'Kredit Pembayaran',
                        'refund' => 'Refund',
                        'gamification_reward' => 'Reward Misi',
                        'adjustment' => 'Penyesuaian',
                    );
                    $type_label = isset($type_labels[$transaction_type]) ? $type_labels[$transaction_type] : ucfirst(str_replace('_', ' ', $transaction_type));

                    // For gamification rewards, use task title from metadata if available
                    $order_id = $tx['order_id'] ?? '';
                    $display_reference = $order_id;
                    if ($transaction_type === 'gamification_reward') {
                        $task_title = isset($tx['metadata']['task_title']) ? $tx['metadata']['task_title'] : '';
                        $display_reference = $task_title ? $task_title : $order_id;
                    }

                    $transactions[] = array(
                        'order_id' => $order_id,
                        'display_reference' => $display_reference,
                        'courier' => $tx['metadata']['courier'] ?? '-',
                        'airwaybill' => $tx['metadata']['airwaybill'] ?? '-',
                        'shipping_cost' => $tx['shipping_cost'] ?? 0,
                        'admin_fee' => $tx['admin_fee'] ?? 0,
                        'total_amount' => $total_amount,
                        'formatted_shipping' => 'Rp ' . number_format($tx['shipping_cost'] ?? 0, 0, ',', '.'),
                        'formatted_fee' => 'Rp ' . number_format($tx['admin_fee'] ?? 0, 0, ',', '.'),
                        'formatted_total' => $formatted_total,
                        'formatted_date' => isset($tx['createdAt']) ? (new DateTime($tx['createdAt']))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d M Y H:i') : '-',
                        'transaction_type' => $transaction_type,
                        'type_label' => $type_label,
                        'is_credit' => $is_credit,
                        'refund_reason' => $tx['refund_reason'] ?? '',
                    );
                }

                wp_send_json_success(array(
                    'transactions' => $transactions,
                    'total' => $response['pagination']['total'] ?? count($transactions),
                    'page' => $response['pagination']['page'] ?? $page,
                    'limit' => $response['pagination']['limit'] ?? $limit,
                    'total_pages' => $response['pagination']['totalPages'] ?? 1,
                    'has_next' => $response['pagination']['hasNext'] ?? false,
                    'has_prev' => $response['pagination']['hasPrev'] ?? false,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * Get deduction history (non-AJAX)
         *
         * @param int $limit
         * @return array
         */
        public function get_deduction_history($limit = 5)
        {
            $response = $this->api_request('/payment/deduction/history', array(
                'page' => 1,
                'limit' => $limit,
            ));

            if ($response['status'] === 'success') {
                return array(
                    'transactions' => $response['data'] ?? array(),
                    'summary' => $response['summary'] ?? array(),
                );
            }

            return array(
                'transactions' => array(),
                'summary' => array(),
            );
        }

        /**
         * AJAX: Get API logs
         *
         * @return void
         */
        public function ajax_get_api_logs()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
            $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
            $filters = array(
                'status' => isset($_POST['status']) ? sanitize_text_field($_POST['status']) : '',
                'endpoint' => isset($_POST['endpoint']) ? sanitize_text_field($_POST['endpoint']) : '',
                'date' => isset($_POST['date']) ? sanitize_text_field($_POST['date']) : '',
            );

            $logger = AWShipping_API_Logger::get_instance();
            $result = $logger->get_logs($page, $per_page, $filters);

            wp_send_json_success($result);
        }

        /**
         * AJAX: Get single API log detail
         *
         * @return void
         */
        public function ajax_get_api_log_detail()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $log_id = isset($_POST['log_id']) ? sanitize_text_field($_POST['log_id']) : '';

            if (empty($log_id)) {
                wp_send_json_error(array('message' => 'Log ID required'));
            }

            $logger = AWShipping_API_Logger::get_instance();
            $log = $logger->get_log_by_id($log_id);

            if (!$log) {
                wp_send_json_error(array('message' => 'Log not found'));
            }

            wp_send_json_success($log);
        }

        /**
         * AJAX: Clear all API logs
         *
         * @return void
         */
        public function ajax_clear_api_logs()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $logger = AWShipping_API_Logger::get_instance();
            $result = $logger->clear_all_logs();

            if ($result) {
                wp_send_json_success(array('message' => 'Semua log API berhasil dihapus'));
            } else {
                wp_send_json_error(array('message' => 'Gagal menghapus log'));
            }
        }

        /**
         * AJAX: Get gamification tasks
         *
         * API returns tasks with completion status already set per email.
         * 1 email = 1 gamification claim (regardless of how many licenses user has)
         *
         * @return void
         * @since 2.3.0
         */
        public function ajax_get_gamification_tasks()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/gamification/tasks', array(
                'email' => $license_data['email'],
                'domain' => parse_url(get_site_url(), PHP_URL_HOST),
            ));

            if ($response['status'] === 'success') {
                // API returns data as array of tasks directly
                // Each task already has 'completed' and 'completed_at' fields set by API
                $tasks = $response['data'] ?? array();

                // Count completed tasks
                $completed_count = 0;
                foreach ($tasks as $task) {
                    if (!empty($task['completed'])) {
                        $completed_count++;
                    }
                }

                wp_send_json_success(array(
                    'tasks' => $tasks,
                    'completed_count' => $completed_count,
                    'total_count' => count($tasks),
                ));
            } else {
                // Return error but frontend will show static fallback
                wp_send_json_error(array(
                    'message' => $response['message'] ?? 'Gagal memuat misi',
                ));
            }
        }
    }

endif;

// Instantiate the wallet class
new AWShipping_Wallet();
