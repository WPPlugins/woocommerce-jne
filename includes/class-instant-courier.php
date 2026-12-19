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
            add_filter('woocommerce_update_order_review_fragments', [$this, 'remove_locked_pinpoint_fields']);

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
            if (!aw_shipping_instant_active($options)) {
                return $fields;
            }

            $texts = aw_shipping_pinpoint_texts();
            $fields['agenwebsite_billing_pinpoint'] = array(
                'label' => $texts['lang_pinpoint_field_label'],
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
            if (!aw_shipping_instant_active($options)) {
                return $fields;
            }

            $texts = aw_shipping_pinpoint_texts();
            $fields['agenwebsite_shipping_pinpoint'] = array(
                'label' => $texts['lang_pinpoint_field_label'],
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
            $texts = aw_shipping_pinpoint_texts();
            $required = $args['required'] ? ' <abbr class="required" title="required">*</abbr>' : '';
            $field_container = '<p class="form-row %1$s" id="%2$s" data-priority="%3$s">%4$s</p>';
            
            if ($args['label']) {
                $field_html .= '<label for="' . esc_attr($key) . '" class="' . esc_attr(implode(' ', $args['label_class'])) . '">' . wp_kses_post($args['label']) . $required . '</label>';
            }
            
            // Hidden input to store the actual coordinates
            $field_html .= '<input type="hidden" class="input-hidden" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr($value) . '" />';
            
            // Map display container
            $has_coordinates = !empty($value) && strpos($value, ',') !== false;
            $map_class = $has_coordinates ? 'aw-map-display has-coordinates' : 'aw-map-display empty-state';
            
            $field_html .= '<div class="' . $map_class . '" id="' . esc_attr($key) . '_display">';
            
            $pin_icon = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>';
            $pin_icon_sm = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>';

            if ($has_coordinates) {
                // Show mini map if coordinates exist (Leaflet renders the marker;
                // the floating pill is the change-location action)
                $coords = explode(',', $value);
                $field_html .= '<div class="aw-mini-map" data-lat="' . esc_attr($coords[0]) . '" data-lng="' . esc_attr($coords[1]) . '">';
                $field_html .= '<div class="aw-map-canvas" id="' . esc_attr($key) . '_map"></div>';
                $field_html .= '<div class="aw-map-overlay">';
                $field_html .= '<button type="button" class="aw-map-button">' . $pin_icon_sm . ' ' . esc_html($texts['lang_pinpoint_change_button']) . '</button>';
                $field_html .= '</div>';
                $field_html .= '</div>';
            } else {
                // Show empty state
                $field_html .= '<div class="aw-map-empty">';
                $field_html .= '<div class="aw-map-icon">' . $pin_icon . '</div>';
                $field_html .= '<div class="aw-map-text">';
                $field_html .= '<h4>' . esc_html($texts['lang_pinpoint_empty_title']) . '</h4>';
                $field_html .= '<p>' . esc_html($texts['lang_pinpoint_empty_desc']) . '</p>';
                $field_html .= '</div>';
                $field_html .= '<button type="button" class="aw-map-button primary">' . esc_html($texts['lang_pinpoint_select_button']) . '</button>';
                $field_html .= '</div>';
            }
            
            $field_html .= '</div>';
            
            $container_class = esc_attr(implode(' ', $args['class']));
            // WooCommerce's own types suffix the row with _field; without it the <p> got
            // the hidden input's id, so every '#..._pinpoint_field' lookup in the JS (stale-pin
            // notice, success/error messages, loading overlay) found nothing.
            $container_id = esc_attr($args['id']) . '_field';
            $field_priority = isset($args['priority']) ? $args['priority'] : '';
            
            return sprintf($field_container, $container_class, $container_id, $field_priority, $field_html);
        }

        /**
         * The checkout page is rendered before its first rate request. When that request
         * finds the PRO key expired and switches the store to Free (AWShipping_License_Fallback),
         * the pinpoint/map fields from the page render are still on screen. Remove them in
         * the same update_order_review response that brings the Free rates.
         *
         * @param array $fragments selector => HTML; WooCommerce runs $(selector).replaceWith(html).
         * @return array
         */
        public function remove_locked_pinpoint_fields($fragments)
        {
            if (!is_array($fragments)) {
                return $fragments;
            }
            $options = aw_shipping_options();
            if (($options['instant_enable'] ?? 'no') !== 'yes' || aw_shipping_instant_active($options)) {
                return $fragments;
            }
            // Not .aw-map-field itself: the instant-courier script reads the id of every
            // .aw-map-field after each update, and nothing must match the selector afterwards.
            $fragments['.woocommerce-checkout .aw-map-field'] = '<div class="aw-map-field-removed" style="display:none"></div>';
            return $fragments;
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
            if (!aw_shipping_instant_active($options)) return;

            wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4', 'all');
            wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true);
            wp_enqueue_style('dashicons');
            wp_enqueue_style('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping-instant-courier.css', array('leaflet'), aw_shipping_asset_version('assets/css/agenwebsite-shipping-instant-courier.css'), 'all');
            wp_enqueue_script('aw-shipping-instant', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping-instant-courier.js', array('jquery', 'select2', 'leaflet'), aw_shipping_asset_version('assets/js/agenwebsite-shipping-instant-courier.js'), true);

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

            // Whether the default lat/lng came from a real saved pinpoint
            // (user meta / session) rather than the hardcoded fallback. When set,
            // the popup must NOT auto-call GPS — the saved location wins.
            $has_saved_pinpoint = (!empty($data[0]) && !empty($data[1])) ? 'yes' : 'no';

            $default_latitude = !empty($data[0]) ? $data[0] : '-6.1753917';
            $default_longitude = !empty($data[1]) ? $data[1] : '106.8271533';

            $instant_localize = [
                'default_latitude' => $default_latitude,
                'default_longitude' => $default_longitude,
                'has_saved_pinpoint' => $has_saved_pinpoint,
                'marker_image_url' => aw_shipping_plugin_url() . '/assets/images/marker.png',
                'primary_color' => $options['instant_primary_color'] ?? '#ff7f00',
                'button_style' => $options['instant_button_style'] ?? 'rounded',
                'modal_size' => $options['pinpoint_modal_size'] ?? 'medium',
                'map_height' => $options['pinpoint_map_height'] ?? '400',
                'enable_animations' => $options['instant_enable_animations'] ?? 'yes',
                'gps_popup_enable' => $options['instant_gps_popup_enable'] ?? 'yes',
                'i18n' => aw_shipping_pinpoint_texts(),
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
    transition: transform 0.5s cubic-bezier(0.32, 0.72, 0, 1), box-shadow 0.5s cubic-bezier(0.32, 0.72, 0, 1), background-color 0.25s ease-out;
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
.aw-ic-eyebrow {
    color: var(--aw-primary-dark);
}

/* Focus States */
.instant-courier-search-row:focus-within {
    box-shadow: 0 18px 44px -16px rgba(8, 14, 28, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.9), 0 0 0 1.5px var(--aw-primary-color);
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
            if (!aw_shipping_instant_active($options)) return;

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
                if (!aw_shipping_instant_active($options)) return;

                // Get customization settings
                $texts = aw_shipping_pinpoint_texts();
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
                        <div class="modal-instant-courier-content modal-size-<?php echo esc_attr($modal_size); ?>"
                                role="dialog" aria-modal="true" aria-label="<?php echo esc_attr($texts['lang_pinpoint_modal_title']); ?>">
                            <div class="aw-ic-core">
                                <header class="aw-ic-header">
                                    <div class="aw-ic-header-copy">
                                        <span class="aw-ic-eyebrow"><?php echo esc_html($texts['lang_pinpoint_modal_eyebrow']); ?></span>
                                        <p class="instant-courier-pinpoint"><?php echo esc_html($texts['lang_pinpoint_modal_title']); ?></p>
                                        <span class="aw-ic-subtitle"><?php echo esc_html($texts['lang_pinpoint_modal_subtitle']); ?></span>
                                    </div>
                                    <span class="modal-instant-courier-close" role="button" tabindex="0" aria-label="Tutup"></span>
                                </header>
                                <div class="aw-ic-stage">
                                    <div id="instant_maps"></div>
                                    <div class="instant-courier-search-row">
                                        <span class="aw-ic-search-icon" aria-hidden="true">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                                                <circle cx="11" cy="11" r="7.5"></circle>
                                                <line x1="20.5" y1="20.5" x2="16.4" y2="16.4"></line>
                                            </svg>
                                        </span>
                                        <input id="pac-input" class="controls" type="text" placeholder="<?php echo esc_attr($texts['lang_pinpoint_search_placeholder']); ?>">
                                        <button type="button" id="button_search_instant" class="aw-instant-search-btn" aria-label="Cari">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                <line x1="4" y1="12" x2="19" y2="12"></line>
                                                <polyline points="13 6 19 12 13 18"></polyline>
                                            </svg>
                                        </button>
                                    </div>
                                    <div id="button_pinpoint" aria-hidden="true">
                                        <svg class="image-pinpoint" width="38" height="52" viewBox="0 0 38 52" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path class="aw-ic-pin-body" d="M19 1C9.06 1 1 9.06 1 19c0 13.5 18 32 18 32s18-18.5 18-32C37 9.06 28.94 1 19 1z"/>
                                            <circle class="aw-ic-pin-dot" cx="19" cy="19" r="6.5"/>
                                        </svg>
                                        <span class="aw-ic-marker-shadow"></span>
                                    </div>
                                    <?php
                                    $gps_popup_enable = ($options['instant_gps_popup_enable'] ?? 'yes') === 'yes';
                                    ?>
                                    <button id="button_use_my_location_instant" type="button"
                                            class="button aw-use-my-location-btn"
                                            style="<?php echo $gps_popup_enable ? '' : 'display:none;'; ?>">
                                        <span class="dashicons dashicons-location"></span> <?php echo esc_html($texts['lang_pinpoint_use_my_location']); ?>
                                    </button>
                                </div>
                                <footer class="aw-ic-footer">
                                    <div class="aw-ic-footer-hint">
                                        <span class="aw-ic-hint-dot"></span>
                                        <?php echo esc_html($texts['lang_pinpoint_footer_hint']); ?>
                                    </div>
                                    <button id="button_pinpoint_instant_courier" type="button"
                                            class="<?php echo esc_attr(implode(' ', $button_classes)); ?>"><?php echo esc_html($texts['lang_pinpoint_confirm_button']); ?></button>
                                </footer>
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