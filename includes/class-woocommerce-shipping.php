<?php
/**
 * AgenWebsite Shipping - WooCommerce Frontend
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

class AWShipping_Main extends WC_Shipping_Method
{
    /**
     * Static flag to ensure order tracker hook is only registered once
     *
     * @var bool
     * @since 2.3.5
     */
    private static $order_tracker_initialized = false;

    /**
     * Constructor
     *
     * @access public
     * @return void
     * @since 1.0.0
     **/
    public function __construct()
    {
        parent::__construct();

        $this->id = 'agenwebsite_shipping';
        $this->method_title = __('AgenWebsite Shipping', 'agenwebsite-shipping');
        $this->method_description = __('Plugin AgenWebsite Shipping mengintegrasikan ongkos kirim dengan total belanja pelanggan Anda.', 'agenwebsite-shipping');

        $this->init();
        $this->init_order_placement();
    }

    /**
     * Init function.
     */
    public function init()
    {
    }

    /**
     * Initialize order tracker (only once)
     *
     * @return void
     * @since 2.3.5
     */
    private function init_order_placement()
    {
        if (self::$order_tracker_initialized) {
            return;
        }

        add_action('woocommerce_checkout_order_processed', [$this, 'order_validation'], 10, 3);
        self::$order_tracker_initialized = true;
    }

    /**
     * Track order placement when using AgenWebsite shipping
     *
     * @param int $order_id Order ID
     * @param array $posted_data Posted data from checkout
     * @param WC_Order $order Order object
     * @return void
     * @since 2.3.5
     */
    public function order_validation($order_id, $posted_data, $order)
    {
        // Check if order uses AgenWebsite shipping
        $shipping_methods = $order->get_shipping_methods();
        $uses_aw_shipping = false;
        $selected_courier = '';

        foreach ($shipping_methods as $method) {
            $method_id = $method->get_method_id();
            if (in_array($method_id, ['agenwebsite_shipping', 'agenwebsite_shipping_zone'])) {
                $uses_aw_shipping = true;
                // Get courier from method meta
                $meta_data = $method->get_meta_data();
                foreach ($meta_data as $meta) {
                    $data = $meta->get_data();
                    if (isset($data['key']) && $data['key'] === 'courier') {
                        $selected_courier = $data['value'] ?? '';
                        break;
                    }
                }
                break;
            }
        }

        if (!$uses_aw_shipping) {
            return;
        }

        // Send tracking event (fire-and-forget)
        $this->send_order_event($order, $selected_courier);
    }

    /**
     * Send order event to API
     *
     * @param WC_Order $order Order object
     * @param string $courier Selected courier
     * @return void
     * @since 2.3.5
     */
    private function send_order_event($order, $courier = '')
    {
        $license = aw_shipping_license();

        // Skip if no license
        if (empty($license)) {
            return;
        }

        // Get shipping destination from order
        $country = $order->get_shipping_country();
        $state = $order->get_shipping_state();
        $city_field = $order->get_shipping_city();
        $zipcode = $order->get_shipping_postcode();

        // Parse city and district (same format as calculate_shipping)
        $explode_field_city = explode(', ', $city_field);
        $city = $explode_field_city[0] ?? '';
        $district = $explode_field_city[1] ?? '';

        // Calculate total weight from order items
        $total_weight = 0;
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $item_weight = (float) $product->get_weight();
                $quantity = $item->get_quantity();
                $total_weight += $item_weight * $quantity;
            }
        }

        // Convert weight to grams if needed (same as aw_shipping_calculate_weight)
        $options = aw_shipping_options();
        $weight_unit = get_option('woocommerce_weight_unit', 'kg');
        if ($weight_unit === 'kg') {
            $total_weight = $total_weight * 1000; // Convert to grams
        }

        // Apply default weight if zero
        if ($total_weight <= 0) {
            $default_weight = $options['default_weight'] ?? 1000;
            $total_weight = (float) $default_weight;
        }

        // Request body with actual destination data
        $body = [
            'license' => $license,
            'product' => 'agenwebsite-shipping',
            'event_source' => 'order_placed',
            'country' => $country,
            'province' => $state,
            'city' => $city,
            'district' => $district,
            'zipcode' => $zipcode,
            'weight' => $total_weight,
            'courier' => $courier,
        ];

        // Fire-and-forget with short timeout
        wp_remote_post(AW_SHIPPING_API_URL . '/shipping/price', [
            'timeout' => 1,
            'blocking' => false,
            'body' => $body
        ]);
    }

    public function calculate_shipping($package = array())
    {
        // Skip during add-to-cart AJAX — no shipping display needed, avoids unnecessary API call
        if (wp_doing_ajax()) {
            $wc_ajax = isset($_GET['wc-ajax']) ? sanitize_text_field(wp_unslash($_GET['wc-ajax'])) : '';
            if ($wc_ajax === 'add_to_cart') {
                return;
            }
        }

        // Detect if request comes from WooCommerce Blocks (Store API)
        $is_blocks_checkout = false;
        if (
            (defined('REST_REQUEST') && REST_REQUEST && isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/wc/store/') !== false) ||
            (isset($_SERVER['HTTP_X_WC_STORE_API_NONCE']))
        ) {
            $is_blocks_checkout = true;
        }

        $options = aw_shipping_options();

        $country = WC()->customer->get_shipping_country();
        $state = WC()->customer->get_shipping_state();
        $city = WC()->customer->get_shipping_city();
        $zipcode = WC()->customer->get_shipping_postcode();

        $customer_id = WC()->session->get_customer_id();
        $customer_lat = WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id) ?? "";

        $explode_field_city = explode(', ', $city);
        $city = $explode_field_city[0] ?? '';
        $district = $explode_field_city[1] ?? '';

        $enabler = $options['enable'] ?? 'yes';
        $couriers = [];
        if ($enabler == 'yes') {
            $couriers = $options['courier'] ?? [];
        }

        $instant_enable = $options['instant_enable'] ?? 'no';
        if ($instant_enable == 'yes') {
            // Check if today is an excluded day for instant shipping
            $excluded_days = $options['instant_excluded_days'] ?? [];
            if (!empty($excluded_days) && is_array($excluded_days)) {
                $excluded_days = array_map('intval', $excluded_days);
            } else {
                $excluded_days = [];
            }

            // Get current day in Asia/Jakarta timezone (0=Sunday, 6=Saturday)
            $current_day = (int) (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('w');

            // Only add instant couriers if today is not an excluded day
            if (!in_array($current_day, $excluded_days, true)) {
                $couriers = array_merge($couriers, $options['courier_instant'] ?? []);
            }
        }
        $couriers = array_unique($couriers);

        $total_weight = aw_shipping_calculate_weight($package['contents']);
        $dimensions = aw_shipping_calculate_dimensions($package['contents']);

        $method = $is_blocks_checkout ? 'zipcode' : '';

        $api_cost = [];
        
        // Check for custom tariffs first (PRO feature)
        $validation = aw_shipping_validate_get_license();

        // Get cart product IDs for product-specific tariffs/subsidies
        $cart_product_ids = array();
        if (!empty($package['contents'])) {
            foreach ($package['contents'] as $item) {
                $product_id = $item['product_id'];
                // For variations, use the parent product ID
                if (!empty($item['variation_id'])) {
                    $variation = wc_get_product($item['variation_id']);
                    if ($variation) {
                        $product_id = $variation->get_parent_id();
                    }
                }
                $cart_product_ids[] = $product_id;
            }
            $cart_product_ids = array_unique($cart_product_ids);
        }

        if (($validation['type'] ?? '') !== 'free' && $country == 'ID' && !empty($state)) {
            $custom_tariff_obj = new AWShipping_Custom_Tariff();
            $custom_tariff = $custom_tariff_obj->get_tariff_by_destination($state, $city, $district, $cart_product_ids);

            if ($custom_tariff) {
                // Use custom tariff rates
                $custom_rates = $custom_tariff_obj->calculate_shipping_cost($custom_tariff, $total_weight);
                $api_cost = array_merge($api_cost, $custom_rates);
            }
        }
        
        if ($country == 'ID' && (( !empty($city) && !empty($district) ) || !empty($zipcode))) {
            $api_cost_domestic = aw_shipping_get_costs($state, $city, $district, $zipcode, $total_weight, $couriers, $customer_lat, $method, $dimensions['length'], $dimensions['width'], $dimensions['height']);
            if (!empty($api_cost_domestic)) {
                $api_cost = array_merge($api_cost, $api_cost_domestic);
            }
        }

        if (($options['international_enable'] ?? 'no') == 'yes' && $country != 'ID') {
            $couriers_international = $options['courier_international'] ?? [];
            $api_cost_international = aw_shipping_get_costs_international($country, $total_weight, $couriers_international);

            if (!empty($api_cost_international)) {
                $api_cost = array_merge($api_cost, $api_cost_international);
            }
        }

        if (empty($api_cost)) return false;

        // Apply shipping subsidies (PRO feature)
        $shipping_subsidy_obj = null;
        $subsidy = null;
        $max_discount_amount = 0;
        $subsidy_name = '';

        if (($validation['type'] ?? '') !== 'free' && $country == 'ID' && !empty($state)) {
            $shipping_subsidy_obj = new AWShipping_Shipping_Subsidy();
            $subsidy = $shipping_subsidy_obj->get_subsidy_by_destination($state, $city, $district, $cart_product_ids);
        }

        foreach ($api_cost as $line) {
            $original_price = $line['price'];
            $discounted_price = isset($line['discounted_price']) ? $line['discounted_price'] : $original_price;
            $api_discount = isset($line['discount']) ? $line['discount'] : 0;
            $discount_preview = isset($line['discount_preview']) ? $line['discount_preview'] : 0;

            // Calculate potential subsidy discount for session storage (but don't apply to rate)
            $subsidy_discount_amount = 0;
            if ($subsidy && $shipping_subsidy_obj) {
                $subsidy_discount_amount = $shipping_subsidy_obj->calculate_discount($subsidy, $original_price);

                // Track maximum discount for session storage
                if ($subsidy_discount_amount > $max_discount_amount) {
                    $max_discount_amount = $subsidy_discount_amount;
                    $subsidy_name = $subsidy['name'] ?? '';
                }
            }

            $etd = isset($line['etd']) && !empty($line['etd']) ? ' (' . $line['etd'] . ')' : '';
            $label = $line['label'] . $etd;

            $rate = apply_filters('woocommerce_agenwebsite_tarif', array(
                'id' => $this->id . '_' . $line['service_id'],
                'label' => $label,
                'cost' => $discounted_price, // Paid users get reduced cost via API discount
                'meta_data' => array_merge($line, array(
                    'original_price' => $original_price,
                    'api_discount' => $api_discount,
                    'discount_preview' => $discount_preview,
                    'discount_amount' => $subsidy_discount_amount,
                    'subsidy_applied' => $subsidy_discount_amount > 0 ? $subsidy['name'] : null
                ))
            ));

            $this->add_rate($rate);
        }
        
        // Store shipping subsidy info in session for separate display
        if (WC()->session) {
            if ($max_discount_amount > 0) {
                WC()->session->set('aw_shipping_subsidy_discount', $max_discount_amount);
                WC()->session->set('aw_shipping_subsidy_name', $subsidy_name);
            } else {
                WC()->session->__unset('aw_shipping_subsidy_discount');
                WC()->session->__unset('aw_shipping_subsidy_name');
            }
        }

        return true;
    }

}
