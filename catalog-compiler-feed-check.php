<?php
/**
 * Plugin Name: Newbs Catalog Feed Check
 * Description: Find feed issues in WooCommerce products and variations. Run one-time or daily Google and Meta checks with a capped RapidAPI allowance.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Newbs
 * Plugin URI: https://feeds.newbsscraping.com/guides/woocommerce-feed-check/
 * License: GPL-2.0-or-later
 * Text Domain: catalog-compiler-feed-check
 */
defined("ABSPATH") || exit();
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/schedule.php";
require_once __DIR__ . "/admin.php";

add_action("admin_menu", "ccfc_menu");
add_action("admin_post_ccfc_save", "ccfc_save_settings");
add_action("admin_post_ccfc_once", "ccfc_run_once");
add_action("admin_post_ccfc_run", "ccfc_run_now");
add_action("ccfc_daily", "ccfc_start");
add_action("ccfc_batch", "ccfc_tick");
register_deactivation_hook(__FILE__, "ccfc_deactivate");
