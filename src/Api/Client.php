<?php

declare(strict_types=1);

namespace Appinio\Api;

use Appinio\Edition\Edition;
use Appinio\I18n\LanguageResolver;
use Appinio\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Client
{
    private const MAX_RETRIES = 3;

    /** Tells the API where a search was made, so the Dashboard counts the results page apart. */
    private const SEARCH_SOURCE_HEADER = 'X-Search-Source';

    private const RESULTS_PAGE_SOURCE = 'results_page';

    /**
     * The visitor's browser name for a results-page search. This plugin searches from the
     * store's server, so the request's own User-Agent names WordPress, not the visitor.
     * The API uses it to leave crawler searches out of the Dashboard.
     */
    private const VISITOR_USER_AGENT_HEADER = 'X-Visitor-User-Agent';

    /** The most characters of the visitor's user agent the API stores. */
    private const USER_AGENT_LENGTH = 512;

    private const DEFAULT_API_URL = 'https://api.app-in.io/v1';

    private string $apiUrl;

    private string $apiKey;

    /**
     * @param  string|null  $apiKey  A key to use instead of the saved one: the "paste a key"
     *                               step checks a key with it before the key is saved.
     */
    public function __construct(
        private LanguageResolver $lang = new LanguageResolver,
        private ?Edition $edition = null,
        ?string $apiKey = null,
    ) {
        $this->apiUrl = self::apiUrl();
        $this->apiKey = $apiKey ?? (string) get_option('appinio_api_key', '');
    }

    /**
     * Resolve the AppIn API base URL.
     *
     * The production default is baked in as DEFAULT_API_URL and passed through the
     * `appinio_api_url` filter — the sole override seam (used by the dev harness to
     * target local infrastructure per wp_get_environment_type()).
     */
    public static function apiUrl(): string
    {
        return rtrim((string) apply_filters('appinio_api_url', self::DEFAULT_API_URL), '/');
    }

    /**
     * Index a product (upsert). Returns 202 when queued.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function indexProduct(array $data): array
    {
        return $this->request('POST', '/index/products', $data);
    }

    /**
     * Index multiple products in one request (max 20). Returns 202 when queued.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function indexProductBatch(array $items): array
    {
        return $this->request('POST', '/index/products/batch', ['items' => $items]);
    }

    /**
     * Delete a product by ID.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function deleteProduct(string $id): array
    {
        return $this->request('DELETE', '/index/products', ['id' => $id]);
    }

    /**
     * Fetch the store's real index counts from the search backend (Qdrant): how many
     * documents are actually indexed per collection, how many index jobs are still in
     * flight, and the last index-tracking status. Used to reconcile the locally-tracked
     * "queued" count against what truly landed in the index. Short timeout, few retries —
     * it drives a dashboard poll, not a critical write.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function getCounts(): array
    {
        return $this->request('GET', '/index/counts', [], 10, 2);
    }

    /**
     * Search products by query and return the matching product IDs in relevance
     * order. Used by the results-page takeover — runs on page render, so there is
     * one attempt and no retry. The timeout (20 s) outwaits a 100-product AI search,
     * which took 10–17 s in production: with 5 s the page fell back to native search
     * and showed no results. A failed call still falls back to native search.
     *
     * Returns null when the request fails (so the caller can leave the query
     * untouched and let native search — including its own product matching — run).
     * Returns a list (possibly empty) on success: an empty list is a genuine
     * "no products matched", distinct from a failure.
     *
     * $countAsSearch marks the search as one of the store's results page
     * (`X-Search-Source: results_page`), so the Dashboard counts it. The caller passes false
     * for a later page of the same results: paging is not a new search. A counted search
     * also carries the visitor's user agent (`X-Visitor-User-Agent`), so the API can tell a
     * crawler's search apart.
     *
     * @return list<int>|null
     */
    public function searchProducts(string $query, int $limit = 100, ?string $lang = null, ?int $categoryId = null, bool $countAsSearch = false): ?array
    {
        $body = ['query' => $query, 'limit' => $limit];

        if ($lang !== null) {
            $body['lang'] = $lang;
        }

        if ($categoryId !== null) {
            $body['category_id'] = $categoryId;
        }

        $headers = $countAsSearch ? [self::SEARCH_SOURCE_HEADER => self::RESULTS_PAGE_SOURCE] : [];
        $userAgent = $countAsSearch ? $this->visitorUserAgent() : '';

        if ($userAgent !== '') {
            $headers[self::VISITOR_USER_AGENT_HEADER] = $userAgent;
        }

        $result = $this->request('POST', '/search/products', $body, 20, 1, $headers);

        if (! $result['ok']) {
            return null;
        }

        $ids = [];
        foreach ($result['body']['results'] ?? [] as $item) {
            if (isset($item['id']) && (int) $item['id'] > 0) {
                $ids[] = (int) $item['id'];
            }
        }

        return $ids;
    }

    /**
     * Request a registration OTP for a store (self-serve onboarding). Keyless endpoint —
     * the store has no key yet. No auto-retry (maxRetries=1): a 429 is a resend cooldown
     * that must surface to the user, not silently trigger another email.
     *
     * With `$reconnect` a store that is already registered gets a reconnect code, but only
     * when the email is the owner's. Any other email gets the same 202 and no code.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function requestOtp(string $email, string $storeUrl, string $name, string $locale, bool $reconnect = false): array
    {
        $body = [
            'email' => $email,
            'store_url' => $storeUrl,
            'name' => $name,
            'locale' => $locale,
        ];

        if ($reconnect) {
            $body['reconnect'] = true;
        }

        return $this->request('POST', '/register/request-otp', $body, 15, 1);
    }

    /**
     * Verify a registration OTP and provision the store. On success the body carries the
     * minted `api_key` + `public_key`: 201 with `site.created = true` for a new store, 200
     * with `site.created = false` for a reconnect (a new key pair for the existing store).
     * Keyless, no auto-retry (a verify must not be replayed).
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function verifyRegistration(string $email, string $storeUrl, string $code): array
    {
        return $this->request('POST', '/register/verify', [
            'email' => $email,
            'store_url' => $storeUrl,
            'code' => $code,
        ], 15, 1);
    }

    /**
     * Tell the API the store just connected (the merchant saved their API key), so a
     * dashboard-first account can claim the founding trial (wordpress.org build) or the
     * account is kept on WooCommerce.com billing (Woo Marketplace build). Secret-key authenticated
     * (the header is added by request() from the stored key). Best-effort control-plane
     * ping — no auto-retry (maxRetries=1): a failure must never disrupt saving the key.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginConnected(string $homeUrl): array
    {
        return $this->request('POST', $this->edition()->connectedEndpoint(), [
            'home_url' => $homeUrl,
            'wp_version' => get_bloginfo('version'),
            'wc_version' => defined('WC_VERSION') ? WC_VERSION : null,
        ], 15, 1);
    }

    /**
     * The account's plan and WooCommerce.com contract (Woo Marketplace build). With
     * `$refresh` the API first re-reads the contract from WooCommerce.com. The settings page
     * waits for this call, so there is no retry and the timeout is short (8 s). A refresh
     * waits longer (20 s): the API's own read of WooCommerce.com may take up to 15 s, and a
     * merchant who just paid must not see "Could not load your plan".
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function wooBilling(bool $refresh = false): array
    {
        return $this->request('GET', '/woo/billing' . ($refresh ? '?refresh=1' : ''), [], $refresh ? 20 : 8, 1);
    }

    /**
     * Start a Pro purchase on WooCommerce.com. On success the body carries the
     * `confirmation_url` where the merchant confirms and pays. One attempt only
     * (maxRetries=1): a retry would start a second purchase. The timeout (50 s) outwaits
     * the API, which may make three WooCommerce.com calls in a row (read the old pending
     * purchase, cancel it, create the new one), each up to 15 s. A shorter timeout says
     * "Could not reach WooCommerce.com" while the API still finishes the purchase.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function wooSubscribe(string $returnUrl): array
    {
        return $this->request('POST', '/woo/subscribe', ['return_url' => $returnUrl], 50, 1);
    }

    /**
     * Cancel the WooCommerce.com subscription: no more renewals, Pro lasts until the
     * paid term ends. One attempt only (maxRetries=1). The timeout (35 s) outwaits the
     * API, which may make two WooCommerce.com calls in a row, each up to 15 s.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function wooCancel(): array
    {
        return $this->request('POST', '/woo/cancel', [], 35, 1);
    }

    /**
     * The account page: keys, plan, usage and the billing actions the plugin may offer.
     * `$country` (two letters) picks the display currency until the account has a billing
     * profile. The admin page waits for it, so one attempt and a short timeout.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginAccount(?string $country = null): array
    {
        $query = $country !== null && $country !== '' ? '?country=' . rawurlencode($country) : '';

        return $this->request('GET', '/plugin/account' . $query, [], 10, 1);
    }

    /**
     * The store's search analytics for the last `$days` days (7, 30 or 90): searches, clicks
     * and the top queries. `sources=all` counts the searches of the AI search window and of the
     * results page together; the clicks stay of the window, with `window_searches` as their
     * base. The admin page waits for it, so one attempt and a short timeout.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginSearchAnalytics(int $days): array
    {
        return $this->request('GET', '/plugin/search-analytics?days=' . $days . '&sources=all', [], 10, 1);
    }

    /**
     * Revoke the plugin's keys on the API, the calling key included. One attempt only.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginDisconnect(): array
    {
        return $this->request('POST', '/plugin/disconnect', [], 15, 1);
    }

    /**
     * Tell the API that the plugin was activated, deactivated or removed (`activated`,
     * `deactivated`, `uninstalled`). A removal also revokes the plugin's keys. WordPress waits
     * for it while it changes the plugin, so one attempt and a short timeout (5 s).
     *
     * `home_url` lets the API ignore a staging copy of the store that holds the same key, so
     * removing the plugin there does not revoke the live store's keys.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginLifecycle(string $event): array
    {
        return $this->request('POST', '/plugin/lifecycle', ['event' => $event, 'home_url' => home_url()], 5, 1);
    }

    /**
     * The store's AI provider. The API never returns the key, only its last four characters.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginLlm(): array
    {
        return $this->request('GET', '/plugin/llm', [], 10, 1);
    }

    /**
     * Save the store's AI provider. One attempt only.
     *
     * @param  array<string, mixed>  $settings  provider, api_key, model, endpoint, api_version
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function updatePluginLlm(array $settings): array
    {
        return $this->request('PUT', '/plugin/llm', $settings, 15, 1);
    }

    /**
     * Start a Stripe Checkout for a plan (wordpress.org build). The body carries the `url`
     * of the Stripe page. One attempt only: a retry could open a second checkout.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginCheckout(string $plan, string $returnUrl, string $cancelUrl, ?string $country = null): array
    {
        $body = ['plan' => $plan, 'return_url' => $returnUrl, 'cancel_url' => $cancelUrl];

        if ($country !== null && $country !== '') {
            $body['country'] = $country;
        }

        return $this->request('POST', '/plugin/checkout', $body, 30, 1);
    }

    /**
     * Open the Stripe Customer Portal (card, invoices, cancel). The body carries the `url`.
     *
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    public function pluginPortal(string $returnUrl): array
    {
        return $this->request('POST', '/plugin/portal', ['return_url' => $returnUrl], 30, 1);
    }

    /**
     * Whether a failed request's status is worth retrying: network errors (status 0),
     * rate limits (429) and server-side errors (5xx). A 4xx is a permanent client error.
     */
    public static function isRetryable(int $status): bool
    {
        return $status === 0 || $status === 429 || $status >= 500;
    }

    /**
     * The user agent of the visitor whose request runs now, sanitized and cut to the length
     * the API stores; empty when the request has none (WP-CLI, cron).
     */
    private function visitorUserAgent(): string
    {
        if (! isset($_SERVER['HTTP_USER_AGENT']) || ! \is_string($_SERVER['HTTP_USER_AGENT'])) {
            return '';
        }

        return mb_substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, self::USER_AGENT_LENGTH);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $extraHeaders
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    private function request(string $method, string $endpoint, array $body, int $timeout = 30, int $maxRetries = self::MAX_RETRIES, array $extraHeaders = []): array
    {
        $url = $this->apiUrl . $endpoint;

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Platform' => 'woocommerce',
            ...$this->edition()->requestHeaders(),
            ...$extraHeaders,
        ];

        // Registration endpoints are keyless (a fresh install has no key yet). Omit the
        // header entirely rather than sending an empty X-API-Key that a WAF might reject.
        if ($this->apiKey !== '') {
            $headers['X-API-Key'] = $this->apiKey;
        }

        // The API stores it once as the site's default language. Omitted when the locale is unusable.
        $siteLanguage = $this->lang->siteLanguage();
        if ($siteLanguage !== null) {
            $headers['X-Site-Language'] = $siteLanguage;
        }

        $args = [
            'method' => $method,
            'headers' => $headers,
            'timeout' => $timeout,
        ];

        // GET/HEAD carry no request body — some servers/WAFs reject a body on a GET.
        if ($method !== 'GET' && $method !== 'HEAD') {
            $args['body'] = wp_json_encode($body);
        }

        // do/while guarantees at least one attempt regardless of $maxRetries.
        // $status stays 0 until an HTTP response arrives (i.e. on network errors).
        $attempt = 0;
        $status = 0;

        do {
            $attempt++;
            $response = wp_remote_request($url, $args);
            $networkError = is_wp_error($response);

            if (! $networkError) {
                $status = (int) wp_remote_retrieve_response_code($response);

                // Stop on success or a permanent (non-429, non-5xx) response.
                if ($status !== 429 && $status < 500) {
                    break;
                }
            }

            // Transient failure — network error, 429 (rate limit) or 5xx — back off and
            // retry while attempts remain. No point blocking after the final attempt.
            if ($attempt < $maxRetries) {
                $retryAfter = $networkError
                    ? $attempt * 2
                    : ((int) wp_remote_retrieve_header($response, 'retry-after') ?: $attempt * 2);
                sleep(min($retryAfter, 30));
            }
        } while ($attempt < $maxRetries);

        if (is_wp_error($response)) {
            return [
                'ok' => false,
                'status' => 0,
                'body' => ['error' => $response->get_error_message()],
            ];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode(wp_remote_retrieve_body($response), true) ?: [];

        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'body' => $decoded,
        ];
    }

    private function edition(): Edition
    {
        return $this->edition ?? Plugin::instance()->edition();
    }
}
