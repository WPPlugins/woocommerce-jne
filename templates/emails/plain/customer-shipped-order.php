<?php
/**
 * Customer shipped order email (plain text)
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/customer-shipped-order.php.
 *
 * @see https://docs.woocommerce.com/document/template-structure/
 * @package AgenWebsite Shipping
 * @version 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get tracking options early for use throughout template
$tracking_option = aw_shipping_options();

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html(wp_strip_all_tags($email_heading));
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

/* translators: %s: Customer first name */
$greeting = $tracking_option['lang_email_greeting'] ?? __('Halo %s,', 'agenwebsite-shipping');
echo sprintf(esc_html($greeting), esc_html($order->get_billing_first_name())) . "\n\n";

// Get tracking instance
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
    : "Pesanan Anda dengan nomor #[order_number] telah kami kirimkan melalui [agenwebsite_tracking_title]. Nomor resi: [agenwebsite_tracking_number]";

// Replace placeholders using same format as Pesan Tracking
$email_message = str_replace(
    array('[order_number]', '[agenwebsite_tracking_title]', '[agenwebsite_tracking_number]'),
    array($order->get_order_number(), $courier_name, $tracking_number),
    $email_message
);

echo esc_html(wp_strip_all_tags($email_message)) . "\n\n";

// Get customizable labels
$label_shipping_details = $tracking_option['lang_email_shipping_details'] ?? __('DETAIL PENGIRIMAN', 'agenwebsite-shipping');
$label_order_number = $tracking_option['lang_email_order_number'] ?? __('Nomor Pesanan:', 'agenwebsite-shipping');
$label_order_date = $tracking_option['lang_email_order_date'] ?? __('Tanggal Pesanan:', 'agenwebsite-shipping');
$label_courier = $tracking_option['lang_email_courier'] ?? __('Kurir Pengiriman:', 'agenwebsite-shipping');
$label_tracking_number = $tracking_option['lang_email_tracking_number'] ?? __('Nomor Resi:', 'agenwebsite-shipping');

echo "----------------------------------------\n";
echo esc_html($label_shipping_details) . "\n";
echo "----------------------------------------\n\n";

echo esc_html($label_order_number) . ' ' . $order->get_order_number() . "\n";
echo esc_html($label_order_date) . ' ' . wc_format_datetime($order->get_date_created()) . "\n";
echo esc_html($label_courier) . ' ' . $courier_name . "\n";
echo esc_html($label_tracking_number) . ' ' . $tracking_number . "\n\n";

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

// Get customizable tracking labels
$label_track_order = $tracking_option['lang_email_track_order'] ?? __('LACAK PESANAN ANDA', 'agenwebsite-shipping');
$label_click_link = $tracking_option['lang_email_click_link'] ?? __('Klik link berikut untuk melacak pesanan Anda: %s', 'agenwebsite-shipping');
$tracking_instruction = $tracking_option['lang_email_tracking_instruction'] ?? __('Anda dapat melacak status pengiriman pesanan Anda kapan saja dengan menggunakan link di atas atau menggunakan nomor resi yang telah kami berikan.', 'agenwebsite-shipping');
$contact_message = $tracking_option['lang_email_contact_message'] ?? __('Jika Anda memiliki pertanyaan tentang pesanan Anda, silakan hubungi kami.', 'agenwebsite-shipping');

echo "----------------------------------------\n";
echo esc_html($label_track_order) . "\n";
echo "----------------------------------------\n\n";

$button_text = isset($tracking_option['tracking_button'])
    ? $tracking_option['tracking_button']
    : 'Lacak Pesanan Saya';

echo sprintf(esc_html($label_click_link), $tracking_url) . "\n\n";

echo esc_html($tracking_instruction) . "\n\n";

echo esc_html($contact_message) . "\n\n";

if ($additional_content) {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}

$label_order_details = $tracking_option['lang_email_order_details'] ?? __('DETAIL PESANAN', 'agenwebsite-shipping');
echo "\n----------------------------------------\n";
echo esc_html($label_order_details);
echo "\n----------------------------------------\n\n";

do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email);

echo "\n";

do_action('woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email);

do_action('woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email);

echo "\n----------------------------------------\n\n";

if ($additional_content) {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content)));
}

echo apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'));