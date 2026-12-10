<?php

declare(strict_types=1);

namespace Appinio\Admin;

use Appinio\Account\Connection;
use Appinio\Edition\Edition;
use Appinio\Plugin;
use Appinio\Rest\ConnectController;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The Appinio page under WooCommerce. PHP renders only the mount point; the admin app
 * (React on WordPress components, built from admin/src into admin/build) does the rest
 * and talks to the plugin's REST routes (`appinio/v1`). WordPress's own `wp-api-fetch`
 * setup adds the REST root and the nonce.
 */
final class SettingsPage
{
    /** Who may open the page. The REST routes check the same capability. */
    public const CAPABILITY = 'manage_woocommerce';

    public const SLUG = 'appinio-search';

    public const SCREEN = 'woocommerce_page_appinio-search';

    public const HANDLE = 'appinio-search-admin';

    public function __construct(
        private Connection $connection = new Connection,
        private ?Edition $edition = null,
        private ?ConnectController $connect = null,
        private ?string $pluginFile = null,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueScripts']);
        add_filter('plugin_action_links_' . Plugin::instance()->basename(), [$this, 'addActionLinks']);
    }

    /**
     * Add a "Settings" shortcut to the plugin's row on the Plugins screen.
     *
     * @param  array<int|string, string>  $links
     * @return array<int|string, string>
     */
    public function addActionLinks(array $links): array
    {
        $settings = \sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('admin.php?page=' . self::SLUG)),
            esc_html__('Settings', 'appinio-search')
        );

        array_unshift($links, $settings);

        return $links;
    }

    public function addMenu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Appinio Search', 'appinio-search'),
            __('Appinio Search', 'appinio-search'),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
        );

        // The WooCommerce header bar (title, activity panel) that WooCommerce's own settings
        // pages show. WooCommerce extensions get it by connecting their page.
        if (\function_exists('wc_admin_connect_page')) {
            wc_admin_connect_page([
                'id' => self::SLUG,
                'screen_id' => self::SCREEN,
                'title' => __('Appinio Search', 'appinio-search'),
            ]);
        }
    }

    /**
     * Load the admin app on the Appinio page only. The dependencies and the version come
     * from the build's `index.asset.php`.
     */
    public function enqueueScripts(string $hook): void
    {
        if ($hook !== self::SCREEN) {
            return;
        }

        $asset = $this->asset();

        if ($asset === null) {
            return;
        }

        $file = $this->pluginFile();
        $version = (string) ($asset['version'] ?? '1');

        wp_enqueue_script(self::HANDLE, plugins_url('admin/build/index.js', $file), $asset['dependencies'] ?? [], $version, true);
        wp_set_script_translations(self::HANDLE, 'appinio-search', \dirname($file) . '/languages');
        wp_add_inline_script(
            self::HANDLE,
            // JSON_HEX_TAG: a store name with "<!--" or "<script" cannot confuse the HTML
            // parser of this inline <script>.
            'window.appinioAdmin = ' . wp_json_encode($this->bootData(), JSON_HEX_TAG) . ';',
            'before'
        );

        wp_enqueue_style(self::HANDLE, plugins_url('admin/build/index.css', $file), ['wp-components'], $version);
        // The build also writes index-rtl.css; WordPress loads it instead on RTL sites.
        wp_style_add_data(self::HANDLE, 'rtl', 'replace');

        // The icon chooser of the AI search button uses the media library.
        wp_enqueue_media();
    }

    public function render(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            return;
        }

        // With the WooCommerce header bar the title is already on screen, as on WooCommerce's
        // settings pages: the heading stays for screen readers only.
        echo \function_exists('wc_admin_connect_page') ? '<div class="wrap"><h1 class="screen-reader-text">' : '<div class="wrap"><h1>';
        echo esc_html(get_admin_page_title()) . '</h1>';

        if ($this->asset() === null) {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('The admin app of Appinio Search is missing. Reinstall the plugin.', 'appinio-search')
                . '</p></div>';
        }

        echo '<div id="appinio-admin-root"></div></div>';
    }

    /**
     * What the admin app needs before its first request.
     *
     * @return array<string, mixed>
     */
    public function bootData(): array
    {
        $user = wp_get_current_user();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display state only: which tab to open, and whether the merchant comes back from a payment page.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : '';
        $returned = isset($_GET['appinio_return']);
        $from = $returned ? sanitize_key(wp_unslash((string) $_GET['appinio_return'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return [
            'edition' => $this->edition()->name(),
            'connected' => $this->connection->isConnected(),
            'onboarding' => $this->connection->isOnboarding(),
            'pending' => ($this->connect ?? new ConnectController)->pendingForBoot(),
            'email' => $user->user_email !== '' ? (string) $user->user_email : (string) get_option('admin_email', ''),
            'storeName' => (string) get_bloginfo('name'),
            'storeUrl' => home_url(),
            'dashboardUrl' => $this->edition()->dashboardUrl(),
            'initialTab' => $tab,
            'returnedFromBilling' => $returned,
            // Where the merchant comes from: `checkout`, `cancelled` or `1` (portal); else ''.
            // Plain strings, not StripeBilling's constants: the Woo build ships no StripeBilling.
            'billingReturn' => \in_array($from, ['checkout', 'cancelled', '1'], true) ? $from : '',
        ];
    }

    /**
     * The build's dependency list, or null when the plugin has no build.
     *
     * @return array{dependencies?: list<string>, version?: string}|null
     */
    private function asset(): ?array
    {
        $assetFile = \dirname($this->pluginFile()) . '/admin/build/index.asset.php';

        if (! file_exists($assetFile)) {
            return null;
        }

        $asset = require $assetFile;

        return \is_array($asset) ? $asset : null;
    }

    private function pluginFile(): string
    {
        return $this->pluginFile ?? Plugin::instance()->file();
    }

    private function edition(): Edition
    {
        return $this->edition ?? Plugin::instance()->edition();
    }
}
