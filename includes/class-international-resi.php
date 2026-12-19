<?php

/**
 * Input Resi Manual for orders shipped abroad.
 *
 * Generate Resi books a domestic AWB (AgenWebsite / Everpro): api-core needs an
 * Indonesian kecamatan and kelurahan, so an order to Petaling Jaya ended in
 * "Data penerima belum lengkap: Kecamatan dan Kelurahan/Desa wajib diisi"
 * (Paulette Kids #13246). International rates at checkout come from
 * /price-international (JNE International, POS International) and the merchant
 * drops the parcel off at the counter, so these orders get a manual resi
 * instead: the Resi column shows "Input Resi Manual" + a "Luar negeri ·
 * drop-off" badge, and no AWB, rates or pickup call is ever made for them.
 *
 * The resi is stored like a resi typed in the order-edit tracking meta box
 * (AWShipping_Tracking::save()), so the order admin, the buyer's order page, the
 * "Pesanan Dikirim" email, the Track button and the tracking cron all read it the
 * same way. The courier is stored as api-core's tracking code (`jne` / `pos`):
 * /shipping/tracking tracks both by AWB, and a "Lacak di situs kurir" link is
 * shown next to it in case the courier's API does not know an international
 * number. No balance is touched.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_International_Resi')):

    class AWShipping_International_Resi
    {
        const AJAX_SAVE = 'aw_fulfillment_save_international_resi';
        const AJAX_REMOVE = 'aw_fulfillment_remove_international_resi';

        /**
         * Uppercase letters, digits and dashes, 5-40 characters (after
         * normalize_resi()).
         */
        const RESI_PATTERN = '/^[A-Z0-9-]{5,40}$/';

        /**
         * Error code of every Generate Resi / Pengiriman Massal refusal for an
         * order shipped abroad. Pengiriman Massal skips the row on it.
         */
        const REFUSAL_CODE = 'international_manual';

        /**
         * Meta written by save() and removed by remove(). The first four are the
         * keys AWShipping_Tracking::save() writes for a manual resi.
         *
         * @var string[]
         */
        protected static $resi_meta = array(
            '_woocommerce_agenwebsite_tracking_number',
            '_woocommerce_agenwebsite_tracking_courier',
            '_aw_fulfillment_tracking_number',
            '_aw_fulfillment_courier',
            '_aw_fulfillment_status',
            '_aw_fulfillment_manual_awb',
            '_aw_fulfillment_untrackable',
            '_aw_fulfillment_prev_wc_status',
        );

        /**
         * Courier tracking snapshot (Track button, hourly cron). Stale once the
         * resi changes.
         *
         * @var string[]
         */
        protected static $snapshot_meta = array(
            '_aw_fulfillment_tracking_status',
            '_aw_fulfillment_tracking_message',
            '_aw_fulfillment_tracking_date',
            '_aw_fulfillment_tracking_checked_at',
        );

        public function __construct()
        {
            add_action('wp_ajax_' . self::AJAX_SAVE, array($this, 'ajax_save'));
            add_action('wp_ajax_' . self::AJAX_REMOVE, array($this, 'ajax_remove'));

            // Same seams as Pengiriman Massal: they only fire on the orders list,
            // with Generate Resi switched on (enable_order_list_fulfillment)
            add_action('aw_shipping_fulfillment_orders_enqueue', array($this, 'enqueue_assets'), 10, 1);
            add_action('aw_shipping_fulfillment_modals', array($this, 'render_modal'), 10, 1);
        }

        /* ------------------------------------------------------------------
         * Order helpers
         * ------------------------------------------------------------------ */

        /**
         * Destination country: the shipping country, else the billing country.
         *
         * @param WC_Order $order
         * @return string ISO 3166-1 alpha-2, uppercase ('' when unknown)
         */
        public static function get_country($order)
        {
            if (!$order instanceof WC_Order) {
                return '';
            }

            $country = strtoupper(trim((string) $order->get_shipping_country()));
            if ($country === '') {
                $country = strtoupper(trim((string) $order->get_billing_country()));
            }

            return $country;
        }

        /**
         * Is the order shipped outside Indonesia? An order without any country
         * counts as domestic (Generate Resi behaves as before).
         *
         * @param WC_Order $order
         * @return bool
         */
        public static function is_international($order)
        {
            if (!$order instanceof WC_Order) {
                return false;
            }

            $country = self::get_country($order);

            /**
             * @param bool     $is_international
             * @param WC_Order $order
             * @param string   $country
             */
            return (bool) apply_filters('aw_shipping_order_is_international', $country !== '' && $country !== 'ID', $order, $country);
        }

        /**
         * Country name for the modal ("Malaysia"), falling back to the code.
         *
         * @param WC_Order $order
         * @return string
         */
        public static function get_country_name($order)
        {
            $code = self::get_country($order);
            if ($code !== '' && function_exists('WC') && WC() && isset(WC()->countries)) {
                $countries = WC()->countries->get_countries();
                if (isset($countries[$code])) {
                    return html_entity_decode(wp_strip_all_tags($countries[$code]), ENT_QUOTES, 'UTF-8');
                }
            }

            return $code;
        }

        /**
         * Couriers that carry this plugin's international rates
         * (/price-international), keyed by api-core's tracking courier code.
         *
         * @return array code => label
         */
        public static function couriers()
        {
            return (array) apply_filters('aw_shipping_international_resi_couriers', array(
                'jne' => __('JNE International', 'agenwebsite-shipping'),
                'pos' => __('POS International', 'agenwebsite-shipping'),
            ));
        }

        /**
         * @param string $code
         * @return string Label, or the uppercased code for an unknown courier
         */
        public static function courier_label($code)
        {
            $couriers = self::couriers();
            $code = strtolower((string) $code);

            return isset($couriers[$code]) ? $couriers[$code] : strtoupper($code);
        }

        /**
         * Shipping method the buyer chose, as shown on the order
         * ("JNE International INTL").
         *
         * @param WC_Order $order
         * @return string
         */
        public static function get_shipping_title($order)
        {
            if (!$order instanceof WC_Order) {
                return '';
            }

            foreach ($order->get_items('shipping') as $item) {
                $title = trim(wp_strip_all_tags((string) $item->get_method_title()));
                if ($title !== '') {
                    return $title;
                }
            }

            return trim(wp_strip_all_tags((string) $order->get_shipping_method()));
        }

        /**
         * Courier of the buyer's shipping method, to preselect in the modal: the
         * rate's courier meta (`jne` / `pos`), the service id prefix, then the
         * method title. '' when the order was shipped with something else.
         *
         * @param WC_Order $order
         * @return string
         */
        public static function detect_courier($order)
        {
            if (!$order instanceof WC_Order) {
                return '';
            }

            $couriers = self::couriers();
            $selection = AWShipping_Rate_Matcher::get_customer_selection($order);

            if ($selection['courier'] !== '' && isset($couriers[$selection['courier']])) {
                return $selection['courier'];
            }

            $title = strtolower(self::get_shipping_title($order) . ' ' . $selection['label']);
            foreach (array_keys($couriers) as $code) {
                if (preg_match('/\b' . preg_quote($code, '/') . '\b/', $title)) {
                    return $code;
                }
            }

            return '';
        }

        /**
         * Uppercase, without whitespace. Validation is is_valid_resi()'s job.
         *
         * @param mixed $raw
         * @return string
         */
        public static function normalize_resi($raw)
        {
            if (!is_scalar($raw)) {
                return '';
            }

            return strtoupper(preg_replace('/\s+/', '', (string) $raw));
        }

        /**
         * @param string $resi Normalized resi
         * @return bool
         */
        public static function is_valid_resi($resi)
        {
            return is_string($resi) && preg_match(self::RESI_PATTERN, $resi) === 1;
        }

        /**
         * Public tracking page of the courier. POS opens with the resi already in
         * the form (/id/tracking/<resi>); JNE's page only takes the resi by POST
         * (CSRF token, no query parameter), so it opens empty.
         *
         * @param string $courier
         * @param string $resi
         * @return string '' for other couriers
         */
        public static function tracking_url($courier, $resi)
        {
            $courier = strtolower((string) $courier);
            $url = '';

            if ($courier === 'jne') {
                $url = 'https://www.jne.co.id/tracking-package';
            } elseif ($courier === 'pos') {
                $url = 'https://www.posindonesia.co.id/id/tracking';
                if ((string) $resi !== '') {
                    $url .= '/' . rawurlencode((string) $resi);
                }
            }

            return (string) apply_filters('aw_shipping_international_tracking_url', $url, $courier, $resi);
        }

        /**
         * Current resi of the order ('' when none).
         *
         * @param WC_Order $order
         * @return string
         */
        public static function get_resi($order)
        {
            $resi = (string) $order->get_meta('_woocommerce_agenwebsite_tracking_number', true);
            if ($resi === '') {
                $resi = (string) $order->get_meta('_aw_fulfillment_tracking_number', true);
            }

            return $resi;
        }

        /**
         * Current courier code of the order's resi.
         *
         * @param WC_Order $order
         * @return string
         */
        public static function get_resi_courier($order)
        {
            $courier = (string) $order->get_meta('_woocommerce_agenwebsite_tracking_courier', true);
            if ($courier === '') {
                $courier = (string) $order->get_meta('_aw_fulfillment_courier', true);
            }

            return strtolower($courier);
        }

        /**
         * May this flow write or remove the order's resi? Only an order shipped
         * abroad with no shipment booked through Generate Resi (API order id) or
         * the old standalone Everpro flow.
         *
         * @param WC_Order $order
         * @return bool
         */
        public static function can_edit($order)
        {
            return self::is_international($order)
                && (string) $order->get_meta('_aw_fulfillment_order_id', true) === ''
                && (string) $order->get_meta('_everpro_reference_id', true) === '';
        }

        /**
         * Pengiriman Massal row note, and the refusal of every Generate Resi call.
         *
         * @return string
         */
        public static function refusal_message()
        {
            return __('Luar negeri, input resi manual', 'agenwebsite-shipping');
        }

        /* ------------------------------------------------------------------
         * Resi column (called from AWShipping_Fulfillment_Orders)
         * ------------------------------------------------------------------ */

        /**
         * @return string
         */
        protected static function badge()
        {
            return '<span class="aw-badge aw-badge-intl" title="' . esc_attr__('Kiriman luar negeri: antar paket ke agen kurir, lalu input resinya di sini.', 'agenwebsite-shipping') . '">'
                . esc_html__('Luar negeri · drop-off', 'agenwebsite-shipping') . '</span>';
        }

        /**
         * Button that opens the Input Resi Manual modal.
         *
         * @param WC_Order $order
         * @param string   $label
         * @param string   $resi    Current resi (editing), or ''
         * @param string   $courier Current courier code (editing), or ''
         * @param string   $class   Extra button classes
         */
        protected static function render_open_button($order, $label, $resi, $courier, $class)
        {
            ?>
            <button type="button"
                    class="button button-small aw-intl-resi-open <?php echo esc_attr($class); ?>"
                    data-order-id="<?php echo esc_attr($order->get_id()); ?>"
                    data-order-number="<?php echo esc_attr($order->get_order_number()); ?>"
                    data-country="<?php echo esc_attr(self::get_country_name($order)); ?>"
                    data-method="<?php echo esc_attr(self::get_shipping_title($order)); ?>"
                    data-courier="<?php echo esc_attr($courier !== '' ? $courier : self::detect_courier($order)); ?>"
                    data-resi="<?php echo esc_attr($resi); ?>">
                <?php echo esc_html($label); ?>
            </button>
            <?php
        }

        /**
         * No resi yet: badge + "Input Resi Manual" (instead of Generate Resi). The
         * button follows the same status + capability gate as Generate Resi.
         *
         * @param WC_Order $order
         * @param bool     $can_generate
         */
        public static function render_empty_column($order, $can_generate)
        {
            ?>
            <div class="aw-fulfillment-empty aw-intl-resi" data-order-id="<?php echo esc_attr($order->get_id()); ?>">
                <?php echo self::badge(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge() ?>
                <?php if ($can_generate && self::can_edit($order)) : ?>
                <div class="aw-actions">
                    <?php self::render_open_button($order, __('Input Resi Manual', 'agenwebsite-shipping'), '', '', 'button-primary'); ?>
                </div>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * Under the resi of an order shipped abroad: badge, courier and the
         * courier's own tracking page.
         *
         * @param WC_Order $order
         * @param string   $resi
         * @param string   $courier
         */
        public static function render_shipped_info($order, $resi, $courier)
        {
            $url = self::tracking_url($courier, $resi);
            ?>
            <div class="aw-intl-resi-line">
                <?php echo self::badge(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in badge() ?>
                <?php if ($courier !== '') : ?>
                    <span class="aw-intl-resi-courier"><?php echo esc_html(self::courier_label($courier)); ?></span>
                <?php endif; ?>
                <?php if ($url !== '') : ?>
                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" class="aw-intl-resi-track"><?php esc_html_e('Lacak di situs kurir', 'agenwebsite-shipping'); ?></a>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * "Ubah" in the actions row: change or remove the manual resi.
         *
         * @param WC_Order $order
         * @param string   $resi
         * @param string   $courier
         */
        public static function render_edit_button($order, $resi, $courier)
        {
            if (!self::can_edit($order) || !current_user_can(aw_shipping_fulfillment_cap())) {
                return;
            }

            self::render_open_button($order, __('Ubah', 'agenwebsite-shipping'), $resi, $courier, '');
        }

        /* ------------------------------------------------------------------
         * Buyer side
         * ------------------------------------------------------------------ */

        /**
         * "Lacak di situs kurir" under the resi on the buyer's order page.
         *
         * @param WC_Order $order
         */
        public static function render_buyer_link($order)
        {
            if (!self::is_international($order)) {
                return;
            }

            $url = self::tracking_url(self::get_resi_courier($order), self::get_resi($order));
            if ($url === '') {
                return;
            }

            echo '<p class="aw-intl-tracking-link"><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">'
                . esc_html__('Lacak di situs kurir', 'agenwebsite-shipping') . '</a></p>';
        }

        /* ------------------------------------------------------------------
         * Assets + modal
         * ------------------------------------------------------------------ */

        /**
         * @param string $hook
         */
        public function enqueue_assets($hook)
        {
            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                return;
            }

            wp_enqueue_style(
                'aw-fulfillment-international',
                aw_shipping_plugin_url() . '/assets/css/fulfillment-international.css',
                array('aw-fulfillment-orders'),
                aw_shipping_asset_version('assets/css/fulfillment-international.css')
            );

            wp_enqueue_script(
                'aw-fulfillment-international',
                aw_shipping_plugin_url() . '/assets/js/fulfillment-international.js',
                array('jquery', 'aw-fulfillment-orders'),
                aw_shipping_asset_version('assets/js/fulfillment-international.js'),
                true
            );

            wp_localize_script('aw-fulfillment-international', 'awFulfillmentIntl', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('aw_fulfillment_nonce'),
                'save_action' => self::AJAX_SAVE,
                'remove_action' => self::AJAX_REMOVE,
                'pattern' => '^[A-Z0-9-]{5,40}$',
                'i18n' => array(
                    'title_new' => __('Input Resi Manual', 'agenwebsite-shipping'),
                    'title_edit' => __('Ubah Resi Manual', 'agenwebsite-shipping'),
                    'method_unknown' => __('(tidak tercatat di pesanan)', 'agenwebsite-shipping'),
                    'courier_required' => __('Pilih kurir: JNE International atau POS International.', 'agenwebsite-shipping'),
                    'resi_invalid' => __('Nomor resi 5-40 karakter, hanya huruf, angka, dan tanda hubung (-).', 'agenwebsite-shipping'),
                    'saving' => __('Menyimpan...', 'agenwebsite-shipping'),
                    'save' => __('Simpan', 'agenwebsite-shipping'),
                    'removing' => __('Menghapus...', 'agenwebsite-shipping'),
                    'remove' => __('Hapus Resi', 'agenwebsite-shipping'),
                    /* translators: %s: tracking number */
                    'remove_confirm' => __('Hapus resi %s dari pesanan ini?', 'agenwebsite-shipping'),
                    'connection_error' => __('Gagal terhubung dengan server. Periksa koneksi internet Anda, lalu coba lagi.', 'agenwebsite-shipping'),
                ),
            ));
        }

        /**
         * @param array $features Integrator feature flags
         */
        public function render_modal($features)
        {
            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                return;
            }

            $couriers = self::couriers();
            include aw_shipping_plugin_path() . '/views/modals/international-resi-modal.php';
        }

        /* ------------------------------------------------------------------
         * AJAX
         * ------------------------------------------------------------------ */

        /**
         * Nonce + capability + order lookup shared by both actions. Sends the
         * JSON error itself.
         *
         * @return WC_Order|false
         */
        protected function load_request_order()
        {
            if (!check_ajax_referer('aw_fulfillment_nonce', 'nonce', false)) {
                wp_send_json_error(array('message' => __('Sesi kedaluwarsa. Muat ulang halaman, lalu coba lagi.', 'agenwebsite-shipping')));
                return false;
            }

            if (!current_user_can(aw_shipping_fulfillment_cap())) {
                wp_send_json_error(array('message' => 'Unauthorized'));
                return false;
            }

            $order = wc_get_order(isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0);
            if (!$order) {
                wp_send_json_error(array('message' => __('Pesanan tidak ditemukan', 'agenwebsite-shipping')));
                return false;
            }

            if (!self::is_international($order)) {
                wp_send_json_error(array(
                    'code' => 'not_international',
                    'message' => __('Input Resi Manual hanya untuk pesanan ke luar negeri. Pesanan dalam negeri memakai Generate Resi.', 'agenwebsite-shipping'),
                ));
                return false;
            }

            if (!self::can_edit($order)) {
                wp_send_json_error(array(
                    'code' => 'already_processed',
                    'message' => __('Pesanan ini sudah punya pengiriman dari Generate Resi.', 'agenwebsite-shipping'),
                ));
                return false;
            }

            return $order;
        }

        /**
         * AJAX: save (add or change) the manual resi of an order shipped abroad.
         *
         * POST: order_id, courier (jne|pos), resi.
         */
        public function ajax_save()
        {
            $order = $this->load_request_order();
            if (!$order) {
                return;
            }

            $courier = isset($_POST['courier']) ? sanitize_key(wp_unslash($_POST['courier'])) : '';
            if (!isset(self::couriers()[$courier])) {
                wp_send_json_error(array(
                    'code' => 'invalid_courier',
                    'field' => 'courier',
                    'message' => __('Pilih kurir: JNE International atau POS International.', 'agenwebsite-shipping'),
                ));
                return;
            }

            $resi = self::normalize_resi(isset($_POST['resi']) ? sanitize_text_field(wp_unslash($_POST['resi'])) : '');
            if (!self::is_valid_resi($resi)) {
                wp_send_json_error(array(
                    'code' => 'invalid_resi',
                    'field' => 'resi',
                    'message' => __('Nomor resi 5-40 karakter, hanya huruf, angka, dan tanda hubung (-).', 'agenwebsite-shipping'),
                ));
                return;
            }

            // A first resi follows Generate Resi's status gate (Syarat Generate
            // Resi); changing one is always allowed (the order is Shipped by then)
            $is_new = self::get_resi($order) === '';
            if ($is_new && !aw_shipping_can_generate_resi($order)) {
                wp_send_json_error(array(
                    'code' => 'status_not_eligible',
                    'message' => sprintf(
                        /* translators: %s: WooCommerce order status label */
                        __('Status pesanan "%s" tidak diizinkan untuk Generate Resi. Atur status yang diizinkan di AgenWebsite Shipping > Fulfillment > Pengaturan.', 'agenwebsite-shipping'),
                        wc_get_order_status_name($order->get_status())
                    ),
                ));
                return;
            }

            $status_before = $order->get_status();
            $result = self::save($order, $resi, $courier);

            wp_send_json_success(array(
                'message' => $result['changed'] ? __('Resi tersimpan.', 'agenwebsite-shipping') : __('Tidak ada perubahan.', 'agenwebsite-shipping'),
                'tracking_number' => $resi,
                'courier' => $courier,
                'courier_label' => self::courier_label($courier),
                'wc_status' => $order->get_status(),
                'status_changed' => $order->get_status() !== $status_before,
                'html' => AWShipping_Fulfillment_Orders::get_column_html($order),
            ));
        }

        /**
         * AJAX: remove the manual resi; the order goes back to the status it had
         * before the resi was saved here.
         *
         * POST: order_id.
         */
        public function ajax_remove()
        {
            $order = $this->load_request_order();
            if (!$order) {
                return;
            }

            if (self::get_resi($order) === '') {
                wp_send_json_error(array('message' => __('Pesanan ini belum punya resi.', 'agenwebsite-shipping')));
                return;
            }

            $status_before = $order->get_status();
            self::remove($order);

            wp_send_json_success(array(
                'message' => __('Resi dihapus.', 'agenwebsite-shipping'),
                'wc_status' => $order->get_status(),
                'status_changed' => $order->get_status() !== $status_before,
                'html' => AWShipping_Fulfillment_Orders::get_column_html($order),
            ));
        }

        /* ------------------------------------------------------------------
         * Storage
         * ------------------------------------------------------------------ */

        /**
         * Store the resi the way the tracking meta box stores a manual resi, flag
         * it manual (the AWB callback never overwrites it, Batalkan is not
         * offered) and, for a first resi, move the order to Shipped like Generate
         * Resi does, which sends the "Pesanan Dikirim" email.
         *
         * @param WC_Order $order
         * @param string   $resi    Normalized, valid resi
         * @param string   $courier Courier code (key of couriers())
         * @return array{changed:bool,is_new:bool}
         */
        public static function save($order, $resi, $courier)
        {
            $old_resi = self::get_resi($order);
            $old_courier = self::get_resi_courier($order);
            $is_new = $old_resi === '';
            $changed = $is_new || $old_resi !== $resi || $old_courier !== $courier;

            if (!$changed) {
                return array('changed' => false, 'is_new' => false);
            }

            $order->update_meta_data('_woocommerce_agenwebsite_tracking_number', $resi);
            $order->update_meta_data('_woocommerce_agenwebsite_tracking_courier', $courier);
            $order->update_meta_data('_aw_fulfillment_tracking_number', $resi);
            $order->update_meta_data('_aw_fulfillment_courier', $courier);
            $order->update_meta_data('_aw_fulfillment_status', 'shipped');
            $order->update_meta_data('_aw_fulfillment_manual_awb', 'yes');
            $order->delete_meta_data('_aw_fulfillment_untrackable');

            // The old resi's courier status no longer applies
            foreach (self::$snapshot_meta as $key) {
                $order->delete_meta_data($key);
            }

            $label = self::courier_label($courier);
            $statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();
            $move_to_shipped = $is_new && isset($statuses['wc-shipped']) && $order->get_status() !== 'shipped';

            if ($move_to_shipped) {
                // Remembered so removing the resi puts the order back
                $order->update_meta_data('_aw_fulfillment_prev_wc_status', $order->get_status());
            }

            $order->save();

            if ($is_new) {
                /* translators: 1: tracking number, 2: courier */
                $note = sprintf(__('Resi luar negeri diinput manual: %1$s (%2$s, drop-off).', 'agenwebsite-shipping'), $resi, $label);
            } else {
                /* translators: 1: old tracking number, 2: new tracking number, 3: courier */
                $note = sprintf(__('Resi luar negeri diubah: %1$s → %2$s (%3$s).', 'agenwebsite-shipping'), $old_resi, $resi, $label);
            }

            if ($move_to_shipped) {
                $order->update_status('shipped', $note);
            } else {
                $order->add_order_note($note);
            }

            /**
             * @param WC_Order $order
             * @param string   $resi
             * @param string   $courier
             * @param bool     $is_new
             */
            do_action('aw_shipping_international_resi_saved', $order, $resi, $courier, $is_new);

            return array('changed' => true, 'is_new' => $is_new);
        }

        /**
         * Remove the manual resi and, when save() moved the order to Shipped, put
         * back the status it had before.
         *
         * @param WC_Order $order
         */
        public static function remove($order)
        {
            $old_resi = self::get_resi($order);
            $previous_status = (string) $order->get_meta('_aw_fulfillment_prev_wc_status', true);

            foreach (array_merge(self::$resi_meta, self::$snapshot_meta) as $key) {
                $order->delete_meta_data($key);
            }
            $order->save();

            /* translators: %s: tracking number */
            $note = sprintf(__('Resi luar negeri dihapus: %s', 'agenwebsite-shipping'), $old_resi);

            if ($previous_status === '' || !aw_shipping_restore_pre_shipment_status($order, $previous_status, $note, array('shipped'))) {
                $order->add_order_note($note);
            }

            /**
             * @param WC_Order $order
             * @param string   $old_resi
             */
            do_action('aw_shipping_international_resi_removed', $order, $old_resi);
        }
    }

endif;

// Instantiate the class
new AWShipping_International_Resi();
