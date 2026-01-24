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
         * @return array|null
         * @since 2.2.2
         */
        public function get_subsidy_by_destination($province, $city = '', $district = '', $cart_product_ids = array())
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

            // Order by specificity: more specific fields first, also prioritize product-specific subsidies
            $sql = "SELECT * FROM {$this->table_name}
                    {$where_clause}
                    ORDER BY
                        (products != '' AND products IS NOT NULL AND products != '[]') DESC,
                        (province != '' AND province IS NOT NULL) DESC,
                        (city != '' AND city IS NOT NULL) DESC,
                        (district != '' AND district IS NOT NULL AND district != '[]') DESC,
                        id DESC";

            $subsidies = $wpdb->get_results($sql, ARRAY_A);

            // Loop through subsidies and find the first one that matches product criteria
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

                // Check product matching
                if (empty($subsidy['products'])) {
                    // No products specified = applies to all products
                    return $subsidy;
                }

                // If cart_product_ids provided, check if ANY product in cart matches
                if (!empty($cart_product_ids)) {
                    $matching_products = array_intersect($subsidy['products'], $cart_product_ids);
                    if (!empty($matching_products)) {
                        return $subsidy;
                    }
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
            
            // Validate required fields
            if (empty($data['name']) || empty($data['province']) || empty($data['max_discount'])) {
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

            $insert_data = array(
                'name' => sanitize_text_field($data['name']),
                'province' => sanitize_text_field($data['province']),
                'city' => !empty($data['city']) ? sanitize_text_field($data['city']) : '',
                'district' => $district_data,
                'products' => $products_data,
                'max_discount' => floatval($data['max_discount']),
                'status' => isset($data['status']) ? intval($data['status']) : 1,
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql')
            );
            
            $result = $wpdb->insert($this->table_name, $insert_data);
            
            return $result ? $wpdb->insert_id : false;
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

            if (isset($data['max_discount'])) {
                $update_data['max_discount'] = floatval($data['max_discount']);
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
            
            return $result !== false;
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
            if (!$subsidy || empty($subsidy['max_discount']) || $shipping_cost <= 0) {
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