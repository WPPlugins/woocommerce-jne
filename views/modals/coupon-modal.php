<?php
/**
 * Coupon Modal - Apply coupon codes to shipping costs
 *
 * @package AgenWebsite Shipping
 * @since 2.4.0
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-coupon-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-coupon">
            <h3>
                <span class="dashicons dashicons-tag"></span>
                <?php esc_html_e('Pakai Kupon', 'agenwebsite-shipping'); ?>
            </h3>
            <button type="button" class="aw-modal-close" data-dismiss="aw-coupon-modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <!-- Manual Input -->
            <div class="aw-coupon-input-section" id="aw-coupon-input-section">
                <label for="aw-coupon-code-input"><?php esc_html_e('Masukkan kode kupon', 'agenwebsite-shipping'); ?></label>
                <div class="aw-coupon-input-row">
                    <input type="text" id="aw-coupon-code-input" class="aw-coupon-input" placeholder="<?php esc_attr_e('Contoh: WB-XXXX-XXXX', 'agenwebsite-shipping'); ?>" autocomplete="off" spellcheck="false">
                    <button type="button" class="aw-btn aw-btn-primary" id="aw-coupon-apply-btn">
                        <?php esc_html_e('Pakai', 'agenwebsite-shipping'); ?>
                    </button>
                </div>
                <div class="aw-coupon-feedback" id="aw-coupon-feedback" style="display: none;">
                    <span class="aw-coupon-feedback-icon"></span>
                    <span class="aw-coupon-feedback-text"></span>
                </div>
            </div>
            <!-- Applied State -->
            <div class="aw-coupon-applied-state" id="aw-coupon-applied-state" style="display: none;">
                <div class="aw-coupon-applied-card">
                    <span class="dashicons dashicons-yes-alt" style="color: #16a34a;"></span>
                    <div class="aw-coupon-applied-info">
                        <strong id="aw-coupon-applied-code"></strong>
                        <span id="aw-coupon-applied-discount"></span>
                    </div>
                    <button type="button" class="aw-btn aw-btn-secondary" id="aw-coupon-remove-btn">
                        <?php esc_html_e('Hapus', 'agenwebsite-shipping'); ?>
                    </button>
                </div>
            </div>
            <!-- Divider -->
            <div class="aw-coupon-divider" id="aw-coupon-divider">
                <span><?php esc_html_e('Kupon Tersedia', 'agenwebsite-shipping'); ?></span>
            </div>
            <!-- Loading -->
            <div class="aw-coupon-loading" id="aw-coupon-loading" style="display: none;">
                <span class="aw-spinner-small"></span>
                <span><?php esc_html_e('Memuat kupon...', 'agenwebsite-shipping'); ?></span>
            </div>
            <!-- Coupon List -->
            <div class="aw-coupon-list" id="aw-coupon-list" style="display: none;"></div>
            <!-- Empty State -->
            <div class="aw-coupon-empty" id="aw-coupon-empty" style="display: none;">
                <span class="dashicons dashicons-tag" style="font-size: 32px; width: 32px; height: 32px; color: #94a3b8;"></span>
                <p><?php esc_html_e('Tidak ada kupon tersedia', 'agenwebsite-shipping'); ?></p>
            </div>
            <!-- Misi & Hadiah nudge -->
            <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment')); ?>" target="_blank" class="aw-coupon-mission-notice">
                <span class="dashicons dashicons-awards"></span>
                <span class="aw-coupon-mission-text">
                    <strong><?php esc_html_e('Mau kupon gratis?', 'agenwebsite-shipping'); ?></strong>
                    <?php esc_html_e('Selesaikan Misi & Hadiah untuk dapat kupon diskon ongkir.', 'agenwebsite-shipping'); ?>
                </span>
                <span class="aw-coupon-mission-cta">
                    <?php esc_html_e('Lihat Misi', 'agenwebsite-shipping'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </span>
            </a>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-btn-secondary" data-dismiss="aw-coupon-modal">
                <?php esc_html_e('Tutup', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>
