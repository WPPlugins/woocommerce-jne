<?php
/**
 * Custom Tariff Settings View
 */
if (!defined('ABSPATH')) {
    exit;
}

$validation = aw_shipping_validate_get_license();
$type_license = $validation['type'] ?? '';
$disabled_section = aw_shipping_is_tab_restricted('custom_tarif');

// Get custom tariff instance
$custom_tariff = new AWShipping_Custom_Tariff();
$tariffs = $custom_tariff->get_all_tariffs();
$provinces = $custom_tariff->get_provinces();

// Handle form submission for deletion
$message = '';
$message_type = '';

if (isset($_POST['action'])) {
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'aw_custom_tariff_nonce')) {
        $message = 'Keamanan nonce gagal. Silakan coba lagi.';
        $message_type = 'error';
    } else {
        if ($_POST['action'] == 'delete' && isset($_POST['tariff_id'])) {
            if ($custom_tariff->delete_tariff($_POST['tariff_id'])) {
                $message = 'Tarif berhasil dihapus.';
                $message_type = 'success';
                $tariffs = $custom_tariff->get_all_tariffs(); // Refresh list
            } else {
                $message = 'Gagal menghapus tarif.';
                $message_type = 'error';
            }
        }
    }
}
?>

<?php if ($disabled_section) : ?>
    <div class="aw-upgrade-banner">
        <div class="aw-upgrade-content">
            <div class="aw-upgrade-icon">
                <span class="dashicons dashicons-star-filled"></span>
            </div>
            <div class="aw-upgrade-text">
                <h3>🚀 Fitur Custom Tarif - Eksklusif PRO</h3>
                <p>Anda menggunakan <strong>Versi Gratis</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses fitur Custom Tarif dan atur tarif pengiriman khusus sesuai kebutuhan bisnis Anda!</p>
                <div class="aw-premium-features">
                    <span class="feature-item">🎯 Tarif Per Provinsi</span>
                    <span class="feature-item">🏙️ Tarif Per Kota</span>
                    <span class="feature-item">📍 Tarif Per Kecamatan</span>
                    <span class="feature-item">💰 Multiple Layanan</span>
                    <span class="feature-item">⚡ Prioritas Otomatis</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=custom-tariff" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <?php if (function_exists('aw_shipping_pro_trial_cta')) { aw_shipping_pro_trial_cta('custom-tariff'); } ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="aw-custom-tariff-container <?php echo $disabled_section ? 'overlay-disabled-section' : ''; ?>">
    
    <?php if ($message) : ?>
        <div class="notice notice-<?php echo $message_type; ?> is-dismissible">
            <p><?php echo $message; ?></p>
        </div>
    <?php endif; ?>

    <!-- Header Section -->
    <div class="aw-section-header">
        <h2>
            <span class="dashicons dashicons-admin-tools"></span>
            Pengaturan Custom Tarif
        </h2>
        <p>Atur tarif pengiriman khusus berdasarkan provinsi, kota, dan kecamatan tujuan.</p>
    </div>

    <!-- Add New Tariff Button -->
    <div class="aw-action-bar">
        <button type="button" class="aw-button aw-button-primary aw-button-hero" id="add-new-tariff">
            <span class="dashicons dashicons-plus-alt"></span>
            Tambah Tarif Baru
        </button>
    </div>

    <!-- Tariffs List Table -->
    <table class="wp-list-table widefat fixed striped" id="tariff-table">
        <thead>
            <tr>
                <th width="30%">Lokasi Tujuan</th>
                <th width="20%">Produk</th>
                <th width="35%">Layanan Pengiriman</th>
                <th width="15%">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($tariffs)) : ?>
                <tr class="empty-state">
                    <td colspan="4" style="text-align: center; padding: 20px;">
                        <p style="color: #666;">Belum ada custom tarif. Klik tombol "Tambah Tarif Baru" untuk membuat tarif pertama Anda.</p>
                    </td>
                </tr>
            <?php else : ?>
                <?php foreach ($tariffs as $tariff) : ?>
                    <tr class="tariff-row" data-id="<?php echo $tariff['id']; ?>" data-name="<?php echo esc_attr($tariff['name']); ?>">
                        <td>
                            <div class="location-info">
                                <div class="location-province">
                                    <strong>Provinsi:</strong> <?php echo !empty($tariff['province']) ? esc_html($tariff['province']) : '<em>Semua Provinsi</em>'; ?>
                                </div>
                                <div class="location-city">
                                    <strong>Kota:</strong> <?php echo !empty($tariff['city']) ? esc_html($tariff['city']) : '<em>Semua Kota</em>'; ?>
                                </div>
                                <div class="location-district">
                                    <strong>Kecamatan:</strong>
                                    <?php
                                    if (!empty($tariff['district']) && is_array($tariff['district'])) {
                                        echo esc_html(implode(', ', $tariff['district']));
                                    } elseif (!empty($tariff['district'])) {
                                        echo esc_html($tariff['district']);
                                    } else {
                                        echo '<em>Semua Kecamatan</em>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="products-info">
                                <?php
                                if (!empty($tariff['products']) && is_array($tariff['products'])) {
                                    $product_names = array();
                                    $total_products = count($tariff['products']);
                                    $display_limit = 3;
                                    $displayed = 0;

                                    foreach ($tariff['products'] as $product_id) {
                                        if ($displayed >= $display_limit) break;
                                        $product = wc_get_product($product_id);
                                        if ($product) {
                                            $product_names[] = esc_html($product->get_name());
                                            $displayed++;
                                        }
                                    }

                                    if (!empty($product_names)) {
                                        echo '<ul style="margin: 0; padding-left: 15px;">';
                                        foreach ($product_names as $name) {
                                            echo '<li style="margin-bottom: 2px;">' . $name . '</li>';
                                        }
                                        echo '</ul>';

                                        if ($total_products > $display_limit) {
                                            echo '<small style="color: #666; margin-top: 5px; display: block;">+' . ($total_products - $display_limit) . ' lainnya</small>';
                                        }
                                    } else {
                                        echo '<em style="color: #666;">Semua Produk</em>';
                                    }
                                } else {
                                    echo '<em style="color: #666;">Semua Produk</em>';
                                }
                                ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($tariff['shipping_cost'])) : ?>
                                <?php if (!empty($tariff['weight_multiplier']) && $tariff['weight_multiplier'] == 1) : ?>
                                    <div style="margin-bottom: 5px; color: #0073aa; font-size: 12px;">
                                        <span class="dashicons dashicons-yes-alt" style="font-size: 14px; vertical-align: middle;"></span>
                                        <em>Hitung per Kg</em>
                                    </div>
                                <?php endif; ?>
                                <ul style="margin: 0; padding-left: 20px;">
                                    <?php foreach ($tariff['shipping_cost'] as $service) : ?>
                                        <li>
                                            <?php echo esc_html($service['name']); ?>:
                                            <?php if (floatval($service['cost'] ?? 0) == 0) : ?>
                                                <strong style="color: #46b450;">Gratis</strong>
                                            <?php else : ?>
                                                <strong>Rp <?php echo number_format($service['cost'], 0, ',', '.'); ?></strong>
                                                <?php if (!empty($tariff['weight_multiplier']) && $tariff['weight_multiplier'] == 1) : ?>
                                                    <small>/kg</small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button type="button" class="aw-button aw-button-small edit-tariff" data-id="<?php echo $tariff['id']; ?>">
                                <span class="dashicons dashicons-edit"></span>
                            </button>
                            <button type="button" class="aw-button aw-button-small toggle-status <?php echo $tariff['status'] == 1 ? 'aw-button-success' : 'aw-button-secondary'; ?>" data-id="<?php echo $tariff['id']; ?>" data-status="<?php echo $tariff['status']; ?>">
                                <?php if ($tariff['status'] == 1) : ?>
                                    <span class="dashicons dashicons-yes"></span>
                                <?php else : ?>
                                    <span class="dashicons dashicons-no"></span>
                                <?php endif; ?>
                            </button>
                            <form method="post" style="display: inline-block;" onsubmit="return confirm('Apakah Anda yakin ingin menghapus tarif ini?');">
                                <?php wp_nonce_field('aw_custom_tariff_nonce'); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="tariff_id" value="<?php echo $tariff['id']; ?>">
                                <button type="submit" class="aw-button aw-button-small aw-button-icon aw-button-danger">
                                    <span class="dashicons dashicons-trash"></span>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<style>
.aw-custom-tariff-container {
    background: #fff;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.aw-section-header {
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}

.aw-section-header h2 {
    font-size: 24px;
    margin: 0 0 5px 0;
    color: #23282d;
}

.aw-section-header .dashicons {
    font-size: 28px;
    width: 28px;
    height: 28px;
    margin-right: 10px;
    vertical-align: middle;
}

.aw-action-bar {
    margin-bottom: 20px;
}

.overlay-disabled-section {
    position: relative;
    pointer-events: none;
    opacity: 0.6;
}

/* Inline editing styles */
.editing-row {
    background-color: #f0f8ff !important;
}

.editing-row input[type="text"],
.editing-row input[type="number"],
.editing-row select {
    width: 100%;
    padding: 5px;
    border: 1px solid #ddd;
    border-radius: 3px;
}

.editing-row .form-control {
    width: 100%;
    max-width: 100%;
}

.shipping-services {
    margin-bottom: 10px;
}

.service-row {
    display: flex;
    gap: 5px;
    margin-bottom: 5px;
    align-items: center;
}

.service-row input.service-name {
    flex: 1;
    min-width: 80px;
}

.service-row input.service-cost {
    width: 80px;
}

.add-shipping-service {
    margin-top: 5px;
}

/* Service row button alignment */
.service-row .aw-button-icon {
    flex-shrink: 0;
    margin-left: 4px;
}

/* Action buttons spacing */
.tariff-row td:last-child {
    white-space: nowrap;
}

.tariff-row td:last-child button,
.tariff-row td:last-child form {
    margin-right: 4px;
}

.tariff-row td:last-child form:last-child {
    margin-right: 0;
}

/* Select2 Overrides for inline editing */
.editing-row .select2-container {
    width: 100% !important;
}

.editing-row .select2-container .select2-selection--single,
.editing-row .select2-container .select2-selection--multiple {
    height: auto;
    min-height: 30px;
    padding: 2px 5px;
}

.editing-row .select2-container--default .select2-selection--multiple .select2-selection__choice {
    margin: 2px;
    padding: 0 5px;
}

/* Location info styles */
.location-info {
    line-height: 1.6;
}

.location-info > div {
    margin-bottom: 4px;
}

.location-info strong {
    display: inline-block;
    min-width: 80px;
    color: #555;
}

/* Edit mode form groups */
.location-edit .form-group {
    margin-bottom: 10px;
}

.location-edit .form-group label {
    display: inline-block;
    width: 80px;
    font-weight: 600;
    margin-bottom: 3px;
}

.location-edit .form-control {
    width: 100%;
}

/* Button states in edit mode */
.editing-row .aw-button {
    white-space: nowrap;
}

.editing-row td .aw-button {
    margin-bottom: 4px;
}

/* Ensure proper button group spacing */
.aw-button-group {
    display: inline-flex;
    gap: 4px;
}

/* Loading state for buttons */
.aw-button:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Spinning animation for loading */
@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.dashicons.spin {
    animation: spin 1s linear infinite;
}

/* Hover effects for action buttons */
.tariff-row:hover .aw-button {
    transition: all 0.2s ease;
}

.widefat td ul {
    list-style: inherit;
}

/* Responsive button layout */
@media (max-width: 768px) {
    .tariff-row td:last-child {
        white-space: normal;
    }
    
    .tariff-row td:last-child .aw-button {
        display: block;
        width: 100%;
        margin-bottom: 4px;
    }
    
    .tariff-row td:last-child form {
        display: block;
        margin-right: 0;
    }
    
    .editing-row td:last-child .aw-button {
        width: 100%;
    }
}
</style>

<script type="text/javascript">
// Localize data for JavaScript
var awCustomTariff = {
    ajaxurl: '<?php echo admin_url('admin-ajax.php'); ?>',
    nonce: '<?php echo wp_create_nonce('aw_shipping_nonce'); ?>',
    tariff_nonce: '<?php echo wp_create_nonce('aw_custom_tariff_ajax'); ?>',
    provinces: <?php echo json_encode($provinces); ?>
};
</script>

<!-- Load required scripts -->
<?php 
// Enqueue required scripts
wp_enqueue_script('select2');
wp_enqueue_style('select2');
wp_enqueue_script('aw-custom-tariff', aw_shipping_plugin_url() . '/assets/js/custom-tariff.js', array('jquery', 'select2'), aw_shipping_asset_version('assets/js/custom-tariff.js'), true);
?>