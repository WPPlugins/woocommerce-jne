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
// - approved: Full dashboard access
// - pending_review (yellow): Manual review banner only (no dashboard)
// - rejected (red): Contact support message
// - not_analyzed: Store analysis UI
// - error: Show error and fallback to analysis UI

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

// Keep existing fulfillment permission check
$can_use_fulfillment = $smart_analysis->can_use_fulfillment();

// Note: Wallet balance, KYC status, and COD status are loaded via AJAX for faster page load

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


        <!-- Gamification - Misi & Hadiah Card -->
        <div class="aw-fulfillment-card aw-gamification-card aw-card-full-width">
            <div class="aw-card-header">
                <h3><span class="dashicons dashicons-awards"></span> Misi & Hadiah</h3>
                <button type="button" class="aw-refresh-btn" id="aw-refresh-tasks" title="Refresh">
                    <span class="dashicons dashicons-update"></span>
                </button>
            </div>
            <div class="aw-card-body">
                <div id="aw-gamification-loading" class="aw-gamification-loading">
                    <span class="spinner is-active" style="float: none;"></span>
                    <p>Memuat misi...</p>
                </div>
                <div id="aw-gamification-content" style="display: none;">
                    <div class="aw-gamification-intro">
                        <p>Selesaikan misi berikut untuk mendapatkan bonus saldo!</p>
                    </div>
                    <div id="aw-gamification-tasks" class="aw-gamification-tasks">
                        <!-- Tasks will be loaded via AJAX -->
                    </div>
                </div>
                <div id="aw-gamification-error" style="display: none;">
                    <p class="aw-error-message">
                        <span class="dashicons dashicons-warning"></span>
                        <span id="aw-gamification-error-text">Gagal memuat misi</span>
                    </p>
                </div>
            </div>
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
                    <div class="aw-wallet-actions">
                        <button type="button" class="button button-primary aw-topup-btn" id="aw-open-topup">
                            <span class="dashicons dashicons-plus-alt2"></span> Top Up Saldo
                        </button>
                        <button type="button" class="button aw-history-btn" id="aw-view-history">
                            <span class="dashicons dashicons-list-view"></span> Riwayat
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

    <style>
        /* Gamification Card Styles */
        .aw-gamification-card {
            background: linear-gradient(135deg, #fff 0%, #f0fdf4 100%);
        }

        .aw-gamification-card .aw-card-header h3 {
            color: #166534;
        }

        .aw-gamification-card .aw-card-header h3 .dashicons {
            color: #22c55e;
        }

        .aw-gamification-loading {
            text-align: center;
            padding: 30px;
        }

        .aw-gamification-loading p {
            margin: 10px 0 0;
            color: #64748b;
        }

        .aw-gamification-intro {
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e2e8f0;
        }

        .aw-gamification-intro p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .aw-gamification-tasks {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .aw-task-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px 20px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            transition: all 0.2s ease;
        }

        .aw-task-item:hover {
            border-color: #86efac;
            box-shadow: 0 2px 8px rgba(34, 197, 94, 0.1);
        }

        .aw-task-item.completed {
            background: #f0fdf4;
            border-color: #86efac;
        }

        .aw-task-info {
            display: flex;
            align-items: center;
            gap: 16px;
            flex: 1;
            padding-right: 10px;
        }

        .aw-task-icon {
            width: 44px;
            height: 44px;
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #22c55e;
            flex-shrink: 0;
        }

        .aw-task-item.completed .aw-task-icon {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: white;
        }

        .aw-task-details {
            flex: 1;
        }

        .aw-task-title {
            display: block;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 4px;
            font-size: 15px;
        }

        .aw-task-description {
            display: block;
            font-size: 13px;
            color: #64748b;
            line-height: 1.4;
        }

        .aw-task-prize {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            margin-right: 16px;
        }

        .aw-task-prize-label {
            font-size: 11px;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .aw-task-prize-amount {
            font-size: 18px;
            font-weight: 700;
            color: #16a34a;
        }

        .aw-task-action {
            flex-shrink: 0;
        }

        .aw-btn-claim {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #25D366;
            color: white;
            padding: 10px 18px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
            cursor: pointer;
        }

        .aw-btn-claim:hover {
            background: #128C7E;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 211, 102, 0.3);
            color: white;
        }

        .aw-btn-claim svg {
            width: 16px;
            height: 16px;
        }

        .aw-badge-completed,
        .aw-badge-claimed {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: white;
            padding: 10px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            text-align: center;
            min-width: 120px;
        }

        .aw-badge-completed .dashicons,
        .aw-badge-claimed-icon .dashicons {
            font-size: 18px;
            width: 18px;
            height: 18px;
        }

        .aw-badge-claimed-icon {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .aw-badge-claimed-text {
            font-weight: 600;
            font-size: 13px;
        }

        .aw-badge-claimed-date {
            font-size: 11px;
            opacity: 0.9;
            font-weight: 400;
        }

        .aw-gamification-empty {
            text-align: center;
            padding: 30px;
            color: #64748b;
        }

        .aw-error-message {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #fef2f2;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            margin: 0;
        }

        @media (max-width: 768px) {
            .aw-task-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .aw-task-prize {
                align-items: flex-start;
                margin-right: 0;
            }

            .aw-task-action {
                width: 100%;
            }

            .aw-btn-claim,
            .aw-badge-completed,
            .aw-badge-claimed {
                width: 100%;
                justify-content: center;
            }
        }
    </style>

    <!-- Top Up Modal -->
    <div id="aw-topup-modal" class="aw-modal" style="display: none;">
        <div class="aw-modal-overlay"></div>
        <div class="aw-modal-container aw-modal-medium">
            <div class="aw-modal-header">
                <h3><span class="dashicons dashicons-plus-alt2"></span> Top Up Saldo</h3>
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
                            <input type="number" id="aw-topup-amount" name="amount" min="10000" max="100000000" step="1000" value="100000">
                        </div>
                        <p class="aw-form-hint">Minimal Rp 10.000, maksimal Rp 100.000.000</p>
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
                loadGamificationTasks();
            }

            // Load gamification tasks
            function loadGamificationTasks() {
                $('#aw-gamification-loading').show();
                $('#aw-gamification-content, #aw-gamification-error').hide();

                $.ajax({
                    url: awShipping.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'aw_shipping_get_gamification_tasks',
                        _wpnonce: awShipping._wpnonce
                    },
                    success: function(response) {
                        $('#aw-gamification-loading').hide();

                        if (response.success && response.data.tasks) {
                            renderGamificationTasks(response.data.tasks);
                            $('#aw-gamification-content').show();
                        } else {
                            $('#aw-gamification-error-text').text('Tidak ada misi tersedia saat ini');
                            $('#aw-gamification-error').show();
                        }
                    },
                    error: function() {
                        $('#aw-gamification-loading').hide();
                        $('#aw-gamification-error-text').text('Gagal memuat misi');
                        $('#aw-gamification-error').show();
                    }
                });
            }

            // Render gamification tasks
            function renderGamificationTasks(tasks) {
                var html = '';
                var siteUrl = '<?php echo esc_js(home_url()); ?>';
                var license = '<?php echo esc_js(aw_shipping_license()); ?>';

                if (tasks.length === 0) {
                    html = '<div class="aw-gamification-empty"><p>Tidak ada misi tersedia saat ini.</p></div>';
                } else {
                    tasks.forEach(function(task) {
                        // API returns 'completed' not 'is_completed'
                        var isCompleted = task.completed || false;
                        var completedAt = task.completed_at ? new Date(task.completed_at) : null;

                        // Use whatsapp_link from API if available, otherwise build from template
                        var whatsappLink = task.whatsapp_link || '';
                        if (!whatsappLink && task.whatsapp_message_template) {
                            var whatsappMessage = task.whatsapp_message_template
                                .replace(/\{\{task_name\}\}/g, task.title || '')
                                .replace(/\{\{site_url\}\}/g, siteUrl)
                                .replace(/\{\{license_code\}\}/g, license)
                                .replace(/\{\{prize_amount\}\}/g, formatRupiah(task.prize_amount || 0));
                            whatsappLink = 'https://support.agenwebsite.com/?text=' + encodeURIComponent(whatsappMessage);
                        }

                        html += '<div class="aw-task-item' + (isCompleted ? ' completed' : '') + '">';
                        html += '  <div class="aw-task-info">';
                        html += '    <div class="aw-task-icon">';
                        if (isCompleted) {
                            html += '      <span class="dashicons dashicons-yes-alt"></span>';
                        } else {
                            html += '      <span class="dashicons dashicons-awards"></span>';
                        }
                        html += '    </div>';
                        html += '    <div class="aw-task-details">';
                        html += '      <span class="aw-task-title">' + escapeHtml(task.title || '') + '</span>';
                        html += '      <span class="aw-task-description">' + escapeHtml(task.description || '') + '</span>';
                        html += '    </div>';
                        html += '  </div>';
                        html += '  <div class="aw-task-prize">';
                        html += '    <span class="aw-task-prize-label">Hadiah</span>';
                        html += '    <span class="aw-task-prize-amount">' + formatRupiah(task.prize_amount || 0) + '</span>';
                        html += '  </div>';
                        html += '  <div class="aw-task-action">';
                        if (isCompleted) {
                            html += '    <div class="aw-badge-claimed">';
                            html += '      <span class="aw-badge-claimed-text">Sudah Diklaim</span>';
                            if (completedAt) {
                                html += '      <span class="aw-badge-claimed-date">' + formatDate(completedAt) + '</span>';
                            }
                            html += '    </div>';
                        } else {
                            html += '    <a href="' + whatsappLink + '" target="_blank" class="aw-btn-claim">';
                            html += '      <svg viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
                            html += '      Klaim Hadiah';
                            html += '    </a>';
                        }
                        html += '  </div>';
                        html += '</div>';
                    });
                }

                $('#aw-gamification-tasks').html(html);
            }

            // Format date helper
            function formatDate(date) {
                var options = { day: 'numeric', month: 'short', year: 'numeric' };
                return date.toLocaleDateString('id-ID', options);
            }

            // Format rupiah
            function formatRupiah(amount) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
            }

            // Escape HTML
            function escapeHtml(text) {
                var div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            // Refresh tasks
            $('#aw-refresh-tasks').on('click', function() {
                var $btn = $(this);
                $btn.addClass('spinning');
                loadGamificationTasks();
                setTimeout(function() {
                    $btn.removeClass('spinning');
                }, 1000);
            });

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
                        } else {
                            $('#aw-wallet-balance').text('Rp 0');
                        }
                    },
                    error: function() {
                        $('#aw-wallet-balance').text('Rp 0');
                    }
                });
            }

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

            // Quick amount buttons
            $('.aw-quick-amount').on('click', function() {
                var amount = $(this).data('amount');
                $('#aw-topup-amount').val(amount);
            });

            // Submit top up
            $('#aw-topup-submit').on('click', function() {
                var $btn = $(this);
                var amount = parseInt($('#aw-topup-amount').val());

                if (amount < 10000) {
                    alert('Minimal top up adalah Rp 10.000');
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
                        if (response.success && response.data.payment_url) {
                            // Redirect to payment page
                            window.location.href = response.data.payment_url;
                        } else {
                            alert(response.data.message || 'Gagal membuat topup');
                            $btn.prop('disabled', false).html('Lanjut ke Pembayaran');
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
        });
    </script>
<?php endif; ?>
