<?php

/**
 * Pengiriman Massal - bulk Generate Resi from the WooCommerce orders list.
 *
 * Hooks only into AWShipping_Fulfillment_Orders' companion seams
 * (aw_shipping_fulfillment_orders_enqueue / aw_shipping_fulfillment_modals), so it
 * inherits every gate that class has - most importantly the
 * `enable_order_list_fulfillment` setting: when Generate Resi is switched off,
 * those seams never fire and the button, script and modal are simply absent.
 * It narrows their screen gate to the orders list (is_orders_list_screen()):
 * the HPOS order edit screen shares the list's hook and screen id.
 *
 * There is deliberately no batch AJAX endpoint. The browser drives the existing
 * per-order actions (preview, rates, pickup times, create shipment), because
 * companions arm per-order state on those action names - multi-warehouse sets
 * the order's own warehouse as shipper from $_POST['order_id']. Bulk requests
 * carry `aw_bulk=1`, which switches on the two filters below and nothing else.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('AWShipping_Fulfillment_Bulk')):

    class AWShipping_Fulfillment_Bulk
    {
        /**
         * WooCommerce statuses that are never shipped in bulk. Defensive only:
         * which statuses may get a resi at all is the Syarat Generate Resi setting
         * (aw_shipping_can_generate_resi()), and the preview refuses the others
         * before this class sees them.
         *
         * @var string[]
         */
        protected $blocked_statuses = array('cancelled', 'refunded', 'failed', 'checkout-draft', 'trash');

        /**
         * Statuses flagged with an info note in the summary (maybe not paid yet),
         * when the merchant has made them eligible for Generate Resi. They do not
         * require confirmation - only a service/price mismatch does.
         *
         * @var string[]
         */
        protected $warn_statuses = array('pending', 'on-hold');

        public function __construct()
        {
            add_action('aw_shipping_fulfillment_orders_enqueue', array($this, 'enqueue_assets'), 10, 1);
            add_action('aw_shipping_fulfillment_modals', array($this, 'render_modal'), 10, 1);

            add_filter('aw_shipping_order_preview_data', array($this, 'add_preview_data'), 20, 2);
            add_filter('aw_shipping_get_rates_response', array($this, 'annotate_rates'), 20, 2);
        }

        /**
         * Same capability as the Generate Resi button and the fulfillment AJAX
         * handlers, so a remapped aw_shipping_fulfillment_cap gives a role both or
         * neither. Works for every integrator: without a payment section (Everpro)
         * the JS drops the AgenWebsite balance and bills through the integrator,
         * like the single modal.
         *
         * @return bool
         */
        protected function is_available()
        {
            return current_user_can(aw_shipping_fulfillment_cap());
        }

        /**
         * Is this the orders LIST screen? The seams also fire on the HPOS single
         * order screen (admin.php?page=wc-orders&action=edit|new), which shares the
         * list's hook suffix and screen id, and the button does nothing there.
         * Same rule WooCommerce uses to tell the two apart: the `action` parameter.
         *
         * @return bool
         */
        protected function is_orders_list_screen()
        {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if (!$screen) {
                return false;
            }

            // Legacy (posts) storage: edit.php?post_type=shop_order. The single order
            // screens (post.php / post-new.php) have the screen id `shop_order`.
            if ($screen->id === 'edit-shop_order') {
                return true;
            }

            if ($screen->id !== 'woocommerce_page_wc-orders') {
                return false;
            }

            $action = isset($_GET['action']) && is_string($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
            if ($action === 'edit' || $action === 'new') {
                return false;
            }

            // A single order id (the list itself only ever sends the id[] checkboxes)
            return !isset($_GET['id']) || is_array($_GET['id']) || $_GET['id'] === '';
        }

        /**
         * Is the current AJAX request one of Pengiriman Massal's?
         *
         * @return bool
         */
        protected function is_bulk_request()
        {
            return wp_doing_ajax() && !empty($_POST['aw_bulk']);
        }

        /**
         * Simulated processing for QA: no create-shipment call, no balance spent.
         * Quotes, rates and pickup times stay real (they are read-only).
         *
         * @return bool
         */
        protected function is_dry_run()
        {
            if (defined('AW_SHIPPING_BULK_DRY_RUN') && AW_SHIPPING_BULK_DRY_RUN) {
                return true;
            }

            return isset($_GET['aw_bulk_dry_run']) && current_user_can(aw_shipping_settings_cap());
        }

        /**
         * Enqueue the bulk script + styles on the orders list (never on an order's
         * edit screen).
         *
         * @param string $hook
         */
        public function enqueue_assets($hook)
        {
            if (!$this->is_available() || !$this->is_orders_list_screen()) {
                return;
            }

            wp_enqueue_style(
                'aw-fulfillment-bulk',
                aw_shipping_plugin_url() . '/assets/css/fulfillment-bulk.css',
                array('aw-fulfillment-orders'),
                aw_shipping_asset_version('assets/css/fulfillment-bulk.css')
            );

            wp_enqueue_script(
                'aw-fulfillment-bulk',
                aw_shipping_plugin_url() . '/assets/js/fulfillment-bulk.js',
                array('jquery', 'aw-fulfillment-orders'),
                aw_shipping_asset_version('assets/js/fulfillment-bulk.js'),
                true
            );

            wp_localize_script('aw-fulfillment-bulk', 'awFulfillmentBulk', array(
                'max_orders' => max(1, (int) apply_filters('aw_shipping_bulk_max_orders', 50)),
                'quote_concurrency' => max(1, (int) apply_filters('aw_shipping_bulk_quote_concurrency', 5)),
                'create_concurrency' => max(1, (int) apply_filters('aw_shipping_bulk_create_concurrency', 3)),
                'pickup_lead_hours' => max(0, (float) apply_filters('aw_shipping_bulk_pickup_lead_hours', 2)),
                'can_topup' => current_user_can(aw_shipping_settings_cap()),
                'topup_url' => admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'),
                'dry_run' => $this->is_dry_run(),
                /**
                 * One line shown in the cost summary when the integrator bills the
                 * merchant itself (no AgenWebsite balance), e.g. Everpro.
                 *
                 * @param string $note
                 */
                'billing_note' => (string) apply_filters('aw_shipping_bulk_billing_note', ''),
                'i18n' => $this->get_i18n(),
            ));
        }

        /**
         * Print the bulk modals: the single-order modals' screen gate, narrowed to
         * the orders list.
         *
         * @param array $features Integrator feature flags
         */
        public function render_modal($features)
        {
            if (!$this->is_available() || !$this->is_orders_list_screen()) {
                return;
            }

            include aw_shipping_plugin_path() . '/views/modals/bulk-shipping-modal.php';
        }

        /**
         * Add the `bulk` block to the preview payload of a bulk request: order
         * status, what the customer chose and paid at checkout, and whether the
         * order can be shipped in bulk at all.
         *
         * @param array    $data
         * @param WC_Order $order
         * @return array
         */
        public function add_preview_data($data, $order)
        {
            if (!$this->is_bulk_request() || !$order instanceof WC_Order) {
                return $data;
            }

            $status = $order->get_status();
            $customer = AWShipping_Rate_Matcher::get_customer_selection($order);
            $is_instant = AWShipping_Rate_Matcher::is_instant_service($customer['service_id'], $customer['courier']);

            $status_flag = '';
            $block_reason = '';

            if (in_array($status, $this->blocked_statuses, true)) {
                $status_flag = 'blocked';
                $block_reason = sprintf(
                    /* translators: %s: order status label */
                    __('Status pesanan %s', 'agenwebsite-shipping'),
                    wc_get_order_status_name($status)
                );
            } elseif (($legacy_awb = (string) $order->get_meta('_woocommerce_agenwebsite_tracking_number', true)) !== '') {
                // A resi recorded outside fulfillment: typed in the tracking meta box,
                // or booked by the old standalone Everpro flow. The preview only knows
                // the _aw_fulfillment_* keys, so bulk checks the shared key itself.
                $status_flag = 'blocked';
                $block_reason = sprintf(
                    /* translators: %s: tracking number */
                    __('Sudah punya resi: %s', 'agenwebsite-shipping'),
                    $legacy_awb
                );
            } elseif (strtoupper((string) $order->get_meta('_aw_fulfillment_status', true)) === 'PENDING_PAYMENT') {
                // The preview lets an unexpired Pay Now order through (the single
                // modal is never opened for it); in bulk it is already taken.
                $status_flag = 'blocked';
                $block_reason = __('Resi menunggu pembayaran (Pay Now)', 'agenwebsite-shipping');
            } elseif ($is_instant) {
                $status_flag = 'blocked';
                $block_reason = __('Kurir instan - proses satuan lewat Generate Resi', 'agenwebsite-shipping');
            } elseif (isset($data['receiver']['district']) && $data['receiver']['district'] === '') {
                // Kecamatan unknown (see get_receiver_data()): create would refuse it
                $status_flag = 'blocked';
                $block_reason = __('Kecamatan penerima kosong - lengkapi lewat Generate Resi', 'agenwebsite-shipping');
            } elseif (in_array($status, $this->warn_statuses, true)) {
                $status_flag = 'warn';
            }

            $data['bulk'] = array(
                'wc_status' => $status,
                'payment_method' => (string) $order->get_payment_method(),
                'payment_method_title' => wp_strip_all_tags((string) $order->get_payment_method_title()),
                // COD for integrators with a COD toggle (Everpro); same rule as the single modal
                'is_cod' => aw_shipping_order_is_cod($order),
                'wc_status_label' => wc_get_order_status_name($status),
                'status_flag' => $status_flag,
                'block_reason' => $block_reason,
                'is_instant' => $is_instant,
                'customer' => array(
                    'courier' => $customer['courier'],
                    'service_id' => $customer['service_id'],
                    'label' => wp_strip_all_tags($customer['label']),
                    'paid_price' => $customer['paid_price'],
                    'reference_price' => $customer['reference_price'],
                    'has_subsidy' => $customer['has_subsidy'],
                ),
            );

            return $data;
        }

        /**
         * Stamp every rate of a bulk request with whether it is an instant courier.
         * `aw_match_score` is already on every rate (ajax_get_rates()).
         *
         * @param array    $rates
         * @param WC_Order $order
         * @return array
         */
        public function annotate_rates($rates, $order)
        {
            if (!$this->is_bulk_request() || !is_array($rates) || !$order instanceof WC_Order) {
                return $rates;
            }

            foreach ($rates as $index => $rate) {
                if (!is_array($rate)) {
                    continue;
                }
                $rates[$index]['aw_is_instant'] = AWShipping_Rate_Matcher::is_instant_rate($rate);
            }

            return $rates;
        }

        /**
         * UI strings (Indonesian is the primary locale).
         *
         * @return array
         */
        protected function get_i18n()
        {
            return array(
                'button' => __('Pengiriman Massal', 'agenwebsite-shipping'),
                'select_title' => __('Pilih pesanan dulu', 'agenwebsite-shipping'),
                'select_text' => __('Centang pesanan yang ingin dikirim di daftar pesanan, lalu klik Pengiriman Massal.', 'agenwebsite-shipping'),
                'limit_title' => __('Terlalu banyak pesanan', 'agenwebsite-shipping'),
                /* translators: 1: max orders, 2: selected orders */
                'limit_text' => __('Maksimal %1$s pesanan per proses. Anda memilih %2$s pesanan - kurangi pilihan lalu coba lagi.', 'agenwebsite-shipping'),
                'checking' => __('Memeriksa...', 'agenwebsite-shipping'),
                /* translators: %s: number of orders */
                'orders_selected' => __('%s pesanan dipilih', 'agenwebsite-shipping'),
                'not_eligible' => __('Fitur fulfillment belum dapat digunakan.', 'agenwebsite-shipping'),
                'connection_error' => __('Gagal terhubung dengan server. Periksa koneksi internet Anda, lalu coba lagi.', 'agenwebsite-shipping'),

                // Summary rows
                'checkout' => __('Checkout', 'agenwebsite-shipping'),
                'resi' => __('Resi', 'agenwebsite-shipping'),
                'items' => __('item', 'agenwebsite-shipping'),
                'free_shipping' => __('Gratis Ongkir', 'agenwebsite-shipping'),
                'subsidy' => __('subsidi', 'agenwebsite-shipping'),
                'insured' => __('Diasuransikan (dibeli customer saat checkout)', 'agenwebsite-shipping'),
                /* translators: %s: amount */
                'saving' => __('Hemat %s', 'agenwebsite-shipping'),
                /* translators: %s: amount */
                'more_expensive' => __('+%s dari ongkir checkout', 'agenwebsite-shipping'),
                /* translators: 1: customer service, 2: chosen service */
                'service_changed' => __('Layanan berbeda: %1$s → %2$s', 'agenwebsite-shipping'),
                'service_unknown' => __('Layanan checkout tidak dikenali', 'agenwebsite-shipping'),
                /* translators: %s: order status */
                'status_warn' => __('Status: %s', 'agenwebsite-shipping'),
                'change_service' => __('Ganti layanan', 'agenwebsite-shipping'),
                'confirm' => __('Konfirmasi', 'agenwebsite-shipping'),
                'confirmed' => __('Dikonfirmasi', 'agenwebsite-shipping'),
                'exclude' => __('Keluarkan', 'agenwebsite-shipping'),
                'retry' => __('Coba lagi', 'agenwebsite-shipping'),
                'no_rates' => __('Tidak ada layanan pengiriman untuk rute ini', 'agenwebsite-shipping'),
                'loading_rates' => __('Mengecek tarif...', 'agenwebsite-shipping'),
                'needs_review' => __('perlu dicek', 'agenwebsite-shipping'),
                'confirm_all' => __('Konfirmasi semua', 'agenwebsite-shipping'),
                'exclude_all' => __('Keluarkan semua', 'agenwebsite-shipping'),
                /* translators: %s: count */
                'excluded_count' => __('%s pesanan dikeluarkan', 'agenwebsite-shipping'),
                'undo' => __('Batalkan', 'agenwebsite-shipping'),
                'count_ok' => __('sesuai', 'agenwebsite-shipping'),
                'count_red' => __('perlu dicek', 'agenwebsite-shipping'),
                'count_blocked' => __('dilewati', 'agenwebsite-shipping'),
                'empty_list' => __('Tidak ada pesanan yang bisa diproses.', 'agenwebsite-shipping'),

                // Pickup
                'pickup' => __('Pickup', 'agenwebsite-shipping'),
                /* translators: %s: hours */
                'pickup_hint' => __('Pilih tanggal & jam pickup di tiap pesanan. Paling cepat %s jam dari sekarang.', 'agenwebsite-shipping'),
                'loading_pickup' => __('Memuat jadwal pickup...', 'agenwebsite-shipping'),
                /* translators: %s: hours */
                'no_pickup_slot' => __('Tidak ada jadwal pickup (paling cepat %s jam dari sekarang).', 'agenwebsite-shipping'),
                'pickup_failed' => __('Gagal memuat jadwal pickup.', 'agenwebsite-shipping'),
                'pickup_date' => __('Tanggal pickup', 'agenwebsite-shipping'),
                'pickup_time' => __('Jam pickup', 'agenwebsite-shipping'),
                'default_slot' => __('Jadwal standar - kurir belum mengirim jadwal pickup.', 'agenwebsite-shipping'),
                'slot_expired' => __('Jadwal pickup beberapa pesanan sudah terlalu dekat dan dipilih ulang. Periksa, lalu klik Proses lagi.', 'agenwebsite-shipping'),
                'dropoff_info' => __('Antar semua paket ke agen/counter kurir terdekat. Resi tetap dibuat otomatis.', 'agenwebsite-shipping'),
                'today' => __('Hari ini', 'agenwebsite-shipping'),
                'tomorrow' => __('Besok', 'agenwebsite-shipping'),
                'days' => array(
                    __('Min', 'agenwebsite-shipping'),
                    __('Sen', 'agenwebsite-shipping'),
                    __('Sel', 'agenwebsite-shipping'),
                    __('Rab', 'agenwebsite-shipping'),
                    __('Kam', 'agenwebsite-shipping'),
                    __('Jum', 'agenwebsite-shipping'),
                    __('Sab', 'agenwebsite-shipping'),
                ),
                'months' => array(
                    __('Jan', 'agenwebsite-shipping'),
                    __('Feb', 'agenwebsite-shipping'),
                    __('Mar', 'agenwebsite-shipping'),
                    __('Apr', 'agenwebsite-shipping'),
                    __('Mei', 'agenwebsite-shipping'),
                    __('Jun', 'agenwebsite-shipping'),
                    __('Jul', 'agenwebsite-shipping'),
                    __('Agu', 'agenwebsite-shipping'),
                    __('Sep', 'agenwebsite-shipping'),
                    __('Okt', 'agenwebsite-shipping'),
                    __('Nov', 'agenwebsite-shipping'),
                    __('Des', 'agenwebsite-shipping'),
                ),

                // Balance
                'balance' => __('Saldo tersedia', 'agenwebsite-shipping'),
                /* translators: %s: count */
                'shipping_total' => __('Ongkir (%s paket)', 'agenwebsite-shipping'),
                'insurance' => __('Asuransi', 'agenwebsite-shipping'),
                'admin_fee' => __('Biaya admin (10%)', 'agenwebsite-shipping'),
                'total_cut' => __('Total dipotong', 'agenwebsite-shipping'),
                'remaining' => __('Sisa saldo', 'agenwebsite-shipping'),
                /* translators: %s: amount */
                'shortage' => __('Saldo kurang %s', 'agenwebsite-shipping'),
                'negative_balance' => __('Saldo Anda minus. Lunasi tagihan dengan top up sebelum membuat resi.', 'agenwebsite-shipping'),
                'topup' => __('Top Up Saldo', 'agenwebsite-shipping'),
                'refresh' => __('Muat ulang saldo', 'agenwebsite-shipping'),
                'balance_error' => __('Gagal memuat saldo.', 'agenwebsite-shipping'),
                'topup_ask_owner' => __('Minta pemilik toko untuk top up saldo.', 'agenwebsite-shipping'),

                // Footer / process
                /* translators: 1: count, 2: amount */
                'process' => __('Proses %1$s Pesanan · %2$s', 'agenwebsite-shipping'),
                'process_short' => __('Proses Pesanan', 'agenwebsite-shipping'),
                'footer_loading' => __('Menunggu pengecekan tarif selesai...', 'agenwebsite-shipping'),
                'footer_review' => __('Konfirmasi atau keluarkan pesanan yang ditandai merah.', 'agenwebsite-shipping'),
                'footer_pickup' => __('Pilih jadwal pickup untuk semua pesanan.', 'agenwebsite-shipping'),
                'footer_balance' => __('Saldo tidak cukup untuk semua pesanan.', 'agenwebsite-shipping'),
                'footer_ready' => __('Semua siap diproses.', 'agenwebsite-shipping'),
                'processing_title' => __('Memproses Pengiriman Massal', 'agenwebsite-shipping'),
                'processing_footer' => __('Jangan tutup halaman ini sampai proses selesai.', 'agenwebsite-shipping'),

                // Integrators that bill the merchant themselves (no AgenWebsite balance)
                'cost_summary' => __('Ringkasan Biaya', 'agenwebsite-shipping'),
                'balance_title' => __('Saldo & Biaya', 'agenwebsite-shipping'),
                'total_shipping' => __('Total ongkir', 'agenwebsite-shipping'),
                'processed_total' => __('Total ongkir diproses', 'agenwebsite-shipping'),
                /* translators: %s: count */
                'created_count' => __('%s resi dibuat', 'agenwebsite-shipping'),
                'cod' => __('COD', 'agenwebsite-shipping'),
                'non_cod' => __('Non-COD', 'agenwebsite-shipping'),
                'cod_toggle_hint' => __('Klik untuk ubah COD / Non-COD', 'agenwebsite-shipping'),
                /* translators: %s: count */
                'cod_total' => __('Nilai COD (%s paket)', 'agenwebsite-shipping'),
                /* translators: %s: amount */
                'cashback' => __('Cashback %s', 'agenwebsite-shipping'),
                'cashback_total' => __('Cashback (estimasi)', 'agenwebsite-shipping'),
                'wallet_label' => __('Saldo AgenWebsite', 'agenwebsite-shipping'),
                'status_texts' => array(
                    __('Menghubungi kurir...', 'agenwebsite-shipping'),
                    __('Memotong saldo...', 'agenwebsite-shipping'),
                    __('Membuat resi...', 'agenwebsite-shipping'),
                    __('Menjadwalkan penjemputan...', 'agenwebsite-shipping'),
                    __('Menyiapkan label pengiriman...', 'agenwebsite-shipping'),
                    __('Hampir selesai...', 'agenwebsite-shipping'),
                ),
                'tips' => array(
                    __('Tips: siapkan paket sesuai urutan pesanan agar kurir cepat menjemput.', 'agenwebsite-shipping'),
                    __('Tips: cetak packing slip massal dari Bulk actions setelah resi terbit.', 'agenwebsite-shipping'),
                    __('Tips: resi dari kurir biasanya terbit dalam beberapa menit.', 'agenwebsite-shipping'),
                    __('Jangan tutup halaman ini sampai proses selesai.', 'agenwebsite-shipping'),
                ),
                /* translators: 1: done, 2: total */
                'progress' => __('%1$s / %2$s pesanan', 'agenwebsite-shipping'),
                'queued' => __('Menunggu giliran', 'agenwebsite-shipping'),
                'in_progress' => __('Membuat resi...', 'agenwebsite-shipping'),
                'retrying' => __('Mencoba ulang...', 'agenwebsite-shipping'),
                'requoting' => __('Tarif kedaluwarsa, cek ulang...', 'agenwebsite-shipping'),
                'waiting_awb' => __('Menunggu resi dari kurir', 'agenwebsite-shipping'),
                'already_processed' => __('Sudah diproses sebelumnya', 'agenwebsite-shipping'),
                'price_changed' => __('Tarif berubah, proses ulang pesanan ini', 'agenwebsite-shipping'),
                'stopped' => __('Dibatalkan - saldo tidak cukup', 'agenwebsite-shipping'),
                'stopped_generic' => __('Dibatalkan', 'agenwebsite-shipping'),
                'timeout' => __('Waktu habis - cek kolom Resi setelah halaman dimuat ulang', 'agenwebsite-shipping'),
                'leave_warning' => __('Pengiriman massal masih berjalan. Yakin ingin meninggalkan halaman?', 'agenwebsite-shipping'),
                'done_title' => __('Pengiriman massal selesai', 'agenwebsite-shipping'),
                'done_partial_title' => __('Pengiriman massal selesai sebagian', 'agenwebsite-shipping'),
                'done_failed_title' => __('Pengiriman massal gagal', 'agenwebsite-shipping'),
                'success_count' => __('berhasil', 'agenwebsite-shipping'),
                'failed_count' => __('gagal', 'agenwebsite-shipping'),
                'skipped_count' => __('dilewati', 'agenwebsite-shipping'),
                'total_deducted' => __('Saldo terpotong', 'agenwebsite-shipping'),
                /* translators: %s: count */
                'retry_failed' => __('Coba lagi yang gagal (%s)', 'agenwebsite-shipping'),
                'dry_run' => __('MODE SIMULASI - resi tidak dibuat dan saldo tidak dipotong', 'agenwebsite-shipping'),
            );
        }
    }

endif;

// Instantiate the class
new AWShipping_Fulfillment_Bulk();
