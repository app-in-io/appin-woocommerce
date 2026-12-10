<?php

declare(strict_types=1);

namespace Appinio\Tests\Edition;

use Appinio\Edition\Editions;
use Appinio\Edition\WooMarketplaceEdition;
use Appinio\Edition\WpOrgEdition;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class EditionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('__')->returnArg();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_the_main_file_default_is_the_wordpress_org_build(): void
    {
        self::assertInstanceOf(WpOrgEdition::class, Editions::resolve('wporg'));
    }

    public function test_the_woo_build_resolves_the_woo_edition(): void
    {
        self::assertInstanceOf(WooMarketplaceEdition::class, Editions::resolve('woo'));
    }

    public function test_an_unknown_name_falls_back_to_the_wordpress_org_build(): void
    {
        self::assertInstanceOf(WpOrgEdition::class, Editions::resolve('somewhere'));
    }

    public function test_the_dev_harness_can_switch_the_edition_with_a_filter(): void
    {
        Filters\expectApplied('appinio_search_edition')->once()->with('wporg')->andReturn('woo');

        self::assertInstanceOf(WooMarketplaceEdition::class, Editions::resolve('wporg'));
    }

    /**
     * The wordpress.org build has no WooMarketplaceEdition class. Reading its constant there
     * loads the class and fatals on every request. The CI smoke check
     * (.github/scripts/smoke-wporg.php) proves it on the built tree; this test keeps the
     * source honest.
     */
    public function test_resolving_never_reads_a_woo_only_class_constant(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Edition/Editions.php');

        self::assertDoesNotMatchRegularExpression('/WooMarketplaceEdition::(?!class\b)\w+/', $source);
    }

    public function test_the_builds_differ_only_where_woo_requires_it(): void
    {
        $wporg = new WpOrgEdition;
        $woo = new WooMarketplaceEdition;

        self::assertSame([], $wporg->requestHeaders());
        self::assertSame(['X-Appinio-Distribution' => 'woo-marketplace'], $woo->requestHeaders());
        self::assertSame('/plugin/connected', $wporg->connectedEndpoint());
        self::assertSame('/woo/connected', $woo->connectedEndpoint());
        self::assertSame('https://my.app-in.io', $wporg->dashboardUrl());
        self::assertNull($woo->dashboardUrl());
        // wordpress.org pays through Stripe, the Woo build only through WooCommerce.com.
        self::assertSame('stripe', $wporg->billing()->name());
        self::assertSame('woocommerce.com', $woo->billing()->name());
    }
}
