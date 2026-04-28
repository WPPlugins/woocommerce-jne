<?php
/**
 * Checkout Insurance - Optional Mode Template
 *
 * This template displays the insurance checkbox at checkout
 * when insurance mode is set to 'optional'
 *
 * @package AgenWebsite Shipping
 * @version 2.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="aw-checkout-insurance-wrapper aw-insurance-optional <?php echo $is_selected ? 'insurance-active' : ''; ?>" id="aw_checkout_insurance_wrapper"<?php if (empty($is_visible)) echo ' style="display:none"'; ?>>
    <div class="aw-insurance-content">
        <label for="aw_checkout_insurance" class="aw-insurance-label">
            <input type="checkbox"
                   id="aw_checkout_insurance"
                   name="aw_checkout_insurance"
                   value="yes"
                   class="aw-insurance-checkbox"
                   <?php checked($is_selected, true); ?>>
            <span class="aw-insurance-checkmark"></span>
            <span class="aw-insurance-text"><?php echo wp_kses_post($message); ?></span>
        </label>
    </div>
    <input type="hidden" id="aw_checkout_insurance_price" value="<?php echo esc_attr($insurance_price); ?>">
    <input type="hidden" id="aw_checkout_insurance_nonce" value="<?php echo esc_attr(wp_create_nonce('aw_checkout_insurance_nonce')); ?>">
</div>
