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

        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            var self = this;

            // Track shipment button
            $(document).on('click', '.aw-track-shipment', function(e) {
                e.preventDefault();
                var orderId = $(this).data('order-id');
                self.trackShipment(orderId);
            });

            // Create AWB button - check eligibility first
            $(document).on('click', '.aw-create-shipment', function(e) {
                e.preventDefault();
                var $btn = $(this);
                var orderId = $btn.data('order-id');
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
                self.updateCostSummary();
                $('#aw-cost-summary').show();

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
                var currentType = $('#aw-shipment-type').val();

                if (newType === currentType) return;

                // Update visual selection
                $('.aw-shipment-type-btn').removeClass('selected');
                $btn.addClass('selected');
                $('#aw-shipment-type').val(newType);
                $('.aw-modal-col-right').attr('data-shipment-type', newType);

                // Reset rate selection and cost summary
                self.selectedRate = null;
                $('.aw-rate-item').removeClass('selected');
                $('#aw-cost-summary').hide();
                $('#aw-create-awb-btn').prop('disabled', true);
                self.clearCreateAwbError();

                // Hide pickup times immediately
                $('#aw-pickup-times-wrapper').hide();
                $('#aw-selected-pickup-time').val('');

                // Re-fetch rates with new shipment type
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

            // Create AWB button
            $(document).on('click', '#aw-create-awb-btn', function(e) {
                e.preventDefault();
                self.createAwb();
            });

            // Escape key to close modal
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape') {
                    $('.aw-modal:visible').hide();
                }
            });

            // Bulk AWB processing button (from admin notice)
            $(document).on('click', '#aw-process-bulk-awb', function(e) {
                e.preventDefault();
                self.processBulkAwb();
            });

            // Bulk pickup request button (from admin notice)
            $(document).on('click', '#aw-process-pickup', function(e) {
                e.preventDefault();
                self.processPickupRequest();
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
                    payment_expires_at: $btn.data('payment-expires'),
                    shipping_cost: parseInt($btn.data('shipping-cost')) || 0,
                    admin_fee: parseInt($btn.data('admin-fee')) || 0,
                    total_amount: (parseInt($btn.data('shipping-cost')) || 0) + (parseInt($btn.data('admin-fee')) || 0)
                };
                self.openPaymentPendingModal(data);
            });
        },

        /**
         * Process bulk AWB creation
         */
        processBulkAwb: function() {
            // Get pending orders from server
            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_get_bulk_orders',
                    nonce: awFulfillment.nonce
                },
                success: function(response) {
                    if (response.success && response.data.orders.length > 0) {
                        var ordersHtml = '<p>Orders yang akan diproses:</p><ul>';
                        response.data.orders.forEach(function(order) {
                            ordersHtml += '<li>#' + order.number + ' - ' + order.customer + '</li>';
                        });
                        ordersHtml += '</ul>';

                        // Show confirmation with order list
                        if (confirm('Apakah Anda yakin ingin membuat AWB untuk ' + response.data.count + ' order?\n\nNote: Semua order akan menggunakan pengaturan pengiriman default.')) {
                            alert('Fitur bulk AWB creation akan tersedia di versi mendatang.\n\nSilakan gunakan tombol "Create AWB" di setiap order.');
                        }
                    } else {
                        alert('Tidak ada order yang perlu diproses.');
                    }
                },
                error: function() {
                    alert(awFulfillment.i18n.error);
                }
            });
        },

        /**
         * Process pickup request
         */
        processPickupRequest: function() {
            // Get tomorrow's date
            var tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            var dateStr = tomorrow.toISOString().split('T')[0];

            if (confirm('Request pickup untuk semua paket?\n\nTanggal pickup: ' + dateStr + '\nWaktu: 09:00 - 12:00')) {
                $.ajax({
                    url: awFulfillment.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'aw_fulfillment_request_pickup',
                        nonce: awFulfillment.nonce,
                        pickup_date: dateStr,
                        pickup_time: '09:00-12:00'
                    },
                    success: function(response) {
                        if (response.success) {
                            alert(response.data.message);
                            location.reload();
                        } else {
                            alert(response.data.message || awFulfillment.i18n.error);
                        }
                    },
                    error: function() {
                        alert(awFulfillment.i18n.error);
                    }
                });
            }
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
            $('#aw-coupon-row').hide();
            $('#aw-coupon-trigger').hide().removeClass('has-coupon');
            $('.aw-coupon-trigger-text').text(awFulfillment.i18n.coupon || 'Kupon');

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

            // Reset shipment type to PICKUP (default)
            $('#aw-shipment-type').val('PICKUP');
            $('.aw-shipment-type-btn').removeClass('selected');
            $('.aw-shipment-type-btn[data-shipment-type="PICKUP"]').addClass('selected');
            $('.aw-modal-col-right').attr('data-shipment-type', 'PICKUP');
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

            // Load order data
            this.loadOrderPreview(orderId);

            // Pre-load balance
            this.loadBalance();
        },

        /**
         * Load order preview
         */
        loadOrderPreview: function(orderId) {
            var self = this;

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_get_order_preview',
                    nonce: awFulfillment.nonce,
                    order_id: orderId
                },
                success: function(response) {
                    if (response.success) {
                        self.renderOrderPreview(response.data);

                        self.loadShippingRates(orderId);
                    } else {
                        $('#aw-quick-loading').hide();
                        self.showError('#aw-quick-error', response.data.message || awFulfillment.i18n.error);
                    }
                },
                error: function() {
                    $('#aw-quick-loading').hide();
                    self.showError('#aw-quick-error', awFulfillment.i18n.error);
                }
            });
        },

        /**
         * Render order preview
         */
        renderOrderPreview: function(data) {
            var self = this;

            // Store customer shipping info for rate sorting/auto-select
            this.customerShippingInfo = data.customer_shipping || {};

            // Hide loading, show content
            $('#aw-quick-loading').hide();
            $('#aw-quick-content').show();

            // Order summary inline (rendered in header)
            var summaryHtml = '<span class="aw-header-order-info">' +
                '#' + (data.order_number || data.order_id || '-') +
                '<span class="aw-header-sep">&middot;</span>' +
                (data.items_count || 0) + ' item' +
                '<span class="aw-header-sep">&middot;</span>' +
                (data.total_weight || 0) + ' kg' +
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
                '<div class="aw-info-box">' +
                    '<h4><span class="dashicons dashicons-location"></span> Penerima</h4>' +
                    this.buildAddressFieldsHtml(data.receiver) +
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
                    html += '<tr>' +
                        '<td>' + self.escapeHtml(item.sku || '-') + '</td>' +
                        '<td>' + self.escapeHtml(item.name || '-') + '</td>' +
                        '<td class="text-center">' + (item.qty || 1) + '</td>' +
                        '<td class="text-right">' + (item.weight || 0) + ' kg</td>' +
                        '<td class="text-right">' + self.formatNumber(item.price || 0) + '</td>' +
                    '</tr>';
                });

                html += '</tbody>' +
                        '<tfoot>' +
                            '<tr>' +
                                '<td colspan="2"><strong>Total</strong></td>' +
                                '<td class="text-center"><strong>' + (data.items_count || 0) + '</strong></td>' +
                                '<td class="text-right"><strong>' + (data.total_weight || 0) + ' kg</strong></td>' +
                                '<td class="text-right"><strong>Rp ' + this.formatNumber(data.total_value || 0) + '</strong></td>' +
                            '</tr>' +
                        '</tfoot>' +
                    '</table>' +
                '</div>';
            }

            // Shipping info below items
            if (data.customer_shipping && data.customer_shipping.method_id) {
                html += '<div class="aw-shipping-summary">' +
                    '<div class="aw-shipping-summary-row">' +
                        '<span class="aw-shipping-label">Pengiriman</span>' +
                        '<span class="aw-shipping-method">' + this.escapeHtml(data.customer_shipping.method_title) + '</span>' +
                        '<span class="aw-shipping-cost">Rp ' + this.formatNumber(data.customer_shipping.total_raw || 0) + '</span>' +
                    '</div>' +
                '</div>';
            }

            $('#aw-order-preview').html(html);
        },

        /**
         * Load shipping rates
         */
        loadShippingRates: function(orderId) {
            var self = this;

            $('#aw-rates-section').show();
            $('#aw-rates-loading').css('display', 'flex');
            $('#aw-rates-list, #aw-rates-empty').hide();

            // Show bottom row skeletons while loading
            $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').show();
            $('#aw-payment-type-section, #aw-cost-summary').hide();

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: {
                    action: 'aw_fulfillment_get_rates',
                    nonce: awFulfillment.nonce,
                    order_id: orderId,
                    shipment_type: $('#aw-shipment-type').val() || 'PICKUP'
                },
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
                            // Show shipment type and payment type sections when rates are available
                            $('#aw-shipment-type-section').show();
                            $('#aw-payment-type-section').show();
                        } else {
                            $('#aw-rates-list').hide();
                            $('#aw-rates-empty').show();
                            $('#aw-shipment-type-section').hide();
                            $('#aw-payment-type-section').hide();
                        }
                    } else {
                        $('#aw-rates-list').hide();
                        $('#aw-rates-empty').show();
                        $('#aw-shipment-type-section').hide();
                        $('#aw-payment-type-section').hide();
                        if (response.data && response.data.message) {
                            $('#aw-rates-empty').html('<span class="dashicons dashicons-warning"></span><p>' + self.escapeHtml(response.data.message) + '</p>');
                        }
                    }
                },
                error: function() {
                    $('#aw-rates-loading').hide().css('display', 'none');
                    $('#aw-bottom-skeleton-payment, #aw-bottom-skeleton-cost').hide();
                    $('#aw-rates-list').hide();
                    $('#aw-rates-empty').show();
                    $('#aw-payment-type-section').hide();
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

            // Sort rates: matching courier first (if we have customer selection)
            if (customerCourier || customerMethod) {
                rates.sort(function(a, b) {
                    var aScore = self.getRateMatchScore(
                        a.logistic_name || a.courier_name || '',
                        a.rate_name || a.service_name || '',
                        customerCourier, customerMethod
                    );
                    var bScore = self.getRateMatchScore(
                        b.logistic_name || b.courier_name || '',
                        b.rate_name || b.service_name || '',
                        customerCourier, customerMethod
                    );
                    return bScore - aScore; // Higher score first
                });
            }

            // Track if we should auto-select first matching rate
            var autoSelectFirst = (customerCourier || customerMethod) ? true : false;
            var hasAutoSelected = false;

            rates.forEach(function(rate) {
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

                // Check if this rate should be auto-selected
                var isAutoSelected = false;
                if (autoSelectFirst && !hasAutoSelected) {
                    var matchScore = self.getRateMatchScore(
                        logisticName,
                        rateName,
                        customerCourier, customerMethod
                    );
                    if (matchScore > 0) {
                        isAutoSelected = true;
                        hasAutoSelected = true;
                        self.selectedRate = rate;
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

                if (discount > 0) {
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

                html += '</div></div></div>';
            });

            $('#aw-rates-list').html(html).show();

            // If we auto-selected a rate, show cost summary and load pickup times
            if (hasAutoSelected && this.selectedRate) {
                this.updateCostSummary();
                $('#aw-cost-summary').show();
                this.loadPickupTimes();
                // Show payment type section
                $('#aw-payment-type-section').show();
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

            // Admin fee on effective (post-coupon) cost
            var adminFee = awFulfillment.is_free_license ? Math.ceil(effectiveShippingCost * 0.1) : 0;
            var total = effectiveShippingCost + adminFee;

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
            $valueEl.text('Rp ' + this.formatNumber(this.currentBalance)).show();

            // Check balance sufficiency (this will also update remaining balance display)
            if (this.selectedRate) {
                this.checkBalanceSufficiency();
            }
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
                data: {
                    action: 'aw_fulfillment_get_pickup_times',
                    nonce: awFulfillment.nonce,
                    order_id: this.currentOrderId,
                    rate_code: rateCode,
                    signed_key: signedKey
                },
                success: function(response) {
                    $('#aw-pickup-times-loading').hide();

                    if (response.success && response.data.pickup_times) {
                        self.renderPickupTimes(response.data.pickup_times);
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
         */
        renderPickupTimes: function(pickupData) {
            var self = this;
            var $dateSelect = $('#aw-pickup-date');
            var $timeSlotsGrid = $('#aw-time-slots-grid');

            // Clear existing options
            $dateSelect.empty();
            $timeSlotsGrid.empty();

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
         * Create AWB
         */
        createAwb: function() {
            var self = this;

            if (!this.selectedRate) {
                alert(awFulfillment.i18n.select_rate);
                return;
            }

            var shipmentType = $('#aw-shipment-type').val();
            var pickupTime = $('#aw-selected-pickup-time').val() || $('#aw-pickup-time').val();

            // Validate pickup time if PICKUP is selected and pickup times section exists
            if (shipmentType === 'PICKUP' && $('#aw-pickup-times-wrapper').is(':visible')) {
                if (!pickupTime) {
                    alert('Silakan pilih waktu penjemputan');
                    return;
                }
            }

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
                payment_type: $('#aw-payment-type').val()
            };

            if (this.appliedCoupon) {
                ajaxData.coupon_code = this.appliedCoupon.code;
            }

            if (shipmentType === 'PICKUP' && pickupTime) {
                ajaxData.pickup_time = pickupTime;
            }

            $.ajax({
                url: awFulfillment.ajax_url,
                type: 'POST',
                data: ajaxData,
                success: function(response) {
                    if (response.success) {
                        // Check if this is a pending payment (Pay Now flow)
                        if (response.data.status === 'PENDING_PAYMENT' && response.data.payment_url) {
                            // Close rate modal
                            $('#aw-rate-modal').hide();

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

                        // Also check message for insufficient balance text
                        if (errorCode === 'insufficient_balance' || errorMessage.indexOf('Saldo tidak cukup') !== -1) {
                            // Show insufficient balance modal if we have balance data
                            if (response.data.available_balance !== undefined || response.data.shortage !== undefined) {
                                self.openInsufficientBalanceModal({
                                    available_balance: response.data.available_balance || 0,
                                    shipping_cost: response.data.shipping_cost || 0,
                                    admin_fee: response.data.admin_fee || 0,
                                    total_required: response.data.total_required || 0,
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

                        // Generic error - show in modal
                        self.showCreateAwbError(errorMessage, false);
                    }
                },
                error: function() {
                    alert(awFulfillment.i18n.error);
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

            // Hide rate modal and show insufficient balance modal
            $('#aw-rate-modal').hide();
            $('#aw-insufficient-balance-modal').show();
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

            // Reset status display
            $('#aw-payment-status-display').hide();
            $('#aw-pp-status-checking, #aw-pp-status-success, #aw-pp-status-pending, #aw-pp-status-error').hide();

            // Show the modal
            $('#aw-payment-pending-modal').show();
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

            // Show status display with checking state
            $('#aw-payment-status-display').show();
            $('#aw-pp-status-checking').show();
            $('#aw-pp-status-success, #aw-pp-status-pending, #aw-pp-status-error').hide();

            // Disable check button while checking
            var $checkBtn = $('#aw-pp-check-status-btn');
            $checkBtn.prop('disabled', true);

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
                    // Re-enable check button
                    $checkBtn.prop('disabled', false);
                }
            });
        },

        /**
         * Show error message
         */
        showError: function(container, message) {
            $(container).html('<span class="dashicons dashicons-warning"></span> ' + message).show();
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

            // Create error container if it doesn't exist
            var $errorContainer = $('#aw-create-awb-error');
            if (!$errorContainer.length) {
                $errorContainer = $('<div id="aw-create-awb-error" class="aw-error-notice"></div>');
                $('#aw-cost-summary').after($errorContainer);
            }

            // Show error message
            $errorContainer.html(
                '<div class="aw-error-content">' +
                    '<span class="dashicons dashicons-warning"></span>' +
                    '<span class="aw-error-text">' + self.escapeHtml(message) + '</span>' +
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
         * Escape HTML
         */
        escapeHtml: function(text) {
            if (!text) return '';
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(text));
            return div.innerHTML;
        },

        /**
         * Calculate match score between rate and customer selection
         * Returns: 2 = exact courier match, 1 = partial match from method title, 0 = no match
         */
        getRateMatchScore: function(logistic, service, customerCourier, customerMethod) {
            logistic = (logistic || '').toLowerCase();
            service = (service || '').toLowerCase();
            customerCourier = (customerCourier || '').toLowerCase();
            customerMethod = (customerMethod || '').toLowerCase();

            // Exact courier match (highest priority)
            if (customerCourier && logistic.indexOf(customerCourier) !== -1) {
                return 2;
            }

            // Match from method title (e.g., "JNE REG (2-3 hari)")
            if (customerMethod) {
                var courierPatterns = ['jne', 'jnt', 'j&t', 'sicepat', 'anteraja', 'pos', 'tiki', 'paxel', 'spx', 'lion', 'gosend'];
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

            html += '</div>';
            return html;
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
