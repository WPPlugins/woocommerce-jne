<?php
/**
 * Shipping Subsidy Settings View
 */
if (!defined('ABSPATH')) {
    exit;
}

$validation = aw_shipping_validate_get_license();
$type_license = $validation['type'] ?? '';
$disabled_section = aw_shipping_is_tab_restricted('subsidi_ongkir');

// Get shipping subsidy instance
$shipping_subsidy = new AWShipping_Shipping_Subsidy();
$subsidies = $shipping_subsidy->get_all_subsidies();
$provinces = $shipping_subsidy->get_provinces();

// Build courier list for the picker (merge domestic + instant + international, dedupe by id)
$aw_courier_sources = array_merge(
    (array) aw_shipping_data('couriers'),
    (array) aw_shipping_data('courier-instant'),
    (array) aw_shipping_data('courier-international')
);
$couriers_list = array();
$courier_titles = array();
foreach ($aw_courier_sources as $c) {
    $cid = is_array($c) ? ($c['id'] ?? '') : (is_object($c) ? ($c->id ?? '') : '');
    if ($cid === '' || isset($courier_titles[$cid])) {
        continue;
    }
    $ctitle = is_array($c) ? ($c['title'] ?? '') : (is_object($c) ? ($c->title ?? '') : '');
    $courier_titles[$cid] = ($ctitle !== '') ? $ctitle : $cid;
    $couriers_list[] = array('id' => $cid, 'title' => $courier_titles[$cid]);
}

// Handle form submission for deletion
$message = '';
$message_type = '';

if (isset($_POST['action'])) {
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'aw_shipping_subsidy_nonce')) {
        $message = 'Keamanan nonce gagal. Silakan coba lagi.';
        $message_type = 'error';
    } else {
        if ($_POST['action'] == 'delete' && isset($_POST['subsidy_id'])) {
            if ($shipping_subsidy->delete_subsidy($_POST['subsidy_id'])) {
                $message = 'Subsidi berhasil dihapus.';
                $message_type = 'success';
                $subsidies = $shipping_subsidy->get_all_subsidies(); // Refresh list
            } else {
                $message = 'Gagal menghapus subsidi.';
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
                <h3>💰 Fitur Subsidi Ongkir - Eksklusif PRO</h3>
                <p>Anda menggunakan <strong>Versi Gratis</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses fitur Subsidi Ongkir dan berikan potongan harga pengiriman kepada pelanggan berdasarkan lokasi tujuan!</p>
                <div class="aw-premium-features">
                    <span class="feature-item">🎯 Subsidi Per Provinsi</span>
                    <span class="feature-item">🏙️ Subsidi Per Kota</span>
                    <span class="feature-item">📍 Subsidi Per Kecamatan</span>
                    <span class="feature-item">💸 Maksimal Diskon</span>
                    <span class="feature-item">⚡ Otomatis Terapkan</span>
                </div>
            </div>
            <div class="aw-upgrade-action">
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=subsidi-ongkir" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE KE PRO
                </a>
                <?php if (function_exists('aw_shipping_pro_trial_cta')) { aw_shipping_pro_trial_cta('subsidi-ongkir'); } ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="aw-subsidi-ongkir-container <?php echo $disabled_section ? 'overlay-disabled-section' : ''; ?>">
    
    <?php if ($message) : ?>
        <div class="notice notice-<?php echo $message_type; ?> is-dismissible">
            <p><?php echo $message; ?></p>
        </div>
    <?php endif; ?>

    <!-- Header Section -->
    <div class="aw-section-header">
        <h2>
            <span class="dashicons dashicons-money"></span>
            Pengaturan Subsidi Ongkir
        </h2>
        <p>Atur subsidi pengiriman untuk memberikan potongan harga berdasarkan provinsi, kota, dan kecamatan tujuan.</p>
    </div>

    <!-- Add New Subsidy Button -->
    <div class="aw-action-bar">
        <button type="button" class="aw-button aw-button-primary aw-button-hero" id="add-new-subsidy">
            <span class="dashicons dashicons-plus-alt"></span>
            Tambah Subsidi Baru
        </button>
    </div>

    <!-- Subsidies List Table -->
    <table class="wp-list-table widefat fixed striped" id="subsidy-table">
        <thead>
            <tr>
                <th width="30%">Lokasi Tujuan</th>
                <th width="20%">Produk</th>
                <th width="20%">Maksimal Diskon</th>
                <th width="15%">Status</th>
                <th width="15%">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($subsidies)) : ?>
                <tr class="empty-state">
                    <td colspan="5" style="text-align: center; padding: 20px;">
                        <p style="color: #666;">Belum ada subsidi ongkir. Klik tombol "Tambah Subsidi Baru" untuk membuat subsidi pertama Anda.</p>
                    </td>
                </tr>
            <?php else : ?>
                <?php foreach ($subsidies as $subsidy) : ?>
                    <tr class="subsidy-row" data-id="<?php echo $subsidy['id']; ?>" data-name="<?php echo esc_attr($subsidy['name']); ?>">
                        <td>
                            <div class="location-info">
                                <div class="subsidy-name">
                                    <strong><?php echo esc_html($subsidy['name']); ?></strong>
                                </div>
                                <div class="location-province">
                                    <strong>Provinsi:</strong> <?php echo !empty($subsidy['province']) ? esc_html($subsidy['province']) : '<em>Semua Provinsi</em>'; ?>
                                </div>
                                <div class="location-city">
                                    <strong>Kota:</strong> <?php echo !empty($subsidy['city']) ? esc_html($subsidy['city']) : '<em>Semua Kota</em>'; ?>
                                </div>
                                <div class="location-district">
                                    <strong>Kecamatan:</strong>
                                    <?php
                                    if (!empty($subsidy['district']) && is_array($subsidy['district'])) {
                                        echo esc_html(implode(', ', $subsidy['district']));
                                    } elseif (!empty($subsidy['district'])) {
                                        echo esc_html($subsidy['district']);
                                    } else {
                                        echo '<em>Semua Kecamatan</em>';
                                    }
                                    ?>
                                </div>
                                <div class="location-courier">
                                    <strong>Kurir:</strong>
                                    <?php
                                    if (!empty($subsidy['couriers']) && is_array($subsidy['couriers'])) {
                                        $courier_names = array();
                                        foreach ($subsidy['couriers'] as $cid) {
                                            $courier_names[] = isset($courier_titles[$cid]) ? esc_html($courier_titles[$cid]) : esc_html($cid);
                                        }
                                        echo implode(', ', $courier_names);
                                    } else {
                                        echo '<em>Semua Kurir</em>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="products-info">
                                <?php
                                if (!empty($subsidy['products']) && is_array($subsidy['products'])) {
                                    $product_names = array();
                                    $total_products = count($subsidy['products']);
                                    $display_limit = 3;
                                    $displayed = 0;

                                    foreach ($subsidy['products'] as $product_id) {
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
                            <div class="discount-amount">
                                <?php if (!empty($subsidy['is_free_shipping'])) : ?>
                                    <span class="status-badge aw-free-shipping-badge">Gratis Ongkir</span>
                                <?php else : ?>
                                    <strong>Rp <?php echo number_format($subsidy['max_discount'], 0, ',', '.'); ?></strong>
                                <?php endif; ?>
                                <?php if (!empty($subsidy['min_order'])) : ?>
                                    <small style="display:block;color:#666;margin-top:4px;">Min. belanja: Rp <?php echo number_format($subsidy['min_order'], 0, ',', '.'); ?></small>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge <?php echo $subsidy['status'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                                <?php echo $subsidy['status'] == 1 ? 'Aktif' : 'Nonaktif'; ?>
                            </span>
                        </td>
                        <td>
                            <button type="button" class="aw-button aw-button-small edit-subsidy" data-id="<?php echo $subsidy['id']; ?>">
                                <span class="dashicons dashicons-edit"></span>
                            </button>
                            <button type="button" class="aw-button aw-button-small toggle-status <?php echo $subsidy['status'] == 1 ? 'aw-button-success' : 'aw-button-secondary'; ?>" data-id="<?php echo $subsidy['id']; ?>" data-status="<?php echo $subsidy['status']; ?>">
                                <?php if ($subsidy['status'] == 1) : ?>
                                    <span class="dashicons dashicons-yes"></span>
                                <?php else : ?>
                                    <span class="dashicons dashicons-no"></span>
                                <?php endif; ?>
                            </button>
                            <form method="post" style="display: inline-block;" onsubmit="return confirm('Apakah Anda yakin ingin menghapus subsidi ini?');">
                                <?php wp_nonce_field('aw_shipping_subsidy_nonce'); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="subsidy_id" value="<?php echo $subsidy['id']; ?>">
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
.aw-subsidi-ongkir-container {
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

/* Status badges */
.status-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.status-active {
    background-color: #d4edda;
    color: #155724;
}

.status-inactive {
    background-color: #f8d7da;
    color: #721c24;
}

.aw-free-shipping-badge {
    background-color: #d1fae5;
    color: #065f46;
    text-transform: none;
}

/* Free Ongkir toggle in the edit form */
.aw-free-shipping-toggle {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
    margin-bottom: 8px;
    cursor: pointer;
}

.aw-free-shipping-toggle input[type="checkbox"] {
    width: auto;
    margin: 0;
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

.subsidy-name {
    margin-bottom: 8px;
    font-size: 14px;
}

.subsidy-name strong {
    color: #0073aa;
    min-width: auto;
}

.discount-amount {
    font-size: 16px;
    color: #0073aa;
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
.subsidy-row:hover .aw-button {
    transition: all 0.2s ease;
}

.widefat td ul {
    list-style: inherit;
}

/* Action buttons spacing */
.subsidy-row td:last-child {
    white-space: nowrap;
}

.subsidy-row td:last-child button,
.subsidy-row td:last-child form {
    margin-right: 4px;
}

.subsidy-row td:last-child form:last-child {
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

/* Responsive button layout */
@media (max-width: 768px) {
    .subsidy-row td:last-child {
        white-space: normal;
    }
    
    .subsidy-row td:last-child .aw-button {
        display: block;
        width: 100%;
        margin-bottom: 4px;
    }
    
    .subsidy-row td:last-child form {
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
var awSubsidiOngkir = {
    ajaxurl: '<?php echo admin_url('admin-ajax.php'); ?>',
    nonce: '<?php echo wp_create_nonce('aw_shipping_nonce'); ?>',
    subsidy_nonce: '<?php echo wp_create_nonce('aw_shipping_subsidy_ajax'); ?>',
    provinces: <?php echo json_encode($provinces); ?>,
    couriers: <?php echo json_encode($couriers_list); ?>
};
</script>

<!-- Load required scripts -->
<?php 
wp_enqueue_script('select2');
wp_enqueue_style('select2');
wp_enqueue_script('aw-subsidi-ongkir', aw_shipping_plugin_url() . '/assets/js/subsidi-ongkir.js', array('jquery', 'select2'), '2.4.2', true);
?>