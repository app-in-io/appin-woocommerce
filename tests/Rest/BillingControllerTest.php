<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Account\AccountCache;
use Appinio\Api\Client;
use Appinio\Billing\StripeBilling;
use Appinio\Edition\WooMarketplaceEdition;
use Appinio\Edition\WpOrgEdition;
use Appinio\Rest\BillingController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BillingControllerTest extends TestCase
{
    use FakesWordPress;

    private const RETURN_URL = 'https://shop.test/wp-admin/admin.php?page=appinio-search&tab=subscription&appinio_return=1';

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        $this->options = ['appinio_api_key' => 'sk_live_x', 'woocommerce_default_country' => 'NL'];
        $this->transients[AccountCache::TRANSIENT] = ['cached' => true];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function wporg(): BillingController
    {
        return new BillingController(new WpOrgEdition(new StripeBilling(new Client(edition: new WpOrgEdition))));
    }

    private function woo(): BillingController
    {
        $edition = new WooMarketplaceEdition;

        return new BillingController(new WooMarketplaceEdition(new \Appinio\Admin\WooBilling(new Client(edition: $edition))));
    }

    public function test_wporg_checkout_hands_off_to_stripe_checkout(): void
    {
        $this->answer('/plugin/checkout', 200, ['url' => 'https://checkout.stripe.com/c/pay/cs_test_1']);

        $response = $this->wporg()->checkout(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['url' => 'https://checkout.stripe.com/c/pay/cs_test_1'], $response->get_data());
        self::assertSame([
            'plan' => 'pro',
            'return_url' => 'https://shop.test/wp-admin/admin.php?page=appinio-search&tab=subscription&appinio_return=checkout',
            'cancel_url' => 'https://shop.test/wp-admin/admin.php?page=appinio-search&tab=subscription&appinio_return=cancelled',
            'country' => 'NL',
        ], $this->calls[0]['body']);
        self::assertArrayNotHasKey(AccountCache::TRANSIENT, $this->transients, 'the plan may change on Stripe');
    }

    public function test_wporg_portal_hands_off_to_the_stripe_portal(): void
    {
        $this->answer('/plugin/portal', 200, ['url' => 'https://billing.stripe.com/p/session/x']);

        $response = $this->wporg()->portal(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['url' => 'https://billing.stripe.com/p/session/x'], $response->get_data());
        self::assertSame(['return_url' => self::RETURN_URL], $this->calls[0]['body']);
    }

    public function test_wporg_cancel_opens_the_stripe_portal(): void
    {
        $this->answer('/plugin/portal', 200, ['url' => 'https://billing.stripe.com/p/session/x']);

        $response = $this->wporg()->cancel(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame('https://api.app-in.io/v1/plugin/portal', $this->calls[0]['url']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function foreignStripeUrls(): array
    {
        return [
            'portal host for a checkout' => ['/plugin/checkout', 'https://billing.stripe.com/p/session/x'],
            'look-alike host' => ['/plugin/checkout', 'https://checkout.stripe.com.evil.test/pay'],
            'plain http' => ['/plugin/checkout', 'http://checkout.stripe.com/pay'],
            'woocommerce.com' => ['/plugin/checkout', 'https://woocommerce.com/checkout'],
        ];
    }

    #[DataProvider('foreignStripeUrls')]
    public function test_wporg_never_sends_the_browser_to_another_host(string $path, string $url): void
    {
        $this->answer($path, 200, ['url' => $url]);

        $error = $this->wporg()->checkout(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_refused', $error->get_error_code());
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: int}>
     */
    public static function stripeFailures(): array
    {
        return [
            'email not verified' => [403, 'appinio_verify_email', 403],
            'billing rule refused' => [409, 'appinio_refused', 409],
            'server error' => [502, 'appinio_unreachable', 502],
        ];
    }

    #[DataProvider('stripeFailures')]
    public function test_wporg_failures_carry_the_api_reason(int $status, string $code, int $httpStatus): void
    {
        $this->answer('/plugin/checkout', $status, ['error' => 'Another plan source is live.']);

        $error = $this->wporg()->checkout(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame($code, $error->get_error_code());
        self::assertSame($httpStatus, $error->get_error_data()['status']);
        self::assertSame('Another plan source is live.', $error->get_error_data()['detail']);
    }

    public function test_wporg_has_no_billing_state_of_its_own(): void
    {
        $response = $this->wporg()->state(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['upstream' => 'stripe', 'state' => null], $response->get_data());
        self::assertSame([], $this->calls);
    }

    public function test_woo_checkout_hands_off_to_woocommerce_com_and_never_to_stripe(): void
    {
        $this->answer('/woo/subscribe', 201, ['confirmation_url' => 'https://woocommerce.com/checkout/abc']);

        $response = $this->woo()->checkout(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['url' => 'https://woocommerce.com/checkout/abc'], $response->get_data());
        self::assertSame('https://api.app-in.io/v1/woo/subscribe', $this->calls[0]['url']);
        self::assertSame('woo-marketplace', $this->calls[0]['headers']['X-Appinio-Distribution']);
    }

    public function test_woo_has_no_portal(): void
    {
        $error = $this->woo()->portal(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_unsupported', $error->get_error_code());
        self::assertSame([], $this->calls);
    }

    public function test_woo_cancel_cancels_on_woocommerce_com(): void
    {
        $this->answer('/woo/cancel', 200);

        $response = $this->woo()->cancel(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['done' => true], $response->get_data());
    }

    public function test_woo_refusals_keep_their_reason(): void
    {
        $this->answer('/woo/subscribe', 409, ['code' => 'contract_live']);

        $error = $this->woo()->checkout(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_contract_live', $error->get_error_code());
    }

    public function test_woo_state_comes_from_woocommerce_com(): void
    {
        $this->answer('/woo/billing', 200, ['plan' => 'free', 'contract' => null, 'can_subscribe' => true, 'price' => 49]);

        $response = $this->woo()->state(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame('woocommerce.com', $response->get_data()['upstream']);
        self::assertTrue($response->get_data()['state']['can_subscribe']);
    }

    public function test_woo_state_failure_is_an_error(): void
    {
        $this->answer('/woo/billing', 503);

        $error = $this->woo()->state(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_billing_unavailable', $error->get_error_code());
    }
}
