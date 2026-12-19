<?php
/**
 * Smart Analysis step template
 * Collects store products/orders and runs AI-powered analysis
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Check eligibility first - if already approved, redirect to analysis-result
$smart_analysis = new AWShipping_Smart_Analysis();
$eligibility = $smart_analysis->check_eligibility_api();

// If user is already eligible (approved) or has analysis result, redirect to analysis-result step
if (
    (isset($eligibility['eligible']) && $eligibility['eligible'] === true) ||
    (isset($eligibility['analysis_status']) && in_array($eligibility['analysis_status'], array('approved', 'pending_review'), true)) ||
    (isset($eligibility['risk_level']) && $eligibility['risk_level'] === 'green')
) {
    wp_redirect(admin_url('index.php?page=aw-setup&step=analysis-result'));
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

// Check if already analyzed
$analysis_result = get_option('aw_shipping_analysis_result', null);
$has_analysis = !empty($analysis_result);
?>

<div class="aw-wizard-step aw-wizard-smart-analysis">
    <div class="aw-wizard-analysis-header">
        <!-- Feature Badge -->
        <div class="aw-wizard-feature-badge">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="1" y="3" width="15" height="13"></rect>
                <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                <circle cx="5.5" cy="18.5" r="2.5"></circle>
                <circle cx="18.5" cy="18.5" r="2.5"></circle>
            </svg>
            <?php esc_html_e('Fitur Shipment', 'agenwebsite-shipping'); ?>
        </div>

        <h2><?php esc_html_e('Fitur Generate Resi', 'agenwebsite-shipping'); ?></h2>
        <p class="aw-wizard-description">
            <?php esc_html_e('Generate nomor resi otomatis langsung dari dashboard WooCommerce Anda. Cetak label pengiriman dalam satu klik dan kirim paket lebih cepat.', 'agenwebsite-shipping'); ?>
        </p>
    </div>

    <!-- Shipment Features -->
    <div class="aw-wizard-shipment-features">
        <div class="aw-wizard-feature-item">
            <div class="aw-wizard-feature-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                </svg>
            </div>
            <div class="aw-wizard-feature-content">
                <h4><?php esc_html_e('Generate Resi Otomatis', 'agenwebsite-shipping'); ?></h4>
                <p><?php esc_html_e('Buat nomor resi langsung dari halaman pesanan tanpa login ke website kurir', 'agenwebsite-shipping'); ?></p>
            </div>
        </div>

        <div class="aw-wizard-feature-item">
            <div class="aw-wizard-feature-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <rect x="6" y="14" width="12" height="8"></rect>
                </svg>
            </div>
            <div class="aw-wizard-feature-content">
                <h4><?php esc_html_e('Cetak Label Pengiriman', 'agenwebsite-shipping'); ?></h4>
                <p><?php esc_html_e('Download dan cetak label dalam satu klik, siap ditempel di paket', 'agenwebsite-shipping'); ?></p>
            </div>
        </div>

        <div class="aw-wizard-feature-item">
            <div class="aw-wizard-feature-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
            </div>
            <div class="aw-wizard-feature-content">
                <h4><?php esc_html_e('Hemat Waktu', 'agenwebsite-shipping'); ?></h4>
                <p><?php esc_html_e('Proses pengiriman lebih cepat, tidak perlu input data manual berulang', 'agenwebsite-shipping'); ?></p>
            </div>
        </div>
    </div>

    <!-- Analysis Info -->
    <div class="aw-wizard-analysis-info">
        <div class="aw-wizard-info-box">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <div>
                <h4><?php esc_html_e('Mengapa perlu analisis?', 'agenwebsite-shipping'); ?></h4>
                <p><?php esc_html_e('Analisis membantu kami memverifikasi toko Anda dan memberikan kuota pengiriman yang sesuai dengan kebutuhan bisnis Anda.', 'agenwebsite-shipping'); ?></p>
            </div>
        </div>
    </div>

    <!-- Analysis Progress -->
    <div class="aw-wizard-analysis-progress" id="analysis-progress" style="display: none;">
        <div class="aw-wizard-progress-container">
            <div class="aw-wizard-progress-bar">
                <div class="aw-wizard-progress-fill" id="progress-fill"></div>
            </div>
            <p class="aw-wizard-progress-text"><?php esc_html_e('Mohon tunggu...', 'agenwebsite-shipping'); ?></p>
        </div>
    </div>

    <!-- Actions -->
    <div class="aw-wizard-actions">
        <button type="button" class="aw-button aw-button-primary aw-button-hero aw-button-activate" id="btn-start-analysis">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="1" y="3" width="15" height="13"></rect>
                <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                <circle cx="5.5" cy="18.5" r="2.5"></circle>
                <circle cx="18.5" cy="18.5" r="2.5"></circle>
            </svg>
            <?php esc_html_e('Ya, Aktifkan Fitur Generate Resi', 'agenwebsite-shipping'); ?>
        </button>

        <!-- Skip Button -->
        <a href="<?php echo esc_url(admin_url('index.php?page=aw-setup&step=cross-sell')); ?>" class="aw-button aw-button-link" id="btn-skip-analysis">
            <?php esc_html_e('Lewati, lanjut tanpa fitur ini', 'agenwebsite-shipping'); ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="5" y1="12" x2="19" y2="12"></line>
                <polyline points="12 5 19 12 12 19"></polyline>
            </svg>
        </a>
    </div>

    <input type="hidden" name="save_step" value="1">
</div>

<?php include aw_shipping_plugin_path() . '/views/modals/terms-modal.php'; ?>

<style>
.aw-wizard-smart-analysis {
    max-width: 700px;
    margin: 0 auto;
}

.aw-wizard-analysis-header {
    text-align: center;
    margin-bottom: 30px;
}

.aw-wizard-feature-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f60;
    color: white;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 16px;
}

.aw-wizard-feature-badge svg {
    width: 14px;
    height: 14px;
}

.aw-wizard-analysis-header h2 {
    margin-bottom: 12px;
    font-size: 26px;
    color: #015C80;
    font-weight: 700;
}

.aw-wizard-description {
    font-size: 15px;
    color: #475569;
    line-height: 1.6;
    max-width: 550px;
    margin: 0 auto 8px;
}

.aw-wizard-description-secondary {
    font-size: 13px;
    color: #94a3b8;
    margin-top: 0;
}

/* Shipment Features Grid */
.aw-wizard-shipment-features {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.aw-wizard-feature-item {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
}

.aw-wizard-feature-item:hover {
    border-color: #f60;
    box-shadow: 0 4px 12px rgba(255, 102, 0, 0.15);
    transform: translateY(-2px);
}

.aw-wizard-feature-icon {
    width: 48px;
    height: 48px;
    background: #fff5eb;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    color: #f60;
}

.aw-wizard-feature-content h4 {
    margin: 0 0 6px 0;
    font-size: 14px;
    font-weight: 600;
    color: #015C80;
}

.aw-wizard-feature-content p {
    margin: 0;
    font-size: 12px;
    color: #64748b;
    line-height: 1.5;
}

.aw-wizard-store-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.aw-wizard-stat-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s ease;
}

.aw-wizard-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}

.aw-wizard-stat-icon {
    margin-bottom: 12px;
    color: #f60;
}

.aw-wizard-stat-number {
    display: block;
    font-size: 28px;
    font-weight: 700;
    color: #015C80;
    margin-bottom: 4px;
}

.aw-wizard-stat-label {
    font-size: 13px;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.aw-wizard-analysis-info {
    margin-bottom: 30px;
}

.aw-wizard-analysis-info .aw-wizard-info-box {
    background: #e6f4f8;
    border: 1px solid #b3d9e6;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    gap: 15px;
}

.aw-wizard-analysis-info .aw-wizard-info-box svg {
    color: #015C80;
    flex-shrink: 0;
    margin-top: 2px;
}

.aw-wizard-analysis-info h4 {
    margin: 0 0 10px 0;
    font-size: 15px;
    color: #015C80;
}

.aw-wizard-analysis-info ul {
    margin: 0;
    padding-left: 20px;
}

.aw-wizard-analysis-info li {
    margin-bottom: 5px;
    font-size: 14px;
    color: #015C80;
}

.aw-wizard-analysis-progress {
    margin: 30px 0;
}

.aw-wizard-progress-container {
    background: #f8fafc;
    border-radius: 12px;
    padding: 30px;
    text-align: center;
}

.aw-wizard-progress-bar {
    height: 8px;
    background: #e2e8f0;
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 15px;
}

.aw-wizard-progress-fill {
    height: 100%;
    background: #f60;
    border-radius: 4px;
    width: 0%;
    transition: width 0.3s ease;
}

.aw-wizard-progress-text {
    margin: 12px 0 0 0;
    color: #64748b;
    font-size: 14px;
    text-align: center;
}

.aw-wizard-actions {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 15px;
}

.aw-button-link {
    background: transparent;
    border: none;
    color: #64748b;
    font-size: 14px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    padding: 8px 16px;
    transition: all 0.2s ease;
}

.aw-button-link:hover {
    color: #f60;
}

.aw-button-link svg {
    transition: transform 0.2s ease;
}

.aw-button-link:hover svg {
    transform: translateX(3px);
}

/* Activate Button Special Style */
.aw-button-activate {
    background: #f60;
    border: none;
    padding: 16px 32px;
    font-size: 16px;
    font-weight: 600;
    gap: 10px;
    box-shadow: 0 4px 14px rgba(255, 102, 0, 0.3);
}

.aw-button-activate:hover {
    background: #e55c00;
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(255, 102, 0, 0.4);
}

.aw-button-activate svg {
    width: 20px;
    height: 20px;
}

@media (max-width: 768px) {
    .aw-wizard-shipment-features {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .aw-wizard-store-summary {
        grid-template-columns: 1fr;
    }

    .aw-wizard-analysis-header h2 {
        font-size: 22px;
    }

    .aw-button-activate {
        padding: 14px 24px;
        font-size: 14px;
    }
}
</style>

<script>
(function() {
    function initSmartAnalysis($) {
        var progressSteps = [
            { progress: 10, text: '<?php echo esc_js(__('Memulai...', 'agenwebsite-shipping')); ?>' },
            { progress: 30, text: '<?php echo esc_js(__('Mengumpulkan data...', 'agenwebsite-shipping')); ?>' },
            { progress: 50, text: '<?php echo esc_js(__('Memproses informasi...', 'agenwebsite-shipping')); ?>' },
            { progress: 70, text: '<?php echo esc_js(__('Hampir selesai...', 'agenwebsite-shipping')); ?>' },
            { progress: 90, text: '<?php echo esc_js(__('Menyelesaikan...', 'agenwebsite-shipping')); ?>' }
        ];

        function runAnalysis() {
            $('#analysis-progress').show();
            $('#btn-start-analysis, #btn-reanalyze').prop('disabled', true).addClass('loading');

            var currentStep = 0;

            function updateProgress() {
                if (currentStep < progressSteps.length) {
                    var step = progressSteps[currentStep];
                    $('#progress-fill').css('width', step.progress + '%');
                    $('.aw-wizard-progress-text').text(step.text);
                    currentStep++;
                    setTimeout(updateProgress, 600);
                }
            }

            updateProgress();

            // Call API
            $.ajax({
                url: aw_wizard.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_shipping_smart_analysis',
                    nonce: aw_wizard.nonce
                },
                success: function(response) {
                    $('#progress-fill').css('width', '100%');

                    setTimeout(function() {
                        if (response.success) {
                            // Redirect to result page
                            window.location.href = '<?php echo admin_url('index.php?page=aw-setup&step=analysis-result'); ?>';
                        } else {
                            alert(response.data.message || '<?php echo esc_js(__('Terjadi kesalahan', 'agenwebsite-shipping')); ?>');
                            $('#analysis-progress').hide();
                            $('#btn-start-analysis, #btn-reanalyze').prop('disabled', false).removeClass('loading');
                        }
                    }, 300);
                },
                error: function() {
                    alert('<?php echo esc_js(__('Gagal terhubung ke server', 'agenwebsite-shipping')); ?>');
                    $('#analysis-progress').hide();
                    $('#btn-start-analysis, #btn-reanalyze').prop('disabled', false).removeClass('loading');
                }
            });
        }

        // Show terms modal when clicking activate button
        $('#btn-start-analysis').on('click', function() {
            if (typeof window.awOpenTermsModal === 'function') {
                window.awOpenTermsModal();
            } else {
                runAnalysis();
            }
        });

        // Run analysis when user agrees to terms
        $('#aw-terms-agree').on('click', function() {
            if (typeof window.awCloseTermsModal === 'function') {
                window.awCloseTermsModal();
            }
            runAnalysis();
        });

        // Reanalyze button runs directly without modal
        $('#btn-reanalyze').on('click', function() {
            runAnalysis();
        });
    }

    // Wait for jQuery to be available (loaded in footer)
    function waitForJQuery() {
        if (typeof jQuery !== 'undefined') {
            jQuery(document).ready(function($) {
                initSmartAnalysis($);
            });
        } else {
            setTimeout(waitForJQuery, 50);
        }
    }
    waitForJQuery();
})();
</script>
