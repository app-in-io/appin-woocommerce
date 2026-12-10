<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\AccountCache;
use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The AI provider section (BYOK, own LLM key). The API never returns the key, and this
 * route never sends one back to the browser. An empty key or endpoint keeps the saved one.
 * The API saves without a test call: a wrong key shows up in the LLM failure alert.
 */
final class LlmController extends RestController
{
    private const FIELDS = ['provider', 'api_key', 'model', 'endpoint', 'api_version'];

    public function __construct(
        private ?Client $client = null,
        private AccountCache $cache = new AccountCache,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/llm', 'GET', [$this, 'show']);
        $this->route('/llm', 'PUT', [$this, 'update']);
    }

    public function show(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = $this->client()->pluginLlm();

        return $result['ok'] ? self::ok($result['body']) : self::upstreamError($result);
    }

    public function update(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $settings = [];

        foreach (self::FIELDS as $field) {
            $value = trim(self::stringParam($request, $field));

            // An empty key or endpoint means "keep the saved one"; an empty model clears it.
            if ($value !== '' || $field === 'model') {
                $settings[$field] = $value === '' ? null : $value;
            }
        }

        $result = $this->client()->updatePluginLlm($settings);

        if (! $result['ok']) {
            return self::upstreamError($result);
        }

        // The token limit on the Subscription tab depends on the provider.
        $this->cache->flush();

        return self::ok($result['body']);
    }

    private function client(): Client
    {
        return $this->client ?? new Client;
    }
}
