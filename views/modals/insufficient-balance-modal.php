<?php
/**
 * Insufficient Balance Modal
 *
 * Shows when user doesn't have enough balance to create a shipment
 * and provides option to topup immediately
 *
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */
if (!defined('ABSPATH')) {
    exit;
}

// Topping up the wallet is admin-only. Shop managers may still pay per
// shipment via "Bayar Langsung" (Pay Now) but cannot add wallet balance.
$aw_can_topup = current_user_can(aw_shipping_settings_cap());
?>
<div id="aw-insufficient-balance-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-warning">
            <h3><span class="dashicons dashicons-warning"></span> Saldo Tidak Cukup</h3>
            <button type="button" class="aw-modal-close" data-dismiss="modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-balance-warning-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>

            <p class="aw-balance-message">
                <?php if ($aw_can_topup) : ?>
                Saldo Anda tidak mencukupi untuk membuat pengiriman ini. Silakan topup terlebih dahulu untuk melanjutkan.
                <?php else : ?>
                Saldo Anda tidak mencukupi untuk membuat pengiriman ini. Top up saldo hanya dapat dilakukan oleh administrator. Anda dapat membayar pengiriman ini secara langsung melalui tombol <strong>Bayar Langsung</strong>.
                <?php endif; ?>
            </p>

            <div class="aw-balance-breakdown">
                <div class="aw-balance-row">
                    <span class="aw-balance-label">Saldo Tersedia</span>
                    <span class="aw-balance-value" id="aw-ib-available-balance">Rp 0</span>
                </div>
                <div class="aw-balance-row">
                    <span class="aw-balance-label">Ongkos Kirim</span>
                    <span class="aw-balance-value" id="aw-ib-shipping-cost">Rp 0</span>
                </div>
                <div class="aw-balance-row aw-balance-fee-row" id="aw-ib-fee-row" style="display: none;">
                    <span class="aw-balance-label">Biaya Admin (10%)</span>
                    <span class="aw-balance-value" id="aw-ib-admin-fee">Rp 0</span>
                </div>
                <div class="aw-balance-row aw-balance-total-row">
                    <span class="aw-balance-label">Total Dibutuhkan</span>
                    <span class="aw-balance-value" id="aw-ib-total-required">Rp 0</span>
                </div>
                <div class="aw-balance-row aw-balance-shortage-row">
                    <span class="aw-balance-label">Kekurangan</span>
                    <span class="aw-balance-value aw-text-danger" id="aw-ib-shortage">Rp 0</span>
                </div>
            </div>

            <?php if ($aw_can_topup) : ?>
            <!-- Quick Topup Options (admin only) -->
            <div class="aw-quick-topup">
                <p class="aw-quick-topup-label">Pilih nominal topup:</p>
                <div class="aw-quick-topup-options">
                    <button type="button" class="aw-quick-topup-btn" data-amount="50000">Rp 50.000</button>
                    <button type="button" class="aw-quick-topup-btn" data-amount="100000">Rp 100.000</button>
                    <button type="button" class="aw-quick-topup-btn" data-amount="200000">Rp 200.000</button>
                    <button type="button" class="aw-quick-topup-btn" data-amount="500000">Rp 500.000</button>
                </div>
                <div class="aw-custom-topup">
                    <label for="aw-ib-custom-amount">Atau masukkan nominal lain:</label>
                    <div class="aw-custom-topup-input">
                        <span class="aw-currency-prefix">Rp</span>
                        <input type="number" id="aw-ib-custom-amount" min="10000" step="1000" placeholder="Minimum 10.000">
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Hidden fields to store context -->
            <input type="hidden" id="aw-ib-order-id" value="">
            <input type="hidden" id="aw-ib-rate-data" value="">
            <input type="hidden" id="aw-ib-shipment-type" value="">
            <input type="hidden" id="aw-ib-pickup-time" value="">
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">Batal</button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" id="aw-ib-pay-now-btn">
                <span class="dashicons dashicons-money"></span> Bayar Langsung
            </button>
            <?php if ($aw_can_topup) : ?>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-ib-topup-btn">
                <span class="dashicons dashicons-plus"></span> Topup Sekarang
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* Insufficient Balance Modal Styles */
.aw-modal-header-warning {
    background: linear-gradient(135deg, #f0b429, #e6a817);
    color: #fff;
}

.aw-modal-header-warning .dashicons {
    color: #fff;
}

.aw-modal-header-warning .aw-modal-close {
    color: #fff;
}

.aw-modal-header-warning .aw-modal-close:hover {
    background: rgba(255, 255, 255, 0.2);
}

.aw-balance-warning-icon {
    text-align: center;
    margin-bottom: 15px;
}

.aw-balance-warning-icon .dashicons {
    font-size: 48px;
    width: 48px;
    height: 48px;
    color: #dba617;
    background: #fff8e1;
    padding: 15px;
    border-radius: 50%;
}

.aw-balance-message {
    text-align: center;
    color: #666;
    margin-bottom: 20px;
    font-size: 14px;
}

.aw-balance-breakdown {
    background: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
}

.aw-balance-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #eee;
}

.aw-balance-row:last-child {
    border-bottom: none;
}

.aw-balance-label {
    color: #666;
}

.aw-balance-value {
    font-weight: 600;
}

.aw-balance-fee-row {
    color: #856404;
}

.aw-balance-total-row {
    font-size: 15px;
    padding-top: 12px;
    border-top: 2px solid #ddd;
}

.aw-balance-shortage-row {
    background: #fff5f5;
    margin: 10px -15px -15px;
    padding: 12px 15px;
    border-radius: 0 0 8px 8px;
}

.aw-text-danger {
    color: #dc3545 !important;
}

/* Quick Topup */
.aw-quick-topup {
    margin-top: 20px;
}

.aw-quick-topup-label {
    margin-bottom: 10px;
    font-weight: 500;
    color: #333;
}

.aw-quick-topup-options {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin-bottom: 15px;
}

.aw-quick-topup-btn {
    background: #fff;
    border: 2px solid #ddd;
    border-radius: 6px;
    padding: 10px 8px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.aw-quick-topup-btn:hover {
    border-color: #2271b1;
    background: #f0f7fc;
}

.aw-quick-topup-btn.selected {
    border-color: #2271b1;
    background: #e7f3ff;
    color: #2271b1;
}

.aw-custom-topup label {
    display: block;
    margin-bottom: 5px;
    font-size: 13px;
    color: #666;
}

.aw-custom-topup-input {
    display: flex;
    align-items: center;
    gap: 0;
}

.aw-currency-prefix {
    background: #f1f1f1;
    border: 1px solid #ddd;
    border-right: none;
    border-radius: 4px 0 0 4px;
    padding: 8px 12px;
    font-size: 14px;
    color: #666;
}

.aw-custom-topup-input input {
    flex: 1;
    border: 1px solid #ddd;
    border-radius: 0 4px 4px 0;
    padding: 8px 12px;
    font-size: 14px;
}

.aw-custom-topup-input input:focus {
    border-color: #2271b1;
    outline: none;
}


/* Responsive */
@media (max-width: 600px) {
    .aw-quick-topup-options {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
