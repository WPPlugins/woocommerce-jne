<?php
/**
 * Fulfillment Analysis Partial
 * Shows store analysis UI for stores that haven't been analyzed yet
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get store stats for display
$products_count = wp_count_posts('product');
$products_count = isset($products_count->publish) ? intval($products_count->publish) : 0;

$orders = wc_get_orders(array(
    'limit' => -1,
    'return' => 'ids',
    'status' => array('completed', 'processing', 'on-hold'),
));
$orders_count = count($orders);

// Check if already analyzed (local option)
$analysis_result = get_option('aw_shipping_analysis_result', null);
$has_analysis = !empty($analysis_result);
?>

<div class="aw-fulfillment-analysis-container">
    <div class="aw-analysis-header">
        <div class="aw-analysis-badge">
            <span class="dashicons dashicons-store"></span>
            Fitur Shipment
        </div>

        <h2>Fitur Generate Resi</h2>
        <p class="aw-analysis-description">
            Generate nomor resi otomatis langsung dari dashboard WooCommerce Anda. Cetak label pengiriman dalam satu klik dan kirim paket lebih cepat.
        </p>
    </div>

    <!-- Shipment Features -->
    <div class="aw-analysis-features">
        <div class="aw-analysis-feature-item">
            <div class="aw-analysis-feature-icon">
                <span class="dashicons dashicons-media-text"></span>
            </div>
            <div class="aw-analysis-feature-content">
                <h4>Generate Resi Otomatis</h4>
                <p>Buat nomor resi langsung dari halaman pesanan tanpa login ke website kurir</p>
            </div>
        </div>

        <div class="aw-analysis-feature-item">
            <div class="aw-analysis-feature-icon">
                <span class="dashicons dashicons-printer"></span>
            </div>
            <div class="aw-analysis-feature-content">
                <h4>Cetak Label Pengiriman</h4>
                <p>Download dan cetak label dalam satu klik, siap ditempel di paket</p>
            </div>
        </div>

        <div class="aw-analysis-feature-item">
            <div class="aw-analysis-feature-icon">
                <span class="dashicons dashicons-performance"></span>
            </div>
            <div class="aw-analysis-feature-content">
                <h4>Hemat Waktu</h4>
                <p>Proses pengiriman lebih cepat, tidak perlu input data manual berulang</p>
            </div>
        </div>
    </div>

    <!-- Analysis Info -->
    <div class="aw-analysis-info-box">
        <span class="dashicons dashicons-info"></span>
        <div>
            <h4>Mengapa perlu analisis?</h4>
            <p>Analisis membantu kami memverifikasi toko Anda dan memberikan kuota pengiriman yang sesuai dengan kebutuhan bisnis Anda.</p>
        </div>
    </div>

    <!-- Analysis Progress -->
    <div class="aw-analysis-progress" id="aw-analysis-progress" style="display: none;">
        <div class="aw-analysis-progress-container">
            <div class="aw-analysis-progress-bar">
                <div class="aw-analysis-progress-fill" id="aw-progress-fill"></div>
            </div>
            <p class="aw-analysis-progress-text" id="aw-progress-text">Mohon tunggu...</p>
        </div>
    </div>

    <!-- Actions -->
    <div class="aw-analysis-actions">
        <?php if ($has_analysis): ?>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-btn-reanalyze" style="margin: 10px;">
                <span class="dashicons dashicons-update"></span> Aktifkan Fitur Generate Resi
            </button>
        <?php else: ?>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-btn-start-analysis" style="margin: 10px;">
                <span class="dashicons dashicons-store"></span> Aktifkan Fitur Generate Resi
            </button>
        <?php endif; ?>
    </div>
</div>

<?php
// Include shared terms modal
include aw_shipping_plugin_path() . '/views/modals/terms-modal.php';
?>

<style>
.aw-fulfillment-analysis-container {
    margin: 40px auto;
    padding: 30px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

.aw-analysis-header {
    text-align: center;
    margin-bottom: 30px;
}

.aw-analysis-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #ff6600;
    color: white;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 16px;
}

.aw-analysis-badge .dashicons {
    font-size: 14px;
    width: 14px;
    height: 14px;
}

.aw-analysis-header h2 {
    margin: 0 0 12px;
    font-size: 26px;
    color: #015C80;
    font-weight: 700;
}

.aw-analysis-description {
    font-size: 15px;
    color: #475569;
    line-height: 1.6;
    max-width: 550px;
    margin: 0 auto;
}

.aw-analysis-store-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.aw-analysis-stat-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
}

.aw-analysis-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}

.aw-analysis-stat-icon {
    margin-bottom: 12px;
    color: #ff6600;
}

.aw-analysis-stat-icon .dashicons {
    font-size: 32px;
    width: 32px;
    height: 32px;
}

.aw-analysis-stat-number {
    display: block;
    font-size: 28px;
    font-weight: 700;
    color: #015C80;
    margin-bottom: 4px;
}

.aw-analysis-stat-label {
    font-size: 13px;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.aw-analysis-features {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.aw-analysis-feature-item {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
}

.aw-analysis-feature-item:hover {
    border-color: #ff6600;
    box-shadow: 0 4px 12px rgba(255, 102, 0, 0.1);
}

.aw-analysis-feature-icon {
    width: 48px;
    height: 48px;
    background: #fff5eb;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    color: #ff6600;
}

.aw-analysis-feature-icon .dashicons {
    font-size: 24px;
    width: 24px;
    height: 24px;
}

.aw-analysis-feature-content h4 {
    margin: 0 0 6px 0;
    font-size: 14px;
    font-weight: 600;
    color: #015C80;
}

.aw-analysis-feature-content p {
    margin: 0;
    font-size: 12px;
    color: #64748b;
    line-height: 1.5;
}

.aw-analysis-info-box {
    background: #e6f3f7;
    border: 1px solid #b3d9e6;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    gap: 15px;
    margin-bottom: 30px;
}

.aw-analysis-info-box > .dashicons {
    color: #015C80;
    flex-shrink: 0;
    margin-top: 2px;
    font-size: 24px;
    width: 24px;
    height: 24px;
}

.aw-analysis-info-box h4 {
    margin: 0 0 8px 0;
    font-size: 15px;
    color: #015C80;
}

.aw-analysis-info-box p {
    margin: 0;
    font-size: 14px;
    color: #015C80;
    line-height: 1.5;
}

.aw-analysis-progress {
    margin: 30px 0;
}

.aw-analysis-progress-container {
    background: #f8fafc;
    border-radius: 12px;
    padding: 30px;
    text-align: center;
}

.aw-analysis-progress-bar {
    height: 8px;
    background: #e2e8f0;
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 15px;
}

.aw-analysis-progress-fill {
    height: 100%;
    background: #ff6600;
    border-radius: 4px;
    width: 0%;
    transition: width 0.3s ease;
}

.aw-analysis-progress-text {
    margin: 12px 0 0 0;
    color: #64748b;
    font-size: 14px;
}

.aw-analysis-actions {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 15px;
}

.aw-analysis-actions .aw-button {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 14px 32px !important;
    font-size: 16px !important;
    font-weight: 600;
    height: auto !important;
    line-height: 1.4 !important;
}

.aw-analysis-actions .aw-button .dashicons {
    font-size: 20px;
    width: 20px;
    height: 20px;
}

@media (max-width: 768px) {
    .aw-analysis-features,
    .aw-analysis-store-summary {
        grid-template-columns: 1fr;
    }
}

</style>

<script>
jQuery(document).ready(function($) {
    var awShipping = window.aw_shipping || {};
    var analysisNonce = '<?php echo wp_create_nonce('aw-wizard-nonce'); ?>';

    // Hide sidebar when analysis container is shown (user not eligible)
    if ($('.aw-fulfillment-analysis-container').length > 0) {
        $('.aw-sidebar').hide();
        // Make content area full width
        $('.aw-content-area').css('margin-left', '0');
    }

    var progressSteps = [
        { progress: 10, text: 'Memulai...' },
        { progress: 30, text: 'Mengumpulkan data...' },
        { progress: 50, text: 'Memproses informasi...' },
        { progress: 70, text: 'Hampir selesai...' },
        { progress: 90, text: 'Menyelesaikan...' }
    ];

    function runAnalysis() {
        $('#aw-analysis-progress').show();
        $('#aw-btn-start-analysis, #aw-btn-reanalyze').prop('disabled', true).addClass('loading');

        var currentStep = 0;

        function updateProgress() {
            if (currentStep < progressSteps.length) {
                var step = progressSteps[currentStep];
                $('#aw-progress-fill').css('width', step.progress + '%');
                $('#aw-progress-text').text(step.text);
                currentStep++;
                setTimeout(updateProgress, 900);
            }
        }

        updateProgress();

        // Call API
        $.ajax({
            url: awShipping.ajax_url,
            type: 'POST',
            data: {
                action: 'aw_shipping_smart_analysis',
                nonce: analysisNonce
            },
            success: function(response) {
                $('#aw-progress-fill').css('width', '100%');

                setTimeout(function() {
                    if (response.success) {
                        // Reload page to show dashboard
                        window.location.reload();
                    } else {
                        alert(response.data.message || 'Terjadi kesalahan');
                        $('#aw-analysis-progress').hide();
                        $('#aw-btn-start-analysis, #aw-btn-reanalyze').prop('disabled', false).removeClass('loading');
                    }
                }, 300);
            },
            error: function() {
                alert('Gagal terhubung ke server');
                $('#aw-analysis-progress').hide();
                $('#aw-btn-start-analysis, #aw-btn-reanalyze').prop('disabled', false).removeClass('loading');
            }
        });
    }

    // Show terms modal when clicking the activation button (uses global function from terms-modal.php)
    $('#aw-btn-start-analysis, #aw-btn-reanalyze').on('click', function() {
        if (typeof window.awOpenTermsModal === 'function') {
            window.awOpenTermsModal();
        }
    });

    // Run analysis when user agrees to terms (uses global handler from terms-modal.php)
    $('#aw-terms-agree').on('click', function() {
        if (typeof window.awCloseTermsModal === 'function') {
            window.awCloseTermsModal();
        }
        runAnalysis();
    });
});
</script>
