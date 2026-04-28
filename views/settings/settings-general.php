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
                <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=upgrade-banner" target="_blank" class="aw-upgrade-btn">
                    <span class="dashicons dashicons-arrow-up-alt"></span>
                    UPGRADE TO PRO
                </a>
                <p class="aw-upgrade-note">Free trial 14 days</p>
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
                        <?php elseif ($line['type'] == 'checkbox') : ?>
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
                            <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                    name="agenwebsite_shipping[<?php echo $key; ?>]" type="color"
                                    id="<?php echo $key; ?>" value="<?php echo $value; ?>"
                                    class="color-picker"
                                <?php echo isset($line['disabled']) && $line['disabled'] == true ? 'disabled' : ''; ?>
                                    autocomplete="off">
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
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . $service_name . '" name="agenwebsite_shipping[services][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . ($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services][' . $i . '][extra_cost]" /></td>';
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
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . $service_name . '" name="agenwebsite_shipping[services_instant][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . ($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services_instant][' . $i . '][extra_cost]" /></td>';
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

                                <?php if (empty($shipping_courier)) : ?>
                                    <tr>
                                        <td colspan="4" style="padding: 20px;text-align: center;">Harap pilih layanan
                                            kurir terlebih dahulu
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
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
                                    $html .= '<td><input title="" ' . $additionalAttrb . ' type="text" value="' . $service_name . '" name="agenwebsite_shipping[services_international][' . $i . '][name]" /></td>';
                                    $html .= '<td><input ' . $additionalAttrb . ' type="number" value="' . ($service_extra_cost ?? 0) . '" name="agenwebsite_shipping[services_international][' . $i . '][extra_cost]" /></td>';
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
                                    <div class="aw-map-icon">
                                        <span class="dashicons dashicons-location-alt"></span>
                                    </div>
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
                                    <input id="pac-input" class="controls" type="text" placeholder="Cari lokasi..." autocomplete="false" data-1p-ignore/>
                                    <div id="aw-search-results" class="aw-search-results"></div>
                                    <div id="maps" style="width: 100%; height: 400px; position: relative;"></div>
                                </div>
                                <div class="aw-map-modal-footer">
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
                            
                            /* Search Input Styles */
                            #pac-input {
                                background-color: #fff;
                                font-size: 14px;
                                font-weight: 300;
                                padding: 10px 12px;
                                text-overflow: ellipsis;
                                width: 100%;
                                max-width: 100%;
                                border: 1px solid #ddd;
                                border-radius: 4px;
                                margin-bottom: 15px;
                                box-sizing: border-box;
                            }
                            
                            #pac-input:focus {
                                outline: none;
                                border-color: #007cba;
                                box-shadow: 0 0 0 1px #007cba;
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
                                width: 400px;
                                z-index: 10000;
                                top: 50px;
                                left: 20px;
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
                                    searchTimeout: null,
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
                                        
                                        // Make latitude/longitude fields readonly
                                        jQuery("#position_latitude, #position_longitude").attr("readonly", true);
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
                                        
                                        // Handle search input
                                        jQuery('#pac-input').on('input', function() {
                                            var query = jQuery(this).val();
                                            if (query.length >= 3) {
                                                clearTimeout(self.searchTimeout);
                                                self.searchTimeout = setTimeout(function() {
                                                    self.searchLocation(query);
                                                }, 300);
                                            } else {
                                                jQuery('#aw-search-results').hide().empty();
                                            }
                                        });
                                        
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
                                            url: 'https://api-public.agenwebsite.com/v1/shipping/location-search',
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
                                                    if (navigator.geolocation) {
                                                        navigator.geolocation.getCurrentPosition(function(position) {
                                                            var latLng = [position.coords.latitude, position.coords.longitude];
                                                            self.map.setView(latLng, 17);
                                                            self.marker.setLatLng(latLng);
                                                        });
                                                    }
                                                };
                                                
                                                return container;
                                            }
                                        });
                                        
                                        this.map.addControl(new LocationControl());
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
                            <style>
                                .aw-multiselect-days {
                                    display: flex;
                                    flex-wrap: wrap;
                                    gap: 10px;
                                    margin: 5px 0;
                                }
                                .aw-day-checkbox {
                                    display: inline-flex;
                                    align-items: center;
                                    gap: 6px;
                                    padding: 8px 12px;
                                    border: 1px solid #ddd;
                                    border-radius: 4px;
                                    cursor: pointer;
                                    transition: all 0.2s ease;
                                    background: #fff;
                                }
                                .aw-day-checkbox:hover {
                                    border-color: #007cba;
                                    background: #f0f8ff;
                                }
                                .aw-day-checkbox input:checked + .aw-day-label {
                                    color: #007cba;
                                    font-weight: 600;
                                }
                                .aw-day-checkbox:has(input:checked) {
                                    border-color: #007cba;
                                    background: #e6f3ff;
                                }
                                .aw-day-label {
                                    font-size: 13px;
                                    user-select: none;
                                }
                            </style>
                        <?php elseif ($line['type'] == 'number') : ?>
                            <input <?php echo($disabled_section ? 'readonly' : ''); ?>
                                    name="agenwebsite_shipping[<?php echo $key; ?>]" type="number"
                                    id="<?php echo $key; ?>" value="<?php echo $value; ?>"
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
                                id="<?php echo $key; ?>" value="<?php echo $value; ?>"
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
        <input type="hidden" name="tab" value="<?php echo $tab; ?>"/>
        <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
    <?php endif; ?>
</form>