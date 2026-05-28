<?php
/**
 *
 * @link                https://www.agenwebsite.com
 * @since               1.0.0
 * @package             AgenWebsite Shipping
 *
 * @wordpress-plugin
 * Plugin Name:         AgenWebsite Shipping - Plugin Ongkos Kirim Semua Kurir di Indonesia
 * Plugin URI:          https://www.agenwebsite.com/products/agenwebsite-shipping
 * Description:         Plugin untuk WooCommerce dengan penambahan metode shipping di Indonesia.
 * Version:             9.2.19
 * Author:              AgenWebsite
 * Author URI:          https://www.agenwebsite.com
 * License:             GPL-2.0+
 * License URI:         http://www.gnu.org/licenses/gpl-2.0.txt
 * WC requires at least: 9.0.0
 * WC tested up to: 10.1
 */

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

/**
 * API URL constant - single source of truth for all API calls
 */
define('AW_SHIPPING_API_URL', 'https://api-v2.agenwebsite.com/v2');

/**
 * Plugin version constant - single source of truth for version
 */
define('AW_SHIPPING_VERSION', '1.0.4');

/**
 * Retreive plugin url
 *
 * @access  public
 * @return  string  Plugin URL with plugin slug
 * @since   1.0.0
 */
function aw_shipping_plugin_url()
{
    return untrailingslashit(plugins_url('/', __FILE__));
}

/**
 * Retreive plugin path directory
 *
 * @access  public
 * @return  string  Plugin directory
 * @since   1.0.0
 */
function aw_shipping_plugin_path()
{
    return __DIR__;
}

/**
 * Retreive plugin file
 *
 * @access  public
 * @return  string  Plugin file
 * @since   1.0.0
 */
function aw_shipping_plugin_file()
{
    return __FILE__;
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'aw_shipping_settings_links');
function aw_shipping_settings_links($links)
{
    $plugin_links = array(
        '<a href="' . admin_url('admin.php?page=agenwebsite_shipping') . '">' . __('Settings', 'agenwebsite-shipping') . '</a>',
    );

    return array_merge($plugin_links, $links);
}

function aw_shipping_is_edit_address_page()
{
    return is_account_page() && is_wc_endpoint_url('edit-address');
}

add_action('wp_enqueue_scripts', 'aw_shipping_enqueue_scripts', 10);
function aw_shipping_enqueue_scripts()
{
    if (is_checkout() || is_cart() || aw_shipping_is_edit_address_page()) {
        wp_enqueue_style('aw-shipping', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping.css', array(), AW_SHIPPING_VERSION, 'all');
        wp_enqueue_script('aw-shipping', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping.js', array('jquery'), AW_SHIPPING_VERSION, true);

        $options = aw_shipping_options();

        // Get license type
        $license_data = get_option('aw_shipping_license', '');
        $license_type = 'free'; // Default to free
        if (!empty($license_data) && is_array($license_data) && isset($license_data['type'])) {
            $license_type = $license_data['type'];
        }

        $localize = [
            'ajax_url' => admin_url('admin-ajax.php'),
            'public_api_url' => esc_url_raw('https://api-public.agenwebsite.com'),
            '_wpnonce' => wp_create_nonce('aw_shipping_nonce'),
            'enable_province_filter' => $options['enable_province_filter'] ?? 'no',
            'enable_city_popup' => $options['enable_city_popup'] ?? 'yes',
            'city_popup_search_position' => $options['city_popup_search_position'] ?? 'top',
            'display_mode' => $options['display_mode'] ?? 'grouped',
            'license_type' => $license_type,
            'page_context' => aw_shipping_is_edit_address_page() ? 'my_account' : (is_checkout() ? 'checkout' : 'cart'),
            'debug' => defined('WP_DEBUG') && WP_DEBUG,
            'i18n' => [
                // City Popup
                'popup_title' => $options['lang_popup_title'] ?? 'Pilih Lokasi',
                'popup_search' => $options['lang_popup_search'] ?? 'Ketik nama kota atau kecamatan...',
                'popup_loading' => $options['lang_popup_loading'] ?? 'Mencari lokasi...',
                'popup_no_results' => $options['lang_popup_no_results'] ?? 'Tidak ada hasil yang ditemukan. Coba dengan kata kunci lain.',
                'popup_error' => $options['lang_popup_error'] ?? 'Terjadi kesalahan saat mencari lokasi. Silakan coba lagi.',
                // Shipping Display
                'shipping_header' => $options['lang_shipping_header'] ?? 'Pilih Metode Pengiriman',
                'speed_instant' => $options['lang_speed_instant'] ?? 'Instan',
                'speed_sameday' => $options['lang_speed_sameday'] ?? 'Sameday',
                'speed_express' => $options['lang_speed_express'] ?? 'Express',
                'speed_regular' => $options['lang_speed_regular'] ?? 'Regular',
                'speed_kargo' => $options['lang_speed_kargo'] ?? 'Kargo/Trucking',
                'price_cheap' => $options['lang_price_cheap'] ?? 'Ekonomis (< Rp10.000)',
                'price_standard' => $options['lang_price_standard'] ?? 'Standar (Rp10.000 - Rp20.000)',
                'price_priority' => $options['lang_price_priority'] ?? 'Prioritas (> Rp20.000)',
                'service_count' => $options['lang_service_count'] ?? 'layanan',
                'option_count' => $options['lang_option_count'] ?? 'opsi',
                // Insurance
                'insurance_label' => !empty($options['lang_insurance_label']) ? $options['lang_insurance_label'] : ($options['insurance_checkout_label'] ?? 'Asuransi Pengiriman'),
                'insurance_product' => $options['lang_insurance_product'] ?? 'Asuransi Produk',
                'insurance_required' => $options['lang_insurance_required'] ?? 'Wajib',
                'insurance_optional' => $options['lang_insurance_optional'] ?? 'Opsional',
                'insurance_error' => $options['lang_insurance_error'] ?? 'Gagal memperbarui asuransi. Silakan coba lagi.',
                // Tracking
                'tracking_button' => $options['lang_tracking_button'] ?? 'Lacak Resi',
                'tracking_label' => $options['lang_tracking_label'] ?? 'Nomor Resi',
                'tracking_error' => $options['lang_tracking_error'] ?? 'Terjadi kesalahan silahkan coba kembali.',
                // Subsidy
                'subsidy_label' => $options['lang_subsidy_label'] ?? 'Subsidi Ongkir',
                // General
                'general_error' => $options['lang_general_error'] ?? 'Terjadi kesalahan. Silakan coba lagi.',
            ]
        ];
        wp_localize_script('aw-shipping', 'aw_shipping', $localize);
    }
}

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

require_once 'includes/agenwebsite-menu-helper.php';
add_action('admin_menu', 'agenwebsite_register_parent_menu', 5);

require_once 'includes/function-shipping.php';
require_once 'includes/class-settings.php';
require_once 'includes/class-woocommerce-frontend.php';
require_once 'includes/class-api.php';
require_once 'includes/class-ajax.php';
require_once 'includes/class-insurance.php';
require_once 'includes/class-check-ongkir.php';
require_once 'includes/class-tracking.php';
require_once 'includes/class-instant-courier.php';
require_once 'includes/class-custom-tariff.php';
require_once 'includes/class-shipping-subsidy.php';
require_once 'includes/class-wallet.php';
require_once 'includes/class-fulfillment-orders.php';
require_once 'includes/class-fulfillment-ajax.php';
require_once 'includes/class-fulfillment-label.php';
require_once 'includes/class-fulfillment-packing-slip.php';
require_once 'includes/class-awb-callback.php';
require_once 'includes/class-api-logger.php';
require_once 'includes/class-smart-analysis.php';
require_once 'includes/class-cross-sell.php';

// Include setup wizard
if (is_admin()) {
    require_once 'includes/admin/class-awshipping-setup-wizard.php';
}

// Plugin activation hook
register_activation_hook(__FILE__, 'aw_shipping_activate');
function aw_shipping_activate()
{
    // Set flag for first time activation
    add_option('aw_shipping_do_activation_redirect', true);

    // Clear any previous wizard completion flag on fresh install
    $existing_options = get_option('aw_shipping_settings');
    if (empty($existing_options)) {
        delete_option('aw_shipping_wizard_completed');
        delete_option('aw_shipping_wizard_hidden');
    }

    // Create custom tariffs table
    aw_shipping_create_custom_tariffs_table();

    // Create shipping subsidies table
    aw_shipping_create_shipping_subsidies_table();
}

// Create custom tariffs database table
function aw_shipping_create_custom_tariffs_table() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'awshipping_custom_tariffs';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id int(11) NOT NULL AUTO_INCREMENT,
        name varchar(255) NOT NULL,
        province varchar(255) NOT NULL,
        city varchar(255) DEFAULT NULL,
        district longtext DEFAULT NULL,
        products longtext DEFAULT NULL,
        shipping_cost longtext NOT NULL,
        weight_multiplier tinyint(1) DEFAULT 0,
        status tinyint(1) DEFAULT 1,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY province_city_district (province, city(100))
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

// Create shipping subsidies database table
function aw_shipping_create_shipping_subsidies_table() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'awshipping_shipping_subsidies';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id int(11) NOT NULL AUTO_INCREMENT,
        name varchar(255) NOT NULL,
        province varchar(255) NOT NULL,
        city varchar(255) DEFAULT NULL,
        district longtext DEFAULT NULL,
        products longtext DEFAULT NULL,
        max_discount decimal(10,2) NOT NULL DEFAULT 0.00,
        status tinyint(1) DEFAULT 1,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY province_city_district (province, city(100))
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

/**
 * Migrate database tables to add products column
 *
 * @since 2.4.0
 */
function aw_shipping_migrate_tables_v240() {
    global $wpdb;

    $db_version = get_option('aw_shipping_db_version', '1.0.0');

    // Skip if already migrated
    if (version_compare($db_version, '2.4.0', '>=')) {
        return;
    }

    // Add products column to custom_tariffs table
    $tariffs_table = $wpdb->prefix . 'awshipping_custom_tariffs';
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$tariffs_table}` LIKE 'products'");
    if (empty($column_exists)) {
        $wpdb->query("ALTER TABLE `{$tariffs_table}` ADD COLUMN `products` longtext DEFAULT NULL AFTER `district`");
    }

    // Add products column to shipping_subsidies table
    $subsidies_table = $wpdb->prefix . 'awshipping_shipping_subsidies';
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$subsidies_table}` LIKE 'products'");
    if (empty($column_exists)) {
        $wpdb->query("ALTER TABLE `{$subsidies_table}` ADD COLUMN `products` longtext DEFAULT NULL AFTER `district`");
    }

    // Update db version
    update_option('aw_shipping_db_version', '2.4.0');
}

/**
 * Check table structure and return status
 *
 * @param string $table_type 'custom_tariffs' or 'shipping_subsidies'
 * @return array Status info
 * @since 2.4.0
 */
function aw_shipping_check_table_structure($table_type) {
    global $wpdb;

    $table_name = $wpdb->prefix . 'awshipping_' . $table_type;
    $result = array(
        'exists' => false,
        'has_products_column' => false,
        'status' => 'missing',
        'message' => ''
    );

    // Check if table exists
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_name}'");
    if (!$table_exists) {
        $result['message'] = 'Tabel tidak ditemukan';
        return $result;
    }

    $result['exists'] = true;

    // Check if products column exists
    $columns = $wpdb->get_results("SHOW COLUMNS FROM `{$table_name}`");
    foreach ($columns as $column) {
        if ($column->Field === 'products') {
            $result['has_products_column'] = true;
            break;
        }
    }

    if ($result['has_products_column']) {
        $result['status'] = 'ok';
        $result['message'] = 'Struktur tabel sudah benar';
    } else {
        $result['status'] = 'missing_column';
        $result['message'] = 'Kolom products belum ada';
    }

    return $result;
}

/**
 * Add missing products column to a table
 *
 * @param string $table_type 'custom_tariffs' or 'shipping_subsidies'
 * @return bool Success status
 * @since 2.4.0
 */
function aw_shipping_add_products_column($table_type) {
    global $wpdb;

    $table_name = $wpdb->prefix . 'awshipping_' . $table_type;

    // Check if column already exists
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$table_name}` LIKE 'products'");
    if (!empty($column_exists)) {
        return true; // Already exists
    }

    $result = $wpdb->query("ALTER TABLE `{$table_name}` ADD COLUMN `products` longtext DEFAULT NULL AFTER `district`");

    return $result !== false;
}

/**
 * Recreate table with fresh schema (drops existing data!)
 *
 * @param string $table_type 'custom_tariffs' or 'shipping_subsidies'
 * @return bool Success status
 * @since 2.4.0
 */
function aw_shipping_recreate_table($table_type) {
    global $wpdb;

    $table_name = $wpdb->prefix . 'awshipping_' . $table_type;

    // Drop the table
    $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");

    // Recreate with fresh schema
    if ($table_type === 'custom_tariffs') {
        aw_shipping_create_custom_tariffs_table();
    } else {
        aw_shipping_create_shipping_subsidies_table();
    }

    return true;
}

// Activation redirect
add_action('admin_init', 'aw_shipping_activation_redirect');
function aw_shipping_activation_redirect()
{
    if (get_option('aw_shipping_do_activation_redirect', false)) {
        delete_option('aw_shipping_do_activation_redirect');

        // Don't redirect on multisite or bulk activation
        if (is_network_admin() || isset($_GET['activate-multi'])) {
            return;
        }

        // Don't redirect if the user doesn't have proper permissions
        if (!current_user_can('manage_options')) {
            return;
        }

        // Only redirect if no license is set
        $license = aw_shipping_license();
        if (empty($license)) {
            wp_safe_redirect(admin_url('index.php?page=aw-setup'));
            exit;
        }
    }
}

// Run database migrations on admin init
add_action('admin_init', 'aw_shipping_run_migrations');
function aw_shipping_run_migrations() {
    aw_shipping_migrate_tables_v240();
}