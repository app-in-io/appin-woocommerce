<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Edition\WpOrgEdition;
use Appinio\Rest\ConnectController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConnectControllerTest extends TestCase
{
    use FakesWordPress;

    private const PENDING = 'appinio_registration_pending_7';

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        Functions\when('sanitize_email')->alias(static fn ($email) => trim((string) $email));
        Functions\when('is_email')->alias(static fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false);
        Functions\when('get_user_locale')->justReturn('de_DE');
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function controller(): ConnectController
    {
        return new ConnectController;
    }

    public function test_request_otp_asks_for_a_code_with_reconnect_and_opens_the_code_step(): void
    {
        $this->answer('/register/request-otp', 202, ['status' => 'otp_sent', 'expires_in' => 600]);

        $response = $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'owner@shop.test', 'name' => 'Shop', 'consent' => true]));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['status' => 'sent', 'email' => 'owner@shop.test', 'resend_in' => 60], $response->get_data());
        self::assertSame('https://api.app-in.io/v1/register/request-otp', $this->calls[0]['url']);
        self::assertSame([
            'email' => 'owner@shop.test',
            'store_url' => 'https://shop.test',
            'name' => 'Shop',
            'locale' => 'de_DE',
            'reconnect' => true,
        ], $this->calls[0]['body']);
        self::assertSame('owner@shop.test', $this->transients[self::PENDING]['email']);
    }

    public function test_request_otp_without_consent_calls_nothing(): void
    {
        $error = $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'owner@shop.test', 'consent' => false]));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_consent_required', $error->get_error_code());
        self::assertSame([], $this->calls);
    }

    public function test_request_otp_with_an_invalid_email_calls_nothing(): void
    {
        $error = $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'not-an-email', 'consent' => true]));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_invalid_email', $error->get_error_code());
        self::assertSame([], $this->calls);
    }

    public function test_a_cooldown_still_opens_the_code_step(): void
    {
        $this->answer('/register/request-otp', 429, ['retry_after' => 42]);

        $response = $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'owner@shop.test', 'consent' => '1']));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['status' => 'cooldown', 'email' => 'owner@shop.test', 'resend_in' => 42], $response->get_data());
        self::assertArrayHasKey(self::PENDING, $this->transients);
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: int}>
     */
    public static function otpFailures(): array
    {
        return [
            'managed by another integration' => [409, 'appinio_domain_taken', 409],
            'invalid input' => [422, 'appinio_invalid', 422],
            'network error' => [0, 'appinio_unreachable', 502],
            'server error' => [500, 'appinio_unreachable', 502],
        ];
    }

    #[DataProvider('otpFailures')]
    public function test_request_otp_failures(int $status, string $code, int $httpStatus): void
    {
        $this->answer('/register/request-otp', $status);

        $error = $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'owner@shop.test', 'consent' => true]));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame($code, $error->get_error_code());
        self::assertSame($httpStatus, $error->get_error_data()['status']);
        self::assertArrayNotHasKey(self::PENDING, $this->transients);
    }

    public function test_verify_of_a_new_store_saves_the_keys_and_keeps_the_wizard_open(): void
    {
        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => 'Shop', 'resend_at' => time()];
        $this->answer('/register/verify', 201, ['api_key' => 'sk_live_new', 'public_key' => 'pk_live_new', 'site' => ['created' => true]]);

        $response = $this->controller()->verify(new \WP_REST_Request(['code' => '12 34 56']));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['connected' => true, 'created' => true, 'onboarding' => true], $response->get_data());
        self::assertSame(['email' => 'owner@shop.test', 'store_url' => 'https://shop.test', 'code' => '123456'], $this->calls[0]['body']);
        self::assertSame('sk_live_new', $this->options['appinio_api_key']);
        self::assertSame('pk_live_new', $this->options['appinio_public_key']);
        self::assertSame(1, $this->options['appinio_onboarding_pending']);
        self::assertArrayNotHasKey(self::PENDING, $this->transients);
    }

    public function test_verify_of_a_reconnect_goes_straight_to_the_tabs(): void
    {
        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => '', 'resend_at' => time()];
        $this->options['appinio_onboarding_pending'] = 1;
        $this->transients['appinio_account'] = ['old' => true];
        $this->answer('/register/verify', 200, ['api_key' => 'sk_live_rotated', 'public_key' => 'pk_live_rotated', 'site' => ['created' => false]]);

        $response = $this->controller()->verify(new \WP_REST_Request(['code' => '123456']));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['connected' => true, 'created' => false, 'onboarding' => false], $response->get_data());
        self::assertSame('sk_live_rotated', $this->options['appinio_api_key']);
        self::assertArrayNotHasKey('appinio_onboarding_pending', $this->options);
        self::assertArrayNotHasKey('appinio_account', $this->transients, 'the cached account belongs to the old key');
    }

    public function test_verify_without_site_created_flag_does_not_start_the_wizard(): void
    {
        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => '', 'resend_at' => time()];
        $this->answer('/register/verify', 201, ['api_key' => 'sk_live_new', 'public_key' => 'pk_live_new']);

        $this->controller()->verify(new \WP_REST_Request(['code' => '123456']));

        self::assertArrayNotHasKey('appinio_onboarding_pending', $this->options);
    }

    /**
     * @return array<string, array{0: int, 1: array<string, mixed>, 2: string}>
     */
    public static function verifyFailures(): array
    {
        return [
            'wrong code' => [422, ['error' => 'Invalid code.'], 'appinio_invalid_code'],
            'second store' => [402, ['code' => 'upgrade_required'], 'appinio_upgrade_required'],
            'domain taken' => [409, [], 'appinio_domain_taken'],
            'server error' => [500, [], 'appinio_unreachable'],
            'success without a key' => [201, [], 'appinio_unreachable'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('verifyFailures')]
    public function test_verify_failures_keep_the_code_step(int $status, array $body, string $code): void
    {
        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => '', 'resend_at' => time()];
        $this->answer('/register/verify', $status, $body);

        $error = $this->controller()->verify(new \WP_REST_Request(['code' => '123456']));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame($code, $error->get_error_code());
        self::assertArrayHasKey(self::PENDING, $this->transients);
        self::assertArrayNotHasKey('appinio_api_key', $this->options);
    }

    public function test_verify_without_a_code_step_says_it_expired(): void
    {
        $error = $this->controller()->verify(new \WP_REST_Request(['code' => '123456']));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_session_expired', $error->get_error_code());
        self::assertSame([], $this->calls);
    }

    public function test_reset_closes_the_code_step(): void
    {
        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => '', 'resend_at' => time()];

        $this->controller()->reset(new \WP_REST_Request);

        self::assertArrayNotHasKey(self::PENDING, $this->transients);
    }

    public function test_a_pasted_secret_key_is_checked_before_it_is_saved(): void
    {
        $this->options['woocommerce_default_country'] = 'DE:BE';
        $account = ['keys' => ['public_key' => 'pk_live_from_api', 'secret_key_prefix' => 'sk_live_abcd']];
        $this->answer('/plugin/account', 200, $account);

        $response = $this->controller()->pasteKey(new \WP_REST_Request(['secret_key' => ' sk_live_pasted ']));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['connected' => true, 'created' => false, 'onboarding' => true], $response->get_data());
        self::assertSame('https://api.app-in.io/v1/plugin/account?country=DE', $this->calls[0]['url']);
        self::assertSame('sk_live_pasted', $this->calls[0]['headers']['X-API-Key']);
        self::assertSame('sk_live_pasted', $this->options['appinio_api_key']);
        self::assertSame('pk_live_from_api', $this->options['appinio_public_key']);
        self::assertSame($account, $this->transients['appinio_account']);
    }

    public function test_a_rejected_key_saves_nothing(): void
    {
        $this->answer('/plugin/account', 401, ['error' => 'Invalid API key.']);

        $error = $this->controller()->pasteKey(new \WP_REST_Request(['secret_key' => 'sk_live_wrong']));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_key_rejected', $error->get_error_code());
        self::assertArrayNotHasKey('appinio_api_key', $this->options);
    }

    public function test_a_public_key_is_refused_without_a_call(): void
    {
        $error = $this->controller()->pasteKey(new \WP_REST_Request(['secret_key' => 'pk_live_abc']));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_public_key', $error->get_error_code());
        self::assertSame([], $this->calls);
    }

    public function test_the_open_code_step_is_part_of_the_boot_data(): void
    {
        self::assertNull($this->controller()->pendingForBoot());

        $this->transients[self::PENDING] = ['email' => 'owner@shop.test', 'name' => '', 'resend_at' => time() + 30];
        $pending = $this->controller()->pendingForBoot();

        self::assertNotNull($pending);
        self::assertSame('owner@shop.test', $pending['email']);
        self::assertGreaterThan(25, $pending['resend_in']);
    }

    public function test_routes_need_the_shop_manager_capability(): void
    {
        $routes = [];
        Functions\when('register_rest_route')->alias(static function (string $namespace, string $path, array $args) use (&$routes): void {
            $routes[$namespace . $path] = $args;
        });
        $asked = [];
        Functions\when('current_user_can')->alias(static function (string $capability) use (&$asked): bool {
            $asked[] = $capability;

            return false;
        });

        $controller = $this->controller();
        $controller->registerRoutes();

        self::assertSame(['appinio/v1/connect/request-otp', 'appinio/v1/connect/verify', 'appinio/v1/connect/reset', 'appinio/v1/connect/key'], array_keys($routes));

        foreach ($routes as $route) {
            self::assertSame([$controller, 'canManage'], $route['permission_callback']);
        }

        self::assertFalse($controller->canManage());
        self::assertSame(['manage_woocommerce'], $asked);
    }

    public function test_the_wporg_build_sends_no_distribution_header(): void
    {
        $this->answer('/register/request-otp', 202);

        $this->controller()->requestOtp(new \WP_REST_Request(['email' => 'owner@shop.test', 'consent' => true]));

        self::assertSame(WpOrgEdition::NAME, \Appinio\Plugin::instance()->edition()->name());
        self::assertArrayNotHasKey('X-Appinio-Distribution', $this->calls[0]['headers']);
    }
}
