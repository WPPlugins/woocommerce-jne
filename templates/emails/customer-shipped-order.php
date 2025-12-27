<?php
/**
 * Customer shipped order email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-shipped-order.php.
 *
 * @see https://docs.woocommerce.com/document/template-structure/
 * @package AgenWebsite Shipping
 * @version 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

do_action('woocommerce_email_header', $email_heading, $email); ?>

<?php
// Get tracking options early for use throughout template
$tracking_option = aw_shipping_options();

/* translators: %s: Customer first name */
$greeting = $tracking_option['lang_email_greeting'] ?? __('Halo %s,', 'agenwebsite-shipping');
?>
<p><?php printf(esc_html($greeting), esc_html($order->get_billing_first_name())); ?></p>

<?php
// Get tracking instance
$tracking = new AWShipping_Tracking();
$tracking_meta = '_woocommerce_agenwebsite_tracking_number';
$tracking_courier_meta = '_woocommerce_agenwebsite_tracking_courier';

// Get tracking details
$tracking_number = $order->get_meta($tracking_meta);
$selected_courier = $order->get_meta($tracking_courier_meta);

// Get courier name
$order_shipping_methods = $order->get_shipping_methods();
$shipping_method = @array_shift($order_shipping_methods);
$courier = $shipping_method ? $shipping_method->get_meta('courier') : '';
$selected_courier = !empty($selected_courier) ? $selected_courier : $courier;

$master_courier = aw_shipping_data('couriers');
$courier_name = $selected_courier;
foreach ($master_courier as $c) {
    if ($c['id'] == $selected_courier) {
        $courier_name = $c['title'];
        break;
    }
}

// Get custom email message
$email_message = isset($tracking_option['tracking_email_message']) 
    ? $tracking_option['tracking_email_message'] 
    : "Pesanan Anda dengan nomor <strong>#[order_number]</strong> telah kami kirimkan melalui <strong>[agenwebsite_tracking_title]</strong>.<br/>Nomor resi: <strong>[agenwebsite_tracking_number]</strong>";

// Replace placeholders using same format as Pesan Tracking
$email_message = str_replace(
    array('[order_number]', '[agenwebsite_tracking_title]', '[agenwebsite_tracking_number]'),
    array($order->get_order_number(), $courier_name, $tracking_number),
    $email_message
);
?>

<div style="margin-bottom: 40px;">
    <?php echo wpautop(wp_kses_post($email_message)); ?>
</div>

<?php
// Get customizable labels
$label_order_number = $tracking_option['lang_email_order_number'] ?? __('Nomor Pesanan:', 'agenwebsite-shipping');
$label_order_date = $tracking_option['lang_email_order_date'] ?? __('Tanggal Pesanan:', 'agenwebsite-shipping');
$label_courier = $tracking_option['lang_email_courier'] ?? __('Kurir Pengiriman:', 'agenwebsite-shipping');
$label_tracking_number = $tracking_option['lang_email_tracking_number'] ?? __('Nomor Resi:', 'agenwebsite-shipping');
?>
<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 30px;" border="1">
    <tbody>
        <tr>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <strong><?php echo esc_html($label_order_number); ?></strong>
            </td>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <?php echo esc_html($order->get_order_number()); ?>
            </td>
        </tr>
        <tr>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <strong><?php echo esc_html($label_order_date); ?></strong>
            </td>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <?php echo esc_html(wc_format_datetime($order->get_date_created())); ?>
            </td>
        </tr>
        <tr>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <strong><?php echo esc_html($label_courier); ?></strong>
            </td>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5;">
                <?php echo esc_html($courier_name); ?>
            </td>
        </tr>
        <tr>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5; background-color: #f8f8f8;">
                <strong><?php echo esc_html($label_tracking_number); ?></strong>
            </td>
            <td class="td" style="text-align:left; padding: 12px; border: 1px solid #e5e5e5; background-color: #f8f8f8; font-size: 16px; font-weight: bold; color: #2271b1;">
                <?php echo esc_html($tracking_number); ?>
            </td>
        </tr>
    </tbody>
</table>

<?php 
// Generate guest order view URL
$order_key = $order->get_order_key();
$view_order_url = wc_get_endpoint_url('view-order', $order->get_id(), wc_get_page_permalink('myaccount'));
$view_order_url = add_query_arg('key', $order_key, $view_order_url);

// Add tracking parameters for guest viewing
$tracking_url = add_query_arg(array(
    'order_id' => $order->get_id(),
    'order_key' => $order_key,
    'track' => 'true'
), $view_order_url);
?>

<div style="text-align: center; margin: 30px 0;">
    <a href="<?php echo esc_url($tracking_url); ?>" style="display: inline-block; padding: 12px 30px; background-color: #2271b1; color: #ffffff; text-decoration: none; font-weight: bold; border-radius: 5px; font-size: 16px;">
        <?php 
        $button_text = isset($tracking_option['tracking_button']) 
            ? $tracking_option['tracking_button'] 
            : 'Lacak Pesanan Saya';
        echo esc_html($button_text); 
        ?>
    </a>
</div>

<?php
$tracking_instruction = $tracking_option['lang_email_tracking_instruction'] ?? __('Anda dapat melacak status pengiriman pesanan Anda kapan saja dengan mengklik tombol di atas atau menggunakan nomor resi yang telah kami berikan.', 'agenwebsite-shipping');
$contact_message = $tracking_option['lang_email_contact_message'] ?? __('Jika Anda memiliki pertanyaan tentang pesanan Anda, silakan hubungi kami.', 'agenwebsite-shipping');
?>
<p style="margin-top: 20px;">
    <?php echo esc_html($tracking_instruction); ?>
</p>

<p style="margin-top: 20px;">
    <?php echo esc_html($contact_message); ?>
</p>

<?php

do_action('woocommerce_email_footer', $email);