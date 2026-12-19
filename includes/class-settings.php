<?php
/**
 * AgenWebsite Shipping Settings
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

if (!class_exists('AWShipping_Settings')) :

    class AWShipping_Settings
    {

        /**
         * Option name
         */
        private $opt_setting_key = 'aw_shipping_settings';
        private $opt_license_key = 'aw_shipping_license';

        /** Nonce action + field for every settings form posted to submenu_page_callback(). */
        const SETTINGS_NONCE_ACTION = 'aw_shipping_save_settings';
        const SETTINGS_NONCE_FIELD  = '_aw_shipping_settings_nonce';

        /**
         * Constructor
         *
         * @return void
         * @since 1.0.0
         */
        public function __construct()
        {
            add_action('admin_enqueue_scripts', array($this, 'admin_enqueue'));
            add_action('admin_menu', array($this, 'add_menu_page'));
            add_action('init', array($this, 'default_setting'));
            // Redirect WC shipping method section to plugin settings page
            add_action('admin_init', array($this, 'maybe_redirect_wc_settings'));
            // AJAX handlers for diagnostic tab
            add_action('wp_ajax_agenwebsite_shipping_toggle_feature', array($this, 'ajax_toggle_feature'));
        }

        /**
         * Change settings to default setting
         *
         * @access  public
         * @return  void
         * @since   1.0.0
         */
        public function default_setting($force = false)
        {
        }

        /**
         * Enqueue scripts and style
         *
         * @access  public
         * @return  void
         * @since   1.0.0
         */
        public function admin_enqueue()
        {
            if (isset($_GET['page']) && $_GET['page'] == 'agenwebsite_shipping') {
                // Enqueue WordPress color picker
                wp_enqueue_style('wp-color-picker');
                wp_enqueue_script('wp-color-picker');

                // Enqueue Font Awesome
                wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css', array(), '6.5.1', 'all');

                wp_enqueue_style('select2');
                wp_enqueue_style('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/css/admin.css', array('woocommerce_admin_styles', 'wp-color-picker'), aw_shipping_asset_version('assets/css/admin.css'), 'all');
                wp_enqueue_script('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/js/admin.js', array('jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-color-picker'), aw_shipping_asset_version('assets/js/admin.js'), true);

                // Enqueue custom Kiriman (Fulfillment) styles
                // Default to 'general' when no tab specified (matches default tab in submenu_page_callback)
                $current_tab = isset($_GET['tab']) && !empty($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'general';
                $fulfillment_tabs = ['fulfillment', 'fulfillment_general', 'fulfillment_deduction', 'fulfillment_logs', 'fulfillment_shipper', 'fulfillment_callback', 'fulfillment_packing_slip', 'claims'];
                if (in_array($current_tab, $fulfillment_tabs)) {
                    wp_enqueue_style('aw-shipping-kiriman', aw_shipping_plugin_url() . '/assets/css/fulfillment-settings.css', array(), aw_shipping_asset_version('assets/css/fulfillment-settings.css'), 'all');

                    // QRious for rendering the topup QRIS payment QR directly in the modal
                    wp_enqueue_script('aw-qrious', aw_shipping_plugin_url() . '/assets/js/vendor/qrious.min.js', array(), '4.0.2', true);
                }

                // Customize Checkout: the colour preview renders against the real
                // frontend stylesheet, so what the merchant sees is what ships.
                if ($current_tab === 'customize_checkout') {
                    wp_enqueue_style('aw-shipping', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping.css', array(), aw_shipping_asset_version('assets/css/agenwebsite-shipping.css'), 'all');
                    wp_add_inline_style('aw-shipping', aw_shipping_checkout_palette_css('.aw-shipping-preview .woocommerce-shipping-methods'));
                }

                // Get license type
                $license_data = get_option('aw_shipping_license', '');
                $license_type = 'free';
                if (!empty($license_data) && is_array($license_data) && isset($license_data['type'])) {
                    $license_type = $license_data['type'];
                }

                $args = array(
                    'ajax_url' => admin_url('admin-ajax.php'),
                    '_wpnonce' => wp_create_nonce('aw_shipping_nonce'),
                    'active_license' => !empty(aw_shipping_license()) ? true : false,
                    'license_type' => $license_type,
                    'i18n' => array(
                        // Removed old Google Maps API key test strings
                        'preview_updated' => __('Preview updated!', 'agenwebsite-shipping'),
                        'changes_pending' => __('You have unsaved changes', 'agenwebsite-shipping'),
                        'pro_feature_notice' => __('Mode tampilan lanjutan hanya tersedia untuk lisensi PRO. Silakan upgrade lisensi Anda.', 'agenwebsite-shipping')
                    )
                );
                wp_localize_script('aw-shipping-admin', 'aw_shipping', $args);
            }
        }

        /**
         * Redirect WooCommerce shipping section (method) to our main settings page
         */
        public function maybe_redirect_wc_settings()
        {
            if (!is_admin()) return;
            $page = $_GET['page'] ?? '';
            $tab = $_GET['tab'] ?? '';
            $section = $_GET['section'] ?? '';
            if ($page === 'wc-settings' && $tab === 'shipping' && $section === 'agenwebsite_shipping') {
                wp_safe_redirect(admin_url('admin.php?page=agenwebsite_shipping'));
                exit;
            }
        }

        /**
         * Adding Menu
         *
         * @access  public
         * @return  void
         * @since   1.0.0
         */
        public function add_menu_page()
        {
            if (agenwebsite_use_consolidated_menu()) {
                add_submenu_page(
                    'agenwebsite-parent',
                    'AgenWebsite Shipping',
                    'Shipping',
                    'manage_options',
                    'agenwebsite_shipping',
                    array($this, 'submenu_page_callback')
                );
            } else {
                add_menu_page(
                    'AgenWebsite Shipping',
                    'AgenWebsite Shipping',
                    'manage_options',
                    'agenwebsite_shipping',
                    array($this, 'submenu_page_callback'),
                    ''
                );
            }
        }

        /**
         * Print the UI Settings
         *
         * @access  public
         * @return  void
         * @since   1.0.0
         */
        public function submenu_page_callback()
        {
            $success_update = '';
            $success_message = '';
            $error_update = '';
            $error_message = '';
            $instant_pin_blocked = false;

            // Process save data. Both save actions need the settings nonce (CSRF) and a
            // store-manager capability; the delete forms of the Custom Tarif / Subsidi tabs
            // post action=delete and verify their own nonces in their views.
            $post_action = isset($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '';
            if (in_array($post_action, array('save', 'save_awb_config'), true)) {
                if (!current_user_can('manage_woocommerce') || !current_user_can(aw_shipping_settings_cap())) {
                    wp_die(
                        esc_html__('Anda tidak memiliki izin untuk mengubah pengaturan ini.', 'agenwebsite-shipping'),
                        '',
                        array('response' => 403)
                    );
                }
                check_admin_referer(self::SETTINGS_NONCE_ACTION, self::SETTINGS_NONCE_FIELD);
            }

            if ($post_action !== '') {
                if ($post_action === 'save') {
                    $post_options = isset($_POST['agenwebsite_shipping']) && is_array($_POST['agenwebsite_shipping'])
                        ? $_POST['agenwebsite_shipping']
                        : array();
                    // $_POST is slashed: store the Ubah Bahasa texts unslashed so an
                    // apostrophe doesn't come back as \' and gain a backslash per save.
                    foreach ($post_options as $key => $value) {
                        if (is_string($value) && strpos($key, 'lang_') === 0) {
                            $post_options[$key] = wp_unslash($value);
                        }
                    }
                    if (!empty($post_options['services'])) {
                        $existing_service_cod = array();
                        $existing_opts_for_cod = aw_shipping_options();
                        if (!empty($existing_opts_for_cod['services']) && is_array($existing_opts_for_cod['services'])) {
                            foreach ($existing_opts_for_cod['services'] as $existing_srv) {
                                if (is_array($existing_srv) && !empty($existing_srv['courier_id']) && array_key_exists('cod', $existing_srv)) {
                                    $existing_service_cod[strtolower(trim((string) $existing_srv['courier_id']))] = ((string) $existing_srv['cod'] === '1') ? '1' : '0';
                                }
                            }
                        }
                        foreach ($post_options['services'] as $key => $service) {
                            if (!isset($service['enable'])) {
                                $post_options['services'][$key]['enable'] = '0';
                            }
                            if (isset($service['cod'])) {
                                $post_options['services'][$key]['cod'] = ((string) $service['cod'] === '1') ? '1' : '0';
                            } elseif (!empty($service['courier_id'])) {
                                $cid = strtolower(trim((string) $service['courier_id']));
                                if (array_key_exists($cid, $existing_service_cod)) {
                                    $post_options['services'][$key]['cod'] = $existing_service_cod[$cid];
                                }
                            }
                        }
                    }
                    if (isset($post_options['cod_fee']) && is_array($post_options['cod_fee'])) {
                        $existing_opts_for_cod = aw_shipping_options();
                        if (!aw_shipping_is_everpro_integration_active()) {
                            if (isset($existing_opts_for_cod['cod_fee'])) {
                                $post_options['cod_fee'] = $existing_opts_for_cod['cod_fee'];
                            } else {
                                unset($post_options['cod_fee']);
                            }
                        } else {
                        $existing_allowed = (isset($existing_opts_for_cod['cod_fee']['allowed_services']) && is_array($existing_opts_for_cod['cod_fee']['allowed_services']))
                            ? $existing_opts_for_cod['cod_fee']['allowed_services']
                            : array();
                        if (isset($post_options['cod_fee']['allowed_services']) && is_array($post_options['cod_fee']['allowed_services'])) {
                            $normalized_allowed = $existing_allowed;
                            foreach ($post_options['cod_fee']['allowed_services'] as $srv_id => $srv_cod) {
                                $clean_id = sanitize_key($srv_id);
                                if ($clean_id !== '') {
                                    $normalized_allowed[$clean_id] = ((string) $srv_cod === '1') ? '1' : '0';
                                }
                            }
                            $post_options['cod_fee']['allowed_services'] = $normalized_allowed;
                        } elseif (!empty($existing_allowed)) {
                            $post_options['cod_fee']['allowed_services'] = $existing_allowed;
                        }
                        }
                    }
                    if (!empty($post_options['services_international'])) {
                        foreach ($post_options['services_international'] as $key => $service) {
                            if (!isset($service['enable'])) {
                                $post_options['services_international'][$key]['enable'] = '0';
                            }
                        }
                    }
                    if (!empty($post_options['services_instant'])) {
                        foreach ($post_options['services_instant'] as $key => $service) {
                            if (!isset($service['enable'])) {
                                $post_options['services_instant'][$key]['enable'] = '0';
                            }
                        }
                    }


                    if (isset($_POST['deaktivasi']) && sanitize_key(wp_unslash($_POST['deaktivasi'])) === 'yes') {
                        // Preserve existing settings; only clear the license key.
                        $current_options = aw_shipping_options();
                        $current_options['license'] = '';

                        update_option($this->opt_license_key, '');
                        update_option($this->opt_setting_key, $current_options);

                        // No license remains — send the user to the setup wizard.
                        // Redirect here (before any output) so it actually fires.
                        wp_safe_redirect(admin_url('index.php?page=aw-setup'));
                        exit;
                    }

                    $license = $post_options['license'] ?? '';
                    if ($license) {
                        $validation = aw_shipping_validate_license($post_options);
                        if (!$validation['success']) {
                            $error_update = true;
                            $error_message = $validation['message'];
                        } else {
                            update_option($this->opt_setting_key, $post_options);
                            update_option($this->opt_license_key, $validation['result']);
                        }
                    }
                    $validation = aw_shipping_validate_get_license();
                    if (is_array($validation) && aw_shipping_has_courier_limit() && !empty($post_options['courier']) && count($post_options['courier']) > 1) {
                        $error_update = true;
                        $error_message = aw_shipping_is_lite_license()
                            ? 'Paket Lite hanya bisa memilih 1 kurir. Silakan upgrade ke versi PRO untuk memilih lebih dari 1 kurir.'
                            : 'Free version hanya bisa memilih 1 kurir. Silakan upgrade ke versi PRO untuk memilih lebih dari 1 kurir.';

                        $post_options['courier'] = array_slice($post_options['courier'], 0, 1);
                        // Validate and sanitize the options before saving
                        $post_options = $this->validate_and_sanitize_options($post_options);

                        $current_options = aw_shipping_options();
                        $post_options = array_merge($current_options, $post_options);
                        update_option($this->opt_setting_key, $post_options);
                    }

                    if (!$error_update) {
                        // Validate and sanitize the options before saving
                        $post_options = $this->validate_and_sanitize_options($post_options);

                        // Kurir Instan needs the real store pin: the default map position
                        // (Monas) would quote every instant pickup from Jakarta Pusat.
                        if (($post_options['instant_enable'] ?? '') === 'yes') {
                            $stored_options = aw_shipping_options();
                            $pin_lat = array_key_exists('position_latitude', $post_options) ? $post_options['position_latitude'] : ($stored_options['position_latitude'] ?? '');
                            $pin_lng = array_key_exists('position_longitude', $post_options) ? $post_options['position_longitude'] : ($stored_options['position_longitude'] ?? '');
                            if (aw_shipping_is_default_origin_pin($pin_lat, $pin_lng)) {
                                $post_options['instant_enable'] = 'no';
                                $instant_pin_blocked = true;
                            }
                        }

                        // Whether THIS submit actually carried the legacy-checkout toggle
                        // (captured before the merge below re-introduces the stored key).
                        $submitted_force_legacy = array_key_exists('force_legacy_checkout', $post_options);

                        // Enforce free version restrictions for checkout customization settings
                        if (aw_shipping_is_free_license()) {
                            // Force flat display mode for free users (lite can change display mode)
                            $post_options['display_mode'] = 'flat';
                            // Keep other checkout settings at their defaults for free users
                            $post_options['enable_province_filter'] = 'no';
                            $post_options['enable_city_popup'] = 'yes';
                            $post_options['city_popup_search_position'] = 'top';
                            $post_options['enable_total_weight'] = 'yes';
                        }

                        $current_options = aw_shipping_options();
                        $post_options = array_merge($current_options, $post_options);
                        update_option($this->opt_setting_key, $post_options);

                        // Reconcile Checkout/Cart pages to the requested classic/blocks state
                        // only when the "Paksa Checkout Klasik" toggle was part of this submit
                        // (Customize Checkout > Sederhanakan Field Checkout). Idempotent.
                        if ($submitted_force_legacy) {
                            aw_shipping_swap_checkout_pages(($post_options['force_legacy_checkout'] ?? 'no') === 'yes');
                        }

                        // Auto-enable WooCommerce COD gateway when COD fee is enabled and Everpro Integration is active
                        $cod_fee_settings = $post_options['cod_fee'] ?? [];
                        if (aw_shipping_is_everpro_integration_active() && isset($cod_fee_settings['enabled']) && $cod_fee_settings['enabled'] === 'yes') {
                            $cod_gateway = get_option('woocommerce_cod_settings', []);
                            if (($cod_gateway['enabled'] ?? 'no') !== 'yes') {
                                $cod_gateway['enabled'] = 'yes';
                                if (empty($cod_gateway['title'])) {
                                    $cod_gateway['title'] = 'Cash on Delivery (COD)';
                                }
                                if (!isset($cod_gateway['description'])) {
                                    $cod_gateway['description'] = 'Bayar saat barang diterima.';
                                }
                                update_option('woocommerce_cod_settings', $cod_gateway);
                            }
                        }

                        $success_update = true;
                        $success_message = 'Pengaturan berhasil disimpan.';
                    }
                } elseif ($post_action === 'save_awb_config') {
                    // Handle AWB config save for fulfillment tab
                    $settings = get_option($this->opt_setting_key, array());

                    // Get AWB data from POST
                    $awb = isset($_POST['awb']) && is_array($_POST['awb']) ? wp_unslash($_POST['awb']) : array();

                    // Sanitize AWB settings (shipper info only)
                    $awb_settings = array(
                        'shipper' => array(
                            'name' => sanitize_text_field($awb['shipper']['name'] ?? ''),
                            'phone' => sanitize_text_field($awb['shipper']['phone'] ?? ''),
                            'email' => sanitize_email($awb['shipper']['email'] ?? ''),
                            'address' => sanitize_textarea_field($awb['shipper']['address'] ?? ''),
                            'province' => sanitize_text_field($awb['shipper']['province'] ?? ''),
                            'city' => sanitize_text_field($awb['shipper']['city'] ?? ''),
                            'postcode' => sanitize_text_field($awb['shipper']['postcode'] ?? ''),
                        ),
                    );

                    // Update settings
                    $settings['awb'] = $awb_settings;

                    // Save to database
                    update_option($this->opt_setting_key, $settings);

                    $success_update = true;
                    $success_message = 'Pengaturan berhasil disimpan.';
                }
            }

            $tab = (!empty($_GET['tab']) ? $_GET['tab'] : 'general');
            $plugin_data = get_plugin_data(aw_shipping_plugin_file());
            $data = aw_shipping_options();
            $license_code = aw_shipping_validate_get_license();
            ?>
            <div id="agenwebsite_shipping-settings" class="wrap woocommerce">

                <?php if ($success_update) : ?>
                    <div id="setting-error-settings_updated" class="updated settings-error notice is-dismissible">
                        <p><strong><?php echo $success_message; ?></strong></p>
                        <button type="button" class="notice-dismiss"><span
                                    class="screen-reader-text">Dismiss this notice.</span></button>
                    </div>
                <?php endif; ?>

                <?php if ($error_update) : ?>
                    <div id="setting-error-settings_updated" class="notice notice-error is-dismissible">
                        <p><strong><?php echo $error_message; ?></strong></p>
                        <button type="button" class="notice-dismiss"><span
                                    class="screen-reader-text">Dismiss this notice.</span></button>
                    </div>
                <?php endif; ?>

                <?php if ($instant_pin_blocked) : ?>
                    <div class="notice notice-error">
                        <p><strong><?php esc_html_e('Kurir Instan belum diaktifkan.', 'agenwebsite-shipping'); ?></strong>
                            <?php esc_html_e('Titik lokasi toko masih di posisi bawaan plugin (Monas, Jakarta Pusat), jadi ongkir kurir instan akan dihitung dari lokasi yang salah. Tandai lokasi toko Anda di Peta Interaktif (tab Kurir Instan, bagian Konfigurasi Peta), lalu centang Aktifkan Kurir Instan dan simpan lagi. Pengaturan lain sudah tersimpan.', 'agenwebsite-shipping'); ?></p>
                    </div>
                <?php elseif (($data['instant_enable'] ?? 'no') === 'yes' && aw_shipping_is_default_origin_pin($data['position_latitude'] ?? '', $data['position_longitude'] ?? '')) : ?>
                    <div class="notice notice-warning">
                        <p><strong><?php esc_html_e('Kurir Instan tidak tampil di checkout.', 'agenwebsite-shipping'); ?></strong>
                            <?php esc_html_e('Titik lokasi toko masih di posisi bawaan plugin (Monas, Jakarta Pusat). Tandai lokasi toko Anda di Peta Interaktif (tab Kurir Instan, bagian Konfigurasi Peta) lalu simpan, agar ongkir kurir instan dihitung dari lokasi toko yang benar.', 'agenwebsite-shipping'); ?></p>
                    </div>
                <?php endif; ?>

                <?php
                // Check if WooCommerce checkout is using blocks
                $is_using_blocks_checkout = false;
                if (function_exists('wc_get_page_id') && function_exists('has_block')) {
                    $checkout_page_id = wc_get_page_id('checkout');
                    if ($checkout_page_id > 0) {
                        $checkout_page = get_post($checkout_page_id);
                        if ($checkout_page && has_block('woocommerce/checkout', $checkout_page)) {
                            $is_using_blocks_checkout = true;
                        }
                    }
                }

                // Only show blocks notice if checkout is using blocks and force_legacy not already enabled.
                // Stored as 'yes'/'no'; tolerate legacy boolean storage from older installs.
                $aw_settings_blocks = get_option('aw_shipping_settings', array());
                $flc_stored = $aw_settings_blocks['force_legacy_checkout'] ?? 'no';
                $force_legacy_enabled = ($flc_stored === 'yes' || $flc_stored === true);

                if ($is_using_blocks_checkout && !$force_legacy_enabled) :
                    // Check for WooCommerce Blocks Integration plugin
                    if (!function_exists('is_plugin_active')) {
                        include_once(ABSPATH . 'wp-admin/includes/plugin.php');
                    }

                    $blocks_plugin_path = 'agenwebsite-shipping-blocks/agenwebsite-shipping-blocks.php';
                    $blocks_plugin_file = WP_PLUGIN_DIR . '/' . $blocks_plugin_path;
                    $blocks_plugin_active = is_plugin_active($blocks_plugin_path);

                    if (!$blocks_plugin_active) :
                        $blocks_plugin_exists = file_exists(WP_PLUGIN_DIR . '/' . $blocks_plugin_path);
                    ?>
                        <div class="notice notice-warning" id="aw-blocks-checkout-notice">
                            <p>
                                <strong><?php _e('Halaman checkout Anda menggunakan WooCommerce Blocks', 'agenwebsite-shipping'); ?></strong>
                            </p>
                            <p>
                                <?php _e('Anda dapat menggunakan checkout klasik (shortcode) atau tetap menggunakan WooCommerce Blocks dengan menginstal plugin integrasi.', 'agenwebsite-shipping'); ?>
                            </p>
                            <p style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                <button type="button" id="aw-switch-legacy-checkout" class="button button-primary">
                                    <?php _e('Switch ke Checkout Klasik', 'agenwebsite-shipping'); ?>
                                </button>
                                <span style="color: #50575e; font-size: 13px;"><?php _e('atau', 'agenwebsite-shipping'); ?></span>
                                <?php if ($blocks_plugin_exists) : ?>
                                    <a href="<?php echo wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . urlencode($blocks_plugin_path)), 'activate-plugin_' . $blocks_plugin_path); ?>" class="button button-secondary">
                                        <?php _e('Aktifkan Plugin WooCommerce Blocks Integration', 'agenwebsite-shipping'); ?>
                                    </a>
                                <?php else : ?>
                                    <a href="https://www.agenwebsite.com/account/downloads/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=blocks-integration" target="_blank" class="button button-secondary">
                                        <?php _e('Download Plugin WooCommerce Blocks Integration', 'agenwebsite-shipping'); ?>
                                    </a>
                                <?php endif; ?>
                            </p>
                        </div>
                        <script type="text/javascript">
                        jQuery(function($) {
                            $('#aw-switch-legacy-checkout').on('click', function() {
                                var $btn = $(this);
                                $btn.prop('disabled', true).text('<?php _e('Mengubah...', 'agenwebsite-shipping'); ?>');
                                $.ajax({
                                    url: ajaxurl,
                                    type: 'POST',
                                    data: {
                                        action: 'agenwebsite_shipping_toggle_feature',
                                        feature: 'force_legacy_checkout',
                                        enabled: 1,
                                        nonce: '<?php echo wp_create_nonce('aw_diagnostic_nonce'); ?>'
                                    },
                                    success: function(response) {
                                        if (response.success) {
                                            $('#aw-blocks-checkout-notice')
                                                .removeClass('notice-warning')
                                                .addClass('notice-success')
                                                .html('<p><strong>' + response.data.message + '</strong> Halaman akan dimuat ulang...</p>');
                                            setTimeout(function() { location.reload(); }, 1500);
                                        } else {
                                            $btn.prop('disabled', false).text('<?php _e('Switch ke Checkout Klasik', 'agenwebsite-shipping'); ?>');
                                            alert(response.data.message || 'Terjadi kesalahan');
                                        }
                                    },
                                    error: function() {
                                        $btn.prop('disabled', false).text('<?php _e('Switch ke Checkout Klasik', 'agenwebsite-shipping'); ?>');
                                        alert('Terjadi kesalahan saat menghubungi server');
                                    }
                                });
                            });
                        });
                        </script>
                    <?php endif;
                endif; ?>

                <div class="agenwebsite-head">
                    <div class="description">
                        <h1>AgenWebsite Shipping
                            <small><code>version <?php echo $plugin_data['Version']; ?></code></small></h1>
                        <p><?php echo $plugin_data['Description']; ?></p>
                    </div>

                    <div class="logo">
                        <a href="https://www.agenwebsite.com/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping" target="_blank">
                            <img alt="AgenWebsite" id="logo"
                                 src="<?php echo aw_shipping_plugin_url(); ?>/assets/images/logo.png"></a>
                    </div>
            

                    <?php if (!empty($license_code)) : ?>
                        <div id="agenwebsite-status" class="aw-status-box" style="display:block;">
                            <div class="aw-status-header">
                                <span class="aw-status-title">Status Produk AgenWebsite</span>
                                <button type="button" class="aw-status-toggle" id="aw-status-toggle" title="Hide/Show Status">
                                    <span class="dashicons dashicons-arrow-up-alt2" id="aw-status-toggle-icon"></span>
                                </button>
                            </div>
                            <div class="aw-status-body" id="wc_agenwebsite_status">
                                <div class="load_status">
                                    <span>Menghubungkan ke AgenWebsite ...</span>
                                </div>
                            </div>
                            <div class="aw-status-foot aw-modification-compact">
                                <div class="modification-inline">
                                    <span class="mod-text">Butuh modifikasi ecommerce, pembuatan fitur baru, atau custom shipping? Tim developer kami siap membantu wujudkan kebutuhan toko online Anda!</span>
                                    <a href="https://support.agenwebsite.com/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=settings-consult" target="_blank" class="mod-link">Konsultasi Sekarang →</a>
                                </div>
                            </div>
                        </div>

                        <script type="text/javascript">
                            jQuery(function ($) {
                                license_check_status();
                            });
                        </script>
                    <?php endif; ?>
                </div>

                <?php
                if (empty($license_code)) :
                    wp_safe_redirect(admin_url('index.php?page=aw-setup'));
                else:
                    ?>
                    <?php
                    $main_section = 'settings'; // Default
                    if ($tab == 'diagnostic') {
                        $main_section = 'diagnostic';
                    } elseif ($tab == 'fulfillment' || $tab == 'fulfillment_general' || $tab == 'fulfillment_deduction' || $tab == 'fulfillment_logs' || $tab == 'fulfillment_shipper' || $tab == 'fulfillment_callback' || $tab == 'fulfillment_packing_slip' || $tab == 'claims') {
                        $main_section = 'fulfillment';
                    } elseif ($tab == 'cross_sell') {
                        $main_section = 'cross_sell';
                    } elseif ($tab == 'license') {
                        $main_section = 'license';
                    }
                    // Settings includes all shipping options
                    $settings_tabs = ['general', 'customize_checkout', 'international', 'instant', 'insurance', 'check_ongkir', 'tracking', 'cod_fee', 'language', 'custom_tarif', 'subsidi_ongkir', 'import'];
                    if (in_array($tab, $settings_tabs)) {
                        $main_section = 'settings';
                    }
                    // Fulfillment sub-tabs
                    $fulfillment_tabs = ['fulfillment', 'fulfillment_general', 'fulfillment_deduction', 'fulfillment_logs', 'fulfillment_shipper', 'fulfillment_callback', 'fulfillment_packing_slip', 'claims'];
                    if (in_array($tab, $fulfillment_tabs)) {
                        $main_section = 'fulfillment';
                    }
                    ?>

                    <?php
                    // Bundle-offer countdown. Renders only inside this plugin's own settings
                    // page (which is all this callback ever runs on) and only for licensed
                    // stores — the branch above redirects to the wizard otherwise. Guarded so
                    // the WordPress.org trunk cannot fatal if the class file is excluded.
                    if (class_exists('AWShipping_BundleOffer')) {
                        AWShipping_BundleOffer::instance()->render_banner();
                    }
                    // "Perpanjang": paid license expiring within 30 days or just lapsed to
                    // Free/Lite (no HTTP during render). The trial promo yields to it.
                    if (class_exists('AWShipping_Renewal')) {
                        AWShipping_Renewal::instance()->render_notice();
                    }
                    // PRO trial: offer, countdown or "PRO aktif" (no HTTP during render).
                    if (class_exists('AWShipping_Pro_Trial')) {
                        AWShipping_Pro_Trial::instance()->render_banner();
                    }
                    // "Resi pertama" checklist: settings home + Generate Resi dashboard only
                    // (the class checks the tab, capability and dismissal; no HTTP).
                    if (class_exists('AWShipping_Activation')) {
                        AWShipping_Activation::instance()->render_panel();
                    }
                    ?>

                    <!-- Top Navigation Bar -->
                    <div class="aw-top-nav">
                        <a class="aw-top-nav-item <?php echo($main_section == 'settings' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>">
                            <span class="dashicons dashicons-admin-settings"></span>
                            Pengaturan
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'fulfillment' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'); ?>">
                            <span class="dashicons dashicons-store"></span>
                            Generate Resi
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'cross_sell' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=cross_sell'); ?>">
                            <span class="dashicons dashicons-plus-alt"></span>
                            Fitur Tambahan
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'diagnostic' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=diagnostic'); ?>">
                            <span class="dashicons dashicons-admin-tools"></span>
                            Diagnostic
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'license' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=license'); ?>">
                            <span class="dashicons dashicons-admin-network"></span>
                            Lisensi
                        </a>
                        <a class="aw-top-nav-item"
                           href="https://support.agenwebsite.com/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping" 
                           target="_blank">
                            <span class="dashicons dashicons-sos"></span>
                            Dukungan
                            <span class="dashicons dashicons-external" style="font-size: 12px; margin-left: 2px;"></span>
                        </a>
                    </div>

                    <div class="agenwebsite-shipping-settings">
                        <?php if ($main_section == 'settings') : ?>
                        <div class="aw-settings-container">
                            <!-- Left Sidebar Navigation -->
                            <div class="aw-sidebar">
                                <ul class="aw-sidebar-menu">
                                    <li class="<?php echo($tab == 'general' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-truck"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">DOMESTIC</span>
                                                <span class="aw-menu-desc">Konfigurasi pengiriman lokal</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'international' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=international'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-globe"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">INTERNATIONAL<?php if (aw_shipping_is_tab_restricted('international')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Opsi pengiriman global</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'instant' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=instant'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-bolt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">INSTANT<?php if (aw_shipping_is_tab_restricted('instant')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Pengiriman hari yang sama</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'insurance' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=insurance'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-shield-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">ASURANSI<?php if (aw_shipping_is_tab_restricted('insurance')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Lindungi pengiriman</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'check_ongkir' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=check_ongkir'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-calculator"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">CEK ONGKIR TAB<?php if (aw_shipping_is_tab_restricted('check_ongkir')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Kalkulator ongkir</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'tracking' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=tracking'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-map-marker-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">TRACKING<?php if (aw_shipping_is_tab_restricted('tracking')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Lacak paket</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'customize_checkout' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=customize_checkout'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-palette"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">CUSTOMIZE CHECKOUT<?php if (aw_shipping_is_tab_restricted('customize_checkout')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Tampilan checkout</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'cod_fee' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=cod_fee'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-money-bill-wave"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">PENGATURAN COD<?php if (aw_shipping_is_tab_restricted('cod_fee')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Layanan &amp; biaya COD</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'custom_tarif' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=custom_tarif'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-tag"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">TARIF CUSTOM<?php if (aw_shipping_is_tab_restricted('custom_tarif')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Tarif pengiriman kustom</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'subsidi_ongkir' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=subsidi_ongkir'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-money-bill-wave"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">SUBSIDI ONGKIR<?php if (aw_shipping_is_tab_restricted('subsidi_ongkir')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Diskon ongkir regional</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'language' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=language'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-language"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">UBAH BAHASA</span>
                                                <span class="aw-menu-desc">Kustomisasi teks frontend</span>
                                            </div>
                                        </a>
                                    </li>
                                    <?php
                                    // Woongkir importer: listed only when another plugin's settings are
                                    // on file (one read-only wp_options query), or when it is open.
                                    if ($tab === 'import' || (class_exists('AWShipping_Importer') && AWShipping_Importer::instance()->has_sources())) :
                                        ?>
                                    <li class="<?php echo($tab == 'import' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=import'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-file-import"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">PINDAH PLUGIN</span>
                                                <span class="aw-menu-desc">Impor pengaturan Woongkir</span>
                                            </div>
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                            
                            <!-- Main Content Area -->
                            <div class="aw-content-area">
                                <?php
                                $is_tab_restricted = aw_shipping_is_tab_restricted($tab);
                                if ($tab === 'general') :
                                    $options = $this->get_general_options('general');
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'customize_checkout') :
                                    $options = $this->get_general_options('customize_checkout');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-customize-checkout.php';
                                elseif ($tab === 'instant') :
                                    $options = $this->get_general_options('instant');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'international') :
                                    $options = $this->get_general_options('international');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'insurance') :
                                    $options = $this->get_general_options('insurance');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'check_ongkir') :
                                    $options = $this->get_general_options('check_ongkir');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'tracking') :
                                    $options = $this->get_general_options('tracking');
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'cod_fee') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-cod-fee.php';
                                elseif ($tab === 'language') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-language.php';
                                elseif ($tab === 'custom_tarif') :
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-custom-tariff.php';
                                elseif ($tab === 'subsidi_ongkir') :
                                    $is_premium = true;
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-subsidi-ongkir.php';
                                elseif ($tab === 'import') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-import.php';
                                endif;
                                ?>
                            </div>
                        </div>
                        <?php elseif ($main_section === 'fulfillment') : ?>
                        <div class="aw-settings-container">
                            <!-- Left Sidebar Navigation for Fulfillment -->
                            <div class="aw-sidebar">
                                <ul class="aw-sidebar-menu">
                                    <li class="<?php echo($tab == 'fulfillment' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-tachometer-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">DASHBOARD</span>
                                                <span class="aw-menu-desc">Ringkasan & konfigurasi</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo(($tab == 'fulfillment_general' || $tab == 'fulfillment_callback') ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_general'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-sliders-h"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">PENGATURAN</span>
                                                <span class="aw-menu-desc">Kolom pesanan, tampilan &amp; callback</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'fulfillment_shipper' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_shipper'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-store"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">INFORMASI PENGIRIM</span>
                                                <span class="aw-menu-desc">Data pengirim</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'fulfillment_packing_slip' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_packing_slip'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-print"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">TEMPLATE RESI</span>
                                                <span class="aw-menu-desc">Desain & privasi packing slip</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'fulfillment_deduction' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_deduction'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-chart-line"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">RIWAYAT SALDO</span>
                                                <span class="aw-menu-desc">History saldo</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'fulfillment_logs' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_logs'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-file-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">LOG API</span>
                                                <span class="aw-menu-desc">Log API fulfillment</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'claims' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=claims'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-shield-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">KLAIM & KENDALA</span>
                                                <span class="aw-menu-desc">Klaim & kendala pengiriman</span>
                                            </div>
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <!-- Main Content Area -->
                            <div class="aw-content-area">
                                <?php
                                if ($tab === 'fulfillment') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment.php';
                                elseif ($tab === 'fulfillment_shipper') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-shipper.php';
                                elseif ($tab === 'fulfillment_packing_slip') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-packing-slip.php';
                                elseif ($tab === 'fulfillment_deduction') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-deduction.php';
                                elseif ($tab === 'fulfillment_logs') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-logs.php';
                                elseif ($tab === 'fulfillment_general' || $tab === 'fulfillment_callback') :
                                    $options = $this->get_general_options('fulfillment_general');
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                elseif ($tab === 'claims') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-claims.php';
                                endif;
                                ?>
                            </div>
                        </div>
                        <?php elseif ($main_section === 'cross_sell') : ?>
                            <?php
                            $cross_sell = new AWShipping_CrossSell();
                            $cross_sell->render();
                            ?>
                        <?php elseif ($main_section === 'license') : ?>
                            <?php require_once aw_shipping_plugin_path() . '/views/settings/settings-license.php'; ?>
                        <?php elseif ($tab === 'diagnostic') : ?>
                            <?php require_once aw_shipping_plugin_path() . '/views/settings/settings-diagnostic.php'; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- License Deactivation Confirmation Modal -->
            <div id="aw-license-deactivation-modal" class="aw-license-modal" style="display: none;">
                <div class="aw-modal-overlay"></div>
                <div class="aw-modal-container">
                    <div class="aw-modal-header">
                        <div class="aw-modal-icon">⚠️</div>
                        <h3>Konfirmasi Ubah Lisensi</h3>
                        <button type="button" class="aw-modal-close" id="aw-modal-close">
                            <span class="dashicons dashicons-no-alt"></span>
                        </button>
                    </div>

                    <div class="aw-modal-body">
                        <div class="aw-warning-content">
                            <p class="aw-warning-title">Apakah Anda yakin ingin menonaktifkan lisensi?</p>
                            <p class="aw-warning-description">
                                Tindakan ini akan menonaktifkan semua fitur premium AgenWebsite Shipping.
                                Plugin akan tetap terinstal namun hanya dapat digunakan dalam mode terbatas.
                            </p>

                            <div class="aw-reactivation-note">
                                <p><strong>Catatan:</strong> Anda dapat mengaktifkan kembali lisensi kapan saja dengan memasukkan kode lisensi yang sama.</p>
                            </div>
                        </div>
                    </div>

                    <div class="aw-modal-footer">
                        <button type="button" class="aw-button aw-button-secondary" id="aw-cancel-deactivation">
                            <span class="dashicons dashicons-arrow-left-alt"></span>
                            Batalkan
                        </button>
                        <button type="button" class="aw-button aw-button-danger" id="aw-confirm-deactivation">
                            <span class="dashicons dashicons-dismiss"></span>
                            Ya, Nonaktifkan Lisensi
                        </button>
                    </div>
                </div>
            </div>

            <!-- Display Mode PRO Feature Modal -->
            <div id="aw-display-mode-modal" class="aw-feature-modal" style="display: none;">
                <div class="aw-modal-overlay"></div>
                <div class="aw-modal-container">
                    <div class="aw-modal-icon">
                        <div class="aw-upgrade-popup-icon">⚠️</div>
                    </div>
                    <div class="aw-modal-body text-center">
                        <h3><?php esc_html_e('Fitur Premium Terbatas', 'agenwebsite-shipping'); ?></h3>
                        <p class="aw-modal-description">
                            <?php esc_html_e('Mode tampilan lanjutan hanya tersedia untuk lisensi PRO.', 'agenwebsite-shipping'); ?>
                        </p>
                        <p class="aw-modal-current-license">
                            <?php esc_html_e('Lisensi Anda saat ini:', 'agenwebsite-shipping'); ?>
                            <strong class="aw-license-badge-free">FREE</strong>
                        </p>

                        <div class="aw-modal-upgrade-box">
                            <div class="aw-upgrade-benefits">
                                <h4><?php esc_html_e('Upgrade ke PRO untuk mendapatkan:', 'agenwebsite-shipping'); ?></h4>
                                <ul>
                                    <li>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                        <?php esc_html_e('Mode tampilan berdasarkan kecepatan pengiriman', 'agenwebsite-shipping'); ?>
                                    </li>
                                    <li>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                        <?php esc_html_e('Mode tampilan berdasarkan kurir', 'agenwebsite-shipping'); ?>
                                    </li>
                                    <li>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                        <?php esc_html_e('Mode tampilan berdasarkan harga', 'agenwebsite-shipping'); ?>
                                    </li>
                                    <li>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                        <?php esc_html_e('Pengalaman checkout yang lebih optimal', 'agenwebsite-shipping'); ?>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div class="aw-modal-actions">
                            <button type="button" class="aw-button aw-button-primary aw-btn aw-btn-primary" onclick="window.open('https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=display-mode', '_blank')">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                                </svg>
                                <?php esc_html_e('Upgrade ke PRO', 'agenwebsite-shipping'); ?>
                            </button>
                            <button type="button" class="aw-button aw-button-secondary" id="aw-display-mode-cancel">
                                <?php esc_html_e('Tetap dengan Mode Sederhana', 'agenwebsite-shipping'); ?>
                            </button>
                        </div>

                        <p class="aw-modal-tip">
                            <?php esc_html_e('💡 Tips: Mode Daftar Sederhana tetap memberikan pengalaman checkout yang baik', 'agenwebsite-shipping'); ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <?php
        }

        /**
         * Get general options
         *
         * @access  public
         * @return  array   Options list
         * @since   1.0.0
         */
        function get_general_options($type = 'general')
        {
            $options = [];
            if ($type == 'general') {
                $origin = json_decode(file_get_contents(aw_shipping_plugin_path() . '/data/origins.json'), true);
                $origins = [];
                foreach ($origin as $key => $value) {
                    $origins[$value] = ucfirst($value);
                }

                $options = [
                    'basic_title' => [
                        'id' => 'basic_title',
                        'title' => 'Pengaturan Dasar',
                        'type' => 'title',
                        'description' => 'Konfigurasi fungsi kurir domestik dasar'
                    ],
                    'enable' => [
                        'id' => 'enable',
                        'title' => 'Aktifkan/Nonaktifkan',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan domestic courier service',
                        'default' => 'yes',
                    ],
                    'origin' => [
                        'id' => 'origin',
                        'title' => 'Kota Asal Pengiriman',
                        'type' => 'select',
                        'class' => 'wc-enhanced-select',
                        'options' => $origins,
                        'default' => 'jakarta',
                        'description' => 'Masukkan nama kota asal pengiriman untuk kurir domestik.',
                    ],
                    'zipcode' => [
                        'id' => 'zipcode',
                        'title' => 'Kode Pos Asal Pengiriman',
                        'type' => 'text',
                        'default' => '10110',
                        'description' => 'Masukkan kode pos asal pengiriman untuk kurir domestik.',
                    ],
                    'default_weight' => [
                        'id' => 'default_weight',
                        'title' => 'Berat Default (kg)',
                        'type' => 'number',
                        'default' => '1',
                        'step' => '0.1',
                        'min' => '0',
                        'description' => 'Berat default untuk produk yang tidak memiliki berat.',
                    ],
                    'courier' => [
                        'id' => 'courier',
                        'title' => 'Aktifkan Kurir',
                        'type' => 'courier',
                        'default' => 'jne',
                        'description' => ''
                    ],
                    'courier_service' => [
                        'id' => 'courier_service',
                        'title' => 'Layanan Kurir',
                        'type' => 'courier_service',
                    ],
                ];
            } elseif ($type == 'instant') {
                $options = [
                    // Basic Settings Section
                    'instant_basic_title' => [
                        'id' => 'instant_basic_title',
                        'title' => 'Pengaturan Dasar',
                        'type' => 'title',
                        'description' => 'Konfigurasi fungsi kurir instan dasar'
                    ],
                    'instant_enable' => [
                        'id' => 'instant_enable',
                        'title' => 'Aktifkan Kurir Instan',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan layanan kurir instan',
                        'default' => 'no',
                        'description' => 'Aktifkan fungsi kurir instan untuk toko Anda',
                    ],
                    'courier_instant' => [
                        'id' => 'courier_instant',
                        'title' => 'Pilih Kurir Instan',
                        'type' => 'courier_instant',
                        'default' => '',
                        'description' => 'Pilih layanan kurir instan yang ingin Anda tawarkan kepada pelanggan',
                    ],
                    'courier_instant_service' => [
                        'id' => 'courier_instant_service',
                        'title' => 'Layanan Kurir',
                        'type' => 'courier_instant_service',
                        'description' => 'Konfigurasi harga dan ketersediaan untuk setiap layanan kurir'
                    ],

                    // Maps Configuration Section
                    'instant_maps_title' => [
                        'id' => 'instant_maps_title',
                        'title' => 'Konfigurasi Peta',
                        'type' => 'title',
                        'description' => 'Konfigurasi integrasi peta open source untuk layanan lokasi dan pemilih titik'
                    ],
                    'maps_tile_provider' => [
                        'id' => 'maps_tile_provider',
                        'title' => 'Penyedia Tile Peta',
                        'type' => 'select',
                        'default' => 'openstreetmap',
                        'options' => [
                            'openstreetmap' => 'OpenStreetMap (Bawaan)',
                        ],
                        'description' => 'Pilih penyedia tile peta untuk tampilan visual'
                    ],
                    'instant_gps_popup_enable' => [
                        'id' => 'instant_gps_popup_enable',
                        'title' => 'Popup Lokasi GPS',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan tombol "Gunakan Lokasi Saya" (GPS) di popup checkout',
                        'default' => 'yes',
                        'description' => 'Pembeli dapat menandai lokasi otomatis lewat GPS perangkat saat memilih Lokasi Pengiriman Instan. Popup akan mencoba GPS otomatis saat dibuka, dengan tombol cadangan jika izin ditolak.',
                    ],
                    'position_latitude' => [
                        'id' => 'position_latitude',
                        'title' => 'Latitude Toko',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Koordinat latitude toko Anda (otomatis terisi saat menggunakan peta di bawah)',
                        'readonly' => true
                    ],
                    'position_longitude' => [
                        'id' => 'position_longitude',
                        'title' => 'Longitude Toko',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Koordinat longitude toko Anda (otomatis terisi saat menggunakan peta di bawah)',
                        'readonly' => true
                    ],
                    'google_maps' => [
                        'id' => 'google_maps',
                        'title' => 'Peta Interaktif',
                        'type' => 'google_maps',
                        'description' => 'Klik pada peta atau gunakan kotak pencarian untuk mengatur lokasi toko Anda. Ini akan otomatis memperbarui koordinat di atas. <br><small>📍 Didukung oleh OpenStreetMap - tidak perlu API key!</small>'
                    ],

                    // Appearance Section
                    'instant_appearance_title' => [
                        'id' => 'instant_appearance_title',
                        'title' => 'Tampilan',
                        'type' => 'title',
                        'description' => 'Sesuaikan tampilan popup pinpoint dan kolom lokasi di checkout'
                    ],
                    'instant_primary_color' => [
                        'id' => 'instant_primary_color',
                        'title' => 'Warna Utama',
                        'type' => 'color',
                        'default' => '#ff7f00',
                        'description' => 'Warna utama popup pinpoint — tombol, penanda lokasi (pin), dan semua aksen mengikuti warna ini.',
                    ],

                    // Operational Schedule Section
                    'instant_operational_days_title' => [
                        'id' => 'instant_operational_days_title',
                        'title' => 'Jadwal Operasional',
                        'type' => 'title',
                        'description' => 'Konfigurasi hari-hari dimana layanan kurir instan tersedia'
                    ],
                    'instant_operational_days' => [
                        'id' => 'instant_operational_days',
                        'title' => 'Hari Operasional Kurir Instan',
                        'type' => 'multiselect_days',
                        'default' => [0, 1, 2, 3, 4, 5, 6],
                        'description' => 'Pilih hari-hari dimana layanan kurir instan tersedia. Secara default semua hari aktif. Pada hari yang tidak dipilih, opsi pengiriman instan tidak akan ditampilkan di checkout.',
                    ],

                ];
            } elseif ($type == 'international') {
                $options = [
                    // Basic Settings Section
                    'international_basic_title' => [
                        'id' => 'international_basic_title',
                        'title' => 'Pengaturan Dasar',
                        'type' => 'title',
                        'description' => 'Konfigurasi fungsi kurir internasional dasar'
                    ],
                    'international_enable' => [
                        'id' => 'international_enable',
                        'title' => 'Aktifkan International Shipping',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan international shipping service',
                        'default' => 'no',
                    ],
                    'courier_international' => [
                        'id' => 'courier_international',
                        'title' => 'Aktifkan Kurir International',
                        'type' => 'courier_international',
                        'default' => '',
                        'description' => ''
                    ],
                    'courier_international_service' => [
                        'id' => 'courier_international_service',
                        'title' => 'Layanan Kurir',
                        'type' => 'courier_international_service',
                    ],
                    'currency_converter_enable' => [
                        'id' => 'currency_converter_enable',
                        'title' => 'Aktifkan Konverter Mata Uang',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan konverter mata uang untuk harga ongkir.',
                        'default' => 'no',
                        'description' => 'Aktifkan fitur ini untuk mengonversi harga ongkir ke mata uang yang Anda pilih.',
                    ],
                ];
            } elseif ($type == 'insurance') {
                $options = [
                    // Basic Settings Section
                    'insurance_basic_title' => [
                        'id' => 'insurance_basic_title',
                        'title' => 'Pengaturan Dasar',
                        'type' => 'title',
                        'description' => 'Konfigurasi fitur asuransi pengiriman'
                    ],
                    'insurance_enable' => [
                        'id' => 'insurance_enable',
                        'title' => 'Aktifkan Asuransi',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan fitur asuransi',
                        'default' => 'no',
                        'description' => 'Aktifkan opsi asuransi pengiriman di halaman checkout. Asuransi dihitung dari subtotal keranjang.',
                    ],
                    'insurance_force_selection' => [
                        'id' => 'insurance_force_selection',
                        'title' => 'Mode Asuransi',
                        'type' => 'select',
                        'default' => 'optional',
                        'options' => [
                            'optional' => 'Opsional - Pengguna dapat memilih',
                            'forced' => 'Wajib - Otomatis ditambahkan',
                        ],
                        'description' => 'Pilih apakah asuransi wajib atau opsional untuk pesanan.',
                    ],
                    'insurance_label' => [
                        'id' => 'insurance_label',
                        'title' => 'Label Asuransi',
                        'type' => 'text',
                        'default' => 'Asuransikan pesanan ini seharga {harga} ?',
                        'description' => 'Teks yang muncul di halaman checkout untuk pilihan asuransi. Gunakan <code>{harga}</code> untuk menampilkan harga asuransi.',
                    ],
                    'insurance_label_mandatory' => [
                        'id' => 'insurance_label_mandatory',
                        'title' => 'Label Asuransi Wajib',
                        'type' => 'text',
                        'default' => 'Pesanan ini diasuransikan seharga {harga}.',
                        'description' => 'Teks yang muncul di halaman checkout saat asuransi wajib. Gunakan <code>{harga}</code> untuk menampilkan harga asuransi.',
                    ],
                    'insurance_checkout_label' => [
                        'id' => 'insurance_checkout_label',
                        'title' => 'Label Asuransi di Checkout',
                        'type' => 'text',
                        'default' => 'Asuransi Pengiriman',
                        'description' => 'Label yang akan muncul untuk biaya asuransi di halaman checkout dan cart.',
                    ],
                    'insurance_formula' => [
                        'id' => 'insurance_formula',
                        'title' => 'Formula Asuransi',
                        'type' => 'text',
                        'default' => '0.05',
                        'description' => 'Persentase dari subtotal keranjang untuk menghitung asuransi. Misalnya, 0.05 = 5% dari subtotal.',
                    ],
                    'insurance_formula_plus' => [
                        'id' => 'insurance_formula_plus',
                        'title' => 'Penambahan Formula Asuransi',
                        'type' => 'text',
                        'default' => '5000',
                        'description' => 'Biaya tambahan tetap yang ditambahkan ke perhitungan asuransi. Rumus: (subtotal x formula) + penambahan.',
                    ]
                ];
            } elseif ($type == 'check_ongkir') {
                $options = [
                    // Basic Settings Section
                    'check_ongkir_basic_title' => [
                        'id' => 'check_ongkir_basic_title',
                        'title' => 'Pengaturan Dasar',
                        'type' => 'title',
                        'description' => 'Konfigurasi kalkulator cek ongkir di halaman produk'
                    ],
                    'check_ongkir_enable' => [
                        'id' => 'check_ongkir_enable',
                        'title' => 'Aktifkan Cek Ongkir',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan cek ongkir di halaman produk.',
                        'default' => 'yes',
                    ],
                    'check_ongkir_label' => [
                        'id' => 'check_ongkir_label',
                        'title' => 'Label Cek Ongkir',
                        'type' => 'text',
                        'default' => 'Cek Ongkir',
                        'description' => 'Teks ini akan muncul dihalaman produk yang memiliki cek ongkir.',
                    ]
                ];
            } else if ($type == 'tracking') {
                $options = [
                    // Email Settings Section
                    'tracking_email_title' => [
                        'id' => 'tracking_email_title',
                        'title' => 'Pengaturan Email Pengiriman',
                        'type' => 'title',
                        'description' => 'Konfigurasi email notifikasi yang dikirim ke pelanggan saat pesanan dikirim'
                    ],
                    'tracking_email_enabled' => [
                        'id' => 'tracking_email_enabled',
                        'title' => 'Aktifkan Email Pengiriman',
                        'type' => 'checkbox',
                        'label' => 'Kirim email notifikasi ke pelanggan saat pesanan dikirim',
                        'default' => 'yes',
                        'description' => 'Aktifkan untuk mengirim email otomatis kepada pelanggan ketika status pesanan berubah menjadi "Shipped" dan nomor resi telah dimasukkan.',
                    ],
                    'tracking_email_subject' => [
                        'id' => 'tracking_email_subject',
                        'title' => 'Subjek Email',
                        'type' => 'text',
                        'default' => 'Pesanan Anda #{order_number} telah dikirim',
                        'description' => 'Subjek email yang dikirim ke pelanggan. Gunakan <code>{order_number}</code> untuk nomor pesanan dan <code>{order_date}</code> untuk tanggal pesanan.',
                    ],
                    'tracking_email_heading' => [
                        'id' => 'tracking_email_heading',
                        'title' => 'Judul Email',
                        'type' => 'text',
                        'default' => 'Pesanan Anda telah dikirim',
                        'description' => 'Judul yang muncul di bagian atas email. Gunakan <code>{order_number}</code> untuk nomor pesanan dan <code>{order_date}</code> untuk tanggal pesanan.',
                    ],
                    'tracking_email_message' => [
                        'id' => 'tracking_email_message',
                        'title' => 'Pesan Email Pengiriman',
                        'type' => 'textarea',
                        'default' => 'Pesanan Anda dengan nomor <strong>#[order_number]</strong> telah kami kirimkan melalui <strong>[agenwebsite_tracking_title]</strong>.<br/>Nomor resi: <strong>[agenwebsite_tracking_number]</strong>',
                        'description' => 'Pesan yang akan ditampilkan di email notifikasi ketika status pesanan berubah menjadi "Shipped".<br/>Variabel yang tersedia:<br/><code>[order_number]</code> = Nomor pesanan<br/><code>[agenwebsite_tracking_title]</code> = Nama kurir<br/><code>[agenwebsite_tracking_number]</code> = Nomor resi',
                        'css' => 'width: 100%; height: 150px;',
                    ],
                    'tracking_email_additional_content' => [
                        'id' => 'tracking_email_additional_content',
                        'title' => 'Konten Tambahan Email',
                        'type' => 'textarea',
                        'default' => 'Terima kasih telah berbelanja di toko kami!',
                        'description' => 'Teks tambahan yang muncul di bagian bawah email setelah detail pesanan.',
                    ],
                    // Frontend Display Section
                    'tracking_frontend_title' => [
                        'id' => 'tracking_frontend_title',
                        'title' => 'Tampilan Frontend',
                        'type' => 'title',
                        'description' => 'Konfigurasi tampilan tracking di halaman my-account dan view order'
                    ],
                    'tracking_button' => [
                        'id' => 'tracking_button',
                        'title' => 'Button Tracking',
                        'type' => 'text',
                        'default' => 'Lacak Pesanan',
                        'description' => 'Masukkan button teks yang kamu inginkan untuk pelacakan nomor resi agenwebsite.',
                    ],
                    'tracking_message' => [
                        'id' => 'tracking_message',
                        'title' => 'Pesan Tracking',
                        'type' => 'textarea',
                        'default' => 'Pesanan Anda dikirimkan melalui: <strong>[agenwebsite_tracking_title]</strong> <br/>Nomor resi untuk pesanan Anda: <strong>[agenwebsite_tracking_number]</strong>',
                        'description' => 'Deskripsi ditampilkan di bagian my-account, view order, dan email ketika order complete <br/><code>[agenwebsite_tracking_title]</code> = Judul AgenWebsite Tracking<br/><code>[agenwebsite_tracking_number]</code> = Menampilkan kode agenwebsite tracking<br/>',
                    ],
                ];
            } elseif ($type == 'customize_checkout') {
                $is_pro = isset($validation['type']) && $validation['type'] === 'pro';
                $options = [
                    'customize_checkout_title' => [
                        'id' => 'customize_checkout_title',
                        'title' => 'Pengaturan Tampilan Checkout',
                        'type' => 'title',
                        'description' => 'Konfigurasi tampilan halaman checkout untuk pengalaman belanja yang lebih baik'
                    ],
                    'enable_province_filter' => [
                        'id' => 'enable_province_filter',
                        'title' => 'Aktifkan Filter Provinsi',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan field provinsi dan filter hasil berdasarkan provinsi (kecuali kota).',
                        'default' => 'no',
                        'description' => 'Ketika diaktifkan, field provinsi akan ditampilkan dan hasil pencarian akan difilter berdasarkan provinsi yang dipilih.',
                        'pro_only' => true,
                    ],
                    'enable_city_popup' => [
                        'id' => 'enable_city_popup',
                        'title' => 'Aktifkan Popup Pemilihan Kota',
                        'type' => 'checkbox',
                        'label' => 'Gunakan popup untuk pemilihan kota/kecamatan alih-alih dropdown select2.',
                        'default' => 'yes',
                        'description' => 'Ketika diaktifkan, pemilihan kota akan menggunakan popup dengan pencarian yang lebih user-friendly, terutama untuk mobile.',
                        'pro_only' => true,
                    ],
                    'enable_total_weight' => [
                        'id' => 'enable_total_weight',
                        'title' => 'Aktifkan Total Berat',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan total berat di halaman tabel checkout.',
                        'default' => 'yes',
                        'pro_only' => true,
                    ],
                    'city_popup_search_position' => [
                        'id' => 'city_popup_search_position',
                        'title' => 'Posisi Pencarian di Popup',
                        'type' => 'select',
                        'default' => 'top',
                        'options' => [
                            'top' => 'Di atas (dalam header)',
                            'bottom' => 'Di bawah (dalam body popup)',
                        ],
                        'description' => 'Pilih posisi kotak pencarian dalam popup pemilihan kota.',
                        'pro_only' => true,
                    ],
                    'checkout_colors_title' => [
                        'id' => 'checkout_colors_title',
                        'title' => 'Tampilan Metode Pengiriman',
                        'type' => 'title',
                        'description' => 'Atur cara daftar ongkir dikelompokkan dan diwarnai di halaman checkout. Empat warna di bawah cukup untuk seluruh komponen: warna lain (hover, latar terpilih, teks sekunder) dihitung otomatis agar kontrasnya tetap terbaca. Semua perubahan langsung terlihat di pratinjau.'
                    ],
                    'display_mode' => [
                        'id' => 'display_mode',
                        'title' => 'Mode Tampilan Ongkir',
                        'type' => 'select',
                        'default' => $is_pro ? 'by_speed' : 'flat',
                        'options' => [
                            'by_speed' => 'Urutkan berdasarkan Kecepatan Pengiriman' . (!$is_pro ? ' (PRO)' : ''),
                            'grouped' => 'Kelompokkan berdasarkan Kurir' . (!$is_pro ? ' (PRO)' : ''),
                            'by_price' => 'Urutkan berdasarkan Harga' . (!$is_pro ? ' (PRO)' : ''),
                            'flat' => 'Daftar Sederhana (Default)',
                        ],
                        'description' => !$is_pro
                            ? 'Pilih bagaimana opsi pengiriman ditampilkan di halaman checkout. <strong>Mode tampilan lanjutan (Kecepatan, Kurir, Harga) hanya tersedia untuk lisensi PRO.</strong> Lisensi FREE hanya dapat menggunakan mode Daftar Sederhana.'
                            : 'Pilih bagaimana opsi pengiriman ditampilkan di halaman checkout.',
                        'pro_only' => true,
                    ],
                    'checkout_accent_color' => [
                        'id' => 'checkout_accent_color',
                        'title' => 'Warna Aksen',
                        'type' => 'color',
                        'default' => '#015c80',
                        'description' => 'Dipakai untuk opsi terpilih, radio button, label "Termurah", dan indikator fokus keyboard.',
                        'pro_only' => true,
                    ],
                    'checkout_text_color' => [
                        'id' => 'checkout_text_color',
                        'title' => 'Warna Teks',
                        'type' => 'color',
                        'default' => '#1f2a37',
                        'description' => 'Warna nama layanan dan harga. Teks sekunder (estimasi, jumlah layanan) diturunkan dari warna ini.',
                        'pro_only' => true,
                    ],
                    'checkout_surface_color' => [
                        'id' => 'checkout_surface_color',
                        'title' => 'Warna Latar Kartu',
                        'type' => 'color',
                        'default' => '#ffffff',
                        'description' => 'Latar belakang kartu kurir dan baris layanan.',
                        'pro_only' => true,
                    ],
                    'checkout_border_color' => [
                        'id' => 'checkout_border_color',
                        'title' => 'Warna Garis Tepi',
                        'type' => 'color',
                        'default' => '#e4e9ef',
                        'description' => 'Garis tepi kartu dan pemisah antar bagian.',
                        'pro_only' => true,
                    ],
                    'checkout_corner_style' => [
                        'id' => 'checkout_corner_style',
                        'title' => 'Bentuk Sudut',
                        'type' => 'select',
                        'default' => 'rounded',
                        'options' => [
                            'rounded' => 'Membulat (14px)',
                            'soft' => 'Sedikit membulat (8px)',
                            'square' => 'Kotak (0px)',
                        ],
                        'description' => 'Satu nilai dipakai untuk semua kartu dan baris agar bentuknya konsisten.',
                        'pro_only' => true,
                    ],
                    'checkout_colors_preview' => [
                        'id' => 'checkout_colors_preview',
                        'title' => 'Pratinjau',
                        'type' => 'checkout_preview',
                    ],
                ];
            } elseif ($type == 'language') {
                $options = [
                    // Checkout & City Selection Section
                    'lang_checkout_title' => [
                        'id' => 'lang_checkout_title',
                        'title' => 'Checkout & Pemilihan Kota',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di halaman checkout dan pemilihan kota'
                    ],
                    'lang_city_label' => [
                        'id' => 'lang_city_label',
                        'title' => 'Label Kota',
                        'type' => 'text',
                        'default' => 'Kota / Kecamatan',
                        'description' => 'Label field kota saat filter provinsi diaktifkan.',
                    ],
                    'lang_city_label_full' => [
                        'id' => 'lang_city_label_full',
                        'title' => 'Label Kota (Lengkap)',
                        'type' => 'text',
                        'default' => 'Provinsi / Kota / Kecamatan',
                        'description' => 'Label field kota saat filter provinsi dinonaktifkan.',
                    ],
                    'lang_city_placeholder' => [
                        'id' => 'lang_city_placeholder',
                        'title' => 'Placeholder Kota',
                        'type' => 'text',
                        'default' => 'Klik untuk memilih kota/kecamatan',
                        'description' => 'Placeholder field kota saat filter provinsi diaktifkan.',
                    ],
                    'lang_city_placeholder_full' => [
                        'id' => 'lang_city_placeholder_full',
                        'title' => 'Placeholder Kota (Lengkap)',
                        'type' => 'text',
                        'default' => 'Klik untuk memilih provinsi/kota/kecamatan',
                        'description' => 'Placeholder field kota saat filter provinsi dinonaktifkan.',
                    ],
                    'lang_cart_city_label' => [
                        'id' => 'lang_cart_city_label',
                        'title' => 'Label Kota Tujuan (Cart)',
                        'type' => 'text',
                        'default' => 'Kota Tujuan',
                        'description' => 'Label field kota di halaman cart.',
                    ],
                    'lang_total_weight' => [
                        'id' => 'lang_total_weight',
                        'title' => 'Label Total Berat',
                        'type' => 'text',
                        'default' => 'Total weight',
                        'description' => 'Label untuk menampilkan total berat di checkout.',
                    ],

                    // City Popup Section
                    'lang_popup_title_section' => [
                        'id' => 'lang_popup_title_section',
                        'title' => 'Popup Pencarian Kota',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di popup pencarian kota'
                    ],
                    'lang_popup_title' => [
                        'id' => 'lang_popup_title',
                        'title' => 'Judul Popup',
                        'type' => 'text',
                        'default' => 'Pilih Lokasi',
                        'description' => 'Judul yang muncul di bagian atas popup.',
                    ],
                    'lang_popup_search' => [
                        'id' => 'lang_popup_search',
                        'title' => 'Placeholder Pencarian',
                        'type' => 'text',
                        'default' => 'Ketik nama kota atau kecamatan...',
                        'description' => 'Placeholder untuk input pencarian di popup.',
                    ],
                    'lang_popup_loading' => [
                        'id' => 'lang_popup_loading',
                        'title' => 'Pesan Loading',
                        'type' => 'text',
                        'default' => 'Mencari lokasi...',
                        'description' => 'Pesan yang muncul saat mencari lokasi.',
                    ],
                    'lang_popup_no_results' => [
                        'id' => 'lang_popup_no_results',
                        'title' => 'Pesan Tidak Ditemukan',
                        'type' => 'text',
                        'default' => 'Tidak ada hasil yang ditemukan. Coba dengan kata kunci lain.',
                        'description' => 'Pesan yang muncul jika pencarian tidak menemukan hasil.',
                    ],
                    'lang_popup_error' => [
                        'id' => 'lang_popup_error',
                        'title' => 'Pesan Error Popup',
                        'type' => 'text',
                        'default' => 'Terjadi kesalahan saat mencari lokasi. Silakan coba lagi.',
                        'description' => 'Pesan error saat pencarian lokasi gagal.',
                    ],

                    // Shipping Display Section
                    'lang_shipping_title_section' => [
                        'id' => 'lang_shipping_title_section',
                        'title' => 'Tampilan Pengiriman',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di opsi pengiriman'
                    ],
                    'lang_shipping_header' => [
                        'id' => 'lang_shipping_header',
                        'title' => 'Header Pengiriman',
                        'type' => 'text',
                        'default' => 'Pilih Metode Pengiriman',
                        'description' => 'Judul header untuk opsi pengiriman.',
                    ],
                    'lang_speed_instant' => [
                        'id' => 'lang_speed_instant',
                        'title' => 'Label Instan',
                        'type' => 'text',
                        'default' => 'Instan',
                        'description' => 'Label untuk grup kecepatan Instan.',
                    ],
                    'lang_speed_sameday' => [
                        'id' => 'lang_speed_sameday',
                        'title' => 'Label Same Day',
                        'type' => 'text',
                        'default' => 'Sameday',
                        'description' => 'Label untuk grup kecepatan Same Day.',
                    ],
                    'lang_speed_express' => [
                        'id' => 'lang_speed_express',
                        'title' => 'Label Express',
                        'type' => 'text',
                        'default' => 'Express',
                        'description' => 'Label untuk grup kecepatan Express.',
                    ],
                    'lang_speed_regular' => [
                        'id' => 'lang_speed_regular',
                        'title' => 'Label Regular',
                        'type' => 'text',
                        'default' => 'Regular',
                        'description' => 'Label untuk grup kecepatan Regular.',
                    ],
                    'lang_speed_kargo' => [
                        'id' => 'lang_speed_kargo',
                        'title' => 'Label Kargo',
                        'type' => 'text',
                        'default' => 'Kargo/Trucking',
                        'description' => 'Label untuk grup kecepatan Kargo.',
                    ],
                    'lang_price_cheap' => [
                        'id' => 'lang_price_cheap',
                        'title' => 'Label Harga Ekonomis',
                        'type' => 'text',
                        'default' => 'Ekonomis (< Rp10.000)',
                        'description' => 'Label untuk grup harga ekonomis.',
                    ],
                    'lang_price_standard' => [
                        'id' => 'lang_price_standard',
                        'title' => 'Label Harga Standar',
                        'type' => 'text',
                        'default' => 'Standar (Rp10.000 - Rp20.000)',
                        'description' => 'Label untuk grup harga standar.',
                    ],
                    'lang_price_priority' => [
                        'id' => 'lang_price_priority',
                        'title' => 'Label Harga Prioritas',
                        'type' => 'text',
                        'default' => 'Prioritas (> Rp20.000)',
                        'description' => 'Label untuk grup harga prioritas.',
                    ],
                    'lang_service_count' => [
                        'id' => 'lang_service_count',
                        'title' => 'Suffix Jumlah Layanan',
                        'type' => 'text',
                        'default' => 'layanan',
                        'description' => 'Suffix untuk menampilkan jumlah layanan (contoh: "3 layanan").',
                    ],
                    'lang_option_count' => [
                        'id' => 'lang_option_count',
                        'title' => 'Suffix Jumlah Opsi',
                        'type' => 'text',
                        'default' => 'opsi',
                        'description' => 'Suffix untuk menampilkan jumlah opsi (contoh: "5 opsi").',
                    ],
                    'lang_group_custom' => [
                        'id' => 'lang_group_custom',
                        'title' => 'Label Grup Custom Tarif',
                        'type' => 'text',
                        'default' => 'Kurir Toko',
                        'description' => 'Judul grup layanan Custom Tarif pada tampilan "Kelompokkan berdasarkan Kurir".',
                    ],
                    'lang_group_other' => [
                        'id' => 'lang_group_other',
                        'title' => 'Label Grup Lainnya',
                        'type' => 'text',
                        'default' => 'Lainnya',
                        'description' => 'Judul grup untuk layanan yang kurirnya tidak dikenali.',
                    ],
                    'lang_cheapest' => [
                        'id' => 'lang_cheapest',
                        'title' => 'Label Ongkir Termurah',
                        'type' => 'text',
                        'default' => 'Termurah',
                        'description' => 'Label kecil pada layanan dengan ongkir termurah di setiap grup.',
                    ],

                    // Insurance Section
                    'lang_insurance_title_section' => [
                        'id' => 'lang_insurance_title_section',
                        'title' => 'Asuransi',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di fitur asuransi'
                    ],
                    'lang_insurance_label' => [
                        'id' => 'lang_insurance_label',
                        'title' => 'Label Asuransi Pengiriman',
                        'type' => 'text',
                        'default' => 'Asuransi Pengiriman',
                        'description' => 'Label asuransi yang muncul di cart.',
                    ],
                    'lang_insurance_product' => [
                        'id' => 'lang_insurance_product',
                        'title' => 'Label Asuransi Produk',
                        'type' => 'text',
                        'default' => 'Asuransi Produk',
                        'description' => 'Label asuransi produk di order.',
                    ],
                    'lang_insurance_required' => [
                        'id' => 'lang_insurance_required',
                        'title' => 'Label Wajib',
                        'type' => 'text',
                        'default' => 'Wajib',
                        'description' => 'Label untuk tipe asuransi wajib.',
                    ],
                    'lang_insurance_optional' => [
                        'id' => 'lang_insurance_optional',
                        'title' => 'Label Opsional',
                        'type' => 'text',
                        'default' => 'Opsional',
                        'description' => 'Label untuk tipe asuransi opsional.',
                    ],
                    'lang_insurance_error' => [
                        'id' => 'lang_insurance_error',
                        'title' => 'Pesan Error Asuransi',
                        'type' => 'text',
                        'default' => 'Gagal memperbarui asuransi. Silakan coba lagi.',
                        'description' => 'Pesan error saat update asuransi gagal.',
                    ],

                    // Tracking Section
                    'lang_tracking_title_section' => [
                        'id' => 'lang_tracking_title_section',
                        'title' => 'Tracking',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di fitur tracking'
                    ],
                    'lang_tracking_button' => [
                        'id' => 'lang_tracking_button',
                        'title' => 'Tombol Lacak',
                        'type' => 'text',
                        'default' => 'Lacak Resi',
                        'description' => 'Teks tombol untuk melacak resi.',
                    ],
                    'lang_tracking_label' => [
                        'id' => 'lang_tracking_label',
                        'title' => 'Label Nomor Resi',
                        'type' => 'text',
                        'default' => 'Nomor Resi',
                        'description' => 'Label untuk input nomor resi.',
                    ],
                    'lang_tracking_error' => [
                        'id' => 'lang_tracking_error',
                        'title' => 'Pesan Error Tracking',
                        'type' => 'text',
                        'default' => 'Terjadi kesalahan silahkan coba kembali.',
                        'description' => 'Pesan error saat tracking gagal.',
                    ],

                    // Other Section
                    'lang_other_title_section' => [
                        'id' => 'lang_other_title_section',
                        'title' => 'Lainnya',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks lainnya'
                    ],
                    'lang_subsidy_label' => [
                        'id' => 'lang_subsidy_label',
                        'title' => 'Label Subsidi Ongkir',
                        'type' => 'text',
                        'default' => 'Subsidi Ongkir',
                        'description' => 'Label untuk subsidi ongkir di cart.',
                    ],
                    'lang_general_error' => [
                        'id' => 'lang_general_error',
                        'title' => 'Pesan Error Umum',
                        'type' => 'text',
                        'default' => 'Terjadi kesalahan. Silakan coba lagi.',
                        'description' => 'Pesan error umum yang ditampilkan ke pengguna.',
                    ],

                    // Email Template Section
                    'lang_email_title_section' => [
                        'id' => 'lang_email_title_section',
                        'title' => 'Email Template',
                        'type' => 'title',
                        'description' => 'Kustomisasi teks yang tampil di email pengiriman'
                    ],
                    'lang_email_greeting' => [
                        'id' => 'lang_email_greeting',
                        'title' => 'Salam Email',
                        'type' => 'text',
                        'default' => 'Halo %s,',
                        'description' => 'Salam pembuka email. Gunakan <code>%s</code> untuk nama pelanggan.',
                    ],
                    'lang_email_order_number' => [
                        'id' => 'lang_email_order_number',
                        'title' => 'Label Nomor Pesanan',
                        'type' => 'text',
                        'default' => 'Nomor Pesanan:',
                        'description' => 'Label untuk nomor pesanan di email.',
                    ],
                    'lang_email_order_date' => [
                        'id' => 'lang_email_order_date',
                        'title' => 'Label Tanggal Pesanan',
                        'type' => 'text',
                        'default' => 'Tanggal Pesanan:',
                        'description' => 'Label untuk tanggal pesanan di email.',
                    ],
                    'lang_email_courier' => [
                        'id' => 'lang_email_courier',
                        'title' => 'Label Kurir Pengiriman',
                        'type' => 'text',
                        'default' => 'Kurir Pengiriman:',
                        'description' => 'Label untuk kurir pengiriman di email.',
                    ],
                    'lang_email_tracking_number' => [
                        'id' => 'lang_email_tracking_number',
                        'title' => 'Label Nomor Resi Email',
                        'type' => 'text',
                        'default' => 'Nomor Resi:',
                        'description' => 'Label untuk nomor resi di email.',
                    ],
                    'lang_email_tracking_instruction' => [
                        'id' => 'lang_email_tracking_instruction',
                        'title' => 'Instruksi Pelacakan',
                        'type' => 'textarea',
                        'default' => 'Anda dapat melacak status pengiriman pesanan Anda kapan saja dengan mengklik tombol di atas atau menggunakan nomor resi yang telah kami berikan.',
                        'description' => 'Teks instruksi untuk pelacakan pesanan di email.',
                    ],
                    'lang_email_contact_message' => [
                        'id' => 'lang_email_contact_message',
                        'title' => 'Pesan Kontak',
                        'type' => 'textarea',
                        'default' => 'Jika Anda memiliki pertanyaan tentang pesanan Anda, silakan hubungi kami.',
                        'description' => 'Pesan untuk menghubungi toko di email.',
                    ],
                    'lang_email_shipping_details' => [
                        'id' => 'lang_email_shipping_details',
                        'title' => 'Header Detail Pengiriman',
                        'type' => 'text',
                        'default' => 'DETAIL PENGIRIMAN',
                        'description' => 'Header untuk bagian detail pengiriman (plain text email).',
                    ],
                    'lang_email_track_order' => [
                        'id' => 'lang_email_track_order',
                        'title' => 'Header Lacak Pesanan',
                        'type' => 'text',
                        'default' => 'LACAK PESANAN ANDA',
                        'description' => 'Header untuk bagian lacak pesanan (plain text email).',
                    ],
                    'lang_email_click_link' => [
                        'id' => 'lang_email_click_link',
                        'title' => 'Teks Klik Link',
                        'type' => 'text',
                        'default' => 'Klik link berikut untuk melacak pesanan Anda: %s',
                        'description' => 'Teks untuk klik link tracking (plain text email). Gunakan <code>%s</code> untuk URL.',
                    ],
                    'lang_email_order_details' => [
                        'id' => 'lang_email_order_details',
                        'title' => 'Header Detail Pesanan',
                        'type' => 'text',
                        'default' => 'DETAIL PESANAN',
                        'description' => 'Header untuk bagian detail pesanan (plain text email).',
                    ],
                ];
            } elseif ($type == 'fulfillment_general' || $type == 'callback') {
                $order_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [];
                $status_options = [];
                foreach ($order_statuses as $status_key => $status_label) {
                    $clean_key = str_replace('wc-', '', $status_key);
                    $status_options[$clean_key] = $status_label;
                }

                $options = [
                    // --- Order list display (moved from Diagnostic + fulfillment dashboard) ---
                    'fulfillment_display_title' => [
                        'id' => 'fulfillment_display_title',
                        'title' => 'Kolom & Tampilan Pesanan',
                        'type' => 'title',
                        'description' => 'Atur tampilan fitur Generate Resi pada daftar pesanan WooCommerce.',
                    ],
                    'enable_order_list_fulfillment' => [
                        'id' => 'enable_order_list_fulfillment',
                        'title' => 'Tombol Fulfillment di List Order',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan kolom "Pengiriman" dan tombol "Create AWB" pada halaman daftar pesanan WooCommerce.',
                        'default' => 'yes',
                        'description' => 'Nonaktifkan jika Anda tidak ingin menampilkan kolom dan tombol fulfillment di daftar pesanan.',
                    ],
                    'fulfillment_show_tracking_snapshot' => [
                        'id' => 'fulfillment_show_tracking_snapshot',
                        'title' => 'Info Pelacakan di Kolom Pengiriman',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan status pengiriman (badge), waktu update, dan pesan kurir terakhir di bawah nomor resi.',
                        'default' => 'yes',
                        'description' => 'Nonaktifkan untuk merapikan tampilan kolom Pengiriman pada daftar pesanan.',
                    ],
                    'fulfillment_eligible_title' => [
                        'id' => 'fulfillment_eligible_title',
                        'title' => 'Syarat Generate Resi',
                        'type' => 'title',
                        'description' => 'Tentukan status pesanan WooCommerce yang boleh dibuatkan resi.',
                    ],
                    'fulfillment_eligible_statuses' => [
                        'id' => 'fulfillment_eligible_statuses',
                        'title' => 'Status Pesanan yang Diizinkan',
                        'type' => 'checkbox_list',
                        'options' => aw_shipping_generate_resi_status_options(),
                        'default' => ['processing', 'on-hold'],
                        'description' => 'Tombol Generate Resi hanya muncul untuk pesanan dengan status yang dicentang, termasuk di Pengiriman Massal. Jika tidak ada yang dicentang, tombol disembunyikan di semua pesanan. Berlaku juga untuk integrasi Everpro.',
                    ],
                    'callback_awb_title' => [
                        'id' => 'callback_awb_title',
                        'title' => 'Callback Resi (AWB)',
                        'type' => 'title',
                        'description' => 'Pengaturan saat resi/AWB diterima dari API.',
                    ],
                    'callback_awb_success_status' => [
                        'id' => 'callback_awb_success_status',
                        'title' => 'Status Order Setelah Resi Diterima',
                        'type' => 'select',
                        'options' => $status_options,
                        'default' => 'shipped',
                        'description' => 'Status pesanan yang akan diset setelah resi (AWB) berhasil diterima melalui callback.',
                    ],
                    'tracking_refresh_title' => [
                        'id' => 'tracking_refresh_title',
                        'title' => 'Auto-Refresh Tracking (Per Jam)',
                        'type' => 'title',
                        'description' => 'Perbarui status resi dari kurir secara otomatis setiap jam untuk pesanan yang sudah dikirim.',
                    ],
                    'enable_tracking_auto_refresh' => [
                        'id' => 'enable_tracking_auto_refresh',
                        'title' => 'Aktifkan Auto-Refresh',
                        'type' => 'checkbox',
                        'label' => 'Ambil status & update terakhir dari kurir setiap jam, tampilkan di kolom Resi',
                        'default' => 'yes',
                        'description' => 'Jika diaktifkan, plugin memeriksa status pengiriman setiap jam dan menyimpan status, pesan terakhir, serta waktu update untuk ditampilkan di daftar pesanan. Status DELIVERED/COMPLETED akan otomatis menyelesaikan pesanan sesuai pengaturan di bawah.',
                    ],
                    'tracking_refresh_status' => [
                        'id' => 'tracking_refresh_status',
                        'title' => 'Status Eksekusi',
                        'type' => 'custom',
                        'path' => aw_shipping_plugin_path() . '/views/settings/partials/tracking-cron-status.php',
                    ],
                    'callback_delivered_title' => [
                        'id' => 'callback_delivered_title',
                        'title' => 'Tracking Status - Selesai',
                        'type' => 'title',
                        'description' => 'Pengaturan saat tracking menunjukkan paket telah diterima (DELIVERED/COMPLETED).',
                    ],
                    'callback_auto_complete_on_delivered' => [
                        'id' => 'callback_auto_complete_on_delivered',
                        'title' => 'Auto-Complete Pesanan',
                        'type' => 'checkbox',
                        'label' => 'Otomatis ubah status pesanan saat tracking menunjukkan paket diterima',
                        'default' => 'yes',
                        'description' => 'Jika diaktifkan, pesanan akan otomatis berubah status saat API mengirimkan callback bahwa paket sudah diterima (DELIVERED/COMPLETED).',
                    ],
                    'callback_delivered_order_status' => [
                        'id' => 'callback_delivered_order_status',
                        'title' => 'Status Order Setelah Diterima',
                        'type' => 'select',
                        'options' => $status_options,
                        'default' => 'completed',
                        'description' => 'Status pesanan yang akan diset saat paket sudah diterima.',
                    ],
                    'callback_failure_title' => [
                        'id' => 'callback_failure_title',
                        'title' => 'Callback Gagal',
                        'type' => 'title',
                        'description' => 'Pengaturan saat pembuatan resi gagal.',
                    ],
                    'callback_failure_revert_status' => [
                        'id' => 'callback_failure_revert_status',
                        'title' => 'Kembalikan Status Order ke',
                        'type' => 'select',
                        'options' => array_merge(['' => 'Tidak diubah (tetap di status saat ini)'], $status_options),
                        'default' => '',
                        'description' => 'Status pesanan yang akan diset jika pembuatan resi gagal. Kosongkan untuk tidak mengubah status. Meta data fulfillment akan dihapus agar bisa di-retry.',
                    ],
                ];
            }
            return $options;
        }

        /**
         * Validate and sanitize options before saving
         *
         * @access  private
         * @param array $options The options to validate
         * @return  array Validated and sanitized options
         * @since   2.1.6
         */
        private function validate_and_sanitize_options($options)
        {
            if (isset($options['zipcode'])) {
                $options['zipcode'] = aw_shipping_sanitize_zipcode($options['zipcode']);
            }

            // Sanitize text fields
            if (isset($options['position_latitude'])) {
                $options['position_latitude'] = sanitize_text_field($options['position_latitude']);
            }

            if (isset($options['position_longitude'])) {
                $options['position_longitude'] = sanitize_text_field($options['position_longitude']);
            }

            // Validate color fields — accept "#rrggbb", "rrggbb", "#rgb", "rgb";
            // normalize to lowercase "#rrggbb" (darken_color() expects 6 digits)
            if (isset($options['instant_primary_color'])) {
                $color = ltrim(trim(sanitize_text_field($options['instant_primary_color'])), '#');
                if (preg_match('/^[0-9a-fA-F]{3}$/', $color)) {
                    $color = $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2];
                }
                $options['instant_primary_color'] = preg_match('/^[0-9a-fA-F]{6}$/', $color)
                    ? '#' . strtolower($color)
                    : '#ff7f00';
            }

            // Checkout palette (Customize Checkout > Warna Metode Pengiriman).
            // Same normalization as above, falling back to the shipped default so
            // a cleared field can never render an unstyled checkout.
            $checkout_color_defaults = aw_shipping_checkout_color_defaults();
            foreach (['checkout_accent_color', 'checkout_text_color', 'checkout_surface_color', 'checkout_border_color'] as $field) {
                if (isset($options[$field])) {
                    $options[$field] = aw_shipping_sanitize_hex(
                        sanitize_text_field($options[$field]),
                        $checkout_color_defaults[$field]
                    );
                }
            }

            // Validate select options
            $select_validations = [
                'maps_tile_provider' => ['openstreetmap', 'cartodb', 'stamen'],
                'checkout_corner_style' => ['rounded', 'soft', 'square'],
            ];

            foreach ($select_validations as $field => $valid_values) {
                if (isset($options[$field]) && !in_array($options[$field], $valid_values)) {
                    $options[$field] = $valid_values[0]; // Set to first valid value
                }
            }

            // Validate checkboxes
            $checkbox_fields = [
                'instant_enable',
                'instant_gps_popup_enable',
                'fulfillment_show_tracking_snapshot',
                'enable_order_list_fulfillment',
                // Simple-checkout toggles (Customize Checkout tab)
                'force_legacy_checkout',
                'hide_billing_last_name',
                'hide_billing_company',
                'hide_billing_address_2',
                'hide_billing_email',
                'hide_order_comments',
            ];
            foreach ($checkbox_fields as $field) {
                if (isset($options[$field])) {
                    $options[$field] = in_array($options[$field], ['yes', 'no']) ? $options[$field] : 'no';
                }
            }

            // Generate Resi eligible statuses: only real, shippable statuses survive.
            // The hidden "" input posts a string when nothing is ticked, which is
            // stored as an explicit empty list (button hidden everywhere).
            if (isset($options['fulfillment_eligible_statuses'])) {
                $allowed = array_keys(aw_shipping_generate_resi_status_options());
                $options['fulfillment_eligible_statuses'] = is_array($options['fulfillment_eligible_statuses'])
                    ? array_values(array_intersect(array_map('sanitize_key', $options['fulfillment_eligible_statuses']), $allowed))
                    : [];
            }

            // Sanitize packing-slip (Template Resi) settings
            if (isset($options['packing_slip']) && is_array($options['packing_slip'])) {
                $ps = $options['packing_slip'];

                $template = isset($ps['template']) ? sanitize_key($ps['template']) : 'standard';
                if (!in_array($template, ['standard', 'compact', 'invoice'], true)) {
                    $template = 'standard';
                }

                $options['packing_slip'] = [
                    'template'   => $template,
                    'show_logo'  => (isset($ps['show_logo']) && $ps['show_logo'] === 'yes') ? 'yes' : 'no',
                    'store_logo' => isset($ps['store_logo']) ? esc_url_raw(trim($ps['store_logo'])) : '',
                    'store_text' => isset($ps['store_text']) ? sanitize_text_field($ps['store_text']) : '',
                    'mask_name'  => (isset($ps['mask_name']) && $ps['mask_name'] === 'yes') ? 'yes' : 'no',
                    'mask_phone' => (isset($ps['mask_phone']) && $ps['mask_phone'] === 'yes') ? 'yes' : 'no',
                    'code_type'  => (isset($ps['code_type']) && $ps['code_type'] === 'qrcode') ? 'qrcode' : 'barcode',
                ];
            }

            return $options;
        }

        /**
         * AJAX handler for toggling features
         *
         * @since 2.3.0
         */
        public function ajax_toggle_feature()
        {
            // Verify nonce
            if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'aw_diagnostic_nonce')) {
                wp_send_json_error(array('message' => 'Verifikasi keamanan gagal.'));
            }

            // Check capabilities
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => 'Anda tidak memiliki izin untuk melakukan aksi ini.'));
            }

            $feature = isset($_POST['feature']) ? sanitize_key($_POST['feature']) : '';
            $enabled = isset($_POST['enabled']) && $_POST['enabled'] == '1';

            // List of allowed features to toggle
            // Note: 'enable_order_list_fulfillment' moved to the Generate Resi > Pengaturan form.
            $allowed_features = array(
                'force_legacy_checkout',
            );

            if (!in_array($feature, $allowed_features)) {
                wp_send_json_error(array('message' => 'Fitur tidak valid.'));
            }

            // Get current settings
            $settings = get_option($this->opt_setting_key, array());

            // Update the feature setting (stored as 'yes'/'no' to match the settings form).
            $settings[$feature] = $enabled ? 'yes' : 'no';

            // Save settings
            update_option($this->opt_setting_key, $settings);

            $pages_info = '';
            if ($feature === 'force_legacy_checkout') {
                $pages_modified = aw_shipping_swap_checkout_pages($enabled);
                if (!empty($pages_modified)) {
                    $pages_info = ' Halaman ' . implode(' & ', $pages_modified) . ' telah diperbarui.';
                }
            }

            wp_send_json_success(array(
                'message' => ($enabled
                    ? 'Fitur berhasil diaktifkan.'
                    : 'Fitur berhasil dinonaktifkan.') . $pages_info,
                'enabled' => $enabled,
            ));
        }

        /**
         * Swap checkout/cart pages between Blocks and Legacy shortcode.
         *
         * Thin wrapper kept for backward compatibility — the implementation now lives
         * in the reusable aw_shipping_swap_checkout_pages() helper so activation and the
         * settings save flow can share it.
         *
         * @param bool $force_legacy True = switch to legacy shortcodes, False = switch back to blocks
         * @return array List of page names that were modified
         */
        private function swap_checkout_pages($force_legacy)
        {
            return aw_shipping_swap_checkout_pages($force_legacy);
        }
    }

    new AWShipping_Settings();

endif;