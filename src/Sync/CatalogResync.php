<?php

declare(strict_types=1);

namespace Appinio\Sync;

use Appinio\Account\AccountCache;
use Appinio\Admin\QuotaNotice;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * One full sync after an update of the plugin that sends more product data than before.
 *
 * A store sends a product only when it changes, so its catalog would keep the old data. The
 * sync starts at a random time within a day: the stores update at about the same hour.
 */
final class CatalogResync
{
    /**
     * Raise it when ProductMapper sends new data that every product needs.
     * 2: the codes of the variations and the GTIN, UPC, EAN or ISBN.
     */
    private const VERSION = 2;

    /** The version that the last complete full sync sent. Absent: sent before this class existed, or never. */
    private const SENT_VERSION = 'appinio_catalog_version';

    /** The version that the running full sync sends. Absent: a batch of it failed for good. */
    private const SENDING_VERSION = 'appinio_catalog_sending';

    /** When the planned sync runs, and how often one was planned. */
    private const PLANNED_AT = 'appinio_catalog_resync_at';

    private const TRIES = 'appinio_catalog_resync_tries';

    /** The wait doubles after each try: 6 tries take a month, so a used-up monthly quota is over. */
    private const MAX_TRIES = 6;

    /** The running full sync is the planned one, not one that the owner started. */
    private const RUNNING = 'appinio_catalog_resync_running';

    private const HOOK = 'appinio_catalog_resync';

    /**
     * The sync and the search of the results page share one key and its limit per minute (60 on
     * the smallest plan). Nobody waits for this sync, so it leaves most of the limit to the shoppers.
     */
    private const PAUSE_SECONDS = 2;

    public function __construct(
        private BulkSync $bulkSync = new BulkSync,
        private AccountCache $account = new AccountCache,
    ) {}

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'run']);
        add_action('appinio_bulk_sync_batch', [$this, 'pause'], 20);

        // Not in the pages of the shop: the check reads options that WordPress does not preload.
        // The queue of Action Scheduler runs in one of these two.
        if (is_admin() || wp_doing_cron()) {
            // Action Scheduler starts on init, priority 1.
            add_action('init', [$this, 'schedule'], 20);
        }
    }

    /**
     * Plan the sync. One that did not happen or did not send everything is planned again.
     */
    public function schedule(): void
    {
        if (! $this->isNeeded()) {
            return;
        }

        $tries = (int) get_option(self::TRIES, 0);
        if ($tries >= self::MAX_TRIES || ($tries > 0 && time() < (int) get_option(self::PLANNED_AT, 0) + DAY_IN_SECONDS * 2 ** ($tries - 1))) {
            return;
        }

        $time = time() + wp_rand(0, DAY_IN_SECONDS);
        update_option(self::PLANNED_AT, $time);
        update_option(self::TRIES, $tries + 1);
        as_schedule_single_action($time, self::HOOK, [], 'appinio-search');
    }

    public function run(): void
    {
        // The owner can have changed something since the sync was planned. A batch that waits for
        // its next try belongs to a run that looks stale and is not: two runs would send everything twice.
        if ($this->isNeeded()
            && ! as_has_scheduled_action('appinio_bulk_sync_batch', null, 'appinio-search')
            && $this->canSend()) {
            update_option(self::RUNNING, $this->bulkSync->start(BulkSync::OPERATION_SYNC));
        }
    }

    /** Wait after a batch of the planned sync. A sync that the owner started does not wait. */
    public function pause(): void
    {
        if (get_option(self::RUNNING, false)) {
            sleep(self::PAUSE_SECONDS);
        }
    }

    /** A full sync starts. */
    public static function markStarted(): void
    {
        update_option(self::SENDING_VERSION, self::VERSION);
        delete_option(self::RUNNING);
    }

    /** A batch of the running full sync failed for good, so the search does not have the whole catalog. */
    public static function markIncomplete(): void
    {
        delete_option(self::SENDING_VERSION);
    }

    /** The full sync ended. */
    public static function markEnded(): void
    {
        delete_option(self::RUNNING);
        $version = (int) get_option(self::SENDING_VERSION, 0);

        if ($version > 0) {
            update_option(self::SENT_VERSION, $version);
            delete_option(self::SENDING_VERSION);
            delete_option(self::PLANNED_AT);
            delete_option(self::TRIES);
        }
    }

    /**
     * Only for a store that keeps its catalog in the search up to date: auto-sync is on, a full
     * sync was done, and the owner did not delete all products from the search after it.
     */
    private function isNeeded(): bool
    {
        return get_option('appinio_auto_sync', true)
            && (int) get_option(self::SENT_VERSION, 1) < self::VERSION
            && get_option('appinio_last_sync', '') !== ''
            && get_option('appinio_bulk_operation', BulkSync::OPERATION_SYNC) !== BulkSync::OPERATION_DELETE;
    }

    /**
     * Not for a staging copy of the store, which holds the same key: its sync would replace the
     * addresses, prices and stock of the live store in the search, and nobody asked for it. Not
     * with a used-up plan either: each batch would wait for the next month, and all that time the
     * owner could not start a sync.
     */
    private function canSend(): bool
    {
        $account = $this->account->fetch(true);

        if (! $account['ok']) {
            return false; // planned again later
        }

        $domain = (string) ($account['body']['account']['domain'] ?? '');
        $usage = $account['body']['usage'] ?? [];

        return ($domain === '' || $this->address($domain) === $this->address(home_url()))
            && QuotaNotice::highestRatio(\is_array($usage) ? $usage : []) < 1.0;
    }

    /** Host and path: a copy often is a folder of the live store ("shop.com/staging"). */
    private function address(string $url): string
    {
        $parts = (array) wp_parse_url(str_contains($url, '//') ? $url : '//' . $url);

        return (string) preg_replace('/^www\./', '', strtolower((string) ($parts['host'] ?? '')))
            . rtrim((string) ($parts['path'] ?? ''), '/');
    }
}
