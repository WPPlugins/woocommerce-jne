<?php
/**
 * Tracking Modal
 *
 * @package AgenWebsite Shipping
 * @since 2.3.17
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="aw-tracking-modal" class="aw-modal" style="display: none;">
    <div class="aw-modal-overlay"></div>
    <div class="aw-modal-container aw-modal-medium">
        <div class="aw-modal-header">
            <h3><span class="dashicons dashicons-search"></span> <?php esc_html_e('Lacak Pengiriman', 'agenwebsite-shipping'); ?></h3>
            <button type="button" class="aw-modal-close" data-dismiss="modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <div class="aw-modal-body" id="aw-tracking-modal-body">
            <div class="aw-tracking-loading" style="text-align: center; padding: 40px 0;">
                <span class="spinner is-active" style="float: none;"></span>
                <p><?php esc_html_e('Memuat data tracking...', 'agenwebsite-shipping'); ?></p>
            </div>
        </div>
        <div class="aw-modal-footer">
            <button type="button" class="aw-btn aw-button aw-btn-secondary" data-dismiss="modal">
                <?php esc_html_e('Tutup', 'agenwebsite-shipping'); ?>
            </button>
        </div>
    </div>
</div>

<style>
#aw-tracking-modal .aw-modal-body {
    max-height: 500px;
    overflow-y: auto;
}
#aw-tracking-modal .header-tracking {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    border-radius: 6px;
    padding: 12px 16px;
    margin-bottom: 16px;
}
#aw-tracking-modal .header-tracking p {
    margin: 4px 0;
    font-size: 13px;
    color: #374151;
}
#aw-tracking-modal .data-tracking {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
#aw-tracking-modal .data-tracking th {
    background: #f9fafb;
    padding: 8px 12px;
    text-align: left;
    border-bottom: 2px solid #e5e7eb;
    font-weight: 600;
    color: #374151;
}
#aw-tracking-modal .data-tracking td {
    padding: 8px 12px;
    border-bottom: 1px solid #f3f4f6;
    color: #4b5563;
    vertical-align: top;
}
#aw-tracking-modal .data-tracking tr:hover td {
    background: #f9fafb;
}
#aw-tracking-modal .error-tracking {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    padding: 12px 16px;
    border-radius: 6px;
    font-size: 13px;
}
</style>
