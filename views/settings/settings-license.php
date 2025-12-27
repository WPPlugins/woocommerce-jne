<?php
/**
 * License Management - Ultra Thin Redirect Notice
 * License functionality has been moved to the main status table for better integration
 */

$current_options = aw_shipping_options();
$license_code = $current_options['license'] ?? '';
?>

<div class="aw-license-redirect-notice">
    <div class="aw-redirect-icon">
        🔄
    </div>
    <div class="aw-redirect-content">
        <h3>Manajemen Lisensi Telah Dipindahkan</h3>
        <p>Untuk pengalaman yang lebih baik, pengaturan lisensi kini terintegrasi langsung dengan status produk di bagian atas halaman utama.</p>
        
        <div class="aw-redirect-features">
            <div class="aw-feature-item">
                <span class="aw-feature-icon">⚡</span>
                <span>Akses langsung dari status table</span>
            </div>
            <div class="aw-feature-item">
                <span class="aw-feature-icon">🔒</span>
                <span>Keamanan lisensi yang lebih baik</span>
            </div>
            <div class="aw-feature-item">
                <span class="aw-feature-icon">📊</span>
                <span>Real-time status monitoring</span>
            </div>
        </div>
        
        <?php if ($license_code) : ?>
            <div class="aw-license-current-status">
                <div class="aw-status-badge aw-status-active">
                    <span class="dashicons dashicons-yes-alt"></span>
                    Lisensi Aktif
                </div>
                <p>Lisensi Anda sudah aktif dan berfungsi dengan baik. Untuk mengelola lisensi, silakan kembali ke halaman <strong>Domestic Courier</strong>.</p>
            </div>
        <?php else : ?>
            <div class="aw-license-current-status">
                <div class="aw-status-badge aw-status-inactive">
                    <span class="dashicons dashicons-warning"></span>
                    Belum Ada Lisensi
                </div>
                <p>Anda belum mengaktifkan lisensi. Silakan kembali ke halaman <strong>Domestic Courier</strong> untuk mengaktifkan lisensi Anda.</p>
            </div>
        <?php endif; ?>
        
        <div class="aw-redirect-actions">
            <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>" class="aw-button aw-button-primary aw-btn aw-btn-primary">
                <span class="dashicons dashicons-admin-home"></span>
                Ke Halaman Utama
            </a>
            
            <?php if (!$license_code) : ?>
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=license-redirect" target="_blank" class="aw-button aw-button-secondary">
                    <span class="dashicons dashicons-external"></span>
                    Dapatkan Lisensi
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* Ultra-Thin License Redirect Notice Styling */
.aw-license-redirect-notice {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 1px solid #0ea5e9;
    border-radius: 8px;
    padding: 20px;
    margin: 20px 0;
    display: flex;
    align-items: flex-start;
    gap: 15px;
    position: relative;
    overflow: hidden;
}

.aw-license-redirect-notice::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, #0ea5e9, #06b6d4, #0ea5e9);
    animation: shimmer 3s infinite;
}

@keyframes shimmer {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(100%); }
}

.aw-redirect-icon {
    font-size: 32px;
    animation: rotate 3s linear infinite;
    flex-shrink: 0;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.aw-redirect-content {
    flex: 1;
}

.aw-redirect-content h3 {
    margin: 0 0 8px;
    color: #0369a1;
    font-size: 18px;
    font-weight: 600;
}

.aw-redirect-content p {
    margin: 0 0 15px;
    color: #64748b;
    font-size: 14px;
    line-height: 1.5;
}

.aw-redirect-features {
    display: flex;
    gap: 15px;
    margin: 15px 0;
    flex-wrap: wrap;
}

.aw-feature-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: #475569;
    background: rgba(255, 255, 255, 0.7);
    padding: 4px 8px;
    border-radius: 12px;
    border: 1px solid rgba(14, 165, 233, 0.2);
}

.aw-feature-icon {
    font-size: 14px;
}

.aw-license-current-status {
    background: rgba(255, 255, 255, 0.8);
    border-radius: 6px;
    padding: 12px;
    margin: 15px 0;
    border: 1px solid rgba(14, 165, 233, 0.2);
}

.aw-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 8px;
}

.aw-status-badge.aw-status-active {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.aw-status-badge.aw-status-inactive {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}

.aw-status-badge .dashicons {
    font-size: 12px;
    width: 12px;
    height: 12px;
}

.aw-redirect-actions {
    display: flex;
    gap: 8px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.aw-redirect-actions .aw-button {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
    font-size: 12px;
    border-radius: 4px;
    text-decoration: none;
    transition: all 0.2s ease;
}

.aw-redirect-actions .dashicons {
    font-size: 14px;
    width: 14px;
    height: 14px;
}

@media (max-width: 768px) {
    .aw-license-redirect-notice {
        flex-direction: column;
        text-align: center;
        gap: 10px;
    }
    
    .aw-redirect-features {
        justify-content: center;
        gap: 8px;
    }
    
    .aw-redirect-actions {
        justify-content: center;
        gap: 6px;
    }
    
    .aw-redirect-actions .aw-button {
        flex: 1;
        min-width: 120px;
        justify-content: center;
    }
}
</style>