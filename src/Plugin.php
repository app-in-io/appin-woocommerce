<?php

declare(strict_types=1);

namespace Appinio;

use Appinio\Admin\QuotaNotice;
use Appinio\Admin\SettingsPage;
use Appinio\Api\ConnectionSignal;
use Appinio\Edition\Edition;
use Appinio\Edition\Editions;
use Appinio\Edition\WpOrgEdition;
use Appinio\Frontend\SearchButton;
use Appinio\Frontend\SearchResults;
use Appinio\Frontend\SearchWidget;
use Appinio\Rest\Routes;
use Appinio\Sync\BulkSync;
use Appinio\Sync\CatalogResync;
use Appinio\Sync\ProductSync;

if (! defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?self $instance = null;

    private string $file = '';

    private ?Edition $edition = null;

    private function __construct() {}

    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    /**
     * @param  string  $edition  `wporg`, or `woo` in the WooCommerce Marketplace build
     *                           (the release script rewrites the main file's call).
     */
    public function boot(string $file, string $edition = WpOrgEdition::NAME): void
    {
        $this->file = $file;
        $this->edition = Editions::resolve($edition);
        $this->edition->register();

        $apiKey = get_option('appinio_api_key', '');

        (new SettingsPage)->register();
        // Before the no-key early return: the wizard connects through these routes.
        (new Routes)->register();
        (new SearchWidget)->register();
        (new SearchButton($file))->register();

        // Registered before the no-key early return: its whole job is to fire when the
        // key is saved for the first time, i.e. exactly when $apiKey is still empty here.
        (new ConnectionSignal)->register();

        if ($apiKey === '') {
            return;
        }

        (new ProductSync)->register();
        (new BulkSync)->register();
        (new CatalogResync)->register();
        (new SearchResults)->register();
        (new QuotaNotice)->register();
    }

    /**
     * The build this install runs. The wordpress.org edition until boot() picks one.
     */
    public function edition(): Edition
    {
        return $this->edition ??= new WpOrgEdition;
    }

    /**
     * Absolute path to the plugin's main file, recorded on boot(). Replaces the former
     * plugin-file constant so no global define is needed.
     */
    public function file(): string
    {
        return $this->file;
    }

    /**
     * The plugin's basename (e.g. `appinio-search/appinio-search.php`) — used to build
     * the `plugin_action_links_{$basename}` hook on the Plugins screen.
     */
    public function basename(): string
    {
        return plugin_basename($this->file);
    }
}
