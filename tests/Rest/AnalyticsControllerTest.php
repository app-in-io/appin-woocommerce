<?php

declare(strict_types=1);

namespace Appinio\Tests\Rest;

use Appinio\Analytics\StandardSearch;
use Appinio\Rest\AnalyticsController;
use Appinio\Tests\Concerns\FakesWordPress;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnalyticsControllerTest extends TestCase
{
    use FakesWordPress;

    /** @var array<string, mixed> */
    private const ANALYTICS = [
        'days' => 7, 'from' => '2026-12-07T00:00:00+00:00', 'to' => '2026-12-14T00:00:00+00:00',
        'searches' => 3, 'product_clicks' => 2, 'alternative_clicks' => 0, 'show_all_clicks' => 1,
        'click_through_rate' => 0.667,
        'top_queries' => [['query' => '<b>boots</b>', 'searches' => 2, 'avg_results' => 5, 'zero_results' => false, 'product_clicks' => 2]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->fakeWordPress();
        Functions\when('absint')->alias(static fn ($value): int => abs((int) $value));
        $this->options = ['appinio_api_key' => 'sk_live_x'];
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_show_passes_the_analytics_of_the_chosen_period(): void
    {
        $this->answer('/plugin/search-analytics', 200, self::ANALYTICS);

        $response = (new AnalyticsController(standardSearch: $this->standardSearch(['<b>boots</b>' => 0])))
            ->show(new \WP_REST_Request(['days' => '7']));

        $expected = self::ANALYTICS;
        $expected['top_queries'][0]['standard_results'] = 0;
        self::assertSame($expected, $response->get_data());
        self::assertSame('GET', $this->calls[0]['method']);
        self::assertStringEndsWith('/plugin/search-analytics?days=7&sources=all', $this->calls[0]['url']);
        self::assertSame(10, $this->calls[0]['timeout']);
        self::assertCount(1, $this->calls, 'one attempt only');
    }

    #[DataProvider('periodsTheApiDoesNotOffer')]
    public function test_a_period_the_api_does_not_offer_becomes_30_days(mixed $days): void
    {
        $this->answer('/plugin/search-analytics', 200, self::ANALYTICS);

        (new AnalyticsController)->show(new \WP_REST_Request($days === null ? [] : ['days' => $days]));

        self::assertStringEndsWith('/plugin/search-analytics?days=30&sources=all', $this->calls[0]['url']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function periodsTheApiDoesNotOffer(): array
    {
        return ['missing' => [null], 'other number' => ['14'], 'text' => ['all'], 'zero' => ['0']];
    }

    public function test_each_top_query_gets_the_count_of_the_standard_search(): void
    {
        $analytics = self::ANALYTICS;
        $analytics['top_queries'][] = ['query' => 'hoodie', 'searches' => 1, 'avg_results' => 6, 'zero_results' => false, 'product_clicks' => 0];
        $this->answer('/plugin/search-analytics', 200, $analytics);
        $asked = [];

        $response = (new AnalyticsController(standardSearch: $this->standardSearch(['<b>boots</b>' => 0, 'hoodie' => 12], $asked)))
            ->show(new \WP_REST_Request(['days' => '7']));

        self::assertSame([0, 12], array_column($response->get_data()['top_queries'], 'standard_results'));
        self::assertSame(['<b>boots</b>', 'hoodie'], $asked, 'the query text as the visitor typed it');
    }

    public function test_a_failed_standard_search_gives_no_count(): void
    {
        $this->answer('/plugin/search-analytics', 200, self::ANALYTICS);

        $response = (new AnalyticsController(standardSearch: $this->standardSearch(['<b>boots</b>' => null])))
            ->show(new \WP_REST_Request(['days' => '7']));

        self::assertNull($response->get_data()['top_queries'][0]['standard_results']);
    }

    public function test_an_answer_without_the_counts_is_an_error_not_an_empty_period(): void
    {
        $this->answer('/plugin/search-analytics', 200, ['message' => 'Welcome']);

        $response = (new AnalyticsController(standardSearch: $this->standardSearch([])))->show(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $response);
        self::assertSame('appinio_unreadable', $response->get_error_code());
    }

    public function test_an_answer_without_top_queries_passes_unchanged(): void
    {
        $this->answer('/plugin/search-analytics', 200, ['searches' => 0]);

        $response = (new AnalyticsController(standardSearch: $this->standardSearch([])))->show(new \WP_REST_Request);

        self::assertSame(['searches' => 0], $response->get_data());
    }

    /**
     * @param  array<string, int|null>  $counts
     * @param  list<string>  $asked
     */
    private function standardSearch(array $counts, array &$asked = []): StandardSearch
    {
        return new class($counts, $asked) extends StandardSearch
        {
            /**
             * @param  array<string, int|null>  $counts
             * @param  list<string>  $asked
             */
            public function __construct(private array $counts, private array &$asked) {}

            public function count(string $query): ?int
            {
                $this->asked[] = $query;

                return \array_key_exists($query, $this->counts) ? $this->counts[$query] : -1;
            }
        };
    }

    public function test_a_rejected_key_says_to_reconnect(): void
    {
        $this->answer('/plugin/search-analytics', 401, ['message' => 'Unauthenticated.']);

        $error = (new AnalyticsController)->show(new \WP_REST_Request);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('appinio_key_rejected', $error->get_error_code());
    }

    public function test_the_route_needs_the_shop_manager_capability(): void
    {
        $routes = [];
        Functions\when('register_rest_route')->alias(static function (string $namespace, string $path, array $args) use (&$routes): void {
            $routes[$namespace . $path] = $args;
        });

        $controller = new AnalyticsController;
        $controller->registerRoutes();

        self::assertSame(['appinio/v1/analytics'], array_keys($routes));
        self::assertSame('GET', $routes['appinio/v1/analytics']['methods']);
        self::assertSame([$controller, 'canManage'], $routes['appinio/v1/analytics']['permission_callback']);
    }
}
