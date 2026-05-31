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
            'admin_fee' => '_aw_fulfillment_admin_fee',
            'order_id_api' => '_aw_fulfillment_order_id',
            'status' => '_aw_fulfillment_status',
            'payment_url' => '_aw_fulfillment_payment_url',
            'payment_expires_at' => '_aw_fulfillment_payment_expires_at',
            'shipment_data' => '_aw_fulfillment_shipment_data',
            'coupon_code' => '_aw_fulfillment_coupon_code',
            'coupon_discount' => '_aw_fulfillment_coupon_discount',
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
            add_action('wp_ajax_aw_fulfillment_request_pickup', array($this, 'ajax_request_pickup'));
            add_action('wp_ajax_aw_fulfillment_get_bulk_orders', array($this, 'ajax_get_bulk_orders'));
            add_action('wp_ajax_aw_fulfillment_check_payment_status', array($this, 'ajax_check_payment_status'));
            add_action('wp_ajax_aw_shipping_mark_order_completed', array($this, 'ajax_mark_order_completed'));
            add_action('wp_ajax_aw_fulfillment_validate_coupon', array($this, 'ajax_validate_coupon'));
            add_action('wp_ajax_aw_fulfillment_get_eligible_coupons', array($this, 'ajax_get_eligible_coupons'));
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

            if (!current_user_can('manage_woocommerce')) {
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

            $body['license'] = $license_data['code'];
            $body['product'] = $this->product;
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
                        'message' => $body['message'] ?? 'Unknown error',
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
                'message' => $body['message'] ?? 'Gagal terhubung dengan server',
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

            // Get store settings
            $settings = get_option('aw_shipping_settings', array());
            $origin = isset($settings['origin']) ? $settings['origin'] : array();
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();

            // Build receiver info from order - use shipping fields with billing fallbacks
            $receiver_name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
            if (empty($receiver_name)) {
                $receiver_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            }

            // Get receiver address - use shipping with billing fallback
            $receiver_address = $order->get_shipping_address_1();
            if (empty($receiver_address)) {
                $receiver_address = $order->get_billing_address_1();
            }

            // Get receiver city (raw) - use shipping with billing fallback
            $receiver_city_raw = $order->get_shipping_city();
            if (empty($receiver_city_raw)) {
                $receiver_city_raw = $order->get_billing_city();
            }

            // Get receiver state/province - use shipping with billing fallback
            $receiver_state = $order->get_shipping_state();
            if (empty($receiver_state)) {
                $receiver_state = $order->get_billing_state();
            }

            // Get receiver postcode - use shipping with billing fallback
            $receiver_postcode = $order->get_shipping_postcode();
            if (empty($receiver_postcode)) {
                $receiver_postcode = $order->get_billing_postcode();
            }

            // Parse city field - Indonesian format may contain "City, District, Subdistrict"
            $receiver_city = $receiver_city_raw;
            $district = '';
            $subdistrict = '';

            if (!empty($receiver_city_raw) && strpos($receiver_city_raw, ',') !== false) {
                // City is in combined format: "City, District, Subdistrict"
                $city_parts = array_map('trim', explode(',', $receiver_city_raw));
                $receiver_city = isset($city_parts[0]) ? $city_parts[0] : $receiver_city_raw;
                $district = isset($city_parts[1]) ? $city_parts[1] : '';
                $subdistrict = isset($city_parts[2]) ? $city_parts[2] : $district;
            } else {
                // Fallback: Try to get district/subdistrict from address_2
                $address_2 = $order->get_shipping_address_2();
                if (empty($address_2)) {
                    $address_2 = $order->get_billing_address_2();
                }

                if (!empty($address_2)) {
                    if (strpos($address_2, ',') !== false) {
                        $address_2_parts = array_map('trim', explode(',', $address_2));
                        $district = isset($address_2_parts[0]) ? $address_2_parts[0] : '';
                        $subdistrict = isset($address_2_parts[1]) ? $address_2_parts[1] : $district;
                    } else {
                        $district = trim($address_2);
                        $subdistrict = $district;
                    }
                }
            }

            $receiver = array(
                'name' => $receiver_name,
                'address' => $receiver_address,
                'province' => $this->get_province_name($receiver_state),
                'city' => $receiver_city,
                'district' => $district,
                'subdistrict' => $subdistrict,
                'postcode' => $receiver_postcode,
                'phone' => $this->format_phone($order->get_billing_phone()),
                'email' => $order->get_billing_email()
            );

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

            // Build items array with details
            $items = array();
            $items_count = 0;
            $total_weight = 0;
            $total_value = 0;

            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                $qty = $item->get_quantity();
                $items_count += $qty;
                $total_value += $item->get_total();

                if ($product) {
                    $weight = $this->to_kg($product->get_weight()) ?: 1;
                    $total_weight += $weight * $qty;

                    $items[] = array(
                        'sku' => $product->get_sku() ?: 'ITEM-' . $product->get_id(),
                        'name' => $product->get_name(),
                        'price' => wc_price($qty > 0 ? $item->get_total() / $qty : 0),
                        'price_raw' => $qty > 0 ? $item->get_total() / $qty : 0,
                        'quantity' => (int) $qty,
                        'weight' => round($weight, 2),
                        'length' => (float) ($product->get_length() ?: 10),
                        'width' => (float) ($product->get_width() ?: 10),
                        'height' => (float) ($product->get_height() ?: 5)
                    );
                } else {
                    $total_weight += 1 * $qty;
                    $items[] = array(
                        'sku' => 'ITEM-' . $item->get_id(),
                        'name' => $item->get_name(),
                        'price' => wc_price($item->get_total() / $qty),
                        'price_raw' => $item->get_total() / $qty,
                        'quantity' => (int) $qty,
                        'weight' => 1,
                        'length' => 10,
                        'width' => 10,
                        'height' => 5
                    );
                }
            }

            // Ensure minimum weight
            if ($total_weight < 1) {
                $total_weight = 1;
            }

            // Get customer selected shipping method from checkout
            $customer_shipping = array();
            $shipping_items = $order->get_items('shipping');
            if (!empty($shipping_items)) {
                foreach ($shipping_items as $shipping_item) {
                    // Extract courier/service from meta data
                    $courier_info = '';
                    $service_info = '';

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
                        }
                    }

                    $customer_shipping = array(
                        'method_id' => $shipping_item->get_method_id(),
                        'method_title' => $shipping_item->get_method_title(),
                        'total' => html_entity_decode(strip_tags(wc_price($shipping_item->get_total()))),
                        'total_raw' => $shipping_item->get_total(),
                        'instance_id' => $shipping_item->get_instance_id(),
                        'courier' => $courier_info,
                        'service' => $service_info,
                    );
                    break; // Usually only one shipping method per order
                }
            }

            // Check coordinate availability for instant shipping
            $coordinates = $this->get_order_coordinates($order);

            // Return order preview data
            wp_send_json_success(array(
                'order_id' => $order_id,
                'order_number' => $order->get_order_number(),
                'order_total' => wc_price($order->get_total()),
                'order_total_raw' => $order->get_total(),
                'shipper' => $shipper,
                'receiver' => $receiver,
                'items' => $items,
                'items_count' => $items_count,
                'total_weight' => round($total_weight, 2),
                'total_value' => $total_value,
                'customer_shipping' => $customer_shipping,
                'has_coordinates' => !empty($coordinates['receiver_latlng']),
            ));
        }

        /**
         * Convert weight to kg
         *
         * @param mixed $weight
         * @return float
         */
        private function to_kg($weight)
        {
            if (empty($weight)) {
                return 0;
            }

            $weight = floatval($weight);
            $unit = get_option('woocommerce_weight_unit', 'kg');

            switch ($unit) {
                case 'g':
                    return $weight / 1000;
                case 'lbs':
                    return $weight * 0.453592;
                case 'oz':
                    return $weight * 0.0283495;
                case 'kg':
                default:
                    return $weight;
            }
        }

        /**
         * Get province name from state code
         *
         * @param string $state_code
         * @return string
         */
        private function get_province_name($state_code)
        {
            $provinces = array(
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

            return isset($provinces[$state_code]) ? $provinces[$state_code] : $state_code;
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

            $shipment_type = isset($_POST['shipment_type']) ? sanitize_text_field($_POST['shipment_type']) : 'PICKUP';
            if (!in_array($shipment_type, array('PICKUP', 'DROP'), true)) {
                $shipment_type = 'PICKUP';
            }

            $rate_data = $this->build_rate_request_data($order, $shipment_type);

            // Call API for rates
            $response = $this->api_request('/shipment/rates', $rate_data);

            if ($response['status'] === 'success') {
                wp_send_json_success(array(
                    'rates' => $response['data'] ?? array(),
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
         * @return array
         */
        private function build_rate_request_data($order, $shipment_type = 'PICKUP')
        {
            $settings = get_option('aw_shipping_settings', array());
            $origin = isset($settings['origin']) ? $settings['origin'] : array();
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();

            // Build receiver info from order - use shipping fields with billing fallbacks
            $receiver_name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
            if (empty($receiver_name)) {
                $receiver_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            }

            // Get receiver address - use shipping with billing fallback
            $receiver_address = $order->get_shipping_address_1();
            if (empty($receiver_address)) {
                $receiver_address = $order->get_billing_address_1();
            }

            // Get receiver city (raw) - use shipping with billing fallback
            $receiver_city_raw = $order->get_shipping_city();
            if (empty($receiver_city_raw)) {
                $receiver_city_raw = $order->get_billing_city();
            }

            // Get receiver state/province - use shipping with billing fallback
            $receiver_state = $order->get_shipping_state();
            if (empty($receiver_state)) {
                $receiver_state = $order->get_billing_state();
            }

            // Get receiver postcode - use shipping with billing fallback
            $receiver_postcode = $order->get_shipping_postcode();
            if (empty($receiver_postcode)) {
                $receiver_postcode = $order->get_billing_postcode();
            }

            // Parse city field - Indonesian format may contain "City, District, Subdistrict"
            $receiver_city = $receiver_city_raw;
            $district = '';
            $subdistrict = '';

            if (!empty($receiver_city_raw) && strpos($receiver_city_raw, ',') !== false) {
                // City is in combined format: "City, District, Subdistrict"
                $city_parts = array_map('trim', explode(',', $receiver_city_raw));
                $receiver_city = isset($city_parts[0]) ? $city_parts[0] : $receiver_city_raw;
                $district = isset($city_parts[1]) ? $city_parts[1] : '';
                $subdistrict = isset($city_parts[2]) ? $city_parts[2] : $district;
            } else {
                // Fallback: Try to get district/subdistrict from address_2
                $address_2 = $order->get_shipping_address_2();
                if (empty($address_2)) {
                    $address_2 = $order->get_billing_address_2();
                }

                if (!empty($address_2)) {
                    if (strpos($address_2, ',') !== false) {
                        $address_2_parts = array_map('trim', explode(',', $address_2));
                        $district = isset($address_2_parts[0]) ? $address_2_parts[0] : '';
                        $subdistrict = isset($address_2_parts[1]) ? $address_2_parts[1] : $district;
                    } else {
                        $district = trim($address_2);
                        $subdistrict = $district;
                    }
                }
            }

            // Parse shipper city (combined format: "City, District, Subdistrict")
            $shipper_city_combined = !empty($shipper_settings['city']) ? $shipper_settings['city'] : '';
            $shipper_city_parts = array_map('trim', explode(',', $shipper_city_combined));
            $shipper_city = isset($shipper_city_parts[0]) && !empty($shipper_city_parts[0]) ? $shipper_city_parts[0] : (isset($origin['city_name']) ? $origin['city_name'] : '');
            $shipper_district = isset($shipper_city_parts[1]) && !empty($shipper_city_parts[1]) ? $shipper_city_parts[1] : $shipper_city;
            $shipper_subdistrict = isset($shipper_city_parts[2]) && !empty($shipper_city_parts[2]) ? $shipper_city_parts[2] : (isset($origin['subdistrict_name']) ? $origin['subdistrict_name'] : $shipper_district);

            // Build items array with details
            $items = array();
            $total_weight = 0;
            $total_value = 0;

            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                $qty = $item->get_quantity();
                $total_value += $item->get_total();

                if ($product) {
                    $weight = $this->to_kg($product->get_weight()) ?: 1;
                    $total_weight += $weight * $qty;

                    $items[] = array(
                        'sku' => (string) ($product->get_sku() ?: 'ITEM-' . $product->get_id()),
                        'name' => (string) $product->get_name(),
                        'price' => (float) ($qty > 0 ? $item->get_total() / $qty : 0),
                        'quantity' => (int) $qty,
                        'weight' => (float) round($weight, 2),
                        'length' => (float) ($product->get_length() ?: 10),
                        'width' => (float) ($product->get_width() ?: 10),
                        'height' => (float) ($product->get_height() ?: 5),
                    );
                } else {
                    $total_weight += 1 * $qty;
                    $items[] = array(
                        'sku' => (string) ('ITEM-' . $item->get_id()),
                        'name' => (string) $item->get_name(),
                        'price' => (float) ($item->get_total() / $qty),
                        'quantity' => (int) $qty,
                        'weight' => (float) 1,
                        'length' => (float) 10,
                        'width' => (float) 10,
                        'height' => (float) 5,
                    );
                }
            }

            // Ensure minimum weight
            if ($total_weight < 1) {
                $total_weight = 1;
            }

            // Receiver email - use billing email or generate placeholder
            $receiver_email = $order->get_billing_email();
            if (empty($receiver_email)) {
                $receiver_email = 'customer-' . $order->get_id() . '@placeholder.local';
            }

            // Shipper email
            $shipper_email = !empty($shipper_settings['email']) ? $shipper_settings['email'] : get_option('admin_email');

            $data = array(
                'integrator' => 'agenwebsite',
                'environment' => 'production',
                'order_id' => (string) $order->get_id(),
                'receiver' => array(
                    'name' => (string) $receiver_name,
                    'address' => (string) $receiver_address,
                    'province' => (string) $this->get_province_name($receiver_state),
                    'city' => (string) $receiver_city,
                    'district' => (string) $district,
                    'subdistrict' => (string) $subdistrict,
                    'postcode' => (string) $receiver_postcode,
                    'phone' => (string) $this->format_phone($order->get_billing_phone()),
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
                'credentials' => new \stdClass(), // Empty object as required by API
            );

            $coordinates = $this->get_order_coordinates($order);
            if (!empty($coordinates['receiver_latlng'])) {
                $data['receiver']['latlng'] = $coordinates['receiver_latlng'];
            }
            if (!empty($coordinates['shipper_latlng'])) {
                $data['shipper']['latlng'] = $coordinates['shipper_latlng'];
            }

            return $data;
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
            $pickup_time = isset($_POST['pickup_time']) ? sanitize_text_field($_POST['pickup_time']) : '';
            $payment_type = isset($_POST['payment_type']) ? sanitize_text_field($_POST['payment_type']) : 'balance';
            $coupon_code = isset($_POST['coupon_code']) ? sanitize_text_field($_POST['coupon_code']) : '';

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

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_send_json_error(array('message' => 'Order not found'));
                return;
            }

            // Check if instant shipping is eligible (flag passed from frontend)
            $shipment_data = $this->build_shipment_data($order, $rate, $shipment_type, $pickup_time, $payment_type);

            // Add coupon code to shipment data if provided
            if (!empty($coupon_code)) {
                $shipment_data['coupon_code'] = $coupon_code;
            }

            // Save shipment data to order meta for packing slip
            $order->update_meta_data($this->meta_keys['shipment_data'], json_encode($shipment_data));
            $order->save();

            // Create order via API
            $response = $this->api_request('/shipment/create-order', $shipment_data);

            // Handle pending_payment status (Pay Now flow - requires Duitku payment)
            if ($response['status'] === 'pending_payment') {
                $order_data = $response['data'];

                // Save meta data for pending payment order
                $order->update_meta_data($this->meta_keys['order_id_api'], $order_data['order_id'] ?? '');
                $order->update_meta_data($this->meta_keys['reference_id'], $order_data['reference_id'] ?? '');
                $order->update_meta_data($this->meta_keys['courier'], $rate['courier'] ?? $rate['courier_name'] ?? '');
                $order->update_meta_data($this->meta_keys['service_code'], $rate['service_code'] ?? $rate['service'] ?? '');
                $order->update_meta_data($this->meta_keys['payment_type'], 'pay_now');
                $order->update_meta_data($this->meta_keys['shipping_cost'], $rate['price'] ?? $rate['cost'] ?? 0);
                $order->update_meta_data($this->meta_keys['status'], 'PENDING_PAYMENT');
                $order->update_meta_data($this->meta_keys['payment_url'], $order_data['payment_url'] ?? '');
                $order->update_meta_data($this->meta_keys['payment_expires_at'], $order_data['payment_expires_at'] ?? '');
                $order->save();

                // Add order note
                $order->add_order_note(
                    sprintf(
                        __('Shipment order created. Awaiting payment via Duitku. Reference: %s', 'agenwebsite-shipping'),
                        $order_data['reference_id'] ?? '-'
                    )
                );

                wp_send_json_success(array(
                    'message' => __('Silakan selesaikan pembayaran untuk membuat AWB', 'agenwebsite-shipping'),
                    'order_id' => $order_data['order_id'] ?? '',
                    'reference_id' => $order_data['reference_id'] ?? '',
                    'payment_url' => $order_data['payment_url'] ?? '',
                    'payment_expires_at' => $order_data['payment_expires_at'] ?? '',
                    'shipping_cost' => $order_data['shipping_cost'] ?? 0,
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
            $order->update_meta_data($this->meta_keys['shipping_cost'], $rate['price'] ?? $rate['cost'] ?? 0);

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
                // AWB not ready - set status to waiting
                $order->update_meta_data($this->meta_keys['status'], 'WAITING_AWB');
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

            wp_send_json_success(array(
                'message' => $response_message,
                'order_id' => $order_data['order_id'] ?? '',
                'reference_id' => $order_data['reference_id'] ?? '',
                'airwaybill' => $order_data['airwaybill'] ?? null,
                'status' => $final_status,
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
         * @return array
         */
        private function build_shipment_data($order, $rate, $shipment_type, $pickup_time, $payment_type)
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

            // Get receiver information from order - use shipping fields with billing fallbacks
            $receiver_name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
            if (empty($receiver_name)) {
                $receiver_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            }

            // Get receiver address - use shipping with billing fallback
            $receiver_address = $order->get_shipping_address_1();
            if (empty($receiver_address)) {
                $receiver_address = $order->get_billing_address_1();
            }

            // Get receiver city (raw) - use shipping with billing fallback
            $receiver_city_raw = $order->get_shipping_city();
            if (empty($receiver_city_raw)) {
                $receiver_city_raw = $order->get_billing_city();
            }

            // Get receiver state/province - use shipping with billing fallback
            $receiver_state = $order->get_shipping_state();
            if (empty($receiver_state)) {
                $receiver_state = $order->get_billing_state();
            }

            // Get receiver postcode - use shipping with billing fallback
            $receiver_postcode = $order->get_shipping_postcode();
            if (empty($receiver_postcode)) {
                $receiver_postcode = $order->get_billing_postcode();
            }

            // Parse city field - Indonesian format may contain "City, District, Subdistrict"
            $receiver_city = $receiver_city_raw;
            $receiver_district = '';
            $receiver_subdistrict = '';

            if (!empty($receiver_city_raw) && strpos($receiver_city_raw, ',') !== false) {
                // City is in combined format: "City, District, Subdistrict"
                $city_parts = array_map('trim', explode(',', $receiver_city_raw));
                $receiver_city = isset($city_parts[0]) ? $city_parts[0] : $receiver_city_raw;
                $receiver_district = isset($city_parts[1]) ? $city_parts[1] : '';
                $receiver_subdistrict = isset($city_parts[2]) ? $city_parts[2] : $receiver_district;
            } else {
                // Fallback: Try to get district/subdistrict from address_2
                $address_2 = $order->get_shipping_address_2();
                if (empty($address_2)) {
                    $address_2 = $order->get_billing_address_2();
                }

                if (!empty($address_2)) {
                    if (strpos($address_2, ',') !== false) {
                        $address_2_parts = array_map('trim', explode(',', $address_2));
                        $receiver_district = isset($address_2_parts[0]) ? $address_2_parts[0] : '';
                        $receiver_subdistrict = isset($address_2_parts[1]) ? $address_2_parts[1] : $receiver_district;
                    } else {
                        $receiver_district = trim($address_2);
                        $receiver_subdistrict = $receiver_district;
                    }
                }
            }

            // Get province name from state code
            $receiver_province = $this->get_province_name($receiver_state);

            // Calculate items with required fields
            $items = array();
            $total_weight = 0;
            $total_value = 0;

            foreach ($order->get_items() as $item) {
                $qty = $item->get_quantity();
                $total_value += $item->get_total();

                $product = $item->get_product();
                $weight = ($product && $product->get_weight()) ? $this->to_kg($product->get_weight()) : 1;
                $total_weight += $weight * $qty;

                // Get product dimensions with fallbacks
                $length = ($product && $product->get_length()) ? floatval($product->get_length()) : 10;
                $width = ($product && $product->get_width()) ? floatval($product->get_width()) : 10;
                $height = ($product && $product->get_height()) ? floatval($product->get_height()) : 5;

                // Get SKU with fallback
                $sku = ($product && $product->get_sku()) ? $product->get_sku() : 'ITEM-' . ($product ? $product->get_id() : $item->get_id());

                $items[] = array(
                    'sku' => strval($sku),
                    'name' => $item->get_name(),
                    'quantity' => intval($qty),
                    'weight' => round($weight, 2),
                    'price' => intval($item->get_total() / $qty),
                    'length' => floatval($length),
                    'width' => floatval($width),
                    'height' => floatval($height),
                );
            }

            if ($total_weight < 1) {
                $total_weight = 1;
            }

            // API expects 'PICKUP' or 'DROP'
            $api_shipment_type = $shipment_type;

            $data = array(
                'integrator' => 'agenwebsite',
                'environment' => 'production',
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
                    'name' => $receiver_name,
                    'phone' => $this->format_phone($order->get_billing_phone()),
                    'address' => trim($receiver_address),
                    'province' => strval($receiver_province),
                    'city' => strval($receiver_city),
                    'district' => strval($receiver_district),
                    'subdistrict' => strval($receiver_subdistrict),
                    'postcode' => strval($receiver_postcode),
                    'email' => strval($order->get_billing_email()),
                ),
                'items' => $items,
                'courier' => $rate['courier'] ?? $rate['courier_code'] ?? $rate['logistic_name'] ?? '',
                'service_code' => $rate['service_code'] ?? $rate['rate_code'] ?? '',
                'signed_key' => $rate['signed_key'] ?? '',
                'shipment_type' => $api_shipment_type,
                'payment_type' => $payment_type,
                'cod' => false,
                'notes' => $order->get_customer_note(),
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

            return $data;
        }

        /**
         * AJAX: Request pickup for multiple orders
         */
        public function ajax_request_pickup()
        {
            if (!$this->verify_request()) return;

            // Get pickup data from transient or POST
            $user_id = get_current_user_id();
            $courier_orders = get_transient('aw_pickup_request_' . $user_id);

            if (!$courier_orders && isset($_POST['orders'])) {
                $courier_orders = json_decode(stripslashes($_POST['orders']), true);
            }

            if (empty($courier_orders)) {
                wp_send_json_error(array('message' => 'No orders found for pickup request'));
                return;
            }

            $pickup_date = isset($_POST['pickup_date']) ? sanitize_text_field($_POST['pickup_date']) : date('Y-m-d');
            $pickup_time = isset($_POST['pickup_time']) ? sanitize_text_field($_POST['pickup_time']) : '09:00-12:00';

            $results = array(
                'success' => 0,
                'failed' => 0,
                'errors' => array(),
            );

            // Process each courier
            foreach ($courier_orders as $courier => $orders) {
                $tracking_numbers = array_column($orders, 'tracking');

                if (empty($tracking_numbers)) continue;

                // Call API for pickup request
                $response = $this->api_request('/shipment/request-pickup', array(
                    'courier' => $courier,
                    'tracking_numbers' => $tracking_numbers,
                    'pickup_date' => $pickup_date,
                    'pickup_time' => $pickup_time,
                ));

                if ($response['status'] === 'success') {
                    $results['success'] += count($tracking_numbers);

                    // Add notes to orders
                    foreach ($orders as $order_data) {
                        $order = wc_get_order($order_data['order_id']);
                        if ($order) {
                            $order->add_order_note(sprintf(
                                __('Pickup requested for %s. Date: %s, Time: %s', 'agenwebsite-shipping'),
                                $order_data['tracking'],
                                $pickup_date,
                                $pickup_time
                            ));
                        }
                    }
                } else {
                    $results['failed'] += count($tracking_numbers);
                    $results['errors'][] = array(
                        'courier' => $courier,
                        'message' => $response['message'],
                    );
                }
            }

            // Clear transient
            delete_transient('aw_pickup_request_' . $user_id);

            if ($results['success'] > 0) {
                wp_send_json_success(array(
                    'message' => sprintf(__('Pickup requested for %d packages', 'agenwebsite-shipping'), $results['success']),
                    'success' => $results['success'],
                    'failed' => $results['failed'],
                    'errors' => $results['errors'],
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to request pickup', 'agenwebsite-shipping'),
                    'errors' => $results['errors'],
                ));
            }
        }

        /**
         * AJAX: Get bulk orders from transient
         */
        public function ajax_get_bulk_orders()
        {
            if (!$this->verify_request()) return;

            $user_id = get_current_user_id();
            $order_ids = get_transient('aw_bulk_awb_orders_' . $user_id);

            if (empty($order_ids)) {
                wp_send_json_error(array('message' => 'No pending bulk orders found'));
                return;
            }

            $orders = array();
            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) continue;

                $orders[] = array(
                    'id' => $order_id,
                    'number' => $order->get_order_number(),
                    'status' => $order->get_status(),
                    'customer' => $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name(),
                    'total' => $order->get_total(),
                    'formatted_total' => wc_price($order->get_total()),
                );
            }

            wp_send_json_success(array(
                'orders' => $orders,
                'count' => count($orders),
            ));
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

                        // Clear payment URL and expiry (no longer needed)
                        $order->delete_meta_data($this->meta_keys['payment_url']);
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
                'order_id_api',
                'status',
                'payment_url',
                'payment_expires_at',
                'shipment_data',
                'coupon_code',
                'coupon_discount',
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
