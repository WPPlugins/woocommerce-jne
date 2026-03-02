<?php
/**
 * Courier Selector Field Component
 * Reusable field for selecting couriers with grid layout and license restrictions
 * 
 * @package AgenWebsite_Shipping
 * 
 * Variables passed to this template:
 * @var string $field_name          Field name attribute (e.g., 'courier' or 'agenwebsite_shipping[courier][]')
 * @var string $field_id            Field ID attribute 
 * @var array  $selected_couriers   Currently selected courier IDs
 * @var bool   $is_free_license     Whether user has free license
 * @var array  $list_courier        List of available couriers
 * @var string $description         Field description text
 */

// Set defaults if not provided
$field_name = $field_name ?? 'courier[]';
$field_id = $field_id ?? 'courier';
$selected_couriers = $selected_couriers ?? [];
$is_free_license = $is_free_license ?? false;
$description = $description ?? '';
$list_courier = $list_courier ?? aw_shipping_data('couriers');
?>

<!-- Courier Selector Component -->
<div class="aw-courier-selector-wrapper" data-is-free="<?php echo $is_free_license ? 'true' : 'false'; ?>">
    
    <?php if ($is_free_license) : ?>
    <div class="aw-courier-notice aw-courier-notice-warning">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
            <line x1="12" y1="9" x2="12" y2="13"></line>
            <line x1="12" y1="17" x2="12.01" y2="17"></line>
        </svg>
        <div>
            <strong><?php echo aw_shipping_is_lite_license() ? esc_html__('Paket Lite', 'agenwebsite-shipping') : esc_html__('Lisensi Gratis', 'agenwebsite-shipping'); ?></strong>
            <?php esc_html_e('Anda hanya dapat memilih 1 kurir.', 'agenwebsite-shipping'); ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Courier Grid -->
    <div class="aw-courier-grid" id="courier-grid-<?php echo esc_attr($field_id); ?>">
        <?php 
        foreach ($list_courier as $courier) : 
            $courier_id = $courier['id'];
            $is_selected = in_array($courier_id, $selected_couriers);
            
            // Get logo path
            $logo_filename = strtolower($courier_id) . '.png';
            $logo_path = aw_shipping_plugin_url() . '/assets/images/couriers/' . $logo_filename;
            $logo_file = aw_shipping_plugin_path() . '/assets/images/couriers/' . $logo_filename;
            $has_logo = file_exists($logo_file);
            ?>
            <div class="aw-courier-card <?php echo $is_selected ? 'selected' : ''; ?>" 
                 data-courier="<?php echo esc_attr($courier_id); ?>" 
                 data-courier-title="<?php echo esc_attr($courier['title']); ?>">
                <label for="<?php echo esc_attr($field_id); ?>_<?php echo esc_attr($courier_id); ?>" class="aw-courier-label">
                    <input type="checkbox" 
                           name="<?php echo esc_attr($field_name); ?>" 
                           id="<?php echo esc_attr($field_id); ?>_<?php echo esc_attr($courier_id); ?>" 
                           value="<?php echo esc_attr($courier_id); ?>"
                           class="courier-input"
                           data-courier-id="<?php echo esc_attr($courier_id); ?>"
                           data-courier-title="<?php echo esc_attr($courier['title']); ?>"
                           <?php checked($is_selected); ?>>
                    
                    <div class="aw-courier-content">
                        <div class="aw-courier-icon">
                            <?php if ($has_logo) : ?>
                                <img src="<?php echo esc_url($logo_path); ?>" 
                                     alt="<?php echo esc_attr($courier['title']); ?>" 
                                     width="60" 
                                     height="60" 
                                     style="object-fit: contain;">
                            <?php else : ?>
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="1" y="3" width="15" height="13"></rect>
                                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                                </svg>
                            <?php endif; ?>
                        </div>
                        
                        <h4><?php echo esc_html($courier['title']); ?></h4>
                    </div>
                </label>
            </div>
        <?php endforeach; ?>
    </div>
    
    <?php if (!empty($description)) : ?>
    <p class="description"><?php echo wp_kses_post($description); ?></p>
    <?php endif; ?>
</div>

<!-- Free License Restriction Modal -->
<div class="aw-courier-modal" id="courier-modal-<?php echo esc_attr($field_id); ?>" style="display: none;">
    <div class="aw-courier-modal-overlay"></div>
    <div class="aw-courier-modal-content">
        <div class="aw-courier-modal-icon">
            <div class="aw-upgrade-popup-icon">⚠️</div>
        </div>
        <div class="aw-courier-modal-body text-center">
            <h3><?php echo aw_shipping_is_lite_license() ? esc_html__('Ups! Paket Lite Terbatas', 'agenwebsite-shipping') : esc_html__('Ups! Lisensi Gratis Terbatas', 'agenwebsite-shipping'); ?></h3>
            <p class="aw-courier-modal-description">
                <?php esc_html_e('Anda hanya dapat mengaktifkan 1 kurir untuk toko online Anda.', 'agenwebsite-shipping'); ?>
            </p>
            <p class="aw-courier-modal-current-courier">
                <?php esc_html_e('Kurir aktif saat ini:', 'agenwebsite-shipping'); ?>
                <strong id="current-courier-name-<?php echo esc_attr($field_id); ?>"></strong>
            </p>

            <div class="aw-courier-modal-upgrade-box">
                <div class="aw-courier-upgrade-benefits">
                    <h4><?php esc_html_e('Upgrade ke PRO untuk:', 'agenwebsite-shipping'); ?></h4>
                    <ul>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Aktifkan semua kurir sekaligus', 'agenwebsite-shipping'); ?>
                        </li>
                        <?php if (aw_shipping_is_lite_license()) : ?>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Diskon ongkir eksklusif', 'agenwebsite-shipping'); ?>
                        </li>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Kurir instant, internasional, COD fee', 'agenwebsite-shipping'); ?>
                        </li>
                        <?php else : ?>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Kurir instant (GoSend dan Paxel)', 'agenwebsite-shipping'); ?>
                        </li>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Pengiriman internasional', 'agenwebsite-shipping'); ?>
                        </li>
                        <?php endif; ?>
                        <li>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                            <?php esc_html_e('Support prioritas 24/7', 'agenwebsite-shipping'); ?>
                        </li>
                    </ul>
                </div>
            </div>
            
            <div class="aw-courier-modal-actions">
                <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" onclick="window.open('https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=multiple-courier', '_blank')">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                    </svg>
                    <?php esc_html_e('Upgrade ke Premium', 'agenwebsite-shipping'); ?>
                </button>
                <button type="button" class="aw-button aw-button-secondary courier-modal-cancel">
                    <?php esc_html_e('Tetap dengan 1 kurir', 'agenwebsite-shipping'); ?>
                </button>
            </div>
            
            <p class="aw-courier-modal-tip">
                <?php esc_html_e('💡 Tips: Anda dapat mengganti kurir kapan saja dari menu pengaturan', 'agenwebsite-shipping'); ?>
            </p>
        </div>
    </div>
</div>

<!-- Inline CSS -->
<style>
/* Courier Selector Wrapper */
.aw-courier-selector-wrapper {
    position: relative;
    max-width: 100%;
}

/* Warning Notice */
.aw-courier-notice {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    padding: 12px 16px;
    border-radius: 8px;
    background: #fef3c7;
    border: 1px solid #fcd34d;
    color: #92400e;
}

.aw-courier-notice strong {
    font-weight: 600;
}

/* Courier Grid */
.aw-courier-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

/* Courier Card */
.aw-courier-card {
    position: relative;
    background: #f8fafc;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    transition: all 0.3s ease;
    cursor: pointer;
    user-select: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
}

.aw-courier-card:hover {
    background: #f1f5f9;
    border-color: #f60;
    transform: translateY(-2px) scale(1.02);
    box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
}

.aw-courier-card:active {
    transform: translateY(0) scale(1);
    transition: transform 0.1s ease;
}

.aw-courier-card.selected {
    background: #eff6ff;
    border-color: #f60;
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.15);
}

.aw-courier-card.selected::before {
    content: '✓';
    position: absolute;
    top: 8px;
    right: 8px;
    width: 24px;
    height: 24px;
    background: #f60;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 14px;
}

/* Courier Label */
.aw-courier-label {
    display: block;
    cursor: pointer;
}

.aw-courier-label input[type="checkbox"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

/* Courier Content */
.aw-courier-content {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
    pointer-events: none;
}

.aw-courier-icon {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.aw-courier-icon img {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
}

.aw-courier-icon svg {
    color: #64748b;
}

.aw-courier-content h4 {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: #1e293b;
    text-align: center;
}

/* Modal Styles */
.aw-courier-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 100000;
}

.aw-courier-modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.7);
}

.aw-courier-modal-content {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border-radius: 16px;
    max-width: 600px;
    width: 90%;
    padding: 32px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.aw-courier-modal-body {
    text-align: center;
}

.aw-courier-modal-icon {
    margin-bottom: 20px;
}

.aw-courier-modal-icon svg {
    color: #f59e0b;
    margin: 0 auto;
    display: block;
}

.aw-courier-modal-body h3 {
    margin: 0 0 16px;
    font-size: 24px;
    font-weight: 700;
    color: #1e293b;
}

.aw-courier-modal-description {
    margin: 0 0 16px;
    font-size: 16px;
    color: #64748b;
    line-height: 1.6;
}

.aw-courier-modal-current-courier {
    margin: 0 0 24px;
    font-size: 14px;
    color: #475569;
}

.aw-courier-modal-current-courier strong {
    color: #f60;
    font-weight: 600;
}

/* Upgrade Box */
.aw-courier-modal-upgrade-box {
    background: #f0f9ff;
    border-radius: 12px;
    padding: 20px;
    margin: 20px 0;
}

.aw-courier-upgrade-benefits h4 {
    margin: 0 0 16px;
    font-size: 16px;
    font-weight: 600;
    color: #1e293b;
}

.aw-courier-upgrade-benefits ul {
    list-style: none;
    margin: 0;
    padding: 0;
    text-align: left;
}

.aw-courier-upgrade-benefits li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    font-size: 14px;
    color: #475569;
}

.aw-courier-upgrade-benefits li svg {
    flex-shrink: 0;
}

/* Modal Actions */
.aw-courier-modal-actions {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin: 24px 0;
}

.aw-courier-modal-actions .button-primary {
    background: #f60 !important;
    border-color: #f60 !important;
    color: white !important;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.aw-courier-modal-actions .button-primary:hover {
    background: #f60 !important;
    border-color: #f60 !important;
}

.aw-courier-modal-tip {
    margin: 20px 0 0;
    font-size: 13px;
    color: #64748b;
    font-style: italic;
}

/* Service table animation */
.wrap-courier_service tr.service,
.wrap-courier_instant_service tr.service,
.wrap-courier_international_service tr.service {
    transition: opacity 0.3s ease;
}

/* Responsive */
@media (max-width: 640px) {
    .aw-courier-grid {
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
        gap: 12px;
    }
    
    .aw-courier-card {
        padding: 12px;
    }
    
    .aw-courier-modal-content {
        padding: 24px;
    }
    
    .aw-courier-modal-actions {
        flex-direction: column;
    }
    
    .aw-courier-modal-actions .button {
        width: 100%;
    }
}
</style>

<!-- Inline JavaScript -->
<script>
(function() {
    const fieldId = '<?php echo esc_js($field_id); ?>';
    const fieldInstance = 'courierSelector_' + fieldId;
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCourierField);
    } else {
        initCourierField();
    }
    
    function initCourierField() {
        const $ = jQuery || window.jQuery;
        if (!$) {
            console.error('jQuery is required for courier selector');
            return;
        }
        
        // Check if already initialized
        if (window[fieldInstance]) return;
        
        window[fieldInstance] = new CourierSelector($, fieldId);
    }
    
    function CourierSelector($, fieldId) {
        this.fieldId = fieldId;
        this.$wrapper = jQuery('.aw-courier-selector-wrapper').filter(function() {
            return jQuery(this).find('#courier-grid-' + fieldId).length > 0;
        });
        this.$grid = jQuery('#courier-grid-' + fieldId);
        this.$modal = jQuery('#courier-modal-' + fieldId);
        this.isFreeLicense = this.$wrapper.data('is-free') === true || this.$wrapper.data('is-free') === 'true';
        this.selectedCouriers = [];
        
        this.init();
    }
    
    CourierSelector.prototype.init = function() {
        const self = this;
        
        // Get initially selected couriers
        self.$grid.find('.courier-input:checked').each(function() {
            const courierId = jQuery(this).val();
            self.selectedCouriers.push(courierId);
            
            // Update service visibility for initially selected couriers
            if (window.location.href.indexOf('page=agenwebsite_shipping') > -1) {
                self.updateServiceVisibility(courierId, true);
            }
        });
        
        // If no couriers are selected on init, ensure empty message is visible
        if (window.location.href.indexOf('page=agenwebsite_shipping') > -1 && self.selectedCouriers.length === 0) {
            self.updateEmptyMessageVisibility();
        }
        
        // Bind events
        self.bindEvents();
    };
    
    CourierSelector.prototype.bindEvents = function() {
        const self = this;
        
        // Handle courier selection
        self.$grid.find('.courier-input').on('change', function(e) {
            const $checkbox = jQuery(this);
            const $card = $checkbox.closest('.aw-courier-card');
            const courierId = $checkbox.val();
            const courierTitle = $checkbox.data('courier-title');
            
            if ($checkbox.is(':checked')) {
                // Check if free license and already has one selected
                if (self.isFreeLicense && self.selectedCouriers.length > 0) {
                    // Show modal
                    self.showRestrictionModal(self.selectedCouriers[0]);
                    
                    // Uncheck this courier
                    $checkbox.prop('checked', false);
                    return false;
                }
                
                // Add to selected
                self.selectedCouriers.push(courierId);
                $card.addClass('selected');
                
            } else {
                // Remove from selected
                const index = self.selectedCouriers.indexOf(courierId);
                if (index > -1) {
                    self.selectedCouriers.splice(index, 1);
                }
                $card.removeClass('selected');
            }
            
            // Trigger service visibility update if on admin page
            if (window.location.href.indexOf('page=agenwebsite_shipping') > -1) {
                self.updateServiceVisibility(courierId, $checkbox.is(':checked'));
            }
            
            // Prevent event from bubbling up to card click handler
            e.stopPropagation();
        });
        
        // Handle card click for better UX - make entire card clickable
        self.$grid.find('.aw-courier-card').on('click', function(e) {
            // Don't trigger if clicking on the checkbox itself
            if (e.target.type === 'checkbox') {
                return;
            }
            
            // Find the checkbox and toggle it
            const $checkbox = jQuery(this).find('.courier-input');
            
            // Toggle the checkbox and trigger change event
            // The change event handler will handle everything including service visibility
            $checkbox.prop('checked', !$checkbox.is(':checked')).trigger('change');
        });
        
        // Prevent label click from bubbling to card
        self.$grid.find('.aw-courier-label').on('click', function(e) {
            e.stopPropagation();
        });
        
        // Modal close handlers
        self.$modal.find('.courier-modal-cancel, .aw-courier-modal-overlay').on('click', function(e) {
            e.preventDefault();
            self.closeModal();
        });
    };
    
    CourierSelector.prototype.showRestrictionModal = function(currentCourierId) {
        const self = this;
        
        // Get current courier name
        const $currentCourier = self.$grid.find('.courier-input[value="' + currentCourierId + '"]');
        const currentName = $currentCourier.data('courier-title');
        
        // Update modal with current courier
        jQuery('#current-courier-name-' + self.fieldId).text(currentName);
        
        // Show modal
        self.$modal.fadeIn(300);
        jQuery('body').css('overflow', 'hidden');
    };
    
    CourierSelector.prototype.closeModal = function() {
        this.$modal.fadeOut(300);
        jQuery('body').css('overflow', 'auto');
    };
    
    CourierSelector.prototype.updateServiceVisibility = function(courierId, isChecked) {
        const self = this;
        
        // Find the appropriate service table based on the field type
        let $serviceTable;
        
        // Determine which table to target based on field ID
        if (self.fieldId.includes('instant')) {
            $serviceTable = jQuery('.wrap-courier_instant_service table.widefat');
        } else if (self.fieldId.includes('international')) {
            $serviceTable = jQuery('.wrap-courier_international_service table.widefat');
        } else {
            $serviceTable = jQuery('.wrap-courier_service table.widefat');
        }
        
        if ($serviceTable.length === 0) return;
        
        // Find rows that belong to this courier
        $serviceTable.find('tbody tr.service').each(function() {
            const $row = jQuery(this);
            const $courierInput = $row.find('input[name*="[courier]"]');
            
            if ($courierInput.length && $courierInput.val() === courierId.toLowerCase()) {
                if (isChecked) {
                    // Show the row with smooth animation
                    $row.stop(true, true).css('display', 'table-row').hide().fadeIn(300);
                } else {
                    // Hide the row with smooth animation
                    $row.stop(true, true).fadeOut(300, function() {
                        jQuery(this).css('display', 'none');
                    });
                }
            }
        });
        
        // Update empty message visibility
        setTimeout(function() {
            const visibleRows = $serviceTable.find('tbody tr.service:visible').length;
            const $emptyMessage = $serviceTable.find('tbody tr:has(td[colspan="4"])');
            
            if ($emptyMessage.length) {
                if (visibleRows > 0) {
                    $emptyMessage.fadeOut(200);
                } else {
                    $emptyMessage.fadeIn(200);
                }
            }
        }, 350); // Wait for animation to complete
    };
    
    CourierSelector.prototype.updateEmptyMessageVisibility = function() {
        const self = this;
        
        // Find the appropriate service table
        let $serviceTable;
        
        if (self.fieldId.includes('instant')) {
            $serviceTable = jQuery('.wrap-courier_instant_service table.widefat');
        } else if (self.fieldId.includes('international')) {
            $serviceTable = jQuery('.wrap-courier_international_service table.widefat');
        } else {
            $serviceTable = jQuery('.wrap-courier_service table.widefat');
        }
        
        if ($serviceTable.length === 0) return;
        
        // Show empty message if no services are visible
        const visibleRows = $serviceTable.find('tbody tr.service:visible').length;
        const $emptyMessage = $serviceTable.find('tbody tr:has(td[colspan="4"])');
        
        if ($emptyMessage.length && visibleRows === 0) {
            $emptyMessage.show();
        }
    };
    
})();
</script>