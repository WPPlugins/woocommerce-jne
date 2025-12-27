<?php
/**
 * AgenWebsite Shipping - Insurance Module
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Insurance')) :

    class AWShipping_Insurance
    {
        public function __construct()
        {
            add_action('woocommerce_after_add_to_cart_button', array(&$this, 'asuransi_html'), 10);

            add_filter('woocommerce_add_cart_item_data', array(&$this, 'add_cart_item_data'), 10, 2);
            add_filter('woocommerce_get_cart_item_from_session', array(&$this, 'get_cart_item_from_session'), 10, 2);
            add_filter('woocommerce_get_item_data', array(&$this, 'get_item_data'), 10, 2);
            add_action('woocommerce_new_order_item', array(&$this, 'add_order_item_meta'), 10, 2);

            // Add AJAX handler for insurance selection
            add_action('wp_ajax_aw_insurance_update', array(&$this, 'ajax_update_insurance'));
            add_action('wp_ajax_nopriv_aw_insurance_update', array(&$this, 'ajax_update_insurance'));

            // Add insurance as fee at checkout instead of modifying product price
            add_action('woocommerce_cart_calculate_fees', array(&$this, 'add_insurance_fee_to_checkout'));

            // Save insurance data to order meta
            add_action('woocommerce_checkout_create_order', array(&$this, 'save_insurance_to_order_meta'), 10, 2);

            // Display insurance in order details
            add_action('woocommerce_order_details_after_order_table', array(&$this, 'display_insurance_in_order'));

            // Add insurance to order emails
            add_action('woocommerce_email_after_order_table', array(&$this, 'display_insurance_in_email'), 10, 3);
        }

        public function asuransi_is($post_id)
        {
            $options = aw_shipping_options();

            return ($options['insurance_enable'] ?? "no") == 'yes' ? true : false;
        }
        
        private function is_forced_insurance()
        {
            $options = aw_shipping_options();
            return ($options['insurance_force_selection'] ?? 'optional') == 'forced';
        }

        private function get_asuransi_price($product_price)
        {
            $options = aw_shipping_options();
            $formula = floatval($options['insurance_formula'] ?? 0.05);
            $formula_plus = floatval($options['insurance_formula_plus'] ?? 5000);

            return ($product_price * $formula) + $formula_plus;
        }

        public function asuransi_html()
        {
            global $post;

            $options = aw_shipping_options();

            /** @var array $asuransi_is */
            $asuransi_is = $this->asuransi_is($post->ID);

            $product = wc_get_product($post->ID);

            // Validate product exists and is valid
            if (!$product || !$product->exists()) {
                return;
            }

            // For variable products, skip insurance display on main form
            // (it will be handled per variation)
            if ($product->is_type('variable')) {
                return;
            }

            $product_price = $product->get_price();
            $asuransi_price = $this->get_asuransi_price($product_price);
            $asuransi_price_formatted = wc_price($asuransi_price);

            $is_forced = $this->is_forced_insurance();

            if ($asuransi_is && $asuransi_price > 0) {
                if ($is_forced) {
                    // Forced insurance - show mandatory message
                    $message_required = $options['insurance_label_mandatory'] ?? 'Produk ini di asuransikan seharga {harga}.';
                    $message_required = str_replace('{harga}', $asuransi_price_formatted, $message_required);
                    
                    wc_get_template('agenwebsite-asuransi-forced.php', array(
                        'message_agenwebsite_asuransi' => $message_required,
                        'insurance_price' => $asuransi_price,
                    ), sprintf('agenwebsite-shipping'), untrailingslashit(aw_shipping_plugin_path()) . '/templates/');
                } else {
                    // Optional insurance - show checkbox
                    $message_optional = $options['insurance_label'] ?? 'Asuransikan produk ini seharga {harga} ?';
                    $message_optional = str_replace('{harga}', $asuransi_price_formatted, $message_optional);
                    
                    wc_get_template('agenwebsite-asuransi-optional.php', array(
                        'message_agenwebsite_asuransi' => $message_optional,
                        'insurance_price' => $asuransi_price,
                        'product_id' => $post->ID,
                    ), sprintf('agenwebsite-shipping'), untrailingslashit(aw_shipping_plugin_path()) . '/templates/');
                }
            }
        }

        public function add_cart_item_data($cart_item_meta, $product_id)
        {
            $asuransi_is = $this->asuransi_is($product_id);
            $is_forced = $this->is_forced_insurance();

            $product = wc_get_product($product_id);

            // Validate product exists
            if (!$product || !$product->exists()) {
                return $cart_item_meta;
            }

            if ($asuransi_is) {
                // For forced insurance, always add it
                if ($is_forced) {
                    $cart_item_meta['agenwebsite_asuransi'] = true;
                    $cart_item_meta['agenwebsite_asuransi_price'] = $this->get_asuransi_price($product->get_price());
                    $cart_item_meta['agenwebsite_asuransi_type'] = 'forced';
                } 
                // For optional insurance, check if user selected it
                else if (isset($_POST['agenwebsite_insurance_checkbox']) && $_POST['agenwebsite_insurance_checkbox'] == 'yes') {
                    $cart_item_meta['agenwebsite_asuransi'] = true;
                    $cart_item_meta['agenwebsite_asuransi_price'] = $this->get_asuransi_price($product->get_price());
                    $cart_item_meta['agenwebsite_asuransi_type'] = 'optional';
                }
            }

            return $cart_item_meta;
        }

        public function get_cart_item_from_session($cart_item, $values)
        {
            if (!empty($values['agenwebsite_asuransi']) && !empty($values['agenwebsite_asuransi_price'])) {
                $cart_item['agenwebsite_asuransi'] = true;
                $cart_item['agenwebsite_asuransi_price'] = $values['agenwebsite_asuransi_price'];
                $cart_item['agenwebsite_asuransi_type'] = $values['agenwebsite_asuransi_type'] ?? 'forced';

                // Don't modify product price - insurance will be added as a separate fee at checkout
            }

            return $cart_item;
        }

        public function get_item_data($item_data, $cart_item)
        {
            if (!empty($cart_item['agenwebsite_asuransi'])) {
                $price = $cart_item['agenwebsite_asuransi_price'];
                $options = aw_shipping_options();
                $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
                $insurance_label = $options['lang_insurance_label'] ?? __('Asuransi Pengiriman', 'agenwebsite-shipping');
                $type_label = ($cart_item['agenwebsite_asuransi_type'] ?? 'forced') == 'forced' ? ' (' . $required_label . ')' : '';

                $item_data[] = array(
                    'name' => $insurance_label . $type_label,
                    'value' => wc_price($price),
                    'display' => wc_price($price)
                );
            }

            return $item_data;
        }

        public function add_order_item_meta($item_id, $cart_item)
        {
            if (!empty($cart_item['agenwebsite_asuransi'])) {
                $options = aw_shipping_options();
                $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
                $product_label = $options['lang_insurance_product'] ?? __('Asuransi Produk', 'agenwebsite-shipping');
                $type_label = ($cart_item['agenwebsite_asuransi_type'] ?? 'forced') == 'forced' ? ' (' . $required_label . ')' : '';
                wc_add_order_item_meta($item_id, $product_label . $type_label, wc_price($cart_item['agenwebsite_asuransi_price']));
            }
        }
        
        public function ajax_update_insurance()
        {
            // Verify nonce
            if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'aw_shipping_nonce')) {
                wp_die('Security check failed');
            }
            
            $cart_item_key = $_POST['cart_item_key'] ?? '';
            $insurance_selected = $_POST['insurance_selected'] ?? false;
            
            if ($cart_item_key) {
                $cart = WC()->cart->get_cart();
                
                if (isset($cart[$cart_item_key])) {
                    if ($insurance_selected == 'true') {
                        // Add insurance
                        $product = $cart[$cart_item_key]['data'];
                        $insurance_price = $this->get_asuransi_price($product->get_price());
                        
                        WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi'] = true;
                        WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi_price'] = $insurance_price;
                        WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi_type'] = 'optional';
                    } else {
                        // Remove insurance
                        unset(WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi']);
                        unset(WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi_price']);
                        unset(WC()->cart->cart_contents[$cart_item_key]['agenwebsite_asuransi_type']);
                    }
                    
                    WC()->cart->calculate_totals();
                    
                    wp_send_json_success(array(
                        'message' => 'Insurance updated successfully',
                        'cart_total' => WC()->cart->get_cart_total()
                    ));
                }
            }
            
            wp_send_json_error('Invalid request');
        }

        /**
         * Add insurance as a fee at checkout instead of modifying product prices
         */
        public function add_insurance_fee_to_checkout()
        {
            if (!is_checkout() && !is_cart()) {
                return;
            }

            $total_insurance = 0;
            $has_forced = false;
            $has_optional = false;

            // Calculate total insurance from all cart items
            foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
                if (!empty($cart_item['agenwebsite_asuransi']) && !empty($cart_item['agenwebsite_asuransi_price'])) {
                    $total_insurance += $cart_item['agenwebsite_asuransi_price'];

                    if (($cart_item['agenwebsite_asuransi_type'] ?? 'forced') == 'forced') {
                        $has_forced = true;
                    } else {
                        $has_optional = true;
                    }
                }
            }

            if ($total_insurance > 0) {
                $options = aw_shipping_options();
                $fee_label = $options['insurance_checkout_label'] ?? ($options['lang_insurance_label'] ?? 'Asuransi Pengiriman');
                $required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
                $optional_label = $options['lang_insurance_optional'] ?? __('Opsional', 'agenwebsite-shipping');

                // Add type indicator if mixed or forced
                if ($has_forced && $has_optional) {
                    $fee_label .= ' (' . $required_label . ' & ' . $optional_label . ')';
                } elseif ($has_forced) {
                    $fee_label .= ' (' . $required_label . ')';
                }

                // Add insurance as a fee
                WC()->cart->add_fee($fee_label, $total_insurance, true);
            }
        }

        /**
         * Save insurance data to order meta
         */
        public function save_insurance_to_order_meta($order, $data)
        {
            $total_insurance = 0;
            $insurance_items = array();

            // Collect insurance data from cart items
            foreach (WC()->cart->get_cart() as $cart_item_key => $cart_item) {
                if (!empty($cart_item['agenwebsite_asuransi']) && !empty($cart_item['agenwebsite_asuransi_price'])) {
                    $product = $cart_item['data'];
                    $product_name = $product->get_name();

                    $insurance_items[] = array(
                        'product_id' => $cart_item['product_id'],
                        'product_name' => $product_name,
                        'insurance_price' => $cart_item['agenwebsite_asuransi_price'],
                        'insurance_type' => $cart_item['agenwebsite_asuransi_type'] ?? 'forced',
                        'quantity' => $cart_item['quantity']
                    );

                    $total_insurance += $cart_item['agenwebsite_asuransi_price'];
                }
            }

            if ($total_insurance > 0) {
                // Save total insurance amount
                $order->update_meta_data('_agenwebsite_insurance_total', $total_insurance);

                // Save detailed insurance items
                $order->update_meta_data('_agenwebsite_insurance_items', $insurance_items);

                // Save insurance status
                $order->update_meta_data('_agenwebsite_has_insurance', 'yes');

                // Add order note
                $order->add_order_note(sprintf(
                    __('Asuransi pengiriman ditambahkan: %s', 'agenwebsite-shipping'),
                    wc_price($total_insurance)
                ));
            }
        }

        /**
         * Display insurance details in order page
         */
        public function display_insurance_in_order($order)
        {
            $insurance_total = $order->get_meta('_agenwebsite_insurance_total');
            $insurance_items = $order->get_meta('_agenwebsite_insurance_items');

            if ($insurance_total && $insurance_items) {
                ?>
                <div class="agenwebsite-insurance-order-details">
                    <h2><?php _e('Detail Asuransi Pengiriman', 'agenwebsite-shipping'); ?></h2>
                    <table class="woocommerce-table woocommerce-table--insurance-details shop_table">
                        <thead>
                            <tr>
                                <th><?php _e('Produk', 'agenwebsite-shipping'); ?></th>
                                <th><?php _e('Tipe Asuransi', 'agenwebsite-shipping'); ?></th>
                                <th><?php _e('Jumlah', 'agenwebsite-shipping'); ?></th>
                                <th><?php _e('Harga Asuransi', 'agenwebsite-shipping'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($insurance_items as $item) : ?>
                                <tr>
                                    <td><?php echo esc_html($item['product_name']); ?></td>
                                    <td><?php echo $item['insurance_type'] == 'forced' ? __('Wajib', 'agenwebsite-shipping') : __('Opsional', 'agenwebsite-shipping'); ?></td>
                                    <td><?php echo esc_html($item['quantity']); ?></td>
                                    <td><?php echo wc_price($item['insurance_price']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3"><?php _e('Total Asuransi', 'agenwebsite-shipping'); ?></th>
                                <th><?php echo wc_price($insurance_total); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php
            }
        }

        /**
         * Display insurance details in order emails
         */
        public function display_insurance_in_email($order, $sent_to_admin, $plain_text)
        {
            $insurance_total = $order->get_meta('_agenwebsite_insurance_total');
            $insurance_items = $order->get_meta('_agenwebsite_insurance_items');

            if ($insurance_total && $insurance_items) {
                if ($plain_text) {
                    echo "\n" . __('Detail Asuransi Pengiriman', 'agenwebsite-shipping') . "\n";
                    echo "----------------------------------------\n";

                    foreach ($insurance_items as $item) {
                        $type = $item['insurance_type'] == 'forced' ? __('Wajib', 'agenwebsite-shipping') : __('Opsional', 'agenwebsite-shipping');
                        echo sprintf(
                            "%s - %s - Qty: %s - %s\n",
                            $item['product_name'],
                            $type,
                            $item['quantity'],
                            wc_price($item['insurance_price'])
                        );
                    }

                    echo sprintf("\n" . __('Total Asuransi: %s', 'agenwebsite-shipping'), wc_price($insurance_total)) . "\n";
                    echo "----------------------------------------\n";
                } else {
                    ?>
                    <div style="margin-bottom: 40px;">
                        <h2><?php _e('Detail Asuransi Pengiriman', 'agenwebsite-shipping'); ?></h2>
                        <table cellspacing="0" cellpadding="6" style="width: 100%; border: 1px solid #eee;" border="1">
                            <thead>
                                <tr>
                                    <th style="text-align:left; border: 1px solid #eee;"><?php _e('Produk', 'agenwebsite-shipping'); ?></th>
                                    <th style="text-align:left; border: 1px solid #eee;"><?php _e('Tipe', 'agenwebsite-shipping'); ?></th>
                                    <th style="text-align:left; border: 1px solid #eee;"><?php _e('Qty', 'agenwebsite-shipping'); ?></th>
                                    <th style="text-align:left; border: 1px solid #eee;"><?php _e('Asuransi', 'agenwebsite-shipping'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($insurance_items as $item) : ?>
                                    <tr>
                                        <td style="text-align:left; border: 1px solid #eee;"><?php echo esc_html($item['product_name']); ?></td>
                                        <td style="text-align:left; border: 1px solid #eee;">
                                            <?php echo $item['insurance_type'] == 'forced' ? __('Wajib', 'agenwebsite-shipping') : __('Opsional', 'agenwebsite-shipping'); ?>
                                        </td>
                                        <td style="text-align:left; border: 1px solid #eee;"><?php echo esc_html($item['quantity']); ?></td>
                                        <td style="text-align:left; border: 1px solid #eee;"><?php echo wc_price($item['insurance_price']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3" style="text-align:left; border: 1px solid #eee;">
                                        <strong><?php _e('Total Asuransi', 'agenwebsite-shipping'); ?></strong>
                                    </th>
                                    <th style="text-align:left; border: 1px solid #eee;">
                                        <strong><?php echo wc_price($insurance_total); ?></strong>
                                    </th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <?php
                }
            }
        }

        /**
         * Get total insurance amount for current cart
         */
        public function get_cart_insurance_total()
        {
            $total = 0;

            foreach (WC()->cart->get_cart() as $cart_item) {
                if (!empty($cart_item['agenwebsite_asuransi']) && !empty($cart_item['agenwebsite_asuransi_price'])) {
                    $total += $cart_item['agenwebsite_asuransi_price'];
                }
            }

            return $total;
        }

    }

    new AWShipping_Insurance();
endif;