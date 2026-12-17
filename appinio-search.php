<?php

/**
 * Plugin Name:       AppIn Search – AI Semantic & Multilingual Product Search for WooCommerce
 * Plugin URI:        https://app-in.io/woocommerce
 * Description:       Sync WooCommerce products with AppIn AI Search. Real-time hooks + bulk sync.
 * Version:           1.7.1
 * Author:            appinio
 * Author URI:        https://app-in.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       appinio-search
 * Domain Path:       /languages
 * Requires at least: 6.3
 * Requires PHP:      8.1
 * WC requires at least: 8.0
 * WC tested up to:   10.6
 * Requires Plugins:  woocommerce
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

// Top level, not in plugins_loaded: WordPress includes the file and fires the activation hook
// in the same request, after plugins_loaded has run.
register_activation_hook(__FILE__, [Appinio\Api\LifecycleSignal::class, 'activated']);
register_deactivation_hook(__FILE__, [Appinio\Api\LifecycleSignal::class, 'deactivated']);

add_action('before_woocommerce_init', function (): void {
    if (class_exists(Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true,
        );
        // The plugin never touches the cart or the checkout, so the block-based Cart and
        // Checkout work as they are.
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            __FILE__,
            true,
        );
    }
});

add_action('plugins_loaded', function (): void {
    if (! class_exists('WooCommerce')) {
        add_action('admin_notices', function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('AppIn Search requires WooCommerce to be installed and active.', 'appinio-search');
            echo '</p></div>';
        });

        return;
    }

    // The WooCommerce Marketplace build replaces 'wporg' with 'woo' (.github/scripts/build-woo.sh).
    Appinio\Plugin::instance()->boot(__FILE__, 'wporg');
});
