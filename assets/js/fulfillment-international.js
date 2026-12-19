/**
 * Input Resi Manual - orders shipped abroad (AWShipping_International_Resi).
 *
 * Generate Resi is domestic only; for an order whose shipping country is not
 * Indonesia the Resi column shows "Input Resi Manual" instead. This modal saves
 * the resi the merchant got at the JNE / POS counter. It never calls the AWB,
 * rates or pickup endpoints and never touches the balance.
 *
 * @package AgenWebsite Shipping
 */

/* global awFulfillmentIntl */

(function($) {
    'use strict';

    var cfg = window.awFulfillmentIntl || {};
    var t = cfg.i18n || {};
    var pattern = new RegExp(cfg.pattern || '^[A-Z0-9-]{5,40}$');

    var AWIntlResi = {
        orderId: null,
        $cell: null,
        currentResi: '',
        busy: false,

        init: function() {
            var self = this;

            $(document).on('click', '.aw-intl-resi-open', function(e) {
                e.preventDefault();
                self.open($(this));
            });

            $(document).on('click', '#aw-intl-resi-save', function(e) {
                e.preventDefault();
                self.save();
            });

            $(document).on('click', '#aw-intl-resi-remove', function(e) {
                e.preventDefault();
                self.remove();
            });

            // Resi is uppercase without spaces, like the courier prints it
            $(document).on('input', '#aw-intl-resi-number', function() {
                var value = this.value;
                var clean = self.normalize(value);
                if (clean !== value) {
                    this.value = clean;
                }
                self.clearError();
            });

            $(document).on('change', '#aw-intl-resi-courier', function() {
                self.clearError();
            });

            $(document).on('keydown', '#aw-intl-resi-number', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    self.save();
                }
            });
        },

        normalize: function(value) {
            return String(value || '').replace(/\s+/g, '').toUpperCase();
        },

        open: function($btn) {
            var $modal = $('#aw-intl-resi-modal');
            if (!$modal.length) {
                return;
            }

            this.orderId = $btn.data('order-id');
            this.$cell = $btn.closest('td');
            this.currentResi = String($btn.data('resi') || '');
            this.busy = false;

            var editing = this.currentResi !== '';
            var courier = String($btn.data('courier') || '');
            var method = String($btn.data('method') || '');

            $('#aw-intl-resi-title').text(editing ? t.title_edit : t.title_new);
            $('#aw-intl-resi-order').text('#' + ($btn.data('order-number') || this.orderId));
            $('#aw-intl-resi-country').text(String($btn.data('country') || '-'));
            $('#aw-intl-resi-method').text(method !== '' ? method : t.method_unknown);

            var $select = $('#aw-intl-resi-courier');
            $select.val($select.find('option[value="' + courier.replace(/"/g, '') + '"]').length ? courier : '');

            $('#aw-intl-resi-number').val(this.currentResi);
            $('#aw-intl-resi-remove').toggle(editing).prop('disabled', false).text(t.remove);
            $('#aw-intl-resi-save').prop('disabled', false).text(t.save);
            this.clearError();

            $modal.show();
            $('#aw-intl-resi-number').trigger('focus');
        },

        clearError: function() {
            $('#aw-intl-resi-error').hide().text('');
        },

        showError: function(message) {
            $('#aw-intl-resi-modal').show();
            $('#aw-intl-resi-error').text(message || t.connection_error).show();
        },

        setBusy: function(busy, $btn, label) {
            this.busy = busy;
            $('#aw-intl-resi-save, #aw-intl-resi-remove').prop('disabled', busy);
            if ($btn) {
                $btn.text(label);
            }
        },

        save: function() {
            if (this.busy || !this.orderId) {
                return;
            }

            var courier = $('#aw-intl-resi-courier').val();
            var resi = this.normalize($('#aw-intl-resi-number').val());
            $('#aw-intl-resi-number').val(resi);

            if (!courier) {
                this.showError(t.courier_required);
                $('#aw-intl-resi-courier').trigger('focus');
                return;
            }
            if (!pattern.test(resi)) {
                this.showError(t.resi_invalid);
                $('#aw-intl-resi-number').trigger('focus');
                return;
            }

            var $btn = $('#aw-intl-resi-save');
            this.clearError();
            this.setBusy(true, $btn, t.saving);

            this.post(cfg.save_action, { courier: courier, resi: resi }, $btn, t.save);
        },

        remove: function() {
            if (this.busy || !this.orderId || !this.currentResi) {
                return;
            }

            var question = String(t.remove_confirm || '').replace('%s', this.currentResi);
            if (!window.confirm(question)) {
                return;
            }

            var $btn = $('#aw-intl-resi-remove');
            this.clearError();
            this.setBusy(true, $btn, t.removing);

            this.post(cfg.remove_action, {}, $btn, t.remove);
        },

        post: function(action, extra, $btn, label) {
            var self = this;
            var orderId = this.orderId;
            var $cell = this.$cell;

            $.ajax({
                url: cfg.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: $.extend({
                    action: action,
                    nonce: cfg.nonce,
                    order_id: orderId
                }, extra)
            }).done(function(response) {
                if (!response || !response.success) {
                    self.setBusy(false, $btn, label);
                    self.showError(response && response.data && response.data.message);
                    if (response && response.data && response.data.field === 'courier') {
                        $('#aw-intl-resi-courier').trigger('focus');
                    } else if (response && response.data && response.data.field === 'resi') {
                        $('#aw-intl-resi-number').trigger('focus');
                    }
                    return;
                }

                var data = response.data || {};
                $('#aw-intl-resi-modal').hide();
                self.setBusy(false, $btn, label);

                if (!data.html || !$cell || !$cell.length) {
                    window.location.reload();
                    return;
                }
                $cell.html(data.html);

                // The order moved to / back from Shipped: reload so the Status
                // column follows too
                if (data.status_changed) {
                    setTimeout(function() {
                        window.location.reload();
                    }, 600);
                }
            }).fail(function() {
                self.setBusy(false, $btn, label);
                self.showError(t.connection_error);
            });
        }
    };

    $(function() {
        AWIntlResi.init();
    });

    window.AWIntlResi = AWIntlResi;

})(jQuery);
