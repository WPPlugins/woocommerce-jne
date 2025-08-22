<?php
/**
 * Setup step template - combines license activation, configuration, and courier selection
 *
 * @package AgenWebsite_Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

$license_type = get_transient('aw_wizard_license_type');
$license_error = get_transient('aw_wizard_license_error');
$config_error = get_transient('aw_wizard_config_error');
$courier_error = get_transient('aw_wizard_courier_error');

// Clear errors
if ($license_error) delete_transient('aw_wizard_license_error');
if ($config_error) delete_transient('aw_wizard_config_error');
if ($courier_error) delete_transient('aw_wizard_courier_error');

// Get data
$list_origin = aw_shipping_data('origins');
$list_courier = aw_shipping_data('couriers');
$current_options = aw_shipping_options();

// Try to get default values from WooCommerce
// Set defaults
$origin = $current_options['origin'] ?? 'jakarta';
$zipcode = $current_options['zipcode'] ?? '10110';
$default_weight = $current_options['default_weight'] ?? 1;
$selected_couriers = $current_options['courier'] ?? array();
?>

<div class="aw-wizard-step aw-wizard-setup">
    <h2><?php esc_html_e('Setup & Aktivasi Plugin', 'agenwebsite-shipping'); ?></h2>
    <p class="aw-wizard-description">
        <?php esc_html_e('Lengkapi semua informasi di bawah untuk mengaktifkan AgenWebsite Shipping. Semua field wajib diisi.', 'agenwebsite-shipping'); ?>
    </p>
    
    <?php if ($license_error || $config_error || $courier_error) : ?>
        <div class="aw-wizard-notice aw-wizard-notice-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <div>
                <?php if ($license_error) : ?>
                    <strong><?php esc_html_e('Error Lisensi:', 'agenwebsite-shipping'); ?></strong> <?php echo esc_html($license_error); ?><br>
                <?php endif; ?>
                <?php if ($config_error) : ?>
                    <strong><?php esc_html_e('Error Konfigurasi:', 'agenwebsite-shipping'); ?></strong> <?php echo esc_html($config_error); ?><br>
                <?php endif; ?>
                <?php if ($courier_error) : ?>
                    <strong><?php esc_html_e('Error Kurir:', 'agenwebsite-shipping'); ?></strong> <?php echo esc_html($courier_error); ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <div class="aw-wizard-form">
        <!-- License Section -->
        <div class="aw-wizard-section">
            <h3><?php esc_html_e('1. Aktivasi Lisensi', 'agenwebsite-shipping'); ?></h3>
            
            <?php if ($license_type === 'free') : ?>
                <div class="aw-wizard-info-box">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
                    </svg>
                    <div>
                        <h4><?php esc_html_e('Lisensi Gratis', 'agenwebsite-shipping'); ?></h4>
                        <p><?php esc_html_e('Dapatkan lisensi gratis dengan mendaftar di AgenWebsite. Klik tombol di bawah, isi form pendaftaran, dan cek email untuk mendapatkan kode lisensi.', 'agenwebsite-shipping'); ?></p>
                        
                        <div class="aw-wizard-help" style="margin-bottom:16px;">
                            <p><strong><?php esc_html_e('Cara mendapatkan lisensi:', 'agenwebsite-shipping'); ?></strong></p>
                            <ol>
                                <li><?php esc_html_e('Klik link dibawah dan pilih paket di area pricing.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Klik tombol untuk melanjutkan pendaftaran/checkout di website AgenWebsite.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Setelah selesai, salin kode lisensi dari halaman akun.', 'agenwebsite-shipping'); ?> <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-howto-account" target="_blank"><?php esc_html_e('Buka halaman akun', 'agenwebsite-shipping'); ?></a></li>
                                <li><?php esc_html_e('Kembali ke wizard ini dan masukkan kode lisensi.', 'agenwebsite-shipping'); ?></li>
                            </ol>
                        </div>
                        
                        <a href="https://www.agenwebsite.com/agenwebsite-shipping-free?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-free" target="_blank" class="button button-secondary">
                            <?php esc_html_e('Dapatkan Lisensi Gratis', 'agenwebsite-shipping'); ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <line x1="10" y1="14" x2="21" y2="3"></line>
                            </svg>
                        </a>
                    </div>
                </div>
            <?php elseif ($license_type === 'trial') : ?>
                <div class="aw-wizard-info-box success">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                    <div>
                        <h4><?php esc_html_e('Trial 14 Hari', 'agenwebsite-shipping'); ?></h4>
                        <p><?php esc_html_e('Nikmati semua fitur premium selama 14 hari. Dapatkan kode trial Anda sekarang!', 'agenwebsite-shipping'); ?></p>

                        <div class="aw-wizard-help" style="margin-bottom:16px;">
                            <p><strong><?php esc_html_e('Cara mendapatkan lisensi:', 'agenwebsite-shipping'); ?></strong></p>
                            <ol>
                                <li><?php esc_html_e('Klik link dibawah dan pilih paket di area pricing.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Klik tombol untuk melanjutkan pendaftaran/checkout di website AgenWebsite.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Setelah selesai, salin kode lisensi dari halaman akun.', 'agenwebsite-shipping'); ?> <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-howto-account" target="_blank"><?php esc_html_e('Buka halaman akun', 'agenwebsite-shipping'); ?></a></li>
                                <li><?php esc_html_e('Kembali ke wizard ini dan masukkan kode lisensi.', 'agenwebsite-shipping'); ?></li>
                            </ol>
                        </div>

                        <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-trial" target="_blank" class="button button-secondary">
                            <?php esc_html_e('Dapatkan Lisensi Trial', 'agenwebsite-shipping'); ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <line x1="10" y1="14" x2="21" y2="3"></line>
                            </svg>
                        </a>

                    </div>
                </div>
            <?php elseif ($license_type === 'paid') : ?>
                <div class="aw-wizard-info-box premium">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                    </svg>
                    <div>
                        <h4><?php esc_html_e('Lisensi Premium', 'agenwebsite-shipping'); ?></h4>
                        <p><?php esc_html_e('Dapatkan akses penuh ke semua fitur dengan lisensi premium tahunan.', 'agenwebsite-shipping'); ?></p>
                       
                        <div class="aw-wizard-help" style="margin-bottom:16px;">
                            <p><strong><?php esc_html_e('Cara mendapatkan lisensi:', 'agenwebsite-shipping'); ?></strong></p>
                            <ol>
                                <li><?php esc_html_e('Klik link dibawah dan pilih paket di area pricing.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Klik tombol untuk melanjutkan pendaftaran/checkout di website AgenWebsite.', 'agenwebsite-shipping'); ?></li>
                                <li><?php esc_html_e('Setelah selesai, salin kode lisensi dari halaman akun.', 'agenwebsite-shipping'); ?> <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-howto-account" target="_blank"><?php esc_html_e('Buka halaman akun', 'agenwebsite-shipping'); ?></a></li>
                                <li><?php esc_html_e('Kembali ke wizard ini dan masukkan kode lisensi.', 'agenwebsite-shipping'); ?></li>
                            </ol>
                        </div>

                        <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-paid" target="_blank" class="button button-secondary">
                            <?php esc_html_e('Beli Lisensi', 'agenwebsite-shipping'); ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <line x1="10" y1="14" x2="21" y2="3"></line>
                            </svg>
                        </a>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="aw-wizard-form-group">
                <label for="license_key">
                    <?php esc_html_e('Kode Lisensi', 'agenwebsite-shipping'); ?>
                    <span class="required">*</span>
                </label>
                <input type="text" 
                       id="license_key" 
                       name="license_key" 
                       class="regular-text<?php echo $license_error ? ' error' : ''; ?>" 
                       placeholder="<?php esc_attr_e('Masukkan kode lisensi Anda', 'agenwebsite-shipping'); ?>"
                       autocomplete="off"
                       required>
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
        </div>
        
        <hr class="aw-wizard-separator">
        
        <!-- Configuration Section -->
        <div class="aw-wizard-section">
            <h3><?php esc_html_e('2. Konfigurasi Dasar', 'agenwebsite-shipping'); ?></h3>
            
            <div class="aw-wizard-form-group">
                <label for="origin">
                    <?php esc_html_e('Kota Asal Pengiriman', 'agenwebsite-shipping'); ?>
                    <span class="required">*</span>
                </label>
                <select name="origin" id="origin" class="aw-enhanced-select" required>
                    <?php foreach ($list_origin as $value) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($value, $origin); ?>>
                            <?php echo esc_html(ucfirst($value)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description">
                    <?php esc_html_e('Pilih kota lokasi gudang atau toko Anda berada.', 'agenwebsite-shipping'); ?>
                </p>
            </div>
            
            <div class="aw-wizard-form-group">
                <label for="zipcode">
                    <?php esc_html_e('Kode POS', 'agenwebsite-shipping'); ?>
                    <span class="required">*</span>
                </label>
                <input type="text" 
                       id="zipcode" 
                       name="zipcode" 
                       class="regular-text<?php echo $config_error ? ' error' : ''; ?>" 
                       value="<?php echo esc_attr($zipcode); ?>"
                       placeholder="<?php esc_attr_e('Contoh: 12345', 'agenwebsite-shipping'); ?>"
                       pattern="[0-9]{5}"
                       maxlength="5"
                       required>
                <p class="description">
                    <?php esc_html_e('Masukkan 5 digit kode pos lokasi pengiriman Anda.', 'agenwebsite-shipping'); ?>
                </p>
            </div>
            
            <div class="aw-wizard-form-group">
                <label for="default_weight">
                    <?php esc_html_e('Berat Default Produk (kg)', 'agenwebsite-shipping'); ?>
                </label>
                <div class="aw-wizard-input-group">
                    <input type="number" 
                           id="default_weight" 
                           name="default_weight" 
                           class="small-text" 
                           value="<?php echo esc_attr($default_weight); ?>">
                    <span class="aw-wizard-input-suffix"><?php esc_html_e('kg', 'agenwebsite-shipping'); ?></span>
                </div>
                <p class="description">
                    <?php esc_html_e('Berat yang akan digunakan jika produk tidak memiliki data berat.', 'agenwebsite-shipping'); ?>
                </p>
            </div>
        </div>
        
        <hr class="aw-wizard-separator">
        
        <!-- Courier Selection Section -->
        <div class="aw-wizard-section">
            <h3><?php esc_html_e('3. Pilih Kurir', 'agenwebsite-shipping'); ?></h3>
            
            <div class="aw-wizard-notice aw-wizard-notice-warning" id="free-license-warning" style="display: none;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
                <div>
                    <strong><?php esc_html_e('Lisensi Gratis', 'agenwebsite-shipping'); ?></strong>
                    <?php esc_html_e('Dengan lisensi gratis, Anda hanya dapat memilih 1 kurir.', 'agenwebsite-shipping'); ?>
                </div>
            </div>
            
            <div class="aw-wizard-courier-grid">
                <?php foreach ($list_courier as $courier) : 
                    $courier_id = $courier['id'];
                    $is_selected = in_array($courier_id, $selected_couriers);
                    ?>
                    <div class="aw-wizard-courier-card <?php echo $is_selected ? 'selected' : ''; ?>">
                        <label for="courier_<?php echo esc_attr($courier_id); ?>" class="aw-wizard-courier-label">
                            <input type="checkbox" 
                                   name="courier[]" 
                                   id="courier_<?php echo esc_attr($courier_id); ?>" 
                                   value="<?php echo esc_attr($courier_id); ?>"
                                   <?php checked($is_selected); ?>>
                            
                            <div class="aw-wizard-courier-content">
                                <div class="aw-wizard-courier-icon">
                                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="1" y="3" width="15" height="13"></rect>
                                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                                    </svg>
                                </div>

                                
                                <h4><?php echo esc_html($courier['title']); ?></h4>
                            </div>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <p class="description" style="margin-top: 20px;">
                <?php esc_html_e('Pilih minimal satu kurir yang akan tersedia untuk pelanggan Anda.', 'agenwebsite-shipping'); ?>
            </p>
        </div>
    </div>
    
    <div class="aw-wizard-actions">
        <button type="submit" class="button button-primary button-hero">
            <?php esc_html_e('Aktifkan Plugin', 'agenwebsite-shipping'); ?>
        </button>
    </div>
    
    <input type="hidden" name="save_step" value="1">
</div>

<style>
.aw-wizard-separator {
    margin: 40px 0;
    border: none;
    border-top: 1px solid var(--aw-border-color);
}

.aw-wizard-section {
    margin-bottom: 40px;
}

.aw-wizard-section h3 {
    font-size: 20px;
    margin: 0 0 20px;
    color: var(--aw-text-primary);
}

.aw-wizard-courier-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}
</style>