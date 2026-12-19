<?php
/**
 * AgenWebsite Shipping - Function Shipping
 *
 * @author AgenWebsite Shipping
 * @package AgenWebsite Shipping
 * @since 1.0.0
 */
if (!defined('ABSPATH')) {
    exit;
} // Exit if accessed directly

function aw_shipping_options()
{
    return get_option('aw_shipping_settings', []);
}

/**
 * Cache-buster ("ver" query string) for one of the plugin's own CSS/JS files:
 * AW_SHIPPING_VERSION plus the file's modification time.
 *
 * The version alone stays the same until a release, and LiteSpeed lets browsers
 * keep JS/CSS for 12 h, so a file changed between releases (staging deploys,
 * hotfixes) kept loading the old copy. Falls back to AW_SHIPPING_VERSION when the
 * file can't be read.
 *
 * @param string $relative_path Path from the plugin root, e.g. 'assets/js/admin.js'.
 * @return string
 */
function aw_shipping_asset_version($relative_path)
{
    $file = aw_shipping_plugin_path() . '/' . ltrim((string) $relative_path, '/');
    $mtime = is_readable($file) ? filemtime($file) : false;

    return $mtime ? AW_SHIPPING_VERSION . '.' . $mtime : AW_SHIPPING_VERSION;
}

/**
 * Default values for the "Sederhanakan Field Checkout" (simple checkout) toggles.
 *
 * Single source of truth shared by the admin view (settings-customize-checkout.php)
 * and the frontend field-removal filter (AWShipping_WooFrontend::simplify_checkout_fields).
 * All values are 'yes'/'no'. 'yes' on a hide_* key means the field is removed.
 *
 * @since 2.4.3
 * @return array<string,string>
 */
function aw_shipping_checkout_field_defaults()
{
    return [
        'force_legacy_checkout'  => 'yes',
        'hide_billing_last_name' => 'yes',
        'hide_billing_company'   => 'yes',
        'hide_billing_address_2' => 'yes',
        'hide_billing_email'     => 'no', // kept visible by default
        'hide_order_comments'    => 'yes',
    ];
}

/**
 * Default Bahasa Indonesia labels for the standard WooCommerce checkout fields.
 *
 * Single source of truth shared by the Ubah Bahasa (language) settings view and the
 * frontend label filter (AWShipping_WooFrontend::localize_checkout_field_labels).
 * Each value is overridable per-store via the matching lang_field_* option.
 *
 * @since 2.4.3
 * @return array<string,string>
 */
function aw_shipping_checkout_label_defaults()
{
    return [
        'lang_field_first_name'     => 'Nama Depan',
        'lang_field_last_name'      => 'Nama Belakang',
        'lang_field_company'        => 'Nama Perusahaan',
        'lang_field_country'        => 'Negara / Wilayah',
        'lang_field_address_1'      => 'Alamat',
        'lang_field_address_2'      => 'Alamat (Baris 2)',
        'lang_field_postcode'       => 'Kode Pos',
        'lang_field_phone'          => 'Nomor HP / WhatsApp',
        'lang_field_email'          => 'Alamat Email',
        'lang_field_order_comments' => 'Catatan Pesanan',
    ];
}

/**
 * Resolve a checkout field label, falling back to its Bahasa Indonesia default.
 *
 * @since 2.4.3
 * @param string $key One of the aw_shipping_checkout_label_defaults() keys.
 * @return string
 */
function aw_shipping_checkout_label($key)
{
    $options  = aw_shipping_options();
    $defaults = aw_shipping_checkout_label_defaults();
    $default  = $defaults[$key] ?? '';

    return (isset($options[$key]) && $options[$key] !== '') ? $options[$key] : $default;
}

/**
 * Resolve a checkout-simplification toggle value, falling back to its default.
 *
 * @since 2.4.3
 * @param string $key One of the aw_shipping_checkout_field_defaults() keys.
 * @return string 'yes' or 'no'.
 */
function aw_shipping_checkout_field_value($key)
{
    $options  = aw_shipping_options();
    $defaults = aw_shipping_checkout_field_defaults();

    // The hide_* toggles live in the Customize Checkout tab. When that tab is locked
    // for the license (free), values stored during a trial/paid period are ignored
    // and the defaults apply. force_legacy_checkout is also set by the setup wizard,
    // so it is not locked here.
    if ($key !== 'force_legacy_checkout' && aw_shipping_is_tab_restricted('customize_checkout')) {
        return $defaults[$key] ?? 'no';
    }

    $value    = isset($options[$key]) ? $options[$key] : ($defaults[$key] ?? 'no');

    return in_array($value, ['yes', 'no'], true) ? $value : ($defaults[$key] ?? 'no');
}

/**
 * Swap the WooCommerce Checkout and Cart pages between the block editor markup and
 * the classic [woocommerce_checkout] / [woocommerce_cart] shortcodes.
 *
 * Extracted from AWShipping_Settings so activation, settings save, and the admin
 * notice AJAX handler can all reuse it. Idempotent: only rewrites a page when it is
 * not already in the requested state.
 *
 * @since 2.4.3
 * @param bool $force_legacy True = switch to classic shortcodes, False = switch back to blocks.
 * @return array List of page labels that were modified.
 */
function aw_shipping_swap_checkout_pages($force_legacy)
{
    if (!function_exists('wc_get_page_id')) {
        return array();
    }

    $pages_modified = array();

    $page_map = array(
        'checkout' => array(
            'block'      => 'wp:woocommerce/checkout',
            'shortcode'  => '[woocommerce_checkout]',
            'block_html' => "<!-- wp:woocommerce/checkout -->\n<div class=\"wp-block-woocommerce-checkout is-loading\"></div>\n<!-- /wp:woocommerce/checkout -->",
            'label'      => 'Checkout',
        ),
        'cart' => array(
            'block'      => 'wp:woocommerce/cart',
            'shortcode'  => '[woocommerce_cart]',
            'block_html' => "<!-- wp:woocommerce/cart -->\n<div class=\"wp-block-woocommerce-cart is-loading\"></div>\n<!-- /wp:woocommerce/cart -->",
            'label'      => 'Cart',
        ),
    );

    foreach ($page_map as $page_type => $config) {
        $page_id = wc_get_page_id($page_type);
        if ($page_id <= 0) {
            continue;
        }

        $content        = get_post_field('post_content', $page_id);
        $has_block      = strpos($content, $config['block']) !== false;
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

function aw_shipping_license()
{
    $options = aw_shipping_options();
    return isset($options['license']) ? $options['license'] : '';
}

function aw_shipping_validate_license($post_options)
{
    $license = isset($post_options['license']) ? $post_options['license'] : '';
    if (empty($license)) {
        return false;
    }
    $api = new AWShipping_Api();

    $body = [
        'license' => $license,
        'kota' => $post_options['origin'],
        'kodepos' => $post_options['zipcode'],
    ];

    $response = $api->remote_post('license', [], $body);

    return [
        'message' => $response['message'],
        'success' => $response['status'] == 'success' ? true : false,
        'result' => $response['result']
    ];
}

function aw_shipping_validate_get_license()
{
    return get_option('aw_shipping_license', '');
}

if (!function_exists('aw_shipping_settings_cap')) {
    /**
     * Capability required to view and modify plugin settings/configuration.
     *
     * Administrator-only by default. Filterable so a site can remap it to a
     * custom role/capability without editing the plugin.
     *
     * @return string
     */
    function aw_shipping_settings_cap()
    {
        return apply_filters('aw_shipping_settings_cap', 'manage_options');
    }
}

if (!function_exists('aw_shipping_fulfillment_cap')) {
    /**
     * Capability required to use Generate Resi (AWB/fulfillment) and Pengiriman
     * Massal, i.e. every aw_fulfillment_* AJAX action, and to read the
     * fulfillment balance.
     *
     * Available to shop_manager by default (manage_woocommerce). Filterable so a
     * site can remap it to a custom role/capability without editing the plugin.
     *
     * @return string
     */
    function aw_shipping_fulfillment_cap()
    {
        return apply_filters('aw_shipping_fulfillment_cap', 'manage_woocommerce');
    }
}

/**
 * Get the current license type string
 *
 * @return string License type ('free', 'lite', 'trial', 'exclusive', etc.)
 */
function aw_shipping_get_license_type()
{
    $validation = aw_shipping_validate_get_license();
    if (empty($validation) || !is_array($validation) || !isset($validation['type'])) {
        return 'free';
    }
    return $validation['type'];
}

/**
 * Check if user has a free license (or no license)
 *
 * @return bool
 */
function aw_shipping_is_free_license()
{
    $type = aw_shipping_get_license_type();
    return empty($type) || $type === 'free';
}

/**
 * Check if user has a lite license
 *
 * @return bool
 */
function aw_shipping_is_lite_license()
{
    return aw_shipping_get_license_type() === 'lite';
}

/**
 * Check if user has courier limit (free and lite = 1 courier max)
 *
 * @return bool
 */
function aw_shipping_has_courier_limit()
{
    return aw_shipping_is_free_license() || aw_shipping_is_lite_license();
}

/**
 * Check if a specific settings tab is restricted for the current license
 *
 * Free  → all premium tabs restricted
 * Lite  → only international, instant, cod_fee, custom_tarif, subsidi_ongkir restricted
 * Paid  → nothing restricted
 *
 * @param string      $tab  Tab identifier
 * @param string|null $type License type to check against; null = the cached license type.
 * @return bool True if the tab is restricted
 */
function aw_shipping_is_tab_restricted($tab, $type = null)
{
    if ($type === null) {
        $type = aw_shipping_get_license_type();
    }

    // Paid users (trial, exclusive, etc.) have no restrictions
    if (!in_array($type, ['free', 'lite', ''], true)) {
        return false;
    }

    // Tabs restricted for BOTH free and lite
    $lite_restricted_tabs = [
        'international',
        'instant',
        'cod_fee',
        'custom_tarif',
        'subsidi_ongkir',
    ];

    // Free users (or no license): all premium tabs restricted
    if ($type === 'free' || $type === '') {
        $free_restricted_tabs = array_merge($lite_restricted_tabs, [
            'insurance',
            'check_ongkir',
            'tracking',
            'customize_checkout',
        ]);
        return in_array($tab, $free_restricted_tabs, true);
    }

    // Lite users: only specific tabs restricted
    return in_array($tab, $lite_restricted_tabs, true);
}

/**
 * PRO extras that are hidden while the installed key is known dead (api-core rejected it
 * and no Free key could be recovered): instant couriers (pinpoint/map fields, instant
 * rates) and the Cek Ongkir product tab. Both need api-core rates, so they cannot work
 * on a dead key anyway.
 *
 * Everything that prices the order (Tarif Custom, Asuransi, Subsidi Ongkir, Biaya COD)
 * keeps the cached tier in that state, so a dead key never leaves a store with fewer
 * shipping options or different checkout totals than before. Tarif Custom can be the only
 * option left when api-core refuses the key.
 *
 * @return string[]
 */
function aw_shipping_dead_key_locked_tabs()
{
    return ['instant', 'check_ongkir'];
}

/**
 * License type the storefront runs on.
 *
 * The cached activation result, except that an installed key api-core has already
 * rejected as expired or unknown counts as 'free' until a call with it succeeds again
 * (see AWShipping_License_Fallback::installed_key_is_dead()). Without this, a store whose
 * PRO key died and whose Free key could not be recovered kept rendering PRO features.
 * aw_shipping_feature_allowed() applies it to aw_shipping_dead_key_locked_tabs() only.
 *
 * Runtime only. The settings screen keeps reading aw_shipping_get_license_type(), so
 * saving settings while the key is dead never rewrites PRO values to Free defaults.
 *
 * @return string
 */
function aw_shipping_runtime_license_type()
{
    $type = aw_shipping_get_license_type();
    if ($type !== 'free' && $type !== ''
        && class_exists('AWShipping_License_Fallback')
        && AWShipping_License_Fallback::installed_key_is_dead()) {
        return 'free';
    }
    return $type;
}

/**
 * Whether a license-gated feature may run outside the settings screen
 * (storefront, cart/checkout fees and rates, frontend AJAX).
 *
 * The settings UI only shows a PRO badge and disables the section. Options saved
 * during a trial or a paid period stay in the database after the license drops to
 * free/lite, so every runtime code path must ask this, not just the "enable" option.
 *
 * It reads the license on every call, so when a rate call in this request switches an
 * expired PRO key to the Free key, everything decided after that call follows Free.
 *
 * @param string $tab Same identifiers as aw_shipping_is_tab_restricted().
 * @return bool
 */
function aw_shipping_feature_allowed($tab)
{
    $type = in_array($tab, aw_shipping_dead_key_locked_tabs(), true)
        ? aw_shipping_runtime_license_type()
        : null;
    return !aw_shipping_is_tab_restricted($tab, $type);
}

/**
 * Storefront "Cek Ongkir" product tab: enabled in settings AND allowed by the license.
 * An unset check_ongkir_enable counts as enabled (the setting defaults to 'yes').
 *
 * @return bool
 */
function aw_shipping_check_ongkir_active()
{
    if (!aw_shipping_feature_allowed('check_ongkir')) {
        return false;
    }
    $options = aw_shipping_options();
    return !isset($options['check_ongkir_enable']) || $options['check_ongkir_enable'] === 'yes';
}

/**
 * Instant couriers at checkout: enabled in settings AND allowed by the license.
 *
 * @param array|null $options Settings array, or null to read aw_shipping_options().
 * @return bool
 */
function aw_shipping_instant_active($options = null)
{
    if (!aw_shipping_feature_allowed('instant')) {
        return false;
    }
    $options = is_array($options) ? $options : aw_shipping_options();
    return ($options['instant_enable'] ?? 'no') === 'yes';
}

/**
 * International rates at checkout: enabled in settings AND allowed by the license.
 *
 * @param array|null $options Settings array, or null to read aw_shipping_options().
 * @return bool
 */
function aw_shipping_international_active($options = null)
{
    if (!aw_shipping_feature_allowed('international')) {
        return false;
    }
    $options = is_array($options) ? $options : aw_shipping_options();
    return ($options['international_enable'] ?? 'no') === 'yes';
}

/**
 * Check whether the AgenWebsite Everpro Integration plugin is active.
 *
 * @return bool
 */
function aw_shipping_is_everpro_integration_active()
{
    return function_exists('aw_everpro_integration_options');
}

/**
 * Check whether the AgenWebsite Everpro Integration plugin files are installed.
 *
 * @return bool
 */
function aw_shipping_is_everpro_integration_installed()
{
    if (!defined('WP_PLUGIN_DIR')) {
        return false;
    }
    return file_exists(WP_PLUGIN_DIR . '/agenwebsite-everpro-integration/agenwebsite-everpro-integration.php');
}

/**
 * Biaya COD at checkout: enabled in settings, allowed by the license,
 * AND AgenWebsite Everpro Integration is active.
 *
 * @param array|null $options Settings array, or null to read aw_shipping_options().
 * @return bool
 */
function aw_shipping_cod_fee_active($options = null)
{
    if (!aw_shipping_feature_allowed('cod_fee')) {
        return false;
    }
    if (!aw_shipping_is_everpro_integration_active()) {
        return false;
    }
    $options = is_array($options) ? $options : aw_shipping_options();
    $cod_fee = $options['cod_fee'] ?? array();
    return is_array($cod_fee) && ($cod_fee['enabled'] ?? 'no') === 'yes';
}

/**
 * Customize Checkout values that apply when the tab is locked (free). They match
 * what the settings save forces for free licenses in AWShipping_Settings.
 *
 * @return array<string,string>
 */
function aw_shipping_customize_checkout_locked_defaults()
{
    return [
        'display_mode'               => 'flat',
        'enable_province_filter'     => 'no',
        'enable_city_popup'          => 'yes',
        'city_popup_search_position' => 'top',
        'enable_total_weight'        => 'yes',
    ];
}

/**
 * Resolve a Customize Checkout option for the storefront. When the tab is locked
 * for the license, the locked default wins over any stored value.
 *
 * @param string $key     Option key.
 * @param mixed  $default Fallback when the option is not stored (unlocked licenses).
 * @return mixed
 */
function aw_shipping_checkout_option($key, $default = '')
{
    if (aw_shipping_is_tab_restricted('customize_checkout')) {
        $locked = aw_shipping_customize_checkout_locked_defaults();
        if (array_key_exists($key, $locked)) {
            return $locked[$key];
        }
    }
    $options = aw_shipping_options();
    return $options[$key] ?? $default;
}

/**
 * The plugin's default map position (Monas, Jakarta Pusat): what the store pin
 * holds when the merchant never set it. Instant couriers must not be quoted from it.
 */
if (!defined('AW_SHIPPING_DEFAULT_ORIGIN_LAT')) {
    define('AW_SHIPPING_DEFAULT_ORIGIN_LAT', '-6.1753917');
}
if (!defined('AW_SHIPPING_DEFAULT_ORIGIN_LNG')) {
    define('AW_SHIPPING_DEFAULT_ORIGIN_LNG', '106.8271533');
}

/**
 * Whether a store pin is unset or still the plugin's default map position
 * (compared at 4 decimals, about 11 m, the same rounding api-core uses).
 *
 * @param mixed $lat
 * @param mixed $lng
 * @return bool True when instant couriers have no real origin to quote from.
 */
function aw_shipping_is_default_origin_pin($lat, $lng)
{
    $lat = is_scalar($lat) ? trim((string) $lat) : '';
    $lng = is_scalar($lng) ? trim((string) $lng) : '';
    if ($lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
        return true;
    }
    return round((float) $lat, 4) === round((float) AW_SHIPPING_DEFAULT_ORIGIN_LAT, 4)
        && round((float) $lng, 4) === round((float) AW_SHIPPING_DEFAULT_ORIGIN_LNG, 4);
}

/**
 * Paxel Official services the plugin knows even when the service catalog (api-core
 * `POST /services`, cached 24 h, or data/services*.json) does not list them yet,
 * keyed by catalog type. Paxel Instant is GoSend booked through Paxel: it lives in
 * the instant catalog so it follows instant gating (Kurir Instan on, Jadwal
 * Operasional, buyer pin, PRO only) like GoSend, Grab and Lalamove.
 *
 * @return array<string, array<int, array>>
 */
function aw_shipping_paxel_official_catalog()
{
    return array(
        'services' => array(
            array('courier_id' => 'paxel_regular', 'name' => 'Paxel Regular', 'courier' => 'paxel', 'enable' => '1', 'extra_cost' => 0, 'is_premium' => 0),
            array('courier_id' => 'paxel_big', 'name' => 'Paxel Big', 'courier' => 'paxel', 'enable' => '1', 'extra_cost' => 0, 'is_premium' => 0),
        ),
        'services-instant' => array(
            array('courier_id' => 'paxel_instant_gosend', 'name' => 'Paxel Instant', 'courier' => 'paxel', 'enable' => '1', 'extra_cost' => 0, 'is_premium' => 1),
        ),
    );
}

/**
 * Service ids that belong to the instant catalog only. A copy saved in the regular
 * list (stores that saved Pengaturan Umum while the catalog still had Paxel Instant
 * there) is ignored, so it can't bypass instant gating or show twice.
 *
 * @return string[]
 */
function aw_shipping_instant_only_service_ids()
{
    return array('paxel_instant_gosend');
}

/**
 * Put the Paxel Official services in the right catalog: Paxel Instant out of the
 * regular list and into the instant one, and add any Paxel Official service the
 * catalog does not list yet. Entries the catalog already has are left as they are.
 *
 * @param string $type  'services' or 'services-instant' (others are returned as is).
 * @param mixed  $list  Catalog rows.
 * @return mixed
 */
/**
 * Ensure Paxel is present in the instant courier selector list (Kurir Instan),
 * so merchants pick Paxel in "Pilih Kurir Instan" just like domestic couriers.
 *
 * @param string $type 'courier-instant' (others are returned as is).
 * @param mixed  $list Courier rows.
 * @return mixed
 */
function aw_shipping_normalize_courier_catalog($type, $list)
{
    if ($type !== 'courier-instant' || !is_array($list)) {
        return $list;
    }

    foreach ($list as $row) {
        $id = is_array($row) ? ($row['id'] ?? '') : (is_object($row) ? ($row->id ?? '') : '');
        if (strtolower(trim((string) $id)) === 'paxel') {
            return $list;
        }
    }

    $list[] = array(
        'id' => 'paxel',
        'title' => 'Paxel',
    );

    return $list;
}

function aw_shipping_normalize_service_catalog($type, $list)
{
    $extra = aw_shipping_paxel_official_catalog();
    if (!isset($extra[$type]) || !is_array($list)) {
        return $list;
    }

    if ($type === 'services') {
        $instant_only = aw_shipping_instant_only_service_ids();
        $list = array_values(array_filter($list, function ($row) use ($instant_only) {
            return !in_array(strtolower(trim((string) ($row['courier_id'] ?? ''))), $instant_only, true);
        }));
    }

    $known = array();
    $last_paxel = null;
    foreach ($list as $index => $row) {
        $known[strtolower(trim((string) ($row['courier_id'] ?? '')))] = true;
        if (($row['courier'] ?? '') === 'paxel') {
            $last_paxel = $index;
        }
    }

    $missing = array();
    foreach ($extra[$type] as $row) {
        if (!isset($known[$row['courier_id']])) {
            $missing[] = $row;
        }
    }
    if (empty($missing)) {
        return $list;
    }

    // Next to the other Paxel rows when there are any, else at the end.
    if ($last_paxel === null) {
        return array_merge($list, $missing);
    }
    array_splice($list, $last_paxel + 1, 0, $missing);
    return $list;
}

/**
 * Whether this request may call api-core for the courier lists (/shipping/couriers):
 * wp-admin pages, admin-ajax and WP-Cron only. Cart, checkout (wc-ajax), the storefront
 * and REST read the 24h cache or the bundled JSON instead.
 *
 * @return bool
 */
function aw_shipping_can_fetch_catalog()
{
    $allowed = is_admin() || (function_exists('wp_doing_cron') && wp_doing_cron());

    /**
     * Allow or block the api-core courier list call for this request.
     *
     * @param bool $allowed
     */
    return (bool) apply_filters('aw_shipping_can_fetch_catalog', $allowed);
}

/**
 * Refill the courier list caches in the background, once, when a front-end request found
 * one empty. The event runs aw_shipping_refresh_catalog() under WP-Cron.
 */
function aw_shipping_schedule_catalog_refresh()
{
    // At most one background try per hour, so a failing API is not retried on every page.
    if (get_transient('aw_shipping_catalog_refresh_wait') !== false || wp_next_scheduled('aw_shipping_refresh_catalog')) {
        return;
    }
    set_transient('aw_shipping_catalog_refresh_wait', 1, HOUR_IN_SECONDS);
    wp_schedule_single_event(time(), 'aw_shipping_refresh_catalog');
}

/**
 * WP-Cron: fetch the three courier lists into their 24h transients.
 */
function aw_shipping_refresh_catalog()
{
    // Always allowed here, also when the host runs cron through WP-CLI (no DOING_CRON).
    add_filter('aw_shipping_can_fetch_catalog', '__return_true', 999);
    foreach (['couriers', 'courier-instant', 'courier-international'] as $type) {
        aw_shipping_data($type);
    }
    remove_filter('aw_shipping_can_fetch_catalog', '__return_true', 999);
}
add_action('aw_shipping_refresh_catalog', 'aw_shipping_refresh_catalog');

function aw_shipping_data($type)
{
    // Map courier types to API categories
    $courier_category_map = [
        'couriers' => 'domestic',
        'courier-instant' => 'instant',
        'courier-international' => 'international',
    ];

    // Map service types to API categories
    $service_category_map = [
        'services' => 'domestic',
        'services-instant' => 'instant',
        'services-international' => 'international',
    ];

    // For courier types, try to fetch from API first
    if (isset($courier_category_map[$type])) {
        $category = $courier_category_map[$type];
        $cache_key = 'aw_shipping_couriers_' . $category;

        // Check transient cache first (24h TTL)
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return aw_shipping_normalize_courier_catalog($type, $cached);
        }

        // Outside wp-admin (cart, checkout, storefront) never wait on api-core: use the
        // bundled list now and refill the cache in the background (WP-Cron).
        if (!aw_shipping_can_fetch_catalog()) {
            aw_shipping_schedule_catalog_refresh();
            $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
            $fallback = file_exists($file) ? json_decode(file_get_contents($file), true) : [];
            return aw_shipping_normalize_courier_catalog($type, $fallback);
        }

        // Fetch from API
        $api = new AWShipping_Api();
        $response = $api->remote_post('couriers', [], ['category' => $category]);

        if ($response['status'] === 'success' && !empty($response['result'])) {
            set_transient($cache_key, $response['result'], DAY_IN_SECONDS);
            return aw_shipping_normalize_courier_catalog($type, $response['result']);
        }

        // Fallback to static JSON if API fails
        $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
        if (file_exists($file)) {
            return aw_shipping_normalize_courier_catalog($type, json_decode(file_get_contents($file), true));
        }

        return aw_shipping_normalize_courier_catalog($type, []);
    }

    // For service types, try to fetch from API first
    if (isset($service_category_map[$type])) {
        $category = $service_category_map[$type];
        $cache_key = 'aw_shipping_services_' . $category;

        // Check transient cache first (24h TTL)
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return aw_shipping_normalize_service_catalog($type, $cached);
        }

        // Fetch from API
        $api = new AWShipping_Api();
        $response = $api->remote_post('services', [], ['category' => $category]);

        if ($response['status'] === 'success' && !empty($response['result'])) {
            set_transient($cache_key, $response['result'], DAY_IN_SECONDS);
            return aw_shipping_normalize_service_catalog($type, $response['result']);
        }

        // Fallback to static JSON if API fails
        $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
        if (file_exists($file)) {
            return aw_shipping_normalize_service_catalog($type, json_decode(file_get_contents($file), true));
        }

        return aw_shipping_normalize_service_catalog($type, []);
    }

    // Original behavior for other types (origins, lang)
    $file = aw_shipping_plugin_path() . '/data/' . $type . '.json';
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return [];
}

/**
 * Courier display names keyed by lowercase courier code (e.g. 'jtc' => 'J&T Cargo'),
 * merged from the domestic, instant and international lists. The first title per code
 * wins, so 'pos' stays "POS" rather than "POS International". Memoized per request;
 * the lists themselves come from aw_shipping_data()'s 24h transients.
 *
 * @return array
 */
function aw_shipping_courier_titles()
{
    static $titles = null;
    if ($titles !== null) {
        return $titles;
    }

    $titles = [];
    foreach (['couriers', 'courier-instant', 'courier-international'] as $type) {
        $list = aw_shipping_data($type);
        if (!is_array($list)) {
            continue;
        }
        foreach ($list as $courier) {
            if (empty($courier['id']) || empty($courier['title'])) {
                continue;
            }
            $code = strtolower(trim($courier['id']));
            if (!isset($titles[$code])) {
                $titles[$code] = $courier['title'];
            }
        }
    }

    return $titles;
}

/**
 * Clear services cache for all categories
 * Call this when services need to be refreshed from API
 */
function aw_shipping_clear_services_cache()
{
    delete_transient('aw_shipping_services_domestic');
    delete_transient('aw_shipping_services_instant');
    delete_transient('aw_shipping_services_international');
}

/**
 * Clear couriers cache for all categories
 * Call this when couriers need to be refreshed from API
 */
function aw_shipping_clear_couriers_cache()
{
    delete_transient('aw_shipping_couriers_domestic');
    delete_transient('aw_shipping_couriers_instant');
    delete_transient('aw_shipping_couriers_international');
}

/**
 * Force-disable WooCommerce's shipping-rate cache.
 *
 * WooCommerce caches calculated shipping rates in the customer session, keyed by
 * a hash of the cart "package" (see WC_Shipping::calculate_shipping_for_package()).
 * As long as that hash matches, WC serves the stored rates instead of recalculating.
 * By injecting a value that changes on every PHP request into each package, the hash
 * never matches the stored one, so WC always recalculates rates fresh — the cache is
 * effectively disabled.
 *
 * The token is generated once per request (static) so that multiple calls to
 * get_shipping_packages() within the same request stay consistent — rates are
 * recalculated at most once per page/AJAX load, not several times.
 *
 * NOTE: this makes every cart/checkout update (each update_checkout AJAX call)
 * re-hit the external rate API. It can be turned off in code via the
 * `aw_shipping_force_disable_wc_cache` filter without touching this function.
 *
 * @param array $packages Shipping packages from `woocommerce_cart_shipping_packages`.
 * @return array
 * @since 2.4.1
 */
function aw_shipping_disable_wc_shipping_cache($packages)
{
    if (!apply_filters('aw_shipping_force_disable_wc_cache', true)) {
        return $packages;
    }

    static $token = null;
    if ($token === null) {
        $token = microtime(true) . '_' . wp_rand();
    }

    foreach ($packages as $key => $package) {
        // Extra top-level key survives into WC's package hash (only the per-item
        // `data` objects are stripped there), forcing a cache miss every request.
        $packages[$key]['aw_shipping_nocache'] = $token;
    }

    return $packages;
}

function aw_shipping_help_tip($tip, $float = 'none')
{
    return '<img class="help_tip" data-tip="' . $tip . '" src="' . aw_shipping_plugin_url() . '/assets/images/help.png" height="16" width="16" style="float:' . $float . ';" />';
}

function aw_shipping_convert_date($date, $format)
{
    date_default_timezone_set('Asia/Jakarta');

    return date($format, strtotime($date));
}

function aw_shipping_calculate_weight($products = NULL)
{
    $output = array();
    $return = 'int';
    $weight = 0;
    $weight_unit = get_option('woocommerce_weight_unit');
    $settings = aw_shipping_options();

    if (is_null($products)) {
        $return = 'array';
        $default_weight = $settings['default_weight'] ?? 1;
        $products = WC()->cart->get_cart();
    } else {
        $default_weight = $settings['default_weight'] ?? 1;
    }

    if ($weight_unit == 'g')
        $default_weight = $default_weight * 1000;

    if (is_array($products)) {
        foreach ($products as $item_id => $item) {
            $product = $item['data'];

            if ($product->is_downloadable() == false && $product->is_virtual() == false) {
                $product_weight = $product->get_weight() ? $product->get_weight() : $default_weight;
                $product_weight = ($product_weight == 0) ? $default_weight : $product_weight;
                $product_weight = $product_weight * $item['quantity'];

                // Change product weight to kilograms
                if ($weight_unit == 'g')
                    $product_weight = $product_weight / 1000;

                $weight += $product_weight;
            }
        }
    } else {
        $product = $products;

        if ($product->is_downloadable() == false && $product->is_virtual() == false) {
            $product_weight = $product->get_weight() ? $product->get_weight() : $default_weight;
            $product_weight = ($product_weight == 0) ? $default_weight : $product_weight;

            // Change product weight to kilograms
            if ($weight_unit == 'g')
                $product_weight = $product_weight / 1000;

            $weight += $product_weight;
        }
    }

    $weight = number_format((float)$weight, 2, '.', '');
    $weight = ($weight <= 0 ? 1 : $weight);

    $output['weight'] = $weight;
    return ($return == 'array') ? $output : $weight;
}

/**
 * Parcel dimensions (cm) of a cart for rate requests (`/shipping/price`).
 *
 * Collects every shipping line (downloadable and virtual products take no room)
 * with its sides converted to cm (missing sides default to 10 x 10 x 5) and hands
 * them to aw_shipping_pack_dimensions(). Until 9.3.0 this stacked the height of
 * every unit (8 x 6x6x12 cm became 6x6x96 cm), which pushed multi-unit carts past
 * Paxel's 50 cm side limit, so Paxel vanished from checkout.
 *
 * @param array $products Cart contents (`$package['contents']`).
 * @return array{length: float, width: float, height: float}
 */
function aw_shipping_calculate_dimensions($products)
{
    $dimension_unit = get_option('woocommerce_dimension_unit');

    $multipliers = array(
        'mm' => 0.1,
        'cm' => 1,
        'm'  => 100,
        'in' => 2.54,
        'yd' => 91.44,
    );
    $multiplier = isset($multipliers[$dimension_unit]) ? $multipliers[$dimension_unit] : 1;

    $units = array();
    if (is_array($products)) {
        foreach ($products as $item) {
            $product = isset($item['data']) ? $item['data'] : null;

            if (!$product || $product->is_downloadable() || $product->is_virtual()) {
                continue;
            }

            $units[] = array(
                'length'   => $product->get_length() ? floatval($product->get_length()) * $multiplier : 10,
                'width'    => $product->get_width() ? floatval($product->get_width()) * $multiplier : 10,
                'height'   => $product->get_height() ? floatval($product->get_height()) * $multiplier : 5,
                'quantity' => isset($item['quantity']) ? $item['quantity'] : 1,
            );
        }
    }

    return aw_shipping_pack_dimensions($units);
}

/**
 * One parcel's outer dimensions (cm) for a list of items, the same cube packing
 * as api-core's `computePackedDimensions` (src/shipment/mappers/paxel-official.mapper.ts),
 * so the plugin and the API quote the same box.
 *
 * - Exactly one unit (one line, quantity 1): that item's own sides, in the order
 *   given, rounded to 0.1 cm (unchanged from before).
 * - Two or more units: total volume V = sum(l x w x h x qty); every side is
 *   ceil(cbrt(V)), but never shorter than the matching side of the largest item.
 *   If the longest item side exceeds cbrt(V), length = that side and the rest is
 *   spread as sqrt(V / length), floored at the largest middle side; height is then
 *   V / (length x width), floored at the largest short side. Whole cm, L >= W >= H.
 * - No units: 10 x 10 x 5.
 *
 * Sides that are missing or not positive default to 10 x 10 x 5; lines with a
 * quantity of 0 or less are ignored. The packed volume is never below V.
 *
 * Examples: 8 x (10x10x5) -> 16x16x16; 2 x (40x10x5) -> 40x10x10.
 *
 * @param array $items Each: ['length' => cm, 'width' => cm, 'height' => cm, 'quantity' => n].
 * @return array{length: float, width: float, height: float}
 */
function aw_shipping_pack_dimensions($items)
{
    $defaults = array(10.0, 10.0, 5.0);
    $units = array();
    $total_qty = 0.0;

    foreach ((array) $items as $item) {
        $qty = isset($item['quantity']) ? (float) $item['quantity'] : 1.0;
        if ($qty <= 0) {
            continue;
        }

        $sides = array();
        foreach (array('length', 'width', 'height') as $i => $key) {
            $side = isset($item[$key]) ? (float) $item[$key] : 0.0;
            $sides[] = $side > 0 ? $side : $defaults[$i];
        }

        $units[] = array('sides' => $sides, 'qty' => $qty);
        $total_qty += $qty;
    }

    if (empty($units)) {
        return array('length' => $defaults[0], 'width' => $defaults[1], 'height' => $defaults[2]);
    }

    if (count($units) === 1 && $total_qty <= 1) {
        list($length, $width, $height) = $units[0]['sides'];
        return array(
            'length' => round($length, 1),
            'width'  => round($width, 1),
            'height' => round($height, 1),
        );
    }

    $volume = 0.0;
    $longest = $middle = $shortest = 0.0;
    foreach ($units as $unit) {
        $volume += $unit['sides'][0] * $unit['sides'][1] * $unit['sides'][2] * $unit['qty'];

        $sorted = $unit['sides'];
        rsort($sorted, SORT_NUMERIC);
        $longest = max($longest, $sorted[0]);
        $middle = max($middle, $sorted[1]);
        $shortest = max($shortest, $sorted[2]);
    }

    $cube = pow($volume, 1 / 3);
    if ($cube >= $longest) {
        $a = $b = $c = $cube;
    } else {
        $a = $longest;
        $square = sqrt($volume / $a);
        if ($square >= $middle) {
            $b = $c = $square;
        } else {
            $b = $middle;
            $c = max($shortest, $volume / ($a * $b));
        }
    }

    // Whole cm, rounded up; the epsilon keeps float noise (20.0000001) from adding a cm.
    $up = function ($value) {
        return (float) max(1, (int) ceil($value - 1e-9));
    };

    return array(
        'length' => $up($a),
        'width'  => $up($b),
        'height' => $up($c),
    );
}

/**
 * Determine whether instant courier is operational today based on the
 * configured operational days (Jadwal Operasional).
 *
 * The setting stores the days on which instant courier IS available
 * (inclusive). When it has never been configured, all days are treated as
 * active by default.
 *
 * @param array|null $options Optional pre-loaded plugin options.
 * @return bool True if instant courier should be offered today.
 */
function aw_shipping_is_instant_operational_today($options = null)
{
    if ($options === null) {
        $options = aw_shipping_options();
    }

    $operational_days = $options['instant_operational_days'] ?? null;

    // Never configured -> all days active by default.
    if ($operational_days === null) {
        return true;
    }

    $operational_days = is_array($operational_days) ? array_map('intval', $operational_days) : [];

    // Get current day in Asia/Jakarta timezone (0=Sunday, 6=Saturday).
    $current_day = (int) (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('w');

    // Instant is offered only on days included in the operational schedule.
    return in_array($current_day, $operational_days, true);
}

/**
 * WooCommerce order statuses a merchant can pick as eligible for Generate Resi
 * (Fulfillment > Pengaturan > Syarat Generate Resi), keyed without the "wc-"
 * prefix. Terminal statuses are never offered: they can never be shipped.
 *
 * @return array status => label
 */
function aw_shipping_generate_resi_status_options()
{
    $never_shippable = array('cancelled', 'refunded', 'failed', 'checkout-draft');
    $options = array();

    $statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();
    foreach ($statuses as $status_key => $status_label) {
        $status = str_replace('wc-', '', $status_key);
        if (!in_array($status, $never_shippable, true)) {
            $options[$status] = $status_label;
        }
    }

    return $options;
}

/**
 * Order statuses on which Generate Resi is allowed. Shared by every integrator
 * (AgenWebsite and Everpro alike).
 *
 * Never configured -> Processing + On Hold. A saved empty selection means no
 * status is eligible, so the button is hidden on every order.
 *
 * @return string[] statuses without the "wc-" prefix
 */
function aw_shipping_generate_resi_statuses()
{
    $statuses = aw_shipping_options()['fulfillment_eligible_statuses'] ?? null;

    if ($statuses === null) {
        $statuses = array('processing', 'on-hold');
    }

    $statuses = is_array($statuses) ? array_values(array_filter(array_map('strval', $statuses))) : array();

    return (array) apply_filters('aw_shipping_generate_resi_statuses', $statuses);
}

/**
 * Can the merchant Generate Resi for this order, judged by its WooCommerce
 * status alone? Shipment-state checks (existing resi, WAITING_AWB, Pay Now)
 * are done separately by the callers.
 *
 * @param WC_Order $order
 * @return bool
 */
function aw_shipping_can_generate_resi($order)
{
    if (!$order instanceof WC_Order) {
        return false;
    }

    $can = in_array($order->get_status(), aw_shipping_generate_resi_statuses(), true);

    return (bool) apply_filters('aw_shipping_can_generate_resi', $can, $order);
}

/**
 * Is this payment gateway id a Cash on Delivery gateway? WooCommerce's own
 * gateway id is 'cod'; other gateways use cod_* / *_cod (or the dashed forms)
 * or a cash_on_delivery id. The one rule shared by orders
 * (aw_shipping_order_is_cod) and the checkout (aw_shipping_checkout_is_cod).
 *
 * @param string $gateway_id
 * @return bool
 */
function aw_shipping_is_cod_gateway($gateway_id)
{
    $method = strtolower(trim((string) $gateway_id));
    $is_cod = $method !== '' && (
        $method === 'cod'
        || preg_match('/^cod[_-]|[_-]cod$/', $method) === 1
        || strpos(str_replace('-', '_', $method), 'cash_on_delivery') !== false
    );

    /**
     * @param bool   $is_cod
     * @param string $gateway_id Lowercased gateway id.
     */
    return (bool) apply_filters('aw_shipping_is_cod_gateway', $is_cod, $method);
}

/**
 * Was this order paid with a Cash on Delivery gateway? Drives the COD / NON-COD
 * default of Generate Resi and Pengiriman Massal for integrators with
 * features.cod_toggle (Everpro). See aw_shipping_is_cod_gateway() for the rule.
 *
 * @param WC_Order $order
 * @return bool
 */
function aw_shipping_order_is_cod($order)
{
    if (!$order instanceof WC_Order) {
        return false;
    }

    $is_cod = aw_shipping_is_cod_gateway($order->get_payment_method());

    return (bool) apply_filters('aw_shipping_order_is_cod', $is_cod, $order);
}

/**
 * Payment gateway the buyer has chosen at checkout right now.
 *
 * Classic checkout: update_order_review copies the posted payment_method into
 * the session before shipping is calculated, but process_checkout calculates
 * shipping first, so the posted value wins on those two wc-ajax calls. Checkout
 * Blocks: the session value, kept current by the cart-update callback in
 * AWShipping_COD_Services (the buyer switching payment method in the block).
 *
 * @return string Gateway id, '' when none is chosen.
 */
function aw_shipping_checkout_payment_method()
{
    $wc_ajax = isset($_GET['wc-ajax']) ? sanitize_key(wp_unslash($_GET['wc-ajax'])) : '';
    if (in_array($wc_ajax, array('update_order_review', 'checkout'), true) && isset($_POST['payment_method']) && is_scalar($_POST['payment_method'])) {
        return wc_clean(wp_unslash($_POST['payment_method']));
    }

    if (function_exists('WC') && WC()->session) {
        $chosen = WC()->session->get('chosen_payment_method');
        return is_scalar($chosen) ? (string) $chosen : '';
    }

    return '';
}

/**
 * Has the buyer chosen a COD gateway at checkout? Drives the "Layanan yang boleh
 * COD" rate filter (AWShipping_COD_Services) and the is_cod flag of the rate quote.
 *
 * @return bool
 */
function aw_shipping_checkout_is_cod()
{
    $gateway_id = aw_shipping_checkout_payment_method();

    return (bool) apply_filters('aw_shipping_checkout_is_cod', aw_shipping_is_cod_gateway($gateway_id), $gateway_id);
}

/**
 * Can this order's fulfillment shipment be cancelled from WordPress? True for a
 * shipment still "Menunggu Resi", and for one whose resi is already generated
 * but not yet moving: the courier refuses a cancel once the parcel is picked up.
 *
 * Only shipments booked through Generate Resi count (they carry the API order
 * id); a resi the merchant typed by hand, or a custom courier, is not ours to
 * cancel. The integrator must also opt in (features.cancel_waiting_awb) - that
 * check stays with the callers, which hold the feature flags.
 *
 * @param WC_Order $order
 * @return bool
 */
function aw_shipping_can_cancel_shipment($order)
{
    if (!$order instanceof WC_Order || (string) $order->get_meta('_aw_fulfillment_order_id', true) === '') {
        return false;
    }

    $tracking_number = (string) $order->get_meta('_aw_fulfillment_tracking_number', true);

    if ($tracking_number === '') {
        $can = $order->get_meta('_aw_fulfillment_status', true) === 'WAITING_AWB';
    } else {
        // Latest courier status (Track button / hourly cron / webhook). Empty means no
        // scan yet. The courier stays the final judge when this snapshot is stale.
        $track_status = (string) $order->get_meta('_aw_fulfillment_tracking_status', true);

        $can = $order->get_meta('_aw_fulfillment_manual_awb', true) !== 'yes'
            && $order->get_meta('_aw_fulfillment_untrackable', true) !== 'yes'
            && !aw_shipping_is_terminal_tracking_status($track_status)
            && aw_shipping_tracking_badge_class($track_status) !== 'transit';
    }

    return (bool) apply_filters('aw_shipping_can_cancel_shipment', $can, $order);
}

/**
 * Remove every piece of shipment meta from an order so it can get a fresh resi:
 * the fulfillment keys, the customer-facing tracking keys and Everpro's own.
 * Used after an AWB failure callback and after a cancelled shipment.
 *
 * @param WC_Order $order
 */
function aw_shipping_clear_shipment_meta($order)
{
    $meta_keys = array(
        '_aw_fulfillment_tracking_number',
        '_aw_fulfillment_courier',
        '_aw_fulfillment_service_code',
        '_aw_fulfillment_reference_id',
        '_aw_fulfillment_signed_key',
        '_aw_fulfillment_label_url',
        '_aw_fulfillment_payment_type',
        '_aw_fulfillment_shipping_cost',
        '_aw_fulfillment_admin_fee',
        '_aw_fulfillment_insurance_price',
        '_aw_fulfillment_order_id',
        '_aw_fulfillment_status',
        '_aw_fulfillment_payment_url',
        '_aw_fulfillment_qr_string',
        '_aw_fulfillment_payment_expires_at',
        '_aw_fulfillment_paid_at',
        '_aw_fulfillment_is_cod',
        '_aw_fulfillment_shipment_data',
        '_aw_fulfillment_requested_at',
        '_aw_fulfillment_coupon_code',
        '_aw_fulfillment_coupon_discount',
        '_aw_fulfillment_prev_wc_status',
        '_aw_fulfillment_tracking_status',
        '_aw_fulfillment_tracking_message',
        '_aw_fulfillment_tracking_date',
        '_aw_fulfillment_tracking_checked_at',
        '_woocommerce_agenwebsite_tracking_number',
        '_woocommerce_agenwebsite_tracking_courier',
        '_everpro_service_code',
        '_everpro_signed_key',
        '_everpro_pickup_time',
        '_everpro_reference_id',
        '_everpro_selected_rate',
        '_everpro_shipment_data',
        '_everpro_is_cod',
        '_everpro_insurance_price',
        '_everpro_cashback_amount',
        '_everpro_airwaybill_data',
    );

    foreach ($meta_keys as $meta_key) {
        $order->delete_meta_data($meta_key);
    }
    $order->save();
}

/**
 * Undo the plugin's own status move after the shipment is gone: put back the
 * status the order had when Generate Resi was clicked, or Processing for orders
 * created before that was recorded.
 *
 * Only an order still in one of $from_statuses (the statuses the shipment flow
 * set) is touched; anything the merchant changed by hand is left alone.
 *
 * Read the previous status BEFORE clearing the shipment meta, and pass it in.
 *
 * @param WC_Order $order
 * @param string   $previous_status Status saved in _aw_fulfillment_prev_wc_status
 * @param string   $note            Order note for the status change
 * @param string[] $from_statuses   "Menunggu Resi" by default; a cancelled resi adds "shipped"
 * @return bool True when the status was changed
 */
function aw_shipping_restore_pre_shipment_status($order, $previous_status, $note = '', $from_statuses = array('waiting_awb'))
{
    if (!$order instanceof WC_Order || !in_array($order->get_status(), (array) $from_statuses, true)) {
        return false;
    }

    $previous_status = str_replace('wc-', '', (string) $previous_status);
    $registered = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();

    if ($previous_status === '' || in_array($previous_status, (array) $from_statuses, true) || !isset($registered['wc-' . $previous_status])) {
        $previous_status = 'processing';
    }

    $order->update_status($previous_status, $note);

    return true;
}

/**
 * Read an amount (a rate price, a Tambahan Biaya, a discount) as a number, without
 * ever throwing.
 *
 * PHP 8 throws a TypeError on arithmetic with a non-numeric string. A blank Tambahan
 * Biaya field is saved as '', and api-core sends prices as strings ("25.43") when it
 * converts the currency, so '25.43' + '' fataled checkout with "Unsupported operand
 * types: string + string".
 *
 * - int, float and numeric strings ("5000", "25.43", "5.000") keep exactly the value
 *   PHP arithmetic gives them, so valid numbers behave as before. The settings use
 *   number inputs, and those always submit "." as the decimal point.
 * - '', null, arrays and other non-numbers give $default.
 * - Formatted text ("Rp 5.000", "1.250.000", "5.000,50", "1,250.50") is read in the
 *   store's WooCommerce price format: a lone "." or "," is the decimal separator when
 *   it is the store's decimal separator or is not followed by exactly three digits,
 *   otherwise it separates thousands.
 * - Anything else falls back to the leading number PHP would read ("5000 per kg").
 *
 * @param mixed $value
 * @param mixed $default Returned when $value is empty or not a number.
 * @return int|float|mixed
 */
function aw_shipping_to_number($value, $default = 0)
{
    if (is_int($value)) {
        return $value;
    }
    if (is_float($value)) {
        return is_finite($value) ? $value : $default;
    }
    if (!is_string($value)) {
        return $default;
    }

    $value = trim($value);
    if ($value === '') {
        return $default;
    }
    if (is_numeric($value)) {
        $number = $value + 0;
        return is_finite($number) ? $number : $default;
    }

    // Formatted text: drop spaces (also no-break ones), the sign and the currency.
    $clean = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);
    $negative = false;
    if ($clean !== '' && ($clean[0] === '-' || $clean[0] === '+')) {
        $negative = $clean[0] === '-';
        $clean = substr($clean, 1);
    }
    $clean = (string) preg_replace('/^(?:rp\.?|idr)|(?:rp|idr)$/i', '', $clean);

    if (preg_match('/^\d[\d.,]*\d$|^\d$/', $clean)) {
        $dots = substr_count($clean, '.');
        $commas = substr_count($clean, ',');
        $decimal = '';
        if ($dots && $commas) {
            $decimal = strrpos($clean, '.') > strrpos($clean, ',') ? '.' : ',';
        } elseif ($dots + $commas === 1) {
            $separator = $dots ? '.' : ',';
            $store_decimal = function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : '.';
            $store_decimal = $store_decimal === ',' ? ',' : '.';
            $digits_after = strlen($clean) - strpos($clean, $separator) - 1;
            $decimal = ($separator === $store_decimal || $digits_after !== 3 || $clean[0] === '0') ? $separator : '';
        }

        $parts = $decimal === '' ? array($clean) : explode($decimal, $clean);
        $integer = (string) preg_replace('/[.,]/', '', $parts[0]);
        $grouped = $parts[0] === $integer || preg_match('/^[1-9]\d{0,2}([.,])\d{3}(?:\1\d{3})*$/', $parts[0]);

        if (count($parts) <= 2 && $grouped && (!isset($parts[1]) || preg_match('/^\d+$/', $parts[1]))) {
            $number = ($integer . (isset($parts[1]) ? '.' . $parts[1] : '')) + 0;
            if (is_finite($number)) {
                return $negative ? -$number : $number;
            }
        }
    }

    if (preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/', $value, $match)) {
        $number = $match[0] + 0;
        return is_finite($number) ? $number : $default;
    }

    return $default;
}

/**
 * @param string $subdistrict Kelurahan. api-core sends it to the Everpro-brokered
 *                            couriers as the destination sub-district.
 * @param array  $extra       Extra request fields. Checkout sends is_cod ('yes') +
 *                            cod_price when the buyer picked a COD gateway, so
 *                            api-core quotes Everpro with COD (COD can price
 *                            differently, e.g. J&T Cargo).
 */
function aw_shipping_get_costs($state, $city, $district, $zipcode, $weight, $courier, $customer_lat = '', $method = 'origin', $length = 0, $width = 0, $height = 0, $subdistrict = '', $extra = array())
{
    $output = [];

    if (empty($courier)) return false;

    $options = aw_shipping_options();
    $list_courier = implode("|", $courier);
    $province = strlen($state) <= 2 ? aw_shipping_get_provinsi_name($state) : $state;
    $params = array(
        'province' => $province,
        'city' => $city,
        'district' => $district,
        'subdistrict' => $subdistrict,
        'zipcode' => $zipcode,
        'weight' => $weight,
        'courier' => $list_courier,
        'method' => $method,
        'origin' => $options['origin'] ?? '',
        'origin_zipcode' => $options['zipcode'] ?? '',
        'length' => $length,
        'width' => $width,
        'height' => $height,
    );

    if (!empty($extra['is_cod'])) {
        $params['is_cod'] = 'yes';
        $params['cod_price'] = isset($extra['cod_price']) ? max(0, (int) ceil((float) $extra['cod_price'])) : 0;
    }

    // Instant-only services (Paxel Instant) count from the instant list only.
    // Keep domestic and instant selections independent when a courier (e.g. Paxel)
    // appears in both catalogs.
    $instant_only_ids = aw_shipping_instant_only_service_ids();
    $domestic_selected = (($options['enable'] ?? 'yes') === 'yes') ? (array) ($options['courier'] ?? []) : [];
    $services = array_values(array_filter((array) ($options['services'] ?? []), function ($service) use ($instant_only_ids, $domestic_selected) {
        if (in_array(strtolower(trim((string) ($service['courier_id'] ?? ''))), $instant_only_ids, true)) {
            return false;
        }
        return in_array($service['courier'] ?? '', $domestic_selected, true);
    }));
    $services_instant = [];
    if (aw_shipping_instant_active($options)) {
        // Only add instant services if today is an operational day (Jadwal Operasional)
        if (aw_shipping_is_instant_operational_today($options)) {
            // The default map position (Monas) is not a store location: no origin
            // pin then, so no instant courier is quoted from it.
            $origin_lat = $options['position_latitude'] ?? '';
            $origin_lng = $options['position_longitude'] ?? '';
            if (!aw_shipping_is_default_origin_pin($origin_lat, $origin_lng)) {
                $params['origin_latlng'] = trim($origin_lat) . ',' . trim($origin_lng);
            }
            $params['latlng'] = $customer_lat;

            $instant_selected = (array) ($options['courier_instant'] ?? []);
            $services_instant = array_values(array_filter((array) ($options['services_instant'] ?? []), function ($service) use ($instant_selected) {
                return in_array($service['courier'] ?? '', $instant_selected, true);
            }));
        }
    }

    $currency_converter_enable = $options['currency_converter_enable'] ?? 'no';
    if($currency_converter_enable == 'yes') {
        $params['currency'] = get_woocommerce_currency();
    }

    // get data from API
    $api = new AWShipping_Api();
    $response = $api->remote_post('price', [], $params);

    // The call above can switch an expired PRO key to the store's Free key and retry
    // (AWShipping_License_Fallback). Instant services are then left out of this answer too.
    if (!empty($services_instant) && is_array($services_instant) && aw_shipping_instant_active()) {
        $services = array_merge($services, $services_instant);
    }

    // validate response status
    if ($response['status'] != 'error') {
        $tarif = $response['result'];

        foreach ($services as $service) {
            $service_courier = $service['courier'];
            if (!in_array($service_courier, $courier)) continue;

            $service_id = strtolower(trim($service['courier_id']));
            $service_name = $service['name'];
            $service_enable = $service['enable'] ?? 0;
            // A blank Tambahan Biaya is saved as '': read it as 0, never add the raw string.
            $service_extra_cost = aw_shipping_to_number($service['extra_cost'] ?? 0);

            if ($service_enable) {
                $service_api = [];
                foreach ($tarif as $line) {
                    if ($line['service'] == $service_id) {
                        $service_api = $line;
                        break;
                    }
                }
                if (!empty($service_api)) {
                    // api-core sends the price as a string when it converts the currency.
                    // A price that is not a number is left out rather than shown as Rp0.
                    $service_price = aw_shipping_to_number($service_api['price'] ?? null, null);
                    if ($service_price === null) {
                        continue;
                    }
                    $cost = $service_price + $service_extra_cost;
                    $etd = $service_api['etd'];

                    $output[] = [
                        'courier' => $service_courier,
                        'service_id' => $service_id,
                        'label' => $service_name,
                        'price' => $cost,
                        'etd' => $etd
                    ];
                }
            }
        }
    }

    return $output;
}

function aw_shipping_get_costs_international($country, $weight, $courier)
{
    $output = [];

    if (empty($courier)) return false;

    $options = aw_shipping_options();
    $list_courier = implode("|", $courier);
    $params = array(
        'country' => $country,
        'weight' => $weight,
        'courier' => $list_courier,
        'origin' => $options['origin'] ?? '',
        'origin_zipcode' => $options['zipcode'] ?? '',
    );

    $currency_converter_enable = $options['currency_converter_enable'] ?? 'no';
    if($currency_converter_enable == 'yes') {
        $params['currency'] = get_woocommerce_currency();
    }

    // get data from API
    $api = new AWShipping_Api();
    $response = $api->remote_post('price-international', [], $params);

    $options = aw_shipping_options();
    $services = $options['services_international'] ?? [];

    // validate response status
    if ($response['status'] != 'error') {
        $tarif = $response['result'];

        foreach ($services as $service) {
            $service_courier = $service['courier'];
            if (!in_array($service_courier, $courier)) continue;

            $service_id = strtolower(trim($service['courier_id']));
            $service_name = $service['name'];
            $service_enable = $service['enable'] ?? 0;
            // A blank Tambahan Biaya is saved as '': read it as 0, never add the raw string.
            $service_extra_cost = aw_shipping_to_number($service['extra_cost'] ?? 0);

            if ($service_enable) {
                $service_api = [];
                foreach ($tarif as $line) {
                    if ($line['service'] == $service_id) {
                        $service_api = $line;
                        break;
                    }
                }
                if (!empty($service_api)) {
                    // api-core sends the price as a string when it converts the currency.
                    // A price that is not a number is left out rather than shown as Rp0.
                    $service_price = aw_shipping_to_number($service_api['price'] ?? null, null);
                    if ($service_price === null) {
                        continue;
                    }
                    $cost = $service_price + $service_extra_cost;
                    $etd = $service_api['etd'];

                    $output[] = [
                        'courier' => $service_courier,
                        'service_id' => $service_id,
                        'label' => $service_name,
                        'price' => $cost,
                        'etd' => $etd
                    ];
                }
            }
        }
    }

    return $output;
}

function aw_shipping_get_provinsi_name($id)
{
    $provinsi = '';
    $states = WC()->countries->get_states('ID');

    foreach ($states as $id_provinsi => $nama_provinsi) {
        if ($id_provinsi == $id) {
            $provinsi = $nama_provinsi;
        }
    }

    return $provinsi;
}

if (!function_exists('aw_shipping_refresh_order_tracking')) :
    /**
     * Refresh courier tracking for a fulfillment order.
     *
     * Calls the same POST /shipping/tracking endpoint the customer "cek resi" modal uses,
     * persists a compact snapshot (status + last message + last event date + checked-at) to
     * order meta, and - when the courier reports DELIVERED/COMPLETED - runs the shared
     * completion method (WC status transition + note), mirroring api-core's
     * refreshTrackingStatuses -> sendDeliveredCallbackIfNeeded flow.
     *
     * Used by the "Track" admin action (persist-on-click) and the hourly refresh cron.
     *
     * @param WC_Order|int $order   Order object or ID
     * @param bool         $persist Whether to write the snapshot meta (default true)
     * @param string       $context Where the refresh came from (cron|manual) - used for notes
     * @return array{success:bool,message:string,header:array,history:array}
     */
    function aw_shipping_refresh_order_tracking($order, $persist = true, $context = 'cron')
    {
        $result = array('success' => false, 'message' => '', 'header' => array(), 'history' => array());

        if (!($order instanceof WC_Order)) {
            $order = wc_get_order($order);
        }
        if (!$order) {
            $result['message'] = __('Order not found', 'agenwebsite-shipping');
            return $result;
        }

        // Resolve AWB + courier - customer tracking meta first, fulfillment meta as fallback.
        $awb = $order->get_meta('_woocommerce_agenwebsite_tracking_number', true);
        if (empty($awb)) {
            $awb = $order->get_meta('_aw_fulfillment_tracking_number', true);
        }
        $courier = $order->get_meta('_woocommerce_agenwebsite_tracking_courier', true);
        if (empty($courier)) {
            $courier = $order->get_meta('_aw_fulfillment_courier', true);
        }

        if (empty($awb)) {
            $result['message'] = __('No AWB / tracking number on this order', 'agenwebsite-shipping');
            return $result;
        }

        $phone = preg_replace('/\s+/', '', (string) $order->get_billing_phone());
        $verification = substr($phone, -5);

        $api = new AWShipping_Api();
        $response = $api->remote_post('tracking', [], array(
            'awb'          => $awb,
            'courier'      => $courier,
            'verification' => $verification,
        ));

        if (($response['status'] ?? '') !== 'success' || empty($response['result'])) {
            $result['message'] = $response['message'] ?? __('Gagal mengambil data tracking.', 'agenwebsite-shipping');
            // Stamp checked-at even on failure so the cron does not retry the same AWB every run.
            if ($persist) {
                $order->update_meta_data('_aw_fulfillment_tracking_checked_at', time());
                $order->save();
            }
            return $result;
        }

        $header  = (isset($response['result']['header']) && is_array($response['result']['header'])) ? $response['result']['header'] : array();
        $history = (isset($response['result']['history']) && is_array($response['result']['history'])) ? $response['result']['history'] : array();

        $result['success'] = true;
        $result['message'] = $response['message'] ?? '';
        $result['header']  = $header;
        $result['history'] = $history;

        if (!$persist) {
            return $result;
        }

        $status  = isset($header['status']) ? trim((string) $header['status']) : '';
        $latest  = !empty($history) ? $history[0] : array();
        $message = isset($latest['description']) ? (string) $latest['description'] : '';
        $date    = isset($latest['date']) ? (string) $latest['date'] : '';

        // Compact snapshot for the order-list column.
        $order->update_meta_data('_aw_fulfillment_tracking_message', $message);
        $order->update_meta_data('_aw_fulfillment_tracking_date', $date);
        $order->update_meta_data('_aw_fulfillment_tracking_checked_at', time());
        $order->save();

        // Persist status + run delivered completion through the shared callback method
        // (same path as the push webhook - keeps push/pull end states identical).
        if ($status !== '' && function_exists('aw_shipping_awb_callback')) {
            aw_shipping_awb_callback()->apply_tracking_status_to_order($order, $status, $context);
        }

        return $result;
    }
endif;

if (!function_exists('aw_shipping_tracking_badge_class')) :
    /**
     * Map a courier tracking status to a CSS modifier class for the order-list badge.
     * Ported from the admin panel's getTrackingStatusBadge() colour map.
     *
     * @param string $status Raw courier status
     * @return string One of: delivered|transit|waiting|failed|return|default
     */
    function aw_shipping_tracking_badge_class($status)
    {
        $s = strtoupper(trim((string) $status));

        $map = array(
            // green - finished
            'DELIVERED'             => 'delivered',
            'COMPLETED'             => 'delivered',
            // blue - moving
            'PICKEDUP'              => 'transit',
            'PICKED UP'             => 'transit',
            'WITH DELIVERY COURIER' => 'transit',
            'IN PROCESS RETURN'     => 'transit',
            'IN TRANSIT'            => 'transit',
            'ON PROCESS'            => 'transit',
            // yellow - waiting
            'WAITING'               => 'waiting',
            'WAITING FOR PICK UP'   => 'waiting',
            // red - dead
            'CANCELED'              => 'failed',
            'CANCELLED'             => 'failed',
            'REJECTED'              => 'failed',
            'LOST/BROKEN'           => 'failed',
            'FORCE MAJEURE'         => 'failed',
            // orange - attention
            'FAILED PICKUP'         => 'return',
            'IN TROUBLE'            => 'return',
            'RETURN'                => 'return',
            'RETURNED'              => 'return',
        );

        return isset($map[$s]) ? $map[$s] : 'default';
    }
endif;

if (!function_exists('aw_shipping_is_terminal_tracking_status')) :
    /**
     * Whether a courier tracking status is terminal (no more updates expected), so the
     * hourly refresh cron can stop polling it. Ported from api-core's tracking-scheduler
     * TERMINAL_STATUSES.
     *
     * @param string $status Raw courier status
     * @return bool
     */
    function aw_shipping_is_terminal_tracking_status($status)
    {
        $terminal = array(
            'DELIVERED',
            'COMPLETED',
            'CANCELED',
            'CANCELLED',
            'RETURN',
            'RETURNED',
            'LOST/BROKEN',
            'FORCE MAJEURE',
            'REJECTED',
        );

        return in_array(strtoupper(trim((string) $status)), $terminal, true);
    }
endif;

/* -------------------------------------------------------------------------
 * Checkout shipping-method palette
 *
 * The checkout shipping selector is token driven: every colour, tint and radius
 * it paints with comes from a CSS custom property. Defaults live in
 * assets/css/agenwebsite-shipping.css; the merchant's Customize Checkout colours
 * are emitted as an inline override by aw_shipping_checkout_palette_css().
 *
 * Only four colours are configurable (accent, text, surface, border) plus one
 * corner style. Everything else (tints, hover states, muted text, the readable
 * text colour on top of the accent) is derived here so a merchant cannot pick a
 * combination that fails contrast or drifts into a second accent.
 * ---------------------------------------------------------------------- */

if (!function_exists('aw_shipping_checkout_color_defaults')) :
    /**
     * Default palette for the checkout shipping selector.
     *
     * @return array
     */
    function aw_shipping_checkout_color_defaults()
    {
        return array(
            'checkout_accent_color'  => '#015c80',
            'checkout_text_color'    => '#1f2a37',
            'checkout_surface_color' => '#ffffff',
            'checkout_border_color'  => '#e4e9ef',
            'checkout_corner_style'  => 'rounded',
        );
    }
endif;

if (!function_exists('aw_shipping_sanitize_hex')) :
    /**
     * Normalize "#rgb" / "rgb" / "#RRGGBB" / "RRGGBB" to lowercase "#rrggbb".
     *
     * @param string $color
     * @param string $fallback Returned when $color is not a valid hex colour.
     * @return string
     */
    function aw_shipping_sanitize_hex($color, $fallback = '#000000')
    {
        $color = strtolower(ltrim(trim((string) $color), '#'));

        if (preg_match('/^[0-9a-f]{3}$/', $color)) {
            $color = $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2];
        }

        return preg_match('/^[0-9a-f]{6}$/', $color) ? '#' . $color : $fallback;
    }
endif;

if (!function_exists('aw_shipping_sanitize_zipcode')) :
    /**
     * Reduce a postal code to its digits. Indonesian postal codes have 5.
     *
     * @param mixed $zipcode
     * @return string At most 5 digits; empty when none remain.
     */
    function aw_shipping_sanitize_zipcode($zipcode)
    {
        if (!is_scalar($zipcode)) {
            return '';
        }

        return substr(preg_replace('/\D/', '', (string) $zipcode), 0, 5);
    }
endif;

if (!function_exists('aw_shipping_hex_to_rgb')) :
    /**
     * @param string $hex
     * @return array{0:int,1:int,2:int}
     */
    function aw_shipping_hex_to_rgb($hex)
    {
        $hex = ltrim(aw_shipping_sanitize_hex($hex), '#');

        return array(
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        );
    }
endif;

if (!function_exists('aw_shipping_color_mix')) :
    /**
     * Mix $weight percent of $color into $base.
     *
     * @param string $color
     * @param string $base
     * @param int|float $weight 0-100
     * @return string "#rrggbb"
     */
    function aw_shipping_color_mix($color, $base, $weight)
    {
        $weight = max(0, min(100, (float) $weight)) / 100;
        $a = aw_shipping_hex_to_rgb($color);
        $b = aw_shipping_hex_to_rgb($base);
        $out = '#';

        for ($i = 0; $i < 3; $i++) {
            $out .= str_pad(dechex((int) round($a[$i] * $weight + $b[$i] * (1 - $weight))), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }
endif;

if (!function_exists('aw_shipping_color_shade')) :
    /**
     * Lighten (positive) or darken (negative) a colour by $percent.
     *
     * @param string $hex
     * @param int|float $percent
     * @return string "#rrggbb"
     */
    function aw_shipping_color_shade($hex, $percent)
    {
        return $percent < 0
            ? aw_shipping_color_mix($hex, '#000000', 100 + $percent)
            : aw_shipping_color_mix($hex, '#ffffff', 100 - $percent);
    }
endif;

if (!function_exists('aw_shipping_color_rgba')) :
    /**
     * @param string $hex
     * @param float  $alpha
     * @return string "rgba(r, g, b, a)"
     */
    function aw_shipping_color_rgba($hex, $alpha)
    {
        list($r, $g, $b) = aw_shipping_hex_to_rgb($hex);

        return sprintf('rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim(rtrim(number_format((float) $alpha, 2, '.', ''), '0'), '.'));
    }
endif;

if (!function_exists('aw_shipping_color_readable_on')) :
    /**
     * Pick the readable foreground (near-white or near-black) for a background,
     * using the WCAG relative-luminance formula. Keeps badge text legible no
     * matter which accent the merchant picks.
     *
     * @param string $hex Background colour
     * @return string "#rrggbb"
     */
    function aw_shipping_color_readable_on($hex)
    {
        $rgb = aw_shipping_hex_to_rgb($hex);
        $channels = array();

        foreach ($rgb as $value) {
            $value = $value / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
        }

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.45 ? '#101a22' : '#ffffff';
    }
endif;

if (!function_exists('aw_shipping_checkout_palette')) :
    /**
     * Resolved design tokens for the checkout shipping selector.
     *
     * Custom colours are a paid feature (the Customize Checkout tab is locked on
     * free), so a free license always resolves to the default palette even if
     * colours are still stored from an earlier paid period.
     *
     * @return array CSS custom property name => value
     */
    function aw_shipping_checkout_palette()
    {
        $defaults = aw_shipping_checkout_color_defaults();
        $options  = aw_shipping_options();
        $editable = !aw_shipping_is_tab_restricted('customize_checkout');

        $value = function ($key) use ($options, $defaults, $editable) {
            if (!$editable || empty($options[$key])) {
                return $defaults[$key];
            }

            return $options[$key];
        };

        $accent  = aw_shipping_sanitize_hex($value('checkout_accent_color'), $defaults['checkout_accent_color']);
        $text    = aw_shipping_sanitize_hex($value('checkout_text_color'), $defaults['checkout_text_color']);
        $surface = aw_shipping_sanitize_hex($value('checkout_surface_color'), $defaults['checkout_surface_color']);
        $border  = aw_shipping_sanitize_hex($value('checkout_border_color'), $defaults['checkout_border_color']);

        $corners = array(
            'rounded' => array('14px', '10px'),
            'soft'    => array('8px', '6px'),
            'square'  => array('0px', '0px'),
        );
        $corner = $value('checkout_corner_style');
        $radius = isset($corners[$corner]) ? $corners[$corner] : $corners['rounded'];

        return array(
            '--aw-ship-accent'          => $accent,
            '--aw-ship-accent-strong'   => aw_shipping_color_shade($accent, -14),
            '--aw-ship-accent-soft'     => aw_shipping_color_mix($accent, $surface, 7),
            '--aw-ship-accent-tint'     => aw_shipping_color_mix($accent, $surface, 16),
            '--aw-ship-accent-ring'     => aw_shipping_color_rgba($accent, 0.2),
            '--aw-ship-accent-contrast' => aw_shipping_color_readable_on($accent),
            '--aw-ship-text'            => $text,
            '--aw-ship-muted'           => aw_shipping_color_mix($text, $surface, 58),
            '--aw-ship-surface'         => $surface,
            '--aw-ship-surface-alt'     => aw_shipping_color_mix($border, $surface, 45),
            '--aw-ship-surface-sunken'  => aw_shipping_color_mix($border, $surface, 22),
            '--aw-ship-border'          => $border,
            '--aw-ship-border-strong'   => aw_shipping_color_mix($text, $border, 24),
            '--aw-ship-radius'          => $radius[0],
            '--aw-ship-radius-sm'       => $radius[1],
        );
    }
endif;

if (!function_exists('aw_shipping_checkout_palette_css')) :
    /**
     * Inline CSS that overrides the stylesheet's default tokens with the
     * merchant's palette. Also used by the admin live preview.
     *
     * @param string $selector Scope for the custom properties.
     * @return string
     */
    function aw_shipping_checkout_palette_css($selector = '.woocommerce-shipping-methods, .aw-shipping-preview')
    {
        $declarations = '';

        foreach (aw_shipping_checkout_palette() as $token => $value) {
            $declarations .= $token . ':' . $value . ';';
        }

        return $selector . '{' . $declarations . '}';
    }
endif;

/* ------------------------------------------------------------------------
 * Pinpoint (Kurir Instan) texts
 *
 * Every customer-facing string of the "Tentukan Lokasi Pengiriman" card, the
 * map popup and its messages. Editable in Ubah Bahasa (settings-language.php);
 * the card + popup markup reads them in class-instant-courier.php and the JS
 * gets them as aw_shipping_instant.i18n.
 * ---------------------------------------------------------------------- */

if (!function_exists('aw_shipping_pinpoint_text_defaults')) :
    /**
     * Default pinpoint texts, keyed by their aw_shipping_settings option.
     *
     * @return array
     */
    function aw_shipping_pinpoint_text_defaults()
    {
        return array(
            // Checkout card
            'lang_pinpoint_field_label'       => 'Lokasi Pengiriman Instan',
            'lang_pinpoint_empty_title'       => 'Tentukan Lokasi Pengiriman',
            'lang_pinpoint_empty_desc'        => 'Tandai titik pengiriman Anda di peta agar kurir instan menjemput di lokasi yang tepat',
            'lang_pinpoint_select_button'     => 'Pilih Lokasi di Peta',
            'lang_pinpoint_change_button'     => 'Ubah Lokasi',
            // Map popup
            'lang_pinpoint_modal_eyebrow'     => 'Kurir Instan',
            'lang_pinpoint_modal_title'       => 'Pinpoint Pengiriman',
            'lang_pinpoint_modal_subtitle'    => 'Geser peta atau cari alamat untuk menandai titik pengiriman Anda.',
            'lang_pinpoint_search_placeholder' => 'Cari alamat, gedung, atau jalan…',
            'lang_pinpoint_use_my_location'   => 'Gunakan Lokasi Saya',
            'lang_pinpoint_footer_hint'       => 'Geser peta untuk menyesuaikan titik',
            'lang_pinpoint_confirm_button'    => 'Pilih Titik',
            // Messages
            'lang_pinpoint_map_loading'       => 'Memuat peta...',
            'lang_pinpoint_map_error'         => 'Gagal memuat peta. Periksa koneksi internet Anda.',
            'lang_pinpoint_search_min_chars'  => 'Minimal 3 karakter',
            'lang_pinpoint_searching'         => 'Mencari lokasi...',
            'lang_pinpoint_no_results'        => 'Lokasi tidak ditemukan',
            'lang_pinpoint_search_error'      => 'Gagal mencari lokasi. Silakan coba lagi.',
            'lang_pinpoint_finding_address'   => 'Mencari alamat...',
            'lang_pinpoint_address_not_found' => 'Alamat untuk titik ini tidak ditemukan',
            'lang_pinpoint_geo_unsupported'   => 'Browser Anda tidak mendukung fitur lokasi',
            'lang_pinpoint_geo_failed'        => 'Tidak dapat mengambil lokasi Anda',
            'lang_pinpoint_geo_denied'        => 'Akses lokasi ditolak. Izinkan akses lokasi di browser Anda.',
            'lang_pinpoint_updating'          => 'Memperbarui lokasi...',
            'lang_pinpoint_updated'           => 'Lokasi berhasil diperbarui!',
            'lang_pinpoint_address_changed'   => 'Alamat pengiriman berubah, titik lokasi dihapus. Pilih ulang titik lokasi agar ongkir kurir instan sesuai alamat baru.',
            'lang_pinpoint_error_prefix'      => 'Gagal:',
            'lang_pinpoint_success_prefix'    => 'Berhasil:',
        );
    }
endif;

if (!function_exists('aw_shipping_pinpoint_texts')) :
    /**
     * Pinpoint texts with the merchant's overrides applied. An empty override
     * falls back to the default, so a cleared field never leaves a blank button.
     *
     * @return array
     */
    function aw_shipping_pinpoint_texts()
    {
        $options = aw_shipping_options();
        $texts = array();

        foreach (aw_shipping_pinpoint_text_defaults() as $key => $default) {
            $value = isset($options[$key]) && is_string($options[$key]) ? trim($options[$key]) : '';
            $texts[$key] = $value !== '' ? $value : $default;
        }

        return $texts;
    }
endif;
