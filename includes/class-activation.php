<?php

/**
 * "Resi pertama" activation checklist.
 *
 * Most new stores install the plugin, pick a courier and stop before their first resi. This
 * panel walks them from license to first resi inside wp-admin:
 *
 *   license → origin → courier/service → a rate shown at checkout → wallet → first resi
 *
 * Every status is local, no HTTP during page render:
 *  - plugin settings (license cache, origin, courier, services, shipper info);
 *  - the first AgenWebsite courier rate WooCommerce offered (woocommerce_package_rates);
 *  - the balance api-core already returns to the Generate Resi dashboard
 *    (aw_shipping_balance_fetched, fired by AWShipping_Wallet::ajax_get_balance());
 *  - the order meta Generate Resi writes (resi_info()).
 *
 * Shown to store admins (manage_woocommerce + aw_shipping_settings_cap()) on the settings
 * home (tab general) and the Generate Resi dashboard (tab fulfillment). A one-line notice on
 * WooCommerce screens links to it until the first resi exists. Both are dismissible per user;
 * the panel hides itself 7 days after the first resi.
 *
 * The plugin has no generic event/telemetry path (only the bundle offer's own
 * /bundle-offer/event), so a completed step only fires the local action
 * aw_shipping_activation_step_completed. Nothing is sent anywhere.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Activation')) :

    class AWShipping_Activation
    {
        const STATE_OPTION   = 'aw_shipping_activation';
        const NONCE          = 'aw_shipping_activation';
        const DISMISS_META   = 'aw_shipping_activation_dismissed';
        const NOTICE_META    = 'aw_shipping_activation_notice_dismissed';
        const RESI_CACHE     = 'aw_shipping_resi_count';
        const RESI_CACHE_TTL = 900;   // 15 min; flushed on every shipment event below
        const RESI_COUNT_CAP = 10;    // enough for the checklist (1) and the review prompt (10)
        const RESI_SCAN_LIMIT = 50;   // Generate Resi bookings read (oldest first) to find them
        const HIDE_AFTER     = 604800; // 7 days after the first resi

        /** Steps in display order. */
        const STEPS = array('license', 'origin', 'courier', 'rate', 'wallet', 'resi');

        private static $instance = null;

        /** Per-request memo of the synced state. */
        private $synced = null;

        /** Per-request memo of the computed steps. */
        private $steps = null;

        /** Per-request memo of resi_info(); cleared by flush_resi_cache(). */
        private static $resi_memo = null;

        public static function instance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct()
        {
            // Frontend too: the first rate shown at checkout.
            add_filter('woocommerce_package_rates', array($this, 'note_rates'), 999, 1);

            add_action('aw_shipping_balance_fetched', array($this, 'note_balance'));

            foreach (array('aw_shipping_shipment_order_created', 'aw_shipping_create_shipment_result',
                'aw_shipping_awb_callback_received', 'aw_shipping_shipment_cancelled') as $hook) {
                add_action($hook, array(__CLASS__, 'flush_resi_cache'));
            }

            if (is_admin()) {
                add_action('admin_enqueue_scripts', array($this, 'enqueue'), 20);
                add_action('admin_notices', array($this, 'render_notice'));
                add_action('wp_ajax_aw_shipping_activation_dismiss', array($this, 'ajax_dismiss'));
                add_filter('aw_shipping_pro_trial_promo', array($this, 'filter_trial_promo'));
            }
        }

        // ── state ────────────────────────────────────────────────────────────────────

        /**
         * @return array {first_rate_at, wallet: {checked_at, topped_up, bonus}, first_resi_at,
         *                zero_resi_seen, done: {step: time}}
         */
        public function state()
        {
            $state = get_option(self::STATE_OPTION, array());
            return is_array($state) ? $state : array();
        }

        private function save_state($state)
        {
            // Autoloaded on purpose: note_rates() reads it on every rate calculation.
            update_option(self::STATE_OPTION, $state);
            $this->synced = null;
            $this->steps  = null;
        }

        public static function can_see()
        {
            $settings_cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            return current_user_can('manage_woocommerce') && current_user_can($settings_cap);
        }

        /**
         * Record a completed step once and tell listeners. Local only (see the class doc).
         */
        private function mark_done($step, &$state)
        {
            if (!empty($state['done'][$step])) {
                return false;
            }
            if (!isset($state['done']) || !is_array($state['done'])) {
                $state['done'] = array();
            }
            $state['done'][$step] = time();

            /**
             * A "Resi pertama" step was completed for the first time.
             *
             * @param string $step One of AWShipping_Activation::STEPS.
             * @param int    $time Unix time it was noticed.
             */
            do_action('aw_shipping_activation_step_completed', $step, $state['done'][$step]);
            return true;
        }

        // ── signals ──────────────────────────────────────────────────────────────────

        /**
         * First AgenWebsite courier rate offered in a cart/checkout. Tarif Custom rates
         * (service_id custom_*) are the store's own prices, not a courier quote, so they do
         * not count. One autoloaded option read per calculation; written once.
         */
        public function note_rates($rates)
        {
            if (empty($rates) || !is_array($rates) || (is_admin() && !wp_doing_ajax())) {
                return $rates;
            }
            $state = $this->state();
            if (!empty($state['first_rate_at'])) {
                return $rates;
            }
            foreach ($rates as $rate) {
                if (!is_object($rate) || !method_exists($rate, 'get_method_id')) {
                    continue;
                }
                if (strpos((string) $rate->get_method_id(), 'agenwebsite_shipping') !== 0) {
                    continue;
                }
                $meta    = method_exists($rate, 'get_meta_data') ? (array) $rate->get_meta_data() : array();
                $service = isset($meta['service_id']) ? (string) $meta['service_id'] : '';
                if (strpos($service, 'custom_') === 0) {
                    continue;
                }
                $state['first_rate_at'] = time();
                $this->mark_done('rate', $state);
                $this->save_state($state);
                break;
            }
            return $rates;
        }

        /**
         * The /payment/balance `data` api-core just returned to an admin. Written only when
         * the answer changes, or hourly, since the order list reads the balance often.
         *
         * @param array $data
         */
        public function note_balance($data)
        {
            if (!is_array($data)) {
                return;
            }
            $topped_up = (float) ($data['total_topup'] ?? 0) > 0 || (float) ($data['available_balance'] ?? 0) > 0;
            // First top-up bonus offer (same parser as the Saldo Wallet banner), for the step text.
            $bonus = method_exists('AWShipping_Wallet', 'parse_first_topup_bonus')
                ? AWShipping_Wallet::parse_first_topup_bonus($data)
                : null;

            $state  = $this->state();
            $wallet = isset($state['wallet']) && is_array($state['wallet']) ? $state['wallet'] : array();
            $fresh  = array(
                'checked_at' => time(),
                'topped_up'  => $topped_up,
                'bonus'      => $bonus,
            );
            $same = isset($wallet['topped_up']) && (bool) $wallet['topped_up'] === $topped_up
                && ($wallet['bonus'] ?? null) == $bonus
                && (int) ($wallet['checked_at'] ?? 0) > time() - HOUR_IN_SECONDS;
            if ($same) {
                return;
            }
            $state['wallet'] = $fresh;
            if ($topped_up) {
                $this->mark_done('wallet', $state);
            }
            $this->save_state($state);
        }

        public static function flush_resi_cache()
        {
            delete_transient(self::RESI_CACHE);
            self::$resi_memo = null;
        }

        /**
         * Generate Resi shipments that got a real AWB: api-core accepted the booking
         * (`_aw_fulfillment_order_id`) and a resi exists (`_aw_fulfillment_tracking_number`),
         * not typed by hand (`_aw_fulfillment_manual_awb`). A cancelled shipment loses that
         * meta (aw_shipping_clear_shipment_meta()), so it drops out. Input Resi Manual and
         * the tracking meta box never set `_aw_fulfillment_order_id`.
         *
         * Counted up to RESI_COUNT_CAP, cached 15 minutes, admin only.
         *
         * @return array {count: int (0..RESI_COUNT_CAP), oldest: int unix time of the oldest order}
         */
        public static function resi_info()
        {
            if (self::$resi_memo !== null) {
                return self::$resi_memo;
            }
            $cached = get_transient(self::RESI_CACHE);
            if (is_array($cached) && isset($cached['count'])) {
                self::$resi_memo = array('count' => (int) $cached['count'], 'oldest' => (int) ($cached['oldest'] ?? 0));
                return self::$resi_memo;
            }

            $info = array('count' => 0, 'oldest' => 0);
            if (function_exists('wc_get_orders')) {
                // meta_key/meta_compare, like the tracking cron: both the HPOS and the posts
                // store honour it (meta_query is not guaranteed on the posts store). Every
                // condition is checked again per order, so a looser match never counts.
                $ids = wc_get_orders(array(
                    'limit'        => self::RESI_SCAN_LIMIT,
                    'orderby'      => 'date',
                    'order'        => 'ASC',
                    'return'       => 'ids',
                    'meta_key'     => '_aw_fulfillment_order_id',
                    'meta_value'   => '',
                    'meta_compare' => '!=',
                ));
                foreach ((array) $ids as $id) {
                    $order = wc_get_order($id);
                    if (!$order
                        || (string) $order->get_meta('_aw_fulfillment_order_id', true) === ''
                        || (string) $order->get_meta('_aw_fulfillment_tracking_number', true) === ''
                        || $order->get_meta('_aw_fulfillment_manual_awb', true) === 'yes') {
                        continue;
                    }
                    if ($info['count'] === 0) {
                        $created = $order->get_date_created();
                        $info['oldest'] = $created ? (int) $created->getTimestamp() : 0;
                    }
                    $info['count']++;
                    if ($info['count'] >= self::RESI_COUNT_CAP) {
                        break;
                    }
                }
            }
            set_transient(self::RESI_CACHE, $info, self::RESI_CACHE_TTL);
            self::$resi_memo = $info;
            return $info;
        }

        /**
         * Successful resi so far, capped at RESI_COUNT_CAP (10). Used by the review prompt.
         */
        public static function successful_resi_count()
        {
            $info = self::resi_info();
            return (int) $info['count'];
        }

        /**
         * Fold the resi count into the stored state. The first resi time is "now" when the
         * store was seen without any resi before; a store that already had resi when this
         * shipped gets its oldest resi order's date, so the 7-day window has usually passed.
         */
        private function sync()
        {
            if ($this->synced !== null) {
                return $this->synced;
            }
            $state  = $this->state();
            $before = $state;
            $resi   = self::resi_info();
            if ($resi['count'] > 0) {
                if (empty($state['first_resi_at'])) {
                    $state['first_resi_at'] = !empty($state['zero_resi_seen'])
                        ? time()
                        : ($resi['oldest'] > 0 ? $resi['oldest'] : time());
                }
            } elseif (empty($state['zero_resi_seen'])) {
                $state['zero_resi_seen'] = time();
            }
            if ($state !== $before) {
                $this->save_state($state);
            }
            $this->synced = $state;
            return $state;
        }

        // ── steps ────────────────────────────────────────────────────────────────────

        private static function settings_url($tab)
        {
            return admin_url('admin.php?page=agenwebsite_shipping&tab=' . rawurlencode($tab));
        }

        private static function orders_url()
        {
            if (class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
                && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                return admin_url('admin.php?page=wc-orders');
            }
            return admin_url('edit.php?post_type=shop_order');
        }

        /**
         * Courier names without HTTP: the cached api-core list, else the bundled JSON.
         */
        private static function courier_titles()
        {
            $list = get_transient('aw_shipping_couriers_domestic');
            if (!is_array($list)) {
                $file = aw_shipping_plugin_path() . '/data/couriers.json';
                $list = is_readable($file) ? json_decode((string) file_get_contents($file), true) : array();
            }
            $titles = array();
            foreach ((array) $list as $row) {
                if (is_array($row) && !empty($row['id']) && !empty($row['title'])) {
                    $titles[strtolower((string) $row['id'])] = (string) $row['title'];
                }
            }
            return $titles;
        }

        /**
         * Everpro (and any other integrator) bills the resi itself: no AgenWebsite balance.
         */
        public static function wallet_not_needed()
        {
            return function_exists('aw_everpro_integration_options')
                || apply_filters('aw_shipping_integrator', 'agenwebsite') !== 'agenwebsite';
        }

        private static function format_date($timestamp)
        {
            if (class_exists('AWShipping_Pro_Trial')) {
                return AWShipping_Pro_Trial::format_date($timestamp);
            }
            return date_i18n('j M Y', (int) $timestamp);
        }

        /**
         * @return array[] Each: {key, title, status: done|todo|unknown|skip, detail,
         *                 extra: [{text, url?, label?}], link: {url, label, external}|null}
         */
        public function get_steps()
        {
            if ($this->steps !== null) {
                return $this->steps;
            }
            $state   = $this->sync();
            $options = function_exists('aw_shipping_options') ? aw_shipping_options() : array();
            $options = is_array($options) ? $options : array();
            $resi    = self::resi_info();

            $steps = array(
                'license' => $this->step_license(),
                'origin'  => $this->step_origin($options),
                'courier' => $this->step_courier($options),
                'rate'    => $this->step_rate($state),
                'wallet'  => $this->step_wallet($state, $resi),
                'resi'    => $this->step_resi($options, $resi),
            );

            /**
             * Change the "Resi pertama" steps (e.g. add an `extra` hint). Keys and order of
             * AWShipping_Activation::STEPS must stay.
             *
             * @param array $steps
             * @param array $state Stored checklist state.
             */
            $steps = apply_filters('aw_shipping_activation_steps', $steps, $state);

            $changed = false;
            foreach ($steps as $key => $step) {
                if (($step['status'] ?? '') === 'done' && $this->mark_done($key, $state)) {
                    $changed = true;
                }
            }
            if ($changed) {
                $this->save_state($state);
            }

            $this->steps = $steps;
            return $steps;
        }

        private static function step($key, $title, $status, $detail, $link = null, $extra = array())
        {
            return array(
                'key'    => $key,
                'title'  => $title,
                'status' => $status,
                'detail' => $detail,
                'extra'  => $extra,
                'link'   => $link,
            );
        }

        private function step_license()
        {
            $key   = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            $cache = get_option('aw_shipping_license', '');
            $type  = is_array($cache) && isset($cache['type']) ? (string) $cache['type'] : '';
            $title = 'Lisensi aktif';

            if ($key === '' || $type === '') {
                return self::step('license', $title, 'todo', 'Aktifkan lisensi dulu ya, kak. Lisensi Free juga bisa.',
                    array('url' => admin_url('index.php?page=aw-setup'), 'label' => 'Aktifkan', 'external' => false));
            }
            if (class_exists('AWShipping_License_Fallback') && AWShipping_License_Fallback::installed_key_is_dead()) {
                return self::step('license', $title, 'todo', 'Lisensi kakak sudah tidak aktif. Pasang lagi kode lisensi Free, atau perpanjang PRO.',
                    array('url' => self::settings_url('license'), 'label' => 'Cek lisensi', 'external' => false));
            }

            $trial = class_exists('AWShipping_Pro_Trial') && AWShipping_Pro_Trial::instance()->is_trial_active();
            if ($trial || $type === 'trial') {
                $label = 'Trial PRO';
            } elseif ($type === 'free') {
                $label = 'Free';
            } elseif ($type === 'lite') {
                $label = 'Lite';
            } else {
                $label = 'PRO';
            }
            return self::step('license', $title, 'done', sprintf('Lisensi %s aktif', $label));
        }

        private function step_origin($options)
        {
            $origin = trim((string) ($options['origin'] ?? ''));
            $zip    = trim((string) ($options['zipcode'] ?? ''));
            $title  = 'Alamat asal pengiriman';
            if ($origin !== '' && preg_match('/^\d{5}$/', $zip)) {
                return self::step('origin', $title, 'done', sprintf('%s, %s', ucwords($origin), $zip));
            }
            return self::step('origin', $title, 'todo', 'Isi kota dan kode pos asal pengiriman, biar ongkir dihitung dari lokasi kakak.',
                array('url' => self::settings_url('general'), 'label' => 'Isi alamat', 'external' => false));
        }

        private function step_courier($options)
        {
            $title = 'Kurir & layanan aktif';
            $link  = array('url' => self::settings_url('general'), 'label' => 'Pilih kurir', 'external' => false);

            if (($options['enable'] ?? 'yes') !== 'yes') {
                return self::step('courier', $title, 'todo', 'Kurir domestik masih nonaktif. Centang Aktifkan di Pengaturan Dasar.', $link);
            }
            $couriers = array();
            foreach ((array) ($options['courier'] ?? array()) as $code) {
                if (is_string($code) && trim($code) !== '') {
                    $couriers[] = strtolower(trim($code));
                }
            }
            $couriers = array_values(array_unique($couriers));
            if (empty($couriers)) {
                return self::step('courier', $title, 'todo', 'Pilih minimal 1 kurir dulu, kak.', $link);
            }

            // Same rule as aw_shipping_get_costs(): an enabled row of a selected courier.
            $instant_only = function_exists('aw_shipping_instant_only_service_ids') ? aw_shipping_instant_only_service_ids() : array();
            $enabled      = 0;
            foreach ((array) ($options['services'] ?? array()) as $service) {
                if (!is_array($service) || empty($service['enable'])) {
                    continue;
                }
                $id = strtolower(trim((string) ($service['courier_id'] ?? '')));
                if (in_array($id, $instant_only, true) || !in_array((string) ($service['courier'] ?? ''), $couriers, true)) {
                    continue;
                }
                $enabled++;
            }
            if ($enabled === 0) {
                return self::step('courier', $title, 'todo', 'Kurir sudah dipilih, tinggal aktifkan minimal 1 layanan di tabel Layanan Kurir.', $link);
            }

            $titles = self::courier_titles();
            $names  = array();
            foreach ($couriers as $code) {
                $names[] = $titles[$code] ?? strtoupper($code);
            }
            return self::step('courier', $title, 'done', sprintf('%d layanan aktif dari %s', $enabled, implode(', ', $names)));
        }

        private function step_rate($state)
        {
            $title = 'Ongkir tampil di checkout';
            if (!empty($state['first_rate_at'])) {
                return self::step('rate', $title, 'done', sprintf('Pertama tampil %s', self::format_date($state['first_rate_at'])));
            }
            $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
            return self::step('rate', $title, 'todo', 'Coba masukkan produk ke keranjang lalu buka checkout di toko kakak. Begitu ongkir muncul, langkah ini centang sendiri.',
                array('url' => $shop, 'label' => 'Buka toko', 'external' => true));
        }

        private function step_wallet($state, $resi)
        {
            $title  = 'Saldo terisi';
            $wallet = isset($state['wallet']) && is_array($state['wallet']) ? $state['wallet'] : array();
            $link   = array('url' => self::settings_url('fulfillment'), 'label' => 'Isi saldo', 'external' => false);

            if (self::wallet_not_needed()) {
                return self::step('wallet', $title, 'skip', 'Tidak perlu: ongkir resi ditagih lewat Everpro.');
            }
            if (!empty($wallet['topped_up'])) {
                return self::step('wallet', $title, 'done', 'Saldo sudah pernah diisi.');
            }
            if ($resi['count'] > 0) {
                return self::step('wallet', $title, 'skip', 'Tidak wajib: resi bisa dibayar langsung pakai QRIS.');
            }
            if (empty($wallet['checked_at'])) {
                return self::step('wallet', $title, 'unknown', 'Belum dicek. Buka Generate Resi, saldo kakak langsung kebaca.',
                    array('url' => self::settings_url('fulfillment'), 'label' => 'Cek saldo', 'external' => false));
            }
            $extra = array();
            if (!empty($wallet['bonus']['text']) && is_string($wallet['bonus']['text'])) {
                // The offer as of the last balance check on the Generate Resi dashboard.
                $extra[] = array('text' => $wallet['bonus']['text']);
            }
            return self::step('wallet', $title, 'todo', 'Isi saldo buat bayar ongkir resi. Bisa juga bayar per resi pakai QRIS.', $link, $extra);
        }

        private function step_resi($options, $resi)
        {
            $title = 'Resi pertama';
            if ($resi['count'] > 0) {
                return self::step('resi', $title, 'done', 'Resi pertama sudah dibuat. Mantap, kak!');
            }
            $extra   = array();
            $shipper = isset($options['awb']['shipper']) && is_array($options['awb']['shipper']) ? $options['awb']['shipper'] : array();
            foreach (array('name', 'phone', 'address', 'province', 'city', 'postcode') as $field) {
                if (empty($shipper[$field])) {
                    $extra[] = array(
                        'text'  => 'Lengkapi Informasi Pengirim dulu ya.',
                        'url'   => self::settings_url('fulfillment_shipper'),
                        'label' => 'Isi data pengirim',
                    );
                    break;
                }
            }
            return self::step('resi', $title, 'todo', 'Buka Pesanan, lalu klik Generate Resi di pesanan yang mau dikirim.',
                array('url' => self::orders_url(), 'label' => 'Buka pesanan', 'external' => false), $extra);
        }

        /**
         * @return array {done: int (done or skipped), total: int, open: int}
         */
        private static function progress($steps)
        {
            $done = 0;
            foreach ($steps as $step) {
                if (in_array($step['status'], array('done', 'skip'), true)) {
                    $done++;
                }
            }
            return array('done' => $done, 'total' => count($steps), 'open' => count($steps) - $done);
        }

        public function first_resi_done()
        {
            $steps = $this->get_steps();
            return isset($steps['resi']) && $steps['resi']['status'] === 'done';
        }

        // ── visibility ───────────────────────────────────────────────────────────────

        private static function current_tab()
        {
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            if ($page !== 'agenwebsite_shipping') {
                return '';
            }
            $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
            return $tab === '' ? 'general' : $tab;
        }

        private static function is_panel_tab()
        {
            return in_array(self::current_tab(), array('general', 'fulfillment'), true);
        }

        private static function user_flag($meta)
        {
            $user_id = get_current_user_id();
            return $user_id && get_user_meta($user_id, $meta, true);
        }

        /**
         * Panel visible for this user: a licensed store (the settings page sends the others to
         * the wizard), not dismissed, and not past 7 days after the first resi.
         */
        public function panel_visible()
        {
            if (!self::can_see() || self::user_flag(self::DISMISS_META)) {
                return false;
            }
            if (!function_exists('aw_shipping_license') || (string) aw_shipping_license() === '') {
                return false;
            }
            $state = $this->sync();
            if (!empty($state['first_resi_at']) && time() > (int) $state['first_resi_at'] + self::HIDE_AFTER) {
                return false;
            }
            return true;
        }

        /**
         * The panel offers the one-click trial (and the settings banner then yields to it).
         */
        private function trial_cta_allowed()
        {
            if (!function_exists('aw_shipping_pro_trial_eligible') || !aw_shipping_pro_trial_eligible()) {
                return false;
            }
            // One promo at a time: a live bundle offer already sells PRO on this page.
            if (is_array(get_transient('aw_shipping_bundle_offer'))) {
                return false;
            }
            /**
             * Whether the checklist panel may show the PRO-trial button.
             *
             * @param bool $allowed
             */
            return (bool) apply_filters('aw_shipping_activation_trial_cta', true);
        }

        /**
         * The settings banner yields only where the panel really prints the trial button:
         * not once the first resi exists (the complete panel has no button).
         */
        public function filter_trial_promo($show)
        {
            if (!$show || !self::is_panel_tab()) {
                return $show;
            }
            return ($this->panel_visible() && !$this->first_resi_done() && $this->trial_cta_allowed()) ? false : $show;
        }

        // ── rendering ────────────────────────────────────────────────────────────────

        public function enqueue()
        {
            if (!self::is_panel_tab() || !$this->panel_visible()) {
                return;
            }
            wp_enqueue_style('aw-activation', aw_shipping_plugin_url() . '/assets/css/activation.css', array(), aw_shipping_asset_version('assets/css/activation.css'));
            wp_enqueue_script('aw-activation', aw_shipping_plugin_url() . '/assets/js/activation.js', array(), aw_shipping_asset_version('assets/js/activation.js'), true);
            wp_localize_script('aw-activation', 'awActivation', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce(self::NONCE),
            ));
        }

        /**
         * Called from AWShipping_Settings::submenu_page_callback() on the settings home and
         * the Generate Resi dashboard, after the trial banner. Does no HTTP.
         */
        public function render_panel()
        {
            if (!self::is_panel_tab() || !$this->panel_visible()) {
                return;
            }
            $steps    = $this->get_steps();
            $progress = self::progress($steps);
            $state    = $this->sync();
            $complete = $steps['resi']['status'] === 'done';
            $percent  = $progress['total'] > 0 ? (int) round($progress['done'] * 100 / $progress['total']) : 0;
            ?>
            <div class="aw-activation<?php echo $complete ? ' is-complete' : ''; ?>" id="aw-activation">
                <div class="aw-activation-head">
                    <div class="aw-activation-title">
                        <?php if ($complete) : ?>
                            <strong><?php echo esc_html('Resi pertama sudah jalan. Mantap, kak!'); ?></strong>
                            <span>
                                <?php
                                $hide_at = !empty($state['first_resi_at']) ? (int) $state['first_resi_at'] + self::HIDE_AFTER : time() + self::HIDE_AFTER;
                                echo esc_html(sprintf('Panel ini hilang sendiri setelah %s.', self::format_date($hide_at)));
                                ?>
                            </span>
                        <?php else : ?>
                            <strong><?php echo esc_html('Yuk kirim resi pertama, kak'); ?></strong>
                            <span><?php echo esc_html(sprintf('%d dari %d langkah beres', $progress['done'], $progress['total'])); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="aw-activation-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $progress['total']; ?>" aria-valuenow="<?php echo (int) $progress['done']; ?>">
                        <span style="width: <?php echo (int) $percent; ?>%"></span>
                    </div>
                    <button type="button" class="aw-activation-dismiss"><?php echo esc_html('Sembunyikan'); ?></button>
                </div>

                <ol class="aw-activation-steps">
                    <?php foreach ($steps as $step) : ?>
                        <li class="aw-activation-step is-<?php echo esc_attr($step['status']); ?>" data-step="<?php echo esc_attr($step['key']); ?>">
                            <span class="aw-activation-icon" aria-hidden="true"></span>
                            <div class="aw-activation-body">
                                <span class="aw-activation-step-title"><?php echo esc_html($step['title']); ?></span>
                                <span class="aw-activation-step-detail"><?php echo esc_html($step['detail']); ?></span>
                                <?php foreach ((array) $step['extra'] as $extra) : ?>
                                    <?php if (!is_array($extra) || empty($extra['text'])) {
                                        continue;
                                    } ?>
                                    <span class="aw-activation-step-extra">
                                        <?php echo esc_html($extra['text']); ?>
                                        <?php if (!empty($extra['url']) && !empty($extra['label'])) : ?>
                                            <a href="<?php echo esc_url($extra['url']); ?>"><?php echo esc_html($extra['label']); ?></a>
                                        <?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!empty($step['link']) && in_array($step['status'], array('todo', 'unknown'), true)) : ?>
                                <a class="aw-activation-link" href="<?php echo esc_url($step['link']['url']); ?>"<?php echo !empty($step['link']['external']) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                                    <?php echo esc_html($step['link']['label']); ?>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <?php if (!$complete && $this->trial_cta_allowed()) : ?>
                    <div class="aw-activation-trial aw-pro-trial-cta">
                        <span><?php echo esc_html('Mau semua kurir dan Generate Resi tanpa biaya admin? Coba PRO 14 hari gratis, kak.'); ?></span>
                        <?php aw_shipping_pro_trial_cta('activation-checklist'); ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        }

        /**
         * One line on WooCommerce screens until the first resi exists. Not on this plugin's
         * own pages (the panel is there) and not in the setup wizard.
         */
        public function render_notice()
        {
            if (!self::can_see() || !function_exists('aw_shipping_license') || (string) aw_shipping_license() === '') {
                return;
            }
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            if ($page === 'agenwebsite_shipping' || $page === 'aw-setup') {
                return;
            }
            if (!function_exists('get_current_screen') || !function_exists('wc_get_screen_ids')) {
                return;
            }
            $screen = get_current_screen();
            if (!$screen || !in_array($screen->id, wc_get_screen_ids(), true)) {
                return;
            }
            if (self::user_flag(self::NOTICE_META) || !$this->panel_visible() || $this->first_resi_done()) {
                return;
            }

            $progress = self::progress($this->get_steps());
            $nonce    = wp_create_nonce(self::NONCE);
            ?>
            <div class="notice notice-info is-dismissible aw-activation-notice">
                <p>
                    <strong>AgenWebsite Shipping:</strong>
                    <?php echo esc_html(sprintf('Tinggal %d langkah lagi buat kirim resi pertama, kak.', $progress['open'])); ?>
                    <a href="<?php echo esc_url(self::settings_url('general') . '#aw-activation'); ?>"><strong><?php echo esc_html('Lihat langkahnya'); ?></strong></a>
                </p>
            </div>
            <script>
                (function () {
                    document.addEventListener('click', function (event) {
                        var button = event.target.closest ? event.target.closest('.aw-activation-notice .notice-dismiss') : null;
                        if (!button) {
                            return;
                        }
                        var body = new FormData();
                        body.append('action', 'aw_shipping_activation_dismiss');
                        body.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                        body.append('target', 'notice');
                        fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: body });
                    });
                })();
            </script>
            <?php
        }

        // ── AJAX ─────────────────────────────────────────────────────────────────────

        /**
         * target=panel hides the panel (and with it the notice) for this user;
         * target=notice hides only the WooCommerce-screen notice.
         */
        public function ajax_dismiss()
        {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!self::can_see()) {
                wp_send_json_error(array('message' => 'forbidden'), 403);
            }
            $target = isset($_POST['target']) ? sanitize_key(wp_unslash($_POST['target'])) : '';
            $meta   = $target === 'panel' ? self::DISMISS_META : ($target === 'notice' ? self::NOTICE_META : '');
            if ($meta === '') {
                wp_send_json_error(array('message' => 'invalid target'), 400);
            }
            update_user_meta(get_current_user_id(), $meta, time());
            wp_send_json_success(array('target' => $target));
        }
    }

endif;
