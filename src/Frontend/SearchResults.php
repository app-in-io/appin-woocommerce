<?php

declare(strict_types=1);

namespace Appinio\Frontend;

use Appinio\Api\Client;
use Appinio\I18n\LanguageResolver;
use Appinio\Settings\WidgetSettings;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Powers the WordPress/WooCommerce search results page (/?s=) with AppIn AI search.
 *
 * The dropdown widget only enhances one input; the results page a shopper reaches
 * via the sidebar search form, a bookmark, the back button or mobile is served by
 * native keyword search (0 results on typos/semantic queries). This takes over the
 * main search query using the standard WordPress pattern (pre_get_posts + post__in
 * + nullified posts_search), the same primitives every search plugin uses.
 *
 * Products are matched by AppIn AI; other post types (posts, pages) keep native
 * keyword matching, and the two are merged into one result set so a store with a
 * blog does not lose non-product search.
 */
class SearchResults
{
    private const PRODUCT_LIMIT = 100;

    /**
     * The query keys of a sort or a filter of WooCommerce on the results page (with the
     * `filter_*` attribute filters of the layered navigation).
     */
    private const REFINING_KEYS = ['orderby', 'min_price', 'max_price', 'rating_filter'];

    private const NATIVE_LIMIT = 50;

    /** Marks the plugin's own native lookup, so takeover() never takes it over. */
    private const NATIVE_LOOKUP = 'appinio_native_lookup';

    /**
     * The search term of this results page, once takeover() has taken over its main query.
     * A theme search list with the same term gets the same AI products.
     */
    private ?string $pageTerm = null;

    /** The product category of this results page: a theme search list reuses the page's search. */
    private ?int $pageCategoryId = null;

    /**
     * The AI products per term, language and category for this page load; null = the call
     * failed. A theme search list reuses them, so the API is called (and counted) once.
     *
     * @var array<string, list<int>|null>
     */
    private array $productIdsByKey = [];

    /**
     * The native non-product matches per term, post types and size for this page load. A theme
     * can run the same list several times (Jupiter X: 4 times per results page).
     *
     * @var array<string, list<int>>
     */
    private array $nativeIdsByKey = [];

    /**
     * Client is injectable (and the native lookup is a protected seam) so the
     * takeover can be unit-tested without real HTTP or a WordPress database.
     */
    public function __construct(
        private ?Client $client = null,
        private ?LanguageResolver $lang = null,
    ) {}

    /**
     * The query var on the "Show all results" link of the AI search window (SearchWidget).
     * A results page with it follows WidgetSettings::SHOW_ALL; every other search follows
     * WidgetSettings::RESULTS_PAGE.
     */
    public const FROM_WIDGET = 'appinio_all';

    public function register(): void
    {
        add_filter('query_vars', [$this, 'queryVars']);
        // Priority 20 runs after WooCommerce's own pre_get_posts (priority 10) so our
        // orderby => post__in (AI relevance) is written last and is not reset to
        // WooCommerce's default catalog ordering.
        add_action('pre_get_posts', [$this, 'takeover'], 20);
        add_filter('posts_search', [$this, 'nullifyNativeSql'], 10, 2);
    }

    /**
     * @param  list<string>  $vars
     * @return list<string>
     */
    public function queryVars(array $vars): array
    {
        $vars[] = self::FROM_WIDGET;

        return $vars;
    }

    public function takeover(\WP_Query $query): void
    {
        if (! $query->is_main_query()) {
            $this->takeoverThemeList($query);

            return;
        }

        if (! $this->shouldTakeover($query)) {
            return;
        }

        $term = trim($this->searchTerm($query));

        if ($term === '') {
            return;
        }

        $categoryId = $this->categoryId($query);

        $this->pageTerm = $term;
        $this->pageCategoryId = $categoryId;

        $this->apply($query, $term, $this->productIds($term, $categoryId, $this->isNewSearch($query, $categoryId)), false);
    }

    /**
     * A theme search list: a secondary search query that a theme runs on the results page
     * (Jupiter X builds its product and post lists this way). Without this, the list shows
     * only products whose text holds the exact words. It gets the page's AI products when
     * the owner leaves WidgetSettings::THEME_LISTS on, and only for the page's own term.
     *
     * A list from get_posts() suppresses filters, so posts_search (nullifyNativeSql()) does not
     * run for it: its term is cleared instead, or the keyword match would cut the AI products
     * down. Jupiter X picks the layout of the results page with such a list
     * (jupiterx_search_has_result()), so without this a typo gets the "no results" layout.
     *
     * Left alone: a list without products, which the AI search has nothing to add to.
     */
    private function takeoverThemeList(\WP_Query $query): void
    {
        if ($this->pageTerm === null || ! $query->is_search() || $query->get(self::NATIVE_LOOKUP)) {
            return;
        }

        if (! WidgetSettings::sanitizeBool(get_option(WidgetSettings::THEME_LISTS, true))) {
            return;
        }

        // The page term is still slashed at pre_get_posts. WordPress unslashes it later, so a
        // theme reads it unslashed, and get_search_query() returns it esc_attr()-ed.
        if ($this->comparableTerm((string) $query->get('s')) !== $this->comparableTerm(wp_unslash($this->pageTerm))) {
            return;
        }

        if (! $this->isProductContext($query) && ! $this->listsProducts($query)) {
            return;
        }

        // The page's category and term: the products come from the page's own search, never
        // counted again.
        $applied = $this->apply($query, $this->pageTerm, $this->productIds($this->pageTerm, $this->pageCategoryId, false), true);

        // WordPress builds the keyword clause after pre_get_posts only when `s` is not empty.
        if ($applied && $query->get('suppress_filters')) {
            $query->set('s', '');
        }
    }

    /**
     * A term as a theme passes it, made comparable: HTML entities decoded, spaces trimmed.
     */
    private function comparableTerm(string $term): string
    {
        return trim(html_entity_decode($term, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Whether a theme search list can hold products: no post type (WordPress then searches all
     * searchable types), `any`, or a list that names `product`.
     */
    private function listsProducts(\WP_Query $query): bool
    {
        $types = $query->get('post_type');

        if (\in_array($types, ['', [], null, 'any'], true)) {
            return true;
        }

        return \is_array($types) && (\in_array('product', $types, true) || \in_array('any', $types, true));
    }

    /**
     * The post types a theme search list chose, or null when it chose none (or `any`). Only
     * for a list that listsProducts() accepted, so a single type here is never a real choice.
     *
     * @return list<string>|null
     */
    private function ownPostTypes(\WP_Query $query): ?array
    {
        $types = $query->get('post_type');

        if (! \is_array($types) || $types === [] || \in_array('any', $types, true)) {
            return null;
        }

        return array_values(array_map('strval', $types));
    }

    /**
     * The AI products for the term, once per page load (a failed call too).
     *
     * @return list<int>|null
     */
    private function productIds(string $term, ?int $categoryId, bool $countAsSearch): ?array
    {
        $lang = ($this->lang ??= new LanguageResolver)->currentLanguage();
        $key = $term . "\0" . ($lang ?? '') . "\0" . ($categoryId ?? '');

        if (! \array_key_exists($key, $this->productIdsByKey)) {
            $this->productIdsByKey[$key] = ($this->client ??= new Client)->searchProducts($term, self::PRODUCT_LIMIT, $lang, $categoryId, $countAsSearch);
        }

        return $this->productIdsByKey[$key];
    }

    /**
     * Put the AI products into the query.
     *
     * @param  list<int>|null  $productIds
     * @param  bool  $keepPostTypes  A theme search list keeps the post types the theme chose.
     * @return bool Whether the AI products were put in (false: the AI call failed).
     */
    private function apply(\WP_Query $query, string $term, ?array $productIds, bool $keepPostTypes): bool
    {
        // null = AI request failed. Leave the query untouched (flag stays unset, so
        // nullifyNativeSql does nothing either) → native search runs in full,
        // including its own product keyword matching. Graceful fallback.
        if ($productIds === null) {
            return false;
        }

        if ($this->isProductContext($query)) {
            // Product-scoped query (a product search or a product-category archive
            // carrying a term). Leave the native product query intact — WooCommerce
            // catalog-visibility, the layered-nav price/attribute filters and the
            // category tax_query keep intersecting post__in — only swap the matched
            // set and its order. Do NOT widen post_type.
            $ids = $productIds === [] ? [0] : $productIds;
        } else {
            // Generic /?s= search: merge AI-ranked products with native non-product
            // matches (posts, pages) so a store with a blog keeps non-product search.
            // A theme search list keeps its own post types and its own size (often -1: all).
            $native = $keepPostTypes
                ? $this->nativeIds($term, $this->ownPostTypes($query), (int) $query->get('posts_per_page') === -1 ? -1 : self::NATIVE_LIMIT)
                : $this->nativeIds($term, null, self::NATIVE_LIMIT);
            $merged = array_values(array_unique([...$productIds, ...$native]));
            $ids = $merged === [] ? [0] : $merged;

            if (! $keepPostTypes || \in_array($query->get('post_type'), ['', [], null], true)) {
                $query->set('post_type', 'any');
            }
        }

        $query->set('appinio_ai_used', true);
        // [0] forces an empty result set when nothing matched (honest "no results"),
        // since the native SQL match is gone: nullifyNativeSql() removes it, or, for a list
        // that suppresses filters, takeoverThemeList() clears its term.
        $query->set('post__in', $ids);
        $query->set('orderby', 'post__in');

        return true;
    }

    /**
     * The native non-product matches, once per term, post types and size for this page load.
     *
     * @param  list<string>|null  $types  null: every searchable public post type.
     * @return list<int>
     */
    private function nativeIds(string $term, ?array $types, int $limit): array
    {
        $key = $term . "\0" . ($types === null ? '*' : implode(',', $types)) . "\0" . $limit;

        return $this->nativeIdsByKey[$key] ??= $this->nativeNonProductIds($term, $types, $limit);
    }

    /**
     * The search term as WordPress itself will search for it. A pretty search URL
     * (`/search/<term>/`) fills `s` from the path, still url-encoded; WP_Query::parse_search()
     * decodes it only after pre_get_posts, for the main query, when `$_GET['s']` is empty.
     * takeover() runs before that, so it applies the same rule. A `/?s=` term is already
     * decoded by PHP and is left as it is.
     */
    private function searchTerm(\WP_Query $query): string
    {
        $term = (string) $query->get('s');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, the same check as WP_Query::parse_search(); the value is not read.
        return empty($_GET['s']) ? urldecode($term) : $term;
    }

    /**
     * Whether this results page is a new search the Dashboard counts. A later page, a sort, a
     * filter or a category run the same search again on a smaller or reordered list, so they
     * are not counted: the count and the product number stay those of the plain search. The
     * "Show all results" link of the AI search window (FROM_WIDGET) is not counted either: the
     * window already counted that search.
     */
    private function isNewSearch(\WP_Query $query, ?int $categoryId): bool
    {
        if (absint($query->get('paged')) > 1 || $categoryId !== null || (string) $query->get(self::FROM_WIDGET) !== '') {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check of the sort and filter keys only; no value is read.
        foreach (array_keys($_GET) as $key) {
            $key = (string) $key;

            if (\in_array($key, self::REFINING_KEYS, true) || str_starts_with($key, 'filter_')) {
                return false;
            }
        }

        return true;
    }

    /**
     * A product-scoped main query — a product search (`post_type=product`) or a
     * product taxonomy archive (category/tag) carrying a search term. Read from the
     * query's own vars, never the global conditional tags, which are unreliable
     * during pre_get_posts.
     */
    private function isProductContext(\WP_Query $query): bool
    {
        return $query->get('post_type') === 'product'
            || (string) $query->get('product_cat') !== ''
            || (string) $query->get('product_tag') !== '';
    }

    /**
     * Resolve the product-category term id from the query's `product_cat` slug var
     * (a DB lookup, unlike get_queried_object_id() which needs a resolved main query).
     */
    private function categoryId(\WP_Query $query): ?int
    {
        $slug = (string) $query->get('product_cat');

        if ($slug === '' || ! \function_exists('get_term_by')) {
            return null;
        }

        $term = get_term_by('slug', $slug, 'product_cat');

        return $term ? (int) $term->term_id : null;
    }

    /**
     * Strip the native search WHERE clause once AppIn has resolved the query,
     * otherwise WordPress would AND its own title/content LIKE on top of post__in
     * and drop semantic matches that lack the literal keyword.
     */
    public function nullifyNativeSql(string $search, \WP_Query $query): string
    {
        return $query->get('appinio_ai_used') ? '' : $search;
    }

    private function shouldTakeover(\WP_Query $query): bool
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return false;
        }

        if (! $query->is_main_query() || ! $query->is_search()) {
            return false;
        }

        if (! $this->showsAiResults($query)) {
            return false;
        }

        return get_option('appinio_api_key', '') !== '';
    }

    /**
     * The owner's choice for this results page: the "Show all results" link of the AI search
     * window, or a search from the store's own search form.
     */
    private function showsAiResults(\WP_Query $query): bool
    {
        if ((string) $query->get(self::FROM_WIDGET) !== '') {
            return WidgetSettings::sanitizeShowAll(get_option(WidgetSettings::SHOW_ALL, WidgetSettings::SHOW_ALL_AI)) === WidgetSettings::SHOW_ALL_AI;
        }

        return WidgetSettings::sanitizeBool(get_option(WidgetSettings::RESULTS_PAGE, true));
    }

    /**
     * Native keyword matches for every searchable public post type except products, or for
     * the post types a theme search list chose. Runs as a secondary query with the page's
     * term; the NATIVE_LOOKUP marker keeps takeover() from taking it over as a theme search list.
     *
     * @param  list<string>|null  $types  null: every searchable public post type.
     * @param  int  $limit  -1: all matches.
     * @return list<int>
     */
    protected function nativeNonProductIds(string $term, ?array $types = null, int $limit = self::NATIVE_LIMIT): array
    {
        $types = array_values(array_diff(
            $types ?? get_post_types(['public' => true, 'exclude_from_search' => false]),
            ['product']
        ));

        if ($types === []) {
            return [];
        }

        $query = new \WP_Query([
            's' => $term,
            'post_type' => $types,
            'fields' => 'ids',
            'posts_per_page' => $limit,
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
            self::NATIVE_LOOKUP => true,
        ]);

        return array_map('intval', $query->posts);
    }
}
