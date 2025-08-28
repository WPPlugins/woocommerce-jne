<?php
/**
 * Origin City Field Component
 * Reusable field for selecting origin city with API integration and license restrictions
 * 
 * @package AgenWebsite_Shipping
 * 
 * Variables passed to this template:
 * @var string $field_name       Field name attribute (e.g., 'origin' or 'agenwebsite_shipping[origin]')
 * @var string $field_id         Field ID attribute 
 * @var string $current_value    Current selected value
 * @var bool   $is_free_license  Whether user has free license
 * @var bool   $required         Whether field is required
 * @var string $description      Field description text
 */

// Set defaults if not provided
$field_name = $field_name ?? 'origin';
$field_id = $field_id ?? 'origin';
$current_value = $current_value ?? '';
$is_free_license = $is_free_license ?? false;
$required = $required ?? false;
$description = $description ?? 'Pilih kota lokasi gudang atau toko Anda berada.';
?>

<!-- Origin City Selector Component -->
<div class="aw-origin-selector-wrapper" data-is-free="<?php echo $is_free_license ? 'true' : 'false'; ?>">
    <!-- Hidden input for selected value -->
    <input type="hidden" 
           name="<?php echo esc_attr($field_name); ?>" 
           id="<?php echo esc_attr($field_id); ?>" 
           value="<?php echo esc_attr($current_value); ?>" 
           <?php echo $required ? 'required' : ''; ?>>
    
    <!-- Display selected city -->
    <div class="aw-origin-display" id="origin-display-<?php echo esc_attr($field_id); ?>">
        <div class="aw-origin-selected">
            <span class="aw-origin-text" data-placeholder="<?php esc_attr_e('Klik untuk memilih kota asal pengiriman', 'agenwebsite-shipping'); ?>">
                <?php echo $current_value ? esc_html(ucfirst($current_value)) : esc_html__('Klik untuk memilih kota asal pengiriman', 'agenwebsite-shipping'); ?>
            </span>
            <svg class="aw-origin-arrow" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
        </div>
    </div>
    
    <!-- City Selection Modal -->
    <div class="aw-origin-modal" id="origin-modal-<?php echo esc_attr($field_id); ?>" style="display: none;">
        <div class="aw-origin-modal-overlay"></div>
        <div class="aw-origin-modal-content">
            <div class="aw-origin-modal-header">
                <h3><?php esc_html_e('Pilih Kota Asal Pengiriman', 'agenwebsite-shipping'); ?></h3>
                <div class="aw-origin-header-actions">
                    <button type="button" class="aw-origin-request-city" title="<?php esc_attr_e('Request kota baru via WhatsApp', 'agenwebsite-shipping'); ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.149-.67.149-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>
                        </svg>
                        <span><?php esc_html_e('Request Kota Baru', 'agenwebsite-shipping'); ?></span>
                    </button>
                    <button type="button" class="aw-origin-modal-close">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>
            </div>
            
            <!-- Search Box -->
            <div class="aw-origin-search">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"></circle>
                    <path d="m21 21-4.35-4.35"></path>
                </svg>
                <input type="text" class="aw-origin-search-input" placeholder="<?php esc_attr_e('Cari nama kota...', 'agenwebsite-shipping'); ?>">
            </div>
            
            <!-- Loading State -->
            <div class="aw-origin-loading" style="display: none;">
                <div class="spinner"></div>
                <span><?php esc_html_e('Memuat daftar kota...', 'agenwebsite-shipping'); ?></span>
            </div>
            
            <!-- Error State -->
            <div class="aw-origin-error" style="display: none;">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <p><?php esc_html_e('Gagal memuat daftar kota. Silakan coba lagi.', 'agenwebsite-shipping'); ?></p>
                <button type="button" class="aw-button aw-button-secondary aw-origin-retry">
                    <?php esc_html_e('Coba Lagi', 'agenwebsite-shipping'); ?>
                </button>
            </div>
            
            <!-- Cities Grid -->
            <div class="aw-origin-cities">
                <div class="aw-origin-section" id="all-cities-<?php echo esc_attr($field_id); ?>">
                    <h4><?php esc_html_e('Semua Kota', 'agenwebsite-shipping'); ?></h4>
                    <div class="aw-origin-grid">
                        <!-- Will be populated via JavaScript -->
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($description)) : ?>
<p class="description">
    <?php echo wp_kses_post($description); ?>
    <?php if ($is_free_license) : ?>
        <br><span class="aw-origin-note"><?php esc_html_e('💡 Upgrade ke Premium untuk akses kota premium dengan coverage area lebih luas.', 'agenwebsite-shipping'); ?></span>
    <?php endif; ?>
</p>
<?php endif; ?>

<!-- Premium City Upgrade Popup -->
<div class="aw-upgrade-popup" id="awUpgradePopup-<?php echo esc_attr($field_id); ?>" style="display: none;">
    <div class="aw-upgrade-popup-overlay"></div>
    <div class="aw-upgrade-popup-content">
        <button class="aw-upgrade-popup-close">&times;</button>
        <div class="aw-upgrade-popup-icon">⚠️</div>
        <h3><?php esc_html_e('Ups! Kota Premium Terbatas', 'agenwebsite-shipping'); ?></h3>
        <p><?php esc_html_e('Kota ini hanya tersedia untuk pengguna PRO. Upgrade sekarang untuk membuka semua kota premium!', 'agenwebsite-shipping'); ?></p>
        
        <div class="aw-upgrade-popup-upgrade-box">
            <div class="aw-upgrade-popup-benefits">
                <h4><?php esc_html_e('Upgrade ke Premium untuk:', 'agenwebsite-shipping'); ?></h4>
                <ul>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Akses semua kota premium', 'agenwebsite-shipping'); ?>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Aktifkan semua kurir sekaligus', 'agenwebsite-shipping'); ?>
                    </li>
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
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <?php esc_html_e('Support prioritas 24/7', 'agenwebsite-shipping'); ?>
                    </li>
                </ul>
            </div>
        </div>
        
        <div class="aw-upgrade-popup-actions">
            <button class="btn-secondary aw-upgrade-popup-cancel"><?php esc_html_e('Nanti', 'agenwebsite-shipping'); ?></button>
            <a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=premium-city" target="_blank" class="btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                </svg>
                <?php esc_html_e('Upgrade ke Premium', 'agenwebsite-shipping'); ?>
            </a>
        </div>
        
        <p class="aw-upgrade-popup-tip">
            <?php esc_html_e('💡 Tips: Anda dapat memilih kota non-premium yang tersedia', 'agenwebsite-shipping'); ?>
        </p>
    </div>
</div>

<!-- Inline CSS -->
<style>
/* Origin City Selector Styles */
.aw-origin-selector-wrapper {
    position: relative;
}

.aw-origin-display {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 15px;
    background: #fff;
    border: 2px solid #ddd;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
    text-transform: capitalize;
}

.aw-origin-display:hover {
    border-color: #2271b1;
    box-shadow: 0 2px 10px rgba(34, 113, 177, 0.15);
}

.aw-origin-selected {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
}

.aw-origin-text {
    font-size: 14px;
    color: #333;
}

.aw-origin-arrow {
    color: #666;
    transition: transform 0.3s ease;
}

.aw-origin-display:hover .aw-origin-arrow {
    transform: translateY(2px);
}

/* Modal Styles */
.aw-origin-modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 100000;
}

.aw-origin-modal-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.7);
}

.aw-origin-modal-content {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: #fff;
    border-radius: 12px;
    width: 90%;
    max-width: 600px;
    max-height: 80vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
}

.aw-origin-modal-header {
    padding: 20px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.aw-origin-modal-header h3 {
    margin: 0;
    font-size: 20px;
    color: #1e293b;
}

.aw-origin-header-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.aw-origin-request-city {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    background: transparent;
    color: #25D366;
    border: 1px solid #25D366;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
    line-height: 1.2;
}

.aw-origin-request-city:hover {
    background: #25D366;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(37, 211, 102, 0.3);
}

.aw-origin-request-city svg {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}

.aw-origin-modal-close {
    background: none;
    border: none;
    font-size: 24px;
    color: #64748b;
    cursor: pointer;
    padding: 0;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}

.aw-origin-modal-close:hover {
    color: #ef4444;
    transform: rotate(90deg);
}

/* Search Box */
.aw-origin-search {
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    border-bottom: 1px solid #e5e7eb;
}

.aw-origin-search svg {
    color: #64748b;
}

.aw-origin-search-input {
    flex: 1;
    padding: 10px;
    font-size: 14px;
    border: 2px solid #e5e7eb;
    border-radius: 8px;
    outline: none;
    transition: all 0.3s ease;
    width: 100% !important;
    max-width: 100% !important;
}

.aw-origin-search-input:focus {
    border-color: #f60;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

/* Cities Grid */
.aw-origin-cities {
    padding: 20px;
    overflow-y: auto;
    flex: 1;
}

.aw-origin-section h4 {
    margin: 0 0 15px;
    font-size: 14px;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.aw-origin-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 12px;
}

.aw-origin-city-item {
    position: relative;
    padding: 12px 16px;
    background: #f8fafc;
    border: 2px solid #e5e7eb;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
    text-align: center;
    font-size: 14px;
}

.aw-origin-city-item:hover:not(.disabled) {
    background: #f1f5f9;
    border-color: #f60;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    color: #f60;
}

.aw-origin-city-item.selected {
    background: #f60;
    border-color: #f60;
    color: white;
}

.aw-origin-city-item.premium {
}

.aw-origin-city-item.disabled {
    opacity: 0.6;
    cursor: not-allowed;
    background: repeating-linear-gradient(
        45deg,
        #f8fafc,
        #f8fafc 10px,
        #f1f5f9 10px,
        #f1f5f9 20px
    );
}

.aw-origin-city-item.disabled:hover {
    transform: none;
    box-shadow: none;
}

.city-name {
    font-weight: 500;
    text-transform: capitalize;
}

.premium-badge {
    position: absolute;
    top: 4px;
    right: 4px;
    font-size: 16px;
}

.selected-check {
    position: absolute;
    top: 4px;
    right: 8px;
    color: white;
    font-weight: bold;
}

/* Loading & Error States */
.aw-origin-loading,
.aw-origin-error {
    text-align: center;
    padding: 40px;
    color: #64748b;
}

.spinner {
    display: inline-block;
    width: 40px;
    height: 40px;
    border: 4px solid #e5e7eb;
    border-top-color: #f60;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin-bottom: 10px;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Shake animation */
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
    20%, 40%, 60%, 80% { transform: translateX(5px); }
}

.shake {
    animation: shake 0.5s ease-in-out;
}

/* Upgrade Popup */
.aw-upgrade-popup {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 100001;
    display: none;
}

.aw-upgrade-popup-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.8);
}

.aw-upgrade-popup-content {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border-radius: 16px;
    max-width: 600px;
    width: 90%;
    padding: 32px;
    text-align: center;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.aw-upgrade-popup-close {
    position: absolute;
    top: 16px;
    right: 16px;
    background: none;
    border: none;
    font-size: 28px;
    color: #64748b;
    cursor: pointer;
    padding: 0;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}

.aw-upgrade-popup-close:hover {
    color: #ef4444;
    transform: rotate(90deg);
}

.aw-upgrade-popup-icon {
    font-size: 48px;
    margin-bottom: 16px;
    color: #f59e0b;
    text-align: center;
}

.aw-upgrade-popup-content h3 {
    margin: 0 0 12px;
    font-size: 24px;
    font-weight: 700;
    color: #1e293b;
}

.aw-upgrade-popup-content p {
    margin: 0 0 24px;
    font-size: 16px;
    color: #64748b;
    line-height: 1.6;
}

.aw-upgrade-popup-upgrade-box {
    background: #f0f9ff;
    border-radius: 12px;
    padding: 20px;
    margin: 20px 0;
}

.aw-upgrade-popup-benefits h4 {
    margin: 0 0 16px;
    font-size: 16px;
    font-weight: 600;
    color: #1e293b;
}

.aw-upgrade-popup-benefits ul {
    list-style: none;
    margin: 0;
    padding: 0;
}

.aw-upgrade-popup-benefits li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    font-size: 14px;
    color: #475569;
}

.aw-upgrade-popup-benefits li svg {
    flex-shrink: 0;
}

.aw-upgrade-popup-actions {
    display: flex;
    gap: 12px;
    justify-content: center;
}

.aw-upgrade-popup-actions .btn-primary {
    background: #f60;
    color: white;
    padding: 12px 24px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.aw-upgrade-popup-actions .btn-primary:hover {
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(37, 99, 235, 0.3);
}

p.aw-upgrade-popup-tip {
    margin-top: 20px;
    font-size: 13px;
    color: #64748b;
    font-style: italic;
}

.aw-upgrade-popup-actions .btn-secondary,
.aw-upgrade-popup-cancel {
    background: #f1f5f9;
    color: #64748b;
    padding: 12px 24px;
    border-radius: 8px;
    border: none;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
}

.aw-upgrade-popup-actions .btn-secondary:hover,
.aw-upgrade-popup-cancel:hover {
    background: #e2e8f0;
    transform: translateY(-2px);
}

/* Responsive */
@media (max-width: 480px) {
    .aw-origin-grid {
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    }
    
    .aw-upgrade-popup-content {
        padding: 24px;
    }
    
    .aw-upgrade-popup-actions {
        flex-direction: column;
    }
    
    .aw-upgrade-popup-actions .btn-primary,
    .aw-upgrade-popup-actions .btn-secondary {
        width: 100%;
    }
    
    .aw-origin-modal-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .aw-origin-header-actions {
        width: 100%;
        justify-content: space-between;
    }
    
    .aw-origin-request-city span {
        display: none;
    }
    
    .aw-origin-request-city {
        padding: 8px;
    }
}
</style>

<!-- Inline JavaScript -->
<script>
(function($) {
    // Unique instance for this field
    const fieldId = '<?php echo esc_js($field_id); ?>';
    const fieldInstance = 'originSelector_' + fieldId;
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initOriginField);
    } else {
        initOriginField();
    }
    
    function initOriginField() {
        const $ = jQuery || window.jQuery;
        if (!$) {
            console.error('jQuery is required for origin city selector');
            return;
        }
        
        // Check if already initialized
        if (window[fieldInstance]) return;
        
        window[fieldInstance] = new OriginCitySelector($, fieldId);
    }
    
    function OriginCitySelector($, fieldId) {
        // Elements
        this.$wrapper = jQuery('.aw-origin-selector-wrapper').filter(function() {
            return jQuery(this).find('#' + fieldId).length > 0;
        });
        this.$display = jQuery('#origin-display-' + fieldId);
        this.$modal = jQuery('#origin-modal-' + fieldId);
        this.$search = this.$modal.find('.aw-origin-search-input');
        this.$grid = jQuery('#all-cities-' + fieldId + ' .aw-origin-grid');
        this.$loading = this.$modal.find('.aw-origin-loading');
        this.$error = this.$modal.find('.aw-origin-error');
        this.$hiddenInput = jQuery('#' + fieldId);
        this.$displayText = this.$display.find('.aw-origin-text');
        this.$upgradePopup = jQuery('#awUpgradePopup-' + fieldId);
        
        // Data
        this.isFreeLicense = this.$wrapper.data('is-free') === true || this.$wrapper.data('is-free') === 'true';
        this.citiesData = [];
        this.filteredCities = [];
        
        // Fallback data
        this.fallbackCities = [
            { city: 'jakarta', is_premium: false },
            { city: 'surabaya', is_premium: false },
            { city: 'bandung', is_premium: false },
            { city: 'medan', is_premium: false },
            { city: 'bekasi', is_premium: false },
            { city: 'tangerang', is_premium: false },
            { city: 'depok', is_premium: false },
            { city: 'semarang', is_premium: false },
            { city: 'palembang', is_premium: false },
            { city: 'makassar', is_premium: false },
            { city: 'yogyakarta', is_premium: true },
            { city: 'bogor', is_premium: true },
            { city: 'denpasar', is_premium: true },
            { city: 'malang', is_premium: true },
            { city: 'solo', is_premium: true }
        ];
        
        // Bind events
        this.bindEvents();
    }
    
    OriginCitySelector.prototype.bindEvents = function() {
        const self = this;
        
        // Open modal
        self.$display.on('click', function(e) {
            e.preventDefault();
            self.openModal();
        });
        
        // Close modal
        self.$modal.find('.aw-origin-modal-close, .aw-origin-modal-overlay').on('click', function(e) {
            e.preventDefault();
            self.closeModal();
        });
        
        // Prevent modal content click from closing
        self.$modal.find('.aw-origin-modal-content').on('click', function(e) {
            e.stopPropagation();
        });
        
        // Search functionality
        self.$search.on('input', function() {
            const searchTerm = jQuery(this).val().toLowerCase();
            self.filterCities(searchTerm);
        });
        
        // Retry button
        self.$modal.find('.aw-origin-retry').on('click', function(e) {
            e.preventDefault();
            self.fetchCities();
        });
        
        // Upgrade popup close handlers
        self.$upgradePopup.find('.aw-upgrade-popup-close, .aw-upgrade-popup-cancel, .aw-upgrade-popup-overlay').on('click', function(e) {
            e.preventDefault();
            self.$upgradePopup.fadeOut(300);
        });
        
        // WhatsApp request button
        self.$modal.find('.aw-origin-request-city').on('click', function(e) {
            e.preventDefault();
            self.openWhatsApp();
        });
    };
    
    OriginCitySelector.prototype.openModal = function() {
        const self = this;
        self.$modal.fadeIn(300);
        jQuery('body').css('overflow', 'hidden');
        
        // Load cities if not already loaded
        if (self.citiesData.length === 0) {
            self.fetchCities();
        } else {
            self.renderCities(self.citiesData);
        }
    };
    
    OriginCitySelector.prototype.closeModal = function() {
        this.$modal.fadeOut(300);
        jQuery('body').css('overflow', 'auto');
        this.$search.val('');
    };
    
    OriginCitySelector.prototype.fetchCities = function() {
        const self = this;
        self.$loading.show();
        self.$error.hide();
        self.$grid.parent().hide();
        
        jQuery.ajax({
            url: 'https://api-public.agenwebsite.com/v1/shipping/origins',
            method: 'GET',
            dataType: 'json',
            timeout: 10000,
            success: function(response) {
                if (response && response.data) {
                    self.citiesData = response.data;
                    self.renderCities(self.citiesData);
                } else {
                    self.showFallback();
                }
                self.$loading.hide();
            },
            error: function() {
                self.showFallback();
                self.$loading.hide();
            }
        });
    };
    
    OriginCitySelector.prototype.showFallback = function() {
        this.citiesData = this.fallbackCities;
        this.$error.show();
        this.renderCities(this.citiesData);
    };
    
    OriginCitySelector.prototype.renderCities = function(cities) {
        const self = this;
        self.$grid.empty();
        self.$grid.parent().show();
        
        // Separate premium and regular cities
        const regularCities = cities.filter(city => !city.is_premium);
        const premiumCities = cities.filter(city => city.is_premium);
        
        // Render regular cities
        regularCities.forEach(city => {
            self.$grid.append(self.createCityElement(city, false));
        });
        
        // Render premium cities
        premiumCities.forEach(city => {
            self.$grid.append(self.createCityElement(city, true));
        });
        
        // Bind city selection
        self.bindCitySelection();
    };
    
    OriginCitySelector.prototype.createCityElement = function(city, isPremium) {
        const isDisabled = isPremium && this.isFreeLicense;
        const currentValue = this.$hiddenInput.val();
        const isSelected = currentValue === city.city;
        
        return `
            <div class="aw-origin-city-item ${isDisabled ? 'disabled' : ''} ${isSelected ? 'selected' : ''} ${isPremium ? 'premium' : ''}"
                 data-city-id="${city.city}"
                 data-city-name="${city.city}"
                 data-is-premium="${isPremium ? 'true' : 'false'}">
                <span class="city-name">${city.city}</span>
                ${isPremium ? '<span class="premium-badge">🔒</span>' : ''}
                ${isSelected ? '<span class="selected-check">✓</span>' : ''}
            </div>
        `;
    };
    
    OriginCitySelector.prototype.filterCities = function(searchTerm) {
        if (!searchTerm) {
            this.renderCities(this.citiesData);
            return;
        }
        
        this.filteredCities = this.citiesData.filter(city => 
            city.city.toLowerCase().includes(searchTerm)
        );
        
        this.renderCities(this.filteredCities);
    };
    
    OriginCitySelector.prototype.bindCitySelection = function() {
        const self = this;
        
        self.$grid.find('.aw-origin-city-item').off('click').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            
            const $item = jQuery(this);
            const isPremium = $item.data('is-premium') === true || $item.data('is-premium') === 'true';
            const cityId = $item.data('city-id');
            const cityName = $item.data('city-name');
            
            // Check if premium city and free license
            if (isPremium && self.isFreeLicense) {
                $item.addClass('shake');
                setTimeout(() => $item.removeClass('shake'), 500);
                self.showUpgradePopup();
                return false;
            }
            
            // Update selection
            self.$grid.find('.aw-origin-city-item').removeClass('selected');
            $item.addClass('selected');
            
            // Update hidden input and display
            self.$hiddenInput.val(cityId);
            self.$displayText.text(cityName);
            
            // Close modal
            self.closeModal();
            
            // Trigger change event
            self.$hiddenInput.trigger('change');
        });
        
        // Prevent default on disabled items
        self.$grid.find('.aw-origin-city-item.disabled').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            jQuery(this).addClass('shake');
            setTimeout(() => jQuery(this).removeClass('shake'), 500);
            self.showUpgradePopup();
            return false;
        });
    };
    
    OriginCitySelector.prototype.showUpgradePopup = function() {
        this.$upgradePopup.fadeIn(300);
    };
    
    OriginCitySelector.prototype.openWhatsApp = function() {
        const phoneNumber = '6281517728695';
        const searchValue = this.$search.val().trim();
        const siteName = window.location.hostname;
        const siteUrl = window.location.href;
        
        // Create prefilled message
        let message = 'Halo Admin AgenWebsite Shipping,\n\n';
        message += 'Saya ingin request penambahan kota asal pengiriman baru.\n\n';
        
        if (searchValue) {
            message += `Nama kota yang ingin ditambahkan: ${searchValue}\n\n`;
        } else {
            message += 'Nama kota yang ingin ditambahkan: [Silakan isi nama kota]\n\n';
        }
        
        message += `Website: ${siteName}\n`;
        message += 'Mohon bantuannya untuk menambahkan kota ini ke dalam daftar. Terima kasih!';
        
        // Encode message for URL
        const encodedMessage = encodeURIComponent(message);
        
        // Create WhatsApp URL
        const whatsappUrl = `https://wa.me/${phoneNumber}?text=${encodedMessage}`;
        
        // Open WhatsApp in new tab
        window.open(whatsappUrl, '_blank');
    };
})();
</script>