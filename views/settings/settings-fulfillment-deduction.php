<?php
/**
 * Fulfillment Deduction History Tab
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get license info
$license_data = get_option('aw_shipping_license', array());
$license_code = aw_shipping_license();
$license_type = isset($license_data['type']) ? $license_data['type'] : 'free';
$is_free = $license_type === 'free';

// Check eligibility via API
$smart_analysis = new AWShipping_Smart_Analysis();
$eligibility = $smart_analysis->check_eligibility_api();
$analysis_status = $eligibility['analysis_status'] ?? 'not_analyzed';

// Show access denied if not approved
if ($analysis_status !== 'approved') :
?>
<div class="aw-fulfillment-container">
    <div class="aw-access-denied">
        <span class="dashicons dashicons-lock"></span>
        <h3>Akses Terbatas</h3>
        <p>Anda perlu menyelesaikan proses verifikasi toko terlebih dahulu untuk mengakses fitur ini.</p>
        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'); ?>" class="button button-primary">
            Kembali ke Dashboard
        </a>
    </div>
</div>
<?php else : ?>
<div class="aw-fulfillment-container">
    <!-- Header Section -->
    <div class="aw-fulfillment-header">
        <div class="aw-fulfillment-title">
            <h2><span class="dashicons dashicons-chart-line"></span> Riwayat Saldo</h2>
            <p>Lihat semua transaksi pemotongan dan pengembalian saldo</p>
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

    <!-- Balance Deduction History Card -->
    <div class="aw-fulfillment-card aw-deduction-card aw-card-full-width">
        <div class="aw-card-header">
            <h3><span class="dashicons dashicons-chart-line"></span> Riwayat Saldo</h3>
            <button type="button" class="aw-refresh-btn" id="aw-refresh-deduction" title="Refresh">
                <span class="dashicons dashicons-update"></span>
            </button>
        </div>
        <div class="aw-card-body">
            <!-- Loading state -->
            <div id="aw-deduction-loading" class="aw-mini-loading">
                <span class="spinner is-active"></span>
            </div>

            <!-- Deduction Table -->
            <div id="aw-deduction-content" style="display: none;">
                <table class="aw-deduction-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Tipe</th>
                            <th>Order ID</th>
                            <th>AWB</th>
                            <th>Kurir</th>
                            <th>Ongkir</th>
                            <th>Fee</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody id="aw-deduction-list">
                        <!-- Populated via AJAX -->
                    </tbody>
                </table>
            </div>

            <!-- Empty state -->
            <div id="aw-deduction-empty" style="display: none;">
                <p class="aw-empty-mini">
                    <span class="dashicons dashicons-info"></span>
                    Belum ada Riwayat Saldo.
                </p>
            </div>

            <!-- Pagination -->
            <div id="aw-deduction-pagination" class="aw-pagination" style="display: none;">
                <button type="button" class="button" id="aw-deduction-prev" disabled>&laquo; Prev</button>
                <span id="aw-deduction-page-info">Halaman 1 dari 1</span>
                <button type="button" class="button" id="aw-deduction-next" disabled>Next &raquo;</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Additional styles for deduction page */
.aw-access-denied {
    text-align: center;
    padding: 60px 20px;
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
}

.aw-access-denied .dashicons {
    font-size: 48px;
    width: 48px;
    height: 48px;
    color: #94a3b8;
    margin-bottom: 16px;
}

.aw-access-denied h3 {
    margin: 0 0 8px;
    font-size: 20px;
    color: #1e293b;
}

.aw-access-denied p {
    color: #64748b;
    margin-bottom: 20px;
}

/* Transaction Type Badges */
.aw-type-badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    cursor: default;
}

.aw-badge-deduction {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}

.aw-badge-credit,
.aw-badge-refund {
    background: #f0fdf4;
    color: #16a34a;
    border: 1px solid #bbf7d0;
}

.aw-badge-reward {
    background: #fefce8;
    color: #ca8a04;
    border: 1px solid #fde047;
}

/* Total amount styling */
.aw-total-deduction {
    color: #dc2626;
}

.aw-total-credit {
    color: #16a34a;
}
</style>

<script>
jQuery(document).ready(function($) {
    var awShipping = window.aw_shipping || {};

    // ========================================
    // Balance Deduction History
    // ========================================
    var deductionPage = 1;
    var deductionTotalPages = 1;
    var deductionHasNext = false;
    var deductionHasPrev = false;
    var deductionLimit = 10;

    // Load on page load
    loadDeductionHistory(1);

    // Refresh deduction history
    $('#aw-refresh-deduction').on('click', function() {
        var $btn = $(this);
        $btn.addClass('spinning');
        loadDeductionHistory(1, function() {
            $btn.removeClass('spinning');
        });
    });

    // Pagination
    $('#aw-deduction-prev').on('click', function() {
        if (deductionHasPrev) {
            loadDeductionHistory(deductionPage - 1);
        }
    });

    $('#aw-deduction-next').on('click', function() {
        if (deductionHasNext) {
            loadDeductionHistory(deductionPage + 1);
        }
    });

    function loadDeductionHistory(page, callback) {
        $('#aw-deduction-loading').show();
        $('#aw-deduction-content, #aw-deduction-empty, #aw-deduction-pagination').hide();

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_deduction_history',
                _wpnonce: awShipping._wpnonce,
                page: page,
                limit: deductionLimit
            },
            success: function(response) {
                $('#aw-deduction-loading').hide();

                if (response.success && response.data.transactions && response.data.transactions.length > 0) {
                    var html = '';
                    $.each(response.data.transactions, function(i, item) {
                        var rowClass = item.is_credit ? 'aw-row-credit' : 'aw-row-deduction';
                        var typeBadge = '';
                        var totalClass = item.is_credit ? 'aw-total-credit' : 'aw-total-deduction';

                        // Determine badge based on transaction type
                        if (item.transaction_type === 'gamification_reward') {
                            typeBadge = '<span class="aw-type-badge aw-badge-reward">Reward Misi</span>';
                        } else if (item.transaction_type === 'payment_credit') {
                            typeBadge = '<span class="aw-type-badge aw-badge-credit" title="' + (item.refund_reason || '') + '">Pengembalian</span>';
                        } else if (item.transaction_type === 'refund') {
                            typeBadge = '<span class="aw-type-badge aw-badge-refund" title="' + (item.refund_reason || '') + '">Refund</span>';
                        } else {
                            typeBadge = '<span class="aw-type-badge aw-badge-deduction">Pemotongan</span>';
                        }

                        // Use display_reference for gamification (shows task title), otherwise order_id
                        var displayRef = item.display_reference || item.order_id || '-';

                        html += '<tr class="' + rowClass + '">';
                        html += '<td>' + (item.formatted_date || '-') + '</td>';
                        html += '<td>' + typeBadge + '</td>';
                        html += '<td><code>' + displayRef + '</code></td>';
                        html += '<td><code>' + (item.airwaybill || '-') + '</code></td>';
                        html += '<td>' + (item.courier || '-') + '</td>';
                        html += '<td>' + (item.formatted_shipping || '-') + '</td>';
                        html += '<td>' + (item.formatted_fee || '-') + '</td>';
                        html += '<td><strong class="' + totalClass + '">' + (item.formatted_total || '-') + '</strong></td>';
                        html += '</tr>';
                    });

                    $('#aw-deduction-list').html(html);
                    $('#aw-deduction-content').show();

                    // Update pagination state from API response
                    deductionPage = response.data.page || page;
                    deductionTotalPages = response.data.total_pages || 1;
                    deductionHasNext = response.data.has_next || false;
                    deductionHasPrev = response.data.has_prev || false;

                    // Show pagination info
                    $('#aw-deduction-page-info').text('Halaman ' + deductionPage + ' dari ' + deductionTotalPages + ' (' + response.data.total + ' transaksi)');
                    $('#aw-deduction-prev').prop('disabled', !deductionHasPrev);
                    $('#aw-deduction-next').prop('disabled', !deductionHasNext);
                    $('#aw-deduction-pagination').show();
                } else {
                    $('#aw-deduction-empty').show();
                }
            },
            error: function() {
                $('#aw-deduction-loading').hide();
                $('#aw-deduction-empty').show();
            },
            complete: function() {
                if (typeof callback === 'function') {
                    callback();
                }
            }
        });
    }
});
</script>
<?php endif; ?>
