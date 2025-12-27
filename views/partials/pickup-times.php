<?php
/**
 * Pickup Times Partial Template
 *
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Expected variables: $pickup_data, $signed_key

if (!empty($pickup_data) && is_array($pickup_data)): ?>
<div class="aw-pickup-times-section">
    <h4 class="aw-pickup-times-title">
        <span class="dashicons dashicons-calendar-alt"></span>
        <?php esc_html_e('Pilih Jadwal Penjemputan', 'agenwebsite-shipping'); ?>
    </h4>

    <?php foreach ($pickup_data as $logistic_data): ?>
        <?php if (!empty($logistic_data['dates'])): ?>
            <div class="aw-pickup-times-container" data-logistic="<?php echo esc_attr($logistic_data['logistic_name'] ?? ''); ?>">

                <?php if (!empty($logistic_data['logistic_name']) && $logistic_data['logistic_name'] !== 'Default'): ?>
                <div class="aw-logistic-header">
                    <strong><?php echo esc_html($logistic_data['logistic_name']); ?></strong>
                    <span class="aw-rate-code"><?php echo esc_html($logistic_data['rate_code'] ?? ''); ?></span>
                </div>
                <?php endif; ?>

                <div class="aw-pickup-date-selector">
                    <label for="aw-pickup-date-<?php echo esc_attr($logistic_data['rate_code'] ?? 'default'); ?>">
                        <?php esc_html_e('Tanggal Penjemputan:', 'agenwebsite-shipping'); ?>
                    </label>
                    <select id="aw-pickup-date-<?php echo esc_attr($logistic_data['rate_code'] ?? 'default'); ?>"
                            class="aw-pickup-date-select"
                            data-rate-code="<?php echo esc_attr($logistic_data['rate_code'] ?? ''); ?>">
                        <?php foreach ($logistic_data['dates'] as $date_index => $date_info): ?>
                            <option value="<?php echo esc_attr($date_info['date']); ?>"
                                    data-date-index="<?php echo esc_attr($date_index); ?>">
                                <?php echo esc_html($date_info['day_name']); ?>, <?php echo esc_html($date_info['date_formatted']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php foreach ($logistic_data['dates'] as $date_index => $date_info): ?>
                    <div class="aw-pickup-time-slots"
                         data-date="<?php echo esc_attr($date_info['date']); ?>"
                         data-date-index="<?php echo esc_attr($date_index); ?>"
                         style="<?php echo $date_index > 0 ? 'display:none;' : ''; ?>">

                        <label class="aw-pickup-time-label">
                            <?php esc_html_e('Waktu Penjemputan:', 'agenwebsite-shipping'); ?>
                        </label>

                        <div class="aw-time-slots-grid">
                            <?php foreach ($date_info['time_slots'] as $time_index => $time_slot):
                                if (empty($time_slot['available'])) continue; // Skip unavailable slots

                                $is_cutoff = !empty($time_slot['is_cutoff']);
                                $slot_class = 'aw-time-slot';
                                if ($is_cutoff) $slot_class .= ' aw-cutoff';
                                if ($time_index === 0 && $date_index === 0) $slot_class .= ' selected'; // Auto-select first available
                            ?>
                                <label class="<?php echo esc_attr($slot_class); ?>">
                                    <input type="radio"
                                           name="aw_pickup_time_<?php echo esc_attr($logistic_data['rate_code'] ?? 'default'); ?>"
                                           value="<?php echo esc_attr($time_slot['start_at']); ?>"
                                           data-time-range="<?php echo esc_attr($time_slot['time_range']); ?>"
                                           data-end-at="<?php echo esc_attr($time_slot['end_at']); ?>"
                                           data-date="<?php echo esc_attr($date_info['date']); ?>"
                                           <?php echo ($time_index === 0 && $date_index === 0) ? 'checked' : ''; ?>
                                           <?php echo $is_cutoff ? 'disabled' : ''; ?>>
                                    <span class="aw-time-slot-display">
                                        <?php echo esc_html($time_slot['time_range']); ?>
                                        <?php if ($is_cutoff): ?>
                                            <small class="aw-cutoff-label"><?php esc_html_e('(Cut-off)', 'agenwebsite-shipping'); ?></small>
                                        <?php endif; ?>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <div class="aw-pickup-times-notice">
        <span class="dashicons dashicons-info"></span>
        <span><?php esc_html_e('Pilih tanggal dan waktu penjemputan yang diinginkan. Kurir akan datang dalam rentang waktu yang dipilih.', 'agenwebsite-shipping'); ?></span>
    </div>

    <!-- Hidden input to store selected pickup time -->
    <input type="hidden" id="aw-selected-pickup-time" name="aw_selected_pickup_time" value="">
</div>
<?php else: ?>
<div class="aw-no-pickup-times">
    <p><?php esc_html_e('Waktu penjemputan tidak tersedia untuk layanan ini. Jadwal penjemputan default akan diterapkan.', 'agenwebsite-shipping'); ?></p>
</div>
<?php endif; ?>
