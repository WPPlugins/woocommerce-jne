<?php
/**
 * Fulfillment Settings Tab
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Check if everpro-integration plugin is active
if (function_exists('aw_everpro_integration_options')): ?>
<div class="aw-fulfillment-container">
    <div class="aw-fulfillment-header">
        <div class="aw-fulfillment-title">
            <h2><span class="dashicons dashicons-store"></span> Generate Resi</h2>
            <p>Kelola wallet dan pengiriman Anda dari satu tempat</p>
        </div>
    </div>

    <div class="aw-everpro-notice-banner">
        <span class="dashicons dashicons-info"></span>
        <div class="aw-everpro-notice-content">
            <strong>AgenWebsite Everpro Integration Aktif</strong>
            <p>Fitur Generate Resi dikelola melalui plugin AgenWebsite Everpro Integration.</p>
        </div>
        <a href="<?php echo admin_url('admin.php?page=agenwebsite_everpro_integration'); ?>" class="button button-primary">
            Kelola Everpro Integration
        </a>
    </div>
</div>
<?php return; endif;

// Get license info
$license_data = get_option('aw_shipping_license', array());
$license_code = aw_shipping_license();
$license_type = isset($license_data['type']) ? $license_data['type'] : 'free';
$license_email = isset($license_data['email']) ? $license_data['email'] : '';
$is_free = $license_type === 'free';

// Check eligibility via API (synchronous on page load)
$smart_analysis = new AWShipping_Smart_Analysis();
$eligibility = $smart_analysis->check_eligibility_api();

// Extract eligibility data
$is_eligible = isset($eligibility['eligible']) && $eligibility['eligible'] === true;
$analysis_status = $eligibility['analysis_status'] ?? 'not_analyzed';
$risk_level = $eligibility['risk_level'] ?? null;

// Determine what to show
$show_dashboard = false;
$show_analysis = false;
$show_rejected = false;
$show_pending_review = false;

if ($analysis_status === 'approved') {
    $show_dashboard = true;
} elseif ($analysis_status === 'pending_review') {
    $show_pending_review = true;
} elseif ($analysis_status === 'rejected') {
    $show_rejected = true;
} else {
    // not_analyzed or error
    $show_analysis = true;
}

// Note: Wallet balance is loaded via AJAX for faster page load

// Get plugin settings for AWB config
$settings = get_option('aw_shipping_settings', array());

// Check if shipper info is configured
$awb_settings = isset($settings['awb']) ? $settings['awb'] : array();
$shipper_settings = isset($awb_settings['shipper']) ? $awb_settings['shipper'] : array();
$shipper_configured = !empty($shipper_settings['name'])
    && !empty($shipper_settings['phone'])
    && !empty($shipper_settings['address'])
    && !empty($shipper_settings['province'])
    && !empty($shipper_settings['city'])
    && !empty($shipper_settings['postcode']);
?>

<?php if ($show_rejected): ?>
    <?php include __DIR__ . '/partials/fulfillment-rejected.php'; ?>
<?php elseif ($show_pending_review): ?>
    <?php include __DIR__ . '/partials/fulfillment-pending-review.php'; ?>
<?php elseif ($show_analysis): ?>
    <?php include __DIR__ . '/partials/fulfillment-analysis.php'; ?>
<?php else: ?>
<div class="aw-fulfillment-container">
    <!-- Header Section -->
    <div class="aw-fulfillment-header">
        <div class="aw-fulfillment-title">
            <h2><span class="dashicons dashicons-store"></span> Generate Resi</h2>
            <p>Kelola wallet dan pengiriman Anda dari satu tempat</p>
        </div>
        <?php if ($is_free) : ?>
        <div class="aw-license-badge aw-badge-free">
            <span class="dashicons dashicons-info"></span>
            Lisensi Free - Biaya admin 10% berlaku
        </div>
        <?php else : ?>
        <div class="aw-license-badge aw-badge-pro">
            <span class="dashicons dashicons-star-filled"></span>
            Lisensi PRO
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$shipper_configured): ?>
    <!-- Shipper Info Warning Banner -->
    <div class="aw-shipper-warning-banner">
        <span class="dashicons dashicons-warning"></span>
        <div class="aw-warning-content">
            <strong>Lengkapi Informasi Pengirim</strong>
            <p>Anda perlu mengisi informasi pengirim sebelum dapat membuat pengiriman.</p>
        </div>
        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_shipper'); ?>" class="button button-primary">Lengkapi Sekarang</a>
    </div>
    <?php endif; ?>


    <!-- Power Merchant Monthly Resi Progress (balance response power_merchant_progress); filled by JS -->
    <div class="aw-pm-progress-card" id="aw-pm-progress" style="display: none;">
        <div class="aw-pm-progress-top">
            <div class="aw-pm-progress-heading">
                <span class="aw-pm-progress-icon" aria-hidden="true">
                    <span class="dashicons dashicons-awards"></span>
                </span>
                <span class="aw-pm-progress-title">Misi Pengirim Besar</span>
                <span class="aw-pm-progress-month" id="aw-pm-month"></span>
            </div>
            <div class="aw-pm-progress-meta">
                <span class="aw-pm-progress-counter" id="aw-pm-counter">0 / 50 resi</span>
                <span class="aw-pm-progress-reward" id="aw-pm-reward">Rp1.000/resi</span>
            </div>
        </div>
        <div class="aw-pm-bar-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="aw-pm-bar-track">
            <div class="aw-pm-bar-fill" id="aw-pm-bar-fill" style="width: 0%;"></div>
        </div>
        <p class="aw-pm-progress-text" id="aw-pm-text"></p>
    </div>

    <div class="aw-fulfillment-grid">
        <!-- Wallet Card -->
        <div class="aw-fulfillment-card aw-wallet-card">
            <div class="aw-card-header">
                <h3><span class="dashicons dashicons-money-alt"></span> Saldo Wallet</h3>
                <button type="button" class="aw-refresh-btn" id="aw-refresh-balance" title="Refresh Saldo">
                    <span class="dashicons dashicons-update"></span>
                </button>
            </div>
            <div class="aw-card-body">
                <div class="aw-balance-display">
                    <span class="aw-balance-label">Saldo Tersedia</span>
                    <span class="aw-balance-amount" id="aw-wallet-balance"><span class="spinner is-active" style="float: none; margin: 0;"></span></span>
                </div>
                <!-- First top-up bonus (balance response first_topup_bonus.eligible); filled by JS -->
                <div class="aw-first-topup-bonus" id="aw-first-topup-bonus" style="display: none;">
                    <span class="dashicons dashicons-awards" aria-hidden="true"></span>
                    <span class="aw-first-topup-bonus-text"></span>
                </div>
                <div class="aw-wallet-actions">
                    <button type="button" class="button button-primary aw-topup-btn" id="aw-open-topup">
                        Top Up Saldo
                    </button>
                    <button type="button" class="button aw-history-btn" id="aw-view-history">
                        Riwayat
                    </button>
                </div>
            </div>
        </div>

        <!-- Fee Information Card -->
        <div class="aw-fulfillment-card aw-info-card">
            <div class="aw-card-header">
                <h3><span class="dashicons dashicons-info-outline"></span> Informasi Biaya</h3>
            </div>
            <div class="aw-card-body">
                <div class="aw-fee-info">
                    <?php if ($is_free) : ?>
                    <div class="aw-fee-item">
                        <span class="aw-fee-label">Biaya Admin</span>
                        <span class="aw-fee-value aw-fee-highlight">10%</span>
                    </div>
                    <p class="aw-fee-note">
                        Biaya admin 10% dikenakan untuk setiap pengiriman pada lisensi Free.
                        <a href="https://www.agenwebsite.com/products/agenwebsite-shipping" target="_blank">
                            Upgrade ke PRO
                        </a> untuk menghilangkan biaya admin.
                    </p>
                    <?php else : ?>
                    <div class="aw-fee-item">
                        <span class="aw-fee-label">Biaya Admin</span>
                        <span class="aw-fee-value aw-fee-free">0%</span>
                    </div>
                    <p class="aw-fee-note aw-fee-success">
                        <span class="dashicons dashicons-yes"></span>
                        Sebagai pengguna PRO, Anda tidak dikenakan biaya admin.
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Misi & Hadiah Card -->
        <div class="aw-fulfillment-card aw-tasks-card aw-card-full-width">
            <div class="aw-card-header">
                <h3><span class="dashicons dashicons-awards"></span> <?php esc_html_e('Misi & Hadiah', 'agenwebsite-shipping'); ?></h3>
                <button type="button" class="aw-refresh-btn" id="aw-refresh-tasks" title="<?php esc_attr_e('Refresh', 'agenwebsite-shipping'); ?>"><span class="dashicons dashicons-update"></span></button>
            </div>
            <div class="aw-card-body">
                <p class="aw-tasks-intro"><?php esc_html_e('Selesaikan misi untuk mendapatkan kupon diskon ongkir!', 'agenwebsite-shipping'); ?></p>
                <div id="aw-tasks-loading" class="aw-tasks-loading"><span class="spinner is-active"></span> <?php esc_html_e('Memuat misi...', 'agenwebsite-shipping'); ?></div>
                <div id="aw-tasks-list" class="aw-tasks-list" style="display:none;"></div>
                <div id="aw-tasks-empty" class="aw-tasks-empty" style="display:none;"><?php esc_html_e('Belum ada misi tersedia saat ini.', 'agenwebsite-shipping'); ?></div>
                <div id="aw-tasks-error" class="aw-tasks-error" style="display:none;"><span class="dashicons dashicons-warning"></span> <span id="aw-tasks-error-text"><?php esc_html_e('Gagal memuat misi', 'agenwebsite-shipping'); ?></span></div>
            </div>
        </div>

        <!-- Quick Links to Other Sections -->
        <div class="aw-fulfillment-card aw-quick-links-card aw-card-full-width">
            <div class="aw-card-header">
                <h3><span class="dashicons dashicons-admin-links"></span> Menu Lainnya</h3>
            </div>
            <div class="aw-card-body">
                <div class="aw-quick-links" style="display: flex; gap: 16px; flex-wrap: wrap;">
                    <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_deduction'); ?>" class="aw-quick-link-item" style="flex: 1; min-width: 200px; padding: 20px; background: #f8fafc; border-radius: 8px; text-decoration: none; border: 1px solid #e2e8f0; transition: all 0.2s;">
                        <span class="dashicons dashicons-chart-line" style="font-size: 24px; width: 24px; height: 24px; color: #ff6155; margin-bottom: 8px; display: block;"></span>
                        <strong style="color: #1e293b; display: block; margin-bottom: 4px;">Riwayat Pemotongan</strong>
                        <span style="color: #64748b; font-size: 13px;">Lihat history pemotongan saldo</span>
                    </a>
                    <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_logs'); ?>" class="aw-quick-link-item" style="flex: 1; min-width: 200px; padding: 20px; background: #f8fafc; border-radius: 8px; text-decoration: none; border: 1px solid #e2e8f0; transition: all 0.2s;">
                        <span class="dashicons dashicons-media-text" style="font-size: 24px; width: 24px; height: 24px; color: #2563eb; margin-bottom: 8px; display: block;"></span>
                        <strong style="color: #1e293b; display: block; margin-bottom: 4px;">Log API</strong>
                        <span style="color: #64748b; font-size: 13px;">Monitor request & response API</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

</div>


<!-- Top Up Modal -->
<div id="aw-topup-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header">
            <h3>Top Up Saldo</h3>
            <button type="button" class="aw-modal-close" id="aw-topup-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-topup-form">
                <div class="aw-form-group">
                    <label for="aw-topup-amount">Nominal Top Up</label>
                    <div class="aw-input-with-prefix">
                        <span class="aw-input-prefix">Rp</span>
                        <input type="text" inputmode="numeric" id="aw-topup-amount" name="amount" data-min="10000" data-max="1000000" value="100.000" autocomplete="off">
                    </div>
                    <p class="aw-form-hint">Minimal Rp 10.000, maksimal Rp 1.000.000</p>
                    <!-- First top-up bonus, highlighted; status follows the typed amount (JS) -->
                    <div class="aw-topup-bonus-box" id="aw-topup-bonus-hint" style="display: none;" aria-live="polite">
                        <span class="dashicons dashicons-awards" aria-hidden="true"></span>
                        <div class="aw-topup-bonus-content">
                            <strong class="aw-topup-bonus-title"></strong>
                            <span class="aw-topup-bonus-status"></span>
                        </div>
                    </div>
                </div>
                <div class="aw-quick-amounts">
                    <button type="button" class="aw-quick-amount" data-amount="50000">Rp 50.000</button>
                    <button type="button" class="aw-quick-amount" data-amount="100000">Rp 100.000</button>
                    <button type="button" class="aw-quick-amount" data-amount="250000">Rp 250.000</button>
                    <button type="button" class="aw-quick-amount" data-amount="500000">Rp 500.000</button>
                </div>
                <div class="aw-topup-summary" id="aw-topup-summary" style="display: none;">
                    <div class="aw-summary-row">
                        <span>Nominal:</span>
                        <span id="aw-summary-amount">-</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-topup-cancel">Batal</button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-topup-submit">
                <span class="dashicons dashicons-money-alt"></span> Lanjut ke Pembayaran
            </button>
        </div>
    </div>
</div>

<!-- Top Up Payment Pending Modal (QRIS) - mirrors the shipment "Menunggu Pembayaran" modal -->
<div id="aw-topup-payment-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-payment">
            <h3><span class="dashicons dashicons-clock"></span> Menunggu Pembayaran</h3>
            <button type="button" class="aw-modal-close" id="aw-tp-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-tp-icon">
                <img src="<?php echo esc_url(aw_shipping_plugin_url() . '/assets/images/qris-logo.png'); ?>" alt="QRIS" />
            </div>

            <p class="aw-tp-message">
                Top up sedang menunggu pembayaran. Silakan scan QRIS di bawah untuk menyelesaikan pembayaran.
            </p>

            <!-- QRIS QR Code -->
            <div class="aw-tp-qr" id="aw-tp-qr-wrap" style="display: none;">
                <div class="aw-tp-qr-box">
                    <canvas id="aw-tp-qr-canvas"></canvas>
                </div>
                <p class="aw-tp-qr-caption">
                    <span class="dashicons dashicons-smartphone"></span>
                    Scan QRIS untuk membayar dengan aplikasi e-wallet atau m-banking
                </p>
            </div>

            <!-- Cost Breakdown -->
            <div class="aw-tp-breakdown">
                <div class="aw-tp-breakdown-row">
                    <span class="aw-tp-breakdown-label">Nominal Top Up</span>
                    <span class="aw-tp-breakdown-value" id="aw-tp-amount">Rp 0</span>
                </div>
                <div class="aw-tp-breakdown-row">
                    <span class="aw-tp-breakdown-label">Biaya Admin</span>
                    <span class="aw-tp-breakdown-value" id="aw-tp-admin-fee">Rp 0</span>
                </div>
                <div class="aw-tp-breakdown-row aw-tp-total-row">
                    <span class="aw-tp-breakdown-label">Total Pembayaran</span>
                    <span class="aw-tp-breakdown-value" id="aw-tp-total">Rp 0</span>
                </div>
            </div>

            <!-- Expiry Notice -->
            <div class="aw-tp-expiry">
                <span class="dashicons dashicons-warning"></span>
                <span class="aw-tp-expiry-text">
                    Pembayaran harus diselesaikan sebelum: <strong id="aw-tp-expires">-</strong>
                </span>
            </div>

            <!-- Status Display (polling results) -->
            <div id="aw-tp-status-display" class="aw-tp-status" style="display: none;">
                <div class="aw-tp-status-checking" id="aw-tp-status-checking" style="display: none;">
                    <span class="spinner is-active"></span>
                    <span>Memeriksa status pembayaran...</span>
                </div>
                <div class="aw-tp-status-success" id="aw-tp-status-success" style="display: none;">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span>Pembayaran berhasil! Saldo telah ditambahkan.</span>
                </div>
                <div class="aw-tp-status-pending" id="aw-tp-status-pending" style="display: none;">
                    <span class="dashicons dashicons-info"></span>
                    <span>Pembayaran belum diterima. Silakan selesaikan pembayaran.</span>
                </div>
            </div>

            <input type="hidden" id="aw-tp-transaction-id" value="">
            <input type="hidden" id="aw-tp-payment-url" value="">
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-tp-close-btn">Tutup</button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-tp-check-status">
                <span class="dashicons dashicons-update"></span> Cek Status
            </button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-tp-open-payment" style="display: none;">
                <span class="dashicons dashicons-external"></span> Buka Halaman Pembayaran
            </button>
        </div>
    </div>
</div>

<style>
/* Top Up Payment Pending Modal - blue theme matching shipment "Menunggu Pembayaran" */
/* NOTE: base .aw-modal-header rules in fulfillment-settings.css use !important,
   so these overrides must use !important to win (blue header + white text). */
#aw-topup-payment-modal .aw-modal-header-payment {
    background: linear-gradient(135deg, #2271b1, #135e96) !important;
    border-bottom: 1px solid #135e96 !important;
    color: #fff !important;
}
#aw-topup-payment-modal .aw-modal-header-payment h3,
#aw-topup-payment-modal .aw-modal-header-payment h3 .dashicons {
    color: #fff !important;
}
#aw-topup-payment-modal .aw-modal-header-payment .aw-modal-close {
    color: #fff !important;
    background: rgba(255, 255, 255, 0.15) !important;
    border: 1px solid rgba(255, 255, 255, 0.4) !important;
}
#aw-topup-payment-modal .aw-modal-header-payment .aw-modal-close:hover {
    background: rgba(255, 255, 255, 0.3) !important;
    border-color: rgba(255, 255, 255, 0.7) !important;
    color: #fff !important;
}
.aw-tp-icon {
    text-align: center;
    margin-bottom: 15px;
}
.aw-tp-icon img {
    height: 48px;
    width: auto;
    max-width: 160px;
}
.aw-tp-message {
    text-align: center;
    color: #666;
    margin-bottom: 18px;
    font-size: 14px;
}
/* QR */
.aw-tp-qr {
    text-align: center;
    margin-bottom: 20px;
}
.aw-tp-qr-box {
    display: inline-block;
    padding: 12px;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
}
.aw-tp-qr-box canvas {
    display: block;
    width: 220px;
    height: 220px;
}
.aw-tp-qr-caption {
    margin: 12px auto 0;
    font-size: 13px;
    color: #555;
    line-height: 1.4;
}
.aw-tp-qr-caption .dashicons {
    color: #2271b1;
    font-size: 16px;
    width: 16px;
    height: 16px;
    vertical-align: text-bottom;
    margin-right: 2px;
}
/* Breakdown */
.aw-tp-breakdown {
    background: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
}
.aw-tp-breakdown-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #eee;
}
.aw-tp-breakdown-row:last-child {
    border-bottom: none;
}
.aw-tp-breakdown-label {
    color: #666;
}
.aw-tp-breakdown-value {
    font-weight: 600;
}
.aw-tp-total-row {
    font-size: 16px;
    padding-top: 12px;
    border-top: 2px solid #ddd;
    border-bottom: none;
}
.aw-tp-total-row .aw-tp-breakdown-value {
    color: #2271b1;
}
/* Expiry */
.aw-tp-expiry {
    background: #fff8e5;
    border: 1px solid #f0c36d;
    border-radius: 6px;
    padding: 12px 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}
.aw-tp-expiry .dashicons {
    color: #dba617;
    font-size: 20px;
    width: 20px;
    height: 20px;
}
.aw-tp-expiry-text {
    font-size: 13px;
    color: #856404;
}
/* Status */
.aw-tp-status-checking,
.aw-tp-status-success,
.aw-tp-status-pending {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    border-radius: 6px;
    padding: 12px 15px;
}
.aw-tp-status-checking { background: #f0f7fc; border: 1px solid #c3d5e4; color: #2271b1; }
.aw-tp-status-checking .spinner { float: none; margin: 0; }
.aw-tp-status-success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
.aw-tp-status-success .dashicons { color: #28a745; }
.aw-tp-status-pending { background: #fff8e5; border: 1px solid #f0c36d; color: #856404; }
.aw-tp-status-pending .dashicons { color: #dba617; }
#aw-topup-payment-modal .aw-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}
</style>

<!-- Transaction History Modal -->
<div id="aw-history-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-large">
        <div class="aw-modal-header">
            <h3><span class="dashicons dashicons-list-view"></span> Riwayat Transaksi</h3>
            <button type="button" class="aw-modal-close" id="aw-history-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div id="aw-history-loading" class="aw-loading">
                <span class="spinner is-active"></span>
                <p>Memuat riwayat transaksi...</p>
            </div>
            <div id="aw-history-content" style="display: none;">
                <table class="widefat aw-history-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Reference</th>
                            <th>Jumlah</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="aw-history-tbody">
                    </tbody>
                </table>
                <div class="aw-history-pagination" id="aw-history-pagination">
                </div>
            </div>
            <div id="aw-history-empty" style="display: none;">
                <p class="aw-empty-message">
                    <span class="dashicons dashicons-info"></span>
                    Belum ada riwayat transaksi.
                </p>
            </div>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-history-close">Tutup</button>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    var awShipping = window.aw_shipping || {};
    var licenseCode = '<?php echo esc_js($license_code); ?>';
    var isFree = <?php echo $is_free ? 'true' : 'false'; ?>;

    // ========================================
    // Load Fulfillment Dashboard Data (AJAX)
    // ========================================
    loadFulfillmentDashboard();

    function loadFulfillmentDashboard() {
        // Load balance
        loadWalletBalance();
        // Load gamification tasks
        awLoadTasks();
    }

    // Load wallet balance
    function loadWalletBalance() {
        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_balance',
                _wpnonce: awShipping._wpnonce
            },
            success: function(response) {
                if (response.success) {
                    $('#aw-wallet-balance').text(response.data.formatted_balance);
                    renderFirstTopupBonus(response.data.first_topup_bonus);
                    renderPowerMerchantProgress(response.data.power_merchant_progress);
                } else {
                    $('#aw-wallet-balance').text('Rp 0');
                    renderFirstTopupBonus(null);
                    renderPowerMerchantProgress(null);
                }
            },
            error: function() {
                $('#aw-wallet-balance').text('Rp 0');
                renderFirstTopupBonus(null);
                renderPowerMerchantProgress(null);
            }
        });
    }

    // First top-up bonus banner (AWShipping_Wallet::parse_first_topup_bonus). The server
    // sends null unless api-core says eligible: true; text is set with .text(), never HTML.
    var awFirstTopupBonus = null;

    function renderFirstTopupBonus(bonus) {
        var $banner = $('#aw-first-topup-bonus');
        if (bonus && bonus.eligible === true && bonus.text) {
            awFirstTopupBonus = bonus;
            $banner.find('.aw-first-topup-bonus-text').text(bonus.text);
            $banner.show();
        } else {
            awFirstTopupBonus = null;
            $banner.hide();
        }
        awRefreshTopupBonus();
    }

    // Power-merchant monthly resi progress bar (AWShipping_Wallet::parse_power_merchant_progress).
    // Hidden unless api-core enables Q1_POWER_MERCHANT_ENABLED; all copy is set via .text().
    function renderPowerMerchantProgress(pm) {
        var $card = $('#aw-pm-progress');
        if (!pm || pm.enabled !== true || !pm.status_text) {
            $card.hide().removeClass('is-qualified');
            return;
        }
        var pct = Math.max(0, Math.min(100, parseInt(pm.percent, 10) || 0));
        $card.toggleClass('is-qualified', pm.qualified === true);
        $('#aw-pm-month').text(pm.month_label || '').toggle(Boolean(pm.month_label));
        $('#aw-pm-counter').text((pm.qualified ? '\u2713 ' : '') + (pm.counter_text || ''));
        $('#aw-pm-reward').text(pm.reward_text || '');
        $('#aw-pm-bar-track').attr('aria-valuenow', pct);
        $('#aw-pm-bar-fill').css('width', pct + '%');
        $('#aw-pm-text').text(pm.status_text);
        $card.show();
    }

    // Top-up modal: highlighted bonus box. Amber with what is still missing below the
    // minimum, green with a check once the typed amount earns the bonus. Quick-amount
    // buttons that earn it get a "+Bonus" tag.
    function awRefreshTopupBonus() {
        var $box = $('#aw-topup-bonus-hint');
        var $quick = $('.aw-quick-amount');
        var bonus = awFirstTopupBonus;
        if (!bonus) {
            $box.hide().removeClass('is-qualified');
            $quick.removeClass('has-bonus');
            return;
        }
        var rp = function (n) {
            return 'Rp' + String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        };
        var amount = parseInt(String($('#aw-topup-amount').val()).replace(/[^0-9]/g, ''), 10) || 0;
        var min = Math.max(parseInt(bonus.min_amount, 10) || 0, 1);
        var gift = parseInt(bonus.bonus_amount, 10) || 0;

        $box.find('.aw-topup-bonus-title').text(bonus.text);
        if (amount >= min) {
            $box.addClass('is-qualified');
            $box.find('.aw-topup-bonus-status').text('\u2713 Nominal ini dapat bonus ' + rp(gift) + '. Total saldo masuk ' + rp(amount + gift) + '.');
        } else {
            $box.removeClass('is-qualified');
            $box.find('.aw-topup-bonus-status').text('Tambah ' + rp(min - amount) + ' lagi untuk dapat bonus ' + rp(gift) + '.');
        }
        $quick.each(function () {
            $(this).toggleClass('has-bonus', (parseInt($(this).data('amount'), 10) || 0) >= min);
        });
        $box.show();
    }

    // Delegated, so they run after the amount formatter and the quick-amount setter.
    $(document).on('input', '#aw-topup-amount', awRefreshTopupBonus);
    $(document).on('click', '.aw-quick-amount, #aw-open-topup', function () {
        setTimeout(awRefreshTopupBonus, 0);
    });

    // Format number with thousand separators
    function formatNumber(num) {
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    // ========================================
    // End of AJAX Dashboard Loading
    // ========================================

    // Refresh balance
    $('#aw-refresh-balance').on('click', function() {
        var $btn = $(this);
        $btn.addClass('spinning');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_balance',
                _wpnonce: awShipping._wpnonce
            },
            success: function(response) {
                if (response.success) {
                    $('#aw-wallet-balance').text(response.data.formatted_balance);
                    renderFirstTopupBonus(response.data.first_topup_bonus);
                    renderPowerMerchantProgress(response.data.power_merchant_progress);
                }
            },
            complete: function() {
                $btn.removeClass('spinning');
            }
        });
    });

    // Open top up modal
    $('#aw-open-topup').on('click', function() {
        $('#aw-topup-modal').show();
    });

    // Close top up modal
    $('#aw-topup-modal-close, #aw-topup-cancel, #aw-topup-modal .aw-modal-overlay').on('click', function() {
        $('#aw-topup-modal').hide();
    });

    // --- Nominal Top Up: thousand separator (.) + max cap ---
    var AW_TOPUP_MIN = parseInt($('#aw-topup-amount').data('min')) || 10000;
    var AW_TOPUP_MAX = parseInt($('#aw-topup-amount').data('max')) || 1000000;

    function awParseAmount(value) {
        return parseInt(String(value).replace(/[^0-9]/g, ''), 10) || 0;
    }

    function awFormatThousand(num) {
        if (!num) { return ''; }
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function awSetTopupAmount(num) {
        if (num > AW_TOPUP_MAX) { num = AW_TOPUP_MAX; }
        $('#aw-topup-amount').val(awFormatThousand(num));
    }

    // Live-format the input with dots and cap at the maximum as the user types
    $('#aw-topup-amount').on('input', function() {
        var num = awParseAmount($(this).val());
        if (num > AW_TOPUP_MAX) { num = AW_TOPUP_MAX; }
        $(this).val(awFormatThousand(num));
    });

    // Quick amount buttons
    $('.aw-quick-amount').on('click', function() {
        awSetTopupAmount(parseInt($(this).data('amount'), 10));
    });

    // Submit top up
    $('#aw-topup-submit').on('click', function() {
        var $btn = $(this);
        var amount = awParseAmount($('#aw-topup-amount').val());

        if (amount < AW_TOPUP_MIN) {
            alert('Minimal top up adalah Rp 10.000');
            return;
        }

        if (amount > AW_TOPUP_MAX) {
            alert('Maksimal top up adalah Rp 1.000.000');
            return;
        }

        $btn.prop('disabled', true).text('Memproses...');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_create_topup',
                _wpnonce: awShipping._wpnonce,
                amount: amount
            },
            success: function(response) {
                if (response.success && (response.data.qr_string || response.data.payment_url)) {
                    // Close the amount modal and show the QRIS payment modal directly
                    $('#aw-topup-modal').hide();
                    openTopupPaymentModal(response.data);
                } else {
                    alert(response.data.message || 'Gagal membuat topup');
                }
            },
            error: function() {
                alert('Terjadi kesalahan. Silakan coba lagi.');
            },
            complete: function() {
                $btn.prop('disabled', false).html('Lanjut ke Pembayaran');
            }
        });
    });

    // ===== Top Up QRIS payment modal (mirrors shipment "Menunggu Pembayaran") =====
    var awTopupPollInterval = null;
    var awTopupPaid = false;

    function awRupiah(num) {
        return 'Rp ' + awFormatThousand(parseInt(num, 10) || 0);
    }

    function renderTopupQr(qrString) {
        var $wrap = $('#aw-tp-qr-wrap');
        var $openBtn = $('#aw-tp-open-payment');
        var canvas = document.getElementById('aw-tp-qr-canvas');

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
                $openBtn.hide();
                return;
            } catch (e) {
                if (window.console && console.error) {
                    console.error('AgenWebsite: topup QR render failed', e);
                }
            }
        }

        // Fallback: no QR string (or QRious unavailable) -> show open-payment-page button
        $wrap.hide();
        $openBtn.show();
    }

    function openTopupPaymentModal(data) {
        // Reset to the "waiting" state (in case the modal was reused)
        awTopupPaid = false;
        $('#aw-topup-payment-modal .aw-modal-header-payment h3')
            .html('<span class="dashicons dashicons-clock"></span> Menunggu Pembayaran');
        $('.aw-tp-message, .aw-tp-expiry').show();
        $('#aw-tp-check-status').show();
        $('#aw-tp-close-btn').text('Tutup');

        $('#aw-tp-amount').text(awRupiah(data.amount || data.topup_amount || 0));
        $('#aw-tp-admin-fee').text(awRupiah(data.admin_fee || 0));
        $('#aw-tp-total').text(awRupiah(data.total_amount || 0));

        // Expiry (Asia/Jakarta)
        if (data.expires_at) {
            var d = new Date(data.expires_at);
            if (!isNaN(d.getTime())) {
                $('#aw-tp-expires').text(d.toLocaleString('id-ID', {
                    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
                    hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta'
                }) + ' WIB');
            } else {
                $('#aw-tp-expires').text('-');
            }
        } else {
            $('#aw-tp-expires').text('-');
        }

        $('#aw-tp-transaction-id').val(data.transaction_id || '');
        $('#aw-tp-payment-url').val(data.payment_url || '');

        // Reset status display
        $('#aw-tp-status-display').hide();
        $('#aw-tp-status-checking, #aw-tp-status-success, #aw-tp-status-pending').hide();

        // Render QR directly (or fallback button)
        renderTopupQr(data.qr_string || '');

        $('#aw-topup-payment-modal').show();
        startTopupPolling();
    }

    function closeTopupPaymentModal() {
        if (awTopupPollInterval) { clearInterval(awTopupPollInterval); awTopupPollInterval = null; }
        // After a successful topup, closing refreshes the page so the balance updates
        if (awTopupPaid) {
            window.location.reload();
            return;
        }
        $('#aw-topup-payment-modal').hide();
    }

    function startTopupPolling() {
        if (awTopupPollInterval) { clearInterval(awTopupPollInterval); }
        awTopupPollInterval = setInterval(function() { checkTopupStatus(true); }, 5000);
    }

    function checkTopupStatus(silent) {
        var txId = $('#aw-tp-transaction-id').val();
        if (!txId) { return; }

        // On a manual click, show the info "checking" state + put the button in a loading state
        var $checkBtn = null, checkBtnHtml = null;
        if (!silent) {
            $('#aw-tp-status-display').show();
            $('#aw-tp-status-success, #aw-tp-status-pending').hide();
            $('#aw-tp-status-checking').show();

            $checkBtn = $('#aw-tp-check-status');
            checkBtnHtml = $checkBtn.html();
            $checkBtn.prop('disabled', true)
                .html('<span class="spinner is-active" style="float:none;width:16px;height:16px;margin:0 4px 0 0;vertical-align:middle;"></span> Memeriksa...');
        }

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_check_topup_status',
                _wpnonce: awShipping._wpnonce,
                transaction_id: txId
            },
            success: function(response) {
                $('#aw-tp-status-checking').hide();
                if (!response.success) { return; }

                var status = String(response.data.status || '').toLowerCase();
                if (status === 'paid' || status === 'completed' || status === 'success') {
                    // Paid - stop polling and switch the modal into a success screen.
                    // Do NOT auto-refresh; the page reloads only when the user clicks Close.
                    if (awTopupPollInterval) { clearInterval(awTopupPollInterval); awTopupPollInterval = null; }
                    awTopupPaid = true;

                    // Turn the header + body into a success state
                    $('#aw-topup-payment-modal .aw-modal-header-payment h3')
                        .html('<span class="dashicons dashicons-yes-alt"></span> Pembayaran Berhasil');
                    $('.aw-tp-message, #aw-tp-qr-wrap, .aw-tp-expiry').hide();

                    $('#aw-tp-status-display').show();
                    $('#aw-tp-status-checking, #aw-tp-status-pending').hide();
                    $('#aw-tp-status-success').show();

                    // Footer: only a Close button remains, and it refreshes the page
                    $('#aw-tp-check-status, #aw-tp-open-payment').hide();
                    $('#aw-tp-close-btn').text('Tutup & Muat Ulang');
                } else if (!silent) {
                    $('#aw-tp-status-display').show();
                    $('#aw-tp-status-pending').show();
                }
            },
            complete: function() {
                $('#aw-tp-status-checking').hide();
                // Restore the manual check button label
                if ($checkBtn) { $checkBtn.prop('disabled', false).html(checkBtnHtml); }
            }
        });
    }

    // Top Up payment modal events
    $('#aw-tp-close, #aw-tp-close-btn, #aw-topup-payment-modal .aw-modal-overlay').on('click', closeTopupPaymentModal);
    $('#aw-tp-check-status').on('click', function() { checkTopupStatus(false); });
    $('#aw-tp-open-payment').on('click', function() {
        var url = $('#aw-tp-payment-url').val();
        if (url) { window.open(url, '_blank'); }
    });

    // View history
    $('#aw-view-history').on('click', function() {
        $('#aw-history-modal').show();
        loadHistory(1);
    });

    // Close history modal
    $('#aw-history-modal-close, #aw-history-close, #aw-history-modal .aw-modal-overlay').on('click', function() {
        $('#aw-history-modal').hide();
    });

    function loadHistory(page) {
        $('#aw-history-loading').show();
        $('#aw-history-content, #aw-history-empty').hide();

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_topup_history',
                _wpnonce: awShipping._wpnonce,
                page: page,
                limit: 10
            },
            success: function(response) {
                $('#aw-history-loading').hide();

                if (response.success && response.data.transactions.length > 0) {
                    var html = '';
                    $.each(response.data.transactions, function(i, tx) {
                        var statusClass = tx.status === 'completed' ? 'success' : (tx.status === 'pending' ? 'warning' : 'error');
                        var statusLabel = tx.status === 'completed' ? 'Berhasil' : (tx.status === 'pending' ? 'Pending' : 'Gagal');

                        html += '<tr>';
                        html += '<td>' + tx.formatted_date + '</td>';
                        html += '<td><code>' + tx.reference + '</code>';
                        html += '</td>';
                        html += '<td>' + tx.formatted_amount + '</td>';
                        html += '<td><span class="aw-status-badge aw-status-' + statusClass + '">' + statusLabel + '</span></td>';
                        html += '</tr>';
                    });

                    $('#aw-history-tbody').html(html);
                    $('#aw-history-content').show();
                } else {
                    $('#aw-history-empty').show();
                }
            },
            error: function() {
                $('#aw-history-loading').hide();
                $('#aw-history-empty').show();
            }
        });
    }

    // Invoice download
    $(document).on('click', '.aw-invoice-btn', function() {
        var url = $(this).data('url');
        if (url) {
            window.open(url, '_blank');
        }
    });

    // Quick link hover effects
    $('.aw-quick-link-item').on('mouseenter', function() {
        $(this).css({
            'background': '#f0f9ff',
            'border-color': '#bfdbfe',
            'transform': 'translateY(-2px)'
        });
    }).on('mouseleave', function() {
        $(this).css({
            'background': '#f8fafc',
            'border-color': '#e2e8f0',
            'transform': 'translateY(0)'
        });
    });

    // ========================================
    // Gamification Tasks (Misi & Hadiah)
    // ========================================

    function awEscapeHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function awFormatReward(task) {
        var text;
        if (task.reward_type === 'free_shipment') {
            text = 'Gratis Ongkir';
        } else if (task.reward_type === 'percentage') {
            text = 'Diskon ' + Number(task.reward_value) + '%';
            if (task.reward_max_discount) {
                text += ' (maks Rp ' + Number(task.reward_max_discount).toLocaleString('id-ID') + ')';
            }
        } else {
            // fixed_amount
            text = 'Diskon Rp ' + Number(task.reward_value).toLocaleString('id-ID');
        }
        var qty = Number(task.reward_quantity || 1);
        if (qty > 1) {
            text += ' × ' + qty + ' kupon';
        }
        return text;
    }

    function awFormatDate(dateStr) {
        if (!dateStr) return '-';
        try {
            var d = new Date(dateStr);
            return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
        } catch(e) {
            return dateStr;
        }
    }

    function awLoadTasks() {
        $('#aw-tasks-loading').show();
        $('#aw-tasks-list, #aw-tasks-empty, #aw-tasks-error').hide();

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_tasks',
                _wpnonce: awShipping._wpnonce
            },
            success: function(response) {
                $('#aw-tasks-loading').hide();
                if (response.success && response.data && response.data.tasks && response.data.tasks.length > 0) {
                    awRenderTasks(response.data.tasks);
                    $('#aw-tasks-list').show();
                } else if (response.success) {
                    $('#aw-tasks-empty').show();
                } else {
                    $('#aw-tasks-error-text').text(response.data && response.data.message ? response.data.message : '<?php echo esc_js(__('Gagal memuat misi', 'agenwebsite-shipping')); ?>');
                    $('#aw-tasks-error').show();
                }
            },
            error: function() {
                $('#aw-tasks-loading').hide();
                $('#aw-tasks-error').show();
            }
        });
    }

    function awRenderTasks(tasks) {
        var html = '';
        $.each(tasks, function(i, task) {
            var iconClass = task.icon ? task.icon : 'dashicons-star-filled';
            var status = task.claim_status || 'none';

            html += '<div class="aw-task-item" data-task-id="' + awEscapeHtml(task.task_id) + '">';
            html += '<div class="aw-task-icon"><span class="dashicons ' + awEscapeHtml(iconClass) + '"></span></div>';
            html += '<div class="aw-task-details">';
            html += '<div class="aw-task-title">' + awEscapeHtml(task.title) + '</div>';
            html += '<div class="aw-task-description">' + awEscapeHtml(task.description) + '</div>';
            html += '<span class="aw-task-reward">' + awEscapeHtml(awFormatReward(task)) + '</span>';
            html += '</div>';
            html += '<div class="aw-task-action">';

            var couponCodes = (task.coupon_codes && task.coupon_codes.length) ? task.coupon_codes : (task.coupon_code ? [task.coupon_code] : []);

            if (status === 'approved' && couponCodes.length) {
                // Approved with coupon(s) - show reveal block
                html += '<div class="aw-task-approved">';
                var couponLabel = couponCodes.length > 1
                    ? '<?php echo esc_js(__('Selamat! Kupon Anda:', 'agenwebsite-shipping')); ?> (' + couponCodes.length + ')'
                    : '<?php echo esc_js(__('Selamat! Kupon Anda:', 'agenwebsite-shipping')); ?>';
                html += '<div class="aw-task-approved-label">' + couponLabel + '</div>';
                var visibleCount = Math.min(couponCodes.length, 2);
                $.each(couponCodes, function(ci, code) {
                    var hidden = ci >= 2 ? ' style="display:none"' : '';
                    html += '<div class="aw-task-coupon-row"' + hidden + '>';
                    html += '<code class="aw-task-coupon-code">' + awEscapeHtml(code) + '</code>';
                    html += '<button type="button" class="aw-btn-copy" data-code="' + awEscapeHtml(code) + '" title="Salin"><?php echo esc_js(__('Salin', 'agenwebsite-shipping')); ?></button>';
                    html += '</div>';
                });
                if (couponCodes.length > 2) {
                    html += '<button type="button" class="aw-btn-expand-coupons"><?php echo esc_js(__('Lihat semua', 'agenwebsite-shipping')); ?> (' + (couponCodes.length - 2) + ' <?php echo esc_js(__('lainnya', 'agenwebsite-shipping')); ?>)</button>';
                }
                html += '<div class="aw-task-coupon-expiry"><?php echo esc_js(__('Berlaku sampai', 'agenwebsite-shipping')); ?> ' + awFormatDate(task.coupon_expires_at) + '</div>';
                html += '<div class="aw-task-coupon-note"><?php echo esc_js(__('Kupon juga tersedia di Generate Resi saat buat AWB.', 'agenwebsite-shipping')); ?></div>';
                html += '</div>';
            } else if (status === 'pending') {
                // Pending verification
                html += '<span class="aw-task-pending-badge"><?php echo esc_js(__('Menunggu verifikasi', 'agenwebsite-shipping')); ?></span>';
            } else {
                // none or rejected - show claim button
                html += '<button type="button" class="button aw-btn-claim" data-task-id="' + awEscapeHtml(task.task_id) + '">';
                html += '<span class="dashicons dashicons-whatsapp"></span> <?php echo esc_js(__('Klaim Bonus', 'agenwebsite-shipping')); ?>';
                html += '</button>';
            }

            html += '</div>'; // .aw-task-action
            html += '</div>'; // .aw-task-item
        });

        $('#aw-tasks-list').html(html);
    }

    // Refresh tasks button
    $('#aw-refresh-tasks').on('click', function() {
        var $btn = $(this);
        $btn.addClass('spinning');
        awLoadTasks();
        setTimeout(function() { $btn.removeClass('spinning'); }, 1000);
    });

    // Claim task handler
    $(document).on('click', '.aw-btn-claim', function() {
        var $btn = $(this);
        var taskId = $btn.data('task-id');

        $btn.prop('disabled', true).text('<?php echo esc_js(__('Memproses...', 'agenwebsite-shipping')); ?>');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_claim_task',
                _wpnonce: awShipping._wpnonce,
                task_id: taskId
            },
            success: function(response) {
                if (response.success && response.data && response.data.whatsapp_link) {
                    window.open(response.data.whatsapp_link, '_blank');
                    awLoadTasks();
                } else {
                    alert(response.data && response.data.message ? response.data.message : '<?php echo esc_js(__('Gagal mengklaim misi', 'agenwebsite-shipping')); ?>');
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-whatsapp"></span> <?php echo esc_js(__('Klaim Bonus', 'agenwebsite-shipping')); ?>');
                }
            },
            error: function() {
                alert('<?php echo esc_js(__('Terjadi kesalahan. Silakan coba lagi.', 'agenwebsite-shipping')); ?>');
                $btn.prop('disabled', false).html('<span class="dashicons dashicons-whatsapp"></span> <?php echo esc_js(__('Klaim Bonus', 'agenwebsite-shipping')); ?>');
            }
        });
    });

    // Copy coupon code handler
    $(document).on('click', '.aw-btn-copy', function() {
        var $btn = $(this);
        var code = $btn.data('code');

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(function() {
                $btn.text('<?php echo esc_js(__('Tersalin!', 'agenwebsite-shipping')); ?>');
                setTimeout(function() { $btn.text('<?php echo esc_js(__('Salin', 'agenwebsite-shipping')); ?>'); }, 2000);
            });
        } else {
            // Fallback for older browsers
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(code).select();
            document.execCommand('copy');
            $temp.remove();
            $btn.text('<?php echo esc_js(__('Tersalin!', 'agenwebsite-shipping')); ?>');
            setTimeout(function() { $btn.text('<?php echo esc_js(__('Salin', 'agenwebsite-shipping')); ?>'); }, 2000);
        }
    });

    // Expand hidden coupons
    $(document).on('click', '.aw-btn-expand-coupons', function() {
        $(this).closest('.aw-task-approved').find('.aw-task-coupon-row:hidden').slideDown(150);
        $(this).remove();
    });

});
</script>
<?php endif; ?>
