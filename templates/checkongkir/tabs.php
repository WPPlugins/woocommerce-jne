<?php
/**
 * Cek Ongkir Tab
 *
 * @author AgenWebsite
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

global $post;
$product = wc_get_product($post->ID);
?>

<div id="agenwebsite_shipping_check_ongkir_tab" class="agenwebsite_shipping_check_ongkir_tab">

    <h3 class="tab-title"><?php printf('%s', __('Cek Ongkir', 'agenwebsute')); ?></h3>

    <div id="agenwebsite_shipping_check_ongkir_tab_container">
        <p><label for="agenwebsite_billing_city">Provinsi / Kota / Kecamatan</label> <br/>
            <select class="agenwebsite_billing_city form-control" id="agenwebsite_billing_city"></select>
        </p>

        <input type="hidden" name="agenwebsite_weight" id="agenwebsite_weight"
               value="<?php echo aw_shipping_calculate_weight($product); ?>"/>
    </div>

    <div id="agenwebsite_shipping_check_ongkir_tab_result" style="display:none"></div>

    <div id="agenwebsite_shipping_check_ongkir_tab_loader"
         style="background-image:url(<?php echo aw_shipping_plugin_url(); ?>/assets/images/icons/loader.svg)"></div>

</div>