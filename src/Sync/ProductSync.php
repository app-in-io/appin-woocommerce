<?php

declare(strict_types=1);

namespace Appinio\Sync;

use Appinio\Api\Client;
use Appinio\Mapper\ProductMapper;

if (! defined('ABSPATH')) {
    exit;
}

final class ProductSync
{
    /**
     * Props Product Bundles writes when the stock of a bundle's items changes. It saves them
     * without a product save, so no other hook of this class sees the change.
     */
    private const BUNDLE_STOCK_PROPS = ['bundled_items_stock_status', 'bundle_stock_quantity'];

    /**
     * True while syncProduct() maps a product. Reading a bundle can make Product Bundles
     * write its stock props (WC_Product_Bundle::sync() → sync_stock()), which fires the
     * hook of onUpdatedProps() for the bundle the plugin is sending right now.
     */
    private static bool $mapping = false;

    /** @var array<int, true> Prevent duplicate processing within same request */
    private static array $processed = [];

    public function __construct(
        private RetryPolicy $retryPolicy = new RetryPolicy,
        private IndexState $indexState = new IndexState,
    ) {}

    public function register(): void
    {
        if (! get_option('appinio_auto_sync', true)) {
            return;
        }

        // Product create/update — debounced via Action Scheduler
        add_action('woocommerce_new_product', [$this, 'scheduleSync']);
        add_action('woocommerce_update_product', [$this, 'scheduleSync']);
        add_action('woocommerce_product_set_stock', [$this, 'scheduleSync']);
        add_action('woocommerce_product_object_updated_props', [$this, 'onUpdatedProps'], 10, 2);

        // Product delete — trash, and hard delete (EMPTY_TRASH_DAYS=0, REST, WP-CLI)
        add_action('wp_trash_post', [$this, 'scheduleDelete']);
        add_action('before_delete_post', [$this, 'scheduleDelete']);

        // Product restore from trash
        add_action('untrashed_post', [$this, 'scheduleSync']);

        // Deferred execution via Action Scheduler
        add_action('appinio_sync_product', [$this, 'syncProduct']);
        add_action('appinio_delete_product', [$this, 'deleteProduct']);
    }

    /**
     * Schedule a product sync with 5-second debounce.
     * Cancels existing scheduled action to coalesce rapid-fire hooks.
     */
    public function scheduleSync(int|\WC_Product $productOrId): void
    {
        $productId = $productOrId instanceof \WC_Product
            ? $productOrId->get_id()
            : $productOrId;

        if ($productId <= 0) {
            return;
        }

        // Skip variations — we index the parent product only
        if (get_post_type($productId) === 'product_variation') {
            $productId = wp_get_post_parent_id($productId) ?: $productId;
        }

        $this->scheduleOne($productId);

        // A bundle shows the price, name and stock of its products: sync the bundles too.
        foreach ($this->bundlesContaining($productId) as $bundleId) {
            $this->scheduleOne($bundleId);
        }
    }

    /**
     * Product Bundles changed the stock props of a bundle (see BUNDLE_STOCK_PROPS).
     *
     * @param  list<string>  $props
     */
    public function onUpdatedProps(\WC_Product $product, array $props): void
    {
        if (self::$mapping || ! $product instanceof \WC_Product_Bundle || array_intersect($props, self::BUNDLE_STOCK_PROPS) === []) {
            return;
        }

        $this->scheduleSync($product);
    }

    private function scheduleOne(int $productId): void
    {
        $this->cancelPending($productId);

        if (\function_exists('as_schedule_single_action')) {
            as_schedule_single_action(
                time() + 5,
                'appinio_sync_product',
                [$productId],
                'appinio-search'
            );
        } else {
            // Fallback if Action Scheduler not available
            $this->syncProduct($productId);
        }
    }

    /**
     * IDs of the Product Bundles bundles that contain a product. Empty without the extension.
     *
     * @return list<int>
     */
    private function bundlesContaining(int $productId): array
    {
        if (! \function_exists('wc_pb_get_bundled_product_map')) {
            return [];
        }

        return array_values(array_unique(array_map('intval', wc_pb_get_bundled_product_map($productId))));
    }

    /**
     * Schedule a product deletion.
     */
    public function scheduleDelete(int $postId): void
    {
        if (get_post_type($postId) !== 'product') {
            return;
        }

        // Read before Product Bundles removes its rows (its delete_post runs later).
        $bundleIds = $this->bundlesContaining($postId);

        $this->cancelPending($postId);

        if (\function_exists('as_schedule_single_action')) {
            as_schedule_single_action(
                time() + 2,
                'appinio_delete_product',
                [$postId],
                'appinio-search'
            );
        } else {
            $this->deleteProduct($postId);
        }

        // The bundles that held the product must drop it from their contents.
        foreach ($bundleIds as $bundleId) {
            $this->scheduleOne($bundleId);
        }
    }

    /**
     * Execute product sync — called by Action Scheduler.
     */
    public function syncProduct(int $productId): void
    {
        if (isset(self::$processed[$productId])) {
            return;
        }
        self::$processed[$productId] = true;

        $product = wc_get_product($productId);
        if (! $product) {
            return;
        }

        // Only sync published products. If no longer published, delete from index.
        if ($product->get_status() !== 'publish') {
            $this->deleteProduct($productId);

            return;
        }

        // Only sync searchable products. Catalog-visibility "catalog"/"hidden" is
        // excluded from search, so it must not live in the search index — deindex.
        if (! \in_array($product->get_catalog_visibility(), ['visible', 'search'], true)) {
            $this->deleteProduct($productId);

            return;
        }

        self::$mapping = true;
        try {
            $data = (new ProductMapper)->toApiData($product);
        } finally {
            self::$mapping = false;
        }

        $client = new Client;
        $result = $client->indexProduct($data);

        if ($result['ok']) {
            $this->retryPolicy->clear('appinio_sync_product', [$productId]);
            $this->indexState->markIndexed($productId);

            return;
        }

        $this->logError($productId, 'index', $result);
        $this->handleFailure('appinio_sync_product', $productId, 'index', $result['status']);
    }

    /**
     * Execute product deletion — called by Action Scheduler.
     */
    public function deleteProduct(int $productId): void
    {
        $client = new Client;
        $result = $client->deleteProduct((string) $productId);

        // A 404 means it's already gone from the index — treat as success.
        if ($result['ok'] || $result['status'] === 404) {
            $this->retryPolicy->clear('appinio_delete_product', [$productId]);
            $this->indexState->markDeindexed($productId);

            return;
        }

        $this->logError($productId, 'delete', $result);
        $this->handleFailure('appinio_delete_product', $productId, 'delete', $result['status']);
    }

    /**
     * Self-heal a failed sync: transient failures reschedule with backoff; when the
     * retry cap is hit, throw so Action Scheduler marks the action failed (visible in
     * Tools → Scheduled Actions). Permanent (4xx) failures are already logged — drop.
     */
    private function handleFailure(string $hook, int $productId, string $action, int $status): void
    {
        if ($this->retryPolicy->attempt($hook, [$productId], $status) === RetryOutcome::Exhausted) {
            // esc_html() is not about HTML here — the message goes to Action Scheduler's log,
            // not to a browser. But WPCS treats an exception message as output
            // (WordPress.Security.EscapeOutput.ExceptionNotEscaped) and Plugin Check reports it
            // as an ERROR, which would stall the WordPress.org review. Escaping costs nothing.
            throw new \RuntimeException(esc_html(\sprintf(
                'Appinio %s failed for product #%d after retries (HTTP %d)',
                $action,
                $productId,
                $status
            )));
        }
    }

    private function cancelPending(int $productId): void
    {
        if (\function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('appinio_sync_product', [$productId], 'appinio-search');
            as_unschedule_all_actions('appinio_delete_product', [$productId], 'appinio-search');
        }

        // A fresh edit/delete resets the retry budget for this product.
        $this->retryPolicy->clear('appinio_sync_product', [$productId]);
        $this->retryPolicy->clear('appinio_delete_product', [$productId]);
    }

    /**
     * @param  array{ok: bool, status: int, body: array<string, mixed>}  $result
     */
    private function logError(int $productId, string $action, array $result): void
    {
        if (! defined('WP_DEBUG') || ! WP_DEBUG) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG above; this is the only diagnostic channel a store owner has.
        error_log(\sprintf(
            '[Appinio Search] Failed to %s product #%d: HTTP %d — %s',
            $action,
            $productId,
            $result['status'],
            $result['body']['error'] ?? 'Unknown error'
        ));
    }
}
