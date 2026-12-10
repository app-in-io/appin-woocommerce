<?php

declare(strict_types=1);

namespace Appinio\Rest;

use Appinio\Sync\BulkSync;
use Appinio\Sync\SyncStatus;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The Sync tab and the first-sync step: the status the app polls, and the bulk runs.
 */
final class SyncController extends RestController
{
    public function __construct(
        private ?BulkSync $bulkSync = null,
        private ?SyncStatus $status = null,
    ) {}

    public function registerRoutes(): void
    {
        $this->route('/status', 'GET', [$this, 'status']);
        $this->route('/sync', 'POST', [$this, 'sync']);
        $this->route('/sync/delete-all', 'POST', [$this, 'deleteAll']);
    }

    public function status(\WP_REST_Request $request): \WP_REST_Response
    {
        return self::ok($this->syncStatus()->toArray());
    }

    public function sync(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->start(BulkSync::OPERATION_SYNC);
    }

    public function deleteAll(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->start(BulkSync::OPERATION_DELETE);
    }

    private function start(string $operation): \WP_REST_Response|\WP_Error
    {
        if (get_option('appinio_api_key', '') === '') {
            return self::error('not_connected', __('Connect the store first.', 'appinio-search'), 409);
        }

        if (! ($this->bulkSync ??= new BulkSync)->start($operation)) {
            return self::error('busy', __('A bulk operation is already running. Please wait for it to finish.', 'appinio-search'), 409);
        }

        return self::ok($this->syncStatus()->toArray(), 202);
    }

    private function syncStatus(): SyncStatus
    {
        return $this->status ??= new SyncStatus;
    }
}
