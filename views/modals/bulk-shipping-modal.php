<?php
/**
 * Pengiriman Massal modals (bulk Generate Resi).
 *
 * Both modals carry .aw-modal-stacked and a [data-dismiss="<own id>"] button so the
 * shared Escape handler in fulfillment-orders.js closes them through that button
 * (fulfillment-bulk.js ignores it while a batch is processing). They deliberately
 * use .aw-bulk-overlay instead of .aw-modal-overlay and never data-dismiss="modal":
 * the shared handlers hide any .aw-modal on those, mid-process included.
 *
 * Rendered by AWShipping_Fulfillment_Bulk::render_modal() via the
 * aw_shipping_fulfillment_modals action. All dynamic content comes from
 * assets/js/fulfillment-bulk.js.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- Pengiriman Massal: "select orders first" notice -->
<div id="aw-bulk-select-modal" class="aw-modal aw-modal-stacked aw-bulk-select-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="aw-bulk-select-title">
    <div class="aw-bulk-overlay" data-bulk-overlay="aw-bulk-select-modal"></div>
    <div class="aw-modal-container aw-modal-small aw-bulk-select-container">
        <div class="aw-bulk-select-body">
            <div class="aw-bulk-select-illustration" aria-hidden="true">
                <span class="aw-bulk-select-row"><span class="aw-bulk-select-box is-checked"></span><span class="aw-bulk-select-line"></span></span>
                <span class="aw-bulk-select-row"><span class="aw-bulk-select-box"></span><span class="aw-bulk-select-line is-short"></span></span>
                <span class="aw-bulk-select-row"><span class="aw-bulk-select-box is-checked"></span><span class="aw-bulk-select-line"></span></span>
            </div>
            <h3 id="aw-bulk-select-title"><?php esc_html_e('Pilih pesanan dulu', 'agenwebsite-shipping'); ?></h3>
            <p id="aw-bulk-select-text"></p>
        </div>
        <div class="aw-modal-footer aw-bulk-select-footer">
            <button type="button" class="aw-btn aw-btn-primary" data-dismiss="aw-bulk-select-modal"><?php esc_html_e('Mengerti', 'agenwebsite-shipping'); ?></button>
        </div>
    </div>
</div>

<!-- Pengiriman Massal: review + processing -->
<div id="aw-bulk-modal" class="aw-modal aw-modal-stacked" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="aw-bulk-title" data-view="review">
    <div class="aw-bulk-overlay" data-bulk-overlay="aw-bulk-modal"></div>
    <div class="aw-modal-container aw-modal-xlarge aw-bulk-container">
        <div class="aw-modal-header aw-bulk-header">
            <div class="aw-bulk-header-left">
                <span class="aw-bulk-header-icon" aria-hidden="true"><span class="dashicons dashicons-car"></span></span>
                <div>
                    <h2 id="aw-bulk-title"><?php esc_html_e('Pengiriman Massal', 'agenwebsite-shipping'); ?></h2>
                    <div class="aw-bulk-subtitle" id="aw-bulk-subtitle"></div>
                </div>
            </div>
            <ol class="aw-bulk-steps" aria-hidden="true">
                <li data-step="review"><span>1</span><?php esc_html_e('Konfirmasi', 'agenwebsite-shipping'); ?></li>
                <li data-step="process"><span>2</span><?php esc_html_e('Proses', 'agenwebsite-shipping'); ?></li>
                <li data-step="done"><span>3</span><?php esc_html_e('Selesai', 'agenwebsite-shipping'); ?></li>
            </ol>
            <button type="button" class="aw-modal-close aw-bulk-close" data-dismiss="aw-bulk-modal" aria-label="<?php esc_attr_e('Tutup', 'agenwebsite-shipping'); ?>">&times;</button>
        </div>

        <div class="aw-bulk-dry-run" id="aw-bulk-dry-run" hidden></div>

        <div class="aw-modal-body aw-bulk-body">
            <!-- Review -->
            <div class="aw-bulk-view aw-bulk-view-review" data-view="review">
                <div class="aw-bulk-grid">
                    <section class="aw-bulk-col-left">
                        <div class="aw-section aw-bulk-summary">
                            <div class="aw-bulk-summary-head">
                                <h4 class="aw-section-title">
                                    <span class="dashicons dashicons-clipboard"></span>
                                    <?php esc_html_e('Ringkasan Pesanan', 'agenwebsite-shipping'); ?>
                                </h4>
                                <div class="aw-bulk-counters" id="aw-bulk-counters"></div>
                            </div>
                            <div class="aw-bulk-review-bar" id="aw-bulk-review-bar" hidden>
                                <span class="aw-bulk-review-bar-text" id="aw-bulk-review-bar-text"></span>
                                <span class="aw-bulk-review-bar-actions">
                                    <button type="button" class="aw-bulk-link" id="aw-bulk-confirm-all"></button>
                                    <button type="button" class="aw-bulk-link is-danger" id="aw-bulk-exclude-all"></button>
                                </span>
                            </div>
                            <div class="aw-bulk-list" id="aw-bulk-list" aria-live="polite"></div>
                            <div class="aw-bulk-excluded" id="aw-bulk-excluded" hidden></div>
                        </div>
                    </section>

                    <aside class="aw-bulk-col-right">
                        <div class="aw-section aw-bulk-shiptype">
                            <h4 class="aw-section-title">
                                <span class="dashicons dashicons-location"></span>
                                <?php esc_html_e('Metode Pengiriman', 'agenwebsite-shipping'); ?>
                            </h4>
                            <div class="aw-bulk-shiptype-toggle" role="radiogroup">
                                <button type="button" class="aw-bulk-shiptype-btn" data-type="PICKUP" role="radio">
                                    <span class="dashicons dashicons-car"></span>
                                    <span><strong><?php esc_html_e('Pickup', 'agenwebsite-shipping'); ?></strong><small><?php esc_html_e('Kurir menjemput paket', 'agenwebsite-shipping'); ?></small></span>
                                </button>
                                <button type="button" class="aw-bulk-shiptype-btn" data-type="DROP" role="radio">
                                    <span class="dashicons dashicons-store"></span>
                                    <span><strong><?php esc_html_e('Drop Off', 'agenwebsite-shipping'); ?></strong><small><?php esc_html_e('Antar ke agen kurir', 'agenwebsite-shipping'); ?></small></span>
                                </button>
                            </div>
                            <p class="aw-bulk-hint aw-bulk-shiptype-hint" id="aw-bulk-shiptype-hint"></p>
                        </div>

                        <div class="aw-section aw-bulk-balance" id="aw-bulk-balance">
                            <h4 class="aw-section-title">
                                <span class="dashicons dashicons-money-alt"></span>
                                <span id="aw-bulk-balance-title"><?php esc_html_e('Saldo & Biaya', 'agenwebsite-shipping'); ?></span>
                                <button type="button" class="aw-bulk-refresh" id="aw-bulk-refresh-balance">
                                    <span class="dashicons dashicons-update"></span>
                                </button>
                            </h4>
                            <div id="aw-bulk-balance-body"></div>
                        </div>
                    </aside>
                </div>
            </div>

            <!-- Processing + result -->
            <div class="aw-bulk-view aw-bulk-view-process" data-view="process" hidden>
                <div class="aw-bulk-process">
                    <div class="aw-bulk-process-top">
                        <div class="aw-bulk-wallet" id="aw-bulk-wallet">
                            <div class="aw-bulk-wallet-shine" aria-hidden="true"></div>
                            <div class="aw-bulk-wallet-label">
                                <span class="dashicons dashicons-money-alt"></span>
                                <span id="aw-bulk-wallet-label"></span>
                            </div>
                            <div class="aw-bulk-wallet-amount">
                                <span class="aw-bulk-wallet-currency">Rp</span>
                                <span id="aw-bulk-wallet-value">0</span>
                            </div>
                            <div class="aw-bulk-wallet-cutline" aria-hidden="true"><span class="dashicons dashicons-admin-generic"></span></div>
                            <div class="aw-bulk-wallet-chips" id="aw-bulk-wallet-chips" aria-hidden="true"></div>
                            <div class="aw-bulk-wallet-spent" id="aw-bulk-wallet-spent"></div>
                        </div>

                        <div class="aw-bulk-progress-card">
                            <div class="aw-bulk-status-row">
                                <span class="aw-bulk-status-spinner" id="aw-bulk-status-spinner"></span>
                                <span class="aw-bulk-status-text" id="aw-bulk-status-text"></span>
                            </div>
                            <div class="aw-bulk-progress-meta">
                                <span id="aw-bulk-progress-count"></span>
                                <span id="aw-bulk-progress-percent">0%</span>
                            </div>
                            <div class="aw-bulk-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="aw-bulk-progress-track">
                                <div class="aw-bulk-progress-fill" id="aw-bulk-progress-fill"></div>
                            </div>
                            <div class="aw-bulk-tip" id="aw-bulk-tip"></div>
                        </div>
                    </div>

                    <div class="aw-bulk-done" id="aw-bulk-done" hidden></div>

                    <div class="aw-section aw-bulk-process-list-wrap">
                        <div class="aw-bulk-process-list" id="aw-bulk-process-list" aria-live="polite"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="aw-modal-footer aw-bulk-footer">
            <div class="aw-bulk-footer-info" id="aw-bulk-footer-info"></div>
            <div class="aw-bulk-footer-actions">
                <button type="button" class="aw-btn aw-btn-secondary" id="aw-bulk-cancel-btn" data-dismiss="aw-bulk-modal"><?php esc_html_e('Batal', 'agenwebsite-shipping'); ?></button>
                <button type="button" class="aw-btn aw-btn-primary" id="aw-bulk-process-btn" disabled>
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span class="aw-bulk-process-label"><?php esc_html_e('Proses Pesanan', 'agenwebsite-shipping'); ?></span>
                </button>
                <button type="button" class="aw-btn aw-btn-secondary" id="aw-bulk-retry-btn" hidden></button>
                <button type="button" class="aw-btn aw-btn-primary" id="aw-bulk-finish-btn" hidden><?php esc_html_e('Selesai', 'agenwebsite-shipping'); ?></button>
            </div>
        </div>
    </div>
</div>
