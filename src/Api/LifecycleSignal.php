<?php

declare(strict_types=1);

namespace Appinio\Api;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Tells the AppIn API when a connected store activates, deactivates or removes the plugin.
 * The API keeps the store's plugin history and, on a removal, revokes the plugin's keys.
 *
 * Only a blog with a saved API key reports: a store that never connected sends nothing.
 * One attempt with a short timeout, and every failure is swallowed: changing the plugin in
 * WordPress must never fail because of this report.
 *
 * The main plugin file registers {@see self::activated()} and {@see self::deactivated()} as
 * the activation and deactivation hooks. `uninstall.php` calls {@see self::send()} for each
 * blog before it deletes the key. {@see ConnectionSignal} reports `activated` when a key is saved.
 */
final class LifecycleSignal
{
    public const ACTIVATED = 'activated';

    public const DEACTIVATED = 'deactivated';

    public const UNINSTALLED = 'uninstalled';

    /**
     * @param  mixed  $networkWide  WordPress passes true when a network admin activated the
     *                              plugin for every site.
     */
    public static function activated($networkWide = false): void
    {
        self::sendForBlogs(self::ACTIVATED, (bool) $networkWide);
    }

    /**
     * @param  mixed  $networkWide  WordPress passes true when a network admin deactivated the
     *                              plugin for every site.
     */
    public static function deactivated($networkWide = false): void
    {
        self::sendForBlogs(self::DEACTIVATED, (bool) $networkWide);
    }

    /**
     * Report the event for the current blog, when it has a saved key.
     */
    public static function send(string $event): void
    {
        if ((string) get_option('appinio_api_key', '') === '') {
            return;
        }

        try {
            (new Client)->pluginLifecycle($event);
        } catch (\Throwable) {
            // Swallow: the report is control-plane, never a reason to fail the plugin change.
        }
    }

    /**
     * Options are stored per blog, so a network-wide change reports from every blog.
     */
    private static function sendForBlogs(string $event, bool $networkWide): void
    {
        if (! $networkWide || ! is_multisite()) {
            self::send($event);

            return;
        }

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            self::send($event);
            restore_current_blog();
        }
    }
}
