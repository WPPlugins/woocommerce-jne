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
                wp_enqueue_style('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/css/admin.css', array('woocommerce_admin_styles', 'wp-color-picker'), AW_SHIPPING_VERSION, 'all');
                wp_enqueue_script('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/js/admin.js', array('jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-color-picker'), AW_SHIPPING_VERSION, true);

                // Enqueue custom Kiriman (Fulfillment) styles
                // Default to 'general' when no tab specified (matches default tab in submenu_page_callback)
                $current_tab = isset($_GET['tab']) && !empty($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'general';
                $fulfillment_tabs = ['fulfillment', 'fulfillment_deduction', 'fulfillment_logs', 'fulfillment_shipper', 'fulfillment_callback'];
                if (in_array($current_tab, $fulfillment_tabs)) {
                    wp_enqueue_style('aw-shipping-kiriman', aw_shipping_plugin_url() . '/assets/css/fulfillment-settings.css', array(), AW_SHIPPING_VERSION, 'all');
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

            // Process save data
            if (isset($_POST['action'])) {
                if ($_POST['action'] == 'save') {
                    $post_options = $_POST['agenwebsite_shipping'] ?? array();
                    if (!empty($post_options['services'])) {
                        foreach ($post_options['services'] as $key => $service) {
                            if (!isset($service['enable'])) {
                                $post_options['services'][$key]['enable'] = '0';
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


                    if (isset($_POST['deaktivasi']) && $_POST['deaktivasi'] == 'yes') {
                        $post_options['license'] = '';

                        update_option($this->opt_license_key, '');
                        update_option($this->opt_setting_key, $post_options);

                        $success_update = true;
                        $success_message = 'Pengaturan berhasil disimpan.';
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
                    if (is_array($validation) && aw_shipping_has_courier_limit() && count($post_options['courier']) > 1) {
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

                        // Auto-enable WooCommerce COD gateway when COD fee is enabled
                        $cod_fee_settings = $post_options['cod_fee'] ?? [];
                        if (isset($cod_fee_settings['enabled']) && $cod_fee_settings['enabled'] === 'yes') {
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
                } elseif ($_POST['action'] == 'save_awb_config') {
                    // Handle AWB config save for fulfillment tab
                    $settings = get_option($this->opt_setting_key, array());

                    // Get AWB data from POST
                    $awb = isset($_POST['awb']) ? $_POST['awb'] : array();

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

                // Only show blocks notice if checkout is using blocks and force_legacy not already enabled
                $aw_settings_blocks = get_option('aw_shipping_settings', array());
                $force_legacy_enabled = !empty($aw_settings_blocks['force_legacy_checkout']);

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
                        <div id="agenwebsite-status" style="display:block;">
                            <table class="woocommerce_agenwebsite_status_table widefat is-large-screen"
                                    id="wc_agenwebsite_status" cellspacing="0">
                                <thead>
                                <tr>
                                    <th colspan="3">
                                        <div class="aw-status-header">
                                            <span class="aw-status-title">Status Produk AgenWebsite</span>
                                            <button type="button" class="aw-status-toggle" id="aw-status-toggle" title="Hide/Show Status">
                                                <span class="dashicons dashicons-arrow-up-alt2" id="aw-status-toggle-icon"></span>
                                            </button>
                                        </div>
                                    </th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td colspan="3" class="load_status">
                                        <span>Menghubungkan ke AgenWebsite ...</span>
                                    </td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <tr class="aw-modification-compact">
                                    <td colspan="3">
                                        <div class="modification-inline">
                                            <span class="mod-text">Butuh modifikasi ecommerce, pembuatan fitur baru, atau custom shipping? Tim developer kami siap membantu wujudkan kebutuhan toko online Anda!</span>
                                            <a href="https://support.agenwebsite.com/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=settings-consult" target="_blank" class="mod-link">Konsultasi Sekarang →</a>
                                        </div>
                                    </td>
                                </tr>
                                </tfoot>
                            </table>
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
                    } elseif ($tab == 'fulfillment' || $tab == 'fulfillment_deduction' || $tab == 'fulfillment_logs' || $tab == 'fulfillment_shipper' || $tab == 'fulfillment_callback') {
                        $main_section = 'fulfillment';
                    } elseif ($tab == 'cross_sell') {
                        $main_section = 'cross_sell';
                    }
                    // Settings includes all shipping options
                    $settings_tabs = ['general', 'customize_checkout', 'international', 'instant', 'insurance', 'check_ongkir', 'tracking', 'cod_fee', 'language', 'custom_tarif', 'subsidi_ongkir'];
                    if (in_array($tab, $settings_tabs)) {
                        $main_section = 'settings';
                    }
                    // Fulfillment sub-tabs
                    $fulfillment_tabs = ['fulfillment', 'fulfillment_deduction', 'fulfillment_logs', 'fulfillment_shipper', 'fulfillment_callback'];
                    if (in_array($tab, $fulfillment_tabs)) {
                        $main_section = 'fulfillment';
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
                                                <span class="aw-menu-title">BIAYA COD<?php if (aw_shipping_is_tab_restricted('cod_fee')) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Biaya tambahan COD</span>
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
                                elseif ($tab === 'license') :
                                    $options = $this->get_general_options('license');
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-license.php';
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
                                    <li class="<?php echo($tab == 'fulfillment_shipper' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_shipper'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-store"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">INFORMASI PENGIRIM</span>
                                                <span class="aw-menu-desc">Data pengirim</span>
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
                                    <li class="<?php echo($tab == 'fulfillment_callback' ? 'active' : ''); ?>">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=fulfillment_callback'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-exchange-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">CALLBACK</span>
                                                <span class="aw-menu-desc">Pengaturan callback & status</span>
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
                                elseif ($tab === 'fulfillment_deduction') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-deduction.php';
                                elseif ($tab === 'fulfillment_logs') :
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-fulfillment-logs.php';
                                elseif ($tab === 'fulfillment_callback') :
                                    $options = $this->get_general_options('callback');
                                    require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
                                endif;
                                ?>
                            </div>
                        </div>
                        <?php elseif ($main_section === 'cross_sell') : ?>
                            <?php
                            $cross_sell = new AWShipping_CrossSell();
                            $cross_sell->render();
                            ?>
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
                        <h3>Konfirmasi Deaktivasi Lisensi</h3>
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
                $validation = aw_shipping_validate_get_license();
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
                    'currency_converter_enable' => [
                        'id' => 'currency_converter_enable',
                        'title' => 'Aktifkan Konverter Mata Uang',
                        'type' => 'checkbox',
                        'label' => 'Aktifkan konverter mata uang untuk harga ongkir.',
                        'default' => 'no',
                        'description' => 'Aktifkan fitur ini untuk mengonversi harga ongkir ke mata uang yang Anda pilih.',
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
                if(in_array($validation['type'], ['free', 'lite'])) {
                    unset($options['currency_converter_enable']);
                }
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

                    // Operational Schedule Section
                    'instant_excluded_days_title' => [
                        'id' => 'instant_excluded_days_title',
                        'title' => 'Jadwal Operasional',
                        'type' => 'title',
                        'description' => 'Konfigurasi hari-hari dimana layanan kurir instan tidak tersedia'
                    ],
                    'instant_excluded_days' => [
                        'id' => 'instant_excluded_days',
                        'title' => 'Hari Libur Kurir Instan',
                        'type' => 'multiselect_days',
                        'default' => [],
                        'description' => 'Pilih hari-hari dimana layanan kurir instan tidak tersedia. Pada hari-hari yang dipilih, opsi pengiriman instan tidak akan ditampilkan di checkout.',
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
                ];
            } elseif ($type == 'insurance') {
                $options = [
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
            } elseif ($type == 'callback') {
                $order_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [];
                $status_options = [];
                foreach ($order_statuses as $status_key => $status_label) {
                    $clean_key = str_replace('wc-', '', $status_key);
                    $status_options[$clean_key] = $status_label;
                }

                $options = [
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
            // Sanitize text fields
            if (isset($options['position_latitude'])) {
                $options['position_latitude'] = sanitize_text_field($options['position_latitude']);
            }

            if (isset($options['position_longitude'])) {
                $options['position_longitude'] = sanitize_text_field($options['position_longitude']);
            }

            // Validate select options
            $select_validations = [
                'maps_tile_provider' => ['openstreetmap', 'cartodb', 'stamen']
            ];

            foreach ($select_validations as $field => $valid_values) {
                if (isset($options[$field]) && !in_array($options[$field], $valid_values)) {
                    $options[$field] = $valid_values[0]; // Set to first valid value
                }
            }

            // Validate checkboxes
            $checkbox_fields = [
                'instant_enable'
            ];
            foreach ($checkbox_fields as $field) {
                if (isset($options[$field])) {
                    $options[$field] = in_array($options[$field], ['yes', 'no']) ? $options[$field] : 'no';
                }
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
            $allowed_features = array(
                'enable_order_list_fulfillment',
                'force_legacy_checkout',
            );

            if (!in_array($feature, $allowed_features)) {
                wp_send_json_error(array('message' => 'Fitur tidak valid.'));
            }

            // Get current settings
            $settings = get_option($this->opt_setting_key, array());

            // Update the feature setting
            $settings[$feature] = $enabled;

            // Save settings
            update_option($this->opt_setting_key, $settings);

            $pages_info = '';
            if ($feature === 'force_legacy_checkout') {
                $pages_modified = $this->swap_checkout_pages($enabled);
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
         * Swap checkout/cart pages between Blocks and Legacy shortcode
         *
         * @param bool $force_legacy True = switch to legacy shortcodes, False = switch back to blocks
         * @return array List of page names that were modified
         */
        private function swap_checkout_pages($force_legacy)
        {
            if (!function_exists('wc_get_page_id')) {
                return array();
            }

            $pages_modified = array();

            $page_map = array(
                'checkout' => array(
                    'block'     => 'wp:woocommerce/checkout',
                    'shortcode' => '[woocommerce_checkout]',
                    'block_html' => "<!-- wp:woocommerce/checkout -->\n<div class=\"wp-block-woocommerce-checkout is-loading\"></div>\n<!-- /wp:woocommerce/checkout -->",
                    'label'     => 'Checkout',
                ),
                'cart' => array(
                    'block'     => 'wp:woocommerce/cart',
                    'shortcode' => '[woocommerce_cart]',
                    'block_html' => "<!-- wp:woocommerce/cart -->\n<div class=\"wp-block-woocommerce-cart is-loading\"></div>\n<!-- /wp:woocommerce/cart -->",
                    'label'     => 'Cart',
                ),
            );

            foreach ($page_map as $page_type => $config) {
                $page_id = wc_get_page_id($page_type);
                if ($page_id <= 0) {
                    continue;
                }

                $content = get_post_field('post_content', $page_id);
                $has_block = strpos($content, $config['block']) !== false;
                $legacy_content = "<!-- wp:shortcode -->\n" . $config['shortcode'] . "\n<!-- /wp:shortcode -->";

                if ($force_legacy && $has_block) {
                    $new_content = preg_replace(
                        '/<!-- wp:woocommerce\/' . preg_quote($page_type, '/') . '[\s\S]*?<!-- \/wp:woocommerce\/' . preg_quote($page_type, '/') . ' -->/',
                        $legacy_content,
                        $content
                    );
                    wp_update_post(array('ID' => $page_id, 'post_content' => $new_content));
                    $pages_modified[] = $config['label'];
                } elseif (!$force_legacy && !$has_block && strpos($content, $config['shortcode']) !== false) {
                    $new_content = preg_replace(
                        '/<!-- wp:shortcode -->\s*' . preg_quote($config['shortcode'], '/') . '\s*<!-- \/wp:shortcode -->/',
                        $config['block_html'],
                        $content,
                        1,
                        $count
                    );
                    if ($count === 0) {
                        $new_content = str_replace($config['shortcode'], $config['block_html'], $content);
                    }
                    wp_update_post(array('ID' => $page_id, 'post_content' => $new_content));
                    $pages_modified[] = $config['label'];
                }
            }

            return $pages_modified;
        }
    }

    new AWShipping_Settings();

endif;