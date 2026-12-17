<?php

declare(strict_types=1);

namespace Appinio\Tests\Api;

use Appinio\Api\LifecycleSignal;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Composer\Autoload\ClassLoader;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class LifecycleSignalTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // Client::request() reads the site language for the X-Site-Language header.
        Functions\when('get_locale')->justReturn('en_US');
        // Client::apiUrl() resolves through the appinio_api_url filter (returns the default).
        Functions\when('apply_filters')->returnArg(2);
        Functions\when('wp_json_encode')->alias(static fn ($data) => json_encode($data));
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"recorded":true}');
        Functions\when('is_multisite')->justReturn(false);
        Functions\when('home_url')->justReturn('https://store.test');
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_a_store_without_a_key_sends_nothing(): void
    {
        Functions\when('get_option')->justReturn('');
        Functions\expect('wp_remote_request')->never();

        LifecycleSignal::activated(false);
        LifecycleSignal::deactivated(false);
        LifecycleSignal::send(LifecycleSignal::UNINSTALLED);
    }

    public function test_a_connected_store_reports_the_deactivation_once_with_a_short_timeout(): void
    {
        Functions\when('get_option')->justReturn('sk_live_abc123');

        Functions\expect('wp_remote_request')
            ->once()
            ->with(
                'https://api.app-in.io/v1/plugin/lifecycle',
                Mockery::on(static fn (array $args): bool => $args['method'] === 'POST'
                    && $args['timeout'] === 5
                    && $args['headers']['X-API-Key'] === 'sk_live_abc123'
                    && json_decode($args['body'], true) === ['event' => 'deactivated', 'home_url' => 'https://store.test']),
            )
            ->andReturn(['response' => ['code' => 200]]);

        LifecycleSignal::deactivated(false);
    }

    public function test_a_server_error_is_not_retried(): void
    {
        Functions\when('get_option')->justReturn('sk_live_abc123');
        Functions\when('wp_remote_retrieve_response_code')->justReturn(503);
        Functions\expect('wp_remote_request')->once()->andReturn(['response' => ['code' => 503]]);

        LifecycleSignal::send(LifecycleSignal::UNINSTALLED);
    }

    public function test_a_failing_request_never_breaks_the_plugin_change(): void
    {
        Functions\when('get_option')->justReturn('sk_live_abc123');
        Functions\when('wp_remote_request')->alias(static function (): never {
            throw new \RuntimeException('network down');
        });

        LifecycleSignal::deactivated(false);
        LifecycleSignal::send(LifecycleSignal::UNINSTALLED);

        $this->addToAssertionCount(1);
    }

    public function test_a_network_wide_change_reports_from_every_blog_with_a_key(): void
    {
        $keys = [1 => 'sk_live_one', 2 => '', 3 => 'sk_live_three'];
        $current = 1;

        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([1, 2, 3]);
        Functions\when('switch_to_blog')->alias(static function (int $id) use (&$current): void {
            $current = $id;
        });
        Functions\when('restore_current_blog')->alias(static function () use (&$current): void {
            $current = 1;
        });
        Functions\when('get_option')->alias(static function (string $name) use (&$current, $keys): string {
            return $name === 'appinio_api_key' ? $keys[$current] : '';
        });

        $sentWith = [];
        Functions\when('wp_remote_request')->alias(static function (string $url, array $args) use (&$sentWith): array {
            $sentWith[] = $args['headers']['X-API-Key'];

            return ['response' => ['code' => 200]];
        });

        LifecycleSignal::activated(true);

        self::assertSame(['sk_live_one', 'sk_live_three'], $sentWith);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_the_main_file_registers_hooks_that_report_before_the_plugin_boots(): void
    {
        $registered = [];
        Functions\when('register_activation_hook')->alias(static function (string $file, callable $callback) use (&$registered): void {
            $registered['activation'] = [$file, $callback];
        });
        Functions\when('register_deactivation_hook')->alias(static function (string $file, callable $callback) use (&$registered): void {
            $registered['deactivation'] = [$file, $callback];
        });
        Functions\when('add_action')->justReturn(true);
        Functions\when('get_option')->justReturn('sk_live_abc123');

        $main = \dirname(__DIR__, 2) . '/appinio-search.php';
        require $main;

        self::assertSame($main, $registered['activation'][0] ?? null);
        self::assertSame($main, $registered['deactivation'][0] ?? null);

        // WordPress fires these hooks after plugins_loaded: in this process the plugin never booted,
        // so no edition header goes out.
        $sent = [];
        Functions\when('wp_remote_request')->alias(static function (string $url, array $args) use (&$sent): array {
            $sent[] = [$url, json_decode($args['body'], true), $args['headers']];

            return ['response' => ['code' => 200]];
        });

        ($registered['activation'][1])(false);
        ($registered['deactivation'][1])(false);

        self::assertCount(2, $sent);
        self::assertSame('https://api.app-in.io/v1/plugin/lifecycle', $sent[0][0]);
        self::assertSame(['event' => 'activated', 'home_url' => 'https://store.test'], $sent[0][1]);
        self::assertSame(['event' => 'deactivated', 'home_url' => 'https://store.test'], $sent[1][1]);
        self::assertArrayNotHasKey('X-Appinio-Distribution', $sent[0][2]);
        self::assertArrayNotHasKey('X-Appinio-Distribution', $sent[1][2]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_uninstall_reports_from_each_connected_blog_before_it_deletes_the_key(): void
    {
        $keys = [1 => 'sk_live_one', 2 => '', 3 => 'sk_live_three'];
        $current = 1;
        $calls = [];

        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->justReturn([1, 2, 3]);
        Functions\when('switch_to_blog')->alias(static function (int $id) use (&$current): void {
            $current = $id;
        });
        Functions\when('restore_current_blog')->justReturn(true);
        Functions\when('home_url')->alias(static function () use (&$current): string {
            return 'https://blog' . $current . '.test';
        });
        Functions\when('get_option')->alias(static function (string $name) use (&$current, $keys): string {
            return $name === 'appinio_api_key' ? $keys[$current] : '';
        });
        Functions\when('delete_option')->alias(static function (string $name) use (&$current, &$calls): bool {
            if ($name === 'appinio_api_key') {
                $calls[] = 'delete key @' . $current;
            }

            return true;
        });
        Functions\when('delete_transient')->justReturn(true);
        Functions\when('delete_post_meta_by_key')->justReturn(true);
        Functions\when('wp_remote_request')->alias(static function (string $url, array $args) use (&$current, &$calls): array {
            $body = json_decode($args['body'], true);
            $calls[] = $body['event'] . ' from ' . $body['home_url'] . ' @' . $current;

            return ['response' => ['code' => 200]];
        });

        // WordPress loads only uninstall.php: the plugin's classes must come from its own
        // autoload.php, not from Composer's (the test bootstrap registers it).
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $loader->setPsr4('Appinio\\', []);
        }
        self::assertFalse(class_exists(LifecycleSignal::class, false));

        \define('WP_UNINSTALL_PLUGIN', 'appinio-search/appinio-search.php');
        require \dirname(__DIR__, 2) . '/uninstall.php';

        self::assertSame([
            'uninstalled from https://blog1.test @1',
            'delete key @1',
            'delete key @2',
            'uninstalled from https://blog3.test @3',
            'delete key @3',
        ], $calls);
    }
}
