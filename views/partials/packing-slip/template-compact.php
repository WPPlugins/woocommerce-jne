<?php
/**
 * Packing Slip — Template "Resi 2 — Ringkas"
 *
 * A marketplace-style shipping label (boxed header, big code, penerima/pengirim,
 * payment status, product table) reflowed to the shared 104mm thermal width.
 *
 * Included from AWShipping_Fulfillment_Packing_Slip::render_packing_slip(); $this
 * and $data are in scope. All CSS is scoped under .tpl-compact.
 *
 * @var array $data
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

$svc = $data['service_code'] !== '' ? $data['service_code'] : $data['courier'];
?>
<style>
    .slip.tpl-compact { padding: 2mm; font-size: 8pt; }
    .tpl-compact * { box-sizing: border-box; }
    .tpl-compact .cmp-label { border: 2px solid #000; }
    .tpl-compact .cmp-row { display: flex; }

    .tpl-compact .cmp-top {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1.5mm 2mm; border-bottom: 2px solid #000; gap: 2mm;
    }
    .tpl-compact .cmp-top .store-logo { max-height: 9mm; max-width: 30mm; object-fit: contain; }
    .tpl-compact .cmp-top .store-name { font-size: 10pt; font-weight: bold; }
    .tpl-compact .cmp-service { font-size: 15pt; font-weight: bold; letter-spacing: 1px; }
    .tpl-compact .cmp-top .courier-logo { max-height: 8mm; max-width: 24mm; object-fit: contain; }
    .tpl-compact .cmp-top .courier-name { font-size: 9pt; font-weight: bold; text-transform: uppercase; }

    .tpl-compact .cmp-resi { border-bottom: 2px solid #000; }
    .tpl-compact .cmp-resi .cell { padding: 1mm 2mm; border-right: 2px solid #000; }
    .tpl-compact .cmp-resi .cell:last-child { border-right: none; flex: 1; }
    .tpl-compact .cmp-resi .k { font-size: 6.5pt; font-weight: bold; text-transform: uppercase; }
    .tpl-compact .cmp-resi .v { font-size: 10pt; font-weight: bold; word-break: break-all; }

    .tpl-compact .cmp-code {
        text-align: center; padding: 2mm 1mm; border-bottom: 2px dashed #000;
    }
    .tpl-compact .cmp-code svg { max-width: 100%; height: auto; }
    .tpl-compact .cmp-code .aw-qr-img { margin: 0 auto; }

    .tpl-compact .cmp-parties { border-bottom: 1px solid #000; }
    .tpl-compact .cmp-parties .cell { flex: 1; padding: 1.5mm 2mm; border-right: 1px solid #000; }
    .tpl-compact .cmp-parties .cell:last-child { border-right: none; }
    .tpl-compact .cmp-parties .lbl { font-weight: bold; }
    .tpl-compact .cmp-parties .val { font-weight: bold; font-size: 9pt; }

    .tpl-compact .cmp-addr { border-bottom: 2px solid #000; }
    .tpl-compact .cmp-addr .cell { flex: 1; padding: 1.5mm 2mm; border-right: 1px solid #000; font-size: 7.5pt; }
    .tpl-compact .cmp-addr .cell:last-child { border-right: none; }

    .tpl-compact .cmp-boxes { border-bottom: 2px solid #000; }
    .tpl-compact .cmp-boxes .cell { flex: 1; padding: 1mm 2mm; border-right: 1px solid #000; font-weight: bold; text-align: center; }
    .tpl-compact .cmp-boxes .cell:last-child { border-right: none; }

    .tpl-compact .cmp-pay {
        display: flex; align-items: center; gap: 2mm;
        padding: 1mm 2mm; 
    }
    .tpl-compact .cmp-pay .badge {
        border: 1.5px solid #000; padding: 0.5mm 2mm; font-weight: bold; font-size: 9pt;
    }
    .tpl-compact .cmp-pay .amt { font-weight: bold; }

    .tpl-compact .cmp-berat { display: flex; align-items: center; justify-content: space-between; padding: 1.5mm 2mm; }
    .tpl-compact .cmp-berat .info .line { font-size: 9pt; font-weight: bold; }
    .tpl-compact .cmp-berat .code svg { max-width: 26mm; height: auto; }

    .tpl-compact .cmp-products { margin-top: 2mm; }
    .tpl-compact .cmp-products table { width: 100%; border-collapse: collapse; font-size: 8pt; }
    .tpl-compact .cmp-products th { text-align: left; border-bottom: 1.5px solid #000; padding: 1mm; }
    .tpl-compact .cmp-products td { padding: 1mm; vertical-align: top; word-break: break-word; border-bottom: 1px solid #ddd; }
    .tpl-compact .cmp-products .c-no { width: 6%; }
    .tpl-compact .cmp-products .c-sku { width: 16%; }
    .tpl-compact .cmp-products .c-var { width: 20%; }
    .tpl-compact .cmp-products .c-qty { width: 8%; text-align: center; }
    .tpl-compact .cmp-pesan { font-size: 8pt; margin-top: 1mm; font-weight: bold; }
</style>

<div class="cmp-label">
    <!-- Top: store logo | service type | courier -->
    <div class="cmp-top">
        <?php if (!empty($data['show_logo']) && !empty($data['store_logo'])): ?>
            <img src="<?php echo esc_url($data['store_logo']); ?>" alt="<?php echo esc_attr($data['store_name']); ?>" class="store-logo">
        <?php else: ?>
            <span class="store-name"><?php echo esc_html($data['store_name']); ?></span>
        <?php endif; ?>
        <span class="cmp-service"><?php echo esc_html($svc); ?></span>
        <?php if (!empty($data['courier_logo'])): ?>
            <img src="<?php echo esc_url($data['courier_logo']); ?>" alt="<?php echo esc_attr($data['courier']); ?>" class="courier-logo">
        <?php else: ?>
            <span class="courier-name"><?php echo esc_html($data['courier']); ?></span>
        <?php endif; ?>
    </div>

    <!-- Service / No. Resi -->
    <div class="cmp-resi cmp-row">
        <div class="cell">
            <div class="k">Layanan</div>
            <div class="v"><?php echo esc_html($svc); ?></div>
        </div>
        <div class="cell">
            <div class="k">No. Resi</div>
            <div class="v"><?php echo esc_html($data['tracking_number']); ?></div>
        </div>
    </div>

    <!-- Big code -->
    <div class="cmp-code">
        <?php echo $this->get_code_markup($data['tracking_number'], array('bar_height' => 70, 'bar_width' => 2, 'qr_size' => 120)); ?>
    </div>

    <!-- Penerima / Pengirim -->
    <div class="cmp-parties cmp-row">
        <div class="cell">
            <span class="lbl">Penerima:</span> <span class="val"><?php echo esc_html($data['receiver']['name']); ?></span>
        </div>
        <div class="cell">
            <span class="lbl">Pengirim:</span> <span class="val"><?php echo esc_html($data['shipper']['name']); ?></span>
        </div>
    </div>

    <!-- Addresses -->
    <div class="cmp-addr cmp-row">
        <div class="cell"><?php echo esc_html($data['receiver']['full_address']); ?></div>
        <div class="cell">
            <?php echo esc_html($data['shipper']['phone']); ?><br>
            <?php echo esc_html($data['shipper']['city']); ?>
        </div>
    </div>

    <!-- City / District boxes -->
    <div class="cmp-boxes cmp-row">
        <div class="cell"><?php echo esc_html($data['receiver']['city']); ?></div>
        <div class="cell"><?php echo esc_html($data['receiver']['district'] !== '' ? $data['receiver']['district'] : $data['receiver']['subdistrict']); ?></div>
    </div>

    <!-- Payment status -->

    <!-- Berat / No. Pesanan + small code -->
    <div class="cmp-berat">
        <div class="info">
            <div class="line">Berat: <?php echo esc_html($data['weight']); ?> kg</div>
            <div class="line">No. Pesanan: <?php echo esc_html($data['order_number']); ?></div>
        </div>
        <div class="code">
            <div class="cmp-pay">
                <span class="badge"><?php echo esc_html($data['payment_label']); ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Products (outside the label box, same slip) -->
<div class="cmp-products">
    <table>
        <thead>
            <tr>
                <th class="c-no">#</th>
                <th class="c-name">Nama Produk</th>
                <th class="c-sku">SKU</th>
                <th class="c-var">Variasi</th>
                <th class="c-qty">Qty</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($data['items'] as $i => $row): ?>
                <tr>
                    <td class="c-no"><?php echo esc_html($i + 1); ?></td>
                    <td class="c-name"><?php echo esc_html($row['name']); ?></td>
                    <td class="c-sku"><?php echo esc_html($row['sku']); ?></td>
                    <td class="c-var"><?php echo esc_html($row['variation']); ?></td>
                    <td class="c-qty"><?php echo esc_html($row['qty']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="cmp-pesan">Pesan: (<?php echo esc_html($data['order_number']); ?>)</div>
    <?php if (!empty($data['notes'])): ?>
        <div class="cmp-pesan" style="font-weight: normal;">Catatan: <?php echo esc_html($data['notes']); ?></div>
    <?php endif; ?>
</div>
