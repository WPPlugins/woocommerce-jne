<?php
/**
 * Eligibility Modal
 *
 * Shows when user is not eligible to use fulfillment feature
 * and provides option to go to fulfillment settings
 *
 * @package AgenWebsite Shipping
 * @since 2.2.5
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-eligibility-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-eligibility">
            <h3><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Fitur Fulfillment Belum Tersedia', 'agenwebsite-shipping'); ?></h3>
            <button type="button" class="aw-modal-close" id="aw-eligibility-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-eligibility-icon">
                <span class="dashicons dashicons-shield"></span>
            </div>

            <p class="aw-eligibility-message" id="aw-eligibility-message">
                <?php esc_html_e('Anda belum dapat menggunakan fitur fulfillment. Silakan lengkapi pengaturan terlebih dahulu.', 'agenwebsite-shipping'); ?>
            </p>

            <div class="aw-eligibility-info">
                <div class="aw-eligibility-info-item">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span><?php esc_html_e('Pastikan informasi pengirim sudah diisi lengkap', 'agenwebsite-shipping'); ?></span>
                </div>
                <div class="aw-eligibility-info-item">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span><?php esc_html_e('Pastikan toko Anda sudah dianalisa dan disetujui', 'agenwebsite-shipping'); ?></span>
                </div>
                <div class="aw-eligibility-info-item">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span><?php esc_html_e('Pastikan saldo wallet mencukupi', 'agenwebsite-shipping'); ?></span>
                </div>
            </div>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">
                <?php esc_html_e('Tutup', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-eligibility-go-settings">
                <span class="dashicons dashicons-admin-settings"></span>
                <?php esc_html_e('Buka Pengaturan Fulfillment', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>

<style>
/* Eligibility Modal Styles - follows standard modal header */
.aw-modal-header-eligibility {
    border-bottom-color: #f59e0b;
}

.aw-modal-header-eligibility h3 {
    color: #92400e;
}

.aw-modal-header-eligibility h3 .dashicons {
    color: #f59e0b;
}

#aw-eligibility-message {
    background: #fffbeb;
    padding: 10px;
    font-weight: bold;
}

.aw-eligibility-icon {
    text-align: center;
    margin-bottom: 20px;
}

.aw-eligibility-icon .dashicons {
    font-size: 56px;
    width: 56px;
    height: 56px;
    color: #f59e0b;
    background: #fffbeb;
    padding: 20px;
    border-radius: 50%;
}

.aw-eligibility-message {
    text-align: center;
    color: #374151;
    margin-bottom: 24px;
    font-size: 15px;
    line-height: 1.6;
}

.aw-eligibility-info {
    background: #f9fafb;
    border-radius: 8px;
    padding: 16px;
}

.aw-eligibility-info-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #e5e7eb;
    font-size: 13px;
    color: #4b5563;
}

.aw-eligibility-info-item:last-child {
    border-bottom: none;
}

.aw-eligibility-info-item .dashicons {
    color: #10b981;
    font-size: 18px;
    width: 18px;
    height: 18px;
}

/* Responsive */
@media (max-width: 600px) {
    .aw-eligibility-icon .dashicons {
        font-size: 40px;
        width: 40px;
        height: 40px;
        padding: 15px;
    }
}
</style>
