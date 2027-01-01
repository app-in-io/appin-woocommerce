# appinio-search

WordPress plugin: sync WooCommerce products with AppIn AI Search. Real-time hooks + bulk sync + search widget. PHP 8.1+ | PSR-4 | PHPUnit 11 + Brain Monkey.

Dev tools are pinned to PHP 8.2 (`config.platform.php` in `composer.json`, the lowest PHP in CI). Keep the pin: without it Dependabot proposes dev tools that need a newer PHP than CI runs. Raise it together with the CI matrix.

> **Layout:** This plugin lives at `api/wordpress-plugin/appin-search/` as a subdirectory of the main API project (host checkout dir unchanged; the distributed / wp.org slug is `appinio-search`). It has its own `.git`, CI/CD, and GitHub repo (`app-in-io/appin-woocommerce`). The parent API repo ignores this directory via `.gitignore`.

## CRITICAL RULES

**DO NOT** commit or push without explicit permission from the user.

**DO NOT** push directly to `main`. All work goes through feature branches → PR → merge.

**ALWAYS** update `CHANGELOG.md` when making changes.

**This plugin MUST work without Composer autoload in production** — the manual `autoload.php` handles PSR-4 loading. Composer is only for dev dependencies.

**This plugin sends `X-Platform: woocommerce` header** — the API uses this to select the WooCommerce platform driver for validation.

**This plugin sends `X-Site-Language` header** on every request when the value is valid (`LanguageResolver::siteLanguage()`). It carries the primary subtag of the store's default language: Polylang's or WPML's default language when one is active, otherwise the WordPress Site Language (`nl_BE` → `nl`). The API reads it on the index endpoints and stores it as the site's default language only when that is empty. It is never put on a product as `lang`.

## Purpose

WordPress/WooCommerce plugin that:
1. Syncs products to AppIn API (`POST /v1/index/products`) on create/update/delete
2. Provides bulk sync and bulk delete via admin settings page
3. Embeds the `<semantic-search>` Web Component from CDN for frontend search
   and the "AI search button" (`<semantic-search-button>`) as a block + shortcode, with admin settings (since 1.1.0)
4. All API calls go through `Api/Client.php` with `X-API-Key` + `X-Platform: woocommerce` + `X-Site-Language` headers, plus `X-Appinio-Distribution: woo-marketplace` in the WooCommerce Marketplace build (see "Two builds")

## Structure

```
appinio-search.php                ← Bootstrap: constants, WC check, Plugin::boot()
autoload.php                    ← Manual PSR-4 autoloader (no Composer in prod)
src/
  Plugin.php                    ← Singleton, boot: REST routes, settings page, widget, sync, results page, quota notice
  Api/Client.php                ← HTTP client (wp_remote_request); index/delete, searchProducts(), plugin* account calls
  Mapper/ProductMapper.php      ← WC_Product → API payload (17+ fields)
  Sync/ProductSync.php          ← Real-time hooks + Action Scheduler debounce (5s)
  Sync/BulkSync.php             ← Background batch sync/delete (20/batch); a sync ends by removing products sent earlier that are no longer published; start() from the REST route
  Sync/CatalogResync.php        ← One full sync within 24 h after an update that sends new product data (raise VERSION when the mapper does)
  Sync/SyncStatus.php           ← Counts + drift for GET /status
  Account/Connection.php        ← The keys + appinio_onboarding_pending; save()/clear() flush the caches
  Account/AccountCache.php      ← GET /v1/plugin/account, cached 1 h (transient appinio_account); store country
  Billing/BillingUpstream.php   ← Interface: state / checkout / portal / cancel
  Billing/StripeBilling.php     ← wordpress.org build only: Stripe Checkout + portal (host-checked hand-off)
  Admin/WooBilling.php          ← Woo build only: WooCommerce.com subscription (BillingUpstream, no HTML)
  Admin/SettingsPage.php        ← Menu + mounts the React app (admin/build) + boot data
  Admin/QuotaNotice.php         ← Admin notice at 80% / 100% of an allowance (reads the cache only)
  Analytics/StandardSearch.php  ← Products the standard WooCommerce search finds for a query (secondary WP_Query, WooCommerce visibility rules, `orderby none`; kept in a transient for 1 h; null when the search fails); the Dashboard shows it next to the AI search count
  Rest/                         ← appinio/v1 routes for the app: Connect, Disconnect, Sync, Account, Billing, Settings, Llm, Analytics
  Settings/WidgetSettings.php   ← The widget + button options: defaults, sanitizers, save
  Edition/                      ← Edition (interface), WpOrgEdition, WooMarketplaceEdition, Editions::resolve()
  Frontend/SearchWidget.php     ← Enqueues search.js from CDN, renders <semantic-search>, prints the owner's window colours (inline rule on semantic-search)
  Frontend/SearchButton.php     ← <semantic-search-button>: shortcode + dynamic block, admin colours as inline CSS
  Frontend/SearchResults.php    ← Powers /?s= results page with AI (pre_get_posts + post__in merge)
admin/src/                      ← React admin app (@wordpress/components); logic/ = pure functions + Vitest tests
admin/build/                    ← Compiled app, NOT in git; every release path builds it (.github/scripts/build-admin.sh) and ships it instead of admin/src
blocks/search-button/           ← block.json + index.js (editor script, plain JS, no build)
wpml-config.xml                 ← WPML admin-texts (keep in step with SearchButton::TRANSLATABLE_OPTIONS)
package.json, babel.config.js   ← Toolchain (dev only, never shipped). Classic JSX runtime: WP 6.3 has no react-jsx-runtime
tests/
  bootstrap.php                 ← Brain Monkey setup + WC_Product / WP_Query / WP_REST_* stubs
  Concerns/FakesWordPress.php   ← In-memory options/transients + API stub for the REST tests
  Rest/                         ← One test per REST controller
  Mapper/ProductMapperTest.php  ← category mapping
  Frontend/SearchWidgetTest.php ← widget hooks, assets, rendering
  Frontend/SearchResultsTest.php← results-page takeover guards + merge + nullify
  Frontend/SearchButtonTest.php ← shortcode, block render, label precedence, colours, icon, editor settings
  TranslatableOptionsTest.php   ← SearchButton::TRANSLATABLE_OPTIONS == wpml-config.xml admin-texts
  e2e/                          ← Playwright against the WP dev env (npm run test:e2e)
```

## Running (Docker)

The local WordPress dev harness is **not part of this plugin** — it lives in the
monorepo root (`compose.wordpress.yml` + `docker/wordpress/seed.sql`) and mounts
both `appin-search` and `appin-chat` into one WordPress + WooCommerce install.
Requires `search-network` to reach the API. Run from the monorepo root:

```bash
make up-wp        # docker compose -f compose.wordpress.yml up -d (wordpress + mariadb)
make wp-setup     # install Storefront + WooCommerce, activate the plugin
```

WordPress available at `woo.app-in.local` (OrbStack). This plugin auto-mounted at
`wp-content/plugins/appinio-search`; appin-chat at `wp-content/plugins/appin-chat`.

First start auto-loads `docker/wordpress/seed.sql` into MariaDB (WP tables +
WooCommerce + plugin settings). To reset:
`docker compose -f compose.wordpress.yml down -v && make up-wp && make wp-setup`.

Demo catalog: activate the **appin-demo-seeder** plugin
(`wordpress-plugin/appin-demo-seeder`) and seed from wp-admin (Tools → AppIn Demo
Seeder) — it replaces the old `seed-products.php` WP-CLI seeder.

## Commands

```bash
composer install                       # install dev dependencies
vendor/bin/phpunit                     # run all tests
vendor/bin/phpunit --filter=ClassName  # run specific test
npm ci                                 # admin app toolchain
npm run build                          # admin/src → admin/build (git-ignored; the local WP harness needs it)
npm run test:unit                      # Vitest (wp-scripts test-unit-js) for admin/src
npm run test:e2e                       # Playwright, needs make up-wp (see tests/e2e/README.md)
```

## CI

- **Test workflow**: PHP 8.2-8.4 matrix on PRs (tests, phpstan, `composer lint:security`), plus
  WordPress Plugin Check with the wordpress.org smoke check (`smoke-wporg.php`), the Woo build
  job, and an i18n job
- **A published GitHub Release fans out to TWO workflows**, both on `release: [published]`:
  - `release.yml` — inject version → CHANGELOG gate → build admin app → `git archive` zip + copy
    `admin/build` in → GitHub Release asset +
    R2 CDN (`cdn.app-in.io/plugins/appinio-search.zip`) → Woo zip (release asset only; skipped
    for pre-releases) → Slack notify
  - `deploy-wordpress-org.yml` — inject version → CHANGELOG gate → build admin app → SVN publish
    to wordpress.org (`appinio-search`)
- **The admin app is built at release, never committed.** `admin/build` is git-ignored. Every path
  that packs a zip runs `.github/scripts/build-admin.sh` first (`release.yml`,
  `deploy-wordpress-org.yml`, the CI jobs; `build-woo.sh` copies the build in and fails without
  it). No zip ships `admin/src` or the JS toolchain; `readme.txt` links to the repository for the
  sources (WordPress.org guideline 4).
- **CHANGELOG gate**: both workflows stop before anything ships unless `CHANGELOG.md` has a released
  `## [X.Y.Z] - date` section for the tag (`woo-changelog.py CHANGELOG.md /dev/null X.Y.Z`). So move
  `[Unreleased]` into the version section in the release PR, before tagging. Pre-releases skip it.
- **Never re-cut a published tag — bump the patch instead.** 10up's `deploy.sh` early-exits **0** when
  `tags/$VERSION` already exists in SVN, and that check runs *before* the trunk rsync. So re-tagging
  a version that already shipped leaves wordpress.org serving the OLD bits while `release.yml`
  happily replaces the R2 zip with the new ones — the two channels silently disagree and the run is
  still green. The `v0.9.0` re-cuts in `CHANGELOG.md` predate approval and must not become a habit.
- **Weekly compatibility check** (`compat-check.yml`, Monday 06:00 UTC + manual dispatch):
  `.github/scripts/compat-versions.py` compares `Tested up to` (readme.txt) and `WC tested up to`
  (main file) with the latest WordPress and WooCommerce, as major.minor, never lower. When one is
  newer, the job pushes `chore/compat-wp-<wp>-wc-<wc>` (headers + an `[Unreleased]` bullet) and
  opens an issue "Compatibility: WordPress <wp> / WooCommerce <wc>" with the compare link. It
  does not open the pull request itself: the org does not let Actions create pull requests, and
  a pull request by a person runs `test.yml` (Plugin Check uses the latest WordPress; the action
  takes only `latest` or `trunk`). An issue with that title, open or closed, means the bump is
  handled: the job does nothing. A branch without its issue (a run that failed after the push)
  gets only the issue. Nothing is released.
- **Dry run before any risky deploy**: `gh workflow run deploy-wordpress-org.yml --ref vX.Y.Z -f dry_run=true`
  builds `trunk/` and diffs it against SVN without committing.

## Key Decisions

- **No Composer autoload in production**: manual `autoload.php` maps `Appinio\` → `src/`
- **Singleton pattern** for `Plugin` (WordPress convention)
- **Unique prefix** (WordPress.org requirement): namespace `Appinio`, constants `APPINIO_*`, options/hooks `appinio_*`. Slug + text domain stay `appinio-search`.
- **Action Scheduler** for debounced sync (5-second coalesce) — WooCommerce saves products multiple times per edit
- **Variable products**: index parent only with min/max variation prices + aggregated attributes
- **Product Bundles** (WooCommerce.com extension, optional): a `bundle` is indexed with `get_bundle_price('min'|'max')` (its `get_price()` is only the base price), its visible bundled products as `children` + a "Bundle contents" line in `content`. Bulk sync adds the type only when `wc_get_product_types()` has `bundle`. Re-sync on `woocommerce_product_object_updated_props` (the extension writes bundle stock without a product save; ignored while `syncProduct()` maps, because reading a bundle can fire it) and for every bundle that holds a saved, trashed or deleted product (`wc_pb_get_bundled_product_map()`, read in `scheduleDelete` before the extension's `delete_post` removes its rows). A product bundled twice is one child. phpstan reads `phpstan/product-bundles-stubs.php`. Spec: `docs/specs/product-bundles.md`
- **Status guard**: only `publish` products indexed; draft/private/trash auto-removed from index
- **Results-page takeover**: standard `pre_get_posts` + `post__in` + `posts_search`-nullify; AI products merged with native non-product matches; graceful native fallback on API failure. Two gates: a search from the store's own form follows `appinio_results_page` (on by default); the widget's "Show all results" link carries the query var `appinio_all=1` (`SearchResults::FROM_WIDGET`) and follows `appinio_show_all` (`ai` by default). The link is also a product search (`post_type=product`): WooCommerce renders its product results page, and the takeover keeps the native product query (AI products only, no posts or pages merged). With `standard` the page is the standard WooCommerce product search. **Theme search lists**: a theme can search again on the results page with its own `WP_Query` (Jupiter X does). With `appinio_theme_lists` on (default), a secondary search query with the page's term gets the page's AI products (`takeoverThemeList()`, page term + page category); the AI products are kept in memory for the page load, so the API is called and counted once. A list from `get_posts()` (`suppress_filters`: `posts_search` does not run) gets the AI products too, and its `s` is cleared so no keyword clause is built; Jupiter X picks the layout of the results page with such a list (`jupiterx_search_has_result()`). The native non-product matches are kept in memory per term, post types and size for the page load. Left alone: a list without products. The plugin's own native lookup carries `appinio_native_lookup` and is never taken over. Spec: `docs/specs/theme-search-lists.md`
- **Search field binding**: `appinio_field_opens` (on by default). Off → `<semantic-search input-binding="off">` (widget v0.15.0+): the widget binds no search field, the store keeps its standard search, and only the AI search button opens the AI search
- API base URL resolves through the `appinio_api_url` filter — the sole override seam (production default hardcoded in `Api\Client`). The dev harness overrides it via `WP_ENVIRONMENT_TYPE` + a monorepo mu-plugin; no `APPIN*_API_URL` constant is honored. The widget CDN script URL resolves the same way through the `appinio_cdn_url` filter (production default hardcoded in `Frontend\SearchWidget`); no `APPINIO_CDN_URL` constant is honored.

## API Contract

This plugin is an API client for the AppIn API:
- `POST /v1/index/products` — index a product (with `X-Platform: woocommerce`)
- `DELETE /v1/index/products` — remove a product
- `POST /v1/search/products` — results-page takeover (`searchProducts()`, 20 s timeout, one attempt; the term is url-decoded like `WP_Query::parse_search()` does). A new search (page 1, no sort, no filter, no category: `SearchResults::isNewSearch()`) sends `X-Search-Source: results_page`, so the Dashboard counts it; a later page, a sort or a filter sends no header. The API stores the source only for the secret key
- `GET /v1/index/counts` — index reconciliation (`Api\Client::getCounts()`): live Qdrant counts + `pending` in-flight jobs + `reconciled` freshness flag + last index status. Consumed by `Sync\RemoteIndexState` (30s transient cache) to power the "Indexed in search" dashboard row + drift badge. Secret key only.
- Woo build only (`Admin\WooBilling`, `WooMarketplaceEdition`): `POST /v1/woo/connected` (instead of `/v1/plugin/connected`), `GET /v1/woo/billing[?refresh=1]` (8 s; 20 s with refresh, no retry), `POST /v1/woo/subscribe {return_url}` (50 s, one attempt) → `confirmation_url` on woocommerce.com (409 `{code: contract_live|own_billing_source}`; `contract_live` also while the API holds the purchase lock; 422 foreign return_url), `POST /v1/woo/cancel` (35 s, one attempt). Every `/v1/woo/*` call carries `X-Appinio-Distribution: woo-marketplace` and `X-Platform: woocommerce`; the API refuses it otherwise.
- Admin app (`Account\AccountCache`, `Rest\*`, `Billing\StripeBilling`): `GET /v1/plugin/account[?country=XX]` (plan, usage, keys, `byok`, `actions`, `upgrade`; cached 1 h), `POST /v1/plugin/disconnect`, `GET|PUT /v1/plugin/llm` (`default_models`: the recommended model per provider; the app sends `model: ''` while the recommended one is chosen), `POST /v1/plugin/checkout {plan, return_url, cancel_url, country}` → `{url}` on checkout.stripe.com (`return_url` ends in `appinio_return=checkout`, `cancel_url` in `appinio_return=cancelled`; until the subscription is applied, `/v1/plugin/account` answers `plan.status=activating` and the plan card reads it again every 5 s for up to 2 min), `POST /v1/plugin/portal {return_url}` → `{url}` on billing.stripe.com. `GET /v1/plugin/search-analytics?days=7|30|90` (Dashboard tab, `Rest\AnalyticsController`: searches, clicks, CTR, the top 20 queries with `max_results` and `results_page_results`, queries with no products, queries without a click and `results_page_searches`; the controller adds `standard_results` per top query from `Analytics\StandardSearch` (null when it fails) and answers `appinio_unreadable` for a 2xx answer without an integer `searches`; 10 s, one attempt, no cache of the API answer; `previous_*` are null past the API's 3-month log retention; the queries are visitor input and render as text only). `POST /v1/register/request-otp` always carries `reconnect: true`; verify answers 201 + `site.created=true` (new store) or 200 + `site.created=false` (reconnect, new key pair).
- Plugin status (`Api\LifecycleSignal`): `POST /v1/plugin/lifecycle {event: activated|deactivated|uninstalled, home_url}` (5 s, one attempt, errors swallowed; the API ignores a report whose `home_url` host is not the site's domain, e.g. a staging copy), only from a blog with a saved secret key. Sources: `register_activation_hook` / `register_deactivation_hook` in the main file (network-wide → every blog), `uninstall.php` per blog **before** it deletes the key (it `require`s `autoload.php`: WordPress loads only that file on uninstall), and `ConnectionSignal` after a key is saved (`activated`). The API keeps the history and revokes the plugin keys on `uninstalled`. The activation hook and `uninstall.php` run without `boot()`, so they send no `X-Appinio-Distribution` header (the API stores `wporg`). readme External services item 9.
- API Key: `sk_live_...` format, stored in `wp_options` as `appinio_api_key`
- Platform: `woocommerce` (selects `WooCommerceProductData` DTO on the API side)

Field mapping is defined in `Mapper/ProductMapper.php` and must match the WooCommerce platform's expected fields in the API.

## Two builds (wordpress.org + WooCommerce Marketplace)

One codebase, two zips. Every difference lives in `src/Edition/`:

- The main file calls `boot(__FILE__, 'wporg')`. `.github/scripts/build-woo.sh` rewrites it to
  `'woo'`, renames the plugin to `AppIn Search` (WooCommerce trademark rules forbid "WooCommerce"
  in a product name), adds `Tested up to` (from `readme.txt`) and
  `Update URI: https://woocommerce.com/` after `Requires Plugins`, bundles compiled `.mo`, writes
  `changelog.txt` (top version must equal the header `Version`, or the build fails), replaces
  `readme.txt` with a short one without dashboard links (QIT Validation needs a readme), and zips
  `appinio-search-woo.zip` (GitHub Release asset only — never R2, never wordpress.org; skipped
  for pre-releases). `changelog.txt` lists releases from `FIRST_WOO_VERSION` in
  `woo-changelog.py` on (the older wordpress.org history stays off WooCommerce.com). It edits
  the header with `awk`, not `sed` (BSD sed on macOS writes a literal `n` for `\n`). No global
  constant chooses the edition (wordpress.org review).
- The Woo edition sends `X-Appinio-Distribution: woo-marketplace` on every request, signals
  `/v1/woo/connected`, shows the WooCommerce.com billing panel (`Admin/WooBilling.php`), and
  never links to my.app-in.io (WooCommerce.com forbids links to billing outside it).
- `src/Edition/WooMarketplaceEdition.php` and `src/Admin/WooBilling.php` are export-ignored and
  dist-ignored: the wordpress.org build must not ship billing code it cannot use. So no code that
  ships in both builds may read a constant or a static of a Woo-only class (that loads the class →
  fatal in the wordpress.org build); `::class` is safe. CI runs `.github/scripts/smoke-wporg.php`
  on the `git archive` tree to prove it.
- Both editions keep the folder and text domain `appinio-search`.

## Translations

Community-driven via translate.wordpress.org — **the wordpress.org build does NOT bundle compiled
translations** (the WooCommerce Marketplace build does, see "Two builds"):

- **`.po` + `.pot` are source (committed); the wordpress.org build ships no `.mo`.** The WordPress.org reviewer
  rejects bundled translation files (`.po`/`.mo`) — the directory generates and delivers them as
  language packs, so a plugin must not ship its own. The distributed zip (`release.yml`) and the
  WP.org SVN deploy (`deploy-wordpress-org.yml`) carry **only the `.pot` template**; `.po` are
  export-ignored (`/languages/*.po`) and `.mo` are both git-ignored and dist-ignored
  (`/languages/*.mo` in `.gitattributes` + `.distignore`). Neither wordpress.org path compiles
  anything. Only the WooCommerce Marketplace zip compiles and bundles `.mo` (`build-woo.sh`, run
  by `release.yml`).
  - **Trade-off:** direct installs from the R2 CDN zip (not from the WP.org directory) get English
    only, since language packs auto-deliver **only** to installs from wordpress.org.
- Text domain **must** equal the slug (`appinio-search`) so language packs resolve. The
  wordpress.org build has no `load_plugin_textdomain()` call — WordPress JIT-loads matching
  translations (compliant because `Requires at least ≥ 4.6`). **Exception: the WooCommerce
  Marketplace build** calls it (`WooMarketplaceEdition::loadTranslations()`) for its bundled
  `.mo`, because WooCommerce.com serves no language packs.
- CI (`i18n` job) validates `.po` (`msgfmt -c`), guards that no `.mo` is committed, and smoke-compiles
  each `.po` (via `.github/scripts/compile-translations.sh`, which `build-woo.sh` also uses to
  package the Woo zip). When strings change: refresh the template with
  `wp i18n make-pot . languages/appinio-search.pot --exclude=vendor,tests,build,.github` (run it on
  the full checkout, so the Woo-only files are scanned too: both builds share one template), merge
  it into each `.po` (`msgmerge --update --no-fuzzy-matching`) and translate the new entries.
  No local wp-cli: `docker run --rm -v "$PWD":/app -w /app wordpress:cli wp i18n make-pot …`. For a **local** test build, compile with
  `msgfmt -o languages/<f>.mo languages/<f>.po` (the `.mo` stay untracked — do not commit them).
- **Post-approval runbook** (submitting our locales to the community system — no CI/API path exists
  for this, it is manual): on translate.wordpress.org, open the plugin's translation project →
  "Import Translations" → upload each `.po`; request **PTE** status for the plugin so imports land
  as *Current*; once a locale reaches ≥90% approved, WordPress.org generates and auto-delivers the
  language pack.

## Coding Style

- PHP 8.1+ features: constructor promotion, named arguments, match, readonly
- `declare(strict_types=1)` in every file
- WordPress coding standards for hooks/filters (snake_case function names in callbacks)
- Namespace: `Appinio`
- Brain Monkey for mocking WordPress functions in tests
- Requires: WordPress 6.3+ (block apiVersion 3), WooCommerce 8.0+
