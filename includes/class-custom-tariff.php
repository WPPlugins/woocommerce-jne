<?php
/**
 * AgenWebsite Shipping - Custom Tariff
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Custom_Tariff')) :

    class AWShipping_Custom_Tariff
    {
        /**
         * Table name
         */
        private $table_name;

        /**
         * Constructor
         *
         * @return void
         * @since 2.2.0
         */
        public function __construct()
        {
            global $wpdb;
            $this->table_name = $wpdb->prefix . 'awshipping_custom_tariffs';
        }

        /**
         * Get all custom tariffs
         *
         * @return array
         * @since 2.2.0
         */
        public function get_all_tariffs($args = array())
        {
            global $wpdb;
            
            $defaults = array(
                'status' => null,
                'orderby' => 'id',
                'order' => 'DESC',
                'limit' => -1,
                'offset' => 0
            );
            
            $args = wp_parse_args($args, $defaults);
            
            $where = array();
            if ($args['status'] !== null) {
                $where[] = $wpdb->prepare("status = %d", $args['status']);
            }
            
            $where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
            $order_clause = sprintf("ORDER BY %s %s", $args['orderby'], $args['order']);
            $limit_clause = $args['limit'] > 0 ? $wpdb->prepare("LIMIT %d OFFSET %d", $args['limit'], $args['offset']) : '';
            
            $sql = "SELECT * FROM {$this->table_name} {$where_clause} {$order_clause} {$limit_clause}";
            
            $results = $wpdb->get_results($sql, ARRAY_A);
            
            // Decode JSON fields
            foreach ($results as &$result) {
                $result['shipping_cost'] = json_decode($result['shipping_cost'], true);
                // Decode district if it's JSON
                if (!empty($result['district']) && $this->is_json($result['district'])) {
                    $result['district'] = json_decode($result['district'], true);
                }
                // Decode products if it's JSON
                if (!empty($result['products']) && $this->is_json($result['products'])) {
                    $result['products'] = json_decode($result['products'], true);
                } else {
                    $result['products'] = array();
                }
            }

            return $results;
        }

        /**
         * Get tariff by ID
         *
         * @param int $id
         * @return array|null
         * @since 2.2.0
         */
        public function get_tariff($id)
        {
            global $wpdb;

            $tariff = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$this->table_name} WHERE id = %d", $id),
                ARRAY_A
            );

            if ($tariff) {
                $tariff['shipping_cost'] = json_decode($tariff['shipping_cost'], true);
                // Decode district if it's JSON
                if (!empty($tariff['district']) && $this->is_json($tariff['district'])) {
                    $tariff['district'] = json_decode($tariff['district'], true);
                }
                // Decode products if it's JSON
                if (!empty($tariff['products']) && $this->is_json($tariff['products'])) {
                    $tariff['products'] = json_decode($tariff['products'], true);
                } else {
                    $tariff['products'] = array();
                }
            }

            return $tariff;
        }

        /**
         * Get tariff by destination
         *
         * @param string $province Province code (e.g., 'BB') or full name
         * @param string $city
         * @param string $district
         * @param array $cart_product_ids Product IDs in the cart (for product-specific tariffs)
         * @return array|null
         * @since 2.2.0
         */
        public function get_tariff_by_destination($province, $city = '', $district = '', $cart_product_ids = array())
        {
            global $wpdb;

            // Convert province ID to full name if needed
            $province_name = $province;
            if (!empty($province) && strlen($province) <= 3) {
                // It's likely a province ID (like 'BB', 'JK', etc.)
                $provinces = $this->get_provinces();
                if (isset($provinces[$province])) {
                    $province_name = $provinces[$province];
                }
            }

            // Simple WHERE conditions
            $where = array("status = 1");

            // Province check: exact match or empty (applies to all)
            if (!empty($province_name)) {
                $where[] = $wpdb->prepare("(province = %s OR province = '' OR province IS NULL)", $province_name);
            }

            // City check: exact match or empty (applies to all)
            if (!empty($city)) {
                $where[] = $wpdb->prepare("(city = %s OR city = '' OR city IS NULL)", $city);
            }

            // District check: in JSON array or empty (applies to all)
            if (!empty($district)) {
                $where[] = $wpdb->prepare("(district LIKE %s OR district = '' OR district IS NULL OR district = '[]')", '%"' . $district . '"%');
            }

            $where_clause = 'WHERE ' . implode(' AND ', $where);

            // Order by specificity: more specific fields first, also prioritize product-specific tariffs
            $sql = "SELECT * FROM {$this->table_name}
                    {$where_clause}
                    ORDER BY
                        (products != '' AND products IS NOT NULL AND products != '[]') DESC,
                        (province != '' AND province IS NOT NULL) DESC,
                        (city != '' AND city IS NOT NULL) DESC,
                        (district != '' AND district IS NOT NULL AND district != '[]') DESC,
                        id DESC";

            $tariffs = $wpdb->get_results($sql, ARRAY_A);

            // Loop through tariffs and find the first one that matches product criteria
            foreach ($tariffs as $tariff) {
                $tariff['shipping_cost'] = json_decode($tariff['shipping_cost'], true);
                // Decode district if it's JSON
                if (!empty($tariff['district']) && $this->is_json($tariff['district'])) {
                    $tariff['district'] = json_decode($tariff['district'], true);
                }
                // Decode products if it's JSON
                if (!empty($tariff['products']) && $this->is_json($tariff['products'])) {
                    $tariff['products'] = json_decode($tariff['products'], true);
                } else {
                    $tariff['products'] = array();
                }

                // Check product matching
                if (empty($tariff['products'])) {
                    // No products specified = applies to all products
                    return $tariff;
                }

                // If cart_product_ids provided, check if ANY product in cart matches
                if (!empty($cart_product_ids)) {
                    $matching_products = array_intersect($tariff['products'], $cart_product_ids);
                    if (!empty($matching_products)) {
                        return $tariff;
                    }
                }
            }

            return null;
        }

        /**
         * Add new tariff
         *
         * @param array $data
         * @return int|false
         * @since 2.2.0
         */
        public function add_tariff($data)
        {
            global $wpdb;
            
            // Validate required fields
            if (empty($data['name']) || empty($data['shipping_cost'])) {
                return false;
            }
            
            // Prepare shipping cost data
            $shipping_cost = is_array($data['shipping_cost']) ? json_encode($data['shipping_cost']) : $data['shipping_cost'];
            
            // Prepare district data (can be array or string)
            $district_data = '';
            if (!empty($data['district'])) {
                if (is_array($data['district'])) {
                    $district_data = json_encode(array_map('sanitize_text_field', $data['district']));
                } else {
                    $district_data = sanitize_text_field($data['district']);
                }
            }
            
            // Prepare products data
            $products_data = null;
            if (!empty($data['products'])) {
                if (is_array($data['products'])) {
                    $products_data = json_encode(array_map('intval', $data['products']));
                }
            }

            $insert_data = array(
                'name' => sanitize_text_field($data['name']),
                'province' => sanitize_text_field($data['province']),
                'city' => !empty($data['city']) ? sanitize_text_field($data['city']) : '',
                'district' => $district_data,
                'products' => $products_data,
                'shipping_cost' => $shipping_cost,
                'weight_multiplier' => isset($data['weight_multiplier']) ? intval($data['weight_multiplier']) : 0,
                'status' => isset($data['status']) ? intval($data['status']) : 1,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            );
            
            $result = $wpdb->insert($this->table_name, $insert_data);
            
            return $result ? $wpdb->insert_id : false;
        }

        /**
         * Update tariff
         *
         * @param int $id
         * @param array $data
         * @return bool
         * @since 2.2.0
         */
        public function update_tariff($id, $data)
        {
            global $wpdb;
            
            $update_data = array();
            
            if (isset($data['name'])) {
                $update_data['name'] = sanitize_text_field($data['name']);
            }
            
            if (isset($data['province'])) {
                $update_data['province'] = sanitize_text_field($data['province']);
            }
            
            if (isset($data['city'])) {
                $update_data['city'] = sanitize_text_field($data['city']);
            }
            
            if (isset($data['district'])) {
                if (is_array($data['district'])) {
                    $update_data['district'] = json_encode(array_map('sanitize_text_field', $data['district']));
                } else {
                    $update_data['district'] = sanitize_text_field($data['district']);
                }
            }

            if (array_key_exists('products', $data)) {
                if (!empty($data['products']) && is_array($data['products'])) {
                    $update_data['products'] = json_encode(array_map('intval', $data['products']));
                } else {
                    $update_data['products'] = null;
                }
            }

            if (isset($data['shipping_cost'])) {
                $shipping_cost = is_array($data['shipping_cost']) ? json_encode($data['shipping_cost']) : $data['shipping_cost'];
                $update_data['shipping_cost'] = $shipping_cost;
            }
            
            if (isset($data['weight_multiplier'])) {
                $update_data['weight_multiplier'] = intval($data['weight_multiplier']);
            }
            
            if (isset($data['status'])) {
                $update_data['status'] = intval($data['status']);
            }
            
            if (empty($update_data)) {
                return false;
            }
            
            $update_data['updated_at'] = current_time('mysql');
            
            $result = $wpdb->update(
                $this->table_name,
                $update_data,
                array('id' => $id)
            );
            
            return $result !== false;
        }

        /**
         * Delete tariff
         *
         * @param int $id
         * @return bool
         * @since 2.2.0
         */
        public function delete_tariff($id)
        {
            global $wpdb;
            
            $result = $wpdb->delete(
                $this->table_name,
                array('id' => $id)
            );
            
            return $result !== false;
        }

        /**
         * Toggle tariff status
         *
         * @param int $id
         * @return bool
         * @since 2.2.0
         */
        public function toggle_status($id)
        {
            global $wpdb;
            
            // Get current status
            $current_status = $wpdb->get_var(
                $wpdb->prepare("SELECT status FROM {$this->table_name} WHERE id = %d", $id)
            );
            
            if ($current_status === null) {
                return false;
            }
            
            // Toggle status
            $new_status = $current_status == 1 ? 0 : 1;
            
            return $this->update_tariff($id, array('status' => $new_status));
        }

        /**
         * Get provinces list from WooCommerce
         *
         * @return array
         * @since 2.2.0
         */
        public function get_provinces()
        {
            $countries = new WC_Countries();
            $states = $countries->get_states('ID');
            
            return $states ? $states : array();
        }

        /**
         * Check if string is valid JSON
         *
         * @param string $string
         * @return bool
         * @since 2.2.0
         */
        private function is_json($string)
        {
            json_decode($string);
            return json_last_error() === JSON_ERROR_NONE;
        }

        /**
         * Weight used by "Hitung per Kg" for a tariff
         *
         * A tariff limited to products charges per kg of those products only, so other
         * items in the same cart don't inflate its price. Tariffs without products use
         * the whole package weight.
         *
         * @param array $tariff
         * @param array $contents Package contents ($package['contents'])
         * @param float $package_weight Weight of the whole package (kg)
         * @return float
         */
        public function get_tariff_weight($tariff, $contents, $package_weight)
        {
            if (empty($tariff['products']) || empty($contents) || !is_array($contents)) {
                return $package_weight;
            }

            $tariff_products = array_map('intval', (array) $tariff['products']);
            $matched = array();

            foreach ($contents as $key => $item) {
                $product_id = $item['product_id'];
                // For variations, use the parent product ID (same as the cart product match)
                if (!empty($item['variation_id'])) {
                    $variation = wc_get_product($item['variation_id']);
                    if ($variation) {
                        $product_id = $variation->get_parent_id();
                    }
                }

                if (in_array((int) $product_id, $tariff_products, true)) {
                    $matched[$key] = $item;
                }
            }

            if (empty($matched)) {
                return $package_weight;
            }

            return aw_shipping_calculate_weight($matched);
        }

        /**
         * Calculate shipping cost from custom tariff
         *
         * @param array $tariff
         * @param float $weight
         * @return array
         * @since 2.2.0
         */
        public function calculate_shipping_cost($tariff, $weight = 1)
        {
            $rates = array();
            
            if (!$tariff || empty($tariff['shipping_cost'])) {
                return $rates;
            }
            
            // Calculate weight multiplier if enabled
            $weight_multiplier = 1;
            if (!empty($tariff['weight_multiplier']) && $tariff['weight_multiplier'] == 1) {
                // Round up weight (ceiling) - 1.1kg becomes 2kg, 1.3kg becomes 2kg
                $weight_multiplier = ceil($weight);
                // Minimum 1kg
                if ($weight_multiplier < 1) {
                    $weight_multiplier = 1;
                }
            }
            
            foreach ($tariff['shipping_cost'] as $service) {
                if (empty($service['name'])) {
                    continue;
                }

                // An empty/missing cost defaults to 0 (pickup in store, free delivery, etc.),
                // so tariffs saved without a cost still show up at checkout.
                $cost = $service['cost'] ?? '';
                $base_cost = is_numeric($cost) ? floatval($cost) : 0;
                
                // Apply weight multiplier
                $final_cost = $base_cost * $weight_multiplier;
                
                $rates[] = array(
                    'service_id' => 'custom_' . sanitize_title($service['name']) . '_' . $tariff['id'],
                    'label' => $service['name'],
                    'price' => $final_cost
                );
            }
            
            return $rates;
        }
    }

    // Initialize
    new AWShipping_Custom_Tariff();

endif;