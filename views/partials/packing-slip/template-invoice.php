<?php
/**
 * Packing Slip — Template "Resi 3 — Invoice"
 *
 * An invoice-style shipping slip (store logo + payment badge, INV number, courier
 * + service, code + booking note, weight + ongkir, Kepada/Dari, product list)
 * reflowed to the shared 104mm thermal width.
 *
 * Included from AWShipping_Fulfillment_Packing_Slip::render_packing_slip(); $this
 * and $data are in scope. All CSS is scoped under .tpl-invoice.
 *
 * @var array $data
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

$svc = $data['service_code'] !== '' ? $data['service_code'] : '';
?>
<style>
    .slip.tpl-invoice { padding: 2mm; font-size: 8pt; }
    .tpl-invoice * { box-sizing: border-box; }

    .tpl-invoice .inv-head {
        display: flex; align-items: center; justify-content: space-between;
        padding-bottom: 1.5mm; border-bottom: 1px solid #000; margin-bottom: 1.5mm; gap: 2mm;
    }
    .tpl-invoice .inv-head .store-logo { max-height: 10mm; max-width: 40mm; object-fit: contain; }
    .tpl-invoice .inv-head .store-name { font-size: 12pt; font-weight: bold; }
    .tpl-invoice .inv-head .pay-badge { font-size: 11pt; font-weight: bold; text-transform: uppercase; }

    .tpl-invoice .inv-invno { font-size: 8pt; margin-bottom: 1.5mm; }

    .tpl-invoice .inv-ship { display: flex; gap: 2mm; padding-bottom: 1.5mm; border-bottom: 1px solid #000; margin-bottom: 1.5mm; }
    .tpl-invoice .inv-ship .svc { flex: 1; display: flex; align-items: center; gap: 2mm; }
    .tpl-invoice .inv-ship .courier-logo { max-height: 9mm; max-width: 22mm; object-fit: contain; }
    .tpl-invoice .inv-ship .svc .txt { font-weight: bold; }
    .tpl-invoice .inv-ship .svc .txt .courier-name { display: block; font-size: 9pt; text-transform: uppercase; }
    .tpl-invoice .inv-ship .svc .txt .svc-name { display: block; font-size: 8pt; font-weight: normal; }
    .tpl-invoice .inv-ship .code { flex: 1; text-align: center; }
    .tpl-invoice .inv-ship .code svg { max-width: 100%; height: auto; }
    .tpl-invoice .inv-ship .code .aw-qr-img { margin: 0 auto; }
    .tpl-invoice .inv-ship .code .booking { font-size: 11pt; font-weight: bold; margin-top: 0.5mm; word-break: break-all; }
    .tpl-invoice .inv-ship .code .note { font-size: 6.5pt; font-style: italic; color: #333; }

    .tpl-invoice .inv-meta { display: flex; padding-bottom: 1.5mm; border-bottom: 1px solid #000; margin-bottom: 1.5mm; }
    .tpl-invoice .inv-meta .cell { flex: 1; }
    .tpl-invoice .inv-meta .k { font-weight: bold; font-size: 7pt; text-transform: uppercase; color: #333; }
    .tpl-invoice .inv-meta .v { font-size: 9pt; font-weight: bold; }

    .tpl-invoice .inv-parties { display: flex; gap: 2mm; padding-bottom: 1.5mm; border-bottom: 1px dashed #000; margin-bottom: 1.5mm; }
    .tpl-invoice .inv-parties .cell { flex: 1; font-size: 7.5pt; }
    .tpl-invoice .inv-parties .cell .who { font-weight: bold; font-size: 8pt; }
    .tpl-invoice .inv-parties .cell .nm { font-weight: bold; }

    .tpl-invoice .inv-products table { width: 100%; border-collapse: collapse; font-size: 8pt; }
    .tpl-invoice .inv-products th { text-align: left; border-bottom: 1px solid #000; padding: 1mm; }
    .tpl-invoice .inv-products th.j, .tpl-invoice .inv-products td.j { text-align: right; width: 16%; }
    .tpl-invoice .inv-products td { padding: 1mm; vertical-align: top; word-break: break-word; }
    .tpl-invoice .inv-products .ket { font-size: 7pt; color: #333; }
</style>

<!-- Header: store logo | payment badge -->
<div class="inv-head">
    <?php if (!empty($data['show_logo']) && !empty($data['store_logo'])): ?>
        <img src="<?php echo esc_url($data['store_logo']); ?>" alt="<?php echo esc_attr($data['store_name']); ?>" class="store-logo">
    <?php else: ?>
        <span class="store-name"><?php echo esc_html($data['store_name']); ?></span>
    <?php endif; ?>
    <span class="pay-badge"><?php echo esc_html($data['payment_label']); ?></span>
</div>

<!-- Invoice number -->
<div class="inv-invno">INV/<?php echo esc_html($data['order_number']); ?></div>

<!-- Courier + service | code + booking -->
<div class="inv-ship">
    <div class="svc">
        <?php if (!empty($data['courier_logo'])): ?>
            <img src="<?php echo esc_url($data['courier_logo']); ?>" alt="<?php echo esc_attr($data['courier']); ?>" class="courier-logo">
        <?php endif; ?>
        <span class="txt">
            <span class="courier-name"><?php echo esc_html($data['courier']); ?></span>
            <?php if ($svc !== ''): ?><span class="svc-name"><?php echo esc_html($svc); ?></span><?php endif; ?>
        </span>
    </div>
    <div class="code">
        <?php echo $this->get_code_markup($data['tracking_number'], array('bar_height' => 45, 'bar_width' => 1, 'qr_size' => 90)); ?>
        <div class="booking"><?php echo esc_html($data['tracking_number']); ?></div>
        <div class="note">Kode Booking Ini Bukan No Resi Pengiriman</div>
    </div>
</div>

<!-- Weight + Ongkir -->
<div class="inv-meta">
    <div class="cell">
        <div class="k">Berat</div>
        <div class="v"><?php echo esc_html($data['weight']); ?> kg</div>
    </div>
    <div class="cell">
        <div class="k">Ongkir</div>
        <div class="v">Rp <?php echo esc_html(number_format((float) $data['shipping_cost'], 0, ',', '.')); ?></div>
    </div>
</div>

<!-- Kepada / Dari -->
<div class="inv-parties">
    <div class="cell">
        <div class="who">Kepada:</div>
        <div class="nm"><?php echo esc_html($data['receiver']['name']); ?></div>
        <div><?php echo esc_html($data['receiver']['full_address']); ?></div>
        <div><?php echo esc_html($data['receiver']['phone']); ?></div>
    </div>
    <div class="cell">
        <div class="who">Dari:</div>
        <div class="nm"><?php echo esc_html($data['shipper']['name']); ?></div>
        <div><?php echo esc_html($data['shipper']['city']); ?></div>
        <div><?php echo esc_html($data['shipper']['phone']); ?></div>
    </div>
</div>

<!-- Products: Produk | Jumlah -->
<div class="inv-products">
    <table>
        <thead>
            <tr>
                <th>Produk</th>
                <th class="j">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($data['items'] as $i => $row): ?>
                <tr>
                    <td>
                        <?php echo esc_html(($i + 1) . '. ' . $row['name']); ?>
                        <?php if (!empty($row['sku'])): ?> (<?php echo esc_html($row['sku']); ?>)<?php endif; ?>
                        <?php if (!empty($row['variation']) && $row['variation'] !== '-'): ?>
                            <div class="ket"><?php echo esc_html($row['variation']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="j"><?php echo esc_html($row['qty']); ?> pcs</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (!empty($data['notes'])): ?>
        <div class="ket" style="margin-top: 1mm;">Keterangan: <?php echo esc_html($data['notes']); ?></div>
    <?php endif; ?>
</div>
