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
        );

        /**
         * Code 128 character patterns
         */
        private $code128_patterns = array();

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

            // Get item names
            $item_names = array();
            $total_weight = 0;
            foreach ($items as $item) {
                $qty = $item['quantity'] ?? 1;
                $item_names[] = ($item['name'] ?? '') . ' x' . $qty;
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
                'items' => $item_names,
                'weight' => round($total_weight, 1),
                'notes' => $notes,
                'shipment_type' => $shipment_type,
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

            // Get items
            $items = array();
            $total_weight = 0;

            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                $qty = $item->get_quantity();

                if ($product) {
                    $weight = $this->to_kg($product->get_weight()) ?: 1;
                    $total_weight += $weight * $qty;
                    $items[] = $product->get_name() . ' x' . $qty;
                } else {
                    $total_weight += 1 * $qty;
                    $items[] = $item->get_name() . ' x' . $qty;
                }
            }

            // Ensure minimum weight
            if ($total_weight < 1) {
                $total_weight = 1;
            }

            // Get courier logo URL
            $courier_lower = strtolower($courier);
            $logo_file = isset($this->courier_logos[$courier_lower]) ? $this->courier_logos[$courier_lower] : null;
            $logo_url = $logo_file ? aw_shipping_plugin_url() . '/assets/images/couriers/' . $logo_file : '';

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
                'items' => $items,
                'weight' => round($total_weight, 1),
                'notes' => $order->get_customer_note(),
                'shipment_type' => 'PICKUP', // Default to PICKUP
            );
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
         * Generate QR code SVG (simplified version)
         * Uses a basic implementation for AWB numbers
         *
         * @param string $data
         * @param int $size
         * @return string SVG markup
         */
        private function generate_qr_svg($data, $size = 80)
        {
            if (empty($data)) {
                return '';
            }

            // Use Google Charts API for QR code generation (simplest approach)
            // In production, this could be replaced with a PHP QR library
            $qr_url = 'https://chart.googleapis.com/chart?chs=' . $size . 'x' . $size . '&cht=qr&chl=' . urlencode($data) . '&choe=UTF-8&chld=M|2';

            return '<img src="' . esc_url($qr_url) . '" width="' . $size . '" height="' . $size . '" alt="QR Code" style="display: block;">';
        }

        /**
         * Render the packing slip HTML
         *
         * @param array $data
         */
        private function render_packing_slip($data)
        {
            $barcode_svg = $this->generate_barcode_svg($data['tracking_number'], 60, 2);
            ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php _e('Packing Slip', 'agenwebsite-shipping'); ?> - #<?php echo esc_html($data['order_number']); ?></title>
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
            padding: 10px 20px;
            background: #2271b1;
            color: #fff;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 500;
        }

        .print-controls button:hover {
            background: #135e96;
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

        .products-list {
            font-size: 9pt;
            font-weight: bold;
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
        }
    </style>
</head>
<body>
    <div class="print-controls">
        <button type="button" id="download-pdf-btn" onclick="downloadPDF()">
            <?php _e('Download Packing Slip', 'agenwebsite-shipping'); ?>
        </button>
        <span style="color: #666;" id="status-text">
            <?php echo sprintf(__('Order #%s', 'agenwebsite-shipping'), esc_html($data['order_number'])); ?>
        </span>
        <a href="<?php echo admin_url('admin.php?page=wc-orders'); ?>" class="back-link">
            &larr; <?php _e('Back to Orders', 'agenwebsite-shipping'); ?>
        </a>
    </div>

    <div class="slip-container">
        <div class="slip">
            <!-- Header -->
            <div class="slip-header">
                <?php if (!empty($data['courier_logo'])): ?>
                    <img src="<?php echo esc_url($data['courier_logo']); ?>" alt="<?php echo esc_attr($data['courier']); ?>" class="courier-logo">
                <?php else: ?>
                    <span style="font-size: 14pt; font-weight: bold; text-transform: uppercase;"><?php echo esc_html($data['courier']); ?></span>
                <?php endif; ?>
                <span class="cod-badge">NON COD</span>
            </div>

            <!-- Barcode -->
            <div class="barcode-section">
                <?php echo $barcode_svg; ?>
                <div class="tracking-number">No Resi: <?php echo esc_html($data['tracking_number']); ?></div>
            </div>

            <!-- Info Row -->
            <div class="info-row">
                <div class="info-cell wide">
                    <span class="info-label">No. Order:</span>
                    <span class="info-value"><?php echo esc_html($data['order_number']); ?></span>
                </div>
                <div class="info-cell">
                    <span class="info-label">Layanan:</span>
                    <span class="info-value"><?php echo esc_html($data['service_code']); ?></span>
                </div>
            </div>

            <div class="info-row">
                <div class="info-cell">
                    <span class="info-label">Berat:</span>
                    <span class="info-value"><?php echo esc_html($data['weight']); ?> kg</span>
                </div>
                <div class="info-cell" style="text-align: right;">
                    <span class="shipment-type"><?php echo esc_html($data['shipment_type']); ?></span>
                </div>
            </div>

            <!-- Location Row -->
            <div class="location-row">
                <div class="location-cell">
                    <span class="location-label">Asal</span>
                    <div class="location-code"><?php echo esc_html($data['shipper']['postcode']); ?></div>
                </div>
                <div class="location-cell">
                    <span class="location-label">Tujuan</span>
                    <div class="location-code"><?php echo esc_html($data['receiver']['postcode']); ?></div>
                </div>
            </div>

            <!-- Address Section -->
            <div class="address-section">
                <div class="address-cell">
                    <div class="address-title">Pengirim</div>
                    <div class="address-line">Nama: <?php echo esc_html($data['shipper']['name']); ?></div>
                    <div class="address-line">Nomor Telepon: <?php echo esc_html($data['shipper']['phone']); ?></div>
                </div>
                <div class="address-cell receiver">
                    <div class="address-title">Penerima</div>
                    <div class="address-line">Nama: <?php echo esc_html($data['receiver']['name']); ?></div>
                    <div class="address-line">Nomor Telepon: <?php echo esc_html($data['receiver']['phone']); ?></div>
                    <div class="address-line">Alamat Lengkap: <?php echo esc_html($data['receiver']['full_address']); ?></div>
                </div>
            </div>

            <!-- Products Section -->
            <div class="products-section">
                <div class="products-title">Nama Produk</div>
                <div class="products-list">
                    <?php echo esc_html(implode(', ', $data['items'])); ?>
                </div>
                <?php if (!empty($data['notes'])): ?>
                    <div class="products-notes">
                        Catatan: <?php echo esc_html($data['notes']); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- html2pdf.js library for PDF generation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        // PDF dimensions
        // Width: 104mm (4.09 inches)
        // Max Height: 2286mm (90 inches) - auto based on content
        var PDF_WIDTH_MM = 104;
        var PDF_MAX_HEIGHT_MM = 2286;

        function downloadPDF() {
            var btn = document.getElementById('download-pdf-btn');
            var statusText = document.getElementById('status-text');
            var element = document.querySelector('.slip-container');

            // Disable button and show loading
            btn.disabled = true;
            btn.textContent = '<?php _e('Generating PDF...', 'agenwebsite-shipping'); ?>';
            statusText.textContent = '<?php _e('Please wait...', 'agenwebsite-shipping'); ?>';

            // Add pdf-mode class for clean PDF output
            element.classList.add('pdf-mode');

            // Calculate content height in mm for proper PDF sizing
            var elementHeight = element.offsetHeight;
            var elementWidth = element.offsetWidth;
            var mmPerPx = PDF_WIDTH_MM / elementWidth;
            var contentHeightMm = Math.ceil(elementHeight * mmPerPx) + 2; // +2mm padding

            // Ensure we don't exceed max height
            if (contentHeightMm > PDF_MAX_HEIGHT_MM) {
                contentHeightMm = PDF_MAX_HEIGHT_MM;
            }

            // PDF options with calculated height
            var opt = {
                margin: 0,
                filename: 'packing-slip-<?php echo esc_js($data['order_number']); ?>-<?php echo esc_js($data['tracking_number']); ?>.pdf',
                image: { type: 'jpeg', quality: 1 },
                html2canvas: {
                    scale: 3,
                    useCORS: true,
                    letterRendering: true,
                    logging: false
                },
                jsPDF: {
                    unit: 'mm',
                    format: [PDF_WIDTH_MM, contentHeightMm],
                    orientation: 'portrait'
                },
                pagebreak: { mode: 'avoid-all' }
            };

            // Generate PDF
            html2pdf().set(opt).from(element).save().then(function() {
                // Remove pdf-mode class
                element.classList.remove('pdf-mode');
                // Reset button
                btn.disabled = false;
                btn.textContent = '<?php _e('Download Packing Slip', 'agenwebsite-shipping'); ?>';
                statusText.textContent = '<?php echo sprintf(esc_js(__('Order #%s', 'agenwebsite-shipping')), esc_js($data['order_number'])); ?>';
            }).catch(function(error) {
                console.error('PDF generation error:', error);
                element.classList.remove('pdf-mode');
                btn.disabled = false;
                btn.textContent = '<?php _e('Download Packing Slip', 'agenwebsite-shipping'); ?>';
                statusText.textContent = '<?php _e('Error generating PDF. Please try again.', 'agenwebsite-shipping'); ?>';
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
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Packing_Slip();
