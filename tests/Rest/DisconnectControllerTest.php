<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Rest\DisconnectController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class DisconnectControllerTest extends TestCase
{
    use FakesWordPress;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        $this->options = [
            'appinio_api_key' => 'sk_live_old',
            'appinio_public_key' => 'pk_live_old',
            'appinio_onboarding_pending' => 1,
            'appinio_widget_theme' => 'dark',
        ];
        $this->transients = ['appinio_account' => ['plan' => []], 'appinio_remote_counts' => ['available' => true]];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_disconnect_revokes_on_the_api_then_forgets_the_keys(): void
    {
        $this->answer('/plugin/disconnect', 200, ['status' => 'disconnected', 'revoked_keys' => 2]);

        $response = (new DisconnectController)->disconnect(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(['connected' => false], $response->get_data());
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('https://api.app-in.io/v1/plugin/disconnect', $this->calls[0]['url']);
        self::assertSame('sk_live_old', $this->calls[0]['headers']['X-API-Key']);
        self::assertSame(['appinio_widget_theme' => 'dark'], $this->options, 'settings stay, keys go');
        self::assertSame([], $this->transients);
    }

    public function test_a_key_the_api_already_rejects_is_forgotten_too(): void
    {
        $this->answer('/plugin/disconnect', 401, ['error' => 'Invalid API key.']);

        $response = (new DisconnectController)->disconnect(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertArrayNotHasKey('appinio_api_key', $this->options);
    }

    public function test_the_keys_stay_when_the_api_cannot_revoke_them(): void
    {
        $this->answer('/plugin/disconnect', 503);

        $error = (new DisconnectController)->disconnect(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_unreachable', $error->get_error_code());
        self::assertSame('sk_live_old', $this->options['appinio_api_key']);
    }

    public function test_a_paused_account_says_so(): void
    {
        $this->answer('/plugin/disconnect', 403, ['error' => 'Site paused.']);

        $error = (new DisconnectController)->disconnect(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_account_blocked', $error->get_error_code());
        self::assertSame('sk_live_old', $this->options['appinio_api_key']);
    }
}
