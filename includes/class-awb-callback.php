<?php
/**
 * AWB Callback Handler
 *
 * Receives callbacks from API Core when AWB is generated
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_AWB_Callback')):

    /**
     * AWShipping_AWB_Callback class
     *
     * Handles REST API endpoint for receiving AWB callbacks from the API Core
     * when an airwaybill number is generated for a shipment.
     */
    class AWShipping_AWB_Callback
    {

        /**
         * REST API namespace
         *
         * @var string
         */
        private $namespace = 'agenwebsite-shipment/v1';

        /**
         * Meta keys for shipment data
         *
         * @var array
         */
        private $meta_keys = array(
            'tracking_number' => '_aw_fulfillment_tracking_number',
            'status' => '_aw_fulfillment_status',
            'order_id_api' => '_aw_fulfillment_order_id',
            'reference_id' => '_aw_fulfillment_reference_id',
            'courier' => '_aw_fulfillment_courier',
            'label_url' => '_aw_fulfillment_label_url',
        );

        /**
         * Constructor
         */
        public function __construct()
        {
            add_action('rest_api_init', array($this, 'register_routes'));
        }

        /**
         * Register REST API routes
         */
        public function register_routes()
        {
            register_rest_route($this->namespace, '/callback', array(
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => array($this, 'handle_awb_callback'),
                'permission_callback' => array($this, 'verify_signature'),
                'args' => array(
                    'airwaybill' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'order_id' => array(
                        'required' => true,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'status' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'error_message' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'tracking_status' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            ));
        }

        /**
         * Verify AW-Signature header
         *
         * The signature is calculated as: sha256(licenseKey + JSON.stringify(payload))
         *
         * @param WP_REST_Request $request The REST request object
         * @return bool|WP_Error True if signature is valid, WP_Error otherwise
         */
        public function verify_signature($request)
        {
            // Get signature from header
            $signature = $request->get_header('AW-Signature');

            if (empty($signature)) {
                $this->log_callback('Missing AW-Signature header', $request, false);
                return new WP_Error(
                    'missing_signature',
                    __('Missing AW-Signature header', 'agenwebsite-shipping'),
                    array('status' => 401)
                );
            }

            // Get license key
            $license_key = aw_shipping_license();

            if (empty($license_key)) {
                $this->log_callback('License key not configured', $request, false);
                return new WP_Error(
                    'no_license',
                    __('License key not configured', 'agenwebsite-shipping'),
                    array('status' => 401)
                );
            }

            // Get raw request body for signature calculation
            $body = $request->get_body();

            // Calculate expected signature: sha256(licenseKey + JSON.stringify(payload))
            $expected_signature = hash('sha256', $license_key . $body);

            // Use hash_equals to prevent timing attacks
            if (!hash_equals($expected_signature, $signature)) {
                $this->log_callback('Invalid signature', $request, false);
                return new WP_Error(
                    'invalid_signature',
                    __('Invalid signature', 'agenwebsite-shipping'),
                    array('status' => 401)
                );
            }

            return true;
        }

        /**
         * Handle AWB callback from API Core (success or failure)
         *
         * @param WP_REST_Request $request The REST request object
         * @return WP_REST_Response|WP_Error Response object
         */
        public function handle_awb_callback($request)
        {
            // Check callback type by status field
            $status = $request->get_param('status');
            if ($status === 'status_update') {
                return $this->handle_status_update_callback($request);
            }
            if ($status === 'failed') {
                return $this->handle_failure_callback($request);
            }

            $airwaybill = $request->get_param('airwaybill');
            $order_id = $request->get_param('order_id');

            // Validate airwaybill for success callbacks
            if (empty($airwaybill)) {
                $this->log_callback('Missing airwaybill for success callback', $request, false);
                return new WP_REST_Response(array(
                    'success' => false,
                    'message' => __('Airwaybill is required for success callback', 'agenwebsite-shipping'),
                ), 400);
            }

            // Log incoming callback
            $this->log_callback('Processing callback', $request, null);

            // Find WooCommerce order by API order_id
            $wc_order = $this->find_order_by_api_id($order_id);

            if (!$wc_order) {
                $this->log_callback('Order not found: ' . $order_id, $request, false);
                return new WP_REST_Response(array(
                    'success' => false,
                    'message' => __('Order not found', 'agenwebsite-shipping'),
                    'order_id' => $order_id,
                ), 404);
            }

            // Check current tracking and log if replacing
            $current_tracking = $wc_order->get_meta($this->meta_keys['tracking_number'], true);

            if (!empty($current_tracking) && $current_tracking !== $airwaybill) {
                $this->log_callback('Replacing existing AWB: ' . $current_tracking . ' with new AWB: ' . $airwaybill, $request, null);
            }

            // Update order with AWB
            $wc_order->update_meta_data($this->meta_keys['tracking_number'], $airwaybill);
            $wc_order->update_meta_data($this->meta_keys['status'], 'shipped');

            // Set customer-facing tracking meta (used by email class and template)
            $wc_order->update_meta_data('_woocommerce_agenwebsite_tracking_number', $airwaybill);
            $wc_order->update_meta_data('_woocommerce_agenwebsite_tracking_courier', $wc_order->get_meta('_aw_fulfillment_courier', true));

            $wc_order->save();

            // Update WooCommerce order status to 'shipped' if custom status exists
            $this->update_wc_order_status($wc_order);

            // Add order note
            $wc_order->add_order_note(sprintf(
                /* translators: %s: AWB number */
                __('AWB received via callback: %s', 'agenwebsite-shipping'),
                $airwaybill
            ));

            $this->log_callback('AWB updated successfully', $request, true);

            // Fire action hook for extensibility
            do_action('aw_shipping_awb_callback_received', $wc_order, $airwaybill, $order_id);

            return new WP_REST_Response(array(
                'success' => true,
                'message' => __('AWB updated successfully', 'agenwebsite-shipping'),
                'order_id' => $order_id,
                'wc_order_id' => $wc_order->get_id(),
                'airwaybill' => $airwaybill,
            ), 200);
        }

        /**
         * Handle failure callback - remove all fulfillment meta keys to allow retry
         *
         * @param WP_REST_Request $request The REST request object
         * @return WP_REST_Response Response object
         */
        private function handle_failure_callback($request)
        {
            $order_id = $request->get_param('order_id');
            $error_message = $request->get_param('error_message');

            // Log incoming failure callback
            $this->log_callback('Processing failure callback', $request, null);

            // Find WooCommerce order
            $wc_order = $this->find_order_by_api_id($order_id);

            if (!$wc_order) {
                $this->log_callback('Order not found for failure callback: ' . $order_id, $request, false);
                return new WP_REST_Response(array(
                    'success' => false,
                    'message' => __('Order not found', 'agenwebsite-shipping'),
                    'order_id' => $order_id,
                ), 404);
            }

            // Remove ALL fulfillment meta keys to allow retry
            $meta_keys_to_remove = array(
                '_aw_fulfillment_tracking_number',
                '_aw_fulfillment_courier',
                '_aw_fulfillment_service_code',
                '_aw_fulfillment_reference_id',
                '_aw_fulfillment_signed_key',
                '_aw_fulfillment_label_url',
                '_aw_fulfillment_payment_type',
                '_aw_fulfillment_shipping_cost',
                '_aw_fulfillment_admin_fee',
                '_aw_fulfillment_order_id',
                '_aw_fulfillment_status',
                '_aw_fulfillment_payment_url',
                '_aw_fulfillment_payment_expires_at',
                '_aw_fulfillment_paid_at',
                '_woocommerce_agenwebsite_tracking_number',
                '_woocommerce_agenwebsite_tracking_courier',
                '_everpro_service_code',
                '_everpro_signed_key',
                '_everpro_pickup_time',
                '_everpro_reference_id',
                '_everpro_selected_rate',
                '_everpro_shipment_data',
                '_everpro_is_cod',
                '_everpro_cashback_amount'
            );

            $wc_order->update_meta_data('_everpro_fulfillment_status', 'FAILED');
            $wc_order->update_meta_data('_everpro_failure_message', $error_message);
            $wc_order->update_meta_data('_everpro_failure_callback_at', current_time('mysql'));

            foreach ($meta_keys_to_remove as $meta_key) {
                $wc_order->delete_meta_data($meta_key);
            }
            $wc_order->save();

            // Add order note
            $note = sprintf(
                /* translators: 1: error message */
                __('Shipment creation failed: %1$s.', 'agenwebsite-shipping'),
                $error_message
            );
            $wc_order->add_order_note($note);

            // Revert order status if configured
            $settings = aw_shipping_options();
            $revert_status = $settings['callback_failure_revert_status'] ?? '';
            if (!empty($revert_status)) {
                $current_status = $wc_order->get_status();
                if ($current_status !== $revert_status) {
                    $wc_order->update_status(
                        $revert_status,
                        __('Order status reverted after AWB generation failure', 'agenwebsite-shipping')
                    );
                }
            }

            $this->log_callback('Failure callback processed - meta cleared', $request, true);

            // Fire action hook for extensibility
            do_action('aw_shipping_awb_failure_callback_received', $wc_order, $error_message, $order_id);

            return new WP_REST_Response(array(
                'success' => true,
                'message' => __('Failure callback processed - order ready for retry', 'agenwebsite-shipping'),
                'order_id' => $order_id,
                'wc_order_id' => $wc_order->get_id(),
            ), 200);
        }

        /**
         * Handle status update callback - transition order to completed when tracking shows delivered
         *
         * @param WP_REST_Request $request The REST request object
         * @return WP_REST_Response Response object
         */
        private function handle_status_update_callback($request)
        {
            $order_id = $request->get_param('order_id');
            $tracking_status = $request->get_param('tracking_status');

            $this->log_callback('Processing status update callback', $request, null);

            $wc_order = $this->find_order_by_api_id($order_id);

            if (!$wc_order) {
                $this->log_callback('Order not found for status update: ' . $order_id, $request, false);
                return new WP_REST_Response(array(
                    'success' => false,
                    'message' => __('Order not found', 'agenwebsite-shipping'),
                    'order_id' => $order_id,
                ), 404);
            }

            $settings = aw_shipping_options();
            $auto_complete = ($settings['callback_auto_complete_on_delivered'] ?? 'yes') === 'yes';
            $delivered_status = $settings['callback_delivered_order_status'] ?? 'completed';

            // Update fulfillment meta
            $wc_order->update_meta_data($this->meta_keys['status'], strtolower($tracking_status));
            $wc_order->update_meta_data('_aw_fulfillment_tracking_status', $tracking_status);
            $wc_order->save();

            // Transition WC order status if auto-complete is enabled
            if ($auto_complete && in_array($tracking_status, array('DELIVERED', 'COMPLETED'))) {
                $current_status = $wc_order->get_status();
                if (in_array($current_status, array('shipped', 'processing'))) {
                    $wc_order->update_status(
                        $delivered_status,
                        sprintf(
                            /* translators: %s: tracking status */
                            __('Order marked as %s via tracking status callback', 'agenwebsite-shipping'),
                            $tracking_status
                        )
                    );
                }
            }

            $wc_order->add_order_note(sprintf(
                /* translators: %s: tracking status */
                __('Tracking status update received: %s', 'agenwebsite-shipping'),
                $tracking_status
            ));

            $this->log_callback('Status update callback processed', $request, true);

            do_action('aw_shipping_status_update_callback_received', $wc_order, $tracking_status, $order_id);

            return new WP_REST_Response(array(
                'success' => true,
                'message' => __('Status update processed', 'agenwebsite-shipping'),
                'order_id' => $order_id,
                'wc_order_id' => $wc_order->get_id(),
                'tracking_status' => $tracking_status,
            ), 200);
        }

        /**
         * Find WooCommerce order by API order_id
         *
         * Searches by:
         * 1. Direct WooCommerce order ID
         * 2. _aw_fulfillment_order_id meta
         * 3. _aw_fulfillment_reference_id meta
         *
         * @param string $api_order_id The order ID from API callback
         * @return WC_Order|null The WooCommerce order object or null if not found
         */
        private function find_order_by_api_id($api_order_id)
        {
            // First try: Direct WooCommerce order ID lookup
            $order = wc_get_order($api_order_id);
            if ($order) {
                return $order;
            }

            // Second try: Search by _aw_fulfillment_order_id meta
            $orders = wc_get_orders(array(
                'limit' => 1,
                'meta_key' => $this->meta_keys['order_id_api'],
                'meta_value' => $api_order_id,
                'meta_compare' => '=',
            ));

            if (!empty($orders)) {
                return $orders[0];
            }

            // Third try: Search by _aw_fulfillment_reference_id meta
            $orders = wc_get_orders(array(
                'limit' => 1,
                'meta_key' => $this->meta_keys['reference_id'],
                'meta_value' => $api_order_id,
                'meta_compare' => '=',
            ));

            if (!empty($orders)) {
                return $orders[0];
            }

            return null;
        }

        /**
         * Update WooCommerce order status after AWB received
         *
         * Uses configurable status from callback settings.
         * Only updates from 'processing' or 'waiting_awb' status.
         *
         * @param WC_Order $order The WooCommerce order object
         */
        private function update_wc_order_status($order)
        {
            $settings = aw_shipping_options();
            $target_status = $settings['callback_awb_success_status'] ?? 'shipped';

            $order_statuses = wc_get_order_statuses();

            if (isset($order_statuses['wc-shipped'])) {
                // Allow status change from 'processing' OR 'waiting_awb' OR 'pending-awb'
                $current_status = $order->get_status();
                if (in_array($current_status, array('processing', 'waiting_awb', 'pending-awb'))) {
                    $order->update_status(
                        'shipped',
                        __('AWB received - order shipped', 'agenwebsite-shipping')
                    );
                }
            }
        }

        /**
         * Log callback attempt for debugging
         *
         * Only logs when WP_DEBUG is enabled
         *
         * @param string $message Log message
         * @param WP_REST_Request $request The REST request object
         * @param bool|null $success Whether the callback was successful
         */
        private function log_callback($message, $request, $success)
        {
            if (!defined('WP_DEBUG') || !WP_DEBUG) {
                return;
            }

            $log_entry = array(
                'timestamp' => current_time('mysql'),
                'ip' => $request->get_header('X-Forwarded-For') ?: (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown'),
                'signature_present' => !empty($request->get_header('AW-Signature')),
                'payload' => array(
                    'airwaybill' => $request->get_param('airwaybill'),
                    'order_id' => $request->get_param('order_id'),
                ),
                'success' => $success,
                'message' => $message,
            );

            error_log('[AWShipping Callback] ' . wp_json_encode($log_entry));
        }
    }

endif;

// Initialize the callback handler
new AWShipping_AWB_Callback();
