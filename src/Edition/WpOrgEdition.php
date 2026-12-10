<?php

declare(strict_types=1);

namespace Appinio\Edition;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The wordpress.org build: the merchant manages the plan on the Appinio dashboard.
 */
final class WpOrgEdition implements Edition
{
    public const NAME = 'wporg';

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

    public function registrationIntro(): string
    {
        return __('Create your free Appinio account right here — we\'ll email you a 6-digit code to confirm.', 'appinio-search');
    }

    public function register(): void {}

    public function renderBillingPanel(): void {}
}
