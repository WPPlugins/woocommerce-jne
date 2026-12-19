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
 * Version:             9.3.1
 * Author:              AgenWebsite
 * Author URI:          https://www.agenwebsite.com
 * License:             GPL-2.0+
 * License URI:         http://www.gnu.org/licenses/gpl-2.0.txt
 * WC requires at least: 9.0.0
 * WC tested up to: 11.2.1
 */

if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

/**
 * API URL constant - single source of truth for all API calls
 */
// Overridable from wp-config.php (e.g. a staging store pointing at a staging API).
if (!defined('AW_SHIPPING_API_URL')) {
    define('AW_SHIPPING_API_URL', 'https://api-v2.agenwebsite.com/v2');
}

/**
 * Plugin version constant. Keep it equal to the header Version above, on both release
 * channels (wordpress.org woocommerce-jne and the commercial build).
 *
 * It busts the cache of every enqueued CSS/JS file and is sent to api-core as the
 * plugin-version header and the fulfillment `version` body field, which api-core
 * compares against AGENWEBSITE_MIN_PLUGIN_VERSION. It is not a migration watermark:
 * table migrations use their own aw_shipping_db_version option.
 */
define('AW_SHIPPING_VERSION', '9.3.1');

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
        wp_enqueue_style('aw-shipping', aw_shipping_plugin_url() . '/assets/css/agenwebsite-shipping.css', array(), aw_shipping_asset_version('assets/css/agenwebsite-shipping.css'), 'all');
        wp_enqueue_script('aw-shipping', aw_shipping_plugin_url() . '/assets/js/agenwebsite-shipping.js', array('jquery'), aw_shipping_asset_version('assets/js/agenwebsite-shipping.js'), true);

        // Merchant palette for the shipping selector (Customize Checkout > Warna).
        // Overrides the stylesheet's default design tokens.
        wp_add_inline_style('aw-shipping', aw_shipping_checkout_palette_css());

        // Checkout-only: strip the Phone "(optional)" marker and add the required asterisk.
        // Loaded in the <head> (no deps) so its MutationObserver catches the field the
        // instant it renders — no document-ready or AJAX wait.
        if (is_checkout()) {
            wp_enqueue_script('aw-shipping-customize-checkout', aw_shipping_plugin_url() . '/assets/js/customize-checkout.js', array(), aw_shipping_asset_version('assets/js/customize-checkout.js'), false);
        }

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
            // Customize Checkout values; locked defaults apply when the tab is locked (free).
            'enable_province_filter' => aw_shipping_checkout_option('enable_province_filter', 'no'),
            'enable_city_popup' => aw_shipping_checkout_option('enable_city_popup', 'yes'),
            'city_popup_search_position' => aw_shipping_checkout_option('city_popup_search_position', 'top'),
            'display_mode' => aw_shipping_checkout_option('display_mode', 'grouped'),
            'license_type' => $license_type,
            'page_context' => aw_shipping_is_edit_address_page() ? 'my_account' : (is_checkout() ? 'checkout' : 'cart'),
            'debug' => defined('WP_DEBUG') && WP_DEBUG,
            // Checkout Blocks: report payment-method changes so "Layanan yang boleh COD"
            // re-filters the rates (AWShipping_COD_Services). payment_method = the
            // session's choice when the page was rendered.
            'cod_sync' => [
                'namespace' => class_exists('AWShipping_COD_Services') ? AWShipping_COD_Services::BLOCKS_NAMESPACE : '',
                'payment_method' => (function_exists('WC') && WC()->session && is_scalar(WC()->session->get('chosen_payment_method'))) ? (string) WC()->session->get('chosen_payment_method') : '',
            ],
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
                'group_other' => !empty($options['lang_group_other']) ? $options['lang_group_other'] : 'Lainnya',
                'cheapest' => $options['lang_cheapest'] ?? 'Termurah',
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
require_once 'includes/class-license-fallback.php';
require_once 'includes/class-ajax.php';
require_once 'includes/class-insurance.php';
require_once 'includes/class-check-ongkir.php';
require_once 'includes/class-tracking.php';
require_once 'includes/class-instant-courier.php';
require_once 'includes/class-custom-tariff.php';
require_once 'includes/class-shipping-subsidy.php';
require_once 'includes/class-wallet.php';
require_once 'includes/class-fulfillment-orders.php';
require_once 'includes/class-fulfillment-package.php';
require_once 'includes/class-receiver-area.php';
require_once 'includes/class-fulfillment-ajax.php';
require_once 'includes/class-rate-matcher.php';
require_once 'includes/class-cod-services.php';
require_once 'includes/class-international-resi.php';
require_once 'includes/class-fulfillment-bulk.php';
require_once 'includes/class-fulfillment-packing-slip.php';
require_once 'includes/class-awb-callback.php';
require_once 'includes/class-fulfillment-tracking-cron.php';
require_once 'includes/class-api-logger.php';
require_once 'includes/class-claims.php';
require_once 'includes/class-smart-analysis.php';
require_once 'includes/class-cross-sell.php';
require_once 'includes/class-activation.php';
require_once 'includes/class-renewal.php';

// Fall back to the saved Free/Lite key when a trial or lapsed key is rejected.
AWShipping_License_Fallback::instance();

// "Perpanjang" reminder. Loaded everywhere: it remembers the paid key when a storefront
// rate call makes the fallback replace it.
AWShipping_Renewal::instance();

// "Resi pertama" checklist. Loaded on the storefront too: it notes the first rate offered.
AWShipping_Activation::instance();

// Bundle-offer countdown. Guarded on purpose: this feature may be excluded from the
// WordPress.org SVN sync, and the trunk copy must not fatal when the file is absent.
if (is_admin()) {
    $aw_bundle_offer_file = __DIR__ . '/includes/class-bundle-offer.php';
    if (file_exists($aw_bundle_offer_file)) {
        require_once $aw_bundle_offer_file;
        AWShipping_BundleOffer::instance();
    }

    // One-click 14-day PRO trial (button, confirm modal, countdown).
    require_once 'includes/class-pro-trial.php';
    AWShipping_Pro_Trial::instance();

    // wordpress.org review prompt after the 10th successful resi (max 2 showings).
    require_once 'includes/class-review-prompt.php';
    AWShipping_Review_Prompt::instance();
}

// Force-disable WooCommerce's shipping-rate cache so rates always recalculate fresh.
// Runs late (priority 9999) so the no-cache token survives any other package filters.
// Can be turned off in code via the `aw_shipping_force_disable_wc_cache` filter.
add_filter('woocommerce_cart_shipping_packages', 'aw_shipping_disable_wc_shipping_cache', 9999, 1);

// Include setup wizard
if (is_admin()) {
    require_once 'includes/admin/class-awshipping-setup-wizard.php';
}

// "Pindah Plugin": import Woongkir settings (reads its options, never writes them).
if (is_admin()) {
    require_once 'includes/class-importer.php';
    AWShipping_Importer::instance();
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

        // Enable the classic (legacy) checkout by default on a fresh install so the
        // simple-checkout field removal works. The actual Checkout/Cart page swap is
        // deferred to admin_init because WooCommerce pages may not exist yet here.
        $fresh_options = is_array($existing_options) ? $existing_options : array();
        $fresh_options['force_legacy_checkout'] = 'yes';
        update_option('aw_shipping_settings', $fresh_options);
        update_option('aw_shipping_pending_legacy_swap', 'yes');

        // Force shipping to the customer billing address (removes the separate shipping
        // address section) — the simple, single-address checkout this plugin targets.
        update_option('woocommerce_ship_to_destination', 'billing_only');
    }

    // Create custom tariffs table
    aw_shipping_create_custom_tariffs_table();

    // Create shipping subsidies table
    aw_shipping_create_shipping_subsidies_table();
}

// Plugin deactivation hook - clear scheduled cron events so they do not leak.
register_deactivation_hook(__FILE__, 'aw_shipping_deactivate');
function aw_shipping_deactivate()
{
    wp_clear_scheduled_hook('aw_fulfillment_refresh_tracking');
    wp_clear_scheduled_hook('aw_shipping_license_fallback_check');
    wp_clear_scheduled_hook('aw_shipping_license_reactivate');
    wp_clear_scheduled_hook('aw_shipping_license_recover');

    // Reset the tracking-refresh bootstrap so a re-activation starts fresh at the
    // shorter 15-day initial window instead of the full look-back.
    delete_option('aw_fulfillment_tracking_first_run_done');
}

/**
 * Whether a table exists in the current database.
 *
 * @param string $table_name Full table name including prefix
 * @return bool
 * @since 2.3.32
 */
function aw_shipping_table_exists($table_name) {
    global $wpdb;

    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name))) === $table_name;
}

/**
 * Check a table exists right after dbDelta() without losing the CREATE error.
 * The SHOW TABLES query clears $wpdb->last_error, so restore it for callers on failure.
 *
 * @param string $table_name Full table name including prefix
 * @return bool
 * @since 2.3.32
 */
function aw_shipping_table_created($table_name) {
    global $wpdb;

    $error = $wpdb->last_error;
    if (aw_shipping_table_exists($table_name)) {
        return true;
    }

    $wpdb->last_error = $error;
    return false;
}

// Create custom tariffs database table.
// The province/city index is capped at 191 chars (100 + 91 = 764 bytes in utf8mb4) so it
// fits MyISAM (1000-byte keys) and old InnoDB COMPACT (767). The previous
// (province, city(100)) key was 1420 bytes and MyISAM databases rejected the whole CREATE.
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
        KEY province_city_district (province(100), city(91))
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    return aw_shipping_table_created($table_name);
}

// Create shipping subsidies database table (same 191-char index cap as custom tariffs)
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
        couriers longtext DEFAULT NULL,
        max_discount decimal(10,2) NOT NULL DEFAULT 0.00,
        min_order decimal(10,2) NOT NULL DEFAULT 0.00,
        is_free_shipping tinyint(1) NOT NULL DEFAULT 0,
        status tinyint(1) DEFAULT 1,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY province_city_district (province(100), city(91))
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    return aw_shipping_table_created($table_name);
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
 * Migrate shipping_subsidies table: add is_free_shipping + couriers columns
 *
 * @since 2.4.1
 */
function aw_shipping_migrate_tables_v241() {
    global $wpdb;

    $db_version = get_option('aw_shipping_db_version', '1.0.0');

    // Skip if already migrated
    if (version_compare($db_version, '2.4.1', '>=')) {
        return;
    }

    $subsidies_table = $wpdb->prefix . 'awshipping_shipping_subsidies';

    // Add is_free_shipping column (Free Ongkir toggle)
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$subsidies_table}` LIKE 'is_free_shipping'");
    if (empty($column_exists)) {
        $wpdb->query("ALTER TABLE `{$subsidies_table}` ADD COLUMN `is_free_shipping` tinyint(1) NOT NULL DEFAULT 0 AFTER `max_discount`");
    }

    // Add couriers column (per-courier targeting, JSON array of courier codes)
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$subsidies_table}` LIKE 'couriers'");
    if (empty($column_exists)) {
        $wpdb->query("ALTER TABLE `{$subsidies_table}` ADD COLUMN `couriers` longtext DEFAULT NULL AFTER `products`");
    }

    // Update db version
    update_option('aw_shipping_db_version', '2.4.1');
}

/**
 * Migrate shipping_subsidies table: add min_order column
 *
 * @since 2.4.2
 */
function aw_shipping_migrate_tables_v242() {
    global $wpdb;

    $db_version = get_option('aw_shipping_db_version', '1.0.0');

    // Skip if already migrated
    if (version_compare($db_version, '2.4.2', '>=')) {
        return;
    }

    $subsidies_table = $wpdb->prefix . 'awshipping_shipping_subsidies';

    // Add min_order column (Minimum Belanja gate for the subsidy)
    $column_exists = $wpdb->get_results("SHOW COLUMNS FROM `{$subsidies_table}` LIKE 'min_order'");
    if (empty($column_exists)) {
        $wpdb->query("ALTER TABLE `{$subsidies_table}` ADD COLUMN `min_order` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `max_discount`");
    }

    // Update db version
    update_option('aw_shipping_db_version', '2.4.2');
}

/**
 * Create the custom tables on sites where activation failed to create them.
 *
 * The old (province, city(100)) index exceeded MyISAM's 1000-byte key limit, so the
 * activation CREATE failed silently there and subsidi ongkir / tarif custom could not be
 * saved. Both tables are created with the current schema (all columns, short index).
 * The watermark only advances once both tables exist, so a failure retries next admin load.
 *
 * @since 2.3.32
 */
function aw_shipping_migrate_tables_v243() {
    global $wpdb;

    $db_version = get_option('aw_shipping_db_version', '1.0.0');

    // Skip if already migrated
    if (version_compare($db_version, '2.4.3', '>=')) {
        return;
    }

    $tariffs_ok   = aw_shipping_table_exists($wpdb->prefix . 'awshipping_custom_tariffs') || aw_shipping_create_custom_tariffs_table();
    $subsidies_ok = aw_shipping_table_exists($wpdb->prefix . 'awshipping_shipping_subsidies') || aw_shipping_create_shipping_subsidies_table();

    if ($tariffs_ok && $subsidies_ok) {
        update_option('aw_shipping_db_version', '2.4.3');
    }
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
        return aw_shipping_create_custom_tariffs_table();
    }

    return aw_shipping_create_shipping_subsidies_table();
}

/**
 * Reset all plugin data, settings and license to a clean, first-install state.
 *
 * Removes every plugin-owned option (settings + license), clears courier/service
 * caches, wizard flash transients, cross-sell cache and API request logs, empties
 * the two custom tables (drop + recreate), and clears the plugin's cron events.
 * After this runs the setup wizard re-appears and the plugin behaves as freshly
 * installed.
 *
 * Intentionally does NOT touch WooCommerce order meta (_aw_fulfillment_*, insurance,
 * tracking), plugin user meta, or the shared `woocommerce_cod_settings` option —
 * live shipping history on real orders is preserved.
 *
 * @since 2.3.7
 * @return bool True on completion.
 */
function aw_shipping_reset_plugin_data() {
    // 1. Delete plugin-owned options (settings, license, wizard/onboarding state, flags).
    $options = array(
        'aw_shipping_settings',
        'aw_shipping_license',
        'aw_shipping_license_fallback',
        'aw_shipping_license_reverted',
        'aw_shipping_license_problem',
        'aw_shipping_license_recover',
        'aw_shipping_license_recover_lock',
        'aw_shipping_db_version',
        'aw_shipping_zipcode_cleaned',
        'aw_shipping_zipcode_reset_notice',
        'aw_shipping_wizard_completed',
        'aw_shipping_wizard_hidden',
        'aw_shipping_do_activation_redirect',
        'aw_shipping_analysis_result',
        'aw_shipping_analysis_timestamp',
        'aw_shipping_last_shipment_type',
        'aw_shipping_claim_bank_details',
        'aw_fulfillment_tracking_first_run_done',
        'aw_fulfillment_tracking_last_run',
    );
    foreach ($options as $option) {
        delete_option($option);
    }

    // 2. Clear courier/service data caches (all categories).
    if (function_exists('aw_shipping_clear_couriers_cache')) {
        aw_shipping_clear_couriers_cache();
    }
    if (function_exists('aw_shipping_clear_services_cache')) {
        aw_shipping_clear_services_cache();
    }

    // 3. Delete remaining plugin transients (cross-sell cache + wizard flash messages).
    $transients = array(
        'aw_shipping_cross_sell_products',
        'aw_wizard_license_type',
        'aw_wizard_license_error',
        'aw_wizard_config_error',
        'aw_wizard_courier_error',
        'aw_wizard_services_error',
    );
    foreach ($transients as $transient) {
        delete_transient($transient);
    }

    // 4. Clear API request logs (chunked transients + index).
    if (class_exists('AWShipping_API_Logger')) {
        AWShipping_API_Logger::get_instance()->clear_all_logs();
    }

    // 5. Empty custom tables (drop + recreate with fresh schema so the plugin keeps working).
    aw_shipping_recreate_table('custom_tariffs');
    aw_shipping_recreate_table('shipping_subsidies');

    // 6. Clear scheduled cron events so they do not leak after a reset.
    wp_clear_scheduled_hook('aw_fulfillment_refresh_tracking');
    wp_clear_scheduled_hook('aw_api_log_cleanup');
    wp_clear_scheduled_hook('aw_shipping_license_fallback_check');
    wp_clear_scheduled_hook('aw_shipping_license_reactivate');
    wp_clear_scheduled_hook('aw_shipping_license_recover');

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
    aw_shipping_migrate_tables_v241();
    aw_shipping_migrate_tables_v242();
    aw_shipping_migrate_tables_v243();
    aw_shipping_run_legacy_checkout_tasks();
    aw_shipping_clean_stored_zipcode();
    aw_shipping_add_paxel_official_services();
}

/**
 * Add the Paxel Official services to a store's saved service lists, once.
 *
 * Checkout only offers services that are in the saved lists (`services`,
 * `services_instant`), and a list saved before a service existed never gets it, so
 * Paxel Instant / Regular / Big never showed on stores configured earlier. This adds
 * each one that is missing, enabled: paxel_instant_gosend to the instant list,
 * paxel_regular and paxel_big to the regular list. Existing entries and the
 * merchant's enable choices are never changed. A Paxel Instant row the merchant
 * already has in the regular list (saved while the catalog had it there) is carried
 * over with its name, extra cost and enable choice; that copy is ignored at checkout.
 *
 * Own versioned flag, like aw_shipping_clean_stored_zipcode(): not tied to
 * aw_shipping_db_version or the plugin version. Bump the flag to add more ids later.
 *
 * Added 2026-11-17 (Paxel Official QA).
 */
function aw_shipping_add_paxel_official_services() {
    $flag_version = '1';
    if (get_option('aw_shipping_paxel_official_services_added') === $flag_version) {
        return;
    }

    $settings = get_option('aw_shipping_settings', array());

    // A store that never saved its service list (fresh install, wizard not done)
    // picks the catalog defaults up when it does.
    if (is_array($settings) && !empty($settings['services']) && is_array($settings['services'])) {
        $result = aw_shipping_merge_paxel_official_services($settings);
        if ($result['changed']) {
            update_option('aw_shipping_settings', $result['settings']);
        }
    }

    update_option('aw_shipping_paxel_official_services_added', $flag_version);
}

/**
 * Pure merge step of aw_shipping_add_paxel_official_services() (no I/O).
 *
 * @param array $settings aw_shipping_settings.
 * @return array{settings: array, changed: bool, added: string[]}
 */
function aw_shipping_merge_paxel_official_services($settings) {
    $targets = array(
        'services' => 'services',
        'services-instant' => 'services_instant',
    );
    $catalog = aw_shipping_paxel_official_catalog();
    $added = array();

    $saved_ids = function ($list) {
        $ids = array();
        foreach ((array) $list as $row) {
            if (is_array($row) && isset($row['courier_id'])) {
                $ids[strtolower(trim((string) $row['courier_id']))] = $row;
            }
        }
        return $ids;
    };
    $regular_rows = $saved_ids($settings['services'] ?? array());

    foreach ($targets as $catalog_type => $key) {
        $list = isset($settings[$key]) && is_array($settings[$key]) ? array_values($settings[$key]) : array();
        $present = $saved_ids($list);

        foreach ($catalog[$catalog_type] as $row) {
            $id = $row['courier_id'];
            if (isset($present[$id])) {
                continue;
            }
            $new = array(
                'courier_id' => $id,
                'name' => $row['name'],
                'courier' => $row['courier'],
                'enable' => '1',
                'extra_cost' => 0,
                'is_premium' => $row['is_premium'],
            );
            // Paxel Instant moved from the regular list: keep the merchant's row.
            if ($key === 'services_instant' && isset($regular_rows[$id])) {
                $old = $regular_rows[$id];
                if (isset($old['name']) && trim((string) $old['name']) !== '') {
                    $new['name'] = $old['name'];
                }
                if (isset($old['extra_cost'])) {
                    $new['extra_cost'] = $old['extra_cost'];
                }
                if (isset($old['enable'])) {
                    $new['enable'] = ((string) $old['enable'] === '1') ? '1' : '0';
                }
            }
            $list[] = $new;
            $added[] = $id;
        }

        $settings[$key] = $list;
    }

    return array('settings' => $settings, 'changed' => !empty($added), 'added' => $added);
}

/**
 * Clean the stored origin zipcode once. Before this release it could hold arbitrary text.
 * A value with HTML or attribute characters is dropped and the admin is told, because the
 * store's other shipping settings may have been changed too. Anything else becomes digits.
 *
 * Uses its own flag rather than aw_shipping_db_version: that watermark only advances when
 * the table migrations succeed, and moving it here would stop a failed one from retrying.
 *
 * @since 2.3.42
 */
function aw_shipping_clean_stored_zipcode() {
    if (get_option('aw_shipping_zipcode_cleaned')) {
        return;
    }

    $settings = get_option('aw_shipping_settings', array());

    if (is_array($settings) && isset($settings['zipcode'])) {
        $stored     = $settings['zipcode'];
        $suspicious = !is_scalar($stored) || preg_match('/[<>"\'=]/', (string) $stored);
        $clean      = $suspicious ? '' : aw_shipping_sanitize_zipcode($stored);

        if ($clean !== $stored) {
            $settings['zipcode'] = $clean;
            update_option('aw_shipping_settings', $settings);
        }

        if ($suspicious) {
            update_option('aw_shipping_zipcode_reset_notice', 1);
        }
    }

    update_option('aw_shipping_zipcode_cleaned', 1);
}

// Tell the admin when the cleanup above dropped a value, until a new zipcode is saved.
add_action('admin_notices', 'aw_shipping_zipcode_reset_notice');
function aw_shipping_zipcode_reset_notice() {
    if (!get_option('aw_shipping_zipcode_reset_notice') || !current_user_can('manage_options')) {
        return;
    }

    $settings = get_option('aw_shipping_settings', array());
    if (!empty($settings['zipcode'])) {
        delete_option('aw_shipping_zipcode_reset_notice');
        return;
    }
    ?>
    <div class="notice notice-warning">
        <p>
            <strong>AgenWebsite Shipping:</strong>
            <?php esc_html_e('Kode Pos Asal Pengiriman direset karena isinya tidak valid. Ini bisa berarti ada yang mengubah pengaturan toko tanpa izin. Isi lagi kode posnya, lalu periksa Kota Asal, kurir, dan layanan pengiriman.', 'agenwebsite-shipping'); ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=agenwebsite_shipping&tab=general')); ?>"><?php esc_html_e('Buka Pengaturan', 'agenwebsite-shipping'); ?></a>
        </p>
    </div>
    <?php
}

/**
 * One-time housekeeping for the force-legacy-checkout setting:
 *  - Normalize any pre-existing boolean storage to 'yes'/'no' (older installs).
 *  - Run the deferred Checkout/Cart page swap requested on a fresh activation.
 *
 * @since 2.4.3
 */
function aw_shipping_run_legacy_checkout_tasks() {
    $settings = get_option('aw_shipping_settings', array());

    // Normalize legacy boolean/int storage to the 'yes'/'no' string used by the form.
    if (isset($settings['force_legacy_checkout']) && !is_string($settings['force_legacy_checkout'])) {
        $settings['force_legacy_checkout'] = $settings['force_legacy_checkout'] ? 'yes' : 'no';
        update_option('aw_shipping_settings', $settings);
    }

    // Perform the deferred page swap once WooCommerce is available.
    if (get_option('aw_shipping_pending_legacy_swap', '') === 'yes' && function_exists('wc_get_page_id')) {
        aw_shipping_swap_checkout_pages(true);
        delete_option('aw_shipping_pending_legacy_swap');
    }
}