<?php
/**
 * Wizard step: Cross-sell "Produk Lain".
 *
 * Final onboarding screen. Every wizard exit path (green success, skip, yellow
 * pending-review, red manual-review) routes here before reaching the dashboard so
 * the user is shown the other AgenWebsite plugins. Reuses AWShipping_CrossSell.
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

// Reaching this final screen means onboarding is done — mark the wizard complete so
// it never forces the user back here, regardless of which exit path they took.
update_option('aw_shipping_wizard_completed', true);

$dashboard_url = admin_url('admin.php?page=agenwebsite_shipping&tab=general');
?>
<div class="aw-wizard-step aw-wizard-cross-sell">
    <div class="aw-wizard-cross-sell-intro">
        <h2><?php esc_html_e('Lengkapi Toko Online Anda', 'agenwebsite-shipping'); ?></h2>
        <p><?php esc_html_e('Tingkatkan performa toko Anda dengan plugin AgenWebsite lainnya. Semua terintegrasi dan mudah dipasang.', 'agenwebsite-shipping'); ?></p>
    </div>

    <?php
    if (class_exists('AWShipping_CrossSell')) {
        $cross_sell = new AWShipping_CrossSell();
        $cross_sell->render();
    }
    ?>

    <div class="aw-wizard-approved-actions">
        <a href="<?php echo esc_url($dashboard_url); ?>" class="aw-button aw-button-primary aw-button-hero">
            <?php esc_html_e('Lanjut ke Dashboard', 'agenwebsite-shipping'); ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="5" y1="12" x2="19" y2="12"></line>
                <polyline points="12 5 19 12 12 19"></polyline>
            </svg>
        </a>
    </div>
</div>

<style>
.aw-wizard-cross-sell {
    max-width: 960px;
    margin: 0 auto;
}

.aw-wizard-cross-sell-intro {
    text-align: center;
    margin-bottom: 30px;
}

.aw-wizard-cross-sell-intro h2 {
    margin: 0 0 10px 0;
    font-size: 24px;
    color: #1e293b;
}

.aw-wizard-cross-sell-intro p {
    margin: 0 auto;
    max-width: 600px;
    color: #64748b;
    font-size: 15px;
    line-height: 1.6;
}

/* The reused .aw-cross-sell-section renders its own header on the settings page.
   Inside the wizard the intro above already introduces the grid, so hide the
   duplicate section header here. */
.aw-wizard-cross-sell .aw-cross-sell-header {
    display: none;
}

.aw-wizard-cross-sell .aw-wizard-approved-actions {
    text-align: center;
    margin-top: 35px;
}
</style>
