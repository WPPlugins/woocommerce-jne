<?php
/**
 * AgenWebsite Shipping - Tracking Module
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Tracking')) :

    class AWShipping_Tracking
    {
        private $tracking_meta = '_woocommerce_agenwebsite_tracking_number';
        private $tracking_courier_meta = '_woocommerce_agenwebsite_tracking_courier';
        private $tracking_nonce = 'woocommerce_agenwebsite_tracking__nonce';
        private $tracking_action = 'woocommerce_agenwebsite_tracking_field';

        public function __construct()
        {
            add_action('add_meta_boxes', array(&$this, 'add_meta_box'));
            add_action('woocommerce_process_shop_order_meta', array($this, 'save'), 1);

            add_action('init', array(&$this, 'register_shipped_order_status'));
            add_action('init', array(&$this, 'register_waiting_awb_order_status'));
            add_filter('wc_order_statuses', array(&$this, 'add_shipped_status'));

            add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts'], 10);
            add_action('woocommerce_order_details_after_order_table', array(&$this, 'view_order'));
            
            // Add email hooks
            add_filter('woocommerce_email_classes', array($this, 'add_shipped_email_class'));
            
            // Add email actions for WooCommerce
            add_filter('woocommerce_email_actions', array($this, 'add_email_actions'));
        }

        public function add_meta_box($post_type)
        {
            $screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
                ? wc_get_page_screen_id( 'shop-order' )
                : 'shop_order';

            add_meta_box(
                'agenwebsite-shipping-tracking',
                __('AgenWebsite Shipping Tracking', 'agenwebsite-shipping'),
                array(&$this, 'render_meta_box'),
                $screen,
                'side',
                'high'
            );

            return true;
        }

        public function save($post_id)
        {
            if (!isset($_POST[$this->tracking_nonce]))
                return $post_id;

            $tracking_nonce = $_POST[$this->tracking_nonce];

            if (!wp_verify_nonce($tracking_nonce, $this->tracking_action))
                return $post_id;

            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
                return $post_id;

            if ('page' == $_POST['post_type']) {
                if (!current_user_can('edit_page', $post_id))
                    return $post_id;
            } else {
                if (!current_user_can('edit_post', $post_id))
                    return $post_id;
            }

            // Get order object for HPOS compatibility
            $order = wc_get_order($post_id);
            if (!$order) {
                return $post_id;
            }

            // AWB from fulfillment system is read-only — don't overwrite
            $is_fulfillment = !empty($order->get_meta('_aw_fulfillment_reference_id', true));
            if ($is_fulfillment) {
                return $post_id;
            }

            // Save tracking number using HPOS-compatible methods
            $input = sanitize_text_field($_POST['agenwebsite_awb_number']);
            $order->update_meta_data($this->tracking_meta, $input);

            // Save tracking courier using HPOS-compatible methods
            $inputTrackingCourier = sanitize_text_field($_POST['tracking_courier_name']);
            $order->update_meta_data($this->tracking_courier_meta, $inputTrackingCourier);

            // Sync to fulfillment meta so the Resi column and Packing Slip work
            if (!empty($input)) {
                $order->update_meta_data('_aw_fulfillment_tracking_number', $input);
                $order->update_meta_data('_aw_fulfillment_courier', $inputTrackingCourier);
                $order->update_meta_data('_aw_fulfillment_status', 'shipped');
            } else {
                $order->delete_meta_data('_aw_fulfillment_tracking_number');
                $order->delete_meta_data('_aw_fulfillment_courier');
                $current_status = $order->get_meta('_aw_fulfillment_status', true);
                if (strtolower($current_status) === 'shipped') {
                    $order->delete_meta_data('_aw_fulfillment_status');
                }
            }

            // Save the order
            $order->save();

            return true;
        }

        public function render_meta_box($post_or_order_object)
        {
            // Handle both WP_Post and WC_Order objects for HPOS compatibility
            $order = ($post_or_order_object instanceof WP_Post) 
                ? wc_get_order($post_or_order_object->ID) 
                : $post_or_order_object;

            if (!$order || !($order instanceof WC_Order)) {
                echo '<p>Order not found.</p>';
                return;
            }

            // Check license validation
            $validation = aw_shipping_validate_get_license();
            $is_free = (is_array($validation) && $validation['type'] == 'free');

            if ($is_free) {
                echo '<div class="aw-premium-feature-notice">';
                echo '<div class="aw-premium-content">';
                echo '<h4>Premium Feature</h4>';
                echo '<p>Package tracking is available in the <strong>PRO version</strong>. Upgrade to unlock advanced tracking capabilities and provide better customer experience.</p>';
                echo '<a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=tracking-upgrade-button" target="_blank" class="aw-button aw-button-primary aw-button-small">Upgrade to PRO</a>';
                echo '</div>';
                echo '</div>';
                return;
            }

            $order_shipping_methods = $order->get_shipping_methods();
            $shipping_method = @array_shift($order_shipping_methods);
            $courier = $shipping_method ? $shipping_method->get_meta('courier') : '';

            // Get tracking meta using HPOS-compatible methods
            $selected_courier = $order->get_meta($this->tracking_courier_meta);
            $selected_courier = !empty($selected_courier) ? $selected_courier : $courier;

            $options = aw_shipping_options();
            $master_courier = aw_shipping_data('couriers');
            $list_courier = $options['courier'];

            // nonce field for the agenwebsite tracking
            wp_nonce_field($this->tracking_action, $this->tracking_nonce);

            // Get tracking number using HPOS-compatible methods
            $value_tracking = $order->get_meta($this->tracking_meta);

            // Disable fields if AWB came from the fulfillment system
            $is_fulfillment = !empty($order->get_meta('_aw_fulfillment_reference_id', true));
            $disabled = $is_fulfillment ? ' disabled' : '';

            // Start Wrapper
            echo '<div class="agenwebsite-shipping_wrapper">' . "\n";

            $options = aw_shipping_options();
            $tracking_label = $options['lang_tracking_label'] ?? __('Nomor Resi', 'agenwebsite-shipping');

            echo '<div class="form-wrap"><div class="form-field">' . "\n";
            // Create meta box content
            echo '<label for="agenwebsite_awb_number">' . esc_html($tracking_label) . '</label>' . "\n";
            echo '<input type="text" name="agenwebsite_awb_number" id="agenwebsite_awb_number" value="' . esc_attr($value_tracking) . '" placeholder="Masukkan nomor resi"' . $disabled . ' />' . "\n";

            echo '</div></div>' . "\n";

            echo '<div class="form-wrap"><div class="form-field">' . "\n";
            // Create meta box content
            echo '<label for="tracking_courier_name">Kurir</label>' . "\n";
            echo '<select name="tracking_courier_name" id="tracking_courier_name" style="width: 100%"' . $disabled . '>';
            foreach ($master_courier as $courier) {
                if (!in_array($courier['id'], $list_courier)) continue;
                echo '<option value="' . $courier['id'] . '" ' . selected($courier['id'], $selected_courier, true) . '>' . $courier['title'] . '</option>';
            }
            echo '</select>';


            echo '</div></div>' . "\n";

            if (!empty($value_tracking)) {
                $track_nonce = wp_create_nonce('aw_shipping_nonce');
                echo '<div class="form-wrap" style="margin-top: 8px;">';
                echo '<button type="button" class="button button-primary" id="aw-metabox-track-btn" data-order-id="' . esc_attr($order->get_id()) . '" data-nonce="' . esc_attr($track_nonce) . '" style="width: 100%;">';
                echo '<span class="dashicons dashicons-search" style="vertical-align: middle; margin-top: -2px;"></span> ' . esc_html__('Track', 'agenwebsite-shipping');
                echo '</button>';
                echo '</div>' . "\n";
            }

            do_action('woocommerce_agenwebsite_tracking_meta_box');
            // End Wrapper
            echo '</div>' . "\n";

            if (!empty($value_tracking)) {
                include aw_shipping_plugin_path() . '/views/modals/tracking-modal.php';
                ?>
                <script>
                jQuery(function($) {
                    $('#aw-metabox-track-btn').on('click', function(e) {
                        e.preventDefault();
                        var $modal = $('#aw-tracking-modal');
                        var $body = $('#aw-tracking-modal-body');
                        var orderId = $(this).data('order-id');
                        var nonce = $(this).data('nonce');

                        $body.html('<div style="text-align:center;padding:40px 0;"><span class="spinner is-active" style="float:none;"></span><p>Memuat data tracking...</p></div>');
                        $modal.show();

                        $.ajax({
                            url: '<?php echo esc_url(admin_url('admin-ajax.php')); ?>',
                            type: 'POST',
                            data: {
                                action: 'agenwebsite_shipping_tracking',
                                order_id: orderId,
                                nonce: nonce
                            },
                            success: function(response) {
                                if (response.status === 'success') {
                                    $body.html(response.message);
                                } else {
                                    $body.html('<div class="error-tracking">' + (response.message || 'Gagal mengambil data tracking.') + '</div>');
                                }
                            },
                            error: function() {
                                $body.html('<div class="error-tracking">Gagal menghubungi server. Silakan coba lagi.</div>');
                            }
                        });
                    });

                    $(document).on('click', '#aw-tracking-modal [data-dismiss="modal"], #aw-tracking-modal .aw-modal-overlay', function() {
                        $('#aw-tracking-modal').hide();
                    });

                    $(document).on('keydown', function(e) {
                        if (e.key === 'Escape') $('#aw-tracking-modal:visible').hide();
                    });
                });
                </script>
                <?php
            }
        }

        public function register_shipped_order_status()
        {
            register_post_status('wc-shipped', array(
                'label' => 'Shipped',
                'public' => true,
                'exclude_from_search' => false,
                'show_in_admin_all_list' => true,
                'show_in_admin_status_list' => true,
                'label_count' => _n_noop('Shipped <span class="count">(%s)</span>', 'Shipped <span class="count">(%s)</span>')
            ));
        }

        public function register_waiting_awb_order_status()
        {
            register_post_status('wc-waiting_awb', array(
                'label' => 'Menunggu Resi',
                'public' => true,
                'exclude_from_search' => false,
                'show_in_admin_all_list' => true,
                'show_in_admin_status_list' => true,
                'label_count' => _n_noop('Menunggu Resi <span class="count">(%s)</span>', 'Menunggu Resi <span class="count">(%s)</span>')
            ));
        }

        public function add_shipped_status($order_statuses)
        {
            $new_order_statuses = array();
            // add new order status after on-hold
            foreach ($order_statuses as $key => $status) {
                $new_order_statuses[$key] = $status;
                if ('wc-on-hold' === $key) {
                    $new_order_statuses['wc-waiting_awb'] = 'Menunggu Resi';
                    $new_order_statuses['wc-shipped'] = 'Shipped';
                }
            }
            return $new_order_statuses;
        }

        public function enqueue_scripts()
        {
            if (is_view_order_page()) {
                wp_enqueue_style('aw-shipping-tracking', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping-tracking.css', array('select2'), AW_SHIPPING_VERSION, 'all');
                wp_enqueue_script('aw-shipping-tracking', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping-tracking.js', array('jquery', 'select2'), AW_SHIPPING_VERSION, true);

                $localize = [
                    'ajax_url' => admin_url('admin-ajax.php'),
                    '_wpnonce' => wp_create_nonce('aw_shipping_nonce'),
                ];
                wp_localize_script('aw-shipping-tracking', 'aw_shipping', $localize);
            }
        }

        public function view_order($order)
        {
            $this->display_tracking_info($order, true);
        }

        public function display_tracking_info($order, $show_tracking = false, $to_email = false)
        {
            // Ensure we have an order object for HPOS compatibility
            if (!is_object($order)) {
                $order = wc_get_order($order);
                if (!$order) return;
            }
            
            $orderid = $order->get_id();
            // Get tracking number using HPOS-compatible method
            $tracking_number = $order->get_meta($this->tracking_meta);

            // check if tracking number is empty
            if (!$tracking_number) return;

            // Check license validation
            $validation = aw_shipping_validate_get_license();
            $is_free = (is_array($validation) && $validation['type'] == 'free');

            if ($is_free) {
                echo '<div class="aw-frontend-premium-notice">';
                echo '<div class="aw-premium-icon">🔒</div>';
                echo '<div class="aw-premium-text">';
                echo '<h4>Tracking Available in PRO</h4>';
                echo '<p>Package tracking is a premium feature. <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=tracking-inline-upgrade" target="_blank">Upgrade to PRO</a> to unlock advanced tracking capabilities.</p>';
                echo '</div>';
                echo '</div>';
                return;
            }

            $tracking_option = aw_shipping_options();

            $message = $tracking_option['tracking_message'] ?? 'Pesanan Anda dikirimkan melalui: <strong>[agenwebsite_tracking_title]</strong> <br/>Nomor resi untuk pesanan Anda: <strong>[agenwebsite_tracking_number]</strong>';

            $tracking_name = $order->get_shipping_method();
            $order_shipping_methods = $order->get_shipping_methods();
            $shipping_method = @array_shift($order_shipping_methods);
            $courier = $shipping_method->get_meta('courier');

            // Get selected courier using HPOS-compatible method
            $selected_courier = $order->get_meta($this->tracking_courier_meta);
            $selected_courier = !empty($selected_courier) ? $selected_courier : $courier;

            $shortcode = array(
                '[agenwebsite_tracking_title]' => $tracking_name,
                '[agenwebsite_tracking_number]' => $tracking_number
            );
            echo '<div class="tracking-order-">';
            echo wpautop(str_replace(array_keys($shortcode), array_values($shortcode), $message));
            if ($show_tracking) {
                $button = $tracking_option['tracking_button'] ?? 'Lacak Pesanan';
                $result = '';
                $class = 'view-order-tracking';

                ob_start();
                wc_get_template('tracking/agenwebsite-tracking.php', array(
                    'class' => $class,
                    'order_id' => $orderid,
                    'noresi' => $tracking_number,
                    'courier' => $selected_courier,
                    'button' => $button,
                    'result' => $result,
                    'checkout_url' => $order->get_view_order_url()
                ), sprintf('agenwebsite-shipping'), untrailingslashit(aw_shipping_plugin_path()) . '/templates/');

                $output = ob_get_clean();
                echo $output;
            }

            if ($to_email) {
                $button = $tracking_option['lang_tracking_button'] ?? __('Lacak Resi', 'agenwebsite-shipping');
                ob_start();
                wc_get_template('tracking/agenwebsite-tracking-button.php', array(
                    'button' => $button,
                    'checkout_url' => $order->get_view_order_url()
                ), sprintf('agenwebsite-shipping'), untrailingslashit(aw_shipping_plugin_path()) . '/templates/');

                $output = ob_get_clean();
                echo $output;
            }
            echo '</div>';
        }
        
        /**
         * Add shipped email to WooCommerce email classes
         */
        public function add_shipped_email_class($email_classes)
        {
            // Include the shipped email class
            require_once dirname(__FILE__) . '/emails/class-wc-email-customer-shipped-order.php';
            
            // Add the email class to the list of email classes
            $email_classes['WC_Email_Customer_Shipped_Order'] = new WC_Email_Customer_Shipped_Order();
            
            return $email_classes;
        }
        
        
        /**
         * Add email actions for WooCommerce
         */
        public function add_email_actions($actions)
        {
            $actions[] = 'woocommerce_order_status_shipped';
            return $actions;
        }
        
        /**
         * Get email tracking message
         */
        public function get_email_tracking_message($order)
        {
            $tracking_option = aw_shipping_options();
            
            // Get default or custom email message - using same shortcode format
            $default_message = "Pesanan Anda dengan nomor #[order_number] telah dikirim.\n\nNomor Resi: [agenwebsite_tracking_number]\nKurir: [agenwebsite_tracking_title]\n\nAnda dapat melacak paket Anda dengan mengklik tombol di bawah ini.";
            
            $message = isset($tracking_option['tracking_email_message']) 
                ? $tracking_option['tracking_email_message'] 
                : $default_message;
            
            // Get tracking details
            $tracking_number = $order->get_meta($this->tracking_meta);
            $tracking_name = $order->get_shipping_method();
            $order_shipping_methods = $order->get_shipping_methods();
            $shipping_method = @array_shift($order_shipping_methods);
            $courier = $shipping_method ? $shipping_method->get_meta('courier') : '';
            
            $selected_courier = $order->get_meta($this->tracking_courier_meta);
            $selected_courier = !empty($selected_courier) ? $selected_courier : $courier;
            
            // Get courier name
            $master_courier = aw_shipping_data('couriers');
            $courier_name = $selected_courier;
            foreach ($master_courier as $c) {
                if ($c['id'] == $selected_courier) {
                    $courier_name = $c['title'];
                    break;
                }
            }
            
            // Replace shortcodes
            $shortcode = array(
                '[order_number]' => $order->get_order_number(),
                '[agenwebsite_tracking_title]' => $courier_name,
                '[agenwebsite_tracking_number]' => $tracking_number
            );
            
            return str_replace(array_keys($shortcode), array_values($shortcode), $message);
        }
    }

    new AWShipping_Tracking();

endif;