jQuery(function ($) {
    if (typeof aw_shipping === 'undefined') {
        return false;
    }

    const aw_country_select_params = {
        "countries": "{\"ID\":{\"AC\":\"Nanggroe Aceh Darussalam\",\"SU\":\"Sumatera Utara\",\"SB\":\"Sumatera Barat\",\"RI\":\"Riau\",\"KR\":\"Kepulauan Riau\",\"JA\":\"Jambi\",\"SS\":\"Sumatera Selatan\",\"BB\":\"Bangka Belitung\",\"BE\":\"Bengkulu\",\"LA\":\"Lampung\",\"JK\":\"DKI Jakarta\",\"JB\":\"Jawa Barat\",\"BT\":\"Banten\",\"JT\":\"Jawa Tengah\",\"JI\":\"Jawa Timur\",\"YO\":\"Daerah Istimewa Yogyakarta\",\"BA\":\"Bali\",\"NB\":\"Nusa Tenggara Barat\",\"NT\":\"Nusa Tenggara Timur\",\"KB\":\"Kalimantan Barat\",\"KT\":\"Kalimantan Tengah\",\"KI\":\"Kalimantan Timur\",\"KS\":\"Kalimantan Selatan\",\"KU\":\"Kalimantan Utara\",\"SA\":\"Sulawesi Utara\",\"ST\":\"Sulawesi Tengah\",\"SG\":\"Sulawesi Tenggara\",\"SR\":\"Sulawesi Barat\",\"SN\":\"Sulawesi Selatan\",\"GO\":\"Gorontalo\",\"MA\":\"Maluku\",\"MU\":\"Maluku Utara\",\"PA\":\"Papua\",\"PB\":\"Papua Barat\"}}"
    };

    // City Popup Search functionality
    let awCityPopup = {
        currentField: null,
        searchTimeout: null,
        isLoading: false,

        // Create popup HTML structure
        createPopup: function () {
            if ($('#aw-city-popup-overlay').length) return;

            const searchPosition = aw_shipping.city_popup_search_position || 'top';

            let headerHtml = '';
            let bodyEndHtml = '';

            const i18n = aw_shipping.i18n || {};
            const popupTitle = i18n.popup_title || 'Pilih Lokasi';
            const popupSearch = i18n.popup_search || 'Ketik nama kota atau kecamatan...';

            if (searchPosition === 'bottom') {
                // Search input at bottom of body (after results)
                headerHtml = `
                    <div class="aw-city-popup-header aw-search-bottom">
                        <h3 class="aw-city-popup-title">${popupTitle}</h3>
                        <button type="button" class="aw-city-popup-close">&times;</button>
                    </div>
                `;
                bodyEndHtml = `<input type="text" class="aw-city-search-input aw-search-in-body" placeholder="${popupSearch}" autocomplete="off">`;
            } else {
                // Search input in header (default/top)
                headerHtml = `
                    <div class="aw-city-popup-header">
                        <h3 class="aw-city-popup-title">${popupTitle}</h3>
                        <button type="button" class="aw-city-popup-close">&times;</button>
                        <input type="text" class="aw-city-search-input" placeholder="${popupSearch}" autocomplete="off">
                    </div>
                `;
                bodyEndHtml = '';
            }

            const popupHtml = `
                <div id="aw-city-popup-overlay" class="aw-city-popup-overlay">
                    <div class="aw-city-popup">
                        ${headerHtml}
                        <div class="aw-city-popup-body">
                            <ul class="aw-city-results"></ul>
                            ${bodyEndHtml}
                        </div>
                    </div>
                </div>
            `;

            $('body').append(popupHtml);
            this.bindEvents();
        },

        // Bind popup events
        bindEvents: function () {
            const self = this;

            // Close popup on overlay click
            $(document).on('click', '#aw-city-popup-overlay', function (e) {
                if (e.target === this) {
                    self.closePopup();
                }
            });

            // Close popup on close button click
            $(document).on('click', '.aw-city-popup-close', function () {
                self.closePopup();
            });

            // Close popup on ESC key
            $(document).on('keydown', function (e) {
                if (e.keyCode === 27 && $('#aw-city-popup-overlay').hasClass('show')) {
                    self.closePopup();
                }
            });

            // Search input handler
            $(document).on('input', '.aw-city-search-input', function () {
                const keyword = $(this).val().trim();
                if (keyword.length >= 3) {
                    clearTimeout(self.searchTimeout);
                    self.searchTimeout = setTimeout(function () {
                        self.searchLocations(keyword);
                    }, 500);
                } else {
                    self.clearResults();
                }
            });

            // Result item click handler
            $(document).on('click', '.aw-city-result-item', function () {
                const data = $(this).data('location');
                self.selectLocation(data);
            });
        },

        // Show popup
        showPopup: function (fieldId) {
            this.currentField = fieldId;
            this.createPopup();

            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            const title = enableProvinceFilter ? 'Pilih Kota / Kecamatan' : 'Pilih Provinsi / Kota / Kecamatan';
            const placeholder = enableProvinceFilter ? 'Ketik nama kota atau kecamatan...' : 'Ketik nama provinsi, kota atau kecamatan...';

            $('.aw-city-popup-title').text(title);
            $('.aw-city-search-input').attr('placeholder', placeholder).val('');

            // Show the overlay before focusing, otherwise focus() is a no-op on the still-hidden input
            $('#aw-city-popup-overlay').addClass('show');
            this.clearResults();
            $('.aw-city-search-input').focus();
        },

        // Close popup
        closePopup: function () {
            $('#aw-city-popup-overlay').removeClass('show');
            this.currentField = null;
            clearTimeout(this.searchTimeout);
        },

        // Search locations via API
        searchLocations: function (keyword) {
            if (this.isLoading) return;

            const self = this;
            this.isLoading = true;

            // Show loading state
            this.showLoading();

            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            let provinceValue = '';
            let countries = {};

            if (enableProvinceFilter) {
                if (this.currentField.includes('billing')) {
                    provinceValue = $('#billing_state').val();
                } else if (this.currentField.includes('shipping')) {
                    provinceValue = $('#shipping_state').val();
                }
                countries = JSON.parse(aw_country_select_params['countries'])["ID"];
            }

            let data = {
                keyword: keyword,
                _wpnonce: aw_shipping._wpnonce
            };

            // Add province parameter if province filter is enabled and a province is selected
            if (enableProvinceFilter && provinceValue && countries[provinceValue]) {
                data.province = countries[provinceValue];
            }

            $.ajax({
                url: `${aw_shipping.public_api_url}/v1/shipping/search`,
                type: 'POST',
                dataType: 'json',
                data: data,
                success: function (response) {
                    self.isLoading = false;
                    self.displayResults(response.data || []);
                },
                error: function (jqXHR) {
                    self.isLoading = false;
                    const i18n = aw_shipping.i18n || {};
                    const apiMessage = jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.message;
                    const message = apiMessage ? self.escapeHtml(apiMessage) : (i18n.popup_error || 'Terjadi kesalahan saat mencari lokasi. Silakan coba lagi.');
                    self.showError(message);
                }
            });
        },

        // Escape HTML special chars (API message is untrusted external input)
        escapeHtml: function (text) {
            return $('<div>').text(text).html();
        },

        // Show loading state
        showLoading: function () {
            const i18n = aw_shipping.i18n || {};
            const loadingText = i18n.popup_loading || 'Mencari lokasi...';
            const loadingHtml = `
                <li class="aw-city-loading">
                    <div class="aw-city-loading-spinner"></div>
                    ${loadingText}
                </li>
            `;
            $('.aw-city-results').html(loadingHtml);
        },

        // Show error message
        showError: function (message) {
            const errorHtml = `
                <li class="aw-city-no-results">
                    ${message}
                </li>
            `;
            $('.aw-city-results').html(errorHtml);
        },

        // Display search results
        displayResults: function (data) {
            if (!data || data.length === 0) {
                const i18n = aw_shipping.i18n || {};
                const noResultsText = i18n.popup_no_results || 'Tidak ada hasil yang ditemukan. Coba dengan kata kunci lain.';
                const noResultsHtml = `
                    <li class="aw-city-no-results">
                        ${noResultsText}
                    </li>
                `;
                $('.aw-city-results').html(noResultsHtml);
                return;
            }

            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            let resultsHtml = '';

            data.forEach(function (item) {
                let text;
                if (enableProvinceFilter) {
                    // When province filter is enabled, don't show province in results
                    text = `${item.city}, ${item.district}, ${item.subdistrict}, ${item.zipcode}`;
                } else {
                    // Default: show all fields including province
                    text = `${item.province}, ${item.city}, ${item.district}, ${item.subdistrict}, ${item.zipcode}`;
                }

                resultsHtml += `
                    <li class="aw-city-result-item" data-location='${JSON.stringify(item)}'>
                        <div class="aw-city-result-text">${text}</div>
                    </li>
                `;
            });

            $('.aw-city-results').html(resultsHtml);
        },

        // Clear results
        clearResults: function () {
            $('.aw-city-results').empty();
        },

        // Select location and populate fields
        selectLocation: function (data) {
            if (!this.currentField || !data) return;

            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            const countries = JSON.parse(aw_country_select_params['countries'])["ID"];
            let provinsiKode = "";

            // Find province code
            for (let i in countries) {
                if (countries[i] === data.province) {
                    provinsiKode = i;
                    break;
                }
            }

            // Update display field
            let displayText;
            if (enableProvinceFilter) {
                displayText = `${data.city}, ${data.district}, ${data.subdistrict}, ${data.zipcode}`;
            } else {
                displayText = `${data.province}, ${data.city}, ${data.district}, ${data.subdistrict}, ${data.zipcode}`;
            }

            $(`#${this.currentField}`).val(displayText);

            // Update hidden fields based on field type
            if (this.currentField.includes('billing')) {
                if (enableProvinceFilter) {
                    // Only update state if not already selected
                    if (!$('#billing_state').val()) {
                        $('#billing_state').val(provinsiKode).trigger('change');
                    }
                    $('#billing_city').val(`${data.city}, ${data.district}, ${data.subdistrict}`).trigger('change');
                } else {
                    $('#billing_state').val(provinsiKode).trigger('change');
                    $('#billing_city').val(`${data.city}, ${data.district}, ${data.subdistrict}`).trigger('change');
                }
                $('#billing_postcode').val(data.zipcode).trigger('change');
            } else if (this.currentField.includes('shipping')) {
                if (enableProvinceFilter) {
                    // Only update state if not already selected
                    if (!$('#shipping_state').val()) {
                        $('#shipping_state').val(provinsiKode).trigger('change');
                    }
                    $('#shipping_city').val(`${data.city}, ${data.district}, ${data.subdistrict}`).trigger('change');
                } else {
                    $('#shipping_state').val(provinsiKode).trigger('change');
                    $('#shipping_city').val(`${data.city}, ${data.district}, ${data.subdistrict}`).trigger('change');
                }
                $('#shipping_postcode').val(data.zipcode).trigger('change');
            } else if (this.currentField === 'aw_cart_city') {
                // Cart page city field handling
                // Update hidden fields for WooCommerce shipping calculator
                $('#aw_cart_city_value').val(`${data.city}, ${data.district}, ${data.subdistrict}`);
                $('#aw_cart_state_value').val(provinsiKode);
                $('#aw_cart_postcode_value').val(data.zipcode);

                // Also update WooCommerce's default shipping calculator fields if they exist
                $('input[name="calc_shipping_city"]').val(`${data.city}, ${data.district}, ${data.subdistrict}`);
                $('select[name="calc_shipping_state"]').val(provinsiKode);
                $('input[name="calc_shipping_postcode"]').val(data.zipcode);

                // Trigger cart shipping calculation update
                $('button[name="calc_shipping"]').trigger('click');
            }

            // Trigger checkout update for checkout pages (skip on My Account)
            if (this.currentField.includes('billing') || this.currentField.includes('shipping')) {
                if (aw_shipping.page_context !== 'my_account') {
                    $('body').trigger('update_checkout', { update_shipping_method: true });
                }
            }

            this.closePopup();
        }
    };

    $('#billing_country').change(function () {
        const value = $(this).val();
        const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

        if (value !== 'ID') {
            $('#agenwebsite_billing_city_field').addClass('agenwebsite-hide');
            $('#billing_city_field').removeClass('agenwebsite-hide');
            $('#billing_state_field').removeClass('agenwebsite-hide');
            $('#billing_postcode_field').removeClass('agenwebsite-hide');
            // Hide instant shipping map field for non-Indonesia countries
            $('.aw-map-field').addClass('agenwebsite-hide');
        } else {
            $('#agenwebsite_billing_city_field').removeClass('agenwebsite-hide');
            $('#billing_city_field').addClass('agenwebsite-hide');

            // Show/hide state field based on province filter setting
            if (enableProvinceFilter) {
                $('#billing_state_field').removeClass('agenwebsite-hide');
            } else {
                $('#billing_state_field').addClass('agenwebsite-hide');
            }

            $('#billing_postcode_field').addClass('agenwebsite-hide');
            // Show instant shipping map field for Indonesia
            $('.aw-map-field').removeClass('agenwebsite-hide');
        }
    });

    $('#shipping_country').change(function () {
        const value = $(this).val();
        const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

        if (value !== 'ID') {
            $('#agenwebsite_shipping_city_field').addClass('agenwebsite-hide');
            $('#shipping_city_field').removeClass('agenwebsite-hide');
            $('#shipping_state_field').removeClass('agenwebsite-hide');
            $('#shipping_postcode_field').removeClass('agenwebsite-hide');
            // Hide instant shipping map field for non-Indonesia countries
            $('.aw-map-field').addClass('agenwebsite-hide');
        } else {
            $('#agenwebsite_shipping_city_field').removeClass('agenwebsite-hide');
            $('#shipping_city_field').addClass('agenwebsite-hide');

            // Show/hide state field based on province filter setting
            if (enableProvinceFilter) {
                $('#shipping_state_field').removeClass('agenwebsite-hide');
            } else {
                $('#shipping_state_field').addClass('agenwebsite-hide');
            }

            $('#shipping_postcode_field').addClass('agenwebsite-hide');
            // Show instant shipping map field for Indonesia
            $('.aw-map-field').removeClass('agenwebsite-hide');
        }
    });

    function initAWFields() {
        // Use original select2 mode
        var countries = JSON.parse(aw_country_select_params['countries'])["ID"],
            provinceValue = $('#billing_state').val(),
            cityValueRaw = $('#billing_city').val() || '',
            cityValue = cityValueRaw ? cityValueRaw.split(",") : [],
            postcode = $('#billing_postcode').val(),
            currentValue = '';

        // Only build currentValue if we have valid data
        if (provinceValue && countries && countries[provinceValue] && cityValue.length > 0) {
            currentValue = countries[provinceValue] + ", " + cityValue[0] + ", " + (cityValue[1] || '') + (cityValue[2] ? ", " + cityValue[2] : "") + (postcode ? ", " + postcode : "");
        }

        if ($('#agenwebsite_billing_city').is('input')) {
            const enableCityPopup = aw_shipping.enable_city_popup === 'yes';
            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

            if (enableCityPopup) {
                // Use popup mode
                const placeholder = enableProvinceFilter ? 'Klik untuk memilih kota/kecamatan' : 'Klik untuk memilih provinsi/kota/kecamatan';

                $('#agenwebsite_billing_city').val(currentValue)
                $('#agenwebsite_billing_city').addClass('aw-city-input-trigger')
                    .attr('placeholder', placeholder)
                    .attr('readonly', true)
                    .css('cursor', 'pointer');

                // Remove any existing click handlers to prevent duplicates
                $('#agenwebsite_billing_city').off('click.awpopup');

                // Handle change event for popup mode
                $('#agenwebsite_billing_city').on('change', function () {
                    const val = $(this).val();
                    if (val) {
                        // Value is already set by the popup selection
                        $('#billing_city').removeAttr('readonly');
                    }
                });
            } else {
                $('#agenwebsite_billing_city').replaceWith($('<select />').attr({
                    'name': $('#agenwebsite_billing_city').attr("id"),
                    'id': $('#agenwebsite_billing_city').attr("id"),
                    'placeholder': $('#agenwebsite_billing_city').attr("placeholder")
                }).addClass('city_select'));

                if (provinceValue && cityValue[0] && cityValue[1])
                    $('#agenwebsite_billing_city').html('<option value="' + currentValue + '">' + currentValue + '</option>');

                $('#agenwebsite_billing_city').select2({
                    minimumInputLength: 3,
                    placeholder: aw_shipping.enable_province_filter === 'yes' ? 'Ketik nama kota atau kecamatan' : 'Ketik nama provinsi atau kota atau kecamatan',
                    ajax: {
                        url: `${aw_shipping.public_api_url}/v1/shipping/search`,
                        type: 'POST',
                        dataType: 'json',
                        delay: 500,
                        cache: true,
                        data: function (params) {
                            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
                            const provinceValue = $('#billing_state').val();
                            const countries = JSON.parse(aw_country_select_params['countries'])["ID"];

                            let data = {
                                keyword: params.term,
                                _wpnonce: aw_shipping._wpnonce
                            };

                            // Add province parameter if province filter is enabled and a province is selected
                            if (enableProvinceFilter && provinceValue && countries[provinceValue]) {
                                data.province = countries[provinceValue];
                            }

                            return data;
                        },
                        processResults: function (response) {
                            var terms = [];
                            const data = response.data;
                            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

                            if (data) {
                                for (let line of data) {
                                    let text;
                                    if (enableProvinceFilter) {
                                        // When province filter is enabled, don't show province in results
                                        text = `${line.city}, ${line.district}, ${line.subdistrict}, ${line.zipcode}`;
                                    } else {
                                        // Default: show all fields including province
                                        text = `${line.province}, ${line.city}, ${line.district}, ${line.subdistrict}, ${line.zipcode}`;
                                    }
                                    terms.push({
                                        id: text,
                                        text: text,
                                        data: line // Store full data for later use
                                    });
                                }
                            }
                            return {
                                results: terms
                            };
                        }
                    }
                });

                $('#agenwebsite_billing_city').change(function () {
                    const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
                    var val = $(this).val() ? $(this).val().split(',') : [];

                    if (enableProvinceFilter) {
                        // When province filter is enabled, province is already selected separately
                        var kota = val[0] ? val[0].trim() : '',
                            kabupaten = val[1] ? val[1].trim() : '',
                            kecamatan = val[2] ? val[2].trim() : '',
                            kodepos = val[3] ? val[3].trim() : '';

                        // Get selected data if available
                        const selectedData = $(this).select2('data')[0];
                        if (selectedData && selectedData.data) {
                            // Use the original province from the data
                            const provinsi = selectedData.data.province;
                            var provinsiKode = "";
                            var countries = JSON.parse(aw_country_select_params['countries'])["ID"];
                            for (var i in countries) {
                                if (countries[i] === provinsi) {
                                    provinsiKode = i;
                                }
                            }
                            // Only update state if not already selected
                            if (!$('#billing_state').val()) {
                                $('#billing_state').val(provinsiKode).trigger('change');
                            }
                        }

                        $('#billing_city').val(`${kota}, ${kabupaten}, ${kecamatan}`).trigger('change');
                        $('#billing_postcode').val(kodepos).trigger('change');
                    } else {
                        // Original behavior when province filter is disabled
                        var provinsi = val[0].trim(),
                            kota = val[1].trim(),
                            kabupaten = val[2].trim(),
                            kecamatan = val[3].trim(),
                            kodepos = val[4].trim();

                        var provinsiKode = "";
                        var countries = JSON.parse(aw_country_select_params['countries'])["ID"];
                        for (var i in countries) {
                            if (countries[i] === provinsi) {
                                provinsiKode = i;
                            }
                        }
                        $('#billing_state').val(provinsiKode).trigger('change');
                        $('#billing_city').val(`${kota}, ${kabupaten}, ${kecamatan}`).trigger('change');
                        $('#billing_postcode').val(kodepos).trigger('change');
                    }

                    $('#billing_city').removeAttr('readonly');
                });
            }

            // Common field visibility logic for both modes
            $('#billing_city_field').addClass('agenwebsite-hide');
            $('#billing_postcode_field').addClass('agenwebsite-hide');

            // Only hide state field if province filter is disabled
            if (!enableProvinceFilter) {
                $('#billing_state_field').addClass('agenwebsite-hide');
            }
        }

        if ($('#agenwebsite_shipping_city').is('input')) {
            const enableCityPopup = aw_shipping.enable_city_popup === 'yes';
            const enableProvinceFilterShipping = aw_shipping.enable_province_filter === 'yes';

            if (enableCityPopup) {
                // Use popup mode
                const placeholder = enableProvinceFilterShipping ? 'Klik untuk memilih kota/kecamatan' : 'Klik untuk memilih provinsi/kota/kecamatan';

                $('#agenwebsite_shipping_city').addClass('aw-city-input-trigger')
                    .attr('placeholder', placeholder)
                    .attr('readonly', true)
                    .css('cursor', 'pointer');

                // Remove any existing click handlers to prevent duplicates
                $('#agenwebsite_shipping_city').off('click.awpopup');

                // Handle change event for popup mode
                $('#agenwebsite_shipping_city').on('change', function () {
                    const val = $(this).val();
                    if (val) {
                        // Value is already set by the popup selection
                        $('#shipping_city').removeAttr('readonly');
                    }
                });
            } else {
                // Use original select2 mode
                const city = $('#shipping_city').val() ?? $('#shipping-city').val() ?? '';
                var countries = JSON.parse(aw_country_select_params['countries'])["ID"],
                    provinceValue = $('#shipping_state').val(),
                    cityValue = city ? city.split(",") : [],
                    zipcode = $('#shipping_postcode').val(),
                    currentValue = '';

                // Only build currentValue if we have valid data
                if (provinceValue && countries && countries[provinceValue] && cityValue.length > 0) {
                    currentValue = countries[provinceValue] + ", " + cityValue[0] + ", " + (cityValue[1] || '') + (cityValue[2] ? ", " + cityValue[2] : "") + (zipcode ? ", " + zipcode : "");
                }

                $('#agenwebsite_shipping_city').replaceWith($('<select />').attr({
                    'name': $('#agenwebsite_shipping_city').attr("id"),
                    'id': $('#agenwebsite_shipping_city').attr("id"),
                    'placeholder': $('#agenwebsite_shipping_city').attr("placeholder"),
                    'class': 'wc-blocks-components-select__select'
                }).addClass('city_select'));

                if (provinceValue && cityValue[0] && cityValue[1])
                    $('#agenwebsite_shipping_city').html('<option value="' + currentValue + '">' + currentValue + '</option>');

                $('#agenwebsite_shipping_city').select2({
                    minimumInputLength: 3,
                    placeholder: aw_shipping.enable_province_filter === 'yes' ? 'Ketik nama kota atau kecamatan' : 'Ketik nama provinsi atau kota atau kecamatan',
                    ajax: {
                        url: `${aw_shipping.public_api_url}/v1/shipping/search`,
                        type: 'POST',
                        dataType: 'json',
                        delay: 500,
                        cache: true,
                        data: function (params) {
                            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
                            const provinceValue = $('#shipping_state').val();
                            const countries = JSON.parse(aw_country_select_params['countries'])["ID"];

                            let data = {
                                keyword: params.term,
                                _wpnonce: aw_shipping._wpnonce
                            };

                            // Add province parameter if province filter is enabled and a province is selected
                            if (enableProvinceFilter && provinceValue && countries[provinceValue]) {
                                data.province = countries[provinceValue];
                            }

                            return data;
                        },
                        processResults: function (response) {
                            var terms = [];
                            const data = response.data;
                            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

                            if (data) {
                                for (let line of data) {
                                    let text;
                                    if (enableProvinceFilter) {
                                        // When province filter is enabled, don't show province in results
                                        text = `${line.city}, ${line.district}, ${line.subdistrict}, ${line.zipcode}`;
                                    } else {
                                        // Default: show all fields including province
                                        text = `${line.province}, ${line.city}, ${line.district}, ${line.subdistrict}, ${line.zipcode}`;
                                    }
                                    terms.push({
                                        id: text,
                                        text: text,
                                        data: line // Store full data for later use
                                    });
                                }
                            }
                            return {
                                results: terms
                            };
                        }
                    }
                });

                $('#agenwebsite_shipping_city').change(function () {
                    const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
                    var val = $(this).val() ? $(this).val().split(',') : [];

                    if (enableProvinceFilter) {
                        // When province filter is enabled, province is already selected separately
                        var kota = val[0].trim(),
                            kabupaten = val[1].trim(),
                            kecamatan = val[2].trim(),
                            kodepos = val[3].trim();

                        // Get selected data if available
                        const selectedData = $(this).select2('data')[0];
                        if (selectedData && selectedData.data) {
                            // Use the original province from the data
                            const provinsi = selectedData.data.province;
                            var provinsiKode = "";
                            var countries = JSON.parse(aw_country_select_params['countries'])["ID"];
                            for (var i in countries) {
                                if (countries[i] === provinsi) {
                                    provinsiKode = i;
                                }
                            }
                            // Only update state if not already selected
                            if (!$('#shipping_state').val()) {
                                $('#shipping_state').val(provinsiKode).trigger('change');
                            }
                        }

                        $('#shipping_city').val(`${kota}, ${kabupaten}, ${kecamatan}`).trigger('change');
                        $('#shipping_postcode').val(kodepos).trigger('change');
                    } else {
                        // Original behavior when province filter is disabled
                        var provinsi = val[0].trim(),
                            kota = val[1].trim(),
                            kabupaten = val[2].trim(),
                            kecamatan = val[3].trim(),
                            kodepos = val[4].trim();

                        var provinsiKode = "";
                        var countries = JSON.parse(aw_country_select_params['countries'])["ID"];
                        for (var i in countries) {
                            if (countries[i] === provinsi) {
                                provinsiKode = i;
                            }
                        }
                        $('#shipping_state').val(provinsiKode).trigger('change');
                        $('#shipping_city').val(`${kota}, ${kabupaten}, ${kecamatan}`).trigger('change');
                        $('#shipping_postcode').val(kodepos).trigger('change');
                    }

                    $('#shipping_city').removeAttr('readonly');
                });
            }

            // Common field visibility logic for both modes
            $('#shipping_city_field').addClass('agenwebsite-hide');
            $('#shipping_postcode_field').addClass('agenwebsite-hide');

            // Only hide state field if province filter is disabled
            if (!enableProvinceFilterShipping) {
                $('#shipping_state_field').addClass('agenwebsite-hide');
            }
        }

        const countryBilling = $('#billing_country').val();
        const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';

        if (countryBilling !== 'ID') {
            $('#agenwebsite_billing_city_field').addClass('agenwebsite-hide');
            $('#billing_city_field').removeClass('agenwebsite-hide');
            $('#billing_state_field').removeClass('agenwebsite-hide');
            $('#billing_postcode_field').removeClass('agenwebsite-hide');
            // Hide instant shipping map field for non-Indonesia countries
            $('.aw-map-field').addClass('agenwebsite-hide');
        } else if (countryBilling === 'ID') {
            if (enableProvinceFilter) {
                // Show state field for Indonesia when province filter is enabled
                $('#billing_state_field').removeClass('agenwebsite-hide');
            }
            // Show instant shipping map field for Indonesia
            $('.aw-map-field').removeClass('agenwebsite-hide');
        }

        const countryShipping = $('#shipping_country').val();
        if (countryShipping && countryShipping !== 'ID') {
            $('#agenwebsite_shipping_city_field').addClass('agenwebsite-hide');
            $('#shipping_city_field').removeClass('agenwebsite-hide');
            $('#shipping_state_field').removeClass('agenwebsite-hide');
            $('#shipping_postcode_field').removeClass('agenwebsite-hide');
            // Hide instant shipping map field for non-Indonesia countries
            $('.aw-map-field').addClass('agenwebsite-hide');
        } else if (countryShipping === 'ID') {
            if (enableProvinceFilter) {
                // Show state field for Indonesia when province filter is enabled
                $('#shipping_state_field').removeClass('agenwebsite-hide');
            }
            // Show instant shipping map field for Indonesia
            $('.aw-map-field').removeClass('agenwebsite-hide');
        }
    }

    initAWFields();

    if ($('body').hasClass('woocommerce-uses-block-theme')) {

    } else {
        initAWFields();
    }

    // Global event handlers for popup city selection (using event delegation to handle dynamically created fields)
    $(document).on('click focus', '#agenwebsite_billing_city.aw-city-input-trigger', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (aw_shipping.enable_city_popup === 'yes') {
            awCityPopup.showPopup('agenwebsite_billing_city');
        }
    });

    $(document).on('click focus', '#agenwebsite_shipping_city.aw-city-input-trigger', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (aw_shipping.enable_city_popup === 'yes') {
            awCityPopup.showPopup('agenwebsite_shipping_city');
        }
    });

    // Also handle clicks on the field wrapper for better UX
    $(document).on('click', '#agenwebsite_billing_city_field', function (e) {
        if (aw_shipping.enable_city_popup === 'yes' && $('#agenwebsite_billing_city').hasClass('aw-city-input-trigger')) {
            e.preventDefault();
            e.stopPropagation();
            awCityPopup.showPopup('agenwebsite_billing_city');
        }
    });

    $(document).on('click', '#agenwebsite_shipping_city_field', function (e) {
        if (aw_shipping.enable_city_popup === 'yes' && $('#agenwebsite_shipping_city').hasClass('aw-city-input-trigger')) {
            e.preventDefault();
            e.stopPropagation();
            awCityPopup.showPopup('agenwebsite_shipping_city');
        }
    });

    // Cart page city popup event handlers
    $(document).on('click focus', '#aw_cart_city.aw-city-input-trigger', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (aw_shipping.enable_city_popup === 'yes') {
            awCityPopup.showPopup('aw_cart_city');
        }
    });

    // Also handle clicks on the cart city field wrapper for better UX
    $(document).on('click', '#aw_cart_city_field', function (e) {
        if (aw_shipping.enable_city_popup === 'yes' && $('#aw_cart_city').hasClass('aw-city-input-trigger')) {
            e.preventDefault();
            e.stopPropagation();
            awCityPopup.showPopup('aw_cart_city');
        }
    });

    // Add event listener for province change when province filter is enabled
    if (aw_shipping.enable_province_filter === 'yes') {
        $('#billing_state').on('change', function () {
            // Clear the city field when province changes
            $('#agenwebsite_billing_city').val(null).trigger('change');
            $('#billing_city').val('').trigger('change');
            $('#billing_postcode').val('').trigger('change');
            if (aw_shipping.page_context !== 'my_account') {
                $('body').trigger('update_checkout', { update_shipping_method: true });
            }
        });

        $('#shipping_state').on('change', function () {
            // Clear the city field when province changes
            $('#agenwebsite_shipping_city').val(null).trigger('change');
            $('#shipping_city').val('').trigger('change');
            $('#shipping_postcode').val('').trigger('change');
            if (aw_shipping.page_context !== 'my_account') {
                $('body').trigger('update_checkout', { update_shipping_method: true });
            }
        });
    }

    // Trigger checkout update when payment method changes
    $(document.body).on('change', 'input[name="payment_method"]', function() {
        $('body').trigger('update_checkout');
    });

    // Checkout Blocks: the block keeps the chosen payment method client-side and does
    // not re-run shipping when it changes. Report every change through
    // extensionCartUpdate (AWShipping_COD_Services::blocks_update_payment_method), so
    // the Store API recalculates the cart and "Layanan yang boleh COD" re-filters the
    // rates (and Biaya COD sees the choice).
    (function awBlocksCodSync() {
        var cfg = aw_shipping.cod_sync || {};
        if (!cfg.namespace || !window.wp || !wp.data || typeof wp.data.subscribe !== 'function') {
            return;
        }
        if (!document.querySelector('.wp-block-woocommerce-checkout, .wc-block-checkout')) {
            return;
        }

        var lastSent = cfg.payment_method || '';
        wp.data.subscribe(function () {
            var paymentStore = wp.data.select('wc/store/payment');
            if (!paymentStore || typeof paymentStore.getActivePaymentMethod !== 'function') {
                return;
            }
            var active = paymentStore.getActivePaymentMethod() || '';
            if (!active || active === lastSent) {
                return;
            }
            var cartUpdate = window.wc && wc.blocksCheckout && wc.blocksCheckout.extensionCartUpdate;
            if (typeof cartUpdate !== 'function') {
                return;
            }
            lastSent = active;
            var result = cartUpdate({ namespace: cfg.namespace, data: { payment_method: active } });
            if (result && typeof result.catch === 'function') {
                result.catch(function (error) {
                    if (aw_shipping.debug) {
                        console.warn('AW Shipping: COD sync failed', error);
                    }
                });
            }
        });
    })();

    // Checkout Insurance Module - Handle insurance selection at checkout
    var awCheckoutInsurance = {
        isUpdating: false,

        init: function () {
            const self = this;
            const i18n = aw_shipping.i18n || {};

            // Handle insurance checkbox changes at checkout
            $(document).on('change', '#aw_checkout_insurance', function () {
                if (self.isUpdating) return;

                var $checkbox = $(this);
                var isChecked = $checkbox.is(':checked');
                var $wrapper = $('#aw_checkout_insurance_wrapper');
                var nonce = $('#aw_checkout_insurance_nonce').val();

                // Show loading state
                self.isUpdating = true;
                $wrapper.addClass('aw-insurance-loading');
                $checkbox.prop('disabled', true);

                // Send AJAX request to update insurance
                $.ajax({
                    url: aw_shipping.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'aw_checkout_insurance_update',
                        insurance_selected: isChecked,
                        nonce: nonce
                    },
                    success: function (response) {
                        if (response.success) {
                            // Update visual state
                            if (isChecked) {
                                $wrapper.addClass('insurance-active');
                            } else {
                                $wrapper.removeClass('insurance-active');
                            }

                            // Trigger checkout update to refresh totals
                            $('body').trigger('update_checkout');
                        } else {
                            // Revert checkbox state on error
                            $checkbox.prop('checked', !isChecked);
                            if (isChecked) {
                                $wrapper.removeClass('insurance-active');
                            } else {
                                $wrapper.addClass('insurance-active');
                            }

                            const errorMsg = i18n.insurance_error || 'Gagal memperbarui asuransi. Silakan coba lagi.';
                            self.showNotice(errorMsg, 'error');
                        }
                    },
                    error: function () {
                        // Revert checkbox state on error
                        $checkbox.prop('checked', !isChecked);
                        if (isChecked) {
                            $wrapper.removeClass('insurance-active');
                        } else {
                            $wrapper.addClass('insurance-active');
                        }

                        const errorMsg = i18n.general_error || 'Terjadi kesalahan. Silakan coba lagi.';
                        self.showNotice(errorMsg, 'error');
                    },
                    complete: function () {
                        // Re-enable checkbox and remove loading state
                        self.isUpdating = false;
                        $wrapper.removeClass('aw-insurance-loading');
                        $checkbox.prop('disabled', false);
                    }
                });
            });

            // Handle click on wrapper for better UX (optional mode only)
            $(document).on('click', '.aw-checkout-insurance-wrapper.aw-insurance-optional', function (e) {
                // Don't trigger if clicking directly on checkbox
                if ($(e.target).is('#aw_checkout_insurance')) return;

                // Toggle checkbox
                var $checkbox = $('#aw_checkout_insurance');
                $checkbox.prop('checked', !$checkbox.prop('checked')).trigger('change');
            });

            // Sync visibility on checkout update and shipping method change
            $(document.body).on('updated_checkout', function () {
                self.syncState();
            });

            $(document).on('change', 'input[name^="shipping_method"]', function () {
                self.syncState();
            });
        },

        isAwShippingSelected: function () {
            var selected = $('input[name^="shipping_method"]:checked').val() ||
                           $('input[name^="shipping_method"][type="hidden"]').val() || '';
            return selected.indexOf('agenwebsite_shipping') === 0;
        },

        syncState: function () {
            var $checkbox = $('#aw_checkout_insurance');
            var $wrapper = $('#aw_checkout_insurance_wrapper');

            if (!$wrapper.length) return;

            if (!this.isAwShippingSelected()) {
                $wrapper.hide();
                if ($checkbox.length && $checkbox.is(':checked')) {
                    this.isUpdating = true;
                    $checkbox.prop('checked', false);
                    $wrapper.removeClass('insurance-active');
                    var nonce = $('#aw_checkout_insurance_nonce').val();
                    if (nonce) {
                        $.post(aw_shipping.ajax_url, {
                            action: 'aw_checkout_insurance_update',
                            insurance_selected: false,
                            nonce: nonce
                        });
                    }
                    this.isUpdating = false;
                }
                return;
            }

            $wrapper.show();
            if ($checkbox.length) {
                if ($checkbox.is(':checked')) {
                    $wrapper.addClass('insurance-active');
                } else {
                    $wrapper.removeClass('insurance-active');
                }
            }
        },

        showNotice: function (message, type) {
            // Show WooCommerce-style notice
            var noticeClass = type === 'error' ? 'woocommerce-error' : 'woocommerce-message';
            var $notice = $('<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout"><ul class="' + noticeClass + '" role="alert"><li>' + message + '</li></ul></div>');

            // Remove any existing notices
            $('.woocommerce-NoticeGroup-checkout').remove();

            // Add new notice
            $('form.checkout').before($notice);

            // Scroll to notice
            $('html, body').animate({
                scrollTop: $notice.offset().top - 100
            }, 500);

            // Auto-remove after 5 seconds
            setTimeout(function () {
                $notice.fadeOut(300, function () {
                    $(this).remove();
                });
            }, 5000);
        }
    };

    // Initialize checkout insurance module
    awCheckoutInsurance.init();

    // Shipping Display Enhancement Module
    const awShippingDisplay = {
        displayMode: aw_shipping.display_mode || 'by_speed',
        licenseType: aw_shipping.license_type || 'free',

        init: function () {
            // Initialize on checkout update
            $(document.body).on('updated_checkout', () => {
                this.enhanceShippingDisplay();
            });

            // Also run on initial load if shipping methods exist
            if ($('.woocommerce-shipping-methods').length > 0) {
                this.enhanceShippingDisplay();
            }
        },

        enhanceShippingDisplay: function () {
            // One list per shipping package (a split multi-warehouse cart has several):
            // enhance each on its own, or the grouping pools every package's rates
            // into every list.
            $('.woocommerce-shipping-methods').each((i, el) => {
                this.enhanceShippingList($(el));
            });
        },

        enhanceShippingList: function ($shippingMethods) {
            // Check if already enhanced to avoid duplication
            if ($shippingMethods.hasClass('aw-enhanced')) return;

            // PRO feature: Enhanced display modes
            // Free license always uses flat display
            let effectiveDisplayMode = this.displayMode;

            if (this.licenseType === 'free') {
                // Free license: no enhanced display modes
                effectiveDisplayMode = 'flat';

                // Add a notice for free users if they selected a PRO feature
                if (this.displayMode !== 'flat' && aw_shipping.debug) {
                    console.log('AgenWebsite Shipping: Enhanced display modes are available in PRO version only.');
                }
            }

            // Add header label row
            this.addShippingHeaderRow($shippingMethods);

            if (effectiveDisplayMode === 'grouped') {
                this.groupByCourier($shippingMethods);
            } else if (effectiveDisplayMode === 'by_speed') {
                this.enhanceSpeedDisplay($shippingMethods);
            } else if (effectiveDisplayMode === 'by_price') {
                this.enhancePriceDisplay($shippingMethods);
            }
            // For 'flat' mode or free license, keep the default WooCommerce display

            // Runs for every mode (flat included): splits each rate label into
            // name / estimate / price so the row can be laid out instead of
            // rendered as one run-on sentence.
            this.decorateRates($shippingMethods);
            this.markCheapestRates($shippingMethods);
            this.bindSelectionState($shippingMethods);

            $shippingMethods.addClass('aw-enhanced');
        },

        /**
         * Rebuild every rate label as: name + estimate on the left, price on the
         * right. Labels carrying markup we did not put there (a discount <del>,
         * another plugin's badge) are left untouched — the CSS still lays them
         * out, they just keep their original single-line text.
         */
        decorateRates: function ($container) {
            $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row').each((i, el) => {
                this.decorateRate($(el));
            });
        },

        decorateRate: function ($li) {
            const $label = $li.children('label').first();
            if (!$label.length || $label.hasClass('aw-svc-label')) return;

            const $children = $label.children();
            const $price = $label.find('.woocommerce-Price-amount').first();

            // Only touch labels that are plain text plus (optionally) the price.
            if ($children.length > 1) return;
            if ($children.length === 1 && !$children.first().hasClass('woocommerce-Price-amount')) return;

            const priceText = $price.length ? $price.text() : '';
            let text = $label.text();
            if (priceText) {
                text = text.replace(priceText, '');
            }
            text = text.replace(/[:\s]+$/, '').trim();
            if (!text) return;

            // "JNE REG (1-2 days)" -> name "JNE REG", estimate "1-2 days"
            let name = text;
            let estimate = '';
            const match = text.match(/\(([^()]+)\)\s*$/);
            if (match) {
                estimate = match[1].trim();
                name = text.slice(0, match.index).trim() || text;
            }
            // Couriers report identical bounds as "1-1 days"; show "1 days".
            estimate = estimate.replace(/^(\d+)\s*-\s*\1\b/, '$1');

            if ($price.length) {
                $price.detach();
            }

            const $main = $('<span class="aw-svc-main"></span>');
            $('<span class="aw-svc-name"></span>').text(name).appendTo($main);

            const $meta = $('<span class="aw-svc-meta"></span>');
            if (estimate) {
                $('<span class="aw-svc-eta"></span>').text(estimate).appendTo($meta);
            }
            $main.append($meta);

            $label.empty().addClass('aw-svc-label').append($main);

            if ($price.length) {
                $label.append($('<span class="aw-svc-price"></span>').append($price));
            }
        },

        /**
         * Tag the cheapest rate of each group (and the cheapest overall in price
         * mode). The classes are set by the grouping passes above.
         */
        markCheapestRates: function ($container) {
            const i18n = aw_shipping.i18n || {};
            const text = i18n.cheapest || 'Termurah';

            $container.find('.aw-cheapest-in-group, .aw-cheapest-overall').each(function () {
                const $meta = $(this).find('.aw-svc-meta').first();
                if (!$meta.length || $meta.find('.aw-svc-tag').length) return;
                $meta.append($('<span class="aw-svc-tag"></span>').text(text));
            });
        },

        /**
         * Mirror the checked radio onto the row as a class. CSS :has() covers
         * modern browsers; this keeps the selected state visible everywhere else.
         */
        bindSelectionState: function ($container) {
            const sync = function () {
                $container.find('li').removeClass('aw-rate-selected');
                $container.find('input.shipping_method:checked').closest('li').addClass('aw-rate-selected');
            };

            sync();
            $container.on('change', 'input.shipping_method', sync);
        },

        /**
         * Expand/collapse for a group header: pointer, keyboard (Enter/Space)
         * and aria-expanded kept in sync.
         */
        bindGroupToggle: function ($header, servicesSelector) {
            const toggle = function () {
                const $services = $header.next(servicesSelector);
                const willExpand = !$header.hasClass('active');

                $header.toggleClass('active', willExpand);
                $header.attr('aria-expanded', willExpand ? 'true' : 'false');
                $services.slideToggle(200);
            };

            $header.on('click', toggle);
            $header.on('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                    e.preventDefault();
                    toggle();
                }
            });
        },

        addShippingHeaderRow: function ($container) {
            // Add header row at the top of shipping methods
            const i18n = aw_shipping.i18n || {};
            const headerText = i18n.shipping_header || 'Pilih Metode Pengiriman';
            const headerHtml = `
                <li class="aw-shipping-header-row">
                    <div class="aw-shipping-label-header">
                        <span class="aw-shipping-title">${headerText}</span>
                    </div>
                </li>
            `;
            $container.prepend(headerHtml);
        },

        /**
         * Courier code from the label text, for rates without the server-side
         * .aw-rate-group marker (another plugin's rates). Returns '' when unknown.
         */
        detectCourierFromLabel: function (labelText) {
            const patterns = [
                ['jne', /\b(JNE|jne)\b/i],
                ['pos', /\b(POS|pos|Pos Indonesia)\b/i],
                ['tiki', /\b(TIKI|tiki)\b/i],
                ['sicepat', /\b(Sicepat|sicepat|SICEPAT|SiCepat)\b/i],
                ['jtc', /\b(J&T|JNT)\s*Cargo\b/i],
                ['jnt', /\b(JNT|jnt|J&T|J\&T)\b/i],
                ['anteraja', /\b(Anteraja|anteraja|ANTERAJA|AnterAja)\b/i],
                ['paxel', /\b(Paxel|paxel|PAXEL)\b/i],
                ['spx', /\b(SPX|Shopee Express)\b/i],
                ['gosend', /\b(GoSend|gosend|GOSEND|Go-Send)\b/i],
                ['grabexpress', /\b(GrabExpress|grabexpress|Grab|GRAB)\b/i],
                ['lalamove', /\b(Lalamove)\b/i],
                ['ninja', /\b(Ninja|ninja|NINJA|NinjaExpress)\b/i],
                ['lion', /\b(Lion|lion|LION|Lion Parcel)\b/i],
                ['ide', /\b(ID Express|IDexpress|IDEXPRESS|IDE)\b/i],
                ['rpx', /\b(RPX|rpx)\b/i],
                ['sap', /\b(SAP|sap|SAP Express)\b/i],
                ['wahana', /\b(Wahana|wahana|WAHANA)\b/i]
            ];

            for (let i = 0; i < patterns.length; i++) {
                if (patterns[i][1].test(labelText)) {
                    return patterns[i][0];
                }
            }
            return '';
        },

        /**
         * Rate cost for the cheapest-in-group comparison: the raw cost from the
         * .aw-rate-group marker, else parsed from the displayed price.
         */
        getRateCost: function ($item) {
            const raw = $item.find('.aw-rate-group').first().attr('data-cost');
            if (raw !== undefined && raw !== '' && !isNaN(parseFloat(raw))) {
                return parseFloat(raw);
            }

            const priceText = $item.find('.woocommerce-Price-amount').first().text();
            // Parse Indonesian currency format properly
            let cleanPrice = priceText.replace(/[^0-9.,]/g, ''); // Remove currency symbols
            cleanPrice = cleanPrice.replace(/\./g, ''); // Remove dots (thousand separators)
            cleanPrice = cleanPrice.replace(',', '.'); // Convert comma to dot for decimal
            return parseFloat(cleanPrice) || 0;
        },

        groupByCourier: function ($container) {
            const $rates = $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row');
            const i18n = aw_shipping.i18n || {};
            const groups = {};
            const order = [];

            // Group rates by courier code: the server-side marker first (jne_jtr* -> jne,
            // spx, jtc, custom tariffs -> aw_custom), the label text as a fallback.
            $rates.each((i, el) => {
                const $this = $(el);
                const $label = $this.find('label');
                const labelText = $label.text();
                const $marker = $this.find('.aw-rate-group').first();

                let key = $marker.length ? String($marker.attr('data-group') || '').toLowerCase() : '';
                let name = $marker.length ? String($marker.attr('data-group-name') || '') : '';

                if (!key) {
                    key = this.detectCourierFromLabel(labelText);
                    name = key ? key.toUpperCase() : '';
                }
                if (!key) {
                    key = 'other';
                    name = i18n.group_other || 'Lainnya';
                }

                if (!groups[key]) {
                    groups[key] = { name: name || key.toUpperCase(), items: [] };
                    order.push(key);
                }

                // Clean label text (remove any [COURIER] prefix if exists)
                const cleanedLabel = labelText.replace(/\[.*?\]\s*/, '');
                if (cleanedLabel !== labelText) {
                    $label.contents().filter(function () {
                        return this.nodeType === 3; // Text node
                    }).first().replaceWith(cleanedLabel);
                }

                groups[key].items.push($this.detach());
            });

            // Custom tariffs (Kurir Toko) always come first
            const customIndex = order.indexOf('aw_custom');
            if (customIndex > 0) {
                order.splice(customIndex, 1);
                order.unshift('aw_custom');
            }

            // Clear container (except header and footer)
            $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row').remove();
            $container.find('.aw-courier-group, .aw-speed-group, .aw-price-group').remove();

            // Build grouped display
            const serviceCount = i18n.service_count || 'layanan';

            order.forEach((key) => {
                const group = groups[key];

                // Check if this group has the selected shipping option
                let hasSelected = false;
                group.items.forEach($item => {
                    if ($item.find('input[type="radio"]:checked').length > 0) {
                        hasSelected = true;
                    }
                });

                // Open the group with the selected item; Kurir Toko is always open so a
                // custom tariff is never hidden behind a collapsed header
                const isActive = hasSelected || key === 'aw_custom';

                // Create courier group container
                const $group = $('<div class="aw-courier-group"></div>').attr('data-group', key);

                // Add courier header (names come from the API / merchant settings: set as text)
                const $header = $(`
                    <div class="aw-courier-group-header ${isActive ? 'active' : ''} ${hasSelected ? 'has-selected' : ''}" role="button" tabindex="0" aria-expanded="${isActive ? 'true' : 'false'}">
                        <span class="aw-courier-name"></span>
                        <span class="aw-courier-count"></span>
                        <span class="aw-courier-toggle" aria-hidden="true"></span>
                    </div>
                `);
                $header.find('.aw-courier-name').text(group.name);
                $header.find('.aw-courier-count').text(`${group.items.length} ${serviceCount}`);

                // Add services container
                const $services = $('<ul class="aw-courier-services"></ul>');
                if (!isActive) {
                    $services.hide();
                }

                // Add all services to container
                group.items.forEach(item => {
                    $services.append(item);
                });

                // Find cheapest and mark it
                let cheapestPrice = Infinity;
                let $cheapestItem = null;

                group.items.forEach($item => {
                    const price = this.getRateCost($item);
                    if (price < cheapestPrice) {
                        cheapestPrice = price;
                        $cheapestItem = $item;
                    }
                });

                if ($cheapestItem) {
                    $cheapestItem.addClass('aw-cheapest-in-group');
                }

                // Build group
                $group.append($header);
                $group.append($services);
                // Insert before footer if exists, otherwise append
                const $footer = $container.find('.aw-shipping-footer-row');
                if ($footer.length) {
                    $footer.before($group);
                } else {
                    $container.append($group);
                }

                // Expand/collapse (pointer + keyboard)
                this.bindGroupToggle($header, '.aw-courier-services');

                // Update header state when a shipping option is selected
                $services.find('input[type="radio"]').on('change', function () {
                    // Remove has-selected from all headers
                    $container.find('.aw-courier-group-header').removeClass('has-selected');
                    // Add has-selected to this group's header
                    $header.addClass('has-selected');
                });
            });
        },

        enhanceSpeedDisplay: function ($container) {
            const $rates = $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row');
            const speedGroups = {
                'INSTANT': [],
                'SAME DAY': [],
                'EXPRESS': [],
                'REGULAR': [],
                'KARGO': []
            };

            // Group rates by speed category
            $rates.each(function () {
                const $this = $(this);
                const $label = $this.find('label');
                const labelText = $label.text();

                let speedGroup = 'REGULAR'; // Default

                // Pattern-based detection only (no groupMatch)

                // Check for Kargo/Cargo services (highest priority)
                if (/\b(cargo|kargo|trucking|jtr)\b/i.test(labelText)) {
                    speedGroup = 'KARGO';
                }
                // Instant patterns: hours-based delivery
                else if (/\b(?:\d+\s*)?(?:hours?|jam)\b/i.test(labelText)) {
                    speedGroup = 'INSTANT';
                }
                // Same Day patterns: 0 days, 0-1 days, or "same day" text
                else if (/\b(same\s*day)\b/i.test(labelText) ||
                    /\b0\s*(?:days?|hari)\b/i.test(labelText) ||
                    /\b0-1\s*(?:days?|hari)\b/i.test(labelText)) {
                    speedGroup = 'SAME DAY';
                }
                // Express/Next Day patterns: exactly 1 day (NOT 1-2 or 1-3), or "next day" text
                else if (/\b(next\s*day)\b/i.test(labelText) ||
                    (/\b1\s*(?:days?|hari)\b/i.test(labelText) &&
                        !/\b1-[23]\s*(?:days?|hari)\b/i.test(labelText))) {
                    speedGroup = 'EXPRESS';
                }
                // Regular: everything else (1-5 days, 2-5 days, etc.)
                else {
                    speedGroup = 'REGULAR';
                }

                if (!speedGroups[speedGroup]) {
                    speedGroups[speedGroup] = [];
                }

                // Clean label text (remove any [GROUP] prefix if exists)
                const cleanedLabel = labelText.replace(/\[.*?\]\s*/, '');
                if (cleanedLabel !== labelText) {
                    $label.contents().filter(function () {
                        return this.nodeType === 3; // Text node
                    }).first().replaceWith(cleanedLabel);
                }

                // Add appropriate class based on speed
                if (speedGroup === 'INSTANT') {
                    $this.addClass('aw-instant');
                } else if (speedGroup === 'SAME DAY') {
                    $this.addClass('aw-same-day');
                } else if (speedGroup === 'EXPRESS') {
                    $this.addClass('aw-express');
                } else if (speedGroup === 'KARGO') {
                    $this.addClass('aw-kargo');
                } else {
                    $this.addClass('aw-regular');
                }

                speedGroups[speedGroup].push($this.detach());
            });

            // Clear container (except header and footer)
            $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row').remove();
            $container.find('.aw-courier-group, .aw-speed-group, .aw-price-group').remove();

            // Build grouped display
            const i18n = aw_shipping.i18n || {};
            const groupLabels = {
                'INSTANT': i18n.speed_instant || 'Instan',
                'SAME DAY': i18n.speed_sameday || 'Sameday',
                'EXPRESS': i18n.speed_express || 'Express',
                'REGULAR': i18n.speed_regular || 'Regular',
                'KARGO': i18n.speed_kargo || 'Kargo/Trucking'
            };
            const optionCount = i18n.option_count || 'opsi';

            // Order of groups to display
            const groupOrder = ['INSTANT', 'SAME DAY', 'EXPRESS', 'REGULAR', 'KARGO'];

            let groupIndex = 0;
            let hasAnySelected = $container.find('input[type="radio"]:checked').length > 0;

            for (const group of groupOrder) {
                const items = speedGroups[group];
                if (!items || items.length === 0) continue;

                // Check if this group has the selected shipping option
                let hasSelected = false;
                items.forEach($item => {
                    if ($item.find('input[type="radio"]:checked').length > 0) {
                        hasSelected = true;
                    }
                });

                // Open group with selected item, or first group if nothing selected
                const isActive = hasSelected;

                // Create speed group container
                const $group = $('<div class="aw-speed-group"></div>');

                // Add group header
                const $header = $(`
                    <div class="aw-speed-group-header ${isActive ? 'active' : ''} ${hasSelected ? 'has-selected' : ''}" role="button" tabindex="0" aria-expanded="${isActive ? 'true' : 'false'}">
                        <span class="aw-speed-name">${groupLabels[group] || group}</span>
                        <span class="aw-speed-count">${items.length} ${optionCount}</span>
                        <span class="aw-speed-toggle" aria-hidden="true"></span>
                    </div>
                `);

                // Add services container
                const $services = $('<ul class="aw-speed-services"></ul>');
                if (!isActive) {
                    $services.hide();
                }

                // Add all services to container
                items.forEach(item => {
                    $services.append(item);
                });

                // Build group
                $group.append($header);
                $group.append($services);
                // Insert before footer if exists, otherwise append
                const $footer = $container.find('.aw-shipping-footer-row');
                if ($footer.length) {
                    $footer.before($group);
                } else {
                    $container.append($group);
                }

                // Expand/collapse (pointer + keyboard)
                this.bindGroupToggle($header, '.aw-speed-services');

                // Update header state when a shipping option is selected
                $services.find('input[type="radio"]').on('change', function () {
                    // Remove has-selected from all headers
                    $container.find('.aw-speed-group-header').removeClass('has-selected');
                    // Add has-selected to this group's header
                    $header.addClass('has-selected');
                });

                groupIndex++;
            }
        },

        enhancePriceDisplay: function ($container) {
            const $rates = $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row');
            const priceGroups = {
                'HEMAT': [],
                'STANDAR': [],
                'PRIORITAS': []
            };

            let lowestPrice = Infinity;
            let $cheapestItem = null;

            // Group rates by price category
            $rates.each(function () {
                const $this = $(this);
                const $label = $this.find('label');
                const labelText = $label.text();
                const priceText = $this.find('.woocommerce-Price-amount').text();

                // Parse Indonesian currency format: Remove all non-numeric except dots/commas
                // Then remove dots (thousand separators) and convert comma to dot for decimals
                let cleanPrice = priceText.replace(/[^0-9.,]/g, ''); // Remove currency symbols and text
                cleanPrice = cleanPrice.replace(/\./g, ''); // Remove dots (thousand separators)
                cleanPrice = cleanPrice.replace(',', '.'); // Replace comma with dot for decimal
                const price = parseFloat(cleanPrice) || 0;

                // Track cheapest
                if (price < lowestPrice) {
                    lowestPrice = price;
                    $cheapestItem = $this;
                }

                // Determine price group based on price value
                let priceGroup = 'STANDAR';
                if (price < 10000) {
                    priceGroup = 'HEMAT';
                } else if (price >= 10000 && price <= 20000) {
                    priceGroup = 'STANDAR';
                } else if (price > 20000) {
                    priceGroup = 'PRIORITAS';
                }

                if (!priceGroups[priceGroup]) {
                    priceGroups[priceGroup] = [];
                }

                // Clean label text (remove any [GROUP] prefix if exists)
                const cleanedLabel = labelText.replace(/\[.*?\]\s*/, '');
                if (cleanedLabel !== labelText) {
                    $label.contents().filter(function () {
                        return this.nodeType === 3; // Text node
                    }).first().replaceWith(cleanedLabel);
                }

                priceGroups[priceGroup].push($this.detach());
            });

            // Clear container (except header and footer)
            $container.find('li').not('.aw-shipping-header-row, .aw-shipping-footer-row').remove();
            $container.find('.aw-courier-group, .aw-speed-group, .aw-price-group').remove();

            // Build grouped display
            const i18n = aw_shipping.i18n || {};
            const groupLabels = {
                'HEMAT': i18n.price_cheap || 'Ekonomis (< Rp10.000)',
                'STANDAR': i18n.price_standard || 'Standar (Rp10.000 - Rp20.000)',
                'PRIORITAS': i18n.price_priority || 'Prioritas (> Rp20.000)'
            };
            const optionCount = i18n.option_count || 'opsi';

            // The cheapest rate on the page carries the only emphasis in this
            // mode — price tiers are conveyed by their headings, not by colour.
            if ($cheapestItem) {
                $cheapestItem.addClass('aw-cheapest-overall');
            }

            let groupIndex = 0;
            let hasAnySelected = $container.find('input[type="radio"]:checked').length > 0;

            for (const [group, items] of Object.entries(priceGroups)) {
                if (items.length === 0) continue;

                // Check if this group has the selected shipping option
                let hasSelected = false;
                items.forEach($item => {
                    if ($item.find('input[type="radio"]:checked').length > 0) {
                        hasSelected = true;
                    }
                });

                // Open group with selected item, or first group if nothing selected
                const isActive = hasSelected;

                // Create price group container
                const $group = $('<div class="aw-price-group"></div>');

                // Add group header
                const $header = $(`
                    <div class="aw-price-group-header ${isActive ? 'active' : ''} ${hasSelected ? 'has-selected' : ''}" role="button" tabindex="0" aria-expanded="${isActive ? 'true' : 'false'}">
                        <span class="aw-price-name">${groupLabels[group] || group}</span>
                        <span class="aw-price-count">${items.length} ${optionCount}</span>
                        <span class="aw-price-toggle" aria-hidden="true"></span>
                    </div>
                `);

                // Add services container
                const $services = $('<ul class="aw-price-services"></ul>');
                if (!isActive) {
                    $services.hide();
                }

                // Add all services to container
                items.forEach($item => {
                    $services.append($item);
                });

                // Build group
                $group.append($header);
                $group.append($services);
                // Insert before footer if exists, otherwise append
                const $footer = $container.find('.aw-shipping-footer-row');
                if ($footer.length) {
                    $footer.before($group);
                } else {
                    $container.append($group);
                }

                // Expand/collapse (pointer + keyboard)
                this.bindGroupToggle($header, '.aw-price-services');

                // Update header state when a shipping option is selected
                $services.find('input[type="radio"]').on('change', function () {
                    // Remove has-selected from all headers
                    $container.find('.aw-price-group-header').removeClass('has-selected');
                    // Add has-selected to this group's header
                    $header.addClass('has-selected');
                });

                groupIndex++;
            }
        }
    };

    // Initialize shipping display enhancement
    awShippingDisplay.init();

    // Hide the Shipping <th> header and adjust colspan
    function hideShippingTableHeader() {
        // Find and hide the Shipping th header
        $('tr.woocommerce-shipping-totals > th:first-child, .shop_table tr.shipping > th').hide();

        // Set colspan on td to span full width
        $('tr.woocommerce-shipping-totals > td, .shop_table tr.shipping > td').attr('colspan', '2');

        // Also handle dynamic updates
        $(document.body).on('updated_checkout updated_shipping_method', function () {
            $('tr.woocommerce-shipping-totals > th:first-child').hide();
            $('tr.woocommerce-shipping-totals > td').attr('colspan', '2');
        });
    }

    // Run on page load
    hideShippingTableHeader();
});