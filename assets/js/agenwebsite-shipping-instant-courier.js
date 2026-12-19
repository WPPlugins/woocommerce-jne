/**
 * AgenWebsite Shipping Instant Courier JavaScript
 *
 * @package AgenWebsite Shipping
 * @since 1.0.0
 * @updated 2.1.13 - Combined with Leaflet implementation
 */

(function ($) {
    'use strict';

    /**
     * AgenWebsite Instant Courier Module - Open Source Maps Version
     */
    const AWInstantCourier = {
        // Module properties
        map: null,
        marker: null,
        defaultLat: -6.1753917,
        defaultLng: 106.8271533,
        currentLatLng: null,
        isInitialized: false,
        customIcon: null,
        previousSearchValue: '',
        searchActionPerformed: false,
        currentFieldId: null,

        // Stale-pin guard: the address (state|city|postcode|kota-kecamatan) each pin
        // was set for, keyed by field prefix ('billing' / 'shipping'), and a flag
        // while the plugin itself fills the address from a picked pin.
        pinAddressSig: {},
        applyingPinAddress: false,
        stalePinTimers: {},

        // Loading states
        loadingStates: {
            modal: false,
            map: false,
            geocoding: false,
            search: false,
            location: false,
            ajax: false
        },

        /**
         * Pinpoint text from Ubah Bahasa (aw_shipping_instant.i18n, built by
         * aw_shipping_pinpoint_texts()), keyed without the lang_pinpoint_ prefix.
         */
        t: function (key) {
            const i18n = (typeof aw_shipping_instant !== 'undefined' && aw_shipping_instant.i18n) || {};
            return i18n['lang_pinpoint_' + key] || '';
        },

        /**
         * Escape merchant-editable text before it goes into an HTML string
         */
        escapeHtml: function (text) {
            return $('<div>').text(text == null ? '' : String(text)).html();
        },

        /**
         * Initialize the module
         */
        init: function () {
            if (typeof aw_shipping === 'undefined' || typeof aw_shipping_instant === 'undefined') {
                /* debug log removed */
                return false;
            }

            // Set default values from localized data
            if (aw_shipping_instant.default_latitude && aw_shipping_instant.default_longitude) {
                this.defaultLat = parseFloat(aw_shipping_instant.default_latitude);
                this.defaultLng = parseFloat(aw_shipping_instant.default_longitude);
            }

            // Apply configuration settings to the page
            this.applyConfiguration();
            this.bindEvents();
            this.setupBillingField();
            this.initializeMiniMaps();
            this.watchAddressForStalePin();
        },

        /**
         * The checkout address a pin belongs to, as one comparable string.
         */
        addressSignature: function (prefix) {
            return ['#' + prefix + '_state', '#' + prefix + '_city', '#' + prefix + '_postcode', '#agenwebsite_' + prefix + '_city']
                .map(function (selector) {
                    const $el = $(selector);
                    return $el.length ? String($el.val() || '').trim().toLowerCase() : '';
                })
                .join('|');
        },

        rememberPinAddress: function (prefix) {
            this.pinAddressSig[prefix] = this.addressSignature(prefix);
        },

        /**
         * Stale pin: instant couriers price by the pin, not the address. When the
         * buyer changes province/city/district/postcode after setting a pin, the pin
         * is cleared (and with it the instant rates, on the checkout update) and the
         * buyer is asked for a new one. Classic checkout only: the pinpoint field is
         * not rendered on the block checkout.
         */
        watchAddressForStalePin: function () {
            const self = this;

            // A pin that came with the page belongs to the address the page loaded
            // with; wait for the city field scripts to settle before reading it.
            setTimeout(function () {
                ['billing', 'shipping'].forEach(function (prefix) {
                    const value = $('input#agenwebsite_' + prefix + '_pinpoint').val();
                    if (value && value.indexOf(',') !== -1 && self.pinAddressSig[prefix] === undefined) {
                        self.rememberPinAddress(prefix);
                    }
                });
            }, 1500);

            ['billing', 'shipping'].forEach(function (prefix) {
                const selectors = ['#' + prefix + '_state', '#' + prefix + '_city', '#' + prefix + '_postcode', '#agenwebsite_' + prefix + '_city'].join(', ');
                $(document).on('change', selectors, function () {
                    if (self.applyingPinAddress) return;
                    // Several fields change in one go (a province change clears city
                    // and postcode): judge once the burst is over.
                    clearTimeout(self.stalePinTimers[prefix]);
                    self.stalePinTimers[prefix] = setTimeout(function () {
                        self.checkStalePin(prefix);
                    }, 300);
                });
            });
        },

        checkStalePin: function (prefix) {
            if (this.applyingPinAddress) return;
            const fieldId = 'agenwebsite_' + prefix + '_pinpoint';
            const value = $('input#' + fieldId).val();
            const remembered = this.pinAddressSig[prefix];
            if (!value || remembered === undefined) return;
            if (this.addressSignature(prefix) === remembered) return;
            this.clearPin(fieldId, prefix);
        },

        /**
         * Remove a pin: empty field, empty-state card (mirrors render_map_pinpoint_field()
         * in PHP), a prompt, and a checkout update so the instant rates go too.
         */
        clearPin: function (fieldId, prefix) {
            const self = this;
            delete this.pinAddressSig[prefix];
            $('input#' + fieldId).val('');
            if (this.currentFieldId === fieldId) {
                this.currentLatLng = null;
            }

            const pinIcon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>';
            const $display = $('#' + fieldId + '_display');
            $display.removeClass('has-coordinates').addClass('empty-state').html(
                '<div class="aw-map-empty">' +
                    '<div class="aw-map-icon">' + pinIcon + '</div>' +
                    '<div class="aw-map-text">' +
                        '<h4>' + self.escapeHtml(self.t('empty_title')) + '</h4>' +
                        '<p>' + self.escapeHtml(self.t('empty_desc')) + '</p>' +
                    '</div>' +
                    '<button type="button" class="aw-map-button primary">' + self.escapeHtml(self.t('select_button')) + '</button>' +
                '</div>'
            );

            // A notice, not showError(): its "Gagal:" prefix does not fit here.
            const $field = $('#' + fieldId + '_field');
            $field.find('.aw-pin-stale-notice').remove();
            $('<div class="aw-pin-stale-notice" role="status"></div>')
                .css({ background: '#fff8e5', border: '1px solid #f0b849', color: '#6b4e00', padding: '10px 12px', borderRadius: '8px', margin: '8px 0', fontSize: '14px' })
                .text(this.t('address_changed') || 'Alamat pengiriman berubah, titik lokasi dihapus. Pilih ulang titik lokasi agar ongkir kurir instan sesuai alamat baru.')
                .prependTo($field);

            if (typeof aw_shipping !== 'undefined' && aw_shipping.page_context !== 'my_account') {
                $('body').trigger('update_checkout');
            }
        },

        /**
         * Apply configuration settings from PHP
         */
        applyConfiguration: function () {
            if (typeof aw_shipping_instant === 'undefined') return;

            // Get settings with defaults
            const settings = {
                primary_color: aw_shipping_instant.primary_color || '#ff7f00',
                button_style: aw_shipping_instant.button_style || 'rounded',
                modal_size: aw_shipping_instant.modal_size || 'medium',
                map_height: aw_shipping_instant.map_height || '400',
                enable_animations: aw_shipping_instant.enable_animations || 'yes'
            };

            // Apply CSS custom properties for dynamic styling
            const root = document.documentElement;
            root.style.setProperty('--aw-primary-color', settings.primary_color);
            root.style.setProperty('--aw-primary-hover', this.darkenColor(settings.primary_color, 10));
            root.style.setProperty('--aw-primary-dark', this.darkenColor(settings.primary_color, 20));
            root.style.setProperty('--aw-map-height', settings.map_height + 'px');

            // Apply animation settings
            if (settings.enable_animations === 'no') {
                $('body').addClass('aw-no-animations');
            }

            // Apply button style classes to existing buttons
            $('.button-pinpoint-instant_courier, #button_pinpoint_instant_courier')
                .addClass('button-style-' + settings.button_style);

            // Apply modal size classes
            $('.modal-instant-courier-content')
                .addClass('modal-size-' + settings.modal_size);

            // Store settings for later use
            this.settings = settings;
        },

        /**
         * Darken a hex color by a percentage
         */
        darkenColor: function (hex, percent) {
            // Remove # if present
            hex = hex.replace('#', '');

            // Convert to RGB
            const r = parseInt(hex.substr(0, 2), 16);
            const g = parseInt(hex.substr(2, 2), 16);
            const b = parseInt(hex.substr(4, 2), 16);

            // Calculate darker values
            const newR = Math.max(0, Math.min(255, r - (r * percent / 100)));
            const newG = Math.max(0, Math.min(255, g - (g * percent / 100)));
            const newB = Math.max(0, Math.min(255, b - (b * percent / 100)));

            // Convert back to hex
            return '#' + [newR, newG, newB].map(val => {
                const hex = Math.round(val).toString(16);
                return hex.length === 1 ? '0' + hex : hex;
            }).join('');
        },

        /**
         * Loading State Management
         */
        showLoading: function (container, type = 'spinner', text = '') {
            const $container = $(container);
            if ($container.length === 0) return;

            // Remove existing loading overlay
            this.hideLoading(container);

            let loadingHtml = '';

            switch (type) {
                case 'dots':
                    loadingHtml = `
                        <div class="aw-loading-overlay active">
                            <div class="aw-spinner-with-text">
                                <div class="aw-dots-spinner">
                                    <div class="dot"></div>
                                    <div class="dot"></div>
                                    <div class="dot"></div>
                                </div>
                                ${text ? `<div class="aw-spinner-text">${this.escapeHtml(text)}</div>` : ''}
                            </div>
                        </div>
                    `;
                    break;
                case 'shimmer':
                    loadingHtml = `
                        <div class="aw-loading-overlay active">
                            <div class="aw-shimmer" style="width: 100%; height: 20px; border-radius: 4px;"></div>
                        </div>
                    `;
                    break;
                default: // spinner
                    loadingHtml = `
                        <div class="aw-loading-overlay active">
                            <div class="aw-spinner-with-text">
                                <div class="aw-spinner"></div>
                                ${text ? `<div class="aw-spinner-text">${this.escapeHtml(text)}</div>` : ''}
                            </div>
                        </div>
                    `;
            }

            $container.css('position', 'relative').append(loadingHtml);
        },

        hideLoading: function (container) {
            const $container = $(container);
            const $overlay = $container.find('.aw-loading-overlay');

            if ($overlay.length > 0) {
                $overlay.removeClass('active');
                setTimeout(() => {
                    $overlay.remove();
                }, 300); // Match CSS transition duration
            }
        },

        showButtonLoading: function (button, originalText) {
            const $button = $(button);
            $button.addClass('aw-btn-loading')
                .attr('disabled', true)
                .data('original-text', originalText || $button.text());
        },

        hideButtonLoading: function (button) {
            const $button = $(button);
            const originalText = $button.data('original-text');

            $button.removeClass('aw-btn-loading')
                .removeAttr('disabled');

            if (originalText) {
                $button.text(originalText);
            }
        },

        showError: function (message, container = null, autoHide = true) {
            const errorColor = '#c33';
            const errorHtml = `
                <div class="aw-error-message aw-error-shake" style="
                    background: #fee;
                    border: 1px solid #f66;
                    color: ${errorColor};
                    padding: 12px;
                    border-radius: 8px;
                    margin: 8px 0;
                    font-size: 14px;
                    animation: ${this.settings?.enable_animations !== 'no' ? 'awShake 0.6s ease-in-out' : 'none'};
                ">
                    <strong>${this.escapeHtml(this.t('error_prefix'))}</strong> ${this.escapeHtml(message)}
                </div>
            `;

            if (container) {
                $(container).prepend(errorHtml);
            } else {
                // Default error placement
                if ($('#aw-instant-error').length === 0) {
                    $(errorHtml)
                        .attr('id', 'aw-instant-error')
                        .insertBefore('#agenwebsite_billing_pinpoint_field')
                        .addClass(this.settings?.enable_animations !== 'no' ? 'aw-fade-in' : '');
                }
            }

            if (autoHide) {
                setTimeout(() => {
                    $('.aw-error-message').fadeOut(300, function () {
                        $(this).remove();
                    });
                }, 5000);
            }
        },

        showSuccess: function (message, container = null) {
            const successHtml = `
                <div class="aw-success-message aw-success-checkmark" style="
                    background: #efe;
                    border: 1px solid #6f6;
                    color: #363;
                    padding: 12px;
                    border-radius: 8px;
                    margin: 8px 0;
                    font-size: 14px;
                ">
                    <strong>${this.escapeHtml(this.t('success_prefix'))}</strong> ${this.escapeHtml(message)}
                </div>
            `;

            if (container) {
                $(container).prepend(successHtml);
            } else {
                $(successHtml)
                    .insertBefore('#agenwebsite_billing_pinpoint_field')
                    .addClass(this.settings?.enable_animations !== 'no' ? 'aw-bounce-in' : '');
            }

            setTimeout(() => {
                $('.aw-success-message').fadeOut(300, function () {
                    $(this).remove();
                });
            }, 3000);
        },

        /**
         * Setup billing pinpoint field
         */
        setupBillingField: function () {
            // Setup for the new map display
            this.setupMapFields();

            // Fix WooCommerce form reordering issue
            this.fixMapDisplayPosition();

            // Set initial address if coordinates exist
            const fieldValue = $('#agenwebsite_billing_pinpoint').val();
            if (fieldValue && fieldValue.includes(',')) {
                const [lat, lng] = fieldValue.split(',');
                this.currentLatLng = {
                    lat: parseFloat(lat),
                    lng: parseFloat(lng)
                };

                // Initialize mini maps for fields with coordinates
                this.initializeMiniMaps();
            }
        },

        /**
         * Fix map display position after WooCommerce reorders form
         */
        fixMapDisplayPosition: function () {
            const self = this;

            // Function to move map displays to bottom of their fields
            const moveMapDisplays = function () {
                $('.aw-map-field').each(function () {
                    const $field = $(this);
                    const fieldId = $field.attr('id');
                    const $display = $('#' + fieldId.replace('_field', '_display'));

                    // Check if display exists and is not already inside the field
                    if ($display.length && !$field.find($display).length) {
                        // Move display to bottom of field
                        $field.append($display);
                    }
                });
            };

            // Execute immediately
            moveMapDisplays();

            // Also execute after WooCommerce updates
            $(document.body).on('updated_checkout', function () {
                setTimeout(moveMapDisplays, 100);
            });

            // Execute on checkout init
            $(document.body).on('init_checkout', function () {
                setTimeout(moveMapDisplays, 100);
            });

            // Execute after any AJAX completion that might reorder fields
            $(document).ajaxComplete(function (event, xhr, settings) {
                if (settings.url && settings.url.includes('wc-ajax')) {
                    setTimeout(moveMapDisplays, 100);
                }
            });
        },

        /**
         * Setup map field interactions
         */
        setupMapFields: function () {
            const self = this;

            // Initialize all map fields
            $('.aw-map-display').each(function () {
                const fieldId = $(this).attr('id');
                const $display = $('#' + fieldId.replace('_field', '_display'));

                // Add click handler to the entire map display area
                $display.on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

                    // Set which field is being edited
                    self.currentFieldId = fieldId.replace('_field', '');
                    self.openModal();
                });
            });
        },

        /**
         * Initialize mini maps for fields with coordinates
         */
        initializeMiniMaps: function () {
            const self = this;

            $('.aw-mini-map').each(function () {
                const $miniMap = $(this);
                const lat = parseFloat($miniMap.data('lat'));
                const lng = parseFloat($miniMap.data('lng'));
                const mapId = $miniMap.find('.aw-map-canvas').attr('id');

                if (!isNaN(lat) && !isNaN(lng) && mapId) {
                    // Check if map already exists
                    if ($miniMap.data('leaflet-map')) {
                        return; // Skip if already initialized
                    }

                    // Create mini map
                    const miniMap = L.map(mapId, {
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
                    }).addTo(miniMap);

                    // Add marker — inline SVG pin tinted with the configured
                    // primary color (falls back to the default orange if the
                    // option is missing or not a valid hex color)
                    let pinColor = aw_shipping_instant.primary_color || '#ff7f00';
                    if (!/^#[0-9a-fA-F]{3,8}$/.test(pinColor)) {
                        pinColor = '#ff7f00';
                    }
                    const customIcon = L.divIcon({
                        className: 'aw-pin-div-icon',
                        html: '<svg width="27" height="37" viewBox="0 0 38 52" fill="none" xmlns="http://www.w3.org/2000/svg">' +
                            '<path d="M19 1C9.06 1 1 9.06 1 19c0 13.5 18 32 18 32s18-18.5 18-32C37 9.06 28.94 1 19 1z" fill="' + pinColor + '" stroke="rgba(8,14,28,0.18)" stroke-width="1"/>' +
                            '<circle cx="19" cy="19" r="6.5" fill="#ffffff" fill-opacity="0.95"/></svg>',
                        iconSize: [27, 37],
                        iconAnchor: [13, 37]
                    });

                    L.marker([lat, lng], {
                        icon: customIcon
                    }).addTo(miniMap);

                    // Store map reference
                    $miniMap.data('leaflet-map', miniMap);
                }
            });

            // move the .aw-map-display element to the bottom of the field closest .aw-map-field
            $('.aw-map-display').each(function () {
                const $display = $(this);
                const fieldId = $display.attr('id');
                const $field = $('#' + fieldId.replace('_display', '_field'));
                if ($field.length && !$field.find($display).length) {
                    $field.append($display);
                }
            });
        },

        /**
         * Update field address display
         */
        updateFieldAddress: function (fieldId, latLng) {
            const self = this;
            const $addressDisplay = $('#' + fieldId + '_address');

            if ($addressDisplay.length) {
                $addressDisplay.html('<span class="aw-loading-text">' + self.escapeHtml(self.t('finding_address')) + '</span>');

                $.ajax({
                    url: 'https://api-public.agenwebsite.com/v1/shipping/data',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        latlng: latLng.lat + ',' + latLng.lng
                    }),
                    success: function (response) {
                        if (response.data && response.data.length > 0) {
                            const address = response.data[0].formatted_address;
                            $addressDisplay.html('<i class="dashicons dashicons-location-alt"></i> ' + address);
                        } else {
                            $addressDisplay.html('<i class="dashicons dashicons-warning"></i> ' + self.escapeHtml(self.t('address_not_found')));
                        }
                    },
                    error: function () {
                        $addressDisplay.html('<i class="dashicons dashicons-warning"></i> ' + self.escapeHtml(self.t('address_not_found')));
                    }
                });
            }
        },

        /**
         * Bind all event handlers
         */
        bindEvents: function () {
            const self = this;

            // Modal close button
            $(document).on('click', '.modal-instant-courier-close', function (e) {
                e.preventDefault();
                self.closeModal();
                return false;
            });

            // Click outside modal to close
            $(document).on('click', '#modal_aw_instant_courier_close', function (e) {
                if (e.target.id === 'modal_aw_instant_courier_close') {
                    self.closeModal();
                    return false;
                }
            });

            // ESC key closes the modal
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && $('#modal_aw_instant_courier').is(':visible')) {
                    self.closeModal();
                }
            });

            // Keyboard activation for the focusable close control (role="button")
            $(document).on('keydown', '.modal-instant-courier-close', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    self.closeModal();
                }
            });

            // Pinpoint selection button
            $(document).on('click', '#button_pinpoint_instant_courier', function (e) {
                e.preventDefault();
                self.selectPinpoint();
                return false;
            });

            // "Gunakan Lokasi Saya" GPS button — explicit tap, so surface errors
            // if the user denies/blocks location access.
            $(document).on('click', '#button_use_my_location_instant', function (e) {
                e.preventDefault();
                self.getCurrentLocation(false);
                return false;
            });

            // Search box focus/click - always clear so the user types fresh
            $(document).on('focus click', '#pac-input', function () {
                $(this).val('');
                self.searchActionPerformed = false;
            });

            // Search box blur - clear text
            $(document).on('blur', '#pac-input', function () {
                $(this).val('');
            });

            // Search button mousedown fires before #pac-input's blur, so preventDefault
            // keeps focus on the input and stops the blur handler from clearing the query
            $(document).on('mousedown', '#button_search_instant', function (e) {
                e.preventDefault();
            });

            // Search only runs on explicit "Cari" click or Enter, not while typing
            $(document).on('click', '#button_search_instant', function (e) {
                e.preventDefault();
                self.triggerSearch();
            });

            // Handle search result selection
            $(document).on('click', '.aw-search-result', function () {
                const lat = parseFloat($(this).data('lat'));
                const lng = parseFloat($(this).data('lng'));
                const description = $(this).data('description');

                self.map.setView([lat, lng], 17);
                self.marker.setLatLng([lat, lng]);
                $('#pac-input').val(description);
                self.hideSearchResults();
                self.searchActionPerformed = true;

                // Get address from API
                self.getAddressFromAPI({ lat: lat, lng: lng });
            });

            // Handle enter key in search box
            $(document).on('keydown', '#pac-input', function (e) {
                if (e.keyCode === 13) {
                    e.preventDefault();
                    self.triggerSearch();
                    return false;
                }
            });
        },

        /**
         * Trigger a location search from the current pac-input value
         */
        triggerSearch: function () {
            const query = $('#pac-input').val().trim();
            if (query.length < 3) {
                $('#aw-search-results').html('<div class="aw-search-loading">' + this.escapeHtml(this.t('search_min_chars')) + '</div>').show();
                return;
            }
            this.searchLocation(query);
            this.searchActionPerformed = true;
        },

        /**
         * Initialize Leaflet Map
         */
        initMap: function () {
            try {
                const myLatLng = [
                    this.currentLatLng ? this.currentLatLng.lat : this.defaultLat,
                    this.currentLatLng ? this.currentLatLng.lng : this.defaultLng
                ];

                // Create map instance
                this.map = L.map('instant_maps', {
                    center: myLatLng,
                    zoom: 15,
                    zoomControl: true,
                    attributionControl: false
                });

                // Add OpenStreetMap tile layer
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(this.map);

                // Create custom icon
                this.customIcon = L.icon({
                    iconUrl: aw_shipping_instant.marker_image_url,
                    iconSize: [37, 52],
                    iconAnchor: [18, 52],
                    popupAnchor: [0, -52]
                });

                // Add draggable marker
                this.marker = L.marker(myLatLng, {
                    draggable: true,
                    icon: this.customIcon
                }).addTo(this.map);

                // Add search container if not exists
                if ($('#aw-search-results').length === 0) {
                    $('#pac-input').after('<div id="aw-search-results" class="aw-search-results"></div>');
                }

                // Add device location button
                this.addLocationButton();

                // Add map drag event listener
                this.map.on('drag', () => {
                    const center = this.map.getCenter();
                    this.marker.setLatLng([center.lat, center.lng]);
                });

                // Add map dragend event listener
                this.map.on('dragend', () => {
                    this.searchActionPerformed = true;
                });

                this.isInitialized = true;

            } catch (error) {
                /* debug log removed */
                this.showError(this.t('map_error'));
            }
        },

        /**
         * Search location using API
         */
        searchLocation: function (keyword) {
            const self = this;

            // Show loading in search results
            $('#aw-search-results').html('<div class="aw-search-loading">' + self.escapeHtml(self.t('searching')) + '</div>').show();

            $.ajax({
                url: 'https://api-public.agenwebsite.com/v1/shipping/location',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ keyword: keyword }),
                success: function (response) {
                    if (response.data && response.data.length > 0) {
                        let resultsHtml = '';
                        response.data.forEach(function (location) {
                            resultsHtml += `
                                <div class="aw-search-result" 
                                     data-lat="${location.lat}" 
                                     data-lng="${location.lng}"
                                     data-description="${location.description}">
                                    <div class="aw-search-result-title">${location.description}</div>
                                    <div class="aw-search-result-address">${location.formatted_address}</div>
                                </div>
                            `;
                        });
                        $('#aw-search-results').html(resultsHtml);
                    } else {
                        $('#aw-search-results').html('<div class="aw-search-no-results">' + self.escapeHtml(self.t('no_results')) + '</div>');
                    }
                },
                error: function () {
                    $('#aw-search-results').html('<div class="aw-search-error">' + self.escapeHtml(self.t('search_error')) + '</div>');
                }
            });
        },

        /**
         * Hide search results
         */
        hideSearchResults: function () {
            $('#aw-search-results').hide().empty();
        },

        /**
         * Get address from API using coordinates
         */
        getAddressFromAPI: function (latLng) {
            const self = this;
            const $searchInput = $('#pac-input');
            const originalPlaceholder = this.t('search_placeholder') || $searchInput.attr('placeholder');
            
            // Determine if billing or shipping based on currentFieldId
            const fieldId = this.currentFieldId || 'agenwebsite_billing_pinpoint';
            const isBilling = fieldId.includes('billing');
            const fieldPrefix = isBilling ? 'billing' : 'shipping';
            const agenwebsiteFieldPrefix = isBilling ? 'agenwebsite_billing' : 'agenwebsite_shipping';

            // Show loading in search input
            $searchInput.attr('placeholder', this.t('finding_address')).addClass('aw-shimmer');

            $.ajax({
                url: 'https://api-public.agenwebsite.com/v1/shipping/data',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    latlng: latLng.lat + ',' + latLng.lng
                }),
                success: function (response) {
                    if (response.data && response.data.length > 0) {
                        // The address below comes from the pin itself: not a stale-pin change.
                        self.applyingPinAddress = true;
                        const addressData = response.data[0];
                        const address = addressData.formatted_address;
                        $searchInput.val(address).removeClass('aw-shimmer').addClass('aw-fade-in');

                        // Update address field (billing_address_1 or shipping_address_1)
                        $(`#${fieldPrefix}_address_1`).val(address);

                        // Prepare city value
                        const cityValue = `${addressData.city}, ${addressData.district}, ${addressData.subdistrict}`;

                        // Update state/province field FIRST — when province filter is enabled,
                        // a state change handler clears city/postcode, so state must be set before city.
                        const $stateField = $(`#${fieldPrefix}_state`);
                        if ($stateField.length) {
                            // Check if it's a select field
                            if ($stateField.is('select')) {
                                // Find and select the option that matches the province
                                $stateField.find('option').each(function() {
                                    if ($(this).text().toLowerCase() === addressData.province.toLowerCase()) {
                                        $stateField.val($(this).val()).trigger('change');
                                        return false;
                                    }
                                });
                            } else {
                                // If it's a text field, just set the value
                                $stateField.val(addressData.province).trigger('change');
                            }
                        }

                        // Update city field AFTER state (so it isn't wiped by the state change handler)
                        $(`#${fieldPrefix}_city`).val(cityValue).trigger('change');

                        // Update postcode/zipcode field
                        $(`#${fieldPrefix}_postcode`).val(addressData.zipcode).trigger('change');

                        // Update agenwebsite city field
                        const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
                        let agenwebsiteCityValue;
                        
                        if (enableProvinceFilter) {
                            // When province filter is enabled, format: city, district, subdistrict, zipcode
                            // The district in API response maps to subdistrict in the select2 format
                            agenwebsiteCityValue = `${addressData.city}, ${addressData.district}, ${addressData.subdistrict}, ${addressData.zipcode}`;
                        } else {
                            // When province filter is disabled, format: province, city, district, subdistrict, zipcode
                            // The district in API response maps to subdistrict in the select2 format
                            agenwebsiteCityValue = `${addressData.province}, ${addressData.city}, ${addressData.district}, ${addressData.subdistrict}, ${addressData.zipcode}`;
                        }
                        
                        // Set the value and trigger change for agenwebsite city field
                        const $agenwebsiteCity = $(`#${agenwebsiteFieldPrefix}_city`);
                        if ($agenwebsiteCity.length) {
                            if ($agenwebsiteCity.hasClass('select2-hidden-accessible')) {
                                // Create new option and set it as selected for Select2
                                const newOption = new Option(agenwebsiteCityValue, agenwebsiteCityValue, true, true);
                                $agenwebsiteCity.append(newOption).trigger('change');
                                
                                // Store the original data for the change handler in agenwebsite-shipping.js
                                const $data = $agenwebsiteCity.select2('data');
                                if ($data && $data.length > 0) {
                                    $data[0].data = {
                                        province: addressData.province,
                                        city: addressData.city,
                                        district: addressData.district,
                                        subdistrict: addressData.district,
                                        zipcode: addressData.zipcode
                                    };
                                }
                            } else {
                                // If not initialized as Select2 yet, just set the value
                                $agenwebsiteCity.val(agenwebsiteCityValue).trigger('change');
                            }
                        }

                        // The fill above fires change handlers that may update fields a
                        // little later: remember the address once they have settled.
                        setTimeout(() => {
                            self.applyingPinAddress = false;
                            self.rememberPinAddress(fieldPrefix);
                        }, 600);

                        // Remove animation class after animation completes
                        setTimeout(() => {
                            $searchInput.removeClass('aw-fade-in');
                        }, 300);
                    } else {
                        self.showError(self.t('address_not_found'));
                        $searchInput.removeClass('aw-shimmer');
                    }

                    $searchInput.attr('placeholder', originalPlaceholder);
                },
                error: function () {
                    /* debug log removed */
                    self.showError(self.t('address_not_found'));
                    $searchInput.removeClass('aw-shimmer').attr('placeholder', originalPlaceholder);
                }
            });
        },

        /**
         * Add user location button to map
         */
        addLocationButton: function () {
            // Show the in-map GPS control on all devices when the GPS popup feature
            // is enabled (previously this was gated to mobile-width viewports only).
            if (typeof aw_shipping_instant === 'undefined' || aw_shipping_instant.gps_popup_enable !== 'yes') return;

            const self = this;

            const LocationControl = L.Control.extend({
                options: {
                    position: 'bottomright'
                },

                onAdd: function (map) {
                    const container = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-custom');

                    container.style.backgroundColor = 'white';
                    container.style.width = '40px';
                    container.style.height = '40px';
                    container.style.cursor = 'pointer';
                    container.style.display = 'flex';
                    container.style.alignItems = 'center';
                    container.style.justifyContent = 'center';
                    container.style.borderRadius = '2px';
                    container.style.boxShadow = '0 1px 4px rgba(0,0,0,0.3)';

                    container.innerHTML = '<svg width="24" height="24" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M10 11.5C11.933 11.5 13.5 9.933 13.5 8C13.5 6.067 11.933 4.5 10 4.5C8.067 4.5 6.5 6.067 6.5 8C6.5 9.933 8.067 11.5 10 11.5ZM10 6.5C10.8284 6.5 11.5 7.17157 11.5 8C11.5 8.82843 10.8284 9.5 10 9.5C9.17157 9.5 8.5 8.82843 8.5 8C8.5 7.17157 9.17157 6.5 10 6.5Z" fill="#000000"/><path fill-rule="evenodd" clip-rule="evenodd" d="M2.5 8.12313C2.5 12.3656 6.88183 19.5 10 19.5C13.1182 19.5 17.5 12.3656 17.5 8.12313C17.5 3.91715 14.1464 0.5 10 0.5C5.85362 0.5 2.5 3.91715 2.5 8.12313ZM15.5 8.12313C15.5 11.4027 11.7551 17.5 10 17.5C8.24487 17.5 4.5 11.4027 4.5 8.12313C4.5 5.0134 6.96668 2.5 10 2.5C13.0333 2.5 15.5 5.0134 15.5 8.12313Z" fill="#000000"/></svg>';

                    container.onclick = function () {
                        self.getCurrentLocation();
                    };

                    return container;
                }
            });

            this.map.addControl(new LocationControl());
        },

        /**
         * Get current user location
         */
        getCurrentLocation: function (silent = false) {
            if (!navigator.geolocation) {
                if (!silent) this.showError(this.t('geo_unsupported'));
                return;
            }

            const self = this;

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const latLng = {
                        lat: position.coords.latitude,
                        lng: position.coords.longitude
                    };

                    // Map may not be ready yet on a fast silent auto-attempt.
                    if (!self.map || !self.marker) return;

                    self.map.setView([latLng.lat, latLng.lng], 17);
                    self.marker.setLatLng([latLng.lat, latLng.lng]);
                    self.getAddressFromAPI(latLng);
                    self.searchActionPerformed = true;
                },
                (error) => {
                    // On silent auto-attempts (popup open) stay quiet so a denied
                    // permission doesn't spam the user — the button remains as fallback.
                    if (silent) return;

                    let message = self.t('geo_failed');
                    if (error.code === error.PERMISSION_DENIED) {
                        message = self.t('geo_denied');
                    }
                    self.showError(message);
                }
            );
        },

        /**
         * "Both" GPS behavior: silently try device GPS the first time the popup
         * opens — but only when no location has been set yet. If a pinpoint is
         * already present, do NOT auto-call "Gunakan Lokasi Saya" (respect the
         * existing data); the visible button stays available as a manual fallback.
         */
        maybeAutoLocate: function () {
            if (typeof aw_shipping_instant === 'undefined' || aw_shipping_instant.gps_popup_enable !== 'yes') return;

            // Default lat/lng came from a saved pinpoint (user meta / session) —
            // respect it and don't auto-call GPS.
            if (aw_shipping_instant.has_saved_pinpoint === 'yes') return;

            const hasCoords = function (val) {
                return typeof val === 'string' && val.indexOf(',') !== -1;
            };

            // Skip if the field being edited already has coordinates...
            const activeField = (this.currentFieldId || 'agenwebsite_billing_pinpoint').replace('_display', '');
            if (hasCoords($('#' + activeField).val())) return;

            // ...or if a billing/shipping pinpoint has already been set anywhere,
            // or a location was already captured this session.
            if (hasCoords($('#agenwebsite_billing_pinpoint').val())) return;
            if (hasCoords($('#agenwebsite_shipping_pinpoint').val())) return;
            if (this.currentLatLng) return;

            this.getCurrentLocation(true);
        },

        /**
         * Set latitude/longitude value
         */
        setLatLng: function (latLng) {
            $('#agenwebsite_billing_pinpoint').val(`${latLng.lat},${latLng.lng}`);
        },

        /**
         * Open modal
         */
        openModal: function () {
            const self = this;

            // Apply configuration on modal open
            this.applyModalConfiguration();

            // Store current search value and reset action flag
            this.previousSearchValue = $('#pac-input').val();
            this.searchActionPerformed = false;

            // Show modal with fade-in animation (if enabled)
            const $modal = $('#modal_aw_instant_courier');
            if (this.settings?.enable_animations !== 'no') {
                $modal.show().addClass('aw-fade-in');
            } else {
                $modal.show();
            }
            $('body').addClass('modal-open');

            // Initialize map if not already initialized
            if (!this.isInitialized) {
                this.loadingStates.modal = true;
                this.showLoading('#instant_maps', 'spinner', this.t('map_loading'));

                // Small delay to show loading state
                setTimeout(() => {
                    self.initMap();
                    self.hideLoading('#instant_maps');
                    self.loadingStates.modal = false;

                    // Invalidate size to ensure proper rendering
                    setTimeout(() => {
                        self.map.invalidateSize();
                        self.maybeAutoLocate();
                    }, 100);
                }, 500);
            } else {
                // Refresh map size when reopening modal
                setTimeout(() => {
                    self.map.invalidateSize();
                }, 100);
            }
        },

        /**
         * Apply modal-specific configuration
         */
        applyModalConfiguration: function () {
            if (!this.settings) return;

            const $modal = $('#modal_aw_instant_courier');
            const $content = $('.modal-instant-courier-content', $modal);
            const $button = $('#button_pinpoint_instant_courier');

            // Apply modal size
            $content.removeClass('modal-size-small modal-size-medium modal-size-large modal-size-fullscreen')
                .addClass('modal-size-' + this.settings.modal_size);

            // Apply button style
            $button.removeClass('button-style-rounded button-style-square button-style-pill button-style-modern button-style-minimal')
                .addClass('button-style-' + this.settings.button_style);

            // Apply primary color to elements
            const primaryColor = this.settings.primary_color;
            const hoverColor = this.darkenColor(primaryColor, 10);

            // Update button colors
            $button.css({
                'background-color': primaryColor,
                'border-color': primaryColor
            });

            // Apply hover effects if animations are enabled
            if (this.settings.enable_animations !== 'no') {
                $button.off('mouseenter.aw mouseleave.aw')
                    .on('mouseenter.aw', function () {
                        $(this).css('background-color', hoverColor);
                    })
                    .on('mouseleave.aw', function () {
                        $(this).css('background-color', primaryColor);
                    });
            }

            // Apply animation class to modal
            if (this.settings.enable_animations === 'no') {
                $modal.addClass('aw-no-animations');
            } else {
                $modal.removeClass('aw-no-animations');
            }
        },

        /**
         * Close modal
         */
        closeModal: function () {
            const $modal = $('#modal_aw_instant_courier');

            // Fade out with smooth animation (if enabled)
            if (this.settings?.enable_animations !== 'no') {
                $modal.fadeOut(300, function () {
                    $(this).removeClass('aw-fade-in');
                });
            } else {
                $modal.hide().removeClass('aw-fade-in');
            }

            $('body').removeClass('modal-open');

            // Clear any loading states
            this.hideLoading('#instant_maps');
            Object.keys(this.loadingStates).forEach(key => {
                this.loadingStates[key] = false;
            });

            // Hide search results
            this.hideSearchResults();
        },

        /**
         * Select pinpoint and update checkout
         */
        selectPinpoint: function () {
            if (!this.marker) return;

            const self = this;
            const $button = $('#button_pinpoint_instant_courier');
            let fieldId = this.currentFieldId || 'agenwebsite_billing_pinpoint';
            fieldId = fieldId.replace('_display', '');

            // Mark action as performed when selecting pinpoint
            this.searchActionPerformed = true;

            // Show button loading state
            this.showButtonLoading($button, this.t('confirm_button'));

            // Show loading overlay on field
            this.showLoading('#' + fieldId + '_field', 'dots', this.t('updating'));

            const position = this.marker.getLatLng();
            const latLng = {
                lat: position.lat,
                lng: position.lng
            };

            // Simulate processing time for better UX
            // Update the field value
            $('input#' + fieldId).val(latLng.lat + ',' + latLng.lng);
            this.rememberPinAddress(fieldId.indexOf('shipping') !== -1 ? 'shipping' : 'billing');
            $('#' + fieldId + '_field').find('.aw-pin-stale-notice').remove();

            // Update the display
            self.updateMapDisplay(fieldId, latLng);

            // Update city data
            self.getAddressFromAPI(latLng);

            // Close modal with success animation
            setTimeout(() => {
                self.closeModal();
                self.hideButtonLoading($button);
                self.hideLoading('#' + fieldId + '_field');

                // Show success message
                self.showSuccess(self.t('updated'));

                // Show the address field
                $('#woocommerce_instant_courier_from_address_field').removeClass('display-none').addClass('aw-slide-up');

                // Trigger WooCommerce checkout update (skip on My Account)
                if (typeof aw_shipping !== 'undefined' && aw_shipping.page_context !== 'my_account') {
                    $('body').trigger('update_checkout');
                }
            }, 800);
        },

        /**
         * Update map display after selection
         */
        updateMapDisplay: function (fieldId, latLng) {
            const self = this;
            const $display = $('#' + fieldId + '_display');
            const $field = $('#' + fieldId + '_field');

            // Remove empty state class and add coordinates class
            $display.removeClass('empty-state').addClass('has-coordinates');

            // Create mini map HTML (must mirror render_map_pinpoint_field() in PHP)
            const miniMapHtml = `
                <div class="aw-mini-map" data-lat="${latLng.lat}" data-lng="${latLng.lng}">
                    <div class="aw-map-canvas" id="${fieldId}_map"></div>
                    <div class="aw-map-overlay">
                        <button type="button" class="aw-map-button"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg> ${self.escapeHtml(self.t('change_button'))}</button>
                    </div>
                </div>
            `;

            // Replace content
            $display.html(miniMapHtml);

            // Ensure display is at bottom of field
            if ($field.length && !$field.find($display).length) {
                $field.append($display);
            }

            // Initialize the new mini map
            setTimeout(() => {
                self.initializeMiniMaps();
                // Fix position again after mini map initialization
                if ($field.length && !$field.find($display).length) {
                    $field.append($display);
                }
            }, 100);

            // Update address display
            self.updateFieldAddress(fieldId, latLng);
        },
    };

    /**
     * Initialize admin map for order details
     */
    const AWInstantCourierAdmin = {
        map: null,
        routingControl: null,

        /**
         * Initialize admin map
         */
        initMap: function () {
            if (typeof aw_shipping_admin === 'undefined') {
                /* debug log removed */
                return;
            }

            try {
                const customerLatLng = [
                    parseFloat(aw_shipping_admin.customer_lat),
                    parseFloat(aw_shipping_admin.customer_lng)
                ];
                const storeLatLng = [
                    parseFloat(aw_shipping_admin.store_lat),
                    parseFloat(aw_shipping_admin.store_lng)
                ];

                // Create map
                this.map = L.map('maps', {
                    center: customerLatLng,
                    zoom: 15,
                    zoomControl: true,
                    attributionControl: false
                });

                // Add OpenStreetMap tile layer
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(this.map);

                // Add markers
                L.marker(storeLatLng).addTo(this.map).bindPopup('Store Location');
                L.marker(customerLatLng).addTo(this.map).bindPopup('Customer Location');

                // Calculate route using straight line for now
                // In production, you might want to use a routing service
                const polyline = L.polyline([storeLatLng, customerLatLng], { color: 'blue' }).addTo(this.map);

                // Fit map to show both points
                this.map.fitBounds(polyline.getBounds());

                // Calculate distance
                const distance = this.calculateDistance(storeLatLng, customerLatLng);
                $('#agenwebsite-distance-value').text(distance.toFixed(1) + ' km');

                // Get customer address
                this.getCustomerAddress(customerLatLng);

            } catch (error) {
                /* debug log removed */
            }
        },

        /**
         * Calculate distance between two points (Haversine formula)
         */
        calculateDistance: function (latlng1, latlng2) {
            const R = 6371; // Radius of the Earth in km
            const dLat = this.deg2rad(latlng2[0] - latlng1[0]);
            const dLon = this.deg2rad(latlng2[1] - latlng1[1]);
            const a =
                Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(this.deg2rad(latlng1[0])) * Math.cos(this.deg2rad(latlng2[0])) *
                Math.sin(dLon / 2) * Math.sin(dLon / 2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            const distance = R * c; // Distance in km
            return distance;
        },

        deg2rad: function (deg) {
            return deg * (Math.PI / 180);
        },

        /**
         * Get customer address from coordinates
         */
        getCustomerAddress: function (latLng) {
            $.ajax({
                url: 'https://api-public.agenwebsite.com/v1/shipping/data',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({
                    latlng: latLng[0] + ',' + latLng[1]
                }),
                success: function (response) {
                    if (response.data && response.data.length > 0) {
                        $('#agenwebsite-address').text(response.data[0].formatted_address);
                    } else {
                        $('#agenwebsite-address').text('Address not found');
                    }
                },
                error: function () {
                    $('#agenwebsite-address').text('Address not found');
                }
            });
        }
    };

    /**
     * Global map initialization callback
     */
    window.initMap = function () {
        // Check if we're in admin area
        if ($('#maps').length > 0 && typeof aw_shipping_admin !== 'undefined') {
            AWInstantCourierAdmin.initMap();
        }
    };

    /**
     * Document ready
     */
    $(document).ready(function () {
        // Initialize instant courier on checkout
        if ($('#agenwebsite_billing_pinpoint').length > 0 || $('.aw-map-field').length > 0) {
            AWInstantCourier.init();

            // Additional fix for WooCommerce form reordering on page load
            setTimeout(function () {
                AWInstantCourier.fixMapDisplayPosition();
            }, 500);

            // Also fix after window load to catch late reordering
            $(window).on('load', function () {
                setTimeout(function () {
                    AWInstantCourier.fixMapDisplayPosition();
                }, 1000);
            });
        }

        // Initialize admin map if needed
        if ($('#maps').length > 0 && typeof aw_shipping_admin !== 'undefined') {
            // Wait for Leaflet to load
            if (typeof L !== 'undefined') {
                AWInstantCourierAdmin.initMap();
            }
        }
    });

})(jQuery);