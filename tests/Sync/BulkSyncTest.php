<?php

declare(strict_types=1);

namespace Appinio\Tests\Sync;

use Appinio\I18n\LanguageResolver;
use Appinio\Sync\BulkSync;
use Appinio\Tests\Concerns\MocksWooCommerceProduct;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

class BulkSyncTest extends TestCase
{
    use MocksWooCommerceProduct;

    /** @var array<string, mixed> Records every update_option() write so finish transitions can be asserted. */
    private array $options = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // Client::request() reads the site language for the X-Site-Language header.
        Functions\when('get_locale')->justReturn('en_US');
        $this->options = [];

        // RetryPolicy transient helpers — default no-op so success paths don't fatal.
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        // IndexState deindex helper — default no-op (index tests set their own
        // update_post_meta expectations, so that one is not stubbed here).
        Functions\when('delete_post_meta')->justReturn(true);
        // Core product types only — the Product Bundles tests register `bundle` themselves.
        Functions\when('wc_get_product_types')->justReturn([
            'simple' => 'Simple product',
            'grouped' => 'Grouped product',
            'external' => 'External/Affiliate product',
            'variable' => 'Variable product',
        ]);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_wires_the_batch_hooks_only(): void
    {
        $bulk = new BulkSync;
        $bulk->register();

        self::assertNotFalse(has_action('appinio_bulk_sync_batch', [$bulk, 'processBatch']));
        self::assertNotFalse(has_action('appinio_bulk_delete_batch', [$bulk, 'processDeleteBatch']));
        self::assertNotFalse(has_action('appinio_bulk_cleanup_batch', [$bulk, 'processCleanupBatch']));
        // The admin app starts runs through the REST routes and polls /status instead.
        self::assertFalse(has_action('admin_post_appinio_bulk_sync'));
        self::assertFalse(has_filter('heartbeat_received'));
    }

    public function test_start_sync_schedules_the_first_batch(): void
    {
        Functions\when('as_unschedule_all_actions')->justReturn(0);
        $this->captureOptions();

        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [1], 'appinio-search');

        self::assertTrue((new BulkSync)->start(BulkSync::OPERATION_SYNC));
        self::assertTrue($this->options['appinio_bulk_sync_running']);
        self::assertSame('sync', $this->options['appinio_bulk_operation']);
    }

    public function test_start_is_refused_while_a_run_is_in_progress(): void
    {
        $this->captureOptions();
        $this->options['appinio_bulk_sync_running'] = true;
        $this->options['appinio_bulk_heartbeat'] = time(); // fresh heartbeat → genuinely running

        // Re-entrancy guard: no second chain scheduled.
        Functions\expect('as_schedule_single_action')->never();

        self::assertFalse((new BulkSync)->start(BulkSync::OPERATION_SYNC));
    }

    public function test_start_recovers_from_a_stale_run(): void
    {
        $cancelled = [];
        Functions\when('as_unschedule_all_actions')->alias(function (string $hook, ?array $args, string $group) use (&$cancelled): void {
            $cancelled[$hook] = $args;
        });
        $this->captureOptions();
        $this->options['appinio_bulk_sync_running'] = true;
        $this->options['appinio_bulk_heartbeat'] = time() - 3600; // stale → crashed run

        // A stale run must not wedge future syncs — a fresh chain starts.
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [1], 'appinio-search');

        self::assertTrue((new BulkSync)->start(BulkSync::OPERATION_SYNC));
        // null cancels the batch of any page; [] would leave it, and two runs would go side by side.
        self::assertSame(['appinio_bulk_sync_batch' => null, 'appinio_bulk_cleanup_batch' => []], $cancelled);
    }

    public function test_start_delete_schedules_the_first_delete_batch(): void
    {
        Functions\when('as_unschedule_all_actions')->justReturn(0);
        $this->captureOptions();

        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_delete_batch', [1], 'appinio-search');

        self::assertTrue((new BulkSync)->start(BulkSync::OPERATION_DELETE));
        self::assertSame('delete', $this->options['appinio_bulk_operation']);
        self::assertSame(0, $this->options['appinio_last_delete_failed']); // reset at start
    }

    public function test_process_batch_indexes_and_finishes_when_page_not_full(): void
    {
        $this->stubClientHttp(202);
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');

        // Each synced product is flagged indexed.
        Functions\expect('update_post_meta')->twice()->with(Mockery::type('int'), '_appinio_indexed', 1);

        // 2 products (< BATCH_SIZE) → last page.
        Functions\when('wc_get_products')->justReturn([
            $this->makeWcProduct(['get_id' => 1]),
            $this->makeWcProduct(['get_id' => 2]),
        ]);

        Functions\expect('wp_remote_request')
            ->once()
            ->with('https://api.app-in.io/v1/index/products/batch', Mockery::on(function (array $args): bool {
                $body = json_decode($args['body'], true);
                self::assertCount(2, $body['items']);

                return true;
            }))
            ->andReturn('RESP');

        // Final page → the removal part comes next; the run is not finished yet.
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_cleanup_batch', [], 'appinio-search');

        (new BulkSync)->processBatch(1);

        self::assertArrayNotHasKey('appinio_last_sync', $this->options);
    }

    public function test_cleanup_removes_unpublished_products_the_plugin_sent(): void
    {
        $this->stubClientHttp(200);
        Functions\expect('get_posts')
            ->once()
            ->with(Mockery::on(static fn (array $q): bool => $q['post_status'] === ['draft', 'pending', 'private', 'future', 'trash']
                && $q['meta_key'] === '_appinio_indexed'
                && $q['post__not_in'] === []
                && $q['fields'] === 'ids'))
            ->andReturn([5, 9]);
        Functions\expect('wp_remote_request')
            ->twice()
            ->with('https://api.app-in.io/v1/index/products', Mockery::type('array'))
            ->andReturn('RESP');
        $unflagged = [];
        Functions\when('delete_post_meta')->alias(static function ($id, $key) use (&$unflagged) {
            $unflagged[] = [$id, $key];

            return true;
        });
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_cleanup_batch', [], 'appinio-search');

        (new BulkSync)->processCleanupBatch();

        self::assertSame([[5, '_appinio_indexed'], [9, '_appinio_indexed']], $unflagged);
        self::assertArrayNotHasKey('appinio_last_delete_failed', $this->options);
    }

    public function test_cleanup_skips_a_failed_product_for_the_rest_of_the_run(): void
    {
        $this->stubClientHttp(422); // permanent: no retry inside the client
        $queries = [];
        Functions\when('get_posts')->alias(static function (array $q) use (&$queries) {
            $queries[] = $q['post__not_in'];

            return \count($queries) === 1 ? [5] : [];
        });
        Functions\when('wp_remote_request')->justReturn('RESP');
        $unflagged = 0;
        Functions\when('delete_post_meta')->alias(static function () use (&$unflagged) {
            $unflagged++;

            return true;
        });
        Functions\when('as_schedule_single_action')->justReturn(1);

        (new BulkSync)->processCleanupBatch();

        self::assertSame(0, $unflagged, 'a failed product keeps its flag');
        self::assertSame([5], $this->options['appinio_cleanup_failed_ids']);
        self::assertSame(1, $this->options['appinio_last_delete_failed']);

        // The next batch leaves product 5 out of the query, finds nothing and ends the run.
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');

        (new BulkSync)->processCleanupBatch();

        self::assertSame([[], [5]], $queries);
        self::assertSame('2026-07-06 10:00:00', $this->options['appinio_last_cleanup']);
    }

    public function test_cleanup_finishes_the_run_when_nothing_is_left(): void
    {
        $this->stubClientHttp(200);
        $this->options['appinio_bulk_sync_running'] = true;
        $this->options['appinio_cleanup_failed_ids'] = [5];
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');
        Functions\when('get_posts')->justReturn([]);
        Functions\expect('wp_remote_request')->never();
        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync)->processCleanupBatch();

        self::assertFalse($this->options['appinio_bulk_sync_running']);
        self::assertSame('2026-07-06 10:00:00', $this->options['appinio_last_sync']);
        self::assertSame('2026-07-06 10:00:00', $this->options['appinio_last_cleanup']);
        self::assertArrayNotHasKey('appinio_cleanup_failed_ids', $this->options);
    }

    public function test_process_batch_schedules_next_page_when_full(): void
    {
        $this->stubClientHttp(202);
        Functions\when('update_post_meta')->justReturn(true); // markIndexed (not asserted here)

        // Exactly BATCH_SIZE (20) products → another page must follow, no finish.
        $products = array_map(fn (int $i) => $this->makeWcProduct(['get_id' => $i]), range(1, 20));
        Functions\when('wc_get_products')->justReturn($products);

        Functions\expect('wp_remote_request')
            ->once()
            ->with('https://api.app-in.io/v1/index/products/batch', Mockery::on(function (array $args): bool {
                self::assertCount(20, json_decode($args['body'], true)['items']);

                return true;
            }))
            ->andReturn('RESP');

        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [2], 'appinio-search');

        (new BulkSync)->processBatch(1);

        // Not the final page → finishSync() must NOT run.
        self::assertArrayNotHasKey('appinio_bulk_sync_running', $this->options);
    }

    public function test_process_batch_skips_non_searchable_products(): void
    {
        $this->stubClientHttp(202);
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');
        // Only the 2 searchable products are flagged indexed (hidden/catalog are not).
        Functions\expect('update_post_meta')->twice()->with(Mockery::type('int'), '_appinio_indexed', 1);

        // Searchable (visible/search) indexed; both non-searchable states (hidden AND
        // catalog-only) excluded.
        $products = [
            $this->makeWcProduct(['get_id' => 1]), // visible (trait default)
            $this->makeWcProduct(['get_id' => 2, 'get_catalog_visibility' => 'hidden']),
            $this->makeWcProduct(['get_id' => 3, 'get_catalog_visibility' => 'search']),
            $this->makeWcProduct(['get_id' => 4, 'get_catalog_visibility' => 'catalog']),
        ];
        Functions\when('wc_get_products')->justReturn($products);
        Functions\when('as_schedule_single_action')->justReturn(1); // the removal part comes next

        Functions\expect('wp_remote_request')
            ->once()
            ->with('https://api.app-in.io/v1/index/products/batch', Mockery::on(function (array $args): bool {
                $ids = array_column(json_decode($args['body'], true)['items'], 'id');
                self::assertSame(['1', '3'], $ids); // hidden #2 and catalog #4 excluded, order preserved

                return true;
            }))
            ->andReturn('RESP');

        (new BulkSync)->processBatch(1);

        self::assertTrue(true); // batch body assertion above proves only searchable were sent
    }

    public function test_process_batch_reschedules_same_page_on_transient_failure(): void
    {
        $this->stubClientHttp(503); // transient server error
        Functions\when('wp_remote_request')->justReturn('RESP');
        Functions\when('wp_remote_retrieve_header')->justReturn('');
        Functions\when('Appinio\Api\sleep')->justReturn(0);
        Functions\when('get_transient')->justReturn(false); // first failure

        $products = array_map(fn (int $i) => $this->makeWcProduct(['get_id' => $i]), range(1, 20));
        Functions\when('wc_get_products')->justReturn($products);

        // Retry THIS page (5) with backoff, do NOT advance to page 6.
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [5], 'appinio-search');

        (new BulkSync)->processBatch(5);

        // Batch failed → running flag not cleared (no finishSync), retry pending.
        self::assertArrayNotHasKey('appinio_bulk_sync_running', $this->options);
    }

    public function test_process_batch_advances_chain_when_retries_exhausted(): void
    {
        $this->stubClientHttp(503);
        Functions\when('wp_remote_request')->justReturn('RESP');
        Functions\when('wp_remote_retrieve_header')->justReturn('');
        Functions\when('Appinio\Api\sleep')->justReturn(0);
        Functions\when('get_transient')->justReturn(4); // next = 5 = cap → Exhausted

        $products = array_map(fn (int $i) => $this->makeWcProduct(['get_id' => $i]), range(1, 20));
        Functions\when('wc_get_products')->justReturn($products);

        // Give up on this page but advance the chain (page 4) so bulk still completes.
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [4], 'appinio-search');

        (new BulkSync)->processBatch(3);

        self::assertTrue(true); // as_schedule([4]) expectation above proves the chain advanced
    }

    public function test_process_batch_finishes_immediately_when_empty(): void
    {
        $this->stubClientHttp(202);
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');
        Functions\when('wc_get_products')->justReturn([]);

        Functions\expect('wp_remote_request')->never();
        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync)->processBatch(1);

        self::assertFalse($this->options['appinio_bulk_sync_running']);
        self::assertSame('2026-07-06 10:00:00', $this->options['appinio_last_sync']);
    }

    public function test_process_batch_queries_core_types_without_product_bundles(): void
    {
        $types = $this->captureBatchQueryTypes();

        self::assertSame(['simple', 'variable', 'external', 'grouped'], $types);
    }

    public function test_process_batch_queries_bundles_when_product_bundles_is_active(): void
    {
        Functions\when('wc_get_product_types')->justReturn([
            'simple' => 'Simple product',
            'variable' => 'Variable product',
            'bundle' => 'Product bundle',
        ]);

        $types = $this->captureBatchQueryTypes();

        self::assertSame(['simple', 'variable', 'external', 'grouped', 'bundle'], $types);
    }

    /**
     * Run one empty batch and return the `type` argument it passed to wc_get_products().
     *
     * @return list<string>
     */
    private function captureBatchQueryTypes(): array
    {
        $this->stubClientHttp(202);
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');

        $types = [];
        Functions\when('wc_get_products')->alias(function (array $args) use (&$types): array {
            $types = $args['type'];

            return [];
        });

        (new BulkSync)->processBatch(1);

        return $types;
    }

    public function test_process_delete_batch_deletes_each_id_and_finishes(): void
    {
        $this->stubClientHttp(200);

        // 3 ids (< BATCH_SIZE) → final page.
        Functions\when('wc_get_products')->justReturn([10, 20, 30]);

        // One DELETE per id.
        Functions\expect('wp_remote_request')
            ->times(3)
            ->with('https://api.app-in.io/v1/index/products', Mockery::on(function (array $args): bool {
                self::assertSame('DELETE', $args['method']);

                return true;
            }))
            ->andReturn('RESP');

        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync)->processDeleteBatch(1);

        // finishDelete() ran: running flag cleared.
        self::assertFalse($this->options['appinio_bulk_sync_running']);
    }

    public function test_process_delete_batch_schedules_next_page_when_full(): void
    {
        $this->stubClientHttp(200);

        Functions\when('wc_get_products')->justReturn(range(1, 20)); // 20 ids
        Functions\when('wp_remote_request')->justReturn('RESP');

        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_delete_batch', [2], 'appinio-search');

        (new BulkSync)->processDeleteBatch(1);

        // Not the final page → finishDelete() must NOT run.
        self::assertArrayNotHasKey('appinio_bulk_sync_running', $this->options);
    }

    public function test_process_delete_batch_finishes_immediately_when_empty(): void
    {
        $this->stubClientHttp(200);
        Functions\when('wc_get_products')->justReturn([]);

        Functions\expect('wp_remote_request')->never();
        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync)->processDeleteBatch(1);

        self::assertFalse($this->options['appinio_bulk_sync_running']);
    }

    public function test_finish_delete_flushes_the_remote_counts_cache(): void
    {
        // After a delete run the indexed count drops — the 30s remote cache must be busted
        // (symmetric with finishSync) so the dashboard doesn't show a stale too-high number.
        $this->stubClientHttp(200);
        Functions\when('wc_get_products')->justReturn([]); // empty → finishDelete

        $flushed = [];
        Functions\when('delete_transient')->alias(function ($key) use (&$flushed): bool {
            $flushed[] = $key;

            return true;
        });

        (new BulkSync)->processDeleteBatch(1);

        self::assertContains('appinio_remote_counts', $flushed);
    }

    public function test_process_delete_batch_records_a_failure(): void
    {
        $this->stubClientHttp(500); // persistent server error → delete fails
        Functions\when('wc_get_products')->justReturn([10]);
        Functions\when('wp_remote_request')->justReturn('RESP');
        Functions\when('wp_remote_retrieve_header')->justReturn('');
        Functions\when('Appinio\Api\sleep')->justReturn(0);

        Functions\expect('delete_post_meta')->never(); // a failed delete must not deindex locally
        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync)->processDeleteBatch(1);

        self::assertSame(1, $this->options['appinio_last_delete_failed']);
    }

    public function test_process_batch_widens_query_to_all_languages(): void
    {
        $this->stubClientHttp(202);
        Functions\when('current_time')->justReturn('2026-07-06 10:00:00');

        // Resolver that widens the query (Polylang-style) → the batch query must carry
        // `lang => ''`, otherwise only the default language would ever be indexed.
        $lang = new class extends LanguageResolver
        {
            public function allLanguagesQueryArgs(): array
            {
                return ['lang' => ''];
            }
        };

        Functions\expect('wc_get_products')
            ->once()
            ->with(Mockery::on(function (array $args): bool {
                self::assertSame('', $args['lang']);
                self::assertSame('publish', $args['status']);

                return true;
            }))
            ->andReturn([]); // empty → finishSync, no HTTP, no next batch

        Functions\expect('as_schedule_single_action')->never();

        (new BulkSync(lang: $lang))->processBatch(1);

        self::assertFalse($this->options['appinio_bulk_sync_running']);
    }

    /**
     * Stub everything the inline `new Client` needs, and record option writes into $this->options.
     */
    /**
     * Record every update_option() write into $this->options so finish/handler
     * transitions can be asserted.
     */
    private function captureOptions(): void
    {
        Functions\when('get_option')->alias(fn ($key, $default = false) => $this->options[$key] ?? $default);
        Functions\when('update_option')->alias(function ($key, $value) {
            $this->options[$key] = $value;

            return true;
        });
        Functions\when('delete_option')->alias(function ($key) {
            unset($this->options[$key]);

            return true;
        });
    }

    private function stubClientHttp(int $status): void
    {
        $this->options['appinio_api_key'] = 'sk_test_key'; // read by the inline new Client
        $this->captureOptions();
        Functions\when('wp_json_encode')->alias(static fn ($d) => json_encode($d));
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn($status);
        Functions\when('wp_remote_retrieve_body')->justReturn('{}');
        // ProductMapper reads category/tag/brand terms while building each batch item.
        Functions\when('get_the_terms')->justReturn(false);
    }
}
