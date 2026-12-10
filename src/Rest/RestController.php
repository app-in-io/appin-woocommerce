<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Base of the plugin's REST routes (`appinio/v1`). The admin app calls only these routes:
 * the browser never talks to the Appinio API and never sees the secret key. Every route
 * needs `manage_woocommerce`, the capability of the admin page, so a Shop Manager can use
 * it. WordPress checks the REST nonce (`X-WP-Nonce`) before the permission callback runs.
 *
 * Error messages are translated here, so the admin app shows `message` as it is.
 */
abstract class RestController
{
    public const NAMESPACE = 'appinio/v1';

    public const CAPABILITY = 'manage_woocommerce';

    abstract public function registerRoutes(): void;

    public function canManage(): bool
    {
        return current_user_can(self::CAPABILITY);
    }

    /**
     * @param  callable(\WP_REST_Request): (\WP_REST_Response|\WP_Error)  $callback
     */
    protected function route(string $path, string $methods, callable $callback): void
    {
        register_rest_route(self::NAMESPACE, $path, [
            'methods' => $methods,
            'callback' => $callback,
            'permission_callback' => [$this, 'canManage'],
        ]);
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $data
     */
    protected static function ok(array $data, int $status = 200): \WP_REST_Response
    {
        return new \WP_REST_Response($data, $status);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected static function error(string $code, string $message, int $status, array $extra = []): \WP_Error
    {
        return new \WP_Error('appinio_' . $code, $message, ['status' => $status, ...$extra]);
    }

    /**
     * A failed Appinio API call as a REST error. A rejected key is not the merchant's typo
     * here (the key comes from the options), so it says to reconnect.
     *
     * @param  array{ok: bool, status: int, body: array<string, mixed>}  $result
     */
    protected static function upstreamError(array $result): \WP_Error
    {
        $status = $result['status'];

        if ($status === 401) {
            return self::error('key_rejected', __('Appinio did not accept the saved key. Disconnect and connect the store again.', 'appinio-search'), 409);
        }

        if ($status === 403) {
            return self::error('account_blocked', __('Your Appinio account or this store is paused. Write to support@app-in.io.', 'appinio-search'), 403);
        }

        if ($status === 422) {
            return self::error('invalid', __('Appinio did not accept these values. Check the fields and try again.', 'appinio-search'), 422, [
                'errors' => self::fieldErrors($result['body']),
            ]);
        }

        if (Client::isRetryable($status)) {
            return self::error('unreachable', __('Could not reach Appinio. Please try again in a moment.', 'appinio-search'), 502);
        }

        return self::error('refused', __('Appinio refused the request. Please try again or write to support@app-in.io.', 'appinio-search'), 409);
    }

    /**
     * Laravel's validation errors (`errors.field = [messages]`), as plain strings.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, list<string>>
     */
    protected static function fieldErrors(array $body): array
    {
        $errors = [];

        foreach (\is_array($body['errors'] ?? null) ? $body['errors'] : [] as $field => $messages) {
            if (! \is_string($field) || ! \is_array($messages)) {
                continue;
            }

            foreach ($messages as $message) {
                if (\is_string($message)) {
                    $errors[sanitize_key($field)][] = sanitize_text_field($message);
                }
            }
        }

        return $errors;
    }

    protected static function stringParam(\WP_REST_Request $request, string $name): string
    {
        $value = $request->get_param($name);

        return \is_scalar($value) ? sanitize_text_field((string) $value) : '';
    }
}
