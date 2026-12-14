<?php

declare(strict_types=1);

namespace Appinio\Rest;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Registers the plugin's REST routes (`appinio/v1`) for the admin app. Registered on every
 * boot, with or without a key: the wizard needs the connect routes before there is one.
 */
final class Routes
{
    /**
     * @param  list<RestController>|null  $controllers
     */
    public function __construct(private ?array $controllers = null) {}

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        foreach ($this->controllers() as $controller) {
            $controller->registerRoutes();
        }
    }

    /**
     * @return list<RestController>
     */
    private function controllers(): array
    {
        return $this->controllers ??= [
            new ConnectController,
            new DisconnectController,
            new SyncController,
            new AccountController,
            new BillingController,
            new SettingsController,
            new LlmController,
            new AnalyticsController,
        ];
    }
}
