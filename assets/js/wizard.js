/**
 * AgenWebsite Shipping Setup Wizard JavaScript
 */
(function($) {
    'use strict';

    var AWWizard = {
        /**
         * Initialize wizard
         */
        init: function() {
            this.bindEvents();
            this.initializeComponents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // License selection with popup
            $('.aw-select-license').on('click', this.handleLicenseSelectionWithPopup);
            
            // License activation in the new form
            $('#activate-existing-license').on('click', this.handleExistingLicenseActivation);
            $('#existing_license_key').on('input', this.resetValidation);
            
            // Modal controls
            $('.aw-wizard-modal-close, .aw-wizard-modal-overlay').on('click', this.closeModal);
            $('#proceed-to-website').on('click', this.proceedToWebsite);
            
            // Old license activation (for setup step)
            $('#activate-license').on('click', this.handleLicenseActivation);
            $('#license_key').on('input', this.resetValidation);
            
            // Form submission with AJAX
            $('.aw-setup-wizard-form').on('submit', this.handleFormSubmit);
            
            // Note: Courier selection is now handled by the field component
            // See: /views/fields/field-courier-selector.php
            
            // Enhanced select initialization
            if ($.fn.select2 && $('.aw-enhanced-select').length) {
                $('.aw-enhanced-select').select2({
                    width: '100%'
                });
            }
        },

        /**
         * Initialize UI components
         */
        initializeComponents: function() {
            // Initialize tooltips if available
            if ($.fn.tooltip) {
                $('[data-tooltip]').tooltip();
            }
            
            // Auto-focus first input
            $('.aw-wizard-step input:visible:first').focus();
            
            // Initialize enhanced select for setup step
            if (aw_wizard.current_step === 'setup' && $.fn.select2) {
                $('.aw-enhanced-select').select2({
                    width: '100%',
                    placeholder: aw_wizard.i18n.select_city || 'Pilih kota...'
                });
            }
            
            // Bind setup step specific events
            if (aw_wizard.current_step === 'setup') {
                this.initializeSetupStep();
            }
            
            // Bind services step specific events
            if (aw_wizard.current_step === 'services') {
                this.initializeServicesStep();
            }
        },
        
        /**
         * Initialize setup step components
         */
        initializeSetupStep: function() {
            var self = this;
            
            // Note: Origin selector and courier selector are now handled by field components
            // See: /views/fields/field-origin-city.php
            // See: /views/fields/field-courier-selector.php
            
            // Validate ZIP code input
            $('#zipcode').on('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '').substring(0, 5);
            });
        },
        
        /**
         * Note: Free license modal is now handled by field component
         * See: /views/fields/field-courier-selector.php
         */
        showFreeLicenseModal: function($newCard) {
            // This function is deprecated - handled by field component
        },
        
        /**
         * Initialize services step components
         */
        initializeServicesStep: function() {
            // Select all functionality is handled in the step-services.php inline script
            // Additional functionality can be added here if needed
            
            // Validate at least one service is selected on form submission
            $('.aw-setup-wizard-form').on('submit', function(e) {
                var selectedServices = $(this).find('input[name*="[enable]"]:checked').length;
                
                if (selectedServices === 0) {
                    e.preventDefault();
                    alert('Harap aktifkan minimal satu layanan pengiriman');
                    return false;
                }
            });
        },

        /**
         * Handle license selection with popup for pricing options
         */
        handleLicenseSelectionWithPopup: function(e) {
            e.preventDefault();
            
            var licenseType = $(this).data('license-type');
            var $modal = $('#license-popup-modal');
            
            // Store license type
            $('#license_type').val(licenseType);
            
            // Set modal content based on license type
            var modalTitle = '';
            var licenseUrl = '';
            
            switch(licenseType) {
                case 'free':
                    modalTitle = 'Cara Mendapatkan Lisensi Gratis';
                    licenseUrl = 'https://www.agenwebsite.com/products/agenwebsite-shipping?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-free-popup';
                    break;
                case 'trial':
                    modalTitle = 'Cara Mendapatkan Lisensi Trial';
                    licenseUrl = 'https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-trial-popup';
                    break;
                case 'paid':
                    modalTitle = 'Cara Mendapatkan Lisensi Premium';
                    licenseUrl = 'https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=wizard-paid-popup';
                    break;
            }
            
            // Update modal content
            $('#modal-title').text(modalTitle);
            $('#license_url').val(licenseUrl);
            
            // Show modal
            $modal.fadeIn(300);
            $('body').css('overflow', 'hidden');
        },
        
        /**
         * Close modal
         */
        closeModal: function(e) {
            if (e) e.preventDefault();
            
            $('#license-popup-modal').fadeOut(300);
            $('body').css('overflow', '');
        },
        
        /**
         * Proceed to website and handle post-action
         */
        proceedToWebsite: function(e) {
            e.preventDefault();
            
            var licenseUrl = $('#license_url').val();
            
            if (licenseUrl) {
                // Open website in new tab
                window.open(licenseUrl, '_blank');
                
                // Close modal
                AWWizard.closeModal();
                
                // Focus on input field
                $('#existing_license_key').focus();
                
                // Smooth scroll to form section with delay
                setTimeout(function() {
                    $('html, body').animate({
                        scrollTop: $('.aw-wizard-existing-license-section').offset().top - 100
                    }, 800, 'swing', function() {
                        // Add highlight animation to form
                        $('.aw-wizard-form-highlight').addClass('pulse-highlight');
                        setTimeout(function() {
                            $('.aw-wizard-form-highlight').removeClass('pulse-highlight');
                        }, 1500);
                    });
                }, 500);
            }
        },
        
        /**
         * Handle existing license activation (new form in license selection step)
         */
        handleExistingLicenseActivation: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $licenseKey = $('#existing_license_key');
            var licenseKey = $licenseKey.val().trim();
            
            // Reset validation state
            AWWizard.resetValidation();
            
            // Validate input
            if (!licenseKey) {
                AWWizard.showError('Kode lisensi wajib diisi untuk melanjutkan');
                $licenseKey.focus();
                return;
            }
            
            // Show loading state
            $('.aw-wizard-license-validation').slideDown();
            $('.aw-wizard-loading').show();
            $('.aw-wizard-success, .aw-wizard-error').hide();
            $button.prop('disabled', true);
            
            var originalText = $button.text();
            $button.text('Memverifikasi...');
            
            // Submit form with license to validate and proceed
            $('#license_type').val('existing');
            
            // Create temporary form data
            var formData = {
                license_key: licenseKey,
                license_type: 'existing'
            };
            
            // Save via AJAX
            AWWizard.saveStep('license-activation-selection', formData, function(response) {
                if (response.success) {
                    $('.aw-wizard-loading').hide();
                    $('.aw-wizard-success').show();
                    
                    // Proceed to next step after delay
                    setTimeout(function() {
                        if (response.data.next_step) {
                            window.location.href = AWWizard.getStepUrl(response.data.next_step);
                        } else {
                            // Submit the form to proceed normally
                            $('.aw-setup-wizard-form').submit();
                        }
                    }, 1500);
                } else {
                    AWWizard.showError(response.data || 'Kode lisensi tidak valid. Silakan periksa kembali.');
                    $button.prop('disabled', false).text(originalText);
                }
            }, function() {
                AWWizard.showError('Terjadi kesalahan. Silakan coba lagi.');
                $button.prop('disabled', false).text(originalText);
            });
        },
        
        /**
         * Handle license selection (old function for backward compatibility)
         */
        handleLicenseSelection: function(e) {
            e.preventDefault();
            
            var licenseType = $(this).data('license-type');
            $('#license_type').val(licenseType);
            
            // Show loading state on button
            var $button = $(this);
            var originalText = $button.text();
            $button.prop('disabled', true).text(aw_wizard.i18n.saving);
            
            // Submit form programmatically
            setTimeout(function() {
                $('.aw-setup-wizard-form').submit();
            }, 500);
        },

        /**
         * Handle license activation
         */
        handleLicenseActivation: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $licenseKey = $('#license_key');
            var licenseKey = $licenseKey.val().trim();
            
            // Reset validation state
            AWWizard.resetValidation();
            
            // Validate input
            if (!licenseKey) {
                AWWizard.showError('Kode lisensi wajib diisi untuk melanjutkan');
                $licenseKey.focus();
                return;
            }
            
            // Show loading state
            $('.aw-wizard-license-validation').slideDown();
            $('.aw-wizard-loading').show();
            $('.aw-wizard-success, .aw-wizard-error').hide();
            $button.prop('disabled', true);
            
            // Save via AJAX
            AWWizard.saveStep('license-activation', {
                license_key: licenseKey
            }, function(response) {
                if (response.success) {
                    $('.aw-wizard-loading').hide();
                    $('.aw-wizard-success').show();
                    
                    // Proceed to next step after delay
                    setTimeout(function() {
                        if (response.data.next_step) {
                            window.location.href = AWWizard.getStepUrl(response.data.next_step);
                        } else if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        }
                    }, 1500);
                } else {
                    AWWizard.showError(response.data || aw_wizard.i18n.error);
                    $button.prop('disabled', false);
                }
            }, function() {
                AWWizard.showError(aw_wizard.i18n.error);
                $button.prop('disabled', false);
            });
        },

        /**
         * Handle form submission
         */
        handleFormSubmit: function(e) {
            var $form = $(this);
            var currentStep = aw_wizard.current_step;
            
            // Skip AJAX for certain steps that need regular form submission
            if (currentStep === 'welcome' || currentStep === 'license-selection') {
                return true;
            }
            
            // For setup step, do validation before submission
            if (currentStep === 'setup') {
                var licenseKey = $form.find('#license_key').val();
                var origin = $form.find('#origin').val();
                var zipcode = $form.find('#zipcode').val();
                var selectedCouriers = $form.find('input[name="courier[]"]:checked').length;
                var licenseRequired = $form.find('#license_key').attr('required') !== undefined;
                
                // Only validate license if required (not already activated)
                if (licenseRequired && (!licenseKey || licenseKey.trim() === '')) {
                    alert('Kode lisensi wajib diisi');
                    $form.find('#license_key').focus();
                    return false;
                }
                if (!origin) {
                    alert('Kota asal wajib dipilih');
                    $form.find('#origin').focus();
                    return false;
                }
                if (!zipcode || zipcode.trim() === '') {
                    alert('Kode POS wajib diisi');
                    $form.find('#zipcode').focus();
                    return false;
                }
                if (selectedCouriers === 0) {
                    alert('Silakan pilih minimal satu kurir untuk melanjutkan. Pengiriman tidak dapat berfungsi tanpa kurir yang aktif.');
                    // Scroll to courier section
                    $('html, body').animate({
                        scrollTop: $('.aw-wizard-courier-grid').offset().top - 100
                    }, 500);
                    return false;
                }
                // Continue with regular form submission for setup
                return true;
            }
            
            // For services step, validate service selection
            if (currentStep === 'services') {
                var selectedServices = $form.find('input[name*="[enable]"]:checked').length;
                
                if (selectedServices === 0) {
                    alert('Harap aktifkan minimal satu layanan pengiriman');
                    return false;
                }
                // Continue with regular form submission for services
                return true;
            }
            
            e.preventDefault();
            
            // Validate form
            if (!AWWizard.validateForm($form)) {
                return false;
            }
            
            // Get form data
            var formData = AWWizard.getFormData($form);
            
            // Show loading state
            var $submitButton = $form.find('button[type="submit"]');
            var originalText = $submitButton.text();
            $submitButton.prop('disabled', true).text(aw_wizard.i18n.saving);
            
            // Save via AJAX
            AWWizard.saveStep(currentStep, formData, function(response) {
                if (response.success) {
                    if (response.data.next_step) {
                        window.location.href = AWWizard.getStepUrl(response.data.next_step);
                    } else if (response.data.redirect) {
                        window.location.href = response.data.redirect;
                    }
                } else {
                    alert(response.data || aw_wizard.i18n.error);
                    $submitButton.prop('disabled', false).text(originalText);
                }
            }, function() {
                alert(aw_wizard.i18n.error);
                $submitButton.prop('disabled', false).text(originalText);
            });
        },

        /**
         * Note: Courier combination selection is now handled by field component
         * See: /views/fields/field-courier-selector.php
         */
        handleCourierCombination: function(e) {
            // This function is deprecated - handled by field component
            e.preventDefault();
        },

        /**
         * Validate form
         */
        validateForm: function($form) {
            var isValid = true;
            
            // Check required fields
            $form.find('[required]').each(function() {
                var $field = $(this);
                var value = $field.val();
                
                if (!value || value.trim() === '') {
                    $field.addClass('error');
                    isValid = false;
                } else {
                    $field.removeClass('error');
                }
            });
            
            // Special validation for courier selection
            if (typeof aw_wizard !== 'undefined' && aw_wizard.current_step === 'courier-selection') {
                if ($('.aw-wizard-courier-card input:checked').length === 0) {
                    alert('Silakan pilih minimal satu kurir untuk melanjutkan.');
                    isValid = false;
                }
            }
            
            return isValid;
        },
            

        /**
         * Get form data
         */
        getFormData: function($form) {
            var data = {};
            
            // Get all form inputs
            $form.find('input, select, textarea').each(function() {
                var $field = $(this);
                var name = $field.attr('name');
                var value = $field.val();
                var type = $field.attr('type');
                
                if (!name || name === 'save_step') {
                    return;
                }
                
                // Handle arrays (like courier[])
                if (name.indexOf('[]') !== -1) {
                    var arrayName = name.replace('[]', '');
                    if (!data[arrayName]) {
                        data[arrayName] = [];
                    }
                    
                    if (type === 'checkbox' || type === 'radio') {
                        if ($field.is(':checked')) {
                            data[arrayName].push(value);
                        }
                    }
                } else {
                    if (type === 'checkbox') {
                        data[name] = $field.is(':checked') ? value : '';
                    } else if (type === 'radio') {
                        if ($field.is(':checked')) {
                            data[name] = value;
                        }
                    } else {
                        data[name] = value;
                    }
                }
            });
            
            return data;
        },

        /**
         * Save step via AJAX
         */
        saveStep: function(step, data, successCallback, errorCallback) {
            $.ajax({
                url: aw_wizard.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_wizard_save_step',
                    nonce: aw_wizard.nonce,
                    step: step,
                    data: data
                },
                success: successCallback,
                error: errorCallback
            });
        },

        /**
         * Get step URL
         */
        getStepUrl: function(step) {
            var url = window.location.href.split('?')[0];
            return url + '?page=aw-setup&step=' + step;
        },

        /**
         * Show error message
         */
        showError: function(message) {
            $('.aw-wizard-loading').hide();
            $('.aw-wizard-error').show().find('.error-message').text(message);
            $('.aw-wizard-license-validation').addClass('shake');
            
            setTimeout(function() {
                $('.aw-wizard-license-validation').removeClass('shake');
            }, 500);
        },

        /**
         * Reset validation state
         */
        resetValidation: function() {
            $('.aw-wizard-license-validation').hide();
            $('.aw-wizard-error, .aw-wizard-success').hide();
            $('.error').removeClass('error');
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        AWWizard.init();
    });

    // Add animations
    $('<style>')
        .prop('type', 'text/css')
        .html('.shake { animation: shake 0.5s; } @keyframes shake { 0%, 100% { transform: translateX(0); } 25% { transform: translateX(-10px); } 75% { transform: translateX(10px); } } .pulse-highlight { animation: pulseHighlight 1.5s ease-in-out; } @keyframes pulseHighlight { 0%, 100% { box-shadow: 0 2px 8px rgba(0, 115, 170, 0.1); } 50% { box-shadow: 0 4px 20px rgba(0, 115, 170, 0.4); } }')
        .appendTo('head');

})(jQuery);