<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\AccountCache;
use Appinio\Account\Connection;
use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Connect the store: register with an email code, reconnect with the owner's email code,
 * or paste a secret key.
 *
 * The code request always carries `reconnect: true`. For a new store the API ignores it.
 * For a store that is already registered, only the owner's email gets a code (a new key
 * pair, the old plugin keys are revoked). Any other email gets the same answer and no
 * code, so this page cannot tell who the owner is.
 *
 * The code step lives in a per-user transient, so it survives a page reload.
 */
final class ConnectController extends RestController
{
    /** Step state: {email, name, resend_at}. TTL matches the OTP lifetime (10 min). */
    public const PENDING_TRANSIENT = 'appinio_registration_pending';

    private const OTP_TTL = 600;

    /** Resend cooldown when the API sends no retry_after (the server default). */
    private const DEFAULT_COOLDOWN = 60;

    public function __construct(
        private Connection $connection = new Connection,
        private ?Client $client = null,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/connect/request-otp', 'POST', [$this, 'requestOtp']);
        $this->route('/connect/verify', 'POST', [$this, 'verify']);
        $this->route('/connect/reset', 'POST', [$this, 'reset']);
        $this->route('/connect/key', 'POST', [$this, 'pasteKey']);
    }

    public function requestOtp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        // Creating the account forms the contract (Terms + EULA) and puts the store under the
        // DPA, so there is no account without an explicit yes. The checkbox is only the UI.
        if (rest_sanitize_boolean($request->get_param('consent')) !== true) {
            return self::error('consent_required', __('Please agree to the Terms of Service, Privacy Policy, Data Processing Agreement and WooCommerce Service Terms to continue.', 'appinio-search'), 400);
        }

        $email = sanitize_email(self::stringParam($request, 'email'));
        $name = self::stringParam($request, 'name');

        if ($email === '' || ! is_email($email)) {
            return self::error('invalid_email', __('Please enter a valid email address.', 'appinio-search'), 400);
        }

        $result = $this->client()->requestOtp($email, home_url(), $name, get_user_locale(), true);

        switch ($result['status']) {
            case 202:
                $this->setPending($email, $name, self::DEFAULT_COOLDOWN);

                return self::ok(['status' => 'sent', 'email' => $email, 'resend_in' => self::DEFAULT_COOLDOWN]);

            case 429:
                // A per-domain cooldown means a code was already emailed (maybe in an earlier
                // session), so go to the code step anyway: the merchant may hold a valid code.
                $retryAfter = max(1, (int) ($result['body']['retry_after'] ?? self::DEFAULT_COOLDOWN));
                $this->setPending($email, $name, $retryAfter);

                return self::ok(['status' => 'cooldown', 'email' => $email, 'resend_in' => $retryAfter]);

            case 409:
                return self::domainTaken();

            case 422:
                return self::error('invalid', __('That email or store address looks invalid. Please check and try again.', 'appinio-search'), 422);

            default:
                return self::error('unreachable', __('Could not reach Appinio. Please try again in a moment.', 'appinio-search'), 502);
        }
    }

    public function verify(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $pending = $this->pending();

        if ($pending === null) {
            return self::error('session_expired', __('Your code has expired. Please start again.', 'appinio-search'), 410);
        }

        $code = (string) preg_replace('/\D/', '', self::stringParam($request, 'code'));

        if ($code === '') {
            return self::error('code_required', __('Enter the 6-digit code from the email.', 'appinio-search'), 400);
        }

        $result = $this->client()->verifyRegistration($pending['email'], home_url(), $code);
        $apiKey = (string) ($result['body']['api_key'] ?? '');

        if (\in_array($result['status'], [200, 201], true) && $apiKey !== '') {
            // 201 + created: a new store, so the wizard goes on (first sync, widget). 200: a
            // reconnect. The index is still there, so the merchant goes to the tabs.
            $site = \is_array($result['body']['site'] ?? null) ? $result['body']['site'] : [];
            $created = ($site['created'] ?? null) === true;

            $this->connection->save($apiKey, sanitize_text_field((string) ($result['body']['public_key'] ?? '')), $created);
            delete_transient($this->pendingKey());

            return self::ok(['connected' => true, 'created' => $created, 'onboarding' => $created]);
        }

        // Keep the code step, so the merchant can enter the code again or resend it.
        return match ($result['status']) {
            422 => self::error('invalid_code', __('That code is invalid or expired. Check the email or request a new code.', 'appinio-search'), 422),
            402 => self::error('upgrade_required', __('Your Appinio account already has a store. Each subscription covers one store. Write to support@app-in.io to add more.', 'appinio-search'), 402),
            409 => self::domainTaken(),
            // 2xx without a key, network (0) or 5xx: a valid code must not be blamed.
            default => self::error('unreachable', __('Could not reach Appinio to verify the code. Please try again in a moment.', 'appinio-search'), 502),
        };
    }

    public function reset(\WP_REST_Request $request): \WP_REST_Response
    {
        delete_transient($this->pendingKey());

        return self::ok(['status' => 'reset']);
    }

    /**
     * "I already have a key": check the secret key against the account endpoint before it is
     * saved, and take the public key from the answer. A rejected key saves nothing.
     */
    public function pasteKey(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $key = trim(self::stringParam($request, 'secret_key'));

        if (str_starts_with($key, 'pk_')) {
            return self::error('public_key', __('This is the public key. Paste the secret key: it starts with "sk_".', 'appinio-search'), 400);
        }

        if (! str_starts_with($key, 'sk_')) {
            return self::error('invalid_key', __('Paste the secret key: it starts with "sk_".', 'appinio-search'), 400);
        }

        $result = ($this->client ?? new Client(apiKey: $key))->pluginAccount(AccountCache::storeCountry());

        if (\in_array($result['status'], [401, 403], true)) {
            return self::error('key_rejected', __('Appinio did not accept this key. Check that you copied the whole secret key.', 'appinio-search'), 400);
        }

        if (! $result['ok']) {
            return self::upstreamError($result);
        }

        $keys = \is_array($result['body']['keys'] ?? null) ? $result['body']['keys'] : [];
        $publicKey = sanitize_text_field((string) ($keys['public_key'] ?? ''));

        // A pasted key goes through the rest of the wizard: first sync, then the widget.
        $this->connection->save($key, $publicKey, true);
        set_transient(AccountCache::TRANSIENT, $result['body'], 3600);

        return self::ok(['connected' => true, 'created' => false, 'onboarding' => true]);
    }

    /**
     * The open code step for the admin app's boot data, or null.
     *
     * @return array{email: string, resend_in: int}|null
     */
    public function pendingForBoot(): ?array
    {
        $pending = $this->pending();

        return $pending === null ? null : [
            'email' => $pending['email'],
            'resend_in' => max(0, $pending['resend_at'] - time()),
        ];
    }

    private static function domainTaken(): \WP_Error
    {
        return self::error('domain_taken', __('Another Appinio integration manages this store (for example the Shopify app). Write to support@app-in.io.', 'appinio-search'), 409);
    }

    /**
     * @return array{email: string, name: string, resend_at: int}|null
     */
    private function pending(): ?array
    {
        $data = get_transient($this->pendingKey());

        if (! \is_array($data) || ! \is_string($data['email'] ?? null) || $data['email'] === '') {
            return null;
        }

        return [
            'email' => $data['email'],
            'name' => \is_string($data['name'] ?? null) ? $data['name'] : '',
            'resend_at' => (int) ($data['resend_at'] ?? 0),
        ];
    }

    private function setPending(string $email, string $name, int $cooldown): void
    {
        set_transient($this->pendingKey(), [
            'email' => $email,
            'name' => $name,
            'resend_at' => time() + $cooldown,
        ], self::OTP_TTL);
    }

    /**
     * Per WP user, so two admins of one store never share a code step.
     */
    private function pendingKey(): string
    {
        return self::PENDING_TRANSIENT . '_' . get_current_user_id();
    }

    private function client(): Client
    {
        return $this->client ?? new Client;
    }
}
