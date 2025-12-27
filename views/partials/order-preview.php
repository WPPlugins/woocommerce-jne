<?php
/**
 * Order Preview Partial Template
 *
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Expected variables: $order_number, $order_total, $total_weight, $customer_shipping,
// $receiver, $shipper, $items
?>

<div class="aw-order-preview-data">
    <!-- Order Summary -->
    <div class="aw-order-summary-data">
        <strong><?php esc_html_e('Order #', 'agenwebsite-shipping'); ?><?php echo esc_html($order_number); ?></strong> |
        <?php esc_html_e('Total:', 'agenwebsite-shipping'); ?> <?php echo wp_kses_post($order_total); ?> |
        <?php esc_html_e('Weight:', 'agenwebsite-shipping'); ?> <?php echo esc_html($total_weight); ?> kg
    </div>

    <!-- Customer Shipping Data (JSON for JS) -->
    <?php if (!empty($customer_shipping) && !empty($customer_shipping['method_title'])): ?>
        <?php
        $method_display = str_replace('_', ' ', $customer_shipping['method_id']);
        $method_display = ucwords($method_display);
        ?>
        <div class="aw-customer-shipping-data"
             data-has-shipping="true"
             data-title="<?php echo esc_attr($customer_shipping['method_title']); ?>"
             data-method="<?php echo esc_attr($method_display); ?>"
             data-price="<?php echo esc_attr($customer_shipping['total']); ?>">
        </div>
    <?php else: ?>
        <div class="aw-customer-shipping-data" data-has-shipping="false"></div>
    <?php endif; ?>

    <!-- Address Grid -->
    <div class="aw-address-grid">
        <!-- Shipper Information -->
        <div class="aw-shipper-data">
            <h5><?php esc_html_e('Pengirim', 'agenwebsite-shipping'); ?></h5>
            <strong><?php echo esc_html($shipper['name']); ?></strong><br>
            <?php echo esc_html($shipper['address']); ?><br>
            <?php if (!empty($shipper['district']) && !empty($shipper['subdistrict'])): ?>
                <?php echo esc_html($shipper['district']); ?>, <?php echo esc_html($shipper['subdistrict']); ?><br>
            <?php endif; ?>
            <?php echo esc_html($shipper['city']); ?><?php echo !empty($shipper['province']) ? ', ' . esc_html($shipper['province']) : ''; ?><br>
            <?php echo esc_html($shipper['postcode']); ?><br>
            <?php if (!empty($shipper['phone'])): ?>
                <span class="aw-contact-info"><span class="dashicons dashicons-phone"></span> <?php echo esc_html($shipper['phone']); ?></span><br>
            <?php endif; ?>
            <?php if (!empty($shipper['email'])): ?>
                <span class="aw-contact-info"><span class="dashicons dashicons-email"></span> <?php echo esc_html($shipper['email']); ?></span>
            <?php endif; ?>
        </div>

        <!-- Receiver Information -->
        <div class="aw-receiver-data">
            <h5><?php esc_html_e('Penerima', 'agenwebsite-shipping'); ?></h5>
            <strong><?php echo esc_html($receiver['name']); ?></strong><br>
            <?php echo esc_html($receiver['address']); ?><br>
            <?php if (!empty($receiver['district']) && !empty($receiver['subdistrict'])): ?>
                <?php echo esc_html($receiver['district']); ?>, <?php echo esc_html($receiver['subdistrict']); ?><br>
            <?php endif; ?>
            <?php echo esc_html($receiver['city']); ?><?php echo !empty($receiver['province']) ? ', ' . esc_html($receiver['province']) : ''; ?><br>
            <?php echo esc_html($receiver['postcode']); ?><br>
            <?php if (!empty($receiver['phone'])): ?>
                <span class="aw-contact-info"><span class="dashicons dashicons-phone"></span> <?php echo esc_html($receiver['phone']); ?></span><br>
            <?php endif; ?>
            <?php if (!empty($receiver['email'])): ?>
                <span class="aw-contact-info"><span class="dashicons dashicons-email"></span> <?php echo esc_html($receiver['email']); ?></span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Items Table -->
    <table class="aw-items-data-table">
        <thead>
            <tr>
                <th><?php esc_html_e('SKU', 'agenwebsite-shipping'); ?></th>
                <th><?php esc_html_e('Item', 'agenwebsite-shipping'); ?></th>
                <th class="text-center"><?php esc_html_e('Qty', 'agenwebsite-shipping'); ?></th>
                <th class="text-right"><?php esc_html_e('Weight', 'agenwebsite-shipping'); ?></th>
                <th class="text-right"><?php esc_html_e('Dimensions', 'agenwebsite-shipping'); ?></th>
                <th class="text-right"><?php esc_html_e('Price', 'agenwebsite-shipping'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td><code><?php echo esc_html($item['sku']); ?></code></td>
                <td><?php echo esc_html($item['name']); ?></td>
                <td class="text-center"><?php echo esc_html($item['quantity']); ?></td>
                <td class="text-right"><?php echo esc_html($item['weight']); ?> kg</td>
                <td class="text-right"><?php echo esc_html($item['length']); ?>x<?php echo esc_html($item['width']); ?>x<?php echo esc_html($item['height']); ?></td>
                <td class="text-right"><?php echo wp_kses_post($item['price']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
