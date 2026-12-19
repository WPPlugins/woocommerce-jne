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

            // A fulfillment order whose real AWB already exists is read-only — never
            // overwrite an API-generated resi. But while it is still waiting for the AWB
            // (PENDING_PAYMENT / WAITING_AWB, no tracking number yet) the merchant may
            // record a resi manually here.
            $is_fulfillment = !empty($order->get_meta('_aw_fulfillment_reference_id', true));
            $has_awb        = !empty($order->get_meta('_aw_fulfillment_tracking_number', true));
            if ($is_fulfillment && $has_awb) {
                return $post_id;
            }

            // Resolve the courier. A "__custom__" selection means the merchant typed a
            // free-text courier name that AgenWebsite cannot track (marketplace express,
            // local courier, etc.) — flag the order as untrackable so the tracking UIs
            // and the polling cron skip it.
            $selected_courier = isset($_POST['tracking_courier_name']) ? sanitize_text_field($_POST['tracking_courier_name']) : '';
            if ($selected_courier === '__custom__') {
                $courier_value  = isset($_POST['tracking_courier_custom']) ? sanitize_text_field($_POST['tracking_courier_custom']) : '';
                $is_untrackable = ($courier_value !== '');
            } else {
                $courier_value  = $selected_courier;
                $is_untrackable = false;
            }

            // Save tracking number + courier using HPOS-compatible methods
            $input = isset($_POST['agenwebsite_awb_number']) ? sanitize_text_field($_POST['agenwebsite_awb_number']) : '';
            $order->update_meta_data($this->tracking_meta, $input);
            $order->update_meta_data($this->tracking_courier_meta, $courier_value);

            if ($is_untrackable) {
                $order->update_meta_data('_aw_fulfillment_untrackable', 'yes');
            } else {
                $order->delete_meta_data('_aw_fulfillment_untrackable');
            }

            if ($is_fulfillment) {
                // Manual AWB for an order still waiting on the automated flow. Record the
                // resi + courier directly into the fulfillment meta and flag it manual so a
                // late webhook won't clobber it (see apply_awb_to_order's guard). We do NOT
                // call update_status here — WooCommerce applies the order-status field later
                // in the same save (priority 40), so it would just override us.
                if (!empty($input)) {
                    $order->update_meta_data('_aw_fulfillment_tracking_number', $input);
                    $order->update_meta_data('_aw_fulfillment_courier', $courier_value);
                    $order->update_meta_data('_aw_fulfillment_status', 'shipped');
                    $order->update_meta_data('_aw_fulfillment_manual_awb', 'yes');

                    // Clear stale pay-now artifacts now that the order is fulfilled manually.
                    $order->delete_meta_data('_aw_fulfillment_payment_url');
                    $order->delete_meta_data('_aw_fulfillment_qr_string');
                    $order->delete_meta_data('_aw_fulfillment_payment_expires_at');

                    $order->add_order_note(sprintf(
                        /* translators: %s: AWB number */
                        __('Resi diinput manual: %s', 'agenwebsite-shipping'),
                        $input
                    ));
                }

                // No resi entered — leave the fulfillment/payment meta untouched.
                $order->save();
                return true;
            }

            // Non-fulfillment order: sync to fulfillment meta so the Resi column and
            // Packing Slip work.
            if (!empty($input)) {
                $order->update_meta_data('_aw_fulfillment_tracking_number', $input);
                $order->update_meta_data('_aw_fulfillment_courier', $courier_value);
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

            // Get tracking meta using HPOS-compatible methods. Fall back to the courier
            // chosen during AWB creation (fulfillment), then the order's shipping method.
            $selected_courier = $order->get_meta($this->tracking_courier_meta);
            if (empty($selected_courier)) {
                $selected_courier = $order->get_meta('_aw_fulfillment_courier');
            }
            $selected_courier = !empty($selected_courier) ? $selected_courier : $courier;

            $options = aw_shipping_options();
            $master_courier = aw_shipping_data('couriers');
            $list_courier = $options['courier'];

            // nonce field for the agenwebsite tracking
            wp_nonce_field($this->tracking_action, $this->tracking_nonce);

            // Get tracking number using HPOS-compatible methods
            $value_tracking = $order->get_meta($this->tracking_meta);

            // Lock the fields only once a real AWB exists. While a fulfillment order is
            // still waiting for its AWB (PENDING_PAYMENT / WAITING_AWB, no tracking number
            // yet) the merchant can record a resi manually here.
            $is_fulfillment = !empty($order->get_meta('_aw_fulfillment_reference_id', true));
            $has_awb        = !empty($order->get_meta('_aw_fulfillment_tracking_number', true));
            $disabled       = ($is_fulfillment && $has_awb) ? ' disabled' : '';

            // Start Wrapper
            echo '<div class="agenwebsite-shipping_wrapper">' . "\n";

            $options = aw_shipping_options();
            $tracking_label = $options['lang_tracking_label'] ?? __('Nomor Resi', 'agenwebsite-shipping');

            echo '<div class="form-wrap"><div class="form-field">' . "\n";
            // Create meta box content
            echo '<label for="agenwebsite_awb_number">' . esc_html($tracking_label) . '</label>' . "\n";
            echo '<input type="text" name="agenwebsite_awb_number" id="agenwebsite_awb_number" value="' . esc_attr($value_tracking) . '" placeholder="Masukkan nomor resi"' . $disabled . ' />' . "\n";

            echo '</div></div>' . "\n";

            // Detect whether the saved courier is a free-text custom (untrackable) value:
            // either explicitly flagged, or a value that is not a known master courier id.
            $master_ids = array();
            foreach ($master_courier as $mc) {
                $master_ids[] = $mc['id'];
            }
            $is_untrackable       = ($order->get_meta('_aw_fulfillment_untrackable', true) === 'yes');
            $is_custom_courier    = $is_untrackable || (!empty($selected_courier) && !in_array($selected_courier, $master_ids, true));
            $custom_courier_value = $is_custom_courier ? $selected_courier : '';

            echo '<div class="form-wrap"><div class="form-field">' . "\n";
            // Create meta box content
            echo '<label for="tracking_courier_name">' . esc_html__('Kurir', 'agenwebsite-shipping') . '</label>' . "\n";
            echo '<select name="tracking_courier_name" id="tracking_courier_name" style="width: 100%"' . $disabled . '>';
            // A resi from Input Resi Manual (order shipped abroad) may be on a courier the
            // store has not enabled for domestic rates: keep it listed, or saving the
            // order would silently switch it to the first courier.
            $keep_courier = (class_exists('AWShipping_International_Resi') && AWShipping_International_Resi::is_international($order)) ? (string) $selected_courier : '';
            foreach ($master_courier as $courier) {
                if (!in_array($courier['id'], $list_courier) && ($keep_courier === '' || $courier['id'] !== $keep_courier)) continue;
                $sel = (!$is_custom_courier) ? selected($courier['id'], $selected_courier, false) : '';
                echo '<option value="' . esc_attr($courier['id']) . '" ' . $sel . '>' . esc_html($courier['title']) . '</option>';
            }
            // Free-text "custom" courier for shipments AgenWebsite cannot track.
            echo '<option value="__custom__" ' . selected($is_custom_courier, true, false) . '>' . esc_html__('Custom / Lainnya', 'agenwebsite-shipping') . '</option>';
            echo '</select>';

            // Custom courier name — revealed only when "Custom / Lainnya" is selected.
            echo '<div id="tracking_courier_custom_wrap" style="margin-top:8px;display:' . ($is_custom_courier ? 'block' : 'none') . ';">';
            echo '<input type="text" name="tracking_courier_custom" id="tracking_courier_custom" style="width:100%;" value="' . esc_attr($custom_courier_value) . '" placeholder="' . esc_attr__('Nama kurir (mis. Ninja Xpress)', 'agenwebsite-shipping') . '"' . $disabled . ' />';
            echo '</div>';

            echo '</div></div>' . "\n";
            ?>
            <script>
            jQuery(function ($) {
                var $sel = $('#tracking_courier_name');
                var $wrap = $('#tracking_courier_custom_wrap');
                function awToggleCustomCourier() {
                    if ($sel.val() === '__custom__') { $wrap.show(); } else { $wrap.hide(); }
                }
                $sel.on('change', awToggleCustomCourier);
                awToggleCustomCourier();
            });
            </script>
            <?php

            // No live tracking for custom / untrackable couriers.
            if (!empty($value_tracking) && !$is_untrackable) {
                $track_nonce = wp_create_nonce('aw_shipping_nonce');
                echo '<div class="form-wrap" style="margin-top: 8px;">';
                echo '<button type="button" class="button button-primary" id="aw-metabox-track-btn" data-order-id="' . esc_attr($order->get_id()) . '" data-nonce="' . esc_attr($track_nonce) . '" style="width: 100%;">';
                echo '' . esc_html__('Track', 'agenwebsite-shipping');
                echo '</button>';
                echo '</div>' . "\n";
            }

            // Companion blocks (e.g. the Sengketa Pengiriman card). The order argument is additive.
            do_action('woocommerce_agenwebsite_tracking_meta_box', $order);
            // End Wrapper
            echo '</div>' . "\n";

            if (!empty($value_tracking) && !$is_untrackable) {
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
            // No tracking button is rendered when the Tracking tab is locked.
            if (aw_shipping_is_tab_restricted('tracking')) {
                return;
            }

            if (is_view_order_page()) {
                wp_enqueue_style('aw-shipping-tracking', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping-tracking.css', array('select2'), aw_shipping_asset_version('assets/css/agenwebsite-shipping-tracking.css'), 'all');
                wp_enqueue_script('aw-shipping-tracking', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping-tracking.js', array('jquery', 'select2'), aw_shipping_asset_version('assets/js/agenwebsite-shipping-tracking.js'), true);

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

            // Tracking tab is locked on free (and when no license is stored at all).
            $is_free = aw_shipping_is_tab_restricted('tracking');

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
            $courier = $shipping_method ? $shipping_method->get_meta('courier') : '';

            // Get selected courier using HPOS-compatible method
            $selected_courier = $order->get_meta($this->tracking_courier_meta);
            $selected_courier = !empty($selected_courier) ? $selected_courier : $courier;

            // Custom / untrackable couriers have no live-tracking API — show the resi and
            // courier text but suppress the "Lacak" button (it would only error out).
            $is_untrackable = ($order->get_meta('_aw_fulfillment_untrackable', true) === 'yes');

            $shortcode = array(
                '[agenwebsite_tracking_title]' => $tracking_name,
                '[agenwebsite_tracking_number]' => $tracking_number
            );
            echo '<div class="tracking-order-">';
            echo wpautop(str_replace(array_keys($shortcode), array_values($shortcode), $message));
            // Shipped abroad (Input Resi Manual): the courier's own tracking page, in
            // case live tracking does not know the international number
            if ($show_tracking && class_exists('AWShipping_International_Resi')) {
                AWShipping_International_Resi::render_buyer_link($order);
            }
            if ($show_tracking && !$is_untrackable) {
                $button = $tracking_option['tracking_button'] ?? 'Lacak Pesanan';
                $result = '';
                $class = 'view-order-tracking';

                ob_start();
                wc_get_template('tracking/agenwebsite-tracking.php', array(
                    'class' => $class,
                    'order_id' => $orderid,
                    // Proof of ownership for the tracking AJAX call (guest orders).
                    'order_key' => $order->get_order_key(),
                    'noresi' => $tracking_number,
                    'courier' => $selected_courier,
                    'button' => $button,
                    'result' => $result,
                    'checkout_url' => $order->get_view_order_url()
                ), sprintf('agenwebsite-shipping'), untrailingslashit(aw_shipping_plugin_path()) . '/templates/');

                $output = ob_get_clean();
                echo $output;
            }

            if ($to_email && !$is_untrackable) {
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