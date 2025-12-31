<?php
/**
 * Analysis Result step template
 * Shows one of three outcomes based on risk_level: green, yellow, or red
 *
 * @package AgenWebsite_Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Check eligibility via API to get current analysis status
$smart_analysis = new AWShipping_Smart_Analysis();
$eligibility_data = $smart_analysis->check_eligibility_api();

// Get risk_level from API response, fallback to stored result, then default to 'yellow'
$risk_level = $eligibility_data['risk_level'] ?? null;

// If API didn't return risk_level, fallback to stored option
if (empty($risk_level)) {
    $analysis_result = get_option('aw_shipping_analysis_result', null);
    $risk_level = $analysis_result['risk_level'] ?? 'yellow';
}

// Store additional data for use in the template
$analysis_status = $eligibility_data['analysis_status'] ?? 'not_analyzed';
$is_eligible = $eligibility_data['eligible'] ?? false;

// Get shipper settings for configuration form (when green/approved)
$settings = get_option('aw_shipping_settings', array());
$awb_settings_form = isset($settings['awb']) ? $settings['awb'] : array();
$shipper_settings_form = isset($awb_settings_form['shipper']) ? $awb_settings_form['shipper'] : array();

// Check if shipper info is complete
$shipper_configured = !empty($shipper_settings_form['name'])
    && !empty($shipper_settings_form['phone'])
    && !empty($shipper_settings_form['address'])
    && !empty($shipper_settings_form['province'])
    && !empty($shipper_settings_form['city'])
    && !empty($shipper_settings_form['postcode']);

// Result configurations based on risk_level
$result_configs = array(
    'green' => array(
        'icon' => '<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>',
        'title' => __('Fitur Resi Aktif', 'agenwebsite-shipping'),
        'description' => __('Selamat! Toko Anda memenuhi kriteria untuk menggunakan fitur generate resi otomatis.', 'agenwebsite-shipping'),
        'color' => '#22c55e',
        'bg_color' => '#f0fdf4',
        'border_color' => '#86efac',
        'can_reanalyze' => false,
    ),
    'yellow' => array(
        'icon' => '<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>',
        'title' => __('Toko Anda Sedang Direview', 'agenwebsite-shipping'),
        'description' => __('Tim AgenWebsite sedang melakukan review manual untuk memverifikasi toko Anda. Proses ini diperlukan untuk memastikan keamanan dan kualitas layanan pengiriman.', 'agenwebsite-shipping'),
        'color' => '#f59e0b',
        'bg_color' => '#fffbeb',
        'border_color' => '#fcd34d',
        'can_reanalyze' => false,
    ),
    'red' => array(
        'icon' => '<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>',
        'title' => __('Perlu Review Manual', 'agenwebsite-shipping'),
        'description' => __('Toko Anda memerlukan review manual dari Tim AgenWebsite. Kami akan menghubungi Anda melalui email dalam 1-3 hari kerja.', 'agenwebsite-shipping'),
        'color' => '#ef4444',
        'bg_color' => '#fef2f2',
        'border_color' => '#fca5a5',
        'can_reanalyze' => false,
    ),
);

$config = $result_configs[$risk_level] ?? $result_configs['yellow'];
$can_reanalyze = $config['can_reanalyze'] ?? false;
?>

<div class="aw-wizard-step aw-wizard-analysis-result">
    <!-- Result Card -->
    <div class="aw-wizard-result-card" style="background: <?php echo esc_attr($config['bg_color']); ?>; border-color: <?php echo esc_attr($config['border_color']); ?>;">
        <div class="aw-wizard-result-icon" style="color: <?php echo esc_attr($config['color']); ?>;">
            <?php echo $config['icon']; ?>
        </div>
        <h2 style="color: <?php echo esc_attr($config['color']); ?>;"><?php echo esc_html($config['title']); ?></h2>
        <p class="aw-wizard-result-description"><?php echo esc_html($config['description']); ?></p>
    </div>

    <!-- Actions based on risk_level -->
    <div class="aw-wizard-actions">
        <?php if ($risk_level === 'green'): ?>
            <!-- Green: Shipment Active - Shipper Configuration + Continue -->

            <!-- Shipper Configuration Section -->
            <div class="aw-wizard-shipper-section">
                <div class="aw-wizard-shipper-header">
                    <h3>
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                            <polyline points="9 22 9 12 15 12 15 22"></polyline>
                        </svg>
                        <?php esc_html_e('Informasi Pengirim', 'agenwebsite-shipping'); ?>
                    </h3>
                    <p><?php esc_html_e('Lengkapi data pengirim yang akan ditampilkan pada label pengiriman.', 'agenwebsite-shipping'); ?></p>
                </div>

                <form id="aw-wizard-shipper-form" class="aw-wizard-shipper-form">
                    <div class="aw-wizard-form-grid">
                        <!-- Nama Toko/Pengirim -->
                        <div class="aw-wizard-form-group aw-wizard-form-group-full">
                            <label for="shipper_name">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                                <?php esc_html_e('Nama Toko/Pengirim', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" name="awb[shipper][name]" id="shipper_name" value="<?php echo esc_attr($shipper_settings_form['name'] ?? ''); ?>" autocomplete="off" required>
                        </div>

                        <!-- Nomor Telepon -->
                        <div class="aw-wizard-form-group">
                            <label for="shipper_phone">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                </svg>
                                <?php esc_html_e('Nomor Telepon', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" name="awb[shipper][phone]" id="shipper_phone" value="<?php echo esc_attr($shipper_settings_form['phone'] ?? ''); ?>" autocomplete="off" required>
                        </div>

                        <!-- Email -->
                        <div class="aw-wizard-form-group">
                            <label for="shipper_email">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                                <?php esc_html_e('Email', 'agenwebsite-shipping'); ?>
                            </label>
                            <input type="email" name="awb[shipper][email]" id="shipper_email" value="<?php echo esc_attr($shipper_settings_form['email'] ?? ''); ?>" autocomplete="off">
                        </div>

                        <!-- Alamat Lengkap -->
                        <div class="aw-wizard-form-group aw-wizard-form-group-full">
                            <label for="shipper_address">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                                <?php esc_html_e('Alamat Lengkap', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <textarea name="awb[shipper][address]" id="shipper_address" rows="3" autocomplete="off" required><?php echo esc_textarea($shipper_settings_form['address'] ?? ''); ?></textarea>
                        </div>

                        <!-- Location Search Button -->
                        <div class="aw-wizard-form-group aw-wizard-form-group-full">
                            <label><?php esc_html_e('Cari Lokasi', 'agenwebsite-shipping'); ?></label>
                            <button type="button" class="aw-button aw-button-secondary" id="aw-open-location-search">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                                <?php esc_html_e('Cari Lokasi Pengirim', 'agenwebsite-shipping'); ?>
                            </button>
                            <span class="aw-form-hint"><?php esc_html_e('Klik untuk mencari dan memilih lokasi. Field lokasi akan terisi otomatis.', 'agenwebsite-shipping'); ?></span>
                        </div>

                        <!-- Provinsi -->
                        <div class="aw-wizard-form-group aw-wizard-form-group-full">
                            <label for="shipper_province">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                                <?php esc_html_e('Provinsi', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" name="awb[shipper][province]" id="shipper_province" value="<?php echo esc_attr($shipper_settings_form['province'] ?? ''); ?>" class="shipper-location-field" autocomplete="off" readonly required>
                        </div>

                        <!-- Kota, Kecamatan, Kelurahan -->
                        <div class="aw-wizard-form-group">
                            <label for="shipper_city">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="3" y1="9" x2="21" y2="9"></line>
                                    <line x1="9" y1="21" x2="9" y2="9"></line>
                                </svg>
                                <?php esc_html_e('Kota, Kecamatan, Kelurahan', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" name="awb[shipper][city]" id="shipper_city" value="<?php echo esc_attr($shipper_settings_form['city'] ?? ''); ?>" class="shipper-location-field" autocomplete="off" readonly required>
                        </div>

                        <!-- Kode Pos -->
                        <div class="aw-wizard-form-group">
                            <label for="shipper_postcode">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                    <path d="M7 15h0M2 9.5h20"></path>
                                </svg>
                                <?php esc_html_e('Kode Pos', 'agenwebsite-shipping'); ?>
                                <span class="required">*</span>
                            </label>
                            <input type="text" name="awb[shipper][postcode]" id="shipper_postcode" value="<?php echo esc_attr($shipper_settings_form['postcode'] ?? ''); ?>" class="shipper-location-field" maxlength="5" autocomplete="off" readonly required>
                        </div>
                    </div>

                    <!-- Validation Error Message -->
                    <div class="aw-wizard-form-status" id="aw-form-status" style="display: none;">
                        <span class="aw-save-status error" id="aw-save-status"></span>
                    </div>
                </form>
            </div>

            <!-- Actions -->
            <div class="aw-wizard-approved-actions">
                <button type="button" class="aw-button aw-button-primary aw-button-hero" id="btn-continue-dashboard" data-redirect="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment')); ?>">
                    <?php esc_html_e('Selesai & Lanjut ke Dashboard', 'agenwebsite-shipping'); ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                        <polyline points="12 5 19 12 12 19"></polyline>
                    </svg>
                </button>
            </div>

        <?php elseif ($risk_level === 'yellow'): ?>
            <!-- Yellow: Pending Review - Same style as fulfillment-pending-review.php -->
            <div class="aw-wizard-pending-review-section">
                <!-- Info Cards -->
                <div class="aw-wizard-pending-info-grid">
                    <div class="aw-wizard-pending-info-item">
                        <div class="aw-wizard-info-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </div>
                        <div class="aw-wizard-info-content">
                            <strong><?php esc_html_e('Estimasi Waktu', 'agenwebsite-shipping'); ?></strong>
                            <p><?php esc_html_e('1-3 hari kerja', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>

                    <div class="aw-wizard-pending-info-item">
                        <div class="aw-wizard-info-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                <polyline points="22,6 12,13 2,6"></polyline>
                            </svg>
                        </div>
                        <div class="aw-wizard-info-content">
                            <strong><?php esc_html_e('Notifikasi', 'agenwebsite-shipping'); ?></strong>
                            <p><?php esc_html_e('Email akan dikirim setelah review selesai', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>

                    <div class="aw-wizard-pending-info-item">
                        <div class="aw-wizard-info-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                            </svg>
                        </div>
                        <div class="aw-wizard-info-content">
                            <strong><?php esc_html_e('Keamanan', 'agenwebsite-shipping'); ?></strong>
                            <p><?php esc_html_e('Verifikasi untuk perlindungan transaksi', 'agenwebsite-shipping'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- What's Next Section -->
                <div class="aw-wizard-pending-next-section">
                    <h4><?php esc_html_e('Apa yang terjadi selanjutnya?', 'agenwebsite-shipping'); ?></h4>
                    <ul class="aw-wizard-pending-steps">
                        <li>
                            <span class="aw-wizard-step-number">1</span>
                            <span class="aw-wizard-step-text"><?php esc_html_e('Tim kami akan mereview data toko Anda', 'agenwebsite-shipping'); ?></span>
                        </li>
                        <li>
                            <span class="aw-wizard-step-number">2</span>
                            <span class="aw-wizard-step-text"><?php esc_html_e('Anda akan menerima email konfirmasi', 'agenwebsite-shipping'); ?></span>
                        </li>
                        <li>
                            <span class="aw-wizard-step-number">3</span>
                            <span class="aw-wizard-step-text"><?php esc_html_e('Setelah disetujui, fitur fulfillment akan aktif', 'agenwebsite-shipping'); ?></span>
                        </li>
                    </ul>
                </div>

                <!-- Contact Support -->
                <div class="aw-wizard-pending-support">
                    <p><?php esc_html_e('Butuh bantuan atau ada pertanyaan?', 'agenwebsite-shipping'); ?></p>
                    <a href="https://support.agenwebsite.com" target="_blank" class="aw-button aw-button-primary aw-support-btn">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
                        </svg>
                        <?php esc_html_e('Hubungi Support', 'agenwebsite-shipping'); ?>
                    </a>
                </div>

                <!-- Continue to Settings Button -->
                <div class="aw-wizard-pending-continue">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping')); ?>" class="aw-button aw-button-secondary">
                        <?php esc_html_e('Selesai & Ke Pengaturan', 'agenwebsite-shipping'); ?>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                    </a>
                </div>
            </div>

        <?php else: ?>
            <!-- Red: Manual Review - No Re-analyze -->
            <div class="aw-wizard-review-actions">
                <a href="<?php echo esc_url(admin_url('index.php?page=aw-setup&step=services')); ?>" class="aw-button aw-button-primary aw-button-hero">
                    <?php esc_html_e('Pilih Layanan', 'agenwebsite-shipping'); ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                        <polyline points="12 5 19 12 12 19"></polyline>
                    </svg>
                </a>
            </div>
            <div class="aw-wizard-notice aw-wizard-notice-info" style="margin-top: 20px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div>
                    <strong><?php esc_html_e('Info:', 'agenwebsite-shipping'); ?></strong>
                    <?php esc_html_e('Tim kami akan menghubungi Anda via email setelah proses review selesai.', 'agenwebsite-shipping'); ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <input type="hidden" name="save_step" value="1">
</div>

<!-- COD Activation Modal -->
<?php if ($risk_level === 'green'): ?>
    <div id="aw-cod-modal" class="aw-cod-modal" style="display: none;">
        <div class="aw-cod-modal-overlay"></div>
        <div class="aw-cod-modal-container">
            <div class="aw-cod-modal-header">
                <div class="aw-cod-modal-icon">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                        <line x1="1" y1="10" x2="23" y2="10"></line>
                    </svg>
                </div>
                <h2><?php esc_html_e('Aktivasi Fitur COD', 'agenwebsite-shipping'); ?></h2>
                <p class="aw-cod-modal-subtitle"><?php esc_html_e('Cash on Delivery untuk toko terpilih', 'agenwebsite-shipping'); ?></p>
                <button type="button" class="aw-cod-modal-close" id="btn-close-cod-modal">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="aw-cod-modal-body">
                <!-- Eligibility Badge -->
                <div class="aw-cod-eligibility">
                    <div class="aw-cod-eligibility-badge">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        <span><?php esc_html_e('Toko Anda Memenuhi Syarat COD', 'agenwebsite-shipping'); ?></span>
                    </div>
                    <p><?php esc_html_e('Berdasarkan hasil analisis, toko Anda eligible untuk mengaktifkan fitur Cash on Delivery.', 'agenwebsite-shipping'); ?></p>
                </div>

                <!-- Why KYC Section -->
                <div class="aw-cod-section">
                    <h4>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="16" x2="12" y2="12"></line>
                            <line x1="12" y1="8" x2="12.01" y2="8"></line>
                        </svg>
                        <?php esc_html_e('Mengapa Perlu Verifikasi KYC?', 'agenwebsite-shipping'); ?>
                    </h4>
                    <ul class="aw-cod-reason-list">
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                            </svg>
                            <div>
                                <strong><?php esc_html_e('Keamanan Transaksi', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Verifikasi identitas untuk mencegah penipuan dan melindungi dana COD Anda.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <div>
                                <strong><?php esc_html_e('Validasi Pemilik Toko', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Memastikan pencairan dana COD dikirim ke rekening yang tepat.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                            <div>
                                <strong><?php esc_html_e('Perlindungan Pembeli', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Memberikan kepercayaan kepada pembeli untuk bertransaksi COD.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                    </ul>
                </div>

                <!-- Steps Section -->
                <div class="aw-cod-section">
                    <h4>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <line x1="3" y1="6" x2="3.01" y2="6"></line>
                            <line x1="3" y1="12" x2="3.01" y2="12"></line>
                            <line x1="3" y1="18" x2="3.01" y2="18"></line>
                        </svg>
                        <?php esc_html_e('Langkah Aktivasi COD', 'agenwebsite-shipping'); ?>
                    </h4>
                    <ol class="aw-cod-steps">
                        <li>
                            <span class="aw-cod-step-number">1</span>
                            <div class="aw-cod-step-content">
                                <strong><?php esc_html_e('Klik Tombol Aktivasi', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Anda akan diarahkan ke portal KYC AgenWebsite.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                        <li>
                            <span class="aw-cod-step-number">2</span>
                            <div class="aw-cod-step-content">
                                <strong><?php esc_html_e('Lengkapi Data KYC', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Upload KTP, selfie, dan informasi rekening bank.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                        <li>
                            <span class="aw-cod-step-number">3</span>
                            <div class="aw-cod-step-content">
                                <strong><?php esc_html_e('Tunggu Verifikasi', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Tim kami akan memverifikasi data Anda.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                        <li>
                            <span class="aw-cod-step-number">4</span>
                            <div class="aw-cod-step-content">
                                <strong><?php esc_html_e('COD Aktif', 'agenwebsite-shipping'); ?></strong>
                                <span><?php esc_html_e('Fitur COD otomatis aktif setelah verifikasi berhasil.', 'agenwebsite-shipping'); ?></span>
                            </div>
                        </li>
                    </ol>
                </div>

                <!-- SLA Notice -->
                <div class="aw-cod-sla-notice">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                    <div>
                        <strong><?php esc_html_e('Estimasi Waktu Verifikasi', 'agenwebsite-shipping'); ?></strong>
                        <span><?php esc_html_e('Proses verifikasi KYC membutuhkan waktu 1-7 hari kerja. Anda akan mendapat notifikasi email setelah verifikasi selesai.', 'agenwebsite-shipping'); ?></span>
                    </div>
                </div>
            </div>

            <div class="aw-cod-modal-footer">
                <button type="button" class="aw-button aw-button-secondary" id="btn-cancel-cod">
                    <?php esc_html_e('Nanti Saja', 'agenwebsite-shipping'); ?>
                </button>
                <a href="<?php echo esc_url('https://kyc.agenwebsite.com?license=' . urlencode(aw_shipping_license())); ?>" target="_blank" class="aw-button aw-button-primary aw-button-hero" id="btn-go-kyc">
                    <?php esc_html_e('Aktivasi Sekarang', 'agenwebsite-shipping'); ?>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                        <polyline points="15 3 21 3 21 9"></polyline>
                        <line x1="10" y1="14" x2="21" y2="3"></line>
                    </svg>
                </a>
            </div>
        </div>
    </div>

    <!-- Location Search Modal (for green risk level) -->
    <div id="aw-location-search-modal" class="aw-wizard-modal" style="display: none;">
        <div class="aw-wizard-modal-overlay"></div>
        <div class="aw-wizard-modal-container">
            <div class="aw-wizard-modal-header">
                <h3>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <?php esc_html_e('Cari Lokasi Pengirim', 'agenwebsite-shipping'); ?>
                </h3>
                <button type="button" class="aw-wizard-modal-close" id="aw-location-modal-close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="aw-wizard-modal-body">
                <div class="aw-location-search-form">
                    <label for="aw-location-search-input"><?php esc_html_e('Masukkan nama kota, kecamatan, atau kelurahan:', 'agenwebsite-shipping'); ?></label>
                    <div class="aw-location-search-row">
                        <input type="text" id="aw-location-search-input" placeholder="<?php esc_attr_e('Contoh: Rawamangun, Pulo Gadung, Jakarta Timur...', 'agenwebsite-shipping'); ?>" autocomplete="off">
                        <button type="button" class="aw-button aw-button-primary" id="aw-location-search-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                            <?php esc_html_e('Cari', 'agenwebsite-shipping'); ?>
                        </button>
                    </div>
                    <small class="aw-location-hint"><?php esc_html_e('Minimal 3 karakter. Klik hasil pencarian untuk memilih lokasi.', 'agenwebsite-shipping'); ?></small>
                </div>

                <div id="aw-location-search-loading" style="display: none;">
                    <div class="aw-loading">
                        <p><?php esc_html_e('Mencari lokasi...', 'agenwebsite-shipping'); ?></p>
                    </div>
                </div>

                <div id="aw-location-search-results" style="display: none;">
                    <h4><?php esc_html_e('Hasil Pencarian', 'agenwebsite-shipping'); ?> <span id="aw-location-results-count"></span></h4>
                    <div id="aw-location-results-list" class="aw-location-results-list"></div>
                </div>

                <div id="aw-location-search-error" style="display: none;">
                    <p class="aw-location-error">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="15" y1="9" x2="9" y2="15"></line>
                            <line x1="9" y1="9" x2="15" y2="15"></line>
                        </svg>
                        <span id="aw-location-error-text"></span>
                    </p>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>


<style>
    .aw-wizard-analysis-result {
        max-width: 700px;
        margin: 0 auto;
    }

    .aw-wizard-result-card {
        text-align: center;
        padding: 40px;
        border-radius: 16px;
        border: 2px solid;
        margin-bottom: 30px;
    }

    .aw-wizard-result-icon {
        margin-bottom: 20px;
    }

    .aw-wizard-result-card h2 {
        margin: 0 0 15px 0;
        font-size: 26px;
    }

    .aw-wizard-result-description {
        font-size: 16px;
        color: #64748b;
        margin: 0;
        line-height: 1.6;
    }

    .aw-wizard-score-section {
        background: #f8fafc;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 25px;
    }

    .aw-wizard-pending-actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        flex-wrap: wrap;
    }

    .aw-wizard-notice-warning {
        background: #fffbeb;
        border: 1px solid #fcd34d;
        color: #92400e;
    }

    .aw-wizard-notice-warning strong {
        color: #78350f;
    }

    .aw-wizard-notice-info {
        background: #eff6ff;
        border: 1px solid #93c5fd;
        color: #1e40af;
        display: flex;
        gap: 12px;
        padding: 15px 20px;
        border-radius: 8px;
        align-items: flex-start;
    }

    .aw-wizard-notice-info strong {
        color: #1e3a8a;
    }

    .aw-wizard-notice-info svg {
        flex-shrink: 0;
        margin-top: 2px;
    }

    /* Pending Review Section (Yellow) */
    .aw-wizard-pending-review-section {
        max-width: 700px;
        margin: 0 auto;
    }

    .aw-wizard-pending-info-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
        margin-bottom: 24px;
    }

    .aw-wizard-pending-info-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 20px 16px;
        text-align: center;
        transition: all 0.3s ease;
    }

    .aw-wizard-pending-info-item:hover {
        border-color: #f59e0b;
        background: #fffbeb;
    }

    .aw-wizard-info-icon {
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

    .aw-wizard-info-content strong {
        display: block;
        font-size: 14px;
        color: #1e293b;
        margin-bottom: 4px;
    }

    .aw-wizard-info-content p {
        margin: 0;
        font-size: 13px;
        color: #64748b;
        line-height: 1.4;
    }

    .aw-wizard-pending-next-section {
        background: linear-gradient(135deg, #fffbeb, #fef3c7);
        border: 1px solid #fde68a;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        text-align: left;
    }

    .aw-wizard-pending-next-section h4 {
        margin: 0 0 16px;
        font-size: 16px;
        color: #92400e;
        font-weight: 600;
    }

    .aw-wizard-pending-steps {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .aw-wizard-pending-steps li {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 10px 0;
        border-bottom: 1px solid rgba(245, 158, 11, 0.2);
    }

    .aw-wizard-pending-steps li:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .aw-wizard-step-number {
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

    .aw-wizard-step-text {
        font-size: 14px;
        color: #78350f;
    }

    .aw-wizard-pending-support {
        text-align: center;
        margin-bottom: 24px;
    }

    .aw-wizard-pending-support p {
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

    .aw-wizard-pending-continue {
        text-align: center;
    }

    .aw-wizard-pending-continue .aw-button-secondary {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    @media (max-width: 640px) {
        .aw-wizard-pending-info-grid {
            grid-template-columns: 1fr;
        }
    }

    /* Review Actions */
    .aw-wizard-review-actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        flex-wrap: wrap;
        align-items: center;
    }

    /* Approved Actions */
    .aw-wizard-approved-actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        flex-wrap: wrap;
        align-items: center;
    }

    .aw-button-cod {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    /* COD Modal Styles */
    .aw-cod-modal {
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

    .aw-cod-modal-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(4px);
    }

    .aw-cod-modal-container {
        position: relative;
        background: #fff;
        border-radius: 16px;
        max-width: 600px;
        width: 100%;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        animation: modalSlideIn 0.3s ease;
    }

    @keyframes modalSlideIn {
        from {
            opacity: 0;
            transform: translateY(-20px) scale(0.95);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .aw-cod-modal-header {
        position: relative;
        text-align: center;
        padding: 30px 30px 20px;
        border-bottom: 1px solid #e2e8f0;
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        border-radius: 16px 16px 0 0;
    }

    .aw-cod-modal-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 80px;
        height: 80px;
        background: #fff;
        border-radius: 50%;
        margin-bottom: 15px;
        color: #2271b1;
        box-shadow: 0 4px 12px rgba(34, 113, 177, 0.2);
    }

    .aw-cod-modal-header h2 {
        margin: 0 0 8px 0;
        font-size: 24px;
        color: #1e3a5f;
    }

    .aw-cod-modal-subtitle {
        margin: 0;
        color: #64748b;
        font-size: 15px;
    }

    .aw-cod-modal-close {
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

    .aw-cod-modal-close:hover {
        background: #f1f5f9;
        color: #1e293b;
    }

    .aw-cod-modal-body {
        padding: 25px 30px;
    }

    .aw-cod-eligibility {
        background: #f0fdf4;
        border: 1px solid #86efac;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 25px;
        text-align: center;
    }

    .aw-cod-eligibility-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #22c55e;
        color: #fff;
        padding: 8px 16px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 14px;
        margin-bottom: 10px;
    }

    .aw-cod-eligibility p {
        margin: 0;
        color: #166534;
        font-size: 14px;
    }

    .aw-cod-section {
        margin-bottom: 25px;
    }

    .aw-cod-section h4 {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 15px 0;
        font-size: 16px;
        color: #1e293b;
        padding-bottom: 10px;
        border-bottom: 1px solid #e2e8f0;
    }

    .aw-cod-section h4 svg {
        color: #2271b1;
    }

    .aw-cod-reason-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .aw-cod-reason-list li {
        display: flex;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid #f1f5f9;
    }

    .aw-cod-reason-list li:last-child {
        border-bottom: none;
    }

    .aw-cod-reason-list li svg {
        flex-shrink: 0;
        color: #22c55e;
        margin-top: 2px;
    }

    .aw-cod-reason-list li div {
        flex: 1;
    }

    .aw-cod-reason-list li strong {
        display: block;
        color: #1e293b;
        margin-bottom: 4px;
    }

    .aw-cod-reason-list li span {
        font-size: 13px;
        color: #64748b;
        line-height: 1.5;
    }

    .aw-cod-steps {
        list-style: none;
        margin: 0;
        padding: 0;
        counter-reset: step;
    }

    .aw-cod-steps li {
        display: flex;
        gap: 15px;
        padding: 15px 0;
        border-bottom: 1px solid #f1f5f9;
    }

    .aw-cod-steps li:last-child {
        border-bottom: none;
    }

    .aw-cod-step-number {
        flex-shrink: 0;
        width: 32px;
        height: 32px;
        background: linear-gradient(135deg, #2271b1 0%, #135e96 100%);
        color: #fff;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 14px;
    }

    .aw-cod-step-content {
        flex: 1;
    }

    .aw-cod-step-content strong {
        display: block;
        color: #1e293b;
        margin-bottom: 4px;
    }

    .aw-cod-step-content span {
        font-size: 13px;
        color: #64748b;
        line-height: 1.5;
    }

    .aw-cod-sla-notice {
        display: flex;
        gap: 15px;
        background: #fefce8;
        border: 1px solid #fde047;
        border-radius: 12px;
        padding: 20px;
    }

    .aw-cod-sla-notice svg {
        flex-shrink: 0;
        color: #ca8a04;
    }

    .aw-cod-sla-notice div {
        flex: 1;
    }

    .aw-cod-sla-notice strong {
        display: block;
        color: #854d0e;
        margin-bottom: 5px;
    }

    .aw-cod-sla-notice span {
        font-size: 13px;
        color: #a16207;
        line-height: 1.5;
    }

    .aw-cod-modal-footer {
        display: flex;
        gap: 15px;
        justify-content: flex-end;
        padding: 20px 30px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        border-radius: 0 0 16px 16px;
    }

    .aw-cod-modal-footer .aw-button-hero {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    @media (max-width: 600px) {
        .aw-cod-modal-container {
            margin: 10px;
            max-height: calc(100vh - 20px);
        }

        .aw-cod-modal-header,
        .aw-cod-modal-body,
        .aw-cod-modal-footer {
            padding-left: 20px;
            padding-right: 20px;
        }

        .aw-cod-modal-footer {
            flex-direction: column;
        }

        .aw-wizard-approved-actions {
            flex-direction: column;
        }
    }

    /* Shipper Configuration Section Styles */
    .aw-wizard-shipper-section {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 25px;
        margin-bottom: 25px;
        text-align: left;
    }

    .aw-wizard-shipper-header {
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e2e8f0;
    }

    .aw-wizard-shipper-header h3 {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 8px 0;
        font-size: 18px;
        color: #22c55e;
    }

    .aw-wizard-shipper-header p {
        margin: 0;
        color: #64748b;
        font-size: 14px;
    }

    .aw-wizard-form-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 20px;
    }

    .aw-wizard-form-group {
        display: flex;
        flex-direction: column;
    }

    .aw-wizard-form-group-full {
        grid-column: 1 / -1;
    }

    .aw-wizard-form-group label {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
        font-weight: 600;
        font-size: 14px;
        color: #1e293b;
    }

    .aw-wizard-form-group label svg {
        color: #64748b;
    }

    .aw-wizard-form-group label .required {
        color: #ef4444;
    }

    .aw-wizard-form-group input,
    .aw-wizard-form-group textarea {
        padding: 10px 14px;
        border: 2px solid #e2e8f0;
        border-radius: 8px;
        font-size: 14px;
        transition: all 0.2s;
    }

    .aw-wizard-form-group input:focus,
    .aw-wizard-form-group textarea:focus {
        border-color: #22c55e;
        outline: none;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.15);
    }

    .aw-wizard-form-group input[readonly] {
        background: #f8fafc;
        color: #475569;
    }

    .aw-wizard-form-group input[readonly]:focus {
        border-color: #e2e8f0;
        box-shadow: none;
    }

    .aw-form-hint {
        display: block;
        margin-top: 6px;
        color: #64748b;
        font-size: 12px;
    }

    .aw-wizard-form-status {
        margin-top: 20px;
        padding: 12px 16px;
        background: #fef2f2;
        border: 1px solid #fecaca;
        border-radius: 8px;
    }

    .aw-save-status {
        font-size: 14px;
        color: #22c55e;
    }

    .aw-save-status.error {
        color: #dc2626;
    }

    /* Field updated animation */
    .shipper-location-field.field-updated {
        animation: fieldHighlight 1s ease;
        border-color: #22c55e !important;
        background-color: #f0fdf4 !important;
    }

    @keyframes fieldHighlight {
        0% { background-color: #dcfce7; }
        100% { background-color: #f0fdf4; }
    }

    /* Location Search Modal Styles */
    .aw-wizard-modal {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 100001;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .aw-wizard-modal-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.6);
        backdrop-filter: blur(4px);
    }

    .aw-wizard-modal-container {
        position: relative;
        background: #fff;
        border-radius: 16px;
        max-width: 600px;
        width: 100%;
        max-height: 80vh;
        overflow-y: auto;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        animation: modalSlideIn 0.3s ease;
    }

    .aw-wizard-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 20px 25px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 16px 16px 0 0;
    }

    .aw-wizard-modal-header h3 {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        font-size: 18px;
        color: #1e293b;
    }

    .aw-wizard-modal-close {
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

    .aw-wizard-modal-close:hover {
        background: #f1f5f9;
        color: #1e293b;
    }

    .aw-wizard-modal-body {
        padding: 25px;
    }

    .aw-location-search-form label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: #1e293b;
    }

    .aw-location-search-row {
        display: flex;
        gap: 10px;
    }

    .aw-location-search-row input {
        flex: 1;
        padding: 10px 14px;
        border: 2px solid #e5e7eb;
        border-radius: 6px;
        font-size: 14px;
    }

    .aw-location-search-row input:focus {
        border-color: #22c55e;
        outline: none;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.15);
    }

    .aw-location-hint {
        display: block;
        margin-top: 6px;
        color: #6b7280;
        font-size: 12px;
    }

    .aw-location-results-list {
        max-height: 300px;
        overflow-y: auto;
        border: 1px solid #e5e7eb;
        border-radius: 6px;
        background: #fff;
        margin-top: 15px;
    }

    .aw-location-result-item {
        padding: 14px 16px;
        cursor: pointer;
        border-bottom: 1px solid #f3f4f6;
        transition: all 0.2s ease;
        font-size: 14px;
        color: #1e293b;
        line-height: 1.5;
    }

    .aw-location-result-item:hover {
        background: #f0fdf4;
        border-left: 3px solid #22c55e;
        padding-left: 13px;
    }

    .aw-location-result-item:active {
        background: #dcfce7;
    }

    .aw-location-result-item:last-child {
        border-bottom: none;
    }

    #aw-location-search-results h4 {
        margin: 15px 0 0;
        font-size: 14px;
        color: #374151;
    }

    #aw-location-results-count {
        font-weight: normal;
        color: #6b7280;
    }

    .aw-location-error {
        display: flex;
        align-items: center;
        gap: 8px;
        background: #fef2f2;
        color: #dc2626;
        padding: 12px 16px;
        border-radius: 6px;
        border: 1px solid #fecaca;
        margin: 0;
    }

    .aw-loading {
        text-align: center;
        padding: 30px;
    }

    .aw-loading p {
        margin: 10px 0 0;
        color: #64748b;
    }

    @media (max-width: 768px) {
        .aw-wizard-form-grid {
            grid-template-columns: 1fr;
        }

        .aw-wizard-shipper-section {
            padding: 15px;
        }
    }

</style>

<script>
    (function() {
        function initAnalysisResult($) {
            // COD Modal functions
            var $codModal = $('#aw-cod-modal');

            function openCodModal() {
                $codModal.fadeIn(200);
                $('body').css('overflow', 'hidden');
            }

            function closeCodModal() {
                $codModal.fadeOut(200);
                $('body').css('overflow', '');
            }

            // Open modal on button click
            $('#btn-activate-cod').on('click', function(e) {
                e.preventDefault();
                openCodModal();
            });

            // Close modal handlers
            $('#btn-close-cod-modal, #btn-cancel-cod').on('click', function(e) {
                e.preventDefault();
                closeCodModal();
            });

            // Close modal after clicking Aktivasi Sekarang (opens in new tab)
            $('#btn-go-kyc').on('click', function() {
                setTimeout(function() {
                    closeCodModal();
                }, 100);
            });

            // Close on overlay click
            $('.aw-cod-modal-overlay').on('click', function() {
                closeCodModal();
            });

            // Close on ESC key
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && $codModal.is(':visible')) {
                    closeCodModal();
                }
            });

            // Prevent modal container click from closing
            $('.aw-cod-modal-container').on('click', function(e) {
                e.stopPropagation();
            });

            // ========================================
            // Location Search Functionality
            // ========================================
            var $locationModal = $('#aw-location-search-modal');

            // Open location search modal
            $('#aw-open-location-search').on('click', function(e) {
                e.preventDefault();
                resetLocationModal();
                $locationModal.fadeIn(200);
                $('body').css('overflow', 'hidden');
                $('#aw-location-search-input').focus();
            });

            // Close location modal
            $('#aw-location-modal-close, .aw-wizard-modal-overlay').on('click', function() {
                $locationModal.fadeOut(200);
                $('body').css('overflow', '');
            });

            // Close on ESC key for location modal
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && $locationModal.is(':visible')) {
                    $locationModal.fadeOut(200);
                    $('body').css('overflow', '');
                }
            });

            // Prevent location modal container click from closing
            $('.aw-wizard-modal-container').on('click', function(e) {
                e.stopPropagation();
            });

            // Search button click
            $('#aw-location-search-btn').on('click', function() {
                performLocationSearch();
            });

            // Enter key on search input
            $('#aw-location-search-input').on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    performLocationSearch();
                }
            });

            // Perform location search
            function performLocationSearch() {
                var keyword = $('#aw-location-search-input').val().trim();

                if (keyword.length < 3) {
                    showLocationError('<?php echo esc_js(__('Masukkan minimal 3 karakter untuk mencari', 'agenwebsite-shipping')); ?>');
                    return;
                }

                // Reset states
                $('#aw-location-search-error').hide();
                $('#aw-location-search-results').hide();
                $('#aw-location-search-loading').show();

                // Call public API directly
                $.ajax({
                    url: 'https://api-public.agenwebsite.com/v1/shipping/search',
                    type: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        keyword: keyword
                    }),
                    success: function(response) {
                        $('#aw-location-search-loading').hide();

                        if (response.message === 'Success' && response.data && response.data.length > 0) {
                            displayLocationResults(response.data);
                        } else {
                            showLocationError('<?php echo esc_js(__('Tidak ada lokasi ditemukan untuk', 'agenwebsite-shipping')); ?> "' + keyword + '"');
                        }
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        $('#aw-location-search-loading').hide();
                        showLocationError('<?php echo esc_js(__('Gagal mencari lokasi. Silakan coba lagi.', 'agenwebsite-shipping')); ?>');
                        console.error('Location search error:', errorThrown);
                    }
                });
            }

            // Display location results
            function displayLocationResults(locations) {
                var resultsHtml = '';

                locations.forEach(function(location, index) {
                    // Format: Province, City, District, Subdistrict, Zipcode
                    var displayText = location.province + ', ' + location.city + ', ' + location.district + ', ' + location.subdistrict + ', ' + location.zipcode;
                    resultsHtml += '<div class="aw-location-result-item" data-location=\'' + JSON.stringify(location).replace(/'/g, '&#39;') + '\' data-index="' + index + '">' +
                        displayText +
                        '</div>';
                });

                $('#aw-location-results-list').html(resultsHtml);
                $('#aw-location-results-count').text('(' + locations.length + ' <?php echo esc_js(__('hasil', 'agenwebsite-shipping')); ?>)');
                $('#aw-location-search-results').show();
            }

            // Handle location selection - bind to results list to avoid stopPropagation issue
            $('#aw-location-results-list').on('click', '.aw-location-result-item', function(e) {
                e.preventDefault();
                var locationData = $(this).attr('data-location');

                if (!locationData) {
                    console.error('No location data found');
                    return;
                }

                try {
                    var location = JSON.parse(locationData);

                    // Populate form fields
                    $('#shipper_province').val(location.province || '');
                    $('#shipper_city').val((location.city || '') + ', ' + (location.district || '') + ', ' + (location.subdistrict || ''));
                    $('#shipper_postcode').val(location.zipcode || '');

                    // Add visual feedback
                    $('.shipper-location-field').addClass('field-updated');
                    setTimeout(function() {
                        $('.shipper-location-field').removeClass('field-updated');
                    }, 2000);

                    // Close modal
                    $locationModal.fadeOut(200);
                    $('body').css('overflow', '');
                } catch (err) {
                    console.error('Failed to parse location data:', err);
                }
            });

            // Reset modal state
            function resetLocationModal() {
                $('#aw-location-search-input').val('');
                $('#aw-location-search-results').hide();
                $('#aw-location-search-loading').hide();
                $('#aw-location-search-error').hide();
            }

            // Show error message
            function showLocationError(message) {
                $('#aw-location-error-text').text(message);
                $('#aw-location-search-error').show();
            }

            // ========================================
            // Save & Continue Functionality
            // ========================================
            $('#btn-continue-dashboard').on('click', function(e) {
                e.preventDefault();

                var $btn = $(this);
                var $statusContainer = $('#aw-form-status');
                var $status = $('#aw-save-status');
                var redirectUrl = $btn.data('redirect');

                // Basic validation
                var name = $('#shipper_name').val().trim();
                var phone = $('#shipper_phone').val().trim();
                var address = $('#shipper_address').val().trim();
                var province = $('#shipper_province').val().trim();
                var city = $('#shipper_city').val().trim();
                var postcode = $('#shipper_postcode').val().trim();

                // Show validation errors
                function showError(message, $field) {
                    $statusContainer.show();
                    $status.text(message);
                    if ($field) {
                        $field.focus();
                    }
                }

                if (!name) {
                    showError('<?php echo esc_js(__('Nama toko/pengirim wajib diisi', 'agenwebsite-shipping')); ?>', $('#shipper_name'));
                    return;
                }
                if (!phone) {
                    showError('<?php echo esc_js(__('Nomor telepon wajib diisi', 'agenwebsite-shipping')); ?>', $('#shipper_phone'));
                    return;
                }
                if (!address) {
                    showError('<?php echo esc_js(__('Alamat wajib diisi', 'agenwebsite-shipping')); ?>', $('#shipper_address'));
                    return;
                }
                if (!province || !city || !postcode) {
                    showError('<?php echo esc_js(__('Gunakan tombol "Cari Lokasi" untuk mengisi lokasi', 'agenwebsite-shipping')); ?>', null);
                    return;
                }

                // Hide any previous errors
                $statusContainer.hide();

                // Disable button and show loading state
                $btn.prop('disabled', true);
                $btn.find('svg').replaceWith('<span class="spinner is-active" style="margin: 0 0 0 8px;"></span>');

                // Prepare form data
                var formData = {
                    action: 'aw_shipping_save_awb_config',
                    _wpnonce: aw_wizard.shipping_nonce,
                    'awb[shipper][name]': name,
                    'awb[shipper][phone]': phone,
                    'awb[shipper][email]': $('#shipper_email').val().trim(),
                    'awb[shipper][address]': address,
                    'awb[shipper][province]': province,
                    'awb[shipper][city]': city,
                    'awb[shipper][postcode]': postcode
                };

                $.ajax({
                    url: aw_wizard.ajax_url,
                    type: 'POST',
                    data: formData,
                    success: function(response) {
                        if (response.success) {
                            // Redirect to dashboard
                            window.location.href = redirectUrl;
                        } else {
                            $btn.prop('disabled', false);
                            $btn.find('.spinner').replaceWith('<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>');
                            showError(response.data.message || '<?php echo esc_js(__('Gagal menyimpan', 'agenwebsite-shipping')); ?>', null);
                        }
                    },
                    error: function() {
                        $btn.prop('disabled', false);
                        $btn.find('.spinner').replaceWith('<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>');
                        showError('<?php echo esc_js(__('Terjadi kesalahan. Silakan coba lagi.', 'agenwebsite-shipping')); ?>', null);
                    }
                });
            });
        }

        // Wait for jQuery to be available
        function waitForJQuery() {
            if (typeof jQuery !== 'undefined') {
                jQuery(document).ready(function($) {
                    initAnalysisResult($);
                });
            } else {
                setTimeout(waitForJQuery, 50);
            }
        }

        waitForJQuery();
    })();
</script>
