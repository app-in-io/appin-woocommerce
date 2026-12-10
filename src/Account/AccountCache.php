<?php

declare(strict_types=1);

namespace Appinio\Account;

use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The account payload from `GET /v1/plugin/account` (plan, usage, keys), cached for one
 * hour. The Subscription tab reads it, and the quota notices read only the cache, so an
 * ordinary admin page never waits for the API.
 */
final class AccountCache
{
    public const TRANSIENT = 'appinio_account';

    private const TTL = 3600;

    public function __construct(private ?Client $client = null) {}

    /**
     * The account payload: from the cache, or from the API on a miss or with `$refresh`.
     * Only a successful answer is cached.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function fetch(bool $refresh = false): array
    {
        $cached = $refresh ? null : $this->cached();

        if ($cached !== null) {
            return ['ok' => true, 'status' => 200, 'body' => $cached];
        }

        $result = $this->client()->pluginAccount(self::storeCountry());

        if ($result['ok']) {
            set_transient(self::TRANSIENT, $result['body'], self::TTL);
        }

        return $result;
    }

    /**
     * The cached payload, or null. Never calls the API.
     *
     * @return array<string, mixed>|null
     */
    public function cached(): ?array
    {
        $cached = get_transient(self::TRANSIENT);

        return \is_array($cached) ? $cached : null;
    }

    public function flush(): void
    {
        delete_transient(self::TRANSIENT);
    }

    /**
     * The WooCommerce store's base country (`DE` from `DE:BE`), or null. The API uses it for
     * the display currency until the account has a billing profile.
     */
    public static function storeCountry(): ?string
    {
        $country = strtoupper(substr((string) get_option('woocommerce_default_country', ''), 0, 2));

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null;
    }

    private function client(): Client
    {
        return $this->client ??= new Client;
    }
}
