<?php

declare(strict_types=1);

namespace Appinio\Billing;

use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Billing of the wordpress.org build: Stripe Checkout and the Stripe Customer Portal.
 * The Appinio API makes the Stripe session and answers with its URL. Stripe Checkout
 * collects the address, the VAT ID and the Terms consent, so the plugin asks for none.
 * Cancelling happens in the Customer Portal (at the end of the paid period).
 *
 * The Woo Marketplace build never uses this class (`.distignore-woo` keeps it out).
 */
final class StripeBilling implements BillingUpstream
{
    /** The only plan sold in the plugin. */
    private const PLAN = 'pro';

    /** Each hand-off may send the browser only to its own Stripe host. */
    private const CHECKOUT_HOST = 'checkout.stripe.com';

    private const PORTAL_HOST = 'billing.stripe.com';

    /** Back from a paid Stripe Checkout. */
    public const RETURN_CHECKOUT = 'checkout';

    /** Back from a Stripe Checkout the merchant left. */
    public const RETURN_CANCELLED = 'cancelled';

    /** Back from the Stripe customer portal. */
    public const RETURN_PORTAL = '1';

    public function __construct(private ?Client $client = null) {}

    public function name(): string
    {
        return 'stripe';
    }

    public function state(): ?array
    {
        return null;
    }

    public function checkout(?string $country): array
    {
        return self::handoff(
            $this->client()->pluginCheckout(self::PLAN, self::returnUrl(self::RETURN_CHECKOUT), self::returnUrl(self::RETURN_CANCELLED), $country),
            self::CHECKOUT_HOST,
        );
    }

    public function portal(): array
    {
        return self::handoff($this->client()->pluginPortal(self::returnUrl()), self::PORTAL_HOST);
    }

    public function cancel(): array
    {
        return $this->portal();
    }

    /**
     * The Appinio page, opened on the plan tab. `appinio_return` tells the admin app to read
     * the plan again (it may have changed on Stripe) and where the merchant comes from:
     * `checkout` (paid), `cancelled` (left the checkout) or `1` (the customer portal).
     */
    public static function returnUrl(string $from = self::RETURN_PORTAL): string
    {
        return admin_url('admin.php?page=appinio-search&tab=subscription&appinio_return=' . $from);
    }

    /**
     * @param  array{ok: bool, status: int, body: array<string, mixed>}  $result
     * @return array{ok: bool, url?: string, code?: string, message?: string}
     */
    private static function handoff(array $result, string $host): array
    {
        $url = $result['body']['url'] ?? null;

        if ($result['ok']) {
            return \is_string($url) && self::isOnHost($url, $host)
                ? ['ok' => true, 'url' => $url]
                : ['ok' => false, 'code' => 'refused'];
        }

        $failure = ['ok' => false, 'code' => self::failureCode($result['status'])];
        $message = $result['body']['error'] ?? null;

        if (\is_string($message) && $message !== '') {
            $failure['message'] = sanitize_text_field($message);
        }

        return $failure;
    }

    private static function failureCode(int $status): string
    {
        return match (true) {
            $status === 403 => 'verify_email',
            $status === 409 => 'refused',
            $status === 422 => 'invalid',
            Client::isRetryable($status) => 'unreachable',
            default => 'refused',
        };
    }

    private static function isOnHost(string $url, string $host): bool
    {
        return strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)) === 'https'
            && strtolower((string) wp_parse_url($url, PHP_URL_HOST)) === $host;
    }

    private function client(): Client
    {
        return $this->client ??= new Client;
    }
}
