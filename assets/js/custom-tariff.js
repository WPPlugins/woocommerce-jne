jQuery(function($) {
    'use strict';

    // Custom Tariff Handler
    const CustomTariff = {
        editingRow: null,
        
        init: function() {
            this.bindEvents();
            this.initializeTable();
        },

        bindEvents: function() {
            // Add new tariff button
            $(document).on('click', '#add-new-tariff', this.addNewRow.bind(this));
            
            // Edit tariff button
            $(document).on('click', '.edit-tariff', this.editRow.bind(this));
            
            // Save tariff button
            $(document).on('click', '.save-tariff', this.saveTariff.bind(this));
            
            // Cancel edit button
            $(document).on('click', '.cancel-edit', this.cancelEdit.bind(this));
            
            // Delete tariff button
            $(document).on('click', '.delete-tariff', this.deleteTariff.bind(this));
            
            // Toggle status button
            $(document).on('click', '.toggle-status', this.toggleStatus.bind(this));
            
            // Add shipping service
            $(document).on('click', '.add-shipping-service', this.addShippingService.bind(this));
            
            // Remove shipping service
            $(document).on('click', '.remove-shipping-service', this.removeShippingService.bind(this));
            
            // Province change handler
            $(document).on('change', '.tariff-province', this.onProvinceChange.bind(this));
            
            // City change handler
            $(document).on('change', '.tariff-city', this.onCityChange.bind(this));
        },

        initializeTable: function() {
            // Initialize any existing rows
            $('.tariff-row').each(function() {
                $(this).data('original-html', $(this).html());
            });
        },

        addNewRow: function(e) {
            e.preventDefault();
            
            if (this.editingRow) {
                alert('Silakan selesaikan pengeditan saat ini terlebih dahulu.');
                return;
            }

            const $tbody = $('#tariff-table tbody');
            const newRowHtml = this.getEditRowHtml({
                id: 0,
                name: '',
                province: '',
                city: '',
                district: [],
                shipping_cost: [{ name: '', cost: '' }],
                weight_multiplier: 0,
                status: 1
            });

            const $newRow = $('<tr class="tariff-row editing-row">').html(newRowHtml);
            
            // Check if empty state row exists
            if ($tbody.find('.empty-state').length) {
                $tbody.html('');
            }
            
            $tbody.prepend($newRow);
            this.editingRow = $newRow;
            
            // Initialize Select2 for the new row
            this.initializeSelect2($newRow);
        },

        editRow: function(e) {
            e.preventDefault();
            
            if (this.editingRow) {
                alert('Silakan selesaikan pengeditan saat ini terlebih dahulu.');
                return;
            }

            const $button = $(e.currentTarget);
            const tariffId = $button.data('id');
            const $row = $button.closest('tr');
            
            this.editingRow = $row;
            $row.addClass('editing-row');
            
            // Get tariff data
            this.getTariffData(tariffId, function(data) {
                const editHtml = this.getEditRowHtml(data);
                $row.data('original-html', $row.html());
                $row.html(editHtml);
                this.initializeSelect2($row);

                // Load cities if province is selected
                if (data.province) {
                    this.loadCities(data.province, $row, data.city);

                    // Load districts if city is selected
                    if (data.city) {
                        // Ensure district is array and wait a bit for city to load
                        const districts = Array.isArray(data.district) ? data.district : (data.district ? [data.district] : []);
                        setTimeout(() => {
                            this.loadDistricts(data.province, data.city, $row, districts);
                        }, 500);
                    }
                }

                // Load existing products into Select2
                if (data.products && data.products.length > 0) {
                    const $productSelect = $row.find('.tariff-products');
                    data.products.forEach(function(product) {
                        const option = new Option(product.text || product.name, product.id, true, true);
                        $productSelect.append(option);
                    });
                    $productSelect.trigger('change');
                }
            }.bind(this));
        },

        getEditRowHtml: function(data) {
            const provinces = this.getProvinceOptions(data.province);
            let servicesHtml = '';

            if (data.shipping_cost && data.shipping_cost.length > 0) {
                data.shipping_cost.forEach(function(service, index) {
                    servicesHtml += this.getServiceRowHtml(service, index > 0);
                }.bind(this));
            } else {
                servicesHtml = this.getServiceRowHtml({ name: '', cost: '' }, false);
            }

            return `
                <td>
                    <input type="hidden" class="tariff-id" value="${data.id || 0}">
                    <input type="hidden" class="tariff-name" value="${data.name || 'Tarif ' + new Date().getTime()}">
                    <input type="hidden" class="tariff-status" value="${data.status || 1}">
                    <div class="location-edit">
                        <div class="form-group">
                            <label>Provinsi:</label>
                            <select class="tariff-province form-control">
                                <option value="">Semua Provinsi</option>
                                ${provinces}
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kota:</label>
                            <select class="tariff-city form-control">
                                <option value="">Semua Kota</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kecamatan:</label>
                            <select class="tariff-district form-control" multiple>
                                <option value="">Semua Kecamatan</option>
                            </select>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="form-group" style="margin-bottom: 10px;">
                        <label>Produk:</label>
                        <select class="tariff-products form-control" multiple></select>
                        <small class="help-text" style="color: #666; font-size: 11px;">Kosongkan untuk semua produk</small>
                    </div>
                </td>
                <td>
                    <div class="weight-multiplier-wrapper" style="margin-bottom: 10px;">
                        <label style="display: flex; align-items: center; gap: 5px;">
                            <input type="checkbox" class="weight-multiplier-checkbox" ${data.weight_multiplier == 1 ? 'checked' : ''}>
                            <span>Hitung per Kilogram (harga × berat)</span>
                        </label>
                        <small class="help-text" style="color: #666; font-size: 11px;">Jika produk dipilih, berat dihitung dari produk tersebut saja</small>
                    </div>
                    <div class="shipping-services">
                        ${servicesHtml}
                    </div>
                    <button type="button" class="aw-button aw-button-small add-shipping-service">
                        <span class="dashicons dashicons-plus-alt"></span> Tambah Layanan
                    </button>
                </td>
                <td>
                    <button type="button" class="aw-button aw-button-primary save-tariff">
                        <span class="dashicons dashicons-saved"></span>
                    </button>
                    <button type="button" class="aw-button aw-button-secondary cancel-edit">
                        <span class="dashicons dashicons-no"></span>
                    </button>
                </td>
            `;
        },

        getServiceRowHtml: function(service, showRemove) {
            // Use empty string only if cost is undefined/null, but show 0 if it's actually 0
            const costValue = (service.cost !== undefined && service.cost !== null && service.cost !== '') ? service.cost : '';
            return `
                <div class="service-row">
                    <input type="text" class="service-name" placeholder="Nama Layanan" value="${service.name || ''}" required>
                    <input type="number" class="service-cost" placeholder="0" title="Biaya (kosongkan = 0 / Gratis)" value="${costValue}" min="0">
                    ${showRemove ? '<button type="button" class="aw-button aw-button-icon aw-button-small aw-button-danger remove-shipping-service" title="Hapus Layanan"><span class="dashicons dashicons-trash"></span></button>' : ''}
                </div>
            `;
        },

        getProvinceOptions: function(selectedProvince) {
            // Get provinces from WooCommerce data if available
            if (typeof window.awCustomTariff !== 'undefined' && window.awCustomTariff.provinces) {
                let options = '';
                for (let code in window.awCustomTariff.provinces) {
                    const provinceName = window.awCustomTariff.provinces[code];
                    const isSelected = selectedProvince && provinceName === selectedProvince ? 'selected' : '';
                    options += `<option value="${provinceName}" ${isSelected}>${provinceName}</option>`;
                }
                return options;
            }
            return '';
        },

        initializeSelect2: function($row) {
            // Initialize province select2
            $row.find('.tariff-province').select2({
                placeholder: 'Pilih Provinsi atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%'
            });

            // Initialize city select2 with AJAX
            $row.find('.tariff-city').select2({
                placeholder: 'Pilih Kota atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%',
                minimumInputLength: 0
            });

            // Initialize district select2 with multiple selection
            $row.find('.tariff-district').select2({
                placeholder: 'Pilih Kecamatan atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%',
                multiple: true
            });

            // Initialize products select2 with AJAX search
            $row.find('.tariff-products').select2({
                placeholder: 'Cari dan pilih produk...',
                allowClear: true,
                width: '100%',
                multiple: true,
                minimumInputLength: 2,
                ajax: {
                    url: ajaxurl,
                    dataType: 'json',
                    delay: 300,
                    data: function(params) {
                        return {
                            action: 'agenwebsite_shipping_search_products',
                            term: params.term,
                            nonce: window.awCustomTariff.nonce
                        };
                    },
                    processResults: function(response) {
                        return {
                            results: response.success ? response.data : []
                        };
                    },
                    cache: true
                }
            });
        },

        onProvinceChange: function(e) {
            const $select = $(e.currentTarget);
            const $row = $select.closest('tr');
            const province = $select.val();
            
            // Reset city and district
            $row.find('.tariff-city').html('<option value="">Semua Kota</option>').trigger('change');
            $row.find('.tariff-district').html('<option value="">Semua Kecamatan</option>').trigger('change');
            
            if (province) {
                this.loadCities(province, $row);
            }
        },

        onCityChange: function(e) {
            const $select = $(e.currentTarget);
            const $row = $select.closest('tr');
            const city = $select.val();
            const province = $row.find('.tariff-province').val();
            
            // Reset district
            $row.find('.tariff-district').html('<option value="">Semua Kecamatan</option>').trigger('change');
            
            if (city && province) {
                this.loadDistricts(province, city, $row);
            }
        },

        loadCities: function(province, $row, selectedCity) {
            const $citySelect = $row.find('.tariff-city');
            
            $citySelect.prop('disabled', true);
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_get_cities',
                    province: province,
                    nonce: window.awCustomTariff.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        let options = '<option value="">Semua Kota</option>';
                        response.data.forEach(function(item) {
                            const isSelected = selectedCity && item.city === selectedCity;
                            options += `<option value="${item.city}" ${isSelected ? 'selected' : ''}>${item.city}</option>`;
                        });
                        $citySelect.html(options).prop('disabled', false).trigger('change');
                    } else {
                        alert('Gagal memuat data kota: ' + response.message);
                        $citySelect.prop('disabled', false);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat memuat data kota');
                    $citySelect.prop('disabled', false);
                }
            });
        },

        loadDistricts: function(province, city, $row, selectedDistricts) {
            const $districtSelect = $row.find('.tariff-district');
            
            $districtSelect.prop('disabled', true);
            
            // Ensure selectedDistricts is an array
            if (selectedDistricts && !Array.isArray(selectedDistricts)) {
                selectedDistricts = [selectedDistricts];
            }
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_get_districts',
                    province: province,
                    city: city,
                    nonce: window.awCustomTariff.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        let options = '';
                        response.data.forEach(function(item) {
                            const isSelected = selectedDistricts && Array.isArray(selectedDistricts) && selectedDistricts.includes(item.district);
                            options += `<option value="${item.district}" ${isSelected ? 'selected' : ''}>${item.district}</option>`;
                        });
                        $districtSelect.html(options).prop('disabled', false);
                        
                        // Set selected values explicitly for Select2
                        if (selectedDistricts && selectedDistricts.length > 0) {
                            $districtSelect.val(selectedDistricts).trigger('change');
                        }
                    } else {
                        alert('Gagal memuat data kecamatan: ' + response.message);
                        $districtSelect.prop('disabled', false);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat memuat data kecamatan');
                    $districtSelect.prop('disabled', false);
                }
            });
        },

        addShippingService: function(e) {
            e.preventDefault();
            const $button = $(e.currentTarget);
            const $container = $button.siblings('.shipping-services');
            const newServiceHtml = this.getServiceRowHtml({ name: '', cost: '' }, true);
            $container.append(newServiceHtml);
        },

        removeShippingService: function(e) {
            e.preventDefault();
            const $button = $(e.currentTarget);
            $button.closest('.service-row').remove();
        },

        saveTariff: function(e) {
            e.preventDefault();

            const $button = $(e.currentTarget);
            const $row = $button.closest('tr');

            // Collect data
            const data = {
                tariff_id: $row.find('.tariff-id').val(),
                name: $row.find('.tariff-name').val() || 'Tarif ' + new Date().getTime(),
                province: $row.find('.tariff-province').val(),
                city: $row.find('.tariff-city').val(),
                district: $row.find('.tariff-district').val() || [],
                products: $row.find('.tariff-products').val() || [],
                status: $row.find('.tariff-status').val() || 1,
                weight_multiplier: $row.find('.weight-multiplier-checkbox').is(':checked') ? 1 : 0,
                shipping_cost: []
            };
            
            // Collect shipping services
            $row.find('.service-row').each(function() {
                const name = $.trim($(this).find('.service-name').val());
                const cost = parseFloat($(this).find('.service-cost').val());
                // An empty cost defaults to 0 (pickup in store, free delivery, etc.)
                if (name) {
                    data.shipping_cost.push({ name: name, cost: isNaN(cost) ? 0 : cost });
                }
            });
            
            // Validate
            if (!data.province) {
                data.province = '';  // Allow empty for "Semua Provinsi"
            }
            
            if (data.shipping_cost.length === 0) {
                alert('Minimal harus ada satu layanan pengiriman');
                return;
            }
            
            // Disable button and show loading
            $button.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span>');
            
            // Save via AJAX
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_save_custom_tariff',
                    ...data,
                    nonce: window.awCustomTariff.tariff_nonce
                },
                success: function(response) {
                    if (response.success) {
                        // Reload the page to show updated data
                        location.reload();
                    } else {
                        alert('Gagal menyimpan: ' + response.message);
                        $button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span>');
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat menyimpan tarif');
                    $button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span>');
                }
            });
        },

        cancelEdit: function(e) {
            e.preventDefault();
            
            if (!confirm('Batalkan perubahan?')) {
                return;
            }
            
            const $row = $(e.currentTarget).closest('tr');
            
            if ($row.data('original-html')) {
                // Restore original content
                $row.html($row.data('original-html'));
                $row.removeClass('editing-row');
            } else {
                // New row, just remove it
                $row.remove();
            }
            
            this.editingRow = null;
        },

        toggleStatus: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const tariffId = $button.data('id');
            const currentStatus = $button.data('status');
            const newStatus = currentStatus == 1 ? 0 : 1;
            
            $button.prop('disabled', true);
            
            // Update status via AJAX
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_save_custom_tariff',
                    tariff_id: tariffId,
                    status: newStatus,
                    nonce: window.awCustomTariff.tariff_nonce
                },
                success: function(response) {
                    if (response.success) {
                        // Update button appearance
                        $button.data('status', newStatus);
                        
                        if (newStatus == 1) {
                            $button.removeClass('aw-button-secondary').addClass('aw-button-success');
                            $button.html('<span class="dashicons dashicons-yes"></span>');
                        } else {
                            $button.removeClass('aw-button-success').addClass('aw-button-secondary');
                            $button.html('<span class="dashicons dashicons-no"></span>');
                        }
                    } else {
                        alert('Gagal mengubah status: ' + response.message);
                    }
                    $button.prop('disabled', false);
                },
                error: function() {
                    alert('Terjadi kesalahan saat mengubah status');
                    $button.prop('disabled', false);
                }
            });
        },

        deleteTariff: function(e) {
            e.preventDefault();
            
            if (!confirm('Apakah Anda yakin ingin menghapus tarif ini?')) {
                return;
            }
            
            const $button = $(e.currentTarget);
            const tariffId = $button.data('id');
            
            // Show loading state
            $button.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span>');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_delete_custom_tariff',
                    tariff_id: tariffId,
                    nonce: window.awCustomTariff.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $button.closest('tr').fadeOut(function() {
                            $(this).remove();
                            // Check if table is empty
                            if ($('#tariff-table tbody tr').length === 0) {
                                location.reload();
                            }
                        });
                    } else {
                        alert('Gagal menghapus: ' + response.message);
                        $button.prop('disabled', false).html('<span class="dashicons dashicons-trash"></span>');
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat menghapus tarif');
                    $button.prop('disabled', false).html('<span class="dashicons dashicons-trash"></span>');
                }
            });
        },

        getTariffData: function(tariffId, callback) {
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_get_custom_tariff',
                    tariff_id: tariffId,
                    nonce: window.awCustomTariff.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        callback(response.data);
                    } else {
                        alert('Gagal memuat data tarif');
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat memuat data tarif');
                }
            });
        }
    };

    // Initialize when document is ready
    if ($('#tariff-table').length) {
        CustomTariff.init();
    }
});