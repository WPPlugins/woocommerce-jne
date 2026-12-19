<?php

/**
 * wordpress.org review prompt after the 10th successful resi.
 *
 * Once the store has 10 successful Generate Resi shipments
 * (AWShipping_Activation::successful_resi_count()), admins get one notice: a short thank-you,
 * a link to the woocommerce-jne review form and a secondary WhatsApp support link. Per the
 * wordpress.org plugin guidelines there is no incentive and no nagging:
 *  - "Beri ulasan" (opens the form) and "Sudah": never again;
 *  - "Nanti saja" or the notice's X: back in 14 days;
 *  - at most 2 showings in total. A showing nobody answers ends by itself after 7 days and
 *    counts as "Nanti saja", so an ignored notice cannot stay up for good.
 *
 * One review per store, so the state is store-wide (aw_shipping_review_prompt). Admins only
 * (manage_woocommerce + aw_shipping_settings_cap()), on WooCommerce screens and this plugin's
 * pages only. admin_notices never runs on the storefront or checkout, and the setup wizard
 * exits before it (its page is excluded here as well). On this plugin's own page it is a
 * popup (X, Escape or the backdrop count as "Nanti saja"); elsewhere an admin notice.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Review_Prompt')) :

    class AWShipping_Review_Prompt
    {
        const STATE_OPTION  = 'aw_shipping_review_prompt';
        const NONCE         = 'aw_shipping_review_prompt';
        const THRESHOLD     = 10;
        const MAX_SHOWINGS  = 2;
        const SNOOZE        = 1209600; // 14 days
        const SHOWING_LIFE  = 604800;  // an unanswered showing ends after 7 days
        const REVIEW_URL    = 'https://wordpress.org/support/plugin/woocommerce-jne/reviews/#new-post';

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
            add_action('admin_notices', array($this, 'render'));
            add_action('wp_ajax_aw_shipping_review_prompt', array($this, 'ajax_choice'));
        }

        // ── state ────────────────────────────────────────────────────────────────────

        /**
         * @return array {status: waiting|showing|snoozed|done, showings, shown_at,
         *                snoozed_until, done_reason, done_at}
         */
        public function state()
        {
            $state = get_option(self::STATE_OPTION, array());
            $state = is_array($state) ? $state : array();
            return array_merge(array(
                'status'        => 'waiting',
                'showings'      => 0,
                'shown_at'      => 0,
                'snoozed_until' => 0,
                'done_reason'   => '',
                'done_at'       => 0,
            ), $state);
        }

        private function save_state($state)
        {
            update_option(self::STATE_OPTION, $state, false);
        }

        public static function can_see()
        {
            $settings_cap = function_exists('aw_shipping_settings_cap') ? aw_shipping_settings_cap() : 'manage_options';
            return current_user_can('manage_woocommerce') && current_user_can($settings_cap);
        }

        /**
         * End the current showing as "later": snooze 14 days, or finish for good once the
         * last showing is used.
         */
        private function end_showing($state, $reason)
        {
            if ((int) $state['showings'] >= self::MAX_SHOWINGS) {
                $state['status']      = 'done';
                $state['done_reason'] = 'max_showings_' . $reason;
                $state['done_at']     = time();
            } else {
                $state['status']        = 'snoozed';
                $state['snoozed_until'] = time() + self::SNOOZE;
            }
            $state['shown_at'] = 0;
            return $state;
        }

        /**
         * Whether to print the notice now. Starts a showing when one is due (so it counts only
         * when actually displayed) and ends one that went unanswered for 7 days.
         */
        public function should_show()
        {
            $state = $this->state();
            if ($state['status'] === 'done') {
                return false;
            }
            $now = time();
            if ($state['status'] === 'showing') {
                if ($now - (int) $state['shown_at'] <= self::SHOWING_LIFE) {
                    return true;
                }
                $this->save_state($this->end_showing($state, 'unanswered'));
                return false;
            }
            if ((int) $state['showings'] >= self::MAX_SHOWINGS) {
                return false;
            }
            if ($state['status'] === 'snoozed' && (int) $state['snoozed_until'] > $now) {
                return false;
            }
            if (!class_exists('AWShipping_Activation') || AWShipping_Activation::successful_resi_count() < self::THRESHOLD) {
                return false;
            }
            $state['status']   = 'showing';
            $state['showings'] = (int) $state['showings'] + 1;
            $state['shown_at'] = $now;
            $this->save_state($state);
            return true;
        }

        // ── rendering ────────────────────────────────────────────────────────────────

        /**
         * WooCommerce screens and this plugin's settings page; never the setup wizard.
         */
        private static function on_allowed_screen()
        {
            if (is_network_admin()) {
                return false;
            }
            $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            if ($page === 'aw-setup') {
                return false;
            }
            if ($page === 'agenwebsite_shipping') {
                return true;
            }
            if (!function_exists('get_current_screen') || !function_exists('wc_get_screen_ids')) {
                return false;
            }
            $screen = get_current_screen();
            return $screen && in_array($screen->id, wc_get_screen_ids(), true);
        }

        public static function support_url()
        {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            $text = sprintf('Halo AgenWebsite, saya ada kendala dengan AgenWebsite Shipping di toko %s', is_string($host) ? $host : '');
            // Same WhatsApp support chat as the Generate Resi modal (aw_shipping_support_url).
            return apply_filters('aw_shipping_support_url', 'https://support.agenwebsite.com/?text=') . rawurlencode($text);
        }

        public function render()
        {
            if (!self::can_see() || wp_doing_ajax() || !self::on_allowed_screen() || !$this->should_show()) {
                return;
            }
            $nonce = wp_create_nonce(self::NONCE);
            $title = sprintf('Makasih, kak! Toko kakak sudah kirim %d resi pakai AgenWebsite Shipping.', self::THRESHOLD);
            $line  = 'Kalau plugin ini membantu, boleh minta waktunya sebentar buat kasih ulasan di WordPress.org? Ulasan kakak bantu toko lain menemukan plugin ini.';
            // This plugin's own page gets a popup; other WooCommerce screens keep the notice.
            $page  = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
            if ($page === 'agenwebsite_shipping') :
                // Same building blocks as the plugin's other settings-page popups (admin.css:
                // .aw-modal overlay, .aw-modal-content box, header/body/footer, .aw-button with
                // the #f60 primary). Only the width and the footer link are set here.
                ?>
                <div class="aw-modal aw-review-prompt aw-review-modal" role="dialog" aria-modal="true" aria-labelledby="aw-review-modal-title">
                    <div class="aw-modal-content" style="max-width:540px;">
                        <div class="aw-modal-header">
                            <h2 id="aw-review-modal-title"><?php echo esc_html('Makasih, kak!'); ?></h2>
                            <button type="button" class="aw-modal-close" data-aw-review="later" aria-label="<?php echo esc_attr('Tutup'); ?>">&times;</button>
                        </div>
                        <div class="aw-modal-body">
                            <p style="margin:0 0 8px;font-size:15px;font-weight:600;color:#1f2937;"><?php echo esc_html(sprintf('Toko kakak sudah kirim %d resi pakai AgenWebsite Shipping.', self::THRESHOLD)); ?></p>
                            <p style="margin:0;font-size:14px;line-height:1.6;color:#6b7280;"><?php echo esc_html($line); ?></p>
                        </div>
                        <div class="aw-modal-footer" style="align-items:center;flex-wrap:wrap;white-space:nowrap;">
                            <a href="<?php echo esc_url(self::support_url()); ?>" target="_blank" rel="noopener noreferrer" style="margin-right:auto;font-size:13px;color:#6b7280;"><?php echo esc_html('Ada kendala? Hubungi kami'); ?></a>
                            <button type="button" class="aw-button" data-aw-review="done"><?php echo esc_html('Sudah'); ?></button>
                            <button type="button" class="aw-button" data-aw-review="later"><?php echo esc_html('Nanti saja'); ?></button>
                            <a class="aw-button aw-button-primary" href="<?php echo esc_url(self::REVIEW_URL); ?>" target="_blank" rel="noopener noreferrer" data-aw-review="rated"><?php echo esc_html('Beri ulasan'); ?></a>
                        </div>
                    </div>
                </div>
            <?php else : ?>
                <div class="notice notice-info is-dismissible aw-review-prompt">
                    <p><strong><?php echo esc_html($title); ?></strong></p>
                    <p><?php echo esc_html($line); ?></p>
                    <p class="aw-review-prompt-actions" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                        <a class="button button-primary" href="<?php echo esc_url(self::REVIEW_URL); ?>" target="_blank" rel="noopener noreferrer" data-aw-review="rated"><?php echo esc_html('Beri ulasan'); ?></a>
                        <button type="button" class="button" data-aw-review="later"><?php echo esc_html('Nanti saja'); ?></button>
                        <button type="button" class="button button-link" data-aw-review="done"><?php echo esc_html('Sudah'); ?></button>
                        <a href="<?php echo esc_url(self::support_url()); ?>" target="_blank" rel="noopener noreferrer" style="margin-left:auto;"><?php echo esc_html('Ada kendala? Hubungi kami'); ?></a>
                    </p>
                </div>
            <?php endif; ?>
            <script>
                (function () {
                    function send(choice) {
                        var body = new FormData();
                        body.append('action', 'aw_shipping_review_prompt');
                        body.append('nonce', <?php echo wp_json_encode($nonce); ?>);
                        body.append('choice', choice);
                        fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, { method: 'POST', credentials: 'same-origin', body: body });
                    }
                    // Popup: Escape or a click on the dark backdrop counts as "Nanti saja".
                    document.addEventListener('keydown', function (event) {
                        var modal = document.querySelector('.aw-review-modal');
                        if (modal && (event.key === 'Escape' || event.key === 'Esc')) {
                            send('later');
                            modal.parentNode.removeChild(modal);
                        }
                    });
                    document.addEventListener('click', function (event) {
                        if (!event.target.closest) {
                            return;
                        }
                        var notice = event.target.closest('.aw-review-prompt');
                        if (!notice) {
                            return;
                        }
                        if (event.target.closest('.notice-dismiss')) {
                            send('later');
                            return;
                        }
                        if (event.target === notice && notice.classList.contains('aw-review-modal')) {
                            send('later');
                            notice.parentNode.removeChild(notice);
                            return;
                        }
                        var button = event.target.closest('[data-aw-review]');
                        if (!button) {
                            return;
                        }
                        if (button.tagName !== 'A') {
                            event.preventDefault();
                        }
                        send(button.getAttribute('data-aw-review'));
                        notice.parentNode.removeChild(notice);
                    });
                })();
            </script>
            <?php
        }

        // ── AJAX ─────────────────────────────────────────────────────────────────────

        /**
         * choice=rated|done → never again; choice=later → 14 days (or done after showing 2).
         */
        public function ajax_choice()
        {
            check_ajax_referer(self::NONCE, 'nonce');
            if (!self::can_see()) {
                wp_send_json_error(array('message' => 'forbidden'), 403);
            }
            $choice = isset($_POST['choice']) ? sanitize_key(wp_unslash($_POST['choice'])) : '';
            if (!in_array($choice, array('rated', 'done', 'later'), true)) {
                wp_send_json_error(array('message' => 'invalid choice'), 400);
            }

            $state = $this->state();
            if ($state['status'] === 'showing') {
                if ($choice === 'later') {
                    $state = $this->end_showing($state, 'later');
                } else {
                    $state['status']      = 'done';
                    $state['done_reason'] = $choice;
                    $state['done_at']     = time();
                    $state['shown_at']    = 0;
                }
                $this->save_state($state);
            } elseif ($state['status'] !== 'done' && $choice !== 'later') {
                // A second tab answering after the first: a final answer still wins.
                $state['status']      = 'done';
                $state['done_reason'] = $choice;
                $state['done_at']     = time();
                $this->save_state($state);
            }

            wp_send_json_success(array(
                'status'        => $state['status'],
                'showings'      => (int) $state['showings'],
                'snoozed_until' => (int) $state['snoozed_until'],
            ));
        }
    }

endif;
