/**
 * AgenWebsite Shipping - Pengiriman Massal (bulk Generate Resi)
 *
 * Flow: tick orders in the list -> review (every order quoted in parallel and
 * matched against the customer's checkout courier/price, each with its own pickup
 * date + time) -> balance check -> process (resi created a few at a time, with a
 * live balance-cut animation) -> result.
 *
 * Every request goes through the existing per-order fulfillment actions with
 * `aw_bulk=1` (see AWShipping_Fulfillment_Bulk). Requests are sent with this file's
 * own post() and NEVER through AWFulfillment.requestData(): companions listen to
 * `aw_fulfillment:request_data` with state from the single-order modal (e.g.
 * multi-warehouse's last picked warehouse), which must not leak into other orders.
 * Companions that need to add fields to bulk requests listen to
 * `aw_fulfillment:bulk_request_data [data, action, orderId]` instead.
 *
 * @package AgenWebsite Shipping
 */
(function($) {
    'use strict';

    if (typeof awFulfillmentBulk === 'undefined' || typeof awFulfillment === 'undefined') {
        return;
    }

    var cfg = awFulfillmentBulk;
    var t = cfg.i18n || {};
    // Integrators without a payment section (Everpro) bill the merchant themselves:
    // no AgenWebsite balance, no admin fee, no eligibility pre-check - same as the
    // single-order modal. COD is per order where the integrator supports it.
    // Read live from awFulfillment (not cached) so they always match the single modal.
    function features() {
        return awFulfillment.features || {};
    }

    function hasBalance() {
        return features().payment_section !== false;
    }

    function codToggle() {
        return !!features().cod_toggle;
    }

    function isEverpro() {
        return awFulfillment.integrator === 'everpro';
    }
    var HOUR = 3600000;
    var JAKARTA_OFFSET = 7 * HOUR;
    var PICKUP_CACHE_TTL = 5 * 60 * 1000;

    /* ------------------------------------------------------------------
     * Small helpers
     * ------------------------------------------------------------------ */

    // sprintf subset: %s and positional %1$s
    function fmt(str) {
        var args = Array.prototype.slice.call(arguments, 1);
        var i = 0;
        return String(str || '').replace(/%(\d+\$)?s/g, function(match, pos) {
            var value = pos ? args[parseInt(pos, 10) - 1] : args[i++];
            return value === undefined ? '' : value;
        });
    }

    function esc(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function num(value) {
        var n = parseFloat(value);
        return isFinite(n) ? n : 0;
    }

    function rupiah(value) {
        var n = Math.round(num(value));
        var digits = Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return (n < 0 ? '-' : '') + 'Rp ' + digits;
    }

    function digits(value) {
        var n = Math.round(num(value));
        return (n < 0 ? '-' : '') + Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function sleep(ms) {
        return new Promise(function(resolve) { setTimeout(resolve, ms); });
    }

    function pad2(n) {
        return (n < 10 ? '0' : '') + n;
    }

    // Wall-clock parts in Asia/Jakarta regardless of the browser's timezone
    function jakarta(ms) {
        var d = new Date(ms + JAKARTA_OFFSET);
        return { y: d.getUTCFullYear(), m: d.getUTCMonth(), d: d.getUTCDate(), dow: d.getUTCDay(), h: d.getUTCHours(), i: d.getUTCMinutes() };
    }

    function timeLabel(ms) {
        var p = jakarta(ms);
        return pad2(p.h) + ':' + pad2(p.i);
    }

    function dateKeyOf(ms) {
        var p = jakarta(ms);
        return p.y + '-' + pad2(p.m + 1) + '-' + pad2(p.d);
    }

    function dateLabel(dateKey, withRelative) {
        var ms = Date.parse(dateKey + 'T12:00:00+07:00');
        if (!isFinite(ms)) return dateKey;
        var p = jakarta(ms);
        var days = t.days || ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        var months = t.months || ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        var label = days[p.dow] + ', ' + p.d + ' ' + months[p.m];

        if (withRelative) {
            var today = dateKeyOf(Date.now());
            var tomorrow = dateKeyOf(Date.now() + 24 * HOUR);
            if (dateKey === today) return (t.today || 'Hari ini') + ' · ' + label;
            if (dateKey === tomorrow) return (t.tomorrow || 'Besok') + ' · ' + label;
        }
        return label;
    }

    // Parse "09:00 - 12:00" on a date as Jakarta time
    function parseRangePart(dateKey, range, index) {
        var parts = String(range || '').split('-');
        var hm = parts[index] ? parts[index].trim() : '';
        if (!/^\d{1,2}[:.]\d{2}$/.test(hm)) return NaN;
        var bits = hm.split(/[:.]/);
        return Date.parse(dateKey + 'T' + pad2(parseInt(bits[0], 10)) + ':' + bits[1] + ':00+07:00');
    }

    // Promise pool: run worker(item) with at most `limit` in flight
    function runPool(items, limit, worker) {
        return new Promise(function(resolve) {
            var index = 0;
            var active = 0;
            var finished = 0;

            if (!items.length) {
                resolve();
                return;
            }

            function next() {
                while (active < limit && index < items.length) {
                    launch(items[index++]);
                }
            }

            function launch(item) {
                active++;
                Promise.resolve()
                    .then(function() { return worker(item); })
                    .catch(function(err) {
                        if (window.console) console.error('[AW Pengiriman Massal]', err);
                    })
                    .then(function() {
                        active--;
                        finished++;
                        if (finished === items.length) {
                            resolve();
                        } else {
                            next();
                        }
                    });
            }

            next();
        });
    }

    /* ------------------------------------------------------------------
     * Bulk controller
     * ------------------------------------------------------------------ */

    var Bulk = {
        view: 'idle',            // idle | review | process | done
        rows: [],
        rowsById: {},
        shipmentType: 'PICKUP',
        quoteToken: 0,
        balance: null,
        balanceState: 'idle',    // idle | loading | ready | error
        balanceMessage: '',
        pickupCache: {},         // rate_code => { fetchedAt, slots[], isDefault, failed, logisticName, promise }
        processRows: [],
        processing: false,
        stopRequested: false,
        stopReason: '',
        walletShown: 0,
        walletTarget: 0,
        walletSpent: 0,
        walletAnim: null,
        statusTimer: null,
        tipTimer: null,
        statusIndex: 0,
        tipIndex: 0,

        init: function() {
            if (!$('#aw-bulk-modal').length || !this.isOrdersList()) return;

            this.injectButton();
            this.bindEvents();
            this.updateSelectedCount();

            if (cfg.dry_run) {
                $('#aw-bulk-dry-run').text(t.dry_run).prop('hidden', false);
            }
        },

        /**
         * Orders list only. PHP already gates the script to it
         * (is_orders_list_screen()); this is the fallback for pages that load it
         * anyway. `#the-list` alone is no proof: the order edit screen's Custom
         * Fields box and custom admin skins carry one too.
         */
        isOrdersList: function() {
            if (/[?&]action=(edit|new)(&|$)/.test(window.location.search)) return false;
            if ($('body').is('.post-php, .post-new-php') || $('form#order, form#post').length) return false;
            return $('.wp-list-table #the-list').length > 0;
        },

        /* ---------------- Entry button ---------------- */

        injectButton: function() {
            if ($('.aw-bulk-ship-trigger').length) return;

            var $button = $(
                '<button type="button" class="button button-primary aw-bulk-ship-trigger">' +
                    '<span class="aw-bulk-ship-trigger-label">' + esc(t.button) + '</span>' +
                    '<span class="aw-bulk-ship-trigger-count" hidden></span>' +
                '</button>'
            );

            var $wrap = $('#wpbody-content .wrap').first();
            var $end = $wrap.find('hr.wp-header-end').first();
            if ($end.length) {
                $end.before($button);
            } else if ($wrap.find('h1').length) {
                $wrap.find('h1').first().after($button);
            } else {
                $wrap.prepend($button);
            }

            // Sit on the same line as "Add order" whatever the WordPress version's
            // heading metrics are (the float starts at the top of the title row).
            var $add = $wrap.find('.page-title-action').first();
            if ($add.length && $add.is(':visible')) {
                var offset = Math.round($add[0].getBoundingClientRect().top - $button[0].getBoundingClientRect().top);
                if (offset > 0 && offset < 40) {
                    $button.css('margin-top', offset + 'px');
                }
            }
        },

        getSelectedIds: function() {
            var ids = [];
            $('#the-list .check-column input[type="checkbox"]:checked').each(function() {
                var id = parseInt($(this).val(), 10);
                if (id && ids.indexOf(id) === -1) ids.push(id);
            });
            return ids;
        },

        updateSelectedCount: function() {
            var count = this.getSelectedIds().length;
            var $count = $('.aw-bulk-ship-trigger-count');
            $count.text(count).prop('hidden', count === 0);
            $('.aw-bulk-ship-trigger').toggleClass('has-selection', count > 0);
        },

        /* ---------------- Events ---------------- */

        bindEvents: function() {
            var self = this;

            // Row + select-all checkboxes. Clicks inside .check-column never reach
            // document (fulfillment-orders.js stops them at the table), but change
            // events still bubble; select-all/shift-click set rows programmatically,
            // hence the deferred recount.
            $(document).on('change', '.wp-list-table .check-column input[type="checkbox"]', function() {
                setTimeout(function() { self.updateSelectedCount(); }, 0);
            });

            $(document).on('click', '.aw-bulk-ship-trigger', function(e) {
                e.preventDefault();
                self.onTriggerClick($(this));
            });

            // Our own dismiss buttons (also reached by the shared Escape handler)
            $(document).on('click', '[data-dismiss="aw-bulk-select-modal"], [data-bulk-overlay="aw-bulk-select-modal"]', function(e) {
                e.preventDefault();
                self.closeSelectModal();
            });

            $(document).on('click', '[data-dismiss="aw-bulk-modal"], [data-bulk-overlay="aw-bulk-modal"]', function(e) {
                e.preventDefault();
                self.requestClose();
            });

            // Review actions
            $(document).on('click', '#aw-bulk-list .aw-bulk-confirm', function() {
                self.confirmRow(self.rowFromEl(this));
            });
            $(document).on('click', '#aw-bulk-list .aw-bulk-exclude', function() {
                self.excludeRow(self.rowFromEl(this));
            });
            $(document).on('click', '#aw-bulk-list .aw-bulk-retry-row', function() {
                var row = self.rowFromEl(this);
                if (row) self.quoteRows([row], true);
            });
            $(document).on('change', '#aw-bulk-list .aw-bulk-service-select', function() {
                self.changeService(self.rowFromEl(this), $(this).val());
            });
            $(document).on('click', '#aw-bulk-confirm-all', function() {
                self.rows.forEach(function(row) {
                    if (self.isRed(row)) self.confirmRow(row, true);
                });
                self.refresh();
            });
            $(document).on('click', '#aw-bulk-exclude-all', function() {
                self.rows.forEach(function(row) {
                    if (self.isRed(row)) self.excludeRow(row, true);
                });
                self.refresh();
            });
            $(document).on('click', '#aw-bulk-restore', function() {
                self.restoreExcluded();
            });

            // Shipment type
            $(document).on('click', '.aw-bulk-shiptype-btn', function() {
                self.setShipmentType($(this).data('type'));
            });

            // Pickup date + time, per order
            $(document).on('change', '#aw-bulk-list .aw-bulk-pickup-date', function() {
                var row = self.rowFromEl(this);
                if (!row) return;
                var code = self.rateCode(row.rate);
                var date = $(this).val();
                var first = self.validSlots(code).filter(function(slot) { return slot.date === date; })[0];
                row.pickup = { code: code, date: date, startAt: first ? first.start_at : '' };
                self.renderRow(row);
                self.refresh();
            });
            $(document).on('change', '#aw-bulk-list .aw-bulk-pickup-time', function() {
                var row = self.rowFromEl(this);
                if (!row || !row.pickup) return;
                row.pickup.startAt = $(this).val();
                self.refresh();
            });
            $(document).on('click', '#aw-bulk-list .aw-bulk-pickup-retry', function() {
                var row = self.rowFromEl(this);
                if (row) self.reloadPickup(self.rateCode(row.rate));
            });

            // COD / Non-COD per order (integrators with a COD toggle)
            $(document).on('click', '#aw-bulk-list .aw-bulk-cod-toggle', function() {
                self.toggleCod(self.rowFromEl(this));
            });

            // Balance
            $(document).on('click', '#aw-bulk-refresh-balance, .aw-bulk-refresh-balance', function(e) {
                e.preventDefault();
                self.loadBalance();
            });
            $(document).on('click', '.aw-bulk-topup', function(e) {
                e.preventDefault();
                window.open(cfg.topup_url, '_blank');
            });

            // Footer
            $(document).on('click', '#aw-bulk-process-btn', function() {
                self.startProcess();
            });
            $(document).on('click', '#aw-bulk-retry-btn', function() {
                self.retryFailed();
            });
            $(document).on('click', '#aw-bulk-finish-btn', function() {
                self.finish();
            });
        },

        rowFromEl: function(el) {
            var id = parseInt($(el).closest('[data-id]').data('id'), 10);
            return this.rowsById[id] || null;
        },

        /* ---------------- Open / close ---------------- */

        onTriggerClick: function($button) {
            var self = this;
            var ids = this.getSelectedIds();

            if (!ids.length) {
                this.openSelectModal(t.select_title, t.select_text);
                return;
            }

            if (ids.length > cfg.max_orders) {
                this.openSelectModal(t.limit_title, fmt(t.limit_text, cfg.max_orders, ids.length));
                return;
            }

            // The single-order button skips this gate for integrators without a
            // payment section; so does bulk.
            if (!hasBalance()) {
                this.open(ids);
                return;
            }

            // Same store-level gate as the single-order button (shipper + store analysis)
            var $label = $button.find('.aw-bulk-ship-trigger-label');
            $button.prop('disabled', true).addClass('is-loading');
            $label.text(t.checking);

            this.post('aw_fulfillment_check_eligibility', { eligibility_action: 'create_shipment' }).then(function(res) {
                $button.prop('disabled', false).removeClass('is-loading');
                $label.text(t.button);

                if (!res.ok) {
                    self.showNotEligible((res.data && res.data.message) || t.connection_error, 'api_error');
                    return;
                }
                if (!res.data || !res.data.eligible) {
                    self.showNotEligible((res.data && res.data.message) || t.not_eligible, res.data && res.data.reason);
                    return;
                }

                self.open(ids);
            });
        },

        showNotEligible: function(message, reason) {
            if (window.AWFulfillment && typeof window.AWFulfillment.showEligibilityModal === 'function') {
                window.AWFulfillment.showEligibilityModal(message, reason);
            } else {
                this.openSelectModal(t.not_eligible, message);
            }
        },

        openSelectModal: function(title, text) {
            $('#aw-bulk-select-title').text(title);
            $('#aw-bulk-select-text').text(text);
            $('#aw-bulk-select-modal').show();
        },

        closeSelectModal: function() {
            $('#aw-bulk-select-modal').hide();
            // Point at the checkboxes the merchant has to tick
            var $cells = $('.wp-list-table .check-column');
            $cells.removeClass('aw-bulk-pulse');
            if ($cells[0]) void $cells[0].offsetWidth;
            $cells.addClass('aw-bulk-pulse');
            setTimeout(function() { $cells.removeClass('aw-bulk-pulse'); }, 1800);
        },

        open: function(ids) {
            this.resetBatch();
            this.shipmentType = awFulfillment.last_shipment_type === 'DROP' ? 'DROP' : 'PICKUP';

            var self = this;
            ids.forEach(function(id, index) {
                var row = self.newRow(id, index);
                self.rows.push(row);
                self.rowsById[id] = row;
            });

            this.setView('review');
            $('#aw-bulk-subtitle').text(fmt(t.orders_selected, ids.length));
            this.renderShipmentType();
            this.renderList();
            this.refresh();
            $('#aw-bulk-modal').show();

            $('#aw-bulk-balance-title').text(hasBalance() ? t.balance_title : t.cost_summary);
            $('#aw-bulk-refresh-balance').prop('hidden', !hasBalance());
            if (hasBalance()) {
                this.loadBalance();
            } else {
                this.balanceState = 'none';
            }
            this.quoteRows(this.rows, false);
        },

        resetBatch: function() {
            this.quoteToken++;
            this.rows = [];
            this.rowsById = {};
            this.processRows = [];
            this.stopRequested = false;
            this.stopReason = '';
            this.walletSpent = 0;
            $('#aw-bulk-list').empty();
            $('#aw-bulk-process-list').empty();
            $('#aw-bulk-done').prop('hidden', true).empty();
        },

        newRow: function(id, index) {
            return {
                id: id,
                seq: index,
                status: 'loading',     // loading | ready | blocked | error
                message: '',
                preview: null,
                bulk: null,
                insurance: false,
                rates: [],
                rate: null,
                confirmed: false,
                confirmedCost: null,
                excluded: false,
                reasons: [],
                notes: [],
                pickup: null,          // { code, date, startAt }
                pickupLoading: false,
                isCod: false,
                evaluation: '',
                saving: 0,
                // processing
                pState: '',
                pMessage: '',
                airwaybill: '',
                deducted: 0,
                requoted: false
            };
        },

        requestClose: function() {
            if (this.processing) return; // never mid-batch (Escape included)

            if (this.view === 'done') {
                this.finish();
                return;
            }

            this.quoteToken++;
            this.view = 'idle';
            $('#aw-bulk-modal').hide();
        },

        finish: function() {
            window.location.reload();
        },

        setView: function(view) {
            this.view = view;
            var $modal = $('#aw-bulk-modal');
            $modal.attr('data-view', view);

            var panel = (view === 'done') ? 'process' : view;
            $modal.find('.aw-bulk-view').each(function() {
                $(this).prop('hidden', $(this).data('view') !== panel);
            });

            var order = ['review', 'process', 'done'];
            var current = order.indexOf(view);
            $modal.find('.aw-bulk-steps li').each(function() {
                var idx = order.indexOf($(this).data('step'));
                $(this).toggleClass('is-active', idx === current).toggleClass('is-done', idx < current);
            });

            var reviewing = view === 'review';
            $('#aw-bulk-cancel-btn').prop('hidden', !reviewing);
            $('#aw-bulk-process-btn').prop('hidden', !reviewing);
            $('.aw-bulk-close').prop('hidden', view === 'process');
            $('#aw-bulk-retry-btn').prop('hidden', true);
            $('#aw-bulk-finish-btn').prop('hidden', view !== 'done');

            $('#aw-bulk-title').text(view === 'process' ? t.processing_title : t.button);

            // The review footer hint (blocker / ready) means nothing once processing starts
            if (view === 'process') {
                $('#aw-bulk-footer-info').removeClass('is-ready')
                    .html('<span class="dashicons dashicons-lock"></span>' + esc(t.processing_footer));
            } else if (view === 'done') {
                $('#aw-bulk-footer-info').removeClass('is-ready').empty();
            }
        },

        /* ---------------- AJAX ---------------- */

        /**
         * POST to admin-ajax. Always resolves (never rejects) with
         * { ok, data, http, network, textStatus }.
         */
        post: function(action, fields, timeout) {
            var data = $.extend({
                action: action,
                nonce: awFulfillment.nonce,
                aw_bulk: 1
            }, fields || {});

            $(document).trigger('aw_fulfillment:bulk_request_data', [data, action, data.order_id || null]);

            return new Promise(function(resolve) {
                $.ajax({
                    url: awFulfillment.ajax_url,
                    type: 'POST',
                    data: data,
                    dataType: 'json',
                    timeout: timeout || 90000
                }).done(function(res) {
                    resolve({
                        ok: !!(res && res.success),
                        data: (res && res.data) || {},
                        http: 200,
                        network: false
                    });
                }).fail(function(xhr, textStatus) {
                    var body = xhr && xhr.responseJSON;
                    resolve({
                        ok: false,
                        data: (body && body.data) || {},
                        http: xhr ? xhr.status : 0,
                        network: true,
                        textStatus: textStatus
                    });
                });
            });
        },

        loadBalance: function() {
            var self = this;
            this.balanceState = 'loading';
            this.renderBalance();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'aw_shipping_get_balance',
                    _wpnonce: awFulfillment.wallet_nonce
                }
            }).done(function(res) {
                if (res && res.success) {
                    self.balance = num(res.data.available_balance);
                    self.balanceState = 'ready';
                } else {
                    self.balanceState = 'error';
                    self.balanceMessage = (res && res.data && res.data.message) || t.balance_error;
                }
            }).fail(function() {
                self.balanceState = 'error';
                self.balanceMessage = t.connection_error;
            }).always(function() {
                self.refresh();
            });
        },

        /* ---------------- Quoting (parallel) ---------------- */

        quoteRows: function(rows, isRetry) {
            var self = this;
            var token = this.quoteToken;

            rows.forEach(function(row) {
                row.status = 'loading';
                row.message = '';
                if (isRetry) row.preview = null;
                self.renderRow(row);
            });
            this.refresh();

            return runPool(rows, cfg.quote_concurrency, function(row) {
                if (token !== self.quoteToken) return null; // modal closed / batch replaced
                return self.quoteRow(row, token);
            }).then(function() {
                if (token !== self.quoteToken) return;
                self.refresh();
            });
        },

        quoteRow: function(row, token) {
            var self = this;
            var previewStep = row.preview
                ? Promise.resolve({ ok: true, data: row.preview })
                : this.post('aw_fulfillment_get_order_preview', { order_id: row.id });

            return previewStep.then(function(res) {
                if (token !== self.quoteToken) return null;

                if (!res.ok) {
                    // A readable refusal (already has resi, waiting AWB...) blocks the
                    // order; a transport failure can be retried.
                    self.setRowStatus(row, res.network ? 'error' : 'blocked', (res.data && res.data.message) || t.connection_error);
                    return null;
                }

                row.preview = res.data;
                row.bulk = res.data.bulk || null;

                if (!row.bulk) {
                    self.setRowStatus(row, 'blocked', t.not_eligible);
                    return null;
                }
                if (row.bulk.status_flag === 'blocked') {
                    self.setRowStatus(row, 'blocked', row.bulk.block_reason);
                    return null;
                }

                // Insurance follows what the customer bought at checkout
                row.insurance = !!res.data.customer_insurance_paid && features().insurance_section !== false;

                // COD follows the order's payment method (only where the integrator
                // supports it); the merchant can flip it per row.
                if (!row.codTouched) {
                    row.isCod = codToggle() && !!row.bulk.is_cod;
                }

                return self.fetchRates(row).then(function(rates) {
                    if (token !== self.quoteToken || rates === null) return;
                    self.applyRates(row, rates);
                });
            });
        },

        /**
         * @return {Promise<Array|null>} rates, or null when the row was marked failed
         */
        fetchRates: function(row, retried) {
            var self = this;
            return this.post('aw_fulfillment_get_rates', {
                order_id: row.id,
                shipment_type: this.shipmentType,
                insurance: row.insurance ? 1 : 0,
                is_cod: row.isCod ? 1 : 0
            }).then(function(res) {
                if (!res.ok) {
                    var message = (res.data && res.data.message) || t.connection_error;

                    // Quotes are read-only: a courier-side timeout is retried once
                    // before bothering the merchant with a "Coba lagi" button.
                    if (!retried && (res.network || /timeout/i.test(message))) {
                        return sleep(1000).then(function() { return self.fetchRates(row, true); });
                    }

                    self.setRowStatus(row, 'error', message);
                    return null;
                }
                return Array.isArray(res.data.rates) ? res.data.rates : [];
            });
        },

        applyRates: function(row, rates) {
            var usable = rates.filter(function(rate) {
                return rate && (rate.rate_code || rate.service_code) && !rate.aw_is_instant;
            });

            if (!usable.length) {
                row.rates = [];
                row.rate = null;
                this.setRowStatus(row, 'blocked', t.no_rates);
                return;
            }

            var self = this;

            // The integrator may already rank rates (Everpro: match score, then
            // duration, price). Remember that order before sorting by price for the
            // dropdown, so bulk auto-picks what the single modal would.
            var serverOrder = [];
            usable.forEach(function(rate) { serverOrder.push(rate); });
            row.serverRanked = usable.some(function(rate) { return rate.match_score !== undefined; });
            row.serverOrder = serverOrder;

            usable.sort(function(a, b) {
                return self.rateCost(a) - self.rateCost(b);
            });
            row.rates = usable;

            // Keep the merchant's earlier choice (e.g. after a Pickup/Drop Off switch)
            var previousCode = row.rate ? this.rateCode(row.rate) : '';
            var previousCost = row.confirmed ? row.confirmedCost : null;
            var chosen = null;

            if (previousCode && row.manualCode === previousCode) {
                chosen = this.findRate(usable, previousCode);
            }
            if (!chosen) {
                chosen = this.bestRate(row.serverRanked ? row.serverOrder : usable, row.serverRanked);
            }

            row.rate = chosen;
            row.status = 'ready';
            row.message = '';
            this.evaluate(row);

            // A confirmation survives a re-quote only if nothing about it changed
            if (row.confirmed && !(previousCode === this.rateCode(chosen) && previousCost !== null && this.rateCost(chosen) <= previousCost)) {
                row.confirmed = false;
                row.confirmedCost = null;
            }

            this.ensureRowPickup(row);
            this.renderRow(row);
            this.refresh();
        },

        /**
         * Highest match score wins. Ties go to the cheapest rate, or keep the
         * integrator's own ranking when it sent one (serverRanked).
         */
        bestRate: function(rates, serverRanked) {
            var self = this;
            var indexed = rates.map(function(rate, index) { return { rate: rate, index: index }; });
            indexed.sort(function(a, b) {
                var scoreDiff = num(b.rate.aw_match_score) - num(a.rate.aw_match_score);
                if (scoreDiff !== 0) return scoreDiff;
                if (serverRanked) return a.index - b.index;
                return self.rateCost(a.rate) - self.rateCost(b.rate);
            });
            return indexed[0].rate;
        },

        findRate: function(rates, code) {
            for (var i = 0; i < rates.length; i++) {
                if (this.rateCode(rates[i]) === code) return rates[i];
            }
            return null;
        },

        rateCode: function(rate) {
            return rate ? String(rate.rate_code || rate.service_code || '').toUpperCase() : '';
        },

        rateCost: function(rate) {
            if (!rate) return 0;
            return num(rate.discounted_price || rate.price || rate.cost);
        },

        rateLabel: function(rate) {
            if (!rate) return '-';
            var courier = rate.logistic_name || rate.courier_name || rate.courier || '';
            var service = rate.rate_name || rate.service_name || rate.service || rate.rate_code || '';
            return $.trim(courier + ' ' + service) || '-';
        },

        rowCost: function(row) {
            return this.rateCost(row.rate);
        },

        rowInsurance: function(row) {
            return row.insurance && row.rate ? num(row.rate.insurance_price) : 0;
        },

        rowAdminFee: function(row) {
            // Integrators without a payment section never charge the admin fee
            return (hasBalance() && awFulfillment.is_free_license) ? Math.ceil(this.rowCost(row) * 0.1) : 0;
        },

        rowCodValue: function(row) {
            return row.isCod && row.preview ? num(row.preview.order_total_raw) : 0;
        },

        rowCashback: function(row) {
            return isEverpro() && row.rate ? num(row.rate.cashback) : 0;
        },

        toggleCod: function(row) {
            if (!row || !codToggle() || this.view !== 'review' || row.status !== 'ready') return;

            var self = this;
            var token = this.quoteToken;
            row.isCod = !row.isCod;
            row.codTouched = true;

            // COD is part of the quote (fees, signed_key): re-quote this order
            row.status = 'loading';
            this.renderRow(row);
            this.refresh();

            this.fetchRates(row).then(function(rates) {
                if (token !== self.quoteToken || rates === null) return;
                self.applyRates(row, rates);
            });
        },

        rowTotal: function(row) {
            return this.rowCost(row) + this.rowInsurance(row) + this.rowAdminFee(row);
        },

        /**
         * Green = the customer's courier + service, at or below the ongkir quoted at
         * checkout. Only another service or a higher price turns the row red (must be
         * confirmed or excluded). The order status is an info note, never a blocker.
         */
        evaluate: function(row) {
            var customer = (row.bulk && row.bulk.customer) || {};
            var cost = this.rowCost(row);
            var reference = num(customer.reference_price);
            var score = num(row.rate && row.rate.aw_match_score);
            var reasons = [];

            if (!customer.service_id && !customer.courier) {
                reasons.push({ type: 'service', text: t.service_unknown });
            } else if (score < 3) {
                reasons.push({
                    type: 'service',
                    text: fmt(t.service_changed, customer.label || customer.service_id, this.rateLabel(row.rate))
                });
            }

            if (reference > 0 && cost > reference + 0.5) {
                reasons.push({ type: 'price', text: fmt(t.more_expensive, rupiah(cost - reference)) });
            }

            // Unpaid-looking status (pending / on-hold): shown, but no confirmation
            var notes = [];
            if (row.bulk && row.bulk.status_flag === 'warn') {
                notes.push({ type: 'status', text: fmt(t.status_warn, row.bulk.wc_status_label) });
            }

            row.reasons = reasons;
            row.notes = notes;
            row.evaluation = reasons.length ? 'mismatch' : 'ok';
            row.saving = (reference > 0 && cost < reference) ? reference - cost : 0;
        },

        setRowStatus: function(row, status, message) {
            row.status = status;
            row.message = message || '';
            this.renderRow(row);
            this.refresh();
        },

        /* ---------------- Review actions ---------------- */

        isIncluded: function(row) {
            return row.status === 'ready' && !row.excluded;
        },

        isRed: function(row) {
            return this.isIncluded(row) && row.evaluation === 'mismatch' && !row.confirmed;
        },

        confirmRow: function(row, silent) {
            if (!row || !this.isIncluded(row)) return;
            row.confirmed = true;
            row.confirmedCost = this.rowCost(row);
            this.renderRow(row);
            if (!silent) this.refresh();
        },

        excludeRow: function(row, silent) {
            if (!row || row.excluded) return;
            row.excluded = true;

            var $row = $('#aw-bulk-row-' + row.id);
            $row.addClass('is-leaving');
            setTimeout(function() { $row.prop('hidden', true).removeClass('is-leaving'); }, 260);

            if (!silent) this.refresh();
        },

        restoreExcluded: function() {
            var self = this;
            this.rows.forEach(function(row) {
                if (row.excluded) {
                    row.excluded = false;
                    if (row.status === 'ready') self.ensureRowPickup(row);
                    self.renderRow(row);
                    $('#aw-bulk-row-' + row.id).prop('hidden', false);
                }
            });
            this.refresh();
        },

        changeService: function(row, code) {
            if (!row || !row.rates.length) return;
            var rate = this.findRate(row.rates, String(code || '').toUpperCase());
            if (!rate) return;

            row.rate = rate;
            row.manualCode = this.rateCode(rate);
            row.confirmed = false;
            row.confirmedCost = null;
            this.evaluate(row);
            this.ensureRowPickup(row);
            this.renderRow(row);
            this.refresh();
        },

        setShipmentType: function(type) {
            type = type === 'DROP' ? 'DROP' : 'PICKUP';
            if (type === this.shipmentType || this.view !== 'review') return;

            this.shipmentType = type;
            this.renderShipmentType();

            // shipment_type is part of the quote (and of its signed_key): re-quote
            // every order that got as far as rates. Preview results are reused.
            var rows = this.rows.filter(function(row) {
                return row.preview && (row.status === 'ready' || row.status === 'error' ||
                    (row.status === 'blocked' && row.bulk && row.bulk.status_flag !== 'blocked'));
            });

            this.quoteToken++;
            var token = this.quoteToken;
            var self = this;

            rows.forEach(function(row) {
                row.status = 'loading';
                self.renderRow(row);
            });
            this.refresh();

            runPool(rows, cfg.quote_concurrency, function(row) {
                if (token !== self.quoteToken) return null;
                return self.fetchRates(row).then(function(rates) {
                    if (token !== self.quoteToken || rates === null) return;
                    self.applyRates(row, rates);
                });
            }).then(function() {
                if (token !== self.quoteToken) return;
                self.refresh();
            });
        },

        /* ---------------- Rendering: review ---------------- */

        renderList: function() {
            var html = '';
            var self = this;
            this.rows.forEach(function(row) {
                html += '<div class="aw-bulk-row" id="aw-bulk-row-' + row.id + '" data-id="' + row.id + '">' + self.rowInner(row) + '</div>';
            });
            $('#aw-bulk-list').html(html);
            this.rows.forEach(function(row) { self.decorateRow(row); });
        },

        renderRow: function(row) {
            var $row = $('#aw-bulk-row-' + row.id);
            if (!$row.length) return;
            $row.html(this.rowInner(row));
            this.decorateRow(row);
        },

        decorateRow: function(row) {
            var state = this.rowState(row);
            $('#aw-bulk-row-' + row.id)
                .attr('class', 'aw-bulk-row is-' + state)
                .prop('hidden', !!row.excluded);
        },

        rowState: function(row) {
            if (row.status === 'loading') return 'loading';
            if (row.status === 'blocked') return 'blocked';
            if (row.status === 'error') return 'error';
            if (row.evaluation === 'mismatch') return row.confirmed ? 'confirmed' : 'mismatch';
            return 'ok';
        },

        rowInner: function(row) {
            var p = row.preview;
            var state = this.rowState(row);
            var icons = {
                loading: '<span class="aw-bulk-spin"></span>',
                ok: '<span class="dashicons dashicons-yes"></span>',
                mismatch: '<span class="dashicons dashicons-warning"></span>',
                confirmed: '<span class="dashicons dashicons-yes"></span>',
                blocked: '<span class="dashicons dashicons-minus"></span>',
                error: '<span class="dashicons dashicons-dismiss"></span>'
            };

            var head;
            if (p) {
                var receiver = p.receiver || {};
                var city = receiver.city || receiver.district || '';
                head = '<strong>#' + esc(p.order_number || row.id) + '</strong>' +
                    '<span class="aw-bulk-row-name">' + esc(receiver.name || '') + '</span>' +
                    (city ? '<span class="aw-bulk-row-city">' + esc(city) + '</span>' : '') +
                    '<span class="aw-bulk-row-meta">' + esc(p.items_count || 0) + ' ' + esc(t.items) + ' · ' +
                        esc(String(num(p.total_weight)).replace('.', ',')) + ' kg</span>' +
                    (row.insurance ? '<span class="aw-bulk-row-insured" title="' + esc(t.insured) + '"><span class="dashicons dashicons-shield"></span></span>' : '') +
                    this.codHtml(row, state) +
                    this.notesHtml(row);
            } else {
                head = '<strong>#' + esc(row.id) + '</strong>';
            }

            var body = '';
            if (state === 'loading') {
                body = '<div class="aw-bulk-row-skeleton"><span></span><span></span></div>' +
                    '<div class="aw-bulk-row-note">' + esc(t.loading_rates) + '</div>';
            } else if (state === 'blocked' || state === 'error') {
                body = '<div class="aw-bulk-row-note">' + esc(row.message) + '</div>';
                if (state === 'error') {
                    body += '<div class="aw-bulk-row-actions">' +
                        '<button type="button" class="aw-bulk-chip-btn aw-bulk-retry-row"><span class="dashicons dashicons-update"></span>' + esc(t.retry) + '</button>' +
                    '</div>';
                }
            } else {
                body = this.compareHtml(row) + this.reasonsHtml(row) + this.actionsHtml(row, state) + this.pickupHtml(row);
            }

            // Red rows carry their own Keluarkan button next to Konfirmasi
            var exclude = (state !== 'loading' && state !== 'mismatch')
                ? '<button type="button" class="aw-bulk-row-x aw-bulk-exclude" title="' + esc(t.exclude) + '" aria-label="' + esc(t.exclude) + '">&times;</button>'
                : '';

            return '<div class="aw-bulk-row-icon">' + icons[state] + '</div>' +
                '<div class="aw-bulk-row-main">' +
                    '<div class="aw-bulk-row-head">' + head + '</div>' +
                    body +
                '</div>' + exclude;
        },

        compareHtml: function(row) {
            var customer = (row.bulk && row.bulk.customer) || {};
            var cost = this.rowCost(row);
            var reference = num(customer.reference_price);
            var rate = row.rate || {};
            var logo = rate.logistic_logo_url
                ? '<img src="' + esc(rate.logistic_logo_url) + '" alt="" loading="lazy">'
                : '';

            var checkoutPrice = reference > 0 ? rupiah(reference) : '-';
            var subsidyNote = '';
            if (customer.has_subsidy) {
                subsidyNote = num(customer.paid_price) <= 0
                    ? '<span class="aw-bulk-cmp-sub">' + esc(t.free_shipping) + '</span>'
                    : '<span class="aw-bulk-cmp-sub">' + esc(rupiah(customer.paid_price)) + ' ' + esc(t.subsidy) + '</span>';
            }

            var priceClass = (reference > 0 && cost > reference + 0.5) ? ' is-up' : '';
            var saving = row.saving > 0 ? '<span class="aw-bulk-saving">' + esc(fmt(t.saving, rupiah(row.saving))) + '</span>' : '';
            var cashback = this.rowCashback(row);
            if (cashback > 0) {
                saving += '<span class="aw-bulk-cashback">' + esc(fmt(t.cashback, rupiah(cashback))) + '</span>';
            }

            return '<div class="aw-bulk-compare">' +
                '<span class="aw-bulk-cmp">' +
                    '<span class="aw-bulk-cmp-label">' + esc(t.checkout) + '</span>' +
                    '<span class="aw-bulk-cmp-service">' + esc(customer.label || '-') + '</span>' +
                    '<span class="aw-bulk-cmp-price">' + esc(checkoutPrice) + '</span>' + subsidyNote +
                '</span>' +
                '<span class="aw-bulk-cmp-arrow dashicons dashicons-arrow-right-alt"></span>' +
                '<span class="aw-bulk-cmp is-resi">' +
                    '<span class="aw-bulk-cmp-label">' + esc(t.resi) + '</span>' + logo +
                    '<span class="aw-bulk-cmp-service">' + esc(this.rateLabel(rate)) + '</span>' +
                    '<span class="aw-bulk-cmp-price' + priceClass + '">' + esc(rupiah(cost)) + '</span>' + saving +
                '</span>' +
            '</div>';
        },

        reasonsHtml: function(row) {
            if (!row.reasons.length) return '';
            var html = '<div class="aw-bulk-reasons">';
            row.reasons.forEach(function(reason) {
                html += '<span class="aw-bulk-reason is-' + esc(reason.type) + '">' + esc(reason.text) + '</span>';
            });
            return html + '</div>';
        },

        codHtml: function(row, state) {
            if (!codToggle() || !row.bulk) return '';
            var editable = state !== 'loading' && state !== 'blocked' && state !== 'error';
            var label = row.isCod ? t.cod : t.non_cod;
            var title = row.bulk.payment_method_title ? row.bulk.payment_method_title + ' - ' + t.cod_toggle_hint : t.cod_toggle_hint;
            if (!editable) {
                return row.isCod ? '<span class="aw-bulk-cod-toggle is-cod is-static">' + esc(label) + '</span>' : '';
            }
            return '<button type="button" class="aw-bulk-cod-toggle' + (row.isCod ? ' is-cod' : '') + '" title="' + esc(title) + '">' +
                '<span class="aw-bulk-cod-dot"></span>' + esc(label) + '</button>';
        },

        // Info chips (order status) ride on the header line to keep rows short
        notesHtml: function(row) {
            var html = '';
            (row.notes || []).forEach(function(note) {
                html += '<span class="aw-bulk-note is-' + esc(note.type) + '">' + esc(note.text) + '</span>';
            });
            return html;
        },

        actionsHtml: function(row, state) {
            if (state !== 'mismatch' && state !== 'confirmed') return '';

            var self = this;
            var currentCode = this.rateCode(row.rate);
            var options = '';
            row.rates.forEach(function(rate) {
                var code = self.rateCode(rate);
                options += '<option value="' + esc(code) + '"' + (code === currentCode ? ' selected' : '') + '>' +
                    esc(self.rateLabel(rate) + ' - ' + rupiah(self.rateCost(rate))) +
                    (num(rate.aw_match_score) >= 3 ? ' ★' : '') +
                '</option>';
            });

            var select = '<select class="aw-bulk-service-select" title="' + esc(t.change_service) + '" aria-label="' + esc(t.change_service) + '">' + options + '</select>';

            if (state === 'confirmed') {
                return '<div class="aw-bulk-row-actions">' + select +
                    '<span class="aw-bulk-confirmed-badge"><span class="dashicons dashicons-yes"></span>' + esc(t.confirmed) + '</span>' +
                '</div>';
            }

            return '<div class="aw-bulk-row-actions">' + select +
                '<button type="button" class="aw-bulk-chip-btn is-primary aw-bulk-confirm"><span class="dashicons dashicons-yes"></span>' + esc(t.confirm) + '</button>' +
                '<button type="button" class="aw-bulk-chip-btn is-danger aw-bulk-exclude">' + esc(t.exclude) + '</button>' +
            '</div>';
        },

        renderShipmentType: function() {
            var type = this.shipmentType;
            $('.aw-bulk-shiptype-btn').each(function() {
                var selected = $(this).data('type') === type;
                $(this).toggleClass('selected', selected).attr('aria-checked', selected ? 'true' : 'false');
            });
            $('#aw-bulk-shiptype-hint').text(type === 'PICKUP'
                ? fmt(t.pickup_hint, digits(cfg.pickup_lead_hours))
                : t.dropoff_info);
        },

        /* ---------------- Totals + footer ---------------- */

        totals: function() {
            var self = this;
            var totals = { count: 0, shipping: 0, insurance: 0, admin: 0, total: 0, ok: 0, red: 0, blocked: 0, loading: 0, excluded: 0, codCount: 0, codValue: 0, cashback: 0 };

            this.rows.forEach(function(row) {
                if (row.excluded) {
                    totals.excluded++;
                    return;
                }
                if (row.status === 'loading') {
                    totals.loading++;
                    return;
                }
                if (row.status !== 'ready') {
                    totals.blocked++;
                    return;
                }
                if (self.isRed(row)) {
                    totals.red++;
                } else {
                    totals.ok++;
                }
                totals.count++;
                totals.shipping += self.rowCost(row);
                totals.insurance += self.rowInsurance(row);
                totals.admin += self.rowAdminFee(row);
                totals.cashback += self.rowCashback(row);
                if (row.isCod) {
                    totals.codCount++;
                    totals.codValue += self.rowCodValue(row);
                }
            });

            totals.total = totals.shipping + totals.insurance + totals.admin;
            return totals;
        },

        /**
         * What still stands between the merchant and the Process button (null = ready).
         */
        blocker: function(totals) {
            if (totals.loading) return t.footer_loading;
            if (!totals.count) return t.empty_list;
            if (totals.red) return t.footer_review;
            if (hasBalance()) {
                if (this.balanceState !== 'ready') return this.balanceState === 'error' ? this.balanceMessage : t.footer_loading;
                if (this.balance < 0) return t.negative_balance;
            }
            if (this.shipmentType === 'PICKUP') {
                var pickupIssue = this.pickupBlocker();
                if (pickupIssue) return pickupIssue;
            }
            if (hasBalance() && this.balance < totals.total) return t.footer_balance;
            return null;
        },

        refresh: function() {
            if (this.view !== 'review') return;

            var totals = this.totals();

            // Counters
            $('#aw-bulk-counters').html(
                '<span class="aw-bulk-counter is-ok"><span class="dashicons dashicons-yes"></span>' + totals.ok + ' ' + esc(t.count_ok) + '</span>' +
                '<span class="aw-bulk-counter is-red"><span class="dashicons dashicons-warning"></span>' + totals.red + ' ' + esc(t.count_red) + '</span>' +
                (totals.blocked ? '<span class="aw-bulk-counter is-blocked"><span class="dashicons dashicons-minus"></span>' + totals.blocked + ' ' + esc(t.count_blocked) + '</span>' : '')
            );

            // "N perlu dicek" bar
            $('#aw-bulk-review-bar').prop('hidden', !totals.red);
            $('#aw-bulk-review-bar-text').text(totals.red + ' ' + t.needs_review);
            $('#aw-bulk-confirm-all').text(t.confirm_all);
            $('#aw-bulk-exclude-all').text(t.exclude_all);

            // Excluded / undo
            if (totals.excluded) {
                $('#aw-bulk-excluded').html(
                    '<span class="dashicons dashicons-hidden"></span>' + esc(fmt(t.excluded_count, totals.excluded)) +
                    ' · <button type="button" class="aw-bulk-link" id="aw-bulk-restore">' + esc(t.undo) + '</button>'
                ).prop('hidden', false);
            } else {
                $('#aw-bulk-excluded').prop('hidden', true).empty();
            }

            this.renderBalance(totals);

            // Footer
            var blocker = this.blocker(totals);
            var $btn = $('#aw-bulk-process-btn');
            $btn.prop('disabled', !!blocker);
            $btn.find('.aw-bulk-process-label').text(totals.count
                ? fmt(t.process, totals.count, rupiah(totals.total))
                : t.process_short);
            $('#aw-bulk-footer-info')
                .toggleClass('is-ready', !blocker)
                .html(blocker
                    ? '<span class="dashicons dashicons-info-outline"></span>' + esc(blocker)
                    : '<span class="dashicons dashicons-yes-alt"></span>' + esc(t.footer_ready));
        },

        renderBalance: function(totals) {
            totals = totals || this.totals();
            var $body = $('#aw-bulk-balance-body');

            if (!hasBalance()) {
                $body.html(this.costSummaryHtml(totals));
                return;
            }

            if (this.balanceState === 'loading' || this.balanceState === 'idle') {
                $body.html('<div class="aw-bulk-balance-loading"><span class="aw-bulk-spin"></span></div>');
                return;
            }
            if (this.balanceState === 'error') {
                $body.html('<div class="aw-bulk-alert is-danger">' + esc(this.balanceMessage) +
                    ' <button type="button" class="aw-bulk-link aw-bulk-refresh-balance">' + esc(t.refresh) + '</button></div>');
                return;
            }

            var remaining = this.balance - totals.total;
            var short = remaining < 0;
            var html = '<div class="aw-bulk-balance-rows">' +
                '<div class="aw-bulk-bal-row is-balance"><span>' + esc(t.balance) + '</span><strong>' + esc(rupiah(this.balance)) + '</strong></div>' +
                '<div class="aw-bulk-bal-row"><span>' + esc(fmt(t.shipping_total, totals.count)) + '</span><span>' + esc(rupiah(totals.shipping)) + '</span></div>';

            if (totals.insurance > 0) {
                html += '<div class="aw-bulk-bal-row"><span>' + esc(t.insurance) + '</span><span>' + esc(rupiah(totals.insurance)) + '</span></div>';
            }
            if (totals.admin > 0) {
                html += '<div class="aw-bulk-bal-row"><span>' + esc(t.admin_fee) + '</span><span>' + esc(rupiah(totals.admin)) + '</span></div>';
            }

            html += '<div class="aw-bulk-bal-row is-total"><span>' + esc(t.total_cut) + '</span><strong>' + esc(rupiah(totals.total)) + '</strong></div>' +
                '<div class="aw-bulk-bal-row is-remaining' + (short ? ' is-short' : '') + '"><span>' + esc(t.remaining) + '</span><strong>' + esc(rupiah(remaining)) + '</strong></div>' +
            '</div>';

            if (this.balance < 0) {
                html += '<div class="aw-bulk-alert is-danger">' + esc(t.negative_balance) + '</div>' + this.topupHtml();
            } else if (short && totals.count) {
                html += '<div class="aw-bulk-alert is-danger"><span class="dashicons dashicons-warning"></span>' +
                    esc(fmt(t.shortage, rupiah(-remaining))) + '</div>' + this.topupHtml();
            }

            $body.html(html);
        },

        /**
         * Integrators that bill the merchant themselves: what the batch costs,
         * with no balance to check against.
         */
        costSummaryHtml: function(totals) {
            var html = '<div class="aw-bulk-balance-rows">' +
                '<div class="aw-bulk-bal-row"><span>' + esc(fmt(t.shipping_total, totals.count)) + '</span><span>' + esc(rupiah(totals.shipping)) + '</span></div>';

            if (totals.insurance > 0) {
                html += '<div class="aw-bulk-bal-row"><span>' + esc(t.insurance) + '</span><span>' + esc(rupiah(totals.insurance)) + '</span></div>';
            }

            html += '<div class="aw-bulk-bal-row is-total"><span>' + esc(t.total_shipping) + '</span><strong>' + esc(rupiah(totals.total)) + '</strong></div>';

            if (totals.codCount) {
                html += '<div class="aw-bulk-bal-row is-cod"><span>' + esc(fmt(t.cod_total, totals.codCount)) + '</span><span>' + esc(rupiah(totals.codValue)) + '</span></div>';
            }
            if (totals.cashback > 0) {
                html += '<div class="aw-bulk-bal-row is-cashback"><span>' + esc(t.cashback_total) + '</span><span>' + esc(rupiah(totals.cashback)) + '</span></div>';
            }

            html += '</div>';

            if (cfg.billing_note) {
                html += '<p class="aw-bulk-hint aw-bulk-billing-note"><span class="dashicons dashicons-info-outline"></span>' + esc(cfg.billing_note) + '</p>';
            }

            return html;
        },

        topupHtml: function() {
            if (!cfg.can_topup) {
                return '<p class="aw-bulk-hint">' + esc(t.topup_ask_owner) + '</p>';
            }
            return '<div class="aw-bulk-topup-row">' +
                '<button type="button" class="aw-btn aw-btn-primary aw-bulk-topup"><span class="dashicons dashicons-plus-alt2"></span>' + esc(t.topup) + '</button>' +
                '<button type="button" class="aw-btn aw-btn-secondary aw-bulk-refresh-balance"><span class="dashicons dashicons-update"></span>' + esc(t.refresh) + '</button>' +
            '</div>';
        },

        /* ---------------- Pickup: date + time per order ---------------- */

        pickupFresh: function(code) {
            var entry = this.pickupCache[code];
            return !!(entry && entry.slots && (Date.now() - entry.fetchedAt) < PICKUP_CACHE_TTL);
        },

        fetchPickup: function(code, row) {
            var self = this;
            if (this.pickupFresh(code)) return Promise.resolve(this.pickupCache[code]);
            if (this.pickupCache[code] && this.pickupCache[code].promise) return this.pickupCache[code].promise;

            var promise = this.post('aw_fulfillment_get_pickup_times', {
                order_id: row.id,
                rate_code: code,
                signed_key: row.rate.signed_key || ''
            }).then(function(res) {
                // A failed lookup is not cached, so the next request asks again
                var entry = { fetchedAt: res.ok ? Date.now() : 0, slots: [], isDefault: false, failed: !res.ok, logisticName: row.rate.logistic_name || code };

                if (res.ok && Array.isArray(res.data.pickup_times)) {
                    var list = res.data.pickup_times;
                    var match = null;
                    list.forEach(function(item) {
                        if (!match && String(item.rate_code || '').toUpperCase() === code) match = item;
                    });
                    if (!match && list.length === 1) match = list[0];

                    if (match) {
                        entry.isDefault = !!res.data.is_default || String(match.rate_code || '').toLowerCase() === 'default';
                        (match.dates || []).forEach(function(day) {
                            (day.time_slots || []).forEach(function(slot) {
                                var start = Date.parse(slot.start_at);
                                var end = Date.parse(slot.end_at);
                                if (!isFinite(start)) return;
                                if (!isFinite(end)) end = parseRangePart(day.date, slot.time_range, 1);
                                if (!isFinite(end) || end <= start) end = start + HOUR;
                                entry.slots.push({
                                    date: day.date || dateKeyOf(start),
                                    start_at: slot.start_at,
                                    range: slot.time_range || '',
                                    start: start,
                                    end: end,
                                    usable: slot.available !== false && !slot.is_cutoff
                                });
                            });
                        });
                    }
                }

                self.pickupCache[code] = entry;
                return entry;
            });

            this.pickupCache[code] = { promise: promise, fetchedAt: 0 };
            return promise;
        },

        /**
         * Slots the merchant may pick for a courier: offered (not cut off) and
         * starting at least lead-hours from now, earliest first.
         */
        validSlots: function(code) {
            var entry = this.pickupCache[code];
            if (!entry || !entry.slots) return [];
            var minStart = Date.now() + num(cfg.pickup_lead_hours) * HOUR;
            return entry.slots
                .filter(function(slot) { return slot.usable && slot.start >= minStart; })
                .sort(function(a, b) { return a.start - b.start; });
        },

        /**
         * Keep the row's pickup choice while it is still valid for its courier,
         * otherwise preselect the earliest valid slot.
         *
         * @return {boolean} true when the choice had to change
         */
        assignPickup: function(row) {
            var code = this.rateCode(row.rate);
            var slots = this.validSlots(code);

            if (row.pickup && row.pickup.code === code && row.pickup.startAt) {
                for (var i = 0; i < slots.length; i++) {
                    if (slots[i].start_at === row.pickup.startAt) return false;
                }
            }

            var first = slots[0] || null;
            row.pickup = { code: code, date: first ? first.date : '', startAt: first ? first.start_at : '' };
            return true;
        },

        /**
         * Make sure the row has its courier's pickup slots and a selection. Rows on
         * the same courier share one lookup. The caller renders the row; a lookup
         * that finishes later re-renders it.
         */
        ensureRowPickup: function(row) {
            if (this.shipmentType !== 'PICKUP' || row.status !== 'ready' || !row.rate) return;

            var self = this;
            var code = this.rateCode(row.rate);
            var token = this.quoteToken;

            if (this.pickupFresh(code)) {
                row.pickupLoading = false;
                this.assignPickup(row);
                return;
            }

            row.pickupLoading = true;
            this.fetchPickup(code, row).then(function() {
                if (token !== self.quoteToken || self.rateCode(row.rate) !== code) return;
                row.pickupLoading = false;
                self.assignPickup(row);
                self.renderRow(row);
                self.refresh();
            });
        },

        reloadPickup: function(code) {
            var self = this;
            delete this.pickupCache[code];
            this.rows.forEach(function(row) {
                if (self.isIncluded(row) && row.rate && self.rateCode(row.rate) === code) {
                    self.ensureRowPickup(row);
                    self.renderRow(row);
                }
            });
            this.refresh();
        },

        pickupBlocker: function() {
            var self = this;
            var included = this.rows.filter(function(row) { return self.isIncluded(row); });
            if (included.some(function(row) { return row.pickupLoading; })) return t.loading_pickup;
            if (included.some(function(row) { return !row.pickup || !row.pickup.startAt; })) return t.footer_pickup;
            return null;
        },

        pickupHtml: function(row) {
            if (this.shipmentType !== 'PICKUP') return '';

            var label = '<span class="aw-bulk-pickup-label"><span class="dashicons dashicons-clock"></span>' + esc(t.pickup) + '</span>';

            if (row.pickupLoading) {
                return '<div class="aw-bulk-pickup-line">' + label +
                    '<span class="aw-bulk-spin"></span><span class="aw-bulk-pickup-msg">' + esc(t.loading_pickup) + '</span></div>';
            }

            var code = this.rateCode(row.rate);
            var entry = this.pickupCache[code] || {};
            var slots = this.validSlots(code);

            if (!slots.length) {
                return '<div class="aw-bulk-pickup-line is-empty">' + label +
                    '<span class="aw-bulk-pickup-msg">' + esc(entry.failed ? t.pickup_failed : fmt(t.no_pickup_slot, digits(cfg.pickup_lead_hours))) + '</span>' +
                    '<button type="button" class="aw-bulk-link aw-bulk-pickup-retry">' + esc(t.retry) + '</button></div>';
            }

            var selected = row.pickup || {};
            var dates = [];
            slots.forEach(function(slot) {
                if (dates.indexOf(slot.date) === -1) dates.push(slot.date);
            });

            var dateOptions = dates.map(function(date) {
                return '<option value="' + esc(date) + '"' + (date === selected.date ? ' selected' : '') + '>' + esc(dateLabel(date, true)) + '</option>';
            }).join('');

            var timeOptions = slots.filter(function(slot) { return slot.date === selected.date; }).map(function(slot) {
                var range = slot.range || (timeLabel(slot.start) + ' - ' + timeLabel(slot.end));
                return '<option value="' + esc(slot.start_at) + '"' + (slot.start_at === selected.startAt ? ' selected' : '') + '>' + esc(range) + '</option>';
            }).join('');

            return '<div class="aw-bulk-pickup-line">' + label +
                '<select class="aw-bulk-pickup-date" aria-label="' + esc(t.pickup_date) + '">' + dateOptions + '</select>' +
                '<select class="aw-bulk-pickup-time" aria-label="' + esc(t.pickup_time) + '">' + timeOptions + '</select>' +
                (entry.isDefault ? '<span class="aw-bulk-pickup-default" title="' + esc(t.default_slot) + '"><span class="dashicons dashicons-info-outline"></span></span>' : '') +
            '</div>';
        },

        /* ---------------- Processing ---------------- */

        startProcess: function() {
            var totals = this.totals();
            if (this.blocker(totals)) return;

            var self = this;

            // The modal may have been open for a while: every chosen slot must still
            // be at least lead-hours away. Expired picks move to the earliest valid
            // slot, and the merchant reviews them before processing.
            if (this.shipmentType === 'PICKUP') {
                var moved = false;
                this.rows.forEach(function(row) {
                    if (self.isIncluded(row) && self.assignPickup(row)) {
                        moved = true;
                        self.renderRow(row);
                    }
                });
                if (moved) {
                    this.refresh();
                    $('#aw-bulk-footer-info').removeClass('is-ready').html('<span class="dashicons dashicons-warning"></span>' + esc(t.slot_expired));
                    return;
                }
            }

            this.processRows = this.rows.filter(function(row) { return self.isIncluded(row); });
            this.processRows.forEach(function(row, index) {
                row.pIndex = index;
                row.pState = 'queued';
                row.pMessage = t.queued;
                row.airwaybill = '';
                row.deducted = 0;
                row.requoted = false;
                row.pickupAt = (self.shipmentType === 'PICKUP' && row.pickup) ? row.pickup.startAt : '';
            });

            // A "retry failed" batch opens on the same Pickup / Drop Off choice
            awFulfillment.last_shipment_type = this.shipmentType;

            this.processing = true;
            this.stopRequested = false;
            this.stopReason = '';
            // With a balance the card counts it down; without one it counts the
            // ongkir processed so far up from zero.
            this.walletShown = hasBalance() ? this.balance : 0;
            this.walletTarget = this.walletShown;
            this.walletSpent = 0;
            this.createdCount = 0;

            $(window).on('beforeunload.awBulk', function() { return t.leave_warning; });

            this.setView('process');
            $('#aw-bulk-wallet-label').text(hasBalance() ? t.wallet_label : t.processed_total);
            $('#aw-bulk-wallet').toggleClass('is-counter', !hasBalance());
            $('#aw-bulk-wallet-value').text(digits(this.walletShown));
            $('#aw-bulk-wallet-spent').text('');
            $('#aw-bulk-wallet').removeClass('is-done');
            $('#aw-bulk-done').prop('hidden', true).empty();
            $('#aw-bulk-status-spinner').prop('hidden', false);
            this.renderProcessList();
            this.updateProgress();
            this.startTickers();

            runPool(this.processRows, cfg.create_concurrency, function(row) {
                return self.processRow(row);
            }).then(function() {
                self.onProcessDone();
            });
        },

        processRow: function(row) {
            if (this.stopRequested) {
                this.setProcessState(row, 'stopped', this.stopReason || t.stopped_generic);
                return Promise.resolve();
            }

            this.setProcessState(row, 'working', t.in_progress);
            return this.attemptCreate(row, 0);
        },

        attemptCreate: function(row, attempt) {
            var self = this;
            var payload = {
                order_id: row.id,
                rate: JSON.stringify(this.cleanRate(row.rate)),
                rate_code: row.rate.rate_code || '',
                signed_key: row.rate.signed_key || '',
                shipment_type: this.shipmentType,
                payment_type: 'balance',
                insurance: row.insurance ? 1 : 0,
                pickup_time: this.shipmentType === 'PICKUP' ? row.pickupAt : ''
            };

            // Same COD fields as the single modal; cod_price is the order total,
            // which is also what the integrator quoted the rate with.
            if (row.isCod) {
                payload.is_cod = 1;
                payload.cod_price = this.rowCodValue(row);
            }

            var request = cfg.dry_run ? this.simulateCreate(row, attempt) : this.post('aw_fulfillment_create_shipment', payload, 240000);

            return request.then(function(res) {
                if (res.ok) {
                    self.onCreated(row, res.data || {});
                    return null;
                }

                var data = res.data || {};
                var code = data.code || '';
                var message = data.message || t.connection_error;

                // Already booked (this batch retried, another tab, or the API's own guard)
                if (code === 'already_processed' || /already exists/i.test(message)) {
                    self.setProcessState(row, 'skipped', t.already_processed);
                    return null;
                }

                // Order status changed since the quote and is no longer ticked in
                // Syarat Generate Resi, the receiver has no kecamatan, or the order
                // ships abroad (manual resi): skip this order only (never stop the queue)
                if (code === 'status_not_eligible' || code === 'receiver_area_missing' || code === 'international_manual') {
                    self.setProcessState(row, 'skipped', message);
                    return null;
                }

                // Nothing else will get through either: stop queueing
                if (code === 'insufficient_balance' || code === 'negative_balance' || code === 'not_eligible') {
                    self.stopRequested = true;
                    self.stopReason = code === 'not_eligible' ? t.stopped_generic : t.stopped;
                    self.setProcessState(row, 'failed', code === 'not_eligible' ? message : t.stopped);
                    return null;
                }

                // The quote's signed_key went stale: re-quote once, same service only,
                // and never at a higher price than the merchant approved.
                if (code === 'invalid_signed_key' && !row.requoted) {
                    row.requoted = true;
                    self.setProcessState(row, 'working', t.requoting);
                    return self.requoteForCreate(row).then(function(fresh) {
                        if (!fresh) {
                            self.setProcessState(row, 'failed', t.price_changed);
                            return null;
                        }
                        row.rate = fresh;
                        return self.attemptCreate(row, attempt);
                    });
                }

                // Transient: optimistic balance lock, reference_id collision (API 500).
                // Both fail before any balance is reserved, so a retry is safe.
                var transient = !res.network && (code === 'balance_reserve_failed' ||
                    /concurrent modification/i.test(message) || /internal server error/i.test(message));

                if (transient && attempt < 2) {
                    self.setProcessState(row, 'working', t.retrying);
                    return sleep(800 * (attempt + 1) + Math.random() * 400).then(function() {
                        return self.attemptCreate(row, attempt + 1);
                    });
                }

                // No answer from the server: the shipment may or may not exist.
                // Never retry blindly - the order list shows the truth after reload.
                if (res.network) {
                    self.setProcessState(row, 'unknown', res.textStatus === 'timeout' ? t.timeout : (message || t.connection_error));
                    return null;
                }

                self.setProcessState(row, 'failed', message);
                return null;
            });
        },

        // The rate as the API sent it: drop the keys bulk stamped on it
        cleanRate: function(rate) {
            var clean = {};
            Object.keys(rate || {}).forEach(function(key) {
                if (key.indexOf('aw_') !== 0) clean[key] = rate[key];
            });
            return clean;
        },

        requoteForCreate: function(row) {
            var self = this;
            var code = this.rateCode(row.rate);
            var approved = this.rateCost(row.rate);

            return this.post('aw_fulfillment_get_rates', {
                order_id: row.id,
                shipment_type: this.shipmentType,
                insurance: row.insurance ? 1 : 0,
                is_cod: row.isCod ? 1 : 0
            }).then(function(res) {
                if (!res.ok || !Array.isArray(res.data.rates)) return null;
                var fresh = self.findRate(res.data.rates, code);
                if (!fresh || self.rateCost(fresh) > approved + 0.5) return null;
                return fresh;
            });
        },

        onCreated: function(row, data) {
            var deducted = num(data.total_deducted);
            if (deducted <= 0) deducted = this.rowTotal(row);
            row.deducted = deducted;
            row.airwaybill = data.airwaybill || '';

            if (row.airwaybill) {
                this.setProcessState(row, 'success', row.airwaybill);
            } else {
                this.setProcessState(row, 'waiting', t.waiting_awb);
            }

            this.cutBalance(deducted);
        },

        /**
         * Dry run (QA): exercises every branch without creating anything.
         */
        simulateCreate: function(row, attempt) {
            var self = this;
            var index = row.pIndex;
            var count = this.processRows.length;

            return sleep(700 + Math.random() * 1300).then(function() {
                if (hasBalance() && count >= 6 && index === count - 1) {
                    return { ok: false, data: { code: 'insufficient_balance', message: 'Insufficient balance (simulasi)' } };
                }
                if (index % 7 === 3 && attempt === 0) {
                    return { ok: false, data: { code: 'balance_reserve_failed', message: 'Concurrent modification detected. Please try again. (simulasi)' } };
                }
                if (index % 9 === 5 && !row.requoted) {
                    return { ok: false, data: { code: 'invalid_signed_key', message: 'Invalid signed key (simulasi)' } };
                }
                if (index % 11 === 7) {
                    return { ok: false, data: { code: 'already_processed', message: 'Already processed (simulasi)' } };
                }
                var awb = index % 2 === 0 ? 'SIM' + (100000 + row.id) : null;
                return {
                    ok: true,
                    data: {
                        status: awb ? 'SHIPPED' : 'WAITING_AWB',
                        airwaybill: awb,
                        total_deducted: self.rowTotal(row)
                    }
                };
            });
        },

        setProcessState: function(row, state, message) {
            row.pState = state;
            row.pMessage = message || '';
            this.renderProcessRow(row);
            this.updateProgress();
        },

        isTerminal: function(state) {
            return ['success', 'waiting', 'failed', 'skipped', 'stopped', 'unknown'].indexOf(state) !== -1;
        },

        renderProcessList: function() {
            var self = this;
            var html = '';
            this.processRows.forEach(function(row) {
                html += '<div class="aw-bulk-prow" id="aw-bulk-prow-' + row.id + '">' + self.processRowInner(row) + '</div>';
            });
            $('#aw-bulk-process-list').html(html);
            this.processRows.forEach(function(row) {
                $('#aw-bulk-prow-' + row.id).attr('class', 'aw-bulk-prow is-' + row.pState);
            });
        },

        renderProcessRow: function(row) {
            $('#aw-bulk-prow-' + row.id)
                .attr('class', 'aw-bulk-prow is-' + row.pState)
                .html(this.processRowInner(row));
        },

        processRowInner: function(row) {
            var p = row.preview || {};
            var receiver = p.receiver || {};
            var icons = {
                queued: '<span class="aw-bulk-dot"></span>',
                working: '<span class="aw-bulk-spin"></span>',
                success: '<span class="dashicons dashicons-yes"></span>',
                waiting: '<span class="dashicons dashicons-clock"></span>',
                failed: '<span class="dashicons dashicons-no-alt"></span>',
                skipped: '<span class="dashicons dashicons-redo"></span>',
                stopped: '<span class="dashicons dashicons-minus"></span>',
                unknown: '<span class="dashicons dashicons-editor-help"></span>'
            };
            // A balance cut reads as "-Rp" in red; an integrator-billed ongkir is just the amount
            var amount = row.deducted > 0
                ? '<span class="aw-bulk-prow-amount' + (hasBalance() ? '' : ' is-neutral') + '">' + (hasBalance() ? '-' : '') + esc(rupiah(row.deducted)) + '</span>'
                : '';

            return '<span class="aw-bulk-prow-icon">' + (icons[row.pState] || '') + '</span>' +
                '<span class="aw-bulk-prow-order"><strong>#' + esc(p.order_number || row.id) + '</strong> ' + esc(receiver.name || '') + '</span>' +
                '<span class="aw-bulk-prow-service">' + esc(this.rateLabel(row.rate)) + '</span>' +
                '<span class="aw-bulk-prow-msg">' + esc(row.pMessage) + '</span>' + amount;
        },

        updateProgress: function() {
            var self = this;
            var total = this.processRows.length;
            var done = this.processRows.filter(function(row) { return self.isTerminal(row.pState); }).length;
            var percent = total ? Math.round(done / total * 100) : 0;

            $('#aw-bulk-progress-count').text(fmt(t.progress, done, total));
            $('#aw-bulk-progress-percent').text(percent + '%');
            $('#aw-bulk-progress-fill').css('width', percent + '%');
            $('#aw-bulk-progress-track').attr('aria-valuenow', percent);
        },

        startTickers: function() {
            var self = this;
            var texts = t.status_texts || [];
            var tips = t.tips || [];
            this.statusIndex = 0;
            this.tipIndex = 0;

            function showStatus() {
                if (!texts.length) return;
                var $el = $('#aw-bulk-status-text');
                $el.removeClass('is-in');
                void $el[0].offsetWidth;
                $el.text(texts[self.statusIndex % texts.length]).addClass('is-in');
                self.statusIndex++;
            }

            function showTip() {
                if (!tips.length) return;
                var $el = $('#aw-bulk-tip');
                $el.removeClass('is-in');
                void $el[0].offsetWidth;
                $el.text(tips[self.tipIndex % tips.length]).addClass('is-in');
                self.tipIndex++;
            }

            showStatus();
            showTip();
            this.stopTickers();
            this.statusTimer = setInterval(showStatus, 2400);
            this.tipTimer = setInterval(showTip, 5200);
        },

        stopTickers: function() {
            clearInterval(this.statusTimer);
            clearInterval(this.tipTimer);
        },

        /**
         * "Cut" the wallet: sweep a cut line across the card, fly a -Rp chip off it
         * and count the balance down.
         */
        cutBalance: function(amount) {
            if (amount <= 0) return;

            this.walletTarget += hasBalance() ? -amount : amount;
            this.walletSpent += amount;
            this.createdCount = (this.createdCount || 0) + 1;

            var $wallet = $('#aw-bulk-wallet');
            $wallet.removeClass('is-cutting');
            void $wallet[0].offsetWidth;
            $wallet.addClass('is-cutting');

            var $chip = $('<span class="aw-bulk-chip-fly"></span>').text((hasBalance() ? '-' : '+') + rupiah(amount));
            $chip.css('left', (20 + Math.random() * 45) + '%');
            $('#aw-bulk-wallet-chips').append($chip);
            setTimeout(function() { $chip.remove(); }, 1500);

            $('#aw-bulk-wallet-spent').text(hasBalance()
                ? t.total_deducted + ': ' + rupiah(this.walletSpent)
                : fmt(t.created_count, this.createdCount));
            this.animateWallet();
        },

        animateWallet: function() {
            var self = this;
            var from = this.walletShown;
            var to = this.walletTarget;
            var startedAt = null;
            var duration = 700;

            if (this.walletAnim) cancelAnimationFrame(this.walletAnim);

            function frame(now) {
                if (startedAt === null) startedAt = now;
                var progress = Math.min(1, (now - startedAt) / duration);
                var eased = 1 - Math.pow(1 - progress, 3);
                self.walletShown = from + (to - from) * eased;
                $('#aw-bulk-wallet-value').text(digits(self.walletShown));
                if (progress < 1) {
                    self.walletAnim = requestAnimationFrame(frame);
                } else {
                    self.walletAnim = null;
                }
            }

            this.walletAnim = requestAnimationFrame(frame);
        },

        onProcessDone: function() {
            var self = this;
            this.processing = false;
            this.stopTickers();
            $(window).off('beforeunload.awBulk');

            var counts = { success: 0, failed: 0, skipped: 0 };
            this.processRows.forEach(function(row) {
                if (row.pState === 'success' || row.pState === 'waiting') counts.success++;
                else if (row.pState === 'skipped') counts.skipped++;
                else counts.failed++;
            });

            this.setView('done');
            $('#aw-bulk-status-spinner').prop('hidden', true);
            $('#aw-bulk-status-text').removeClass('is-in').text('');
            $('#aw-bulk-tip').text('');
            $('#aw-bulk-wallet').addClass('is-done');

            var retryable = this.failedRows().length;
            if (retryable) {
                $('#aw-bulk-retry-btn').text(fmt(t.retry_failed, retryable)).prop('hidden', false);
            }

            var variant = !counts.failed ? 'success' : (counts.success ? 'partial' : 'failed');
            var title = variant === 'success' ? t.done_title : (variant === 'partial' ? t.done_partial_title : t.done_failed_title);
            var icon = variant === 'success' ? 'yes' : (variant === 'partial' ? 'warning' : 'no-alt');

            var render = function(remaining) {
                $('#aw-bulk-done').html(
                    '<div class="aw-bulk-done-card is-' + variant + '">' +
                        '<div class="aw-bulk-done-burst"><span class="dashicons dashicons-' + icon + '"></span></div>' +
                        '<div class="aw-bulk-done-text">' +
                            '<h3>' + esc(title) + '</h3>' +
                            '<div class="aw-bulk-done-stats">' +
                                '<span class="is-success"><strong>' + counts.success + '</strong> ' + esc(t.success_count) + '</span>' +
                                '<span class="is-failed"><strong>' + counts.failed + '</strong> ' + esc(t.failed_count) + '</span>' +
                                (counts.skipped ? '<span class="is-skipped"><strong>' + counts.skipped + '</strong> ' + esc(t.skipped_count) + '</span>' : '') +
                            '</div>' +
                            '<div class="aw-bulk-done-money">' +
                                (hasBalance()
                                    ? '<span>' + esc(t.total_deducted) + ' <strong>' + esc(rupiah(self.walletSpent)) + '</strong></span>' +
                                      '<span>' + esc(t.remaining) + ' <strong>' + esc(rupiah(remaining)) + '</strong></span>'
                                    : '<span>' + esc(t.total_shipping) + ' <strong>' + esc(rupiah(self.walletSpent)) + '</strong></span>') +
                            '</div>' +
                        '</div>' +
                    '</div>'
                ).prop('hidden', false);
            };

            render(this.walletTarget);

            // Real remaining balance (the API is the source of truth)
            if (hasBalance() && !cfg.dry_run && counts.success) {
                $.ajax({
                    url: awFulfillment.ajax_url,
                    type: 'POST',
                    dataType: 'json',
                    data: { action: 'aw_shipping_get_balance', _wpnonce: awFulfillment.wallet_nonce }
                }).done(function(res) {
                    if (res && res.success) {
                        self.balance = num(res.data.available_balance);
                        self.walletTarget = self.balance;
                        self.animateWallet();
                        render(self.balance);
                    }
                });
            }
        },

        failedRows: function() {
            return this.processRows.filter(function(row) {
                return row.pState === 'failed' || row.pState === 'stopped' || row.pState === 'unknown';
            });
        },

        retryFailed: function() {
            var ids = this.failedRows().map(function(row) { return row.id; });
            if (!ids.length) return;
            // Re-quoted from scratch: anything that did get booked is caught by the
            // preview (tracking number / WAITING_AWB) and shows up as skipped.
            this.open(ids);
        }
    };

    window.AWBulkShipping = Bulk;

    $(function() {
        Bulk.init();
    });

})(jQuery);
