<?php
$validation = aw_shipping_validate_get_license();
$type_license = $validation['type'] ?? '';

$is_premium = $is_premium ?? false;
$is_tab_restricted = $is_tab_restricted ?? false;
$disabled_section = $is_tab_restricted || ($type_license == 'free' && $is_premium);
?>

<?php
if ($disabled_section) : ?>
    <div class="aw-upgrade-banner">
        <div class="aw-upgrade-content">
            <div class="aw-upgrade-icon">
                <span class="dashicons dashicons-star-filled"></span>
            </div>
            <div class="aw-upgrade-text">
                <h3>🚀 Unlock Premium Features</h3>
                <?php if (aw_shipping_is_lite_license()) : ?>
                <p>Anda menggunakan <strong>Paket Lite</strong>. Upgrade ke <strong>PRO</strong> untuk mengakses fitur ini dan meningkatkan performa toko Anda!</p>
                <div class="aw-premium-features">
                    <span class="feature-item">🌍 International Shipping</span>
                    <span class="feature-item">⚡ Instant Courier</span>
                    <span class="feature-item">🚚 Unlimited Kurir</span>
                    <span class="feature-item">💸 Diskon Ongkir</span>
                    <span class="feature-item">💰 Biaya COD & Tarif Custom</span>
                </div>
                <?php else : ?>
                <p>You're currently using the <strong>Free version</strong>. Upgrade to <strong>PRO</strong> to access advanced shipping features and boost your store's performance!</p>
                <div class="aw-premium-features">
                    <span class="feature-item">🌍 International Shipping</span>
                    <span class="feature-item">⚡ Instant Courier</span>
                    <span class="feature-item">🛡️ Insurance Protection</span>
                    <span class="feature-item">📦 Package Tracking</span>
                    <span class="feature-item">💰 Shipping Calculator</span>
                </div>
                <?php endif; ?>
            </div>
            <div class="aw-upgrade-action">
                <?php if (function_exists('aw_shipping_pro_trial_eligible') && aw_shipping_pro_trial_eligible()) : ?>
                    <?php // Trial available: the trial button is the only call to action ("Lihat fitur lengkap" is inside its popup). ?>
                    <?php aw_shipping_pro_trial_cta('locked-tab'); ?>
                <?php else : ?>
                    <?php // No trial (already used, refused or not a Free key): keep the paid upgrade so the box is not a dead end. ?>
                    <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=upgrade-banner" target="_blank" class="aw-upgrade-btn">
                        <span class="dashicons dashicons-arrow-up-alt"></span>
                        UPGRADE TO PRO
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
<form action="" method="POST" <?php echo $disabled_section ? 'class="overlay-disabled-section"' : ''; ?>>
    <table class="form-table">
        <tbody>
        <?php
        foreach ($options as $key => $line) :
            $value = (isset($data[$key]) ? $data[$key] : (isset($line['default']) ? $line['default'] : ''));
            ?>
            <tr class="wrap-<?php echo $key; ?>">
                <?php if ($line['type'] == 'title') : ?>
                    <th class="for-title settings-section-title" scope="row" colspan="3">
                        <div class="section-title-wrapper">
                            <h3 for="agenwebsite_shipping[<?php echo $key; ?>]">
                                <span class="dashicons dashicons-admin-settings"></span>
                                <?php echo $line['title']; ?>
                            </h3>
                            <?php if (!empty($line['description'])) : ?>
                                <p class="section-description"><?php echo $line['description']; ?></p>
                            <?php endif; ?>
                        </div>
                    </th>
                <?php else : ?>
                    <th scope="row">
                        <label for="agenwebsite_shipping[<?php echo $key; ?>]">
                            <?php if (isset($line['required']) && $line['required']) : ?>
                                <span class="required-indicator">*</span>
                            <?php endif; ?>
                            <?php 
                            $icon_map = [
                                'checkbox' => 'yes-alt',
                                'color' => 'art',
                                'select' => 'list-view',
                                'text' => 'edit',
                                'number' => 'calculator',
                                'textarea' => 'text',
                                'preview' => 'visibility',
                                'test_button' => 'admin-tools'
                            ];
                            if (isset($line['type']) && isset($icon_map[$line['type']])) : ?>
                                <span class="dashicons dashicons-<?php echo $icon_map[$line['type']]; ?>"></span>
                            <?php endif; ?>
                            <?php echo $line['title']; ?>
                        </label>
                    </th>
                    <td colspan="2">
                        <?php
                        if ($line['type'] == 'custom') :
                            require_once $line['path'];
                        elseif ($line['type'] == 'select') :
                            $options = $line['options'];
                            // Check if this is the origin city selector
                            if ($key == 'origin') :
                                // Determine if user has free license  
                                $is_free_license = ($validation['type'] ?? '') == 'free';
                                
                                // Set variables for the field component
                                $field_name = 'agenwebsite_shipping[origin]';
                                $field_id = 'origin';
                                $current_value = $value;
                                $required = false;
                                $description = $line['description'] ?? '';
                                
                                // Include the reusable origin city field component
                                include aw_shipping_plugin_path() . '/views/fields/field-origin-city.php';
                            else : 
                                // Regular select dropdown for other fields
                                echo '<select ' . ($disabled_section ? 'readonly' : '') . ' class="auto-confirm-select select2 '. ($line['class'] ?? '') .'" name="agenwebsite_shipping[' . $key . ']" id="' . $key . '">';
                                foreach ($options as $opt_key => $option) :
                                    echo '<option value="' . $opt_key . '" ' . selected($value, $opt_key, false) . '>' . $option . '</option>';
                                endforeach;
                                echo '</select>';
                            endif;
                            ?>
                        <?php elseif ($line['type'] == 'checkbox') :
                            // Normalize legacy boolean/int storage (e.g. AJAX feature toggles) to yes/no for display.
                            if ($value === true || $value === 1 || $value === '1') {
                                $value = 'yes';
                            } elseif ($value === false || $value === 0 || $value === '0') {
                                $value = 'no';
                            }
                            ?>
                        <input type="hidden" name="agenwebsite_shipping[<?php echo $key; ?>]" value="no">
                        <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                name="agenwebsite_shipping[<?php echo $key; ?>]" type="<?php echo $line['type']; ?>"
                                id="<?php echo $key; ?>"
                                value="yes" <?php checked($value, 'yes', true); ?>>

                            <?php if (!empty($line['label'])) : ?>
                            <label for="<?php echo $key; ?>"><span
                                        class="description"><?php echo $line['label']; ?></span></label>
                        <?php endif; ?>
                        <?php elseif ($line['type'] == 'color') : ?>
                            <span class="aw-color-field">
                                <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                        type="color"
                                        id="<?php echo $key; ?>_swatch" value="<?php echo esc_attr($value); ?>"
                                        class="color-picker aw-color-swatch"
                                    <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>
                                        autocomplete="off">
                                <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                        name="agenwebsite_shipping[<?php echo $key; ?>]" type="text"
                                        id="<?php echo $key; ?>" value="<?php echo esc_attr($value); ?>"
                                        class="aw-color-hex" placeholder="#ff7f00" maxlength="7" spellcheck="false"
                                    <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>
                                        autocomplete="off">
                            </span>
                        <?php elseif ($line['type'] == 'help_section') : ?>
                            <div class="help-section-content">
                                <?php echo $line['description']; ?>
                            </div>
                        <?php elseif ($line['type'] == 'preview') : ?>
                            <?php $preview_type = $line['preview_type'] ?? 'instant'; ?>
                            <div id="<?php echo $key; ?>_container" class="aw-frontend-preview">
                                <div class="preview-container">
                                    <h4><?php echo $preview_type == 'pinpoint' ? 'Pinpoint Selector Preview' : 'Instant Courier Preview'; ?></h4>
                                    <div class="preview-content" id="<?php echo $key; ?>_content">
                                        <?php if ($preview_type == 'pinpoint') : ?>
                                            <div class="aw-pinpoint-preview">
                                                <button class="aw-pinpoint-button">📍 Set Delivery Location</button>
                                                <div class="aw-pinpoint-modal-preview">
                                                    <div class="modal-header">
                                                        <span>Choose Delivery Location</span>
                                                        <button class="modal-close">×</button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="map-search-box">
                                                            <input type="text" placeholder="Search for location..." class="location-search">
                                                        </div>
                                                        <div class="map-placeholder">
                                                            <div class="map-marker">📍</div>
                                                            <p>Interactive Map Preview</p>
                                                        </div>
                                                        <div class="location-info">
                                                            <p><strong>Selected Location:</strong></p>
                                                            <p class="address-text">Jl. Sudirman No. 123, Jakarta Pusat</p>
                                                        </div>
                                                        <div class="modal-actions">
                                                            <button class="btn-cancel">Cancel</button>
                                                            <button class="btn-confirm">Confirm Location</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php else : ?>
                                            <button class="aw-instant-button">⚡ Select Instant Courier</button>
                                            <div class="aw-instant-modal-preview">
                                                <div class="modal-header">Choose Instant Courier</div>
                                                <div class="modal-body">
                                                    <div class="courier-option">
                                                        <div class="courier-icon">🏍️</div>
                                                        <div class="courier-info">
                                                            <h5>GoSend - Same Day</h5>
                                                            <p>Delivered within 4 hours</p>
                                                            <span class="price">Rp 15,000</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <button type="button" class="aw-button preview-refresh" onclick="refreshPreview('<?php echo $preview_type; ?>')">🔄 Refresh Preview</button>
                                </div>
                            </div>
                        <?php elseif ($line['type'] == 'test_button') : ?>
                            <span class="description"><?php esc_html_e('No API key is required. Maps features use OpenStreetMap.', 'agenwebsite-shipping'); ?></span>
                        <?php elseif ($line['type'] == 'textarea'): ?>
                            <textarea <?php echo($disabled_section ? 'readonly' : ''); ?> name="agenwebsite_shipping[<?php echo $key; ?>]"
                                                                                          id="<?php echo $key; ?>"
                                                                                          class="regular-text <?php echo $line['id']; ?>"
                                                                                          autocomplete="off"
                                                                                          rows="8" <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>><?php echo stripcslashes($value); ?></textarea>
                        <?php elseif ($line['type'] == 'select2'):
                        $value = empty($value) ? [] : $value; ?>
                            <select <?php echo($disabled_section ? 'readonly' : ''); ?> class="select2"
                                                                                        name="agenwebsite_shipping[<?php echo $key; ?>][]"
                                                                                        id="<?php echo $key; ?>"
                                                                                        multiple>
                                <?php foreach ($line['options'] as $opt_key => $option) : ?>
                                    <option value="<?php echo $opt_key; ?>" <?php echo in_array($opt_key, $value) ? 'selected' : ''; ?>><?php echo $option; ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($line['type'] == 'courier_service'): ?>
                            <table class="widefat wc_input_table sortable" style="max-width: 800px;">
                                <thead>
                                <tr>
                                    <th class="sort">&nbsp;</th>
                                    <th>Nama
                                        Pengiriman <?php echo aw_shipping_help_tip('Metode pengiriman yang digunakan.'); ?></th>
                                    <th>Tambahan
                                        Biaya <?php echo aw_shipping_help_tip('Biaya tambahan, bisa disetting untuk tambahan biaya packing dan lain-lain.'); ?></th>
                                    <th style="width:14%;text-align:center;">Aktifkan</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $i = 0;
                                $services = aw_shipping_data('services');
                                $saved_services = $data['services'] ?? [];

                                $shipping_courier = $data['courier'] ?? [];
                                foreach ($services as $service) :
                                    $options_service = [];
                                    foreach ($saved_services as $line) {
                                        if ($line['courier_id'] == $service['courier_id']) {
                                            $options_service = $line;
                                            break;
                                        }
                                    }

                                    $additionalStyle = '';
                                    $additionalAttrb = '';
                                    $service['is_premium'] = (isset($service['is_premium']) ? $service['is_premium'] : 1);
                                    if (!in_array($service['courier'], $shipping_courier))
                                        $additionalStyle .= 'display: none;';

                                    $service_name = isset($options_service['name']) ? $options_service['name'] : $service['name'];
                                    $service_enable = isset($options_service['enable']) ? $options_service['enable'] : $service['enable'];
                                    $service_extra_cost = isset($options_service['extra_cost']) ? $options_service['extra_cost'] : $service['extra_cost'];

                                    $html = '';
                                    $html .= '<tr class="service" style="' . $additionalStyle . '">';
                                    $html .= '<td class="sort" ' . $additionalAttrb . '></td>';
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . esc_attr($service_name) . '" name="agenwebsite_shipping[services][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . esc_attr($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services][' . $i . '][extra_cost]" /></td>';
                                    $html .= '<td style="text-align:center;">
                                            <input ' . $additionalAttrb . ' type="checkbox" value="1" ' . checked($service_enable ?? 0, 1, FALSE) . ' name="agenwebsite_shipping[services][' . $i . '][enable]" />
                                            <input type="hidden" value="' . $service['courier_id'] . '" name="agenwebsite_shipping[services][' . $i . '][courier_id]" />
                                            <input type="hidden" value="' . $service['courier'] . '" name="agenwebsite_shipping[services][' . $i . '][courier]" />
                                            <input type="hidden" value="' . $service['is_premium'] . '" name="agenwebsite_shipping[services][' . $i . '][is_premium]" />
                                        </td>';
                                    $html .= '</tr>';

                                    echo $html;
                                    $i++;
                                endforeach;
                                ?>

                                <?php if (empty($shipping_courier)) : ?>
                                    <tr>
                                        <td colspan="4" style="padding: 20px;text-align: center;">Harap pilih layanan
                                            kurir terlebih dahulu
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        <?php elseif ($line['type'] == 'courier_instant_service'): ?>
                            <table class="widefat wc_input_table sortable" style="max-width: 800px;">
                                <thead>
                                <tr>
                                    <th class="sort">&nbsp;</th>
                                    <th>Nama
                                        Pengiriman <?php echo aw_shipping_help_tip('Metode pengiriman yang digunakan.'); ?></th>
                                    <th>Tambahan
                                        Biaya <?php echo aw_shipping_help_tip('Biaya tambahan, bisa disetting untuk tambahan biaya packing dan lain-lain.'); ?></th>
                                    <th style="width:14%;text-align:center;">Aktifkan</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $i = 0;
                                $services = aw_shipping_data('services-instant');
                                $saved_services = $data['services_instant'] ?? [];

                                $shipping_courier = $data['courier_instant'] ?? [];
                                $visible_instant_rows = 0;
                                foreach ($services as $service) :
                                    $options_service = [];
                                    foreach ($saved_services as $line) {
                                        if ($line['courier_id'] == $service['courier_id']) {
                                            $options_service = $line;
                                            break;
                                        }
                                    }

                                    $additionalStyle = '';
                                    $additionalAttrb = '';
                                    $service['is_premium'] = (isset($service['is_premium']) ? $service['is_premium'] : 1);
                                    $row_visible = in_array($service['courier'], $shipping_courier);
                                    if (!$row_visible)
                                        $additionalStyle .= 'display: none;';
                                    else
                                        $visible_instant_rows++;

                                    $service_name = isset($options_service['name']) ? $options_service['name'] : $service['name'];
                                    $service_enable = isset($options_service['enable']) ? $options_service['enable'] : $service['enable'];
                                    $service_extra_cost = isset($options_service['extra_cost']) ? $options_service['extra_cost'] : $service['extra_cost'];

                                    $html = '';
                                    $html .= '<tr class="service" style="' . $additionalStyle . '">';
                                    $html .= '<td class="sort" ' . $additionalAttrb . '></td>';
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . esc_attr($service_name) . '" name="agenwebsite_shipping[services_instant][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . esc_attr($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services_instant][' . $i . '][extra_cost]" /></td>';
                                    $html .= '<td style="text-align:center;">
                                            <input ' . $additionalAttrb . ' type="checkbox" value="1" ' . checked($service_enable ?? 0, 1, FALSE) . ' name="agenwebsite_shipping[services_instant][' . $i . '][enable]" />
                                            <input type="hidden" value="' . $service['courier_id'] . '" name="agenwebsite_shipping[services_instant][' . $i . '][courier_id]" />
                                            <input type="hidden" value="' . $service['courier'] . '" name="agenwebsite_shipping[services_instant][' . $i . '][courier]" />
                                            <input type="hidden" value="' . $service['is_premium'] . '" name="agenwebsite_shipping[services_instant][' . $i . '][is_premium]" />
                                        </td>';
                                    $html .= '</tr>';

                                    echo $html;
                                    $i++;
                                endforeach;
                                ?>

                                <?php if (empty($visible_instant_rows)) : ?>
                                    <tr>
                                        <td colspan="4" style="padding: 20px;text-align: center;">Harap pilih layanan
                                            kurir terlebih dahulu
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                            <p class="description" style="max-width: 800px;">
                                <strong>Paxel Instant</strong> (GoSend lewat Paxel) tampil di sini bila kurir Paxel dipilih pada Pilih Kurir Instan di atas. Seperti kurir instan lain, layanan ini hanya muncul di checkout saat Kurir Instan aktif, sesuai Jadwal Operasional, dan pembeli sudah memilih titik lokasi.
                            </p>
                        <?php elseif ($line['type'] == 'courier_international_service'): ?>
                            <table class="widefat wc_input_table sortable" style="max-width: 800px;">
                                <thead>
                                <tr>
                                    <th class="sort">&nbsp;</th>
                                    <th>Nama
                                        Pengiriman <?php echo aw_shipping_help_tip('Metode pengiriman yang digunakan.'); ?></th>
                                    <th>Tambahan
                                        Biaya <?php echo aw_shipping_help_tip('Biaya tambahan, bisa disetting untuk tambahan biaya packing dan lain-lain.'); ?></th>
                                    <th style="width:14%;text-align:center;">Aktifkan</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $i = 0;
                                $services = aw_shipping_data('services-international');
                                $saved_services = $data['services_international'] ?? [];

                                $shipping_courier = $data['courier_international'] ?? [];
                                foreach ($services as $service) :
                                    $options_service = [];
                                    foreach ($saved_services as $line) {
                                        if ($line['courier_id'] == $service['courier_id']) {
                                            $options_service = $line;
                                            break;
                                        }
                                    }

                                    $additionalStyle = '';
                                    $additionalAttrb = '';
                                    $service['is_premium'] = (isset($service['is_premium']) ? $service['is_premium'] : 1);
                                    if (!in_array($service['courier'], $shipping_courier))
                                        $additionalStyle .= 'display: none;';

                                    $service_name = isset($options_service['name']) ? $options_service['name'] : $service['name'];
                                    $service_enable = isset($options_service['enable']) ? $options_service['enable'] : $service['enable'];
                                    $service_extra_cost = isset($options_service['extra_cost']) ? $options_service['extra_cost'] : $service['extra_cost'];

                                    $html = '';
                                    $html .= '<tr class="service" style="' . $additionalStyle . '">';
                                    $html .= '<td class="sort" ' . $additionalAttrb . '></td>';
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . esc_attr($service_name) . '" name="agenwebsite_shipping[services_international][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . esc_attr($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services_international][' . $i . '][extra_cost]" /></td>';
                                    $html .= '<td style="text-align:center;">
                                            <input ' . $additionalAttrb . ' type="checkbox" value="1" ' . checked($service_enable ?? 0, 1, FALSE) . ' name="agenwebsite_shipping[services_international][' . $i . '][enable]" />
                                            <input type="hidden" value="' . $service['courier_id'] . '" name="agenwebsite_shipping[services_international][' . $i . '][courier_id]" />
                                            <input type="hidden" value="' . $service['courier'] . '" name="agenwebsite_shipping[services_international][' . $i . '][courier]" />
                                            <input type="hidden" value="' . $service['is_premium'] . '" name="agenwebsite_shipping[services_international][' . $i . '][is_premium]" />
                                        </td>';
                                    $html .= '</tr>';

                                    echo $html;
                                    $i++;
                                endforeach;
                                ?>

                                <?php if (empty($shipping_courier)) : ?>
                                    <tr>
                                        <td colspan="4" style="padding: 20px;text-align: center;">Harap pilih layanan
                                            kurir terlebih dahulu
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        <?php elseif ($line['type'] == 'courier') :
                            // Set variables for the courier selector field component
                            $field_name = 'agenwebsite_shipping[courier][]';
                            $field_id = 'agenwebsite_shipping_courier';
                            $selected_couriers = $data['courier'] ?? [];
                            $is_free_license = aw_shipping_has_courier_limit();
                            $list_courier = aw_shipping_data('couriers');
                            $description = $line['description'] ?? '';
                            
                            // Include the reusable courier selector field component
                            include aw_shipping_plugin_path() . '/views/fields/field-courier-selector.php';
                        ?>
                        <?php elseif ($line['type'] == 'courier_instant') :
                            // Set variables for the courier selector field component
                            $field_name = 'agenwebsite_shipping[courier_instant][]';
                            $field_id = 'agenwebsite_shipping_courier_instant';
                            $selected_couriers = $data['courier_instant'] ?? [];
                            $is_free_license = false; // Instant courier is premium only
                            $list_courier = aw_shipping_data('courier-instant');
                            $description = $line['description'] ?? '';
                            
                            // Include the reusable courier selector field component
                            include aw_shipping_plugin_path() . '/views/fields/field-courier-selector.php';
                        ?>
                        <?php elseif ($line['type'] == 'courier_international') :
                            // Set variables for the courier selector field component
                            $field_name = 'agenwebsite_shipping[courier_international][]';
                            $field_id = 'agenwebsite_shipping_courier_international';
                            $selected_couriers = $data['courier_international'] ?? [];
                            $is_free_license = false; // International courier is premium only
                            $list_courier = aw_shipping_data('courier-international');
                            $description = $line['description'] ?? '';
                            
                            // Include the reusable courier selector field component
                            include aw_shipping_plugin_path() . '/views/fields/field-courier-selector.php';
                        ?>
                        <?php elseif ($line['type'] == 'google_maps') :
                        $default_latitude = !empty($data['position_latitude']) ? $data['position_latitude'] : '-6.1753917';
                        $default_longitude = !empty($data['position_longitude']) ? $data['position_longitude'] : '106.8271533';
                        $tile_provider = $data['maps_tile_provider'] ?? 'openstreetmap';
                        $has_coordinates = !empty($data['position_latitude']) && !empty($data['position_longitude']);
                        ?>

                        <!-- Map Display Container -->
                        <div id="aw-admin-map-container" class="aw-admin-map-container <?php echo $has_coordinates ? 'has-coordinates' : 'empty-state'; ?>">
                            <?php if ($has_coordinates) : ?>
                                <!-- Mini Map Display -->
                                <div class="aw-admin-mini-map" data-lat="<?php echo esc_attr($default_latitude); ?>" data-lng="<?php echo esc_attr($default_longitude); ?>">
                                    <div class="aw-map-canvas" id="admin_mini_map"></div>
                                    <div class="aw-map-overlay">
                                        <div class="aw-map-info">
                                            <span class="dashicons dashicons-location"></span>
                                            <span class="aw-map-coords">Lat: <?php echo number_format((float)$default_latitude, 6); ?>, Lng: <?php echo number_format((float)$default_longitude, 6); ?></span>
                                        </div>
                                        <button type="button" class="aw-button aw-map-button" id="aw-change-location-btn">
                                            <span class="dashicons dashicons-location-alt"></span> Ubah Lokasi
                                        </button>
                                    </div>
                                </div>
                            <?php else : ?>
                                <!-- Empty State -->
                                <div class="aw-map-empty">
                                    <div class="aw-map-text">
                                        <h4>Tentukan Lokasi Toko</h4>
                                        <p>Klik tombol di bawah untuk menandai lokasi toko Anda di peta</p>
                                    </div>
                                    <button type="button" class="aw-button aw-button-primary aw-map-button" id="aw-select-location-btn">
                                        <span class="dashicons dashicons-location"></span> Pilih Lokasi di Peta
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Modal Popup for Map Selection -->
                        <div id="aw-map-modal" class="aw-map-modal" style="display: none;">
                            <div class="aw-map-modal-overlay"></div>
                            <div class="aw-map-modal-content">
                                <div class="aw-map-modal-header">
                                    <h3>Pilih Lokasi Toko</h3>
                                    <button type="button" class="aw-map-modal-close">&times;</button>
                                </div>
                                <div class="aw-map-modal-body">
                                    <div class="aw-map-search-row">
                                        <input id="pac-input" class="controls" type="text" placeholder="Cari lokasi..." autocomplete="false" data-1p-ignore/>
                                        <button type="button" id="aw-map-search-btn" class="aw-button aw-button-primary aw-map-search-btn" aria-label="Cari">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <circle cx="11" cy="11" r="8"></circle>
                                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                            </svg>
                                            Cari
                                        </button>
                                    </div>
                                    <small class="aw-map-search-hint">Minimal 3 karakter, lalu klik Cari atau tekan Enter</small>
                                    <div id="aw-search-results" class="aw-search-results"></div>
                                    <div id="maps" style="width: 100%; height: 400px; position: relative;"></div>
                                </div>
                                <div class="aw-map-modal-footer">
                                    <button type="button" class="aw-button aw-map-locate-btn">
                                        <span class="dashicons dashicons-location"></span> Gunakan Lokasi Saya
                                    </button>
                                    <button type="button" class="aw-button aw-map-cancel-btn">Batal</button>
                                    <button type="button" class="aw-button aw-button-primary aw-map-confirm-btn">
                                        Pilih Titik
                                    </button>
                                </div>
                            </div>
                        </div>

                        <style>
                            /* Admin Map Container Styles */
                            .aw-admin-map-container {
                                margin-top: 10px;
                                cursor: pointer;
                                transition: all 0.3s ease;
                            }
                            
                            .aw-admin-map-container:hover {
                                opacity: 0.9;
                            }
                            
                            .aw-admin-map-container.empty-state .aw-map-empty {
                                background: #f8f9fa;
                                border: 2px dashed #ddd;
                                border-radius: 8px;
                                padding: 40px;
                                text-align: center;
                                transition: all 0.3s ease;
                            }
                            
                            .aw-admin-map-container.empty-state:hover .aw-map-empty {
                                border-color: #007cba;
                                background: #f0f8ff;
                            }
                            
                            .aw-map-text {
                                margin: 0 0 10px;
                            }

                            .aw-map-empty .aw-map-icon {
                                font-size: 48px;
                                color: #999;
                                margin-bottom: 20px;
                            }
                            
                            .aw-map-empty h4 {
                                margin: 0 0 10px;
                                color: #23282d;
                                font-size: 18px;
                            }
                            
                            .aw-map-empty p {
                                color: #666;
                                margin: 0 0 20px;
                            }
                            
                            /* Mini Map Styles */
                            .aw-admin-mini-map {
                                position: relative;
                                border: 1px solid #ddd;
                                border-radius: 8px;
                                overflow: hidden;
                                background: #f5f5f5;
                                transition: all 0.3s ease;
                            }
                            
                            .aw-admin-map-container.has-coordinates:hover .aw-admin-mini-map {
                                border-color: #007cba;
                                box-shadow: 0 2px 8px rgba(0, 123, 186, 0.2);
                            }
                            
                            .aw-admin-mini-map .aw-map-canvas {
                                height: 200px;
                                width: 100%;
                            }
                            
                            .aw-admin-mini-map .aw-map-overlay {
                                position: absolute;
                                bottom: 0;
                                left: 0;
                                right: 0;
                                background: rgba(255, 255, 255, 0.95);
                                padding: 10px 15px;
                                display: flex;
                                justify-content: space-between;
                                align-items: center;
                                border-top: 1px solid #ddd;
                                z-index: 99999;
                            }
                            
                            .aw-map-info {
                                display: flex;
                                align-items: center;
                                gap: 8px;
                                color: #555;
                                font-size: 13px;
                            }
                            
                            /* Modal Styles */
                            .aw-map-modal {
                                position: fixed;
                                top: 0;
                                left: 0;
                                right: 0;
                                bottom: 0;
                                z-index: 100000;
                            }
                            
                            .aw-map-modal-overlay {
                                position: absolute;
                                top: 0;
                                left: 0;
                                right: 0;
                                bottom: 0;
                                background: rgba(0, 0, 0, 0.7);
                            }
                            
                            .aw-map-modal-content {
                                position: absolute;
                                top: 50%;
                                left: 50%;
                                transform: translate(-50%, -50%);
                                background: #fff;
                                border-radius: 8px;
                                width: 90%;
                                max-width: 800px;
                                max-height: 90vh;
                                display: flex;
                                flex-direction: column;
                                box-shadow: 0 5px 25px rgba(0, 0, 0, 0.3);
                            }
                            
                            .aw-map-modal-header {
                                padding: 20px;
                                border-bottom: 1px solid #ddd;
                                display: flex;
                                justify-content: space-between;
                                align-items: center;
                            }
                            
                            .aw-map-modal-header h3 {
                                margin: 0;
                                font-size: 20px;
                                color: #23282d;
                            }
                            
                            .aw-map-modal-close {
                                background: none;
                                border: none;
                                font-size: 30px;
                                color: #999;
                                cursor: pointer;
                                padding: 0;
                                width: 30px;
                                height: 30px;
                                display: flex;
                                align-items: center;
                                justify-content: center;
                            }
                            
                            .aw-map-modal-close:hover {
                                color: #666;
                            }
                            
                            .aw-map-modal-body {
                                padding: 20px;
                                flex: 1;
                                overflow: auto;
                                position: relative;
                            }
                            
                            .aw-map-modal-footer {
                                padding: 15px 20px;
                                border-top: 1px solid #ddd;
                                display: flex;
                                justify-content: flex-end;
                                gap: 10px;
                            }

                            /* Push the GPS button to the left, keep Batal/Pilih Titik on the right */
                            .aw-map-locate-btn {
                                margin-right: auto;
                                display: inline-flex;
                                align-items: center;
                                gap: 4px;
                            }

                            .aw-map-locate-btn .dashicons {
                                font-size: 16px;
                                width: 16px;
                                height: 16px;
                                line-height: 16px;
                            }
                            
                            /* Search Input Styles */
                            .aw-map-search-row {
                                display: flex;
                                width: 100%;
                                box-sizing: border-box;
                                gap: 8px;
                                margin-bottom: 6px;
                            }

                            #pac-input {
                                background-color: #fff;
                                font-size: 14px;
                                font-weight: 300;
                                padding: 10px 12px;
                                text-overflow: ellipsis;
                                flex: 1;
                                min-width: 0;
                                border: 1px solid #ddd;
                                border-radius: 4px;
                                box-sizing: border-box;
                            }
                            
                            #pac-input:focus {
                                outline: none;
                                border-color: #007cba;
                                box-shadow: 0 0 0 1px #007cba;
                            }

                            .aw-map-search-btn {
                                display: inline-flex;
                                align-items: center;
                                gap: 6px;
                                white-space: nowrap;
                                flex-shrink: 0;
                            }

                            .aw-map-search-hint {
                                display: block;
                                margin-bottom: 15px;
                                color: #666;
                                font-size: 12px;
                            }
                            
                            .aw-search-results {
                                background: #fff;
                                border: 1px solid #ddd;
                                border-radius: 4px;
                                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                                max-height: 200px;
                                overflow-y: auto;
                                position: absolute;
                                margin-bottom: 10px;
                                display: none;    
                                width: 100%;
                                z-index: 10000;
                                top: 60px;
                                left: 20px;
                                max-width: 758px;
                                min-width: 400px;
                            }
                            
                            .aw-search-result {
                                padding: 10px;
                                cursor: pointer;
                                border-bottom: 1px solid #eee;
                            }
                            
                            .aw-search-result:hover {
                                background-color: #f5f5f5;
                            }
                            
                            .aw-search-result:last-child {
                                border-bottom: none;
                            }
                            
                            .aw-search-result-title {
                                font-weight: bold;
                                margin-bottom: 4px;
                            }
                            
                            .aw-search-result-address {
                                font-size: 13px;
                                color: #666;
                            }
                            
                            .aw-search-loading {
                                padding: 20px;
                                text-align: center;
                                color: #666;
                            }
                            </style>

                            <script type="text/javascript">
                                var AWAdminMap = {
                                    map: null,
                                    marker: null,
                                    miniMap: null,
                                    modalOpen: false,
                                    
                                    init: function() {
                                        var self = this;
                                        
                                        // Initialize mini map if coordinates exist
                                        <?php if ($has_coordinates) : ?>
                                        self.initMiniMap(<?php echo $default_latitude; ?>, <?php echo $default_longitude; ?>);
                                        <?php endif; ?>
                                        
                                        // Bind events
                                        self.bindEvents();
                                    },
                                    
                                    initMiniMap: function(lat, lng) {
                                        if (this.miniMap) return;
                                        
                                        // Create mini map
                                        this.miniMap = L.map('admin_mini_map', {
                                            center: [lat, lng],
                                            zoom: 15,
                                            zoomControl: false,
                                            attributionControl: false,
                                            dragging: false,
                                            touchZoom: false,
                                            doubleClickZoom: false,
                                            scrollWheelZoom: false,
                                            boxZoom: false,
                                            keyboard: false
                                        });
                                        
                                        // Add tile layer
                                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                            maxZoom: 19
                                        }).addTo(this.miniMap);
                                        
                                        // Add marker
                                        L.marker([lat, lng]).addTo(this.miniMap);
                                    },
                                    
                                    bindEvents: function() {
                                        var self = this;
                                        
                                        // Make entire container clickable (like frontend)
                                        jQuery(document).on('click', '#aw-admin-map-container', function(e) {
                                            // Don't trigger if clicking on buttons inside (they have their own handlers)
                                            if (!jQuery(e.target).closest('button').length) {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                self.openModal();
                                            }
                                        });
                                        
                                        // Open modal buttons (specific button handlers)
                                        jQuery(document).on('click', '#aw-select-location-btn, #aw-change-location-btn', function(e) {
                                            e.preventDefault();
                                            e.stopPropagation();
                                            self.openModal();
                                        });
                                        
                                        // Close modal buttons
                                        jQuery(document).on('click', '.aw-map-modal-close, .aw-map-cancel-btn', function() {
                                            self.closeModal();
                                        });
                                        
                                        // Close on overlay click
                                        jQuery(document).on('click', '.aw-map-modal-overlay', function() {
                                            self.closeModal();
                                        });
                                        
                                        // Confirm selection
                                        jQuery(document).on('click', '.aw-map-confirm-btn', function() {
                                            self.confirmSelection();
                                        });

                                        // "Gunakan Lokasi Saya" GPS button
                                        jQuery(document).on('click', '.aw-map-locate-btn', function(e) {
                                            e.preventDefault();
                                            self.useMyLocation();
                                        });

                                        // Search only runs on explicit "Cari" click or Enter, not while typing
                                        jQuery(document).on('click', '#aw-map-search-btn', function(e) {
                                            e.preventDefault();
                                            self.triggerSearch();
                                        });

                                        jQuery(document).on('keydown', '#pac-input', function(e) {
                                            if (e.keyCode === 13) {
                                                e.preventDefault();
                                                self.triggerSearch();
                                            }
                                        });
                                        
                                        // Make latitude/longitude fields readonly
                                        jQuery("#position_latitude, #position_longitude").attr("readonly", true);
                                    },

                                    triggerSearch: function() {
                                        var query = jQuery('#pac-input').val().trim();
                                        if (query.length < 3) {
                                            jQuery('#aw-search-results').html('<div class="aw-search-loading">Minimal 3 karakter</div>').show();
                                            return;
                                        }
                                        this.searchLocation(query);
                                    },
                                    
                                    openModal: function() {
                                        var self = this;
                                        jQuery('#aw-map-modal').fadeIn(300);
                                        this.modalOpen = true;
                                        
                                        // Initialize map if not already done
                                        if (!this.map) {
                                            setTimeout(function() {
                                                self.initModalMap();
                                            }, 100);
                                        } else {
                                            // Refresh map size
                                            setTimeout(function() {
                                                self.map.invalidateSize();
                                            }, 100);
                                        }
                                    },
                                    
                                    closeModal: function() {
                                        jQuery('#aw-map-modal').fadeOut(300);
                                        this.modalOpen = false;
                                        jQuery('#aw-search-results').hide().empty();
                                    },
                                    
                                    initModalMap: function() {
                                        var self = this;
                                        var currentLat = jQuery('#position_latitude').val() || <?php echo $default_latitude; ?>;
                                        var currentLng = jQuery('#position_longitude').val() || <?php echo $default_longitude; ?>;
                                        var myLatLng = [parseFloat(currentLat), parseFloat(currentLng)];
                                        
                                        // Create map
                                        this.map = L.map('maps').setView(myLatLng, 15);
                                        
                                        // Add tile layer based on provider
                                        <?php if ($tile_provider == 'cartodb') : ?>
                                        L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png', {
                                            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>',
                                            maxZoom: 19
                                        }).addTo(this.map);
                                        <?php elseif ($tile_provider == 'stamen') : ?>
                                        L.tileLayer('https://stamen-tiles-{s}.a.ssl.fastly.net/toner/{z}/{x}/{y}.png', {
                                            attribution: 'Map tiles by <a href="http://stamen.com">Stamen Design</a>, under <a href="http://creativecommons.org/licenses/by/3.0">CC BY 3.0</a>. Data by <a href="http://openstreetmap.org">OpenStreetMap</a>, under <a href="http://www.openstreetmap.org/copyright">ODbL</a>.',
                                            maxZoom: 19
                                        }).addTo(this.map);
                                        <?php else : ?>
                                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                                            maxZoom: 19
                                        }).addTo(this.map);
                                        <?php endif; ?>
                                        
                                        // Add draggable marker
                                        this.marker = L.marker(myLatLng, {draggable: true}).addTo(this.map);
                                        
                                        // Get initial address
                                        this.getAddressFromAPI(myLatLng[0], myLatLng[1]);
                                        
                                        // Handle search result selection
                                        jQuery(document).on('click', '.aw-search-result', function() {
                                            var lat = parseFloat(jQuery(this).data('lat'));
                                            var lng = parseFloat(jQuery(this).data('lng'));
                                            var description = jQuery(this).data('description');
                                            
                                            self.map.setView([lat, lng], 17);
                                            self.marker.setLatLng([lat, lng]);
                                            jQuery('#pac-input').val(description);
                                            jQuery('#aw-search-results').hide();
                                        });
                                        
                                        // Map drag event
                                        this.map.on('drag', function(e) {
                                            var center = self.map.getCenter();
                                            self.marker.setLatLng(center);
                                        });
                                        
                                        // Marker drag event
                                        this.marker.on('dragend', function(e) {
                                            var position = e.target.getLatLng();
                                            self.map.setView(position);
                                        });
                                        
                                        // Add location button
                                        this.addLocationButton();
                                    },
                                    
                                    searchLocation: function(keyword) {
                                        jQuery('#aw-search-results').html('<div class="aw-search-loading">Searching...</div>').show();
                                        
                                        jQuery.ajax({
                                            url: 'https://api-public.agenwebsite.com/v1/shipping/location',
                                            method: 'POST',
                                            contentType: 'application/json',
                                            data: JSON.stringify({ keyword: keyword }),
                                            success: function(response) {
                                                if (response.data && response.data.length > 0) {
                                                    var resultsHtml = '';
                                                    response.data.forEach(function(location) {
                                                        resultsHtml += '<div class="aw-search-result" data-lat="' + location.lat + '" data-lng="' + location.lng + '" data-description="' + location.description + '">' +
                                                            '<div class="aw-search-result-title">' + location.description + '</div>' +
                                                            '<div class="aw-search-result-address">' + location.formatted_address + '</div>' +
                                                            '</div>';
                                                    });
                                                    jQuery('#aw-search-results').html(resultsHtml);
                                                } else {
                                                    jQuery('#aw-search-results').html('<div class="aw-search-loading">No results found</div>');
                                                }
                                            },
                                            error: function() {
                                                jQuery('#aw-search-results').html('<div class="aw-search-loading">Error searching location</div>');
                                            }
                                        });
                                    },
                                    
                                    addLocationButton: function() {
                                        var self = this;
                                        
                                        // Create custom control
                                        var LocationControl = L.Control.extend({
                                            options: {
                                                position: 'bottomright'
                                            },
                                            
                                            onAdd: function(map) {
                                                var container = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-custom');
                                                
                                                container.style.backgroundColor = 'white';
                                                container.style.width = '40px';
                                                container.style.height = '40px';
                                                container.style.cursor = 'pointer';
                                                container.style.display = 'flex';
                                                container.style.alignItems = 'center';
                                                container.style.justifyContent = 'center';
                                                container.style.borderRadius = '2px';
                                                container.style.boxShadow = '0 1px 4px rgba(0,0,0,0.3)';
                                                
                                                container.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M12 1v6m0 6v6m11-11h-6m-6 0H1"></path></svg>';
                                                
                                                container.onclick = function() {
                                                    self.useMyLocation();
                                                };

                                                return container;
                                            }
                                        });

                                        this.map.addControl(new LocationControl());
                                    },

                                    // Shared GPS helper used by both the in-map crosshair control
                                    // and the "Gunakan Lokasi Saya" footer button.
                                    useMyLocation: function() {
                                        var self = this;
                                        if (!navigator.geolocation) {
                                            self.showError('Peramban Anda tidak mendukung geolokasi');
                                            return;
                                        }
                                        navigator.geolocation.getCurrentPosition(function(position) {
                                            if (!self.map || !self.marker) return;
                                            var latLng = [position.coords.latitude, position.coords.longitude];
                                            self.map.setView(latLng, 17);
                                            self.marker.setLatLng(latLng);
                                            self.getAddressFromAPI(latLng[0], latLng[1]);
                                        }, function(error) {
                                            var message = 'Tidak dapat mengambil lokasi Anda';
                                            if (error.code === error.PERMISSION_DENIED) {
                                                message = 'Akses lokasi ditolak. Aktifkan layanan lokasi pada peramban Anda.';
                                            }
                                            self.showError(message);
                                        });
                                    },
                                    
                                    confirmSelection: function() {
                                        if (!this.marker) return;
                                        
                                        var position = this.marker.getLatLng();
                                        var lat = position.lat;
                                        var lng = position.lng;
                                        
                                        // Update hidden fields
                                        jQuery('#position_latitude').val(lat);
                                        jQuery('#position_longitude').val(lng);
                                        
                                        // Update display
                                        this.updateMapDisplay(lat, lng);
                                        
                                        // Close modal
                                        this.closeModal();
                                        
                                        // Show success message
                                        this.showSuccess('Lokasi toko berhasil diperbarui!');
                                    },
                                    
                                    updateMapDisplay: function(lat, lng) {
                                        var self = this;
                                        var container = jQuery('#aw-admin-map-container');
                                        
                                        // Update container class
                                        container.removeClass('empty-state').addClass('has-coordinates');
                                        
                                        // Create mini map HTML
                                        var miniMapHtml = '<div class="aw-admin-mini-map" data-lat="' + lat + '" data-lng="' + lng + '">' +
                                            '<div class="aw-map-canvas" id="admin_mini_map"></div>' +
                                            '<div class="aw-map-overlay">' +
                                            '<div class="aw-map-info">' +
                                            '<span class="dashicons dashicons-location"></span>' +
                                            '<span class="aw-map-coords">Lat: ' + lat.toFixed(6) + ', Lng: ' + lng.toFixed(6) + '</span>' +
                                            '</div>' +
                                            '<button type="button" class="aw-button aw-map-button" id="aw-change-location-btn">' +
                                            '<span class="dashicons dashicons-location-alt"></span> Ubah Lokasi' +
                                            '</button>' +
                                            '</div>' +
                                            '</div>';
                                        
                                        // Replace content
                                        container.html(miniMapHtml);
                                        
                                        // Reinitialize mini map
                                        setTimeout(function() {
                                            self.miniMap = null;
                                            self.initMiniMap(lat, lng);
                                            
                                            // Rebind change location button
                                            jQuery('#aw-change-location-btn').on('click', function() {
                                                self.openModal();
                                            });
                                        }, 100);
                                    },
                                    
                                    getAddressFromAPI: function(lat, lng) {
                                        // Optional: Get address from API and update search input
                                    },
                                    
                                    showSuccess: function(message) {
                                        var successHtml = '<div class="notice notice-success is-dismissible aw-map-notice" style="margin: 10px 0;">' +
                                            '<p><strong>' + message + '</strong></p>' +
                                            '</div>';

                                        jQuery('#aw-admin-map-container').before(successHtml);

                                        setTimeout(function() {
                                            jQuery('.aw-map-notice').fadeOut(300, function() {
                                                jQuery(this).remove();
                                            });
                                        }, 3000);
                                    },

                                    showError: function(message) {
                                        var errorHtml = '<div class="notice notice-error is-dismissible aw-map-notice" style="margin: 10px 0;">' +
                                            '<p><strong>' + message + '</strong></p>' +
                                            '</div>';

                                        jQuery('#aw-admin-map-container').before(errorHtml);

                                        setTimeout(function() {
                                            jQuery('.aw-map-notice').fadeOut(300, function() {
                                                jQuery(this).remove();
                                            });
                                        }, 4000);
                                    }
                                };
                                
                                // Initialize on document ready
                                jQuery(document).ready(function() {
                                    AWAdminMap.init();
                                });
                            </script>

                            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
                            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
                        <?php elseif ($line['type'] == 'multiselect_days') :
                            $days = [
                                0 => 'Minggu',
                                1 => 'Senin',
                                2 => 'Selasa',
                                3 => 'Rabu',
                                4 => 'Kamis',
                                5 => 'Jumat',
                                6 => 'Sabtu'
                            ];
                            $selected_days = is_array($value) ? array_map('intval', $value) : [];
                        ?>
                            <input type="hidden" name="agenwebsite_shipping[<?php echo $key; ?>]" value="">
                            <div class="aw-multiselect-days">
                                <?php foreach ($days as $day_num => $day_name) : ?>
                                    <label class="aw-day-checkbox">
                                        <input type="checkbox"
                                               name="agenwebsite_shipping[<?php echo $key; ?>][]"
                                               value="<?php echo $day_num; ?>"
                                               <?php checked(in_array($day_num, $selected_days)); ?>
                                               <?php echo $disabled_section ? 'disabled' : ''; ?>>
                                        <span class="aw-day-label"><?php echo $day_name; ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($line['type'] == 'checkbox_list') :
                            // Options-driven checkbox list. The hidden "" input posts a
                            // string when nothing is ticked, so an empty selection saves.
                            $selected_values = is_array($value) ? array_map('strval', $value) : [];
                        ?>
                            <input type="hidden" name="agenwebsite_shipping[<?php echo esc_attr($key); ?>]" value="">
                            <div class="aw-multiselect-days">
                                <?php foreach (($line['options'] ?? []) as $option_value => $option_label) : ?>
                                    <label class="aw-day-checkbox">
                                        <input type="checkbox"
                                               name="agenwebsite_shipping[<?php echo esc_attr($key); ?>][]"
                                               value="<?php echo esc_attr($option_value); ?>"
                                               <?php checked(in_array((string) $option_value, $selected_values, true)); ?>
                                               <?php echo $disabled_section ? 'disabled' : ''; ?>>
                                        <span class="aw-day-label"><?php echo esc_html($option_label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($line['type'] == 'number') : ?>
                            <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                    name="agenwebsite_shipping[<?php echo $key; ?>]" type="number"
                                    id="<?php echo $key; ?>" value="<?php echo esc_attr($value); ?>"
                                    class="regular-text"
                                    <?php if (isset($line['min'])) : ?>min="<?php echo esc_attr($line['min']); ?>"<?php endif; ?>
                                    <?php if (isset($line['max'])) : ?>max="<?php echo esc_attr($line['max']); ?>"<?php endif; ?>
                                    <?php if (isset($line['step'])) : ?>step="<?php echo esc_attr($line['step']); ?>"<?php endif; ?>
                                <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>
                                <?php echo isset($line['readonly']) && $line['readonly'] == true ? 'readonly' : ''; ?>
                                    autocomplete="off">
                        <?php elseif ($line['type'] != 'title' && $line['type'] != 'help_section') : ?>
                        <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                name="agenwebsite_shipping[<?php echo $key; ?>]" type="<?php echo $line['type']; ?>"
                                id="<?php echo $key; ?>" value="<?php echo esc_attr($value); ?>"
                                class="regular-text"
                            <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>
                            <?php echo isset($line['readonly']) && $line['readonly'] == true ? 'readonly' : ''; ?>
                                autocomplete="off">
                        <?php endif; ?>
                        <?php if (!empty($line['description'])) : ?>
                            <p class="field-description">
                                <?php if (isset($line['required']) && $line['required']) : ?>
                                    <strong class="required-text">Required:</strong>
                                <?php endif; ?>
                                <?php echo $line['description']; ?>
                            </p>
                        <?php endif; ?>
                        <?php
                        // Show warning if zipcode field and shipper postcode is different
                        if ($key === 'zipcode') :
                            $awb_settings = isset($data['awb']) ? $data['awb'] : array();
                            $shipper_postcode = isset($awb_settings['shipper']['postcode']) ? $awb_settings['shipper']['postcode'] : '';
                            if (!empty($shipper_postcode) && !empty($value) && $shipper_postcode !== $value) : ?>
                                <div class="aw-postcode-mismatch-warning">
                                    <span class="dashicons dashicons-warning"></span>
                                    <span class="warning-text">
                                        Kode Pos Asal Pengiriman (<strong><?php echo esc_html($value); ?></strong>) berbeda dengan Kode Pos pengirim (<strong><?php echo esc_html($shipper_postcode); ?></strong>) di pengaturan Informasi Pengirim.
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_shipper'); ?>">Ubah pengaturan Informasi Pengirim</a>
                                    </span>
                                </div>
                            <?php endif;
                        endif;
                        ?>
                        <?php if (isset($line['preview']) && $line['preview']) : ?>
                            <small class="preview-indicator">🎨 This setting affects the frontend preview above</small>
                        <?php endif; ?>
                        <?php if (!empty($line['placeholder'])) : ?>
                            <script>
                                document.getElementById('<?php echo $key; ?>').placeholder = '<?php echo esc_js($line['placeholder']); ?>';
                            </script>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
        </tfoot>
    </table>

    <?php
    if (!$disabled_section) : ?>
        <input type="hidden" name="page" value="agenwebsite_shipping">
        <input type="hidden" name="action" value="save">
        <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
        <input type="hidden" name="tab" value="<?php echo $tab; ?>"/>
        <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
    <?php endif; ?>
</form>

<style>
    .aw-color-field {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .aw-color-field .aw-color-swatch {
        width: 44px;
        height: 32px;
        padding: 2px;
        border: 1px solid #ccd0d4;
        border-radius: 6px;
        background: #fff;
        cursor: pointer;
    }

    .aw-color-field .aw-color-hex {
        width: 100px;
        font-family: Consolas, Monaco, monospace;
        text-transform: lowercase;
    }
</style>
<script>
    jQuery(function ($) {
        // Color fields: keep the swatch picker and the hex text input in sync.
        // The text input carries the submitted value; the swatch is a picker.
        $(document).on('input change', '.aw-color-swatch', function () {
            $(this).closest('.aw-color-field').find('.aw-color-hex').val(this.value);
        });

        // While typing: mirror to the swatch once a full 6-digit hex is present
        $(document).on('input', '.aw-color-hex', function () {
            var v = this.value.trim();
            if (/^#?[0-9a-fA-F]{6}$/.test(v)) {
                $(this).closest('.aw-color-field').find('.aw-color-swatch').val(v.charAt(0) === '#' ? v : '#' + v);
            }
        });

        // On blur: normalize "f70" / "ff7f00" / "#FF7F00" to "#ff7f00"
        $(document).on('blur change', '.aw-color-hex', function () {
            var v = this.value.trim().replace(/^#/, '');
            if (/^[0-9a-fA-F]{3}$/.test(v)) {
                v = v.charAt(0) + v.charAt(0) + v.charAt(1) + v.charAt(1) + v.charAt(2) + v.charAt(2);
            }
            if (/^[0-9a-fA-F]{6}$/.test(v)) {
                this.value = ('#' + v).toLowerCase();
                $(this).closest('.aw-color-field').find('.aw-color-swatch').val(this.value);
            }
        });
    });
</script>