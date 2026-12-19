<?php
/**
 * Input Resi Manual modal - orders shipped abroad (AWShipping_International_Resi)
 *
 * Generate Resi cannot book an international AWB, so the merchant drops the
 * parcel off at the courier and types the resi here. Filled and submitted by
 * assets/js/fulfillment-international.js; nothing here calls the AWB API or
 * touches the balance.
 *
 * @var array $couriers code => label
 *
 * @package AgenWebsite Shipping
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-intl-resi-modal" class="aw-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="aw-intl-resi-title">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-small">
        <div class="aw-modal-header">
            <h3>
                <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                <span id="aw-intl-resi-title"><?php esc_html_e('Input Resi Manual', 'agenwebsite-shipping'); ?></span>
            </h3>
            <button type="button" class="aw-modal-close" data-dismiss="modal" aria-label="<?php esc_attr_e('Tutup', 'agenwebsite-shipping'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="aw-modal-body">
            <p class="aw-intl-resi-order">
                <?php
                printf(
                    /* translators: 1: order number, 2: destination country */
                    esc_html__('Pesanan %1$s ke %2$s', 'agenwebsite-shipping'),
                    '<strong id="aw-intl-resi-order">-</strong>',
                    '<strong id="aw-intl-resi-country">-</strong>'
                );
                ?>
            </p>

            <div class="aw-intl-resi-intro">
                <?php
                printf(
                    /* translators: %s: shipping method chosen by the buyer */
                    esc_html__('Kiriman luar negeri belum bisa dibuat otomatis. Antar paket ke agen JNE atau kantor pos sesuai layanan yang dipilih pembeli: %s.', 'agenwebsite-shipping'),
                    '<strong id="aw-intl-resi-method">-</strong>'
                );
                ?>
            </div>

            <label class="aw-intl-resi-label" for="aw-intl-resi-courier"><?php esc_html_e('Kurir', 'agenwebsite-shipping'); ?></label>
            <select id="aw-intl-resi-courier" class="aw-intl-resi-field">
                <option value=""><?php esc_html_e('Pilih kurir', 'agenwebsite-shipping'); ?></option>
                <?php foreach ($couriers as $code => $label) : ?>
                    <option value="<?php echo esc_attr($code); ?>"><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>

            <label class="aw-intl-resi-label" for="aw-intl-resi-number"><?php esc_html_e('Nomor Resi', 'agenwebsite-shipping'); ?></label>
            <input type="text" id="aw-intl-resi-number" class="aw-intl-resi-field" maxlength="40"
                   autocomplete="off" autocapitalize="characters" spellcheck="false"
                   placeholder="<?php esc_attr_e('Ketik nomor resi dari kurir', 'agenwebsite-shipping'); ?>">
            <p class="aw-intl-resi-hint"><?php esc_html_e('5-40 karakter: huruf, angka, atau tanda hubung (-). Tanpa biaya, saldo tidak dipotong.', 'agenwebsite-shipping'); ?></p>

            <div id="aw-intl-resi-error" class="aw-intl-resi-error" role="alert" style="display: none;"></div>
        </div>

        <div class="aw-modal-footer aw-intl-resi-footer">
            <button type="button" class="aw-btn aw-button aw-intl-resi-remove" id="aw-intl-resi-remove" style="display: none;">
                <?php esc_html_e('Hapus Resi', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">
                <?php esc_html_e('Batal', 'agenwebsite-shipping'); ?>
            </button>
            <button type="button" class="aw-btn aw-button aw-btn-primary" id="aw-intl-resi-save">
                <?php esc_html_e('Simpan', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>
