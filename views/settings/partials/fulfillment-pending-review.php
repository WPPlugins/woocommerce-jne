<?php
/**
 * Fulfillment Pending Review Partial
 * Shows manual review message for stores with yellow/pending_review status
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="aw-fulfillment-pending-container">
    <div class="aw-pending-card">
        <!-- Status Icon -->
        <div class="aw-pending-icon-wrapper">
            <div class="aw-pending-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
            </div>
            <div class="aw-pending-pulse"></div>
        </div>

        <!-- Status Badge -->
        <div class="aw-pending-badge">
            <span class="aw-badge-dot"></span>
            Dalam Proses Review
        </div>

        <!-- Title -->
        <h2>Toko Anda Sedang Direview</h2>

        <!-- Description -->
        <p class="aw-pending-description">
            Tim AgenWebsite sedang melakukan review manual untuk memverifikasi toko Anda.
            Proses ini diperlukan untuk memastikan keamanan dan kualitas layanan pengiriman.
        </p>

        <!-- Info Cards -->
        <div class="aw-pending-info-grid">
            <div class="aw-pending-info-item">
                <div class="aw-info-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                </div>
                <div class="aw-info-content">
                    <strong>Estimasi Waktu</strong>
                    <p>1-3 hari kerja</p>
                </div>
            </div>

            <div class="aw-pending-info-item">
                <div class="aw-info-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                </div>
                <div class="aw-info-content">
                    <strong>Notifikasi</strong>
                    <p>Email akan dikirim setelah review selesai</p>
                </div>
            </div>

            <div class="aw-pending-info-item">
                <div class="aw-info-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                </div>
                <div class="aw-info-content">
                    <strong>Keamanan</strong>
                    <p>Verifikasi untuk perlindungan transaksi</p>
                </div>
            </div>
        </div>

        <!-- What's Next Section -->
        <div class="aw-pending-next-section">
            <h4>Apa yang terjadi selanjutnya?</h4>
            <ul class="aw-pending-steps">
                <li>
                    <span class="aw-step-number">1</span>
                    <span class="aw-step-text">Tim kami akan mereview data toko Anda</span>
                </li>
                <li>
                    <span class="aw-step-number">2</span>
                    <span class="aw-step-text">Anda akan menerima email konfirmasi</span>
                </li>
                <li>
                    <span class="aw-step-number">3</span>
                    <span class="aw-step-text">Setelah disetujui, fitur fulfillment akan aktif</span>
                </li>
            </ul>
        </div>

        <!-- Contact Support -->
        <div class="aw-pending-support">
            <p>Butuh bantuan atau ada pertanyaan?</p>
            <a href="https://support.agenwebsite.com" target="_blank" class="aw-button aw-button-primary aw-support-btn">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
                </svg>
                Hubungi Support
            </a>
        </div>

    </div>
</div>

<style>
.aw-pending-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 24px rgba(0, 0, 0, 0.08);
    padding: 48px 40px;
    text-align: center;
    border: 1px solid #f0f0f0;
}

/* Icon with pulse animation */
.aw-pending-icon-wrapper {
    position: relative;
    display: inline-block;
    margin-bottom: 24px;
}

.aw-pending-icon {
    width: 96px;
    height: 96px;
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #d97706;
    position: relative;
    z-index: 1;
}

.aw-pending-pulse {
    position: absolute;
    top: 0;
    left: 0;
    width: 96px;
    height: 96px;
    background: #fde68a;
    border-radius: 50%;
    animation: pulse 2s ease-out infinite;
    z-index: 0;
}

@keyframes pulse {
    0% {
        transform: scale(1);
        opacity: 0.5;
    }
    100% {
        transform: scale(1.5);
        opacity: 0;
    }
}

/* Badge */
.aw-pending-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    color: #92400e;
    padding: 8px 20px;
    border-radius: 50px;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 20px;
}

.aw-badge-dot {
    width: 8px;
    height: 8px;
    background: #f59e0b;
    border-radius: 50%;
    animation: blink 1.5s ease-in-out infinite;
}

@keyframes blink {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.4; }
}

/* Title & Description */
.aw-pending-card h2 {
    margin: 0 0 16px;
    font-size: 28px;
    font-weight: 700;
    color: #1e293b;
}

.aw-pending-description {
    font-size: 16px;
    color: #64748b;
    line-height: 1.7;
    margin: 0 0 32px;
    max-width: 480px;
    margin-left: auto;
    margin-right: auto;
}

/* Info Grid */
.aw-pending-info-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 32px;
}

.aw-pending-info-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px 16px;
    text-align: center;
    transition: all 0.3s ease;
}

.aw-pending-info-item:hover {
    border-color: #f59e0b;
    background: #fffbeb;
}

.aw-info-icon {
    width: 48px;
    height: 48px;
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
    color: #d97706;
}

.aw-info-content strong {
    display: block;
    font-size: 14px;
    color: #1e293b;
    margin-bottom: 4px;
}

.aw-info-content p {
    margin: 0;
    font-size: 13px;
    color: #64748b;
    line-height: 1.4;
}

/* What's Next Section */
.aw-pending-next-section {
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    border: 1px solid #fde68a;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 32px;
    text-align: left;
}

.aw-pending-next-section h4 {
    margin: 0 0 16px;
    font-size: 16px;
    color: #92400e;
    font-weight: 600;
}

.aw-pending-steps {
    list-style: none;
    margin: 0;
    padding: 0;
}

.aw-pending-steps li {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid rgba(245, 158, 11, 0.2);
}

.aw-pending-steps li:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.aw-step-number {
    width: 28px;
    height: 28px;
    background: #f59e0b;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 600;
    flex-shrink: 0;
}

.aw-step-text {
    font-size: 14px;
    color: #78350f;
}

/* Support Section */
.aw-pending-support {
    margin-bottom: 24px;
}

.aw-pending-support p {
    margin: 0 0 16px;
    font-size: 15px;
    color: #64748b;
}

.aw-support-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 14px 28px !important;
    font-size: 15px !important;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.3s ease;
}

.aw-support-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(34, 113, 177, 0.3);
}

.aw-support-btn svg {
    flex-shrink: 0;
}

/* Responsive */
@media (max-width: 640px) {
    .aw-pending-card {
        padding: 32px 24px;
    }

    .aw-pending-card h2 {
        font-size: 22px;
    }

    .aw-pending-info-grid {
        grid-template-columns: 1fr;
    }

    .aw-pending-icon {
        width: 80px;
        height: 80px;
    }

    .aw-pending-pulse {
        width: 80px;
        height: 80px;
    }

    .aw-pending-icon svg {
        width: 40px;
        height: 40px;
    }
}
</style>

<script>
jQuery(document).ready(function($) {
    // Hide sidebar when pending container is shown (user in review)
    if ($('.aw-fulfillment-pending-container').length > 0) {
        $('.aw-sidebar').hide();
        // Make content area full width
        $('.aw-content-area').css('margin-left', '0');
    }
});
</script>
