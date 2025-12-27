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
});
</script>
