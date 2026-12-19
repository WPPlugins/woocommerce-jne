<?php
/**
 * Quick Rate Modal - Select shipping rate and create AWB
 * Beautiful minimalist design following everpro pattern
 *
 * @var bool   $is_free            Whether the license is free
 * @var string $last_shipment_type Last configured shipment type (PICKUP / DROP)
 */
if (!defined('ABSPATH')) {
    exit;
}

$last_shipment_type = (isset($last_shipment_type) && in_array($last_shipment_type, array('PICKUP', 'DROP'), true)) ? $last_shipment_type : 'PICKUP';
?>
<div id="aw-rate-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-xlarge">
        <!-- Modal Header -->
        <div class="aw-modal-header">
            <div class="aw-modal-header-left">
                <h2><?php esc_html_e('Buat Resi Pengiriman', 'agenwebsite-shipping'); ?></h2>
                <div id="aw-order-summary-bar" class="aw-header-summary"></div>
            </div>
            <?php
            /**
             * Companion plugins print a compact inline control in the header, right
             * before the Pickup / Drop Off toggle (e.g. AgenWebsite Multi Warehouse's
             * "Dikirim Dari" shipper picker). Keep it a single row: the header never wraps.
             *
             * @param array $features Integrator feature flags.
             */
            do_action('aw_shipping_rate_modal_header', $features);
            ?>
            <div class="aw-shipment-type-toggle" id="aw-shipment-type-section" style="display: none;">
                <button type="button" class="aw-shipment-type-btn<?php echo $last_shipment_type === 'PICKUP' ? ' selected' : ''; ?>" data-shipment-type="PICKUP"><?php esc_html_e('Pickup', 'agenwebsite-shipping'); ?></button>
                <button type="button" class="aw-shipment-type-btn<?php echo $last_shipment_type === 'DROP' ? ' selected' : ''; ?>" data-shipment-type="DROP"><?php esc_html_e('Drop Off', 'agenwebsite-shipping'); ?></button>
                <input type="hidden" id="aw-shipment-type" name="shipment_type" value="<?php echo esc_attr($last_shipment_type); ?>">
            </div>
            <?php if (!empty($features['cod_toggle'])): ?>
            <div class="aw-shipment-type-toggle aw-cod-toggle" id="aw-cod-toggle">
                <button type="button" class="aw-shipment-type-btn aw-cod-type-btn selected" data-cod="false"><?php esc_html_e('NON-COD', 'agenwebsite-shipping'); ?></button>
                <button type="button" class="aw-shipment-type-btn aw-cod-type-btn" data-cod="true"><?php esc_html_e('COD', 'agenwebsite-shipping'); ?></button>
                <input type="hidden" name="aw_cod_type" value="false">
            </div>
            <?php endif; ?>
            <button type="button" class="aw-modal-close" data-dismiss="modal" aria-label="Close">
                <span>&times;</span>
            </button>
        </div>

        <!-- Modal Body -->
        <div class="aw-modal-body">
            <!-- Loading State -->
            <div class="aw-loading" id="aw-quick-loading">
                <div class="aw-spinner"></div>
                <p><?php esc_html_e('Memuat data pesanan...', 'agenwebsite-shipping'); ?></p>
            </div>

            <!-- Main Content (hidden until loaded) -->
            <div id="aw-quick-content" style="display: none;">
                <!-- Two-Column Grid: Order Details + Shipping Selection -->
                <div class="aw-modal-grid">
                    <div class="aw-modal-col-left">
                        <div class="aw-section aw-order-preview" id="aw-order-preview">
                            <!-- Content populated via JavaScript -->
                        </div>
                    </div>
                    <div class="aw-modal-col-right">
                        <!-- Shown over the (blurred) column while the Penerima box is in edit mode -->
                        <div class="aw-receiver-edit-notice" id="aw-receiver-edit-notice" role="status">
                            <span class="dashicons dashicons-lock"></span>
                            <div class="aw-receiver-edit-notice-text">
                                <strong><?php esc_html_e('Data penerima sedang diubah', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Simpan atau batalkan perubahan penerima terlebih dahulu. Tarif dan jadwal pickup akan dimuat ulang setelah disimpan.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </div>
                        <?php
                        /**
                         * Companion plugins print extra sections above the rates list
                         * (e.g. AgenWebsite Multi Warehouse's "Dikirim Dari" shipper picker).
                         * Markup printed here is a sibling of #aw-rates-section and is
                         * never touched by renderOrderPreview().
                         *
                         * @param array $features Integrator feature flags.
                         */
                        do_action('aw_shipping_rate_modal_before_rates', $features);
                        ?>
                        <div class="aw-section aw-rates-section" id="aw-rates-section" style="display: none;">
                            <h4 class="aw-section-title">
                                <span class="dashicons dashicons-car"></span>
                                <?php esc_html_e('Pilih Layanan Pengiriman', 'agenwebsite-shipping'); ?>
                                <?php if (!isset($features['insurance_section']) || $features['insurance_section']): ?>
                                <label class="aw-fulfillment-insurance" id="aw-fulfillment-insurance" for="aw-fulfillment-insurance-checkbox">
                                    <input type="checkbox"
                                           id="aw-fulfillment-insurance-checkbox"
                                           name="insurance"
                                           value="yes"
                                           class="aw-insurance-checkbox">
                                    <span class="aw-insurance-checkmark"></span>
                                    <span class="aw-insurance-text"><?php esc_html_e('Asuransi', 'agenwebsite-shipping'); ?></span>
                                </label>
                                <?php endif; ?>
                            </h4>
                            <div class="aw-rates-skeleton" id="aw-rates-loading" style="display: none;">
                                <div class="aw-skeleton-card">
                                    <div class="aw-skeleton-logo"></div>
                                    <div class="aw-skeleton-lines">
                                        <div class="aw-skeleton-line aw-skeleton-line-medium"></div>
                                        <div class="aw-skeleton-line aw-skeleton-line-short"></div>
                                    </div>
                                    <div class="aw-skeleton-price"></div>
                                </div>
                                <div class="aw-skeleton-card">
                                    <div class="aw-skeleton-logo"></div>
                                    <div class="aw-skeleton-lines">
                                        <div class="aw-skeleton-line aw-skeleton-line-medium"></div>
                                        <div class="aw-skeleton-line aw-skeleton-line-short"></div>
                                    </div>
                                    <div class="aw-skeleton-price"></div>
                                </div>
                                <div class="aw-skeleton-card">
                                    <div class="aw-skeleton-logo"></div>
                                    <div class="aw-skeleton-lines">
                                        <div class="aw-skeleton-line aw-skeleton-line-medium"></div>
                                        <div class="aw-skeleton-line aw-skeleton-line-short"></div>
                                    </div>
                                    <div class="aw-skeleton-price"></div>
                                </div>
                            </div>
                            <div class="aw-rates-list" id="aw-rates-list"></div>
                            <div class="aw-rates-empty" id="aw-rates-empty" style="display: none;">
                                <span class="dashicons dashicons-warning"></span>
                                <p><?php esc_html_e('Tidak ada tarif tersedia untuk rute ini.', 'agenwebsite-shipping'); ?></p>
                            </div>
                        </div>
                        <div class="aw-section aw-pickup-times-wrapper" id="aw-pickup-times-wrapper" style="display: none;">
                            <div class="aw-pickup-times-loading" id="aw-pickup-times-loading" style="display: none;">
                                <div class="aw-spinner-small"></div>
                                <span><?php esc_html_e('Memuat jadwal...', 'agenwebsite-shipping'); ?></span>
                            </div>
                            <div class="aw-pickup-times-content" id="aw-pickup-times-content" style="display: none;">
                                <div class="aw-form-group">
                                    <label for="aw-pickup-date"><?php esc_html_e('Tanggal Penjemputan', 'agenwebsite-shipping'); ?></label>
                                    <select id="aw-pickup-date" name="pickup_date" class="aw-select aw-pickup-date-select"></select>
                                </div>
                                <div class="aw-form-group">
                                    <label class="aw-pickup-time-label"><?php esc_html_e('Waktu Penjemputan', 'agenwebsite-shipping'); ?></label>
                                    <div class="aw-time-slots-grid" id="aw-time-slots-grid"></div>
                                    <p class="description aw-pickup-instant-note" id="aw-pickup-instant-note" style="display: none;"><?php esc_html_e('Paxel Instant: driver dicari segera setelah resi dibuat, jadi hanya ada satu slot hari ini dan hari pickup tidak bisa dipilih.', 'agenwebsite-shipping'); ?></p>
                                </div>
                            </div>
                            <input type="hidden" id="aw-selected-pickup-time" name="pickup_time" value="">
                        </div>
                    </div><!-- /.aw-modal-col-right -->
                </div><!-- /.aw-modal-grid -->
            </div>

            <!-- Error Message -->
            <div class="aw-error-message" id="aw-quick-error" style="display: none;"></div>
        </div>

        <!-- Bottom Row: Payment + Cost (fixed, never scrolls) -->
        <?php if (!isset($features['payment_section']) || $features['payment_section']): ?>
        <div class="aw-modal-bottom-row">
            <!-- Skeleton placeholders for bottom row -->
            <div class="aw-section aw-bottom-skeleton" id="aw-bottom-skeleton-payment" style="display: none;">
                <div class="aw-skeleton-line aw-skeleton-line-short" style="height: 14px; margin-bottom: 12px;"></div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="aw-skeleton-card" style="padding: 10px;">
                        <div class="aw-skeleton-lines" style="gap: 8px;">
                            <div class="aw-skeleton-line aw-skeleton-line-medium"></div>
                            <div class="aw-skeleton-line aw-skeleton-line-short"></div>
                        </div>
                    </div>
                    <div class="aw-skeleton-card" style="padding: 10px;">
                        <div class="aw-skeleton-lines" style="gap: 8px;">
                            <div class="aw-skeleton-line aw-skeleton-line-medium"></div>
                            <div class="aw-skeleton-line aw-skeleton-line-short"></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="aw-section aw-bottom-skeleton" id="aw-bottom-skeleton-cost" style="display: none;">
                <div class="aw-skeleton-line aw-skeleton-line-short" style="height: 14px; margin-bottom: 12px;"></div>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <div style="display: flex; justify-content: space-between;">
                        <div class="aw-skeleton-line" style="width: 35%;"></div>
                        <div class="aw-skeleton-line" style="width: 25%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <div class="aw-skeleton-line" style="width: 30%;"></div>
                        <div class="aw-skeleton-line" style="width: 20%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-top: 6px; border-top: 1px solid var(--aw-gray-100);">
                        <div class="aw-skeleton-line" style="width: 40%; height: 14px;"></div>
                        <div class="aw-skeleton-line" style="width: 28%; height: 14px;"></div>
                    </div>
                </div>
            </div>
            <div class="aw-section aw-payment-type-section" id="aw-payment-type-section" style="display: none;">
                <h4 class="aw-section-title">
                    <span class="dashicons dashicons-money-alt"></span>
                    <?php esc_html_e('Metode Pembayaran', 'agenwebsite-shipping'); ?>
                </h4>
                <div class="aw-payment-options">
                    <label class="aw-payment-option selected" data-payment-type="balance">
                        <input type="radio" name="payment_type_radio" value="balance" checked>
                        <div class="aw-payment-option-content">
                            <div class="aw-payment-option-header">
                                <span class="dashicons dashicons-portfolio"></span>
                                <span class="aw-payment-option-title"><?php esc_html_e('Saldo', 'agenwebsite-shipping'); ?></span>
                            </div>
                            <span class="aw-payment-option-desc"><?php esc_html_e('Bayar menggunakan saldo akun Anda', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </label>
                    <label class="aw-payment-option" data-payment-type="pay_now">
                        <input type="radio" name="payment_type_radio" value="pay_now">
                        <div class="aw-payment-option-content">
                            <div class="aw-payment-option-header">
                                <span class="dashicons dashicons-money"></span>
                                <span class="aw-payment-option-title"><?php esc_html_e('Bayar Langsung', 'agenwebsite-shipping'); ?></span>
                            </div>
                            <span class="aw-payment-option-desc"><?php esc_html_e('Bayar langsung via payment gateway', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </label>
                </div>
                <div class="aw-balance-info-row" id="aw-balance-info-row" style="display: none;">
                    <div class="aw-balance-display">
                        <div class="aw-balance-header">
                            <span class="aw-balance-icon"><span class="dashicons dashicons-portfolio"></span></span>
                            <span class="aw-balance-title"><?php esc_html_e('Saldo Tersedia', 'agenwebsite-shipping'); ?></span>
                            <button type="button" class="aw-btn-refresh-balance" id="aw-refresh-balance" title="<?php esc_attr_e('Refresh saldo', 'agenwebsite-shipping'); ?>">
                                <span class="dashicons dashicons-update"></span>
                            </button>
                        </div>
                        <button type="button" class="aw-btn-topup-inline" id="aw-btn-topup-inline">
                            <?php esc_html_e('Topup', 'agenwebsite-shipping'); ?>
                        </button>
                        <div class="aw-balance-amount" id="aw-available-balance">
                            <span class="aw-balance-loading"><span class="aw-spinner-small"></span> <?php esc_html_e('Memuat...', 'agenwebsite-shipping'); ?></span>
                            <span class="aw-balance-value" style="display: none;">Rp 0</span>
                        </div>
                    </div>
                </div>
                <input type="hidden" id="aw-payment-type" name="payment_type" value="balance">
            </div>
            <div class="aw-section aw-cost-summary" id="aw-cost-summary" style="display: none;">
                <h4 class="aw-section-title">
                    <span class="dashicons dashicons-calculator"></span>
                    <?php esc_html_e('Ringkasan Biaya', 'agenwebsite-shipping'); ?>
                    <button type="button" class="aw-coupon-trigger" id="aw-coupon-trigger" style="display: none;">
                        <span class="dashicons dashicons-tag"></span>
                        <span class="aw-coupon-trigger-text"><?php esc_html_e('Kupon', 'agenwebsite-shipping'); ?></span>
                    </button>
                </h4>
                <div class="aw-cost-breakdown">
                    <div class="aw-cost-row" id="aw-original-price-row" style="display: none;">
                        <span class="aw-cost-label"><?php esc_html_e('Harga Normal', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-original-price" style="text-decoration: line-through; color: #94a3b8;">-</span>
                    </div>
                    <div class="aw-cost-row aw-cost-discount" id="aw-discount-row" style="display: none;">
                        <span class="aw-cost-label" style="color: #16a34a;"><?php esc_html_e('Diskon Ongkir', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-discount-amount" style="color: #16a34a; font-weight: 600;">-</span>
                    </div>
                    <div class="aw-cost-row">
                        <span class="aw-cost-label"><?php esc_html_e('Ongkos Kirim', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-shipping-cost">-</span>
                    </div>
                    <div class="aw-cost-row aw-cost-insurance" id="aw-insurance-fee-row" style="display: none;">
                        <span class="aw-cost-label"><?php esc_html_e('Asuransi Pengiriman', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-insurance-fee">-</span>
                    </div>
                    <div class="aw-cost-row aw-cost-coupon" id="aw-coupon-row" style="display: none;">
                        <span class="aw-cost-label" style="color: #16a34a;">
                            <span class="dashicons dashicons-tag"></span>
                            <?php esc_html_e('Kupon', 'agenwebsite-shipping'); ?> (<span id="aw-coupon-code-display"></span>)
                        </span>
                        <span class="aw-cost-value" style="display: flex; align-items: center; gap: 6px;">
                            <span id="aw-coupon-discount-display" style="color: #16a34a; font-weight: 600;"></span>
                            <button type="button" class="aw-coupon-remove-inline" id="aw-coupon-remove-inline" title="<?php esc_attr_e('Hapus Kupon', 'agenwebsite-shipping'); ?>">
                                <span class="dashicons dashicons-no-alt"></span>
                            </button>
                        </span>
                    </div>
                    <?php if ($is_free): ?>
                    <div class="aw-cost-row aw-cost-fee">
                        <span class="aw-cost-label"><?php esc_html_e('Biaya Admin (10%)', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-admin-fee">-</span>
                    </div>
                    <?php endif; ?>
                    <div class="aw-cost-row aw-cost-total">
                        <span class="aw-cost-label"><?php esc_html_e('Total Pembayaran', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-total-cost">-</span>
                    </div>
                    <div class="aw-cost-pro-teaser-wrapper" id="aw-pro-teaser-row" style="display: none;">
                        <div class="aw-cost-row aw-cost-pro-teaser">
                            <span class="aw-cost-label">
                                <span class="aw-pro-badge">PRO</span>
                                <?php esc_html_e('Hemat', 'agenwebsite-shipping'); ?> <strong id="aw-pro-teaser-savings">-</strong>
                            </span>
                            <span class="aw-cost-value">
                                <span style="font-size: 12px; color: #64748b;"><?php esc_html_e('Cukup bayar', 'agenwebsite-shipping'); ?></span>
                                <strong id="aw-pro-teaser-total" style="color: #16a34a;">-</strong>
                            </span>
                        </div>
                        <div class="aw-pro-teaser-desc">
                            <?php esc_html_e('Upgrade ke PRO untuk diskon ongkir & gratis biaya admin', 'agenwebsite-shipping'); ?>
                        </div>
                    </div>
                    <div class="aw-cost-row aw-cost-remaining" id="aw-remaining-balance-row" style="display: none;">
                        <span class="aw-cost-label"><?php esc_html_e('Sisa Saldo', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-cost-value" id="aw-remaining-balance">-</span>
                    </div>
                </div>
                <div class="aw-balance-warning" id="aw-balance-warning" style="display: none;">
                    <span class="dashicons dashicons-warning"></span>
                    <span class="aw-balance-warning-text"><?php esc_html_e('Saldo tidak cukup. Silakan topup terlebih dahulu.', 'agenwebsite-shipping'); ?></span>
                </div>
            </div>
            <!-- Inline Topup -->
            <div class="aw-section aw-inline-topup" id="aw-inline-topup" style="display: none;">
                <h4 class="aw-section-title">
                    <span class="dashicons dashicons-plus-alt"></span>
                    <?php esc_html_e('Topup Saldo', 'agenwebsite-shipping'); ?>
                    <button type="button" class="aw-close-inline-topup" id="aw-close-inline-topup">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </h4>
                <div class="aw-topup-options">
                    <p class="aw-topup-label"><?php esc_html_e('Pilih nominal topup:', 'agenwebsite-shipping'); ?></p>
                    <div class="aw-quick-topup-grid">
                        <button type="button" class="aw-quick-topup-option" data-amount="50000">Rp 50.000</button>
                        <button type="button" class="aw-quick-topup-option" data-amount="100000">Rp 100.000</button>
                        <button type="button" class="aw-quick-topup-option" data-amount="200000">Rp 200.000</button>
                        <button type="button" class="aw-quick-topup-option" data-amount="500000">Rp 500.000</button>
                    </div>
                    <div class="aw-custom-topup-row">
                        <label for="aw-inline-custom-amount"><?php esc_html_e('Atau masukkan nominal lain:', 'agenwebsite-shipping'); ?></label>
                        <div class="aw-custom-topup-input">
                            <span class="aw-currency-prefix">Rp</span>
                            <input type="number" id="aw-inline-custom-amount" min="10000" step="1000" placeholder="<?php esc_attr_e('Minimum 10.000', 'agenwebsite-shipping'); ?>">
                        </div>
                    </div>
                    <div class="aw-topup-action">
                        <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-inline-topup-btn">
                            <span class="dashicons dashicons-plus"></span>
                            <?php esc_html_e('Topup Sekarang', 'agenwebsite-shipping'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Modal Footer -->
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">
                <?php esc_html_e('Batal', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-create-awb-btn" disabled>
                <span class="dashicons dashicons-clipboard"></span>
                <?php esc_html_e('Buat AWB', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>
