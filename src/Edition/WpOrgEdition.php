<?php

declare(strict_types=1);

namespace Appinio\Edition;

use Appinio\Billing\BillingUpstream;
use Appinio\Billing\StripeBilling;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The wordpress.org build: the merchant pays through Stripe, from the plugin.
 */
final class WpOrgEdition implements Edition
{
    public const NAME = 'wporg';

    public function __construct(private ?BillingUpstream $billing = null) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function requestHeaders(): array
    {
        return [];
    }

    public function connectedEndpoint(): string
    {
        return '/plugin/connected';
    }

    public function dashboardUrl(): string
    {
        return 'https://my.app-in.io';
    }

    public function register(): void {}

    public function billing(): BillingUpstream
    {
        return $this->billing ??= new StripeBilling;
    }
}
