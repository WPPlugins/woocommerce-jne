<?php
/**
 * Welcome step template
 *
 * @package AgenWebsite_Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="aw-wizard-step aw-wizard-welcome">
    <div class="aw-wizard-hero">
        <h1><?php esc_html_e('Welcome to AgenWebsite Shipping', 'agenwebsite-shipping'); ?></h1>
        <p class="aw-wizard-tagline">
            <?php esc_html_e('Kalkulasi Ongkos Kirim Otomatis untuk Toko Online Anda', 'agenwebsite-shipping'); ?>
        </p>
    </div>
    
    <div class="aw-wizard-benefits">
        <div class="aw-wizard-benefit">
            <div class="aw-wizard-benefit-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 2L2 7v10c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V7l-10-5z"></path>
                    <path d="M9 12l2 2 4-4"></path>
                </svg>
            </div>
            <h3><?php esc_html_e('Akurat & Real-time', 'agenwebsite-shipping'); ?></h3>
            <p><?php esc_html_e('Kalkulasi ongkos kirim yang akurat dengan data tarif terbaru dari berbagai kurir populer Indonesia.', 'agenwebsite-shipping'); ?></p>
        </div>
        
        <div class="aw-wizard-benefit">
            <div class="aw-wizard-benefit-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="1" y="3" width="15" height="13"></rect>
                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                </svg>
            </div>
            <h3><?php esc_html_e('Multi Kurir', 'agenwebsite-shipping'); ?></h3>
            <p><?php esc_html_e('Mendukung JNE, POS, TIKI, SiCepat, J&T Express, dan kurir instant untuk pengiriman cepat.', 'agenwebsite-shipping'); ?></p>
        </div>
        
        <div class="aw-wizard-benefit">
            <div class="aw-wizard-benefit-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                    <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                    <line x1="12" y1="22.08" x2="12" y2="12"></line>
                </svg>
            </div>
            <h3><?php esc_html_e('Mudah Digunakan', 'agenwebsite-shipping'); ?></h3>
            <p><?php esc_html_e('Integrasi sempurna dengan WooCommerce. Setup sekali, gunakan selamanya tanpa ribet.', 'agenwebsite-shipping'); ?></p>
        </div>
    </div>
    
    <div class="aw-wizard-actions">
        <a href="<?php echo esc_url($wizard->get_next_step_link()); ?>" class="aw-button aw-button-primary aw-button-hero">
            <?php esc_html_e('Mari Mulai', 'agenwebsite-shipping'); ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="5" y1="12" x2="19" y2="12"></line>
                <polyline points="12 5 19 12 12 19"></polyline>
            </svg>
        </a>
        <p class="aw-wizard-skip">
            <?php esc_html_e('Setup akan memakan waktu kurang dari 2 menit.', 'agenwebsite-shipping'); ?>
        </p>
    </div>
</div>