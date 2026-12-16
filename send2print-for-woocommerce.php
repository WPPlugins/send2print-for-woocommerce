<?php
/**
 * Plugin Name: Send2Print for WooCommerce
 * Description: Print and ship mapped books with Send2Print and show delivery updates on WooCommerce orders.
 * Version: 1.0.0
 * Author: Send2Print
 * Author URI: https://send2print.in/
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to: 11.3.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Send2Print\Woo;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/orders.php';

add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

add_action( 'plugins_loaded', static function () {
    if ( class_exists( 'WooCommerce' ) ) {
        Settings::register();
        Orders::register();
    }
} );
