<?php
/**
 * AgenWebsite Shipping - Fulfillment AJAX Handlers
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Ajax')):

    class AWShipping_Fulfillment_Ajax
    {
        /**
         * Product name
         */
        private $product = 'agenwebsite-shipping';

        /**
         * Meta keys
         */
        private $meta_keys = array(
            'tracking_number' => '_aw_fulfillment_tracking_number',
            'courier' => '_aw_fulfillment_courier',
            'service_code' => '_aw_fulfillment_service_code',
            'reference_id' => '_aw_fulfillment_reference_id',
            'signed_key' => '_aw_fulfillment_signed_key',
            'label_url' => '_aw_fulfillment_label_url',
            'payment_type' => '_aw_fulfillment_payment_type',
            'shipping_cost' => '_aw_fulfillment_shipping_cost',
            'insurance_price' => '_aw_fulfillment_insurance_price',
            'admin_fee' => '_aw_fulfillment_admin_fee',
            'order_id_api' => '_aw_fulfillment_order_id',
            'status' => '_aw_fulfillment_status',
            'payment_url' => '_aw_fulfillment_payment_url',
            'qr_string' => '_aw_fulfillment_qr_string',
            'payment_expires_at' => '_aw_fulfillment_payment_expires_at',
            'shipment_data' => '_aw_fulfillment_shipment_data',
            'coupon_code' => '_aw_fulfillment_coupon_code',
            'coupon_discount' => '_aw_fulfillment_coupon_discount',
            'is_cod' => '_aw_fulfillment_is_cod',
            // WooCommerce status before Generate Resi moved the order on; restored
            // when the shipment is cancelled or its AWB generation fails
            'prev_wc_status' => '_aw_fulfillment_prev_wc_status',
        );

        /**
         * Constructor
         */
        public function __construct()
        {
            // Register AJAX handlers
            add_action('wp_ajax_aw_fulfillment_check_eligibility', array($this, 'ajax_check_eligibility'));
            add_action('wp_ajax_aw_fulfillment_get_order_preview', array($this, 'ajax_get_order_preview'));
            add_action('wp_ajax_aw_fulfillment_get_rates', array($this, 'ajax_get_rates'));
            add_action('wp_ajax_aw_fulfillment_get_pickup_times', array($this, 'ajax_get_pickup_times'));
            add_action('wp_ajax_aw_fulfillment_create_shipment', array($this, 'ajax_create_shipment'));
            add_action('wp_ajax_aw_fulfillment_check_payment_status', array($this, 'ajax_check_payment_status'));
            add_action('wp_ajax_aw_fulfillment_check_awb_status', array($this, 'ajax_check_awb_status'));
            add_action('wp_ajax_aw_shipping_mark_order_completed', array($this, 'ajax_mark_order_completed'));
            add_action('wp_ajax_aw_fulfillment_validate_coupon', array($this, 'ajax_validate_coupon'));
            add_action('wp_ajax_aw_fulfillment_get_eligible_coupons', array($this, 'ajax_get_eligible_coupons'));
            add_action('wp_ajax_aw_fulfillment_dismiss_expired', array($this, 'ajax_dismiss_expired'));
            add_action('wp_ajax_aw_fulfillment_update_receiver', array($this, 'ajax_update_receiver'));
            add_action('wp_ajax_aw_fulfillment_lookup_area', array($this, 'ajax_lookup_area'));
            add_action('wp_ajax_aw_fulfillment_cancel_shipment', array($this, 'ajax_cancel_shipment'));
        }

        /**
         * Refuse Generate Resi when the order status is not ticked in
         * Fulfillment > Pengaturan > Syarat Generate Resi. Sends the JSON error.
         *
         * `status_not_eligible` is deliberately not `not_eligible`: Pengiriman
         * Massal stops its whole queue on the latter, but this only skips one order.
         *
         * @param WC_Order $order
         * @return bool True when the order may get a resi
         */
        private function guard_order_status($order)
        {
            if (aw_shipping_can_generate_resi($order)) {
                return true;
            }

            wp_send_json_error(array(
                'code' => 'status_not_eligible',
                'message' => sprintf(
                    /* translators: %s: WooCommerce order status label */
                    __('Status pesanan "%s" tidak diizinkan untuk Generate Resi. Atur status yang diizinkan di AgenWebsite Shipping > Fulfillment > Pengaturan.', 'agenwebsite-shipping'),
                    wc_get_order_status_name($order->get_status())
                ),
                'wc_status' => $order->get_status(),
            ));

            return false;
        }

        /**
         * Refuse Generate Resi for an order shipped abroad: AWB creation is
         * domestic only (api-core needs an Indonesian kecamatan/kelurahan), the
         * merchant drops the parcel off and uses Input Resi Manual
         * (AWShipping_International_Resi). Sends the JSON error before any API
         * call. Pengiriman Massal skips the row on this code.
         *
         * @param WC_Order $order
         * @return bool True when the order is domestic
         */
        private function guard_domestic($order)
        {
            if (!class_exists('AWShipping_International_Resi') || !AWShipping_International_Resi::is_international($order)) {
                return true;
            }

            wp_send_json_error(array(
                'code' => AWShipping_International_Resi::REFUSAL_CODE,
                'message' => AWShipping_International_Resi::refusal_message(),
                'country' => AWShipping_International_Resi::get_country($order),
            ));

            return false;
        }

        /**
         * Verify nonce and capabilities
         *
         * @return bool
         */
        private function verify_request()
        {
            if (!check_ajax_referer('aw_fulfillment_nonce', 'nonce', false)) {
                wp_send_json_error(array('message' => 'Invalid security token'));
                return false;
            }

            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return false;
            }

            return true;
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
         * Flatten an API error message into a single readable sentence
         *
         * Older API builds answer validation failures with an array of raw
         * constraint strings; the UI can only render text.
         *
         * @param mixed  $message
         * @param string $default
         * @return string
         */
        private function normalize_api_message($message, $default)
        {
            if (is_array($message)) {
                $parts = array();
                array_walk_recursive($message, function ($item) use (&$parts) {
                    if (is_scalar($item) && trim((string) $item) !== '') {
                        $parts[] = rtrim(trim((string) $item), '.');
                    }
                });
                $message = implode('. ', $parts);
                if ($message !== '') {
                    $message .= '.';
                }
            }

            $message = is_scalar($message) ? trim((string) $message) : '';

            return $message !== '' ? $message : $default;
        }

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
            // Initialize API logger
            $logger = AWShipping_API_Logger::get_instance();
            $log_id = $logger->log_request($endpoint, $body, $method);

            $license_data = $this->get_license_data();

            $body['license'] = apply_filters('aw_shipping_integrator_license', $license_data['code']);
            $body['product'] = apply_filters('aw_shipping_integrator_product', $this->product);
            $body['version'] = AW_SHIPPING_VERSION;

            $args = array(
                'timeout' => 500,
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body' => json_encode($body),
            );

            $url = AW_SHIPPING_API_URL . $endpoint;

            if ($method === 'POST') {
                $response = wp_remote_post($url, $args);
            } else {
                $response = wp_remote_get($url, $args);
            }

            // Log response
            $http_code = is_wp_error($response) ? 0 : wp_remote_retrieve_response_code($response);
            $logger->log_response($log_id, $response, $http_code);

            if (is_wp_error($response)) {
                return array(
                    'status' => 'error',
                    'message' => $response->get_error_message(),
                );
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            $code = wp_remote_retrieve_response_code($response);

            if ($code === 200) {
                // Check for special statuses from API (like pending_payment or error)
                $api_status = isset($body['status']) ? $body['status'] : 'success';

                // Preserve pending_payment status from API
                if ($api_status === 'pending_payment') {
                    return array(
                        'status' => 'pending_payment',
                        'data' => $body['data'] ?? $body,
                        'message' => $body['message'] ?? 'Pending payment',
                    );
                }

                // Detect error status in HTTP 200 response body
                if ($api_status === 'error') {
                    return array(
                        'status' => 'error',
                        'message' => $this->normalize_api_message(
                            $body['message'] ?? null,
                            __('Terjadi kesalahan pada server. Silakan coba lagi.', 'agenwebsite-shipping')
                        ),
                        'error_code' => $body['error_code'] ?? null,
                        'data' => $body['data'] ?? null,
                    );
                }

                return array(
                    'status' => 'success',
                    'data' => $body['data'] ?? $body,
                    'message' => $body['message'] ?? 'Success',
                );
            }

            return array(
                'status' => 'error',
                'message' => $this->normalize_api_message(
                    $body['message'] ?? null,
                    __('Gagal terhubung dengan server. Silakan coba lagi.', 'agenwebsite-shipping')
                ),
                'error_code' => $body['error_code'] ?? null,
                'data' => $body['data'] ?? null,
            );
        }

        /**
         * AJAX: Check eligibility for fulfillment
         *
         * Checks if the store is eligible to use fulfillment features
         * by calling the eligibility API endpoint
         */
        public function ajax_check_eligibility()
        {
            if (!$this->verify_request()) return;

            // First check shipper configuration locally
            $settings = get_option('aw_shipping_settings', array());
            $shipper_settings = isset($settings['awb']['shipper']) ? $settings['awb']['shipper'] : array();
            $shipper_configured = !empty($shipper_settings['name'])
                && !empty($shipper_settings['phone'])
                && !empty($shipper_settings['address'])
                && !empty($shipper_settings['province'])
                && !empty($shipper_settings['city'])
                && !empty($shipper_settings['postcode']);

            if (!$shipper_configured) {
                wp_send_json_success(array(
                    'eligible' => false,
                    'reason' => 'shipper_not_configured',
                    'message' => __('Lengkapi informasi pengirim terlebih dahulu untuk menggunakan fitur fulfillment.', 'agenwebsite-shipping'),
                ));
                return;
            }

            // Call eligibility API
            $action = isset($_POST['eligibility_action']) ? sanitize_text_field($_POST['eligibility_action']) : 'create_shipment';

            $response = $this->api_request('/shipment/eligibility', array(
                'action' => $action,
            ));

            if ($response['status'] === 'success') {
                $data = $response['data'];
                wp_send_json_success(array(
                    'eligible' => isset($data['eligible']) ? (bool) $data['eligible'] : false,
                    'reason' => isset($data['reason']) ? $data['reason'] : '',
                    'message' => isset($data['message']) ? $data['message'] : '',
                    'analysis_status' => isset($data['analysis_status']) ? $data['analysis_status'] : null,
                    'is_instant_eligible' => isset($data['is_instant_eligible']) ? (bool) $data['is_instant_eligible'] : false,
                ));
            } else {
                // API error - return as not eligible with error message
                wp_send_json_success(array(
                    'eligible' => false,
                    'reason' => 'api_error',
                    'message' => $response['message'] ?? __('Gagal memeriksa kelayakan. Silakan coba lagi.', 'agenwebsite-shipping'),
                ));
            }
        }

        /**
         * AJAX: Get order preview
         */
        public function ajax_get_order_preview()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;

            if (!$order_id) {
                wp_send_json_error(array('message' => 'Order ID required'));
                return;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            // Check for existing tracking
            $existing_tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
            if (!empty($existing_tracking)) {
                wp_send_json_error(array('message' => sprintf(__('Order already has tracking number: %s', 'agenwebsite-shipping'), $existing_tracking)));
                return;
            }

            // Check if shipment is already in WAITING_AWB status
            $fulfillment_status = $order->get_meta($this->meta_keys['status'], true);

            // Check for expired payment - clear meta to allow new shipment
            if ($this->is_payment_expired($order)) {
                $this->clear_expired_fulfillment_meta($order);
                // Reset status for further checks
                $fulfillment_status = '';
            }

            // Also check for EXPIRED status - clear meta to allow new shipment
            if (strtoupper($fulfillment_status) === 'EXPIRED') {
                $this->clear_expired_fulfillment_meta($order);
                $fulfillment_status = '';
            }

            if ($fulfillment_status === 'WAITING_AWB') {
                $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);
                wp_send_json_error(array('message' => sprintf(__('Shipment sudah dibuat dan menunggu AWB. Reference: %s', 'agenwebsite-shipping'), $reference_id)));
                return;
            }

            // Shipped abroad: before the receiver lookup (no postcode search either)
            if (!$this->guard_domestic($order)) {
                return;
            }

            if (!$this->guard_order_status($order)) {
                return;
            }

            // Get store settings
            $settings = get_option('aw_shipping_settings', array());
            $origin = isset($settings['origin']) ? $settings['origin'] : array();
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();

            $receiver = $this->get_receiver_data($order);

            // Parse shipper city (combined format: "City, District, Subdistrict")
            $shipper_city_combined = !empty($shipper_settings['city']) ? $shipper_settings['city'] : '';
            $shipper_city_parts = array_map('trim', explode(',', $shipper_city_combined));
            $shipper_city = isset($shipper_city_parts[0]) && !empty($shipper_city_parts[0]) ? $shipper_city_parts[0] : (isset($origin['city_name']) ? $origin['city_name'] : '');
            $shipper_district = isset($shipper_city_parts[1]) && !empty($shipper_city_parts[1]) ? $shipper_city_parts[1] : '';
            $shipper_subdistrict = isset($shipper_city_parts[2]) && !empty($shipper_city_parts[2]) ? $shipper_city_parts[2] : (isset($origin['subdistrict_name']) ? $origin['subdistrict_name'] : '');

            // Build shipper info - prefer AWB settings, fallback to origin
            $shipper = array(
                'name' => !empty($shipper_settings['name']) ? $shipper_settings['name'] : get_bloginfo('name'),
                'address' => !empty($shipper_settings['address']) ? $shipper_settings['address'] : (isset($origin['address']) ? $origin['address'] : ''),
                'province' => !empty($shipper_settings['province']) ? $shipper_settings['province'] : '',
                'city' => $shipper_city,
                'district' => $shipper_district,
                'subdistrict' => $shipper_subdistrict,
                'postcode' => !empty($shipper_settings['postcode']) ? $shipper_settings['postcode'] : (isset($origin['postal_code']) ? $origin['postal_code'] : ''),
                'phone' => !empty($shipper_settings['phone']) ? $shipper_settings['phone'] : (isset($origin['phone']) ? $origin['phone'] : ''),
                'email' => !empty($shipper_settings['email']) ? $shipper_settings['email'] : get_option('admin_email')
            );

            // Build items array with details. Weight follows what checkout shipped:
            // bundle contents packed in their container and virtual products weigh 0,
            // products without weight use Berat Default (AWShipping_Fulfillment_Package).
            $package = AWShipping_Fulfillment_Package::build($order);
            $items = array();
            $items_count = 0;
            $total_value = 0;

            foreach ($package['items'] as $row) {
                $items_count += $row['quantity'];
                $total_value += $row['line_total'];

                $items[] = array(
                    'sku' => $row['sku'],
                    'name' => $row['product_name'],
                    'price' => wc_price($row['unit_price']),
                    'price_raw' => $row['unit_price'],
                    'quantity' => (int) $row['quantity'],
                    'weight' => round($row['unit_weight'], 2),
                    'weight_total' => round($row['weight_total'], 2),
                    'length' => (float) $row['length'],
                    'width' => (float) $row['width'],
                    'height' => (float) $row['height'],
                    'ships' => $row['ships'],
                    'shipping_status' => $row['status'],
                    'weight_note' => $row['note'],
                );
            }

            $total_weight = $package['total_weight'];

            // Get customer selected shipping method from checkout
            $customer_shipping = array();
            $shipping_items = $order->get_items('shipping');
            if (!empty($shipping_items)) {
                foreach ($shipping_items as $shipping_item) {
                    // Extract courier/service from meta data
                    $courier_info = '';
                    $service_info = '';
                    $service_id_info = '';

                    $meta_data = $shipping_item->get_meta_data();
                    foreach ($meta_data as $meta) {
                        $data = $meta->get_data();
                        if (isset($data['key'])) {
                            // Check for agenwebsite-shipping meta keys
                            if (in_array($data['key'], array('_aw_courier', 'courier', 'aw_courier'))) {
                                $courier_info = $data['value'];
                            }
                            if (in_array($data['key'], array('_aw_service', 'service', 'aw_service'))) {
                                $service_info = $data['value'];
                            }
                            // Checkout service identifier (e.g. gosend_instantgojek) - baked into
                            // the rate meta by AWShipping_Main::calculate_shipping(). The fulfillment
                            // UI maps it to the matching rate_code so the customer's pick is
                            // pre-selected (see serviceRateCodeMap in fulfillment-orders.js).
                            if (in_array($data['key'], array('service_id', '_aw_service_id', 'aw_service_id'))) {
                                $service_id_info = $data['value'];
                            }
                        }
                    }

                    // Older orders may only carry the plain 'service' meta
                    if ($service_id_info === '' && is_scalar($service_info)) {
                        $service_id_info = $service_info;
                    }

                    $customer_shipping = array(
                        'method_id' => $shipping_item->get_method_id(),
                        'method_title' => $shipping_item->get_method_title(),
                        'total' => html_entity_decode(strip_tags(wc_price($shipping_item->get_total()))),
                        'total_raw' => $shipping_item->get_total(),
                        'instance_id' => $shipping_item->get_instance_id(),
                        'courier' => $courier_info,
                        'service' => $service_info,
                        'service_id' => is_scalar($service_id_info) ? strtolower(trim((string) $service_id_info)) : '',
                    );
                    break; // Usually only one shipping method per order
                }
            }

            // Check coordinate availability for instant shipping
            $coordinates = $this->get_order_coordinates($order);

            // Insurance the customer already paid for at checkout (separate feature)
            $customer_insurance_paid = $order->get_meta('_agenwebsite_has_insurance', true) === 'yes';
            $customer_insurance_amount = floatval($order->get_meta('_agenwebsite_insurance_total', true));

            // Return order preview data
            $preview_data = array(
                'order_id' => $order_id,
                'order_number' => $order->get_order_number(),
                'order_total' => wc_price($order->get_total()),
                'order_total_raw' => $order->get_total(),
                'shipper' => $shipper,
                'receiver' => $receiver,
                'items' => $items,
                'items_count' => $items_count,
                // Shipment weight (kg, at least min_weight) and the plain item sum behind it
                'total_weight' => round($total_weight, 2),
                'items_weight' => round($package['items_weight'], 2),
                'min_weight' => $package['min_weight'],
                'default_weight' => $package['default_weight'],
                'total_value' => $total_value,
                'customer_shipping' => $customer_shipping,
                'customer_insurance_paid' => $customer_insurance_paid,
                'customer_insurance_amount' => $customer_insurance_amount,
                'has_coordinates' => !empty($coordinates['receiver_latlng']),
                // The modal's COD / NON-COD default (integrators with features.cod_toggle)
                'payment_method' => (string) $order->get_payment_method(),
                'payment_method_title' => wp_strip_all_tags((string) $order->get_payment_method_title()),
                'is_cod' => aw_shipping_order_is_cod($order),
            );

            /**
             * Companion plugins may add keys to the modal's preview payload
             * (e.g. AgenWebsite Multi Warehouse adds `awmw`). Read by the
             * `aw_fulfillment:preview_rendered` JS event listeners.
             *
             * @param array    $preview_data
             * @param WC_Order $order
             */
            wp_send_json_success(apply_filters('aw_shipping_order_preview_data', $preview_data, $order));
        }

        /**
         * Items of the rate request and the create-order payload.
         *
         * Weights come from AWShipping_Fulfillment_Package: what WooCommerce
         * shipped at checkout. Items that did not ship (bundle contents packed in
         * their container, virtual products) stay in the list for the package
         * description and declared value, with weight and dimensions 0, so
         * api-core's sum of weight x quantity matches checkout (decree.co.id
         * #761: a 1 kg bundle with three weightless children went out as 4 kg).
         *
         * @param WC_Order $order
         * @param bool     $for_create Create-order flavour: item name and whole-rupiah
         *                             prices (as the create payload always sent them).
         * @return array
         */
        private function build_api_items($order, $for_create)
        {
            $package = AWShipping_Fulfillment_Package::build($order);
            $items = array();

            foreach ($package['items'] as $row) {
                $items[] = array(
                    'sku' => (string) $row['sku'],
                    'name' => (string) ($for_create ? $row['name'] : $row['product_name']),
                    'price' => $for_create ? intval($row['unit_price']) : (float) $row['unit_price'],
                    'quantity' => (int) $row['quantity'],
                    'weight' => (float) round($row['unit_weight'], 3),
                    'length' => (float) $row['length'],
                    'width' => (float) $row['width'],
                    'height' => (float) $row['height'],
                );
            }

            return $items;
        }

        /**
         * Indonesian province names keyed by WooCommerce state code
         *
         * @return array
         */
        private function get_provinces()
        {
            return array(
                'AC' => 'Aceh',
                'SU' => 'Sumatera Utara',
                'SB' => 'Sumatera Barat',
                'RI' => 'Riau',
                'JA' => 'Jambi',
                'SS' => 'Sumatera Selatan',
                'BE' => 'Bengkulu',
                'LA' => 'Lampung',
                'BB' => 'Kepulauan Bangka Belitung',
                'KR' => 'Kepulauan Riau',
                'JK' => 'DKI Jakarta',
                'JB' => 'Jawa Barat',
                'JT' => 'Jawa Tengah',
                'YO' => 'DI Yogyakarta',
                'JI' => 'Jawa Timur',
                'BT' => 'Banten',
                'BA' => 'Bali',
                'NB' => 'Nusa Tenggara Barat',
                'NT' => 'Nusa Tenggara Timur',
                'KB' => 'Kalimantan Barat',
                'KT' => 'Kalimantan Tengah',
                'KS' => 'Kalimantan Selatan',
                'KI' => 'Kalimantan Timur',
                'KU' => 'Kalimantan Utara',
                'SA' => 'Sulawesi Utara',
                'ST' => 'Sulawesi Tengah',
                'SN' => 'Sulawesi Selatan',
                'SG' => 'Sulawesi Tenggara',
                'GO' => 'Gorontalo',
                'SR' => 'Sulawesi Barat',
                'MA' => 'Maluku',
                'MU' => 'Maluku Utara',
                'PA' => 'Papua',
                'PB' => 'Papua Barat',
            );
        }

        /**
         * Get province name from state code
         *
         * @param string $state_code
         * @return string
         */
        private function get_province_name($state_code)
        {
            $provinces = $this->get_provinces();

            return isset($provinces[$state_code]) ? $provinces[$state_code] : $state_code;
        }

        /**
         * Resolve a free-text province back to its WooCommerce state code
         *
         * Matches a code or a name (ours, then WooCommerce's own ID states)
         * case-insensitively. Unknown text is returned as-is, which
         * get_province_name() then passes straight through.
         *
         * @param string $province
         * @return string
         */
        private function resolve_state_code($province)
        {
            $province = trim((string) $province);
            if ($province === '') {
                return '';
            }

            $lists = array($this->get_provinces());
            if (function_exists('WC') && WC()->countries) {
                $wc_states = WC()->countries->get_states('ID');
                if (is_array($wc_states)) {
                    $lists[] = $wc_states;
                }
            }

            foreach ($lists as $states) {
                foreach ($states as $code => $name) {
                    if (strcasecmp($province, (string) $code) === 0 || strcasecmp($province, html_entity_decode((string) $name)) === 0) {
                        return (string) $code;
                    }
                }
            }

            return $province;
        }

        /**
         * Receiver (Penerima) of an order - the single source for the modal
         * preview, the rate request and the create-order payload
         *
         * Shipping fields with billing fallbacks. The city may carry the
         * combined "City, District, Subdistrict" format. Without it the kecamatan
         * comes from AWShipping_Receiver_Area: address_2 only when it names a
         * kecamatan/kelurahan of the postcode, else the postcode itself when it
         * belongs to one kecamatan, else nothing (`district` empty, `area_source`
         * '') and Generate Resi refuses until the merchant picks one. Free-text
         * address_2 is street detail, so it is appended to the address. The phone
         * prefers the shipping phone, which is where the modal's Penerima editor
         * saves it.
         *
         * @param WC_Order $order
         * @return array name, address, province, city, district, subdistrict, postcode, phone, email,
         *               area_source ('city'|'address_2'|'postcode'|''), area_candidates (list of {district, subdistrict})
         */
        private function get_receiver_data($order)
        {
            $name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
            if (empty($name)) {
                $name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            }

            // Address line 2 from the same address as line 1
            $address = $order->get_shipping_address_1();
            $address_2 = $order->get_shipping_address_2();
            if (empty($address)) {
                $address = $order->get_billing_address_1();
                $address_2 = $order->get_billing_address_2();
            }
            $address = trim((string) $address);
            $address_2 = trim((string) $address_2);

            $city_raw = $order->get_shipping_city();
            if (empty($city_raw)) {
                $city_raw = $order->get_billing_city();
            }

            $state = $order->get_shipping_state();
            if (empty($state)) {
                $state = $order->get_billing_state();
            }

            $postcode = $order->get_shipping_postcode();
            if (empty($postcode)) {
                $postcode = $order->get_billing_postcode();
            }

            $phone = $order->get_shipping_phone();
            if (empty($phone)) {
                $phone = $order->get_billing_phone();
            }

            // Parse city field - Indonesian format may contain "City, District, Subdistrict"
            $city = (string) $city_raw;
            $district = '';
            $subdistrict = '';
            $area_source = '';
            $area_candidates = array();
            $address_2_used = false;

            if (!empty($city_raw) && strpos($city_raw, ',') !== false) {
                $city_parts = array_map('trim', explode(',', $city_raw));
                $city = isset($city_parts[0]) ? $city_parts[0] : $city_raw;
                $district = isset($city_parts[1]) ? $city_parts[1] : '';
                $subdistrict = isset($city_parts[2]) && $city_parts[2] !== '' ? $city_parts[2] : $district;
                if ($district !== '') {
                    $area_source = 'city';
                }
            }

            // No kecamatan in the city field (checkout without the area picker, or a
            // typed city). Never guess it from free-text address_2 (amapolalabel.com
            // #21403: "Perumahan" went out as the kecamatan and Everpro answered
            // "destination is not found").
            if ($district === '') {
                $area = AWShipping_Receiver_Area::resolve($city, $address_2, $postcode);
                $district = $area['district'];
                $subdistrict = $area['subdistrict'];
                $area_source = $area['source'];
                $area_candidates = $area['candidates'];
                $address_2_used = $area['address_2_used'];
            }

            // address_2 that is not the area is street detail (perumahan, blok, unit)
            if ($address_2 !== '' && !$address_2_used && stripos($address, $address_2) === false) {
                $address = $address !== '' ? $address . ', ' . $address_2 : $address_2;
            }

            return array(
                'name' => $name,
                'address' => $address,
                'province' => $this->get_province_name($state),
                'city' => $city,
                'district' => $district,
                'subdistrict' => $subdistrict,
                'postcode' => $postcode,
                'phone' => $this->format_phone($phone),
                'email' => $order->get_billing_email(),
                'area_source' => $area_source,
                'area_candidates' => $area_candidates,
            );
        }

        /**
         * Error for a receiver without a kecamatan: the courier cannot route it.
         *
         * @return string
         */
        private function receiver_area_missing_message()
        {
            return __('Kecamatan penerima belum diisi. Klik Ubah di kotak Penerima, pilih Kecamatan dan Kelurahan, lalu Simpan sebelum membuat resi.', 'agenwebsite-shipping');
        }

        /**
         * AJAX: Update the receiver (Penerima) from the Generate Resi modal
         *
         * Writes the edits into the WooCommerce order itself - shipping name,
         * address, city, postcode, state and phone, plus the billing email
         * (WooCommerce has no shipping email) - so everything read through
         * get_receiver_data() picks them up. The modal re-quotes afterwards.
         */
        public function ajax_update_receiver()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;

            if (!$order_id) {
                wp_send_json_error(array('message' => 'Order ID required'));
                return;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            // Same guards as the preview: the receiver is frozen once a shipment exists
            $existing_tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
            $fulfillment_status = $order->get_meta($this->meta_keys['status'], true);
            if (!empty($existing_tracking) || $fulfillment_status === 'WAITING_AWB') {
                wp_send_json_error(array('message' => __('Data penerima tidak dapat diubah karena shipment sudah dibuat.', 'agenwebsite-shipping')));
                return;
            }

            $fields = array();
            foreach (array('name', 'address', 'city', 'district', 'subdistrict', 'postcode', 'province', 'phone', 'email') as $key) {
                $fields[$key] = isset($_POST[$key]) ? trim(sanitize_text_field(wp_unslash($_POST[$key]))) : '';
            }

            // Commas are the separator of the combined city format - keep them out of the parts
            foreach (array('city', 'district', 'subdistrict') as $key) {
                $fields[$key] = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $fields[$key])));
            }

            if ($fields['name'] === '' || $fields['address'] === '' || $fields['city'] === ''
                || $fields['postcode'] === '' || $fields['province'] === '' || $fields['phone'] === '') {
                wp_send_json_error(array('message' => __('Nama, alamat, kota, kode pos, provinsi, dan telepon wajib diisi.', 'agenwebsite-shipping')));
                return;
            }

            if (!preg_match('/^\d{5}$/', $fields['postcode'])) {
                wp_send_json_error(array('message' => __('Kode pos harus 5 digit angka.', 'agenwebsite-shipping')));
                return;
            }

            $phone_digits = preg_replace('/\D/', '', $fields['phone']);
            if (strlen($phone_digits) < 8 || strlen($phone_digits) > 15) {
                wp_send_json_error(array('message' => __('Nomor telepon tidak valid (8-15 digit).', 'agenwebsite-shipping')));
                return;
            }

            if ($fields['email'] !== '' && !is_email($fields['email'])) {
                wp_send_json_error(array('message' => __('Format email tidak valid.', 'agenwebsite-shipping')));
                return;
            }

            // A lone Kelurahan is really the Kecamatan level
            if ($fields['district'] === '' && $fields['subdistrict'] !== '') {
                $fields['district'] = $fields['subdistrict'];
                $fields['subdistrict'] = '';
            }

            // The courier routes on the kecamatan; a receiver without one cannot get a resi
            if ($fields['district'] === '') {
                wp_send_json_error(array(
                    'code' => 'receiver_area_missing',
                    'field' => 'district',
                    'message' => __('Kecamatan wajib diisi. Pilih dari daftar kecamatan kode pos ini, atau ketik nama kecamatannya.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $city_combined = $fields['city'];
            if ($fields['district'] !== '') {
                $city_combined .= ', ' . $fields['district'];
                if ($fields['subdistrict'] !== '' && strcasecmp($fields['subdistrict'], $fields['district']) !== 0) {
                    $city_combined .= ', ' . $fields['subdistrict'];
                }
            }

            $name_parts = preg_split('/\s+/', $fields['name'], 2);

            $before = $this->get_receiver_data($order);

            $order->set_shipping_first_name($name_parts[0]);
            $order->set_shipping_last_name(isset($name_parts[1]) ? $name_parts[1] : '');
            $order->set_shipping_address_1($fields['address']);
            $order->set_shipping_city($city_combined);
            $order->set_shipping_postcode($fields['postcode']);
            $order->set_shipping_state($this->resolve_state_code($fields['province']));
            $order->set_shipping_phone($fields['phone']);
            if (!$order->get_shipping_country()) {
                $order->set_shipping_country($order->get_billing_country() ? $order->get_billing_country() : 'ID');
            }
            // An emptied email keeps the buyer's billing email
            if ($fields['email'] !== '' && $fields['email'] !== $order->get_billing_email()) {
                $order->set_billing_email($fields['email']);
            }

            $after = $this->get_receiver_data($order);

            $labels = array(
                'name' => __('Nama', 'agenwebsite-shipping'),
                'address' => __('Alamat', 'agenwebsite-shipping'),
                'city' => __('Kota', 'agenwebsite-shipping'),
                'district' => __('Kecamatan', 'agenwebsite-shipping'),
                'subdistrict' => __('Kelurahan', 'agenwebsite-shipping'),
                'postcode' => __('Kode Pos', 'agenwebsite-shipping'),
                'province' => __('Provinsi', 'agenwebsite-shipping'),
                'phone' => __('Telepon', 'agenwebsite-shipping'),
                'email' => __('Email', 'agenwebsite-shipping'),
            );
            $changes = array();
            foreach ($labels as $key => $label) {
                $old = (string) $before[$key];
                $new = (string) $after[$key];
                if ($old !== $new) {
                    $changes[] = sprintf('%s: %s → %s', $label, $old !== '' ? $old : '-', $new !== '' ? $new : '-');
                }
            }

            if (!empty($changes)) {
                $order->save();
                $order->add_order_note(
                    __('Data penerima diperbarui dari Buat Resi:', 'agenwebsite-shipping') . "\n" . implode("\n", $changes),
                    0,
                    true
                );
            }

            wp_send_json_success(array(
                'receiver' => $after,
                'changed' => !empty($changes),
            ));
        }

        /**
         * AJAX: Kecamatan / kelurahan of a postcode, for the Penerima editor's
         * pick lists. Same cached lookup as get_receiver_data().
         */
        public function ajax_lookup_area()
        {
            if (!$this->verify_request()) return;

            $postcode = isset($_POST['postcode']) ? preg_replace('/\D/', '', sanitize_text_field(wp_unslash($_POST['postcode']))) : '';
            if (strlen($postcode) !== 5) {
                wp_send_json_error(array('message' => __('Kode pos harus 5 digit angka.', 'agenwebsite-shipping')));
                return;
            }

            $city = isset($_POST['city']) ? sanitize_text_field(wp_unslash($_POST['city'])) : '';
            $area = AWShipping_Receiver_Area::resolve($city, '', $postcode);

            wp_send_json_success(array(
                'postcode' => $postcode,
                'areas' => $area['candidates'],
            ));
        }

        /**
         * AJAX: Get shipping rates
         */
        public function ajax_get_rates()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;

            if (!$order_id) {
                wp_send_json_error(array('message' => 'Order ID required'));
                return;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            if (!$this->guard_domestic($order)) {
                return;
            }

            $shipment_type = isset($_POST['shipment_type']) ? sanitize_text_field($_POST['shipment_type']) : 'PICKUP';
            if (!in_array($shipment_type, array('PICKUP', 'DROP'), true)) {
                $shipment_type = 'PICKUP';
            }

            $insurance = !empty($_POST['insurance']);

            $rate_data = $this->build_rate_request_data($order, $shipment_type, $insurance);

            // Call API for rates
            $response = $this->api_request('/shipment/rates', $rate_data);

            if ($response['status'] === 'success') {
                $rates = $response['data'] ?? array();

                // How well each rate matches the customer's checkout pick (0-3). The
                // Generate Resi modal pre-selects on it, Pengiriman Massal ranks on it.
                if (is_array($rates)) {
                    $customer = AWShipping_Rate_Matcher::get_customer_selection($order);
                    foreach ($rates as $index => $rate) {
                        if (is_array($rate)) {
                            $rates[$index]['aw_match_score'] = AWShipping_Rate_Matcher::score($rate, $customer['courier'], $customer['service_id']);
                        }
                    }
                }

                $rates = apply_filters('aw_shipping_get_rates_response', $rates, $order);
                wp_send_json_success(array(
                    'rates' => $rates,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * Get order coordinates for instant shipping
         *
         * Extracts and validates lat/lng from order pinpoint meta
         * and shipper settings for instant courier rate calculation.
         *
         * @param WC_Order $order
         * @return array Array with 'shipper_latlng' and 'receiver_latlng' keys
         */
        private function get_order_coordinates($order)
        {
            $billing_pinpoint = $order->get_meta('agenwebsite_billing_pinpoint');
            $shipping_pinpoint = $order->get_meta('agenwebsite_shipping_pinpoint');

            $receiver_latlng = !empty($shipping_pinpoint) ? $shipping_pinpoint : $billing_pinpoint;

            if (!empty($receiver_latlng) && strpos($receiver_latlng, ',') !== false) {
                $parts = array_map('trim', explode(',', $receiver_latlng));
                if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
                    $receiver_latlng = null;
                }
            } else {
                $receiver_latlng = null;
            }

            $settings = get_option('aw_shipping_settings', array());
            $lat = isset($settings['position_latitude']) ? trim($settings['position_latitude']) : '';
            $lng = isset($settings['position_longitude']) ? trim($settings['position_longitude']) : '';
            $shipper_latlng = (!empty($lat) && !empty($lng) && is_numeric($lat) && is_numeric($lng))
                ? $lat . ',' . $lng
                : null;

            return array(
                'shipper_latlng' => $shipper_latlng,
                'receiver_latlng' => $receiver_latlng,
            );
        }

        /**
         * Build rate request data from order
         *
         * @param WC_Order $order
         * @param string   $shipment_type
         * @param bool     $insurance Whether to request shipping insurance pricing
         * @return array
         */
        private function build_rate_request_data($order, $shipment_type = 'PICKUP', $insurance = false)
        {
            $settings = get_option('aw_shipping_settings', array());
            $origin = isset($settings['origin']) ? $settings['origin'] : array();
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();

            $receiver = $this->get_receiver_data($order);

            // Parse shipper city (combined format: "City, District, Subdistrict")
            $shipper_city_combined = !empty($shipper_settings['city']) ? $shipper_settings['city'] : '';
            $shipper_city_parts = array_map('trim', explode(',', $shipper_city_combined));
            $shipper_city = isset($shipper_city_parts[0]) && !empty($shipper_city_parts[0]) ? $shipper_city_parts[0] : (isset($origin['city_name']) ? $origin['city_name'] : '');
            $shipper_district = isset($shipper_city_parts[1]) && !empty($shipper_city_parts[1]) ? $shipper_city_parts[1] : $shipper_city;
            $shipper_subdistrict = isset($shipper_city_parts[2]) && !empty($shipper_city_parts[2]) ? $shipper_city_parts[2] : (isset($origin['subdistrict_name']) ? $origin['subdistrict_name'] : $shipper_district);

            // Build items array with details. api-core weighs the parcel as the sum of
            // weight x quantity (at least 1 kg): items that did not ship at checkout
            // (bundle contents, virtual products) stay listed with weight 0.
            $items = $this->build_api_items($order, false);

            // Receiver email - use billing email or generate placeholder
            $receiver_email = $receiver['email'];
            if (empty($receiver_email)) {
                $receiver_email = 'customer-' . $order->get_id() . '@placeholder.local';
            }

            // Shipper email
            $shipper_email = !empty($shipper_settings['email']) ? $shipper_settings['email'] : get_option('admin_email');

            $data = array(
                'integrator' => apply_filters('aw_shipping_integrator', 'agenwebsite'),
                'environment' => apply_filters('aw_shipping_integrator_environment', 'production'),
                'order_id' => (string) $order->get_id(),
                'receiver' => array(
                    'name' => (string) $receiver['name'],
                    'address' => (string) $receiver['address'],
                    'province' => (string) $receiver['province'],
                    'city' => (string) $receiver['city'],
                    'district' => (string) $receiver['district'],
                    'subdistrict' => (string) $receiver['subdistrict'],
                    'postcode' => (string) $receiver['postcode'],
                    'phone' => (string) $receiver['phone'],
                    'email' => (string) $receiver_email,
                ),
                'shipper' => array(
                    'name' => (string) (!empty($shipper_settings['name']) ? $shipper_settings['name'] : get_bloginfo('name')),
                    'address' => (string) (!empty($shipper_settings['address']) ? $shipper_settings['address'] : (isset($origin['address']) ? $origin['address'] : '')),
                    'province' => (string) (!empty($shipper_settings['province']) ? $shipper_settings['province'] : ''),
                    'city' => (string) $shipper_city,
                    'district' => (string) $shipper_district,
                    'subdistrict' => (string) $shipper_subdistrict,
                    'postcode' => (string) (!empty($shipper_settings['postcode']) ? $shipper_settings['postcode'] : (isset($origin['postal_code']) ? $origin['postal_code'] : '')),
                    'phone' => (string) (!empty($shipper_settings['phone']) ? $this->format_phone($shipper_settings['phone']) : (isset($origin['phone']) ? $this->format_phone($origin['phone']) : '')),
                    'email' => (string) $shipper_email,
                ),
                'items' => $items,
                'shipment_type' => $shipment_type,
                'is_use_insurance' => (bool) $insurance,
                'credentials' => apply_filters('aw_shipping_integrator_credentials', new \stdClass()),
            );

            $coordinates = $this->get_order_coordinates($order);
            if (!empty($coordinates['receiver_latlng'])) {
                $data['receiver']['latlng'] = $coordinates['receiver_latlng'];
            }
            if (!empty($coordinates['shipper_latlng'])) {
                $data['shipper']['latlng'] = $coordinates['shipper_latlng'];
            }

            return apply_filters('aw_shipping_rate_request_body', $data, $order);
        }

        /**
         * AJAX: Get pickup times
         */
        public function ajax_get_pickup_times()
        {
            if (!$this->verify_request()) return;

            $courier = isset($_POST['courier']) ? sanitize_text_field($_POST['courier']) : '';
            $rate_code = isset($_POST['rate_code']) ? sanitize_text_field($_POST['rate_code']) : '';
            $signed_key = isset($_POST['signed_key']) ? sanitize_text_field($_POST['signed_key']) : '';

            // Paxel Instant has no pickup slots: the driver is searched as soon as
            // the resi exists. One slot only, today from now to now + 2 h, no day
            // to pick. Neither Everpro's list nor the next-day fallback below
            // applies (an Instant order was booked for the next morning, 17 Nov).
            if (self::is_paxel_instant_rate_code($rate_code)) {
                wp_send_json_success(array(
                    'pickup_times' => self::get_instant_pickup_times(),
                    'is_instant' => true,
                ));
                return;
            }

            // Get settings for environment
            $settings = get_option('aw_shipping_settings', array());
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $environment = isset($awb_settings['environment']) ? $awb_settings['environment'] : 'production';

            // Build request payload
            $payload = array(
                'integrator' => 'agenwebsite',
                'environment' => $environment,
                'timezone' => 'Asia/Jakarta',
            );

            // Add rate codes if provided (API expects string, not array)
            if (!empty($rate_code)) {
                $payload['rate_codes'] = strval($rate_code);
            }

            if (!empty($signed_key)) {
                $payload['signed_key'] = $signed_key;
            }

            if (!empty($courier)) {
                $payload['courier'] = $courier;
            }

            // Call API for pickup times
            $response = $this->api_request('/shipment/pickup-times', $payload);

            if ($response['status'] === 'success') {
                $pickup_data = $response['data'] ?? array();

                // Transform to consistent format if needed
                $formatted_times = $this->format_pickup_times($pickup_data);

                wp_send_json_success(array(
                    'pickup_times' => $formatted_times,
                    'raw_data' => $pickup_data,
                ));
            } else {
                // Return default pickup times if API fails
                $default_times = $this->get_default_pickup_times();
                wp_send_json_success(array(
                    'pickup_times' => $default_times,
                    'is_default' => true,
                    'message' => $response['message'],
                ));
            }
        }

        /**
         * Format pickup times to consistent structure
         *
         * @param array $pickup_data
         * @return array
         */
        private function format_pickup_times($pickup_data)
        {
            if (empty($pickup_data) || !is_array($pickup_data)) {
                return $this->get_default_pickup_times();
            }

            $formatted = array();

            foreach ($pickup_data as $logistic_data) {
                if (empty($logistic_data['pickup_time_list'])) {
                    continue;
                }

                $logistic_entry = array(
                    'logistic_name' => $logistic_data['logistic_name'] ?? '',
                    'rate_code' => $logistic_data['rate_code'] ?? '',
                    'dates' => array(),
                );

                foreach ($logistic_data['pickup_time_list'] as $date_info) {
                    $date_entry = array(
                        'date' => $date_info['date'] ?? '',
                        'day_name' => $date_info['day_name'] ?? '',
                        'date_formatted' => !empty($date_info['date']) ? date('d M Y', strtotime($date_info['date'])) : '',
                        'time_slots' => array(),
                    );

                    if (!empty($date_info['pickup_times'])) {
                        foreach ($date_info['pickup_times'] as $time_slot) {
                            if (empty($time_slot['condition'])) {
                                continue; // Skip unavailable slots
                            }

                            $date_entry['time_slots'][] = array(
                                'start_at' => $time_slot['start_at'] ?? '',
                                'end_at' => $time_slot['end_at'] ?? '',
                                'time_range' => $time_slot['time_range'] ?? '',
                                'is_cutoff' => !empty($time_slot['cut_off']),
                                'available' => !empty($time_slot['condition']),
                            );
                        }
                    }

                    if (!empty($date_entry['time_slots'])) {
                        $logistic_entry['dates'][] = $date_entry;
                    }
                }

                if (!empty($logistic_entry['dates'])) {
                    $formatted[] = $logistic_entry;
                }
            }

            return !empty($formatted) ? $formatted : $this->get_default_pickup_times();
        }

        /**
         * Get default pickup times when API fails
         *
         * @return array
         */
        private function get_default_pickup_times()
        {
            $tomorrow = new DateTime('tomorrow', new DateTimeZone('Asia/Jakarta'));
            $day_after = new DateTime('+2 days', new DateTimeZone('Asia/Jakarta'));

            return array(
                array(
                    'logistic_name' => 'Default',
                    'rate_code' => 'default',
                    'dates' => array(
                        array(
                            'date' => $tomorrow->format('Y-m-d'),
                            'day_name' => $this->get_indonesian_day($tomorrow->format('l')),
                            'date_formatted' => $tomorrow->format('d M Y'),
                            'time_slots' => array(
                                array(
                                    'start_at' => $tomorrow->format('Y-m-d') . 'T09:00:00+07:00',
                                    'end_at' => $tomorrow->format('Y-m-d') . 'T12:00:00+07:00',
                                    'time_range' => '09:00 - 12:00',
                                    'is_cutoff' => false,
                                    'available' => true,
                                ),
                                array(
                                    'start_at' => $tomorrow->format('Y-m-d') . 'T13:00:00+07:00',
                                    'end_at' => $tomorrow->format('Y-m-d') . 'T17:00:00+07:00',
                                    'time_range' => '13:00 - 17:00',
                                    'is_cutoff' => false,
                                    'available' => true,
                                ),
                            ),
                        ),
                        array(
                            'date' => $day_after->format('Y-m-d'),
                            'day_name' => $this->get_indonesian_day($day_after->format('l')),
                            'date_formatted' => $day_after->format('d M Y'),
                            'time_slots' => array(
                                array(
                                    'start_at' => $day_after->format('Y-m-d') . 'T09:00:00+07:00',
                                    'end_at' => $day_after->format('Y-m-d') . 'T12:00:00+07:00',
                                    'time_range' => '09:00 - 12:00',
                                    'is_cutoff' => false,
                                    'available' => true,
                                ),
                                array(
                                    'start_at' => $day_after->format('Y-m-d') . 'T13:00:00+07:00',
                                    'end_at' => $day_after->format('Y-m-d') . 'T17:00:00+07:00',
                                    'time_range' => '13:00 - 17:00',
                                    'is_cutoff' => false,
                                    'available' => true,
                                ),
                            ),
                        ),
                    ),
                ),
            );
        }

        /**
         * Whether a fulfillment rate code is Paxel Instant (GoSend via Paxel). The
         * Paxel Official lane and Everpro both use PAXEL_INSTANT.
         *
         * @param string $rate_code
         * @return bool
         */
        public static function is_paxel_instant_rate_code($rate_code)
        {
            return strtoupper(trim((string) $rate_code)) === 'PAXEL_INSTANT';
        }

        /**
         * The single Paxel Instant pickup slot: today (WIB), from now to now + 2 h,
         * in the same shape as format_pickup_times(). The minute is rounded down.
         * After 22:00 the end falls on the next calendar day; the slot is still
         * "today", since the driver search starts right away.
         *
         * @param int|null $now Unix timestamp, for tests. Defaults to now.
         * @return array
         */
        public static function get_instant_pickup_times($now = null)
        {
            $zone = new DateTimeZone('Asia/Jakarta');
            $start = new DateTime('@' . (null === $now ? time() : (int) $now));
            $start->setTimezone($zone);
            $start->setTime((int) $start->format('H'), (int) $start->format('i'), 0);
            $end = clone $start;
            $end->modify('+2 hours');

            $range = $start->format('H:i') . ' - ' . $end->format('H:i');

            return array(
                array(
                    'logistic_name' => 'Paxel',
                    'rate_code' => 'PAXEL_INSTANT',
                    'dates' => array(
                        array(
                            'date' => $start->format('Y-m-d'),
                            'day_name' => __('Hari ini', 'agenwebsite-shipping'),
                            'date_formatted' => $start->format('d M Y'),
                            'time_slots' => array(
                                array(
                                    'start_at' => $start->format('Y-m-d\TH:i:sP'),
                                    'end_at' => $end->format('Y-m-d\TH:i:sP'),
                                    /* translators: %s: time range, e.g. 13:05 - 15:05 */
                                    'time_range' => sprintf(__('Hari ini, %s', 'agenwebsite-shipping'), $range),
                                    'is_cutoff' => false,
                                    'available' => true,
                                ),
                            ),
                        ),
                    ),
                ),
            );
        }

        /**
         * Get Indonesian day name
         *
         * @param string $english_day
         * @return string
         */
        private function get_indonesian_day($english_day)
        {
            $days = array(
                'Sunday' => 'Minggu',
                'Monday' => 'Senin',
                'Tuesday' => 'Selasa',
                'Wednesday' => 'Rabu',
                'Thursday' => 'Kamis',
                'Friday' => 'Jumat',
                'Saturday' => 'Sabtu',
            );

            return isset($days[$english_day]) ? $days[$english_day] : $english_day;
        }

        /**
         * Check eligibility before fulfillment actions
         *
         * @param string $action The action to check eligibility for
         * @return array|true Returns true if eligible, error array if not
         */
        private function check_eligibility($action = 'create_shipment')
        {
            $response = $this->api_request('/shipment/eligibility', array(
                'action' => $action,
            ));

            if ($response['status'] !== 'success') {
                return array(
                    'eligible' => false,
                    'message' => $response['message'] ?? 'Gagal memeriksa eligibility',
                );
            }

            $data = $response['data'] ?? array();

            if (empty($data['eligible'])) {
                return array(
                    'eligible' => false,
                    'reason' => $data['reason'] ?? 'unknown',
                    'message' => $data['message'] ?? 'Tidak eligible untuk fulfillment',
                    'redirect_url' => $data['redirect_url'] ?? null,
                    'limits' => $data['limits'] ?? null,
                    'analysis_status' => $data['analysis_status'] ?? null,
                );
            }

            return true;
        }

        /**
         * AJAX: Create shipment
         */
        public function ajax_create_shipment()
        {
            if (!$this->verify_request()) return;

            // Shipped abroad: refused before the eligibility API call
            $posted_order = wc_get_order(isset($_POST['order_id']) ? intval($_POST['order_id']) : 0);
            if ($posted_order && !$this->guard_domestic($posted_order)) {
                return;
            }

            // Check eligibility first
            $eligibility = $this->check_eligibility('create_shipment');
            if ($eligibility !== true) {
                wp_send_json_error(array(
                    'code' => 'not_eligible',
                    'message' => $eligibility['message'],
                    'reason' => $eligibility['reason'] ?? null,
                    'redirect_url' => $eligibility['redirect_url'] ?? null,
                    'limits' => $eligibility['limits'] ?? null,
                    'analysis_status' => $eligibility['analysis_status'] ?? null,
                ));
                return;
            }

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
            $rate = isset($_POST['rate']) ? json_decode(stripslashes($_POST['rate']), true) : null;
            $shipment_type = isset($_POST['shipment_type']) ? sanitize_text_field($_POST['shipment_type']) : 'PICKUP';
            if (!in_array($shipment_type, array('PICKUP', 'DROP'), true)) {
                $shipment_type = 'PICKUP';
            }

            // Remember the last configured shipment type (Pickup / Drop Off) so the
            // create-AWB modal defaults to it next time.
            update_option('aw_shipping_last_shipment_type', $shipment_type, false);

            $pickup_time = isset($_POST['pickup_time']) ? sanitize_text_field($_POST['pickup_time']) : '';
            $payment_type = isset($_POST['payment_type']) ? sanitize_text_field($_POST['payment_type']) : 'balance';
            $coupon_code = isset($_POST['coupon_code']) ? sanitize_text_field($_POST['coupon_code']) : '';
            $insurance = !empty($_POST['insurance']);

            $features = apply_filters('aw_shipping_integrator_features', array(
                'cod_toggle' => false,
                'payment_section' => true,
                'cancel_waiting_awb' => false,
            ));

            // Only an integrator that collects COD itself (features.cod_toggle, e.g.
            // Everpro) can book a COD resi. An AgenWebsite resi is always NON-COD,
            // whatever the order's payment gateway.
            $is_cod = !empty($features['cod_toggle']) && !empty($_POST['is_cod']);
            $cod_price = isset($_POST['cod_price']) ? floatval($_POST['cod_price']) : 0;

            // Get rate_code and signed_key from POST (may be passed separately from JS)
            $rate_code = isset($_POST['rate_code']) ? sanitize_text_field($_POST['rate_code']) : '';
            $signed_key = isset($_POST['signed_key']) ? sanitize_text_field($_POST['signed_key']) : '';

            if (!$order_id || !$rate) {
                wp_send_json_error(array('message' => 'Order ID and rate required'));
                return;
            }

            // Merge rate_code and signed_key into rate if not present
            if (!empty($rate_code) && empty($rate['rate_code'])) {
                $rate['rate_code'] = $rate_code;
            }
            if (!empty($signed_key) && empty($rate['signed_key'])) {
                $rate['signed_key'] = $signed_key;
            }

            // Paxel Instant: picking the slot is optional and there is only one
            // (today, from now). Always send its start, so a missing choice, a modal
            // left open for an hour or an older cached script never asks for a later
            // pickup. api-core books Instant at now + 5 min whatever it receives.
            $booked_code = $rate['rate_code'] ?? $rate['service_code'] ?? $rate_code;
            if ($shipment_type === 'PICKUP' && self::is_paxel_instant_rate_code($booked_code)) {
                $instant_times = self::get_instant_pickup_times();
                $pickup_time = $instant_times[0]['dates'][0]['time_slots'][0]['start_at'];
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            // Duplicate guard: never book a second shipment for an order that already
            // has one (double-click, or a Pengiriman Massal batch that includes an order
            // processed in another tab). Same conditions as the preview; an expired
            // Pay Now order was already cleared by the preview, so it passes.
            $existing_tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
            $existing_status = $order->get_meta($this->meta_keys['status'], true);
            if (!empty($existing_tracking)
                || $existing_status === 'WAITING_AWB'
                || (strtoupper((string) $existing_status) === 'PENDING_PAYMENT' && !$this->is_payment_expired($order))) {
                wp_send_json_error(array(
                    'code' => 'already_processed',
                    'message' => __('Shipment untuk pesanan ini sudah dibuat sebelumnya.', 'agenwebsite-shipping'),
                    'airwaybill' => $existing_tracking,
                    'fulfillment_status' => $existing_status,
                ));
                return;
            }

            // Same status gate as the preview (the order may have changed status
            // since the modal opened, or the request did not come from the modal)
            if (!$this->guard_order_status($order)) {
                return;
            }

            // No kecamatan (none in the city field, address_2 is not one, and the
            // postcode does not settle it): never send a guess to the courier. The
            // merchant picks it in the Penerima editor first. Pengiriman Massal
            // skips just this order on this code.
            $receiver = $this->get_receiver_data($order);
            if ($receiver['district'] === '') {
                wp_send_json_error(array(
                    'code' => 'receiver_area_missing',
                    'message' => $this->receiver_area_missing_message(),
                ));
                return;
            }

            // Check if instant shipping is eligible (flag passed from frontend)
            $shipment_data = $this->build_shipment_data($order, $rate, $shipment_type, $pickup_time, $payment_type, $insurance);

            // Add coupon code to shipment data if provided
            if (!empty($coupon_code)) {
                $shipment_data['coupon_code'] = $coupon_code;
            }

            // COD as booked. 'cod' is a legacy key api-core ignores; keep it in step
            // with is_cod so the request log does not read "cod: false" on a COD resi.
            $shipment_data['is_cod'] = $is_cod;
            $shipment_data['cod'] = $is_cod;
            // An integrator's cod_price wins over the posted one: Everpro quotes with
            // the order total, and any other value invalidates the rate's signed_key.
            if ($is_cod && $cod_price > 0 && empty($shipment_data['cod_price'])) {
                $shipment_data['cod_price'] = $cod_price;
            }

            // Save shipment data to order meta for packing slip. The request time lets the
            // AWB callback tell a create-order reply still in flight from one that was lost
            // (AWShipping_AWB_Callback::match_callback_order).
            $order->update_meta_data($this->meta_keys['shipment_data'], json_encode($shipment_data));
            $order->update_meta_data('_aw_fulfillment_requested_at', time());
            $order->save();

            // Create order via API
            $response = $this->api_request('/shipment/create-order', $shipment_data);

            // Handle pending_payment status (Pay Now flow - requires Duitku payment).
            // Skip this block when the integrator has disabled the payment section (e.g. everpro).
            if ($response['status'] === 'pending_payment' && !empty($features['payment_section'])) {
                $order_data = $response['data'];

                // Save meta data for pending payment order
                $order->update_meta_data($this->meta_keys['order_id_api'], $order_data['order_id'] ?? '');
                $order->update_meta_data($this->meta_keys['reference_id'], $order_data['reference_id'] ?? '');
                $order->update_meta_data($this->meta_keys['courier'], $rate['courier'] ?? $rate['courier_name'] ?? '');
                $order->update_meta_data($this->meta_keys['service_code'], $rate['service_code'] ?? $rate['service'] ?? '');
                $order->update_meta_data($this->meta_keys['payment_type'], 'pay_now');
                $order->update_meta_data($this->meta_keys['is_cod'], $is_cod ? 'yes' : 'no');
                $order->update_meta_data($this->meta_keys['shipping_cost'], $rate['price'] ?? $rate['cost'] ?? 0);
                $order->update_meta_data($this->meta_keys['insurance_price'], $order_data['insurance_price'] ?? 0);
                $order->update_meta_data($this->meta_keys['admin_fee'], $order_data['admin_fee'] ?? 0);
                $order->update_meta_data($this->meta_keys['status'], 'PENDING_PAYMENT');
                $order->update_meta_data($this->meta_keys['payment_url'], $order_data['payment_url'] ?? '');
                $order->update_meta_data($this->meta_keys['qr_string'], $order_data['qr_string'] ?? '');
                $order->update_meta_data($this->meta_keys['payment_expires_at'], $order_data['payment_expires_at'] ?? '');
                $order->save();

                // Add order note
                $order->add_order_note(
                    sprintf(
                        __('Shipment order created. Awaiting payment via Duitku. Reference: %s', 'agenwebsite-shipping'),
                        $order_data['reference_id'] ?? '-'
                    )
                );

                // The API accepted the shipment order (payment still pending) - see the
                // success branch below for the same action.
                do_action('aw_shipping_shipment_order_created', $order, $response, $rate);

                wp_send_json_success(array(
                    'message' => __('Silakan selesaikan pembayaran untuk membuat AWB', 'agenwebsite-shipping'),
                    'order_id' => $order_data['order_id'] ?? '',
                    'reference_id' => $order_data['reference_id'] ?? '',
                    'payment_url' => $order_data['payment_url'] ?? '',
                    'qr_string' => $order_data['qr_string'] ?? '',
                    'payment_expires_at' => $order_data['payment_expires_at'] ?? '',
                    'shipping_cost' => $order_data['shipping_cost'] ?? 0,
                    'insurance_price' => $order_data['insurance_price'] ?? 0,
                    'admin_fee' => $order_data['admin_fee'] ?? 0,
                    'total_amount' => $order_data['total_amount'] ?? 0,
                    'status' => 'PENDING_PAYMENT',
                ));
                return;
            }

            if ($response['status'] !== 'success') {
                $error_code = $response['error_code'] ?? null;
                $error_message = $response['message'];

                // Check for insufficient balance error (from message text)
                if (strpos($error_message, 'Saldo tidak cukup') !== false) {
                    $error_code = 'insufficient_balance';
                }

                // Build error response with additional data if available
                $error_response = array(
                    'message' => $error_message,
                    'code' => $error_code,
                );

                // If API returned additional data (like balance info), include it
                if (!empty($response['data'])) {
                    $error_response = array_merge($error_response, $response['data']);
                }

                wp_send_json_error($error_response);
                return;
            }

            $order_data = $response['data'];

            // Save common meta data to order
            $order->update_meta_data($this->meta_keys['order_id_api'], $order_data['order_id'] ?? '');
            $order->update_meta_data($this->meta_keys['reference_id'], $order_data['reference_id'] ?? '');
            $order->update_meta_data($this->meta_keys['courier'], $rate['courier'] ?? $rate['courier_name'] ?? '');
            $order->update_meta_data($this->meta_keys['service_code'], $rate['service_code'] ?? $rate['service'] ?? '');
            $order->update_meta_data($this->meta_keys['payment_type'], $payment_type);
            // COD / NON-COD as booked, read by the packing slip
            $order->update_meta_data($this->meta_keys['is_cod'], $is_cod ? 'yes' : 'no');
            $order->update_meta_data($this->meta_keys['shipping_cost'], $rate['price'] ?? $rate['cost'] ?? 0);
            if (isset($order_data['insurance_price'])) {
                $order->update_meta_data($this->meta_keys['insurance_price'], $order_data['insurance_price']);
            }

            // Save coupon meta if applied
            if (!empty($order_data['coupon_code'])) {
                $order->update_meta_data($this->meta_keys['coupon_code'], $order_data['coupon_code']);
                $order->update_meta_data($this->meta_keys['coupon_discount'], $order_data['coupon_discount'] ?? 0);
            }

            // Check if airwaybill is returned immediately
            if (!empty($order_data['airwaybill'])) {
                // AWB received - set tracking and status to shipped
                $order->update_meta_data($this->meta_keys['tracking_number'], $order_data['airwaybill']);
                $order->update_meta_data($this->meta_keys['status'], 'shipped');

                // Also update customer-facing tracking meta (from class-tracking.php)
                $order->update_meta_data('_woocommerce_agenwebsite_tracking_number', $order_data['airwaybill']);
                $order->update_meta_data('_woocommerce_agenwebsite_tracking_courier', $rate['courier'] ?? $rate['courier_name'] ?? '');
                $order->update_meta_data($this->meta_keys['prev_wc_status'], $order->get_status());

                $order->save();

                // Update WC order status to 'shipped' if status exists and order is processing
                $order_statuses = wc_get_order_statuses();
                if (isset($order_statuses['wc-shipped'])) {
                    $order->update_status('shipped', __('AWB received - order shipped', 'agenwebsite-shipping'));
                }

                $final_status = 'SHIPPED';
                $order_note = sprintf(
                    __('Shipment created with AWB: %s (%s %s)', 'agenwebsite-shipping'),
                    $order_data['airwaybill'],
                    $rate['courier'] ?? $rate['courier_name'] ?? '-',
                    $rate['service'] ?? $rate['service_name'] ?? '-'
                );
                $response_message = 'Order berhasil dibuat dengan AWB: ' . $order_data['airwaybill'];
            } else {
                // AWB not ready - set status to waiting. Remember the current WC
                // status so a cancel / AWB failure can put the order back.
                $order->update_meta_data($this->meta_keys['status'], 'WAITING_AWB');
                $order->update_meta_data($this->meta_keys['prev_wc_status'], $order->get_status());
                $order->save();

                // Update WC order status to 'waiting_awb' if status exists and order is processing
                $order_statuses = wc_get_order_statuses();
                if (isset($order_statuses['wc-waiting_awb'])) {
                    $order->update_status('waiting_awb', __('Shipment created - waiting for AWB', 'agenwebsite-shipping'));
                }

                $final_status = 'WAITING_AWB';
                $order_note = sprintf(
                    __('Shipment order created. Waiting for AWB. Reference: %s (%s %s)', 'agenwebsite-shipping'),
                    $order_data['reference_id'] ?? '-',
                    $rate['courier'] ?? $rate['courier_name'] ?? '-',
                    $rate['service'] ?? $rate['service_name'] ?? '-'
                );
                $response_message = 'Order berhasil dibuat, menunggu AWB';
            }

            // Add order note
            $order->add_order_note($order_note);

            /**
             * Fires once the API has ACCEPTED a shipment order, on both the
             * AWB/waiting-AWB path (here) and the Pay Now pending-payment path
             * above. Never fires on a rejected create. Companion plugins persist
             * request-scoped choices here (e.g. multi-warehouse's shipper override).
             *
             * @param WC_Order $order
             * @param array    $response API response
             * @param array    $rate     Selected rate
             */
            do_action('aw_shipping_shipment_order_created', $order, $response, $rate);

            // Allow integrator plugins to save their own meta (e.g. everpro's _everpro_* keys)
            do_action('aw_shipping_create_shipment_result', $order, $response, $rate);

            wp_send_json_success(array(
                'message' => $response_message,
                'order_id' => $order_data['order_id'] ?? '',
                'reference_id' => $order_data['reference_id'] ?? '',
                'airwaybill' => $order_data['airwaybill'] ?? null,
                'status' => $final_status,
                // What the balance was actually charged (Pengiriman Massal animates it)
                'shipping_cost' => $order_data['shipping_cost'] ?? null,
                'admin_fee' => $order_data['admin_fee'] ?? null,
                'insurance_price' => $order_data['insurance_price'] ?? null,
                'total_deducted' => $order_data['total_deducted'] ?? null,
                'balance_after' => $order_data['balance_after'] ?? null,
            ));
        }

        /**
         * Build shipment data from order
         *
         * @param WC_Order $order
         * @param array $rate
         * @param string $shipment_type
         * @param string $pickup_time
         * @param string $payment_type
         * @param bool   $insurance Whether shipping insurance was requested
         * @return array
         */
        private function build_shipment_data($order, $rate, $shipment_type, $pickup_time, $payment_type, $insurance = false)
        {
            $settings = get_option('aw_shipping_settings', array());
            $origin = isset($settings['origin']) ? $settings['origin'] : array();
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();

            // Parse shipper city (combined format: "City, District, Subdistrict") from AWB settings
            $shipper_city_combined = !empty($shipper_settings['city']) ? $shipper_settings['city'] : '';
            $shipper_city_parts = array_map('trim', explode(',', $shipper_city_combined));

            // Parse shipper location data - prefer AWB settings, fallback to origin
            $shipper_province = !empty($shipper_settings['province']) ? $shipper_settings['province'] : (isset($origin['province_name']) ? $origin['province_name'] : (isset($origin['province']) ? $origin['province'] : ''));
            $shipper_city = isset($shipper_city_parts[0]) && !empty($shipper_city_parts[0]) ? $shipper_city_parts[0] : (isset($origin['city_name']) ? $origin['city_name'] : (isset($origin['city']) ? $origin['city'] : ''));
            $shipper_district = isset($shipper_city_parts[1]) && !empty($shipper_city_parts[1]) ? $shipper_city_parts[1] : (isset($origin['district_name']) ? $origin['district_name'] : (isset($origin['district']) ? $origin['district'] : $shipper_city));
            $shipper_subdistrict = isset($shipper_city_parts[2]) && !empty($shipper_city_parts[2]) ? $shipper_city_parts[2] : (isset($origin['subdistrict_name']) ? $origin['subdistrict_name'] : (isset($origin['subdistrict']) ? $origin['subdistrict'] : $shipper_district));
            $shipper_postcode = !empty($shipper_settings['postcode']) ? strval($shipper_settings['postcode']) : (isset($origin['postal_code']) ? strval($origin['postal_code']) : '');
            $shipper_email = !empty($shipper_settings['email']) ? $shipper_settings['email'] : (isset($origin['email']) ? $origin['email'] : get_option('admin_email'));

            $receiver = $this->get_receiver_data($order);

            // Same weights as the rate request (build_api_items()), so the resi is
            // booked on the weight it was quoted on
            $items = $this->build_api_items($order, true);

            // API expects 'PICKUP' or 'DROP'
            $api_shipment_type = $shipment_type;

            $data = array(
                'integrator' => apply_filters('aw_shipping_integrator', 'agenwebsite'),
                'environment' => apply_filters('aw_shipping_integrator_environment', 'production'),
                'order_id' => (string) $order->get_id(),
                'reference_id' => (string) $order->get_id(),
                'shipper' => array(
                    'name' => !empty($shipper_settings['name']) ? $shipper_settings['name'] : get_bloginfo('name'),
                    'phone' => !empty($shipper_settings['phone']) ? $this->format_phone($shipper_settings['phone']) : (isset($origin['phone']) ? $this->format_phone($origin['phone']) : ''),
                    'address' => !empty($shipper_settings['address']) ? strval($shipper_settings['address']) : (isset($origin['address']) ? strval($origin['address']) : ''),
                    'province' => strval($shipper_province),
                    'city' => strval($shipper_city),
                    'district' => strval($shipper_district),
                    'subdistrict' => strval($shipper_subdistrict),
                    'postcode' => strval($shipper_postcode),
                    'email' => strval($shipper_email),
                ),
                'receiver' => array(
                    'name' => $receiver['name'],
                    'phone' => $receiver['phone'],
                    'address' => trim($receiver['address']),
                    'province' => strval($receiver['province']),
                    'city' => strval($receiver['city']),
                    'district' => strval($receiver['district']),
                    'subdistrict' => strval($receiver['subdistrict']),
                    'postcode' => strval($receiver['postcode']),
                    'email' => strval($receiver['email']),
                ),
                'items' => $items,
                'courier' => $rate['courier'] ?? $rate['courier_code'] ?? $rate['logistic_name'] ?? '',
                'service_code' => $rate['service_code'] ?? $rate['rate_code'] ?? '',
                'signed_key' => $rate['signed_key'] ?? '',
                'shipment_type' => $api_shipment_type,
                'payment_type' => $payment_type,
                'cod' => false,
                'is_use_insurance' => (bool) $insurance,
                'notes' => $order->get_customer_note(),
                'credentials' => apply_filters('aw_shipping_integrator_credentials', new \stdClass()),
            );

            if ($shipment_type === 'PICKUP' && !empty($pickup_time)) {
                $data['pickup_time'] = $pickup_time;
            }

            $coordinates = $this->get_order_coordinates($order);
            if (!empty($coordinates['receiver_latlng'])) {
                $data['receiver']['latlng'] = $coordinates['receiver_latlng'];
            }
            if (!empty($coordinates['shipper_latlng'])) {
                $data['shipper']['latlng'] = $coordinates['shipper_latlng'];
            }

            return apply_filters('aw_shipping_create_shipment_body', $data, $order, $rate);
        }

        /**
         * AJAX: Check payment status for a shipment
         */
        public function ajax_check_payment_status()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? sanitize_text_field($_POST['order_id']) : '';

            if (empty($order_id)) {
                wp_send_json_error(array('message' => 'Order ID is required'));
                return;
            }

            // Build request payload
            $payload = array(
                'order_id' => $order_id
            );

            // Call API to check payment status
            $response = $this->api_request('/payment/shipment/status', $payload);

            if ($response['status'] === 'success') {
                $data = $response['data'];
                $payment_status = $data['payment_status'] ?? 'unknown';
                $wc_order_id = $data['order_id'] ?? null;

                // If payment is completed, update order status to WAITING_AWB
                if ($payment_status === 'completed' && $wc_order_id) {
                    $order = wc_get_order($wc_order_id);
                    if ($order) {
                        // Update status from PENDING_PAYMENT to WAITING_AWB
                        $order->update_meta_data($this->meta_keys['status'], 'WAITING_AWB');

                        // Clear payment URL, QR string and expiry (no longer needed)
                        $order->delete_meta_data($this->meta_keys['payment_url']);
                        $order->delete_meta_data($this->meta_keys['qr_string']);
                        $order->delete_meta_data($this->meta_keys['payment_expires_at']);

                        // Store paid_at timestamp if available
                        if (!empty($data['paid_at'])) {
                            $order->update_meta_data('_aw_fulfillment_paid_at', $data['paid_at']);
                        }

                        $order->save();

                        // Add order note
                        $order->add_order_note(
                            __('Payment completed via Duitku. Waiting for AWB generation.', 'agenwebsite-shipping')
                        );
                    }
                }

                wp_send_json_success(array(
                    'payment_status' => $payment_status,
                    'airwaybill' => $data['airwaybill'] ?? null,
                    'order_id' => $wc_order_id ?? $order_id,
                    'paid_at' => $data['paid_at'] ?? null,
                    'shipping_cost' => $data['shipping_cost'] ?? 0,
                    'admin_fee' => $data['admin_fee'] ?? 0,
                    'total_amount' => $data['total_amount'] ?? 0,
                ));
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? 'Failed to check payment status',
                ));
            }
        }

        /**
         * AJAX: Check AWB status for a WAITING_AWB shipment
         *
         * Queries the API for the current shipment status. If an airwaybill is now
         * available, applies it using the exact same logic as the webhook callback
         * (via aw_shipping_awb_callback()->apply_awb_to_order). Otherwise reports
         * whether the shipment is still waiting or failed.
         */
        public function ajax_check_awb_status()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? sanitize_text_field($_POST['order_id']) : '';

            if (empty($order_id)) {
                wp_send_json_error(array('message' => 'Order ID is required'));
                return;
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            // Resolve the API order_id. For the agenwebsite integrator the backend stores
            // and matches order_id as {LICENSE_PREFIX}-{wc_order_id}, e.g. "F8PPTBG5-507"
            // (NOT the bare "507"). Use the saved meta, falling back to rebuilding it the
            // exact same way the backend does (license first segment, uppercased, + "-" + id).
            $api_order_id = $order->get_meta($this->meta_keys['order_id_api'], true);
            if (empty($api_order_id)) {
                $prefix = strtoupper(explode('-', (string) aw_shipping_license())[0]);
                $api_order_id = $prefix . '-' . $order->get_id();
            }

            if (empty($api_order_id)) {
                wp_send_json_error(array(
                    'message' => __('Data pengiriman tidak ditemukan untuk pesanan ini.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $payload = array('order_id' => $api_order_id);

            // Call API to fetch shipment detail
            $response = $this->api_request('/shipment/detail', $payload);

            if ($response['status'] !== 'success') {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? __('Gagal memeriksa status resi.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $data        = $response['data'];
            $ship_status = $data['status'] ?? 'unknown';
            $airwaybill  = $data['airwaybill'] ?? null;

            // AWB ready - reuse the SAME logic as the webhook callback
            if (($ship_status === 'success' || !empty($airwaybill)) && !empty($airwaybill)) {
                aw_shipping_awb_callback()->apply_awb_to_order($order, $airwaybill, $api_order_id);

                wp_send_json_success(array(
                    'state'      => 'shipped',
                    'airwaybill' => $airwaybill,
                    /* translators: %s: AWB number */
                    'message'    => sprintf(__('Resi berhasil diperoleh: %s', 'agenwebsite-shipping'), $airwaybill),
                ));
                return;
            }

            // Failed - only inform the admin, leave the order untouched
            if ($ship_status === 'failed') {
                wp_send_json_success(array(
                    'state'   => 'failed',
                    'message' => !empty($data['error_message'])
                        ? $data['error_message']
                        : __('Pembuatan resi gagal.', 'agenwebsite-shipping'),
                ));
                return;
            }

            // Still waiting for the courier to issue the AWB
            wp_send_json_success(array(
                'state'   => 'waiting',
                'message' => __('Resi belum tersedia, masih diproses oleh kurir.', 'agenwebsite-shipping'),
            ));
        }

        /**
         * Format phone number
         *
         * @param string $phone
         * @return string
         */
        private function format_phone($phone)
        {
            // Remove non-numeric characters
            $phone = preg_replace('/[^0-9]/', '', $phone);

            // Convert to Indonesian format
            if (substr($phone, 0, 2) === '62') {
                return $phone;
            } elseif (substr($phone, 0, 1) === '0') {
                return '62' . substr($phone, 1);
            } elseif (substr($phone, 0, 1) === '8') {
                return '62' . $phone;
            }

            return $phone;
        }

        /**
         * Check if payment has expired for an order
         *
         * @param WC_Order $order
         * @return bool
         */
        private function is_payment_expired($order)
        {
            $status = $order->get_meta($this->meta_keys['status'], true);

            // Only check for PENDING_PAYMENT status
            if (strtoupper($status) !== 'PENDING_PAYMENT') {
                return false;
            }

            $payment_expires_at = $order->get_meta($this->meta_keys['payment_expires_at'], true);

            if (empty($payment_expires_at)) {
                return false;
            }

            // Check if expired
            return strtotime($payment_expires_at) < time();
        }

        /**
         * Clear expired fulfillment meta from order
         * This allows user to create a new AWB after payment expiration
         *
         * @param WC_Order $order
         */
        private function clear_expired_fulfillment_meta($order)
        {
            // List of meta keys to clear
            $keys_to_clear = array(
                'tracking_number',
                'courier',
                'service_code',
                'reference_id',
                'signed_key',
                'label_url',
                'payment_type',
                'shipping_cost',
                'admin_fee',
                'insurance_price',
                'order_id_api',
                'status',
                'payment_url',
                'qr_string',
                'payment_expires_at',
                'shipment_data',
                'coupon_code',
                'coupon_discount',
                'is_cod',
            );

            foreach ($keys_to_clear as $key) {
                if (isset($this->meta_keys[$key])) {
                    $order->delete_meta_data($this->meta_keys[$key]);
                }
            }

            $order->save();

            // Add order note about expired payment
            $order->add_order_note(
                __('Previous fulfillment shipment expired (payment not completed). Cleared meta for new AWB creation.', 'agenwebsite-shipping')
            );
        }

        /**
         * AJAX: Permanently dismiss the "Pembayaran Kedaluwarsa" state.
         *
         * Clears the dead shipment meta so the badge does not reappear on reload and
         * the Shipment column falls back to the plain create-shipment state. Only
         * ever touches a shipment that is genuinely expired - a live pending payment
         * or a shipment that already has an AWB is rejected.
         */
        public function ajax_dismiss_expired()
        {
            if (!$this->verify_request()) return;

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
            $order = $order_id ? wc_get_order($order_id) : false;

            if (!$order) {
                wp_send_json_error(array('message' => __('Pesanan tidak ditemukan', 'agenwebsite-shipping')));
                return;
            }

            // Never discard a shipment that already produced a resi
            $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);
            if (!empty($tracking_number)) {
                wp_send_json_error(array('message' => __('Pesanan ini sudah memiliki resi', 'agenwebsite-shipping')));
                return;
            }

            $status = strtoupper((string) $order->get_meta($this->meta_keys['status'], true));
            $is_expired = ($status === 'EXPIRED') || $this->is_payment_expired($order);

            if (!$is_expired) {
                wp_send_json_error(array('message' => __('Pembayaran belum kedaluwarsa', 'agenwebsite-shipping')));
                return;
            }

            $this->clear_expired_fulfillment_meta($order);

            wp_send_json_success(array(
                'order_id' => $order_id,
                // The rebuilt column only gets a Generate Resi button on an eligible status
                'can_generate' => aw_shipping_can_generate_resi($order),
            ));
        }

        /**
         * AJAX: Cancel a fulfillment shipment, either still waiting for its AWB
         * ("Menunggu Resi") or with a resi generated but not yet picked up
         * (aw_shipping_can_cancel_shipment()).
         *
         * Only for integrators that opt into `cancel_waiting_awb` (Everpro): api-core's
         * /shipment/cancel has no AgenWebsite branch and would not refund the balance.
         * On success the shipment meta (resi included) is cleared and the order goes
         * back to the status it had before Generate Resi, so a new resi can be made.
         */
        public function ajax_cancel_shipment()
        {
            if (!$this->verify_request()) return;

            $features = apply_filters('aw_shipping_integrator_features', array(
                'cod_toggle' => false,
                'payment_section' => true,
                'cancel_waiting_awb' => false,
            ));

            if (empty($features['cancel_waiting_awb'])) {
                wp_send_json_error(array(
                    'code' => 'not_supported',
                    'message' => __('Pembatalan pengiriman tidak didukung untuk integrasi ini.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
            $order = $order_id ? wc_get_order($order_id) : false;

            if (!$order) {
                wp_send_json_error(array('message' => __('Pesanan tidak ditemukan', 'agenwebsite-shipping')));
                return;
            }

            // "Menunggu Resi", or a generated resi the courier has not picked up yet
            $tracking_number = (string) $order->get_meta($this->meta_keys['tracking_number'], true);
            if (!aw_shipping_can_cancel_shipment($order)) {
                $track_status = (string) $order->get_meta('_aw_fulfillment_tracking_status', true);
                wp_send_json_error(array(
                    'code' => 'not_cancellable',
                    'message' => $tracking_number !== ''
                        ? sprintf(
                            /* translators: 1: tracking number, 2: courier tracking status */
                            __('Resi %1$s tidak bisa dibatalkan dari sini (status kurir: %2$s). Hubungi support jika paket perlu dibatalkan.', 'agenwebsite-shipping'),
                            $tracking_number,
                            $track_status !== '' ? $track_status : '-'
                        )
                        : __('Pesanan ini tidak memiliki pengiriman yang bisa dibatalkan.', 'agenwebsite-shipping'),
                ));
                return;
            }

            // api-core looks the shipment up by order_id. The reference_id we hold is
            // not usable for Everpro: api-core replaces it with Everpro's client_order_no.
            $api_order_id = (string) $order->get_meta($this->meta_keys['order_id_api'], true);
            if ($api_order_id === '') {
                wp_send_json_error(array(
                    'message' => __('Data pengiriman tidak ditemukan untuk pesanan ini.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : '';
            if ($reason === '') {
                $reason = __('Dibatalkan oleh merchant', 'agenwebsite-shipping');
            }
            $reason = mb_substr($reason, 0, 200);

            $user = wp_get_current_user();
            $response = $this->api_request('/shipment/cancel', array(
                'order_id' => $api_order_id,
                'cancellation_reason' => $reason,
                'cancelled_by' => $user && $user->exists() ? $user->display_name : 'Merchant',
            ));

            if ($response['status'] !== 'success') {
                wp_send_json_error(array(
                    'code' => $response['error_code'] ?? 'cancel_failed',
                    'message' => $response['message'] ?? __('Gagal membatalkan pengiriman.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $reference_id = (string) $order->get_meta($this->meta_keys['reference_id'], true);
            $previous_status = (string) $order->get_meta($this->meta_keys['prev_wc_status'], true);

            aw_shipping_clear_shipment_meta($order);

            if ($tracking_number !== '') {
                $order->add_order_note(sprintf(
                    /* translators: 1: tracking number, 2: shipment reference, 3: cancellation reason */
                    __('Resi %1$s dibatalkan (Ref: %2$s). Alasan: %3$s', 'agenwebsite-shipping'),
                    $tracking_number,
                    $reference_id !== '' ? $reference_id : $api_order_id,
                    $reason
                ));
            } else {
                $order->add_order_note(sprintf(
                    /* translators: 1: shipment reference, 2: cancellation reason */
                    __('Pengiriman dibatalkan sebelum resi terbit (Ref: %1$s). Alasan: %2$s', 'agenwebsite-shipping'),
                    $reference_id !== '' ? $reference_id : $api_order_id,
                    $reason
                ));
            }

            // Generate Resi moved the order to "Menunggu Resi", then "Dikirim" once the
            // AWB arrived: undo either (plus a custom AWB success status, if set)
            $restore_from = array_unique(array_filter(array(
                'waiting_awb',
                'shipped',
                str_replace('wc-', '', (string) (aw_shipping_options()['callback_awb_success_status'] ?? '')),
            )));
            aw_shipping_restore_pre_shipment_status(
                $order,
                $previous_status,
                __('Status pesanan dikembalikan setelah pengiriman dibatalkan', 'agenwebsite-shipping'),
                $restore_from
            );

            /**
             * A shipment ("Menunggu Resi" or a resi not yet picked up) was cancelled
             * and its meta cleared.
             *
             * @param WC_Order $order
             * @param array    $response api-core /shipment/cancel response
             */
            do_action('aw_shipping_shipment_cancelled', $order, $response);

            wp_send_json_success(array(
                'order_id' => $order_id,
                'message' => __('Pengiriman berhasil dibatalkan.', 'agenwebsite-shipping'),
                'airwaybill' => $tracking_number,
                'wc_status' => $order->get_status(),
                'can_generate' => aw_shipping_can_generate_resi($order),
            ));
        }

        /**
         * AJAX: Validate a coupon code
         */
        public function ajax_validate_coupon()
        {
            if (!$this->verify_request()) return;

            $coupon_code = isset($_POST['coupon_code']) ? sanitize_text_field($_POST['coupon_code']) : '';
            $shipping_cost = isset($_POST['shipping_cost']) ? intval($_POST['shipping_cost']) : 0;

            if (empty($coupon_code)) {
                wp_send_json_error(array('message' => __('Kode kupon diperlukan', 'agenwebsite-shipping'), 'error_code' => 'missing_code'));
                return;
            }

            $response = $this->api_request('/coupon/validate', array(
                'coupon_code' => $coupon_code,
                'shipping_cost' => $shipping_cost,
            ));

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array(
                    'message' => $response['message'] ?? __('Kupon tidak valid', 'agenwebsite-shipping'),
                    'error_code' => $response['error_code'] ?? 'invalid_coupon',
                ));
            }
        }

        /**
         * AJAX: Get eligible coupons for current license
         */
        public function ajax_get_eligible_coupons()
        {
            if (!$this->verify_request()) return;

            $response = $this->api_request('/coupon/eligible', array());

            if ($response['status'] === 'success') {
                wp_send_json_success($response['data']);
            } else {
                wp_send_json_error(array('message' => $response['message'] ?? __('Gagal memuat kupon', 'agenwebsite-shipping')));
            }
        }

        /**
         * Mark order as completed (admin manual action from tracking meta box)
         */
        public function ajax_mark_order_completed()
        {
            check_ajax_referer('aw_shipping_nonce', 'nonce');

            if (!current_user_can('edit_shop_orders')) {
                wp_send_json_error(__('Permission denied', 'agenwebsite-shipping'));
            }

            $order_id = absint($_POST['order_id']);
            $order = wc_get_order($order_id);

            if (!$order) {
                wp_send_json_error(__('Order not found', 'agenwebsite-shipping'));
            }

            $order->update_meta_data('_aw_fulfillment_status', 'completed');
            $order->update_meta_data('_aw_fulfillment_tracking_status', 'COMPLETED');
            $order->save();

            $order->update_status(
                'completed',
                __('Marked as completed by admin via AgenWebsite Shipping', 'agenwebsite-shipping')
            );

            wp_send_json_success(array(
                'message' => __('Order marked as completed', 'agenwebsite-shipping'),
                'order_id' => $order_id,
            ));
        }
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Ajax();
