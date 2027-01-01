# AppIn Search for WooCommerce

Sync WooCommerce products with [AppIn AI Search](https://app-in.io) automatically. Real-time hooks on create/update/delete + bulk sync.

## Requirements

- WordPress 6.3+
- WooCommerce 8.0+
- PHP 8.1+
- AppIn API key ([get one here](https://my.app-in.io))

## Installation

1. Download the plugin zip or clone this repo into `wp-content/plugins/appinio-search/`
2. Activate in WordPress Admin > Plugins
3. Go to WooCommerce > AppIn Search
4. Enter your API key and save

## Features

### Real-Time Sync

Products are automatically synced when:
- Created or updated
- Trashed or restored
- Stock changes

Hooks are debounced via Action Scheduler (5-second coalesce) to avoid duplicate API calls from WooCommerce's multiple-save architecture.

### Bulk Sync

- **Sync All Products** — indexes all published products in background batches
- **Delete All from Index** — removes everything from AppIn index

### Field Mapping

| WooCommerce | AppIn |
|---|---|
| Product name | `title` |
| Description + short description | `content` |
| Price (effective) | `price` |
| Regular price (when on sale) | `compare_at_price` |
| Store currency | `currency` |
| Featured image | `image_url` |
| Stock status | `in_stock` |
| SKU | `sku` |
| GTIN, UPC, EAN or ISBN; SKU and GTIN of the variations | `codes` |
| Categories (deepest) | `category` |
| Tags | `tags` |
| Average rating | `rating` |
| Review count | `reviews_count` |
| Product attributes | `attributes` |
| `pa_brand` taxonomy or "Brand" attribute | `brand` |

### Variable Products

Parent product is indexed with:
- **Price** = minimum variation price
- **In stock** = true if any variation is in stock
- **Attributes** = all options from all variations
- **Codes** = SKU and GTIN of each published variation, so a search by such a code finds the product

Variations are not indexed separately.

### Status Guard

Only `publish` products are indexed. Draft, pending, or private products are automatically removed from the index.

## Configuration

### Settings (WooCommerce > AppIn Search)

- **API Key** — your `sk_live_...` key from AppIn dashboard
- **Auto Sync** — toggle real-time hooks on/off

### Local Development

Override the API URL with the `appinio_api_url` filter (the plugin honours no constant):

```php
add_filter('appinio_api_url', fn () => 'http://api.app-in.local/v1');
```

The monorepo dev harness does this in a mu-plugin. To run the WooCommerce Marketplace
edition from a checkout, add `add_filter('appinio_search_edition', fn () => 'woo');`.

## Two builds

One codebase ships as two zips. `src/Edition/` holds every difference.

| | wordpress.org build | WooCommerce Marketplace build |
|---|---|---|
| Zip | `appinio-search.zip` (`release.yml`, wordpress.org SVN) | `appinio-search-woo.zip` (`.github/scripts/build-woo.sh`, release asset only) |
| Edition | `wporg` | `woo` (the script rewrites the `boot()` call in the main file) |
| Billing | AppIn dashboard (Stripe) | WooCommerce.com, from the plugin's billing panel (`Admin/WooBilling.php`) |
| API calls | — | every request carries `X-Appinio-Distribution: woo-marketplace` |
| Dashboard links | yes | none |
| Translations | language packs from translate.wordpress.org | compiled `.mo` bundled in `languages/` |
| Updates | wordpress.org | WooCommerce.com (`Update URI` header stops wordpress.org updates) |
| Plugin name | full wordpress.org name | `AppIn Search` (no "WooCommerce": trademark rule) |
| Extra files | `readme.txt` | short `readme.txt` (no dashboard links) + `changelog.txt` (generated from `CHANGELOG.md`; its top version must equal the header) |

The wordpress.org build never contains `src/Edition/WooMarketplaceEdition.php` or
`src/Admin/WooBilling.php` (`.distignore`, `.gitattributes`); CI proves the wordpress.org tree loads
without them (`php .github/scripts/smoke-wporg.php <tree>`). Build the Woo zip locally with
`bash .github/scripts/build-woo.sh` (needs `gettext` for `msgfmt`).

## Architecture

```
appinio-search.php          Bootstrap, WooCommerce dependency check
autoload.php              PSR-4 autoloader (no Composer required)
src/
  Plugin.php              Main class, singleton, boot sequence
  Api/Client.php          HTTP client (wp_remote_request)
  Mapper/ProductMapper.php WC_Product → API payload
  Sync/ProductSync.php    Real-time hooks + Action Scheduler debounce
  Sync/BulkSync.php       Background bulk sync/delete
  Admin/SettingsPage.php  WP admin settings + sync dashboard
  Admin/WooBilling.php    Woo build only: plan + WooCommerce.com subscription panel
  Edition/                wordpress.org vs WooCommerce Marketplace build
  Admin/ButtonSettings.php  AI search button settings (label, colours, icon)
  Frontend/SearchWidget.php   Search dropdown widget (<semantic-search>)
  Frontend/SearchButton.php   AI search button (<semantic-search-button>): shortcode + block
  Frontend/SearchResults.php  AI-powered /?s= results page
```

Namespace: `Appinio`

## License

GPL-2.0-or-later
