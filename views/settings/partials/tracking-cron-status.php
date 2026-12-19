<?php
/**
 * Auto-Refresh Tracking - execution status + manual trigger.
 *
 * Rendered as a `custom` field inside the Fulfillment > Callback settings tab,
 * right below the "Aktifkan Auto-Refresh" toggle. Shows when the hourly cron last
 * ran and lets the admin run it immediately via AJAX.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

$aw_tracking_last_run  = class_exists('AWShipping_Fulfillment_Tracking_Cron')
    ? AWShipping_Fulfillment_Tracking_Cron::last_run_text()
    : __('Belum pernah dijalankan', 'agenwebsite-shipping');
$aw_tracking_now_nonce = wp_create_nonce('aw_fulfillment_tracking_now');
?>
<div class="aw-tracking-cron-status">
    <p class="aw-tracking-last-run" style="margin: 0 0 10px;">
        <strong><?php _e('Terakhir dijalankan:', 'agenwebsite-shipping'); ?></strong>
        <span class="aw-tracking-last-run-text"><?php echo esc_html($aw_tracking_last_run); ?></span>
    </p>
    <button type="button"
            class="button button-secondary"
            id="aw-tracking-run-now"
            data-nonce="<?php echo esc_attr($aw_tracking_now_nonce); ?>">
        <?php _e('Jalankan Sekarang', 'agenwebsite-shipping'); ?>
    </button>
    <span class="aw-tracking-run-feedback" style="margin-left: 10px;"></span>
    <p class="field-description" style="margin-top: 8px;">
        <?php _e('Ambil status resi terbaru dari kurir sekarang juga untuk pesanan yang sudah dikirim (maksimal 30 pesanan per eksekusi).', 'agenwebsite-shipping'); ?>
    </p>
</div>

<style>
    @keyframes aw-tracking-spin { 100% { transform: rotate(360deg); } }
    .aw-tracking-cron-status .dashicons { width: 16px; height: 16px; font-size: 16px; vertical-align: text-bottom; }
    #aw-tracking-run-now.is-running .dashicons { animation: aw-tracking-spin 1s linear infinite; }
</style>

<script>
(function ($) {
    $(document).on('click', '#aw-tracking-run-now', function (e) {
        e.preventDefault();

        var $btn = $(this);
        if ($btn.prop('disabled')) {
            return;
        }

        var $text = $('.aw-tracking-last-run-text');
        var $feedback = $('.aw-tracking-run-feedback');

        $btn.prop('disabled', true).addClass('is-running');
        $feedback.css('color', '#787c82').text('<?php echo esc_js(__('Menjalankan...', 'agenwebsite-shipping')); ?>');

        $.post(ajaxurl, {
            action: 'aw_fulfillment_run_tracking_now',
            nonce: $btn.data('nonce')
        }).done(function (res) {
            if (res && res.success) {
                if (res.data && res.data.last_run) {
                    $text.text(res.data.last_run);
                }
                $feedback.css('color', '#46b450').text((res.data && res.data.message) ? res.data.message : '');
            } else {
                $feedback.css('color', '#dc3232').text((res && res.data && res.data.message)
                    ? res.data.message
                    : '<?php echo esc_js(__('Terjadi kesalahan.', 'agenwebsite-shipping')); ?>');
            }
        }).fail(function () {
            $feedback.css('color', '#dc3232').text('<?php echo esc_js(__('Terjadi kesalahan.', 'agenwebsite-shipping')); ?>');
        }).always(function () {
            $btn.prop('disabled', false).removeClass('is-running');
        });
    });
})(jQuery);
</script>
