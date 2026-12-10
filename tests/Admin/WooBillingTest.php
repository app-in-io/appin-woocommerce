<?php

declare(strict_types=1);

namespace Appinio\Tests\Admin;

use Appinio\Admin\WooBilling;
use Appinio\Api\Client;
use Appinio\Edition\WooMarketplaceEdition;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * WooBilling subclass that captures redirects instead of exiting.
 */
class SpyWooBilling extends WooBilling
{
    public ?string $redirectedTo = null;

    public bool $redirectedBack = false;

    protected function redirectTo(string $url): void
    {
        $this->redirectedTo = $url;
    }

    protected function redirectBack(): void
    {
        $this->redirectedBack = true;
    }
}

class WooBillingTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: mixed}> */
    private array $calls = [];

    /** @var array<string, mixed> In-memory transients. */
    private array $transients = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('check_admin_referer')->justReturn(true);
        Functions\when('admin_url')->alias(static fn (string $path = '') => 'https://shop.test/wp-admin/' . $path);
        Functions\when('wp_parse_url')->alias(static fn (string $url, int $component = -1) => parse_url($url, $component));
        Functions\when('sanitize_key')->alias(static fn ($key) => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('__')->returnArg();
        Functions\when('esc_html__')->returnArg();
        Functions\when('esc_html')->returnArg();
        Functions\when('esc_attr')->returnArg();
        Functions\when('esc_url')->returnArg();
        Functions\when('esc_js')->returnArg();
        Functions\when('wp_nonce_field')->justReturn('');
        Functions\when('submit_button')->alias(static function (string $text): void {
            echo '<button>' . $text . '</button>';
        });
        Functions\when('number_format_i18n')->alias(static fn ($number, $decimals = 0) => number_format((float) $number, (int) $decimals));
        Functions\when('get_option')->justReturn('Y-m-d');
        Functions\when('wp_date')->alias(static fn (string $format, int $timestamp) => gmdate($format, $timestamp));
        // The real Client: its HTTP layer is stubbed per test by client().
        Functions\when('get_locale')->justReturn('en_US');
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('wp_json_encode')->alias(static fn ($data) => json_encode($data));
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('get_transient')->alias(fn (string $key) => $this->transients[$key] ?? false);
        Functions\when('set_transient')->alias(function (string $key, $value): bool {
            $this->transients[$key] = $value;

            return true;
        });
        Functions\when('delete_transient')->alias(function (string $key): bool {
            unset($this->transients[$key]);

            return true;
        });
    }

    private function render(WooBilling $billing): string
    {
        ob_start();
        $billing->render();

        return (string) ob_get_clean();
    }

    /**
     * Stubs the API answer and returns a client that records its calls.
     *
     * @param  array<string, mixed>  $body
     */
    private function client(int $status, array $body): Client
    {
        Functions\when('wp_remote_request')->alias(function (string $url, array $args) {
            $this->calls[] = ['method' => $args['method'], 'url' => $url, 'body' => isset($args['body']) ? json_decode($args['body'], true) : null];

            return 'RESP';
        });
        Functions\when('wp_remote_retrieve_response_code')->justReturn($status);
        Functions\when('wp_remote_retrieve_body')->justReturn((string) json_encode($body));

        return new Client(edition: new WooMarketplaceEdition);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_allows_no_redirect_host_for_the_whole_site(): void
    {
        (new WooBilling($this->client(200, [])))->register();

        self::assertFalse(has_filter('allowed_redirect_hosts'));
        self::assertNotFalse(has_action('admin_post_appinio_woo_subscribe'));
    }

    public function test_upgrade_sends_the_merchant_to_the_woocommerce_com_payment_page(): void
    {
        $client = $this->client(201, ['confirmation_url' => 'https://woocommerce.com/checkout/abc']);
        $allow = null;
        Filters\expectAdded('allowed_redirect_hosts')->once()->whenHappen(static function (callable $callback) use (&$allow): void {
            $allow = $callback;
        });

        $billing = new SpyWooBilling($client);
        $billing->handleSubscribe();

        self::assertSame('https://woocommerce.com/checkout/abc', $billing->redirectedTo);
        self::assertSame('https://api.app-in.io/v1/woo/subscribe', $this->calls[0]['url']);
        self::assertSame(['return_url' => 'https://shop.test/wp-admin/admin.php?page=appinio-search'], $this->calls[0]['body']);
        self::assertIsCallable($allow);
        self::assertSame(['shop.test', 'woocommerce.com'], $allow(['shop.test']));
        self::assertSame(1, $this->transients['appinio_woo_checkout_7']);
    }

    public function test_upgrade_allows_only_the_checked_woocommerce_com_subdomain(): void
    {
        $client = $this->client(201, ['confirmation_url' => 'https://sandbox.woocommerce.com/checkout/abc']);
        $allow = null;
        Filters\expectAdded('allowed_redirect_hosts')->once()->whenHappen(static function (callable $callback) use (&$allow): void {
            $allow = $callback;
        });

        $billing = new SpyWooBilling($client);
        $billing->handleSubscribe();

        self::assertSame('https://sandbox.woocommerce.com/checkout/abc', $billing->redirectedTo);
        self::assertIsCallable($allow);
        self::assertSame(['sandbox.woocommerce.com'], $allow([]));
    }

    public function test_upgrade_never_redirects_outside_woocommerce_com(): void
    {
        $client = $this->client(201, ['confirmation_url' => 'https://woocommerce.com.evil.test/pay']);
        Filters\expectAdded('allowed_redirect_hosts')->never();

        $billing = new SpyWooBilling($client);
        $billing->handleSubscribe();

        self::assertNull($billing->redirectedTo);
        self::assertTrue($billing->redirectedBack);
        self::assertSame('refused', $this->transients['appinio_woo_notice_7']);
        self::assertArrayNotHasKey('appinio_woo_checkout_7', $this->transients);
    }

    public function test_a_refused_upgrade_comes_back_with_the_reason(): void
    {
        $client = $this->client(409, ['code' => 'own_billing_source']);

        $billing = new SpyWooBilling($client);
        $billing->handleSubscribe();

        self::assertSame('own_billing_source', $this->transients['appinio_woo_notice_7']);
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function failuresWithoutCode(): array
    {
        return [
            'network error' => [0, 'unreachable'],
            'rate limited' => [429, 'unreachable'],
            'server error' => [503, 'unreachable'],
            'validation error' => [422, 'refused'],
            'woo routes not configured' => [404, 'refused'],
        ];
    }

    #[DataProvider('failuresWithoutCode')]
    public function test_a_failure_without_a_code_says_unreachable_only_when_a_retry_can_help(int $status, string $notice): void
    {
        $billing = new SpyWooBilling($this->client($status, ['message' => 'nope']));
        $billing->handleSubscribe();

        self::assertSame($notice, $this->transients['appinio_woo_notice_7']);
    }

    public function test_a_notice_shows_once(): void
    {
        $this->transients['appinio_woo_notice_7'] = 'canceled';
        $client = $this->client(200, ['plan' => 'pro', 'contract' => null, 'can_subscribe' => false]);

        self::assertStringContainsString('Your subscription is canceled', $this->render(new WooBilling($client)));
        self::assertStringNotContainsString('Your subscription is canceled', $this->render(new WooBilling($client)));
    }

    public function test_cancel_comes_back_with_a_confirmation(): void
    {
        $client = $this->client(200, ['plan' => 'pro']);

        $billing = new SpyWooBilling($client);
        $billing->handleCancel();

        self::assertTrue($billing->redirectedBack);
        self::assertSame('canceled', $this->transients['appinio_woo_notice_7']);
    }

    public function test_a_free_store_sees_the_upgrade_offer(): void
    {
        $client = $this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => null, 'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Free plan', $html);
        self::assertStringContainsString('$49 a month', $html);
        self::assertStringContainsString('Upgrade to Pro', $html);
        self::assertStringContainsString("this.querySelector('[type=submit]').disabled = true;", $html);
        self::assertStringNotContainsString('Cancel subscription', $html);
        self::assertSame('https://api.app-in.io/v1/woo/billing', $this->calls[0]['url']);
    }

    public function test_back_from_checkout_it_refreshes_and_shows_payment_pending(): void
    {
        $this->transients['appinio_woo_checkout_7'] = 1;
        $client = $this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => ['status' => 'pending', 'next_payment_date' => null, 'end_date' => null],
            'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Payment pending', $html);
        self::assertStringNotContainsString('Upgrade to Pro', $html, 'a second purchase would cancel the pending one');
        self::assertSame('https://api.app-in.io/v1/woo/billing?refresh=1', $this->calls[0]['url']);
        self::assertArrayHasKey('appinio_woo_checkout_7', $this->transients, 'still pending: keep re-reading');
    }

    public function test_a_pending_contract_without_an_open_checkout_keeps_the_upgrade_offer(): void
    {
        $client = $this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => ['status' => 'pending', 'next_payment_date' => null, 'end_date' => null],
            'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringNotContainsString('Payment pending', $html);
        self::assertStringContainsString('Upgrade to Pro', $html, 'an abandoned checkout must not block a new one');
    }

    public function test_a_live_contract_refusal_also_covers_a_purchase_in_progress(): void
    {
        $client = $this->client(409, ['code' => 'contract_live']);
        (new SpyWooBilling($client))->handleSubscribe();

        $html = $this->render(new WooBilling($this->client(200, ['plan' => 'free'])));

        self::assertStringContainsString('or a purchase is in progress', $html);
    }

    public function test_upgrade_and_cancel_outwait_the_api_and_are_sent_once(): void
    {
        $timeouts = [];
        Functions\when('wp_remote_request')->alias(function (string $url, array $args) use (&$timeouts) {
            $timeouts[] = $args['timeout'];

            return 'RESP';
        });
        Functions\when('wp_remote_retrieve_response_code')->justReturn(503);
        Functions\when('wp_remote_retrieve_body')->justReturn('{}');

        $client = new Client(edition: new WooMarketplaceEdition);
        $client->wooSubscribe('https://shop.test/wp-admin/admin.php?page=appinio-search');
        $client->wooCancel();

        self::assertSame([50, 35], $timeouts, 'one attempt each, even on a 503: a retry would repeat the purchase');
    }

    public function test_once_the_checkout_has_an_outcome_it_stops_refreshing(): void
    {
        $this->transients['appinio_woo_checkout_7'] = 1;
        $client = $this->client(200, [
            'plan' => 'pro', 'trial_ends_at' => null,
            'contract' => ['status' => 'active', 'next_payment_date' => '2027-01-27T00:00:00+00:00', 'end_date' => null],
            'can_subscribe' => false, 'price' => 49, 'currency' => 'USD',
        ]);

        $html = $this->render(new WooBilling($client));
        $this->render(new WooBilling($client));

        self::assertStringNotContainsString('Payment pending', $html);
        self::assertArrayNotHasKey('appinio_woo_checkout_7', $this->transients);
        self::assertSame('https://api.app-in.io/v1/woo/billing?refresh=1', $this->calls[0]['url']);
        self::assertSame('https://api.app-in.io/v1/woo/billing', $this->calls[1]['url']);
    }

    public function test_a_pro_store_sees_the_next_payment_and_can_cancel(): void
    {
        $client = $this->client(200, [
            'plan' => 'pro', 'trial_ends_at' => null,
            'contract' => ['status' => 'active', 'next_payment_date' => '2027-01-27T00:00:00+00:00', 'end_date' => null],
            'can_subscribe' => false, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Pro plan', $html);
        self::assertStringContainsString('Next payment: 2027-01-27', $html);
        self::assertStringContainsString('Cancel subscription', $html);
        self::assertStringNotContainsString('Upgrade to Pro', $html);
    }

    public function test_a_store_on_trial_sees_when_the_trial_ends(): void
    {
        $client = $this->client(200, [
            'plan' => 'pro', 'trial_ends_at' => '2099-02-01T00:00:00+00:00',
            'contract' => ['status' => 'active', 'next_payment_date' => '2099-02-01T00:00:00+00:00', 'end_date' => null],
            'can_subscribe' => false, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Trial ends 2099-02-01.', $html);
    }

    public function test_an_ended_trial_is_not_shown(): void
    {
        $client = $this->client(200, [
            'plan' => 'free', 'trial_ends_at' => '2020-01-01T00:00:00+00:00', 'contract' => null,
            'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringNotContainsString('Trial ends', $html);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function missingPrices(): array
    {
        return ['zero' => [0], 'missing' => [null], 'not a number' => ['soon']];
    }

    #[DataProvider('missingPrices')]
    public function test_without_a_price_the_offer_shows_no_amount(mixed $price): void
    {
        $client = $this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => null, 'can_subscribe' => true, 'price' => $price, 'currency' => 'USD',
        ]);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringNotContainsString('a month', $html);
        self::assertStringContainsString('Upgrade to Pro', $html);
    }

    public function test_the_plan_request_is_short_and_not_retried(): void
    {
        $this->transients['appinio_woo_checkout_7'] = 1;
        $timeouts = [];
        Functions\when('wp_remote_request')->alias(function (string $url, array $args) use (&$timeouts) {
            $timeouts[] = $args['timeout'];

            return 'RESP';
        });
        Functions\when('wp_remote_retrieve_response_code')->justReturn(503);
        Functions\when('wp_remote_retrieve_body')->justReturn('{}');

        $this->render(new WooBilling(new Client(edition: new WooMarketplaceEdition)));
        unset($this->transients['appinio_woo_checkout_7']);
        $this->render(new WooBilling(new Client(edition: new WooMarketplaceEdition)));

        self::assertSame([20, 8], $timeouts, 'a refresh outwaits the API\'s own WooCommerce.com read');
    }

    public function test_it_says_so_when_the_plan_cannot_load(): void
    {
        $client = $this->client(0, []);

        ob_start();
        (new WooBilling($client))->render();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Could not load your plan', $html);
    }
}
