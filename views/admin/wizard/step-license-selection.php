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
    <h2><?php esc_html_e('Pilih Paket AgenWebsite Shipping Anda', 'agenwebsite-shipping'); ?></h2>
    <p class="aw-wizard-description">
        <?php esc_html_e('Pilih paket yang sesuai dengan kebutuhan toko online Anda. Semua paket mendapatkan fitur lengkap!', 'agenwebsite-shipping'); ?>
    </p>
    
    <div class="aw-wizard-license-options">
        <div class="aw-wizard-license-card">
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('License Exclusive', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount">
                        <del><?php esc_html_e('Rp 468.000', 'agenwebsite-shipping'); ?></del><br/>
                        <?php esc_html_e('Rp 279.000', 'agenwebsite-shipping'); ?>
                    </span><br/>
                    <span class="period"><?php esc_html_e('DISCOUNT 40%!', 'agenwebsite-shipping'); ?></span>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Semua fitur trial', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Unlimited transaksi', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Update seumur hidup', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Support premium 24/7', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Garansi uang kembali 30 hari', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="button button-secondary aw-select-license" data-license-type="paid">
                    <?php esc_html_e('Pilih Paket Premium', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <div class="aw-wizard-license-card featured">
            <div class="aw-wizard-license-badge"><?php esc_html_e('RECOMMENDED', 'agenwebsite-shipping'); ?></div>
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Trial 14 Hari', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 0', 'agenwebsite-shipping'); ?></span><br/>
                    <span class="period"><?php esc_html_e('14 hari', 'agenwebsite-shipping'); ?></span>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Semua kurir tersedia', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Kurir instant (GoSend, Grab)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Pengiriman internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Tracking otomatis', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Support prioritas', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="button button-primary aw-select-license" data-license-type="trial">
                    <?php esc_html_e('Coba Gratis 14 Hari', 'agenwebsite-shipping'); ?>
                </button>
                <p class="aw-wizard-license-note">
                    <?php esc_html_e('Tanpa kartu kredit', 'agenwebsite-shipping'); ?>
                </p>
            </div>
        </div>

        <div class="aw-wizard-license-card">
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Gratis Selamanya', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 0', 'agenwebsite-shipping'); ?></span><br/>
                    <span class="period"><?php esc_html_e('selamanya', 'agenwebsite-shipping'); ?></span>
                </p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('1 Kurir pilihan', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Update tarif otomatis', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Support dasar', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <?php esc_html_e('Tanpa kurir instant', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                        <?php esc_html_e('Tanpa pengiriman internasional', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="button button-secondary aw-select-license" data-license-type="free">
                    <?php esc_html_e('Pilih Gratis', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

    </div>
    
    <div class="aw-wizard-existing-license">
        <p>
            <?php esc_html_e('Sudah punya lisensi?', 'agenwebsite-shipping'); ?>
            <a href="#" class="aw-select-license" data-license-type="existing">
                <?php esc_html_e('Masukkan kode lisensi', 'agenwebsite-shipping'); ?>
            </a>
        </p>
    </div>
    
    <input type="hidden" name="license_type" id="license_type" value="">
    <input type="hidden" name="save_step" value="1">
</div>