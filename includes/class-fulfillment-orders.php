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
            'qr_string' => '_aw_fulfillment_qr_string',
            'payment_expires_at' => '_aw_fulfillment_payment_expires_at',
            'coupon_code' => '_aw_fulfillment_coupon_code',
            'coupon_discount' => '_aw_fulfillment_coupon_discount',
            'insurance_price' => '_aw_fulfillment_insurance_price',
        );

        /**
         * Integrator feature flags, resolved once per request
         *
         * @var array|null
         */
        private $features = null;

        /**
         * The instance that registered the column hooks (null when the Resi
         * column is switched off), for get_column_html()
         *
         * @var AWShipping_Fulfillment_Orders|null
         */
        private static $instance = null;

        /**
         * Constructor
         */
        public function __construct()
        {
            // Allow external integrator plugins (e.g. everpro, jne) to opt-out of the
            // default column. Integrators that hook into the pluggable shipment system
            // should return false so the shared column stays visible.
            if (apply_filters('aw_shipping_should_disable', false)) {
                return;
            }

            // Check if feature is enabled (default to enabled for backwards compatibility).
            // Tolerate both legacy boolean storage (AJAX toggle) and the new 'yes'/'no' form value.
            $settings = get_option('aw_shipping_settings', array());
            $flag = $settings['enable_order_list_fulfillment'] ?? 'yes';
            $is_enabled = !($flag === false || $flag === 0 || $flag === '0' || $flag === '' || $flag === 'no');

            // Only add hooks if feature is enabled
            if (!$is_enabled) {
                return;
            }

            self::$instance = $this;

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

            // Coupon availability notice on orders page
            add_action('admin_notices', array($this, 'show_welcome_coupon_notice'));
            add_action('wp_ajax_aw_dismiss_coupon_notice', array($this, 'ajax_dismiss_coupon_notice'));

            // Pre-AWB confirmation popup - "jangan tampilkan lagi" (7 days)
            add_action('wp_ajax_aw_dismiss_awb_confirm', array($this, 'ajax_dismiss_awb_confirm'));
        }

        /**
         * Integrator feature flags (COD toggle, payment section, cancel...).
         * Resolved once: the column renders per row.
         *
         * @return array
         */
        private function get_features()
        {
            if ($this->features === null) {
                $this->features = (array) apply_filters('aw_shipping_integrator_features', array(
                    'cod_toggle' => false,
                    'payment_section' => true,
                    'coupon_section' => true,
                    'insurance_section' => true,
                    // Cancel a "Menunggu Resi" shipment. Only integrators whose api-core
                    // branch supports /shipment/cancel opt in (Everpro).
                    'cancel_waiting_awb' => false,
                ));
            }

            return $this->features;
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
                    $new_columns['aw_fulfillment'] = apply_filters('aw_shipping_column_label', __('AgenWebsite Resi', 'agenwebsite-shipping'));
                }
            }

            // If order_total column doesn't exist, add at the end
            if (!isset($new_columns['aw_fulfillment'])) {
                $new_columns['aw_fulfillment'] = apply_filters('aw_shipping_column_label', __('AgenWebsite Resi', 'agenwebsite-shipping'));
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
         * The Resi column cell of an order, for AJAX actions that swap it in
         * place. '' when the column is switched off.
         *
         * @param WC_Order $order
         * @return string
         */
        public static function get_column_html($order)
        {
            if (!self::$instance || !$order instanceof WC_Order) {
                return '';
            }

            ob_start();
            self::$instance->render_column_content($order);

            return (string) ob_get_clean();
        }

        /**
         * Render column content
         *
         * @param WC_Order $order
         */
        private function render_column_content($order)
        {
            $order_id = $order->get_id();

            // Shipped abroad: Generate Resi cannot book it (domestic AWB only), the
            // merchant drops it off and types the resi (AWShipping_International_Resi)
            $is_international = class_exists('AWShipping_International_Resi')
                && AWShipping_International_Resi::is_international($order);

            // Unpaid kendala (selisih ongkir) on this order: surface it above the resi
            // actions so the merchant sees what they owe without opening the claims tab.
            $this->render_kendala_notice($order);

            // Generate Resi is only offered on the statuses ticked in
            // Fulfillment > Pengaturan > Syarat Generate Resi, and only to users with
            // the fulfillment capability (same as Pengiriman Massal)
            $can_generate = aw_shipping_can_generate_resi($order) && current_user_can(aw_shipping_fulfillment_cap());

            // Check for status
            $status = $order->get_meta($this->meta_keys['status'], true);

            // Check for pending payment status (case-insensitive)
            if (strtoupper($status) === 'PENDING_PAYMENT') {
                $shipping_cost = $order->get_meta($this->meta_keys['shipping_cost'], true);
                $insurance_price = $order->get_meta($this->meta_keys['insurance_price'], true);
                $admin_fee = $order->get_meta($this->meta_keys['admin_fee'], true);
                $payment_url = $order->get_meta($this->meta_keys['payment_url'], true);
                $qr_string = $order->get_meta($this->meta_keys['qr_string'], true);
                $payment_expires_at = $order->get_meta($this->meta_keys['payment_expires_at'], true);
                $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);
                $api_order_id = $order->get_meta($this->meta_keys['order_id_api'], true);
                $total = intval($shipping_cost) + intval($insurance_price) + intval($admin_fee);

                // Check if payment has expired
                $is_expired = (!empty($payment_expires_at) && strtotime($payment_expires_at) < time());

                if ($is_expired) {
                    // Payment expired - show expired badge and "Create AWB" button
                    $this->render_expired_column($order_id, __('Generate Resi', 'agenwebsite-shipping'), $can_generate);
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
                            data-qr-string="<?php echo esc_attr($qr_string); ?>"
                            data-payment-expires="<?php echo esc_attr($payment_expires_at); ?>"
                            data-shipping-cost="<?php echo esc_attr($shipping_cost); ?>"
                            data-insurance-price="<?php echo esc_attr($insurance_price); ?>"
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
                $this->render_expired_column($order_id, __('Buat AWB Baru', 'agenwebsite-shipping'), $can_generate);
                return;
            }

            // Check for tracking number
            $tracking_number = $order->get_meta($this->meta_keys['tracking_number'], true);

            if (!empty($tracking_number)) {
                // Has tracking number - show it with actions
                $courier = $order->get_meta($this->meta_keys['courier'], true);
                $label_url = $order->get_meta($this->meta_keys['label_url'], true);

                // Custom / manually-entered couriers cannot be tracked via the API.
                $is_untrackable = ($order->get_meta('_aw_fulfillment_untrackable', true) === 'yes');

                // Latest courier tracking snapshot (populated by the "Track" click + hourly cron).
                $track_status  = $order->get_meta('_aw_fulfillment_tracking_status', true);
                $track_message = $order->get_meta('_aw_fulfillment_tracking_message', true);
                $track_date    = $order->get_meta('_aw_fulfillment_tracking_date', true);

                // Merchant can hide the live-tracking snapshot from the Shipment column.
                $show_track_snapshot = (aw_shipping_options()['fulfillment_show_tracking_snapshot'] ?? 'yes') !== 'no';

                // Pre-filled support chat message for reporting a delivery problem
                // on a shipment that already has an AWB.
                $issue_url = self::build_support_url(sprintf(
                    /* translators: 1: order number, 2: AWB / tracking number, 3: courier name */
                    __('Halo, saya ingin melaporkan kendala pengiriman untuk pesanan #%1$s (Resi: %2$s, Kurir: %3$s).', 'agenwebsite-shipping'),
                    $order->get_order_number(),
                    $tracking_number,
                    !empty($courier) ? strtoupper($courier) : '-'
                ));
                ?>
                <div class="aw-fulfillment-shipped<?php echo $is_international ? ' aw-intl-resi' : ''; ?>" data-order-id="<?php echo esc_attr($order_id); ?>">
                    <span class="aw-awb"><?php echo esc_html($tracking_number); ?></span>
                    <?php if ($is_international) : ?>
                        <?php AWShipping_International_Resi::render_shipped_info($order, $tracking_number, strtolower((string) $courier)); ?>
                    <?php endif; ?>
                    <?php if ($show_track_snapshot && (!empty($track_status) || !empty($track_date))) : ?>
                        <div class="aw-track-line">
                            <?php if (!empty($track_status)) : ?>
                                <span class="aw-track-badge aw-track-badge-<?php echo esc_attr(aw_shipping_tracking_badge_class($track_status)); ?>"><?php echo esc_html($track_status); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($track_date)) : ?>
                                <span class="aw-track-time"><?php echo esc_html(aw_shipping_convert_date($track_date, 'd M, H:i')); ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php // Show the courier message only when it adds detail beyond the status badge. ?>
                    <?php if ($show_track_snapshot && !empty($track_message) && strcasecmp(trim((string) $track_message), trim((string) $track_status)) !== 0) : ?>
                        <div class="aw-track-message" title="<?php echo esc_attr($track_message); ?>"><?php echo esc_html($track_message); ?></div>
                    <?php endif; ?>
                    <div class="aw-actions" style="margin-top: 5px; display: flex; gap: 5px;">
                        <?php if ($label_url): ?>
                        <a href="<?php echo esc_url($label_url); ?>"
                           target="_blank"
                           class="button button-small">
                            <?php _e('Label', 'agenwebsite-shipping'); ?>
                        </a>
                        <?php endif; ?>
                        <?php if (!$is_untrackable): ?>
                        <button type="button"
                                class="button button-primary button-small aw-track-shipment"
                                data-order-id="<?php echo esc_attr($order_id); ?>">
                            <?php _e('Track', 'agenwebsite-shipping'); ?>
                        </button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(AWShipping_Fulfillment_Packing_Slip::get_packing_slip_url($order_id)); ?>"
                           target="_blank"
                           class="button button-small">
                            <?php _e('Packing Slip', 'agenwebsite-shipping'); ?>
                        </a>
                        <?php if ($is_international && AWShipping_International_Resi::can_edit($order)) : ?>
                            <?php // Dropped off by the merchant, not an AgenWebsite shipment: no Kendala Pengiriman ?>
                            <?php AWShipping_International_Resi::render_edit_button($order, $tracking_number, strtolower((string) $courier)); ?>
                        <?php else : ?>
                        <a href="<?php echo esc_url($issue_url); ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="button button-small aw-report-issue">
                            <?php _e('Kendala Pengiriman', 'agenwebsite-shipping'); ?>
                        </a>
                        <?php endif; ?>
                        <?php // A generated resi can still be cancelled until the courier picks it up. ?>
                        <?php if (!empty($this->get_features()['cancel_waiting_awb']) && aw_shipping_can_cancel_shipment($order)) : ?>
                        <button type="button"
                                class="button button-small aw-cancel-shipment"
                                data-order-id="<?php echo esc_attr($order_id); ?>"
                                data-order-number="<?php echo esc_attr($order->get_order_number()); ?>"
                                data-courier="<?php echo esc_attr(strtoupper((string) $courier)); ?>"
                                data-awb="<?php echo esc_attr($tracking_number); ?>">
                            <?php _e('Batalkan', 'agenwebsite-shipping'); ?>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php
            } else {
                // Check if shipment is in WAITING_AWB status
                $fulfillment_status = $order->get_meta($this->meta_keys['status'], true);

                if ($fulfillment_status === 'WAITING_AWB') {
                    // Shipment created, waiting for AWB - mirror the "shipped" layout:
                    // status pill on top, actions row (Cek Resi + Contact Support) below.
                    $courier = $order->get_meta($this->meta_keys['courier'], true);
                    $reference_id = $order->get_meta($this->meta_keys['reference_id'], true);
                    $features = $this->get_features();

                    // Pre-filled support chat message referencing this order.
                    $support_url = self::build_support_url(sprintf(
                        /* translators: 1: order number, 2: shipment reference id */
                        __('Halo, saya butuh bantuan terkait resi pesanan #%1$s (Ref: %2$s) yang masih "Menunggu Resi".', 'agenwebsite-shipping'),
                        $order->get_order_number(),
                        $reference_id
                    ));
                    ?>
                    <div class="aw-fulfillment-waiting" data-order-id="<?php echo esc_attr($order_id); ?>">
                        <span class="aw-badge aw-badge-waiting"><?php _e('Menunggu Resi', 'agenwebsite-shipping'); ?></span>
                        <div class="aw-actions" style="margin-top: 5px; display: flex; gap: 5px;">
                            <button type="button"
                                    class="button button-primary button-small aw-check-awb"
                                    data-order-id="<?php echo esc_attr($order_id); ?>">
                                <?php _e('Cek Resi', 'agenwebsite-shipping'); ?>
                            </button>
                            <?php if (!empty($features['cancel_waiting_awb'])) : ?>
                            <button type="button"
                                    class="button button-small aw-cancel-shipment"
                                    data-order-id="<?php echo esc_attr($order_id); ?>"
                                    data-order-number="<?php echo esc_attr($order->get_order_number()); ?>"
                                    data-courier="<?php echo esc_attr(strtoupper((string) $courier)); ?>">
                                <?php _e('Batalkan', 'agenwebsite-shipping'); ?>
                            </button>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($support_url); ?>"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="button button-small aw-contact-support">
                                <?php _e('Contact Support', 'agenwebsite-shipping'); ?>
                            </a>
                        </div>
                    </div>
                    <?php
                } elseif ($is_international) {
                    // Shipped abroad: Input Resi Manual instead of Generate Resi
                    AWShipping_International_Resi::render_empty_column($order, $can_generate);
                } else {
                    // No tracking number and not waiting - show create button, but only
                    // on an eligible order status (otherwise the cell stays empty)
                    ?>
                    <div class="aw-fulfillment-empty" data-order-id="<?php echo esc_attr($order_id); ?>">
                        <?php if ($can_generate) : ?>
                        <button type="button"
                                class="button button-primary button-small aw-create-shipment"
                                data-order-id="<?php echo esc_attr($order_id); ?>">
                            <?php echo esc_html(apply_filters('aw_shipping_button_text', __('Generate Resi', 'agenwebsite-shipping'))); ?>
                        </button>
                        <?php endif; ?>
                    </div>
                    <?php
                }
            }
        }

        /**
         * "Selisih ongkir Rp X — Bayar sekarang" notice for orders with an open kendala.
         *
         * @param WC_Order $order
         */
        private function render_kendala_notice($order)
        {
            if (!class_exists('AWShipping_Claims')) {
                return;
            }
            $item = AWShipping_Claims::get_kendala_for_order($order);
            if (!$item || !AWShipping_Claims::is_kendala_payable($item)) {
                return;
            }
            $amount = isset($item['selisih_ongkir']) ? $item['selisih_ongkir'] : 0;
            $url = AWShipping_Claims::get_claim_detail_url($item['id'], true);
            ?>
            <div class="aw-kendala-notice" title="<?php echo esc_attr(AWShipping_Claims::kendala_summary($item)); ?>">
                <span class="aw-badge aw-badge-kendala"><?php echo esc_html(sprintf(__('Selisih ongkir %s', 'agenwebsite-shipping'), AWShipping_Claims::format_rupiah($amount))); ?></span>
                <a href="<?php echo esc_url($url); ?>" class="button button-small aw-kendala-pay"><?php esc_html_e('Bayar sekarang', 'agenwebsite-shipping'); ?></a>
            </div>
            <?php
        }

        /**
         * Build a support-chat URL with a pre-filled message.
         *
         * @param string $text
         * @return string
         */
        public static function build_support_url($text)
        {
            return 'https://support.agenwebsite.com/?text=' . rawurlencode($text);
        }

        /**
         * Render the "Pembayaran Kedaluwarsa" column state.
         *
         * The dismiss (x) button permanently clears the dead shipment meta from the
         * order via aw_fulfillment_dismiss_expired, so the badge does not come back
         * on reload - the column falls back to the plain create-shipment state.
         *
         * @param int    $order_id
         * @param string $button_label
         * @param bool   $can_generate Order status is eligible for Generate Resi
         */
        private function render_expired_column($order_id, $button_label, $can_generate = true)
        {
            $dismiss_label = __('Hapus status kedaluwarsa', 'agenwebsite-shipping');
            ?>
            <div class="aw-fulfillment-expired" data-order-id="<?php echo esc_attr($order_id); ?>">
                <div class="aw-expired-head">
                    <span class="aw-badge aw-badge-expired"><?php _e('Pembayaran Kedaluwarsa', 'agenwebsite-shipping'); ?></span>
                    <button type="button"
                            class="aw-dismiss-expired"
                            data-order-id="<?php echo esc_attr($order_id); ?>"
                            title="<?php echo esc_attr($dismiss_label); ?>"
                            aria-label="<?php echo esc_attr($dismiss_label); ?>">
                        <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                    </button>
                </div>
                <?php if ($can_generate) : ?>
                <button type="button"
                        class="button button-primary button-small aw-create-shipment"
                        data-order-id="<?php echo esc_attr($order_id); ?>"
                        style="margin-top: 5px;">
                    <?php echo esc_html($button_label); ?>
                </button>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * Add bulk actions
         *
         * @param array $actions
         * @return array
         */
        public function add_bulk_actions($actions)
        {
            $actions['aw_bulk_print_packing_slips'] = __('Print Packing Slips (Fulfillment)', 'agenwebsite-shipping');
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
            if ($doaction === 'aw_bulk_print_packing_slips') {
                $slip_orders = array();

                foreach ($post_ids as $post_id) {
                    $order = wc_get_order($post_id);
                    if (!$order) continue;

                    // A packing slip needs a resi (drives the barcode/QR).
                    $tracking = $order->get_meta($this->meta_keys['tracking_number'], true);
                    if (!empty($tracking)) {
                        $slip_orders[] = $post_id;
                    }
                }

                if (!empty($slip_orders)) {
                    // Redirect to the bulk packing-slip print page
                    $print_url = add_query_arg(array(
                        'page' => 'aw-bulk-packing-slips',
                        'order_ids' => implode(',', $slip_orders),
                        '_wpnonce' => wp_create_nonce('aw_bulk_packing_slip'),
                    ), admin_url('admin.php'));

                    wp_redirect($print_url);
                    exit;
                } else {
                    $redirect_to = add_query_arg('aw_no_packing_slips', 1, $redirect_to);
                }
            }

            return $redirect_to;
        }

        /**
         * Show bulk action notices
         */
        public function show_bulk_action_notices()
        {
            if (isset($_GET['aw_no_packing_slips'])) {
                printf(
                    '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
                    __('Tidak ada packing slip yang tersedia. Pastikan order yang dipilih sudah memiliki nomor resi.', 'agenwebsite-shipping')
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
                aw_shipping_asset_version('assets/css/fulfillment-orders.css')
            );

            // Enqueue QRious for rendering the Duitku QRIS payment QR in the pay-now modal
            wp_enqueue_script(
                'aw-qrious',
                aw_shipping_plugin_url() . '/assets/js/vendor/qrious.min.js',
                array(),
                '4.0.2',
                true
            );

            // Enqueue scripts
            wp_enqueue_script(
                'aw-fulfillment-orders',
                aw_shipping_plugin_url() . '/assets/js/fulfillment-orders.js',
                array('jquery', 'aw-qrious'),
                aw_shipping_asset_version('assets/js/fulfillment-orders.js'),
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
                // Which incentive program the rate cards may show: 'agenwebsite'
                // => ongkir discount (rate config), 'everpro' => Everpro cashback.
                'integrator' => apply_filters('aw_shipping_integrator', 'agenwebsite'),
                'features' => $this->get_features(),
                'fulfillment_settings_url' => admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'),
                // Contact Support handoff: the error text is appended to ?text=
                'support_url' => apply_filters('aw_shipping_support_url', 'https://support.agenwebsite.com/?text='),
                'site_url' => home_url(),
                'plugin_version' => AW_SHIPPING_VERSION,
                'last_shipment_type' => in_array(get_option('aw_shipping_last_shipment_type', 'PICKUP'), array('PICKUP', 'DROP'), true) ? get_option('aw_shipping_last_shipment_type', 'PICKUP') : 'PICKUP',
                // Pre-AWB confirmation popup: 7-day snooze flag + insurance recommendation threshold
                'awb_confirm_dismissed' => ((int) get_user_meta(get_current_user_id(), 'aw_awb_confirm_dismissed_until', true)) > time(),
                'insurance_recommend_multiplier' => (int) apply_filters('aw_shipping_insurance_recommend_multiplier', 10),
                'i18n' => array(
                    'creating' => __('Membuat AWB...', 'agenwebsite-shipping'),
                    'loading' => __('Memuat...', 'agenwebsite-shipping'),
                    'checking' => __('Memeriksa...', 'agenwebsite-shipping'),
                    'checking_eligibility' => __('Memeriksa...', 'agenwebsite-shipping'),
                    'error' => __('Terjadi kesalahan', 'agenwebsite-shipping'),
                    'connection_error' => __('Gagal terhubung dengan server. Periksa koneksi internet Anda, lalu coba lagi.', 'agenwebsite-shipping'),
                    'contact_support' => __('Hubungi Support', 'agenwebsite-shipping'),
                    'support_intro' => __('Halo Support AgenWebsite, saya butuh bantuan terkait plugin AgenWebsite Shipping.', 'agenwebsite-shipping'),
                    'select_rate' => __('Pilih layanan pengiriman', 'agenwebsite-shipping'),
                    'select_pickup_time' => __('Silakan pilih waktu penjemputan', 'agenwebsite-shipping'),
                    'no_rates' => __('Tidak ada tarif tersedia', 'agenwebsite-shipping'),
                    'no_rates_route' => __('Tidak ada tarif tersedia untuk rute ini.', 'agenwebsite-shipping'),
                    'insufficient_balance' => __('Saldo tidak cukup', 'agenwebsite-shipping'),
                    'negative_balance' => __('Saldo Anda minus', 'agenwebsite-shipping'),
                    'not_eligible' => __('Fitur Fulfillment Belum Tersedia', 'agenwebsite-shipping'),
                    'go_to_settings' => __('Buka Pengaturan Fulfillment', 'agenwebsite-shipping'),
                    'coupon' => __('Kupon', 'agenwebsite-shipping'),
                    'apply' => __('Pakai', 'agenwebsite-shipping'),
                    'coupon_applied' => __('Kupon berhasil diterapkan', 'agenwebsite-shipping'),
                    'coupon_invalid' => __('Kupon tidak valid', 'agenwebsite-shipping'),
                    'coupon_already_used' => __('Kupon sudah digunakan', 'agenwebsite-shipping'),
                    'coupon_expired' => __('Kupon sudah kedaluwarsa', 'agenwebsite-shipping'),
                    'coupon_removed' => __('Kupon dihapus', 'agenwebsite-shipping'),
                    'no_coupons' => __('Tidak ada kupon tersedia', 'agenwebsite-shipping'),
                    'loading_coupons' => __('Memuat kupon...', 'agenwebsite-shipping'),
                    'enter_coupon' => __('Masukkan kode kupon', 'agenwebsite-shipping'),
                    'free_awb' => __('Buat AWB (Gratis)', 'agenwebsite-shipping'),
                    // Label for the column rebuilt after dismissing an expired shipment
                    'create_shipment' => apply_filters('aw_shipping_button_text', __('Generate Resi', 'agenwebsite-shipping')),
                    'awbc_title' => __('Sebelum Membuat Resi', 'agenwebsite-shipping'),
                    'awbc_enable_insurance' => __('Aktifkan Asuransi', 'agenwebsite-shipping'),
                    'awbc_proceed' => __('Proses Sekarang', 'agenwebsite-shipping'),
                    'awbc_cancel' => __('Batal', 'agenwebsite-shipping'),
                    'awbc_dont_show' => __('Jangan tampilkan lagi (7 hari)', 'agenwebsite-shipping'),
                    // Penerima editor in the Generate Resi modal
                    'receiver_edit' => __('Ubah', 'agenwebsite-shipping'),
                    'receiver_save' => __('Simpan', 'agenwebsite-shipping'),
                    'receiver_cancel' => __('Batal', 'agenwebsite-shipping'),
                    'receiver_saving' => __('Menyimpan...', 'agenwebsite-shipping'),
                    'receiver_required' => __('Lengkapi kolom yang wajib diisi.', 'agenwebsite-shipping'),
                    'receiver_invalid_postcode' => __('Kode pos harus 5 digit angka.', 'agenwebsite-shipping'),
                    'receiver_invalid_phone' => __('Nomor telepon tidak valid (8-15 digit).', 'agenwebsite-shipping'),
                    'receiver_invalid_email' => __('Format email tidak valid.', 'agenwebsite-shipping'),
                    // Receiver kecamatan not from the checkout area picker (get_receiver_data())
                    'receiver_district_required' => __('Kecamatan wajib diisi. Pilih dari daftar kecamatan kode pos ini, atau ketik nama kecamatannya.', 'agenwebsite-shipping'),
                    'receiver_area_missing' => __('Kecamatan penerima belum diketahui (tidak dipilih saat checkout). Klik Ubah, pilih Kecamatan dan Kelurahan, lalu Simpan sebelum membuat resi.', 'agenwebsite-shipping'),
                    'receiver_area_missing_create' => __('Kecamatan penerima belum diisi. Pilih Kecamatan dan Kelurahan di kotak Penerima, lalu Simpan sebelum membuat resi.', 'agenwebsite-shipping'),
                    /* translators: %s: postcode */
                    'receiver_area_from_postcode' => __('Kecamatan diisi otomatis dari kode pos %s. Periksa dulu, klik Ubah bila keliru.', 'agenwebsite-shipping'),
                    /* translators: %s: number of kecamatan */
                    'receiver_area_pick' => __('Kode pos ini mencakup %s kecamatan, pilih salah satu dari daftar.', 'agenwebsite-shipping'),
                    // Shipment weight (AWShipping_Fulfillment_Package)
                    /* translators: 1: item weight in kg, 2: minimum weight in kg */
                    'weight_min_note' => __('Berat produk %1$s kg, minimum %2$s kg', 'agenwebsite-shipping'),
                    /* translators: %s: weight in kg */
                    'awbc_weight' => __('Berat yang didaftarkan ke kurir: %s kg. Bila timbangan lebih berat, kurir dapat menagih selisih ongkir.', 'agenwebsite-shipping'),
                    // Cancel a "Menunggu Resi" shipment (integrators with cancel_waiting_awb)
                    'cancel_processing' => __('Membatalkan...', 'agenwebsite-shipping'),
                    'cancel_confirm' => __('Ya, Batalkan Pengiriman', 'agenwebsite-shipping'),
                    'cancel_reason_required' => __('Tuliskan alasan pembatalan.', 'agenwebsite-shipping'),
                    'cancel_success' => __('Pengiriman dibatalkan. Halaman akan dimuat ulang.', 'agenwebsite-shipping'),
                ),
            ));

            /**
             * Companion plugins enqueue their own orders-list assets here, with
             * `aw-fulfillment-orders` as a dependency, and inherit this method's
             * screen + feature gates instead of duplicating them.
             *
             * @param string $hook Current admin page hook.
             */
            do_action('aw_shipping_fulfillment_orders_enqueue', $hook);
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

            // Last configured shipment type (Pickup / Drop Off) used as the modal default
            $last_shipment_type = get_option('aw_shipping_last_shipment_type', 'PICKUP');
            if (!in_array($last_shipment_type, array('PICKUP', 'DROP'), true)) {
                $last_shipment_type = 'PICKUP';
            }

            // Feature flags for integrator-specific UI (COD toggle, payment section, etc.)
            $features = $this->get_features();

            // Include modal templates
            include aw_shipping_plugin_path() . '/views/modals/quick-rate-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/insufficient-balance-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/negative-balance-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/eligibility-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/payment-pending-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/tracking-modal.php';
            include aw_shipping_plugin_path() . '/views/modals/coupon-modal.php';
            // Included last so it stacks above the rate modal (all .aw-modal share z-index)
            include aw_shipping_plugin_path() . '/views/modals/awb-confirm-modal.php';
            if (!empty($features['cancel_waiting_awb'])) {
                include aw_shipping_plugin_path() . '/views/modals/cancel-shipment-modal.php';
            }

            /**
             * Companion plugins print their own modals here (same screen gate).
             * Popups meant to open on top of #aw-rate-modal should carry the
             * `aw-modal-stacked` class.
             *
             * @param array $features Integrator feature flags.
             */
            do_action('aw_shipping_fulfillment_modals', $features);
        }

        /**
         * Show eligibility notice on orders list page
         */
        public function show_eligibility_notice()
        {
        }

        /**
         * Show coupon notice on WooCommerce orders page (fetches eligible coupons via AJAX)
         */
        public function show_welcome_coupon_notice()
        {
            $screen = get_current_screen();
            if (!$screen) return;
            if ($screen->id !== 'woocommerce_page_wc-orders' && $screen->id !== 'edit-shop_order') return;

            $user_id = get_current_user_id();
            if (!$user_id) return;

            if (get_user_meta($user_id, 'aw_coupon_notice_dismissed', true)) return;

            $license_data = get_option('aw_shipping_license', array());
            if (empty($license_data['type'])) return;

            $fulfillment_url = admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment');
            ?>
            <div class="aw-welcome-coupon-notice notice" id="aw-welcome-coupon-notice" style="display: none;">
                <div class="aw-welcome-coupon-inner">
                    <span class="aw-welcome-coupon-icon dashicons dashicons-tag"></span>
                    <div class="aw-welcome-coupon-content">
                        <strong id="aw-coupon-notice-title"></strong>
                        <p id="aw-coupon-notice-desc"></p>
                    </div>
                    <button type="button" class="aw-welcome-coupon-dismiss" id="aw-dismiss-welcome-coupon" title="<?php esc_attr_e('Tutup', 'agenwebsite-shipping'); ?>">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
            </div>
            <script>
            (function($) {
                $.post(ajaxurl, {
                    action: 'aw_fulfillment_get_eligible_coupons',
                    nonce: '<?php echo wp_create_nonce('aw_fulfillment_nonce'); ?>'
                }, function(res) {
                    var coupons = (res.success && res.data) ? (res.data.coupons || res.data) : [];
                    if (!coupons.length) return;
                    var count = coupons.length;
                    var first = coupons[0];
                    var label = '';
                    if (first.discount_type === 'fixed_amount') {
                        label = 'Diskon Rp ' + Number(first.discount_value).toLocaleString('id-ID');
                    } else if (first.discount_type === 'percentage') {
                        label = 'Diskon ' + first.discount_value + '%';
                    } else {
                        label = 'Gratis Ongkir';
                    }
                    var title, desc;
                    if (count === 1) {
                        title = 'Kamu punya kupon ' + first.code + ' — ' + label + '!';
                        desc = 'Pakai kupon ini saat Generate Resi untuk dapat diskon ongkos kirim.';
                    } else {
                        title = 'Kamu punya ' + count + ' kupon tersedia!';
                        desc = 'Pakai kupon saat Generate Resi untuk dapat diskon ongkos kirim.';
                    }
                    $('#aw-coupon-notice-title').text(title);
                    $('#aw-coupon-notice-desc').text(desc);
                    $('#aw-welcome-coupon-notice').fadeIn(200);
                });

                $('#aw-dismiss-welcome-coupon').on('click', function(e) {
                    e.preventDefault();
                    $('#aw-welcome-coupon-notice').fadeOut(200);
                    $.post(ajaxurl, {
                        action: 'aw_dismiss_coupon_notice',
                        _wpnonce: '<?php echo wp_create_nonce('aw_dismiss_coupon_notice'); ?>'
                    });
                });
            })(jQuery);
            </script>
            <?php
        }

        /**
         * AJAX: Dismiss coupon notice permanently
         */
        public function ajax_dismiss_coupon_notice()
        {
            check_ajax_referer('aw_dismiss_coupon_notice');
            update_user_meta(get_current_user_id(), 'aw_coupon_notice_dismissed', 1);
            wp_send_json_success();
        }

        /**
         * AJAX: Snooze the pre-AWB confirmation popup for 7 days (per user)
         */
        public function ajax_dismiss_awb_confirm()
        {
            if (!check_ajax_referer('aw_fulfillment_nonce', 'nonce', false)) {
                wp_send_json_error(array('message' => 'Invalid security token'));
            }

            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            update_user_meta(
                get_current_user_id(),
                'aw_awb_confirm_dismissed_until',
                time() + (7 * DAY_IN_SECONDS)
            );

            wp_send_json_success();
        }

    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Orders();
