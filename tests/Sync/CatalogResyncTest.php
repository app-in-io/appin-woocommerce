<?php

declare(strict_types=1);

namespace Appinio\Tests\Sync;

use Appinio\Sync\BulkSync;
use Appinio\Sync\CatalogResync;
use Appinio\Tests\Concerns\FakesWordPress;
use Appinio\Tests\Concerns\MocksWooCommerceProduct;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CatalogResyncTest extends TestCase
{
    use FakesWordPress;
    use MocksWooCommerceProduct;

    /** @var list<array{0: int, 1: string}> Planned actions: time and hook. */
    private array $planned = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        $this->planned = [];
        // A store that sent its catalog with an older version of the plugin.
        $this->options = ['appinio_last_sync' => '2026-12-01 10:00:00', 'appinio_bulk_operation' => 'sync'];

        Functions\when('wp_rand')->alias(fn (int $min, int $max): int => $max);
        Functions\when('as_unschedule_all_actions')->justReturn(null);
        Functions\when('as_schedule_single_action')->alias(function (int $time, string $hook): int {
            $this->planned[] = [$time, $hook];

            return 1;
        });
        Functions\when('as_has_scheduled_action')->justReturn(false);
        Functions\when('current_time')->justReturn('2026-12-31 10:00:00');
        Functions\when('is_admin')->justReturn(true);
        Functions\when('wp_doing_cron')->justReturn(false);
        $this->answer('/plugin/account', 200, ['account' => ['domain' => 'shop.test']]);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /** @return list<string> */
    private function plannedHooks(): array
    {
        return array_column($this->planned, 1);
    }

    public function test_an_updated_store_plans_one_sync_within_a_day(): void
    {
        $resync = new CatalogResync;
        $resync->schedule();
        $resync->schedule(); // the next request

        self::assertSame(['appinio_catalog_resync'], $this->plannedHooks());
        self::assertLessThanOrEqual(time() + DAY_IN_SECONDS, $this->planned[0][0]);
    }

    public function test_register_wires_the_plan_and_the_sync(): void
    {
        $resync = new CatalogResync;
        $resync->register();

        self::assertNotFalse(has_action('init', [$resync, 'schedule']));
        self::assertNotFalse(has_action('appinio_catalog_resync', [$resync, 'run']));
    }

    public function test_a_page_of_the_shop_does_not_check_the_plan(): void
    {
        Functions\when('is_admin')->justReturn(false);
        $resync = new CatalogResync;
        $resync->register();

        self::assertFalse(has_action('init', [$resync, 'schedule']));
        self::assertNotFalse(has_action('appinio_catalog_resync', [$resync, 'run']));
    }

    /** Runs the batches of a started full sync. */
    private function sendCatalog(int $status): void
    {
        $this->answer('/index/products/batch', $status);
        Functions\when('wc_get_product_types')->justReturn([]);
        Functions\when('wc_get_products')->justReturn([$this->makeWcProduct()]);
        Functions\when('get_the_terms')->justReturn(false);
        Functions\when('update_post_meta')->justReturn(true);
        Functions\when('get_posts')->justReturn([]);
        // makeWcProduct() stubs these for its own tests.
        Functions\when('home_url')->justReturn('https://shop.test');

        (new BulkSync)->processBatch(1);
        (new BulkSync)->processCleanupBatch();
    }

    public function test_the_planned_sync_sends_all_products_once(): void
    {
        $resync = new CatalogResync;
        $resync->run();
        self::assertSame(['appinio_bulk_sync_batch'], $this->plannedHooks());

        $this->sendCatalog(202);
        $this->planned = [];
        $resync->run();
        $resync->schedule();

        self::assertSame([], $this->planned);
    }

    /** For example: the key was replaced while the sync ran. */
    public function test_a_sync_with_a_failed_batch_is_planned_again_later(): void
    {
        $resync = new CatalogResync;
        $resync->schedule();
        $resync->run();
        $this->sendCatalog(401);
        $this->planned = [];

        $resync->schedule();
        self::assertSame([], $this->planned, 'not at once');

        $this->options['appinio_catalog_resync_at'] -= 3 * DAY_IN_SECONDS;
        $resync->schedule();
        self::assertSame(['appinio_catalog_resync'], $this->plannedHooks());
    }

    /** One product without a name: the API refuses its batch, and it will refuse it again. */
    public function test_invalid_product_data_does_not_repeat_the_sync(): void
    {
        $resync = new CatalogResync;
        $resync->run();
        $this->sendCatalog(422);
        $this->planned = [];

        $resync->schedule();

        self::assertSame([], $this->planned);
    }

    /** Its batch waits up to an hour for the next try, and the run looks stale meanwhile. */
    public function test_no_second_run_starts_beside_one_that_waits(): void
    {
        $asked = [];
        Functions\when('as_has_scheduled_action')->alias(function (string $hook, ?array $args, string $group) use (&$asked): bool {
            $asked = [$hook, $args, $group];

            return true;
        });

        (new CatalogResync)->run();

        self::assertSame([], $this->planned);
        self::assertSame(['appinio_bulk_sync_batch', null, 'appinio-search'], $asked);
    }

    /** The results page searches with the same key and the same limit per minute. */
    public function test_only_the_planned_sync_waits_between_its_batches(): void
    {
        $resync = new CatalogResync;
        $resync->register();
        self::assertNotFalse(has_action('appinio_bulk_sync_batch', [$resync, 'pause']));

        $resync->run();
        self::assertTrue($this->options['appinio_catalog_resync_running']);

        $this->sendCatalog(202);
        self::assertArrayNotHasKey('appinio_catalog_resync_running', $this->options);

        (new BulkSync)->start(BulkSync::OPERATION_SYNC);
        self::assertArrayNotHasKey('appinio_catalog_resync_running', $this->options);
    }

    public function test_a_sync_that_always_fails_is_not_planned_forever(): void
    {
        foreach (range(1, 10) as $try) {
            (new CatalogResync)->schedule();
            $this->options['appinio_catalog_resync_at'] = 0;
        }

        self::assertCount(6, $this->planned);
    }

    /** A run of the old plugin version sent the old data, although it ends after the update. */
    public function test_a_sync_that_began_before_the_update_does_not_count(): void
    {
        $this->sendCatalog(202);
        $this->planned = [];

        (new CatalogResync)->schedule();

        self::assertSame(['appinio_catalog_resync'], $this->plannedHooks());
    }

    /**
     * A staging copy holds the key of the live store and would replace its products.
     *
     * @param  array{0: int, 1: array<string, mixed>}  $account
     */
    #[DataProvider('accounts')]
    public function test_only_the_connected_store_syncs(array $account, bool $syncs): void
    {
        $this->answer('/plugin/account', ...$account);

        (new CatalogResync)->run();

        self::assertSame($syncs ? ['appinio_bulk_sync_batch'] : [], $this->plannedHooks());
    }

    /** A copy often is a folder of the live store, with the same host. */
    public function test_a_copy_in_a_folder_of_the_live_store_does_not_sync(): void
    {
        Functions\when('home_url')->justReturn('https://shop.test/staging');

        (new CatalogResync)->run();

        self::assertSame([], $this->planned);
    }

    /** @return array<string, array{array{0: int, 1: array<string, mixed>}, bool}> */
    public static function accounts(): array
    {
        return [
            'the same address' => [[200, ['account' => ['domain' => 'www.Shop.test']]], true],
            'an account without an address' => [[200, ['account' => ['domain' => '']]], true],
            'a staging copy' => [[200, ['account' => ['domain' => 'live-shop.test']]], false],
            'a store in a folder of another address' => [[200, ['account' => ['domain' => 'shop.test/outlet']]], false],
            'some of the plan is left' => [[200, ['account' => ['domain' => 'shop.test'], 'usage' => ['requests' => ['used' => 199, 'limit' => 200]]]], true],
            'the plan is used up' => [[200, ['account' => ['domain' => 'shop.test'], 'usage' => ['requests' => ['used' => 200, 'limit' => 200]]]], false],
            'the API does not answer' => [[403, []], false],
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    #[DataProvider('storesWithoutResync')]
    public function test_other_stores_are_left_alone(array $options): void
    {
        $this->options = [...$this->options, ...$options];

        $resync = new CatalogResync;
        $resync->schedule();
        $resync->run();

        self::assertSame([], $this->planned);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function storesWithoutResync(): array
    {
        return [
            'auto-sync is off' => [['appinio_auto_sync' => false]],
            'a new store: its first sync sends everything' => [['appinio_last_sync' => '']],
            'the owner deleted all products from the search' => [['appinio_bulk_operation' => 'delete']],
        ];
    }

    public function test_a_manual_sync_makes_the_planned_one_unnecessary(): void
    {
        (new CatalogResync)->schedule();
        (new BulkSync)->start(BulkSync::OPERATION_SYNC);
        $this->sendCatalog(202);
        $this->planned = [];

        (new CatalogResync)->run();

        self::assertSame([], $this->planned);
    }

    /** The planned action is lost, or another run was in progress at that time. */
    public function test_a_missed_sync_is_planned_again(): void
    {
        $this->options['appinio_catalog_resync_at'] = time() - DAY_IN_SECONDS - 1;
        $this->options['appinio_catalog_resync_tries'] = 1;

        (new CatalogResync)->schedule();

        self::assertSame(['appinio_catalog_resync'], $this->plannedHooks());
    }
}
