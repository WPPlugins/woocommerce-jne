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
         * Seconds after Generate Resi during which an order without a saved reply is
         * treated as "reply in flight" rather than "reply lost". Longer than the
         * create-order HTTP timeout (500 s); api-core retries every 5 minutes.
         */
        const UNCONFIRMED_GRACE = 600;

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
                    // Sent by api-core since 2026-11-19: the shipment's reference_id (saved
                    // here from the create-order response as _aw_fulfillment_reference_id)
                    // and who the callback was sent to (booking_domain | license_domains).
                    'reference_id' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'callback_scope' => array(
                        'required' => false,
                        'type' => 'string',
                        'sanitize_callback' => 'sanitize_key',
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

            // Only the order that booked this shipment may take its AWB (see match_callback_order)
            $match = $this->match_callback_order($request, 'awb');
            if ($match instanceof WP_REST_Response) {
                return $match;
            }
            $wc_order = $match['order'];

            $current_tracking = (string) $wc_order->get_meta($this->meta_keys['tracking_number'], true);

            // Same AWB already on the order (the create-order response, Cek Resi, or this
            // callback delivered twice): nothing to do, and no second order note.
            if ($current_tracking !== '' && $current_tracking === $airwaybill) {
                $this->log_callback('AWB already on the order, nothing changed', $request, true);
                return new WP_REST_Response(array(
                    'success' => true,
                    'already_applied' => true,
                    'message' => __('AWB already applied', 'agenwebsite-shipping'),
                    'order_id' => $order_id,
                    'wc_order_id' => $wc_order->get_id(),
                    'airwaybill' => $airwaybill,
                ), 200);
            }

            if ($current_tracking !== '') {
                // A callback without a reference can't prove it is for the shipment that
                // gave this order its AWB, so it never replaces one.
                if ($match['via'] === 'legacy') {
                    return $this->reject_callback(
                        409,
                        'awb_conflict',
                        __('Order already has a different AWB', 'agenwebsite-shipping'),
                        $request,
                        $wc_order
                    );
                }
                $this->log_callback('Replacing existing AWB: ' . $current_tracking . ' with new AWB: ' . $airwaybill, $request, null);
            }

            if ($match['via'] === 'unconfirmed') {
                $this->adopt_unconfirmed_booking($wc_order, $request);
            }

            // Apply the AWB to the order (shared with the manual "Cek Resi" admin action)
            $result = $this->apply_awb_to_order($wc_order, $airwaybill, $order_id);

            $this->log_callback('AWB callback result: ' . $result, $request, true);

            return new WP_REST_Response(array(
                'success' => true,
                'result' => $result,
                'message' => $result === 'manual_kept'
                    ? __('Manual AWB kept, callback AWB not applied', 'agenwebsite-shipping')
                    : __('AWB updated successfully', 'agenwebsite-shipping'),
                'order_id' => $order_id,
                'wc_order_id' => $wc_order->get_id(),
                'airwaybill' => $airwaybill,
            ), 200);
        }

        /**
         * Apply a generated AWB to a WooCommerce order
         *
         * Single source of truth shared by the webhook callback and the manual
         * "Cek Resi" admin action so both paths produce an identical end state
         * (order meta, customer-facing tracking, WC status, order note, hook).
         *
         * @param WC_Order $wc_order     The WooCommerce order object
         * @param string   $airwaybill   The generated airwaybill / tracking number
         * @param string   $api_order_id The API order id (passed to the action hook)
         * @return string 'applied', 'already_applied' (same AWB already on the order,
         *                nothing written) or 'manual_kept' (merchant-entered resi kept)
         */
        public function apply_awb_to_order($wc_order, $airwaybill, $api_order_id = '')
        {
            // A merchant-entered (manual) AWB is authoritative. Once one is recorded,
            // never let a late webhook / cron callback overwrite it — the merchant
            // deliberately shipped this order off the automated flow.
            $existing_awb = (string) $wc_order->get_meta($this->meta_keys['tracking_number'], true);
            if ($wc_order->get_meta('_aw_fulfillment_manual_awb', true) === 'yes' && $existing_awb !== '') {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf(
                        '[AWShipping Callback] Skipped AWB overwrite for order #%d — manual AWB already set (%s)',
                        $wc_order->get_id(),
                        $existing_awb
                    ));
                }
                return 'manual_kept';
            }

            // The same AWB is already applied: don't write the order note, status
            // change and hook a second time.
            if ($existing_awb !== '' && $existing_awb === (string) $airwaybill) {
                return 'already_applied';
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

            // Fire action hook for extensibility
            do_action('aw_shipping_awb_callback_received', $wc_order, $airwaybill, $api_order_id);

            return 'applied';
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

            // Only the order that booked this shipment: a failure for another booking
            // must never wipe this order's shipment meta.
            $match = $this->match_callback_order($request, 'failed');
            if ($match instanceof WP_REST_Response) {
                return $match;
            }
            $wc_order = $match['order'];

            // Status the order had when Generate Resi was clicked (read before the
            // shipment meta is cleared)
            $previous_status = (string) $wc_order->get_meta('_aw_fulfillment_prev_wc_status', true);

            $wc_order->update_meta_data('_everpro_fulfillment_status', 'FAILED');
            $wc_order->update_meta_data('_everpro_failure_message', $error_message);
            $wc_order->update_meta_data('_everpro_failure_callback_at', current_time('mysql'));

            // Remove ALL shipment meta keys to allow retry (saves the order)
            aw_shipping_clear_shipment_meta($wc_order);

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
            } else {
                // Not configured: still undo our own move to "Menunggu Resi", or the
                // order would stay there with no Generate Resi button (that status
                // is not eligible) and the failed shipment could never be retried.
                aw_shipping_restore_pre_shipment_status(
                    $wc_order,
                    $previous_status,
                    __('Order status restored after AWB generation failure', 'agenwebsite-shipping')
                );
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

            // Only the order that booked this shipment (a DELIVERED for another site's
            // order with the same number must not complete this one)
            $match = $this->match_callback_order($request, 'status_update');
            if ($match instanceof WP_REST_Response) {
                return $match;
            }
            $wc_order = $match['order'];

            // Apply the tracking status via the shared method - single source of truth for the
            // webhook, the manual "Track" action, and the hourly refresh cron.
            $this->apply_tracking_status_to_order($wc_order, $tracking_status, 'callback');

            $this->log_callback('Status update callback processed', $request, true);

            return new WP_REST_Response(array(
                'success' => true,
                'message' => __('Status update processed', 'agenwebsite-shipping'),
                'order_id' => $order_id,
                'wc_order_id' => $wc_order->get_id(),
                'tracking_status' => $tracking_status,
            ), 200);
        }

        /**
         * Apply a courier tracking status to a WooCommerce order
         *
         * Single source of truth shared by the push webhook (status_update callback),
         * the manual "Track" admin action, and the hourly refresh cron so every path
         * produces an identical end state (fulfillment meta, WC status transition on
         * delivered, order note, action hook).
         *
         * The note + status transition + action hook only fire when the tracking status
         * actually CHANGES, so the hourly pull cron never spams duplicate notes for an
         * order that sits in the same status for days. The delivered transition is
         * inherently idempotent (it only fires while the order is still shipped/processing).
         *
         * @param WC_Order $wc_order        The WooCommerce order object
         * @param string   $tracking_status The raw courier status (e.g. "DELIVERED", "RETURN")
         * @param string   $context         Where the update came from (callback|manual|cron)
         * @return bool True when the order was updated, false on invalid input
         */
        public function apply_tracking_status_to_order($wc_order, $tracking_status, $context = 'callback')
        {
            if (!$wc_order || $tracking_status === null || $tracking_status === '') {
                return false;
            }

            $settings = aw_shipping_options();
            $auto_complete = ($settings['callback_auto_complete_on_delivered'] ?? 'yes') === 'yes';
            $delivered_status = $settings['callback_delivered_order_status'] ?? 'completed';

            $previous_status = (string) $wc_order->get_meta('_aw_fulfillment_tracking_status', true);
            $status_changed = strcasecmp($previous_status, (string) $tracking_status) !== 0;

            // Persist the latest tracking status (mirrors the previous webhook behaviour).
            $wc_order->update_meta_data($this->meta_keys['status'], strtolower($tracking_status));
            $wc_order->update_meta_data('_aw_fulfillment_tracking_status', $tracking_status);
            $wc_order->save();

            // Nothing further to do when the status is unchanged - avoids hourly note spam.
            if (!$status_changed) {
                return true;
            }

            // Auto-complete on delivered/completed. Only transitions from shipped/processing,
            // which makes re-runs idempotent (once completed it is no longer in those states).
            $is_delivered = in_array(strtoupper($tracking_status), array('DELIVERED', 'COMPLETED'), true);
            if ($auto_complete && $is_delivered) {
                $current_status = $wc_order->get_status();
                if (in_array($current_status, array('shipped', 'processing'), true)) {
                    $wc_order->update_status(
                        $delivered_status,
                        sprintf(
                            /* translators: 1: tracking status, 2: source context */
                            __('Order marked as %1$s via tracking status (%2$s)', 'agenwebsite-shipping'),
                            $tracking_status,
                            $context
                        )
                    );
                }
            }

            $wc_order->add_order_note(sprintf(
                /* translators: %s: tracking status */
                __('Tracking status update received: %s', 'agenwebsite-shipping'),
                $tracking_status
            ));

            do_action('aw_shipping_status_update_callback_received', $wc_order, $tracking_status, $context);

            return true;
        }

        /**
         * Find the order a callback is for, or the response that refuses it
         *
         * api-core used to send each callback to every domain on the license, and the
         * callback named only a WooCommerce order id. Another site on the same license
         * with its own order of that number would then take a foreign AWB, mark the order
         * shipped and email its customer. A callback is now applied only to the order
         * that booked the shipment:
         *
         * - With `reference_id` (api-core since 2026-11-19): the order holding that
         *   reference (_aw_fulfillment_reference_id, saved from the create-order
         *   response). An order with another reference is refused, as is an order with
         *   none. The exception is an order whose Generate Resi request left
         *   _aw_fulfillment_shipment_data but no reply (response lost, or the callback
         *   won the race against it). That order may take an AWB or failure callback,
         *   and only when api-core says it sent the callback to this store alone
         *   (`callback_scope` = booking_domain).
         * - Without `reference_id` (older api-core, or a job queued before the update):
         *   only an order with its own booking, i.e. an _aw_fulfillment_order_id for this
         *   order id, never a bare order id.
         *
         * Refusals are non-2xx, so api-core retries (5 min apart). That covers a callback
         * that arrives before the create-order response has been saved.
         *
         * @param WP_REST_Request $request The REST request object
         * @param string          $type    awb | failed | status_update
         * @return array|WP_REST_Response array('order' => WC_Order, 'via' => reference|unconfirmed|legacy)
         */
        private function match_callback_order($request, $type)
        {
            $order_id     = (string) $request->get_param('order_id');
            $reference_id = trim((string) $request->get_param('reference_id'));
            $scope        = (string) $request->get_param('callback_scope');

            if ($reference_id === '') {
                $wc_order = $this->find_order_by_api_id($order_id);
                if (!$wc_order) {
                    return $this->reject_callback(404, 'order_not_found', __('Order not found', 'agenwebsite-shipping'), $request);
                }
                if (!$this->order_booked_shipment($wc_order, $order_id)) {
                    return $this->reject_callback(
                        409,
                        'no_pending_shipment',
                        __('Order has no shipment booked from this site', 'agenwebsite-shipping'),
                        $request,
                        $wc_order
                    );
                }
                return array('order' => $wc_order, 'via' => 'legacy');
            }

            $wc_order = wc_get_order($order_id);
            if ($wc_order && $this->order_reference($wc_order) === $reference_id) {
                return array('order' => $wc_order, 'via' => 'reference');
            }

            $by_reference = $this->find_order_by_reference($reference_id);
            if ($by_reference) {
                return array('order' => $by_reference, 'via' => 'reference');
            }

            if ($wc_order
                && $scope === 'booking_domain'
                && in_array($type, array('awb', 'failed'), true)
                && $this->is_unconfirmed_booking($wc_order, $order_id)) {
                // Reply probably still being saved: let api-core retry rather than
                // apply the AWB twice (here and from the create-order reply).
                $requested_at = (int) $wc_order->get_meta('_aw_fulfillment_requested_at', true);
                if ($requested_at > 0 && (time() - $requested_at) < self::UNCONFIRMED_GRACE) {
                    return $this->reject_callback(
                        409,
                        'booking_in_progress',
                        __('Shipment request still being saved, retry later', 'agenwebsite-shipping'),
                        $request,
                        $wc_order
                    );
                }
                return array('order' => $wc_order, 'via' => 'unconfirmed');
            }

            if ($wc_order && $this->order_reference($wc_order) !== '') {
                return $this->reject_callback(
                    409,
                    'reference_mismatch',
                    __('Order belongs to another shipment', 'agenwebsite-shipping'),
                    $request,
                    $wc_order
                );
            }

            return $this->reject_callback(
                404,
                'shipment_not_found',
                __('No order on this site booked this shipment', 'agenwebsite-shipping'),
                $request,
                $wc_order ?: null
            );
        }

        /**
         * Shipment reference saved on the order at Generate Resi
         *
         * @param WC_Order $wc_order
         * @return string
         */
        private function order_reference($wc_order)
        {
            return trim((string) $wc_order->get_meta($this->meta_keys['reference_id'], true));
        }

        /**
         * Whether the order booked a shipment for this API order id itself
         *
         * The saved API order id is "{LICENSE_PREFIX}-{order id}" for saldo-billed
         * integrators and the bare order id otherwise; callbacks carry the bare id.
         *
         * @param WC_Order $wc_order
         * @param string   $order_id Order id from the callback
         * @return bool
         */
        private function order_booked_shipment($wc_order, $order_id)
        {
            $order_id = (string) $order_id;
            if ($order_id === '') {
                return false;
            }
            if ($this->order_reference($wc_order) === $order_id) {
                return true;
            }

            $api_order_id = (string) $wc_order->get_meta($this->meta_keys['order_id_api'], true);
            if ($api_order_id === '') {
                return false;
            }
            if ($api_order_id === $order_id) {
                return true;
            }

            $suffix = '-' . $order_id;
            return strlen($api_order_id) > strlen($suffix)
                && substr($api_order_id, -strlen($suffix)) === $suffix;
        }

        /**
         * A Generate Resi request was sent for this order but its reply never got saved
         *
         * ajax_create_shipment() saves _aw_fulfillment_shipment_data BEFORE calling
         * create-order and the API order id, reference and AWB AFTER it replies. Data
         * without the rest means the reply was lost (timeout, the site was down) or
         * hasn't been saved yet.
         *
         * @param WC_Order $wc_order
         * @param string   $order_id Order id from the callback
         * @return bool
         */
        private function is_unconfirmed_booking($wc_order, $order_id)
        {
            if ($this->order_reference($wc_order) !== ''
                || (string) $wc_order->get_meta($this->meta_keys['order_id_api'], true) !== ''
                || (string) $wc_order->get_meta($this->meta_keys['tracking_number'], true) !== '') {
                return false;
            }

            $data = json_decode((string) $wc_order->get_meta('_aw_fulfillment_shipment_data', true), true);
            if (!is_array($data) || empty($data)) {
                return false;
            }

            return !isset($data['order_id']) || (string) $data['order_id'] === (string) $order_id;
        }

        /**
         * Save the booking details a lost create-order reply would have saved
         *
         * Only what the callback proves (its reference) and what the request sent
         * (_aw_fulfillment_shipment_data), so later status callbacks, tracking, claims
         * and Cek Resi find the shipment.
         *
         * @param WC_Order        $wc_order
         * @param WP_REST_Request $request
         */
        private function adopt_unconfirmed_booking($wc_order, $request)
        {
            $order_id = (string) $request->get_param('order_id');
            $data = json_decode((string) $wc_order->get_meta('_aw_fulfillment_shipment_data', true), true);
            $data = is_array($data) ? $data : array();

            $integrator = isset($data['integrator']) ? (string) $data['integrator'] : 'agenwebsite';
            $api_order_id = $order_id;
            // Saldo-billed integrators: api-core stores the order as {LICENSE_PREFIX}-{id}
            if (in_array($integrator, array('agenwebsite', 'lalamove'), true)) {
                $prefix = strtoupper(explode('-', (string) aw_shipping_license())[0]);
                if ($prefix !== '') {
                    $api_order_id = $prefix . '-' . $order_id;
                }
            }

            $wc_order->update_meta_data($this->meta_keys['reference_id'], trim((string) $request->get_param('reference_id')));
            $wc_order->update_meta_data($this->meta_keys['order_id_api'], $api_order_id);
            if ((string) $wc_order->get_meta($this->meta_keys['courier'], true) === '' && !empty($data['courier'])) {
                $wc_order->update_meta_data($this->meta_keys['courier'], (string) $data['courier']);
            }
            if ((string) $wc_order->get_meta('_aw_fulfillment_service_code', true) === '' && !empty($data['service_code'])) {
                $wc_order->update_meta_data('_aw_fulfillment_service_code', (string) $data['service_code']);
            }
            $wc_order->save();

            $this->log_callback('Booking reply was never saved; reference taken from the callback', $request, null);
        }

        /**
         * Find the order that holds a shipment reference
         *
         * @param string $reference_id
         * @return WC_Order|null
         */
        private function find_order_by_reference($reference_id)
        {
            if ($reference_id === '') {
                return null;
            }

            $orders = wc_get_orders(array(
                'limit' => 1,
                'meta_key' => $this->meta_keys['reference_id'],
                'meta_value' => $reference_id,
                'meta_compare' => '=',
            ));

            return !empty($orders) ? $orders[0] : null;
        }

        /**
         * Refuse a callback (non-2xx, so api-core retries it later)
         *
         * @param int             $http     HTTP status
         * @param string          $code     Machine-readable reason
         * @param string          $message  Human-readable reason
         * @param WP_REST_Request $request
         * @param WC_Order|null   $wc_order The order the order id pointed to, if any
         * @return WP_REST_Response
         */
        private function reject_callback($http, $code, $message, $request, $wc_order = null)
        {
            $this->log_callback('Callback refused (' . $code . ')' . ($wc_order ? ' for order #' . $wc_order->get_id() : ''), $request, false);

            return new WP_REST_Response(array(
                'success' => false,
                'code' => $code,
                'message' => $message,
                'order_id' => (string) $request->get_param('order_id'),
            ), $http);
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
                    'status' => $request->get_param('status'),
                    'reference_id' => $request->get_param('reference_id'),
                    'callback_scope' => $request->get_param('callback_scope'),
                ),
                'success' => $success,
                'message' => $message,
            );

            error_log('[AWShipping Callback] ' . wp_json_encode($log_entry));
        }
    }

endif;

if (!function_exists('aw_shipping_awb_callback')):
    /**
     * Get the shared AWB callback handler instance
     *
     * Lets other classes (e.g. the manual "Cek Resi" admin action) reuse the
     * callback's AWB-apply logic via aw_shipping_awb_callback()->apply_awb_to_order().
     *
     * @return AWShipping_AWB_Callback
     */
    function aw_shipping_awb_callback()
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new AWShipping_AWB_Callback();
        }
        return $instance;
    }
endif;

// Initialize the callback handler
aw_shipping_awb_callback();
