<?php
/**
 * Fulfillment API Logs Tab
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
            <h2><span class="dashicons dashicons-media-text"></span> Log API Fulfillment</h2>
            <p>Monitor semua request dan response API fulfillment</p>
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

    <!-- API Logs Card -->
    <div class="aw-fulfillment-card aw-api-logs-card aw-card-full-width">
        <div class="aw-card-header">
            <h3><span class="dashicons dashicons-media-text"></span> Log API Fulfillment</h3>
            <div class="aw-card-actions" style="display: flex; gap: 8px;">
                <button type="button" class="aw-refresh-btn" id="aw-refresh-logs" title="Refresh">
                    <span class="dashicons dashicons-update"></span>
                </button>
                <button type="button" class="button button-small" id="aw-clear-logs" title="Hapus Semua Log" style="color: #d63638;">
                    <span class="dashicons dashicons-trash"></span> Hapus Semua
                </button>
            </div>
        </div>
        <div class="aw-card-body">
            <!-- Filter Controls -->
            <div class="aw-logs-filters" style="display: flex; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; background: #f8fafc; padding: 16px; border-radius: 8px;">
                <select id="aw-logs-filter-status" style="padding: 6px 10px; border-radius: 4px; min-width: 150px;">
                    <option value="">Semua Status</option>
                    <option value="success">Success (2xx)</option>
                    <option value="error">Error (4xx/5xx)</option>
                </select>
                <select id="aw-logs-filter-method" style="padding: 6px 10px; border-radius: 4px; min-width: 100px;">
                    <option value="">Semua Method</option>
                    <option value="GET">GET</option>
                    <option value="POST">POST</option>
                    <option value="PUT">PUT</option>
                    <option value="DELETE">DELETE</option>
                </select>
                <input type="text" id="aw-logs-filter-endpoint" placeholder="Filter endpoint..." style="padding: 6px 10px; border-radius: 4px; min-width: 200px;">
                <input type="date" id="aw-logs-filter-date" style="padding: 6px 10px; border-radius: 4px;">
                <button type="button" class="button" id="aw-logs-apply-filter">
                    <span class="dashicons dashicons-filter"></span> Filter
                </button>
            </div>

            <!-- Loading State -->
            <div id="aw-logs-loading" class="aw-mini-loading">
                <span class="spinner is-active"></span>
            </div>

            <!-- Logs Table -->
            <div id="aw-logs-content" style="display: none;">
                <div style="overflow-x: auto;">
                    <table class="aw-logs-table" style="width: 100%; border-collapse: collapse; font-size: 13px; min-width: 800px;">
                        <thead>
                            <tr style="background: var(--kiriman-bg-section, #f8fafc);">
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600; white-space: nowrap;">Waktu</th>
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600;">Endpoint</th>
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600; white-space: nowrap;">Method</th>
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600; white-space: nowrap;">Status</th>
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600; white-space: nowrap;">Durasi</th>
                                <th style="padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--kiriman-border, #e2e8f0); font-weight: 600; white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="aw-logs-list">
                            <!-- Populated via AJAX -->
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Empty State -->
            <div id="aw-logs-empty" style="display: none;">
                <p class="aw-empty-mini">
                    <span class="dashicons dashicons-info"></span>
                    Belum ada log API tercatat. Log akan muncul setelah ada request ke API fulfillment.
                </p>
            </div>

            <!-- Pagination -->
            <div id="aw-logs-pagination" class="aw-pagination" style="display: none;">
                <button type="button" class="button" id="aw-logs-prev" disabled>&laquo; Prev</button>
                <span id="aw-logs-page-info">Halaman 1 dari 1</span>
                <button type="button" class="button" id="aw-logs-next" disabled>Next &raquo;</button>
            </div>
        </div>
    </div>
</div>

<!-- Log Detail Modal -->
<div id="aw-log-detail-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 100000;"></div>
    <div class="aw-modal-container" style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #fff; border-radius: 8px; max-width: 900px; width: 90%; max-height: 90vh; overflow: hidden; z-index: 100001; box-shadow: 0 20px 50px rgba(0,0,0,0.3);">
        <div class="aw-modal-header" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid #e2e8f0;">
            <h3 style="margin: 0; font-size: 16px;"><span class="dashicons dashicons-media-text"></span> Detail Log API</h3>
            <button type="button" class="aw-modal-close" id="aw-log-modal-close" style="background: none; border: none; cursor: pointer; font-size: 20px;">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body" style="padding: 20px; overflow-y: auto; max-height: calc(90vh - 130px);">
            <div class="aw-log-detail-grid">
                <div class="aw-log-meta" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; padding: 16px; background: #f8fafc; border-radius: 8px; margin-bottom: 20px;">
                    <p style="margin: 0; font-size: 13px;"><strong>Timestamp:</strong><br><span id="aw-log-timestamp">-</span></p>
                    <p style="margin: 0; font-size: 13px;"><strong>Endpoint:</strong><br><span id="aw-log-endpoint">-</span></p>
                    <p style="margin: 0; font-size: 13px;"><strong>Method:</strong><br><span id="aw-log-method">-</span></p>
                    <p style="margin: 0; font-size: 13px;"><strong>HTTP Status:</strong><br><span id="aw-log-status">-</span></p>
                    <p style="margin: 0; font-size: 13px;"><strong>Duration:</strong><br><span id="aw-log-duration">-</span></p>
                </div>
                <div class="aw-log-bodies">
                    <div class="aw-log-section" style="margin-bottom: 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <h4 style="margin: 0; font-size: 14px; font-weight: 600; color: #64748b;">Request Body</h4>
                            <button type="button" class="button button-small" id="aw-log-copy-request">
                                Copy
                            </button>
                        </div>
                        <pre id="aw-log-request" style="background: #1e293b; color: #e2e8f0; padding: 16px; border-radius: 8px; overflow-x: auto; font-family: 'Monaco', 'Menlo', monospace; font-size: 12px; line-height: 1.5; max-height: 250px; overflow-y: auto; white-space: pre-wrap; word-wrap: break-word;">-</pre>
                    </div>
                    <div class="aw-log-section">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <h4 style="margin: 0; font-size: 14px; font-weight: 600; color: #64748b;">Response Body</h4>
                            <button type="button" class="button button-small" id="aw-log-copy-response">
                                Copy
                            </button>
                        </div>
                        <pre id="aw-log-response" style="background: #1e293b; color: #e2e8f0; padding: 16px; border-radius: 8px; overflow-x: auto; font-family: 'Monaco', 'Menlo', monospace; font-size: 12px; line-height: 1.5; max-height: 250px; overflow-y: auto; white-space: pre-wrap; word-wrap: break-word;">-</pre>
                    </div>
                </div>
            </div>
        </div>
        <div class="aw-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; padding: 16px 20px; border-top: 1px solid #e2e8f0;">
            <button type="button" class="button button-secondary" id="aw-log-close">Tutup</button>
        </div>
    </div>
</div>

<style>
/* Additional styles for API logs page */
.aw-logs-filters .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
}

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

.aw-logs-table tbody tr:hover {
    background: #f8fafc;
}

.aw-status-success {
    color: #16a34a;
    font-weight: 600;
}

.aw-status-error {
    color: #dc2626;
    font-weight: 600;
}
</style>

<script>
jQuery(document).ready(function($) {
    var awShipping = window.aw_shipping || {};

    // ========================================
    // API Logs
    // ========================================
    var apiLogsPage = 1;
    var apiLogsTotalPages = 1;
    var apiLogsPerPage = 25;

    // Load on page load
    loadApiLogs(1);

    // Refresh logs
    $('#aw-refresh-logs').on('click', function() {
        var $btn = $(this);
        $btn.addClass('spinning');
        loadApiLogs(apiLogsPage, function() {
            $btn.removeClass('spinning');
        });
    });

    // Apply filter
    $('#aw-logs-apply-filter').on('click', function() {
        loadApiLogs(1);
    });

    // Clear all logs
    $('#aw-clear-logs').on('click', function() {
        if (!confirm('Apakah Anda yakin ingin menghapus semua log API? Tindakan ini tidak dapat dibatalkan.')) {
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_clear_api_logs',
                _wpnonce: awShipping._wpnonce
            },
            success: function(response) {
                if (response.success) {
                    loadApiLogs(1);
                    alert(response.data.message);
                } else {
                    alert(response.data.message || 'Gagal menghapus log');
                }
            },
            complete: function() {
                $btn.prop('disabled', false);
            }
        });
    });

    // Filter change handlers (on Enter key)
    $('#aw-logs-filter-endpoint').on('keypress', function(e) {
        if (e.which === 13) {
            loadApiLogs(1);
        }
    });

    // Pagination
    $('#aw-logs-prev').on('click', function() {
        if (apiLogsPage > 1) {
            loadApiLogs(apiLogsPage - 1);
        }
    });

    $('#aw-logs-next').on('click', function() {
        if (apiLogsPage < apiLogsTotalPages) {
            loadApiLogs(apiLogsPage + 1);
        }
    });

    function loadApiLogs(page, callback) {
        $('#aw-logs-loading').show();
        $('#aw-logs-content, #aw-logs-empty, #aw-logs-pagination').hide();

        var filters = {
            status: $('#aw-logs-filter-status').val(),
            method: $('#aw-logs-filter-method').val(),
            endpoint: $('#aw-logs-filter-endpoint').val(),
            date: $('#aw-logs-filter-date').val()
        };

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_api_logs',
                _wpnonce: awShipping._wpnonce,
                page: page,
                per_page: apiLogsPerPage,
                status: filters.status,
                method: filters.method,
                endpoint: filters.endpoint,
                date: filters.date
            },
            success: function(response) {
                $('#aw-logs-loading').hide();

                if (response.success) {
                    if (response.data.logs && response.data.logs.length > 0) {
                        var html = '';
                        $.each(response.data.logs, function(i, log) {
                            var statusClass = log.http_status >= 200 && log.http_status < 300
                                ? 'aw-status-success'
                                : 'aw-status-error';

                            html += '<tr style="border-bottom: 1px solid #e2e8f0;">';
                            html += '<td style="padding: 12px 16px; white-space: nowrap;">' + escapeHtml(log.timestamp) + '</td>';
                            html += '<td style="padding: 12px 16px;"><code style="background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: 12px; word-break: break-all;">' + escapeHtml(log.endpoint) + '</code></td>';
                            html += '<td style="padding: 12px 16px;"><span style="background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600;">' + log.method + '</span></td>';
                            html += '<td style="padding: 12px 16px;"><span class="' + statusClass + '">' + (log.http_status || 'Error') + '</span></td>';
                            html += '<td style="padding: 12px 16px;">' + (log.duration_ms || 0) + 'ms</td>';
                            html += '<td style="padding: 12px 16px;"><button type="button" class="button button-small aw-view-log" data-log-id="' + log.id + '">Detail</button></td>';
                            html += '</tr>';
                        });

                        $('#aw-logs-list').html(html);
                        $('#aw-logs-content').show();

                        // Update pagination
                        apiLogsPage = response.data.page || page;
                        apiLogsTotalPages = response.data.total_pages || 1;

                        if (apiLogsTotalPages > 1) {
                            $('#aw-logs-page-info').text('Halaman ' + apiLogsPage + ' dari ' + apiLogsTotalPages);
                            $('#aw-logs-prev').prop('disabled', apiLogsPage <= 1);
                            $('#aw-logs-next').prop('disabled', apiLogsPage >= apiLogsTotalPages);
                            $('#aw-logs-pagination').show();
                        }
                    } else {
                        $('#aw-logs-empty').show();
                    }
                } else {
                    $('#aw-logs-empty').show();
                }
            },
            error: function() {
                $('#aw-logs-loading').hide();
                $('#aw-logs-empty').show();
            },
            complete: function() {
                if (typeof callback === 'function') {
                    callback();
                }
            }
        });
    }

    // View log detail
    $(document).on('click', '.aw-view-log', function() {
        var logId = $(this).data('log-id');

        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_get_api_log_detail',
                _wpnonce: awShipping._wpnonce,
                log_id: logId
            },
            success: function(response) {
                if (response.success) {
                    var log = response.data;

                    $('#aw-log-timestamp').text(log.timestamp || '-');
                    $('#aw-log-endpoint').text(log.endpoint || '-');
                    $('#aw-log-method').text(log.method || '-');
                    $('#aw-log-status').text(log.http_status || '-');
                    $('#aw-log-duration').text((log.duration_ms || 0) + 'ms');

                    // Pretty print JSON
                    try {
                        var requestObj = JSON.parse(log.request_body);
                        $('#aw-log-request').text(JSON.stringify(requestObj, null, 2));
                    } catch(e) {
                        $('#aw-log-request').text(log.request_body || '-');
                    }

                    try {
                        var responseObj = JSON.parse(log.response_body);
                        $('#aw-log-response').text(JSON.stringify(responseObj, null, 2));
                    } catch(e) {
                        $('#aw-log-response').text(log.response_body || '-');
                    }

                    $('#aw-log-detail-modal').fadeIn(200);
                } else {
                    alert(response.data.message || 'Gagal memuat detail log');
                }
            }
        });
    });

    // Close log detail modal
    $('#aw-log-modal-close, #aw-log-close, #aw-log-detail-modal .aw-modal-overlay').on('click', function() {
        $('#aw-log-detail-modal').fadeOut(200);
    });

    // Copy buttons
    $('#aw-log-copy-request').on('click', function() {
        copyToClipboard($('#aw-log-request').text());
        alert('Request body berhasil disalin!');
    });

    $('#aw-log-copy-response').on('click', function() {
        copyToClipboard($('#aw-log-response').text());
        alert('Response body berhasil disalin!');
    });

    function copyToClipboard(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text);
        } else {
            var $temp = $('<textarea>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(text));
        return div.innerHTML;
    }
});
</script>
<?php endif; ?>
