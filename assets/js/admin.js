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
 * Note: Google Maps API Key testing is no longer needed
 * The plugin now uses OpenStreetMap which doesn't require API keys
 */

/**
 * Refresh preview manually (deprecated - preview functions have been removed)
 */
function refreshPreview(type = 'all') {
    showTemporaryMessage('Preview functionality has been removed', 'info');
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
    const messageDiv = $(
        '<div class="notice notice-' + type + ' is-dismissible temporary-message" style="animation: slideInDown 0.3s ease;">\
            <p><span style="margin-right: 8px;">' + icon + '</span>' + message + '</p>\
            <button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>\
        </div>'
    );
    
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
    // No-op; previously used for Google Maps key validation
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
            license: license,
            // Send context to server for analytics
            page: 'agenwebsite_shipping',
            tab: new URLSearchParams(window.location.search).get('tab') || 'general'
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
    if ($.fn.wpColorPicker) {
        $(".color-picker").wpColorPicker({
            change: function(event, ui) {
                showAutoSaveIndicator();
            },
            clear: function() {
                showAutoSaveIndicator();
            }
        });
    }
    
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