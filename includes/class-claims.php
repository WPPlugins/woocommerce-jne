<?php
/**
 * AgenWebsite Shipping Claims (Klaim Paket)
 *
 * Handles package claim operations and display for merchants
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.4.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Claims')) :

    class AWShipping_Claims
    {
        /**
         * Product name
         */
        private $product = 'agenwebsite-shipping';

        /**
         * WordPress option key that remembers the merchant's last-used bank
         * details so the withdrawal modal can pre-fill them next time.
         */
        const BANK_DETAILS_OPTION = 'aw_shipping_claim_bank_details';

        /**
         * Transient holding the open (payable) + recently settled kendala for this
         * license, keyed by order id and airwaybill. Feeds the orders-list column and
         * the order-edit meta box without an API call per row.
         */
        const OPEN_PAYMENTS_TRANSIENT = 'aw_shipping_open_kendala';
        const OPEN_PAYMENTS_TTL = 600;       // 10 minutes
        const OPEN_PAYMENTS_ERROR_TTL = 120; // 2 minutes after an API failure

        /**
         * Per-request cache of the decoded transient.
         *
         * @var array|null
         */
        private static $open_payments_cache = null;

        /**
         * The instance created at load time (the constructor registers hooks, so
         * static helpers must reuse it instead of constructing a new one).
         *
         * @var AWShipping_Claims|null
         */
        private static $instance = null;

        /**
         * Constructor
         *
         * @return void
         * @since 2.4.0
         */
        public function __construct()
        {
            self::$instance = $this;

            // Register AJAX handlers
            add_action('wp_ajax_aw_shipping_get_claims', array($this, 'ajax_get_claims'));
            add_action('wp_ajax_aw_shipping_get_claim', array($this, 'ajax_get_claim'));
            add_action('wp_ajax_aw_shipping_request_claim_withdrawal', array($this, 'ajax_request_withdrawal'));

            // Kendala (selisih ongkir) payment
            add_action('wp_ajax_aw_shipping_get_kendala_payment_info', array($this, 'ajax_get_kendala_payment_info'));
            add_action('wp_ajax_aw_shipping_create_kendala_duitku', array($this, 'ajax_create_kendala_duitku'));
            add_action('wp_ajax_aw_shipping_check_kendala_payment', array($this, 'ajax_check_kendala_payment'));
            add_action('wp_ajax_aw_shipping_pay_kendala_balance', array($this, 'ajax_pay_kendala_balance'));

            // "Sengketa Pengiriman" block inside the order-edit tracking meta box
            add_action('woocommerce_agenwebsite_tracking_meta_box', array($this, 'render_tracking_meta_box_block'), 10, 1);
        }

        /**
         * Format an amount as Rupiah (Rp 98.000).
         *
         * @param mixed $amount
         * @return string
         */
        public static function format_rupiah($amount)
        {
            return 'Rp ' . number_format((float) $amount, 0, ',', '.');
        }

        /**
         * URL of the plugin's claims tab detail view for a claim.
         *
         * @param string $claim_id
         * @param bool   $pay_anchor Jump to the "Bayar Selisih Ongkir" card
         * @return string
         */
        public static function get_claim_detail_url($claim_id, $pay_anchor = false)
        {
            $url = admin_url('admin.php?page=agenwebsite_shipping&tab=claims&claim_id=' . rawurlencode($claim_id));
            return $pay_anchor ? $url . '#bayar' : $url;
        }

        /**
         * Curated list of major Indonesian banks for the withdrawal modal.
         * `code` is what the API uses to apply the payout fee (BCA/BNI are
         * fee-exempt). Single source of truth for both the dropdown and the
         * server-side bank-name lookup.
         *
         * @return array
         */
        public static function get_banks()
        {
            return array(
                array('code' => 'BCA', 'name' => 'Bank Central Asia (BCA)'),
                array('code' => 'BNI', 'name' => 'Bank Negara Indonesia (BNI)'),
                array('code' => 'BRI', 'name' => 'Bank Rakyat Indonesia (BRI)'),
                array('code' => 'MANDIRI', 'name' => 'Bank Mandiri'),
                array('code' => 'BSI', 'name' => 'Bank Syariah Indonesia (BSI)'),
                array('code' => 'CIMB', 'name' => 'CIMB Niaga'),
                array('code' => 'PERMATA', 'name' => 'Bank Permata'),
                array('code' => 'DANAMON', 'name' => 'Bank Danamon'),
                array('code' => 'BTN', 'name' => 'Bank Tabungan Negara (BTN)'),
                array('code' => 'MAYBANK', 'name' => 'Maybank Indonesia'),
                array('code' => 'OCBC', 'name' => 'OCBC NISP'),
                array('code' => 'PANIN', 'name' => 'Panin Bank'),
                array('code' => 'MEGA', 'name' => 'Bank Mega'),
                array('code' => 'BJB', 'name' => 'Bank BJB'),
                array('code' => 'BUKOPIN', 'name' => 'Bank KB Bukopin'),
                array('code' => 'SEABANK', 'name' => 'SeaBank'),
                array('code' => 'JAGO', 'name' => 'Bank Jago'),
            );
        }

        /**
         * Resolve a bank display name from its code (fallback: the code itself).
         *
         * @param string $code
         * @return string
         */
        private function bank_name_from_code($code)
        {
            foreach (self::get_banks() as $bank) {
                if ($bank['code'] === $code) {
                    return $bank['name'];
                }
            }
            return $code;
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
         * Make API request
         *
         * @param string $endpoint
         * @param array $body
         * @param string $method
         * @return array
         */
        private function api_request($endpoint, $body = array(), $method = 'GET', $timeout = 30)
        {
            $license_data = $this->get_license_data();

            $body['license'] = $license_data['code'];
            $body['product'] = $this->product;

            $url = AW_SHIPPING_API_URL . $endpoint;

            if ($method === 'GET') {
                $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($body);
                $args = array(
                    'timeout' => $timeout,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                    ),
                );
                $response = wp_remote_get($url, $args);
            } else {
                $args = array(
                    'timeout' => $timeout,
                    'headers' => array(
                        'Content-Type' => 'application/json',
                    ),
                    'body' => json_encode($body),
                );
                $response = wp_remote_post($url, $args);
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

            if ($code >= 200 && $code < 300) {
                if (isset($parsed_body['success']) && $parsed_body['success'] === true) {
                    return array(
                        'status' => 'success',
                        'data' => $parsed_body['data'] ?? $parsed_body,
                        'total' => $parsed_body['total'] ?? 0,
                    );
                }
                // Fallback for APIs without explicit success field
                return array(
                    'status' => 'success',
                    'data' => $parsed_body['data'] ?? $parsed_body,
                    'total' => $parsed_body['total'] ?? 0,
                );
            }

            return array(
                'status' => 'error',
                'message' => $parsed_body['message'] ?? 'Gagal terhubung ke server (HTTP ' . $code . ')',
            );
        }

        /**
         * AJAX: Get claims list
         *
         * @return void
         */
        public function ajax_get_claims()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            // The tab is the merchant's "source of truth" screen: refresh the
            // per-order kendala cache so the orders list catches up too.
            self::clear_open_payments_cache();

            $response = $this->api_request('/claims', array(), 'POST');

            if ($response['status'] === 'success') {
                $claims = is_array($response['data']) ? $response['data'] : array();
                wp_send_json_success(array(
                    'claims' => $claims,
                    'total' => $response['total'],
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Get single claim detail
         *
         * @return void
         */
        public function ajax_get_claim()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $claim_id = isset($_POST['claim_id']) ? sanitize_text_field($_POST['claim_id']) : '';

            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }

            $response = $this->api_request('/claims/detail', array('id' => $claim_id), 'POST');

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * AJAX: Request a claim payout (pencairan) to balance or bank.
         *
         * On success, remembers the submitted bank details in a WP option so the
         * modal pre-fills them next time.
         *
         * @return void
         */
        public function ajax_request_withdrawal()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $claim_id = isset($_POST['claim_id']) ? sanitize_text_field($_POST['claim_id']) : '';
            $method = isset($_POST['method']) ? sanitize_text_field($_POST['method']) : '';

            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }
            if ($method !== 'balance' && $method !== 'bank') {
                wp_send_json_error(array('message' => 'Metode pencairan tidak valid'));
            }

            $payload = array(
                'id' => $claim_id,
                'method' => $method,
            );

            $bank_details = array();
            if ($method === 'bank') {
                $bank_code = isset($_POST['bank_code']) ? strtoupper(sanitize_text_field($_POST['bank_code'])) : '';
                $account_number = isset($_POST['account_number']) ? sanitize_text_field($_POST['account_number']) : '';
                $account_name = isset($_POST['account_name']) ? sanitize_text_field($_POST['account_name']) : '';

                if (empty($bank_code) || empty($account_number) || empty($account_name)) {
                    wp_send_json_error(array('message' => 'Nama bank, nomor rekening, dan nama pemilik rekening wajib diisi.'));
                }

                $bank_name = $this->bank_name_from_code($bank_code);
                $payload['bank_code'] = $bank_code;
                $payload['bank_name'] = $bank_name;
                $payload['account_number'] = $account_number;
                $payload['account_name'] = $account_name;

                $bank_details = array(
                    'bank_code' => $bank_code,
                    'bank_name' => $bank_name,
                    'account_number' => $account_number,
                    'account_name' => $account_name,
                );
            }

            $response = $this->api_request('/claims/withdraw-request', $payload, 'POST');

            if ($response['status'] === 'success') {
                // Remember bank details for next time (only for bank payouts).
                if (!empty($bank_details)) {
                    update_option(self::BANK_DETAILS_OPTION, $bank_details);
                }
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        // ============================================================
        // Kendala (selisih ongkir) payment — bank transfer / QRIS / saldo
        // ============================================================

        /**
         * Read + sanitize the claim id from a POST request.
         *
         * @return string
         */
        private function read_claim_id()
        {
            $id = isset($_POST['claim_id']) ? sanitize_text_field(wp_unslash($_POST['claim_id'])) : '';
            if ($id === '' && isset($_POST['id'])) {
                $id = sanitize_text_field(wp_unslash($_POST['id']));
            }
            return $id;
        }

        /**
         * AJAX: payment info for a kendala (bank details, Duitku availability,
         * balance sufficiency, WhatsApp confirmation link).
         *
         * @return void
         */
        public function ajax_get_kendala_payment_info()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $claim_id = $this->read_claim_id();
            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }

            $response = $this->api_request('/claims/payment/info', array('id' => $claim_id), 'POST');

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            }
            wp_send_json_error(array('message' => $response['message']));
        }

        /**
         * AJAX: create (or reuse) a Duitku QRIS invoice for the kendala.
         *
         * @return void
         */
        public function ajax_create_kendala_duitku()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can(aw_shipping_settings_cap())) {
                wp_send_json_error(array('message' => 'Hanya administrator yang dapat membuat pembayaran.'));
            }

            $claim_id = $this->read_claim_id();
            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }

            $response = $this->api_request('/claims/payment/duitku', array('id' => $claim_id), 'POST');

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            }
            wp_send_json_error(array('message' => $response['message']));
        }

        /**
         * AJAX: poll the kendala payment status (inline expiry + Duitku fallback
         * check happen on the API side).
         *
         * @return void
         */
        public function ajax_check_kendala_payment()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $claim_id = $this->read_claim_id();
            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }

            $response = $this->api_request('/claims/payment/status', array('id' => $claim_id), 'POST');

            if ($response['status'] === 'success') {
                $data = is_array($response['data']) ? $response['data'] : array();
                if (isset($data['payment_status']) && $data['payment_status'] === 'paid') {
                    self::clear_open_payments_cache();
                }
                wp_send_json_success($data);
            }
            wp_send_json_error(array('message' => $response['message']));
        }

        /**
         * AJAX: settle the kendala from the prepaid My Balance.
         *
         * @return void
         */
        public function ajax_pay_kendala_balance()
        {
            check_ajax_referer('aw_shipping_nonce', '_wpnonce');

            if (!current_user_can(aw_shipping_settings_cap())) {
                wp_send_json_error(array('message' => 'Hanya administrator yang dapat membayar dari saldo.'));
            }

            $claim_id = $this->read_claim_id();
            if (empty($claim_id)) {
                wp_send_json_error(array('message' => 'Claim ID diperlukan'));
            }

            $response = $this->api_request('/claims/payment/balance', array('id' => $claim_id), 'POST');

            if ($response['status'] === 'success') {
                self::clear_open_payments_cache();
                wp_send_json_success($response['data']);
            }
            wp_send_json_error(array('message' => $response['message']));
        }

        /**
         * Open (payable) + recently settled kendala for this license, keyed by
         * order id and airwaybill. Cached in a transient for 10 minutes.
         *
         * @return array { by_order_id: array, by_airwaybill: array, fetched_at: int }
         */
        public function get_open_kendala_payments()
        {
            if (self::$open_payments_cache !== null) {
                return self::$open_payments_cache;
            }

            $empty = array('by_order_id' => array(), 'by_airwaybill' => array(), 'fetched_at' => time());

            // Kendala only exist for paid stores that generate resi through AgenWebsite.
            $license = aw_shipping_license();
            if (empty($license) || (function_exists('aw_shipping_is_free_license') && aw_shipping_is_free_license())) {
                self::$open_payments_cache = $empty;
                return $empty;
            }

            $cached = get_transient(self::OPEN_PAYMENTS_TRANSIENT);
            if (is_array($cached) && isset($cached['by_order_id'])) {
                self::$open_payments_cache = $cached;
                return $cached;
            }

            // Short timeout: this runs while the orders list renders.
            $response = $this->api_request('/claims/open-payments', array('days' => 30), 'POST', 10);

            if ($response['status'] !== 'success' || !is_array($response['data'])) {
                set_transient(self::OPEN_PAYMENTS_TRANSIENT, $empty, self::OPEN_PAYMENTS_ERROR_TTL);
                self::$open_payments_cache = $empty;
                return $empty;
            }

            $data = $response['data'];
            $result = array(
                'by_order_id' => (isset($data['by_order_id']) && is_array($data['by_order_id'])) ? $data['by_order_id'] : array(),
                'by_airwaybill' => (isset($data['by_airwaybill']) && is_array($data['by_airwaybill'])) ? $data['by_airwaybill'] : array(),
                'fetched_at' => time(),
            );

            set_transient(self::OPEN_PAYMENTS_TRANSIENT, $result, self::OPEN_PAYMENTS_TTL);
            self::$open_payments_cache = $result;
            return $result;
        }

        /**
         * The kendala (payable or recently settled) attached to a WooCommerce order,
         * matched by the fulfillment order id, then by the resi.
         *
         * @param WC_Order|int $order
         * @return array|null KendalaItem from the API, or null
         */
        public static function get_kendala_for_order($order)
        {
            if (!($order instanceof WC_Order)) {
                $order = wc_get_order($order);
            }
            if (!$order) {
                return null;
            }

            $instance = self::$instance ? self::$instance : new self();
            $map = $instance->get_open_kendala_payments();
            if (empty($map['by_order_id']) && empty($map['by_airwaybill'])) {
                return null;
            }

            $api_order_id = (string) $order->get_meta('_aw_fulfillment_order_id', true);
            if ($api_order_id !== '' && isset($map['by_order_id'][$api_order_id])) {
                return $map['by_order_id'][$api_order_id];
            }

            $awb = (string) $order->get_meta('_aw_fulfillment_tracking_number', true);
            if ($awb === '') {
                $awb = (string) $order->get_meta('_woocommerce_agenwebsite_tracking_number', true);
            }
            if ($awb !== '' && isset($map['by_airwaybill'][$awb])) {
                return $map['by_airwaybill'][$awb];
            }

            return null;
        }

        /**
         * Drop the cached open-kendala map (called when the claims tab loads and
         * after a payment completes).
         *
         * @return void
         */
        public static function clear_open_payments_cache()
        {
            delete_transient(self::OPEN_PAYMENTS_TRANSIENT);
            self::$open_payments_cache = null;
        }

        /**
         * Whether a kendala item from the API can still be paid by the merchant.
         *
         * @param array $item
         * @return bool
         */
        public static function is_kendala_payable($item)
        {
            if (!is_array($item) || empty($item['id'])) {
                return false;
            }
            if (isset($item['payable'])) {
                return (bool) $item['payable'];
            }
            $status = isset($item['status']) ? $item['status'] : '';
            $paid = isset($item['payment']['status']) && $item['payment']['status'] === 'paid';
            return in_array($status, array('kendala_open', 'kendala_notified'), true) && !$paid;
        }

        /**
         * Human summary of what the kendala is about ("Berat 5 kg → 12 kg").
         *
         * @param array $item
         * @return string
         */
        public static function kendala_summary($item)
        {
            $category = isset($item['kendala_category']) ? $item['kendala_category'] : 'weight';
            if ($category === 'origin' || $category === 'destination') {
                $label = $category === 'origin' ? 'Alamat pengirim' : 'Alamat tujuan';
                $seller = isset($item['value_seller']) ? $item['value_seller'] : '';
                $courier = isset($item['value_courier']) ? $item['value_courier'] : '';
                if ($seller !== '' || $courier !== '') {
                    return $label . ': ' . ($seller !== '' ? $seller : '-') . ' → ' . ($courier !== '' ? $courier : '-');
                }
                return $label . ' berbeda';
            }
            $ws = isset($item['weight_seller']) ? $item['weight_seller'] : null;
            $wc = isset($item['weight_courier']) ? $item['weight_courier'] : null;
            if ($ws !== null || $wc !== null) {
                return 'Berat: ' . ($ws !== null ? $ws . ' kg' : '-') . ' → ' . ($wc !== null ? $wc . ' kg' : '-');
            }
            return 'Selisih berat';
        }

        /**
         * Format an ISO date from the API for display (WIB).
         *
         * @param string $iso
         * @param bool   $with_time
         * @return string
         */
        private static function format_api_date($iso, $with_time = false)
        {
            if (empty($iso)) {
                return '-';
            }
            $ts = strtotime($iso);
            if (!$ts) {
                return $iso;
            }
            return wp_date($with_time ? 'j M Y H:i' : 'j M Y', $ts, new DateTimeZone('Asia/Jakarta')) . ($with_time ? ' WIB' : '');
        }

        /**
         * "Sengketa Pengiriman" block rendered inside the order-edit tracking meta box.
         *
         * @param WC_Order|null $order
         * @return void
         */
        public function render_tracking_meta_box_block($order = null)
        {
            if (!$order) {
                global $post, $theorder;
                if ($theorder instanceof WC_Order) {
                    $order = $theorder;
                } elseif ($post) {
                    $order = wc_get_order($post->ID);
                }
            }
            if (!($order instanceof WC_Order)) {
                return;
            }

            $item = self::get_kendala_for_order($order);
            if (!$item) {
                return;
            }

            $payable = self::is_kendala_payable($item);
            $amount = isset($item['selisih_ongkir']) ? $item['selisih_ongkir'] : 0;
            $claim_number = isset($item['claim_number']) ? $item['claim_number'] : '-';
            $status_label = isset($item['status_label']) ? $item['status_label'] : (isset($item['status']) ? $item['status'] : '');
            $payment = isset($item['payment']) && is_array($item['payment']) ? $item['payment'] : array();
            ?>
            <div class="aw-kendala-metabox <?php echo $payable ? 'aw-kendala-metabox-open' : 'aw-kendala-metabox-settled'; ?>" style="margin-top: 12px; padding: 10px 12px; border-radius: 6px; border: 1px solid <?php echo $payable ? '#fed7aa' : '#bbf7d0'; ?>; background: <?php echo $payable ? '#fff7ed' : '#f0fdf4'; ?>;">
                <p style="margin: 0 0 6px; font-weight: 600; color: <?php echo $payable ? '#9a3412' : '#166534'; ?>;">
                    <span class="dashicons dashicons-warning" style="font-size: 16px; width: 16px; height: 16px; vertical-align: text-bottom;"></span>
                    <?php esc_html_e('Sengketa Pengiriman', 'agenwebsite-shipping'); ?>
                    <span style="font-weight: 400; color: #64748b;">&middot; <?php echo esc_html($claim_number); ?></span>
                </p>
                <p style="margin: 0 0 4px; font-size: 12px; color: #334155;"><?php echo esc_html(self::kendala_summary($item)); ?></p>
                <p style="margin: 0 0 4px; font-size: 13px;">
                    <?php esc_html_e('Selisih ongkir:', 'agenwebsite-shipping'); ?>
                    <strong style="color: <?php echo $payable ? '#dc2626' : '#166534'; ?>;"><?php echo esc_html(self::format_rupiah($amount)); ?></strong>
                </p>
                <?php if ($payable) : ?>
                    <?php if (!empty($item['sla_due_at'])) : ?>
                    <p style="margin: 0 0 8px; font-size: 12px; color: #64748b;">
                        <?php esc_html_e('Batas konfirmasi:', 'agenwebsite-shipping'); ?> <?php echo esc_html(self::format_api_date($item['sla_due_at'])); ?>
                        <?php if (!empty($item['overdue'])) : ?><span style="color:#dc2626; font-weight:600;">(<?php esc_html_e('Terlewat', 'agenwebsite-shipping'); ?>)</span><?php endif; ?>
                    </p>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(self::get_claim_detail_url($item['id'], true)); ?>" class="button button-primary" style="width: 100%; text-align: center;">
                        <?php esc_html_e('Bayar sekarang', 'agenwebsite-shipping'); ?>
                    </a>
                    <p style="margin: 6px 0 0; font-size: 11px; color: #64748b;"><?php esc_html_e('Transfer BCA, QRIS, atau potong saldo.', 'agenwebsite-shipping'); ?></p>
                <?php else : ?>
                    <p style="margin: 0; font-size: 12px; color: #166534;">
                        <?php
                        $method_label = isset($payment['method_label']) ? $payment['method_label'] : '';
                        $paid_at = isset($payment['paid_at']) ? self::format_api_date($payment['paid_at'], true) : '';
                        if ($method_label !== '' && $paid_at !== '') {
                            printf(esc_html__('Dibayar via %1$s pada %2$s', 'agenwebsite-shipping'), esc_html($method_label), esc_html($paid_at));
                        } else {
                            echo esc_html($status_label);
                        }
                        ?>
                    </p>
                    <a href="<?php echo esc_url(self::get_claim_detail_url($item['id'])); ?>" style="font-size: 12px;"><?php esc_html_e('Lihat detail', 'agenwebsite-shipping'); ?></a>
                <?php endif; ?>
            </div>
            <?php
        }
    }

endif;

// Instantiate the claims class
new AWShipping_Claims();
