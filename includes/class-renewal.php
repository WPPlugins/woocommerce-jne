<?php

/**
 * "Perpanjang" from inside the plugin.
 *
 * A compact notice on this plugin's settings page (same placement rules as the PRO-trial
 * banner: plugin pages only, never a site-wide admin notice, no HTTP during render) when:
 *  - expiring: the installed paid key's cached expire_date is within 30 days;
 *  - expired:  the installed paid key is past that date, or api-core already rejected it as
 *              expired (AWShipping_License_Fallback::installed_key_is_dead());
 *  - lapsed:   the store fell back to Free/Lite after a paid period, at most 30 days ago.
 *
 * "Paid" = a cached type other than free, lite and trial, and not a one-click trial key
 * (AWShipping_License_Fallback keeps `trial` on its saved record while one is installed).
 * The trial has its own countdown, and a store that never had a paid key never sees this.
 *
 * "Perpanjang sekarang" opens https://www.agenwebsite.com/renewal/?license=<key>&domain=<host>
 * in a new tab (built by the subscriptions plugin: QRIS/VA payment, opt-in auto-renew from
 * wallet balance). The key is only in that link, never in visible text.
 *
 * The installed key is replaced when a store falls back, so the last paid key is remembered
 * in aw_shipping_paid_license: on admin_init while it is installed, and from
 * update_option_aw_shipping_settings when another key replaces it. Every flow (settings tab,
 * wizard, the fallback's revert() and recover()) writes the new key before the new activation
 * result, so aw_shipping_license still describes the old key at that moment.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Renewal')) :

    class AWShipping_Renewal
    {
        const RECORD_OPTION = 'aw_shipping_paid_license';
        const SNOOZE_META   = 'aw_shipping_renewal_snoozed_until';
        const NONCE         = 'aw_shipping_renewal';
        const WINDOW        = 2592000; // 30 days: "expires soon" and "just fell back"
        const SNOOZE        = 259200;  // 3 days, per user
        const RENEW_URL     = 'https://www.agenwebsite.com/renewal/';

        /**
         * A renewal keeps the key and moves its expiry, but the cached activation result
         * (aw_shipping_license) is only refreshed by the License tab, the wizard or the
         * fallback's deadline check. While expiring/expired shows, the key is re-activated in
         * the background (AWShipping_License_Fallback::REACTIVATE_HOOK, cron, never during
         * render): every 6 h, every 15 min for a day after "Perpanjang sekarang" is clicked.
         */
        const RECHECK_LOCK        = 'aw_shipping_renewal_recheck';
        const OPENED_TRANSIENT    = 'aw_shipping_renewal_opened';
        const RECHECK_EVERY       = 21600; // 6 h
        const RECHECK_AFTER_CLICK = 900;   // 15 min
        const OPENED_WINDOW       = 86400; // 24 h

        /** Tiers a paid key falls back to (same as AWShipping_License_Fallback::BASE_TYPES). */
        const BASE_TYPES = array('free', 'lite');

        private static $instance = null;

        /** Memo of current_notice(); false = not computed yet. */
        private $notice = false;

        public static function instance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct()
        {
            // Everywhere: the fallback can replace the key during a storefront rate call.
            add_action('update_option_aw_shipping_settings', array($this, 'on_settings_updated'), 5, 2);
            add_action('aw_shipping_license_reverted', array($this, 'on_reverted'), 10, 2);

            if (is_admin()) {
                add_action('admin_init', array($this, 'remember_installed_key'));
                add_action('admin_enqueue_scripts', array($this, 'enqueue'), 20);
                add_action('wp_ajax_aw_shipping_renewal_snooze', array($this, 'ajax_snooze'));
                add_action('wp_ajax_aw_shipping_renewal_opened', array($this, 'ajax_opened'));
                // One offer at a time: a past PRO customer is asked to renew, not to trial.
                add_filter('aw_shipping_pro_trial_promo', array($this, 'yield_trial_offer'));
                add_filter('aw_shipping_activation_trial_cta', array($this, 'yield_trial_offer'));
            }
        }

        // ── license facts ────────────────────────────────────────────────────────────

        private static function cached_type($cache)
        {
            return (is_array($cache) && isset($cache['type'])) ? strtolower((string) $cache['type']) : '';
        }

        public static function is_paid_type($type)
        {
            return $type !== '' && $type !== 'trial' && !in_array($type, self::BASE_TYPES, true);
        }

        /**
         * A one-click trial key is installed (the fallback record says so until it converts).
         */
        private static function is_temporary_trial()
        {
            if (!class_exists('AWShipping_License_Fallback')) {
                return false;
            }
            $fallback = AWShipping_License_Fallback::get_fallback();
            return $fallback && !empty($fallback['trial']);
        }

        /**
         * @param array|string $cache aw_shipping_license
         * @return int Unix time, 0 when unknown (lifetime keys have none).
         */
        public static function expire_ts($cache)
        {
            if (!is_array($cache) || empty($cache['expire_date']) || !is_scalar($cache['expire_date'])) {
                return 0;
            }
            $ts = strtotime((string) $cache['expire_date']);
            return $ts ? (int) $ts : 0;
        }

        /**
         * @return array|null {key, type, expire, seen_at, ended_at, reverted_at}
         */
        public static function record()
        {
            $record = get_option(self::RECORD_OPTION, array());
            if (!is_array($record) || empty($record['key']) || !is_string($record['key'])) {
                return null;
            }
            return array_merge(array('type' => '', 'expire' => 0, 'seen_at' => 0, 'ended_at' => 0, 'reverted_at' => 0), $record);
        }

        private static function save_record($record)
        {
            update_option(self::RECORD_OPTION, $record, false);
        }

        // ── remembering the paid key ─────────────────────────────────────────────────

        /**
         * admin_init: keep the record in step with an installed paid key (also renewals:
         * same key, later expiry). Writes only when something changed.
         */
        public function remember_installed_key()
        {
            if (wp_doing_ajax()) {
                return;
            }
            $key   = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            $cache = get_option('aw_shipping_license', '');
            $type  = self::cached_type($cache);
            if ($key === '' || !self::is_paid_type($type) || self::is_temporary_trial()) {
                return;
            }
            $this->maybe_schedule_recheck();
            $expire = self::expire_ts($cache);
            $record = self::record();
            if ($record && $record['key'] === $key && (int) $record['expire'] === $expire
                && $record['type'] === $type && empty($record['ended_at'])) {
                return;
            }
            self::save_record(array('key' => $key, 'type' => $type, 'expire' => $expire, 'seen_at' => time()));
        }

        /**
         * Queue a background re-activation of the installed paid key while the expiring /
         * expired notice applies, so a renewal (same key, later expiry) clears it. Throttled
         * by RECHECK_LOCK; the HTTP call runs in WP-Cron, not in this request.
         */
        private function maybe_schedule_recheck()
        {
            if (!class_exists('AWShipping_License_Fallback') || get_transient(self::RECHECK_LOCK)) {
                return;
            }
            $notice = $this->current_notice();
            if (!$notice || !in_array($notice['mode'], array('expiring', 'expired'), true)) {
                return;
            }
            $every = get_transient(self::OPENED_TRANSIENT) ? self::RECHECK_AFTER_CLICK : self::RECHECK_EVERY;
            set_transient(self::RECHECK_LOCK, 1, $every);
            if (!wp_next_scheduled(AWShipping_License_Fallback::REACTIVATE_HOOK)) {
                wp_schedule_single_event(time() + 30, AWShipping_License_Fallback::REACTIVATE_HOOK);
            }
        }

        /**
         * Another key replaced the installed one. If the old one was paid, remember it as
         * ended now, so the "lapsed" notice can link its renewal.
         */
        public function on_settings_updated($old_value, $value)
        {
            $old_key = (is_array($old_value) && isset($old_value['license'])) ? (string) $old_value['license'] : '';
            $new_key = (is_array($value) && isset($value['license'])) ? (string) $value['license'] : '';
            if ($old_key === '' || $old_key === $new_key) {
                return;
            }
            $cache = get_option('aw_shipping_license', '');
            $type  = self::cached_type($cache);
            if (!self::is_paid_type($type) || self::is_temporary_trial()) {
                return;
            }
            $record = self::record();
            self::save_record(array(
                'key'         => $old_key,
                'type'        => $type,
                'expire'      => self::expire_ts($cache),
                'seen_at'     => time(),
                'ended_at'    => time(),
                'reverted_at' => ($record && $record['key'] === $old_key) ? (int) $record['reverted_at'] : 0,
            ));
            $this->notice = false;
        }

        /**
         * AWShipping_License_Fallback put the Free/Lite key back because the paid key died.
         */
        public function on_reverted($reason, $was_trial)
        {
            if ($was_trial) {
                return;
            }
            $record = self::record();
            $key    = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            if (!$record || $record['key'] === $key) {
                return;
            }
            $record['reverted_at'] = time();
            if (empty($record['ended_at'])) {
                $record['ended_at'] = time();
            }
            self::save_record($record);
            $this->notice = false;
        }

        // ── which notice ─────────────────────────────────────────────────────────────

        /**
         * @return array|null {mode: expiring|expired|lapsed, key, expire, to?}
         */
        public function current_notice()
        {
            if ($this->notice === false) {
                $this->notice = $this->compute_notice();
            }
            return $this->notice;
        }

        private function compute_notice()
        {
            $key   = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            $cache = get_option('aw_shipping_license', '');
            $type  = self::cached_type($cache);
            $now   = time();

            if ($key !== '' && self::is_paid_type($type)) {
                if (self::is_temporary_trial()) {
                    return null;
                }
                $expire = self::expire_ts($cache);
                $dead   = class_exists('AWShipping_License_Fallback') && AWShipping_License_Fallback::installed_key_is_dead();
                if ($dead || ($expire > 0 && $expire <= $now)) {
                    return array('mode' => 'expired', 'key' => $key, 'expire' => $expire);
                }
                if ($expire > 0 && $expire - $now <= self::WINDOW) {
                    return array('mode' => 'expiring', 'key' => $key, 'expire' => $expire);
                }
                return null;
            }

            if (!in_array($type, self::BASE_TYPES, true)) {
                return null;
            }
            $record = self::record();
            if (!$record || $record['key'] === $key || !self::is_paid_type((string) $record['type'])) {
                return null;
            }
            $expire = (int) $record['expire'];
            // A paid key swapped out by hand while still valid is not a lapse.
            if (empty($record['reverted_at']) && !($expire > 0 && $expire <= $now)) {
                return null;
            }
            $since = (int) ($record['reverted_at'] ?: ($record['ended_at'] ?: $expire));
            if ($since <= 0 || $now - $since > self::WINDOW) {
                return null;
            }
            return array('mode' => 'lapsed', 'key' => $record['key'], 'expire' => $expire, 'to' => $type);
        }

        public static function can_use()
        {
            $settings_cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            return current_user_can('manage_woocommerce') && current_user_can($settings_cap);
        }

        public function is_visible()
        {
            if (!self::can_use() || $this->current_notice() === null) {
                return false;
            }
            $user_id = get_current_user_id();
            $until   = $user_id ? (int) get_user_meta($user_id, self::SNOOZE_META, true) : 0;
            return $until <= time();
        }

        public function yield_trial_offer($show)
        {
            return ($show && $this->is_visible()) ? false : $show;
        }

        public static function renew_url($key)
        {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            $host = is_string($host) ? $host : '';
            $url  = self::RENEW_URL . '?license=' . rawurlencode((string) $key) . '&domain=' . rawurlencode($host);

            /**
             * Renewal link of the "Perpanjang sekarang" button.
             *
             * @param string $url
             * @param string $key  License key to renew (never shown as text).
             * @param string $host home_url() host.
             */
            return (string) apply_filters('aw_shipping_renewal_url', $url, $key, $host);
        }

        private static function format_date($timestamp)
        {
            if (class_exists('AWShipping_Pro_Trial')) {
                return AWShipping_Pro_Trial::format_date($timestamp);
            }
            return date_i18n('j M Y', (int) $timestamp);
        }

        // ── rendering ────────────────────────────────────────────────────────────────

        private static function on_plugin_page()
        {
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            return $page === 'agenwebsite_shipping';
        }

        public function enqueue()
        {
            if (!self::on_plugin_page() || !$this->is_visible()) {
                return;
            }
            wp_enqueue_style('aw-renewal', aw_shipping_plugin_url() . '/assets/css/renewal.css', array(), aw_shipping_asset_version('assets/css/renewal.css'));
        }

        /**
         * @return array {title, line}
         */
        private static function texts($notice)
        {
            $date = $notice['expire'] > 0 ? self::format_date($notice['expire']) : '';
            if ($notice['mode'] === 'expiring') {
                $days = max(1, (int) ceil(($notice['expire'] - time()) / DAY_IN_SECONDS));
                return array(
                    'title' => sprintf('Lisensi PRO kakak berakhir %d hari lagi', $days),
                    'line'  => sprintf('Aktif sampai %s. Perpanjang sebelum itu biar fitur PRO tetap jalan.', $date),
                );
            }
            $title = $date !== '' ? sprintf('Lisensi PRO kakak sudah berakhir %s', $date) : 'Lisensi PRO kakak sudah berakhir';
            if ($notice['mode'] === 'expired') {
                return array(
                    'title' => $title,
                    'line'  => 'Perpanjang sekarang biar fitur PRO tetap jalan dan ongkir di checkout tidak terganggu.',
                );
            }
            $to = (($notice['to'] ?? '') === 'lite') ? 'Lite' : 'Free';
            return array(
                'title' => $title,
                // The store now runs the Free/Lite key: the renewed PRO key must be put back.
                'line'  => sprintf('Toko sekarang pakai %s. Pengaturan PRO masih tersimpan: setelah perpanjang, pasang lagi kode lisensi PRO di menu Lisensi.', $to),
            );
        }

        /**
         * Called from AWShipping_Settings::submenu_page_callback(), before the trial banner.
         * Does no HTTP.
         */
        public function render_notice()
        {
            if (!self::on_plugin_page() || !$this->is_visible()) {
                return;
            }
            $notice = $this->current_notice();
            $texts  = self::texts($notice);
            $nonce  = wp_create_nonce(self::NONCE);
            ?>
            <div class="aw-renewal aw-renewal-<?php echo esc_attr($notice['mode']); ?>" id="aw-renewal">
                <div class="aw-renewal-text">
                    <strong><?php echo esc_html($texts['title']); ?></strong>
                    <span><?php echo esc_html($texts['line']); ?></span>
                    <span class="aw-renewal-auto"><?php echo esc_html('Bisa diperpanjang otomatis dari saldo, aktifkan di halaman pembayaran'); ?></span>
                </div>
                <div class="aw-renewal-actions">
                    <a class="aw-renewal-btn" href="<?php echo esc_url(self::renew_url($notice['key'])); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html('Perpanjang sekarang'); ?>
                    </a>
                    <button type="button" class="aw-renewal-snooze"><?php echo esc_html('Nanti saja'); ?></button>
                </div>
            </div>
            <script>
                (function () {
                    var notice = document.getElementById('aw-renewal');
                    if (!notice) {
                        return;
                    }
                    function send(action) {
                        var body = new FormData();
                        body.append('action', action);
                        body.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                        fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true });
                    }
                    var snooze = notice.querySelector('.aw-renewal-snooze');
                    if (snooze) {
                        snooze.addEventListener('click', function () {
                            notice.parentNode.removeChild(notice);
                            send('aw_shipping_renewal_snooze');
                        });
                    }
                    // The renewal page opens in a new tab: check the license again soon.
                    var renew = notice.querySelector('.aw-renewal-btn');
                    if (renew) {
                        renew.addEventListener('click', function () {
                            send('aw_shipping_renewal_opened');
                        });
                    }
                })();
            </script>
            <?php
        }

        // ── AJAX ─────────────────────────────────────────────────────────────────────

        public function ajax_snooze()
        {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!self::can_use()) {
                wp_send_json_error(array('message' => 'forbidden'), 403);
            }
            $until = time() + self::SNOOZE;
            update_user_meta(get_current_user_id(), self::SNOOZE_META, $until);
            wp_send_json_success(array('snoozed_until' => $until));
        }

        /**
         * "Perpanjang sekarang" was clicked: re-activate every 15 min for the next day (the
         * next admin page queues the first check), so a paid renewal clears the notice soon.
         */
        public function ajax_opened()
        {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!self::can_use()) {
                wp_send_json_error(array('message' => 'forbidden'), 403);
            }
            set_transient(self::OPENED_TRANSIENT, time(), self::OPENED_WINDOW);
            delete_transient(self::RECHECK_LOCK);
            wp_send_json_success(array('recheck_every' => self::RECHECK_AFTER_CLICK));
        }
    }

endif;
