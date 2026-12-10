<?php

declare(strict_types=1);

namespace Appinio\Account;

use Appinio\Sync\RemoteIndexState;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The store's connection to Appinio: the two keys in the options, and the first-run flag.
 *
 * The wizard shows while there is no secret key, or while `appinio_onboarding_pending` is
 * set. The flag is set only for a new store (and for a pasted key), so an existing install
 * with a key goes straight to the tabs.
 */
final class Connection
{
    public const SECRET_KEY = 'appinio_api_key';

    public const PUBLIC_KEY = 'appinio_public_key';

    public const ONBOARDING = 'appinio_onboarding_pending';

    public function isConnected(): bool
    {
        return (string) get_option(self::SECRET_KEY, '') !== '';
    }

    public function isOnboarding(): bool
    {
        return (bool) get_option(self::ONBOARDING, false);
    }

    /**
     * Save a key pair. Saving the secret key also tells the API that the store connected
     * (`ConnectionSignal` listens to the option write).
     */
    public function save(string $secretKey, string $publicKey, bool $onboarding): void
    {
        update_option(self::PUBLIC_KEY, $publicKey);
        update_option(self::SECRET_KEY, $secretKey);

        if ($onboarding) {
            update_option(self::ONBOARDING, 1, false);
        } else {
            delete_option(self::ONBOARDING);
        }

        $this->flushCaches();
    }

    /**
     * Forget both keys. The products stay marked as indexed: the index on Appinio stays too,
     * and a reconnect to the same store finds it.
     */
    public function clear(): void
    {
        delete_option(self::SECRET_KEY);
        delete_option(self::PUBLIC_KEY);
        delete_option(self::ONBOARDING);
        $this->flushCaches();
    }

    public function finishOnboarding(): void
    {
        delete_option(self::ONBOARDING);
    }

    /**
     * The cached account and index counts belong to the old key.
     */
    private function flushCaches(): void
    {
        delete_transient(AccountCache::TRANSIENT);
        delete_transient(RemoteIndexState::CACHE_KEY);
    }
}
