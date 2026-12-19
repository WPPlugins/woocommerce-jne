<?php

/**
 * Fall back to the store's previous Free/Lite key when a temporary key stops working.
 *
 * Before this class, a store that installed a trial (or any PRO) key kept that key after it
 * expired. api-core then rejected every call from it, so checkout rates disappeared until the
 * owner found and pasted their old Free key again. Nothing told them.
 *
 * How it works:
 *
 *  1. REMEMBER. When the key in `aw_shipping_settings['license']` changes from a Free/Lite key
 *     to a key that activates as anything else, the previous key and its cached activation
 *     result (`aw_shipping_license`) are stored in the `aw_shipping_license_fallback` option.
 *     The one-click PRO trial stores it explicitly through install_temporary_key().
 *  2. DETECT, two ways:
 *     - api-core answers 401/403 "License Anda sudah expired ..." or "License tidak
 *       ditemukan." for the current key (hooked into AWShipping_Api, so it also covers
 *       checkout rates). The request is retried once with the restored key, so the
 *       customer at checkout still gets rates.
 *     - The local deadline passed (trial end, or the cached expire_date). The key is then
 *       re-activated before anything changes, because a converted trial or a renewed
 *       subscription keeps the same key with a later expiry: those stores stay on PRO.
 *  3. RESTORE. The saved key and its cached activation result go back in place with no
 *     network call, a re-activation is queued, and a dismissible notice explains it.
 *     All other settings are left alone (the runtime license checks ignore PRO-only ones).
 *
 * A store whose key died without a saved fallback (Shipping trials started before this
 * release) gets a notice telling them how to put their Free key back, instead of silence.
 * Until a call with that key succeeds again, the storefront hides instant couriers and the
 * Cek Ongkir tab (installed_key_is_dead(), aw_shipping_dead_key_locked_tabs()); features
 * that price the order keep running, so checkout never loses its remaining options.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_License_Fallback')) :

    class AWShipping_License_Fallback
    {
        const OPTION          = 'aw_shipping_license_fallback';
        const REVERTED_OPTION = 'aw_shipping_license_reverted';
        const PROBLEM_OPTION  = 'aw_shipping_license_problem';
        const CHECK_LOCK      = 'aw_shipping_license_fallback_lock';
        const CRON_HOOK       = 'aw_shipping_license_fallback_check';
        const REACTIVATE_HOOK = 'aw_shipping_license_reactivate';
        const RECOVER_HOOK    = 'aw_shipping_license_recover';
        const RECOVER_OPTION  = 'aw_shipping_license_recover';
        const RECOVER_LOCK    = 'aw_shipping_license_recover_lock';
        const DISMISS_ACTION  = 'aw_license_notice_dismiss';
        const PROBLEM_SNOOZE  = 'aw_license_problem_snoozed';
        const API_TIMEOUT     = 8;
        /** Per call while a shopper waits (fallback lookup + activation = at most ~6 s, once). */
        const INLINE_TIMEOUT  = 3;
        /** next_try meaning "never again for this key" (403 / 404 no_free_key). */
        const NEVER           = 2147483647;
        const CHECK_INTERVAL  = HOUR_IN_SECONDS;

        /** Tiers a key can fall back to. */
        const BASE_TYPES = array('free', 'lite');

        private static $instance = null;

        /** Set while this class writes the options itself, so its own hooks stay quiet. */
        private static $busy = false;

        /** Previous base key captured when the settings key changed, until activation confirms. */
        private $pending_previous = null;

        public static function instance()
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct()
        {
            add_action('update_option_aw_shipping_settings', array($this, 'on_settings_updated'), 10, 2);
            add_action('update_option_aw_shipping_license', array($this, 'on_license_cache_updated'), 10, 2);
            add_action('add_option_aw_shipping_license', array($this, 'on_license_cache_added'), 10, 2);

            add_action('init', array($this, 'schedule'));
            add_action(self::CRON_HOOK, array($this, 'run_check'));
            add_action(self::REACTIVATE_HOOK, array($this, 'reactivate'));
            add_action(self::RECOVER_HOOK, array($this, 'recover'));
            add_action('admin_init', array($this, 'maybe_check_on_admin'));

            add_action('admin_notices', array($this, 'render_notices'));
            add_action('wp_ajax_' . self::DISMISS_ACTION, array($this, 'ajax_dismiss'));
        }

        // ── stored state ─────────────────────────────────────────────────────────────

        /**
         * @return array|null {key, license, saved_at, until, trial}
         */
        public static function get_fallback()
        {
            $fallback = get_option(self::OPTION, array());
            if (!is_array($fallback) || empty($fallback['key']) || !is_string($fallback['key'])) {
                return null;
            }
            return $fallback;
        }

        public static function has_fallback()
        {
            return self::get_fallback() !== null;
        }

        private static function cached_type($cache)
        {
            return (is_array($cache) && isset($cache['type'])) ? (string) $cache['type'] : '';
        }

        private static function is_base_type($type)
        {
            return in_array($type, self::BASE_TYPES, true);
        }

        /**
         * Install a temporary key (the one-click PRO trial) and remember the current base key.
         *
         * @param string $new_key    Key to install.
         * @param array  $activation Activation result for $new_key (cached as aw_shipping_license),
         *                           or an empty array to have it filled by a later activation.
         * @param int    $until      Unix time the key is expected to stop working (0 = unknown).
         * @return bool False when the current key is not a Free/Lite key (nothing to fall back to).
         */
        public static function install_temporary_key($new_key, $activation, $until = 0)
        {
            $options = get_option('aw_shipping_settings', array());
            if (!is_array($options)) {
                $options = array();
            }
            $current_key = isset($options['license']) ? (string) $options['license'] : '';
            $cache       = get_option('aw_shipping_license', '');

            if ($current_key === '' || $new_key === '' || $current_key === $new_key) {
                return false;
            }
            if (!self::is_base_type(self::cached_type($cache))) {
                return false;
            }

            self::$busy = true;
            update_option(self::OPTION, array(
                'key'      => $current_key,
                'license'  => $cache,
                'saved_at' => time(),
                'until'    => (int) $until,
                'trial'    => true,
            ), false);

            $options['license'] = $new_key;
            update_option('aw_shipping_settings', $options);
            if (is_array($activation) && !empty($activation)) {
                update_option('aw_shipping_license', $activation);
            }
            delete_option(self::PROBLEM_OPTION);
            delete_option(self::REVERTED_OPTION);
            self::$busy = false;

            return true;
        }

        // ── remembering the previous key on manual key changes ───────────────────────

        /**
         * Every flow that installs a key (settings tab, setup wizard) writes the new key into
         * aw_shipping_settings BEFORE it writes the activation result, so at this point
         * aw_shipping_license still describes the old key.
         */
        public function on_settings_updated($old_value, $value)
        {
            if (self::$busy) {
                return;
            }
            $old_key = (is_array($old_value) && isset($old_value['license'])) ? (string) $old_value['license'] : '';
            $new_key = (is_array($value) && isset($value['license'])) ? (string) $value['license'] : '';
            if ($old_key === '' || $new_key === '' || $old_key === $new_key) {
                return;
            }
            $cache = get_option('aw_shipping_license', '');
            if (!self::is_base_type(self::cached_type($cache))) {
                return;
            }
            $this->pending_previous = array('key' => $old_key, 'license' => $cache, 'new_key' => $new_key);
        }

        /**
         * A successful activation was cached. Decide what it means for the fallback.
         */
        public function on_license_cache_updated($old_value, $value)
        {
            if (self::$busy) {
                return;
            }
            $type = self::cached_type($value);
            if ($type === '') {
                // Deactivated (license cleared). Keep the fallback; it is harmless without a key.
                $this->pending_previous = null;
                return;
            }

            // Any successful activation means the store is no longer stuck.
            delete_option(self::PROBLEM_OPTION);

            if (self::is_base_type($type)) {
                // Back on a base key: nothing left to fall back to.
                delete_option(self::OPTION);
                $this->pending_previous = null;
                return;
            }

            // A paid key is active again: the "back to Free" notice no longer applies.
            delete_option(self::REVERTED_OPTION);

            $current_key = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            $pending     = $this->pending_previous;
            $this->pending_previous = null;
            if ($pending && $pending['new_key'] === $current_key && $pending['key'] !== $current_key) {
                update_option(self::OPTION, array(
                    'key'      => $pending['key'],
                    'license'  => $pending['license'],
                    'saved_at' => time(),
                    'until'    => 0,
                    'trial'    => false,
                ), false);
            }
        }

        public function on_license_cache_added($option, $value)
        {
            $this->on_license_cache_updated('', $value);
        }

        // ── detection: API responses ─────────────────────────────────────────────────

        /**
         * api-core's AuthGuard answers 401 with "License Anda sudah expired pada tanggal ..."
         * or "License tidak ditemukan." Domain and product mismatches are left alone: the
         * key itself is still good there, and falling back would hide a configuration error.
         */
        public static function is_dead_key_response($http_code, $message)
        {
            $http_code = (int) $http_code;
            if ($http_code !== 401 && $http_code !== 403) {
                return false;
            }
            return (bool) preg_match('/expired|kedaluwarsa|kadaluarsa|kadaluwarsa|tidak ditemukan/i', (string) $message);
        }

        /**
         * Called by AWShipping_Api after a failed request.
         *
         * @return string|false The restored key, so the caller can retry once, or false.
         */
        public static function maybe_revert_from_response($used_key, $http_code, $message)
        {
            if (self::$busy || !is_string($used_key) || $used_key === '') {
                return false;
            }
            if (!self::is_dead_key_response($http_code, $message)) {
                return false;
            }
            // Only the installed key counts. A key typed into the settings form and rejected
            // while being validated is the merchant's typo, not an expiry.
            if (!function_exists('aw_shipping_license') || $used_key !== (string) aw_shipping_license()) {
                return false;
            }

            $fallback = self::get_fallback();
            if ($fallback && $fallback['key'] !== $used_key) {
                return self::instance()->revert('api_rejected') ? $fallback['key'] : false;
            }

            self::flag_problem($message, $used_key);
            // No saved key: ask api-core for this user's Free key once, with short timeouts,
            // so this same request can be retried with it. Slow or refused: notice only.
            return self::instance()->recover(true);
        }

        /**
         * Record that api-core rejected $key as expired or unknown. key_hash ties the record
         * to that key, so installed_key_is_dead() never applies it to another key.
         */
        private static function flag_problem($message, $key = '')
        {
            $hash    = ($key !== '' && is_string($key)) ? md5($key) : '';
            $current = get_option(self::PROBLEM_OPTION, array());
            if (is_array($current) && !empty($current['at'])) {
                $known = isset($current['key_hash']) ? (string) $current['key_hash'] : '';
                if ($hash === '' || $known === $hash) {
                    return;
                }
                if ($known === '') {
                    $current['key_hash'] = $hash;
                    update_option(self::PROBLEM_OPTION, $current, false);
                    return;
                }
            }
            update_option(self::PROBLEM_OPTION, array(
                'at'       => time(),
                'message'  => sanitize_text_field((string) $message),
                'key_hash' => $hash,
            ), false);
        }

        /**
         * True when api-core already answered "expired" / "tidak ditemukan" for the installed
         * key and no call with it has succeeded since, also when no Free key could be
         * recovered. The storefront then hides aw_shipping_dead_key_locked_tabs() (instant
         * couriers, Cek Ongkir). No network I/O.
         */
        public static function installed_key_is_dead()
        {
            $problem = get_option(self::PROBLEM_OPTION, array());
            if (!is_array($problem) || empty($problem['key_hash'])) {
                return false;
            }
            $key = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            return $key !== '' && hash_equals((string) $problem['key_hash'], md5($key));
        }

        /**
         * api-core accepted $used_key (AWShipping_Api, any guarded endpoint). When that key
         * was flagged dead, it has since been renewed or extended: drop the flag, so the store
         * is back on its PRO tier and a later expiry can be recovered again.
         */
        public static function note_key_alive($used_key)
        {
            if (!is_string($used_key) || $used_key === '') {
                return;
            }
            $problem = get_option(self::PROBLEM_OPTION, array());
            if (!is_array($problem) || empty($problem['key_hash'])
                || !hash_equals((string) $problem['key_hash'], md5($used_key))) {
                return;
            }
            delete_option(self::PROBLEM_OPTION);
            $state = get_option(self::RECOVER_OPTION, array());
            if (is_array($state) && ($state['key_hash'] ?? '') === $problem['key_hash']) {
                delete_option(self::RECOVER_OPTION);
            }
        }

        // ── detection: local deadline ────────────────────────────────────────────────

        public function schedule()
        {
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'twicedaily', self::CRON_HOOK);
            }
        }

        public function maybe_check_on_admin()
        {
            if (wp_doing_ajax() || wp_doing_cron()) {
                return;
            }
            $this->run_check();
        }

        /**
         * When the key's local deadline has passed, ask api-core about it before changing
         * anything. Runs at most once per CHECK_INTERVAL.
         */
        public function run_check()
        {
            $key = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            if ($key === '') {
                return;
            }
            $cache = get_option('aw_shipping_license', '');
            $type  = self::cached_type($cache);
            if ($type === '' || self::is_base_type($type)) {
                return;
            }

            $fallback = self::get_fallback();
            if (!$fallback && get_option(self::PROBLEM_OPTION)) {
                $this->recover(); // Throttled; a no-op until its next try.
                return;
            }

            $deadline = 0;
            if ($fallback && !empty($fallback['until'])) {
                $deadline = (int) $fallback['until'];
            } elseif (is_array($cache) && !empty($cache['expire_date'])) {
                $deadline = (int) strtotime((string) $cache['expire_date']);
            }
            if ($deadline <= 0 || $deadline > time()) {
                return;
            }

            if (get_transient(self::CHECK_LOCK)) {
                return;
            }
            // Hourly while a fallback is waiting; daily when there is only a notice to raise.
            set_transient(self::CHECK_LOCK, 1, $fallback ? self::CHECK_INTERVAL : DAY_IN_SECONDS);

            $result = self::activate($key);
            if ($result === null) {
                return; // Could not reach api-core. Try again next interval.
            }

            if ($result['success']) {
                // Converted, renewed or extended: same key, later expiry. Stay on it.
                if (is_array($result['result']) && !empty($result['result'])) {
                    update_option('aw_shipping_license', $result['result']);
                }
                $fallback = self::get_fallback();
                if ($fallback) {
                    $expire = is_array($result['result']) && !empty($result['result']['expire_date'])
                        ? (int) strtotime((string) $result['result']['expire_date'])
                        : 0;
                    $fallback['until'] = $expire > time() ? $expire : 0;
                    if (!empty($fallback['trial'])) {
                        $fallback['trial']     = false;
                        $fallback['converted'] = time();
                        do_action('aw_shipping_temporary_key_converted');
                    }
                    self::$busy = true;
                    update_option(self::OPTION, $fallback, false);
                    self::$busy = false;
                }
                return;
            }

            if (self::is_dead_key_response($result['code'], $result['message'])) {
                if ($fallback && $fallback['key'] !== $key) {
                    $this->revert('deadline');
                } else {
                    self::flag_problem($result['message'], $key);
                    $this->recover();
                }
            }
        }

        // ── restore ──────────────────────────────────────────────────────────────────

        /**
         * Put the saved base key back. No network I/O, safe during checkout.
         */
        public function revert($reason)
        {
            $fallback = self::get_fallback();
            if (!$fallback) {
                return false;
            }

            $options = get_option('aw_shipping_settings', array());
            if (!is_array($options)) {
                $options = array();
            }
            $previous_cache = get_option('aw_shipping_license', '');
            $restored_cache = (is_array($fallback['license']) && !empty($fallback['license']['type']))
                ? $fallback['license']
                : array('type' => 'free');

            self::$busy = true;
            $options['license'] = $fallback['key'];
            update_option('aw_shipping_settings', $options);
            update_option('aw_shipping_license', $restored_cache);
            delete_option(self::OPTION);
            delete_option(self::PROBLEM_OPTION);
            update_option(self::REVERTED_OPTION, array(
                'at'        => time(),
                'reason'    => sanitize_key($reason),
                'to_type'   => self::cached_type($restored_cache),
                'from_type' => self::cached_type($previous_cache),
                'was_trial' => !empty($fallback['trial']),
            ), false);
            self::$busy = false;

            // Courier/service caches and the bundle offer depend on the tier.
            delete_transient('aw_shipping_bundle_offer');

            if (!wp_next_scheduled(self::REACTIVATE_HOOK)) {
                wp_schedule_single_event(time() + 10, self::REACTIVATE_HOOK);
            }

            do_action('aw_shipping_license_reverted', sanitize_key($reason), !empty($fallback['trial']));

            return true;
        }

        /**
         * Refresh the cached activation result of the restored key (the saved copy may be old).
         */
        public function reactivate()
        {
            $key = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            if ($key === '') {
                return;
            }
            $result = self::activate($key);
            if ($result && $result['success'] && is_array($result['result']) && !empty($result['result']['type'])) {
                update_option('aw_shipping_license', $result['result']);
            }
        }

        /**
         * POST /license/activate for $key with a short timeout.
         *
         * @return array|null {success, code, reason, message, result}, or null when api-core was unreachable.
         */
        private static function activate($key, $timeout = self::API_TIMEOUT)
        {
            $options = get_option('aw_shipping_settings', array());
            return self::request('license', array(
                'license' => $key,
                'kota'    => is_array($options) ? ($options['origin'] ?? '') : '',
                'kodepos' => is_array($options) ? ($options['zipcode'] ?? '') : '',
            ), $timeout);
        }

        /**
         * One api-core call with a short timeout, with this class's own response hook muted.
         *
         * @return array|null {success, code, reason, message, result}, or null when unreachable / 5xx.
         */
        private static function request($endpoint, $body, $timeout = self::API_TIMEOUT)
        {
            if (!class_exists('AWShipping_Api')) {
                return null;
            }
            $short = function () use ($timeout) {
                return $timeout;
            };
            add_filter('woocommerce_agenwebsite_api_timeout', $short);
            $api = new AWShipping_Api();
            remove_filter('woocommerce_agenwebsite_api_timeout', $short);

            $was_busy   = self::$busy;
            self::$busy = true;
            $response   = $api->remote_post($endpoint, array(), $body);
            self::$busy = $was_busy;

            $code = is_array($response) && isset($response['code']) ? (int) $response['code'] : 0;
            if (!is_array($response) || $code === 0 || $code >= 500) {
                return null;
            }
            return array(
                'success' => $response['status'] === 'success',
                'code'    => $code,
                'reason'  => isset($response['reason']) ? sanitize_key($response['reason']) : '',
                'message' => sanitize_text_field((string) ($response['message'] ?? '')),
                'result'  => $response['result'] ?? '',
            );
        }

        // ── recovery for keys with no saved fallback ─────────────────────────────────

        /**
         * The installed key is dead and no Free key was saved locally (Shipping trials started
         * before this release, or lost state). POST /v2/trial/fallback with the dead key returns
         * the same user's Free key when the key is an expired trial/paid key bound to this
         * domain.
         *
         * Once per expiry event, recorded per key in aw_shipping_license_recover:
         *  - 403 not_eligible / 404 no_free_key: never retried automatically for this key (the
         *    restore-steps notice stays; a new key resets it).
         *  - a 404 without `reason` (api-core without the route yet): silent, retry in a day.
         *  - outage, timeout or 429: retry in an hour (cron), never from every checkout.
         *
         * @param bool $inline True on a shopper's request: 3 s timeouts, so the failed rate call
         *                     can be retried with the recovered key right away.
         * @return string|false The installed Free key, or false.
         */
        public function recover($inline = false)
        {
            if (self::$busy || self::get_fallback()) {
                return false;
            }
            $key = function_exists('aw_shipping_license') ? (string) aw_shipping_license() : '';
            if ($key === '' || self::is_base_type(self::cached_type(get_option('aw_shipping_license', '')))) {
                return false;
            }
            $state = get_option(self::RECOVER_OPTION, array());
            if (is_array($state) && !empty($state['next_try']) && (int) $state['next_try'] > time()
                && ($state['key_hash'] ?? '') === md5($key)) {
                return false;
            }

            $retry_later = function ($delay, $reason) use ($key) {
                update_option(AWShipping_License_Fallback::RECOVER_OPTION, array(
                    'next_try' => time() + $delay,
                    'reason'   => $reason,
                    'key_hash' => md5($key),
                ), false);
            };
            // Claim the slot before calling api-core. add_option() is an INSERT on a unique
            // option_name, so of several concurrent checkouts only one gets past it; the
            // others see the claim and stay on the notice. A lock older than 2 minutes is a
            // crashed request and is taken over.
            if (!add_option(self::RECOVER_LOCK, time(), '', 'no')) {
                $locked_at = (int) get_option(self::RECOVER_LOCK, 0);
                if ($locked_at > time() - 2 * MINUTE_IN_SECONDS) {
                    return false;
                }
                update_option(self::RECOVER_LOCK, time(), false);
            }
            $retry_later(HOUR_IN_SECONDS, 'pending');
            try {
                return $this->recover_claimed($key, $inline, $retry_later);
            } finally {
                delete_option(self::RECOVER_LOCK);
            }
        }

        /**
         * recover() after the slot is claimed: the api-core calls and the key switch.
         */
        private function recover_claimed($key, $inline, $retry_later)
        {
            $timeout = $inline ? self::INLINE_TIMEOUT : self::API_TIMEOUT;
            $retry_by_cron = function () {
                if (!wp_next_scheduled(AWShipping_License_Fallback::RECOVER_HOOK)) {
                    wp_schedule_single_event(time() + HOUR_IN_SECONDS + MINUTE_IN_SECONDS, AWShipping_License_Fallback::RECOVER_HOOK);
                }
            };

            $response = self::request('trial_fallback', array('license' => $key, 'product' => 'agenwebsite-shipping'), $timeout);
            if ($response === null) {
                $retry_by_cron(); // Slow or down: notice only now, try again in an hour.
                return false;
            }

            $free_key = '';
            if ($response['success'] && is_array($response['result']) && isset($response['result']['license_key'])) {
                $free_key = trim((string) $response['result']['license_key']);
            }
            if (!$response['success'] || $free_key === '' || $free_key === $key
                || !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $free_key)) {
                if ($response['code'] === 429) {
                    $retry_later(HOUR_IN_SECONDS, 'rate_limited');
                    $retry_by_cron();
                    return false;
                }
                if ($response['reason'] !== '' && in_array($response['code'], array(403, 404), true)) {
                    // A decided refusal: never again for this key. The notice stays up.
                    update_option(self::RECOVER_OPTION, array(
                        'next_try' => self::NEVER,
                        'reason'   => $response['reason'],
                        'key_hash' => md5($key),
                    ), false);
                } else {
                    // No reason (e.g. Nest "Cannot POST" before the route ships) or a malformed
                    // answer: back off silently and ask again tomorrow.
                    $retry_later(DAY_IN_SECONDS, 'http_' . $response['code']);
                }
                // Only api-core's own no_free_key text is user-facing; never "Cannot POST".
                if ($response['reason'] === 'no_free_key' && $response['message'] !== '') {
                    $problem = get_option(self::PROBLEM_OPTION, array());
                    if (is_array($problem) && !empty($problem['at'])) {
                        $problem['api_text'] = $response['message'];
                        update_option(self::PROBLEM_OPTION, $problem, false);
                    }
                }
                return false;
            }

            // Bind and activate the Free key on this domain before switching to it: an unbound
            // key would be refused ("Domain yang Anda gunakan salah.") on the retried rate call.
            $activation = self::activate($free_key, $timeout);
            if ($activation === null && $inline) {
                $retry_later(HOUR_IN_SECONDS, 'activation_slow'); // The cron run redoes it unhurried.
                $retry_by_cron();
                return false;
            }
            if ($activation !== null && !$activation['success']) {
                $retry_later(DAY_IN_SECONDS, 'free_key_not_activated');
                return false;
            }
            $cache = ($activation !== null && is_array($activation['result']) && !empty($activation['result']['type']))
                ? $activation['result']
                : array('type' => 'free');

            $options = get_option('aw_shipping_settings', array());
            if (!is_array($options)) {
                $options = array();
            }
            $previous_cache = get_option('aw_shipping_license', '');
            // No saved fallback record here, so the dead key's cached tier is the only hint.
            $was_trial = self::cached_type($previous_cache) === 'trial';

            self::$busy = true;
            $options['license'] = $free_key;
            update_option('aw_shipping_settings', $options);
            update_option('aw_shipping_license', $cache);
            delete_option(self::PROBLEM_OPTION);
            delete_option(self::RECOVER_OPTION);
            update_option(self::REVERTED_OPTION, array(
                'at'        => time(),
                'reason'    => 'recovered',
                'to_type'   => self::cached_type($cache),
                'from_type' => self::cached_type($previous_cache),
                'was_trial' => $was_trial,
            ), false);
            self::$busy = false;

            delete_transient('aw_shipping_bundle_offer');
            if ($activation === null && !wp_next_scheduled(self::REACTIVATE_HOOK)) {
                wp_schedule_single_event(time() + 60, self::REACTIVATE_HOOK);
            }
            do_action('aw_shipping_license_reverted', 'recovered', $was_trial);

            return $free_key;
        }

        // ── notices ──────────────────────────────────────────────────────────────────

        private static function can_manage()
        {
            return current_user_can('manage_woocommerce') || current_user_can('manage_options');
        }

        public static function upgrade_url($content)
        {
            return add_query_arg(array(
                'utm_source'   => 'wp-admin',
                'utm_medium'   => 'plugin',
                'utm_campaign' => 'aw-shipping',
                'utm_content'  => sanitize_key($content),
            ), 'https://www.agenwebsite.com/pricing/');
        }

        public function render_notices()
        {
            if (!self::can_manage()) {
                return;
            }

            $reverted = get_option(self::REVERTED_OPTION, array());
            $cached_type = self::cached_type(get_option('aw_shipping_license', ''));
            $paid_now    = ($cached_type !== '' && !self::is_base_type($cached_type));
            if (!$paid_now && is_array($reverted) && !empty($reverted['at'])) {
                $this->render_reverted_notice($reverted);
            }

            $problem = get_option(self::PROBLEM_OPTION, array());
            if (is_array($problem) && !empty($problem['at']) && !$this->problem_snoozed()) {
                $this->render_problem_notice($problem);
            }
        }

        private function render_reverted_notice($reverted)
        {
            $to_label = (($reverted['to_type'] ?? 'free') === 'lite') ? 'Lite' : 'Free';
            if (!empty($reverted['was_trial'])) {
                $text = sprintf('Masa trial PRO selesai, toko kembali ke %s. Pengaturan tetap tersimpan.', $to_label);
            } else {
                $text = sprintf('Lisensi PRO AgenWebsite Shipping sudah berakhir, toko kembali ke %s. Pengaturan tetap tersimpan.', $to_label);
            }
            ?>
            <div class="notice notice-warning is-dismissible aw-license-notice" data-aw-notice="reverted">
                <p>
                    <strong>AgenWebsite Shipping:</strong>
                    <?php echo esc_html($text); ?>
                    <a href="<?php echo esc_url(self::upgrade_url('trial-ended-notice')); ?>" target="_blank" rel="noopener noreferrer">
                        <strong><?php echo esc_html('Lanjutkan PRO'); ?></strong>
                    </a>
                </p>
            </div>
            <?php
            $this->print_dismiss_script();
        }

        private function render_problem_notice($problem)
        {
            $license_tab = admin_url('admin.php?page=agenwebsite_shipping&tab=license');
            $account_url = add_query_arg(array(
                'utm_source'   => 'wp-admin',
                'utm_medium'   => 'plugin',
                'utm_campaign' => 'aw-shipping',
                'utm_content'  => 'license-expired-notice',
            ), 'https://agenwebsite.com/account');
            ?>
            <div class="notice notice-error is-dismissible aw-license-notice" data-aw-notice="problem">
                <p>
                    <strong>AgenWebsite Shipping: lisensi tidak aktif lagi.</strong>
                    <?php echo esc_html('Ongkir AgenWebsite tidak tampil di checkout sampai lisensi aktif.'); ?>
                </p>
                <p>
                    <?php
                    // Only api-core's user-facing no_free_key text may replace ours; raw server
                    // messages (expiry dates, "Cannot POST ...") are never shown to merchants.
                    echo esc_html(!empty($problem['api_text'])
                        ? $problem['api_text']
                        : 'Pasang kembali kode lisensi Free Anda (lihat di halaman Akun AgenWebsite, menu Lisensi) di pengaturan Lisensi plugin, atau lanjutkan PRO.');
                    ?>
                </p>
                <p>
                    <a href="<?php echo esc_url($license_tab); ?>" class="button button-primary"><?php echo esc_html('Buka Pengaturan Lisensi'); ?></a>
                    <a href="<?php echo esc_url($account_url); ?>" class="button" target="_blank" rel="noopener noreferrer"><?php echo esc_html('Lihat Kode Lisensi di Akun'); ?></a>
                    <a href="<?php echo esc_url(self::upgrade_url('license-expired-notice')); ?>" class="button" target="_blank" rel="noopener noreferrer"><?php echo esc_html('Lanjutkan PRO'); ?></a>
                </p>
            </div>
            <?php
            $this->print_dismiss_script();
        }

        private function problem_snoozed()
        {
            $user_id = get_current_user_id();
            if (!$user_id) {
                return false;
            }
            $until = (int) get_user_meta($user_id, self::PROBLEM_SNOOZE, true);
            return $until > time();
        }

        private function print_dismiss_script()
        {
            static $printed = false;
            if ($printed) {
                return;
            }
            $printed = true;
            $ajax_url = admin_url('admin-ajax.php');
            $nonce    = wp_create_nonce(self::DISMISS_ACTION);
            ?>
            <script>
                (function () {
                    document.addEventListener('click', function (event) {
                        var button = event.target.closest ? event.target.closest('.aw-license-notice .notice-dismiss') : null;
                        if (!button) {
                            return;
                        }
                        var notice = button.closest('.aw-license-notice');
                        var body = new FormData();
                        body.append('action', <?php echo wp_json_encode(self::DISMISS_ACTION); ?>);
                        body.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                        body.append('notice', notice ? notice.getAttribute('data-aw-notice') : '');
                        fetch(<?php echo wp_json_encode($ajax_url); ?>, { method: 'POST', credentials: 'same-origin', body: body });
                    });
                })();
            </script>
            <?php
        }

        public function ajax_dismiss()
        {
            check_ajax_referer(self::DISMISS_ACTION, 'nonce');
            if (!self::can_manage()) {
                wp_send_json_error(array('message' => 'forbidden'), 403);
            }
            $notice = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';
            if ($notice === 'reverted') {
                delete_option(self::REVERTED_OPTION);
            } elseif ($notice === 'problem') {
                // The problem is real until fixed, so it only snoozes, per user.
                update_user_meta(get_current_user_id(), self::PROBLEM_SNOOZE, time() + 3 * DAY_IN_SECONDS);
            }
            wp_send_json_success();
        }
    }

endif;
