<?php
/**
 * Claims (Klaim Paket) Tab
 *
 * List and detail views for package claims
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

$claim_id = isset($_GET['claim_id']) ? sanitize_text_field($_GET['claim_id']) : '';

// Base URL for the WooCommerce order edit screen (HPOS-aware).
if (class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
    $aw_order_edit_base = admin_url('admin.php?page=wc-orders&action=edit&id=');
} else {
    $aw_order_edit_base = admin_url('post.php?action=edit&post=');
}

// Bank list + last-used bank details for the withdrawal (pencairan) modal.
$aw_claim_banks = class_exists('AWShipping_Claims') ? AWShipping_Claims::get_banks() : array();
$aw_saved_bank = get_option('aw_shipping_claim_bank_details', array());
if (!is_array($aw_saved_bank)) {
    $aw_saved_bank = array();
}
?>
<div class="aw-fulfillment-container">
    <!-- Header Section -->
    <div class="aw-fulfillment-header">
        <div class="aw-fulfillment-title">
            <?php if ($claim_id) : ?>
                <h2>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=claims')); ?>" class="aw-claim-back-link">&larr;</a>
                    <span class="dashicons dashicons-shield"></span>
                    <span id="aw-claim-detail-type">Klaim</span> / <span id="aw-claim-number"><span class="aw-skeleton" style="width: 110px; height: 18px;"></span></span>
                    <span id="aw-claim-header-badge"></span>
                </h2>
                <p id="aw-claim-detail-desc">Detail klaim paket</p>
            <?php else : ?>
                <h2><span class="dashicons dashicons-shield"></span> Klaim & Kendala</h2>
                <p>Daftar klaim paket dan kendala pengiriman</p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($claim_id) : ?>
    <!-- ============================================ -->
    <!-- DETAIL VIEW                                  -->
    <!-- ============================================ -->

    <!-- Loading (skeleton) -->
    <div id="aw-claim-detail-loading">
        <div class="aw-claim-detail-grid">
            <!-- Detail Paket skeleton -->
            <div class="aw-fulfillment-card">
                <div class="aw-card-header"><span class="aw-skeleton aw-skeleton-title"></span></div>
                <div class="aw-card-body">
                    <?php for ($i = 0; $i < 8; $i++) : ?>
                    <div class="aw-claim-info-row">
                        <span class="aw-skeleton aw-skeleton-label"></span>
                        <span class="aw-skeleton aw-skeleton-value"></span>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>
            <!-- Detail Klaim skeleton -->
            <div class="aw-fulfillment-card">
                <div class="aw-card-header"><span class="aw-skeleton aw-skeleton-title"></span></div>
                <div class="aw-card-body">
                    <div class="aw-claim-timeline">
                        <?php for ($i = 0; $i < 4; $i++) : ?>
                        <div class="aw-timeline-item">
                            <div class="aw-timeline-dot"></div>
                            <span class="aw-skeleton aw-skeleton-line" style="width: 45%;"></span>
                            <span class="aw-skeleton aw-skeleton-line-sm" style="width: 65%;"></span>
                        </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Content (populated via JS) -->
    <div id="aw-claim-detail-content" style="display: none;"></div>

    <!-- Error -->
    <div id="aw-claim-detail-error" style="display: none;">
        <div class="aw-fulfillment-card">
            <div class="aw-card-body" style="text-align: center; padding: 40px;">
                <span class="dashicons dashicons-warning" style="font-size: 36px; width: 36px; height: 36px; color: #94a3b8; margin-bottom: 12px;"></span>
                <p id="aw-claim-detail-error-text" style="color: #64748b;">Gagal memuat detail klaim.</p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=claims')); ?>" class="button">Kembali ke Daftar</a>
            </div>
        </div>
    </div>

    <?php else : ?>
    <!-- ============================================ -->
    <!-- LIST VIEW                                    -->
    <!-- ============================================ -->

    <div class="aw-fulfillment-card aw-card-full-width">
        <div class="aw-card-header">
            <h3><span class="dashicons dashicons-list-view"></span> Daftar Klaim & Kendala</h3>
            <button type="button" class="aw-refresh-btn" id="aw-refresh-claims" title="Refresh">
                <span class="dashicons dashicons-update"></span>
            </button>
        </div>
        <div class="aw-card-body">
            <!-- Loading (skeleton) -->
            <div id="aw-claims-loading">
                <?php for ($i = 0; $i < 5; $i++) : ?>
                <div class="aw-skeleton-row">
                    <span class="aw-skeleton" style="width: 130px;"></span>
                    <span class="aw-skeleton" style="width: 60px;"></span>
                    <span class="aw-skeleton" style="width: 80px; height: 20px; border-radius: 4px;"></span>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Table -->
            <div id="aw-claims-content" style="display: none;">
                <table class="aw-deduction-table aw-claims-table">
                    <thead>
                        <tr>
                            <th>No. Klaim</th>
                            <th>Tipe</th>
                            <th>Order ID</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="aw-claims-list">
                        <!-- Populated via AJAX -->
                    </tbody>
                </table>
            </div>

            <!-- Empty -->
            <div id="aw-claims-empty" style="display: none;">
                <p class="aw-empty-mini">
                    <span class="dashicons dashicons-info"></span>
                    Belum ada klaim atau kendala.
                </p>
            </div>

            <!-- Error -->
            <div id="aw-claims-error" style="display: none;">
                <p class="aw-empty-mini">
                    <span class="dashicons dashicons-warning"></span>
                    <span id="aw-claims-error-text">Gagal memuat daftar klaim.</span>
                </p>
            </div>
        </div>
    </div>

    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- WITHDRAWAL (Pencairan Klaim) MODAL           -->
<!-- ============================================ -->
<div id="aw-withdraw-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header">
            <h3>Ajukan Pencairan Klaim</h3>
            <button type="button" class="aw-modal-close" id="aw-withdraw-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <!-- Claim summary -->
            <div class="aw-withdraw-summary-box">
                <div class="aw-withdraw-summary-row">
                    <span>No. Klaim</span>
                    <span id="aw-wd-claim-number">-</span>
                </div>
                <div class="aw-withdraw-summary-row">
                    <span>Order ID</span>
                    <span id="aw-wd-order-id">-</span>
                </div>
                <div class="aw-withdraw-summary-row">
                    <span>Resi</span>
                    <span id="aw-wd-resi">-</span>
                </div>
                <div class="aw-withdraw-summary-row aw-withdraw-summary-amount">
                    <span>Klaim Disetujui</span>
                    <span id="aw-wd-approved">-</span>
                </div>
            </div>

            <!-- Method selection -->
            <div class="aw-form-group">
                <label>Metode Pencairan</label>
                <div class="aw-withdraw-methods">
                    <label class="aw-withdraw-method">
                        <input type="radio" name="aw-wd-method" value="balance" checked>
                        <span class="aw-withdraw-method-body">
                            <span class="aw-withdraw-method-title">Ke Saldo Balance</span>
                            <span class="aw-withdraw-method-desc">Masuk ke saldo Balance kamu &middot; tanpa biaya</span>
                        </span>
                    </label>
                    <label class="aw-withdraw-method">
                        <input type="radio" name="aw-wd-method" value="bank">
                        <span class="aw-withdraw-method-body">
                            <span class="aw-withdraw-method-title">Ke Rekening Bank</span>
                            <span class="aw-withdraw-method-desc">Transfer ke rekening &middot; +Rp 3.000 (bukan BCA/BNI)</span>
                        </span>
                    </label>
                </div>
            </div>

            <!-- Bank fields (only for bank method) -->
            <div id="aw-withdraw-bank-fields" style="display: none;">
                <div class="aw-form-group">
                    <label for="aw-wd-bank">Nama Bank</label>
                    <select id="aw-wd-bank" class="aw-wd-input">
                        <option value="">-- Pilih Bank --</option>
                        <?php foreach ($aw_claim_banks as $aw_bank) : ?>
                            <option value="<?php echo esc_attr($aw_bank['code']); ?>"><?php echo esc_html($aw_bank['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="aw-form-group">
                    <label for="aw-wd-account-number">Nomor Rekening</label>
                    <input type="text" inputmode="numeric" id="aw-wd-account-number" class="aw-wd-input" placeholder="Contoh: 1234567890" autocomplete="off">
                </div>
                <div class="aw-form-group">
                    <label for="aw-wd-account-name">Nama Pemilik Rekening</label>
                    <input type="text" id="aw-wd-account-name" class="aw-wd-input" placeholder="Sesuai buku tabungan" autocomplete="off">
                </div>
            </div>

            <!-- Fee / net summary -->
            <div class="aw-withdraw-fee-box">
                <div class="aw-withdraw-fee-row">
                    <span>Nominal Disetujui</span>
                    <span id="aw-wd-fee-approved">-</span>
                </div>
                <div class="aw-withdraw-fee-row">
                    <span>Biaya Admin</span>
                    <span id="aw-wd-fee-admin">Rp 0</span>
                </div>
                <div class="aw-withdraw-fee-row aw-withdraw-fee-total">
                    <span>Total Diterima</span>
                    <span id="aw-wd-fee-net">-</span>
                </div>
            </div>

            <p class="aw-withdraw-error" id="aw-withdraw-error" style="display: none;"></p>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-withdraw-cancel">Batal</button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-withdraw-submit">
                <span class="dashicons dashicons-money-alt"></span> Ajukan Pencairan
            </button>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- KENDALA PAYMENT (QRIS) MODAL                 -->
<!-- ============================================ -->
<div id="aw-kendala-payment-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-payment">
            <h3><span class="dashicons dashicons-clock"></span> Menunggu Pembayaran</h3>
            <button type="button" class="aw-modal-close" id="aw-kp-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-kp-icon">
                <img src="<?php echo esc_url(aw_shipping_plugin_url() . '/assets/images/qris-logo.png'); ?>" alt="QRIS" />
            </div>

            <p class="aw-kp-message">
                Scan QRIS di bawah untuk membayar selisih ongkir. Status akan diperbarui otomatis setelah pembayaran diterima.
            </p>

            <div class="aw-kp-qr" id="aw-kp-qr-wrap" style="display: none;">
                <div class="aw-kp-qr-box">
                    <canvas id="aw-kp-qr-canvas"></canvas>
                </div>
                <p class="aw-kp-qr-caption">
                    <span class="dashicons dashicons-smartphone"></span>
                    Scan QRIS dengan aplikasi e-wallet atau m-banking
                </p>
            </div>

            <div class="aw-kp-breakdown">
                <div class="aw-kp-breakdown-row">
                    <span class="aw-kp-breakdown-label">No. Kendala</span>
                    <span class="aw-kp-breakdown-value" id="aw-kp-claim-number">-</span>
                </div>
                <div class="aw-kp-breakdown-row">
                    <span class="aw-kp-breakdown-label">Selisih Ongkir</span>
                    <span class="aw-kp-breakdown-value" id="aw-kp-amount">Rp 0</span>
                </div>
                <div class="aw-kp-breakdown-row aw-kp-total-row">
                    <span class="aw-kp-breakdown-label">Total Pembayaran</span>
                    <span class="aw-kp-breakdown-value" id="aw-kp-total">Rp 0</span>
                </div>
            </div>

            <div class="aw-kp-expiry">
                <span class="dashicons dashicons-warning"></span>
                <span class="aw-kp-expiry-text">
                    Pembayaran harus diselesaikan sebelum: <strong id="aw-kp-expires">-</strong>
                </span>
            </div>

            <div id="aw-kp-status-display" class="aw-kp-status" style="display: none;">
                <div class="aw-kp-status-checking" id="aw-kp-status-checking" style="display: none;">
                    <span class="spinner is-active"></span>
                    <span>Memeriksa status pembayaran...</span>
                </div>
                <div class="aw-kp-status-success" id="aw-kp-status-success" style="display: none;">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span>Pembayaran berhasil! Selisih ongkir telah lunas.</span>
                </div>
                <div class="aw-kp-status-pending" id="aw-kp-status-pending" style="display: none;">
                    <span class="dashicons dashicons-info"></span>
                    <span id="aw-kp-status-pending-text">Pembayaran belum diterima. Silakan selesaikan pembayaran.</span>
                </div>
            </div>

            <input type="hidden" id="aw-kp-claim-id" value="">
            <input type="hidden" id="aw-kp-payment-url" value="">
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-kp-close-btn">Tutup</button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-kp-check-status">
                <span class="dashicons dashicons-update"></span> Cek Status
            </button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-kp-recreate" style="display: none;">
                <span class="dashicons dashicons-image-rotate"></span> Buat QRIS Baru
            </button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-kp-open-payment" style="display: none;">
                <span class="dashicons dashicons-external"></span> Buka Halaman Pembayaran
            </button>
        </div>
    </div>
</div>

<style>
/* Kendala Payment (QRIS) Modal — cloned from the Top Up modal - blue theme matching shipment "Menunggu Pembayaran" */
/* NOTE: base .aw-modal-header rules in fulfillment-settings.css use !important,
   so these overrides must use !important to win (blue header + white text). */
#aw-kendala-payment-modal .aw-modal-header-payment {
    background: linear-gradient(135deg, #2271b1, #135e96) !important;
    border-bottom: 1px solid #135e96 !important;
    color: #fff !important;
}
#aw-kendala-payment-modal .aw-modal-header-payment h3,
#aw-kendala-payment-modal .aw-modal-header-payment h3 .dashicons {
    color: #fff !important;
}
#aw-kendala-payment-modal .aw-modal-header-payment .aw-modal-close {
    color: #fff !important;
    background: rgba(255, 255, 255, 0.15) !important;
    border: 1px solid rgba(255, 255, 255, 0.4) !important;
}
#aw-kendala-payment-modal .aw-modal-header-payment .aw-modal-close:hover {
    background: rgba(255, 255, 255, 0.3) !important;
    border-color: rgba(255, 255, 255, 0.7) !important;
    color: #fff !important;
}
.aw-kp-icon {
    text-align: center;
    margin-bottom: 15px;
}
.aw-kp-icon img {
    height: 48px;
    width: auto;
    max-width: 160px;
}
.aw-kp-message {
    text-align: center;
    color: #666;
    margin-bottom: 18px;
    font-size: 14px;
}
/* QR */
.aw-kp-qr {
    text-align: center;
    margin-bottom: 20px;
}
.aw-kp-qr-box {
    display: inline-block;
    padding: 12px;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
}
.aw-kp-qr-box canvas {
    display: block;
    width: 220px;
    height: 220px;
}
.aw-kp-qr-caption {
    margin: 12px auto 0;
    font-size: 13px;
    color: #555;
    line-height: 1.4;
}
.aw-kp-qr-caption .dashicons {
    color: #2271b1;
    font-size: 16px;
    width: 16px;
    height: 16px;
    vertical-align: text-bottom;
    margin-right: 2px;
}
/* Breakdown */
.aw-kp-breakdown {
    background: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
}
.aw-kp-breakdown-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #eee;
}
.aw-kp-breakdown-row:last-child {
    border-bottom: none;
}
.aw-kp-breakdown-label {
    color: #666;
}
.aw-kp-breakdown-value {
    font-weight: 600;
}
.aw-kp-total-row {
    font-size: 16px;
    padding-top: 12px;
    border-top: 2px solid #ddd;
    border-bottom: none;
}
.aw-kp-total-row .aw-kp-breakdown-value {
    color: #2271b1;
}
/* Expiry */
.aw-kp-expiry {
    background: #fff8e5;
    border: 1px solid #f0c36d;
    border-radius: 6px;
    padding: 12px 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}
.aw-kp-expiry .dashicons {
    color: #dba617;
    font-size: 20px;
    width: 20px;
    height: 20px;
}
.aw-kp-expiry-text {
    font-size: 13px;
    color: #856404;
}
/* Status */
.aw-kp-status-checking,
.aw-kp-status-success,
.aw-kp-status-pending {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    border-radius: 6px;
    padding: 12px 15px;
}
.aw-kp-status-checking { background: #f0f7fc; border: 1px solid #c3d5e4; color: #2271b1; }
.aw-kp-status-checking .spinner { float: none; margin: 0; }
.aw-kp-status-success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
.aw-kp-status-success .dashicons { color: #28a745; }
.aw-kp-status-pending { background: #fff8e5; border: 1px solid #f0c36d; color: #856404; }
.aw-kp-status-pending .dashicons { color: #dba617; }
#aw-kendala-payment-modal .aw-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}
</style>

<style>
/* ========================================
   Claims — Shared
   ======================================== */
.aw-claim-back-link {
    text-decoration: none;
    color: #64748b;
    font-size: 20px;
    margin-right: 4px;
    vertical-align: middle;
}
.aw-claim-back-link:hover {
    color: #015C80;
}

/* Status Badges */
.aw-claim-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.3px;
    cursor: default;
    white-space: nowrap;
}
.aw-claim-status-submitted {
    background: #eff6ff;
    color: #2563eb;
    border: 1px solid #bfdbfe;
}
.aw-claim-status-in_investigation {
    background: #fff7ed;
    color: #ea580c;
    border: 1px solid #fed7aa;
}
.aw-claim-status-accepted_by_3pl {
    background: #f5f3ff;
    color: #7c3aed;
    border: 1px solid #ddd6fe;
}
.aw-claim-status-approved {
    background: #ecfdf5;
    color: #059669;
    border: 1px solid #a7f3d0;
}
.aw-claim-status-disbursed {
    background: #f0fdf4;
    color: #16a34a;
    border: 1px solid #bbf7d0;
}
.aw-claim-status-rejected {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}
.aw-claim-status-withdrawal_requested {
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
}
.aw-claim-status-transferred {
    background: #f0fdfa;
    color: #0d9488;
    border: 1px solid #99f6e4;
}

/* ========================================
   Claims — Withdrawal (Pencairan) button + modal
   ======================================== */
.aw-withdraw-cta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 20px;
}
.aw-withdraw-cta-text {
    font-size: 13px;
    color: #0c4a6e;
    font-weight: 600;
}
.aw-withdraw-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #015C80;
    color: #fff;
    border: none;
    border-radius: 6px;
    padding: 9px 16px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
}
.aw-withdraw-btn:hover {
    background: #01475f;
    color: #fff;
}
.aw-withdraw-btn-sm {
    padding: 4px 10px;
    font-size: 12px;
    border-radius: 4px;
}
.aw-withdraw-summary-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 16px;
}
.aw-withdraw-summary-row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    padding: 4px 0;
    color: #475569;
}
.aw-withdraw-summary-row span:last-child {
    font-weight: 600;
    color: #1e293b;
}
.aw-withdraw-summary-amount {
    border-top: 1px dashed #cbd5e1;
    margin-top: 4px;
    padding-top: 8px;
}
.aw-withdraw-summary-amount span:last-child {
    color: #059669;
}
.aw-withdraw-methods {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.aw-withdraw-method {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 14px;
    cursor: pointer;
    transition: all 0.15s;
}
.aw-withdraw-method:hover {
    border-color: #94d3e8;
}
.aw-withdraw-method input {
    margin-top: 2px;
}
.aw-withdraw-method-body {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.aw-withdraw-method-title {
    font-size: 13px;
    font-weight: 600;
    color: #1e293b;
}
.aw-withdraw-method-desc {
    font-size: 12px;
    color: #64748b;
}
.aw-withdraw-method.aw-selected {
    border-color: #015C80;
    background: #f0f9ff;
}
.aw-wd-input {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 13px;
}
.aw-withdraw-fee-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 14px;
    margin-top: 4px;
}
.aw-withdraw-fee-row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    padding: 4px 0;
    color: #475569;
}
.aw-withdraw-fee-total {
    border-top: 1px solid #e2e8f0;
    margin-top: 4px;
    padding-top: 8px;
    font-weight: 700;
    color: #1e293b;
}
.aw-withdraw-fee-total span:last-child {
    color: #059669;
}
.aw-withdraw-error {
    color: #dc2626;
    font-size: 12px;
    margin-top: 10px;
    margin-bottom: 0;
}
/* Withdrawal status banners (merchant detail view) */
.aw-claim-withdraw-banner {
    border-radius: 8px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}
.aw-claim-withdraw-banner.aw-wd-pending {
    background: #fffbeb;
    border: 1px solid #fde68a;
    color: #b45309;
}
.aw-claim-withdraw-banner.aw-wd-transferred {
    background: #f0fdfa;
    border: 1px solid #99f6e4;
    color: #0d9488;
}
.aw-claim-withdraw-banner .dashicons {
    font-size: 24px;
    width: 24px;
    height: 24px;
}

/* ========================================
   Claims — Skeleton Loading
   ======================================== */
.aw-skeleton {
    display: inline-block;
    vertical-align: middle;
    height: 13px;
    background: #e2e8f0;
    border-radius: 4px;
    position: relative;
    overflow: hidden;
}
.aw-skeleton::after {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    transform: translateX(-100%);
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.7), transparent);
    animation: aw-skeleton-shimmer 1.4s ease-in-out infinite;
}
@keyframes aw-skeleton-shimmer {
    100% { transform: translateX(100%); }
}
@media (prefers-reduced-motion: reduce) {
    .aw-skeleton::after {
        animation: none;
    }
}
.aw-skeleton-title {
    width: 130px;
    height: 15px;
}
.aw-skeleton-label {
    width: 90px;
}
.aw-skeleton-value {
    width: 140px;
}
/* Vary widths so skeleton rows don't look stamped */
.aw-claim-info-row:nth-child(2n) .aw-skeleton-value {
    width: 100px;
}
.aw-claim-info-row:nth-child(3n) .aw-skeleton-label {
    width: 70px;
}
.aw-skeleton-line {
    display: block;
    height: 14px;
    margin-bottom: 8px;
}
.aw-skeleton-line-sm {
    display: block;
    height: 11px;
}
.aw-skeleton-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 13px 0;
    border-bottom: 1px solid #f1f5f9;
}
.aw-skeleton-row:last-child {
    border-bottom: none;
}

/* ========================================
   Claims — List View
   ======================================== */
.aw-claims-table tbody tr {
    cursor: pointer;
    transition: background 0.15s;
}
.aw-claims-table tbody tr:hover {
    background: #f0f9ff;
}
.aw-claims-table td code {
    font-size: 12px;
    background: #f1f5f9;
    padding: 2px 6px;
    border-radius: 3px;
}

/* ========================================
   Claims — Detail View
   ======================================== */
.aw-claim-detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}
@media (max-width: 960px) {
    .aw-claim-detail-grid {
        grid-template-columns: 1fr;
    }
}

/* Detail info rows */
.aw-claim-info-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #f1f5f9;
    font-size: 13px;
}
.aw-claim-info-row:last-child {
    border-bottom: none;
}
.aw-claim-info-label {
    color: #64748b;
    font-weight: 500;
}
.aw-claim-info-value {
    color: #1e293b;
    font-weight: 600;
    text-align: right;
}

/* Pencairan section */
.aw-claim-pencairan {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 2px solid #e2e8f0;
}
.aw-claim-pencairan-title {
    font-size: 13px;
    font-weight: 700;
    color: #475569;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* System notes */
.aw-claim-note-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 10px;
}
.aw-claim-note-message {
    color: #334155;
    font-size: 13px;
    line-height: 1.5;
    margin-bottom: 6px;
}
.aw-claim-note-meta {
    color: #94a3b8;
    font-size: 11px;
}

/* Disbursed banner */
.aw-claim-disbursed-banner {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}
.aw-claim-disbursed-banner .dashicons {
    color: #16a34a;
    font-size: 24px;
    width: 24px;
    height: 24px;
}
.aw-claim-disbursed-banner span {
    color: #15803d;
    font-size: 13px;
    font-weight: 600;
}

/* Type Badges (list view) */
.aw-claim-type-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.3px;
    white-space: nowrap;
}
.aw-type-klaim {
    background: #eff6ff;
    color: #2563eb;
    border: 1px solid #bfdbfe;
}
.aw-type-kendala {
    background: #fff7ed;
    color: #ea580c;
    border: 1px solid #fed7aa;
}

/* Kendala-specific status badges */
.aw-claim-status-kendala_notified {
    background: #fff7ed;
    color: #ea580c;
    border: 1px solid #fed7aa;
}
.aw-claim-status-kendala_debited {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}
.aw-claim-status-kendala_open {
    background: #f8fafc;
    color: #64748b;
    border: 1px solid #e2e8f0;
}
.aw-claim-status-kendala_paid {
    background: #f0fdf4;
    color: #16a34a;
    border: 1px solid #bbf7d0;
}
.aw-claim-status-kendala_cancelled {
    background: #f8fafc;
    color: #64748b;
    border: 1px solid #e2e8f0;
}

/* ========================================
   Kendala — Bayar Selisih Ongkir card
   ======================================== */
.aw-kendala-pay-card {
    border: 1px solid #fed7aa;
}
.aw-kendala-pay-card .aw-card-header {
    background: #fff7ed;
}
.aw-kendala-pay-amount {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 16px;
}
.aw-kendala-pay-amount-label {
    font-size: 12px;
    font-weight: 700;
    color: #9a3412;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.aw-kendala-pay-amount-value {
    font-size: 22px;
    font-weight: 700;
    color: #dc2626;
}
.aw-kendala-pay-panel {
    margin-top: 14px;
}
.aw-withdraw-method.aw-disabled {
    opacity: 0.6;
    cursor: not-allowed;
}
.aw-kendala-bank-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 12px;
}
.aw-kendala-bank-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 6px 0;
    font-size: 13px;
    color: #475569;
    border-bottom: 1px dashed #e2e8f0;
}
.aw-kendala-bank-row:last-child {
    border-bottom: none;
}
.aw-kendala-bank-row strong {
    color: #1e293b;
    font-size: 14px;
}
.aw-kendala-bank-row .aw-kendala-bank-value {
    display: flex;
    align-items: center;
    gap: 8px;
}
.aw-kendala-copy {
    border: 1px solid #cbd5e1;
    background: #fff;
    border-radius: 4px;
    padding: 2px 6px;
    font-size: 11px;
    cursor: pointer;
    color: #475569;
    line-height: 18px;
}
.aw-kendala-copy:hover {
    border-color: #015C80;
    color: #015C80;
}
.aw-kendala-copy.aw-copied {
    border-color: #16a34a;
    color: #16a34a;
}
.aw-kendala-pay-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}
.aw-kendala-pay-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: none;
    border-radius: 6px;
    padding: 9px 16px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
}
.aw-kendala-pay-btn-wa {
    background: #16a34a;
    color: #fff;
}
.aw-kendala-pay-btn-wa:hover {
    background: #15803d;
    color: #fff;
}
.aw-kendala-pay-btn-primary {
    background: #015C80;
    color: #fff;
}
.aw-kendala-pay-btn-primary:hover {
    background: #01475f;
    color: #fff;
}
.aw-kendala-pay-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}
.aw-kendala-pay-hint {
    font-size: 12px;
    color: #64748b;
    margin: 8px 0 0;
    line-height: 1.6;
}
.aw-kendala-pay-error {
    color: #dc2626;
    font-size: 12px;
    margin: 10px 0 0;
}
.aw-kendala-settled-banner {
    border-radius: 8px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
}
.aw-kendala-settled-banner .dashicons {
    font-size: 24px;
    width: 24px;
    height: 24px;
}
.aw-kendala-pending-banner {
    border-radius: 8px;
    padding: 14px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
}

/* SLA indicators */
.aw-kendala-sla-overdue {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
    margin-left: 6px;
}
.aw-kendala-sla-waiting {
    display: inline-block;
    padding: 2px 6px;
    border-radius: 3px;
    font-size: 11px;
    font-weight: 600;
    background: #fff7ed;
    color: #ea580c;
    border: 1px solid #fed7aa;
    margin-left: 6px;
}

/* Kendala info note */
.aw-kendala-note {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 8px;
    padding: 12px 14px;
    margin-top: 16px;
    font-size: 12px;
    color: #92400e;
    line-height: 1.6;
}
.aw-kendala-note .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
    vertical-align: text-bottom;
    margin-right: 4px;
}

/* Kendala section */
.aw-claim-kendala {
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 8px;
    padding: 12px 16px;
    margin-bottom: 16px;
}
.aw-claim-kendala-label {
    font-size: 11px;
    font-weight: 700;
    color: #9a3412;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}
.aw-claim-kendala-text {
    color: #c2410c;
    font-size: 14px;
    font-weight: 600;
}

/* ========================================
   Claims — Timeline
   ======================================== */
.aw-claim-timeline {
    position: relative;
    padding-left: 30px;
}
.aw-timeline-item {
    position: relative;
    padding-bottom: 24px;
}
.aw-timeline-item:last-child {
    padding-bottom: 0;
}
/* Connecting line */
.aw-timeline-item:before {
    content: '';
    position: absolute;
    left: -23px;
    top: 18px;
    bottom: 0;
    width: 2px;
    background: #e2e8f0;
}
.aw-timeline-item:last-child:before {
    display: none;
}
/* Dot */
.aw-timeline-dot {
    position: absolute;
    left: -30px;
    top: 4px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #cbd5e1;
    border: 3px solid #fff;
    box-shadow: 0 0 0 1px #e2e8f0;
}
/* First (latest) item highlighted */
.aw-timeline-current .aw-timeline-dot {
    background: #015C80;
    width: 16px;
    height: 16px;
    left: -31px;
    top: 3px;
    box-shadow: 0 0 0 2px #015C80, 0 0 0 4px rgba(1, 92, 128, 0.15);
}
.aw-timeline-label {
    font-size: 14px;
    font-weight: 600;
    color: #1e293b;
    margin-bottom: 4px;
}
.aw-timeline-current .aw-timeline-label {
    color: #015C80;
}
.aw-timeline-meta {
    font-size: 12px;
    color: #94a3b8;
}
.aw-timeline-note {
    font-size: 12px;
    color: #64748b;
    margin-top: 4px;
    font-style: italic;
}
</style>

<script>
jQuery(document).ready(function($) {
    var awShipping = window.aw_shipping || {};
    var orderEditBase = '<?php echo esc_js($aw_order_edit_base); ?>';

    // Helpers
    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function formatRupiah(num) {
        num = parseInt(num, 10) || 0;
        return 'Rp ' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function formatDate(dateStr) {
        if (!dateStr) return '-';
        try {
            var d = new Date(dateStr);
            if (isNaN(d.getTime())) return '-';
            return d.toLocaleDateString('id-ID', {
                day: 'numeric', month: 'short', year: 'numeric'
            });
        } catch (e) {
            return dateStr;
        }
    }

    function formatDateTime(dateStr) {
        if (!dateStr) return '-';
        try {
            var d = new Date(dateStr);
            if (isNaN(d.getTime())) return '-';
            return d.toLocaleDateString('id-ID', {
                day: 'numeric', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta'
            }) + ' WIB';
        } catch (e) {
            return dateStr;
        }
    }

    function shortStatusLabel(status) {
        var m = { recommended: 'Menunggu', approved: 'Disetujui', withdrawal_requested: 'Diproses', disbursed: 'Dicairkan', transferred: 'Ditransfer', rejected: 'Ditolak', kendala_open: 'Menunggu', kendala_notified: 'Menunggu Konfirmasi', kendala_debited: 'Selisih Didebit', kendala_paid: 'Sudah Dibayar', kendala_cancelled: 'Dibatalkan' };
        return m[status] || status || '-';
    }
    function getStatusBadgeHtml(status, statusLabel) {
        var cls = 'aw-claim-status-' + (status || 'approved');
        var label = statusLabel || shortStatusLabel(status);
        return '<span class="aw-claim-badge ' + cls + '">' + escHtml(label) + '</span>';
    }

    // ========================================
    // WITHDRAWAL (Pencairan) — shared by list + detail
    // ========================================
    var AW_SAVED_BANK = <?php echo wp_json_encode($aw_saved_bank); ?> || {};
    var AW_WITHDRAWAL_FEE = 3000;
    var AW_FEE_EXEMPT = ['BCA', 'BNI'];
    var awWdCurrent = null;

    function openWithdrawalModal(claim) {
        awWdCurrent = claim;
        var approved = parseInt(claim.approved_amount, 10) || 0;
        $('#aw-wd-claim-number').text(claim.claim_number || '-');
        $('#aw-wd-order-id').text(claim.order_id || '-');
        $('#aw-wd-resi').text(claim.airwaybill || '-');
        $('#aw-wd-approved').text(formatRupiah(approved));

        // Default to the fee-free balance method each time.
        $('input[name="aw-wd-method"][value="balance"]').prop('checked', true);

        // Pre-fill bank fields from the last-used details.
        if (AW_SAVED_BANK && AW_SAVED_BANK.bank_code) {
            $('#aw-wd-bank').val(AW_SAVED_BANK.bank_code);
            $('#aw-wd-account-number').val(AW_SAVED_BANK.account_number || '');
            $('#aw-wd-account-name').val(AW_SAVED_BANK.account_name || '');
        }

        $('#aw-withdraw-error').hide().text('');
        awWdRecalc();
        $('#aw-withdraw-modal').show();
    }

    function closeWithdrawalModal() {
        $('#aw-withdraw-modal').hide();
    }

    function awWdRecalc() {
        var method = $('input[name="aw-wd-method"]:checked').val();
        var approved = awWdCurrent ? (parseInt(awWdCurrent.approved_amount, 10) || 0) : 0;
        var fee = 0;

        if (method === 'bank') {
            $('#aw-withdraw-bank-fields').show();
            var code = $('#aw-wd-bank').val();
            if (code && AW_FEE_EXEMPT.indexOf(code) === -1) {
                fee = AW_WITHDRAWAL_FEE;
            }
        } else {
            $('#aw-withdraw-bank-fields').hide();
        }

        var net = Math.max(0, approved - fee);
        $('#aw-wd-fee-approved').text(formatRupiah(approved));
        $('#aw-wd-fee-admin').text(formatRupiah(fee));
        $('#aw-wd-fee-net').text(formatRupiah(net));

        // Highlight the selected method card.
        $('.aw-withdraw-method').removeClass('aw-selected');
        $('input[name="aw-wd-method"]:checked').closest('.aw-withdraw-method').addClass('aw-selected');
    }

    function awWdSubmit() {
        if (!awWdCurrent) return;
        var method = $('input[name="aw-wd-method"]:checked').val();
        var $err = $('#aw-withdraw-error');
        $err.hide().text('');

        var data = {
            action: 'aw_shipping_request_claim_withdrawal',
            _wpnonce: awShipping._wpnonce,
            claim_id: awWdCurrent.id,
            method: method
        };

        if (method === 'bank') {
            var bankCode = $('#aw-wd-bank').val();
            var accNum = $.trim($('#aw-wd-account-number').val());
            var accName = $.trim($('#aw-wd-account-name').val());
            if (!bankCode || !accNum || !accName) {
                $err.text('Nama bank, nomor rekening, dan nama pemilik rekening wajib diisi.').show();
                return;
            }
            data.bank_code = bankCode;
            data.account_number = accNum;
            data.account_name = accName;
        }

        var $btn = $('#aw-withdraw-submit');
        $btn.prop('disabled', true).html('Memproses...');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: data,
            success: function(response) {
                if (response.success) {
                    window.location.reload();
                } else {
                    $err.text((response.data && response.data.message) ? response.data.message : 'Gagal mengajukan pencairan.').show();
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-money-alt"></span> Ajukan Pencairan');
                }
            },
            error: function() {
                $err.text('Terjadi kesalahan. Silakan coba lagi.').show();
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-money-alt"></span> Ajukan Pencairan');
            }
        });
    }

    // Modal event bindings (bound once).
    $('#aw-withdraw-close, #aw-withdraw-cancel, #aw-withdraw-modal .aw-modal-overlay').on('click', closeWithdrawalModal);
    $('input[name="aw-wd-method"]').on('change', awWdRecalc);
    $('#aw-wd-bank').on('change', awWdRecalc);
    $('#aw-withdraw-submit').on('click', awWdSubmit);

    // ========================================
    // KENDALA PAYMENT (selisih ongkir) — shared by list + detail
    // ========================================
    var awKpPollInterval = null;
    var awKpPaid = false;
    var awKpClaim = null;      // the kendala item currently being paid
    var awKpInfo = null;       // /claims/payment/info payload
    var AW_METHOD_LABELS = { bank_transfer: 'Transfer Bank', duitku: 'QRIS / E-wallet', balance: 'Saldo My Balance' };

    function isKendalaPayable(item) {
        if (!item) return false;
        if (typeof item.payable !== 'undefined') return !!item.payable;
        var paid = item.payment && item.payment.status === 'paid';
        return (item.status === 'kendala_open' || item.status === 'kendala_notified') && !paid;
    }

    function hasPendingInvoice(item) {
        var p = item && item.payment;
        if (!p || p.status !== 'pending' || p.method !== 'duitku') return false;
        if (!p.expires_at) return true;
        var d = new Date(p.expires_at);
        return isNaN(d.getTime()) ? true : d.getTime() > Date.now();
    }

    function formatDateTimeLong(dateStr) {
        if (!dateStr) return '-';
        var d = new Date(dateStr);
        if (isNaN(d.getTime())) return '-';
        return d.toLocaleString('id-ID', {
            weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
            hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta'
        }) + ' WIB';
    }

    function copyText(text, $btn) {
        var done = function() {
            if ($btn) {
                var orig = $btn.data('orig') || $btn.text();
                $btn.data('orig', orig).addClass('aw-copied').text('Tersalin');
                setTimeout(function() { $btn.removeClass('aw-copied').text(orig); }, 1600);
            }
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, function() { fallbackCopy(text); done(); });
        } else {
            fallbackCopy(text);
            done();
        }
    }
    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'absolute';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
    }
    $(document).on('click', '.aw-kendala-copy', function() {
        copyText(String($(this).data('copy') || ''), $(this));
    });

    // ---- QRIS modal ----
    function renderKendalaQr(qrString) {
        var $wrap = $('#aw-kp-qr-wrap');
        var $openBtn = $('#aw-kp-open-payment');
        var canvas = document.getElementById('aw-kp-qr-canvas');

        if (qrString && typeof QRious !== 'undefined' && canvas) {
            try {
                new QRious({
                    element: canvas,
                    value: String(qrString),
                    size: 220,
                    level: 'M',
                    background: '#ffffff',
                    foreground: '#000000'
                });
                $wrap.show();
                // Keep the payment-page link available as a mobile fallback.
                $openBtn.toggle(!!$('#aw-kp-payment-url').val());
                return;
            } catch (e) {
                if (window.console && console.error) {
                    console.error('AgenWebsite: kendala QR render failed', e);
                }
            }
        }
        $wrap.hide();
        $openBtn.toggle(!!$('#aw-kp-payment-url').val());
    }

    function openKendalaPaymentModal(claim, data) {
        awKpPaid = false;
        awKpClaim = claim;
        $('#aw-kendala-payment-modal .aw-modal-header-payment h3')
            .html('<span class="dashicons dashicons-clock"></span> Menunggu Pembayaran');
        $('.aw-kp-message, .aw-kp-expiry').show();
        $('#aw-kp-check-status').show();
        $('#aw-kp-recreate').hide();
        $('#aw-kp-close-btn').text('Tutup');

        var amount = data.amount || claim.selisih_ongkir || 0;
        $('#aw-kp-claim-number').text(claim.claim_number || '-');
        $('#aw-kp-amount').text(formatRupiah(amount));
        $('#aw-kp-total').text(formatRupiah(amount));
        $('#aw-kp-expires').text(formatDateTimeLong(data.expires_at));
        $('#aw-kp-claim-id').val(claim.id || '');
        $('#aw-kp-payment-url').val(data.payment_url || '');

        $('#aw-kp-status-display').hide();
        $('#aw-kp-status-checking, #aw-kp-status-success, #aw-kp-status-pending').hide();

        renderKendalaQr(data.qr_string || '');

        $('#aw-kendala-payment-modal').show();
        startKendalaPolling();
    }

    function closeKendalaPaymentModal() {
        if (awKpPollInterval) { clearInterval(awKpPollInterval); awKpPollInterval = null; }
        if (awKpPaid) {
            window.location.reload();
            return;
        }
        $('#aw-kendala-payment-modal').hide();
    }

    function startKendalaPolling() {
        if (awKpPollInterval) { clearInterval(awKpPollInterval); }
        awKpPollInterval = setInterval(function() { checkKendalaPayment(true); }, 5000);
    }

    function showKendalaModalExpired(message) {
        if (awKpPollInterval) { clearInterval(awKpPollInterval); awKpPollInterval = null; }
        $('#aw-kendala-payment-modal .aw-modal-header-payment h3')
            .html('<span class="dashicons dashicons-dismiss"></span> Pembayaran Tidak Selesai');
        $('.aw-kp-message, #aw-kp-qr-wrap, .aw-kp-expiry').hide();
        $('#aw-kp-status-display').show();
        $('#aw-kp-status-checking, #aw-kp-status-success').hide();
        $('#aw-kp-status-pending-text').text(message || 'Invoice QRIS sudah kedaluwarsa. Buat QRIS baru untuk melanjutkan.');
        $('#aw-kp-status-pending').show();
        $('#aw-kp-check-status, #aw-kp-open-payment').hide();
        $('#aw-kp-recreate').show();
    }

    function checkKendalaPayment(silent) {
        var claimId = $('#aw-kp-claim-id').val();
        if (!claimId) { return; }

        var $checkBtn = null, checkBtnHtml = null;
        if (!silent) {
            $('#aw-kp-status-display').show();
            $('#aw-kp-status-success, #aw-kp-status-pending').hide();
            $('#aw-kp-status-checking').show();
            $checkBtn = $('#aw-kp-check-status');
            checkBtnHtml = $checkBtn.html();
            $checkBtn.prop('disabled', true)
                .html('<span class="spinner is-active" style="float:none;width:16px;height:16px;margin:0 4px 0 0;vertical-align:middle;"></span> Memeriksa...');
        }

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_check_kendala_payment',
                _wpnonce: awShipping._wpnonce,
                claim_id: claimId
            },
            success: function(response) {
                $('#aw-kp-status-checking').hide();
                if (!response.success || !response.data) { return; }

                var st = String(response.data.payment_status || '').toLowerCase();
                if (st === 'paid') {
                    if (awKpPollInterval) { clearInterval(awKpPollInterval); awKpPollInterval = null; }
                    awKpPaid = true;
                    $('#aw-kendala-payment-modal .aw-modal-header-payment h3')
                        .html('<span class="dashicons dashicons-yes-alt"></span> Pembayaran Berhasil');
                    $('.aw-kp-message, #aw-kp-qr-wrap, .aw-kp-expiry').hide();
                    $('#aw-kp-status-display').show();
                    $('#aw-kp-status-checking, #aw-kp-status-pending').hide();
                    $('#aw-kp-status-success').show();
                    $('#aw-kp-check-status, #aw-kp-open-payment, #aw-kp-recreate').hide();
                    $('#aw-kp-close-btn').text('Tutup & Muat Ulang');
                } else if (st === 'expired' || st === 'failed') {
                    showKendalaModalExpired(st === 'failed'
                        ? 'Pembayaran gagal diproses. Buat QRIS baru untuk mencoba lagi.'
                        : 'Invoice QRIS sudah kedaluwarsa. Buat QRIS baru untuk melanjutkan.');
                } else if (!silent) {
                    $('#aw-kp-status-display').show();
                    $('#aw-kp-status-pending-text').text('Pembayaran belum diterima. Silakan selesaikan pembayaran.');
                    $('#aw-kp-status-pending').show();
                }
            },
            complete: function() {
                $('#aw-kp-status-checking').hide();
                if ($checkBtn) { $checkBtn.prop('disabled', false).html(checkBtnHtml); }
            }
        });
    }

    function createKendalaDuitku(claim, $btn, onError) {
        var origHtml = $btn ? $btn.html() : null;
        if ($btn) { $btn.prop('disabled', true).html('Membuat QRIS...'); }
        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_create_kendala_duitku',
                _wpnonce: awShipping._wpnonce,
                claim_id: claim.id
            },
            success: function(response) {
                if (response.success && response.data) {
                    openKendalaPaymentModal(claim, response.data);
                } else if (onError) {
                    onError((response.data && response.data.message) ? response.data.message : 'Gagal membuat pembayaran QRIS.');
                }
            },
            error: function() {
                if (onError) { onError('Terjadi kesalahan. Silakan coba lagi.'); }
            },
            complete: function() {
                if ($btn) { $btn.prop('disabled', false).html(origHtml); }
            }
        });
    }

    $('#aw-kp-close, #aw-kp-close-btn, #aw-kendala-payment-modal .aw-modal-overlay').on('click', closeKendalaPaymentModal);
    $('#aw-kp-check-status').on('click', function() { checkKendalaPayment(false); });
    $('#aw-kp-open-payment').on('click', function() {
        var url = $('#aw-kp-payment-url').val();
        if (url) { window.open(url, '_blank'); }
    });
    $('#aw-kp-recreate').on('click', function() {
        if (!awKpClaim) return;
        var $btn = $(this);
        createKendalaDuitku(awKpClaim, $btn, function(msg) {
            $('#aw-kp-status-pending-text').text(msg);
        });
    });

    <?php if ($claim_id) : ?>
    // ========================================
    // DETAIL VIEW
    // ========================================
    loadClaimDetail('<?php echo esc_js($claim_id); ?>');

    function loadClaimDetail(claimId) {
        $('#aw-claim-detail-loading').show();
        $('#aw-claim-detail-content, #aw-claim-detail-error').hide();

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_claim',
                _wpnonce: awShipping._wpnonce,
                claim_id: claimId
            },
            success: function(response) {
                $('#aw-claim-detail-loading').hide();

                if (response.success && response.data) {
                    var detail = response.data;
                    if (detail.dispute_type === 'kendala') {
                        $('#aw-claim-detail-type').text('Kendala');
                        $('#aw-claim-detail-desc').text('Detail kendala pengiriman');
                        renderKendalaDetail(detail);
                    } else {
                        $('#aw-claim-detail-type').text('Klaim');
                        $('#aw-claim-detail-desc').text('Detail klaim paket');
                        renderClaimDetail(detail);
                    }
                    $('#aw-claim-detail-content').show();
                } else {
                    $('#aw-claim-detail-error-text').text(
                        (response.data && response.data.message) ? response.data.message : 'Gagal memuat detail klaim.'
                    );
                    $('#aw-claim-detail-error').show();
                }
            },
            error: function() {
                $('#aw-claim-detail-loading').hide();
                $('#aw-claim-detail-error').show();
            }
        });
    }

    function renderClaimDetail(claim) {
        // Update header
        $('#aw-claim-number').text(claim.claim_number || '-');
        $('#aw-claim-header-badge').html(getStatusBadgeHtml(claim.status, claim.status_label));

        var html = '';

        // Disbursed banner — top of the detail view
        if (claim.status === 'disbursed' && claim.approved_amount) {
            html += '<div class="aw-claim-disbursed-banner">';
            html += '<span class="dashicons dashicons-yes-alt"></span>';
            html += '<span>Klaim sebesar ' + formatRupiah(claim.approved_amount) + ' telah dicairkan ke saldo Balance kamu.</span>';
            html += '</div>';
        }

        // Approved — show the "Ajukan Pencairan Klaim" CTA.
        if (claim.status === 'approved') {
            html += '<div class="aw-withdraw-cta">';
            html += '<span class="aw-withdraw-cta-text">Klaim disetujui. Ajukan pencairan dana ke saldo Balance atau rekening bank kamu.</span>';
            html += '<button type="button" class="aw-withdraw-btn" id="aw-claim-request-withdrawal"><span class="dashicons dashicons-money-alt"></span> Ajukan Pencairan Klaim</button>';
            html += '</div>';
        }

        // Withdrawal requested — pending banner.
        if (claim.status === 'withdrawal_requested' && claim.withdrawal) {
            var w = claim.withdrawal;
            var dest = (w.method === 'bank')
                ? ('rekening ' + (w.bank_name || '-') + ' ' + (w.account_number_masked || '') + ' a.n. ' + (w.account_name || '-'))
                : 'saldo Balance kamu';
            html += '<div class="aw-claim-withdraw-banner aw-wd-pending">';
            html += '<span class="dashicons dashicons-clock"></span>';
            html += '<span>Permintaan pencairan ke ' + escHtml(dest) + ' sedang diproses admin.</span>';
            html += '</div>';
        }

        // Transferred to bank — success banner.
        if (claim.status === 'transferred' && claim.withdrawal) {
            var wt = claim.withdrawal;
            var netAmt = (wt.net_amount != null) ? wt.net_amount : claim.approved_amount;
            html += '<div class="aw-claim-withdraw-banner aw-wd-transferred">';
            html += '<span class="dashicons dashicons-yes-alt"></span>';
            html += '<span>Dana klaim ' + formatRupiah(netAmt) + ' telah ditransfer ke rekening ' + escHtml((wt.bank_name || '') + ' ' + (wt.account_number_masked || '')) + '.</span>';
            html += '</div>';
        }

        // Two-column grid: LEFT (Detail Paket) + RIGHT (Detail Klaim)
        html += '<div class="aw-claim-detail-grid">';

        // LEFT — Detail Paket
        html += '<div class="aw-fulfillment-card">';
        html += '<div class="aw-card-header"><h3><span class="dashicons dashicons-archive"></span> Detail Paket</h3></div>';
        html += '<div class="aw-card-body">';
        html += infoRow('Order ID', '<code>' + escHtml(claim.order_id || '-') + '</code>');
        html += infoRow('No. Ticketing', escHtml(claim.no_ticketing || '-'));
        html += infoRow('Referensi Everpro', escHtml(claim.everpro_reference || '-'));
        html += infoRow('Kurir', escHtml((claim.courier || '').toUpperCase()) + (claim.service_code ? ' (' + escHtml(claim.service_code) + ')' : ''));
        html += infoRow('Resi', '<code>' + escHtml(claim.airwaybill || '-') + '</code>');
        html += infoRow('Jenis Klaim', escHtml(claim.jenis_klaim || '-'));
        html += infoRow('Origin', escHtml(claim.origin || '-'));
        html += infoRow('Destination', escHtml(claim.destination || '-'));

        // Pencairan sub-section
        html += '<div class="aw-claim-pencairan">';
        html += '<div class="aw-claim-pencairan-title">Estimasi Pencairan Klaim</div>';
        html += infoRow('Pengajuan Klaim', formatRupiah(claim.submitted_amount));
        html += infoRow('Klaim Disetujui', formatRupiah(claim.approved_amount));
        html += '</div>';

        html += '</div></div>';

        // RIGHT — Detail Klaim (kendala + timeline)
        html += '<div class="aw-fulfillment-card">';
        html += '<div class="aw-card-header"><h3><span class="dashicons dashicons-backup"></span> Detail Klaim</h3></div>';
        html += '<div class="aw-card-body">';

        // Kendala
        if (claim.kendala) {
            html += '<div class="aw-claim-kendala">';
            html += '<div class="aw-claim-kendala-label">Kendala</div>';
            html += '<div class="aw-claim-kendala-text">' + escHtml(claim.kendala) + '</div>';
            html += '</div>';
        }

        // Timeline
        if (claim.timeline && claim.timeline.length > 0) {
            html += '<div class="aw-claim-timeline">';

            $.each(claim.timeline, function(i, entry) {
                var currentClass = (i === 0) ? ' aw-timeline-current' : '';
                html += '<div class="aw-timeline-item' + currentClass + '">';
                html += '<div class="aw-timeline-dot"></div>';
                html += '<div class="aw-timeline-content">';
                html += '<div class="aw-timeline-label">' + escHtml(shortStatusLabel(entry.status)) + '</div>';
                html += '<div class="aw-timeline-meta">' + formatDateTime(entry.changed_at);
                if (entry.changed_by) {
                    html += ' &middot; Updated by ' + escHtml(entry.changed_by);
                }
                html += '</div>';
                html += '</div>'; // .aw-timeline-content
                html += '</div>'; // .aw-timeline-item
            });

            html += '</div>'; // .aw-claim-timeline
        }

        html += '</div></div>';

        html += '</div>'; // .aw-claim-detail-grid

        $('#aw-claim-detail-content').html(html);

        // Wire the "Ajukan Pencairan Klaim" button (present only when approved).
        $('#aw-claim-request-withdrawal').on('click', function() {
            openWithdrawalModal(claim);
        });
    }

    function infoRow(label, value) {
        return '<div class="aw-claim-info-row">'
            + '<span class="aw-claim-info-label">' + escHtml(label) + '</span>'
            + '<span class="aw-claim-info-value">' + value + '</span>'
            + '</div>';
    }

    function renderKendalaDetail(item) {
        // Update header
        $('#aw-claim-number').text(item.claim_number || '-');
        $('#aw-claim-header-badge').html(getStatusBadgeHtml(item.status, item.status_label));

        var html = '';
        var payable = isKendalaPayable(item);
        var payment = item.payment || {};

        // Settled banner (paid by transfer / QRIS, or debited from balance)
        if (!payable && (item.status === 'kendala_paid' || item.status === 'kendala_debited' || payment.status === 'paid')) {
            var methodLabel = payment.method_label || AW_METHOD_LABELS[payment.method] || (item.status === 'kendala_debited' ? 'Saldo My Balance' : '');
            var paidAt = payment.paid_at ? formatDateTime(payment.paid_at) : '';
            html += '<div class="aw-kendala-settled-banner">';
            html += '<span class="dashicons dashicons-yes-alt"></span>';
            html += '<span>Selisih ongkir ' + formatRupiah(payment.amount || item.selisih_ongkir) + ' sudah lunas'
                + (methodLabel ? ' via ' + escHtml(methodLabel) : '')
                + (paidAt ? ' pada ' + escHtml(paidAt) : '') + '.'
                + (payment.double_payment ? ' Pembayaran diterima setelah saldo didebit — nominalnya sudah dikreditkan kembali ke saldo Balance kamu.' : '')
                + '</span>';
            html += '</div>';
        }

        // Pending QRIS invoice — offer to continue it
        if (payable && hasPendingInvoice(item)) {
            html += '<div class="aw-kendala-pending-banner">';
            html += '<span><span class="dashicons dashicons-clock" style="vertical-align: text-bottom;"></span> Ada pembayaran QRIS yang masih menunggu (berlaku s/d ' + escHtml(formatDateTime(payment.expires_at)) + ').</span>';
            html += '<button type="button" class="aw-kendala-pay-btn aw-kendala-pay-btn-primary" id="aw-kendala-resume-qris"><span class="dashicons dashicons-smartphone"></span> Lanjutkan pembayaran QRIS</button>';
            html += '</div>';
        }

        // Two-column grid
        html += '<div class="aw-claim-detail-grid">';

        // LEFT — Detail Pengiriman
        html += '<div class="aw-fulfillment-card">';
        html += '<div class="aw-card-header"><h3><span class="dashicons dashicons-archive"></span> Detail Pengiriman</h3></div>';
        html += '<div class="aw-card-body">';
        var orderIdTrim = (item.order_id || '').split('-').pop();
        var orderLink = (orderEditBase && orderIdTrim) ? (orderEditBase + encodeURIComponent(orderIdTrim)) : '';
        html += infoRow('Order ID', orderLink
            ? '<a href="' + orderLink + '" target="_blank" rel="noopener" style="color:#015C80;"><code>' + escHtml(orderIdTrim) + '</code></a>'
            : '<code>' + escHtml(orderIdTrim || '-') + '</code>');
        html += infoRow('Resi', '<code>' + escHtml(item.airwaybill || '-') + '</code>');
        html += infoRow('Kurir', escHtml((item.courier || '').toUpperCase()));
        html += infoRow('Tanggal', formatDate(item.created_at || item.createdAt));
        html += infoRow('Status', getStatusBadgeHtml(item.status, item.status_label));
        html += '</div></div>';

        // RIGHT — Detail Kendala
        html += '<div class="aw-fulfillment-card">';
        html += '<div class="aw-card-header"><h3><span class="dashicons dashicons-warning"></span> Detail Kendala</h3></div>';
        html += '<div class="aw-card-body">';

        // Kendala reason
        if (item.kendala) {
            html += '<div class="aw-claim-kendala">';
            html += '<div class="aw-claim-kendala-label">Alasan Kendala</div>';
            html += '<div class="aw-claim-kendala-text">' + escHtml(item.kendala) + '</div>';
            html += '</div>';
        }

        // Selisih ongkir
        html += infoRow('Selisih Ongkir', '<strong style="color: ' + (payable ? '#dc2626' : '#16a34a') + ';">' + formatRupiah(item.selisih_ongkir) + '</strong>');

        // Category-specific comparison (weight / origin / destination)
        var kendalaCategory = item.kendala_category || 'weight';
        if (kendalaCategory === 'origin') {
            if (item.value_seller) {
                html += infoRow('Alamat Pengirim (Seller)', escHtml(item.value_seller));
            }
            if (item.value_courier) {
                html += infoRow('Alamat Pengirim (Jasa Kirim)', escHtml(item.value_courier));
            }
        } else if (kendalaCategory === 'destination') {
            if (item.value_seller) {
                html += infoRow('Alamat Tujuan (Seller)', escHtml(item.value_seller));
            }
            if (item.value_courier) {
                html += infoRow('Alamat Tujuan (Jasa Kirim)', escHtml(item.value_courier));
            }
        } else {
            // weight (default)
            if (item.weight_seller != null) {
                html += infoRow('Berat Pengirim', escHtml(item.weight_seller + ' kg'));
            }
            if (item.weight_courier != null) {
                html += infoRow('Berat Jasa Kirim', escHtml(item.weight_courier + ' kg'));
            }
        }

        // SLA deadline
        var slaHtml = formatDate(item.sla_due_at);
        if (payable && item.overdue) {
            slaHtml += ' <span class="aw-kendala-sla-overdue">Terlewat</span>';
        } else if (item.status === 'kendala_notified') {
            slaHtml += ' <span class="aw-kendala-sla-waiting">Menunggu konfirmasi</span>';
        }
        html += infoRow('Batas Konfirmasi', slaHtml);

        // Informational note
        html += '<div class="aw-kendala-note">';
        html += '<span class="dashicons dashicons-info-outline"></span> ';
        if (payable) {
            html += 'Selisih ongkir dapat dibayar dengan <strong>transfer bank</strong>, <strong>QRIS / e-wallet</strong>, atau <strong>potong saldo Balance</strong> (lihat kartu Bayar Selisih Ongkir di bawah). '
                + 'Jika tidak dibayar atau dikonfirmasi sebelum batas waktu, selisih ongkir akan didebit dari saldo Balance Anda. Riwayat debit dapat dilihat di menu <strong>RIWAYAT SALDO</strong>.';
        } else {
            html += 'Kendala ini sudah selesai. Riwayat pembayaran dan debit dapat dilihat di menu <strong>RIWAYAT SALDO</strong>.';
        }
        html += '</div>';

        // Timeline
        if (item.timeline && item.timeline.length > 0) {
            html += '<div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e2e8f0;">';
            html += '<div class="aw-claim-pencairan-title">Timeline</div>';
            html += '<div class="aw-claim-timeline">';

            $.each(item.timeline, function(i, entry) {
                var currentClass = (i === 0) ? ' aw-timeline-current' : '';
                var entryLabel = entry.status_label || shortStatusLabel(entry.status);
                html += '<div class="aw-timeline-item' + currentClass + '">';
                html += '<div class="aw-timeline-dot"></div>';
                html += '<div class="aw-timeline-content">';
                html += '<div class="aw-timeline-label">' + escHtml(entryLabel) + '</div>';
                html += '<div class="aw-timeline-meta">' + formatDateTime(entry.changed_at) + '</div>';
                html += '</div>';
                html += '</div>';
            });

            html += '</div>'; // .aw-claim-timeline
            html += '</div>';
        }

        html += '</div></div>'; // card body + card

        html += '</div>'; // .aw-claim-detail-grid

        // ---- Bayar Selisih Ongkir card ----
        if (payable) {
            html += '<div class="aw-fulfillment-card aw-card-full-width aw-kendala-pay-card" id="bayar" style="margin-top: 20px;">';
            html += '<div class="aw-card-header"><h3><span class="dashicons dashicons-money-alt"></span> Bayar Selisih Ongkir</h3></div>';
            html += '<div class="aw-card-body" id="aw-kendala-pay-body">';
            html += '<div class="aw-kendala-pay-amount"><span class="aw-kendala-pay-amount-label">Total yang harus dibayar</span><span class="aw-kendala-pay-amount-value">' + formatRupiah(item.selisih_ongkir) + '</span></div>';
            html += '<div id="aw-kendala-pay-loading"><span class="aw-skeleton" style="width: 60%; height: 16px;"></span><br><span class="aw-skeleton" style="width: 40%; height: 16px; margin-top: 10px;"></span></div>';
            html += '<div id="aw-kendala-pay-content" style="display: none;"></div>';
            html += '<p class="aw-kendala-pay-error" id="aw-kendala-pay-error" style="display: none;"></p>';
            html += '</div></div>';
        }

        $('#aw-claim-detail-content').html(html);

        $('#aw-kendala-resume-qris').on('click', function() {
            openKendalaPaymentModal(item, {
                amount: payment.amount || item.selisih_ongkir,
                payment_url: payment.payment_url,
                qr_string: payment.qr_string,
                expires_at: payment.expires_at
            });
        });

        if (payable) {
            loadKendalaPaymentInfo(item);
            if (window.location.hash === '#bayar') {
                setTimeout(function() {
                    var el = document.getElementById('bayar');
                    if (el && el.scrollIntoView) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                }, 50);
            }
        }
    }

    function loadKendalaPaymentInfo(item) {
        $('#aw-kendala-pay-loading').show();
        $('#aw-kendala-pay-content').hide();
        $('#aw-kendala-pay-error').hide().text('');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_kendala_payment_info',
                _wpnonce: awShipping._wpnonce,
                claim_id: item.id
            },
            success: function(response) {
                $('#aw-kendala-pay-loading').hide();
                if (response.success && response.data) {
                    awKpInfo = response.data;
                    renderKendalaPayOptions(item, response.data);
                    $('#aw-kendala-pay-content').show();
                } else {
                    $('#aw-kendala-pay-error').text((response.data && response.data.message) ? response.data.message : 'Gagal memuat informasi pembayaran.').show();
                }
            },
            error: function() {
                $('#aw-kendala-pay-loading').hide();
                $('#aw-kendala-pay-error').text('Gagal memuat informasi pembayaran. Silakan muat ulang halaman.').show();
            }
        });
    }

    function renderKendalaPayOptions(item, info) {
        var bank = info.bank || {};
        var balance = info.balance || {};
        var duitkuEnabled = (typeof info.duitku_enabled === 'undefined') ? true : !!info.duitku_enabled;
        var balanceOk = !!balance.sufficient;
        var canPay = <?php echo current_user_can(aw_shipping_settings_cap()) ? 'true' : 'false'; ?>;
        var amount = item.selisih_ongkir || 0;

        var html = '';
        html += '<div class="aw-form-group"><label>Pilih Metode Pembayaran</label>';
        html += '<div class="aw-withdraw-methods" id="aw-kendala-methods">';

        html += '<label class="aw-withdraw-method aw-selected">';
        html += '<input type="radio" name="aw-kp-method" value="bank_transfer" checked>';
        html += '<span class="aw-withdraw-method-body"><span class="aw-withdraw-method-title">Transfer Bank</span>';
        html += '<span class="aw-withdraw-method-desc">Transfer ke rekening ' + escHtml(bank.bank_name || 'BCA') + ' AgenWebsite, lalu konfirmasi via WhatsApp</span></span>';
        html += '</label>';

        html += '<label class="aw-withdraw-method' + (duitkuEnabled ? '' : ' aw-disabled') + '">';
        html += '<input type="radio" name="aw-kp-method" value="duitku"' + (duitkuEnabled ? '' : ' disabled') + '>';
        html += '<span class="aw-withdraw-method-body"><span class="aw-withdraw-method-title">QRIS / E-wallet</span>';
        html += '<span class="aw-withdraw-method-desc">' + (duitkuEnabled ? 'Scan QRIS dengan GoPay, OVO, DANA, ShopeePay, atau m-banking &middot; terkonfirmasi otomatis' : 'Sementara tidak tersedia') + '</span></span>';
        html += '</label>';

        html += '<label class="aw-withdraw-method' + (balanceOk ? '' : ' aw-disabled') + '">';
        html += '<input type="radio" name="aw-kp-method" value="balance"' + (balanceOk ? '' : ' disabled') + '>';
        html += '<span class="aw-withdraw-method-body"><span class="aw-withdraw-method-title">Saldo My Balance</span>';
        html += '<span class="aw-withdraw-method-desc">' + (balanceOk
            ? 'Potong langsung dari saldo (tersedia ' + formatRupiah(balance.available) + ') &middot; lunas seketika'
            : 'Saldo tidak mencukupi (' + formatRupiah(balance.available) + ')') + '</span></span>';
        html += '</label>';

        html += '</div></div>';

        // Panels
        html += '<div class="aw-kendala-pay-panel" data-method="bank_transfer">';
        html += '<div class="aw-kendala-bank-box">';
        html += '<div class="aw-kendala-bank-row"><span>Bank</span><span class="aw-kendala-bank-value"><strong>' + escHtml(bank.bank_name || '-') + '</strong></span></div>';
        html += '<div class="aw-kendala-bank-row"><span>Nomor Rekening</span><span class="aw-kendala-bank-value"><strong>' + escHtml(bank.account_number || '-') + '</strong><button type="button" class="aw-kendala-copy" data-copy="' + escHtml(bank.account_number || '') + '">Salin</button></span></div>';
        html += '<div class="aw-kendala-bank-row"><span>Atas Nama</span><span class="aw-kendala-bank-value"><strong>' + escHtml(bank.account_name || '-') + '</strong><button type="button" class="aw-kendala-copy" data-copy="' + escHtml(bank.account_name || '') + '">Salin</button></span></div>';
        html += '<div class="aw-kendala-bank-row"><span>Nominal Transfer</span><span class="aw-kendala-bank-value"><strong style="color:#dc2626;">' + formatRupiah(amount) + '</strong><button type="button" class="aw-kendala-copy" data-copy="' + escHtml(String(parseInt(amount, 10) || 0)) + '">Salin</button></span></div>';
        html += '</div>';
        html += '<div class="aw-kendala-pay-actions">';
        if (info.confirm_whatsapp_url) {
            html += '<a class="aw-kendala-pay-btn aw-kendala-pay-btn-wa" href="' + escHtml(info.confirm_whatsapp_url) + '" target="_blank" rel="noopener"><span class="dashicons dashicons-whatsapp"></span> Konfirmasi Transfer via WhatsApp</a>';
        }
        html += '</div>';
        html += '<p class="aw-kendala-pay-hint">Setelah transfer, konfirmasi via WhatsApp dengan menyertakan bukti transfer dan nomor kendala <strong>' + escHtml(item.claim_number || '') + '</strong>. Tim kami akan menandai lunas setelah dana diterima.</p>';
        html += '</div>';

        html += '<div class="aw-kendala-pay-panel" data-method="duitku" style="display: none;">';
        html += '<div class="aw-kendala-pay-actions">';
        html += '<button type="button" class="aw-kendala-pay-btn aw-kendala-pay-btn-primary" id="aw-kendala-pay-qris"' + (canPay ? '' : ' disabled') + '><span class="dashicons dashicons-smartphone"></span> Bayar via QRIS</button>';
        html += '</div>';
        html += '<p class="aw-kendala-pay-hint">' + (canPay
            ? 'QRIS berlaku 60 menit. Pembayaran terkonfirmasi otomatis dan status kendala langsung berubah menjadi <strong>Sudah Dibayar</strong>.'
            : 'Pembuatan pembayaran QRIS hanya dapat dilakukan oleh administrator toko.') + '</p>';
        html += '</div>';

        html += '<div class="aw-kendala-pay-panel" data-method="balance" style="display: none;">';
        html += '<div class="aw-kendala-pay-actions">';
        html += '<button type="button" class="aw-kendala-pay-btn aw-kendala-pay-btn-primary" id="aw-kendala-pay-balance"' + ((canPay && balanceOk) ? '' : ' disabled') + '><span class="dashicons dashicons-money-alt"></span> Bayar dari Saldo</button>';
        html += '</div>';
        html += '<p class="aw-kendala-pay-hint">' + (canPay
            ? 'Saldo Balance akan dipotong ' + formatRupiah(amount) + ' dan kendala langsung dinyatakan lunas.'
            : 'Pembayaran dari saldo hanya dapat dilakukan oleh administrator toko.') + '</p>';
        html += '</div>';

        $('#aw-kendala-pay-content').html(html);

        // Method switching
        $('input[name="aw-kp-method"]').on('change', function() {
            var m = $(this).val();
            $('#aw-kendala-methods .aw-withdraw-method').removeClass('aw-selected');
            $(this).closest('.aw-withdraw-method').addClass('aw-selected');
            $('.aw-kendala-pay-panel').hide();
            $('.aw-kendala-pay-panel[data-method="' + m + '"]').show();
            $('#aw-kendala-pay-error').hide().text('');
        });

        $('#aw-kendala-pay-qris').on('click', function() {
            var $btn = $(this);
            $('#aw-kendala-pay-error').hide().text('');
            createKendalaDuitku(item, $btn, function(msg) {
                $('#aw-kendala-pay-error').text(msg).show();
            });
        });

        $('#aw-kendala-pay-balance').on('click', function() {
            if (!window.confirm('Potong saldo Balance sebesar ' + formatRupiah(amount) + ' untuk melunasi kendala ' + (item.claim_number || '') + '?')) {
                return;
            }
            var $btn = $(this);
            var origHtml = $btn.html();
            $btn.prop('disabled', true).html('Memproses...');
            $('#aw-kendala-pay-error').hide().text('');
            $.ajax({
                url: awShipping.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_shipping_pay_kendala_balance',
                    _wpnonce: awShipping._wpnonce,
                    claim_id: item.id
                },
                success: function(response) {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        $('#aw-kendala-pay-error').text((response.data && response.data.message) ? response.data.message : 'Gagal membayar dari saldo.').show();
                        $btn.prop('disabled', false).html(origHtml);
                    }
                },
                error: function() {
                    $('#aw-kendala-pay-error').text('Terjadi kesalahan. Silakan coba lagi.').show();
                    $btn.prop('disabled', false).html(origHtml);
                }
            });
        });
    }

    <?php else : ?>
    // ========================================
    // LIST VIEW
    // ========================================
    var awClaimsById = {};
    loadClaimsList();

    // Refresh
    $('#aw-refresh-claims').on('click', function() {
        var $btn = $(this);
        $btn.addClass('spinning');
        loadClaimsList(function() {
            $btn.removeClass('spinning');
        });
    });

    function loadClaimsList(callback) {
        $('#aw-claims-loading').show();
        $('#aw-claims-content, #aw-claims-empty, #aw-claims-error').hide();

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_claims',
                _wpnonce: awShipping._wpnonce
            },
            success: function(response) {
                $('#aw-claims-loading').hide();

                if (response.success && response.data.claims && response.data.claims.length > 0) {
                    var html = '';
                    awClaimsById = {};
                    $.each(response.data.claims, function(i, item) {
                        awClaimsById[item.id] = item;
                        var detailUrl = '<?php echo esc_js(admin_url('admin.php?page=agenwebsite_shipping&tab=claims&claim_id=')); ?>' + encodeURIComponent(item.id);

                        var orderIdTrim = (item.order_id || '').split('-').pop();
                        var orderLink = (orderEditBase && orderIdTrim) ? (orderEditBase + encodeURIComponent(orderIdTrim)) : '';
                        var isKendala = (item.dispute_type === 'kendala');
                        var typeBadge = isKendala
                            ? '<span class="aw-claim-type-badge aw-type-kendala">Kendala</span>'
                            : '<span class="aw-claim-type-badge aw-type-klaim">Klaim</span>';
                        var actionCell;
                        if (!isKendala && item.status === 'approved') {
                            actionCell = '<button type="button" class="aw-withdraw-btn aw-withdraw-btn-sm aw-claim-withdraw-trigger" data-claim-id="' + escHtml(item.id) + '">Ajukan Pencairan</button>';
                        } else if (isKendala && isKendalaPayable(item)) {
                            actionCell = '<a href="' + detailUrl + '#bayar" class="aw-withdraw-btn aw-withdraw-btn-sm" style="background:#c2410c;" onclick="event.stopPropagation();">Bayar ' + formatRupiah(item.selisih_ongkir) + '</a>';
                        } else {
                            actionCell = '<span style="color:#94a3b8;">-</span>';
                        }
                        html += '<tr data-href="' + detailUrl + '">';
                        html += '<td><a href="' + detailUrl + '" style="text-decoration: none; color: #015C80; font-weight: 600;">' + escHtml(item.claim_number || '-') + '</a></td>';
                        html += '<td>' + typeBadge + '</td>';
                        html += '<td>' + (orderLink ? '<a href="' + orderLink + '" target="_blank" rel="noopener" onclick="event.stopPropagation();" style="color:#015C80;">' + escHtml(orderIdTrim || '-') + '</a>' : escHtml(orderIdTrim || '-')) + '</td>';
                        html += '<td>' + getStatusBadgeHtml(item.status, item.status_label) + '</td>';
                        html += '<td>' + actionCell + '</td>';
                        html += '</tr>';
                    });

                    $('#aw-claims-list').html(html);
                    $('#aw-claims-content').show();
                } else if (response.success) {
                    $('#aw-claims-empty').show();
                } else {
                    $('#aw-claims-error-text').text(
                        (response.data && response.data.message) ? response.data.message : 'Gagal memuat daftar klaim.'
                    );
                    $('#aw-claims-error').show();
                }
            },
            error: function() {
                $('#aw-claims-loading').hide();
                $('#aw-claims-error').show();
            },
            complete: function() {
                if (typeof callback === 'function') {
                    callback();
                }
            }
        });
    }

    // Row click → navigate to detail
    $(document).on('click', '.aw-claims-table tbody tr', function(e) {
        // Don't navigate if clicking a link or an action button
        if ($(e.target).closest('a, button').length) return;
        var href = $(this).data('href');
        if (href) {
            window.location.href = href;
        }
    });

    // Row action → open the withdrawal (pencairan) modal for that claim
    $(document).on('click', '.aw-claim-withdraw-trigger', function(e) {
        e.stopPropagation();
        var id = $(this).attr('data-claim-id');
        if (awClaimsById[id]) {
            openWithdrawalModal(awClaimsById[id]);
        }
    });

    <?php endif; ?>
});
</script>
