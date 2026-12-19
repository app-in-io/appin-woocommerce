<?php

declare(strict_types=1);

namespace Appinio\Tests\Frontend;

use Appinio\Api\Client;
use Appinio\Frontend\SearchResults;
use Appinio\I18n\LanguageResolver;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class SearchResultsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // Client::request() reads the site language for the X-Site-Language header.
        Functions\when('get_locale')->justReturn('en_US');

        Functions\when('wp_json_encode')->alias(static fn ($data) => json_encode($data));
        Functions\when('rest_sanitize_boolean')->alias(static fn ($value) => \is_string($value) ? ! \in_array(strtolower($value), ['false', '0', ''], true) : (bool) $value);
        // Default: all context guards pass.
        Functions\when('is_admin')->justReturn(false);
        Functions\when('wp_doing_ajax')->justReturn(false);
        Functions\when('wp_doing_cron')->justReturn(false);
        Functions\when('wp_unslash')->alias(static fn ($value) => \is_string($value) ? stripslashes($value) : $value);
        Functions\when('sanitize_text_field')->alias(static fn ($value) => trim(strip_tags((string) $value)));
        Functions\when('get_option')->alias(static function (string $key, mixed $default = false): mixed {
            return match ($key) {
                'appinio_results_page' => true,
                'appinio_api_key' => 'sk_test',
                default => $default,
            };
        });
    }

    protected function tearDown(): void
    {
        $_GET = [];
        unset($_SERVER['HTTP_USER_AGENT']);
        Monkey\tearDown();
        parent::tearDown();
    }

    // --- nullifyNativeSql ---------------------------------------------------

    public function test_nullify_native_sql_empties_clause_when_ai_used(): void
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('get')->with('appinio_ai_used')->andReturn(true);

        self::assertSame('', (new SearchResults)->nullifyNativeSql(' AND (post_title LIKE ...)', $query));
    }

    public function test_nullify_native_sql_passes_through_when_not_used(): void
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('get')->with('appinio_ai_used')->andReturn(false);

        self::assertSame(' AND x', (new SearchResults)->nullifyNativeSql(' AND x', $query));
    }

    // --- takeover guards (must not touch the query) -------------------------

    public function test_skips_when_not_main_query(): void
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(false);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_skips_when_not_search(): void
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(false);
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_skips_in_admin(): void
    {
        Functions\when('is_admin')->justReturn(true);

        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_skips_when_option_disabled(): void
    {
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => $key === 'appinio_results_page' ? false : $default);

        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_show_all_link_follows_its_own_choice_not_the_search_form_choice(): void
    {
        // Search form: standard results. Show all results: AI results.
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => match ($key) {
            'appinio_results_page' => '0',
            'appinio_show_all' => 'ai',
            'appinio_api_key' => 'sk_test',
            default => $default,
        });
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');

        $query = $this->passingQuery('jacket', fromWidget: true);
        $query->expects('set')->with('appinio_ai_used', true);
        $query->allows('set');

        $this->searchResultsWithNative([])->takeover($query);
    }

    public function test_show_all_link_shows_only_the_ai_products_on_the_product_results_page(): void
    {
        // The link of the AI search window is a product search (post_type=product).
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => match ($key) {
            'appinio_show_all' => 'ai',
            'appinio_api_key' => 'sk_test',
            default => $default,
        });
        $this->stubSearchResponse('{"results":[{"id":"7"},{"id":"5"}]}');

        $query = $this->passingQuery('warm hody for kids', fromWidget: true, postType: 'product');

        // The native product query stays (WooCommerce visibility, filters, its template):
        // only the AI products in AI order, no posts or pages merged, post_type kept.
        $query->shouldReceive('set')->with('appinio_ai_used', true)->once();
        $query->shouldReceive('set')->with('post__in', [7, 5])->once();
        $query->shouldReceive('set')->with('orderby', 'post__in')->once();
        $query->shouldNotReceive('set')->with('post_type', Mockery::any());

        $this->searchResultsWithNative([99])->takeover($query);
    }

    public function test_show_all_link_shows_standard_results_when_the_owner_chose_them(): void
    {
        // Search form: AI results. Show all results: standard results.
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => match ($key) {
            'appinio_results_page' => '1',
            'appinio_show_all' => 'standard',
            'appinio_api_key' => 'sk_test',
            default => $default,
        });

        $query = $this->passingQuery('jacket', fromWidget: true);
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_registers_the_show_all_query_var(): void
    {
        self::assertContains(SearchResults::FROM_WIDGET, (new SearchResults)->queryVars(['s']));
    }

    public function test_skips_when_no_api_key(): void
    {
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => $key === 'appinio_results_page' ? true : ($key === 'appinio_api_key' ? '' : $default));

        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    public function test_skips_when_term_empty(): void
    {
        $query = $this->passingQuery('   ');
        $query->shouldNotReceive('set');

        (new SearchResults)->takeover($query);
    }

    // --- takeover behaviour -------------------------------------------------

    public function test_merges_ai_products_and_native_others(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"},{"id":"3"}]}');

        $query = $this->passingQuery('boots');
        $query->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $query->shouldReceive('set')->once()->with('post_type', 'any');
        $query->shouldReceive('set')->once()->with('post__in', [5, 3, 99]);
        $query->shouldReceive('set')->once()->with('orderby', 'post__in');

        $this->searchResultsWithNative([99])->takeover($query);
    }

    public function test_forces_empty_result_when_nothing_matches(): void
    {
        $this->stubSearchResponse('{"results":[]}');

        $query = $this->passingQuery('zzz');
        $query->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $query->shouldReceive('set')->once()->with('post_type', 'any');
        $query->shouldReceive('set')->once()->with('post__in', [0]);
        $query->shouldReceive('set')->once()->with('orderby', 'post__in');

        $this->searchResultsWithNative([])->takeover($query);
    }

    public function test_skips_on_ai_failure_for_native_fallback(): void
    {
        // 500 → searchProducts returns null → leave the query untouched entirely.
        $this->stubSearchResponse('{}', 500);

        $query = $this->passingQuery('boots');
        $query->shouldNotReceive('set');

        $this->searchResultsWithNative([99])->takeover($query);
    }

    public function test_product_category_archive_passes_category_id_and_stays_product_scoped(): void
    {
        // product_cat slug → term id resolved via get_term_by (not conditional tags).
        Functions\when('get_term_by')->justReturn((object) ['term_id' => 7]);

        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args): bool {
                self::assertSame(7, json_decode($args['body'], true)['category_id']);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');

        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $query->allows('get')->with('s')->andReturn('jacket');
        $query->allows('get')->with('post_type')->andReturn('');
        $query->allows('get')->with('product_cat')->andReturn('jackets');
        $query->allows('get')->with('product_tag')->andReturn('');
        $query->allows('get')->with('paged')->andReturn(0);

        // Product-scoped: post_type is NOT widened (native product query + filters stay),
        // and native non-products are not merged.
        $query->shouldReceive('set')->with('appinio_ai_used', true)->once();
        $query->shouldReceive('set')->with('post__in', [5])->once();
        $query->shouldReceive('set')->with('orderby', 'post__in')->once();
        $query->shouldNotReceive('set')->with('post_type', Mockery::any());

        $this->searchResultsWithNative([99])->takeover($query);
    }

    public function test_current_language_is_passed_to_search(): void
    {
        // Multilingual store: the visitor's current language scopes the AI search.
        $lang = new class extends LanguageResolver
        {
            public function currentLanguage(): ?string
            {
                return 'fr';
            }
        };

        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args): bool {
                self::assertSame('fr', json_decode($args['body'], true)['lang']);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');

        $query = $this->passingQuery('boots');
        $query->allows('set');

        $this->searchResultsWithNative([99], $lang)->takeover($query);
    }

    public function test_decodes_the_term_of_a_pretty_search_url(): void
    {
        // /search/Damen%20geschlossene%20Schuhe/ fills `s` without $_GET['s'], still encoded.
        // WP_Query::parse_search() decodes it only after pre_get_posts, so takeover must too.
        $this->expectSearchQuery('Damen geschlossene Schuhe');

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('Damen%20geschlossene%20Schuhe'));
    }

    public function test_keeps_the_term_of_a_query_string_search(): void
    {
        // /?s=100%25 → PHP has already decoded $_GET['s'] to "100%"; decoding again would break it.
        $_GET['s'] = '100%';

        $this->expectSearchQuery('100%');

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('100%'));
    }

    // --- the theme's own search lists ---------------------------------------

    public function test_a_theme_search_list_with_the_page_term_gets_the_ai_products_from_one_search(): void
    {
        // Jupiter X searches again on the results page with its own WP_Query for the products.
        $this->stubSearchResponse('{"results":[{"id":"5"},{"id":"3"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('kalo frida'));

        $list = $this->themeListQuery('kalo frida', 'product');
        $list->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $list->shouldReceive('set')->once()->with('post__in', [5, 3]);
        $list->shouldReceive('set')->once()->with('orderby', 'post__in');
        $list->shouldNotReceive('set')->with('post_type', Mockery::any());

        $results->takeover($list);
    }

    public function test_a_theme_search_list_keeps_the_post_types_the_theme_chose(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('frida'));

        $list = $this->themeListQuery('frida', ['post', 'page', 'product']);
        $list->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $list->shouldReceive('set')->once()->with('post__in', [5, 99]);
        $list->shouldReceive('set')->once()->with('orderby', 'post__in');
        $list->shouldNotReceive('set')->with('post_type', Mockery::any());

        $results->takeover($list);
    }

    public function test_a_theme_search_list_matches_the_escaped_term_of_get_search_query(): void
    {
        // At pre_get_posts the page term is still slashed; get_search_query() gives it esc_attr()-ed.
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery("Frida\\'s \\\"Sirena\\\""));

        $list = $this->themeListQuery('Frida&#039;s &quot;Sirena&quot;', 'product');
        $list->shouldReceive('set')->once()->with('post__in', [5]);
        $list->allows('set');

        $results->takeover($list);
    }

    public function test_a_theme_search_list_is_left_alone_when_the_owner_turned_the_option_off(): void
    {
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => match ($key) {
            'appinio_results_page' => true,
            'appinio_api_key' => 'sk_test',
            'appinio_theme_lists' => '0',
            default => $default,
        });
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('frida'));

        $list = $this->themeListQuery('frida', 'product');
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_search_list_with_another_term_is_left_alone(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('frida'));

        $list = $this->themeListQuery('bestseller', 'product');
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_failed_search_is_not_repeated_for_the_theme_search_list(): void
    {
        // One 20 s wait at most: the theme list falls back to the standard search, as the page does.
        $this->stubSearchResponse('{}', 500);
        $results = $this->searchResultsWithNative([]);
        $page = $this->passingQuery('frida');
        $page->shouldNotReceive('set');
        $results->takeover($page);

        $list = $this->themeListQuery('frida', 'product');
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_the_native_lookup_of_the_plugin_is_never_taken_over(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('frida'));

        $lookup = $this->themeListQuery('frida', ['post', 'page'], nativeLookup: true);
        $lookup->shouldNotReceive('set');

        $results->takeover($lookup);
    }

    public function test_a_theme_list_from_get_posts_gets_the_ai_products_without_the_keyword_search(): void
    {
        // Jupiter X picks the layout of the page with a get_posts() of the page term. get_posts()
        // suppresses filters, so posts_search never runs: the term is cleared instead.
        $this->stubSearchResponse('{"results":[{"id":"5"},{"id":"3"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('kalo'));

        $list = $this->themeListQuery('kalo', ['post', 'page', 'portfolio', 'product'], suppressFilters: true, postsPerPage: -1);
        $list->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $list->shouldReceive('set')->once()->with('post__in', [5, 3, 99]);
        $list->shouldReceive('set')->once()->with('orderby', 'post__in');
        $list->shouldReceive('set')->once()->with('s', '');

        $results->takeover($list);
    }

    public function test_a_theme_list_from_get_posts_is_left_alone_when_the_owner_turned_the_option_off(): void
    {
        Functions\when('get_option')->alias(static fn (string $key, mixed $default = false): mixed => match ($key) {
            'appinio_results_page' => true,
            'appinio_api_key' => 'sk_test',
            'appinio_theme_lists' => '0',
            default => $default,
        });
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('kalo'));

        $list = $this->themeListQuery('kalo', 'product', suppressFilters: true);
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_theme_list_from_get_posts_with_another_term_is_left_alone(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('kalo'));

        $list = $this->themeListQuery('bestseller', 'product', suppressFilters: true);
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_theme_list_from_get_posts_keeps_the_keyword_search_when_the_ai_search_failed(): void
    {
        $this->stubSearchResponse('{}', 500);
        $results = $this->searchResultsWithNative([]);
        $page = $this->passingQuery('kalo');
        $page->shouldNotReceive('set');
        $results->takeover($page);

        $list = $this->themeListQuery('kalo', 'product', suppressFilters: true);
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_theme_list_with_filters_keeps_its_term(): void
    {
        // posts_search runs for it, and nullifyNativeSql() removes the keyword clause.
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('kalo'));

        // No catch-all: a set('s', ...) has no matching expectation and fails the test.
        $list = $this->themeListQuery('kalo', 'product');
        $list->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $list->shouldReceive('set')->once()->with('post__in', [5]);
        $list->shouldReceive('set')->once()->with('orderby', 'post__in');

        $results->takeover($list);
    }

    public function test_a_product_list_from_get_posts_gets_the_ai_products_without_the_keyword_search(): void
    {
        // Product-scoped: only the products and their order, no native lookup.
        $this->stubSearchResponse('{"results":[{"id":"5"},{"id":"3"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('kalo'));

        $list = $this->themeListQuery('kalo', 'product', suppressFilters: true, postsPerPage: -1);
        $list->shouldReceive('set')->once()->with('appinio_ai_used', true);
        $list->shouldReceive('set')->once()->with('post__in', [5, 3]);
        $list->shouldReceive('set')->once()->with('orderby', 'post__in');
        $list->shouldReceive('set')->once()->with('s', '');

        $results->takeover($list);

        self::assertCount(1, $results->lookups);
    }

    public function test_a_default_get_posts_list_of_posts_is_left_alone(): void
    {
        // get_posts() lists posts unless told otherwise: the AI search has no products to add.
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('kalo'));

        $list = $this->themeListQuery('kalo', 'post', suppressFilters: true);
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_theme_list_without_products_is_left_alone(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('frida'));

        $list = $this->themeListQuery('frida', ['post', 'page']);
        $list->shouldNotReceive('set');

        $results->takeover($list);
    }

    public function test_a_mixed_theme_list_looks_up_its_own_post_types_and_size(): void
    {
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('frida'));

        $list = $this->themeListQuery('frida', ['post', 'portfolio', 'product'], postsPerPage: -1);
        $list->allows('set');
        $results->takeover($list);

        self::assertSame([['post', 'portfolio'], -1], $results->lookups[1]);
    }

    public function test_a_theme_list_run_again_does_not_search_the_native_posts_again(): void
    {
        // Jupiter X runs the same get_posts() 4 times per results page.
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([99]);
        $results->takeover($this->decodableQuery('kalo'));

        foreach ([1, 2] as $run) {
            $list = $this->themeListQuery('kalo', ['post', 'product'], suppressFilters: true, postsPerPage: -1);
            $list->shouldReceive('set')->once()->with('post__in', [5, 99]);
            $list->allows('set');
            $results->takeover($list);
        }

        self::assertSame([[null, 50], [['post'], -1]], $results->lookups);
    }

    public function test_a_theme_list_on_a_category_search_reuses_the_search_of_the_page(): void
    {
        // One API call per page: the theme list has no category of its own.
        Functions\when('get_term_by')->justReturn((object) ['term_id' => 7]);
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $page = Mockery::mock('WP_Query');
        $page->allows('is_main_query')->andReturn(true);
        $page->allows('is_search')->andReturn(true);
        $page->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn('');
        $page->allows('get')->with('s')->andReturn('frida');
        $page->allows('get')->with('post_type')->andReturn('');
        $page->allows('get')->with('product_cat')->andReturn('bikes');
        $page->allows('get')->with('product_tag')->andReturn('');
        $page->allows('get')->with('paged')->andReturn(0);
        $page->allows('set');
        $results->takeover($page);

        $list = $this->themeListQuery('frida', 'product');
        $list->shouldReceive('set')->once()->with('post__in', [5]);
        $list->allows('set');

        $results->takeover($list);
    }

    public function test_a_theme_search_list_matches_a_term_with_a_backslash(): void
    {
        // WordPress unslashes the page term after pre_get_posts; get_search_query() gives it so.
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');
        $results = $this->searchResultsWithNative([]);
        $results->takeover($this->decodableQuery('a\\\\b'));

        $list = $this->themeListQuery('a\\b', 'product');
        $list->shouldReceive('set')->once()->with('post__in', [5]);
        $list->allows('set');

        $results->takeover($list);
    }

    public function test_the_native_lookup_carries_the_marker_that_keeps_it_from_a_takeover(): void
    {
        // Without the marker, the lookup would be taken over as a theme list and run itself again.
        Functions\when('get_post_types')->justReturn(['post' => 'post', 'product' => 'product']);
        $this->stubSearchResponse('{"results":[{"id":"5"}]}');

        (new SearchResults(new Client))->takeover($this->decodableQuery('frida'));

        self::assertTrue(\WP_Query::$lastArgs['appinio_native_lookup'] ?? false);
        self::assertSame(['post'], \WP_Query::$lastArgs['post_type']);
    }

    // --- helpers ------------------------------------------------------------

    public function test_the_first_page_marks_the_search_as_one_of_the_results_page(): void
    {
        $this->expectSourceHeader('results_page');

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('boots'));
    }

    public function test_a_later_page_of_the_same_results_is_not_a_new_search(): void
    {
        $this->expectSourceHeader(null);

        $query = $this->passingQuery('boots', paged: 2);
        $query->allows('set');

        $this->searchResultsWithNative([])->takeover($query);
    }

    public function test_a_new_search_forwards_the_visitor_user_agent(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
        $this->expectVisitorUserAgentHeader('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('boots'));
    }

    public function test_a_long_visitor_user_agent_is_cut_to_what_the_api_stores(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 ' . str_repeat('a', 600);
        $this->expectVisitorUserAgentHeader('Mozilla/5.0 ' . str_repeat('a', 500));

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('boots'));
    }

    public function test_a_search_without_a_user_agent_sends_no_visitor_header(): void
    {
        $this->expectVisitorUserAgentHeader(null);

        $this->searchResultsWithNative([])->takeover($this->decodableQuery('boots'));
    }

    public function test_the_show_all_link_of_the_search_window_is_not_a_new_search(): void
    {
        // The AI search window already counted this search; the link must not count it again.
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0';
        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args): bool {
                self::assertArrayNotHasKey('X-Search-Source', $args['headers']);
                self::assertArrayNotHasKey('X-Visitor-User-Agent', $args['headers']);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');

        $query = $this->passingQuery('boots', fromWidget: true);
        $query->allows('set');

        $this->searchResultsWithNative([])->takeover($query);
    }

    public function test_a_later_page_sends_no_visitor_user_agent(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0';
        $this->expectVisitorUserAgentHeader(null);

        $query = $this->passingQuery('boots', paged: 2);
        $query->allows('set');

        $this->searchResultsWithNative([])->takeover($query);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refiningKeys(): array
    {
        return ['sort' => ['orderby'], 'price filter' => ['min_price'], 'rating filter' => ['rating_filter'], 'attribute filter' => ['filter_color']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refiningKeys')]
    public function test_a_sort_or_a_filter_of_the_same_results_is_not_a_new_search(string $key): void
    {
        $_GET[$key] = 'x';
        $this->expectSourceHeader(null);

        $query = $this->passingQuery('boots');
        $query->allows('set');

        $this->searchResultsWithNative([])->takeover($query);
    }

    private function expectSourceHeader(?string $expected): void
    {
        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args) use ($expected): bool {
                self::assertSame($expected, $args['headers']['X-Search-Source'] ?? null);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');
    }

    private function expectVisitorUserAgentHeader(?string $expected): void
    {
        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args) use ($expected): bool {
                self::assertSame($expected, $args['headers']['X-Visitor-User-Agent'] ?? null);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');
    }

    private function expectSearchQuery(string $expected): void
    {
        Functions\expect('wp_remote_request')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $args) use ($expected): bool {
                self::assertSame($expected, json_decode($args['body'], true)['query']);

                return true;
            }))
            ->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn(200);
        Functions\when('wp_remote_retrieve_body')->justReturn('{"results":[{"id":"5"}]}');
    }

    private function decodableQuery(string $term): Mockery\MockInterface
    {
        $query = $this->passingQuery($term);
        $query->allows('set');

        return $query;
    }

    /**
     * A WP_Query mock that clears every context guard, with the given search term.
     */
    private function passingQuery(string $term, bool $fromWidget = false, int $paged = 0, string $postType = ''): Mockery\MockInterface
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(true);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with(SearchResults::FROM_WIDGET)->andReturn($fromWidget ? '1' : '');
        $query->allows('get')->with('s')->andReturn($term);
        // '' = generic (non-product) context; 'product' = a product search.
        $query->allows('get')->with('post_type')->andReturn($postType);
        $query->allows('get')->with('product_cat')->andReturn('');
        $query->allows('get')->with('product_tag')->andReturn('');
        $query->allows('get')->with('paged')->andReturn($paged);

        return $query;
    }

    /**
     * A secondary search WP_Query on the results page, as a theme runs it in its template.
     *
     * @param  string|list<string>  $postType
     */
    private function themeListQuery(string $term, string|array $postType, bool $nativeLookup = false, bool $suppressFilters = false, int|string $postsPerPage = ''): Mockery\MockInterface
    {
        $query = Mockery::mock('WP_Query');
        $query->allows('is_main_query')->andReturn(false);
        $query->allows('is_search')->andReturn(true);
        $query->allows('get')->with('s')->andReturn($term);
        $query->allows('get')->with('post_type')->andReturn($postType);
        $query->allows('get')->with('product_cat')->andReturn('');
        $query->allows('get')->with('product_tag')->andReturn('');
        $query->allows('get')->with('appinio_native_lookup')->andReturn($nativeLookup);
        $query->allows('get')->with('suppress_filters')->andReturn($suppressFilters);
        $query->allows('get')->with('posts_per_page')->andReturn($postsPerPage);

        return $query;
    }

    private function stubSearchResponse(string $body, int $status = 200): void
    {
        Functions\expect('wp_remote_request')->once()->andReturn('RESP');
        Functions\when('is_wp_error')->justReturn(false);
        Functions\when('wp_remote_retrieve_response_code')->justReturn($status);
        Functions\when('wp_remote_retrieve_body')->justReturn($body);
    }

    /**
     * SearchResults with a real (HTTP-mocked) Client and a stubbed native lookup.
     *
     * @param  list<int>  $native
     */
    private function searchResultsWithNative(array $native, ?LanguageResolver $lang = null): SearchResults
    {
        return new class(new Client, $native, $lang) extends SearchResults
        {
            /** @var list<array{0: list<string>|null, 1: int}> The post types and the size of each native lookup. */
            public array $lookups = [];

            /** @param list<int> $native */
            public function __construct(Client $client, private array $native, ?LanguageResolver $lang)
            {
                parent::__construct($client, $lang);
            }

            protected function nativeNonProductIds(string $term, ?array $types = null, int $limit = 50): array
            {
                $this->lookups[] = [$types === null ? null : array_values(array_diff($types, ['product'])), $limit];

                return $this->native;
            }
        };
    }
}
