<?php
/**
 * AgenWebsite Shipping - Shipping Subsidy
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.2
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Shipping_Subsidy')) :

    class AWShipping_Shipping_Subsidy
    {
        /**
         * Table name
         */
        private $table_name;

        /**
         * Constructor
         *
         * @return void
         * @since 2.2.2
         */
        public function __construct()
        {
            global $wpdb;
            $this->table_name = $wpdb->prefix . 'awshipping_shipping_subsidies';
        }

        /**
         * Get all shipping subsidies
         *
         * @return array
         * @since 2.2.2
         */
        public function get_all_subsidies($args = array())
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
                // Decode couriers if it's JSON
                if (!empty($result['couriers']) && $this->is_json($result['couriers'])) {
                    $result['couriers'] = json_decode($result['couriers'], true);
                } else {
                    $result['couriers'] = array();
                }
            }

            return $results;
        }

        /**
         * Get subsidy by ID
         *
         * @param int $id
         * @return array|null
         * @since 2.2.2
         */
        public function get_subsidy($id)
        {
            global $wpdb;

            $subsidy = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$this->table_name} WHERE id = %d", $id),
                ARRAY_A
            );

            if ($subsidy) {
                // Decode district if it's JSON
                if (!empty($subsidy['district']) && $this->is_json($subsidy['district'])) {
                    $subsidy['district'] = json_decode($subsidy['district'], true);
                }
                // Decode products if it's JSON
                if (!empty($subsidy['products']) && $this->is_json($subsidy['products'])) {
                    $subsidy['products'] = json_decode($subsidy['products'], true);
                } else {
                    $subsidy['products'] = array();
                }
                // Decode couriers if it's JSON
                if (!empty($subsidy['couriers']) && $this->is_json($subsidy['couriers'])) {
                    $subsidy['couriers'] = json_decode($subsidy['couriers'], true);
                } else {
                    $subsidy['couriers'] = array();
                }
            }

            return $subsidy;
        }

        /**
         * Get subsidy by destination
         *
         * @param string $province Province code (e.g., 'BB') or full name
         * @param string $city
         * @param string $district
         * @param array $cart_product_ids Product IDs in the cart (for product-specific subsidies)
         * @param float $cart_subtotal Cart subtotal (ex tax) for the minimum-order gate
         * @return array|null
         * @since 2.2.2
         */
        public function get_subsidy_by_destination($province, $city = '', $district = '', $cart_product_ids = array(), $cart_subtotal = 0)
        {
            $subsidies = $this->get_subsidies_by_destination($province, $city, $district, $cart_product_ids, $cart_subtotal);
            return !empty($subsidies) ? $subsidies[0] : null;
        }

        /**
         * Get ALL subsidies matching a destination + cart products, ordered by specificity.
         *
         * Unlike get_subsidy_by_destination() (which returns the single best match), this
         * returns every active subsidy that applies to the destination so the caller can
         * resolve the right one per courier (see get_subsidy_for_courier()).
         *
         * @param string $province Province code (e.g., 'BB') or full name
         * @param string $city
         * @param string $district
         * @param array $cart_product_ids Product IDs in the cart (for product-specific subsidies)
         * @param float $cart_subtotal Cart subtotal (ex tax); a subsidy with a minimum-order set
         *                             is dropped when the subtotal is below it (0 = no gate)
         * @return array List of matching subsidy rows (district/products/couriers decoded)
         * @since 2.4.1
         */
        public function get_subsidies_by_destination($province, $city = '', $district = '', $cart_product_ids = array(), $cart_subtotal = 0)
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

            // Order by specificity: courier- and product-specific rules first, then by location specificity
            $sql = "SELECT * FROM {$this->table_name}
                    {$where_clause}
                    ORDER BY
                        (couriers != '' AND couriers IS NOT NULL AND couriers != '[]') DESC,
                        (products != '' AND products IS NOT NULL AND products != '[]') DESC,
                        (province != '' AND province IS NOT NULL) DESC,
                        (city != '' AND city IS NOT NULL) DESC,
                        (district != '' AND district IS NOT NULL AND district != '[]') DESC,
                        id DESC";

            $subsidies = $wpdb->get_results($sql, ARRAY_A);

            $matched = array();

            // Loop through subsidies and keep the ones that match product criteria
            foreach ($subsidies as $subsidy) {
                // Decode district if it's JSON
                if (!empty($subsidy['district']) && $this->is_json($subsidy['district'])) {
                    $subsidy['district'] = json_decode($subsidy['district'], true);
                }
                // Decode products if it's JSON
                if (!empty($subsidy['products']) && $this->is_json($subsidy['products'])) {
                    $subsidy['products'] = json_decode($subsidy['products'], true);
                } else {
                    $subsidy['products'] = array();
                }
                // Decode couriers if it's JSON
                if (!empty($subsidy['couriers']) && $this->is_json($subsidy['couriers'])) {
                    $subsidy['couriers'] = json_decode($subsidy['couriers'], true);
                } else {
                    $subsidy['couriers'] = array();
                }

                // Minimum-order gate: skip the subsidy when the cart subtotal is below its
                // minimum. min_order = 0 means no minimum. Dropping it here (rather than at
                // apply time) lets a broader qualifying subsidy still take effect, matching
                // how product-mismatched rules are filtered out below.
                if (floatval($subsidy['min_order']) > 0 && $cart_subtotal < floatval($subsidy['min_order'])) {
                    continue;
                }

                // Product matching: empty = all products, else require a cart product match
                if (empty($subsidy['products'])) {
                    // No products specified = applies to all products
                    $matched[] = $subsidy;
                } elseif (!empty($cart_product_ids) && array_intersect($subsidy['products'], $cart_product_ids)) {
                    // At least one cart product matches the subsidy's product list
                    $matched[] = $subsidy;
                }
            }

            return $matched;
        }

        /**
         * Resolve which subsidy (from a destination-matched list) applies to a courier.
         *
         * Returns the first subsidy whose courier list is empty (applies to all couriers)
         * or contains the given courier code. The input list is expected to be ordered by
         * specificity (see get_subsidies_by_destination()).
         *
         * @param array $subsidies List from get_subsidies_by_destination()
         * @param string $courier_code Courier code from the rate line (e.g. 'jne')
         * @return array|null
         * @since 2.4.1
         */
        public function get_subsidy_for_courier($subsidies, $courier_code)
        {
            if (empty($subsidies) || !is_array($subsidies)) {
                return null;
            }

            foreach ($subsidies as $subsidy) {
                $couriers = isset($subsidy['couriers']) && is_array($subsidy['couriers']) ? $subsidy['couriers'] : array();
                if (empty($couriers) || in_array($courier_code, $couriers)) {
                    return $subsidy;
                }
            }

            return null;
        }

        /**
         * Add new subsidy
         *
         * @param array $data
         * @return int|false
         * @since 2.2.2
         */
        public function add_subsidy($data)
        {
            global $wpdb;
            
            // Validate required fields. max_discount is only required when NOT free shipping.
            if (empty($data['name'])) {
                return false;
            }
            if (empty($data['is_free_shipping']) && empty($data['max_discount'])) {
                return false;
            }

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

            // Prepare couriers data (JSON array of courier codes; null = all couriers)
            $couriers_data = null;
            if (!empty($data['couriers']) && is_array($data['couriers'])) {
                $couriers_data = json_encode(array_map('sanitize_text_field', $data['couriers']));
            }

            $is_free_shipping = !empty($data['is_free_shipping']) ? 1 : 0;

            $insert_data = array(
                'name' => sanitize_text_field($data['name']),
                'province' => sanitize_text_field($data['province']),
                'city' => !empty($data['city']) ? sanitize_text_field($data['city']) : '',
                'district' => $district_data,
                'products' => $products_data,
                'couriers' => $couriers_data,
                'max_discount' => $is_free_shipping ? 0 : floatval($data['max_discount']),
                'min_order' => floatval($data['min_order'] ?? 0),
                'is_free_shipping' => $is_free_shipping,
                'status' => isset($data['status']) ? intval($data['status']) : 1,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            );
            
            $result = $wpdb->insert($this->table_name, $insert_data);

            if ($result) {
                $this->clear_wc_shipping_cache();
                return $wpdb->insert_id;
            }

            return false;
        }

        /**
         * Update subsidy
         *
         * @param int $id
         * @param array $data
         * @return bool
         * @since 2.2.2
         */
        public function update_subsidy($id, $data)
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

            if (array_key_exists('couriers', $data)) {
                if (!empty($data['couriers']) && is_array($data['couriers'])) {
                    $update_data['couriers'] = json_encode(array_map('sanitize_text_field', $data['couriers']));
                } else {
                    $update_data['couriers'] = null;
                }
            }

            if (isset($data['is_free_shipping'])) {
                $update_data['is_free_shipping'] = !empty($data['is_free_shipping']) ? 1 : 0;
            }

            if (isset($data['max_discount'])) {
                $update_data['max_discount'] = floatval($data['max_discount']);
            }

            if (isset($data['min_order'])) {
                $update_data['min_order'] = floatval($data['min_order']);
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

            if ($result !== false) {
                $this->clear_wc_shipping_cache();
            }

            return $result !== false;
        }

        /**
         * Delete subsidy
         *
         * @param int $id
         * @return bool
         * @since 2.2.2
         */
        public function delete_subsidy($id)
        {
            global $wpdb;
            
            $result = $wpdb->delete(
                $this->table_name,
                array('id' => $id)
            );

            if ($result !== false) {
                $this->clear_wc_shipping_cache();
            }

            return $result !== false;
        }

        /**
         * Invalidate WooCommerce's cached shipping rates.
         *
         * Subsidy rules are not part of WooCommerce's per-package rate cache key, so when a
         * subsidy is added/updated/deleted the cached rates would otherwise stay stale until
         * the cart changes. Bumping the 'shipping' transient version forces WooCommerce to
         * recalculate rates on the next cart/checkout load (the same mechanism core uses when
         * shipping zones or methods change). We deliberately do NOT disable caching on
         * checkout, which would re-hit the external rate API on every update_checkout request.
         *
         * @return void
         * @since 2.4.1
         */
        private function clear_wc_shipping_cache()
        {
            if (class_exists('WC_Cache_Helper')) {
                WC_Cache_Helper::get_transient_version('shipping', true);
            }
        }

        /**
         * Toggle subsidy status
         *
         * @param int $id
         * @return bool
         * @since 2.2.2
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
            
            return $this->update_subsidy($id, array('status' => $new_status));
        }

        /**
         * Get provinces list from WooCommerce
         *
         * @return array
         * @since 2.2.2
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
         * @since 2.2.2
         */
        private function is_json($string)
        {
            json_decode($string);
            return json_last_error() === JSON_ERROR_NONE;
        }

        /**
         * Calculate shipping discount from subsidy
         *
         * @param array $subsidy
         * @param float $shipping_cost
         * @return float
         * @since 2.2.2
         */
        public function calculate_discount($subsidy, $shipping_cost)
        {
            if (!$subsidy || $shipping_cost <= 0) {
                return 0;
            }

            // Free Ongkir: subsidize the entire shipping cost (result is free shipping)
            if (!empty($subsidy['is_free_shipping'])) {
                return $shipping_cost;
            }

            if (empty($subsidy['max_discount'])) {
                return 0;
            }

            $max_discount = floatval($subsidy['max_discount']);

            // Apply discount, but not more than the shipping cost itself
            $discount = min($max_discount, $shipping_cost);

            return $discount;
        }
    }

    // Initialize
    new AWShipping_Shipping_Subsidy();

endif;