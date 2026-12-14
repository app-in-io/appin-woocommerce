<?php

declare(strict_types=1);

namespace Appinio\Tests\Analytics;

use Appinio\Analytics\StandardSearch;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class StandardSearchTest extends TestCase
{
    private const TERMS = ['exclude-from-search' => 11, 'outofstock' => 12];

    /** @var array<string, mixed> */
    private array $options = [];

    /** @var array<string, mixed> */
    private array $transients = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('get_option')->alias(fn (string $key, mixed $default = false) => $this->options[$key] ?? $default);
        Functions\when('get_transient')->alias(fn (string $key) => $this->transients[$key] ?? false);
        Functions\when('set_transient')->alias(function (string $key, mixed $value): bool {
            $this->transients[$key] = $value;

            return true;
        });
        \WP_Query::$lastArgs = [];
        \WP_Query::$nextFound = 0;
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_counts_the_published_products_of_the_keyword_search(): void
    {
        \WP_Query::$nextFound = 7;

        $count = (new StandardSearch(fn (): ?array => null))->count('rain coat');

        self::assertSame(7, $count);
        self::assertSame('rain coat', \WP_Query::$lastArgs['s']);
        self::assertSame('product', \WP_Query::$lastArgs['post_type']);
        self::assertSame('publish', \WP_Query::$lastArgs['post_status']);
        self::assertSame('none', \WP_Query::$lastArgs['orderby'], 'only the total counts');
        self::assertArrayNotHasKey('no_found_rows', \WP_Query::$lastArgs, 'found_posts needs the row count');
        self::assertArrayNotHasKey('tax_query', \WP_Query::$lastArgs, 'no WooCommerce, no visibility filter');
    }

    public function test_keeps_a_count_for_an_hour(): void
    {
        \WP_Query::$nextFound = 7;
        $search = new StandardSearch(fn (): ?array => null);
        $search->count('rain coat');

        \WP_Query::$lastArgs = [];
        \WP_Query::$nextFound = 9;

        self::assertSame(7, $search->count('rain coat'));
        self::assertSame([], \WP_Query::$lastArgs, 'no second search');
    }

    public function test_a_failed_search_counts_nothing_and_is_not_kept(): void
    {
        \WP_Query::$nextError = new \RuntimeException('a search plugin failed');

        self::assertNull((new StandardSearch(fn (): ?array => null))->count('rain coat'));
        self::assertSame([], $this->transients);
    }

    public function test_leaves_out_the_products_hidden_from_the_woocommerce_search(): void
    {
        (new StandardSearch(fn (): array => self::TERMS))->count('hoodie');

        self::assertSame([11], \WP_Query::$lastArgs['tax_query'][0]['terms']);
        self::assertSame('NOT IN', \WP_Query::$lastArgs['tax_query'][0]['operator']);
    }

    public function test_leaves_out_products_out_of_stock_when_the_store_hides_them(): void
    {
        $this->options['woocommerce_hide_out_of_stock_items'] = 'yes';

        (new StandardSearch(fn (): array => self::TERMS))->count('hoodie');

        self::assertSame([11, 12], \WP_Query::$lastArgs['tax_query'][0]['terms']);
    }
}
