<?php

declare(strict_types=1);

namespace Appinio\Edition;

use Appinio\Admin\WooBilling;
use Appinio\Billing\BillingUpstream;
use Appinio\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The WooCommerce Marketplace build (sold on woocommerce.com). Woo customers pay only
 * through WooCommerce.com, so the plugin buys and shows the plan itself and never links
 * to the Appinio dashboard. Every API call carries the distribution header, so the API
 * keeps the account on WooCommerce.com billing.
 *
 * This file ships only in the Woo build (`.distignore` keeps it out of the wordpress.org
 * build). WooCommerce.com serves no language packs, so this build loads its bundled `.mo`.
 */
final class WooMarketplaceEdition implements Edition
{
    public const NAME = 'woo';

    public const DISTRIBUTION_HEADER = 'X-Appinio-Distribution';

    public const DISTRIBUTION = 'woo-marketplace';

    public function __construct(private ?WooBilling $billing = null) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function requestHeaders(): array
    {
        return [self::DISTRIBUTION_HEADER => self::DISTRIBUTION];
    }

    public function connectedEndpoint(): string
    {
        return '/woo/connected';
    }

    public function dashboardUrl(): ?string
    {
        return null;
    }

    public function register(): void
    {
        add_action('init', [$this, 'loadTranslations']);
    }

    public function billing(): BillingUpstream
    {
        return $this->billing ??= new WooBilling;
    }

    public function loadTranslations(): void
    {
        load_plugin_textdomain('appinio-search', false, \dirname(Plugin::instance()->basename()) . '/languages');
    }
}
