/**
 * AgenWebsite Shipping Instant Courier JavaScript
 *
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * AgenWebsite Instant Courier Module
     */
    const AWInstantCourier = {
        // Module properties
        map: null,
        marker: null,
        geocoder: null,
        defaultLat: -6.1753917,
        defaultLng: 106.8271533,
        currentLatLng: null,
        autocomplete: null,
        isInitialized: false,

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
         * Initialize the module
         */
        init: function() {
            if (typeof aw_shipping === 'undefined' || typeof aw_shipping_instant === 'undefined') {
                console.error('AgenWebsite Shipping: Required localized data not found');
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
        },

        /**
         * Apply configuration settings from PHP
         */
        applyConfiguration: function() {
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
        darkenColor: function(hex, percent) {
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
        showLoading: function(container, type = 'spinner', text = '') {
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
                                ${text ? `<div class="aw-spinner-text">${text}</div>` : ''}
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
                                ${text ? `<div class="aw-spinner-text">${text}</div>` : ''}
                            </div>
                        </div>
                    `;
            }

            $container.css('position', 'relative').append(loadingHtml);
        },

        hideLoading: function(container) {
            const $container = $(container);
            const $overlay = $container.find('.aw-loading-overlay');

            if ($overlay.length > 0) {
                $overlay.removeClass('active');
                setTimeout(() => {
                    $overlay.remove();
                }, 300); // Match CSS transition duration
            }
        },

        showButtonLoading: function(button, originalText) {
            const $button = $(button);
            $button.addClass('aw-btn-loading')
                .attr('disabled', true)
                .data('original-text', originalText || $button.text());
        },

        hideButtonLoading: function(button) {
            const $button = $(button);
            const originalText = $button.data('original-text');

            $button.removeClass('aw-btn-loading')
                .removeAttr('disabled');

            if (originalText) {
                $button.text(originalText);
            }
        },

        showError: function(message, container = null, autoHide = true) {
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
                    <strong>Error:</strong> ${message}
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
                    $('.aw-error-message').fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 5000);
            }
        },

        showSuccess: function(message, container = null) {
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
                    <strong>Success:</strong> ${message}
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
                $('.aw-success-message').fadeOut(300, function() {
                    $(this).remove();
                });
            }, 3000);
        },

        /**
         * Setup billing pinpoint field
         */
        setupBillingField: function() {
            $('#agenwebsite_billing_pinpoint').attr('readonly', 'readonly');

            // Add label address span if not exists
            if ($('#label_address').length === 0) {
                $('#agenwebsite_billing_pinpoint_field').append('<span id="label_address"></span>');
            }

            // Set initial address if coordinates exist
            const fieldValue = $('#agenwebsite_billing_pinpoint').val();
            if (fieldValue && fieldValue.includes(',')) {
                const [lat, lng] = fieldValue.split(',');
                this.currentLatLng = {
                    lat: parseFloat(lat),
                    lng: parseFloat(lng)
                };
                $('#label_address').text('Loading address...');
                this.setAddressFromCoordinates(this.currentLatLng);
            }
        },

        /**
         * Bind all event handlers
         */
        bindEvents: function() {
            const self = this;

            // Pinpoint field click - open modal
            $('#agenwebsite_billing_pinpoint').click(function() {
                self.openModal();
                return false;
            });

            // Modal close button
            $(document).on('click', '.modal-instant-courier-close', function(e) {
                e.preventDefault();
                self.closeModal();
                return false;
            });

            // Click outside modal to close
            $(document).on('click', '#modal_aw_instant_courier_close', function(e) {
                if (e.target.id === 'modal_aw_instant_courier_close') {
                    self.closeModal();
                    return false;
                }
            });

            // Pinpoint selection button
            $(document).on('click', '#button_pinpoint_instant_courier', function(e) {
                e.preventDefault();
                self.selectPinpoint();
                return false;
            });

            // Search box events
            $(document).on('focus', '#pac-input', function() {
                const $this = $(this);
                $this.data('defaultText', $this.val());
                $this.val('');
            });

            $(document).on('blur', '#pac-input', function() {
                const $this = $(this);
                const defaultText = $this.data('defaultText');
                if (!$this.val() && defaultText) {
                    $this.val(defaultText);
                }
            });

            // Handle enter key in search box
            $(document).on('keydown', '#pac-input', function(e) {
                if (e.keyCode === 13) {
                    e.preventDefault();
                    self.selectFirstSearchResult();
                    return false;
                }
            });
        },

        /**
         * Initialize Google Maps
         */
        initMap: function() {
            try {
                const myLatLng = {
                    lat: this.currentLatLng ? this.currentLatLng.lat : this.defaultLat,
                    lng: this.currentLatLng ? this.currentLatLng.lng : this.defaultLng
                };

                // Create map instance
                this.map = new google.maps.Map(document.getElementById('instant_maps'), {
                    center: myLatLng,
                    zoom: 15,
                    mapTypeControl: false,
                    fullscreenControl: false,
                    streetViewControl: false,
                    gestureHandling: 'greedy'
                });

                // Initialize geocoder
                this.geocoder = new google.maps.Geocoder();

                // Add marker
                this.addMarker(myLatLng);

                // Get initial address
                this.geocodeLatLng(myLatLng);

                // Setup search box with autocomplete
                this.setupSearchBox();

                // Add device location button
                this.addLocationButton();

                // Check for user's current location
                this.checkUserLocation(myLatLng);

                // Add map drag event listener
                this.map.addListener('drag', () => {
                    this.marker.setPosition(this.map.getCenter());
                    const position = this.marker.getPosition();
                    const latLng = {
                        lat: position.lat(),
                        lng: position.lng()
                    };
                    this.geocodeLatLng(latLng);
                });

                this.isInitialized = true;

            } catch (error) {
                console.error('AgenWebsite Shipping: Error initializing map', error);
                this.showError('Failed to initialize map. Please check your internet connection.');
            }
        },

        /**
         * Setup search box with autocomplete
         */
        setupSearchBox: function() {
            const input = document.getElementById('pac-input');

            this.autocomplete = new google.maps.places.Autocomplete(input);
            this.autocomplete.setComponentRestrictions({ country: ['id'] });

            // Place changed event
            this.autocomplete.addListener('place_changed', () => {
                const place = this.autocomplete.getPlace();

                if (!place.geometry) {
                    console.warn('No geometry found for selected place');
                    return;
                }

                const latLng = {
                    lat: place.geometry.location.lat(),
                    lng: place.geometry.location.lng()
                };

                this.map.setCenter(place.geometry.location);
                this.marker.setPosition(place.geometry.location);
                this.geocodeLatLng(latLng);
            });
        },

        /**
         * Add marker to map
         */
        addMarker: function(latLng) {
            this.marker = new google.maps.Marker({
                position: latLng,
                map: this.map,
                title: 'Your Location',
                visible: false
            });
        },

        /**
         * Add user location button to map
         */
        addLocationButton: function() {
            const controlDiv = document.createElement('div');
            const button = this.createLocationButton();

            controlDiv.appendChild(button);
            controlDiv.index = 1;
            this.map.controls[google.maps.ControlPosition.RIGHT_BOTTOM].push(controlDiv);

            // Add click handler
            button.addEventListener('click', () => {
                this.getCurrentLocation();
            });

            // Reset icon on map drag
            this.map.addListener('dragend', () => {
                $('#you_location_img').css('background-position', '0px 0px');
            });
        },

        /**
         * Create location button element
         */
        createLocationButton: function() {
            const button = document.createElement('button');
            const primaryColor = this.settings?.primary_color || '#ff7f00';

            button.style.backgroundColor = '#fff';
            button.style.border = 'none';
            button.style.outline = 'none';
            button.style.width = '28px';
            button.style.height = '28px';
            button.style.borderRadius = '2px';
            button.style.boxShadow = '0 1px 4px rgba(0,0,0,0.3)';
            button.style.cursor = 'pointer';
            button.style.marginRight = '10px';
            button.style.padding = '0px';
            button.style.transition = this.settings?.enable_animations !== 'no' ? 'all 0.3s ease' : 'none';
            button.type = 'button';
            button.title = 'Your Location';

            // Add hover effect using primary color
            button.addEventListener('mouseenter', () => {
                if (this.settings?.enable_animations !== 'no') {
                    button.style.backgroundColor = primaryColor;
                    button.style.color = '#fff';
                }
            });

            button.addEventListener('mouseleave', () => {
                if (this.settings?.enable_animations !== 'no') {
                    button.style.backgroundColor = '#fff';
                    button.style.color = 'initial';
                }
            });

            const icon = document.createElement('div');
            icon.style.margin = '5px';
            icon.style.width = '18px';
            icon.style.height = '18px';
            icon.style.backgroundImage = 'url(https://maps.gstatic.com/tactile/mylocation/mylocation-sprite-1x.png)';
            icon.style.backgroundSize = '180px 18px';
            icon.style.backgroundPosition = '0px 0px';
            icon.style.backgroundRepeat = 'no-repeat';
            icon.id = 'you_location_img';

            button.appendChild(icon);
            return button;
        },

        /**
         * Get current user location
         */
        getCurrentLocation: function() {
            if (!navigator.geolocation) {
                this.showError('Geolocation is not supported by your browser');
                return;
            }

            // Animate location icon
            let imgX = '0';
            const animationInterval = setInterval(() => {
                imgX = imgX === '-18' ? '0' : '-18';
                $('#you_location_img').css('background-position', imgX + 'px 0px');
            }, 500);

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const latLng = {
                        lat: position.coords.latitude,
                        lng: position.coords.longitude
                    };

                    this.map.setCenter(latLng);
                    this.marker.setPosition(latLng);
                    this.geocodeLatLng(latLng);

                    clearInterval(animationInterval);
                    $('#you_location_img').css('background-position', '-144px 0px');
                },
                (error) => {
                    clearInterval(animationInterval);
                    $('#you_location_img').css('background-position', '0px 0px');

                    let message = 'Unable to get your location';
                    if (error.code === error.PERMISSION_DENIED) {
                        message = 'Location access denied. Please enable location services.';
                    }
                    this.showError(message);
                }
            );
        },

        /**
         * Check user location on initialization
         */
        checkUserLocation: function(defaultLatLng) {
            if (!navigator.geolocation) return;

            const self = this;

            // Only get location if using default coordinates
            if (defaultLatLng.lat === this.defaultLat && defaultLatLng.lng === this.defaultLng) {
                // Set location loading state
                this.loadingStates.location = true;
                this.showLoading('#instant_maps', 'dots', 'Getting your location...');

                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        const latLng = {
                            lat: position.coords.latitude,
                            lng: position.coords.longitude
                        };

                        // Animate the map center change
                        setTimeout(() => {
                            self.map.setCenter(latLng);
                            self.marker.setPosition(latLng);
                            self.geocodeLatLng(latLng);

                            // Hide loading and show success
                            self.hideLoading('#instant_maps');
                            self.loadingStates.location = false;

                            // Show a subtle success indicator
                            const $mapContainer = $('#instant_maps');
                            $mapContainer.addClass('aw-bounce-in');
                            setTimeout(() => {
                                $mapContainer.removeClass('aw-bounce-in');
                            }, 600);
                        }, 500);
                    },
                    (error) => {
                        // User denied or error - use default location
                        self.hideLoading('#instant_maps');
                        self.loadingStates.location = false;

                        let errorMessage = 'Unable to get your location';
                        switch(error.code) {
                            case error.PERMISSION_DENIED:
                                errorMessage = 'Location access denied by user';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                errorMessage = 'Location information is unavailable';
                                break;
                            case error.TIMEOUT:
                                errorMessage = 'Location request timed out';
                                break;
                        }

                        console.warn('Geolocation error:', errorMessage);
                        self.marker.setPosition(defaultLatLng);
                        self.geocodeLatLng(defaultLatLng);
                    },
                    {
                        timeout: 10000,
                        enableHighAccuracy: true,
                        maximumAge: 60000
                    }
                );
            } else {
                // Use provided coordinates
                this.marker.setPosition(defaultLatLng);
                this.geocodeLatLng(defaultLatLng);

                // If we have saved coordinates, update the address field
                if (this.currentLatLng) {
                    this.setLatLng(this.currentLatLng);
                    this.setAddressFromCoordinates(this.currentLatLng);
                }
            }
        },

        /**
         * Geocode latitude/longitude to address
         */
        geocodeLatLng: function(latLng) {
            if (!this.geocoder) return;

            const self = this;
            this.loadingStates.geocoding = true;

            // Show loading in search input
            const $searchInput = $('#pac-input');
            const originalPlaceholder = $searchInput.attr('placeholder') || 'Search location...';
            $searchInput.attr('placeholder', 'Finding address...').addClass('aw-shimmer');

            this.geocoder.geocode({ location: latLng }, (results, status) => {
                setTimeout(() => { // Small delay for better UX
                    if (status === 'OK' && results[0]) {
                        const address = results[0].formatted_address;
                        $searchInput.val(address).removeClass('aw-shimmer').addClass('aw-fade-in');

                        // Remove animation class after animation completes
                        setTimeout(() => {
                            $searchInput.removeClass('aw-fade-in');
                        }, 300);
                    } else {
                        console.warn('Geocoding failed:', status);
                        self.showError('Unable to find address for this location');
                        $searchInput.removeClass('aw-shimmer');
                    }

                    $searchInput.attr('placeholder', originalPlaceholder);
                    self.loadingStates.geocoding = false;
                }, 200);
            });
        },

        /**
         * Set address from coordinates (for billing field)
         */
        setAddressFromCoordinates: function(latLng) {
            if (!this.geocoder) {
                this.geocoder = new google.maps.Geocoder();
            }

            const self = this;

            // Show loading state
            const $labelAddress = $('#label_address');
            const $billingAddress = $('#billing_address_1');

            $labelAddress.text('Loading address...').addClass('aw-pulse');
            $billingAddress.addClass('aw-shimmer');

            this.geocoder.geocode({ location: latLng }, (results, status) => {
                setTimeout(() => { // Small delay for better UX
                    if (status === 'OK' && results[0]) {
                        const address = results[0].formatted_address;
                        $billingAddress.val(address).removeClass('aw-shimmer').addClass('aw-bounce-in');
                        $labelAddress.text('').removeClass('aw-pulse');

                        // Remove animation class after animation completes
                        setTimeout(() => {
                            $billingAddress.removeClass('aw-bounce-in');
                        }, 600);
                    } else {
                        $labelAddress.text('Unable to load address').removeClass('aw-pulse').addClass('aw-error-shake');
                        $billingAddress.removeClass('aw-shimmer');
                        self.showError('Failed to load address for selected location');

                        // Remove error animation
                        setTimeout(() => {
                            $labelAddress.removeClass('aw-error-shake');
                        }, 600);
                    }
                }, 300);
            });
        },

        /**
         * Set latitude/longitude value
         */
        setLatLng: function(latLng) {
            $('#agenwebsite_billing_pinpoint').val(`${latLng.lat},${latLng.lng}`);
        },

        /**
         * Select first search result
         */
        selectFirstSearchResult: function() {
            const firstResult = $('.pac-container .pac-item:first').text();
            if (!firstResult) return;

            const geocoder = new google.maps.Geocoder();
            geocoder.geocode({ address: firstResult }, (results, status) => {
                if (status === google.maps.GeocoderStatus.OK && results[0]) {
                    const latLng = {
                        lat: results[0].geometry.location.lat(),
                        lng: results[0].geometry.location.lng()
                    };

                    this.map.setCenter(latLng);
                    this.marker.setPosition(latLng);
                    this.geocodeLatLng(latLng);
                }
            });
        },

        /**
         * Open modal
         */
        openModal: function() {
            const self = this;

            // Apply configuration on modal open
            this.applyModalConfiguration();

            // Show modal with fade-in animation (if enabled)
            const $modal = $('#modal_aw_instant_courier');
            if (this.settings?.enable_animations !== 'no') {
                $modal.show().addClass('aw-fade-in');
            } else {
                $modal.show();
            }
            $('body').addClass('modal-open');

            // Show loading state for map initialization
            if (!this.isInitialized && typeof google !== 'undefined' && google.maps) {
                this.loadingStates.modal = true;
                this.showLoading('#instant_maps', 'spinner', 'Initializing map...');

                // Small delay to show loading state
                setTimeout(() => {
                    self.initMap();
                    self.hideLoading('#instant_maps');
                    self.loadingStates.modal = false;
                }, 500);
            }
        },

        /**
         * Apply modal-specific configuration
         */
        applyModalConfiguration: function() {
            if (!this.settings) return;

            const $modal = $('#modal_aw_instant_courier');
            const $content = $('.modal-instant-courier-content', $modal);
            const $button = $('#button_pinpoint_instant_courier');
            const $mapContainer = $('#instant_maps');

            // Apply modal size
            $content.removeClass('modal-size-small modal-size-medium modal-size-large modal-size-fullscreen')
                .addClass('modal-size-' + this.settings.modal_size);

            // Apply button style
            $button.removeClass('button-style-rounded button-style-square button-style-pill button-style-modern button-style-minimal')
                .addClass('button-style-' + this.settings.button_style);

            // Apply map height
            // $mapContainer.css('height', this.settings.map_height + 'px');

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
                    .on('mouseenter.aw', function() {
                        $(this).css('background-color', hoverColor);
                    })
                    .on('mouseleave.aw', function() {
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
        closeModal: function() {
            const $modal = $('#modal_aw_instant_courier');

            // Fade out with smooth animation (if enabled)
            if (this.settings?.enable_animations !== 'no') {
                $modal.fadeOut(300, function() {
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
        },

        /**
         * Select pinpoint and update checkout
         */
        selectPinpoint: function() {
            if (!this.marker) return;

            const self = this;
            const $button = $('#button_pinpoint_instant_courier');

            // Show button loading state
            this.showButtonLoading($button, 'Pilih Titik');

            // Show loading overlay on checkout area
            this.showLoading('#agenwebsite_billing_pinpoint_field', 'dots', 'Updating location...');

            const position = this.marker.getPosition();
            const latLng = {
                lat: position.lat(),
                lng: position.lng()
            };

            // Simulate processing time for better UX
            setTimeout(() => {
                self.setLatLng(latLng);
                self.setAddressFromCoordinates(latLng);
                self.updateCityData(latLng);

                // Close modal with success animation
                setTimeout(() => {
                    self.closeModal();
                    self.hideButtonLoading($button);
                    self.hideLoading('#agenwebsite_billing_pinpoint_field');

                    // Show success message
                    self.showSuccess('Location updated successfully!');

                    // Show the address field
                    $('#woocommerce_instant_courier_from_address_field').removeClass('display-none').addClass('aw-slide-up');

                    // Trigger WooCommerce checkout update
                    $('body').trigger('update_checkout');
                }, 800);
            }, 300);
        },

        /**
         * Update city data via AJAX
         */
        updateCityData: function(latLng) {
            const self = this;
            const latLngString = `${latLng.lat},${latLng.lng}`;

            // Set AJAX loading state
            this.loadingStates.ajax = true;

            $.ajax({
                url: aw_shipping.ajax_url,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_search_data',
                    nonce: aw_shipping._wpnonce,
                    latlng: latLngString
                },
                beforeSend: function() {
                    // Show shimmer loading on city field
                    self.showLoading('#agenwebsite_billing_city', 'shimmer');
                },
                success: function(response) {
                    if (response.data && response.data[0]) {
                        const data = response.data[0];
                        const value = `${data.province}, ${data.city}, ${data.district}`;

                        // Animate the update
                        $('#billing_postcode').val(data.zipcode).addClass('aw-pulse');

                        // Update city select with new option
                        const option = `<option selected value="${value}">${value}</option>`;
                        $('#agenwebsite_billing_city').append(option).trigger('change').addClass('aw-bounce-in');

                        // Remove animation classes after animation completes
                        setTimeout(() => {
                            $('#billing_postcode, #agenwebsite_billing_city').removeClass('aw-pulse aw-bounce-in');
                        }, 1000);
                    }
                },
                error: function(_xhr, _status, error) {
                    console.error('Failed to update city data:', error);
                    self.showError('Failed to update location data. Please try again.');
                },
                complete: function() {
                    // Hide loading states
                    self.hideLoading('#agenwebsite_billing_city');
                    self.loadingStates.ajax = false;
                }
            });
        }
    };

    /**
     * Initialize admin map for order details
     */
    const AWInstantCourierAdmin = {
        map: null,
        directionsService: null,
        directionsDisplay: null,

        /**
         * Initialize admin map
         */
        initMap: function() {
            if (typeof aw_shipping_admin === 'undefined') {
                console.error('AgenWebsite Shipping: Admin data not found');
                return;
            }

            try {
                const customerLatLng = {
                    lat: parseFloat(aw_shipping_admin.customer_lat),
                    lng: parseFloat(aw_shipping_admin.customer_lng)
                };
                const storeLatLng = {
                    lat: parseFloat(aw_shipping_admin.store_lat),
                    lng: parseFloat(aw_shipping_admin.store_lng)
                };

                // Initialize services
                this.directionsService = new google.maps.DirectionsService();
                this.directionsDisplay = new google.maps.DirectionsRenderer();

                // Create map
                this.map = new google.maps.Map(document.getElementById('maps'), {
                    center: customerLatLng,
                    zoom: 15,
                    mapTypeControl: false,
                    fullscreenControl: false,
                    streetViewControl: false
                });

                this.directionsDisplay.setMap(this.map);

                // Calculate route
                this.calculateRoute(storeLatLng, customerLatLng);

                // Get customer address
                this.getCustomerAddress(customerLatLng);

            } catch (error) {
                console.error('AgenWebsite Shipping: Error initializing admin map', error);
            }
        },

        /**
         * Calculate route between store and customer
         */
        calculateRoute: function(origin, destination) {
            const request = {
                origin: origin,
                destination: destination,
                travelMode: 'DRIVING',
                avoidTolls: true
            };

            this.directionsService.route(request, (result, status) => {
                if (status === 'OK') {
                    this.directionsDisplay.setDirections(result);

                    // Calculate total distance
                    let totalDistance = 0;
                    const legs = result.routes[0].legs;

                    for (let i = 0; i < legs.length; i++) {
                        totalDistance += legs[i].distance.value;
                    }

                    // Convert to kilometers
                    totalDistance = (totalDistance / 1000).toFixed(1);
                    $('#agenwebsite-distance-value').text(totalDistance + ' km');
                } else {
                    $('#agenwebsite-distance-value').text('Unable to calculate');
                    console.error('Directions request failed:', status);
                }
            });
        },

        /**
         * Get customer address from coordinates
         */
        getCustomerAddress: function(latLng) {
            const geocoder = new google.maps.Geocoder();

            geocoder.geocode({ location: latLng }, (results, status) => {
                if (status === 'OK' && results[0]) {
                    $('#agenwebsite-address').text(results[0].formatted_address);
                } else {
                    $('#agenwebsite-address').text('Address not found');
                }
            });
        }
    };

    /**
     * Google Maps API error handler
     */
    window.gm_authFailure = function() {
        console.error('Google Maps API authentication failed');

        const apiKeyField = document.getElementById('woocommerce_instant_courier_google_maps_api_key');
        if (apiKeyField) {
            apiKeyField.classList.add('alert');
        }

        const errorElement = document.querySelector('.error-maps');
        if (errorElement) {
            errorElement.innerHTML = 'API Key Anda salah. <a href="#" target="_blank">Baca Cara Mendapatkan dan Mengaktifkan Google Maps API Key</a>';
        }
    };

    /**
     * Global map initialization callback
     */
    window.initMap = function() {

    };

    /**
     * Document ready
     */
    $(document).ready(function() {
        // Initialize instant courier on checkout
        if ($('#agenwebsite_billing_pinpoint').length > 0) {
            AWInstantCourier.init();
        }
    });

})(jQuery);