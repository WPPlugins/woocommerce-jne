<?php if(!$data['success']) : ?>
    <div class="error-tracking">
        <?php echo $data['message']; ?>
    </div>
<?php else :?>
    <div class="header-tracking">
        <p>Tanggal Dikirim:
            <strong><?php echo aw_shipping_convert_date($header['shipment_date'], 'd M Y H:i:s'); ?></strong></p>
        <p>Tanggal Diterima:
            <strong><?php echo !empty($header['received_date']) && strtotime($header['received_date']) ? aw_shipping_convert_date($header['received_date'], 'd M Y H:i:s') : '-'; ?></strong></p>
        <p>Nama Penerima:
            <strong><?php echo $header['receiver_name']; ?></strong></p>
    </div>


    <table class="data-tracking">
        <thead>
        <tr>
            <th><?php echo __('Tanggal', 'agenwebsite-shipping'); ?></th>
            <th><?php echo __('Status Tracking', 'agenwebsite-shipping'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($tracking as $key => $row): ?>
            <tr>
                <td><?php echo aw_shipping_convert_date($row['date'], 'd M Y H:i:s'); ?></td>
                <td><?php echo $row['description']; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>