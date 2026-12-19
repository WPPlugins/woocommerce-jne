<?php
/**
 * AgenWebsite Consolidated Menu Helper
 *
 * Shared helper functions for consolidating multiple AgenWebsite plugin menus
 * under a single "AgenWebsite" parent menu when 2+ plugins are active.
 *
 * This file is intentionally duplicated across all AgenWebsite plugins since
 * they are independently installed with no shared PHP library. All functions
 * are guarded with function_exists() so only the first loaded copy registers them.
 *
 * @package AgenWebsite
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('agenwebsite_get_active_plugins_count')) {
    /**
     * Count active AgenWebsite plugins.
     *
     * @return int
     */
    function agenwebsite_get_active_plugins_count()
    {
        if (!function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = array(
            'agenwebsite-shipping/agenwebsite-shipping.php',
            'agenwebsite-payments/agenwebsite-payments.php',
            'agenwebsite-storekit/agenwebsite-storekit.php',
            'agenwebsite-whatsapp-notification/agenwebsite-whatsapp-notification.php',
            'agenwebsite-multi-currency/agenwebsite-multi-currency.php',
            'agenwebsite-multi-warehouse/agenwebsite-multi-warehouse.php',
            'agenwebsite-adminkit/agenwebsite-adminkit.php',
        );

        $count = 0;
        foreach ($plugins as $plugin) {
            if (is_plugin_active($plugin)) {
                $count++;
            }
        }

        return $count;
    }
}

if (!function_exists('agenwebsite_use_consolidated_menu')) {
    /**
     * Whether to use the consolidated parent menu.
     *
     * @return bool True when 2 or more AgenWebsite plugins are active.
     */
    function agenwebsite_use_consolidated_menu()
    {
        return agenwebsite_get_active_plugins_count() >= 2;
    }
}

if (!function_exists('agenwebsite_register_parent_menu')) {
    /**
     * Register the shared "AgenWebsite" parent menu.
     *
     * Hooked at priority 5 so it runs before any plugin registers its submenu.
     * Uses a global flag to ensure only one registration per request.
     *
     * @return void
     */
    function agenwebsite_register_parent_menu()
    {
        if (!agenwebsite_use_consolidated_menu()) {
            return;
        }

        global $agenwebsite_parent_menu_registered;
        if (!empty($agenwebsite_parent_menu_registered)) {
            return;
        }
        $agenwebsite_parent_menu_registered = true;

        add_menu_page(
            'AgenWebsite',
            'AgenWebsite',
            'manage_options',
            'agenwebsite-parent',
            '__return_null',
            'dashicons-admin-generic',
            56
        );

        // Remove the auto-generated first submenu item so the first real
        // plugin submenu becomes the landing page.
        add_action('admin_menu', function () {
            remove_submenu_page('agenwebsite-parent', 'agenwebsite-parent');
        }, 99);
    }
}
