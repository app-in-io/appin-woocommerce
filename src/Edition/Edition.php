<?php

declare(strict_types=1);

namespace Appinio\Edition;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The plugin ships in two builds from one codebase: the wordpress.org build (billing on
 * the Appinio dashboard) and the WooCommerce Marketplace build (billing through
 * WooCommerce.com). The edition holds every difference between them.
 */
interface Edition
{
    /** `wporg` or `woo`. */
    public function name(): string;

    /**
     * Extra headers on every API request.
     *
     * @return array<string, string>
     */
    public function requestHeaders(): array;

    /** The API endpoint the plugin calls when the store connects (the API key is saved). */
    public function connectedEndpoint(): string;

    /** The Appinio dashboard, or null when the build must not link outside WordPress. */
    public function dashboardUrl(): ?string;

    /** The first sentence of the in-plugin registration card. */
    public function registrationIntro(): string;

    /** Hooks only this build needs. Called once on boot. */
    public function register(): void;

    /** Billing on the settings page, for a connected store. */
    public function renderBillingPanel(): void;
}
