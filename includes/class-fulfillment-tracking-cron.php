<?php
/**
 * Fulfillment Tracking Refresh Cron
 *
 * Hourly WP-Cron that pulls the latest courier tracking status for every shipped
 * fulfillment order that still has an AWB and a non-terminal status, persisting the
 * status / last message / timestamp shown in the "Resi" order-list column and running
 * the shared delivered-completion path (WC status transition + note).
 *
 * Mirrors api-core's tracking-scheduler::refreshTrackingStatuses (@Cron('0 * * * *')),
 * so the plugin no longer depends solely on api-core pushing status-update callbacks.
 *
 * @package AgenWebsite Shipping
 * @since 2.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Tracking_Cron')):

    class AWShipping_Fulfillment_Tracking_Cron
    {
        /**
         * Cron hook name.
         */
        const CRON_HOOK = 'aw_fulfillment_refresh_tracking';

        /**
         * Max orders refreshed per hourly run. Large stores round-robin across runs
         * (oldest-checked first), so no shipment is starved.
         */
        const BATCH_LIMIT = 30;

        /**
         * Minimum seconds between polls of the same order (55 minutes).
         */
        const MIN_INTERVAL = 3300;

        /**
         * Per-request API timeout (seconds) while the cron runs, so one slow AWB cannot
         * stall the whole batch (the default is 300s).
         */
        const API_TIMEOUT = 30;

        /**
         * Normal look-back window (days) for orders eligible for a tracking refresh.
         */
        const LOOKBACK_DAYS = 90;

        /**
         * Look-back window (days) used ONLY on the first run after (re)activation, so a
         * fresh install does not backfill a large pile of old, already-delivered orders.
         */
        const INITIAL_LOOKBACK_DAYS = 15;

        /**
         * Option flag marking that the initial (post-activation) run has happened.
         * Cleared on deactivation so re-activating starts fresh at the 15-day window.
         */
        const FIRST_RUN_OPTION = 'aw_fulfillment_tracking_first_run_done';

        /**
         * Option storing the last execution { time, processed, trigger } for the
         * settings "Last executed" display.
         */
        const LAST_RUN_OPTION = 'aw_fulfillment_tracking_last_run';

        public function __construct()
        {
            add_action(self::CRON_HOOK, array($this, 'run'));

            // Keep the schedule in step with the on/off setting.
            add_action('init', array($this, 'maybe_schedule'));

            // "Execute Now" button on the settings page.
            add_action('wp_ajax_aw_fulfillment_run_tracking_now', array($this, 'ajax_run_now'));
        }

        /**
         * Whether the hourly auto-refresh is enabled (default on).
         *
         * @return bool
         */
        public static function is_enabled()
        {
            $settings = aw_shipping_options();
            return ($settings['enable_tracking_auto_refresh'] ?? 'yes') !== 'no';
        }

        /**
         * Schedule (or unschedule) the hourly event to match the setting.
         */
        public function maybe_schedule()
        {
            $scheduled = wp_next_scheduled(self::CRON_HOOK);

            if (self::is_enabled()) {
                if (!$scheduled) {
                    wp_schedule_event(time() + 60, 'hourly', self::CRON_HOOK);
                }
            } elseif ($scheduled) {
                wp_unschedule_event($scheduled, self::CRON_HOOK);
            }
        }

        /**
         * Refresh a batch of active shipments.
         *
         * @param bool $force When true (manual "Execute Now"), ignore the enabled toggle
         *                     and the per-order throttle so the run always does work.
         * @return int Number of orders processed.
         */
        public function run($force = false)
        {
            if (!function_exists('aw_shipping_refresh_order_tracking')) {
                return 0;
            }
            if (!$force && !self::is_enabled()) {
                return 0;
            }

            // Read eligibility using the current look-back window (15 days on the first
            // post-activation run, LOOKBACK_DAYS thereafter). A forced run ignores throttle.
            $orders = $this->get_eligible_orders($force);

            // Consume the initial run so subsequent runs widen to the full window.
            if (!get_option(self::FIRST_RUN_OPTION)) {
                update_option(self::FIRST_RUN_OPTION, time());
            }

            $processed = 0;

            if (!empty($orders)) {
                // Cap the per-call API timeout for the duration of this run only.
                $cap_timeout = array($this, 'cap_api_timeout');
                add_filter('woocommerce_agenwebsite_api_timeout', $cap_timeout);

                foreach ($orders as $order) {
                    try {
                        aw_shipping_refresh_order_tracking($order, true, $force ? 'manual' : 'cron');
                        $processed++;
                    } catch (\Throwable $e) {
                        // Never let one bad order abort the batch.
                        if (defined('WP_DEBUG') && WP_DEBUG) {
                            error_log('[aw-shipping] tracking cron error on order ' . $order->get_id() . ': ' . $e->getMessage());
                        }
                    }
                }

                remove_filter('woocommerce_agenwebsite_api_timeout', $cap_timeout);
            }

            // Record this execution for the settings "Last executed" display.
            update_option(self::LAST_RUN_OPTION, array(
                'time'      => time(),
                'processed' => $processed,
                'trigger'   => $force ? 'manual' : 'cron',
            ));

            return $processed;
        }

        /**
         * AJAX: run the tracking refresh immediately ("Execute Now" button).
         */
        public function ajax_run_now()
        {
            if (!check_ajax_referer('aw_fulfillment_tracking_now', 'nonce', false)) {
                wp_send_json_error(array('message' => __('Verifikasi keamanan gagal.', 'agenwebsite-shipping')));
            }

            $cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            if (!current_user_can($cap)) {
                wp_send_json_error(array('message' => __('Anda tidak memiliki izin untuk melakukan aksi ini.', 'agenwebsite-shipping')));
            }

            $processed = $this->run(true);

            wp_send_json_success(array(
                'processed' => $processed,
                'last_run'  => self::last_run_text(),
                /* translators: %d: number of orders refreshed */
                'message'   => sprintf(__('Selesai. %d pesanan diperbarui.', 'agenwebsite-shipping'), $processed),
            ));
        }

        /**
         * Human-readable summary of the last execution, for the settings display.
         *
         * @return string
         */
        public static function last_run_text()
        {
            $last = get_option(self::LAST_RUN_OPTION);

            if (empty($last) || empty($last['time'])) {
                return __('Belum pernah dijalankan', 'agenwebsite-shipping');
            }

            $ts = (int) $last['time'];
            $absolute = function_exists('wp_date') ? wp_date('d M Y, H:i', $ts) : date_i18n('d M Y, H:i', $ts);
            $relative = human_time_diff($ts, time());
            $processed = isset($last['processed']) ? (int) $last['processed'] : 0;
            $trigger = (isset($last['trigger']) && $last['trigger'] === 'manual')
                ? __('manual', 'agenwebsite-shipping')
                : __('otomatis', 'agenwebsite-shipping');

            return sprintf(
                /* translators: 1: datetime, 2: relative time, 3: processed count, 4: trigger type */
                __('%1$s (%2$s lalu) — %3$d pesanan diperbarui (%4$s)', 'agenwebsite-shipping'),
                $absolute,
                $relative,
                $processed,
                $trigger
            );
        }

        /**
         * Filter callback: clamp the API timeout during cron runs.
         *
         * @param int $timeout
         * @return int
         */
        public function cap_api_timeout($timeout)
        {
            return min((int) $timeout, self::API_TIMEOUT);
        }

        /**
         * Look-back window (days) for the current run: the shorter INITIAL_LOOKBACK_DAYS
         * on the first run after (re)activation, then the full LOOKBACK_DAYS.
         *
         * @return int
         */
        private function get_lookback_days()
        {
            return get_option(self::FIRST_RUN_OPTION) ? self::LOOKBACK_DAYS : self::INITIAL_LOOKBACK_DAYS;
        }

        /**
         * Query shipped orders that still need a tracking refresh.
         *
         * Selects recent orders (see get_lookback_days) with a non-empty AWB, then filters
         * in PHP to those NOT in a terminal courier status and not polled within
         * MIN_INTERVAL, capping the batch to BATCH_LIMIT ordered oldest-checked first.
         *
         * @param bool $ignore_throttle When true, include orders regardless of when they
         *                              were last polled (used by the manual "Execute Now").
         * @return WC_Order[]
         */
        private function get_eligible_orders($ignore_throttle = false)
        {
            $candidates = wc_get_orders(array(
                'limit'        => 200,
                'orderby'      => 'date',
                'order'        => 'DESC',
                'date_created' => '>' . (time() - $this->get_lookback_days() * DAY_IN_SECONDS),
                'meta_key'     => '_aw_fulfillment_tracking_number',
                'meta_value'   => '',
                'meta_compare' => '!=',
                'return'       => 'objects',
            ));

            if (empty($candidates)) {
                return array();
            }

            $now = time();
            $eligible = array();

            foreach ($candidates as $order) {
                if (!($order instanceof WC_Order)) {
                    continue;
                }

                // Custom / manually-entered couriers have no API tracking — never poll.
                if ($order->get_meta('_aw_fulfillment_untrackable', true) === 'yes') {
                    continue;
                }

                // Skip terminal statuses - nothing more to track.
                $status = $order->get_meta('_aw_fulfillment_tracking_status', true);
                if (!empty($status) && aw_shipping_is_terminal_tracking_status($status)) {
                    continue;
                }

                // Throttle: skip orders polled within the last MIN_INTERVAL
                // (bypassed by the manual "Execute Now" run).
                $checked_at = (int) $order->get_meta('_aw_fulfillment_tracking_checked_at', true);
                if (!$ignore_throttle && $checked_at && ($now - $checked_at) < self::MIN_INTERVAL) {
                    continue;
                }

                $eligible[] = array(
                    'order'      => $order,
                    'checked_at' => $checked_at,
                );
            }

            // Oldest-checked first (never-checked = 0 sorts to the front).
            usort($eligible, function ($a, $b) {
                if ($a['checked_at'] == $b['checked_at']) {
                    return 0;
                }
                return ($a['checked_at'] < $b['checked_at']) ? -1 : 1;
            });

            $eligible = array_slice($eligible, 0, self::BATCH_LIMIT);

            return array_map(function ($row) {
                return $row['order'];
            }, $eligible);
        }
    }

    new AWShipping_Fulfillment_Tracking_Cron();

endif;
