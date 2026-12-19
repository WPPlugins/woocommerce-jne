<div class="woocommerce agenwebsite-tracking <?php echo $class; ?>">
    <input type="hidden" id="agenwebsite-tracking-number" name="agenwebsite-tracking-number"
           value="<?php echo esc_attr($order_id); ?>">
    <?php if (!empty($order_key)) : ?>
    <input type="hidden" id="agenwebsite-tracking-order-key" name="agenwebsite-tracking-order-key"
           value="<?php echo esc_attr($order_key); ?>">
    <?php endif; ?>

    <p style="display: none">
        <a id="agenwebsite-tracking-button" href="<?php echo $checkout_url; ?>"
           class="aw-button alt cek_agenwebsite-tracking"><?php echo $button; ?></a>
    </p>

    <div id="agenwebsite-tracking-result">
        Loading status resi...
    </div>
</div>