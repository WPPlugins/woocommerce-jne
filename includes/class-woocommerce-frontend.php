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
            add_filter('woocommerce_billing_fields', array($this, 'billing_phone_required'), 9999);
            add_filter('woocommerce_checkout_fields', array($this, 'checkout_phone_required'), 9999);
            add_action('woocommerce_after_checkout_validation', array($this, 'validate_phone_required'), 10, 2);

            // Localize standard checkout field labels to Bahasa Indonesia (editable in Ubah Bahasa).
            // Address fields (name, company, country, address, postcode) go through
            // woocommerce_default_address_fields so the client-side address-i18n locale JS
            // re-applies OUR labels instead of overwriting them with the English defaults.
            add_filter('woocommerce_default_address_fields', array($this, 'localize_default_address_fields'), 20);
            // Non-address fields (email, order notes) are not locale-driven.
            add_filter('woocommerce_checkout_fields', array($this, 'localize_checkout_field_labels'), 15);

            // Remove selected checkout fields for a simpler checkout (configured in Customize Checkout).
            add_filter('woocommerce_checkout_fields', array($this, 'simplify_checkout_fields'), 20);

            // Drop the "Additional information" heading + order notes field when hidden.
            add_filter('woocommerce_enable_order_notes_field', array($this, 'maybe_disable_order_notes'));

            add_action('woocommerce_review_order_before_shipping', array(&$this, 'show_total_weight'));

            // Cart page city popup integration
            add_action('woocommerce_before_shipping_calculator', array(&$this, 'render_cart_city_popup_field'));

            // Display discount info after shipping rate on checkout (subsidy is baked into the
            // rate cost; this renders the strikethrough/badge alongside it)
            add_action('woocommerce_after_shipping_rate', array(&$this, 'render_shipping_discount_info'), 10, 2);

            // Hidden marker with the rate's courier, so the "Kelompokkan berdasarkan Kurir"
            // display groups by courier code instead of guessing from the label text
            add_action('woocommerce_after_shipping_rate', array(&$this, 'render_shipping_rate_group'), 10, 2);

            // WooCommerce drops the price from 0-cost rate labels; keep "Rp0" on custom tariffs
            add_filter('woocommerce_cart_shipping_method_full_label', array(&$this, 'show_zero_cost_custom_tariff'), 10, 2);

            // Apply COD fee when COD payment method is selected
            add_action('woocommerce_cart_calculate_fees', array(&$this, 'apply_cod_fee'), 20);

            // Filter COD gateway visibility based on selected courier type
            add_filter('woocommerce_available_payment_gateways', array(&$this, 'filter_cod_gateway_by_courier'));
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

            $enable_province_filter = aw_shipping_checkout_option('enable_province_filter', 'no');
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

        public function billing_phone_required($fields)
        {
            if (isset($fields['billing_phone'])) {
                $fields['billing_phone']['required'] = true;
                $fields['billing_phone']['label']    = aw_shipping_checkout_label('lang_field_phone');
            }
            return $fields;
        }

        public function checkout_phone_required($fields)
        {
            $phone_label = aw_shipping_checkout_label('lang_field_phone');
            if (isset($fields['billing']['billing_phone'])) {
                $fields['billing']['billing_phone']['required'] = true;
                $fields['billing']['billing_phone']['label']    = $phone_label;
            }
            if (isset($fields['shipping']['shipping_phone'])) {
                $fields['shipping']['shipping_phone']['required'] = true;
                $fields['shipping']['shipping_phone']['label']    = $phone_label;
            }
            return $fields;
        }

        /**
         * Remove selected checkout fields for a simpler checkout.
         *
         * Toggled from the Customize Checkout settings tab. Each field is removed only
         * when its hide_* option resolves to 'yes' (defaults in
         * aw_shipping_checkout_field_defaults()). Classic (shortcode) checkout only.
         *
         * @param array $fields WooCommerce checkout fields.
         * @return array
         */
        public function simplify_checkout_fields($fields)
        {
            // key => [field group, field id]
            $map = array(
                'hide_billing_last_name' => array('billing', 'billing_last_name'),
                'hide_billing_company'   => array('billing', 'billing_company'),
                'hide_billing_address_2' => array('billing', 'billing_address_2'),
                'hide_billing_email'     => array('billing', 'billing_email'),
                'hide_order_comments'    => array('order', 'order_comments'),
            );

            foreach ($map as $key => $target) {
                list($group, $field) = $target;
                if (aw_shipping_checkout_field_value($key) === 'yes' && isset($fields[$group][$field])) {
                    unset($fields[$group][$field]);
                }
            }

            // When Last Name is removed, let First Name span the full row (100% width)
            // instead of staying in the half-width "form-row-first" column.
            if (aw_shipping_checkout_field_value('hide_billing_last_name') === 'yes') {
                if (isset($fields['billing']['billing_first_name'])) {
                    $fields['billing']['billing_first_name']['class'] = array('form-row-wide');
                }
                if (isset($fields['shipping']['shipping_first_name'])) {
                    $fields['shipping']['shipping_first_name']['class'] = array('form-row-wide');
                }
            }

            return $fields;
        }

        /**
         * Disable the order-notes section (heading + textarea) when it is hidden.
         *
         * Hooked on woocommerce_enable_order_notes_field so the "Additional information"
         * heading is dropped too — unsetting the field alone leaves the heading behind.
         *
         * @param bool $enabled Current enabled state.
         * @return bool
         */
        public function maybe_disable_order_notes($enabled)
        {
            if (aw_shipping_checkout_field_value('hide_order_comments') === 'yes') {
                return false;
            }
            return $enabled;
        }

        /**
         * Localize the standard WooCommerce address field labels to Bahasa Indonesia.
         *
         * Hooked on woocommerce_default_address_fields (un-prefixed keys) so the change
         * reaches BOTH the server render and WC_Countries::get_country_locale(), whose
         * client-side address-i18n JS would otherwise re-apply the English labels for
         * country/address/postcode on load and on country change.
         *
         * Values are configurable per-store in the Ubah Bahasa (language) tab via the
         * lang_field_* options; defaults live in aw_shipping_checkout_label_defaults().
         * city/state are intentionally left to the plugin's dedicated city/province settings.
         *
         * @param array $fields Default address fields.
         * @return array
         */
        public function localize_default_address_fields($fields)
        {
            $map = array(
                'first_name' => 'lang_field_first_name',
                'last_name'  => 'lang_field_last_name',
                'company'    => 'lang_field_company',
                'country'    => 'lang_field_country',
                'address_1'  => 'lang_field_address_1',
                'address_2'  => 'lang_field_address_2',
                'postcode'   => 'lang_field_postcode',
            );

            foreach ($map as $key => $opt_key) {
                if (isset($fields[$key])) {
                    $fields[$key]['label'] = aw_shipping_checkout_label($opt_key);
                }
            }

            return $fields;
        }

        /**
         * Localize the non-address checkout field labels (email, order notes) to Bahasa Indonesia.
         *
         * These are not part of the address-i18n locale, so woocommerce_checkout_fields is
         * enough. Phone is handled by the phone-required methods; address fields go through
         * localize_default_address_fields().
         *
         * @param array $fields WooCommerce checkout fields.
         * @return array
         */
        public function localize_checkout_field_labels($fields)
        {
            if (isset($fields['billing']['billing_email'])) {
                $fields['billing']['billing_email']['label'] = aw_shipping_checkout_label('lang_field_email');
            }

            if (isset($fields['order']['order_comments'])) {
                $fields['order']['order_comments']['label'] = aw_shipping_checkout_label('lang_field_order_comments');
            }

            return $fields;
        }

        public function validate_phone_required($data, $errors)
        {
            // billing_phone is the WhatsApp number used for notifications & fulfillment.
            $billing_phone = isset($data['billing_phone']) ? trim((string) $data['billing_phone']) : '';
            if ($billing_phone === '') {
                $errors->add(
                    'billing_phone_required',
                    __('Nomor HP / WhatsApp wajib diisi.', 'agenwebsite-shipping')
                );
            }

            // Mirror for a separate shipping address, only when that field is in play.
            if (!empty($data['ship_to_different_address']) && isset($data['shipping_phone'])) {
                $shipping_phone = trim((string) $data['shipping_phone']);
                if ($shipping_phone === '') {
                    $errors->add(
                        'shipping_phone_required',
                        __('Nomor HP / WhatsApp pengiriman wajib diisi.', 'agenwebsite-shipping')
                    );
                }
            }
        }

        public function show_total_weight()
        {
            $options = aw_shipping_options();
            $total_weight_is_display = aw_shipping_checkout_option('enable_total_weight', 'no');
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
            $enable_city_popup = aw_shipping_checkout_option('enable_city_popup', 'yes');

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

            $enable_province_filter = aw_shipping_checkout_option('enable_province_filter', 'no');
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
            $subsidy_discount = isset($meta_data['discount_amount']) ? floatval($meta_data['discount_amount']) : 0;
            $subsidy_is_free = !empty($meta_data['subsidy_is_free']);
            $final_cost = floatval($method->get_cost());

            if ($subsidy_is_free && $original_price > 0) {
                // Subsidi Ongkir = Free Ongkir: strikethrough original price + GRATIS badge
                $original_formatted = 'Rp ' . number_format($original_price, 0, ',', '.');
                echo '<span class="aw-rate-original-price"><del>' . esc_html($original_formatted) . '</del></span> ';
                echo '<span class="aw-rate-free-badge">GRATIS ONGKIR</span>';
            } elseif ($subsidy_discount > 0 && $original_price > 0) {
                // Subsidi Ongkir (amount): strikethrough original price + total saved (api + subsidy)
                $total_saved = max(0, $original_price - $final_cost);
                $original_formatted = 'Rp ' . number_format($original_price, 0, ',', '.');
                $saved_formatted = 'Rp ' . number_format($total_saved, 0, ',', '.');
                echo '<span class="aw-rate-original-price"><del>' . esc_html($original_formatted) . '</del></span> ';
                echo '<span class="aw-rate-discount-badge">Subsidi Ongkir ' . esc_html($saved_formatted) . '</span>';
            } elseif ($api_discount > 0 && $original_price > 0) {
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
         * Print the hidden courier marker read by groupByCourier() in agenwebsite-shipping.js.
         *
         * data-group is the lowercase courier code from the rate meta ('jne' also covers
         * jne_jtr*, 'jtc' is J&T Cargo), or 'aw_custom' for custom tariff rates. data-cost
         * is the raw rate cost, so the cheapest rate per group is found without parsing the
         * formatted price. Rates without a courier get no marker and fall back to the label.
         *
         * @param WC_Shipping_Rate $method
         * @param int $index
         * @return void
         */
        public function render_shipping_rate_group($method, $index)
        {
            if ($method->get_method_id() !== 'agenwebsite_shipping') {
                return;
            }

            $meta_data = $method->get_meta_data();
            $service_id = isset($meta_data['service_id']) ? (string) $meta_data['service_id'] : '';
            $courier = isset($meta_data['courier']) ? strtolower(trim((string) $meta_data['courier'])) : '';

            if (strpos($service_id, 'custom_') === 0) {
                $options = aw_shipping_options();
                $group = 'aw_custom';
                $group_name = !empty($options['lang_group_custom']) ? $options['lang_group_custom'] : 'Kurir Toko';
            } elseif ($courier !== '') {
                $titles = aw_shipping_courier_titles();
                $group = $courier;
                $group_name = isset($titles[$courier]) ? $titles[$courier] : strtoupper($courier);
            } else {
                return;
            }

            printf(
                '<span class="aw-rate-group" hidden data-group="%s" data-group-name="%s" data-cost="%s"></span>',
                esc_attr($group),
                esc_attr($group_name),
                esc_attr((string) floatval($method->get_cost()))
            );
        }

        /**
         * Show "Rp0" on custom tariff rates set to 0
         *
         * wc_cart_totals_shipping_method_label() only appends the price when the cost is
         * above 0, so a free custom tariff service would show as a bare name. Rates made
         * free by a subsidy are left alone; they already get the GRATIS ONGKIR badge.
         *
         * @param string $label
         * @param WC_Shipping_Rate $method
         * @return string
         */
        public function show_zero_cost_custom_tariff($label, $method)
        {
            if ($method->get_method_id() !== 'agenwebsite_shipping' || floatval($method->get_cost()) > 0) {
                return $label;
            }

            $meta_data = $method->get_meta_data();
            $service_id = isset($meta_data['service_id']) ? (string) $meta_data['service_id'] : '';
            $original_price = isset($meta_data['original_price']) ? floatval($meta_data['original_price']) : 0;

            if (strpos($service_id, 'custom_') !== 0 || $original_price > 0) {
                return $label;
            }

            return $label . ': ' . wc_price(0);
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

                // Biaya COD is locked on free and lite licenses.
                $options = aw_shipping_options();
                if (!aw_shipping_cod_fee_active($options)) {
                    return;
                }
                $cod_fee = $options['cod_fee'];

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

            // Biaya COD is locked on free and lite licenses; then COD stays as WooCommerce has it.
            if (!aw_shipping_cod_fee_active()) {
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

            $chosen_service_id = preg_replace('/^agenwebsite_shipping_/', '', explode(':', $chosen_method)[0]);
            $is_instant_service = class_exists('AWShipping_Rate_Matcher')
                && AWShipping_Rate_Matcher::is_instant_service($chosen_service_id, $courier_id);
            $instant_couriers = aw_shipping_data('courier-instant');
            $instant_courier_ids = is_array($instant_couriers) ? array_column($instant_couriers, 'id') : [];

            if ($is_instant_service || ($courier_id !== 'paxel' && in_array($courier_id, $instant_courier_ids, true))) {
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