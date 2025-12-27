<?php
/**
 * Tracking Display Partial Template
 *
 * @package AgenWebsite Shipping
 * @since 2.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Expected variables: $tracking_data (array with tracking_number, courier_name, status, status_text, history)
?>

<div class="aw-tracking-display">
    <!-- Tracking Header -->
    <div class="aw-tracking-header">
        <div class="aw-tracking-info">
            <div class="aw-tracking-row">
                <span class="aw-tracking-label"><?php esc_html_e('No. Resi:', 'agenwebsite-shipping'); ?></span>
                <span class="aw-tracking-value" id="aw-tracking-awb-value"><?php echo esc_html($tracking_data['tracking_number'] ?? '-'); ?></span>
            </div>
            <div class="aw-tracking-row">
                <span class="aw-tracking-label"><?php esc_html_e('Kurir:', 'agenwebsite-shipping'); ?></span>
                <span class="aw-tracking-value" id="aw-tracking-courier-value"><?php echo esc_html($tracking_data['courier_name'] ?? $tracking_data['courier'] ?? '-'); ?></span>
            </div>
        </div>

        <?php
        $status = $tracking_data['status'] ?? 'pending';
        $status_text = $tracking_data['status_text'] ?? ucfirst(str_replace('_', ' ', $status));
        $status_class = 'aw-status-pending';
        $status_icon = 'dashicons-clock';

        switch (strtolower($status)) {
            case 'delivered':
                $status_class = 'aw-status-delivered';
                $status_icon = 'dashicons-yes-alt';
                break;
            case 'picked_up':
            case 'shipped':
                $status_class = 'aw-status-shipped';
                $status_icon = 'dashicons-yes';
                break;
            case 'in_transit':
            case 'out_for_delivery':
                $status_class = 'aw-status-transit';
                $status_icon = 'dashicons-car';
                break;
            case 'cancelled':
                $status_class = 'aw-status-cancelled';
                $status_icon = 'dashicons-dismiss';
                break;
            case 'returned':
                $status_class = 'aw-status-failed';
                $status_icon = 'dashicons-undo';
                break;
        }
        ?>

        <div class="aw-status-badge <?php echo esc_attr($status_class); ?>" id="aw-status-badge">
            <span class="dashicons <?php echo esc_attr($status_icon); ?>"></span>
            <span class="status-text"><?php echo esc_html($status_text); ?></span>
        </div>
    </div>

    <!-- Tracking Timeline -->
    <?php if (!empty($tracking_data['history']) && is_array($tracking_data['history'])): ?>
    <div class="aw-tracking-timeline" id="aw-tracking-timeline">
        <?php foreach ($tracking_data['history'] as $index => $event): ?>
        <div class="aw-tracking-event<?php echo $index === 0 ? ' aw-latest' : ''; ?>">
            <div class="aw-event-marker">
                <span class="aw-marker-dot"></span>
                <?php if ($index < count($tracking_data['history']) - 1): ?>
                <span class="aw-marker-line"></span>
                <?php endif; ?>
            </div>
            <div class="aw-event-content">
                <div class="aw-event-header">
                    <strong><?php echo esc_html($event['status'] ?? $event['description'] ?? '-'); ?></strong>
                    <?php if ($index === 0): ?>
                    <span class="aw-badge-latest"><?php esc_html_e('Terbaru', 'agenwebsite-shipping'); ?></span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($event['description']) && $event['description'] !== ($event['status'] ?? '')): ?>
                <p class="aw-event-description"><?php echo esc_html($event['description']); ?></p>
                <?php endif; ?>
                <div class="aw-event-meta">
                    <?php if (!empty($event['date'])): ?>
                    <span class="aw-event-date">
                        <span class="dashicons dashicons-calendar-alt"></span>
                        <?php echo esc_html($event['date']); ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($event['time'])): ?>
                    <span class="aw-event-time">
                        <span class="dashicons dashicons-clock"></span>
                        <?php echo esc_html($event['time']); ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($event['location'])): ?>
                    <span class="aw-event-location">
                        <span class="dashicons dashicons-location"></span>
                        <?php echo esc_html($event['location']); ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="aw-no-tracking">
        <p><?php esc_html_e('Belum ada informasi pelacakan tersedia.', 'agenwebsite-shipping'); ?></p>
    </div>
    <?php endif; ?>
</div>
