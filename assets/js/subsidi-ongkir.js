/**
 * AgenWebsite Shipping - Subsidy Handler
 * 
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.2
 */

jQuery(function($) {
    'use strict';

    // Shipping Subsidy Handler
    const ShippingSubsidy = {
        editingRow: null,
        
        init: function() {
            this.bindEvents();
            this.initializeTable();
        },

        bindEvents: function() {
            // Add new subsidy button
            $(document).on('click', '#add-new-subsidy', this.addNewRow.bind(this));
            
            // Edit subsidy button
            $(document).on('click', '.edit-subsidy', this.editRow.bind(this));
            
            // Save subsidy button
            $(document).on('click', '.save-subsidy', this.saveSubsidy.bind(this));
            
            // Cancel edit button
            $(document).on('click', '.cancel-edit', this.cancelEdit.bind(this));
            
            // Delete subsidy button - handled by form submission in HTML
            
            // Toggle status button
            $(document).on('click', '.toggle-status', this.toggleStatus.bind(this));
            
            // Province change handler
            $(document).on('change', '.subsidy-province', this.onProvinceChange.bind(this));
            
            // City change handler
            $(document).on('change', '.subsidy-city', this.onCityChange.bind(this));

            // Free Ongkir toggle handler
            $(document).on('change', '.subsidy-free-shipping', this.toggleFreeShipping.bind(this));
        },

        initializeTable: function() {
            // Initialize any existing rows
            $('.subsidy-row').each(function() {
                $(this).data('original-html', $(this).html());
            });
        },

        addNewRow: function(e) {
            e.preventDefault();
            
            if (this.editingRow) {
                alert('Silakan selesaikan pengeditan saat ini terlebih dahulu.');
                return;
            }

            const $tbody = $('#subsidy-table tbody');
            const newRowHtml = this.getEditRowHtml({
                id: 0,
                name: '',
                province: '',
                city: '',
                district: [],
                max_discount: '',
                status: 1
            });

            const $newRow = $('<tr class="subsidy-row editing-row">').html(newRowHtml);
            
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
            const subsidyId = $button.data('id');
            const $row = $button.closest('tr');
            
            this.editingRow = $row;
            $row.addClass('editing-row');
            
            // Get subsidy data
            this.getSubsidyData(subsidyId, function(data) {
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
                    const $productSelect = $row.find('.subsidy-products');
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
            const couriers = this.getCourierOptions(data.couriers);
            const isFree = parseInt(data.is_free_shipping, 10) === 1;
            // Handle max_discount being a number or string
            let maxDiscountValue = '';
            if (data.max_discount !== undefined && data.max_discount !== null) {
                maxDiscountValue = String(data.max_discount).split('.')[0];
            }
            // Handle min_order being a number or string (0 shown as empty)
            let minOrderValue = '';
            if (data.min_order !== undefined && data.min_order !== null && parseFloat(data.min_order) > 0) {
                minOrderValue = String(data.min_order).split('.')[0];
            }

            return `
                <td>
                    <input type="hidden" class="subsidy-id" value="${data.id || 0}">
                    <input type="hidden" class="subsidy-status" value="${data.status || 1}">
                    <div class="location-edit">
                        <div class="form-group">
                            <label>Nama Subsidi:</label>
                            <input type="text" class="subsidy-name form-control" placeholder="Contoh: Subsidi Jakarta" value="${data.name || ''}" required>
                        </div>
                        <div class="form-group">
                            <label>Provinsi:</label>
                            <select class="subsidy-province form-control">
                                <option value="">Semua Provinsi</option>
                                ${provinces}
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kota:</label>
                            <select class="subsidy-city form-control">
                                <option value="">Semua Kota</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kecamatan:</label>
                            <select class="subsidy-district form-control" multiple>
                                <option value="">Semua Kecamatan</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kurir:</label>
                            <select class="subsidy-couriers form-control" multiple>
                                ${couriers}
                            </select>
                            <small class="help-text" style="color: #666; font-size: 11px;">Kosongkan untuk semua kurir</small>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="form-group" style="margin-bottom: 10px;">
                        <label>Produk:</label>
                        <select class="subsidy-products form-control" multiple></select>
                        <small class="help-text" style="color: #666; font-size: 11px;">Kosongkan untuk semua produk</small>
                    </div>
                </td>
                <td>
                    <label class="aw-free-shipping-toggle">
                        <input type="checkbox" class="subsidy-free-shipping" ${isFree ? 'checked' : ''}>
                        Gratis Ongkir (subsidi penuh)
                    </label>
                    <div class="form-group subsidy-max-discount-group" ${isFree ? 'style="display:none;"' : ''}>
                        <label>Maksimal Diskon (Rp):</label>
                        <input type="number" class="subsidy-max-discount form-control" placeholder="Contoh: 15000" value="${maxDiscountValue}" min="0" step="1000">
                    </div>
                    <div class="form-group">
                        <label>Minimum Belanja (Rp):</label>
                        <input type="number" class="subsidy-min-order form-control" placeholder="Contoh: 100000" value="${minOrderValue}" min="0" step="1000">
                        <small class="help-text" style="color:#666;font-size:11px;">Kosongkan atau 0 = tanpa minimum</small>
                    </div>
                </td>
                <td>
                    <span class="status-badge status-active">Aktif</span>
                </td>
                <td>
                    <button type="button" class="aw-button aw-button-primary save-subsidy">
                        <span class="dashicons dashicons-saved"></span>
                    </button>
                    <button type="button" class="aw-button aw-button-secondary cancel-edit">
                        <span class="dashicons dashicons-no"></span>
                    </button>
                </td>
            `;
        },

        getProvinceOptions: function(selectedProvince) {
            // Get provinces from localized data if available
            if (typeof window.awSubsidiOngkir !== 'undefined' && window.awSubsidiOngkir.provinces) {
                let options = '';
                for (let code in window.awSubsidiOngkir.provinces) {
                    const provinceName = window.awSubsidiOngkir.provinces[code];
                    const isSelected = selectedProvince && provinceName === selectedProvince ? 'selected' : '';
                    options += `<option value="${provinceName}" ${isSelected}>${provinceName}</option>`;
                }
                return options;
            }
            return '';
        },

        getCourierOptions: function(selectedCouriers) {
            if (typeof window.awSubsidiOngkir === 'undefined' || !Array.isArray(window.awSubsidiOngkir.couriers)) {
                return '';
            }
            // Normalize selected couriers to an array of ids
            let selected = [];
            if (Array.isArray(selectedCouriers)) {
                selected = selectedCouriers;
            } else if (selectedCouriers) {
                selected = [selectedCouriers];
            }
            let options = '';
            window.awSubsidiOngkir.couriers.forEach(function(courier) {
                const isSelected = selected.indexOf(courier.id) !== -1 ? 'selected' : '';
                options += `<option value="${courier.id}" ${isSelected}>${courier.title}</option>`;
            });
            return options;
        },

        initializeSelect2: function($row) {
            // Initialize province select2
            $row.find('.subsidy-province').select2({
                placeholder: 'Pilih Provinsi atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%'
            });

            // Initialize city select2
            $row.find('.subsidy-city').select2({
                placeholder: 'Pilih Kota atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%',
                minimumInputLength: 0
            });

            // Initialize district select2 with multiple selection
            $row.find('.subsidy-district').select2({
                placeholder: 'Pilih Kecamatan atau biarkan kosong untuk semua',
                allowClear: true,
                width: '100%',
                multiple: true
            });

            // Initialize couriers select2 with multiple selection
            $row.find('.subsidy-couriers').select2({
                placeholder: 'Semua kurir',
                allowClear: true,
                width: '100%',
                multiple: true
            });

            // Initialize products select2 with AJAX search
            $row.find('.subsidy-products').select2({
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
                            nonce: window.awSubsidiOngkir.nonce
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
            $row.find('.subsidy-city').html('<option value="">Semua Kota</option>').trigger('change');
            $row.find('.subsidy-district').html('<option value="">Semua Kecamatan</option>').trigger('change');
            
            if (province) {
                this.loadCities(province, $row);
            }
        },

        onCityChange: function(e) {
            const $select = $(e.currentTarget);
            const $row = $select.closest('tr');
            const city = $select.val();
            const province = $row.find('.subsidy-province').val();
            
            // Reset district
            $row.find('.subsidy-district').html('<option value="">Semua Kecamatan</option>').trigger('change');
            
            if (city && province) {
                this.loadDistricts(province, city, $row);
            }
        },

        toggleFreeShipping: function(e) {
            const $checkbox = $(e.currentTarget);
            const $row = $checkbox.closest('tr');
            const $group = $row.find('.subsidy-max-discount-group');
            if ($checkbox.is(':checked')) {
                $group.hide();
            } else {
                $group.show();
            }
        },

        loadCities: function(province, $row, selectedCity) {
            const $citySelect = $row.find('.subsidy-city');
            
            $citySelect.prop('disabled', true);
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_get_cities',
                    province: province,
                    nonce: window.awSubsidiOngkir.nonce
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
            const $districtSelect = $row.find('.subsidy-district');
            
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
                    nonce: window.awSubsidiOngkir.nonce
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

        saveSubsidy: function(e) {
            e.preventDefault();

            const $button = $(e.currentTarget);
            const $row = $button.closest('tr');

            // Collect data
            const isFree = $row.find('.subsidy-free-shipping').is(':checked') ? 1 : 0;
            const data = {
                subsidy_id: $row.find('.subsidy-id').val(),
                name: $row.find('.subsidy-name').val(),
                province: $row.find('.subsidy-province').val(),
                city: $row.find('.subsidy-city').val(),
                district: $row.find('.subsidy-district').val() || [],
                products: $row.find('.subsidy-products').val() || [],
                couriers: $row.find('.subsidy-couriers').val() || [],
                is_free_shipping: isFree,
                max_discount: isFree ? 0 : (parseFloat($row.find('.subsidy-max-discount').val()) || 0),
                min_order: parseFloat($row.find('.subsidy-min-order').val()) || 0,
                status: $row.find('.subsidy-status').val() || 1
            };

            // Validate required fields
            if (!data.name.trim()) {
                alert('Nama subsidi harus diisi');
                $row.find('.subsidy-name').focus();
                return;
            }

            if (!isFree && data.max_discount <= 0) {
                alert('Maksimal diskon harus lebih dari 0 atau aktifkan Gratis Ongkir');
                $row.find('.subsidy-max-discount').focus();
                return;
            }
            
            // Disable button and show loading
            $button.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span>');
            
            // Save via AJAX
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_save_shipping_subsidy',
                    ...data,
                    nonce: window.awSubsidiOngkir.subsidy_nonce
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
                    alert('Terjadi kesalahan saat menyimpan subsidi');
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
                
                // Check if table is empty and show empty state
                if ($('#subsidy-table tbody tr').length === 0) {
                    $('#subsidy-table tbody').html(`
                        <tr class="empty-state">
                            <td colspan="5" style="text-align: center; padding: 20px;">
                                <p style="color: #666;">Belum ada subsidi ongkir. Klik tombol "Tambah Subsidi Baru" untuk membuat subsidy pertama Anda.</p>
                            </td>
                        </tr>
                    `);
                }
            }
            
            this.editingRow = null;
        },

        toggleStatus: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const subsidyId = $button.data('id');
            const currentStatus = $button.data('status');
            const newStatus = currentStatus == 1 ? 0 : 1;
            
            $button.prop('disabled', true);
            
            // Update status via AJAX
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_save_shipping_subsidy',
                    subsidy_id: subsidyId,
                    status: newStatus,
                    nonce: window.awSubsidiOngkir.subsidy_nonce
                },
                success: function(response) {
                    if (response.success) {
                        // Update button appearance
                        $button.data('status', newStatus);
                        
                        // Update status badge
                        const $statusBadge = $button.closest('tr').find('.status-badge');
                        
                        if (newStatus == 1) {
                            $button.removeClass('aw-button-secondary').addClass('aw-button-success');
                            $button.html('<span class="dashicons dashicons-yes"></span>');
                            $statusBadge.removeClass('status-inactive').addClass('status-active').text('Aktif');
                        } else {
                            $button.removeClass('aw-button-success').addClass('aw-button-secondary');
                            $button.html('<span class="dashicons dashicons-no"></span>');
                            $statusBadge.removeClass('status-active').addClass('status-inactive').text('Nonaktif');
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

        getSubsidyData: function(subsidyId, callback) {
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_get_shipping_subsidy',
                    subsidy_id: subsidyId,
                    nonce: window.awSubsidiOngkir.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        callback(response.data);
                    } else {
                        alert('Gagal memuat data subsidi: ' + response.message);
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan saat memuat data subsidi');
                }
            });
        }
    };

    // Initialize when document is ready
    if ($('#subsidy-table').length) {
        ShippingSubsidy.init();
    }
});