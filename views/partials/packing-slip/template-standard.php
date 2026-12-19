<?php
/**
 * Packing Slip — Template "Resi 1 — Standar"
 *
 * The original 104mm thermal layout, now with a configurable store logo header,
 * a settings-driven code (barcode/QR) and pre-masked receiver details.
 *
 * Included from AWShipping_Fulfillment_Packing_Slip::render_packing_slip(), so
 * $this and $data are in scope. Relies mostly on the shared <head> CSS.
 *
 * @var array $data
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<style>
    .tpl-standard .store-logo { max-height: 12mm; max-width: 45mm; object-fit: contain; }
    .tpl-standard .store-name { font-size: 13pt; font-weight: bold; }
    .tpl-standard .svc-courier-logo { max-height: 6mm; max-width: 18mm; object-fit: contain; vertical-align: middle; margin-right: 3px; }
    .tpl-standard .barcode-section .aw-qr-img { margin: 0 auto; }
</style>

<!-- Header -->
<div class="slip-header">
    <?php if (!empty($data['show_logo']) && !empty($data['store_logo'])): ?>
        <img src="<?php echo esc_url($data['store_logo']); ?>" alt="<?php echo esc_attr($data['store_name']); ?>" class="store-logo">
    <?php else: ?>
        <span class="store-name"><?php echo esc_html($data['store_name']); ?></span>
    <?php endif; ?>
    <span class="cod-badge"><?php echo esc_html($data['payment_label']); ?></span>
</div>

<!-- Code (barcode or QR) -->
<div class="barcode-section">
    <?php echo $this->get_code_markup($data['tracking_number'], array('bar_height' => 60, 'bar_width' => 2, 'qr_size' => 110)); ?>
    <div class="tracking-number">No Resi: <?php echo esc_html($data['tracking_number']); ?></div>
</div>

<!-- Info Row -->
<div class="info-row">
    <div class="info-cell wide">
        <span class="info-label">No. Order:</span>
        <span class="info-value"><?php echo esc_html($data['order_number']); ?></span>
    </div>
    <div class="info-cell">
        <span class="info-label">Layanan:</span>
        <span class="info-value">
            <?php if (!empty($data['courier_logo'])): ?>
                <img src="<?php echo esc_url($data['courier_logo']); ?>" alt="<?php echo esc_attr($data['courier']); ?>" class="svc-courier-logo">
            <?php endif; ?>
            <?php echo esc_html($data['service_code'] !== '' ? $data['service_code'] : $data['courier']); ?>
        </span>
    </div>
</div>

<div class="info-row">
    <div class="info-cell">
        <span class="info-label">Berat:</span>
        <span class="info-value"><?php echo esc_html($data['weight']); ?> kg</span>
    </div>
    <div class="info-cell" style="text-align: right;">
        <span class="shipment-type"><?php echo esc_html($data['shipment_type']); ?></span>
    </div>
</div>

<!-- Location Row -->
<div class="location-row">
    <div class="location-cell">
        <span class="location-label">Asal</span>
        <div class="location-code"><?php echo esc_html($data['shipper']['postcode']); ?></div>
    </div>
    <div class="location-cell">
        <span class="location-label">Tujuan</span>
        <div class="location-code"><?php echo esc_html($data['receiver']['postcode']); ?></div>
    </div>
</div>

<!-- Address Section -->
<div class="address-section">
    <div class="address-cell">
        <div class="address-title">Pengirim</div>
        <div class="address-line">Nama: <?php echo esc_html($data['shipper']['name']); ?></div>
        <div class="address-line">Nomor Telepon: <?php echo esc_html($data['shipper']['phone']); ?></div>
    </div>
    <div class="address-cell receiver">
        <div class="address-title">Penerima</div>
        <div class="address-line">Nama: <?php echo esc_html($data['receiver']['name']); ?></div>
        <div class="address-line">Nomor Telepon: <?php echo esc_html($data['receiver']['phone']); ?></div>
        <div class="address-line">Alamat Lengkap: <?php echo esc_html($data['receiver']['full_address']); ?></div>
    </div>
</div>

<!-- Products Section -->
<div class="products-section">
    <table class="products-table">
        <thead>
            <tr>
                <th class="col-no">#</th>
                <th class="col-name">Nama Produk</th>
                <th class="col-sku">SKU</th>
                <th class="col-var">Variasi</th>
                <th class="col-qty">Qty</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($data['items'] as $i => $row): ?>
                <tr>
                    <td class="col-no"><?php echo esc_html($i + 1); ?></td>
                    <td class="col-name"><?php echo esc_html($row['name']); ?></td>
                    <td class="col-sku"><?php echo esc_html($row['sku']); ?></td>
                    <td class="col-var"><?php echo esc_html($row['variation']); ?></td>
                    <td class="col-qty"><?php echo esc_html($row['qty']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!empty($data['notes'])): ?>
        <div class="products-notes">
            Catatan: <?php echo esc_html($data['notes']); ?>
        </div>
    <?php endif; ?>
</div>
