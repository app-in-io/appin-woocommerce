<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\Connection;
use Appinio\Settings\WidgetSettings;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The Widget tab and the wizard's last step: the widget, button and auto-sync options.
 */
final class SettingsController extends RestController
{
    public function __construct(
        private WidgetSettings $settings = new WidgetSettings,
        private Connection $connection = new Connection,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/settings', 'GET', [$this, 'show']);
        $this->route('/settings', 'POST', [$this, 'save']);
        $this->route('/onboarding/complete', 'POST', [$this, 'completeOnboarding']);
    }

    public function show(\WP_REST_Request $request): \WP_REST_Response
    {
        return self::ok($this->settings->all());
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response
    {
        // JSON body, form body and query merged; save() ignores every key it does not know.
        return self::ok($this->settings->save($request->get_params()));
    }

    /**
     * "Finish" on the wizard's last step: from now on the page shows the tabs.
     */
    public function completeOnboarding(\WP_REST_Request $request): \WP_REST_Response
    {
        $this->connection->finishOnboarding();

        return self::ok(['onboarding' => false]);
    }
}
