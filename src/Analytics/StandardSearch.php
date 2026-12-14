<?php

declare(strict_types=1);

namespace Appinio\Analytics;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The number of products the store's standard WooCommerce search finds for a query, as if the
 * AI search were not there. A secondary query outside a results page (the takeover acts only
 * while a results page shows AI results), so this one runs the standard keyword search of WordPress. A count is kept for
 * an hour: the Dashboard asks for up to 20 queries on each visit, and a keyword search scans
 * the product texts. Another search plugin that hooks the WordPress search changes this count
 * the same way it changes the store's search.
 */
class StandardSearch
{
    /**
     * @param  (\Closure(): (array<string, int>|null))|null  $visibilityTerms  The WooCommerce
     *                                                                         visibility term ids; null reads them from WooCommerce.
     */
    public function __construct(private ?\Closure $visibilityTerms = null) {}

    /** How long a count is kept, in seconds: one hour. */
    public const CACHE_SECONDS = 3600;

    /**
     * The number of products, or null when the search failed: a failure must not read as
     * "the standard search found nothing".
     */
    public function count(string $query): ?int
    {
        $key = 'appinio_std_' . md5($query);
        $cached = get_transient($key);

        if (\is_int($cached)) {
            return $cached;
        }

        try {
            $count = $this->search($query);
        } catch (\Throwable) {
            return null;
        }

        set_transient($key, $count, self::CACHE_SECONDS);

        return $count;
    }

    private function search(string $query): int
    {
        $args = [
            // Only the total counts: no relevance sort.
            'orderby' => 'none',
            's' => $query,
            'post_type' => 'product',
            'post_status' => 'publish',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'ignore_sticky_posts' => true,
        ];

        $hidden = $this->hiddenVisibilityTerms();

        if ($hidden !== []) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the same visibility filter WooCommerce adds to its own product search.
            $args['tax_query'] = [[
                'taxonomy' => 'product_visibility',
                'field' => 'term_taxonomy_id',
                'terms' => $hidden,
                'operator' => 'NOT IN',
            ]];
        }

        return (int) (new \WP_Query($args))->found_posts;
    }

    /**
     * The visibility terms WooCommerce hides from its search: "hidden in search", and "out of
     * stock" when the store hides out-of-stock products.
     *
     * @return list<int>
     */
    private function hiddenVisibilityTerms(): array
    {
        $terms = $this->visibilityTerms !== null
            ? ($this->visibilityTerms)()
            : (\function_exists('wc_get_product_visibility_term_ids') ? wc_get_product_visibility_term_ids() : null);

        if (! \is_array($terms)) {
            return [];
        }

        $hidden = [(int) ($terms['exclude-from-search'] ?? 0)];

        if (get_option('woocommerce_hide_out_of_stock_items') === 'yes') {
            $hidden[] = (int) ($terms['outofstock'] ?? 0);
        }

        return array_values(array_filter($hidden));
    }
}
