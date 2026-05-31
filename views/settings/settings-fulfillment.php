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
    <div class="notice notice-info" style="margin: 20px 0;">
        <p><strong>AgenWebsite Everpro Integration Aktif</strong></p>
        <p>Fitur Generate Resi dikelola melalui plugin AgenWebsite Everpro Integration. Anda dapat membuat AWB melalui halaman Order dengan menu Everpro.</p>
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
