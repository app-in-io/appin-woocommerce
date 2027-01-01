# Changelog

All notable changes to this project will be documented in this file.

Format based on [Keep a Changelog](https://keepachangelog.com/).

## [Unreleased]

### Added

- **Search by the code of a variation and by EAN.** The plugin sends the SKU of each published
  variation and the field "GTIN, UPC, EAN or ISBN" of the product and its variations as `codes`
  (`ProductMapper::resolveCodes()`), at most 500. Before, only the SKU of the product itself was
  sent, so a shopper who typed the code of a size or a colour did not find the product
  (app-in-io/api#571). The GTIN field needs WooCommerce 9.1 or newer.
- **One automatic full sync after this update** (`Sync/CatalogResync.php`). A store that has
  auto-sync on and did a full sync before sends all products once, in the background, at a random
  time within 24 hours. Without it the products would get their codes only when they change. It
  does not run when auto-sync is off, when the owner deleted all products from the search, or
  when the owner starts a full sync first. A new store sends its catalog once, as before. A sync
  that could not send all products is planned again, at most 6 times in a month. A copy of the
  store on another address, or in a folder of it (staging), does not sync by itself: it holds the
  key of the live store. The sync waits 2 seconds after each batch, because the results page uses
  the same key and the same limit per minute, and it does not start with a used-up plan.

### Fixed

- **A new full sync cancels the batches of an old one** (`BulkSync::startBulk()`). It looked for
  batches without an argument, and every batch has its page number. So a sync that was started
  while an old one waited for its next try ran next to it and sent every product twice.

## [1.9.0] - 2026-12-20

### Changed

- **The Dashboard counts every search and leaves bots out.** The analytics now ask the API for
  `sources=all`: Searches, Searches with results, Top searches and Searches with no results count
  the searches in the AI search window and on the store's results page together. The
  click-through rate stays a rate of the window searches (`window_searches`), because only the
  window records clicks; the tile says so ("N of M searches in the AI search window led to a
  product click"), and the rate of a top search divides by its window searches. An API without
  `window_searches` falls back to `searches`. The note under the period reads "Counts searches in
  the AI search window and on your results page. Bots are not counted." and replaces the line
  "Your results page also served N searches". A results-page search now sends the visitor's user
  agent as `X-Visitor-User-Agent` (`Client::searchProducts()`, sanitized, up to 512 characters,
  only for a counted search), so the API can leave crawler searches out. The results page that
  the "Show all results" link of the AI search window opens (`appinio_all`) is no longer sent as
  a results-page search: the window already counted that search, so with `sources=all` it would
  count twice (`SearchResults::isNewSearch()`). Texts in de_DE, de_DE_formal, de_CH, et, nl_NL
  and uk. Needs the API release with `sources=all`; an older API ignores the parameter and the
  header.

## [1.8.0] - 2026-12-18

### Added

- **The plugin tells AppIn when it is activated, deactivated or deleted.** A connected store (a
  saved secret key) sends `POST /v1/plugin/lifecycle {event}` with `activated`, `deactivated` or
  `uninstalled` and the store's `home_url` (`Api\LifecycleSignal`, `Client::pluginLifecycle()`: one attempt, 5 s timeout,
  every error swallowed, so the plugin change never fails). The main file registers the
  activation and deactivation hooks. `uninstall.php` now loads `autoload.php` and reports the
  removal before it deletes the key; the API then revokes the plugin's keys. Saving a key
  (`ConnectionSignal`) also reports `activated`. A network-wide change on multisite reports from
  every blog with a key. A store without a key sends nothing. The API ignores a report whose
  `home_url` is not the store's domain, so deleting the plugin on a staging copy does not revoke
  the live keys. Tests run the main file and `uninstall.php` themselves, each in its own process; the `uninstall.php` test loads the plugin classes only through the plugin's `autoload.php`, as WordPress does. `readme.txt` External
  services item 9 documents the request.

## [1.7.1] - 2026-12-16

### Changed

- **Demo video on the WordPress.org listing.** The Description in `readme.txt` gets the 46-second
  demo (https://www.youtube.com/watch?v=Cih96MxnYpU) on a line of its own, so WordPress.org embeds
  the player. WordPress.org reads the readme of the stable tag, so the video needs a release.
  No code change.

## [1.7.0] - 2026-12-15

### Added

- **"Show all results (N)" shows the number of AI results.** The search window gets the new
  attribute `show-all-count`, so it shows the search total next to the link (AppIn Search widget
  with `total` in the search response). The plugin sets it only when all of these are true:
  - "Show all results" opens the AI results (not "Standard results").
  - WooCommerce does not hide out-of-stock products (`woocommerce_hide_out_of_stock_items`).
    The AI search counts those products, and the results page would list fewer.
  - WPML or Polylang gives the language. Without them the search window filters by the page
    language and the results page by none, so the two can find different products.

  A search on a category page shows no number either (the widget's own rule: the link opens the
  whole store).

## [1.6.3] - 2026-12-15

### Fixed

- **"Show all results" opens the product results page of WooCommerce.** The link of the AI
  search window opened the theme's generic search page. There the products showed as blog
  posts, with a date and an author, and without a price or Add to cart (woo.app-in.io:
  `/search/warm hody for kids/?appinio_all=1`). The link is now a product search
  (`post_type=product`), with plain (`/?s=`) and pretty (`/search/…/`) permalinks. With "AI
  results" the page shows the AI products in the WooCommerce product grid, with its filters
  and its price, popularity and rating sorts (the AI order replaces the date and name sorts).
  When the AI search finds one product, WooCommerce opens that product's page. With
  "Standard results" it is the standard WooCommerce product search. The link no longer lists
  posts or pages. A search from the store's own search field does not change.

### Changed

- **The display name is "AppIn Search" again** (was "Appinio Search"). The brand is AppIn in
  every shipped string: the plugin header and `readme.txt` title, the admin menu and screen, notices,
  error messages, the admin app, the search button block, `README.md`, and the `.pot` and all
  `.po` files (re-keyed; `msgfmt -c` passes). The Woo build (`build-woo.sh`, its CI check and
  `changelog.txt` header) is "AppIn Search" too. Reason: "Appinio" is also another company
  (Appinio GmbH), and AI answers and search engines saw several names for one product. The
  release notes of earlier versions in `readme.txt` keep the name they shipped with. The
  wordpress.org screenshots (`.wordpress-org/`) still show "Appinio Search" and need new
  captures. On translate.wordpress.org the 43 changed strings fall back to English until they
  are translated again.
- **Unchanged:** the slug and text domain `appinio-search`, the namespace `Appinio`, the
  `APPINIO_*` / `appinio_*` prefixes, the `X-Appinio-Distribution` header and every stored
  option. WordPress.org refused only a code prefix starting with "app" (July 2026), not the
  display name, so the code keeps the `Appinio` prefix. Stored settings survive the update.

## [1.6.2] - 2026-12-15

### Added

- **Weekly compatibility check** (`.github/workflows/compat-check.yml`, CI only). Every Monday
  it compares `Tested up to` and `WC tested up to` with the latest WordPress and WooCommerce
  (`.github/scripts/compat-versions.py`). When one is newer, it pushes a branch with the new
  values and a CHANGELOG bullet and opens an issue with the link that opens the pull request.
  It releases nothing. No plugin code changes.
- **Swiss German translation** (`languages/appinio-search-de_CH.po`, "Sie"). It is the
  de_DE_formal text with the replacements of the de_CH team's converter: "ss" for "ß" and «»
  for „“. The de_CH team does not translate by hand: it converts de_DE
  (de-ch.wordpress.org, "de_CH PO Converter Update").

### Fixed

- **The results page keeps the theme's look when the AI search finds what the keywords do
  not.** Jupiter X picks the layout of its search page with a `get_posts()` of the page's term
  (`jupiterx_search_has_result()`). 1.6.0 left such a list to the keyword search, so a typo
  (pedale.ch: `kalo`) showed the AI products in the theme's "no results" layout: full width,
  no sidebar, no "New search", and "Whoops, no result found!". With "Show AI results in the
  search lists of your theme" on, a theme list from `get_posts()` with the page's term now
  also gets the page's AI products. Its search term is cleared, because `posts_search` does
  not run for such a list and its keyword match would stay. A failed AI call, another term or
  a list without products is left as before. The native matches of posts and pages are looked
  up once per page load for each list (Jupiter X runs the same list 4 times). Spec:
  `docs/specs/theme-search-lists.md`, Amendment 1.

- **Translations follow the locale rules.** A check against the glossary and style guide of
  each WordPress translation team found 56 strings to fix:
  - nl_NL (18): "shopper" for shopper, "zoeken" and "AI-zoeken" for search, "verzenden" for
    send, "widget gebieden", and "heeft een antwoord verzonden".
  - de_DE (8) and de_DE_formal (9): a non-breaking space before "%", "und" in place of "&",
    "Individueller CSS-Selektor". In de_DE_formal, the plugin description used "du"; it now
    uses "Sie".
  - et (19): "Sul" in place of the formal "Teil", "AI-otsing", "kirjuta aadressile",
    "moodulialad", "Tühista" for Cancel, and hyphens in "AI-teenusepakkuja", "AI-vastuseid",
    "API-versioon".
  - uk (2): "Хедер" and "Вигляд" (the core name of the Appearance menu), and "товари в
    кошику" for trashed products.

## [1.6.1] - 2026-12-15

### Changed

- **Plans and prices on the WordPress.org listing.** `readme.txt` gets a new short description
  (Free plan, set up inside WordPress), a `= Plans =` block (Free, Pro, the 2-month Pro trial while
  the founding programme is open) and the FAQ "How much does it cost?". The figures follow
  app-in.io/woocommerce and the Terms (§5, §6). No code change.

## [1.6.0] - 2026-12-14

### Fixed

- **AI results also in the search lists that a theme builds itself.** Some themes (Jupiter X)
  search again on the results page with their own `WP_Query` and show that list instead of the
  standard one. The plugin took over only the main query, so these lists showed only products
  with the exact words, and "no results" on a typo (seen on pedale.ch: the API found 9 products
  for `kalo frida`, the page showed none). `SearchResults::takeoverThemeList()` now gives a
  secondary search query with the page's term the page's AI products: product lists only
  `post__in` and the order, other lists merged with the native non-product matches, the post
  types of the theme kept. The term match ignores slashes and HTML entities
  (`get_search_query()` escapes the term). The AI products are kept in memory for the page load
  (a failed call too), so the API is called and counted once; a theme list reuses the page's
  term and category. Left alone: a list from `get_posts()` (filters suppressed, so the keyword
  match would stay and cut the AI products down) and a list without products. A merged theme
  list looks up the posts with its own post types and size. The plugin's own native lookup
  carries the query var `appinio_native_lookup` and is never taken over. Spec:
  `docs/specs/theme-search-lists.md`.

### Added

- **Setting "Show AI results in the search lists of your theme"** (`appinio_theme_lists`, on by
  default) in the card "Search results" of the Widget tab, with an explanation in plain words for
  store owners. Off → the theme's own search lists keep the standard search, as before.
  `uninstall.php` deletes it. Translated in all locales.
- **`Author URI: https://app-in.io`** in the plugin header, so the author name "appinio" on the
  Plugins screen is a link (WordPress links it only when both `Author` and `Author URI` are set).

## [1.5.0] - 2026-12-14

### Added

- **Dashboard tab with the search analytics.** The tabs are now Dashboard, Sync settings,
  Widget and Plan & account (`?tab=dashboard`; the old name `analytics`, an unknown or no tab
  opens the Dashboard; the wizard ends on it). The Dashboard shows the search analytics of the
  AI search window for the last 7, 30 or 90 days (30 by default). First the dates of the period,
  what counts (a search the visitor replaced within 2 seconds by typing on or clearing the field
  does not count: the widget marks it, widget branch `feature/plugin-search-analytics`) and the
  searches of the store's results page, which the figures leave out (no clicks are tracked
  there; `_n()`). Then the good news first: three key figures (searches with the change against
  the period of the same length before, up in green, down in grey, or why there is no
  comparison; the click-through rate with the count of searches with a product click under it
  and its value in the period before; the share of searches with results with its count). Then
  the 20 top searches: searches, click-through rate (the share of the searches of the query
  with a click, the same rule as the key figure), "Found by AI search" (the count of the
  store's results page for the query, "100+" at its limit; without one, the most products one
  window search showed, "6+" at the window limit of 6, with the tooltip "At least 6") and
  "Found by WooCommerce search" (the products the standard WooCommerce search of the store
  finds for the same words: `Analytics\StandardSearch`, a secondary `WP_Query` with the
  WooCommerce visibility rules and `orderby none`, kept in a transient for an hour, null and a
  dash when the search fails; added per top query by `Rest\AnalyticsController` as
  `standard_results`). The AI count is bold when the WooCommerce count is 0. Then two plain
  reports, each shown only when it has rows: the searches with no results and the searches
  without a click. Numbers are right-aligned, the tables scroll on a narrow screen, the query
  is a row header, and the block keeps its height while a period loads. Under the analytics,
  the product sync (products in the AI search, published products, the last full sync,
  automatic sync on or off, "Sync all products" and a link to the sync settings) and the usage
  of the period (the plan and the search allowance; the AI tokens stay on the Plan & account
  tab) sit side by side. A failed period change shows the error without the numbers of the
  previous period.
  The REST route `GET appinio/v1/analytics?days=` (`Rest\AnalyticsController`,
  `manage_woocommerce`) calls `GET /v1/plugin/search-analytics`
  (`Api\Client::pluginSearchAnalytics()`, 10 s, one attempt) on every visit and period change.
  A period the API does not offer becomes 30 days. A 2xx answer without an integer `searches`
  is an error (`appinio_unreadable`), not an empty period. The queries are visitor input: the
  app renders them as text only. `readme.txt` (External services, items 4 and 8) now names the
  search ids, the click reports and the results-page source. Needs the API with
  `GET /v1/plugin/search-analytics` (API branch `feature/plugin-search-analytics`). Tests:
  `tests/Rest/AnalyticsControllerTest.php`, `tests/Analytics/StandardSearchTest.php`,
  `tests/Frontend/SearchResultsTest.php`, `admin/src/logic/analytics.test.js`,
  `admin/src/logic/view.test.js`, `tests/e2e/admin.spec.js`.
- **The results page marks its new searches.** A new search on the results-page takeover
  (page 1, no sort, no filter, no category: `SearchResults::isNewSearch()`) sends
  `X-Search-Source: results_page` (`Api\Client::searchProducts()`, new `$countAsSearch`
  argument), so the API counts it apart. A later page, a sort, a filter or a category run the
  same search again and send no header. Needs the API with the `search_logs.source` column (API
  branch `feature/plugin-search-analytics`).
- **Translations.** The Dashboard strings in de_DE, de_DE_formal, nl_NL, uk and et were
  reviewed: number-safe sentences, one term per concept (uk «ШІ-пошук», «тариф»; nl
  "zoekterm", "klant", "doorklikratio"; de "Suchbegriff", "Suchergebnisseite"; et
  "otsingutulemuste leht", "AI-tokenid"), no calques.

### Changed

- **The R2 upload in `release.yml` reads its endpoint from the `R2_ENDPOINT` secret.** The
  workflow built it as `https://<R2_ACCOUNT_ID>.r2.cloudflarestorage.com`, which cannot reach a
  bucket in the EU jurisdiction (`<id>.eu.r2.cloudflarestorage.com`). The CDN bucket moves to an
  EU bucket in another Cloudflare account. Set the `R2_ENDPOINT` secret before the next release;
  `R2_ACCOUNT_ID` is no longer read. No plugin code changes.

## [1.4.0] - 2026-12-13

### Added

- **Colours of the AI search window.** The Widget tab (card "Search window look") has three new
  colour fields: accent, background and text (`appinio_widget_accent_color`,
  `appinio_widget_background_color`, `appinio_widget_text_color`). The store owner matches the
  search window to the brand without CSS. `Frontend\SearchWidget::enqueueStyle()` prints one
  inline rule on `semantic-search`. An own accent or background also gives the soft background and
  the border of the product under the pointer; an own background or text colour also gives the
  lines, placeholders, secondary text and the error box (`color-mix()` with the current surface,
  so the light and the dark theme both work). The colours apply to both themes: a picked colour is
  stored even when it equals the default of the current theme, only "Clear" goes back to the
  default. The admin preview shows them live. Translated in all locales.
- **Product Bundles support.** Stores with the WooCommerce.com extension Product Bundles get
  their bundles in the AI search with the right price and stock:
  - "Sync all products" sends products of type `bundle` when the extension is active.
  - A bundle sends the bundle price, not only its base price (often 0): `price` and
    `price_min` are the cheapest configuration, `price_max` the dearest
    (`get_bundle_price()`). An item without a max quantity leaves `price_max` out.
  - A bundle sends its products as `children` (only items visible on the bundle page, each
    product once) and names them in the indexed text ("Bundle contents: …"), so a search
    finds a bundle by what it holds.
  - A bundle is synced again when the extension changes its stock, and when a product
    inside it is saved, moved to the trash or deleted. A sync of a bundle does not queue
    the same bundle again.

### Changed

- **The look settings on the Widget tab are two cards.** The card "Look" was one long list of
  colours: a store owner could not see where the search window settings end and the button
  settings start. Now the card "Search window look" holds the theme and the window colours, and
  the card "AI search button look" holds the label, colours and icon of the button. The order
  follows the preview. The help text of "Widget theme" now says that the theme changes only the
  search window, not the AI search button. No option key changed; saved values stay. Translated
  in all locales.

### Fixed

- **A colour field with no stored colour no longer reads "Custom".** The five colour fields on the
  Widget tab (accent, background and text of the search window, colour and text colour of the
  button) passed the default colour to the colour picker when no colour was stored. The field
  then read "Custom #37B7FF" after "Clear", and a store owner thought that a colour was set. Now
  an empty field gets no value: the colour picker shows its own empty state ("No color
  selected") and "Clear" is off. A line below the field names the default that applies ("No
  colour set. The default applies: #1E293B."; with the theme "Auto", "The theme colour
  applies." when the light and the dark default differ). Storage did not change. Translated in
  all locales.
- **The AI results page no longer shows "0 results" for a slow search.** The results page
  waited 5 s for the AI search. A search for 100 products took 10–17 s, so the page fell back
  to the native WordPress search, which found nothing. The page now waits up to 20 s (one
  attempt). A failed search still falls back to the native search.
- **A search from a pretty search URL (`/search/<term>/`) sends the plain term.** WordPress
  fills `s` from the path still url-encoded and decodes it only later. The plugin sent
  `Damen%20geschlossene%20Schuhe` to the AI search. It now decodes the term by the same rule
  as WordPress. A `/?s=` term is not decoded twice.

## [1.3.2] - 2026-12-12

### Added

- **German formal translation** (`languages/appinio-search-de_DE_formal.po`, "Sie"). It is the
  previous German text, which used "Sie". WordPress keeps formal German in its own locale,
  `de_DE_formal`.

### Changed

- **Translations follow the glossary of each WordPress translation team.** The Dutch team
  rejected 115 Dutch strings for glossary terms.
  - nl: informal "je" everywhere (no "u"/"uw"). AI search is "AI-zoeken", the button
    "Knop voor AI-zoeken". support → ondersteuning, pictogram → icoon, tabblad → tab,
    opzeggen → annuleren, verplicht → vereist, versturen → verzenden. The 5 strings the team
    edited on translate.wordpress.org are taken over.
  - de: informal "du", as the German team requires for `de_DE`. Blockeditor. The default
    button label is "KI-Suche".
  - et: informal "sina" everywhere (half the file used "teie"). invalid → kehtetu,
    click → klikkima.
  - uk: AI → ШІ, акаунт → обліковий запис, шорткод → короткий код, клацання → натискання.
- All five locales are imported to translate.wordpress.org (stable) as suggestions.

## [1.3.1] - 2026-12-11

### Changed

- **wordpress.org page matches 1.3.0.** `readme.txt`: the description, At a glance, Features,
  Requirements, Installation and two FAQ answers now describe the admin app (setup wizard; Sync,
  Widget and Plan & account tabs; usage notices; billing; own AI provider key) and the AI results
  page. Registration happens in the plugin, so the text no longer sends merchants to app-in.io or
  my.app-in.io to sign up or find keys. UI names follow the app ("Sync all products", "Enter the
  key"). The unverifiable "bge-m3 embeddings" claim is removed.
- **New screenshots** (`.wordpress-org/screenshot-1…5.png`, real captures): search window, setup
  wizard, Sync tab, Widget tab, Plan & account tab. The old screenshots showed the settings page
  that 1.3.0 replaced.
- **Connect form, "Enter the key"**: the hint no longer sends merchants to the Appinio
  dashboard (Sites > API Keys). It now says to paste the secret key that Appinio support gave
  them, which matches the link that opens this path. Registration and keys live in the plugin.
  The template and the de, en_US, et, nl and uk translations are updated.

## [1.3.0] - 2026-12-10

Spec: `docs/superpowers/specs/2026-12-09-woo-plugin-self-serve-admin-design.md` in the API repo.
Needs API v1.50.0 or later (`/v1/plugin/*` routes, the `activating` plan status and the
`reconnect` flag of `/v1/register/request-otp`).

### Added

- **Admin app** (WooCommerce → Appinio Search), built with `@wordpress/components` and
  `@wordpress/scripts` (`admin/src` → `admin/build`). It replaces the server-rendered
  settings page. The layout follows WooCommerce's own settings pages (Settings → Site
  visibility): sections on the page background, stacked fields 400 px wide, "Save changes" at
  the end. The page is connected to the WooCommerce header bar (`wc_admin_connect_page()`).
  Each tab groups its options in cards (as on WooCommerce → Settings → Payments). Tab order:
  Sync, Widget, Plan & account. The plan card says what to do next and what happens at the
  limit; usage shows a percent and what counts; a past trial or reset date is never shown;
  "Save AI provider" shows only after a change. Written for a merchant without technical
  knowledge: technical options sit behind folds.
  - **Status line** above the tabs: one sentence says whether the AI search works, with one
    action when it does not ("Sync all products", "Check again", "Write to support") and
    "Open your store" when it does. It reports products missing from the search and old
    products the search still holds, with the cause: "Sync products automatically" is off
    (button: turn it on and sync), no sync removed them yet (button: sync), or the store no
    longer has them (Appinio support removes those).
  - **"Sync all products" also removes products that are not published**: after it sends
    the published products, it removes from the search every product the plugin sent
    earlier that is now a draft, pending, private, scheduled or in the trash. This repairs
    the search after a time with "Sync products automatically" off. `GET appinio/v1/status`
    adds `auto_sync` and `cleaned`.
  - **Payment in progress**: Stripe Checkout returns with `appinio_return=checkout` (cancel:
    `appinio_return=cancelled`). While the API reports the plan as `activating`, the plan
    card says the payment is received, hides the billing buttons and reads the account
    again every 5 s for up to 2 minutes; then it says the plan is active, or asks to reload
    later or write to support. A cancelled checkout says that nothing was charged.
  - **Recommended AI model**: choosing an AI provider fills in the model Appinio recommends
    for it (`default_models` of `GET /v1/plugin/llm`). A model left at the recommendation is
    saved as empty, so the store follows the recommendation when it changes.
  - **Setup wizard** while the store has no key, or until the first run is finished:
    connect (email code, or paste the secret key) → first sync with a progress bar → widget
    theme and search field → Finish.
  - **Reconnect**: the code request always sends `reconnect: true`. For a store that is
    already registered, only the account email gets a code; the store gets a new key pair
    and goes straight to the tabs (index, plan and settings stay). The screen never says
    which email address owns the store.
  - **Tabs for a connected store**: *Sync* (sync all, auto-sync; the counts under
    "Details"; "Remove all products" with a confirm under "Advanced"),
    *Plan & account* (plan, status, usage bars and reset date, billing actions; AI provider,
    account, keys, "Issue new keys" and "Disconnect store" under "Advanced") and *Widget*.
    Every setting says what it does and when to change it.
  - **The Widget tab follows the owner's decisions, for a store owner who does not know the
    code.** Behaviour first, look last. Cards in order:
    1. "How visitors open the AI search": one choice. "Search field and AI search button"
       (the default: a click in the store's search field opens the AI search) or "Only the
       AI search button" (the store keeps its standard search; option `appinio_field_opens`,
       sent to the widget as `input-binding="off"`, widget v0.15.0+). With the field, the
       fold "The AI search does not open?" first suggests the button, then a CSS selector.
       With only the button, a warning says that the button is needed, with a link to card 3.
    2. "Search results": two separate choices, each AI results or standard results. After a
       search from the search field (Enter; the existing `appinio_results_page`) and after
       "Show all results" in the AI search window (new `appinio_show_all`; the link carries
       `appinio_all=1`, and the results page uses that choice for it).
    3. "Add the AI search button": the block editor, the header of a block theme and the
       shortcode with a "Copy" button. The two styles and the shortcode options
       `variant="icon"` and `label` are in a fold.
    4. "Look": the theme of the search window, then the label, colours and icon of the
       AI search button. Button and text colour stand side by side, with a short swatch.
    The right column stays in view while the owner scrolls: "How the search works now" (a
    plain list of what visitors get with the values on the tab) and the preview (the search
    window in the chosen theme, the button in both styles). The save bar sticks to the bottom
    of the screen and says "You have unsaved changes." when a value differs from the saved
    one. The wizard's last step shows the same choice of how visitors open the AI search,
    and says that the button can be added later. The block's "Style" setting explains
    "Icon only".
  - **Payment in the wordpress.org build through Stripe**: "Upgrade" opens Stripe Checkout,
    "Manage payment and invoices" and "Cancel subscription" open the Stripe customer portal.
    The plugin follows only `https://checkout.stripe.com` and `https://billing.stripe.com`.
    The API decides which actions show (`actions`). The Woo build keeps WooCommerce.com
    billing only.
  - **AI provider (own key)**: the plan AI, or OpenAI, Azure OpenAI, Anthropic, Gemini or
    Mistral with the store's own key. The key is write-only; the screen shows its last four
    characters. The API checks a new key before it saves it.
- **REST routes** `appinio/v1/*` for the app (capability `manage_woocommerce`):
  `connect/request-otp|verify|reset|key`, `disconnect`, `status`, `sync`, `sync/delete-all`,
  `account`, `billing`, `billing/checkout|portal|cancel`, `settings`, `onboarding/complete`,
  `llm` (GET, PUT).
- **Quota notices**: at 80% and 100% of the request or AI token allowance, an admin notice on
  WooCommerce screens and the Appinio Search screen. It reads only the cached account (1 hour),
  so it adds no API call to an admin page.
- `Api\Client`: `pluginAccount()`, `pluginDisconnect()`, `pluginLlm()`, `updatePluginLlm()`,
  `pluginCheckout()`, `pluginPortal()`; an optional key in the constructor (to check a pasted
  key before it is saved); `requestOtp(..., reconnect: true)`.
- Option `appinio_onboarding_pending` (set only for a newly created store or a pasted key;
  removed on Finish) and transient `appinio_account`. `uninstall.php` removes both.
- The Woo build bundles JSON translations of the admin app
  (`.github/scripts/make-json-translations.py`).
- CI job `admin-app`: lint, build, `git diff --exit-code admin/build`, no
  `react-jsx-runtime` dependency, unit tests (Vitest through `wp-scripts test-unit-js`).

### Changed

- `readme.txt` names the current tabs, folds and buttons (**Plan & account**, **Advanced**,
  **Remove all products**, **Upgrade to Pro**).
- **The zips ship the built admin app, not its sources.** `admin/build` is not in git: every
  release path (`release.yml`, `deploy-wordpress-org.yml`, the Woo build) runs
  `.github/scripts/build-admin.sh` (`npm ci && npm run build` and checks) and packs
  `admin/build`. `admin/src` and the JS toolchain (`package.json`, `package-lock.json`,
  `babel.config.js`, `eslint.config.cjs`) are left out of every zip. `readme.txt` links to the
  public repository for the source and the build command (WordPress.org guideline 4). CI checks
  that no zip contains them.
- The admin app uses the classic JSX runtime (`babel.config.js`), so the build needs no
  `react-jsx-runtime` script (WordPress 6.6+). The plugin keeps WordPress 6.3+.
- Bulk sync and bulk delete start through the REST routes (`BulkSync::start()`); the
  `admin-post.php` handlers and the Heartbeat status are gone.
- `Edition::billing()` returns the billing upstream (`Billing\StripeBilling` or
  `Admin\WooBilling`); `WooBilling` returns data and renders no HTML.
- **`Tested up to` bumped to WordPress 7.2.** WordPress 7.2 is out, and Plugin Check fails
  `outdated_tested_upto_header` on 7.1. Plugin Check runs the plugin on 7.2 in CI. No code changes.
- **Dev dependency:** `szepeviktor/phpstan-wordpress` 2.0.3 → 2.0.5 (#48).
- **Dev dependency:** `phpstan/phpstan` 2.2.5 → 2.4.0 (#49).
- **Dev dependency:** `php-stubs/woocommerce-stubs` 10.9.2 → 11.3.1 (#51).
- **Dev tools pinned to PHP 8.2.** `composer.json` sets `config.platform.php` to `8.2.0`, the
  lowest PHP in the CI matrix. Composer and Dependabot no longer pick dev tools that need PHP 8.3+
  (PHPUnit 12+, Pint 1.31+). The plugin itself still runs on PHP 8.1 (`Requires PHP: 8.1`).
- **Dependabot groups updates.** One PR per ecosystem (Composer, GitHub Actions) with all
  minor and patch updates. Major upgrades are not offered; each one is a manual migration in its
  own PR. Same setup as the API repo.

### Removed

- The server-rendered settings page, the registration form (`Admin\Registration`) and the
  "AI Search Button" settings section (`Admin\ButtonSettings`, `assets/js/button-settings.js`).
  Their settings live on in the Widget tab (`Settings\WidgetSettings`) with the same options.

## [1.2.0] - 2026-12-07

Spec: `knowledge/specs/2026-11-27-woo-marketplace-design.md` in the API repo (app-in-io/api#467).
Needs the API's `/v1/woo/*` endpoints (same feature, API branch `feature/woo-marketplace`).

### Added

- **WooCommerce Marketplace build (`appinio-search-woo.zip`).** One codebase, two editions
  (`src/Edition/`): `wporg` (unchanged) and `woo`. The main file boots `wporg`;
  `.github/scripts/build-woo.sh` writes `woo` into the Woo zip. The Woo edition sends
  `X-Appinio-Distribution: woo-marketplace` on every API request, signals
  `POST /v1/woo/connected` instead of `/v1/plugin/connected`, and shows no link to the
  Appinio dashboard. The filter `appinio_search_edition` switches the edition in a dev
  checkout; the wordpress.org zip does not contain the Woo edition, so it cannot switch.
- **Billing panel in the Woo edition** (`Admin\WooBilling`): the plan, a running trial
  ("Trial ends <date>"), the WooCommerce.com subscription (next payment, payment retry, end of
  a canceled term), "Upgrade to Pro" ($49 a month, billed by WooCommerce.com; no price line
  when the API sends none) and "Cancel subscription". Upgrade asks the API for a
  woocommerce.com payment page, allows only that checked host as a redirect target for that
  one request, and redirects only to `https://woocommerce.com` or a subdomain. The button
  locks after the first click, so a double click cannot start two purchases. Back from the
  payment page, the panel re-reads the contract (20 s timeout; 8 s otherwise) and says
  "Payment pending" until it has an outcome. While the payment is pending, the panel hides
  "Upgrade to Pro": a second purchase would make the API cancel the pending one. The open
  checkout expires after 15 minutes, so an abandoned checkout does not hide the button for
  long. A 409 `contract_live` says that Pro is already active or a purchase is in progress
  (the API also sends it while it holds the purchase lock). The open checkout and the one-time notices live
  in per-user transients, not in the URL, so a reload or a settings save repeats neither. A
  refusal without an API code says "contact support"; only a network error, 429 or 5xx says
  "try again".
- `Api\Client`: `wooBilling()`, `wooSubscribe()`, `wooCancel()`. Subscribe waits 50 s and cancel
  35 s, one attempt each: the API may make up to three (subscribe) or two (cancel)
  WooCommerce.com calls of up to 15 s each, and a retry would repeat the purchase.
- The Woo zip (`build-woo.sh`), for WooCommerce.com submission:
  - plugin name `Appinio Search` (WooCommerce trademark rules forbid "WooCommerce" in a product
    name; the wordpress.org name is unchanged), `Tested up to`, and
    `Update URI: https://woocommerce.com/`, so wordpress.org never offers its release as an
    update over the Woo build. The header is edited with `awk` and each line is checked;
  - compiled `.mo` files, which the Woo edition loads (WooCommerce.com serves no language packs);
  - a short `readme.txt` without dashboard links (QIT Validation needs one) and a
    `changelog.txt` generated from this file: releases from 1.2.0 on, one WooCommerce.com change
    type per line, markdown removed. The build fails when its top version differs from the
    header `Version`.
- `release.yml` attaches the Woo zip to the GitHub Release (not to R2, not to wordpress.org),
  after the R2 upload, so a failed Woo build never holds back the wordpress.org zip. Pre-releases
  skip the Woo build.
- Release gate: `release.yml` and `deploy-wordpress-org.yml` stop before anything ships when
  `CHANGELOG.md` has no released section for the tag's version.
- CI: `composer lint:security` (PHPCS with WordPress.Security + WordPress.DB, the set the
  WooCommerce.com QIT security test runs, and PHPCompatibilityWP for PHP 8.1+); a job that builds
  and checks the Woo zip; `.github/scripts/smoke-wporg.php`, which loads the wordpress.org
  `git archive` tree with the plugin's autoloader and checks that it never needs a Woo-only
  class. New dev dependencies: `wp-coding-standards/wpcs`,
  `phpcompatibility/phpcompatibility-wp`, `dealerdirect/phpcodesniffer-composer-installer`.
- Translations (de_DE, en_US, et, nl_NL, uk) of the billing panel, the Woo registration intro and
  the two "Registering above fills it in for you." field descriptions; `languages/appinio-search.pot`
  regenerated.

### Changed

- Both builds declare compatibility with the block-based Cart and Checkout
  (`cart_checkout_blocks`). The plugin never touches the cart or the checkout.
- `Plugin::boot()` takes the edition name; `Plugin::edition()` returns the running edition.

### Fixed

- README: the local API URL override is the `appinio_api_url` filter (the removed
  `APPINIO_API_URL` constant was still documented); namespace is `Appinio`.

## [1.1.0] - 2026-11-24

Spec: `knowledge/specs/2026-11-24-search-button-wordpress-design.md` in the API repo.
Needs search widget v0.14.0 (released 2026-11-24) for the text colour and the icon.

### Added

- **AI search button: the block `appinio-search/search-button` and the shortcode
  `[appinio_search_button]`.** Both render `<semantic-search-button>` from `search.js`
  (widget v0.13.0+). A click dispatches `appin-search:open`, and the `<semantic-search>`
  modal opens. The shortcode takes `label` and `variant` (`icon-text` or `icon`; any other
  value is dropped). The block has the same two attributes. It is a dynamic block: PHP
  renders it (`SearchButton::renderBlock()`), inside the block wrapper, and it saves no
  markup. Its editor script `blocks/search-button/index.js` is plain JS on the `wp.*`
  globals, with no build step. The editor shows a static preview with the admin settings,
  and a notice when the public key is not set. Without a public key, the block and the
  shortcode render nothing, because `search.js` is not loaded then.
- **Settings section "AI Search Button"** (`Admin\ButtonSettings`), on the same settings
  page and in the same option group:
  - `appinio_button_label`: text on every button that has no own label. Empty → no
    `label` attribute, so the widget shows "AI search" in the visitor's language.
    Translatable: Polylang through `pll_register_string()` + `pll__()`, WPML through the
    new `wpml-config.xml` `<admin-texts>`. `TranslatableOptionsTest` checks that both list
    the same options (the appin-chat pattern).
  - `appinio_button_color` and `appinio_button_text_color`: WordPress colour pickers,
    clearable, `sanitize_hex_color`. When set, the front end prints one inline rule
    `semantic-search-button{--appin-primary:…;--appin-on-primary:…}`. Only the button
    changes; the search modal keeps its colours. `--appin-on-primary` needs widget v0.14.0.
  - `appinio_button_icon`: an image attachment ID from the media library. The button gets
    `<img slot="icon" …>`, which replaces the sparkle (widget v0.14.0; an older widget
    ignores the slot). A deleted attachment falls back to the sparkle.
- `readme.txt` FAQ: the button, its settings, `::part(button)` for theme CSS, and the
  `appin-search:open` event for theme code.

### Changed

- **`Requires at least` is now WordPress 6.3** (was 6.0). The block uses `apiVersion` 3,
  which came in WordPress 6.3. `apiVersion` 2 would give a console warning from WordPress
  6.9, whose `block.json` schema allows only 3.
- `SearchWidget::searchKey()` is now public and static (was the private `getSearchKey()`),
  so the button uses the same public-key check as the widget.
- `languages/appinio-search.pot` is regenerated with `wp i18n make-pot` (103 strings; the old
  template had 31 and missed strings added since July). The 5 `.po` files are merged with
  it. The new button strings are translated (de_DE, en_US, et, nl_NL, uk); the 48 older
  strings that the catalogues never had stay untranslated.
- `uninstall.php` deletes the four new options.

### Fixed

- **A Shop Manager can now save the settings.** The page is shown to `manage_woocommerce`,
  but `options.php` saves the `appinio_search` option group only for the capability that the
  filter `option_page_capability_appinio_search` returns, `manage_options` by default. A
  Shop Manager has `manage_woocommerce` and not `manage_options`, so they saw the form and
  got "Sorry, you are not allowed to manage options for this site" on save. `SettingsPage`
  now adds that filter. The menu, the page check and the filter use one constant
  (`SettingsPage::CAPABILITY`). Found in the 1.1.0 code review; the bug is older.

## [1.0.0] - 2026-11-11

### Changed

- **First stable release: the plugin leaves the public beta.** `readme.txt` drops the "Public beta"
  notice and keeps the link for bug reports and ideas.

### Added

- **The plugin now sends the site language to the API
  ([app-in-io/api#424](https://github.com/app-in-io/api/issues/424)).** Every API request carries the
  header `X-Site-Language` with the primary subtag of the store's default language: `nl_BE` → `nl`,
  `de_DE_formal` → `de`. With Polylang or WPML active, the value is that plugin's default language,
  because both can filter the WordPress locale to the language of the current request. Otherwise it
  is the WordPress Site Language (`get_locale()`). The plugin leaves the header out when the value
  is empty or invalid. The API stores it once as the site's default language, only when that is
  empty, and an admin can correct it there. Before this, the API guessed the language of each
  product on a single-language store. On code-like titles (for example `BR0003`) that guess is
  noise: a Dutch store got 1 660 products tagged `de`. New public `LanguageResolver::siteLanguage()`.
  Product `lang` still comes only from Polylang or WPML.
- `readme.txt` "External services" now lists the product language and the site language.

## [0.9.2] - 2026-11-09

### Changed

- **`Tested up to` bumped to WordPress 7.1.** WordPress 7.1 is out, and Plugin Check fails
  `outdated_tested_upto_header` on 7.0. With an outdated value the plugin does not show up in
  wordpress.org searches. Plugin Check runs the plugin on 7.1 in CI. No code changes.

## [0.9.1] - 2026-08-03

### Added

- **The plugin announces its connection on key save — founding-trial claim.** When the merchant
  saves (or first sets) their API key, the plugin calls `POST /v1/plugin/connected` (secret-key
  authed, `X-Platform: woocommerce`, carrying `home_url` + WP/WooCommerce versions). This lets an
  account created on the Appinio website — signed in with Google/Microsoft and sitting on Free —
  claim the founding free-trial once the store is wired up. New `Api\ConnectionSignal` hooks
  WordPress's `add_option_/update_option_appinio_api_key` actions; the call is best-effort and never
  blocks saving the key. New `Api\Client::pluginConnected()`.
- **WordPress.org SVN deploy is live.** The plugin was approved on the directory and the SVN repo
  now exists, so `deploy-wordpress-org.yml` gains the `release: [published]` trigger it was written
  to wait for — a published GitHub Release now fans out to both wordpress.org (SVN) and the zip
  (GitHub Releases + R2 CDN), the same dual path `appin-chat` has run since 2026-07-17. The manual
  dispatch trigger stays, and gains a `dry_run` input that builds `trunk/` and diffs it against SVN
  without committing.

### Fixed

- **Deploy could publish a branch name as the version.** The tag guard's regex was unanchored at the
  end, so a dispatch from a ref like `1.2.3-wip` passed and got sed'd into `Version:` and
  `Stable tag:`. Anchored at both ends.
- **Deploy patched a different line than the release build.** The version sed matched a bare
  `Version:` while `release.yml` matches `\* Version:`; the two build paths could drift onto
  different header fields. Both now use the same anchor.
- **`dry-run` passed as an empty string on real releases.** The `release` event carries no inputs, so
  an unguarded `inputs.dry_run` reaches 10up's `deploy.sh` as `''` and expands to `if ; then` — a
  bash syntax error on every release. Guarded with `|| false`.
- Docs corrected where enabling the second trigger made them false: `CLAUDE.md`'s CI section
  described the release path as a single tag-push workflow, and `.gitignore` claimed `.mo` files are
  compiled "during release/deploy packaging" — no such step exists in either workflow.

### Notes

- **Never re-cut a published tag; bump the patch.** `deploy.sh` early-exits **0** when `tags/$VERSION`
  already exists in SVN, and that check precedes the trunk rsync — so re-tagging a shipped version
  leaves wordpress.org on the old bits while `release.yml` replaces the R2 zip, with a green run and
  no signal. Documented in `CLAUDE.md`.

## [0.9.0] - 2026-07-19 (re-cut)

> The `v0.9.0` tag was **re-cut again on 2026-07-19** to carry the WordPress.org review response
> (review `R appinio-search/appinio/18Jul26/T2 19Jul26/4.1`) into the tag — the release zip is
> built from the tag ref (#40). The reviewer's sole remaining issue was **bundled translation
> files**: the directory generates and delivers translations via translate.wordpress.org, so a
> hosted plugin must not ship its own. Both build paths drop the compile-and-bundle step, so the
> zip now carries only the `.pot` template. This **supersedes the 2026-07-18 re-cut's decision**
> to keep shipping `.mo` as a fallback. Details under **Changed** / **Removed**.
>
> The `v0.9.0` tag was **re-cut again on 2026-07-18** to carry the WordPress.org pre-review
> response (review `AUTOPREREVIEW …/18Jul26/T1`) into the tag — the release zip is built from the
> tag ref (#39). Two changes: the `Requires Plugins: woocommerce` header (WordPress checks
> WooCommerce is active before activation), and compiled translations (`languages/*.mo`) become
> build artifacts — no longer committed, compiled from `.po` during packaging so the bundled
> fallback can't drift from source. The shipped zip's `.mo` are byte-identical to the previously
> committed ones. Details under **Changed** / **Removed**. The remaining pre-review item (short
> slug `appinio-search`) is handled at upload, not in code.
>
> The `v0.9.0` tag was **re-cut again on 2026-07-17** to carry a pre-submission rebrand into the
> tag itself. The sibling **appin-chat** plugin was pended by the WordPress.org directory three
> times over "generic prefix": their tooling splits CamelCase on capitals, so `AppInIo` reads as
> `app_in_io`, whose first fragment is the flagged common word `app`. Before submitting this plugin
> we move onto a single unsplittable prefix — the PHP namespace `AppInIo` → `Appinio` (root segment
> only) and the display name "AppIn Search" → "Appinio Search" — mirroring appin-chat's fix. The
> slug and text domain (`appinio-search`) and every `appinio_*` option/hook were already compliant
> and are unchanged, so stored settings survive the upgrade untouched. Details under **Changed**.
>
> The `v0.9.0` tag was **re-cut again on 2026-07-14** to carry WordPress.org submission-readiness
> work into the tag itself — the WordPress.org SVN deploy is dispatched from a tag ref, so work
> living only on `main` would not reach it. This re-cut adds Plugin Check to CI (which immediately
> found 3 real errors, fixed below) and replaces both directory screenshots, which had gone stale.
>
> The `v0.9.0` tag was **re-cut again on 2026-07-13** to carry the `.distignore` fix below into the
> tag itself — the WordPress.org SVN deploy is dispatched from a tag ref, so a fix that only exists
> on `main` would not reach it. The distributed zip is byte-for-byte unaffected (it is built with
> `git archive`, which never contained `.git`); this re-cut exists solely so that the first SVN
> deploy cannot leak the repository.
>
> The `v0.9.0` tag was previously **re-cut on 2026-07-12** over the original 2026-07-07 release: the beta had
> not been distributed beyond the demo store, so the version number was reused rather than burned.
> Everything below shipped under the same `0.9.0`. **Breaking for anyone running the 2026-07-07
> build:** the WordPress.org review required a vendor prefix, so the plugin file, namespace, options
> and hooks were renamed (`appin-search.php` → `appinio-search.php`, `AppIn\WooCommerce` → `AppInIo`,
> `appinio_*` options/hooks) with no back-compat shim — WordPress sees a different plugin, and the
> old build's settings (API key, public key, widget config) are not carried over. Reinstall and
> re-enter the keys.

### Changed
- **Translations are no longer bundled in the distributed plugin** (#40). WordPress.org delivers
  them as language packs from translate.wordpress.org and the directory review rejects shipping
  `.po`/`.mo` in the zip, so both the `release.yml` zip and the `deploy-wordpress-org.yml` SVN
  deploy dropped their compile-and-bundle step and now carry only the `.pot` template.
  `.github/scripts/compile-translations.sh` is kept for the CI i18n smoke-test only.
- ~~**Compiled translations (`languages/*.mo`) are now build artifacts** (#39)~~ — **superseded by
  #40 above**: `.mo` are no longer bundled at all. The `.mo`-are-not-committed part still holds;
  the "shipped as a fallback" part does not. Original entry, for the record:
- **Compiled translations (`languages/*.mo`) are now build artifacts** (#39), no longer committed
  to the repo. They are compiled from the `.po` sources during packaging — in the GitHub release
  zip (`release.yml`) and the WordPress.org SVN deploy (`deploy-wordpress-org.yml`), via the shared
  `.github/scripts/compile-translations.sh` (`msgfmt -c` + `nullglob` guard) — so the shipped
  bundles are always in sync with source and can't drift. `.po` + `.pot` remain committed as source.
  Bundled `.mo` still ship as a fallback; community locales arrive via translate.wordpress.org
  language packs, which take priority over bundled files since WP 4.6.

### Removed
- **Compiled `.mo` from every distribution channel** (#40) — GitHub Release zip, R2 CDN zip and
  WP.org SVN. `/languages/*.mo` added to `.gitattributes` (`export-ignore`) and `.distignore` as a
  guard. Trade-off: direct installs from the R2 CDN zip get English until a translation is supplied
  — WordPress.org language packs auto-deliver only to installs from the directory.
- **`languages/*.mo` from version control** (#39) — no longer committed (they are also no longer
  packaged; see #40 above).

### Fixed
- **Unescaped exception message (3 × Plugin Check ERROR).** `ProductSync::handleFailure()` threw
  `RuntimeException` with `$action` / `$productId` / `$status` interpolated. WPCS treats an
  exception message as output (`WordPress.Security.EscapeOutput.ExceptionNotEscaped`); the message
  in fact goes to Action Scheduler's log, not to a browser, but Plugin Check reports it as an
  ERROR and it would have stalled the review. Now wrapped in `esc_html()`.
- **`$_POST` read without `wp_unslash()` in the registration flow.** `appinio_reg_consent` was
  compared raw, and `appinio_reg_code` was regex-stripped without unslashing first — while the
  email and name fields three lines away were doing it correctly. Both now go through
  `sanitize_text_field(wp_unslash(...))`.
- **Plugin name mismatch.** The `readme.txt` title (keyword-rich, deliberate) and the
  `Plugin Name:` header disagreed, which Plugin Check flags. The header now carries the full
  name, so the directory title and the plugin header agree without giving up the listing keywords.
- **`.distignore` would have published the entire git history to WordPress.org.** The file listed
  every dev path except `/.git`, on the assumption that it merely mirrors `.gitattributes` — where
  `/.git` is genuinely unnecessary, because `git archive` cannot emit it. But the presence of a
  `.distignore` *switches* 10up's `deploy.sh` off the git-archive path entirely:
  `.distignore` present → `rsync -rc --exclude-from=.distignore "$GITHUB_WORKSPACE/" trunk/`;
  absent → `git archive HEAD | tar x`. The rsync path copies the raw `actions/checkout` workspace,
  in which `.git` is an ordinary directory that nothing excludes. The first SVN deploy would
  therefore have committed the full repository — all history, all branches — into the WordPress.org
  trunk, and shipped it inside every zip downloaded from the directory. `/.git` is now the first
  entry. Not reachable before this fix only because `deploy-wordpress-org.yml` is `workflow_dispatch`-only
  pending directory approval. Same gap was found and fixed in the sibling appin-chat plugin
  (app-in-io/appin-chat#10), which is where this one was spotted.
- **HTML entities in product text decoded before indexing**: WordPress stores taxonomy term names
  HTML-entity-encoded (e.g. `Drinkware &amp; Bottles`), so category, tag, brand, attribute and
  title/content text carried the escaped literal into the search index and the widget rendered
  `&amp;` to shoppers. These fields are now decoded before indexing, so names like "Drinkware &
  Bottles" display correctly in the search widget. Product descriptions are cleaned in the correct
  order — strip the real HTML markup first, then decode entities, then remove any tag-like sequences
  the decode revealed — so entity-encoded markup (e.g. `&lt;div&gt;`) is stripped out of the indexed
  text while a legitimate encoded comparison operator (e.g. `Rated to &lt; -5°C`) survives intact
  instead of being eaten as an unclosed tag.
- **Sync Status dashboard never updated live**: the polling script was printed inline after
  `jquery-core` in the page `<head>`, so it ran before the dashboard existed in the DOM and bailed
  immediately — no live updates ever fired. Reworked onto the WordPress **Heartbeat API** (the admin
  heartbeat already ticks on this screen): the server attaches the sync/reconciliation data to the
  heartbeat response and the dashboard updates on `heartbeat-tick`. The beat speeds up to ~5s while a
  sync is in flight and eases back when it settles. Removes the bespoke `setInterval` poller and its
  custom admin-ajax action entirely.

### Added
- **`Requires Plugins: woocommerce` header** (#39) — WordPress verifies WooCommerce is active
  before activating the plugin (WP 6.5+; ignored on older cores). Addresses the WordPress.org
  auto-pre-review "Requires Plugins" note.
- **CI `i18n` job** (#39, `.github/workflows/test.yml`) — validates every `languages/*.po`
  (`msgfmt -c`), guards that no `.mo` is committed, and smoke-compiles each `.po` to prove the
  release build works.
- **WordPress Plugin Check in CI** — the same checks the WordPress.org directory runs on
  submission, against the `git archive` dist tree (the artifact users actually receive), not the
  raw checkout. The sibling appin-chat plugin was pended twice by a human reviewer for things a
  machine could have caught; this plugin is next in the submission queue and will meet the same
  reviewer. Its first run found the three exception/sanitization/name issues above.
- **Re-captured WordPress.org directory screenshots** (`.wordpress-org/screenshot-1.png`,
  `screenshot-2.png`) — the 2026-07-07 originals were stale: screenshot-2 showed the pre-#216
  three-row Sync Status panel (current one has four: Published / Synced (queued) / Indexed in
  search / Last sync), and screenshot-1's demo store (`woo.app-in.io`) had placeholder
  "DEMO"-watermarked product tiles instead of real photos. Both are real captures — screenshot-2
  against the local Docker WP stand, fully reconciled at 240/240/240. screenshot-1 shows the
  actual `<semantic-search>` widget modal open with live results (not the post-submit `?s=`
  results page — a first pass got that wrong), which is what `== Screenshots ==` #1 in
  `readme.txt` describes.
- **Sync reconciliation & live indexing progress**: the Sync Status dashboard now shows two
  distinct numbers — **Synced (queued)** (what the plugin has sent for indexing) and **Indexed
  in search** (how many products actually landed in the AI search index, read live from the
  backend). Once indexing settles, if fewer products are indexed than were queued — or the last
  index run failed — a drift warning appears prompting a retry, so async indexing failures are no
  longer invisible. While a sync is still in flight the warning is suppressed (the index legitimately
  lags the queue), and the "Indexed in search" figure updates live showing how many index jobs remain
  ("Indexing… (N pending)"), converging on its own once the queue drains. The real counts are cached
  for 30 seconds, so live polling never hammers the API, and the backend count shows a dash ("—")
  rather than a misleading number whenever the search service is unavailable or its counts are stale.
- **Multilingual support (WPML / Polylang)**: products are now tagged with their language,
  and search is scoped to the visitor's language, so a multilingual store no longer returns
  mixed-language duplicates of the same product. Bulk "Sync All" and "Delete All" now cover
  **every** language (previously only the site's default language was indexed); the search
  results page (`/?s=`) and the search widget both pass the visitor's current language. Single-
  language stores are unaffected — no language is sent and behaviour is unchanged. Language is
  detected automatically from WPML or Polylang; no configuration needed.
- **readme "Terms and privacy" now links the full legal set**: the WooCommerce Service Terms
  (product schedule) at `https://app-in.io/woocommerce/eula` and the GDPR Data Processing
  Agreement at `https://app-in.io/dpa`, alongside the existing Terms of Service and Privacy
  Policy links.
- **Settings shortcut on the Plugins screen**: the plugin's row now shows a **Settings** link
  (next to Deactivate) that opens the AppIn Search settings page directly.
- **In-plugin self-serve registration**: create your AppIn account and get your keys straight
  from the plugin — no dashboard round-trip. Enter your email and store name, receive a
  6-digit code by email, enter it, and the secret + public keys are provisioned and saved
  automatically. The code entry supports one-tap autofill (`autocomplete="one-time-code"`),
  the resend button has a cooldown countdown that survives a page reload, and a "Change email
  / start over" link lets you edit details. Email/store-name are sent to AppIn; the store URL
  and admin language are derived server-side. Pasting an existing API key still works.
- **Required policy consent at registration**: the "Connect your store" form now has a required
  checkbox — you must agree to the Terms of Service, Privacy Policy, Data Processing Agreement and
  WooCommerce Service Terms (linked inline) before a code is sent. Enforced in the browser
  (HTML5 `required`) and server-side in the request-OTP handler.
- **Widget Appearance setting** (Light / Dark / Auto) under Search Widget: the search widget now
  honors an explicit theme. **Auto** matches the store's background (measured client-side) — there is
  no standard WordPress light/dark flag, so choosing the theme is the plugin's job, not the widget's.
- **Explicit "Show all results" URL**: the plugin now passes a permalink-aware, canonical search URL
  (built via `get_search_link()`, works with both plain `?s=` and pretty `/search/term/` permalinks)
  to the widget instead of relying on its generic default. Keeps the widget's "Show all results" link
  consistent with the AI-powered results-page takeover.
- **AI search on the results page**: the WordPress/WooCommerce search results page (`/?s=`) is now
  powered by AppIn instead of native keyword search — fixing typos and semantic queries for every
  entry path (sidebar form, bookmarks, back button, mobile), not just the dropdown widget. Products
  are matched by AI; posts/pages keep native keyword matching and are merged into one result set, so
  stores with a blog don't lose non-product search. Product searches and product-category archives
  stay product-scoped so WooCommerce catalog visibility, price/attribute layered-nav filters and the
  category tax query keep intersecting natively; a search within a product category also passes
  `category_id` to the search API. Runs on a short timeout with graceful fallback to native search if
  the API is unavailable. New **Search Results Page** setting (on by default) under Search Widget.

### Changed
- **Rebrand to a single unsplittable prefix (WordPress.org, pre-submission)**: the PHP namespace
  root `AppInIo` → `Appinio` (autoloader, `composer.json` PSR-4 maps, bootstrap, every `src/` and
  `tests/` file), and the display name "AppIn Search" → "Appinio Search" (plugin header, admin
  strings, `readme.txt`/`README.md`, all `languages/` catalogs recompiled). Mirrors appin-chat's
  rename: the directory's tooling splits `AppInIo` into `app_in_io` and flags the common word
  `app`; `Appinio` cannot be split. The slug and text domain `appinio-search`, the
  `woocommerce_page_appinio-search` enqueue guard, the `appinio-search-widget` handle, the
  `appinio_search` settings group, and every `appinio_*` option/hook are already compliant and are
  **unchanged** — stored settings (API key, public key, widget config) survive the upgrade.
- **Justified `phpcs:ignore` for four false positives**, each with the reason inline: the
  `error_log()` calls are already gated behind `WP_DEBUG` and are the only diagnostic channel a
  store owner has; `IndexState`'s direct `COUNT` *is* cached, just in a transient rather than
  `wp_cache_*`; the nonce *is* verified, inside `authorize()`, which PHPCS cannot follow into; and
  WPML's `wpml_*` filters are hooks WPML owns and names — a plugin cannot prefix them with its own
  slug without them never firing.
- **API base URL resolves through the `appinio_api_url` filter**: the plugin now passes a
  hardcoded production default (baked into `Api\Client`) through a WordPress filter, making that
  hook the **sole** override seam (the dev harness registers it to target local infrastructure per
  environment). The `APPINIO_API_URL` constant has been **removed** — it is no longer defined or
  honored anywhere.
- **Widget CDN URL resolves through the `appinio_cdn_url` filter**: the search widget script URL now
  passes a hardcoded production default (baked into `Frontend\SearchWidget`) through a WordPress
  filter — the same override seam as the API URL, used by the dev harness to target the local Vite
  dev server. The `APPINIO_CDN_URL` constant has been **removed**. Also removed three dead constants
  that had no consumers: `APPINIO_VERSION` (the plugin header + `readme.txt` carry the version, and
  the enqueue intentionally passes `null` to avoid a `?ver` query), `APPINIO_PLUGIN_DIR` and
  `APPINIO_PLUGIN_URL`. The last plugin `define()`, `APPINIO_PLUGIN_FILE`, is also **removed** — the
  plugin file path and basename now come from `Plugin::file()` / `Plugin::basename()` (recorded when
  `boot()` runs), leaving the plugin with no global constants of its own.
- **Unique prefix (WordPress.org requirement)**: renamed the plugin's namespace
  (`AppIn\WooCommerce` → `AppInIo`), constants (`APPIN_*` → `APPINIO_*`), option keys and hooks
  (`appin_*` → `appinio_*`) to a distinct 4+ character prefix. The plugin slug and text domain
  (`appinio-search`) are unchanged.
- readme.txt: WP.org listing SEO/GEO pass — keyworded title, optimized tags, multilingual
  differentiator surfaced, GEO fact block, comparison-intent FAQ.
- **"Visit plugin site" link** (Plugins screen) now points to the WooCommerce landing page
  (`https://app-in.io/woocommerce`) instead of the generic product site.

### Fixed
- **Search-excluded products no longer indexed**: products with catalog visibility "Catalog only" or
  "Hidden" are skipped on sync (and deindexed on their next update), so they don't surface in AppIn
  search — on the results page or the dropdown widget. Only `visible`/`search`-visibility products are
  indexed. (#13)
- **Sync reliability** (api#215, plugin side): network/transport errors are now retried (previously
  only 429/5xx were); a persistently failing real-time sync self-heals via Action Scheduler with
  exponential backoff (5 attempts), then throws so the action is marked **failed** (visible in
  Tools → Scheduled Actions) instead of silently completing; **hard-deleted** products
  (`before_delete_post` — `EMPTY_TRASH_DAYS=0`, REST, WP-CLI) are now removed from the index.
- **Sync Status accuracy** (#9, #10, #11): the "Synced" count is now derived from a per-product
  `_appinio_indexed` meta flag (idempotent set/remove) instead of a hand-maintained tally, so it no
  longer goes stale on draft/trash/delete deindex or over-counts on re-index. Double-clicking "Sync All
  Products" no longer spawns a second concurrent batch chain (a heartbeated re-entrancy guard, so a
  crashed run can't wedge future runs). The Delete flow now
  shows a distinct "Delete in progress" label, no longer displays a stale "Last sync" timestamp after a
  delete-only run, and surfaces per-item delete failures.

## [0.9.0] - 2026-07-07 (superseded by the 2026-07-12 re-cut above)

First public beta — distributed to early stores for feedback; prepared for the WordPress.org plugin directory.

### Added
- WooCommerce product sync — real-time hooks (create, update, stock change, trash, restore) with
  Action Scheduler debounce, plus one-click Bulk Sync / Delete All in background batches.
- `ProductMapper`: full WC_Product → API payload mapping (title, description, price, sale/compare-at,
  currency, image, stock, SKU, categories, `category_id`, tags, rating, review count, brand,
  attributes, variable price range, grouped children).
- **HPOS compatibility**: declare `custom_order_tables` compatibility via `FeaturesUtil`.
- **Search widget**: `SearchWidget` — enqueues `search.js` from CDN, renders the `<semantic-search>`
  element, category-aware, custom input selector; Public Key + Search Input Selector settings.
- **Onboarding**: getting-started empty state with a signup CTA and clickable AppIn dashboard links
  in the settings page.
- API client for index/delete/batch operations with `429` + `5xx` retry and back-off.
- `APPIN_CDN_URL` constant overridable via `wp-config.php` for dev/staging.
- **WordPress.org readiness**: `readme.txt` (with an External Services disclosure), `uninstall.php`
  (option + Action Scheduler cleanup), `LICENSE` (GPL-2.0), `Text Domain` / `Domain Path` /
  `License URI` headers, and direct-file-access guards in every source file.
- **Internationalization**: `languages/appinio-search.pot` plus translations for German (de_DE),
  Dutch (nl_NL), Ukrainian (uk), and Estonian (et).
- **Tests**: PHPUnit 11 + Brain Monkey — 54 tests across Client, ProductSync, BulkSync,
  ProductMapper, SearchWidget, and SettingsPage.
- **Static analysis in CI**: `laravel/pint` + `phpstan` level 5 with WordPress/WooCommerce stubs.
- **CI/CD**: GitHub Actions — test on PR (PHP 8.1–8.4), `git archive` release zip on tag, and a
  manual-dispatch WordPress.org SVN deploy workflow.

### Changed
- Removed the duplicate `Author URI` from the plugin header (WordPress.org requirement); author set
  to `appinio`.
- **WordPress.org Plugin Check compliance**: direct-access guards use `defined('ABSPATH')` (the
  leading-backslash form was not recognised); dynamic output escaped via `wp_kses`/`wp_kses_post`;
  `wp_die()` messages escaped with `esc_html__`; the sync-status inline script no longer uses a
  heredoc; removed `load_plugin_textdomain` (WordPress.org auto-loads translations); aligned the
  plugin name between the header and `readme.txt`; added `.distignore` for the SVN deploy. Pint
  `native_function_invocation` now excludes `defined` so the guard stays Plugin-Check-friendly.
- Gated `error_log()` calls behind `WP_DEBUG`.
- `Api/Client` no longer sleeps after the final retry attempt (avoids needless blocking).
- `BulkSync::ajaxSyncStatus` now enforces the `manage_woocommerce` capability.
- `BulkSync` made testable via a `protected redirect()` seam.

### Fixed
- **PHP 8.1/8.2 compatibility**: removed a typed class constant (`const int MAX_RETRIES`, a PHP 8.3+
  feature) that would fatal on the declared minimum.
- Retry transient `5xx` server errors (502/503/504) during sync, not only `429`.
- `ProductMapper` type/lint fixes: cast attachment IDs to `int` before `wp_get_attachment_url()`,
  and dropped a dead `is_bool()` clause from the output filter.
