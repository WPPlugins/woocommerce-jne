<?php
/**
 * Terms Confirmation Modal
 *
 * Shows prohibited items and terms before activating Generate Resi feature.
 * Include this modal in pages where the activation button is shown.
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- Terms Confirmation Modal -->
<div id="aw-terms-modal" class="aw-terms-modal" style="display: none;">
    <div class="aw-terms-modal-overlay"></div>
    <div class="aw-terms-modal-container">
        <div class="aw-terms-modal-header">
            <div class="aw-terms-modal-icon">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                    <polyline points="10 9 9 9 8 9"></polyline>
                </svg>
            </div>
            <h2><?php esc_html_e('Sebelum Mengaktifkan Fitur Resi', 'agenwebsite-shipping'); ?></h2>
            <p class="aw-terms-modal-subtitle"><?php esc_html_e('Pastikan toko Anda siap untuk pengiriman profesional', 'agenwebsite-shipping'); ?></p>
            <button type="button" class="aw-terms-modal-close" id="aw-terms-close">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>

        <div class="aw-terms-modal-body">
            <!-- Store Readiness Notice -->
            <div class="aw-terms-readiness">
                <p><?php esc_html_e('Fitur Generate Resi memungkinkan Anda membuat nomor resi langsung dari dashboard. Pastikan toko Anda sudah siap beroperasi dan semua produk yang dijual dapat dikirim dengan aman.', 'agenwebsite-shipping'); ?></p>
            </div>

            <!-- Prohibited Items Section -->
            <div class="aw-terms-section">
                <h4>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
                    </svg>
                    <?php esc_html_e('Jenis Barang yang Tidak Dapat Dikirim', 'agenwebsite-shipping'); ?>
                </h4>
                <ul class="aw-terms-prohibited-list">
                    <li>
                        <span class="aw-terms-icon">&#128181;</span>
                        <div>
                            <strong><?php esc_html_e('Uang Tunai', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Dalam bentuk apapun termasuk mata uang asing', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="aw-terms-icon">&#128138;</span>
                        <div>
                            <strong><?php esc_html_e('Narkotika & Obat Terlarang', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Termasuk prekursor dan zat adiktif ilegal', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="aw-terms-icon">&#128286;</span>
                        <div>
                            <strong><?php esc_html_e('Barang Asusila', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Melanggar norma kesusilaan dan ketertiban umum', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="aw-terms-icon">&#128163;</span>
                        <div>
                            <strong><?php esc_html_e('Bahan Peledak', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Termasuk kembang api ilegal dan bahan mudah meledak', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="aw-terms-icon">&#129514;</span>
                        <div>
                            <strong><?php esc_html_e('Bahan Kimia Berbahaya', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Cairan korosif, mudah terbakar, dan reaktif', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                    <li>
                        <span class="aw-terms-icon">&#9888;</span>
                        <div>
                            <strong><?php esc_html_e('Dangerous Goods Lainnya', 'agenwebsite-shipping'); ?></strong>
                            <span><?php esc_html_e('Sesuai regulasi kurir dan peraturan yang berlaku', 'agenwebsite-shipping'); ?></span>
                        </div>
                    </li>
                </ul>
            </div>

            <!-- Agreement Notice -->
            <div class="aw-terms-agreement">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                <div>
                    <p><?php esc_html_e('Dengan mengaktifkan fitur ini, Anda menyatakan bahwa produk yang Anda jual bukan termasuk barang yang dilarang. AgenWebsite dan mitra kurir berhak menolak pengiriman untuk barang terlarang.', 'agenwebsite-shipping'); ?></p>
                </div>
            </div>
        </div>

        <div class="aw-terms-modal-footer">
            <button type="button" class="aw-button aw-button-secondary" id="aw-terms-cancel">
                <?php esc_html_e('Batalkan', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-button aw-button-primary aw-button-hero" id="aw-terms-agree">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
                <?php esc_html_e('Setuju & Lanjutkan', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>

<style>
/* Terms Modal Styles */
.aw-terms-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 100000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.aw-terms-modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(4px);
}

.aw-terms-modal-container {
    position: relative;
    background: #fff;
    border-radius: 16px;
    max-width: 600px;
    width: 100%;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    animation: termsModalSlideIn 0.3s ease;
}

@keyframes termsModalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-20px) scale(0.95);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.aw-terms-modal-header {
    position: relative;
    text-align: center;
    padding: 30px 30px 20px;
    border-bottom: 1px solid #e2e8f0;
    background: #fff5eb;
    border-radius: 16px 16px 0 0;
    flex-shrink: 0;
}

.aw-terms-modal-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 70px;
    height: 70px;
    background: #fff;
    border-radius: 50%;
    margin-bottom: 15px;
    color: #f60;
    box-shadow: 0 4px 12px rgba(255, 102, 0, 0.2);
}

.aw-terms-modal-header h2 {
    margin: 0 0 8px 0;
    font-size: 22px;
    color: #015C80;
}

.aw-terms-modal-subtitle {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.aw-terms-modal-close {
    position: absolute;
    top: 15px;
    right: 15px;
    background: #fff;
    border: none;
    border-radius: 50%;
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: #64748b;
    transition: all 0.2s;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.aw-terms-modal-close:hover {
    background: #f1f5f9;
    color: #1e293b;
}

.aw-terms-modal-body {
    padding: 25px 30px;
    overflow-y: auto;
    flex: 1;
}

.aw-terms-readiness {
    background: #e6f3f7;
    border: 1px solid #b3d9e6;
    border-radius: 10px;
    padding: 16px 20px;
    margin-bottom: 20px;
}

.aw-terms-readiness p {
    margin: 0;
    color: #015C80;
    font-size: 14px;
    line-height: 1.6;
}

.aw-terms-section {
    margin-bottom: 20px;
}

.aw-terms-section h4 {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 15px 0;
    font-size: 15px;
    color: #015C80;
    padding-bottom: 10px;
    border-bottom: 1px solid #e2e8f0;
}

.aw-terms-section h4 svg {
    color: #ef4444;
}

.aw-terms-prohibited-list {
    list-style: none;
    margin: 0;
    padding: 0;
}

.aw-terms-prohibited-list li {
    display: flex;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid #f1f5f9;
    align-items: flex-start;
}

.aw-terms-prohibited-list li:last-child {
    border-bottom: none;
}

.aw-terms-icon {
    font-size: 20px;
    width: 28px;
    text-align: center;
    flex-shrink: 0;
}

.aw-terms-prohibited-list li div {
    flex: 1;
}

.aw-terms-prohibited-list li strong {
    display: block;
    color: #015C80;
    font-size: 13px;
    margin-bottom: 2px;
}

.aw-terms-prohibited-list li span {
    font-size: 12px;
    color: #64748b;
    line-height: 1.4;
}

.aw-terms-agreement {
    display: flex;
    gap: 15px;
    background: #fff5eb;
    border: 1px solid #ffd9b3;
    border-radius: 10px;
    padding: 16px 20px;
}

.aw-terms-agreement svg {
    flex-shrink: 0;
    color: #f60;
    margin-top: 2px;
}

.aw-terms-agreement p {
    margin: 0;
    font-size: 13px;
    color: #994d00;
    line-height: 1.5;
}

.aw-terms-modal-footer {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    padding: 20px 30px;
    background: #f8fafc;
    border-top: 1px solid #e2e8f0;
    border-radius: 0 0 16px 16px;
    flex-shrink: 0;
}

.aw-terms-modal-footer .aw-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.aw-terms-modal-footer .aw-button-secondary {
    background: #fff;
    border: 1px solid #e2e8f0;
    color: #64748b;
    padding: 10px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.2s;
}

.aw-terms-modal-footer .aw-button-secondary:hover {
    background: #f1f5f9;
    color: #1e293b;
}

@media (max-width: 600px) {
    .aw-terms-modal-container {
        margin: 10px;
        max-height: calc(100vh - 20px);
    }

    .aw-terms-modal-header,
    .aw-terms-modal-body,
    .aw-terms-modal-footer {
        padding-left: 20px;
        padding-right: 20px;
    }

    .aw-terms-modal-footer {
        flex-direction: column;
    }

    .aw-terms-modal-footer .aw-button {
        width: 100%;
        justify-content: center;
    }
}
</style>

<script>
/**
 * Terms Modal Handler
 * Provides functions to control the terms modal
 */
(function() {
    function initTermsModal($) {
        var $termsModal = $('#aw-terms-modal');

        // Skip if modal doesn't exist
        if (!$termsModal.length) return;

        // Open modal function - exposed globally
        window.awOpenTermsModal = function() {
            $termsModal.fadeIn(200);
            $('body').css('overflow', 'hidden');
        };

        // Close modal function - exposed globally
        window.awCloseTermsModal = function() {
            $termsModal.fadeOut(200);
            $('body').css('overflow', '');
        };

        // Close modal handlers
        $('#aw-terms-close, #aw-terms-cancel').on('click', function(e) {
            e.preventDefault();
            window.awCloseTermsModal();
        });

        // Close on overlay click
        $('.aw-terms-modal-overlay').on('click', function() {
            window.awCloseTermsModal();
        });

        // Close on ESC key
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape' && $termsModal.is(':visible')) {
                window.awCloseTermsModal();
            }
        });

        // Prevent modal container click from closing
        $('.aw-terms-modal-container').on('click', function(e) {
            e.stopPropagation();
        });
    }

    // Wait for jQuery to be available
    function waitForJQuery() {
        if (typeof jQuery !== 'undefined') {
            jQuery(document).ready(function($) {
                initTermsModal($);
            });
        } else {
            setTimeout(waitForJQuery, 50);
        }
    }

    waitForJQuery();
})();
</script>
