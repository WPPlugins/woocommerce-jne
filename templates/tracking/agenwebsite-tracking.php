<div class="woocommerce agenwebsite-tracking <?php echo $class; ?>">
    <input type="hidden" id="agenwebsite-tracking-number" name="agenwebsite-tracking-number"
           value="<?php echo $order_id; ?>">

    <p style="display: none">
        <a id="agenwebsite-tracking-button" href="<?php echo $checkout_url; ?>"
           class="aw-button alt cek_agenwebsite-tracking"><?php echo $button; ?></a>
    </p>

    <div id="agenwebsite-tracking-result">
        Loading status resi...
    </div>
</div>