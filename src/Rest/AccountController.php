<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\AccountCache;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The Subscription & keys tab: plan, usage, keys and the billing actions, from the API
 * (cached for one hour; `refresh=1` reads it again).
 */
final class AccountController extends RestController
{
    public function __construct(private AccountCache $cache = new AccountCache) {}

    public function registerRoutes(): void
    {
        $this->route('/account', 'GET', [$this, 'show']);
    }

    public function show(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = $this->cache->fetch(rest_sanitize_boolean($request->get_param('refresh')) === true);

        return $result['ok'] ? self::ok($result['body']) : self::upstreamError($result);
    }
}
