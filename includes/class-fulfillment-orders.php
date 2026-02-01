<?php
/**
 * AgenWebsite Shipping - Fulfillment Orders List Integration
 * Adds shipment functionality to the WooCommerce orders list page
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Orders')):

    class AWShipping_Fulfillment_Orders
    {
        /**
         * Eligibility state
         */
        private $is_eligible = true;
        private $eligibility_message = '';

        /**
         * Meta keys for shipment data
         */
        private $meta_keys = array(
            'tracking_number' => '_aw_fulfillment_tracking_number',
            'courier' => '_aw_fulfillment_courier',
            'service_code' => '_aw_fulfillment_service_code',
            'reference_id' => '_aw_fulfillment_reference_id',
            'signed_key' => '_aw_fulfillment_signed_key',
            'label_url' => '_aw_fulfillment_label_url',
            'payment_type' => '_aw_fulfillment_payment_type',
            'shipping_cost' => '_aw_fulfillment_shipping_cost',
            'admin_fee' => '_aw_fulfillment_admin_fee',
            'order_id_api' => '_aw_fulfillment_order_id',
            'status' => '_aw_fulfillment_status',
            'payment_url' => '_aw_fulfillment_payment_url',
            'payment_expires_at' => '_aw_fulfillment_payment_expires_at',
        );

        /**
         * Constructor
         */
        public function __construct()
        {
            // Check if everpro-integration plugin is active - it handles AWB generation
            if (function_exists('aw_everpro_integration_options')) {
                return;
            }

            // Check if feature is enabled (default to true for backwards compatibility)
            $settings = get_option('aw_shipping_settings', array());
            $is_enabled = isset($settings['enable_order_list_fulfillment']) ? $settings['enable_order_list_fulfillment'] : true;

            // Only add hooks if feature is enabled
            if (!$is_enabled) {
                return;
            }

            // Add custom column to orders list (HPOS compatible)
            add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_shipment_column'), 20);
            add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'render_shipment_column'), 10, 2);

            // Legacy support for non-HPOS
            add_filter('manage_edit-shop_order_columns', array($this, 'add_shipment_column'), 20);
            add_action('manage_shop_order_posts_custom_column', array($this, 'render_shipment_column_legacy'), 10, 2);

            // Add bulk actions
            add_filter('bulk_actions-woocommerce_page_wc-orders', array($this, 'add_bulk_actions'));
            add_filter('bulk_actions-edit-shop_order', array($this, 'add_bulk_actions'));
            add_filter('handle_bulk_actions-woocommerce_page_wc-orders', array($this, 'handle_bulk_actions'), 10, 3);
            add_filter('handle_bulk_actions-edit-shop_order', array($this, 'handle_bulk_actions'), 10, 3);

            // Enqueue scripts for orders list page
            add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));

            // Add modals to footer on orders list page
            add_action('admin_footer', array($this, 'render_modals_in_footer'));

            // Add admin notices
            add_action('admin_notices', array($this, 'show_bulk_action_notices'));

            // Add eligibility notice
            add_action('admin_notices', array($this, 'show_eligibility_notice'));
        }

        /**
         * Add shipment column to orders list
         *
         * @param array $columns
         * @return array
         */
        public function add_shipment_column($columns)
        {
            $new_columns = array();
            foreach ($columns as $key => $column) {
                $new_columns[$key] = $column;
                if ($key === 'order_total') {
                    $new_columns['aw_fulfillment'] = __('Fulfillment', 'agenwebsite-shipping');
                }
            }

            // If order_total column doesn't exist, add at the end
            if (!isset($new_columns['aw_fulfillment'])) {
                $new_columns['aw_fulfillment'] = __('Fulfillment', 'agenwebsite-shipping');
            }

            return $new_columns;
        }

        /**
         * Render shipment column content (HPOS compatible)
         *
         * @param string $column_name
         * @param WC_Order $order
         */
        public function render_shipment_column($column_name, $order)
        {
            if ($column_name !== 'aw_fulfillment') {
                return;
            }

            $this->render_column_content($order);
        }

        /**
         * Render shipment column content (Legacy - non-HPOS)
         *
         * @param string $column_name
         * @param int $post_id
         */
        public function render_shipment_column_legacy($column_name, $post_id)
        {
            if ($column_name !== 'aw_fulfillment') {
                return;
            }

            $order = wc_get_order($post_id);
            if (!$order) {
                return;
            }

            $this->render_column_content($order);
        }

        /**
         * Render column content
         *
         * @param WC_Order $order
         */
        private function render_column_content($order)
        {
            $order_id = $order->get_id();

            // Check for status
            $status = $order->get_meta($this->meta_keys['status'], true);

            // Check for pending payment status (case-insensitive)
            if (strtoupper($status) === 'PENDING_PAYMENT') {
                $shipping_cost = $order->get_meta($this->meta_keys['shipping_cost'], true);
                $admin_fee = $order->get_meta($this->meta_keys['admin_fee'], true);
                $payment_url = $order->get_meta($this->meta_keys['payment_url'], true);
                $payment_expires_at = $order->get_meta($this->meta_keys['payment_expires_at'], true);
                $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);
                $api_order_id = $order->get_meta($this->meta_keys['order_id_api'], true);
                $total = intval($shipping_cost) + intval($admin_fee);

                // Check if payment has expired
                $is_expired = (!empty($payment_expires_at) && strtotime($payment_expires_at) < time());

                if ($is_expired) {
                    // Payment expired - show expired badge and "Create AWB" button
                    ?>
                    <div class="aw-fulfillment-expired" data-order-id="<?php echo esc_attr($order_id); ?>">
                        <span class="aw-badge aw-badge-expired"><?php _e('Pembayaran Kedaluwarsa', 'agenwebsite-shipping'); ?></span>
                        <button type="button"
                                class="button button-primary button-small aw-create-shipment"
                                data-order-id="<?php echo esc_attr($order_id); ?>"
                                style="margin-top: 5px;">
                            <?php _e('Buat AWB Baru', 'agenwebsite-shipping'); ?>
                        </button>
                    </div>
                    <?php
                    return;
                }

                // Payment not expired - show complete payment button
                ?>
                <div class="aw-fulfillment-pending" data-order-id="<?php echo esc_attr($order_id); ?>">
                    <span class="aw-badge aw-badge-pending">Pending Payment</span>
                    <button type="button"
                            class="button button-small aw-complete-payment"
                            data-order-id="<?php echo esc_attr($order_id); ?>"
                            data-api-order-id="<?php echo esc_attr($api_order_id); ?>"
                            data-reference-id="<?php echo esc_attr($reference_id); ?>"
                            data-payment-url="<?php echo esc_attr($payment_url); ?>"
                            data-payment-expires="<?php echo esc_attr($payment_expires_at); ?>"
                            data-shipping-cost="<?php echo esc_attr($shipping_cost); ?>"
                            data-admin-fee="<?php echo esc_attr($admin_fee); ?>"
                            style="margin-top: 5px;">
                        Complete Payment
                    </button>
                </div>
                <?php
                return;
            }

            // Check for EXPIRED status
            if (strtoupper($status) === 'EXPIRED') {
                ?>
                <div class="aw-fulfillment-expired" data-order-id="<?php echo esc_attr($order_id); ?>">
                    <span class="aw-badge aw-badge-expired"><?php _e('Pembayaran Kedaluwarsa', 'agenwebsite-shipping'); ?></span>
                    <button type="button"
                            class="button button-primary button-small aw-create-shipment"
                            data-order-id="<?php echo esc_attr($order_id); ?>"
                            style="margin-top: 5px;">
                        <?php _e('Buat AWB Baru', 'agenwebsite-shipping'); ?>
                    </button>
                </div>
                <?php
                return;
            }

            // Check for tracking number
            $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);

            if (!empty($tracking_number)) {
                // Has tracking number - show it with actions
                $courier = $order->get_meta($this->meta_keys['courier'], true);
                $label_url = $order->get_meta($this->meta_keys['label_url'], true);
                ?>
                <div class="aw-fulfillment-shipped" data-order-id="<?php echo esc_attr($order_id); ?>">
                    <span class="aw-awb"><?php echo esc_html($tracking_number); ?></span>
                    <?php if ($courier): ?>
                    <small style="display: block; color: #666; font-size: 11px; text-transform: uppercase;">
                        <?php echo esc_html($courier); ?>
                    </small>
                    <?php endif; ?>
                    <div class="aw-actions" style="margin-top: 5px; display: flex; gap: 5px;">
                        <?php if ($label_url): ?>
                        <a href="<?php echo esc_url($label_url); ?>"
                           target="_blank"
                           class="button button-small">
                            <?php _e('Label', 'agenwebsite-shipping'); ?>
                        </a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(AWShipping_Fulfillment_Packing_Slip::get_packing_slip_url($order_id)); ?>"
                           target="_blank"
                           class="button button-small">
                            <?php _e('Packing Slip', 'agenwebsite-shipping'); ?>
                        </a>
                    </div>
                </div>
                <?php
            } else {
                // Check if shipment is in WAITING_AWB status
                $fulfillment_status = $order->get_meta($this->meta_keys['status'], true);

                if ($fulfillment_status === 'WAITING_AWB') {
                    // Shipment created, waiting for AWB - show status badge
                    $courier = $order->get_meta($this->meta_keys['courier'], true);
                    $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);
                    ?>
                    <div class="aw-fulfillment-waiting" data-order-id="<?php echo esc_attr($order_id); ?>">
                        <span class="aw-badge aw-badge-waiting"><?php _e('Menunggu Resi', 'agenwebsite-shipping'); ?></span>
                        <?php if ($courier): ?>
                        <small style="display: block; color: #666; font-size: 11px; text-transform: uppercase; margin-top: 3px;">
                            <?php echo esc_html($courier); ?>
                        </small>
                        <?php endif; ?>
                    </div>
                    <?php
                } else {
                    // No tracking number and not waiting - show create button
                    ?>
                    <div class="aw-fulfillment-empty" data-order-id="<?php echo esc_attr($order_id); ?>">
                        <button type="button"
                                class="button button-primary button-small aw-create-shipment"
                                data-order-id="<?php echo esc_attr($order_id); ?>">
                            Create AWB
                        </button>
                    </div>
                    <?php
                }
            }
        }

        /**
         * Add bulk actions
         *
         * @param array $actions
         * @return array
         */
        public function add_bulk_actions($actions)
        {
            $actions['aw_bulk_create_awb'] = __('Generate AWB (Fulfillment)', 'agenwebsite-shipping');
            $actions['aw_bulk_print_labels'] = __('Print Labels (Fulfillment)', 'agenwebsite-shipping');
            $actions['aw_bulk_request_pickup'] = __('Request Pickup (Fulfillment)', 'agenwebsite-shipping');
            return $actions;
        }

        /**
         * Handle bulk actions
         *
         * @param string $redirect_to
         * @param string $doaction
         * @param array $post_ids
         * @return string
         */
        public function handle_bulk_actions($redirect_to, $doaction, $post_ids)
        {
            if ($doaction === 'aw_bulk_create_awb') {
                // Store order IDs for bulk AWB creation modal
                $eligible_orders = array();
                $skipped = 0;

                foreach ($post_ids as $post_id) {
                    $order = wc_get_order($post_id);
                    if (!$order) {
                        continue;
                    }

                    // Check if already has tracking number
                    $tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
                    if (!empty($tracking)) {
                        $skipped++;
                        continue; // Skip orders with existing AWB
                    }

                    $eligible_orders[] = $post_id;
                }

                if (!empty($eligible_orders)) {
                    // Store in transient for JavaScript to pick up
                    set_transient('aw_bulk_awb_orders_' . get_current_user_id(), $eligible_orders, 300);
                    $redirect_to = add_query_arg(array(
                        'aw_bulk_awb_pending' => count($eligible_orders),
                        'aw_bulk_awb_skipped' => $skipped,
                    ), $redirect_to);
                } else {
                    $redirect_to = add_query_arg('aw_bulk_awb_skipped', $skipped, $redirect_to);
                }
            }

            if ($doaction === 'aw_bulk_print_labels') {
                $label_orders = array();

                foreach ($post_ids as $post_id) {
                    $order = wc_get_order($post_id);
                    if (!$order) continue;

                    $label_url = $order->get_meta($this->meta_keys['label_url'], true);
                    if (!empty($label_url)) {
                        $label_orders[] = $post_id;
                    }
                }

                if (!empty($label_orders)) {
                    // Redirect to print page
                    $print_url = add_query_arg(array(
                        'page' => 'aw-print-labels',
                        'order_ids' => implode(',', $label_orders),
                        '_wpnonce' => wp_create_nonce('aw_print_labels'),
                    ), admin_url('admin.php'));

                    wp_redirect($print_url);
                    exit;
                } else {
                    $redirect_to = add_query_arg('aw_no_labels', 1, $redirect_to);
                }
            }

            if ($doaction === 'aw_bulk_request_pickup') {
                // Group orders by courier for pickup request
                $courier_orders = array();

                foreach ($post_ids as $post_id) {
                    $order = wc_get_order($post_id);
                    if (!$order) continue;

                    $tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
                    $courier = $order->get_meta($this->meta_keys['courier'], true);

                    // Only include orders with AWB
                    if (!empty($tracking)) {
                        if (!isset($courier_orders[$courier])) {
                            $courier_orders[$courier] = array();
                        }
                        $courier_orders[$courier][] = array(
                            'order_id' => $post_id,
                            'tracking' => $tracking,
                        );
                    }
                }

                if (!empty($courier_orders)) {
                    // Store in transient for pickup request processing
                    set_transient('aw_pickup_request_' . get_current_user_id(), $courier_orders, 300);
                    $redirect_to = add_query_arg(array(
                        'aw_pickup_pending' => array_sum(array_map('count', $courier_orders)),
                        'aw_pickup_couriers' => count($courier_orders),
                    ), $redirect_to);
                } else {
                    $redirect_to = add_query_arg('aw_no_pickup_orders', 1, $redirect_to);
                }
            }

            return $redirect_to;
        }

        /**
         * Show bulk action notices
         */
        public function show_bulk_action_notices()
        {
            // Bulk AWB creation notices
            if (isset($_GET['aw_bulk_awb_pending'])) {
                $pending = intval($_GET['aw_bulk_awb_pending']);
                $skipped = isset($_GET['aw_bulk_awb_skipped']) ? intval($_GET['aw_bulk_awb_skipped']) : 0;

                $message = sprintf(__('%d order siap untuk generate AWB.', 'agenwebsite-shipping'), $pending);
                if ($skipped > 0) {
                    $message .= ' ' . sprintf(__('(%d order dilewati karena sudah memiliki AWB)', 'agenwebsite-shipping'), $skipped);
                }
                printf(
                    '<div class="notice notice-info is-dismissible"><p>%s <a href="#" id="aw-process-bulk-awb" class="button button-small">Proses Sekarang</a></p></div>',
                    $message
                );
            }

            if (isset($_GET['aw_bulk_awb_skipped']) && !isset($_GET['aw_bulk_awb_pending'])) {
                $skipped = intval($_GET['aw_bulk_awb_skipped']);
                printf(
                    '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                    sprintf(__('Semua %d order yang dipilih sudah memiliki AWB.', 'agenwebsite-shipping'), $skipped)
                );
            }

            // No labels notice
            if (isset($_GET['aw_no_labels'])) {
                printf(
                    '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                    __('Tidak ada label yang tersedia untuk order yang dipilih.', 'agenwebsite-shipping')
                );
            }

            // Pickup request notices
            if (isset($_GET['aw_pickup_pending'])) {
                $pending = intval($_GET['aw_pickup_pending']);
                $couriers = isset($_GET['aw_pickup_couriers']) ? intval($_GET['aw_pickup_couriers']) : 1;

                printf(
                    '<div class="notice notice-info is-dismissible"><p>%s <a href="#" id="aw-process-pickup" class="button button-small">Request Pickup</a></p></div>',
                    sprintf(__('%d paket dari %d kurir siap untuk request pickup.', 'agenwebsite-shipping'), $pending, $couriers)
                );
            }

            if (isset($_GET['aw_no_pickup_orders'])) {
                printf(
                    '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                    __('Tidak ada order yang valid untuk request pickup. Pastikan order sudah memiliki AWB.', 'agenwebsite-shipping')
                );
            }

            // Pickup success/failure
            if (isset($_GET['aw_pickup_success'])) {
                $success = intval($_GET['aw_pickup_success']);
                printf(
                    '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                    sprintf(__('Berhasil request pickup untuk %d paket.', 'agenwebsite-shipping'), $success)
                );
            }

            if (isset($_GET['aw_pickup_failed'])) {
                $failed = intval($_GET['aw_pickup_failed']);
                printf(
                    '<div class="notice notice-error is-dismissible"><p>%s</p></div>',
                    sprintf(__('%d request pickup gagal.', 'agenwebsite-shipping'), $failed)
                );
            }
        }

        /**
         * Enqueue scripts for orders list page
         */
        public function enqueue_scripts($hook)
        {
            // Only load on orders list page
            if ($hook !== 'woocommerce_page_wc-orders' && $hook !== 'edit.php') {
                return;
            }

            // Check if we're on the shop_order post type for legacy
            if ($hook === 'edit.php') {
                global $post_type;
                if ($post_type !== 'shop_order') {
                    return;
                }
            }

            // Enqueue styles
            wp_enqueue_style(
                'aw-fulfillment-orders',
                aw_shipping_plugin_url() . '/assets/css/fulfillment-orders.css',
                array(),
                '2.2.0'
            );

            // Enqueue scripts
            wp_enqueue_script(
                'aw-fulfillment-orders',
                aw_shipping_plugin_url() . '/assets/js/fulfillment-orders.js',
                array('jquery'),
                '2.2.0',
                true
            );

            // Get license data
            $license_data = get_option('aw_shipping_license', array());
            $is_free = (isset($license_data['type']) && $license_data['type'] === 'free');

            // Check eligibility - shipper config
            $settings = get_option('aw_shipping_settings', array());
            $shipper_settings = isset($settings['awb']['shipper']) ? $settings['awb']['shipper'] : array();
            $shipper_configured = !empty($shipper_settings['name'])
                && !empty($shipper_settings['phone'])
                && !empty($shipper_settings['address'])
                && !empty($shipper_settings['province'])
                && !empty($shipper_settings['city'])
                && !empty($shipper_settings['postcode']);

            if (!$shipper_configured) {
                $this->is_eligible = false;
                $this->eligibility_message = __('Lengkapi informasi pengirim terlebih dahulu untuk menggunakan fitur fulfillment.', 'agenwebsite-shipping');
            }

            // Localize script
            wp_localize_script('aw-fulfillment-orders', 'awFulfillment', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('aw_fulfillment_nonce'),
                'wallet_nonce' => wp_create_nonce('aw_shipping_nonce'),
                'is_free_license' => $is_free,
                'admin_fee_percent' => $is_free ? 10 : 0,
                'fulfillment_settings_url' => admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'),
                'i18n' => array(
                    'creating' => __('Membuat AWB...', 'agenwebsite-shipping'),
                    'loading' => __('Memuat...', 'agenwebsite-shipping'),
                    'checking_eligibility' => __('Memeriksa...', 'agenwebsite-shipping'),
                    'error' => __('Terjadi kesalahan', 'agenwebsite-shipping'),
                    'select_rate' => __('Pilih layanan pengiriman', 'agenwebsite-shipping'),
                    'no_rates' => __('Tidak ada tarif tersedia', 'agenwebsite-shipping'),
                    'insufficient_balance' => __('Saldo tidak cukup', 'agenwebsite-shipping'),
                    'not_eligible' => __('Fitur Fulfillment Belum Tersedia', 'agenwebsite-shipping'),
                    'go_to_settings' => __('Buka Pengaturan Fulfillment', 'agenwebsite-shipping'),
                ),
            ));
        }

        /**
         * Render modals in footer
         */
        public function render_modals_in_footer()
        {
            $screen = get_current_screen();
            if (!$screen) return;

            // Only on orders list page
            if ($screen->id !== 'woocommerce_page_wc-orders' && $screen->id !== 'edit-shop_order') {
                return;
            }

            // Get license data for fee display
            $license_data = get_option('aw_shipping_license', array());
            $is_free = (isset($license_data['type']) && $license_data['type'] === 'free');

            // Include modal templates
            include aw_shipping_plugin_path() . '/views/modals/quick-rate-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/insufficient-balance-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/eligibility-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/payment-pending-modal.php';
        }

        /**
         * Show eligibility notice on orders list page
         */
        public function show_eligibility_notice()
        {
        }
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Orders();
