<?php
/**
 * AWB Confirmation Modal - Packing evidence reminder + insurance recommendation
 *
 * Shown after the merchant clicks "Buat AWB" in the rate modal, before the
 * shipment is actually created. Always reminds about the packing video and the
 * weighing photo; conditionally recommends enabling shipping insurance when the
 * product value far exceeds the shipping cost.
 *
 * @package AgenWebsite Shipping
 * @since 2.3.26
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-awb-confirm-modal" class="aw-modal aw-modal-stacked" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header aw-modal-header-awbc">
            <h3>
                <span class="dashicons dashicons-shield-alt"></span>
                <?php esc_html_e('Sebelum Membuat Resi', 'agenwebsite-shipping'); ?>
            </h3>
            <button type="button" class="aw-modal-close" data-dismiss="aw-awb-confirm-modal" aria-label="<?php esc_attr_e('Tutup', 'agenwebsite-shipping'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="aw-modal-body">
            <p class="aw-awbc-intro">
                <?php esc_html_e('Lengkapi bukti pengiriman berikut agar klaim Anda dapat diproses jika terjadi masalah.', 'agenwebsite-shipping'); ?>
            </p>

            <ul class="aw-awbc-checklist">
                <li class="aw-awbc-checklist-item">
                    <span class="aw-awbc-checklist-icon dashicons dashicons-video-alt2"></span>
                    <span class="aw-awbc-checklist-text">
                        <strong><?php esc_html_e('Rekam video proses packing', 'agenwebsite-shipping'); ?></strong>
                        <span><?php esc_html_e('Video tanpa jeda dari barang kosong sampai paket tertutup rapat. Ini bukti wajib saat mengajukan klaim paket hilang atau rusak.', 'agenwebsite-shipping'); ?></span>
                    </span>
                </li>
                <li class="aw-awbc-checklist-item">
                    <span class="aw-awbc-checklist-icon dashicons dashicons-image-filter"></span>
                    <span class="aw-awbc-checklist-text">
                        <strong><?php esc_html_e('Foto proses penimbangan berat', 'agenwebsite-shipping'); ?></strong>
                        <span><?php esc_html_e('Pastikan angka timbangan terbaca jelas. Ini bukti Anda jika kurir menagih selisih berat di kemudian hari.', 'agenwebsite-shipping'); ?></span>
                        <?php // Filled by openAwbConfirmModal() with the weight the resi is booked on ?>
                        <span class="aw-awbc-weight" id="aw-awbc-weight" style="display: none;"></span>
                    </span>
                </li>
            </ul>

            <div class="aw-awbc-insurance" id="aw-awbc-insurance-block" style="display: none;">
                <div class="aw-awbc-insurance-head">
                    <span class="dashicons dashicons-warning"></span>
                    <strong><?php esc_html_e('Nilai barang jauh lebih tinggi dari ongkos kirim', 'agenwebsite-shipping'); ?></strong>
                </div>
                <div class="aw-awbc-insurance-figures">
                    <div class="aw-awbc-figure">
                        <span class="aw-awbc-figure-label"><?php esc_html_e('Nilai Barang', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-awbc-figure-value" id="aw-awbc-value">-</span>
                    </div>
                    <span class="aw-awbc-figure-sep dashicons dashicons-arrow-right-alt"></span>
                    <div class="aw-awbc-figure">
                        <span class="aw-awbc-figure-label"><?php esc_html_e('Ongkos Kirim', 'agenwebsite-shipping'); ?></span>
                        <span class="aw-awbc-figure-value" id="aw-awbc-shipping">-</span>
                    </div>
                </div>
                <p class="aw-awbc-insurance-desc">
                    <?php esc_html_e('Tanpa asuransi, ganti rugi dari kurir dibatasi maksimal 10x ongkos kirim. Kami sarankan aktifkan asuransi pengiriman untuk melindungi nilai barang ini.', 'agenwebsite-shipping'); ?>
                </p>
                <button type="button" class="aw-btn aw-button aw-btn-primary aw-awbc-insurance-btn" id="aw-awbc-enable-insurance">
                    <span class="dashicons dashicons-shield"></span>
                    <?php esc_html_e('Aktifkan Asuransi', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>

        <div class="aw-modal-footer aw-awbc-footer">
            <label class="aw-awbc-dontshow" for="aw-awbc-dont-show">
                <input type="checkbox" id="aw-awbc-dont-show">
                <span><?php esc_html_e('Jangan tampilkan lagi (7 hari)', 'agenwebsite-shipping'); ?></span>
            </label>
            <div class="aw-awbc-footer-actions">
                <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="aw-awb-confirm-modal">
                    <?php esc_html_e('Batal', 'agenwebsite-shipping'); ?>
                </button>
                <button type="button" class="aw-btn aw-button aw-button-primary aw-btn-primary" id="aw-awbc-proceed">
                    <span class="dashicons dashicons-yes"></span>
                    <?php esc_html_e('Proses Sekarang', 'agenwebsite-shipping'); ?>
                </button>
            </div>
        </div>
    </div>
</div>
