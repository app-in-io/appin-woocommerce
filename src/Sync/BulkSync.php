<?php

declare(strict_types=1);

namespace Appinio\Sync;

use Appinio\Api\Client;
use Appinio\I18n\LanguageResolver;
use Appinio\Mapper\ProductMapper;

if (! defined('ABSPATH')) {
    exit;
}

class BulkSync
{
    public const OPERATION_SYNC = 'sync';

    public const OPERATION_DELETE = 'delete';

    private const BATCH_SIZE = 20;

    /** Product types a full sync sends. `bundle` is added when Product Bundles is active. */
    private const SYNCED_TYPES = ['simple', 'variable', 'external', 'grouped'];

    /**
     * Statuses of a product that must not be in the search. A product the plugin sent
     * earlier can have one of these when auto-sync was off as it changed.
     */
    private const NOT_PUBLISHED = ['draft', 'pending', 'private', 'future', 'trash'];

    /** Product IDs whose removal failed in this run; the removal part skips them. */
    private const CLEANUP_FAILED = 'appinio_cleanup_failed_ids';

    /** When the last "Sync all products" finished its removal part. */
    public const LAST_CLEANUP = 'appinio_last_cleanup';

    // A run whose heartbeat is older than this is treated as crashed, not in-progress.
    private const STALE_AFTER = 300;

    public function __construct(
        private RetryPolicy $retryPolicy = new RetryPolicy,
        private IndexState $indexState = new IndexState,
        private LanguageResolver $lang = new LanguageResolver,
        private ?RemoteIndexState $remoteIndexState = null,
    ) {}

    /**
     * Lazily resolve the remote index state. Deferred (not a constructor default) so that
     * merely constructing BulkSync — e.g. to register hooks — does not build an API Client
     * and read options, matching how the per-request Client is created inline in the batch
     * handlers rather than at construction.
     */
    private function remoteState(): RemoteIndexState
    {
        return $this->remoteIndexState ??= new RemoteIndexState;
    }

    public function register(): void
    {
        add_action('appinio_bulk_sync_batch', [$this, 'processBatch']);
        add_action('appinio_bulk_delete_batch', [$this, 'processDeleteBatch']);
        add_action('appinio_bulk_cleanup_batch', [$this, 'processCleanupBatch']);
    }

    /**
     * Start "Sync all products" or "Delete all from index". Returns false, and starts
     * nothing, while another run is in progress.
     *
     * Works without register(): the admin app may start the first sync in the same request
     * that saved the key, when boot() had no key and registered no batch hooks. The batches
     * run later, in an Action Scheduler request that boots with the key.
     */
    public function start(string $operation): bool
    {
        // Re-entrancy guard: a run already in progress must not spawn a second chain.
        if ($this->isBulkRunning()) {
            return false;
        }

        if ($operation === self::OPERATION_DELETE) {
            $this->startBulk(self::OPERATION_DELETE, 'appinio_bulk_delete_batch');
        } else {
            $this->startBulk(self::OPERATION_SYNC, 'appinio_bulk_sync_batch');
            CatalogResync::markStarted();
        }

        return true;
    }

    /**
     * Whether a bulk run is genuinely in progress. The running flag is heartbeated on
     * every batch, so a flag left set by a crashed worker (PHP fatal, OOM, timeout, or a
     * dropped Action Scheduler job) goes stale and no longer wedges future runs.
     */
    private function isBulkRunning(): bool
    {
        if (! get_option('appinio_bulk_sync_running', false)) {
            return false;
        }

        return (time() - (int) get_option('appinio_bulk_heartbeat', 0)) < self::STALE_AFTER;
    }

    /**
     * Mark a bulk run in progress and schedule its first batch, cancelling any stray
     * pending batches from a previous run first (defensive against orphans).
     */
    private function startBulk(string $operation, string $hook): void
    {
        if (\function_exists('as_unschedule_all_actions')) {
            // null, not []: a batch has its page as an argument, and [] finds only actions without one.
            as_unschedule_all_actions($hook, null, 'appinio-search');
            as_unschedule_all_actions('appinio_bulk_cleanup_batch', [], 'appinio-search');
        }

        delete_option(self::CLEANUP_FAILED);

        update_option('appinio_bulk_sync_running', true, false);
        update_option('appinio_bulk_operation', $operation, false);
        update_option('appinio_bulk_heartbeat', time(), false);
        update_option('appinio_last_delete_failed', 0, false); // clear any stale delete-failure notice

        as_schedule_single_action(time(), $hook, [1], 'appinio-search');
    }

    /**
     * Process a batch of products via batch endpoint. Schedules next batch if more remain.
     */
    public function processBatch(int $page): void
    {
        update_option('appinio_bulk_heartbeat', time(), false);

        // On a multilingual store (WPML / Polylang) the product query is language-filtered
        // by default, so a plain fetch would only ever index the current/default language.
        // Widen to every language for the duration of the fetch — each product is then
        // tagged with its own `lang` by ProductMapper. No-op on single-language stores.
        $this->lang->beginAllLanguages();

        try {
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => self::BATCH_SIZE,
                'page' => $page,
                'return' => 'objects',
                'type' => $this->syncedTypes(),
                ...$this->lang->allLanguagesQueryArgs(),
            ]);
        } finally {
            $this->lang->endAllLanguages();
        }

        if (empty($products)) {
            $this->finishSync();

            return;
        }

        $mapper = new ProductMapper($this->lang);
        $client = new Client;

        $items = [];
        $syncedIds = [];
        foreach ($products as $product) {
            // Skip search-excluded products (catalog-visibility "catalog"/"hidden").
            if (! \in_array($product->get_catalog_visibility(), ['visible', 'search'], true)) {
                continue;
            }

            $items[] = $mapper->toApiData($product);
            $syncedIds[] = (int) $product->get_id();
        }

        // A batch may contain only non-searchable products — nothing to send.
        if ($items !== []) {
            $result = $client->indexProductBatch($items);

            if ($result['ok']) {
                $this->retryPolicy->clear('appinio_bulk_sync_batch', [$page]);
                foreach ($syncedIds as $syncedId) {
                    $this->indexState->markIndexed($syncedId);
                }
            } else {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG above; this is the only diagnostic channel a store owner has.
                    error_log(\sprintf(
                        '[AppIn Search] Bulk sync batch failed (page %d): HTTP %d — %s',
                        $page,
                        $result['status'],
                        $result['body']['error'] ?? $result['body']['message'] ?? 'unknown'
                    ));
                }

                // Transient → reschedule this same page with backoff and stop; the retry
                // re-runs processBatch($page). Permanent/Exhausted → fall through and
                // advance the chain so bulk still completes (finishSync runs, no stuck flag).
                if ($this->retryPolicy->attempt('appinio_bulk_sync_batch', [$page], $result['status']) === RetryOutcome::Rescheduled) {
                    return;
                }

                // 422: the data of a product is invalid. Sending the catalog again cannot repair it.
                if ($result['status'] !== 422) {
                    CatalogResync::markIncomplete();
                }
            }
        }

        // Schedule next batch; after the last one, remove products that are no longer published.
        if (\count($products) === self::BATCH_SIZE) {
            as_schedule_single_action(time(), 'appinio_bulk_sync_batch', [$page + 1], 'appinio-search');
        } else {
            as_schedule_single_action(time(), 'appinio_bulk_cleanup_batch', [], 'appinio-search');
        }
    }

    /**
     * The removal part of "Sync all products": remove from the search the products that the
     * plugin sent earlier and that are no longer published. With auto-sync off, unpublishing
     * or trashing a product does not reach the search; this repairs that. A product the
     * store no longer has cannot be found here (its flag went with it).
     *
     * Each removed product loses its flag, so the next query finds the next ones. A failed
     * removal keeps its flag; its ID is skipped for the rest of the run, so the run ends.
     */
    public function processCleanupBatch(): void
    {
        update_option('appinio_bulk_heartbeat', time(), false);

        $failedIds = array_map('intval', (array) get_option(self::CLEANUP_FAILED, []));

        $this->lang->beginAllLanguages();

        try {
            $productIds = get_posts([
                'post_type' => 'product',
                'post_status' => self::NOT_PUBLISHED,
                'meta_key' => IndexState::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the key is indexed; at most BATCH_SIZE rows.
                'post__not_in' => $failedIds, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- only the few IDs that failed in this run.
                'fields' => 'ids',
                'posts_per_page' => self::BATCH_SIZE,
                'orderby' => 'ID',
                'order' => 'ASC',
                'no_found_rows' => true,
                ...$this->lang->allLanguagesQueryArgs(),
            ]);
        } finally {
            $this->lang->endAllLanguages();
        }

        if ($productIds === []) {
            update_option(self::LAST_CLEANUP, current_time('mysql'), false);
            $this->finishSync();

            return;
        }

        $client = new Client;
        $failed = 0;

        foreach ($productIds as $productId) {
            $productId = (int) $productId;
            $result = $client->deleteProduct((string) $productId);

            if ($result['ok'] || $result['status'] === 404) {
                $this->indexState->markDeindexed($productId);
            } else {
                $failed++;
                $failedIds[] = $productId;
            }
        }

        if ($failed > 0) {
            update_option(self::CLEANUP_FAILED, $failedIds, false);
            update_option('appinio_last_delete_failed', (int) get_option('appinio_last_delete_failed', 0) + $failed, false);
        }

        as_schedule_single_action(time(), 'appinio_bulk_cleanup_batch', [], 'appinio-search');
    }

    /**
     * Delete products from index in batches.
     */
    public function processDeleteBatch(int $page): void
    {
        update_option('appinio_bulk_heartbeat', time(), false);

        // Delete must also span every language so no translated product is left indexed.
        $this->lang->beginAllLanguages();

        try {
            $products = wc_get_products([
                'limit' => self::BATCH_SIZE,
                'page' => $page,
                'return' => 'ids',
                ...$this->lang->allLanguagesQueryArgs(),
            ]);
        } finally {
            $this->lang->endAllLanguages();
        }

        if (empty($products)) {
            $this->finishDelete();

            return;
        }

        $client = new Client;
        $failed = 0;

        foreach ($products as $productId) {
            $result = $client->deleteProduct((string) $productId);

            if ($result['ok'] || $result['status'] === 404) {
                $this->indexState->markDeindexed((int) $productId);
            } else {
                $failed++;
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG above; this is the only diagnostic channel a store owner has.
                    error_log(\sprintf(
                        '[AppIn Search] Bulk delete failed for #%d: HTTP %d',
                        $productId,
                        $result['status']
                    ));
                }
            }
        }

        if ($failed > 0) {
            $prior = (int) get_option('appinio_last_delete_failed', 0);
            update_option('appinio_last_delete_failed', $prior + $failed, false);
        }

        if (\count($products) === self::BATCH_SIZE) {
            as_schedule_single_action(time(), 'appinio_bulk_delete_batch', [$page + 1], 'appinio-search');
        } else {
            $this->finishDelete();
        }
    }

    /**
     * The product types of a full sync. The Product Bundles extension registers the type
     * `bundle`; without the extension a bundle query would match nothing, so it is left out.
     *
     * @return list<string>
     */
    private function syncedTypes(): array
    {
        $types = self::SYNCED_TYPES;

        if (\array_key_exists('bundle', wc_get_product_types())) {
            $types[] = 'bundle';
        }

        return $types;
    }

    private function finishSync(): void
    {
        delete_option(self::CLEANUP_FAILED);
        update_option('appinio_bulk_sync_running', false, false);
        delete_option('appinio_bulk_heartbeat');
        update_option('appinio_last_sync', current_time('mysql'), false);
        CatalogResync::markEnded();
        // Bust the 30s remote-counts cache so the dashboard's next poll re-fetches fresh
        // indexed/pending figures for the work this run just queued (jobs may still be in
        // flight on the backend even though local queuing is done).
        $this->remoteState()->flush();
        // Keep appinio_bulk_operation as the last op so the widget's terminal poll (which
        // fires after this) still labels the run correctly; startBulk overwrites it next.
    }

    private function finishDelete(): void
    {
        update_option('appinio_bulk_sync_running', false, false);
        delete_option('appinio_bulk_heartbeat');
        // Bust the 30s remote-counts cache (symmetric with finishSync) so the dashboard's
        // next poll re-fetches the now-lower indexed count instead of a stale too-high one.
        $this->remoteState()->flush();
        // The "Synced" count derives from the per-product flag (removed per item above),
        // so there is nothing to reset here — and "Last sync" is a sync-only timestamp.
    }
}
