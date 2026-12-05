<?php

/**
 * Plugin Name: HDWebmobile Payment Gateway Fees
 * Plugin URI: https://hdwebmobile.com/plugins/hdwebmobile-payment-gateway-fees/
 * Description: Add a fee or discount per payment method, or hide payment methods, based on cart total, country, role and shipping method.
 * Version: 1.0.0
 * Author: htrxuan - Han Tran
 * Author URI: https://hdwebmobile.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hdwebmobile-payment-gateway-fees
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Requires at least: 6.4
 */

namespace htrxuan\hdpgf;

if (!defined('ABSPATH')) {
    exit;
}

define('HDPGF_VERSION', '1.0.0');
define('HDPGF_PLUGIN_FILE', __FILE__);
define('HDPGF_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('HDPGF_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once HDPGF_PLUGIN_DIR . 'includes/class-hdpgf-activator.php';

register_activation_hook(__FILE__, array(HDPGF_Activator::class, 'activate'));

add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', HDPGF_PLUGIN_FILE, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', HDPGF_PLUGIN_FILE, true);
    }
});

add_action('plugins_loaded', function () {
    require_once HDPGF_PLUGIN_DIR . 'includes/class-hdpgf-core.php';
    HDPGF_Core::get_instance();
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $donate_link = '<a href="https://paypal.me/htrxuan/20" target="_blank" rel="noopener noreferrer">' . esc_html__('Donate', 'hdwebmobile-payment-gateway-fees') . '</a>';
    array_unshift($links, $donate_link);
    return $links;
});
