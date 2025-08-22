<?php
/**
 * AgenWebsite Shipping - WooCommerce Frontend
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShippingInstantCourier')) :

    class AWShippingInstantCourier
    {

        public function __construct()
        {
            add_filter('woocommerce_checkout_fields', array($this, 'instant_checkout_fields'));
            add_action('woocommerce_checkout_update_order_meta', [$this, 'checkout_field_update_order_meta']);

            add_action('woocommerce_checkout_update_order_review', [$this, 'set_persitent_checkout']);

            add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts'], 10);
            add_action('wp_head', [$this, 'head_maps']);
            add_action('wp_footer', [$this, 'footer_maps']);

            add_action('add_meta_boxes', [$this, 'woocommerce_instant_add_meta_box']);
            
            // Add custom field type handler
            add_filter('woocommerce_form_field_aw_map_pinpoint', array($this, 'render_map_pinpoint_field'), 10, 4);
        }

        public function instant_checkout_fields($fields)
        {
            $options = aw_shipping_options();

            $enable = $options['instant_enable'] ?? 'no';
            if ($enable == 'yes') {
                $checkout = WC()->checkout;
                $customer_id = WC()->session->get_customer_id();

                $customer_lat = (!empty($checkout->get_value('agenwebsite_billing_pinpoint')) ? $checkout->get_value('agenwebsite_billing_pinpoint') : WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id));

                $fields['billing']['agenwebsite_billing_pinpoint'] = array(
                    'label' => __('Lokasi Pengiriman Instan', 'woocommerce'),
                    'required' => false,
                    'class' => array('form-row-wide', 'address-field', 'aw-map-field'),
                    'autocomplete' => 'address-level1',
                    'priority' => 45,
                    'placeholder' => 'Click to select location',
                    'default' => $customer_lat,
                    'type' => 'aw_map_pinpoint'
                );
                $fields['shipping']['agenwebsite_shipping_pinpoint'] = array(
                    'label' => __('Lokasi Pengiriman Instan', 'woocommerce'),
                    'required' => false,
                    'class' => array('form-row-wide', 'address-field', 'aw-map-field'),
                    'autocomplete' => 'address-level1',
                    'priority' => 45,
                    'placeholder' => 'Click to select location',
                    'type' => 'aw_map_pinpoint'
                );
            }
            return $fields;
        }

        public function checkout_field_update_order_meta($order_id)
        {
            parse_str($_POST['post_data'], $post_data);

            if (!empty($_POST['agenwebsite_billing_pinpoint'])) {
                update_post_meta($order_id, 'agenwebsite_billing_pinpoint', sanitize_text_field($_POST['agenwebsite_billing_pinpoint']));
            }
            if (!empty($_POST['agenwebsite_shipping_pinpoint'])) {
                update_post_meta($order_id, 'agenwebsite_shipping_pinpoint', sanitize_text_field($_POST['agenwebsite_shipping_pinpoint']));
            }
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
            if (is_checkout()) {
                $options = aw_shipping_options();
                if (($options['instant_enable'] ?? 'no') != 'yes') return;

                // Enqueue Leaflet CSS and JS
                wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4', 'all');
                wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true);
                
                // Enqueue dashicons for frontend
                wp_enqueue_style('dashicons');
                
                // Enqueue plugin CSS and JS
                wp_enqueue_style('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping-instant-courier.css', array('leaflet', 'dashicons'), '1.0.0', 'all');
                wp_enqueue_script('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping-instant-courier.js', array('jquery', 'select2', 'leaflet'), '1.0.0', true);

                $customer_id = WC()->session->get_customer_id();
                $current_latitude = !empty(WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id)) ? WC()->session->get('agenwebsite_billing_pinpoint_' . $customer_id) : '';
                $data = explode(',', $current_latitude);

                $default_latitude = !empty($data[0]) ? $data[0] : '-6.1753917';
                $default_longitude = !empty($data[1]) ? $data[1] : '106.8271533';

                $instant_localize = [
                    'default_latitude' => $default_latitude,
                    'default_longitude' => $default_longitude,
                    'marker_image_url' => aw_shipping_plugin_url() . '/assets/images/marker.png',
                    // Add UI customization settings
                    'primary_color' => $options['instant_primary_color'] ?? '#ff7f00',
                    'button_style' => $options['instant_button_style'] ?? 'rounded',
                    'modal_size' => $options['pinpoint_modal_size'] ?? 'medium',
                    'map_height' => $options['pinpoint_map_height'] ?? '400',
                    'enable_animations' => $options['instant_enable_animations'] ?? 'yes',
                ];
                wp_localize_script('aw-shipping-instant', 'aw_shipping_instant', $instant_localize);

                // No longer need Google Maps API
                // Open source maps (Leaflet) are loaded above
            }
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
            if (is_checkout()) {
                $options = aw_shipping_options();
                if (($options['instant_enable'] ?? 'no') != 'yes') return;
                
                echo '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0"/>';
                
                // Add dynamic styles
                $dynamic_styles = $this->generate_dynamic_styles();
                if (!empty($dynamic_styles)) {
                    echo '<style type="text/css" id="aw-instant-courier-dynamic-styles">' . $dynamic_styles . '</style>';
                }
            }
        }

        public function footer_maps()
        {
            if (is_checkout()) {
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

            global $post;

            //limit meta box to order type only
            $post_order_type = array('shop_order');

            if (!in_array($post_type, $post_order_type)) return false;

            add_meta_box(
                'agenwebsite-shipping-instant',
                __('AgenWebsite Shipping Instant', 'agenwebsite-shipping'),
                array(&$this, 'render_meta_box'),
                $post_type,
                'side',
                'high'
            );

            return true;
        }

        public function render_meta_box($post)
        {
            $order_id = $post->ID;
            $order = wc_get_order($post->ID);

            $order_shipping_methods = $order->get_shipping_methods();
            $shipping_method = @array_shift($order_shipping_methods);
            $courier = $shipping_method->get_meta('courier');

            $current_longlat = get_post_meta($order_id, 'agenwebsite_billing_pinpoint', true);
            if (!$current_longlat) return;

            $data = explode(',', $current_longlat);
            $default_latitude = !empty($data[0]) ? $data[0] : '';
            $default_longitude = !empty($data[1]) ? $data[1] : '';

            $options = aw_shipping_options();
            $store_latitude = $options['position_latitude'];
            $store_longitude = $options['position_longitude'];
            ?>
            <p class="agenwebsite-distance">Distance : <span id="agenwebsite-distance-value">Loading distance...</span>
            </p>
            <p class="agenwebsite-address"><span id="agenwebsite-address"></span></p>

            <div id="maps" style="width: 100%; height: 400px"></div>

            <script>
                // Pass data to JavaScript for admin map
                window.aw_shipping_admin = {
                    customer_lat: '<?php echo esc_js($default_latitude); ?>',
                    customer_lng: '<?php echo esc_js($default_longitude); ?>',
                    store_lat: '<?php echo esc_js($store_latitude); ?>',
                    store_lng: '<?php echo esc_js($store_longitude); ?>'
                };
            </script>

            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
            <script src="<?php echo aw_shipping_plugin_url(); ?>/assets/js/agenwebsite-shipping-instant-courier.js?ver=1.0.0"></script>
            <?php
        }
    }

    new AWShippingInstantCourier();
endif;