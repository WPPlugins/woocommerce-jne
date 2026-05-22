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

if (!class_exists('AWShipping_WooFrontend')) :

    class AWShipping_WooFrontend
    {

        public function __construct()
        {
            add_action('woocommerce_shipping_init', array(&$this, 'shipping_method'));
            add_filter('woocommerce_shipping_methods', array(&$this, 'add_agenwebsite_shipping_method'));

            add_filter('woocommerce_billing_fields', array($this, 'add_billing_city_field'), 10, 2);
            add_filter('woocommerce_shipping_fields', array($this, 'add_shipping_city_field'), 10, 2);
            add_filter('woocommerce_checkout_fields', array($this, 'checkout_phone_required'), 10);

            add_action('woocommerce_review_order_before_shipping', array(&$this, 'show_total_weight'));

            // Cart page city popup integration
            add_action('woocommerce_before_shipping_calculator', array(&$this, 'render_cart_city_popup_field'));

            // Apply shipping subsidy as cart fee (negative amount for discount)
            add_action('woocommerce_cart_calculate_fees', array(&$this, 'apply_shipping_subsidy_fee'));

            // Display discount info after shipping rate on checkout
            add_action('woocommerce_after_shipping_rate', array(&$this, 'render_shipping_discount_info'), 10, 2);

            // Apply COD fee when COD payment method is selected
            add_action('woocommerce_cart_calculate_fees', array(&$this, 'apply_cod_fee'), 20);

            // Filter COD gateway visibility based on selected courier type
            add_filter('woocommerce_available_payment_gateways', array(&$this, 'filter_cod_gateway_by_courier'));

            // Clear session on order completion
            add_action('woocommerce_thankyou', array(&$this, 'clear_shipping_subsidy_session'));
            add_action('woocommerce_order_status_completed', array(&$this, 'clear_shipping_subsidy_session'));
            add_action('woocommerce_blocks_checkout_order_processed', array(&$this, 'clear_shipping_subsidy_session'));
        }

        public function shipping_method()
        {
            include_once('class-woocommerce-shipping.php');
            include_once('class-agenwebsite-shipping-zone-method.php');
        }

        public function add_agenwebsite_shipping_method($methods)
        {
            // Add the legacy method for backward compatibility
            $methods[] = 'AWShipping_Main';
            
            // Add the new zone-based shipping method
            $methods['agenwebsite_shipping_zone'] = 'AWShipping_Zone_Method';
            
            return $methods;
        }

        private function get_city_field_config($type = 'billing')
        {
            $options = aw_shipping_options();
            $enable = $options['enable'] ?? 'no';
            if (!$enable) {
                return null;
            }

            $enable_province_filter = $options['enable_province_filter'] ?? 'no';
            if ($enable_province_filter === 'yes') {
                $city_label = $options['lang_city_label'] ?? __('Kota / Kecamatan', 'agenwebsite-shipping');
                $city_placeholder = $options['lang_city_placeholder'] ?? 'Klik untuk memilih kota/kecamatan';
            } else {
                $city_label = $options['lang_city_label_full'] ?? __('Provinsi / Kota / Kecamatan', 'agenwebsite-shipping');
                $city_placeholder = $options['lang_city_placeholder_full'] ?? 'Klik untuk memilih provinsi/kota/kecamatan';
            }

            $field = array(
                'label' => $city_label,
                'required' => false,
                'class' => array('form-row-wide', 'address-field'),
                'autocomplete' => 'address-level1',
                'priority' => 85,
                'placeholder' => $city_placeholder,
            );

            $user_id = get_current_user_id();
            if ($user_id && function_exists('aw_shipping_is_edit_address_page') && aw_shipping_is_edit_address_page()) {
                $meta_key = 'agenwebsite_' . $type . '_city';
                $saved = get_user_meta($user_id, $meta_key, true);
                if (!empty($saved)) {
                    $field['default'] = $saved;
                }
            }

            return $field;
        }

        public function add_billing_city_field($fields, $country = '')
        {
            $field = $this->get_city_field_config('billing');
            if ($field) {
                $fields['agenwebsite_billing_city'] = $field;
            }
            return $fields;
        }

        public function add_shipping_city_field($fields, $country = '')
        {
            $field = $this->get_city_field_config('shipping');
            if ($field) {
                $fields['agenwebsite_shipping_city'] = $field;
            }
            return $fields;
        }

        public function checkout_phone_required($fields)
        {
            if (isset($fields['billing']['billing_phone'])) {
                $fields['billing']['billing_phone']['required'] = true;
            }
            if (isset($fields['shipping']['shipping_phone'])) {
                $fields['shipping']['shipping_phone']['required'] = true;
            }
            return $fields;
        }

        public function show_total_weight()
        {
            $options = aw_shipping_options();
            $total_weight_is_display = $options['enable_total_weight'] ?? 'no';
            $total_weight = aw_shipping_calculate_weight();
            $weight_unit = get_option('woocommerce_weight_unit');
            $total_weight['weight'] = ($weight_unit == 'g' ? ($total_weight['weight'] * 1000) : $total_weight['weight']);
            $weight_label = $options['lang_total_weight'] ?? __('Total weight', 'agenwebsite-shipping');

            if ((array_key_exists('virtual', $total_weight) && $total_weight['virtual'] !== 'yes') || $total_weight['weight'] !== 0 && $total_weight_is_display == 'yes') {
                echo '<tr>' . "\n";
                echo '<th>' . esc_html($weight_label) . '</th>' . "\n";
                echo '<td>' . $total_weight['weight'] . apply_filters('woocommerce_agenwebsite_weight_unit', $weight_unit) . '</td>' . "\n";
                echo '</tr>' . "\n";
            }
        }

        /**
         * Render city popup field for cart page
         *
         * @return void
         * @since 2.2.5
         */
        public function render_cart_city_popup_field()
        {
            $options = aw_shipping_options();
            $enable = $options['enable'] ?? 'no';
            $enable_city_popup = $options['enable_city_popup'] ?? 'yes';

            if ($enable !== 'yes' || $enable_city_popup !== 'yes') {
                return;
            }

            // Get current shipping destination from WC customer
            $customer = WC()->customer;
            $current_city = '';
            $current_state = '';
            $current_postcode = '';

            if ($customer) {
                $current_city = $customer->get_shipping_city();
                $current_state = $customer->get_shipping_state();
                $current_postcode = $customer->get_shipping_postcode();
            }

            // Build display value if city is set
            $display_value = '';
            if (!empty($current_city)) {
                $display_value = $current_city;
                if (!empty($current_postcode)) {
                    $display_value .= ', ' . $current_postcode;
                }
            }

            $enable_province_filter = $options['enable_province_filter'] ?? 'no';
            $placeholder = $enable_province_filter === 'yes'
                ? ($options['lang_city_placeholder'] ?? __('Klik untuk memilih kota/kecamatan', 'agenwebsite-shipping'))
                : ($options['lang_city_placeholder_full'] ?? __('Klik untuk memilih provinsi/kota/kecamatan', 'agenwebsite-shipping'));
            $cart_city_label = $options['lang_cart_city_label'] ?? __('Kota Tujuan', 'agenwebsite-shipping');

            ?>
            <div class="aw-cart-city-field-wrapper" id="aw_cart_city_field">
                <label for="aw_cart_city"><?php echo esc_html($cart_city_label); ?></label>
                <input type="text"
                       id="aw_cart_city"
                       class="aw-city-input-trigger aw-cart-city-input"
                       placeholder="<?php echo esc_attr($placeholder); ?>"
                       value="<?php echo esc_attr($display_value); ?>"
                       readonly>
                <!-- Hidden fields to store the actual values -->
                <input type="hidden" id="aw_cart_city_value" name="calc_shipping_city" value="<?php echo esc_attr($current_city); ?>">
                <input type="hidden" id="aw_cart_state_value" name="calc_shipping_state" value="<?php echo esc_attr($current_state); ?>">
                <input type="hidden" id="aw_cart_postcode_value" name="calc_shipping_postcode" value="<?php echo esc_attr($current_postcode); ?>">
            </div>
            <?php
        }

        /**
         * Apply shipping subsidy as cart fee (discount)
         *
         * @return void
         * @since 2.2.2
         */
        public function apply_shipping_subsidy_fee()
        {
            try {
                // Check if WooCommerce session and cart are available
                if (!WC() || !WC()->session || !WC()->cart) {
                    return;
                }

                // Check if cart has shipping (only apply discount if shipping is present)
                $shipping_packages = WC()->shipping()->get_packages();
                if (empty($shipping_packages)) {
                    return;
                }

                // Check if there are items that need shipping
                $needs_shipping = false;
                foreach (WC()->cart->get_cart() as $cart_item) {
                    if (!$cart_item['data']->is_virtual()) {
                        $needs_shipping = true;
                        break;
                    }
                }

                if (!$needs_shipping) {
                    return;
                }

                // Get discount amount from session
                $discount_amount = WC()->session->get('aw_shipping_subsidy_discount');
                $subsidy_name = WC()->session->get('aw_shipping_subsidy_name');

                // Only apply if there's a discount
                if (empty($discount_amount) || $discount_amount <= 0) {
                    return;
                }

                // Validate discount amount is numeric
                if (!is_numeric($discount_amount)) {
                    return;
                }

                // Create fee label
                $options = aw_shipping_options();
                $subsidy_label = $options['lang_subsidy_label'] ?? __('Subsidi Ongkir', 'agenwebsite-shipping');
                $fee_label = $subsidy_label;
                if (!empty($subsidy_name)) {
                    $fee_label .= ' - ' . esc_html($subsidy_name);
                }

                // Apply filter to allow customization
                $fee_label = apply_filters('aw_shipping_subsidy_fee_label', $fee_label, $discount_amount, $subsidy_name);

                // Add negative fee (discount) to cart
                WC()->cart->add_fee($fee_label, -floatval($discount_amount), false);
                
            } catch (Exception $e) {
                // Log error but don't break the checkout process
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('AgenWebsite Shipping Subsidy Fee Error: ' . $e->getMessage());
                }
            }
        }

        /**
         * Clear shipping subsidy session data
         *
         * @return void
         * @since 2.2.2
         */
        public function clear_shipping_subsidy_session()
        {
            try {
                if (WC() && WC()->session) {
                    WC()->session->__unset('aw_shipping_subsidy_discount');
                    WC()->session->__unset('aw_shipping_subsidy_name');
                }
            } catch (Exception $e) {
                // Log error but don't break the process
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('AgenWebsite Shipping Subsidy Session Clear Error: ' . $e->getMessage());
                }
            }
        }

        /**
         * Render discount info after shipping rate on checkout
         *
         * @param WC_Shipping_Rate $method
         * @param int $index
         * @return void
         * @since 2.4.0
         */
        public function render_shipping_discount_info($method, $index)
        {
            // Only act on our shipping method
            if (strpos($method->get_method_id(), 'agenwebsite_shipping') === false) {
                return;
            }

            $meta_data = $method->get_meta_data();
            $api_discount = isset($meta_data['api_discount']) ? floatval($meta_data['api_discount']) : 0;
            $discount_preview = isset($meta_data['discount_preview']) ? floatval($meta_data['discount_preview']) : 0;
            $original_price = isset($meta_data['original_price']) ? floatval($meta_data['original_price']) : 0;

            if ($api_discount > 0 && $original_price > 0) {
                // Paid user: show strikethrough original price + savings badge
                $original_formatted = 'Rp ' . number_format($original_price, 0, ',', '.');
                $discount_formatted = 'Rp ' . number_format($api_discount, 0, ',', '.');
                echo '<span class="aw-rate-original-price"><del>' . esc_html($original_formatted) . '</del></span> ';
                echo '<span class="aw-rate-discount-badge">Hemat ' . esc_html($discount_formatted) . '</span>';
            } elseif ($discount_preview > 0 && $original_price > 0) {
                // Free user: show PRO teaser with potential savings
                $discounted_price = $original_price - $discount_preview;
                $discounted_formatted = 'Rp ' . number_format($discounted_price, 0, ',', '.');
                $preview_formatted = 'Rp ' . number_format($discount_preview, 0, ',', '.');
                echo '<span class="aw-rate-pro-teaser">';
                echo '<span class="aw-pro-badge">PRO</span> ';
                echo '<span class="aw-pro-teaser-text">' . esc_html($discounted_formatted) . ' (Hemat ' . esc_html($preview_formatted) . ')</span>';
                echo '</span>';
            }
        }

        /**
         * Apply COD fee when COD payment method is selected
         *
         * @return void
         * @since 2.3.9
         */
        public function apply_cod_fee()
        {
            try {
                if (!WC() || !WC()->session || !WC()->cart) {
                    return;
                }

                // Check if COD payment method is selected
                $chosen_payment = WC()->session->get('chosen_payment_method');
                if ($chosen_payment !== 'cod') {
                    return;
                }

                // Check if COD fee is enabled in settings
                $options = aw_shipping_options();
                $cod_fee = isset($options['cod_fee']) ? $options['cod_fee'] : array();

                if (empty($cod_fee) || !isset($cod_fee['enabled']) || $cod_fee['enabled'] !== 'yes') {
                    return;
                }

                // Get the selected courier from the current shipping method
                $courier_id = $this->get_selected_courier_from_shipping();
                if (empty($courier_id)) {
                    return;
                }

                // Get fee for this courier
                $courier_fees = isset($cod_fee['courier_fees']) ? $cod_fee['courier_fees'] : array();
                $courier_fee_value = isset($courier_fees[$courier_id]) ? floatval($courier_fees[$courier_id]) : 0;

                if ($courier_fee_value <= 0) {
                    return;
                }

                $fee_type = isset($cod_fee['fee_type']) ? $cod_fee['fee_type'] : 'fixed';
                $fee_label = isset($cod_fee['label']) && !empty($cod_fee['label']) ? $cod_fee['label'] : 'Biaya COD';
                $fee_amount = 0;

                if ($fee_type === 'percentage') {
                    $base_amount = WC()->cart->get_subtotal();

                    // Include shipping cost if configured
                    $apply_to_shipping = isset($cod_fee['apply_to_shipping']) && $cod_fee['apply_to_shipping'] === 'yes';
                    if ($apply_to_shipping) {
                        $base_amount += WC()->cart->get_shipping_total();
                    }

                    $fee_amount = ($base_amount * $courier_fee_value) / 100;
                } else {
                    $fee_amount = $courier_fee_value;
                }

                // Apply rounding (default 500)
                $rounding = isset($cod_fee['rounding']) ? intval($cod_fee['rounding']) : 500;
                if ($rounding > 0) {
                    $fee_amount = ceil($fee_amount / $rounding) * $rounding;
                }

                if ($fee_amount > 0) {
                    WC()->cart->add_fee($fee_label, $fee_amount, false);
                }
            } catch (Exception $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('AgenWebsite COD Fee Error: ' . $e->getMessage());
                }
            }
        }

        /**
         * Filter COD payment gateway based on selected shipping courier type.
         * COD is only available for domestic and international couriers, not instant (e.g., GoSend).
         */
        public function filter_cod_gateway_by_courier($available_gateways)
        {
            if (is_admin() && !wp_doing_ajax()) {
                return $available_gateways;
            }

            if (!isset($available_gateways['cod'])) {
                return $available_gateways;
            }

            $options = aw_shipping_options();
            $cod_fee = $options['cod_fee'] ?? [];
            if (empty($cod_fee) || ($cod_fee['enabled'] ?? 'no') !== 'yes') {
                return $available_gateways;
            }

            if (!WC() || !WC()->session) {
                return $available_gateways;
            }

            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            if (empty($chosen_methods) || !is_array($chosen_methods)) {
                unset($available_gateways['cod']);
                return $available_gateways;
            }

            $chosen_method = $chosen_methods[0] ?? '';

            if (strpos($chosen_method, 'agenwebsite_shipping') === false) {
                unset($available_gateways['cod']);
                return $available_gateways;
            }

            $courier_id = $this->get_selected_courier_from_shipping();
            if (empty($courier_id)) {
                unset($available_gateways['cod']);
                return $available_gateways;
            }

            $instant_couriers = aw_shipping_data('courier-instant');
            $instant_courier_ids = is_array($instant_couriers) ? array_column($instant_couriers, 'id') : [];

            if (in_array($courier_id, $instant_courier_ids, true)) {
                unset($available_gateways['cod']);
                return $available_gateways;
            }

            return $available_gateways;
        }

        /**
         * Get the selected courier ID from the chosen shipping method
         *
         * @return string Courier ID (e.g., 'jne', 'jnt', 'sicepat') or empty string
         * @since 2.3.9
         */
        private function get_selected_courier_from_shipping()
        {
            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            if (empty($chosen_methods) || !is_array($chosen_methods)) {
                return '';
            }

            $chosen_method = $chosen_methods[0];
            if (empty($chosen_method)) {
                return '';
            }

            // Only process AgenWebsite shipping methods
            if (strpos($chosen_method, 'agenwebsite_shipping') === false) {
                return '';
            }

            // Look up the courier from the shipping package rate meta_data
            $packages = WC()->shipping()->get_packages();
            if (!empty($packages)) {
                foreach ($packages as $package) {
                    if (isset($package['rates'][$chosen_method])) {
                        $rate = $package['rates'][$chosen_method];
                        $meta_data = $rate->get_meta_data();
                        if (isset($meta_data['courier'])) {
                            return strtolower($meta_data['courier']);
                        }
                    }
                }
            }

            return '';
        }
    }

    new AWShipping_WooFrontend();

endif;