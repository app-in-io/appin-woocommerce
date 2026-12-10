<?php

declare(strict_types=1);

namespace Appinio\Billing;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Where the merchant pays. The edition picks it: Stripe for the wordpress.org build,
 * WooCommerce.com for the WooCommerce Marketplace build. The admin app calls it through
 * the plugin's REST routes and never talks to a payment provider itself.
 *
 * Every hand-off answers the same shape. `url` is set only when `ok` is true, and it is
 * always on a host of this upstream (checked here, before the browser goes there).
 * `code` names the failure for the admin app; `message` is the API's own text, if any.
 *
 * @phpstan-type Handoff array{ok: bool, url?: string, code?: string, message?: string}
 */
interface BillingUpstream
{
    /** `stripe` or `woocommerce.com`. */
    public function name(): string;

    /**
     * Billing details this upstream keeps outside the account payload, or null when the
     * account payload has all of it.
     *
     * @return array<string, mixed>|null
     */
    public function state(): ?array;

    /**
     * Start a purchase of the paid plan.
     *
     * @param  string|null  $country  The store's base country (two letters), for the currency.
     * @return Handoff
     */
    public function checkout(?string $country): array;

    /**
     * Open the page where the merchant changes the card or sees invoices.
     *
     * @return Handoff
     */
    public function portal(): array;

    /**
     * Cancel the subscription, or open the page where the merchant cancels it.
     *
     * @return Handoff
     */
    public function cancel(): array;
}
