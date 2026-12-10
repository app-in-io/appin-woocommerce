<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Account\AccountCache;
use Appinio\Rest\LlmController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class LlmControllerTest extends TestCase
{
    use FakesWordPress;

    /** @var array<string, mixed> */
    private const SETTINGS = [
        'provider' => 'openai', 'model' => null, 'default_model' => 'gpt-6-luna',
        'key_set' => true, 'key_last4' => '9f2c', 'endpoint_set' => false, 'api_version' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        $this->options = ['appinio_api_key' => 'sk_live_x'];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_show_passes_the_provider_without_the_key(): void
    {
        $this->answer('/plugin/llm', 200, self::SETTINGS);

        $response = (new LlmController)->show(new \WP_REST_Request);

        self::assertSame(self::SETTINGS, $response->get_data());
        self::assertSame('GET', $this->calls[0]['method']);
    }

    public function test_update_sends_only_the_fields_that_change(): void
    {
        $this->transients[AccountCache::TRANSIENT] = ['byok' => false];
        $this->answer('/plugin/llm', 200, self::SETTINGS);

        $response = (new LlmController)->update(new \WP_REST_Request([
            'provider' => 'openai',
            'api_key' => '',
            'model' => '',
            'endpoint' => '',
        ]));

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame('PUT', $this->calls[0]['method']);
        // An empty key keeps the saved key; an empty model clears the model.
        self::assertSame(['provider' => 'openai', 'model' => null], $this->calls[0]['body']);
        self::assertArrayNotHasKey(AccountCache::TRANSIENT, $this->transients, 'the token limit depends on the provider');
    }

    public function test_a_new_key_is_sent_once_and_never_returned(): void
    {
        $this->answer('/plugin/llm', 200, self::SETTINGS);

        $response = (new LlmController)->update(new \WP_REST_Request(['provider' => 'openai', 'api_key' => 'sk-proj-secret9f2c', 'model' => 'gpt-6']));

        self::assertSame('sk-proj-secret9f2c', $this->calls[0]['body']['api_key']);
        self::assertStringNotContainsString('sk-proj-secret', (string) json_encode($response->get_data()));
    }

    public function test_validation_errors_come_back_per_field(): void
    {
        $this->answer('/plugin/llm', 422, ['message' => 'Invalid.', 'errors' => ['api_key' => ['The api key field is required.']]]);

        $error = (new LlmController)->update(new \WP_REST_Request(['provider' => 'anthropic']));

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_invalid', $error->get_error_code());
        self::assertSame(['api_key' => ['The api key field is required.']], $error->get_error_data()['errors']);
    }
}
