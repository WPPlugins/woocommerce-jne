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
                wp_enqueue_style('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/css/admin.css', array('woocommerce_admin_styles', 'wp-color-picker'), '2.1.21', 'all');
                wp_enqueue_script('aw-shipping-admin', aw_shipping_plugin_url() . '/assets/js/admin.js', array('jquery', 'jquery-ui-sortable', 'wc-enhanced-select', 'wp-color-picker'), '2.1.21', true);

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
                        $success_message = 'Pengaturan berhasil disimpan.';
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
                                <strong><?php _e('Kompatibilitas WooCommerce Blocks Diperlukan', 'agenwebsite-shipping'); ?></strong>
                            </p>
                            <p>
                                <?php _e('Halaman checkout Anda menggunakan WooCommerce Blocks. Untuk memastikan kompatibilitas, silakan instal plugin AgenWebsite Shipping - WooCommerce Blocks Integration.', 'agenwebsite-shipping'); ?>
                            </p>
                            <p>
                                <a href="https://www.agenwebsite.com/account/download/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=blocks-download-integration" target="_blank" class="aw-button aw-button-primary">
                                    <?php _e('Unduh Plugin Integrasi', 'agenwebsite-shipping'); ?>
                                </a>
                            </p>
                        </div>
                    <?php elseif ($blocks_plugin_exists && !$blocks_plugin_active) : ?>
                        <div class="notice notice-info is-dismissible">
                            <p>
                                <strong><?php _e('Plugin Integrasi WooCommerce Blocks Terdeteksi', 'agenwebsite-shipping'); ?></strong>
                            </p>
                            <p>
                                <?php _e('Halaman checkout Anda menggunakan WooCommerce Blocks. Plugin AgenWebsite Shipping - WooCommerce Blocks Integration sudah terinstal tetapi belum diaktifkan. Silakan aktifkan untuk mengaktifkan kompatibilitas.', 'agenwebsite-shipping'); ?>
                            </p>
                            <p>
                                <a href="<?php echo wp_nonce_url(admin_url('plugins.php?action=activate&plugin=' . urlencode($blocks_plugin_path)), 'activate-plugin_' . $blocks_plugin_path); ?>" class="aw-button aw-button-primary">
                                    <?php _e('Aktifkan Plugin', 'agenwebsite-shipping'); ?>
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
                    if ($tab == 'integration') {
                        $main_section = 'integration';
                    } elseif ($tab == 'custom_tarif') {
                        $main_section = 'custom_tarif';
                    } elseif ($tab == 'subsidi_ongkir') {
                        $main_section = 'subsidi_ongkir';
                    }
                    // Settings includes all shipping options
                    $settings_tabs = ['general', 'international', 'instant', 'insurance', 'check_ongkir', 'tracking'];
                    if (in_array($tab, $settings_tabs)) {
                        $main_section = 'settings';
                    }
                    ?>
                    
                    <!-- Top Navigation Bar -->
                    <div class="aw-top-nav">
                        <a class="aw-top-nav-item <?php echo($main_section == 'settings' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=general'); ?>">
                            <span class="dashicons dashicons-admin-settings"></span>
                            Pengaturan
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'custom_tarif' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=custom_tarif'); ?>">
                            <span class="dashicons dashicons-tag"></span>
                            Tarif Custom
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'subsidi_ongkir' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=subsidi_ongkir'); ?>">
                            <span class="dashicons dashicons-money"></span>
                            Subsidi Ongkir
                        </a>
                        <a class="aw-top-nav-item <?php echo($main_section == 'integration' ? 'active' : ''); ?>"
                           href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=integration'); ?>">
                            <span class="dashicons dashicons-admin-plugins"></span>
                            Integrasi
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
                                <?php
                                // Determine if PRO badges should be shown
                                $license_validation = aw_shipping_validate_get_license();
                                $show_pro_badge = empty($license_validation) ||
                                                 (is_array($license_validation) &&
                                                  (!isset($license_validation['type']) || $license_validation['type'] === 'free'));
                                ?>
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
                                                <span class="aw-menu-title">INTERNATIONAL<?php if ($show_pro_badge) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Opsi pengiriman global</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'instant' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=instant'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-bolt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">INSTANT<?php if ($show_pro_badge) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Pengiriman hari yang sama</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'insurance' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=insurance'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-shield-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">ASURANSI<?php if ($show_pro_badge) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Lindungi pengiriman</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'check_ongkir' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=check_ongkir'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-calculator"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">CEK ONGKIR TAB<?php if ($show_pro_badge) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Kalkulator ongkir</span>
                                            </div>
                                        </a>
                                    </li>
                                    <li class="<?php echo($tab == 'tracking' ? 'active' : ''); ?> premium-item">
                                        <a href="<?php echo admin_url('admin.php?page=agenwebsite_shipping&tab=tracking'); ?>">
                                            <span class="aw-menu-icon"><i class="fas fa-map-marker-alt"></i></span>
                                            <div class="aw-menu-content">
                                                <span class="aw-menu-title">TRACKING<?php if ($show_pro_badge) : ?> <span class="aw-pro-badge">PRO</span><?php endif; ?></span>
                                                <span class="aw-menu-desc">Lacak paket</span>
                                            </div>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            
                            <!-- Main Content Area -->
                            <div class="aw-content-area">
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
                        </div>
                        <?php elseif ($tab === 'custom_tarif') : ?>
                            <?php 
                            $is_premium = true;
                            require_once aw_shipping_plugin_path() . '/views/settings/settings-custom-tariff.php'; 
                            ?>
                        <?php elseif ($tab === 'subsidi_ongkir') : ?>
                            <?php 
                            $is_premium = true;
                            require_once aw_shipping_plugin_path() . '/views/settings/settings-subsidi-ongkir.php'; 
                            ?>
                        <?php elseif ($tab === 'integration') : ?>
                            <?php require_once aw_shipping_plugin_path() . '/views/settings/settings-integration.php'; ?>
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
                            <button type="button" class="aw-button aw-button-primary" onclick="window.open('https://www.agenwebsite.com/products/agenwebsite-shipping/?utm_source=wp-admin&utm_medium=plugin&utm_campaign=aw-shipping&utm_content=display-mode', '_blank')">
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
                        'default' => 'yes',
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
                    'display_mode' => [
                        'id' => 'display_mode',
                        'title' => 'Mode Tampilan Ongkir',
                        'type' => 'select',
                        'default' => 'by_speed',
                        'options' => [
                            'by_speed' => 'Urutkan berdasarkan Kecepatan Pengiriman' . ($validation['type'] == 'free' ? ' (PRO)' : ''),
                            'grouped' => 'Kelompokkan berdasarkan Kurir' . ($validation['type'] == 'free' ? ' (PRO)' : ''),
                            'by_price' => 'Urutkan berdasarkan Harga' . ($validation['type'] == 'free' ? ' (PRO)' : ''),
                            'flat' => 'Daftar Sederhana (Default)',
                        ],
                        'description' => $validation['type'] == 'free'
                            ? 'Pilih bagaimana opsi pengiriman ditampilkan di halaman checkout. <strong>Mode tampilan lanjutan (Kecepatan, Kurir, Harga) hanya tersedia untuk lisensi PRO.</strong> Lisensi FREE hanya dapat menggunakan mode Daftar Sederhana.'
                            : 'Pilih bagaimana opsi pengiriman ditampilkan di halaman checkout.',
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
                        'description' => ''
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
                        'label' => 'Aktifkan ke semua produk',
                        'default' => 'no',
                        'description' => 'Dengan mencentang ini, maka semua produk yang ada akan diasuransikan dan pengaturan di metapost akan diabaikan.',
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
                        'description' => 'Pilih apakah asuransi wajib atau opsional untuk produk.',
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
    }

    new AWShipping_Settings();

endif;