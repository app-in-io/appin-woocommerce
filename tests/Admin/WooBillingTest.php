<?php

declare(strict_types=1);

namespace Appinio\Tests\Admin;

use Appinio\Admin\WooBilling;
use Appinio\Api\Client;
use Appinio\Edition\WooMarketplaceEdition;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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

    public function test_upgrade_answers_the_woocommerce_com_payment_page(): void
    {
        $billing = new WooBilling($this->client(201, ['confirmation_url' => 'https://woocommerce.com/checkout/abc']));

        self::assertSame(['ok' => true, 'url' => 'https://woocommerce.com/checkout/abc'], $billing->checkout('DE'));
        self::assertSame('https://api.app-in.io/v1/woo/subscribe', $this->calls[0]['url']);
        self::assertSame(['return_url' => 'https://shop.test/wp-admin/admin.php?page=appinio-search'], $this->calls[0]['body']);
        self::assertSame(1, $this->transients['appinio_woo_checkout_7']);
    }

    public function test_upgrade_accepts_a_woocommerce_com_subdomain(): void
    {
        $billing = new WooBilling($this->client(201, ['confirmation_url' => 'https://sandbox.woocommerce.com/checkout/abc']));

        self::assertSame('https://sandbox.woocommerce.com/checkout/abc', $billing->checkout(null)['url'] ?? null);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function foreignUrls(): array
    {
        return [
            'look-alike host' => ['https://woocommerce.com.evil.test/pay'],
            'plain http' => ['http://woocommerce.com/pay'],
            'stripe' => ['https://checkout.stripe.com/pay'],
        ];
    }

    #[DataProvider('foreignUrls')]
    public function test_upgrade_never_sends_the_browser_outside_woocommerce_com(string $url): void
    {
        $billing = new WooBilling($this->client(201, ['confirmation_url' => $url]));

        self::assertSame(['ok' => false, 'code' => 'refused'], $billing->checkout(null));
        self::assertArrayNotHasKey('appinio_woo_checkout_7', $this->transients);
    }

    public function test_a_refused_upgrade_comes_back_with_the_reason(): void
    {
        $billing = new WooBilling($this->client(409, ['code' => 'own_billing_source']));

        self::assertSame(['ok' => false, 'code' => 'own_billing_source'], $billing->checkout(null));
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
    public function test_a_failure_without_a_code_says_unreachable_only_when_a_retry_can_help(int $status, string $code): void
    {
        $billing = new WooBilling($this->client($status, ['message' => 'nope']));

        self::assertSame($code, $billing->checkout(null)['code'] ?? null);
    }

    public function test_cancel_reports_the_outcome(): void
    {
        self::assertSame(['ok' => true], (new WooBilling($this->client(200, ['plan' => 'pro'])))->cancel());
        self::assertSame(['ok' => false, 'code' => 'unreachable'], (new WooBilling($this->client(503, [])))->cancel());
    }

    public function test_there_is_no_portal_outside_woocommerce_com(): void
    {
        self::assertSame(['ok' => false, 'code' => 'unsupported'], (new WooBilling($this->client(200, [])))->portal());
        self::assertSame([], $this->calls);
    }

    public function test_a_free_store_can_subscribe(): void
    {
        $state = (new WooBilling($this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => null, 'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ])))->state();

        self::assertTrue($state['ok']);
        self::assertSame('free', $state['plan']);
        self::assertSame(49.0, $state['price']);
        self::assertTrue($state['can_subscribe']);
        self::assertFalse($state['can_cancel']);
        self::assertFalse($state['payment_pending']);
        self::assertSame('https://api.app-in.io/v1/woo/billing', $this->calls[0]['url']);
    }

    public function test_back_from_checkout_it_refreshes_and_reports_payment_pending(): void
    {
        $this->transients['appinio_woo_checkout_7'] = 1;
        $state = (new WooBilling($this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => ['status' => 'pending', 'next_payment_date' => null, 'end_date' => null],
            'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ])))->state();

        self::assertTrue($state['payment_pending']);
        self::assertFalse($state['can_subscribe'], 'a second purchase would cancel the pending one');
        self::assertSame('https://api.app-in.io/v1/woo/billing?refresh=1', $this->calls[0]['url']);
        self::assertArrayHasKey('appinio_woo_checkout_7', $this->transients, 'still pending: keep re-reading');
    }

    public function test_a_pending_contract_without_an_open_checkout_keeps_the_upgrade_offer(): void
    {
        $state = (new WooBilling($this->client(200, [
            'plan' => 'free', 'trial_ends_at' => null, 'contract' => ['status' => 'pending', 'next_payment_date' => null, 'end_date' => null],
            'can_subscribe' => true, 'price' => 49, 'currency' => 'USD',
        ])))->state();

        self::assertFalse($state['payment_pending']);
        self::assertTrue($state['can_subscribe'], 'an abandoned checkout must not block a new one');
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

        $billing = new WooBilling(new Client(edition: new WooMarketplaceEdition));
        $billing->checkout(null);
        $billing->cancel();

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

        $state = (new WooBilling($client))->state();
        (new WooBilling($client))->state();

        self::assertFalse($state['payment_pending']);
        self::assertArrayNotHasKey('appinio_woo_checkout_7', $this->transients);
        self::assertSame('https://api.app-in.io/v1/woo/billing?refresh=1', $this->calls[0]['url']);
        self::assertSame('https://api.app-in.io/v1/woo/billing', $this->calls[1]['url']);
    }

    public function test_a_pro_store_sees_the_next_payment_and_can_cancel(): void
    {
        $state = (new WooBilling($this->client(200, [
            'plan' => 'pro', 'trial_ends_at' => null,
            'contract' => ['status' => 'active', 'next_payment_date' => '2027-01-27T00:00:00+00:00', 'end_date' => null],
            'can_subscribe' => false, 'price' => 49, 'currency' => 'USD',
        ])))->state();

        self::assertSame('pro', $state['plan']);
        self::assertSame(['status' => 'active', 'next_payment_date' => '2027-01-27T00:00:00+00:00', 'end_date' => null], $state['contract']);
        self::assertTrue($state['can_cancel']);
        self::assertFalse($state['can_subscribe']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function missingPrices(): array
    {
        return ['zero' => [0], 'missing' => [null], 'not a number' => ['soon']];
    }

    #[DataProvider('missingPrices')]
    public function test_without_a_price_the_state_has_no_amount(mixed $price): void
    {
        $state = (new WooBilling($this->client(200, [
            'plan' => 'free', 'trial_ends_at' => 'not a date', 'contract' => null, 'can_subscribe' => true, 'price' => $price, 'currency' => 'USD',
        ])))->state();

        self::assertNull($state['price']);
        self::assertNull($state['trial_ends_at']);
        self::assertTrue($state['can_subscribe']);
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

        (new WooBilling(new Client(edition: new WooMarketplaceEdition)))->state();
        unset($this->transients['appinio_woo_checkout_7']);
        (new WooBilling(new Client(edition: new WooMarketplaceEdition)))->state();

        self::assertSame([20, 8], $timeouts, 'a refresh outwaits the API\'s own WooCommerce.com read');
    }

    public function test_it_says_so_when_the_plan_cannot_load(): void
    {
        self::assertSame(['ok' => false, 'code' => 'unreachable'], (new WooBilling($this->client(0, [])))->state());
    }
}
