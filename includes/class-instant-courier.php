<?php
/**
 * AgenWebsite Shipping - WooCommerce Frontend
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Utilities\OrderUtil;

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShippingInstantCourier')) :

    class AWShippingInstantCourier
    {

        public function __construct()
        {
            add_filter('woocommerce_billing_fields', array($this, 'add_billing_pinpoint_field'), 10, 2);
            add_filter('woocommerce_shipping_fields', array($this, 'add_shipping_pinpoint_field'), 10, 2);
            add_action('woocommerce_checkout_update_order_meta', [$this, 'checkout_field_update_order_meta']);
            add_action('woocommerce_checkout_update_order_meta', [$this, 'save_pinpoint_to_user_meta'], 20);

            add_action('woocommerce_checkout_update_order_review', [$this, 'set_persitent_checkout']);

            add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts'], 10);
            add_action('wp_head', [$this, 'head_maps']);
            add_action('wp_footer', [$this, 'footer_maps']);

            add_action('add_meta_boxes', [$this, 'woocommerce_instant_add_meta_box']);
            
            // Add custom field type handler
            add_filter('woocommerce_form_field_aw_map_pinpoint', array($this, 'render_map_pinpoint_field'), 10, 4);
        }

        private function get_pinpoint_default($type = 'billing')
        {
            $user_id = get_current_user_id();
            $saved = '';

            if (is_checkout() && WC()->checkout && WC()->session) {
                $checkout = WC()->checkout;
                $customer_id = WC()->session->get_customer_id();
                $saved = !empty($checkout->get_value('agenwebsite_' . $type . '_pinpoint'))
                    ? $checkout->get_value('agenwebsite_' . $type . '_pinpoint')
                    : WC()->session->get('agenwebsite_' . $type . '_pinpoint_' . $customer_id);
            }

            if (empty($saved) && $user_id) {
                $saved = get_user_meta($user_id, 'agenwebsite_' . $type . '_pinpoint', true);
            }

            return $saved;
        }

        public function add_billing_pinpoint_field($fields, $country = '')
        {
            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') !== 'yes') {
                return $fields;
            }

            $fields['agenwebsite_billing_pinpoint'] = array(
                'label' => __('Lokasi Pengiriman Instan', 'woocommerce'),
                'required' => false,
                'class' => array('form-row-wide', 'address-field', 'aw-map-field'),
                'autocomplete' => 'address-level1',
                'priority' => 45,
                'placeholder' => 'Click to select location',
                'default' => $this->get_pinpoint_default('billing'),
                'type' => 'aw_map_pinpoint',
            );
            return $fields;
        }

        public function add_shipping_pinpoint_field($fields, $country = '')
        {
            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') !== 'yes') {
                return $fields;
            }

            $fields['agenwebsite_shipping_pinpoint'] = array(
                'label' => __('Lokasi Pengiriman Instan', 'woocommerce'),
                'required' => false,
                'class' => array('form-row-wide', 'address-field', 'aw-map-field'),
                'autocomplete' => 'address-level1',
                'priority' => 45,
                'placeholder' => 'Click to select location',
                'default' => $this->get_pinpoint_default('shipping'),
                'type' => 'aw_map_pinpoint',
            );
            return $fields;
        }

        public function save_pinpoint_to_user_meta($order_id)
        {
            $user_id = get_current_user_id();
            if (!$user_id) return;

            $billing_pinpoint = sanitize_text_field($_POST['agenwebsite_billing_pinpoint'] ?? '');
            if (empty($billing_pinpoint) && !empty($_POST['post_data'])) {
                parse_str($_POST['post_data'], $post_data);
                $billing_pinpoint = sanitize_text_field($post_data['agenwebsite_billing_pinpoint'] ?? '');
            }

            $shipping_pinpoint = sanitize_text_field($_POST['agenwebsite_shipping_pinpoint'] ?? '');
            if (empty($shipping_pinpoint) && !empty($_POST['post_data'])) {
                if (!isset($post_data)) {
                    parse_str($_POST['post_data'], $post_data);
                }
                $shipping_pinpoint = sanitize_text_field($post_data['agenwebsite_shipping_pinpoint'] ?? '');
            }

            if (!empty($billing_pinpoint)) {
                update_user_meta($user_id, 'agenwebsite_billing_pinpoint', $billing_pinpoint);
            }
            if (!empty($shipping_pinpoint)) {
                update_user_meta($user_id, 'agenwebsite_shipping_pinpoint', $shipping_pinpoint);
            }
        }

        public function checkout_field_update_order_meta($order_id)
        {
            // Get the order object for HPOS compatibility
            $order = wc_get_order($order_id);
            if (!$order) {
                return;
            }

            // Check both direct POST data and parsed post_data for checkout fields
            $billing_pinpoint = '';
            $shipping_pinpoint = '';
            
            // Check direct POST data first
            if (!empty($_POST['agenwebsite_billing_pinpoint'])) {
                $billing_pinpoint = sanitize_text_field($_POST['agenwebsite_billing_pinpoint']);
            }
            if (!empty($_POST['agenwebsite_shipping_pinpoint'])) {
                $shipping_pinpoint = sanitize_text_field($_POST['agenwebsite_shipping_pinpoint']);
            }
            
            // If not found in direct POST, check parsed post_data (for AJAX checkout)
            if (empty($billing_pinpoint) && !empty($_POST['post_data'])) {
                parse_str($_POST['post_data'], $post_data);
                if (!empty($post_data['agenwebsite_billing_pinpoint'])) {
                    $billing_pinpoint = sanitize_text_field($post_data['agenwebsite_billing_pinpoint']);
                }
                if (!empty($post_data['agenwebsite_shipping_pinpoint'])) {
                    $shipping_pinpoint = sanitize_text_field($post_data['agenwebsite_shipping_pinpoint']);
                }
            }

            // Save using HPOS-compatible methods
            if (!empty($billing_pinpoint)) {
                $order->update_meta_data('agenwebsite_billing_pinpoint', $billing_pinpoint);
            }
            if (!empty($shipping_pinpoint)) {
                $order->update_meta_data('agenwebsite_shipping_pinpoint', $shipping_pinpoint);
            }
            
            // Save the meta data
            $order->save();
        }
        
        /**
         * Render custom map pinpoint field
         */
        public function render_map_pinpoint_field($field, $key, $args, $value) {
            $field_html = '';
            $required = $args['required'] ? ' <abbr class="required" title="required">*</abbr>' : '';
            $field_container = '<p class="form-row %1$s" id="%2$s" data-priority="%3$s">%4$s</p>';
            
            if ($args['label']) {
                $field_html .= '<label for="' . esc_attr($key) . '" class="' . esc_attr(implode(' ', $args['label_class'])) . '">' . $args['label'] . $required . '</label>';
            }
            
            // Hidden input to store the actual coordinates
            $field_html .= '<input type="hidden" class="input-hidden" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr($value) . '" />';
            
            // Map display container
            $has_coordinates = !empty($value) && strpos($value, ',') !== false;
            $map_class = $has_coordinates ? 'aw-map-display has-coordinates' : 'aw-map-display empty-state';
            
            $field_html .= '<div class="' . $map_class . '" id="' . esc_attr($key) . '_display">';
            
            if ($has_coordinates) {
                // Show mini map if coordinates exist
                $coords = explode(',', $value);
                $field_html .= '<div class="aw-mini-map" data-lat="' . esc_attr($coords[0]) . '" data-lng="' . esc_attr($coords[1]) . '">';
                $field_html .= '<div class="aw-map-canvas" id="' . esc_attr($key) . '_map"></div>';
                $field_html .= '<div class="aw-map-overlay">';
                $field_html .= '<div class="aw-map-marker"><img src="' . aw_shipping_plugin_url() . '/assets/images/marker.png" alt="Location" /></div>';
                $field_html .= '<button type="button" class="aw-map-button"><i class="dashicons dashicons-location"></i> Ubah Lokasi</button>';
                $field_html .= '</div>';
                $field_html .= '</div>';
            } else {
                // Show empty state
                $field_html .= '<div class="aw-map-empty">';
                $field_html .= '<div class="aw-map-icon"><i class="dashicons dashicons-location-alt"></i></div>';
                $field_html .= '<div class="aw-map-text">';
                $field_html .= '<h4>Tentukan Lokasi Pengiriman</h4>';
                $field_html .= '<p>Klik untuk menandai lokasi pengiriman Anda di peta</p>';
                $field_html .= '</div>';
                $field_html .= '<button type="button" class="aw-map-button primary">Pilih Lokasi di Peta</button>';
                $field_html .= '</div>';
            }
            
            $field_html .= '</div>';
            
            $container_class = esc_attr(implode(' ', $args['class']));
            $container_id = esc_attr($args['id']);
            $field_priority = isset($args['priority']) ? $args['priority'] : '';
            
            return sprintf($field_container, $container_class, $container_id, $field_priority, $field_html);
        }

        function set_persitent_checkout($posted_data)
        {
            parse_str($posted_data, $data);
            $customer_id = WC()->session->get_customer_id();

            WC()->session->set('agenwebsite_billing_pinpoint_' . $customer_id, $data['agenwebsite_billing_pinpoint'] ?? "");
        }

        function enqueue_scripts()
        {
            $is_applicable = is_checkout() || (function_exists('aw_shipping_is_edit_address_page') && aw_shipping_is_edit_address_page());
            if (!$is_applicable) return;

            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') != 'yes') return;

            wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4', 'all');
            wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true);
            wp_enqueue_style('dashicons');
            wp_enqueue_style('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping-instant-courier.css', array('leaflet'), AW_SHIPPING_VERSION, 'all');
            wp_enqueue_script('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping-instant-courier.js', array('jquery', 'select2', 'leaflet'), AW_SHIPPING_VERSION, true);

            $current_latitude = '';
            if (function_exists('aw_shipping_is_edit_address_page') && aw_shipping_is_edit_address_page()) {
                $user_id = get_current_user_id();
                if ($user_id) {
                    $current_latitude = get_user_meta($user_id, 'agenwebsite_billing_pinpoint', true);
                }
            } elseif (WC()->session) {
                $customer_id = WC()->session->get_customer_id();
                $current_latitude = !empty(WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id)) ? WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id) : '';
                if (empty($current_latitude)) {
                    $user_id = get_current_user_id();
                    if ($user_id) {
                        $current_latitude = get_user_meta($user_id, 'agenwebsite_billing_pinpoint', true);
                    }
                }
            }
            $data = explode(',', $current_latitude);

            $default_latitude = !empty($data[0]) ? $data[0] : '-6.1753917';
            $default_longitude = !empty($data[1]) ? $data[1] : '106.8271533';

            $instant_localize = [
                'default_latitude' => $default_latitude,
                'default_longitude' => $default_longitude,
                'marker_image_url' => aw_shipping_plugin_url() . '/assets/images/marker.png',
                'primary_color' => $options['instant_primary_color'] ?? '#ff7f00',
                'button_style' => $options['instant_button_style'] ?? 'rounded',
                'modal_size' => $options['pinpoint_modal_size'] ?? 'medium',
                'map_height' => $options['pinpoint_map_height'] ?? '400',
                'enable_animations' => $options['instant_enable_animations'] ?? 'yes',
            ];
            wp_localize_script('aw-shipping-instant', 'aw_shipping_instant', $instant_localize);
        }

        /**
         * Generate dynamic CSS styles based on admin settings
         * 
         * @return string CSS styles
         */
        private function generate_dynamic_styles()
        {
            $options = aw_shipping_options();
            
            // Get settings with defaults
            $primary_color = $options['instant_primary_color'] ?? '#ff7f00';
            $button_style = $options['instant_button_style'] ?? 'rounded';
            $modal_size = $options['pinpoint_modal_size'] ?? 'medium';
            $map_height = $options['pinpoint_map_height'] ?? '400';
            $enable_animations = $options['instant_enable_animations'] ?? 'yes';
            $custom_css = $options['instant_custom_css'] ?? '';
            
            // Calculate color variations
            $primary_hover = $this->darken_color($primary_color, 10);
            $primary_dark = $this->darken_color($primary_color, 20);
            
            // Button style properties
            $button_styles = [
                'rounded' => 'border-radius: 8px;',
                'square' => 'border-radius: 0;',
                'pill' => 'border-radius: 50px;',
                'modern' => 'border-radius: 12px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);',
                'minimal' => 'border-radius: 4px; border: none; background-color: ' . $primary_color . ';'
            ];
            
            $button_style_css = $button_styles[$button_style] ?? $button_styles['rounded'];
            
            // Modal size properties
            $modal_sizes = [
                'small' => 'max-width: 400px;',
                'medium' => 'max-width: 600px;',
                'large' => 'max-width: 800px;',
                'fullscreen' => 'width: 90vw; max-width: none; height: 90vh;'
            ];
            
            $modal_size_css = $modal_sizes[$modal_size] ?? $modal_sizes['medium'];
            
            // Map height with minimum
            $map_height_value = max(250, intval($map_height));
            
            // Generate CSS
            $css = "
/* AgenWebsite Shipping - Dynamic Instant Courier Styles */
:root {
    --aw-primary-color: {$primary_color};
    --aw-primary-hover: {$primary_hover};
    --aw-primary-dark: {$primary_dark};
}

/* Button Styles */
.button-pinpoint-instant_courier,
#button_pinpoint_instant_courier {
    background-color: var(--aw-primary-color);
    color: #ffffff;
    {$button_style_css}
    transition: all 0.3s ease;
}

.button-pinpoint-instant_courier:hover,
#button_pinpoint_instant_courier:hover {
    background-color: var(--aw-primary-hover);
    color: #ffffff;
}

/* Modal Styles */
.modal-instant-courier-content {
    {$modal_size_css}
}

/* Map Container */
#instant_maps {
    height: 100% !important;
    min-height: 250px;
}

/* Primary Color Applications */
.instant-courier-pinpoint {
    color: var(--aw-primary-color);
}

.modal-instant-courier-close:hover {
    color: var(--aw-primary-color);
}

/* Focus States */
#pac-input:focus {
    border-color: var(--aw-primary-color);
    box-shadow: 0 0 0 1px var(--aw-primary-color);
}

/* Loading States */
.aw-loading-spinner {
    border-color: rgba(0, 0, 0, 0.1);
    border-top-color: var(--aw-primary-color);
}
";

            // Add no-animations class styles if animations are disabled
            if ($enable_animations === 'no') {
                $css .= "
/* Disable Animations */
.no-animations * {
    animation: none !important;
    transition: none !important;
}
";
            }
            
            // Add custom CSS if provided
            if (!empty($custom_css)) {
                $css .= "\n/* Custom CSS from Admin Settings */\n" . $custom_css;
            }
            
            return $css;
        }
        
        /**
         * Darken a hex color by a percentage
         * 
         * @param string $hex Hex color code
         * @param int $percent Percentage to darken (0-100)
         * @return string Darkened hex color
         */
        private function darken_color($hex, $percent)
        {
            // Remove # if present
            $hex = ltrim($hex, '#');
            
            // Convert to RGB
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
            
            // Calculate darker values
            $r = max(0, min(255, $r - ($r * $percent / 100)));
            $g = max(0, min(255, $g - ($g * $percent / 100)));
            $b = max(0, min(255, $b - ($b * $percent / 100)));
            
            // Convert back to hex
            return '#' . sprintf('%02x%02x%02x', $r, $g, $b);
        }

        public function head_maps()
        {
            $is_applicable = is_checkout() || (function_exists('aw_shipping_is_edit_address_page') && aw_shipping_is_edit_address_page());
            if (!$is_applicable) return;

            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') != 'yes') return;

            echo '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0"/>';

            $dynamic_styles = $this->generate_dynamic_styles();
            if (!empty($dynamic_styles)) {
                echo '<style type="text/css" id="aw-instant-courier-dynamic-styles">' . $dynamic_styles . '</style>';
            }
        }

        public function footer_maps()
        {
            $is_applicable = is_checkout() || (function_exists('aw_shipping_is_edit_address_page') && aw_shipping_is_edit_address_page());
            if ($is_applicable) {
                $options = aw_shipping_options();
                if (($options['instant_enable'] ?? 'no') != 'yes') return;

                // Get customization settings
                $button_style = $options['instant_button_style'] ?? 'rounded';
                $modal_size = $options['pinpoint_modal_size'] ?? 'medium';
                $enable_animations = $options['instant_enable_animations'] ?? 'yes';
                $primary_color = $options['instant_primary_color'] ?? '#ff7f00';
                
                // Build wrapper classes
                $wrapper_classes = array('modal-instant-courier-wrapper');
                if ($enable_animations === 'no') {
                    $wrapper_classes[] = 'no-animations';
                }
                
                // Build button classes
                $button_classes = array('button', 'alt', 'button-pinpoint-instant_courier');
                $button_classes[] = 'button-style-' . $button_style;
                
                ?>
                <div id="modal_aw_instant_courier" 
                        class="<?php echo esc_attr(implode(' ', $wrapper_classes)); ?>"
                        data-button-style="<?php echo esc_attr($button_style); ?>"
                        data-modal-size="<?php echo esc_attr($modal_size); ?>"
                        data-primary-color="<?php echo esc_attr($primary_color); ?>"
                        data-enable-animations="<?php echo esc_attr($enable_animations); ?>">
                    <div id="modal_aw_instant_courier_close" class="modal-instant-courier-center">
                        <div class="modal-instant-courier-content modal-size-<?php echo esc_attr($modal_size); ?>">
                            <span class="modal-instant-courier-close"></span>
                            <p class="instant-courier-pinpoint">Pinpoint Pengiriman</p>
                            <input id="pac-input" class="controls" type="text" placeholder="Search Box">
                            <div id="instant_maps"></div>
                            <div id="button_pinpoint">
                                <button id="button_pinpoint_instant_courier" type="button"
                                        class="<?php echo esc_attr(implode(' ', $button_classes)); ?>">Pilih Titik
                                </button>
                                <img class="image-pinpoint"
                                        src="<?php echo aw_shipping_plugin_url(); ?>/assets/images/marker.png"
                                        height="52"
                                        width="37" alt="">
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            }
        }

        function woocommerce_instant_add_meta_box($post_type)
        {
            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') != 'yes') return false;

            // Get the correct screen ID for HPOS compatibility
            $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') && 
                     wc_get_container()->get(CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
                ? wc_get_page_screen_id('shop-order')
                : 'shop_order';

            // Limit meta box to order screens only
            if ($post_type !== $screen) return false;

            // Get order ID and order object
            global $post, $theorder;
            
            // Handle both HPOS and legacy order screens
            $order = null;
            if (!empty($theorder) && $theorder instanceof WC_Order) {
                $order = $theorder;
            } elseif (!empty($_GET['id'])) {
                $order = wc_get_order(absint($_GET['id']));
            } elseif (!empty($post->ID)) {
                $order = wc_get_order($post->ID);
            }

            if (!$order) return false;

            // Check if order has pinpoint data before adding metabox
            $billing_pinpoint = $order->get_meta('agenwebsite_billing_pinpoint');
            $shipping_pinpoint = $order->get_meta('agenwebsite_shipping_pinpoint');
            
            // Only add metabox if pinpoint data exists
            if (empty($billing_pinpoint) && empty($shipping_pinpoint)) {
                return false;
            }

            add_meta_box(
                'agenwebsite-shipping-instant-courier',
                __('AgenWebsite Instant Courier', 'agenwebsite-shipping'),
                array(&$this, 'render_meta_box'),
                $screen,
                'side',
                'high'
            );

            return true;
        }

        public function render_meta_box($post_or_order_object)
        {
            // Handle both WP_Post and WC_Order objects for HPOS compatibility
            $order = ($post_or_order_object instanceof WP_Post) 
                ? wc_get_order($post_or_order_object->ID) 
                : $post_or_order_object;

            if (!$order || !($order instanceof WC_Order)) {
                echo '<p>Order not found.</p>';
                return;
            }

            // Check license validation for PRO features
            $is_free = aw_shipping_is_tab_restricted('instant');

            if ($is_free) {
                echo '<div class="aw-premium-feature-notice">';
                echo '<div class="aw-premium-icon">🔒</div>';
                echo '<div class="aw-premium-content">';
                echo '<h4>Premium Feature</h4>';
                echo '<p>Instant Courier tracking is available in the <strong>PRO version</strong>. Upgrade to unlock advanced instant delivery tracking and map visualization.</p>';
                echo '<a href="https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=instant-courier-upgrade-button" target="_blank" class="aw-button aw-button-primary aw-button-small">Upgrade to PRO</a>';
                echo '</div>';
                echo '</div>';
                return;
            }

            $order_shipping_methods = $order->get_shipping_methods();
            $shipping_method = @array_shift($order_shipping_methods);
            $courier = $shipping_method ? $shipping_method->get_meta('courier') : '';

            // Try to get pinpoint data from billing or shipping using HPOS-compatible methods
            $billing_pinpoint = $order->get_meta('agenwebsite_billing_pinpoint');
            $shipping_pinpoint = $order->get_meta('agenwebsite_shipping_pinpoint');
            
            $current_longlat = !empty($billing_pinpoint) ? $billing_pinpoint : $shipping_pinpoint;
            if (!$current_longlat) return;

            $data = explode(',', $current_longlat);
            $default_latitude = !empty($data[0]) ? $data[0] : '';
            $default_longitude = !empty($data[1]) ? $data[1] : '';
            ?>
            
            <!-- Inline CSS for Instant Courier Map -->
            <style type="text/css">
                #aw-instant-courier-map {
                    width: 100%;
                    height: 350px;
                    border: 1px solid #ddd;
                    border-radius: 4px;
                    margin-top: 10px;
                    background: #f9f9f9;
                }
                .agenwebsite-instant-address {
                    margin-bottom: 15px;
                    display: block;
                    font-size: 13px;
                    color: #555;
                    line-height: 1.5;
                    padding: 10px;
                    background: #fff;
                    border: 1px solid #e0e0e0;
                    border-radius: 4px;
                }
                .agenwebsite-instant-loading {
                    color: #999;
                    font-style: italic;
                }
                .agenwebsite-instant-info {
                    background: linear-gradient(135deg, #fff5f0 0%, #ffe8df 100%);
                    padding: 10px;
                    border-radius: 4px;
                    margin-bottom: 10px;
                    font-size: 13px;
                    border: 1px solid #ffd0b3;
                }
                .agenwebsite-instant-info strong {
                    color: #ff7f00;
                }
                .agenwebsite-instant-coordinates {
                    margin-bottom: 15px;
                    padding: 10px;
                    background: #fff;
                    border: 1px solid #e0e0e0;
                    border-radius: 4px;
                    font-size: 13px;
                }
                .agenwebsite-instant-coordinates strong {
                    color: #333;
                }
                #agenwebsite-instant-coords {
                    font-family: 'Courier New', monospace;
                    background: #f5f5f5;
                    padding: 4px 8px;
                    border-radius: 3px;
                    border: 1px solid #ddd;
                    flex: 1;
                    user-select: all;
                    display: block;
                    margin: 10px 0;
                }
                #copy-coords-btn {
                    display: inline-flex;
                    align-items: center;
                    gap: 4px;
                    padding: 4px 10px;
                    height: auto;
                    line-height: 1;
                }
                #copy-feedback {
                    padding: 3px 0;
                    display: inline-flex;
                    color: green;
                }
                #copy-coords-btn .dashicons {
                    font-size: 16px;
                    width: 16px;
                    height: 16px;
                    line-height: 16px;
                }
                #copy-feedback .dashicons {
                    font-size: 16px;
                    vertical-align: middle;
                }
            </style>

            <div class="agenwebsite-instant-info">
                <strong>📍 Customer Pinpoint Location</strong><br>
                Selected delivery location for instant courier
            </div>

            <p class="agenwebsite-instant-address">
                <strong>Delivery Address:</strong><br>
                <span id="agenwebsite-instant-address" class="agenwebsite-instant-loading">Loading address...</span>
            </p>
            
            <div class="agenwebsite-instant-coordinates">
                <strong>Coordinates:</strong>
                <span id="agenwebsite-instant-coords"><?php echo esc_html($default_latitude . ', ' . $default_longitude); ?></span>
                <button type="button" id="copy-coords-btn" class="button button-small">
                    Copy
                </button>
                <span id="copy-feedback" style="display: none">
                    Copied!
                </span>
            </div>

            <div id="aw-instant-courier-map"></div>

            <!-- Leaflet CSS -->
            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
            
            <!-- Leaflet JS -->
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
            
            <!-- Inline JavaScript for Map -->
            <script type="text/javascript">
            (function() {
                // Wait for Leaflet to load
                function initInstantCourierMap() {
                    if (typeof L === 'undefined') {
                        setTimeout(initInstantCourierMap, 100);
                        return;
                    }

                    try {
                        const customerLat = <?php echo json_encode((float)$default_latitude); ?>;
                        const customerLng = <?php echo json_encode((float)$default_longitude); ?>;

                        // Create map centered on customer's pinpoint
                        const map = L.map('aw-instant-courier-map', {
                            center: [customerLat, customerLng],
                            zoom: 16,
                            zoomControl: true,
                            attributionControl: false
                        });

                        // Add OpenStreetMap tile layer
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '© OpenStreetMap contributors'
                        }).addTo(map);

                        // Custom pinpoint marker with pulsing animation
                        const pinpointIcon = L.divIcon({
                            html: `
                                <div style="position: relative;background: transparent;">
                                    <div style="
                                        display: flex;
                                        align-items: center;
                                        justify-content: center;
                                        font-size: 18px;
                                    ">📍</div>
                                </div>
                            `,
                            iconSize: [30, 30],
                            iconAnchor: [15, 15],
                            popupAnchor: [0, -15]
                        });

                        // Add customer pinpoint marker
                        const marker = L.marker([customerLat, customerLng], {icon: pinpointIcon})
                            .addTo(map)
                            .openPopup();


                        // Get address using reverse geocoding
                        fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' + customerLat + '&lon=' + customerLng)
                            .then(response => response.json())
                            .then(data => {
                                if (data && data.display_name) {
                                    document.getElementById('agenwebsite-instant-address').textContent = data.display_name;
                                    document.getElementById('agenwebsite-instant-address').classList.remove('agenwebsite-instant-loading');
                                } else {
                                    document.getElementById('agenwebsite-instant-address').textContent = 'Lat: ' + customerLat.toFixed(6) + ', Lng: ' + customerLng.toFixed(6);
                                    document.getElementById('agenwebsite-instant-address').classList.remove('agenwebsite-instant-loading');
                                }
                            })
                            .catch(error => {
                                // Fallback to coordinates
                                document.getElementById('agenwebsite-instant-address').textContent = 'Lat: ' + customerLat.toFixed(6) + ', Lng: ' + customerLng.toFixed(6);
                                document.getElementById('agenwebsite-instant-address').classList.remove('agenwebsite-instant-loading');
                            });

                    } catch (error) {
                        console.error('Error initializing instant courier map:', error);
                    }
                }

                // Initialize map when document is ready
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initInstantCourierMap);
                } else {
                    initInstantCourierMap();
                }
                
                // Copy coordinates functionality
                document.addEventListener('DOMContentLoaded', function() {
                    const copyBtn = document.getElementById('copy-coords-btn');
                    const coordsText = document.getElementById('agenwebsite-instant-coords');
                    const feedback = document.getElementById('copy-feedback');
                    
                    if (copyBtn && coordsText) {
                        copyBtn.addEventListener('click', function() {
                            const coordinates = coordsText.textContent.trim();
                            
                            // Try modern clipboard API first
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(coordinates).then(function() {
                                    showCopyFeedback();
                                }).catch(function() {
                                    fallbackCopy(coordinates);
                                });
                            } else {
                                // Fallback for older browsers
                                fallbackCopy(coordinates);
                            }
                        });
                    }
                    
                    function fallbackCopy(text) {
                        const textarea = document.createElement('textarea');
                        textarea.value = text;
                        textarea.style.position = 'fixed';
                        textarea.style.opacity = '0';
                        document.body.appendChild(textarea);
                        textarea.select();
                        
                        try {
                            document.execCommand('copy');
                            showCopyFeedback();
                        } catch (err) {
                            console.error('Failed to copy coordinates:', err);
                        }
                        
                        document.body.removeChild(textarea);
                    }
                    
                    function showCopyFeedback() {
                        if (feedback) {
                            feedback.style.display = 'inline-flex';
                            setTimeout(function() {
                                feedback.style.display = 'none';
                            }, 2000);
                        }
                    }
                });
            })();
            </script>
            <?php
        }
    }

    new AWShippingInstantCourier();
endif;