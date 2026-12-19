/**
 * Fulfillment Orders List JavaScript
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

/* global awFulfillment */

(function($) {
    'use strict';

    var AWFulfillment = {
        currentOrderId: null,
        currentAwb: null,
        selectedRate: null,
        currentBalance: 0,
        balanceLoaded: false,
        paymentStatusPollInterval: null,
        appliedCoupon: null,
        couponValidating: false,
        eligibleCouponsLoaded: false,
        eligibleCoupons: [],
        insuranceChecked: false,
        // COD state: auto-detected from payment method, toggled by integrator UI
        isCod: false,
        // Product subtotal of the order being fulfilled (excludes shipping/tax).
        // Stashed from the order preview so the confirmation popup can compare it
        // against the selected rate.
        orderTotalValue: 0,
        // Order grand total (products + customer shipping): the COD amount. Must
        // equal the cod_price the rates were quoted with (the integrator quotes
        // with the order total) or the rate's signed_key is refused at create.
        orderCodValue: 0,
        // True once the merchant has passed the pre-AWB confirmation popup for the
        // currently open rate modal - stops it re-appearing on the same submission.
        awbConfirmAcknowledged: false,
        // Rate code to re-select after a rates re-fetch triggered from the popup's
        // "Aktifkan Asuransi" action.
        pendingReselectRateCode: null,
        // Receiver (Penerima) as last rendered from the order preview - the
        // baseline the editor fills from and compares against.
        receiverData: null,
        // True while the Penerima box is in edit mode. Rates, pickup, payment
        // and the header toggles are locked (see .aw-receiver-editing) until
        // the merchant saves or cancels.
        receiverEditing: false,
        // Kecamatan/kelurahan of the postcode in the Penerima editor
        // ({postcode, areas: [{district, subdistrict}]}), for its pick lists.
        receiverAreas: null,
        // Shipment weight from the order preview (kg): `total` is what the
        // courier is booked on (at least `min`), `items` the plain item sum.
        orderWeight: null,

        // Checkout service_id -> fulfillment rate_code, best match first.
        //
        // The two catalogues use different identifiers and the name matcher below
        // cannot pick the right service on its own: the customer's courier meta
        // reads "gosend" while the fulfillment logistic_name is "Go Send", and both
        // GoSend rates share that one name. Mirrors the authoritative table in
        // agenwebsite-everpro-integration (AWEverpro_Ajax::get_service_code_map()) —
        // keep the two in step when couriers add instant services.
        // 'gosend_instantcarca' (Instant Car) has no fulfillment rate of its own;
        // INSTANTGOJEK is the closest equivalent.
        serviceRateCodeMap: {
            'gosend_instantgojek': ['INSTANTGOJEK', 'SAMEDAYGOJEK'],
            'gosend_samedaygojek': ['SAMEDAYGOJEK', 'INSTANTGOJEK'],
            'gosend_instantcarca': ['INSTANTGOJEK', 'SAMEDAYGOJEK']
        },

        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            var self = this;

            // Keep the bulk-select checkbox from opening the order.
            //
            // WooCommerce's own wc-orders.js binds a row click on EVERY <td> of the
            // orders table ('.woocommerce_page_wc-orders .wp-list-table.orders tbody td'
            // and the legacy '.post-type-shop_order .wp-list-table tbody td') and sends
            // the browser to a.order-view. Its opt-out only covers 'a', 'button' and
            // '.no-link', so a click on the checkbox cell navigates away instead of
            // ticking the box — which makes our bulk actions (add_bulk_actions on
            // bulk_actions-woocommerce_page_wc-orders) unusable. (Newer WooCommerce
            // excludes .check-column itself; older versions don't.)
            //
            // Opt the checkbox cells out with WooCommerce's own '.no-link' marker
            // instead of stopping the click: WordPress delegates select-all and
            // shift-click range select from <body> (common.js, ticket #37973), so a
            // stopPropagation() anywhere below it silently breaks both - and with
            // them selecting orders for Pengiriman Massal.
            $('.wp-list-table tbody .check-column').addClass('no-link');

            // Track shipment button
            $(document).on('click', '.aw-track-shipment', function(e) {
                e.preventDefault();
                var orderId = $(this).data('order-id');
                self.trackShipment(orderId);
            });

            // Check AWB status button (WAITING_AWB orders)
            $(document).on('click', '.aw-check-awb', function(e) {
                e.preventDefault();
                var $btn = $(this);
                self.checkAwbStatus($btn.data('order-id'), $btn);
            });

            // Cancel a "Menunggu Resi" shipment (integrators with cancel_waiting_awb)
            $(document).on('click', '.aw-cancel-shipment', function(e) {
                e.preventDefault();
                self.openCancelModal($(this));
            });
            $(document).on('change', '#aw-cancel-reason', function() {
                $('#aw-cancel-reason-other').toggle($(this).val() === 'other');
                $('#aw-cancel-error').hide();
            });
            $(document).on('click', '#aw-cancel-confirm', function(e) {
                e.preventDefault();
                self.submitCancel();
            });
            $(document).on('click', '[data-dismiss="aw-cancel-shipment-modal"], #aw-cancel-shipment-modal > .aw-modal-overlay', function(e) {
                e.preventDefault();
                self.closeCancelModal();
            });

            // Dismiss the "Pembayaran Kedaluwarsa" badge - clears the dead shipment
            // meta server-side so it stays gone after a reload
            $(document).on('click', '.aw-dismiss-expired', function(e) {
                e.preventDefault();
                e.stopPropagation();
                self.dismissExpired($(this));
            });

            // Create AWB button - check eligibility first (skip for integrators without payment section)
            $(document).on('click', '.aw-create-shipment', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var orderId = $btn.data('order-id');

                // Everpro-like integrators skip eligibility — go straight to rate modal
                if (awFulfillment.features && awFulfillment.features.payment_section === false) {
                    self.openRateModal(orderId);
                    return;
                }

                self.checkEligibility(orderId, $btn);
            });

            // Eligibility modal - go to settings button
            $(document).on('click', '#aw-eligibility-go-settings', function(e) {
                e.preventDefault();
                window.location.href = awFulfillment.fulfillment_settings_url;
            });

            // Eligibility modal - close button
            $(document).on('click', '#aw-eligibility-modal-close, #aw-eligibility-modal .aw-modal-overlay', function(e) {
                e.preventDefault();
                $('#aw-eligibility-modal').hide();
            });

            // Modal close buttons
            $(document).on('click', '[data-dismiss="modal"]', function(e) {
                e.preventDefault();
                $(this).closest('.aw-modal').hide();
            });

            // Modal overlay click to close
            $(document).on('click', '.aw-modal-overlay', function() {
                $(this).closest('.aw-modal').hide();
            });

            // Rate selection - auto-load pickup times when rate is selected (everpro pattern)
            $(document).on('click', '.aw-rate-item', function() {
                $('.aw-rate-item').removeClass('selected');
                $(this).addClass('selected');
                self.selectedRate = $(this).data('rate');

                // Clear any previous error first
                self.clearCreateAwbError();

                // Update cost summary and show it
                // This will also call handlePaymentTypeChange() which handles balance/pay_now UI
                // Integrators without a payment section (e.g. everpro) never show
                // the Ringkasan Biaya section.
                self.updateCostSummary();
                if (!awFulfillment.features || awFulfillment.features.payment_section !== false) {
                    $('#aw-cost-summary').show();
                }

                // Auto-load pickup times when rate is selected (like everpro pattern)
                self.loadPickupTimes();
            });

            // Coupon trigger button
            $(document).on('click', '#aw-coupon-trigger', function(e) {
                e.preventDefault();
                self.openCouponModal();
            });

            // Coupon apply button
            $(document).on('click', '#aw-coupon-apply-btn', function(e) {
                e.preventDefault();
                var code = $('#aw-coupon-code-input').val().trim().toUpperCase();
                if (code) self.validateAndApplyCoupon(code);
            });

            // Enter key on coupon input
            $(document).on('keypress', '#aw-coupon-code-input', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    $('#aw-coupon-apply-btn').click();
                }
            });

            // Select coupon from list (click entire row = instant apply)
            $(document).on('click', '.aw-coupon-item:not(.applied)', function(e) {
                e.preventDefault();
                var code = $(this).data('coupon-code');
                if (!code) return;
                // Find coupon data from cached list and apply directly
                var coupon = null;
                for (var i = 0; i < self.eligibleCoupons.length; i++) {
                    if (self.eligibleCoupons[i].code === code) {
                        coupon = self.eligibleCoupons[i];
                        break;
                    }
                }
                if (coupon) {
                    self.applyCoupon({
                        code: coupon.code,
                        discount_amount: coupon.discount_amount || coupon.discount_value || 0,
                        discount_type: coupon.discount_type || 'fixed_amount',
                        description: coupon.description || coupon.name || ''
                    });
                    self.closeCouponModal();
                }
            });

            // Remove coupon buttons
            $(document).on('click', '#aw-coupon-remove-btn, #aw-coupon-remove-inline', function(e) {
                e.preventDefault();
                self.removeCoupon();
            });

            // Close coupon modal
            $(document).on('click', '[data-dismiss="aw-coupon-modal"], #aw-coupon-modal > .aw-modal-overlay', function(e) {
                if (e.target === this) self.closeCouponModal();
            });

            // Shipment type selection handler (PICKUP / DROP)
            $(document).on('click', '.aw-shipment-type-btn', function() {
                var $btn = $(this);
                var newType = $btn.data('shipment-type');

                // Ignore clicks on COD toggle buttons (they share .aw-shipment-type-btn for styling)
                if (!newType) return;

                var currentType = $('#aw-shipment-type').val();

                if (newType === currentType) return;

                // Update visual selection — scope to this toggle only, not COD toggle
                $btn.siblings('.aw-shipment-type-btn').removeClass('selected');
                $btn.addClass('selected');
                $('#aw-shipment-type').val(newType);
                $('.aw-modal-col-right').attr('data-shipment-type', newType);

                // Reset rate selection, cost summary and pickup times
                self.resetRateSelection();

                // Re-fetch rates with new shipment type
                self.loadShippingRates(self.currentOrderId);
            });

            // COD / NON-COD toggle — only rendered when integrator's features.cod_toggle is true
            $(document).on('click', '.aw-cod-type-btn', function() {
                var $btn = $(this);
                var newCod = $btn.data('cod') === 'true' || $btn.data('cod') === true;
                if (newCod === self.isCod) return;

                self.isCod = newCod;
                $('.aw-cod-type-btn').removeClass('selected');
                $btn.addClass('selected');
                $('input[name="aw_cod_type"]').val(newCod ? 'true' : 'false');

                // Reset rate selection and re-fetch with new COD state
                self.resetRateSelection();

                self.loadShippingRates(self.currentOrderId);
            });

            // Insurance toggle handler - insurance pricing is only returned by the API
            // when requested, so toggling always triggers a fresh rates fetch.
            $(document).on('change', '#aw-fulfillment-insurance-checkbox', function() {
                self.insuranceChecked = $(this).is(':checked');

                if (!self.currentOrderId) return;

                // Reset rate selection - signed_key and pricing change when insurance toggles
                self.resetRateSelection();

                // Re-fetch rates with insurance flag (shows rates-list loading state)
                self.loadShippingRates(self.currentOrderId);
            });

            // Payment type selection handler
            $(document).on('click', '.aw-payment-option', function() {
                var $option = $(this);
                var paymentType = $option.data('payment-type');

                // Update visual selection
                $('.aw-payment-option').removeClass('selected');
                $option.addClass('selected');

                // Update radio button
                $option.find('input[type="radio"]').prop('checked', true);

                // Update hidden field
                $('#aw-payment-type').val(paymentType);

                // Trigger payment type change handler
                self.handlePaymentTypeChange();
            });

            // Refresh balance button
            $(document).on('click', '#aw-refresh-balance', function(e) {
                e.preventDefault();
                self.loadBalance(true); // Force refresh
            });

            // Inline topup button - open fulfillment settings in new tab
            $(document).on('click', '#aw-btn-topup-inline', function(e) {
                e.preventDefault();
                window.open(awFulfillment.fulfillment_settings_url, '_blank');
            });

            // Create AWB button - gated behind the pre-AWB confirmation popup
            $(document).on('click', '#aw-create-awb-btn', function(e) {
                e.preventDefault();

                // Unsaved Penerima edits - the rates on screen are for the old address
                if (self.receiverEditing) return;

                // Already confirmed for this modal session - go straight through
                if (self.awbConfirmAcknowledged) {
                    self.createAwb();
                    return;
                }

                // Validate first so the popup never appears on a submission that
                // would be rejected anyway
                if (!self.validateBeforeCreate()) return;

                var recommendInsurance = self.shouldRecommendInsurance();

                // Snoozed popup is skipped for routine orders, but a high-value
                // order always shows it so the insurance nudge is never lost
                if (!recommendInsurance && awFulfillment.awb_confirm_dismissed) {
                    self.createAwb();
                    return;
                }

                self.openAwbConfirmModal(recommendInsurance);
            });

            // Confirmation popup - enable insurance, re-price, and let the merchant review
            $(document).on('click', '#aw-awbc-enable-insurance', function(e) {
                e.preventDefault();

                // Remember the current pick so it survives the rates re-fetch
                self.pendingReselectRateCode = $('.aw-rate-item.selected').data('rate-code') || null;

                self.closeAwbConfirmModal();

                // .prop() alone does not fire the delegated change handler - trigger it
                // explicitly so the rates are re-fetched with insurance=1
                $('#aw-fulfillment-insurance-checkbox').prop('checked', true).trigger('change');
            });

            // Confirmation popup - proceed with shipment creation
            $(document).on('click', '#aw-awbc-proceed', function(e) {
                e.preventDefault();

                if ($('#aw-awbc-dont-show').is(':checked')) {
                    self.dismissAwbConfirm();
                }

                self.awbConfirmAcknowledged = true;
                self.closeAwbConfirmModal();
                self.createAwb();
            });

            // Confirmation popup - close (cancel back to the rate modal)
            $(document).on('click', '[data-dismiss="aw-awb-confirm-modal"]', function(e) {
                e.preventDefault();
                self.closeAwbConfirmModal();
            });
            $(document).on('click', '#aw-awb-confirm-modal > .aw-modal-overlay', function() {
                self.closeAwbConfirmModal();
            });

            // Escape key to close modal
            $(document).on('keydown', function(e) {
                if (e.key !== 'Escape') return;

                // A stacked popup (.aw-modal-stacked: the pre-AWB confirmation, or a
                // companion plugin's) sits on top of the rate modal - close only that
                // one, through its own Cancel button so its cancel semantics run, and
                // keep the rate modal underneath with its selection intact.
                var $stacked = $('.aw-modal-stacked:visible').last();
                if ($stacked.length) {
                    var $dismiss = $stacked.find('[data-dismiss="' + $stacked.attr('id') + '"]').first();
                    if ($dismiss.length) {
                        $dismiss.trigger('click');
                    } else {
                        $stacked.hide();
                    }
                    return;
                }

                // Penerima edit mode - Escape cancels the edit, not the whole modal
                if (self.receiverEditing && $('#aw-rate-modal').is(':visible')) {
                    self.cancelReceiverEdit();
                    return;
                }

                $('.aw-modal:visible').hide();
            });

            // Penerima editor (Generate Resi modal)
            $(document).on('click', '#aw-receiver-edit', function(e) {
                e.preventDefault();
                self.enterReceiverEdit();
            });

            $(document).on('click', '#aw-receiver-cancel', function(e) {
                e.preventDefault();
                self.cancelReceiverEdit();
            });

            $(document).on('click', '#aw-receiver-save', function(e) {
                e.preventDefault();
                self.saveReceiverEdit();
            });

            // Enter in a single-line field saves (the address textarea keeps its newline).
            // Not in Kecamatan / Kelurahan: Enter there picks a suggestion.
            $(document).on('keydown', '#aw-receiver-fields input.aw-field-input', function(e) {
                if (e.key === 'Enter' && !$(this).attr('list')) {
                    e.preventDefault();
                    self.saveReceiverEdit();
                }
            });

            // Clear a field's error state as soon as it is corrected
            $(document).on('input', '#aw-receiver-fields .aw-field-input', function() {
                $(this).removeClass('aw-field-invalid');
            });

            // Kecamatan / Kelurahan suggestions follow the postcode being typed
            $(document).on('input', '#aw-receiver-fields .aw-field-input[data-key="postcode"]', function() {
                var postcode = $.trim($(this).val());
                if (/^\d{5}$/.test(postcode)) {
                    self.loadReceiverAreas(postcode);
                }
            });
            $(document).on('input change', '#aw-receiver-fields .aw-field-input[data-key="district"]', function() {
                self.renderReceiverAreaLists();
            });

            // Insufficient balance modal - quick topup buttons
            $(document).on('click', '.aw-quick-topup-btn', function() {
                $('.aw-quick-topup-btn').removeClass('selected');
                $(this).addClass('selected');
                $('#aw-ib-custom-amount').val(''); // Clear custom input
            });

            // Insufficient balance modal - custom amount input
            $(document).on('input', '#aw-ib-custom-amount', function() {
                $('.aw-quick-topup-btn').removeClass('selected'); // Deselect buttons
            });

            // Insufficient balance modal - topup button
            $(document).on('click', '#aw-ib-topup-btn', function(e) {
                e.preventDefault();
                self.handleTopupNow();
            });

            // Insufficient balance modal - pay now button
            $(document).on('click', '#aw-ib-pay-now-btn', function(e) {
                e.preventDefault();
                self.handlePayNow();
            });

            // Negative balance (arrears) modal - quick amount buttons share the
            // generic .aw-quick-topup-btn select handler; also clear our input
            $(document).on('click', '.aw-nb-quick-btn', function() {
                $('#aw-nb-custom-amount').val('');
            });

            // Negative balance modal - custom amount input
            $(document).on('input', '#aw-nb-custom-amount', function() {
                $('.aw-nb-quick-btn').removeClass('selected');
            });

            // Negative balance modal - settle button
            $(document).on('click', '#aw-nb-topup-btn', function(e) {
                e.preventDefault();
                self.handleNegativeBalanceTopup();
            });

            // Payment pending modal - check status button
            $(document).on('click', '#aw-pp-check-status-btn', function(e) {
                e.preventDefault();
                self.checkPaymentStatus();
            });

            // Payment pending modal - open payment button
            $(document).on('click', '#aw-pp-open-payment-btn', function(e) {
                e.preventDefault();
                var paymentUrl = $('#aw-pp-hidden-payment-url').val();
                if (paymentUrl) {
                    window.open(paymentUrl, '_blank');
                }
            });

            // Payment pending modal - close handler (clear polling)
            $(document).on('click', '#aw-payment-pending-modal [data-dismiss="modal"], #aw-payment-pending-modal .aw-modal-overlay', function() {
                self.closePaymentPendingModal();
            });

            // Complete Payment button handler - opens payment pending modal with stored data
            $(document).on('click', '.aw-complete-payment', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var data = {
                    order_id: $btn.data('api-order-id'),
                    reference_id: $btn.data('reference-id'),
                    payment_url: $btn.data('payment-url'),
                    // Read via attr() (not data()) so jQuery does not coerce a long
                    // numeric-looking QRIS payload into a Number and lose precision.
                    qr_string: $btn.attr('data-qr-string'),
                    payment_expires_at: $btn.data('payment-expires'),
                    shipping_cost: parseInt($btn.data('shipping-cost')) || 0,
                    insurance_price: parseInt($btn.data('insurance-price')) || 0,
                    admin_fee: parseInt($btn.data('admin-fee')) || 0,
                    total_amount: (parseInt($btn.data('shipping-cost')) || 0) + (parseInt($btn.data('insurance-price')) || 0) + (parseInt($btn.data('admin-fee')) || 0)
                };
                self.openPaymentPendingModal(data);
            });
        },

        /**
         * Check eligibility before opening rate modal
         */
        checkEligibility: function(orderId, $btn) {
            var self = this;
            var originalText = $btn.html();

            // Show loading state on button
            $btn.prop('disabled', true).html('<span class="spinner is-active" style="float: none; margin: 0 4px 0 0;"></span> ' + awFulfillment.i18n.checking_eligibility);

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_check_eligibility',
                    nonce: awFulfillment.nonce,
                    eligibility_action: 'create_shipment'
                },
                success: function(response) {
                    // Reset button state
                    $btn.prop('disabled', false).html(originalText);

                    if (response.success && response.data.eligible === true) {
                        // Store instant eligibility flag for use in rate and shipment requests
                        window.awInstantEligible = response.data.is_instant_eligible || false;

                        // Eligible - proceed to open rate modal
                        self.openRateModal(orderId);
                    } else {
                        // Not eligible - show eligibility modal
                        var message = response.data ? response.data.message : awFulfillment.i18n.not_eligible;
                        var reason = response.data ? response.data.reason : 'unknown';
                        self.showEligibilityModal(message || awFulfillment.i18n.not_eligible, reason);
                    }
                },
                error: function(jqXHR, textStatus, errorThrown) {
                    // Reset button state
                    $btn.prop('disabled', false).html(originalText);

                    // On error, show eligibility modal with generic message
                    self.showEligibilityModal(awFulfillment.i18n.error, 'request_error');
                }
            });
        },

        /**
         * Show eligibility modal with message and redirect button
         */
        showEligibilityModal: function(message, reason) {
            $('#aw-eligibility-message').text(message);
            $('#aw-eligibility-modal').show();
        },

        /**
         * Auto-detect COD from the order preview's payment method
         * Only active when integrator features.cod_toggle is true
         *
         * @param {Object} [preview] aw_fulfillment_get_order_preview data
         */
        autoDetectCOD: function(preview) {
            if (!awFulfillment.features || !awFulfillment.features.cod_toggle) {
                this.isCod = false;
                return;
            }
            // Server-side rule (aw_shipping_order_is_cod), shared with Pengiriman Massal
            if (preview && typeof preview.is_cod !== 'undefined') {
                this.isCod = !!preview.is_cod;
                return;
            }
            var paymentMethod = (awFulfillment.order_payment_method || '').toLowerCase();
            this.isCod = (paymentMethod.indexOf('cod') !== -1 || paymentMethod.indexOf('cash_on_delivery') !== -1);
        },

        /**
         * Open rate modal
         */
        openRateModal: function(orderId) {
            this.currentOrderId = orderId;
            this.selectedRate = null;
            this.balanceLoaded = false;

            // Reset coupon state
            this.appliedCoupon = null;
            this.eligibleCouponsLoaded = false;
            this.eligibleCoupons = [];

            // Reset insurance state
            this.insuranceChecked = false;
            $('#aw-fulfillment-insurance-checkbox').prop('checked', false);
            $('#aw-insurance-fee-row').hide();

            // Reset COD state
            this.isCod = false;
            $('.aw-cod-type-btn').removeClass('selected');
            $('.aw-cod-type-btn[data-cod="false"]').addClass('selected');
            $('input[name="aw_cod_type"]').val('false');

            // Reset pre-AWB confirmation popup state
            this.orderTotalValue = 0;
            this.orderCodValue = 0;
            this.awbConfirmAcknowledged = false;
            this.pendingReselectRateCode = null;
            $('#aw-awb-confirm-modal').hide();
            $('#aw-awbc-dont-show').prop('checked', false);
            $('#aw-coupon-row').hide();
            $('#aw-coupon-trigger').hide().removeClass('has-coupon');
            $('.aw-coupon-trigger-text').text(awFulfillment.i18n.coupon || 'Kupon');

            // Reset Penerima editor (the modal may have been closed mid-edit)
            this.receiverData = null;
            this.receiverEditing = false;
            this.receiverAreas = null;
            this.orderWeight = null;
            $('#aw-rate-modal').removeClass('aw-receiver-editing');

            // Reset modal state - show loading, hide content
            $('#aw-quick-loading').show();
            $('#aw-quick-content').hide();
            $('#aw-quick-error').hide();
            $('#aw-create-awb-error').hide().empty();
            $('#aw-order-preview').empty();
            $('#aw-order-summary-bar').empty();
            $('#aw-rates-section, #aw-cost-summary, #aw-customer-shipping').hide();
            $('#aw-pickup-times-wrapper').hide();
            $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').hide();
            $('#aw-create-awb-btn').prop('disabled', true);

            // Reset shipment type to the last configured value (Pickup / Drop Off)
            var defaultShipmentType = awFulfillment.last_shipment_type || 'PICKUP';
            if (defaultShipmentType !== 'PICKUP' && defaultShipmentType !== 'DROP') {
                defaultShipmentType = 'PICKUP';
            }
            $('#aw-shipment-type').val(defaultShipmentType);
            $('#aw-shipment-type-section .aw-shipment-type-btn').removeClass('selected');
            $('#aw-shipment-type-section .aw-shipment-type-btn[data-shipment-type="' + defaultShipmentType + '"]').addClass('selected');
            $('.aw-modal-col-right').attr('data-shipment-type', defaultShipmentType);
            $('#aw-shipment-type-section').hide();

            // Reset payment type selection to balance (default)
            $('#aw-payment-type').val('balance');
            $('.aw-payment-option').removeClass('selected');
            $('.aw-payment-option[data-payment-type="balance"]').addClass('selected');
            $('.aw-payment-option[data-payment-type="balance"] input[type="radio"]').prop('checked', true);
            $('#aw-payment-type-section').hide(); // Hide until rates are loaded

            // Clear previous selections
            $('.aw-rate-item').removeClass('selected');
            $('#aw-selected-pickup-time').val('');

            // Show balance info since balance is default payment type
            $('#aw-balance-info-row').show();
            $('#aw-remaining-balance-row').hide();
            $('#aw-balance-warning').hide();
            $('#aw-available-balance .aw-balance-loading').show();
            $('#aw-available-balance .aw-balance-value').hide();

            // Show modal
            $('#aw-rate-modal').show();

            // Companion plugins reset their own modal state here
            $(document).trigger('aw_fulfillment:modal_open', [orderId]);

            // Load order data
            this.loadOrderPreview(orderId);

            // Pre-load balance (only when payment section is enabled)
            if (!awFulfillment.features || awFulfillment.features.payment_section !== false) {
                this.loadBalance();
            }
        },

        /**
         * Let companion plugins append fields to a fulfillment AJAX request.
         * Listeners: $(document).on('aw_fulfillment:request_data', function(e, data, action) { data.foo = 'bar'; });
         *
         * @param {Object} data The request payload (mutated in place)
         * @return {Object}
         */
        requestData: function(data) {
            $(document).trigger('aw_fulfillment:request_data', [data, data.action]);
            return data;
        },

        /**
         * Clear the chosen rate and everything derived from it (cost summary,
         * pickup time, submit state) ahead of a rates re-fetch.
         */
        resetRateSelection: function() {
            this.selectedRate = null;
            $('.aw-rate-item').removeClass('selected');
            $('#aw-cost-summary').hide();
            $('#aw-create-awb-btn').prop('disabled', true);
            this.clearCreateAwbError();
            $('#aw-pickup-times-wrapper').hide();
            $('#aw-selected-pickup-time').val('');
        },

        /**
         * Rates panel + bottom row into their loading (skeleton) state.
         */
        showRatesLoading: function() {
            $('#aw-rates-section').show();
            $('#aw-rates-loading').css('display', 'flex');
            $('#aw-rates-list, #aw-rates-empty').hide();

            // Show bottom row skeletons while loading
            $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').show();
            $('#aw-payment-type-section, #aw-cost-summary').hide();
        },

        /**
         * Re-quote the open modal for the same order without closing it (e.g. a
         * companion plugin changed the shipper). Runs the same chain as opening:
         * preview -> rates -> (re)select -> pickup times.
         *
         * @param {Object}  [opts]
         * @param {boolean} [opts.keepSelection] Re-select the current rate code when the new rate set still offers it
         */
        reloadOrder: function(opts) {
            opts = opts || {};
            if (!this.currentOrderId) return;

            // Capture BEFORE the selection is cleared
            this.pendingReselectRateCode = opts.keepSelection
                ? ($('.aw-rate-item.selected').data('rate-code') || null)
                : null;

            this.resetRateSelection();
            this.awbConfirmAcknowledged = false;

            // COD back to the default like openRateModal - autoDetectCOD re-syncs
            // both isCod and the toggle UI when the preview renders
            this.isCod = false;
            $('.aw-cod-type-btn').removeClass('selected');
            $('.aw-cod-type-btn[data-cod="false"]').addClass('selected');
            $('input[name="aw_cod_type"]').val('false');

            $('#aw-quick-error').hide();

            // Hide the stale rate list right away so nothing priced from the old
            // shipper can be clicked while the preview round-trip runs
            this.showRatesLoading();

            this.loadOrderPreview(this.currentOrderId);
        },

        /**
         * Load order preview
         */
        loadOrderPreview: function(orderId) {
            var self = this;

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: self.requestData({
                    action: 'aw_fulfillment_get_order_preview',
                    nonce: awFulfillment.nonce,
                    order_id: orderId
                }),
                success: function(response) {
                    if (response.success) {
                        self.renderOrderPreview(response.data);

                        // Auto-detect COD from payment method (for integrators with cod_toggle enabled)
                        if (awFulfillment.features && awFulfillment.features.cod_toggle) {
                            // Stash payment method for autoDetectCOD to use
                            awFulfillment.order_payment_method = response.data.payment_method || '';
                            self.autoDetectCOD(response.data);
                            // Update COD toggle UI to match auto-detected state
                            if (self.isCod) {
                                $('.aw-cod-type-btn').removeClass('selected');
                                $('.aw-cod-type-btn[data-cod="true"]').addClass('selected');
                                $('input[name="aw_cod_type"]').val('true');
                            }
                        }

                        // Companion plugins read their own preview keys here, before
                        // the rates request goes out
                        $(document).trigger('aw_fulfillment:preview_rendered', [response.data, orderId]);

                        self.loadShippingRates(orderId);
                    } else {
                        $('#aw-quick-loading').hide();
                        self.hideRatesLoading();
                        self.showError('#aw-quick-error', response.data.message || awFulfillment.i18n.error);
                        $(document).trigger('aw_fulfillment:preview_failed', [orderId]);
                    }
                },
                error: function() {
                    $('#aw-quick-loading').hide();
                    self.hideRatesLoading();
                    self.showError('#aw-quick-error', awFulfillment.i18n.error);
                    $(document).trigger('aw_fulfillment:preview_failed', [orderId]);
                }
            });
        },

        /**
         * Drop the rates/bottom-row skeletons (no-op on a fresh open; matters when
         * a reloadOrder() preview fails after showRatesLoading() ran).
         */
        hideRatesLoading: function() {
            $('#aw-rates-loading').hide().css('display', 'none');
            $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').hide();
        },

        /**
         * Render order preview
         */
        renderOrderPreview: function(data) {
            var self = this;

            // Store customer shipping info for rate sorting/auto-select
            this.customerShippingInfo = data.customer_shipping || {};

            // Baseline for the Penerima editor. The box is rebuilt below, so any
            // edit mode left over from before this render is gone too.
            this.receiverData = data.receiver || {};

            // Product subtotal (line item totals, excludes shipping/tax) - used by the
            // pre-AWB popup to decide whether to recommend insurance
            this.orderTotalValue = parseFloat(data.total_value) || 0;
            this.orderCodValue = parseFloat(data.order_total_raw) || 0;

            // Shipment weight, shown in the header, the items table and the pre-AWB popup
            this.orderWeight = {
                total: parseFloat(data.total_weight) || 0,
                items: parseFloat(data.items_weight !== undefined ? data.items_weight : data.total_weight) || 0,
                min: parseFloat(data.min_weight) || 1
            };
            var weightText = this.formatWeight(this.orderWeight.total) + ' kg';

            // Auto-enable insurance if the customer already paid for it at checkout.
            // Set here (before loadShippingRates runs) so the FIRST rates fetch already
            // requests insurance - avoids a redundant second fetch. .prop() does not fire
            // the change handler, so it won't trigger an extra load either.
            if (data.customer_insurance_paid) {
                this.insuranceChecked = true;
                $('#aw-fulfillment-insurance-checkbox').prop('checked', true);
            }

            // Hide loading, show content
            $('#aw-quick-loading').hide();
            $('#aw-quick-content').show();

            // Order summary inline (rendered in header)
            var summaryHtml = '<span class="aw-header-order-info">' +
                '#' + (data.order_number || data.order_id || '-') +
                '<span class="aw-header-sep">&middot;</span>' +
                (data.items_count || 0) + ' item' +
                '<span class="aw-header-sep">&middot;</span>' +
                weightText +
                '<span class="aw-header-sep">&middot;</span>' +
                'Rp ' + this.formatNumber(data.total_value || 0) +
            '</span>';
            $('#aw-order-summary-bar').html(summaryHtml);

            var html = '';

            // Customer shipping selection (if available)
            if (data.customer_shipping && data.customer_shipping.method) {
                html += '<div class="aw-customer-shipping" id="aw-customer-shipping">' +
                    '<div class="aw-customer-shipping-box">' +
                        '<span class="dashicons dashicons-info"></span>' +
                        '<div class="aw-customer-shipping-content">' +
                            '<strong>Layanan yang dipilih customer:</strong>' +
                            '<div class="aw-shipping-info">' +
                                '<span>' + this.escapeHtml(data.customer_shipping.method) + '</span>' +
                                '<span class="aw-shipping-price">Rp ' + this.formatNumber(data.customer_shipping.cost || 0) + '</span>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>';
                $('#aw-customer-shipping').show();
                $('#aw-customer-shipping-text').text(data.customer_shipping.method + ' - Rp ' + this.formatNumber(data.customer_shipping.cost || 0));
            }

            // Address grid (everpro pattern: field-based layout with labels)
            html += '<div class="aw-info-grid aw-info-grid-single">' +
                '<div class="aw-info-box aw-receiver-box" id="aw-receiver-box">' +
                    '<h4><span class="dashicons dashicons-location"></span> Penerima' +
                        '<span class="aw-receiver-actions" id="aw-receiver-actions">' + this.receiverActionsHtml(false) + '</span>' +
                    '</h4>' +
                    '<div id="aw-receiver-fields">' + this.buildAddressFieldsHtml(this.receiverData) + '</div>' +
                '</div>' +
            '</div>';

            // Items table
            if (data.items && data.items.length > 0) {
                html += '<div class="aw-items-section">' +
                    '<table class="aw-items-data-table">' +
                        '<thead>' +
                            '<tr>' +
                                '<th>SKU</th>' +
                                '<th>Nama Produk</th>' +
                                '<th class="text-center">Qty</th>' +
                                '<th class="text-right">Berat</th>' +
                                '<th class="text-right">Harga</th>' +
                            '</tr>' +
                        '</thead>' +
                        '<tbody>';

                data.items.forEach(function(item) {
                    var qty = parseInt(item.quantity || item.qty, 10) || 1;
                    // Line weight (unit x qty), so the column adds up to the total.
                    // Bundle contents and virtual products weigh 0 (not shipped on their own).
                    var lineWeight = item.weight_total !== undefined ? item.weight_total : (parseFloat(item.weight) || 0) * qty;
                    var note = item.weight_note
                        ? '<div class="aw-item-weight-note">' + self.escapeHtml(item.weight_note) + '</div>'
                        : '';

                    html += '<tr' + (item.ships === false ? ' class="aw-item-not-shipped"' : '') + '>' +
                        '<td>' + self.escapeHtml(item.sku || '-') + '</td>' +
                        '<td>' + self.escapeHtml(item.name || '-') + note + '</td>' +
                        '<td class="text-center">' + qty + '</td>' +
                        '<td class="text-right">' + self.formatWeight(lineWeight) + ' kg</td>' +
                        '<td class="text-right">' + self.formatNumber(Math.round(parseFloat(item.price_raw) || 0)) + '</td>' +
                    '</tr>';
                });

                // Below the courier minimum the parcel is still booked at the minimum
                var minNote = '';
                if (this.orderWeight.items < this.orderWeight.min) {
                    minNote = '<div class="aw-item-weight-note">' +
                        this.escapeHtml((awFulfillment.i18n && awFulfillment.i18n.weight_min_note || 'Berat produk %1$s kg, minimum %2$s kg')
                            .replace('%1$s', this.formatWeight(this.orderWeight.items))
                            .replace('%2$s', this.formatWeight(this.orderWeight.min))) +
                    '</div>';
                }

                html += '</tbody>' +
                        '<tfoot>' +
                            '<tr>' +
                                '<td colspan="2"><strong>Total</strong></td>' +
                                '<td class="text-center"><strong>' + (data.items_count || 0) + '</strong></td>' +
                                '<td class="text-right"><strong>' + weightText + '</strong>' + minNote + '</td>' +
                                '<td class="text-right"><strong>Rp ' + this.formatNumber(Math.round(data.total_value || 0)) + '</strong></td>' +
                            '</tr>' +
                        '</tfoot>' +
                    '</table>' +
                '</div>';
            }

            // Shipping info below items: customer's chosen shipping method plus any
            // insurance they already paid for at checkout (each row is independent).
            var summaryRows = '';
            if (data.customer_shipping && data.customer_shipping.method_id) {
                summaryRows += '<div class="aw-shipping-summary-row">' +
                    '<span class="aw-shipping-label">Pengiriman</span>' +
                    '<span class="aw-shipping-method">' + this.escapeHtml(data.customer_shipping.method_title) + '</span>' +
                    '<span class="aw-shipping-cost">Rp ' + this.formatNumber(data.customer_shipping.total_raw || 0) + '</span>' +
                '</div>';
            }
            if (data.customer_insurance_paid) {
                summaryRows += '<div class="aw-shipping-summary-row">' +
                    '<span class="aw-shipping-label">Biaya Asuransi dari Pembeli</span>' +
                    '<span class="aw-shipping-method"></span>' +
                    '<span class="aw-shipping-cost">Rp ' + this.formatNumber(Math.round(data.customer_insurance_amount || 0)) + '</span>' +
                '</div>';
            }
            if (summaryRows) {
                html += '<div class="aw-shipping-summary">' + summaryRows + '</div>';
            }

            $('#aw-order-preview').html(html);
            this.exitReceiverEditUi();
        },

        /**
         * Penerima heading buttons: "Ubah" in display mode, "Batal" + "Simpan"
         * in edit mode.
         *
         * @param {boolean} editing
         * @return {string}
         */
        receiverActionsHtml: function(editing) {
            var i18n = awFulfillment.i18n || {};

            if (!editing) {
                return '<button type="button" class="aw-receiver-btn" id="aw-receiver-edit">' +
                    '<span class="dashicons dashicons-edit"></span>' +
                    this.escapeHtml(i18n.receiver_edit || 'Ubah') +
                '</button>';
            }

            return '<button type="button" class="aw-receiver-btn" id="aw-receiver-cancel">' +
                    this.escapeHtml(i18n.receiver_cancel || 'Batal') +
                '</button>' +
                '<button type="button" class="aw-receiver-btn aw-receiver-btn-primary" id="aw-receiver-save">' +
                    '<span class="dashicons dashicons-yes"></span>' +
                    this.escapeHtml(i18n.receiver_save || 'Simpan') +
                '</button>';
        },

        /**
         * Receiver values as the editor shows them. A subdistrict equal to the
         * district is the server's "no subdistrict" fallback, so the Kelurahan
         * input starts empty rather than repeating the Kecamatan.
         *
         * @param {Object} receiver
         * @return {Object}
         */
        receiverFormValues: function(receiver) {
            receiver = receiver || {};
            var district = receiver.district || '';
            var subdistrict = receiver.subdistrict || '';

            return {
                name: String(receiver.name || ''),
                address: String(receiver.address || ''),
                city: String(receiver.city || ''),
                district: String(district),
                subdistrict: subdistrict === district ? '' : String(subdistrict),
                postcode: String(receiver.postcode || ''),
                province: String(receiver.province || ''),
                phone: String(receiver.phone || ''),
                email: String(receiver.email || '')
            };
        },

        /**
         * Put the Penerima box into edit mode and lock everything priced from
         * the current address until the merchant saves or cancels.
         */
        enterReceiverEdit: function(focusKey) {
            if (this.receiverEditing || !this.receiverData) return;

            this.receiverEditing = true;

            // Values go in through .val(), not the markup - escapeHtml() does not
            // escape quotes, so it is not safe inside a value="" attribute
            var values = this.receiverFormValues(this.receiverData);
            var $fields = $('#aw-receiver-fields').html(this.buildReceiverFormHtml());
            $fields.find('.aw-field-input').each(function() {
                $(this).val(values[$(this).data('key')]);
            });

            $('#aw-receiver-actions').html(this.receiverActionsHtml(true));
            $('#aw-receiver-box').addClass('aw-receiver-box-editing');
            $('#aw-rate-modal').addClass('aw-receiver-editing');

            // Kecamatan / Kelurahan suggestions for the order's postcode
            if (/^\d{5}$/.test(values.postcode)) {
                this.loadReceiverAreas(values.postcode);
            }

            var $focus = focusKey ? $fields.find('.aw-field-input[data-key="' + focusKey + '"]') : $();
            ($focus.length ? $focus : $fields.find('.aw-field-input').first()).trigger('focus');
        },

        /**
         * Leave edit mode without saving - restores the last rendered receiver,
         * nothing is re-fetched.
         */
        cancelReceiverEdit: function() {
            if (!this.receiverEditing) return;

            $('#aw-receiver-fields').html(this.buildAddressFieldsHtml(this.receiverData || {}));
            this.exitReceiverEditUi();
        },

        /**
         * Drop the edit-mode chrome (classes, buttons, lock). Does not touch
         * the field markup.
         */
        exitReceiverEditUi: function() {
            this.receiverEditing = false;
            $('#aw-rate-modal').removeClass('aw-receiver-editing');
            $('#aw-receiver-box').removeClass('aw-receiver-box-editing');
            $('#aw-receiver-actions').html(this.receiverActionsHtml(false));
        },

        /**
         * Validate and save the edited receiver into the WooCommerce order, then
         * re-quote the modal (preview -> rates -> re-select -> pickup times).
         */
        saveReceiverEdit: function() {
            var self = this;
            var i18n = awFulfillment.i18n || {};

            if (!this.receiverEditing) return;

            var values = {};
            $('#aw-receiver-fields .aw-field-input').each(function() {
                values[$(this).data('key')] = $.trim($(this).val());
            });

            // Client-side mirror of ajax_update_receiver()'s validation
            var $fields = $('#aw-receiver-fields');
            var invalid = [];
            var message = '';

            ['name', 'address', 'city', 'postcode', 'province', 'phone'].forEach(function(key) {
                if (!values[key]) invalid.push(key);
            });
            // A lone Kelurahan becomes the Kecamatan on the server (ajax_update_receiver())
            var missingArea = !values.district && !values.subdistrict;
            if (invalid.length) {
                if (missingArea) invalid.push('district');
                message = i18n.receiver_required || 'Lengkapi kolom yang wajib diisi.';
            } else if (missingArea) {
                invalid.push('district');
                message = i18n.receiver_district_required || 'Kecamatan wajib diisi. Pilih dari daftar kecamatan kode pos ini, atau ketik nama kecamatannya.';
            } else if (!/^\d{5}$/.test(values.postcode)) {
                invalid.push('postcode');
                message = i18n.receiver_invalid_postcode || 'Kode pos harus 5 digit angka.';
            } else if (values.phone.replace(/\D/g, '').length < 8 || values.phone.replace(/\D/g, '').length > 15) {
                invalid.push('phone');
                message = i18n.receiver_invalid_phone || 'Nomor telepon tidak valid (8-15 digit).';
            } else if (values.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) {
                invalid.push('email');
                message = i18n.receiver_invalid_email || 'Format email tidak valid.';
            }

            $fields.find('.aw-field-input').removeClass('aw-field-invalid');
            if (invalid.length) {
                invalid.forEach(function(key) {
                    $fields.find('.aw-field-input[data-key="' + key + '"]').addClass('aw-field-invalid');
                });
                $fields.find('.aw-field-invalid').first().trigger('focus');
                this.showReceiverError(message);
                return;
            }

            // Nothing changed - no request, no re-quote
            var original = this.receiverFormValues(this.receiverData);
            var changed = Object.keys(values).some(function(key) {
                return values[key] !== original[key];
            });
            if (!changed) {
                this.cancelReceiverEdit();
                return;
            }

            this.showReceiverError('');
            var $save = $('#aw-receiver-save');
            $('#aw-receiver-actions .aw-receiver-btn').prop('disabled', true);
            $save.html('<span class="aw-spinner-small"></span>' + this.escapeHtml(i18n.receiver_saving || 'Menyimpan...'));

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: $.extend({
                    action: 'aw_fulfillment_update_receiver',
                    nonce: awFulfillment.nonce,
                    order_id: this.currentOrderId
                }, values),
                success: function(response) {
                    if (response.success) {
                        if (response.data && response.data.receiver) {
                            self.receiverData = response.data.receiver;
                        }
                        $('#aw-receiver-fields').html(self.buildAddressFieldsHtml(self.receiverData));
                        self.exitReceiverEditUi();
                        // renderOrderPreview() re-enables it - an edit started mid-reload would be wiped
                        $('#aw-receiver-edit').prop('disabled', true);
                        // Re-renders Penerima from the saved order, then rates and pickup
                        self.reloadOrder({keepSelection: true});
                        return;
                    }

                    self.restoreReceiverSaveButtons();
                    self.showReceiverError((response.data && response.data.message) || i18n.error || 'Terjadi kesalahan');
                },
                error: function() {
                    self.restoreReceiverSaveButtons();
                    self.showReceiverError(i18n.connection_error || i18n.error || 'Terjadi kesalahan');
                }
            });
        },

        /**
         * Re-enable Batal / Simpan after a failed save.
         */
        restoreReceiverSaveButtons: function() {
            if (!this.receiverEditing) return;
            $('#aw-receiver-actions').html(this.receiverActionsHtml(true));
        },

        /**
         * Inline error under the Penerima form (empty message hides it).
         *
         * @param {string} message
         */
        showReceiverError: function(message) {
            var $error = $('#aw-receiver-error');
            if (!message) {
                $error.hide().text('');
                return;
            }
            $error.text(message).show();
        },

        /**
         * Load shipping rates
         */
        loadShippingRates: function(orderId) {
            var self = this;

            this.showRatesLoading();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: self.requestData({
                    action: 'aw_fulfillment_get_rates',
                    nonce: awFulfillment.nonce,
                    order_id: orderId,
                    shipment_type: $('#aw-shipment-type').val() || 'PICKUP',
                    insurance: this.insuranceChecked ? 1 : 0,
                    is_cod: this.isCod ? 1 : 0
                }),
                success: function(response) {
                    // Always hide loading first
                    $('#aw-rates-loading').hide().css('display', 'none');
                    $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').hide();

                    if (response.success) {
                        // Handle nested rates structure from API
                        var rates = [];
                        if (response.data && response.data.rates) {
                            // Check if rates is nested (e.g., { rates: [...] })
                            rates = Array.isArray(response.data.rates) ? response.data.rates : [];
                        } else if (Array.isArray(response.data)) {
                            rates = response.data;
                        }

                        if (rates.length > 0) {
                            self.renderRates(rates);
                            $('#aw-rates-list').show();
                            // Show shipment type toggle when rates are available
                            $('#aw-shipment-type-section').show();
                            // Payment section only when integrator hasn't disabled it
                            if (!awFulfillment.features || awFulfillment.features.payment_section !== false) {
                                $('#aw-payment-type-section').show();
                            }
                        } else {
                            self.showRatesMessage(awFulfillment.i18n.no_rates_route, false);
                        }
                    } else {
                        var ratesError = (response.data && response.data.message)
                            ? response.data.message
                            : awFulfillment.i18n.error;
                        self.showRatesMessage(ratesError, true);
                    }
                },
                error: function() {
                    $('#aw-rates-loading').hide().css('display', 'none');
                    $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').hide();
                    self.showRatesMessage(awFulfillment.i18n.connection_error, true);
                }
            });
        },

        /**
         * Render shipping rates
         */
        renderRates: function(rates) {
            var self = this;
            var html = '';

            // Get customer shipping info for matching
            var customerShipping = this.customerShippingInfo || {};
            var customerCourier = customerShipping.courier || '';
            var customerMethod = customerShipping.method_title || '';
            // Explicit service_id -> rate_code mapping, stronger than name matching
            var preferredRateCodes = this.getPreferredRateCodes(customerShipping.service_id);

            // The two shipping-incentive programs are per-integrator and must never
            // cross over: 'everpro' shows Everpro's own cashback, 'agenwebsite' shows
            // the ongkir discount from the rate config (Hemat / PRO teaser).
            var integrator = awFulfillment.integrator || 'agenwebsite';
            var isEverpro = integrator === 'everpro';

            // Everpro sorts by match_score server-side (apply_rate_matching).
            // Skip the client-side re-sort so the PHP ordering is preserved.
            var serverPreSorted = isEverpro;

            // Score a rate against the customer's checkout pick. A rate_code the
            // service_id maps to always outranks a name match.
            var scoreRate = function(rate) {
                var mapped = preferredRateCodes.indexOf(self.getRateCode(rate));
                if (mapped !== -1) {
                    return 100 - mapped;
                }
                // AWShipping_Rate_Matcher's score (ajax_get_rates) knows the checkout
                // service map (jnt_ez = EZ) and the courier aliases (jnt = "J&T
                // Express") that the name matcher can't see. A courier-only hit (1)
                // is left to the name matcher: the J&T aliases also match J&T Cargo.
                var serverScore = parseInt(rate.aw_match_score, 10) || 0;
                if (serverScore >= 2) {
                    return 10 + serverScore;
                }
                return self.getRateMatchScore(
                    rate.logistic_name || rate.courier_name || '',
                    rate.rate_name || rate.service_name || '',
                    customerCourier, customerMethod
                );
            };

            // Sort rates: matching courier first (if we have customer selection)
            if (!serverPreSorted && (customerCourier || customerMethod || preferredRateCodes.length)) {
                rates.sort(function(a, b) {
                    return scoreRate(b) - scoreRate(a); // Higher score first
                });
            }

            // Index of the rate the checkout service_id maps to (-1 when none is
            // present). This wins over both the name matcher and the server ordering
            // — the customer explicitly paid for this service.
            var preferredIndex = -1;
            for (var p = 0; p < preferredRateCodes.length && preferredIndex === -1; p++) {
                for (var r = 0; r < rates.length; r++) {
                    if (self.getRateCode(rates[r]) === preferredRateCodes[p]) {
                        preferredIndex = r;
                        break;
                    }
                }
            }

            // Track if we should auto-select first matching rate
            var autoSelectFirst = serverPreSorted || customerCourier || customerMethod || preferredIndex !== -1 ? true : false;
            var hasAutoSelected = false;

            rates.forEach(function(rate, index) {
                // Parse ETD from min_duration/max_duration or fallback
                var etd = '-';
                if (rate.min_duration && rate.max_duration) {
                    var durationType = (rate.duration_type || 'DAY').toLowerCase();
                    var durationLabel = durationType === 'day' ? 'hari' : durationType;
                    if (rate.min_duration === rate.max_duration) {
                        etd = rate.min_duration + ' ' + durationLabel;
                    } else {
                        etd = rate.min_duration + '-' + rate.max_duration + ' ' + durationLabel;
                    }
                } else if (rate.etd) {
                    etd = typeof rate.etd === 'object' ? rate.etd.min + '-' + rate.etd.max + ' hari' : rate.etd;
                } else if (rate.estimated_days) {
                    etd = rate.estimated_days + ' hari';
                }

                // Extract rate data with new API format
                var logisticName = rate.logistic_name || rate.courier_name || rate.courier || '-';
                var rateName = rate.rate_name || rate.service_name || rate.service || '-';
                var price = rate.price || rate.cost || 0;
                var discount = rate.discount || 0;
                var discountPreview = rate.discount_preview || 0;
                var isFlatRate = rate.is_flat_rate || false;
                var logoUrl = rate.logistic_logo_url || rate.logo_url || rate.courier_logo || '';
                var rateCode = rate.rate_code || rate.service_code || '';
                var signedKey = rate.signed_key || '';
                var isPickupToday = rate.is_available_pickup_today || rate.pickup_available_today || rate.pickup_today || false;
                // Everpro-only. On the agenwebsite integrator any cashback belongs
                // to AgenWebsite as the Everpro account holder, not the merchant.
                var cashback = isEverpro ? (parseInt(rate.cashback, 10) || 0) : 0;

                // Check if this rate should be auto-selected
                var isAutoSelected = false;
                if (autoSelectFirst && !hasAutoSelected) {
                    if (preferredIndex !== -1) {
                        // service_id mapped to a rate_code present in this result set
                        isAutoSelected = (index === preferredIndex);
                        if (isAutoSelected) {
                            hasAutoSelected = true;
                            self.selectedRate = rate;
                        }
                    } else if (serverPreSorted) {
                        // Server already ranked rates — auto-select the first one
                        isAutoSelected = (index === 0);
                        hasAutoSelected = true;
                        if (isAutoSelected) {
                            self.selectedRate = rate;
                        }
                    } else {
                        // Rates are sorted by scoreRate, so the first hit is the best
                        if (scoreRate(rate) > 0) {
                            isAutoSelected = true;
                            hasAutoSelected = true;
                            self.selectedRate = rate;
                        }
                    }
                }

                // Start rate item (add 'selected' class if auto-selected)
                html += '<div class="aw-rate-item' + (isAutoSelected ? ' selected' : '') + '" data-rate=\'' + JSON.stringify(rate).replace(/'/g, '&#39;') + '\' ' +
                    'data-rate-code="' + self.escapeHtml(rateCode) + '" ' +
                    'data-signed-key="' + self.escapeHtml(signedKey) + '">' +
                    '<div class="aw-rate-card">';

                // Logo or placeholder
                if (logoUrl) {
                    html += '<div class="aw-rate-logo">' +
                        '<img src="' + self.escapeHtml(logoUrl) + '" alt="' + self.escapeHtml(logisticName) + '" onerror="this.parentElement.innerHTML=\'<div class=aw-rate-logo-placeholder>' + self.escapeHtml(logisticName.substring(0, 3).toUpperCase()) + '</div>\'">' +
                    '</div>';
                } else {
                    html += '<div class="aw-rate-logo">' +
                        '<div class="aw-rate-logo-placeholder">' + self.escapeHtml(logisticName.substring(0, 3).toUpperCase()) + '</div>' +
                    '</div>';
                }

                // Rate info
                html += '<div class="aw-rate-info">' +
                    '<div class="aw-rate-header">' +
                        '<span class="aw-rate-logistic">' + self.escapeHtml(logisticName) + '</span>' +
                        '<span class="aw-rate-service">' + self.escapeHtml(rateName) + '</span>';

                // Flat rate badge
                if (isFlatRate) {
                    html += '<span class="aw-flat-rate-badge">Flat Rate</span>';
                }

                html += '</div>' +
                    '<div class="aw-rate-meta">' +
                        '<span class="aw-rate-duration">' +
                            '<span class="dashicons dashicons-clock"></span>' +
                            '<span>' + etd + '</span>' +
                        '</span>';

                // Show if pickup available today
                if (isPickupToday) {
                    html += '<span class="aw-pickup-today">' +
                        '<span class="dashicons dashicons-yes-alt"></span>' +
                        '<span>Pickup hari ini</span>' +
                    '</span>';
                }

                html += '</div>' +
                '</div>';

                // Pricing
                var discountedPrice = rate.discounted_price || price;
                html += '<div class="aw-rate-pricing">';

                if (isEverpro) {
                    // Everpro has no AgenWebsite ongkir discount — plain price only.
                    html += '<div class="aw-rate-price-display">Rp ' + self.formatNumber(price) + '</div>';
                } else if (discount > 0) {
                    // Paid user: show strikethrough original + discounted price
                    html += '<div class="aw-rate-price-display" style="color: #16a34a;">Rp ' + self.formatNumber(discountedPrice) + '</div>';
                    html += '<div class="aw-rate-discount">' +
                        '<span class="aw-discount-original" style="text-decoration: line-through; color: #94a3b8; font-size: 12px;">Rp ' + self.formatNumber(price) + '</span> ' +
                        '<span class="aw-discount-badge" style="background: #dcfce7; color: #16a34a; font-size: 11px; font-weight: 600; padding: 2px 6px; border-radius: 4px;">Hemat Rp ' + self.formatNumber(discount) + '</span>' +
                    '</div>';
                } else {
                    html += '<div class="aw-rate-price-display">Rp ' + self.formatNumber(price) + '</div>';
                    // Free user: show PRO teaser with potential savings
                    if (discountPreview > 0) {
                        html += '<div class="aw-rate-pro-teaser">' +
                            '<span class="aw-pro-badge">PRO</span> ' +
                            '<span class="aw-pro-teaser-text">Rp ' + self.formatNumber(price - discountPreview) + ' (Hemat Rp ' + self.formatNumber(discountPreview) + ')</span>' +
                        '</div>';
                    }
                }

                // Insurance price (secondary, muted line) - only when insurance requested and returned
                var insurancePrice = parseInt(rate.insurance_price, 10) || 0;
                if (insurancePrice > 0) {
                    html += '<div class="aw-rate-insurance">+ Asuransi Rp ' + self.formatNumber(insurancePrice) + '</div>';
                }

                // Cashback badge — Everpro's own program only (cashback is forced
                // to 0 above on the agenwebsite integrator).
                if (cashback > 0) {
                    html += '<div class="aw-rate-cashback">' +
                        '<span class="aw-cashback-badge">Cashback Rp ' + self.formatNumber(cashback) + '</span>' +
                    '</div>';
                }

                html += '</div></div></div>';
            });

            $('#aw-rates-list').html(html).show();

            // Restore the merchant's pick after a rates re-fetch triggered by the
            // confirmation popup's "Aktifkan Asuransi" - otherwise the auto-select
            // above would silently switch them to the customer-matched courier.
            if (this.pendingReselectRateCode) {
                var reselectCode = this.pendingReselectRateCode;
                this.pendingReselectRateCode = null;

                // Filter rather than build a selector string - rate codes are
                // untrusted API values and .data() may coerce numeric-looking ones
                var $match = $('.aw-rate-item').filter(function() {
                    return String($(this).data('rate-code')) === String(reselectCode);
                }).first();

                if ($match.length) {
                    // The click handler re-runs updateCostSummary() and loadPickupTimes()
                    $match.trigger('click');
                    return;
                }
                // No match (service dropped out of the insured rate set) - fall through
                // to the normal auto-select behaviour below.
            }

            // If we auto-selected a rate, show cost summary and load pickup times
            // Integrators without a payment section (e.g. everpro) never show
            // the Ringkasan Biaya or the payment type section.
            if (hasAutoSelected && this.selectedRate) {
                this.updateCostSummary();
                var hasPaymentSection = !awFulfillment.features || awFulfillment.features.payment_section !== false;
                if (hasPaymentSection) {
                    $('#aw-cost-summary').show();
                }
                this.loadPickupTimes();
                if (hasPaymentSection) {
                    $('#aw-payment-type-section').show();
                }
            }
        },

        /**
         * Update cost summary
         */
        updateCostSummary: function() {
            if (!this.selectedRate) return;

            var originalPrice = parseInt(this.selectedRate.price || this.selectedRate.cost || 0);
            var discount = parseInt(this.selectedRate.discount || 0);
            var discountPreview = parseInt(this.selectedRate.discount_preview || 0);
            var shippingCost = parseInt(this.selectedRate.discounted_price || originalPrice);

            // Apply coupon discount
            var couponDiscount = 0;
            if (this.appliedCoupon) {
                couponDiscount = Math.min(this.appliedCoupon.discount_amount, shippingCost);
            }
            var effectiveShippingCost = shippingCost - couponDiscount;

            // Insurance price (only when requested and returned by the API for the selected rate)
            var insurancePrice = (this.insuranceChecked && this.selectedRate && parseInt(this.selectedRate.insurance_price)) || 0;

            // Admin fee on effective (post-coupon) shipping cost only - insurance is NOT part of the fee base.
            // Integrators without a payment section (e.g. everpro) never charge an admin fee.
            var hasPaymentSection = !awFulfillment.features || awFulfillment.features.payment_section !== false;
            var adminFee = (hasPaymentSection && awFulfillment.is_free_license) ? Math.ceil(effectiveShippingCost * 0.1) : 0;
            var total = effectiveShippingCost + insurancePrice + adminFee;

            // Show/hide discount rows based on paid vs free
            if (discount > 0) {
                // Paid user: show actual discount breakdown
                $('#aw-original-price').text('Rp ' + this.formatNumber(originalPrice));
                $('#aw-discount-amount').text('- Rp ' + this.formatNumber(discount));
                $('#aw-original-price-row').show();
                $('#aw-discount-row').show();
                $('#aw-pro-teaser-row').hide();
            } else if (discountPreview > 0) {
                // Free user: show PRO upgrade teaser
                var proPrice = originalPrice - discountPreview;
                var proAdminFee = 0; // PRO users don't pay admin fee
                var proTotal = proPrice;
                $('#aw-pro-teaser-savings').text('Rp ' + this.formatNumber(discountPreview));
                $('#aw-pro-teaser-total').text('Rp ' + this.formatNumber(proTotal));
                $('#aw-pro-teaser-row').show();
                $('#aw-original-price-row').hide();
                $('#aw-discount-row').hide();
            } else {
                $('#aw-original-price-row').hide();
                $('#aw-discount-row').hide();
                $('#aw-pro-teaser-row').hide();
            }

            // Show/hide coupon row
            if (couponDiscount > 0) {
                $('#aw-coupon-code-display').text(this.appliedCoupon.code);
                $('#aw-coupon-discount-display').text('- Rp ' + this.formatNumber(couponDiscount));
                $('#aw-coupon-row').show();
            } else {
                $('#aw-coupon-row').hide();
            }

            // Show coupon trigger button when cost summary is visible
            $('#aw-coupon-trigger').show();

            // Show/hide insurance fee row
            if (insurancePrice > 0) {
                $('#aw-insurance-fee').text('Rp ' + this.formatNumber(insurancePrice));
                $('#aw-insurance-fee-row').show();
            } else {
                $('#aw-insurance-fee-row').hide();
            }

            $('#aw-shipping-cost').text('Rp ' + this.formatNumber(shippingCost));
            $('#aw-admin-fee').text('Rp ' + this.formatNumber(adminFee));
            $('#aw-total-cost').html('<strong>Rp ' + this.formatNumber(total) + '</strong>');

            // Handle zero-cost shipment (coupon covers everything)
            if (total === 0) {
                this.clearCreateAwbError();
                $('#aw-create-awb-btn').prop('disabled', false)
                    .html('<span class="dashicons dashicons-clipboard"></span> ' + (awFulfillment.i18n.free_awb || 'Buat AWB (Gratis)'));
            }

            // Reset button text if it was previously showing free
            var $createBtn = $('#aw-create-awb-btn');
            if ($createBtn.text().indexOf('Gratis') !== -1) {
                $createBtn.html('<span class="dashicons dashicons-clipboard"></span> Buat AWB');
            }

            // Always update payment type UI to reflect correct state
            // This handles both balance (shows balance info, checks sufficiency)
            // and pay_now (hides balance info, enables button)
            this.handlePaymentTypeChange();
        },

        /**
         * Load user balance via AJAX
         */
        loadBalance: function(forceRefresh) {
            var self = this;

            // Skip if already loaded and not forcing refresh
            if (this.balanceLoaded && !forceRefresh) {
                this.updateBalanceDisplay();
                return;
            }

            // Show loading state
            $('#aw-available-balance .aw-balance-loading').show();
            $('#aw-available-balance .aw-balance-value').hide();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_shipping_get_balance',
                    _wpnonce: awFulfillment.wallet_nonce
                },
                success: function(response) {
                    if (response.success) {
                        self.currentBalance = response.data.available_balance || 0;
                        self.balanceLoaded = true;
                        self.updateBalanceDisplay();
                    } else {
                        self.showBalanceError(response.data.message || 'Gagal memuat saldo');
                    }
                },
                error: function() {
                    self.showBalanceError('Gagal terhubung ke server');
                }
            });
        },

        /**
         * Update balance display in the UI
         */
        updateBalanceDisplay: function() {
            var $loadingEl = $('#aw-available-balance .aw-balance-loading');
            var $valueEl = $('#aw-available-balance .aw-balance-value');

            $loadingEl.hide();

            if (this.currentBalance < 0) {
                $valueEl.text('- Rp ' + this.formatNumber(Math.abs(this.currentBalance)))
                    .addClass('aw-text-danger')
                    .show();
            } else {
                $valueEl.text('Rp ' + this.formatNumber(this.currentBalance))
                    .removeClass('aw-text-danger')
                    .show();
            }

            // Arrears gate: negative balance blocks every payment type server-side,
            // so enforce it here regardless of the selected payment method.
            if (this.enforceArrearsGate()) {
                return;
            }

            // Check balance sufficiency (this will also update remaining balance display)
            if (this.selectedRate) {
                this.checkBalanceSufficiency();
            }
        },

        /**
         * Negative-balance (arrears) gate. The API blocks create-order for ALL
         * payment types while the balance is negative, so the UI must too.
         * Returns true when the gate is active (button disabled, error shown).
         */
        enforceArrearsGate: function() {
            if (!this.balanceLoaded || this.currentBalance >= 0) {
                return false;
            }

            var debt = Math.abs(this.currentBalance);
            this.showCreateAwbError(
                'Saldo Anda minus Rp ' + this.formatNumber(debt) +
                '. Lunasi tunggakan dengan top up terlebih dahulu sebelum membuat pengiriman.',
                true
            );
            $('#aw-create-awb-btn').prop('disabled', true);
            return true;
        },

        /**
         * Update remaining balance after payment
         * Note: This only updates the display, button state is handled by checkBalanceSufficiency()
         */
        updateRemainingBalance: function() {
            if (!this.selectedRate) return;

            var shippingCost = parseInt(this.selectedRate.discounted_price || this.selectedRate.price || this.selectedRate.cost || 0);
            var couponDiscount = this.appliedCoupon ? Math.min(this.appliedCoupon.discount_amount, shippingCost) : 0;
            var effectiveShippingCost = shippingCost - couponDiscount;
            var adminFee = awFulfillment.is_free_license ? Math.ceil(effectiveShippingCost * 0.1) : 0;
            var total = effectiveShippingCost + adminFee;
            var remaining = this.currentBalance - total;

            // Update remaining balance display only
            var $remainingEl = $('#aw-remaining-balance');
            var $remainingRow = $('#aw-remaining-balance-row');

            if (remaining >= 0) {
                $remainingEl.text('Rp ' + this.formatNumber(remaining))
                    .removeClass('aw-text-danger')
                    .addClass('aw-text-success');
            } else {
                $remainingEl.text('- Rp ' + this.formatNumber(Math.abs(remaining)))
                    .removeClass('aw-text-success')
                    .addClass('aw-text-danger');
            }

            // Hide the old warning element (we use showCreateAwbError instead)
            $('#aw-balance-warning').hide();

            $remainingRow.show();
        },

        /**
         * Check if balance is sufficient for selected rate
         * Shows error and disables button if insufficient
         */
        checkBalanceSufficiency: function() {
            var $createBtn = $('#aw-create-awb-btn');

            // If no rate selected, disable button
            if (!this.selectedRate) {
                $createBtn.prop('disabled', true);
                return;
            }

            // If balance not loaded yet, disable button and wait for balance to load
            if (!this.balanceLoaded) {
                $createBtn.prop('disabled', true);
                return;
            }

            // Negative balance: arrears must be settled first — the generic
            // "Kekurangan" math below would silently fold the debt into the
            // shortage and mislead the merchant.
            if (this.enforceArrearsGate()) {
                this.updateRemainingBalance();
                return;
            }

            // pay_now doesn't use the wallet: once past the arrears gate there
            // is no sufficiency math to apply (balance may be loaded lazily by
            // the arrears check, which lands here via updateBalanceDisplay).
            if ($('#aw-payment-type').val() === 'pay_now') {
                this.clearCreateAwbError();
                $createBtn.prop('disabled', false);
                return;
            }

            // Calculate total cost (with coupon)
            var shippingCost = parseInt(this.selectedRate.discounted_price || this.selectedRate.price || this.selectedRate.cost || 0);
            var couponDiscount = this.appliedCoupon ? Math.min(this.appliedCoupon.discount_amount, shippingCost) : 0;
            var effectiveShippingCost = shippingCost - couponDiscount;
            var adminFee = awFulfillment.is_free_license ? Math.ceil(effectiveShippingCost * 0.1) : 0;
            var total = effectiveShippingCost + adminFee;

            // Zero-cost: enable button immediately, no balance needed
            if (total === 0) {
                this.clearCreateAwbError();
                $createBtn.prop('disabled', false);
                this.updateRemainingBalance();
                return;
            }

            var remaining = this.currentBalance - total;

            if (remaining < 0) {
                // Insufficient balance - show error and disable button
                var shortage = Math.abs(remaining);
                var errorMsg = 'Saldo tidak cukup. Silakan topup terlebih dahulu. Kekurangan: Rp ' + this.formatNumber(shortage);
                this.showCreateAwbError(errorMsg, true);
                $createBtn.prop('disabled', true);
            } else {
                // Sufficient balance - enable button and clear error
                this.clearCreateAwbError();
                $createBtn.prop('disabled', false);
            }

            // Also update the remaining balance display
            this.updateRemainingBalance();
        },

        /**
         * Show balance error state
         */
        showBalanceError: function(message) {
            var $loadingEl = $('#aw-available-balance .aw-balance-loading');
            var $valueEl = $('#aw-available-balance .aw-balance-value');

            $loadingEl.hide();
            $valueEl.text(message).addClass('aw-text-danger').show();
        },

        /**
         * Handle payment type change
         */
        handlePaymentTypeChange: function() {
            // Integrators without a payment section (e.g. everpro) skip balance /
            // payment-type logic entirely — just enable the create button when a
            // rate is selected.
            if (awFulfillment.features && awFulfillment.features.payment_section === false) {
                if (this.selectedRate) {
                    $('#aw-create-awb-btn').prop('disabled', false);
                }
                return;
            }

            var paymentType = $('#aw-payment-type').val();
            var $balanceInfoRow = $('#aw-balance-info-row');
            var $remainingRow = $('#aw-remaining-balance-row');
            var $warningEl = $('#aw-balance-warning');
            var $createBtn = $('#aw-create-awb-btn');

            if (paymentType === 'balance') {
                // Show balance-related UI for balance payment
                $balanceInfoRow.show();
                this.loadBalance();

                // Check if balance is sufficient
                if (this.selectedRate && this.balanceLoaded) {
                    this.checkBalanceSufficiency();
                }
            } else {
                // Hide balance-related UI for pay_now payment
                $balanceInfoRow.hide();
                $remainingRow.hide();
                $warningEl.hide();
                this.clearCreateAwbError();

                // Arrears gate applies to pay_now too: the API rejects every
                // payment type while the balance is negative, so don't offer
                // pay_now as an escape hatch. Load the balance if needed so
                // the gate can evaluate (updateBalanceDisplay re-enforces it).
                if (!this.balanceLoaded) {
                    this.loadBalance();
                }
                if (this.enforceArrearsGate()) {
                    return;
                }

                // Enable create button for pay_now (no balance check needed)
                if (this.selectedRate) {
                    $createBtn.prop('disabled', false);
                }
            }
        },

        /**
         * Load pickup times
         */
        loadPickupTimes: function() {
            var self = this;

            // Skip pickup times for DROP shipment type
            if ($('#aw-shipment-type').val() === 'DROP') {
                $('#aw-pickup-times-wrapper').hide();
                $('#aw-selected-pickup-time').val('');
                return;
            }

            // Get selected rate data
            var $selectedRate = $('.aw-rate-item.selected');
            if (!$selectedRate.length) {
                return;
            }

            var rateCode = $selectedRate.data('rate-code');
            var signedKey = $selectedRate.data('signed-key');

            // Show pickup times wrapper and loading state
            $('#aw-pickup-times-wrapper').show();
            $('#aw-pickup-times-loading').show();
            $('#aw-pickup-times-content').hide();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: self.requestData({
                    action: 'aw_fulfillment_get_pickup_times',
                    nonce: awFulfillment.nonce,
                    order_id: this.currentOrderId,
                    rate_code: rateCode,
                    signed_key: signedKey
                }),
                success: function(response) {
                    $('#aw-pickup-times-loading').hide();

                    if (response.success && response.data.pickup_times) {
                        self.renderPickupTimes(response.data.pickup_times, !!response.data.is_instant);
                        $('#aw-pickup-times-content').show();
                    } else {
                        // Use default times or hide section
                        $('#aw-pickup-times-wrapper').hide();
                    }
                },
                error: function() {
                    $('#aw-pickup-times-loading').hide();
                    $('#aw-pickup-times-wrapper').hide();
                }
            });
        },

        /**
         * Render pickup times grid
         *
         * @param {Array}   pickupData
         * @param {boolean} isInstant Paxel Instant: one slot (today, now to now + 2 h)
         *                            and no day to pick, so the date row is hidden.
         */
        renderPickupTimes: function(pickupData, isInstant) {
            var self = this;
            var $dateSelect = $('#aw-pickup-date');
            var $timeSlotsGrid = $('#aw-time-slots-grid');

            // Clear existing options
            $dateSelect.empty();
            $timeSlotsGrid.empty();
            $('#aw-selected-pickup-time').val('');

            $dateSelect.closest('.aw-form-group').toggle(!isInstant);
            $('#aw-pickup-instant-note').toggle(!!isInstant);

            if (!pickupData || !pickupData.length) {
                return;
            }

            // Get first logistic's dates (or iterate if multiple)
            var dates = [];
            var timeSlotsByDate = {};

            pickupData.forEach(function(logistic) {
                if (logistic.dates && logistic.dates.length > 0) {
                    logistic.dates.forEach(function(dateInfo) {
                        if (!timeSlotsByDate[dateInfo.date]) {
                            dates.push({
                                date: dateInfo.date,
                                day_name: dateInfo.day_name,
                                date_formatted: dateInfo.date_formatted
                            });
                            timeSlotsByDate[dateInfo.date] = dateInfo.time_slots || [];
                        }
                    });
                }
            });

            // Populate date dropdown
            dates.forEach(function(dateInfo, index) {
                var optionText = dateInfo.day_name + ', ' + dateInfo.date_formatted;
                $dateSelect.append('<option value="' + dateInfo.date + '" data-index="' + index + '">' + optionText + '</option>');
            });

            // Render time slots for first date
            if (dates.length > 0) {
                self.renderTimeSlotsForDate(dates[0].date, timeSlotsByDate[dates[0].date]);
            }

            // Store time slots data for date change
            $dateSelect.data('time-slots', timeSlotsByDate);

            // Initialize pickup time handlers
            this.initPickupTimeHandlers();
        },

        /**
         * Render time slots for a specific date
         */
        renderTimeSlotsForDate: function(date, timeSlots) {
            var self = this;
            var $timeSlotsGrid = $('#aw-time-slots-grid');
            $timeSlotsGrid.empty();

            if (!timeSlots || !timeSlots.length) {
                $timeSlotsGrid.html('<p class="aw-no-pickup-times">Tidak ada slot waktu tersedia untuk tanggal ini.</p>');
                return;
            }

            var firstAvailable = true;
            timeSlots.forEach(function(slot) {
                if (!slot.available) return;

                var isCutoff = slot.is_cutoff || false;
                var slotClass = 'aw-time-slot' + (isCutoff ? ' aw-cutoff' : '');

                // Auto-select first available slot
                if (firstAvailable && !isCutoff) {
                    slotClass += ' selected';
                    $('#aw-selected-pickup-time').val(slot.start_at);
                    firstAvailable = false;
                }

                var html = '<label class="' + slotClass + '">' +
                    '<input type="radio" name="aw_pickup_time" ' +
                        'value="' + self.escapeHtml(slot.start_at) + '" ' +
                        'data-time-range="' + self.escapeHtml(slot.time_range || '') + '" ' +
                        'data-end-at="' + self.escapeHtml(slot.end_at || '') + '" ' +
                        'data-date="' + date + '"' +
                        (isCutoff ? ' disabled' : '') + '>' +
                    '<span class="aw-time-slot-display">' +
                        self.escapeHtml(slot.time_range || slot.start_at);

                if (isCutoff) {
                    html += '<small class="aw-cutoff-label">(Cut-off)</small>';
                }

                html += '</span></label>';

                $timeSlotsGrid.append(html);
            });
        },

        /**
         * Initialize pickup time handlers
         */
        initPickupTimeHandlers: function() {
            var self = this;

            // Handle date selection change
            $('#aw-pickup-date').off('change').on('change', function() {
                var selectedDate = $(this).val();
                var timeSlotsByDate = $(this).data('time-slots');

                if (timeSlotsByDate && timeSlotsByDate[selectedDate]) {
                    self.renderTimeSlotsForDate(selectedDate, timeSlotsByDate[selectedDate]);
                }
            });

            // Handle time slot selection
            $(document).off('click', '.aw-time-slot:not(.aw-cutoff)').on('click', '.aw-time-slot:not(.aw-cutoff)', function() {
                $('.aw-time-slot').removeClass('selected');
                $(this).addClass('selected');

                var $radio = $(this).find('input[type="radio"]');
                $radio.prop('checked', true);
                $('#aw-selected-pickup-time').val($radio.val());
            });
        },

        /**
         * Whether a fulfillment rate is Paxel Instant (rate code PAXEL_INSTANT on
         * both the Paxel Official lane and Everpro).
         *
         * @param {Object} rate
         * @return {boolean}
         */
        isPaxelInstantRate: function(rate) {
            var code = rate ? String(rate.rate_code || rate.service_code || '') : '';
            return code.toUpperCase() === 'PAXEL_INSTANT';
        },

        /**
         * Pre-submission validation shared by the confirmation popup gate and createAwb().
         *
         * @return {boolean} True when the shipment can be submitted.
         */
        validateBeforeCreate: function() {
            // No kecamatan: the server refuses (receiver_area_missing), so send the
            // merchant straight to the Penerima editor instead
            if (this.receiverData && !this.receiverData.district) {
                var i18n = awFulfillment.i18n || {};
                alert(i18n.receiver_area_missing_create || 'Kecamatan penerima belum diisi. Pilih Kecamatan dan Kelurahan di kotak Penerima, lalu Simpan sebelum membuat resi.');
                this.enterReceiverEdit('district');
                return false;
            }

            if (!this.selectedRate) {
                alert(awFulfillment.i18n.select_rate);
                return false;
            }

            // Validate pickup time if PICKUP is selected and pickup times section exists.
            // Paxel Instant: the slot is optional (the server books it from now).
            var shipmentType = $('#aw-shipment-type').val();
            if (shipmentType === 'PICKUP' && $('#aw-pickup-times-wrapper').is(':visible')
                && !this.isPaxelInstantRate(this.selectedRate)) {
                var pickupTime = $('#aw-selected-pickup-time').val() || $('#aw-pickup-time').val();
                if (!pickupTime) {
                    alert(awFulfillment.i18n.select_pickup_time || 'Silakan pilih waktu penjemputan');
                    return false;
                }
            }

            return true;
        },

        /**
         * Whether the confirmation popup should recommend enabling insurance.
         * True when the product value far outweighs the shipping cost.
         *
         * @return {boolean}
         */
        shouldRecommendInsurance: function() {
            // Already insured (either toggled on, or auto-enabled because the
            // customer paid for insurance at checkout)
            if (this.insuranceChecked) return false;
            if (!this.selectedRate) return false;

            var shippingCost = this.getSelectedShippingCost();
            if (shippingCost <= 0) return false;

            var multiplier = parseInt(awFulfillment.insurance_recommend_multiplier) || 10;

            return this.orderTotalValue > (shippingCost * multiplier);
        },

        /**
         * Effective shipping cost of the selected rate (post-discount, pre-coupon).
         * Mirrors the calculation in updateCostSummary().
         *
         * @return {number}
         */
        getSelectedShippingCost: function() {
            if (!this.selectedRate) return 0;

            return parseInt(
                this.selectedRate.discounted_price ||
                this.selectedRate.price ||
                this.selectedRate.cost ||
                0
            ) || 0;
        },

        /**
         * Open the pre-AWB confirmation popup.
         *
         * @param {boolean} showInsurance Whether to show the insurance recommendation.
         */
        openAwbConfirmModal: function(showInsurance) {
            $('#aw-awbc-dont-show').prop('checked', false);

            // The weight the resi is booked on: the scale should not show more
            var $weight = $('#aw-awbc-weight');
            if (this.orderWeight && this.orderWeight.total > 0) {
                var i18n = awFulfillment.i18n || {};
                $weight.text((i18n.awbc_weight || 'Berat yang didaftarkan ke kurir: %s kg. Bila timbangan lebih berat, kurir dapat menagih selisih ongkir.')
                    .replace('%s', this.formatWeight(this.orderWeight.total))).show();
            } else {
                $weight.hide().text('');
            }

            if (showInsurance) {
                // Round - total_value is a float and formatNumber() only groups digits
                $('#aw-awbc-value').text('Rp ' + this.formatNumber(Math.round(this.orderTotalValue)));
                $('#aw-awbc-shipping').text('Rp ' + this.formatNumber(this.getSelectedShippingCost()));
                $('#aw-awbc-insurance-block').show();
            } else {
                $('#aw-awbc-insurance-block').hide();
            }

            $('#aw-awb-confirm-modal').show();
        },

        /**
         * Close the pre-AWB confirmation popup (rate modal stays open underneath)
         */
        closeAwbConfirmModal: function() {
            $('#aw-awb-confirm-modal').hide();
        },

        /**
         * Snooze the confirmation popup for 7 days for the current user
         */
        dismissAwbConfirm: function() {
            // Apply locally right away so the current session honours it without
            // waiting for the round trip
            awFulfillment.awb_confirm_dismissed = true;

            $.post(awFulfillment.ajax_url, {
                action: 'aw_dismiss_awb_confirm',
                nonce: awFulfillment.nonce
            });
        },

        /**
         * Create AWB
         */
        createAwb: function() {
            var self = this;

            if (!this.validateBeforeCreate()) return;

            var shipmentType = $('#aw-shipment-type').val();
            var pickupTime = $('#aw-selected-pickup-time').val() || $('#aw-pickup-time').val();

            var $btn = $('#aw-create-awb-btn');
            $btn.prop('disabled', true).text(awFulfillment.i18n.creating);

            // Get additional rate data
            var $selectedRateItem = $('.aw-rate-item.selected');
            var rateCode = $selectedRateItem.data('rate-code') || '';
            var signedKey = $selectedRateItem.data('signed-key') || '';

            var ajaxData = {
                action: 'aw_fulfillment_create_shipment',
                nonce: awFulfillment.nonce,
                order_id: this.currentOrderId,
                rate: JSON.stringify(this.selectedRate),
                rate_code: rateCode,
                signed_key: signedKey,
                shipment_type: shipmentType,
                payment_type: $('#aw-payment-type').val(),
                insurance: this.insuranceChecked ? 1 : 0
            };

            if (this.appliedCoupon) {
                ajaxData.coupon_code = this.appliedCoupon.code;
            }

            if (shipmentType === 'PICKUP' && pickupTime) {
                ajaxData.pickup_time = pickupTime;
            }

            // Send COD state for integrators that support it
            if (this.isCod) {
                ajaxData.is_cod = 1;
                // Same amount as Pengiriman Massal and the COD rate quote
                ajaxData.cod_price = this.orderCodValue || 0;
            }

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: self.requestData(ajaxData),
                success: function(response) {
                    if (response.success) {
                        // The API accepted the shipment order (AWB, waiting AWB or
                        // pending payment) - companion plugins sync their own UI
                        $(document).trigger('aw_fulfillment:shipment_created', [self.currentOrderId, response.data]);

                        // Check if this is a pending payment (Pay Now flow)
                        if (response.data.status === 'PENDING_PAYMENT' && (response.data.payment_url || response.data.qr_string)) {
                            // Close rate modal
                            $('#aw-rate-modal').hide();

                            // Update the order row column to "Pending Payment" in place
                            // (no page refresh) so the Complete Payment button is available.
                            self.renderPendingPaymentColumn(self.currentOrderId, response.data);

                            // Open payment pending modal instead of alert
                            self.openPaymentPendingModal(response.data);
                            return;
                        }

                        // Close modal and refresh page (normal success flow)
                        $('#aw-rate-modal').hide();

                        if (response.data.payment_url) {
                            // Redirect to payment (fallback)
                            window.open(response.data.payment_url, '_blank');
                        }

                        // Refresh the page to show updated status
                        location.reload();
                    } else {
                        // Check for specific error codes
                        var errorCode = response.data.code || '';
                        var errorMessage = response.data.message || awFulfillment.i18n.error;

                        // Negative balance (arrears from selisih-ongkir adjustment):
                        // ALL payment types are blocked by the API until the debt is
                        // settled — offer settlement top-up only, never Bayar Langsung.
                        if (errorCode === 'negative_balance' || errorMessage.indexOf('Saldo Anda minus') !== -1) {
                            if (response.data.available_balance !== undefined || response.data.debt !== undefined) {
                                self.currentBalance = response.data.available_balance || 0;
                                self.balanceLoaded = true;
                                self.openNegativeBalanceModal({
                                    available_balance: response.data.available_balance || 0,
                                    debt: response.data.debt || 0,
                                    minimum_topup: response.data.minimum_topup || 10000,
                                    last_adjustment: response.data.last_adjustment || null
                                });
                            } else {
                                self.showCreateAwbError(errorMessage, true);
                            }
                            return;
                        }

                        // Also check message for insufficient balance text
                        if (errorCode === 'insufficient_balance' || errorMessage.indexOf('Saldo tidak cukup') !== -1) {
                            // Show insufficient balance modal if we have balance data
                            if (response.data.available_balance !== undefined || response.data.shortage !== undefined) {
                                self.openInsufficientBalanceModal({
                                    available_balance: response.data.available_balance || 0,
                                    shipping_cost: response.data.shipping_cost || 0,
                                    admin_fee: response.data.admin_fee || 0,
                                    // API sends required_amount (total_required kept as legacy fallback)
                                    total_required: response.data.required_amount || response.data.total_required || 0,
                                    shortage: response.data.shortage || 0
                                });
                            } else {
                                // No balance data, show error and disable button
                                self.showCreateAwbError(errorMessage, true);
                            }
                            return;
                        }

                        // Handle not eligible (KYC required, suspended, etc.)
                        if (errorCode === 'not_eligible') {
                            var msg = errorMessage;

                            // If redirect URL provided, offer to go there
                            if (response.data.redirect_url) {
                                if (confirm(msg + '\n\nApakah Anda ingin melanjutkan verifikasi?')) {
                                    window.open(response.data.redirect_url, '_blank');
                                }
                            } else {
                                self.showCreateAwbError(msg, false);
                            }
                            return;
                        }

                        // Receiver without a kecamatan: open the Penerima editor on it
                        if (errorCode === 'receiver_area_missing') {
                            self.showCreateAwbError(errorMessage, false);
                            self.enterReceiverEdit('district');
                            return;
                        }

                        // Handle invalid_signed_key error
                        if (errorCode === 'invalid_signed_key') {
                            self.showCreateAwbError(errorMessage + ' Silakan pilih ulang layanan pengiriman.', false);
                            // Deselect rate to force user to re-select
                            $('.aw-rate-item').removeClass('selected');
                            self.selectedRate = null;
                            $('#aw-create-awb-btn').prop('disabled', true);
                            $('#aw-cost-summary').hide();
                            return;
                        }

                        // Generic error (e.g. the integrator refused the AWB) - show it
                        // in the modal with Contact Support
                        self.showCreateAwbError(errorMessage, false);
                    }
                },
                error: function() {
                    self.showCreateAwbError(awFulfillment.i18n.error, false);
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-clipboard"></span> Buat AWB');
                }
            });
        },

        /**
         * Open insufficient balance modal
         */
        openInsufficientBalanceModal: function(data) {
            // Store context for retry
            $('#aw-ib-order-id').val(this.currentOrderId);
            $('#aw-ib-rate-data').val(JSON.stringify(this.selectedRate));
            $('#aw-ib-shipment-type').val($('#aw-shipment-type').val());
            $('#aw-ib-pickup-time').val($('#aw-pickup-time').val());

            // Populate balance breakdown
            $('#aw-ib-available-balance').text('Rp ' + this.formatNumber(data.available_balance || 0));
            $('#aw-ib-shipping-cost').text('Rp ' + this.formatNumber(data.shipping_cost || 0));

            if (data.admin_fee > 0) {
                $('#aw-ib-admin-fee').text('Rp ' + this.formatNumber(data.admin_fee));
                $('#aw-ib-fee-row').show();
            } else {
                $('#aw-ib-fee-row').hide();
            }

            $('#aw-ib-total-required').text('Rp ' + this.formatNumber(data.total_required || 0));
            $('#aw-ib-shortage').text('Rp ' + this.formatNumber(data.shortage || 0));

            // Reset quick topup selection
            $('.aw-quick-topup-btn').removeClass('selected');
            $('#aw-ib-custom-amount').val('');

            // Pre-select the minimum needed (rounded up to nearest option)
            var shortage = data.shortage || 0;
            var preselect = 50000;
            if (shortage > 50000) preselect = 100000;
            if (shortage > 100000) preselect = 200000;
            if (shortage > 200000) preselect = 500000;
            if (shortage > 500000) preselect = shortage + 10000; // Custom amount

            if (preselect <= 500000) {
                $('.aw-quick-topup-btn[data-amount="' + preselect + '"]').addClass('selected');
            } else {
                $('#aw-ib-custom-amount').val(preselect);
            }

            // Bayar Langsung is not an option while the balance is negative —
            // the API blocks pay_now too until the arrears are settled.
            if ((data.available_balance || 0) < 0) {
                $('#aw-ib-pay-now-btn').hide();
            } else {
                $('#aw-ib-pay-now-btn').show();
            }

            // Hide rate modal and show insufficient balance modal
            $('#aw-rate-modal').hide();
            $('#aw-insufficient-balance-modal').show();
        },

        /**
         * Open negative balance (arrears) modal
         * All shipment creation is blocked until the debt is settled by top-up.
         */
        openNegativeBalanceModal: function(data) {
            var debt = data.debt || Math.abs(data.available_balance || 0);
            var minTopup = Math.max(10000, data.minimum_topup || debt);

            $('#aw-nb-current-balance').text('- Rp ' + this.formatNumber(Math.abs(data.available_balance || 0)));
            $('#aw-nb-debt').text('Rp ' + this.formatNumber(debt));
            $('#aw-nb-minimum-topup').text('Rp ' + this.formatNumber(minTopup));

            // "Why am I negative" context from the latest selisih-ongkir adjustment
            var adj = data.last_adjustment;
            if (adj && (adj.reason || adj.airwaybill)) {
                $('#aw-nb-adjustment-reason').text(adj.reason || '');
                var metaParts = [];
                if (adj.airwaybill) metaParts.push('Resi: ' + adj.airwaybill);
                if (adj.amount) metaParts.push('Rp ' + this.formatNumber(adj.amount));
                if (adj.date) metaParts.push(new Date(adj.date).toLocaleDateString('id-ID'));
                $('#aw-nb-adjustment-meta').text(metaParts.join(' • '));
                $('#aw-nb-adjustment-info').show();
            } else {
                $('#aw-nb-adjustment-info').hide();
            }

            // Settlement amount suggestions: exact settle + settle-and-reload
            var self = this;
            var exact = Math.ceil(minTopup / 1000) * 1000; // topup input steps by 1000
            var suggestions = [exact, exact + 50000, exact + 100000];
            $('.aw-nb-quick-btn').each(function(index) {
                var amount = suggestions[index];
                $(this).attr('data-amount', amount)
                    .data('amount', amount)
                    .text('Rp ' + self.formatNumber(amount))
                    .removeClass('selected');
            });
            // Pre-select the exact settlement amount
            $('.aw-nb-quick-btn').first().addClass('selected');
            $('#aw-nb-custom-amount').val('').attr('min', exact)
                .attr('placeholder', 'Minimum ' + this.formatNumber(exact));

            // Hide other modals and show the arrears modal
            $('#aw-rate-modal').hide();
            $('#aw-insufficient-balance-modal').hide();
            $('#aw-negative-balance-modal').show();
        },

        /**
         * Get selected settlement top-up amount from the negative balance modal
         */
        getNegativeTopupAmount: function() {
            var minTopup = parseInt($('#aw-nb-custom-amount').attr('min')) || 10000;

            var $selectedBtn = $('.aw-nb-quick-btn.selected');
            if ($selectedBtn.length) {
                return parseInt($selectedBtn.attr('data-amount')) || 0;
            }

            var customAmount = parseInt($('#aw-nb-custom-amount').val());
            if (customAmount && customAmount >= minTopup) {
                return customAmount;
            }

            return 0;
        },

        /**
         * Handle settlement top-up from the negative balance modal.
         * Reuses the wallet top-up flow; the credit automatically nets out the
         * debt because the balance is a single number.
         */
        handleNegativeBalanceTopup: function() {
            var amount = this.getNegativeTopupAmount();
            var minTopup = parseInt($('#aw-nb-custom-amount').attr('min')) || 10000;

            if (!amount || amount < minTopup) {
                alert('Nominal pelunasan minimal Rp ' + this.formatNumber(minTopup) + ' (sebesar tunggakan Anda)');
                return;
            }

            var $btn = $('#aw-nb-topup-btn');
            $btn.prop('disabled', true).text('Memproses...');

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_shipping_create_topup',
                    _wpnonce: awFulfillment.wallet_nonce,
                    amount: amount
                },
                success: function(response) {
                    if (response.success && response.data.payment_url) {
                        // Continue payment in the wallet UI (QR + status polling)
                        window.location.href = awFulfillment.fulfillment_settings_url;
                    } else {
                        alert((response.data && response.data.message) || 'Gagal membuat topup');
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan. Silakan coba lagi.');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-yes-alt"></span> Lunasi Sekarang');
                }
            });
        },

        /**
         * Get selected topup amount
         */
        getTopupAmount: function() {
            var selectedBtn = $('.aw-quick-topup-btn.selected');
            if (selectedBtn.length) {
                return parseInt(selectedBtn.data('amount'));
            }

            var customAmount = parseInt($('#aw-ib-custom-amount').val());
            if (customAmount && customAmount >= 10000) {
                return customAmount;
            }

            return 0;
        },

        /**
         * Handle topup now button
         */
        handleTopupNow: function() {
            var amount = this.getTopupAmount();

            if (!amount || amount < 10000) {
                alert('Silakan pilih atau masukkan nominal topup (minimum Rp 10.000)');
                return;
            }

            var $btn = $('#aw-ib-topup-btn');
            $btn.prop('disabled', true).text('Memproses...');

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_shipping_create_topup',
                    _wpnonce: awFulfillment.wallet_nonce,
                    amount: amount
                },
                success: function(response) {
                    if (response.success && response.data.payment_url) {
                        // Redirect to fulfillment settings page for proper wallet management
                        window.location.href = awFulfillment.fulfillment_settings_url;
                    } else {
                        alert(response.data.message || 'Gagal membuat topup');
                    }
                },
                error: function() {
                    alert('Terjadi kesalahan. Silakan coba lagi.');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-plus"></span> Topup Sekarang');
                }
            });
        },

        /**
         * Handle pay now button (use Duitku for direct payment)
         */
        handlePayNow: function() {
            // Close insufficient balance modal
            $('#aw-insufficient-balance-modal').hide();

            // Re-open rate modal and set payment type to pay_now
            $('#aw-rate-modal').show();
            $('#aw-payment-type').val('pay_now');

            // Trigger the AWB creation
            this.createAwb();
        },

        /**
         * Replace an order row's "Resi" column with the Pending Payment state
         * in place (no page reload). Mirrors the server-rendered PENDING_PAYMENT
         * markup in class-fulfillment-orders.php so the Complete Payment button works.
         * @param {number|string} orderId - WooCommerce order ID
         * @param {object} data - Response data from createAwb (pending payment)
         */
        renderPendingPaymentColumn: function(orderId, data) {
            if (!orderId) {
                return;
            }

            // Locate the current column wrapper for this order (initial/expired/etc.)
            var wrapperClasses = [
                '.aw-fulfillment-empty',
                '.aw-fulfillment-expired',
                '.aw-fulfillment-pending',
                '.aw-fulfillment-waiting',
                '.aw-fulfillment-shipped'
            ];
            var selector = wrapperClasses.map(function(cls) {
                return cls + '[data-order-id="' + orderId + '"]';
            }).join(', ');
            var $existing = $(selector).first();
            if (!$existing.length) {
                return; // Column cell not on screen (e.g. different view) - nothing to update
            }

            // Build the Pending Payment markup with jQuery (safe attribute handling)
            var $wrap = $('<div>', { 'class': 'aw-fulfillment-pending' })
                .attr('data-order-id', orderId);

            $('<span>', { 'class': 'aw-badge aw-badge-pending', text: 'Pending Payment' })
                .appendTo($wrap);

            $('<button>', { type: 'button', 'class': 'button button-small aw-complete-payment', text: 'Complete Payment' })
                .attr('data-order-id', orderId)
                .attr('data-api-order-id', data.order_id || '')
                .attr('data-reference-id', data.reference_id || '')
                .attr('data-payment-url', data.payment_url || '')
                .attr('data-qr-string', data.qr_string || '')
                .attr('data-payment-expires', data.payment_expires_at || '')
                .attr('data-shipping-cost', data.shipping_cost || 0)
                .attr('data-insurance-price', data.insurance_price || 0)
                .attr('data-admin-fee', data.admin_fee || 0)
                .css('margin-top', '5px')
                .appendTo($wrap);

            $existing.replaceWith($wrap);
        },

        /**
         * Permanently dismiss an expired shipment.
         *
         * Server-side this deletes the dead fulfillment meta, so on success the
         * column is rebuilt as the plain create-shipment state rather than merely
         * hiding the badge until the next page load.
         *
         * @param {jQuery} $btn - the clicked dismiss (x) button
         */
        /**
         * The plain "no shipment" column cell. The Generate Resi button is only
         * added when the order status is eligible (Syarat Generate Resi).
         *
         * @param {number} orderId
         * @param {boolean} canGenerate
         * @return {jQuery}
         */
        buildEmptyColumn: function(orderId, canGenerate) {
            var $wrap = $('<div>', { 'class': 'aw-fulfillment-empty' })
                .attr('data-order-id', orderId);

            if (canGenerate) {
                $('<button>', {
                    type: 'button',
                    'class': 'button button-primary button-small aw-create-shipment',
                    text: awFulfillment.i18n.create_shipment || 'Generate Resi'
                }).attr('data-order-id', orderId).appendTo($wrap);
            }

            return $wrap;
        },

        /**
         * Open the "Batalkan Pengiriman" popup for a "Menunggu Resi" order, or one
         * whose resi is generated but not yet picked up (the button carries data-awb).
         *
         * @param {jQuery} $btn - the clicked .aw-cancel-shipment button
         */
        openCancelModal: function($btn) {
            var $modal = $('#aw-cancel-shipment-modal');
            if (!$modal.length) {
                return;
            }

            this.cancelOrderId = $btn.data('order-id');
            this.cancelBusy = false;

            $('#aw-cancel-order-number').text('#' + ($btn.data('order-number') || this.cancelOrderId));
            $('#aw-cancel-courier').text($btn.data('courier') || '-');

            // A generated resi gets cancelled too: say so, and drop the reasons that
            // only make sense while still waiting for it
            var awb = String($btn.data('awb') || '');
            $('#aw-cancel-awb').text(awb);
            $('#aw-cancel-awb-note').toggle(awb !== '');
            $('#aw-cancel-reason option[data-waiting-only]').prop('hidden', awb !== '').prop('disabled', awb !== '');

            $('#aw-cancel-reason').prop('selectedIndex', 0);
            $('#aw-cancel-reason-other').val('').hide();
            $('#aw-cancel-error').hide().text('');
            $('#aw-cancel-confirm').prop('disabled', false).text(awFulfillment.i18n.cancel_confirm);

            $modal.show();
        },

        closeCancelModal: function() {
            // Keep the popup up while the cancel request is in flight
            if (this.cancelBusy) {
                return;
            }
            $('#aw-cancel-shipment-modal').hide();
            this.cancelOrderId = null;
        },

        /**
         * Send the cancel request. On success the order is back to its previous
         * status, so the page is reloaded to show the new status + column.
         */
        submitCancel: function() {
            var self = this;
            var orderId = this.cancelOrderId;
            if (!orderId || this.cancelBusy) {
                return;
            }

            var reason = $('#aw-cancel-reason').val();
            if (reason === 'other') {
                reason = $.trim($('#aw-cancel-reason-other').val());
                if (!reason) {
                    $('#aw-cancel-error').text(awFulfillment.i18n.cancel_reason_required).show();
                    $('#aw-cancel-reason-other').trigger('focus');
                    return;
                }
            }

            var $modal = $('#aw-cancel-shipment-modal');
            var $confirm = $('#aw-cancel-confirm');
            this.cancelBusy = true;
            $('#aw-cancel-error').hide().text('');
            $confirm.prop('disabled', true).text(awFulfillment.i18n.cancel_processing);

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_cancel_shipment',
                    nonce: awFulfillment.nonce,
                    order_id: orderId,
                    reason: reason
                },
                success: function(response) {
                    // The shared overlay handler may have hidden the popup meanwhile:
                    // bring it back so the outcome is always seen
                    $modal.show();

                    if (!response.success) {
                        self.cancelBusy = false;
                        $confirm.prop('disabled', false).text(awFulfillment.i18n.cancel_confirm);
                        $('#aw-cancel-error')
                            .text((response.data && response.data.message) || awFulfillment.i18n.error)
                            .show();
                        return;
                    }

                    // Swap the cell right away, then reload for the order status column
                    $('.aw-fulfillment-waiting[data-order-id="' + orderId + '"], .aw-fulfillment-shipped[data-order-id="' + orderId + '"]').replaceWith(
                        self.buildEmptyColumn(orderId, response.data && response.data.can_generate)
                    );
                    $confirm.text(awFulfillment.i18n.cancel_success);
                    setTimeout(function() {
                        window.location.reload();
                    }, 800);
                },
                error: function() {
                    $modal.show();
                    self.cancelBusy = false;
                    $confirm.prop('disabled', false).text(awFulfillment.i18n.cancel_confirm);
                    $('#aw-cancel-error').text(awFulfillment.i18n.error).show();
                }
            });
        },

        dismissExpired: function($btn) {
            var self = this;
            var orderId = $btn.data('order-id');
            if (!orderId || $btn.prop('disabled')) {
                return;
            }

            $btn.prop('disabled', true);

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_dismiss_expired',
                    nonce: awFulfillment.nonce,
                    order_id: orderId
                },
                success: function(response) {
                    if (!response.success) {
                        $btn.prop('disabled', false);
                        alert((response.data && response.data.message) || awFulfillment.i18n.error);
                        return;
                    }

                    $btn.closest('.aw-fulfillment-expired').replaceWith(
                        self.buildEmptyColumn(orderId, response.data && response.data.can_generate)
                    );
                },
                error: function() {
                    $btn.prop('disabled', false);
                    alert(awFulfillment.i18n.error);
                }
            });
        },

        /**
         * Open payment pending modal
         * @param {object} data - Response data from createAwb with pending payment
         */
        openPaymentPendingModal: function(data) {
            // Check if payment has already expired before opening modal
            if (data.payment_expires_at) {
                var expiryTime = new Date(data.payment_expires_at).getTime();
                var now = new Date().getTime();
                if (expiryTime < now) {
                    // Payment expired - show alert and refresh page
                    alert(awFulfillment.i18n.payment_expired || 'Pembayaran telah kedaluwarsa. Silakan buat AWB baru.');
                    location.reload();
                    return;
                }
            }

            // Populate modal fields
            $('#aw-pp-order-id').text(data.order_id || '-');
            $('#aw-pp-reference-id').text(data.reference_id || '-');
            $('#aw-pp-shipping-cost').text('Rp ' + this.formatNumber(data.shipping_cost || 0));
            if (data.insurance_price > 0) {
                $('#aw-pp-insurance-fee').text('Rp ' + this.formatNumber(data.insurance_price));
                $('#aw-pp-insurance-row').show();
            } else {
                $('#aw-pp-insurance-row').hide();
            }
            $('#aw-pp-admin-fee').text('Rp ' + this.formatNumber(data.admin_fee || 0));
            $('#aw-pp-total-amount').text('Rp ' + this.formatNumber(data.total_amount || 0));

            // Format expiry date
            if (data.payment_expires_at) {
                var expiryDate = new Date(data.payment_expires_at);
                var options = {
                    weekday: 'long',
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                    timeZone: 'Asia/Jakarta'
                };
                $('#aw-pp-expires-at').text(expiryDate.toLocaleString('id-ID', options) + ' WIB');
            } else {
                $('#aw-pp-expires-at').text('-');
            }

            // Store hidden fields for status checking
            $('#aw-pp-hidden-order-id').val(data.order_id || '');
            $('#aw-pp-hidden-reference-id').val(data.reference_id || '');
            $('#aw-pp-hidden-payment-url').val(data.payment_url || '');

            // Render QRIS QR code directly in the modal (scan-to-pay).
            // Falls back to the "Buka Halaman Pembayaran" button when no QR is available.
            this.renderPaymentQr(data.qr_string || '');

            // Reset status display
            $('#aw-payment-status-display').hide();
            $('#aw-pp-status-checking, #aw-pp-status-success, #aw-pp-status-pending, #aw-pp-status-error').hide();

            // Show the modal
            $('#aw-payment-pending-modal').show();
        },

        /**
         * Render the QRIS QR code inside the payment pending modal.
         * @param {string} qrString - Raw QRIS payload returned by Duitku
         */
        renderPaymentQr: function(qrString) {
            var $qrWrap = $('#aw-pp-qr-wrap');
            var $openBtn = $('#aw-pp-open-payment-btn');
            var canvas = document.getElementById('aw-pp-qr-canvas');

            if (qrString && typeof QRious !== 'undefined' && canvas) {
                try {
                    new QRious({
                        element: canvas,
                        value: String(qrString),
                        size: 220,
                        level: 'M',
                        background: '#ffffff',
                        foreground: '#000000'
                    });
                    $qrWrap.show();
                    $openBtn.hide();
                    return;
                } catch (e) {
                    if (window.console && console.error) {
                        console.error('AgenWebsite: QR render failed', e);
                    }
                }
            }

            // Fallback: no QR string (or QRious unavailable) -> use the open-payment-page button
            $qrWrap.hide();
            $openBtn.show();
        },

        /**
         * Close payment pending modal and clear polling
         */
        closePaymentPendingModal: function() {
            // Clear any polling interval
            if (this.paymentStatusPollInterval) {
                clearInterval(this.paymentStatusPollInterval);
                this.paymentStatusPollInterval = null;
            }

            // Hide modal
            $('#aw-payment-pending-modal').hide();
        },

        /**
         * Check payment status via AJAX
         */
        checkPaymentStatus: function() {
            var orderId = $('#aw-pp-hidden-order-id').val();

            if (!orderId) {
                return;
            }

            // Show status display with checking state (info: waiting for API response)
            $('#aw-payment-status-display').show();
            $('#aw-pp-status-checking').show();
            $('#aw-pp-status-success, #aw-pp-status-pending, #aw-pp-status-error').hide();

            // Put the check button into a loading state while waiting for the API
            var $checkBtn = $('#aw-pp-check-status-btn');
            var checkBtnHtml = $checkBtn.html();
            $checkBtn.prop('disabled', true)
                .html('<span class="spinner is-active" style="float:none;width:16px;height:16px;margin:0 4px 0 0;vertical-align:middle;"></span> Memeriksa...');

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_check_payment_status',
                    nonce: awFulfillment.nonce,
                    order_id: orderId
                },
                success: function(response) {
                    $('#aw-pp-status-checking').hide();

                    if (response.success) {
                        var status = response.data.payment_status || '';

                        if (status === 'payment_received' || status === 'completed' || status === 'processing') {
                            // Payment successful
                            $('#aw-pp-status-success').show();
                            if (response.data.airwaybill) {
                                // Show the airwaybill number
                                $('#aw-pp-awb-number').text(response.data.airwaybill);
                            } else {
                                // Airwaybill not yet generated
                                $('#aw-pp-awb-number').text('Menunggu Resi');
                            }

                            // Auto-refresh page after 2 seconds
                            setTimeout(function() {
                                location.reload();
                            }, 2000);
                        } else if (status === 'pending_payment') {
                            // Still pending
                            $('#aw-pp-status-pending').show();
                        } else if (status === 'expired') {
                            // Payment expired - show specific message and offer to create new AWB
                            $('#aw-pp-status-error').show();
                            $('#aw-pp-error-message').text('Pembayaran telah kedaluwarsa. Silakan tutup modal ini dan klik "Buat AWB Baru" untuk membuat pengiriman baru.');

                            // Auto-refresh page after 3 seconds
                            setTimeout(function() {
                                location.reload();
                            }, 3000);
                        } else if (status === 'failed') {
                            // Payment failed
                            $('#aw-pp-status-error').show();
                            $('#aw-pp-error-message').text('Pembayaran gagal. Silakan hubungi tim support.');
                        } else {
                            // Unknown status - show as pending
                            $('#aw-pp-status-pending').show();
                        }
                    } else {
                        // Error from server
                        $('#aw-pp-status-error').show();
                        $('#aw-pp-error-message').text(response.data.message || 'Gagal memeriksa status pembayaran.');
                    }
                },
                error: function() {
                    $('#aw-pp-status-checking').hide();
                    $('#aw-pp-status-error').show();
                    $('#aw-pp-error-message').text('Terjadi kesalahan. Silakan coba lagi.');
                },
                complete: function() {
                    // Re-enable check button and restore its original label
                    $checkBtn.prop('disabled', false).html(checkBtnHtml);
                }
            });
        },

        /**
         * Show error message
         */
        showError: function(container, message) {
            $(container)
                .html('<span class="dashicons dashicons-warning"></span> ' + message + this.supportButton(message))
                .show();
        },

        /**
         * Render the rates panel placeholder (empty result or error)
         *
         * @param {string}  message Text to display
         * @param {boolean} isError Whether to offer the Contact Support handoff
         */
        showRatesMessage: function(message, isError) {
            var html = '<span class="dashicons dashicons-warning"></span><p>' + this.escapeHtml(message) + '</p>';

            // No rate list to re-select from - drop a pending re-select so it
            // cannot leak into the next re-fetch
            this.pendingReselectRateCode = null;

            if (isError) {
                html += this.supportButton(message);
            }

            $('#aw-rates-list').hide();
            $('#aw-shipment-type-section').hide();
            $('#aw-payment-type-section').hide();
            $('#aw-rates-empty').html(html).show();
        },

        /**
         * Support handoff URL, prefilled with the error and its context
         */
        supportUrl: function(message) {
            var base = awFulfillment.support_url || 'https://support.agenwebsite.com/?text=';
            var lines = [awFulfillment.i18n.support_intro];

            lines.push('Pesan error: ' + (message || '-'));

            if (this.currentOrderId) {
                lines.push('Order ID: #' + this.currentOrderId);
            }
            if (awFulfillment.site_url) {
                lines.push('Website: ' + awFulfillment.site_url);
            }
            if (awFulfillment.plugin_version) {
                lines.push('Versi Resi: ' + awFulfillment.plugin_version);
            }

            return base + encodeURIComponent(lines.join('\n'));
        },

        /**
         * Contact Support button shown next to an error message
         */
        supportButton: function(message) {
            return '<a href="' + this.escapeHtml(this.supportUrl(message)) + '" ' +
                'class="aw-support-btn" target="_blank" rel="noopener noreferrer">' +
                '<span class="dashicons dashicons-sos"></span>' +
                this.escapeHtml(awFulfillment.i18n.contact_support) +
            '</a>';
        },

        /**
         * Show error message for create AWB action
         * @param {string} message - Error message to display
         * @param {boolean} disableButton - Whether to disable the create AWB button
         */
        /**
         * Open coupon modal
         */
        openCouponModal: function() {
            var self = this;
            $('#aw-coupon-modal').show();

            // Reflect current applied state
            if (this.appliedCoupon) {
                $('#aw-coupon-input-section').hide();
                $('#aw-coupon-applied-state').show();
                $('#aw-coupon-applied-code').text(this.appliedCoupon.code);
                $('#aw-coupon-applied-discount').text('Diskon: Rp ' + this.formatNumber(this.appliedCoupon.discount_amount));
            } else {
                $('#aw-coupon-input-section').show();
                $('#aw-coupon-applied-state').hide();
                $('#aw-coupon-code-input').val('');
                $('#aw-coupon-feedback').hide();
            }

            // Fetch eligible coupons if not already loaded
            if (!this.eligibleCouponsLoaded) {
                this.fetchEligibleCoupons();
            }
        },

        /**
         * Close coupon modal
         */
        closeCouponModal: function() {
            $('#aw-coupon-modal').hide();
        },

        /**
         * Fetch eligible coupons from API
         */
        fetchEligibleCoupons: function() {
            var self = this;
            $('#aw-coupon-loading').show();
            $('#aw-coupon-list').hide();
            $('#aw-coupon-empty').hide();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_get_eligible_coupons',
                    nonce: awFulfillment.nonce
                },
                success: function(response) {
                    $('#aw-coupon-loading').hide();
                    if (response.success && response.data.coupons && response.data.coupons.length > 0) {
                        self.eligibleCoupons = response.data.coupons;
                        self.eligibleCouponsLoaded = true;
                        self.renderEligibleCoupons(response.data.coupons);
                    } else {
                        self.eligibleCoupons = [];
                        self.eligibleCouponsLoaded = true;
                        $('#aw-coupon-empty').show();
                    }
                },
                error: function() {
                    $('#aw-coupon-loading').hide();
                    $('#aw-coupon-empty').show();
                }
            });
        },

        /**
         * Render eligible coupon cards
         */
        renderEligibleCoupons: function(coupons) {
            var self = this;
            var html = '';
            for (var i = 0; i < coupons.length; i++) {
                var coupon = coupons[i];
                var isApplied = self.appliedCoupon && self.appliedCoupon.code === coupon.code;
                var discountText = '';
                if (coupon.discount_type === 'fixed_amount') {
                    discountText = '-Rp ' + self.formatNumber(coupon.discount_amount || coupon.discount_value || 0);
                } else if (coupon.discount_type === 'percentage') {
                    discountText = '-' + (coupon.discount_value || 0) + '%';
                    if (coupon.max_discount) discountText += ' (maks Rp ' + self.formatNumber(coupon.max_discount) + ')';
                } else {
                    discountText = 'GRATIS ONGKIR';
                }

                html += '<div class="aw-coupon-item' + (isApplied ? ' applied' : '') + '" data-coupon-code="' + self.escapeHtml(coupon.code) + '">' +
                    '<div class="aw-coupon-item-left">' +
                        '<div class="aw-coupon-item-code">' + self.escapeHtml(coupon.code) + '</div>' +
                        '<div class="aw-coupon-item-desc">' + self.escapeHtml(coupon.description || coupon.name || '') + '</div>' +
                        '<div class="aw-coupon-item-expiry">Berlaku s/d ' + self.escapeHtml(coupon.expires_at || '') + '</div>' +
                    '</div>' +
                    '<div class="aw-coupon-item-right">' +
                        '<span class="aw-coupon-item-value">' + discountText + '</span>' +
                        (isApplied ? '<span class="aw-coupon-item-applied">Dipakai</span>' : '') +
                    '</div>' +
                '</div>';
            }
            $('#aw-coupon-list').html(html).show();
        },

        /**
         * Validate and apply a coupon code
         */
        validateAndApplyCoupon: function(code) {
            var self = this;
            if (this.couponValidating) return;
            if (!this.selectedRate) return;

            this.couponValidating = true;
            var $feedback = $('#aw-coupon-feedback');
            var $applyBtn = $('#aw-coupon-apply-btn');
            $applyBtn.prop('disabled', true).text('...');
            $feedback.hide();

            var shippingCost = parseInt(this.selectedRate.discounted_price || this.selectedRate.price || this.selectedRate.cost || 0);

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_validate_coupon',
                    nonce: awFulfillment.nonce,
                    coupon_code: code,
                    shipping_cost: shippingCost
                },
                success: function(response) {
                    self.couponValidating = false;
                    $applyBtn.prop('disabled', false).text(awFulfillment.i18n.apply || 'Pakai');

                    if (response.success && response.data.valid) {
                        self.applyCoupon({
                            code: code.toUpperCase(),
                            discount_amount: response.data.discount_amount,
                            discount_type: response.data.discount_type,
                            description: response.data.description || ''
                        });
                        // Show success feedback
                        $feedback.removeClass('error').addClass('success');
                        $feedback.find('.aw-coupon-feedback-icon').html('<span class="dashicons dashicons-yes-alt"></span>');
                        $feedback.find('.aw-coupon-feedback-text').text(awFulfillment.i18n.coupon_applied || 'Kupon berhasil diterapkan');
                        $feedback.show();
                        // Close modal after short delay
                        setTimeout(function() { self.closeCouponModal(); }, 800);
                    } else {
                        var errMsg = (response.data && response.data.message) ? response.data.message : (awFulfillment.i18n.coupon_invalid || 'Kupon tidak valid');
                        $feedback.removeClass('success').addClass('error');
                        $feedback.find('.aw-coupon-feedback-icon').html('<span class="dashicons dashicons-warning"></span>');
                        $feedback.find('.aw-coupon-feedback-text').text(errMsg);
                        $feedback.show();
                    }
                },
                error: function() {
                    self.couponValidating = false;
                    $applyBtn.prop('disabled', false).text(awFulfillment.i18n.apply || 'Pakai');
                    $feedback.removeClass('success').addClass('error');
                    $feedback.find('.aw-coupon-feedback-icon').html('<span class="dashicons dashicons-warning"></span>');
                    $feedback.find('.aw-coupon-feedback-text').text('Gagal memvalidasi kupon');
                    $feedback.show();
                }
            });
        },

        /**
         * Apply coupon to the current session
         */
        applyCoupon: function(couponData) {
            this.appliedCoupon = couponData;

            // Update trigger button style
            $('#aw-coupon-trigger').addClass('has-coupon');
            $('.aw-coupon-trigger-text').text(couponData.code);

            // Re-render eligible coupons to show applied state
            if (this.eligibleCoupons.length > 0) {
                this.renderEligibleCoupons(this.eligibleCoupons);
            }

            // Update applied state in modal
            $('#aw-coupon-input-section').hide();
            $('#aw-coupon-applied-state').show();
            $('#aw-coupon-applied-code').text(couponData.code);
            $('#aw-coupon-applied-discount').text('Diskon: Rp ' + this.formatNumber(couponData.discount_amount));

            // Recalculate cost summary
            this.updateCostSummary();
        },

        /**
         * Remove applied coupon
         */
        removeCoupon: function() {
            this.appliedCoupon = null;

            // Reset trigger button
            $('#aw-coupon-trigger').removeClass('has-coupon');
            $('.aw-coupon-trigger-text').text(awFulfillment.i18n.coupon || 'Kupon');

            // Reset coupon row
            $('#aw-coupon-row').hide();

            // Reset modal state
            $('#aw-coupon-input-section').show();
            $('#aw-coupon-applied-state').hide();
            $('#aw-coupon-code-input').val('');
            $('#aw-coupon-feedback').hide();

            // Re-render eligible coupons to remove applied state
            if (this.eligibleCoupons.length > 0) {
                this.renderEligibleCoupons(this.eligibleCoupons);
            }

            // Reset button text
            $('#aw-create-awb-btn').html('<span class="dashicons dashicons-clipboard"></span> Buat AWB');

            // Recalculate
            this.updateCostSummary();
        },

        showCreateAwbError: function(message, disableButton) {
            var self = this;

            // Create error container if it doesn't exist. It sits under the cost
            // summary; integrators without a payment section (Everpro) have no
            // cost summary at all, so it goes right above the Buat AWB footer.
            var $errorContainer = $('#aw-create-awb-error');
            if (!$errorContainer.length) {
                $errorContainer = $('<div id="aw-create-awb-error" class="aw-error-notice"></div>');
                if ($('#aw-cost-summary').length) {
                    $('#aw-cost-summary').after($errorContainer);
                } else {
                    $errorContainer.addClass('aw-error-notice-standalone');
                    $('#aw-rate-modal .aw-modal-footer').before($errorContainer);
                }
            }

            // Show error message
            $errorContainer.html(
                '<div class="aw-error-content">' +
                    '<span class="dashicons dashicons-warning"></span>' +
                    '<div class="aw-error-body">' +
                        '<span class="aw-error-text">' + self.escapeHtml(message) + '</span>' +
                        self.supportButton(message) +
                    '</div>' +
                '</div>'
            ).show();

            // Scroll to error
            $errorContainer[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });

            // Disable button if needed (e.g., insufficient balance)
            if (disableButton) {
                $('#aw-create-awb-btn').prop('disabled', true);
            }
        },

        /**
         * Clear create AWB error
         */
        clearCreateAwbError: function() {
            $('#aw-create-awb-error').hide().empty();
        },

        /**
         * Format number with thousand separator
         */
        formatNumber: function(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },

        /**
         * Weight in kg, Indonesian style: 1.25 -> "1,25", 2 -> "2"
         *
         * @param {number} kg
         * @return {string}
         */
        formatWeight: function(kg) {
            var value = Math.round((parseFloat(kg) || 0) * 100) / 100;
            return String(value).replace('.', ',');
        },

        /**
         * Escape HTML
         */
        escapeHtml: function(text) {
            if (!text) return '';
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(text));
            return div.innerHTML;
        },

        /**
         * Normalized rate identifier used for service_id -> rate_code matching
         */
        getRateCode: function(rate) {
            if (!rate) return '';
            return String(rate.rate_code || rate.service_code || '').toUpperCase();
        },

        /**
         * Fulfillment rate codes the customer's checkout service_id maps to,
         * best match first. Empty array when the service has no mapping.
         */
        getPreferredRateCodes: function(serviceId) {
            serviceId = String(serviceId || '').toLowerCase().trim();
            if (!serviceId) return [];
            return this.serviceRateCodeMap[serviceId] || [];
        },

        /**
         * Calculate match score between rate and customer selection
         * Returns: 2 = exact courier match, 1 = partial match from method title, 0 = no match
         */
        getRateMatchScore: function(logistic, service, customerCourier, customerMethod) {
            // Strip spacing/punctuation so catalogue spelling differences still match
            // (checkout courier "gosend" vs fulfillment logistic_name "Go Send").
            var squash = function(value) {
                return String(value || '').toLowerCase().replace(/[^a-z0-9]/g, '');
            };

            logistic = squash(logistic);
            service = squash(service);
            customerCourier = squash(customerCourier);
            customerMethod = squash(customerMethod);

            // Exact courier match (highest priority)
            if (customerCourier && logistic.indexOf(customerCourier) !== -1) {
                return 2;
            }

            // Match from method title (e.g., "JNE REG (2-3 hari)")
            if (customerMethod) {
                var courierPatterns = ['jne', 'jnt', 'jt', 'sicepat', 'anteraja', 'pos', 'tiki', 'paxel', 'spx', 'lion', 'gosend'];
                for (var i = 0; i < courierPatterns.length; i++) {
                    if (customerMethod.indexOf(courierPatterns[i]) !== -1 &&
                        logistic.indexOf(courierPatterns[i]) !== -1) {
                        return 1;
                    }
                }
            }

            return 0;
        },

        /**
         * Build location line for address display (avoids duplicates)
         * Format: Subdistrict, District<br>City, Province Postcode<br>
         */
        buildLocationLine: function(location) {
            var self = this;
            var lines = [];

            // Line 1: Subdistrict and District (if available and different)
            var districtLine = [];
            if (location.subdistrict && location.subdistrict !== location.district) {
                districtLine.push(self.escapeHtml(location.subdistrict));
            }
            if (location.district) {
                districtLine.push(self.escapeHtml(location.district));
            }
            if (districtLine.length > 0) {
                lines.push(districtLine.join(', '));
            }

            // Line 2: City, Province, Postcode
            var cityLine = [];
            if (location.city) {
                cityLine.push(self.escapeHtml(location.city));
            }
            if (location.province) {
                cityLine.push(self.escapeHtml(location.province));
            }
            var cityProvince = cityLine.join(', ');
            if (location.postcode) {
                cityProvince += ' ' + self.escapeHtml(location.postcode);
            }
            if (cityProvince) {
                lines.push(cityProvince);
            }

            return lines.length > 0 ? lines.join('<br>') + '<br>' : '';
        },

        /**
         * Build address fields HTML with Everpro pattern (field-based layout with labels)
         * Creates structured fields: Name, Address, City, Postcode/Province, Phone/Email
         */
        buildAddressFieldsHtml: function(location) {
            var self = this;
            var html = '<div class="aw-address-form">';

            // Name field (full width)
            html += '<div class="aw-field aw-field-full">' +
                '<label>Nama</label>' +
                '<div class="aw-field-value">' + self.escapeHtml(location.name || '-') + '</div>' +
            '</div>';

            // Address field (full width)
            html += '<div class="aw-field aw-field-full">' +
                '<label>Alamat</label>' +
                '<div class="aw-field-value aw-field-value-address">' + self.escapeHtml(location.address || '-') + '</div>' +
            '</div>';

            // City field - combines city with district and subdistrict
            var cityDisplay = [];
            if (location.city) {
                cityDisplay.push(location.city);
            }
            if (location.district) {
                cityDisplay.push(location.district);
            }
            if (location.subdistrict && location.subdistrict !== location.district) {
                cityDisplay.push(location.subdistrict);
            }
            html += '<div class="aw-field aw-field-full">' +
                '<label>Kota</label>' +
                '<div class="aw-field-value">' + self.escapeHtml(cityDisplay.join(', ') || '-') + '</div>' +
            '</div>';

            // Postcode and Province row (two columns)
            html += '<div class="aw-field-row">' +
                '<div class="aw-field aw-field-half">' +
                    '<label>Kodepos</label>' +
                    '<div class="aw-field-value">' + self.escapeHtml(location.postcode || '-') + '</div>' +
                '</div>' +
                '<div class="aw-field aw-field-half">' +
                    '<label>Provinsi</label>' +
                    '<div class="aw-field-value">' + self.escapeHtml(location.province || '-') + '</div>' +
                '</div>' +
            '</div>';

            // Phone and Email row (two columns)
            html += '<div class="aw-field-row">' +
                '<div class="aw-field aw-field-half">' +
                    '<label>Telepon</label>' +
                    '<div class="aw-field-value">' + self.escapeHtml(location.phone || '-') + '</div>' +
                '</div>' +
                '<div class="aw-field aw-field-half">' +
                    '<label>Email</label>' +
                    '<div class="aw-field-value">' + self.escapeHtml(location.email || '-') + '</div>' +
                '</div>' +
            '</div>';

            html += this.receiverAreaNoticeHtml(location);

            html += '</div>';
            return html;
        },

        /**
         * Notice under the Penerima fields when the kecamatan did not come from
         * the checkout area picker (see get_receiver_data()): filled from the
         * postcode (check it), or unknown (pick it before Buat AWB).
         *
         * @param {Object} location Receiver from the order preview.
         * @return {string}
         */
        receiverAreaNoticeHtml: function(location) {
            var i18n = awFulfillment.i18n || {};

            if (!location || !location.name) return '';

            if (!location.district) {
                return '<div class="aw-receiver-area-note is-missing" role="alert">' +
                    '<span class="dashicons dashicons-warning"></span>' +
                    '<span>' + this.escapeHtml(i18n.receiver_area_missing ||
                        'Kecamatan penerima belum diketahui (tidak dipilih saat checkout). Klik Ubah, pilih Kecamatan dan Kelurahan, lalu Simpan sebelum membuat resi.') +
                    '</span>' +
                '</div>';
            }

            if (location.area_source === 'postcode') {
                return '<div class="aw-receiver-area-note is-auto">' +
                    '<span class="dashicons dashicons-info"></span>' +
                    '<span>' + this.escapeHtml((i18n.receiver_area_from_postcode ||
                        'Kecamatan diisi otomatis dari kode pos %s. Periksa dulu, klik Ubah bila keliru.')
                        .replace('%s', location.postcode || '')) +
                    '</span>' +
                '</div>';
            }

            return '';
        },

        /**
         * Kecamatan / kelurahan of a postcode for the editor's pick lists. The
         * order preview already carries them for the order's own postcode.
         *
         * @param {string} postcode
         */
        loadReceiverAreas: function(postcode) {
            var self = this;

            if (this.receiverAreas && this.receiverAreas.postcode === postcode) {
                this.renderReceiverAreaLists();
                return;
            }

            var data = this.receiverData || {};
            if (data.postcode === postcode && data.area_candidates && data.area_candidates.length) {
                this.receiverAreas = {postcode: postcode, areas: data.area_candidates};
                this.renderReceiverAreaLists();
                return;
            }

            $.post(awFulfillment.ajax_url, {
                action: 'aw_fulfillment_lookup_area',
                nonce: awFulfillment.nonce,
                postcode: postcode,
                city: $.trim($('#aw-receiver-fields .aw-field-input[data-key="city"]').val() || '')
            }).done(function(response) {
                if (!self.receiverEditing || !response || !response.success || !response.data) return;
                // The postcode may have changed again while this was in flight
                var current = $.trim($('#aw-receiver-fields .aw-field-input[data-key="postcode"]').val() || '');
                if (current !== response.data.postcode) return;

                self.receiverAreas = {postcode: response.data.postcode, areas: response.data.areas || []};
                self.renderReceiverAreaLists();
            });
        },

        /**
         * Fill the Kecamatan / Kelurahan datalists from receiverAreas. A postcode
         * with a single kecamatan fills an empty Kecamatan input.
         */
        renderReceiverAreaLists: function() {
            var self = this;
            var areas = (this.receiverAreas && this.receiverAreas.areas) || [];
            var $district = $('#aw-receiver-fields .aw-field-input[data-key="district"]');
            var $hint = $('#aw-receiver-area-hint');

            if (!$district.length) return;

            var districts = [];
            areas.forEach(function(area) {
                if (area.district && districts.indexOf(area.district) === -1) {
                    districts.push(area.district);
                }
            });

            if (districts.length === 1 && !$.trim($district.val())) {
                $district.val(districts[0]).removeClass('aw-field-invalid');
            }

            var chosen = $.trim($district.val()).toLowerCase();
            var subdistricts = [];
            areas.forEach(function(area) {
                if (!area.subdistrict || subdistricts.indexOf(area.subdistrict) !== -1) return;
                if (chosen && String(area.district).toLowerCase() !== chosen) return;
                subdistricts.push(area.subdistrict);
            });

            var options = function(list) {
                return list.map(function(value) {
                    return '<option value="' + self.escapeAttr(value) + '"></option>';
                }).join('');
            };
            $('#aw-receiver-district-list').html(options(districts));
            $('#aw-receiver-subdistrict-list').html(options(subdistricts));

            var i18n = awFulfillment.i18n || {};
            if (districts.length > 1) {
                $hint.text((i18n.receiver_area_pick || 'Kode pos ini mencakup %s kecamatan, pilih salah satu dari daftar.')
                    .replace('%s', districts.length)).show();
            } else {
                $hint.hide().text('');
            }
        },

        /**
         * Escape a value for a double-quoted HTML attribute.
         *
         * @param {string} text
         * @return {string}
         */
        escapeAttr: function(text) {
            return String(text === undefined || text === null ? '' : text)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        },

        /**
         * Penerima edit form - same field layout as buildAddressFieldsHtml(),
         * free-text inputs instead of values. The combined "Kota" line is split
         * into Kota / Kecamatan / Kelurahan so the server gets clean parts.
         * Inputs render empty; enterReceiverEdit() fills them with .val().
         *
         * @return {string}
         */
        buildReceiverFormHtml: function() {
            var input = function(key, label, attrs) {
                return '<div class="aw-field ' + (attrs.half ? 'aw-field-half' : 'aw-field-full') + '">' +
                    '<label for="aw-receiver-' + key + '">' + label + (attrs.required ? ' <span class="aw-field-required">*</span>' : '') + '</label>' +
                    (attrs.textarea
                        ? '<textarea id="aw-receiver-' + key + '" class="aw-field-input" data-key="' + key + '" rows="2"></textarea>'
                        : '<input type="' + (attrs.type || 'text') + '" id="aw-receiver-' + key + '" class="aw-field-input" data-key="' + key + '"' +
                            (attrs.extra || '') + '>') +
                '</div>';
            };

            return '<div class="aw-address-form aw-receiver-form">' +
                input('name', 'Nama', {required: true}) +
                input('address', 'Alamat', {required: true, textarea: true}) +
                input('city', 'Kota', {required: true}) +
                // Kecamatan is what the courier routes on: required, with the
                // postcode's kecamatan/kelurahan as suggestions (renderReceiverAreaLists())
                '<div class="aw-field-row">' +
                    input('district', 'Kecamatan', {half: true, required: true, extra: ' list="aw-receiver-district-list" autocomplete="off"'}) +
                    input('subdistrict', 'Kelurahan', {half: true, extra: ' list="aw-receiver-subdistrict-list" autocomplete="off"'}) +
                '</div>' +
                '<datalist id="aw-receiver-district-list"></datalist>' +
                '<datalist id="aw-receiver-subdistrict-list"></datalist>' +
                '<div class="aw-receiver-area-hint" id="aw-receiver-area-hint" style="display: none;"></div>' +
                '<div class="aw-field-row">' +
                    input('postcode', 'Kodepos', {half: true, required: true, extra: ' inputmode="numeric" maxlength="5"'}) +
                    input('province', 'Provinsi', {half: true, required: true}) +
                '</div>' +
                '<div class="aw-field-row">' +
                    input('phone', 'Telepon', {half: true, required: true, type: 'tel'}) +
                    input('email', 'Email', {half: true, type: 'email'}) +
                '</div>' +
                '<div class="aw-receiver-error" id="aw-receiver-error" role="alert" style="display: none;"></div>' +
            '</div>';
        },

        checkAwbStatus: function(orderId, $btn) {
            if (!orderId || $btn.prop('disabled')) {
                return;
            }

            // Show loading state on the button
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html(
                '<span class="spinner is-active" style="float:none;width:16px;height:16px;margin:0 4px 0 0;vertical-align:middle;"></span> ' +
                (awFulfillment.i18n.checking || 'Memeriksa...')
            );

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_check_awb_status',
                    nonce: awFulfillment.nonce,
                    order_id: orderId
                },
                success: function(response) {
                    if (response.success && response.data) {
                        var state = response.data.state;
                        var message = response.data.message || '';

                        if (state === 'shipped') {
                            // AWB received - inform and refresh the list to show the resi
                            alert(message);
                            setTimeout(function() {
                                location.reload();
                            }, 1500);
                            return; // keep button disabled while reloading
                        }

                        // 'waiting' or 'failed' - inform and let the admin retry
                        alert(message);
                    } else {
                        alert((response.data && response.data.message) ||
                            (awFulfillment.i18n.error || 'Terjadi kesalahan. Silakan coba lagi.'));
                    }
                    $btn.prop('disabled', false).html(originalHtml);
                },
                error: function() {
                    alert(awFulfillment.i18n.error || 'Terjadi kesalahan. Silakan coba lagi.');
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        },

        trackShipment: function(orderId) {
            var $modal = $('#aw-tracking-modal');
            var $body = $('#aw-tracking-modal-body');

            $body.html(
                '<div style="text-align: center; padding: 40px 0;">' +
                '<span class="spinner is-active" style="float: none;"></span>' +
                '<p>' + (awFulfillment.i18n.loading || 'Memuat...') + '</p>' +
                '</div>'
            );
            $modal.show();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'agenwebsite_shipping_tracking',
                    order_id: orderId,
                    nonce: awFulfillment.wallet_nonce
                },
                success: function(response) {
                    if (response.status === 'success') {
                        $body.html(response.message);
                    } else {
                        $body.html(
                            '<div class="error-tracking">' +
                            (response.message || 'Gagal mengambil data tracking.') +
                            '</div>'
                        );
                    }
                },
                error: function() {
                    $body.html(
                        '<div class="error-tracking">Gagal menghubungi server. Silakan coba lagi.</div>'
                    );
                }
            });
        }
    };

    // Initialize on document ready
    $(document).ready(function() {
        AWFulfillment.init();
    });

    // Expose globally
    window.AWFulfillment = AWFulfillment;

})(jQuery);
