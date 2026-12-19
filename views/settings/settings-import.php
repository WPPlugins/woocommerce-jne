<?php
/**
 * "Pindah Plugin" tab: import Woongkir settings (AWShipping_Importer).
 *
 * Dry-run table first; the import itself posts to admin-post.php
 * (aw_shipping_import_settings / aw_shipping_import_undo).
 *
 * @package AgenWebsite Shipping
 */

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('AWShipping_Importer')) {
    AWShipping_Importer::instance()->render_page();
}
