<?php
/**
 * AgenWebsite Shipping - Customer Shipped Order Email
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WC_Email_Customer_Shipped_Order')) :

    class WC_Email_Customer_Shipped_Order extends WC_Email
    {
        private $tracking_meta = '_woocommerce_agenwebsite_tracking_number';
        private $tracking_courier_meta = '_woocommerce_agenwebsite_tracking_courier';
        private $email_sent_meta = '_aw_shipped_email_sent';
        private $email_sent_date_meta = '_aw_shipped_email_sent_date';
        
        public function __construct()
        {
            $this->id             = 'customer_shipped_order';
            $this->customer_email = true;
            $this->title          = __('Pesanan Dikirim', 'agenwebsite-shipping');
            $this->description    = __('Email ini dikirim kepada pelanggan ketika status pesanan berubah menjadi "Shipped" dan nomor resi telah dimasukkan.', 'agenwebsite-shipping');
            
            $this->heading        = __('Pesanan Anda telah dikirim', 'agenwebsite-shipping');
            $this->subject        = __('Pesanan Anda #{order_number} telah dikirim', 'agenwebsite-shipping');
            
            $this->template_base  = untrailingslashit(aw_shipping_plugin_path()) . '/templates/';
            $this->template_html  = 'emails/customer-shipped-order.php';
            $this->template_plain = 'emails/plain/customer-shipped-order.php';
            
            // Triggers for this email
            add_action('woocommerce_order_status_shipped_notification', array($this, 'trigger'), 10, 2);
            add_action('woocommerce_order_status_shipped', array($this, 'maybe_trigger_email'));
            
            // Reset email sent flag when order status changes
            add_action('woocommerce_order_status_changed', array($this, 'reset_email_sent_flag'), 10, 4);

            // Async email sending via Action Scheduler
            add_action('aw_shipping_send_shipped_email', array($this, 'async_send_email'));

            // Call parent constructor
            parent::__construct();
            
            // Other settings
            $this->recipient = $this->get_option('recipient', get_option('admin_email'));
        }
        
        /**
         * Get email subject
         */
        public function get_default_subject()
        {
            $tracking_option = aw_shipping_options();
            return isset($tracking_option['tracking_email_subject']) && !empty($tracking_option['tracking_email_subject'])
                ? $tracking_option['tracking_email_subject']
                : __('Pesanan Anda #{order_number} telah dikirim', 'agenwebsite-shipping');
        }
        
        /**
         * Get email heading
         */
        public function get_default_heading()
        {
            $tracking_option = aw_shipping_options();
            return isset($tracking_option['tracking_email_heading']) && !empty($tracking_option['tracking_email_heading'])
                ? $tracking_option['tracking_email_heading']
                : __('Pesanan Anda telah dikirim', 'agenwebsite-shipping');
        }
        
        /**
         * Trigger the sending of this email
         */
        public function trigger($order_id, $order = false)
        {
            $this->setup_locale();
            
            if ($order_id && !is_a($order, 'WC_Order')) {
                $order = wc_get_order($order_id);
            }
            
            if (is_a($order, 'WC_Order')) {
                $this->object                         = $order;
                $this->recipient                      = $this->object->get_billing_email();
                $this->placeholders['{order_date}']   = wc_format_datetime($this->object->get_date_created());
                $this->placeholders['{order_number}'] = $this->object->get_order_number();
            }
            
            $result = false;
            if ($this->is_enabled() && $this->get_recipient()) {
                $result = $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
            }
            
            $this->restore_locale();
            
            return $result;
        }
        
        /**
         * Get content html
         */
        public function get_content_html()
        {
            return wc_get_template_html(
                $this->template_html,
                array(
                    'order'              => $this->object,
                    'email_heading'      => $this->get_heading(),
                    'additional_content' => $this->get_additional_content(),
                    'sent_to_admin'      => false,
                    'plain_text'         => false,
                    'email'              => $this,
                ),
                '',
                $this->template_base
            );
        }
        
        /**
         * Get content plain
         */
        public function get_content_plain()
        {
            return wc_get_template_html(
                $this->template_plain,
                array(
                    'order'              => $this->object,
                    'email_heading'      => $this->get_heading(),
                    'additional_content' => $this->get_additional_content(),
                    'sent_to_admin'      => false,
                    'plain_text'         => true,
                    'email'              => $this,
                ),
                '',
                $this->template_base
            );
        }
        
        /**
         * Get default additional content
         */
        public function get_default_additional_content()
        {
            $tracking_option = aw_shipping_options();
            return isset($tracking_option['tracking_email_additional_content']) && !empty($tracking_option['tracking_email_additional_content'])
                ? $tracking_option['tracking_email_additional_content']
                : __('Terima kasih telah berbelanja di toko kami!', 'agenwebsite-shipping');
        }
        
        /**
         * Initialize settings form fields
         */
        public function init_form_fields()
        {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => __('Aktifkan/Nonaktifkan', 'agenwebsite-shipping'),
                    'type'    => 'checkbox',
                    'label'   => __('Aktifkan email notifikasi ini', 'agenwebsite-shipping'),
                    'default' => 'yes',
                ),
                'subject' => array(
                    'title'       => __('Subjek', 'agenwebsite-shipping'),
                    'type'        => 'text',
                    'desc_tip'    => true,
                    'description' => sprintf(__('Variabel yang tersedia: %s', 'agenwebsite-shipping'), '<code>{order_date}, {order_number}, {site_title}</code>'),
                    'placeholder' => $this->get_default_subject(),
                    'default'     => '',
                ),
                'heading' => array(
                    'title'       => __('Judul Email', 'agenwebsite-shipping'),
                    'type'        => 'text',
                    'desc_tip'    => true,
                    'description' => sprintf(__('Variabel yang tersedia: %s', 'agenwebsite-shipping'), '<code>{order_date}, {order_number}, {site_title}</code>'),
                    'placeholder' => $this->get_default_heading(),
                    'default'     => '',
                ),
                'additional_content' => array(
                    'title'       => __('Konten Tambahan', 'agenwebsite-shipping'),
                    'description' => __('Teks yang akan muncul di bawah konten email utama.', 'agenwebsite-shipping'),
                    'css'         => 'width:400px; height: 75px;',
                    'placeholder' => __('N/A', 'agenwebsite-shipping'),
                    'type'        => 'textarea',
                    'default'     => $this->get_default_additional_content(),
                    'desc_tip'    => true,
                ),
                'email_type' => array(
                    'title'       => __('Tipe Email', 'agenwebsite-shipping'),
                    'type'        => 'select',
                    'description' => __('Pilih format email yang akan dikirim.', 'agenwebsite-shipping'),
                    'default'     => 'html',
                    'class'       => 'email_type wc-enhanced-select',
                    'options'     => $this->get_email_type_options(),
                    'desc_tip'    => true,
                ),
            );
        }
        
        /**
         * Check and trigger email when order status changes to shipped
         * This is the main entry point for sending shipped emails
         */
        public function maybe_trigger_email($order_id)
        {
            if (!$order_id) return;
            
            $order = wc_get_order($order_id);
            if (!$order) return;
            
            // Check if email is enabled in settings
            $tracking_option = aw_shipping_options();
            $email_enabled = isset($tracking_option['tracking_email_enabled']) ? $tracking_option['tracking_email_enabled'] : 'yes';
            
            if ($email_enabled !== 'yes') {
                return;
            }
            
            // Check if shipped email has already been sent for this order
            $email_already_sent = $order->get_meta($this->email_sent_meta);
            
            // If email has already been sent, don't send again
            if ($email_already_sent === 'yes') {
                return;
            }
            
            // Get tracking number
            $tracking_number = $order->get_meta($this->tracking_meta);
            
            // Only send email if tracking number exists
            if ($tracking_number) {
                if (function_exists('as_has_scheduled_action') && as_has_scheduled_action('aw_shipping_send_shipped_email', array('order_id' => $order_id), 'agenwebsite-shipping')) {
                    return;
                }

                if (function_exists('as_schedule_single_action')) {
                    as_schedule_single_action(time(), 'aw_shipping_send_shipped_email', array('order_id' => $order_id), 'agenwebsite-shipping');
                } else {
                    $this->do_send_email($order_id, $order);
                }
            }
        }

        /**
         * Send shipped email asynchronously (called by Action Scheduler)
         */
        public function async_send_email($order_id)
        {
            if (!$order_id) return;

            $order = wc_get_order($order_id);
            if (!$order) return;

            $email_already_sent = $order->get_meta($this->email_sent_meta);
            if ($email_already_sent === 'yes') return;

            $tracking_number = $order->get_meta($this->tracking_meta);
            if (empty($tracking_number)) return;

            $this->do_send_email($order_id, $order);
        }

        /**
         * Perform the actual email send and mark as sent
         */
        private function do_send_email($order_id, $order)
        {
            $result = $this->trigger($order_id, $order);

            if ($result !== false) {
                $order->update_meta_data($this->email_sent_meta, 'yes');
                $order->update_meta_data($this->email_sent_date_meta, current_time('mysql'));
                $order->save();
            }
        }
        
        /**
         * Reset email sent flag when order status changes from shipped
         */
        public function reset_email_sent_flag($order_id, $status_from, $status_to, $order)
        {
            // If order is moving away from shipped status, reset the email sent flag
            if ($status_from === 'shipped' && $status_to !== 'shipped') {
                $order->delete_meta_data($this->email_sent_meta);
                $order->delete_meta_data($this->email_sent_date_meta);
                $order->save();
                
                // Add order note
                $order->add_order_note(__('Flag email pengiriman direset karena status berubah dari shipped.', 'agenwebsite-shipping'));
            }
        }
        
        /**
         * Force resend the email (called from order actions)
         */
        public function force_resend($order)
        {
            $order->delete_meta_data($this->email_sent_meta);
            $order->delete_meta_data($this->email_sent_date_meta);
            $order->save();

            $this->do_send_email($order->get_id(), $order);

            $order->add_order_note(__('Email pengiriman dengan nomor resi telah dikirim ulang ke pelanggan.', 'agenwebsite-shipping'));
        }
        
        /**
         * Check if email can be sent for this order
         */
        public function can_send_email($order)
        {
            if (!$order) return false;
            
            // Check if tracking number exists
            $tracking_number = $order->get_meta($this->tracking_meta);
            if (empty($tracking_number)) return false;
            
            // Check if email is enabled
            $tracking_option = aw_shipping_options();
            $email_enabled = isset($tracking_option['tracking_email_enabled']) ? $tracking_option['tracking_email_enabled'] : 'yes';
            if ($email_enabled !== 'yes') return false;
            
            // Check if already sent (unless force resending)
            $email_already_sent = $order->get_meta($this->email_sent_meta);
            if ($email_already_sent === 'yes') return false;
            
            return true;
        }
    }

endif;

return new WC_Email_Customer_Shipped_Order();