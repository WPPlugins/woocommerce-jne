<?php
/**
 * AgenWebsite Shipping - Function Shipping
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

function aw_shipping_options()
{
    return get_option('aw_shipping_settings', []);
}

function aw_shipping_license()
{
    $options = aw_shipping_options();
    return isset($options['license']) ? $options['license'] : '';
}

function aw_shipping_validate_license($post_options)
{
    $license = isset($post_options['license']) ? $post_options['license'] : '';
    if (empty($license)) {
        return false;
    }
    $api = new AWShipping_Api();

    $body = [
        'license' => $license,
        'kota' => $post_options['origin'],
        'kodepos' => $post_options['zipcode'],
    ];

    $response = $api->remote_post('license', [], $body);

    return [
        'message' => $response['message'],
        'success' => $response['status'] == 'success' ? true : false,
        'result' => $response['result']
    ];
}

function aw_shipping_validate_get_license()
{
    return get_option('aw_shipping_license', '');
}

/**
 * Get the current license type string
 *
 * @return string License type ('free', 'lite', 'trial', 'exclusive', etc.)
 */
function aw_shipping_get_license_type()
{
    $validation = aw_shipping_validate_get_license();
    if (empty($validation) || !is_array($validation) || !isset($validation['type'])) {
        return 'free';
    }
    return $validation['type'];
}

/**
 * Check if user has a free license (or no license)
 *
 * @return bool
 */
function aw_shipping_is_free_license()
{
    $type = aw_shipping_get_license_type();
    return empty($type) || $type === 'free';
}

/**
 * Check if user has a lite license
 *
 * @return bool
 */
function aw_shipping_is_lite_license()
{
    return aw_shipping_get_license_type() === 'lite';
}

/**
 * Check if user has courier limit (free and lite = 1 courier max)
 *
 * @return bool
 */
function aw_shipping_has_courier_limit()
{
    return aw_shipping_is_free_license() || aw_shipping_is_lite_license();
}

/**
 * Check if a specific settings tab is restricted for the current license
 *
 * Free  → all premium tabs restricted
 * Lite  → only international, instant, cod_fee, custom_tarif, subsidi_ongkir restricted
 * Paid  → nothing restricted
 *
 * @param string $tab Tab identifier
 * @return bool True if the tab is restricted
 */
function aw_shipping_is_tab_restricted($tab)
{
    $type = aw_shipping_get_license_type();

    // Paid users (trial, exclusive, etc.) have no restrictions
    if (!in_array($type, ['free', 'lite', ''], true)) {
        return false;
    }

    // Tabs restricted for BOTH free and lite
    $lite_restricted_tabs = [
        'international',
        'instant',
        'cod_fee',
        'custom_tarif',
        'subsidi_ongkir',
    ];

    // Free users: all premium tabs restricted
    if (aw_shipping_is_free_license()) {
        $free_restricted_tabs = array_merge($lite_restricted_tabs, [
            'insurance',
            'check_ongkir',
            'tracking',
            'customize_checkout',
        ]);
        return in_array($tab, $free_restricted_tabs, true);
    }

    // Lite users: only specific tabs restricted
    if (aw_shipping_is_lite_license()) {
        return in_array($tab, $lite_restricted_tabs, true);
    }

    return false;
}

function aw_shipping_data($type)
{
    // Map courier types to API categories
    $courier_category_map = [
        'couriers' => 'domestic',
        'courier-instant' => 'instant',
        'courier-international' => 'international',
    ];

    // Map service types to API categories
    $service_category_map = [
        'services' => 'domestic',
        'services-instant' => 'instant',
        'services-international' => 'international',
    ];

    // For courier types, try to fetch from API first
    if (isset($courier_category_map[$type])) {
        $category = $courier_category_map[$type];
        $cache_key = 'aw_shipping_couriers_' . $category;

        // Check transient cache first (24h TTL)
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        // Fetch from API
        $api = new AWShipping_Api();
        $response = $api->remote_post('couriers', [], ['category' => $category]);

        if ($response['status'] === 'success' && !empty($response['result'])) {
            set_transient($cache_key, $response['result'], DAY_IN_SECONDS);
            return $response['result'];
        }

        // Fallback to static JSON if API fails
        $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
        if (file_exists($file)) {
            return json_decode(file_get_contents($file), true);
        }

        return [];
    }

    // For service types, try to fetch from API first
    if (isset($service_category_map[$type])) {
        $category = $service_category_map[$type];
        $cache_key = 'aw_shipping_services_' . $category;

        // Check transient cache first (24h TTL)
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        // Fetch from API
        $api = new AWShipping_Api();
        $response = $api->remote_post('services', [], ['category' => $category]);

        if ($response['status'] === 'success' && !empty($response['result'])) {
            set_transient($cache_key, $response['result'], DAY_IN_SECONDS);
            return $response['result'];
        }

        // Fallback to static JSON if API fails
        $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
        if (file_exists($file)) {
            return json_decode(file_get_contents($file), true);
        }

        return [];
    }

    // Original behavior for other types (origins, lang)
    $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return [];
}

/**
 * Clear services cache for all categories
 * Call this when services need to be refreshed from API
 */
function aw_shipping_clear_services_cache()
{
    delete_transient('aw_shipping_services_domestic');
    delete_transient('aw_shipping_services_instant');
    delete_transient('aw_shipping_services_international');
}

/**
 * Clear couriers cache for all categories
 * Call this when couriers need to be refreshed from API
 */
function aw_shipping_clear_couriers_cache()
{
    delete_transient('aw_shipping_couriers_domestic');
    delete_transient('aw_shipping_couriers_instant');
    delete_transient('aw_shipping_couriers_international');
}

function aw_shipping_help_tip($tip, $float = 'none')
{
    return '<img class="help_tip" data-tip="' . $tip . '" src="' . aw_shipping_plugin_url() . '/assets/images/help.png" height="16" width="16" style="float:' . $float . ';" />';
}

function aw_shipping_convert_date($date, $format)
{
    date_default_timezone_set('Asia/Jakarta');

    return date($format, strtotime($date));
}

function aw_shipping_calculate_weight($products = NULL)
{
    $output = array();
    $return = 'int';
    $weight = 0;
    $weight_unit = get_option('woocommerce_weight_unit');
    $settings = aw_shipping_options();

    if (is_null($products)) {
        $return = 'array';
        $default_weight = $settings['default_weight'] ?? 1;
        $products = WC()->cart->get_cart();
    } else {
        $default_weight = $settings['default_weight'] ?? 1;
    }

    if ($weight_unit == 'g')
        $default_weight = $default_weight * 1000;

    if (is_array($products)) {
        foreach ($products as $item_id => $item) {
            $product = $item['data'];

            if ($product->is_downloadable() == false && $product->is_virtual() == false) {
                $product_weight = $product->get_weight() ? $product->get_weight() : $default_weight;
                $product_weight = ($product_weight == 0) ? $default_weight : $product_weight;
                $product_weight = $product_weight * $item['quantity'];

                // Change product weight to kilograms
                if ($weight_unit == 'g')
                    $product_weight = $product_weight / 1000;

                $weight += $product_weight;
            }
        }
    } else {
        $product = $products;

        if ($product->is_downloadable() == false && $product->is_virtual() == false) {
            $product_weight = $product->get_weight() ? $product->get_weight() : $default_weight;
            $product_weight = ($product_weight == 0) ? $default_weight : $product_weight;

            // Change product weight to kilograms
            if ($weight_unit == 'g')
                $product_weight = $product_weight / 1000;

            $weight += $product_weight;
        }
    }

    $weight = number_format((float)$weight, 2, '.', '');
    $weight = ($weight <= 0 ? 1 : $weight);

    $output['weight'] = $weight;
    return ($return == 'array') ? $output : $weight;
}

function aw_shipping_calculate_dimensions($products)
{
    $length = 0;
    $width = 0;
    $height = 0;

    $dimension_unit = get_option('woocommerce_dimension_unit');

    $multipliers = array(
        'mm' => 0.1,
        'cm' => 1,
        'm'  => 100,
        'in' => 2.54,
        'yd' => 91.44,
    );
    $multiplier = isset($multipliers[$dimension_unit]) ? $multipliers[$dimension_unit] : 1;

    if (is_array($products)) {
        foreach ($products as $item_id => $item) {
            $product = $item['data'];

            if ($product->is_downloadable() || $product->is_virtual()) {
                continue;
            }

            $qty = isset($item['quantity']) ? $item['quantity'] : 1;

            $item_length = $product->get_length() ? floatval($product->get_length()) * $multiplier : 10;
            $item_width = $product->get_width() ? floatval($product->get_width()) * $multiplier : 10;
            $item_height = $product->get_height() ? floatval($product->get_height()) * $multiplier : 5;

            if ($item_length > $length) {
                $length = $item_length;
            }
            if ($item_width > $width) {
                $width = $item_width;
            }
            $height += $item_height * $qty;
        }
    }

    if ($length <= 0) $length = 10;
    if ($width <= 0) $width = 10;
    if ($height <= 0) $height = 5;

    return array(
        'length' => round($length, 1),
        'width'  => round($width, 1),
        'height' => round($height, 1),
    );
}

function aw_shipping_get_costs($state, $city, $district, $zipcode, $weight, $courier, $customer_lat = '', $method = 'origin', $length = 0, $width = 0, $height = 0)
{
    $output = [];

    if (empty($courier)) return false;

    $options = aw_shipping_options();
    $list_courier = implode("|", $courier);
    $province = strlen($state) <= 2 ? aw_shipping_get_provinsi_name($state) : $state;
    $params = array(
        'province' => $province,
        'city' => $city,
        'district' => $district,
        'zipcode' => $zipcode,
        'weight' => $weight,
        'courier' => $list_courier,
        'method' => $method,
        'origin' => $options['origin'] ?? '',
        'origin_zipcode' => $options['zipcode'] ?? '',
        'length' => $length,
        'width' => $width,
        'height' => $height,
    );

    $services = $options['services'] ?? [];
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

        // Only add instant services if today is not an excluded day
        if (!in_array($current_day, $excluded_days, true)) {
            $origin_latlng = $options['position_latitude'] . ',' . $options['position_longitude'];
            $params['origin_latlng'] = $origin_latlng;
            $params['latlng'] = $customer_lat;

            $services_instant = $options['services_instant'] ?? [];
            $services = array_merge($services, $services_instant);
        }
    }

    $currency_converter_enable = $options['currency_converter_enable'] ?? 'no';
    if($currency_converter_enable == 'yes') {
        $params['currency'] = get_woocommerce_currency();
    }

    // get data from API
    $api = new AWShipping_Api();
    $response = $api->remote_post('price', [], $params);

    // validate response status
    if ($response['status'] != 'error') {
        $tarif = $response['result'];

        foreach ($services as $service) {
            $service_courier = $service['courier'];
            if (!in_array($service_courier, $courier)) continue;

            $service_id = strtolower(trim($service['courier_id']));
            $service_name = $service['name'];
            $service_enable = $service['enable'] ?? 0;
            $service_extra_cost = $service['extra_cost'];

            if ($service_enable) {
                $service_api = [];
                foreach ($tarif as $line) {
                    if ($line['service'] == $service_id) {
                        $service_api = $line;
                        break;
                    }
                }
                if (!empty($service_api)) {
                    $cost = $service_api['price'] + $service_extra_cost;
                    $etd = $service_api['etd'];

                    $output[] = [
                        'courier' => $service_courier,
                        'service_id' => $service_id,
                        'label' => $service_name,
                        'price' => $cost,
                        'etd' => $etd
                    ];
                }
            }
        }
    }

    return $output;
}

function aw_shipping_get_costs_international($country, $weight, $courier)
{
    $output = [];

    if (empty($courier)) return false;

    $options = aw_shipping_options();
    $list_courier = implode("|", $courier);
    $params = array(
        'country' => $country,
        'weight' => $weight,
        'courier' => $list_courier,
        'origin' => $options['origin'] ?? '',
        'origin_zipcode' => $options['zipcode'] ?? '',
    );

    $currency_converter_enable = $options['currency_converter_enable'] ?? 'no';
    if($currency_converter_enable == 'yes') {
        $params['currency'] = get_woocommerce_currency();
    }

    // get data from API
    $api = new AWShipping_Api();
    $response = $api->remote_post('price-international', [], $params);

    $options = aw_shipping_options();
    $services = $options['services_international'] ?? [];

    // validate response status
    if ($response['status'] != 'error') {
        $tarif = $response['result'];

        foreach ($services as $service) {
            $service_courier = $service['courier'];
            if (!in_array($service_courier, $courier)) continue;

            $service_id = strtolower(trim($service['courier_id']));
            $service_name = $service['name'];
            $service_enable = $service['enable'] ?? 0;
            $service_extra_cost = $service['extra_cost'];

            if ($service_enable) {
                $service_api = [];
                foreach ($tarif as $line) {
                    if ($line['service'] == $service_id) {
                        $service_api = $line;
                        break;
                    }
                }
                if (!empty($service_api)) {
                    $cost = $service_api['price'] + $service_extra_cost;
                    $etd = $service_api['etd'];

                    $output[] = [
                        'courier' => $service_courier,
                        'service_id' => $service_id,
                        'label' => $service_name,
                        'price' => $cost,
                        'etd' => $etd
                    ];
                }
            }
        }
    }

    return $output;
}

function aw_shipping_get_provinsi_name($id)
{
    $provinsi = '';
    $states = WC()->countries->get_states('ID');

    foreach ($states as $id_provinsi => $nama_provinsi) {
        if ($id_provinsi == $id) {
            $provinsi = $nama_provinsi;
        }
    }

    return $provinsi;
}