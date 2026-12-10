<?php

declare(strict_types=1);

namespace Appinio\Admin;

use Appinio\Api\Client;
use Appinio\Billing\BillingUpstream;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Billing of the WooCommerce Marketplace build: the plan, the WooCommerce.com subscription,
 * and the hand-offs to buy or cancel Pro. The admin app shows it on the Subscription tab.
 *
 * A purchase starts on the Appinio API (it holds the WooCommerce.com API secret), which
 * answers with a woocommerce.com page where the merchant confirms and pays. WooCommerce.com
 * then sends the merchant back to the Appinio page. The plan changes only once the API
 * reads the paid contract, so the state says "payment pending" until then. The open
 * checkout lives in a per-user transient, never in the URL: a URL arg would survive reloads.
 *
 * This file ships only in the Woo build (`.distignore` keeps it out of the wordpress.org
 * build).
 */
class WooBilling implements BillingUpstream
{
    /** A purchase may send the browser only to this host or one of its subdomains. */
    private const CHECKOUT_HOST = 'woocommerce.com';

    /**
     * Set when the merchant leaves for the WooCommerce.com payment page. While it is set,
     * state() re-reads the contract from WooCommerce.com and reports a pending payment.
     * Per user, so two admins never see each other's checkout.
     */
    private const CHECKOUT_TRANSIENT = 'appinio_woo_checkout';

    /** 15 minutes: an abandoned checkout must not hide the Upgrade button for long. */
    private const CHECKOUT_TTL = 900;

    public function __construct(private ?Client $client = null) {}

    public function name(): string
    {
        return 'woocommerce.com';
    }

    /**
     * The plan and the WooCommerce.com contract, as the Subscription tab shows them.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $checkingOut = (bool) get_transient($this->checkoutKey());
        $result = $this->client()->wooBilling($checkingOut);

        if (! $result['ok']) {
            return ['ok' => false, 'code' => self::failureCode($result)];
        }

        $body = $result['body'];
        $plan = (string) ($body['plan'] ?? 'free');
        $contract = \is_array($body['contract'] ?? null) ? $body['contract'] : null;
        $status = $contract === null ? '' : (string) ($contract['status'] ?? '');
        $paymentPending = $checkingOut && $plan !== 'pro' && $status === 'pending';

        if ($checkingOut && ! $paymentPending) {
            // The checkout has an outcome: stop re-reading WooCommerce.com on every load.
            delete_transient($this->checkoutKey());
        }

        $price = is_numeric($body['price'] ?? null) ? (float) $body['price'] : null;

        return [
            'ok' => true,
            'plan' => $plan,
            'trial_ends_at' => self::isoOrNull($body['trial_ends_at'] ?? null),
            'contract' => $contract === null ? null : [
                'status' => $status,
                'next_payment_date' => self::isoOrNull($contract['next_payment_date'] ?? null),
                'end_date' => self::isoOrNull($contract['end_date'] ?? null),
            ],
            // No price from the API: say nothing rather than "$0 a month".
            'price' => $price !== null && $price > 0 ? $price : null,
            'payment_pending' => $paymentPending,
            // Not while the payment is pending: a second purchase makes the API cancel the
            // pending one, which the merchant may have just confirmed on WooCommerce.com.
            'can_subscribe' => ! $paymentPending && ! empty($body['can_subscribe']),
            'can_cancel' => \in_array($status, ['active', 'paused'], true),
        ];
    }

    public function checkout(?string $country): array
    {
        $result = $this->client()->wooSubscribe(self::returnUrl());
        $url = $result['body']['confirmation_url'] ?? null;

        if ($result['ok'] && \is_string($url) && self::isCheckoutUrl($url)) {
            set_transient($this->checkoutKey(), 1, self::CHECKOUT_TTL);

            return ['ok' => true, 'url' => $url];
        }

        return ['ok' => false, 'code' => $result['ok'] ? 'refused' : self::failureCode($result)];
    }

    /**
     * WooCommerce.com keeps the card and the invoices in the merchant's own account there.
     */
    public function portal(): array
    {
        return ['ok' => false, 'code' => 'unsupported'];
    }

    public function cancel(): array
    {
        $result = $this->client()->wooCancel();

        return $result['ok'] ? ['ok' => true] : ['ok' => false, 'code' => self::failureCode($result)];
    }

    /**
     * The API's own `code` when it sends one; "unreachable" only when a retry can help
     * (network error, 429, 5xx); "refused" for any other refusal, where a retry cannot help.
     *
     * @param  array{ok: bool, status: int, body: array<string, mixed>}  $result
     */
    private static function failureCode(array $result): string
    {
        $code = $result['body']['code'] ?? null;

        if (\is_string($code) && $code !== '') {
            return sanitize_key($code);
        }

        return Client::isRetryable($result['status']) ? 'unreachable' : 'refused';
    }

    /**
     * The API accepts only a return URL on this store (422 `invalid_return_url` otherwise).
     */
    private static function returnUrl(): string
    {
        return admin_url('admin.php?page=appinio-search');
    }

    private static function isCheckoutUrl(string $url): bool
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));

        return $scheme === 'https'
            && ($host === self::CHECKOUT_HOST || str_ends_with($host, '.' . self::CHECKOUT_HOST));
    }

    private static function isoOrNull(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && strtotime($value) !== false ? $value : null;
    }

    private function checkoutKey(): string
    {
        return self::CHECKOUT_TRANSIENT . '_' . get_current_user_id();
    }

    private function client(): Client
    {
        return $this->client ??= new Client;
    }
}
