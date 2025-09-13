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

            add_filter('woocommerce_checkout_fields', array($this, 'one_checkout_fields'), 10);

            add_action('woocommerce_review_order_before_shipping', array(&$this, 'show_total_weight'));
            
            // Apply shipping subsidy as cart fee (negative amount for discount)
            add_action('woocommerce_cart_calculate_fees', array(&$this, 'apply_shipping_subsidy_fee'));
            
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

        public function one_checkout_fields($fields)
        {
            $options = aw_shipping_options();

            $enable = $options['enable'] ?? 'no';
            $enable_province_filter = $options['enable_province_filter'] ?? 'no';
            
            if ($enable) {
                // Adjust field labels based on province filter setting
                if ($enable_province_filter === 'yes') {
                    // When province filter is enabled, update the city field label
                    $city_label = __('Kota / Kecamatan', 'agenwebsite-shipping');
                    $city_placeholder = 'Tulis nama kota atau kecamatan';
                } else {
                    // Default label when province filter is disabled
                    $city_label = __('Provinsi / Kota / Kecamatan', 'agenwebsite-shipping');
                    $city_placeholder = 'Tulis Nama Alamat / Kota / Kecamatan tujuan pengiriman';
                }
                
                $fields['billing']['agenwebsite_billing_city'] = array(
                    'label' => $city_label,
                    'required' => false,
                    'class' => array('form-row-wide', 'address-field'),
                    'autocomplete' => 'address-level1',
                    'priority' => 85,
                    'placeholder' => $city_placeholder
                );
                $fields['shipping']['agenwebsite_shipping_city'] = array(
                    'label' => $city_label,
                    'required' => false,
                    'class' => array('form-row-wide', 'address-field'),
                    'autocomplete' => 'address-level1',
                    'priority' => 85,
                    'placeholder' => $city_placeholder
                );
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

            if ((array_key_exists('virtual', $total_weight) && $total_weight['virtual'] !== 'yes') || $total_weight['weight'] !== 0 && $total_weight_is_display == 'yes') {
                echo '<tr>' . "\n";
                echo '<th>' . __('Total weight', 'agenwebsite-shipping') . '</th>' . "\n";
                echo '<td>' . $total_weight['weight'] . apply_filters('woocommerce_agenwebsite_weight_unit', $weight_unit) . '</td>' . "\n";
                echo '</tr>' . "\n";
            }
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
                $fee_label = __('Subsidi Ongkir', 'agenwebsite-shipping');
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
    }

    new AWShipping_WooFrontend();

endif;