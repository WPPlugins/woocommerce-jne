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

$settings = get_option('aw_shipping_settings', array());
$cod_fee = isset($settings['cod_fee']) ? $settings['cod_fee'] : array();

// Defaults
$enabled = isset($cod_fee['enabled']) && $cod_fee['enabled'] === 'yes' ? 'yes' : 'no';
$fee_type = isset($cod_fee['fee_type']) ? $cod_fee['fee_type'] : 'fixed';
$apply_to_shipping = isset($cod_fee['apply_to_shipping']) && $cod_fee['apply_to_shipping'] === 'yes' ? 'yes' : 'no';
$label = isset($cod_fee['label']) ? $cod_fee['label'] : 'Biaya COD';
$rounding = isset($cod_fee['rounding']) ? intval($cod_fee['rounding']) : 500;
$courier_fees = isset($cod_fee['courier_fees']) ? $cod_fee['courier_fees'] : array();

// Load couriers from data helper
$couriers = aw_shipping_data('couriers');
if (!is_array($couriers)) {
    $couriers = array();
}
?>

<?php
$wc_cod_settings = get_option('woocommerce_cod_settings', []);
$wc_cod_enabled = ($wc_cod_settings['enabled'] ?? 'no') === 'yes';
?>

<?php if (!$disabled_section && $enabled === 'yes' && !$wc_cod_enabled) : ?>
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
                <h3>🚀 Fitur Biaya COD - Eksklusif PRO</h3>
                <?php if (aw_shipping_is_lite_license()) : ?>
                <p>Anda menggunakan <strong>Paket Lite</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses fitur Biaya COD dan tambahkan biaya tambahan COD per kurir!</p>
                <?php else : ?>
                <p>Anda menggunakan <strong>Versi Gratis</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses fitur Biaya COD dan tambahkan biaya tambahan COD per kurir!</p>
                <?php endif; ?>
                <div class="aw-premium-features">
                    <span class="feature-item">💰 Biaya COD Per Kurir</span>
                    <span class="feature-item">📊 Biaya Tetap & Persentase</span>
                    <span class="feature-item">🔄 Pembulatan Otomatis</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=cod-fee" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <p class="aw-upgrade-note">Free trial 14 hari</p>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="<?php echo $disabled_section ? 'overlay-disabled-section' : ''; ?>">
<form action="" method="POST">
    <table class="form-table">
        <tbody>
            <!-- Section Title -->
            <tr class="wrap-cod_fee_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3 for="agenwebsite_shipping[cod_fee_title]">
                            <span class="dashicons dashicons-money-alt"></span>
                            Pengaturan Biaya COD
                        </h3>
                        <p class="section-description">Tambahkan biaya tambahan ketika pelanggan memilih pembayaran Cash on Delivery (COD)</p>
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

        </tbody>
    </table>

    <input type="hidden" name="page" value="agenwebsite_shipping">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="tab" value="cod_fee">
    <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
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
});
</script>
