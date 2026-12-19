<?php
/**
 * Language Settings Page
 *
 * @package AgenWebsite Shipping
 * @since 2.2.6
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get current saved data
$data = get_option('aw_shipping_settings', []);

// Language presets URLs
$lang_presets = [
    'id' => aw_shipping_plugin_url() . '/data/lang-id.json',
    'en' => aw_shipping_plugin_url() . '/data/lang-en.json',
];

$pinpoint_defaults = aw_shipping_pinpoint_text_defaults();

// Define language options using same structure as settings-general.php
$options = [
    // Language Preset Selector
    'lang_preset_title' => [
        'id' => 'lang_preset_title',
        'title' => __('Pilih Template Bahasa', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Pilih template bahasa untuk mengisi semua field dengan teks default.', 'agenwebsite-shipping')
    ],
    'lang_preset_selector' => [
        'id' => 'lang_preset_selector',
        'title' => __('Template Bahasa', 'agenwebsite-shipping'),
        'type' => 'custom',
        'path' => '' // Will be handled inline
    ],

    // Checkout & City Selection
    'lang_checkout_title' => [
        'id' => 'lang_checkout_title',
        'title' => __('Checkout & Pemilihan Kota', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks yang ditampilkan pada halaman checkout dan pemilihan kota.', 'agenwebsite-shipping')
    ],
    'lang_city_label' => [
        'id' => 'lang_city_label',
        'title' => __('Label Kota', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kota / Kecamatan',
        'description' => __('Label field kota saat filter provinsi aktif.', 'agenwebsite-shipping')
    ],
    'lang_city_label_full' => [
        'id' => 'lang_city_label_full',
        'title' => __('Label Kota (Lengkap)', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Provinsi / Kota / Kecamatan',
        'description' => __('Label field kota saat filter provinsi nonaktif.', 'agenwebsite-shipping')
    ],
    'lang_city_placeholder' => [
        'id' => 'lang_city_placeholder',
        'title' => __('Placeholder Kota', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Klik untuk memilih kota/kecamatan'
    ],
    'lang_city_placeholder_full' => [
        'id' => 'lang_city_placeholder_full',
        'title' => __('Placeholder Kota (Lengkap)', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Klik untuk memilih provinsi/kota/kecamatan'
    ],
    'lang_cart_city_label' => [
        'id' => 'lang_cart_city_label',
        'title' => __('Label Kota Tujuan (Cart)', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kota Tujuan'
    ],
    'lang_total_weight' => [
        'id' => 'lang_total_weight',
        'title' => __('Label Total Berat', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Total berat'
    ],

    // Checkout Field Labels
    'lang_fields_title' => [
        'id' => 'lang_fields_title',
        'title' => __('Label Field Checkout', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Nama/label field standar pada halaman checkout. Kosongkan untuk memakai teks default Bahasa Indonesia.', 'agenwebsite-shipping')
    ],
    'lang_field_first_name' => [
        'id' => 'lang_field_first_name',
        'title' => __('Label Nama Depan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nama Depan'
    ],
    'lang_field_last_name' => [
        'id' => 'lang_field_last_name',
        'title' => __('Label Nama Belakang', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nama Belakang'
    ],
    'lang_field_company' => [
        'id' => 'lang_field_company',
        'title' => __('Label Perusahaan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nama Perusahaan'
    ],
    'lang_field_country' => [
        'id' => 'lang_field_country',
        'title' => __('Label Negara', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Negara / Wilayah'
    ],
    'lang_field_address_1' => [
        'id' => 'lang_field_address_1',
        'title' => __('Label Alamat', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Alamat'
    ],
    'lang_field_address_2' => [
        'id' => 'lang_field_address_2',
        'title' => __('Label Alamat (Baris 2)', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Alamat (Baris 2)'
    ],
    'lang_field_postcode' => [
        'id' => 'lang_field_postcode',
        'title' => __('Label Kode Pos', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kode Pos'
    ],
    'lang_field_phone' => [
        'id' => 'lang_field_phone',
        'title' => __('Label Nomor HP', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nomor HP / WhatsApp'
    ],
    'lang_field_email' => [
        'id' => 'lang_field_email',
        'title' => __('Label Email', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Alamat Email'
    ],
    'lang_field_order_comments' => [
        'id' => 'lang_field_order_comments',
        'title' => __('Label Catatan Pesanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Catatan Pesanan'
    ],

    // City Popup
    'lang_popup_title_section' => [
        'id' => 'lang_popup_title_section',
        'title' => __('Popup Pencarian Kota', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks yang ditampilkan pada popup pencarian kota.', 'agenwebsite-shipping')
    ],
    'lang_popup_title' => [
        'id' => 'lang_popup_title',
        'title' => __('Judul Popup', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Pilih Lokasi'
    ],
    'lang_popup_search' => [
        'id' => 'lang_popup_search',
        'title' => __('Placeholder Pencarian', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Ketik nama kota atau kecamatan...'
    ],
    'lang_popup_loading' => [
        'id' => 'lang_popup_loading',
        'title' => __('Pesan Loading', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Mencari lokasi...'
    ],
    'lang_popup_no_results' => [
        'id' => 'lang_popup_no_results',
        'title' => __('Pesan Tidak Ditemukan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Tidak ada hasil yang ditemukan. Coba dengan kata kunci lain.'
    ],
    'lang_popup_error' => [
        'id' => 'lang_popup_error',
        'title' => __('Pesan Error', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Terjadi kesalahan saat mencari lokasi. Silakan coba lagi.'
    ],

    // Pinpoint Lokasi (Kurir Instan)
    'lang_pinpoint_title' => [
        'id' => 'lang_pinpoint_title',
        'title' => __('Pinpoint Lokasi (Kurir Instan)', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks kartu "Tentukan Lokasi Pengiriman", popup peta, dan pesannya. Kosongkan untuk memakai teks default.', 'agenwebsite-shipping')
    ],
    'lang_pinpoint_field_label' => [
        'id' => 'lang_pinpoint_field_label',
        'title' => __('Label Field', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_field_label']
    ],
    'lang_pinpoint_empty_title' => [
        'id' => 'lang_pinpoint_empty_title',
        'title' => __('Judul Kartu', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_empty_title'],
        'description' => __('Judul kartu saat titik lokasi belum dipilih.', 'agenwebsite-shipping')
    ],
    'lang_pinpoint_empty_desc' => [
        'id' => 'lang_pinpoint_empty_desc',
        'title' => __('Deskripsi Kartu', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_empty_desc']
    ],
    'lang_pinpoint_select_button' => [
        'id' => 'lang_pinpoint_select_button',
        'title' => __('Tombol Pilih Lokasi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_select_button']
    ],
    'lang_pinpoint_change_button' => [
        'id' => 'lang_pinpoint_change_button',
        'title' => __('Tombol Ubah Lokasi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_change_button'],
        'description' => __('Tombol di atas peta kecil setelah titik dipilih.', 'agenwebsite-shipping')
    ],
    'lang_pinpoint_modal_eyebrow' => [
        'id' => 'lang_pinpoint_modal_eyebrow',
        'title' => __('Label Atas Popup', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_modal_eyebrow']
    ],
    'lang_pinpoint_modal_title' => [
        'id' => 'lang_pinpoint_modal_title',
        'title' => __('Judul Popup Peta', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_modal_title']
    ],
    'lang_pinpoint_modal_subtitle' => [
        'id' => 'lang_pinpoint_modal_subtitle',
        'title' => __('Subjudul Popup Peta', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_modal_subtitle']
    ],
    'lang_pinpoint_search_placeholder' => [
        'id' => 'lang_pinpoint_search_placeholder',
        'title' => __('Placeholder Pencarian Alamat', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_search_placeholder']
    ],
    'lang_pinpoint_use_my_location' => [
        'id' => 'lang_pinpoint_use_my_location',
        'title' => __('Tombol Lokasi Saya', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_use_my_location']
    ],
    'lang_pinpoint_footer_hint' => [
        'id' => 'lang_pinpoint_footer_hint',
        'title' => __('Petunjuk Geser Peta', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_footer_hint']
    ],
    'lang_pinpoint_confirm_button' => [
        'id' => 'lang_pinpoint_confirm_button',
        'title' => __('Tombol Konfirmasi Titik', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_confirm_button']
    ],
    'lang_pinpoint_map_loading' => [
        'id' => 'lang_pinpoint_map_loading',
        'title' => __('Pesan Memuat Peta', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_map_loading']
    ],
    'lang_pinpoint_map_error' => [
        'id' => 'lang_pinpoint_map_error',
        'title' => __('Pesan Peta Gagal Dimuat', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_map_error']
    ],
    'lang_pinpoint_search_min_chars' => [
        'id' => 'lang_pinpoint_search_min_chars',
        'title' => __('Pesan Minimal Karakter', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_search_min_chars']
    ],
    'lang_pinpoint_searching' => [
        'id' => 'lang_pinpoint_searching',
        'title' => __('Pesan Sedang Mencari', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_searching']
    ],
    'lang_pinpoint_no_results' => [
        'id' => 'lang_pinpoint_no_results',
        'title' => __('Pesan Lokasi Tidak Ditemukan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_no_results']
    ],
    'lang_pinpoint_search_error' => [
        'id' => 'lang_pinpoint_search_error',
        'title' => __('Pesan Pencarian Gagal', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_search_error']
    ],
    'lang_pinpoint_finding_address' => [
        'id' => 'lang_pinpoint_finding_address',
        'title' => __('Pesan Mencari Alamat', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_finding_address']
    ],
    'lang_pinpoint_address_not_found' => [
        'id' => 'lang_pinpoint_address_not_found',
        'title' => __('Pesan Alamat Tidak Ditemukan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_address_not_found']
    ],
    'lang_pinpoint_geo_unsupported' => [
        'id' => 'lang_pinpoint_geo_unsupported',
        'title' => __('Pesan GPS Tidak Didukung', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_geo_unsupported']
    ],
    'lang_pinpoint_geo_failed' => [
        'id' => 'lang_pinpoint_geo_failed',
        'title' => __('Pesan GPS Gagal', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_geo_failed']
    ],
    'lang_pinpoint_geo_denied' => [
        'id' => 'lang_pinpoint_geo_denied',
        'title' => __('Pesan Izin Lokasi Ditolak', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_geo_denied']
    ],
    'lang_pinpoint_updating' => [
        'id' => 'lang_pinpoint_updating',
        'title' => __('Pesan Memperbarui Lokasi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_updating']
    ],
    'lang_pinpoint_updated' => [
        'id' => 'lang_pinpoint_updated',
        'title' => __('Pesan Lokasi Berhasil Disimpan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_updated']
    ],
    'lang_pinpoint_address_changed' => [
        'id' => 'lang_pinpoint_address_changed',
        'title' => __('Pesan Alamat Berubah (titik dihapus)', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_address_changed']
    ],
    'lang_pinpoint_error_prefix' => [
        'id' => 'lang_pinpoint_error_prefix',
        'title' => __('Awalan Pesan Error', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_error_prefix']
    ],
    'lang_pinpoint_success_prefix' => [
        'id' => 'lang_pinpoint_success_prefix',
        'title' => __('Awalan Pesan Berhasil', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => $pinpoint_defaults['lang_pinpoint_success_prefix']
    ],

    // Shipping Display
    'lang_shipping_title' => [
        'id' => 'lang_shipping_title',
        'title' => __('Tampilan Pengiriman', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks untuk label metode pengiriman dan kecepatan.', 'agenwebsite-shipping')
    ],
    'lang_shipping_header' => [
        'id' => 'lang_shipping_header',
        'title' => __('Header Pengiriman', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Pilih Metode Pengiriman'
    ],
    'lang_speed_instant' => [
        'id' => 'lang_speed_instant',
        'title' => __('Label Instan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Instan'
    ],
    'lang_speed_sameday' => [
        'id' => 'lang_speed_sameday',
        'title' => __('Label Sameday', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Sameday'
    ],
    'lang_speed_express' => [
        'id' => 'lang_speed_express',
        'title' => __('Label Express', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Express'
    ],
    'lang_speed_regular' => [
        'id' => 'lang_speed_regular',
        'title' => __('Label Regular', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Regular'
    ],
    'lang_speed_kargo' => [
        'id' => 'lang_speed_kargo',
        'title' => __('Label Kargo', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kargo/Trucking'
    ],
    'lang_price_cheap' => [
        'id' => 'lang_price_cheap',
        'title' => __('Label Harga Ekonomis', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Ekonomis (< Rp10.000)'
    ],
    'lang_price_standard' => [
        'id' => 'lang_price_standard',
        'title' => __('Label Harga Standar', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Standar (Rp10.000 - Rp20.000)'
    ],
    'lang_price_priority' => [
        'id' => 'lang_price_priority',
        'title' => __('Label Harga Prioritas', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Prioritas (> Rp20.000)'
    ],
    'lang_service_count' => [
        'id' => 'lang_service_count',
        'title' => __('Suffix Jumlah Layanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'layanan',
        'description' => __('Contoh: "3 layanan"', 'agenwebsite-shipping')
    ],
    'lang_option_count' => [
        'id' => 'lang_option_count',
        'title' => __('Suffix Jumlah Opsi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'opsi',
        'description' => __('Contoh: "5 opsi"', 'agenwebsite-shipping')
    ],
    'lang_group_custom' => [
        'id' => 'lang_group_custom',
        'title' => __('Label Grup Custom Tarif', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kurir Toko',
        'description' => __('Judul grup layanan Custom Tarif pada tampilan "Kelompokkan berdasarkan Kurir".', 'agenwebsite-shipping')
    ],
    'lang_group_other' => [
        'id' => 'lang_group_other',
        'title' => __('Label Grup Lainnya', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Lainnya',
        'description' => __('Judul grup untuk layanan yang kurirnya tidak dikenali.', 'agenwebsite-shipping')
    ],

    // Insurance
    'lang_insurance_title' => [
        'id' => 'lang_insurance_title',
        'title' => __('Asuransi', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks untuk fitur asuransi pengiriman.', 'agenwebsite-shipping')
    ],
    'lang_insurance_label' => [
        'id' => 'lang_insurance_label',
        'title' => __('Label Asuransi Pengiriman', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Asuransi Pengiriman'
    ],
    'lang_insurance_product' => [
        'id' => 'lang_insurance_product',
        'title' => __('Label Asuransi Produk', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Asuransi Produk'
    ],
    'lang_insurance_required' => [
        'id' => 'lang_insurance_required',
        'title' => __('Label Wajib', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Wajib'
    ],
    'lang_insurance_optional' => [
        'id' => 'lang_insurance_optional',
        'title' => __('Label Opsional', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Opsional'
    ],
    'lang_insurance_error' => [
        'id' => 'lang_insurance_error',
        'title' => __('Pesan Error Asuransi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Gagal memperbarui asuransi. Silakan coba lagi.'
    ],

    // Tracking
    'lang_tracking_title' => [
        'id' => 'lang_tracking_title',
        'title' => __('Tracking', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks untuk fitur pelacakan paket.', 'agenwebsite-shipping')
    ],
    'lang_tracking_button' => [
        'id' => 'lang_tracking_button',
        'title' => __('Tombol Lacak', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Lacak Resi'
    ],
    'lang_tracking_label' => [
        'id' => 'lang_tracking_label',
        'title' => __('Label Nomor Resi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nomor Resi'
    ],
    'lang_tracking_error' => [
        'id' => 'lang_tracking_error',
        'title' => __('Pesan Error Tracking', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Terjadi kesalahan silahkan coba kembali.'
    ],

    // Email Template
    'lang_email_title_section' => [
        'id' => 'lang_email_title_section',
        'title' => __('Email Template', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks untuk email notifikasi pengiriman.', 'agenwebsite-shipping')
    ],
    'lang_email_greeting' => [
        'id' => 'lang_email_greeting',
        'title' => __('Salam Email', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Halo %s,',
        'description' => __('%s akan diganti dengan nama pelanggan.', 'agenwebsite-shipping')
    ],
    'lang_email_order_number' => [
        'id' => 'lang_email_order_number',
        'title' => __('Label Nomor Pesanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nomor Pesanan:'
    ],
    'lang_email_order_date' => [
        'id' => 'lang_email_order_date',
        'title' => __('Label Tanggal Pesanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Tanggal Pesanan:'
    ],
    'lang_email_courier' => [
        'id' => 'lang_email_courier',
        'title' => __('Label Kurir', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Kurir Pengiriman:'
    ],
    'lang_email_tracking_number' => [
        'id' => 'lang_email_tracking_number',
        'title' => __('Label Nomor Resi', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Nomor Resi:'
    ],
    'lang_email_tracking_instruction' => [
        'id' => 'lang_email_tracking_instruction',
        'title' => __('Instruksi Tracking', 'agenwebsite-shipping'),
        'type' => 'textarea',
        'default' => 'Anda dapat melacak status pengiriman pesanan Anda kapan saja dengan mengklik tombol di atas atau menggunakan nomor resi yang telah kami berikan.'
    ],
    'lang_email_contact_message' => [
        'id' => 'lang_email_contact_message',
        'title' => __('Pesan Kontak', 'agenwebsite-shipping'),
        'type' => 'textarea',
        'default' => 'Jika Anda memiliki pertanyaan tentang pesanan Anda, silakan hubungi kami.'
    ],
    'lang_email_shipping_details' => [
        'id' => 'lang_email_shipping_details',
        'title' => __('Header Detail Pengiriman', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'DETAIL PENGIRIMAN'
    ],
    'lang_email_track_order' => [
        'id' => 'lang_email_track_order',
        'title' => __('Header Lacak Pesanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'LACAK PESANAN ANDA'
    ],
    'lang_email_click_link' => [
        'id' => 'lang_email_click_link',
        'title' => __('Teks Klik Link', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Klik link berikut untuk melacak pesanan Anda: %s',
        'description' => __('%s akan diganti dengan URL tracking.', 'agenwebsite-shipping')
    ],
    'lang_email_order_details' => [
        'id' => 'lang_email_order_details',
        'title' => __('Header Detail Pesanan', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'DETAIL PESANAN'
    ],

    // Other
    'lang_other_title' => [
        'id' => 'lang_other_title',
        'title' => __('Lainnya', 'agenwebsite-shipping'),
        'type' => 'title',
        'description' => __('Teks umum lainnya.', 'agenwebsite-shipping')
    ],
    'lang_subsidy_label' => [
        'id' => 'lang_subsidy_label',
        'title' => __('Label Subsidi Ongkir', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Subsidi Ongkir'
    ],
    'lang_general_error' => [
        'id' => 'lang_general_error',
        'title' => __('Pesan Error Umum', 'agenwebsite-shipping'),
        'type' => 'text',
        'default' => 'Terjadi kesalahan. Silakan coba lagi.'
    ],
];

$tab = 'language';
?>

<form action="" method="POST">
    <table class="form-table">
        <tbody>
        <?php
        foreach ($options as $key => $line) :
            $value = (isset($data[$key]) ? $data[$key] : (isset($line['default']) ? $line['default'] : ''));
            ?>
            <tr class="wrap-<?php echo $key; ?>">
                <?php if ($line['type'] == 'title') : ?>
                    <th class="for-title settings-section-title" scope="row" colspan="3">
                        <div class="section-title-wrapper">
                            <h3 for="agenwebsite_shipping[<?php echo $key; ?>]">
                                <span class="dashicons dashicons-admin-settings"></span>
                                <?php echo $line['title']; ?>
                            </h3>
                            <?php if (!empty($line['description'])) : ?>
                                <p class="section-description"><?php echo $line['description']; ?></p>
                            <?php endif; ?>
                        </div>
                    </th>
                <?php elseif ($key === 'lang_preset_selector') : ?>
                    <th scope="row">
                        <label><?php echo $line['title']; ?></label>
                    </th>
                    <td colspan="2">
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <select id="aw-language-preset" class="regular-text" style="max-width: 200px;">
                                <option value=""><?php esc_html_e('-- Pilih Bahasa --', 'agenwebsite-shipping'); ?></option>
                                <option value="id">Bahasa Indonesia</option>
                                <option value="en">English</option>
                            </select>
                            <button type="button" id="aw-load-preset" class="aw-button aw-button-secondary">
                                <?php esc_html_e('Muat Template', 'agenwebsite-shipping'); ?>
                            </button>
                        </div>
                        <p class="field-description"><?php esc_html_e('Klik "Muat Template" untuk mengisi form. Perubahan belum tersimpan sampai Anda klik "Save Changes".', 'agenwebsite-shipping'); ?></p>
                        <div id="aw-preset-notice" style="display: none; margin-top: 10px;"></div>
                    </td>
                <?php else : ?>
                    <th scope="row">
                        <label for="agenwebsite_shipping[<?php echo $key; ?>]">
                            <?php echo $line['title']; ?>
                        </label>
                    </th>
                    <td colspan="2">
                        <?php if ($line['type'] == 'textarea') : ?>
                            <textarea name="agenwebsite_shipping[<?php echo $key; ?>]"
                                      id="<?php echo $key; ?>"
                                      class="regular-text aw-lang-field"
                                      data-lang-key="<?php echo $key; ?>"
                                      rows="3"
                                      autocomplete="off"><?php echo esc_textarea($value); ?></textarea>
                        <?php else : ?>
                            <input name="agenwebsite_shipping[<?php echo $key; ?>]"
                                   type="text"
                                   id="<?php echo $key; ?>"
                                   value="<?php echo esc_attr($value); ?>"
                                   class="regular-text aw-lang-field"
                                   data-lang-key="<?php echo $key; ?>"
                                   autocomplete="off">
                        <?php endif; ?>
                        <?php if (!empty($line['description'])) : ?>
                            <p class="field-description"><?php echo $line['description']; ?></p>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <input type="hidden" name="page" value="agenwebsite_shipping">
    <input type="hidden" name="action" value="save">
    <?php wp_nonce_field(AWShipping_Settings::SETTINGS_NONCE_ACTION, AWShipping_Settings::SETTINGS_NONCE_FIELD); ?>
    <input type="hidden" name="tab" value="<?php echo $tab; ?>"/>
    <input type="submit" name="submit" id="submit" class="aw-button aw-button-primary aw-btn aw-btn-primary" style="margin: 10px;" value="Save Changes">
</form>

<script type="text/javascript">
jQuery(document).ready(function($) {
    var langPresets = <?php echo json_encode($lang_presets); ?>;

    // Load preset button click
    $('#aw-load-preset').on('click', function() {
        var selectedLang = $('#aw-language-preset').val();

        if (!selectedLang) {
            showNotice('<?php esc_html_e('Silakan pilih bahasa terlebih dahulu.', 'agenwebsite-shipping'); ?>', 'error');
            return;
        }

        var presetUrl = langPresets[selectedLang];
        if (!presetUrl) {
            showNotice('<?php esc_html_e('Template bahasa tidak ditemukan.', 'agenwebsite-shipping'); ?>', 'error');
            return;
        }

        // Show loading state
        var $btn = $(this);
        var originalText = $btn.text();
        $btn.text('<?php esc_html_e('Memuat...', 'agenwebsite-shipping'); ?>').prop('disabled', true);

        // Fetch JSON
        $.ajax({
            url: presetUrl,
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                populateFields(data);
                showNotice('<?php esc_html_e('Template berhasil dimuat. Klik "Save Changes" untuk menyimpan.', 'agenwebsite-shipping'); ?>', 'success');
            },
            error: function(xhr, status, error) {
                showNotice('<?php esc_html_e('Gagal memuat template bahasa.', 'agenwebsite-shipping'); ?>', 'error');
            },
            complete: function() {
                $btn.text(originalText).prop('disabled', false);
            }
        });
    });

    // Populate form fields from JSON data
    function populateFields(data) {
        // Flatten nested structure
        var flatData = {};

        $.each(data, function(category, values) {
            if (typeof values === 'object' && category !== 'language_name' && category !== 'language_code') {
                $.each(values, function(key, value) {
                    flatData[key] = value;
                });
            }
        });

        // Update form fields
        $('.aw-lang-field').each(function() {
            var $field = $(this);
            var key = $field.data('lang-key');

            if (flatData.hasOwnProperty(key)) {
                $field.val(flatData[key]);
                $field.css('background-color', '#fffbeb');
            }
        });
    }

    // Show notice
    function showNotice(message, type) {
        var $notice = $('#aw-preset-notice');
        var className = type === 'success' ? 'notice notice-success' : 'notice notice-error';
        $notice.html('<div class="' + className + '" style="padding: 10px; margin: 0;"><p>' + message + '</p></div>').slideDown(200);

        setTimeout(function() {
            $notice.slideUp(200);
        }, 5000);
    }
});
</script>
