<?php
/**
 * Cek Ongir Tab Result
 *
 * @author AgenWebsite
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly
$id = 'tab';
?>

    <h4><?php printf(__('Biaya kirim ke %s ( Berat: %u%s )', 'agenwebsite-shipping'), $tujuan['kota'] . ', ' . $tujuan['district'], $tujuan['weight'], $tujuan['weight_unit']); ?></h4>

<?php foreach ($layanan as $nama_layanan => $data_layanan): ?>

    <div class="layanan <?php echo $data_layanan['courier']; ?>"
         style="background-image:url(<?php echo $data_layanan['courier_logo']; ?>)">
        <div class="nama_paket">
            <?php echo sprintf('%s', strtoupper($data_layanan['label'])); ?>
        </div>
        <div class="jenis_paket">
            <?php echo __('Dokumen/Paket', 'agenwebsite-shipping'); ?>
        </div>
        <div class="estimasi_hari">
            <?php echo $data_layanan['etd']; ?>
        </div>
        <div class="harga_paket">
            <?php echo wc_price($data_layanan['price']); ?>
        </div>
    </div>

<?php endforeach; ?>