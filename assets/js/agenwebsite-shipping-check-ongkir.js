jQuery(function ($) {
    if (typeof aw_shipping === 'undefined') {
        return false;
    }

    if ($('#agenwebsite_billing_city').is('select')) {
        $('#agenwebsite_billing_city').select2({
            width: '100%',
            placeholder: "Masukkan nama provinsi, kota atau kecamatan",
            minimumInputLength: 3,
            ajax: {
                url: `${aw_shipping.public_api_url}/v1/shipping/search`,
                type: 'POST',
                dataType: 'json',
                delay: 500,
                cache: true,
                data: function (params) {
                    return {
                        keyword: params.term,
                        _wpnonce: aw_shipping._wpnonce
                    };
                },
                processResults: function (response) {
                    var terms = [];
                    const data = response.data;
                    if (data) {
                        for (let line of data) {
                            const text = `${line.province}, ${line.city}, ${line.district}, ${line.subdistrict}, ${line.zipcode}`;
                            terms.push({
                                id: text,
                                text: text,
                                data: line
                            });
                        }
                    }
                    return {
                        results: terms
                    };
                }
            }
        });

        // The tab was rendered while the store was on PRO, but the store is on Free now
        // (for example its PRO key expired and this very request switched it to Free).
        var removeCekOngkirTab = function () {
            var $title = $('#tab-title-cekongkir, li.cekongkir_tab');
            var wasActive = $title.hasClass('active');
            $title.remove();
            $('#tab-cekongkir').remove();
            $('#agenwebsite_shipping_check_ongkir_tab').remove();
            if (wasActive) {
                $('.wc-tabs li:first-child a, ul.tabs li:first-child a').first().trigger('click');
            }
        };

        $('#agenwebsite_billing_city').change(function () {
            $('.agenwebsite_shipping_check_ongkir_tab').addClass('agenwebsite_shipping_check_ongkir_tab_loader');
            $.ajax({
                url: aw_shipping.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'agenwebsite_shipping_checkongkir_get_harga',
                    _wpnonce: aw_shipping._wpnonce,
                    city: $('#agenwebsite_billing_city').val(),
                    weight: $('#agenwebsite_weight').val(),
                },
                success: function (response) {
                    $('#agenwebsite_shipping_check_ongkir_tab_result').html(response.html).show();

                    $('.agenwebsite_shipping_check_ongkir_tab').removeClass('agenwebsite_shipping_check_ongkir_tab_loader');
                },
                error: function (xhr) {
                    $('.agenwebsite_shipping_check_ongkir_tab').removeClass('agenwebsite_shipping_check_ongkir_tab_loader');
                    var body = xhr && xhr.responseJSON;
                    if (body && body.data && body.data.locked) {
                        removeCekOngkirTab();
                    }
                }
            })
        });
    }
});