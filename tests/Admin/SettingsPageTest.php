<?php

declare(strict_types=1);

namespace Appinio\Tests\Admin;

use Appinio\Admin\SettingsPage;
use Appinio\Edition\WooMarketplaceEdition;
use Appinio\Edition\WpOrgEdition;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class SettingsPageTest extends TestCase
{
    use FakesWordPress;

    private string $pluginDir;

    /** @var array<string, array<int, mixed>> */
    private array $enqueued = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();

        $this->pluginDir = sys_get_temp_dir() . '/appinio-settings-page-' . uniqid();
        mkdir($this->pluginDir . '/admin/build', 0777, true);
        file_put_contents(
            $this->pluginDir . '/admin/build/index.asset.php',
            "<?php return ['dependencies' => ['wp-api-fetch', 'wp-components', 'wp-element', 'wp-i18n'], 'version' => 'abc123'];"
        );

        Functions\when('esc_html__')->returnArg();
        Functions\when('esc_html')->returnArg();
        Functions\when('esc_url')->returnArg();
        Functions\when('get_admin_page_title')->justReturn('Appinio Search');
        Functions\when('get_bloginfo')->justReturn('My <Shop>');
        Functions\when('wp_get_current_user')->justReturn((object) ['user_email' => 'admin@shop.test']);
        Functions\when('plugins_url')->alias(static fn (string $path) => 'https://shop.test/wp-content/plugins/appinio-search/' . $path);
        foreach (['wp_enqueue_script', 'wp_set_script_translations', 'wp_add_inline_script', 'wp_enqueue_style', 'wp_style_add_data', 'wp_enqueue_media'] as $function) {
            Functions\when($function)->alias(function (...$args) use ($function): void {
                $this->enqueued[$function] = $args;
            });
        }
    }

    protected function tearDown(): void
    {
        @unlink($this->pluginDir . '/admin/build/index.asset.php');
        @rmdir($this->pluginDir . '/admin/build');
        @rmdir($this->pluginDir . '/admin');
        @rmdir($this->pluginDir);
        unset($_GET['tab'], $_GET['appinio_return']);
        Monkey\tearDown();
        parent::tearDown();
    }

    private function page(?\Appinio\Edition\Edition $edition = null, ?string $pluginDir = null): SettingsPage
    {
        return new SettingsPage(edition: $edition ?? new WpOrgEdition, pluginFile: ($pluginDir ?? $this->pluginDir) . '/appinio-search.php');
    }

    public function test_render_outputs_only_the_mount_point(): void
    {
        ob_start();
        $this->page()->render();
        $html = (string) ob_get_clean();

        self::assertSame('<div class="wrap"><h1>Appinio Search</h1><div id="appinio-admin-root"></div></div>', $html);
    }

    public function test_render_says_so_when_the_build_is_missing(): void
    {
        ob_start();
        $this->page(pluginDir: $this->pluginDir . '/nowhere')->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('The admin app of Appinio Search is missing', $html);
        self::assertStringContainsString('id="appinio-admin-root"', $html);
    }

    public function test_render_needs_the_capability(): void
    {
        Functions\when('current_user_can')->justReturn(false);

        ob_start();
        $this->page()->render();

        self::assertSame('', ob_get_clean());
    }

    public function test_the_app_loads_on_the_appinio_screen_with_the_build_dependencies(): void
    {
        $this->page()->enqueueScripts('woocommerce_page_appinio-search');

        [$handle, $src, $deps, $version] = $this->enqueued['wp_enqueue_script'];
        self::assertSame('appinio-search-admin', $handle);
        self::assertSame('https://shop.test/wp-content/plugins/appinio-search/admin/build/index.js', $src);
        self::assertSame(['wp-api-fetch', 'wp-components', 'wp-element', 'wp-i18n'], $deps);
        self::assertSame('abc123', $version);
        self::assertSame(['appinio-search-admin', 'appinio-search', $this->pluginDir . '/languages'], $this->enqueued['wp_set_script_translations']);
        self::assertSame(['wp-components'], $this->enqueued['wp_enqueue_style'][2]);
        self::assertSame(['appinio-search-admin', 'rtl', 'replace'], $this->enqueued['wp_style_add_data']);
        self::assertArrayHasKey('wp_enqueue_media', $this->enqueued);

        [, $script, $position] = $this->enqueued['wp_add_inline_script'];
        self::assertSame('before', $position);
        self::assertStringStartsWith('window.appinioAdmin = ', $script);
        self::assertStringNotContainsString('<Shop>', $script, 'JSON_HEX_TAG keeps the inline script safe');
    }

    public function test_nothing_loads_on_other_screens(): void
    {
        $this->page()->enqueueScripts('edit.php');

        self::assertSame([], $this->enqueued);
    }

    public function test_boot_data_of_a_fresh_install_opens_the_wizard(): void
    {
        $boot = $this->page()->bootData();

        self::assertSame('wporg', $boot['edition']);
        self::assertFalse($boot['connected']);
        self::assertFalse($boot['onboarding']);
        self::assertNull($boot['pending']);
        self::assertSame('admin@shop.test', $boot['email']);
        self::assertSame('https://shop.test', $boot['storeUrl']);
        self::assertSame('https://my.app-in.io', $boot['dashboardUrl']);
        self::assertArrayNotHasKey('appinio_api_key', $boot, 'the secret key never reaches the browser');
        self::assertStringNotContainsString('sk_', (string) json_encode($boot));
    }

    public function test_boot_data_of_an_existing_install_goes_to_the_tabs(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_secret', 'appinio_public_key' => 'pk_live_x'];
        $_GET['tab'] = 'Subscription';
        $_GET['appinio_return'] = '1';

        $boot = $this->page()->bootData();

        self::assertTrue($boot['connected']);
        self::assertFalse($boot['onboarding']);
        self::assertSame('subscription', $boot['initialTab']);
        self::assertTrue($boot['returnedFromBilling']);
        self::assertSame('1', $boot['billingReturn']);
        self::assertStringNotContainsString('sk_live_secret', (string) json_encode($boot));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function billingReturns(): array
    {
        return [
            'paid checkout' => ['checkout', 'checkout'],
            'cancelled checkout' => ['cancelled', 'cancelled'],
            'portal' => ['1', '1'],
            'unknown value' => ['<script>', ''],
        ];
    }

    #[DataProvider('billingReturns')]
    public function test_boot_data_says_where_the_merchant_comes_back_from(string $query, string $expected): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_secret'];
        $_GET['appinio_return'] = $query;

        self::assertSame($expected, $this->page()->bootData()['billingReturn']);
    }

    public function test_the_woo_build_has_no_dashboard_link(): void
    {
        $boot = $this->page(new WooMarketplaceEdition)->bootData();

        self::assertSame('woo', $boot['edition']);
        self::assertNull($boot['dashboardUrl']);
    }

    public function test_action_links_prepend_settings_shortcut(): void
    {
        $links = $this->page()->addActionLinks(['deactivate' => '<a>Deactivate</a>']);

        self::assertSame('<a href="https://shop.test/wp-admin/admin.php?page=appinio-search">Settings</a>', $links[0]);
        self::assertSame('<a>Deactivate</a>', $links['deactivate']);
    }

    public function test_the_menu_entry_needs_the_shop_manager_capability(): void
    {
        $args = [];
        Functions\when('add_submenu_page')->alias(static function (...$given) use (&$args): void {
            $args = $given;
        });

        $this->page()->addMenu();

        self::assertSame('woocommerce', $args[0]);
        self::assertSame('manage_woocommerce', $args[3]);
        self::assertSame('appinio-search', $args[4]);
    }

    /**
     * A separate process: once Brain Monkey defines wc_admin_connect_page(), it stays
     * defined, and the other tests here check the page without WooCommerce's header.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_with_woocommerce_the_page_gets_the_woocommerce_header(): void
    {
        $connected = [];
        Functions\when('add_submenu_page')->justReturn('woocommerce_page_appinio-search');
        Functions\when('wc_admin_connect_page')->alias(static function (array $options) use (&$connected): void {
            $connected = $options;
        });

        $this->page()->addMenu();
        ob_start();
        $this->page()->render();
        $html = (string) ob_get_clean();

        self::assertSame(['id' => 'appinio-search', 'screen_id' => 'woocommerce_page_appinio-search', 'title' => 'Appinio Search'], $connected);
        self::assertStringContainsString('<h1 class="screen-reader-text">Appinio Search</h1>', $html, 'the header shows the title');
    }
}
