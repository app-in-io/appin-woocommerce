<?php

declare(strict_types=1);

namespace Appinio\Sync;

use Appinio\Settings\WidgetSettings;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * What the Sync tab and the first-sync step show: the local run, the counts, and the real
 * index counts from the search backend (30 s cache). The admin app polls it while a run is
 * in progress or index jobs are still pending.
 */
final class SyncStatus
{
    public function __construct(
        private IndexState $indexState = new IndexState,
        private ?RemoteIndexState $remoteIndexState = null,
    ) {}

    /**
     * @return array{running: bool, operation: string, published: int, synced: int, last_sync: string, delete_failed: int, indexed: int|null, pending: int|null, index_status: string|null, drift: bool, auto_sync: bool, cleaned: bool}
     */
    public function toArray(): array
    {
        $remote = $this->remoteIndexState ??= new RemoteIndexState;
        $synced = $this->indexState->count();
        $counts = wp_count_posts('product');

        return [
            'running' => (bool) get_option('appinio_bulk_sync_running', false),
            'operation' => (string) get_option('appinio_bulk_operation', BulkSync::OPERATION_SYNC),
            'published' => (int) ($counts->publish ?? 0),
            'synced' => $synced,
            'last_sync' => (string) get_option('appinio_last_sync', ''),
            'delete_failed' => (int) get_option('appinio_last_delete_failed', 0),
            // null = the search backend did not answer: the app shows "—", not 0.
            'indexed' => $remote->products(),
            'pending' => $remote->pending(),
            'index_status' => $remote->status(),
            'drift' => $remote->drift($synced),
            'auto_sync' => WidgetSettings::sanitizeBool(get_option(WidgetSettings::AUTO_SYNC, true)),
            // A full sync removed the unpublished products, and auto-sync stayed on since then.
            'cleaned' => get_option(BulkSync::LAST_CLEANUP, '') !== '',
        ];
    }
}
