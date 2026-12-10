<?php

declare(strict_types=1);

namespace Appinio\Admin;

use Appinio\Account\AccountCache;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * A notice on WooCommerce and Appinio screens when the store has used 80% or 100% of its
 * request or AI-token allowance. It reads only the cached account payload (1 hour, filled
 * by the Subscription tab), so it never makes an admin page wait for the API.
 */
final class QuotaNotice
{
    public const WARNING = 0.8;

    public function __construct(private AccountCache $cache = new AccountCache) {}

    public function register(): void
    {
        add_action('admin_notices', [$this, 'render']);
    }

    public function render(): void
    {
        if (! current_user_can(SettingsPage::CAPABILITY) || ! $this->onWooCommerceScreen()) {
            return;
        }

        $account = $this->cache->cached() ?? [];
        $ratio = self::highestRatio(\is_array($account['usage'] ?? null) ? $account['usage'] : []);

        if ($ratio < self::WARNING) {
            return;
        }

        $full = $ratio >= 1.0;
        $message = $full
            ? __('Appinio Search: your store has used its whole monthly allowance. Search can stop until the allowance resets. Upgrade the plan to keep it running.', 'appinio-search')
            : __('Appinio Search: your store has used more than 80% of its monthly allowance.', 'appinio-search');

        printf(
            '<div class="notice notice-%s"><p>%s <a href="%s">%s</a></p></div>',
            esc_attr($full ? 'error' : 'warning'),
            esc_html($message),
            esc_url(admin_url('admin.php?page=' . SettingsPage::SLUG . '&tab=subscription')),
            esc_html__('See your plan', 'appinio-search')
        );
    }

    /**
     * The highest used / limit ratio of the request and token allowances. A null limit is
     * unlimited and never counts.
     *
     * @param  array<string, mixed>  $usage
     */
    public static function highestRatio(array $usage): float
    {
        $highest = 0.0;

        foreach (['requests', 'tokens'] as $meter) {
            $entry = \is_array($usage[$meter] ?? null) ? $usage[$meter] : [];
            $limit = $entry['limit'] ?? null;

            if (! is_numeric($limit) || (float) $limit <= 0) {
                continue;
            }

            $used = is_numeric($entry['used'] ?? null) ? (float) $entry['used'] : 0.0;
            $highest = max($highest, $used / (float) $limit);
        }

        return $highest;
    }

    private function onWooCommerceScreen(): bool
    {
        $screen = \function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen === null) {
            return false;
        }

        $ids = \function_exists('wc_get_screen_ids') ? (array) wc_get_screen_ids() : [];

        return $screen->id === SettingsPage::SCREEN || \in_array($screen->id, $ids, true);
    }
}
