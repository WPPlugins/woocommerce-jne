<?php
/**
 * Services step template - configure shipping services
 *
 * @package AgenWebsite_Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get errors
$services_error = get_transient('aw_wizard_services_error');
if ($services_error) {
    delete_transient('aw_wizard_services_error');
}

// Get current options and validation
$current_options = aw_shipping_options();
$selected_couriers = $current_options['courier'] ?? array();
$validation = aw_shipping_validate_get_license();
$type_license = $validation['type'] ?? '';

// Get all services
$all_services = aw_shipping_data('services');
$saved_services = $current_options['services'] ?? array();

// Filter services by selected couriers
$available_services = array();
foreach ($all_services as $service) {
    if (in_array($service['courier'], $selected_couriers)) {
        // Check if this service has saved configuration
        $found = false;
        foreach ($saved_services as $saved_service) {
            if ($saved_service['courier_id'] === $service['courier_id']) {
                $service['name'] = $saved_service['name'];
                $service['extra_cost'] = $saved_service['extra_cost'];
                $service['enable'] = $saved_service['enable'];
                $found = true;
                break;
            }
        }
        
        // Set defaults if not found in saved services
        if (!$found) {
            $service['extra_cost'] = isset($service['extra_cost']) ? $service['extra_cost'] : 0;
            $service['enable'] = isset($service['enable']) ? $service['enable'] : 1;
        }
        
        $available_services[] = $service;
    }
}

// Group services by courier
$services_by_courier = array();
foreach ($available_services as $service) {
    $courier = $service['courier'];
    if (!isset($services_by_courier[$courier])) {
        $services_by_courier[$courier] = array();
    }
    $services_by_courier[$courier][] = $service;
}

// Get courier names
$courier_list = aw_shipping_data('couriers');
$courier_names = array();
foreach ($courier_list as $courier) {
    $courier_names[$courier['id']] = $courier['title'];
}
?>

<div class="aw-wizard-step aw-wizard-services">
    <h2><?php esc_html_e('Pilih dan Konfigurasi Layanan Pengiriman', 'agenwebsite-shipping'); ?></h2>
    <p class="aw-wizard-description">
        <?php esc_html_e('Aktifkan layanan pengiriman yang ingin Anda tawarkan kepada pelanggan. Anda juga dapat menambahkan biaya tambahan untuk setiap layanan.', 'agenwebsite-shipping'); ?>
    </p>
    
    <?php if ($services_error) : ?>
        <div class="aw-wizard-notice aw-wizard-notice-error">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <div>
                <strong><?php esc_html_e('Error:', 'agenwebsite-shipping'); ?></strong> <?php echo esc_html($services_error); ?>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (in_array($type_license, ['free', 'lite'])) : ?>
        <div class="aw-wizard-notice aw-wizard-notice-info">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <div>
                <?php if ($type_license === 'lite') : ?>
                <strong><?php esc_html_e('Paket Lite:', 'agenwebsite-shipping'); ?></strong>
                <?php esc_html_e('Beberapa layanan premium mungkin tidak tersedia dengan Paket Lite.', 'agenwebsite-shipping'); ?>
                <?php else : ?>
                <strong><?php esc_html_e('Lisensi Gratis:', 'agenwebsite-shipping'); ?></strong>
                <?php esc_html_e('Beberapa layanan premium mungkin tidak tersedia dengan lisensi gratis.', 'agenwebsite-shipping'); ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <div class="aw-wizard-form">
        <?php 
        $service_index = 0;
        foreach ($services_by_courier as $courier_id => $services) : 
            $courier_name = isset($courier_names[$courier_id]) ? $courier_names[$courier_id] : ucfirst($courier_id);
        ?>
            <div class="aw-wizard-section">
                <h3>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="1" y="3" width="15" height="13"></rect>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                    </svg>
                    <?php echo esc_html($courier_name); ?>
                </h3>
                
                <table class="aw-wizard-services-table">
                    <thead>
                        <tr>
                            <th class="check-column">
                                <input type="checkbox" class="select-all-services" data-courier="<?php echo esc_attr($courier_id); ?>" checked>
                            </th>
                            <th><?php esc_html_e('Nama Layanan', 'agenwebsite-shipping'); ?></th>
                            <th><?php esc_html_e('Biaya Tambahan', 'agenwebsite-shipping'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $service) : 
                            $is_premium = isset($service['is_premium']) ? $service['is_premium'] : 1;
                            $is_disabled = ($type_license === 'free' && $is_premium);
                        ?>
                            <tr class="<?php echo $is_disabled ? 'disabled' : ''; ?>">
                                <td class="check-column">
                                    <input type="checkbox" 
                                           name="services[<?php echo $service_index; ?>][enable]" 
                                           value="1" 
                                           class="service-checkbox"
                                           data-courier="<?php echo esc_attr($courier_id); ?>"
                                           <?php checked($service['enable'], 1); ?>
                                           <?php echo $is_disabled ? 'disabled' : ''; ?>>
                                    <input type="hidden" name="services[<?php echo $service_index; ?>][courier_id]" value="<?php echo esc_attr($service['courier_id']); ?>">
                                    <input type="hidden" name="services[<?php echo $service_index; ?>][courier]" value="<?php echo esc_attr($service['courier']); ?>">
                                    <input type="hidden" name="services[<?php echo $service_index; ?>][is_premium]" value="<?php echo esc_attr($is_premium); ?>">
                                </td>
                                <td>
                                    <input type="text" 
                                           name="services[<?php echo $service_index; ?>][name]" 
                                           value="<?php echo esc_attr($service['name']); ?>"
                                           class="regular-text"
                                           <?php echo $is_disabled ? 'readonly' : ''; ?>>
                                    <?php if (!empty($service['description'])) : ?>
                                        <p class="description"><?php echo esc_html($service['description']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($is_disabled) : ?>
                                        <span class="premium-badge">Premium</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="aw-wizard-input-group">
                                        <span class="aw-wizard-input-prefix">Rp</span>
                                        <input type="number" 
                                               name="services[<?php echo $service_index; ?>][extra_cost]" 
                                               value="<?php echo esc_attr($service['extra_cost']); ?>"
                                               class="small-text"
                                               min="0"
                                               step="100"
                                               <?php echo $is_disabled ? 'readonly' : ''; ?>>
                                    </div>
                                </td>
                            </tr>
                        <?php 
                            $service_index++;
                        endforeach; 
                        ?>
                    </tbody>
                </table>
                
                <p class="description">
                    <?php esc_html_e('Biaya tambahan akan ditambahkan ke tarif ongkir yang dihitung oleh kurir.', 'agenwebsite-shipping'); ?>
                </p>
            </div>
        <?php endforeach; ?>
        
        <?php if (empty($services_by_courier)) : ?>
            <div class="aw-wizard-notice aw-wizard-notice-warning">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
                <div>
                    <strong><?php esc_html_e('Tidak Ada Layanan:', 'agenwebsite-shipping'); ?></strong>
                    <?php esc_html_e('Tidak ada layanan yang tersedia. Pastikan Anda telah memilih kurir pada langkah sebelumnya.', 'agenwebsite-shipping'); ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="aw-wizard-actions">
        <button type="submit" class="aw-button aw-button-primary aw-button-hero" <?php echo empty($services_by_courier) ? 'disabled' : ''; ?>>
            <?php esc_html_e('Lanjutkan', 'agenwebsite-shipping'); ?>
        </button>
    </div>
    
    <input type="hidden" name="save_step" value="1">
</div>

<script>
jQuery(document).ready(function($) {
    // Select all functionality
    $('.select-all-services').on('change', function() {
        var courier = $(this).data('courier');
        var isChecked = $(this).prop('checked');
        
        $('.service-checkbox[data-courier="' + courier + '"]:not(:disabled)').prop('checked', isChecked);
    });
    
    // Update select all when individual checkboxes change
    $('.service-checkbox').on('change', function() {
        var courier = $(this).data('courier');
        var total = $('.service-checkbox[data-courier="' + courier + '"]:not(:disabled)').length;
        var checked = $('.service-checkbox[data-courier="' + courier + '"]:not(:disabled):checked').length;
        
        $('.select-all-services[data-courier="' + courier + '"]').prop('checked', total === checked);
    });
});
</script>