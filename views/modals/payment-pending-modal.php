<?php
/**
 * Payment Pending Modal
 *
 * Shows when user creates a Pay Now shipment and needs to complete payment
 *
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-payment-pending-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-payment">
            <h3><span class="dashicons dashicons-clock"></span> Menunggu Pembayaran</h3>
            <button type="button" class="aw-modal-close" data-dismiss="modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-payment-pending-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>

            <p class="aw-payment-message">
                Pesanan telah dibuat. Silakan selesaikan pembayaran untuk mendapatkan nomor resi (AWB).
            </p>

            <!-- Order Info Box -->
            <div class="aw-payment-info-box">
                <div class="aw-payment-info-row">
                    <span class="aw-payment-info-label">Order ID</span>
                    <span class="aw-payment-info-value" id="aw-pp-order-id">-</span>
                </div>
                <div class="aw-payment-info-row">
                    <span class="aw-payment-info-label">Reference ID</span>
                    <span class="aw-payment-info-value" id="aw-pp-reference-id">-</span>
                </div>
            </div>

            <!-- Cost Breakdown -->
            <div class="aw-payment-breakdown">
                <div class="aw-payment-breakdown-row">
                    <span class="aw-payment-breakdown-label">Ongkos Kirim</span>
                    <span class="aw-payment-breakdown-value" id="aw-pp-shipping-cost">Rp 0</span>
                </div>
                <div class="aw-payment-breakdown-row">
                    <span class="aw-payment-breakdown-label">Biaya Admin</span>
                    <span class="aw-payment-breakdown-value" id="aw-pp-admin-fee">Rp 0</span>
                </div>
                <div class="aw-payment-breakdown-row aw-payment-total-row">
                    <span class="aw-payment-breakdown-label">Total Pembayaran</span>
                    <span class="aw-payment-breakdown-value" id="aw-pp-total-amount">Rp 0</span>
                </div>
            </div>

            <!-- Expiry Notice -->
            <div class="aw-payment-expiry">
                <span class="dashicons dashicons-warning"></span>
                <span class="aw-payment-expiry-text">
                    Pembayaran harus diselesaikan sebelum: <strong id="aw-pp-expires-at">-</strong>
                </span>
            </div>

            <!-- Status Display (for polling results) -->
            <div id="aw-payment-status-display" class="aw-payment-status" style="display: none;">
                <div class="aw-payment-status-checking" id="aw-pp-status-checking" style="display: none;">
                    <span class="spinner is-active"></span>
                    <span>Memeriksa status pembayaran...</span>
                </div>
                <div class="aw-payment-status-success" id="aw-pp-status-success" style="display: none;">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span>Pembayaran berhasil! AWB: <strong id="aw-pp-awb-number">-</strong></span>
                </div>
                <div class="aw-payment-status-pending" id="aw-pp-status-pending" style="display: none;">
                    <span class="dashicons dashicons-info"></span>
                    <span>Pembayaran belum diterima. Silakan selesaikan pembayaran.</span>
                </div>
                <div class="aw-payment-status-error" id="aw-pp-status-error" style="display: none;">
                    <span class="dashicons dashicons-dismiss"></span>
                    <span id="aw-pp-error-message">Terjadi kesalahan.</span>
                </div>
            </div>

            <!-- Hidden fields to store context -->
            <input type="hidden" id="aw-pp-hidden-order-id" value="">
            <input type="hidden" id="aw-pp-hidden-reference-id" value="">
            <input type="hidden" id="aw-pp-hidden-payment-url" value="">
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">Tutup</button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-pp-check-status-btn">
                <span class="dashicons dashicons-update"></span> Cek Status
            </button>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-pp-open-payment-btn">
                <span class="dashicons dashicons-external"></span> Buka Halaman Pembayaran
            </button>
        </div>
    </div>
</div>

<style>
/* Payment Pending Modal Styles */
.aw-modal-header-payment {
    background: linear-gradient(135deg, #2271b1, #135e96);
    color: #fff;
}

.aw-modal-header-payment h3 {
    color: #FFF;
}

.aw-modal-header-payment .dashicons {
    color: #fff;
}

.aw-modal-header-payment .aw-modal-close {
    color: #fff;
}

.aw-modal-header-payment .aw-modal-close:hover {
    background: rgba(255, 255, 255, 0.2);
}

.aw-payment-pending-icon {
    text-align: center;
    margin-bottom: 15px;
}

.aw-payment-pending-icon .dashicons {
    font-size: 48px;
    width: 48px;
    height: 48px;
    color: #2271b1;
    background: #e7f3ff;
    padding: 15px;
    border-radius: 50%;
}

.aw-payment-message {
    text-align: center;
    color: #666;
    margin-bottom: 20px;
    font-size: 14px;
}

/* Order Info Box */
.aw-payment-info-box {
    background: #f0f7fc;
    border: 1px solid #c3d5e4;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
}

.aw-payment-info-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
}

.aw-payment-info-row:last-child {
    padding-bottom: 0;
}

.aw-payment-info-row:first-child {
    padding-top: 0;
}

.aw-payment-info-label {
    color: #666;
    font-size: 13px;
}

.aw-payment-info-value {
    font-weight: 600;
    color: #2271b1;
    font-size: 13px;
    font-family: 'Consolas', 'Monaco', monospace;
}

/* Cost Breakdown */
.aw-payment-breakdown {
    background: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
}

.aw-payment-breakdown-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #eee;
}

.aw-payment-breakdown-row:last-child {
    border-bottom: none;
}

.aw-payment-breakdown-label {
    color: #666;
}

.aw-payment-breakdown-value {
    font-weight: 600;
}

.aw-payment-total-row {
    font-size: 16px;
    padding-top: 12px;
    border-top: 2px solid #ddd;
    border-bottom: none;
}

.aw-payment-total-row .aw-payment-breakdown-value {
    color: #2271b1;
}

/* Expiry Notice */
.aw-payment-expiry {
    background: #fff8e5;
    border: 1px solid #f0c36d;
    border-radius: 6px;
    padding: 12px 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}

.aw-payment-expiry .dashicons {
    color: #dba617;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

.aw-payment-expiry-text {
    font-size: 13px;
    color: #856404;
}

/* Status Display */
.aw-payment-status {
    border-radius: 6px;
    margin-top: 15px;
}

.aw-payment-status-checking,
.aw-payment-status-success,
.aw-payment-status-pending,
.aw-payment-status-error {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
}

.aw-payment-status-checking {
    background: #f0f7fc;
    border: 1px solid #c3d5e4;
    border-radius: 6px;
    padding: 12px 15px;
    color: #2271b1;
}

.aw-payment-status-checking .spinner {
    float: none;
    margin: 0;
}

.aw-payment-status-success {
    background: #d4edda;
    border: 1px solid #c3e6cb;
    border-radius: 6px;
    padding: 12px 15px;
    color: #155724;
}

.aw-payment-status-success .dashicons {
    color: #28a745;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

.aw-payment-status-pending {
    background: #fff8e5;
    border: 1px solid #f0c36d;
    border-radius: 6px;
    padding: 12px 15px;
    color: #856404;
}

.aw-payment-status-pending .dashicons {
    color: #dba617;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

.aw-payment-status-error {
    background: #f8d7da;
    border: 1px solid #f5c6cb;
    border-radius: 6px;
    padding: 12px 15px;
    color: #721c24;
}

.aw-payment-status-error .dashicons {
    color: #dc3545;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

/* Footer button adjustments */
#aw-payment-pending-modal .aw-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

#aw-pp-check-status-btn .dashicons,
#aw-pp-open-payment-btn .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
    vertical-align: middle;
    margin-right: 3px;
}

/* Responsive */
@media (max-width: 600px) {
    #aw-payment-pending-modal .aw-modal-footer {
        flex-direction: column;
    }

    #aw-payment-pending-modal .aw-modal-footer .aw-btn {
        width: 100%;
    }
}
</style>
