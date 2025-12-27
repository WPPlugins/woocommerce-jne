<?php
/**
 * Fulfillment Rejected Partial
 * Shows contact support message for stores with rejected (red) status
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get license info for support reference
$license_code = aw_shipping_license();
$license_data = get_option('aw_shipping_license', array());
$license_email = isset($license_data['email']) ? $license_data['email'] : '';
?>

<div class="aw-fulfillment-rejected-container">
    <div class="aw-rejected-icon">
        <span class="dashicons dashicons-warning"></span>
    </div>

    <h2>Toko Anda Memerlukan Review Manual</h2>

    <p class="aw-rejected-description">
        Berdasarkan analisis, toko Anda memerlukan verifikasi manual dari tim AgenWebsite.
        Ini adalah proses keamanan untuk memastikan kualitas layanan pengiriman.
    </p>

    <div class="aw-rejected-info-box">
        <div class="aw-rejected-info-item">
            <span class="dashicons dashicons-clock"></span>
            <div>
                <strong>Waktu Review</strong>
                <p>Tim kami akan menghubungi Anda melalui email dalam 1-3 hari kerja.</p>
            </div>
        </div>

        <div class="aw-rejected-info-item">
            <span class="dashicons dashicons-email-alt"></span>
            <div>
                <strong>Email Terdaftar</strong>
                <p><?php echo esc_html($license_email ?: 'Tidak tersedia'); ?></p>
            </div>
        </div>
    </div>

    <div class="aw-rejected-contact">
        <h4>Butuh bantuan segera?</h4>
        <p>Hubungi tim support kami:</p>

        <div class="aw-rejected-contact-buttons">
            <a href="mailto:support@agenwebsite.com?subject=Review Toko - <?php echo esc_attr($license_code); ?>" class="button button-secondary">
                <span class="dashicons dashicons-email"></span>
                support@agenwebsite.com
            </a>
            <a href="https://wa.me/6281234567890?text=Halo, saya memerlukan bantuan untuk review toko dengan lisensi: <?php echo esc_attr($license_code); ?>" target="_blank" class="button button-secondary">
                <span class="dashicons dashicons-whatsapp"></span>
                WhatsApp Support
            </a>
        </div>
    </div>

    <div class="aw-rejected-reference">
        <p><small>Referensi Lisensi: <code><?php echo esc_html($license_code); ?></code></small></p>
    </div>
</div>

<style>
.aw-fulfillment-rejected-container {
    max-width: 600px;
    margin: 60px auto;
    padding: 40px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    text-align: center;
}

.aw-rejected-icon {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 24px;
}

.aw-rejected-icon .dashicons {
    font-size: 40px;
    width: 40px;
    height: 40px;
    color: #d97706;
}

.aw-fulfillment-rejected-container h2 {
    margin: 0 0 16px;
    font-size: 24px;
    color: #1e3a5f;
    font-weight: 700;
}

.aw-rejected-description {
    font-size: 15px;
    color: #64748b;
    line-height: 1.6;
    margin: 0 0 30px;
    max-width: 450px;
    margin-left: auto;
    margin-right: auto;
}

.aw-rejected-info-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 30px;
    text-align: left;
}

.aw-rejected-info-item {
    display: flex;
    gap: 16px;
    padding: 12px 0;
}

.aw-rejected-info-item:first-child {
    border-bottom: 1px solid #e2e8f0;
}

.aw-rejected-info-item > .dashicons {
    color: #2271b1;
    font-size: 24px;
    width: 24px;
    height: 24px;
    flex-shrink: 0;
    margin-top: 2px;
}

.aw-rejected-info-item strong {
    display: block;
    font-size: 14px;
    color: #1e3a5f;
    margin-bottom: 4px;
}

.aw-rejected-info-item p {
    margin: 0;
    font-size: 14px;
    color: #64748b;
}

.aw-rejected-contact {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
}

.aw-rejected-contact h4 {
    margin: 0 0 8px;
    font-size: 16px;
    color: #0369a1;
}

.aw-rejected-contact > p {
    margin: 0 0 16px;
    font-size: 14px;
    color: #0c4a6e;
}

.aw-rejected-contact-buttons {
    display: flex;
    gap: 12px;
    justify-content: center;
    flex-wrap: wrap;
}

.aw-rejected-contact-buttons .button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    height: auto;
    line-height: 1.4;
}

.aw-rejected-contact-buttons .button .dashicons {
    font-size: 18px;
    width: 18px;
    height: 18px;
}

.aw-rejected-reference {
    margin-top: 24px;
}

.aw-rejected-reference p {
    margin: 0;
    color: #94a3b8;
}

.aw-rejected-reference code {
    background: #f1f5f9;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    color: #475569;
}

@media (max-width: 480px) {
    .aw-fulfillment-rejected-container {
        margin: 20px;
        padding: 24px;
    }

    .aw-rejected-contact-buttons {
        flex-direction: column;
    }

    .aw-rejected-contact-buttons .button {
        width: 100%;
        justify-content: center;
    }
}
</style>
