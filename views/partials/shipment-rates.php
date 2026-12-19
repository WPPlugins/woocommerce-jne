<?php
/**
 * Shipment Rates Partial Template
 *
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Expected variables: $rates, $preferred_service_code

// Check if preferred service exists in rates
$has_preferred_match = false;
$found_is_preferred = false;

if (!empty($preferred_service_code)) {
    foreach ($rates as $rate) {
        $rate_service = $rate['service_code'] ?? $rate['rate_code'] ?? '';
        if (strpos($rate_service, $preferred_service_code) !== false) {
            $has_preferred_match = true;
            break;
        }
    }
}
?>

<?php if (!empty($rates) && is_array($rates)): ?>
    <?php foreach ($rates as $index => $rate):
        // Use new duration_text field if available, otherwise format from min/max duration
        $etd = !empty($rate['duration_text']) ? $rate['duration_text'] :
               ((!empty($rate['min_duration']) && !empty($rate['max_duration']))
                ? sprintf('%d-%d %s', $rate['min_duration'], $rate['max_duration'],
                  strtolower($rate['duration_type'] ?? 'day') === 'hour' ? 'jam' : 'hari')
                : 'N/A');

        // Check if this rate matches the customer's preferred service
        $is_preferred = false;
        $rate_code = $rate['rate_code'] ?? $rate['service_code'] ?? '';
        if (!empty($preferred_service_code) &&
            (strpos($rate_code, $preferred_service_code) !== false ||
             strpos($rate['service_code'] ?? '', $preferred_service_code) !== false)) {
            // Only mark the first preferred rate
            if (!$found_is_preferred) {
                $is_preferred = true;
                $found_is_preferred = true;
            }
        }

        // Auto-select logic:
        // 1. If preferred service exists and matches, select it
        // 2. If no preferred service OR preferred not found in rates, select first rate
        $should_check = $is_preferred || ($index === 0 && !$has_preferred_match);

        // Get display names
        $logistic_name = !empty($rate['logistic_name']) ? $rate['logistic_name'] : ($rate['courier_name'] ?? $rate['courier'] ?? '');
        $rate_name = !empty($rate['rate_name']) ? $rate['rate_name'] : ($rate['service_display'] ?? $rate['service_name'] ?? $rate['service'] ?? '');
        $price = $rate['price'] ?? $rate['cost'] ?? 0;
        $price_formatted = !empty($rate['price_formatted']) ? $rate['price_formatted'] : wc_price($price);
    ?>
    <label class="aw-quick-rate-item <?php echo $is_preferred ? 'selected' : ''; ?>"
           data-signed-key="<?php echo esc_attr($rate['signed_key'] ?? ''); ?>"
           data-rate-code="<?php echo esc_attr($rate_code); ?>">
        <input type="radio"
               name="aw_quick_rate"
               value="<?php echo esc_attr($rate_code); ?>"
               data-service="<?php echo esc_attr($rate_name); ?>"
               data-signed-key="<?php echo esc_attr($rate['signed_key'] ?? ''); ?>"
               data-rate-code="<?php echo esc_attr($rate_code); ?>"
               data-logistic="<?php echo esc_attr($logistic_name); ?>"
                data-price="<?php echo esc_attr($price); ?>"
                data-cod-price="<?php echo esc_attr($rate['cod_price'] ?? $price); ?>"
                data-cashback="<?php echo esc_attr($rate['cashback'] ?? 0); ?>"
                data-discount="<?php echo esc_attr($rate['discount'] ?? 0); ?>"
               data-rate-json="<?php echo esc_attr(json_encode($rate)); ?>"
               <?php echo $should_check ? 'checked' : ''; ?>>

        <div class="aw-rate-card">
            <?php if (!empty($rate['logistic_logo_url'])): ?>
            <div class="aw-rate-logo">
                <img src="<?php echo esc_url($rate['logistic_logo_url']); ?>"
                     alt="<?php echo esc_attr($logistic_name); ?>"
                     onerror="this.style.display='none'">
            </div>
            <?php endif; ?>

            <div class="aw-rate-info">
                <div class="aw-rate-header">
                    <strong class="aw-rate-title">
                        <?php echo esc_html($logistic_name); ?>
                        <?php if ($rate_name !== $logistic_name): ?>
                            - <?php echo esc_html($rate_name); ?>
                        <?php endif; ?>
                    </strong>
                    <?php if ($is_preferred): ?>
                        <span class="aw-preferred-badge"><?php esc_html_e('Pilihan Customer', 'agenwebsite-shipping'); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($rate['is_flat_rate']) && $rate['is_flat_rate']): ?>
                        <span class="aw-flat-rate-badge"><?php esc_html_e('Flat Rate', 'agenwebsite-shipping'); ?></span>
                    <?php endif; ?>
                </div>

                <div class="aw-rate-meta">
                    <span class="aw-rate-duration">
                        <span class="dashicons dashicons-clock"></span>
                        <?php echo esc_html($etd); ?>
                    </span>

                    <?php if (!empty($rate['is_available_pickup_today'])): ?>
                        <span class="aw-pickup-today">
                            <span class="dashicons dashicons-yes-alt"></span>
                            <?php esc_html_e('Pickup Hari Ini', 'agenwebsite-shipping'); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="aw-rate-pricing">
                <div class="aw-rate-price">
                    <?php echo wp_kses_post($price_formatted); ?>
                </div>
                <?php
                $rate_discount = isset($rate['discount']) ? floatval($rate['discount']) : 0;
                $rate_discount_preview = isset($rate['discount_preview']) ? floatval($rate['discount_preview']) : 0;
                $rate_discounted_price = isset($rate['discounted_price']) ? floatval($rate['discounted_price']) : $price;
                ?>
                <?php if ($rate_discount > 0): ?>
                <div class="aw-rate-discount">
                    <span class="aw-discount-original" style="text-decoration: line-through; color: #94a3b8; font-size: 12px;"><?php echo wp_kses_post(wc_price($price)); ?></span>
                    <span class="aw-discount-badge" style="background: #dcfce7; color: #16a34a; font-size: 11px; font-weight: 600; padding: 2px 6px; border-radius: 4px;">Hemat <?php echo wp_kses_post(wc_price($rate_discount)); ?></span>
                </div>
                <?php elseif ($rate_discount_preview > 0): ?>
                <div class="aw-rate-pro-teaser" style="display: flex; align-items: center; gap: 4px; font-size: 11px; margin-top: 2px;">
                    <span class="aw-pro-badge" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white; font-size: 9px; font-weight: 700; padding: 1px 4px; border-radius: 3px;">PRO</span>
                    <span class="aw-pro-teaser-text" style="color: #16a34a; font-weight: 500;"><?php echo wp_kses_post(wc_price(aw_shipping_to_number($price) - $rate_discount_preview)); ?> (Hemat <?php echo wp_kses_post(wc_price($rate_discount_preview)); ?>)</span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </label>
    <?php endforeach; ?>
<?php else: ?>
    <p class="aw-no-rates">
        <?php esc_html_e('Tidak ada tarif pengiriman tersedia. Silakan coba lagi nanti.', 'agenwebsite-shipping'); ?>
        <?php if (!empty($message)): ?>
            <br><small><?php echo esc_html($message); ?></small>
        <?php endif; ?>
    </p>
<?php endif; ?>
