<?php
/**
 * License selection step template
 *
 * @package AgenWebsite_Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="aw-wizard-step aw-wizard-license-selection">
    <h2><?php esc_html_e('🚀 Pilih Paket Terbaik untuk Bisnis Anda', 'agenwebsite-shipping'); ?></h2>
    <p class="aw-wizard-description">
        <?php esc_html_e('Tingkatkan penjualan dengan sistem pengiriman terlengkap di Indonesia. Coba dulu, bayar belakangan!', 'agenwebsite-shipping'); ?>
    </p>
    
    <div class="aw-wizard-license-options">
        <div class="aw-wizard-license-card">
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('License Exclusive', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount">
                        <?php esc_html_e('Rp 279.000', 'agenwebsite-shipping'); ?>
                    </span><br/>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🚚 Multi-Kurir Unlimited (Semua Kurir)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('⚡ Kurir Instant & Same-Day', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🌏 Pengiriman Internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('📦 Tracking Paket Real-time', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🎁 Subsidi Ongkir & Tarif Custom', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('✨ Support Premium 1 Tahun', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-secondary aw-select-license" data-license-type="paid">
                    <?php esc_html_e('Saya Mau Paket Ini', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <div class="aw-wizard-license-card featured">
            <div class="aw-wizard-license-badge"><?php esc_html_e('RECOMMENDED', 'agenwebsite-shipping'); ?></div>
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Trial 14 Hari', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 0', 'agenwebsite-shipping'); ?></span><br/>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🚚 Semua Kurir Tersedia', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('⚡ Kurir Instant (GoSend, Grab)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🌏 Pengiriman Internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('📦 Tracking Otomatis Real-time', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('💎 Display Mode Premium', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('🎁 Subsidi Ongkir Fleksibel', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-primary aw-select-license" data-license-type="trial">
                    <?php esc_html_e('Mulai Trial Sekarang', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <div class="aw-wizard-license-card">
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Gratis Selamanya', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 0', 'agenwebsite-shipping'); ?></span><br/>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('⚠️ Hanya 1 Kurir (Terbatas)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('✓ Update Tarif Dasar', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('✓ Perhitungan Berat Dasar', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('✓ Calculate Shipping di Cart', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <?php esc_html_e('🔒 Tanpa Kurir Instant', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <?php esc_html_e('🔒 Tanpa Tracking Paket', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <?php esc_html_e('🔒 Tanpa Subsidi Ongkir', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-secondary aw-select-license" data-license-type="free">
                    <?php esc_html_e('Gunakan Versi Gratis', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

    </div>
    
    <!-- Existing License Form Section -->
    <div class="aw-wizard-existing-license-section">
        <div class="aw-wizard-existing-license-header">
            <h3><?php esc_html_e('Sudah punya lisensi?', 'agenwebsite-shipping'); ?></h3>
            <p><?php esc_html_e('Jika Anda sudah memiliki kode lisensi AgenWebsite Shipping, masukkan di bawah ini untuk langsung mengaktifkan plugin.', 'agenwebsite-shipping'); ?></p>
        </div>
        
        <div class="aw-wizard-existing-license-form" id="existing-license-form">
            <div class="aw-wizard-form-highlight">
                <div class="aw-wizard-form-group">
                    <label for="existing_license_key">
                        <?php esc_html_e('Kode Lisensi', 'agenwebsite-shipping'); ?>
                        <span class="required">*</span>
                    </label>
                    <div class="aw-wizard-license-input-group">
                        <input type="text" 
                               id="existing_license_key" 
                               name="existing_license_key" 
                               class="regular-text" 
                               placeholder="<?php esc_attr_e('Masukkan kode lisensi Anda', 'agenwebsite-shipping'); ?>"
                               autocomplete="off">
                        <button type="button" id="activate-existing-license" class="aw-button aw-button-primary aw-btn aw-btn-primary">
                            <?php esc_html_e('Aktivasi Lisensi', 'agenwebsite-shipping'); ?>
                        </button>
                    </div>
                    <p class="description">
                        <?php 
                        printf(
                            esc_html__('Kode lisensi dapat ditemukan di %shalaman akun AgenWebsite%s.', 'agenwebsite-shipping'),
                            '<a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-account" target="_blank">',
                            '</a>'
                        ); 
                        ?>
                    </p>
                </div>
                
                <div class="aw-wizard-license-validation" style="display: none;">
                    <div class="aw-wizard-loading" style="display: none;">
                        <span class="spinner is-active"></span>
                        <span><?php esc_html_e('Memverifikasi lisensi...', 'agenwebsite-shipping'); ?></span>
                    </div>
                    <div class="aw-wizard-success" style="display: none;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span><?php esc_html_e('Lisensi berhasil diaktivasi!', 'agenwebsite-shipping'); ?></span>
                    </div>
                    <div class="aw-wizard-error" style="display: none;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                        <span class="error-message"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- License Popup Modal -->
    <div id="license-popup-modal" class="aw-wizard-modal" style="display: none;">
        <div class="aw-wizard-modal-overlay"></div>
        <div class="aw-wizard-modal-content">
            <button type="button" class="aw-wizard-modal-close" aria-label="Close">
                <span class="dashicons dashicons-no"></span>
            </button>
            <div class="aw-wizard-modal-header">
                <h3 id="modal-title"><?php esc_html_e('Cara Mendapatkan Lisensi', 'agenwebsite-shipping'); ?></h3>
            </div>
            <div class="aw-wizard-modal-body">
                <div class="aw-wizard-steps-guide">
                    <div class="aw-wizard-step-item">
                        <div class="step-number">1</div>
                        <div class="step-content">
                            <h4><?php esc_html_e('Buat Akun', 'agenwebsite-shipping'); ?></h4>
                            <p><?php esc_html_e('Klik tombol di bawah untuk membuka website AgenWebsite dan buat akun baru.', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>
                    <div class="aw-wizard-step-item">
                        <div class="step-number">2</div>
                        <div class="step-content">
                            <h4><?php esc_html_e('Pilih Paket', 'agenwebsite-shipping'); ?></h4>
                            <p><?php esc_html_e('Pilih paket yang sesuai dengan kebutuhan Anda dan selesaikan proses checkout.', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>
                    <div class="aw-wizard-step-item">
                        <div class="step-number">3</div>
                        <div class="step-content">
                            <h4><?php esc_html_e('Salin Kode Lisensi', 'agenwebsite-shipping'); ?></h4>
                            <p><?php 
                                printf(
                                    esc_html__('Setelah checkout, buka %shalaman akun%s untuk melihat kode lisensi Anda.', 'agenwebsite-shipping'),
                                    '<a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-modal" target="_blank">',
                                    '</a>'
                                ); 
                            ?></p>
                        </div>
                    </div>
                    <div class="aw-wizard-step-item">
                        <div class="step-number">4</div>
                        <div class="step-content">
                            <h4><?php esc_html_e('Aktivasi', 'agenwebsite-shipping'); ?></h4>
                            <p><?php esc_html_e('Kembali ke halaman ini, masukkan kode lisensi di form bawah.', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="aw-wizard-modal-actions">
                    <button type="button" class="aw-button aw-button-primary aw-button-hero" id="proceed-to-website">
                        <?php esc_html_e('Dapatkan Lisensi Sekarang', 'agenwebsite-shipping'); ?>
                        <span class="dashicons dashicons-external"></span>
                    </button>
                    <p class="description" style="text-align: center; margin-top: 10px;">
                        <?php esc_html_e('Anda akan diarahkan ke website AgenWebsite', 'agenwebsite-shipping'); ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <input type="hidden" name="license_type" id="license_type" value="">
    <input type="hidden" name="save_step" value="1">
    <input type="hidden" id="license_url" value="">
</div>