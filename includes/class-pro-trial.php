<?php

/**
 * One-click 14-day PRO trial, started from inside the plugin.
 *
 * Replaces the old in-plugin Shipping-trial path (link to agenwebsite.com, log in, Rp0
 * checkout, copy the new key, paste it back). Now:
 *
 *   button → confirm modal → AJAX (nonce + capability) → POST /v2/trial/start on api-core,
 *   authenticated with the store's installed Free key like every other call
 *   → 200: the Free key is saved as fallback (AWShipping_License_Fallback), the trial key is
 *     installed and activated, the page reloads with PRO unlocked
 *   → 409: api-core's Bahasa message is shown and the button is hidden for good
 *   → anything else: a retry message, and the installed key is never touched.
 *
 * The trial end is handled by AWShipping_License_Fallback (back to Free, settings kept).
 *
 * The trial is sold as AgenWebsite Shipping PRO only (Fairuz, Dec 2026): the copy names no
 * other plugin and the success banner shows no download links for Payments, Storekit or
 * Multi Currency, even when api-core still returns them.
 *
 * Rendering follows class-bundle-offer.php: only on this plugin's own pages (settings and the
 * setup wizard), never as a site-wide admin notice, and no HTTP during page render.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Pro_Trial')) :

    class AWShipping_Pro_Trial
    {
        const STATE_OPTION = 'aw_shipping_pro_trial';
        const NONCE        = 'aw_pro_trial';
        const LOCK         = 'aw_pro_trial_starting';
        const FLASH        = 'aw_pro_trial_flash_';
        const TRIAL_DAYS   = 14;
        const SHIPPING_URL = 'https://www.agenwebsite.com/products/agenwebsite-shipping/';
        const API_TIMEOUT  = 40;    // api-core: up to ~15 s on agenwebsite.com plus one retry

        /** 409 reasons from api-core. Each one is permanent for this store, so the button goes. */
        const BLOCKING_REASONS = array('already_trialed', 'has_pro', 'ineligible_domain', 'license_mismatch');

        private static $instance = null;

        public static function instance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct()
        {
            add_action('admin_enqueue_scripts', array($this, 'enqueue'), 20);
            add_action('wp_ajax_aw_pro_trial_start', array($this, 'ajax_start'));
            add_action('aw_shipping_license_reverted', array($this, 'on_reverted'), 10, 2);
            add_action('aw_shipping_temporary_key_converted', array($this, 'on_converted'));
        }

        // ── state ────────────────────────────────────────────────────────────────────

        public function state()
        {
            $state = get_option(self::STATE_OPTION, array());
            return is_array($state) ? $state : array();
        }

        private function save_state($state)
        {
            update_option(self::STATE_OPTION, $state, false);
        }

        public static function can_use()
        {
            $settings_cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            return current_user_can('manage_woocommerce') && current_user_can($settings_cap);
        }

        /**
         * A trial key is installed and has not converted or ended.
         */
        public function is_trial_active()
        {
            $state = $this->state();
            if (empty($state['trial_end']) || !empty($state['ended_at']) || !empty($state['converted_at'])) {
                return false;
            }
            if (!class_exists('AWShipping_License_Fallback')) {
                return false;
            }
            $fallback = AWShipping_License_Fallback::get_fallback();
            return $fallback && !empty($fallback['trial']);
        }

        public function trial_end()
        {
            $state = $this->state();
            return !empty($state['trial_end']) ? (int) $state['trial_end'] : 0;
        }

        public function days_left()
        {
            $end = $this->trial_end();
            if ($end <= time()) {
                return 0;
            }
            return (int) ceil(($end - time()) / DAY_IN_SECONDS);
        }

        /**
         * The button shows only for a store on an activated Free key that has not been refused.
         * api-core has the final say; this only avoids offering what it will refuse.
         */
        public function is_eligible()
        {
            if (!function_exists('aw_shipping_license') || (string) aw_shipping_license() === '') {
                return false;
            }
            $cache = get_option('aw_shipping_license', '');
            if (!is_array($cache) || ($cache['type'] ?? '') !== 'free') {
                return false;
            }
            $state = $this->state();
            if (!empty($state['blocked']['reason']) || !empty($state['started_at'])) {
                return false;
            }
            return true;
        }

        public function on_reverted($reason, $was_trial)
        {
            $state = $this->state();
            if (empty($state['started_at']) || !empty($state['ended_at'])) {
                return;
            }
            $state['ended_at'] = time();
            $state['blocked']  = array(
                'reason'  => 'already_trialed',
                'message' => 'Trial PRO sudah pernah dipakai untuk domain atau akun ini.',
                'at'      => time(),
            );
            $this->save_state($state);
        }

        public function on_converted()
        {
            $state = $this->state();
            if (empty($state['started_at']) || !empty($state['converted_at'])) {
                return;
            }
            $state['converted_at'] = time();
            $this->save_state($state);
        }

        // ── formatting ───────────────────────────────────────────────────────────────

        public static function format_date($timestamp)
        {
            $months = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                'Agustus', 'September', 'Oktober', 'November', 'Desember');
            $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('Asia/Jakarta');
            $date = new DateTime('@' . (int) $timestamp);
            $date->setTimezone($tz);
            return $date->format('j') . ' ' . $months[(int) $date->format('n')] . ' ' . $date->format('Y');
        }

        public static function upgrade_url($content)
        {
            return add_query_arg(array(
                'utm_source'   => 'wp-admin',
                'utm_medium'   => 'plugin',
                'utm_campaign' => 'pro-trial',
                'utm_content'  => sanitize_key($content),
            ), self::SHIPPING_URL);
        }

        /**
         * AgenWebsite Shipping landing page, for "Lihat fitur lengkap" inside the trial popup.
         * pro-trial.js rewrites utm_content per button, e.g. trial-popup-settings-banner.
         */
        public static function features_url($content)
        {
            return add_query_arg(array(
                'utm_source'   => 'wp-admin',
                'utm_medium'   => 'plugin',
                'utm_campaign' => 'pro-trial',
                'utm_content'  => sanitize_key($content) . '-features',
            ), self::SHIPPING_URL);
        }

        private static function store_host()
        {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            return is_string($host) ? $host : '';
        }

        // ── rendering ────────────────────────────────────────────────────────────────

        /**
         * Trial button for a locked-tab upsell card. Prints nothing when the store cannot
         * start a trial (already on PRO, refused, or no Free key).
         */
        public function render_cta($context, $variant = 'card')
        {
            if (!self::can_use() || !$this->is_eligible()) {
                return;
            }
            $class = $variant === 'wizard'
                ? 'aw-button aw-button-trial aw-pro-trial-open aw-pro-trial-cta'
                : 'aw-pro-trial-btn aw-pro-trial-open aw-pro-trial-cta';
            ?>
            <button type="button" class="<?php echo esc_attr($class); ?>" data-aw-trial-context="<?php echo esc_attr(sanitize_key($context)); ?>">
                <?php echo esc_html('Coba PRO 14 Hari Gratis'); ?>
            </button>
            <p class="aw-upgrade-note aw-pro-trial-cta"><?php echo esc_html('Tanpa kartu, tanpa tagihan otomatis'); ?></p>
            <?php
        }

        /**
         * Called from AWShipping_Settings::submenu_page_callback(), next to the bundle offer.
         * Does no HTTP.
         */
        public function render_banner()
        {
            if (!self::can_use()) {
                return;
            }

            $user_id = get_current_user_id();
            if ($user_id && get_transient(self::FLASH . $user_id)) {
                delete_transient(self::FLASH . $user_id);
                $this->render_success();
                return;
            }

            if ($this->is_trial_active()) {
                $this->render_countdown();
                return;
            }

            if ($this->is_eligible()) {
                // One promo at a time: a live bundle offer already sells PRO on this page.
                if (is_array(get_transient('aw_shipping_bundle_offer'))) {
                    return;
                }
                /**
                 * Whether the settings-page trial promo shows. False when another block on
                 * this page already offers the trial (the "Resi pertama" checklist) or a
                 * more relevant offer is up. The countdown and success banners ignore it.
                 *
                 * @param bool $show
                 */
                if (!apply_filters('aw_shipping_pro_trial_promo', true)) {
                    return;
                }
                $this->render_promo();
            }
        }

        private function render_promo()
        {
            ?>
            <div class="aw-pro-trial-banner aw-pro-trial-cta">
                <div class="aw-pro-trial-banner-text">
                    <strong><?php echo esc_html('Coba AgenWebsite Shipping PRO gratis 14 hari.'); ?></strong>
                    <span><?php echo esc_html('14 kurir sekaligus, generate resi tanpa biaya admin, subsidi ongkir otomatis. Tanpa kartu, tanpa tagihan otomatis.'); ?></span>
                </div>
                <button type="button" class="aw-pro-trial-btn aw-pro-trial-open" data-aw-trial-context="settings-banner">
                    <?php echo esc_html('Coba PRO 14 Hari Gratis'); ?>
                </button>
            </div>
            <?php
        }

        private function render_countdown()
        {
            $days = $this->days_left();
            $end  = $this->trial_end();
            ?>
            <div class="aw-pro-trial-banner aw-pro-trial-countdown">
                <div class="aw-pro-trial-banner-text">
                    <strong>
                        <?php
                        echo esc_html($days > 0
                            ? sprintf('Trial PRO: %d hari lagi', $days)
                            : 'Trial PRO berakhir hari ini');
                        ?>
                    </strong>
                    <span>
                        <?php echo esc_html(sprintf('Aktif sampai %s. Setelah itu toko kembali ke Free, pengaturan tetap tersimpan.', self::format_date($end))); ?>
                    </span>
                </div>
                <a class="aw-pro-trial-btn" href="<?php echo esc_url(self::upgrade_url('trial-countdown')); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html('Upgrade PRO Tahunan'); ?>
                </a>
            </div>
            <?php
        }

        private function render_success()
        {
            // The trial is Shipping PRO only, so no "install the other PRO plugins" links here
            // even if api-core still sends `downloads`.
            ?>
            <div class="aw-pro-trial-banner aw-pro-trial-success">
                <div class="aw-pro-trial-banner-text">
                    <strong><?php echo esc_html(sprintf('Shipping PRO aktif sampai %s', self::format_date($this->trial_end()))); ?></strong>
                    <span><?php echo esc_html('Semua fitur Shipping PRO sudah terbuka: multi-kurir, Generate Resi tanpa biaya admin, asuransi, COD, dan lainnya.'); ?></span>
                </div>
            </div>
            <?php
        }

        public function enqueue()
        {
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            if ($page !== 'agenwebsite_shipping' && $page !== 'aw-setup') {
                return;
            }
            if (!self::can_use() || !$this->is_eligible()) {
                // The countdown/success banners are static; only the button needs the script.
                if (self::can_use() && $page === 'agenwebsite_shipping') {
                    wp_enqueue_style('aw-pro-trial', aw_shipping_plugin_url() . '/assets/css/pro-trial.css', array(), aw_shipping_asset_version('assets/css/pro-trial.css'));
                }
                return;
            }

            wp_enqueue_style('aw-pro-trial', aw_shipping_plugin_url() . '/assets/css/pro-trial.css', array(), aw_shipping_asset_version('assets/css/pro-trial.css'));
            wp_enqueue_script('aw-pro-trial', aw_shipping_plugin_url() . '/assets/js/pro-trial.js', array(), aw_shipping_asset_version('assets/js/pro-trial.js'), true);

            $host = self::store_host();
            $end  = time() + self::TRIAL_DAYS * DAY_IN_SECONDS;
            wp_localize_script('aw-pro-trial', 'awProTrial', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce(self::NONCE),
                'features_url' => self::features_url('trial-popup'),
                'i18n'     => array(
                    'title'    => 'Coba Shipping PRO Gratis 14 Hari',
                    'includes' => 'Buka semua fitur AgenWebsite Shipping PRO untuk toko Anda:',
                    // Each claim is taken from the AgenWebsite Shipping landing page (Dec 2026).
                    'highlights' => array(
                        '14 kurir populer aktif sekaligus di checkout, termasuk instant GoSend & Lalamove',
                        'Generate resi tanpa biaya admin (versi Free kena 10% per resi)',
                        'Subsidi ongkir otomatis per wilayah atau produk, pas untuk promo',
                        'Tarif custom, Kurir Toko, dan kirim internasional POS & JNE',
                        'Support prioritas lewat WhatsApp',
                    ),
                    'features' => 'Lihat fitur lengkap',
                    'body'     => sprintf(
                        'Aktif untuk %s sampai %s. Setelah itu toko kembali ke Free otomatis dan semua pengaturan tetap tersimpan. Tanpa kartu kredit, tanpa tagihan otomatis.',
                        $host,
                        self::format_date($end)
                    ),
                    'confirm'  => 'Mulai Trial Gratis',
                    'cancel'   => 'Nanti saja',
                    'close'    => 'Tutup',
                    'working'  => 'Mengaktifkan Shipping PRO...',
                    'working_hint' => 'Biasanya hanya beberapa detik. Jangan tutup halaman ini.',
                    'success'  => 'Shipping PRO aktif! Memuat ulang halaman...',
                    'error_title' => 'Trial belum bisa diaktifkan',
                    'retry'    => 'Coba Lagi',
                    'error'    => 'Trial Shipping PRO belum bisa diaktifkan. Silakan coba lagi beberapa saat lagi.',
                ),
            ));
        }

        // ── AJAX ─────────────────────────────────────────────────────────────────────

        public function ajax_start()
        {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!self::can_use()) {
                wp_send_json_error(array('message' => 'Anda tidak memiliki izin untuk mengaktifkan trial.'), 403);
            }
            if (!class_exists('AWShipping_License_Fallback') || !class_exists('AWShipping_Api')) {
                wp_send_json_error(array('message' => 'Trial PRO belum bisa diaktifkan. Silakan coba lagi beberapa saat lagi.'));
            }

            $state = $this->state();
            if (!empty($state['blocked']['reason'])) {
                wp_send_json_error(array('message' => (string) $state['blocked']['message'], 'hide' => true));
            }
            if (!$this->is_eligible()) {
                wp_send_json_error(array('message' => 'Trial PRO hanya bisa diaktifkan dari lisensi Free yang aktif.', 'hide' => true));
            }
            if (get_transient(self::LOCK)) {
                wp_send_json_error(array('message' => 'Trial PRO sedang diproses. Tunggu sebentar lalu muat ulang halaman.'));
            }
            set_transient(self::LOCK, 1, MINUTE_IN_SECONDS);

            $outcome = $this->start();
            delete_transient(self::LOCK);

            if ($outcome['ok']) {
                $context  = isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '';
                $redirect = $context === 'wizard'
                    ? admin_url('admin.php?page=agenwebsite_shipping&tab=general')
                    : '';
                wp_send_json_success(array('redirect' => $redirect));
            }
            wp_send_json_error(array('message' => $outcome['message'], 'hide' => !empty($outcome['hide'])));
        }

        /**
         * @return array {ok: bool, message?: string, hide?: bool}
         */
        public function start()
        {
            $generic = 'Trial PRO belum bisa diaktifkan. Silakan coba lagi beberapa saat lagi.';

            $response = $this->post('trial_start', array(
                'product'        => 'pro',
                'domain'         => home_url(),
                'plugin'         => 'agenwebsite-shipping',
                'plugin_version' => defined('AW_SHIPPING_VERSION') ? AW_SHIPPING_VERSION : '',
            ));
            if (!is_array($response)) {
                return array('ok' => false, 'message' => $generic);
            }

            $code   = isset($response['code']) ? (int) $response['code'] : 0;
            $reason = isset($response['reason']) ? sanitize_key($response['reason']) : '';

            if ($response['status'] !== 'success') {
                $message = sanitize_text_field((string) ($response['message'] ?? ''));
                if ($code === 409 && in_array($reason, self::BLOCKING_REASONS, true)) {
                    $state = $this->state();
                    $state['blocked'] = array('reason' => $reason, 'message' => $message, 'at' => time());
                    $this->save_state($state);
                    return array('ok' => false, 'message' => $message !== '' ? $message : $generic, 'hide' => true);
                }
                if (in_array($code, array(400, 401, 403, 409, 429), true) && $message !== '') {
                    return array('ok' => false, 'message' => $message);
                }
                return array('ok' => false, 'message' => $generic);
            }

            $data = $this->extract_trial($response['result']);
            if (!$data) {
                return array('ok' => false, 'message' => $generic);
            }

            // Activate the new key before installing it, so the cached tier is right on reload.
            $activation = $this->activate($data['license_key']);
            if ($activation === false) {
                // api-core issued the key but would not activate it here. Keep the Free key.
                return array('ok' => false, 'message' => 'Trial PRO sudah dibuat tetapi belum bisa diaktifkan di toko ini. Hubungi support AgenWebsite.');
            }
            if ($activation === null) {
                // Unreachable right after issuing: install with what /trial/start told us and
                // let the queued re-activation fill in the rest.
                $activation = array(
                    'type'        => 'exclusive',
                    'expire_date' => gmdate('c', $data['trial_end']),
                    'message'     => 'Trial PRO aktif.',
                );
                if (!wp_next_scheduled(AWShipping_License_Fallback::REACTIVATE_HOOK)) {
                    wp_schedule_single_event(time() + 60, AWShipping_License_Fallback::REACTIVATE_HOOK);
                }
            }

            $installed = AWShipping_License_Fallback::install_temporary_key($data['license_key'], $activation, $data['trial_end']);
            if (!$installed) {
                return array('ok' => false, 'message' => $generic);
            }

            $this->save_state(array(
                'started_at' => time(),
                'trial_end'  => $data['trial_end'],
                'product_id' => $data['product_id'],
                'downloads'  => $data['downloads'],
            ));

            delete_transient('aw_shipping_bundle_offer');
            $user_id = get_current_user_id();
            if ($user_id) {
                set_transient(self::FLASH . $user_id, 1, 10 * MINUTE_IN_SECONDS);
            }

            return array('ok' => true);
        }

        /**
         * Validate the 200 body. Fields arrive in `data` (read by AWShipping_Api) and, per the
         * contract, top-level too; only `data` is used here.
         */
        private function extract_trial($result)
        {
            if (!is_array($result)) {
                return null;
            }
            $key = isset($result['license_key']) && is_string($result['license_key']) ? trim($result['license_key']) : '';
            if ($key === '' || !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $key)) {
                return null;
            }
            $trial_end = !empty($result['trial_end']) ? strtotime((string) $result['trial_end']) : false;
            if (!$trial_end || $trial_end <= time()) {
                return null;
            }

            $downloads = array();
            if (!empty($result['downloads']) && is_array($result['downloads'])) {
                foreach ($result['downloads'] as $download) {
                    if (!is_array($download) || empty($download['url']) || empty($download['name'])) {
                        continue;
                    }
                    $url  = esc_url_raw((string) $download['url'], array('https'));
                    $host = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
                    // Links only, and only to agenwebsite.com.
                    if (!is_string($host) || !preg_match('/(^|\.)agenwebsite\.com$/i', $host)) {
                        continue;
                    }
                    $downloads[] = array(
                        'slug' => sanitize_key((string) ($download['slug'] ?? '')),
                        'name' => sanitize_text_field((string) $download['name']),
                        'url'  => $url,
                    );
                    if (count($downloads) >= 6) {
                        break;
                    }
                }
            }

            return array(
                'license_key' => $key,
                'trial_end'   => (int) $trial_end,
                'product_id'  => isset($result['product_id']) ? absint($result['product_id']) : 0,
                'downloads'   => $downloads,
            );
        }

        /**
         * @return array|false|null Activation result; false when api-core rejected the key;
         *                          null when api-core could not be reached.
         */
        private function activate($key)
        {
            $options  = aw_shipping_options();
            $response = $this->post('license', array(
                'license' => $key,
                'kota'    => $options['origin'] ?? '',
                'kodepos' => $options['zipcode'] ?? '',
            ));
            if (!is_array($response)) {
                return null;
            }
            $code = isset($response['code']) ? (int) $response['code'] : 0;
            if ($response['status'] === 'success' && is_array($response['result']) && !empty($response['result']['type'])) {
                return $response['result'];
            }
            if ($code === 0 || $code >= 500) {
                return null;
            }
            return false;
        }

        /**
         * AWShipping_Api reads its timeout once, in the constructor, from a filter that
         * defaults to 300 s. Keep admin requests short.
         */
        private function post($endpoint, $body)
        {
            $short = function () {
                return AWShipping_Pro_Trial::API_TIMEOUT;
            };
            add_filter('woocommerce_agenwebsite_api_timeout', $short);
            $api = new AWShipping_Api();
            remove_filter('woocommerce_agenwebsite_api_timeout', $short);

            return $api->remote_post($endpoint, array(), $body);
        }
    }

endif;

if (!function_exists('aw_shipping_pro_trial_cta')) {
    /**
     * Print the one-click trial button inside a locked-tab upsell card.
     *
     * @param string $context Where it is shown (for the request context only).
     * @param string $variant 'card' or 'wizard'.
     */
    function aw_shipping_pro_trial_cta($context, $variant = 'card')
    {
        if (class_exists('AWShipping_Pro_Trial')) {
            AWShipping_Pro_Trial::instance()->render_cta($context, $variant);
        }
    }
}

if (!function_exists('aw_shipping_pro_trial_eligible')) {
    function aw_shipping_pro_trial_eligible()
    {
        return class_exists('AWShipping_Pro_Trial')
            && AWShipping_Pro_Trial::can_use()
            && AWShipping_Pro_Trial::instance()->is_eligible();
    }
}
