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
            add_action('wp_ajax_aw_shipping_get_recent_resi', array($this, 'ajax_get_recent_resi'));
            add_action('wp_ajax_aw_shipping_save_awb_config', array($this, 'ajax_save_awb_config'));
            add_action('wp_ajax_aw_shipping_get_deduction_history', array($this, 'ajax_get_deduction_history'));

            // API Log handlers
            add_action('wp_ajax_aw_shipping_get_api_logs', array($this, 'ajax_get_api_logs'));
            add_action('wp_ajax_aw_shipping_get_api_log_detail', array($this, 'ajax_get_api_log_detail'));
            add_action('wp_ajax_aw_shipping_clear_api_logs', array($this, 'ajax_clear_api_logs'));

            // Gamification task handlers
            add_action('wp_ajax_aw_shipping_get_tasks', array($this, 'ajax_get_tasks'));
            add_action('wp_ajax_aw_shipping_claim_task', array($this, 'ajax_claim_task'));
            add_action('wp_ajax_aw_shipping_acknowledge_task', array($this, 'ajax_acknowledge_task'));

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
            '/gamification/tasks',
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
                    'Content-Type' => 'application/json'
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
                // Detect error status in HTTP 200 response body
                if (isset($parsed_body['status']) && $parsed_body['status'] === 'error') {
                    return array(
                        'status' => 'error',
                        'message' => $parsed_body['message'] ?? 'Unknown error',
                        'error_code' => $parsed_body['error_code'] ?? null,
                        'data' => $parsed_body['data'] ?? null,
                    );
                }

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

            // Balance is read from the order-list AWB modal, so shop_manager
            // (fulfillment cap) may check it. Top-up stays admin-only.
            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/balance', array(
                'email' => $license_data['email'],
            ));

            if ($response['status'] === 'success') {
                $balance = $response['data']['available_balance'] ?? 0;

                /**
                 * The balance api-core just returned (`data` of /payment/balance). The
                 * "Resi pertama" checklist reads it (topped up yet?) without another call.
                 *
                 * @param array $data
                 */
                do_action('aw_shipping_balance_fetched', is_array($response['data']) ? $response['data'] : array());

                wp_send_json_success(array(
                    'balance' => $balance,
                    'available_balance' => $balance,
                    'reserved_balance' => $response['data']['reserved_balance'] ?? 0,
                    'total_topup' => $response['data']['total_topup'] ?? 0,
                    'total_spent' => $response['data']['total_spent'] ?? 0,
                    'formatted_balance' => 'Rp ' . number_format($balance, 0, ',', '.'),
                    'currency' => 'IDR',
                    'is_kyc_verified' => $response['data']['is_kyc_verified'] ?? false,
                    // Banner on the Saldo Wallet card; null = no banner.
                    'first_topup_bonus' => self::parse_first_topup_bonus($response['data']),
                    // Power-merchant monthly resi progress bar; null = hidden.
                    'power_merchant_progress' => self::parse_power_merchant_progress($response['data']),
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * First top-up bonus from the /payment/balance `data`:
         * `first_topup_bonus: {eligible: true, min_amount, bonus_amount}` (api-core). Anything
         * else (missing, eligible false, no positive bonus) means no banner.
         *
         * @param mixed $data
         * @return array|null {eligible, min_amount, bonus_amount, text}
         */
        public static function parse_first_topup_bonus($data)
        {
            if (!is_array($data) || empty($data['first_topup_bonus']) || !is_array($data['first_topup_bonus'])) {
                return null;
            }
            $bonus    = $data['first_topup_bonus'];
            $eligible = $bonus['eligible'] ?? false;
            if (!($eligible === true || $eligible === 1 || $eligible === '1' || $eligible === 'true')) {
                return null;
            }
            $min    = (isset($bonus['min_amount']) && is_numeric($bonus['min_amount'])) ? max(0, (int) round((float) $bonus['min_amount'])) : 0;
            $amount = (isset($bonus['bonus_amount']) && is_numeric($bonus['bonus_amount'])) ? max(0, (int) round((float) $bonus['bonus_amount'])) : 0;
            if ($amount <= 0) {
                return null;
            }
            $text = $min > 0
                ? sprintf('Top-up pertama minimal Rp%s dapat bonus saldo Rp%s', number_format($min, 0, ',', '.'), number_format($amount, 0, ',', '.'))
                : sprintf('Top-up pertama dapat bonus saldo Rp%s', number_format($amount, 0, ',', '.'));

            return array(
                'eligible'     => true,
                'min_amount'   => $min,
                'bonus_amount' => $amount,
                'text'         => $text,
            );
        }

        /**
         * Power-merchant monthly resi progress from /payment/balance `data`:
         * `power_merchant_progress: {enabled: true, month, resi_count, min_resi,
         * credit_per_resi, remaining_resi, qualified}` (api-core). Anything else
         * (missing, disabled, non-positive target/rate) means hidden.
         *
         * @param mixed $data
         * @return array|null
         */
        public static function parse_power_merchant_progress($data)
        {
            if (!is_array($data) || empty($data['power_merchant_progress']) || !is_array($data['power_merchant_progress'])) {
                return null;
            }
            $pm      = $data['power_merchant_progress'];
            $enabled = $pm['enabled'] ?? false;
            if (!($enabled === true || $enabled === 1 || $enabled === '1' || $enabled === 'true')) {
                return null;
            }
            $min_resi        = (isset($pm['min_resi']) && is_numeric($pm['min_resi'])) ? (int) round((float) $pm['min_resi']) : 0;
            $credit_per_resi = (isset($pm['credit_per_resi']) && is_numeric($pm['credit_per_resi'])) ? (int) round((float) $pm['credit_per_resi']) : 0;
            if ($min_resi <= 0 || $credit_per_resi <= 0) {
                return null;
            }

            $resi_count = (isset($pm['resi_count']) && is_numeric($pm['resi_count'])) ? max(0, (int) floor((float) $pm['resi_count'])) : 0;
            $remaining  = max(0, $min_resi - $resi_count);
            $qualified  = $resi_count >= $min_resi;
            $percent    = $qualified ? 100 : (int) min(99, floor(($resi_count / $min_resi) * 100));

            $month       = isset($pm['month']) && is_string($pm['month']) ? trim($pm['month']) : '';
            $month_label = '';
            if (preg_match('/^(\d{4})-(\d{2})$/', $month, $m)) {
                $months      = array('', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');
                $month_idx   = (int) $m[2];
                $month_label = isset($months[$month_idx]) ? ($months[$month_idx] . ' ' . $m[1]) : $month;
            }

            $rate_fmt = 'Rp' . number_format($credit_per_resi, 0, ',', '.');
            if ($qualified) {
                $status_text = sprintf(
                    'Target tercapai! %s resi kurir reguler/kargo bulan ini masuk hitungan kredit %s/resi (cair otomatis tanggal 1).',
                    number_format($resi_count, 0, ',', '.'),
                    $rate_fmt
                );
            } elseif ($resi_count === 0) {
                $status_text = sprintf(
                    'Kirim %s resi kurir reguler/kargo bulan ini untuk dapat kredit ongkir %s/resi (cair otomatis tanggal 1).',
                    number_format($min_resi, 0, ',', '.'),
                    $rate_fmt
                );
            } else {
                $status_text = sprintf(
                    '%s resi kurir reguler/kargo lagi untuk dapat kredit ongkir %s/resi (cair otomatis tanggal 1).',
                    number_format($remaining, 0, ',', '.'),
                    $rate_fmt
                );
            }

            return array(
                'enabled'         => true,
                'month'           => $month,
                'month_label'     => $month_label,
                'resi_count'      => $resi_count,
                'min_resi'        => $min_resi,
                'credit_per_resi' => $credit_per_resi,
                'remaining_resi'  => $remaining,
                'qualified'       => $qualified,
                'percent'         => $percent,
                'counter_text'    => sprintf('%s / %s resi', number_format($resi_count, 0, ',', '.'), number_format($min_resi, 0, ',', '.')),
                'reward_text'     => $rate_fmt . '/resi',
                'status_text'     => $status_text,
            );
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
                $admin_fee = intval($response['data']['admin_fee'] ?? 0);
                $total_amount = intval($response['data']['total_amount'] ?? ($amount + $admin_fee));
                wp_send_json_success(array(
                    'transaction_id' => $response['data']['transaction_id'] ?? '',
                    'payment_url' => $response['data']['payment_url'] ?? '',
                    'qr_string' => $response['data']['qr_string'] ?? '',
                    'reference' => $response['data']['reference'] ?? '',
                    'amount' => $amount,
                    'admin_fee' => $admin_fee,
                    'total_amount' => $total_amount,
                    'formatted_amount' => 'Rp ' . number_format($amount, 0, ',', '.'),
                    'formatted_admin_fee' => 'Rp ' . number_format($admin_fee, 0, ',', '.'),
                    'formatted_total' => 'Rp ' . number_format($total_amount, 0, ',', '.'),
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

            // The API looks up by transaction_id; accept it (fallback to legacy 'reference' param)
            $transaction_id = isset($_POST['transaction_id']) ? sanitize_text_field($_POST['transaction_id']) : '';
            if (empty($transaction_id) && isset($_POST['reference'])) {
                $transaction_id = sanitize_text_field($_POST['reference']);
            }

            if (empty($transaction_id)) {
                wp_send_json_error(array('message' => 'Transaction ID is required'));
            }

            $license_data = $this->get_license_data();

            $response = $this->api_request('/payment/topup/status', array(
                'email' => $license_data['email'],
                'transaction_id' => $transaction_id,
            ));

            if ($response['status'] === 'success') {
                $amount = $response['data']['topup_amount'] ?? ($response['data']['amount'] ?? 0);
                wp_send_json_success(array(
                    'status' => $response['data']['status'] ?? 'pending',
                    'amount' => $amount,
                    'formatted_amount' => 'Rp ' . number_format($amount, 0, ',', '.'),
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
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
         * Transaction types of the balance history (`/payment/deduction/history`): which
         * way each one moves the balance and how the Riwayat Saldo tab labels it. This is
         * the only list. The tab's JS never branches on `transaction_type`, it renders the
         * fields describe_ledger_entry() puts on every row.
         *
         * - direction:  'credit' (adds to the balance) or 'debit' (takes from it).
         * - badge:      suffix of the badge CSS class (`aw-badge-{badge}`).
         * - order_link: the row's order_id is a WooCommerce order, so its trailing number
         *   links to the order edit screen. Off where it is a period, task, license or
         *   transfer reference (credit_power_merchant sends e.g. "PM-2026-11").
         *
         * @return array
         */
        public static function ledger_types()
        {
            return array(
                'deduction'             => array('direction' => 'debit',  'label' => 'Pemotongan',                      'badge' => 'deduction', 'order_link' => true),
                'adjustment'            => array('direction' => 'debit',  'label' => 'Penyesuaian',                     'badge' => 'deduction', 'order_link' => true),
                'payment_credit'        => array('direction' => 'credit', 'label' => 'Pengembalian',                    'badge' => 'credit',    'order_link' => true),
                'refund'                => array('direction' => 'credit', 'label' => 'Refund',                          'badge' => 'refund',    'order_link' => true),
                'claim'                 => array('direction' => 'credit', 'label' => 'Klaim',                           'badge' => 'claim',     'order_link' => true),
                'gamification_reward'   => array('direction' => 'credit', 'label' => 'Reward Misi',                     'badge' => 'reward',    'order_link' => false),
                // api-core Rilis A wallet levers.
                'bonus_first_topup'     => array('direction' => 'credit', 'label' => 'Bonus top-up pertama',            'badge' => 'reward',    'order_link' => false),
                'credit_power_merchant' => array('direction' => 'credit', 'label' => 'Kredit toko pengirim besar',      'badge' => 'reward',    'order_link' => false),
                'renewal_debit'         => array('direction' => 'debit',  'label' => 'Perpanjangan lisensi dari saldo', 'badge' => 'deduction', 'order_link' => false),
                'renewal_reverse'       => array('direction' => 'credit', 'label' => 'Pembatalan perpanjangan lisensi', 'badge' => 'credit',    'order_link' => false),
                // COD balance.
                'cod_transfer'          => array('direction' => 'credit', 'label' => 'Pindahan dari saldo COD',         'badge' => 'credit',    'order_link' => false),
                'cod_return_charge'     => array('direction' => 'debit',  'label' => 'Biaya retur COD',                 'badge' => 'deduction', 'order_link' => true),
            );
        }

        /**
         * Sign, label and badge of one balance-history row, from ledger_types(). A row
         * without a type is a legacy deduction. An unknown (future) type gets a neutral
         * label and takes its sign from the amount: negative is a debit, anything else is
         * shown unsigned rather than guessed (known types send positive amounts for debits
         * too). Amounts are displayed absolute; the sign comes from the direction.
         *
         * @param array $tx Raw row from /payment/deduction/history.
         * @return array {transaction_type, direction, is_credit, type_label, type_title, badge, order_link, formatted_total}
         */
        public static function describe_ledger_entry($tx)
        {
            $raw_type = $tx['transaction_type'] ?? '';
            $raw_type = is_scalar($raw_type) ? trim((string) $raw_type) : 'invalid';
            $type     = $raw_type === '' ? 'deduction' : sanitize_key($raw_type);
            $types    = self::ledger_types();
            $known    = isset($types[$type]);
            $amount   = (isset($tx['total_amount']) && is_numeric($tx['total_amount'])) ? (float) $tx['total_amount'] : 0.0;

            $entry = $known ? $types[$type] : array(
                'direction'  => $amount < 0 ? 'debit' : 'neutral',
                'label'      => 'Transaksi lainnya',
                'badge'      => 'neutral',
                'order_link' => false,
            );

            // Badge tooltip: the refund reason, else the raw type of an unknown row (for support).
            $reason = (isset($tx['refund_reason']) && is_scalar($tx['refund_reason'])) ? trim((string) $tx['refund_reason']) : '';
            $prefix = array('credit' => '+Rp ', 'debit' => '-Rp ', 'neutral' => 'Rp ');

            return array(
                'transaction_type' => $type,
                'direction'        => $entry['direction'],
                'is_credit'        => $entry['direction'] === 'credit',
                'type_label'       => $entry['label'],
                'type_title'       => $reason !== '' ? $reason : ($known ? '' : $raw_type),
                'badge'            => $entry['badge'],
                'order_link'       => $entry['order_link'],
                'formatted_total'  => $prefix[$entry['direction']] . number_format(abs($amount), 0, ',', '.'),
            );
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
                    if (!is_array($tx)) {
                        continue;
                    }

                    // Sign, label, badge and order link, from the one type map.
                    $entry = self::describe_ledger_entry($tx);
                    $transaction_type = $entry['transaction_type'];
                    $total_amount = $tx['total_amount'] ?? 0;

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
                        'formatted_total' => $entry['formatted_total'],
                        'formatted_date' => isset($tx['createdAt']) ? (new DateTime($tx['createdAt']))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d M Y H:i') : '-',
                        'transaction_type' => $transaction_type,
                        'type_label' => $entry['type_label'],
                        'type_title' => $entry['type_title'],
                        'badge' => $entry['badge'],
                        'direction' => $entry['direction'],
                        'is_credit' => $entry['is_credit'],
                        'order_link' => $entry['order_link'],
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
         * Proxies to POST /v2/gamification/tasks
         *
         * @return void
         * @since 2.4.0
         */
        public function ajax_get_tasks()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $response = $this->api_request('/gamification/tasks', array());

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? __('Gagal memuat misi', 'agenwebsite-shipping'),
                ));
            }
        }

        /**
         * AJAX: Claim a gamification task
         *
         * Proxies to POST /v2/gamification/claim
         *
         * @return void
         * @since 2.4.0
         */
        public function ajax_claim_task()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $task_id = isset($_POST['task_id']) ? sanitize_text_field($_POST['task_id']) : '';

            if (empty($task_id)) {
                wp_send_json_error(array('message' => __('Task ID diperlukan', 'agenwebsite-shipping')));
            }

            $response = $this->api_request('/gamification/claim', array(
                'task_id' => $task_id,
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? __('Gagal mengklaim misi', 'agenwebsite-shipping'),
                    'error_code' => $response['error_code'] ?? null,
                ));
            }
        }

        /**
         * AJAX: Acknowledge a gamification task claim
         *
         * Proxies to POST /v2/gamification/acknowledge
         *
         * @return void
         * @since 2.4.0
         */
        public function ajax_acknowledge_task()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $claim_id = isset($_POST['claim_id']) ? sanitize_text_field($_POST['claim_id']) : '';

            if (empty($claim_id)) {
                wp_send_json_error(array('message' => __('Claim ID diperlukan', 'agenwebsite-shipping')));
            }

            $response = $this->api_request('/gamification/acknowledge', array(
                'claim_id' => $claim_id,
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? __('Gagal mengonfirmasi klaim', 'agenwebsite-shipping'),
                ));
            }
        }

    }

endif;

// Instantiate the wallet class
new AWShipping_Wallet();
