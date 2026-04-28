<?php
/**
 * Diagnostic Settings View
 *
 * @package AgenWebsite Shipping
 * @since 2.2.5
 */
if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

// Get current settings for feature toggles
$settings = get_option('aw_shipping_settings', array());
$enable_order_list_fulfillment = isset($settings['enable_order_list_fulfillment']) ? $settings['enable_order_list_fulfillment'] : true;
$force_legacy_checkout = isset($settings['force_legacy_checkout']) ? $settings['force_legacy_checkout'] : false;

// Detect checkout/cart page type
$checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0;
$cart_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : 0;
$checkout_is_blocks = false;
$cart_is_blocks = false;
if ($checkout_page_id > 0) {
    $checkout_content = get_post_field('post_content', $checkout_page_id);
    $checkout_is_blocks = strpos($checkout_content, 'wp:woocommerce/checkout') !== false;
}
if ($cart_page_id > 0) {
    $cart_content = get_post_field('post_content', $cart_page_id);
    $cart_is_blocks = strpos($cart_content, 'wp:woocommerce/cart') !== false;
}

// Table names
$custom_tariffs_table = $wpdb->prefix . 'awshipping_custom_tariffs';
$subsidies_table = $wpdb->prefix . 'awshipping_shipping_subsidies';

// Check table existence
$custom_tariffs_exists = $wpdb->get_var("SHOW TABLES LIKE '$custom_tariffs_table'") === $custom_tariffs_table;
$subsidies_exists = $wpdb->get_var("SHOW TABLES LIKE '$subsidies_table'") === $subsidies_table;

// Get record counts
$custom_tariffs_count = $custom_tariffs_exists ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $custom_tariffs_table") : 0;
$subsidies_count = $subsidies_exists ? (int) $wpdb->get_var("SELECT COUNT(*) FROM $subsidies_table") : 0;

// Cache status helper function
function aw_get_cache_info($transient_name) {
    $cached = get_transient($transient_name);
    if ($cached === false) {
        return ['exists' => false, 'count' => 0, 'expires' => null];
    }

    // Get expiration time
    $timeout = get_option('_transient_timeout_' . $transient_name);
    $expires = $timeout ? human_time_diff(time(), $timeout) : null;

    return [
        'exists' => true,
        'count' => is_array($cached) ? count($cached) : 0,
        'expires' => $expires,
        'expired' => $timeout && $timeout < time()
    ];
}

// Cache info for couriers
$courier_caches = [
    'domestic' => aw_get_cache_info('aw_shipping_couriers_domestic'),
    'instant' => aw_get_cache_info('aw_shipping_couriers_instant'),
    'international' => aw_get_cache_info('aw_shipping_couriers_international'),
];

// Cache info for services
$service_caches = [
    'domestic' => aw_get_cache_info('aw_shipping_services_domestic'),
    'instant' => aw_get_cache_info('aw_shipping_services_instant'),
    'international' => aw_get_cache_info('aw_shipping_services_international'),
];
?>

<div class="aw-diagnostic-container">
    <!-- Header Section -->
    <div class="aw-section-header">
        <h2>
            <span class="dashicons dashicons-admin-tools"></span>
            Diagnostic Tools
        </h2>
        <p class="description">Periksa status database plugin dan lakukan perbaikan jika diperlukan.</p>
    </div>

    <!-- Feature Toggles Section -->
    <div class="aw-diagnostic-section">
        <h3>
            <span class="dashicons dashicons-admin-settings"></span>
            Fitur Toggle
        </h3>
        <p class="description" style="margin-bottom: 15px;">
            Aktifkan atau nonaktifkan fitur tertentu pada plugin.
        </p>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th width="40%">Fitur</th>
                    <th width="40%">Deskripsi</th>
                    <th width="20%">Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>Tombol Fulfillment di List Order</strong>
                    </td>
                    <td>
                        <p class="description" style="margin: 0;">
                            Menampilkan kolom "Fulfillment" dan tombol "Create AWB" pada halaman daftar pesanan WooCommerce.
                        </p>
                    </td>
                    <td>
                        <label class="aw-toggle-switch">
                            <input type="checkbox"
                                   id="aw-toggle-order-list-fulfillment"
                                   class="aw-feature-toggle"
                                   data-feature="enable_order_list_fulfillment"
                                   <?php checked($enable_order_list_fulfillment, true); ?>>
                            <span class="aw-toggle-slider"></span>
                        </label>
                        <span class="aw-toggle-status" id="aw-toggle-status-order-list-fulfillment">
                            <?php echo $enable_order_list_fulfillment ? 'Aktif' : 'Nonaktif'; ?>
                        </span>
                    </td>
                </tr>
                <tr>
                    <td>
                        <strong>Paksa Checkout Klasik (Legacy)</strong>
                    </td>
                    <td>
                        <p class="description" style="margin: 0 0 8px;">
                            Otomatis mengubah halaman Checkout dan Cart dari WooCommerce Blocks ke versi klasik (shortcode).
                        </p>
                        <div style="font-size: 12px; line-height: 1.8;">
                            Checkout:
                            <?php if ($checkout_page_id > 0) : ?>
                                <?php if ($checkout_is_blocks) : ?>
                                    <span style="color: #2271b1; font-weight: 600;">Blocks</span>
                                <?php else : ?>
                                    <span style="color: #00a32a; font-weight: 600;">Legacy Shortcode</span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span style="color: #d63638;">Tidak ditemukan</span>
                            <?php endif; ?>
                            &nbsp;&bull;&nbsp;
                            Cart:
                            <?php if ($cart_page_id > 0) : ?>
                                <?php if ($cart_is_blocks) : ?>
                                    <span style="color: #2271b1; font-weight: 600;">Blocks</span>
                                <?php else : ?>
                                    <span style="color: #00a32a; font-weight: 600;">Legacy Shortcode</span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span style="color: #d63638;">Tidak ditemukan</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <label class="aw-toggle-switch">
                            <input type="checkbox"
                                   class="aw-feature-toggle"
                                   data-feature="force_legacy_checkout"
                                   <?php checked($force_legacy_checkout, true); ?>>
                            <span class="aw-toggle-slider"></span>
                        </label>
                        <span class="aw-toggle-status">
                            <?php echo $force_legacy_checkout ? 'Aktif' : 'Nonaktif'; ?>
                        </span>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Database Tables Status -->
    <div class="aw-diagnostic-section">
        <h3>
            <span class="dashicons dashicons-database"></span>
            Status Tabel Database
        </h3>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th width="40%">Nama Tabel</th>
                    <th width="20%">Status</th>
                    <th width="20%">Jumlah Data</th>
                    <th width="20%">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <!-- Custom Tariffs Table -->
                <tr>
                    <td>
                        <strong><?php echo esc_html($custom_tariffs_table); ?></strong>
                        <p class="description">Tabel untuk menyimpan tarif custom pengiriman</p>
                    </td>
                    <td>
                        <?php if ($custom_tariffs_exists) : ?>
                            <span class="aw-status-badge aw-status-success">
                                <span class="dashicons dashicons-yes-alt"></span> Tersedia
                            </span>
                        <?php else : ?>
                            <span class="aw-status-badge aw-status-error">
                                <span class="dashicons dashicons-dismiss"></span> Tidak Ditemukan
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="aw-record-count"><?php echo number_format($custom_tariffs_count); ?> record</span>
                    </td>
                    <td>
                        <button type="button"
                                class="button button-secondary aw-recreate-table"
                                data-table="custom_tariffs"
                                data-nonce="<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>">
                            <?php echo $custom_tariffs_exists ? 'Reinitialize' : 'Create Table'; ?>
                        </button>
                    </td>
                </tr>

                <!-- Shipping Subsidies Table -->
                <tr>
                    <td>
                        <strong><?php echo esc_html($subsidies_table); ?></strong>
                        <p class="description">Tabel untuk menyimpan pengaturan subsidi ongkir</p>
                    </td>
                    <td>
                        <?php if ($subsidies_exists) : ?>
                            <span class="aw-status-badge aw-status-success">
                                <span class="dashicons dashicons-yes-alt"></span> Tersedia
                            </span>
                        <?php else : ?>
                            <span class="aw-status-badge aw-status-error">
                                <span class="dashicons dashicons-dismiss"></span> Tidak Ditemukan
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="aw-record-count"><?php echo number_format($subsidies_count); ?> record</span>
                    </td>
                    <td>
                        <button type="button"
                                class="button button-secondary aw-recreate-table"
                                data-table="shipping_subsidies"
                                data-nonce="<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>">
                            <?php echo $subsidies_exists ? 'Reinitialize' : 'Create Table'; ?>
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- API Data Cache Section -->
    <div class="aw-diagnostic-section">
        <h3>
            <span class="dashicons dashicons-update"></span>
            Cache Data API
        </h3>
        <p class="description" style="margin-bottom: 15px;">
            Data kurir dan layanan di-cache selama 24 jam. Gunakan tombol refresh untuk mengambil data terbaru dari server.
        </p>

        <!-- Couriers Cache -->
        <h4 style="margin: 20px 0 10px; color: #1d2327;">
            <span class="dashicons dashicons-car" style="color: #2271b1;"></span>
            Cache Kurir
        </h4>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th width="25%">Kategori</th>
                    <th width="20%">Status</th>
                    <th width="15%">Jumlah Data</th>
                    <th width="20%">Kadaluarsa</th>
                    <th width="20%">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $courier_categories = [
                    'domestic' => 'Domestik',
                    'instant' => 'Instant',
                    'international' => 'Internasional'
                ];
                foreach ($courier_categories as $key => $label) :
                    $cache = $courier_caches[$key];
                ?>
                <tr>
                    <td><strong><?php echo esc_html($label); ?></strong></td>
                    <td>
                        <?php if ($cache['exists']) : ?>
                            <span class="aw-status-badge aw-status-success">
                                <span class="dashicons dashicons-yes-alt"></span> Cached
                            </span>
                        <?php else : ?>
                            <span class="aw-status-badge aw-status-warning">
                                <span class="dashicons dashicons-warning"></span> Tidak ada cache
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="aw-record-count"><?php echo $cache['count']; ?> kurir</span>
                    </td>
                    <td>
                        <?php if ($cache['exists'] && $cache['expires']) : ?>
                            <span class="aw-expires-in">dalam <?php echo esc_html($cache['expires']); ?></span>
                        <?php else : ?>
                            <span class="aw-expires-none">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button type="button"
                                class="button button-secondary aw-refresh-cache"
                                data-type="couriers"
                                data-category="<?php echo esc_attr($key); ?>"
                                data-nonce="<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>">
                            <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                            Refresh
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Services Cache -->
        <h4 style="margin: 30px 0 10px; color: #1d2327;">
            <span class="dashicons dashicons-clipboard" style="color: #2271b1;"></span>
            Cache Layanan
        </h4>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th width="25%">Kategori</th>
                    <th width="20%">Status</th>
                    <th width="15%">Jumlah Data</th>
                    <th width="20%">Kadaluarsa</th>
                    <th width="20%">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $service_categories = [
                    'domestic' => 'Domestik',
                    'instant' => 'Instant',
                    'international' => 'Internasional'
                ];
                foreach ($service_categories as $key => $label) :
                    $cache = $service_caches[$key];
                ?>
                <tr>
                    <td><strong><?php echo esc_html($label); ?></strong></td>
                    <td>
                        <?php if ($cache['exists']) : ?>
                            <span class="aw-status-badge aw-status-success">
                                <span class="dashicons dashicons-yes-alt"></span> Cached
                            </span>
                        <?php else : ?>
                            <span class="aw-status-badge aw-status-warning">
                                <span class="dashicons dashicons-warning"></span> Tidak ada cache
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="aw-record-count"><?php echo $cache['count']; ?> layanan</span>
                    </td>
                    <td>
                        <?php if ($cache['exists'] && $cache['expires']) : ?>
                            <span class="aw-expires-in">dalam <?php echo esc_html($cache['expires']); ?></span>
                        <?php else : ?>
                            <span class="aw-expires-none">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button type="button"
                                class="button button-secondary aw-refresh-cache"
                                data-type="services"
                                data-category="<?php echo esc_attr($key); ?>"
                                data-nonce="<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>">
                            <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                            Refresh
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Bulk Actions -->
        <div style="margin-top: 20px; padding: 15px; background: #f6f7f7; border-radius: 4px;">
            <strong style="display: block; margin-bottom: 10px;">Refresh Semua Cache:</strong>
            <button type="button"
                    class="button button-primary aw-refresh-all-cache"
                    data-nonce="<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>">
                <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                Refresh Semua Data Kurir & Layanan
            </button>
            <p class="description" style="margin-top: 10px;">
                Ini akan menghapus semua cache dan mengambil data terbaru dari server API.
            </p>
        </div>
    </div>

    <!-- Info Box -->
    <div class="aw-info-box">
        <span class="dashicons dashicons-info"></span>
        <div>
            <strong>Catatan:</strong>
            <p>Reinitialize tabel akan membuat tabel jika belum ada, atau memastikan struktur tabel sesuai dengan versi terbaru plugin. Data yang sudah ada tidak akan dihapus.</p>
        </div>
    </div>
</div>

<style type="text/css">
/* Toggle Switch Styles */
.aw-toggle-switch {
    position: relative;
    display: inline-block;
    width: 50px;
    height: 26px;
    vertical-align: middle;
}

.aw-toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.aw-toggle-slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .3s;
    border-radius: 26px;
}

.aw-toggle-slider:before {
    position: absolute;
    content: "";
    height: 20px;
    width: 20px;
    left: 3px;
    bottom: 3px;
    background-color: white;
    transition: .3s;
    border-radius: 50%;
}

.aw-toggle-switch input:checked + .aw-toggle-slider {
    background-color: #2271b1;
}

.aw-toggle-switch input:checked + .aw-toggle-slider:before {
    transform: translateX(24px);
}

.aw-toggle-switch input:disabled + .aw-toggle-slider {
    opacity: 0.5;
    cursor: not-allowed;
}

.aw-toggle-status {
    display: inline-block;
    margin-left: 10px;
    font-size: 12px;
    color: #50575e;
    vertical-align: middle;
}
</style>

<script type="text/javascript">
jQuery(function($) {
    function showTemporaryMessage(message, type) {
        var $notice = $('<div class="notice notice-' + type + ' is-dismissible aw-temp-notice"><p>' + message + '</p></div>');
        $('.aw-diagnostic-container').prepend($notice);
        setTimeout(function() {
            $notice.fadeOut(function() {
                $(this).remove();
            });
        }, 3000);
    }

    // Table recreate handler
    $('.aw-recreate-table').on('click', function() {
        var $button = $(this);
        var table = $button.data('table');
        var nonce = $button.data('nonce');

        if (!confirm('Apakah Anda yakin ingin me-reinitialize tabel ini?')) {
            return;
        }

        $button.prop('disabled', true);
        $button.find('.dashicons').addClass('aw-spin');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'agenwebsite_shipping_recreate_table',
                table: table,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    showTemporaryMessage(response.data.message, 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showTemporaryMessage(response.data.message || 'Terjadi kesalahan', 'error');
                    $button.prop('disabled', false);
                    $button.find('.dashicons').removeClass('aw-spin');
                }
            },
            error: function() {
                showTemporaryMessage('Terjadi kesalahan saat menghubungi server', 'error');
                $button.prop('disabled', false);
                $button.find('.dashicons').removeClass('aw-spin');
            }
        });
    });

    // Single cache refresh handler
    $('.aw-refresh-cache').on('click', function() {
        var $button = $(this);
        var type = $button.data('type');
        var category = $button.data('category');
        var nonce = $button.data('nonce');

        $button.prop('disabled', true);
        $button.find('.dashicons').addClass('aw-spin');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'agenwebsite_shipping_refresh_cache',
                type: type,
                category: category,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    showTemporaryMessage(response.data.message, 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showTemporaryMessage(response.data.message || 'Terjadi kesalahan', 'error');
                    $button.prop('disabled', false);
                    $button.find('.dashicons').removeClass('aw-spin');
                }
            },
            error: function() {
                showTemporaryMessage('Terjadi kesalahan saat menghubungi server', 'error');
                $button.prop('disabled', false);
                $button.find('.dashicons').removeClass('aw-spin');
            }
        });
    });

    // Refresh all cache handler
    $('.aw-refresh-all-cache').on('click', function() {
        var $button = $(this);
        var nonce = $button.data('nonce');

        if (!confirm('Apakah Anda yakin ingin me-refresh semua cache kurir dan layanan?')) {
            return;
        }

        $button.prop('disabled', true);
        $button.find('.dashicons').addClass('aw-spin');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'agenwebsite_shipping_refresh_all_cache',
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    showTemporaryMessage(response.data.message, 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showTemporaryMessage(response.data.message || 'Terjadi kesalahan', 'error');
                    $button.prop('disabled', false);
                    $button.find('.dashicons').removeClass('aw-spin');
                }
            },
            error: function() {
                showTemporaryMessage('Terjadi kesalahan saat menghubungi server', 'error');
                $button.prop('disabled', false);
                $button.find('.dashicons').removeClass('aw-spin');
            }
        });
    });

    // Feature toggle handler
    $('.aw-feature-toggle').on('change', function() {
        var $toggle = $(this);
        var feature = $toggle.data('feature');
        var enabled = $toggle.is(':checked');
        var $statusText = $toggle.closest('td').find('.aw-toggle-status');

        $toggle.prop('disabled', true);

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'agenwebsite_shipping_toggle_feature',
                feature: feature,
                enabled: enabled ? 1 : 0,
                nonce: '<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    $statusText.text(enabled ? 'Aktif' : 'Nonaktif');
                    showTemporaryMessage(response.data.message, 'success');
                    if (feature === 'force_legacy_checkout') {
                        setTimeout(function() { location.reload(); }, 1500);
                    }
                } else {
                    $toggle.prop('checked', !enabled);
                    showTemporaryMessage(response.data.message || 'Terjadi kesalahan', 'error');
                }
            },
            error: function() {
                $toggle.prop('checked', !enabled);
                showTemporaryMessage('Terjadi kesalahan saat menghubungi server', 'error');
            },
            complete: function() {
                $toggle.prop('disabled', false);
            }
        });
    });
});
</script>
