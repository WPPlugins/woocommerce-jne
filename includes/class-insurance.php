<?php
/**
 * AgenWebsite Shipping - Insurance Module
 *
 * Checkout-level insurance feature that calculates insurance
 * from cart subtotal using configurable formula.
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 * @version 2.4.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Insurance')) :

    class AWShipping_Insurance
    {
        /**
         * Session key for insurance selection
         */
        const SESSION_KEY = 'aw_checkout_insurance_selected';

        public function __construct()
        {
            // Display insurance at checkout (before payment methods)
            add_action('woocommerce_review_order_before_payment', array($this, 'display_checkout_insurance'), 5);

            // Handle insurance selection update during checkout
            add_action('woocommerce_checkout_update_order_review', array($this, 'update_insurance_selection'));

            // Add AJAX handler for insurance toggle
            add_action('wp_ajax_aw_checkout_insurance_update', array($this, 'ajax_update_insurance'));
            add_action('wp_ajax_nopriv_aw_checkout_insurance_update', array($this, 'ajax_update_insurance'));

            // Add insurance as fee at checkout
            add_action('woocommerce_cart_calculate_fees', array($this, 'add_insurance_fee_to_checkout'));

            // Save insurance data to order meta
            add_action('woocommerce_checkout_create_order', array($this, 'save_insurance_to_order_meta'), 10, 2);

            // Clear session after order is placed
            add_action('woocommerce_thankyou', array($this, 'clear_insurance_session'));

            // Display insurance in order details
            add_action('woocommerce_order_details_after_order_table', array($this, 'display_insurance_in_order'));

            // Add insurance to order emails
            add_action('woocommerce_email_after_order_table', array($this, 'display_insurance_in_email'), 10, 3);

            // Initialize session on WC loaded
            add_action('woocommerce_init', array($this, 'init_session'));
        }

        /**
         * Initialize WooCommerce session for insurance
         */
        public function init_session()
        {
            if (!WC()->session) {
                return;
            }

            // For forced insurance, always set to true
            if ($this->is_forced_insurance() && $this->is_insurance_enabled()) {
                $this->set_insurance_selection(true);
            }
        }

        /**
         * Check if insurance is enabled
         *
         * @return bool
         */
        public function is_insurance_enabled()
        {
            // Asuransi is locked on free licenses; a value saved during a trial or a
            // paid period must not keep charging the fee.
            if (!aw_shipping_feature_allowed('insurance')) {
                return false;
            }

            $options = aw_shipping_options();
            return ($options['insurance_enable'] ?? "no") === 'yes';
        }

        /**
         * Check if insurance is forced (mandatory)
         *
         * @return bool
         */
        private function is_forced_insurance()
        {
            $options = aw_shipping_options();
            return ($options['insurance_force_selection'] ?? 'optional') === 'forced';
        }

        /**
         * Check if the currently selected shipping method is AgenWebsite shipping.
         * Matches both the classic method (`agenwebsite_shipping`) and the zone-based
         * method (`agenwebsite_shipping_zone`).
         *
         * @return bool
         */
        private function is_agenwebsite_shipping_selected()
        {
            if (!WC()->session) {
                return false;
            }

            $chosen_methods = WC()->session->get('chosen_shipping_methods');
            if (empty($chosen_methods) || !is_array($chosen_methods)) {
                return false;
            }

            foreach ($chosen_methods as $chosen) {
                if (!is_string($chosen) || $chosen === '') {
                    continue;
                }
                if (strpos($chosen, 'agenwebsite_shipping') === 0) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Check if the given order uses an AgenWebsite shipping method.
         *
         * @param WC_Order $order
         * @return bool
         */
        private function order_uses_agenwebsite_shipping($order)
        {
            if (!$order || !method_exists($order, 'get_shipping_methods')) {
                return false;
            }

            foreach ($order->get_shipping_methods() as $method) {
                $method_id = $method->get_method_id();
                if (is_string($method_id) && strpos($method_id, 'agenwebsite_shipping') === 0) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Get insurance selection from session
         *
         * @return bool
         */
        public function get_insurance_selection()
        {
            // If forced, always return true
            if ($this->is_forced_insurance() && $this->is_insurance_enabled()) {
                return true;
            }

            // Get from session
            if (WC()->session) {
                return WC()->session->get(self::SESSION_KEY, false);
            }

            return false;
        }

        /**
         * Set insurance selection in session
         *
         * @param bool $selected
         */
        public function set_insurance_selection($selected)
        {
            if (WC()->session) {
                WC()->session->set(self::SESSION_KEY, (bool) $selected);
            }
        }

        /**
         * Clear insurance selection from session
         *
         * @param int $order_id
         */
        public function clear_insurance_session($order_id = 0)
        {
            if (WC()->session) {
                WC()->session->set(self::SESSION_KEY, null);
            }
        }

        /**
         * Calculate insurance from cart subtotal
         *
         * @param float|null $subtotal Optional subtotal, uses cart subtotal if not provided
         * @return float
         */
        private function calculate_checkout_insurance($subtotal = null)
        {
            if ($subtotal === null && WC()->cart) {
                $subtotal = WC()->cart->get_subtotal();
            }

            if (!$subtotal || $subtotal <= 0) {
                return 0;
            }

            $options = aw_shipping_options();
            $formula = floatval($options['insurance_formula'] ?? 0.05);
            $formula_plus = floatval($options['insurance_formula_plus'] ?? 5000);

            return ($subtotal * $formula) + $formula_plus;
        }

        /**
         * Customer-facing insurance label.
         *
         * Language settings (Ubah Bahasa tab) take priority over the Asuransi settings tab.
         *
         * @return string
         */
        private function get_insurance_label()
        {
            $options = aw_shipping_options();

            if (!empty($options['lang_insurance_label'])) {
                return $options['lang_insurance_label'];
            }

            return !empty($options['insurance_checkout_label']) ? $options['insurance_checkout_label'] : __('Asuransi Pengiriman', 'agenwebsite-shipping');
        }

        /**
         * Display insurance option at checkout
         */
        public function display_checkout_insurance()
        {
            // Check if insurance is enabled
            if (!$this->is_insurance_enabled()) {
                return;
            }

            // Check if cart exists
            if (!WC()->cart || WC()->cart->is_empty()) {
                return;
            }

            // When a non-AW shipping method is active, clear the optional
            // selection so the checkbox returns unchecked if the user switches back.
            $is_aw_shipping = $this->is_agenwebsite_shipping_selected();
            if (!$is_aw_shipping && !$this->is_forced_insurance() && $this->get_insurance_selection()) {
                $this->set_insurance_selection(false);
            }

            $options = aw_shipping_options();
            $subtotal = WC()->cart->get_subtotal();
            $insurance_price = $this->calculate_checkout_insurance($subtotal);

            if ($insurance_price <= 0) {
                return;
            }

            $insurance_price_formatted = wc_price($insurance_price);
            $is_forced = $this->is_forced_insurance();
            $is_selected = $is_aw_shipping ? $this->get_insurance_selection() : false;

            if ($is_forced) {
                $message = $options['insurance_label_mandatory'] ?? 'Pesanan ini di asuransikan seharga {harga}.';
                $message = str_replace('{harga}', $insurance_price_formatted, $message);

                wc_get_template(
                    'checkout/insurance-forced.php',
                    array(
                        'message' => $message,
                        'insurance_price' => $insurance_price,
                        'is_visible' => $is_aw_shipping,
                    ),
                    'agenwebsite-shipping',
                    untrailingslashit(aw_shipping_plugin_path()) . '/templates/'
                );
            } else {
                $message = $options['insurance_label'] ?? 'Asuransikan pesanan ini seharga {harga} ?';
                $message = str_replace('{harga}', $insurance_price_formatted, $message);

                wc_get_template(
                    'checkout/insurance-optional.php',
                    array(
                        'message' => $message,
                        'insurance_price' => $insurance_price,
                        'is_selected' => $is_selected,
                        'is_visible' => $is_aw_shipping,
                    ),
                    'agenwebsite-shipping',
                    untrailingslashit(aw_shipping_plugin_path()) . '/templates/'
                );
            }
        }

        /**
         * Update insurance selection from checkout form data
         *
         * @param string $posted_data
         */
        public function update_insurance_selection($posted_data)
        {
            if (!$this->is_insurance_enabled()) {
                $this->set_insurance_selection(false);
                return;
            }

            // If forced, always set to true
            if ($this->is_forced_insurance()) {
                $this->set_insurance_selection(true);
                return;
            }

            // Parse posted data
            parse_str($posted_data, $data);

            // Check if insurance checkbox is set
            $insurance_selected = isset($data['aw_checkout_insurance']) && $data['aw_checkout_insurance'] === 'yes';
            $this->set_insurance_selection($insurance_selected);
        }

        /**
         * AJAX handler for insurance toggle
         */
        public function ajax_update_insurance()
        {
            // Verify nonce
            if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'aw_checkout_insurance_nonce')) {
                wp_send_json_error(array('message' => 'Security check failed'));
                return;
            }

            if (!$this->is_insurance_enabled()) {
                $this->set_insurance_selection(false);
                wp_send_json_error(array('message' => 'Insurance is not available'));
                return;
            }

            // Don't allow toggling forced insurance
            if ($this->is_forced_insurance()) {
                wp_send_json_error(array('message' => 'Insurance is mandatory'));
                return;
            }

            $insurance_selected = isset($_POST['insurance_selected']) && $_POST['insurance_selected'] === 'true';
            $this->set_insurance_selection($insurance_selected);

            // Recalculate cart totals
            if (WC()->cart) {
                WC()->cart->calculate_totals();
            }

            wp_send_json_success(array(
                'message' => 'Insurance updated successfully',
                'selected' => $insurance_selected,
                'cart_total' => WC()->cart ? WC()->cart->get_total('edit') : 0
            ));
        }

        /**
         * Add insurance as a fee at checkout
         */
        public function add_insurance_fee_to_checkout()
        {
            // Only on checkout and cart pages
            if (!is_checkout() && !is_cart()) {
                return;
            }

            // Check if insurance is enabled
            if (!$this->is_insurance_enabled()) {
                return;
            }

            // Only add the fee when AgenWebsite shipping is the chosen method.
            if (!$this->is_agenwebsite_shipping_selected()) {
                return;
            }

            // Check if insurance is selected
            if (!$this->get_insurance_selection()) {
                return;
            }

            // Calculate insurance from subtotal
            $subtotal = WC()->cart->get_subtotal();
            $insurance_price = $this->calculate_checkout_insurance($subtotal);

            if ($insurance_price <= 0) {
                return;
            }

            $options = aw_shipping_options();
            $fee_label = $this->get_insurance_label();
            $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');

            // Add type indicator for forced insurance
            if ($this->is_forced_insurance()) {
                $fee_label .= ' (' . $required_label . ')';
            }

            // Add insurance as a fee (taxable)
            WC()->cart->add_fee($fee_label, $insurance_price, true);
        }

        /**
         * Save insurance data to order meta
         *
         * @param WC_Order $order
         * @param array $data
         */
        public function save_insurance_to_order_meta($order, $data)
        {
            // No fee was charged when insurance is off or locked for the license, so
            // don't record it either (Generate Resi reads _agenwebsite_has_insurance).
            if (!$this->is_insurance_enabled()) {
                return;
            }

            // Only persist insurance for orders that use AgenWebsite shipping.
            if (!$this->order_uses_agenwebsite_shipping($order)) {
                return;
            }

            // Check if insurance is selected
            if (!$this->get_insurance_selection()) {
                return;
            }

            // Calculate insurance from order subtotal
            $subtotal = $order->get_subtotal();
            $insurance_price = $this->calculate_checkout_insurance($subtotal);

            if ($insurance_price <= 0) {
                return;
            }

            // Save insurance data
            $order->update_meta_data('_agenwebsite_insurance_total', $insurance_price);
            $order->update_meta_data('_agenwebsite_has_insurance', 'yes');
            $order->update_meta_data('_agenwebsite_insurance_type', $this->is_forced_insurance() ? 'forced' : 'optional');
            $order->update_meta_data('_agenwebsite_insurance_subtotal_base', $subtotal);

            // Add order note
            $order->add_order_note(sprintf(
                __('Asuransi pengiriman ditambahkan: %s (dari subtotal %s)', 'agenwebsite-shipping'),
                wc_price($insurance_price),
                wc_price($subtotal)
            ));
        }

        /**
         * Display insurance details in order page
         *
         * @param WC_Order $order
         */
        public function display_insurance_in_order($order)
        {
            $has_insurance = $order->get_meta('_agenwebsite_has_insurance');
            $insurance_total = $order->get_meta('_agenwebsite_insurance_total');

            if ($has_insurance !== 'yes' || !$insurance_total) {
                return;
            }

            $insurance_type = $order->get_meta('_agenwebsite_insurance_type');
            $subtotal_base = $order->get_meta('_agenwebsite_insurance_subtotal_base');
            $options = aw_shipping_options();
            $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
            $optional_label = $options['lang_insurance_optional'] ?? __('Opsional', 'agenwebsite-shipping');
            ?>
            <div class="agenwebsite-insurance-order-details">
                <h2><?php echo esc_html($this->get_insurance_label()); ?></h2>
                <table class="woocommerce-table woocommerce-table--insurance-details shop_table">
                    <tbody>
                        <tr>
                            <th><?php _e('Status', 'agenwebsite-shipping'); ?></th>
                            <td>
                                <span class="agenwebsite-insurance-status-badge" style="background: #e8f5e9; color: #2e7d32; padding: 4px 8px; border-radius: 3px; font-size: 12px;">
                                    <?php echo $insurance_type === 'forced' ? $required_label : $optional_label; ?>
                                </span>
                            </td>
                        </tr>
                        <?php if ($subtotal_base) : ?>
                        <tr>
                            <th><?php _e('Dasar Perhitungan', 'agenwebsite-shipping'); ?></th>
                            <td><?php echo wc_price($subtotal_base); ?> (<?php _e('subtotal pesanan', 'agenwebsite-shipping'); ?>)</td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th><?php _e('Total Asuransi', 'agenwebsite-shipping'); ?></th>
                            <td><strong><?php echo wc_price($insurance_total); ?></strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <style>
                .agenwebsite-insurance-order-details {
                    margin: 20px 0;
                    padding: 20px;
                    background: #f8f9fa;
                    border-radius: 6px;
                }
                .agenwebsite-insurance-order-details h2 {
                    margin-top: 0;
                    font-size: 18px;
                }
                .agenwebsite-insurance-order-details table {
                    margin-bottom: 0;
                }
            </style>
            <?php
        }

        /**
         * Display insurance details in order emails
         *
         * @param WC_Order $order
         * @param bool $sent_to_admin
         * @param bool $plain_text
         */
        public function display_insurance_in_email($order, $sent_to_admin, $plain_text)
        {
            $has_insurance = $order->get_meta('_agenwebsite_has_insurance');
            $insurance_total = $order->get_meta('_agenwebsite_insurance_total');

            if ($has_insurance !== 'yes' || !$insurance_total) {
                return;
            }

            $insurance_type = $order->get_meta('_agenwebsite_insurance_type');
            $subtotal_base = $order->get_meta('_agenwebsite_insurance_subtotal_base');
            $options = aw_shipping_options();
            $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
            $optional_label = $options['lang_insurance_optional'] ?? __('Opsional', 'agenwebsite-shipping');
            $type_label = $insurance_type === 'forced' ? $required_label : $optional_label;

            if ($plain_text) {
                echo "\n" . $this->get_insurance_label() . "\n";
                echo "----------------------------------------\n";
                echo sprintf(__('Status: %s', 'agenwebsite-shipping'), $type_label) . "\n";
                if ($subtotal_base) {
                    echo sprintf(__('Dasar Perhitungan: %s (subtotal pesanan)', 'agenwebsite-shipping'), wc_price($subtotal_base)) . "\n";
                }
                echo sprintf(__('Total Asuransi: %s', 'agenwebsite-shipping'), wc_price($insurance_total)) . "\n";
                echo "----------------------------------------\n\n";
            } else {
                ?>
                <div style="margin-bottom: 40px;">
                    <h2 style="color: #2e7d32; font-size: 18px; margin-bottom: 15px;"><?php echo esc_html($this->get_insurance_label()); ?></h2>
                    <table cellspacing="0" cellpadding="6" style="width: 100%; border: 1px solid #e8f5e9; background: #fafafa;" border="1">
                        <tr>
                            <th style="text-align: left; border: 1px solid #e8f5e9; padding: 10px; background: #e8f5e9; color: #2e7d32; width: 40%;">
                                <?php _e('Status', 'agenwebsite-shipping'); ?>
                            </th>
                            <td style="text-align: left; border: 1px solid #e8f5e9; padding: 10px;">
                                <?php echo esc_html($type_label); ?>
                            </td>
                        </tr>
                        <?php if ($subtotal_base) : ?>
                        <tr>
                            <th style="text-align: left; border: 1px solid #e8f5e9; padding: 10px; background: #e8f5e9; color: #2e7d32;">
                                <?php _e('Dasar Perhitungan', 'agenwebsite-shipping'); ?>
                            </th>
                            <td style="text-align: left; border: 1px solid #e8f5e9; padding: 10px;">
                                <?php echo wc_price($subtotal_base); ?> (<?php _e('subtotal pesanan', 'agenwebsite-shipping'); ?>)
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th style="text-align: left; border: 1px solid #e8f5e9; padding: 10px; background: #e8f5e9; color: #2e7d32;">
                                <?php _e('Total Asuransi', 'agenwebsite-shipping'); ?>
                            </th>
                            <td style="text-align: left; border: 1px solid #e8f5e9; padding: 10px;">
                                <strong style="color: #4caf50;"><?php echo wc_price($insurance_total); ?></strong>
                            </td>
                        </tr>
                    </table>
                </div>
                <?php
            }
        }

        /**
         * Get total insurance amount for current cart (for API/external use)
         *
         * @return float
         */
        public function get_cart_insurance_total()
        {
            if (!$this->is_insurance_enabled() || !$this->get_insurance_selection()) {
                return 0;
            }

            if (!WC()->cart) {
                return 0;
            }

            return $this->calculate_checkout_insurance();
        }
    }

    new AWShipping_Insurance();
endif;
