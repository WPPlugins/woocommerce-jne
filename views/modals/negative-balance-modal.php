<?php
/**
 * Negative Balance Modal
 *
 * Shows when the merchant's wallet balance is NEGATIVE (arrears from a
 * kendala "selisih ongkir" adjustment). Creating any new shipment — including
 * Bayar Langsung / pay_now — is blocked by the API until the debt is settled,
 * so this modal only offers settlement via top-up (min = the outstanding debt).
 *
 * @package AgenWebsite Shipping
 * @since 2.3.7
 */
if (!defined('ABSPATH')) {
    exit;
}

// Topping up the wallet is admin-only. Shop managers must ask an administrator
// to settle the arrears — there is no pay-per-shipment escape here by design.
$aw_can_topup = current_user_can(aw_shipping_settings_cap());
?>
<div id="aw-negative-balance-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-danger">
            <h3><span class="dashicons dashicons-warning"></span> Saldo Anda Minus</h3>
            <button type="button" class="aw-modal-close" data-dismiss="modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body">
            <div class="aw-nb-warning-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>

            <p class="aw-balance-message">
                <?php if ($aw_can_topup) : ?>
                Anda memiliki tunggakan selisih ongkir yang harus dilunasi sebelum membuat pengiriman baru. Silakan top up minimal sebesar tunggakan untuk melanjutkan.
                <?php else : ?>
                Anda memiliki tunggakan selisih ongkir yang harus dilunasi sebelum membuat pengiriman baru. Pelunasan (top up saldo) hanya dapat dilakukan oleh administrator toko.
                <?php endif; ?>
            </p>

            <div class="aw-balance-breakdown">
                <div class="aw-balance-row">
                    <span class="aw-balance-label">Saldo Saat Ini</span>
                    <span class="aw-balance-value aw-text-danger" id="aw-nb-current-balance">Rp 0</span>
                </div>
                <div class="aw-balance-row">
                    <span class="aw-balance-label">Tunggakan</span>
                    <span class="aw-balance-value" id="aw-nb-debt">Rp 0</span>
                </div>
                <div class="aw-balance-row aw-balance-total-row">
                    <span class="aw-balance-label">Minimal Top Up</span>
                    <span class="aw-balance-value" id="aw-nb-minimum-topup">Rp 0</span>
                </div>
            </div>

            <!-- Why the balance is negative (filled from API last_adjustment, hidden if absent) -->
            <div class="aw-nb-adjustment-info" id="aw-nb-adjustment-info" style="display: none;">
                <p class="aw-nb-adjustment-title"><span class="dashicons dashicons-info"></span> Penyebab tunggakan</p>
                <p class="aw-nb-adjustment-reason" id="aw-nb-adjustment-reason"></p>
                <p class="aw-nb-adjustment-meta" id="aw-nb-adjustment-meta"></p>
            </div>

            <p class="aw-nb-claims-link" style="margin: 0 0 16px; font-size: 12px; color: #50575e;">
                Detail sengketa pengiriman (kendala selisih ongkir) dan riwayatnya ada di menu
                <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=claims')); ?>" target="_blank" rel="noopener">Klaim &amp; Kendala</a>.
            </p>

            <?php if ($aw_can_topup) : ?>
            <!-- Settlement top-up options (admin only). Amounts are set by JS >= minimum_topup -->
            <div class="aw-quick-topup">
                <p class="aw-quick-topup-label">Pilih nominal pelunasan:</p>
                <div class="aw-quick-topup-options aw-nb-quick-options">
                    <button type="button" class="aw-quick-topup-btn aw-nb-quick-btn" data-amount="0"></button>
                    <button type="button" class="aw-quick-topup-btn aw-nb-quick-btn" data-amount="0"></button>
                    <button type="button" class="aw-quick-topup-btn aw-nb-quick-btn" data-amount="0"></button>
                </div>
                <div class="aw-custom-topup">
                    <label for="aw-nb-custom-amount">Atau masukkan nominal lain:</label>
                    <div class="aw-custom-topup-input">
                        <span class="aw-currency-prefix">Rp</span>
                        <input type="number" id="aw-nb-custom-amount" min="10000" step="1000" placeholder="Minimum 10.000">
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">Batal</button>
            <?php if ($aw_can_topup) : ?>
            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" id="aw-nb-topup-btn">
                <span class="dashicons dashicons-yes-alt"></span> Lunasi Sekarang
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
/* Negative Balance Modal Styles */
.aw-modal-header-danger {
    background: linear-gradient(135deg, #d63638, #b32d2e);
    color: #fff;
}

.aw-modal-header-danger .dashicons {
    color: #fff;
}

.aw-modal-header-danger .aw-modal-close {
    color: #fff;
}

.aw-modal-header-danger .aw-modal-close:hover {
    background: rgba(255, 255, 255, 0.2);
}

.aw-nb-warning-icon {
    text-align: center;
    margin-bottom: 15px;
}

.aw-nb-warning-icon .dashicons {
    font-size: 48px;
    width: 48px;
    height: 48px;
    color: #d63638;
    background: #fff5f5;
    padding: 15px;
    border-radius: 50%;
}

.aw-nb-adjustment-info {
    background: #f0f6fc;
    border-left: 4px solid #2271b1;
    border-radius: 4px;
    padding: 12px 15px;
    margin-bottom: 20px;
}

.aw-nb-adjustment-title {
    font-weight: 600;
    color: #1d2327;
    margin: 0 0 6px;
    font-size: 13px;
}

.aw-nb-adjustment-title .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
    color: #2271b1;
    vertical-align: text-bottom;
}

.aw-nb-adjustment-reason {
    color: #50575e;
    font-size: 13px;
    margin: 0 0 4px;
}

.aw-nb-adjustment-meta {
    color: #787c82;
    font-size: 12px;
    margin: 0;
}

.aw-nb-quick-options {
    grid-template-columns: repeat(3, 1fr);
}
</style>
