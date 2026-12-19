<?php
/**
 * AgenWebsite Shipping - Fulfillment Packing Slip Generator
 * Generates printable packing slips for thermal printers (104mm width)
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Packing_Slip')):

    class AWShipping_Fulfillment_Packing_Slip
    {
        /**
         * Meta keys for shipment data
         */
        private $meta_keys = array(
            'tracking_number' => '_aw_fulfillment_tracking_number',
            'courier' => '_aw_fulfillment_courier',
            'service_code' => '_aw_fulfillment_service_code',
            'reference_id' => '_aw_fulfillment_reference_id',
            'shipping_cost' => '_aw_fulfillment_shipping_cost',
            'status' => '_aw_fulfillment_status',
            'shipment_data' => '_aw_fulfillment_shipment_data',
            'is_cod' => '_aw_fulfillment_is_cod',
        );

        /**
         * Courier logo mapping
         */
        private $courier_logos = array(
            'jne' => 'jne.png',
            'jnt' => 'jnt.png',
            'j&t' => 'jnt.png',
            'j&t express' => 'jnt.png',
            'sicepat' => 'sicepat.png',
            'anteraja' => 'anteraja.png',
            'tiki' => 'tiki.png',
            'pos' => 'pos.png',
            'pos indonesia' => 'pos.png',
            'paxel' => 'paxel.png',
            'gosend' => 'gosend.png',
            'lion' => 'lion.png',
            'lion parcel' => 'lion.png',
            'lalamove' => 'lalamove.png',
        );

        /**
         * Code 128 character patterns
         */
        private $code128_patterns = array();

        /**
         * Active code symbology for the current render ('barcode' | 'qrcode').
         * Set from packing-slip settings at render time and read by get_code_markup().
         */
        private $active_code_type = 'barcode';

        /**
         * Constructor
         */
        public function __construct()
        {
            // Register hidden print page
            add_action('admin_menu', array($this, 'register_print_page'), 99);

            // Initialize Code 128 patterns
            $this->init_code128_patterns();
        }

        /**
         * Register hidden print page
         */
        public function register_print_page()
        {
            $hook = add_submenu_page(
                null, // No parent - hidden page
                __('Packing Slip', 'agenwebsite-shipping'),
                __('Packing Slip', 'agenwebsite-shipping'),
                'manage_woocommerce',
                'aw-packing-slip',
                '__return_null' // Dummy callback - we render via load hook
            );

            // Hook into load action to render BEFORE admin header loads
            if ($hook) {
                add_action('load-' . $hook, array($this, 'render_print_page'));
            }

            // Hidden bulk print page — one PDF for many orders.
            $bulk_hook = add_submenu_page(
                null,
                __('Bulk Packing Slips', 'agenwebsite-shipping'),
                __('Bulk Packing Slips', 'agenwebsite-shipping'),
                'manage_woocommerce',
                'aw-bulk-packing-slips',
                '__return_null'
            );

            if ($bulk_hook) {
                add_action('load-' . $bulk_hook, array($this, 'render_bulk_print_page'));
            }
        }

        /**
         * Render packing slip print page
         */
        public function render_print_page()
        {
            // Security check
            if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'aw_packing_slip')) {
                wp_die(__('Security check failed', 'agenwebsite-shipping'));
            }

            // Get order ID
            $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;

            if (!$order_id) {
                wp_die(__('Order ID required', 'agenwebsite-shipping'));
            }

            $order = wc_get_order($order_id);
            if (!$order) {
                wp_die(__('Order not found', 'agenwebsite-shipping'));
            }

            // Check for tracking number
            $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);
            if (empty($tracking_number)) {
                wp_die(__('No tracking number found for this order', 'agenwebsite-shipping'));
            }

            // Get all order data
            $data = $this->get_order_data($order);

            // Render the packing slip - this outputs full HTML and calls exit
            $this->render_packing_slip($data);
        }

        /**
         * Render the bulk packing-slip print page for many orders at once.
         *
         * Reached from the "Print Packing Slips (Fulfillment)" order-list bulk action,
         * which redirects here with ?order_ids=1,2,3. Orders without a tracking number
         * are skipped (a resi drives the barcode/QR).
         */
        public function render_bulk_print_page()
        {
            // Security check
            if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'aw_bulk_packing_slip')) {
                wp_die(__('Security check failed', 'agenwebsite-shipping'));
            }

            // Parse and sanitize the order id list
            $order_ids = isset($_GET['order_ids']) ? sanitize_text_field($_GET['order_ids']) : '';
            $order_ids = array_filter(array_map('intval', explode(',', $order_ids)));

            if (empty($order_ids)) {
                wp_die(__('No orders selected', 'agenwebsite-shipping'));
            }

            // Build slip data for each order that has a tracking number.
            $slips = array();
            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) {
                    continue;
                }

                $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);
                if (empty($tracking_number)) {
                    continue;
                }

                $slips[] = $this->get_order_data($order);
            }

            if (empty($slips)) {
                wp_die(__('No printable packing slips found for the selected orders (a tracking number is required).', 'agenwebsite-shipping'));
            }

            // Render the bulk page - outputs full HTML and calls exit
            $this->render_slips_page($slips, true);
        }


        /**
         * Get all order data needed for packing slip
         *
         * @param WC_Order $order
         * @return array
         */
        private function get_order_data($order)
        {
            // Get fulfillment meta data
            $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);
            $courier = $order->get_meta($this->meta_keys['courier'], true);
            $service_code = $order->get_meta($this->meta_keys['service_code'], true);
            $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);

            // Check for saved shipment data from create shipment request
            $saved_shipment_data = $order->get_meta($this->meta_keys['shipment_data'], true);

            if (!empty($saved_shipment_data)) {
                // Use saved shipment data
                $shipment = json_decode($saved_shipment_data, true);

                if (is_array($shipment)) {
                    return $this->build_data_from_saved_shipment($order, $shipment, $tracking_number);
                }
            }

            // Fallback: Build data from order/settings (for orders created before this feature)
            return $this->build_data_from_order($order, $tracking_number, $courier, $service_code, $reference_id);
        }

        /**
         * Build packing slip data from saved shipment request
         *
         * @param WC_Order $order
         * @param array $shipment Saved shipment data from API request
         * @param string $tracking_number
         * @return array
         */
        private function build_data_from_saved_shipment($order, $shipment, $tracking_number)
        {
            $shipper = $shipment['shipper'] ?? array();
            $receiver = $shipment['receiver'] ?? array();
            $items = $shipment['items'] ?? array();
            $courier = $shipment['courier'] ?? '';
            $service_code = $shipment['service_code'] ?? '';
            $shipment_type = $shipment['shipment_type'] ?? 'PICKUP';
            $notes = $shipment['notes'] ?? '';

            // Build full address for receiver
            $full_address_parts = array_filter(array(
                $receiver['address'] ?? '',
                $receiver['district'] ?? '',
                $receiver['subdistrict'] ?? '',
                $receiver['city'] ?? '',
                $receiver['province'] ?? '',
                $receiver['postcode'] ?? ''
            ));
            $receiver['full_address'] = implode(', ', $full_address_parts);

            // Calculate total weight from saved shipment items
            $total_weight = 0;
            foreach ($items as $item) {
                $qty = $item['quantity'] ?? 1;
                $weight = $item['weight'] ?? 1;
                $total_weight += $weight * $qty;
            }

            // Ensure minimum weight
            if ($total_weight < 1) {
                $total_weight = 1;
            }

            // Get courier logo URL
            $courier_lower = strtolower($courier);
            $logo_file = isset($this->courier_logos[$courier_lower]) ? $this->courier_logos[$courier_lower] : null;
            $logo_url = $logo_file ? aw_shipping_plugin_url() . '/assets/images/couriers/' . $logo_file : '';

            $is_cod = $this->resi_is_cod($order, $shipment);

            return array(
                'order_id' => $order->get_id(),
                'order_number' => $order->get_order_number(),
                'tracking_number' => $tracking_number,
                'courier' => $courier,
                'courier_logo' => $logo_url,
                'service_code' => $service_code,
                'reference_id' => $shipment['reference_id'] ?? '',
                'shipper' => $shipper,
                'receiver' => $receiver,
                'items' => $this->build_product_rows($order),
                'weight' => round($total_weight, 1),
                'notes' => $notes,
                'shipment_type' => $shipment_type,
                'is_cod' => $is_cod,
                'payment_label' => $is_cod ? 'COD' : 'NON COD',
                'shipping_cost' => $this->get_shipping_cost($order),
            );
        }

        /**
         * Build packing slip data from order (fallback for orders without saved shipment data)
         *
         * @param WC_Order $order
         * @param string $tracking_number
         * @param string $courier
         * @param string $service_code
         * @param string $reference_id
         * @return array
         */
        private function build_data_from_order($order, $tracking_number, $courier, $service_code, $reference_id)
        {
            // Get store settings
            $settings = get_option('aw_shipping_settings', array());
            $awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
            $shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();
            $origin = isset($settings['origin']) ? $settings['origin'] : array();

            // Parse shipper city (combined format: "City, District, Subdistrict")
            $shipper_city_combined = !empty($shipper_settings['city']) ? $shipper_settings['city'] : '';
            $shipper_city_parts = array_map('trim', explode(',', $shipper_city_combined));
            $shipper_city = isset($shipper_city_parts[0]) && !empty($shipper_city_parts[0])
                ? $shipper_city_parts[0]
                : (isset($origin['city_name']) ? $origin['city_name'] : '');

            // Build shipper info
            $shipper = array(
                'name' => !empty($shipper_settings['name']) ? $shipper_settings['name'] : get_bloginfo('name'),
                'phone' => !empty($shipper_settings['phone']) ? $this->format_phone($shipper_settings['phone']) : '',
                'address' => !empty($shipper_settings['address']) ? $shipper_settings['address'] : '',
                'city' => $shipper_city,
                'postcode' => !empty($shipper_settings['postcode']) ? $shipper_settings['postcode'] : (isset($origin['postal_code']) ? $origin['postal_code'] : ''),
            );

            // Get receiver info from order
            $receiver_name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
            if (empty($receiver_name)) {
                $receiver_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            }

            $receiver_address = $order->get_shipping_address_1();
            if (empty($receiver_address)) {
                $receiver_address = $order->get_billing_address_1();
            }

            // Get city with district/subdistrict
            $receiver_city_raw = $order->get_shipping_city();
            if (empty($receiver_city_raw)) {
                $receiver_city_raw = $order->get_billing_city();
            }

            // Parse city field
            $receiver_city = $receiver_city_raw;
            $receiver_district = '';
            $receiver_subdistrict = '';

            if (!empty($receiver_city_raw) && strpos($receiver_city_raw, ',') !== false) {
                $city_parts = array_map('trim', explode(',', $receiver_city_raw));
                $receiver_city = isset($city_parts[0]) ? $city_parts[0] : $receiver_city_raw;
                $receiver_district = isset($city_parts[1]) ? $city_parts[1] : '';
                $receiver_subdistrict = isset($city_parts[2]) ? $city_parts[2] : $receiver_district;
            } else {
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

            // Get state/province
            $receiver_state = $order->get_shipping_state();
            if (empty($receiver_state)) {
                $receiver_state = $order->get_billing_state();
            }
            $receiver_province = $this->get_province_name($receiver_state);

            // Get postcode
            $receiver_postcode = $order->get_shipping_postcode();
            if (empty($receiver_postcode)) {
                $receiver_postcode = $order->get_billing_postcode();
            }

            // Build receiver info
            $receiver = array(
                'name' => $receiver_name,
                'phone' => $this->format_phone($order->get_billing_phone()),
                'address' => $receiver_address,
                'district' => $receiver_district,
                'subdistrict' => $receiver_subdistrict,
                'city' => $receiver_city,
                'province' => $receiver_province,
                'postcode' => $receiver_postcode,
            );

            // Build full address
            $full_address_parts = array_filter(array(
                $receiver_address,
                $receiver_district,
                $receiver_subdistrict,
                $receiver_city,
                $receiver_province,
                $receiver_postcode
            ));
            $receiver['full_address'] = implode(', ', $full_address_parts);

            // Same weight Generate Resi uses (bundle contents and virtual products
            // weigh 0, products without weight use Berat Default, at least 1 kg)
            $package = AWShipping_Fulfillment_Package::build($order);
            $total_weight = $package['total_weight'];

            // Get courier logo URL
            $courier_lower = strtolower($courier);
            $logo_file = isset($this->courier_logos[$courier_lower]) ? $this->courier_logos[$courier_lower] : null;
            $logo_url = $logo_file ? aw_shipping_plugin_url() . '/assets/images/couriers/' . $logo_file : '';

            $is_cod = $this->resi_is_cod($order);

            return array(
                'order_id' => $order->get_id(),
                'order_number' => $order->get_order_number(),
                'tracking_number' => $tracking_number,
                'courier' => $courier,
                'courier_logo' => $logo_url,
                'service_code' => $service_code,
                'reference_id' => $reference_id,
                'shipper' => $shipper,
                'receiver' => $receiver,
                'items' => $this->build_product_rows($order),
                'weight' => round($total_weight, 1),
                'notes' => $order->get_customer_note(),
                'shipment_type' => 'PICKUP', // Default to PICKUP
                'is_cod' => $is_cod,
                'payment_label' => $is_cod ? 'COD' : 'NON COD',
                'shipping_cost' => $this->get_shipping_cost($order),
            );
        }

        /**
         * Build structured product rows for the packing slip table.
         *
         * Read live from the order's line items so the slip shows product name, SKU and
         * variation for every order (including ones created before shipment data stored SKUs).
         *
         * @param WC_Order $order
         * @return array List of rows: ['name', 'sku', 'variation', 'qty']
         */
        private function build_product_rows($order)
        {
            $rows = array();

            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                $qty = $item->get_quantity();

                if ($product && $product->is_type('variation')) {
                    // Parent title (no attribute suffix) + values-only variation, comma separated
                    $name = $product->get_title();
                    $variation = wc_get_formatted_variation($product, true, false);
                } else {
                    $name = $item->get_name();
                    $variation = '';
                }

                // Show a dash when the product has no variation
                if ($variation === '') {
                    $variation = '-';
                }

                $rows[] = array(
                    'name' => $name,
                    'sku' => $product ? $product->get_sku() : '',
                    'variation' => $variation,
                    'qty' => $qty,
                );
            }

            return $rows;
        }

        /**
         * Format phone number (no masking)
         *
         * @param string $phone
         * @return string
         */
        private function format_phone($phone)
        {
            $phone = preg_replace('/[^0-9]/', '', $phone);

            // Convert to Indonesian format if needed
            if (substr($phone, 0, 1) === '0') {
                $phone = '62' . substr($phone, 1);
            } elseif (substr($phone, 0, 1) === '8') {
                $phone = '62' . $phone;
            }

            return $phone;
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
         * Initialize Code 128 patterns
         */
        private function init_code128_patterns()
        {
            // Code 128B patterns (for ASCII 32-127)
            $this->code128_patterns = array(
                ' ' => '11011001100', '!' => '11001101100', '"' => '11001100110', '#' => '10010011000',
                '$' => '10010001100', '%' => '10001001100', '&' => '10011001000', '\'' => '10011000100',
                '(' => '10001100100', ')' => '11001001000', '*' => '11001000100', '+' => '11000100100',
                ',' => '10110011100', '-' => '10011011100', '.' => '10011001110', '/' => '10111001100',
                '0' => '10011101100', '1' => '10011100110', '2' => '11001110010', '3' => '11001011100',
                '4' => '11001001110', '5' => '11011100100', '6' => '11001110100', '7' => '11101101110',
                '8' => '11101001100', '9' => '11100101100', ':' => '11100100110', ';' => '11101100100',
                '<' => '11100110100', '=' => '11100110010', '>' => '11011011000', '?' => '11011000110',
                '@' => '11000110110', 'A' => '10100011000', 'B' => '10001011000', 'C' => '10001000110',
                'D' => '10110001000', 'E' => '10001101000', 'F' => '10001100010', 'G' => '11010001000',
                'H' => '11000101000', 'I' => '11000100010', 'J' => '10110111000', 'K' => '10110001110',
                'L' => '10001101110', 'M' => '10111011000', 'N' => '10111000110', 'O' => '10001110110',
                'P' => '11101110110', 'Q' => '11010001110', 'R' => '11000101110', 'S' => '11011101000',
                'T' => '11011100010', 'U' => '11011101110', 'V' => '11101011000', 'W' => '11101000110',
                'X' => '11100010110', 'Y' => '11101101000', 'Z' => '11101100010', '[' => '11100011010',
                '\\' => '11101111010', ']' => '11001000010', '^' => '11110001010', '_' => '10100110000',
                '`' => '10100001100', 'a' => '10010110000', 'b' => '10010000110', 'c' => '10000101100',
                'd' => '10000100110', 'e' => '10110010000', 'f' => '10110000100', 'g' => '10011010000',
                'h' => '10011000010', 'i' => '10000110100', 'j' => '10000110010', 'k' => '11000010010',
                'l' => '11001010000', 'm' => '11110111010', 'n' => '11000010100', 'o' => '10001111010',
                'p' => '10100111100', 'q' => '10010111100', 'r' => '10010011110', 's' => '10111100100',
                't' => '10011110100', 'u' => '10011110010', 'v' => '11110100100', 'w' => '11110010100',
                'x' => '11110010010', 'y' => '11011011110', 'z' => '11011110110', '{' => '11110110110',
                '|' => '10101111000', '}' => '10100011110', '~' => '10001011110',
            );
        }

        /**
         * Generate Code 128 barcode SVG
         *
         * @param string $data
         * @param int $height
         * @param int $bar_width
         * @return string SVG markup
         */
        private function generate_barcode_svg($data, $height = 80, $bar_width = 2)
        {
            if (empty($data)) {
                return '';
            }

            // Start code (Code 128B)
            $pattern = '11010010000';

            // Calculate checksum
            $checksum = 104; // Start B value

            for ($i = 0; $i < strlen($data); $i++) {
                $char = $data[$i];
                if (isset($this->code128_patterns[$char])) {
                    $pattern .= $this->code128_patterns[$char];
                    $checksum += (ord($char) - 32) * ($i + 1);
                }
            }

            // Add checksum character
            $checksum = $checksum % 103;
            $checksum_chars = array_keys($this->code128_patterns);
            if (isset($checksum_chars[$checksum])) {
                $checksum_char = $checksum_chars[$checksum];
                if (isset($this->code128_patterns[$checksum_char])) {
                    $pattern .= $this->code128_patterns[$checksum_char];
                }
            }

            // Stop code
            $pattern .= '1100011101011';

            // Calculate SVG dimensions
            $width = strlen($pattern) * $bar_width;

            // Build SVG
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
            $svg .= '<rect width="100%" height="100%" fill="white"/>';

            $x = 0;
            for ($i = 0; $i < strlen($pattern); $i++) {
                if ($pattern[$i] === '1') {
                    $svg .= '<rect x="' . $x . '" y="0" width="' . $bar_width . '" height="' . $height . '" fill="black"/>';
                }
                $x += $bar_width;
            }

            $svg .= '</svg>';

            return $svg;
        }

        /**
         * Render a QR code placeholder. The actual QR is drawn client-side on the
         * print page by the bundled QRious library (assets/js/vendor/qrious.min.js),
         * which writes a data-URL into this <img>. Fully offline — no external API.
         *
         * @param string $data
         * @param int $size
         * @return string <img> markup with data-qr-* attributes
         */
        private function generate_qr_img($data, $size = 90)
        {
            if (empty($data)) {
                return '';
            }

            $size = max(40, intval($size));

            return '<img class="aw-qr-img" data-qr-value="' . esc_attr($data) . '" data-qr-size="' . $size . '"'
                . ' width="' . $size . '" height="' . $size . '" alt="QR ' . esc_attr($data) . '" style="display:block;">';
        }

        /**
         * Return the code markup (barcode SVG or QR placeholder) for the active
         * symbology chosen in packing-slip settings. Templates call this so a single
         * setting drives every code on the slip.
         *
         * @param string $value  Value to encode (usually the tracking number)
         * @param array  $opts   qr_size, bar_height, bar_width
         * @return string
         */
        private function get_code_markup($value, $opts = array())
        {
            if ($this->active_code_type === 'qrcode') {
                return $this->generate_qr_img($value, isset($opts['qr_size']) ? $opts['qr_size'] : 90);
            }

            $bar_height = isset($opts['bar_height']) ? $opts['bar_height'] : 60;
            $bar_width  = isset($opts['bar_width']) ? $opts['bar_width'] : 2;

            return $this->generate_barcode_svg($value, $bar_height, $bar_width);
        }

        /**
         * Read and normalize the packing-slip settings (with defaults).
         *
         * @return array
         */
        private function get_packing_slip_settings()
        {
            $settings = get_option('aw_shipping_settings', array());
            $ps = (isset($settings['packing_slip']) && is_array($settings['packing_slip']))
                ? $settings['packing_slip']
                : array();

            $template = isset($ps['template']) ? $ps['template'] : 'standard';
            if (!in_array($template, array('standard', 'compact', 'invoice'), true)) {
                $template = 'standard';
            }

            return array(
                'template'   => $template,
                'show_logo'  => (isset($ps['show_logo']) ? $ps['show_logo'] : 'no') === 'yes',
                'store_logo' => isset($ps['store_logo']) ? $ps['store_logo'] : '',
                'store_text' => isset($ps['store_text']) ? $ps['store_text'] : '',
                'mask_name'  => (isset($ps['mask_name']) ? $ps['mask_name'] : 'no') === 'yes',
                'mask_phone' => (isset($ps['mask_phone']) ? $ps['mask_phone'] : 'no') === 'yes',
                'code_type'  => (isset($ps['code_type']) && $ps['code_type'] === 'qrcode') ? 'qrcode' : 'barcode',
            );
        }

        /**
         * Resolve the store logo URL: setting -> WP Site Logo -> WooCommerce email
         * header image -> ''.
         *
         * @param array $settings Normalized packing-slip settings
         * @return string
         */
        private function resolve_store_logo($settings)
        {
            if (!empty($settings['store_logo'])) {
                return $settings['store_logo'];
            }

            $custom_logo_id = get_theme_mod('custom_logo');
            if ($custom_logo_id) {
                $url = wp_get_attachment_image_url($custom_logo_id, 'full');
                if ($url) {
                    return $url;
                }
            }

            $email_logo = get_option('woocommerce_email_header_image');
            if (!empty($email_logo)) {
                return $email_logo;
            }

            return '';
        }

        /**
         * Whether the resi was booked as Cash on Delivery.
         *
         * Follows the COD / NON-COD choice made when the resi was generated, never the
         * WooCommerce payment gateway: a COD order can still ship NON-COD. Only an
         * integrator with features.cod_toggle (e.g. Everpro) can book a COD resi, so
         * an AgenWebsite booking, or a resi typed in by hand with no booking behind
         * it, prints NON COD.
         *
         * @param WC_Order $order
         * @param array    $shipment Saved create-order request, if any
         * @return bool
         */
        private function resi_is_cod($order, $shipment = array())
        {
            // Written when the API accepted the shipment
            $flag = $order->get_meta($this->meta_keys['is_cod'], true);
            if ($flag !== '') {
                return $flag === 'yes';
            }

            // Resi booked before that flag existed: fall back to the saved request,
            // then to Everpro's own meta.
            $integrator = isset($shipment['integrator']) ? $shipment['integrator'] : '';
            if ($integrator === 'agenwebsite') {
                return false;
            }
            if ($integrator !== '' && isset($shipment['is_cod'])) {
                return !empty($shipment['is_cod']);
            }

            return $order->get_meta('_everpro_is_cod', true) === 'yes';
        }

        /**
         * Get the shipping cost (ongkir) for display: fulfillment meta first, then
         * the order's shipping total.
         *
         * @param WC_Order $order
         * @return float
         */
        private function get_shipping_cost($order)
        {
            $cost = $order->get_meta('_aw_fulfillment_shipping_cost', true);
            if ($cost === '' || $cost === null) {
                $cost = $order->get_shipping_total();
            }

            return (float) $cost;
        }

        /**
         * Mask a person name, keeping the first word and only the initial of the
         * remaining words (e.g. "Puji Hartono" -> "Puji H*****"). A single-word name
         * keeps its first two characters.
         *
         * @param string $name
         * @return string
         */
        private function mask_name($name)
        {
            $name = trim((string) $name);
            if ($name === '') {
                return '';
            }

            $mb = function_exists('mb_substr');
            $words = preg_split('/\s+/', $name);

            if (count($words) === 1) {
                $word = $words[0];
                $len  = $mb ? mb_strlen($word) : strlen($word);
                $keep = min(2, $len);
                $head = $mb ? mb_substr($word, 0, $keep) : substr($word, 0, $keep);
                return $head . str_repeat('*', max(1, $len - $keep));
            }

            $out = array();
            foreach ($words as $i => $word) {
                if ($i === 0) {
                    $out[] = $word;
                    continue;
                }
                $len   = $mb ? mb_strlen($word) : strlen($word);
                $first = $mb ? mb_substr($word, 0, 1) : substr($word, 0, 1);
                $out[] = $first . str_repeat('*', min(max($len - 1, 1), 6));
            }

            return implode(' ', $out);
        }

        /**
         * Mask a phone number, keeping the first 4 and last 3 digits
         * (e.g. "081334695414" -> "0813****414").
         *
         * @param string $phone
         * @return string
         */
        private function mask_phone($phone)
        {
            $digits = preg_replace('/[^0-9]/', '', (string) $phone);
            $len = strlen($digits);

            if ($len === 0) {
                return '';
            }
            if ($len <= 4) {
                return $digits;
            }
            if ($len <= 7) {
                return substr($digits, 0, 2) . str_repeat('*', $len - 4) . substr($digits, -2);
            }

            return substr($digits, 0, 4) . '****' . substr($digits, -3);
        }

        /**
         * Render the packing slip HTML
         *
         * @param array $data
         */
        private function render_packing_slip($data)
        {
            // Single-order packing slip — reuse the shared multi-slip renderer.
            $this->render_slips_page(array($data), false);
        }

        /**
         * Resolve the active template: settings default, overridable via ?template=.
         *
         * @param array $settings Packing-slip settings
         * @return string standard|compact|invoice
         */
        private function resolve_template($settings)
        {
            $template = $settings['template'];
            if (isset($_GET['template'])) {
                $requested = sanitize_key($_GET['template']);
                if (in_array($requested, array('standard', 'compact', 'invoice'), true)) {
                    $template = $requested;
                }
            }
            return $template;
        }

        /**
         * Normalize one order's slip data and resolve its body partial.
         *
         * @param array  $data     Raw order data from get_order_data()
         * @param string $template Page-level template slug
         * @param array  $settings Packing-slip settings
         * @return array [$data, $partial]
         */
        private function prepare_slip_data($data, $template, $settings)
        {
            // Normalize the party arrays so every template can read all keys safely
            // (the saved-shipment path may omit some sub-keys).
            $data['receiver'] = array_merge(array(
                'name' => '', 'phone' => '', 'address' => '', 'district' => '',
                'subdistrict' => '', 'city' => '', 'province' => '', 'postcode' => '', 'full_address' => '',
            ), (isset($data['receiver']) && is_array($data['receiver'])) ? $data['receiver'] : array());
            $data['shipper'] = array_merge(array(
                'name' => '', 'phone' => '', 'address' => '', 'city' => '', 'postcode' => '',
            ), (isset($data['shipper']) && is_array($data['shipper'])) ? $data['shipper'] : array());

            // Store branding. store_name is the editable header text shown whenever
            // there is no logo image (falls back to the site name when left blank).
            $data['template']   = $template;
            $data['show_logo']  = $settings['show_logo'];
            $data['store_name'] = ($settings['store_text'] !== '') ? $settings['store_text'] : get_bloginfo('name');
            $data['store_logo'] = $settings['show_logo'] ? $this->resolve_store_logo($settings) : '';

            // Privacy masking on the receiver (buyer)
            if ($settings['mask_name'] && isset($data['receiver']['name'])) {
                $data['receiver']['name'] = $this->mask_name($data['receiver']['name']);
            }
            if ($settings['mask_phone'] && isset($data['receiver']['phone'])) {
                $data['receiver']['phone'] = $this->mask_phone($data['receiver']['phone']);
            }

            // Resolve the body partial for the selected template
            $partial = aw_shipping_plugin_path() . '/views/partials/packing-slip/template-' . $template . '.php';
            if (!file_exists($partial)) {
                $data['template'] = 'standard';
                $partial = aw_shipping_plugin_path() . '/views/partials/packing-slip/template-standard.php';
            }

            return array($data, $partial);
        }

        /**
         * Render the print page for one or more slips. Shared by the single-order page
         * and the bulk page — the head/styles and scripts render once, the slip body
         * repeats per order.
         *
         * @param array $raw_slips Array of raw order-data arrays (from get_order_data())
         * @param bool  $is_bulk   Whether this is the multi-order bulk page
         */
        private function render_slips_page($raw_slips, $is_bulk = false)
        {
            $settings = $this->get_packing_slip_settings();

            // Active symbology (barcode or QR) drives get_code_markup() everywhere
            $this->active_code_type = $settings['code_type'];

            $template = $this->resolve_template($settings);

            // Prepare every slip up-front.
            $slips = array();
            foreach ($raw_slips as $raw) {
                list($sdata, $spartial) = $this->prepare_slip_data($raw, $template, $settings);
                $slips[] = array('data' => $sdata, 'partial' => $spartial);
            }

            $count = count($slips);
            $first = $count ? $slips[0]['data'] : array('order_number' => '', 'tracking_number' => '');

            // PDF filename: single = order+resi, bulk = count.
            $pdf_filename = $is_bulk
                ? 'packing-slips-' . $count . '-orders.pdf'
                : 'packing-slip-' . $first['order_number'] . '-' . $first['tracking_number'] . '.pdf';
            ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo $is_bulk
        ? esc_html(sprintf(__('Packing Slips (%d)', 'agenwebsite-shipping'), $count))
        : esc_html__('Packing Slip', 'agenwebsite-shipping') . ' - #' . esc_html($first['order_number']); ?></title>
    <style>
        @page {
            size: 104mm auto;
            margin: 0;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            line-height: 1.3;
            background: #f5f5f5;
            color: #000;
        }

        .print-controls {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: #fff;
            padding: 15px 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .print-controls button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: #015C80;
            color: #fff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
            line-height: 1.2;
            transition: background .15s ease, box-shadow .15s ease;
        }

        .print-controls button svg {
            width: 16px;
            height: 16px;
            fill: currentColor;
            flex: none;
        }

        .print-controls button:hover {
            background: #01475f;
            box-shadow: 0 1px 3px rgba(1, 92, 128, .3);
        }

        .print-controls button:disabled {
            opacity: .7;
            cursor: default;
        }

        .print-controls label.tpl-label {
            color: #444;
            font-size: 12px;
            font-weight: 600;
        }

        .print-controls select {
            padding: 8px 10px;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
            background: #fff;
            font-size: 13px;
            cursor: pointer;
        }

        .print-controls .back-link {
            margin-left: auto;
            color: #666;
            text-decoration: none;
        }

        .print-controls .back-link:hover {
            color: #2271b1;
        }

        .slip-container {
            width: 104mm;
            margin: 80px auto 20px;
            background: #fff;
            border: 1px solid #ddd;
            box-sizing: border-box;
        }

        /* For PDF generation - remove border */
        .slip-container.pdf-mode {
            border: none;
            margin: 0;
        }

        .slip {
            width: 100%;
            padding: 3mm;
        }

        /* Header Section */
        .slip-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 2mm;
            border-bottom: 1px solid #000;
            margin-bottom: 2mm;
        }

        .courier-logo {
            max-height: 12mm;
            max-width: 30mm;
            object-fit: contain;
        }

        .cod-badge {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        /* Barcode Section */
        .barcode-section {
            text-align: center;
            padding: 2mm 0;
            border-bottom: 1px solid #000;
            margin-bottom: 2mm;
        }

        .barcode-section svg {
            max-width: 100%;
            height: auto;
        }

        .tracking-number {
            font-size: 10pt;
            font-weight: bold;
            margin-top: 1mm;
        }

        /* Info Row */
        .info-row {
            display: flex;
            border-bottom: 1px solid #000;
            margin-bottom: 2mm;
            font-size: 8pt;
        }

        .info-cell {
            flex: 1;
            padding: 1.5mm;
            border-right: 1px solid #000;
        }

        .info-cell:last-child {
            border-right: none;
        }

        .info-cell.wide {
            flex: 2;
        }

        .info-label {
            font-weight: bold;
            display: block;
            font-size: 7pt;
            color: #333;
        }

        .info-value {
            font-size: 9pt;
        }

        .shipment-type {
            font-size: 11pt;
            font-weight: bold;
            text-align: right;
        }

        /* Location Row */
        .location-row {
            display: flex;
            border-bottom: 1px solid #000;
            margin-bottom: 2mm;
        }

        .location-cell {
            flex: 1;
            padding: 2mm;
            border-right: 1px solid #000;
        }

        .location-cell:last-child {
            border-right: none;
        }

        .location-label {
            font-weight: bold;
            font-size: 9pt;
        }

        .location-code {
            font-size: 16pt;
            font-weight: bold;
        }

        /* Address Section */
        .address-section {
            display: flex;
            border-bottom: 1px solid #000;
            margin-bottom: 2mm;
        }

        .address-cell {
            flex: 1;
            padding: 2mm;
            border-right: 1px solid #000;
            font-size: 8pt;
        }

        .address-cell:last-child {
            border-right: none;
        }

        .address-cell.receiver {
            flex: 1.5;
        }

        .address-title {
            font-weight: bold;
            font-size: 9pt;
            margin-bottom: 1mm;
        }

        .address-line {
            margin-bottom: 0.5mm;
        }

        /* Products Section */
        .products-section {
            padding: 2mm;
        }

        .products-title {
            font-weight: bold;
            font-size: 9pt;
            border-bottom: 1px solid #000;
            padding-bottom: 1mm;
            margin-bottom: 1mm;
        }

        .products-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
        }

        .products-table th,
        .products-table td {
            padding: 1mm;
            text-align: left;
            vertical-align: top;
            word-break: break-word;
        }

        .products-table th {
            font-weight: bold;
            border-bottom: 1px solid #000;
        }

        .products-table .col-no {
            width: 6%;
            text-align: center;
        }

        .products-table .col-sku {
            width: 18%;
        }

        .products-table .col-var {
            width: 18%;
        }

        .products-table .col-qty {
            width: 8%;
            text-align: center;
        }

        .products-notes {
            font-size: 8pt;
            margin-top: 1mm;
            color: #333;
        }

        @media print {
            .print-controls {
                display: none !important;
            }

            body {
                background: #fff;
            }

            .slip-container {
                margin: 0;
                border: none;
                width: 104mm;
            }

            /* One slip per printed page on the bulk sheet. */
            .aw-bulk .slip-container {
                page-break-after: always;
            }
        }
    </style>
</head>
<body class="<?php echo $is_bulk ? 'aw-bulk' : ''; ?>">
    <div class="print-controls">
        <button type="button" id="download-pdf-btn" onclick="downloadPDF()">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M9 2h2v7h3l-4 5-4-5h3V2zM4 15h12v3H4v-3z"/></svg>
            <span id="btn-label"><?php echo $is_bulk ? esc_html__('Download All (PDF)', 'agenwebsite-shipping') : esc_html__('Download Packing Slip', 'agenwebsite-shipping'); ?></span>
        </button>
        <button type="button" id="print-btn" onclick="window.print()">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M6 3h8v3H6V3zm-3 5h14a1 1 0 011 1v5a1 1 0 01-1 1h-2v2H5v-2H3a1 1 0 01-1-1V9a1 1 0 011-1zm4 5v3h6v-3H7z"/></svg>
            <span><?php esc_html_e('Print', 'agenwebsite-shipping'); ?></span>
        </button>
        <span style="color: #666;" id="status-text">
            <?php echo $is_bulk
                ? esc_html(sprintf(__('%d pesanan', 'agenwebsite-shipping'), $count))
                : esc_html(sprintf(__('Order #%s', 'agenwebsite-shipping'), $first['order_number'])); ?>
        </span>
        <label class="tpl-label" for="aw-template-switch"><?php _e('Template:', 'agenwebsite-shipping'); ?></label>
        <select id="aw-template-switch" onchange="switchTemplate(this.value)">
            <option value="standard" <?php selected($template, 'standard'); ?>><?php _e('Resi 1 — Standar', 'agenwebsite-shipping'); ?></option>
            <option value="compact" <?php selected($template, 'compact'); ?>><?php _e('Resi 2 — Ringkas', 'agenwebsite-shipping'); ?></option>
            <option value="invoice" <?php selected($template, 'invoice'); ?>><?php _e('Resi 3 — Invoice', 'agenwebsite-shipping'); ?></option>
        </select>
        <a href="<?php echo admin_url('admin.php?page=wc-orders'); ?>" class="back-link">
            &larr; <?php _e('Back to Orders', 'agenwebsite-shipping'); ?>
        </a>
    </div>

    <?php foreach ($slips as $slip): $data = $slip['data']; $partial = $slip['partial']; ?>
    <div class="slip-container">
        <div class="slip tpl-<?php echo esc_attr($data['template']); ?>">
            <?php include $partial; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- QRious (bundled) renders any QR code client-side into an <img> data-URL — fully offline -->
    <script src="<?php echo esc_url(aw_shipping_plugin_url() . '/assets/js/vendor/qrious.min.js'); ?>"></script>
    <script>
        (function () {
            if (typeof QRious === 'undefined') { return; }
            var imgs = document.querySelectorAll('.aw-qr-img');
            for (var i = 0; i < imgs.length; i++) {
                (function (img) {
                    var value = img.getAttribute('data-qr-value');
                    var size = parseInt(img.getAttribute('data-qr-size'), 10) || 90;
                    if (!value) { return; }
                    try {
                        var qr = new QRious({ value: value, size: size, level: 'M', padding: 0 });
                        img.src = qr.toDataURL('image/png');
                    } catch (e) {
                        if (window.console) { console.error('QR render error', e); }
                    }
                })(imgs[i]);
            }
        })();

        function switchTemplate(value) {
            var url = new URL(window.location.href);
            url.searchParams.set('template', value);
            window.location.href = url.toString();
        }
    </script>

    <!-- html2pdf.js (bundled locally — no CDN dependency) -->
    <script src="<?php echo esc_url(aw_shipping_plugin_url() . '/assets/js/vendor/html2pdf.bundle.min.js'); ?>"></script>
    <script>
        // PDF dimensions
        // Width: 104mm (4.09 inches)
        // Max Height: 2286mm (90 inches) - auto based on content
        var PDF_WIDTH_MM = 104;
        var PDF_MAX_HEIGHT_MM = 2286;

        // Build html2pdf options for a single slip element, sized to its own height
        // so each slip becomes a correctly-sized page.
        function awSlipPdfOptions(el) {
            var mmPerPx = PDF_WIDTH_MM / el.offsetWidth;
            var heightMm = Math.ceil(el.offsetHeight * mmPerPx) + 2; // +2mm padding
            if (heightMm > PDF_MAX_HEIGHT_MM) {
                heightMm = PDF_MAX_HEIGHT_MM;
            }
            return {
                margin: 0,
                image: { type: 'jpeg', quality: 1 },
                html2canvas: { scale: 3, useCORS: true, letterRendering: true, logging: false },
                jsPDF: { unit: 'mm', format: [PDF_WIDTH_MM, heightMm], orientation: 'portrait' },
                pagebreak: { mode: 'avoid-all' }
            };
        }

        function downloadPDF() {
            var btn = document.getElementById('download-pdf-btn');
            var btnLabel = document.getElementById('btn-label');
            var statusText = document.getElementById('status-text');
            var containers = document.querySelectorAll('.slip-container');
            if (!containers.length) { return; }

            var idleLabel = btnLabel.textContent;
            var idleStatus = statusText.textContent;

            // Disable button and show loading
            btn.disabled = true;
            btnLabel.textContent = '<?php echo esc_js(__('Generating PDF...', 'agenwebsite-shipping')); ?>';
            statusText.textContent = '<?php echo esc_js(__('Please wait...', 'agenwebsite-shipping')); ?>';

            // Add pdf-mode class for clean PDF output
            for (var i = 0; i < containers.length; i++) {
                containers[i].classList.add('pdf-mode');
            }

            function restore() {
                for (var k = 0; k < containers.length; k++) {
                    containers[k].classList.remove('pdf-mode');
                }
                btn.disabled = false;
                btnLabel.textContent = idleLabel;
            }

            // Chain every slip into one multi-page PDF, each page sized to its own slip.
            var worker = html2pdf().set(awSlipPdfOptions(containers[0])).from(containers[0]).toPdf();
            for (var j = 1; j < containers.length; j++) {
                (function (el) {
                    var opt = awSlipPdfOptions(el);
                    worker = worker.get('pdf').then(function (pdf) {
                        pdf.addPage(opt.jsPDF.format, opt.jsPDF.orientation);
                    }).set(opt).from(el).toContainer().toCanvas().toPdf();
                })(containers[j]);
            }

            worker.save('<?php echo esc_js($pdf_filename); ?>').then(function () {
                restore();
                statusText.textContent = idleStatus;
            }).catch(function (error) {
                if (window.console) { console.error('PDF generation error:', error); }
                restore();
                statusText.textContent = '<?php echo esc_js(__('Error generating PDF. Please try again.', 'agenwebsite-shipping')); ?>';
            });
        }

        // Auto-download on load if requested via query param
        if (window.location.search.indexOf('autodownload=1') !== -1) {
            window.onload = function() {
                setTimeout(downloadPDF, 500);
            };
        }
    </script>
</body>
</html>
            <?php
            exit;
        }

        /**
         * Get packing slip URL for an order
         *
         * @param int $order_id
         * @return string
         */
        public static function get_packing_slip_url($order_id)
        {
            return add_query_arg(array(
                'page' => 'aw-packing-slip',
                'order_id' => $order_id,
                '_wpnonce' => wp_create_nonce('aw_packing_slip'),
            ), admin_url('admin.php'));
        }

        /**
         * Get the bulk packing-slip print URL for a set of orders.
         *
         * @param int[] $order_ids
         * @return string
         */
        public static function get_bulk_packing_slip_url($order_ids)
        {
            return add_query_arg(array(
                'page' => 'aw-bulk-packing-slips',
                'order_ids' => implode(',', array_map('intval', (array) $order_ids)),
                '_wpnonce' => wp_create_nonce('aw_bulk_packing_slip'),
            ), admin_url('admin.php'));
        }
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Packing_Slip();
