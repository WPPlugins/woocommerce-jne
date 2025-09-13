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
        createPopup: function() {
            if ($('#aw-city-popup-overlay').length) return;
            
            const popupHtml = `
                <div id="aw-city-popup-overlay" class="aw-city-popup-overlay">
                    <div class="aw-city-popup">
                        <div class="aw-city-popup-header">
                            <h3 class="aw-city-popup-title">Pilih Lokasi</h3>
                            <button type="button" class="aw-city-popup-close">&times;</button>
                            <input type="text" class="aw-city-search-input" placeholder="Ketik nama kota atau kecamatan..." autocomplete="off">
                        </div>
                        <div class="aw-city-popup-body">
                            <ul class="aw-city-results"></ul>
                        </div>
                    </div>
                </div>
            `;
            
            $('body').append(popupHtml);
            this.bindEvents();
        },

        // Bind popup events
        bindEvents: function() {
            const self = this;
            
            // Close popup on overlay click
            $(document).on('click', '#aw-city-popup-overlay', function(e) {
                if (e.target === this) {
                    self.closePopup();
                }
            });
            
            // Close popup on close button click
            $(document).on('click', '.aw-city-popup-close', function() {
                self.closePopup();
            });
            
            // Close popup on ESC key
            $(document).on('keydown', function(e) {
                if (e.keyCode === 27 && $('#aw-city-popup-overlay').hasClass('show')) {
                    self.closePopup();
                }
            });
            
            // Search input handler
            $(document).on('input', '.aw-city-search-input', function() {
                const keyword = $(this).val().trim();
                if (keyword.length >= 3) {
                    clearTimeout(self.searchTimeout);
                    self.searchTimeout = setTimeout(function() {
                        self.searchLocations(keyword);
                    }, 500);
                } else {
                    self.clearResults();
                }
            });
            
            // Result item click handler
            $(document).on('click', '.aw-city-result-item', function() {
                const data = $(this).data('location');
                self.selectLocation(data);
            });
        },

        // Show popup
        showPopup: function(fieldId) {
            this.currentField = fieldId;
            this.createPopup();
            
            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            const title = enableProvinceFilter ? 'Pilih Kota / Kecamatan' : 'Pilih Provinsi / Kota / Kecamatan';
            const placeholder = enableProvinceFilter ? 'Ketik nama kota atau kecamatan...' : 'Ketik nama provinsi, kota atau kecamatan...';
            
            $('.aw-city-popup-title').text(title);
            $('.aw-city-search-input').attr('placeholder', placeholder).val('').focus();
            
            $('#aw-city-popup-overlay').addClass('show');
            this.clearResults();
        },

        // Close popup
        closePopup: function() {
            $('#aw-city-popup-overlay').removeClass('show');
            this.currentField = null;
            clearTimeout(this.searchTimeout);
        },

        // Search locations via API
        searchLocations: function(keyword) {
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
                success: function(response) {
                    self.isLoading = false;
                    self.displayResults(response.data || []);
                },
                error: function() {
                    self.isLoading = false;
                    self.showError('Terjadi kesalahan saat mencari lokasi. Silakan coba lagi.');
                }
            });
        },

        // Show loading state
        showLoading: function() {
            const loadingHtml = `
                <li class="aw-city-loading">
                    <div class="aw-city-loading-spinner"></div>
                    Mencari lokasi...
                </li>
            `;
            $('.aw-city-results').html(loadingHtml);
        },

        // Show error message
        showError: function(message) {
            const errorHtml = `
                <li class="aw-city-no-results">
                    ${message}
                </li>
            `;
            $('.aw-city-results').html(errorHtml);
        },

        // Display search results
        displayResults: function(data) {
            if (!data || data.length === 0) {
                const noResultsHtml = `
                    <li class="aw-city-no-results">
                        Tidak ada hasil yang ditemukan. Coba dengan kata kunci lain.
                    </li>
                `;
                $('.aw-city-results').html(noResultsHtml);
                return;
            }
            
            const enableProvinceFilter = aw_shipping.enable_province_filter === 'yes';
            let resultsHtml = '';
            
            data.forEach(function(item) {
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
        clearResults: function() {
            $('.aw-city-results').empty();
        },

        // Select location and populate fields
        selectLocation: function(data) {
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
                $('#agenwebsite_billing_city').on('change', function() {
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
                $('#agenwebsite_shipping_city').on('change', function() {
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
    $(document).on('click focus', '#agenwebsite_billing_city.aw-city-input-trigger', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if (aw_shipping.enable_city_popup === 'yes') {
            awCityPopup.showPopup('agenwebsite_billing_city');
        }
    });
    
    $(document).on('click focus', '#agenwebsite_shipping_city.aw-city-input-trigger', function(e) {
        e.preventDefault();
        e.stopPropagation();
        if (aw_shipping.enable_city_popup === 'yes') {
            awCityPopup.showPopup('agenwebsite_shipping_city');
        }
    });
    
    // Also handle clicks on the field wrapper for better UX
    $(document).on('click', '#agenwebsite_billing_city_field', function(e) {
        if (aw_shipping.enable_city_popup === 'yes' && $('#agenwebsite_billing_city').hasClass('aw-city-input-trigger')) {
            e.preventDefault();
            e.stopPropagation();
            awCityPopup.showPopup('agenwebsite_billing_city');
        }
    });
    
    $(document).on('click', '#agenwebsite_shipping_city_field', function(e) {
        if (aw_shipping.enable_city_popup === 'yes' && $('#agenwebsite_shipping_city').hasClass('aw-city-input-trigger')) {
            e.preventDefault();
            e.stopPropagation();
            awCityPopup.showPopup('agenwebsite_shipping_city');
        }
    });
    
    // Add event listener for province change when province filter is enabled
    if (aw_shipping.enable_province_filter === 'yes') {
        $('#billing_state').on('change', function() {
            // Clear the city field when province changes
            $('#agenwebsite_billing_city').val(null).trigger('change');
        });
        
        $('#shipping_state').on('change', function() {
            // Clear the city field when province changes
            $('#agenwebsite_shipping_city').val(null).trigger('change');
        });
    }
    
    // Insurance Module - Handle dynamic insurance selection in cart
    var awInsurance = {
        init: function() {
            // Handle insurance checkbox changes on cart page
            $(document).on('change', '.aw-cart-insurance-checkbox', function() {
                var $checkbox = $(this);
                var cartItemKey = $checkbox.data('cart-item-key');
                var isChecked = $checkbox.is(':checked');
                
                // Show loading state
                $checkbox.prop('disabled', true);
                var $row = $checkbox.closest('tr');
                $row.css('opacity', '0.5');
                
                // Send AJAX request to update insurance
                $.ajax({
                    url: aw_shipping.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'aw_insurance_update',
                        cart_item_key: cartItemKey,
                        insurance_selected: isChecked,
                        nonce: aw_shipping.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            // Reload cart totals
                            $(document.body).trigger('wc_update_cart');
                            
                            // Visual feedback
                            if (isChecked) {
                                $checkbox.closest('.aw-insurance-option').addClass('insurance-active');
                            } else {
                                $checkbox.closest('.aw-insurance-option').removeClass('insurance-active');
                            }
                        } else {
                            // Revert checkbox state on error
                            $checkbox.prop('checked', !isChecked);
                            alert('Gagal memperbarui asuransi. Silakan coba lagi.');
                        }
                    },
                    error: function() {
                        // Revert checkbox state on error
                        $checkbox.prop('checked', !isChecked);
                        alert('Terjadi kesalahan. Silakan coba lagi.');
                    },
                    complete: function() {
                        // Re-enable checkbox
                        $checkbox.prop('disabled', false);
                        $row.css('opacity', '1');
                    }
                });
            });
            
            // Add visual styling for insurance options
            this.styleInsuranceOptions();
        },
        
        styleInsuranceOptions: function() {
            // Add CSS for insurance checkboxes in cart
            if (!$('#aw-insurance-styles').length) {
                var styles = `
                    <style id="aw-insurance-styles">
                        .aw-insurance-option {
                            padding: 10px;
                            border: 1px solid #ddd;
                            border-radius: 4px;
                            margin: 5px 0;
                            transition: all 0.3s ease;
                        }
                        .aw-insurance-option.insurance-active {
                            background: #e8f5e9;
                            border-color: #4caf50;
                        }
                        .aw-cart-insurance-checkbox {
                            margin-right: 8px;
                        }
                        .aw-insurance-label {
                            cursor: pointer;
                            font-weight: 500;
                        }
                        .aw-insurance-price {
                            color: #4caf50;
                            font-weight: bold;
                            margin-left: 5px;
                        }
                    </style>
                `;
                $('head').append(styles);
            }
        }
    };
    
    // Initialize insurance module
    awInsurance.init();
});