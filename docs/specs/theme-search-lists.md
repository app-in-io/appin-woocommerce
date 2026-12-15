# Spec: AI results in the theme's own search lists
Status: Implemented (1.6.0; Amendment 1 in 1.6.2)

## Context & Goal
pedale.ch (theme Jupiter X) shows "no result found" for `kalo frida` on its search
page. The AI search window shows 6 products for the same query, and the results page
calls the API, which answers 9 products. Jupiter X searches again on the search page
with its own `WP_Query` (`lib/templates/fragments/search.php`: post types from
`jupiterx_search_post_types`, `posts_per_page => -1`, and a separate product loop).
`SearchResults::takeover()` handled only the main query, so the theme lists used the
WordPress keyword search: only products with the exact words, nothing on a typo.

Goal: a search list that the theme builds itself on the results page shows the same AI
products as the page. The store owner can turn this off in the admin.

## Functional requirements
FR-1: New setting `appinio_theme_lists` (`WidgetSettings::THEME_LISTS`), bool, default
      **on**, saved and read through the existing settings REST route; removed by
      `uninstall.php`.
FR-2: Admin, Widget tab, card "Search results": a toggle with a plain-language
      explanation for store owners and managers: what some themes do, what the visitor
      sees without the setting, when to turn it off.
FR-3: When the setting is on and the page's main query was taken over (the existing
      gates: `appinio_results_page`, or `appinio_show_all` for `appinio_all=1`, an API
      key, not admin / AJAX / cron), a secondary search query with the page's term also
      gets the AI products. Same rules as the main query: product-scoped → only
      `post__in` and the order; otherwise merged with the native non-product matches.
      A secondary query keeps the post types the theme chose (no widening to `any`).
      For a merged theme list, the native lookup uses the theme's own post types (all
      searchable types when it chose none or `any`) and its own size (`-1` = all
      matches, else 50).
      Left alone (review 2026-12-14):
      - ~~a query with `suppress_filters` (the default of `get_posts()`): `posts_search`
        does not run for it, so its keyword match would cut the AI products down;~~
        replaced by FR-7 (Amendment 1);
      - a list that cannot hold products (its post types name no `product`, `any` or
        none).
FR-4: One AI call per page load: the products are kept in memory per term, language
      and category, a failed call too (no second 20 s wait). A theme list uses the
      page's term and category, so it always reuses the page's search. A theme list never sends
      `X-Search-Source: results_page`, so the Dashboard counts the page once.
FR-5: The plugin's own native lookup (`nativeNonProductIds()`) carries the marker
      query var `appinio_native_lookup` and is never taken over.
FR-6: Setting off → behaviour exactly as before.

Term match: the page term after `wp_unslash()`, the theme's term as it comes; both after
`html_entity_decode()` and trim. The page term is still slashed at `pre_get_posts`;
WordPress unslashes it later in `parse_search()`, so a theme reads it unslashed.
Themes usually pass `get_search_query()`, which runs `esc_attr()`
(`wp-includes/general-template.php`).

## Non-goals
- No theme-specific code.
- No change to the main-query path.
- No change to admin, AJAX, REST or cron queries.

## Acceptance criteria
AC-1: A secondary search query with the page term, setting on → `appinio_ai_used`,
      `post__in` = the AI ids, `orderby` = `post__in`.
AC-2: Setting off → the secondary query is untouched.
AC-3: A secondary query with another term → untouched.
AC-4: The page and a theme list → one API call; a failed call is not repeated.
AC-5: The native lookup query is not taken over.
AC-6: An explicit `post_type` array of the theme is kept.
AC-7: The setting is on by default, saved and read through REST; the admin toggle
      stores the option.
AC-8: ~~A query with `suppress_filters` → untouched.~~ Replaced by AC-14…AC-17 (Amendment 1).
AC-9: A theme list without products → untouched.
AC-10: A merged theme list looks up its own post types and size.
AC-11: A category search page and a theme list without a category → one API call.
AC-12: A term with a backslash matches.
AC-13: The plugin's native lookup carries the marker (regression guard against recursion).

## Open assumption
Jupiter X passes the page's term to its own query. Its template could not be read in
full. Check on pedale.ch after the release.

## Amendment 1 (2026-12-15): theme lists from `get_posts()`

### Context
On pedale.ch, `/search/kalo/` shows the AI products in the theme's own product list, but the
page has the "no results" layout: full width, no sidebar, no "New search" and no "Search
results for", body class `search-no-results`, and the block "Whoops, no result found!".
Jupiter X picks this layout with `jupiterx_search_has_result()`
(`lib/templates/fragments/search.php:21`, Jupiter X Lite 2.0.9). That function is a
`get_posts()` with the page term, the theme's post types and `posts_per_page => -1`.
`get_posts()` sets `suppress_filters`, and FR-3 left such a query alone. So the keyword
search finds nothing on a typo, and the theme picks the "no results" layout. The theme calls
the function 4 times per page (body class, "New search", title, layout).

### Functional requirements
FR-7: Replaces the `suppress_filters` exception of FR-3. A theme search list with
      `suppress_filters` and the page's term also gets the AI products, by the rules of FR-3
      (post types kept; merged with the native non-product matches of its own post types and
      size; product-scoped → only `post__in` and the order). `posts_search` does not run for
      this query, so the plugin also sets its `s` to `''`: WordPress then builds no keyword
      clause (`WP_Query::get_posts()` builds the search clause only when `s` is not empty
      after `pre_get_posts`). A list without products, another term, the setting off or a
      failed AI call → untouched, as before.
FR-8: A theme list without `suppress_filters` keeps its `s`: the `posts_search` nullify
      covers it (no change).
FR-9: The native non-product lookup is kept in memory per term, post types and size for the
      page load, so a list that the theme runs again does not search again.

### Non-goals
- No Jupiter X code.
- No change to what the main query finds. Its native lookup goes through the memory of FR-9,
  with the same term, post types and size.
- No change to the admin text (it describes the setting in general terms) or translations.

### Acceptance criteria
AC-14: A `suppress_filters` list with the page term → `appinio_ai_used`, `post__in` = the AI
       ids, `orderby` = `post__in`, `s` = `''`.
AC-15: A `suppress_filters` list, setting off → untouched.
AC-16: A `suppress_filters` list with another term → untouched.
AC-17: A `suppress_filters` list after a failed AI call → untouched.
AC-18: A `WP_Query` list (no `suppress_filters`) → `s` is not changed.
AC-19: The same native lookup asked twice on one page → one native query.

### Open assumption
pedale.ch runs the paid Jupiter X, not Jupiter X Lite. The live markup matches the Lite hooks
(`jupiterx_no_post`, layout `c` = `col-lg-12`, the "New search" block). Check on pedale.ch
after the release: `/search/kalo/` has the body class `search-results`, the sidebar and
"New search".
