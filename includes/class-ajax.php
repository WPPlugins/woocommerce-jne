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
                'search_data' => true,
                'checkongkir_get_harga' => true,
                'tracking' => true,
                'get_cities' => false,
                'search_cities' => false,
                'get_districts' => false,
                'save_custom_tariff' => false,
                'get_custom_tariff' => false,
                'delete_custom_tariff' => false,
                'save_shipping_subsidy' => false,
                'get_shipping_subsidy' => false,
                'delete_shipping_subsidy' => false,
                'recreate_table' => false,
                'refresh_cache' => false,
                'refresh_all_cache' => false,
                'reset_all_data' => false,
                'search_products' => false,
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
            // Settings-page widget only: the shared nonce is also printed for customers.
            if (!current_user_can(aw_shipping_settings_cap())) {
                wp_send_json(array('status' => 'error', 'message' => 'Unauthorized'), 403);
            }
            $output = array(
                'status' => 'error',
                'message' => 'Invalid request'
            );

            $options = aw_shipping_options();
            $license = $options['license'] ?? '';

            if ($license) {
                $starttime = microtime(true);

                $api = new AWShipping_Api();

                // Capture context params to inform API about most accessed section
                $context_page = sanitize_text_field($_POST['page'] ?? '');
                $context_tab  = sanitize_text_field($_POST['tab'] ?? '');

                $body = [
                    'license' => $license,
                    // Context for analytics
                    'ref_page' => $context_page,
                    'ref_tab'  => $context_tab,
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

        public static function checkongkir_get_harga()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');

            // Cek Ongkir is a paid feature (locked on free) and can be switched off in
            // settings. Refuse direct calls too, not only the hidden product tab.
            // `locked` tells the product-page script to remove a tab that was rendered earlier.
            if (!aw_shipping_check_ongkir_active()) {
                wp_send_json_error(array('message' => 'Fitur Cek Ongkir tidak tersedia.', 'locked' => true), 403);
            }

            $options = aw_shipping_options();
            $tujuan['weight'] = $_REQUEST['weight'];
            $tujuan['weight_unit'] = get_option('woocommerce_weight_unit');

            $data_split = explode(', ', $_REQUEST['city']);

            $tujuan['provinsi'] = $data_split[0];
            $tujuan['kota'] = $data_split[1];
            $tujuan['kecamatan'] = isset($data_split[2]) ? $data_split[2] : '';
            $tujuan['district'] = isset($data_split[3]) ? $data_split[3] : '';
            $tujuan['kodepos'] = isset($data_split[4]) ? $data_split[4] : '';

            // $tujuan['district'] holds the kelurahan (subdistrict), not the kecamatan
            $cost = aw_shipping_get_costs($tujuan['provinsi'], $tujuan['kota'], $tujuan['kecamatan'], $tujuan['kodepos'], $tujuan['weight'], $options['courier'], '', 'origin', 0, 0, 0, $tujuan['district']);

            // The rate call can switch an expired PRO key to the store's Free key
            // (AWShipping_License_Fallback); Cek Ongkir is then locked from this answer on.
            if (!aw_shipping_check_ongkir_active()) {
                wp_send_json_error(array('message' => 'Fitur Cek Ongkir tidak tersedia.', 'locked' => true), 403);
            }

            // Add courier logos to each service
            foreach ($cost as $key => &$service) {
                // Extract courier name from the service
                $courier_id = strtolower($service['courier']);

                // Generate logo URL
                $service['courier_logo'] = aw_shipping_plugin_url() . '/assets/images/couriers/' . $courier_id . '.png';
            }

            $cekongkir['tujuan'] = $tujuan;
            $cekongkir['layanan'] = $cost;
            $cekongkir['id'] = (isset($_POST['type']) && $_POST['type'] == 'widget') ? 'widget' : 'tab';

            $template_path = 'checkongkir/tabs-result.php';

            ob_start();

            wc_get_template($template_path, $cekongkir, 'agenwebsite-shipping', untrailingslashit(aw_shipping_plugin_path()) . '/templates/');

            $result = ob_get_clean();

            wp_send_json([
                'html' => $result
            ]);

            wp_die();
        }

        public static function tracking()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');

            $output = array(
                'status' => 'error',
                'message' => 'Invalid request'
            );

            // Live tracking for buyers is a paid feature (Tracking tab, locked on free).
            // Store staff keep it on every license: the order list and the order-edit
            // meta box use this action for Generate Resi shipments.
            if (aw_shipping_is_tab_restricted('tracking') && !current_user_can(aw_shipping_fulfillment_cap())) {
                wp_send_json_error(array('message' => 'Fitur tracking tidak tersedia.'), 403);
            }

            $options = aw_shipping_options();
            $license = $options['license'] ?? '';

            if ($license) {
                // Ownership check (IDOR fix): a guessed order ID alone must not reveal
                // someone else's resi, courier history or address. Unknown and foreign
                // orders get the same answer so IDs cannot be enumerated.
                if (self::tracking_is_rate_limited()) {
                    $output['message'] = 'Terlalu banyak percobaan. Silakan coba lagi dalam beberapa menit.';
                    wp_send_json($output, 429);
                }

                $order_id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;

                // Get order object for HPOS compatibility
                $order = $order_id ? wc_get_order($order_id) : false;
                if (!$order || !self::can_view_order_tracking($order)) {
                    self::tracking_record_failure();
                    $output['message'] = 'Pesanan tidak ditemukan atau Anda tidak memiliki akses ke pesanan ini.';
                    wp_send_json($output, 403);
                }

                // Fetch + persist the tracking snapshot. This updates the order-list column
                // meta (status/message/date) and runs delivered completion through the shared
                // callback method, so clicking "Track" keeps the column in sync with the API.
                $refresh = aw_shipping_refresh_order_tracking($order, true, 'manual');

                if (empty($refresh['success'])) {
                    $output['status'] = 'error';
                    $output['message'] = !empty($refresh['message'])
                        ? $refresh['message']
                        : 'Gagal mengambil data tracking. Silakan coba beberapa saat lagi.';
                    wp_send_json($output);
                    wp_die();
                }

                $data = [
                    'message' => $refresh['message'],
                    'success' => true,
                ];

                $header = $refresh['header'];
                $tracking = $refresh['history'];

                ob_start();
                require_once aw_shipping_plugin_path() . '/templates/tracking/agenwebsite-tracking-result.php';
                $output['message'] = ob_get_clean();

                $output['status'] = 'success';
            }

            wp_send_json($output);
            wp_die();
        }

        /**
         * May the current visitor see this order's tracking?
         *
         * - Store staff: aw_shipping_fulfillment_cap() (manage_woocommerce by default).
         * - Logged-in customer: the order's customer ID is theirs.
         * - Guest: the order key, or the billing email, must match - the same proof
         *   WooCommerce asks for on its order-received page and order-tracking form.
         *
         * @param WC_Order $order
         * @return bool
         */
        public static function can_view_order_tracking($order)
        {
            if (!is_a($order, 'WC_Abstract_Order') || !method_exists($order, 'get_order_key')) {
                return false;
            }

            if (current_user_can(aw_shipping_fulfillment_cap()) || current_user_can('manage_woocommerce')) {
                return true;
            }

            $user_id = get_current_user_id();
            if ($user_id && (int) $order->get_customer_id() === $user_id) {
                return true;
            }

            $order_key = isset($_POST['order_key']) ? wc_clean(wp_unslash($_POST['order_key'])) : '';
            if (is_string($order_key) && $order_key !== '' && hash_equals((string) $order->get_order_key(), $order_key)) {
                return true;
            }

            $email = isset($_POST['billing_email']) ? sanitize_email(wp_unslash($_POST['billing_email'])) : '';
            $billing_email = (string) $order->get_billing_email();
            if ($email !== '' && $billing_email !== '' && hash_equals(strtolower($billing_email), strtolower($email))) {
                return true;
            }

            return false;
        }

        /**
         * Light brute-force brake for the public tracking endpoint: after 20 failed
         * ownership checks from one IP within 10 minutes, refuse further lookups until
         * the window ends. Successful lookups never count; staff are never limited.
         */
        const TRACKING_FAIL_LIMIT  = 20;
        const TRACKING_FAIL_WINDOW = 600;

        private static function tracking_rate_key()
        {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
            return 'aw_trk_fail_' . md5($ip);
        }

        public static function tracking_is_rate_limited()
        {
            if (current_user_can(aw_shipping_fulfillment_cap())) {
                return false;
            }
            $fails = (int) get_transient(self::tracking_rate_key());
            return $fails >= self::TRACKING_FAIL_LIMIT;
        }

        public static function tracking_record_failure()
        {
            if (current_user_can(aw_shipping_fulfillment_cap())) {
                return;
            }
            $key   = self::tracking_rate_key();
            $fails = (int) get_transient($key);
            set_transient($key, $fails + 1, self::TRACKING_FAIL_WINDOW);
        }

        /**
         * Search cities with keyword and province filter
         *
         * @since 2.2.0
         */
        public static function search_cities()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat mencari kota'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $keyword = sanitize_text_field($_POST['keyword'] ?? '');
            $province = sanitize_text_field($_POST['province'] ?? '');
            
            // Call API to search cities
            $api_url = 'https://api-public.agenwebsite.com/v1/shipping/cities';
            
            $body = array(
                'keyword' => $keyword,
                'province' => $province
            );
            
            $response = wp_remote_post($api_url, array(
                'timeout' => 30,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => json_encode($body)
            ));
            
            if (is_wp_error($response)) {
                $output['message'] = 'Gagal terhubung ke server: ' . $response->get_error_message();
            } else {
                $body = wp_remote_retrieve_body($response);
                $data = json_decode($body, true);
                
                if ($data && $data['message'] === 'Success') {
                    $output['success'] = true;
                    $output['data'] = $data['data'];
                    $output['message'] = 'Data kota berhasil dimuat';
                } else {
                    $output['message'] = 'Gagal memuat data kota dari API';
                }
            }
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Get cities based on province
         *
         * @since 2.2.0
         */
        public static function get_cities()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data kota'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $province = sanitize_text_field($_POST['province'] ?? '');
            
            if (empty($province)) {
                $output['message'] = 'Provinsi harus dipilih';
                wp_send_json($output);
                wp_die();
            }
            
            // Call API to get cities
            $api_url = 'https://api-public.agenwebsite.com/v1/shipping/cities';
            
            $response = wp_remote_post($api_url, array(
                'timeout' => 30,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => json_encode(array(
                    'keyword' => '',
                    'province' => $province
                ))
            ));
            
            if (is_wp_error($response)) {
                $output['message'] = 'Gagal terhubung ke server: ' . $response->get_error_message();
            } else {
                $body = wp_remote_retrieve_body($response);
                $data = json_decode($body, true);
                
                if ($data && $data['message'] === 'Success') {
                    $output['success'] = true;
                    $output['data'] = $data['data'];
                    $output['message'] = 'Data kota berhasil dimuat';
                } else {
                    $output['message'] = 'Gagal memuat data kota dari API';
                }
            }
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Get districts based on province and city
         *
         * @since 2.2.0
         */
        public static function get_districts()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data kecamatan'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $province = sanitize_text_field($_POST['province'] ?? '');
            $city = sanitize_text_field($_POST['city'] ?? '');
            
            if (empty($city)) {
                $output['message'] = 'Kota harus dipilih';
                wp_send_json($output);
                wp_die();
            }
            
            // Call API to get districts
            $api_url = 'https://api-public.agenwebsite.com/v1/shipping/districts';
            
            $response = wp_remote_post($api_url, array(
                'timeout' => 30,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => json_encode(array(
                    'province' => $province,
                    'city' => $city
                ))
            ));
            
            if (is_wp_error($response)) {
                $output['message'] = 'Gagal terhubung ke server: ' . $response->get_error_message();
            } else {
                $body = wp_remote_retrieve_body($response);
                $data = json_decode($body, true);
                
                if ($data && $data['message'] === 'Success') {
                    $output['success'] = true;
                    $output['data'] = $data['data'];
                    $output['message'] = 'Data kecamatan berhasil dimuat';
                } else {
                    $output['message'] = 'Gagal memuat data kecamatan dari API';
                }
            }
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Save custom tariff
         *
         * @since 2.2.0
         */
        public static function save_custom_tariff()
        {
            check_ajax_referer('aw_custom_tariff_ajax', 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan tarif'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            // Check PRO license
            if (aw_shipping_is_tab_restricted('custom_tarif')) {
                $output['message'] = 'Fitur Custom Tarif hanya tersedia untuk versi PRO';
                wp_send_json($output);
                wp_die();
            }

            $tariff_id = intval($_POST['tariff_id'] ?? 0);
            
            // Check if this is a status-only update
            $is_status_update = isset($_POST['status']) && !isset($_POST['name']) && !isset($_POST['province']) && !isset($_POST['shipping_cost']);
            
            if ($is_status_update && $tariff_id > 0) {
                // Handle status-only update
                $data = array(
                    'status' => intval($_POST['status'])
                );
            } else {
                // Handle full update/create
                $data = array(
                    'name' => sanitize_text_field($_POST['name'] ?? ''),
                    'province' => sanitize_text_field($_POST['province'] ?? ''),
                    'city' => sanitize_text_field($_POST['city'] ?? ''),
                    'district' => $_POST['district'] ?? array(),
                    'shipping_cost' => $_POST['shipping_cost'] ?? array(),
                    'weight_multiplier' => intval($_POST['weight_multiplier'] ?? 0),
                    'status' => intval($_POST['status'] ?? 1)
                );

                // Handle products field
                if (isset($_POST['products'])) {
                    $products = $_POST['products'] ?? array();
                    $data['products'] = array_filter(array_map('intval', (array)$products));
                } else {
                    $data['products'] = array();
                }
                
                // Validate required fields for full update
                if (empty($data['name']) || empty($data['shipping_cost'])) {
                    $output['message'] = 'Mohon lengkapi semua field yang diperlukan';
                    wp_send_json($output);
                    wp_die();
                }
                
                // Sanitize shipping cost data
                $sanitized_costs = array();
                if (isset($data['shipping_cost'])) {
                    foreach ($data['shipping_cost'] as $service) {
                        if (!empty($service['name'])) {
                            // An empty cost defaults to 0 (pickup in store, free delivery, etc.)
                            $cost = $service['cost'] ?? '';
                            $sanitized_costs[] = array(
                                'name' => sanitize_text_field($service['name']),
                                'cost' => is_numeric($cost) ? floatval($cost) : 0
                            );
                        }
                    }
                    
                    if (empty($sanitized_costs)) {
                        $output['message'] = 'Minimal harus ada satu layanan pengiriman';
                        wp_send_json($output);
                        wp_die();
                    }
                    
                    $data['shipping_cost'] = $sanitized_costs;
                }
            }
            
            $custom_tariff = new AWShipping_Custom_Tariff();
            
            if ($tariff_id > 0) {
                // Update existing tariff
                $result = $custom_tariff->update_tariff($tariff_id, $data);
                $output['message'] = $result ? 'Tarif berhasil diperbarui' : 'Gagal memperbarui tarif';
            } else {
                // Add new tariff
                $result = $custom_tariff->add_tariff($data);
                $output['message'] = $result ? 'Tarif berhasil ditambahkan' : 'Gagal menambahkan tarif';
            }

            // Show the database error (e.g. missing table) instead of a bare "Gagal ..."
            global $wpdb;
            if ($result === false && $wpdb->last_error) {
                $output['message'] .= ': ' . $wpdb->last_error;
            }

            $output['success'] = $result !== false;
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Get single custom tariff data
         *
         * @since 2.2.0
         */
        public static function get_custom_tariff()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data tarif'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $tariff_id = intval($_POST['tariff_id'] ?? 0);
            
            if (!$tariff_id) {
                $output['message'] = 'ID tarif tidak valid';
                wp_send_json($output);
                wp_die();
            }
            
            $custom_tariff = new AWShipping_Custom_Tariff();
            $tariff = $custom_tariff->get_tariff($tariff_id);

            if ($tariff) {
                // Decode products and fetch product names for display
                if (!empty($tariff['products'])) {
                    $products_with_names = array();
                    foreach ($tariff['products'] as $id) {
                        $product = wc_get_product($id);
                        if ($product) {
                            $products_with_names[] = array(
                                'id' => $id,
                                'name' => $product->get_name(),
                                'text' => $product->get_name() . ' #' . $id
                            );
                        }
                    }
                    $tariff['products'] = $products_with_names;
                }

                $output['success'] = true;
                $output['data'] = $tariff;
                $output['message'] = 'Data tarif berhasil dimuat';
            } else {
                $output['message'] = 'Tarif tidak ditemukan';
            }

            wp_send_json($output);
            wp_die();
        }

        /**
         * Delete custom tariff
         *
         * @since 2.2.0
         */
        public static function delete_custom_tariff()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus tarif'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $tariff_id = intval($_POST['tariff_id'] ?? 0);
            
            if (!$tariff_id) {
                $output['message'] = 'ID tarif tidak valid';
                wp_send_json($output);
                wp_die();
            }
            
            $custom_tariff = new AWShipping_Custom_Tariff();
            
            if ($custom_tariff->delete_tariff($tariff_id)) {
                $output['success'] = true;
                $output['message'] = 'Tarif berhasil dihapus';
            } else {
                $output['message'] = 'Gagal menghapus tarif';
            }
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Save shipping subsidy
         *
         * @since 2.2.2
         */
        public static function save_shipping_subsidy()
        {
            check_ajax_referer('aw_shipping_subsidy_ajax', 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan subsidi'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            // Check PRO license
            if (aw_shipping_is_tab_restricted('subsidi_ongkir')) {
                $output['message'] = 'Fitur Subsidi Ongkir hanya tersedia untuk versi PRO';
                wp_send_json($output);
                wp_die();
            }

            $subsidy_id = intval($_POST['subsidy_id'] ?? 0);
            
            // Check if this is a status-only update
            $is_status_update = isset($_POST['status']) && !isset($_POST['name']) && !isset($_POST['province']) && !isset($_POST['max_discount']);
            
            if ($is_status_update && $subsidy_id > 0) {
                // Handle status-only update
                $data = array(
                    'status' => intval($_POST['status'])
                );
            } else {
                // Handle full update/create
                $is_free_shipping = intval($_POST['is_free_shipping'] ?? 0);
                $data = array(
                    'name' => sanitize_text_field($_POST['name'] ?? ''),
                    'province' => sanitize_text_field($_POST['province'] ?? ''),
                    'city' => sanitize_text_field($_POST['city'] ?? ''),
                    'district' => $_POST['district'] ?? array(),
                    'max_discount' => floatval($_POST['max_discount'] ?? 0),
                    'min_order' => floatval($_POST['min_order'] ?? 0),
                    'is_free_shipping' => $is_free_shipping,
                    'status' => intval($_POST['status'] ?? 1)
                );

                // Handle products field
                if (isset($_POST['products'])) {
                    $products = $_POST['products'] ?? array();
                    $data['products'] = array_filter(array_map('intval', (array)$products));
                } else {
                    $data['products'] = array();
                }

                // Handle couriers field (array of courier codes; empty = all couriers)
                if (isset($_POST['couriers'])) {
                    $couriers = $_POST['couriers'] ?? array();
                    $data['couriers'] = array_values(array_filter(array_map('sanitize_text_field', (array)$couriers)));
                } else {
                    $data['couriers'] = array();
                }

                // Validate required fields for full update
                if (empty($data['name'])) {
                    $output['message'] = 'Mohon lengkapi semua field yang diperlukan';
                    wp_send_json($output);
                    wp_die();
                }

                // max_discount is only required when NOT using Free Ongkir
                if (!$is_free_shipping && $data['max_discount'] <= 0) {
                    $output['message'] = 'Maksimal diskon harus lebih dari 0 atau aktifkan Gratis Ongkir';
                    wp_send_json($output);
                    wp_die();
                }
            }
            
            $shipping_subsidy = new AWShipping_Shipping_Subsidy();
            
            if ($subsidy_id > 0) {
                // Update existing subsidy
                $result = $shipping_subsidy->update_subsidy($subsidy_id, $data);
                $output['message'] = $result ? 'Subsidi berhasil diperbarui' : 'Gagal memperbarui subsidi';
            } else {
                // Add new subsidy
                $result = $shipping_subsidy->add_subsidy($data);
                $output['message'] = $result ? 'Subsidi berhasil ditambahkan' : 'Gagal menambahkan subsidi';
            }

            // Show the database error (e.g. missing table) instead of a bare "Gagal ..."
            global $wpdb;
            if ($result === false && $wpdb->last_error) {
                $output['message'] .= ': ' . $wpdb->last_error;
            }

            $output['success'] = $result !== false;
            
            wp_send_json($output);
            wp_die();
        }

        /**
         * Get single shipping subsidy data
         *
         * @since 2.2.2
         */
        public static function get_shipping_subsidy()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengambil data subsidi'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $subsidy_id = intval($_POST['subsidy_id'] ?? 0);
            
            if (!$subsidy_id) {
                $output['message'] = 'ID subsidi tidak valid';
                wp_send_json($output);
                wp_die();
            }
            
            $shipping_subsidy = new AWShipping_Shipping_Subsidy();
            $subsidy = $shipping_subsidy->get_subsidy($subsidy_id);

            if ($subsidy) {
                // Decode products and fetch product names for display
                if (!empty($subsidy['products'])) {
                    $products_with_names = array();
                    foreach ($subsidy['products'] as $id) {
                        $product = wc_get_product($id);
                        if ($product) {
                            $products_with_names[] = array(
                                'id' => $id,
                                'name' => $product->get_name(),
                                'text' => $product->get_name() . ' #' . $id
                            );
                        }
                    }
                    $subsidy['products'] = $products_with_names;
                }

                $output['success'] = true;
                $output['data'] = $subsidy;
                $output['message'] = 'Data subsidi berhasil dimuat';
            } else {
                $output['message'] = 'Subsidi tidak ditemukan';
            }

            wp_send_json($output);
            wp_die();
        }

        /**
         * Delete shipping subsidy
         *
         * @since 2.2.2
         */
        public static function delete_shipping_subsidy()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');
            
            $output = array(
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghapus subsidi'
            );
            
            if (!current_user_can('manage_options')) {
                $output['message'] = 'Anda tidak memiliki izin untuk mengakses fitur ini';
                wp_send_json($output);
                wp_die();
            }
            
            $subsidy_id = intval($_POST['subsidy_id'] ?? 0);
            
            if (!$subsidy_id) {
                $output['message'] = 'ID subsidi tidak valid';
                wp_send_json($output);
                wp_die();
            }
            
            $shipping_subsidy = new AWShipping_Shipping_Subsidy();
            
            if ($shipping_subsidy->delete_subsidy($subsidy_id)) {
                $output['success'] = true;
                $output['message'] = 'Subsidi berhasil dihapus';
            } else {
                $output['message'] = 'Gagal menghapus subsidi';
            }

            wp_send_json($output);
            wp_die();
        }

        /**
         * Recreate database table
         *
         * @since 2.2.5
         */
        public static function recreate_table()
        {
            check_ajax_referer('aw_diagnostic_nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Anda tidak memiliki izin untuk melakukan aksi ini']);
                wp_die();
            }

            $table = sanitize_text_field($_POST['table'] ?? '');

            $allowed_tables = ['custom_tariffs', 'shipping_subsidies'];

            if (!in_array($table, $allowed_tables)) {
                wp_send_json_error(['message' => 'Tabel tidak valid']);
                wp_die();
            }

            // Call existing functions from agenwebsite-shipping.php (they return whether the table exists afterwards)
            if ($table === 'custom_tariffs') {
                $created = aw_shipping_create_custom_tariffs_table();
                $message = 'Tabel Custom Tariffs berhasil di-reinitialize';
            } else {
                $created = aw_shipping_create_shipping_subsidies_table();
                $message = 'Tabel Shipping Subsidies berhasil di-reinitialize';
            }

            if (!$created) {
                global $wpdb;
                wp_send_json_error(['message' => 'Tabel gagal dibuat' . ($wpdb->last_error ? ': ' . $wpdb->last_error : '')]);
                wp_die();
            }

            wp_send_json_success(['message' => $message]);
            wp_die();
        }

        /**
         * Refresh single cache (couriers or services for a specific category)
         *
         * @since 2.2.6
         */
        public static function refresh_cache()
        {
            check_ajax_referer('aw_diagnostic_nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Anda tidak memiliki izin untuk melakukan aksi ini']);
                wp_die();
            }

            $type = sanitize_text_field($_POST['type'] ?? '');
            $category = sanitize_text_field($_POST['category'] ?? '');

            $allowed_types = ['couriers', 'services'];
            $allowed_categories = ['domestic', 'instant', 'international'];

            if (!in_array($type, $allowed_types) || !in_array($category, $allowed_categories)) {
                wp_send_json_error(['message' => 'Parameter tidak valid']);
                wp_die();
            }

            // Delete the transient cache
            $transient_name = 'aw_shipping_' . $type . '_' . $category;
            delete_transient($transient_name);

            // Map category to type key for aw_shipping_data
            $type_map = [
                'couriers' => [
                    'domestic' => 'couriers',
                    'instant' => 'courier-instant',
                    'international' => 'courier-international'
                ],
                'services' => [
                    'domestic' => 'services',
                    'instant' => 'services-instant',
                    'international' => 'services-international'
                ]
            ];

            // Fetch fresh data from API (this will re-cache it)
            $data_type = $type_map[$type][$category];
            $result = aw_shipping_data($data_type);

            $count = is_array($result) ? count($result) : 0;
            $type_label = $type === 'couriers' ? 'kurir' : 'layanan';
            $category_labels = [
                'domestic' => 'domestik',
                'instant' => 'instant',
                'international' => 'internasional'
            ];

            $message = sprintf(
                'Cache %s %s berhasil di-refresh. %d data ditemukan.',
                $type_label,
                $category_labels[$category],
                $count
            );

            wp_send_json_success(['message' => $message, 'count' => $count]);
            wp_die();
        }

        /**
         * Refresh all cache (both couriers and services for all categories)
         *
         * @since 2.2.6
         */
        public static function refresh_all_cache()
        {
            check_ajax_referer('aw_diagnostic_nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Anda tidak memiliki izin untuk melakukan aksi ini']);
                wp_die();
            }

            // Clear all caches
            aw_shipping_clear_couriers_cache();
            aw_shipping_clear_services_cache();

            // Refresh all data
            $results = [
                'couriers_domestic' => aw_shipping_data('couriers'),
                'couriers_instant' => aw_shipping_data('courier-instant'),
                'couriers_international' => aw_shipping_data('courier-international'),
                'services_domestic' => aw_shipping_data('services'),
                'services_instant' => aw_shipping_data('services-instant'),
                'services_international' => aw_shipping_data('services-international'),
            ];

            $total_couriers = 0;
            $total_services = 0;

            foreach ($results as $key => $data) {
                $count = is_array($data) ? count($data) : 0;
                if (strpos($key, 'couriers') === 0) {
                    $total_couriers += $count;
                } else {
                    $total_services += $count;
                }
            }

            $message = sprintf(
                'Semua cache berhasil di-refresh. Total: %d kurir dan %d layanan.',
                $total_couriers,
                $total_services
            );

            wp_send_json_success([
                'message' => $message,
                'total_couriers' => $total_couriers,
                'total_services' => $total_services
            ]);
            wp_die();
        }

        /**
         * Reset all plugin data, settings and license to a clean, first-install state.
         *
         * Wipes plugin options (settings + license), caches, API logs and cron, and
         * empties the custom tables. WooCommerce order/customer meta is intentionally
         * preserved. Guarded by the diagnostic nonce + manage_options, identical to the
         * other destructive diagnostic handlers.
         *
         * @since 2.3.7
         */
        public static function reset_all_data()
        {
            check_ajax_referer('aw_diagnostic_nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Anda tidak memiliki izin untuk melakukan aksi ini']);
                wp_die();
            }

            if (!function_exists('aw_shipping_reset_plugin_data')) {
                wp_send_json_error(['message' => 'Fungsi reset tidak tersedia']);
                wp_die();
            }

            aw_shipping_reset_plugin_data();

            wp_send_json_success(['message' => 'Semua data & pengaturan plugin berhasil direset. Halaman akan dimuat ulang.']);
            wp_die();
        }

        /**
         * Search WooCommerce products for Custom Tariff and Shipping Subsidy.
         *
         * Uses WooCommerce's own product search, so the picker finds the same
         * products as the Products screen: title, description, short
         * description and SKU. A numeric term also matches the product ID.
         *
         * Only parent products are returned. Tariff/subsidy matching at checkout
         * compares parent IDs, so a variation match (e.g. by variation SKU) is
         * mapped back to its parent product.
         *
         * @since 2.4.0
         */
        public static function search_products()
        {
            check_ajax_referer(self::$nonce_admin, 'nonce');

            if (!current_user_can(aw_shipping_settings_cap())) {
                wp_send_json(array('success' => false, 'data' => array()));
            }

            // Select2 sends GET by default; accept both methods.
            $term  = trim(sanitize_text_field(wp_unslash($_REQUEST['term'] ?? '')));
            $limit = (int) apply_filters('aw_shipping_search_products_limit', 30);

            if ($term === '' || !function_exists('wc_get_product')) {
                wp_send_json(array('success' => true, 'data' => array()));
            }

            $ids = array();

            // Exact product ID match first.
            if (ctype_digit($term)) {
                $ids[] = (int) $term;
            }

            // WooCommerce product search: title, content, excerpt and SKU
            // (parent and variation SKUs), respecting WC's search filters.
            if (class_exists('WC_Data_Store')) {
                try {
                    $data_store = WC_Data_Store::load('product');
                    $found      = $data_store->search_products($term, '', true, false, $limit * 2);
                    $ids        = array_merge($ids, array_map('intval', (array) $found));
                } catch (Exception $e) {
                    // Fall through with whatever we already have.
                }
            }

            $results = array();
            $seen    = array();

            foreach (array_unique($ids) as $id) {
                if (count($results) >= $limit) {
                    break;
                }
                if ($id <= 0) {
                    continue;
                }

                $product = wc_get_product($id);
                if (!$product) {
                    continue;
                }

                // Map variations back to their parent product.
                if ($product->is_type('variation')) {
                    $product = wc_get_product($product->get_parent_id());
                    if (!$product) {
                        continue;
                    }
                }

                $product_id = $product->get_id();
                if (isset($seen[$product_id]) || in_array($product->get_status(), array('trash', 'auto-draft'), true)) {
                    continue;
                }
                $seen[$product_id] = true;

                $sku    = $product->get_sku();
                $status = $product->get_status();
                $label  = $product->get_name();
                if ($sku) {
                    $label .= ' (SKU: ' . $sku . ')';
                }
                $label .= ' #' . $product_id;
                if ($status !== 'publish') {
                    $label .= ' [' . $status . ']';
                }

                $results[] = array(
                    'id'   => $product_id,
                    'text' => html_entity_decode($label, ENT_QUOTES, 'UTF-8'),
                    'name' => $product->get_name(),
                    'sku'  => $sku,
                );
            }

            wp_send_json(array('success' => true, 'data' => $results));
        }
    }

    new AWShipping_Ajax();
endif;
