# Spec: AI results in the theme's own search lists
Status: Implemented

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
      - a query with `suppress_filters` (the default of `get_posts()`): `posts_search`
        does not run for it, so its keyword match would cut the AI products down;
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
AC-8: A query with `suppress_filters` → untouched.
AC-9: A theme list without products → untouched.
AC-10: A merged theme list looks up its own post types and size.
AC-11: A category search page and a theme list without a category → one API call.
AC-12: A term with a backslash matches.
AC-13: The plugin's native lookup carries the marker (regression guard against recursion).

## Open assumption
Jupiter X passes the page's term to its own query. Its template could not be read in
full. Check on pedale.ch after the release.
