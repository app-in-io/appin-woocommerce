<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Rest\SyncController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;

class SyncControllerTest extends TestCase
{
    use FakesWordPress;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        Functions\when('wp_count_posts')->justReturn((object) ['publish' => 20]);
        $this->transients['appinio_indexed_count'] = 12;
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_status_reports_the_run_and_the_real_index(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x', 'appinio_last_sync' => '2026-12-09 10:00:00'];
        $this->answer('/index/counts', 200, ['counts' => ['products' => 10], 'pending' => 0, 'status' => 'completed', 'reconciled' => true]);

        $response = (new SyncController)->status(new \WP_REST_Request);

        self::assertSame([
            'running' => false,
            'operation' => 'sync',
            'published' => 20,
            'synced' => 12,
            'last_sync' => '2026-12-09 10:00:00',
            'delete_failed' => 0,
            'indexed' => 10,
            'pending' => 0,
            'index_status' => 'completed',
            'drift' => true,
            'auto_sync' => true,
            'cleaned' => false,
        ], $response->get_data());
    }

    public function test_status_says_whether_a_sync_removed_unpublished_products(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x', 'appinio_auto_sync' => '0', 'appinio_last_cleanup' => '2026-12-09 10:00:00'];
        $this->answer('/index/counts', 200, ['counts' => ['products' => 10], 'pending' => 0, 'reconciled' => true]);

        $data = (new SyncController)->status(new \WP_REST_Request)->get_data();

        self::assertFalse($data['auto_sync']);
        self::assertTrue($data['cleaned']);
    }

    public function test_status_shows_no_index_count_when_the_backend_is_down(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x'];
        $this->answer('/index/counts', 404);

        $data = (new SyncController)->status(new \WP_REST_Request)->get_data();

        self::assertNull($data['indexed']);
        self::assertFalse($data['drift']);
    }

    public function test_sync_starts_a_run_even_before_the_batch_hooks_exist(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x'];
        $this->answer('/index/counts', 200, ['counts' => ['products' => 0], 'pending' => 0, 'reconciled' => true]);
        Functions\when('as_unschedule_all_actions')->justReturn(0);
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_sync_batch', [1], 'appinio-search');

        $response = (new SyncController)->sync(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame(202, $response->get_status());
        self::assertTrue($response->get_data()['running']);
    }

    public function test_delete_all_starts_a_delete_run(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x'];
        $this->answer('/index/counts', 200, ['counts' => ['products' => 0], 'pending' => 0, 'reconciled' => true]);
        Functions\when('as_unschedule_all_actions')->justReturn(0);
        Functions\expect('as_schedule_single_action')
            ->once()
            ->with(Mockery::type('int'), 'appinio_bulk_delete_batch', [1], 'appinio-search');

        $response = (new SyncController)->deleteAll(new \WP_REST_Request);

        self::assertInstanceOf(\WP_REST_Response::class, $response);
        self::assertSame('delete', $response->get_data()['operation']);
    }

    public function test_a_second_run_is_refused_while_one_is_running(): void
    {
        $this->options = ['appinio_api_key' => 'sk_live_x', 'appinio_bulk_sync_running' => true, 'appinio_bulk_heartbeat' => time()];
        Functions\expect('as_schedule_single_action')->never();

        $error = (new SyncController)->sync(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_busy', $error->get_error_code());
        self::assertSame(409, $error->get_error_data()['status']);
    }

    public function test_nothing_starts_without_a_key(): void
    {
        Functions\expect('as_schedule_single_action')->never();

        $error = (new SyncController)->sync(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_not_connected', $error->get_error_code());
    }
}
