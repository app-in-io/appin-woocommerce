<?php

declare(strict_types=1);

namespace Appinio\Frontend;

use Appinio\I18n\LanguageResolver;
use Appinio\Settings\WidgetSettings;

if (! defined('ABSPATH')) {
    exit;
}

final class SearchWidget
{
    private const DEFAULT_CDN_URL = 'https://cdn.app-in.io/v1/search.js';

    /** A style handle without a file; it carries the inline rule of the window colours. */
    public const STYLE = 'appinio-search-window';

    /**
     * Tints of the accent, mixed into the surface: the background of the card under the
     * pointer and of the loading placeholder, and the card border. They read the accent and
     * the surface on the element, so an own background with the theme's accent gets them too.
     * The two backgrounds come close to the widget's light defaults for the default blue.
     */
    private const ACCENT_TOKENS = [
        '--appin-accent-soft' => 'color-mix(in srgb,var(--appin-primary) 10%,var(--appin-surface))',
        '--appin-skeleton-accent' => 'color-mix(in srgb,var(--appin-primary) 14%,var(--appin-surface))',
        '--appin-accent-border' => 'color-mix(in srgb,var(--appin-primary) 35%,transparent)',
    ];

    /**
     * Neutral tokens, mixed from the text and the surface. They follow an own background or
     * text colour, so lines, placeholders and secondary text stay visible on it.
     */
    private const NEUTRAL_TOKENS = [
        '--appin-subtle' => 4,
        '--appin-skeleton' => 8,
        '--appin-border' => 14,
        '--appin-empty-icon' => 30,
        '--appin-muted' => 50,
        '--appin-text-secondary' => 70,
    ];

    /**
     * The error box, mixed from the widget's red and the surface, so the owner's text colour
     * stays readable on it. On white they give the widget's light defaults.
     */
    private const ERROR_TOKENS = [
        '--appin-error-bg' => 'color-mix(in srgb,#ef4444 8%,var(--appin-surface))',
        '--appin-error-border' => 'color-mix(in srgb,#ef4444 30%,var(--appin-surface))',
    ];

    public function __construct(
        private LanguageResolver $lang = new LanguageResolver,
    ) {}

    /**
     * Resolve the search widget script URL.
     *
     * The production default is baked in as DEFAULT_CDN_URL and passed through the
     * `appinio_cdn_url` filter — the sole override seam (used by the dev harness to
     * target the local Vite dev server). This is a full script URL, not a base — no
     * trailing-slash trimming.
     */
    public static function cdnUrl(): string
    {
        return (string) apply_filters('appinio_cdn_url', self::DEFAULT_CDN_URL);
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueStyle']);
        add_filter('script_loader_tag', [$this, 'addModuleType'], 10, 2);
        add_action('wp_footer', [$this, 'renderElement']);
    }

    public function enqueueAssets(): void
    {
        if (empty(self::searchKey())) {
            return;
        }

        // null prevents WordPress from appending a ?ver= query. The CDN build is
        // versioned via its /v1/ path, and a spurious ?ver breaks the dev server.
        // phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_enqueue_script(
            'appinio-search-widget',
            self::cdnUrl(),
            [],
            null,
            ['strategy' => 'defer', 'in_footer' => true]
        );
        // phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion
    }

    /**
     * Print the owner's window colours once, as the widget's custom properties on
     * <semantic-search>. A page rule on the element wins over the widget's `:host` rules, so
     * the colours apply to the light and the dark theme. The rule does not reach
     * <semantic-search-button>; SearchButton colours that. Theme CSS can still override it.
     */
    public function enqueueStyle(): void
    {
        if (self::searchKey() === '') {
            return;
        }

        $accent = $this->color(WidgetSettings::ACCENT_COLOR);
        $background = $this->color(WidgetSettings::BACKGROUND_COLOR);
        $text = $this->color(WidgetSettings::TEXT_COLOR);
        $declarations = [];

        if ($accent !== '') {
            $declarations[] = '--appin-primary:' . $accent;
        }

        if ($background !== '') {
            $declarations[] = '--appin-surface:' . $background;
        }

        if ($text !== '') {
            $declarations[] = '--appin-text:' . $text;
        }

        // The theme's fixed tints were made for its own surface; on an own background they
        // would light up (or darken) the card under the pointer.
        if ($accent !== '' || $background !== '') {
            foreach (self::ACCENT_TOKENS as $property => $value) {
                $declarations[] = $property . ':' . $value;
            }
        }

        if ($background !== '' || $text !== '') {
            foreach (self::NEUTRAL_TOKENS as $property => $percent) {
                $declarations[] = \sprintf('%s:color-mix(in srgb,var(--appin-text) %d%%,var(--appin-surface))', $property, $percent);
            }

            foreach (self::ERROR_TOKENS as $property => $value) {
                $declarations[] = $property . ':' . $value;
            }
        }

        if ($declarations === []) {
            return;
        }

        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_register_style(self::STYLE, false);
        wp_enqueue_style(self::STYLE);
        wp_add_inline_style(self::STYLE, 'semantic-search{' . implode(';', $declarations) . '}');
    }

    public function renderElement(): void
    {
        $key = self::searchKey();

        if (empty($key)) {
            return;
        }

        $attrs = \sprintf('api-key="%s" platform="woocommerce"', esc_attr($key));

        if (\function_exists('is_product_category') && is_product_category()) {
            $attrs .= \sprintf(' category-id="%d"', get_queried_object_id());
        }

        // On a multilingual store (WPML / Polylang) scope search to the visitor's current
        // language; null on a single-language store → no attribute, unchanged markup.
        $lang = $this->lang->currentLanguage();

        if ($lang !== null) {
            $attrs .= \sprintf(' lang="%s"', esc_attr($lang));
        }

        $selector = get_option('appinio_search_selector', '');

        if (! empty($selector)) {
            $attrs .= \sprintf(' input-selector="%s"', esc_attr($selector));
        }

        // The owner keeps the store's standard search: the widget binds no search field and
        // opens only from the AI search button (widget v0.15.0+; an older one ignores it).
        if (! WidgetSettings::sanitizeBool(get_option(WidgetSettings::FIELD_OPENS, true))) {
            $attrs .= ' input-binding="off"';
        }

        // Canonical "Show all results" target. The widget is platform-agnostic and only
        // knows a generic default; this store's real search URL (permalink-aware) is the
        // plugin's job. Built via get_search_link() so it honors both plain (?s=) and
        // pretty (/search/term/) permalinks, matching the results-page takeover, which
        // hooks is_search() + the `s` var for either form.
        // The link is a product search (`post_type=product`): WooCommerce then renders its
        // product results page (prices, Add to cart, sorting), not the theme's generic search
        // template, and SearchResults keeps the native product query (AI products only).
        // The link carries SearchResults::FROM_WIDGET, so that results page follows the
        // owner's "Show all results" choice, apart from the store's own search form.
        $token = '__APPINIO_Q__';
        $searchUrl = esc_url(add_query_arg(SearchResults::FROM_WIDGET, '1', add_query_arg('post_type', 'product', get_search_link($token))));
        // If a permalink/search filter mangled the token (slug-sanitized, lowercased, …)
        // it won't be found — fall back to the always-valid plain ?s= form so the
        // {query} placeholder is never lost.
        $showAllUrl = str_contains($searchUrl, $token)
            ? str_replace($token, '{query}', $searchUrl)
            : esc_url(home_url('/')) . '?s={query}&post_type=product&' . SearchResults::FROM_WIDGET . '=1';
        $attrs .= \sprintf(' show-all-url="%s"', $showAllUrl);

        // "Show all results (N)": the widget shows its search total only when the link opens
        // the AI results of the same search, so the page lists the same products. With the
        // standard results, or when WooCommerce hides out-of-stock products (the index counts
        // them), the page can list fewer: no number then. Without a known language the window
        // filters by the page's <html lang> and the results page by none: no number either.
        if (self::showAllCountsMatch($lang)) {
            $attrs .= ' show-all-count=""';
        }

        // Widget appearance chosen by the store owner (the widget honors an explicit
        // `theme`, but which theme the store wants is the plugin's decision). `auto` is
        // resolved client-side from the host background — see themeScript().
        $theme = $this->getThemeOption();

        if ($theme === 'dark') {
            $attrs .= ' theme="dark"';
        }

        echo wp_kses(
            \sprintf('<semantic-search %s></semantic-search>', $attrs),
            ['semantic-search' => ['api-key' => true, 'platform' => true, 'category-id' => true, 'input-selector' => true, 'input-binding' => true, 'show-all-url' => true, 'show-all-count' => true, 'theme' => true, 'lang' => true]]
        );

        if ($theme === 'auto') {
            wp_print_inline_script_tag($this->themeScript());
        }
    }

    /**
     * True when "Show all results" opens a page that lists the products the AI search counts:
     * the AI results, a store that does not hide out-of-stock products, and a known language
     * (WPML / Polylang) that both the window and the results page search with.
     */
    private static function showAllCountsMatch(?string $lang): bool
    {
        $opensAiResults = WidgetSettings::sanitizeShowAll(get_option(WidgetSettings::SHOW_ALL, WidgetSettings::SHOW_ALL_AI)) === WidgetSettings::SHOW_ALL_AI;

        return $lang !== null
            && $opensAiResults
            && get_option('woocommerce_hide_out_of_stock_items', 'no') !== 'yes';
    }

    /**
     * Resolve the widget appearance setting to one of light|dark|auto (defaults to light).
     */
    private function getThemeOption(): string
    {
        $theme = (string) get_option('appinio_widget_theme', 'light');

        return \in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light';
    }

    /**
     * Client-side "auto" theme: match the widget to the host store's background by
     * measuring body luminance after load and flipping <semantic-search> to dark on a
     * dark background. Runs once, reads only our own element, no external file. There is
     * no standard WordPress light/dark flag, so background luminance is the portable signal.
     */
    private function themeScript(): string
    {
        return <<<'JS'
            (function () {
                // Luminance of an element's background, or null when transparent/unknown.
                function lumOf(el) {
                    var m = (getComputedStyle(el).backgroundColor || '').match(/[\d.]+/g);
                    if (!m || m.length < 3) { return null; }
                    var a = m.length > 3 ? +m[3] : 1;
                    if (a === 0) { return null; }
                    return (0.2126 * +m[0] + 0.7152 * +m[1] + 0.0722 * +m[2]) / 255;
                }
                function apply() {
                    var el = document.querySelector('semantic-search');
                    if (!el) { return; }
                    // Many themes paint the dark background on <html> or a wrapper, not
                    // <body>; fall back to <html> when body's background is transparent.
                    var lum = lumOf(document.body);
                    if (lum === null) { lum = lumOf(document.documentElement); }
                    if (lum !== null && lum < 0.5) { el.setAttribute('theme', 'dark'); }
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', apply);
                } else {
                    apply();
                }
            })();
            JS;
    }

    public function addModuleType(string $tag, string $handle): string
    {
        if ($handle !== 'appinio-search-widget') {
            return $tag;
        }

        return str_replace('<script ', '<script type="module" ', $tag);
    }

    /**
     * A window colour, validated again on output: the option is only sanitized when it is
     * saved through the settings.
     */
    private function color(string $option): string
    {
        return WidgetSettings::sanitizeColor(get_option($option, ''));
    }

    /**
     * The public (search) key. search.js is enqueued and <semantic-search> rendered only
     * when it is set, so every element that needs the widget checks it here.
     */
    public static function searchKey(): string
    {
        return (string) get_option('appinio_public_key', '');
    }
}
