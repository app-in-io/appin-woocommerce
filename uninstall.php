<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// WordPress includes only this file on uninstall, not the main plugin file.
require_once __DIR__ . '/autoload.php';

$appinio_search_options = [
    'appinio_api_key',
    'appinio_auto_sync',
    'appinio_public_key',
    'appinio_search_selector',
    'appinio_results_page',
    'appinio_field_opens',
    'appinio_show_all',
    'appinio_theme_lists',
    'appinio_widget_theme',
    'appinio_widget_accent_color',
    'appinio_widget_background_color',
    'appinio_widget_text_color',
    'appinio_button_label',
    'appinio_button_color',
    'appinio_button_text_color',
    'appinio_button_icon',
    'appinio_last_sync',
    'appinio_synced_count', // legacy — count now derives from the _appinio_indexed meta
    'appinio_bulk_sync_running',
    'appinio_bulk_operation',
    'appinio_bulk_heartbeat',
    'appinio_last_delete_failed',
    'appinio_onboarding_pending',
    'appinio_catalog_version',
    'appinio_catalog_sending',
    'appinio_catalog_resync_at',
    'appinio_catalog_resync_tries',
    'appinio_catalog_resync_running',
];

$appinio_search_hooks = [
    'appinio_sync_product',
    'appinio_delete_product',
    'appinio_bulk_sync_batch',
    'appinio_bulk_delete_batch',
    'appinio_catalog_resync',
];

// Options are stored per-site via update_option and Action Scheduler jobs live in
// per-site tables, so on multisite we must purge each blog individually.
$appinio_search_purge = static function () use ($appinio_search_options, $appinio_search_hooks): void {
    // Before the key is deleted: the API records the removal and revokes the plugin's keys.
    Appinio\Api\LifecycleSignal::send(Appinio\Api\LifecycleSignal::UNINSTALLED);

    foreach ($appinio_search_options as $appinio_search_option) {
        delete_option($appinio_search_option);
    }

    delete_transient('appinio_indexed_count');
    delete_transient('appinio_remote_counts');
    delete_transient('appinio_account');
    // Per-user transients (the open code step, the open WooCommerce.com checkout) end on
    // their own within 15 minutes.
    delete_post_meta_by_key('_appinio_indexed');

    if (\function_exists('as_unschedule_all_actions')) {
        foreach ($appinio_search_hooks as $appinio_search_hook) {
            as_unschedule_all_actions($appinio_search_hook, [], 'appinio-search');
        }
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $appinio_search_site_id) {
        switch_to_blog((int) $appinio_search_site_id);
        $appinio_search_purge();
        restore_current_blog();
    }
} else {
    $appinio_search_purge();
}
