jQuery(function ($) {
    if (typeof aw_shipping === 'undefined') {
        return false;
    }

    $('#activation_button').on('click', function (e) {
        if (!confirm('Apakah kamu yakin untuk menonaktifkan license ini ?')) {
            return false;
        }
    });

    $('.wc_input_table.sortable tbody').sortable({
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
    $('.wc_input_table.sortable tbody input').on('click', function () {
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
    $('#agenwebsite_shipping_courier').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });
    $('#agenwebsite_shipping_courier_instant').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier_instant', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });
    $('#agenwebsite_shipping_courier_international').on('change', function () {
        updateServiceTableRows('#agenwebsite_shipping_courier_international', 'table.wc_input_table.sortable:eq(0)', 'courier');
    });
});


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