<?php
/**
 * License selection step template
 *
 * @package AgenWebsite_Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

// Detect existing license so the previously chosen tier is highlighted
// and the existing-license input is pre-filled when re-running the wizard.
$current_options = aw_shipping_options();
$existing_validation = aw_shipping_validate_get_license();
$existing_license_type = is_array($existing_validation) ? ($existing_validation['type'] ?? '') : '';
$existing_license_code = $current_options['license'] ?? '';

$is_current_free  = ($existing_license_type === 'free');
$is_current_lite  = ($existing_license_type === 'lite');
$is_current_pro   = in_array($existing_license_type, ['paid', 'premium', 'pro'], true);
$is_current_trial = ($existing_license_type === 'trial');
$current_label    = esc_html__('Paket Anda Saat Ini', 'agenwebsite-shipping');

// PRO trial: one click once a Free key is active. A store without a key starts with the
// Free key (the trial needs it to authenticate), then gets the button in the plugin.
$can_one_click_trial = function_exists('aw_shipping_pro_trial_eligible') && aw_shipping_pro_trial_eligible();
$needs_free_first    = ($existing_license_code === '');
?>

<div class="aw-wizard-step aw-wizard-license-selection">
    <h2><?php esc_html_e('Pilih Paket Terbaik untuk Bisnis Anda', 'agenwebsite-shipping'); ?></h2>
    <p class="aw-wizard-description">
        <?php esc_html_e('Tingkatkan penjualan dengan sistem pengiriman terlengkap di Indonesia. Pilih paket sesuai kebutuhan toko Anda!', 'agenwebsite-shipping'); ?>
    </p>

    <div class="aw-wizard-license-options aw-wizard-license-options-3col">

        <!-- FREE -->
        <div class="aw-wizard-license-card<?php echo $is_current_free ? ' current' : ''; ?>">
            <?php if ($is_current_free) : ?>
                <div class="aw-wizard-license-badge aw-wizard-current-badge"><?php echo $current_label; ?></div>
            <?php endif; ?>
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Gratis', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 0', 'agenwebsite-shipping'); ?></span>
                    <span class="period"><?php esc_html_e('/selamanya', 'agenwebsite-shipping'); ?></span>
                </p>
                <p class="aw-wizard-license-tagline"><?php esc_html_e('Untuk toko baru yang ingin mulai', 'agenwebsite-shipping'); ?></p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('1 Kurir domestik', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Tampilan ongkir flat', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Perhitungan berat otomatis', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Fulfillment (admin fee 10%)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Tracking & cek ongkir', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Asuransi & customize checkout', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Kurir instant & internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Diskon ongkir', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-outline aw-select-license" data-license-type="free">
                    <?php echo $is_current_free ? $current_label : esc_html__('Mulai Gratis', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <!-- LITE -->
        <div class="aw-wizard-license-card<?php echo $is_current_lite ? ' current' : ''; ?>">
            <?php if ($is_current_lite) : ?>
                <div class="aw-wizard-license-badge aw-wizard-current-badge"><?php echo $current_label; ?></div>
            <?php endif; ?>
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('Lite', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 100.000', 'agenwebsite-shipping'); ?></span>
                    <span class="period"><?php esc_html_e('/tahun', 'agenwebsite-shipping'); ?></span>
                </p>
                <p class="aw-wizard-license-tagline"><?php esc_html_e('Untuk toko yang butuh fitur lebih', 'agenwebsite-shipping'); ?></p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('1 Kurir domestik', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Semua mode tampilan ongkir', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Customize checkout', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Asuransi pengiriman', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Cek ongkir & tracking paket', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Fulfillment (tanpa admin fee)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Kurir instant & internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-limited">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        <?php esc_html_e('Diskon ongkir & tarif custom', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-secondary aw-select-license" data-license-type="paid">
                    <?php echo $is_current_lite ? $current_label : esc_html__('Pilih Paket Lite', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <!-- PRO (recommended) -->
        <div class="aw-wizard-license-card featured<?php echo ($is_current_pro || $is_current_trial) ? ' current' : ''; ?>">
            <div class="aw-wizard-license-badge">
                <?php echo ($is_current_pro || $is_current_trial) ? $current_label : esc_html__('BEST VALUE', 'agenwebsite-shipping'); ?>
            </div>
            <div class="aw-wizard-license-header">
                <h3><?php esc_html_e('PRO', 'agenwebsite-shipping'); ?></h3>
                <p class="aw-wizard-license-price">
                    <span class="amount"><?php esc_html_e('Rp 279.000', 'agenwebsite-shipping'); ?></span>
                    <span class="period"><?php esc_html_e('/tahun', 'agenwebsite-shipping'); ?></span>
                </p>
                <p class="aw-wizard-license-tagline"><?php esc_html_e('Untuk toko serius yang ingin scale', 'agenwebsite-shipping'); ?></p>
            </div>
            <div class="aw-wizard-license-features">
                <ul>
                    <li class="aw-wizard-feature-highlight">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <strong><?php esc_html_e('Unlimited kurir domestik', 'agenwebsite-shipping'); ?></strong>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Kurir instant (GoSend, Paxel)', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Pengiriman internasional', 'agenwebsite-shipping'); ?>
                    </li>
                    <li class="aw-wizard-feature-highlight">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <strong><?php esc_html_e('Diskon ongkir eksklusif', 'agenwebsite-shipping'); ?></strong>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Subsidi ongkir & tarif custom', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Biaya COD per kurir', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Semua fitur Lite included', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e('Support premium 1 tahun', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
            <div class="aw-wizard-license-action">
                <button type="button" class="aw-button aw-button-primary aw-select-license" data-license-type="paid">
                    <?php echo $is_current_pro ? $current_label : esc_html__('Pilih Paket PRO', 'agenwebsite-shipping'); ?>
                </button>
                <?php if ($can_one_click_trial) : ?>
                <div class="aw-wizard-trial-link">
                    <span><?php esc_html_e('atau', 'agenwebsite-shipping'); ?></span>
                    <?php aw_shipping_pro_trial_cta('wizard', 'wizard'); ?>
                </div>
                <?php elseif ($needs_free_first) : ?>
                <div class="aw-wizard-trial-link">
                    <span><?php esc_html_e('atau', 'agenwebsite-shipping'); ?></span>
                    <button type="button" class="aw-button aw-button-trial aw-select-license" data-license-type="free">
                        <?php esc_html_e('Coba PRO 14 Hari Gratis', 'agenwebsite-shipping'); ?>
                    </button>
                    <span class="aw-trial-note"><?php esc_html_e('Aktifkan lisensi Free dulu, lalu trial PRO cukup 1 klik dari plugin. Tanpa kartu, tanpa tagihan otomatis.', 'agenwebsite-shipping'); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- Feature Comparison Table -->
    <div class="aw-wizard-comparison-table">
        <h3><?php esc_html_e('Perbandingan Fitur Lengkap', 'agenwebsite-shipping'); ?></h3>
        <table>
            <thead>
                <tr>
                    <th><?php esc_html_e('Fitur', 'agenwebsite-shipping'); ?></th>
                    <th><?php esc_html_e('Gratis', 'agenwebsite-shipping'); ?></th>
                    <th><?php esc_html_e('Lite', 'agenwebsite-shipping'); ?></th>
                    <th class="aw-comparison-highlight"><?php esc_html_e('PRO', 'agenwebsite-shipping'); ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?php esc_html_e('Jumlah kurir', 'agenwebsite-shipping'); ?></td>
                    <td><?php esc_html_e('1 kurir', 'agenwebsite-shipping'); ?></td>
                    <td><?php esc_html_e('1 kurir', 'agenwebsite-shipping'); ?></td>
                    <td class="aw-comparison-highlight"><strong><?php esc_html_e('Unlimited', 'agenwebsite-shipping'); ?></strong></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Admin fee fulfillment', 'agenwebsite-shipping'); ?></td>
                    <td><?php esc_html_e('10%', 'agenwebsite-shipping'); ?></td>
                    <td><strong><?php esc_html_e('0%', 'agenwebsite-shipping'); ?></strong></td>
                    <td class="aw-comparison-highlight"><strong><?php esc_html_e('0%', 'agenwebsite-shipping'); ?></strong></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Diskon ongkir', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Mode tampilan ongkir', 'agenwebsite-shipping'); ?></td>
                    <td><?php esc_html_e('Flat saja', 'agenwebsite-shipping'); ?></td>
                    <td><strong><?php esc_html_e('Semua', 'agenwebsite-shipping'); ?></strong></td>
                    <td class="aw-comparison-highlight"><strong><?php esc_html_e('Semua', 'agenwebsite-shipping'); ?></strong></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Customize checkout', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-yes">&#10003;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Asuransi pengiriman', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-yes">&#10003;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Cek ongkir & tracking', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-yes">&#10003;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Kurir instant', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Pengiriman internasional', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Biaya COD & tarif custom', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Subsidi ongkir', 'agenwebsite-shipping'); ?></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td><span class="aw-compare-no">&#10005;</span></td>
                    <td class="aw-comparison-highlight"><span class="aw-compare-yes">&#10003;</span></td>
                </tr>
            </tbody>
        </table>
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
                               value="<?php echo esc_attr($existing_license_code); ?>"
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