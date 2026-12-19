<?php
/**
 * Cancel Shipment Modal - cancel a shipment that is still "Menunggu Resi", or
 * whose resi is generated but not yet picked up by the courier
 *
 * Only printed when the integrator opts into `cancel_waiting_awb` (Everpro).
 * Confirming posts aw_fulfillment_cancel_shipment; on success the order goes
 * back to the status it had before Generate Resi.
 *
 * @package AgenWebsite Shipping
 * @since 2.3.29
 */
if (!defined('ABSPATH')) {
    exit;
}

// reason => shown only while the resi is not generated yet
$cancel_reasons = array(
    __('Salah pilih kurir atau layanan', 'agenwebsite-shipping') => false,
    __('Alamat atau data penerima berubah', 'agenwebsite-shipping') => false,
    __('Pesanan dibatalkan pembeli', 'agenwebsite-shipping') => false,
    __('Kurir tidak datang untuk pickup', 'agenwebsite-shipping') => false,
    __('Resi terlalu lama tidak terbit', 'agenwebsite-shipping') => true,
);
?>
<div id="aw-cancel-shipment-modal" class="aw-modal aw-modal-stacked" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-small">
        <div class="aw-modal-header">
            <h3>
                <span class="dashicons dashicons-dismiss"></span>
                <?php esc_html_e('Batalkan Pengiriman', 'agenwebsite-shipping'); ?>
            </h3>
            <button type="button" class="aw-modal-close" data-dismiss="aw-cancel-shipment-modal" aria-label="<?php esc_attr_e('Tutup', 'agenwebsite-shipping'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="aw-modal-body">
            <p class="aw-cancel-intro">
                <?php
                printf(
                    /* translators: 1: order number, 2: courier */
                    esc_html__('Pengiriman pesanan %1$s (%2$s) akan dibatalkan dan status pesanan dikembalikan seperti sebelum Generate Resi, jadi Anda bisa membuat resi baru.', 'agenwebsite-shipping'),
                    '<strong id="aw-cancel-order-number">-</strong>',
                    '<span id="aw-cancel-courier">-</span>'
                );
                ?>
            </p>

            <p class="aw-cancel-awb-note" id="aw-cancel-awb-note" style="display: none;">
                <?php
                printf(
                    /* translators: %s: tracking number */
                    esc_html__('Resi %s ikut dibatalkan dan tidak bisa dipakai lagi. Pembatalan hanya bisa selama paket belum di-pickup kurir.', 'agenwebsite-shipping'),
                    '<strong id="aw-cancel-awb">-</strong>'
                );
                ?>
            </p>

            <label class="aw-cancel-label" for="aw-cancel-reason"><?php esc_html_e('Alasan pembatalan', 'agenwebsite-shipping'); ?></label>
            <select id="aw-cancel-reason" class="aw-cancel-field">
                <?php foreach ($cancel_reasons as $reason => $waiting_only) : ?>
                    <option value="<?php echo esc_attr($reason); ?>"<?php echo $waiting_only ? ' data-waiting-only="1"' : ''; ?>><?php echo esc_html($reason); ?></option>
                <?php endforeach; ?>
                <option value="other"><?php esc_html_e('Lainnya', 'agenwebsite-shipping'); ?></option>
            </select>

            <textarea id="aw-cancel-reason-other" class="aw-cancel-field" rows="2" maxlength="200" style="display: none;"
                      placeholder="<?php esc_attr_e('Tuliskan alasan pembatalan', 'agenwebsite-shipping'); ?>"></textarea>

            <div id="aw-cancel-error" class="aw-cancel-error" style="display: none;"></div>
        </div>

        <div class="aw-modal-footer aw-cancel-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="aw-cancel-shipment-modal">
                <?php esc_html_e('Tutup', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-btn aw-button aw-cancel-confirm" id="aw-cancel-confirm">
                <?php esc_html_e('Ya, Batalkan Pengiriman', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>
