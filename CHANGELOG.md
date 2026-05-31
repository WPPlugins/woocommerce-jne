## Version 9.2.20
- Diskon ongkir otomatis! Dapatkan kupon potongan ongkir langsung saat membuat pengiriman — cek kupon yang tersedia dan nikmati diskon langsung dari halaman order
- Selesaikan misi & dapatkan reward — sistem misi yang diperbarui dengan reward yang bisa langsung diklaim
- Estimasi waktu pickup kini ditampilkan saat memilih tarif pengiriman
- Proses checkout lebih cepat — optimasi loading saat pelanggan menambahkan produk ke keranjang
- Perbaikan tampilan & navigasi halaman pengaturan

## Version 9.2.19
- Dukungan tipe pengiriman Drop Off — pengguna kini bisa pilih antara PICKUP atau DROP saat membuat resi di fulfillment
- Kalkulasi berat volumetrik/dimensi ditambahkan ke perhitungan tarif ongkir — dimensi paket (P/L/T) kini dikirim ke API
- Refaktor email notifikasi pengiriman — dihapus dari Action Scheduler, kini langsung dikirim via trigger() dengan guard check yang lebih ketat
- Dukungan meta Everpro di AWB callback — pembersihan meta key Everpro saat gagal dan tracking status Everpro
- Catatan order saat AWB gagal disederhanakan — tidak lagi menyebutkan kredit saldo
- Perbaikan format tanggal di halaman tracking — validasi strtotime() dan penggunaan aw_shipping_convert_date() yang konsisten
- Overhaul UI modal fulfillment — layout dua kolom, skeleton loading, ringkasan order di header, ukuran modal lebih besar (xlarge)
- Perbaikan AJAX tracking agar tidak wp_die() saat AWB atau kurir kosong

## Version 9.2.18
- Dukungan field kota & pinpoint di halaman My Account > Edit Alamat — pelanggan kini bisa update lokasi pengiriman tanpa harus checkout
- Field pinpoint billing dan shipping kini terpisah dengan penyimpanan ke user meta untuk persistensi antar sesi
- Tab baru "Callback" di pengaturan Fulfillment untuk konfigurasi status update dan revert status saat AWB gagal
- AWB callback kini mendukung tipe status_update untuk transisi order ke completed saat resi menunjukkan terkirim
- Koordinat order (lat/lng) kini diekstrak untuk kalkulasi tarif kurir instan di fulfillment
- Kontrol centering peta pinpoint kini hanya tampil di perangkat mobile untuk UX yang lebih bersih
- Perbaikan trigger update_checkout agar tidak dipanggil di halaman My Account

## Version 9.2.17
- Fitur lacak resi langsung dari halaman daftar order fulfillment dengan modal tracking baru
- Email notifikasi pengiriman kini dikirim secara async via Action Scheduler untuk performa lebih baik
- Input resi manual kini otomatis sinkron ke meta fulfillment (kolom Resi & Packing Slip langsung terupdate)
- Resi dari fulfillment system kini read-only di metabox order — tidak bisa ditimpa manual
- AWB callback kini mengisi meta tracking customer-facing untuk kompatibilitas template email
- Packing slip menampilkan jumlah item (contoh: "Produk x2") agar lebih informatif
- Tracking API kini menyertakan verifikasi nomor telepon dan penanganan error yang lebih baik
- Versi aset CSS/JS kini menggunakan konstanta AW_SHIPPING_VERSION untuk cache busting otomatis

## Version 9.2.16
- FIX - Harga item di fulfillment kini menggunakan harga aktual dari order (setelah diskon/kupon), bukan harga produk asli
- Validasi provinsi dihapus dari subsidi ongkir dan custom tariff — kini hanya butuh nama dan nilai
- Field nomor telepon billing dan shipping kini wajib diisi di checkout
- Timeout API ditingkatkan ke 300 detik untuk mendukung proses yang lebih lama

## Version 9.2.15
- Fitur COD fee kini otomatis mengaktifkan gateway COD di WooCommerce saat disimpan, dengan indikator status COD di halaman pengaturan
- COD otomatis disembunyikan saat pelanggan memilih kurir instan (GoSend) — hanya tampil untuk kurir domestik dan internasional
- Wizard setup kini menandai paket lisensi yang sedang aktif dan pre-fill pengaturan sebelumnya (origin, kurir, lisensi) saat dijalankan ulang
- Default filter provinsi diubah ke nonaktif untuk pengguna gratis

## Version 9.2.14
- Asuransi pengiriman kini hanya tampil di checkout saat metode pengiriman AgenWebsite dipilih — otomatis tersembunyi jika kurir lain digunakan
- Tambah tombol "Switch ke Checkout Klasik" pada notifikasi WooCommerce Blocks, dengan opsi toggle di tab Diagnostik untuk paksa menggunakan checkout legacy
- FIX - Label asuransi, tracking, dan subsidi ongkir kini tersedia di frontend melalui pengaturan "Ubah Bahasa"
- FIX - Field angka di pengaturan kini mendukung min/max/step secara fleksibel (tidak wajib keduanya)
- FIX - Kurir instan: provinsi kini diset sebelum kota agar tidak tertimpa oleh handler perubahan provinsi
- FIX - Checkbox pengaturan kini tersimpan dengan benar saat dinonaktifkan (hidden input fallback)

## Version 9.2.13
- FIX - Penanganan error dari API yang dikembalikan dengan status HTTP 200 pada proses pembuatan resi dan top-up saldo, sehingga pesan error tampil jelas ke pengguna
- FIX - Label biaya asuransi di checkout kini mengikuti pengaturan "Ubah Bahasa" dengan benar (tidak lagi tertimpa oleh pengaturan tab Asuransi)
- FIX - Tab Cek Ongkir di halaman produk kini mengikuti opsi aktif/nonaktif dan label kustom sesuai pengaturan

## Version 9.2.12
- Tampilan wizard pemilihan lisensi yang lebih informatif — fitur setiap paket kini terlihat jelas dengan badge PRO dan layout yang lebih rapi

## Version 9.2.11
- FIX - Call to undefined function agenwebsite_use_consolidated_menu() - menu helper file was not loaded

## Version 9.2.10
- Menambahkan fitur menu terpadu untuk semua plugin AgenWebsite

## Version 9.2.9
- Pengguna Eksklusif kini mendapat diskon ongkir otomatis! Harga pengiriman langsung dipotong saat checkout dan pembuatan resi - tampil jelas dengan harga coret dan label "Hemat". Pengguna Gratis bisa melihat preview potensi penghematan dengan badge PRO sebagai teaser upgrade.

## Version 9.2.8
- FIX - City/District popup now closes automatically after location selection
- FIX - Close button (×) and ESC key work properly on city popup
- FIX - No more "zombie modal" blocking checkout after city selection

## Version 9.0.8
- COMPATIBLE - WooCommerce v9.9.4
- COMPATIBLE - WordPress v6.8.1
- Fix some bugs and improvements

## Version 9.0.7
- COMPATIBLE - WooCommerce v9.8.3
- COMPATIBLE - WordPress v6.8.1
- Fix some bugs and improvements

## Version 9.0.6
- COMPATIBLE - WooCommerce v9.8.1
- Fix some bugs and improvements

## Version 9.0.5
- COMPATIBLE - WooCommerce v9.8.1
- Fix some bugs and improvements

## Version 9.0.4
- COMPATIBLE - WooCommerce v9.8.0
- Fix some bugs and improvements

## Version 9.0.3
- COMPATIBLE - WooCommerce v9.7.0
- Fix some bugs and improvements

## Version 9.0.2
- COMPATIBLE - Compatible to PHP 8.1, 8.2 and 8.3

## Version 9.0.1
- COMPATIBLE - Compatible to PHP 8.1, 8.2 and 8.3

## Version 9.0.0
- FIX - Compatible to WooCommerce 9.5.1
- FIX - Compatible to WordPress 5.7

## Version 8.2.6
- FIX - Compatible to WooCommerce 5.0.0
- FIX - Compatible to WordPress 5.7
- TWEAK - Make getting cost and city faster

## Version 8.2.0
- FIX - Compatible to WooCommerce 3.5.x
- FIX - Compatible to WordPress 4.9.6
- TWEAK - Make getting cost and city faster

## Version 8.1.05
- FIX - Compatible to WordPress 4.7.2
- FIX - Handle WooCommerce Delete Choosen JS file
- FIX - slug 'wc_jne' to 'jne_shipping'

## Version 8.1.04
- FIX - Compatible to WordPress 4.5.3

## Version 8.1.03
- FIX - Compatible to WordPress 4.4.2

## Version 8.1.02
- NEW - Shortcode JNE Tracking ( Exclusive Version )
- NEW - Shortcode Cek Ongkir ( Exclusive Version )
- NEW - Add label free shipping ( Exclusive Version )
- FIX - Handling International Country
- FIX - Calculate JNE Weight
- FIX - Sorting default shipping ( Full & Exclusive Version )
- TWEAK - Support with POS Shipping

## Version 8.1.01
- Perbaikan Free Shipping ( Exclusive Version )
- Perbaikan berat virtual product
- Perbaikan bug auto fill alamat

## Version 8.1.0
- Penambahan validasi data kota
- Penambahan fitur packing kayu ( Exclusive Version )
- Penambahan tombol Jabodetabek di free shipping ( Exclusive Version )
- Penambahan shipping JNE di edit billing address
- Penambahan opsi untuk mengharuskan asuransi produk ( Full & Exclusive Version )
- Penambahan estimasi hari di pilihan layanan JNE di checkout
- Penambahan Informasi ketika meminta data JNE
- Penambahan file asli js dan css
- Perbaikan free shipping ( Exclusive Version )
- Perbaikan select2 agar bisa dinonaktifkan
- Perbaikan selector elemen select
- Perbaikan total weight di table review order checkout
- Perbaikan tampilan cek ongkir mendukung semua device ( Exclusive Version )
- Perbaikan param teks required
- Perbaikan captcha JNE tracking ( Exclusive Version )
- Perbaikan bug unexpected function
- Perbaikan bug funciton wc_get_price_decimals

## Version 8.0.0
- Penambahan checkout integrasi Provinsi, Kota, dan Kecamatan
- Penambahan calculate shipping select2 ( Full & Exclusive Version )
- Penambahan calculate shipping integrasi Provinsi, Kota dan Kecamatan ( Full & Exclusive Version )
- Penambahan WooCommerce JNE Settings Status Report
- Perbaikan data kota diload lebih cepat
- Perbaikan bug: calculate shipping ( Full & Exclusive Version )
- Dan banyak sekali penyempurnaan performance plugin

## Version 7.0.2
- Perbaikan bug pembelian kedua shipping tidak muncul
- Perbaikan bug Shipping Calculator
- Perbaikan layout di Theme Mindig

## Version 7.0.1
- Perbaikan bug layanan jne
- Perbaikan bug select2 dan chosen
- Perbaikan bug pengiriman gratis

## Version 7.0.0
- Kompatibel dengan WooCommerce versi 2.2.11
- Update interface admin terbaru
- Update interface free shipping
- Fitur reorder layanan
- Fitur extra cost per layanan

## Version 6.3.0
- Perbaikan beberapa bug
- Full kompabilitas WooCommerce versi 2.2.10
- Penambahan extra cost untuk pengiriman
- Penambahan fitur pemilihan kota yang gratis

## Version 6.2.0
- Improvisasi code php
- Launching WooCommerce JNE Shipping ( Exclusive Version )
- Perbaikan dan improvisasi semua data jne
- Perbaikan javascript jne

## Version 6.1.1
- Perbaikan table jne

## Version 6.1.0
- Perbaikan bug kota tidak tampil di checkout
- Perbaikan Tarif JNE tidak terinput di Invoice
- Perbaikan tampilan notice / warning

## Version 6.0.3
- Perbaikan bug halaman admin

## Version 6.0.2
- Perbaikan bug url Settings JNE di Plugins
- Perbaikan bug data kota

## Version 6.0.1
- Perbaikan bug checkout pada kaitan country dengan city
- Perubahan form provinsi berada di atas kota

## Version 6.0.0
- Penambahan fitur provinsi yang terhubung dengan kota
- Penambahan fitur shipping calculator
- Integrasi kota JNE di Edit Billing / Shipping Address di My Account
- Perbaikan bug Invalid Shipping Method
- Perubahan format data kota
- Perubahan penempatan upload data kota di wp-content / uploads
- Menghapus fitur Show Data dan Fix Bug

## Version 5.1.6
- Perbaikan chosen di checkout

## Version 5.1.5
- Perbaikan tanpa chosen plugin dapat bekerja dengan baik

## Version 5.1.4
- Perbaikan bug halaman checkout

## Version 5.1.3
- Perbaikan halaman setting jne di woocommerce versi 2.0.x

## Version 5.1.2
- Kompatibel dengan WooCommerce versi 2.0.x dan WooCommerce versi 2.1.x

## Version 5.1.1
- Perbaikan beberapa bug

## Version 5.1.0
- Perbaikan kompatibilitas pada woocommerce versi 2.1

## Version 5.0.0
- Improvisasi sistem yang memungkinkan load lebih cepat
- Penambahan fitur perhitungan berat berdasarkan gram
- Penambahan fitur Backup Data
- Penambahan fitur Fix Bug
- Perubahan sistem dari database menjadi file
- Perbaikan beberapa bug

## Version 4.2.3
- Perbaikan sistim perhitungan berat produk

## Version 4.2.2
- Perbaikan form checkout kota tidak bisa dibuka dibeberapa theme

## Version 4.2.1
- Perbaikan form checkout
- Penambahan fitur show data
- Fitur upload hanya bisa untuk CSV

## Version 4.2.0
- Perbaikan billing dan shipping kota
- Perbaikan field checkout kota
- Penambahan file woocommerce-jne.css
- Penambahan fitur aktifkan layanan ( REG, OKE dan YES )
- Penambahan fitur tampilan city ( Full Width, Left dan Right )
- Penambahan fitur gratis pengiriman
- Perubahan halaman admin
- Menghapus fitur show data

## Version 4.1.6
- Perbaikan bug

## Version 4.1.5
- Perbaikan bug perhitungan berat

## Version 4.1.4
- Perbaikan javascript woocommerce jne shipping

## Version 4.1.3
- Perbaikan bug checkout
- Perubahan javascript woocommerce
- Perbaikan bug harga gratis

## Version 4.1.2
- Perbaikan bug javascript

## Version 4.1.1
- Perbaikan bug perhitungan berat

## Version 4.1.0
- Perbaikan beberapa bug dan error
- Penambahan fitur import city by text
- Penambahan fitur toggle jne data
- Penambahan fitur hapus semua data
- Perubahan fitur perhitungan JNE Asuransi berdasarkan perhitungan JNE
- Perubahan fitur perhitungan berat berdasarkan perhitungan JNE
- Perubahan fitur dropdown kota

## Version 4.0.0
- Perbaikan beberapa bug dan error
- Update penyederhanaan WooCommerce JNE Shipping
- Penambahan fitur default weight
- Perubahan format data menjadi KOTA,HARGA_OKE,HARGA_REG,HARGA_YES
- Penambahan fitur otomatis ongkos kirim ( Limited Version )
- Penambahan fitur JNE Tracking ( Limited Version )
- Pengembalian fitur Kode Pos 

## Version 3.0.1
- Update harga JNE Jakarta 2013

## Version 3.0.0
- Perbaikan fitur asuransi
- Perubahan style list data
- Penambahan edit data
- Penghapusan Textarea data
- Penghapusan negara yang diizinkan

## Version 2.0.0
- Penambahan support WooCommerce versi 2.0.1
- Perbaikan beberapa bug dan error
- Penambahan fitur asuransi *Premium Only*
- Penambahan berapa banyak kota
- Penambahan fitur check update

## Version 1.0.3
- Pembetulan beberapa bug dan error

## Version 1.0.2
- Penambahan fitur Import City by Text
- Mudah untuk mengedit kembali dari Text Area yang sudah ada
- Perubahan link credits

## Version 1.0.1
- Updated Opsi JNE REG/OKE/JNE
- Pilihan Negara yang diizinkan
- Penambahan fungsi jika kota kosong maka opsi jasa pengiriman tidak ada dan tidak bisa mengirim barang
- Pembetulan fungsi - fungsi yang error
- Penambahan Link Video Tutorial

## Version 1.0.0
- Product Launching