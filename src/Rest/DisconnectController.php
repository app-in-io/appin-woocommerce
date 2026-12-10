<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Account\Connection;
use Appinio\Api\Client;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Disconnect the store: the API revokes the plugin's keys, then the plugin forgets them and
 * shows the wizard. The store, its index and its subscription stay on Appinio. The owner
 * reconnects with a code sent to the owner's email.
 */
final class DisconnectController extends RestController
{
    public function __construct(
        private Connection $connection = new Connection,
        private ?Client $client = null,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/disconnect', 'POST', [$this, 'disconnect']);
    }

    public function disconnect(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $result = ($this->client ?? new Client)->pluginDisconnect();

        // 401: the API already rejects the key (revoked elsewhere). Nothing is left to revoke.
        if (! $result['ok'] && $result['status'] !== 401) {
            return self::upstreamError($result);
        }

        $this->connection->clear();

        return self::ok(['connected' => false]);
    }
}
