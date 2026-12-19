<?php
/**
 * Packing Slip (Template Resi) Settings Tab
 *
 * Configure the printed packing slip: template layout, store logo, privacy
 * masking and code symbology. Saved into aw_shipping_settings['packing_slip']
 * via the standard action=save handler (fields prefixed agenwebsite_shipping[...]).
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

// Enable the WordPress media uploader for the store logo picker.
if (function_exists('wp_enqueue_media')) {
    wp_enqueue_media();
}

$settings = get_option('aw_shipping_settings', array());
$ps = isset($settings['packing_slip']) && is_array($settings['packing_slip']) ? $settings['packing_slip'] : array();

$template   = isset($ps['template']) ? $ps['template'] : 'standard';
if (!in_array($template, array('standard', 'compact', 'invoice'), true)) {
    $template = 'standard';
}
$show_logo  = (isset($ps['show_logo']) ? $ps['show_logo'] : 'no') === 'yes' ? 'yes' : 'no';
$store_logo = isset($ps['store_logo']) ? $ps['store_logo'] : '';
$store_text = isset($ps['store_text']) ? $ps['store_text'] : '';
$mask_name  = (isset($ps['mask_name']) ? $ps['mask_name'] : 'no') === 'yes' ? 'yes' : 'no';
$mask_phone = (isset($ps['mask_phone']) ? $ps['mask_phone'] : 'no') === 'yes' ? 'yes' : 'no';
$code_type  = (isset($ps['code_type']) && $ps['code_type'] === 'qrcode') ? 'qrcode' : 'barcode';

// Try to find a recently shipped order to preview the slip.
$preview_url = '';
if (class_exists('AWShipping_Fulfillment_Packing_Slip') && function_exists('wc_get_orders')) {
    $preview_orders = wc_get_orders(array(
        'limit'        => 1,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'meta_key'     => '_aw_fulfillment_tracking_number',
        'meta_compare' => 'EXISTS',
        'return'       => 'ids',
    ));
    if (!empty($preview_orders)) {
        $preview_url = AWShipping_Fulfillment_Packing_Slip::get_packing_slip_url($preview_orders[0]);
    }
}

$templates = array(
    'standard' => array(
        'title' => __('Resi 1 — Standar', 'agenwebsite-shipping'),
        'desc'  => __('Layout thermal ringkas bawaan: header, kode, alamat pengirim/penerima, dan tabel produk.', 'agenwebsite-shipping'),
    ),
    'compact' => array(
        'title' => __('Resi 2 — Ringkas', 'agenwebsite-shipping'),
        'desc'  => __('Gaya label marketplace: kode besar, kotak Penerima/Pengirim, status pembayaran, tabel produk.', 'agenwebsite-shipping'),
    ),
    'invoice' => array(
        'title' => __('Resi 3 — Invoice', 'agenwebsite-shipping'),
        'desc'  => __('Gaya invoice: nomor INV, kurir + layanan, kode + kode booking, berat + ongkir, Kepada/Dari.', 'agenwebsite-shipping'),
    ),
);
?>

<style>
    .aw-ps-cards { display: flex; flex-wrap: wrap; gap: 12px; margin: 6px 0 4px; }
    .aw-ps-card {
        flex: 1; min-width: 180px; border: 2px solid #dcdcde; border-radius: 8px;
        padding: 14px; cursor: pointer; background: #fff; transition: border-color .15s, box-shadow .15s;
    }
    .aw-ps-card:hover { border-color: #2271b1; }
    .aw-ps-card.selected { border-color: #015C80; box-shadow: 0 0 0 1px #015C80 inset; background: #f3fafd; }
    .aw-ps-card input { margin-right: 6px; }
    .aw-ps-card .aw-ps-card-title { font-weight: 600; font-size: 14px; display: block; margin-bottom: 6px; }
    .aw-ps-card .aw-ps-card-desc { color: #555; font-size: 12px; line-height: 1.4; }
    .aw-ps-logo-preview { margin-top: 8px; }
    .aw-ps-logo-preview img { max-height: 64px; max-width: 220px; border: 1px solid #dcdcde; border-radius: 4px; padding: 4px; background: #fff; display: inline-block; }
    .aw-ps-radio-inline label { margin-right: 18px; }

    /* Custom-styled icon buttons (no reliance on WP .button / aw-button defaults) */
    .aw-ps-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        border: 1px solid #015C80;
        border-radius: 6px;
        background: #015C80;
        color: #fff;
        font-size: 13px;
        font-weight: 600;
        line-height: 1.2;
        cursor: pointer;
        text-decoration: none;
        vertical-align: middle;
        transition: background .15s ease, border-color .15s ease, box-shadow .15s ease;
    }
    .aw-ps-btn:hover { background: #01475f; border-color: #01475f; color: #fff; box-shadow: 0 1px 3px rgba(1, 92, 128, .25); }
    .aw-ps-btn:focus { outline: none; box-shadow: 0 0 0 2px rgba(1, 92, 128, .35); }
    .aw-ps-btn .dashicons { font-size: 16px; width: 16px; height: 16px; line-height: 16px; }
    .aw-ps-btn.is-outline { background: #fff; color: #015C80; }
    .aw-ps-btn.is-outline:hover { background: #f3fafd; color: #01475f; }
    .aw-ps-btn.is-danger { background: #fff; color: #b32d2e; border-color: #d6a2a2; }
    .aw-ps-btn.is-danger:hover { background: #fcecec; color: #8a2424; border-color: #b32d2e; }
</style>

<form action="" method="POST">
    <table class="form-table">
        <tbody>
            <!-- Section: Template -->
            <tr class="wrap-ps_template_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-media-document"></span>
                            <?php esc_html_e('Template Packing Slip (Resi)', 'agenwebsite-shipping'); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e('Pilih desain slip yang dicetak saat Generate Resi. Semua template menggunakan ukuran thermal 104mm.', 'agenwebsite-shipping'); ?></p>
                    </div>
                </th>
            </tr>

            <tr class="wrap-ps_template">
                <th scope="row"><label><?php esc_html_e('Pilih Template', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <div class="aw-ps-cards">
                        <?php foreach ($templates as $key => $tpl): ?>
                            <label class="aw-ps-card <?php echo $template === $key ? 'selected' : ''; ?>" data-value="<?php echo esc_attr($key); ?>">
                                <span class="aw-ps-card-title">
                                    <input type="radio" name="agenwebsite_shipping[packing_slip][template]" value="<?php echo esc_attr($key); ?>" <?php checked($template, $key); ?>>
                                    <?php echo esc_html($tpl['title']); ?>
                                </span>
                                <span class="aw-ps-card-desc"><?php echo esc_html($tpl['desc']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($preview_url): ?>
                        <p class="field-description">
                            <a href="<?php echo esc_url($preview_url); ?>" target="_blank" class="aw-ps-btn is-outline">
                                <span class="dashicons dashicons-visibility"></span>
                                <?php esc_html_e('Lihat Contoh Resi', 'agenwebsite-shipping'); ?>
                            </a>
                            <span style="margin-left:6px;"><?php esc_html_e('Membuka packing slip pesanan terakhir yang sudah punya resi (di tab baru). Anda juga bisa ganti template langsung di halaman cetak.', 'agenwebsite-shipping'); ?></span>
                        </p>
                    <?php else: ?>
                        <p class="field-description"><?php esc_html_e('Belum ada pesanan dengan nomor resi untuk pratinjau. Contoh akan tersedia setelah Anda Generate Resi pada sebuah pesanan.', 'agenwebsite-shipping'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>

            <!-- Section: Logo -->
            <tr class="wrap-ps_logo_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-format-image"></span>
                            <?php esc_html_e('Logo Toko', 'agenwebsite-shipping'); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e('Header slip menampilkan gambar logo bila diaktifkan; jika tidak, memakai Teks Header di bawah.', 'agenwebsite-shipping'); ?></p>
                    </div>
                </th>
            </tr>

            <tr class="wrap-ps_show_logo">
                <th scope="row"><label for="ps_show_logo"><?php esc_html_e('Tampilkan Logo', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[packing_slip][show_logo]" value="no">
                    <input type="checkbox" id="ps_show_logo" name="agenwebsite_shipping[packing_slip][show_logo]" value="yes" <?php checked($show_logo, 'yes'); ?>>
                    <label for="ps_show_logo"><span class="description"><?php esc_html_e('Tampilkan gambar logo di header slip. Jika nonaktif atau logo kosong, header memakai Teks Header di bawah.', 'agenwebsite-shipping'); ?></span></label>
                </td>
            </tr>

            <tr class="wrap-ps_store_logo">
                <th scope="row"><label><?php esc_html_e('Gambar Logo', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <input type="hidden" id="ps_store_logo" name="agenwebsite_shipping[packing_slip][store_logo]" value="<?php echo esc_attr($store_logo); ?>">
                    <button type="button" class="aw-ps-btn" id="ps_store_logo_btn">
                        <span class="dashicons dashicons-upload"></span>
                        <?php esc_html_e('Pilih / Unggah Logo', 'agenwebsite-shipping'); ?>
                    </button>
                    <button type="button" class="aw-ps-btn is-danger" id="ps_store_logo_remove" style="<?php echo $store_logo ? '' : 'display:none;'; ?>">
                        <span class="dashicons dashicons-trash"></span>
                        <?php esc_html_e('Hapus', 'agenwebsite-shipping'); ?>
                    </button>
                    <div class="aw-ps-logo-preview">
                        <img id="ps_store_logo_preview" src="<?php echo esc_url($store_logo); ?>" alt="" style="<?php echo $store_logo ? '' : 'display:none;'; ?>">
                    </div>
                    <p class="field-description"><?php esc_html_e('Gunakan gambar PNG/JPG dengan latar transparan/putih. Kosongkan untuk memakai Logo Situs.', 'agenwebsite-shipping'); ?></p>
                </td>
            </tr>

            <tr class="wrap-ps_store_text">
                <th scope="row"><label for="ps_store_text"><?php esc_html_e('Teks Header (Nama Toko)', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <input type="text" id="ps_store_text" name="agenwebsite_shipping[packing_slip][store_text]" value="<?php echo esc_attr($store_text); ?>" class="regular-text" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>" autocomplete="off">
                    <p class="field-description"><?php esc_html_e('Teks yang tampil di header slip ketika tidak ada gambar logo. Kosongkan untuk memakai nama situs.', 'agenwebsite-shipping'); ?></p>
                </td>
            </tr>

            <!-- Section: Privacy -->
            <tr class="wrap-ps_privacy_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-privacy"></span>
                            <?php esc_html_e('Privasi Penerima', 'agenwebsite-shipping'); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e('Sembunyikan sebagian data penerima (pembeli) pada slip.', 'agenwebsite-shipping'); ?></p>
                    </div>
                </th>
            </tr>

            <tr class="wrap-ps_mask_name">
                <th scope="row"><label for="ps_mask_name"><?php esc_html_e('Samarkan Nama', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[packing_slip][mask_name]" value="no">
                    <input type="checkbox" id="ps_mask_name" name="agenwebsite_shipping[packing_slip][mask_name]" value="yes" <?php checked($mask_name, 'yes'); ?>>
                    <label for="ps_mask_name"><span class="description"><?php esc_html_e('Samarkan nama penerima. Contoh: "Puji Hartono" → "Puji H*****".', 'agenwebsite-shipping'); ?></span></label>
                </td>
            </tr>

            <tr class="wrap-ps_mask_phone">
                <th scope="row"><label for="ps_mask_phone"><?php esc_html_e('Samarkan Telepon', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <input type="hidden" name="agenwebsite_shipping[packing_slip][mask_phone]" value="no">
                    <input type="checkbox" id="ps_mask_phone" name="agenwebsite_shipping[packing_slip][mask_phone]" value="yes" <?php checked($mask_phone, 'yes'); ?>>
                    <label for="ps_mask_phone"><span class="description"><?php esc_html_e('Samarkan nomor telepon penerima. Contoh: "081334695414" → "0813****414".', 'agenwebsite-shipping'); ?></span></label>
                </td>
            </tr>

            <!-- Section: Code -->
            <tr class="wrap-ps_code_title">
                <th class="for-title settings-section-title" scope="row" colspan="3">
                    <div class="section-title-wrapper">
                        <h3>
                            <span class="dashicons dashicons-tag"></span>
                            <?php esc_html_e('Kode Resi', 'agenwebsite-shipping'); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e('Pilih jenis kode yang dicetak pada slip.', 'agenwebsite-shipping'); ?></p>
                    </div>
                </th>
            </tr>

            <tr class="wrap-ps_code_type">
                <th scope="row"><label><?php esc_html_e('Jenis Kode', 'agenwebsite-shipping'); ?></label></th>
                <td colspan="2">
                    <div class="aw-ps-radio-inline">
                        <label>
                            <input type="radio" name="agenwebsite_shipping[packing_slip][code_type]" value="barcode" <?php checked($code_type, 'barcode'); ?>>
                            <?php esc_html_e('Barcode (Code 128)', 'agenwebsite-shipping'); ?>
                        </label>
                        <label>
                            <input type="radio" name="agenwebsite_shipping[packing_slip][code_type]" value="qrcode" <?php checked($code_type, 'qrcode'); ?>>
                            <?php esc_html_e('QR Code', 'agenwebsite-shipping'); ?>
                        </label>
                    </div>
                    <p class="field-description"><?php esc_html_e('Kode dibuat dari nomor resi dan tampil di setiap bagian kode pada slip.', 'agenwebsite-shipping'); ?></p>
                </td>
            </tr>
        </tbody>
    </table>

    <input type="hidden" name="page" value="agenwebsite_shipping">
    <input type="hidden" name="action" value="save">
    <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
    <input type="hidden" name="tab" value="fulfillment_packing_slip">
    <button type="submit" name="submit" id="submit" class="aw-ps-btn" style="margin: 10px;">
        <span class="dashicons dashicons-saved"></span>
        <?php esc_html_e('Simpan Perubahan', 'agenwebsite-shipping'); ?>
    </button>
</form>

<script type="text/javascript">
jQuery(document).ready(function ($) {
    // Highlight the selected template card
    $('.aw-ps-card').on('click', function () {
        $('.aw-ps-card').removeClass('selected');
        $(this).addClass('selected');
        $(this).find('input[type=radio]').prop('checked', true);
    });

    // Store logo media uploader
    var frame;
    $('#ps_store_logo_btn').on('click', function (e) {
        e.preventDefault();
        if (frame) { frame.open(); return; }
        frame = wp.media({
            title: '<?php echo esc_js(__('Pilih Logo Toko', 'agenwebsite-shipping')); ?>',
            button: { text: '<?php echo esc_js(__('Gunakan Logo Ini', 'agenwebsite-shipping')); ?>' },
            library: { type: 'image' },
            multiple: false
        });
        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            var url = attachment.url;
            $('#ps_store_logo').val(url);
            $('#ps_store_logo_preview').attr('src', url).show();
            $('#ps_store_logo_remove').show();
        });
        frame.open();
    });

    $('#ps_store_logo_remove').on('click', function (e) {
        e.preventDefault();
        $('#ps_store_logo').val('');
        $('#ps_store_logo_preview').attr('src', '').hide();
        $(this).hide();
    });
});
</script>
