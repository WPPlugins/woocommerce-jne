<?php
/**
 * COD Fee Settings Tab
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.5
 */

if (!defined('ABSPATH')) {
    exit;
}

$disabled_section = aw_shipping_is_tab_restricted('cod_fee');
$everpro_active = function_exists('aw_shipping_is_everpro_integration_active')
    ? aw_shipping_is_everpro_integration_active()
    : function_exists('aw_everpro_integration_options');
$everpro_installed = function_exists('aw_shipping_is_everpro_integration_installed')
    ? aw_shipping_is_everpro_integration_installed()
    : false;
$cod_locked_by_everpro = !$disabled_section && !$everpro_active;

$settings = get_option('aw_shipping_settings', array());
$cod_fee = isset($settings['cod_fee']) ? $settings['cod_fee'] : array();

// Defaults
$enabled = isset($cod_fee['enabled']) && $cod_fee['enabled'] === 'yes' ? 'yes' : 'no';
$fee_type = isset($cod_fee['fee_type']) ? $cod_fee['fee_type'] : 'fixed';
$apply_to_shipping = isset($cod_fee['apply_to_shipping']) && $cod_fee['apply_to_shipping'] === 'yes' ? 'yes' : 'no';
$label = isset($cod_fee['label']) ? $cod_fee['label'] : 'Biaya COD';
$rounding = isset($cod_fee['rounding']) ? intval($cod_fee['rounding']) : 500;
$courier_fees = isset($cod_fee['courier_fees']) ? $cod_fee['courier_fees'] : array();

// Load couriers & services from data helper
$couriers = aw_shipping_data('couriers');
if (!is_array($couriers)) {
    $couriers = array();
}
$courier_titles = array();
foreach ($couriers as $c) {
    if (!empty($c['id'])) {
        $courier_titles[$c['id']] = $c['title'] ?? strtoupper($c['id']);
    }
}

$all_services = aw_shipping_data('services');
if (!is_array($all_services)) {
    $all_services = array();
}
$selected_couriers = isset($settings['courier']) && is_array($settings['courier']) ? $settings['courier'] : array();
$saved_services = isset($settings['services']) && is_array($settings['services']) ? $settings['services'] : array();
$saved_services_by_id = array();
foreach ($saved_services as $srv_row) {
    if (is_array($srv_row) && !empty($srv_row['courier_id'])) {
        $saved_services_by_id[$srv_row['courier_id']] = $srv_row;
    }
}
$saved_cod_choices = class_exists('AWShipping_COD_Services') ? AWShipping_COD_Services::saved_choices($settings) : array();
?>

<?php
$wc_cod_settings = get_option('woocommerce_cod_settings', []);
$wc_cod_enabled = ($wc_cod_settings['enabled'] ?? 'no') === 'yes';
?>

<?php if (!$disabled_section && $everpro_active && $enabled === 'yes' && !$wc_cod_enabled) : ?>
    <div class="notice notice-info" style="margin: 10px 0;">
        <p><strong>Info:</strong> Menyimpan pengaturan ini akan otomatis mengaktifkan metode pembayaran "Cash on Delivery" di WooCommerce. COD hanya akan ditampilkan saat pelanggan memilih kurir domestik atau internasional dari AgenWebsite Shipping.</p>
    </div>
<?php endif; ?>

<?php if ($disabled_section) : ?>
    <div class="aw-upgrade-banner">
        <div class="aw-upgrade-content">
            <div class="aw-upgrade-icon">
                <span class="dashicons dashicons-star-filled"></span>
            </div>
            <div class="aw-upgrade-text">
                <h3>🚀 Fitur Pengaturan COD - Eksklusif PRO</h3>
                <?php if (aw_shipping_is_lite_license()) : ?>
                <p>Anda menggunakan <strong>Paket Lite</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses Pengaturan COD: atur layanan yang boleh COD dan biaya tambahan COD per kurir!</p>
                <?php else : ?>
                <p>Anda menggunakan <strong>Versi Gratis</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses Pengaturan COD: atur layanan yang boleh COD dan biaya tambahan COD per kurir!</p>
                <?php endif; ?>
                <div class="aw-premium-features">
                    <span class="feature-item">✅ Layanan yang Boleh COD</span>
                    <span class="feature-item">💰 Biaya COD Per Kurir</span>
                    <span class="feature-item">📊 Biaya Tetap &amp; Persentase</span>
                    <span class="feature-item">🔄 Pembulatan Otomatis</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=cod-fee" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <?php if (function_exists('aw_shipping_pro_trial_cta')) { aw_shipping_pro_trial_cta('cod-fee'); } ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!$everpro_active) : ?>
    <div class="aw-upgrade-banner aw-cod-everpro-banner" role="alert">
        <div class="aw-upgrade-content">
            <div class="aw-upgrade-icon">
                <span class="dashicons dashicons-admin-plugins"></span>
            </div>
            <div class="aw-upgrade-text">
                <h3>
                    Wajib AgenWebsite Everpro Integration
                    <span class="aw-cod-everpro-status"><?php echo $everpro_installed ? 'Terpasang, Belum Aktif' : 'Belum Terpasang'; ?></span>
                </h3>
                <p>
                    <?php if ($everpro_installed) : ?>
                        Pengaturan COD hanya aktif jika plugin <strong>AgenWebsite Everpro Integration</strong> diaktifkan.
                    <?php else : ?>
                        Pengaturan COD memerlukan plugin <strong>AgenWebsite Everpro Integration</strong> terpasang dan aktif di toko Anda.
                    <?php endif; ?>
                </p>
            </div>
            <div class="aw-upgrade-action">
                <?php if ($everpro_installed) : ?>
                    <a href="<?php echo esc_url(admin_url('plugins.php?s=AgenWebsite+Everpro+Integration')); ?>" class="aw-upgrade-btn">
                        <span class="dashicons dashicons-admin-plugins"></span>
                        AKTIFKAN PLUGIN
                    </a>
                <?php else : ?>
                    <a href="https://www.agenwebsite.com/products/agenwebsite-everpro-integration/?utm_source=wp-admin&amp;utm_medium=plugin&amp;utm_campaign=aw-shipping&amp;utm_content=cod-everpro-required" target="_blank" rel="noopener noreferrer" class="aw-upgrade-btn">
                        <span class="dashicons dashicons-external"></span>
                        DAPATKAN EVERPRO INTEGRATION
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="<?php echo $disabled_section ? 'overlay-disabled-section' : ($cod_locked_by_everpro ? 'overlay-disabled-section overlay-disabled-everpro' : ''); ?>">
<form action="" method="POST">
    <table class="form-table">
        <tbody>
            <!-- Section Title -->
            <tr class="wrap-cod_fee_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3 for="agenwebsite_shipping[cod_fee_title]">
                            <span class="dashicons dashicons-money-alt"></span>
                            Pengaturan COD
                        </h3>
                        <p class="section-description">Atur layanan kurir yang boleh COD dan biaya tambahan ketika pelanggan memilih pembayaran Cash on Delivery (COD)</p>
                    </div>
                </th>
            </tr>

            <!-- Enable COD Fee -->
            <tr class="wrap-cod_fee_enabled">
                <th scope="row">
                    <label for="agenwebsite_shipping[cod_fee][enabled]">
                        Aktifkan Biaya COD
                    </label>
                </th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[cod_fee][enabled]" value="no">
                    <input name="agenwebsite_shipping[cod_fee][enabled]" type="checkbox" id="cod_fee_enabled" value="yes" <?php checked($enabled, 'yes'); ?>>
                    <label for="cod_fee_enabled">
                        <span class="description">Aktifkan biaya tambahan untuk pembayaran COD.</span>
                    </label>
                    <p class="field-description">Ketika diaktifkan, pelanggan yang memilih metode pembayaran COD akan dikenakan biaya tambahan sesuai konfigurasi di bawah.</p>
                    <p class="field-description" style="margin-top: 8px;">
                        <?php if ($wc_cod_enabled) : ?>
                            <span style="color: #46b450;"><span class="dashicons dashicons-yes-alt" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span> WooCommerce COD aktif</span> —
                        <?php else : ?>
                            <span style="color: #d63638;"><span class="dashicons dashicons-warning" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span> WooCommerce COD belum aktif</span> —
                        <?php endif; ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&path=%2Foffline%2Fcod&from=WCADMIN_PAYMENT_SETTINGS')); ?>" target="_blank">Kelola pengaturan COD WooCommerce <span class="dashicons dashicons-external" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span></a>
                    </p>
                </td>
            </tr>

            <!-- Fee Type -->
            <tr class="wrap-cod_fee_type">
                <th scope="row">
                    <label for="agenwebsite_shipping[cod_fee][fee_type]">
                        Jenis Biaya
                    </label>
                </th>
                <td colspan="2">
                    <select name="agenwebsite_shipping[cod_fee][fee_type]" id="cod_fee_type" style="min-width: 300px;">
                        <option value="fixed" <?php selected($fee_type, 'fixed'); ?>>
                            Biaya Tetap (Rp)
                        </option>
                        <option value="percentage" <?php selected($fee_type, 'percentage'); ?>>
                            Persentase (%)
                        </option>
                    </select>
                    <p class="field-description">Pilih jenis biaya COD yang akan diterapkan: biaya tetap dalam Rupiah atau persentase dari total pesanan.</p>
                </td>
            </tr>

            <!-- Apply to Shipping (percentage only) -->
            <tr class="wrap-cod_fee_apply_to_shipping cod-fee-percentage-option" style="<?php echo $fee_type !== 'percentage' ? 'display:none;' : ''; ?>">
                <th scope="row">
                    <label for="agenwebsite_shipping[cod_fee][apply_to_shipping]">
                        Perhitungan Persentase
                    </label>
                </th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[cod_fee][apply_to_shipping]" value="no">
                    <input name="agenwebsite_shipping[cod_fee][apply_to_shipping]" type="checkbox" id="cod_fee_apply_to_shipping" value="yes" <?php checked($apply_to_shipping, 'yes'); ?>>
                    <label for="cod_fee_apply_to_shipping">
                        <span class="description">Sertakan ongkos kirim dalam perhitungan persentase.</span>
                    </label>
                    <p class="field-description">Jika dicentang, biaya persentase dihitung dari <strong>(Total Pesanan + Ongkos Kirim)</strong>. Jika tidak, hanya dari Total Pesanan saja.</p>
                </td>
            </tr>

            <!-- Rounding -->
            <tr class="wrap-cod_fee_rounding">
                <th scope="row">
                    <label for="agenwebsite_shipping[cod_fee][rounding]">
                        Pembulatan
                    </label>
                </th>
                <td colspan="2">
                    <input type="number" name="agenwebsite_shipping[cod_fee][rounding]" id="cod_fee_rounding" value="<?php echo esc_attr($rounding); ?>" min="0" step="1" class="regular-text" style="width: 120px;" autocomplete="off">
                    <p class="field-description">Biaya COD akan dibulatkan ke atas ke kelipatan nilai ini. Contoh: jika diisi <strong>500</strong>, maka Rp 3.250 menjadi Rp 3.500. Isi <strong>0</strong> untuk menonaktifkan pembulatan.</p>
                </td>
            </tr>

            <!-- Courier Fees Section Title -->
            <tr class="wrap-cod_fee_courier_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-car"></span>
                            Biaya COD per Kurir
                        </h3>
                        <p class="section-description">Atur biaya COD untuk setiap kurir. Biaya akan diterapkan berdasarkan kurir yang dipilih pelanggan saat checkout.</p>
                    </div>
                </th>
            </tr>

            <!-- Courier Fees Table -->
            <tr class="wrap-cod_fee_courier_fees">
                <td colspan="3" style="padding: 0 10px;">
                    <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
                        <thead>
                            <tr>
                                <th style="width: 40%;">Kurir</th>
                                <th style="width: 30%;">
                                    <span class="cod-fee-amount-label">Jumlah Biaya (<span class="fee-type-unit"><?php echo $fee_type === 'percentage' ? '%' : 'Rp'; ?></span>)</span>
                                </th>
                                <th style="width: 30%;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($couriers)) : ?>
                                <?php foreach ($couriers as $courier) :
                                    $courier_id = $courier['id'];
                                    $courier_title = $courier['title'];
                                    $courier_fee = isset($courier_fees[$courier_id]) ? $courier_fees[$courier_id] : 0;
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html($courier_title); ?></strong>
                                        <code style="margin-left: 5px; font-size: 11px;"><?php echo esc_html($courier_id); ?></code>
                                    </td>
                                    <td>
                                        <input type="number"
                                               name="agenwebsite_shipping[cod_fee][courier_fees][<?php echo esc_attr($courier_id); ?>]"
                                               id="cod_fee_courier_<?php echo esc_attr($courier_id); ?>"
                                               value="<?php echo esc_attr($courier_fee); ?>"
                                               min="0"
                                               step="0.1"
                                               class="regular-text courier-fee-input"
                                               style="width: 120px;"
                                               autocomplete="off">
                                    </td>
                                    <td>
                                        <?php if ($courier_fee > 0) : ?>
                                            <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                            <span style="color: #46b450;">Aktif</span>
                                        <?php else : ?>
                                            <span class="dashicons dashicons-minus" style="color: #999;"></span>
                                            <span style="color: #999;">Tidak ada biaya</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr>
                                    <td colspan="3">Tidak ada data kurir ditemukan.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <p class="field-description" style="margin-top: 10px;">
                        Masukkan nilai tanpa simbol. Contoh: <strong>3</strong> untuk 3% atau <strong>5000</strong> untuk Rp 5.000.<br>
                        Kosongkan atau isi <strong>0</strong> jika tidak ingin mengenakan biaya COD untuk kurir tersebut.
                    </p>
                </td>
            </tr>

            <!-- Fee Label -->
            <tr class="wrap-cod_fee_label">
                <th scope="row">
                    <label for="agenwebsite_shipping[cod_fee][label]">
                        Label Biaya
                    </label>
                </th>
                <td colspan="2">
                    <input type="text" name="agenwebsite_shipping[cod_fee][label]" id="cod_fee_label" value="<?php echo esc_attr($label); ?>" class="regular-text" autocomplete="off">
                    <p class="field-description">Label yang ditampilkan di halaman checkout untuk biaya COD. Contoh: "Biaya COD", "Biaya Layanan COD".</p>
                </td>
            </tr>

            <!-- Allowed COD Services Section Title -->
            <tr class="wrap-cod_allowed_services_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-yes-alt"></span>
                            Layanan yang Boleh COD
                        </h3>
                        <p class="section-description">Pilih layanan kurir yang ditampilkan di checkout saat pembeli memilih metode pembayaran COD.</p>
                    </div>
                </th>
            </tr>

            <!-- Allowed COD Services Table -->
            <tr class="wrap-cod_allowed_services">
                <td colspan="3" style="padding: 0 10px;">
                    <table class="wp-list-table widefat fixed striped" style="margin-top: 10px;">
                        <thead>
                            <tr>
                                <th style="width: 24%;">Kurir</th>
                                <th style="width: 36%;">Layanan Pengiriman</th>
                                <th style="width: 16%; text-align: center;">Boleh COD <?php echo aw_shipping_help_tip('Saat pembeli memilih pembayaran COD, hanya layanan yang dicentang di sini yang ditampilkan di checkout.'); ?></th>
                                <th style="width: 24%;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $rendered_cod_services = 0;
                            if (!empty($selected_couriers)) :
                                foreach ($all_services as $service) :
                                    if (!in_array($service['courier'], $selected_couriers, true)) {
                                        continue;
                                    }
                                    $rendered_cod_services++;
                                    $service_id = $service['courier_id'];
                                    $service_id_key = strtolower(trim((string) $service_id));
                                    $opt_srv = $saved_services_by_id[$service_id] ?? array();
                                    $service_name = isset($opt_srv['name']) && $opt_srv['name'] !== '' ? $opt_srv['name'] : $service['name'];
                                    $service_enabled = isset($opt_srv['enable']) ? ((string) $opt_srv['enable'] === '1') : !empty($service['enable']);
                                    $courier_label = $courier_titles[$service['courier']] ?? strtoupper($service['courier']);
                                    $service_cod = array_key_exists($service_id_key, $saved_cod_choices)
                                        ? (bool) $saved_cod_choices[$service_id_key]
                                        : (class_exists('AWShipping_COD_Services') ? AWShipping_COD_Services::default_allowed($service_id, $service['courier']) : true);
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo esc_html($courier_label); ?></strong>
                                        </td>
                                        <td>
                                            <?php echo esc_html($service_name); ?>
                                            <code style="margin-left: 5px; font-size: 11px;"><?php echo esc_html($service_id); ?></code>
                                            <?php if (!$service_enabled) : ?>
                                                <span style="margin-left: 6px; font-size: 11px; color: #787c82; background: #f0f0f1; padding: 1px 6px; border-radius: 3px;">Nonaktif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <input type="hidden" name="agenwebsite_shipping[cod_fee][allowed_services][<?php echo esc_attr($service_id); ?>]" value="0">
                                            <input type="checkbox"
                                                   class="cod-service-checkbox"
                                                   name="agenwebsite_shipping[cod_fee][allowed_services][<?php echo esc_attr($service_id); ?>]"
                                                   id="cod_service_<?php echo esc_attr($service_id); ?>"
                                                   value="1"
                                                   <?php checked($service_cod, true); ?>
                                                   title="Boleh COD">
                                        </td>
                                        <td>
                                            <?php if ($service_cod) : ?>
                                                <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                                <span style="color: #46b450;">Boleh COD</span>
                                            <?php else : ?>
                                                <span class="dashicons dashicons-minus" style="color: #999;"></span>
                                                <span style="color: #999;">Tidak COD</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach;
                            endif;

                            if ($rendered_cod_services === 0) : ?>
                                <tr>
                                    <td colspan="4" style="padding: 16px; text-align: center;">
                                        Belum ada kurir yang dipilih. Silakan pilih kurir terlebih dahulu di
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=general')); ?>">Pengaturan Umum</a>.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <p class="field-description" style="margin-top: 10px;">
                        <strong>Layanan yang boleh COD:</strong> saat pembeli memilih pembayaran COD, checkout hanya menampilkan layanan yang dicentang di atas. Untuk metode pembayaran lain semua layanan aktif tetap tampil.<br>
                        Centang awal hanya mengaktifkan layanan yang terkonfirmasi bisa COD di Everpro (JNE REG/JTR, J&amp;T EZ, J&amp;T Cargo Fast Track, AnterAja Regular, Lion REGPACK, SiCepat Regular, SPX Standard/Hemat, ID Express, SAP). TIKI, Pos Indonesia, Paxel, Sentral Cargo, kurir instan, dan layanan ekspres lain otomatis tidak dicentang.
                    </p>
                </td>
            </tr>

        </tbody>
    </table>

    <input type="hidden" name="page" value="agenwebsite_shipping">
    <input type="hidden" name="action" value="save">
    <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
    <input type="hidden" name="tab" value="cod_fee">
    <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes" <?php echo ($disabled_section || !$everpro_active) ? 'disabled="disabled"' : ''; ?>>
</form>
</div>

<script type="text/javascript">
jQuery(document).ready(function($) {
    // Toggle percentage option visibility and update unit labels
    $('#cod_fee_type').on('change', function() {
        var feeType = $(this).val();
        if (feeType === 'percentage') {
            $('.cod-fee-percentage-option').show();
            $('.fee-type-unit').text('%');
        } else {
            $('.cod-fee-percentage-option').hide();
            $('.fee-type-unit').text('Rp');
        }
    });

    // Update status indicator when fee value changes
    $('.courier-fee-input').on('input', function() {
        var $row = $(this).closest('tr');
        var $statusCell = $row.find('td:last');
        var value = parseFloat($(this).val()) || 0;

        if (value > 0) {
            $statusCell.html('<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span> <span style="color: #46b450;">Aktif</span>');
        } else {
            $statusCell.html('<span class="dashicons dashicons-minus" style="color: #999;"></span> <span style="color: #999;">Tidak ada biaya</span>');
        }
    });

    // Update status indicator when Boleh COD checkbox changes
    $('.cod-service-checkbox').on('change', function() {
        var $row = $(this).closest('tr');
        var $statusCell = $row.find('td:last');
        if ($(this).is(':checked')) {
            $statusCell.html('<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span> <span style="color: #46b450;">Boleh COD</span>');
        } else {
            $statusCell.html('<span class="dashicons dashicons-minus" style="color: #999;"></span> <span style="color: #999;">Tidak COD</span>');
        }
    });
});
</script>
