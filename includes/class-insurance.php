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

            $product = new WC_Product($post->ID);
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
            
            $product = new WC_Product($product_id);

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
                
                // Add insurance price to product price
                $insurance_per_item = $cart_item['agenwebsite_asuransi_price'] / $cart_item['quantity'];
                $original_price = $cart_item['data']->get_price();
                $cart_item['data']->set_price($original_price + $insurance_per_item);
            }

            return $cart_item;
        }

        public function get_item_data($item_data, $cart_item)
        {
            if (!empty($cart_item['agenwebsite_asuransi'])) {
                $price = $cart_item['agenwebsite_asuransi_price'];
                $type_label = ($cart_item['agenwebsite_asuransi_type'] ?? 'forced') == 'forced' ? ' (Wajib)' : '';
                
                $item_data[] = array(
                    'name' => sprintf(__('Asuransi Pengiriman%s', 'agenwebsite-shipping'), $type_label),
                    'value' => wc_price($price),
                    'display' => wc_price($price)
                );
            }

            return $item_data;
        }

        public function add_cart_item($cart_item)
        {
            if (!empty($cart_item['agenwebsite_asuransi']) && !empty($cart_item['agenwebsite_asuransi_price'])) {
                $insurance_per_item = $cart_item['agenwebsite_asuransi_price'] / $cart_item['quantity'];
                $original_price = $cart_item['data']->get_price();
                $cart_item['data']->set_price($original_price + $insurance_per_item);
            }

            return $cart_item;
        }

        public function add_order_item_meta($item_id, $cart_item)
        {
            if (!empty($cart_item['agenwebsite_asuransi'])) {
                $type_label = ($cart_item['agenwebsite_asuransi_type'] ?? 'forced') == 'forced' ? ' (Wajib)' : '';
                wc_add_order_item_meta($item_id, __('Asuransi Produk' . $type_label, 'agenwebsite-shipping'), wc_price($cart_item['agenwebsite_asuransi_price']));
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

    }

    new AWShipping_Insurance();
endif;