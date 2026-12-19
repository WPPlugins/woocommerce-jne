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
        $subdistrict = $explode_field_city[2] ?? '';

        $enabler = $options['enable'] ?? 'yes';
        $couriers = [];
        if ($enabler == 'yes') {
            $couriers = $options['courier'] ?? [];
        }

        // Instant couriers are PRO/trial only (locked on free and lite).
        if (aw_shipping_instant_active($options)) {
            // Only add instant couriers if today is an operational day (Jadwal Operasional)
            if (aw_shipping_is_instant_operational_today($options)) {
                $couriers = array_merge($couriers, $options['courier_instant'] ?? []);
            }
        }
        $couriers = array_unique($couriers);

        $total_weight = aw_shipping_calculate_weight($package['contents']);
        $dimensions = aw_shipping_calculate_dimensions($package['contents']);

        $method = $is_blocks_checkout ? 'zipcode' : '';

        // Buyer pays COD: only "Layanan yang boleh COD" are offered, and the quote
        // carries is_cod (AWShipping_COD_Services). The flag comes from the package, so
        // it is part of WooCommerce's package hash.
        $is_cod = !empty($package['aw_shipping_is_cod']);
        $cod_extra = array();
        if ($is_cod) {
            $cod_price = isset($package['contents_cost']) ? (float) $package['contents_cost'] : 0;
            if ($cod_price <= 0 && function_exists('WC') && WC()->cart) {
                $cod_price = (float) WC()->cart->get_subtotal();
            }
            $cod_extra = array('is_cod' => true, 'cod_price' => $cod_price);
        }

        $api_cost = [];
        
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

        // Tarif Custom is PRO/trial only (locked on free and lite, and when no license is stored).
        if (aw_shipping_feature_allowed('custom_tarif') && $country == 'ID' && !empty($state)) {
            $custom_tariff_obj = new AWShipping_Custom_Tariff();
            $custom_tariff = $custom_tariff_obj->get_tariff_by_destination($state, $city, $district, $cart_product_ids);

            if ($custom_tariff) {
                // Use custom tariff rates. Per-kg tariffs limited to products are weighed
                // on those products only.
                $tariff_weight = $custom_tariff_obj->get_tariff_weight($custom_tariff, $package['contents'] ?? array(), $total_weight);
                $custom_rates = $custom_tariff_obj->calculate_shipping_cost($custom_tariff, $tariff_weight);
                $api_cost = array_merge($api_cost, $custom_rates);
            }
        }
        
        if ($country == 'ID' && (( !empty($city) && !empty($district) ) || !empty($zipcode))) {
            $api_cost_domestic = aw_shipping_get_costs($state, $city, $district, $zipcode, $total_weight, $couriers, $customer_lat, $method, $dimensions['length'], $dimensions['width'], $dimensions['height'], $subdistrict, $cod_extra);
            // That rate call can switch an expired PRO key to the store's Free key
            // (AWShipping_License_Fallback). Tarif Custom rates added above no longer apply.
            if (!empty($api_cost) && !aw_shipping_feature_allowed('custom_tarif')) {
                $api_cost = [];
            }
            if (!empty($api_cost_domestic)) {
                $api_cost = array_merge($api_cost, $api_cost_domestic);
            }
        }

        // International rates are PRO/trial only (locked on free and lite).
        if (aw_shipping_international_active($options) && $country != 'ID') {
            $couriers_international = $options['courier_international'] ?? [];
            $api_cost_international = aw_shipping_get_costs_international($country, $total_weight, $couriers_international);

            if (!empty($api_cost_international)) {
                $api_cost = array_merge($api_cost, $api_cost_international);
            }
        }

        if ($is_cod && !empty($api_cost) && class_exists('AWShipping_COD_Services')) {
            $api_cost = array_values(array_filter($api_cost, function ($line) use ($options) {
                return AWShipping_COD_Services::is_allowed($line['service_id'] ?? '', $line['courier'] ?? '', $options);
            }));
        }

        if (empty($api_cost)) return false;

        // Apply shipping subsidies (PRO feature). The discount is baked into each courier's
        // rate cost (capped at that courier's own price), so a cheaper courier can never go
        // negative. Subsidies are resolved per-courier so different couriers can have
        // different rules (e.g. JNE free, J&T -Rp5.000).
        $shipping_subsidy_obj = null;
        $subsidies = array();

        // Subsidi Ongkir is PRO/trial only (locked on free and lite, and when no license is stored).
        if (aw_shipping_feature_allowed('subsidi_ongkir') && $country == 'ID' && !empty($state)) {
            // Cart subtotal (ex tax) for the per-subsidy minimum-order gate. Prefer the
            // package's contents_cost (post-coupon, pre-shipping/tax — same basis WooCommerce's
            // Free Shipping minimum uses); fall back to the cart subtotal if unavailable.
            $cart_subtotal = isset($package['contents_cost']) ? (float) $package['contents_cost'] : 0;
            if ($cart_subtotal <= 0 && function_exists('WC') && WC()->cart) {
                $cart_subtotal = (float) WC()->cart->get_subtotal();
            }

            $shipping_subsidy_obj = new AWShipping_Shipping_Subsidy();
            $subsidies = $shipping_subsidy_obj->get_subsidies_by_destination($state, $city, $district, $cart_product_ids, $cart_subtotal);
        }

        foreach ($api_cost as $line) {
            // Numbers only from here on: PHP 8 fatals on '' - 0 (see aw_shipping_to_number()).
            $original_price = aw_shipping_to_number($line['price'] ?? null, null);
            if ($original_price === null) {
                continue;
            }
            $discounted_price = isset($line['discounted_price']) ? aw_shipping_to_number($line['discounted_price'], $original_price) : $original_price;
            $api_discount = isset($line['discount']) ? aw_shipping_to_number($line['discount']) : 0;
            $discount_preview = isset($line['discount_preview']) ? aw_shipping_to_number($line['discount_preview']) : 0;

            // Resolve the subsidy targeting this courier and bake it into the rate cost.
            // calculate_discount() caps the discount at the (post-API) cost, so cost never < 0.
            $subsidy_discount_amount = 0;
            $subsidy_is_free = 0;
            $subsidy_name = null;
            if (!empty($subsidies) && $shipping_subsidy_obj) {
                $line_subsidy = $shipping_subsidy_obj->get_subsidy_for_courier($subsidies, isset($line['courier']) ? $line['courier'] : '');
                if ($line_subsidy) {
                    $subsidy_discount_amount = $shipping_subsidy_obj->calculate_discount($line_subsidy, $discounted_price);
                    $subsidy_is_free = !empty($line_subsidy['is_free_shipping']) ? 1 : 0;
                    $subsidy_name = $line_subsidy['name'] ?? '';
                }
            }

            $final_cost = max(0, $discounted_price - $subsidy_discount_amount);

            $etd = isset($line['etd']) && !empty($line['etd']) ? ' (' . $line['etd'] . ')' : '';
            $label = $line['label'] . $etd;

            $rate = apply_filters('woocommerce_agenwebsite_tarif', array(
                'id' => $this->id . '_' . $line['service_id'],
                'label' => $label,
                'cost' => $final_cost, // API discount + subsidy baked in (capped at courier price)
                'meta_data' => array_merge($line, array(
                    'original_price' => $original_price,
                    'api_discount' => $api_discount,
                    'discount_preview' => $discount_preview,
                    'discount_amount' => $subsidy_discount_amount,
                    'subsidy_is_free' => $subsidy_is_free,
                    'subsidy_applied' => $subsidy_discount_amount > 0 ? $subsidy_name : null
                ))
            ));

            $this->add_rate($rate);
        }

        return true;
    }

}
