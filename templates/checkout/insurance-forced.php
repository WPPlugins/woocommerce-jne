<?php
/**
 * Checkout Insurance - Forced Mode Template
 *
 * This template displays the mandatory insurance banner at checkout
 * when insurance mode is set to 'forced'
 *
 * @package AgenWebsite Shipping
 * @version 2.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

$options = aw_shipping_options();
$required_label = $options['lang_insurance_required'] ?? __('Wajib', 'agenwebsite-shipping');
?>
<div class="aw-checkout-insurance-wrapper aw-insurance-forced insurance-active" id="aw_checkout_insurance_wrapper"<?php if (empty($is_visible)) echo ' style="display:none"'; ?>>
    <div class="aw-insurance-content">
        <div class="aw-insurance-message">
            <span class="aw-insurance-icon">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
            </span>
            <span class="aw-insurance-text"><?php echo wp_kses_post($message); ?></span>
        </div>
    </div>
    <span class="aw-insurance-badge"><?php echo esc_html($required_label); ?></span>
    <input type="hidden" name="aw_checkout_insurance_forced" value="yes">
    <input type="hidden" id="aw_checkout_insurance_price" value="<?php echo esc_attr($insurance_price); ?>">
</div>
