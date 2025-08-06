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

                wp_enqueue_style('select2');
                wp_enqueue_style('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/css/admin.css', array('woocommerce_admin_styles', 'wp-color-picker'), '2.1.6', 'all');
                wp_enqueue_script('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/js/admin.js', array('jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-color-picker'), '2.1.6', true);

                $args = array(
                    'ajax_url' => admin_url('admin-ajax.php'),
                    '_wpnonce' => wp_create_nonce('aw_shipping_nonce'),
                    'active_license' => !empty(aw_shipping_license()) ? true : false,
                    'i18n' => array(
                        'api_testing' => __('Testing API key...', 'agenwebsite-shipping'),
                        'api_valid' => __('✓ API Key is valid', 'agenwebsite-shipping'),
                        'api_invalid' => __('✗ API Key is invalid', 'agenwebsite-shipping'),
                        'preview_updated' => __('Preview updated!', 'agenwebsite-shipping'),
                        'changes_pending' => __('You have unsaved changes', 'agenwebsite-shipping')
                    )
                );
                wp_localize_script('aw-shipping-admin', 'aw_shipping', $args);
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
            add_menu_page(
                'AgenWebsite Shipping',
                'AgenWebsite Shipping',
                'manage_options',
                'agenwebsite_shipping',
                array($this, 'submenu_page_callback'),
                ''
            );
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

                    if (isset($_POST['deaktivasi']) && $_POST['deaktivasi'] == 'yes') {
                        $post_options['license'] = '';

                        update_option($this->opt_license_key, '');
                        update_option($this->opt_setting_key, $post_options);

                        $success_update = true;
                        $success_message = 'Settings saved.';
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
                    if (is_array($validation) && $validation['type'] == 'free' && count($post_options['courier']) > 1) {
                        $error_update = true;
                        $error_message = 'Free version hanya bisa memilih 1 kurir. Silakan upgrade ke versi PRO untuk memilih lebih dari 1 kurir.';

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

                        $current_options = aw_shipping_options();
                        $post_options = array_merge($current_options, $post_options);
                        update_option($this->opt_setting_key, $post_options);

                        $success_update = true;
                        $success_message = 'Settings saved.';
                    }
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

                // Only show blocks integration notice if checkout is using blocks
                if ($is_using_blocks_checkout) :
                    // Check for WooCommerce Blocks Integration plugin
                    if (!function_exists('is_plugin_active')) {
                        include_once(ABSPATH . 'wp-admin/includes/plugin.php');
                    }

                    $blocks_plugin_path = 'agenwebsite-shipping-blocks/agenwebsite-shipping-blocks.php';
                    $blocks_plugin_file = WP_PLUGIN_DIR . '/' . $blocks_plugin_path;
                    $blocks_plugin_exists = file_exists($blocks_plugin_file);
                    $blocks_plugin_active = is_plugin_active($blocks_plugin_path);

                    if (!$blocks_plugin_exists) : ?>
                        <div class="notice notice-warning is-dismissible">
                            <p>
                                <strong><?php _e('WooCommerce Blocks Compatibility Required', 'agenwebsite-shipping'); ?></strong>
                            </p>
                            <p>
                                <?php _e('Your checkout page is using WooCommerce Blocks. To ensure compatibility, please install the AgenWebsite Shipping - WooCommerce Blocks Integration plugin.', 'agenwebsite-shipping'); ?>
                            </p>
                            <p>
                                <a href="https://www.agenwebsite.com/account/download/" target="_blank" class="button button-primary">
                                    <?php _e('Download Integration Plugin', 'agenwebsite-shipping'); ?>
                                </a>
                            </p>
                        </div>
                    <?php elseif ($blocks_plugin_exists && !$blocks_plugin_active) : ?>
                        <div class="notice notice-info is-dismissible">
                            <p>
                                <strong><?php _e('WooCommerce Blocks Integration Plugin Detected', 'agenwebsite-shipping'); ?></strong>
                            </p>
                            <p>
                                <?php _e('Your checkout page is using WooCommerce Blocks. The AgenWebsite Shipping - WooCommerce Blocks Integration plugin is installed but not activated. Please activate it to enable compatibility.', 'agenwebsite-shipping'); ?>
                            </p>
                            <p>
                                <a href="<?php echo wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . urlencode($blocks_plugin_path)), 'activate-plugin_' . $blocks_plugin_path); ?>" class="button button-primary">
                                    <?php _e('Activate Plugin', 'agenwebsite-shipping'); ?>
                                </a>
                            </p>
                        </div>
                    <?php endif;
                endif; ?>

                <div class="agenwebsite-head">
                    <div class="description">
                        <h1>AgenWebsite Shipping
                            <small><code>version <?php echo $plugin_data['Version']; ?></code></small></h1>
                        <p><?php echo $plugin_data['Description']; ?></p>
                    </div>

                    <div class="logo">
                        <a href="https://www.agenwebsite.com/" target="_blank">
                            <img alt="AgenWebsite" id="logo"
                                 src="<?php echo aw_shipping_plugin_url(); ?>/assets/images/logo.png"></a>
                    </div>

                    <?php if (!empty($license_code)) : ?>
                        <div id="agenwebsite-status" style="display:block;">
                            <table class="woocommerce_agenwebsite_status_table widefat is-large-screen"
                                   id="wc_agenwebsite_status" cellspacing="0">
                                <thead>
                                <tr>
                                    <th colspan="3">AgenWebsite Product Status</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td colspan="3" class="load_status">
                                        <span>Connecting to AgenWebsite ...</span>
                                    </td>
                                </tr>
                                </tbody>
                                <tfoot>
                                <tr class="aw-modification-compact">
                                    <td colspan="3">
                                        <div class="modification-inline">
                                            <span class="mod-icon">🚀</span>
                                            <span class="mod-text">Butuh modifikasi plugin, integrasi payment gateway, atau custom shipping? Tim developer kami siap membantu wujudkan kebutuhan toko online Anda!</span>
                                            <span class="mod-price">Mulai Rp 100rb</span>
                                            <a href="https://support.agenwebsite.com" target="_blank" class="mod-link">Konsultasi Gratis →</a>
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
                    <div class="tab-wrapper">
                        <a class="nav-tab <?php echo($tab == 'general' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>">Domestic
                            Courier</a>
                        <a class="nav-tab <?php echo($tab == 'license' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=license'); ?>">License</a>
                        <a class="nav-tab premium-version <?php echo($tab == 'international' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=international'); ?>">International
                            Shipping</a>
                        <a class="nav-tab premium-version <?php echo($tab == 'instant' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=instant'); ?>">Instant
                            Courier</a>
                        <a class="nav-tab premium-version <?php echo($tab == 'insurance' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=insurance'); ?>">Asuransi</a>
                        <a class="nav-tab premium-version <?php echo($tab == 'check_ongkir' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=check_ongkir'); ?>">Cek
                            Ongkir</a>
                        <a class="nav-tab premium-version <?php echo($tab == 'tracking' ? 'nav-tab-active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=tracking'); ?>">Tracking</a>
                    </div>

                    <div class="agenwebsite-shipping-settings">
                        <?php
                        if ($tab === 'general') :
                            $options = $this->get_general_options('general');
                            require_once aw_shipping_plugin_path() . '/views/settings/settings-general.php';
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
                        endif;
                        ?>
                    </div>
                <?php endif; ?>

                <style>
                    .nav-tab {
                        position: relative;
                    }

                    .premium-version:after {
                        content: "PRO";
                        position: absolute;
                        top: -10px;
                        right: -30px;
                        background: #2271b1;
                        color: #fff;
                        padding: 0 10px;
                        font-size: 10px;
                        line-height: 20px;
                        border-radius: 0 3px 0 0;
                        z-index: 99;
                    }
                    
                    /* Compact Modification Services Style */
                    .aw-modification-compact td {
                        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
                        border-top: 2px solid #0ea5e9;
                        padding: 16px !important;
                        position: relative;
                        overflow: hidden;
                    }
                    
                    .aw-modification-compact td::before {
                        content: '';
                        position: absolute;
                        top: 0;
                        left: 0;
                        right: 0;
                        height: 3px;
                        background: linear-gradient(90deg, #0ea5e9, #0284c7, #0369a1);
                        animation: slideGradient 3s ease-in-out infinite;
                    }
                    
                    @keyframes slideGradient {
                        0%, 100% { transform: translateX(-100%); }
                        50% { transform: translateX(100%); }
                    }
                    
                    .modification-inline {
                        display: flex;
                        align-items: center;
                        gap: 12px;
                        justify-content: center;
                        flex-wrap: wrap;
                        padding: 5px 0;
                    }
                    
                    .modification-inline .mod-icon {
                        font-size: 24px;
                        animation: float 3s ease-in-out infinite;
                    }
                    
                    @keyframes float {
                        0%, 100% { transform: translateY(0); }
                        50% { transform: translateY(-5px); }
                    }
                    
                    .modification-inline .mod-text {
                        font-size: 14px;
                        color: #0369a1;
                        font-weight: 500;
                        max-width: 600px;
                        line-height: 1.5;
                    }
                    
                    .modification-inline .mod-price {
                        background: #0ea5e9;
                        color: #fff;
                        padding: 5px 15px;
                        border-radius: 20px;
                        font-size: 13px;
                        font-weight: 700;
                        box-shadow: 0 2px 6px rgba(14, 165, 233, 0.3);
                        animation: pulse 2s ease-in-out infinite;
                    }
                    
                    @keyframes pulse {
                        0%, 100% { transform: scale(1); }
                        50% { transform: scale(1.05); }
                    }
                    
                    .modification-inline .mod-link {
                        background: #0ea5e9;
                        color: #fff;
                        padding: 8px 20px;
                        border-radius: 20px;
                        text-decoration: none;
                        font-weight: 600;
                        font-size: 14px;
                        transition: all 0.3s ease;
                        box-shadow: 0 2px 8px rgba(14, 165, 233, 0.3);
                    }
                    
                    .modification-inline .mod-link:hover {
                        background: #0284c7;
                        transform: translateY(-2px);
                        box-shadow: 0 4px 12px rgba(14, 165, 233, 0.4);
                        text-decoration: none;
                    }
                    
                    @media screen and (max-width: 600px) {
                        .modification-inline {
                            flex-direction: column;
                            gap: 8px;
                            text-align: center;
                        }
                    }
                </style>
                
                <!-- Modification Services Promotion Box -->
                <style>
                    .aw-modification-services {
                        background: #2271b1;
                        border-radius: 10px;
                        padding: 25px;
                        margin: 20px 0;
                        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
                        position: relative;
                        overflow: hidden;
                    }
                    
                    .aw-modification-services::before {
                        content: '';
                        position: absolute;
                        top: -50%;
                        right: -50%;
                        width: 200%;
                        height: 200%;
                        background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
                        animation: pulse 3s ease-in-out infinite;
                    }
                    
                    @keyframes pulse {
                        0%, 100% { transform: scale(1); opacity: 0.5; }
                        50% { transform: scale(1.1); opacity: 0.8; }
                    }
                    
                    .aw-modification-content {
                        position: relative;
                        z-index: 1;
                        color: #fff;
                    }
                    
                    .aw-modification-services h3 {
                        color: #fff;
                        margin: 0 0 15px 0;
                        font-size: 22px;
                        font-weight: 600;
                        display: flex;
                        align-items: center;
                        gap: 10px;
                    }
                    
                    .aw-modification-services h3 .emoji {
                        font-size: 28px;
                        animation: bounce 2s ease-in-out infinite;
                    }
                    
                    @keyframes bounce {
                        0%, 100% { transform: translateY(0); }
                        50% { transform: translateY(-5px); }
                    }
                    
                    .aw-modification-services p {
                        color: #fff;
                        margin: 0 0 20px 0;
                        font-size: 16px;
                        line-height: 1.6;
                        opacity: 0.95;
                    }
                    
                    .aw-modification-services .price-tag {
                        display: inline-block;
                        background: rgba(255,255,255,0.2);
                        padding: 5px 15px;
                        border-radius: 25px;
                        font-weight: 600;
                        margin: 0 5px;
                        backdrop-filter: blur(10px);
                    }
                    
                    .aw-modification-services .cta-button {
                        display: inline-block;
                        background: #fff;
                        color: #2271b1;
                        padding: 12px 30px;
                        border-radius: 25px;
                        text-decoration: none;
                        font-weight: 600;
                        font-size: 16px;
                        transition: all 0.3s ease;
                        box-shadow: 0 4px 10px rgba(0,0,0,0.2);
                    }
                    
                    .aw-modification-services .cta-button:hover {
                        transform: translateY(-2px);
                        box-shadow: 0 6px 20px rgba(0,0,0,0.3);
                        background: #f8f9fa;
                    }
                    
                    .aw-modification-services .features {
                        display: flex;
                        gap: 20px;
                        margin: 20px 0;
                        flex-wrap: wrap;
                    }
                    
                    .aw-modification-services .feature-item {
                        display: flex;
                        align-items: center;
                        gap: 8px;
                        font-size: 14px;
                        opacity: 0.9;
                    }
                    
                    .aw-modification-services .feature-item::before {
                        content: '✓';
                        display: inline-block;
                        width: 20px;
                        height: 20px;
                        background: rgba(255,255,255,0.2);
                        border-radius: 50%;
                        text-align: center;
                        line-height: 20px;
                        font-weight: bold;
                    }
                    
                    /* Responsive Design */
                    @media screen and (max-width: 768px) {
                        .aw-modification-services {
                            padding: 20px;
                        }
                        
                        .aw-modification-services h3 {
                            font-size: 18px;
                        }
                        
                        .aw-modification-services p {
                            font-size: 14px;
                        }
                        
                        .aw-modification-services .features {
                            gap: 10px;
                        }
                        
                        .aw-modification-services .feature-item {
                            width: 100%;
                            font-size: 13px;
                        }
                        
                        .aw-modification-services .cta-button {
                            width: 100%;
                            text-align: center;
                        }
                    }
                    
                    /* Alternative minimalist style (uncomment to use) */
                    /*
                    .aw-modification-services {
                        background: #f0f0f1;
                        border-left: 4px solid #2271b1;
                        border-radius: 0;
                        box-shadow: none;
                    }
                    
                    .aw-modification-services h3,
                    .aw-modification-services p,
                    .aw-modification-services .feature-item {
                        color: #1d2327;
                    }
                    
                    .aw-modification-services .price-tag {
                        background: #2271b1;
                        color: #fff;
                    }
                    
                    .aw-modification-services .cta-button {
                        background: #2271b1;
                        color: #fff;
                    }
                    
                    .aw-modification-services .cta-button:hover {
                        background: #135e96;
                    }
                    */
                </style>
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
                        'title' => 'Basic Settings',
                        'type' => 'title',
                        'description' => 'Configure basic domestic courier functionality'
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
                    'enable_total_weight' => [
                        'id' => 'enable_total_weight',
                        'title' => 'Aktifkan Total Berat',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan total berat di halaman tabel checkout.',
                        'default' => 'yes',
                    ],
                    'enable_province_filter' => [
                        'id' => 'enable_province_filter',
                        'title' => 'Aktifkan Filter Provinsi',
                        'type' => 'checkbox',
                        'label' => 'Tampilkan field provinsi dan filter hasil berdasarkan provinsi (kecuali kota).',
                        'default' => 'no',
                        'description' => 'Ketika diaktifkan, field provinsi akan ditampilkan dan hasil pencarian akan difilter berdasarkan provinsi yang dipilih.',
                    ],
                    'enable_city_popup' => [
                        'id' => 'enable_city_popup',
                        'title' => 'Aktifkan Popup Pemilihan Kota',
                        'type' => 'checkbox',
                        'label' => 'Gunakan popup untuk pemilihan kota/kecamatan alih-alih dropdown select2.',
                        'default' => 'yes',
                        'description' => 'Ketika diaktifkan, pemilihan kota akan menggunakan popup dengan pencarian yang lebih user-friendly, terutama untuk mobile.',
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
                        'description' => 'Berat default untuk produk yang tidak memiliki berat.',
                    ],
                    'courier' => [
                        'id' => 'courier',
                        'title' => 'Aktifkan Kurir',
                        'type' => 'courier',
                        'default' => 'jne',
                        'description' => $validation['type'] == 'free' ? '<strong class="color-red">Free Version hanya bisa memilih 1 kurir</strong>' : 'Pilih Kurir berdasarkan kebutuhan Anda.'
                    ],
                    'courier_service' => [
                        'id' => 'courier_service',
                        'title' => 'Layanan Kurir',
                        'type' => 'courier_service',
                    ],
                ];
                if($validation['type'] == 'free') {
                    unset($options['currency_converter_enable']);
                }
            } elseif ($type == 'instant') {
                $options = [
                    // Basic Settings Section
                    'instant_basic_title' => [
                        'id' => 'instant_basic_title',
                        'title' => 'Basic Settings',
                        'type' => 'title',
                        'description' => 'Configure basic instant courier functionality'
                    ],
                    'instant_enable' => [
                        'id' => 'instant_enable',
                        'title' => 'Enable Instant Courier',
                        'type' => 'checkbox',
                        'label' => 'Enable instant courier service',
                        'default' => 'no',
                        'description' => 'Turn on instant courier functionality for your store',
                    ],
                    'courier_instant' => [
                        'id' => 'courier_instant',
                        'title' => 'Select Instant Couriers',
                        'type' => 'courier_instant',
                        'default' => '',
                        'description' => 'Choose the instant courier services you want to offer to customers',
                    ],
                    'courier_instant_service' => [
                        'id' => 'courier_instant_service',
                        'title' => 'Courier Services',
                        'type' => 'courier_instant_service',
                        'description' => 'Configure pricing and availability for each courier service'
                    ],

                    // Google Maps Configuration Section
                    'instant_maps_title' => [
                        'id' => 'instant_maps_title',
                        'title' => 'Google Maps Configuration',
                        'type' => 'title',
                        'description' => 'Configure Google Maps integration for distance calculation, location services, and pinpoint selector'
                    ],
                    'google_maps_language' => [
                        'id' => 'google_maps_language',
                        'title' => 'Maps Language',
                        'type' => 'select',
                        'default' => 'id',
                        'options' => [
                            'id' => 'Indonesian',
                            'en' => 'English',
                            'ms' => 'Malay',
                            'th' => 'Thai',
                            'vi' => 'Vietnamese'
                        ],
                        'description' => 'Choose the language for Google Maps interface and place names'
                    ],
                    'google_maps_region' => [
                        'id' => 'google_maps_region',
                        'title' => 'Maps Region',
                        'type' => 'select',
                        'default' => 'ID',
                        'options' => [
                            'ID' => 'Indonesia',
                            'MY' => 'Malaysia',
                            'SG' => 'Singapore',
                            'TH' => 'Thailand',
                            'VN' => 'Vietnam'
                        ],
                        'description' => 'Set the region for Google Maps to prioritize local results'
                    ],
                    'google_maps_zoom_level' => [
                        'id' => 'google_maps_zoom_level',
                        'title' => 'Default Zoom Level',
                        'type' => 'number',
                        'default' => '15',
                        'description' => 'Set the default zoom level for Google Maps (1-20, where 20 is closest)',
                        'min' => 1,
                        'max' => 20
                    ],
                    'google_maps_restrict_country' => [
                        'id' => 'google_maps_restrict_country',
                        'title' => 'Restrict to Country',
                        'type' => 'checkbox',
                        'label' => 'Restrict autocomplete results to selected region only',
                        'default' => 'yes',
                        'description' => 'When enabled, location search will only show results from the selected region'
                    ],
                    'google_maps_api_key' => [
                        'id' => 'google_maps_api_key',
                        'title' => 'Google Maps API Key',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Enter your Google Maps API key for distance and duration calculation. <a href="https://developers.google.com/maps/documentation/javascript/get-api-key" target="_blank">Get API Key</a> <span class="error-maps"></span>',
                        'placeholder' => 'AIzaSyD4iE_8e4J3K3K3K3K3K3K3K3K3K3K',
                        'required' => true
                    ],
                    'google_maps_test' => [
                        'id' => 'google_maps_test',
                        'title' => 'Test API Key',
                        'type' => 'test_button',
                        'description' => 'Click to validate your Google Maps API key'
                    ],
                    'position_latitude' => [
                        'id' => 'position_latitude',
                        'title' => 'Store Latitude',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Your store latitude coordinate (automatically filled when using map below)',
                        'readonly' => true
                    ],
                    'position_longitude' => [
                        'id' => 'position_longitude',
                        'title' => 'Store Longitude',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Your store longitude coordinate (automatically filled when using map below)',
                        'readonly' => true
                    ],
                    'position_address' => [
                        'id' => 'position_address',
                        'title' => 'Store Address',
                        'type' => 'text',
                        'default' => '',
                        'description' => 'Your store address (automatically filled when using map below)',
                        'readonly' => true
                    ],
                    'google_maps' => [
                        'id' => 'google_maps',
                        'title' => 'Interactive Map',
                        'type' => 'google_maps',
                        'description' => 'Click on the map or use the search box to set your store location. This will automatically update the coordinates above.'
                    ],
                    'google_maps_help' => [
                        'id' => 'google_maps_help',
                        'title' => 'Google Maps Help',
                        'type' => 'help_section',
                        'description' => '<div class="maps-help-section">
                            <h4>🗺️ Setting up Google Maps</h4>
                            <ol>
                                <li><strong>Get API Key:</strong> Visit <a href="https://developers.google.com/maps/documentation/javascript/get-api-key" target="_blank">Google Cloud Console</a> to create an API key</li>
                                <li><strong>Enable APIs:</strong> Make sure to enable Maps JavaScript API, Places API, and Geocoding API</li>
                                <li><strong>Set Restrictions:</strong> Add domain restrictions for security (optional but recommended)</li>
                                <li><strong>Test Configuration:</strong> Use the "Test API Key" button above to verify your setup</li>
                            </ol>
                            <p><strong>📍 Tips for better accuracy:</strong></p>
                            <ul>
                                <li>Use the search box to find your exact location</li>
                                <li>Click "Your Location" button to use GPS coordinates</li>
                                <li>Drag the map to fine-tune the marker position</li>
                                <li>The address field will auto-update based on marker position</li>
                            </ul>
                        </div>'
                    ],

                    // UI Customization Section
                    'instant_ui_title' => [
                        'id' => 'instant_ui_title',
                        'title' => 'UI Customization',
                        'type' => 'title',
                        'description' => 'Customize the appearance of instant courier interface and pinpoint selector on the frontend'
                    ],
                    'pinpoint_primary_color' => [
                        'id' => 'pinpoint_primary_color',
                        'title' => 'Pinpoint Selector Primary Color',
                        'type' => 'color',
                        'default' => '#2271b1',
                        'description' => 'Choose the primary color for pinpoint location selector interface',
                        'preview' => true
                    ],
                    'pinpoint_button_style' => [
                        'id' => 'pinpoint_button_style',
                        'title' => 'Pinpoint Button Style',
                        'type' => 'select',
                        'default' => 'rounded',
                        'options' => [
                            'rounded' => 'Rounded (Default)',
                            'square' => 'Square',
                            'pill' => 'Pill (Fully Rounded)',
                            'modern' => 'Modern (Soft Shadow)',
                            'minimal' => 'Minimal (No Border)'
                        ],
                        'description' => 'Select the button style for pinpoint location selector',
                        'preview' => true
                    ],
                    'pinpoint_modal_size' => [
                        'id' => 'pinpoint_modal_size',
                        'title' => 'Pinpoint Modal Size',
                        'type' => 'select',
                        'default' => 'medium',
                        'options' => [
                            'small' => 'Small (400px)',
                            'medium' => 'Medium (600px)',
                            'large' => 'Large (800px)',
                            'fullscreen' => 'Fullscreen (90% viewport)'
                        ],
                        'description' => 'Choose the size of pinpoint location selector modal',
                        'preview' => true
                    ],
                    'pinpoint_enable_animations' => [
                        'id' => 'pinpoint_enable_animations',
                        'title' => 'Enable Animations',
                        'type' => 'checkbox',
                        'label' => 'Enable smooth animations for pinpoint selector interface',
                        'default' => 'yes',
                        'description' => 'Turn on CSS animations for better user experience when opening/closing modals'
                    ],
                    'instant_primary_color' => [
                        'id' => 'instant_primary_color',
                        'title' => 'Primary Color',
                        'type' => 'color',
                        'default' => '#2271b1',
                        'description' => 'Choose the primary color for instant courier modals and buttons',
                        'preview' => true
                    ],
                    'instant_button_style' => [
                        'id' => 'instant_button_style',
                        'title' => 'Button Style',
                        'type' => 'select',
                        'default' => 'rounded',
                        'options' => [
                            'rounded' => 'Rounded (Default)',
                            'square' => 'Square',
                            'pill' => 'Pill (Fully Rounded)'
                        ],
                        'description' => 'Select the button style for instant courier interface',
                        'preview' => true
                    ],
                    'instant_enable_animations' => [
                        'id' => 'instant_enable_animations',
                        'title' => 'Enable Animations',
                        'type' => 'checkbox',
                        'label' => 'Enable smooth animations for instant courier interface',
                        'default' => 'yes',
                        'description' => 'Turn on CSS animations for better user experience'
                    ],
                    'instant_custom_css' => [
                        'id' => 'instant_custom_css',
                        'title' => 'Custom CSS',
                        'type' => 'textarea',
                        'default' => '',
                        'description' => 'Add custom CSS for advanced styling of instant courier interface. Use <code>.aw-instant-courier</code> as base selector.',
                        'placeholder' => '.aw-instant-courier .button {\n    /* Your custom styles here */\n}'
                    ],
                    'pinpoint_custom_css' => [
                        'id' => 'pinpoint_custom_css',
                        'title' => 'Pinpoint Custom CSS',
                        'type' => 'textarea',
                        'default' => '',
                        'description' => 'Add custom CSS for advanced styling of pinpoint selector interface. Use <code>.aw-pinpoint-selector</code> as base selector.',
                        'placeholder' => '.aw-pinpoint-selector .modal {\n    /* Your custom styles here */\n}'
                    ],
                ];
            } elseif ($type == 'international') {
                $options = [
                    // Basic Settings Section
                    'international_basic_title' => [
                        'id' => 'international_basic_title',
                        'title' => 'Basic Settings',
                        'type' => 'title',
                        'description' => 'Configure basic international courier functionality'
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
                        'description' => 'Pilih Kurir berdasarkan kebutuhan Anda.'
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
                        'label' => 'Aktifkan ke semua produk',
                        'default' => 'no',
                        'description' => 'Dengan mencentang ini, maka semua produk yang ada akan diasuransikan dan pengaturan di metapost akan diabaikan.',
                    ],
                    'insurance_label' => [
                        'id' => 'insurance_label',
                        'title' => 'Label Asuransi',
                        'type' => 'text',
                        'default' => 'Asuransikan produk ini seharga {harga} ?',
                        'description' => 'Teks ini akan muncul dihalaman produk yang diasuransikan. Gunakan <code>{harga}</code> untuk menampilkan harga asuransi.',
                    ],
                    'insurance_label_mandatory' => [
                        'id' => 'insurance_label_mandatory',
                        'title' => 'Label Asuransi Wajib',
                        'type' => 'text',
                        'default' => 'Produk ini di asuransikan seharga {harga}.',
                        'description' => 'Teks ini akan muncul dihalaman produk yang wajib diasuransikan. Gunakan <code>{harga}</code> untuk menampilkan harga asuransi.',
                    ],
                    'insurance_formula' => [
                        'id' => 'insurance_formula',
                        'title' => 'Formula Asuransi',
                        'type' => 'text',
                        'default' => '0.05',
                        'description' => 'Formula asuransi yang digunakan untuk menghitung harga asuransi. Misalnya, 0.05 berarti 5% dari harga produk.',
                    ],
                    'insurance_formula_plus' => [
                        'id' => 'insurance_formula_plus',
                        'title' => 'Penambahan Formula Asuransi',
                        'type' => 'text',
                        'default' => '5000',
                        'description' => 'Penambahan harga asuransi yang digunakan untuk menghitung harga asuransi. Misalnya, 5000 berarti ditambah 5.000 dari harga asuransi.',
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
                    ]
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
            if (isset($options['google_maps_api_key'])) {
                $options['google_maps_api_key'] = sanitize_text_field($options['google_maps_api_key']);
            }

            if (isset($options['position_latitude'])) {
                $options['position_latitude'] = sanitize_text_field($options['position_latitude']);
            }

            if (isset($options['position_longitude'])) {
                $options['position_longitude'] = sanitize_text_field($options['position_longitude']);
            }

            if (isset($options['position_address'])) {
                $options['position_address'] = sanitize_textarea_field($options['position_address']);
            }

            // Sanitize color pickers
            $color_fields = ['instant_primary_color', 'pinpoint_primary_color'];
            foreach ($color_fields as $color_field) {
                if (isset($options[$color_field])) {
                    $options[$color_field] = sanitize_hex_color($options[$color_field]);
                    if (!$options[$color_field]) {
                        $options[$color_field] = '#2271b1'; // Default color
                    }
                }
            }

            // Validate select options
            $select_validations = [
                'instant_button_style' => ['rounded', 'square', 'pill'],
                'pinpoint_button_style' => ['rounded', 'square', 'pill', 'modern', 'minimal'],
                'pinpoint_modal_size' => ['small', 'medium', 'large', 'fullscreen'],
                'google_maps_language' => ['id', 'en', 'ms', 'th', 'vi'],
                'google_maps_region' => ['ID', 'MY', 'SG', 'TH', 'VN']
            ];

            foreach ($select_validations as $field => $valid_values) {
                if (isset($options[$field]) && !in_array($options[$field], $valid_values)) {
                    $options[$field] = $valid_values[0]; // Set to first valid value
                }
            }

            // Validate numeric fields
            if (isset($options['pinpoint_map_height'])) {
                $options['pinpoint_map_height'] = max(250, intval($options['pinpoint_map_height']));
            }

            if (isset($options['google_maps_zoom_level'])) {
                $options['google_maps_zoom_level'] = max(1, min(20, intval($options['google_maps_zoom_level'])));
            }

            // Sanitize custom CSS (allow CSS but strip dangerous content)
            $css_fields = ['instant_custom_css', 'pinpoint_custom_css'];
            foreach ($css_fields as $css_field) {
                if (isset($options[$css_field])) {
                    // Allow CSS but remove script tags and javascript: protocols
                    $options[$css_field] = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $options[$css_field]);
                    $options[$css_field] = preg_replace('/javascript:/i', '', $options[$css_field]);
                    $options[$css_field] = preg_replace('/vbscript:/i', '', $options[$css_field]);
                    $options[$css_field] = preg_replace('/onload=/i', '', $options[$css_field]);
                }
            }

            // Validate checkboxes
            $checkbox_fields = [
                'instant_enable',
                'instant_enable_animations',
                'pinpoint_enable_animations',
                'google_maps_restrict_country'
            ];
            foreach ($checkbox_fields as $field) {
                if (isset($options[$field])) {
                    $options[$field] = in_array($options[$field], ['yes', 'no']) ? $options[$field] : 'no';
                }
            }

            return $options;
        }
    }

    new AWShipping_Settings();

endif;