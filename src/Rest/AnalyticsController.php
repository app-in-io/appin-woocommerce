<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Analytics\StandardSearch;
use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The search analytics of the Dashboard: searches, clicks and query lists of the store, read
 * from the API on every visit. Each top query gets `standard_results`: the products the
 * standard WooCommerce search of the store finds for it ({@see StandardSearch}, kept for an hour;
 * null when that search failed). The query texts are visitor input: the app renders them as text.
 */
final class AnalyticsController extends RestController
{
    /** The periods the API offers, in days. */
    public const PERIODS = [7, 30, 90];

    public const DEFAULT_DAYS = 30;

    public function __construct(
        private ?Client $client = null,
        private ?StandardSearch $standardSearch = null,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/analytics', 'GET', [$this, 'show']);
    }

    public function show(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $days = absint($request->get_param('days'));

        if (! \in_array($days, self::PERIODS, true)) {
            $days = self::DEFAULT_DAYS;
        }

        $result = $this->client()->pluginSearchAnalytics($days);

        if (! $result['ok']) {
            return self::upstreamError($result);
        }

        // A 2xx answer without the counts (a proxy page, an older API) must not read as "no
        // searches yet".
        if (! \is_int($result['body']['searches'] ?? null)) {
            return self::error('unreadable', __('Appinio sent an answer the plugin cannot read. Please try again or write to support@app-in.io.', 'appinio-search'), 502);
        }

        return self::ok($this->withStandardResults($result['body']));
    }

    /**
     * @param  array<string, mixed>  $analytics
     * @return array<string, mixed>
     */
    private function withStandardResults(array $analytics): array
    {
        if (! \is_array($analytics['top_queries'] ?? null)) {
            return $analytics;
        }

        $search = $this->standardSearch ?? new StandardSearch;

        foreach ($analytics['top_queries'] as $index => $row) {
            if (\is_array($row) && \is_string($row['query'] ?? null)) {
                $analytics['top_queries'][$index]['standard_results'] = $search->count($row['query']);
            }
        }

        return $analytics;
    }

    private function client(): Client
    {
        return $this->client ?? new Client;
    }
}
