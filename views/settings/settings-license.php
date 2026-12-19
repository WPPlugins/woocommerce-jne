<?php
/**
 * Admin View: License Tab
 *
 * Shows the current license status and lets the user deactivate the license.
 * Activation / re-entry of a license is handled by the setup wizard — the settings
 * page redirects there when no license is active, so the activate form below is only
 * a defensive fallback.
 *
 * Reuses the deactivation confirmation modal (#aw-license-deactivation-modal) and the
 * JS handlers in assets/js/admin.js (open modal -> set deaktivasi=yes -> submit .aw-license-form).
 */

if (!defined('ABSPATH')) {
    exit;
}

$current_options = aw_shipping_options();
$license_code    = $current_options['license'] ?? '';
$license_data    = aw_shipping_validate_get_license(); // cached array, or '' when inactive
$license_type    = aw_shipping_get_license_type();
$is_active       = !empty($license_code);

// Masked license code (keep a short prefix, hide the rest).
$mask_license = '';
if ($is_active) {
    $len  = strlen($license_code);
    $keep = ($len > 12) ? 8 : (int) max(0, $len - 4);
    $mask_license = substr($license_code, 0, $keep) . str_repeat('*', max(4, $len - $keep));
}

// Human-friendly label for the license type.
$type_labels = array(
    'free'      => 'Free',
    'lite'      => 'Lite',
    'trial'     => 'Trial',
    'pro'       => 'PRO',
    'premium'   => 'Premium',
    'exclusive' => 'Exclusive',
    'paid'      => 'Paid',
);
$type_label = $type_labels[strtolower((string) $license_type)] ?? ucfirst((string) $license_type);

// Friendly labels for the cached detail fields returned by the API.
$detail_labels = array(
    'expire date'   => 'Berlaku s/d',
    'response time' => 'Waktu Respon',
    'basis kota'    => 'Basis Kota',
    'status'        => 'Status',
);
$detail_skip = array('code', 'message', 'type', 'response_access_time', 'response access time');
?>

<div class="aw-license-tab">
    <div class="aw-license-tab-card">
        <div class="aw-license-tab-header">
            <div class="aw-license-tab-heading">
                <span class="dashicons dashicons-admin-network"></span>
                <div>
                    <h2>Lisensi AgenWebsite Shipping</h2>
                    <p>Kelola status dan aktivasi lisensi produk Anda.</p>
                </div>
            </div>
            <?php if ($is_active) : ?>
                <span class="aw-license-status aw-status-active">✓ Aktif</span>
            <?php else : ?>
                <span class="aw-license-status aw-status-inactive">⚠ Belum Aktif</span>
            <?php endif; ?>
        </div>

        <?php if ($is_active) : ?>
            <div class="aw-license-tab-body">
                <div class="aw-license-detail-grid">
                    <div class="aw-license-detail-item">
                        <span class="aw-detail-label">Tipe Lisensi</span>
                        <span class="aw-detail-value"><?php echo esc_html($type_label); ?></span>
                    </div>
                    <div class="aw-license-detail-item">
                        <span class="aw-detail-label">Kode Lisensi</span>
                        <span class="aw-detail-value aw-detail-mono"><?php echo esc_html($mask_license); ?></span>
                    </div>
                    <?php
                    if (is_array($license_data)) {
                        foreach ($license_data as $title => $value) {
                            if (is_array($value)) {
                                continue;
                            }
                            $norm = str_replace('_', ' ', $title);
                            if (in_array($norm, $detail_skip, true) || in_array($title, $detail_skip, true)) {
                                continue;
                            }

                            if ($norm === 'expire date') {
                                $value = aw_shipping_convert_date($value, 'd M Y');
                            } elseif ($norm === 'response time') {
                                $value = $value . 'ms';
                            } elseif ($norm === 'basis kota') {
                                $value = str_replace('-', ' ', $value);
                            }

                            $label = $detail_labels[$norm] ?? ucwords($norm);
                            ?>
                            <div class="aw-license-detail-item">
                                <span class="aw-detail-label"><?php echo esc_html($label); ?></span>
                                <span class="aw-detail-value"><?php echo esc_html(ucfirst((string) $value)); ?></span>
                            </div>
                            <?php
                        }
                    }
                    ?>
                </div>

                <div class="aw-license-tab-actions">
                    <form action="" method="POST" class="aw-license-form">
                        <input type="hidden" name="page" value="agenwebsite_shipping">
                        <input type="hidden" name="action" value="save">
                        <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
                        <input type="hidden" name="tab" value="license">
                        <input type="hidden" name="deaktivasi" id="aw-deactivate-input" value="">
                        <button type="button" class="aw-button aw-button-danger aw-deactivate-btn" id="aw-deactivate-license-btn">
                            <span class="dashicons dashicons-dismiss"></span>
                            Ubah Lisensi
                        </button>
                    </form>
                    <a href="https://agenwebsite.com/account?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=license-tab-account" target="_blank" class="aw-account-link">
                        Kelola akun
                        <span class="dashicons dashicons-external"></span>
                    </a>
                </div>

                <p class="aw-license-tab-note">
                    Lisensi aktif dan terkoneksi ke server AgenWebsite. Menonaktifkan lisensi akan mematikan fitur premium AgenWebsite Shipping &mdash; Anda dapat mengaktifkannya kembali kapan saja dengan kode lisensi yang sama.
                </p>
            </div>
        <?php else : ?>
            <div class="aw-license-tab-body">
                <p class="aw-license-tab-note">
                    Anda belum mengaktifkan lisensi. Masukkan kode lisensi dari halaman akun AgenWebsite untuk membuka fitur AgenWebsite Shipping.
                </p>

                <form action="" method="POST" class="aw-license-form aw-license-activate-form">
                    <input type="hidden" name="page" value="agenwebsite_shipping">
                    <input type="hidden" name="action" value="save">
                    <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
                    <input type="hidden" name="tab" value="license">
                    <input type="hidden" name="agenwebsite_shipping[origin]" value="<?php echo esc_attr($current_options['origin'] ?? ''); ?>">
                    <input type="hidden" name="agenwebsite_shipping[zipcode]" value="<?php echo esc_attr($current_options['zipcode'] ?? ''); ?>">

                    <div class="aw-license-input-wrapper">
                        <input type="text"
                               name="agenwebsite_shipping[license]"
                               class="aw-license-input"
                               autocomplete="off"
                               placeholder="Masukkan kode lisensi Anda"/>
                        <div class="aw-license-actions">
                            <button type="submit" class="aw-button aw-button-primary aw-button-small">
                                <span class="dashicons dashicons-yes-alt"></span>
                                Aktivasi
                            </button>
                        </div>
                    </div>
                </form>

                <div class="aw-license-tab-actions">
                    <a href="https://www.agenwebsite.com/products/agenwebsite-shipping?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=license-tab" target="_blank" class="aw-button aw-button-secondary aw-get-license-btn">
                        <span class="dashicons dashicons-external"></span>
                        Dapatkan Lisensi
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
