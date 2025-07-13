jQuery(function ($) {
    if (typeof aw_shipping === 'undefined') {
        return false;
    }

    jQuery('#activation_button').on('click', function (e) {
        if (!confirm('Apakah kamu yakin untuk menonaktifkan license ini ?')) {
            return false;
        }
    });

    jQuery('.wc_input_table.sortable tbody').sortable({
        items: 'tr',
        cursor: 'move',
        axis: 'y',
        scrollSensitivity: 40,
        forcePlaceholderSize: true,
        helper: 'clone',
        opacity: 0.65,
        placeholder: 'wc-metabox-sortable-placeholder',
        start: function (event, ui) {
            ui.item.css('background-color', '#f6f6f6');
        },
        stop: function (event, ui) {
            ui.item.removeAttr('style');
        },
    });
    // Focus on inputs within the table if clicked instead of trying to sort.
    jQuery('.wc_input_table.sortable tbody input').on('click', function () {
        $(this).trigger('focus');
    });

    // --- Dynamic show/hide service tables based on courier selection ---
    function updateServiceTableRows(selectId, tableSelector, courierField) {
        var selected = $(selectId).val() || [];
        // Show/hide each row in the table based on the courier hidden input value
        $(tableSelector + ' tbody tr.service').each(function () {
            var courier = $(this).find('input[name*="[' + courierField + ']"], input[name*="[courier]"]').val();
            if (selected.includes(courier)) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
        // Show message if nothing selected
        if (selected.length === 0) {
            $(tableSelector + ' tbody tr').hide();
            $(tableSelector + ' tbody').append('<tr class="no-courier-msg"><td colspan="4" style="padding: 20px;text-align: center;">Harap pilih layanan kurir terlebih dahulu</td></tr>');
        } else {
            $(tableSelector + ' tbody .no-courier-msg').remove();
        }
    }

    // On change events
    jQuery('#agenwebsite_shipping_courier').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });
    jQuery('#agenwebsite_shipping_courier_instant').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier_instant', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });
    jQuery('#agenwebsite_shipping_courier_international').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier_international', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });

    // ========================================
    // Enhanced Admin Interface Functionality
    // ========================================

    // Color picker preview functionality for all color pickers
    jQuery('.color-picker').on('input change', function() {
        updateAllPreviews();
    });

    // Button style and modal size preview for all relevant fields
    jQuery('#instant_button_style, #pinpoint_modal_size, #pinpoint_button_style, #pinpoint_modal_size, #pinpoint_map_height').on('change input', function() {
        updateAllPreviews();
    });

    // Enhanced Maps settings validation
    jQuery('#google_maps_language, #google_maps_region, #google_maps_zoom_level').on('change', function() {
        validateMapsSettings();
    });

    // Google Maps API Key Testing
    jQuery('.test-api-key').on('click', function(e) {
        e.preventDefault();
        testGoogleMapsApiKey();
    });

    // Initialize all previews on page load
    if (jQuery('#instant_preview_container, #pinpoint_preview_container').length) {
        updateAllPreviews();
    }

    // Initialize help tooltips
    initializeHelpTooltips();

    // Auto-save functionality for better UX
    let autoSaveTimeout;
    jQuery('.form-table input, .form-table select, .form-table textarea').on('input change', function() {
        clearTimeout(autoSaveTimeout);
        autoSaveTimeout = setTimeout(function() {
            showAutoSaveIndicator();
        }, 2000);
    });
});

/**
 * Update all previews based on current settings
 */
function updateAllPreviews() {
    updateInstantCourierPreview();
    updatePinpointSelectorPreview();
}

/**
 * Update instant courier preview based on current settings
 */
function updateInstantCourierPreview() {
    const primaryColor = jQuery('#instant_primary_color').val() || '#2271b1';
    const buttonStyle = jQuery('#instant_button_style').val() || 'rounded';
    const modalSize = jQuery('#pinpoint_modal_size').val() || 'medium';
    console.log(modalSize);
    
    const { borderRadius, modalWidth } = getStyleValues(buttonStyle, modalSize);
    
    // Apply styles to instant preview
    const previewContainer = jQuery('#instant_preview_content');
    if (previewContainer.length) {
        previewContainer.css({
            '--aw-primary-color': primaryColor,
            '--aw-primary-color-dark': darkenColor(primaryColor, 10),
            '--aw-button-radius': borderRadius,
            '--aw-modal-width': modalWidth
        });
    }
}

/**
 * Update pinpoint selector preview based on current settings
 */
function updatePinpointSelectorPreview() {
    const primaryColor = jQuery('#pinpoint_primary_color').val() || '#2271b1';
    const buttonStyle = jQuery('#pinpoint_button_style').val() || 'rounded';
    const modalSize = jQuery('#pinpoint_modal_size').val() || 'medium';
    const mapHeight = jQuery('#pinpoint_map_height').val() || '400';
    
    const { borderRadius, modalWidth } = getStyleValues(buttonStyle, modalSize);
    
    // Apply styles to pinpoint preview
    const previewContainer = jQuery('#pinpoint_preview_content');
    if (previewContainer.length) {
        previewContainer.css({
            '--aw-primary-color': primaryColor,
            '--aw-primary-color-dark': darkenColor(primaryColor, 10),
            '--aw-button-radius': borderRadius,
            '--aw-modal-width': modalWidth,
            '--aw-map-height': mapHeight + 'px'
        });
    }
}

/**
 * Get style values based on button style and modal size
 */
function getStyleValues(buttonStyle, modalSize) {
    let borderRadius = '6px';
    let modalWidth = '600px';
    
    // Set button style
    switch(buttonStyle) {
        case 'square':
            borderRadius = '0px';
            break;
        case 'pill':
            borderRadius = '25px';
            break;
        case 'modern':
            borderRadius = '12px';
            break;
        case 'minimal':
            borderRadius = '4px';
            break;
        case 'rounded':
        default:
            borderRadius = '6px';
    }
    
    // Set modal size
    switch(modalSize) {
        case 'small':
            modalWidth = '400px';
            break;
        case 'large':
            modalWidth = '800px';
            break;
        case 'fullscreen':
            modalWidth = '90vw';
            break;
        case 'medium':
        default:
            modalWidth = '600px';
    }
    
    return { borderRadius, modalWidth };
}

/**
 * Test Google Maps API Key with enhanced validation
 */
function testGoogleMapsApiKey() {
    const apiKey = jQuery('#google_maps_api_key').val();
    const button = jQuery('.test-api-key');
    const result = jQuery('#google_maps_test_result');
    
    if (!apiKey) {
        result.removeClass('success').addClass('error').text('Please enter an API key first');
        jQuery('#google_maps_api_key').addClass('error');
        return;
    }
    
    // Remove any previous error styling
    jQuery('#google_maps_api_key').removeClass('error');
    
    // Show loading state
    button.addClass('testing').prop('disabled', true);
    result.removeClass('success error').text('Testing API key...');
    
    // Create a more comprehensive test using Google Maps API
    testGoogleMapsAPIComprehensive(apiKey, button, result);
}

/**
 * Comprehensive Google Maps API testing
 */
function testGoogleMapsAPIComprehensive(apiKey, button, result) {
    // Test by trying to load the Google Maps JavaScript API
    const script = document.createElement('script');
    script.src = `https://maps.googleapis.com/maps/api/js?key=${apiKey}&libraries=places&callback=testApiCallback`;
    script.onerror = function() {
        button.removeClass('testing').prop('disabled', false);
        result.removeClass('success').addClass('error').text('✗ API Key is invalid or restricted');
        jQuery('.error-maps').text('Failed to load Google Maps API. Check your API key and domain restrictions.');
        jQuery('#google_maps_api_key').addClass('error');
    };
    
    // Set up callback for successful load
    window.testApiCallback = function() {
        // Test if we can create a basic map instance
        try {
            const testMap = new google.maps.Map(document.createElement('div'), {
                zoom: 10,
                center: { lat: -6.2088, lng: 106.8456 }
            });
            
            button.removeClass('testing').prop('disabled', false);
            result.removeClass('error').addClass('success').text('✓ API Key is valid and working');
            jQuery('.error-maps').text('');
            
            // Clean up
            delete window.testApiCallback;
            document.head.removeChild(script);
            
        } catch (error) {
            button.removeClass('testing').prop('disabled', false);
            result.removeClass('success').addClass('error').text('✗ API Key valid but missing required APIs');
            jQuery('.error-maps').text('Enable Maps JavaScript API, Places API, and Geocoding API in Google Cloud Console.');
        }
    };
    
    // Add timeout
    setTimeout(function() {
        if (button.hasClass('testing')) {
            button.removeClass('testing').prop('disabled', false);
            result.removeClass('success').addClass('error').text('✗ API test timeout');
            jQuery('.error-maps').text('Request timeout. Check your internet connection and API key.');
            if (window.testApiCallback) {
                delete window.testApiCallback;
            }
        }
    }, 15000);
    
    document.head.appendChild(script);
}

/**
 * Refresh preview manually
 */
function refreshPreview(type = 'all') {
    if (type === 'pinpoint') {
        updatePinpointSelectorPreview();
        showTemporaryMessage('Pinpoint selector preview refreshed!', 'success');
    } else if (type === 'instant') {
        updateInstantCourierPreview();
        showTemporaryMessage('Instant courier preview refreshed!', 'success');
    } else {
        updateAllPreviews();
        showTemporaryMessage('All previews refreshed!', 'success');
    }
}

/**
 * Show temporary message with enhanced styling
 */
function showTemporaryMessage(message, type) {
    // Remove any existing temporary messages
    jQuery('.temporary-message').remove();
    
    const icons = {
        'success': '✅',
        'error': '❌',
        'warning': '⚠️',
        'info': 'ℹ️'
    };
    
    const icon = icons[type] || 'ℹ️';
    const messageDiv = $(`
        <div class="notice notice-${type} is-dismissible temporary-message" style="animation: slideInDown 0.3s ease;">
            <p><span style="margin-right: 8px;">${icon}</span>${message}</p>
            <button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>
        </div>
    `);
    
    jQuery('.agenwebsite-shipping-settings').prepend(messageDiv);
    
    // Auto-dismiss after delay
    setTimeout(function() {
        messageDiv.fadeOut(400, function() {
            messageDiv.remove();
        });
    }, type === 'error' ? 5000 : 3000);
    
    // Handle manual dismiss
    messageDiv.find('.notice-dismiss').on('click', function() {
        messageDiv.fadeOut(200, function() {
            messageDiv.remove();
        });
    });
}

/**
 * Show auto-save indicator
 */
function showAutoSaveIndicator() {
    const indicator = jQuery('.auto-save-indicator');
    if (indicator.length === 0) {
        jQuery('form').prepend('<div class="auto-save-indicator">Changes will be saved when you click "Save Changes"</div>');
    }
}

/**
 * Validate Maps settings
 */
function validateMapsSettings() {
    const language = jQuery('#google_maps_language').val();
    const region = jQuery('#google_maps_region').val();
    const zoomLevel = jQuery('#google_maps_zoom_level').val();
    
    // Validate zoom level
    if (zoomLevel < 1 || zoomLevel > 20) {
        jQuery('#google_maps_zoom_level').addClass('error');
        showFieldError(jQuery('#google_maps_zoom_level'), 'Zoom level must be between 1 and 20');
    } else {
        jQuery('#google_maps_zoom_level').removeClass('error');
        hideFieldError(jQuery('#google_maps_zoom_level'));
    }
    
    // Show info about language/region combination
    if (language && region) {
        showTemporaryMessage(`Maps will display in ${getLanguageName(language)} for ${getRegionName(region)} region`, 'info');
    }
}

/**
 * Get language name from code
 */
function getLanguageName(code) {
    const languages = {
        'id': 'Indonesian',
        'en': 'English',
        'ms': 'Malay',
        'th': 'Thai',
        'vi': 'Vietnamese'
    };
    return languages[code] || code;
}

/**
 * Get region name from code
 */
function getRegionName(code) {
    const regions = {
        'ID': 'Indonesia',
        'MY': 'Malaysia',
        'SG': 'Singapore',
        'TH': 'Thailand',
        'VN': 'Vietnam'
    };
    return regions[code] || code;
}

/**
 * Initialize help tooltips
 */
function initializeHelpTooltips() {
    // Add enhanced tooltips for complex settings
    jQuery('[data-help]').each(function() {
        const helpText = $(this).data('help');
        $(this).attr('title', helpText);
    });
    
    // Initialize WordPress-style help tips if available
    if (typeof wc_help_tip !== 'undefined') {
        jQuery('.woocommerce-help-tip').tipTip({
            'attribute': 'data-tip',
            'fadeIn': 50,
            'fadeOut': 50,
            'delay': 200
        });
    }
}

/**
 * Enhanced form validation with better UX
 */
function validateFormWithUX() {
    let isValid = true;
    let firstErrorField = null;
    
    // Validate required fields
    jQuery('.form-table input[required], .form-table select[required]').each(function() {
        const field = $(this);
        const value = field.val();
        
        if (!value || value.trim() === '') {
            field.addClass('error');
            showFieldError(field, 'This field is required');
            if (!firstErrorField) firstErrorField = field;
            isValid = false;
        } else {
            field.removeClass('error');
            hideFieldError(field);
        }
    });
    
    // Validate color fields
    jQuery('.color-picker').each(function() {
        const field = $(this);
        const value = field.val();
        
        if (value && !/^#[0-9A-F]{6}$/i.test(value)) {
            field.addClass('error');
            showFieldError(field, 'Please enter a valid hex color (e.g., #FF0000)');
            if (!firstErrorField) firstErrorField = field;
            isValid = false;
        } else {
            field.removeClass('error');
            hideFieldError(field);
        }
    });
    
    // Scroll to first error field if any
    if (!isValid && firstErrorField) {
        jQuery('html, body').animate({
            scrollTop: firstErrorField.offset().top - 100
        }, 500);
        firstErrorField.focus();
    }
    
    return isValid;
}

/**
 * Darken a color by a percentage
 */
function darkenColor(color, percent) {
    const num = parseInt(color.replace("#",""), 16);
    const amt = Math.round(2.55 * percent);
    const R = (num >> 16) - amt;
    const G = (num >> 8 & 0x00FF) - amt;
    const B = (num & 0x0000FF) - amt;
    return "#" + (0x1000000 + (R<255?R<1?0:R:255)*0x10000 +
        (G<255?G<1?0:G:255)*0x100 + (B<255?B<1?0:B:255))
        .toString(16).slice(1);
}

/**
 * Show field error
 */
function showFieldError(field, message) {
    const errorDiv = field.siblings('.field-error');
    if (errorDiv.length === 0) {
        field.after('<div class="field-error">' + message + '</div>');
    } else {
        errorDiv.text(message);
    }
}

/**
 * Hide field error
 */
function hideFieldError(field) {
    field.siblings('.field-error').remove();
}

function license_check_status(license = '') {
    jQuery.ajax({
        url: aw_shipping.ajax_url,
        type: 'POST',
        data: {
            action: 'agenwebsite_shipping_license_status',
            _wpnonce: aw_shipping._wpnonce,
            license: license
        },
        success: function (response) {
            jQuery('#wc_agenwebsite_status tbody').html(response.message);
        },
        error: function(response) {
            jQuery('#wc_agenwebsite_status tbody').html('Gagal terhubung dengan AgenWebsite');
        }
    })
}

// Add CSS animations for enhanced UX
if (!document.getElementById('admin-animations')) {
    const style = document.createElement('style');
    style.id = 'admin-animations';
    style.textContent = `
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .temporary-message {
            border-left-width: 4px !important;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1) !important;
        }
        
        .form-table .error {
            animation: shake 0.3s ease-in-out;
            border-color: #dc2626 !important;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        .aw-loading {
            position: relative;
            overflow: hidden;
        }
        
        .aw-loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.6), transparent);
            animation: loading-shine 1.5s infinite;
        }
        
        @keyframes loading-shine {
            to { left: 100%; }
        }
    `;
    document.head.appendChild(style);
}

// Initialize enhanced features when document is ready
jQuery(document).ready(function($) {
    // Initialize color picker with enhanced callbacks
    $(".color-picker").wpColorPicker({
        change: function(event, ui) {
            updateAllPreviews();
            showAutoSaveIndicator();
        },
        clear: function() {
            updateAllPreviews();
            showAutoSaveIndicator();
        }
    });
    
    // Enhanced form submission validation
    jQuery('form').on('submit', function(e) {
        if (!validateFormWithUX()) {
            e.preventDefault();
            showTemporaryMessage('Please fix the errors above before saving', 'error');
            return false;
        }
        
        // Show saving indicator
        const submitButton = $(this).find('input[type="submit"]');
        submitButton.val('Saving...').prop('disabled', true);
    });
    
    // Real-time validation for better UX
    jQuery('.form-table input, .form-table select').on('blur', function() {
        const field = $(this);
        if (field.attr('required') && !field.val()) {
            field.addClass('error');
            showFieldError(field, 'This field is required');
        } else {
            field.removeClass('error');
            hideFieldError(field);
        }
    });
});