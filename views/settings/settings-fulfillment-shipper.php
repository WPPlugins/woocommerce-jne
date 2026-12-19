<?php
/**
 * Fulfillment Shipper Settings Tab
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get plugin settings for AWB config
$settings = get_option('aw_shipping_settings', array());
$awb_settings_form = isset($settings['awb']) ? $settings['awb'] : array();
$shipper_settings_form = isset($awb_settings_form['shipper']) ? $awb_settings_form['shipper'] : array();

// Get origin zipcode for comparison
$origin_zipcode = isset($settings['zipcode']) ? $settings['zipcode'] : '';
?>

<div class="aw-fulfillment-container">
    <!-- Header Section -->
    <div class="aw-fulfillment-header">
        <div class="aw-fulfillment-title">
            <h2><span class="dashicons dashicons-store"></span> Informasi Pengirim</h2>
            <p>Data pengirim yang akan ditampilkan pada label pengiriman</p>
        </div>
    </div>

    <!-- AWB Configuration Section -->
    <div id="aw-awb-config-section" class="aw-awb-config-section">
        <form method="post" action="" id="aw-awb-config-form">
            <input type="hidden" name="page" value="agenwebsite_shipping">
            <input type="hidden" name="action" value="save_awb_config">
            <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
            <input type="hidden" name="tab" value="fulfillment_shipper">

            <table class="form-table">
                <tbody>
                    <!-- Section Title: Informasi Pengirim -->
                    <tr class="wrap-shipper_title">
                        <th class="for-title settings-section-title" scope="row" colspan="3">
                            <div class="section-title-wrapper">
                                <h3>
                                    <span class="dashicons dashicons-store"></span>
                                    Informasi Pengirim
                                </h3>
                                <p class="section-description">Data pengirim yang akan ditampilkan pada label pengiriman.</p>
                            </div>
                        </th>
                    </tr>

                    <!-- Shipper Name -->
                    <tr class="wrap-shipper_name">
                        <th scope="row">
                            <label for="shipper_name">
                                <span class="dashicons dashicons-edit"></span>
                                Nama Toko/Pengirim
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="text" name="awb[shipper][name]" id="shipper_name" value="<?php echo esc_attr($shipper_settings_form['name'] ?? ''); ?>" class="regular-text" autocomplete="off">
                            <p class="field-description">Nama yang akan ditampilkan sebagai pengirim pada label.</p>
                        </td>
                    </tr>

                    <!-- Shipper Phone -->
                    <tr class="wrap-shipper_phone">
                        <th scope="row">
                            <label for="shipper_phone">
                                <span class="dashicons dashicons-phone"></span>
                                Nomor Telepon
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="text" name="awb[shipper][phone]" id="shipper_phone" value="<?php echo esc_attr($shipper_settings_form['phone'] ?? ''); ?>" class="regular-text" autocomplete="off">
                            <p class="field-description">Nomor telepon pengirim yang dapat dihubungi kurir.</p>
                        </td>
                    </tr>

                    <!-- Shipper Email -->
                    <tr class="wrap-shipper_email">
                        <th scope="row">
                            <label for="shipper_email">
                                <span class="dashicons dashicons-email"></span>
                                Email
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="email" name="awb[shipper][email]" id="shipper_email" value="<?php echo esc_attr($shipper_settings_form['email'] ?? ''); ?>" class="regular-text" autocomplete="off">
                            <p class="field-description">Email pengirim untuk notifikasi dari kurir.</p>
                        </td>
                    </tr>

                    <!-- Shipper Address -->
                    <tr class="wrap-shipper_address">
                        <th scope="row">
                            <label for="shipper_address">
                                <span class="dashicons dashicons-location"></span>
                                Alamat Lengkap
                            </label>
                        </th>
                        <td colspan="2">
                            <textarea name="awb[shipper][address]" id="shipper_address" class="regular-text" rows="3" autocomplete="off"><?php echo esc_textarea($shipper_settings_form['address'] ?? ''); ?></textarea>
                            <p class="field-description">Alamat lengkap tanpa provinsi, kota, kecamatan, kelurahan, dan kode pos.</p>
                        </td>
                    </tr>

                    <!-- Location Search Button -->
                    <tr class="wrap-location_search">
                        <th scope="row">
                            <label>
                                <span class="dashicons dashicons-search"></span>
                                Cari Lokasi
                            </label>
                        </th>
                        <td colspan="2">
                            <button type="button" class="button button-secondary" id="aw-open-location-search">
                                Cari Lokasi Pengirim
                            </button>
                            <p class="field-description">Klik untuk mencari dan memilih lokasi pengirim. Field di bawah akan terisi otomatis.</p>
                        </td>
                    </tr>

                    <!-- Shipper Province -->
                    <tr class="wrap-shipper_province">
                        <th scope="row">
                            <label for="shipper_province">
                                <span class="dashicons dashicons-location-alt"></span>
                                Provinsi
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="text" name="awb[shipper][province]" id="shipper_province" value="<?php echo esc_attr($shipper_settings_form['province'] ?? ''); ?>" class="regular-text shipper-location-field" autocomplete="off" readonly>
                            <p class="field-description">Terisi otomatis dari pencarian lokasi.</p>
                        </td>
                    </tr>

                    <!-- Shipper City (Combined: City, District, Subdistrict) -->
                    <tr class="wrap-shipper_city">
                        <th scope="row">
                            <label for="shipper_city">
                                <span class="dashicons dashicons-admin-home"></span>
                                Kota, Kecamatan, Kelurahan
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="text" name="awb[shipper][city]" id="shipper_city" value="<?php echo esc_attr($shipper_settings_form['city'] ?? ''); ?>" class="regular-text shipper-location-field" autocomplete="off" readonly>
                            <p class="field-description">Terisi otomatis dari pencarian lokasi (format: Kota, Kecamatan, Kelurahan).</p>
                        </td>
                    </tr>

                    <!-- Shipper Postcode -->
                    <tr class="wrap-shipper_postcode">
                        <th scope="row">
                            <label for="shipper_postcode">
                                <span class="dashicons dashicons-tickets-alt"></span>
                                Kode Pos
                            </label>
                        </th>
                        <td colspan="2">
                            <input type="text" name="awb[shipper][postcode]" id="shipper_postcode" value="<?php echo esc_attr($shipper_settings_form['postcode'] ?? ''); ?>" class="regular-text shipper-location-field" maxlength="5" autocomplete="off" readonly>
                            <p class="field-description">Terisi otomatis dari pencarian lokasi.</p>

                            <?php
                            $shipper_postcode_value = $shipper_settings_form['postcode'] ?? '';
                            $show_warning = !empty($origin_zipcode) && !empty($shipper_postcode_value) && $origin_zipcode !== $shipper_postcode_value;
                            ?>
                            <div id="aw-postcode-mismatch-warning" class="aw-postcode-mismatch-warning" style="<?php echo $show_warning ? '' : 'display: none;'; ?>" data-origin-zipcode="<?php echo esc_attr($origin_zipcode); ?>">
                                <span class="dashicons dashicons-warning"></span>
                                <span class="warning-text">
                                    Kode Pos pengirim (<strong class="shipper-postcode"><?php echo esc_html($shipper_postcode_value); ?></strong>) berbeda dengan Kode Pos Asal Pengiriman (<strong class="origin-postcode"><?php echo esc_html($origin_zipcode); ?></strong>) di pengaturan Domestic.
                                    <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>">Ubah pengaturan Domestic</a>
                                </span>
                            </div>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                </tfoot>
            </table>

            <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
        </form>
    </div>
</div>

<!-- Location Search Modal -->
<div id="aw-location-search-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-large">
        <div class="aw-modal-header">
            <h3><span class="dashicons dashicons-search"></span> Cari Lokasi Pengirim</h3>
            <button type="button" class="aw-modal-close" id="aw-location-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <!-- Search Input -->
            <div class="aw-location-search-form">
                <label for="aw-location-search-input">Masukkan nama kota, kecamatan, atau kelurahan:</label>
                <div class="aw-location-search-row">
                    <input type="text" id="aw-location-search-input" placeholder="Contoh: Rawamangun, Pulo Gadung, Jakarta Timur..." autocomplete="off">
                    <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-location-search-btn">
                        <span class="dashicons dashicons-search"></span> Cari
                    </button>
                </div>
                <small class="aw-location-hint">Minimal 3 karakter. Klik hasil pencarian untuk memilih lokasi.</small>
            </div>

            <!-- Loading State -->
            <div id="aw-location-search-loading" style="display: none;">
                <div class="aw-loading">
                    <span class="spinner is-active"></span>
                    <p>Mencari lokasi...</p>
                </div>
            </div>

            <!-- Results Container -->
            <div id="aw-location-search-results" style="display: none;">
                <h4>Hasil Pencarian <span id="aw-location-results-count"></span></h4>
                <div id="aw-location-results-list" class="aw-location-results-list">
                    <!-- Results populated via JavaScript -->
                </div>
            </div>

            <!-- Error Display -->
            <div id="aw-location-search-error" style="display: none;">
                <p><span class="dashicons dashicons-warning"></span> <span id="aw-location-error-text"></span></p>
            </div>
        </div>
    </div>
</div>

<style>
/* Location Search Modal Styles */
.aw-location-search-form {
    margin-bottom: 20px;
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
    border-color: #ff6155;
    outline: none;
    box-shadow: 0 0 0 3px rgba(255, 97, 85, 0.15);
}

.aw-location-hint {
    display: block;
    margin-top: 6px;
    color: #6b7280;
    font-size: 12px;
}

.aw-location-results-list {
    max-height: 350px;
    overflow-y: auto;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    background: #fff;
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
    background: #f0f9ff;
    border-left: 3px solid #ff6155;
    padding-left: 13px;
}

.aw-location-result-item:active {
    background: #e0f2fe;
}

.aw-location-result-item:last-child {
    border-bottom: none;
}

#aw-location-search-results h4 {
    margin: 0 0 12px;
    font-size: 14px;
    color: #374151;
}

#aw-location-results-count {
    font-weight: normal;
    color: #6b7280;
}

#aw-location-search-error {
    background: #fef2f2;
    color: #dc2626;
    padding: 12px 16px;
    border-radius: 6px;
    border: 1px solid #fecaca;
}

#aw-location-search-error .dashicons {
    margin-right: 6px;
}

/* Field updated animation */
.shipper-location-field.field-updated {
    animation: fieldHighlight 1s ease;
    border-color: #10b981 !important;
    background-color: #ecfdf5 !important;
}

@keyframes fieldHighlight {
    0% { background-color: #d1fae5; }
    100% { background-color: #ecfdf5; }
}
</style>

<script>
jQuery(document).ready(function($) {
    // ========================================
    // Location Search Functionality
    // ========================================

    // Open location search modal
    $('#aw-open-location-search').on('click', function(e) {
        e.preventDefault();
        resetLocationModal();
        $('#aw-location-search-modal').fadeIn(200);
        $('#aw-location-search-input').focus();
    });

    // Close location modal
    $('#aw-location-modal-close, #aw-location-cancel, #aw-location-search-modal .aw-modal-overlay').on('click', function() {
        $('#aw-location-search-modal').fadeOut(200);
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
            showLocationError('Masukkan minimal 3 karakter untuk mencari');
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
                    showLocationError('Tidak ada lokasi ditemukan untuk "' + keyword + '"');
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                $('#aw-location-search-loading').hide();
                showLocationError('Gagal mencari lokasi. Silakan coba lagi.');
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
        $('#aw-location-results-count').text('(' + locations.length + ' hasil)');
        $('#aw-location-search-results').show();
    }

    // Handle location selection - Apply immediately on click
    $(document).on('click', '.aw-location-result-item', function() {
        var location = JSON.parse($(this).attr('data-location'));

        // Populate form fields
        $('#shipper_province').val(location.province);
        $('#shipper_city').val(location.city + ', ' + location.district + ', ' + location.subdistrict);
        $('#shipper_postcode').val(location.zipcode);

        // Add visual feedback
        $('.shipper-location-field').addClass('field-updated');
        setTimeout(function() {
            $('.shipper-location-field').removeClass('field-updated');
        }, 2000);

        // Check postcode mismatch and update warning
        var $warning = $('#aw-postcode-mismatch-warning');
        var originZipcode = $warning.data('origin-zipcode');
        var newPostcode = location.zipcode;

        if (originZipcode && newPostcode && String(originZipcode) !== String(newPostcode)) {
            $warning.find('.shipper-postcode').text(newPostcode);
            $warning.show();
        } else {
            $warning.hide();
        }

        // Close modal
        $('#aw-location-search-modal').fadeOut(200);

        // Show success message
        var $notice = $('<div class="notice notice-success is-dismissible" style="margin: 15px 0;"><p>Lokasi berhasil dipilih!</p></div>');
        $('.aw-awb-config-section').prepend($notice);
        setTimeout(function() {
            $notice.fadeOut(300, function() { $(this).remove(); });
        }, 3000);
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
});
</script>
