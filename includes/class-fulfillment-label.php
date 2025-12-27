<?php
/**
 * AgenWebsite Shipping - Fulfillment Label Printer
 * Handles label printing functionality for bulk and single orders
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Label')):

    class AWShipping_Fulfillment_Label
    {
        /**
         * Constructor
         */
        public function __construct()
        {
            // Register print labels page
            add_action('admin_menu', array($this, 'register_print_page'), 99);

            // Handle print labels via AJAX
            add_action('wp_ajax_aw_fulfillment_get_labels', array($this, 'ajax_get_labels'));
            add_action('wp_ajax_aw_fulfillment_print_labels', array($this, 'ajax_print_labels'));
        }

        /**
         * Register hidden print page
         */
        public function register_print_page()
        {
            add_submenu_page(
                null, // No parent - hidden page
                __('Print Labels', 'agenwebsite-shipping'),
                __('Print Labels', 'agenwebsite-shipping'),
                'manage_woocommerce',
                'aw-print-labels',
                array($this, 'render_print_page')
            );
        }

        /**
         * Render print labels page
         */
        public function render_print_page()
        {
            // Get order IDs from query string
            $order_ids = isset($_GET['order_ids']) ? sanitize_text_field($_GET['order_ids']) : '';
            $order_ids = array_filter(array_map('intval', explode(',', $order_ids)));

            // Security check
            if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'aw_print_labels')) {
                wp_die(__('Security check failed', 'agenwebsite-shipping'));
            }

            if (empty($order_ids)) {
                wp_die(__('No orders selected', 'agenwebsite-shipping'));
            }

            // Get labels for selected orders
            $labels = array();
            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) continue;

                $label_url = $order->get_meta('_aw_fulfillment_label_url', true);
                $tracking = $order->get_meta('_aw_fulfillment_tracking_number', true);
                $courier = $order->get_meta('_aw_fulfillment_courier', true);

                if (!empty($label_url)) {
                    $labels[] = array(
                        'order_id' => $order_id,
                        'tracking' => $tracking,
                        'courier' => $courier,
                        'label_url' => $label_url,
                    );
                }
            }

            // Get paper size from settings or default to A6
            $paper_size = isset($_GET['paper_size']) ? sanitize_text_field($_GET['paper_size']) : 'a6';

            $this->render_print_view($labels, $paper_size);
        }

        /**
         * Render print view
         *
         * @param array $labels
         * @param string $paper_size
         */
        private function render_print_view($labels, $paper_size = 'a6')
        {
            $paper_sizes = array(
                'a6' => array('width' => '105mm', 'height' => '148mm'),
                'a5' => array('width' => '148mm', 'height' => '210mm'),
                '4x6' => array('width' => '4in', 'height' => '6in'),
                'thermal' => array('width' => '100mm', 'height' => '150mm'),
            );

            $size = isset($paper_sizes[$paper_size]) ? $paper_sizes[$paper_size] : $paper_sizes['a6'];
            ?>
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <title><?php _e('Print Labels', 'agenwebsite-shipping'); ?></title>
                <style>
                    @page {
                        size: <?php echo $size['width']; ?> <?php echo $size['height']; ?>;
                        margin: 0;
                    }

                    * {
                        box-sizing: border-box;
                        margin: 0;
                        padding: 0;
                    }

                    body {
                        font-family: Arial, sans-serif;
                        background: #f5f5f5;
                    }

                    .print-controls {
                        position: fixed;
                        top: 0;
                        left: 0;
                        right: 0;
                        background: #fff;
                        padding: 15px 20px;
                        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                        z-index: 1000;
                        display: flex;
                        align-items: center;
                        gap: 15px;
                    }

                    .print-controls label {
                        font-weight: 500;
                    }

                    .print-controls select {
                        padding: 8px 12px;
                        border: 1px solid #ddd;
                        border-radius: 4px;
                    }

                    .print-controls button {
                        padding: 10px 20px;
                        background: #2271b1;
                        color: #fff;
                        border: none;
                        border-radius: 4px;
                        cursor: pointer;
                        font-weight: 500;
                    }

                    .print-controls button:hover {
                        background: #135e96;
                    }

                    .print-controls .back-link {
                        margin-left: auto;
                        color: #666;
                        text-decoration: none;
                    }

                    .print-controls .back-link:hover {
                        color: #2271b1;
                    }

                    .labels-container {
                        margin-top: 80px;
                        padding: 20px;
                        display: flex;
                        flex-wrap: wrap;
                        gap: 20px;
                        justify-content: center;
                    }

                    .label-preview {
                        background: #fff;
                        border: 1px solid #ddd;
                        border-radius: 4px;
                        overflow: hidden;
                        width: <?php echo $size['width']; ?>;
                    }

                    .label-header {
                        background: #f9f9f9;
                        padding: 10px;
                        border-bottom: 1px solid #eee;
                        font-size: 12px;
                    }

                    .label-header .order-id {
                        font-weight: 600;
                    }

                    .label-header .courier {
                        text-transform: uppercase;
                        color: #666;
                    }

                    .label-content {
                        text-align: center;
                    }

                    .label-content iframe {
                        width: 100%;
                        height: <?php echo $size['height']; ?>;
                        border: none;
                    }

                    .no-labels {
                        text-align: center;
                        padding: 40px;
                        color: #666;
                    }

                    @media print {
                        .print-controls {
                            display: none !important;
                        }

                        body {
                            background: #fff;
                        }

                        .labels-container {
                            margin-top: 0;
                            padding: 0;
                            display: block;
                        }

                        .label-preview {
                            page-break-after: always;
                            border: none;
                            width: 100%;
                            height: 100%;
                        }

                        .label-header {
                            display: none;
                        }

                        .label-content iframe {
                            width: 100%;
                            height: 100%;
                        }
                    }
                </style>
            </head>
            <body>
                <div class="print-controls">
                    <label for="paper-size"><?php _e('Paper Size:', 'agenwebsite-shipping'); ?></label>
                    <select id="paper-size" onchange="changePaperSize(this.value)">
                        <option value="a6" <?php selected($paper_size, 'a6'); ?>>A6 (105 x 148 mm)</option>
                        <option value="a5" <?php selected($paper_size, 'a5'); ?>>A5 (148 x 210 mm)</option>
                        <option value="4x6" <?php selected($paper_size, '4x6'); ?>>4 x 6 inch</option>
                        <option value="thermal" <?php selected($paper_size, 'thermal'); ?>>Thermal (100 x 150 mm)</option>
                    </select>
                    <button type="button" onclick="window.print()">
                        <span class="dashicons dashicons-printer" style="vertical-align: middle;"></span>
                        <?php _e('Print All Labels', 'agenwebsite-shipping'); ?>
                    </button>
                    <span style="color: #666; margin-left: 10px;">
                        <?php echo sprintf(__('%d label(s)', 'agenwebsite-shipping'), count($labels)); ?>
                    </span>
                    <a href="<?php echo admin_url('admin.php?page=wc-orders'); ?>" class="back-link">
                        &larr; <?php _e('Back to Orders', 'agenwebsite-shipping'); ?>
                    </a>
                </div>

                <div class="labels-container">
                    <?php if (empty($labels)): ?>
                        <div class="no-labels">
                            <p><?php _e('No printable labels found for the selected orders.', 'agenwebsite-shipping'); ?></p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($labels as $label): ?>
                            <div class="label-preview">
                                <div class="label-header">
                                    <span class="order-id">#<?php echo esc_html($label['order_id']); ?></span>
                                    <span class="courier"><?php echo esc_html($label['courier']); ?></span>
                                    <span style="float: right;"><?php echo esc_html($label['tracking']); ?></span>
                                </div>
                                <div class="label-content">
                                    <iframe src="<?php echo esc_url($label['label_url']); ?>"></iframe>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <script>
                    function changePaperSize(size) {
                        var url = new URL(window.location.href);
                        url.searchParams.set('paper_size', size);
                        window.location.href = url.toString();
                    }
                </script>
            </body>
            </html>
            <?php
            exit;
        }

        /**
         * AJAX: Get labels for orders
         */
        public function ajax_get_labels()
        {
            check_ajax_referer('aw_fulfillment_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $order_ids = isset($_POST['order_ids']) ? array_map('intval', (array) $_POST['order_ids']) : array();

            if (empty($order_ids)) {
                wp_send_json_error(array('message' => 'No orders selected'));
            }

            $labels = array();
            $no_label = array();

            foreach ($order_ids as $order_id) {
                $order = wc_get_order($order_id);
                if (!$order) continue;

                $label_url = $order->get_meta('_aw_fulfillment_label_url', true);
                $tracking = $order->get_meta('_aw_fulfillment_tracking_number', true);

                if (!empty($label_url)) {
                    $labels[] = array(
                        'order_id' => $order_id,
                        'tracking' => $tracking,
                        'label_url' => $label_url,
                    );
                } else {
                    $no_label[] = $order_id;
                }
            }

            // Generate print URL
            $print_url = add_query_arg(array(
                'page' => 'aw-print-labels',
                'order_ids' => implode(',', array_column($labels, 'order_id')),
                '_wpnonce' => wp_create_nonce('aw_print_labels'),
            ), admin_url('admin.php'));

            wp_send_json_success(array(
                'labels' => $labels,
                'no_label' => $no_label,
                'print_url' => $print_url,
                'count' => count($labels),
            ));
        }

        /**
         * AJAX: Print labels (returns print page URL)
         */
        public function ajax_print_labels()
        {
            check_ajax_referer('aw_fulfillment_nonce', '_wpnonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => 'Unauthorized'));
            }

            $order_ids = isset($_POST['order_ids']) ? array_map('intval', (array) $_POST['order_ids']) : array();
            $paper_size = isset($_POST['paper_size']) ? sanitize_text_field($_POST['paper_size']) : 'a6';

            if (empty($order_ids)) {
                wp_send_json_error(array('message' => 'No orders selected'));
            }

            // Generate print URL
            $print_url = add_query_arg(array(
                'page' => 'aw-print-labels',
                'order_ids' => implode(',', $order_ids),
                'paper_size' => $paper_size,
                '_wpnonce' => wp_create_nonce('aw_print_labels'),
            ), admin_url('admin.php'));

            wp_send_json_success(array(
                'print_url' => $print_url,
            ));
        }

        /**
         * Get label URL for an order
         *
         * @param int $order_id
         * @return string|null
         */
        public static function get_label_url($order_id)
        {
            $order = wc_get_order($order_id);
            if (!$order) return null;

            return $order->get_meta('_aw_fulfillment_label_url', true);
        }
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Label();
