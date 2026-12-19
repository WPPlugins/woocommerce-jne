<?php
/**
 * Setup Wizard Class
 *
 * @package AgenWebsite_Shipping
 * @since 2.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AWShipping_Setup_Wizard class.
 */
class AWShipping_Setup_Wizard {
    
    /**
     * Current step
     *
     * @var string
     */
    private $step = '';
    
    /**
     * Steps for the wizard
     *
     * @var array
     */
    private $steps = array();
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'admin_menus'));
        add_action('admin_init', array($this, 'setup_wizard'));
        add_action('admin_notices', array($this, 'setup_wizard_notice'));
        add_action('wp_ajax_aw_wizard_save_step', array($this, 'save_step'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    /**
     * Add admin menus/screens
     */
    public function admin_menus() {
        add_dashboard_page('', '', 'manage_options', 'aw-setup', '');
    }
    
    /**
     * Show the setup wizard
     */
    public function setup_wizard() {
        if (empty($_GET['page']) || 'aw-setup' !== $_GET['page']) {
            return;
        }
        
        // admin_init also fires on admin-ajax.php and admin-post.php, which do not require
        // a login first, so check access here rather than relying on the menu capability.
        if (wp_doing_ajax()) {
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('Anda tidak memiliki izin untuk mengakses halaman ini.', 'agenwebsite-shipping'),
                '',
                array('response' => 403)
            );
        }

        $this->steps = array(
            'welcome' => array(
                'name' => __('Selamat Datang', 'agenwebsite-shipping'),
                'view' => array($this, 'welcome_step'),
                'handler' => '',
            ),
            'license-selection' => array(
                'name' => __('Pilih Paket', 'agenwebsite-shipping'),
                'view' => array($this, 'license_selection_step'),
                'handler' => array($this, 'license_selection_save'),
            ),
            'setup' => array(
                'name' => __('Setup & Aktivasi', 'agenwebsite-shipping'),
                'view' => array($this, 'setup_step'),
                'handler' => array($this, 'setup_save'),
            ),
            'services' => array(
                'name' => __('Pilih Layanan', 'agenwebsite-shipping'),
                'view' => array($this, 'services_step'),
                'handler' => array($this, 'services_save'),
            ),
            'smart-analysis' => array(
                'name' => __('Fitur Resi', 'agenwebsite-shipping'),
                'view' => array($this, 'smart_analysis_step'),
                'handler' => '',
            ),
            'analysis-result' => array(
                'name' => __('Status Aktivasi', 'agenwebsite-shipping'),
                'view' => array($this, 'analysis_result_step'),
                'handler' => '',
            ),
            'cross-sell' => array(
                'name' => __('Fitur Lainnya', 'agenwebsite-shipping'),
                'view' => array($this, 'cross_sell_step'),
                'handler' => '',
            ),
        );

        $this->step = isset($_GET['step']) ? sanitize_key($_GET['step']) : current(array_keys($this->steps));
        
        if (!empty($_POST['save_step']) && isset($this->steps[$this->step]['handler'])) {
            check_admin_referer('aw-setup');
            call_user_func($this->steps[$this->step]['handler']);
        }
        
        ob_start();
        $this->setup_wizard_header();
        $this->setup_wizard_steps();
        $this->setup_wizard_content();
        $this->setup_wizard_footer();
        exit;
    }
    
    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts($hook) {
        // Only enqueue on the wizard page
        if (empty($_GET['page']) || 'aw-setup' !== $_GET['page']) {
            return;
        }
        
        // Initialize steps if not already done
        if (empty($this->steps)) {
            $this->steps = array(
                'welcome' => array(
                    'name' => __('Selamat Datang', 'agenwebsite-shipping'),
                    'view' => array($this, 'welcome_step'),
                    'handler' => '',
                ),
                'license-selection' => array(
                    'name' => __('Pilih Paket', 'agenwebsite-shipping'),
                    'view' => array($this, 'license_selection_step'),
                    'handler' => array($this, 'license_selection_save'),
                ),
                'setup' => array(
                    'name' => __('Setup & Aktivasi', 'agenwebsite-shipping'),
                    'view' => array($this, 'setup_step'),
                    'handler' => array($this, 'setup_save'),
                ),
                'services' => array(
                    'name' => __('Pilih Layanan', 'agenwebsite-shipping'),
                    'view' => array($this, 'services_step'),
                    'handler' => array($this, 'services_save'),
                ),
                'smart-analysis' => array(
                    'name' => __('Fitur Resi', 'agenwebsite-shipping'),
                    'view' => array($this, 'smart_analysis_step'),
                    'handler' => '',
                ),
                'analysis-result' => array(
                    'name' => __('Status Aktivasi', 'agenwebsite-shipping'),
                    'view' => array($this, 'analysis_result_step'),
                    'handler' => '',
                ),
                'cross-sell' => array(
                    'name' => __('Fitur Lainnya', 'agenwebsite-shipping'),
                    'view' => array($this, 'cross_sell_step'),
                    'handler' => '',
                ),
            );
        }

        // Set current step if not already set
        if (empty($this->step)) {
            $this->step = isset($_GET['step']) ? sanitize_key($_GET['step']) : 'welcome';
        }
        
        wp_enqueue_style('aw-admin', aw_shipping_plugin_url() . '/assets/css/admin.css', array(), aw_shipping_asset_version('assets/css/admin.css'));
        wp_enqueue_style('aw-wizard', aw_shipping_plugin_url() . '/assets/css/wizard.css', array(), aw_shipping_asset_version('assets/css/wizard.css'));
        wp_enqueue_script('aw-wizard', aw_shipping_plugin_url() . '/assets/js/wizard.js', array('jquery'), aw_shipping_asset_version('assets/js/wizard.js'), true);
        
        wp_localize_script('aw-wizard', 'aw_wizard', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aw-wizard-nonce'),
            'shipping_nonce' => wp_create_nonce('aw_shipping_nonce'),
            'steps' => array_keys($this->steps),
            'current_step' => $this->step,
            'i18n' => array(
                'error' => __('An error occurred. Please try again.', 'agenwebsite-shipping'),
                'saving' => __('Saving...', 'agenwebsite-shipping'),
                'saved' => __('Saved!', 'agenwebsite-shipping'),
                'select_city' => __('Pilih kota...', 'agenwebsite-shipping'),
            ),
        ));
    }
    
    /**
     * Setup wizard header
     */
    public function setup_wizard_header() {
        set_current_screen();
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta name="viewport" content="width=device-width, initial-scale=1.0" />
            <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
            <title><?php esc_html_e('AgenWebsite Shipping Setup', 'agenwebsite-shipping'); ?></title>
            <?php
            // WordPress defines the global `ajaxurl` in wp-admin/admin-header.php, which this
            // standalone page never loads. Other plugins' admin scripts assume it exists:
            // Polylang's jQuery.ajaxPrefilter reads it on every request, threw
            // "ReferenceError: ajaxurl is not defined" and so stopped every wizard AJAX call
            // (license activation hung on "Memverifikasi..."). Same value as core (relative
            // URL), printed before any hook below can output a script, and never overwrites
            // an ajaxurl that is already set.
            wp_print_inline_script_tag(
                'window.ajaxurl = window.ajaxurl || ' . wp_json_encode(admin_url('admin-ajax.php', 'relative')) . ';'
            );
            ?>
            <?php do_action('admin_enqueue_scripts'); ?>
            <?php do_action('admin_print_styles'); ?>
            <?php do_action('admin_head'); ?>
        </head>
        <body class="aw-setup wp-core-ui">
        <?php
    }
    
    /**
     * Setup wizard footer
     */
    public function setup_wizard_footer() {
        ?>
            <?php do_action('admin_print_footer_scripts'); ?>
        </body>
        </html>
        <?php
    }
    
    /**
     * Setup wizard steps
     */
    public function setup_wizard_steps() {
        $output_steps = $this->steps;
        ?>
        <div class="aw-setup-wizard">
            <div class="aw-setup-wizard-header">
                <h1 class="aw-setup-wizard-logo">
                    <img src="<?php echo esc_url(aw_shipping_plugin_url() . '/assets/images/logo.png'); ?>" alt="AgenWebsite Shipping" />
                </h1>
            </div>
            <ul class="aw-setup-wizard-steps">
                <?php foreach ($output_steps as $step_key => $step) : ?>
                    <li class="<?php
                        if ($step_key === $this->step) {
                            echo 'active';
                        } elseif (array_search($this->step, array_keys($this->steps)) > array_search($step_key, array_keys($this->steps))) {
                            echo 'done';
                        }
                    ?>">
                        <span class="step-number"><?php echo array_search($step_key, array_keys($this->steps)) + 1; ?></span>
                        <span class="step-name"><?php echo esc_html($step['name']); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php
    }
    
    /**
     * Setup wizard content
     */
    public function setup_wizard_content() {
        ?>
        <div class="aw-setup-wizard-content">
            <form method="post" class="aw-setup-wizard-form">
                <?php
                wp_nonce_field('aw-setup');
                if (!empty($this->steps[$this->step]['view'])) {
                    call_user_func($this->steps[$this->step]['view']);
                }
                ?>
            </form>
        </div>
        </div>
        <?php
    }
    
    /**
     * Display admin notice to run setup wizard
     */
    public function setup_wizard_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Always show if no license exists
        $license = aw_shipping_license();
        if (!empty($license) && get_option('aw_shipping_wizard_completed')) {
            return;
        }
        
        if (isset($_GET['page']) && 'aw-setup' === $_GET['page']) {
            return;
        }
        
        // Cannot hide notice if no license
        if (empty($license)) {
            ?>
            <div class="notice notice-error">
                <p>
                    <strong><?php esc_html_e('AgenWebsite Shipping Memerlukan Aktivasi!', 'agenwebsite-shipping'); ?></strong>
                    <?php esc_html_e('Plugin tidak dapat digunakan tanpa lisensi yang valid. Silakan selesaikan setup wizard untuk mengaktifkan plugin.', 'agenwebsite-shipping'); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url(admin_url('index.php?page=aw-setup')); ?>" class="aw-button aw-button-primary aw-btn aw-btn-primary">
                        <?php esc_html_e('Mulai Setup Wizard', 'agenwebsite-shipping'); ?>
                    </a>
                </p>
            </div>
            <?php
            return;
        }
        
        // For users with license but haven't completed wizard
        if (isset($_GET['aw-hide-setup-notice']) && isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'aw_hide_setup_notice')) {
            update_option('aw_shipping_wizard_hidden', true);
            return;
        }
        
        if (get_option('aw_shipping_wizard_hidden')) {
            return;
        }

        // Only show welcome notice when no license is set
        $license = aw_shipping_license();
        if (!empty($license)) {
            return;
        }

        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e('Selamat datang di AgenWebsite Shipping!', 'agenwebsite-shipping'); ?></strong>
                <?php esc_html_e('Mari selesaikan konfigurasi shipping Anda. Hanya butuh 1 menit.', 'agenwebsite-shipping'); ?>
            </p>
            <p>
                <a href="<?php echo esc_url(admin_url('index.php?page=aw-setup')); ?>" class="aw-button aw-button-primary aw-btn aw-btn-primary">
                    <?php esc_html_e('Jalankan Setup Wizard', 'agenwebsite-shipping'); ?>
                </a>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg('aw-hide-setup-notice', '1'), 'aw_hide_setup_notice')); ?>" class="aw-button">
                    <?php esc_html_e('Lewati Setup', 'agenwebsite-shipping'); ?>
                </a>
            </p>
        </div>
        <?php
    }
    
    /**
     * Welcome step
     */
    public function welcome_step() {
        $wizard = $this; // Make $this available in included files
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-welcome.php';
    }
    
    /**
     * License selection step
     */
    public function license_selection_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-license-selection.php';
    }
    
    /**
     * Setup step - combines license activation, configuration, and courier selection
     */
    public function setup_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-setup.php';
    }
    
    /**
     * Services step - select and configure shipping services
     */
    public function services_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-services.php';
    }

    /**
     * Smart Analysis step
     */
    public function smart_analysis_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-smart-analysis.php';
    }

    /**
     * Analysis Result step
     */
    public function analysis_result_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-analysis-result.php';
    }

    /**
     * Cross-sell step — final screen showing other AgenWebsite plugins.
     */
    public function cross_sell_step() {
        $wizard = $this;
        include aw_shipping_plugin_path() . '/views/admin/wizard/step-cross-sell.php';
    }

    /**
     * Save license selection
     */
    public function license_selection_save() {
        if (!isset($_POST['license_type'])) {
            return;
        }
        
        $license_type = sanitize_text_field($_POST['license_type']);
        set_transient('aw_wizard_license_type', $license_type, HOUR_IN_SECONDS);
        
        wp_redirect($this->get_next_step_link());
        exit;
    }
    
    /**
     * Save setup - combines license, configuration, and courier selection
     */
    public function setup_save() {
        $options = aw_shipping_options();
        $has_error = false;
        
        // Check if license was already activated
        $existing_license = get_option('aw_shipping_license');
        $skip_license_validation = !empty($existing_license) && !empty($options['license']);
        
        // Validate license key only if not already activated
        if (!$skip_license_validation && empty($_POST['license_key'])) {
            set_transient('aw_wizard_license_error', 'Kode lisensi wajib diisi', 60);
            $has_error = true;
        }
        
        // Validate origin
        if (empty($_POST['origin'])) {
            set_transient('aw_wizard_config_error', 'Kota asal wajib dipilih', 60);
            $has_error = true;
        }
        
        // Validate zipcode
        $zipcode = isset($_POST['zipcode']) ? aw_shipping_sanitize_zipcode(wp_unslash($_POST['zipcode'])) : '';
        if (strlen($zipcode) !== 5) {
            set_transient('aw_wizard_config_error', 'Kode POS wajib diisi 5 digit angka', 60);
            $has_error = true;
        }
        
        // Validate courier selection
        if (empty($_POST['courier'])) {
            set_transient('aw_wizard_courier_error', 'Minimal pilih satu kurir', 60);
            $has_error = true;
        }
        
        if ($has_error) {
            wp_redirect(admin_url('index.php?page=aw-setup&step=setup'));
            exit;
        }
        
        // Save all settings
        if (!$skip_license_validation) {
            $options['license'] = sanitize_text_field($_POST['license_key']);
        }
        $options['origin'] = sanitize_text_field($_POST['origin']);
        $options['zipcode'] = $zipcode;
        $options['default_weight'] = isset($_POST['default_weight']) ? intval($_POST['default_weight']) : 1000;
        $options['force_legacy_checkout'] = (isset($_POST['force_legacy_checkout']) && $_POST['force_legacy_checkout'] === 'yes') ? 'yes' : 'no';
        $options['courier'] = array_map('sanitize_text_field', $_POST['courier']);

        update_option('aw_shipping_settings', $options);

        // Activate/undo the classic (legacy) checkout page swap per the wizard choice.
        aw_shipping_swap_checkout_pages($options['force_legacy_checkout'] === 'yes');
        delete_option('aw_shipping_pending_legacy_swap');

        // Skip license validation if already validated
        if ($skip_license_validation) {
            // License already validated, proceed to next step
            wp_redirect($this->get_next_step_link());
            exit;
        }
        
        // Validate license
        $validation = aw_shipping_validate_license($options);
        
        if ($validation && isset($validation['success']) && $validation['success']) {
            // Store the license validation result if successful
            if (isset($validation['result'])) {
                update_option('aw_shipping_license', $validation['result']);
            }
            
            // Check if free/lite license and more than 1 courier selected
            $license_data = $validation['result'];
            if (is_array($license_data) && isset($license_data['type']) && in_array($license_data['type'], ['free', 'lite']) && count($options['courier']) > 1) {
                // Keep only first courier for free license
                $options['courier'] = array_slice($options['courier'], 0, 1);
                update_option('aw_shipping_settings', $options);
            }
            
            // Redirect to services step
            wp_redirect($this->get_next_step_link());
            exit;
        } else {
            // License validation failed
            $error_message = isset($validation['message']) ? $validation['message'] : 'Kode lisensi tidak valid';
            set_transient('aw_wizard_license_error', $error_message, 60);
            wp_redirect(admin_url('index.php?page=aw-setup&step=setup'));
            exit;
        }
    }

    /**
     * Carry the merchant's "Boleh COD" choice (Pengaturan Umum > Layanan Kurir) over
     * when the wizard rewrites the services list; without it the row falls back to
     * the default of AWShipping_COD_Services.
     *
     * @param array $row     Service row being saved.
     * @param array $options Current aw_shipping_settings.
     * @return array
     */
    private function keep_service_cod_choice($row, $options) {
        if (empty($options['services']) || !is_array($options['services'])) {
            return $row;
        }
        foreach ($options['services'] as $saved) {
            if (is_array($saved) && isset($saved['courier_id'], $saved['cod']) && (string) $saved['courier_id'] === (string) $row['courier_id']) {
                $row['cod'] = ((string) $saved['cod'] === '1') ? '1' : '0';
                break;
            }
        }
        return $row;
    }

    /**
     * Save services configuration
     */
    public function services_save() {
        if (!isset($_POST['services'])) {
            set_transient('aw_wizard_services_error', 'Harap pilih minimal satu layanan', 60);
            wp_redirect(admin_url('index.php?page=aw-setup&step=services'));
            exit;
        }
        
        // Get current options
        $options = aw_shipping_options();
        
        // Save services configuration
        $services = array();
        if (isset($_POST['services']) && is_array($_POST['services'])) {
            foreach ($_POST['services'] as $service) {
                if (isset($service['enable']) && $service['enable'] == '1') {
                    $services[] = $this->keep_service_cod_choice(array(
                        'courier_id' => sanitize_text_field($service['courier_id']),
                        'courier' => sanitize_text_field($service['courier']),
                        'name' => sanitize_text_field($service['name']),
                        'extra_cost' => intval($service['extra_cost']),
                        'enable' => 1,
                        'is_premium' => intval($service['is_premium']),
                    ), $options);
                }
            }
        }
        
        // Ensure at least one service is enabled
        if (empty($services)) {
            set_transient('aw_wizard_services_error', 'Harap aktifkan minimal satu layanan pengiriman', 60);
            wp_redirect(admin_url('index.php?page=aw-setup&step=services'));
            exit;
        }
        
        // Save the services
        $options['services'] = $services;
        update_option('aw_shipping_settings', $options);

        // Redirect to plugin settings (wizard completed)
        wp_redirect($this->get_next_step_link());
        exit;
    }
    
    /**
     * Get next step link
     */
    public function get_next_step_link() {
        $keys = array_keys($this->steps);
        $current_index = array_search($this->step, $keys);
        $next_index = $current_index + 1;

        if (isset($keys[$next_index])) {
            // Use clean base URL to avoid HTML entity encoding issues
            $base_url = admin_url('index.php?page=aw-setup');
            return add_query_arg('step', $keys[$next_index], $base_url);
        }

        // Mark wizard as completed
        update_option('aw_shipping_wizard_completed', true);

        return admin_url('admin.php?page=agenwebsite_shipping&tab=general');
    }
    
    /**
     * Save step via AJAX
     */
    public function save_step() {
        if (!check_ajax_referer('aw-wizard-nonce', 'nonce', false)) {
            wp_send_json_error('Invalid nonce');
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $step = isset($_POST['step']) ? sanitize_text_field($_POST['step']) : '';
        $data = isset($_POST['data']) ? $_POST['data'] : array();
        
        // Process step data
        switch ($step) {
            case 'license-selection':
                set_transient('aw_wizard_license_type', sanitize_text_field($data['license_type']), HOUR_IN_SECONDS);
                break;
            
            case 'license-activation-selection':
                // Handle license activation from license selection step
                if (empty($data['license_key'])) {
                    wp_send_json_error('Kode lisensi wajib diisi');
                    return;
                }
                
                $options = aw_shipping_options();
                $options['license'] = sanitize_text_field($data['license_key']);
                
                // Also store origin and zipcode temporarily for validation
                $temp_options = array(
                    'license' => $options['license'],
                    'origin' => $options['origin'] ?? 'jakarta',
                    'zipcode' => $options['zipcode'] ?? '10110'
                );
                
                // Validate license
                $validation = aw_shipping_validate_license($temp_options);
                
                if ($validation && isset($validation['success']) && $validation['success']) {
                    // Store the license in settings
                    update_option('aw_shipping_settings', $options);
                    
                    // Store the license validation result
                    if (isset($validation['result'])) {
                        update_option('aw_shipping_license', $validation['result']);
                    }
                    
                    // Set license type for next step
                    set_transient('aw_wizard_license_type', 'existing', HOUR_IN_SECONDS);
                    
                    wp_send_json_success(array(
                        'message' => 'Lisensi berhasil diaktivasi',
                        'next_step' => 'setup'
                    ));
                } else {
                    $error_msg = 'Kode lisensi tidak valid atau telah kedaluwarsa';
                    if (isset($validation['message'])) {
                        $error_msg = $validation['message'];
                    }
                    wp_send_json_error($error_msg);
                }
                return;
                break;
                
            case 'setup':
                // Validate all required fields
                if (empty($data['license_key'])) {
                    wp_send_json_error('Kode lisensi wajib diisi');
                    return;
                }
                if (empty($data['origin'])) {
                    wp_send_json_error('Kota asal wajib dipilih');
                    return;
                }
                $zipcode = aw_shipping_sanitize_zipcode($data['zipcode'] ?? '');
                if (strlen($zipcode) !== 5) {
                    wp_send_json_error('Kode POS wajib diisi 5 digit angka');
                    return;
                }
                if (empty($data['courier'])) {
                    wp_send_json_error('Minimal pilih satu kurir');
                    return;
                }
                
                // Save all settings
                $options = aw_shipping_options();
                $options['license'] = sanitize_text_field($data['license_key']);
                $options['origin'] = sanitize_text_field($data['origin']);
                $options['zipcode'] = $zipcode;
                $options['default_weight'] = isset($data['default_weight']) ? intval($data['default_weight']) : 1000;
                $options['force_legacy_checkout'] = (isset($data['force_legacy_checkout']) && $data['force_legacy_checkout'] === 'yes') ? 'yes' : 'no';
                $options['courier'] = array_map('sanitize_text_field', $data['courier']);

                update_option('aw_shipping_settings', $options);

                // Activate/undo the classic (legacy) checkout page swap per the wizard choice.
                aw_shipping_swap_checkout_pages($options['force_legacy_checkout'] === 'yes');
                delete_option('aw_shipping_pending_legacy_swap');

                // Validate license
                $validation = aw_shipping_validate_license($options);
                
                if ($validation && isset($validation['success']) && $validation['success']) {
                    // Store the license validation result if successful
                    if (isset($validation['result'])) {
                        update_option('aw_shipping_license', $validation['result']);
                    }
                    
                    // Check if free/lite license and more than 1 courier selected
                    $license_data = $validation['result'];
                    if (is_array($license_data) && isset($license_data['type']) && in_array($license_data['type'], ['free', 'lite']) && count($options['courier']) > 1) {
                        // Keep only first courier for free/lite license
                        $options['courier'] = array_slice($options['courier'], 0, 1);
                        update_option('aw_shipping_settings', $options);
                    }
                } else {
                    // License validation failed
                    $error_message = isset($validation['message']) ? $validation['message'] : 'Kode lisensi tidak valid';
                    wp_send_json_error($error_message);
                    return;
                }
                break;
                
            case 'services':
                // Validate services selection
                if (empty($data['services']) || !is_array($data['services'])) {
                    wp_send_json_error('Harap pilih minimal satu layanan');
                    return;
                }
                
                // Count enabled services
                $enabled_count = 0;
                foreach ($data['services'] as $service) {
                    if (isset($service['enable']) && $service['enable'] == '1') {
                        $enabled_count++;
                    }
                }
                
                if ($enabled_count === 0) {
                    wp_send_json_error('Harap aktifkan minimal satu layanan pengiriman');
                    return;
                }
                
                // Save services configuration
                $options = aw_shipping_options();
                $services = array();
                
                foreach ($data['services'] as $service) {
                    if (isset($service['enable']) && $service['enable'] == '1') {
                        $services[] = $this->keep_service_cod_choice(array(
                            'courier_id' => sanitize_text_field($service['courier_id']),
                            'courier' => sanitize_text_field($service['courier']),
                            'name' => sanitize_text_field($service['name']),
                            'extra_cost' => intval($service['extra_cost']),
                            'enable' => 1,
                            'is_premium' => intval($service['is_premium']),
                        ), $options);
                    }
                }
                
                $options['services'] = $services;
                update_option('aw_shipping_settings', $options);
                break;
        }
        
        // Get next step
        $keys = array_keys($this->steps);
        $current_index = array_search($step, $keys);
        $next_index = $current_index + 1;
        
        if (isset($keys[$next_index])) {
            wp_send_json_success(array(
                'next_step' => $keys[$next_index],
            ));
        } else {
            // Wizard completed
            update_option('aw_shipping_wizard_completed', true);
            wp_send_json_success(array(
                'redirect' => admin_url('admin.php?page=agenwebsite_shipping&tab=general'),
            ));
        }
    }
}

// Initialize the wizard
new AWShipping_Setup_Wizard();